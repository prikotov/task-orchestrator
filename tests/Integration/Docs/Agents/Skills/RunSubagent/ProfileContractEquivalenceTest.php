<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Integration\Docs\Agents\Skills\RunSubagent;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentRunRequestVo;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessClockComponent;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessProbeUnavailableComponent;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessSleeperComponent;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Lifecycle\RunAgentProcessLifecycleService;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Pi\PiAgentRunnerService;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Pi\PiJsonlParser;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\ProcessLivenessWatcher;

/**
 * Интеграционный тест единого контракта командных профилей (contract v2,
 * TASK-feat-unified-profile-command-contract).
 *
 * Один и тот же профиль из chains.yaml потребляется двумя исполнителями:
 * - PHP-оркестратор: PiAgentRunnerService::buildCommand();
 * - навык run-subagent: watch-subagent.sh.
 *
 * Контракт: профиль = полная команда с именованными слотами
 * (@system-prompt, @append-system-prompt, @user-prompt), исполняется дословно.
 * Тест доказывает, что argv обоих потребителей эквивалентны (идентичны по всем
 * элементам, кроме финального пользовательского промпта: PHP собирает его как
 * «previous context + [Задача]: task», навык передаёт промпт навыка как есть —
 * составление финального промпта остаётся ответственностью потребителя).
 */
#[CoversNothing]
final class ProfileContractEquivalenceTest extends TestCase
{
    private const TASK_PROMPT = 'Implement the unified profile contract';

    private string $tempDir;
    private string $fakeBinDir;
    private string $roleFile;
    private string $baseSystemFile;
    private string $chainsConfig;
    private string $argsNulFile;
    private string $stdinCaptureFile;

    /** @var list<string> */
    private array $profileWithUserPromptSlot = [
        'pi', '--mode', 'json', '-p',
        '--provider', 'zai',
        '--model', 'equivalence-model',
        '--thinking', 'high',
        '--system-prompt', '@system-prompt',
        '--append-system-prompt', '@append-system-prompt',
        '@user-prompt',
    ];

    /** @var list<string> */
    private array $profileWithoutUserPromptSlot = [
        'pi', '--mode', 'json', '-p',
        '--provider', 'zai',
        '--model', 'equivalence-model',
        '--thinking', 'high',
        '--system-prompt', '@system-prompt',
        '--append-system-prompt', '@append-system-prompt',
    ];

    /** @var list<string> */
    private array $profileWithEmbeddedUserPromptSlot = [
        'pi', '--mode', 'json', '-p',
        '--provider', 'zai',
        '--model', 'equivalence-model',
        '--thinking', 'high',
        '--system-prompt', '@system-prompt',
        '--append-system-prompt', '@append-system-prompt',
        '--prompt=@user-prompt',
    ];

    /** @var list<string> */
    private array $profileWithEmbeddedPathSlots = [
        'pi', '--mode', 'json', '-p',
        '--provider', 'zai',
        '--model', 'equivalence-model',
        '--thinking', 'high',
        '--system-prompt=@system-prompt',
        '--append-system-prompt=@append-system-prompt',
    ];

    /** @var list<string> */
    private array $profileWithMultiSlotElement = [
        'pi', '--mode', 'json', '-p',
        '--provider', 'zai',
        '--model', 'equivalence-model',
        '--thinking', 'high',
        'prompts=role:@append-system-prompt,base:@system-prompt',
    ];

