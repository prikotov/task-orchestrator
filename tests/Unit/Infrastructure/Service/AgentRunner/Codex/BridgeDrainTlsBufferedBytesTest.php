<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Infrastructure\Service\AgentRunner\Codex;

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Codex\HttpsProxyBridge;

use function drainTlsBufferedBytes;
use function newTunnelState;

/**
 * Unit-тест контракта дочитки TLS-остатков drainTlsBufferedBytes
 * (TASK-fix-proxy-bridge-slow-reader-stall, фикс-раунд по ревью B-1/B-2).
 *
 * Дочитка существует, чтобы спасать расшифрованные байты, невидимые для
 * stream_select (остаток TLS-рекорда во внутреннем буфере OpenSSL). Но она
 * НЕ должна нарушать два инварианта моста:
 *
 * 1. Обратное давление (backpressure — торможение источника при занятом
 *    получателе): направление upstream не читается, пока pending['client']
 *    непуст. Иначе буфер получателя растёт вместо торможения источника,
 *    а чтение реальных данных обновляет activity и не даёт сработать
 *    idle-таймауту при мёртвом читателе.
 * 2. EOF при недоставленном буфере не закрывает туннель: без guard'а дочитка
 *    доходит до EOF-ветки readSourceIntoPending (она возвращает false при
 *    непустом встречном pending), вызывающий код трактует это как «закрыть
 *    туннель» — недоставленный буфер выбрасывается (потеря хвоста).
 *
 * Проверяется на plain UNIX socket-парах: ветки guard/EOF/чтения функции не
 * зависят от TLS (TLS-специфична только причина вызова — остаток в буфере
 * OpenSSL, что на сокет-парах моделируется «данными, не объявленными
 * select'ом»: select просто не запускается, читается напрямую).
 *
 * Детерминированное интеграционное воспроизведение самого феномена TLS-остатка
 * (нужно, чтобы рекорд целиком пришёл в OpenSSL до первого fread) — задача
 * техдолга; интеграционный тест целевого пути — нагрузочный детектор.
 */
#[CoversFunction('drainTlsBufferedBytes')]
final class BridgeDrainTlsBufferedBytesTest extends TestCase
{
    protected function setUp(): void
    {
        $functionsFile = dirname((string) (new \ReflectionClass(HttpsProxyBridge::class))->getFileName())
            . '/Resources/bridge-functions.php';
        self::assertFileExists($functionsFile);

        require_once $functionsFile;
    }

    #[Test]
    public function guardDoesNotReadUpstreamWhilePendingToClientIsNotEmpty(): void
    {
        [$upstream, $upstreamPeer] = $this->createNonBlockingPair();
        $this->writeAndAwaitReadable($upstreamPeer, 'payload-block', $upstream);

        [$client, $clientPeer] = $this->createClientSide();
        $tunnel = newTunnelState($client, $upstream);
        $tunnel['pending']['client'] = 'undelivered-bytes';
        $activityBefore = $tunnel['activity'];

        $result = drainTlsBufferedBytes($upstream, $tunnel);

        // Туннель не закрывается, буфер получателя не тронут, активность не обновлена
        // (чтения не было — idle-таймаут при мёртвом читателе срабатывает как прежде)
        self::assertTrue($result, 'Guard backpressure не должен закрывать туннель');
        self::assertSame('undelivered-bytes', $tunnel['pending']['client']);
        self::assertFalse($tunnel['eof']['upstream']);
        self::assertSame($activityBefore, $tunnel['activity']);

        // Данные upstream остались непрочитанными: источник заторможен, а не «всосан»
        $leftover = @fread($upstream, 65536);
        self::assertSame('payload-block', $leftover);

        fclose($upstreamPeer);
        fclose($upstream);
        fclose($client);
        fclose($clientPeer);
    }

