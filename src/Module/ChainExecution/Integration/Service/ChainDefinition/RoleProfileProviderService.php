<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Integration\Service\ChainDefinition;

use Override;
use TaskOrchestrator\Common\Component\QueryBus\QueryBusComponentInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Application\UseCase\Query\Chain\LoadRoleProfile\LoadRoleProfileQuery;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\FallbackConfigVo;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\RoleConfigVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\ChainDefinition\RoleProfileProviderInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionFallbackConfigVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionRoleConfigVo;

/**
 * Integration-сервис: загружает per-role конфигурацию через ChainDefinition.Application
 * и транслирует ChainDefinition.Domain VO → ChainExecution.Domain VO.
 *
 * ACL (Anti-Corruption Layer) на границе модулей. Тот же путь трансляции, что у
 * ChainExecutionDefinitionMapperService::mapRoles(): отклонения commands_by_complexity
 * применяются здесь один раз — в Execution VO уходит уже выбранная по сложности
 * целая команда (RoleConfigVo::resolveCommandByComplexity()).
 *
 * Потребитель — прямой запуск одного агента (agent:run → RunAgentCommandHandler).
 */
final readonly class RoleProfileProviderService implements RoleProfileProviderInterface
{
    public function __construct(
        private QueryBusComponentInterface $queryBus,
    ) {
    }

    #[Override]
    public function loadRoleProfile(string $role, int $complexity): ?ExecutionRoleConfigVo
    {
        $config = $this->queryBus->query(new LoadRoleProfileQuery($role));

        if (!$config instanceof RoleConfigVo) {
            return null;
        }

        return new ExecutionRoleConfigVo(
            command: $config->resolveCommandByComplexity($complexity),
            timeout: $config->getTimeout(),
            promptFile: $config->getPromptFile(),
            commandsByComplexity: $config->getCommandsByComplexity(),
            systemPromptFile: $config->getSystemPromptFile(),
            fallback: $this->mapFallback($config->getFallback()),
        );
    }

    private function mapFallback(?FallbackConfigVo $fallback): ?ExecutionFallbackConfigVo
    {
        if ($fallback === null) {
            return null;
        }

        return new ExecutionFallbackConfigVo(
            command: $fallback->getCommand(),
        );
    }
}
