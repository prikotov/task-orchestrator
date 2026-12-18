<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Service\Connectivity;

use Override;
use TaskOrchestrator\Common\Exception\ConfigurationExceptionInterface;
use TaskOrchestrator\Common\Exception\InfrastructureExceptionInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\CommandSlotResolutionFailedException;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Service\Connectivity\CommandSlotResolverInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Service\Connectivity\ConnectivityCommandResolverInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\CommandSlotResolutionVo;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\ConnectivityResolvedCommandVo;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\ConnectivityRoleTargetVo;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Exception\ConnectivityCommandProfileException;
use TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Exception\TempPromptFileException;

/**
 * Собирает production-like argv (массив аргументов) для проверки запуска роли из chains.yaml.
 *
 * Слот-контракт (имена слотов, substring-скан, подстановка, guard-инварианты) —
 * дом модуля AgentRunner; резолв — через порт своего Domain + Integration ACL
 * ({@see CommandSlotResolverInterface} → Application API ResolveSlotsQuery,
 * ADR-011). Здесь — runner-специфика проверки: минимальные prompt-файлы/
 * инструкции вместо слотов (системный промпт → temp-файл с тестовым промптом;
 * append-слот → ветки по runner-семантике — СЫРОЙ тестовый текст для codex
 * (TOML-экранирование внутри модуля AgentRunner) или путь к temp-файлу);
 * финальный промпт → тестовый текст; затем он же добавляется последним
 * позиционным аргументом, если слот финального промпта в команде отсутствует.
 *
 * Повтор слота финального промпта — ошибка (CR-3: guard выполняет компонент
 * модуля AgentRunner; здесь — только оборачивание в
 * ConnectivityCommandProfileException с контекстом роли): реальные потребители
 * (раннеры, watch-subagent.sh) отклоняют дубль до запуска, валидация не должна
 * одобрять профиль, который молча не запустится. Fail-fast — до создания
 * temp-файлов (probe-фаза: карта слотов и guard по команде без значений).
 */
