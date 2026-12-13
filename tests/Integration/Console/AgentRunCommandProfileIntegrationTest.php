<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Console;

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Command\RunAgent\RunAgentCommandHandler as RunnerRunAgentCommandHandler;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Service\AgentRunnerInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Service\AgentRunnerRegistryService;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Service\RetryableRunnerFactoryInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentResultVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentRunRequestVo;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessClockComponent;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessProbeUnavailableComponent;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessSleeperComponent;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Lifecycle\RunAgentProcessLifecycleService;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Pi\PiAgentRunnerService;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Pi\PiJsonlParser;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\ProcessLivenessWatcher;
use TaskOrchestrator\Common\Module\ChainDefinition\Application\UseCase\Query\Chain\LoadRoleProfile\LoadRoleProfileQueryHandler;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Factory\ChainDefinitionFactory;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Factory\ChainStepFactory;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Specification\Chain\FixIterationsReferenceIntegritySpecification;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Mapper\Chain\YamlChainStepMapper;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Mapper\Chain\YamlRetryPolicyMapper;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Mapper\Chain\YamlRoleConfigMapper;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Service\Chain\ResolveYamlDynamicPromptsService;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Service\Chain\YamlChainLoaderService;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\RunAgent\RunAgentCommand;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\RunAgent\RunAgentCommandHandler;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Agent\RunAgentServiceInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Prompt\PromptProviderInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ChainRunRequestVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ChainRunResultVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionRetryPolicyVo;
use TaskOrchestrator\Common\Module\ChainExecution\Integration\Service\AgentRunner\AgentDtoMapper;
use TaskOrchestrator\Common\Module\ChainExecution\Integration\Service\ChainDefinition\RoleProfileProviderService;
use TaskOrchestrator\Console\Module\Orchestrator\Command\RunCommand;
use TaskOrchestrator\Console\Module\Orchestrator\Service\TaskComplexityResolverService;
use TaskOrchestrator\Tests\Double\Component\BusTestFactory;

/**
 * Интеграционный тест: путь agent:run собирает argv через командный профиль
 * роли из реального config/chains.yaml — тот же ACL-путь, что agent:orchestrate
 * (RoleProfileProviderService → LoadRoleProfileQueryHandler → YamlChainLoaderService).
 *
 * Внешний процесс агента НЕ запускается: реальный PiAgentRunnerService::buildCommand
 * вызывается через реальный AgentRunner Application-путь (AgentDtoMapper →
 * RunAgentCommandHandler → registry), раннер-обёртка фиксирует собранный argv.
 * Заглушек, подменяющих резолв профиля или сборку команды, нет: единственная
 * подмена — финальный запуск процесса (обёртка возвращает успех без процесса).
 */
#[Group('integration')]
#[CoversClass(RunAgentCommandHandler::class)]
#[CoversClass(RoleProfileProviderService::class)]
#[CoversClass(PiAgentRunnerService::class)]
final class AgentRunCommandProfileIntegrationTest extends TestCase
{
    private const string PROJECT_ROOT = __DIR__ . '/../../..';

    /** Роль host-конфига с командным профилем qwen4_max_high. */
    private const string ROLE = 'team_lead_alex';

    /** Команда профиля qwen4_max_high из config/chains.yaml (до подстановки слотов). */
    private const array ROLE_COMMAND_PROFILE_PREFIX = [
        'pi', '--mode', 'json', '-p', '--provider', 'qwen-token-plan-individual', '--model', 'qwen4-max', '--thinking', 'high',
    ];

    private ?ChainRunRequestVo $capturedChainRequest = null;

    /** @var list<list<string>> argv, собранный реальным PiAgentRunnerService::buildCommand */
    private array $builtArgv = [];

    #[Override]
    protected function setUp(): void
    {
        $this->capturedChainRequest = null;
        $this->builtArgv = [];
    }

