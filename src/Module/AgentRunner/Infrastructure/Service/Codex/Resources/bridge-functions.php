<?php

/**
 * Функции HTTPS→HTTP прокси-моста (см. bridge.php).
 *
 * Отдельный файл без побочных эффектов: подключается точкой входа bridge.php
 * и включается напрямую юнит-тестами — сам bridge.php является standalone-скриптом
 * с выполняемым при подключении main-кодом, поэтому его в тестовый процесс
 * включить нельзя.
 *
 * @see bridge.php — архитектура моста, модель параллельности и конфигурация
 */

declare(strict_types=1);

const BRIDGE_DEFAULT_IDLE_TIMEOUT = 900;
const BRIDGE_CHUNK_SIZE = 65536;

// ─── Functions: server modes ───────────────────────────────────────────

/**
 * Основной режим (pcntl доступен): родитель только принимает соединения и раздаёт их
 * детям — один процесс на соединение. Родитель никогда не перекачивает данные туннеля.
 *
 * @param resource $server
 */
function runForkedAcceptLoop(
    $server,
    string $upstreamHost,
    int $upstreamPort,
    string $authHeader,
    int $connectTimeout,
    int $idleTimeoutSec,
): void {
    $childPids = [];

    if (function_exists('pcntl_signal')) {
        // Captured-копия с union-типом: psalm не моделирует fork, а в child-ветке
        // $server закрывается до запуска обработчика — guard ниже обязателен
        /** @var resource|closed-resource $serverForSignal */
        $serverForSignal = $server;
        // SIGTERM родителя → переслать детям и выйти: без «осиротевших» процессов моста
        pcntl_signal(SIGTERM, function () use (&$childPids, $serverForSignal): void {
            terminateChildProcesses($childPids);
            if (is_resource($serverForSignal)) {
                fclose($serverForSignal);
            }
            exit(0);
        });

        // SIGCHLD → реап завершившихся детей без блокировки: зомби не накапливаются
        if (function_exists('pcntl_waitpid')) {
            pcntl_signal(SIGCHLD, static function (): void {
                $status = 0;
                while (pcntl_waitpid(-1, $status, WNOHANG) > 0) {
                    // цикл до исчерпания завершившихся детей
                }
            });
        }

        pcntl_async_signals(true);
    }

    while (true) {
        reapChildProcesses($childPids);

        $client = @stream_socket_accept($server, 5);
        if ($client === false) {
            continue;
        }

        $pid = pcntl_fork();
        if ($pid === -1) {
            // fork недоступен (например, исчерпан лимит процессов): обслуживать туннель
            // inline в родителе нельзя — accept-цикл заблокировался бы на время туннеля,
            // то есть вернулся бы тот дефект, который устраняет process-per-connection.
            // Соединению отказываем явно, остальные туннели продолжают работать (TD-1).
            handleForkFailure($client, forkFailureReason());
            continue;
        }

        if ($pid === 0) {
            // ── Ребёнок: полный жизненный цикл одного соединения ──
            fclose($server);
            // Ребёнок унаследовал SIGTERM-обработчик со списком детей родителя:
            // сброс обязателен, иначе SIGTERM ребёнка убьёт чужие туннели-соседи
            $childPids = [];
            handleConnection($client, $upstreamHost, $upstreamPort, $authHeader, $connectTimeout, $idleTimeoutSec);
            exit(0);
        }

        // ── Родитель: копию клиентского сокета не держим, сразу идём в accept ──
        $childPids[] = $pid;
        fclose($client);
    }
}

/**
 * Fallback-режим (pcntl недоступен): единый stream_select над слушателем и всеми
 * активными туннелями. Туннели обслуживаются параллельно и не блокируют друг друга;
 * рукопожатие нового соединения выполняется при его accept (последовательно —
 * документированное ограничение режима, см. PHPDoc заголовка bridge.php).
 *
 * @param resource $server
 */
