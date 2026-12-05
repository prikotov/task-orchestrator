<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Codex;

use InvalidArgumentException;
use Override;
use Symfony\Component\Process\Process;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Enum\CommandProfileSlotEnum;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Enum\SlotResolvePolicyEnum;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Service\CodexAgentRunnerServiceInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentResultVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AgentRunRequestVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\AppendPromptSlotValueVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\CommandProfileSlotValuesVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\CommandProfileVo;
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
 * Слот-контракт — дом модуля AgentRunner (CommandProfileVo); раннер использует
 * свой Domain напрямую с ЯВНОЙ soft-политикой
 * ({@see SlotResolvePolicyEnum::softPreservingLiterals}): слот без резолвнутого
 * значения (@system-prompt при отсутствии файла, @append-system-prompt
 * при отсутствии runnerArgs) остаётся литералом — предсуществующее поведение
 * codex-раннера. Осознанное отступление от правила fail-fast «литерал слота
 * не уходит в CLI» зафиксировано с утверждением тимлида (задача
 * TASK-techdebt-slot-contract-component, §9.2, решение владельца 2026-12-03);
 * guard-инвариант единственного @user-prompt выполняется в обеих политиках.
 * Здесь — runner-специфика: значение слота @append-system-prompt — СОДЕРЖИМОЕ
 * файла, TOML-экранированное (AppendPromptSlotValueVo::createTomlEscapedContent):
 * CLI принимает только текст, поэтому codex-раннер подставляет содержимое,
 * а не путь — path-семантика pi-раннера и watch-subagent.sh неприменима.
 * @user-prompt опционален: без него промпт добавляется последним позиционным
 * аргументом (историческое поведение, совместимость с профилями без слота);
 * состав финального промпта — ответственность потребителя.
 *
 * Поддержка HTTPS-прокси через HttpsProxyBridge:
 * Если CODEX_HTTP_PROXY содержит https:// схему, автоматически запускается
 * локальный HTTP-прокси-мост, пересылающий CONNECT-запросы через TLS.
 */
final readonly class CodexAgentRunnerService implements CodexAgentRunnerServiceInterface
{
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
     * Слоты резолвятся по скану АВТОРСКОГО профиля
     * ({@see CommandProfileVo::resolveSlots()} с явной soft-политикой): скан
     * слотов — до любых подстановок, подстановки не пересканируются (правило
     * roles.md, единое для всех потребителей) — инъецированный TOML-контент
     * роли и подставленный промпт физически не могут быть затронуты сканом.
     * - @system-prompt → путь к файлу (codex читает сам через model_instructions_file)
     * - @append-system-prompt → содержимое файла с TOML-экранированием
     * - @user-prompt → финальный промпт; без слота — историческое поведение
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

        // Слот-контракт (CommandProfileVo): guard-инвариант единственного
        // @user-prompt — внутри resolveSlots в обеих политиках; мягкая семантика
        // codex-раннера (слот без резолвнутого значения остаётся литералом) —
        // явная soft-политика (осознанное отступление, §9.2 задачи).
        $userPrompt = $this->processLifecycle->buildUserPrompt($request);
        $profile = new CommandProfileVo($command);
        $command = $profile->resolveSlots(
            new CommandProfileSlotValuesVo(
                systemPrompt: $this->processLifecycle->resolveSystemPromptPath($request),
                appendSystemPrompt: $this->resolveEscapedAppendValue($request),
                userPrompt: $userPrompt,
            ),
            SlotResolvePolicyEnum::softPreservingLiterals,
        );

        // Добавить runnerArgs без --system-prompt / --append-system-prompt
        foreach ($this->getFilteredRunnerArgs($request->getRunnerArgs()) as $arg) {
            $command[] = $arg;
        }

        if (!$profile->containsSlot(CommandProfileSlotEnum::userPrompt)) {
            // Без слота — историческое поведение: промпт последним позиционным
            // аргументом после всех дополнений (совместимость с профилями без слота).
            $command[] = $userPrompt;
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
     * Возвращает TOML-экранированное содержимое файла --append-system-prompt <path>
     * из runnerArgs или null, если пара отсутствует/пуста.
     *
     * developer_instructions принимает текст, поэтому файл читается здесь;
     * экранирование — единая реализация компонента
     * (AppendPromptSlotValueVo::createTomlEscapedContent).
     *
     * @param AgentRunRequestVo $request
     */
    private function resolveEscapedAppendValue(AgentRunRequestVo $request): ?string
    {
        $appendContent = $this->extractAppendFromRunnerArgs($request->getRunnerArgs());

        return $appendContent !== ''
            ? AppendPromptSlotValueVo::createTomlEscapedContent($appendContent)->getValue()
            : null;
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
