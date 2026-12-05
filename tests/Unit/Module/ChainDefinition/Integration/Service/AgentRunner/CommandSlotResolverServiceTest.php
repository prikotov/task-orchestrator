<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\ChainDefinition\Integration\Service\AgentRunner;

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Component\QueryBus\QueryBusComponentInterface;
use TaskOrchestrator\Common\Component\QueryBus\QueryBusException;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotsQuery;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotsQueryHandler;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\CommandSlotResolutionFailedException;
use TaskOrchestrator\Common\Module\ChainDefinition\Integration\Service\AgentRunner\CommandSlotResolverService;

/**
 * Тест Integration ACL модуля ChainDefinition: порт CommandSlotResolverInterface
 * реализуется через Application API модуля AgentRunner (ResolveSlotsQuery) —
 * контракт только DTO, доменные исключения AgentRunner транслируются в
 * доменное исключение своего модуля с сохранением деталей.
 */
#[CoversClass(CommandSlotResolverService::class)]
final class CommandSlotResolverServiceTest extends TestCase
{
    private QueryBusComponentInterface $queryBus;

    private CommandSlotResolverService $acl;

    #[Override]
    protected function setUp(): void
    {
        // PSR-11 локатор с реальным Query Handler модуля AgentRunner:
        // путь ACL → QueryBus → Handler → доменный компонент — целиком реальный.
        $this->queryBus = new class ([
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
                    throw new QueryBusException(sprintf('No Query Handler registered for query %s.', $query::class));
                }

                return $handler($query);
            }
        };

        $this->acl = new CommandSlotResolverService($this->queryBus);
    }

    #[Test]
    public function resolvesSlotsAndMapsResultToOwnVo(): void
    {
        $resolution = $this->acl->resolveSlots(
            ['pi', '--system-prompt', '@system-prompt', '@user-prompt'],
            'pi',
            '/tmp/base.md',
            null,
            '[Задача]: task',
        );

        self::assertSame(
            ['pi', '--system-prompt', '/tmp/base.md', '[Задача]: task'],
            $resolution->getCommand(),
        );
        self::assertTrue($resolution->hasSystemPromptSlot());
        self::assertFalse($resolution->hasAppendSystemPromptSlot());
        self::assertTrue($resolution->hasUserPromptSlot());
    }

    #[Test]
    public function passesNullValuesThrough(): void
    {
        // Слоты без значения проходят сквозь (downstream-раннер) — контракт ACL
        // прозрачен для null.
        $command = ['pi', '--mode', 'json', '@user-prompt'];

        $resolution = $this->acl->resolveSlots($command, 'pi', null, null, null);

        self::assertSame($command, $resolution->getCommand());
        self::assertTrue($resolution->hasUserPromptSlot());
    }

    #[Test]
    public function translatesForeignApplicationExceptionIntoOwnDomainException(): void
    {
        // Доменные исключения AgentRunner границу модуля не пересекают:
        // трансляция в CommandSlotResolutionFailedException с деталями
        // (имя слота, число вхождений) и previous.
        try {
            $this->acl->resolveSlots(
                ['pi', '@user-prompt', '--x=@user-prompt'],
                'pi',
                null,
                null,
                'prompt',
            );
            self::fail('duplicate slot must fail');
        } catch (CommandSlotResolutionFailedException $e) {
            self::assertSame('@user-prompt', $e->slotName);
            self::assertSame(2, $e->occurrenceCount);
            self::assertNotNull($e->getPrevious(), 'foreign application exception chained as previous');
        }
    }
}