function runSelectLoop(
    $server,
    string $upstreamHost,
    int $upstreamPort,
    string $authHeader,
    int $connectTimeout,
    int $idleTimeoutSec,
): void {
    /**
     * Активные туннели (ключи с «дырами» после unset — поэтому array<int,...>, не list).
     *
     * @var array<int, array{client: resource, upstream: resource, activity: float, pending: array{client: string, upstream: string}, eof: array{client: bool, upstream: bool}}> $tunnels
     */
    $tunnels = [];

    while (true) {
        $read = [$server];
        $write = [];
        foreach ($tunnels as $tunnel) {
            [$tunnelRead, $tunnelWrite] = tunnelSelectSets($tunnel);
            $read = array_merge($read, $tunnelRead);
            $write = array_merge($write, $tunnelWrite);
        }
        $except = null;
        $changed = @stream_select($read, $write, $except, 1);
        if ($changed === false) {
            break;
        }

        foreach ($read as $socket) {
            if ($socket === $server) {
                $client = @stream_socket_accept($server, 0);
                if ($client === false) {
                    continue;
                }
                $tunnel = establishTunnel($client, $upstreamHost, $upstreamPort, $authHeader, $connectTimeout);
                if ($tunnel !== null) {
                    $tunnels[] = $tunnel;
                }
                continue;
            }
            $index = findTunnelSocketIndex($tunnels, $socket);
            if ($index === null) {
                continue;
            }
            $sourceKey = ($socket === $tunnels[$index]['client']) ? 'client' : 'upstream';
            $destKey = $sourceKey === 'client' ? 'upstream' : 'client';
            if (!readSourceIntoPending($socket, $sourceKey, $destKey, $tunnels[$index])) {
                closeTunnel($tunnels[$index]);
                unset($tunnels[$index]);
            }
        }

        foreach ($write as $socket) {
            $index = findTunnelSocketIndex($tunnels, $socket);
            if ($index === null) {
                continue;
            }
            $destKey = ($socket === $tunnels[$index]['client']) ? 'client' : 'upstream';
            if (!flushPending($destKey, $tunnels[$index])) {
                closeTunnel($tunnels[$index]);
                unset($tunnels[$index]);
            }
        }

        // Дочитка остатков TLS-рекордов, невидимых для stream_select (см.
        // drainTlsBufferedBytes): выполняется после каждой итерации select —
        // остаток мог остаться и после «готового» чтения этой же итерации.
        foreach (array_keys($tunnels) as $tunnelIndex) {
            if (!drainTlsBufferedBytes($tunnels[$tunnelIndex]['upstream'], $tunnels[$tunnelIndex])) {
                closeTunnel($tunnels[$tunnelIndex]);
                unset($tunnels[$tunnelIndex]);
            }
        }

        // Завершённые туннели: источник получил EOF, его направление уже осушено
        foreach ($tunnels as $i => $tunnel) {
            if (tunnelIsFinished($tunnel)) {
                closeTunnel($tunnel);
                unset($tunnels[$i]);
            }
        }

        // Idle-таймаут: нет трафика в обе стороны N секунд → туннель закрывается
        $now = microtime(true);
        foreach ($tunnels as $i => $tunnel) {
            if ($idleTimeoutSec > 0 && ($now - $tunnel['activity']) > $idleTimeoutSec) {
                closeTunnel($tunnel);
                unset($tunnels[$i]);
            }
        }
    }
}

// ─── Functions: fork failure ───────────────────────────────────────────

/**
 * Отказ в обслуживании одного соединения при неудачном pcntl_fork: диагностика
 * в stderr моста, клиенту — HTTP 503, его сокет закрывается. Родитель немедленно
 * возвращается в accept-цикл, остальные туннели продолжают работать.
 *
 * Обслуживать туннель inline в родителе нельзя: accept-цикл заблокировался бы
 * на всё время жизни туннеля — вернулся бы тот дефект (потеря параллельности),
 * который устраняет модель process-per-connection (TD-1 архитектурного ревью
 * от 2026-12-04). Клиент получает явный отказ вместо молчаливой деградации.
 *
 * @param resource $client
 * @param resource $logStream поток stderr моста (параметр — для проверки в тесте;
 *                            по умолчанию STDERR процесса)
 */
