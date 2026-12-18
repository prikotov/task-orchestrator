<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\AgentRunner\Domain\Exception;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Exception\DomainExceptionInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Enum\SlotResolvePolicyEnum;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Exception\InvalidCommandProfileException;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\CommandProfileSlotValuesVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\CommandProfileVo;

/**
 * Контракт exception-дерева слот-контракта командного профиля модуля AgentRunner.
 *
 * Проверяет категорийный контракт конвенций: VO модуля выбрасывают
 * {@see InvalidCommandProfileException}, реализующий {@see DomainExceptionInterface}
 * («выбрасываем реализацию, ловим интерфейс», docs/conventions/core-patterns/exception.md),
 * а родитель остаётся `\InvalidArgumentException` (logic-семантика нарушения
 * инвариантов; сохраняет контракты ловли раннеров pi/codex и тестовые
 * ожидания по instanceof).
 */
#[CoversClass(InvalidCommandProfileException::class)]
final class InvalidCommandProfileExceptionTest extends TestCase
{
    #[Test]
    public function exceptionImplementsDomainExceptionInterface(): void
    {
        self::assertInstanceOf(
            DomainExceptionInterface::class,
            InvalidCommandProfileException::duplicateSlot('@user-prompt', 2),
        );
    }

    #[Test]
    public function exceptionKeepsLogicErrorFamilyParent(): void
    {
        // Родитель сознательно \InvalidArgumentException: совместимость с контрактом
        // потребителей слот-логики (раннеры pi/codex исторически бросают IAE);
        // сохраняет контракты ловли и тестовые ожидания по instanceof.
        self::assertInstanceOf(
            InvalidArgumentException::class,
            InvalidCommandProfileException::duplicateSlot('@user-prompt', 2),
        );
    }

    #[Test]
    public function voThrowsModuleException(): void
    {
        $this->expectException(InvalidCommandProfileException::class);
        $this->expectExceptionMessage('Command profile must contain the @user-prompt slot at most once, got 2 occurrences.');

        $profile = new CommandProfileVo(['pi', '@user-prompt', '-c', 'prompt=@user-prompt']);
        $profile->resolveSlots(
            new CommandProfileSlotValuesVo(userPrompt: 'prompt'),
            SlotResolvePolicyEnum::softPreservingLiterals,
        );
    }
}
