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
    public function explicitRunnerMatchingRoleCommandProfileRunsProfileVerbatim(): void
    {
        // --runner — проверка согласованности: совпал с раннером профиля — no-op,
        // команда профиля исполняется дословно (совместимость прежних вызовов).
        $this->runScript(arguments: ['--runner', 'codex']);

        self::assertSame('codex', trim((string) file_get_contents($this->runnerCaptureFile)));

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model role-model', $args);
        self::assertStringContainsString('model_reasoning_effort="xhigh"', $args);
    }

    #[Test]
    public function explicitRunnerMismatchFailsFast(): void
    {
        // --runner — проверка согласованности: не совпал с раннером командного
        // профиля — ошибка запуска (профиль — единственный источник истины).
        $process = $this->runScript(arguments: ['--runner', 'pi'], expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString("использует раннер 'codex'", $process->getErrorOutput());
        self::assertStringContainsString("передан --runner 'pi'", $process->getErrorOutput());
        self::assertStringContainsString('профиль — единственный источник истины', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'fail-fast before runner start');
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

        $process = $this->runScript(arguments: ['--runner', 'pi'], expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('нет командного профиля', $process->getErrorOutput());
        self::assertStringContainsString('command_profile/commands_by_complexity', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'fail-fast before runner start');
    }

    #[Test]
    public function envRunnerModelProviderAndReasoningDoNotInfluenceCommand(): void
    {
        // Решение владельца 2026-12-01: env RUNNER/PROVIDER/MODEL/REASONING больше
        // не читаются — команда берётся только из командного профиля роли.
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
    public function cliModelMismatchWithProfileFailsFast(): void
    {
        // --model — проверка согласованности: значение отличается от извлечённого
        // из профиля — ошибка запуска с подсказкой «измените командный профиль».
        $process = $this->runScript(
            arguments: ['--model', 'cli-model'],
            expectSuccess: false,
        );

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString("--model 'cli-model' не совпадает", $process->getErrorOutput());
        self::assertStringContainsString("('role-model')", $process->getErrorOutput());
        self::assertStringContainsString('измените командный профиль', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'fail-fast before runner start');
    }

    #[Test]
    public function cliReasoningMismatchWithProfileFailsFast(): void
    {
        // --reasoning — проверка согласованности: профиль codex задаёт reasoning
        // через model_reasoning_effort, извлекается «xhigh» — «medium» отличается.
        $process = $this->runScript(
            arguments: ['--reasoning', 'medium'],
            expectSuccess: false,
        );

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString("--reasoning 'medium' не совпадает", $process->getErrorOutput());
        self::assertStringContainsString("('xhigh')", $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'fail-fast before runner start');
    }

    #[Test]
    public function cliProviderMismatchWithProfileFailsFast(): void
    {
        // codex-профиль не содержит --provider: явный --provider отличается от
        // извлечённого (пустого) — ошибка согласованности (не «только для pi»);
        // пустое значение в профиле печатается подсказкой, а не ('') (O-5).
        $process = $this->runScript(
            arguments: ['--provider', 'cli-provider'],
            expectSuccess: false,
        );

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString("--provider 'cli-provider' не совпадает", $process->getErrorOutput());
        self::assertStringContainsString('в профиле провайдер не задан', $process->getErrorOutput());
        self::assertStringContainsString('измените командный профиль', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'fail-fast before runner start');
    }

    #[Test]
    public function cliProviderMatchingProfileRunsProfileVerbatim(): void
    {
        // O-1 ревью 2026-12-01: позитивный кейс — --provider совпал со значением
        // из pi-профиля — no-op, команда профиля исполняется дословно.
        $process = $this->runScript(roleFile: $this->piRoleFile, arguments: ['--provider', 'zai']);

        self::assertSame(0, $process->getExitCode());
        self::assertSame('pi', trim((string) file_get_contents($this->runnerCaptureFile)));
        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--provider zai', $args);
        self::assertStringContainsString('--model pi-role-model', $args);
    }

    #[Test]
    public function runnerMismatchMessageIncludesProfileHint(): void
    {
        // O-5 ревью 2026-12-01: сообщение --runner — единственное без подсказки
        // «измените командный профиль» — подсказка добавлена (паритет с остальными).
        $process = $this->runScript(arguments: ['--runner', 'pi'], expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('измените командный профиль (config/chains.yaml)', $process->getErrorOutput());
    }

    #[Test]
    public function missingChainsConfigFailsFast(): void
    {
        // O-3 ревью 2026-12-01: fail-fast ветка load_role_profile — конфигурация
        // ролей не найдена (для проектов-потребителей без chains.yaml это
        // breaking-поведение: тихого пропуска больше нет).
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
        // O-3 ревью 2026-12-01: fail-fast ветка load_role_profile — битый YAML:
        // профиль не молча пропускается, запуск завершается ошибкой парсинга.
        file_put_contents($this->chainsConfig, "command_profiles: [битый yaml\nroles: \"незакрытая строка\n");

        $process = $this->runScript(expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString('Unable to parse', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile, 'fail-fast before runner start');
    }

    #[Test]
    public function cliProviderMismatchWithGenericProfileFailsFast(): void
    {
        // generic-профиль (unknown CLI) без --provider: явный --provider не
        // совпадает с извлечённым из профиля — та же ошибка согласованности.
        file_put_contents($this->chainsConfig, <<<'YAML'
command_profiles:
  worker_profile:
    command:
      - fakeworker
      - run
      - --flag
      - value
roles:
  backend_developer_levsha:
    command_profile: worker_profile
YAML);

        $process = $this->runScript(arguments: ['--provider', 'cli-provider'], expectSuccess: false);

        self::assertNotSame(0, $process->getExitCode());
        self::assertStringContainsString("--provider 'cli-provider' не совпадает", $process->getErrorOutput());
        self::assertFileDoesNotExist($this->runnerCaptureFile);
    }

    #[Test]
    public function cliOverridesMatchingProfileRunSuccessfully(): void
    {
        // Совпадение явных флагов с профилем — no-op (совместимость прежних
        // вызовов): команда профиля исполняется дословно.
        $this->runScript(arguments: [
            '--runner', 'codex',
            '--model', 'role-model',
            '--reasoning', 'xhigh',
        ]);

        $args = (string) file_get_contents($this->argsCaptureFile);
        self::assertStringContainsString('--model role-model', $args);
        self::assertStringContainsString('model_reasoning_effort="xhigh"', $args);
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

    // ──── Контракт v2: дословный профиль, проверки согласованности, валидатор ────────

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
        // O-1: fail-fast по вхождениям, не элементам — два слота в одном элементе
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
        // CR-1: patsub_replacement (bash >= 5.2, включён по умолчанию) разворачивал
        // '&' в replacement как совпавший слот, а '\&' — терял backslash: промпт
        // молча портился. Регрессия: &, && и \& должны прийти в раннер дословно.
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
        // CR-4: полный промпт не должен попадать в run-log (секреты/объём):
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
        // не содержит — полный runner_cmd в логе сохраняется (CR-4).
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
        // CR-6: --mode=json — валидная встроенная форма пары --mode json;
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
            arguments: ['--runner', 'pi', '-o', 'text'],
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
    public function codexRunnerCompletesOnTurnCompletedAndExtractsItemText(): void
    {
        $process = $this->runScript(
            arguments: ['--runner', 'codex', '-o', 'text'],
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
            arguments: ['--runner', 'pi'],
            env: ['WATCH_LOG_DIR' => $piLogDir],
            roleFile: $this->piRoleFile,
            stallTimeout: null,
        );
        $this->runScript(
            arguments: ['--runner', 'codex'],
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
            arguments: ['--runner', 'pi'],
            env: ['WATCH_LOG_DIR' => $piLogDir],
            roleFile: $this->piRoleFile,
            stallTimeout: 120,
        );
        $this->runScript(
            arguments: ['--runner', 'codex'],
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
            arguments: ['--runner', 'codex', '-o', 'text'],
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
            arguments: ['--runner', 'codex'],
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
            arguments: ['-t', '999', '-m', '60', '--runner', 'pi'],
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
        // CPU-ветка liveness-детектора (замечание N3 ревью PR #512,
        // TASK-techdebt-process-is-active-cpu-coverage): процесс молчит в потоке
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
            arguments: ['-s', '8', '-t', '30', '-m', '30', '--runner', 'pi'],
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

        // Минимум два heartbeat'а (N1 ревью cpu-coverage): первый тик — только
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
            arguments: ['-s', '4', '-t', '2', '-m', '30', '--runner', 'pi'],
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
            arguments: ['-s', '30', '-t', '2', '-m', '60', '--runner', 'pi'],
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
            arguments: ['-s', '30', '-t', '2', '-m', '60', '--runner', 'pi'],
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
            arguments: ['--runner', 'pi', '-o', 'text,files'],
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
            arguments: ['--runner', 'pi', '-o', 'text'],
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
        // Config-линт (решение владельца 2026-12-01): bootstrap-инструкция роли и
        // базовый системный промпт доставляются ТОЛЬКО слотами командного профиля —
        // скрипт больше ничего не добавляет (fallback-шаблоны удалены). Каждый
        // профиль каждой роли host-конфига обязан нести @system-prompt или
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
                sprintf('role "%s" has no command profile (contract v2: роль без профиля не запустится)', $roleName),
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

        $process = new Process(
            array_merge($command, $arguments, [$prompt]),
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
    # soft_timeout (TASK-test-watchsubagent-stall-flaky, воспроизведено
    # taskset-голоданием 2026-11-26). Каждая запись инкрементирует wchar в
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
