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
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Codex\CodexAgentRunnerService;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Codex\CodexJsonlParser;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Lifecycle\RunAgentProcessLifecycleService;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Pi\PiAgentRunnerService;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Pi\PiJsonlParser;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\ProcessLivenessWatcher;

/**
 * Интеграционный тест единого контракта командных профилей
 * (TASK-feat-unified-profile-command-contract).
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
 * Второе задокументированное расхождение — слот @append-system-prompt в codex-профилях
 * (runner-специфичный контракт, A-CR-3): PHP codex-раннер подставляет TOML-экранированное
 * СОДЕРЖИМОЕ файла роли (developer_instructions принимает только текст), навык — ПУТЬ.
 * Равенства по определению нет — обе стороны закрепляет отдельный тест-фиксатор.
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

    /** @var list<string> */
    private array $codexProfileWithUserPromptSlot = [
        'codex', 'exec', '--json',
        '--skip-git-repo-check',
        '--model', 'equivalence-model',
        '-c', 'model_instructions_file="@system-prompt"',
        '@user-prompt',
    ];

    /** @var list<string> */
    private array $codexProfileWithEmbeddedUserPromptSlot = [
        'codex', 'exec', '--json',
        '--skip-git-repo-check',
        '--model', 'equivalence-model',
        '-c', 'model_instructions_file="@system-prompt"',
        '--prompt=@user-prompt',
    ];

    /** @var list<string> */
    private array $codexProfileWithAppendSystemPromptSlot = [
        'codex', 'exec', '--json',
        '--skip-git-repo-check',
        '--model', 'equivalence-model',
        '-c', 'developer_instructions="@append-system-prompt"',
    ];

    /** Профиль primary цепочки резервов (провайдер zai — доступен). @var list<string> */
    private array $chainPrimaryProfile = [
        'pi', '--mode', 'json', '-p',
        '--provider', 'zai',
        '--model', 'chain-primary-model',
        '--thinking', 'high',
        '--system-prompt', '@system-prompt',
        '--append-system-prompt', '@append-system-prompt',
        '@user-prompt',
    ];

    /** Первый резерв цепочки (xiaomi-token-plan-sgp — доступен). @var list<string> */
    private array $chainFirstReserveProfile = [
        'pi', '--mode', 'json', '-p',
        '--provider', 'xiaomi-token-plan-sgp',
        '--model', 'chain-reserve-one-model',
        '--thinking', 'high',
        '--system-prompt', '@system-prompt',
        '--append-system-prompt', '@append-system-prompt',
        '@user-prompt',
    ];

    /** Второй резерв цепочки (kimi-coding — доступен). @var list<string> */
    private array $chainSecondReserveProfile = [
        'pi', '--mode', 'json', '-p',
        '--provider', 'kimi-coding',
        '--model', 'chain-reserve-two-model',
        '--thinking', 'low',
        '--system-prompt', '@system-prompt',
        '--append-system-prompt', '@append-system-prompt',
        '@user-prompt',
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
        $this->writeFakeCodexRunner();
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
        // substring-семантика одинакова у обоих потребителей.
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
        // Промпт с '&', '&&' и '\&' доставляется дословно у обоих потребителей:
        // patsub_replacement (bash >= 5.2) искажает '&' в replacement —
        // «make check && push» превращается в «make check @user-prompt@user-prompt push».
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
        // Встроенные формы слотов путей (--system-prompt=@system-prompt,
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
        // Несколько разных слотов в одном элементе подставляются ВСЕ у обоих
        // потребителей; частичный резолв (только первый слот элемента) дал бы argv,
        // расходящийся с watch-subagent.sh, который подставляет все вхождения.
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

    #[Test]
    public function bothConsumersBuildEquivalentArgvForCodexProfileWithUserPromptSlot(): void
    {
        // Codex-профиль (TASK-techdebt-codex-user-prompt-slot): слот @user-prompt
        // подставляется на своей позиции у обоих потребителей — argv эквивалентны,
        // stdin пуст (промпт не дублируется).
        $this->writeChainsConfig($this->codexProfileWithUserPromptSlot);
        $this->runSkill();

        $skillArgv = $this->capturedSkillArgv();
        $orchestratorArgv = array_slice(
            $this->orchestratorArgv($this->codexProfileWithUserPromptSlot, runner: 'codex'),
            1,
        );

        self::assertCount(count($orchestratorArgv), $skillArgv, 'argv length must match');

        $slotIndex = (int) array_search('@user-prompt', $this->codexProfileWithUserPromptSlot, true) - 1;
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

        self::assertSame('', file_get_contents($this->stdinCaptureFile), 'stdin must be empty when the slot is used');
    }

    #[Test]
    public function bothConsumersBuildEquivalentArgvForCodexProfileWithEmbeddedUserPromptSlot(): void
    {
        // Встроенная форма слота в codex-профиле (--prompt=@user-prompt):
        // substring-семантика одинакова у обоих потребителей.
        $this->writeChainsConfig($this->codexProfileWithEmbeddedUserPromptSlot);
        $this->runSkill();

        $skillArgv = $this->capturedSkillArgv();
        $orchestratorArgv = array_slice(
            $this->orchestratorArgv($this->codexProfileWithEmbeddedUserPromptSlot, runner: 'codex'),
            1,
        );

        self::assertCount(count($orchestratorArgv), $skillArgv, 'argv length must match');

        $slotIndex = (int) array_search('--prompt=@user-prompt', $this->codexProfileWithEmbeddedUserPromptSlot, true) - 1;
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
    public function codexAppendSystemPromptSlotDivergenceIsFixedByBothConsumers(): void
    {
        // Фиксатор расхождения (A-CR-3, runner-специфичный контракт): PHP codex-раннер
        // подставляет в слот @append-system-prompt TOML-экранированное СОДЕРЖИМОЕ файла
        // роли (developer_instructions codex принимает только текст), навык run-subagent —
        // ПУТЬ к файлу. Равенства по определению нет — тест фиксирует ОБЕ стороны: если
        // одна дрейфует (раннер начнёт подставлять путь или навык — содержимое), тест
        // покраснеет. Унификация — будущая задача A-T-2 (per-runner value-стратегия
        // слот-контракта); остальные элементы argv эквивалентны.
        $this->writeChainsConfig($this->codexProfileWithAppendSystemPromptSlot);
        $this->runSkill();

        $skillArgv = $this->capturedSkillArgv();
        $orchestratorArgv = array_slice(
            $this->orchestratorArgv($this->codexProfileWithAppendSystemPromptSlot, runner: 'codex'),
            1,
        );

        // Профиль без слота @user-prompt: PHP добавляет промпт последним позиционным
        // аргументом, навык передаёт через stdin — сравниваем argv без хвостового промпта.
        self::assertCount(count($orchestratorArgv) - 1, $skillArgv, 'skill argv = profile without trailing prompt');

        $slotIndex = (int) array_search(
            'developer_instructions="@append-system-prompt"',
            $this->codexProfileWithAppendSystemPromptSlot,
            true,
        ) - 1;

        // PHP: содержимое файла роли, TOML-экранированное (без пути — CLI принимает только текст).
        self::assertSame('developer_instructions="# Contract role"', $orchestratorArgv[$slotIndex]);

        // Навык: путь к файлу роли (кавычки — из авторского элемента профиля:
        // подстановка внутри элемента сохраняет окружение слота).
        self::assertSame('developer_instructions="' . $this->roleFile . '"', $skillArgv[$slotIndex]);

        // Расхождение — только в элементе append-слота; остальные элементы эквивалентны.
        foreach ($skillArgv as $index => $actual) {
            if ($index === $slotIndex) {
                continue;
            }
            self::assertSame(
                $orchestratorArgv[$index],
                $actual,
                sprintf('argv element #%d must be identical for both consumers', $index),
            );
        }

        self::assertSame(
            self::TASK_PROMPT,
            trim((string) file_get_contents($this->stdinCaptureFile)),
            'prompt delivered via stdin (profile without @user-prompt slot)',
        );
    }

    #[Test]
    public function resolveOutputForRoleWithoutFallbackStaysEightLinesWithLegacyLineSeven(): void
    {
        // Old-config (роль без резерва): вывод резолва — ровно 8 строк, строка 7 —
        // прежний формат байт-в-байт (base64 NUL-разделённой команды, без конверта).
        $output = $this->runResolveFragment();

        $lines = $this->resolveOutputLines($output);
        self::assertSame('pi', $lines[0]);
        self::assertSame('zai', $lines[1]);
        self::assertSame('equivalence-model', $lines[2]);
        self::assertSame('high', $lines[3]);
        self::assertSame($this->baseSystemFile, $lines[4]);
        self::assertSame('C3', $lines[5]);
        self::assertSame(
            base64_encode(implode("\0", $this->profileWithUserPromptSlot)),
            $lines[6],
            'line 7 without fallback must stay byte-identical legacy base64(NUL command)',
        );
        self::assertSame('explicit', $lines[7]);
    }

    #[Test]
    public function resolveOutputForChainConfigKeepsEightLinesAndEncodesEnvelope(): void
    {
        // Роль с резервами: по-прежнему ровно 8 строк; строки 1–6 и 8 описывают
        // primary; строка 7 — base64 конверта TO_PROFILE_CHAIN_V1 (элемент 0 —
        // primary, резервы — в объявленном порядке).
        $this->writeChainsConfigWithChain();
        $output = $this->runResolveFragment();

        $lines = $this->resolveOutputLines($output);
        self::assertSame('pi', $lines[0]);
        self::assertSame('zai', $lines[1]);
        self::assertSame('chain-primary-model', $lines[2]);
        self::assertSame('high', $lines[3]);
        self::assertSame('C3', $lines[5]);
        self::assertSame('explicit', $lines[7]);

        $envelope = $this->decodeEnvelope($lines[6]);
        self::assertSame(
            ['chain_primary', 'chain_reserve_one', 'chain_reserve_two'],
            array_column($envelope, 'name'),
            'chain must be ordered: primary is element 0, reserves keep declared order',
        );

        $expectedProfiles = [$this->chainPrimaryProfile, $this->chainFirstReserveProfile, $this->chainSecondReserveProfile];
        $expectedMeta = [
            ['runner' => 'pi', 'provider' => 'zai', 'model' => 'chain-primary-model', 'reasoning' => 'high'],
            ['runner' => 'pi', 'provider' => 'xiaomi-token-plan-sgp', 'model' => 'chain-reserve-one-model', 'reasoning' => 'high'],
            ['runner' => 'pi', 'provider' => 'kimi-coding', 'model' => 'chain-reserve-two-model', 'reasoning' => 'low'],
        ];
        foreach ($envelope as $index => $element) {
            self::assertSame(
                base64_encode(implode("\0", $expectedProfiles[$index])),
                $element['command_b64'],
                sprintf('chain element #%d command_b64 must be the profile argv in legacy NUL format', $index),
            );
            self::assertSame($expectedMeta[$index]['runner'], $element['runner'], sprintf('chain element #%d runner metadata', $index));
            self::assertSame($expectedMeta[$index]['provider'], $element['provider'], sprintf('chain element #%d provider metadata', $index));
            self::assertSame($expectedMeta[$index]['model'], $element['model'], sprintf('chain element #%d model metadata', $index));
            self::assertSame($expectedMeta[$index]['reasoning'], $element['reasoning'], sprintf('chain element #%d reasoning metadata', $index));
        }
    }

    #[Test]
    public function complexityChoiceSwapsPrimaryButKeepsFallbackChainOrder(): void
    {
        // Цепочка резервов — уровень роли, общий для всех тиров: выбор сложности
        // меняет primary (элемент 0), но не переставляет резерв.
        $this->writeChainsConfigWithComplexityChain();

        $c0Envelope = $this->decodeEnvelope($this->resolveOutputLines($this->runResolveFragment('C0'))[6]);
        $c5Envelope = $this->decodeEnvelope($this->resolveOutputLines($this->runResolveFragment('C5'))[6]);

        self::assertSame('chain-c0-model', $c0Envelope[0]['model']);
        self::assertSame('chain-c5-model', $c5Envelope[0]['model']);
        self::assertNotSame($c0Envelope[0]['command_b64'], $c5Envelope[0]['command_b64'], 'primary must differ between C0 and C5');
        self::assertSame(
            array_slice($c0Envelope, 1),
            array_slice($c5Envelope, 1),
            'reserve tail must be identical for every complexity tier',
        );
    }

    #[Test]
    public function bothConsumersBuildEquivalentArgvForChainConfigRole(): void
    {
        // Полный запуск навыка на конфиге с цепочкой: исполняется primary
        // (элемент 0, выбран через select_profile_command), argv эквивалентен
        // PHP buildCommand().
        $this->writeChainsConfigWithChain();
        $this->runSkill();

        $skillArgv = $this->capturedSkillArgv();
        $orchestratorArgv = array_slice($this->orchestratorArgv($this->chainPrimaryProfile), 1);

        self::assertCount(count($orchestratorArgv), $skillArgv, 'argv length must match');

        $slotIndex = (int) array_search('@user-prompt', $this->chainPrimaryProfile, true) - 1;
        foreach ($orchestratorArgv as $index => $expected) {
            if ($index === $slotIndex) {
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

        self::assertSame('', file_get_contents($this->stdinCaptureFile), 'stdin must be empty when the slot is used');
    }

    #[Test]
    public function bothConsumersBuildEquivalentArgvForEachChainElement(): void
    {
        // Каждый элемент конверта: bash select_profile_command(index) +
        // build_runner_command() дают argv, эквивалентный PHP buildCommand()
        // соответствующего профиля (расхождение — только финальный промпт в
        // слоте, см. блок-комментарий класса).
        $this->writeChainsConfigWithChain();
        $envelopeJson = $this->decodeEnvelopeJson($this->runResolveFragment());
        $harness = $this->runSelectProfileHarness($envelopeJson);

        $profiles = [$this->chainPrimaryProfile, $this->chainFirstReserveProfile, $this->chainSecondReserveProfile];
        $expectedNames = ['chain_primary', 'chain_reserve_one', 'chain_reserve_two'];

        foreach ($profiles as $index => $profile) {
            $skillArgv = $harness[$index]['argv'];
            // Harness дампит RUNNER_CMD целиком (с argv[0]) — сравниваем с полным
            // argv PHP (тоже с argv[0]), в отличие от тестов фейкового раннера,
            // где "$@" не содержит исполняемый файл.
            $orchestratorArgv = $this->orchestratorArgv($profile);

            self::assertCount(count($orchestratorArgv), $skillArgv, sprintf('chain element #%d argv length must match', $index));

            $slotIndex = (int) array_search('@user-prompt', $profile, true);
            foreach ($orchestratorArgv as $elementIndex => $expected) {
                if ($elementIndex === $slotIndex) {
                    self::assertSame('[Задача]: ' . self::TASK_PROMPT, $expected);
                    self::assertSame(self::TASK_PROMPT, $skillArgv[$elementIndex]);
                    continue;
                }
                self::assertSame(
                    $expected,
                    $skillArgv[$elementIndex],
                    sprintf('chain element #%d argv element #%d must be identical for both consumers', $index, $elementIndex),
                );
            }

            self::assertSame($expectedNames[$index], $harness[$index]['name'], sprintf('chain element #%d profile name', $index));
        }
    }

    /**
     * argv PHP-оркестратора: тот же профиль + резолв слотов из request.
     *
     * @param list<string> $profile
     * @param string $runner исполняемый раннера ('pi'|'codex') — определяет PHP-раннер
     *
     * @return list<string>
     */
    private function orchestratorArgv(array $profile, ?string $prompt = null, string $runner = 'pi'): array
    {
        $processRunner = new RunAgentProcessLifecycleService(
            new ProcessLivenessWatcher(
                probe: new ProcessLivenessProbeUnavailableComponent(),
                clock: new ProcessLivenessClockComponent(),
                sleeper: new ProcessLivenessSleeperComponent(),
            ),
        );

        $agentRunner = $runner === 'codex'
            ? new CodexAgentRunnerService(new CodexJsonlParser(), $processRunner)
            : new PiAgentRunnerService(new PiJsonlParser(), $processRunner);

        // Пара --append-system-prompt передаётся обоим раннерам: pi подставляет в
        // слот путь, codex — TOML-содержимое файла (runner-специфичное значение);
        // если профиль слота не содержит, codex-раннер фильтрует пару из argv.
        $runnerArgs = ['--append-system-prompt', $this->roleFile];

        return $agentRunner->buildCommand(new AgentRunRequestVo(
            role: 'contract_role',
            task: $prompt ?? self::TASK_PROMPT,
            systemPrompt: $this->baseSystemFile,
            runnerArgs: $runnerArgs,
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

    /** Путь к скрипту навыка run-subagent. */
    private function scriptPath(): string
    {
        return dirname(__DIR__, 6) . '/docs/agents/skills/run-subagent/scripts/watch-subagent.sh';
    }

    /**
     * Извлекает PHP-фрагмент резолва роли из watch-subagent.sh (heredoc внутри
     * load_role_profile) для изолированного прогона — страж восьмистрочного
     * контракта и конверта строки 7.
     */
    private function extractResolveFragment(): string
    {
        $script = (string) file_get_contents($this->scriptPath());
        self::assertSame(
            1,
            preg_match("/php <<'PHP'\n(.*?)\nPHP\n\}/s", $script, $matches),
            'PHP resolve fragment not found in watch-subagent.sh',
        );

        return $matches[1];
    }

    /**
     * Прогоняет PHP-фрагмент резолва изолированно (те же ROLE_PROFILE_* env,
     * что задаёт load_role_profile) и возвращает его сырой вывод.
     */
    private function runResolveFragment(string $complexity = 'C3'): string
    {
        $process = new Process(
            ['php'],
            $this->tempDir,
            [
                'ROLE_PROFILE_AUTOLOAD' => dirname(__DIR__, 6) . '/vendor/autoload.php',
                'ROLE_PROFILE_CONFIG' => $this->chainsConfig,
                'ROLE_PROFILE_NAME' => 'contract_role',
                'ROLE_PROFILE_PROJECT_ROOT' => $this->tempDir,
                'ROLE_PROFILE_TASK_ID' => '',
                'ROLE_PROFILE_COMPLEXITY' => $complexity,
            ],
            $this->extractResolveFragment(),
        );
        $process->setTimeout(30);
        $process->run();

        self::assertTrue(
            $process->isSuccessful(),
            'resolve fragment failed: ' . $process->getErrorOutput(),
        );

        return $process->getOutput();
    }

    /**
     * @return list<string> ровно 8 строк вывода резолва (страж контракта)
     */
    private function resolveOutputLines(string $resolveOutput): array
    {
        $lines = explode("\n", rtrim($resolveOutput, "\n"));
        self::assertCount(8, $lines, 'resolve output must contain exactly 8 lines');

        return $lines;
    }

    /**
     * Декодирует строку 7 в JSON-конверт (без префикса версии).
     *
     * @return list<array<string, mixed>>
     */
    private function decodeEnvelope(string $lineSevenBase64): array
    {
        $decoded = base64_decode($lineSevenBase64, true);
        self::assertNotFalse($decoded, 'line 7 must be valid base64');
        self::assertStringStartsWith('TO_PROFILE_CHAIN_V1:', $decoded, 'line 7 must carry the TO_PROFILE_CHAIN_V1 envelope');

        /** @var list<array<string, mixed>> $envelope */
        $envelope = json_decode(substr($decoded, strlen('TO_PROFILE_CHAIN_V1:')), true, 512, JSON_THROW_ON_ERROR);

        return $envelope;
    }

    /** JSON-конверт из вывода резолва (без префикса версии). */
    private function decodeEnvelopeJson(string $resolveOutput): string
    {
        $lines = $this->resolveOutputLines($resolveOutput);
        $decoded = base64_decode($lines[6], true);
        self::assertNotFalse($decoded, 'line 7 must be valid base64');
        self::assertStringStartsWith('TO_PROFILE_CHAIN_V1:', $decoded, 'line 7 must carry the TO_PROFILE_CHAIN_V1 envelope');

        return substr($decoded, strlen('TO_PROFILE_CHAIN_V1:'));
    }

    private function writeChainsConfigWithChain(): void
    {
        $yaml = "command_profiles:\n";
        $yaml .= $this->profileYaml('chain_primary', $this->chainPrimaryProfile);
        $yaml .= $this->profileYaml('chain_reserve_one', $this->chainFirstReserveProfile);
        $yaml .= $this->profileYaml('chain_reserve_two', $this->chainSecondReserveProfile);
        $yaml .= "roles:\n  contract_role:\n";
        $yaml .= sprintf("    system_prompt_file: %s\n", $this->baseSystemFile);
        $yaml .= "    command_profile: chain_primary\n";
        $yaml .= "    fallback:\n      profiles:\n        - chain_reserve_one\n        - chain_reserve_two\n";

        file_put_contents($this->chainsConfig, $yaml);
    }

    private function writeChainsConfigWithComplexityChain(): void
    {
        $yaml = "command_profiles:\n";
        $yaml .= $this->profileYaml('chain_c0_profile', [
            'pi', '--mode', 'json', '-p',
            '--provider', 'zai',
            '--model', 'chain-c0-model',
            '--thinking', 'high',
            '--system-prompt', '@system-prompt',
            '@user-prompt',
        ]);
        $yaml .= $this->profileYaml('chain_c5_profile', [
            'pi', '--mode', 'json', '-p',
            '--provider', 'kimi-coding',
            '--model', 'chain-c5-model',
            '--thinking', 'high',
            '--system-prompt', '@system-prompt',
            '@user-prompt',
        ]);
        $yaml .= $this->profileYaml('chain_reserve_one', $this->chainFirstReserveProfile);
        $yaml .= $this->profileYaml('chain_reserve_two', $this->chainSecondReserveProfile);
        $yaml .= "roles:\n  contract_role:\n";
        $yaml .= sprintf("    system_prompt_file: %s\n", $this->baseSystemFile);
        $yaml .= "    commands_by_complexity:\n      C0: chain_c0_profile\n      C5: chain_c5_profile\n";
        $yaml .= "    fallback:\n      profiles:\n        - chain_reserve_one\n        - chain_reserve_two\n";

        file_put_contents($this->chainsConfig, $yaml);
    }

    /**
     * Извлекает функцию скрипта по имени (от `name() {` до `}` в начале строки):
     * harness выполняет фактический код навыка, а не его копию — дрейф функций
     * ловится стражем эквивалентности argv.
     */
    private function extractFunction(string $scriptPath, string $functionName): string
    {
        $lines = explode("\n", (string) file_get_contents($scriptPath));
        $start = $functionName . '() {';
        $captured = [];
        $inside = false;
        foreach ($lines as $line) {
            if (!$inside) {
                if ($line === $start) {
                    $inside = true;
                    $captured[] = $line;
                }
                continue;
            }
            $captured[] = $line;
            if ($line === '}') {
                break;
            }
        }

        self::assertTrue($inside, sprintf('Function %s() not found in %s', $functionName, basename($scriptPath)));

        return implode("\n", $captured);
    }

    /**
     * Запускает harness с фактическими функциями навыка: для каждого индекса
     * цепочки — select_profile_command() + build_runner_command(), дамп argv
     * (NUL-формат) и PROFILE_NAME. Доказывает эквивалентность argv bash и PHP
     * для ВСЕХ элементов цепочки (не только primary).
     *
     * @return list<array{name: string, argv: list<string>}>
     */
    private function runSelectProfileHarness(string $envelopeJson): array
    {
        $script = $this->scriptPath();
        $chainFile = $this->tempDir . '/harness-chain.json';
        $outDir = $this->tempDir . '/harness-out';
        file_put_contents($chainFile, $envelopeJson);

        $driver = <<<'BASH'
set -euo pipefail
PROFILE_CHAIN="$(cat "$HARNESS_CHAIN_FILE")"
PROFILE_CHAIN_LENGTH="$(printf '%s' "$PROFILE_CHAIN" | jq -e 'length')"
SYSTEM_PROMPT_FILE="$HARNESS_BASE_PROMPT"
ROLE_FILE="$HARNESS_ROLE_FILE"
PROMPT="$HARNESS_TASK_PROMPT"
mkdir -p "$HARNESS_OUT_DIR"
for index in 0 1 2; do
    select_profile_command "$index"
    build_runner_command
    printf '%s\0' "${RUNNER_CMD[@]}" > "$HARNESS_OUT_DIR/argv-$index.nul"
    printf '%s' "$PROFILE_NAME" > "$HARNESS_OUT_DIR/name-$index.txt"
done
BASH;
        $harnessPath = $this->tempDir . '/select-harness.sh';
        file_put_contents(
            $harnessPath,
            $this->extractFunction($script, 'select_profile_command') . "\n\n"
            . $this->extractFunction($script, 'build_runner_command') . "\n\n"
            . $driver,
        );
        chmod($harnessPath, 0755);

        $process = new Process(
            [$harnessPath],
            $this->tempDir,
            [
                'PATH' => '/usr/bin:/bin',
                'HARNESS_CHAIN_FILE' => $chainFile,
                'HARNESS_BASE_PROMPT' => $this->baseSystemFile,
                'HARNESS_ROLE_FILE' => $this->roleFile,
                'HARNESS_TASK_PROMPT' => self::TASK_PROMPT,
                'HARNESS_OUT_DIR' => $outDir,
            ],
        );
        $process->setTimeout(30);
        $process->run();

        self::assertTrue($process->isSuccessful(), 'select-profile harness failed: ' . $process->getErrorOutput());

        $result = [];
        foreach (range(0, 2) as $index) {
            $raw = (string) file_get_contents($outDir . '/argv-' . $index . '.nul');
            $trimmed = rtrim($raw, "\0");
            $result[$index] = [
                'name' => trim((string) file_get_contents($outDir . '/name-' . $index . '.txt')),
                'argv' => $trimmed === '' ? [] : explode("\0", $trimmed),
            ];
        }

        return $result;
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

    /**
     * Блок YAML одного именованного профиля (command_profiles).
     *
     * @param list<string> $profileCommand
     */
    private function profileYaml(string $name, array $profileCommand): string
    {
        $yaml = sprintf("  %s:\n    command:\n", $name);
        foreach ($profileCommand as $argument) {
            $yaml .= sprintf("      - %s\n", $this->yamlScalar($argument));
        }

        return $yaml;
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

    private function writeFakeCodexRunner(): void
    {
        // Codex-фейк: дамп argv + stdin, событие turn.completed — событийный
        // контракт codex-раннера в watch-subagent.sh (успех запуска).
        $path = $this->fakeBinDir . '/codex';
        file_put_contents($path, <<<'BASH'
#!/usr/bin/env bash
set -euo pipefail
printf '%s\0' "$@" > "$ARGS_NUL_FILE"
cat > "$STDIN_CAPTURE_FILE"
printf '{"type":"turn.completed","usage":{"input_tokens":1,"cached_input_tokens":0,"output_tokens":1,"reasoning_output_tokens":0,"cost":0.01}}\n'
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
