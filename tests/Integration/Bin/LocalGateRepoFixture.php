<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Bin;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Изолированный git-репозиторий для интеграционных тестов bin/local-gate.
 *
 * Скрипты bin/ копируются в фикстуру, а не запускаются из проекта: заслонка
 * меняет рабочий каталог на корень своего расположения, поэтому запуск
 * оригинала из проекта трогал бы реальный репозиторий.
 *
 * Фикстуры размещаются вне системного /tmp (и других каталогов из SKIP_DIRS
 * validate-md-links): валидатор ссылок молча пропускает любые md-файлы, чей
 * абсолютный путь содержит «/tmp/», «/var/» и т.п., — на /tmp ссылочная ветка
 * заслонки проверялась бы неполно.
 */
final class LocalGateRepoFixture
{
    public readonly string $root;

    private function __construct(
        string $root,
        private readonly string $baseDir,
    ) {
        $this->root = $root;
    }

    public static function create(): self
    {
        $baseDir = self::baseDir();
        $root = $baseDir . '/local-gate-' . bin2hex(random_bytes(6));
        mkdir($root . '/bin', 0777, true);

        $fixture = new self($root, $baseDir);
        $fixture->git('init', '-b', 'main');
        $fixture->git('config', 'user.email', 'local-gate-test@example.local');
        $fixture->git('config', 'user.name', 'Local Gate Test');

        return $fixture;
    }

    public function remove(): void
    {
        $this->removeDirectory($this->root);
        @rmdir($this->baseDir);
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

    public function stage(string ...$relativePaths): void
    {
        $this->git('add', ...$relativePaths);
    }

    /**
     * Маркер .make-check.json в формате, который читает bin/local-check-proof.
     */
    public function writeMarker(string $checkedSha): void
    {
        $this->write(
            '.make-check.json',
            sprintf('{"commit":"%s","epoch":0,"utc":"1970-01-01 00:00:00"}%s', $checkedSha, PHP_EOL),
        );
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
        $source = $this->projectRoot() . '/bin/' . $name;
        $target = $this->root . '/bin/' . $name;
        copy($source, $target);
        chmod($target, 0755);
    }

    /**
     * Симлинк vendor на реальный vendor проекта: реальные todo-md и
     * validate-md-links запускаются из фикстуры (autoload резолвится по
     * реальному __DIR__ файла-прокси).
     *
     * Guard (ревью N-4): если в фикстуре уже есть vendor (файл или симлинк),
     * упадём вместо перезаписи — сочетание linkVendor() и записи заглушек в
     * vendor опасно: запись прошла бы сквозь симлинк и затёрла настоящий
     * vendor проекта.
     */
    public function linkVendor(): void
    {
        $target = $this->root . '/vendor';
        if (file_exists($target) || is_link($target)) {
            throw new RuntimeException(
                'vendor уже существует в фикстуре — симлинк не создаётся, '
                . 'чтобы записи в vendor/ не затерли настоящий vendor проекта.',
            );
        }
        symlink($this->projectRoot() . '/vendor', $target);
    }

    public function runFixtureScript(string $relativePath, array $arguments = [], array $env = []): Process
    {
        $process = new Process([$this->root . '/' . $relativePath, ...$arguments], $this->root);
        $process->setTimeout(120);
        $process->run(null, $env);

        return $process;
    }

    public function installHooks(): Process
    {
        return $this->runFixtureScript('bin/local-gate', ['install-hooks']);
    }

    public function runGate(array $arguments = [], array $env = []): Process
    {
        return $this->runFixtureScript('bin/local-gate', $arguments, $env);
    }

    private function run(array $command): Process
    {
        $process = new Process($command, $this->root);
        $process->setTimeout(120);

        return $process;
    }

    /**
     * Guard (ревью N-4): запись в фикстуру не должна проходить через симлинк
     * (например, vendor/bin/todo-md при vendor → настоящий vendor проекта):
     * иначе file_put_contents затрёт файл в реальном проекте.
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

    private static function baseDir(): string
    {
        $candidates = [
            getenv('RUNNER_TEMP') ?: null,
            self::projectRootStatic() . '/build/test-fixtures',
        ];

        foreach ($candidates as $candidate) {
            if (!is_string($candidate) || $candidate === '') {
                continue;
            }
            // SKIP_DIRS validate-md-links: «/tmp/», «/var/» и т.п. в абсолютном
            // пути делают md-файлы невидимыми для валидатора ссылок.
            if (self::pathIsHiddenFromMdLinks($candidate)) {
                continue;
            }
            if (!is_dir($candidate) && !mkdir($candidate, 0777, true) && !is_dir($candidate)) {
                continue;
            }
            if (is_writable($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException(
            'Не найден безопасный каталог фикстур local-gate: validate-md-links пропускает '
            . 'файлы с /tmp/ и /var/ в абсолютном пути.',
        );
    }

    private static function pathIsHiddenFromMdLinks(string $path): bool
    {
        foreach (['/tmp/', '/var/', '/vendor/', '/.git/', '/cache/', '/node_modules/'] as $skip) {
            if (str_contains($path . '/', $skip)) {
                return true;
            }
        }

        return false;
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
