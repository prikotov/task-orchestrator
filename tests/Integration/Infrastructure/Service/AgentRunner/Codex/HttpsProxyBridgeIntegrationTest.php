<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Service\AgentRunner\Codex;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Codex\HttpsProxyBridge;

/**
 * Integration-тест для HttpsProxyBridge.
 *
 * Проверяет полный цикл: мост принимает CONNECT от клиента,
 * устанавливает TLS к upstream-прокси, пробрасывает данные
 * через туннель к целевому HTTP-серверу и обратно.
 *
 * Все серверы (target HTTP, upstream TLS-proxy, bridge) запускаются
 * локально в самом тесте. Внешних зависимостей нет.
 */
#[Group('integration')]
final class HttpsProxyBridgeIntegrationTest extends TestCase
{
    /**
     * Бюджет чтения 16 МиБ в backpressure-тестах (CR-5 «на медленном CI впритык»).
     *
     * Локально 16 МиБ через target → TLS-прокси → мост → клиент (SO_RCVBUF 16 КиБ)
     * прокачиваются за единицы секунд, но на ubuntu-latest-раннере прежних 25 с
     * не хватило (падение test-job в PR #548). 75 с — трёхкратный запас к
     * сорванному бюджету; два backpressure-теста суммарно удлиняют
     * Integration-прогон не более чем на ~2,5 мин, что приемлемо против
     * таймингового флака.
     */
    private const float BACKPRESSURE_READ_BUDGET_SECS = 75.0;

    private string $tempDir = '';

    /** @var resource|null Target HTTP server socket */
    private $targetServer = null;

    /** @var resource|null Upstream TLS proxy process */
    private $tlsProxyProcess = null;

    private ?HttpsProxyBridge $bridge = null;

    private int $targetPort = 0;

    private int $tlsProxyPort = 0;

    protected function setUp(): void
    {
        // Генерируем self-signed сертификат для upstream TLS-прокси
        $this->tempDir = sys_get_temp_dir() . '/bridge_test_' . uniqid();
        mkdir($this->tempDir, 0700, true);

        $certFile = $this->tempDir . '/cert.pem';
        $keyFile = $this->tempDir . '/key.pem';

        shell_exec(
            "openssl req -x509 -newkey rsa:2048 -keyout {$keyFile} -out {$certFile}"
            . " -days 1 -nodes -subj '/CN=localhost' 2>/dev/null",
        );

        self::assertFileExists($certFile, 'Failed to generate self-signed certificate');

        // 1. Запускаем целевой HTTP-сервер
        $this->targetServer = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        self::assertNotFalse($this->targetServer, "Cannot start target server: $errstr ($errno)");
        $this->targetPort = $this->extractPort($this->targetServer);

        // 2. Запускаем upstream TLS-прокси
        $this->tlsProxyPort = $this->startTlsProxy($certFile, $keyFile);

        // 3. Настраиваем bridge для доверия нашему сертификату
        putenv("BRIDGE_TLS_VERIFY=0");

        // 4. Запускаем мост
        $this->bridge = new HttpsProxyBridge(
            upstreamProxyUrl: "https://127.0.0.1:{$this->tlsProxyPort}",
        );
        $this->bridge->start();
    }

    protected function tearDown(): void
    {
        // Останавливаем мост
        $this->bridge?->stop();
        $this->bridge = null;

        // Убиваем TLS-прокси
        if ($this->tlsProxyProcess !== null && is_resource($this->tlsProxyProcess)) {
            proc_terminate($this->tlsProxyProcess, SIGKILL);
            proc_close($this->tlsProxyProcess);
            $this->tlsProxyProcess = null;
        }

        // Закрываем target сервер
        if ($this->targetServer !== null && is_resource($this->targetServer)) {
            fclose($this->targetServer);
            $this->targetServer = null;
        }

        // Очищаем env
        putenv('BRIDGE_TLS_VERIFY');
        putenv('BRIDGE_IDLE_TIMEOUT');

        // Удаляем временные файлы
        if ($this->tempDir !== '' && is_dir($this->tempDir)) {
            @unlink($this->tempDir . '/cert.pem');
            @unlink($this->tempDir . '/key.pem');
            @rmdir($this->tempDir);
        }
    }

