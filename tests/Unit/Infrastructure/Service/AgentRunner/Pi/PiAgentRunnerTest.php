<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Infrastructure\Service\AgentRunner\Pi;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentRunRequestVo;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\Dto\ProcessLivenessSnapshotDto;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessClockComponent;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessProbeComponentInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessProbeUnavailableComponent;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Component\ProcessLiveness\ProcessLivenessSleeperComponent;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Lifecycle\RunAgentProcessLifecycleService;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Pi\PiAgentRunnerService;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Pi\PiJsonlParser;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\ProcessLivenessWatcher;

#[CoversClass(PiAgentRunnerService::class)]
final class PiAgentRunnerTest extends TestCase
{
    private PiAgentRunnerService $runner;

    /** @var list<string> */
    private array $fixtureFiles = [];

    protected function setUp(): void
    {
        // Сбрасываем CODEX_HTTP_PROXY на каждый тест — изоляция от окружения
        putenv('CODEX_HTTP_PROXY');
        $this->runner = new PiAgentRunnerService(
            new PiJsonlParser(),
            new RunAgentProcessLifecycleService($this->createLivenessWatcher()),
        );
    }

    protected function tearDown(): void
    {
        foreach ($this->fixtureFiles as $fixtureFile) {
            @unlink($fixtureFile);
        }

        $this->fixtureFiles = [];

        // Очистка env-переменных
        putenv('CODEX_HTTP_PROXY');
        putenv('AGENT_RUNNER_HARD_TIMEOUT_SEC');
    }

    // ──── getName / isAvailable ─────────────────────────────────────────

    #[Test]
    public function getNameReturnsPi(): void
    {
        self::assertSame('pi', $this->runner->getName());
    }

    #[Test]
    public function isAvailableReturnsBool(): void
    {
        self::assertIsBool($this->runner->isAvailable());
    }

    // ──── buildCommand: default command ─────────────────────────────────

    #[Test]
    public function buildCommandThrowsWhenCommandIsEmpty(): void
    {
        // Контракт командных профилей: пустой профиль роли — fail-fast (паритет
        // с watch-subagent.sh), а не тихий runner-default ['pi', '--mode', 'json', '-p'].
        $request = new AgentRunRequestVo(role: 'no_profile_role', task: 'do something');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'У роли "no_profile_role" нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml.',
        );

