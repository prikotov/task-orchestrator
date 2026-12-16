<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Bin;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Интеграционные тесты установщика хуков bin/local-gate install-hooks и самих
 * хуков (TASK-build-local-push-gate): создание в чистом репозитории,
 * идемпотентность, сохранение чужих хуков (commit-msg/pre-commit пакета
 * prikotov/git-workflow), правило маркера на pre-commit и вызов заслонки на
 * pre-push.
 */
#[CoversNothing]
final class LocalGateHooksTest extends TestCase
{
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
        // Дефолтная база заслонки: merge-base HEAD с origin/main.
        $this->repo->makeOriginMain($this->repo->headSha());
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->repo->remove();
    }

    #[Test]
    public function installerCreatesHooksInCleanRepo(): void
    {
        $process = $this->repo->installHooks();

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('pre-push — создан', $process->getOutput());
        self::assertStringContainsString('pre-commit — создан', $process->getOutput());

        $prePush = $this->repo->root . '/.git/hooks/pre-push';
        $preCommit = $this->repo->root . '/.git/hooks/pre-commit';
        self::assertFileExists($prePush);
        self::assertFileExists($preCommit);
        self::assertTrue(is_executable($prePush), 'pre-push должен быть исполняемым');
        self::assertTrue(is_executable($preCommit), 'pre-commit должен быть исполняемым');

        $prePushContent = (string) file_get_contents($prePush);
        self::assertStringContainsString('#!/bin/sh', $prePushContent);
        self::assertStringContainsString('bin/local-gate', $prePushContent);
        self::assertStringContainsString('task-orchestrator local-gate:pre-push', $prePushContent);

        $preCommitContent = (string) file_get_contents($preCommit);
        self::assertStringContainsString('task-orchestrator local-gate:pre-commit', $preCommitContent);
        self::assertStringContainsString('git diff --cached --name-only', $preCommitContent);
        self::assertStringContainsString('.make-check.json', $preCommitContent);
    }

    #[Test]
    public function installerIsIdempotent(): void
    {
        $this->repo->installHooks();
        $before = $this->hookContents();

        $second = $this->repo->installHooks();

        self::assertSame(0, $second->getExitCode(), $second->getOutput());
        self::assertStringContainsString('уже установлена, пропуск', $second->getOutput());
        self::assertSame($before, $this->hookContents(), 'повторная установка не должна менять файлы');
    }

    #[Test]
    public function installerPreservesForeignHooks(): void
    {
        // Чужие хуки — стиль пакета prikotov/git-workflow (bash + set -euo pipefail).
        $this->repo->writeExecutable('.git/hooks/pre-commit', "#!/usr/bin/env bash\nset -euo pipefail\necho foreign-commit-ran\n");
        $this->repo->writeExecutable('.git/hooks/pre-push', "#!/bin/sh\necho foreign-push-ran\n");

        $process = $this->repo->installHooks();

        self::assertSame(0, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString('чужое содержимое сохранено', $process->getOutput());

        $preCommit = (string) file_get_contents($this->repo->root . '/.git/hooks/pre-commit');
        self::assertStringContainsString('foreign-commit-ran', $preCommit, 'чужое содержимое должно остаться');
        self::assertStringContainsString('task-orchestrator local-gate:pre-commit', $preCommit);
        // Чужой shebang не затёрт.
        self::assertStringContainsString('#!/usr/bin/env bash', $preCommit);

        $prePush = (string) file_get_contents($this->repo->root . '/.git/hooks/pre-push');
        self::assertStringContainsString('foreign-push-ran', $prePush);
        self::assertStringContainsString('bin/local-gate', $prePush);

        // Чужая часть по-прежнему выполняется (наш блок дописан после неё).
        $run = $this->repo->runFixtureScript('.git/hooks/pre-commit');
        self::assertStringContainsString('foreign-commit-ran', $run->getOutput());
    }

    #[Test]
    public function foreignPreCommitWithStrictModeDoesNotBreakTheGateBlock(): void
    {
        // Реальный pre-commit проекта — bash с set -euo pipefail; маркерный
        // блок должен корректно работать и под этим режимом.
        $this->repo->writeExecutable('.git/hooks/pre-commit', "#!/usr/bin/env bash\nset -euo pipefail\necho foreign-commit-ran\n");
        $this->repo->installHooks();

        $this->repo->writeMarker($this->repo->headSha());
        $this->repo->write('docs/EXTRA.md', "extra\n");
        $this->repo->stage('.make-check.json', 'docs/EXTRA.md');

        $process = $this->repo->runFixtureScript('.git/hooks/pre-commit');

        self::assertSame(1, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('закоммить маркер отдельным', $process->getErrorOutput());
    }

    #[Test]
    public function preCommitRuleRejectsMarkerStagedWithOtherFiles(): void
    {
        $this->repo->installHooks();

        $this->repo->writeMarker($this->repo->headSha());
        $this->repo->write('docs/EXTRA.md', "extra\n");
        $this->repo->stage('.make-check.json', 'docs/EXTRA.md');

        $process = $this->repo->runFixtureScript('.git/hooks/pre-commit');

        self::assertSame(1, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString('.make-check.json попал в коммит вместе с другими файлами', $process->getErrorOutput());
        self::assertStringContainsString('закоммить маркер отдельным', $process->getErrorOutput());
    }

    #[Test]
    public function preCommitRuleAllowsMarkerStagedAlone(): void
    {
        $this->repo->installHooks();

        $this->repo->writeMarker($this->repo->headSha());
        $this->repo->stage('.make-check.json');

        $process = $this->repo->runFixtureScript('.git/hooks/pre-commit');

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
    }

    #[Test]
    public function preCommitRuleAllowsCommitsWithoutMarker(): void
    {
        $this->repo->installHooks();

        $this->repo->write('docs/PLAIN.md', "plain\n");
        $this->repo->stage('docs/PLAIN.md');

        $process = $this->repo->runFixtureScript('.git/hooks/pre-commit');

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
    }

    #[Test]
    public function prePushHookBlocksCodePushWithBrokenMarkerState(): void
    {
        $this->repo->installHooks();
        $this->repo->commitFile('src/Feature.php', "<?php\n", 'feat: code without marker');

        $process = $this->repo->runFixtureScript('.git/hooks/pre-push');

        self::assertSame(1, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('правки кода', $process->getOutput());
        self::assertStringContainsString('.make-check.json отсутствует', $process->getOutput());
        self::assertStringContainsString('пуш заблокирован', $process->getErrorOutput());
    }

    #[Test]
    public function prePushHookBlocksDocsOnlyPushWithBrokenCard(): void
    {
        // Полная цепочка: хук → заслонка → реальный validate-todo (симлинк vendor).
        $this->repo->linkVendor();
        $this->repo->installHooks();
        $this->repo->commitFile('docs/NOTE.md', "note\n", 'docs: note');
        $this->repo->commitFile('todo/TASK-broken.todo.md', "not a card: [битая](docs/nope.md)\n", 'docs: broken card');

        $process = $this->repo->runFixtureScript('.git/hooks/pre-push');

        self::assertSame(1, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('правки только docs/todo', $process->getOutput());
        self::assertStringContainsString('исправь карточки задач', $process->getErrorOutput());
    }

    #[Test]
    public function prePushHookPassesCleanState(): void
    {
        $this->repo->installHooks();

        $process = $this->repo->runFixtureScript('.git/hooks/pre-push');

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('проверять нечего', $process->getOutput());
    }

    #[Test]
    public function installerRefusesWhenHooksAreDisabledByHooksPath(): void
    {
        // Рецепт пуша бота (docs/guide/agent-identity.md): core.hooksPath=/dev/null.
        $this->repo->git('config', 'core.hooksPath', '/dev/null');

        $process = $this->repo->installHooks();

        self::assertSame(2, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('core.hooksPath=/dev/null', $process->getErrorOutput());
        self::assertStringContainsString('make gate', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->repo->root . '/.git/hooks/pre-push');
    }

    #[Test]
    public function installerHonorsCustomHooksPath(): void
    {
        // Нестандартный core.hooksPath (не /dev/null): git зовёт хуки из этого
        // пути, установщик ставит их туда и печатает замечание.
        $this->repo->git('config', 'core.hooksPath', 'githooks');

        $process = $this->repo->installHooks();

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('core.hooksPath=githooks', $process->getOutput());
        self::assertFileExists($this->repo->root . '/githooks/pre-push');
        self::assertFileExists($this->repo->root . '/githooks/pre-commit');
        self::assertStringContainsString(
            'bin/local-gate',
            (string) file_get_contents($this->repo->root . '/githooks/pre-push'),
        );
    }

    /**
     * @return array<string, string> содержимое установленных хуков
     */
    private function hookContents(): array
    {
        return [
            'pre-push' => (string) file_get_contents($this->repo->root . '/.git/hooks/pre-push'),
            'pre-commit' => (string) file_get_contents($this->repo->root . '/.git/hooks/pre-commit'),
        ];
    }
}
