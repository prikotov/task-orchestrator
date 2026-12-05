<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Domain\Enum;

/**
 * Именованные слоты контракта командных профилей (docs/guide/roles.md).
 *
 * Профиль роли — полная CLI-команда (argv-массив) с необязательными именованными
 * слотами; все потребители контракта (PHP-раннеры pi/codex, connectivity-резолвер,
 * fallback-команда, watch-subagent.sh) исполняют её дословно, подставляя значения
 * слотов. Дом слот-контракта — модуль AgentRunner (подстановка промптов в команду
 * запуска агента — знание домена агента); внешние потребители не импортируют
 * этот enum — им доступен Application API модуля (ResolveSlotsQuery) с
 * семантическими типами слотов.
 *
 * Enum — единственный источник имён слотов в исполняемом PHP-коде: потребители
 * берут литерал через `->value`, строковые дубли имён запрещены. Правила
 * распознавания и подстановки слотов — {@see \TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\CommandProfileVo};
 * runner-специфичная value-семантика append-слота —
 * {@see \TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AppendPromptSlotValueVo}.
 *
 * Таблица контракта «тип → маркер → флаг доставки → семантика» — единственное
 * место знания маппинга в PHP (типы Application API: ResolveSlotTypeEnum):
 *
 * | Семантический тип     | Маркер                  | Флаг доставки (pi)            | Флаг доставки (codex)                          | Семантика доставки |
 * |-----------------------|-------------------------|-------------------------------|------------------------------------------------|---------------------|
 * | system_prompt         | `@system-prompt`        | `--system-prompt <путь>`      | `-c model_instructions_file="<путь>"`          | Подстановка (substring); маркера нет — дописывание пары флаг+значение (ENSURE_DELIVERY) |
 * | append_system_prompt  | `@append-system-prompt` | `--append-system-prompt <путь>` (флаг runnerArgs pi — парой НЕ доставляется) | — (парой не доставляется) | Подстановка (substring); значение — путь (pi) или сырое содержимое, TOML-экранируемое внутри модуля (codex); переданное значение без маркера — fail-fast slotNotDeliverable |
 * | user_prompt           | `@user-prompt`          | — (позиционный аргумент)      | — (позиционный аргумент)                       | Подстановка (substring); без переданного значения потребитель доставляет промпт сам (позиционно/stdin); переданное значение без маркера — fail-fast slotNotDeliverable |
 */
enum CommandProfileSlotEnum: string
{
    /** Слот пути к файлу базового системного промпта в командном профиле. */
    case systemPrompt = '@system-prompt';

    /** Слот ролевого промпта в командном профиле (путь или TOML-экранированное содержимое). */
    case appendSystemPrompt = '@append-system-prompt';

    /** Слот финального пользовательского промпта в командном профиле. */
    case userPrompt = '@user-prompt';
}
