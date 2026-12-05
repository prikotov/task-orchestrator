<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\AgentRunner\Domain\ValueObject;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AppendPromptSlotValueVo;

#[CoversClass(AppendPromptSlotValueVo::class)]
final class AppendPromptSlotValueVoTest extends TestCase
{
    // ──── Стратегия «путь» ──────────────────────────────────────────────

    #[Test]
    public function createFilePathKeepsPathVerbatim(): void
    {
        $vo = AppendPromptSlotValueVo::createFilePath('/tmp/role.md');

        self::assertSame('/tmp/role.md', $vo->getValue());
    }

    // ──── Стратегия «TOML-экранированное содержимое» ────────────────────

    #[Test]
    public function createTomlEscapedContentEscapesBackslash(): void
    {
        $vo = AppendPromptSlotValueVo::createTomlEscapedContent('a\\b');

        self::assertSame('a\\\\b', $vo->getValue());
    }

    #[Test]
    public function createTomlEscapedContentEscapesDoubleQuote(): void
    {
        $vo = AppendPromptSlotValueVo::createTomlEscapedContent('He said "hello"');

        self::assertSame('He said \\"hello\\"', $vo->getValue());
    }

    #[Test]
    public function createTomlEscapedContentEscapesNewlineTabAndCarriageReturn(): void
    {
        $vo = AppendPromptSlotValueVo::createTomlEscapedContent("line1\nline2\tend\r");

        self::assertSame('line1\\nline2\\tend\\r', $vo->getValue());
    }

    #[Test]
    public function createTomlEscapedContentKeepsPlainTextVerbatim(): void
    {
        $vo = AppendPromptSlotValueVo::createTomlEscapedContent('# Contract role');

        self::assertSame('# Contract role', $vo->getValue());
    }

    #[Test]
    public function createTomlEscapedContentDoesNotTrim(): void
    {
        // Экранирование не тримминг: обрезка содержимого — ответственность
        // источника (readFileOrValue читает файл с trim), единая реализация
        // экранирования должна сохранять значения дословно.
        $vo = AppendPromptSlotValueVo::createTomlEscapedContent("  padded  \n");

        self::assertSame('  padded  \\n', $vo->getValue());
    }

    #[Test]
    public function createTomlEscapedContentEscapesCompositeValue(): void
    {
        // Комбинированный кейс: все спецсимволы в одном значении, порядок
        // замен не порождает двойного экранирования.
        $vo = AppendPromptSlotValueVo::createTomlEscapedContent('quote " backslash \ newline \n mixed');

        self::assertSame('quote \\" backslash \\\\ newline \\\\n mixed', $vo->getValue());
    }
}
