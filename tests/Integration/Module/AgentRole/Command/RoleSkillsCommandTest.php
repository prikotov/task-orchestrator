<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Module\AgentRole\Command;

use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use TaskOrchestrator\Common\Module\AgentRole\Application\UseCase\Query\ResolveRoleSkills\ResolveRoleSkillsResultDto;
use TaskOrchestrator\Console\Module\AgentRole\Command\RoleSkillsCommand;
use TaskOrchestrator\Tests\Double\Component\BusTestFactory;

#[CoversClass(RoleSkillsCommand::class)]
final class RoleSkillsCommandTest extends TestCase
{
    #[Test]
    public function jsonRenderingFailureThrowsInvalidArgumentException(): void
    {
        // Близнец L4 (TASK-techdebt-console-render-exceptions): внутренний инвариант
        // Presentation — голый \InvalidArgumentException без подкласса и без
        // интерфейса (exception.md, console-command.md). Штатные данные роли —
        // валидный UTF-8, поэтому ветка кодирования вызывается напрямую через
        // reflection с невалидным UTF-8 в имени роли.
        $command = new RoleSkillsCommand(BusTestFactory::queryBus());
        $result = new ResolveRoleSkillsResultDto(
            [],
            '',
            "role\xB1\x1Cbroken",
            'docs/agents/roles/role.ru.md',
        );

        $renderJson = new ReflectionMethod($command, 'renderJson');

        try {
            $renderJson->invoke($command, $result);
            self::fail('Expected InvalidArgumentException on JSON encoding failure.');
        } catch (\InvalidArgumentException $e) {
            // Строгий замок: подкласс не должен проходить (инвариант L4).
            self::assertSame(\InvalidArgumentException::class, $e::class);
            self::assertSame('Failed to render JSON output.', $e->getMessage());
            self::assertInstanceOf(JsonException::class, $e->getPrevious());
            // Данные роли не просачиваются в сообщение исключения.
            self::assertStringNotContainsString("role\xB1\x1Cbroken", $e->getMessage());
        }
    }
}
