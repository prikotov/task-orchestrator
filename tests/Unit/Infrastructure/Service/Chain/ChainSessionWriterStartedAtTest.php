<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Infrastructure\Service\Chain;

use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\DynamicLoopBudgetVo;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Service\ChainSessionLogger;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Service\ChainSessionWriter;

/**
 * Фиксация started_at в session.json.
 *
 * Инварианты:
 * - started_at фиксируется один раз в startSession() и не меняется при
 *   последующих перезаписях session.json (logInvocation(), setBudget(),
 *   updateSessionState(), completeSession(), interruptSession());
 *   updated_at при каждой записи продолжает обновляться.
 * - resumeSession() восстанавливает started_at из session.json: последующие
 *   перезаписи сохраняют исходное значение. Для старой/повреждённой сессии
 *   без валидной непустой строки, разбираемой в формате started_at (ключ
 *   отсутствует, значение null или не строкового типа, пустая или
 *   неразбираемая строка) применяется документированный fallback — текущее
 *   время, resume при этом не падает.
 * - startSession() после resumeSession() не наследует started_at прежней
 *   сессии (инвариант чистого старта, см. ChainSessionWriterStateResetTest).
 *
 * Проверка обновления updated_at не зависит от wall clock и секундных
 * границ: перед каждой write-операцией updated_at в файле откатывается в
 * заведомо старое значение, после записи обязано от него отличаться
 * (assertWriteRefreshesUpdatedAt). Опора на часы остаётся только в
 * fallback-тестах — там сама проверка означает «≈ now».
 */
#[CoversClass(ChainSessionWriter::class)]
#[CoversClass(ChainSessionLogger::class)]
final class ChainSessionWriterStartedAtTest extends TestCase
{
    private string $tmpDir;

