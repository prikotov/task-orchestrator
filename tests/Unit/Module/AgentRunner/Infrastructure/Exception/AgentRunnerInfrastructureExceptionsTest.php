<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\AgentRunner\Infrastructure\Exception;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TaskOrchestrator\Common\Exception\InfrastructureExceptionInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Exception\AgentRunErrorException;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Exception\ProxyBridgeStartFailedException;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Exception\StreamCreationFailedException;

/**
 * Контракт infrastructure-исключений модуля AgentRunner.
 *
 * Проверяет категорийный контракт конвенций: исключения реализуют
 * {@see InfrastructureExceptionInterface} с родителем {@see RuntimeException}
 * (I/O-семантика: внешний процесс моста, php://temp-поток, error-result
 * внешнего агента — «runtime для I/O», ревью PR #590). Сообщения источников
 * голого RuntimeException сохранены дословно (S1).
 */
#[CoversClass(ProxyBridgeStartFailedException::class)]
#[CoversClass(StreamCreationFailedException::class)]
#[CoversClass(AgentRunErrorException::class)]
final class AgentRunnerInfrastructureExceptionsTest extends TestCase
{
    #[Test]
    public function proxyBridgeStartFailedExceptionImplementsInfrastructureExceptionInterface(): void
    {
        $exception = new ProxyBridgeStartFailedException('Failed to start HTTPS proxy bridge process.');

        self::assertInstanceOf(InfrastructureExceptionInterface::class, $exception);
        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertSame('Failed to start HTTPS proxy bridge process.', $exception->getMessage());
    }

    #[Test]
    public function streamCreationFailedExceptionImplementsInfrastructureExceptionInterface(): void
    {
        $exception = new StreamCreationFailedException('Unable to create pi text_delta fallback stream.');

        self::assertInstanceOf(InfrastructureExceptionInterface::class, $exception);
        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertSame('Unable to create pi text_delta fallback stream.', $exception->getMessage());
    }

    #[Test]
    public function agentRunErrorExceptionImplementsInfrastructureExceptionInterface(): void
    {
        $exception = new AgentRunErrorException('Unknown agent error');

        self::assertInstanceOf(InfrastructureExceptionInterface::class, $exception);
        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertSame('Unknown agent error', $exception->getMessage());
    }
}
