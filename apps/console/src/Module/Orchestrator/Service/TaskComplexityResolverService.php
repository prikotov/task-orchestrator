<?php

declare(strict_types=1);

namespace TaskOrchestrator\Console\Module\Orchestrator\Service;

use InvalidArgumentException;
use Override;

/**
 * Резолвит сложность задачи (C0–C5) на CLI-границе — общий сервис команд
 * agent:run и agent:orchestrate (единый контракт с навыком run-subagent).
 *
 * Приоритет: явная --complexity > поле complexity файла задачи --task-id > C3.
 * Сложность выбирает команду роли из отклонений commands_by_complexity
 * (см. RoleConfigVo::resolveCommandByComplexity()); отклонения применяются
 * при маппинге цепочки/профиля, до запуска любого агента.
 *
 * База поиска файла задачи — рабочая директория (--working-dir), иначе текущая
 * директория процесса.
 */
final readonly class TaskComplexityResolverService implements TaskComplexityResolverServiceInterface
{
    #[Override]
    public function resolve(null|string $complexityOption, null|string $taskId, null|string $workingDir): int
    {
        if ($complexityOption !== null && $complexityOption !== '') {
            return $this->fromOption($complexityOption);
        }

        if ($taskId !== null && $taskId !== '') {
            return $this->fromTaskFile($taskId, $workingDir);
        }

        return self::DEFAULT_COMPLEXITY;
    }

    /**
     * @throws InvalidArgumentException при значении вне C0–C5
     */
    #[Override]
    public function fromOption(string $complexityOption): int
    {
        if (preg_match('/^C[0-5]$/', $complexityOption) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid complexity "%s": expected C0-C5.', $complexityOption));
        }

        return (int) substr($complexityOption, 1);
    }

    /**
     * @throws InvalidArgumentException если файл не найден ровно один, нечитаем
     *         или содержит невалидное значение complexity
     */
    #[Override]
    public function fromTaskFile(string $taskId, null|string $workingDir): int
    {
        $baseDir = $workingDir !== null && $workingDir !== '' ? rtrim($workingDir, '/') : (string) getcwd();
        $paths = glob($baseDir . '/todo/{,done/,backlog/,cancelled/}' . $taskId . '.todo.md', GLOB_BRACE);

        if ($paths === false || count($paths) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Expected exactly one task file for task "%s" in todo/ (todo, done, backlog, cancelled).',
                $taskId,
            ));
        }

        $content = file_get_contents($paths[0]);

        if ($content === false) {
            throw new InvalidArgumentException(sprintf('Unable to read task file "%s".', $paths[0]));
        }

        if (preg_match('/^complexity:\s*(C[0-5])\s*$/mi', $content, $matches) === 1) {
            return (int) substr($matches[1], 1);
        }

        if (preg_match('/^complexity:\s*(\S+)\s*$/mi', $content, $matches) === 1) {
            throw new InvalidArgumentException(sprintf('Invalid complexity "%s" in task "%s".', $matches[1], $taskId));
        }

        return self::DEFAULT_COMPLEXITY;
    }
}
