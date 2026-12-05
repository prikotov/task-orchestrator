<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots;

/**
 * Запрос на резолв слотов командного профиля (Application API модуля
 * AgentRunner, ADR-011): единственная точка входа внешних потребителей
 * в слот-контракт. Контракт — только DTO: чужие VO/Enum домена AgentRunner
 * наружу не выдаются; маппинг «тип → маркер → флаг → семантика» — внутри
 * модуля (таблица в PHPDoc CommandProfileSlotEnum).
 *
 * Политика доставки — {@see SlotDeliveryPolicyEnum::ensureDelivery}
 * (exact-or-append). Guard-инвариант единственного слота финального промпта
 * (по вхождениям) проверяется всегда; нарушение транслируется в
 * ResolveSlotsFailedException с деталями (имя слота, число вхождений).
 *
 * Слоты, не переданные в $semanticSlots (или переданные со значением null),
 * проходят сквозь без изменений — их резолв остаётся за downstream-раннером
 * (профиль/команда продолжит свой путь через раннер pi/codex).
 */
final readonly class ResolveSlotsQuery
{
    /**
     * @param list<string> $command авторская команда (профиль роли или fallback-команда)
     * @param string $runner имя runner-контракта (`pi`, `codex`) — выбирает флаг
     *        доставки и runner-семантику значений
     * @param array<string, string|null> $semanticSlots семантические слоты:
     *        ключ — {@see ResolveSlotTypeEnum::value} (строковые ключи массива:
     *        тип значения — {@see ResolveSlotTypeEnum}), значение — значение слота.
     *        Значение append-слота — «путь либо сырое содержимое»: TOML-
     *        экранирование выполняется внутри модуля (runner=codex).
     *        null — слот не резолвится здесь (проходит сквозь).
     * @param SlotDeliveryPolicyEnum $policy политика доставки значения в команду
     */
    public function __construct(
        public array $command,
        public string $runner,
        public array $semanticSlots,
        public SlotDeliveryPolicyEnum $policy = SlotDeliveryPolicyEnum::ensureDelivery,
    ) {
    }
}
