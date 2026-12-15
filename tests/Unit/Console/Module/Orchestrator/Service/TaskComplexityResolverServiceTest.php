<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Console\Module\Orchestrator\Service;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Console\Module\Orchestrator\Service\TaskComplexityResolverService;

/**
 * Единый источник правил резолва сложности на CLI-границе (агент:run и agent:orchestrate).
 *
 * Матрица семантики ошибок TASK-fix-orchestrate-complexity-required:
 * приоритет explicit --complexity > поле complexity файла --task-id > ошибка.
 * Уровня по умолчанию нет ни в одном случае — фолбэк C3 запрещён.
 *
 * Контракт входа TASK-fix-complexity-input-contract: поле читается только из
 * YAML front matter (тело документа игнорируется), значение — строго верхний
 * регистр C0–C5 (как fromOption), BOM в начале файла игнорируется.
 *
 * Осознанный выбор: тест работает с реальной файловой системой во временном
 * каталоге sys_get_temp_dir() (виртуальной ФС в зависимостях проекта нет;
 * прецедент — OrchestrateCommandTest); очистка фикстур — в tearDown().
 */
#[CoversClass(TaskComplexityResolverService::class)]
final class TaskComplexityResolverServiceTest extends TestCase
{
    private TaskComplexityResolverService $service;

    #[Override]
    protected function setUp(): void
    {
        $this->service = new TaskComplexityResolverService();
    }

    // ──── resolve(): явная опция --complexity ────────────────────────────

    #[Test]
    public function resolveWithExplicitOptionReturnsItsLevel(): void
    {
        self::assertSame(4, $this->service->resolve('C4', null, null));
    }

    #[Test]
    public function resolveWithExplicitOptionBoundariesC0AndC5(): void
    {
        self::assertSame(0, $this->service->resolve('C0', null, null));
        self::assertSame(5, $this->service->resolve('C5', null, null));
    }

    #[Test]
    public function resolveWithEmptyOptionTreatedAsNotPassed(): void
    {
        // --complexity= (пустая строка) эквивалентна отсутствию опции.
        self::assertSame(2, $this->service->resolve('', 'TASK-complex-c2', $this->createTaskFile('TASK-complex-c2', 'complexity: C2')));
    }

    // ──── resolve(): приоритет explicit > task file ──────────────────────

    #[Test]
    public function resolvePrefersExplicitOptionOverTaskFile(): void
    {
        $baseDir = $this->createTaskFile('TASK-priority', 'complexity: C1');

        self::assertSame(5, $this->service->resolve('C5', 'TASK-priority', $baseDir));
    }

    // ──── resolve(): источник — файл задачи ──────────────────────────────

    #[Test]
    public function resolveWithTaskIdReadsComplexityFromTaskFile(): void
    {
        $baseDir = $this->createTaskFile('TASK-from-file', 'complexity: C2');

        self::assertSame(2, $this->service->resolve(null, 'TASK-from-file', $baseDir));
    }

    // ──── resolve(): нет источника уровня — ошибка ───────────────────────

    #[Test]
    public function resolveWithoutAnySourceThrows(): void
    {
        try {
            $this->service->resolve(null, null, null);
            self::fail('Expected InvalidArgumentException for missing complexity source.');
        } catch (InvalidArgumentException $e) {
            // Точный текст матрицы раздела 3 (не подстрока): суффикс должен ронять тест.
            self::assertSame(
                'Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.',
                $e->getMessage(),
            );
        }
    }

    #[Test]
    public function resolveWithEmptySourcesThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.');

