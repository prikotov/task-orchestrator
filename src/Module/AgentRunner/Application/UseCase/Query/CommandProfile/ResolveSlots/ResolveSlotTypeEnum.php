<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots;

/**
 * Семантический тип слота командного профиля в контракте Application API
 * (ADR-011): внешний потребитель оперирует типами, а не маркерами слотов —
 * маппинг «тип → маркер → флаг → семантика» живёт внутри модуля AgentRunner
 * (таблица в PHPDoc CommandProfileSlotEnum).
 *
 * Перечисление относится строго к UseCase ResolveSlotsQuery.
 */
enum ResolveSlotTypeEnum: string
{
    /** Значение слота системного промпта (путь к файлу). */
    case systemPrompt = 'system_prompt';

    /**
     * Значение слота ролевого промпта: «путь либо сырое содержимое» — TOML-
     * экранирование выполняется внутри модуля (runner=codex), единственная копия.
     */
    case appendSystemPrompt = 'append_system_prompt';

    /** Значение финального пользовательского промпта. */
    case userPrompt = 'user_prompt';
}