final readonly class ProductionLikeConnectivityCommandResolverService implements ConnectivityCommandResolverInterface
{
    public const string USER_PROMPT = 'Ответь ровно ok без Markdown.';

    private const string SYSTEM_PROMPT = <<<'PROMPT'
You are a connectivity check agent. Reply exactly: ok
PROMPT;

    private const string APPEND_PROMPT = <<<'PROMPT'
Connectivity check only. Answer exactly: ok
PROMPT;

    public function __construct(
        private CommandSlotResolverInterface $slotResolver,
    ) {
    }

    /**
     * Резолвит команду connectivity-пробы для роли: guard слот-контракта,
     * temp-файлы промптов, подстановка значений.
     *
     * @throws ConfigurationExceptionInterface нарушен слот-контракт командного профиля
     * @throws InfrastructureExceptionInterface при отказе файловой операции с temp-файлом
     */
    #[Override]
    public function resolve(ConnectivityRoleTargetVo $target): ConnectivityResolvedCommandVo
    {
        $command = $target->getCommand();
        $runnerName = $this->usesCodexSemantics($command) ? 'codex' : 'pi';

        // Probe-фаза: guard слот-контракта (CR-3) и карта присутствия слотов —
        // fail-fast ДО создания temp-файлов (cleanup не требуется); те же
        // семантики, что у реальных потребителей (повтор по вхождениям).
        $probe = $this->resolveWithRoleContext($target, $command, $runnerName, null, null, null);

        $cleanupPaths = [];
        $systemPromptPath = null;
        if ($probe->hasSystemPromptSlot()) {
            $systemPromptPath = $this->createTempPromptFile('system', self::SYSTEM_PROMPT);
            $cleanupPaths[] = $systemPromptPath;
        }

        // Значение append-слота по runner-семантике команды: codex — СЫРОЙ
        // тестовый текст (TOML-экранирование — внутри модуля AgentRunner,
        // единственная реализация); остальные — путь к temp-файлу.
        $appendValue = $probe->hasAppendSystemPromptSlot()
            ? ($runnerName === 'codex'
                ? self::APPEND_PROMPT
                : $this->createAppendPromptTempFile($cleanupPaths))
            : null;

        // Слот финального промпта: тестовый текст подставляется в слот; без слота —
        // добавляется последним позиционным аргументом (обратная совместимость).
        $userPromptValue = $probe->hasUserPromptSlot()
            ? self::USER_PROMPT
            : null;

        try {
            $resolution = $this->resolveWithRoleContext(
                $target,
                $command,
                $runnerName,
                $systemPromptPath,
                $appendValue,
                $userPromptValue,
            );
        } catch (\Throwable $e) {
            $this->cleanupPaths($cleanupPaths);

            throw $e;
        }

        $resolvedCommand = $resolution->getCommand();
        if (!$probe->hasUserPromptSlot()) {
            $resolvedCommand[] = self::USER_PROMPT;
        }

        return new ConnectivityResolvedCommandVo(
            roleName: $target->getRoleName(),
            command: $resolvedCommand,
            cleanupPaths: $cleanupPaths,
        );
    }

    #[Override]
    public function cleanup(ConnectivityResolvedCommandVo $resolvedCommand): void
    {
        $this->cleanupPaths($resolvedCommand->getCleanupPaths());
    }

    /**
     * Резолв слотов с оборачиванием нарушения слот-контракта в
     * {@see ConnectivityCommandProfileException} с контекстом роли
     * (CR-3: guard выполняет компонент модуля AgentRunner; текст, детали
     * и previous сохранены — сообщение формируется из структурированного
     * исключения). Нарушение детерминировано: невалидный командный профиль
     * отвергается fail-fast до запуска, категория — конфигурация.
     *
     * @param list<string> $command
     *
     * @throws ConfigurationExceptionInterface нарушен слот-контракт командного профиля
     */
    private function resolveWithRoleContext(
        ConnectivityRoleTargetVo $target,
        array $command,
        string $runnerName,
        ?string $systemPrompt,
        ?string $appendSystemPrompt,
        ?string $userPrompt,
    ): CommandSlotResolutionVo {
        try {
            return $this->slotResolver->resolveSlots(
                $command,
                $runnerName,
                $systemPrompt,
                $appendSystemPrompt,
                $userPrompt,
            );
        } catch (CommandSlotResolutionFailedException $e) {
            if ($e->occurrenceCount !== null) {
                throw new ConnectivityCommandProfileException(sprintf(
                    'Command of role "%s" contains the %s slot %d times: duplicate user prompt slot '
                    . 'is rejected by real consumers (fail-fast before launch). Keep the slot at most once.',
                    $target->getRoleName(),
                    $e->slotName ?? 'unknown',
                    $e->occurrenceCount,
                ), $e);
            }

            throw new ConnectivityCommandProfileException(sprintf(
                'Command of role "%s": %s',
                $target->getRoleName(),
                $e->getMessage(),
            ), $e);
        }
    }

    /**
     * @param list<string> $command
     */
    private function usesCodexSemantics(array $command): bool
    {
        $executable = basename($command[0] ?? '');

        return $executable === 'codex' || str_contains($executable, 'codex');
    }

    private function createTempPromptFile(string $kind, string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), sprintf('to-connectivity-%s-', $kind));
        if ($path === false) {
            throw new TempPromptFileException(sprintf('Failed to create temporary %s prompt file.', $kind));
        }

        if (file_put_contents($path, $content . PHP_EOL) === false) {
            if (is_file($path)) {
                unlink($path);
            }

            throw new TempPromptFileException(sprintf('Failed to write temporary %s prompt file: %s', $kind, $path));
        }

        return $path;
    }

    /**
     * Создаёт temp-файл ролевого промпта и регистрирует путь для очистки.
     *
     * @param list<string> $cleanupPaths (по ссылке) — накапливаемые пути очистки
     *
     * @return string путь к созданному temp-файлу
     */
    private function createAppendPromptTempFile(array &$cleanupPaths): string
    {
        $appendPromptPath = $this->createTempPromptFile('append', self::APPEND_PROMPT);
        $cleanupPaths[] = $appendPromptPath;

        return $appendPromptPath;
    }

    /**
     * @param list<string> $paths
     */
    private function cleanupPaths(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