    #[Test]
    public function eofUpstreamWithUndeliveredPendingDoesNotCloseTunnel(): void
    {
        [$upstream, $upstreamPeer] = $this->createNonBlockingPair();
        // Доводим upstream до EOF (источник закрылся), tunnel об этом ещё не знает
        fwrite($upstreamPeer, 'tail');
        fclose($upstreamPeer);
        while (!feof($upstream)) {
            @fread($upstream, 65536);
        }

        [$client, $clientPeer] = $this->createClientSide();
        $tunnel = newTunnelState($client, $upstream);
        $tunnel['pending']['client'] = 'undelivered-bytes';

        $result = drainTlsBufferedBytes($upstream, $tunnel);

        // Раньше (до guard'а) дочитка попадала в EOF-ветку readSourceIntoPending,
        // получала false и закрывала туннель вместе с недоставленным буфером
        self::assertTrue($result, 'EOF upstream при недоставленном pending не должен закрывать туннель');
        self::assertSame('undelivered-bytes', $tunnel['pending']['client'], 'Буфер не должен выбрасываться');
        self::assertFalse($tunnel['eof']['upstream'], 'Чтения быть не должно — EOF-флаг не ставится');

        fclose($upstream);
        fclose($client);
        fclose($clientPeer);
    }

    #[Test]
    public function drainsBufferedBytesAndDeliversThemWhenDirectionIsFree(): void
    {
        [$upstream, $upstreamPeer] = $this->createNonBlockingPair();
        // 20000 байт > read-chunk потока (8192): проверяет цикл многократного чтения
        $payload = str_repeat('d', 20000);
        $this->writeAndAwaitReadable($upstreamPeer, $payload, $upstream);

        [$client, $clientPeer] = $this->createClientSide();
        $tunnel = newTunnelState($client, $upstream);

        $result = drainTlsBufferedBytes($upstream, $tunnel);

        // flushPending доставляет прочитанное сразу — в pending ничего не задержалось
        self::assertTrue($result);
        self::assertSame('', $tunnel['pending']['client']);
        self::assertSame(
            strlen($payload),
            $this->readAvailable($clientPeer, strlen($payload)),
            'Вся дочитанная порция должна быть доставлена клиенту немедленно',
        );

        fclose($upstreamPeer);
        fclose($upstream);
        fclose($client);
        fclose($clientPeer);
    }

    #[Test]
    public function backpressureLimitsDrainToSingleBlockWhenReceiverBufferIsFull(): void
    {
        [$upstream, $upstreamPeer] = $this->createNonBlockingPair();
        // Много данных upstream: без guard'а дочитка «всасывала» бы их в pending
        // на каждом вызове (проба ревью: 8192 → 16384 → 24576 и дальше)
        $payload = str_repeat('u', 100000);
        $this->writeAndAwaitReadable($upstreamPeer, $payload, $upstream);

        [$client, $clientPeer] = $this->createClientSide();
        $tunnel = newTunnelState($client, $upstream);
        $this->fillSendBuffer($client);

        $result = drainTlsBufferedBytes($upstream, $tunnel);

        // Первое чтение не поместилось в буфер получателя — pending стал непустым,
        // и цикл обязан остановиться (направление занято), а не читать дальше
        self::assertTrue($result);
        self::assertNotSame('', $tunnel['pending']['client'], 'Данные первого чтения ждут доставки');
        self::assertLessThan(
            strlen($payload),
            strlen($tunnel['pending']['client']),
            'Дочитка не должна всасывать источник при занятом получателе',
        );

        // Повторный вызов при занятом направлении — ничего не читает и не закрывает
        $pendingBefore = $tunnel['pending']['client'];
        self::assertTrue(drainTlsBufferedBytes($upstream, $tunnel));
        self::assertSame($pendingBefore, $tunnel['pending']['client']);

        fclose($upstreamPeer);
        fclose($upstream);
        fclose($client);
        fclose($clientPeer);
    }

