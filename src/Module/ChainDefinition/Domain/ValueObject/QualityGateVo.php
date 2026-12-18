<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject;

use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\InvalidChainDefinitionException;

/**
 * Value Object описания quality gate для шага цепочки.
 *
 * Quality gate — произвольная shell-команда, выполняемая после шага агента.
 * Если команда возвращает ненулевой exit code — gate считается не пройденным.
 */
final readonly class QualityGateVo
{
    /**
     * @param string $command shell-команда для выполнения (например: 'make tests-unit')
     * @param string $label человекочитаемое название (например: 'Unit Tests')
     * @param int $timeoutSeconds таймаут выполнения в секундах
     */
    public function __construct(
        private string $command,
        private string $label,
        private int $timeoutSeconds = 120,
    ) {
        if (trim($command) === '') {
            throw new InvalidChainDefinitionException('QualityGateVo::command must not be empty.');
        }

        if (trim($label) === '') {
            throw new InvalidChainDefinitionException('QualityGateVo::label must not be empty.');
        }
    }

    public function getCommand(): string
    {
        return $this->command;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getTimeoutSeconds(): int
    {
        return $this->timeoutSeconds;
    }
}
