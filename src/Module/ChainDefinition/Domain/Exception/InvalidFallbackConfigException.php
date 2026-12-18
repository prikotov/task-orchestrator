<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception;

use InvalidArgumentException;
use TaskOrchestrator\Common\Exception\DomainExceptionInterface;

/**
 * Нарушен инвариант конфигурации fallback-цепочки роли
 * ({@see \TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\FallbackConfigVo}):
 * пустая команда в элементе цепочки, не-строковый элемент команды или
 * одновременная передача нового списка `commands` и legacy-аргумента `command`.
 *
 * Наследует InvalidArgumentException для обратной совместимости с обработчиками,
 * ожидающими базовое исключение конфигурации (прецедент —
 * {@see InvalidFixIterationsException}), и реализует
 * {@see ChainConfigExceptionInterface}: fallback-конфигурация — часть
 * конфигурации цепочек, «выбрасываем реализацию, ловим интерфейс»
 * (docs/conventions/core-patterns/exception.md), а также
 * {@see DomainExceptionInterface} — категорийный контракт конвенций о том,
 * что каждое проектное исключение реализует категорийный `*Interface`.
 */
final class InvalidFallbackConfigException extends InvalidArgumentException implements ChainConfigExceptionInterface, DomainExceptionInterface
{
    /**
     * Элемент цепочки — пустая команда: команда резерва обязана содержать
     * хотя бы имя runner'а.
     */
    public static function emptyCommand(int $index): self
    {
        return new self(sprintf(
            'Fallback command #%d must not be empty: each chain element requires a full CLI command.',
            $index,
        ));
    }

    /**
     * Элемент команды содержит не-строковое значение: argv команды —
     * строго list<string>.
     */
    public static function nonStringCommandArgument(int $commandIndex, int $argumentIndex, string $type): self
    {
        return new self(sprintf(
            'Fallback command #%d contains a non-string argument at position %d (%s given); command arguments must be strings.',
            $commandIndex,
            $argumentIndex,
            $type,
        ));
    }

    /**
     * Элемент цепочки — не массив (ожидается список аргументов команды).
     */
    public static function nonListCommand(int $index, string $type): self
    {
        return new self(sprintf(
            'Fallback command #%d must be a list of command arguments, %s given.',
            $index,
            $type,
        ));
    }

    /**
     * Одновременная передача списка `commands` и legacy-аргумента `command`:
     * источник резерва должен быть ровно один (аналог конфликта полей
     * fallback.profiles / fallback.command в YAML).
     */
    public static function conflictingInput(): self
    {
        return new self(
            'Fallback config conflict: pass either "commands" (ordered chain) or legacy "command" (single reserve), not both.',
        );
    }
}
