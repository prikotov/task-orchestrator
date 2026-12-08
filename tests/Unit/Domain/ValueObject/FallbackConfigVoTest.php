<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Domain\ValueObject;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\InvalidFallbackConfigException;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\FallbackConfigVo;

/**
 * Unit-проверка Value Object fallback-конфигурации роли
 * ({@see FallbackConfigVo}): упорядоченная цепочка команд, проекция первого
 * элемента (обратная совместимость getCommand()/getRunnerName()), legacy
 * singleton-конструктор и инварианты (проектное доменное исключение).
 */
#[CoversClass(FallbackConfigVo::class)]
final class FallbackConfigVoTest extends TestCase
{
    #[Test]
    public function storesOrderedCommandChain(): void
    {
        $vo = new FallbackConfigVo(commands: [
            ['codex', '--model', 'gpt-4o'],
            ['pi', '--mode', 'json', '-p'],
            ['kimi', '--model', 'k3.1-pro'],
        ]);

        self::assertSame([
            ['codex', '--model', 'gpt-4o'],
            ['pi', '--mode', 'json', '-p'],
            ['kimi', '--model', 'k3.1-pro'],
        ], $vo->getCommands());
    }

    #[Test]
    public function projectsFirstChainElementThroughLegacyAccessors(): void
    {
        $vo = new FallbackConfigVo(commands: [
            ['codex', '--model', 'gpt-4o'],
            ['pi', '--mode', 'json'],
        ]);

        // Проекция первого элемента: полный обход списка PHP-исполнителем —
        // отдельная задача (TASK-feat-runner-provider-fallback).
        self::assertSame(['codex', '--model', 'gpt-4o'], $vo->getCommand());
        self::assertSame('codex', $vo->getRunnerName());
    }

    #[Test]
    public function legacyCommandArgumentBecomesSingletonChain(): void
    {
        $vo = new FallbackConfigVo(command: ['codex', '--model', 'gpt-4o', '--full-auto']);

        self::assertSame([['codex', '--model', 'gpt-4o', '--full-auto']], $vo->getCommands());
        self::assertSame(['codex', '--model', 'gpt-4o', '--full-auto'], $vo->getCommand());
        self::assertSame('codex', $vo->getRunnerName());
    }

    #[Test]
    public function emptyConfigRepresentsMissingFallback(): void
    {
        $vo = new FallbackConfigVo();

        self::assertSame([], $vo->getCommands());
        self::assertSame([], $vo->getCommand());
        self::assertNull($vo->getRunnerName());
    }

    #[Test]
    public function normalizesDictionaryKeysToListNumbering(): void
    {
        $vo = new FallbackConfigVo(commands: [
            5 => ['codex'],
            9 => ['pi', '-p'],
        ]);

        self::assertSame([['codex'], ['pi', '-p']], $vo->getCommands());
    }

    #[Test]
    public function throwsDomainExceptionWhenCommandsAndLegacyCommandConflict(): void
    {
        $this->expectException(InvalidFallbackConfigException::class);
        $this->expectExceptionMessage('pass either "commands" (ordered chain) or legacy "command" (single reserve), not both');

        new FallbackConfigVo(commands: [['codex']], command: ['pi']);
    }

    #[Test]
    public function throwsDomainExceptionOnEmptyChainCommand(): void
    {
        $this->expectException(InvalidFallbackConfigException::class);
        $this->expectExceptionMessage('Fallback command #1 must not be empty');

        new FallbackConfigVo(commands: [
            ['codex'],
            [],
        ]);
    }

    #[Test]
    public function throwsDomainExceptionOnNonListChainElement(): void
    {
        $this->expectException(InvalidFallbackConfigException::class);
        $this->expectExceptionMessage('Fallback command #0 must be a list of command arguments, string given');

        new FallbackConfigVo(commands: ['codex']);
    }

    #[Test]
    public function throwsDomainExceptionOnNonStringCommandArgument(): void
    {
        $this->expectException(InvalidFallbackConfigException::class);
        $this->expectExceptionMessage('Fallback command #0 contains a non-string argument at position 2 (int given)');

        new FallbackConfigVo(commands: [
            ['codex', '--max-session-turns', 1],
        ]);
    }
}
