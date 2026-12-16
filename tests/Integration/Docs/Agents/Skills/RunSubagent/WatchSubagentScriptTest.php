<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Docs\Agents\Skills\RunSubagent;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

#[CoversNothing]
final class WatchSubagentScriptTest extends TestCase
{
    private string $tempDir;
    private string $fakeBinDir;
    private string $roleFile;
    private string $piRoleFile;
    private string $chainsConfig;
    private string $runnerCaptureFile;
    private string $argsCaptureFile;
    private string $stdinCaptureFile;

    protected function setUp(): void
    {
        $tempDir = sys_get_temp_dir() . '/watch-subagent-test-' . bin2hex(random_bytes(6));
        mkdir($tempDir, 0777, true);

        $this->tempDir = $tempDir;
        $this->fakeBinDir = $tempDir . '/bin';
        $this->roleFile = $tempDir . '/backend_developer_levsha.ru.md';
        $this->piRoleFile = $tempDir . '/team_lead_alex.ru.md';
        $this->chainsConfig = $tempDir . '/chains.yaml';
        $this->runnerCaptureFile = $tempDir . '/runner.txt';
        $this->argsCaptureFile = $tempDir . '/args.txt';
        $this->stdinCaptureFile = $tempDir . '/stdin.txt';

        mkdir($this->fakeBinDir, 0777, true);
        file_put_contents($this->roleFile, "# Test role\n");
        file_put_contents($this->piRoleFile, "# Test pi role\n");
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  role_low:
    command: [codex, exec, --json, --model, low-model, -c, 'model_reasoning_effort="low"']
  role_high:
    command: [codex, exec, --json, --model, high-model, -c, 'model_reasoning_effort="high"']
roles:
  backend_developer_levsha:
    commands_by_complexity:
      C1: role_low
      C4: role_high
    command:
      - codex
      - exec
      - --json
      - --model
      - role-model
      - -c
      - 'model_reasoning_effort="xhigh"'
      - -c
      - model_instructions_file=@system-prompt
      - -c
      - 'developer_instructions=@append-system-prompt'
  team_lead_alex:
    command:
      - pi
      - --mode
      - json
      - -p
      - --provider
      - zai
      - --model
      - pi-role-model
      - --thinking
      - high
      - --system-prompt
      - "@system-prompt"
      - --append-system-prompt
      - "@append-system-prompt"
YAML);

        $this->writeFakeRunner('pi');
        $this->writeFakeRunner('codex');
        $this->writeFakeRunner('fakeworker');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    #[Test]
    public function usesRoleCommandProfileWhenRunnerModelAndReasoningAreNotExplicit(): void
    {
        $this->runScript();

        self::assertSame('codex', trim((string) file_get_contents($this->runnerCaptureFile)));

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model role-model', $args);
        self::assertStringContainsString('model_reasoning_effort="xhigh"', $args);
    }

    #[Test]
    public function selectsCommandProfileByExplicitComplexity(): void
    {
        $this->runScript(arguments: ['--complexity', 'C4']);

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model high-model', $args);
        self::assertStringContainsString('model_reasoning_effort="high"', $args);
    }

    #[Test]
    public function failsFastWhenNeitherTaskIdNorComplexityIsProvided(): void
    {
        // injectDefaultComplexity: false — проверяем именно отсутствие обоих флагов.
        $process = $this->runScript(expectSuccess: false, injectDefaultComplexity: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('не задан уровень сложности', $process->getErrorOutput());
        self::assertStringContainsString('--task-id', $process->getErrorOutput());
        self::assertStringContainsString('--complexity', $process->getErrorOutput());
        // Ошибка до старта раннера: фейковый агент не должен быть запущен.
        self::assertFileDoesNotExist($this->runnerCaptureFile);
    }

    #[Test]
    public function failsFastWhenComplexityFormatIsInvalid(): void
    {
        $process = $this->runScript(
            arguments: ['--complexity', 'C9'],
            expectSuccess: false,
        );

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('C0-C5', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile);
        // Сообщение печатает bash-слой: --complexity валидируется до запуска
        // PHP-фрагмента, ветка фрагмента «Invalid complexity … expected C0-C5»
        // из CLI недостижима (CR-4 ревью 2026-12-16). Утверждения на перевод
        // строки здесь неуместны: задача TASK-techdebt-watch-subagent-literal-newline
        // касается только сообщений фрагмента (их проверяют тесты, реально
        // доходящие до него — failsFastWhenTask*), а bash-echo всегда завершает
        // строку настоящим «\n» и на старом коде — такие ассерты не
        // дискриминируют фикс.
    }

    #[Test]
    public function logsResolvedComplexitySourceAndTaskIdInRunStart(): void
    {
        $logDir = $this->tempDir . '/logs';

        $this->runScript(
            arguments: ['--complexity', 'C4'],
            env: ['WATCH_LOG_DIR' => $logDir],
        );

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        self::assertStringContainsString(
            'complexity=C4 source=explicit task_id=<none>',
            (string) file_get_contents($runLog),
        );
    }

    #[Test]
    public function watchLogAreaIsolatesDefaultLogDirectory(): void
    {
        // Изоляция областей (TASK-techdebt-watch-subagent-signal-attribution):
        // при дефолтном пути (без WATCH_LOG_DIR) фикс-дефолт WATCH_LOG_AREA=tests
        // направляет тестовые запуски в var/log/watch-subagent-tests/ — они не
        // смешиваются с боевыми в var/log/watch-subagent/.
        $projectRoot = dirname(__DIR__, 6);
        $defaultLogDir = $projectRoot . '/var/log/watch-subagent';
        $testsLogDir = $projectRoot . '/var/log/watch-subagent-tests';

        $this->runScript();

        $runLog = $this->findLatestRunLog($testsLogDir);
        self::assertNotNull($runLog, 'run log must live in the isolated tests area');

        // В боевом каталоге нет каталога этого запуска (basename == run-id).
        $runId = basename(dirname($runLog));
        self::assertStringContainsString(
            'watch_pid=',
            (string) file_get_contents($runLog),
            'RUN START must attribute the watch process',
        );
        self::assertFalse(
            is_dir($defaultLogDir . '/' . $runId),
            'test run must not create a directory in the default (production) log area',
        );
        // Изолированный каталог убираем за собой (остальные прогонные каталоги
        // других тестов не трогаем: возможен параллельный прогон).
        $this->removeDirectory($testsLogDir . '/' . $runId);
    }

    #[Test]
    public function watchLogDirTakesPrecedenceOverWatchLogArea(): void
    {
        // Явное переопределение сильнее маркера области: при заданном
        // WATCH_LOG_DIR переменная WATCH_LOG_AREA игнорируется (не дописывается
        // к пути) — контракту приоритетов из части 1.
        $logDir = $this->tempDir . '/logs';
        $projectRoot = dirname(__DIR__, 6);
        $areaLogDir = $projectRoot . '/var/log/watch-subagent-ignored-area';

        $this->runScript(env: ['WATCH_LOG_DIR' => $logDir, 'WATCH_LOG_AREA' => 'ignored-area']);

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run log must live in the explicit WATCH_LOG_DIR');
        self::assertFalse(is_dir($areaLogDir), 'WATCH_LOG_AREA must not be appended to explicit WATCH_LOG_DIR');
    }

    #[Test]
    public function externalTermIsLoggedWithSignalAndReason(): void
    {
        // Атрибуция внешнего сигнала (часть 1): TERM на watch-процесс — в
        // RUN SUMMARY фиксируется reason=external_signal и signal=TERM, а
        // RUN START содержит PPID-контекст (watch_pid/parent_pid/parent_cmd).
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['-s', '10', '-m', '30', '-t', '30'],
            env: [
                'WATCH_LOG_DIR' => $logDir,
                'FAKE_RUNNER_HANG' => '1',
            ],
            stallTimeout: null,
            softTimeout: null,
            hardTimeout: null,
            processTimeout: 30.0,
            async: true,
        );

        // Дождаться старта логирования (RUN START пишет watch_pid), затем
        // послать внешний TERM именно watch-процессу.
        $deadline = microtime(true) + 5.0;
        do {
            usleep(50_000);
            $runLog = $this->findLatestRunLog($logDir);
            $started = $runLog !== null && str_contains((string) file_get_contents($runLog), 'watch_pid=');
        } while (!$started && microtime(true) < $deadline);
        self::assertNotNull($runLog, 'run log must exist before the signal');

        posix_kill($process->getPid(), SIGTERM);
        $process->wait();

        self::assertSame(143, $process->getExitCode(), $process->getErrorOutput());
        $log = (string) file_get_contents((string) $runLog);
        self::assertStringContainsString('watch_pid=', $log);
        self::assertStringContainsString('parent_pid=', $log);
        self::assertStringContainsString('=== RUN SUMMARY ===', $log);
        self::assertStringContainsString('reason=external_signal', $log);
        self::assertStringContainsString('signal=TERM', $log);
    }

    #[Test]
    public function usesConsumerProjectRoleProfileWhenInstalledThroughComposer(): void
    {
        $consumerRoot = $this->tempDir . '/consumer';
        // Отличие от каноничной фикстуры installConsumerProject: роль
        // потребителя использует system_prompt_file и собственный тир —
        // проверяем резолв промпта и тира от PROJECT_ROOT потребителя, а не
        // от каталога пакета в vendor.
        $consumerChainsYaml = <<<'YAML'
command_profiles:
  consumer_high:
    command:
      - codex
      - exec
      - --json
      - --model
      - consumer-high
      - -c
      - 'model_reasoning_effort="high"'
      - -c
      - model_instructions_file=@system-prompt
roles:
  backend_developer_levsha:
    system_prompt_file: config/prompts/subagent/base_system.md
    commands_by_complexity:
      C4: consumer_high
    command:
      - codex
      - exec
      - --json
      - --model
      - consumer-model
      - -c
      - 'model_reasoning_effort="medium"'
YAML;

        $this->installConsumerProject(
            $consumerRoot,
            $consumerChainsYaml,
            'TASK-consumer',
            "---\ncomplexity: C4\n---\n",
        );
        mkdir($consumerRoot . '/config/prompts/subagent', 0777, true);
        file_put_contents($consumerRoot . '/config/prompts/subagent/base_system.md', "Consumer base system prompt.\n");

        $process = $this->runConsumerScript(
            $consumerRoot,
            'TASK-consumer',
            prompt: 'Consumer project profile',
        );

        self::assertTrue($process->isSuccessful(), $process->getErrorOutput() . $process->getOutput());
        self::assertSame('codex', trim((string) file_get_contents($this->runnerCaptureFile)));

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model consumer-high', $args);
        self::assertStringContainsString('model_reasoning_effort="high"', $args);
        // Единый базовый промпт: roles.<role>.system_prompt_file резолвится от
        // PROJECT_ROOT проекта-потребителя, а не от каталога пакета в vendor.
        self::assertStringContainsString(
            'model_instructions_file=' . $consumerRoot . '/config/prompts/subagent/base_system.md',
            $args,
        );

        // Источник уровня — файл задачи: в RUN START фиксируются резолв-уровень,
        // источник и идентификатор задачи (сквозная проверка вывода PHP-блока).
        $runLog = $this->findLatestRunLog($consumerRoot . '/var/log');
        self::assertNotNull($runLog);
        self::assertStringContainsString(
            'complexity=C4 source=task-file task_id=TASK-consumer',
            (string) file_get_contents($runLog),
        );
    }

    #[Test]
    public function resolvesDefaultC3WhenTaskFileHasNoComplexityField(): void
    {
        // Решение владельца (2026-12-06): файл задачи без поля complexity —
        // запуск продолжается на умолчании C3 (не молчаливый C0 и не отказ).
        $taskId = 'TASK-no-field';

        $this->runScriptWithConsumerTask($taskId, "---\ntitle: No complexity field\n---\nBody without the field.\n");

        self::assertSame('codex', trim((string) file_get_contents($this->runnerCaptureFile)));
        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model mid-model', $args);
        self::assertStringContainsString('model_reasoning_effort="medium"', $args);

        // Источник уровня — default: прежний дефект давал
        // complexity=C0 source=task-file.
        $runLog = $this->findLatestRunLog($this->consumerTaskDir($taskId) . '/var/log');
        self::assertNotNull($runLog);
        self::assertStringContainsString(
            'complexity=C3 source=default task_id=' . $taskId,
            (string) file_get_contents($runLog),
        );
    }

    #[Test]
    public function resolvesDefaultC3WhenComplexityFieldIsEmptyAtTaskFileEnd(): void
    {
        // Пустое поле в самом конце файла приравнено к отсутствующему.
        $taskId = 'TASK-empty-at-end';

        $this->runScriptWithConsumerTask($taskId, "---\ntitle: Empty complexity\ncomplexity:\n");

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model mid-model', $args);

        $runLog = $this->findLatestRunLog($this->consumerTaskDir($taskId) . '/var/log');
        self::assertNotNull($runLog);
        self::assertStringContainsString(
            'complexity=C3 source=default task_id=' . $taskId,
            (string) file_get_contents($runLog),
        );
    }

    #[Test]
    public function resolvesDefaultC3WhenComplexityFieldIsEmptyBeforeFrontMatterDelimiter(): void
    {
        // Раньше этот случай давал вводящее в заблуждение
        // `Invalid complexity "---"`: `\s*` в шаблоне пересекал границу строки
        // и захватывал разделитель front matter как «значение».
        $taskId = 'TASK-empty-before-delimiter';

        $process = $this->runScriptWithConsumerTask($taskId, "---\ncomplexity:\n---\nBody.\n");

        self::assertStringNotContainsString('Invalid complexity', $process->getErrorOutput());
        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model mid-model', $args);

        $runLog = $this->findLatestRunLog($this->consumerTaskDir($taskId) . '/var/log');
        self::assertNotNull($runLog);
        self::assertStringContainsString(
            'complexity=C3 source=default task_id=' . $taskId,
            (string) file_get_contents($runLog),
        );
    }

    #[Test]
    public function resolvesDefaultC3WhenLevelLikeTokenFollowsEmptyFieldOnNextLine(): void
    {
        // Асимметрия шаблонов (ревью Локи №1(а), Пуаро R-1): раньше первый
        // шаблон (`\s*`) пересекал границу строки и читал `C2` со следующей
        // строки как task-file. Теперь оба шаблона line-safe (как эталонный
        // парсер TaskComplexityResolverService): пустое поле = отсутствующее,
        // независимо от содержимого следующей строки — default C3.
        $taskId = 'TASK-empty-next-line-level';

        $this->runScriptWithConsumerTask($taskId, "---\ncomplexity:\nC2\n---\nBody.\n");

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model mid-model', $args);

        $runLog = $this->findLatestRunLog($this->consumerTaskDir($taskId) . '/var/log');
        self::assertNotNull($runLog);
        self::assertStringContainsString(
            'complexity=C3 source=default task_id=' . $taskId,
            (string) file_get_contents($runLog),
        );
    }

    #[Test]
    public function resolvesDefaultC3WhenForeignTokenFollowsEmptyFieldOnNextLine(): void
    {
        // Симметричный угол (ревью Локи №1(а), Пуаро R-1): посторонний токен на
        // следующей строке за пустым полем не делает поле «невалидным» — до
        // сужения шаблонов этот случай давал отказ `Invalid complexity "abc"`;
        // теперь оба угла ведут себя одинаково: поле пустое = отсутствующее.
        $taskId = 'TASK-empty-next-line-foreign';

        $process = $this->runScriptWithConsumerTask($taskId, "---\ncomplexity:\nabc\n---\nBody.\n");

        self::assertStringNotContainsString('Invalid complexity', $process->getErrorOutput());
        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model mid-model', $args);

        $runLog = $this->findLatestRunLog($this->consumerTaskDir($taskId) . '/var/log');
        self::assertNotNull($runLog);
        self::assertStringContainsString(
            'complexity=C3 source=default task_id=' . $taskId,
            (string) file_get_contents($runLog),
        );
    }

    #[Test]
    public function resolvesDefaultC3WhenFieldIsOnlyInBody(): void
    {
        // Контракт парсинга (2026-12-15, TASK-fix-complexity-input-contract):
        // поле complexity читается только из YAML front matter — строка в теле
        // документа (цитата чужой шапки, пример) не читается, работает умолчание
        // C3 (решение владельца 2026-12-06).
        $taskId = 'TASK-body-only-field';

        $this->runScriptWithConsumerTask(
            $taskId,
            "---\ntitle: No field in front matter\n---\nBody.\n\ncomplexity: C4\n",
        );

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model mid-model', $args);

        $runLog = $this->findLatestRunLog($this->consumerTaskDir($taskId) . '/var/log');
        self::assertNotNull($runLog);
        self::assertStringContainsString(
            'complexity=C3 source=default task_id=' . $taskId,
            (string) file_get_contents($runLog),
        );
    }

    #[Test]
    public function resolvesDefaultC3WhenTaskFileHasNoFrontMatter(): void
    {
        // Файл без front matter (нет разделителей ---): блок не определён,
        // поле в теле не читается — тот же путь умолчания C3, что и у файла
        // с пустым полем в шапке (симметрично отсутствию поля).
        $taskId = 'TASK-no-front-matter';

        $this->runScriptWithConsumerTask($taskId, "# Task without front matter\n\nBody.\n\ncomplexity: C4\n");

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model mid-model', $args);

        $runLog = $this->findLatestRunLog($this->consumerTaskDir($taskId) . '/var/log');
        self::assertNotNull($runLog);
        self::assertStringContainsString(
            'complexity=C3 source=default task_id=' . $taskId,
            (string) file_get_contents($runLog),
        );
    }

    #[Test]
    public function selectsTaskFileComplexityWhenFieldIsValid(): void
    {
        $taskId = 'TASK-valid-field';

        $this->runScriptWithConsumerTask($taskId, "---\ncomplexity: C4\n---\nBody.\n");

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model high-model', $args);
        self::assertStringContainsString('model_reasoning_effort="high"', $args);

        $runLog = $this->findLatestRunLog($this->consumerTaskDir($taskId) . '/var/log');
        self::assertNotNull($runLog);
        self::assertStringContainsString(
            'complexity=C4 source=task-file task_id=' . $taskId,
            (string) file_get_contents($runLog),
        );
    }

    #[Test]
    public function readsValidComplexityFieldWithCrlfAndTabPadding(): void
    {
        // Line-safe шаблоны сохраняют совместимость валидного поля с CRLF и
        // табами (`[ \t]*\r?$` — матрица «поле есть и валидно — без изменений»;
        // раньше эта совместимость обеспечивалась пересекающим строку `\s*`).
        $taskId = 'TASK-valid-crlf-tabs';

        $this->runScriptWithConsumerTask($taskId, "---\r\ncomplexity:\tC2\t\r\n---\r\nBody.\r\n");

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model low-model', $args);

        $runLog = $this->findLatestRunLog($this->consumerTaskDir($taskId) . '/var/log');
        self::assertNotNull($runLog);
        self::assertStringContainsString(
            'complexity=C2 source=task-file task_id=' . $taskId,
            (string) file_get_contents($runLog),
        );
    }

    #[Test]
    public function failsFastWhenTaskComplexityFieldIsInvalid(): void
    {
        // Невалидное непустое поле — прежний отказ (текст и exit-код не менялись).
        $taskId = 'TASK-invalid-field';

        $process = $this->runScriptWithConsumerTask(
            $taskId,
            "---\ncomplexity: abc\n---\nBody.\n",
            expectSuccess: false,
        );

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString(
            'Invalid complexity "abc" in task "' . $taskId . '".',
            $process->getErrorOutput(),
        );
        self::assertFileDoesNotExist($this->runnerCaptureFile);
        // Литеральный перевод строки (TASK-techdebt-watch-subagent-literal-newline):
        // stderr заканчивается настоящим переводом строки, без литерала «\n».
        self::assertStringEndsWith("\n", $process->getErrorOutput());
        self::assertStringNotContainsString('\\n', $process->getErrorOutput());
    }

    #[Test]
    public function failsFastWhenFrontMatterFieldIsLowercase(): void
    {
        // Каноничный регистр (TASK-fix-complexity-input-contract, M4): строчное
        // значение в шапке — отказ, симметрично PHP-командам (молчаливого
        // исправления в C2 нет). Наблюдаемый код — 1: внутренний PHP-фрагмент
        // завершается exit(2), но внешний скрипт нормализует любой отказ
        // load_role_profile в 1 (`"$(load_role_profile ...)" || exit 1`) —
        // та же семья кодов, что у остальных отказов уровня (файл не найден,
        // не читается); коды существующих отказов не меняются (Won't Have).
        $taskId = 'TASK-lowercase-field';

        $process = $this->runScriptWithConsumerTask(
            $taskId,
            "---\ncomplexity: c2\n---\nBody.\n",
            expectSuccess: false,
        );

        self::assertSame(1, $process->getExitCode());
        self::assertStringContainsString(
            'Invalid complexity "c2" in task "' . $taskId . '".',
            $process->getErrorOutput(),
        );
        self::assertFileDoesNotExist($this->runnerCaptureFile);
        // Литеральный перевод строки (TASK-techdebt-watch-subagent-literal-newline):
        // stderr заканчивается настоящим переводом строки, без литерала «\n».
        self::assertStringEndsWith("\n", $process->getErrorOutput());
        self::assertStringNotContainsString('\\n', $process->getErrorOutput());
    }

