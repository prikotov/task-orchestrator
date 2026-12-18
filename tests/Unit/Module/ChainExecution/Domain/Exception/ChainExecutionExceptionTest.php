<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\ChainExecution\Domain\Exception;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Exception\DomainExceptionInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Exception\ChainExecutionException;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionRetryPolicyVo;

/**
 * Контракт exception-дерева VO модуля ChainExecution.
 *
 * Проверяет категорийный контракт конвенций: VO модуля выбрасывают
 * {@see ChainExecutionException}, реализующий {@see DomainExceptionInterface}
 * (требование value-object.md «VO выбрасывает проектное исключение, которое
 * реализует DomainExceptionInterface; прямое `\InvalidArgumentException`
 * использовать запрещено»), а родитель остаётся `\InvalidArgumentException`
 * (logic-семантика нарушения инвариантов; сохраняет перехваты и тестовые
 * ожидания по instanceof).
 */
#[CoversClass(ChainExecutionException::class)]
final class ChainExecutionExceptionTest extends TestCase
{
    #[Test]
    public function exceptionImplementsDomainExceptionInterface(): void
    {
        self::assertInstanceOf(
            DomainExceptionInterface::class,
            new ChainExecutionException('invariant violation'),
        );
    }

    #[Test]
    public function exceptionKeepsLogicErrorFamilyParent(): void
    {
        // Родитель сознательно \InvalidArgumentException: дерево несёт только
        // нарушения инвариантов VO (logic), I/O-ошибок нет; сохраняет контракты ловли.
        self::assertInstanceOf(
            InvalidArgumentException::class,
            new ChainExecutionException('invariant violation'),
        );
    }

    #[Test]
    public function voThrowsModuleException(): void
    {
        $this->expectException(ChainExecutionException::class);
        $this->expectExceptionMessage('maxRetries must be >= 0.');

        new ExecutionRetryPolicyVo(maxRetries: -1);
    }
}
