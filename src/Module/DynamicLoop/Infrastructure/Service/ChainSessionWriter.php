<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Service;

use DateTimeImmutable;
use TaskOrchestrator\Common\Exception\InfrastructureExceptionInterface;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\DynamicLoopBudgetVo;
use TaskOrchestrator\Common\Module\DynamicLoop\Domain\ValueObject\DynamicLoopSessionStateVo;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception\InvalidSessionDataException;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception\NoActiveSessionException;
use TaskOrchestrator\Common\Module\DynamicLoop\Infrastructure\Exception\SessionNotFoundException;

/**
 * Запись событий сессии оркестрации.
 *
 * Владеет mutable state текущей сессии. Делегирует файловые операции
 * в ChainSessionFileStorage, форматирование бюджета — в ChainSessionBudgetFormatter.
 *
 * Инвариант чистого старта: startSession() сбрасывает накопленное состояние
 * прежней сессии (roundFiles, invocation, budget, resumedState) — жизненный
 * цикл экземпляра не зависит от порядка вызовов startSession()/resumeSession().
 * Инвариант закреплён ChainSessionWriterStateResetTest.
 *
 * sessionStartedAt выставляется только в паре с complexity — в startSession()
 * и resumeSession(); поэтому complexity — маркер активной сессии, а само поле
 * не может остаться null при активной сессии. Инвариант чистого старта
 * распространяется и на время: после resume новая сессия (startSession())
 * начинает со своим started_at и не наследует восстановленное значение.
 */
final class ChainSessionWriter
{
    private const string TIMESTAMP_FORMAT = 'Y-m-d\TH:i:sP';

    private ?string $currentSessionDir = null;
    private string $chainName = '';
    private string $topic = '';
    private string $facilitator = '';
    /** @var list<string> */
    private array $participants = [];
    private int $maxRounds = 0;
    /** @var array<int, array{system: string, user: string, role: string, is_facilitator: bool, round: int, duration: float, input_tokens: int, output_tokens: int, cost: float, model: string|null, provider: string|null, thinking: string|null, cache_read_tokens: int, cache_write_tokens: int, response?: string, error?: string, error_message?: string, invocation?: string}> */
    private array $roundFiles = [];
    /** @var array<string, mixed> */
    private array $invocation = [];
    private ?DynamicLoopBudgetVo $budget = null;
    private ?int $complexity = null;
    /** Время старта сессии для started_at (формат TIMESTAMP_FORMAT); null — активной сессии нет. */
    private ?string $sessionStartedAt = null;
    private ?DynamicLoopSessionStateVo $resumedState = null;

    public function __construct(
        private readonly ChainSessionFileStorage $storage,
        private readonly ChainSessionBudgetFormatter $budgetFormatter,
        private readonly string $chainsSessionDir,
        private readonly string $basePath,
    ) {}

    /**
     * Начинает новую сессию в каталоге, имя которого формируется по текущему
     * времени с точностью до секунды (Y-m-d_H-i-s): два старта в одну секунду
     * дают один каталог — файлы прежней сессии в этом окне перезаписываются.
     *
     * Новая сессия начинается с чистого состояния: независимо от истории
     * экземпляра (в том числе resume → startSession) накопленные поля
     * прежней сессии не наследуются. Инвариант закреплён тестом:
     * удаление любого сброса ниже роняет ChainSessionWriterStateResetTest.
     *
     * started_at в session.json фиксируется здесь один раз и сохраняется
     * при всех последующих перезаписях файла (logInvocation(), setBudget(),
     * updateSessionState(), completeSession(), interruptSession());
     * updated_at продолжает обновляться при каждой записи.
     *
     * @param list<string> $participants
     *
     * @throws InfrastructureExceptionInterface при отказе файловой операции
     */
    public function startSession(string $chainName, string $topic, string $facilitator, array $participants, int $maxRounds, int $complexity): string
    {
        $this->roundFiles = [];
        $this->invocation = [];
        $this->budget = null;
        $this->resumedState = null;
        $this->chainName = $chainName;
        $this->topic = $topic;
        $this->facilitator = $facilitator;
        $this->participants = $participants;
        $this->maxRounds = $maxRounds;
        $this->complexity = $complexity;
        $now = new DateTimeImmutable('now');
        $this->sessionStartedAt = $now->format(self::TIMESTAMP_FORMAT);
        $dirName = $now->format('Y-m-d_H-i-s');
        $sessionDir = sprintf('%s/%s/%s', $this->chainsSessionDir, $chainName, $dirName);
        $this->storage->createDirectory($sessionDir);
        $real = realpath($sessionDir);
        $this->currentSessionDir = $real !== false ? $real : $sessionDir;
        $this->storage->writeFile($this->currentSessionDir . '/topic.md', $topic);
        $this->writeContextFile('discussion_history.md', '');
        $this->writeContextFile('facilitator_journal.md', '');
        $this->writeSessionJson('in_progress', 0);

        return $sessionDir;
    }

