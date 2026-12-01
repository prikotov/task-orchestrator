<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Module\DynamicLoop\Integration\Service\ChainExecution;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Component\QueryBus\QueryBusComponentInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Command\RunAgent\RunAgentCommandHandler;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Service\AgentRunnerInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Service\AgentRunnerRegistryService;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Service\RetryableRunnerFactoryInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentResultVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentRunRequestVo;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Query\Agent\RunAgent\RunAgentQueryHandler;
use TaskOrchestrator\Common\Module\ChainExecution\Integration\Service\AgentRunner\AgentDtoMapper;
use TaskOrchestrator\Common\Module\ChainExecution\Integration\Service\AgentRunner\RunAgentService;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\Service\Dynamic\FacilitatorResponseParserInterface;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\Service\Session\DynamicLoopSessionWriterInterface;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\Service\Shared\DynamicLoopPromptFormatterInterface;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\DynamicLoopTurnResultVo;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\FacilitatorResponseVo;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\FacilitatorRunContextVo;
use TaskOrchestrator\Common\Module\DynamicLoop\Integration\Service\ChainExecution\RunDynamicLoopAgentService;
use TaskOrchestrator\Tests\Double\Component\BusTestFactory;

/**
 * Интеграционный тест A-CR-1 (архитектурное ревью Локи): профиль с абсолютным
 * путём раннера в dynamic-цикле резолвится в реестр раннеров.
 *
 * DynamicLoop строит запрос без runnerName (RunDynamicLoopAgentService создаёт
 * DynamicLoopRunRequestVo с runnerName = null) — имя раннера выводится mapper'ом
 * (AgentDtoMapper) из command[0] через basename. Без basename реестр получил бы
 * сырой путь '/usr/local/bin/pi' и бросил RunnerNotFoundException.
 *
 * Проверяется реальный путь целиком: RunDynamicLoopAgentService → RunAgentQueryHandler
 * → RunAgentService → AgentDtoMapper → CommandBus → RunAgentCommandHandler (AgentRunner
 * Application) → реальный AgentRunnerRegistryService. Подмен на этом пути нет:
 * стабы — только раннеры в реестре (фиксируют запрос, процесс не запускается)
 * и периферия dynamic-цикла (запись сессии, парсер ответа, форматтер промптов).
 */
#[Group('integration')]
#[CoversClass(RunDynamicLoopAgentService::class)]
#[CoversClass(AgentDtoMapper::class)]
final class RunDynamicLoopAgentServiceProfileIntegrationTest extends TestCase
{
    /** Профиль роли с абсолютным путём раннера (как в bash-контракте). */
    private const array ABSOLUTE_PI_PROFILE = ['/usr/local/bin/pi', '--mode', 'json', '-p'];

