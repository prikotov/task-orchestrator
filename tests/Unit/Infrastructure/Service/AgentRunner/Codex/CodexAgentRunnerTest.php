<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Infrastructure\Service\AgentRunner\Codex;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentRunRequestVo;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\Dto\ProcessLivenessSnapshotDto;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessClockComponent;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessProbeComponentInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessProbeUnavailableComponent;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessSleeperComponent;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Codex\CodexAgentRunnerService;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Codex\CodexJsonlParser;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Lifecycle\RunAgentProcessLifecycleService;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\ProcessLivenessWatcher;

#[CoversClass(CodexAgentRunnerService::class)]
final class CodexAgentRunnerTest extends TestCase
{
    private CodexAgentRunnerService $runner;

    /** @var list<string> */
    private array $fixtureFiles = [];

    protected function setUp(): void
    {
        putenv('CODEX_HTTP_PROXY');
        $this->runner = new CodexAgentRunnerService(
            new CodexJsonlParser(),
            new RunAgentProcessLifecycleService($this->createLivenessWatcher()),
        );
    }

    protected function tearDown(): void
    {
        foreach ($this->fixtureFiles as $fixtureFile) {
            @unlink($fixtureFile);
        }

        $this->fixtureFiles = [];

        // Очистка env-переменных
        putenv('CODEX_HTTP_PROXY');
        putenv('AGENT_RUNNER_IDLE_TIMEOUT_SEC');
        putenv('AGENT_RUNNER_HARD_TIMEOUT_SEC');
    }

    // ──── getName / isAvailable ─────────────────────────────────────────

    #[Test]
    public function getNameReturnsCodex(): void
    {
        self::assertSame('codex', $this->runner->getName());
    }

    #[Test]
    public function isAvailableReturnsBool(): void
    {
        self::assertIsBool($this->runner->isAvailable());
    }

    // ──── buildCommand: default command ─────────────────────────────────

    #[Test]
    public function buildCommandThrowsWhenCommandIsEmpty(): void
    {
        // Контракт командных профилей: пустой профиль роли — fail-fast (паритет
        // с watch-subagent.sh), а не тихий runner-default codex-команды.
        $request = new AgentRunRequestVo(role: 'no_profile_role', task: 'do something');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'У роли "no_profile_role" нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml.',
        );

