<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Domain\Service\Chain;

use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ChainDefinitionInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\RoleConfigVo;

/**
 * Контракт загрузки цепочек оркестрации.
 */
interface ChainLoaderInterface
{
    /**
     * Загружает цепочку по имени.
     *
     * @throws \TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\NotFoundExceptionInterface если цепочка не найдена
     */
    public function load(string $name): ChainDefinitionInterface;

    /**
     * Возвращает все доступные цепочки.
     *
     * @return array<string, ChainDefinitionInterface>
     */
    public function list(): array;

    /**
     * Загружает per-role конфигурацию по имени роли (секция roles + command_profiles).
     *
     * Имена профилей в command_profile/commands_by_complexity резолвятся в полные
     * CLI-команды при загрузке. Потребитель — прямой запуск одного агента (agent:run):
     * командный профиль — единственный источник истины, выбор команды по сложности
     * задачи выполняет RoleConfigVo::resolveCommandByComplexity().
     *
     * @param string $roleName имя роли из секции roles
     *
     * @return RoleConfigVo|null конфигурация роли или null, если роль не объявлена
     */
    public function loadRole(string $roleName): ?RoleConfigVo;

    /**
     * Переопределяет путь к источнику конфигурации и сбрасывает кэш.
     *
     * Предназначен для однократного вызова в CLI-контексте (опция --config).
     * Реализация по умолчанию — no-op, если источник нельзя переопределить.
     */
    public function overridePath(string $yamlPath): void;
}
