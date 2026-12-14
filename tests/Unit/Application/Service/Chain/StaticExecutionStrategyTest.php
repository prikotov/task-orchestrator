<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Application\Service\Chain;

use LogicException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\ChainExecution\Application\Service\Chain\StaticExecutionStrategyService;
use TaskOrchestrator\Common\Module\ChainExecution\Application\Service\ExecuteStaticChainServiceInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\OrchestrateChain\OrchestrateChainCommand;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\OrchestrateChain\OrchestrateChainResultDto;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Enum\ChainExecutionTypeEnum;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\ChainDefinition\ChainDefinitionProviderInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionChainInfoVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionStaticChainConfigVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\StaticChainResultVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\StaticStepResultVo;

#[AllowMockObjectsWithoutExpectations]
#[CoversClass(StaticExecutionStrategyService::class)]
final class StaticExecutionStrategyTest extends TestCase
{
    private ExecuteStaticChainServiceInterface $staticChainExecutor;
    private ChainDefinitionProviderInterface $chainProvider;
    private StaticExecutionStrategyService $strategy;

    protected function setUp(): void
    {
        $this->staticChainExecutor = $this->createStub(ExecuteStaticChainServiceInterface::class);
        $this->chainProvider = $this->createMock(ChainDefinitionProviderInterface::class);
        $this->strategy = new StaticExecutionStrategyService($this->staticChainExecutor, $this->chainProvider);
    }

    // --- supports() ---

    #[Test]
    public function supportsReturnsTrueForStaticChain(): void
    {
        $chainInfo = new ExecutionChainInfoVo('static-test', ChainExecutionTypeEnum::staticType);

        self::assertTrue($this->strategy->supports($chainInfo));
    }

    #[Test]
    public function supportsReturnsFalseForDynamicChain(): void
    {
        $chainInfo = new ExecutionChainInfoVo('dynamic-test', ChainExecutionTypeEnum::dynamicType);

        self::assertFalse($this->strategy->supports($chainInfo));
    }

    // --- execute() ---

    #[Test]
    public function executeDelegatesToStaticChainExecutor(): void
    {
        $chainInfo = new ExecutionChainInfoVo('static-test', ChainExecutionTypeEnum::staticType);
        $config = $this->createStaticConfig();

        $this->chainProvider->expects(self::once())
            ->method('loadStaticChainConfig')
            ->with('static-test', 3)
            ->willReturn($config);

        $staticResult = $this->createStaticChainResult([
            new StaticStepResultVo(
                role: 'analyst',
                runner: 'pi',
                outputText: 'result',
                inputTokens: 100,
                outputTokens: 200,
                cost: 0.01,
                duration: 1.0,
                isError: false,
            ),
        ]);
        $this->staticChainExecutor->method('execute')->willReturn($staticResult);

        $result = $this->strategy->execute($chainInfo, new OrchestrateChainCommand(
            chainName: 'static-test',
            task: 'Do work',
            complexity: 3,
        ));

        self::assertInstanceOf(OrchestrateChainResultDto::class, $result);
        self::assertCount(1, $result->stepResults);
        self::assertSame('analyst', $result->stepResults[0]->role);
        self::assertSame('result', $result->stepResults[0]->outputText);
    }

    #[Test]
    public function executeUsesChainTimeoutWhenNoCliOverride(): void
    {
        // Arrange: chain.timeout=200, CLI timeout не передан (null).
        $chainInfo = new ExecutionChainInfoVo('static-test', ChainExecutionTypeEnum::staticType);
        $config = $this->createStaticConfigWithTimeout(200);
        $this->chainProvider->expects(self::once())
            ->method('loadStaticChainConfig')
            ->with('static-test', 3)
            ->willReturn($config);

        $capturedTimeout = -1;
        $this->staticChainExecutor->method('execute')
            ->willReturnCallback(
                function (
                    ExecutionStaticChainConfigVo $chain,
                    string $task,
                    ?string $workingDir,
                    int $timeout,
                ) use (&$capturedTimeout): StaticChainResultVo {
                    $capturedTimeout = $timeout;

                    return $this->createStaticChainResult([]);
                },
            );

        // Act
        $this->strategy->execute($chainInfo, new OrchestrateChainCommand(
            chainName: 'static-test',
            task: 'Do work',
            complexity: 3,
        ));

        // Assert: chain.timeout применяется, а не затирается hard default 300.
        self::assertSame(200, $capturedTimeout);
    }

    #[Test]
    public function executeCliTimeoutOverridesChainTimeout(): void
    {
        // Arrange: chain.timeout=200, но CLI явно задаёт 100.
        $chainInfo = new ExecutionChainInfoVo('static-test', ChainExecutionTypeEnum::staticType);
        $config = $this->createStaticConfigWithTimeout(200);
        $this->chainProvider->expects(self::once())
            ->method('loadStaticChainConfig')
            ->with('static-test', 3)
            ->willReturn($config);

        $capturedTimeout = -1;
        $this->staticChainExecutor->method('execute')
            ->willReturnCallback(
                function (
                    ExecutionStaticChainConfigVo $chain,
                    string $task,
                    ?string $workingDir,
                    int $timeout,
                ) use (&$capturedTimeout): StaticChainResultVo {
                    $capturedTimeout = $timeout;

                    return $this->createStaticChainResult([]);
                },
            );

        // Act
        $this->strategy->execute($chainInfo, new OrchestrateChainCommand(
            chainName: 'static-test',
            task: 'Do work',
            timeout: 100,
            complexity: 3,
        ));

        // Assert: явный CLI timeout побеждает chain config.
        self::assertSame(100, $capturedTimeout);
    }

