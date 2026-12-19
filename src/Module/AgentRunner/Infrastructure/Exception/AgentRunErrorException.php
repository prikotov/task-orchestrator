<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Exception;

use TaskOrchestrator\Common\Exception\InfrastructureExceptionInterface;

/**
 * Runner вернул error-result с transient-классификацией
 * (RetryingAgentRunnerService).
 *
 * Синтетическое исключение для ветки «внешний сервис (агент) вернул ошибку
 * в результате», где бросать нечего: переносит сообщение об ошибке в
 * retry-механику (метрики, лог попытки, финальное сообщение) в той же форме,
 * что реальные throwables от runner'а. За пределы сервиса не выходит —
 * при исчерпании попыток в AgentResultVo попадает только сообщение.
 *
 * Ошибка внешнего сервиса → категория Infrastructure (не дефект кода и не
 * ошибка клиента).
 */
final class AgentRunErrorException extends \RuntimeException implements InfrastructureExceptionInterface
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}
