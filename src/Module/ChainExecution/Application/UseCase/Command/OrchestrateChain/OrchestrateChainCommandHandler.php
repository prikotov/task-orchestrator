<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\OrchestrateChain;

use LogicException;
use TaskOrchestrator\Common\Module\ChainExecution\Application\Contract\Chain\ExecutionStrategyInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Application\Exception\MissingComplexityException;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\ChainDefinition\ChainDefinitionProviderInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionChainInfoVo;

/**
 * UseCase оркестрации цепочки AI-агентов.
 *
 * Чистый диспетчер: загружает идентификацию цепочки, определяет стратегию выполнения,
 * делегирует execute/resume. Поведенческая логика инкапсулирована в стратегиях.
 */
class OrchestrateChainCommandHandler
{
    /**
     * @param ChainDefinitionProviderInterface $chainProvider провайдер определения цепочки
     * @param iterable<ExecutionStrategyInterface> $strategies зарегистрированные стратегии выполнения
     */
    public function __construct(
        private ChainDefinitionProviderInterface $chainProvider,
        private iterable $strategies,
    ) {
    }

    /**
     * Выполняет оркестрацию цепочки.
     *
     * null-сложность законна только при resume: уровень берётся из session.json;
     * в execute()-ветке резолвнутый уровень передаётся стратегии типизированным
     * параметром execute().
     *
     * @throws MissingComplexityException новый запуск (resumeDir === null) без уровня сложности
     *
     * @see docs/adr/006-execution-strategy-composition.md
     */
    // phpcs:ignore PrikotovCodingStandard.Application.CommandHandlerReturnType.ForbiddenReturnType -- no-DB context, see coding-standard todo TASK-command-handler-return-type.md
    public function __invoke(OrchestrateChainCommand $command): OrchestrateChainResultDto
    {
        if ($command->resumeDir === null && $command->complexity === null) {
            throw new MissingComplexityException(
                'Complexity is required for a new chain start: expected integer 0-5 (C0-C5); null is allowed only for resume.',
            );
        }

        $chainInfo = $this->chainProvider->loadChainInfo($command->chainName);
        $strategy = $this->resolveStrategy($chainInfo);

        return $command->resumeDir !== null
            ? $strategy->resume($chainInfo, $command)
            : $strategy->execute($chainInfo, $command, $command->complexity);
    }

    /**
     * Определяет стратегию выполнения по идентификации цепочки.
     */
    private function resolveStrategy(ExecutionChainInfoVo $chainInfo): ExecutionStrategyInterface
    {
        foreach ($this->strategies as $strategy) {
            if ($strategy->supports($chainInfo)) {
                return $strategy;
            }
        }

        throw new LogicException(
            sprintf('No execution strategy found for chain "%s".', $chainInfo->getName()),
        );
    }
}
