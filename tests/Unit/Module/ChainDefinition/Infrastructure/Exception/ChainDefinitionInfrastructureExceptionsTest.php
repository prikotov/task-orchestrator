<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\ChainDefinition\Infrastructure\Exception;

use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TaskOrchestrator\Common\Exception\ConfigurationExceptionInterface;
use TaskOrchestrator\Common\Exception\InfrastructureExceptionInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\CommandSlotResolutionFailedException;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Exception\ConnectivityCommandProfileException;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Exception\PromptFileReadException;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Exception\TempPromptFileException;

/**
 * Контракт infrastructure-исключений модуля ChainDefinition.
 *
 * Проверяет категорийный контракт конвенций («выбрасываем реализацию,
 * ловим интерфейс», docs/conventions/core-patterns/exception.md):
 * I/O-исключения реализуют {@see InfrastructureExceptionInterface} с родителем
 * {@see RuntimeException} («runtime для I/O»), нарушение слот-контракта
 * командного профиля — {@see ConfigurationExceptionInterface} с родителем
 * {@see LogicException} («logic для инвариантов», ревью PR #590) и сохранённым
 * previous. Сообщения источников голого RuntimeException сохранены дословно (S1).
 */
#[CoversClass(PromptFileReadException::class)]
#[CoversClass(TempPromptFileException::class)]
#[CoversClass(ConnectivityCommandProfileException::class)]
final class ChainDefinitionInfrastructureExceptionsTest extends TestCase
{
    #[Test]
    public function promptFileReadExceptionImplementsInfrastructureExceptionInterface(): void
    {
        $exception = new PromptFileReadException('/dir/prompt.md');

        self::assertInstanceOf(InfrastructureExceptionInterface::class, $exception);
        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertSame('Failed to read prompt file: /dir/prompt.md', $exception->getMessage());
    }

    #[Test]
    public function tempPromptFileExceptionImplementsInfrastructureExceptionInterface(): void
    {
        $exception = new TempPromptFileException('Failed to create temporary system prompt file.');

        self::assertInstanceOf(InfrastructureExceptionInterface::class, $exception);
        self::assertInstanceOf(RuntimeException::class, $exception);
        self::assertSame('Failed to create temporary system prompt file.', $exception->getMessage());
    }

    #[Test]
    public function connectivityCommandProfileExceptionImplementsConfigurationExceptionInterface(): void
    {
        $previous = new CommandSlotResolutionFailedException('slot resolution failed');
        $exception = new ConnectivityCommandProfileException('Command of role "dev": slot resolution failed', $previous);

        self::assertInstanceOf(ConfigurationExceptionInterface::class, $exception);
        // Детерминированное нарушение инварианта конфигурации — logic-ветка.
        self::assertInstanceOf(LogicException::class, $exception);
        self::assertSame('Command of role "dev": slot resolution failed', $exception->getMessage());
        // previous сохранён: полная цепочка причин для логов (конвенция exception.md).
        self::assertSame($previous, $exception->getPrevious());
    }
}
