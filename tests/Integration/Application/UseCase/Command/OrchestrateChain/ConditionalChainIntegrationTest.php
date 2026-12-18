<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Application\UseCase\Command\OrchestrateChain;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\ChainDefinition\Application\UseCase\Query\Chain\LoadRawChain\LoadRawChainQueryHandler;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Factory\ChainDefinitionFactory;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Factory\ChainStepFactory;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Service\Chain\ChainLoaderInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Specification\Chain\FixIterationsReferenceIntegritySpecification;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Mapper\Chain\YamlChainStepMapper;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Mapper\Chain\YamlRetryPolicyMapper;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Mapper\Chain\YamlRoleConfigMapper;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Service\Chain\ResolveYamlDynamicPromptsService;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Service\Chain\YamlChainLoaderService;
use TaskOrchestrator\Common\Module\ChainExecution\Application\Service\Chain\ConditionalExecutionStrategyService;
use TaskOrchestrator\Common\Module\ChainExecution\Application\Service\Chain\StaticExecutionStrategyService;
use TaskOrchestrator\Common\Module\ChainExecution\Application\Service\ExecuteStaticChainService;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\OrchestrateChain\OrchestrateChainCommand;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\OrchestrateChain\OrchestrateChainCommandHandler;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\OrchestrateChain\OrchestrateChainResultDto;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Chain\Hook\HookExecutorInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Chain\Shared\PromptFormatterInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Condition\EvaluateConditionService;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Static\CheckStaticBudgetServiceInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Static\ExecuteAgentStepService;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Static\ExecuteQualityGateStepService;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Static\ExecuteToolStepService;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Static\FormatPromptServiceInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Static\ResolveChainRunnerServiceInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Static\ResolveStepRunnerService;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Static\RunStaticChainService;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ChainRunResultVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\HookResultVo;
use TaskOrchestrator\Common\Module\ChainExecution\Infrastructure\Service\Chain\ConditionalStepService;
use TaskOrchestrator\Common\Module\ChainExecution\Integration\Service\ChainDefinition\ChainExecutionDefinitionMapperService;
use TaskOrchestrator\Tests\Double\Component\BusTestFactory;

/**
 * Integration-тест: conditional chain end-to-end.
 *
 * Проверяет полный цикл: YAML с when-conditions → YamlChainLoaderService
 * → OrchestrateChainCommandHandler → ConditionalExecutionStrategyService
 * → EvaluateConditionService (real) → ExecuteConditionalStepService (real)
 * → RunAgentServiceInterface (stub) → OrchestrateChainResultDto.
 *
 * Покрывает сценарии:
 * - Quality gate passed → conditional step executed
 * - Quality gate failed → conditional step skipped
 * - Mixed unconditional + conditional steps
 * - Explicit type: conditional
 * - Обратная совместимость: static chain → StaticExecutionStrategyService
 * - Conditional resume → LogicException
 *
 * G6 Validation: Integration-паттерн воспроизводится на 3-й стратегии (conditional)
 * без God-interface: ConditionalExecutionStrategyService < 200 LOC, ≤15 методов.
 */
#[Group('integration')]
#[CoversClass(OrchestrateChainCommandHandler::class)]
#[CoversClass(ConditionalExecutionStrategyService::class)]
#[CoversClass(EvaluateConditionService::class)]
#[CoversClass(ConditionalStepService::class)]
#[CoversClass(YamlChainLoaderService::class)]
final class ConditionalChainIntegrationTest extends TestCase
{
    private const string FIXTURES_DIR = __DIR__ . '/../../../../_fixtures';

    private ChainLoaderInterface $chainLoader;

    private StubConditionalAgentService $conditionalAgent;

    private StubRunAgentService $staticAgent;

    private OrchestrateChainCommandHandler $handler;

