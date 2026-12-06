<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject;

/**
 * Value Object состояния прерванной сессии dynamic-цикла для resume.
 *
 * Копия ChainDefinition\ChainSessionStateVo, без зависимости от ChainDefinition.Domain.
 */
final readonly class DynamicLoopSessionStateVo
{
    /**
     * Технический дефолт уровня сложности внутри DynamicLoop (исторически C3).
     *
     * Дефолта уровня на CLI-границе нет: без источника уровня (--complexity или
     * поле complexity файла --task-id) команды agent:orchestrate/agent:run
     * завершаются ошибкой валидации. Сессия без обязательного поля complexity
     * в session.json отклоняется при resume (ChainSessionWriter::resumeSession()).
     *
     * @techdebt 2026-12-05 — скрытый дефолт C3 в Domain: устраняется в рамках
     *           TASK-refactor-orchestration-complexity-invariants (вне объёма
     *           TASK-fix-orchestrate-complexity-required, здесь правится только ложный PHPDoc).
     */
    public const int DEFAULT_COMPLEXITY = 3;

    /**
     * @param list<string> $participants
     */
    public function __construct(
        private string $topic,
        private string $facilitator,
        private array $participants,
        private int $maxRounds,
        private int $completedRounds,
        private string $discussionHistory,
        private string $facilitatorJournal,
        private int $complexity = self::DEFAULT_COMPLEXITY,
    ) {
    }

    public function getTopic(): string
    {
        return $this->topic;
    }

    public function getFacilitator(): string
    {
        return $this->facilitator;
    }

    /**
     * @return list<string>
     */
    public function getParticipants(): array
    {
        return $this->participants;
    }

    public function getMaxRounds(): int
    {
        return $this->maxRounds;
    }

    public function getCompletedRounds(): int
    {
        return $this->completedRounds;
    }

    public function getDiscussionHistory(): string
    {
        return $this->discussionHistory;
    }

    public function getFacilitatorJournal(): string
    {
        return $this->facilitatorJournal;
    }

    /**
     * Сложность задачи уровнем 0–5 (C0–C5), зафиксированная при запуске сессии.
     */
    public function getComplexity(): int
    {
        return $this->complexity;
    }
}
