<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception;

/**
 * Каталог сессии не найден при возобновлении (resumeSession()).
 *
 * Ошибка окружения: каталог сессии (аргумент потребителя) отсутствует на
 * файловой системе.
 */
final class SessionNotFoundException extends ChainSessionException
{
    public function __construct(string $sessionDir)
    {
        parent::__construct(sprintf('Session directory not found: %s', $sessionDir));
    }
}