        $this->runner->buildCommand($request);
    }

    #[Test]
    public function buildCommandAppendsUserPromptAtEnd(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'do something',
            command: ['pi', '--mode', 'json', '-p'],
        );
        $command = $this->runner->buildCommand($request);

        $last = end($command);
        self::assertStringContainsString('[Задача]: do something', $last);
    }

    #[Test]
    public function buildCommandAppendsUserPromptStrictlyLastEvenWithAdditions(): void
    {
        // Историческое поведение без слота: промпт — строго последний элемент argv,
        // даже когда запрос добавляет --system-prompt/-nc (совместимость).
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'do something',
            systemPrompt: 'You are a system analyst.',
            model: 'claude-3.5-sonnet',
            noContextFiles: true,
            command: ['pi', '--mode', 'json', '-p'],
        );
        $command = $this->runner->buildCommand($request);

        $last = end($command);
        self::assertStringContainsString('[Задача]: do something', $last, 'user prompt must stay the last argv element');
        self::assertSame('-nc', $command[count($command) - 2], 'additions precede the trailing prompt');
    }

    #[Test]
    public function buildCommandIncludesPreviousContextInPrompt(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'do something',
            previousContext: 'previous output',
            command: ['pi', '--mode', 'json', '-p'],
        );
        $command = $this->runner->buildCommand($request);

        $last = end($command);
        self::assertStringContainsString('previous output', $last);
        self::assertStringContainsString('[Задача]: do something', $last);
    }

    // ──── buildCommand: model ───────────────────────────────────────────

    #[Test]
    public function buildCommandDoesNotInjectRequestModelIntoExplicitCommand(): void
    {
        // Модель задаёт командный профиль: model из запроса в непустую команду
        // не доставляется (паритет с codex-раннером).
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            model: 'claude-3.5-sonnet',
            command: ['pi', '--mode', 'json', '-p', '--model', 'glm-5.3-flash'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertNotContains('claude-3.5-sonnet', $command);
        self::assertSame(1, count(array_keys($command, '--model', true)), 'exactly one --model flag — from the profile');
        $idx = (int) array_search('--model', $command, true);
        self::assertSame('glm-5.3-flash', $command[$idx + 1], 'the profile model wins');
    }

    // ──── buildCommand: tools ───────────────────────────────────────────

    #[Test]
    public function buildCommandAddsNoToolsWhenToolsEmptyString(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            tools: '',
            command: ['pi', '--mode', 'json', '-p'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertContains('--no-tools', $command);
    }

    #[Test]
    public function buildCommandAddsToolsWhenProvided(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            tools: 'read,write',
            command: ['pi', '--mode', 'json', '-p'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertContains('--tools', $command);
        $idx = array_search('--tools', $command, true);
        self::assertSame('read,write', $command[$idx + 1]);
    }

    // ──── buildCommand: system prompt ───────────────────────────────────

    #[Test]
    public function buildCommandAddsSystemPromptWhenProvided(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            systemPrompt: 'You are a system analyst.',
            command: ['pi', '--mode', 'json', '-p'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertContains('--system-prompt', $command);
        $idx = array_search('--system-prompt', $command, true);
        self::assertSame('You are a system analyst.', $command[$idx + 1]);
    }

    #[Test]
    public function buildCommandResolvesSystemPromptMarkerToPath(): void
    {
        // Маркер @system-prompt в command резолвится в путь из request.systemPrompt
        // (если это существующий файл). Раньше маркер оставался literal → pi игнорировал
        // role-prompt в static chains (TASK-fix-pi-static-chain-system-prompt).
        $tmpFile = (string) tempnam(sys_get_temp_dir(), 'pi_sys_');
        file_put_contents($tmpFile, 'role prompt');

        try {
            $command = $this->runner->buildCommand(new AgentRunRequestVo(
                role: 'test',
                task: 'task',
                command: ['pi', '--system-prompt', '@system-prompt'],
                systemPrompt: $tmpFile,
            ));

            self::assertContains('--system-prompt', $command);
            $idx = array_search('--system-prompt', $command, true);
            self::assertSame($tmpFile, $command[$idx + 1], '@system-prompt must be resolved to file path');
            self::assertNotContains('@system-prompt', $command, 'literal marker must not remain');
        } finally {
            @unlink($tmpFile);
        }
    }

    #[Test]
    public function buildCommandResolvesAppendSystemPromptMarkerToPath(): void
    {
        $tmpFile = (string) tempnam(sys_get_temp_dir(), 'pi_append_');
        file_put_contents($tmpFile, 'append prompt');

        try {
            $command = $this->runner->buildCommand(new AgentRunRequestVo(
                role: 'test',
                task: 'task',
                command: ['pi', '--append-system-prompt', '@append-system-prompt'],
                runnerArgs: ['--append-system-prompt', $tmpFile],
            ));

            self::assertContains('--append-system-prompt', $command);
            $idx = array_search('--append-system-prompt', $command, true);
            self::assertSame($tmpFile, $command[$idx + 1], '@append-system-prompt must be resolved to file path');
            self::assertNotContains('@append-system-prompt', $command, 'literal marker must not remain');
            self::assertSame(1, count(array_keys($command, '--append-system-prompt', true)));
        } finally {
            @unlink($tmpFile);
        }
    }

    #[Test]
    public function buildCommandResolvesEmbeddedSystemPromptSlotInsideElement(): void
    {
        // Встроенная форма слота (--system-prompt=@system-prompt) подставляется
        // внутри элемента (substring-семантика, как в watch-subagent.sh и codex-раннере);
        // пара --system-prompt из request не дублируется.
        $tmpFile = (string) tempnam(sys_get_temp_dir(), 'pi_sys_');
        file_put_contents($tmpFile, 'role prompt');

        try {
            $command = $this->runner->buildCommand(new AgentRunRequestVo(
                role: 'test',
                task: 'task',
                command: ['pi', '--mode', 'json', '-p', '--system-prompt=@system-prompt'],
                systemPrompt: $tmpFile,
            ));

            self::assertContains('--system-prompt=' . $tmpFile, $command, 'embedded slot must resolve inside the element');
            self::assertNotContains('@system-prompt', $command, 'literal slot must not remain');
            $flagCount = 0;
            foreach ($command as $element) {
                if ($element === '--system-prompt' || str_starts_with($element, '--system-prompt=')) {
                    ++$flagCount;
                }
            }
            self::assertSame(1, $flagCount, 'system prompt pair must not duplicate');
        } finally {
            @unlink($tmpFile);
        }
    }

    #[Test]
    public function buildCommandResolvesSystemPromptSlotInTomlStyleElement(): void
    {
        // runner-специфика внутри значения элемента
        // (TOML-стиль codex в профиле) — слот подставляется внутри элемента.
        $tmpFile = (string) tempnam(sys_get_temp_dir(), 'pi_sys_');
        file_put_contents($tmpFile, 'role prompt');

        try {
            $command = $this->runner->buildCommand(new AgentRunRequestVo(
                role: 'test',
                task: 'task',
                command: ['pi', '--mode', 'json', '-p', '-c', 'model_instructions_file=@system-prompt'],
                systemPrompt: $tmpFile,
            ));

            self::assertContains('model_instructions_file=' . $tmpFile, $command, 'slot must be substituted inside the element value');
            self::assertNotContains('@system-prompt', $command, 'literal slot must not remain');
        } finally {
            @unlink($tmpFile);
        }
    }

    #[Test]
    public function buildCommandResolvesEmbeddedAppendPromptSlotWithoutDuplicatePair(): void
    {
        // Встроенный append-слот (--append-system-prompt=@append-system-prompt)
        // подставляется путём из runnerArgs; повторная пара из runnerArgs не добавляется.
        $tmpFile = (string) tempnam(sys_get_temp_dir(), 'pi_append_');
        file_put_contents($tmpFile, 'append prompt');

        try {
            $command = $this->runner->buildCommand(new AgentRunRequestVo(
                role: 'test',
                task: 'task',
                command: ['pi', '--mode', 'json', '-p', '--append-system-prompt=@append-system-prompt'],
                runnerArgs: ['--append-system-prompt', $tmpFile],
            ));

            self::assertContains('--append-system-prompt=' . $tmpFile, $command, 'embedded slot must resolve inside the element');
            self::assertNotContains('@append-system-prompt', $command, 'literal slot must not remain');
            $flagCount = 0;
            foreach ($command as $element) {
                if ($element === '--append-system-prompt' || str_starts_with($element, '--append-system-prompt=')) {
                    ++$flagCount;
                }
            }
            self::assertSame(1, $flagCount, 'append prompt pair must not duplicate');
        } finally {
            @unlink($tmpFile);
        }
    }

    #[Test]
    public function buildCommandRejectsSystemPromptSlotWithoutResolvableValue(): void
    {
        // Слот есть, значения нет (systemPrompt — inline-текст, а не путь к файлу) —
        // fail-fast вместо тихого литерала '@system-prompt' в CLI.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('@system-prompt');

        $this->runner->buildCommand(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['pi', '--mode', 'json', '-p', '--system-prompt=@system-prompt'],
            systemPrompt: 'just inline text, not a file',
        ));
    }

    #[Test]
    public function buildCommandRejectsAppendPromptSlotWithoutResolvableValue(): void
    {
        // Слот есть, значения нет (runnerArgs без --append-system-prompt) —
        // fail-fast вместо тихого литерала '@append-system-prompt' в CLI.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('@append-system-prompt');

        $this->runner->buildCommand(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['pi', '--mode', 'json', '-p', '--append-system-prompt=@append-system-prompt'],
        ));
    }

    #[Test]
    public function buildCommandResolvesAllSlotsInSingleElement(): void
    {
        // Несколько разных слотов в одном элементе подставляются ВСЕ;
        // частичный резолв (только первый) дал бы argv, расходящийся
        // с watch-subagent.sh и codex-раннером, где подставляются все.
        $sysFile = (string) tempnam(sys_get_temp_dir(), 'pi_sys_');
        $appendFile = (string) tempnam(sys_get_temp_dir(), 'pi_append_');
        file_put_contents($sysFile, 'base prompt');
        file_put_contents($appendFile, 'role prompt');

        try {
            $command = $this->runner->buildCommand(new AgentRunRequestVo(
                role: 'test',
                task: 'task',
                command: ['pi', '--mode', 'json', '-p', 'prompts=base:@system-prompt,role:@append-system-prompt'],
                systemPrompt: $sysFile,
                runnerArgs: ['--append-system-prompt', $appendFile],
            ));

            self::assertContains(
                sprintf('prompts=base:%s,role:%s', $sysFile, $appendFile),
                $command,
                'both slots in a single element must be substituted',
            );
            self::assertNotContains('@system-prompt', $command, 'literal system slot must not remain');
            self::assertNotContains('@append-system-prompt', $command, 'literal append slot must not remain');
            self::assertNotContains('--system-prompt', $command, 'system prompt pair from request must not duplicate the slot');
            self::assertNotContains('--append-system-prompt', $command, 'append prompt pair from runnerArgs must not duplicate the slot');
        } finally {
            @unlink($sysFile);
            @unlink($appendFile);
        }
    }

    #[Test]
    public function buildCommandDoesNotDuplicateSystemPromptPairAfterNonFlagSlotEmbedding(): void
    {
        // Подавление пары --system-prompt симметрично append-паре — по любому
        // вхождению слота, включая не-флаговое встраивание в значение элемента
        // (model_instructions_file=@system-prompt), иначе systemPrompt доставлялся бы
        // дважды: внутри элемента и парой из request.
        $tmpFile = (string) tempnam(sys_get_temp_dir(), 'pi_sys_');
        file_put_contents($tmpFile, 'role prompt');

        try {
            $command = $this->runner->buildCommand(new AgentRunRequestVo(
                role: 'test',
                task: 'task',
                command: ['pi', '--mode', 'json', '-p', '-c', 'model_instructions_file=@system-prompt'],
                systemPrompt: $tmpFile,
            ));

            self::assertContains('model_instructions_file=' . $tmpFile, $command, 'slot must resolve inside the element');
            $flagCount = 0;
            foreach ($command as $element) {
                if ($element === '--system-prompt' || str_starts_with($element, '--system-prompt=')) {
                    ++$flagCount;
                }
            }
            self::assertSame(0, $flagCount, 'system prompt pair must not be appended after non-flag slot embedding');
        } finally {
            @unlink($tmpFile);
        }
    }

    // ──── buildCommand: слот @user-prompt ─────────────────────────────

    #[Test]
    public function buildCommandSubstitutesUserPromptSlotInsteadOfAppending(): void
    {
        // Единый контракт профилей: промпт подставляется в слот, а не добавляется
        // последним позиционным аргументом (дубли исключены).
        $command = $this->runner->buildCommand(new AgentRunRequestVo(
            role: 'test',
            task: 'write code',
            command: ['pi', '--mode', 'json', '-p', '@user-prompt'],
        ));

        self::assertSame('[Задача]: write code', $command[4], 'user prompt must occupy the slot position');
        self::assertCount(5, $command, 'no trailing duplicate prompt');
        self::assertNotContains('@user-prompt', $command, 'literal slot must not remain');
    }

    #[Test]
    public function buildCommandSubstitutesUserPromptSlotWithPreviousContext(): void
    {
        $command = $this->runner->buildCommand(new AgentRunRequestVo(
            role: 'test',
            task: 'write code',
            previousContext: 'review notes',
            command: ['pi', '--mode', 'json', '-p', '@user-prompt'],
        ));

        self::assertSame("review notes\n\n[Задача]: write code", $command[4]);
    }

    #[Test]
    public function buildCommandRejectsDuplicateUserPromptSlot(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['pi', '--mode', 'json', '-p', '@user-prompt', '--extra', '@user-prompt'],
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must contain the @user-prompt slot at most once');

        $this->runner->buildCommand($request);
    }

    #[Test]
    public function buildCommandSubstitutesUserPromptSlotInsideElement(): void
    {
        // Подстановка внутри элемента (embedded-слот) — единая substring-семантика
        // с watch-subagent.sh и connectivity-резолвером.
        $command = $this->runner->buildCommand(new AgentRunRequestVo(
            role: 'test',
            task: 'write code',
            command: ['pi', '--mode', 'json', '-p', '--prompt=@user-prompt'],
        ));

        self::assertSame('--prompt=[Задача]: write code', $command[4], 'slot must be substituted inside the element');
        self::assertCount(5, $command, 'no trailing duplicate prompt');
        self::assertNotContains('@user-prompt', $command, 'literal slot must not remain');
    }

    #[Test]
    public function buildCommandRejectsDuplicateUserPromptSlotInEmbeddedForm(): void
    {
        // Подсчёт вхождений — по элементам, содержащим слот: точный элемент и
        // embedded-элемент вместе — тоже дубль (fail-fast).
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['pi', '--mode', 'json', '-p', '--prompt=@user-prompt', '@user-prompt'],
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must contain the @user-prompt slot at most once');

        $this->runner->buildCommand($request);
    }

    #[Test]
    public function buildCommandRejectsDuplicateUserPromptSlotWithinSingleElement(): void
    {
        // Fail-fast по вхождениям, не элементам — два слота внутри одного
        // элемента тоже дубль (документация обещает fail-fast на повтор слота).
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['pi', '--mode', 'json', '-p', '--prompt=@user-prompt @user-prompt'],
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must contain the @user-prompt slot at most once');

        $this->runner->buildCommand($request);
    }

    #[Test]
    public function buildCommandNamedSlotsAreNotHijackedByFileResolution(): void
    {
        // Именованные слоты приоритетнее @file-резолва: файл user-prompt в рабочей
        // директории не должен подменить слот своим содержимым.
        $workingDir = (string) tempnam(sys_get_temp_dir(), 'pi_wd_');
        @unlink($workingDir);
        mkdir($workingDir);
        file_put_contents($workingDir . '/user-prompt', 'hijacked');

        try {
            $command = $this->runner->buildCommand(new AgentRunRequestVo(
                role: 'test',
                task: 'real task',
                workingDir: $workingDir,
                command: ['pi', '--mode', 'json', '-p', '@user-prompt'],
            ));

            self::assertSame('[Задача]: real task', $command[4], 'named slot must not be resolved as @file');
        } finally {
            @unlink($workingDir . '/user-prompt');
            @rmdir($workingDir);
        }
    }

    #[Test]
    public function buildCommandEmbeddedSlotElementIsNotHijackedByFileResolution(): void
    {
        // Элемент, начинающийся с '@' и содержащий слот ("@user-prompt=extra"),
        // тоже пропускается @file-резолвом: файл с совпадающим именем не
        // перехватывает слот, подстановка идёт внутри элемента.
        $workingDir = (string) tempnam(sys_get_temp_dir(), 'pi_wd_');
        @unlink($workingDir);
        mkdir($workingDir);
        file_put_contents($workingDir . '/user-prompt=extra', 'hijacked');

        try {
            $command = $this->runner->buildCommand(new AgentRunRequestVo(
                role: 'test',
                task: 'real task',
                workingDir: $workingDir,
                command: ['pi', '--mode', 'json', '-p', '@user-prompt=extra'],
            ));

            self::assertSame(
                '[Задача]: real task=extra',
                $command[4],
                'embedded slot element must not be resolved as @file',
            );
        } finally {
            @unlink($workingDir . '/user-prompt=extra');
            @rmdir($workingDir);
        }
    }

    #[Test]
    public function buildCommandDoesNotResolveSubstitutedPromptStartingWithAt(): void
    {
        // Промпт с previousContext, начинающимся с '@' (однострочный контекст
        // "@notes.txt"): @file-резолв идёт по АВТОРСКОЙ команде ДО подстановки
        // слотов, поэтому подставленный промпт файлом не подменяется — скрытой
        // зависимости от формата buildUserPrompt нет.
        $workingDir = (string) tempnam(sys_get_temp_dir(), 'pi_wd_');
        @unlink($workingDir);
        mkdir($workingDir);
        file_put_contents($workingDir . '/notes.txt', 'hijacked by @file');

        try {
            $command = $this->runner->buildCommand(new AgentRunRequestVo(
                role: 'test',
                task: 'real task',
                previousContext: '@notes.txt',
                workingDir: $workingDir,
                command: ['pi', '--mode', 'json', '-p', '@user-prompt'],
            ));

            self::assertSame(
                "@notes.txt\n\n[Задача]: real task",
                $command[4],
                'substituted prompt must not be resolved as @file',
            );
            self::assertNotContains('hijacked by @file', $command, 'file content must not replace the substituted prompt');
            self::assertCount(5, $command, 'no trailing duplicate prompt');
        } finally {
            @unlink($workingDir . '/notes.txt');
            @rmdir($workingDir);
        }
    }

    #[Test]
    public function buildCommandResolvesFileReferenceElementBeforeSlotSubstitution(): void
    {
        // Резолв «@файл → содержимое» и подстановка слотов — непересекающиеся
        // источники по АВТОРСКОЙ команде (CommandProfileVo::buildResolvePlan()):
        // элемент без слотов резолвится в содержимое файла (@file-функция
        // сохраняется), слот-элемент — из request; порядок элементов не меняется.
        $workingDir = (string) tempnam(sys_get_temp_dir(), 'pi_wd_');
        @unlink($workingDir);
        mkdir($workingDir);
        file_put_contents($workingDir . '/notes.txt', "meeting agenda\n");

        try {
            $command = $this->runner->buildCommand(new AgentRunRequestVo(
                role: 'test',
                task: 'real task',
                workingDir: $workingDir,
                command: ['pi', '--mode', 'json', '-p', '@notes.txt', '@user-prompt'],
            ));

            self::assertSame('meeting agenda', $command[4], '@file element must resolve to file content');
            self::assertSame('[Задача]: real task', $command[5], 'slot element must resolve from the request');
            self::assertCount(6, $command, 'no trailing duplicate prompt');
        } finally {
            @unlink($workingDir . '/notes.txt');
            @rmdir($workingDir);
        }
    }

    // ──── buildCommand: валидатор pi-профиля (--mode json -p) ──────────

    #[Test]
    public function buildCommandWarnsWhenPiProfileLacksMachineReadableFlags(): void
    {
        $logger = new CapturingLoggerStub();
        $runner = $this->createRunnerWithLogger($logger);

        $runner->buildCommand(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['pi', '-p', '--model', 'glm-5.3'],
        ));

        self::assertCount(1, $logger->warnings, 'missing --mode json must be reported once');
        self::assertStringContainsString('--mode json', $logger->warnings[0]);
        self::assertStringContainsString('JSONL', $logger->warnings[0]);
    }

    #[Test]
    public function buildCommandDoesNotWarnForCompliantPiProfile(): void
    {
        $logger = new CapturingLoggerStub();
        $runner = $this->createRunnerWithLogger($logger);

        $runner->buildCommand(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['pi', '--mode', 'json', '-p', '--model', 'glm-5.3'],
        ));

        self::assertSame([], $logger->warnings, 'compliant profile must not warn');
    }

    #[Test]
    public function buildCommandDoesNotWarnForEqualsFormModeFlag(): void
    {
        // --mode=json — валидная встроенная форма пары --mode json;
        // валидатор не должен давать ложный warning на equals-форму.
        $logger = new CapturingLoggerStub();
        $runner = $this->createRunnerWithLogger($logger);

        $runner->buildCommand(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['pi', '--mode=json', '-p', '--model', 'glm-5.3'],
        ));

        self::assertSame([], $logger->warnings, 'equals-form --mode=json must not warn');
    }

    #[Test]
    public function buildCommandDoesNotWarnWithoutLogger(): void
    {
        // Nullable logger: оркестратор без logger продолжает работать без warning-канала.
        $command = $this->runner->buildCommand(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['pi', '-p', '--model', 'glm-5.3'],
        ));

        self::assertSame('pi', $command[0]);
    }

    private function createRunnerWithLogger(LoggerInterface $logger): PiAgentRunnerService
    {
        return new PiAgentRunnerService(
            new PiJsonlParser(),
            new RunAgentProcessLifecycleService($this->createLivenessWatcher()),
            $logger,
        );
    }

    // ──── buildCommand: noContextFiles ──────────────────────────────────

    #[Test]
    public function buildCommandAddsNcFlagWhenNoContextFilesIsTrue(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            noContextFiles: true,
            command: ['pi', '--mode', 'json', '-p'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertContains('-nc', $command);
    }

    #[Test]
    public function buildCommandDoesNotAddNcWhenNoContextFilesIsFalse(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            noContextFiles: false,
            command: ['pi', '--mode', 'json', '-p'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertNotContains('-nc', $command);
        self::assertNotContains('-no-context-files', $command);
    }

    #[Test]
    public function buildCommandDoesNotDuplicateNcFlag(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['pi', '-nc', '--mode', 'json'],
            noContextFiles: true,
        );
        $command = $this->runner->buildCommand($request);

        // -nc уже есть в command → не должен быть добавлен повторно
        $ncCount = count(array_filter($command, static fn(string $arg): bool => $arg === '-nc'));
        self::assertSame(1, $ncCount);
    }

    #[Test]
    public function buildCommandDoesNotDuplicateNoContextFilesLongFlag(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['pi', '-no-context-files', '--mode', 'json'],
            noContextFiles: true,
        );
        $command = $this->runner->buildCommand($request);

        // -no-context-files уже есть → -nc не должен быть добавлен
        self::assertNotContains('-nc', $command);
        self::assertContains('-no-context-files', $command);
    }

    // ──── buildCommand: custom command ──────────────────────────────────

    #[Test]
    public function buildCommandUsesCustomCommandWhenProvided(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['pi', '--mode', 'json', '-p', '--no-session', '--model', 'gpt-4'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertSame('pi', $command[0]);
        self::assertContains('--model', $command);
    }

    #[Test]
    public function buildCommandRejectsNonPiCommand(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: ['codex', 'run'],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('AgentRunRequestVo::$command must be a full CLI command');

        $this->runner->buildCommand($request);
    }

    // ──── buildCommand: runner args ─────────────────────────────────────

    #[Test]
    public function buildCommandAppendsRunnerArgs(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            runnerArgs: ['--append-system-prompt', '/tmp/prompt.md'],
            command: ['pi', '--mode', 'json', '-p'],
        );
        $command = $this->runner->buildCommand($request);

        self::assertContains('--append-system-prompt', $command);
        self::assertContains('/tmp/prompt.md', $command);
    }

    // ──── AgentRunRequestVo compatibility ───────────────────────────────

    #[Test]
    public function requestAcceptsSystemPromptAndContext(): void
    {
        $request = new AgentRunRequestVo(
            role: 'system_analyst',
            task: 'Analyze the code',
            systemPrompt: 'You are a system analyst.',
            previousContext: 'Previous step output',
        );

        self::assertSame('You are a system analyst.', $request->getSystemPrompt());
        self::assertSame('Previous step output', $request->getPreviousContext());
    }

    #[Test]
    public function requestAcceptsNoContextFiles(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            noContextFiles: true,
        );

        self::assertTrue($request->hasNoContextFiles());
    }

    #[Test]
    public function requestDefaultsNoContextFilesToFalse(): void
    {
        $request = new AgentRunRequestVo(
            role: 'test',
            task: 'task',
        );

        self::assertFalse($request->hasNoContextFiles());
    }

    #[Test]
    public function runStreamsChunkedJsonlAndFlushesLastLineWithoutNewline(): void
    {
        $command = $this->createExecutableFixture('pi_stream_', <<<'PHP'
fwrite(STDOUT, "{\"type\":\"message_end\",\"message\":{\"usage\":{\"input\":11,\"output\":7,\"turns\":1,\"cache\":{\"read\":3,\"write\":2},\"cost\":{\"total\":0.5}},\"model\":\"pi-test\"}}\r\n");
fflush(STDOUT);
usleep(10000);
fwrite(STDOUT, "{\"type\":\"agent_end\",\"messages\":[{\"role\":\"assistant\",\"content\":[{\"type\":\"text\",\"text\":\"Chunked ");
fflush(STDOUT);
usleep(10000);
fwrite(STDOUT, "OK\"}]}]}");
PHP);

        $result = $this->runner->run(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [$command],
        ));

        self::assertFalse($result->isError());
        self::assertSame('Chunked OK', $result->getOutputText());
        self::assertSame(11, $result->getInputTokens());
        self::assertSame(7, $result->getOutputTokens());
        self::assertSame(3, $result->getCacheReadTokens());
        self::assertSame(2, $result->getCacheWriteTokens());
        self::assertSame(0.5, $result->getCost());
        self::assertSame('pi-test', $result->getModel());
        self::assertSame(1, $result->getTurns());
    }

    #[Test]
    public function runHandlesEmptyOutputWithoutCrash(): void
    {
        $command = $this->createExecutableFixture('pi_empty_', <<<'PHP'
exit(0);
PHP);

        $result = $this->runner->run(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [$command],
        ));

        self::assertFalse($result->isError());
        self::assertSame('', $result->getOutputText());
        self::assertSame(0, $result->getInputTokens());
    }

    #[Test]
    public function runReturnsErrorWhenProcessExitsBeforeAgentEnd(): void
    {
        $command = $this->createExecutableFixture('pi_broken_', <<<'PHP'
fwrite(STDOUT, "{\"type\":\"message_update\",\"assistantMessageEvent\":{\"type\":\"text_delta\",\"delta\":\"partial\"}}\n");
fwrite(STDERR, "pipe closed");
exit(7);
PHP);

        $result = $this->runner->run(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [$command],
        ));

        self::assertTrue($result->isError());
        self::assertSame(7, $result->getExitCode());
        self::assertSame('pipe closed', $result->getErrorMessage());
    }

    // ──── run: ошибка модели (exit 0 + stopReason:error в JSONL) ─────────

    #[Test]
    public function runReturnsErrorWhenModelReportsErrorInJsonl(): void
    {
        // Инцидент-сценарий: pi выходит с exit 0, но сообщает об ошибке модели
        // внутри JSONL (stopReason:"error" + errorMessage) — реальная фиксстура
        // из var/sessions/brainstorm/2026-07-01_03-35-24/ (step 010).
        $command = $this->createExecutableFixture('pi_model_error_', <<<'PHP'
fwrite(STDOUT, "{\"type\":\"message_end\",\"message\":{\"role\":\"assistant\",\"content\":[],\"usage\":{\"input\":0,\"output\":0,\"cost\":{\"total\":0}},\"stopReason\":\"error\",\"errorMessage\":\"No API key for provider: openai-codex\"}}\n");
fwrite(STDOUT, "{\"type\":\"turn_end\",\"message\":{\"stopReason\":\"error\",\"errorMessage\":\"No API key for provider: openai-codex\"},\"toolResults\":[]}\n");
fwrite(STDOUT, "{\"type\":\"agent_end\",\"messages\":[{\"role\":\"assistant\",\"content\":[],\"stopReason\":\"error\",\"errorMessage\":\"No API key for provider: openai-codex\"}],\"willRetry\":false}\n");
exit(0);
PHP);

        $result = $this->runner->run(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [$command],
        ));

        self::assertTrue($result->isError());
        self::assertSame('No API key for provider: openai-codex', $result->getErrorMessage());
    }

    #[Test]
    public function runReturnsErrorOnHardCapTimeout(): void
    {
        putenv('AGENT_RUNNER_HARD_TIMEOUT_SEC=2');

        $command = $this->createExecutableFixture('pi_timeout_', <<<'PHP'
sleep(30);
PHP);

        $result = $this->runner->run(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [$command],
            timeout: 1,
        ));

        self::assertTrue($result->isError());
        self::assertTrue($result->isTimedOut());
        self::assertSame('Agent timed out after 2 seconds (hard cap).', $result->getErrorMessage());
    }

    // ──── run: wiring — имя раннера в signal-сообщении ─────────────────

    #[Test]
    public function runSignalsRunnerNameInTerminatedBySignalMessage(): void
    {
        // Wiring: раннер передаёт своё имя в lifecycle-сервис — проверяем
        // префикс 'pi' в signal-сообщении через fail-fast пробу watcher'а.
        // Механика та же, что в RunAgentProcessLifecycleServiceTest::runSignaled():
        // probe бросает ProcessSignaledException с реального SIGTERM-процесса,
        // fixture-процесс без моста и JSONL-вывода.
        $signaledProcess = new Process([PHP_BINARY, '-r', 'posix_kill(getmypid(), SIGTERM); usleep(100000);']);
        $signaledProcess->setTimeout(5);
        $signaledProcess->start();
        try {
            $signaledProcess->wait();
        } catch (ProcessSignaledException) {
            // Процесс завершён сигналом — требуемое состояние для исключения ниже.
        }

        $runner = new PiAgentRunnerService(
            new PiJsonlParser(),
            new RunAgentProcessLifecycleService(
                new ProcessLivenessWatcher(
                    probe: new ThrowingProbeStub(new ProcessSignaledException($signaledProcess)),
                    clock: new ProcessLivenessClockComponent(),
                    sleeper: new ProcessLivenessSleeperComponent(),
                ),
            ),
        );

        $command = $this->createExecutableFixture('pi_signal_', <<<'PHP'
sleep(30);
PHP);

        $result = $runner->run(new AgentRunRequestVo(
            role: 'test',
            task: 'task',
            command: [$command],
            timeout: 30,
        ));

        self::assertTrue($result->isError());
        self::assertSame('pi process terminated by signal 15.', $result->getErrorMessage());
        self::assertSame(143, $result->getExitCode());
    }

    private function createExecutableFixture(string $prefix, string $script): string
    {
        $fixtureFile = tempnam(sys_get_temp_dir(), $prefix);
        if ($fixtureFile === false) {
            self::fail('Unable to create temporary runner fixture.');
        }

        file_put_contents($fixtureFile, "#!/usr/bin/env php\n<?php\n" . $script);
        chmod($fixtureFile, 0700);
        $this->fixtureFiles[] = $fixtureFile;

        return $fixtureFile;
    }

    private function createLivenessWatcher(): ProcessLivenessWatcher
    {
        return new ProcessLivenessWatcher(
            probe: new ProcessLivenessProbeUnavailableComponent(),
            clock: new ProcessLivenessClockComponent(),
            sleeper: new ProcessLivenessSleeperComponent(),
        );
    }
}

