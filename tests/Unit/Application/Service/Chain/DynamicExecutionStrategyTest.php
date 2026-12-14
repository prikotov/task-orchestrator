<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Application\Service\Chain;

use LogicException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\OrchestrateChain\OrchestrateChainCommand;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Enum\ChainExecutionTypeEnum;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionChainInfoVo;
use TaskOrchestrator\Common\Module\DynamicLoop\Integration\Service\ChainExecution\DynamicExecutionStrategy;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\Service\Audit\DynamicLoopAuditLoggerFactoryInterface;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\Service\Audit\DynamicLoopAuditLoggerInterface;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\Service\Dynamic\BuildDynamicContextService;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\Service\Dynamic\RunDynamicLoopServiceInterface;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\Service\Dynamic\SessionCompletedNotifierInterface;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\Service\ChainDefinition\ChainDefinitionProviderInterface;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\Service\Session\DynamicLoopSessionLoggerInterface;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\DynamicLoopConfigVo;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\DynamicLoopContextVo;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\DynamicLoopPromptConfigVo;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\DynamicLoopResultVo;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\DynamicLoopSessionStateVo;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\DynamicRoundResultVo;

#[AllowMockObjectsWithoutExpectations]
#[CoversClass(DynamicExecutionStrategy::class)]
final class DynamicExecutionStrategyTest extends TestCase
{
    private RunDynamicLoopServiceInterface $dynamicLoopRunner;
    private BuildDynamicContextService $contextBuilder;
    private DynamicLoopSessionLoggerInterface $sessionLogger;
    private DynamicLoopAuditLoggerFactoryInterface $auditLoggerFactory;
    private SessionCompletedNotifierInterface $sessionNotifier;
    private ChainDefinitionProviderInterface $chainProvider;
    private DynamicExecutionStrategy $strategy;

    protected function setUp(): void
    {
        $this->dynamicLoopRunner = $this->createStub(RunDynamicLoopServiceInterface::class);
        $this->contextBuilder = new BuildDynamicContextService();
        $this->sessionLogger = $this->createStub(DynamicLoopSessionLoggerInterface::class);
        $this->auditLoggerFactory = $this->createMock(DynamicLoopAuditLoggerFactoryInterface::class);
        $this->sessionNotifier = $this->createStub(SessionCompletedNotifierInterface::class);
        $this->chainProvider = $this->createMock(ChainDefinitionProviderInterface::class);

        $this->sessionLogger->method('startSession')->willReturn('/tmp/test-session');
        $this->sessionLogger->method('logInvocation');
        $this->sessionLogger->method('completeSession');
        $this->sessionLogger->method('interruptSession');

        $this->strategy = $this->createStrategy();
    }

    private function createStrategy(): DynamicExecutionStrategy
    {
        return new DynamicExecutionStrategy(
            $this->contextBuilder,
            $this->dynamicLoopRunner,
            $this->sessionLogger,
            $this->chainProvider,
            $this->auditLoggerFactory,
            $this->sessionNotifier,
        );
    }

    // --- supports() ---

    #[Test]
    public function supportsReturnsTrueForDynamicChain(): void
    {
        $chainInfo = new ExecutionChainInfoVo('test', ChainExecutionTypeEnum::dynamicType);

        self::assertTrue($this->strategy->supports($chainInfo));
    }

    #[Test]
    public function supportsReturnsFalseForStaticChain(): void
    {
        $chainInfo = new ExecutionChainInfoVo('test', ChainExecutionTypeEnum::staticType);

        self::assertFalse($this->strategy->supports($chainInfo));
    }

    // --- execute() ---

    #[Test]
    public function executeRunsDynamicLoopWithFacilitatorDone(): void
    {
        $this->setUpDynamicConfig('brainstorm');

        $loopResult = new DynamicLoopResultVo(
            roundResults: [
                new DynamicRoundResultVo(round: 1, role: 'system_analyst', isFacilitator: true, outputText: '{"next_role":"architect"}', inputTokens: 200, outputTokens: 20, cost: 0.02, duration: 1.0, isError: false, errorMessage: null, invocation: '', systemPrompt: '', userPrompt: ''),
                new DynamicRoundResultVo(round: 2, role: 'architect', isFacilitator: false, outputText: 'Architect suggests microservices.', inputTokens: 300, outputTokens: 100, cost: 0.05, duration: 2.0, isError: false, errorMessage: null, invocation: '', systemPrompt: '', userPrompt: ''),
                new DynamicRoundResultVo(round: 3, role: 'system_analyst', isFacilitator: true, outputText: '{"done":true}', inputTokens: 400, outputTokens: 50, cost: 0.04, duration: 1.5, isError: false, errorMessage: null, invocation: '', systemPrompt: '', userPrompt: ''),
            ],
            totalTime: 4.5,
            totalInputTokens: 900,
            totalOutputTokens: 170,
            totalCost: 0.11,
            synthesis: 'Use microservices approach',
            maxRoundsReached: false,
        );

        $this->dynamicLoopRunner->method('execute')->willReturn($loopResult);

        $result = $this->strategy->execute(
            new ExecutionChainInfoVo('brainstorm', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'brainstorm',
                task: 'Design a new system',
                complexity: 3,
            ),
        );

        self::assertCount(3, $result->roundResults);
        self::assertEmpty($result->stepResults);
        self::assertSame('Use microservices approach', $result->synthesis);
        self::assertFalse($result->maxRoundsReached);
        self::assertSame('/tmp/test-session', $result->sessionDir);
    }

