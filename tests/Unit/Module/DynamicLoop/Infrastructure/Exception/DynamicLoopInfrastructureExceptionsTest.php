<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\DynamicLoop\Infrastructure\Exception;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TaskOrchestrator\Common\Exception\InfrastructureExceptionInterface;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception\AuditLogException;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception\ChainSessionException;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception\InvalidSessionDataException;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception\NoActiveSessionException;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception\SessionFileStorageException;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception\SessionNotFoundException;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Service\ChainSessionBudgetFormatter;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Service\ChainSessionFileStorage;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Service\ChainSessionWriter;

/**
 * Контракт exception-дерева session-инфраструктуры модуля DynamicLoop.
 *
 * Проверяет категорийный контракт конвенций: дерево session-инфраструктуры
 * реализует {@see InfrastructureExceptionInterface} («выбрасываем реализацию,
 * ловим интерфейс», docs/conventions/core-patterns/exception.md), родитель
 * дерева — {@see RuntimeException} (I/O-семантика файлового хранилища),
 * сообщения источников голого RuntimeException сохранены дословно (S1).
 */
#[CoversClass(ChainSessionException::class)]
#[CoversClass(SessionNotFoundException::class)]
#[CoversClass(InvalidSessionDataException::class)]
#[CoversClass(NoActiveSessionException::class)]
#[CoversClass(SessionFileStorageException::class)]
#[CoversClass(AuditLogException::class)]
final class DynamicLoopInfrastructureExceptionsTest extends TestCase
{
    #[Test]
    public function baseExceptionImplementsInfrastructureExceptionInterface(): void
    {
        $exception = new ChainSessionException('session failure');

        self::assertInstanceOf(InfrastructureExceptionInterface::class, $exception);
        // Родитель сознательно не меняется: дерево несёт I/O-ошибки файлового хранилища.
        self::assertInstanceOf(RuntimeException::class, $exception);
    }

    #[Test]
    public function sessionExceptionsExtendModuleBaseAndImplementCategoryInterface(): void
    {
        $exceptions = [
            new SessionNotFoundException('/tmp/session'),
            new InvalidSessionDataException('Invalid session.json in /tmp/session'),
            new NoActiveSessionException(),
            new SessionFileStorageException('Failed to write file: /tmp/session/topic.md'),
        ];

        foreach ($exceptions as $exception) {
            self::assertInstanceOf(ChainSessionException::class, $exception);
            self::assertInstanceOf(InfrastructureExceptionInterface::class, $exception);
            self::assertInstanceOf(RuntimeException::class, $exception);
        }
    }

    #[Test]
    public function sessionNotFoundKeepsLegacyMessage(): void
    {
        $exception = new SessionNotFoundException('/tmp/session-dir');

        self::assertSame('Session directory not found: /tmp/session-dir', $exception->getMessage());
    }

    #[Test]
    public function noActiveSessionKeepsLegacyMessage(): void
    {
        self::assertSame(
            'No active session. Call startSession() first.',
            (new NoActiveSessionException())->getMessage(),
        );
    }

    #[Test]
    public function auditLogExceptionImplementsInfrastructureExceptionInterface(): void
    {
        // Audit-логгер — отдельное дерево (не session): реализует категорийный
        // интерфейс напрямую.
        $exception = new AuditLogException('Unable to write audit log to: /tmp/audit.jsonl');

        self::assertInstanceOf(InfrastructureExceptionInterface::class, $exception);
        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertSame('Unable to write audit log to: /tmp/audit.jsonl', $exception->getMessage());
    }

    #[Test]
    public function resumeOfMissingDirectoryThrowsSessionNotFound(): void
    {
        $writer = new ChainSessionWriter(
            new ChainSessionFileStorage(),
            new ChainSessionBudgetFormatter(),
            sys_get_temp_dir(),
            'topic',
        );

        $this->expectException(SessionNotFoundException::class);
        $this->expectExceptionMessage('Session directory not found:');

        $writer->resumeSession(sys_get_temp_dir() . '/definitely-missing-session-dir');
    }

    #[Test]
    public function writingWithoutActiveSessionThrowsNoActiveSession(): void
    {
        $writer = new ChainSessionWriter(
            new ChainSessionFileStorage(),
            new ChainSessionBudgetFormatter(),
            sys_get_temp_dir(),
            'topic',
        );

        $this->expectException(NoActiveSessionException::class);
        $this->expectExceptionMessage('No active session. Call startSession() first.');

        $writer->writeContextFile('context.md', 'content');
    }

    #[Test]
    public function failedFileReadThrowsSessionFileStorage(): void
    {
        $storage = new ChainSessionFileStorage();

        $this->expectException(SessionFileStorageException::class);
        $this->expectExceptionMessage('Failed to read file:');

        // file_get_contents() перед возвратом false излучает E_WARNING о
        // неудачном открытии файла — это вход проверяемой ветки; глушим его
        // на время вызова (оператор @ запрещён PHPMD).
        set_error_handler(static fn (): bool => true);

        try {
            $storage->readFile(sys_get_temp_dir() . '/definitely-missing-session-file.md');
        } finally {
            restore_error_handler();
        }
    }
}