    #[Test]
    public function executeFallsBackTo600WhenNoTimeoutAnywhere(): void
    {
        // Arrange: ни в chain, ни в CLI нет timeout.
        $chainInfo = new ExecutionChainInfoVo('static-test', ChainExecutionTypeEnum::staticType);
        $config = $this->createStaticConfig();
        $this->chainProvider->expects(self::once())
            ->method('loadStaticChainConfig')
            ->with('static-test', 3)
            ->willReturn($config);

        $capturedTimeout = -1;
        $this->staticChainExecutor->method('execute')
            ->willReturnCallback(
                function (
                    ExecutionStaticChainConfigVo $chain,
                    string $task,
                    ?string $workingDir,
                    int $timeout,
                ) use (&$capturedTimeout): StaticChainResultVo {
                    $capturedTimeout = $timeout;

                    return $this->createStaticChainResult([]);
                },
            );

        // Act
        $this->strategy->execute($chainInfo, new OrchestrateChainCommand(
            chainName: 'static-test',
            task: 'Do work',
            complexity: 3,
        ));

        // Assert: hard default static-стратегии = 600 (back-compat; intended 300 → follow-up).
        self::assertSame(600, $capturedTimeout);
    }

    // --- resume() ---

    #[Test]
    public function resumeThrowsLogicException(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Static chain does not support resume.');

        $chainInfo = new ExecutionChainInfoVo('static-test', ChainExecutionTypeEnum::staticType);
        $this->strategy->resume($chainInfo, new OrchestrateChainCommand(
            chainName: 'static-test',
            task: 'Test',
            resumeDir: '/tmp/resume',
        ));
    }

    #[Test]
    public function executePassesCommandComplexityToProvider(): void
    {
        // Сложность из OrchestrateChainCommand доходит до провайдера: отклонения
        // commands_by_complexity применяются при маппинге, до запуска агента.
        $chainInfo = new ExecutionChainInfoVo('static-test', ChainExecutionTypeEnum::staticType);
        $config = $this->createStaticConfig();

        $this->chainProvider->expects(self::once())
            ->method('loadStaticChainConfig')
            ->with('static-test', 4)
            ->willReturn($config);

        $this->staticChainExecutor->method('execute')->willReturn($this->createStaticChainResult([]));

        $this->strategy->execute($chainInfo, new OrchestrateChainCommand(
            chainName: 'static-test',
            task: 'Do work',
            complexity: 4,
        ));
    }

    #[Test]
    public function executeWithoutComplexityThrowsBeforeProviderCall(): void
    {
        // Инвариант «сложность задаётся явно»: прямой вызов стратегии без уровня
        // отклоняется, подстановка дефолта запрещена — провайдер не вызывается.
        $this->chainProvider->expects(self::never())->method('loadStaticChainConfig');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Complexity is not set for a new chain start; OrchestrateChainCommandHandler must reject it before execution.');

        $chainInfo = new ExecutionChainInfoVo('static-test', ChainExecutionTypeEnum::staticType);
        $this->strategy->execute($chainInfo, new OrchestrateChainCommand(
            chainName: 'static-test',
            task: 'Do work',
        ));
    }

    // --- Helpers ---

    private function createStaticConfig(): ExecutionStaticChainConfigVo
    {
        return $this->createStaticConfigWithTimeout(null);
    }

    private function createStaticConfigWithTimeout(?int $timeout): ExecutionStaticChainConfigVo
    {
        return new ExecutionStaticChainConfigVo(
            name: 'static-test',
            steps: [],
            fixIterations: [],
            budget: null,
            timeout: $timeout,
            roles: [],
            defaultRetryPolicy: null,
        );
    }

    /**
     * @param list<StaticStepResultVo> $steps
     */
    private function createStaticChainResult(array $steps): StaticChainResultVo
    {
        $totalInput = array_sum(array_map(static fn(StaticStepResultVo $s): int => $s->getInputTokens(), $steps));
        $totalOutput = array_sum(array_map(static fn(StaticStepResultVo $s): int => $s->getOutputTokens(), $steps));
        $totalCost = array_sum(array_map(static fn(StaticStepResultVo $s): float => $s->getCost(), $steps));

        return new StaticChainResultVo(
            stepResults: $steps,
            totalTime: 3.5,
            totalInputTokens: $totalInput,
            totalOutputTokens: $totalOutput,
            totalCost: $totalCost,
            budgetExceeded: false,
            budgetLimit: 0.0,
            budgetExceededRole: null,
            totalIterations: 1,
        );
    }
}
