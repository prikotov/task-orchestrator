<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Application\Exception;

/**
 * Новый запуск цепочки без уровня сложности.
 *
 * null в OrchestrateChainCommand законен только при resume (уровень — из
 * session.json); бросается guard'ом на границе Application до запуска агентов.
 */
final class MissingComplexityException extends \InvalidArgumentException
{
}
