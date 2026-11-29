<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Infrastructure\Service\Chain;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Service\ChainSessionLogger;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Service\ChainSessionWriter;

/**
 * is_string-гейты строковых полей формы раунда при разборе session.json
 * (parseRoundFiles()).
 *
 * Закрывает CR-4 ревью ветки task/round-error-message-string-gate
 * (TASK-techdebt-round-file-fields-string-gate): гейт error_message закрыл
 * только одно поле. Опциональные response_file/error_file по-прежнему
 * пропускали не-строки в форму getRoundFiles() (passthrough нарушал declared
 * shape), а обязательные system/user/role строились через ?? '' без проверки
 * типа: system_prompt_file: 789 давал system === 789 (int) при объявленной
 * форме system: string.
 *
 * Контракт: значение не строкового типа при разборе эквивалентно отсутствию
 * ключа — не попадает в форму (для system/user/role — fallback '') и не
 * восстанавливается при перезаписи session.json. Пустая строка сохраняет
 * контракт '' ≡ «нет артефакта»/«нет сообщения» (для error_message закреплён
 * PR #530, для response/error закреплён
 * emptyStringFileFieldsOnResumeAreEquivalentToMissingKey()). Тело файла
 * артефакта в каталоге сессии не удаляется.
 *
 * Мутационные проверки (удаление гейта роняет тест):
 * - убрать is_string у response_file →
 *   nonStringResponseFileOnResumeBehavesAsMissingKey();
 * - убрать is_string у error_file →
 *   nonStringErrorFileOnResumeBehavesAsMissingKey();
 * - вернуть system/user/role к семантике ?? '' →
 *   nonStringSystemUserAndRoleFallBackToEmptyString();
 * - снять !== '' у response_file или error_file →
 *   emptyStringFileFieldsOnResumeAreEquivalentToMissingKey();
 */
#[CoversClass(ChainSessionWriter::class)]
#[CoversClass(ChainSessionLogger::class)]
final class ChainSessionWriterStringFieldGateTest extends TestCase
{
    private string $tmpDir;

