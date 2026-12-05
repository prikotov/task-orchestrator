<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Integration\Service\Prompt;

use LogicException;
use Override;
use TaskOrchestrator\Common\Component\QueryBus\QueryBusComponentInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotsQuery;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotsResultDto;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotTypeEnum;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Chain\Shared\PromptFormatterInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Static\FormatPromptServiceInterface;

/**
 * Интеграционный сервис: делегирует форматирование промптов в Orchestrator Shared-сервис.
 *
 * Изолирует StaticExecution от Orchestrator PromptFormatterInterface.
 *
 * Доставка значения системного промпта в fallback-команду — через Application API
 * модуля AgentRunner (ResolveSlotsQuery, ADR-011 — Integration → чужой
 * Application): контракт — семантические типы и примитивы, маркеры слотов и
 * флаги доставки живут внутри модуля AgentRunner. Нарушение слот-контракта —
 * ResolveSlotsFailedException (Application-исключение AgentRunner,
 * RuntimeException-совместимое) — проходит сквозь с сохранением деталей
 * (имя слота, число вхождений) и previous.
 */
final readonly class FormatPromptService implements FormatPromptServiceInterface
{
    public function __construct(
        private PromptFormatterInterface $inner,
        private QueryBusComponentInterface $queryBus,
    ) {
    }

    #[Override]
    public function buildStaticContext(
        string $role,
        string $previousOutput,
        string $task,
    ): string {
        return $this->inner->buildStaticContext($role, $previousOutput, $task);
    }

    #[Override]
    public function deliverSystemPrompt(
        array $command,
        string $runnerName,
        string $systemPromptPath,
    ): array {
        $result = $this->queryBus->query(new ResolveSlotsQuery(
            command: $command,
            runner: $runnerName,
            semanticSlots: [
                ResolveSlotTypeEnum::systemPrompt->value => $systemPromptPath,
            ],
        ));

        if (!$result instanceof ResolveSlotsResultDto) {
            throw new LogicException(sprintf(
                'Unexpected QueryBus result for %s: %s.',
                ResolveSlotsQuery::class,
                get_debug_type($result),
            ));
        }

        return $result->command;
    }
}
