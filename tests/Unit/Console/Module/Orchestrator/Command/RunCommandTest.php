<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Console\Module\Orchestrator\Command;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\CommandTester;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\RunAgent\RunAgentCommand;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\RunAgent\RunAgentCommandHandler;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\RunAgent\RunAgentResultDto;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Agent\RunAgentServiceInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\ChainDefinition\RoleProfileProviderInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Prompt\PromptProviderInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ChainRunRequestVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ChainRunResultVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionRoleConfigVo;
use TaskOrchestrator\Console\Module\Orchestrator\Command\RunCommand;
use TaskOrchestrator\Console\Module\Orchestrator\Service\TaskComplexityResolverService;
use TaskOrchestrator\Tests\Double\Component\BusTestFactory;

/**
 * CLI-проводка agent:run: команда собирается из командного профиля роли
 * (config/chains.yaml, резолв через RunAgentCommandHandler), а не из CLI-флагов.
 *
 * Запуск реального раннера (сборка argv через PiAgentRunnerService::buildCommand
 * на реальном config/chains.yaml) покрыт интеграционным тестом
 * AgentRunCommandProfileIntegrationTest — здесь раннер подменён стабом, но
 * стаб обязан получить команду профиля (пустая команда = ложное зелёное).
 */
#[CoversClass(RunCommand::class)]
#[CoversClass(RunAgentCommand::class)]
final class RunCommandTest extends TestCase
{
    /** Командный профиль роли: полный pi-профиль с моделью (единый контракт профилей). */
    private const array PROFILE_COMMAND = ['pi', '--mode', 'json', '-p', '--model', 'glm-5.3-flash'];

    private const string PROFILE_SYSTEM_PROMPT_FILE = 'config/prompts/subagent/base_system.md';

    private const string PROFILE_PROMPT_FILE = 'docs/agents/roles/team/test.ru.md';

    private RunAgentServiceInterface $agentRunner;

    private PromptProviderInterface $promptProvider;

    private RoleProfileProviderInterface $roleProfileProvider;

    private ?ChainRunRequestVo $capturedRequest = null;

    /** Уровень сложности, переданный в Application (захватывается стабом профиля роли). */
    private ?int $capturedComplexity = null;

    #[Override]
    protected function setUp(): void
    {
        $this->capturedRequest = null;
        $this->capturedComplexity = null;
        $test = $this;

        $this->agentRunner = $this->createStub(RunAgentServiceInterface::class);
        $this->agentRunner
            ->method('run')
            ->willReturnCallback(function (ChainRunRequestVo $request) use ($test): ChainRunResultVo {
                $test->setCapturedRequest($request);

                return ChainRunResultVo::createSuccess(
                    outputText: 'Agent completed successfully',
                    inputTokens: 100,
                    outputTokens: 50,
                    cost: 0.01,
                    model: 'claude-4',
                    turns: 2,
                );
            });

        $this->promptProvider = $this->createStub(PromptProviderInterface::class);
        $this->promptProvider->method('getPrompt')->willReturn('You are a helpful agent.');
        $this->promptProvider->method('getPromptFilePath')->willReturn(self::PROFILE_PROMPT_FILE);

        $this->roleProfileProvider = $this->createStub(RoleProfileProviderInterface::class);
        $this->roleProfileProvider->method('loadRoleProfile')->willReturnCallback(
            function (string $role, int $complexity) use ($test): ?ExecutionRoleConfigVo {
                // Захват уровня: тесты проверяют, какой int реально дошёл до Application.
                $test->setCapturedComplexity($complexity);

                return match ($role) {
                    'system_analyst', 'dev' => $this->createRoleConfig($complexity),
                    default => null,
                };
            },
        );
    }

    public function setCapturedRequest(ChainRunRequestVo $request): void
    {
        $this->capturedRequest = $request;
    }

    public function setCapturedComplexity(int $complexity): void
    {
        $this->capturedComplexity = $complexity;
    }

    // ──── Basic execution ───────────────────────────────────────────────