    #[Test]
    public function runCommandBuildsArgvFromRoleCommandProfile(): void
    {
        $tester = $this->createCommandTester();
        $exitCode = $tester->execute([
            '--role' => self::ROLE,
            '--task' => 'Интеграционная проверка командного профиля',
            '--complexity' => 'C3',
        ]);

        self::assertSame(0, $exitCode, $tester->getDisplay());

        // 1. Запрос ChainExecution несёт команду профиля роли (ACL-резолв).
        self::assertNotNull($this->capturedChainRequest);
        $command = $this->capturedChainRequest->getCommand();
        self::assertNotSame([], $command, 'пустая команда — раннер не получит профиль');
        self::assertSame(
            self::ROLE_COMMAND_PROFILE_PREFIX,
            array_slice($command, 0, count(self::ROLE_COMMAND_PROFILE_PREFIX)),
            'argv начинается с команды профиля qwen4_max_high (не pi-дефолт)',
        );
        self::assertSame('pi', $this->capturedChainRequest->getRunnerName());
        self::assertSame(
            'config/prompts/subagent/base_system.md',
            $this->capturedChainRequest->getSystemPrompt(),
            'слот @system-prompt резолвится из system_prompt_file роли',
        );
        self::assertSame(
            ['--append-system-prompt', 'docs/agents/roles/team/team_lead_alex.ru.md'],
            $this->capturedChainRequest->getRunnerArgs(),
            'слот @append-system-prompt резолвится из prompt_file роли',
        );

        // 2. Финальный argv собран реальным PiAgentRunnerService::buildCommand.
        self::assertCount(1, $this->builtArgv);
        $argv = $this->builtArgv[0];
        self::assertSame(
            self::ROLE_COMMAND_PROFILE_PREFIX,
            array_slice($argv, 0, count(self::ROLE_COMMAND_PROFILE_PREFIX)),
            'финальный argv сохраняет префикс профиля: provider qwen-token-plan-individual, model qwen4-max, thinking high',
        );
        self::assertContains('--provider', $argv, 'в pi-дефолте (['."'pi','--mode','json','-p'".']) --provider не было');

        // Слоты подставлены реальными путями к существующим файлам.
        $systemPromptIdx = (int) array_search('--system-prompt', $argv, true);
        self::assertNotFalse($systemPromptIdx);
        self::assertFileExists($argv[$systemPromptIdx + 1]);
        self::assertStringEndsWith('config/prompts/subagent/base_system.md', $argv[$systemPromptIdx + 1]);

        $appendPromptIdx = (int) array_search('--append-system-prompt', $argv, true);
        self::assertNotFalse($appendPromptIdx);
        self::assertFileExists($argv[$appendPromptIdx + 1]);
        self::assertStringEndsWith('docs/agents/roles/team/team_lead_alex.ru.md', $argv[$appendPromptIdx + 1]);

        // Ровно один --model — из профиля (model из запроса не доставляется).
        self::assertSame(1, count(array_keys($argv, '--model', true)));
        $modelIdx = (int) array_search('--model', $argv, true);
        self::assertSame('qwen4-max', $argv[$modelIdx + 1]);

        // Пользовательский промпт — последний позиционный аргумент (профиль без слота @user-prompt).
        $last = end($argv);
        self::assertStringContainsString('[Задача]:', $last);
    }

    #[Test]
    public function runnerMismatchAgainstRealProfileFailsFast(): void
    {
        $tester = $this->createCommandTester();
        $exitCode = $tester->execute([
            '--role' => self::ROLE,
            '--task' => 'task',
            '--runner' => 'codex',
            '--complexity' => 'C3',
        ]);

        self::assertSame(1, $exitCode);
        self::assertStringContainsString("использует раннер 'pi'", $this->normalizedDisplay($tester->getDisplay()));
        self::assertStringContainsString("передан --runner 'codex'", $this->normalizedDisplay($tester->getDisplay()));
        self::assertSame([], $this->builtArgv, 'fail-fast до старта агента');
    }

    #[Test]
    public function modelMismatchAgainstRealProfileFailsFast(): void
    {
        $tester = $this->createCommandTester();
        $exitCode = $tester->execute([
            '--role' => self::ROLE,
            '--task' => 'task',
            '--model' => 'claude-4',
            '--complexity' => 'C3',
        ]);

        self::assertSame(1, $exitCode);
        self::assertStringContainsString("--model 'claude-4' не совпадает", $this->normalizedDisplay($tester->getDisplay()));
        self::assertStringContainsString("('qwen4-max')", $this->normalizedDisplay($tester->getDisplay()));
        self::assertSame([], $this->builtArgv, 'fail-fast до старта агента');
    }

    #[Test]
    public function roleWithoutProfileFailsFastWithExecutableHint(): void
    {
        $tester = $this->createCommandTester();
        $exitCode = $tester->execute([
            '--role' => 'no_such_role',
            '--task' => 'task',
            '--complexity' => 'C3',
        ]);

        self::assertSame(1, $exitCode);
        $display = $this->normalizedDisplay($tester->getDisplay());
        self::assertStringContainsString('нет командного профиля', $display);
        self::assertStringContainsString('config/chains.yaml', $display);
        self::assertSame([], $this->builtArgv, 'fail-fast до старта агента');
    }

    // ──── Helpers ───────────────────────────────────────────────────────