    /**
     * Записывает один шаг сессии (round).
     *
     * Модельные поля и кэш-токены попадают в session.json; null/0 — отсутствие
     * данных (раннер их не сообщил), при resume старых сессий читаются как «н/д».
     *
     * @throws InfrastructureExceptionInterface при отказе файловой операции
     */
    public function logRound(
        int $step,
        int $round,
        string $role,
        bool $isFacilitator,
        string $systemPrompt,
        string $userPrompt,
        string $response,
        float $duration,
        int $inputTokens,
        int $outputTokens,
        float $cost,
        ?string $invocation = null,
        bool $isError = false,
        ?string $errorMessage = null,
        ?string $model = null,
        ?string $provider = null,
        ?string $thinking = null,
        int $cacheReadTokens = 0,
        int $cacheWriteTokens = 0,
    ): void {
        $this->assertActiveSession();
        $dir = $this->currentSessionDir;
        $baseName = $this->storage->buildStepBaseName($step, $round, $role);
        $systemFile = $baseName . '_1_system.md';
        if (!file_exists($dir . '/' . $systemFile)) {
            $this->storage->writeFile($dir . '/' . $systemFile, $systemPrompt);
        }
        $this->storage->writeFile($dir . '/' . $baseName . '_3_user.md', $userPrompt);

        $roundData = [
            'system' => $systemFile, 'user' => $baseName . '_3_user.md',
            'role' => $role,
            'is_facilitator' => $isFacilitator, 'round' => $round,
            'duration' => round($duration, 1), 'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens, 'cost' => round($cost, 4),
            'model' => $model, 'provider' => $provider, 'thinking' => $thinking,
            'cache_read_tokens' => $cacheReadTokens,
            'cache_write_tokens' => $cacheWriteTokens,
        ];
        $artifactName = $baseName . ($isError ? '_4_error.md' : '_4_response.md');
        $artifactContent = $isError ? ($errorMessage ?? 'Agent returned an error.') : $response;
        $this->storage->writeFile($dir . '/' . $artifactName, $artifactContent);

        if ($isError) {
            $roundData['error'] = $artifactName;
            $roundData['error_message'] = $errorMessage ?? '';
        }
        if (!$isError) {
            $roundData['response'] = $artifactName;
        }
        if ($invocation !== null) {
            $roundData['invocation'] = $invocation;
        }
        $this->roundFiles[$step] = $roundData;
    }

    /**
     * Завершает активную сессию (session.json → completed, result.md).
     *
     * @throws InfrastructureExceptionInterface при отказе файловой операции
     */
    public function completeSession(?string $synthesis, float $totalTime, int $totalInputTokens, int $totalOutputTokens, float $totalCost, int $totalSteps, string $reason = 'facilitator_done'): void
    {
        $this->assertActiveSession();
        $this->writeSessionJson('completed', $totalSteps, $reason);
        $now = (new DateTimeImmutable('now'))->format(self::TIMESTAMP_FORMAT);
        $this->storage->writeFile($this->currentSessionDir . '/result.md', sprintf(
            "# %s: %s\n\n## Synthesis\n%s\n\n## Metrics\n- Total rounds: %d\n- Total time: %.1fs\n- Total tokens: %d / %d\n- Total cost: \$%.4f\n- Completed at: %s\n",
            ucfirst($this->chainName), $this->topic, $synthesis ?? '(no synthesis)',
            $totalSteps, $totalTime, $totalInputTokens, $totalOutputTokens, $totalCost, $now,
        ));
    }

