<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Docs\Agents\Skills\RunSubagent;

use PHPUnit\Framework\Attributes\CoversNothing;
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
    public function usesConsumerProjectRoleProfileWhenInstalledThroughComposer(): void
    {
        $projectRoot = dirname(__DIR__, 6);
        $consumerRoot = $this->tempDir . '/consumer';
        $vendorDir = $consumerRoot . '/vendor';
        $installedSkillDir = $vendorDir . '/prikotov/task-orchestrator/docs/agents/skills/run-subagent';
        $consumerRoleFile = $consumerRoot . '/docs/agents/roles/team/backend_developer_levsha.ru.md';
        $consumerConfig = $consumerRoot . '/config/chains.yaml';

        mkdir($installedSkillDir . '/scripts', 0777, true);
        mkdir(dirname($consumerRoleFile), 0777, true);
        mkdir(dirname($consumerConfig), 0777, true);
        mkdir($consumerRoot . '/todo', 0777, true);
        mkdir($consumerRoot . '/config/prompts/subagent', 0777, true);
        file_put_contents($consumerRoot . '/todo/TASK-consumer.todo.md', "---\ncomplexity: C4\n---\n");
        file_put_contents($consumerRoot . '/config/prompts/subagent/base_system.md', "Consumer base system prompt.\n");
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
        file_put_contents($consumerConfig, <<<'YAML'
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
YAML);

        $process = new Process(
            [
                $installedSkillDir . '/scripts/watch-subagent.sh',
                '-s',
                '2',
                '-t',
                '2',
                '-m',
                '4',
                '-r',
                $consumerRoleFile,
                '--task-id',
                'TASK-consumer',
                'Consumer project profile',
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
        $process = $this->runScript(
            env: [
                'FAKE_RUNNER_AGENT_END' => '0',
            ],
            roleFile: $this->piRoleFile,
            expectSuccess: false,
        );

        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('"reason":"missing_agent_end"', $process->getErrorOutput());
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
                ],
                $env,
            ),
        );
        if ($stdin !== null) {
            $process->setInput($stdin);
        }
        $process->setTimeout($processTimeout);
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
        $projectRoot = dirname(__DIR__, 6);
        $consumerRoot = $this->consumerTaskDir($taskId);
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
        file_put_contents($consumerConfig, <<<'YAML'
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
YAML);
        if ($taskContent !== null) {
            file_put_contents($consumerRoot . '/todo/' . $taskId . '.todo.md', $taskContent);
        }

        $process = new Process(
            [
                $installedSkillDir . '/scripts/watch-subagent.sh',
                '-s',
                '2',
                '-t',
                '2',
                '-m',
                '4',
                '-r',
                $consumerRoleFile,
                '--task-id',
                $taskId,
                ...$arguments,
                'Consumer task file scenario',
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
if [[ "${FAKE_RUNNER_HANG:-0}" == "1" ]]; then
    # Симуляция зависания: одно событие, затем тишина. При большом stall-timeout
    # read блокируется, in-loop проверки soft/hard не исполняются.
    printf '{"type":"agent_start"}\n'
    sleep 60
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
if [[ -n "${FAKE_RUNNER_EVENTS:-}" ]]; then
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
