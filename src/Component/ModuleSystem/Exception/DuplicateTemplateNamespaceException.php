<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Component\ModuleSystem\Exception;

use TaskOrchestrator\Common\Exception\ConfigurationExceptionInterface;

/**
 * Дубликат Twig-namespace: базовый namespace модуля занят дополнительным
 * путём.
 *
 * Инвариант конфигурации модуля: базовый namespace не должен совпадать с
 * namespace одного из дополнительных путей (шаблоны разных модулей были бы
 * неразличимы в loader'е). Родитель `\LogicException` — детерминированное
 * нарушение инварианта конфигурации (правило «runtime для I/O, logic для
 * инвариантов», ревью PR #590).
 */
final class DuplicateTemplateNamespaceException extends \LogicException implements ConfigurationExceptionInterface
{
    public function __construct()
    {
        parent::__construct('Duplicate template namespace');
    }
}
