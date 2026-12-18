<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception;

/**
 * Повреждённый session.json при возобновлении (resumeSession()).
 *
 * Данные сессии не соответствуют канонической форме: JSON не декодируется
 * или обязательное поле (complexity) отсутствует/вне диапазона. Продолжение
 * работы невозможно: восстановленное состояние было бы недостоверным.
 */
final class InvalidSessionDataException extends ChainSessionException
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}
