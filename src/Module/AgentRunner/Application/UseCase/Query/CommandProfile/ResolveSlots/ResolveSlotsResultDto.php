<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots;

/**
 * Результат резолва слотов командного профиля (Application API, ADR-011):
 * резолвнутая команда + карта присутствия слотов в АВТОРСКОМ профиле
 * (substring-семантика, по авторским элементам до подстановок).
 *
 * Карта присутствия нужна потребителям для runner-специфичных решений на
 * стороне их модуля (например, connectivity-резолвер создаёт временные
 * prompt-файлы только для слотов, реально присутствующих в профиле).
 */
final readonly class ResolveSlotsResultDto
{
    /**
     * @param list<string> $command команда после резолва/доставки слотов
     * @param bool $hasSystemPromptSlot слот `@system-prompt` присутствует в авторском профиле
     * @param bool $hasAppendSystemPromptSlot слот `@append-system-prompt` присутствует в авторском профиле
     * @param bool $hasUserPromptSlot слот `@user-prompt` присутствует в авторском профиле
     */
    public function __construct(
        public array $command,
        public bool $hasSystemPromptSlot,
        public bool $hasAppendSystemPromptSlot,
        public bool $hasUserPromptSlot,
    ) {
    }
}