    #[Test]
    public function bridgeTunnelsConnectRequestThroughTlsUpstream(): void
    {
        // Запускаем обработчик target-сервера в фоне (одно соединение)
        $targetHandlerPid = $this->forkTargetHandlerLoop(1);

        try {
            // Подключаемся к мосту как клиент
            $localUrl = $this->bridge->getLocalProxyUrl();
            self::assertNotSame('', $localUrl);

            // getLocalProxyUrl возвращает http://127.0.0.1:<port> — подключаемся к TCP
            $client = stream_socket_client(
                str_replace('http://', 'tcp://', $localUrl),
                $errno,
                $errstr,
                5,
            );
            self::assertNotFalse($client, "Cannot connect to bridge: $errstr ($errno)");

            stream_set_blocking($client, true);

            // Отправляем CONNECT-запрос
            $connectRequest = "CONNECT 127.0.0.1:{$this->targetPort} HTTP/1.1\r\n\r\n";
            fwrite($client, $connectRequest);

            // Читаем ответ CONNECT
            $response = $this->readUntil($client, "\r\n\r\n", 5);
            self::assertStringContainsString('200', $response, 'CONNECT should return 200');

            // Пишем HTTP-запрос через туннель
            $httpRequest = "GET /hello HTTP/1.1\r\nHost: 127.0.0.1\r\nConnection: close\r\n\r\n";
            fwrite($client, $httpRequest);

            // Читаем HTTP-ответ через туннель
            $httpResponse = $this->readUntil($client, 'HELLO_FROM_TARGET', 5);
            self::assertStringContainsString('200 OK', $httpResponse);
            self::assertStringContainsString('HELLO_FROM_TARGET', $httpResponse);

            fclose($client);
        } finally {
            // Убиваем fork-обработчик если жив
            if ($targetHandlerPid > 0) {
                @posix_kill($targetHandlerPid, SIGKILL);
            }
        }
    }

    #[Test]
    public function bridgeServesSecondConnectWhileFirstTunnelIsAlive(): void
    {
        // Target-сервер должен обслужить два независимых туннеля
        $targetHandlerPid = $this->forkTargetHandlerLoop(2);

        try {
            // Соединение 1: открываем туннель и держим его открытым (данных не шлём)
            $client1 = $this->openTunnel($this->targetPort);
            sleep(1); // даём мосту время «застрять» в обслуживании туннеля 1

            // Соединение 2: параллельный быстрый запрос — не должен ждать закрытия туннеля 1
            $secondStartedAt = microtime(true);
            $client2 = $this->openTunnel($this->targetPort);
            $response2 = $this->requestHello($client2);
            $secondElapsed = microtime(true) - $secondStartedAt;

            self::assertStringContainsString(
                'HELLO_FROM_TARGET',
                $response2,
                'Второе параллельное CONNECT-соединение должно обслуживаться при живом первом туннеле',
            );
            self::assertLessThan(
                4.0,
                $secondElapsed,
                'Второе соединение должно обслуживаться немедленно, а не по таймауту',
            );

            // Туннель 1 должен остаться работоспособным после обслуживания туннеля 2
            $response1 = $this->requestHello($client1);
            self::assertStringContainsString(
                'HELLO_FROM_TARGET',
                $response1,
                'Первый туннель должен остаться живым после обслуживания второго соединения',
            );

            fclose($client1);
            fclose($client2);
        } finally {
            $this->stopTargetHandler($targetHandlerPid);
        }
    }

