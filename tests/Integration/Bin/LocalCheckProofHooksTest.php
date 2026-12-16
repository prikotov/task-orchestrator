<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Bin;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Интеграционные тесты локальной проверки перед пушем: pre-push-хук
 * (установка — Makefile-цель hooks-install) и bin/local-check-proof.
 *
 * Проверяются сценарии пуша: (а) правки кода без маркера .make-check.json —
 * блокируются; (б) правки только docs/todo — проходят (make check не
 * требуется); (в) маркер последним коммитом со ссылкой на HEAD^ — проходит;
 * (г) маркер последним, но со ссылкой на другой коммит (не родителя HEAD) —
 * блокируется; (д) репозиторий в пути с пробелом — проверка проходит
 * (кавычки в exec хука обязательны); плюс поведение установщика: создание,
 * идемпотентность, чужой хук не перезаписывается, отказ при отключённых
 * хуках (core.hooksPath=/dev/null), понятная ошибка при неопределённой базе
 * сравнения.
 *
 * bin/local-check-proof в фикстуре реальный; Makefile копируется из проекта,
 * цель hooks-install запускается настоящим make — проверяется фактическая
 * цепочка, а не имитация. Валидаторы validate-todo/md-links хук не вызывает
 * (они остаются в make check), поэтому симлинк vendor не нужен.
 */
#[CoversNothing]
final class LocalCheckProofHooksTest extends TestCase
{
    private LocalCheckProofRepoFixture $repo;

    #[Override]
    protected function setUp(): void
    {
        $this->bootRepo(LocalCheckProofRepoFixture::create());
    }

    /**
     * Полная подготовка фикстуры: скрипты проекта, стартовый коммит, origin/main.
     */
    private function bootRepo(LocalCheckProofRepoFixture $repo): void
    {
        $this->repo = $repo;
        $repo->copyBinScript('local-check-proof');
        $repo->copyProjectFile('Makefile', 'Makefile');
        $repo->write('README.md', "# Fixture repo\n");
        $repo->git('add', 'README.md');
        $repo->git('commit', '-m', 'init');
        // База хука по умолчанию: merge-base HEAD с origin/main.
        $repo->makeOriginMain($repo->headSha());
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->repo->remove();
    }

    private function installHook(): Process
    {
        $process = $this->repo->runMake('hooks-install');
        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        return $process;
    }

    private function hookPath(): string
    {
        return $this->repo->root . '/.git/hooks/pre-push';
    }

    private function runHook(?string $cwd = null): Process
    {
        return $this->repo->runFixtureScript('.git/hooks/pre-push', [], [], $cwd);
    }

    #[Test]
    public function installerCreatesHookInCleanRepo(): void
    {
        $process = $this->installHook();

        self::assertStringContainsString('pre-push хук создан', $process->getOutput());

        $hook = $this->hookPath();
        self::assertFileExists($hook);
        self::assertTrue(is_executable($hook), 'pre-push должен быть исполняемым');

        $content = (string) file_get_contents($hook);
        self::assertStringContainsString('#!/bin/sh', $content);
        self::assertStringContainsString('# task-orchestrator local-check-proof:pre-push', $content);
        self::assertStringContainsString('bin/local-check-proof', $content);
        self::assertStringContainsString('git merge-base HEAD origin/main', $content);
    }

    #[Test]
    public function installerIsIdempotent(): void
    {
        $this->installHook();
        $before = (string) file_get_contents($this->hookPath());

        $second = $this->installHook();

        self::assertStringContainsString('pre-push хук обновлён', $second->getOutput());
        self::assertSame($before, (string) file_get_contents($this->hookPath()), 'повторная установка не должна менять содержимое');
    }

    #[Test]
    public function installerDoesNotTouchForeignHook(): void
    {
        $foreign = "#!/bin/sh\necho foreign-push-ran\n";
        $this->repo->writeExecutable('.git/hooks/pre-push', $foreign);

        $process = $this->repo->runMake('hooks-install');

        self::assertSame(0, $process->getExitCode(), $process->getOutput());
        self::assertStringContainsString('не перезаписан', $process->getErrorOutput());
        self::assertSame($foreign, (string) file_get_contents($this->hookPath()), 'чужой хук должен остаться без изменений');

        $run = $this->repo->runFixtureScript('.git/hooks/pre-push');
        self::assertStringContainsString('foreign-push-ran', $run->getOutput());
    }

