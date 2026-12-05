<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Integration\Service\AgentRunner;

use LogicException;
use Override;
use TaskOrchestrator\Common\Component\QueryBus\QueryBusComponentInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Application\Exception\ResolveSlotsFailedException;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotsQuery;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotsResultDto;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotTypeEnum;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\CommandSlotResolutionFailedException;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Service\Connectivity\CommandSlotResolverInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\CommandSlotResolutionVo;

/**
 * Integration ACL: резолв слотов командного профиля через Application API
 * модуля AgentRunner (ResolveSlotsQuery, ADR-011 — Integration → чужой
 * Application). Реализует порт собственного Domain
 * ({@see CommandSlotResolverInterface}); доменные типы AgentRunner границу
 * не пересекают: запрос — семантические типы и примитивы, доменные исключения
 * AgentRunner ({@see ResolveSlotsFailedException}) транслируются в доменное
 * исключение своего модуля с сохранением деталей (имя слота, число вхождений)
 * и цепочки previous.
 */
final readonly class CommandSlotResolverService implements CommandSlotResolverInterface
{
    public function __construct(
        private QueryBusComponentInterface $queryBus,
    ) {
    }

    #[Override]
    public function resolveSlots(
        array $command,
        string $runnerName,
        ?string $systemPrompt,
        ?string $appendSystemPrompt,
        ?string $userPrompt,
    ): CommandSlotResolutionVo {
        $query = new ResolveSlotsQuery(
            command: $command,
            runner: $runnerName,
            semanticSlots: [
                ResolveSlotTypeEnum::systemPrompt->value => $systemPrompt,
                ResolveSlotTypeEnum::appendSystemPrompt->value => $appendSystemPrompt,
                ResolveSlotTypeEnum::userPrompt->value => $userPrompt,
            ],
        );

        // QueryBusComponentInterface::query() декларирует только QueryBusException
        // (по контракту шины); исключение Handler нарушает контракт запроса —
        // декларируем его в точке вызова замыканием с @throws (без suppress-аннотаций).
        $dispatch = /** @throws ResolveSlotsFailedException нарушение слот-контракта из Handler модуля AgentRunner */ function () use ($query): mixed {
            return $this->queryBus->query($query);
        };

        try {
            $result = $dispatch();
        } catch (ResolveSlotsFailedException $e) {
            throw new CommandSlotResolutionFailedException(
                $e->getMessage(),
                slotName: $e->slotName,
                occurrenceCount: $e->occurrenceCount,
                previous: $e,
            );
        }

        if (!$result instanceof ResolveSlotsResultDto) {
            throw new LogicException(sprintf(
                'Unexpected QueryBus result for %s: %s.',
                ResolveSlotsQuery::class,
                get_debug_type($result),
            ));
        }

        return new CommandSlotResolutionVo(
            command: $result->command,
            hasSystemPromptSlot: $result->hasSystemPromptSlot,
            hasAppendSystemPromptSlot: $result->hasAppendSystemPromptSlot,
            hasUserPromptSlot: $result->hasUserPromptSlot,
        );
    }
}
