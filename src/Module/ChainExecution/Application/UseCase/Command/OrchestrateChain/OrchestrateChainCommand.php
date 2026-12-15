<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\OrchestrateChain;

/**
 * DTO команды оркестрации цепочки AI-агентов.
 */
final readonly class OrchestrateChainCommand
{
    public function __construct(
        public string $chainName,
        public string $task,
        public ?string $workingDir = null,
        public ?int $timeout = null,
        public ?string $topic = null,
        public ?int $maxRounds = null,
        public ?string $facilitator = null,
        /**
         * @var list<string>|null
         */
        public ?array $participants = null,
        public ?string $resumeDir = null,
        public bool $noAuditLog = false,
        public bool $noContextFiles = false,
        public ?int $maxTime = null,
        /**
         * Сложность задачи уровнем 0–5 (C0–C5) или null, если CLI не задал её явно;
         * уровень управляет отклонениями commands_by_complexity команд ролей.
         *
         * null законен только при resume: уровень берётся из session.json
         * (DynamicLoopSessionStateVo::getComplexity()), явная --complexity приоритетнее.
         * Для нового запуска null отклоняется на границе Application
         * (OrchestrateChainCommandHandler, MissingComplexityException).
         *
         * @see docs/adr/006-execution-strategy-composition.md
         */
        public ?int $complexity = null,
    ) {
    }
}