    /**
     * Сохраняет бюджет сессии в session.json (если сессия активна).
     *
     * @throws InfrastructureExceptionInterface при отказе файловой операции
     */
    public function setBudget(?DynamicLoopBudgetVo $budget): void
    {
        $this->budget = $budget;
        if ($this->currentSessionDir !== null) {
            $this->writeSessionJson('in_progress', 0);
        }
    }

    /**
     * Помечает сессию прерванной (session.json → interrupted, result.md).
     *
     * Без активной сессии — no-op (возврат без записи).
     *
     * @throws InfrastructureExceptionInterface при отказе файловой операции
     */
    public function interruptSession(string $reason = ''): void
    {
        if ($this->currentSessionDir === null) {
            return;
        }
        $this->writeSessionJson('interrupted', 0, $reason);
        $now = (new DateTimeImmutable('now'))->format(self::TIMESTAMP_FORMAT);
        $budgetInfo = ($reason === 'budget_exceeded' && $this->budget !== null) ? sprintf(
            "\n- Budget limit: %s\n- Max cost per step: %s%s",
            $this->budgetFormatter->formatBudgetValue($this->budget->getMaxCostTotal()),
            $this->budgetFormatter->formatBudgetValue($this->budget->getMaxCostPerStep()),
            $this->budgetFormatter->formatPerRoleBudgetInfo($this->budget),
        ) : '';
        $this->storage->writeFile($this->currentSessionDir . '/result.md', sprintf(
            "# %s: %s\n\n## Interrupted\n- Reason: %s%s\n- Interrupted at: %s\n",
            ucfirst($this->chainName), $this->topic,
            $reason !== '' ? $reason : 'unknown', $budgetInfo, $now,
        ));
    }

    /**
     * Возобновляет сессию из каталога с session.json.
     *
     * Верхнеуровневое invocation восстанавливается из файла: до ближайшего
     * logInvocation() повторные записи session.json (setBudget(),
     * updateSessionState()) сохраняют прежнее значение, а не стирают его.
     * Отсутствие ключа (старые сессии) даёт пустой список; не-массивное
     * значение (повреждённый файл) нормализуется в пустой список — согласовано
     * с опциональными полями rounds[i]. Семантика значения — latest-wins
     * (см. logInvocation()).
     *
     * Нормализация строковых полей rounds[i]: для опциональных response/error/
     * error_message отсутствие ключа, пустая строка и значение не строкового
     * типа эквивалентны «нет значения» — при разборе такой ключ отбрасывается,
     * последующая перезапись session.json его не восстанавливает. Информация
     * не теряется: поля опциональны (формы response?: string, error?: string,
     * error_message?: string), файлы артефактов в каталоге сессии сохраняются.
     * Обязательные system/user/role приводятся к объявленной форме string:
     * не-строка (включая null) эквивалентна отсутствию ключа — fallback ''.
     *
     * started_at восстанавливается из session.json: последующие перезаписи
     * файла сохраняют исходное время старта. Валидным считается значение —
     * непустая строка, разбираемая в формате TIMESTAMP_FORMAT; иное (ключ
     * отсутствует, значение не строкового типа, пустая или неразбираемая
     * строка) даёт документированный fallback — текущее время; resume при
     * этом не падает.
     *
     * @throws InfrastructureExceptionInterface если каталог не найден,
     *         session.json повреждён или отказала файловая операция
     */
    public function resumeSession(string $sessionDir): void
    {
        if (!is_dir($sessionDir)) {
            throw new SessionNotFoundException($sessionDir);
        }
        $real = realpath($sessionDir);
        $this->currentSessionDir = $real !== false ? $real : $sessionDir;
        $data = json_decode($this->storage->readFile($this->currentSessionDir . '/session.json'), true);
        if ($data === null) {
            throw new InvalidSessionDataException(sprintf('Invalid session.json in %s', $sessionDir));
        }
        $this->chainName = $data['chain'] ?? '';
        $this->facilitator = $data['facilitator'] ?? '';
        $this->participants = array_values($data['participants'] ?? []);
        $this->maxRounds = $data['max_rounds'] ?? 0;
        $startedAt = $data['started_at'] ?? null;
        $this->sessionStartedAt = is_string($startedAt)
            && $startedAt !== ''
            && DateTimeImmutable::createFromFormat(self::TIMESTAMP_FORMAT, $startedAt) !== false
            ? $startedAt
            : (new DateTimeImmutable('now'))->format(self::TIMESTAMP_FORMAT);
        $this->roundFiles = $this->parseRoundFiles($data['rounds'] ?? []);
        /** @var array<string, mixed> $invocation invocation пишется только из buildInvocation() — ключи строковые */
        $invocation = is_array($data['invocation'] ?? null) ? $data['invocation'] : [];
        $this->invocation = $invocation;
        $this->topic = $this->readSessionFile($sessionDir, $data['topic_file'] ?? '');
        $this->budget = isset($data['budget']) && is_array($data['budget']) ? DynamicLoopBudgetVo::createFromArray($data['budget']) : null;
        $complexity = $data['complexity'] ?? null;
        if (!is_int($complexity) || $complexity < 0 || $complexity > 5) {
            throw new InvalidSessionDataException(sprintf(
                'Invalid complexity value in session.json of %s: expected integer 0-5 (C0-C5).',
                $sessionDir,
            ));
        }
        $this->complexity = $complexity;
        $this->resumedState = new DynamicLoopSessionStateVo(
            topic: $this->topic, facilitator: $this->facilitator,
            participants: $this->participants, maxRounds: $this->maxRounds,
            completedRounds: $data['completed_rounds'] ?? 0,
            discussionHistory: $this->readSessionFile($sessionDir, $data['discussion_history_file'] ?? ''),
            facilitatorJournal: $this->readSessionFile($sessionDir, $data['facilitator_journal_file'] ?? ''),
            complexity: $this->complexity,
        );
    }

