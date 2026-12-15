<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Common\Module\ChainExecution\Application\UseCase\Command\OrchestrateChain;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\ChainExecution\Application\Contract\Chain\ExecutionStrategyInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Application\Exception\MissingComplexityException;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\OrchestrateChain\OrchestrateChainCommand;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\OrchestrateChain\OrchestrateChainCommandHandler;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\OrchestrateChain\OrchestrateChainResultDto;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Enum\ChainExecutionTypeEnum;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\ChainDefinition\ChainDefinitionProviderInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionChainInfoVo;

/**
 * Инвариант «новый запуск ⇒ уровень сложности задан»: OrchestrateChainCommand
 * без уровня и без resumeDir отклоняется первым действием handler'а
 * (MissingComplexityException) — до загрузки цепочки и запуска любого агента.
 * null законен только при resume: уровень берётся из session.json.
 *
 * Ниже границы Application not-null гарантирует тип: обязательный параметр
 * int $complexity в ExecutionStrategyInterface::execute(); рантайм-защиты
 * в стратегиях отсутствуют. Здесь проверяется, что стратегия получает
 * именно резолвнутый уровень от handler'а (третий аргумент execute()).
 */
#[CoversClass(OrchestrateChainCommandHandler::class)]
#[CoversClass(OrchestrateChainCommand::class)]
final class OrchestrateChainCommandHandlerComplexityRequiredTest extends TestCase
{
    private ChainDefinitionProviderInterface $chainProvider;
    private ExecutionStrategyInterface $strategy;
    private OrchestrateChainCommandHandler $handler;

    protected function setUp(): void
    {
        $this->chainProvider = $this->createMock(ChainDefinitionProviderInterface::class);
        $this->strategy = $this->createMock(ExecutionStrategyInterface::class);
        $this->strategy->method('supports')->willReturn(true);
        $this->handler = new OrchestrateChainCommandHandler($this->chainProvider, [$this->strategy]);
    }

    #[Test]
    public function newStartWithoutComplexityThrowsBeforeAnyWork(): void
    {
        // Отказ раньше любого I/O: ни провайдер, ни стратегия не вызываются.
        $this->chainProvider->expects(self::never())->method('loadChainInfo');
        $this->strategy->expects(self::never())->method('execute');
        $this->strategy->expects(self::never())->method('resume');

        $this->expectException(MissingComplexityException::class);
        $this->expectExceptionMessage('Complexity is required for a new chain start: expected integer 0-5 (C0-C5); null is allowed only for resume.');

        // Act
        ($this->handler)(new OrchestrateChainCommand(
            chainName: 'test',
            task: 'Test',
        ));
    }

    #[Test]
    public function resumeWithoutComplexityDelegatesToResume(): void
    {
        // resume без уровня законен: уровень берётся из session.json.
        $chainInfo = new ExecutionChainInfoVo('brainstorm', ChainExecutionTypeEnum::dynamicType);
        $this->chainProvider->expects(self::once())->method('loadChainInfo')->with('brainstorm')->willReturn($chainInfo);

        $resumeResult = new OrchestrateChainResultDto(sessionDir: '/tmp/resume-dir');
        $this->strategy->expects(self::once())->method('resume')->willReturn($resumeResult);

        $result = ($this->handler)(new OrchestrateChainCommand(
            chainName: 'brainstorm',
            task: 'Test',
            resumeDir: '/tmp/resume-dir',
        ));

        self::assertSame($resumeResult, $result);
    }

    #[Test]
    public function newStartWithExplicitComplexityDelegatesToExecute(): void
    {
        $chainInfo = new ExecutionChainInfoVo('test', ChainExecutionTypeEnum::staticType);
        $this->chainProvider->expects(self::once())->method('loadChainInfo')->with('test')->willReturn($chainInfo);

        $executeResult = new OrchestrateChainResultDto(synthesis: 'done');
        // Стратегия получает именно резолвнутый guard'ом уровень — третьим
        // аргументом execute(); передача null невозможна по типу контракта.
        $this->strategy->expects(self::once())->method('execute')->with(
            self::isInstanceOf(ExecutionChainInfoVo::class),
            self::isInstanceOf(OrchestrateChainCommand::class),
            3,
        )->willReturn($executeResult);

        $result = ($this->handler)(new OrchestrateChainCommand(
            chainName: 'test',
            task: 'Test',
            complexity: 3,
        ));

        self::assertSame($executeResult, $result);
    }
}
