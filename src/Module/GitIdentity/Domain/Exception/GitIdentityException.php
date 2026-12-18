<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\GitIdentity\Domain\Exception;

use TaskOrchestrator\Common\Exception\DomainExceptionInterface;

/**
 * Базовое исключение модуля GitIdentity.
 *
 * Контракт (раздел C): все публичные ошибки модуля являются потомками
 * {@see GitIdentityException}, что позволяет ловить единый базовый класс.
 *
 * Реализует {@see DomainExceptionInterface} — категорийный контракт конвенций:
 * Value Object модуля выбрасывают исключения этого дерева, что требуется
 * правилом «VO выбрасывает проектное исключение, которое реализует
 * DomainExceptionInterface; прямое `\InvalidArgumentException` использовать
 * запрещено» (docs/conventions/core-patterns/value-object.md); каждое проектное
 * исключение реализует категорийный `*Interface`
 * (docs/conventions/core-patterns/exception.md).
 *
 * Родитель сознательно оставлен `\RuntimeException` (не меняется на
 * `\InvalidArgumentException`): дерево несёт и I/O-ошибки файлового кеша
 * токена (TokenCacheInterface), для которых runtime-семантика корректна;
 * смена родителя переклассифицировала бы их в logic-ошибки.
 *
 * Сообщения исключений НЕ должны содержать секретные значения
 * (PEM private key, JWT, installation token, raw Authorization header).
 *
 * Базовый класс не объявляется final — от него наследуют специфичные исключения:
 * @see InvalidConfigurationException
 * @see GitHubApiException
 */
class GitIdentityException extends \RuntimeException implements DomainExceptionInterface
{
}