    /**
     * Записывает context-файл активной сессии.
     *
     * @throws InfrastructureExceptionInterface если сессия не активна или отказала файловая операция
     */
    public function writeContextFile(string $name, string $content): string
    {
        $this->assertActiveSession();
        $this->storage->writeFile($this->currentSessionDir . '/' . $name, $content);

        return $this->currentSessionDir . '/' . $name;
    }

    /**
     * Записывает prompt-файл шага активной сессии.
     *
     * @throws InfrastructureExceptionInterface если сессия не активна или отказала файловая операция
     */
    public function writePromptFile(int $step, int $round, string $role, string $content, string $suffix): string
    {
        $this->assertActiveSession();
        $fileName = $this->storage->buildStepBaseName($step, $round, $role) . $suffix;
        $this->storage->writeFile($this->currentSessionDir . '/' . $fileName, $content);

        return $this->currentSessionDir . '/' . $fileName;
    }

    /**
     * Запоминает invocation текущего запуска и перезаписывает session.json.
     *
     * Семантика latest-wins: верхнеуровневое invocation всегда соответствует
     * последнему вызову; значение исходного запуска при resume не сохраняется
     * (вызывающий слой помечает resume ключом resumed_from). resumeSession()
     * восстанавливает записанное значение лишь до ближайшего logInvocation().
     *
     * @param array<string, mixed> $invocation
     *
     * @throws InfrastructureExceptionInterface при отказе файловой операции
     */
    public function logInvocation(array $invocation): void
    {
        $this->invocation = $invocation;
        if ($this->currentSessionDir !== null) {
            $this->writeSessionJson('in_progress', 0);
        }
    }

    /**
     * Обновляет счётчик завершённых шагов в session.json (если сессия активна).
     *
     * @throws InfrastructureExceptionInterface при отказе файловой операции
     */
    public function updateSessionState(int $completedRounds): void
    {
        if ($this->currentSessionDir !== null) {
            $this->writeSessionJson('in_progress', $completedRounds);
        }
    }

    public function getCurrentSessionDir(): ?string { return $this->currentSessionDir; }

    /**
     * @return array<int, array{system: string, user: string, role: string, is_facilitator: bool, round: int, duration: float, input_tokens: int, output_tokens: int, cost: float, model: string|null, provider: string|null, thinking: string|null, cache_read_tokens: int, cache_write_tokens: int, response?: string, error?: string, error_message?: string, invocation?: string}>
     */
    public function getRoundFiles(): array { return $this->roundFiles; }