    #[Test]
    public function executeWithRequiredOptions(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'system_analyst',
            '--task' => 'Analyze the codebase',
            '--complexity' => 'C3',
        ]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertNotNull($this->capturedRequest);
        self::assertSame('system_analyst', $this->capturedRequest->getRole());
        self::assertSame('Analyze the codebase', $this->capturedRequest->getTask());
        // Команда запроса = командный профиль роли (не пустая: пустая команда
        // падала бы в раннере — заглушка обязана получить команду профиля).
        self::assertSame(self::PROFILE_COMMAND, $this->capturedRequest->getCommand());
        self::assertSame('pi', $this->capturedRequest->getRunnerName());
    }

    #[Test]
    public function executePassesModelAndWorkingDir(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'Implement feature',
            '--model' => 'glm-5.3-flash',
            '--working-dir' => '/tmp/project',
            '--complexity' => 'C3',
        ]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame('glm-5.3-flash', $this->capturedRequest->getModel());
        self::assertSame('/tmp/project', $this->capturedRequest->getWorkingDir());
    }

    // ──── Command profile contract ──────────────────────────────────────

    #[Test]
    public function runnerMismatchFailsFastWithProfileHint(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--runner' => 'codex',
            '--complexity' => 'C3',
        ]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString("использует раннер 'pi'", $tester->getDisplay());
        self::assertStringContainsString("передан --runner 'codex'", $tester->getDisplay());
        self::assertStringContainsString('измените командный профиль', $tester->getDisplay());
        self::assertNull($this->capturedRequest, 'fail-fast before agent start');
    }

    #[Test]
    public function modelMismatchFailsFastWithProfileValue(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--model' => 'claude-4',
            '--complexity' => 'C3',
        ]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString("--model 'claude-4' не совпадает", $tester->getDisplay());
        self::assertStringContainsString("('glm-5.3-flash')", $tester->getDisplay());
        self::assertNull($this->capturedRequest, 'fail-fast before agent start');
    }

    #[Test]
    public function runnerPassedMatchingProfileIsNoOp(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--runner' => 'pi',
            '--complexity' => 'C3',
        ]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertNotNull($this->capturedRequest);
        self::assertSame(self::PROFILE_COMMAND, $this->capturedRequest->getCommand());
    }

    #[Test]
    public function roleWithoutProfileFailsFastWithActionableHint(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'unknown_role',
            '--task' => 'task',
            '--complexity' => 'C3',
        ]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('У роли "unknown_role" нет командного профиля', $tester->getDisplay());
        self::assertStringContainsString('config/chains.yaml', $tester->getDisplay());
        self::assertNull($this->capturedRequest, 'fail-fast before agent start');
    }

    // ──── --complexity / --task-id: уровень обязателен, дефолта нет ─────

    #[Test]
    public function complexityRequiredFailsWithoutSource(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
        ]);

        $output = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString(
            'Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.',
            $output,
        );
        self::assertNull($this->capturedRequest, 'профиль и раннер не запускаются без уровня');
    }

    #[Test]
    public function taskIdWithoutValueFailsWithInputParseError(): void
    {
        // Выравнивание с agent:orchestrate (TASK-fix-complexity-input-contract):
        // --task-id объявлен VALUE_REQUIRED — голая опция ловится на разборе
        // ввода Symfony с точной подсказкой, до execute() и резолва сложности.
        $tester = $this->createCommandTester();

        try {
            $tester->execute([
                '--role' => 'dev',
                '--task' => 'task',
                '--task-id' => null,
            ]);
            self::fail('Expected input parse error for bare --task-id.');
        } catch (InvalidOptionException $e) {
            self::assertSame('The "--task-id" option requires a value.', $e->getMessage());
        }

        self::assertNull($this->capturedRequest, 'профиль и раннер не стартуют при ошибке разбора ввода');
    }

    #[Test]
    public function taskIdWithLowercaseComplexityFieldFails(): void
    {
        // Каноничный регистр (TASK-fix-complexity-input-contract): строчное
        // значение поля файла — отказ с существующим текстом и кодом.
        $baseDir = sys_get_temp_dir() . '/agent-run-task-' . bin2hex(random_bytes(4));
        mkdir($baseDir . '/todo', 0777, true);
        file_put_contents($baseDir . '/todo/TASK-run-lowercase.todo.md', "---\ncomplexity: c2\n---\n\n# Task\n");

        try {
            $tester = $this->createCommandTester();
            $tester->execute([
                '--role' => 'dev',
                '--task' => 'task',
                '--task-id' => 'TASK-run-lowercase',
                '--working-dir' => $baseDir,
            ]);

            $output = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());

            self::assertSame(1, $tester->getStatusCode());
            self::assertStringContainsString('Invalid complexity "c2" in task "TASK-run-lowercase".', $output);
            self::assertNull($this->capturedRequest);
        } finally {
            $this->removeTaskFixture($baseDir, 'TASK-run-lowercase');
        }
    }

    #[Test]
    public function explicitComplexityC0PassesZeroToProfile(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--complexity' => 'C0',
        ]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(0, $this->capturedComplexity, 'явный C0 передаётся в Application как 0');
    }

    #[Test]
    public function complexitySelectsDeviationCommand(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--complexity' => 'C1',
        ]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame(
            ['pi', '--mode', 'json', '-p', '--model', 'low-model'],
            $this->capturedRequest->getCommand(),
            'commands_by_complexity отклонение C1 выбирается на резолве профиля',
        );
    }

    #[Test]
    public function invalidComplexityReturnsFailure(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--complexity' => 'C9',
        ]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('Invalid complexity "C9": expected C0-C5.', $tester->getDisplay());
        self::assertNull($this->capturedRequest);
    }

    #[Test]
    public function taskIdReadsComplexityFromTaskFile(): void
    {
        $baseDir = sys_get_temp_dir() . '/agent-run-task-' . bin2hex(random_bytes(4));
        mkdir($baseDir . '/todo', 0777, true);
        file_put_contents($baseDir . '/todo/TASK-run-complex.todo.md', "---\ncomplexity: C1\n---\n\n# Task\n");

        try {
            $tester = $this->createCommandTester();
            $tester->execute([
                '--role' => 'dev',
                '--task' => 'task',
                '--task-id' => 'TASK-run-complex',
                '--working-dir' => $baseDir,
            ]);

            self::assertSame(0, $tester->getStatusCode());
            self::assertSame(
                ['pi', '--mode', 'json', '-p', '--model', 'low-model'],
                $this->capturedRequest->getCommand(),
                'сложность из файла задачи выбирает отклонение commands_by_complexity',
            );
        } finally {
            @unlink($baseDir . '/todo/TASK-run-complex.todo.md');
            @rmdir($baseDir . '/todo');
            @rmdir($baseDir);
        }
    }

    #[Test]
    public function taskIdWithoutComplexityFieldFails(): void
    {
        $baseDir = sys_get_temp_dir() . '/agent-run-task-' . bin2hex(random_bytes(4));
        mkdir($baseDir . '/todo', 0777, true);
        file_put_contents($baseDir . '/todo/TASK-run-nofield.todo.md', "---\ntype: feature\n---\n\n# Task\n");

        try {
            $tester = $this->createCommandTester();
            $tester->execute([
                '--role' => 'dev',
                '--task' => 'task',
                '--task-id' => 'TASK-run-nofield',
                '--working-dir' => $baseDir,
            ]);

            $output = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());

            self::assertSame(1, $tester->getStatusCode());
            self::assertStringContainsString(
                'Missing complexity in task "TASK-run-nofield": expected "complexity: C0-C5" or explicit --complexity.',
                $output,
            );
            self::assertNull($this->capturedRequest);
        } finally {
            $this->removeTaskFixture($baseDir, 'TASK-run-nofield');
        }
    }

    #[Test]
    public function taskIdWithInvalidComplexityFieldFails(): void
    {
        $baseDir = sys_get_temp_dir() . '/agent-run-task-' . bin2hex(random_bytes(4));
        mkdir($baseDir . '/todo', 0777, true);
        file_put_contents($baseDir . '/todo/TASK-run-badfield.todo.md', "---\ncomplexity: C9\n---\n\n# Task\n");

        try {
            $tester = $this->createCommandTester();
            $tester->execute([
                '--role' => 'dev',
                '--task' => 'task',
                '--task-id' => 'TASK-run-badfield',
                '--working-dir' => $baseDir,
            ]);

            $output = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());

            self::assertSame(1, $tester->getStatusCode());
            self::assertStringContainsString('Invalid complexity "C9" in task "TASK-run-badfield".', $output);
            self::assertNull($this->capturedRequest);
        } finally {
            $this->removeTaskFixture($baseDir, 'TASK-run-badfield');
        }
    }

    #[Test]
    public function taskIdMissingFileFails(): void
    {
        $baseDir = sys_get_temp_dir() . '/agent-run-task-' . bin2hex(random_bytes(4));
        mkdir($baseDir . '/todo', 0777, true);

        try {
            $tester = $this->createCommandTester();
            $tester->execute([
                '--role' => 'dev',
                '--task' => 'task',
                '--task-id' => 'TASK-run-absent',
                '--working-dir' => $baseDir,
            ]);

            self::assertSame(1, $tester->getStatusCode());
            self::assertStringContainsString(
                'Expected exactly one task file for task "TASK-run-absent" in todo/ (todo, done, backlog, cancelled).',
                (string) preg_replace('/\s+/', ' ', $tester->getDisplay()),
            );
            self::assertNull($this->capturedRequest);
        } finally {
            $this->removeTaskFixture($baseDir, null);
        }
    }

    // ──── --timeout ─────────────────────────────────────────────────────

    #[Test]
    public function timeoutDefaultsTo300(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--complexity' => 'C3',
        ]);

        self::assertSame(300, $this->capturedRequest->getTimeout());
    }

    #[Test]
    public function timeoutPassesCustomValue(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--timeout' => '600',
            '--complexity' => 'C3',
        ]);

        self::assertSame(600, $this->capturedRequest->getTimeout());
    }

    #[Test]
    public function timeoutZeroMeansNoLimit(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--timeout' => '0',
            '--complexity' => 'C3',
        ]);

        self::assertSame(0, $this->capturedRequest->getTimeout());
    }

    // ──── --context (valid JSON) ────────────────────────────────────────

    #[Test]
    public function contextPassesJsonObjectAsPreviousContext(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--context' => '{"key":"value","count":42}',
            '--complexity' => 'C3',
        ]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame('{"key":"value","count":42}', $this->capturedRequest->getPreviousContext());
    }

    #[Test]
    public function contextPassesJsonStringAsPreviousContext(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--context' => '"plain string context"',
            '--complexity' => 'C3',
        ]);

        // json_decode возвращает string → берём decoded value
        self::assertSame('plain string context', $this->capturedRequest->getPreviousContext());
    }

    #[Test]
    public function contextPassesJsonArrayAsPreviousContext(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--context' => '["item1","item2"]',
            '--complexity' => 'C3',
        ]);

        // json_decode возвращает array → берём raw string
        self::assertSame('["item1","item2"]', $this->capturedRequest->getPreviousContext());
    }

    #[Test]
    public function contextNotProvidedYieldsNullPreviousContext(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--complexity' => 'C3',
        ]);

        self::assertNull($this->capturedRequest->getPreviousContext());
    }

    // ──── --context (invalid JSON) ──────────────────────────────────────

    #[Test]
    public function contextInvalidJsonReturnsFailure(): void
    {
        $tester = $this->createCommandTester();
        $exitCode = $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--context' => '{invalid json!!!}',
            '--complexity' => 'C3',
        ]);

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('Invalid JSON', $tester->getDisplay());
    }

    #[Test]
    public function contextEmptyStringIsIgnored(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--context' => '',
            '--complexity' => 'C3',
        ]);

        self::assertNull($this->capturedRequest->getPreviousContext());
    }

    // ──── Error handling ────────────────────────────────────────────────

    #[Test]
    public function executeHandlesAgentError(): void
    {
        $errorRunner = $this->createStub(RunAgentServiceInterface::class);
        $errorRunner->method('run')->willReturn(
            ChainRunResultVo::createError('Agent crashed', 1),
        );
        $promptProvider = $this->createStub(PromptProviderInterface::class);
        $promptProvider->method('getPrompt')->willReturn('prompt');
        $promptProvider->method('getPromptFilePath')->willReturn(self::PROFILE_PROMPT_FILE);

        $handler = new RunAgentCommandHandler($errorRunner, $promptProvider, $this->roleProfileProvider);

        $application = new Application();
        $application->addCommand(new RunCommand(BusTestFactory::commandBus($handler), new TaskComplexityResolverService()));
        $command = $application->find('agent:run');
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
            '--complexity' => 'C3',
        ]);

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('Agent error: Agent crashed', $tester->getDisplay());
    }

    // ──── Helpers ───────────────────────────────────────────────────────

    /**
     * Удаляет фикстуру файла задачи без оператора подавления: явные проверки
     * is_file()/is_dir() перед удалением (требование docs/guide/review-functional.md).
     *
     * @param string|null $taskId идентификатор задачи; null — файла нет, удаляется только каталог
     */
    private function removeTaskFixture(string $baseDir, null|string $taskId): void
    {
        if ($taskId !== null) {
            $taskFile = $baseDir . '/todo/' . $taskId . '.todo.md';
            if (is_file($taskFile)) {
                unlink($taskFile);
            }
        }

        if (is_dir($baseDir . '/todo')) {
            rmdir($baseDir . '/todo');
        }

        if (is_dir($baseDir)) {
            rmdir($baseDir);
        }
    }

    private function createCommandTester(): CommandTester
    {
        $handler = new RunAgentCommandHandler($this->agentRunner, $this->promptProvider, $this->roleProfileProvider);

        $application = new Application();
        $application->addCommand(new RunCommand(BusTestFactory::commandBus($handler), new TaskComplexityResolverService()));

        return new CommandTester($application->find('agent:run'));
    }

    /**
     * Командный профиль тестовой роли: C3 — базовый профиль, C1 — отклонение
     * commands_by_complexity (модель ниже).
     */
    private function createRoleConfig(int $complexity): ExecutionRoleConfigVo
    {
        $command = $complexity <= 1
            ? ['pi', '--mode', 'json', '-p', '--model', 'low-model']
            : self::PROFILE_COMMAND;

        return new ExecutionRoleConfigVo(
            command: $command,
            promptFile: self::PROFILE_PROMPT_FILE,
            systemPromptFile: self::PROFILE_SYSTEM_PROMPT_FILE,
        );
    }
}