function handleForkFailure($client, string $reason, $logStream = STDERR): void
{
    @fwrite($logStream, "Bridge: pcntl_fork failed, connection refused with 503: {$reason}\n");
    @fwrite($client, "HTTP/1.1 503 Service Unavailable\r\n\r\n");
    @fclose($client);
}

/**
 * Причина последней ошибки pcntl (strerror + errno) для диагностики в stderr моста.
 *
 * Читается сразу после неудачного pcntl_fork — до любых других pcntl-операций,
 * которые могли бы перезаписать errno.
 */
function forkFailureReason(): string
{
    if (!function_exists('pcntl_get_last_error')) {
        return 'pcntl diagnostics unavailable';
    }

    $errno = pcntl_get_last_error();
    if ($errno === 0) {
        return 'pcntl diagnostics unavailable';
    }

    $message = function_exists('pcntl_strerror') ? pcntl_strerror($errno) : '';

    return trim($message . " (errno {$errno})");
}

// ─── Functions: connection handling ────────────────────────────────────

/**
 * Полный жизненный цикл одного соединения: CONNECT-рукопожатие с upstream
 * и двунаправленная пересылка до EOF/ошибки/idle-таймаута.
 *
 * @param resource $client
 */
function handleConnection(
    $client,
    string $upstreamHost,
    int $upstreamPort,
    string $authHeader,
    int $connectTimeout,
    int $idleTimeoutSec,
): void {
    $tunnel = establishTunnel($client, $upstreamHost, $upstreamPort, $authHeader, $connectTimeout);
    if ($tunnel === null) {
        return; // establishTunnel уже отправил ошибку и закрыл сокеты
    }

    forwardTunnel($client, $tunnel['upstream'], $idleTimeoutSec);

    fclose($tunnel['upstream']);
    fclose($client);
}

/**
 * CONNECT-рукопожатие: читает запрос клиента, подключается к upstream через TLS,
 * пересылает CONNECT и возвращает upstream-сокет установленного туннеля.
 * При любой ошибке отправляет HTTP-ошибку клиенту, закрывает сокеты и возвращает null.
 *
 * @param resource $client
 *
 * @return array{client: resource, upstream: resource, activity: float, pending: array{client: string, upstream: string}, eof: array{client: bool, upstream: bool}}|null
 */