    #[Test]
    public function bridgeClosesIdleTunnelButKeepsActiveTunnelAlive(): void
    {
        // Перезапускаем мост с ускоренным idle-таймаутом (2 с вместо дефолтных 900)
        $idleTimeoutSecs = 2;
        $this->bridge?->stop();
        putenv('BRIDGE_IDLE_TIMEOUT=' . $idleTimeoutSecs);
        $this->bridge = new HttpsProxyBridge(
            upstreamProxyUrl: "https://127.0.0.1:{$this->tlsProxyPort}",
        );
        $this->bridge->start();

        // Target-обработчик: keep-alive, отвечает на каждый завершённый запрос.
        // 30 с покрывает худший сценарий теста на медленном CI (keep-alive-фаза
        // 3 с + read-циклы до 5 с + ожидание EOF до 5 с); процесс всё равно
        // убивается в finally — удлинение ничего не стоит
        $targetHandlerPid = $this->forkTargetKeepAliveHandler(30.0);

        try {
            $client = $this->openTunnel($this->targetPort);

            // Фаза 1: трафик идёт дольше idle-порога — таймер неактивности сбрасывается
            $keepAliveDeadline = microtime(true) + 3.0;
            while (microtime(true) < $keepAliveDeadline) {
                self::assertNotFalse(
                    fwrite($client, 'KEEPALIVE'),
                    'Туннель не должен закрываться, пока по нему идёт трафик',
                );
                usleep(300_000);
                while (($chunk = fread($client, 8192)) !== false && $chunk !== '') {
                    // поглощаем возможные данные, следим за EOF ниже
                }
                self::assertFalse(
                    feof($client),
                    'Туннель закрыт мостом, несмотря на активный трафик в обе стороны',
                );
            }

            // Фаза 2: суммарное время жизни туннеля уже превысило idle-порог —
            // полноценный запрос должен пройти
            $response = $this->requestHello($client);
            self::assertStringContainsString(
                'HELLO_FROM_TARGET',
                $response,
                'Активный туннель должен жить дольше idle-порога: трафик сбрасывает таймер неактивности',
            );

            // Фаза 3: трафик прекратился — мост должен закрыть туннель по idle-таймауту
            usleep(500_000);
            self::assertFalse(
                feof($client),
                'Туннель не должен закрываться сразу после активности',
            );

            $eofDeadline = microtime(true) + $idleTimeoutSecs + 3.0;
            $eofReached = false;
            while (microtime(true) < $eofDeadline) {
                fread($client, 8192);
                if (feof($client)) {
                    $eofReached = true;
                    break;
                }
                usleep(50_000);
            }
            self::assertTrue(
                $eofReached,
                'Простой туннель должен закрываться мостом по idle-таймауту',
            );

            fclose($client);
        } finally {
            $this->stopTargetHandler($targetHandlerPid);
        }
    }

    #[Test]
    public function bridgeDoesNotAccumulateChildProcesses(): void
    {
        $bridgePid = $this->bridge?->getProcessId();
        self::assertGreaterThan(0, $bridgePid, 'Процесс моста должен быть запущен');

        $targetHandlerPid = $this->forkTargetHandlerLoop(3);

        try {
            for ($i = 0; $i < 3; $i++) {
                $client = $this->openTunnel($this->targetPort);
                $response = $this->requestHello($client);
                self::assertStringContainsString('HELLO_FROM_TARGET', $response);
                fclose($client);
                usleep(100_000);
            }

            // Мост чистит дочерние процессы по SIGCHLD + waitpid(WNOHANG) — обычно
            // мгновенно, но под нагрузкой CI сигнал может запаздывать: вместо
            // фиксированной паузы ждём до 15 с, выходя раньше, если всё зачищено
            $remaining = $this->childProcessesOf($bridgePid);
            $reapDeadline = microtime(true) + 15.0;
            while ($remaining !== [] && microtime(true) < $reapDeadline) {
                usleep(200_000);
                $remaining = $this->childProcessesOf($bridgePid);
            }

            self::assertSame(
                [],
                $remaining,
                'После закрытия туннелей не должно оставаться дочерних процессов моста (включая зомби)',
            );
        } finally {
            $this->stopTargetHandler($targetHandlerPid);
        }
    }

    #[Test]
    public function bridgeSelectLoopFallbackServesParallelConnects(): void
    {
        // Fallback-путь (pcntl недоступен): мост обязан соблюдать тот же контракт
        // параллельности — второй CONNECT не ждёт закрытия первого туннеля.
        // Отключаем pcntl_fork через ini disable_functions в дочернем PHP-процессе:
        // function_exists('pcntl_fork') === false переключает bridge.php в runSelectLoop.
        $bridgeScript = dirname((string) (new \ReflectionClass(HttpsProxyBridge::class))->getFileName())
            . '/Resources/bridge.php';
        self::assertFileExists($bridgeScript);

        $probe = shell_exec(
            escapeshellarg(PHP_BINARY)
            . " -d disable_functions=pcntl_fork -r \"var_dump(function_exists('pcntl_fork'));\" 2>/dev/null",
        );
        self::assertStringContainsString(
            'bool(false)',
            (string) $probe,
            'CLI PHP должен поддерживать отключение pcntl_fork через -d disable_functions',
        );

        $fallback = $this->startBridgeProcessInFallbackMode($bridgeScript);

        $targetHandlerPid = 0;

        try {
            $localUrl = 'tcp://127.0.0.1:' . $fallback['port'];
            $targetHandlerPid = $this->forkTargetHandlerLoop(2);

            // Соединение 1: туннель открыт и молчит
            $client1 = $this->openTunnel($this->targetPort, $localUrl);
            sleep(1);

            // Соединение 2: быстрый запрос при живом туннеле 1
            $secondStartedAt = microtime(true);
            $client2 = $this->openTunnel($this->targetPort, $localUrl);
            $response2 = $this->requestHello($client2);
            $secondElapsed = microtime(true) - $secondStartedAt;

            self::assertStringContainsString(
                'HELLO_FROM_TARGET',
                $response2,
                'Fallback-режим (без pcntl) должен обслуживать параллельные CONNECT',
            );
            self::assertLessThan(
                4.0,
                $secondElapsed,
                'Второе соединение в fallback-режиме должно обслуживаться немедленно',
            );

            // Туннель 1 жив после обслуживания туннеля 2
            $response1 = $this->requestHello($client1);
            self::assertStringContainsString(
                'HELLO_FROM_TARGET',
                $response1,
                'Первый туннель в fallback-режиме должен остаться живым',
            );

            fclose($client1);
            fclose($client2);
        } finally {
            $this->stopTargetHandler($targetHandlerPid);
            $this->stopFallbackBridgeProcess($fallback);
        }
    }

