<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception;

use TaskOrchestrator\Common\Exception\DomainExceptionInterface;

/**
 * Нарушение инварианта Value Object определения цепочки.
 *
 * Выбрасывается VO модуля ChainDefinition при недопустимых данных
 * конфигурации цепочки: пустые имена шагов/групп, пустые команды и метки
 * quality gate/tool-шагов, отрицательные лимиты бюджета и retry-политики,
 * невалидные condition-выражения, пустые prompt-поля, уровни сложности
 * вне 0–5, пустые connectivity-команды.
 *
 * Реализует {@see DomainExceptionInterface} — категорийный контракт конвенций:
 * «VO выбрасывает проектное исключение, которое реализует
 * DomainExceptionInterface; прямое `\InvalidArgumentException` использовать
 * запрещено» (docs/conventions/core-patterns/value-object.md).
 *
 * Родитель `\InvalidArgumentException` выбран по содержанию дерева: оно несёт
 * только нарушения инвариантов (logic-ошибки), I/O-ошибок нет (правило
 * «runtime для I/O, logic для инвариантов», ревью PR #590; шаблон конвенции —
 * WrongPhoneFormatException extends \InvalidArgumentException implements ...Interface).
 * Наследование от IAE сохраняет существующие перехваты и тестовые ожидания
 * (instanceof-совместимость), заменяя голый IAE модульным типом.
 *
 * Отличать от типизированных config-исключений фабрик загрузки
 * ({@see InvalidFallbackConfigException}, {@see InvalidFixIterationsException},
 * {@see CommandSlotResolutionFailedException}): те несут raw-контекст
 * load/validate-пути и реализуют ChainConfigExceptionInterface.
 */
final class InvalidChainDefinitionException extends \InvalidArgumentException implements DomainExceptionInterface
{
}
