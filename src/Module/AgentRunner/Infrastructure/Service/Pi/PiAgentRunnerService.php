<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Pi;

use InvalidArgumentException;
use Override;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Process;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Enum\CommandProfileSlotEnum;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Service\PiAgentRunnerServiceInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentResultVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentRunRequestVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AppendPromptSlotValueVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\CommandProfileSlotValuesVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\CommandProfileVo;
use TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Lifecycle\RunAgentProcessLifecycleServiceInterface;

/**
 * Реализация AgentRunnerInterface для pi CLI.
 *
 * Запускает pi через Symfony Process.
 * Команда роли (AgentRunRequestVo::$command) обязательна и исполняется как базовая:
 * пустой профиль — fail-fast InvalidArgumentException (паритет с bash-контрактом
 * «профиль — единственный источник истины»).
 * Пути к файлам промптов (--system-prompt, --append-system-prompt) передаются
 * как абсолютные пути — Pi читает файлы самостоятельно через existsSync-эвристику.
 * Значения с префиксом @ разрешаются как пути к файлам (содержимое подставляется inline).
 *
 * Слот-контракт командных профилей — дом модуля AgentRunner (CommandProfileVo,
 * docs/guide/roles.md); раннер использует свой Domain напрямую. Политика —
 * строго strict ({@see SlotResolvePolicyEnum::strict}): guard-инварианты
 * (повтор @user-prompt по вхождениям, слот без резолвнутого значения — литерал
 * не уходит в CLI) выполняются внутри сценария buildResolvePlan до сборки.
 * Здесь — runner-специфика: значение слота @append-system-prompt — ПУТЬ к файлу
 * через path-стратегию AppendPromptSlotValueVo (pi читает файл сам); слот
 * @user-prompt опционален — без него промпт добавляется последним позиционным
 * аргументом; подавление пары --system-prompt/--append-system-prompt из запроса
 * при слоте в профиле; файловый I/O по плану резолва («@файл → содержимое»
 * только для внешних элементов — по АВТОРСКОЙ команде, до подстановок:
 * подставленный промпт может начинаться с '@' (previousContext вида
 * "@notes.txt") — @file-резолв его не пересканирует). Слот @user-prompt
 * поддержан обоими PHP-раннерами (pi и codex); состав финального промпта —
 * ответственность потребителя.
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
     * Команда собирается по АВТОРСКОМУ профилю в один проход: компонент
     * ({@see CommandProfileVo::buildResolvePlan()}) возвращает типизированный
     * план (слот-элементы уже подставлены по скану авторского профиля — скан
     * до любых подстановок, подстановки не пересканируются — правило roles.md,
     * единое для всех потребителей; внешние элементы несут авторскую строку),
     * файловый резолв «@файл → содержимое» и сборка argv — здесь (Infrastructure).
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

        // Контракт командных профилей (паритет с watch-subagent.sh): пустой
        // профиль роли — fail-fast, а не тихий runner-default.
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

        // Слот-контракт (CommandProfileVo): guard-инварианты strict-политики
        // (повтор @user-prompt по вхождениям, слот без резолвнутого значения) —
        // внутри buildResolvePlan, до сборки команды.
        $profile = new CommandProfileVo($command);
        $hasSystemPromptSlot = $profile->containsSlot(CommandProfileSlotEnum::systemPrompt);
        $hasUserPromptSlot = $profile->containsSlot(CommandProfileSlotEnum::userPrompt);
        // Слот append-промпта фиксируется до резолва: если он есть в профиле,
        // пара из runnerArgs не нужна (иначе флаг/значение дублировались бы).
        $hasAppendPromptSlot = $profile->containsSlot(CommandProfileSlotEnum::appendSystemPrompt);

        // Значения слотов: @system-prompt/@append-system-prompt → пути к файлам
        // (pi читает файлы сам), @user-prompt → финальный промпт.
        $slotValues = new CommandProfileSlotValuesVo(
            systemPrompt: $this->processLifecycle->resolveSystemPromptPath($request),
            appendSystemPrompt: $this->extractAppendPromptPath($request->getRunnerArgs()),
            userPrompt: $this->processLifecycle->buildUserPrompt($request),
        );
        $plan = $profile->buildResolvePlan($slotValues);

        // Сборка argv по плану: слот-элементы — как есть (подстановки уже внутри,
        // не пересканируются), внешние элементы — резолв «@файл → содержимое» по
        // АВТОРСКОЙ строке (I/O в Infrastructure). Подставленное значение слота
        // (промпт с previousContext "@notes.txt", путь, TOML-контент) в @file-резолв
        // не попадает: резолв не зависит от формата значений buildUserPrompt.
        $command = [];
        foreach ($plan->getItems() as $item) {
            $command[] = $item->isSlotElement()
                ? $item->getResolvedElement()
                : $this->resolveFileElement($item->getExternalElement(), $request->getWorkingDir());
        }

        // Доп. аргументы runner'а. Если в профиле есть слот append-промпта (точный
        // элемент или встроенная форма, напр. --append-system-prompt=@append-system-prompt),
        // он уже резолвнут из runnerArgs выше; повторная пара аргументов не нужна.
        $runnerArgs = $request->getRunnerArgs();
        for ($i = 0, $count = count($runnerArgs); $i < $count; ++$i) {
            if ($hasAppendPromptSlot && $runnerArgs[$i] === '--append-system-prompt' && isset($runnerArgs[$i + 1])) {
                ++$i;
                continue;
            }
            $command[] = $runnerArgs[$i];
        }

        // Model: НЕ доставляется из запроса — модель задаёт командный профиль
        // (профиль — единственный источник истины; паритет с
        // CodexAgentRunnerService). request->model — метаданные.

        // Tools — только если не задан в command
        if ($request->getTools() === '' && !in_array('--no-tools', $command, true)) {
            $command[] = '--no-tools';
        } elseif ($request->getTools() !== null && !in_array('--tools', $command, true)) {
            $command[] = '--tools';
            $command[] = $request->getTools();
        }

        // System prompt — только если не задан в command в любой форме: отдельный флаг,
        // встроенное значение (--system-prompt=...) или слот @system-prompt в любой
        // форме встраивания — подавление пары симметрично append-паре, иначе
        // systemPrompt доставлялся бы дважды.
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
        // (поведение по умолчанию, совместимость с профилями без слота;
        // со слотом подстановка уже выполнена по скану авторского профиля).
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
     * встроенная `--mode=json` (equals-форма валидна).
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
     * Извлекает путь к append-system-prompt-файлу из runnerArgs.
     *
     * Путь проходит через path-стратегию AppendPromptSlotValueVo — симметрия
     * с TOML-веткой codex: семантика значения слота фиксируется в одном доме.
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

                if (!file_exists($path) || !is_file($path)) {
                    return null;
                }

                return AppendPromptSlotValueVo::createFilePath($path)->getValue();
            }
        }

        return null;
    }

    /**
     * Резолвит один элемент команды как ссылку «@файл → содержимое».
     *
     * Формат: `@path/to/file.txt` → содержимое файла (trim).
     * Если файл не найден — элемент остаётся как есть.
     *
     * Вызывается только для внешних элементов плана компонента
     * (CommandProfileVo::buildResolvePlan) — по АВТОРСКОЙ команде, до любых
     * подстановок: предикат приоритета слотов — в компоненте, I/O — здесь.
     *
     * @param string|null $workingDir базовая директория для относительных путей
     */
    private function resolveFileElement(string $element, ?string $workingDir): string
    {
        if (!str_starts_with($element, '@')) {
            return $element;
        }

        $path = substr($element, 1);

        if ($workingDir !== null && !str_starts_with($path, '/')) {
            $path = $workingDir . '/' . $path;
        }

        if (file_exists($path)) {
            $content = file_get_contents($path);
            if ($content !== false) {
                return trim($content);
            }
        }

        return $element;
    }
}