    protected function setUp(): void
    {
        $tempDir = sys_get_temp_dir() . '/profile-equivalence-test-' . bin2hex(random_bytes(6));
        mkdir($tempDir, 0777, true);

        $this->tempDir = $tempDir;
        $this->fakeBinDir = $tempDir . '/bin';
        $this->roleFile = $tempDir . '/contract_role.ru.md';
        $this->baseSystemFile = $tempDir . '/config/prompts/base_system.md';
        $this->chainsConfig = $tempDir . '/chains.yaml';
        $this->argsNulFile = $tempDir . '/args.nul';
        $this->stdinCaptureFile = $tempDir . '/stdin.txt';

        mkdir($this->fakeBinDir, 0777, true);
        mkdir(dirname($this->baseSystemFile), 0777, true);
        file_put_contents($this->roleFile, "# Contract role\n");
        file_put_contents($this->baseSystemFile, "Equivalence base system prompt.\n");
        $this->writeChainsConfig($this->profileWithUserPromptSlot);
        $this->writeFakeRunner();
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    #[Test]
    public function bothConsumersBuildEquivalentArgvForProfileWithUserPromptSlot(): void
    {
        $this->runSkill();

        // Фейковый раннер пишет $* — аргументы после исполняемого файла;
        // buildCommand возвращает полный argv. Сравниваем со сдвигом на argv[0].
        $skillArgv = $this->capturedSkillArgv();
        $orchestratorArgv = array_slice($this->orchestratorArgv($this->profileWithUserPromptSlot), 1);

        self::assertCount(count($orchestratorArgv), $skillArgv, 'argv length must match');

        $slotIndex = (int) array_search('@user-prompt', $this->profileWithUserPromptSlot, true) - 1;
        foreach ($orchestratorArgv as $index => $expected) {
            if ($index === $slotIndex) {
                // Финальный промпт каждый потребитель собирает по-своему
                // (PHP: [Задача]: task; навык: промпт навыка как есть).
                self::assertSame('[Задача]: ' . self::TASK_PROMPT, $expected);
                self::assertSame(self::TASK_PROMPT, $skillArgv[$index]);
                continue;
            }
            self::assertSame(
                $expected,
                $skillArgv[$index],
                sprintf('argv element #%d must be identical for both consumers', $index),
            );
        }

        // Со слотом @user-prompt промпт не дублируется через stdin.
        self::assertSame('', file_get_contents($this->stdinCaptureFile), 'stdin must be empty when the slot is used');
    }

    #[Test]
    public function bothConsumersBuildEquivalentArgvForEmbeddedUserPromptSlot(): void
    {
        // Embedded-слот (подстановка внутри элемента, --prompt=@user-prompt):
        // substring-семантика одинакова у обоих потребителей (CR-2).
        $this->writeChainsConfig($this->profileWithEmbeddedUserPromptSlot);
        $this->runSkill();

        $skillArgv = $this->capturedSkillArgv();
        $orchestratorArgv = array_slice($this->orchestratorArgv($this->profileWithEmbeddedUserPromptSlot), 1);

        self::assertCount(count($orchestratorArgv), $skillArgv, 'argv length must match');

        $slotIndex = (int) array_search('--prompt=@user-prompt', $this->profileWithEmbeddedUserPromptSlot, true) - 1;
        foreach ($orchestratorArgv as $index => $expected) {
            if ($index === $slotIndex) {
                self::assertSame('--prompt=[Задача]: ' . self::TASK_PROMPT, $expected);
                self::assertSame('--prompt=' . self::TASK_PROMPT, $skillArgv[$index], 'slot must be substituted inside the element');
                continue;
            }
            self::assertSame(
                $expected,
                $skillArgv[$index],
                sprintf('argv element #%d must be identical for both consumers', $index),
            );
        }

        self::assertSame('', file_get_contents($this->stdinCaptureFile), 'stdin must be empty when the embedded slot is used');
    }

    #[Test]
    public function bothConsumersDeliverPromptWithAmpersandsVerbatim(): void
    {
        // CR-1: промпт с '&', '&&' и '\&' доставляется дословно у обоих
        // потребителей (bash patsub_replacement искажал '&' в replacement:
        // «make check && push» превращался в «make check @user-prompt@user-prompt push»).
        $prompt = 'Run make check && git push R\&D "100% done"';
        $this->runSkill(prompt: $prompt);

        $skillArgv = $this->capturedSkillArgv();
        $orchestratorArgv = array_slice($this->orchestratorArgv($this->profileWithUserPromptSlot, $prompt), 1);

        self::assertCount(count($orchestratorArgv), $skillArgv, 'argv length must match');

        $slotIndex = (int) array_search('@user-prompt', $this->profileWithUserPromptSlot, true) - 1;
        foreach ($orchestratorArgv as $index => $expected) {
            if ($index === $slotIndex) {
                self::assertSame('[Задача]: ' . $prompt, $expected);
                self::assertSame($prompt, $skillArgv[$index], 'prompt with ampersands must arrive verbatim');
                continue;
            }
            self::assertSame(
                $expected,
                $skillArgv[$index],
                sprintf('argv element #%d must be identical for both consumers', $index),
            );
        }

        self::assertSame('', file_get_contents($this->stdinCaptureFile), 'stdin must be empty when the slot is used');
    }

    #[Test]
    public function bothConsumersBuildEquivalentArgvForEmbeddedPathSlots(): void
    {
        // CR-2: встроенные формы слотов путей (--system-prompt=@system-prompt,
        // --append-system-prompt=@append-system-prompt) дают идентичный argv
        // у обоих потребителей; пара флаг/значение не дублируется.
        $this->writeChainsConfig($this->profileWithEmbeddedPathSlots);
        $this->runSkill();

        $skillArgv = $this->capturedSkillArgv();
        $orchestratorArgv = $this->orchestratorArgv($this->profileWithEmbeddedPathSlots);

        // PHP: промпт — последний элемент argv; навык: argv без промпта, промпт в stdin.
        self::assertCount(count($orchestratorArgv) - 2, $skillArgv, 'skill argv = profile without trailing prompt');
        foreach ($skillArgv as $index => $actual) {
            self::assertSame($orchestratorArgv[$index + 1], $actual, sprintf('argv element #%d must be identical', $index));
        }

        self::assertSame(self::TASK_PROMPT, trim((string) file_get_contents($this->stdinCaptureFile)), 'prompt delivered via stdin');
    }

    #[Test]
    public function bothConsumersResolveAllSlotsInSingleElement(): void
    {
        // A-CR-2: несколько разных слотов в одном элементе подставляются ВСЕ у обоих
        // потребителей (раньше Pi резолвил только первый слот элемента — argv
        // расходился с watch-subagent.sh, который подставляет все вхождения).
        $this->writeChainsConfig($this->profileWithMultiSlotElement);
        $this->runSkill();

        $skillArgv = $this->capturedSkillArgv();
        $orchestratorArgv = $this->orchestratorArgv($this->profileWithMultiSlotElement);

        // PHP: промпт — последний элемент argv; навык: argv без промпта, промпт в stdin.
        self::assertCount(count($orchestratorArgv) - 2, $skillArgv, 'skill argv = profile without trailing prompt');
        foreach ($skillArgv as $index => $actual) {
            self::assertSame($orchestratorArgv[$index + 1], $actual, sprintf('argv element #%d must be identical', $index));
        }

        $multiSlotElement = null;
        foreach ($skillArgv as $element) {
            if (str_contains($element, 'role:')) {
                $multiSlotElement = $element;
                break;
            }
        }
        self::assertNotNull($multiSlotElement, 'multi-slot element must be present in argv');
        self::assertSame(
            sprintf('prompts=role:%s,base:%s', $this->roleFile, $this->baseSystemFile),
            $multiSlotElement,
            'both slots must be substituted inside the single element by both consumers',
        );
        self::assertSame(self::TASK_PROMPT, trim((string) file_get_contents($this->stdinCaptureFile)), 'prompt delivered via stdin');
    }

    #[Test]
    public function bothConsumersDeliverPromptByDefaultChannelWithoutSlot(): void
    {
        // Без слота @user-prompt — обратная совместимость: PHP добавляет промпт
        // последним позиционным аргументом, навык передаёт через stdin.
        $this->writeChainsConfig($this->profileWithoutUserPromptSlot);
        $this->runSkill();

        $skillArgv = $this->capturedSkillArgv();
        $orchestratorArgv = $this->orchestratorArgv($this->profileWithoutUserPromptSlot);

        // PHP: промпт — последний элемент argv; навык: argv без промпта, промпт в stdin.
        self::assertCount(count($orchestratorArgv) - 2, $skillArgv, 'skill argv = profile without trailing prompt');
        foreach ($skillArgv as $index => $actual) {
            self::assertSame($orchestratorArgv[$index + 1], $actual, sprintf('argv element #%d must be identical', $index));
        }

        // <<< в bash добавляет завершающий перевод строки — сравниваем с trim.
        self::assertSame(self::TASK_PROMPT, trim((string) file_get_contents($this->stdinCaptureFile)), 'prompt delivered via stdin');
    }

    /**
     * argv PHP-оркестратора: тот же профиль + резолв слотов из request.
     *
     * @param list<string> $profile
     *
     * @return list<string>
     */
    private function orchestratorArgv(array $profile, ?string $prompt = null): array
    {
        $runner = new PiAgentRunnerService(
            new PiJsonlParser(),
            new RunAgentProcessLifecycleService(
                new ProcessLivenessWatcher(
                    probe: new ProcessLivenessProbeUnavailableComponent(),
                    clock: new ProcessLivenessClockComponent(),
                    sleeper: new ProcessLivenessSleeperComponent(),
                ),
            ),
        );

        return $runner->buildCommand(new AgentRunRequestVo(
            role: 'contract_role',
            task: $prompt ?? self::TASK_PROMPT,
            systemPrompt: $this->baseSystemFile,
            runnerArgs: ['--append-system-prompt', $this->roleFile],
            command: $profile,
        ));
    }

    private function runSkill(?string $prompt = null): void
    {
        $script = dirname(__DIR__, 6) . '/docs/agents/skills/run-subagent/scripts/watch-subagent.sh';

        $process = new Process(
            [
                $script,
                '-s', '5',
                '-t', '3',
                '-m', '6',
                '-r', $this->roleFile,
                '--complexity', 'C3',
                $prompt ?? self::TASK_PROMPT,
            ],
            $this->tempDir,
            [
                'PATH' => $this->fakeBinDir . PATH_SEPARATOR . '/usr/bin:/bin',
                'CHAINS_CONFIG' => $this->chainsConfig,
                'ARGS_NUL_FILE' => $this->argsNulFile,
                'STDIN_CAPTURE_FILE' => $this->stdinCaptureFile,
                'WATCH_LOG_DIR' => $this->tempDir . '/logs',
                'HOME' => (string) (getenv('HOME') ?: $this->tempDir),
            ],
        );
        $process->setTimeout(30);
        $process->run();

        self::assertTrue(
            $process->isSuccessful(),
            'skill run failed: ' . $process->getErrorOutput() . $process->getOutput(),
        );
    }

    /**
     * @return list<string> argv фейкового раннера (NUL-разделённый дамп аргументов)
     */
    private function capturedSkillArgv(): array
    {
        $raw = (string) file_get_contents($this->argsNulFile);
        $trimmed = rtrim($raw, "\0");

        return $trimmed === '' ? [] : explode("\0", $trimmed);
    }

    private function writeChainsConfig(array $profileCommand): void
    {
        $yaml = "command_profiles:\n  equivalence_profile:\n    command:\n";
        foreach ($profileCommand as $argument) {
            $yaml .= sprintf("      - %s\n", $this->yamlScalar($argument));
        }
        $yaml .= "roles:\n  contract_role:\n";
        $yaml .= sprintf("    system_prompt_file: %s\n", $this->baseSystemFile);
        $yaml .= "    command_profile: equivalence_profile\n";

        file_put_contents($this->chainsConfig, $yaml);
    }

    private function yamlScalar(string $value): string
    {
        // '@' — зарезервированный индикатор YAML: слоты закавычиваем (как в host chains.yaml),
        // иначе Symfony YAML бросает ParseException и профиль молча не загрузится.
        if ($value === '' || preg_match('/^[\w.\-\/]+$/', $value) !== 1) {
            return '"' . addslashes($value) . '"';
        }

        return $value;
    }

    private function writeFakeRunner(): void
    {
        $path = $this->fakeBinDir . '/pi';
        file_put_contents($path, <<<'BASH'
#!/usr/bin/env bash
set -euo pipefail
printf '%s\0' "$@" > "$ARGS_NUL_FILE"
cat > "$STDIN_CAPTURE_FILE"
printf '{"type":"agent_end"}\n'
BASH
        );
        chmod($path, 0755);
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
