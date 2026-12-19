<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Exception;

use TaskOrchestrator\Common\Exception\InfrastructureExceptionInterface;

/**
 * Отказ работы с temp-файлом prompt'а connectivity-пробы
 * (ProductionLikeConnectivityCommandResolverService).
 *
 * Ошибка окружения: tempnam()/file_put_contents() не смогли создать или
 * записать временный файл промпта (конкретная причина — в сообщении).
 */
final class TempPromptFileException extends \RuntimeException implements InfrastructureExceptionInterface
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}
