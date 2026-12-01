<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\RunAgent;

use InvalidArgumentException;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Agent\RunAgentServiceInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\ChainDefinition\RoleProfileProviderInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Prompt\PromptProviderInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ChainRunRequestVo;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ExecutionRoleConfigVo;

/**
 * UseCase запуска одного AI-агента.
 *
 * CommandHandler — запускает внешние процессы (I/O).
 *
 * Командный профиль роли (config/chains.yaml, command_profile/commands_by_complexity)
 * — единственный источник истины (решение владельца 2026-12-01, паритет с
 * agent:orchestrate и watch-subagent.sh): профиль резолвится через
 * RoleProfileProviderInterface (ACL к ChainDefinition) до запуска агента.
 * Роль без профиля — fail-fast с исполнимой подсказкой; явные --runner/--model
 * — проверки согласованности с профилем, расхождение — ошибка запуска.
 */
final readonly class RunAgentCommandHandler
{
    public function __construct(
        private RunAgentServiceInterface $agentRunner,
        private PromptProviderInterface $promptProvider,
        private RoleProfileProviderInterface $roleProfileProvider,
    ) {
    }

    /**
     * Запускает одного агента с указанной ролью и задачей.
     */
    public function __invoke(RunAgentCommand $command): RunAgentResultDto
    {
        $roleConfig = $this->roleProfileProvider->loadRoleProfile($command->role, $command->complexity);

        // Контракт командных профилей: роль без профиля (или с пустой командой) —
        // fail-fast до старта агента (подсказка исполнима: handler читает config/chains.yaml).
        if ($roleConfig === null || $roleConfig->getCommand() === []) {
            throw new InvalidArgumentException(sprintf(
                'У роли "%s" нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml.',
                $command->role,
            ));
        }

        $roleCommand = $roleConfig->getCommand();

        // Имя раннера — без пути (basename): паритет с цепочным путём
        // (ExecuteAgentStepService::extractRunnerNameFromCommand) и watch-subagent.sh,
        // чтобы профиль с абсолютным путём (например /usr/local/bin/pi) резолвился
        // в реестре раннеров так же, как agent:orchestrate (A-T-3 ревью Локи).
        $profileRunner = basename($roleCommand[0]);
        $this->assertRunnerMatchesProfile($command, $profileRunner);
        $this->assertModelMatchesProfile($command, $roleCommand);

        $request = $this->buildRequest($command, $roleConfig, $roleCommand, $profileRunner);

        $request = $this->truncateRequestContext($request);
        $result = $this->agentRunner->run($request);

        return new RunAgentResultDto(
            outputText: $result->getOutputText(),
            inputTokens: $result->getInputTokens(),
            outputTokens: $result->getOutputTokens(),
            cacheReadTokens: $result->getCacheReadTokens(),
            cacheWriteTokens: $result->getCacheWriteTokens(),
            cost: $result->getCost(),
            exitCode: $result->getExitCode(),
            model: $result->getModel(),
            provider: $result->getProvider(),
            turns: $result->getTurns(),
            isError: $result->isError(),
            errorMessage: $result->getErrorMessage(),
        );
    }

    /**
     * --runner — проверка согласованности с профилем (паритет с watch-subagent.sh):
     * не передан — раннер берётся из команды профиля; расхождение — fail-fast.
     */
    private function assertRunnerMatchesProfile(RunAgentCommand $command, string $profileRunner): void
    {
        if ($command->runner !== null && $command->runner !== $profileRunner) {
            throw new InvalidArgumentException(sprintf(
                'Профиль роли \'%s\' использует раннер \'%s\', передан --runner \'%s\'; '
                . 'профиль — единственный источник истины — измените командный профиль (config/chains.yaml).',
                $command->role,
                $profileRunner,
                $command->runner,
            ));
        }
    }

    /**
     * --model — проверка согласованности с профилем (паритет с watch-subagent.sh):
     * не передан — модель задаёт профиль; расхождение или отсутствие --model в
     * профиле при явном флаге — fail-fast.
     *
     * @param list<string> $roleCommand
     */
    private function assertModelMatchesProfile(RunAgentCommand $command, array $roleCommand): void
    {
        if ($command->model === null) {
            return;
        }

        $profileModel = $this->extractOptionValue($roleCommand, '--model');

        if ($command->model !== $profileModel) {
            throw new InvalidArgumentException(sprintf(
                '--model \'%s\' не совпадает с командным профилем роли \'%s\' (%s); '
                . 'профиль — единственный источник истины — измените командный профиль (config/chains.yaml).',
                $command->model,
                $command->role,
                $profileModel !== null ? sprintf('\'%s\'', $profileModel) : 'модель в профиле не задана',
            ));
        }
    }

    /**
     * Извлекает значение опции из команды профиля в обеих формах (--model X и --model=X).
     *
     * @param list<string> $command
     */
    private function extractOptionValue(array $command, string $option): ?string
    {
        $count = count($command);
        for ($i = 0; $i < $count; ++$i) {
            if ($command[$i] === $option && isset($command[$i + 1])) {
                return $command[$i + 1];
            }

            if (str_starts_with($command[$i], $option . '=')) {
                return substr($command[$i], strlen($option) + 1);
            }
        }

        return null;
    }

    /**
     * Собирает запрос на запуск с parity к пути цепочек (ExecuteAgentStepService):
     * с system_prompt_file — системный промпт путь файла, ролевой — append-слот;
     * без него — прежнее поведение agent:run (содержание ролевого промпта).
     *
     * @param list<string> $roleCommand
     */
    private function buildRequest(
        RunAgentCommand $command,
        ExecutionRoleConfigVo $roleConfig,
        array $roleCommand,
        string $profileRunner,
    ): ChainRunRequestVo {
        $systemPromptFile = $roleConfig->getSystemPromptFile();
        $promptFilePath = $roleConfig->getPromptFile()
            ?? $this->promptProvider->getPromptFilePath($command->role);

        return new ChainRunRequestVo(
            role: $command->role,
            task: $command->task,
            systemPrompt: $systemPromptFile ?? $promptFilePath,
            previousContext: $command->previousContext,
            // Модель из запроса — метаданные (отчёты): в argv не доставляется,
            // модель задаёт командный профиль (проверка согласованности выше).
            model: $command->model,
            tools: $command->tools,
            workingDir: $command->workingDir,
            timeout: $roleConfig->getTimeout() ?? $command->timeout,
            command: $roleCommand,
            runnerArgs: $systemPromptFile !== null ? ['--append-system-prompt', $promptFilePath] : [],
            runnerName: $profileRunner,
            noContextFiles: $command->noContextFiles,
        );
    }

    private function truncateRequestContext(ChainRunRequestVo $request): ChainRunRequestVo
    {
        $context = $request->getPreviousContext();
        $maxLength = $request->getMaxContextLength();

        if ($context === null || strlen($context) <= $maxLength) {
            return $request;
        }

        return new ChainRunRequestVo(
            role: $request->getRole(),
            task: $request->getTask(),
            systemPrompt: $request->getSystemPrompt(),
            previousContext: substr($context, -$maxLength),
            model: $request->getModel(),
            tools: $request->getTools(),
            workingDir: $request->getWorkingDir(),
            timeout: $request->getTimeout(),
            maxContextLength: $maxLength,
            command: $request->getCommand(),
            runnerArgs: $request->getRunnerArgs(),
            runnerName: $request->getRunnerName(),
            noContextFiles: $request->hasNoContextFiles(),
        );
    }
}