    private ChainSessionLogger $logger;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/chain_session_started_at_test_' . uniqid();
        $this->logger = new ChainSessionLogger($this->tmpDir . '/var/agent/chains', $this->tmpDir);
    }

    protected function tearDown(): void
    {
        $this->rmdirRecursive($this->tmpDir);
    }

    #[Test]
    public function startedAtStaysFixedWhileUpdatedAtAdvancesThroughAllWrites(): void
    {
        // Arrange: старт сессии; фиксируем исходный started_at.
        $sessionDir = $this->startTestSession();
        $originalStartedAt = $this->decodeSessionJson($sessionDir)['started_at'];
        self::assertIsString($originalStartedAt);
        self::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/',
            $originalStartedAt,
        );

        // Act/Assert: каждая write-операция сохраняет started_at и обновляет updated_at.
        $this->assertWriteRefreshesUpdatedAt($sessionDir, $originalStartedAt, function (): void {
            $this->logger->logInvocation(['agent' => 'codex', 'run' => 1]);
        });
        $this->assertWriteRefreshesUpdatedAt($sessionDir, $originalStartedAt, function (): void {
            $this->logger->setBudget(new DynamicLoopBudgetVo(maxCostTotal: 10.0, maxCostPerStep: 2.0));
        });
        $this->assertWriteRefreshesUpdatedAt($sessionDir, $originalStartedAt, function (): void {
            $this->logger->updateSessionState(1);
        });
        $this->assertWriteRefreshesUpdatedAt($sessionDir, $originalStartedAt, function (): void {
            $this->logger->completeSession('Final synthesis', 12.5, 100, 50, 0.01, 1);
        });
        self::assertSame('completed', $this->decodeSessionJson($sessionDir)['status']);
    }

    #[Test]
    public function interruptSessionKeepsStartedAtAndAdvancesUpdatedAt(): void
    {
        // Arrange.
        $sessionDir = $this->startTestSession();
        $originalStartedAt = $this->decodeSessionJson($sessionDir)['started_at'];
        self::assertIsString($originalStartedAt);

        // Act/Assert.
        $this->assertWriteRefreshesUpdatedAt($sessionDir, $originalStartedAt, function (): void {
            $this->logger->interruptSession('manual_stop');
        });
        self::assertSame('interrupted', $this->decodeSessionJson($sessionDir)['status']);
    }

    #[Test]
    public function resumeSessionPreservesStartedAtThroughSubsequentWrites(): void
    {
        // Arrange: started_at в файле подменён на заведомо иное значение —
        // проверка не зависит от секундных границ.
        $sessionDir = $this->startTestSession();
        $patched = '2020-01-01T00:00:00+00:00';
        $this->patchSessionJson($sessionDir, ['started_at' => $patched]);
        $this->logger->resumeSession($sessionDir);

        // Act/Assert: каждая перезапись session.json сохраняет исходное значение.
        $this->logger->logInvocation(['agent' => 'codex', 'run' => 2]);
        self::assertSame($patched, $this->decodeSessionJson($sessionDir)['started_at']);

        $this->logger->setBudget(new DynamicLoopBudgetVo(maxCostTotal: 5.0, maxCostPerStep: 1.0));
        self::assertSame($patched, $this->decodeSessionJson($sessionDir)['started_at']);

        $this->logger->updateSessionState(1);
        self::assertSame($patched, $this->decodeSessionJson($sessionDir)['started_at']);
    }

    #[Test]
    public function resumeSessionWithoutStartedAtFallsBackToCurrentTime(): void
    {
        // Arrange: старая сессия без ключа started_at.
        $sessionDir = $this->startTestSession();
        $data = $this->decodeSessionJson($sessionDir);
        unset($data['started_at']);
        $this->writeSessionJsonData($sessionDir, $data);

        // Act: fallback — текущее время; перезапись фиксирует его в файле.
        $notBefore = new DateTimeImmutable('now');
        $this->logger->resumeSession($sessionDir);
        $this->logger->updateSessionState(0);

        // Assert.
        $this->assertStartedAtIsFreshNow($sessionDir, $notBefore);
    }

    #[Test]
    public function resumeSessionWithNonStringStartedAtFallsBackToCurrentTime(): void
    {
        // Arrange: повреждённая сессия — started_at не строкового типа.
        $sessionDir = $this->startTestSession();
        $this->patchSessionJson($sessionDir, ['started_at' => 123]);

        // Act: fallback — текущее время; перезапись фиксирует его в файле.
        $notBefore = new DateTimeImmutable('now');
        $this->logger->resumeSession($sessionDir);
        $this->logger->updateSessionState(0);

        // Assert.
        $this->assertStartedAtIsFreshNow($sessionDir, $notBefore);
    }

    #[Test]
    public function resumeSessionWithEmptyStartedAtFallsBackToCurrentTime(): void
    {
        // Arrange: повреждённая сессия — started_at пустая строка.
        $sessionDir = $this->startTestSession();
        $this->patchSessionJson($sessionDir, ['started_at' => '']);

        // Act: fallback — текущее время; перезапись фиксирует его в файле.
        $notBefore = new DateTimeImmutable('now');
        $this->logger->resumeSession($sessionDir);
        $this->logger->updateSessionState(0);

        // Assert.
        $this->assertStartedAtIsFreshNow($sessionDir, $notBefore);
    }

    #[Test]
    public function resumeSessionWithUnparseableStartedAtFallsBackToCurrentTime(): void
    {
        // Arrange: повреждённая сессия — started_at непустая строка, но не
        // разбирается в формате started_at (мусор вместо даты).
        $sessionDir = $this->startTestSession();
        $this->patchSessionJson($sessionDir, ['started_at' => 'not-a-date']);

        // Act: fallback — текущее время; перезапись фиксирует его в файле.
        $notBefore = new DateTimeImmutable('now');
        $this->logger->resumeSession($sessionDir);
        $this->logger->updateSessionState(0);

        // Assert.
        $this->assertStartedAtIsFreshNow($sessionDir, $notBefore);
    }

    #[Test]
    public function resumeSessionWithNullStartedAtFallsBackToCurrentTime(): void
    {
        // Arrange: старая/повреждённая сессия — started_at равен JSON null.
        $sessionDir = $this->startTestSession();
        $this->patchSessionJson($sessionDir, ['started_at' => null]);

        // Act: fallback — текущее время; перезапись фиксирует его в файле.
        $notBefore = new DateTimeImmutable('now');
        $this->logger->resumeSession($sessionDir);
        $this->logger->updateSessionState(0);

        // Assert.
        $this->assertStartedAtIsFreshNow($sessionDir, $notBefore);
    }

    #[Test]
    public function startSessionAfterResumeDoesNotInheritStartedAt(): void
    {
        // Arrange: первая сессия со старым started_at; resume тем же экземпляром.
        $firstDir = $this->startTestSession();
        $this->patchSessionJson($firstDir, ['started_at' => '2020-01-01T00:00:00+00:00']);
        $this->logger->resumeSession($firstDir);

        // Act: новая сессия тем же экземпляром (resume → startSession).
        // Другой chainName — каталоги не совпадают даже при старте в одну
        // секунду (имя каталога форматируется с точностью до секунды).
        $notBefore = new DateTimeImmutable('now');
        $secondDir = $this->logger->startSession(
            chainName: 'research',
            topic: 'Second session',
            facilitator: 'team_lead_alex',
            participants: ['backend_developer_levsha'],
            maxRounds: 5,
            complexity: 2,
        );

        // Assert: started_at новой сессии — текущее время, не унаследованное
        // от resume; прежняя сессия при этом не перезаписана.
        $this->assertStartedAtIsFreshNow($secondDir, $notBefore);
        self::assertNotSame('2020-01-01T00:00:00+00:00', $this->decodeSessionJson($secondDir)['started_at']);
        self::assertSame('2020-01-01T00:00:00+00:00', $this->decodeSessionJson($firstDir)['started_at']);
    }

    // --- Helpers ---

    private function startTestSession(): string
    {
        return $this->logger->startSession(
            chainName: 'brainstorm',
            topic: 'Started at topic',
            facilitator: 'team_lead_alex',
            participants: ['backend_developer_levsha'],
            maxRounds: 5,
            complexity: 3,
        );
    }

    /**
     * Проверяет одну write-операцию: started_at сохраняется, updated_at
     * обновляется.
     *
     * Перед операцией updated_at в файле откатывается в заведомо старое
     * значение — проверка не зависит от wall clock и секундных границ.
     */
    private function assertWriteRefreshesUpdatedAt(string $sessionDir, string $expectedStartedAt, Closure $operation): void
    {
        $staleUpdatedAt = '2020-01-01T00:00:00+00:00';
        $this->patchSessionJson($sessionDir, ['updated_at' => $staleUpdatedAt]);

        $operation();

        $data = $this->decodeSessionJson($sessionDir);
        self::assertSame($expectedStartedAt, $data['started_at']);
        self::assertNotSame($staleUpdatedAt, $data['updated_at']);
    }

    private function assertStartedAtIsFreshNow(string $sessionDir, DateTimeImmutable $notBefore): void
    {
        $data = $this->decodeSessionJson($sessionDir);
        $startedAt = $data['started_at'];
        self::assertIsString($startedAt);
        self::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/',
            $startedAt,
        );
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:sP', $startedAt);
        self::assertNotFalse($parsed);
        self::assertGreaterThanOrEqual($notBefore->getTimestamp() - 1, $parsed->getTimestamp());
        self::assertLessThanOrEqual((new DateTimeImmutable('now'))->getTimestamp() + 1, $parsed->getTimestamp());
    }

    /**
     * Перезаписывает session.json, подмешивая заданные значения (имитация
     * старой/повреждённой сессии).
     *
     * @param array<string, mixed> $overrides
     */
    private function patchSessionJson(string $sessionDir, array $overrides): void
    {
        $this->writeSessionJsonData($sessionDir, array_merge($this->decodeSessionJson($sessionDir), $overrides));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function writeSessionJsonData(string $sessionDir, array $data): void
    {
        file_put_contents(
            $sessionDir . '/session.json',
            (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        );
    }

    /** @return array<string, mixed> */
    private function decodeSessionJson(string $sessionDir): array
    {
        $raw = (string) file_get_contents($sessionDir . '/session.json');
        $decoded = json_decode($raw, true);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function rmdirRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