function establishTunnel(
    $client,
    string $upstreamHost,
    int $upstreamPort,
    string $authHeader,
    int $connectTimeout,
): ?array {
    // ── Читаем CONNECT-запрос (non-blocking, короткий timeout) ──

    stream_set_blocking($client, false);

    $request = '';
    $start = microtime(true);
    while ((microtime(true) - $start) < 5.0) {
        $chunk = fread($client, 8192);
        if ($chunk !== false && $chunk !== '') {
            $request .= $chunk;
            if (str_contains($request, "\r\n\r\n")) {
                break;
            }
        }
        if (function_exists('pcntl_signal_dispatch')) {
            pcntl_signal_dispatch();
        }
        usleep(5000);
    }

    if (!preg_match('/^CONNECT\s+([^:]+):(\d+)\s+HTTP/i', $request, $m)) {
        fwrite($client, "HTTP/1.1 400 Bad Request\r\n\r\n");
        @fclose($client);
        return null;
    }

    $targetHost = $m[1];
    $targetPort = (int) $m[2];

    // ── TLS connect к upstream HTTPS-прокси ──

    $verifyTls = getenv('BRIDGE_TLS_VERIFY') !== '0';

    $sslOptions = [
        'verify_peer' => $verifyTls,
        'verify_peer_name' => $verifyTls,
    ];

    $caFile = getenv('BRIDGE_CA_FILE');
    if ($caFile !== false && $caFile !== '' && file_exists($caFile)) {
        $sslOptions['cafile'] = $caFile;
    }

    $ctx = stream_context_create(['ssl' => $sslOptions]);

    $upstream = @stream_socket_client(
        'tls://' . $upstreamHost . ':' . $upstreamPort,
        $errno,
        $errstr,
        $connectTimeout,
        STREAM_CLIENT_CONNECT,
        $ctx,
    );

    if ($upstream === false) {
        fwrite($client, "HTTP/1.1 502 Bad Gateway\r\n\r\n");
        @fclose($client);
        return null;
    }

    // ── Отправляем CONNECT через upstream прокси ──

    $connectRequest = "CONNECT {$targetHost}:{$targetPort} HTTP/1.1\r\n"
        . "Host: {$targetHost}:{$targetPort}\r\n";
    if ($authHeader !== '') {
        $connectRequest .= $authHeader . "\r\n";
    }
    $connectRequest .= "\r\n";

    fwrite($upstream, $connectRequest);

    // Читаем ответ upstream (non-blocking, короткий timeout)
    stream_set_blocking($upstream, false);

    $response = '';
    $start = microtime(true);
    while ((microtime(true) - $start) < 10.0) {
        $chunk = fread($upstream, 8192);
        if ($chunk !== false && $chunk !== '') {
            $response .= $chunk;
            if (str_contains($response, "\r\n\r\n")) {
                break;
            }
        }
        usleep(5000);
    }

    if (!str_contains($response, '200')) {
        fwrite($client, "HTTP/1.1 502 Bad Gateway\r\n\r\n");
        @fclose($upstream);
        @fclose($client);
        return null;
    }

    // ── 200 Connection Established → туннель установлен ──

    fwrite($client, "HTTP/1.1 200 Connection Established\r\n\r\n");

    return newTunnelState($client, $upstream);
}

/**
 * Двунаправленная пересылка по установленному туннелю: stream_select над обеими
 * сторонами, завершение по EOF/ошибке любой из сторон либо по idle-таймауту
 * (нет трафика в ОБЕ стороны $idleTimeoutSec секунд; 0 — без idle-лимита).
 *
 * Запись ведётся через per-direction pending-буфер (см. newTunnelState): частичная
 * запись fwrite на non-blocking потоке не теряет остаток — он дописывается, когда
 * получатель снова готов принимать. Чтение из источника приостановлено, пока буфер
 * его направления не опустеет (backpressure).
 *
 * @param resource $client
 * @param resource $upstream
 */
function forwardTunnel($client, $upstream, int $idleTimeoutSec): void
{
    stream_set_blocking($client, false);
    stream_set_blocking($upstream, false);

    $tunnel = newTunnelState($client, $upstream);

    while (true) {
        [$read, $write] = tunnelSelectSets($tunnel);
        if ($read === [] && $write === []) {
            return;
        }
        $except = null;
        $changed = @stream_select($read, $write, $except, 1);
        if ($changed === false) {
            return;
        }

        foreach ($read as $source) {
            $sourceKey = ($source === $client) ? 'client' : 'upstream';
            $destKey = $sourceKey === 'client' ? 'upstream' : 'client';
            if (!readSourceIntoPending($source, $sourceKey, $destKey, $tunnel)) {
                return;
            }
        }

        foreach ($write as $dest) {
            $destKey = ($dest === $client) ? 'client' : 'upstream';
            if (!flushPending($destKey, $tunnel)) {
                return;
            }
        }

        // Дочитка остатков TLS-рекордов, невидимых для stream_select (см.
        // drainTlsBufferedBytes): выполняется после каждой итерации select —
        // остаток мог остаться и после «готового» чтения этой же итерации.
        if (!drainTlsBufferedBytes($tunnel['upstream'], $tunnel)) {
            return;
        }

        if (tunnelIsFinished($tunnel)) {
            return;
        }

        if ($idleTimeoutSec > 0 && (microtime(true) - $tunnel['activity']) > $idleTimeoutSec) {
            return;
        }
    }
}

