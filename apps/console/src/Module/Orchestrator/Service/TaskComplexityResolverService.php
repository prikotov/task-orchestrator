<?php

declare(strict_types=1);

namespace TaskOrchestrator\Console\Module\Orchestrator\Service;

use InvalidArgumentException;
use Override;

/**
 * Резолвит сложность задачи (C0–C5) на CLI-границе — общий сервис команд
 * agent:run и agent:orchestrate (единый контракт с навыком run-subagent).
 *
 * Приоритет: явная --complexity > поле complexity файла задачи --task-id >
 * InvalidArgumentException (источника уровня по умолчанию нет: команды
 * переводят исключение в свои коды выхода — 5 и 1).
 * Сложность выбирает команду роли из отклонений commands_by_complexity
 * (см. RoleConfigVo::resolveCommandByComplexity()); отклонения применяются
 * при маппинге цепочки/профиля, до запуска любого агента.
 *
 * База поиска файла задачи — рабочая директория (--working-dir), иначе текущая
 * директория процесса.
 */
final readonly class TaskComplexityResolverService implements TaskComplexityResolverServiceInterface
{
    /**
     * Обязательный источник уровня отсутствует: нет ни явной --complexity,
     * ни файла задачи --task-id. Формат общий для agent:orchestrate и agent:run.
     */
    private const string REQUIRED_MESSAGE = 'Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.';

    #[Override]
    public function resolve(null|string $complexityOption, null|string $taskId, null|string $workingDir): int
    {
        if ($complexityOption !== null && $complexityOption !== '') {
            return $this->fromOption($complexityOption);
        }

        if ($taskId !== null && $taskId !== '') {
            return $this->fromTaskFile($taskId, $workingDir);
        }

        throw new InvalidArgumentException(self::REQUIRED_MESSAGE);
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
     * Читает сложность из поля complexity файла todo/<taskId>.todo.md.
     *
     * Поле complexity обязательно: файл без него — ошибка, уровень не
     * подставляется. Пустое поле (после двоеточия только пробелы или табуляция)
     * приравнивается к отсутствующему. Пробельные классы в шаблонах не пересекают
     * границу строки ([ \t], не \s): значение не может «переехать» со следующей
     * строки frontmatter. Переводы строк CRLF поддерживаются: \r перед концом
     * строки допускается явно (\r? в шаблонах), поэтому валидное поле в файле
     * с CRLF читается, а пустое поле в CRLF-файле — по-прежнему «Missing».
     *
     * @throws InvalidArgumentException если файл не найден ровно один, нечитаем,
     *         не содержит поля complexity (или содержит пустое) или содержит
     *         невалидное значение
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

        if (preg_match('/^complexity:[ \t]*(C[0-5])[ \t]*\r?$/mi', $content, $matches) === 1) {
            return (int) substr($matches[1], 1);
        }

        if (preg_match('/^complexity:[ \t]*(\S+)[ \t]*\r?$/mi', $content, $matches) === 1) {
            throw new InvalidArgumentException(sprintf('Invalid complexity "%s" in task "%s".', $matches[1], $taskId));
        }

        throw new InvalidArgumentException(sprintf(
            'Missing complexity in task "%s": expected "complexity: C0-C5" or explicit --complexity.',
            $taskId,
        ));
    }
}
