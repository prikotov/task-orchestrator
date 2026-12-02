<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Application\UseCase\Query\Chain\LoadRoleProfile;

/**
 * Запрос per-role конфигурации по имени роли (секция roles из config/chains.yaml).
 *
 * Application-level API для кросс-модульного доступа:
 * Integration-слой другого модуля (ChainExecution) вызывает этот QueryHandler
 * (Integration → foreign Application — разрешено Deptrac).
 */
final readonly class LoadRoleProfileQuery
{
    public function __construct(
        public string $roleName,
    ) {
    }
}
