<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\ChainDefinition;

use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionRoleConfigVo;

/**
 * Контракт загрузки per-role конфигурации из ChainDefinition (config/chains.yaml).
 *
 * Потребитель — прямой запуск одного агента (agent:run): командный профиль роли —
 * единственный источник истины, тот же ACL-путь, что у agent:orchestrate
 * (Integration-маппер → RoleConfigVo::resolveCommandByComplexity()).
 */
interface RoleProfileProviderInterface
{
    /**
     * Загружает конфигурацию роли с командой, выбранной по сложности задачи.
     *
     * Отклонения commands_by_complexity применяются на ACL-границе:
     * в Execution VO уходит уже выбранная целая команда
     * (RoleConfigVo::resolveCommandByComplexity()).
     *
     * @param string $role имя роли из config/chains.yaml
     * @param int $complexity готовая сложность задачи уровнем 0–5 (C0–C5)
     *
     * @return ExecutionRoleConfigVo|null конфигурация роли или null,
     *         если роль не объявлена в секции roles (без командного профиля)
     */
    public function loadRoleProfile(string $role, int $complexity): ?ExecutionRoleConfigVo;
}
