<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Exception;

use TaskOrchestrator\Common\Exception\InfrastructureExceptionInterface;

/**
 * Не удалось запустить HTTPS proxy bridge (HttpsProxyBridge::start()).
 *
 * Ошибка внешнего сервиса: proc_open() не создал процесс моста либо мост не
 * сообщил порт в stdout (формат «PORT:<number>»). Продолжение без моста
 * невозможно: CONNECT-запросы codex не пройдут через TLS-upstream.
 */
final class ProxyBridgeStartFailedException extends \RuntimeException implements InfrastructureExceptionInterface
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}