    private ChainSessionLogger $logger;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/chain_session_string_gate_test_' . uniqid();
        $this->logger = new ChainSessionLogger($this->tmpDir . '/var/agent/chains', $this->tmpDir);
    }

    protected function tearDown(): void
    {
        $this->rmdirRecursive($this->tmpDir);
    }

    #[Test]
    public function nonStringResponseFileOnResumeBehavesAsMissingKey(): void
    {
        // Arrange: success-раунд; в session.json вручную подменяем response_file
        // на нестроковое значение (повреждённый/сторонний файл).
        $sessionDir = $this->startSessionWithRound('Non-string response file');

        $damaged = $this->decodeSessionJson($sessionDir);
        $damaged['rounds'][0]['response_file'] = 456;
        $this->writeSessionJson($sessionDir, $damaged);

        // Act/Assert: нестрока отбрасывается как отсутствие ключа (семантика
        // «нет артефакта»); остальные поля формы не задеты.
        $this->logger->resumeSession($sessionDir);
        $roundFiles = $this->logger->getRoundFiles();
        self::assertCount(1, $roundFiles);
        self::assertArrayNotHasKey('response', $roundFiles[0]);
        self::assertArrayHasKey('system', $roundFiles[0]);
        self::assertSame('backend_developer_levsha', $roundFiles[0]['role']);

        // Идемпотентность: перезапись session.json ключ не возвращает.
        $this->logger->updateSessionState(1);
        $rewritten = $this->decodeSessionJson($sessionDir);
        self::assertArrayNotHasKey('response_file', $rewritten['rounds'][0]);
    }

    #[Test]
    public function nonStringErrorFileOnResumeBehavesAsMissingKey(): void
    {
        // Arrange: error-раунд с сообщением; в session.json вручную подменяем
        // error_file на нестроковое значение (повреждённый/сторонний файл).
        $sessionDir = $this->logger->startSession(
            chainName: 'brainstorm',
            topic: 'Non-string error file',
            facilitator: 'team_lead_alex',
            participants: ['backend_developer_levsha'],
            maxRounds: 5,
            complexity: 3,
        );
        $this->logger->logRound(
            step: 1,
            round: 1,
            role: 'backend_developer_levsha',
            isFacilitator: false,
            systemPrompt: 'System prompt',
            userPrompt: 'User prompt',
            response: 'not used for error rounds',
            duration: 1.0,
            inputTokens: 10,
            outputTokens: 5,
            cost: 0.001,
            isError: true,
            errorMessage: 'original message',
        );
        $this->logger->updateSessionState(1);

        $errorArtifact = 'step_001_round_001_backend_developer_levsha_4_error.md';

        $damaged = $this->decodeSessionJson($sessionDir);
        $damaged['rounds'][0]['error_file'] = 123;
        $this->writeSessionJson($sessionDir, $damaged);

        // Act/Assert: нестрока отбрасывается как отсутствие ключа; сообщение
        // ошибки (error_message) не задето, тело артефакта на диске сохраняется.
        $this->logger->resumeSession($sessionDir);
        $roundFiles = $this->logger->getRoundFiles();
        self::assertCount(1, $roundFiles);
        self::assertArrayNotHasKey('error', $roundFiles[0]);
        self::assertSame('original message', $roundFiles[0]['error_message']);
        self::assertFileExists($sessionDir . '/' . $errorArtifact);

        // Идемпотентность: перезапись session.json ключ не возвращает,
        // error_message сохраняется.
        $this->logger->updateSessionState(1);
        $rewritten = $this->decodeSessionJson($sessionDir);
        self::assertArrayNotHasKey('error_file', $rewritten['rounds'][0]);
        self::assertSame('original message', $rewritten['rounds'][0]['error_message']);
    }

    #[Test]
    public function nonStringSystemUserAndRoleFallBackToEmptyString(): void
    {
        // Arrange: success-раунд; в session.json подменяем system_prompt_file
        // (int), user_prompt_file (bool) и role (int) — нестроки разных типов.
        // Для role значение 42 выбрано дискриминирующим: null ?? '' даёт ''
        // и в старой реализации (без is_string-гейта), поэтому null мутацию
        // «вернуть role к ?? ''» не ловит (CR-1 ревью 2026-11-29).
        $sessionDir = $this->startSessionWithRound('Non-string mandatory fields');

        $damaged = $this->decodeSessionJson($sessionDir);
        $damaged['rounds'][0]['system_prompt_file'] = 789;
        $damaged['rounds'][0]['user_prompt_file'] = true;
        $damaged['rounds'][0]['role'] = 42;
        $this->writeSessionJson($sessionDir, $damaged);

        // Act/Assert: нестроки приводятся к объявленной форме string —
        // fallback '' (нестрока ≡ отсутствие ключа).
        $this->logger->resumeSession($sessionDir);
        $roundFiles = $this->logger->getRoundFiles();
        self::assertCount(1, $roundFiles);
        self::assertSame('', $roundFiles[0]['system']);
        self::assertSame('', $roundFiles[0]['user']);
        self::assertSame('', $roundFiles[0]['role']);

        // Идемпотентность: перезапись session.json фиксирует fallback (пустые
        // строки вместо нестрок), повторный resume стабилен.
        $this->logger->updateSessionState(1);
        $rewritten = $this->decodeSessionJson($sessionDir);
        self::assertSame('', $rewritten['rounds'][0]['system_prompt_file']);
        self::assertSame('', $rewritten['rounds'][0]['user_prompt_file']);
        self::assertSame('', $rewritten['rounds'][0]['role']);

        $this->logger->resumeSession($sessionDir);
        $roundFiles = $this->logger->getRoundFiles();
        self::assertSame('', $roundFiles[0]['system']);
        self::assertSame('', $roundFiles[0]['user']);
        self::assertSame('', $roundFiles[0]['role']);
    }

    #[Test]
    public function emptyStringFileFieldsOnResumeAreEquivalentToMissingKey(): void
    {
        // Arrange: success-раунд с response-артефактом; в session.json
        // подменяем response_file и error_file на пустые строки.
        $sessionDir = $this->startSessionWithRound('Empty string file fields');

        $damaged = $this->decodeSessionJson($sessionDir);
        $damaged['rounds'][0]['response_file'] = '';
        $damaged['rounds'][0]['error_file'] = '';
        $this->writeSessionJson($sessionDir, $damaged);

        // Act/Assert: '' ≡ «нет артефакта» — в форме нет ни response,
        // ни error, остальные поля целы.
        $this->logger->resumeSession($sessionDir);
        $roundFiles = $this->logger->getRoundFiles();
        self::assertCount(1, $roundFiles);
        self::assertArrayNotHasKey('response', $roundFiles[0]);
        self::assertArrayNotHasKey('error', $roundFiles[0]);
        self::assertArrayHasKey('system', $roundFiles[0]);
        self::assertArrayHasKey('role', $roundFiles[0]);

        // Идемпотентность: перезапись session.json ключи не возвращает.
        $this->logger->updateSessionState(1);
        $rewritten = $this->decodeSessionJson($sessionDir);
        self::assertArrayNotHasKey('response_file', $rewritten['rounds'][0]);
        self::assertArrayNotHasKey('error_file', $rewritten['rounds'][0]);
    }

    // --- Helpers ---

    /** Стартует сессию и пишет один success-раунд с полной формой записи. */
    private function startSessionWithRound(string $topic): string
    {
        $sessionDir = $this->logger->startSession(
            chainName: 'brainstorm',
            topic: $topic,
            facilitator: 'team_lead_alex',
            participants: ['backend_developer_levsha'],
            maxRounds: 5,
            complexity: 3,
        );
        $this->logger->logRound(
            step: 1,
            round: 1,
            role: 'backend_developer_levsha',
            isFacilitator: false,
            systemPrompt: 'System prompt',
            userPrompt: 'User prompt',
            response: 'Response body',
            duration: 1.0,
            inputTokens: 10,
            outputTokens: 5,
            cost: 0.001,
        );
        $this->logger->updateSessionState(1);

        return $sessionDir;
    }

    /** @param array<string, mixed> $data */
    private function writeSessionJson(string $sessionDir, array $data): void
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