    protected function setUp(): void
    {
        $this->chainLoader = new YamlChainLoaderService(self::FIXTURES_DIR . '/test_chains.yaml', new ChainDefinitionFactory(new FixIterationsReferenceIntegritySpecification()), new YamlChainStepMapper(new ChainStepFactory(), new YamlRetryPolicyMapper()), new YamlRetryPolicyMapper(), new YamlRoleConfigMapper(), new ResolveYamlDynamicPromptsService());
        $this->conditionalAgent = new StubConditionalAgentService();

        // --- Conditional strategy wiring ---
        $conditionEvaluator = new EvaluateConditionService();
        $promptFormatter = $this->createStub(PromptFormatterInterface::class);
        $promptFormatter->method('buildStaticContext')->willReturnCallback(
            static fn(string $role, string $previousOutput, string $task): string => $previousOutput,
        );

        $stepExecutor = new StubConditionalStepExecutor();
        $hookExecutor = $this->createStub(HookExecutorInterface::class);
        $hookExecutor->method('execute')->willReturn(HookResultVo::createSkipped());

        $conditionalDefinitionMapper = new ChainExecutionDefinitionMapperService(BusTestFactory::queryBus(new LoadRawChainQueryHandler($this->chainLoader)));
        $conditionalStrategy = new ConditionalExecutionStrategyService(
            $conditionEvaluator,
            $stepExecutor,
            $hookExecutor,
            $conditionalDefinitionMapper,
        );

        // --- Static strategy wiring (for backwards compatibility test) ---
        $staticAgent = new StubRunAgentService();
        $staticBudgetService = $this->createStub(CheckStaticBudgetServiceInterface::class);
        $staticBudgetService->method('shouldBreakBeforeStep')->willReturn(false);
        $staticBudgetService->method('shouldBreakAfterStep')->willReturn(false);
        $staticRunnerHelper = $this->createStub(ResolveChainRunnerServiceInterface::class);
        $staticFormatter = $this->createStub(FormatPromptServiceInterface::class);
        $staticFormatter->method('buildStaticContext')->willReturnCallback(
            static fn(string $role, string $previousOutput, string $task): string => $previousOutput,
        );
        $staticAgentRunner = new ExecuteAgentStepService(
            $staticAgent,
            $staticRunnerHelper,
            $staticFormatter,
        );
        $staticGateRunner = new ExecuteQualityGateStepService();
        $staticToolRunner = new ExecuteToolStepService();
        $staticResolveStepRunnerService = new ResolveStepRunnerService([$staticAgentRunner, $staticGateRunner, $staticToolRunner]);
        $runStaticChainService = new RunStaticChainService($staticResolveStepRunnerService, $staticBudgetService, $hookExecutor);
        $staticChainExecutor = new ExecuteStaticChainService($runStaticChainService);
        $definitionMapper = new ChainExecutionDefinitionMapperService(BusTestFactory::queryBus(new LoadRawChainQueryHandler($this->chainLoader)));
        $staticStrategy = new StaticExecutionStrategyService($staticChainExecutor, $definitionMapper);

        // --- Handler with both strategies ---
        $this->handler = new OrchestrateChainCommandHandler(
            $conditionalDefinitionMapper,
            new \ArrayIterator([$staticStrategy, $conditionalStrategy]),
        );

        // Сохраняем static stub для backwards compat теста
        $this->staticAgent = $staticAgent;
    }

    // --- Conditional chain: quality gate passed → conditional step executed ---

    #[Test]
    public function conditionalChainExecutesStepWhenQualityGatePassed(): void
    {
        // Arrange: conditional_with_quality_gate
        // Steps: analyze (agent) → tests (quality_gate: echo) → implement (when: tests.passed == true) → skip_review (when: tests.passed == false)
        // Quality gate "echo 'All tests passed'" → exit code 0 → passed = true
        $this->conditionalAgent->setResult(
            ChainRunResultVo::createSuccess('Analysis result', 50, 100, cost: 0.005),
        );

        // Act
        $result = ($this->handler)(new OrchestrateChainCommand(
            chainName: 'conditional_with_quality_gate',
            task: 'Implement feature X',
            complexity: 3,
        ));

        // Assert
        self::assertInstanceOf(OrchestrateChainResultDto::class, $result);
        self::assertCount(4, $result->stepResults);

        // Step 1: analyst (unconditional) — executed
        self::assertSame('analyst', $result->stepResults[0]->role);
        self::assertFalse($result->stepResults[0]->skipped);
        self::assertFalse($result->stepResults[0]->isError);

        // Step 2: tests (quality gate: echo) — executed
        self::assertSame('quality_gate', $result->stepResults[1]->role);
        self::assertFalse($result->stepResults[1]->skipped);
        self::assertTrue($result->stepResults[1]->passed);

        // Step 3: implement (when: steps.tests.passed == true) — executed
        self::assertSame('developer', $result->stepResults[2]->role);
        self::assertFalse($result->stepResults[2]->skipped);

        // Step 4: skip_review (when: steps.tests.passed == false) — skipped
        self::assertSame('analyst', $result->stepResults[3]->role);
        self::assertTrue($result->stepResults[3]->skipped);

        // Aggregated: skipped steps don't contribute tokens/cost
        self::assertGreaterThan(0, $result->totalInputTokens);
        self::assertGreaterThan(0, $result->totalOutputTokens);
        self::assertFalse($result->timedOut);
    }

    // --- Conditional chain: quality gate failed → conditional step skipped ---

    #[Test]
    public function conditionalChainSkipsStepWhenQualityGateFailed(): void
    {
        // Arrange: conditional_all_skip
        // Steps: lint (quality_gate: exit 1) → build (when: steps.lint.passed == true)
        // Quality gate "exit 1" → passed = false → build skipped
        $this->conditionalAgent->setResult(
            ChainRunResultVo::createSuccess('Build result', 100, 200, cost: 0.01),
        );

        // Act
        $result = ($this->handler)(new OrchestrateChainCommand(
            chainName: 'conditional_all_skip',
            task: 'Build project',
            complexity: 3,
        ));

        // Assert
        self::assertCount(2, $result->stepResults);

        // Step 1: lint (quality gate: exit 1) — executed but failed
        self::assertSame('quality_gate', $result->stepResults[0]->role);
        self::assertFalse($result->stepResults[0]->skipped);
        self::assertFalse($result->stepResults[0]->passed);

        // Step 2: build (when: steps.lint.passed == true) — skipped
        self::assertSame('developer', $result->stepResults[1]->role);
        self::assertTrue($result->stepResults[1]->skipped);

        // Skipped step: no tokens/cost contribution from agent
        self::assertSame(0, $result->totalInputTokens);
        self::assertSame(0, $result->totalOutputTokens);
        self::assertSame(0.0, $result->totalCost);
    }

