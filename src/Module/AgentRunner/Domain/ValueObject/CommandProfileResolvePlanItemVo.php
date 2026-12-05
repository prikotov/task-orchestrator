<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject;

use LogicException;

/**
 * Элемент типизированного плана резолва командного профиля (A-CR-2).
 *
 * Две непересекающиеся категории по АВТОРСКОМУ профилю:
 * - слот-элемент ({@see self::createSlotElement()}): элемент уже содержит подставленные
 *   значения слотов — потребителю остаётся добавить его в argv как есть;
 * - внешний элемент ({@see self::createExternalElement()}): авторская строка БЕЗ слотов —
 *   потребителю передаётся для внешнего резолва (например, «@файл → содержимое»
 *   pi-раннера); файловый I/O — в Infrastructure потребителя.
 */
final readonly class CommandProfileResolvePlanItemVo
{
    private function __construct(
        private bool $isSlotElement,
        private string $value,
    ) {
    }

    /**
     * Слот-элемент: авторская строка уже со всеми подстановками слотов.
     */
    public static function createSlotElement(string $resolvedElement): self
    {
        return new self(true, $resolvedElement);
    }

    /**
     * Внешний элемент: АВТОРСКАЯ строка до любых подстановок (для внешнего резолва).
     */
    public static function createExternalElement(string $authoredElement): self
    {
        return new self(false, $authoredElement);
    }

    /**
     * Слот-элемент уже подставлен (внешний резолв к нему не применяется).
     */
    public function isSlotElement(): bool
    {
        return $this->isSlotElement;
    }

    /**
     * Подставленный слот-элемент (argv как есть).
     */
    public function getResolvedElement(): string
    {
        if (!$this->isSlotElement) {
            throw new LogicException('This plan item is an external element, not a resolved slot element.');
        }

        return $this->value;
    }

    /**
     * Авторская строка внешнего элемента (до любых подстановок).
     */
    public function getExternalElement(): string
    {
        if ($this->isSlotElement) {
            throw new LogicException('This plan item is a resolved slot element, not an external element.');
        }

        return $this->value;
    }
}
