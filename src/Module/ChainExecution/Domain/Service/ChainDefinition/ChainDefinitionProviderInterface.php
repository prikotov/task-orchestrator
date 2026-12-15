<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\ChainDefinition;

use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionChainInfoVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionConditionalChainConfigVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionStaticChainConfigVo;

/**
 * Контракт загрузки конфигурации цепочки из ChainDefinition.
 *
 * Реализация (ChainExecutionDefinitionMapper) находится в Integration-слое
 * и маппит ChainDefinition VO → Execution VO.
 */
interface ChainDefinitionProviderInterface
{
    /**
     * Загружает идентификацию цепочки по имени.
     *
     * Возвращает ChainExecution-собственный VO (без зависимости от ChainDefinition.Domain).
     */
    public function loadChainInfo(string $chainName): ExecutionChainInfoVo;

    /**
     * Загружает конфигурацию static-цепочки по имени.
     *
     * @param int $complexity уровень сложности 0–5 (C0–C5):
     *        отклонения commands_by_complexity применяются к командам ролей при маппинге.
     */
    public function loadStaticChainConfig(string $chainName, int $complexity): ExecutionStaticChainConfigVo;

    /**
     * Загружает конфигурацию conditional-цепочки по имени.
     *
     * @param int $complexity уровень сложности 0–5 (C0–C5):
     *        отклонения commands_by_complexity применяются к командам ролей при маппинге.
     */
    public function loadConditionalChainConfig(string $chainName, int $complexity): ExecutionConditionalChainConfigVo;
}