/**
 * Начальное состояние туннеля (единая форма для fork- и fallback-режимов).
 *
 * pending — per-direction буфер записи, ключ — ПОЛУЧАТЕЛЬ ('client'|'upstream'):
 * данные, прочитанные из источника, но ещё не записанные получателю. eof — флаг
 * EOF источника, ключ — ИСТОЧНИК. Backpressure: пока pending[$dest] не пуст,
 * источник этого направления не читается (сокет вне read-набора stream_select).
 *
 * @param resource $client
 * @param resource $upstream
 *
 * @return array{client: resource, upstream: resource, activity: float, pending: array{client: string, upstream: string}, eof: array{client: bool, upstream: bool}}
 */
function newTunnelState($client, $upstream): array
{
    return [
        'client' => $client,
        'upstream' => $upstream,
        'activity' => microtime(true),
        'pending' => ['client' => '', 'upstream' => ''],
        'eof' => ['client' => false, 'upstream' => false],
    ];
}

/**
 * Готовит read/write-наборы stream_select для туннеля.
 *
 * Источник входит в read-набор только при пустом буфере своего направления
 * (backpressure) и отсутствии зафиксированного EOF; получатель с непустым буфером
 * входит в write-набор — остаток допишется, когда он готов принимать.
 *
 * @param array{client: resource, upstream: resource, activity: float, pending: array{client: string, upstream: string}, eof: array{client: bool, upstream: bool}} $tunnel
 *
 * @return array{0: list<resource>, 1: list<resource>}
 */
function tunnelSelectSets(array $tunnel): array
{
    $read = [];
    $write = [];

    // client → upstream: читаем из клиента, пока pending['upstream'] пуст
    if (!$tunnel['eof']['client'] && $tunnel['pending']['upstream'] === '') {
        $read[] = $tunnel['client'];
    }
    // upstream → client: читаем из upstream, пока pending['client'] пуст
    if (!$tunnel['eof']['upstream'] && $tunnel['pending']['client'] === '') {
        $read[] = $tunnel['upstream'];
    }
    if ($tunnel['pending']['client'] !== '') {
        $write[] = $tunnel['client'];
    }
    if ($tunnel['pending']['upstream'] !== '') {
        $write[] = $tunnel['upstream'];
    }

    return [$read, $write];
}

/**
 * Туннель завершён: одна из сторон получила EOF, а оба pending-буфера осушены —
 * всё, что удалось прочитать, доставлено получателям, туннель можно закрывать.
 *
 * Встречное направление после EOF дожидается осушения: так хвост данных (например,
 * конец ответа upstream после FIN клиента) не выбрасывается при закрытии.
 *
 * @param array{client: resource, upstream: resource, activity: float, pending: array{client: string, upstream: string}, eof: array{client: bool, upstream: bool}} $tunnel
 */
function tunnelIsFinished(array $tunnel): bool
{
    return ($tunnel['eof']['client'] || $tunnel['eof']['upstream'])
        && $tunnel['pending']['client'] === ''
        && $tunnel['pending']['upstream'] === '';
}

/**
 * Читает доступные данные из источника в pending-буфер его направления и сразу
 * пробует записать их получателю. Вызывается только при пустом буфере направления:
 * предохранитель обратного давления (backpressure — торможение источника при
 * занятом получателе) в tunnelSelectSets не включает источник в read-набор
 * select, а drainTlsBufferedBytes не пробует читать при непустом pending —
 * переполнения буфера не бывает.
 *
 * @param resource $source
 * @param 'client'|'upstream' $sourceKey
 * @param 'client'|'upstream' $destKey
 * @param array{client: resource, upstream: resource, activity: float, pending: array{client: string, upstream: string}, eof: array{client: bool, upstream: bool}} $tunnel
 * @param null|int &$readLen [out] сколько байт прочитано за этот вызов (null — данных не было);
 *        нужен для дочитки остатка TLS-рекорда в drainTlsBufferedBytes
 *
 * @return bool false — туннель нужно закрыть (EOF источника при пустом буфере
 *              направления или ошибка записи получателя)
 */
