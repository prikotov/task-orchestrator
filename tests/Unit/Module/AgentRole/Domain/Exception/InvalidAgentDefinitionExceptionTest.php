<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\AgentRole\Domain\Exception;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Exception\DomainExceptionInterface;
use TaskOrchestrator\Common\Module\AgentRole\Domain\Exception\InvalidAgentDefinitionException;
use TaskOrchestrator\Common\Module\AgentRole\Domain\ValueObject\RoleNameVo;

/**
 * Контракт exception-дерева VO модуля AgentRole.
 *
 * Проверяет категорийный контракт конвенций: VO модуля выбрасывают
 * {@see InvalidAgentDefinitionException}, реализующий {@see DomainExceptionInterface}
 * (требование value-object.md «VO выбрасывает проектное исключение, которое
 * реализует DomainExceptionInterface; прямое `\InvalidArgumentException`
 * использовать запрещено»), а родитель остаётся `\InvalidArgumentException`
 * (logic-семантика нарушения инвариантов; сохраняет перехваты и тестовые
 * ожидания по instanceof).
 */
#[CoversClass(InvalidAgentDefinitionException::class)]
final class InvalidAgentDefinitionExceptionTest extends TestCase
{
    #[Test]
    public function exceptionImplementsDomainExceptionInterface(): void
    {
        self::assertInstanceOf(
            DomainExceptionInterface::class,
            new InvalidAgentDefinitionException('invariant violation'),
        );
    }

    #[Test]
    public function exceptionKeepsLogicErrorFamilyParent(): void
    {
        // Родитель сознательно \InvalidArgumentException: дерево несёт только
        // нарушения инвариантов VO (logic), I/O-ошибок нет; сохраняет контракты ловли.
        self::assertInstanceOf(
            InvalidArgumentException::class,
            new InvalidAgentDefinitionException('invariant violation'),
        );
    }

    #[Test]
    public function voThrowsModuleException(): void
    {
        $this->expectException(InvalidAgentDefinitionException::class);
        $this->expectExceptionMessage('Role name must not be empty.');

        RoleNameVo::createFromName('');
    }
}