    #[Test]
    public function trialReadWithoutDataIsHarmless(): void
    {
        [$upstream, $upstreamPeer] = $this->createNonBlockingPair();
        [$client, $clientPeer] = $this->createClientSide();
        $tunnel = newTunnelState($client, $upstream);
        $activityBefore = $tunnel['activity'];

        $result = drainTlsBufferedBytes($upstream, $tunnel);

        // Пустое чтение без EOF ничего не меняет: activity не обновляется —
        // idle-таймаут «нет трафика N секунд» работает как прежде
        self::assertTrue($result);
        self::assertSame('', $tunnel['pending']['client']);
        self::assertFalse($tunnel['eof']['upstream']);
        self::assertSame($activityBefore, $tunnel['activity']);

        fclose($upstreamPeer);
        fclose($upstream);
        fclose($client);
        fclose($clientPeer);
    }

    #[Test]
    public function eofUpstreamWithEmptyPendingMarksEofAndFinishesTunnel(): void
    {
        [$upstream, $upstreamPeer] = $this->createNonBlockingPair();
        fwrite($upstreamPeer, 'tail');
        fclose($upstreamPeer);
        while (!feof($upstream)) {
            @fread($upstream, 65536);
        }

        [$client, $clientPeer] = $this->createClientSide();
        $tunnel = newTunnelState($client, $upstream);

        $result = drainTlsBufferedBytes($upstream, $tunnel);

        // Штатное завершение: EOF при осушенных буферах — туннель можно закрывать
        self::assertTrue($result);
        self::assertTrue($tunnel['eof']['upstream']);
        self::assertSame('', $tunnel['pending']['client']);

        fclose($upstream);
        fclose($client);
        fclose($clientPeer);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    /**
     * UNIX socket-пара; первая сторона — non-blocking (как upstream в мосте).
     *
     * @return array{0: resource, 1: resource}
     */
    private function createNonBlockingPair(): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        self::assertNotFalse($pair, 'Cannot create socket pair');
        stream_set_blocking($pair[0], false);

        return [$pair[0], $pair[1]];
    }

    /**
     * Сторона «клиента» моста: [сокет туннеля (туда пишет flushPending), peer (оттуда читает тест)].
     *
     * @return array{0: resource, 1: resource}
     */
    private function createClientSide(): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        self::assertNotFalse($pair, 'Cannot create socket pair');
        stream_set_blocking($pair[0], false);

        return [$pair[0], $pair[1]];
    }

    /**
     * Пишет данные в peer и детерминированно ждёт готовность upstream к чтению
     * (эмуляция «данные лежат в буфере, но select о них не объявлял»).
     *
     * @param resource $peer
     * @param resource $stream
     */
    private function writeAndAwaitReadable($peer, string $data, $stream): void
    {
        self::assertSame(strlen($data), fwrite($peer, $data));
        $read = [$stream];
        $write = null;
        $except = null;
        self::assertSame(1, @stream_select($read, $write, $except, 5), 'Данные должны доехать до ядра за 5 с');
    }

    /**
     * Забивает send-буфер сокета: fwrite возвращает 0/частично — буфер полон
     * (моделирует «медленного читателя»).
     *
     * @param resource $stream
     */
    private function fillSendBuffer($stream): void
    {
        $block = str_repeat('b', 65536);
        $written = 0;
        do {
            $w = @fwrite($stream, $block);
            $written += (int) $w;
            self::assertLessThan(32 * 1024 * 1024, $written, 'Send-буфер не заполнился — есть читатель?');
        } while ($w === strlen($block));
    }

    /**
     * Читает из сокета до ожидаемого объёма (с таймаутом) и возвращает прочитанное.
     *
     * @param resource $stream
     */
    private function readAvailable($stream, int $expectedBytes): int
    {
        $data = '';
        $deadline = microtime(true) + 5.0;
        while (strlen($data) < $expectedBytes && microtime(true) < $deadline) {
            $read = [$stream];
            $write = null;
            $except = null;
            if (@stream_select($read, $write, $except, 1) !== 1) {
                continue;
            }
            $chunk = @fread($stream, 65536);
            if (is_string($chunk) && $chunk !== '') {
                $data .= $chunk;
            }
        }

        return strlen($data);
    }
}