function readSourceIntoPending($source, string $sourceKey, string $destKey, array &$tunnel, ?int &$readLen = null): bool
{
    $data = @fread($source, BRIDGE_CHUNK_SIZE);
    if ($data === false) {
        return true; // non-blocking: данных сейчас нет — не фатально
    }
    if ($data === '') {
        if (!feof($source)) {
            return true; // нет данных, но и не EOF (например, TLS-контрольные кадры)
        }
        $tunnel['eof'][$sourceKey] = true;

        // EOF: закрываем туннель, когда оба направления осушены
        // (встречный pending может ещё нести данные — см. tunnelIsFinished)
        return tunnelIsFinished($tunnel);
    }

    $tunnel['activity'] = microtime(true);
    $tunnel['pending'][$destKey] .= $data;
    $readLen = strlen($data);

    return flushPending($destKey, $tunnel);
}

/**
 * Дочитывает расшифрованные байты, невидимые для stream_select().
 *
 * stream_select() наблюдает только TCP-сокет под TLS-стримом. Когда TLS-рекорд
 * больше читаемого блока потока (8192 байта по умолчанию), OpenSSL отдаёт его
 * по частям: непрочитанный остаток лежит во внутреннем буфере OpenSSL и НЕ
 * делает сокет готовым к чтению (класс проблем «SSL buffered data not triggering
 * stream_select» — буферизованные OpenSSL байты не переводят TCP-сокет в
 * read-ready). Если апстрим после такого рекорда замолкает (TCP опустел),
 * остаток без дочитки застревает навсегда: туннель простаивает при живом
 * соединении, а передача останавливается.
 *
 * На тестовом харнессе проекта (PHP↔PHP TLS, PHP 8.4–8.5) это явление
 * не воспроизводится: select объявляет готовым сокет и с остатком рекорда
 * во внутреннем буфере OpenSSL (PHP при чтении проверяет SSL_pending).
 * Дочитка — страховка от класса проблем для TLS-источников с рекордами
 * больше читаемого блока потока; детерминированное покрытие контракта даёт
 * юнит-тест BridgeDrainTlsBufferedBytesTest.
 *
 * Дочитка выполняется после каждой итерации select, а не только при «молчащем»
 * upstream: остаток мог остаться и после чтения, которое select объявил готовым
 * (fread забрал половину рекорда). Предохранитель обратного давления
 * (backpressure): направление upstream не читается, пока pending['client']
 * непуст — иначе (а) буфер получателя растёт вместо торможения источника,
 * (б) EOF upstream при недоставленном pending вернул бы false и закрыл бы
 * туннель вместе с недоставленным буфером. Остаток дочитывается, как только
 * направление разблокируется (следующая итерация select). Пробное чтение
 * non-blocking потока не блокируется и не теряет данные; пустое чтение без EOF
 * безвредно (readSourceIntoPending ничего не меняет). Повторяем, пока чтения
 * возвращают данные и pending осушён: fread на сокетном потоке отдаёт не больше
 * read-chunk потока (8192 байта), поэтому рекорд 16384 дочитывается за два
 * чтения — критерий «пока читается», а не «пока читается полный блок».
 *
 * @param resource $upstream
 * @param array{client: resource, upstream: resource, activity: float, pending: array{client: string, upstream: string}, eof: array{client: bool, upstream: bool}} &$tunnel
 *        состояние туннеля, обновляется по ссылке
 *
 * @return bool false — туннель нужно закрыть (EOF upstream при осушенном
 *              pending['client'] и непустом встречном pending; семантика
 *              readSourceIntoPending)
 */
