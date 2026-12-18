<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject;

use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\InvalidChainDefinitionException;

/**
 * Value Object описания tool-шага для цепочки оркестрации.
 *
 * Tool-шаг — детерминированная shell-команда, stdout которой
 * записывается в ChainContext по ключу outputKey.
 */
final readonly class ToolStepVo
{
    /**
     * @param string $command shell-команда для выполнения (например: 'git rev-parse HEAD')
     * @param string $label человекочитаемое название (например: 'Get current commit')
     * @param int $timeoutSeconds таймаут выполнения в секундах (default: 120)
     * @param string|null $outputKey ключ в ChainContext для записи stdout (null = не записывать)
     */
    public function __construct(
        private string $command,
        private string $label,
        private int $timeoutSeconds = 120,
        private ?string $outputKey = null,
    ) {
        if (trim($command) === '') {
            throw new InvalidChainDefinitionException('ToolStepVo::command must not be empty.');
        }

        if (trim($label) === '') {
            throw new InvalidChainDefinitionException('ToolStepVo::label must not be empty.');
        }

        if ($outputKey !== null && trim($outputKey) === '') {
            throw new InvalidChainDefinitionException('ToolStepVo::outputKey must not be empty string.');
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

    public function getOutputKey(): ?string
    {
        return $this->outputKey;
    }
}