    /**
     * Полный реальный путь Presentation → Application → Integration → ChainDefinition
     * → AgentRunner (только запуск процесса подменён обёрткой).
     */
    private function createCommandTester(): CommandTester
    {
        // ChainDefinition: реальный загрузчик host-конфига config/chains.yaml.
        $chainLoader = new YamlChainLoaderService(
            self::PROJECT_ROOT . '/config/chains.yaml',
            new ChainDefinitionFactory(new FixIterationsReferenceIntegritySpecification()),
            new YamlChainStepMapper(new ChainStepFactory(), new YamlRetryPolicyMapper()),
            new YamlRetryPolicyMapper(),
            new YamlRoleConfigMapper(),
            new ResolveYamlDynamicPromptsService(),
        );
        $loadRoleHandler = new LoadRoleProfileQueryHandler($chainLoader);

        // ChainExecution Integration: реальный ACL-резолв командного профиля роли.
        $roleProfileProvider = new RoleProfileProviderService(
            BusTestFactory::queryBus($loadRoleHandler),
        );

        // Промпт-провайдер: реальное поведение не требуется (роль несёт
        // system_prompt_file и prompt_file в chains.yaml), контент — заглушка.
        $promptProvider = $this->createStub(PromptProviderInterface::class);
        $promptProvider->method('getPromptFilePath')->willReturn('docs/agents/roles/team/' . self::ROLE . '.ru.md');

        // AgentRunner Domain: реальный реестр с обёрткой над реальным pi-раннером.
        $piRunner = new PiAgentRunnerService(
            new PiJsonlParser(),
            new RunAgentProcessLifecycleService($this->createLivenessWatcher()),
        );
        $commandCapturingRunner = new class($piRunner, $this) implements AgentRunnerInterface {
            public function __construct(
                private readonly PiAgentRunnerService $inner,
                private readonly AgentRunCommandProfileIntegrationTest $test,
            ) {
            }

            #[Override]
            public function getName(): string
            {
                return $this->inner->getName();
            }

            #[Override]
            public function isAvailable(): bool
            {
                return $this->inner->isAvailable();
            }

            #[Override]
            public function run(AgentRunRequestVo $request): AgentResultVo
            {
                // Реальная сборка argv; процесс не запускается.
                $this->test->recordBuiltArgv($this->inner->buildCommand($request));

                return AgentResultVo::createSuccess(outputText: 'integration stub');
            }
        };
        $registry = new AgentRunnerRegistryService([$commandCapturingRunner]);
        $retryFactory = $this->createStub(RetryableRunnerFactoryInterface::class);
        $runnerHandler = new RunnerRunAgentCommandHandler($registry, $retryFactory);

        // Integration AgentRunner: реальный DTO-маппер ChainExecution → AgentRunner;
        // запуск агента подменён: ChainRunRequestVo фиксируется, argv собирает
        // реальный pi-раннер (см. обёртку выше), процесс не запускается.
        $dtoMapper = new AgentDtoMapper();
        $runAgentService = new class($runnerHandler, $dtoMapper, $this) implements RunAgentServiceInterface {
            public function __construct(
                private readonly RunnerRunAgentCommandHandler $runnerHandler,
                private readonly AgentDtoMapper $dtoMapper,
                private readonly AgentRunCommandProfileIntegrationTest $test,
            ) {
            }

            #[Override]
            public function run(
                ChainRunRequestVo $request,
                ?ExecutionRetryPolicyVo $retryPolicy = null,
            ): ChainRunResultVo {
                $this->test->recordChainRequest($request);
                $this->runnerHandler->__invoke($this->dtoMapper->mapToRunAgentCommand($request, $retryPolicy));

                return ChainRunResultVo::createSuccess(outputText: 'integration stub');
            }
        };

        // Presentation: реальная команда agent:run (шина знает только хендлер agent:run).
        $application = new Application();
        $application->addCommand(new RunCommand(
            BusTestFactory::commandBus(new RunAgentCommandHandler(
                $runAgentService,
                $promptProvider,
                $roleProfileProvider,
            )),
            new TaskComplexityResolverService(),
        ));

        return new CommandTester($application->find('agent:run'));
    }

    private function createLivenessWatcher(): ProcessLivenessWatcher
    {
        return new ProcessLivenessWatcher(
            probe: new ProcessLivenessProbeUnavailableComponent(),
            clock: new ProcessLivenessClockComponent(),
            sleeper: new ProcessLivenessSleeperComponent(),
        );
    }

    /** Публичный рекордер для анонимной обёртки раннера (private-свойства недоступны). */
    public function recordBuiltArgv(array $argv): void
    {
        $this->builtArgv[] = $argv;
    }

    /** Публичный рекордер ChainRunRequestVo для анонимного RunAgentService. */
    public function recordChainRequest(ChainRunRequestVo $request): void
    {
        $this->capturedChainRequest = $request;
    }

    /**
     * Нормализует вывод CommandTester: SymfonyStyle переносит длинные строки,
     * сжимаем пробелы, чтобы ассерты на текст ошибки не зависели от ширины терминала.
     */
    private function normalizedDisplay(string $display): string
    {
        return (string) preg_replace('/\s+/', ' ', $display);
    }
}
