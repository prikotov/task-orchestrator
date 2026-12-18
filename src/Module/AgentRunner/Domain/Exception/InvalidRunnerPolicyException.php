<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Domain\Exception;

use TaskOrchestrator\Common\Exception\DomainExceptionInterface;

/**
 * Нарушение инварианта Value Object политики runner.
 *
 * Выбрасывается VO модуля AgentRunner (RetryPolicyVo, CircuitBreakerStateVo)
 * при недопустимых параметрах политик отказоустойчивости: отрицательные
 * пороги, нулевой multiplier и т.п.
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
final class InvalidRunnerPolicyException extends \InvalidArgumentException implements DomainExceptionInterface
{
}
