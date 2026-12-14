<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Application\Exception;

/**
 * Новый запуск цепочки без уровня сложности: null в OrchestrateChainCommand
 * допустим только при resume (уровень берётся из session.json).
 *
 * Guard на границе Application (OrchestrateChainCommandHandler::__invoke())
 * — отказ до загрузки конфигурации цепочки и до запуска любого агента.
 */
final class MissingComplexityException extends \InvalidArgumentException
{
}
