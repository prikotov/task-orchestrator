<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Domain\Exception;

use InvalidArgumentException;
use TaskOrchestrator\Common\Exception\DomainExceptionInterface;

/**
 * Нарушен инвариант слот-контракта командного профиля роли
 * (CommandProfileVo, docs/guide/roles.md): повтор слота `@user-prompt`
 * (по вхождениям — промпт был бы продублирован), слот в профиле без
 * резолвнутого значения при strict-политике (литерал слота не должен
 * уходить в CLI) или неизвестный runner для доставки значения слота.
 *
 * Наследует InvalidArgumentException — совместимость с контрактом потребителей
 * слот-логики (раннеры pi/codex исторически бросают InvalidArgumentException)
 * — и реализует {@see DomainExceptionInterface}: категорийный контракт конвенций,
 * «выбрасываем реализацию, ловим интерфейс»
 * (docs/conventions/core-patterns/exception.md). Носит структурированные детали
 * ({@see $slotName}, {@see $occurrenceCount}): Application-слой транслирует
 * исключение в собственное с сохранением деталей, чтобы чужие модули не видели
 * доменных исключений AgentRunner.
 */
final class InvalidCommandProfileException extends InvalidArgumentException implements DomainExceptionInterface
{
    public function __construct(
        string $message,
        public readonly ?string $slotName = null,
        public readonly ?int $occurrenceCount = null,
    ) {
        parent::__construct($message);
    }

    /**
     * Повтор слота: профиль должен содержать слот не более одного раза
     * (по вхождениям; два слота в одном элементе — тоже дубль).
     */
    public static function duplicateSlot(string $slotName, int $occurrenceCount): self
    {
        return new self(
            sprintf(
                'Command profile must contain the %s slot at most once, got %d occurrences.',
                $slotName,
                $occurrenceCount,
            ),
            slotName: $slotName,
            occurrenceCount: $occurrenceCount,
        );
    }

    /**
     * Слот присутствует в профиле, но значение не резолвнуто (strict-политика).
     */
    public static function unresolvableSlot(string $slotName): self
    {
        return new self(
            sprintf(
                'Command profile contains the %s slot, but no resolvable value was provided for it. '
                . 'Provide the value or remove the slot from the command profile.',
                $slotName,
            ),
            slotName: $slotName,
        );
    }

    /**
     * Неизвестный runner для доставки значения слота (флаг доставки определён
     * только для известных runner-контрактов модуля).
     */
    public static function unknownRunner(string $runnerName): self
    {
        return new self(
            sprintf('Unknown runner "%s" for command profile slot delivery.', $runnerName),
        );
    }

    /**
     * Слот не доставляется парой «флаг + значение» — только подстановкой в слот.
     */
    public static function slotNotDeliverable(string $slotName): self
    {
        return new self(
            sprintf(
                'The %s slot is delivered by substitution only; it cannot be appended as a flag-value pair.',
                $slotName,
            ),
            slotName: $slotName,
        );
    }
}
