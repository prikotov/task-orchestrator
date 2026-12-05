<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Domain\Enum;

/**
 * Политика резолва слотов командного профиля (A-CR-3).
 *
 * Выбор политики виден в вызове ({@see \TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\CommandProfileVo::resolveSlots()});
 * soft-режим недостижим случайным пропуском guard. Обе политики ВСЕГДА проверяют
 * guard-инвариант единственного вхождения слота `@user-prompt` (по вхождениям,
 * не элементам — повтор означает дублирование промпта).
 *
 * - `strict` — дополнительно fail-fast на слот без резолвнутого значения:
 *   литерал слота не уходит в CLI (раннер получил бы, например,
 *   `--system-prompt '@system-prompt'`). Семантика pi-раннера.
 * - `softPreservingLiterals` — слот без значения (null) остаётся литералом.
 *   Семантика codex-раннера — осознанное отступление от правила «литерал
 *   не уходит в CLI», зафиксированное с утверждением тимлида (задача
 *   TASK-techdebt-slot-contract-component, §9.2, решение владельца
 *   2026-12-03). Внешним потребителям Application API недоступно.
 */
enum SlotResolvePolicyEnum
{
    /** Слот без резолвнутого значения — fail-fast (литерал не уходит в CLI). */
    case strict;

    /** Слот без значения остаётся литералом (codex-семантика, см. §9.2 задачи). */
    case softPreservingLiterals;
}
