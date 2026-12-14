<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Application\UseCase\Command\RunAgent;

use InvalidArgumentException;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\RunAgent\RunAgentCommand;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\RunAgent\RunAgentCommandHandler;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Agent\RunAgentServiceInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\ChainDefinition\RoleProfileProviderInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Prompt\PromptProviderInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ChainRunRequestVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ChainRunResultVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionRoleConfigVo;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
#[CoversClass(RunAgentCommandHandler::class)]
#[CoversClass(RunAgentCommand::class)]
final class RunAgentCommandHandlerTest extends TestCase
{
    /** Командный профиль тестовой роли: pi-профиль с моделью (единый контракт профилей). */
    private const array PROFILE_COMMAND = ['pi', '--mode', 'json', '-p', '--model', 'glm-5.3-flash'];

    private RunAgentServiceInterface $agentRunner;

    private PromptProviderInterface $promptProvider;

    private RoleProfileProviderInterface $roleProfileProvider;

    private RunAgentCommandHandler $handler;

    protected function setUp(): void
    {
        $this->agentRunner = $this->createMock(RunAgentServiceInterface::class);
        $this->promptProvider = $this->createMock(PromptProviderInterface::class);
        $this->promptProvider->method('getPrompt')->willReturn('role prompt content');
        $this->promptProvider->method('getPromptFilePath')->willReturn('docs/agents/roles/team/test.ru.md');

        $this->roleProfileProvider = $this->createMock(RoleProfileProviderInterface::class);
        $this->roleProfileProvider->method('loadRoleProfile')->willReturn($this->createRoleConfig());

        $this->handler = new RunAgentCommandHandler(
            $this->agentRunner,
            $this->promptProvider,
            $this->roleProfileProvider,
        );
    }

