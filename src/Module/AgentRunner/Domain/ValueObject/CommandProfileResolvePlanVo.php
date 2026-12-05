<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject;

/**
 * Типизированный план резолва командного профиля (A-CR-2): чистый результат
 * прохода по АВТОРСКОМУ профилю без `callable` и I/O.
 *
 * Слот-элементы уже содержат подставленные значения; внешние элементы несут
 * авторскую строку для внешнего резолва потребителя (например, «@файл →
 * содержимое» pi-раннера — файловое чтение и итоговая сборка argv в
 * Infrastructure). Порядок элементов плана соответствует порядку авторского
 * профиля.
 */
final readonly class CommandProfileResolvePlanVo
{
    /**
     * @param list<CommandProfileResolvePlanItemVo> $items
     */
    public function __construct(
        private array $items,
    ) {
    }

    /**
     * @return list<CommandProfileResolvePlanItemVo>
     */
    public function getItems(): array
    {
        return $this->items;
    }
}
