<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Component\ModuleSystem\Exception;

use TaskOrchestrator\Common\Component\ModuleSystem\ModuleInterface;
use TaskOrchestrator\Common\Exception\ConfigurationExceptionInterface;

/**
 * Класс модуля из реестра `config/modules.php` не реализует ModuleInterface.
 *
 * Инвариант конфигурации: в реестре модулей допустимы только реализации
 * {@see ModuleInterface}. Детерминированная ошибка загрузки ядра — родитель
 * `\LogicException` (правило «runtime для I/O, logic для инвариантов»,
 * ревью PR #590).
 */
final class InvalidModuleClassException extends \LogicException implements ConfigurationExceptionInterface
{
    public function __construct()
    {
        parent::__construct(sprintf('Module must implement %s interface', ModuleInterface::class));
    }
}