    public function getBasePath(): string { return $this->basePath; }

    public function getResumedState(): ?DynamicLoopSessionStateVo { return $this->resumedState; }

    // --- Internal ---

    private function assertActiveSession(): void
    {
        if ($this->currentSessionDir === null) {
            throw new NoActiveSessionException();
        }
    }

    /**
     * Парсит rounds[] из session.json.
     *
     * Модельные поля и кэш-токены опциональны: старые сессии (до появления полей)
     * читаются без ошибок — отсутствие данных даёт null/0 и «н/д» в отчёте.
     * Опциональные строковые поля response/error/error_message нормализуются
     * к «нет значения»: пустая строка ('' ≡ «нет артефакта»/«нет сообщения»)
     * и значения не строкового типа (вне контракта форм response?: string,
     * error?: string, error_message?: string) отбрасываются как отсутствие
     * ключа — последующая перезапись session.json их не восстанавливает
     * (см. resumeSession()). Обязательные строковые поля system/user/role
     * приводятся к объявленной форме string: не-строка (включая null)
     * эквивалентна отсутствию ключа — fallback ''.
     *
     * Форма записи канонизирована в DynamicLoopSessionReaderInterface::getRoundFiles();
     * все копии формы объявляются байт-в-байт — при изменении формы правятся все объявления.
     *
     * @param list<array<string, mixed>> $roundsData
     *
     * @return array<int, array{system: string, user: string, role: string, is_facilitator: bool, round: int, duration: float, input_tokens: int, output_tokens: int, cost: float, model: string|null, provider: string|null, thinking: string|null, cache_read_tokens: int, cache_write_tokens: int, response?: string, error?: string, error_message?: string, invocation?: string}>
     */
    private function parseRoundFiles(array $roundsData): array
    {
        $result = [];
        foreach ($roundsData as $rd) {
            $step = (int) ($rd['step'] ?? 0);
            $systemPromptFile = $rd['system_prompt_file'] ?? null;
            $userPromptFile = $rd['user_prompt_file'] ?? null;
            $role = $rd['role'] ?? null;
            $roundFile = [
                'system' => is_string($systemPromptFile) ? $systemPromptFile : '',
                'user' => is_string($userPromptFile) ? $userPromptFile : '',
                'role' => is_string($role) ? $role : '',
                'is_facilitator' => $rd['is_facilitator'] ?? false, 'round' => (int) ($rd['round'] ?? 0),
                'duration' => (float) ($rd['duration'] ?? 0), 'input_tokens' => (int) ($rd['input_tokens'] ?? 0),
                'output_tokens' => (int) ($rd['output_tokens'] ?? 0), 'cost' => (float) ($rd['cost'] ?? 0),
                'model' => isset($rd['model']) && is_string($rd['model']) ? $rd['model'] : null,
                'provider' => isset($rd['provider']) && is_string($rd['provider']) ? $rd['provider'] : null,
                'thinking' => isset($rd['thinking']) && is_string($rd['thinking']) ? $rd['thinking'] : null,
                'cache_read_tokens' => (int) ($rd['cache_read_tokens'] ?? 0),
                'cache_write_tokens' => (int) ($rd['cache_write_tokens'] ?? 0),
            ];
            if (isset($rd['response_file']) && is_string($rd['response_file']) && $rd['response_file'] !== '') {
                $roundFile['response'] = $rd['response_file'];
            }
            if (isset($rd['error_file']) && is_string($rd['error_file']) && $rd['error_file'] !== '') {
                $roundFile['error'] = $rd['error_file'];
            }
            if (isset($rd['error_message']) && is_string($rd['error_message']) && $rd['error_message'] !== '') {
                $roundFile['error_message'] = $rd['error_message'];
            }
            if (isset($rd['invocation']) && is_string($rd['invocation'])) {
                $roundFile['invocation'] = $rd['invocation'];
            }
            $result[$step] = $roundFile;
        }

        return $result;
    }

