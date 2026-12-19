<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Component\ModuleSystem\Exception;

use TaskOrchestrator\Common\Exception\ConfigurationExceptionInterface;

/**
 * Дубликат базового Twig-пути в карте дополнительных путей модуля.
 *
 * Инвариант конфигурации модуля: базовый путь шаблонов не должен совпадать
 * с одним из дополнительных путей (Twig loader перезаписал бы пару
 * путь => namespace). Родитель `\LogicException` — детерминированное
 * нарушение инварианта конфигурации (правило «runtime для I/O, logic для
 * инвариантов», ревью PR #590).
 */
final class DuplicateTemplatePathException extends \LogicException implements ConfigurationExceptionInterface
{
    public function __construct()
    {
        parent::__construct('Duplicate template path');
    }
}