    #[Test]
    public function dynamicLoopResolvesAbsoluteRunnerPathInRegistryByBasename(): void
    {
        $piRequests = [];
        $codexRequests = [];

        // Реестр: 'codex' стоит первым — если mapper потеряет имя (runnerName ''),
        // сработает getDefault() и вызов уйдёт в codex; 'pi' достижим только
        // по имени, отрезолвенному через basename.
        $registry = new AgentRunnerRegistryService([
            $this->createRecordingRunner('codex', $codexRequests),
            $this->createRecordingRunner('pi', $piRequests),
        ]);
        $runnerHandler = new RunAgentCommandHandler(
            $registry,
            $this->createStub(RetryableRunnerFactoryInterface::class),
        );

        // Реальный ACL-путь ChainExecution → AgentRunner (Integration + Application).
        $agentRunner = new RunAgentQueryHandler(new RunAgentService(
            BusTestFactory::commandBus($runnerHandler),
            new AgentDtoMapper(),
        ));

        $service = new RunDynamicLoopAgentService(
            $agentRunner,
            $this->createSessionWriter(),
            $this->createResponseParser(),
            $this->createStub(QueryBusComponentInterface::class),
            $this->createFormatter(),
        );

        $context = new FacilitatorRunContextVo(
            brainstormSystemPrompt: 'brainstorm-system-prompt',
            facilitatorAppendPrompt: 'facilitator-append-prompt',
            facilitatorStartPrompt: 'facilitator-start-prompt',
            facilitatorContinuePrompt: 'facilitator-continue-prompt',
            workingDir: null,
            facilitatorSummary: 'facilitator-summary',
            responseFilesList: '',
            timeout: 60,
            command: self::ABSOLUTE_PI_PROFILE,
        );

        [$turnResult] = $service->runFacilitator(1, 1, 'facilitator', 'integration topic', $context);

        // Резолв по basename: вызван раннер 'pi', не дефолтный 'codex';
        // сам факт отсутствия исключения — нет RunnerNotFoundException('/usr/local/bin/pi').
        self::assertInstanceOf(DynamicLoopTurnResultVo::class, $turnResult);
        self::assertFalse($turnResult->getAgentResult()->isError());
        self::assertSame('integration stub', $turnResult->getAgentResult()->getOutputText());
        self::assertSame([], $codexRequests, 'имя раннера не должно быть пустым (getDefault)');
        self::assertCount(1, $piRequests);

        // Команда исполняется дословно: basename — только имя в реестре.
        self::assertSame(self::ABSOLUTE_PI_PROFILE, $piRequests[0]->getCommand());
        self::assertSame('facilitator', $piRequests[0]->getRole());
        self::assertSame('integration topic', $piRequests[0]->getTask());
    }

    // ──── Стабы периферии dynamic-цикла ────────────────────────────────

    /**
     * Стаб раннера в реестре: фиксирует полученные запросы, процесс не запускается.
     *
     * @param list<AgentRunRequestVo> $received
     */
    private function createRecordingRunner(string $name, array &$received): AgentRunnerInterface
    {
        $runner = $this->createStub(AgentRunnerInterface::class);
        $runner->method('getName')->willReturn($name);
        $runner->method('isAvailable')->willReturn(true);
        $runner->method('run')->willReturnCallback(
            static function (AgentRunRequestVo $request) use (&$received): AgentResultVo {
                $received[] = $request;

                return AgentResultVo::createSuccess(outputText: 'integration stub');
            },
        );

        return $runner;
    }

    /**
     * Стаб записи сессии: путь prompt-файла детерминированный.
     */
    private function createSessionWriter(): DynamicLoopSessionWriterInterface
    {
        $writer = $this->createStub(DynamicLoopSessionWriterInterface::class);
        $writer->method('writePromptFile')->willReturnCallback(
            static fn (int $step, int $round, string $role, string $content, string $suffix): string =>
                sprintf('/session/%d_%d_%s%s', $step, $round, $role, $suffix),
        );

        return $writer;
    }

    /**
     * Стаб парсинга ответа фасилитатора: JSON в ответе раннера не требуется.
     */
    private function createResponseParser(): FacilitatorResponseParserInterface
    {
        $parser = $this->createStub(FacilitatorResponseParserInterface::class);
        $parser->method('parse')->willReturn(FacilitatorResponseVo::createNextRole('participant'));

        return $parser;
    }

    /**
     * Стаб форматтера промптов: контент не влияет на резолв раннера в реестре.
     */
    private function createFormatter(): DynamicLoopPromptFormatterInterface
    {
        $formatter = $this->createStub(DynamicLoopPromptFormatterInterface::class);
        $formatter->method('buildFacilitatorContext')->willReturn('formatted-facilitator-context');
        $formatter->method('buildAgentInvocation')->willReturn('invocation-command');
        $formatter->method('buildUserPromptFileName')->willReturnCallback(
            static fn (int $step, int $round, string $role): string =>
                sprintf('prompts/%d_%d_%s.md', $step, $round, $role),
        );

        return $formatter;
    }
}