    #[Test]
    public function failsFastWhenTaskFileIsMissing(): void
    {
        $taskId = 'TASK-absent';

        $process = $this->runScriptWithConsumerTask($taskId, null, expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString(
            'Expected exactly one file for task "' . $taskId . '".',
            $process->getErrorOutput(),
        );
        self::assertFileDoesNotExist($this->runnerCaptureFile);
        // Литеральный перевод строки (TASK-techdebt-watch-subagent-literal-newline):
        // stderr заканчивается настоящим переводом строки, без литерала «\n»
        // (до фикса od -c показывал в хвосте «\\» и «n»).
        self::assertStringEndsWith("\n", $process->getErrorOutput());
        self::assertStringNotContainsString('\\n', $process->getErrorOutput());
    }

    #[Test]
    public function failsFastWhenTaskFileIsUnreadable(): void
    {
        // Четвёртое сообщение фрагмента (TASK-techdebt-watch-subagent-literal-newline,
        // CR-4 ревью 2026-12-16: раньше без покрытия): glob находит ровно один
        // путь, но file_get_contents падает. «Висячий» симлинк по пути файла
        // задачи проходит glob (проверка по lstat), а чтение несуществующей
        // цели возвращает false. Сценарий доходит до PHP-фрагмента и
        // детерминирован независимо от пользователя процесса (chmod 000
        // сломался бы под root, каталог читается пустой строкой с Notice).
        $taskId = 'TASK-unreadable-file';

        $consumerRoot = $this->consumerTaskDir($taskId);
        $this->installConsumerProject($consumerRoot, taskId: $taskId, taskContent: null);
        symlink(
            $consumerRoot . '/todo/' . $taskId . '.missing-target',
            $consumerRoot . '/todo/' . $taskId . '.todo.md',
        );

        $process = $this->runConsumerScript(
            $consumerRoot,
            $taskId,
            prompt: 'Consumer unreadable task scenario',
            expectSuccess: false,
        );

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString(
            'Unable to read task "' . $taskId . '".',
            $process->getErrorOutput(),
        );
        self::assertFileDoesNotExist($this->runnerCaptureFile);
        // Литеральный перевод строки (TASK-techdebt-watch-subagent-literal-newline):
        // stderr заканчивается настоящим переводом строки, без литерала «\n».
        self::assertStringEndsWith("\n", $process->getErrorOutput());
        self::assertStringNotContainsString('\\n', $process->getErrorOutput());
    }

    #[Test]
    public function prefersExplicitComplexityOverTaskFileWithoutField(): void
    {
        // Явный --complexity важнее файла задачи (контракт PR #479): файл без
        // поля не влияет, источник — explicit.
        $taskId = 'TASK-explicit-over-file';

        $this->runScriptWithConsumerTask(
            $taskId,
            "---\ntitle: No complexity field\n---\nBody without the field.\n",
            arguments: ['--complexity', 'C2'],
        );

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model low-model', $args);
        self::assertStringContainsString('model_reasoning_effort="low"', $args);

        $runLog = $this->findLatestRunLog($this->consumerTaskDir($taskId) . '/var/log');
        self::assertNotNull($runLog);
        self::assertStringContainsString(
            'complexity=C2 source=explicit task_id=' . $taskId,
            (string) file_get_contents($runLog),
        );
    }

    #[Test]
    public function roleSystemPromptFileOverrideReplacesPackagedPromptForPiRunner(): void
    {
        // Контракт v2: слоты профиля подставляются дословно; без слота @system-prompt
        // базовый промпт не добавляется вовсе (профиль — полная команда).
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  pi_profile:
    command:
      - pi
      - --mode
      - json
      - -p
      - --provider
      - zai
      - --model
      - pi-role-model
      - --thinking
      - high
      - --system-prompt
      - "@system-prompt"
      - --append-system-prompt
      - "@append-system-prompt"
roles:
  team_lead_alex:
    system_prompt_file: config/prompts/subagent/base_system.md
    command_profile: pi_profile
YAML);

        $projectRoot = dirname(__DIR__, 6);
        $this->runScript(roleFile: $this->piRoleFile);

        self::assertSame('pi', trim((string) file_get_contents($this->runnerCaptureFile)));

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString(
            '--system-prompt ' . $projectRoot . '/config/prompts/subagent/base_system.md',
            $args,
        );
        self::assertStringNotContainsString('subagent_system.txt', $args);
        // Слот роли подставляется путём к файлу роли — эквивалентно PHP-оркестратору.
        self::assertStringContainsString(
            '--append-system-prompt ' . $this->piRoleFile,
            $args,
        );
    }

    #[Test]
    public function roleSystemPromptFileOverrideReplacesPackagedPromptForCodexRunner(): void
    {
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  codex_profile:
    command:
      - codex
      - exec
      - --json
      - --model
      - codex-role-model
      - -c
      - 'model_reasoning_effort="xhigh"'
      - -c
      - model_instructions_file=@system-prompt
roles:
  backend_developer_levsha:
    system_prompt_file: config/prompts/subagent/base_system.md
    command_profile: codex_profile
YAML);

        $projectRoot = dirname(__DIR__, 6);
        $this->runScript();