    #[Test]
    public function bridgeDeliversAllBytesWhenTunnelReaderIsSlow(): void
    {
        // Регрессия CR-1 (самопроверка задачи): fwrite на non-blocking сокете при полном
        // буфере получателя возвращает частичную запись — раньше остаток молча выбрасывался
        // и портил TLS-поток. Клиент-«медленный читатель» не читает, пока транспортные
        // буферы не заполнятся, затем забирает данные: каждый байт payload обязан дойти.
        $payload = $this->bulkPayload(4096); // 4096 × 4096 байт = 16 МиБ

        // Время жизни обработчика привязано к бюджету чтения: blocking-fwrite
        // таргета освобождается синхронно с чтением клиента, соединение обязано
        // дожить до конца бюджетного окна даже на медленном CI
        $targetHandlerPid = $this->forkBulkPayloadHandler($payload, self::BACKPRESSURE_READ_BUDGET_SECS);

        try {
            $client = $this->openTunnel($this->targetPort, null, true);

            // Фаза «медленного читателя»: target уже льёт данные в туннель,
            // клиент их не забирает — буферы сокетов заполняются, мост упирается
            // в частичные записи fwrite на non-blocking сокете клиента
            sleep(2);

            $result = $this->readExact($client, strlen($payload), self::BACKPRESSURE_READ_BUDGET_SECS);

            self::assertTrue(
                $result['complete'],
                sprintf(
                    'Частичная запись fwrite потеряла данные: получено %d из %d байт',
                    strlen($result['data']),
                    strlen($payload),
                ),
            );
            self::assertSame(
                sha1($payload),
                sha1($result['data']),
                'Поток искажён: полученные байты не совпадают с отправленными',
            );

            fclose($client);
        } finally {
            $this->stopTargetHandler($targetHandlerPid);
        }
    }

    #[Test]
    public function bridgeSelectLoopFallbackDeliversAllBytesWhenReaderIsSlow(): void
    {
        // Регрессия CR-1 на fallback-пути (runSelectLoop, pcntl недоступен): тот же
        // контракт backpressure — частичная запись fwrite не теряет остаток.
        $bridgeScript = dirname((string) (new \ReflectionClass(HttpsProxyBridge::class))->getFileName())
            . '/Resources/bridge.php';
        self::assertFileExists($bridgeScript);

        $probe = shell_exec(
            escapeshellarg(PHP_BINARY)
            . " -d disable_functions=pcntl_fork -r \"var_dump(function_exists('pcntl_fork'));\" 2>/dev/null",
        );
        self::assertStringContainsString(
            'bool(false)',
            (string) $probe,
            'CLI PHP должен поддерживать отключение pcntl_fork через -d disable_functions',
        );

        $fallback = $this->startBridgeProcessInFallbackMode($bridgeScript);
        $targetHandlerPid = 0;

        try {
            $localUrl = 'tcp://127.0.0.1:' . $fallback['port'];
            $payload = $this->bulkPayload(4096);

            // Аналогично основному backpressure-тесту: lifetime = бюджет чтения
            $targetHandlerPid = $this->forkBulkPayloadHandler($payload, self::BACKPRESSURE_READ_BUDGET_SECS);

            $client = $this->openTunnel($this->targetPort, $localUrl, true);

            sleep(2);

            $result = $this->readExact($client, strlen($payload), self::BACKPRESSURE_READ_BUDGET_SECS);

            self::assertTrue(
                $result['complete'],
                sprintf(
                    'Fallback-режим: частичная запись fwrite потеряла данные — получено %d из %d байт',
                    strlen($result['data']),
                    strlen($payload),
                ),
            );
            self::assertSame(
                sha1($payload),
                sha1($result['data']),
                'Fallback-режим: поток искажён при частичных записях fwrite',
            );

            fclose($client);
        } finally {
            $this->stopTargetHandler($targetHandlerPid);
            $this->stopFallbackBridgeProcess($fallback);
        }
    }

