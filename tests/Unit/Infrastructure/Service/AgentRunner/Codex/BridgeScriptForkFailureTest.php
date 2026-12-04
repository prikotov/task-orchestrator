<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Infrastructure\Service\AgentRunner\Codex;

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Codex\HttpsProxyBridge;

use function forkFailureReason;
use function handleForkFailure;

/**
 * Unit-тест функций моста, отвечающих за отказ соединения при неудачном
 * pcntl_fork (TD-1 архитектурного ревью от 2026-12-04): клиент получает
 * явный HTTP 503 вместо молчаливой inline-деградации родителя.
 *
 * bridge.php — standalone-скрипт с выполняемым при подключении main-кодом,
 * поэтому в тестовый процесс включается только его «библиотечная» часть —
 * bridge-functions.php рядом (функции и константы без побочных эффектов).
 *
 * Реальный отказ pcntl_fork надёжно не симулируется: подмена встроенной функции
 * невозможна, а RLIMIT_NPROC считается по всему UID и опасен для машины теста.
 * Поэтому контракт «fork исчерпан → 503, сокет закрыт, причина в stderr»
 * проверяется на уровне выделенной функции handleForkFailure; непрерывность
 * accept-цикла (continue после отказа) — на уровне код-ревью: вызов не содержит
 * обслуживающих операций, родитель сразу возвращается в stream_socket_accept.
 */
#[CoversFunction('handleForkFailure')]
#[CoversFunction('forkFailureReason')]
final class BridgeScriptForkFailureTest extends TestCase
{
    protected function setUp(): void
    {
        $functionsFile = dirname((string) (new \ReflectionClass(HttpsProxyBridge::class))->getFileName())
            . '/Resources/bridge-functions.php';
        self::assertFileExists($functionsFile);

        require_once $functionsFile;
    }

    #[Test]
    public function handleForkFailureRespondsWith503ClosesSocketAndLogsReason(): void
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        self::assertNotFalse($pair, 'Cannot create socket pair');
        [$client, $peer] = $pair;

        $logStream = fopen('php://memory', 'rb+');
        self::assertNotFalse($logStream);

        handleForkFailure($client, 'Resource temporarily unavailable (errno 11)', $logStream);

        // Клиентский сокет закрыт — соединение не обслуживается
        self::assertFalse(is_resource($client), 'Клиентский сокет должен быть закрыт после отказа');

        // Пир получает HTTP 503 и затем EOF (закрытие стороны клиента)
        stream_set_blocking($peer, false);
        $response = '';
        $deadline = microtime(true) + 2.0;
        while (microtime(true) < $deadline && !feof($peer)) {
            $chunk = fread($peer, 8192);
            if (is_string($chunk) && $chunk !== '') {
                $response .= $chunk;
                continue;
            }
            usleep(5_000);
        }

        self::assertStringContainsString('HTTP/1.1 503 Service Unavailable', $response);

        // Причина отказа записана в stderr моста (здесь — в подменённый поток)
        rewind($logStream);
        $log = stream_get_contents($logStream);
        self::assertIsString($log);
        self::assertStringContainsString('pcntl_fork failed', $log);
        self::assertStringContainsString('errno 11', $log);

        fclose($logStream);
        fclose($peer);
    }

    #[Test]
    public function forkFailureReasonIncludesStrerrorAndErrno(): void
    {
        if (!function_exists('pcntl_get_last_error')) {
            self::markTestSkipped('Расширение pcntl недоступно');
        }

        // Детерминированная pcntl-ошибка: waitpid по несуществующему PID → ECHILD.
        // forkFailureReason читает errno последней pcntl-операции — ровно так же,
        // как после неудачного pcntl_fork в accept-цикле моста.
        $status = 0;
        pcntl_waitpid(999999999, $status, WNOHANG);
        $errno = pcntl_get_last_error();
        self::assertNotSame(0, $errno, 'Ожидается зафиксированная pcntl-ошибка (ECHILD)');

        $reason = forkFailureReason();

        self::assertSame(
            trim(pcntl_strerror($errno) . " (errno {$errno})"),
            $reason,
            'Причина отказа должна содержать strerror и errno последней pcntl-ошибки',
        );
        self::assertStringContainsString('errno', $reason);
    }
}
