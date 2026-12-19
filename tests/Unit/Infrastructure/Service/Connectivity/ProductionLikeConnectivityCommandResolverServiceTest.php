<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Infrastructure\Service\Connectivity;

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Component\QueryBus\QueryBusComponentInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotsQuery;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotsQueryHandler;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\ConnectivityResolvedCommandVo;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\ConnectivityRoleTargetVo;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Exception\ConnectivityCommandProfileException;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Service\Connectivity\ProductionLikeConnectivityCommandResolverService;
use TaskOrchestrator\Common\Module\ChainDefinition\Integration\Service\AgentRunner\CommandSlotResolverService;

#[CoversClass(ProductionLikeConnectivityCommandResolverService::class)]
#[CoversClass(ConnectivityResolvedCommandVo::class)]
#[CoversClass(ConnectivityRoleTargetVo::class)]
final class ProductionLikeConnectivityCommandResolverServiceTest extends TestCase
{
    private ProductionLikeConnectivityCommandResolverService $resolver;

    #[Override]
    protected function setUp(): void
    {
        // Реальная цепочка слот-контракта: резолвер → порт (CommandSlotResolverInterface)
        // → Integration ACL → QueryBus → Application API модуля AgentRunner
        // (ResolveSlotsQueryHandler) → доменный компонент.
        $queryBus = new class ([
            ResolveSlotsQuery::class => new ResolveSlotsQueryHandler(),
        ]) implements QueryBusComponentInterface {
            /**
             * @param array<class-string, object> $handlers
             */
            public function __construct(
                private array $handlers,
            ) {
            }

            #[Override]
            public function query(object $query): mixed
            {
                $handler = $this->handlers[$query::class] ?? null;
                if ($handler === null) {
                    throw new RuntimeException(sprintf('No Query Handler registered for query %s.', $query::class));
                }

                return $handler($query);
            }
        };

        $this->resolver = new ProductionLikeConnectivityCommandResolverService(
            new CommandSlotResolverService($queryBus),
        );
    }

    #[Test]
    public function resolvesPiStylePlaceholdersWithTempFilesAndUserPromptArgv(): void
    {
        $resolved = $this->resolver->resolve(new ConnectivityRoleTargetVo(
            roleName: 'backend_developer_tony',
            command: ['pi', '--system-prompt', '@system-prompt', '--append-system-prompt', '@append-system-prompt'],
        ));

        try {
            $command = $resolved->getCommand();

            self::assertNotContains('@system-prompt', $command);
            self::assertNotContains('@append-system-prompt', $command);
            self::assertSame(ProductionLikeConnectivityCommandResolverService::USER_PROMPT, $command[array_key_last($command)]);

            $systemIndex = array_search('--system-prompt', $command, true);
            self::assertIsInt($systemIndex);
            $systemPromptPath = $command[$systemIndex + 1];
            self::assertFileExists($systemPromptPath);
            self::assertStringContainsString('Reply exactly: ok', (string) file_get_contents($systemPromptPath));

            $appendIndex = array_search('--append-system-prompt', $command, true);
            self::assertIsInt($appendIndex);
            $appendPromptPath = $command[$appendIndex + 1];
            self::assertFileExists($appendPromptPath);
            self::assertStringContainsString('Answer exactly: ok', (string) file_get_contents($appendPromptPath));
        } finally {
            $paths = $resolved->getCleanupPaths();
            $this->resolver->cleanup($resolved);
        }

        foreach ($paths as $path) {
            self::assertFileDoesNotExist($path);
        }
    }

    #[Test]
    public function resolvesCodexAppendPlaceholderAsInlineTomlContent(): void
    {
        $resolved = $this->resolver->resolve(new ConnectivityRoleTargetVo(
            roleName: 'system_architect_gandalf',
            command: [
                'codex',
                'exec',
                '-c',
                'model_instructions_file="@system-prompt"',
                '-c',
                'developer_instructions="@append-system-prompt"',
            ],
        ));

        try {
            $command = $resolved->getCommand();

            self::assertSame(ProductionLikeConnectivityCommandResolverService::USER_PROMPT, $command[array_key_last($command)]);
            self::assertStringNotContainsString('@system-prompt', implode(' ', $command));
            self::assertStringNotContainsString('@append-system-prompt', implode(' ', $command));

            $modelConfig = $command[3];
            self::assertMatchesRegularExpression('/^model_instructions_file="(?P<path>.+)"$/', $modelConfig);
            $systemPromptPath = substr($modelConfig, strlen('model_instructions_file="'), -1);
            self::assertFileExists($systemPromptPath);

            self::assertSame(
                'developer_instructions="Connectivity check only. Answer exactly: ok"',
                $command[5],
            );
            self::assertSame([$systemPromptPath], $resolved->getCleanupPaths());
        } finally {
            $paths = $resolved->getCleanupPaths();
            $this->resolver->cleanup($resolved);
        }

        foreach ($paths as $path) {
            self::assertFileDoesNotExist($path);
        }
    }

    #[Test]
    public function substitutesUserPromptSlotInsteadOfAppending(): void
    {
        // Слот-контракт профилей: слот @user-prompt подменяется тестовым промптом
        // на своей позиции; дублирующий append в конец не выполняется.
        $resolved = $this->resolver->resolve(new ConnectivityRoleTargetVo(
            roleName: 'qa_backend_house',
            command: ['pi', '--mode', 'json', '-p', '@user-prompt', '--model', 'glm-5.3'],
        ));

        try {
            $command = $resolved->getCommand();

            self::assertNotContains('@user-prompt', $command);
            self::assertSame(ProductionLikeConnectivityCommandResolverService::USER_PROMPT, $command[4], 'prompt occupies the slot position');
            self::assertSame('glm-5.3', $command[6], 'no trailing duplicate prompt after profile args');
            self::assertCount(7, $command);
            self::assertSame([], $resolved->getCleanupPaths(), 'user prompt slot needs no temp files');
        } finally {
            $this->resolver->cleanup($resolved);
        }
    }

    #[Test]
    public function rejectsDuplicateUserPromptSlotLikeRealConsumers(): void
    {
        // Дубль @user-prompt (в разных элементах и дважды в одном) реальные
        // потребители отклоняют fail-fast до запуска (PiAgentRunnerService,
        // watch-subagent.sh); validate:connectivity не должен одобрять профиль,
        // который молча не запустится (ложное зелёное хуже отсутствия проверки).
        // Fail-fast происходит до создания temp-файлов — cleanup не требуется.
        $this->expectException(ConnectivityCommandProfileException::class);
        $this->expectExceptionMessage('@user-prompt');
        $this->expectExceptionMessage('2 times');

        $this->resolver->resolve(new ConnectivityRoleTargetVo(
            roleName: 'backend_developer_tony',
            command: ['pi', '--mode', 'json', '-p', '@user-prompt', '-c', 'prompt=@user-prompt'],
        ));
    }
}
