<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Bin;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Изолированный git-репозиторий для интеграционных тестов pre-push-хука и
 * bin/local-check-proof.
 *
 * Скрипты bin/ и Makefile копируются в фикстуру, а не запускаются из проекта:
 * локальные проверки должны работать в изолированном репозитории, не трогая
 * реальный.
 *
 * Фикстуры размещаются вне системного /tmp: рядом с проектом
 * (build/test-fixtures — в .gitignore) или в RUNNER_TEMP на CI.
 */
final class LocalCheckProofRepoFixture
{
    public readonly string $root;

    private function __construct(
        string $root,
    ) {
        $this->root = $root;
    }

    /**
     * @param string|null $baseDirectory переопределение базового каталога
     * (используется тестами, которым нужен особый путь — например, с пробелом
     * для проверки кавычек в хуке); null — стандартный baseDir().
     */
    public static function create(?string $baseDirectory = null): self
    {
        $baseDir = $baseDirectory ?? self::baseDir();
        $root = $baseDir . '/local-check-proof-' . bin2hex(random_bytes(6));
        mkdir($root . '/bin', 0777, true);

        $fixture = new self($root);
        $fixture->git('init', '-b', 'main');
        $fixture->git('config', 'user.email', 'local-check-proof-test@example.local');
        $fixture->git('config', 'user.name', 'Local Check Proof Test');

        return $fixture;
    }

    public function remove(): void
    {
        $this->removeDirectory($this->root);
        // Базовый каталог (build/test-fixtures, RUNNER_TEMP или подкаталог из
        // create()) общий для всех прогонов: rmdir убирает его, только если он
        // опустел; @ подавляет warning, когда там остались другие фикстуры.
        @rmdir(dirname($this->root));
    }

    /**
     * Git-команда в фикстуре; сбой теста — исключение (ожидается успех).
     */
    public function git(string ...$arguments): string
    {
        $process = $this->run(['git', ...$arguments]);
        $process->mustRun();

        return $process->getOutput();
    }

    public function write(string $relativePath, string $content): void
    {
        $this->assertPathDoesNotCrossSymlink($relativePath);
        $path = $this->root . '/' . $relativePath;
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents($path, $content);
    }

    public function writeExecutable(string $relativePath, string $body): void
    {
        $this->write($relativePath, $body);
        chmod($this->root . '/' . $relativePath, 0755);
    }

    public function commitFile(string $relativePath, string $content, string $subject): string
    {
        $this->write($relativePath, $content);
        $this->git('add', $relativePath);
        $this->git('commit', '-m', $subject);

        return $this->headSha();
    }

    /**
     * Финальный коммит PR с трейлером Local-Check-Proof в теле сообщения
     * (TASK-build-local-check-proof-trailer: доказательство локального
     * make check живёт в коммите, а не в файле .make-check.json). Трейлер
     * передаётся вторым -m — попадает в тело, а не в subject (трейлер в
     * subject не принимается), и потому проверяет построчный поиск по телу.
     * Возвращает sha коммита.
     */
    public function commitTrailer(string $checkedSha, string $subject = 'docs(todo): refresh local check proof'): string
    {
        $this->git('commit', '--allow-empty', '-m', $subject, '-m', sprintf('Local-Check-Proof: %s', $checkedSha));

        return $this->headSha();
    }

    public function headSha(): string
    {
        return trim($this->git('rev-parse', 'HEAD'));
    }

    /**
     * Имитация полученного origin/main без реального сетевого remote.
     */
    public function makeOriginMain(string $sha): void
    {
        $this->git('update-ref', 'refs/remotes/origin/main', $sha);
    }

    public function copyBinScript(string $name): void
    {
        $this->copyProjectFile('bin/' . $name, 'bin/' . $name);
    }

    public function copyProjectFile(string $sourceRelativePath, string $targetRelativePath): void
    {
        $source = $this->projectRoot() . '/' . $sourceRelativePath;
        $target = $this->root . '/' . $targetRelativePath;
        copy($source, $target);
        chmod($target, 0755);
    }

    public function runFixtureScript(string $relativePath, array $arguments = [], array $env = [], ?string $cwd = null): Process
    {
        $process = new Process([$this->root . '/' . $relativePath, ...$arguments], $cwd ?? $this->root);
        $process->setTimeout(120);
        $process->run(null, $env);

        return $process;
    }

    public function runMake(string ...$arguments): Process
    {
        $process = new Process(['make', ...$arguments], $this->root);
        $process->setTimeout(120);
        $process->run();

        return $process;
    }

    private function run(array $command): Process
    {
        $process = new Process($command, $this->root);
        $process->setTimeout(120);

        return $process;
    }

    /**
     * Guard: запись в фикстуру не должна проходить через симлинк
     * (иначе file_put_contents затрёт файл в реальном проекте).
     */
    private function assertPathDoesNotCrossSymlink(string $relativePath): void
    {
        $segments = explode('/', $relativePath);
        array_pop($segments); // последний сегмент — сам файл, промежуточные — каталоги
        $prefix = $this->root;
        foreach ($segments as $segment) {
            $prefix .= '/' . $segment;
            if (is_link($prefix)) {
                throw new RuntimeException(sprintf(
                    'Запись %s прошла бы через симлинк %s — откажено, чтобы не трогать файлы вне фикстуры.',
                    $relativePath,
                    $prefix,
                ));
            }
        }
    }

    private function projectRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * Базовый каталог фикстур: RUNNER_TEMP на CI или build/test-fixtures рядом
     * с проектом (вне системного /tmp). Публичен: тесты создают в нём
     * подкаталоги с особыми путями (см. create()).
     */
    public static function baseDir(): string
    {
        $candidates = [
            getenv('RUNNER_TEMP') ?: null,
            self::projectRootStatic() . '/build/test-fixtures',
        ];

        foreach ($candidates as $candidate) {
            if (!is_string($candidate) || $candidate === '') {
                continue;
            }
            if (!is_dir($candidate) && !mkdir($candidate, 0777, true) && !is_dir($candidate)) {
                continue;
            }
            if (is_writable($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException('Не найден безопасный каталог фикстур local-check-proof.');
    }

    private static function projectRootStatic(): string
    {
        return dirname(__DIR__, 3);
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $items = scandir($path) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $full = $path . '/' . $item;
            if (is_dir($full) && !is_link($full)) {
                $this->removeDirectory($full);
            } else {
                unlink($full);
            }
        }
        rmdir($path);
    }
}
