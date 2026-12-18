<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\ChainDefinition\Domain\Exception;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Exception\DomainExceptionInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\InvalidChainDefinitionException;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\QualityGateVo;

/**
 * Контракт exception-дерева VO модуля ChainDefinition.
 *
 * Проверяет категорийный контракт конвенций: VO модуля выбрасывают
 * {@see InvalidChainDefinitionException}, реализующий {@see DomainExceptionInterface}
 * (требование value-object.md «VO выбрасывает проектное исключение, которое
 * реализует DomainExceptionInterface; прямое `\InvalidArgumentException`
 * использовать запрещено»), а родитель остаётся `\InvalidArgumentException`
 * (logic-семантика нарушения инвариантов; сохраняет перехваты и тестовые
 * ожидания по instanceof).
 */
#[CoversClass(InvalidChainDefinitionException::class)]
final class InvalidChainDefinitionExceptionTest extends TestCase
{
    #[Test]
    public function exceptionImplementsDomainExceptionInterface(): void
    {
        self::assertInstanceOf(
            DomainExceptionInterface::class,
            new InvalidChainDefinitionException('invariant violation'),
        );
    }

    #[Test]
    public function exceptionKeepsLogicErrorFamilyParent(): void
    {
        // Родитель сознательно \InvalidArgumentException: дерево несёт только
        // нарушения инвариантов VO (logic), I/O-ошибок нет; сохраняет контракты ловли.
        self::assertInstanceOf(
            InvalidArgumentException::class,
            new InvalidChainDefinitionException('invariant violation'),
        );
    }

    #[Test]
    public function voThrowsModuleException(): void
    {
        $this->expectException(InvalidChainDefinitionException::class);
        $this->expectExceptionMessage('QualityGateVo::command must not be empty.');

        new QualityGateVo(command: '', label: 'Unit Tests');
    }
}
