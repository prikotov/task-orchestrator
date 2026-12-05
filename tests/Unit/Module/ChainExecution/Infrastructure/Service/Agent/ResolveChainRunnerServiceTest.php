<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\ChainExecution\Infrastructure\Service\Agent;

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Component\QueryBus\QueryBusComponentInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotsQuery;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotsQueryHandler;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Agent\RunAgentServiceInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Chain\Shared\PromptFormatterInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ChainRunRequestVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ChainRunResultVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionFallbackConfigVo;
use TaskOrchestrator\Common\Module\ChainExecution\Infrastructure\Service\Agent\ResolveChainRunnerService;
use TaskOrchestrator\Common\Module\ChainExecution\Integration\Service\Prompt\FormatPromptService;

/**
 * Тест резолва fallback runner'а: доставка значения системного промпта в
 * fallback-команду идёт через семантический порт
 * (FormatPromptServiceInterface::deliverSystemPrompt) и Application API модуля
 * AgentRunner (ResolveSlotsQuery). Путь ResolveChainRunnerService →
 * FormatPromptService → QueryBus → Handler → доменный компонент — целиком реальный;
 * маркер слота и флаг доставки — знание модуля AgentRunner: литерал слота в
 * команде/результате не возникает вне слота.
 */
#[CoversClass(ResolveChainRunnerService::class)]
#[CoversClass(FormatPromptService::class)]
final class ResolveChainRunnerServiceTest extends TestCase
{
    /**
     * Публичное поле записи: анонимный класс-стаб пишет в него из своего scope
     * (доступ к private владельца из анонимного класса в PHP запрещён).
     */
    public ?ChainRunRequestVo $runRequest = null;

    private ResolveChainRunnerService $service;

    #[Override]
    protected function setUp(): void
    {
        $this->runRequest = null;

        // Записывающий стаб агента: фиксирует финальный запрос fallback-запуска.
        $runAgent = new class ($this) implements RunAgentServiceInterface {
            public function __construct(
                private ResolveChainRunnerServiceTest $testCase,
            ) {
            }

            #[Override]
            public function run(ChainRunRequestVo $request, mixed $retryPolicy = null): ChainRunResultVo
            {
                $this->testCase->runRequest = $request;

                return ChainRunResultVo::createSuccess('fallback output');
            }
        };

        // FormatPromptService: inner-форматтер для доставки не используется —
        // стаб; QueryBus — PSR-11 локатор с реальным Query Handler модуля AgentRunner.
        $formatter = new FormatPromptService(
            new class () implements PromptFormatterInterface {
                public function buildStaticContext(string $role, string $previousOutput, string $task): string
                {
                    return '';
                }

                public function buildFacilitatorContext(
                    string $startPrompt,
                    string $continuePrompt,
                    string $topic,
                    string $facilitatorSummary,
                    string $responseFilesList,
                ): string {
                    return '';
                }

                public function buildFinalizeContext(
                    string $finalizePrompt,
                    string $topic,
                    string $responseFilesList,
                ): string {
                    return '';
                }

                public function buildParticipantUserPrompt(
                    string $userPromptTemplate,
                    string $topic,
                    string $responseFilesList,
                    bool $hasPreviousResponses,
                    ?string $challenge,
                ): string {
                    return '';
                }

                public function buildAgentInvocation(object $request, string $userPromptFile): string
                {
                    return '';
                }

                public function buildUserPromptFileName(int $step, int $round, string $role): string
                {
                    return '';
                }
            },
            new class ([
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
                        throw new \RuntimeException(sprintf('No Query Handler registered for query %s.', $query::class));
                    }

                    return $handler($query);
                }
            },
        );

