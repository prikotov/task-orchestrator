<?php

declare(strict_types=1);

namespace TaskOrchestrator\Console\Module\Orchestrator\Command;

use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TaskOrchestrator\Common\Component\CommandBus\CommandBusComponentInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\RunAgent\RunAgentCommand;
use TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\RunAgent\RunAgentResultDto;
use TaskOrchestrator\Console\Module\Orchestrator\Service\TaskComplexityResolverServiceInterface;

#[AsCommand(
    name: 'agent:run',
    description: 'Запустить одного AI-агента с указанной ролью',
)]
final class RunCommand extends Command
{
    private const string OPT_ROLE = 'role';
    private const string OPT_TASK = 'task';
    private const string OPT_RUNNER = 'runner';
    private const string OPT_MODEL = 'model';
    private const string OPT_TOOLS = 'tools';
    private const string OPT_WORKING_DIR = 'working-dir';
    private const string OPT_NO_CONTEXT_FILES = 'no-context-files';
    private const string OPT_TIMEOUT = 'timeout';
    private const string OPT_CONTEXT = 'context';
    private const string OPT_COMPLEXITY = 'complexity';
    private const string OPT_TASK_ID = 'task-id';

    public function __construct(
        private readonly CommandBusComponentInterface $commandBus,
        private readonly TaskComplexityResolverServiceInterface $complexityResolver,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption(self::OPT_ROLE, 'r', InputOption::VALUE_REQUIRED, 'Роль агента (например, system_analyst)')
            ->addOption(self::OPT_TASK, 't', InputOption::VALUE_REQUIRED, 'Задача для агента')
            ->addOption(self::OPT_RUNNER, null, InputOption::VALUE_OPTIONAL, 'Проверка согласованности: движок командного профиля роли (совпал — no-op, отличается — ошибка)')
            ->addOption(self::OPT_MODEL, 'm', InputOption::VALUE_OPTIONAL, 'Проверка согласованности: модель командного профиля роли (совпала — no-op, отличается — ошибка)')
            ->addOption(self::OPT_TOOLS, null, InputOption::VALUE_OPTIONAL, 'Список инструментов')
            ->addOption(self::OPT_WORKING_DIR, 'd', InputOption::VALUE_OPTIONAL, 'Рабочая директория')
            ->addOption(self::OPT_NO_CONTEXT_FILES, null, InputOption::VALUE_NONE, 'Отключить автоматическую загрузку контекстных файлов (AGENTS.md, CLAUDE.md)')
            ->addOption(self::OPT_TIMEOUT, null, InputOption::VALUE_OPTIONAL, 'Таймаут выполнения агента в секундах (0 = без лимита)', '300')
            ->addOption(self::OPT_CONTEXT, null, InputOption::VALUE_OPTIONAL, 'Дополнительный контекст для агента (JSON-строка)')
            ->addOption(self::OPT_COMPLEXITY, null, InputOption::VALUE_REQUIRED, 'Явная сложность задачи C0-C5: выбирает команду роли из commands_by_complexity; без источника уровня (--complexity или --task-id) запуск завершается ошибкой')
            ->addOption(self::OPT_TASK_ID, null, InputOption::VALUE_REQUIRED, 'Идентификатор задачи TASK-*: сложность читается из поля complexity YAML front matter файла todo/<id>.todo.md (todo/, done/, backlog/, cancelled/), форма C0-C5');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var string $role */
        $role = $input->getOption(self::OPT_ROLE);
        /** @var string $task */
        $task = $input->getOption(self::OPT_TASK);
        // --runner/--model БЕЗ default: null = «не передан» — это проверка
        // согласованности с командным профилем роли, а не источник команды.
        $runner = $input->getOption(self::OPT_RUNNER);
        $model = $input->getOption(self::OPT_MODEL);
        $tools = $input->getOption(self::OPT_TOOLS);
        $workingDir = $input->getOption(self::OPT_WORKING_DIR);
        $noContextFiles = (bool) $input->getOption(self::OPT_NO_CONTEXT_FILES);
        $timeout = (int) $input->getOption(self::OPT_TIMEOUT);
        $contextRaw = $input->getOption(self::OPT_CONTEXT);
        /** @var string|null $complexityOption */
        $complexityOption = $input->getOption(self::OPT_COMPLEXITY);
        /** @var string|null $taskId */
        $taskId = $input->getOption(self::OPT_TASK_ID);

        // Сложность задачи (C0-C5) резолвится до вызова Application: отклонения
        // commands_by_complexity применяются при резолве командного профиля роли,
        // до запуска агента. Единый контракт с agent:orchestrate.
        try {
            $complexity = $this->complexityResolver->resolve($complexityOption, $taskId, $workingDir);
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->text(sprintf('🤖 Running agent: %s @ %s (complexity C%d)', $role, $runner ?? 'profile', $complexity));

        // Валидация JSON в --context
        $previousContext = null;
        if ($contextRaw !== null && $contextRaw !== '') {
            $decoded = json_decode($contextRaw, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $io->error(sprintf('Invalid JSON in --context: %s', json_last_error_msg()));

                return Command::FAILURE;
            }
            $previousContext = is_string($decoded) ? $decoded : $contextRaw;
        }

        try {
            /** @var RunAgentResultDto $result */
            $result = $this->commandBus->execute(new RunAgentCommand(
                role: $role,
                task: $task,
                runner: $runner !== null && $runner !== '' ? $runner : null,
                model: $model !== null && $model !== '' ? $model : null,
                tools: $tools !== null && $tools !== '' ? $tools : null,
                workingDir: $workingDir !== null && $workingDir !== '' ? $workingDir : null,
                timeout: $timeout,
                noContextFiles: $noContextFiles,
                previousContext: $previousContext,
                complexity: $complexity,
            ));
        } catch (\Throwable $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        if ($result->isError) {
            $io->error(sprintf('Agent error: %s', $result->errorMessage ?? 'Unknown error'));

            return Command::FAILURE;
        }

        $io->section('Результат');
        $io->text($result->outputText);

        if ($output->isVerbose()) {
            $io->section('Метрики');
            $io->definitionList(
                ['Model' => $result->model ?? 'N/A'],
                ['Input tokens' => (string) $result->inputTokens],
                ['Output tokens' => (string) $result->outputTokens],
                ['Cost' => sprintf('$%.4f', $result->cost)],
                ['Turns' => (string) $result->turns],
            );
        }

        return Command::SUCCESS;
    }
}