        $this->service->resolve('', '', null);
    }

    // ──── resolve(): невалидная явная опция ──────────────────────────────

    #[Test]
    public function resolveWithInvalidOptionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid complexity "C9": expected C0-C5.');

        // taskId никогда не читается: ошибка в fromOption происходит раньше файла задачи.
        $this->service->resolve('C9', null, null);
    }

    // ──── fromOption(): нормализация явной опции ─────────────────────────

    #[Test]
    public function fromOptionNormalizesBoundaries(): void
    {
        self::assertSame(0, $this->service->fromOption('C0'));
        self::assertSame(3, $this->service->fromOption('C3'));
        self::assertSame(5, $this->service->fromOption('C5'));
    }

    #[Test]
    public function fromOptionRejectsOutOfRangeValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid complexity "C6": expected C0-C5.');

        $this->service->fromOption('C6');
    }

    #[Test]
    public function fromOptionRejectsNonComplexityValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid complexity "urgent": expected C0-C5.');

        $this->service->fromOption('urgent');
    }

    // ──── fromTaskFile(): источник — поле complexity файла задачи ────────

    #[Test]
    public function fromTaskFileReadsValidField(): void
    {
        $baseDir = $this->createTaskFile('TASK-valid', 'complexity: C4');

        self::assertSame(4, $this->service->fromTaskFile('TASK-valid', $baseDir));
    }

    #[Test]
    public function fromTaskFileSearchesDoneSubdirectory(): void
    {
        $baseDir = $this->createTaskFile('TASK-in-done', 'complexity: C1', 'done');

        self::assertSame(1, $this->service->fromTaskFile('TASK-in-done', $baseDir));
    }

    #[Test]
    public function fromTaskFileRejectsMissingTaskFile(): void
    {
        $baseDir = $this->createTaskFile('TASK-other', 'complexity: C2');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected exactly one task file for task "TASK-absent" in todo/ (todo, done, backlog, cancelled).');

        // Отсутствующий файл для валидного идентификатора задачи.
        $this->service->fromTaskFile('TASK-absent', $baseDir);
    }

    #[Test]
    public function fromTaskFileRejectsAmbiguousTaskId(): void
    {
        $baseDir = $this->createTaskFile('TASK-dup', 'complexity: C2');
        mkdir($baseDir . '/todo/backlog', 0777, true);
        file_put_contents($baseDir . '/todo/backlog/TASK-dup.todo.md', "---\ncomplexity: C0\n---\n");

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected exactly one task file for task "TASK-dup" in todo/ (todo, done, backlog, cancelled).');

        $this->service->fromTaskFile('TASK-dup', $baseDir);
    }

    #[Test]
    public function fromTaskFileRejectsMissingComplexityFieldWithoutSubstitutingDefault(): void
    {
        $baseDir = $this->createTaskFile('TASK-nofield', null);

        try {
            $this->service->fromTaskFile('TASK-nofield', $baseDir);
            self::fail('Expected InvalidArgumentException for missing complexity field.');
        } catch (InvalidArgumentException $e) {
            // Точный текст матрицы раздела 3 (не подстрока): суффикс должен ронять тест.
            self::assertSame(
                'Missing complexity in task "TASK-nofield": expected "complexity: C0-C5" or explicit --complexity.',
                $e->getMessage(),
            );
        }
    }

    #[Test]
    public function fromTaskFileRejectsInvalidComplexityValue(): void
    {
        $baseDir = $this->createTaskFile('TASK-badfield', 'complexity: C9');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid complexity "C9" in task "TASK-badfield".');

        $this->service->fromTaskFile('TASK-badfield', $baseDir);
    }

    // ──── fromTaskFile(): пустое поле приравнивается к отсутствующему ────

    #[Test]
    public function fromTaskFileTreatsEmptyFieldBeforeClosingMarkerAsMissing(): void
    {
        // Пустое поле в конце frontmatter: без [ \t] вместо \s шаблон \S+
        // сматчил бы закрывающий --- как значение поля.
        $baseDir = $this->createTaskFile('TASK-emptyfield', 'complexity:');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing complexity in task "TASK-emptyfield": expected "complexity: C0-C5" or explicit --complexity.');

        $this->service->fromTaskFile('TASK-emptyfield', $baseDir);
    }

    #[Test]
    public function fromTaskFileTreatsWhitespaceOnlyFieldAsMissing(): void
    {
        $baseDir = $this->createTaskFile('TASK-blankfield', 'complexity:   ');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing complexity in task "TASK-blankfield": expected "complexity: C0-C5" or explicit --complexity.');

        $this->service->fromTaskFile('TASK-blankfield', $baseDir);
    }

    #[Test]
    public function fromTaskFileReadsValueWithTabsAroundIt(): void
    {
        // Табуляция вокруг значения не мешает чтению: [ \t]* на краях шаблона.
        $baseDir = $this->createTaskFile('TASK-tabfield', "complexity:\tC2\t");

        self::assertSame(2, $this->service->fromTaskFile('TASK-tabfield', $baseDir));
    }

    // ──── fromTaskFile(): переводы строк CRLF ────────────────────────────

    #[Test]
    public function fromTaskFileReadsFieldInCrlfFile(): void
    {
        // CRLF-файл (редактор на Windows / копипаст): \r перед концом строки
        // поглощается \r?, валидное поле читается как 2.
        $baseDir = $this->createTaskFile('TASK-crlf', 'complexity: C2', crlf: true);

        self::assertSame(2, $this->service->fromTaskFile('TASK-crlf', $baseDir));
    }

    #[Test]
    public function fromTaskFileTreatsEmptyFieldInCrlfFileAsMissing(): void
    {
        // \r — пробельный символ: \S+ не матчит его, пустое поле в CRLF-файле
        // приравнивается к отсутствующему (та же семантика, что у LF).
        $baseDir = $this->createTaskFile('TASK-crlf-empty', 'complexity:', crlf: true);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing complexity in task "TASK-crlf-empty": expected "complexity: C0-C5" or explicit --complexity.');

        $this->service->fromTaskFile('TASK-crlf-empty', $baseDir);
    }

    // ──── fromTaskFile(): разбор только из YAML front matter ─────────────

    #[Test]
    public function fromTaskFileIgnoresComplexityLineInBody(): void
    {
        // Поле только в теле документа (цитата чужой шапки, пример в тексте):
        // шаблоны применяются к front matter — строка в теле не читается,
        // итог — «Missing», а не C4.
        $baseDir = $this->createTaskFile('TASK-body-only', null, bodyComplexityLine: 'complexity: C4');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing complexity in task "TASK-body-only": expected "complexity: C0-C5" or explicit --complexity.');

        $this->service->fromTaskFile('TASK-body-only', $baseDir);
    }

    #[Test]
    public function fromTaskFilePrefersFrontMatterFieldOverBodyLine(): void
    {
        // Шапка побеждает: валидное C2 в front matter + чужая строка C5 в теле —
        // уровень из шапки, тело игнорируется.
        $baseDir = $this->createTaskFile('TASK-header-wins', 'complexity: C2', bodyComplexityLine: 'complexity: C5');

        self::assertSame(2, $this->service->fromTaskFile('TASK-header-wins', $baseDir));
    }

    #[Test]
    public function fromTaskFileTreatsFileWithoutFrontMatterAsMissingField(): void
    {
        // Файл без front matter (нет открывающего/закрывающего ---): поле из
        // тела не читается — «Missing», а не значение из тела.
        $baseDir = $this->createTaskFile('TASK-no-front-matter', null, withFrontMatter: false, bodyComplexityLine: 'complexity: C4');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing complexity in task "TASK-no-front-matter": expected "complexity: C0-C5" or explicit --complexity.');

        $this->service->fromTaskFile('TASK-no-front-matter', $baseDir);
    }

    #[Test]
    public function fromTaskFileTreatsUnfinishedFrontMatterAsMissingField(): void
    {
        // Есть открывающий ---, но нет закрывающего: блок front matter не
        // определён — «Missing» (то же правило, что у Parser::parseFrontMatter()).
        $baseDir = sys_get_temp_dir() . '/complexity_resolver_' . uniqid();
        mkdir($baseDir . '/todo', 0777, true);
        file_put_contents($baseDir . '/todo/TASK-open-fm.todo.md', "---\ntype: feature\ncomplexity: C2\n\n# Body\n");

        try {
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('Missing complexity in task "TASK-open-fm": expected "complexity: C0-C5" or explicit --complexity.');

            $this->service->fromTaskFile('TASK-open-fm', $baseDir);
        } finally {
            $this->removeDirRecursive($baseDir);
        }
    }

    // ──── fromTaskFile(): каноничный верхний регистр значения ────────────

    #[Test]
    public function fromTaskFileRejectsLowercaseValue(): void
    {
        // Строгое чтение, симметрично fromOption(): `c2` больше не «исправляется»
        // молча — тот же отказ, что для `--complexity=c2`, но с текстом файла.
        $baseDir = $this->createTaskFile('TASK-lowercase', 'complexity: c2');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid complexity "c2" in task "TASK-lowercase".');

        $this->service->fromTaskFile('TASK-lowercase', $baseDir);
    }

    #[Test]
    public function fromTaskFileRejectsLowercaseValueInCrlfFile(): void
    {
        // Строгость регистра не зависит от переводов строк: c2 в CRLF-файле —
        // отказ (флаг i удалён из обоих шаблонов).
        $baseDir = $this->createTaskFile('TASK-lowercase-crlf', 'complexity: c4', crlf: true);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid complexity "c4" in task "TASK-lowercase-crlf".');

        $this->service->fromTaskFile('TASK-lowercase-crlf', $baseDir);
    }

    // ──── fromTaskFile(): BOM в начале файла ──────────────────────────────

    #[Test]
    public function fromTaskFileReadsFieldAfterBom(): void
    {
        // Файл с BOM (Windows-редактор): BOM игнорируется при определении первой
        // строки, иначе валидный файл давал бы ложное «Missing complexity».
        $baseDir = $this->createTaskFile('TASK-bom', 'complexity: C2', bom: true);

        self::assertSame(2, $this->service->fromTaskFile('TASK-bom', $baseDir));
    }

    #[Test]
    public function fromTaskFileReadsFieldAfterBomInCrlfFile(): void
    {
        // Редкое сочетание (BOM + CRLF + валидное поле) — файл из Windows-редактора
        // целиком: BOM срезан, строки разбиты по \r\n, поле читается.
        $baseDir = $this->createTaskFile('TASK-bom-crlf', 'complexity: C3', crlf: true, bom: true);

        self::assertSame(3, $this->service->fromTaskFile('TASK-bom-crlf', $baseDir));
    }

    // ──── Helpers ────────────────────────────────────────────────────────

    /**
     * Создаёт временную директорию с файлом задачи todo/<subdir>/<taskId>.todo.md.
     *
     * @param string $taskId идентификатор задачи TASK-*
     * @param string|null $complexityLine строка frontmatter сложности (null — поле не добавляется)
     * @param string $subdir подкаталог todo/ для файла (пустая строка — прямо в todo/)
     * @param bool $crlf переводы строк CRLF вместо LF (эмуляция файла из Windows-редактора)
     * @param string|null $bodyComplexityLine строка complexity в теле документа (null — не добавляется)
     * @param bool $bom добавить BOM в начало файла (эмуляция файла из Windows-редактора)
     * @param bool $withFrontMatter создать ли front matter (false — файл без блока ---)
     *
     * @return string базовая директория (значение для --working-dir)
     */
    private function createTaskFile(
        string $taskId,
        null|string $complexityLine,
        string $subdir = '',
        bool $crlf = false,
        null|string $bodyComplexityLine = null,
        bool $bom = false,
        bool $withFrontMatter = true,
    ): string {
        $baseDir = sys_get_temp_dir() . '/complexity_resolver_' . uniqid();
        mkdir($baseDir . '/todo/' . $subdir, 0777, true);

        $eol = $crlf ? "\r\n" : "\n";
        $content = $bom ? "\xEF\xBB\xBF" : '';

        if ($withFrontMatter) {
            $content .= "---{$eol}type: feature{$eol}";

            if ($complexityLine !== null) {
                $content .= $complexityLine . $eol;
            }

            $content .= "---{$eol}";
        }

        $content .= "{$eol}# " . $taskId . $eol;

        if ($bodyComplexityLine !== null) {
            $content .= $bodyComplexityLine . $eol;
        }

        file_put_contents($baseDir . '/todo/' . $subdir . '/' . $taskId . '.todo.md', $content);

        return $baseDir;
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach (glob(sys_get_temp_dir() . '/complexity_resolver_*') ?: [] as $dir) {
            $this->removeDirRecursive((string) $dir);
        }
    }

    private function removeDirRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = scandir($dir);
        self::assertNotFalse($items);

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;

            if (is_dir($path)) {
                $this->removeDirRecursive($path);
            } else {
                unlink($path);
            }
        }

        rmdir($dir);
    }
}
