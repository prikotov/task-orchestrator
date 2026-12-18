<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Exception;

/**
 * Категорийный интерфейс configuration-исключения (неверные или отсутствующие
 * параметры в конфигурации).
 *
 * Примеры категории: класс модуля в реестре `config/modules.php` не существует
 * или не реализует ModuleInterface, дубликат Twig-пути/namespace модуля,
 * командный профиль роли нарушает слот-контракт.
 *
 * Контракт конвенций:
 *   - каждое проектное исключение реализует категорийный `*Interface`, а в
 *     `catch` и `@throws` указывается интерфейс, а не класс реализации
 *     (docs/conventions/core-patterns/exception.md).
 *
 * Категория соответствует общему классу `ConfigurationException` конвенций.
 * Общий класс категории в проекте не введён: создаётся только контрактный
 * интерфейс (паттерн {@see DomainExceptionInterface}).
 *
 * Интерфейс без членов (marker): назначение — тип категории ошибки для
 * перехвата и PHPDoc-контрактов, а не поведение.
 */
interface ConfigurationExceptionInterface extends \Throwable
{
}
