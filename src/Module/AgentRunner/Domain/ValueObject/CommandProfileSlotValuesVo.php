<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject;

use TaskOrchestrator\Common\Module\AgentRunner\Domain\Enum\CommandProfileSlotEnum;

/**
 * Типизированные значения слотов командного профиля (A-CR-3): доступ по enum,
 * не по строковым ключам. null — значения нет (слот не резолвится).
 *
 * Неизменяемый VO: `with()` возвращает копию с изменённым значением слота.
 */
final readonly class CommandProfileSlotValuesVo
{
    public function __construct(
        private ?string $systemPrompt = null,
        private ?string $appendSystemPrompt = null,
        private ?string $userPrompt = null,
    ) {
    }

    /**
     * Копия VO с новым значением слота (null — значение снимается).
     */
    public function with(CommandProfileSlotEnum $slot, ?string $value): self
    {
        return new self(
            $slot === CommandProfileSlotEnum::systemPrompt ? $value : $this->systemPrompt,
            $slot === CommandProfileSlotEnum::appendSystemPrompt ? $value : $this->appendSystemPrompt,
            $slot === CommandProfileSlotEnum::userPrompt ? $value : $this->userPrompt,
        );
    }

    /**
     * Значение слота; null — значения нет (слот не резолвится).
     */
    public function get(CommandProfileSlotEnum $slot): ?string
    {
        return match ($slot) {
            CommandProfileSlotEnum::systemPrompt => $this->systemPrompt,
            CommandProfileSlotEnum::appendSystemPrompt => $this->appendSystemPrompt,
            CommandProfileSlotEnum::userPrompt => $this->userPrompt,
        };
    }

    /**
     * Слоты с резолвнутым значением, в порядке объявления enum.
     *
     * @return list<CommandProfileSlotEnum>
     */
    public function providedSlots(): array
    {
        $provided = [];
        foreach (CommandProfileSlotEnum::cases() as $slot) {
            if ($this->get($slot) !== null) {
                $provided[] = $slot;
            }
        }

        return $provided;
    }
}
