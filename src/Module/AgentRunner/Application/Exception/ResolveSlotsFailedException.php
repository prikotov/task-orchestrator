<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Application\Exception;

use RuntimeException;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Exception\InvalidCommandProfileException;
use Throwable;

/**
 * Boundary-исключение UseCase резолва слотов командного профиля.
 *
 * По конвенции исключений наружу (в Presentation/чужие модули) выбрасываются
 * только исключения своего слоя: доменное
 * {@see InvalidCommandProfileException} оборачивается сюда с сохранением
 * структурированных деталей ({@see $slotName}, {@see $occurrenceCount}) —
 * потребители Application API не видят доменных исключений AgentRunner
 * (ADR-011), но получают контекст для своих сообщений (например,
 * connectivity-резолвер формирует ошибку с ролью и числом вхождений слота).
 */
final class ResolveSlotsFailedException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $slotName = null,
        public readonly ?int $occurrenceCount = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    /**
     * Транслирует доменное нарушение инварианта слот-контракта, сохраняя
     * детали (имя слота, число вхождений) и цепочку previous.
     */
    public static function fromDomain(InvalidCommandProfileException $previous): self
    {
        return new self(
            sprintf('Command profile slot resolution failed: %s', $previous->getMessage()),
            slotName: $previous->slotName,
            occurrenceCount: $previous->occurrenceCount,
            previous: $previous,
        );
    }
}
