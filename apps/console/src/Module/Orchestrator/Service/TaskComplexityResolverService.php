<?php

declare(strict_types=1);

namespace TaskOrchestrator\Console\Module\Orchestrator\Service;

use InvalidArgumentException;
use Override;

/**
 * Резолвит уровень сложности задачи (C0–C5) на CLI-границе — общий сервис
 * команд agent:run и agent:orchestrate. Контракт: {@see TaskComplexityResolverServiceInterface}.
 */
final readonly class TaskComplexityResolverService implements TaskComplexityResolverServiceInterface
{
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
     * Читает поле complexity из YAML front matter файла задачи и возвращает
     * уровень 0–5; строки complexity в теле документа игнорируются. Каноничная
     * форма — строгий верхний регистр C0–C5, как у явной опции --complexity.
     * Пробельные классы в шаблонах — [ \t] и \r?, не \s: сознательно, чтобы
     * значение не пересекало границу строки.
     *
     * @throws InvalidArgumentException если файл не найден ровно один, нечитаем,
     *         не содержит поля complexity в front matter (или содержит пустое)
     *         или содержит невалидное значение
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

        $frontMatter = $this->extractFrontMatter($content) ?? '';

        if (preg_match('/^complexity:[ \t]*(C[0-5])[ \t]*\r?$/m', $frontMatter, $matches) === 1) {
            return (int) substr($matches[1], 1);
        }

        if (preg_match('/^complexity:[ \t]*(\S+)[ \t]*\r?$/m', $frontMatter, $matches) === 1) {
            throw new InvalidArgumentException(sprintf('Invalid complexity "%s" in task "%s".', $matches[1], $taskId));
        }

        throw new InvalidArgumentException(sprintf(
            'Missing complexity in task "%s": expected "complexity: C0-C5" or explicit --complexity.',
            $taskId,
        ));
    }

    /**
     * Извлекает блок YAML front matter — строки между первой строкой `---` и
     * следующей строкой `---`. BOM в начале файла игнорируется: валидный файл
     * из Windows-редактора не должен давать ложное «Missing complexity».
     * null — если строки-разделителя `---` нет (файл без front matter).
     *
     * Алгоритм — копия Parser::parseFrontMatter() пакета prikotov/todo-md
     * (подключён как require-dev, поэтому воспроизведён без зависимости),
     * синхронно с встроенным парсером watch-subagent.sh.
     */
    private function extractFrontMatter(string $content): null|string
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        $lines = preg_split('/\r\n|\r|\n/', $content);

        if ($lines === false || $lines === [] || trim($lines[0]) !== '---') {
            return null;
        }

        $lineCount = count($lines);

        for ($i = 1; $i < $lineCount; ++$i) {
            if (trim($lines[$i]) === '---') {
                return implode("\n", array_slice($lines, 1, $i - 1));
            }
        }

        return null;
    }
}