        $this->runner->buildCommand($request);
    }

    #[Test]
    public function buildCommandAppendsUserPromptAtEnd(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'design the architecture',
            command: ['codex', 'exec', '--json'],
        );
        $command = $this->runner->buildCommand($request);

        $last = end($command);
        self::assertStringContainsString('[Задача]: design the architecture', $last);
    }

    #[Test]
    public function buildCommandIncludesPreviousContextInUserPrompt(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'continue work',
            previousContext: 'Previous step output here',
            command: ['codex', 'exec', '--json'],
        );
        $command = $this->runner->buildCommand($request);

        $last = end($command);
        self::assertStringContainsString('Previous step output here', $last);
        self::assertStringContainsString('[Задача]: continue work', $last);
    }

    // ──── buildCommand: model ───────────────────────────────────────────

    #[Test]
    public function buildCommandKeepsModelFromProfileCommand(): void
    {
        // Профиль — источник истины: --model задаётся внутри команды и
        // сохраняется дословно; дублирования флага нет.
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            model: 'gpt-5.5',
            command: ['codex', 'exec', '--json', '--model', 'gpt-5.5'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertSame(1, count(array_keys($command, '--model', true)), 'model flag must not be duplicated');
        $idx = array_search('--model', $command, true);
        self::assertSame('gpt-5.5', $command[$idx + 1]);
    }

    #[Test]
    public function buildCommandDoesNotInjectRequestModelIntoExplicitCommand(): void
    {
        // model из запроса в непустую команду не доставляется — модель задаётся
        // в командном профиле роли (профиль — единственный источник истины).
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            model: 'gpt-5.5',
            command: ['codex', 'exec', '--json'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertNotContains('--model', $command);
        self::assertNotContains('gpt-5.5', $command);
    }

    #[Test]
    public function buildCommandDoesNotAddModelWhenNotProvided(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['codex', 'exec', '--json'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertNotContains('--model', $command);
        self::assertNotContains('-m', $command);
    }

    // ──── buildCommand: custom command ──────────────────────────────────

    #[Test]
    public function buildCommandUsesCustomCommandWhenProvided(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [
                'codex', 'exec', '--full-auto', '--json',
                '--sandbox', 'danger-full-access',
                '--model', 'gpt-5.5',
                '-c', 'model_reasoning_effort="xhigh"',
                '--skip-git-repo-check',
                '--ephemeral',
            ],
        );
        $command = $this->runner->buildCommand($request);

        self::assertSame('codex', $command[0]);
        self::assertContains('--skip-git-repo-check', $command);
        self::assertContains('--ephemeral', $command);
        self::assertContains('--model', $command);
    }

    #[Test]
    public function buildCommandRejectsNonCodexCommand(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['pi', '--mode', 'json'],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('AgentRunRequestVo::$command must be a full CLI command');

        $this->runner->buildCommand($request);
    }

    // ──── buildCommand: runner args ─────────────────────────────────────

    #[Test]
    public function buildCommandAppendsFilteredRunnerArgs(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            runnerArgs: ['--some-flag', '--other-flag'],
            command: ['codex', 'exec', '--json'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertContains('--some-flag', $command);
        self::assertContains('--other-flag', $command);
    }

    // ──── @user-prompt: слот финального промпта ─────────────────────────

    #[Test]
    public function buildCommandSubstitutesUserPromptSlotAsWholeElement(): void
    {
        // Точная форма: слот — отдельный элемент argv, промпт подставляется
        // на позиции слота; дубля последним аргументом нет.
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'design the architecture',
            command: ['codex', 'exec', '--json', '@user-prompt'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertCount(4, $command, 'argv length must stay the same as the profile');
        self::assertSame('[Задача]: design the architecture', $command[3]);
    }

    #[Test]
    public function buildCommandSubstitutesUserPromptSlotInEmbeddedForm(): void
    {
        // Встроенная форма (substring-семантика, как в watch-subagent.sh и
        // connectivity-резолвере): слот внутри элемента.
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'design the architecture',
            command: ['codex', 'exec', '--json', '--prompt=@user-prompt'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertCount(4, $command);
        self::assertSame('--prompt=[Задача]: design the architecture', $command[3]);
    }

    #[Test]
    public function buildCommandRejectsDuplicateUserPromptSlotInSeparateElements(): void
    {
        // Повтор вхождения (substring-семантика) — fail-fast до запуска:
        // паритет с PiAgentRunnerService::resolveUserPromptSlot и watch-subagent.sh.
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['codex', 'exec', '--json', '@user-prompt', '--prompt=@user-prompt'],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must contain the @user-prompt slot at most once, got 2 occurrences');

        $this->runner->buildCommand($request);
    }

    #[Test]
    public function buildCommandRejectsDuplicateUserPromptSlotInSingleElement(): void
    {
        // Два вхождения в одном элементе — тоже дубль (подсчёт вхождений, не элементов).
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['codex', 'exec', '--json', '@user-prompt@user-prompt'],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must contain the @user-prompt slot at most once, got 2 occurrences');

        $this->runner->buildCommand($request);
    }

    #[Test]
    public function buildCommandResolvesUserPromptSlotTogetherWithSystemPromptSlot(): void
    {
        // Слоты @system-prompt и @user-prompt в одном профиле резолвятся оба;
        // промпт доставляется один раз — на позиции слота @user-prompt.
        $tmpFile = tempnam(sys_get_temp_dir(), 'codex_sys_');
        file_put_contents($tmpFile, 'You are Gandalf the architect.');

        try {
            $request = new AgentRunRequestVo(
                role: 'test',
                task: 'design the architecture',
                systemPrompt: $tmpFile,
                command: [
                    'codex', 'exec', '--json',
                    '-c', 'model_instructions_file="@system-prompt"',
                    '--prompt=@user-prompt',
                ],
            );
            $command = $this->runner->buildCommand($request);

            self::assertSame(
                sprintf('model_instructions_file="%s"', $tmpFile),
                $command[4],
            );
            self::assertSame('--prompt=[Задача]: design the architecture', $command[5]);
            self::assertCount(6, $command, 'user prompt must not be appended after the slot');
        } finally {
            @unlink($tmpFile);
        }
    }

    #[Test]
    public function buildCommandIgnoresUserPromptLiteralInjectedViaAppendPromptRoleContent(): void
    {
        // Сценарий A (CR-1): профиль СО слотом @user-prompt + текст ролевого
        // промпта (--append-system-prompt → TOML-контент) содержит литерал
        // @user-prompt. Скан слота — по авторскому профилю ДО инъекции:
        // ложного fail-fast нет, промпт подставляется на позиции слота,
        // инъецированный TOML-контент сохраняется дословно (без пересканирования).
        $tmpFile = tempnam(sys_get_temp_dir(), 'codex_append_');
        file_put_contents($tmpFile, 'Role text mentions the literal @user-prompt as data.');

        try {
            $request = new AgentRunRequestVo(
                role: 'test',
                task: 'design the architecture',
                runnerArgs: ['--append-system-prompt', $tmpFile],
                command: [
                    'codex', 'exec', '--json',
                    '-c', 'developer_instructions="@append-system-prompt"',
                    '--prompt=@user-prompt',
                ],
            );
            $command = $this->runner->buildCommand($request);

            self::assertCount(6, $command, 'argv length must stay the same as the profile');
            self::assertSame(
                'developer_instructions="Role text mentions the literal @user-prompt as data."',
                $command[4],
                'injected TOML role content must stay verbatim — its literal must not be substituted',
            );
            self::assertSame('--prompt=[Задача]: design the architecture', $command[5]);
        } finally {
            @unlink($tmpFile);
        }
    }

    #[Test]
    public function buildCommandAppendsUserPromptPositionallyWhenOnlyRoleContentMentionsSlot(): void
    {
        // Сценарий B (CR-1): профиль БЕЗ слота @user-prompt + текст ролевого
        // промпта содержит литерал @user-prompt. Литерал инъецированного
        // контента не считается вхождением слота: тихой подстановки промпта
        // в TOML-строку нет — промпт доставляется последним позиционным
        // аргументом (историческое поведение).
        $tmpFile = tempnam(sys_get_temp_dir(), 'codex_append_');
        file_put_contents($tmpFile, 'Role text mentions the literal @user-prompt as data.');

        try {
            $request = new AgentRunRequestVo(
                role: 'test',
                task: 'design the architecture',
                runnerArgs: ['--append-system-prompt', $tmpFile],
                command: [
                    'codex', 'exec', '--json',
                    '-c', 'developer_instructions="@append-system-prompt"',
                ],
            );
            $command = $this->runner->buildCommand($request);

            self::assertCount(6, $command, 'positional user prompt appended exactly once');
            self::assertSame(
                'developer_instructions="Role text mentions the literal @user-prompt as data."',
                $command[4],
                'injected TOML role content must stay verbatim — its literal must not be substituted',
            );
            self::assertSame('[Задача]: design the architecture', $command[5]);
        } finally {
            @unlink($tmpFile);
        }
    }

    #[Test]
    public function buildCommandPreservesUserPromptLiteralInRoleContentWhenSlotsShareElement(): void
    {
        // Совмещённая форма (A-CR-7 ревью 2026-12-02): @append-system-prompt и
        // @user-prompt в ОДНОМ элементе (легально по roles.md: элемент может нести
        // несколько разных слотов) + литерал @user-prompt в тексте роли. Скан
        // слотов — по авторскому профилю ДО любых подстановок: подстановка идёт
        // по вхождениям авторской строки, поэтому инъецированный TOML-контент
        // роли не пересканируется — литерал в нём сохраняется дословно, промпт
        // подставляется только в авторский слот (структурный инвариант:
        // подстановка str_replace ПОСЛЕ инъекции подменяла и литерал).
        $tmpFile = tempnam(sys_get_temp_dir(), 'codex_append_');
        file_put_contents($tmpFile, 'Role text mentions the literal @user-prompt as data.');

        try {
            $request = new AgentRunRequestVo(
                role: 'test',
                task: 'design the architecture',
                runnerArgs: ['--append-system-prompt', $tmpFile],
                command: [
                    'codex', 'exec', '--json',
                    '-c', 'x="@append-system-prompt" y="@user-prompt"',
                ],
            );
            $command = $this->runner->buildCommand($request);

            self::assertCount(5, $command, 'argv length must stay the same as the profile');
            self::assertSame(
                'x="Role text mentions the literal @user-prompt as data."'
                . ' y="[Задача]: design the architecture"',
                $command[4],
                'injected TOML content keeps its literal verbatim; prompt lands only at the author slot',
            );
        } finally {
            @unlink($tmpFile);
        }
    }

    #[Test]
    public function buildCommandDoesNotResolveSlotsInsideSubstitutedUserPrompt(): void
    {
        // Промпт, подставленный в слот @user-prompt, не пересканируется: литерал
        // @system-prompt в значении промпта не уходит в резолв остальных слотов
        // (скан слотов — по авторскому профилю ДО любых подстановок, A-CR-7).
        $tmpFile = tempnam(sys_get_temp_dir(), 'codex_sys_');
        file_put_contents($tmpFile, 'You are Gandalf the architect.');

        try {
            $request = new AgentRunRequestVo(
                role: 'test',
                task: 'mention the @system-prompt slot in the report',
                systemPrompt: $tmpFile,
                command: [
                    'codex', 'exec', '--json',
                    '-c', 'model_instructions_file="@system-prompt"',
                    '--prompt=@user-prompt',
                ],
            );
            $command = $this->runner->buildCommand($request);

            self::assertSame(
                sprintf('model_instructions_file="%s"', $tmpFile),
                $command[4],
                'author slot resolves to the file path',
            );
            self::assertSame(
                '--prompt=[Задача]: mention the @system-prompt slot in the report',
                $command[5],
                'literal @system-prompt inside the substituted prompt must stay verbatim',
            );
        } finally {
            @unlink($tmpFile);
        }
    }

    // ──── @system-prompt: resolved as file path ─────────────────────────

    #[Test]
    public function buildCommandResolvesSystemPromptAsPath(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'codex_sys_');
        file_put_contents($tmpFile, 'You are Gandalf the architect.');

        try {
            $request = new AgentRunRequestVo(
                role: 'test',
                task: 'task',
                systemPrompt: $tmpFile,
                command: [
                    'codex', 'exec', '--json', '--full-auto',
                    '-c', 'model_instructions_file="@system-prompt"',
                ],
            );
            $command = $this->runner->buildCommand($request);

            // @system-prompt заменён на путь (codex читает файл сам)
            $cIdx = array_search('-c', $command, true);
            self::assertNotFalse($cIdx);
            self::assertSame(
                sprintf('model_instructions_file="%s"', $tmpFile),
                $command[$cIdx + 1],
            );
        } finally {
            @unlink($tmpFile);
        }
    }

    #[Test]
    public function buildCommandLeavesSystemPromptMarkerWhenNoFile(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            systemPrompt: 'plain text, not a file',
            command: [
                'codex', 'exec', '--json', '--full-auto',
                '-c', 'model_instructions_file="@system-prompt"',
            ],
        );
        $command = $this->runner->buildCommand($request);

        // Не файл — маркер остаётся
        self::assertContains('model_instructions_file="@system-prompt"', $command);
    }

    // ──── @append-system-prompt: resolved as file content ───────────────

    #[Test]
    public function buildCommandResolvesAppendSlotAsContent(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'codex_append_');
        file_put_contents($tmpFile, 'Challenge all assumptions.');

        try {
            $request = new AgentRunRequestVo(
                role: 'test',
                task: 'task',
                command: [
                    'codex', 'exec', '--json', '--full-auto',
                    '-c', 'developer_instructions="@append-system-prompt"',
                ],
                runnerArgs: ['--append-system-prompt', $tmpFile],
            );
            $command = $this->runner->buildCommand($request);

            // @append-system-prompt заменён на содержимое файла
            $cIndices = array_keys(array_filter($command, static fn($v) => $v === '-c'));
            $devInstrIdx = end($cIndices);
            $cValue = $command[$devInstrIdx + 1];
            self::assertStringContainsString('Challenge all assumptions.', $cValue);
            self::assertStringNotContainsString('@append-system-prompt', $cValue);

            // --append-system-prompt убран из runnerArgs
            self::assertNotContains('--append-system-prompt', $command);
            self::assertNotContains($tmpFile, $command);
        } finally {
            @unlink($tmpFile);
        }
    }

    #[Test]
    public function buildCommandLeavesAppendMarkerWhenNoRunnerArgs(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [
                'codex', 'exec', '--json', '--full-auto',
                '-c', 'developer_instructions="@append-system-prompt"',
            ],
        );
        $command = $this->runner->buildCommand($request);

        // Нет runnerArgs → маркер остаётся
        self::assertContains('developer_instructions="@append-system-prompt"', $command);
    }

    #[Test]
    public function buildCommandEscapesTomlInAppendContent(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'codex_append_');
        file_put_contents($tmpFile, 'He said "hello"');

        try {
            $request = new AgentRunRequestVo(
                role: 'test',
                task: 'task',
                command: [
                    'codex', 'exec', '--json', '--full-auto',
                    '-c', 'developer_instructions="@append-system-prompt"',
                ],
                runnerArgs: ['--append-system-prompt', $tmpFile],
            );
            $command = $this->runner->buildCommand($request);

            $cIndices = array_keys(array_filter($command, static fn($v) => $v === '-c'));
            $devInstrIdx = end($cIndices);
            $cValue = $command[$devInstrIdx + 1];
            self::assertStringContainsString('\\"hello\\"', $cValue);
        } finally {
            @unlink($tmpFile);
        }
    }

    // ──── Both markers together ─────────────────────────────────────────

    #[Test]
    public function buildCommandResolvesBothMarkersTogether(): void
    {
        $sysFile = tempnam(sys_get_temp_dir(), 'codex_sys_');
        $appendFile = tempnam(sys_get_temp_dir(), 'codex_append_');
        file_put_contents($sysFile, 'You are Loki.');
        file_put_contents($appendFile, 'Challenge assumptions.');

        try {
            $request = new AgentRunRequestVo(
                role: 'test',
                task: 'task',
                systemPrompt: $sysFile,
                command: [
                    'codex', 'exec', '--json', '--full-auto',
                    '-c', 'model_instructions_file="@system-prompt"',
                    '-c', 'developer_instructions="@append-system-prompt"',
                ],
                runnerArgs: ['--append-system-prompt', $appendFile],
            );
            $command = $this->runner->buildCommand($request);

            // model_instructions_file содержит путь
            $cIndices = array_keys(array_filter($command, static fn($v) => $v === '-c'));
            $sysIdx = $cIndices[0];
            self::assertSame(
                sprintf('model_instructions_file="%s"', $sysFile),
                $command[$sysIdx + 1],
            );

            // developer_instructions содержит текст
            $appendIdx = $cIndices[1];
            self::assertStringContainsString('Challenge assumptions.', $command[$appendIdx + 1]);
        } finally {
            @unlink($sysFile);
            @unlink($appendFile);
        }
    }

    // ──── buildCommand: tools ignored ───────────────────────────────────

    #[Test]
    public function buildCommandIgnoresToolsParameter(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            tools: '',
            command: ['codex', 'exec', '--json'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertNotContains('--no-tools', $command);
        self::assertNotContains('--tools', $command);
    }

    // ──── run: chunked JSONL-стриминг ────────────────────────────────────

    #[Test]
    public function runStreamsChunkedJsonlAndFlushesLastLineWithoutNewline(): void
    {
        $command = $this->createExecutableFixture('codex_stream_', <<<'PHP'
fwrite(STDOUT, "{\"type\":\"item.completed\",\"item\":{\"id\":\"item_0\",\"type\":\"agent_message\",\"text\":\"Chunked ");
fflush(STDOUT);
usleep(10000);
fwrite(STDOUT, "OK\"}}\r\n");
fflush(STDOUT);
usleep(10000);
fwrite(STDOUT, "{\"type\":\"turn.completed\",\"usage\":{\"input_tokens\":13,\"cached_input_tokens\":5,\"output_tokens\":8,\"reasoning_output_tokens\":2,\"cost\":0.75}}");
PHP);

        $result = $this->runner->run(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [$command],
        ));

        self::assertFalse($result->isError());
        self::assertSame('Chunked OK', $result->getOutputText());
        self::assertSame(13, $result->getInputTokens());
        self::assertSame(8, $result->getOutputTokens());
        self::assertSame(5, $result->getCacheReadTokens());
        self::assertSame(0, $result->getCacheWriteTokens());
        self::assertSame(0.75, $result->getCost());
        self::assertSame(1, $result->getTurns());
    }

    #[Test]
    public function runHandlesEmptyOutputWithoutCrash(): void
    {
        $command = $this->createExecutableFixture('codex_empty_', <<<'PHP'
exit(0);
PHP);

        $result = $this->runner->run(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [$command],
        ));

        self::assertFalse($result->isError());
        self::assertSame('', $result->getOutputText());
        self::assertSame(0, $result->getInputTokens());
    }

    #[Test]
    public function runReturnsErrorWhenProcessExitsBeforeTurnCompleted(): void
    {
        $command = $this->createExecutableFixture('codex_broken_', <<<'PHP'
fwrite(STDOUT, "{\"type\":\"item.completed\",\"item\":{\"id\":\"item_0\",\"type\":\"agent_message\",\"text\":\"partial\"}}\n");
fwrite(STDERR, "pipe closed");
exit(9);
PHP);

        $result = $this->runner->run(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [$command],
        ));

        self::assertTrue($result->isError());
        self::assertSame(9, $result->getExitCode());
        self::assertSame('pipe closed', $result->getErrorMessage());
    }

    #[Test]
    public function runAppliesHttpProxyEnvironmentWithoutBridge(): void
    {
        // http://-схема: мост не запускается, но env подменяется
        // (HTTPS_PROXY для процесса ← CODEX_HTTP_PROXY).
        putenv('CODEX_HTTP_PROXY=http://proxy.example.com:8080');

        $command = $this->createExecutableFixture('codex_proxy_env_', <<<'PHP'
exit(getenv('HTTPS_PROXY') === 'http://proxy.example.com:8080' ? 0 : 7);
PHP);

        $result = $this->runner->run(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [$command],
        ));

        // exit(7) — если env не применился, процесс сообщает об ошибке
        self::assertFalse($result->isError());
    }

    #[Test]
    public function runReturnsErrorOnHardCapTimeout(): void
    {
        putenv('AGENT_RUNNER_HARD_TIMEOUT_SEC=2');

        $command = $this->createExecutableFixture('codex_timeout_', <<<'PHP'
sleep(30);
PHP);

        $result = $this->runner->run(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [$command],
            timeout: 1,
        ));

        self::assertTrue($result->isError());
        self::assertTrue($result->isTimedOut());
        self::assertSame('Agent timed out after 2 seconds (hard cap).', $result->getErrorMessage());
    }

    // ──── run: wiring — имя раннера в signal-сообщении ─────────────────

    #[Test]
    public function runSignalsRunnerNameInTerminatedBySignalMessage(): void
    {
        // Wiring: раннер передаёт своё имя в lifecycle-сервис — проверяем
        // префикс 'codex' в signal-сообщении через fail-fast пробу watcher'а.
        // Механика та же, что в RunAgentProcessLifecycleServiceTest::runSignaled():
        // probe бросает ProcessSignaledException с реального SIGTERM-процесса,
        // fixture-процесс без моста и JSONL-вывода.
        $signaledProcess = new Process([PHP_BINARY, '-r', 'posix_kill(getmypid(), SIGTERM); usleep(100000);']);
        $signaledProcess->setTimeout(5);
        $signaledProcess->start();
        try {
            $signaledProcess->wait();
        } catch (ProcessSignaledException) {
            // Процесс завершён сигналом — требуемое состояние для исключения ниже.
        }

        $runner = new CodexAgentRunnerService(
            new CodexJsonlParser(),
            new RunAgentProcessLifecycleService(
                new ProcessLivenessWatcher(
                    probe: new ThrowingProbeStub(new ProcessSignaledException($signaledProcess)),
                    clock: new ProcessLivenessClockComponent(),
                    sleeper: new ProcessLivenessSleeperComponent(),
                ),
            ),
        );

        $command = $this->createExecutableFixture('codex_signal_', <<<'PHP'
sleep(30);
PHP);

        $result = $runner->run(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [$command],
            timeout: 30,
        ));

        self::assertTrue($result->isError());
        self::assertSame('codex process terminated by signal 15.', $result->getErrorMessage());
        self::assertSame(143, $result->getExitCode());
    }

    private function createExecutableFixture(string $prefix, string $script): string
    {
        $fixtureFile = tempnam(sys_get_temp_dir(), $prefix);
        if ($fixtureFile === false) {
            self::fail('Unable to create temporary runner fixture.');
        }

        file_put_contents($fixtureFile, "#!/usr/bin/env php\n<?php\n" . $script);
        chmod($fixtureFile, 0700);
        $this->fixtureFiles[] = $fixtureFile;

        return $fixtureFile;
    }

    private function createLivenessWatcher(): ProcessLivenessWatcher
    {
        return new ProcessLivenessWatcher(
            probe: new ProcessLivenessProbeUnavailableComponent(),
            clock: new ProcessLivenessClockComponent(),
            sleeper: new ProcessLivenessSleeperComponent(),
        );
    }
}

/**
 * Probe-стаб, бросающий заготовленный Throwable (fail-fast).
 */
final class ThrowingProbeStub implements ProcessLivenessProbeComponentInterface
{
    public function __construct(private readonly \Throwable $throwable)
    {
    }

    #[Override]
    public function probe(
        int $processId,
        ?ProcessLivenessSnapshotDto $previousSnapshot,
    ): never {
        throw $this->throwable;
    }
}
