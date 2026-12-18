<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject;

use TaskOrchestrator\Common\Module\DynamicLoop\Domain\Exception\DynamicLoopException;

/**
 * Value Object политики повторных попыток (retry) для dynamic-цикла.
 *
 * Копия ChainDefinition\ChainRetryPolicyVo, без зависимости от ChainDefinition.Domain.
 */
final readonly class DynamicLoopRetryPolicyVo
{
    // phpcs:ignore
    public function __construct(
        private int $maxRetries = 3,
        private int $initialDelayMs = 1000,
        private int $maxDelayMs = 30000,
        private float $multiplier = 2.0,
    ) {
        if ($maxRetries < 0) {
            throw new DynamicLoopException('maxRetries must be >= 0.');
        }
        if ($initialDelayMs < 0) {
            throw new DynamicLoopException('initialDelayMs must be >= 0.');
        }
        if ($maxDelayMs < 0) {
            throw new DynamicLoopException('maxDelayMs must be >= 0.');
        }
        if ($multiplier < 1.0) {
            throw new DynamicLoopException('multiplier must be >= 1.0.');
        }
    }

    public function getMaxRetries(): int
    {
        return $this->maxRetries;
    }

    public function getInitialDelayMs(): int
    {
        return $this->initialDelayMs;
    }

    public function getMaxDelayMs(): int
    {
        return $this->maxDelayMs;
    }

    public function getMultiplier(): float
    {
        return $this->multiplier;
    }

    public function isEnabled(): bool
    {
        return $this->maxRetries > 0;
    }

    public function getDelayForAttempt(int $attempt): int
    {
        if ($attempt < 0) {
            return 0;
        }

        $delay = (int) ((float) $this->initialDelayMs * ($this->multiplier ** (float) $attempt));

        return min($delay, $this->maxDelayMs);
    }

    public static function createDisabled(): self
    {
        return new self(maxRetries: 0);
    }
}
