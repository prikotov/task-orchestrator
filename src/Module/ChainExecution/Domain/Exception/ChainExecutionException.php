<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Domain\Exception;

use TaskOrchestrator\Common\Exception\DomainExceptionInterface;

/**
 * Нарушение инварианта Value Object исполнения цепочки.
 *
 * Выбрасывается VO модуля ChainExecution (Execution-VO: condition,
 * budget, fix-iteration group, retry policy, quality gate, tool step)
 * при недопустимых данных: пустые команды/метки, невалидные
 * condition-выражения, отрицательные лимиты бюджета и retry-политики.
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
 */
final class ChainExecutionException extends \InvalidArgumentException implements DomainExceptionInterface
{
}
