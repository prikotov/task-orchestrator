<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception;

/**
 * Нарушен протокол использования session-writer: запись без активной сессии.
 *
 * Методы записи (writeContextFile(), writePromptFile(), writeSessionJson())
 * требуют предварительного startSession()/resumeSession(). Продолжение
 * невозможно: артефакт не имел бы каталога записи.
 */
final class NoActiveSessionException extends ChainSessionException
{
    public function __construct()
    {
        parent::__construct('No active session. Call startSession() first.');
    }
}
