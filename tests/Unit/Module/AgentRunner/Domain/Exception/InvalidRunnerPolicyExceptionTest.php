<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\AgentRunner\Domain\Exception;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Exception\DomainExceptionInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Exception\InvalidRunnerPolicyException;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\RetryPolicyVo;

/**
 * Контракт exception-дерева VO модуля AgentRunner.
 *
 * Проверяет категорийный контракт конвенций: VO модуля выбрасывают
 * {@see InvalidRunnerPolicyException}, реализующий {@see DomainExceptionInterface}
 * (требование value-object.md «VO выбрасывает проектное исключение, которое
 * реализует DomainExceptionInterface; прямое `\InvalidArgumentException`
 * использовать запрещено»), а родитель остаётся `\InvalidArgumentException`
 * (logic-семантика нарушения инвариантов; сохраняет перехваты и тестовые
 * ожидания по instanceof).
 */
#[CoversClass(InvalidRunnerPolicyException::class)]
final class InvalidRunnerPolicyExceptionTest extends TestCase
{
    #[Test]
    public function exceptionImplementsDomainExceptionInterface(): void
    {
        self::assertInstanceOf(
            DomainExceptionInterface::class,
            new InvalidRunnerPolicyException('invariant violation'),
        );
    }

    #[Test]
    public function exceptionKeepsLogicErrorFamilyParent(): void
    {
        // Родитель сознательно \InvalidArgumentException: дерево несёт только
        // нарушения инвариантов VO (logic), I/O-ошибок нет; сохраняет контракты ловли.
        self::assertInstanceOf(
            InvalidArgumentException::class,
            new InvalidRunnerPolicyException('invariant violation'),
        );
    }

    #[Test]
    public function voThrowsModuleException(): void
    {
        $this->expectException(InvalidRunnerPolicyException::class);
        $this->expectExceptionMessage('maxRetries must be >= 0.');

        new RetryPolicyVo(maxRetries: -1);
    }
}