function drainTlsBufferedBytes($upstream, array &$tunnel): bool
{
    // Предохранитель обратного давления (backpressure): направление к клиенту
    // занято недоставленными байтами — upstream не читаем.
    if ($tunnel['eof']['upstream'] || $tunnel['pending']['client'] !== '') {
        return true;
    }

    do {
        $readLen = null;
        if (!readSourceIntoPending($upstream, 'upstream', 'client', $tunnel, $readLen)) {
            return false;
        }
    } while ($readLen > 0 && $tunnel['pending']['client'] === '');

    return true;
}

/**
 * Пытается целиком записать pending-буфер получателя (non-blocking).
 *
 * Ключевой контракт (регрессия CR-1): fwrite на non-blocking потоке при неполном
 * буфере получателя записывает ЧАСТЬ данных и возвращает их количество; при полном
 * буфере возвращает 0 (подтверждено пробой на plain TCP и TLS, PHP 8.5). Остаток
 * остаётся в буфере и дописывается, когда сокет-получатель появится в write-наборе
 * stream_select. false — реальная ошибка записи (сокет мёртв).
 *
 * @param 'client'|'upstream' $destKey
 * @param array{client: resource, upstream: resource, activity: float, pending: array{client: string, upstream: string}, eof: array{client: bool, upstream: bool}} $tunnel
 *
 * @return bool false — ошибка записи, туннель нужно закрыть
 */
function flushPending(string $destKey, array &$tunnel): bool
{
    $pending = &$tunnel['pending'][$destKey];
    if ($pending === '') {
        return true;
    }

    $written = @fwrite($tunnel[$destKey], $pending);
    if ($written === false) {
        return false;
    }
    if ($written === 0) {
        return true; // буфер получателя полон — ждём write-ready
    }

    $tunnel['activity'] = microtime(true);
    $pending = ($written === strlen($pending)) ? '' : substr($pending, $written);

    return true;
}

/**
 * Закрывает оба сокета туннеля.
 *
 * @param array{client: resource, upstream: resource, activity: float, pending: array{client: string, upstream: string}, eof: array{client: bool, upstream: bool}} $tunnel
 */
function closeTunnel(array $tunnel): void
{
    @fclose($tunnel['client']);
    @fclose($tunnel['upstream']);
}

/**
 * Ищет индекс туннеля по одному из его сокетов.
 *
 * @param array<int, array{client: resource, upstream: resource, activity: float, pending: array{client: string, upstream: string}, eof: array{client: bool, upstream: bool}}> $tunnels
 * @param resource $socket
 */
function findTunnelSocketIndex(array $tunnels, $socket): ?int
{
    foreach ($tunnels as $i => $tunnel) {
        if ($socket === $tunnel['client'] || $socket === $tunnel['upstream']) {
            return $i;
        }
    }

    return null;
}

// ─── Functions: child process reaping ──────────────────────────────────

/**
 * Периодическая зачистка завершившихся детей (дубль SIGCHLD-обработчика:
 * покрывает случай, когда async-сигнал не был доставлен в блокирующий accept).
 *
 * @param array<int, int> $childPids
 */
function reapChildProcesses(array &$childPids): void
{
    if (!function_exists('pcntl_waitpid')) {
        return;
    }

    $status = 0;
    foreach ($childPids as $i => $pid) {
        // > 0 — ребёнок завершён и реапнут; -1 — уже реапнут SIGCHLD-обработчиком
        if (pcntl_waitpid($pid, $status, WNOHANG) !== 0) {
            unset($childPids[$i]);
        }
    }
}

/**
 * Пересылает SIGTERM всем активным детям родителя — при остановке моста
 * не остаётся «осиротевших» процессов-туннелей.
 *
 * @param array<int, int> $childPids
 */
function terminateChildProcesses(array &$childPids): void
{
    if (!function_exists('posix_kill')) {
        return;
    }

    foreach ($childPids as $pid) {
        @posix_kill($pid, SIGTERM);
    }
}
