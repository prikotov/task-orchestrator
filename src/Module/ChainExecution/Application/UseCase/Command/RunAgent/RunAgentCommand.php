<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\RunAgent;

/**
 * DTO команды запуска одного AI-агента.
 */
final readonly class RunAgentCommand
{
    public function __construct(
        public string $role,
        public string $task,
        /**
         * Сложность задачи уровнем 0–5 (C0–C5): выбирает команду роли из отклонений
         * commands_by_complexity (RoleConfigVo::resolveCommandByComplexity()).
         * Единый контракт с agent:orchestrate и навыком run-subagent; обязательна —
         * дефолта нет, запуск без уровня невозможен (ошибка типов при конструировании).
         */
        public int $complexity,
        public ?string $runner = null,
        public ?string $model = null,
        public ?string $tools = null,
        public ?string $workingDir = null,
        public int $timeout = 300,
        public bool $noContextFiles = false,
        public ?string $previousContext = null,
    ) {
    }
}
