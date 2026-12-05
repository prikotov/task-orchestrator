<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots;

/**
 * Политика доставки значения слота в команде в контракте Application API.
 *
 * ENSURE_DELIVERY (exact-or-append): маркер слота найден в команде → подстановка
 * значения (substring-семантика, без пересканирования подстановок); маркера нет →
 * дописывание пары «флаг + значение» в конец (флаг — по runner-контракту модуля).
 *
 * Второе значение добавляется при появлении call-site (обратно совместимо);
 * сегодня живой потребитель один сценарий — доставка значения системного промпта
 * fallback-команды и резолв валидационного профиля connectivity.
 */
enum SlotDeliveryPolicyEnum: string
{
    /** Точное наличие маркера → подстановка; маркера нет → дописывание пары флаг+значение. */
    case ensureDelivery = 'ensure_delivery';
}