    // ──── Helpers ────────────────────────────────────────────────────────

    /**
     * Запускает upstream TLS-прокси как отдельный PHP-процесс.
     *
     * Принимает CONNECT, подключается к target, пробрасывает bidirectionally.
     * Скрипт записывается во временный файл для надёжного запуска.
     */
    private function startTlsProxy(string $certFile, string $keyFile): int
    {
        $targetPort = $this->targetPort;
        $scriptFile = $this->tempDir . '/tls_proxy.php';

        // Записываем скрипт прокси в файл — надёжнее чем php -r с длинным скриптом
        file_put_contents($scriptFile, $this->buildTlsProxyScript($certFile, $keyFile, $targetPort));

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open([PHP_BINARY, $scriptFile], $descriptors, $pipes);
        self::assertNotFalse($process, 'Failed to start TLS proxy process');

        fclose($pipes[0]);

        // Читаем порт из stdout
        stream_set_blocking($pipes[1], false);
        $buffer = '';
        $start = microtime(true);
        while ((microtime(true) - $start) < 5.0) {
            $chunk = fread($pipes[1], 1024);
            if ($chunk !== false && $chunk !== '') {
                $buffer .= $chunk;
                if (preg_match('/^PORT:(\d+)\n/', $buffer, $m)) {
                    fclose($pipes[1]);
                    fclose($pipes[2]);
                    $this->tlsProxyProcess = $process;

                    return (int) $m[1];
                }
            }
            usleep(10000);
        }

        // diag: прочитать stderr перед тем как упасть
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_terminate($process, SIGKILL);
        proc_close($process);
        self::fail('TLS proxy did not start within timeout. stderr: ' . $stderr);
    }

