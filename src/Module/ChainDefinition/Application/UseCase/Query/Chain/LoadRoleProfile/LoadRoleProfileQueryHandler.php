<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Application\UseCase\Query\Chain\LoadRoleProfile;

use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Service\Chain\ChainLoaderInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\RoleConfigVo;

/**
 * Загружает per-role конфигурацию (командный профиль, таймаут, файлы промптов).
 *
 * Application-level API для кросс-модульного доступа:
 * Integration-слой другого модуля вызывает этот QueryHandler
 * (Integration → foreign Application — разрешено Deptrac).
 *
 * Роль не объявлена в секции roles — возвращается null (потребитель
 * решает сам: для запуска агента это fail-fast «нет командного профиля»).
 */
final class LoadRoleProfileQueryHandler
{
    public function __construct(
        private ChainLoaderInterface $chainLoader,
    ) {
    }

    public function __invoke(LoadRoleProfileQuery $query): ?RoleConfigVo
    {
        return $this->chainLoader->loadRole($query->roleName);
    }
}
