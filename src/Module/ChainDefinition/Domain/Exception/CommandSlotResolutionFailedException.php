<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * Нарушен инвариант слот-контракта командного профиля при резолве через
 * порт {@see \TaskOrchestrator\Common\Module\ChainDefinition\Domain\Service\Connectivity\CommandSlotResolverInterface}:
 * повтор слота финального промпта (по вхождениям — промпт был бы продублирован)
 * или слот в профиле без резолвнутого значения.
 *
 * Собственное доменное исключение модуля ChainDefinition: доменные исключения
 * AgentRunner границу модуля не пересекают (ADR-011) — Integration ACL
 * транслирует их сюда, сохраняя детали ({@see $slotName}, {@see $occurrenceCount})
 * для контекстных сообщений потребителей (например, connectivity-резолвер
 * формирует ошибку с именем роли и числом вхождений).
 *
 * Наследует InvalidArgumentException и реализует
 * {@see ChainConfigExceptionInterface} — профиль роли является частью
 * конфигурации цепочек, «выбрасываем реализацию, ловим интерфейс»
 * (docs/conventions/core_patterns/exception.md).
 */
final class CommandSlotResolutionFailedException extends InvalidArgumentException implements ChainConfigExceptionInterface
{
    public function __construct(
        string $message,
        public readonly ?string $slotName = null,
        public readonly ?int $occurrenceCount = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }
}