    private function readSessionFile(string $sessionDir, string $key): string
    {
        $resolved = $this->storage->resolvePath($sessionDir, $key);
        if ($resolved === '' || !file_exists($resolved)) {
            return '';
        }

        return $this->storage->readFile($resolved);
    }

    /**
     * Перезаписывает session.json целиком по белому списку канонической формы.
     *
     * Ключи, отсутствующие в каноне записи раунда и в верхнеуровневой структуре
     * (например, добавленные более новой версией программы), при перезаписи
     * отбрасываются: session.json — внутреннее хранилище текущей версии
     * программы, а не сквозной формат обмена. Обратная совместимость
     * обеспечивается только в направлении чтения старых сессий
     * (parseRoundFiles(): опциональные поля старых записей). Форма
     * канонизирована в DynamicLoopSessionReaderInterface::getRoundFiles();
     * при расширении формы правятся и белый список здесь, и разбор
     * в parseRoundFiles() — телевой roundtrip сторожит
     * ChainSessionWriterRoundTripAllFieldsTest.
     *
     * started_at берётся из состояния экземпляра (фиксируется startSession(),
     * восстанавливается resumeSession()) и потому не меняется при перезаписях;
     * updated_at — время текущей записи.
     *
     * Гейт активной сессии — complexity: маркер выставляется в паре с
     * sessionStartedAt (инвариант класса, см. class docblock). Проверка
     * sessionStartedAt ниже защищает этот инвариант при будущих правках и
     * сужает тип до строки — иначе started_at мог бы записаться как null.
     */
    private function writeSessionJson(string $status, int $completedSteps, string $reason = ''): void
    {
        if ($this->complexity === null) {
            throw new NoActiveSessionException();
        }
        /** Защита инварианта пары (см. docblock выше). */
        $startedAt = $this->sessionStartedAt ?? throw new NoActiveSessionException();

        $now = (new DateTimeImmutable('now'))->format(self::TIMESTAMP_FORMAT);
        $rounds = [];
        foreach ($this->roundFiles as $step => $files) {
            $entry = [
                'step' => $step, 'round' => $files['round'], 'role' => $files['role'],
                'is_facilitator' => $files['is_facilitator'], 'system_prompt_file' => $files['system'],
                'user_prompt_file' => $files['user'],
                'duration' => $files['duration'], 'input_tokens' => $files['input_tokens'],
                'output_tokens' => $files['output_tokens'], 'cost' => $files['cost'],
                'model' => $files['model'], 'provider' => $files['provider'],
                'thinking' => $files['thinking'],
                'cache_read_tokens' => $files['cache_read_tokens'],
                'cache_write_tokens' => $files['cache_write_tokens'],
            ];
            if (isset($files['response'])) {
                $entry['response_file'] = $files['response'];
            }
            if (isset($files['error'])) {
                $entry['error_file'] = $files['error'];
            }
            if (isset($files['error_message'])) {
                $entry['error_message'] = $files['error_message'];
            }
            if (isset($files['invocation'])) {
                $entry['invocation'] = $files['invocation'];
            }
            $rounds[] = $entry;
        }
        $data = [
            'chain' => $this->chainName, 'topic_file' => 'topic.md',
            'facilitator' => $this->facilitator, 'participants' => $this->participants,
            'max_rounds' => $this->maxRounds, 'complexity' => $this->complexity,
            'completed_steps' => $completedSteps,
            'completed_rounds' => $this->calculateCompletedRounds(),
            'discussion_history_file' => 'discussion_history.md',
            'facilitator_journal_file' => 'facilitator_journal.md',
            'rounds' => $rounds, 'invocation' => $this->invocation,
            'budget' => $this->budget !== null ? $this->budgetFormatter->buildBudgetData($this->budget) : null,
            'status' => $status, 'completion_reason' => $reason !== '' ? $reason : null,
            'started_at' => $startedAt, 'updated_at' => $now,
        ];
        $this->storage->writeFile(
            $this->currentSessionDir . '/session.json',
            (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        );
    }

    private function calculateCompletedRounds(): int
    {
        $maxRound = 0;
        foreach ($this->roundFiles as $files) {
            $maxRound = max($maxRound, $files['round']);
        }

        return $maxRound;
    }
}
