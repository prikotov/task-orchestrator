<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Exception;

use TaskOrchestrator\Common\Exception\InfrastructureExceptionInterface;

/**
 * Отказ чтения prompt-файла конфигурации цепочки (ResolveYamlDynamicPromptsService).
 *
 * Ошибка окружения: файл существует (file_exists() дал true), но чтение
 * не удалось — продолжение с неполными динамическими промптами недопустимо.
 */
final class PromptFileReadException extends \RuntimeException implements InfrastructureExceptionInterface
{
    public function __construct(string $path)
    {
        parent::__construct(sprintf('Failed to read prompt file: %s', $path));
    }
}
