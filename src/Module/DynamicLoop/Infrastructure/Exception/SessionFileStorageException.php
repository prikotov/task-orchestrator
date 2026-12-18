<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception;

/**
 * Отказ файловой операции с сессией (ChainSessionFileStorage).
 *
 * Ошибка окружения: не удалось создать каталог, записать или прочитать файл
 * сессии. Конкретная причина — в сообщении исключения (действие + путь).
 */
final class SessionFileStorageException extends ChainSessionException
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}
