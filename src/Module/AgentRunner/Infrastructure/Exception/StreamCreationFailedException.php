<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Exception;

use TaskOrchestrator\Common\Exception\InfrastructureExceptionInterface;

/**
 * Не удалось создать поток (PiJsonlParser).
 *
 * Ошибка окружения: fopen() для fallback-потока `php://temp` вернул false —
 * дальнейший разбор text_delta невозможен.
 */
final class StreamCreationFailedException extends \RuntimeException implements InfrastructureExceptionInterface
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}