    // --- Conditional chain: mixed unconditional + conditional steps ---

    #[Test]
    public function conditionalChainMixedStepsExecuteCorrectly(): void
    {
        // Arrange: conditional_mixed
        // Steps: analyze (agent) → check (quality_gate: echo 'ok') → implement (when: check.passed == true) → review (unconditional)
        $this->conditionalAgent->setResult(
            ChainRunResultVo::createSuccess('Implementation done', 200, 400, cost: 0.02),
        );

        // Act
        $result = ($this->handler)(new OrchestrateChainCommand(
            chainName: 'conditional_mixed',
            task: 'Mixed chain test',
            complexity: 3,
        ));

        // Assert
        self::assertCount(4, $result->stepResults);

        // Step 1: analyst (unconditional) — executed
        self::assertSame('analyst', $result->stepResults[0]->role);
        self::assertFalse($result->stepResults[0]->skipped);

        // Step 2: check (quality_gate: echo 'ok') — passed
        self::assertSame('quality_gate', $result->stepResults[1]->role);
        self::assertFalse($result->stepResults[1]->skipped);
        self::assertTrue($result->stepResults[1]->passed);

        // Step 3: implement (when: check.passed == true) — executed
        self::assertSame('developer', $result->stepResults[2]->role);
        self::assertFalse($result->stepResults[2]->skipped);

        // Step 4: review (unconditional) — executed
        self::assertSame('analyst', $result->stepResults[3]->role);
        self::assertFalse($result->stepResults[3]->skipped);

        self::assertGreaterThan(0.0, $result->totalTime);
    }

    // --- Conditional chain: explicit type: conditional ---

    #[Test]
    public function conditionalExplicitTypeChainExecutesCorrectly(): void
    {
        // Arrange: conditional_explicit_type
        // type: conditional, steps: analyze → tests (quality_gate) → implement (when: tests.passed == true)
        $this->conditionalAgent->setResult(
            ChainRunResultVo::createSuccess('Explicit type result', 300, 600, cost: 0.03),
        );

        // Act
        $result = ($this->handler)(new OrchestrateChainCommand(
            chainName: 'conditional_explicit_type',
            task: 'Explicit conditional',
            complexity: 3,
        ));

        // Assert
        self::assertCount(3, $result->stepResults);

        // Step 1: analyst (unconditional)
        self::assertSame('analyst', $result->stepResults[0]->role);
        self::assertFalse($result->stepResults[0]->skipped);

        // Step 2: tests (quality_gate: echo 'pass') → passed
        self::assertSame('quality_gate', $result->stepResults[1]->role);
        self::assertTrue($result->stepResults[1]->passed);

        // Step 3: implement (when: tests.passed == true) → executed
        self::assertSame('developer', $result->stepResults[2]->role);
        self::assertFalse($result->stepResults[2]->skipped);
    }

    // --- Backwards compatibility: static chain without when → StaticExecutionStrategyService ---

    #[Test]
    public function staticChainStillWorksWithBothStrategiesRegistered(): void
    {
        // Arrange: static_simple — без when-conditions, должен выбрать StaticExecutionStrategyService
        $this->staticAgent->pushSuccess('Analysis result', inputTokens: 100, outputTokens: 200, cost: 0.01);
        $this->staticAgent->pushSuccess('Implementation result', inputTokens: 150, outputTokens: 300, cost: 0.02);

        // Act
        $result = ($this->handler)(new OrchestrateChainCommand(
            chainName: 'static_simple',
            task: 'Backwards compat test',
            complexity: 3,
        ));

        // Assert: static chain works as before
        self::assertCount(2, $result->stepResults);
        self::assertSame('analyst', $result->stepResults[0]->role);
        self::assertSame('Analysis result', $result->stepResults[0]->outputText);
        self::assertSame('developer', $result->stepResults[1]->role);
        self::assertSame('Implementation result', $result->stepResults[1]->outputText);
        self::assertSame(250, $result->totalInputTokens);
        self::assertSame(500, $result->totalOutputTokens);
    }

    // --- Conditional chain: resume throws LogicException ---

    #[Test]
    public function conditionalChainResumeThrowsException(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Conditional chain does not support resume.');

        ($this->handler)(new OrchestrateChainCommand(
            chainName: 'conditional_explicit_type',
            task: 'Resume attempt',
            resumeDir: '/tmp/resume-dir',
        ));
    }
}
