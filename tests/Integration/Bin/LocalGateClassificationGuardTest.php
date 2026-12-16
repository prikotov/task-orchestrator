<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Bin;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Страж паритета классификации «код/документ» (ревью CR-1,
 * TASK-build-local-push-gate).
 *
 * 1. Литерал `code_pattern=` в bin/local-gate обязан быть текстовой копией
 *    строки `code=` из CI-скрипта bin/local-check-proof: расхождение означает,
 *    что заслонка пропустит пуш, который сервер (CI) посчитает кодовым.
 * 2. Параметризованная классификация: каждый член regex и типовые не-кодовые
 *    пути направляются в ожидаемую ветку заслонки — ловит и «выпавший»,
 *    и «лишний» член правила, а также порчу рантайм-извлечения паттерна.
 *
 * Один источник вместо копии отвергнут осознанно (см. комментарий в
 * bin/local-gate): рантайм-парсинг shell-строки хрупок и молча деградирует
 * в опасную сторону; страж даёт ту же защиту без риска во время исполнения.
 */
#[CoversNothing]
final class LocalGateClassificationGuardTest extends TestCase
{
    private ?LocalGateRepoFixture $repo = null;

    #[Override]
    protected function tearDown(): void
    {
        $this->repo?->remove();
    }

    #[Test]
    public function codePatternLiteralInGateMatchesLocalCheckProof(): void
    {
        $proofPattern = self::extractOnlyClassifierLine(
            self::scriptContent('local-check-proof'),
            '/^code=(.+)$/m',
            'bin/local-check-proof',
        );
        $gatePattern = self::extractOnlyClassifierLine(
            self::scriptContent('local-gate'),
            '/^code_pattern=(.+)$/m',
            'bin/local-gate',
        );

        self::assertSame(
            $proofPattern,
            $gatePattern,
            'Классификация «код/документ» в bin/local-gate расходится с bin/local-check-proof (CI): '
            . 'при изменении правила правь оба места.',
        );
    }

    #[DataProvider('filePathClassificationProvider')]
    #[Test]
    public function classifiesProbePathIntoExpectedGateBranch(string $path, string $expectedBranch): void
    {
        $repo = $this->fixture();
        $this->stubAllToolsExitZero();
        $base = $repo->headSha();
        $repo->commitFile($path, "classification probe\n", 'chore: classification probe');

        $process = $repo->runGate([$base]);

        self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        if ('code' === $expectedBranch) {
            self::assertStringContainsString('правки кода', $process->getOutput());
            self::assertStringNotContainsString('правки только docs/todo', $process->getOutput());
        } else {
            self::assertStringContainsString('правки только docs/todo', $process->getOutput());
            self::assertStringNotContainsString('правки кода', $process->getOutput());
        }
    }

    /**
     * Каждый член regex «кодового» файла (bin/local-check-proof, bin/local-gate)
     * и типовые не-кодовые пути.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function filePathClassificationProvider(): iterable
    {
        yield 'src/' => ['src/Module/AgentRunner/Runner.php', 'code'];
        yield 'apps/' => ['apps/console/src/Command/RunCommand.php', 'code'];
        yield 'tests/' => ['tests/Unit/Domain/SampleTest.php', 'code'];
        yield 'config/' => ['config/packages/framework.yaml', 'code'];
        yield 'bin/' => ['bin/console', 'code'];
        yield '.todo-md.php' => ['.todo-md.php', 'code'];
        yield 'Makefile' => ['Makefile', 'code'];
        yield 'composer.json' => ['composer.json', 'code'];
        yield 'composer.lock' => ['composer.lock', 'code'];
        yield 'phpunit.xml.dist' => ['phpunit.xml.dist', 'code'];
        yield 'psalm.xml' => ['psalm.xml', 'code'];
        yield 'phpcs.xml.dist' => ['phpcs.xml.dist', 'code'];
        yield 'phpmd.xml' => ['phpmd.xml', 'code'];
        yield 'depfile.yaml' => ['depfile.yaml', 'code'];
        yield '.coding-standard.php' => ['.coding-standard.php', 'code'];
        yield '.md-links.php' => ['.md-links.php', 'code'];
        yield 'phpstan.neon.dist' => ['phpstan.neon.dist', 'code'];
        yield 'phpmd.baseline.xml' => ['phpmd.baseline.xml', 'code'];
        yield 'docs/' => ['docs/guide/note.md', 'docs'];
        yield 'todo/' => ['todo/TASK-sample.todo.md', 'docs'];
        yield 'README.md' => ['README.md', 'docs'];
        yield '.gitignore' => ['.gitignore', 'docs'];
    }

    private function fixture(): LocalGateRepoFixture
    {
        if ($this->repo === null) {
            $this->repo = LocalGateRepoFixture::create();
            $this->repo->copyBinScript('local-gate');
            $this->repo->copyBinScript('local-check-proof');
            $this->repo->write('README.md', "# Fixture repo\n");
            $this->repo->git('add', 'README.md');
            $this->repo->git('commit', '-m', 'init');
        }

        return $this->repo;
    }

    /**
     * Заглушки вместо реальных инструментов: для классификации важна только
     * ветка маршрутизации, все проверки проходят (код выхода 0).
     */
    private function stubAllToolsExitZero(): void
    {
        $repo = $this->fixture();
        // bin/local-check-proof вызывается напрямую (sh); валидаторы — через
        // `php <файл>`, поэтому их заглушки обязаны быть PHP-файлами.
        $repo->writeExecutable('bin/local-check-proof', "#!/bin/sh\nexit 0\n");
        $repo->writeExecutable('vendor/bin/todo-md', "<?php\nexit(0);\n");
        $repo->writeExecutable('vendor/prikotov/coding-standard/bin/validate-md-links', "<?php\nexit(0);\n");
    }

    private static function scriptContent(string $name): string
    {
        $content = file_get_contents(dirname(__DIR__, 3) . '/bin/' . $name);
        self::assertNotFalse($content, 'Не удалось прочитать bin/' . $name . '.');

        return $content;
    }

    private static function extractOnlyClassifierLine(string $content, string $regex, string $file): string
    {
        $matched = preg_match_all($regex, $content, $matches);
        self::assertNotFalse($matched, 'Не удалось разобрать ' . $file . '.');
        self::assertSame(
            1,
            $matched,
            sprintf('Ожидалась ровно одна строка классификатора в %s, найдено: %d.', $file, $matched),
        );

        return trim($matches[1][0]);
    }
}
