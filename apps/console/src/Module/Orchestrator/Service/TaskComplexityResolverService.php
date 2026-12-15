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
     * Читает сложность из поля complexity YAML front matter файла
     * todo/<taskId>.todo.md — блока от первой строки `---` до следующей строки
     * `---`. Строки complexity в теле документа игнорируются: чужая шапка,
     * цитата или пример в тексте задачи не влияет на уровень запуска.
     *
     * Поле complexity обязательно: файл без него (в том числе без front matter —
     * нет открывающей или закрывающей строки `---`) — ошибка, уровень не
     * подставляется. Пустое поле (после двоеточия только пробелы или табуляция)
     * приравнивается к отсутствующему. Пробельные классы в шаблонах не пересекают
     * границу строки ([ \t], не \s): значение не может «переехать» со следующей
     * строки frontmatter. Переводы строк CRLF поддерживаются: \r перед концом
     * строки допускается явно (\r? в шаблонах), поэтому валидное поле в файле
     * с CRLF читается, а пустое поле в CRLF-файле — по-прежнему «Missing».
     *
     * Каноничная форма значения — верхний регистр C0–C5, строго, как явная
     * опция --complexity: `complexity: c2` — ошибка (молчаливого исправления
     * регистра нет). Извлечение блока front matter — по правилу
     * Parser::parseFrontMatter() пакета prikotov/todo-md (разделители — строки,
     * обрезанные trim() до `---`; BOM в начале файла игнорируется, прецедент
     * Parser::removeBom()); пакет подключается к парсеру задач как require-dev,
     * поэтому здесь алгоритм воспроизведён без зависимости.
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

        // null (нет front matter) и пустой блок семантически равны: поле
        // complexity не найдено — финальный throw ниже даёт «Missing complexity».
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
     * следующей строкой `---`. BOM в начале файла игнорируется при определении
     * первой строки (файл из Windows-редактора с BOM обязан читаться, прецедент
     * регрессии CRLF: строгое «первая строка ---» без обработки BOM давало бы
     * ложное «Missing complexity» на валидном файле). Возвращает null, если
     * открывающей или закрывающей строки-разделителя нет (файл без front matter).
     *
     * Строки блока склеиваются через \n (платформо-независимо, 12-Factor);
     * шаблоны fromTaskFile() по-прежнему line-safe ([ \t], \r?). Алгоритм —
     * копия правила Parser::parseFrontMatter(), синхронно воспроизведён во
     * встроенном парсере watch-subagent.sh (навык run-subagent).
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
