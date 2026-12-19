<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Exception;

/**
 * Категорийный интерфейс infrastructure-исключения (ошибка окружения или
 * внешнего сервиса).
 *
 * Примеры категории: недоступен внешний процесс/сервис, отказ файловой
 * операции (создание каталога, чтение/запись файла), неожиданный ответ
 * интеграции.
 *
 * Контракт конвенций:
 *   - каждое проектное исключение реализует категорийный `*Interface`, а в
 *     `catch` и `@throws` указывается интерфейс, а не класс реализации
 *     (docs/conventions/core-patterns/exception.md);
 *   - частные исключения располагаются в своём модуле, в соответствующем
 *     слое ({@see \TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception\ChainSessionException}
 *     — пример модульного дерева, реализующего этот интерфейс).
 *
 * Категория соответствует общему классу `InfrastructureException` конвенций.
 * Общий класс категории в проекте не введён: создаётся только контрактный
 * интерфейс (паттерн {@see DomainExceptionInterface}).
 *
 * Интерфейс без членов (marker): назначение — тип категории ошибки для
 * перехвата и PHPDoc-контрактов, а не поведение.
 */
interface InfrastructureExceptionInterface extends \Throwable
{
}