        self::assertSame('codex', trim((string) file_get_contents($this->runnerCaptureFile)));

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString(
            'model_instructions_file=' . $projectRoot . '/config/prompts/subagent/base_system.md',
            $args,
        );
        self::assertStringNotContainsString('subagent_system.txt', $args);
    }

    #[Test]
    public function usesPackagedSystemPromptWhenRoleHasNoOverride(): void
    {
        // Конфиг setUp не содержит system_prompt_file — оба раннера получают
        // упакованный рядом со скриптом subagent_system.txt (дефолт слота
        // @system-prompt, не связан с удалёнными fallback-шаблонами).
        $packaged = dirname(__DIR__, 6) . '/docs/agents/skills/run-subagent/scripts/subagent_system.txt';

        $this->runScript(roleFile: $this->piRoleFile);
        self::assertStringContainsString(
            '--system-prompt ' . $packaged,
            (string) file_get_contents($this->argsCaptureFile),
        );

        $this->runScript();
        self::assertStringContainsString(
            'model_instructions_file=' . $packaged,
            (string) file_get_contents($this->argsCaptureFile),
        );
    }

    #[Test]
    public function failsFastWhenRoleSystemPromptFileDoesNotExist(): void
    {
        // Ключ задан, файла нет — тихий откат на дефолт скрыл бы неверный промпт.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  codex_profile:
    command: [codex, exec, --json, --model, codex-role-model]
roles:
  backend_developer_levsha:
    system_prompt_file: prompts/subagent/missing_base_system.md
    command_profile: codex_profile
YAML);

        $process = $this->runScript(expectSuccess: false);

        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('system_prompt_file не найден', $process->getErrorOutput());
    }

    #[Test]
    public function emptyProfileFailsFastWithValidationError(): void
    {
        // Решение владельца 2026-12-01: fallback-шаблоны удалены — роль без
        // командного профиля не запускается (задача валидации конфигурации).
        file_put_contents($this->chainsConfig, <<<'YAML'
roles:
  backend_developer_levsha: {}
YAML);

        $process = $this->runScript(expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('нет командного профиля', $process->getErrorOutput());
        self::assertStringContainsString('command_profile/commands_by_complexity', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'fail-fast before runner start');
    }

    #[Test]
    public function envRunnerModelProviderAndReasoningDoNotInfluenceCommand(): void
    {
        // env RUNNER/PROVIDER/MODEL/REASONING не читаются — команда берётся
        // только из командного профиля роли.
        $process = $this->runScript(env: [
            'RUNNER' => 'pi',
            'PROVIDER' => 'env-provider',
            'MODEL' => 'env-model',
            'REASONING' => 'low',
        ]);

        self::assertSame('codex', trim((string) file_get_contents($this->runnerCaptureFile)));

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model role-model', $args);
        self::assertStringNotContainsString('env-model', $args);
        self::assertStringNotContainsString('env-provider', $args);
        self::assertSame(0, $process->getExitCode());
    }

    #[Test]
    public function missingChainsConfigFailsFast(): void
    {
        // Fail-fast ветка load_role_profile — конфигурация ролей не найдена:
        // для проектов-потребителей без chains.yaml запуск завершается ошибкой,
        // тихого пропуска нет.
        $process = $this->runScript(
            env: ['CHAINS_CONFIG' => $this->tempDir . '/no-such-chains.yaml'],
            expectSuccess: false,
        );

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('конфигурация ролей не найдена', $process->getErrorOutput());
        self::assertStringContainsString("командный профиль роли 'backend_developer_levsha' недоступен", $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'fail-fast before runner start');
    }

    #[Test]
    public function brokenYamlChainsConfigFailsFast(): void
    {
        // Fail-fast ветка load_role_profile — битый YAML:
        // профиль не молча пропускается, запуск завершается ошибкой парсинга.
        file_put_contents($this->chainsConfig, "command_profiles: [битый yaml\nroles: \"незакрытая строка\n");

        $process = $this->runScript(expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('Unable to parse', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'fail-fast before runner start');
    }

    #[Test]
    public function unknownCliFlagFailsFastInsteadOfLandingInPrompt(): void
    {
        // Флаги --runner/--provider/--model/--reasoning удалены (решение владельца):
        // нераспознанный --флаг — явная ошибка запуска, а не позиционный промпт
        // (старый парсер «*) break» молча превращал «--model foo» в текст задачи).
        $process = $this->runScript(arguments: ['--model', 'cli-model'], expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString("неизвестный флаг '--model'", $process->getErrorOutput());
        self::assertStringContainsString('значения runner/provider/model/reasoning берутся из командного профиля роли (config/chains.yaml)', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'fail-fast before runner start');
        self::assertFileDoesNotExist($this->argsCaptureFile, 'flag must not silently land in the prompt argv');
    }

    #[Test]
    public function removedRunnerFlagIsRejectedEvenWhenItMatchesProfile(): void
    {
        // Флага --runner больше нет: значение, совпадающее с раннером профиля,
        // всё равно отвергается — флага не существует, а не «no-op при совпадении».
        $process = $this->runScript(
            arguments: ['--runner', 'pi'],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString("неизвестный флаг '--runner'", $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'fail-fast before runner start');
    }

    #[Test]
    public function positionalPromptArgumentWithoutLeadingDashesStillWorks(): void
    {
        // Позиционный промпт (не начинающийся с «--») по-прежнему доставляется:
        // профиль без слота @user-prompt — через stdin раннера.
        $this->runScript(prompt: 'Обычный позиционный промпт задачи');

        self::assertSame(
            'Обычный позиционный промпт задачи',
            trim((string) file_get_contents($this->stdinCaptureFile)),
        );
    }

    #[Test]
    public function promptThroughScriptStdinStillWorks(): void
    {
        // Промпт, поданный на stdin самого скрипта (основной путь скилла),
        // читается и доставляется раннеру — отвержение флагов его не затронуло.
        $this->runScript(stdin: 'Stdin-промпт сабагента');

        self::assertSame(
            'Stdin-промпт сабагента',
            trim((string) file_get_contents($this->stdinCaptureFile)),
        );
    }

    #[Test]
    public function helpDoesNotAdvertiseRemovedFlags(): void
    {
        // --help больше не рекламирует удалённые флаги.
        $help = $this->runScript(arguments: ['--help']);

        self::assertSame(0, $help->getExitCode());
        self::assertStringNotContainsString('--runner', $help->getOutput());
        self::assertStringNotContainsString('--provider', $help->getOutput());
        self::assertStringNotContainsString('--model', $help->getOutput());
        self::assertStringNotContainsString('--reasoning', $help->getOutput());
        self::assertStringContainsString('берутся только из командного', $help->getOutput());
    }

    #[Test]
    public function passesPromptToRunnerStdin(): void
    {
        $this->runScript(prompt: 'Prompt sentinel 123');

        self::assertSame('Prompt sentinel 123', trim((string) file_get_contents($this->stdinCaptureFile)));
    }

    #[Test]
    public function piRunnerPersistsSessionByDefault(): void
    {
        $this->runScript(roleFile: $this->piRoleFile);

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringNotContainsString('--no-session', $args);
    }

    #[Test]
    public function usesPiProviderModelAndReasoningFromRoleCommandProfile(): void
    {
        $this->runScript(roleFile: $this->piRoleFile);

        self::assertSame('pi', trim((string) file_get_contents($this->runnerCaptureFile)));

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('-p', $args);
        self::assertStringContainsString('--provider zai', $args);
        self::assertStringContainsString('--model pi-role-model', $args);
        self::assertStringContainsString('--thinking high', $args);
    }

    // ──── Контракт v2: дословный профиль, валидатор ────────

    #[Test]
    public function unknownCliProfileRunsVerbatimWithoutScriptChanges(): void
    {
        // Профиль с любой консольной командой (не pi/codex) запускается дословно;
        // скрипт не содержит шаблонов под раннер. Успех — по exit-коду процесса.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  worker_profile:
    command:
      - fakeworker
      - run
      - --task
      - "@user-prompt"
      - --flag
      - value
roles:
  backend_developer_levsha:
    command_profile: worker_profile
YAML);

        $logDir = $this->tempDir . '/logs';
        $process = $this->runScript(prompt: 'Unknown runner task', env: ['WATCH_LOG_DIR' => $logDir]);

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertSame('fakeworker', trim((string) file_get_contents($this->runnerCaptureFile)));

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('run --task Unknown runner task --flag value', $args);
        self::assertSame('', trim((string) file_get_contents($this->stdinCaptureFile)), 'slot consumes the prompt: stdin must be empty');
        self::assertStringNotContainsString('Предупреждение', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        self::assertStringContainsString('user_prompt_slot=yes', (string) file_get_contents($runLog));
    }

    #[Test]
    public function piProfileWithoutMachineReadableFlagsWarnsButRuns(): void
    {
        // Валидатор профиля: pi без --mode json — предупреждение, запуск продолжается.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  bad_pi_profile:
    command: [pi, -p, --model, pi-role-model]
roles:
  team_lead_alex:
    command_profile: bad_pi_profile
YAML);

        $process = $this->runScript(roleFile: $this->piRoleFile);

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertStringContainsString('без флагов --mode json -p', $process->getErrorOutput());
        self::assertStringContainsString('pi-role-model', (string) file_get_contents($this->argsCaptureFile));
    }

    #[Test]
    public function duplicateUserPromptSlotFailsFastBeforeRunnerLaunch(): void
    {
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  dup_slot_profile:
    command: [pi, --mode, json, -p, "@user-prompt", --model, m, --x, "@user-prompt"]
roles:
  team_lead_alex:
    command_profile: dup_slot_profile
YAML);

        $process = $this->runScript(roleFile: $this->piRoleFile, expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('более одного раза', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'fail-fast before runner start');
    }

    #[Test]
    public function duplicateUserPromptSlotWithinSingleElementFailsFast(): void
    {
        // Fail-fast по вхождениям, не элементам — два слота в одном элементе
        // тоже дубль (иначе промпт подставился бы в элемент дважды).
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  dup_slot_profile:
    command: [pi, --mode, json, -p, "--prompt=@user-prompt @user-prompt"]
roles:
  team_lead_alex:
    command_profile: dup_slot_profile
YAML);

        $process = $this->runScript(roleFile: $this->piRoleFile, expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('более одного раза', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'fail-fast before runner start');
    }

    #[Test]
    public function verbatimProfileDeliversPromptWithAmpersandsVerbatim(): void
    {
        // patsub_replacement (bash >= 5.2, включён по умолчанию): '&' в промпте
        // не должен искажаться при подстановке — '&' разворачивается в replacement
        // как совпавший слот, '\&' теряет backslash, промпт молча портится.
        // &, && и \& должны прийти в раннер дословно.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  worker_profile:
    command:
      - fakeworker
      - run
      - --task
      - "@user-prompt"
roles:
  backend_developer_levsha:
    command_profile: worker_profile
YAML);

        $prompt = 'Run make check && git push R\&D "100% done"';
        $this->runScript(prompt: $prompt);

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--task ' . $prompt, $args, 'slot value with &, && and \& must arrive verbatim');
        self::assertStringNotContainsString('@user-prompt', $args, 'literal slot must not remain');
    }

    #[Test]
    public function runLogMasksPromptInVerbatimMode(): void
    {
        // Полный промпт не должен попадать в run-log (секреты/объём):
        // в дословном режиме элемент argv со слотом маскируется, вместо значения —
        // отпечаток (длина + sha256). Профиль без слота логируется полностью —
        // см. runLogKeepsFullRunnerCmdWhenPromptGoesThroughStdin.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  worker_profile:
    command:
      - fakeworker
      - run
      - --task
      - "@user-prompt"
roles:
  backend_developer_levsha:
    command_profile: worker_profile
YAML);

        $logDir = $this->tempDir . '/logs';
        $prompt = 'Deploy secret-token-abc123 to production';
        $this->runScript(prompt: $prompt, env: ['WATCH_LOG_DIR' => $logDir]);

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertStringNotContainsString($prompt, $log, 'full prompt must not leak into run log');
        self::assertStringNotContainsString('secret-token-abc123', $log);
        self::assertStringContainsString('runner_cmd_redacted:', $log, 'redacted runner_cmd must be logged in verbatim slot mode');
        self::assertStringContainsString('prompt_fingerprint:', $log);
        self::assertStringContainsString('prompt_bytes=' . strlen($prompt), $log);
    }

    #[Test]
    public function runLogKeepsFullRunnerCmdWhenPromptGoesThroughStdin(): void
    {
        // Профиль без слота @user-prompt: промпт идёт через stdin, argv промпта
        // не содержит — полный runner_cmd в логе сохраняется.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  worker_profile:
    command: [fakeworker, run, --flag, value]
roles:
  backend_developer_levsha:
    command_profile: worker_profile
YAML);

        $logDir = $this->tempDir . '/logs';
        $this->runScript(
            prompt: 'Stdin prompt sentinel',
            env: ['WATCH_LOG_DIR' => $logDir],
        );

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertStringContainsString('runner_cmd: fakeworker run --flag value', $log);
        self::assertStringNotContainsString('Stdin prompt sentinel', $log);
    }

    #[Test]
    public function piProfileWithEqualsFormFlagsDoesNotWarn(): void
    {
        // --mode=json — валидная встроенная форма пары --mode json;
        // валидатор не должен давать ложный warning на equals-форму.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  eq_pi_profile:
    command: [pi, "--mode=json", -p, --model, pi-role-model]
roles:
  team_lead_alex:
    command_profile: eq_pi_profile
YAML);

        $process = $this->runScript(roleFile: $this->piRoleFile);

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertStringNotContainsString('Предупреждение', $process->getErrorOutput());
    }

    #[Test]
    public function failsWhenRunnerClosesPipeWithoutAgentEnd(): void
    {
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_AGENT_END' => '0',
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('"reason":"missing_agent_end"', $process->getErrorOutput());

        // H1, второй под-случай: EOF без agent_end — процессный отказ, не повод
        // для повтора. Прежний reason сохранён, ровно одна попытка.
        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertSame(1, substr_count($log, 'attempt=1/3'));
        self::assertSame(0, substr_count($log, 'attempt=2/3'));
        self::assertSame(0, substr_count($log, 'retry_scheduled'));
        self::assertStringContainsString('reason=missing_agent_end', $log);
        self::assertSame('1', trim((string) file_get_contents($stateFile)));
    }

    #[Test]
    public function failsWhenRunnerExitsWithNonZeroStatusAndShowsStderr(): void
    {
        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_AGENT_END' => '0',
                'FAKE_RUNNER_EXIT_CODE' => '42',
                'FAKE_RUNNER_STDERR' => 'No API key found for opencode.',
            ],
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('"reason":"runner_failed"', $process->getErrorOutput());
        self::assertStringContainsString('"exit_code":42', $process->getErrorOutput());
        self::assertStringContainsString('No API key found for opencode.', $process->getErrorOutput());
    }

    #[Test]
    public function piRunnerDoesNotTreatAgentEndInToolResultAsSuccessEvent(): void
    {
        $process = $this->runScript(
            arguments: ['-o', 'text'],
            env: [
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"tool_execution_end","result":{"content":[{"type":"text","text":"Read agent_end from a file."}]}}',
                    '    {"type":"agent_end"}',
                    '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Pi completed."}]}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
            ],
            roleFile: $this->piRoleFile,
        );

        self::assertSame(0, $process->getExitCode());
        self::assertSame("Pi completed.\n", $process->getOutput());
    }

    #[Test]
    public function piRunnerFailsWhenAssistantMessageEndsWithProviderError(): void
    {
        // Поток инцидента 2026-12-06 (профиль qwen-token-plan-individual): провайдер
        // отвечает отказом HTTP 429 (insufficient_quota) — ход ассистента завершается
        // с stopReason:"error", пустым content, errorMessage и нулевым usage, затем
        // pi присылает agent_end. Скрипт обязан завершить запуск ошибкой с явной
        // причиной (не success_agent_end) и классифицировать отказ как provider
        // (TASK-fix-watch-subagent-false-success-on-provider-error).
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"agent_start"}',
                    '{"type":"message_end","message":{"role":"assistant","content":[],"provider":"qwen-token-plan-individual","model":"qwen-model","stopReason":"error","errorMessage":"429: {\"code\":\"insufficient_quota\",\"error\":\"Quota exceeded for token plan\"}","usage":{"input":0,"output":0}}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());
        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('"reason":"agent_error_event"', $process->getErrorOutput());
        // Текст ошибки провайдера доходит до вывода ошибки запуска.
        self::assertStringContainsString('429', $process->getErrorOutput());
        self::assertStringContainsString('insufficient_quota', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);
        self::assertStringContainsString('reason=agent_error_event', $log);
        self::assertStringContainsString('error_class=provider', $log);
        // Текст ошибки провайдера доходит до run.log.
        self::assertStringContainsString('insufficient_quota', $log);
    }

    #[Test]
    public function piRunnerSucceedsWhenAssistantStopsWithoutErrorEvenWithEmptyContent(): void
    {
        // Граница детекта (риск из постановки): stopReason "length"/"stop" —
        // валидные завершения, пустой content при них — НЕ отказ. Детект строго
        // по stopReason == "error" / непустому errorMessage.
        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Length-limited answer"}],"stopReason":"length"}}',
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"stop","errorMessage":null}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
            ],
            roleFile: $this->piRoleFile,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
    }

    #[Test]
    public function piRunnerSucceedsWhenProviderErrorIsNotLastAssistantTurn(): void
    {
        // Граница детекта (риск из постановки): отказ провайдера (429) был НЕ
        // последним ходом — pi доработал после внутреннего ретрая, последнее
        // assistant message_end успешно (stopReason:"stop", непустой текст).
        // Детект last-wins: запуск считается успешным. message_end роли user
        // с ошибочными полями отсекается фильтром ролей и не влияет на исход
        // (TASK-fix-watch-subagent-false-success-on-provider-error).
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"agent_start"}',
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"429: {\"code\":\"insufficient_quota\",\"error\":\"Quota exceeded for token plan\"}"}}',
                    '{"type":"message_end","message":{"role":"user","content":[],"stopReason":"error","errorMessage":"429: stale error echoed by runner"}}',
                    '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Recovered after retry"}],"stopReason":"stop"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);
        self::assertStringContainsString('exit_code=0 reason=success_agent_end', $log);
        // Отказ не последнего хода не протекает в сводку: ни строки
        // assistant_error, ни классификации error_class быть не должно.
        self::assertStringNotContainsString('assistant_error', $log);
        self::assertStringNotContainsString('error_class', $log);
    }

    #[Test]
    public function piRunnerClassifiesAssistantErrorWithoutTextAsUnknown(): void
    {
        // stopReason:"error" без errorMessage — отказ заявлен, текста для
        // классификации нет → error_class=unknown.
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('"reason":"agent_error_event"', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        self::assertStringContainsString('error_class=unknown', (string) file_get_contents($runLog));
    }

    #[Test]
    public function piRunnerClassifiesNonProviderAssistantErrorAsAgent(): void
    {
        // errorMessage без provider-паттернов (429/5xx/quota/overloaded/…)
        // → error_class=agent.
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"Malformed tool schema in turn"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('"reason":"agent_error_event"', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        self::assertStringContainsString('error_class=agent', (string) file_get_contents($runLog));
    }

    // ========================================================================
    // TASK-feat-watch-subagent-transient-retry: классификатор v2 (пара
    // error_class error_code с границами токенов), изоляция попытки и повторы
    // той же команды при временных отказах провайдера.
    // ========================================================================

    /**
     * Таблица классификатора v2 (Must): вход errorMessage → ожидаемые
     * error_class/error_code в run.log. Интеграционно, через поток событий pi.
     * Словесная форма «Request timed out after 30s» (E1) — регрессивный фикс:
     * прежняя эвристика по подстроке *timeout* её не распознавала и давала agent.
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function assistantErrorTextClassificationProvider(): iterable
    {
        // Приоритет: точный токен insufficient_quota раньше generic 429 (rate_limit).
        yield 'insufficient_quota beats generic 429' => [
            '429: {"code":"insufficient_quota","error":"Quota exceeded for token plan"}',
            'provider',
            'insufficient_quota',
        ];
        yield 'verbal timed out (E1)' => ['Request timed out after 30s', 'provider', 'network_timeout'];
        yield 'connection reset by peer' => ['Connection reset by peer', 'provider', 'connection_reset'];
        yield 'generic 429 rate limit' => ['429 Too Many Requests', 'provider', 'rate_limit'];
        yield 'real zai weekly limit incident uses generic 429' => [
            '429: {"code":"1310","message":"Weekly/Monthly Limit Exhausted. Your limit will reset at 2026-12-13 11:32:26"}',
            'provider',
            'rate_limit',
        ];
        yield '5xx server error' => ['503 Service Unavailable', 'provider', 'server_error'];
        yield 'numeric rate limit after underscore uses alnum boundary' => [
            'HTTP_429 from upstream',
            'provider',
            'rate_limit',
        ];
        yield 'numeric server error after underscore uses alnum boundary' => [
            'error_503',
            'provider',
            'server_error',
        ];
        yield 'overloaded' => ['upstream overloaded, try again later', 'provider', 'overloaded'];
        yield '403 forbidden' => ['403 Forbidden', 'provider', 'access_denied'];
        yield 'numeric access denied after underscore uses alnum boundary' => [
            'http_403',
            'provider',
            'access_denied',
        ];
    }

    #[Test]
    #[DataProvider('assistantErrorTextClassificationProvider')]
    public function piRunnerClassifierMapsErrorTextToClassAndCode(
        string $errorMessage,
        string $expectedClass,
        string $expectedCode,
    ): void {
        $logDir = $this->tempDir . '/logs';

        $eventLine = (string) json_encode([
            'type' => 'message_end',
            'message' => [
                'role' => 'assistant',
                'content' => [],
                'stopReason' => 'error',
                'errorMessage' => $errorMessage,
            ],
        ], JSON_UNESCAPED_SLASHES);

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_EVENTS' => $eventLine . "\n" . '{"type":"agent_end","messages":[]}' . "\n",
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());
        $expectedReason = in_array(
            $expectedCode,
            ['network_timeout', 'connection_reset', 'rate_limit', 'server_error', 'overloaded'],
            true,
        ) ? 'provider_retries_exhausted' : 'agent_error_event';
        self::assertStringContainsString(
            sprintf('"reason":"%s"', $expectedReason),
            $process->getErrorOutput(),
        );

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);
        self::assertStringContainsString(
            sprintf('assistant_error class=%s code=%s', $expectedClass, $expectedCode),
            $log,
            sprintf('error text "%s" must classify as %s/%s', $errorMessage, $expectedClass, $expectedCode),
        );

        // G-1 (вход QA сегмента 2): каждая строка таблицы закрепляет точный
        // per-command счёт attempt= и идентичность runner_cmd всех попыток.
        $expectedAttempts = $expectedReason === 'provider_retries_exhausted' ? 3 : 1;
        preg_match_all('/attempt=\\d+\\/3 profile=\\S+ runner_cmd=(.+)$/m', $log, $attemptMatches);
        self::assertCount($expectedAttempts, $attemptMatches[1]);
        self::assertSame(
            array_fill(0, $expectedAttempts, $attemptMatches[1][0]),
            $attemptMatches[1],
            'all retries for this classifier row must use identical runner_cmd',
        );
        for ($attempt = 1; $attempt <= $expectedAttempts; ++$attempt) {
            self::assertSame(1, substr_count($log, sprintf('attempt=%d/3', $attempt)));
        }
        self::assertSame(0, substr_count($log, sprintf('attempt=%d/3', $expectedAttempts + 1)));
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
        self::assertStringContainsString(
            sprintf('attempts_total=%d retries_total=%d', $expectedAttempts, $expectedAttempts - 1),
            $log,
        );
    }

    /**
     * Анти-примеры границы токенов (Must): случайные числа и подстроки — НЕ коды.
     *
     * @return iterable<string, array{string}>
     */
    public static function assistantErrorFalsePositiveProvider(): iterable
    {
        yield '3500 items is not a 5xx code' => ['Indexed 3500 items'];
        yield 'quotas_file is not quota code' => ['Loaded quotas_file for project'];
        yield '14290 does not contain 429 token' => ['Retrying in 14290ms'];
    }

    #[Test]
    #[DataProvider('assistantErrorFalsePositiveProvider')]
    public function piRunnerClassifierRejectsFalsePositiveQuotaAndNumericTokens(string $errorMessage): void
    {
        $logDir = $this->tempDir . '/logs';

        $eventLine = (string) json_encode([
            'type' => 'message_end',
            'message' => [
                'role' => 'assistant',
                'content' => [],
                'stopReason' => 'error',
                'errorMessage' => $errorMessage,
            ],
        ], JSON_UNESCAPED_SLASHES);

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_EVENTS' => $eventLine . "\n" . '{"type":"agent_end","messages":[]}' . "\n",
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('"reason":"agent_error_event"', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        self::assertStringContainsString(
            'assistant_error class=agent code=agent_error',
            (string) file_get_contents($runLog),
            sprintf('false-positive text "%s" must NOT be classified as provider error', $errorMessage),
        );
    }

    #[Test]
    public function piRunnerRetriesSameCommandAfterTransientTimedOutFailure(): void
    {
        // B1 (Must): временный отказ «Request timed out after 30s»
        // (provider/network_timeout) → ровно один повтор ТОЙ ЖЕ команды → успех.
        // Exit 0; финальный _watch_error не печатается (промежуточный отказ —
        // только машинночитаемый _watch_retry); raw-режим: события обеих попыток
        // остаются в stdout; пауза повтора — env-инъекцией 0 (суммарно < 2 c).
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_EVENTS_ATTEMPT_1' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"Request timed out after 30s"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'FAKE_RUNNER_EVENTS_ATTEMPT_2' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Recovered after retry"}],"stopReason":"stop"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        // Успех после повтора: финальной ошибки нет ни в stdout, ни в stderr.
        self::assertStringNotContainsString('_watch_error', $process->getOutput());
        self::assertStringNotContainsString('_watch_error', $process->getErrorOutput());
        self::assertStringNotContainsString('assistant error', $process->getErrorOutput());
        // Промежуточное событие повтора — _watch_retry с причиной классификации.
        self::assertStringContainsString(
            '"type":"_watch_retry","next_attempt":2,"reason":"network_timeout"',
            $process->getErrorOutput(),
        );
        // raw: события обеих попыток в stdout (смешение неизбежно — события уже ушли).
        self::assertStringContainsString('Request timed out after 30s', $process->getOutput());
        self::assertStringContainsString('Recovered after retry', $process->getOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        // Счёт попыток — по строкам attempt= в run.log: ровно 2 попытки.
        self::assertSame(1, substr_count($log, 'attempt=1/3'));
        self::assertSame(1, substr_count($log, 'attempt=2/3'));
        self::assertSame(0, substr_count($log, 'attempt=3/3'));
        self::assertStringContainsString('retry_scheduled next_attempt=2 reason=network_timeout pause=0s', $log);
        self::assertSame(
            ['1', '2'],
            explode("\n", trim((string) file_get_contents($stateFile))),
            'fake runner must be invoked exactly twice',
        );

        // Попытки идентичны: runner_cmd в строках attempt= совпадает (повтор —
        // той же команды, индекс профиля неизменен).
        preg_match_all('/attempt=\\d+\\/3 profile=\\S+ runner_cmd=(.+)$/m', $log, $matches);
        self::assertCount(2, $matches[1], 'two attempt lines must carry runner_cmd');
        self::assertSame($matches[1][0], $matches[1][1], 'retry must rerun the same command');

        // Перехода на резерв нет ни в каком виде (диспетчер резерва — третья задача).
        self::assertStringNotContainsString('fallback', $log);
        self::assertStringNotContainsString('_watch_fallback', $process->getErrorOutput());

        // Ровно одна RUN SUMMARY на запуск; финальный исход — успех.
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
        self::assertStringContainsString('exit_code=0 reason=success_agent_end', $log);
        // Промежуточный отказ не протекает в финальную сводку (success перезаписывает).
        self::assertStringNotContainsString('error_class=', $log);
    }

    #[Test]
    public function piRunnerRetriesSameCommandAfterConnectionResetFailure(): void
    {
        // B2 (Must): «Connection reset by peer» → connection_reset → повтор той же
        // команды → успех. Пауза повтора — env-инъекцией 0.
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_EVENTS_ATTEMPT_1' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"Connection reset by peer"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'FAKE_RUNNER_EVENTS_ATTEMPT_2' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Recovered after reset"}],"stopReason":"stop"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertStringNotContainsString('_watch_error', $process->getErrorOutput());
        self::assertStringContainsString('"reason":"connection_reset"', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);
        self::assertSame(1, substr_count($log, 'attempt=1/3'));
        self::assertSame(1, substr_count($log, 'attempt=2/3'));
        self::assertStringContainsString('retry_scheduled next_attempt=2 reason=connection_reset pause=0s', $log);
        self::assertSame(['1', '2'], explode("\n", trim((string) file_get_contents($stateFile))));
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
    }

    #[Test]
    public function piRunnerRetriesExhaustedAfterRepeatedProviderTimeouts(): void
    {
        // B3 (Must): все 3 попытки дают «Request timed out after 30s» → исчерпание
        // повторов: exit 1, reason=provider_retries_exhausted, БЕЗ перехода на
        // резерв (в этой задаче его не существует), попытки идентичны.
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"Request timed out after 30s"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertFalse($process->isSuccessful());
        // Финальный _watch_error: reason + класс/код последней попытки.
        self::assertStringContainsString('"reason":"provider_retries_exhausted"', $process->getErrorOutput());
        self::assertStringContainsString('"error_class":"provider"', $process->getErrorOutput());
        self::assertStringContainsString('"error_code":"network_timeout"', $process->getErrorOutput());
        // Ровно два повтора запланированы (после попыток 1 и 2), после третьей — эскалация.
        self::assertSame(2, substr_count($process->getErrorOutput(), '"type":"_watch_retry"'));
        // Резерв не вызывался и не упоминался.
        self::assertStringNotContainsString('fallback', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);
        self::assertSame(1, substr_count($log, 'attempt=1/3'));
        self::assertSame(1, substr_count($log, 'attempt=2/3'));
        self::assertSame(1, substr_count($log, 'attempt=3/3'));
        self::assertSame(['1', '2', '3'], explode("\n", trim((string) file_get_contents($stateFile))));

        // Все три попытки — одна и та же команда (резерва нет).
        preg_match_all('/attempt=\\d+\\/3 profile=\\S+ runner_cmd=(.+)$/m', $log, $matches);
        self::assertCount(3, $matches[1]);
        self::assertSame($matches[1][0], $matches[1][1]);
        self::assertSame($matches[1][1], $matches[1][2]);

        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
        self::assertStringContainsString('reason=provider_retries_exhausted', $log);
        self::assertStringContainsString('error_class=provider', $log);

        // Артефакты: предыдущие попытки — в attempt-NNN/, последняя — в корне архива.
        $runDir = (string) dirname($runLog);
        self::assertFileExists($runDir . '/attempt-001/events.ndjson');
        self::assertFileExists($runDir . '/attempt-002/events.ndjson');
        self::assertFileExists($runDir . '/events/events.ndjson');
    }

    #[Test]
    public function piRunnerAccessDeniedEscalatesWithoutRetry(): void
    {
        // F4 (решение владельца 2026-12-07): 403 Forbidden → access_denied →
        // эскалация БЕЗ повторов и БЕЗ резерва: ровно одна попытка.
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"403 Forbidden"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('"reason":"agent_error_event"', $process->getErrorOutput());
        self::assertStringContainsString('"error_class":"provider"', $process->getErrorOutput());
        self::assertStringContainsString('"error_code":"access_denied"', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);
        self::assertSame(1, substr_count($log, 'attempt=1/3'));
        self::assertSame(0, substr_count($log, 'attempt=2/3'));
        self::assertSame(0, substr_count($log, 'retry_scheduled'));
        self::assertStringContainsString('assistant_error class=provider code=access_denied', $log);
        self::assertSame('1', trim((string) file_get_contents($stateFile)), 'access denied must NOT be retried');
    }

    #[Test]
    public function piRunnerRunnerProcessFailureEscalatesWithSingleAttempt(): void
    {
        // H1 (решение владельца 2026-12-07): отказ процесса раннера вне потока
        // событий (agent_end + ненулевой exit → runner_failed_after_agent_end) —
        // эскалация без retry/fallback: ровно одна попытка, прежний reason,
        // класс отказа ассистента не заполнялся (нет provider-ошибки).
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"agent_start"}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'FAKE_RUNNER_EXIT_CODE' => '42',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('"reason":"runner_failed_after_agent_end"', $process->getErrorOutput());
        // Класс отказа ассистента в _watch_error нет: попытка не дошла до детекта.
        self::assertStringNotContainsString('"error_class"', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);
        self::assertSame(1, substr_count($log, 'attempt=1/3'));
        self::assertSame(0, substr_count($log, 'attempt=2/3'));
        self::assertSame(0, substr_count($log, 'retry_scheduled'));
        self::assertSame('1', trim((string) file_get_contents($stateFile)), 'runner process failure must NOT be retried');
    }

    /**
     * Ошибки агента/unknown (Must C1/C2): эскалация без повторов, ровно одна попытка.
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function agentErrorEscalationProvider(): iterable
    {
        yield 'agent error without provider patterns' => [
            '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"Malformed tool schema in turn"}}',
            'agent',
            'agent_error',
        ];
        yield 'stopReason error without error text' => [
            '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error"}}',
            'unknown',
            'unknown',
        ];
    }

    #[Test]
    #[DataProvider('agentErrorEscalationProvider')]
    public function piRunnerAgentAndUnknownErrorsEscalateWithSingleAttempt(
        string $failureEvent,
        string $expectedClass,
        string $expectedCode,
    ): void {
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_EVENTS' => $failureEvent . "\n" . '{"type":"agent_end","messages":[]}' . "\n",
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('"reason":"agent_error_event"', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);
        self::assertSame(1, substr_count($log, 'attempt=1/3'));
        self::assertSame(0, substr_count($log, 'attempt=2/3'));
        self::assertSame(0, substr_count($log, 'retry_scheduled'), 'agent/unknown errors must NOT be retried');
        self::assertStringContainsString(
            sprintf('assistant_error class=%s code=%s', $expectedClass, $expectedCode),
            $log,
        );
        self::assertSame('1', trim((string) file_get_contents($stateFile)));
    }

    #[Test]
    public function piRunnerLastAssistantTurnWinPreventsRetryOnSuccess(): void
    {
        // Граница last-wins (Should): отказ не последнего хода ассистента внутри
        // попытки — pi внутренне доработал, попытка успешна: повтор не запускается
        // (прежнее поведение сохранено явно).
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"agent_start"}',
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"429: {\\\"code\\\":\\\"insufficient_quota\\\"}"}}',
                    '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Recovered after retry"}],"stopReason":"stop"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertStringNotContainsString('_watch_retry', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);
        self::assertSame(1, substr_count($log, 'attempt=1/3'));
        self::assertSame(0, substr_count($log, 'attempt=2/3'), 'last-wins success must NOT trigger retry');
        self::assertStringNotContainsString('retry_scheduled', $log);
        self::assertStringContainsString('exit_code=0 reason=success_agent_end', $log);
        self::assertSame('1', trim((string) file_get_contents($stateFile)));
    }

    #[Test]
    public function retryEnvInvalidValueFailsFastBeforeRunnerLaunch(): void
    {
        // env-инъекция таймингов повторов: невалидное значение — fail-fast до
        // старта раннера (ноль расхода токенов; подстановка дефолта скрыла бы
        // ошибку конфигурации среды).
        foreach ([
            ['WATCH_RETRY_MAX_RETRIES', '-1'],
            ['WATCH_RETRY_INITIAL_DELAY', '-1'],
            ['WATCH_RETRY_INITIAL_DELAY', 'abc'],
        ] as [$envName, $envValue]) {
            $process = $this->runScript(
                env: [$envName => $envValue],
                expectSuccess: false,
            );
            self::assertFalse($process->isSuccessful(), sprintf('%s=%s must fail fast', $envName, $envValue));
            self::assertStringContainsString($envName, $process->getErrorOutput());
            // Раннер не запускался (fail-fast до цикла попыток).
            self::assertFileDoesNotExist($this->runnerCaptureFile);
        }
    }

    #[Test]
    public function retryMaxRetriesWithLeadingZeroIsNormalizedAsDecimalBeforeRunnerLaunch(): void
    {
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            env: [
                'WATCH_RETRY_MAX_RETRIES' => '08',
                'WATCH_LOG_DIR' => $logDir,
            ],
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertStringNotContainsString('reason=unknown', $process->getErrorOutput());
        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertStringContainsString('attempt=1/9', $log, '08 must mean eight retries, not octal arithmetic');
        self::assertStringNotContainsString('reason=unknown', $log);
    }

    #[Test]
    public function retryInitialDelayWithLeadingZeroIsNormalizedAndRetrySucceeds(): void
    {
        // Перехватываем только восьмисекундную паузу повтора: тест проверяет
        // десятичную нормализацию и диспетчер, а не расходует восемь секунд
        // wall-time. Остальные sleep (раннер/watcher) идут системной командой.
        $sleepCapture = $this->tempDir . '/retry-sleep.txt';
        file_put_contents($this->fakeBinDir . '/sleep', <<<'BASH'
#!/usr/bin/env bash
set -euo pipefail
if [[ "${1:-}" == "8" ]]; then
    printf '%s\n' "$1" > "$RETRY_SLEEP_CAPTURE_FILE"
    exit 0
fi
exec /bin/sleep "$@"
BASH);
        chmod($this->fakeBinDir . '/sleep', 0755);
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_EVENTS_ATTEMPT_1' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"Request timed out after 30s"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'FAKE_RUNNER_EVENTS_ATTEMPT_2' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Recovered after decimal delay"}],"stopReason":"stop"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_RETRY_INITIAL_DELAY' => '08',
                'WATCH_LOG_DIR' => $logDir,
                'RETRY_SLEEP_CAPTURE_FILE' => $sleepCapture,
            ],
            roleFile: $this->piRoleFile,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertStringNotContainsString('reason=unknown', $process->getErrorOutput());
        self::assertSame('8', trim((string) file_get_contents($sleepCapture)));
        self::assertSame(['1', '2'], explode("\n", trim((string) file_get_contents($stateFile))));
        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertStringContainsString('retry_scheduled next_attempt=2 reason=network_timeout pause=8s', $log);
        self::assertStringContainsString('attempt=2/3', $log);
        self::assertStringNotContainsString('reason=unknown', $log);
    }

    #[Test]
    public function retryStartsWithFreshLivenessBaselineAfterActiveFailedAttempt(): void
    {
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_LIVENESS_RETRY' => '1',
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_WATCHER_INTERVAL' => '10',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            softTimeout: 10,
            hardTimeout: 20,
            stallTimeout: 1,
            processTimeout: 15.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertSame(
            2,
            substr_count($process->getErrorOutput(), '"type":"_watch_stall_suppressed"'),
            'each attempt must receive its own first conservative process_is_active measurement',
        );
        self::assertStringNotContainsString('"reason":"stall"', $process->getErrorOutput());
        self::assertSame(['1', '2'], explode("\n", trim((string) file_get_contents($stateFile))));

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertSame(1, substr_count($log, 'attempt=2/3'));
        self::assertStringContainsString('reason=success_agent_end', $log);
        self::assertStringNotContainsString('reason=stall', $log);
    }

    #[Test]
    public function retryPauseCappedBySoftBudgetPreventsNewAttemptAfterDeadline(): void
    {
        // Общие таймеры не продлеваются повторами: пауза повтора ограничена
        // оставшимся soft-бюджетом (INITIAL_DELAY=3 при soft=2 → cap ~1.7 c);
        // после пробуждения за пределами soft новая попытка не стартует — запуск
        // завершается по soft_timeout: таймеры скрипта — терминальные исходы,
        // НЕ «timed out» провайдера (не повторяются).
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';

        $startedAt = microtime(true);
        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_EVENTS_ATTEMPT_1' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"Request timed out after 30s"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'FAKE_RUNNER_EVENTS_ATTEMPT_2' => implode("\n", [
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_RETRY_INITIAL_DELAY' => '3',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
            softTimeout: 2,
            hardTimeout: 30,
            stallTimeout: 10,
            processTimeout: 30.0,
        );
        $elapsed = microtime(true) - $startedAt;

        self::assertFalse($process->isSuccessful());
        // Это НЕ провайдер-отказ запуска: финального _watch_error быть не должно.
        self::assertStringNotContainsString('_watch_error', $process->getErrorOutput());
        self::assertStringContainsString('"type":"_watch_timeout","reason":"soft"', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);
        // Повтор был запланирован перед сном, но новая попытка не стартовала.
        self::assertStringContainsString('retry_scheduled next_attempt=2 reason=network_timeout', $log);
        self::assertMatchesRegularExpression(
            '/retry_scheduled next_attempt=2 reason=network_timeout pause=[12]s/',
            $log,
            'logged pause must be capped by the remaining two-second soft budget, not the requested three seconds',
        );
        self::assertStringNotContainsString('reason=network_timeout pause=3s', $log);
        self::assertLessThan(
            2.9,
            $elapsed,
            'an uncapped three-second sleep would exceed this wall-time boundary after the first attempt',
        );
        self::assertSame(0, substr_count($log, 'attempt=2/3'), 'new attempt must not start past soft deadline');
        self::assertStringContainsString('reason=soft_timeout', $log);
        self::assertSame('1', trim((string) file_get_contents($stateFile)));
    }

    #[Test]
    public function twoAttemptsWithLargeEventStreamsKeepIsolationAndSingleSummary(): void
    {
        // Стресс границы попыток (Must): две попытки, каждая с большим потоком
        // событий — нет дедлока/SIGPIPE; ровно одна RUN SUMMARY; watcher стартует
        // по одному разу на попытку и НЕ выстреливает. PID watcher/drain/агента
        // проверяются на старте второй попытки (граница первой) и после финала.
        // events_total финальной сводки считает ТОЛЬКО последнюю попытку
        // (per-attempt OUTFILE): 20000 шумовых + 2 события, без 20002 событий первой.
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';
        $pidAuditFile = $this->tempDir . '/attempt-pid-audit.txt';
        $streamCount = 20000;

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_PID_AUDIT_FILE' => $pidAuditFile,
                'FAKE_RUNNER_STREAM_COUNT' => (string) $streamCount,
                'FAKE_RUNNER_EVENTS_ATTEMPT_1' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"Request timed out after 30s"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'FAKE_RUNNER_EVENTS_ATTEMPT_2' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Recovered after retry"}],"stopReason":"stop"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            softTimeout: 60,
            hardTimeout: 120,
            stallTimeout: 45,
            processTimeout: 120.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        self::assertSame(2, substr_count($log, 'watcher_started'), 'watcher must start exactly once per attempt');
        self::assertStringNotContainsString('watcher_fired', $log, 'stale watcher must not fire on the next attempt');
        self::assertSame(1, substr_count($log, 'attempt=1/3'));
        self::assertSame(1, substr_count($log, 'attempt=2/3'));
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
        self::assertStringContainsString('exit_code=0 reason=success_agent_end', $log);
        self::assertStringContainsString(
            sprintf('events_total=%d', $streamCount + 2),
            $log,
            'summary must count only the successful attempt events (per-attempt OUTFILE isolation)',
        );
        self::assertSame(['1', '2'], explode("\n", trim((string) file_get_contents($stateFile))));

        // На границе первой попытки фикстура второго запуска проверила все три
        // прежних PID до старта собственной работы.
        $pidAudit = (string) file_get_contents($pidAuditFile);
        self::assertSame(3, substr_count($pidAudit, '=dead'), $pidAudit);
        self::assertStringNotContainsString('=alive', $pidAudit);

        // После второй (и повторно после первой) попытки ни один зафиксированный
        // watcher/drain/агент не остаётся живым процессом.
        preg_match_all('/(?:agent_started|watcher_started|pipe_drain_started) pid=([0-9]+)/', $log, $pidMatches);
        self::assertCount(6, $pidMatches[1], 'both attempts must expose watcher, drain and agent PIDs');
        foreach ($pidMatches[1] as $pid) {
            self::assertFileDoesNotExist('/proc/' . $pid, 'attempt process must be reaped, PID=' . $pid);
        }

        // Поток первой попытки сохранён в per-attempt артефакте.
        $runDir = (string) dirname($runLog);
        $attemptOneEvents = (string) file_get_contents($runDir . '/attempt-001/events.ndjson');
        self::assertStringContainsString('Request timed out after 30s', $attemptOneEvents);
    }

    #[Test]
    public function successfulRetryInVerbatimProfileDoesNotLeakPromptMarkerToRunLog(): void
    {
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  pi_verbatim_profile:
    command: [pi, --mode, json, -p, --task, "@user-prompt"]
roles:
  team_lead_alex:
    command_profile: pi_verbatim_profile
YAML);
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';
        $marker = 'retry-verbatim-nonsecret-marker-7f3c9a';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_EVENTS_ATTEMPT_1' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"Request timed out after 30s"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'FAKE_RUNNER_EVENTS_ATTEMPT_2' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Recovered without prompt leak"}],"stopReason":"stop"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            prompt: $marker,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertSame(['1', '2'], explode("\n", trim((string) file_get_contents($stateFile))));
        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        preg_match_all('/^.*attempt=[12]\\/3.*$/m', $log, $attemptLines);
        self::assertCount(2, $attemptLines[0]);
        foreach ($attemptLines[0] as $attemptLine) {
            self::assertStringNotContainsString($marker, $attemptLine);
            self::assertStringContainsString('<user-prompt masked>', $attemptLine);
        }
        self::assertStringNotContainsString($marker, $log, 'no run.log line may contain the verbatim prompt marker');
    }

    #[Test]
    public function retriedAttemptArtifactsArchivedPerAttemptDirectory(): void
    {
        // Артефакты попыток (Must): предыдущая попытка сохраняется в
        // RUN_DIR/attempt-001/ (events.ndjson, runner.stderr, gaps.tsv);
        // одиночная попытка сохраняет корневые имена (старые стражи архива —
        // watcherTerminatesStuckRunLoopWithSummaryAndArchive — зелёные без правок).
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_STDERR' => 'attempt stderr marker',
                'FAKE_RUNNER_EVENTS_ATTEMPT_1' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"Request timed out after 30s"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'FAKE_RUNNER_EVENTS_ATTEMPT_2' => implode("\n", [
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $runDir = (string) dirname((string) $this->findLatestRunLog($logDir));
        $attemptOneEvents = (string) file_get_contents($runDir . '/attempt-001/events.ndjson');
        self::assertStringContainsString('Request timed out after 30s', $attemptOneEvents);
        self::assertStringContainsString('attempt stderr marker', (string) file_get_contents($runDir . '/attempt-001/runner.stderr'));
        self::assertFileExists($runDir . '/attempt-001/gaps.tsv');
    }

    #[Test]
    public function textModeBuildsFilteredOutputFromSuccessfulAttemptOnly(): void
    {
        // Семантика text-режима при повторе (Must, Т3): отфильтрованный вывод
        // строится только по успешной попытке (per-attempt OUTFILE) — текст
        // неудавшейся попытки не попадает в text/tools/files.
        $stateFile = $this->tempDir . '/fake-runner-state.txt';

        $process = $this->runScript(
            arguments: ['-o', 'text'],
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_EVENTS_ATTEMPT_1' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Attempt one partial answer"}],"stopReason":"error","errorMessage":"Request timed out after 30s"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'FAKE_RUNNER_EVENTS_ATTEMPT_2' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Recovered after retry"}],"stopReason":"stop"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_RETRY_INITIAL_DELAY' => '0',
            ],
            roleFile: $this->piRoleFile,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertSame(
            1,
            substr_count($process->getOutput(), 'Recovered after retry'),
            'text output must come from the successful attempt only',
        );
        self::assertStringNotContainsString(
            'Attempt one partial answer',
            $process->getOutput(),
            'failed attempt text must not leak into filtered output',
        );
        self::assertStringContainsString('"reason":"network_timeout"', $process->getErrorOutput());
        self::assertSame(['1', '2'], explode("\n", trim((string) file_get_contents($stateFile))));
    }

    #[Test]
    public function codexRunnerCompletesOnTurnCompletedAndExtractsItemText(): void
    {
        $process = $this->runScript(
            arguments: ['-o', 'text'],
            env: [
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"item.completed","item":{"type":"agent_message","text":"Codex OK"}}',
                    '{"type":"turn.completed","usage":{"input_tokens":1,"output_tokens":1}}',
                ]) . "\n",
            ],
        );

        self::assertSame("Codex OK\n", $process->getOutput());
    }

    #[Test]
    public function codexRunnerPersistsRolloutPerProfileFlags(): void
    {
        // Профиль — единственный источник истины: флаги rollout/ephemeral/last_message
        // задаются только внутри командного профиля — скрипт codex-флаги не добавляет.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  codex_profile:
    command:
      - codex
      - exec
      - --json
      - --ephemeral
      - --model
      - codex-role-model
roles:
  backend_developer_levsha:
    command_profile: codex_profile
YAML);

        $this->runScript();

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--ephemeral', $args);
    }

    #[Test]
    public function defaultStallTimeoutIs360SecondsForEveryRunner(): void
    {
        $piLogDir = $this->tempDir . '/pi-logs';
        $codexLogDir = $this->tempDir . '/codex-logs';

        $this->runScript(
            arguments: [],
            env: ['WATCH_LOG_DIR' => $piLogDir],
            roleFile: $this->piRoleFile,
            stallTimeout: null,
        );
        $this->runScript(
            arguments: [],
            env: ['WATCH_LOG_DIR' => $codexLogDir],
            stallTimeout: null,
        );

        $piRunLog = $this->findLatestRunLog($piLogDir);
        $codexRunLog = $this->findLatestRunLog($codexLogDir);
        self::assertNotNull($piRunLog);
        self::assertNotNull($codexRunLog);
        self::assertStringContainsString('stall_timeout=360s', (string) file_get_contents($piRunLog));
        self::assertStringContainsString('stall_timeout=360s', (string) file_get_contents($codexRunLog));
    }

    #[Test]
    public function explicitStallTimeoutIsAppliedWithoutClampingForEveryRunner(): void
    {
        $piLogDir = $this->tempDir . '/pi-logs';
        $codexLogDir = $this->tempDir . '/codex-logs';

        $this->runScript(
            arguments: [],
            env: ['WATCH_LOG_DIR' => $piLogDir],
            roleFile: $this->piRoleFile,
            stallTimeout: 120,
        );
        $this->runScript(
            arguments: [],
            env: ['WATCH_LOG_DIR' => $codexLogDir],
            stallTimeout: 120,
        );

        $piRunLog = $this->findLatestRunLog($piLogDir);
        $codexRunLog = $this->findLatestRunLog($codexLogDir);
        self::assertNotNull($piRunLog);
        self::assertNotNull($codexRunLog);
        self::assertStringContainsString('stall_timeout=120s', (string) file_get_contents($piRunLog));
        self::assertStringContainsString('stall_timeout=120s', (string) file_get_contents($codexRunLog));
    }

    #[Test]
    public function codexRunnerPrefersTurnCompletedItemsOverItemCompletedFallback(): void
    {
        $process = $this->runScript(
            arguments: ['-o', 'text'],
            env: [
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"item.completed","item":{"type":"agent_message","content":[{"type":"text","text":"Fallback text"}]}}',
                    '{"type":"turn.completed","turn":{"items":[{"type":"command_execution","command":"ls","result":"files"},{"type":"agent_message","content":[{"type":"text","text":"Turn text"}]}]}}',
                ]) . "\n",
            ],
        );

        self::assertSame("Turn text\n", $process->getOutput());
    }

    #[Test]
    public function codexRunnerFailsOnTurnFailed(): void
    {
        $process = $this->runScript(
            arguments: [],
            env: [
                'FAKE_RUNNER_EVENTS' => '{"type":"turn.failed","error":{"message":"boom"}}' . "\n",
            ],
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('"reason":"runner_failed_event"', $process->getErrorOutput());
    }

    #[Test]
    public function watcherTerminatesStuckRunLoopWithSummaryAndArchive(): void
    {
        // Симуляция бага: pi эмитит agent_start и засыпает. При большом stall-timeout
        // (-t 999) read блокируется, и in-loop проверки soft/hard/stall не исполняются.
        // Фоновый watcher должен сам терминировать запуск по soft-timeout, написать
        // RUN SUMMARY (source=watcher) и заархивировать events/.
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['-t', '999', '-m', '60'],
            env: [
                'FAKE_RUNNER_HANG' => '1',
                'WATCH_WATCHER_INTERVAL' => '1',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        self::assertStringContainsString('watcher_started', $log, 'watcher must be started');
        self::assertStringContainsString('watcher_fired reason=soft_timeout', $log);
        self::assertStringContainsString('=== RUN SUMMARY ===', $log);
        self::assertStringContainsString('reason=soft_timeout', $log);
        self::assertStringContainsString('source=watcher', $log);

        $eventsDir = dirname($runLog) . '/events';
        self::assertFileExists($eventsDir . '/events.ndjson', 'events/ must be archived on failure');
    }

    #[Test]
    public function stallDoesNotKillCpuActiveProcessWithoutIoAndWaitsUntilSoftTimeout(): void
    {
        // CPU-ветка liveness-детектора (TASK-techdebt-process-is-active-cpu-coverage):
        // процесс молчит в потоке
        // и НЕ делает IO (чистый busy-loop, FAKE_RUNNER_HANG_CPU) → единственный
        // возможный источник дельты активности — CPU (ps -o times).
        // Детерминизм: CPU-дельта ps times квантуется целыми секундами, поэтому
        // окно watcher'а увеличено до 3с — busy-loop набирает ≥3 CPU-сек на окно
        // в номинале и остаётся ≥1 CPU-сек вплоть до ~30% голодания ядра;
        // stall=30 > soft=8 исключает гонку «голодное окно → stall-килл».
        // Изоляция CPU-ветки: всё стартовое IO агента (capture-файлы,
        // agent_start) происходит до первого liveness-замера и попадает в базу
        // IO — все последующие IO-дельты нулевые, поэтому live=active
        // доказывает именно CPU-детекцию.
        // Регрессия CPU-ветки (парсинг ps times, сравнение дельты) даёт
        // live=idle в heartbeat'ах и/или reason=stall — оба варианта ловятся
        // ассертами. Негативный кейс (idle) покрыт
        // stallKillsIdleProcessEvenWithLivenessGate — не дублируется.
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['-s', '8', '-t', '30', '-m', '30'],
            env: [
                'FAKE_RUNNER_HANG_CPU' => '1',
                'WATCH_WATCHER_INTERVAL' => '3',
                'WATCH_LOG_DIR' => $logDir,
            ],
            expectSuccess: false,
            processTimeout: 30.0,
            roleFile: $this->piRoleFile,
        );

        self::assertFalse($process->isSuccessful());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        // Минимум два heartbeat'а: первый тик — только
        // консервативная база liveness (всегда active), настоящий CPU-замер —
        // со второго. Гарантия, что до soft-timeout была хотя бы одна
        // не-базовая дельта, исключает вырожденный проход при растянутом
        // планировщиком первом тике.
        self::assertGreaterThanOrEqual(
            2,
            substr_count($log, 'watcher_heartbeat'),
            'at least one non-baseline liveness measurement must happen before soft-timeout',
        );
        self::assertStringContainsString(
            'live=active',
            $log,
            'watcher must see the busy-loop process as active by CPU delta',
        );
        self::assertStringNotContainsString(
            'live=idle',
            $log,
            'process has no IO: live=idle means the CPU delta was missed',
        );
        self::assertStringContainsString(
            'reason=soft_timeout',
            $log,
            'CPU-active process must wait until soft-timeout, not stall',
        );
        self::assertStringNotContainsString(
            'reason=stall',
            $log,
            'CPU-active process must NOT be killed by stall',
        );
    }

    #[Test]
    public function stallDoesNotKillActiveProcessAndWaitsUntilSoftTimeout(): void
    {
        // Процесс молчит в потоке, но IO-активен (telemetry-loop: периодическая
        // запись в stderr → детерминированная IO-дельта в /proc/<pid>/io) →
        // liveness=active → stall-timeout НЕ убивает; запуск доживает до
        // soft-timeout (watcher).
        // Чистый busy-loop без IO флеймит под нагрузкой: CPU-дельта ps times
        // квантуется целыми секундами, голодный процесс измеряется как idle и
        // гибнет по stall раньше soft (TASK-test-watchsubagent-stall-flaky).
        // Детерминированный busy-loop вариант — см.
        // stallDoesNotKillCpuActiveProcessWithoutIoAndWaitsUntilSoftTimeout.
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['-s', '4', '-t', '2', '-m', '30'],
            env: [
                'FAKE_RUNNER_HANG_ACTIVE' => '1',
                'WATCH_WATCHER_INTERVAL' => '1',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        self::assertStringContainsString('live=active', $log, 'watcher must see the active process as active');
        self::assertStringContainsString('reason=soft_timeout', $log, 'active process must wait until soft-timeout, not stall');
        self::assertStringNotContainsString('reason=stall', $log, 'active process must NOT be killed by stall');
    }

    #[Test]
    public function stallKillsIdleProcessEvenWithLivenessGate(): void
    {
        // Процесс заснул (sleep) → liveness=idle → stall-timeout убивает как обычно.
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['-s', '30', '-t', '2', '-m', '60'],
            env: [
                'FAKE_RUNNER_HANG' => '1',
                'WATCH_WATCHER_INTERVAL' => '1',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        self::assertStringContainsString('live=idle', $log, 'watcher must see sleeping process as idle');
        self::assertStringContainsString('reason=stall', $log, 'idle process must be killed by stall even with liveness gate');
    }

    #[Test]
    public function livenessGateCanBeDisabledAndKillsActiveProcessOnStall(): void
    {
        // WATCH_STALL_RESPECT_LIVENESS=0 отключает gate: активный (IO-активный,
        // см. FAKE_RUNNER_HANG_ACTIVE) процесс убивается по stall-timeout —
        // старое поведение.
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['-s', '30', '-t', '2', '-m', '60'],
            env: [
                'FAKE_RUNNER_HANG_ACTIVE' => '1',
                'WATCH_STALL_RESPECT_LIVENESS' => '0',
                'WATCH_WATCHER_INTERVAL' => '1',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        self::assertStringContainsString('reason=stall', $log, 'with gate disabled, active process must be killed by stall');
    }

    #[Test]
    public function orphanedDescendantDoesNotSurviveRunnerStopWhenBashParentDiesFromTerm(): void
    {
        // Регресс CR-1 (TASK-techdebt-watch-subagent-kill-agent-tree-descendant-snapshot):
        // kill_agent_tree обязан снапшотить потомков ДО отправки TERM.
        // bash-раннер умирает от TERM мгновенно, его долгоживущий ребёнок
        // (sleep) перепадает init — посмертный pgrep -P <мёртвый pid>
        // возвращал пусто, SIGKILL до сироты не доходил, и она держала
        // write-end пайпов до конца своей жизни. Снапшот по живому дереву
        // доставляет SIGKILL сироте в любом порядке смерти родителя.
        $logDir = $this->tempDir . '/logs';
        $sleeperPidFile = $this->tempDir . '/sleeper.pid';

        $process = $this->runScript(
            arguments: ['-s', '30', '-t', '2', '-m', '60'],
            env: [
                // Долгоживущий ребёнок: без фикса пережил бы остановку.
                'FAKE_RUNNER_SPAWN_SLEEPER' => '600',
                'FAKE_RUNNER_SLEEPER_PID_FILE' => $sleeperPidFile,
                'WATCH_WATCHER_INTERVAL' => '1',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());
        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);
        // Остановка прошла именно через stall (терминальный исход → cleanup
        // → kill_agent_tree с TERM-смертью bash-родителя).
        self::assertStringContainsString('reason=stall', $log, 'silent idle runner must be stopped by stall');

        self::assertFileExists($sleeperPidFile, 'fake runner must record the sleeper pid');
        $sleeperPid = (int) trim((string) file_get_contents($sleeperPidFile));
        self::assertGreaterThan(0, $sleeperPid);

        // Сирота не переживает остановку раннера: kill -9 по снапшоту до
        // выхода скрипта. Проверка с учётом зомби (после kill -9 процесс
        // ненадолго виден в /proc со state=Z — для наших целей он мёртв;
        // reaper-задержка планировщика — запас опроса 3с).
        $isAlive = static function (int $pid): bool {
            // @: phpunit.xml.dist (failOnWarning=true) — запись /proc исчезает
            // после reap планировщика; «нет файла» — ожидаемый исход, не дефект.
            $stat = @file_get_contents('/proc/' . $pid . '/stat');
            if ($stat === false) {
                return false;
            }
            $state = substr($stat, (int) strrpos($stat, ')') + 2, 1);

            return $state !== 'Z';
        };
        $sleeperDead = false;
        for ($poll = 0; $poll < 30; ++$poll) {
            if (!$isAlive($sleeperPid)) {
                $sleeperDead = true;
                break;
            }
            usleep(100_000);
        }
        if (!$sleeperDead) {
            // Регрессия убивается явно: сирота не должна переживать и тест.
            posix_kill($sleeperPid, SIGKILL);
        }
        self::assertTrue(
            $sleeperDead,
            sprintf('orphaned descendant %d must not survive runner stop', $sleeperPid),
        );
    }

    #[Test]
    public function drainPhaseSilentLiveRunnerIsNotKilledByStallAndFinishesSuccessfully(): void
    {
        // Регрессия инцидента 2026-12-08
        // (TASK-techdebt-watch-subagent-stall-kill-live-run): после agent_end
        // основной цикл блокируется в wait_agent, раннер ЖИВ и финализируется
        // дольше STALL_TIMEOUT в полной тишине (сеть/долгая очистка — liveness
        // idle, как у pi в ep_poll). Дренажный маркер (DRAIN_ACTIVE_FILE)
        // обязан подавить watcher-stall: запуск доживает до ответа раннера и
        // завершается успехом; страховкой остаются soft/hard. До фикса watcher
        // видел растущий stall_gap при agent_alive=yes live=idle и убивал весь
        // запуск (watcher_force_exit "stall"), минуя диспетчер повторов/резерва.
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['-s', '30', '-t', '2', '-m', '60'],
            env: [
                // Тишина 6с > stall=2с при живом idle-процессе в фазе дренажа.
                // 6с (не 4с): при голодании CPU планировщик может растянуть тики
                // watcher'а — запас гарантирует тик с stall_gap >= STALL_TIMEOUT
                // внутри окна тишины (строка watcher_stall_suppressed в run.log).
                'FAKE_RUNNER_LINGER_AFTER_AGENT_END' => '6',
                'WATCH_WATCHER_INTERVAL' => '1',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            processTimeout: 30.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        // Подавление задокументировано в run-log и реально срабатывало:
        // строка пишется только при stall_gap >= STALL_TIMEOUT в фазе дренажа —
        // сам факт её наличия доказывает, что тишина превышала порог.
        self::assertStringContainsString(
            'watcher_stall_suppressed reason=drain_phase',
            $log,
            'watcher must suppress stall for a live runner in drain phase',
        );
        self::assertStringContainsString(
            'drain=active',
            $log,
            'heartbeat must expose the drain phase for diagnostics',
        );
        self::assertStringNotContainsString(
            'reason=stall',
            $log,
            'live runner in drain phase must NOT be killed by stall',
        );
        self::assertStringContainsString(
            'reason=success_agent_end',
            $log,
            'run must finish successfully once the runner exits',
        );
    }

    #[Test]
    public function drainRefreshesLastEventFileWhileConsumingPostLoopEvents(): void
    {
        // Митигация-A (TASK-techdebt-watch-subagent-stall-kill-live-run):
        // построчный дренаж wait_agent обновляет LAST_EVENT_FILE на каждую
        // потреблённую строку (раньше cat писал только в OUTFILE — метка
        // застаивалась). События идут через дренаж с темпом 1с при stall=2с
        // в течение 5с: stall не срабатывает ВООБЩЕ — не подавлением, а
        // честной свежестью метки (страж: строка watcher_stall_suppressed
        // должна отсутствовать). Полный поток пост-цикловых событий — в
        // events.ndjson (WATCH_KEEP_TMP=1 даёт архив даже при успехе).
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['-s', '30', '-t', '3', '-m', '60'],
            env: [
                // 5 событий по 1с: суммарно 5с > stall=3с, каждый интервал ~1с
                // (с джиттером планировщика < 3с даже под нагрузкой): обновление
                // LAST_EVENT_FILE дренажом обязано держать stall_gap ниже порога.
                'FAKE_RUNNER_LINGER_PACED' => '1:5',
                'WATCH_WATCHER_INTERVAL' => '1',
                'WATCH_KEEP_TMP' => '1',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            processTimeout: 30.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        self::assertStringContainsString(
            'drain=active',
            $log,
            'post-loop events must be consumed in drain phase',
        );
        self::assertStringNotContainsString(
            'watcher_stall_suppressed',
            $log,
            'drain refresh must keep stall_gap below the limit — suppression must not be needed',
        );
        self::assertStringNotContainsString(
            'reason=stall',
            $log,
            'paced drain events must keep the run alive',
        );

        // Пост-цикловые события дренажа — в events.ndjson (все 5, по порядку).
        $eventsFile = dirname($runLog) . '/events/events.ndjson';
        self::assertFileExists($eventsFile, 'WATCH_KEEP_TMP=1 must archive events even on success');
        $events = (string) file_get_contents($eventsFile);
        self::assertStringContainsString('"source":"drain_linger","seq":1', $events);
        self::assertStringContainsString('"source":"drain_linger","seq":5', $events);
    }

    #[Test]
    public function archivedLastEventFileIsWellFormedEpochLine(): void
    {
        // Контракт писателя LAST_EVENT_FILE (TASK-techdebt-watch-subagent-last-event-atomic-write):
        // метка — ровно одна строка «целое число секунд + перевод строки».
        // Watcher читает файл на каждом тике под guard'ом ^[0-9]+$: пустая или
        // частичная запись (truncate-then-write) трактовалась бы как «нет
        // метки» и давала недостоверный stall_gap. Атомарная запись (tmp+mv)
        // гарантирует целостность; здесь фиксируется формат результата на
        // прогоне, где писали ОБА писателя: agent_start — read-цикл,
        // paced-события — дренаж wait_agent (последний ход в файле — его).
        // Дискриминация фикса — не здесь (формат зелёный и на старом
        // truncate-писателе), а в статическом страже
        // lastEventFileHasNoDirectWritersOutsideAtomicHelper (CR-3 ревью 2026-12-16).
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['-s', '30', '-t', '3', '-m', '60'],
            env: [
                'FAKE_RUNNER_LINGER_PACED' => '1:2',
                'WATCH_KEEP_TMP' => '1',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $lastEventFile = dirname($runLog) . '/events/last_event';
        self::assertFileExists(
            $lastEventFile,
            'WATCH_KEEP_TMP=1 must archive last_event for inspection',
        );
        self::assertMatchesRegularExpression(
            '/^\d+\n$/',
            (string) file_get_contents($lastEventFile),
            'last_event must be exactly one epoch-seconds line ending with newline',
        );
    }

    #[Test]
    public function lastEventFileHasNoDirectWritersOutsideAtomicHelper(): void
    {
        // Guard (TASK-techdebt-watch-subagent-last-event-atomic-write, CR-3
        // ревью 2026-12-16): runtime-проверка формата (см.
        // archivedLastEventFileIsWellFormedEpochLine) зелёная и на старом
        // truncate-then-write писателе — окно частичной записи видно только
        // конкурентному читателю и детерминированно не воспроизводится.
        // Защита структурная, по исходнику скрипта: единственный писатель
        // содержимого LAST_EVENT_FILE — helper write_last_event (tmp+mv).
        // Любая новая прямая запись «> "$LAST_EVENT_FILE"» вне helper'а
        // обязана упасть этим тестом: watcher читает метку на каждом тике под
        // guard'ом ^[0-9]+$, частичная запись трактуется как «нет метки» и
        // даёт недостоверный stall_gap.
        $scriptPath = dirname(__DIR__, 6) . '/docs/agents/skills/run-subagent/scripts/watch-subagent.sh';
        $source = (string) file_get_contents($scriptPath);

        $functionBody = static function (string $name) use ($source): string {
            self::assertSame(
                1,
                preg_match('/^' . $name . '\(\) \{\n(.*?)^\}\n/ms', $source, $matches),
                sprintf('function %s() must exist in watch-subagent.sh', $name),
            );

            return (string) $matches[1];
        };

        $helperBody = $functionBody('write_last_event');
        self::assertStringContainsString(
            '> "$tmp_file"',
            $helperBody,
            'write_last_event must write the marker to the unique tmp file, not to the final path',
        );
        self::assertStringContainsString(
            'mv -f "$tmp_file" "$LAST_EVENT_FILE"',
            $helperBody,
            'write_last_event must publish the marker via atomic mv',
        );
        self::assertStringNotContainsString(
            '> "$LAST_EVENT_FILE"',
            $helperBody,
            'write_last_event must not truncate-write the final marker path',
        );

        // Известное безобидное исключение (rev. 2026-12-16, наблюдения §5 —
        // подтверждено ревьювером): truncate-запись метки в начале
        // prepare_attempt_resources. Безопасно потому, что вызов стоит в
        // начале итерации повторов: к этому моменту finish_agent_attempt
        // предыдущей попытки уже убил и дожал watcher (wait), а новый watcher
        // стартует позже — читателя метки в этот момент нет.
        $prepBody = $functionBody('prepare_attempt_resources');
        self::assertStringContainsString(
            'echo "$now_epoch" > "$LAST_EVENT_FILE"',
            $prepBody,
            'known benign marker init must stay inside prepare_attempt_resources',
        );

        // Вне helper'а и prepare_attempt_resources перенаправлений в метку нет
        // (truncate «>», append «>>», clobber-отключение «>|»); mv-в-метку
        // сознательно не проверяется — переименование атомарно само по себе.
        $rest = (string) preg_replace(
            '/^(?:write_last_event|prepare_attempt_resources)\(\) \{\n.*?^\}\n/ms',
            '',
            $source,
        );
        self::assertSame(
            0,
            substr_count($rest, '> "$LAST_EVENT_FILE"')
                + substr_count($rest, '>> "$LAST_EVENT_FILE"')
                + substr_count($rest, '>| "$LAST_EVENT_FILE"'),
            'LAST_EVENT_FILE content must be written only by write_last_event (tmp+mv) '
            . 'and the benign prepare_attempt_resources init — any other direct writer '
            . 'breaks the atomic-write contract',
        );
    }

    #[Test]
    public function drainPhaseHangIsTerminatedBySoftTimeoutInsteadOfStall(): void
    {
        // Диспозиция подавления (TASK-techdebt-watch-subagent-stall-kill-live-run):
        // реально зависший в фазе дренажа процесс НЕ остаётся без присмотра —
        // stall в этой фазе заменён мягким лимитом (watcher продолжает
        // энфорсить soft/hard). До фикса такой запуск умирал по stall
        // (watcher_fired reason=stall); после — по soft_timeout, что и
        // фиксируем как контракт границы фазы. Детект зависаний в read-фазе
        // (stallKillsIdleProcessEvenWithLivenessGate) не изменён.
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['-s', '4', '-t', '2', '-m', '10'],
            env: [
                // «Зависший навсегда» после agent_end: watcher обязан снять
                // запуск по soft, а не по stall.
                'FAKE_RUNNER_LINGER_AFTER_AGENT_END' => '600',
                'WATCH_WATCHER_INTERVAL' => '1',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
            processTimeout: 30.0,
        );

        self::assertFalse($process->isSuccessful());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        self::assertStringContainsString(
            'watcher_stall_suppressed reason=drain_phase',
            $log,
            'stall must be suppressed while the runner is alive in drain phase',
        );
        self::assertStringContainsString(
            'watcher_fired reason=soft_timeout',
            $log,
            'hung drain-phase runner must be terminated by the soft backstop',
        );
        self::assertStringContainsString(
            'drain=active',
            $log,
            'soft_timeout fired line must expose the drain phase (N-3 diagnostics)',
        );
        self::assertStringNotContainsString(
            'reason=stall',
            $log,
            'drain-phase hang must not be attributed to stall',
        );
    }

    #[Test]
    public function drainTailWindowQuietFinalizationIsNotKilledByStall(): void
    {
        // Регресс N-2 (TASK-techdebt-watch-subagent-stall-kill-live-run):
        // хвостовое окно подавления. После возврата wait_agent и до остановки
        // watcher'а исполняется финализация попытки (record_assistant_failure +
        // print_filtered_output). Если маркер дренажа снять в конце wait_agent,
        // тик watcher'а в этом окне при stall_gap >= STALL_TIMEOUT убивал бы уже
        // успешную попытку по stall. Детерминизм: после agent_end дренаж
        // потребляет гигантское событие (~24MB, ~10с — маркер активен), затем
        // раннер тихо дозревает 3с (exec sleep) — к финализации stall_gap >= 2с.
        // jq-проходы финализации и печать text-вывода по ~24MB (~0.6с) заведомо
        // длиннее интервала watcher'а (0.2с) — тик в окне с запасом ~3x
        // (окно длиннее периода; на существенно более быстром железе запас
        // может сжаться — тогда упадёт ассерт heartbeat-следа окна, громко). На коде до фикса этот тик
        // видел drain=idle + gap >= stall + мёртвого агента и стрелял stall;
        // с фиксом маркер живёт до finish_agent_attempt — тик подавлен,
        // запуск успешен. Уникальный след окна: heartbeat при мёртвом агенте
        // (agent_alive=no) ещё с активным маркером (drain=active).
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['--output', 'text,tools', '-s', '45', '-t', '2', '-m', '90'],
            env: [
                'FAKE_RUNNER_BIG_TEXT' => '25165824',
                'FAKE_RUNNER_LINGER_AFTER_AGENT_END' => '3',
                'WATCH_WATCHER_INTERVAL' => '0.2',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            processTimeout: 45.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        self::assertStringContainsString(
            'watcher_stall_suppressed reason=drain_phase',
            $log,
            'ticks over the silence gap must be suppressed while the marker is alive',
        );
        // Хвостовое окно: агент уже мёртв, но маркер ещё стоит — финализация
        // под защитой. Такой heartbeat возможен ТОЛЬКО между возвратом
        // wait_agent и остановкой watcher'а в finish_agent_attempt.
        self::assertStringContainsString(
            'agent_alive=no live=n/a drain=active',
            $log,
            'tail window must keep the drain marker until the watcher is stopped',
        );
        self::assertStringNotContainsString(
            'reason=stall',
            $log,
            'quiet finalization must not be killed by stall (tail window regression)',
        );
        self::assertStringContainsString(
            'reason=success_agent_end',
            $log,
            'run must finish successfully after the quiet finalization window',
        );
        // Финализация реально исполнялась внутри защищённого окна: text-фильтр
        // напечатал гигантский text из единственного дренажного события.
        self::assertStringContainsString(
            'tail-window probe',
            $process->getOutput(),
            'filtered output must be printed by the finalization protected by the marker',
        );
        self::assertGreaterThan(
            1024 * 1024,
            strlen($process->getOutput()),
            'finalization must print the heavy text payload (window longer than the watcher interval)',
        );
    }

    #[Test]
    public function strictModeKillsSilentLiveRunnerInDrainPhase(): void
    {
        // Строгий режим WATCH_STALL_RESPECT_LIVENESS=0 (N-6,
        // TASK-techdebt-watch-subagent-stall-kill-live-run): маркер дренажа
        // подавляет stall только при включённом liveness-гейте. Строгий режим
        // режет и в фазе дренажа, как задокументировано в README: тишина
        // при живом idle-раннере терминируется по stall, подавлений нет.
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['-s', '30', '-t', '2', '-m', '60'],
            env: [
                'FAKE_RUNNER_LINGER_AFTER_AGENT_END' => '4',
                'WATCH_STALL_RESPECT_LIVENESS' => '0',
                'WATCH_WATCHER_INTERVAL' => '1',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
            processTimeout: 30.0,
        );

        self::assertFalse($process->isSuccessful());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        self::assertStringContainsString(
            'watcher_fired reason=stall',
            $log,
            'strict mode must fire stall even in drain phase',
        );
        self::assertStringContainsString(
            'drain=active',
            $log,
            'fired stall line must expose the drain phase for diagnostics',
        );
        self::assertStringContainsString(
            'reason=stall source=watcher',
            $log,
            'summary must attribute the termination to the watcher stall',
        );
        self::assertStringNotContainsString(
            'watcher_stall_suppressed',
            $log,
            'strict mode must not suppress stall in drain phase',
        );
    }

    #[Test]
    public function readPhaseNetworkWaitRunnerIsNotKilledByStall(): void
    {
        // Mitigation-B (N-1, TASK-techdebt-watch-subagent-stall-kill-live-run):
        // read-фаза — тот же физический сценарий, что в инциденте 2026-12-08:
        // живой раннер молча ждёт ответ модели в epoll (wchan=ep_poll),
        // CPU/IO-нуль → liveness idle, тишина > STALL_TIMEOUT. Раннер в сетевом
        // ожидании не подлежит stall ни в in-loop детекторе, ни в watcher
        // (watcher-else): запуск доживает до agent_end. Idle БЕЗ сетевого
        // признака гибнет по stall как раньше
        // (stallKillsIdleProcessEvenWithLivenessGate) — детект зависаний
        // сохранён. Фикстура: bash-раннер ждёт python-ребёнка в epoll —
        // покрывает агрегатную проверку по дереву процесса.
        if (PHP_OS_FAMILY !== 'Linux') {
            self::markTestSkipped('Linux /proc/<pid>/wchan is required for the network-wait regression.');
        }
        if (trim((string) shell_exec('command -v python3 2>/dev/null')) === '') {
            self::markTestSkipped('python3 is required for the epoll network-wait regression.');
        }
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['-s', '30', '-t', '2', '-m', '60'],
            env: [
                // Тишина 5c: минимум два окна read -t (первый замер liveness —
                // консервативно active, сетевая ветка срабатывает со второго),
                // затем agent_end — запуск доживает до успеха.
                'FAKE_RUNNER_EPOLL_LINGER' => '5',
                'WATCH_WATCHER_INTERVAL' => '1',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            processTimeout: 30.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        // In-loop детектор: пауза считается локально (last_event_time),
        // подавление network_wait уходит в stderr как _watch_stall_suppressed.
        self::assertStringContainsString(
            '"reason":"network_wait"',
            $process->getErrorOutput(),
            'in-loop detector must suppress stall for the epoll-blocked runner',
        );

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        self::assertStringContainsString(
            'watcher_stall_suppressed reason=network_wait',
            $log,
            'watcher must suppress stall for the runner tree blocked in epoll',
        );
        self::assertStringNotContainsString(
            'reason=stall',
            $log,
            'network-wait runner must NOT be killed by stall in read phase',
        );
        self::assertStringContainsString(
            'reason=success_agent_end',
            $log,
            'run must survive until the runner returns from the network wait',
        );
    }

    #[Test]
    public function drainMarkerDoesNotLeakAcrossAttempts(): void
    {
        // N-6 (TASK-techdebt-watch-subagent-stall-kill-live-run): гигиена
        // маркера дренажа на границе попыток. Попытка 1 поднимает маркер
        // (дренаж wait_agent при финализации классифицированного отказа) и
        // временный отказ ассистента даёт повтор. Попытка 2 — read-фазное
        // idle-зависание: если маркер протёк, watcher попытки 2 подавит stall
        // (drain=active / watcher_stall_suppressed в её сегменте run.log);
        // при честной зачистке запуск терминируется по stall как раньше.
        // Диагностика prepare_attempt_resources обязана показать clean-состояние
        // без протечек (drain_marker=stale_removed означает унаследованный
        // маркер — дыру в зачистке границы попыток).
        $logDir = $this->tempDir . '/logs';

        $process = $this->runScript(
            arguments: ['-s', '30', '-t', '2', '-m', '60'],
            env: [
                'FAKE_RUNNER_DRAIN_MARKER_HYGIENE' => '1',
                'FAKE_RUNNER_STATE_FILE' => $this->tempDir . '/fake-runner-state',
                'WATCH_WATCHER_INTERVAL' => '1',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
            processTimeout: 30.0,
        );

        self::assertFalse($process->isSuccessful());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        self::assertStringContainsString('attempt=2/3', $log, 'the transient failure must trigger the retry');
        self::assertStringNotContainsString(
            'drain_marker=stale_removed',
            $log,
            'attempt boundary must not leak the drain marker into the next attempt',
        );
        self::assertStringContainsString(
            'drain_marker=clean',
            $log,
            'prepare_attempt_resources must log the marker hygiene state',
        );

        $secondAttempt = (string) strstr($log, 'attempt=2/3');
        self::assertStringContainsString(
            'reason=stall',
            $secondAttempt,
            'read-phase idle hang in attempt 2 must be terminated by stall as before',
        );
        self::assertStringNotContainsString(
            'watcher_stall_suppressed',
            $secondAttempt,
            'attempt 2 must not inherit the previous attempt suppression',
        );
        self::assertStringNotContainsString(
            'drain=active',
            $secondAttempt,
            'attempt 2 watcher must not see the stale drain marker',
        );
    }

    #[Test]
    public function largeSuccessfulEventStreamKeepsExitZeroFullSummaryAndFilteredOutput(): void
    {
        // Регрессия TASK-fix-watch-subagent-sigpipe-exit-141: на большом gaps.tsv
        // вычисление max_gap через `awk | sort -rn | head -1` — early-closing
        // consumer: head закрывает канал, sort ловит SIGPIPE, pipefail превращает
        // присваивание в код 141 и errexit обрывает EXIT-trap УСПЕШНОГО запуска.
        // 50 000 событий без пауз дают >64KB вывода awk (gap-строки) и большой
        // детерминированный поток без ожидания реальных интервалов.
        $logDir = $this->tempDir . '/logs';
        $streamCount = 50000;

        $process = $this->runScript(
            arguments: ['-o', 'text,files'],
            env: [
                'FAKE_RUNNER_STREAM_COUNT' => (string) $streamCount,
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Large stream answer."}]}}',
                    '{"type":"tool_execution_start","toolName":"write","args":{"path":"large.txt","content":"data"}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            softTimeout: 60,
            hardTimeout: 120,
            // Стресс-тест проверяет SIGPIPE/throughput-контракт, а не stall-тайминг.
            // Фейковый раннер, заблокированный на записи в полный FIFO (64KB), спит
            // в write() с нулевой CPU/IO-дельтой — liveness-gate считает его idle,
            // и под нагрузкой CI (reader отстаёт) tight stall=10 давал ложные
            // reason=stall (флейк). 45с поглощают планировочные паузы CI; потолки
            // soft=60/hard=120 сохраняют границу патологического зависания.
            stallTimeout: 45,
            processTimeout: 120.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $output = $process->getOutput();
        self::assertStringContainsString('Large stream answer.', $output);
        self::assertStringContainsString('"toolName":"write"', $output);

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        self::assertStringContainsString('exit_code=0 reason=success_agent_end', $log);
        $expectedEvents = $streamCount + 3;
        self::assertStringContainsString(sprintf('events_total=%d', $expectedEvents), $log);
        self::assertStringContainsString(sprintf('gaps_recorded=%d', $expectedEvents), $log);
        self::assertStringContainsString('max_gap=', $log);
        self::assertStringContainsString('events_by_type:', $log);

        $gapsPosition = strpos($log, 'gaps_recorded=');
        $endPosition = strpos($log, '=== END SUMMARY ===');
        self::assertNotFalse($gapsPosition);
        self::assertNotFalse($endPosition, 'summary must reach the END marker, not get truncated');
        self::assertGreaterThan($gapsPosition, $endPosition, 'END marker must follow gaps diagnostics');
    }

    #[Test]
    public function largeDistinctEventTypeStreamKeepsRunSummaryComplete(): void
    {
        // Диагностический конвейер events_by_type (`... | sort -rn | head -8 | ...`)
        // — тот же класс early-closing consumer: на потоке с 10 000 уникальных
        // типов uniq -c раздувает вывод за буфер канала, head -8 закрывается
        // раньше sort, и EXIT-trap успешного запуска умирает с SIGPIPE (141).
        $logDir = $this->tempDir . '/logs';
        $uniqueTypes = 10000;

        $process = $this->runScript(
            arguments: ['-o', 'text'],
            env: [
                'FAKE_RUNNER_UNIQUE_TYPES' => (string) $uniqueTypes,
                'FAKE_RUNNER_EVENTS' => implode("\n", [
                    '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Distinct types answer."}]}}',
                    '{"type":"agent_end","messages":[]}',
                ]) . "\n",
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            softTimeout: 60,
            hardTimeout: 120,
            // См. комментарий в largeSuccessfulEventStream...: stall-детектор с
            // liveness-gate не отличает «писатель заблокирован на полном FIFO» от
            // зависания; generous stall убирает ложные срабатывания под нагрузкой CI.
            stallTimeout: 45,
            processTimeout: 60.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog, 'run.log not found in ' . $logDir);
        $log = (string) file_get_contents($runLog);

        self::assertStringContainsString('exit_code=0 reason=success_agent_end', $log);
        self::assertStringContainsString('events_by_type:', $log);

        $byTypePosition = strpos($log, 'events_by_type:');
        $endPosition = strpos($log, '=== END SUMMARY ===');
        self::assertNotFalse($byTypePosition);
        self::assertNotFalse($endPosition, 'summary must reach the END marker, not get truncated');
        self::assertGreaterThan($byTypePosition, $endPosition, 'END marker must follow events_by_type diagnostics');
    }

    #[Test]
    public function everyHostRoleProfileContainsRoleInjectionSlot(): void
    {
        // Config-линт: bootstrap-инструкция роли и базовый системный промпт
        // доставляются ТОЛЬКО слотами командного профиля — скрипт сам ничего
        // не добавляет. Каждый профиль каждой роли host-конфига обязан нести
        // @system-prompt или
        // @append-system-prompt, иначе роль не дойдёт до агента.
        $configPath = dirname(__DIR__, 6) . '/config/chains.yaml';
        $config = Yaml::parseFile($configPath);
        self::assertIsArray($config);

        $profiles = $config['command_profiles'] ?? [];
        self::assertNotEmpty($profiles, 'host config must define command_profiles');

        $resolveProfile = static function (mixed $command) use ($profiles): array {
            if (is_string($command)) {
                self::assertArrayHasKey($command, $profiles, 'unknown command profile reference');

                return $profiles[$command]['command'];
            }

            return is_array($command) ? $command : [];
        };

        foreach ($config['roles'] ?? [] as $roleName => $roleConfig) {
            $commands = [];
            if (isset($roleConfig['command_profile'])) {
                $commands[] = $resolveProfile($roleConfig['command_profile']);
            }
            if (isset($roleConfig['command'])) {
                $commands[] = $resolveProfile($roleConfig['command']);
            }
            foreach ($roleConfig['commands_by_complexity'] ?? [] as $level => $command) {
                $commands[] = $resolveProfile($command);
            }

            self::assertNotEmpty(
                $commands,
                sprintf('role "%s" has no command profile (роль без профиля не запустится)', $roleName),
            );

            foreach ($commands as $command) {
                $joined = implode(' ', array_map('strval', $command));
                self::assertMatchesRegularExpression(
                    '/@system-prompt|@append-system-prompt/',
                    $joined,
                    sprintf(
                        'role "%s": командный профиль обязан содержать @system-prompt или @append-system-prompt — иначе роль не дойдёт до агента',
                        $roleName,
                    ),
                );
            }
        }
    }

    // =========================================================================
    // Стражи цепочки резервных профилей (TASK-feat-role-fallback-chain-contract):
    // fallback.profiles / legacy fallback.command в конфиге роли. Поведения
    // переходов (повтор/резерв при отказе) в этих задачах нет — любой отказ —
    // прежний agent_error_event; стражи фиксируют только контракт конфигурации
    // и конверта строки 7.
    // =========================================================================

    #[Test]
    public function runsPrimaryProfileWhenFallbackChainConfigured(): void
    {
        // Роль с цепочкой резервов: исполняется primary (элемент 0 конверта),
        // запуск успешен — резерв не меняет поведение старта.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  primary_profile:
    command: [codex, exec, --json, --model, chain-primary-model, -c, 'model_reasoning_effort="high"']
  reserve_model:
    command: [codex, exec, --json, --model, chain-reserve-model, -c, 'model_reasoning_effort="low"']
roles:
  backend_developer_levsha:
    command_profile: primary_profile
    fallback:
      profiles:
        - reserve_model
YAML);

        $this->runScript();

        self::assertSame('codex', trim((string) file_get_contents($this->runnerCaptureFile)));
        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model chain-primary-model', $args, 'primary (chain element 0) must be executed');
        self::assertStringNotContainsString('chain-reserve-model', $args, 'reserve must not run at startup');
    }

    #[Test]
    public function runsPrimaryProfileForLegacyFallbackSingletonCommand(): void
    {
        // Legacy fallback.command (singleton-резерв): конфиг валиден, исполняется
        // primary; singleton-резерв — цепочка из одного элемента (переходы —
        // будущие задачи).
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  primary_profile:
    command: [codex, exec, --json, --model, legacy-primary-model, -c, 'model_reasoning_effort="high"']
roles:
  backend_developer_levsha:
    command_profile: primary_profile
    fallback:
      command:
        - codex
        - exec
        - --json
        - --model
        - legacy-reserve-model
YAML);

        $this->runScript();

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model legacy-primary-model', $args, 'legacy singleton keeps primary at startup');
        self::assertStringNotContainsString('legacy-reserve-model', $args);
    }

    #[Test]
    public function failsFastWhenFallbackCommandAndProfilesConflict(): void
    {
        // Одновременное задание fallback.command и fallback.profiles — ошибка
        // конфигурации до запуска агента (не приоритет одного поля над другим).
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  primary_profile:
    command: [codex, exec, --json, --model, chain-primary-model]
  reserve_model:
    command: [codex, exec, --json, --model, chain-reserve-model]
roles:
  backend_developer_levsha:
    command_profile: primary_profile
    fallback:
      command:
        - codex
        - exec
        - --json
        - --model
        - legacy-reserve-model
      profiles:
        - reserve_model
YAML);

        $process = $this->runScript(expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString(
            'fallback cannot define both "command" (legacy singleton) and "profiles" (chain)',
            $process->getErrorOutput(),
        );
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'агент не должен запускаться при ошибке конфигурации');
    }

    #[Test]
    public function failsFastWhenFallbackProfileResolvesToPrimaryCommand(): void
    {
        // Резерв, совпадающий с выбранной primary (разные имена профилей, одна
        // команда) — fail-fast: такой резерв не даёт устойчивости и маскирует
        // опечатку конфигурации. Проверка выполняется в PHP-фрагменте резолва
        // до старта раннера (primary зависит от выбранного тира сложности).
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  primary_profile:
    command: [codex, exec, --json, --model, chain-primary-model]
  same_as_primary:
    command: [codex, exec, --json, --model, chain-primary-model]
roles:
  backend_developer_levsha:
    command_profile: primary_profile
    fallback:
      profiles:
        - same_as_primary
YAML);

        $process = $this->runScript(expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString(
            'resolves to the same command as the selected primary profile',
            $process->getErrorOutput(),
        );
        self::assertStringContainsString('same_as_primary', $process->getErrorOutput(), 'имя проблемного профиля в диагностике');
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'агент не должен запускаться при ошибке конфигурации');
    }

    #[Test]
    public function failsFastWhenTwoFallbackProfilesResolveToSameCommand(): void
    {
        // Два резерва с одинаковой командой (разные имена профилей) — fail-fast:
        // дубликат в цепочке не добавляет резервирования и скрывает ошибку
        // конфигурации. Проверка выполняется в PHP-фрагменте резолва.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  primary_profile:
    command: [codex, exec, --json, --model, chain-primary-model]
  reserve_model:
    command: [codex, exec, --json, --model, chain-reserve-model]
  reserve_copy:
    command: [codex, exec, --json, --model, chain-reserve-model]
roles:
  backend_developer_levsha:
    command_profile: primary_profile
    fallback:
      profiles:
        - reserve_model
        - reserve_copy
YAML);

        $process = $this->runScript(expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString(
            'resolves to the same command as an earlier reserve in the chain',
            $process->getErrorOutput(),
        );
        self::assertStringContainsString('reserve_copy', $process->getErrorOutput(), 'имя проблемного профиля в диагностике');
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'агент не должен запускаться при ошибке конфигурации');
    }

    #[Test]
    public function failsFastWhenFallbackProfileNameIsUnknown(): void
    {
        // Неизвестное имя профиля в fallback.profiles — fail-fast: резерв,
        // который нельзя резолвить в command_profiles, не должен дойти до
        // старта агента. Проверка выполняется в PHP-фрагменте резолва.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  primary_profile:
    command: [codex, exec, --json, --model, chain-primary-model]
roles:
  backend_developer_levsha:
    command_profile: primary_profile
    fallback:
      profiles:
        - missing_profile
YAML);

        $process = $this->runScript(expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString(
            'Unknown command profile "missing_profile" for role "backend_developer_levsha" in fallback.profiles',
            $process->getErrorOutput(),
        );
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'агент не должен запускаться при ошибке конфигурации');
    }

    #[Test]
    public function failsFastWhenFallbackProfilesListIsEmpty(): void
    {
        // Пустой fallback.profiles — fail-fast: заданный ключ с пустым списком
        // — признак опечатки или оборванной правки конфигурации; молчаливое
        // отсутствие резерва его скрыло бы. Проверка выполняется в
        // PHP-фрагменте резолва.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  primary_profile:
    command: [codex, exec, --json, --model, chain-primary-model]
roles:
  backend_developer_levsha:
    command_profile: primary_profile
    fallback:
      profiles: []
YAML);

        $process = $this->runScript(expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString(
            'fallback.profiles must be a non-empty ordered list of command profile names',
            $process->getErrorOutput(),
        );
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'агент не должен запускаться при ошибке конфигурации');
    }

    #[Test]
    public function failsFastWhenFallbackProfilesContainsDuplicateName(): void
    {
        // Дубликат имени в fallback.profiles ([reserve_model, reserve_model]) —
        // fail-fast: один и тот же профиль дважды не добавляет резервирования
        // и указывает на ошибку конфигурации. Проверка имени выполняется до
        // резолва команд (см. PHP-фрагмент резолва).
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  primary_profile:
    command: [codex, exec, --json, --model, chain-primary-model]
  reserve_model:
    command: [codex, exec, --json, --model, chain-reserve-model]
roles:
  backend_developer_levsha:
    command_profile: primary_profile
    fallback:
      profiles:
        - reserve_model
        - reserve_model
YAML);

        $process = $this->runScript(expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString(
            'fallback.profiles contains duplicate command profile "reserve_model"',
            $process->getErrorOutput(),
        );
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'агент не должен запускаться при ошибке конфигурации');
    }

    #[Test]
    public function failsFastWhenFallbackProfilesElementIsNotAString(): void
    {
        // Не-строковый элемент списка (число вместо имени профиля) — fail-fast:
        // имя профиля — всегда строка; число в YAML выдаёт испорченный
        // формат (потерянные кавычки, неверный тип элемента). Проверка
        // выполняется в PHP-фрагменте резолва.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  primary_profile:
    command: [codex, exec, --json, --model, chain-primary-model]
roles:
  backend_developer_levsha:
    command_profile: primary_profile
    fallback:
      profiles:
        - 42
YAML);

        $process = $this->runScript(expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString(
            'fallback.profiles[0] must be a command profile name, int given',
            $process->getErrorOutput(),
        );
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'агент не должен запускаться при ошибке конфигурации');
    }

    #[Test]
    public function failsFastOnDamagedProfileChainEnvelope(): void
    {
        // Повреждённый конверт в строке 7 (не разбирается как JSON-массив) —
        // fail-fast до старта раннера. Конверт инжектируется фикстурным php
        // (вытесняет реальный в PATH тестовой среды).
        $this->writeFakePhp();
        $lineSeven = base64_encode('TO_PROFILE_CHAIN_V1:{broken json');

        $process = $this->runScript(expectSuccess: false, env: ['FAKE_PHP_LINE7' => $lineSeven]);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('повреждённый конверт цепочки профилей', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile);
    }

    #[Test]
    public function failsFastOnEmptyProfileChainEnvelope(): void
    {
        // Пустой список в конверте — fail-fast: молчаливый переход на пустой
        // профиль скрыл бы неверный запуск.
        $this->writeFakePhp();

        $process = $this->runScript(expectSuccess: false, env: ['FAKE_PHP_LINE7' => base64_encode('TO_PROFILE_CHAIN_V1:[]')]);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('повреждённый конверт цепочки профилей', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile);
    }

    #[Test]
    public function failsFastOnUnknownProfileChainEnvelopeVersion(): void
    {
        // Неизвестная версия конверта (TO_PROFILE_CHAIN_V2) — fail-fast:
        // bash не угадывает формат, а требует поддержанную версию.
        $this->writeFakePhp();
        $lineSeven = base64_encode('TO_PROFILE_CHAIN_V2:[{"name":"x","command_b64":"eA=="}]');

        $process = $this->runScript(expectSuccess: false, env: ['FAKE_PHP_LINE7' => $lineSeven]);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('неизвестная версия конверта цепочки профилей', $process->getErrorOutput());
        self::assertStringContainsString('TO_PROFILE_CHAIN_V2', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile);
    }

    #[Test]
    public function failsFastOnChainElementWithEmptyCommand(): void
    {
        // Элемент конверта с пустой командой (command_b64 декодируется в один
        // NUL-байт — argv[0] пуст) — fail-fast при выборе профиля.
        $envelope = json_encode([
            ['name' => 'broken_element', 'runner' => 'codex', 'provider' => '', 'model' => '', 'reasoning' => '', 'command_b64' => 'AA=='],
        ], JSON_THROW_ON_ERROR);
        $this->writeFakePhp();

        $process = $this->runScript(expectSuccess: false, env: ['FAKE_PHP_LINE7' => base64_encode('TO_PROFILE_CHAIN_V1:' . $envelope)]);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('цепочки пуста после декодирования base64', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile);
    }

    #[Test]
    public function failsFastWhenProfileFragmentEmitsExtraNinthLine(): void
    {
        // Дрейф контракта вывода: фрагмент печатает девять строк вместо восьми.
        // Вложенный перевод строки в инжектируемой строке 7 фикстуры даёт
        // дополнительную строку в выводе (ожидаемые 8 строк + лишняя). Страж
        // счёта строк в apply_role_profile_defaults обязан пресечь запуск до
        // позиционного разбора sed -n 'Np', иначе строки молча сместятся.
        $this->writeFakePhp();
        $driftedLineSeven = base64_encode('TO_PROFILE_CHAIN_V1:[{"name":"x","command_b64":"eA=="}]')
            . "\nunexpected-ninth-line";

        $process = $this->runScript(expectSuccess: false, env: ['FAKE_PHP_LINE7' => $driftedLineSeven]);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('контракт вывода профиля нарушен', $process->getErrorOutput());
        self::assertStringContainsString('получено 9', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile);
    }

    // =========================================================================
    // Диспетчер резервных профилей (TASK-feat-runner-provider-fallback).
    // Все сценарии используют named pi-профили и append-only capture полного
    // argv: последовательность команд доказывается не только кодом выхода.
    // =========================================================================

    #[Test]
    public function piRunnerFallsBackToReserveProfileAfterInsufficientQuota(): void
    {
        // A1: primary отказал по квоте, первая резервная команда успешна.
        $this->configurePiFallbackChain();
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';
        $modelStateDir = $this->tempDir . '/model-state';
        $argvCapture = $this->tempDir . '/argv-capture.txt';
        $prompt = 'fallback-verbatim-nonsecret-marker';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_MODEL_STATE_DIR' => $modelStateDir,
                'FAKE_RUNNER_ARGV_CAPTURE_FILE' => $argvCapture,
                'FAKE_RUNNER_EVENTS_MODEL_PRIMARY_MODEL' => $this->piFailureEvents(
                    '429: {"code":"insufficient_quota","error":"primary quota exhausted"}',
                ),
                'FAKE_RUNNER_EVENTS_MODEL_RESERVE_MODEL' => $this->piSuccessEvents('Recovered on reserve'),
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            prompt: $prompt,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertStringNotContainsString('_watch_error', $process->getErrorOutput());
        self::assertStringContainsString('Предупреждение: работа продолжается на резервном профиле reserve_one', $process->getErrorOutput());
        self::assertStringContainsString('"type":"_watch_fallback"', $process->getErrorOutput());
        self::assertStringContainsString('"from":"primary_pi","to":"reserve_one"', $process->getErrorOutput());
        self::assertStringContainsString('primary quota exhausted', $process->getOutput());
        self::assertStringContainsString('Recovered on reserve', $process->getOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertStringContainsString(
            'fallback_transition from=primary_pi to=reserve_one error_class=provider error_code=insufficient_quota text=',
            $log,
        );
        self::assertStringContainsString('primary quota exhausted', $log);
        self::assertStringContainsString(
            'fallback_profile_active profile=reserve_one runner=pi provider=reserve-provider model=reserve-model reasoning=medium',
            $log,
        );
        self::assertStringContainsString('fallback_runner_cmd: pi --mode json -p', $log);
        self::assertStringContainsString('--task <user-prompt masked>', $log);
        self::assertStringNotContainsString($prompt, $log);
        self::assertSame(1, substr_count($log, 'attempt=1/3 profile=primary_pi'));
        self::assertSame(1, substr_count($log, 'attempt=1/3 profile=reserve_one'));
        self::assertSame(0, substr_count($log, 'retry_scheduled'));
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
        self::assertStringContainsString('attempts_total=2 retries_total=0', $log);
        self::assertStringContainsString('fallbacks_total=1 fallback_used=yes final_profile=reserve_one', $log);
        self::assertStringContainsString('exit_code=0 reason=success_agent_end', $log);

        $calls = file($argvCapture, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($calls);
        self::assertCount(2, $calls);
        self::assertStringContainsString('call=1 model=primary-model model_attempt=1 argv=pi ', $calls[0]);
        self::assertStringContainsString('call=2 model=reserve-model model_attempt=1 argv=pi ', $calls[1]);
        self::assertSame(['1', '2'], explode("\n", trim((string) file_get_contents($stateFile))));
        self::assertSame('1', trim((string) file_get_contents($modelStateDir . '/PRIMARY_MODEL.calls')));
        self::assertSame('1', trim((string) file_get_contents($modelStateDir . '/RESERVE_MODEL.calls')));
    }

    #[Test]
    public function piRunnerFallbackExhaustionReportsLastFailureAndAllProfiles(): void
    {
        // A2: все три команды отказали по квоте; вторая попытка на резерве не
        // принимается за ложный успех, а attempt-NNN/ не перезаписываются.
        $this->configurePiFallbackChain();
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';
        $modelStateDir = $this->tempDir . '/model-state';
        $argvCapture = $this->tempDir . '/argv-capture.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_MODEL_STATE_DIR' => $modelStateDir,
                'FAKE_RUNNER_ARGV_CAPTURE_FILE' => $argvCapture,
                'FAKE_RUNNER_EVENTS_MODEL_PRIMARY_MODEL' => $this->piFailureEvents(
                    '429 insufficient_quota primary exhausted',
                ),
                'FAKE_RUNNER_EVENTS_MODEL_RESERVE_MODEL' => $this->piFailureEvents(
                    '429 insufficient_quota reserve one exhausted',
                ),
                'FAKE_RUNNER_EVENTS_MODEL_RESERVE_TWO_MODEL' => $this->piFailureEvents(
                    '429 insufficient_quota reserve two exhausted',
                ),
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(1, $process->getExitCode(), $process->getErrorOutput());
        self::assertStringContainsString('"reason":"fallback_exhausted"', $process->getErrorOutput());
        self::assertStringContainsString('"error_class":"provider"', $process->getErrorOutput());
        self::assertStringContainsString('"error_code":"insufficient_quota"', $process->getErrorOutput());
        self::assertStringContainsString('"profile":"reserve_two"', $process->getErrorOutput());
        self::assertStringContainsString('"attempts_total":3', $process->getErrorOutput());
        self::assertStringContainsString(
            'Резервные профили исчерпаны: primary_pi → reserve_one → reserve_two; последний отказ: insufficient_quota:',
            $process->getErrorOutput(),
        );
        self::assertStringContainsString('reserve two exhausted', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertSame(2, substr_count($log, 'fallback_transition'));
        self::assertStringContainsString('fallback_transition from=reserve_one to=reserve_two', $log);
        self::assertStringContainsString('fallback_exhausted profiles=primary_pi → reserve_one → reserve_two', $log);
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
        self::assertStringContainsString('attempts_total=3 retries_total=0', $log);
        self::assertStringContainsString('fallbacks_total=2 fallback_used=yes final_profile=reserve_two', $log);
        self::assertStringContainsString('reason=fallback_exhausted', $log);
        self::assertStringContainsString('error_class=provider error_code=insufficient_quota', $log);
        self::assertSame(0, substr_count($log, 'retry_scheduled'));

        $calls = file($argvCapture, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($calls);
        self::assertCount(3, $calls);
        self::assertStringContainsString('model=primary-model model_attempt=1', $calls[0]);
        self::assertStringContainsString('model=reserve-model model_attempt=1', $calls[1]);
        self::assertStringContainsString('model=reserve-two-model model_attempt=1', $calls[2]);

        // N-4 + G-2: глобальная нумерация и маркерное доказательство, что
        // корневой архив принадлежит именно последней (третьей) попытке.
        $runDir = (string) dirname($runLog);
        self::assertStringContainsString(
            'primary exhausted',
            (string) file_get_contents($runDir . '/attempt-001/events.ndjson'),
        );
        self::assertStringContainsString(
            'reserve one exhausted',
            (string) file_get_contents($runDir . '/attempt-002/events.ndjson'),
        );
        self::assertStringContainsString(
            'reserve two exhausted',
            (string) file_get_contents($runDir . '/events/events.ndjson'),
        );
        self::assertStringNotContainsString(
            'primary exhausted',
            (string) file_get_contents($runDir . '/events/events.ndjson'),
        );
    }

    #[Test]
    public function piRunnerRetriesTransientFailureOnReserveWithIdenticalCommand(): void
    {
        // Резервная команда: временный сбой → повтор той же команды → успех.
        // Per-command attempt=k/N сбрасывается, глобальные артефакты — нет.
        $this->configurePiFallbackChain();
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';
        $modelStateDir = $this->tempDir . '/model-state';
        $argvCapture = $this->tempDir . '/argv-capture.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_MODEL_STATE_DIR' => $modelStateDir,
                'FAKE_RUNNER_ARGV_CAPTURE_FILE' => $argvCapture,
                'FAKE_RUNNER_EVENTS_MODEL_PRIMARY_MODEL' => $this->piFailureEvents(
                    '429 insufficient_quota primary exhausted',
                ),
                'FAKE_RUNNER_EVENTS_MODEL_RESERVE_MODEL_ATTEMPT_1' => $this->piFailureEvents(
                    'Request timed out after 30s',
                ),
                'FAKE_RUNNER_EVENTS_MODEL_RESERVE_MODEL_ATTEMPT_2' => $this->piSuccessEvents(
                    'Reserve recovered after retry',
                ),
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_KEEP_TMP' => '1',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertStringContainsString('"type":"_watch_retry"', $process->getErrorOutput());
        self::assertStringNotContainsString('_watch_error', $process->getErrorOutput());

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertSame(1, substr_count($log, 'attempt=1/3 profile=primary_pi'));
        self::assertSame(1, substr_count($log, 'attempt=1/3 profile=reserve_one'));
        self::assertSame(1, substr_count($log, 'attempt=2/3 profile=reserve_one'));
        self::assertSame(0, substr_count($log, 'attempt=3/3'));
        self::assertStringContainsString('retry_scheduled next_attempt=2 reason=network_timeout pause=0s', $log);
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
        self::assertStringContainsString('attempts_total=3 retries_total=1', $log);
        self::assertStringContainsString('fallbacks_total=1 fallback_used=yes final_profile=reserve_one', $log);

        $calls = file($argvCapture, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($calls);
        self::assertCount(3, $calls);
        self::assertStringContainsString('model=reserve-model model_attempt=1', $calls[1]);
        self::assertStringContainsString('model=reserve-model model_attempt=2', $calls[2]);
        $reserveArgvOne = substr($calls[1], (int) strpos($calls[1], 'argv='));
        $reserveArgvTwo = substr($calls[2], (int) strpos($calls[2], 'argv='));
        self::assertSame($reserveArgvOne, $reserveArgvTwo, 'retry on reserve must rerun identical argv');

        // G-2 на успешном запуске: предыдущие каталоги не затёрты, корневой
        // архив содержит маркер именно успешного повтора резервной команды.
        $runDir = (string) dirname($runLog);
        self::assertStringContainsString(
            'primary exhausted',
            (string) file_get_contents($runDir . '/attempt-001/events.ndjson'),
        );
        self::assertStringContainsString(
            'Request timed out after 30s',
            (string) file_get_contents($runDir . '/attempt-002/events.ndjson'),
        );
        self::assertStringContainsString(
            'Reserve recovered after retry',
            (string) file_get_contents($runDir . '/events/events.ndjson'),
        );
    }

    #[Test]
    public function piRunnerLastAssistantTurnWinsOnReserveProfile(): void
    {
        // Last-wins на резерве: не-последний отказ квоты не вызывает новый
        // переход, потому что последний assistant message_end успешен.
        $this->configurePiFallbackChain();
        $logDir = $this->tempDir . '/logs';
        $argvCapture = $this->tempDir . '/argv-capture.txt';
        $reserveEvents = implode("\n", [
            '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"429 insufficient_quota stale reserve failure"}}',
            '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Reserve internally recovered"}],"stopReason":"stop"}}',
            '{"type":"agent_end","messages":[]}',
        ]) . "\n";

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $this->tempDir . '/fake-runner-state.txt',
                'FAKE_RUNNER_MODEL_STATE_DIR' => $this->tempDir . '/model-state',
                'FAKE_RUNNER_ARGV_CAPTURE_FILE' => $argvCapture,
                'FAKE_RUNNER_EVENTS_MODEL_PRIMARY_MODEL' => $this->piFailureEvents(
                    '429 insufficient_quota primary exhausted',
                ),
                'FAKE_RUNNER_EVENTS_MODEL_RESERVE_MODEL' => $reserveEvents,
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertStringNotContainsString('_watch_error', $process->getErrorOutput());
        $calls = file($argvCapture, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($calls);
        self::assertCount(2, $calls);
        self::assertStringContainsString('model=reserve-model', $calls[1]);

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertSame(1, substr_count($log, 'fallback_transition'));
        self::assertSame(1, substr_count($log, 'assistant_error'));
        self::assertStringNotContainsString('stale reserve failure', $log);
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
        self::assertStringContainsString('attempts_total=2 retries_total=0', $log);
        self::assertStringContainsString('fallbacks_total=1 fallback_used=yes final_profile=reserve_one', $log);
        self::assertStringContainsString('exit_code=0 reason=success_agent_end', $log);
    }

    #[Test]
    public function piRunnerTransientExhaustionDoesNotTraverseConfiguredFallbackChain(): void
    {
        // B3 с настроенной цепочкой: ровно три вызова primary, резерв не нужен.
        $this->configurePiFallbackChain();
        $logDir = $this->tempDir . '/logs';
        $argvCapture = $this->tempDir . '/argv-capture.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $this->tempDir . '/fake-runner-state.txt',
                'FAKE_RUNNER_MODEL_STATE_DIR' => $this->tempDir . '/model-state',
                'FAKE_RUNNER_ARGV_CAPTURE_FILE' => $argvCapture,
                'FAKE_RUNNER_EVENTS_MODEL_PRIMARY_MODEL' => $this->piFailureEvents(
                    'Request timed out after 30s',
                ),
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(1, $process->getExitCode());
        self::assertStringContainsString('"reason":"provider_retries_exhausted"', $process->getErrorOutput());
        self::assertStringNotContainsString('_watch_fallback', $process->getErrorOutput());
        $calls = file($argvCapture, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($calls);
        self::assertCount(3, $calls);
        foreach ($calls as $index => $call) {
            self::assertStringContainsString('model=primary-model model_attempt=' . ($index + 1), $call);
        }
        $argv = array_map(
            static fn(string $call): string => substr($call, (int) strpos($call, 'argv=')),
            $calls,
        );
        self::assertSame([$argv[0], $argv[0], $argv[0]], $argv);

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertSame(0, substr_count($log, 'fallback_transition'));
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
        self::assertStringContainsString('attempts_total=3 retries_total=2', $log);
        self::assertStringContainsString('fallbacks_total=0 fallback_used=no final_profile=primary_pi', $log);
        self::assertStringContainsString('reason=provider_retries_exhausted', $log);
    }

    /**
     * C1/C2/D1/D2/F4: настроенный резерв не меняет эскалацию неподходящих кодов.
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function fallbackChainEscalationProvider(): iterable
    {
        yield 'C1 agent error' => ['Malformed tool schema in turn', 'agent', 'agent_error'];
        yield 'D1 numeric false positive' => ['Indexed 3500 items', 'agent', 'agent_error'];
        yield 'D2 quota false positive' => ['Loaded quotas_file for project', 'agent', 'agent_error'];
        yield 'F4 access denied' => ['403 Forbidden', 'provider', 'access_denied'];
    }

    #[Test]
    #[DataProvider('fallbackChainEscalationProvider')]
    public function piRunnerNonFallbackErrorsEscalateWithSinglePrimaryAttempt(
        string $errorMessage,
        string $expectedClass,
        string $expectedCode,
    ): void {
        $this->configurePiFallbackChain();
        $logDir = $this->tempDir . '/logs';
        $argvCapture = $this->tempDir . '/argv-capture.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $this->tempDir . '/fake-runner-state.txt',
                'FAKE_RUNNER_MODEL_STATE_DIR' => $this->tempDir . '/model-state',
                'FAKE_RUNNER_ARGV_CAPTURE_FILE' => $argvCapture,
                'FAKE_RUNNER_EVENTS_MODEL_PRIMARY_MODEL' => $this->piFailureEvents($errorMessage),
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(1, $process->getExitCode());
        self::assertStringContainsString('"reason":"agent_error_event"', $process->getErrorOutput());
        self::assertStringNotContainsString('_watch_fallback', $process->getErrorOutput());
        self::assertSame(1, substr_count((string) file_get_contents($argvCapture), 'argv=pi'));
        self::assertStringContainsString('model=primary-model', (string) file_get_contents($argvCapture));
        self::assertStringNotContainsString('reserve-model', (string) file_get_contents($argvCapture));

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertStringContainsString(
            sprintf('assistant_error class=%s code=%s', $expectedClass, $expectedCode),
            $log,
        );
        self::assertSame(1, substr_count($log, 'attempt=1/3 profile=primary_pi'));
        self::assertSame(0, substr_count($log, 'fallback_transition'));
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
        self::assertStringContainsString('attempts_total=1 retries_total=0', $log);
        self::assertStringContainsString('fallbacks_total=0 fallback_used=no final_profile=primary_pi', $log);
    }

    #[Test]
    public function piRunnerUnknownErrorEscalatesWithSinglePrimaryAttemptAndConfiguredChain(): void
    {
        // C2: stopReason=error без текста — unknown, ни повтора, ни резерва.
        $this->configurePiFallbackChain();
        $logDir = $this->tempDir . '/logs';
        $argvCapture = $this->tempDir . '/argv-capture.txt';
        $unknownEvents = '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error"}}'
            . "\n" . '{"type":"agent_end","messages":[]}' . "\n";

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $this->tempDir . '/fake-runner-state.txt',
                'FAKE_RUNNER_MODEL_STATE_DIR' => $this->tempDir . '/model-state',
                'FAKE_RUNNER_ARGV_CAPTURE_FILE' => $argvCapture,
                'FAKE_RUNNER_EVENTS_MODEL_PRIMARY_MODEL' => $unknownEvents,
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(1, $process->getExitCode());
        self::assertStringContainsString('"error_class":"unknown"', $process->getErrorOutput());
        self::assertSame(1, substr_count((string) file_get_contents($argvCapture), 'argv=pi'));
        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertStringContainsString('assistant_error class=unknown code=unknown', $log);
        self::assertSame(0, substr_count($log, 'fallback_transition'));
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
        self::assertStringContainsString('attempts_total=1 retries_total=0', $log);
        self::assertStringContainsString('fallbacks_total=0 fallback_used=no final_profile=primary_pi', $log);
    }

    #[Test]
    public function piRunnerProcessFailureDoesNotTraverseConfiguredFallbackChain(): void
    {
        // H1: отказ процесса вне потока событий — прежняя эскалация, один вызов.
        $this->configurePiFallbackChain();
        $logDir = $this->tempDir . '/logs';
        $argvCapture = $this->tempDir . '/argv-capture.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $this->tempDir . '/fake-runner-state.txt',
                'FAKE_RUNNER_MODEL_STATE_DIR' => $this->tempDir . '/model-state',
                'FAKE_RUNNER_ARGV_CAPTURE_FILE' => $argvCapture,
                'FAKE_RUNNER_EVENTS_MODEL_PRIMARY_MODEL' => '{"type":"agent_end","messages":[]}' . "\n",
                'FAKE_RUNNER_EXIT_CODE' => '42',
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(1, $process->getExitCode());
        self::assertStringContainsString('"reason":"runner_failed_after_agent_end"', $process->getErrorOutput());
        self::assertSame(1, substr_count((string) file_get_contents($argvCapture), 'argv=pi'));
        self::assertStringNotContainsString('reserve-model', (string) file_get_contents($argvCapture));
        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertSame(0, substr_count($log, 'fallback_transition'));
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
        self::assertStringContainsString('attempts_total=1 retries_total=0', $log);
        self::assertStringContainsString('fallbacks_total=0 fallback_used=no final_profile=primary_pi', $log);
        self::assertStringContainsString('reason=runner_failed_after_agent_end', $log);
    }

    #[Test]
    public function piRunnerQuotaWithoutConfiguredFallbackKeepsLegacyAgentError(): void
    {
        // I1: старая конфигурация без списка — agent_error_event и один запуск.
        $logDir = $this->tempDir . '/logs';
        $argvCapture = $this->tempDir . '/argv-capture.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $this->tempDir . '/fake-runner-state.txt',
                'FAKE_RUNNER_ARGV_CAPTURE_FILE' => $argvCapture,
                'FAKE_RUNNER_EVENTS' => $this->piFailureEvents('429 insufficient_quota primary exhausted'),
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
            processTimeout: 30.0,
        );

        self::assertSame(1, $process->getExitCode());
        self::assertStringContainsString('"reason":"agent_error_event"', $process->getErrorOutput());
        self::assertStringNotContainsString('_watch_fallback', $process->getErrorOutput());
        self::assertSame(1, substr_count((string) file_get_contents($argvCapture), 'argv=pi'));
        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertSame(1, substr_count($log, 'attempt=1/3'));
        self::assertSame(0, substr_count($log, 'fallback'));
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
        self::assertStringContainsString('attempts_total=1 retries_total=0', $log);
        self::assertStringContainsString('reason=agent_error_event', $log);
        self::assertStringContainsString('error_class=provider error_code=insufficient_quota', $log);
    }

    #[Test]
    public function fallbackProfileWithDuplicatePromptSlotFailsFastBeforePrimaryAttempt(): void
    {
        // N-3/CR-4: ошибка любого элемента конверта отклоняется до первого
        // запуска primary, а не после его побочных эффектов и расхода токенов.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  primary_pi:
    command: [pi, --mode, json, -p, --model, primary-model, --task, "@user-prompt"]
  broken_reserve:
    command: [pi, --mode, json, -p, --model, reserve-model, --task, "@user-prompt", --again, "@user-prompt"]
roles:
  team_lead_alex:
    command_profile: primary_pi
    fallback:
      profiles:
        - broken_reserve
YAML);

        $process = $this->runScript(
            roleFile: $this->piRoleFile,
            expectSuccess: false,
            softTimeout: 20,
            hardTimeout: 40,
        );

        self::assertSame(1, $process->getExitCode());
        self::assertStringContainsString('в резервном командном профиле', $process->getErrorOutput());
        self::assertStringContainsString('более одного раза (2)', $process->getErrorOutput());
        self::assertStringNotContainsString('_watch_error', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'invalid reserve must reject the whole run before primary starts');
    }

    #[Test]
    public function piFallbackProfileFlagsWarnAtPreflightAndActivation(): void
    {
        // CR-3: предупреждение резерва печатается в предпроверке всей цепочки
        // и повторяется при фактической активации этого профиля.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  primary_pi:
    command: [pi, --mode, json, -p, --model, primary-model, --task, "@user-prompt"]
  reserve_without_json:
    command: [pi, -p, --model, reserve-model, --task, "@user-prompt"]
roles:
  team_lead_alex:
    command_profile: primary_pi
    fallback:
      profiles:
        - reserve_without_json
YAML);
        $argvCapture = $this->tempDir . '/argv-capture.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $this->tempDir . '/fake-runner-state.txt',
                'FAKE_RUNNER_MODEL_STATE_DIR' => $this->tempDir . '/model-state',
                'FAKE_RUNNER_ARGV_CAPTURE_FILE' => $argvCapture,
                'FAKE_RUNNER_EVENTS_MODEL_PRIMARY_MODEL' => $this->piFailureEvents(
                    '429 insufficient_quota primary exhausted',
                ),
                'FAKE_RUNNER_EVENTS_MODEL_RESERVE_MODEL' => $this->piSuccessEvents('Reserve recovered'),
                'WATCH_RETRY_INITIAL_DELAY' => '0',
            ],
            roleFile: $this->piRoleFile,
            softTimeout: 20,
            hardTimeout: 40,
            stallTimeout: 10,
        );

        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertSame(
            2,
            substr_count($process->getErrorOutput(), "Предупреждение: профиль pi роли 'team_lead_alex' без флагов --mode json -p"),
            'reserve warning is expected once during preflight and once during activation',
        );
        self::assertStringContainsString('(отсутствуют: --mode json)', $process->getErrorOutput());
        self::assertSame(2, substr_count((string) file_get_contents($argvCapture), 'argv=pi'));
    }

    #[Test]
    public function fallbackTransitionDoesNotExtendSoftBudget(): void
    {
        // CR-2/N-4: primary возвращает квоту уже за пределами soft. Диспетчер
        // обязан завершить запуск терминальным soft_timeout, не стартуя резерв.
        $this->configurePiFallbackChain();
        $logDir = $this->tempDir . '/logs';
        $stateFile = $this->tempDir . '/fake-runner-state.txt';
        $argvCapture = $this->tempDir . '/argv-capture.txt';

        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_STATE_FILE' => $stateFile,
                'FAKE_RUNNER_MODEL_STATE_DIR' => $this->tempDir . '/model-state',
                'FAKE_RUNNER_ARGV_CAPTURE_FILE' => $argvCapture,
                'FAKE_RUNNER_DELAY_BEFORE_EVENTS' => '2',
                'FAKE_RUNNER_EVENTS_MODEL_PRIMARY_MODEL' => $this->piFailureEvents(
                    '429 insufficient_quota primary exhausted after soft deadline',
                ),
                'FAKE_RUNNER_EVENTS_MODEL_RESERVE_MODEL' => $this->piSuccessEvents('Reserve must not start'),
                'WATCH_RETRY_INITIAL_DELAY' => '0',
                'WATCH_WATCHER_INTERVAL' => '10',
                'WATCH_LOG_DIR' => $logDir,
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
            softTimeout: 1,
            hardTimeout: 20,
            stallTimeout: 5,
            processTimeout: 15.0,
        );

        self::assertSame(1, $process->getExitCode());
        self::assertStringContainsString('"type":"_watch_timeout","reason":"soft"', $process->getErrorOutput());
        self::assertStringNotContainsString('_watch_fallback', $process->getErrorOutput());
        self::assertStringNotContainsString('_watch_error', $process->getErrorOutput());
        self::assertSame('1', trim((string) file_get_contents($stateFile)), 'exactly one runner call is allowed');
        $calls = file($argvCapture, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($calls);
        self::assertCount(1, $calls);
        self::assertStringContainsString('model=primary-model model_attempt=1', $calls[0]);

        $runLog = $this->findLatestRunLog($logDir);
        self::assertNotNull($runLog);
        $log = (string) file_get_contents($runLog);
        self::assertStringContainsString('reason=soft_timeout', $log);
        self::assertStringContainsString('attempts_total=1 retries_total=0', $log);
        self::assertStringContainsString('fallbacks_total=0 fallback_used=no final_profile=primary_pi', $log);
        self::assertSame(0, substr_count($log, 'fallback_transition'));
        self::assertSame(1, substr_count($log, '=== RUN SUMMARY ==='));
    }

    private function configurePiFallbackChain(): void
    {
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  primary_pi:
    command: [pi, --mode, json, -p, --provider, primary-provider, --model, primary-model, --thinking, high, --task, "@user-prompt"]
  reserve_one:
    command: [pi, --mode, json, -p, --provider, reserve-provider, --model, reserve-model, --thinking, medium, --task, "@user-prompt"]
  reserve_two:
    command: [pi, --mode, json, -p, --provider, reserve-two-provider, --model, reserve-two-model, --thinking, low, --task, "@user-prompt"]
roles:
  team_lead_alex:
    command_profile: primary_pi
    fallback:
      profiles:
        - reserve_one
        - reserve_two
YAML);
    }

    private function piFailureEvents(string $errorMessage): string
    {
        $event = (string) json_encode([
            'type' => 'message_end',
            'message' => [
                'role' => 'assistant',
                'content' => [],
                'stopReason' => 'error',
                'errorMessage' => $errorMessage,
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return $event . "\n" . '{"type":"agent_end","messages":[]}' . "\n";
    }

    private function piSuccessEvents(string $text): string
    {
        $event = (string) json_encode([
            'type' => 'message_end',
            'message' => [
                'role' => 'assistant',
                'content' => [['type' => 'text', 'text' => $text]],
                'stopReason' => 'stop',
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return $event . "\n" . '{"type":"agent_end","messages":[]}' . "\n";
    }

    /**
     * Фикстурный php для стражей bash-стороны конверта: вытесняет реальный php
     * в PATH (fakeBinDir стоит первым) и печатает готовые 8 строк резолва —
     * позволяет подать в строке 7 произвольное содержимое (повреждённый
     * конверт, неизвестная версия). Контент строки 7 передаётся в runScript()
     * через env FAKE_PHP_LINE7 (set -u фикстуры требует явной переменной).
     */
    private function writeFakePhp(): void
    {
        $path = $this->fakeBinDir . '/php';
        file_put_contents($path, <<<'BASH'
#!/usr/bin/env bash
set -euo pipefail
cat > /dev/null
printf 'codex\n'
printf '\n'
printf 'fake-model\n'
printf 'high\n'
printf '\n'
printf 'C3\n'
printf '%s\n' "$FAKE_PHP_LINE7"
printf 'explicit\n'
BASH);
        chmod($path, 0755);
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $env
     */
    private function runScript(
        array $arguments = [],
        array $env = [],
        ?string $roleFile = null,
        string $prompt = 'Test prompt',
        bool $expectSuccess = true,
        ?int $stallTimeout = 2,
        ?int $softTimeout = 2,
        ?int $hardTimeout = 4,
        float $processTimeout = 10.0,
        bool $injectDefaultComplexity = true,
        ?string $stdin = null,
        bool $async = false,
    ): Process {
        $projectRoot = dirname(__DIR__, 6);
        $script = $projectRoot . '/docs/agents/skills/run-subagent/scripts/watch-subagent.sh';
        $path = $this->fakeBinDir . PATH_SEPARATOR . (getenv('PATH') ?: '');

        $command = [$script];
        if ($softTimeout !== null) {
            $command[] = '-s';
            $command[] = (string) $softTimeout;
        }
        if ($stallTimeout !== null) {
            $command[] = '-t';
            $command[] = (string) $stallTimeout;
        }
        if ($hardTimeout !== null) {
            $command[] = '-m';
            $command[] = (string) $hardTimeout;
        }
        $command[] = '-r';
        $command[] = $roleFile ?? $this->roleFile;

        // Молчаливый дефолт C3 удалён из скрипта: без --task-id/--complexity
        // запуск завершается ошибкой. Helper подставляет нейтральный C3, чтобы
        // существующие сценарии проверяли своё поведение, а не валидацию уровня.
        $hasComplexitySource = false;
        foreach ($arguments as $argument) {
            if ($argument === '--complexity' || $argument === '--task-id') {
                $hasComplexitySource = true;
                break;
            }
        }
        if (!$hasComplexitySource && $injectDefaultComplexity) {
            $arguments = [...$arguments, '--complexity', 'C3'];
        }

        // stdin задан — промпт подаётся на вход самого скрипта (его «промпт из
        // stdin»), позиционный аргумент не передаётся.
        $positionalArguments = $stdin !== null ? [] : [$prompt];

        $process = new Process(
            array_merge($command, $arguments, $positionalArguments),
            $projectRoot,
            array_merge(
                [
                    'PATH' => $path,
                    'CHAINS_CONFIG' => $this->chainsConfig,
                    'RUNNER_CAPTURE_FILE' => $this->runnerCaptureFile,
                    'ARGS_CAPTURE_FILE' => $this->argsCaptureFile,
                    'STDIN_CAPTURE_FILE' => $this->stdinCaptureFile,
                    // Изоляция областей логов (TASK-techdebt-watch-subagent-signal-attribution):
                    // без явного WATCH_LOG_DIR тестовые запуски пишут в
                    // var/log/watch-subagent-tests/ и не смешиваются с боевыми.
                    // Явный WATCH_LOG_DIR из $env перекрывает (array_merge ниже).
                    'WATCH_LOG_AREA' => 'tests',
                ],
                $env,
            ),
        );
        if ($stdin !== null) {
            $process->setInput($stdin);
        }
        $process->setTimeout($processTimeout);
        if ($async) {
            // Асинхронный режим — для сценариев внешнего сигнала запущенному
            // watch-процессу (posix_kill по getPid()). Завершение — сам тест
            // (wait + свои ассерты); check-логика expectSuccess не применяется.
            $process->start();

            return $process;
        }
        $process->run();

        if ($expectSuccess) {
            self::assertTrue(
                $process->isSuccessful(),
                $process->getErrorOutput() . $process->getOutput(),
            );
            self::assertNotSame('', trim($process->getOutput()));
        }

        return $process;
    }

    /**
     * Запуск скрипта в «проекте-потребителе» (симуляция Composer-установки,
     * ориентир — usesConsumerProjectRoleProfileWhenInstalledThroughComposer):
     * PROJECT_ROOT скрипта — временный каталог потребителя, поэтому файл задачи
     * для --task-id ищется в его todo/, а не в репозитории пакета.
     *
     * Конфигурация роли различает тиры: умолчание C3 → mid-model, поле файла
     * C4 → high-model, явный --complexity C2 → low-model.
     *
     * --task-id передаётся всегда: без него helper runScript() подставил бы
     * --complexity C3 и замаскировал путь по умолчанию.
     *
     * @param list<string> $arguments дополнительные аргументы (например,
     *        ['--complexity', 'C2']) перед обязательным позиционным промптом
     */
    private function runScriptWithConsumerTask(
        string $taskId,
        ?string $taskContent,
        array $arguments = [],
        bool $expectSuccess = true,
    ): Process {
        $consumerRoot = $this->consumerTaskDir($taskId);
        $this->installConsumerProject($consumerRoot, taskId: $taskId, taskContent: $taskContent);

        return $this->runConsumerScript(
            $consumerRoot,
            $taskId,
            arguments: $arguments,
            prompt: 'Consumer task file scenario',
            expectSuccess: $expectSuccess,
        );
    }

    /**
     * Собирает «проект-потребитель» (симуляция Composer-установки пакета):
     * навык копируется в vendor/prikotov/task-orchestrator/…, autoload —
     * symlink на vendor/autoload.php корневого репозитория.
     *
     * Фикстура отличается от запуска в корне репозитория (важно для сценариев
     * --task-id): PROJECT_ROOT скрипта — корень потребителя, поэтому файл
     * задачи для --task-id ищется в его todo/, а роль и chains.yaml берутся
     * тоже из потребителя, а не из репозитория пакета.
     *
     * @param string|null $chainsYaml содержимое config/chains.yaml; null —
     *        каноничные три тира (см. defaultConsumerChainsYaml())
     * @param string|null $taskId идентификатор задачи (файл todo/<id>.todo.md)
     * @param string|null $taskContent содержимое файла задачи; null — файл
     *        не создаётся (сценарий «файл отсутствует»)
     */
    private function installConsumerProject(
        string $consumerRoot,
        ?string $chainsYaml = null,
        ?string $taskId = null,
        ?string $taskContent = null,
    ): void {
        $projectRoot = dirname(__DIR__, 6);
        $vendorDir = $consumerRoot . '/vendor';
        $installedSkillDir = $vendorDir . '/prikotov/task-orchestrator/docs/agents/skills/run-subagent';
        $consumerRoleFile = $consumerRoot . '/docs/agents/roles/team/backend_developer_levsha.ru.md';
        $consumerConfig = $consumerRoot . '/config/chains.yaml';

        mkdir($installedSkillDir . '/scripts', 0777, true);
        mkdir(dirname($consumerRoleFile), 0777, true);
        mkdir(dirname($consumerConfig), 0777, true);
        mkdir($consumerRoot . '/todo', 0777, true);
        copy(
            $projectRoot . '/docs/agents/skills/run-subagent/scripts/watch-subagent.sh',
            $installedSkillDir . '/scripts/watch-subagent.sh',
        );
        copy(
            $projectRoot . '/docs/agents/skills/run-subagent/scripts/subagent_system.txt',
            $installedSkillDir . '/scripts/subagent_system.txt',
        );
        chmod($installedSkillDir . '/scripts/watch-subagent.sh', 0755);
        symlink($projectRoot . '/vendor/autoload.php', $vendorDir . '/autoload.php');

        file_put_contents($consumerRoleFile, "# Consumer role\n");
        file_put_contents($consumerConfig, $chainsYaml ?? $this->defaultConsumerChainsYaml());
        if ($taskId !== null && $taskContent !== null) {
            file_put_contents($consumerRoot . '/todo/' . $taskId . '.todo.md', $taskContent);
        }
    }

    /**
     * Каноничный конфиг потребителя: три тира с различными маркерами модели
     * (low/mid/high), чтобы сценарии различали C2/C3/C4 по args-capture.
     */
    private function defaultConsumerChainsYaml(): string
    {
        return <<<'YAML'
command_profiles:
  role_low:
    command: [codex, exec, --json, --model, low-model, -c, 'model_reasoning_effort="low"']
  role_mid:
    command: [codex, exec, --json, --model, mid-model, -c, 'model_reasoning_effort="medium"']
  role_high:
    command: [codex, exec, --json, --model, high-model, -c, 'model_reasoning_effort="high"']
roles:
  backend_developer_levsha:
    commands_by_complexity:
      C2: role_low
      C3: role_mid
      C4: role_high
YAML;
    }

    /**
     * Запуск скрипта в собранном потребительском окружении (см.
     * installConsumerProject): фиксированные таймауты -s 2 -t 2 -m 4, роль
     * потребителя, обязательный --task-id. Capture-файлы общие с остальными
     * сценариями; журнал — WATCH_LOG_DIR внутри потребителя.
     *
     * @param list<string> $arguments дополнительные аргументы перед позиционным промптом
     */
    private function runConsumerScript(
        string $consumerRoot,
        string $taskId,
        array $arguments = [],
        string $prompt = 'Consumer scenario',
        bool $expectSuccess = true,
    ): Process {
        $script = $consumerRoot . '/vendor/prikotov/task-orchestrator/docs/agents/skills/run-subagent/scripts/watch-subagent.sh';
        $process = new Process(
            [
                $script,
                '-s',
                '2',
                '-t',
                '2',
                '-m',
                '4',
                '-r',
                $consumerRoot . '/docs/agents/roles/team/backend_developer_levsha.ru.md',
                '--task-id',
                $taskId,
                ...$arguments,
                $prompt,
            ],
            $consumerRoot,
            [
                'PATH' => $this->fakeBinDir . PATH_SEPARATOR . (getenv('PATH') ?: ''),
                'RUNNER_CAPTURE_FILE' => $this->runnerCaptureFile,
                'ARGS_CAPTURE_FILE' => $this->argsCaptureFile,
                'STDIN_CAPTURE_FILE' => $this->stdinCaptureFile,
                'WATCH_LOG_DIR' => $consumerRoot . '/var/log',
            ],
        );
        $process->setTimeout(10);
        $process->run();

        if ($expectSuccess) {
            self::assertTrue(
                $process->isSuccessful(),
                $process->getErrorOutput() . $process->getOutput(),
            );
        }

        return $process;
    }

    private function consumerTaskDir(string $taskId): string
    {
        return $this->tempDir . '/consumer-task-' . $taskId;
    }

    private function writeFakeRunner(string $name): void
    {
        $path = $this->fakeBinDir . '/' . $name;
        file_put_contents($path, <<<'BASH'
#!/usr/bin/env bash
set -euo pipefail
printf '%s\n' "$(basename "$0")" > "$RUNNER_CAPTURE_FILE"
printf '%s\n' "$*" > "$ARGS_CAPTURE_FILE"
cat > "$STDIN_CAPTURE_FILE"
# Attempt-aware механика (TASK-feat-watch-subagent-transient-retry): счётчик
# вызовов (append-only в файле состояния) и выбор событий по номеру вызова
# (FAKE_RUNNER_EVENTS_ATTEMPT_<N>). Без FAKE_RUNNER_STATE_FILE поведение
# прежнее (FAKE_RUNNER_EVENTS для каждого вызова) — существующие сценарии
# не зависят от счётчика и не должны его задавать.
fake_attempt=0
if [[ -n "${FAKE_RUNNER_STATE_FILE:-}" ]]; then
    if [[ -f "$FAKE_RUNNER_STATE_FILE" ]]; then
        fake_attempt=$(($(tail -n 1 "$FAKE_RUNNER_STATE_FILE") + 1))
    else
        fake_attempt=1
    fi
    printf '%s\n' "$fake_attempt" >> "$FAKE_RUNNER_STATE_FILE"
fi

# Profile-aware механика (TASK-feat-runner-provider-fallback): модель —
# безопасный маркер профиля цепочки. Счётчик внутри модели и полный argv
# добавляются в отдельные append-only файлы, старые capture-файлы выше не
# меняют своей семантики. События можно задать как
# FAKE_RUNNER_EVENTS_MODEL_<MODEL>_ATTEMPT_<N> или …_MODEL_<MODEL>.
fake_model=""
fake_previous_arg=""
for fake_arg in "$@"; do
    if [[ "$fake_previous_arg" == "--model" ]]; then
        fake_model="$fake_arg"
    fi
    if [[ "$fake_arg" == --model=* ]]; then
        fake_model="${fake_arg#--model=}"
    fi
    fake_previous_arg="$fake_arg"
done
fake_model_key="$(printf '%s' "${fake_model:-no-model}" | tr '[:lower:]' '[:upper:]' | sed 's/[^A-Z0-9_]/_/g')"
fake_profile_attempt="$fake_attempt"
if [[ -n "${FAKE_RUNNER_MODEL_STATE_DIR:-}" ]]; then
    mkdir -p "$FAKE_RUNNER_MODEL_STATE_DIR"
    fake_model_state_file="$FAKE_RUNNER_MODEL_STATE_DIR/${fake_model_key}.calls"
    if [[ -f "$fake_model_state_file" ]]; then
        fake_profile_attempt=$(($(tail -n 1 "$fake_model_state_file") + 1))
    else
        fake_profile_attempt=1
    fi
    printf '%s\n' "$fake_profile_attempt" >> "$fake_model_state_file"
fi
if [[ -n "${FAKE_RUNNER_ARGV_CAPTURE_FILE:-}" ]]; then
    printf 'call=%s model=%s model_attempt=%s argv=' "$fake_attempt" "${fake_model:-<none>}" "$fake_profile_attempt" >> "$FAKE_RUNNER_ARGV_CAPTURE_FILE"
    printf '%q ' "$(basename "$0")" "$@" >> "$FAKE_RUNNER_ARGV_CAPTURE_FILE"
    printf '\n' >> "$FAKE_RUNNER_ARGV_CAPTURE_FILE"
fi
if [[ "$fake_attempt" -gt 1 && -n "${FAKE_RUNNER_PID_AUDIT_FILE:-}" ]]; then
    # Проверка границы предыдущей попытки ДО работы текущей: run.log уже
    # содержит PID её watcher/drain/агента. Живой процесс здесь означает утечку
    # через finish_agent_attempt, а не просто задержку финального cleanup.
    previous_run_log=$(find "$WATCH_LOG_DIR" -mindepth 2 -maxdepth 2 -name run.log -type f -print -quit)
    while read -r resource pid; do
        if kill -0 "$pid" 2>/dev/null; then
            printf 'before_attempt=%d %s=alive pid=%s\n' "$fake_attempt" "$resource" "$pid" >> "$FAKE_RUNNER_PID_AUDIT_FILE"
        else
            printf 'before_attempt=%d %s=dead pid=%s\n' "$fake_attempt" "$resource" "$pid" >> "$FAKE_RUNNER_PID_AUDIT_FILE"
        fi
    done < <(
        awk -v marker="attempt=${fake_attempt}/" 'index($0, marker) { exit } { print }' "$previous_run_log" \
            | sed -nE 's/.*(agent_started|watcher_started|pipe_drain_started) pid=([0-9]+).*/\1 \2/p'
    )
fi
if [[ "${FAKE_RUNNER_LIVENESS_RETRY:-0}" == "1" ]]; then
    # Регресс CR-1: первая попытка переживает read -t за счёт IO-активности,
    # затем даёт временный отказ. Вторая молчит 1.4с при stall=1: её первый
    # замер обязан быть консервативно active, иначе старая CPU/IO-база первого
    # PID даст ложный stall за 0.4с до успешного события.
    if [[ "$fake_attempt" -eq 1 ]]; then
        for ((i = 0; i < 14; i++)); do
            printf 'attempt one telemetry tick\n' >&2
            sleep 0.1
        done
        printf '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"Request timed out after 30s"}}\n'
        printf '{"type":"agent_end","messages":[]}\n'
    else
        sleep 1.4
        printf '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"Recovered with fresh liveness baseline"}],"stopReason":"stop"}}\n'
        printf '{"type":"agent_end","messages":[]}\n'
    fi
    sleep 0.2
    exit "${FAKE_RUNNER_EXIT_CODE:-0}"
fi
if [[ "${FAKE_RUNNER_HANG:-0}" == "1" ]]; then
    # Симуляция зависания: одно событие, затем тишина. При большом stall-timeout
    # read блокируется, in-loop проверки soft/hard не исполняются.
    # exec (CR-1, тот же класс, что в LINGER-ветке): bash замещается sleep —
    # kill_agent_tree достаёт PID напрямую; без exec bash умирает от TERM раньше
    # сбора потомков, а sleep 60 сиротой (PPID=1) держит write-end пайпов и
    # подвешивает make check/конвейеры до минуты.
    printf '{"type":"agent_start"}\n'
    exec sleep 60
    exit 0
fi
if [[ -n "${FAKE_RUNNER_SPAWN_SLEEPER:-}" ]]; then
    # Регресс сирот (TASK-techdebt-watch-subagent-kill-agent-tree-descendant-snapshot):
    # bash-раннер остаётся собой (НЕ exec) и растит долгоживущего ребёнка
    # (sleep). kill_agent_tree шлёт TERM родителю — bash умирает мгновенно,
    # ребёнок перепадает init; до фикса (снапшот потомков ДО сигнала)
    # посмертный pgrep -P <мёртвый pid> возвращал пусто и SIGKILL до сироты
    # не доходил. PID ребёнка — в файл (детерминированная улика теста),
    # сам раннер ждёт ребёнка в wait: idle (ноль CPU/IO) и вне epoll —
    # честный stall без подавлений.
    printf '{"type":"agent_start"}\n'
    sleep "$FAKE_RUNNER_SPAWN_SLEEPER" &
    if [[ -n "${FAKE_RUNNER_SLEEPER_PID_FILE:-}" ]]; then
        printf '%s\n' "$!" > "$FAKE_RUNNER_SLEEPER_PID_FILE"
    fi
    wait || true
    exit 0
fi
if [[ "${FAKE_RUNNER_HANG_CPU:-0}" == "1" ]]; then
    # Симуляция «работает, но молчит» на чистом CPU: одно событие, затем
    # busy-loop в самом процессе агента (AGENT_PID) — ноль IO-активности.
    # Стартовое IO (capture-файлы, agent_start) выполняется до первого
    # liveness-замера и попадает в базу /proc/<pid>/io, поэтому все последующие
    # IO-дельты нулевые: live=active в heartbeat'ах может дать только CPU-ветка
    # process_is_active (TASK-techdebt-process-is-active-cpu-coverage).
    # Ограничение 60с — страховка от осиротевшего процесса, если скрипт не
    # успел убить дерево агента; watcher терминирует запуск раньше (soft).
    printf '{"type":"agent_start"}\n'
    end=$((SECONDS + 60))
    while [ "$SECONDS" -lt "$end" ]; do :; done
    exit 0
fi
if [[ "${FAKE_RUNNER_HANG_ACTIVE:-0}" == "1" ]]; then
    # Симуляция «работает, но молчит»: одно событие, затем тишина в потоке, но
    # процесс IO-активен (telemetry-loop: периодическая телеметрия в stderr —
    # по аналогии с прогресс-выводом реальных раннеров) — process_is_active
    # должен видеть active.
    # Телеметрия — детерминированное IO-свидетельство активности. Один busy-loop
    # флеймит под нагрузкой: CPU-дельта ps times квантуется целыми секундами, и
    # у голодного процесса (<1 CPU-сек за окно) дельта = 0 при нулевом IO —
    # watcher/основной цикл признают процесс idle и убивают по stall раньше
    # soft_timeout (TASK-test-watchsubagent-stall-flaky). Каждая запись инкрементирует wchar в
    # /proc/<pid>/io без квантования; cadence 0.1 с привязан к wall-clock и даёт
    # несколько записей на каждое liveness-окно watcher'а.
    printf '{"type":"agent_start"}\n'
    end=$((SECONDS + 120))
    while [ "$SECONDS" -lt "$end" ]; do
        printf 'telemetry tick\n' >&2
        sleep 0.1
    done
    exit 0
fi
if [[ -n "${FAKE_RUNNER_BIG_TEXT:-}" ]]; then
    # Тяжёлое финализационное окно (регресс N-2,
    # TASK-techdebt-watch-subagent-stall-kill-live-run): гигантский text (~24MB)
    # уходит ПОСЛЕ agent_end — его потребляет дренаж wait_agent (маркер активен,
    # подавление stall). bash read из пайпа читает по байту: 24MB — это ~10с
    # честного потребления дренажем (в подавленной фазе это допустимо), тогда
    # как через read-цикл та же строка съела бы тот же бюджет в НЕподавленной
    # read-фазе и собрала бы ложный stall (CPU/IO-дельты побайтового читателя
    # квантуются непредсказуемо). После потребления большого события раннер
    # тихо дозревает LINGER секунд (exec sleep — CR-1): к моменту финализации
    # stall_gap >= STALL_TIMEOUT, и тик watcher'а в окне между возвратом
    # wait_agent и остановкой watcher'а (jq-проходы record_assistant_failure +
    # filter_text/filter_tools по ~24MB — заведомо дольше интервала watcher'а:
    # окно длиннее периода — математическая гарантия тика) обязан быть
    # подавлен маркером; на коде до фикса этот же тик стрелял stall.
    # Ветва ОБЯЗАНА стоять выше FAKE_RUNNER_LINGER_*: та матчится по непустой
    # строке LINGER (включая "0") и замещает процесс exec sleep'ом раньше.
    big_text="tail-window probe$(printf '%*s' "${FAKE_RUNNER_BIG_TEXT}" | tr ' ' 'x')"
    printf '{"type":"agent_start"}\n'
    printf '{"type":"agent_end","messages":[]}\n'
    printf '{"type":"message_end","message":{"role":"assistant","content":[{"type":"text","text":"%s"}],"stopReason":"stop"}}\n' "$big_text"
    exec sleep "${FAKE_RUNNER_LINGER_AFTER_AGENT_END:-0}"
fi
if [[ -n "${FAKE_RUNNER_LINGER_AFTER_AGENT_END:-}${FAKE_RUNNER_LINGER_PACED:-}" ]]; then
    # Живой раннер в фазе дренажа
    # (TASK-techdebt-watch-subagent-stall-kill-live-run): agent_end уже ушёл в
    # основной цикл, но процесс ещё жив и финализируется дольше STALL_TIMEOUT.
    # Основной цикл в это время заблокирован в wait_agent — последующие события
    # потребляет дренаж, read-цикл на них не влияет. Репродукция инцидента
    # 2026-12-08 (pi/kimi): запуск жив, метка LAST_EVENT_FILE устаревает,
    # watcher по старой логике убивал запуск по stall.
    # FAKE_RUNNER_LINGER_AFTER_AGENT_END=<сек> — тихая (idle) пауза после
    # agent_end: подавление stall в фазе дренажа обязано спасти запуск.
    # FAKE_RUNNER_LINGER_PACED=<интервал>:<число> — серия событий с темпом
    # (интервал < STALL_TIMEOUT, суммарно > STALL_TIMEOUT): построчный дренаж
    # обновляет LAST_EVENT_FILE, и stall не срабатывает вовсе (без подавления).
    printf '{"type":"agent_start"}\n'
    printf '{"type":"agent_end","messages":[]}\n'
    if [[ -n "${FAKE_RUNNER_LINGER_AFTER_AGENT_END:-}" ]]; then
        # exec обязателен (CR-1 ревью): bash ЗАМЕЩАЕТСЯ sleep, kill_agent_tree
        # достаёт этот PID kill -9 напрямую. Обычный sleep оставлял сироту:
        # bash умирает от TERM раньше сбора потомков, sleep перепадает init
        # (PPID=1) и держит write-end пайпов — make check (подстановка $(...))
        # и phpunit-конвейеры висят до конца паузы (до 10 минут при linger 600).
        exec sleep "$FAKE_RUNNER_LINGER_AFTER_AGENT_END"
    fi
    if [[ -n "${FAKE_RUNNER_LINGER_PACED:-}" ]]; then
        linger_interval="${FAKE_RUNNER_LINGER_PACED%%:*}"
        linger_count="${FAKE_RUNNER_LINGER_PACED##*:}"
        for ((linger_i = 1; linger_i <= linger_count; linger_i++)); do
            sleep "$linger_interval"
            printf '{"type":"message_update","source":"drain_linger","seq":%d}\n' "$linger_i"
        done
    fi
    exit 0
fi
if [[ -n "${FAKE_RUNNER_EPOLL_LINGER:-}" ]]; then
    # Mitigation-B (TASK-techdebt-watch-subagent-stall-kill-live-run):
    # read-фаза, живой раннер в сетевом ожидании. agent_start — и раннер
    # уходит в epoll-ожидание (python3 selectors.DefaultSelector →
    # EpollSelector на Linux, wchan=ep_poll) на N секунд без CPU/IO:
    # liveness idle, но это легитимное ожидание сети — stall не должен
    # стрелять ни in-loop, ни в watcher; запуск доживает до agent_end.
    # Без exec: bash ждёт потомка в wait (сам вне epoll), python-ребёнок —
    # в epoll; агрегатная проверка сети по потомкам
    # (runner_tree_in_network_wait) покрывается. Естественный выход обоих
    # процессов сирот не оставляет (готовый путь успеха); на kill-путях
    # потомков достаёт kill_agent_tree.
    printf '{"type":"agent_start"}\n'
    python3 -c 'import sys, selectors
sel = selectors.DefaultSelector()
sel.select(float(sys.argv[1]))
print("{\"type\":\"agent_end\",\"messages\":[]}", flush=True)' "$FAKE_RUNNER_EPOLL_LINGER"
    exit 0
fi
if [[ "${FAKE_RUNNER_DRAIN_MARKER_HYGIENE:-0}" == "1" ]]; then
    # N-6 (TASK-techdebt-watch-subagent-stall-kill-live-run): гигиена маркера
    # дренажа на границе попыток. Попытка 1: временный отказ ассистента +
    # agent_end + короткая тихая пауза (wait_agent поднимает маркер дренажа;
    # после фикса N-2 маркер живёт до finish_agent_attempt). Попытка 2:
    # read-фазное idle-зависание — если маркер протёк через границу попыток,
    # watcher попытки 2 подавит stall (drain=active / watcher_stall_suppressed
    # в её сегменте run.log); при честной зачистке запуск терминируется по
    # stall как раньше. exec-паузы (CR-1): раннер замещается sleep — сирот и
    # висящих write-end пайпов не остаётся на любом пути остановки.
    if [[ "$fake_attempt" -eq 1 ]]; then
        printf '{"type":"agent_start"}\n'
        printf '{"type":"message_end","message":{"role":"assistant","content":[],"stopReason":"error","errorMessage":"Request timed out after 30s"}}\n'
        printf '{"type":"agent_end","messages":[]}\n'
        exec sleep 1
    fi
    printf '{"type":"agent_start"}\n'
    exec sleep 60
fi
if [[ -n "${FAKE_RUNNER_DELAY_BEFORE_EVENTS:-}" ]]; then
    # Детерминированно пересекаем общий soft/hard-рубеж до классифицированного
    # отказа: страж диспетчера проверяет запрет нового перехода после дедлайна.
    sleep "$FAKE_RUNNER_DELAY_BEFORE_EVENTS"
fi
if [[ -n "${FAKE_RUNNER_STDERR:-}" ]]; then
    printf '%s\n' "$FAKE_RUNNER_STDERR" >&2
fi
if [[ -n "${FAKE_RUNNER_STREAM_COUNT:-}" ]]; then
    # Большой детерминированный поток событий без пауз: каждое событие даёт
    # строку в gaps.tsv watcher'а (TASK-fix-watch-subagent-sigpipe-exit-141).
    for ((i = 0; i < FAKE_RUNNER_STREAM_COUNT; i++)); do
        printf '{"type":"noise","seq":%d}\n' "$i"
    done
fi
if [[ -n "${FAKE_RUNNER_UNIQUE_TYPES:-}" ]]; then
    # Поток с большим числом РАЗЛИЧНЫХ типов: раздувает uniq -c в events_by_type
    # сводки — раннее закрытие head -8 ловит SIGPIPE (141) под pipefail.
    for ((i = 0; i < FAKE_RUNNER_UNIQUE_TYPES; i++)); do
        printf '{"type":"noise_%06d","seq":%d}\n' "$i" "$i"
    done
fi
model_attempt_events_var="FAKE_RUNNER_EVENTS_MODEL_${fake_model_key}_ATTEMPT_${fake_profile_attempt}"
model_events_var="FAKE_RUNNER_EVENTS_MODEL_${fake_model_key}"
attempt_events_var="FAKE_RUNNER_EVENTS_ATTEMPT_${fake_attempt}"
if [[ "$fake_profile_attempt" -ge 1 && -n "${!model_attempt_events_var:-}" ]]; then
    printf '%s' "${!model_attempt_events_var}"
elif [[ -n "${!model_events_var:-}" ]]; then
    printf '%s' "${!model_events_var}"
elif [[ "$fake_attempt" -ge 1 && -n "${!attempt_events_var:-}" ]]; then
    printf '%s' "${!attempt_events_var}"
elif [[ -n "${FAKE_RUNNER_EVENTS:-}" ]]; then
    printf '%s' "$FAKE_RUNNER_EVENTS"
elif [[ "$(basename "$0")" == "codex" ]]; then
    if [[ "${FAKE_RUNNER_AGENT_END:-1}" == "1" ]]; then
        printf '{"type":"item.completed","item":{"type":"agent_message","text":"codex fake output"}}\n'
        printf '{"type":"turn.completed","usage":{"input_tokens":1,"output_tokens":1}}\n'
    else
        printf '{"type":"session"}\n'
    fi
elif [[ "${FAKE_RUNNER_AGENT_END:-1}" == "1" ]]; then
    printf '{"type":"agent_end"}\n'
else
    printf '{"type":"session"}\n'
fi
sleep 0.2
exit "${FAKE_RUNNER_EXIT_CODE:-0}"
BASH);
        chmod($path, 0755);
    }

    private function findLatestRunLog(string $logDir): ?string
    {
        if (!is_dir($logDir)) {
            return null;
        }

        $latest = null;
        $latestMtime = 0;
        foreach ((array) glob($logDir . '/*', GLOB_ONLYDIR) as $entry) {
            $runLog = $entry . '/run.log';
            if (is_file($runLog) && filemtime($runLog) > $latestMtime) {
                $latestMtime = filemtime($runLog);
                $latest = $runLog;
            }
        }

        return $latest;
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $itemPath = $path . '/' . $item;
            if (is_dir($itemPath)) {
                $this->removeDirectory($itemPath);
                continue;
            }

            unlink($itemPath);
        }

        rmdir($path);
    }
}