/**
 * Probe-стаб, бросающий заготовленный Throwable (fail-fast).
 */
final class ThrowingProbeStub implements ProcessLivenessProbeComponentInterface
{
    public function __construct(private readonly \Throwable $throwable)
    {
    }

    #[Override]
    public function probe(
        int $processId,
        ?ProcessLivenessSnapshotDto $previousSnapshot,
    ): never {
        throw $this->throwable;
    }
}

/**
 * Logger-стаб, накапливающий warning-сообщения для ассертов.
 */
final class CapturingLoggerStub implements LoggerInterface
{
    /** @var list<string> */
    public array $warnings = [];

    public function emergency(string|\Stringable $message, array $context = []): void
    {
    }

    public function alert(string|\Stringable $message, array $context = []): void
    {
    }

    public function critical(string|\Stringable $message, array $context = []): void
    {
    }

    public function error(string|\Stringable $message, array $context = []): void
    {
    }

    public function warning(string|\Stringable $message, array $context = []): void
    {
        $this->warnings[] = (string) $message;
    }

    public function notice(string|\Stringable $message, array $context = []): void
    {
    }

    public function info(string|\Stringable $message, array $context = []): void
    {
    }

    public function debug(string|\Stringable $message, array $context = []): void
    {
    }

    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
    }
}
