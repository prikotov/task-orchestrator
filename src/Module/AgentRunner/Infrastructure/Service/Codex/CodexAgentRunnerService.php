<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Codex;

use InvalidArgumentException;
use Override;
use Symfony\Component\Process\Process;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Service\CodexAgentRunnerServiceInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentResultVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentRunRequestVo;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Lifecycle\RunAgentProcessLifecycleServiceInterface;

/**
 * Реализация AgentRunnerInterface для Codex CLI (OpenAI).
 *
 * Запускает команду командного профиля роли через Symfony Process.
 * Пустой профиль — fail-fast InvalidArgumentException (паритет с bash-контрактом
 * «профиль — единственный источник истины»).
 *
 * Runtime-жизненный цикл (создание Process, прокси-окружение, буферизация
 * stdout, liveness-ожидание, остановка) делегирован общему
 * {@see RunAgentProcessLifecycleServiceInterface}; здесь остаётся только
 * Codex-специфика: buildCommand и buildResult.
 *
 * Передача промптов (runner-специфика CLI, контракт слотов — docs/guide/roles.md):
 *
 * | Назначение    | pi                            | Codex                                    |
 * |---------------|-------------------------------|-------------------------------------------|
 * | System prompt | --system-prompt <path>        | -c model_instructions_file="<path>"      |
 * | Append prompt | --append-system-prompt <path> | -c developer_instructions="<содержимое>" |
 * | User prompt   | слот @user-prompt             | слот @user-prompt (подсчёт вхождений и fail-fast едины) |
 *
 * `model_instructions_file` принимает путь — codex сам читает файл.
 * `developer_instructions` принимает текст — runner читает файл и подставляет.
 *
 * Слоты в command (chains.yaml):
 * - `@system-prompt` → путь к файлу (из systemPrompt или runnerArgs)
 * - `@append-system-prompt` → содержимое файла (с TOML-экранированием).
 *   Runner-специфичное значение контракта: CLI принимает только текст
 *   (developer_instructions), поэтому codex-раннер подставляет содержимое,
 *   а не путь — path-семантика pi-раннера и watch-subagent.sh неприменима.
 * - `@user-prompt` → финальный пользовательский промпт. Слот опционален:
 *   без него промпт добавляется последним позиционным аргументом
 *   (историческое поведение, совместимость с профилями без слота).
 *   Повтор вхождения слота — fail-fast (substring-семантика, паритет с
 *   PiAgentRunnerService::resolveUserPromptSlot и watch-subagent.sh).
 *   Скан ВСЕХ слотов — по АВТОРСКОМУ профилю роли, ДО любых подстановок
 *   (правило roles.md: подстановки не пересканируются). Резолв — однопроходная
 *   сборка по вхождениям авторской строки, поэтому инъецированный TOML-контент
 *   роли и подставленный промпт физически не могут быть затронуты сканом:
 *   литерал @user-prompt в тексте ролевого промпта не считается вхождением
 *   и сохраняется дословно, а литерал @system-prompt/@append-system-prompt в
 *   значении промпта не уходит в резолв остальных слотов.
 *
 * Поддержка HTTPS-прокси через HttpsProxyBridge:
 * Если CODEX_HTTP_PROXY содержит https:// схему, автоматически запускается
 * локальный HTTP-прокси-мост, пересылающий CONNECT-запросы через TLS.
 */
