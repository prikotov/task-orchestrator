<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\GitIdentity\Domain\Exception;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TaskOrchestrator\Common\Exception\DomainExceptionInterface;
use TaskOrchestrator\Common\Module\GitIdentity\Domain\Exception\GitHubApiException;
use TaskOrchestrator\Common\Module\GitIdentity\Domain\Exception\GitIdentityException;
use TaskOrchestrator\Common\Module\GitIdentity\Domain\Exception\InvalidConfigurationException;

/**
 * Контракт exception-дерева модуля GitIdentity (CR-2).
 *
 * Проверяет категорийный контракт конвенций: дерево GitIdentity реализует
 * {@see DomainExceptionInterface} (требование value-object.md «VO выбрасывает
 * проектное исключение, которое реализует DomainExceptionInterface»), а родитель
 * базового класса остаётся {@see RuntimeException} (I/O-семантика ошибок кеша).
 */
#[CoversClass(GitIdentityException::class)]
final class GitIdentityExceptionTest extends TestCase
{
    #[Test]
    public function baseExceptionImplementsDomainExceptionInterface(): void
    {
        $exception = new GitIdentityException('module failure');

        self::assertInstanceOf(DomainExceptionInterface::class, $exception);
        // Родитель сознательно не меняется: дерево несёт и I/O-ошибки кеша токена.
        self::assertInstanceOf(RuntimeException::class, $exception);
    }

    #[Test]
    public function invalidConfigurationExceptionImplementsDomainExceptionInterface(): void
    {
        self::assertInstanceOf(
            DomainExceptionInterface::class,
            new InvalidConfigurationException('bad config'),
        );
    }

    #[Test]
    public function gitHubApiExceptionImplementsDomainExceptionInterface(): void
    {
        self::assertInstanceOf(
            DomainExceptionInterface::class,
            new GitHubApiException('api failure'),
        );
    }

    #[Test]
    public function specificExceptionsExtendModuleBaseException(): void
    {
        // Единый базовый класс остаётся контрактом ловли в Application-handler'е.
        self::assertInstanceOf(
            GitIdentityException::class,
            new InvalidConfigurationException('bad config'),
        );
        self::assertInstanceOf(
            GitIdentityException::class,
            new GitHubApiException('api failure'),
        );
    }
}
