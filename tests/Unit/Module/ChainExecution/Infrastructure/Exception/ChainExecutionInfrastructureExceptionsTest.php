<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\ChainExecution\Infrastructure\Exception;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TaskOrchestrator\Common\Exception\InfrastructureExceptionInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Infrastructure\Exception\AuditLogException;

/**
 * Контракт infrastructure-исключения audit-лога модуля ChainExecution.
 *
 * Проверяет категорийный контракт конвенций: {@see AuditLogException}
 * реализует {@see InfrastructureExceptionInterface} («выбрасываем реализацию,
 * ловим интерфейс», docs/conventions/core-patterns/exception.md), родитель —
 * {@see RuntimeException} (I/O-семантика записи audit-лога), сообщение
 * источника голого RuntimeException сохранено дословно (S1).
 */
#[CoversClass(AuditLogException::class)]
final class ChainExecutionInfrastructureExceptionsTest extends TestCase
{
    #[Test]
    public function implementsInfrastructureExceptionInterface(): void
    {
        $exception = new AuditLogException('Unable to create audit log directory: /tmp/audit');

        self::assertInstanceOf(InfrastructureExceptionInterface::class, $exception);
        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertSame('Unable to create audit log directory: /tmp/audit', $exception->getMessage());
    }
}
