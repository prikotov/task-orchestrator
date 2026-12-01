<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Pi;

use InvalidArgumentException;
use Override;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Process;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Service\PiAgentRunnerServiceInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentResultVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentRunRequestVo;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Lifecycle\RunAgentProcessLifecycleServiceInterface;

/**
 * Реализация AgentRunnerInterface для pi CLI.
 *
 * Запускает pi через Symfony Process.
 * Команда роли (AgentRunRequestVo::$command) обязательна и исполняется как базовая:
 * пустой профиль — fail-fast InvalidArgumentException (паритет с bash-контрактом
 * «профиль — единственный источник истины», решение владельца 2026-12-01).
 * Пути к файлам промптов (--system-prompt, --append-system-prompt) передаются
 * как абсолютные пути — Pi читает файлы самостоятельно через existsSync-эвристику.
 * Значения с префиксом @ разрешаются как пути к файлам (содержимое подставляется inline).
 *
 * Слот-контракт командных профилей (единый с навыком run-subagent,
 * docs/guide/roles.md): профиль = полная CLI-команда, исполняется дословно,
 * именованные слоты подставляются при сборке:
 * - `@system-prompt` → путь к файлу базового системного промпта;
 * - `@append-system-prompt` → путь к файлу ролевого промпта;
 * - `@user-prompt` → финальный пользовательский промпт. Слот опционален:
 *   без него промпт добавляется последним позиционным аргументом (совместимость).
 * Все именованные слоты распознаются внутри элемента command (substring-семантика —
 * единая с watch-subagent.sh, CodexAgentRunnerService и connectivity-резолвером:
 * `--system-prompt=@system-prompt`, `-c model_instructions_file=@append-system-prompt`);
 * подставляются ВСЕ вхождения в элементе — один элемент может нести несколько разных
 * слотов (A-CR-2 ревью 2026-12-01: семантика единая с watch-subagent.sh и codex-раннером).
 * Слот без резолвнутого значения — fail-fast InvalidArgumentException (A-CR-1 ревью
 * 2026-12-01): литерал слота в CLI — тихая порча запуска. Проверки «флаг уже присутствует»
 * учитывают любое вхождение слота (не только флаговые формы --system-prompt=...), чтобы
 * пара флаг/значение не дублировалась (подавление пары system симметрично append-паре).
 * Повторное вхождение `@user-prompt` — fail-fast (по вхождениям, не элементам).
 * Именованные слоты имеют приоритет над резолвом `@file → содержимое`: файл `user-prompt`
 * в рабочей директории не перехватывает слот.
 * Ограничение: `@user-prompt` в PHP поддержан только Pi-раннером (codex-раннер
 * слот не подставляет — @techdebt в CodexAgentRunnerService).
 *
 * Совместим с watch-subagent.sh (общий тест-фикстура профилей:
 * ProfileContractEquivalenceTest).
 *
 * Runtime-жизненный цикл (создание Process, прокси-окружение, буферизация
 * stdout, liveness-ожидание, остановка) делегирован общему
 * {@see RunAgentProcessLifecycleServiceInterface}; здесь остаётся только
 * Pi-специфика: buildCommand и buildResult с проверкой isError/errorMessage.
 *
 * Поддержка HTTPS-прокси через HttpsProxyBridge (переиспользуется из Codex-раннера):
 * если CODEX_HTTP_PROXY содержит https:// схему, автоматически запускается
 * локальный HTTP-прокси-мост, пересылающий CONNECT-запросы через TLS.
 * Симметрично CodexAgentRunnerService, чтобы любой pi-профиль, ходящий к OpenAI,
 * работал через прокси без ручных действий.
 */
