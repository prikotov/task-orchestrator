<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\DynamicLoop\Domain\Exception;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Exception\DomainExceptionInterface;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\Exception\DynamicLoopException;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\DynamicLoopRetryPolicyVo;

/**
 * Контракт exception-дерева VO модуля DynamicLoop.
 *
 * Проверяет категорийный контракт конвенций: VO модуля выбрасывают
 * {@see DynamicLoopException}, реализующий {@see DomainExceptionInterface}
 * (требование value-object.md «VO выбрасывает проектное исключение, которое
 * реализует DomainExceptionInterface; прямое `\InvalidArgumentException`
 * использовать запрещено»), а родитель остаётся `\InvalidArgumentException`
 * (logic-семантика нарушения инвариантов; сохраняет перехваты и тестовые
 * ожидания по instanceof).
 */
#[CoversClass(DynamicLoopException::class)]
final class DynamicLoopExceptionTest extends TestCase
{
    #[Test]
    public function exceptionImplementsDomainExceptionInterface(): void
    {
        self::assertInstanceOf(
            DomainExceptionInterface::class,
            new DynamicLoopException('invariant violation'),
        );
    }

    #[Test]
    public function exceptionKeepsLogicErrorFamilyParent(): void
    {
        // Родитель сознательно \InvalidArgumentException: дерево несёт только
        // нарушения инвариантов VO (logic), I/O-ошибок нет; сохраняет контракты ловли.
        self::assertInstanceOf(
            InvalidArgumentException::class,
            new DynamicLoopException('invariant violation'),
        );
    }

    #[Test]
    public function voThrowsModuleException(): void
    {
        $this->expectException(DynamicLoopException::class);
        $this->expectExceptionMessage('maxRetries must be >= 0.');

        new DynamicLoopRetryPolicyVo(maxRetries: -1);
    }
}
