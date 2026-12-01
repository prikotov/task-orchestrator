<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Console\Module\Orchestrator\Command;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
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

    #[Override]
    protected function setUp(): void
    {
        $this->capturedRequest = null;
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
            fn (string $role, int $complexity): ?ExecutionRoleConfigVo => match ($role) {
                'system_analyst', 'dev' => $this->createRoleConfig($complexity),
                default => null,
            },
        );
    }

    public function setCapturedRequest(ChainRunRequestVo $request): void
    {
        $this->capturedRequest = $request;
    }

    // ──── Basic execution ───────────────────────────────────────────────

    #[Test]
    public function executeWithRequiredOptions(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'system_analyst',
            '--task' => 'Analyze the codebase',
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
        ]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('У роли "unknown_role" нет командного профиля', $tester->getDisplay());
        self::assertStringContainsString('config/chains.yaml', $tester->getDisplay());
        self::assertNull($this->capturedRequest, 'fail-fast before agent start');
    }

    // ──── --complexity / --task-id ──────────────────────────────────────

    #[Test]
    public function complexityDefaultsToC3(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
        ]);

        self::assertSame(0, $tester->getStatusCode());
        // Роль резолвит команду уровня C3 (базовый профиль).
        self::assertSame(self::PROFILE_COMMAND, $this->capturedRequest->getCommand());
        self::assertStringContainsString('complexity C3', $tester->getDisplay());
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

    // ──── --timeout ─────────────────────────────────────────────────────

    #[Test]
    public function timeoutDefaultsTo300(): void
    {
        $tester = $this->createCommandTester();
        $tester->execute([
            '--role' => 'dev',
            '--task' => 'task',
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
        ]);

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('Agent error: Agent crashed', $tester->getDisplay());
    }

    // ──── Helpers ───────────────────────────────────────────────────────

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