final readonly class PiAgentRunnerService implements PiAgentRunnerServiceInterface
{
    /** Слот финального пользовательского промпта в командном профиле. */
    private const string USER_PROMPT_SLOT = '@user-prompt';

    /** Слот пути к файлу базового системного промпта в командном профиле. */
    private const string SYSTEM_PROMPT_SLOT = '@system-prompt';

    /** Слот пути к файлу ролевого промпта в командном профиле. */
    private const string APPEND_PROMPT_SLOT = '@append-system-prompt';

    /**
     * Именованные слоты контракта профилей. Слот распознаётся внутри элемента
     * (substring-семантика — как в watch-subagent.sh); элементы, содержащие
     * слот, пропускаются в resolveCommandFiles(), чтобы @file-резолв не
     * перехватил слот файлом с совпадающим именем.
     */
    private const array NAMED_PROMPT_SLOTS = [self::SYSTEM_PROMPT_SLOT, self::APPEND_PROMPT_SLOT, self::USER_PROMPT_SLOT];

    public function __construct(
        private PiJsonlParser $parser,
        private RunAgentProcessLifecycleServiceInterface $processLifecycle,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    #[Override]
    public function getName(): string
    {
        return 'pi';
    }

    #[Override]
    public function isAvailable(): bool
    {
        $process = new Process(['which', 'pi']);
        $process->run();

        return $process->isSuccessful();
    }

    /**
     * Строит массив CLI-команды для запуска pi по AgentRunRequestVo.
     *
     * Последовательно добавляет: базовую команду, runner args,
     * model, tools, system prompt, флаг -nc и user prompt.
     *
     * @param AgentRunRequestVo $request запрос на запуск агента
     *
     * @return list<string> готовый массив аргументов для Symfony Process
     *
     * @psalm-suppress MoreSpecificReturnType, LessSpecificReturnStatement
     * (pre-existing latent: AgentRunRequestVo::getCommand/getRunnerArgs возвращают
     * array без element-type → psalm выводит mixed; не относится к этому PR)
     */
    #[Override]
    public function buildCommand(AgentRunRequestVo $request): array
    {
        $command = $request->getCommand();

        // Контракт командных профилей (паритет с watch-subagent.sh, решение владельца
        // 2026-12-01): пустой профиль роли — fail-fast, а не тихий runner-default.
        if ($command === []) {
            throw new InvalidArgumentException(sprintf(
                'У роли "%s" нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml.',
                $request->getRole(),
            ));
        }

        // Валидатор профиля (Should Have): pi без --mode json -p — warning до запуска.
        $this->warnOnIncompletePiMode($command);

        if ($command[0] !== 'pi' && !str_contains($command[0], 'pi')) {
            throw new InvalidArgumentException(sprintf(
                'AgentRunRequestVo::$command must be a full CLI command starting with an executable. '
                . 'Got: %s',
                implode(' ', $command),
            ));
        }

        // Доп. аргументы runner'а. Если command уже содержит слот append-промпта
        // (точный элемент или встроенная форма, напр. --append-system-prompt=@append-system-prompt),
        // он резолвится из runnerArgs ниже; повторная пара аргументов не нужна.
        $hasAppendPromptSlot = $this->containsNamedSlot($command, self::APPEND_PROMPT_SLOT);
        // Слот system-промпта фиксируется до резолва: он может быть встроен в значение
        // элемента (напр. model_instructions_file=@system-prompt) — тогда после резолва
        // литерала в command уже не будет, а дублировать пару из request всё равно нельзя.
        $hasSystemPromptSlot = $this->containsNamedSlot($command, self::SYSTEM_PROMPT_SLOT);
        $runnerArgs = $request->getRunnerArgs();
        for ($i = 0, $count = count($runnerArgs); $i < $count; ++$i) {
            if ($hasAppendPromptSlot && $runnerArgs[$i] === '--append-system-prompt' && isset($runnerArgs[$i + 1])) {
                ++$i;
                continue;
            }
            $command[] = $runnerArgs[$i];
        }

        // Разрешение @file → содержимое файла
        $command = $this->resolveCommandFiles($command, $request->getWorkingDir());

        // Разрешение маркеров @system-prompt / @append-system-prompt → путь к файлу
        // (pi читает файл сам через --system-prompt/--append-system-prompt).
        // Отдельно от resolveCommandFiles (который про @file → inline-содержимое):
        // маркеры — это слоты prompt_file роли, резолвятся из request, не из FS.
        $command = $this->resolvePromptMarkers($command, $request);

        // Слот @user-prompt → финальный промпт (повтор вхождения — fail-fast).
        // Без слота промпт добавляется последним позиционным аргументом ПОСЛЕ
        // всех дополнений (см. конец метода) — историческое поведение для
        // профилей без слота.
        [$hasUserPromptSlot, $command] = $this->resolveUserPromptSlot(
            $command,
            $this->processLifecycle->buildUserPrompt($request),
        );

        // Model: НЕ доставляется из запроса — модель задаёт командный профиль
        // (профиль — единственный источник истины, решение владельца 2026-12-01;
        // паритет с CodexAgentRunnerService). request->model — метаданные.

        // Tools — только если не задан в command
        if ($request->getTools() === '' && !in_array('--no-tools', $command, true)) {
            $command[] = '--no-tools';
        } elseif ($request->getTools() !== null && !in_array('--tools', $command, true)) {
            $command[] = '--tools';
            $command[] = $request->getTools();
        }

        // System prompt — только если не задан в command в любой форме: отдельный флаг,
        // встроенное значение (--system-prompt=...) или слот @system-prompt (в т.ч. не-флаговое
        // встраивание в значение элемента, напр. model_instructions_file=@system-prompt —
        // A-CR-2 ревью 2026-12-01: подавление пары симметрично append-паре, по любому
        // вхождению слота, иначе systemPrompt доставлялся бы дважды).
        // Собственный упрощённый промпт; схемы инструментов и навыки Pi сохраняются.
        if ($request->getSystemPrompt() !== null && !$hasSystemPromptSlot && !$this->hasSystemPromptFlag($command)) {
            $command[] = '--system-prompt';
            $command[] = $request->getSystemPrompt();
        }

        // No context files — отключить загрузку AGENTS.md / CLAUDE.md
        if ($request->hasNoContextFiles() && !in_array('-nc', $command, true) && !in_array('-no-context-files', $command, true)) {
            $command[] = '-nc';
        }

        // User prompt: previous context + task — последним позиционным аргументом
        // (поведение по умолчанию, совместимость с профилями без слота).
        if (!$hasUserPromptSlot) {
            $command[] = $this->processLifecycle->buildUserPrompt($request);
        }

        return $command;
    }

    #[Override]
    public function run(AgentRunRequestVo $request): AgentResultVo
    {
        return $this->processLifecycle->run(
            request: $request,
            runnerName: 'pi',
            buildCommand: fn (AgentRunRequestVo $request): array => $this->buildCommand($request),
            resetParser: fn () => $this->parser->reset(),
            feedParserLine: fn (string $line) => $this->parser->feed($line),
            buildResult: fn (Process $process, string $errorOutput): AgentResultVo => $this->buildResult($process, $errorOutput),
        );
    }

    /**
     * Формирует итоговый AgentResultVo по завершившемуся процессу.
     *
     * Неуспешный exit — ошибка с stderr-tail (или кодом выхода);
     * успешный — метрики из накопленного JSONL-парсера. Если сам агент
     * сообщил об ошибке в JSONL-потоке (isError), она приоритетнее exit-кода.
     */
    private function buildResult(Process $process, string $errorOutput): AgentResultVo
    {
        if (!$process->isSuccessful()) {
            return AgentResultVo::createError(
                $errorOutput !== '' ? $errorOutput : sprintf('pi exited with code %d.', $process->getExitCode() ?? 1),
                $process->getExitCode() ?? 1,
            );
        }

        $parsed = $this->parser->result();

        if ($parsed['isError']) {
            return AgentResultVo::createError(
                errorMessage: $parsed['errorMessage'],
            );
        }

        return AgentResultVo::createSuccess(
            outputText: $parsed['outputText'],
            inputTokens: $parsed['inputTokens'],
            outputTokens: $parsed['outputTokens'],
            cacheReadTokens: $parsed['cacheReadTokens'],
            cacheWriteTokens: $parsed['cacheWriteTokens'],
            cost: $parsed['cost'],
            model: $parsed['model'],
            provider: $parsed['provider'],
            turns: $parsed['turns'],
        );
    }

    /**
     * Резолвит слот @user-prompt в финальный пользовательский промпт.
     *
     * Единый проход: считает вхождения слота по всем элементам (подстановка
     * внутри элемента тоже считается — substring-семантика с watch-subagent.sh
     * и connectivity-резолвером). Повторное вхождение (в разных элементах или
     * дважды в одном) — fail-fast (InvalidArgumentException): промпт был бы
     * продублирован. Единственное вхождение заменяется значением; отсутствие
     * слота — команда возвращается без изменений с флагом false: промпт
     * добавляет вызывающая сторона последним позиционным аргументом после
     * всех дополнений (историческое поведение, см. buildCommand).
     *
     * @param list<string> $command
     * @param string $userPrompt финальный промпт (previous context + задача)
     *
     * @return array{bool, list<string>} [слот присутствует, команда после подстановки]
     */
    private function resolveUserPromptSlot(array $command, string $userPrompt): array
    {
        $slotElementIndices = array_keys(
            array_map(
                static fn (string $value): bool => str_contains($value, self::USER_PROMPT_SLOT),
                $command,
            ),
            true,
        );

        if ($slotElementIndices === []) {
            return [false, $command];
        }

        $occurrences = 0;
        foreach ($slotElementIndices as $slotIndex) {
            $occurrences += substr_count($command[$slotIndex], self::USER_PROMPT_SLOT);
        }

        if ($occurrences > 1) {
            throw new InvalidArgumentException(sprintf(
                'AgentRunRequestVo::$command must contain the %s slot at most once, got %d occurrences.',
                self::USER_PROMPT_SLOT,
                $occurrences,
            ));
        }

        $slotIndex = $slotElementIndices[0];

        $resolved = [];
        foreach ($command as $index => $value) {
            $resolved[] = $index === $slotIndex
                ? str_replace(self::USER_PROMPT_SLOT, $userPrompt, $value)
                : $value;
        }

        return [true, $resolved];
    }

    /**
     * Содержит ли command слот в любом месте любого элемента (substring-семантика).
     *
     * @param list<string> $command
     */
    private function containsNamedSlot(array $command, string $slot): bool
    {
        foreach ($command as $value) {
            if (str_contains($value, $slot)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Задан ли в command флаг --system-prompt в любой форме: отдельный элемент
     * или встроенное значение (--system-prompt=...). Нужен, чтобы не дублировать
     * пару флаг/значение из request после substring-резолва встроенного слота.
     *
     * @param list<string> $command
     */
    private function hasSystemPromptFlag(array $command): bool
    {
        foreach ($command as $value) {
            if ($value === '--system-prompt' || str_starts_with($value, '--system-prompt=')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Предупреждает (logger->warning), если командный профиль таргетирует pi,
     * но в команде отсутствуют машиночитаемые флаги `--mode json -p`.
     *
     * Класс дефекта host TasK (21.11.2026): профиль без этих флагов запускал pi
     * без JSONL-потока — пустой ответ, 0 токенов. Ловится на точке потребления
     * профиля до запуска процесса.
     *
     * Пара `--mode json` распознаётся в обеих формах — раздельные элементы и
     * встроенная `--mode=json` (CR-6 ревью 2026-12-01: equals-форма валидна).
     *
     * @param list<string> $command командный профиль (как сконфигурирован, без резолва слотов)
     */
    private function warnOnIncompletePiMode(array $command): void
    {
        if ($this->logger === null || basename($command[0] ?? '') !== 'pi') {
            return;
        }

        $missing = [];
        if (!$this->hasPiModeJsonFlag($command)) {
            $missing[] = '--mode json';
        }
        if (!in_array('-p', $command, true)) {
            $missing[] = '-p';
        }

        if ($missing !== []) {
            $this->logger->warning(sprintf(
                'Command profile targets pi without machine-readable flags (%s missing): '
                . 'pi starts without a JSONL stream, producing an empty output and 0 tokens. '
                . 'Add "--mode json -p" to the command profile.',
                implode(' ', $missing),
            ));
        }
    }

    /**
     * Проверяет машиночитаемую пару --mode json в обеих формах: раздельные
     * элементы (`--mode`, `json`) и встроенную (`--mode=json`).
     *
     * @param list<string> $command
     */
    private function hasPiModeJsonFlag(array $command): bool
    {
        $count = count($command);
        for ($i = 0; $i < $count; ++$i) {
            if ($command[$i] === '--mode=json') {
                return true;
            }
            if ($command[$i] === '--mode' && isset($command[$i + 1]) && $command[$i + 1] === 'json') {
                return true;
            }
        }

        return false;
    }

    /**
     * Резолвит слоты @system-prompt и @append-system-prompt в элементах command
     * в пути к prompt-файлам роли (pi читает файлы сам, как codex model_instructions_file).
     *
     * Слоты распознаются внутри элемента (substring-семантика — CR-2 ревью
     * 2026-12-01: встроенные формы `--system-prompt=@system-prompt`,
     * `-c model_instructions_file=@append-system-prompt` подставляются так же,
     * как в watch-subagent.sh и CodexAgentRunnerService::resolvePromptSlots).
     * Подставляются ВСЕ вхождения в элементе (A-CR-2 ревью 2026-12-01): один элемент
     * может нести несколько разных слотов, как в watch-subagent.sh и codex-раннере —
     * раньше резолвился только первый слот элемента и argv потребителей расходился.
     * Слот без резолвнутого значения — fail-fast (A-CR-1 ревью 2026-12-01,
     * InvalidArgumentException): литерал слота в CLI — тихая порча запуска
     * (pi получил бы, например, `--system-prompt '@system-prompt'`).
     * Источники путей:
     * - @system-prompt → request.systemPrompt (если это путь к существующему файлу)
     * - @append-system-prompt → runnerArgs[--append-system-prompt] (если значение — путь)
     *
     * @param list<string> $command
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException слот присутствует в профиле, но значение не резолвится
     */
    private function resolvePromptMarkers(array $command, AgentRunRequestVo $request): array
    {
        $systemPath = $this->processLifecycle->resolveSystemPromptPath($request);
        $appendPath = $this->extractAppendPromptPath($request->getRunnerArgs());

        $resolved = [];
        foreach ($command as $value) {
            if (str_contains($value, self::SYSTEM_PROMPT_SLOT)) {
                if ($systemPath === null) {
                    throw new InvalidArgumentException(sprintf(
                        'Command profile contains the %s slot, but no resolvable system prompt file: '
                        . 'request.systemPrompt must be a path to an existing file (role system_prompt_file). '
                        . 'Provide the file or remove the slot from the command profile.',
                        self::SYSTEM_PROMPT_SLOT,
                    ));
                }
                $value = str_replace(self::SYSTEM_PROMPT_SLOT, $systemPath, $value);
            }

            if (str_contains($value, self::APPEND_PROMPT_SLOT)) {
                if ($appendPath === null) {
                    throw new InvalidArgumentException(sprintf(
                        'Command profile contains the %s slot, but no resolvable append prompt file: '
                        . 'runnerArgs must contain "--append-system-prompt <existing file>" (role prompt_file). '
                        . 'Provide the file or remove the slot from the command profile.',
                        self::APPEND_PROMPT_SLOT,
                    ));
                }
                $value = str_replace(self::APPEND_PROMPT_SLOT, $appendPath, $value);
            }

            $resolved[] = $value;
        }

        return $resolved;
    }

    /**
     * Извлекает путь к append-system-prompt-файлу из runnerArgs.
     *
     * @param list<string> $runnerArgs
     *
     * @return string|null путь к существующему файлу или null
     */
    private function extractAppendPromptPath(array $runnerArgs): ?string
    {
        for ($i = 0, $count = count($runnerArgs); $i < $count - 1; $i++) {
            if ($runnerArgs[$i] === '--append-system-prompt') {
                $path = $runnerArgs[$i + 1];

                return (file_exists($path) && is_file($path)) ? $path : null;
            }
        }

        return null;
    }

    /**
     * Разрешает @file в элементах command.
     *
     * Формат: `@path/to/file.txt` → содержимое файла.
     * Если файл не найден — значение остаётся как есть.
     *
     * @param list<string> $command
     * @param string|null $workingDir базовая директория для относительных путей
     *
     * @return list<string>
     */
    private function resolveCommandFiles(array $command, ?string $workingDir): array
    {
        $resolved = [];

        foreach ($command as $value) {
            // Элементы со слотами контракта профилей резолвятся из request
            // (resolvePromptMarkers/resolveUserPromptSlot), а не из FS:
            // @file-резолв их не перехватывает — включая встроенные значения
            // вида "@user-prompt=extra".
            if (str_starts_with($value, '@') && !$this->elementContainsNamedSlot($value)) {
                $path = substr($value, 1);

                if ($workingDir !== null && !str_starts_with($path, '/')) {
                    $path = $workingDir . '/' . $path;
                }

                if (file_exists($path)) {
                    $content = file_get_contents($path);
                    if ($content !== false) {
                        $resolved[] = trim($content);
                        continue;
                    }
                }
            }

            $resolved[] = $value;
        }

        return $resolved;
    }

    /**
     * Содержит ли элемент слот контракта профилей (в любом месте строки).
     *
     * Элементы со слотами резолвятся из request, а не из файловой системы:
     * @file-резолв их пропускает, даже когда слот встроен в элемент
     * (например, `@user-prompt=extra`).
     */
    private function elementContainsNamedSlot(string $value): bool
    {
        foreach (self::NAMED_PROMPT_SLOTS as $slot) {
            if (str_contains($value, $slot)) {
                return true;
            }
        }

        return false;
    }
}
