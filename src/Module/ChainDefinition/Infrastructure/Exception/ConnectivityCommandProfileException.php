<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Exception;

use TaskOrchestrator\Common\Exception\ConfigurationExceptionInterface;
use Throwable;

/**
 * Нарушен слот-контракт командного профиля connectivity-роли
 * (ProductionLikeConnectivityCommandResolverService).
 *
 * Командный профиль роли (из конфигурации цепочек) невалиден: слот финального
 * промпта встречается более одного раза либо профиль не проходит резолв
 * слотов для runner'а. Исключение переносит нарушение в слой Infrastructure
 * с контекстом роли; детали исходного нарушения (имя слота, число вхождений,
 * сообщение) сохраняются в сообщении и цепочке previous.
 *
 * Категория — конфигурация: профиль определён в конфигурации цепочек и
 * детерминированно отвергается до запуска (fail-fast), перезапуск не поможет.
 *
 * Родитель `\LogicException` — детерминированное нарушение инварианта
 * конфигурации (правило «runtime для I/O, logic для инвариантов», ревью
 * PR #590).
 */
final class ConnectivityCommandProfileException extends \LogicException implements ConfigurationExceptionInterface
{
    /**
     * @param string $message Контекстное сообщение с именем роли.
     * @param Throwable $previous Исходное нарушение слот-контракта
     *                            ({@see \TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\CommandSlotResolutionFailedException}).
     */
    public function __construct(string $message, Throwable $previous)
    {
        parent::__construct($message, previous: $previous);
    }
}