        $this->service = new ResolveChainRunnerService($runAgent, $formatter);
    }

    #[Test]
    public function fallbackAppendsSystemPromptPairWhenMarkerAbsent(): void
    {
        // Fallback-команда без маркера слота: значение доставляется парой
        // «флаг + значение» (ENSURE_DELIVERY), литерал слота не возникает.
        $result = $this->service->tryFallbackRunner(
            new ExecutionFallbackConfigVo(['pi', '--mode', 'json', '-p']),
            'backend_developer_levsha',
            'pi',
            null,
            $this->primaryRequest(runnerArgs: ['--json']),
            '/tmp/prompt.md',
        );

        self::assertNotNull($result);
        self::assertNotNull($this->runRequest);

        $fallbackCommand = $this->runRequest->getCommand();
        self::assertNotContains('@system-prompt', $fallbackCommand, 'no slot literal in fallback command');

        $flagIndex = array_search('--system-prompt', $fallbackCommand, true);
        self::assertIsInt($flagIndex, 'fallback command contains --system-prompt <path> pair');
        self::assertSame('/tmp/prompt.md', $fallbackCommand[$flagIndex + 1]);
        self::assertSame(['pi', '--mode', 'json', '-p'], array_slice($fallbackCommand, 0, 4));
    }

    #[Test]
    public function fallbackAppendsCodexFlagWhenMarkerAbsent(): void
    {
        // Флаг доставки — по runner-контракту модуля AgentRunner: codex —
        // `-c model_instructions_file="<путь>"` (таблица «тип → маркер → флаг»).
        $this->service->tryFallbackRunner(
            new ExecutionFallbackConfigVo(['codex', 'exec', '--full-auto']),
            'backend_developer_levsha',
            'pi',
            null,
            $this->primaryRequest(),
            '/tmp/prompt.md',
        );

        self::assertNotNull($this->runRequest);
        $fallbackCommand = $this->runRequest->getCommand();
        self::assertNotContains('@system-prompt', $fallbackCommand);
        self::assertSame(
            ['codex', 'exec', '--full-auto', '-c', 'model_instructions_file="/tmp/prompt.md"'],
            $fallbackCommand,
        );
    }

    #[Test]
    public function fallbackSubstitutesMarkerInPlaceWhenPresent(): void
    {
        // Маркер — элемент fallback-команды: подстановка на своей позиции,
        // пары не дописывается, литерал не остаётся.
        $result = $this->service->tryFallbackRunner(
            new ExecutionFallbackConfigVo(['pi', '--mode', 'json', '-p', '--system-prompt', '@system-prompt']),
            'backend_developer_levsha',
            'pi',
            null,
            $this->primaryRequest(),
            '/tmp/prompt.md',
        );

        self::assertNotNull($result);
        self::assertNotNull($this->runRequest);

        $fallbackCommand = $this->runRequest->getCommand();
        self::assertNotContains('@system-prompt', $fallbackCommand);
        self::assertSame(
            ['pi', '--mode', 'json', '-p', '--system-prompt', '/tmp/prompt.md'],
            $fallbackCommand,
            'marker substituted in place, no appended duplicate pair',
        );
    }

    #[Test]
    public function fallbackKeepsRunnerArgsFromPrimaryRequest(): void
    {
        // runnerArgs основного запроса прокидываются в fallback-запуск.
        $this->service->tryFallbackRunner(
            new ExecutionFallbackConfigVo(['codex', 'exec']),
            'backend_developer_levsha',
            'pi',
            null,
            $this->primaryRequest(runnerArgs: ['--json', '--quiet']),
            '/tmp/prompt.md',
        );

        self::assertNotNull($this->runRequest);
        self::assertSame(['--json', '--quiet'], $this->runRequest->getRunnerArgs());
        self::assertSame('codex', $this->runRequest->getRunnerName(), 'fallback runner name from fallback config');
        self::assertSame('backend_developer_levsha', $this->runRequest->getRole(), 'role from primary request');
    }

    #[Test]
    public function fallbackCommandStaysUntouchedWithoutPromptFile(): void
    {
        // promptFile === null: доставка не выполняется, команда fallback — как есть.
        $command = ['codex', 'exec', '--full-auto'];

        $result = $this->service->tryFallbackRunner(
            new ExecutionFallbackConfigVo($command),
            'backend_developer_levsha',
            'pi',
            null,
            $this->primaryRequest(),
            null,
        );

        self::assertNotNull($result);
        self::assertNotNull($this->runRequest);
        self::assertSame($command, $this->runRequest->getCommand());
    }

    /**
     * @param list<string> $runnerArgs
     */
    private function primaryRequest(array $runnerArgs = []): ChainRunRequestVo
    {
        return new ChainRunRequestVo(
            role: 'backend_developer_levsha',
            task: 'implement the task',
            runnerArgs: $runnerArgs,
        );
    }
}
