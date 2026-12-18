<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\ChainDefinition\Domain\Exception;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Exception\DomainExceptionInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\ChainConfigExceptionInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\InvalidFallbackConfigException;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\FallbackConfigVo;

/**
 * Контракт exception-дерева конфигурации fallback роли модуля ChainDefinition.
 *
 * Проверяет категорийный контракт конвенций: VO модуля выбрасывают
 * {@see InvalidFallbackConfigException}, реализующий {@see DomainExceptionInterface}
 * (категорийный контракт «каждое проектное исключение реализует `*Interface`»)
 * и {@see ChainConfigExceptionInterface} (модульный контракт конфигурации цепочек,
 * «выбрасываем реализацию, ловим интерфейс» — docs/conventions/core-patterns/exception.md),
 * а родитель остаётся `\InvalidArgumentException` (logic-семантика нарушения
 * инвариантов; сохраняет перехваты и тестовые ожидания по instanceof).
 */
#[CoversClass(InvalidFallbackConfigException::class)]
final class InvalidFallbackConfigExceptionTest extends TestCase
{
    #[Test]
    public function exceptionImplementsDomainExceptionInterface(): void
    {
        self::assertInstanceOf(
            DomainExceptionInterface::class,
            InvalidFallbackConfigException::emptyCommand(0),
        );
    }

    #[Test]
    public function exceptionImplementsChainConfigExceptionInterface(): void
    {
        // Модульный контракт: конфигурация fallback — часть конфигурации цепочек,
        // перехват ValidateChainConfigQueryHandler остаётся рабочим.
        self::assertInstanceOf(
            ChainConfigExceptionInterface::class,
            InvalidFallbackConfigException::emptyCommand(0),
        );
    }

    #[Test]
    public function exceptionKeepsLogicErrorFamilyParent(): void
    {
        // Родитель сознательно \InvalidArgumentException: дерево несёт только
        // нарушения инвариантов конфигурации (logic), I/O-ошибок нет; сохраняет
        // контракты ловли и тестовые ожидания по instanceof.
        self::assertInstanceOf(
            InvalidArgumentException::class,
            InvalidFallbackConfigException::emptyCommand(0),
        );
    }

    #[Test]
    public function voThrowsModuleException(): void
    {
        $this->expectException(InvalidFallbackConfigException::class);
        $this->expectExceptionMessage('Fallback command #1 must not be empty: each chain element requires a full CLI command.');

        new FallbackConfigVo(commands: [
            ['codex'],
            [],
        ]);
    }
}
