<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Integration\Service\AgentRunner;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Command\RunAgent\RunAgentResultDto;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionRetryPolicyVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ChainRunRequestVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ChainRunResultVo;
use TaskOrchestrator\Common\Module\ChainExecution\Integration\Service\AgentRunner\AgentDtoMapper;

#[CoversClass(AgentDtoMapper::class)]
final class AgentDtoMapperTest extends TestCase
{
    private AgentDtoMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new AgentDtoMapper();
    }

    // ──── mapToRunAgentCommand ──────────────────────────────────────────

    #[Test]
    public function mapToRunAgentCommandMapsAllFields(): void
    {
        $vo = new ChainRunRequestVo(
            role: 'analyst',
            task: 'Analyze data',
            systemPrompt: 'Be precise',
            previousContext: 'ctx-123',
            model: 'gpt-4',
            tools: 'toolset-a',
            workingDir: '/tmp/work',
            timeout: 600,
            maxContextLength: 80000,
            command: ['run', '--verbose'],
            runnerArgs: ['--append-system-prompt', '/path/to/prompt.md'],
            runnerName: 'pi',
        );

        $result = $this->mapper->mapToRunAgentCommand($vo);

        self::assertSame('pi', $result->runnerName);
        self::assertSame('analyst', $result->role);
        self::assertSame('Analyze data', $result->task);
        self::assertSame('Be precise', $result->systemPrompt);
        self::assertSame('ctx-123', $result->previousContext);
        self::assertSame('gpt-4', $result->model);
        self::assertSame('toolset-a', $result->tools);
        self::assertSame('/tmp/work', $result->workingDir);
        self::assertSame(600, $result->timeout);
        self::assertSame(80000, $result->maxContextLength);
        self::assertSame(['run', '--verbose'], $result->command);
        self::assertSame(['--append-system-prompt', '/path/to/prompt.md'], $result->runnerArgs);
        self::assertFalse($result->noContextFiles);
        self::assertNull($result->retryMaxRetries);
    }

    #[Test]
    public function mapToRunAgentCommandWithMinimalFields(): void
    {
        $vo = new ChainRunRequestVo(role: 'dev', task: 'Fix bug', runnerName: 'codex');

        $result = $this->mapper->mapToRunAgentCommand($vo);

        self::assertSame('codex', $result->runnerName);
        self::assertSame('dev', $result->role);
        self::assertSame('Fix bug', $result->task);
        self::assertNull($result->systemPrompt);
        self::assertNull($result->previousContext);
        self::assertNull($result->model);
        self::assertNull($result->tools);
        self::assertNull($result->workingDir);
        self::assertSame(300, $result->timeout);
        self::assertSame(50000, $result->maxContextLength);
        self::assertSame([], $result->command);
        self::assertSame([], $result->runnerArgs);
        self::assertFalse($result->noContextFiles);
        self::assertNull($result->retryMaxRetries);
    }

    #[Test]
    public function mapToRunAgentCommandDefaultsRunnerNameToEmptyWhenNull(): void
    {
        $vo = new ChainRunRequestVo(role: 'dev', task: 'Fix bug');

        $result = $this->mapper->mapToRunAgentCommand($vo);

        self::assertSame('', $result->runnerName);
    }

    #[Test]
    public function mapToRunAgentCommandResolvesRunnerNameByBasenameFromAbsoluteCommandPath(): void
    {
        // Ветка «command непуст + runnerName null» (dynamic-цикл):
        // DynamicLoopRunRequestVo всегда несёт runnerName = null, имя раннера
        // выводится из command[0]. Профиль с абсолютным путём резолвится
        // в реестре по короткому имени (basename), а не по сырому пути (A-T-3).
        $vo = new ChainRunRequestVo(
            role: 'dev',
            task: 'Fix bug',
            command: ['/usr/local/bin/pi', '--mode', 'json'],
        );

        $result = $this->mapper->mapToRunAgentCommand($vo);

        self::assertSame('pi', $result->runnerName);
        // Команда сохраняется дословно: basename — только имя в реестре,
        // исполняется абсолютный путь.
        self::assertSame(['/usr/local/bin/pi', '--mode', 'json'], $result->command);
    }

    #[Test]
    public function mapToRunAgentCommandWithEnabledRetryPolicy(): void
    {
        $vo = new ChainRunRequestVo(role: 'dev', task: 'Write code', runnerName: 'pi');
        $retryPolicy = new ExecutionRetryPolicyVo(
            maxRetries: 5,
            initialDelayMs: 500,
            maxDelayMs: 60000,
            multiplier: 3.0,
        );

        $result = $this->mapper->mapToRunAgentCommand($vo, $retryPolicy);

        self::assertSame(5, $result->retryMaxRetries);
        self::assertSame(500, $result->retryInitialDelayMs);
        self::assertSame(60000, $result->retryMaxDelayMs);
        self::assertSame(3.0, $result->retryMultiplier);
    }

    #[Test]
    public function mapToRunAgentCommandWithDisabledRetryPolicy(): void
    {
        $vo = new ChainRunRequestVo(role: 'dev', task: 'Write code', runnerName: 'pi');
        $retryPolicy = ExecutionRetryPolicyVo::createDisabled();

        $result = $this->mapper->mapToRunAgentCommand($vo, $retryPolicy);

        self::assertNull($result->retryMaxRetries);
    }

    #[Test]
    public function mapToRunAgentCommandWithNoContextFilesTrue(): void
    {
        $vo = new ChainRunRequestVo(
            role: 'writer',
            task: 'Generate text',
            runnerName: 'pi',
            noContextFiles: true,
        );

        $result = $this->mapper->mapToRunAgentCommand($vo);

        self::assertTrue($result->noContextFiles);
    }

    #[Test]
    public function mapToRunAgentCommandWithNullRetryPolicy(): void
    {
        $vo = new ChainRunRequestVo(role: 'dev', task: 'Write code', runnerName: 'pi');

        $result = $this->mapper->mapToRunAgentCommand($vo, null);

        self::assertNull($result->retryMaxRetries);
    }

    // ──── mapFromRunAgentResultDto (success) ───────────────────────────

    #[Test]
    public function mapFromRunAgentResultDtoMapsSuccessResult(): void
    {
        $dto = new RunAgentResultDto(
            outputText: 'Hello world',
            inputTokens: 100,
            outputTokens: 50,
            cacheReadTokens: 10,
            cacheWriteTokens: 5,
            cost: 0.025,
            exitCode: 0,
            model: 'gpt-4',
            provider: 'openai',
            turns: 3,
            isError: false,
            errorMessage: null,
        );

        $result = $this->mapper->mapFromRunAgentResultDto($dto);

        self::assertInstanceOf(ChainRunResultVo::class, $result);
        self::assertFalse($result->isError());
        self::assertSame('Hello world', $result->getOutputText());
        self::assertSame(100, $result->getInputTokens());
        self::assertSame(50, $result->getOutputTokens());
        self::assertSame(10, $result->getCacheReadTokens());
        self::assertSame(5, $result->getCacheWriteTokens());
        self::assertSame(0.025, $result->getCost());
        self::assertSame('gpt-4', $result->getModel());
        self::assertSame('openai', $result->getProvider());
        self::assertSame(3, $result->getTurns());
        self::assertSame(0, $result->getExitCode());
        self::assertNull($result->getErrorMessage());
    }

    #[Test]
    public function mapFromRunAgentResultDtoMapsErrorResult(): void
    {
        $dto = new RunAgentResultDto(
            outputText: '',
            inputTokens: 0,
            outputTokens: 0,
            cacheReadTokens: 0,
            cacheWriteTokens: 0,
            cost: 0.0,
            exitCode: 429,
            model: null,
            provider: null,
            turns: 0,
            isError: true,
            errorMessage: 'Rate limit exceeded',
        );

        $result = $this->mapper->mapFromRunAgentResultDto($dto);

        self::assertInstanceOf(ChainRunResultVo::class, $result);
        self::assertTrue($result->isError());
        self::assertSame('', $result->getOutputText());
        self::assertSame('Rate limit exceeded', $result->getErrorMessage());
        self::assertSame(429, $result->getExitCode());
        self::assertSame(0, $result->getInputTokens());
        self::assertSame(0, $result->getOutputTokens());
        self::assertSame(0.0, $result->getCost());
        self::assertNull($result->getModel());
        self::assertSame(0, $result->getTurns());
    }

    #[Test]
    public function mapFromRunAgentResultDtoMapsTimedOutFromDto(): void
    {
        $dto = new RunAgentResultDto(
            outputText: '',
            inputTokens: 0,
            outputTokens: 0,
            cacheReadTokens: 0,
            cacheWriteTokens: 0,
            cost: 0.0,
            exitCode: 1,
            model: null,
            provider: null,
            turns: 0,
            isError: true,
            errorMessage: 'Agent timed out after 30 seconds.',
            timedOut: true,
        );

        $result = $this->mapper->mapFromRunAgentResultDto($dto);

        self::assertTrue($result->isError());
        self::assertTrue($result->isTimedOut());
        self::assertSame('Agent timed out after 30 seconds.', $result->getErrorMessage());
    }

    #[Test]
    public function mapFromRunAgentResultDtoSuccessHasTimedOutFalse(): void
    {
        $dto = new RunAgentResultDto(
            outputText: 'OK',
            inputTokens: 10,
            outputTokens: 5,
            cacheReadTokens: 0,
            cacheWriteTokens: 0,
            cost: 0.01,
            exitCode: 0,
            model: 'gpt-4',
            provider: 'openai',
            turns: 1,
            isError: false,
            errorMessage: null,
        );

        $result = $this->mapper->mapFromRunAgentResultDto($dto);

        self::assertFalse($result->isError());
        self::assertFalse($result->isTimedOut());
    }
}
