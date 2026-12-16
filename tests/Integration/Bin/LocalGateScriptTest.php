<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Bin;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Интеграционные тесты bin/local-gate — локальной заслонки перед пушем
 * (TASK-build-local-push-gate). Проверяются классификация изменений (код vs
 * docs/todo), отказ в каждой ветке, штатные проходы, коды выхода, флаг
 * --verbose, предупреждение о незакоммиченных правках и проводка Makefile-цели
 * gate.
 *
 * bin/local-check-proof здесь реальный (он вызывается заслонкой в CI-ветке),
 * валидаторы todo-md/validate-md-links — то реальные (симлинк vendor), то
 * заглушки с фиксированным кодом выхода (когда проверяется маршрутизация,
 * а не поведение валидаторов).
 */
#[CoversNothing]
final class LocalGateScriptTest extends TestCase
{
    private const VALID_TODO_CARD = <<<'MD'
---
type: build
created: 2026-12-16 18:34:51 (1797420891)
value: V2
complexity: C1
priority: P1
depends_on: ''
epic: ''
author: Тимлид Алекс (pi)
assignee: Бэкендер Левша (pi)
branch: task/x
pr: ''
status: todo
---

# TASK-valid: Валидная карточка

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Что-то не так, см. [README](../README.md).

### Варианты или путь решения (Solution Sketch)
- Сделать так.

### Ожидаемый результат (Expected Result)
- Стало лучше.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> Как пользователь, я хочу, чтобы работало.

## 2. Контекст и Границы (Context and Scope)
* **Где делаем:** здесь.

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [ ] Что-то сделать.

### ⚫ Won't Have (Не будем делать)
- Не делать лишнего.

## 4. План реализации (Implementation Plan)
1. [ ] Сделать.

## 5. Критерии приёмки (Definition of Done)
- [ ] Всё работает.

## 6. Самопроверка (Verification)
```bash
make test
```

MD;

    private const BROKEN_LINK_TODO_CARD = <<<'MD'
---
type: build
created: 2026-12-16 18:34:51 (1797420891)
value: V2
complexity: C1
priority: P1
depends_on: ''
epic: ''
author: Тимлид Алекс (pi)
assignee: Бэкендер Левша (pi)
branch: task/x
pr: ''
status: todo
---

# TASK-broken: Карточка с битой ссылкой

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Ссылка [битая](docs/nope.md).

### Варианты или путь решения (Solution Sketch)
- Починить.

### Ожидаемый результат (Expected Result)
- Ок.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> Как пользователь, я хочу ссылки без битых.

## 2. Контекст и Границы (Context and Scope)
* **Где делаем:** здесь.

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [ ] Починить ссылку.

### ⚫ Won't Have (Не будем делать)
- Не делать лишнего.

## 4. План реализации (Implementation Plan)
1. [ ] Починить.

## 5. Критерии приёмки (Definition of Done)
- [ ] Ссылка живая.

## 6. Самопроверка (Verification)
```bash
make md-links
```

MD;

    private LocalGateRepoFixture $repo;

    #[Override]
    protected function setUp(): void
    {
        $this->repo = LocalGateRepoFixture::create();
        $this->repo->copyBinScript('local-gate');
        $this->repo->copyBinScript('local-check-proof');
        $this->repo->write('README.md', "# Fixture repo\n");
        $this->repo->git('add', 'README.md');
        $this->repo->git('commit', '-m', 'init');
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->repo->remove();
    }

    #[Test]
    public function passesWhenNothingChangedSinceBase(): void
    {
        $process = $this->repo->runGate([$this->repo->headSha()]);

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('проверять нечего', $process->getOutput());
    }

    #[Test]
    public function codeBranchPassesWhenMarkerIsTheLastCommit(): void
    {
        $base = $this->baseShaAfterCodeAndMarkerCommits();

        $process = $this->repo->runGate([$base]);

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('правки кода', $process->getOutput());
        self::assertStringContainsString('Локальный make check подтверждён', $process->getOutput());
        // Честная строка о том, что остаётся на сервере (директива: гейт не
        // повторяет средовые CI-проверки).
        self::assertStringContainsString('точный PHP 8.4.1', $process->getOutput());
        self::assertStringContainsString('скан текста PR на секреты', $process->getOutput());
    }

