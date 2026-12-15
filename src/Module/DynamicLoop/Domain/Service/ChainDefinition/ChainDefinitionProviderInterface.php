<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\DynamicLoop\Domain\Service\ChainDefinition;

use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\DynamicLoopConfigVo;

/**
 * Контракт загрузки конфигурации dynamic-цикла из ChainDefinition.
 *
 * Реализация (DynamicLoopDefinitionMapper) находится в Integration-слое
 * и маппит ChainDefinition VO → DynamicLoop VO.
 * Параметр --topic на сложность не влияет.
 */
interface ChainDefinitionProviderInterface
{
    /**
     * Загружает конфигурацию dynamic-цепочки по имени.
     *
     * @param int $complexity уровень сложности 0–5 (C0–C5):
     *        отклонения commands_by_complexity применяются к командам ролей при маппинге.
     */
    public function loadDynamicChainConfig(string $chainName, int $complexity): DynamicLoopConfigVo;
}
