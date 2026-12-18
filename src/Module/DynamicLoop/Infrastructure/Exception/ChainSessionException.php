<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception;

use TaskOrchestrator\Common\Exception\InfrastructureExceptionInterface;

/**
 * Базовое infrastructure-исключение session-инфраструктуры модуля DynamicLoop.
 *
 * Контракт (паттерн дерева GitIdentityException): все публичные ошибки
 * session-инфраструктуры (ChainSessionWriter, ChainSessionFileStorage)
 * являются потомками {@see ChainSessionException}, что позволяет ловить
 * единый базовый класс модуля.
 *
 * Реализует {@see InfrastructureExceptionInterface} — категорийный контракт
 * конвенций: «выбрасываем реализацию, ловим интерфейс» — в `catch` и
 * `@throws` указывается категорийный `*Interface`
 * (docs/conventions/core-patterns/exception.md).
 *
 * Родитель `\RuntimeException` выбран по содержанию дерева: оно несёт
 * I/O-ошибки файлового хранилища сессии (создание каталога, чтение/запись
 * файлов), для которых runtime-семантика корректна (правило «runtime для
 * I/O, logic для инвариантов», ревью PR #590).
 *
 * Сообщения исключений не содержат секретов (пути сессий и тексты артефактов
 * предназначены для логирования).
 *
 * Базовый класс не объявляется final — от него наследуют специфичные
 * исключения:
 *
 * @see SessionNotFoundException
 * @see InvalidSessionDataException
 * @see NoActiveSessionException
 * @see SessionFileStorageException
 */
class ChainSessionException extends \RuntimeException implements InfrastructureExceptionInterface
{
}