    #[Test]
    public function rejectsCodeChangesWhenMarkerIsMissing(): void
    {
        $base = $this->repo->headSha();
        $this->repo->commitFile('src/New.php', "<?php\n", 'feat: code without marker');

        $process = $this->repo->runGate([$base]);

        self::assertSame(1, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString('.make-check.json отсутствует', $process->getOutput());
        self::assertStringContainsString('пуш заблокирован', $process->getOutput() . $process->getErrorOutput());
    }

    #[Test]
    public function rejectsCodeChangesWhenMarkerIsNotTheLastCommit(): void
    {
        // Инцидент PR #582: любой коммит после маркерного (включая todo/docs)
        # ломает след: local-check-proof сравнивает поле маркера с HEAD^.
        $base = $this->baseShaAfterCodeAndMarkerCommits();
        $this->repo->commitFile('todo/NOTE.md', "note\n", 'docs: todo commit after marker');

        $process = $this->repo->runGate([$base]);

        self::assertSame(1, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString('Маркер ссылается на', $process->getOutput());
        self::assertStringContainsString('пуш заблокирован', $process->getOutput() . $process->getErrorOutput());
    }

    #[Test]
    public function rejectsTodoOnlyChangesWithBrokenLink(): void
    {
        $this->repo->linkVendor();
        $base = $this->repo->headSha();
        $this->repo->commitFile('todo/TASK-broken.todo.md', self::BROKEN_LINK_TODO_CARD, 'docs: broken link card');

        $process = $this->repo->runGate([$base]);

        self::assertSame(1, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString('правки только docs/todo', $process->getOutput());
        self::assertStringContainsString('broken local markdown link', $process->getOutput());
        self::assertStringContainsString('исправь карточки задач', $process->getErrorOutput());
        self::assertStringContainsString('пуш заблокирован', $process->getErrorOutput());
    }

    #[Test]
    public function passesTodoOnlyChangesWithValidCard(): void
    {
        $this->repo->linkVendor();
        $base = $this->repo->headSha();
        $this->repo->commitFile('todo/TASK-valid.todo.md', self::VALID_TODO_CARD, 'docs: valid card');

        $process = $this->repo->runGate([$base]);

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('правки только docs/todo', $process->getOutput());
        self::assertStringContainsString('Локальная заслонка: пройдено.', $process->getOutput());
    }

    #[Test]
    public function warnsAboutUncommittedChangesWithoutChangingExitCode(): void
    {
        // CR-2: классификация и проверки смотрят только коммиты BASE...HEAD,
        // поэтому гейт обязан предупреждать о незакоммиченных правках, не меняя
        // код выхода (ревью: «пройдено по пустому диффу» не должно быть тихим).
        $this->repo->linkVendor();
        $base = $this->repo->headSha();
        $this->repo->commitFile('todo/TASK-valid.todo.md', self::VALID_TODO_CARD, 'docs: valid card');
        $this->repo->write('docs/DRAFT.md', "draft, not committed\n");

        $process = $this->repo->runGate([$base]);

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('незакоммиченные изменения', $process->getErrorOutput());
        self::assertStringContainsString('Локальная заслонка: пройдено.', $process->getOutput());
    }

    #[Test]
    public function mixedCodeAndDocsChangesFollowTheCodeBranch(): void
    {
        // Смешанный набор (код + docs/todo) классифицируется как «код»: любой
        // кодовый файл в выборке включает ветку следа маркера, валидаторы
        // docs/todo не запускаются — ровно как CI job local-check.
        $capture = $this->repo->root . '/capture.txt';
        $this->writeStubTools($capture);
        $base = $this->repo->headSha();
        $this->repo->commitFile('src/Feature.php', "<?php\n", 'feat: code');
        $this->repo->commitFile('todo/NOTE.md', "note\n", 'docs: note');

        $process = $this->repo->runGate([$base]);

        self::assertSame(1, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString('правки кода', $process->getOutput());
        self::assertStringContainsString('.make-check.json отсутствует', $process->getOutput());
        self::assertFileDoesNotExist($capture, 'в смешанном наборе валидаторы docs/todo не запускаются');
    }

    #[Test]
    public function docsBranchRunsTheExactMakeCheckCommands(): void
    {
        $capture = $this->repo->root . '/capture.txt';
        $this->writeStubTools($capture);
        $base = $this->repo->headSha();
        $this->repo->commitFile('docs/NOTE.md', "note\n", 'docs: note');

        $process = $this->repo->runGate([$base]);

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $invocations = (string) file_get_contents($capture);
        $expected = [
            // Ровно те команды, что в make check (Makefile: validate-todo, md-links).
            'TODO_MD_STUB validate todo --exclude=backlog,cancelled,done',
            'MD_LINKS_STUB',
        ];
        self::assertSame($expected, array_map('trim', explode("\n", trim($invocations))));
    }

    #[Test]
    public function codeBranchInvokesLocalCheckProofWithBaseShaAndPropagatesExitCode(): void
    {
        $capture = $this->repo->root . '/proof-capture.txt';
        $this->repo->writeExecutable('bin/local-check-proof', sprintf(
            "#!/bin/sh\nprintf '%%s\\n' \"PROOF_STUB $*\" >> %s\nexit \${GATE_STUB_PROOF_EXIT:-0}\n",
            var_export($capture, true),
        ));
        $base = $this->repo->headSha();
        $this->repo->commitFile('src/New.php', "<?php\n", 'feat: code');

        $process = $this->repo->runGate([$base]);

        self::assertSame(0, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString('PROOF_STUB ' . $base, (string) file_get_contents($capture));

        $failing = $this->repo->runGate([$base], ['GATE_STUB_PROOF_EXIT' => '3']);
        self::assertSame(3, $failing->getExitCode(), 'код выхода local-check-proof должен пробрасываться');
    }

    #[Test]
    public function verbosePrintsCommandsAndNormalOutputDoesNot(): void
    {
        $capture = $this->repo->root . '/capture.txt';
        $this->writeStubTools($capture);
        $base = $this->repo->headSha();
        $this->repo->commitFile('docs/NOTE.md', "note\n", 'docs: note');

        $quiet = $this->repo->runGate([$base]);
        self::assertStringNotContainsString('+ php vendor/bin/todo-md', $quiet->getOutput());
        self::assertStringNotContainsString('+ php vendor/prikotov/coding-standard', $quiet->getOutput());

        $verbose = $this->repo->runGate([$base, '--verbose']);
        self::assertSame(0, $verbose->getExitCode(), $verbose->getOutput());
        self::assertStringContainsString('+ php vendor/bin/todo-md validate todo --exclude=backlog,cancelled,done', $verbose->getOutput());
        self::assertStringContainsString('+ php vendor/prikotov/coding-standard/bin/validate-md-links', $verbose->getOutput());
    }

    #[Test]
    public function reportsEachFailingDocsCheckAndBlocks(): void
    {
        $capture = $this->repo->root . '/capture.txt';
        $this->writeStubTools($capture, '1');
        $base = $this->repo->headSha();
        $this->repo->commitFile('docs/NOTE.md', "note\n", 'docs: note');

        $process = $this->repo->runGate([$base]);

        self::assertSame(1, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString('исправь карточки задач', $process->getErrorOutput());
        self::assertStringContainsString('исправь Markdown', $process->getErrorOutput());
        self::assertStringContainsString('пуш заблокирован', $process->getErrorOutput());
    }

    #[Test]
    public function failsWithFetchHintWhenBaseShaIsUnknown(): void
    {
        $process = $this->repo->runGate(['deadbeefdeadbeefdeadbeefdeadbeefdeadbeef']);

        self::assertSame(2, $process->getExitCode());
        self::assertStringContainsString('не найден локально', $process->getErrorOutput());
        self::assertStringContainsString('git fetch origin main', $process->getErrorOutput());
    }

    #[Test]
    public function failsWithHintWhenOriginMainIsNotFetched(): void
    {
        $process = $this->repo->runGate([]);

        self::assertSame(2, $process->getExitCode());
        self::assertStringContainsString('merge-base HEAD origin/main', $process->getErrorOutput());
        self::assertStringContainsString('git fetch origin main', $process->getErrorOutput());
    }

    #[Test]
    public function defaultsBaseToMergeBaseWithOriginMain(): void
    {
        $capture = $this->repo->root . '/capture.txt';
        $this->writeStubTools($capture);
        $this->repo->makeOriginMain($this->repo->headSha());
        $this->repo->commitFile('docs/NOTE.md', "note\n", 'docs: note');

        $process = $this->repo->runGate([]);

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('правки только docs/todo', $process->getOutput());
    }

    #[Test]
    public function unknownOptionIsAUsageError(): void
    {
        $process = $this->repo->runGate(['--nope']);

        self::assertSame(2, $process->getExitCode());
        self::assertStringContainsString('неизвестная опция', $process->getErrorOutput());
        self::assertStringContainsString('Использование', $process->getErrorOutput());
    }

    #[Test]
    public function secondBaseShaIsRejected(): void
    {
        $head = $this->repo->headSha();
        $process = $this->repo->runGate([$head, $head]);

        self::assertSame(2, $process->getExitCode());
        self::assertStringContainsString('лишний аргумент', $process->getErrorOutput());
    }

    #[Test]
    public function helpPrintsUsage(): void
    {
        $process = $this->repo->runGate(['--help']);

        self::assertSame(0, $process->getExitCode());
        self::assertStringContainsString('install-hooks', $process->getOutput());
        self::assertStringContainsString('BASE_SHA', $process->getOutput());
    }

    #[Test]
    public function makefileGateTargetInvokesTheGateScript(): void
    {
        $dryRun = new Process(['make', '-n', 'gate'], $this->projectRoot());
        $dryRun->mustRun();
        self::assertStringContainsString('bin/local-gate', $dryRun->getOutput());

        $withArguments = new Process(
            ['make', '-n', 'gate', 'BASE_SHA=abc123', 'GATE_ARGS=--verbose'],
            $this->projectRoot(),
        );
        $withArguments->mustRun();
        self::assertStringContainsString('bin/local-gate', $withArguments->getOutput());
        self::assertStringContainsString('abc123', $withArguments->getOutput());
        self::assertStringContainsString('--verbose', $withArguments->getOutput());
    }

    /**
     * Базовый сценарий «код + маркер последним коммитом»: HEAD^ = кодовый
     * коммит, поле маркера = HEAD^ — ровно то, что требует CI.
     */
    private function baseShaAfterCodeAndMarkerCommits(): string
    {
        $base = $this->repo->headSha();
        $this->repo->commitFile('src/Feature.php', "<?php\n", 'feat: feature');
        $codeSha = $this->repo->headSha();
        $this->repo->writeMarker($codeSha);
        $this->repo->stage('.make-check.json');
        $this->repo->git('commit', '-m', 'chore: marker');

        return $base;
    }

    private function writeStubTools(string $captureFile, string $exitCode = '0'): void
    {
        // Гейт вызывает валидаторы через `php <путь>` — заглушки обязаны быть
        // PHP-файлами (shell-заглушка печаталась бы как текст, не исполнялась).
        $this->writeStubTool('vendor/bin/todo-md', 'TODO_MD_STUB', $captureFile, 'GATE_STUB_TODO_EXIT', $exitCode);
        $this->writeStubTool(
            'vendor/prikotov/coding-standard/bin/validate-md-links',
            'MD_LINKS_STUB',
            $captureFile,
            'GATE_STUB_LINKS_EXIT',
            $exitCode,
        );
    }

    private function writeStubTool(
        string $path,
        string $label,
        string $captureFile,
        string $envVar,
        string $defaultExitCode,
    ): void {
        $body = '<?php' . "\n"
            . 'file_put_contents(' . var_export($captureFile, true) . ', ' . var_export($label . ' ', true)
            . " . implode(' ', array_slice(\$argv, 1)) . PHP_EOL, FILE_APPEND);" . "\n"
            . 'exit((int) (getenv(' . var_export($envVar, true) . ') ?: ' . var_export($defaultExitCode, true) . '));' . "\n";
        $this->repo->writeExecutable($path, $body);
    }

    private function projectRoot(): string
    {
        return dirname(__DIR__, 3);
    }
}