final readonly class CodexAgentRunnerService implements CodexAgentRunnerServiceInterface
{
    /** Слот финального пользовательского промпта в командном профиле. */
    private const string USER_PROMPT_SLOT = '@user-prompt';

    /** Слот пути к файлу базового системного промпта в командном профиле. */
    private const string SYSTEM_PROMPT_SLOT = '@system-prompt';

    /** Слот содержимого ролевого промпта (TOML-экранированного) в командном профиле. */
    private const string APPEND_SYSTEM_PROMPT_SLOT = '@append-system-prompt';

    public function __construct(
        private CodexJsonlParser $parser,
        private RunAgentProcessLifecycleServiceInterface $processLifecycle,
    ) {
    }

    #[Override]
    public function getName(): string
    {
        return 'codex';
    }

    #[Override]
    public function isAvailable(): bool
    {
        $process = new Process(['which', 'codex']);
        $process->run();

        return $process->isSuccessful();
    }

    /**
     * Строит массив CLI-команды для запуска Codex по AgentRunRequestVo.
     *
     * Обработка слотов в command (скан и подстановка — см. resolveSlotsByAuthorScan):
     * - `@system-prompt` → подставляется путь к файлу (codex читает сам через model_instructions_file)
     * - `@append-system-prompt` → подставляется содержимое файла (developer_instructions принимает текст)
     * - `@user-prompt` → подставляется финальный промпт; без слота — историческое поведение
     *
     * @param AgentRunRequestVo $request запрос на запуск агента
     *
     * @return list<string> готовый массив аргументов для Symfony Process
     */
    #[Override]
    public function buildCommand(AgentRunRequestVo $request): array
    {
        $command = $request->getCommand();

        // Контракт командных профилей (паритет с watch-subagent.sh и PiAgentRunnerService):
        // пустой профиль роли — fail-fast, а не тихий runner-default.
        if ($command === []) {
            throw new InvalidArgumentException(sprintf(
                'У роли "%s" нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml.',
                $request->getRole(),
            ));
        }

        if ($command[0] !== 'codex' && !str_contains($command[0], 'codex')) {
            throw new InvalidArgumentException(sprintf(
                'AgentRunRequestVo::$command must be a full CLI command starting with "codex". '
                . 'Got: %s',
                implode(' ', $command),
            ));
        }

        // Скан слота @user-prompt — по АВТОРСКОМУ профилю, ДО любых подстановок
        // (правило roles.md: скан слотов — по авторскому профилю; подстановки
        // не пересканируются). Повтор вхождения — fail-fast до запуска и до
        // резолва значений (substring-семантика, паритет с PiAgentRunnerService
        // и watch-subagent.sh).
        $userPromptSlotCount = $this->countUserPromptSlotOccurrences($command);

        // Резолв слотов по зафиксированному скану АВТОРСКОГО профиля: каждое
        // вхождение заменяется ровно один раз по позиции в авторской строке —
        // инъецированный TOML-контент роли и подставленный промпт физически не
        // пересканируются (литерал слота в подставленном значении сохраняется).
        $command = $this->resolveSlotsByAuthorScan($command, $request);

        // Добавить runnerArgs без --system-prompt / --append-system-prompt
        foreach ($this->getFilteredRunnerArgs($request->getRunnerArgs()) as $arg) {
            $command[] = $arg;
        }

        if ($userPromptSlotCount === 0) {
            // Без слота — историческое поведение: промпт последним позиционным
            // аргументом после всех дополнений (совместимость с профилями без слота).
            $command[] = $this->processLifecycle->buildUserPrompt($request);
        }

        return $command;
    }

    #[Override]
    public function run(AgentRunRequestVo $request): AgentResultVo
    {
        return $this->processLifecycle->run(
            request: $request,
            runnerName: 'codex',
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
     * успешный — метрики из накопленного JSONL-парсера.
     */
    private function buildResult(Process $process, string $errorOutput): AgentResultVo
    {
        if (!$process->isSuccessful()) {
            return AgentResultVo::createError(
                $errorOutput !== ''
                    ? $errorOutput
                    : sprintf('codex exited with code %d.', $process->getExitCode() ?? 1),
                $process->getExitCode() ?? 1,
            );
        }

        $parsed = $this->parser->result();

        return AgentResultVo::createSuccess(
            outputText: $parsed['outputText'],
            inputTokens: $parsed['inputTokens'],
            outputTokens: $parsed['outputTokens'],
            cacheReadTokens: $parsed['cacheReadTokens'],
            cacheWriteTokens: $parsed['cacheWriteTokens'],
            cost: $parsed['cost'],
            model: $parsed['model'],
            turns: $parsed['turns'],
        );
    }

    /**
     * Резолвит слоты @system-prompt, @append-system-prompt и @user-prompt по СКАНУ
     * авторского профиля команды.
     *
     * Скан и подстановка разделены (правило roles.md: скан слотов — по авторскому
     * профилю; подстановки не пересканируются): вхождения слотов ищутся в строке
     * АВТОРСКОГО элемента и заменяются ровно один раз, однопроходной сборкой в
     * порядке следования. Подставленные значения физически не пересканируются:
     * - финальный промпт с литералом @system-prompt/@append-system-prompt не уходит
     *   в резолв остальных слотов;
     * - инъецированное содержимое роли (@append-system-prompt → TOML-контент) с
     *   литералом @user-prompt сохраняется дословно — подстановка промпта выполняется
     *   в этом же проходе по вхождениям авторской строки, до которых инъекция
     *   уже недоступна.
     *
     * @system-prompt → путь к файлу (model_instructions_file читает файл сам).
     * @append-system-prompt → содержимое файла с TOML-экранированием
     *   (developer_instructions принимает текст). Runner-специфичное значение
     *   контракта (docs/guide/roles.md): pi-раннер и watch-subagent.sh подставляют
     *   ПУТЬ к файлу, connectivity-резолвер воспроизводит обе ветки по
     *   usesCodexSemantics.
     * @user-prompt → финальный промпт (previous context + задача).
     *
     * Слоты без резолвнутого значения (@system-prompt при отсутствии файла,
     * @append-system-prompt при отсутствии runnerArgs) остаются литералом —
     * предсуществующее поведение codex-раннера (расхождение с правилом fail-fast
     * в roles.md — вне скоупа задачи, кандидат в техдолг A-T-2).
     *
     * Подставляются ВСЕ вхождения в элементе (одна семантика с watch-subagent.sh
     * и PiAgentRunnerService::resolvePromptMarkers).
     *
     * Источники путей:
     * - systemPrompt VO-поле (файл роли от RunDynamicLoopAgentService)
     * - runnerArgs --append-system-prompt <path>
     *
     * @param list<string> $authorCommand авторский профиль роли (до любых подстановок)
     * @param AgentRunRequestVo $request
     *
     * @return list<string>
     */
    private function resolveSlotsByAuthorScan(array $authorCommand, AgentRunRequestVo $request): array
    {
        $slotValues = [
            self::SYSTEM_PROMPT_SLOT => $this->processLifecycle->resolveSystemPromptPath($request),
            self::APPEND_SYSTEM_PROMPT_SLOT => $this->resolveEscapedAppendValue($request),
            self::USER_PROMPT_SLOT => $this->processLifecycle->buildUserPrompt($request),
        ];

        $resolved = [];
        foreach ($authorCommand as $element) {
            $resolved[] = $this->replaceScannedSlots($element, $slotValues);
        }

        return $resolved;
    }

    /**
     * Возвращает TOML-экранированное содержимое файла --append-system-prompt <path>
     * из runnerArgs или null, если пара отсутствует/пуста.
     *
     * developer_instructions принимает текст, поэтому файл читается здесь.
     *
     * @param AgentRunRequestVo $request
     */
    private function resolveEscapedAppendValue(AgentRunRequestVo $request): ?string
    {
        $appendContent = $this->extractAppendFromRunnerArgs($request->getRunnerArgs());

        return $appendContent !== '' ? $this->escapeTomlString($appendContent) : null;
    }

    /**
     * Однопроходно заменяет вхождения слотов в строке авторского элемента.
     *
     * На каждой итерации ищется ближайшее вхождение любого слота с доступным
     * значением; найденное вхождение заменяется ровно один раз, скан продолжается
     * ПОСЛЕ него в исходной строке — подставленные значения не пересканируются
     * (структурный инвариант: строка скана не содержит подстановок). Слот без
     * резолвнутого значения (null в таблице) пропускается — литерал остаётся.
     *
     * @param string $element строка авторского элемента argv
     * @param array<string, string|null> $slotValues слот → значение (null — не резолвится)
     */
    private function replaceScannedSlots(string $element, array $slotValues): string
    {
        $result = '';
        $offset = 0;
        $length = strlen($element);

        while ($offset < $length) {
            $nextSlot = null;
            $nextValue = null;
            $nextPosition = null;
            foreach ($slotValues as $slot => $value) {
                if ($value === null) {
                    continue;
                }
                $position = strpos($element, $slot, $offset);
                if ($position !== false && ($nextPosition === null || $position < $nextPosition)) {
                    $nextSlot = $slot;
                    $nextValue = $value;
                    $nextPosition = $position;
                }
            }

            if ($nextSlot === null || $nextValue === null || $nextPosition === null) {
                $result .= substr($element, $offset);
                break;
            }

            $result .= substr($element, $offset, $nextPosition - $offset) . $nextValue;
            $offset = $nextPosition + strlen($nextSlot);
        }

        return $result;
    }

    /**
     * Подсчитывает вхождения слота @user-prompt в авторском профиле команды.
     *
     * Скан — по АВТОРСКОМУ профилю роли ($request->getCommand()), ДО любых
     * подстановок (правило roles.md: скан слотов — по авторскому профилю;
     * подстановки не пересканируются): инъецированное содержимое роли
     * (@append-system-prompt → TOML-контент) прозрачно для скана — литерал
     * @user-prompt в тексте ролевого промпта не считается вхождением.
     * Подсчёт — substring-семантика, едина с PiAgentRunnerService::
     * resolveUserPromptSlot и watch-subagent.sh: вхождения считаются внутри
     * элементов (встроенная форма `--prompt=@user-prompt` тоже считается).
     *
     * Повторное вхождение (в разных элементах или дважды в одном) — fail-fast
     * (InvalidArgumentException): промпт был бы продублирован. Отсутствие слота —
     * 0: промпт добавляет вызывающая сторона последним позиционным аргументом
     * после всех дополнений (историческое поведение, см. buildCommand).
     *
     * @param list<string> $authorCommand авторский профиль роли
     *
     * @return int число вхождений слота (0 или 1)
     */
    private function countUserPromptSlotOccurrences(array $authorCommand): int
    {
        $occurrences = 0;
        foreach ($authorCommand as $element) {
            $occurrences += substr_count($element, self::USER_PROMPT_SLOT);
        }

        if ($occurrences > 1) {
            throw new InvalidArgumentException(sprintf(
                'AgentRunRequestVo::$command must contain the %s slot at most once, got %d occurrences.',
                self::USER_PROMPT_SLOT,
                $occurrences,
            ));
        }

        return $occurrences;
    }

    /**
     * Экранирует строку для TOML basic string (double-quoted).
     *
     * TOML basic string: `"..."`
     * Спецсимволы: `\` → `\\`, `"` → `\"`, перенос строки → `\n`,
     * табуляция → `\t`, возврат каретки → `\r`.
     */
    private function escapeTomlString(string $value): string
    {
        $escaped = str_replace('\\', '\\\\', $value);
        $escaped = str_replace('"', '\\"', $escaped);
        $escaped = str_replace("\n", '\\n', $escaped);
        $escaped = str_replace("\t", '\\t', $escaped);
        $escaped = str_replace("\r", '\\r', $escaped);

        return $escaped;
    }

    /**
     * Извлекает содержимое файла --append-system-prompt <path> из runnerArgs.
     *
     * developer_instructions принимает текст, поэтому файл читается здесь.
     *
     * @param list<string> $runnerArgs
     *
     * @return string содержимое файла или пустая строка
     */
    private function extractAppendFromRunnerArgs(array $runnerArgs): string
    {
        for ($i = 0, $count = count($runnerArgs); $i < $count - 1; $i++) {
            if ($runnerArgs[$i] === '--append-system-prompt') {
                return $this->readFileOrValue($runnerArgs[$i + 1]);
            }
        }

        return '';
    }

    /**
     * Возвращает runnerArgs без --system-prompt / --append-system-prompt и их значений.
     *
     * @param list<string> $runnerArgs
     *
     * @return list<string>
     */
    private function getFilteredRunnerArgs(array $runnerArgs): array
    {
        $filtered = [];
        $skip = false;

        foreach ($runnerArgs as $arg) {
            if ($arg === '--append-system-prompt') {
                $skip = true;
                continue;
            }
            if ($skip) {
                $skip = false;
                continue;
            }
            $filtered[] = $arg;
        }

        return $filtered;
    }

    /**
     * Читает содержимое файла по пути или возвращает значение как есть.
     *
     * Если путь указывает на существующий файл — читает его.
     * Иначе — возвращает исходное значение (текст).
     */
    private function readFileOrValue(string $value): string
    {
        if (file_exists($value) && is_file($value)) {
            $content = file_get_contents($value);

            return $content !== false ? trim($content) : $value;
        }

        return $value;
    }
}