    #[Test]
    public function executeUsesQueryOverrides(): void
    {
        $this->setUpDynamicConfig('dyn-override');

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 0.0,
            totalInputTokens: 0,
            totalOutputTokens: 0,
            totalCost: 0.0,
            synthesis: 'Quick summary',
            maxRoundsReached: false,
        );

        $capturedContext = null;
        $this->dynamicLoopRunner->method('execute')->willReturnCallback(
            function (
                DynamicLoopConfigVo $config,
                DynamicLoopContextVo $context,
            ) use (
                &$capturedContext,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedContext = $context;

                return $loopResult;
            },
        );

        $result = $this->strategy->execute(
            new ExecutionChainInfoVo('dyn-override', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'dyn-override',
                task: 'Test',
                facilitator: 'custom_facilitator',
                maxRounds: 2,
                complexity: 3,
            ),
        );

        self::assertSame('Quick summary', $result->synthesis);
        self::assertSame('custom_facilitator', $capturedContext->getFacilitatorRole());
        self::assertSame(2, $capturedContext->getMaxRounds());
    }

    #[Test]
    public function executeWithTopicOverride(): void
    {
        $this->setUpDynamicConfig('dyn-topic');

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 0.0,
            totalInputTokens: 0,
            totalOutputTokens: 0,
            totalCost: 0.0,
            synthesis: 'Done',
            maxRoundsReached: false,
        );

        $capturedTopic = null;
        $this->dynamicLoopRunner->method('execute')->willReturnCallback(
            function (
                DynamicLoopConfigVo $config,
                DynamicLoopContextVo $context,
            ) use (
                &$capturedTopic,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedTopic = $context->getTopic();

                return $loopResult;
            },
        );

        $this->strategy->execute(
            new ExecutionChainInfoVo('dyn-topic', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'dyn-topic',
                task: 'task text',
                topic: 'Custom topic',
                complexity: 3,
            ),
        );

        self::assertSame('Custom topic', $capturedTopic);
    }

    #[Test]
    public function executeStartsAndFinalizesSession(): void
    {
        $this->setUpDynamicConfig('brainstorm');

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 1.0,
            totalInputTokens: 100,
            totalOutputTokens: 50,
            totalCost: 0.01,
            synthesis: 'Result',
            maxRoundsReached: false,
        );

        $this->dynamicLoopRunner->method('execute')->willReturn($loopResult);

        $startSessionCalled = false;
        $completeSessionCalled = false;
        $this->sessionLogger->method('startSession')
            ->willReturnCallback(function () use (&$startSessionCalled): string {
                $startSessionCalled = true;

                return '/tmp/session';
            });
        $this->sessionLogger->method('completeSession')
            ->willReturnCallback(function () use (&$completeSessionCalled): void {
                $completeSessionCalled = true;
            });

        $this->strategy->execute(
            new ExecutionChainInfoVo('brainstorm', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'brainstorm',
                task: 'Test',
                complexity: 3,
            ),
        );

        self::assertTrue($startSessionCalled);
        self::assertTrue($completeSessionCalled);
    }

    #[Test]
    public function executeInterruptsSessionWhenNoSynthesis(): void
    {
        $this->setUpDynamicConfig('interrupt');

        $loopResult = new DynamicLoopResultVo(
            roundResults: [
                new DynamicRoundResultVo(round: 1, role: 'facilitator', isFacilitator: true, outputText: 'error', inputTokens: 0, outputTokens: 0, cost: 0.0, duration: 0.0, isError: true, errorMessage: 'Agent error', invocation: '', systemPrompt: '', userPrompt: ''),
            ],
            totalTime: 0.0,
            totalInputTokens: 0,
            totalOutputTokens: 0,
            totalCost: 0.0,
            synthesis: null,
            maxRoundsReached: false,
            interruptionReason: 'agent_error',
        );

        $this->dynamicLoopRunner->method('execute')->willReturn($loopResult);

        $interruptCalled = false;
        $this->sessionLogger->method('interruptSession')
            ->willReturnCallback(function () use (&$interruptCalled): void {
                $interruptCalled = true;
            });

        $result = $this->strategy->execute(
            new ExecutionChainInfoVo('interrupt', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'interrupt',
                task: 'Test',
                complexity: 3,
            ),
        );

        self::assertTrue($interruptCalled);
        self::assertNull($result->synthesis);
    }

    #[Test]
    public function executeLogsInvocation(): void
    {
        $this->setUpDynamicConfig('brainstorm', 1);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 0.0,
            totalInputTokens: 0,
            totalOutputTokens: 0,
            totalCost: 0.0,
            synthesis: 'Done',
            maxRoundsReached: false,
        );

        $this->dynamicLoopRunner->method('execute')->willReturn($loopResult);

        $logCapture = null;
        $this->sessionLogger->method('logInvocation')
            ->willReturnCallback(function (array $inv) use (&$logCapture): void {
                $logCapture = $inv;
            });

        $this->strategy->execute(
            new ExecutionChainInfoVo('brainstorm', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'brainstorm',
                task: 'Design a system',
                timeout: 60,
                complexity: 3,
            ),
        );

        self::assertNotNull($logCapture);
        self::assertSame('Design a system', $logCapture['task']);
        self::assertSame(60, $logCapture['timeout']);
        self::assertSame('system_analyst', $logCapture['facilitator']);
        self::assertSame(1, $logCapture['max_rounds']);
    }

    #[Test]
    public function executeUsesChainTimeoutWhenNoCliOverride(): void
    {
        $this->setUpDynamicConfig('timed_chain', timeout: 600);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 0.0,
            totalInputTokens: 0,
            totalOutputTokens: 0,
            totalCost: 0.0,
            synthesis: 'Done',
            maxRoundsReached: false,
        );

        $capturedTimeout = null;
        $this->dynamicLoopRunner->method('execute')->willReturnCallback(
            function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $context,
            ) use (
                &$capturedTimeout,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedTimeout = $context->getTimeout();

                return $loopResult;
            },
        );

        $this->strategy->execute(
            new ExecutionChainInfoVo('timed_chain', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'timed_chain',
                task: 'Test',
                complexity: 3,
            ),
        );

        self::assertSame(600, $capturedTimeout);
    }

    #[Test]
    public function executeCliTimeoutOverridesChain(): void
    {
        $this->setUpDynamicConfig('timed_chain', timeout: 600);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 0.0,
            totalInputTokens: 0,
            totalOutputTokens: 0,
            totalCost: 0.0,
            synthesis: 'Done',
            maxRoundsReached: false,
        );

        $capturedTimeout = null;
        $this->dynamicLoopRunner->method('execute')->willReturnCallback(
            function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $context,
            ) use (
                &$capturedTimeout,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedTimeout = $context->getTimeout();

                return $loopResult;
            },
        );

        $this->strategy->execute(
            new ExecutionChainInfoVo('timed_chain', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'timed_chain',
                task: 'Test',
                timeout: 300,
                complexity: 3,
            ),
        );

        self::assertSame(300, $capturedTimeout);
    }

    #[Test]
    public function executeDefaultsTo600WhenNoTimeoutAnyWhere(): void
    {
        $this->setUpDynamicConfig('no_timeout');

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 0.0,
            totalInputTokens: 0,
            totalOutputTokens: 0,
            totalCost: 0.0,
            synthesis: 'Done',
            maxRoundsReached: false,
        );

        $capturedTimeout = null;
        $this->dynamicLoopRunner->method('execute')->willReturnCallback(
            function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $context,
            ) use (
                &$capturedTimeout,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedTimeout = $context->getTimeout();

                return $loopResult;
            },
        );

        $this->strategy->execute(
            new ExecutionChainInfoVo('no_timeout', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'no_timeout',
                task: 'Test',
                complexity: 3,
            ),
        );

        self::assertSame(600, $capturedTimeout);
    }

    #[Test]
    public function executeUsesChainMaxTimeWhenNoCliOverride(): void
    {
        // Arrange: chain.max_time=1800, CLI maxTime не передан (null).
        $this->setUpDynamicConfig('maxtimed_chain', maxTime: 1800);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 0.0,
            totalInputTokens: 0,
            totalOutputTokens: 0,
            totalCost: 0.0,
            synthesis: 'Done',
            maxRoundsReached: false,
        );

        $capturedMaxTime = -1;
        $this->dynamicLoopRunner->method('execute')->willReturnCallback(
            function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $context,
            ) use (
                &$capturedMaxTime,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedMaxTime = $context->getMaxTime();

                return $loopResult;
            },
        );

        // Act
        $this->strategy->execute(
            new ExecutionChainInfoVo('maxtimed_chain', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'maxtimed_chain',
                task: 'Test',
                complexity: 3,
            ),
        );

        // Assert: chain.max_time применяется, CLI default его не затирает.
        self::assertSame(1800, $capturedMaxTime);
    }

    #[Test]
    public function executeCliMaxTimeOverridesChain(): void
    {
        // Arrange: chain.max_time=1800, но CLI явно задаёт 900.
        $this->setUpDynamicConfig('maxtimed_chain', maxTime: 1800);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 0.0,
            totalInputTokens: 0,
            totalOutputTokens: 0,
            totalCost: 0.0,
            synthesis: 'Done',
            maxRoundsReached: false,
        );

        $capturedMaxTime = -1;
        $this->dynamicLoopRunner->method('execute')->willReturnCallback(
            function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $context,
            ) use (
                &$capturedMaxTime,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedMaxTime = $context->getMaxTime();

                return $loopResult;
            },
        );

        // Act
        $this->strategy->execute(
            new ExecutionChainInfoVo('maxtimed_chain', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'maxtimed_chain',
                task: 'Test',
                maxTime: 900,
                complexity: 3,
            ),
        );

        // Assert: явный CLI maxTime побеждает chain config.
        self::assertSame(900, $capturedMaxTime);
    }

    #[Test]
    public function executeDefaultsTo3600WhenNoMaxTimeAnywhere(): void
    {
        // Arrange: ни в chain, ни в CLI нет max_time.
        $this->setUpDynamicConfig('no_maxtime');

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 0.0,
            totalInputTokens: 0,
            totalOutputTokens: 0,
            totalCost: 0.0,
            synthesis: 'Done',
            maxRoundsReached: false,
        );

        $capturedMaxTime = -1;
        $this->dynamicLoopRunner->method('execute')->willReturnCallback(
            function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $context,
            ) use (
                &$capturedMaxTime,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedMaxTime = $context->getMaxTime();

                return $loopResult;
            },
        );

        // Act
        $this->strategy->execute(
            new ExecutionChainInfoVo('no_maxtime', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'no_maxtime',
                task: 'Test',
                complexity: 3,
            ),
        );

        // Assert: hard default 3600.
        self::assertSame(3600, $capturedMaxTime);
    }

    // --- Audit logger tests ---

    #[Test]
    public function executeCreatesAuditLoggerFromSessionDir(): void
    {
        $sessionDir = '/tmp/test-session';
        $auditLogger = $this->createStub(DynamicLoopAuditLoggerInterface::class);

        $this->setUpDynamicConfig('audit-dynamic');

        $this->auditLoggerFactory->expects(self::once())
            ->method('create')
            ->with($sessionDir . '/audit.jsonl')
            ->willReturn($auditLogger);

        $capturedLogger = null;
        $this->dynamicLoopRunner->method('execute')
            ->willReturnCallback(function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $ctx,
                int $startRound = 0,
                string $history = '',
                string $journal = '',
                ?DynamicLoopAuditLoggerInterface $logger = null,
            ) use (&$capturedLogger): DynamicLoopResultVo {
                $capturedLogger = $logger;

                return new DynamicLoopResultVo(
                    roundResults: [],
                    totalTime: 0.0,
                    totalInputTokens: 0,
                    totalOutputTokens: 0,
                    totalCost: 0.0,
                    synthesis: 'Done',
                    maxRoundsReached: false,
                );
            });

        $this->strategy->execute(
            new ExecutionChainInfoVo('audit-dynamic', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'audit-dynamic',
                task: 'Test',
                complexity: 3,
            ),
        );

        self::assertSame($auditLogger, $capturedLogger);
    }

    #[Test]
    public function executeWithNoAuditLogPassesNull(): void
    {
        $this->setUpDynamicConfig('audit-disabled');

        $capturedLogger = 'not-null';
        $this->dynamicLoopRunner->method('execute')
            ->willReturnCallback(function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $ctx,
                int $startRound = 0,
                string $history = '',
                string $journal = '',
                ?DynamicLoopAuditLoggerInterface $logger = null,
            ) use (&$capturedLogger): DynamicLoopResultVo {
                $capturedLogger = $logger;

                return new DynamicLoopResultVo(
                    roundResults: [],
                    totalTime: 0.0,
                    totalInputTokens: 0,
                    totalOutputTokens: 0,
                    totalCost: 0.0,
                    synthesis: 'Done',
                    maxRoundsReached: false,
                );
            });

        $this->strategy->execute(
            new ExecutionChainInfoVo('audit-disabled', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'audit-disabled',
                task: 'Test',
                noAuditLog: true,
                complexity: 3,
            ),
        );

        self::assertNull($capturedLogger);
    }

    #[Test]
    public function executePassesCommandComplexityToProvider(): void
    {
        // Сложность из OrchestrateChainCommand доходит до провайдера: отклонения
        // commands_by_complexity применяются при маппинге, до запуска агента.
        $this->setUpDynamicConfig('complexity-aware', complexity: 4);

        $this->dynamicLoopRunner->method('execute')
            ->willReturn(new DynamicLoopResultVo(
                roundResults: [],
                totalTime: 0.0,
                totalInputTokens: 0,
                totalOutputTokens: 0,
                totalCost: 0.0,
                synthesis: 'Done',
                maxRoundsReached: false,
            ));

        $this->strategy->execute(
            new ExecutionChainInfoVo('complexity-aware', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'complexity-aware',
                task: 'Test',
                complexity: 4,
            ),
        );
    }

    #[Test]
    public function executeWithoutComplexityThrowsBeforeProviderCall(): void
    {
        // Инвариант «сложность задаётся явно»: прямой вызов стратегии без уровня
        // отклоняется, подстановка дефолта запрещена — сессия не стартует,
        // провайдер не вызывается.
        $this->chainProvider->expects(self::never())->method('loadDynamicChainConfig');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Complexity is not set for a new chain start; OrchestrateChainCommandHandler must reject it before execution.');

        $this->strategy->execute(
            new ExecutionChainInfoVo('brainstorm', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'brainstorm',
                task: 'Design a new system',
            ),
        );
    }

    // --- resume() ---

    #[Test]
    public function resumeThrowsWhenStateIsNull(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Failed to resume session');

        // При null-state resume() падает раньше загрузки конфига — провайдер не вызывается.
        $this->chainProvider->expects(self::never())
            ->method('loadDynamicChainConfig');

        $this->sessionLogger->method('resumeSession');
        $this->sessionLogger->method('getResumedState')->willReturn(null);

        $this->strategy->resume(
            new ExecutionChainInfoVo('test', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'test',
                task: 'Test',
                resumeDir: '/tmp/resume-dir',
            ),
        );
    }

    #[Test]
    public function resumeResumesWithState(): void
    {
        $this->setUpDynamicConfig('brainstorm', 5);

        $state = new DynamicLoopSessionStateVo(
            topic: 'Resumed topic',
            facilitator: 'facilitator',
            participants: ['participant'],
            maxRounds: 5,
            completedRounds: 3,
            discussionHistory: 'History',
            facilitatorJournal: 'Journal',
            complexity: 3,
        );

        $this->sessionLogger->method('resumeSession');
        $this->sessionLogger->method('getResumedState')->willReturn($state);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 1.0,
            totalInputTokens: 100,
            totalOutputTokens: 50,
            totalCost: 0.01,
            synthesis: 'Resumed result',
            maxRoundsReached: false,
        );

        $capturedStartRound = 0;
        $capturedHistory = '';
        $capturedJournal = '';
        $this->dynamicLoopRunner->method('execute')
            ->willReturnCallback(function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $ctx,
                int $startRound = 0,
                string $history = '',
                string $journal = '',
                ?DynamicLoopAuditLoggerInterface $auditLogger = null,
            ) use (
                &$capturedStartRound,
                &$capturedHistory,
                &$capturedJournal,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedStartRound = $startRound;
                $capturedHistory = $history;
                $capturedJournal = $journal;

                return $loopResult;
            });

        $result = $this->strategy->resume(
            new ExecutionChainInfoVo('brainstorm', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'brainstorm',
                task: 'Test',
                resumeDir: '/tmp/resume-dir',
            ),
        );

        self::assertSame('Resumed result', $result->synthesis);
        self::assertSame('/tmp/resume-dir', $result->sessionDir);
        self::assertSame(3, $capturedStartRound);
        self::assertSame('History', $capturedHistory);
        self::assertSame('Journal', $capturedJournal);
    }

    #[Test]
    public function resumePassesCommandTaskAsAddendumToContext(): void
    {
        $this->setUpDynamicConfig('brainstorm', 5);

        $state = new DynamicLoopSessionStateVo(
            topic: 'Original topic',
            facilitator: 'facilitator',
            participants: ['participant'],
            maxRounds: 5,
            completedRounds: 2,
            discussionHistory: 'History',
            facilitatorJournal: 'Journal',
            complexity: 3,
        );

        $this->sessionLogger->method('resumeSession');
        $this->sessionLogger->method('getResumedState')->willReturn($state);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 1.0,
            totalInputTokens: 100,
            totalOutputTokens: 50,
            totalCost: 0.01,
            synthesis: 'Done',
            maxRoundsReached: false,
        );

        $capturedAddendum = 'unset';
        $capturedTopic = '';
        $this->dynamicLoopRunner->method('execute')
            ->willReturnCallback(function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $ctx,
            ) use (
                &$capturedAddendum,
                &$capturedTopic,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedAddendum = $ctx->getTaskAddendum();
                $capturedTopic = $ctx->getTopic();

                return $loopResult;
            });

        $this->strategy->resume(
            new ExecutionChainInfoVo('brainstorm', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'brainstorm',
                task: 'Появились скриншоты, дайте слово участникам',
                resumeDir: '/tmp/resume-dir',
            ),
        );

        // Task-аргумент доходит до контекста фасилитатора, тема берётся из сессии.
        self::assertSame('Появились скриншоты, дайте слово участникам', $capturedAddendum);
        self::assertSame('Original topic', $capturedTopic);
    }

    #[Test]
    public function executeLeavesAddendumNull(): void
    {
        $this->setUpDynamicConfig('brainstorm', 5);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 1.0,
            totalInputTokens: 100,
            totalOutputTokens: 50,
            totalCost: 0.01,
            synthesis: 'Done',
            maxRoundsReached: false,
        );

        $capturedAddendum = 'unset';
        $this->dynamicLoopRunner->method('execute')
            ->willReturnCallback(function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $ctx,
            ) use (
                &$capturedAddendum,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedAddendum = $ctx->getTaskAddendum();

                return $loopResult;
            });

        $this->strategy->execute(
            new ExecutionChainInfoVo('brainstorm', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'brainstorm',
                task: 'Design a new system',
                complexity: 3,
            ),
        );

        // При обычном запуске task уже является темой — дополнения нет.
        self::assertNull($capturedAddendum);
    }

    #[Test]
    public function resumeUsesChainTimeoutWhenNoCliOverride(): void
    {
        $this->setUpDynamicConfig('timed_chain', timeout: 600);

        $state = new DynamicLoopSessionStateVo(
            topic: 'Resumed topic',
            facilitator: 'facilitator',
            participants: ['participant'],
            maxRounds: 5,
            completedRounds: 2,
            discussionHistory: 'History',
            facilitatorJournal: 'Journal',
            complexity: 3,
        );

        $this->sessionLogger->method('resumeSession');
        $this->sessionLogger->method('getResumedState')->willReturn($state);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 1.0,
            totalInputTokens: 100,
            totalOutputTokens: 50,
            totalCost: 0.01,
            synthesis: 'Resumed with chain timeout',
            maxRoundsReached: false,
        );

        $capturedTimeout = null;
        $this->dynamicLoopRunner->method('execute')
            ->willReturnCallback(function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $ctx,
                int $startRound = 0,
                string $history = '',
                string $journal = '',
                ?DynamicLoopAuditLoggerInterface $auditLogger = null,
            ) use (
                &$capturedTimeout,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedTimeout = $ctx->getTimeout();

                return $loopResult;
            });

        $this->strategy->resume(
            new ExecutionChainInfoVo('timed_chain', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'timed_chain',
                task: 'Test',
                resumeDir: '/tmp/resume-dir',
            ),
        );

        self::assertSame(600, $capturedTimeout);
    }

    #[Test]
    public function resumeCliTimeoutOverridesChainTimeout(): void
    {
        $this->setUpDynamicConfig('timed_chain', timeout: 600);

        $state = new DynamicLoopSessionStateVo(
            topic: 'Resumed topic',
            facilitator: 'facilitator',
            participants: ['participant'],
            maxRounds: 5,
            completedRounds: 2,
            discussionHistory: 'History',
            facilitatorJournal: 'Journal',
            complexity: 3,
        );

        $this->sessionLogger->method('resumeSession');
        $this->sessionLogger->method('getResumedState')->willReturn($state);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 1.0,
            totalInputTokens: 100,
            totalOutputTokens: 50,
            totalCost: 0.01,
            synthesis: 'Resumed with CLI timeout',
            maxRoundsReached: false,
        );

        $capturedTimeout = null;
        $this->dynamicLoopRunner->method('execute')
            ->willReturnCallback(function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $ctx,
                int $startRound = 0,
                string $history = '',
                string $journal = '',
                ?DynamicLoopAuditLoggerInterface $auditLogger = null,
            ) use (
                &$capturedTimeout,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedTimeout = $ctx->getTimeout();

                return $loopResult;
            });

        $this->strategy->resume(
            new ExecutionChainInfoVo('timed_chain', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'timed_chain',
                task: 'Test',
                timeout: 300,
                resumeDir: '/tmp/resume-dir',
            ),
        );

        self::assertSame(300, $capturedTimeout);
    }

    #[Test]
    public function resumeFallsBackTo600WhenNoTimeoutAnywhere(): void
    {
        $this->setUpDynamicConfig('no_timeout');

        $state = new DynamicLoopSessionStateVo(
            topic: 'Resumed topic',
            facilitator: 'facilitator',
            participants: ['participant'],
            maxRounds: 5,
            completedRounds: 2,
            discussionHistory: 'History',
            facilitatorJournal: 'Journal',
            complexity: 3,
        );

        $this->sessionLogger->method('resumeSession');
        $this->sessionLogger->method('getResumedState')->willReturn($state);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 1.0,
            totalInputTokens: 100,
            totalOutputTokens: 50,
            totalCost: 0.01,
            synthesis: 'Resumed with default timeout',
            maxRoundsReached: false,
        );

        $capturedTimeout = null;
        $this->dynamicLoopRunner->method('execute')
            ->willReturnCallback(function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $ctx,
                int $startRound = 0,
                string $history = '',
                string $journal = '',
                ?DynamicLoopAuditLoggerInterface $auditLogger = null,
            ) use (
                &$capturedTimeout,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedTimeout = $ctx->getTimeout();

                return $loopResult;
            });

        $this->strategy->resume(
            new ExecutionChainInfoVo('no_timeout', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'no_timeout',
                task: 'Test',
                resumeDir: '/tmp/resume-dir',
            ),
        );

        self::assertSame(600, $capturedTimeout);
    }

    #[Test]
    public function resumeUsesChainMaxTimeWhenNoCliOverride(): void
    {
        // Arrange: chain.max_time=1800, resume без явного CLI maxTime.
        $this->setUpDynamicConfig('maxtimed_chain', maxTime: 1800);

        $state = new DynamicLoopSessionStateVo(
            topic: 'Resumed topic',
            facilitator: 'facilitator',
            participants: ['participant'],
            maxRounds: 5,
            completedRounds: 2,
            discussionHistory: 'History',
            facilitatorJournal: 'Journal',
            complexity: 3,
        );

        $this->sessionLogger->method('resumeSession');
        $this->sessionLogger->method('getResumedState')->willReturn($state);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 1.0,
            totalInputTokens: 100,
            totalOutputTokens: 50,
            totalCost: 0.01,
            synthesis: 'Resumed with chain max_time',
            maxRoundsReached: false,
        );

        $capturedMaxTime = -1;
        $this->dynamicLoopRunner->method('execute')
            ->willReturnCallback(function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $ctx,
                int $startRound = 0,
                string $history = '',
                string $journal = '',
                ?DynamicLoopAuditLoggerInterface $auditLogger = null,
            ) use (
                &$capturedMaxTime,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedMaxTime = $ctx->getMaxTime();

                return $loopResult;
            });

        // Act
        $this->strategy->resume(
            new ExecutionChainInfoVo('maxtimed_chain', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'maxtimed_chain',
                task: 'Test',
                resumeDir: '/tmp/resume-dir',
            ),
        );

        // Assert: precedence для resume идентичен initial run.
        self::assertSame(1800, $capturedMaxTime);
    }

    #[Test]
    public function resumeCliMaxTimeOverridesChain(): void
    {
        // Arrange: chain.max_time=1800, но CLI явно задаёт 900.
        $this->setUpDynamicConfig('maxtimed_chain', maxTime: 1800);

        $state = new DynamicLoopSessionStateVo(
            topic: 'Resumed topic',
            facilitator: 'facilitator',
            participants: ['participant'],
            maxRounds: 5,
            completedRounds: 2,
            discussionHistory: 'History',
            facilitatorJournal: 'Journal',
            complexity: 3,
        );

        $this->sessionLogger->method('resumeSession');
        $this->sessionLogger->method('getResumedState')->willReturn($state);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 1.0,
            totalInputTokens: 100,
            totalOutputTokens: 50,
            totalCost: 0.01,
            synthesis: 'Resumed with CLI max_time',
            maxRoundsReached: false,
        );

        $capturedMaxTime = -1;
        $this->dynamicLoopRunner->method('execute')
            ->willReturnCallback(function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $ctx,
                int $startRound = 0,
                string $history = '',
                string $journal = '',
                ?DynamicLoopAuditLoggerInterface $auditLogger = null,
            ) use (
                &$capturedMaxTime,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedMaxTime = $ctx->getMaxTime();

                return $loopResult;
            });

        // Act
        $this->strategy->resume(
            new ExecutionChainInfoVo('maxtimed_chain', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'maxtimed_chain',
                task: 'Test',
                maxTime: 900,
                resumeDir: '/tmp/resume-dir',
            ),
        );

        // Assert
        self::assertSame(900, $capturedMaxTime);
    }

    #[Test]
    public function resumeFallsBackTo3600WhenNoMaxTimeAnywhere(): void
    {
        // Arrange: ни в chain, ни в CLI нет max_time.
        $this->setUpDynamicConfig('no_maxtime');

        $state = new DynamicLoopSessionStateVo(
            topic: 'Resumed topic',
            facilitator: 'facilitator',
            participants: ['participant'],
            maxRounds: 5,
            completedRounds: 2,
            discussionHistory: 'History',
            facilitatorJournal: 'Journal',
            complexity: 3,
        );

        $this->sessionLogger->method('resumeSession');
        $this->sessionLogger->method('getResumedState')->willReturn($state);

        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 1.0,
            totalInputTokens: 100,
            totalOutputTokens: 50,
            totalCost: 0.01,
            synthesis: 'Resumed with default max_time',
            maxRoundsReached: false,
        );

        $capturedMaxTime = -1;
        $this->dynamicLoopRunner->method('execute')
            ->willReturnCallback(function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $ctx,
                int $startRound = 0,
                string $history = '',
                string $journal = '',
                ?DynamicLoopAuditLoggerInterface $auditLogger = null,
            ) use (
                &$capturedMaxTime,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedMaxTime = $ctx->getMaxTime();

                return $loopResult;
            });

        // Act
        $this->strategy->resume(
            new ExecutionChainInfoVo('no_maxtime', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'no_maxtime',
                task: 'Test',
                resumeDir: '/tmp/resume-dir',
            ),
        );

        // Assert: hard default 3600.
        self::assertSame(3600, $capturedMaxTime);
    }

    #[Test]
    public function resumeCreatesAuditLoggerFromResumeDir(): void
    {
        $this->setUpDynamicConfig('brainstorm', 5);

        $state = new DynamicLoopSessionStateVo(
            topic: 'Resumed topic',
            facilitator: 'facilitator',
            participants: ['participant'],
            maxRounds: 5,
            completedRounds: 3,
            discussionHistory: 'History',
            facilitatorJournal: 'Journal',
            complexity: 3,
        );

        $this->sessionLogger->method('resumeSession');
        $this->sessionLogger->method('getResumedState')->willReturn($state);

        $auditLogger = $this->createStub(DynamicLoopAuditLoggerInterface::class);
        $this->auditLoggerFactory->expects(self::once())
            ->method('create')
            ->with('/tmp/resume-dir/audit.jsonl')
            ->willReturn($auditLogger);

        $capturedLogger = null;
        $loopResult = new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 1.0,
            totalInputTokens: 100,
            totalOutputTokens: 50,
            totalCost: 0.01,
            synthesis: 'Resumed result',
            maxRoundsReached: false,
        );
        $this->dynamicLoopRunner->method('execute')
            ->willReturnCallback(function (
                DynamicLoopConfigVo $c,
                DynamicLoopContextVo $ctx,
                int $startRound = 0,
                string $history = '',
                string $journal = '',
                ?DynamicLoopAuditLoggerInterface $logger = null,
            ) use (
                &$capturedLogger,
                $loopResult,
            ): DynamicLoopResultVo {
                $capturedLogger = $logger;

                return $loopResult;
            });

        $this->strategy->resume(
            new ExecutionChainInfoVo('brainstorm', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'brainstorm',
                task: 'Test',
                resumeDir: '/tmp/resume-dir',
            ),
        );

        self::assertSame($auditLogger, $capturedLogger);
    }

    #[Test]
    public function resumeUsesSavedComplexityFromSessionState(): void
    {
        // Arrange: CLI complexity не задан (null) — провайдер получает сложность,
        // сохранённую в session.json (C5).
        $this->setUpDynamicConfig('complexity-resume', complexity: 5);

        $state = new DynamicLoopSessionStateVo(
            topic: 'Resumed topic',
            facilitator: 'facilitator',
            participants: ['participant'],
            maxRounds: 5,
            completedRounds: 2,
            discussionHistory: 'History',
            facilitatorJournal: 'Journal',
            complexity: 5,
        );

        $this->sessionLogger->method('resumeSession');
        $this->sessionLogger->method('getResumedState')->willReturn($state);

        $this->dynamicLoopRunner->method('execute')->willReturn(new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 1.0,
            totalInputTokens: 100,
            totalOutputTokens: 50,
            totalCost: 0.01,
            synthesis: 'Resumed with saved complexity',
            maxRoundsReached: false,
        ));

        // Act
        $this->strategy->resume(
            new ExecutionChainInfoVo('complexity-resume', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'complexity-resume',
                task: 'Test',
                resumeDir: '/tmp/resume-dir',
            ),
        );

        // Assert: setUpDynamicConfig зафиксировал loadDynamicChainConfig('complexity-resume', 5).
    }

    #[Test]
    public function resumeExplicitComplexityOverridesSessionState(): void
    {
        // Arrange: явный CLI --complexity=2 приоритетнее сохранённой в session.json C5.
        $this->setUpDynamicConfig('complexity-resume', complexity: 2);

        $state = new DynamicLoopSessionStateVo(
            topic: 'Resumed topic',
            facilitator: 'facilitator',
            participants: ['participant'],
            maxRounds: 5,
            completedRounds: 2,
            discussionHistory: 'History',
            facilitatorJournal: 'Journal',
            complexity: 5,
        );

        $this->sessionLogger->method('resumeSession');
        $this->sessionLogger->method('getResumedState')->willReturn($state);

        $this->dynamicLoopRunner->method('execute')->willReturn(new DynamicLoopResultVo(
            roundResults: [],
            totalTime: 1.0,
            totalInputTokens: 100,
            totalOutputTokens: 50,
            totalCost: 0.01,
            synthesis: 'Resumed with explicit complexity',
            maxRoundsReached: false,
        ));

        // Act
        $this->strategy->resume(
            new ExecutionChainInfoVo('complexity-resume', ChainExecutionTypeEnum::dynamicType),
            new OrchestrateChainCommand(
                chainName: 'complexity-resume',
                task: 'Test',
                complexity: 2,
                resumeDir: '/tmp/resume-dir',
            ),
        );

        // Assert: setUpDynamicConfig зафиксировал loadDynamicChainConfig('complexity-resume', 2).
    }

    // --- Helpers ---

    private function setUpDynamicConfig(
        string $name,
        int $maxRounds = 10,
        ?int $timeout = null,
        ?int $maxTime = null,
        int $complexity = 3,
    ): void {
        $config = new DynamicLoopConfigVo(
            name: $name,
            description: '',
            budget: null,
            timeout: $timeout,
            maxTime: $maxTime,
            roleConfigs: [],
            facilitator: 'system_analyst',
            participants: ['architect'],
            maxRounds: $maxRounds,
            promptConfiguration: new DynamicLoopPromptConfigVo(
                brainstormSystemPrompt: 'Base system prompt',
                facilitatorAppendPrompt: 'Fac append %s',
                facilitatorStartPrompt: 'Start %s',
                facilitatorContinuePrompt: 'Cont %s %s %s',
                facilitatorFinalizePrompt: 'Final %s %s',
                participantAppendPrompt: 'Part append %s',
                participantUserPrompt: 'Ctx %s %s',
            ),
            defaultRetryPolicy: null,
        );

        $this->chainProvider->expects(self::once())
            ->method('loadDynamicChainConfig')
            ->with($name, $complexity)
            ->willReturn($config);
    }
}
