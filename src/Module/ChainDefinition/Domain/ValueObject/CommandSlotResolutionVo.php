<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject;

/**
 * Результат резолва слотов командного профиля (свой VO модуля ChainDefinition —
 * контракт порта {@see \TaskOrchestrator\Common\Module\ChainDefinition\Domain\Service\Connectivity\CommandSlotResolverInterface};
 * чужие VO модуля AgentRunner границу не пересекают, ADR-011).
 *
 * Карта присутствия слотов — по АВТОРСКОМУ профилю (substring-семантика, до
 * подстановок): потребитель создаёт runner-специфичные значения (например,
 * временные prompt-файлы) только для реально присутствующих слотов.
 */
final readonly class CommandSlotResolutionVo
{
    /**
     * @param list<string> $command команда после резолва/доставки слотов
     * @param bool $hasSystemPromptSlot слот системного промпта присутствует в авторском профиле
     * @param bool $hasAppendSystemPromptSlot слот ролевого промпта присутствует в авторском профиле
     * @param bool $hasUserPromptSlot слот финального промпта присутствует в авторском профиле
     */
    public function __construct(
        private array $command,
        private bool $hasSystemPromptSlot,
        private bool $hasAppendSystemPromptSlot,
        private bool $hasUserPromptSlot,
    ) {
    }

    /**
     * @return list<string>
     */
    public function getCommand(): array
    {
        return $this->command;
    }

    public function hasSystemPromptSlot(): bool
    {
        return $this->hasSystemPromptSlot;
    }

    public function hasAppendSystemPromptSlot(): bool
    {
        return $this->hasAppendSystemPromptSlot;
    }

    public function hasUserPromptSlot(): bool
    {
        return $this->hasUserPromptSlot;
    }
}