    /**
     * Генерирует PHP-скрипт upstream TLS-прокси.
     */
    private function buildTlsProxyScript(string $certFile, string $keyFile, int $targetPort): string
    {
        $certFileSafe = addcslashes($certFile, "'");
        $keyFileSafe = addcslashes($keyFile, "'");

        // Верхняя граница жизни туннеля во встроенном прокси обязана покрывать
        // бюджет backpressure-чтения с запасом на установку туннеля: иначе на
        // медленном CI прокси оборвёт туннель посреди 16 МиБ (EOF → ложное
        // complete=false). Раньше здесь стояли жёсткие 30 с.
        $tunnelLifetimeSecs = (int) self::BACKPRESSURE_READ_BUDGET_SECS + 15;

        return <<<PHP
<?php

declare(strict_types=1);

\$certFile = '{$certFileSafe}';
\$keyFile = '{$keyFileSafe}';
\$targetPort = {$targetPort};

\$ctx = stream_context_create([
    'ssl' => [
        'local_cert' => \$certFile,
        'local_pk' => \$keyFile,
        'verify_peer' => false,
        'verify_peer_name' => false,
    ],
]);

// Слушаем PLAIN TCP: TLS-рукопожатие выполняется в дочернем процессе через
// stream_socket_enable_crypto(). Нельзя принимать ssl:// и потом форкать: закрытие
// TLS-стрима в родителе (fclose) шлёт close_notify и рвёт сессию для клиента,
// а унаследованный после fork TLS-state ненадёжен.
\$server = @stream_socket_server('tcp://127.0.0.1:0', \$errno, \$errstr, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, \$ctx);
if (\$server === false) {
    fwrite(STDERR, "TLS proxy: cannot start: \$errstr (\$errno)\n");
    exit(1);
}

\$addr = stream_socket_get_name(\$server, false);
\$port = (int) parse_url('tcp://' . (\$addr !== false ? \$addr : ''), PHP_URL_PORT);
echo "PORT:{\$port}\n";
flush();

while (true) {
    \$client = @stream_socket_accept(\$server, 60);
    if (\$client === false) {
        continue;
    }

    // Fork-per-client: параллельные CONNECT должны обслуживаться одновременно
    \$pid = pcntl_fork();
    if (\$pid === -1) {
        @fclose(\$client);
        continue;
    }

    if (\$pid === 0) {
        fclose(\$server);
        if (!stream_socket_enable_crypto(\$client, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
            @fclose(\$client);
            exit(0);
        }
        stream_set_blocking(\$client, true);

        \$request = '';
        \$start = microtime(true);
        while ((microtime(true) - \$start) < 5.0) {
            \$chunk = fread(\$client, 8192);
            if (\$chunk !== false && \$chunk !== '') {
                \$request .= \$chunk;
                if (str_contains(\$request, "\r\n\r\n")) {
                    break;
                }
            }
        }

        if (!preg_match('/^CONNECT\s+([^:]+):(\d+)/i', \$request, \$m)) {
            fwrite(\$client, "HTTP/1.1 400 Bad Request\r\n\r\n");
            @fclose(\$client);
            exit(0);
        }

        fwrite(\$client, "HTTP/1.1 200 Connection Established\r\n\r\n");

        \$target = @stream_socket_client('tcp://127.0.0.1:' . \$targetPort, \$errno, \$errstr, 5);
        if (\$target === false) {
            @fclose(\$client);
            exit(0);
        }

        \$startTime = time();
        while (true) {
            if (time() - \$startTime > {$tunnelLifetimeSecs}) {
                break;
            }
            \$read = [\$client, \$target];
            \$write = null;
            \$except = null;
            \$changed = @stream_select(\$read, \$write, \$except, 1);
            if (\$changed === false) {
                break;
            }
            if (\$changed === 0) {
                continue;
            }
            foreach (\$read as \$socket) {
                \$data = @fread(\$socket, 65536);
                if (\$data === false || \$data === '') {
                    break 2;
                }
                \$dest = (\$socket === \$client) ? \$target : \$client;
                @fwrite(\$dest, \$data);
            }
        }

        @fclose(\$target);
        @fclose(\$client);
        exit(0);
    }

    fclose(\$client);
}
PHP;
    }

    /**
     * Открывает CONNECT-туннель к target-серверу через мост.
     *
     * @param int $targetPort порт target-сервера
     * @param string|null $localUrl адрес моста в формате tcp://127.0.0.1:<port>;
     *                             null — URL основного моста теста ($this->bridge)
     * @param bool $smallRecvBuffer создать клиентский сокет с маленьким SO_RCVBUF
     *                             (для backpressure-тестов: буфер получателя заполняется
     *                             быстро и детерминированно)
     *
     * @return resource клиентский сокет туннеля (non-blocking)
     */
    private function openTunnel(int $targetPort, ?string $localUrl = null, bool $smallRecvBuffer = false)
    {
        $localUrl ??= str_replace('http://', 'tcp://', $this->bridge?->getLocalProxyUrl() ?? '');
        self::assertNotSame('', $localUrl);

        $context = $smallRecvBuffer
            ? stream_context_create(['socket' => ['so_rcvbuf' => 16384]])
            : null;
        $client = $context === null
            ? stream_socket_client($localUrl, $errno, $errstr, 5)
            : stream_socket_client($localUrl, $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $context);
        self::assertNotFalse($client, "Cannot connect to bridge: $errstr ($errno)");

        stream_set_blocking($client, true);
        fwrite($client, "CONNECT 127.0.0.1:{$targetPort} HTTP/1.1\r\n\r\n");

        $response = $this->readUntil($client, "\r\n\r\n", 5);
        self::assertStringContainsString('200', $response, 'CONNECT should return 200');

        stream_set_blocking($client, false);

        return $client;
    }

    /**
     * Выполняет HTTP-запрос через открытый туннель и читает ответ target-сервера.
     */
    private function requestHello(mixed $client): string
    {
        $request = "GET /hello HTTP/1.1\r\nHost: 127.0.0.1\r\nConnection: close\r\n\r\n";
        fwrite($client, $request);

        return $this->readUntil($client, 'HELLO_FROM_TARGET', 5);
    }

    /**
     * Fork-обработчик target-сервера, обслуживающий несколько соединений подряд.
     */
    private function forkTargetHandlerLoop(int $maxConnections): int
    {
        return $this->forkTargetHandler(function (mixed $client): void {
            $this->serveHelloRequest($client);
        }, $maxConnections);
    }

    /**
     * Детерминированный payload для backpressure-тестов: каждый 4096-байтный блок
     * начинается с порядкового номера — потеря любого куска меняет и размер, и хеш потока.
     */
    private function bulkPayload(int $blockCount): string
    {
        $payload = '';
        for ($i = 0; $i < $blockCount; $i++) {
            $payload .= sprintf('%08d', $i) . str_repeat('x', 4088);
        }

        return $payload;
    }

    /**
     * Fork-обработчик target-сервера: льёт payload в соединение целиком (blocking
     * fwrite с учётом частичных записей) и держит соединение открытым, пока тест читает.
     */
    private function forkBulkPayloadHandler(string $payload, float $lifetimeSecs): int
    {
        return $this->forkTargetHandler(function (mixed $client) use ($payload, $lifetimeSecs): void {
            stream_set_blocking($client, true);
            $offset = 0;
            $total = strlen($payload);
            while ($offset < $total) {
                $written = @fwrite($client, substr($payload, $offset, 65536));
                if ($written === false || $written === 0) {
                    return; // соединение умерло раньше времени
                }
                $offset += $written;
            }
            // Payload полностью ушёл в ядро: держим соединение, пока тест читает данные
            $deadline = microtime(true) + $lifetimeSecs;
            while (microtime(true) < $deadline && !feof($client)) {
                usleep(100_000);
            }
        }, 1);
    }

    /**
     * Читает из non-blocking сокета ровно $expectedBytes байт (или до EOF/таймаута).
     *
     * @return array{data: string, complete: bool}
     */
    private function readExact(mixed $socket, int $expectedBytes, float $timeoutSecs): array
    {
        $data = '';
        $deadline = microtime(true) + $timeoutSecs;
        while (strlen($data) < $expectedBytes) {
            if (microtime(true) >= $deadline) {
                break;
            }
            $chunk = @fread($socket, 262144);
            if ($chunk !== false && $chunk !== '') {
                $data .= $chunk;
                continue;
            }
            if (feof($socket)) {
                break; // EOF раньше всех ожидаемых байт
            }
            usleep(5_000);
        }

        return ['data' => $data, 'complete' => strlen($data) >= $expectedBytes];
    }

    /**
     * Fork-обработчик target-сервера в режиме keep-alive: принимает мусорные
     * чанки без ответа, отвечает на каждый завершённый запрос (\r\n\r\n).
     */
    private function forkTargetKeepAliveHandler(float $lifetimeSecs): int
    {
        return $this->forkTargetHandler(function (mixed $client) use ($lifetimeSecs): void {
            $deadline = microtime(true) + $lifetimeSecs;
            stream_set_blocking($client, false);
            while (microtime(true) < $deadline) {
                $request = $this->readUntil($client, "\r\n\r\n", 1.0);
                if (feof($client)) {
                    return;
                }
                if (str_contains($request, "\r\n\r\n")) {
                    @fwrite($client, $this->helloResponse());
                }
            }
        }, 1);
    }

    /**
     * Отвечает на один HTTP-запрос и закрывает соединение.
     */
    private function serveHelloRequest(mixed $client): void
    {
        // Терпение 10 с: под нагрузкой CI target-обработчик может получить запрос
        // позже, чем при локальном прогоне (см. CR-5 самопроверки задачи)
        $this->readUntil($client, "\r\n\r\n", 10);
        @fwrite($client, $this->helloResponse());
    }

    private function helloResponse(): string
    {
        $body = 'HELLO_FROM_TARGET';

        return "HTTP/1.1 200 OK\r\n"
            . "Content-Type: text/plain\r\n"
            . "Content-Length: " . strlen($body) . "\r\n"
            . "Connection: close\r\n"
            . "\r\n"
            . $body;
    }

    /**
     * Fork-обработчик target-сервера с настраиваемым поведением соединения.
     *
     * На каждое принятое соединение форкается отдельный процесс-обработчик —
     * соединения обслуживаются параллельно (это требование теста: запросы
     * могут приходить по разным туннелям в произвольные моменты).
     *
     * @param callable(resource): void $handler обработка одного соединения
     *
     * @return int PID дочернего процесса
     */
    private function forkTargetHandler(callable $handler, int $maxConnections): int
    {
        $pid = pcntl_fork();
        if ($pid === -1) {
            self::fail('pcntl_fork failed');
        }

        if ($pid === 0) {
            $accepted = 0;
            $deadline = microtime(true) + 15.0;
            while ($accepted < $maxConnections && microtime(true) < $deadline) {
                $client = @stream_socket_accept($this->targetServer, 3);
                if ($client === false) {
                    continue;
                }
                $connPid = pcntl_fork();
                if ($connPid === 0) {
                    $handler($client);
                    @fclose($client);
                    exit(0);
                }
                @fclose($client);
                $accepted++;
            }
            exit(0);
        }

        return $pid;
    }

    /**
     * Завершает fork-обработчик target-сервера.
     */
    private function stopTargetHandler(int $pid): void
    {
        if ($pid > 0) {
            @posix_kill($pid, SIGKILL);
        }
    }

    /**
     * Запускает bridge.php напрямую с отключённым pcntl_fork (fallback-режим runSelectLoop).
     *
     * @param string $bridgeScript абсолютный путь к Resources/bridge.php
     *
     * @return array{process: resource, pipes: array<int, resource>, port: int}
     */
    private function startBridgeProcessInFallbackMode(string $bridgeScript): array
    {
        $env = [
            'BRIDGE_UPSTREAM_HOST' => '127.0.0.1',
            'BRIDGE_UPSTREAM_PORT' => (string) $this->tlsProxyPort,
            'BRIDGE_AUTH_HEADER' => '',
            'BRIDGE_CONNECT_TIMEOUT' => '5',
            'BRIDGE_HOST' => '127.0.0.1',
            'BRIDGE_TLS_VERIFY' => '0',
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open(
            [PHP_BINARY, '-d', 'disable_functions=pcntl_fork', $bridgeScript],
            $descriptors,
            $pipes,
            null,
            $env,
        );
        self::assertNotFalse($process, 'Failed to start bridge process in fallback mode');

        fclose($pipes[0]);

        $port = $this->readBridgePort($pipes[1]);
        self::assertNotNull(
            $port,
            'Bridge (fallback mode) должен напечатать PORT:<number> в stdout',
        );

        return ['process' => $process, 'pipes' => $pipes, 'port' => $port];
    }

    /**
     * Останавливает fallback-процесс моста и закрывает его дескрипторы.
     *
     * @param array{process: resource, pipes: array<int, resource>, port: int} $fallback
     */
    private function stopFallbackBridgeProcess(array $fallback): void
    {
        proc_terminate($fallback['process'], SIGKILL);
        foreach ($fallback['pipes'] as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        proc_close($fallback['process']);
    }

    /**
     * Читает строку PORT:<number> из stdout процесса моста (таймаут 5 с).
     *
     * @param resource $stdout
     */
    private function readBridgePort($stdout): ?int
    {
        stream_set_blocking($stdout, false);
        $buffer = '';
        $start = microtime(true);
        while ((microtime(true) - $start) < 5.0) {
            $chunk = fread($stdout, 1024);
            if ($chunk !== false && $chunk !== '') {
                $buffer .= $chunk;
                if (preg_match('/^PORT:(\d+)\n/', $buffer, $m) === 1) {
                    return (int) $m[1];
                }
            }
            usleep(10_000);
        }

        return null;
    }

    /**
     * Живые дочерние процессы указанного процесса (pid => stat).
     *
     * @return array<int, string>
     */
    private function childProcessesOf(int $pid): array
    {
        $output = shell_exec('ps -eo pid=,ppid=,stat= 2>/dev/null');
        if (!is_string($output) || $output === '') {
            return [];
        }

        $children = [];
        foreach (explode("\n", $output) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = preg_split('/\s+/', $line) ?: [];
            if (count($parts) < 3) {
                continue;
            }
            if ((int) $parts[1] === $pid) {
                $children[(int) $parts[0]] = $parts[2];
            }
        }

        return $children;
    }

    /**
     * Читает из сокета пока не встретит $delimiter или не истечёт таймаут.
     */
    private function readUntil(mixed $socket, string $delimiter, float $timeoutSecs): string
    {
        $buffer = '';
        $start = microtime(true);
        while ((microtime(true) - $start) < $timeoutSecs) {
            $chunk = @fread($socket, 8192);
            if ($chunk !== false && $chunk !== '') {
                $buffer .= $chunk;
                if (str_contains($buffer, $delimiter)) {
                    return $buffer;
                }
            }
            usleep(10000);
        }

        return $buffer;
    }

    /**
     * Извлекает порт из server socket.
     */
    private function extractPort(mixed $socket): int
    {
        $addr = stream_socket_get_name($socket, false);
        self::assertNotFalse($addr);

        return (int) parse_url('tcp://' . $addr, PHP_URL_PORT);
    }
}