    #[Test]
    public function invokeRunsAgentWithProfileCommand(): void
    {
        $expectedResult = ChainRunResultVo::createSuccess(
            outputText: 'Analysis complete',
            inputTokens: 100,
        );

        $this->agentRunner
            ->expects(self::once())
            ->method('run')
            ->willReturnCallback(function (ChainRunRequestVo $request) use ($expectedResult): ChainRunResultVo {
                // Контракт профилей: команда запроса = команда роли из chains.yaml.
                self::assertSame(self::PROFILE_COMMAND, $request->getCommand());
                // Раннер и системный промпт — из командного профиля роли.
                self::assertSame('pi', $request->getRunnerName());
                self::assertSame('config/prompts/subagent/base_system.md', $request->getSystemPrompt());
                self::assertSame(['--append-system-prompt', 'docs/agents/roles/team/test.ru.md'], $request->getRunnerArgs());
                self::assertSame('test', $request->getRole());

                return $expectedResult;
            });

        $result = ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'Analyze the code',
            complexity: 3,
        ));

        self::assertSame('Analysis complete', $result->outputText);
        self::assertSame(100, $result->inputTokens);
        self::assertFalse($result->isError);
    }

    #[Test]
    public function invokePassesOptionsToRequest(): void
    {
        $expectedResult = ChainRunResultVo::createSuccess(outputText: 'ok');

        $this->agentRunner
            ->expects(self::once())
            ->method('run')
            ->willReturnCallback(function (ChainRunRequestVo $request) use ($expectedResult): ChainRunResultVo {
                // model из запроса — метаданные; значение совпадает с профилем
                // (проверка согласованности), в argv не доставляется.
                self::assertSame('glm-5.3-flash', $request->getModel());
                self::assertSame('read,write', $request->getTools());
                self::assertSame('/tmp/work', $request->getWorkingDir());

                return $expectedResult;
            });

        $result = ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'task',
            model: 'glm-5.3-flash',
            tools: 'read,write',
            workingDir: '/tmp/work',
            complexity: 3,
        ));

        self::assertFalse($result->isError);
    }

    #[Test]
    public function explicitRunnerMatchingProfileIsAccepted(): void
    {
        $expectedResult = ChainRunResultVo::createSuccess(outputText: 'pi result');

        $this->agentRunner
            ->expects(self::once())
            ->method('run')
            ->willReturnCallback(function (ChainRunRequestVo $request) use ($expectedResult): ChainRunResultVo {
                self::assertSame('pi', $request->getRunnerName());

                return $expectedResult;
            });

        $result = ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'task',
            runner: 'pi',
            complexity: 3,
        ));

        self::assertSame('pi result', $result->outputText);
    }

    #[Test]
    public function profileWithAbsoluteRunnerPathResolvesBasenameRunner(): void
    {
        // Паритет с путём цепочек и watch-subagent.sh (A-T-3): имя раннера из
        // command[0] берётся как basename, чтобы профиль с абсолютным путём
        // резолвился в реестре раннеров так же, как agent:orchestrate.
        $absolutePathCommand = ['/usr/local/bin/pi', '--mode', 'json', '-p', '--model', 'glm-5.3-flash'];
        $this->roleProfileProvider = $this->createMock(RoleProfileProviderInterface::class);
        $this->roleProfileProvider->method('loadRoleProfile')->willReturn(
            new ExecutionRoleConfigVo(
                command: $absolutePathCommand,
                promptFile: 'docs/agents/roles/team/test.ru.md',
                systemPromptFile: 'config/prompts/subagent/base_system.md',
            ),
        );
        $this->handler = new RunAgentCommandHandler($this->agentRunner, $this->promptProvider, $this->roleProfileProvider);

        $this->agentRunner
            ->expects(self::once())
            ->method('run')
            ->willReturnCallback(function (ChainRunRequestVo $request) use ($absolutePathCommand): ChainRunResultVo {
                self::assertSame('pi', $request->getRunnerName());
                // Команда исполняется дословно — с абсолютным путём из профиля.
                self::assertSame($absolutePathCommand, $request->getCommand());

                return ChainRunResultVo::createSuccess(outputText: 'ok');
            });

        // --runner по короткому имени согласован с профилем (basename), не fail-fast.
        ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'task',
            runner: 'pi',
            complexity: 3,
        ));
    }

    #[Test]
    public function explicitRunnerMismatchFailsFast(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "Профиль роли 'test' использует раннер 'pi', передан --runner 'codex'; "
            . 'профиль — единственный источник истины — измените командный профиль (config/chains.yaml).',
        );

        ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'task',
            runner: 'codex',
            complexity: 3,
        ));
    }

    #[Test]
    public function explicitModelMismatchFailsFast(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "--model 'claude-4' не совпадает с командным профилем роли 'test' ('glm-5.3-flash'); "
            . 'профиль — единственный источник истины — измените командный профиль (config/chains.yaml).',
        );

        ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'task',
            model: 'claude-4',
            complexity: 3,
        ));
    }

    #[Test]
    public function explicitModelWithoutProfileModelFailsFast(): void
    {
        $this->roleProfileProvider = $this->createMock(RoleProfileProviderInterface::class);
        $this->roleProfileProvider->method('loadRoleProfile')->willReturn(
            new ExecutionRoleConfigVo(command: ['pi', '--mode', 'json', '-p']),
        );
        $this->handler = new RunAgentCommandHandler($this->agentRunner, $this->promptProvider, $this->roleProfileProvider);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "не совпадает с командным профилем роли 'test' (модель в профиле не задана)",
        );

        ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'task',
            model: 'claude-4',
            complexity: 3,
        ));
    }

    #[Test]
    public function roleWithoutProfileFailsFast(): void
    {
        $this->roleProfileProvider = $this->createMock(RoleProfileProviderInterface::class);
        $this->roleProfileProvider->method('loadRoleProfile')->willReturn(null);
        $this->handler = new RunAgentCommandHandler($this->agentRunner, $this->promptProvider, $this->roleProfileProvider);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'У роли "no_profile_role" нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml.',
        );

        ($this->handler)(new RunAgentCommand(
            role: 'no_profile_role',
            task: 'task',
            complexity: 3,
        ));
    }

    #[Test]
    public function invokeMapsErrorResult(): void
    {
        $expectedResult = ChainRunResultVo::createError('Agent crashed', 1);

        $this->agentRunner->method('run')->willReturn($expectedResult);

        $result = ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'task',
            complexity: 3,
        ));

        self::assertTrue($result->isError);
        self::assertSame('Agent crashed', $result->errorMessage);
        self::assertSame(1, $result->exitCode);
        self::assertSame('', $result->outputText);
    }

    #[Test]
    public function invokePassesTimeoutToRequest(): void
    {
        $expectedResult = ChainRunResultVo::createSuccess(outputText: 'ok');

        $this->agentRunner
            ->expects(self::once())
            ->method('run')
            ->willReturnCallback(function (ChainRunRequestVo $request) use ($expectedResult): ChainRunResultVo {
                self::assertSame(600, $request->getTimeout());

                return $expectedResult;
            });

        $result = ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'task',
            timeout: 600,
            complexity: 3,
        ));

        self::assertFalse($result->isError);
    }

    #[Test]
    public function roleTimeoutTakesPrecedenceOverCliTimeout(): void
    {
        // Паритет с путём цепочек: timeout роли (chains.yaml) приоритетнее CLI.
        $this->roleProfileProvider = $this->createMock(RoleProfileProviderInterface::class);
        $this->roleProfileProvider->method('loadRoleProfile')->willReturn(
            new ExecutionRoleConfigVo(command: self::PROFILE_COMMAND, timeout: 120),
        );
        $this->handler = new RunAgentCommandHandler($this->agentRunner, $this->promptProvider, $this->roleProfileProvider);

        $this->agentRunner
            ->expects(self::once())
            ->method('run')
            ->willReturnCallback(function (ChainRunRequestVo $request): ChainRunResultVo {
                self::assertSame(120, $request->getTimeout());

                return ChainRunResultVo::createSuccess(outputText: 'ok');
            });

        ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'task',
            timeout: 600,
            complexity: 3,
        ));
    }

    #[Test]
    public function complexityIsPassedToRoleProfileProvider(): void
    {
        $this->roleProfileProvider = $this->createMock(RoleProfileProviderInterface::class);
        $this->roleProfileProvider
            ->expects(self::once())
            ->method('loadRoleProfile')
            ->with('test', 1)
            ->willReturn(new ExecutionRoleConfigVo(command: ['pi', '--mode', 'json', '-p', '--model', 'low-model']));
        $this->handler = new RunAgentCommandHandler($this->agentRunner, $this->promptProvider, $this->roleProfileProvider);

        $this->agentRunner
            ->expects(self::once())
            ->method('run')
            ->willReturnCallback(function (ChainRunRequestVo $request): ChainRunResultVo {
                // Отклонение commands_by_complexity выбирается на ACL-границе:
                // в запрос уходит уже выбранная команда уровня.
                self::assertSame(['pi', '--mode', 'json', '-p', '--model', 'low-model'], $request->getCommand());

                return ChainRunResultVo::createSuccess(outputText: 'ok');
            });

        ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'task',
            complexity: 1,
        ));
    }

    #[Test]
    public function complexityIsRequired(): void
    {
        // Инвариант «сложность задаётся явно»: RunAgentCommand без уровня
        // невозможен — обязательный параметр конструктора даёт отказ на этапе
        // конструирования DTO, до любой логики handler'а.
        $this->expectException(\ArgumentCountError::class);

        new RunAgentCommand(
            role: 'test',
            task: 'task',
        );
    }

    #[Test]
    public function roleWithoutSystemPromptFileUsesRolePromptPath(): void
    {
        // Роль без system_prompt_file: системный промпт берётся из
        // файла роли (путь по конвенции каталога ролей), append-пара не нужна.
        $this->roleProfileProvider = $this->createMock(RoleProfileProviderInterface::class);
        $this->roleProfileProvider->method('loadRoleProfile')->willReturn(
            new ExecutionRoleConfigVo(command: ['pi', '--mode', 'json', '-p']),
        );
        $this->promptProvider->expects(self::once())->method('getPromptFilePath')->with('test');
        $this->handler = new RunAgentCommandHandler($this->agentRunner, $this->promptProvider, $this->roleProfileProvider);

        $this->agentRunner
            ->expects(self::once())
            ->method('run')
            ->willReturnCallback(function (ChainRunRequestVo $request): ChainRunResultVo {
                self::assertSame('docs/agents/roles/team/test.ru.md', $request->getSystemPrompt());
                self::assertSame([], $request->getRunnerArgs());

                return ChainRunResultVo::createSuccess(outputText: 'ok');
            });

        ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'task',
            complexity: 3,
        ));
    }

    #[Test]
    public function invokePassesPreviousContextToRequest(): void
    {
        $expectedResult = ChainRunResultVo::createSuccess(outputText: 'ok');

        $this->agentRunner
            ->expects(self::once())
            ->method('run')
            ->willReturnCallback(function (ChainRunRequestVo $request) use ($expectedResult): ChainRunResultVo {
                self::assertSame('{"key":"value"}', $request->getPreviousContext());

                return $expectedResult;
            });

        $result = ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'task',
            previousContext: '{"key":"value"}',
            complexity: 3,
        ));

        self::assertFalse($result->isError);
    }

    #[Test]
    public function invokeDefaultsPreviousContextToNull(): void
    {
        $expectedResult = ChainRunResultVo::createSuccess(outputText: 'ok');

        $this->agentRunner
            ->expects(self::once())
            ->method('run')
            ->willReturnCallback(function (ChainRunRequestVo $request) use ($expectedResult): ChainRunResultVo {
                self::assertNull($request->getPreviousContext());

                return $expectedResult;
            });

        $result = ($this->handler)(new RunAgentCommand(
            role: 'test',
            task: 'task',
            complexity: 3,
        ));

        self::assertFalse($result->isError);
    }

    private function createRoleConfig(): ExecutionRoleConfigVo
    {
        return new ExecutionRoleConfigVo(
            command: self::PROFILE_COMMAND,
            promptFile: 'docs/agents/roles/team/test.ru.md',
            systemPromptFile: 'config/prompts/subagent/base_system.md',
        );
    }
}
