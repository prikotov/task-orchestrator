<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Component\ModuleSystem\Exception;

use TaskOrchestrator\Common\Exception\ConfigurationExceptionInterface;

/**
 * Класс модуля из реестра `config/modules.php` не существует.
 *
 * Инвариант конфигурации: запись реестра указывает несуществующий класс.
 * Детерминированная ошибка загрузки ядра — родитель `\LogicException`
 * (правило «runtime для I/O, logic для инвариантов», ревью PR #590).
 */
final class ModuleClassNotFoundException extends \LogicException implements ConfigurationExceptionInterface
{
    public function __construct(string $class)
    {
        parent::__construct(sprintf('Class %s does not exist', $class));
    }
}