    #[Test]
    public function installerRefusesDisabledHooksPath(): void
    {
        // core.hooksPath=/dev/null — рецепт пуша бота (docs/guide/agent-identity.md):
        // при таком пуше хуки git не вызываются вовсе, поэтому установщик
        // отказывается писать хук и требует явный вызов проверки.
        $this->repo->git('config', 'core.hooksPath', '/dev/null');

        $process = $this->repo->runMake('hooks-install');

        self::assertSame(2, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('core.hooksPath=/dev/null', $process->getErrorOutput());
        self::assertStringContainsString('make local-check-proof', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->hookPath());
    }

    #[Test]
    public function prePushBlocksCodeChangeWithoutMarker(): void
    {
        $this->installHook();
        $this->repo->commitFile('src/Example.php', "<?php\n", 'feat: code change');

        $process = $this->runHook();

        self::assertSame(1, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('.make-check.json', $process->getOutput());
        self::assertStringContainsString('make check', $process->getOutput());
    }

    #[Test]
    public function prePushAllowsDocsOnlyChange(): void
    {
        $this->installHook();
        $this->repo->commitFile('docs/note.md', "note\n", 'docs: note');

        $process = $this->runHook();

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('make check не требуется', $process->getOutput());
    }

    #[Test]
    public function prePushAllowsMarkerAsLastCommitReferencingParent(): void
    {
        $this->installHook();
        $codeSha = $this->repo->commitFile('src/Example.php', "<?php\n", 'feat: code change');
        $this->repo->writeMarker($codeSha);
        $this->repo->stage('.make-check.json');
        $this->repo->git('commit', '-m', 'chore(check): refresh local check proof');

        $process = $this->runHook();

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('подтверждён', $process->getOutput());
    }

    #[Test]
    public function prePushRejectsMarkerNotReferencingParent(): void
    {
        $this->installHook();
        // Маркер записан на HEAD~2 (первый кодовый коммит) и закоммичен последним:
        // след «есть», но сверка checked_sha == HEAD^ обязана отклонить пуш.
        $staleSha = $this->repo->commitFile('src/First.php', "<?php\n", 'feat: first code change');
        $this->repo->commitFile('src/Second.php', "<?php\n", 'feat: second code change');
        $this->repo->writeMarker($staleSha);
        $this->repo->stage('.make-check.json');
        $this->repo->git('commit', '-m', 'chore(check): refresh local check proof');

        $process = $this->runHook();

        self::assertSame(1, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('Маркер ссылается на', $process->getOutput());
        self::assertStringContainsString('make check', $process->getOutput());
    }

    #[Test]
    public function prePushVerifiesMarkerInRepositoryPathWithSpaces(): void
    {
        // Репозиторий в пути с пробелом: кавычки в exec хука ("$root/...") и cd
        // в скрипте обязательны — без них shell разорвёт путь и хук упадёт.
        $this->repo->remove();
        $this->bootRepo(LocalCheckProofRepoFixture::create(
            LocalCheckProofRepoFixture::baseDir() . '/sp ace dir',
        ));

        $this->installHook();
        $codeSha = $this->repo->commitFile('src/Example.php', "<?php\n", 'feat: code change');
        $this->repo->writeMarker($codeSha);
        $this->repo->stage('.make-check.json');
        $this->repo->git('commit', '-m', 'chore(check): refresh local check proof');

        $process = $this->runHook();

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('подтверждён', $process->getOutput());
    }

    #[Test]
    public function prePushExplainsMissingBaseComparison(): void
    {
        $this->installHook();
        $this->repo->commitFile('docs/note.md', "note\n", 'docs: note');
        $this->repo->git('update-ref', '-d', 'refs/remotes/origin/main');

        $process = $this->runHook();

        self::assertSame(2, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('merge-base HEAD origin/main', $process->getErrorOutput());
        self::assertStringContainsString('git fetch origin main', $process->getErrorOutput());
    }

    #[Test]
    public function prePushWorksFromSubdirectory(): void
    {
        $this->installHook();
        $this->repo->commitFile('docs/note.md', "note\n", 'docs: note');

        $process = $this->runHook($this->repo->root . '/docs');

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
    }

    #[Test]
    public function prePushVerifiesMarkerFromSubdirectory(): void
    {
        $this->installHook();
        $codeSha = $this->repo->commitFile('src/Example.php', "<?php\n", 'feat: code change');
        $this->repo->writeMarker($codeSha);
        $this->repo->stage('.make-check.json');
        $this->repo->git('commit', '-m', 'chore(check): refresh local check proof');

        $process = $this->runHook($this->repo->root . '/src');

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        self::assertStringContainsString('подтверждён', $process->getOutput());
    }
}
