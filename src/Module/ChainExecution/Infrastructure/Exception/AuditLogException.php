<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Infrastructure\Exception;

use TaskOrchestrator\Common\Exception\InfrastructureExceptionInterface;

/**
 * Отказ записи audit-лога (JsonlAuditLoggerService).
 *
 * Ошибка окружения: не удалось создать каталог или дописать JSONL-запись
 * audit-лога. Аудит не буферизуется — потеря записи недопустима, поэтому
 * продолжение работы невозможно (fail-fast).
 */
final class AuditLogException extends \RuntimeException implements InfrastructureExceptionInterface
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}
