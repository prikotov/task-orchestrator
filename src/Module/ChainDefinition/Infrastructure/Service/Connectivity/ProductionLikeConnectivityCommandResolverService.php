<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Service\Connectivity;

use Override;
use RuntimeException;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Service\Connectivity\ConnectivityCommandResolverInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\ConnectivityResolvedCommandVo;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\ConnectivityRoleTargetVo;

/**
 * Собирает production-like argv (массив аргументов) для проверки запуска роли из chains.yaml.
 *
 * Подставляет минимальные prompt-файлы/инструкции вместо `@system-prompt` и
 * `@append-system-prompt`, слот `@user-prompt` — тестовый промпт; затем добавляет
 * user prompt последним позиционным аргументом (позиционным аргументом), если слот
 * `@user-prompt` в команде отсутствует. Повтор слота `@user-prompt` — ошибка (fail-fast):
 * реальные потребители (PiAgentRunnerService, watch-subagent.sh) отклоняют дубль до
 * запуска, валидация не должна одобрять профиль, который молча не запустится
 * (A-CR-4 ревью 2026-12-01). Слот-контракт — docs/guide/roles.md.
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

    private const string SYSTEM_MARKER = '@system-prompt';
    private const string APPEND_MARKER = '@append-system-prompt';
    private const string USER_PROMPT_MARKER = '@user-prompt';

    #[Override]
    public function resolve(ConnectivityRoleTargetVo $target): ConnectivityResolvedCommandVo
    {
        $command = $target->getCommand();
        $cleanupPaths = [];

        // Повтор слота @user-prompt — fail-fast до создания temp-файлов (A-CR-4 ревью
        // 2026-12-01): те же семантики, что у реальных потребителей — подсчёт вхождений
        // (substring-семантика: два слота в одном элементе — тоже дубль).
        $userPromptOccurrences = $this->countMarkerOccurrences($command, self::USER_PROMPT_MARKER);
        if ($userPromptOccurrences > 1) {
            throw new RuntimeException(sprintf(
                'Command of role "%s" contains the %s slot %d times: duplicate user prompt slot '
                . 'is rejected by real consumers (fail-fast before launch). Keep the slot at most once.',
                $target->getRoleName(),
                self::USER_PROMPT_MARKER,
                $userPromptOccurrences,
            ));
        }

        $systemPromptPath = null;
        if ($this->containsMarker($command, self::SYSTEM_MARKER)) {
            $systemPromptPath = $this->createTempPromptFile('system', self::SYSTEM_PROMPT);
            $cleanupPaths[] = $systemPromptPath;
        }

        $usesCodexSemantics = $this->usesCodexSemantics($command);
        $appendPromptPath = null;
        if ($this->containsMarker($command, self::APPEND_MARKER) && !$usesCodexSemantics) {
            $appendPromptPath = $this->createTempPromptFile('append', self::APPEND_PROMPT);
            $cleanupPaths[] = $appendPromptPath;
        }

        // Слот @user-prompt: тестовый промпт подставляется в слот; без слота —
        // добавляется последним позиционным аргументом (обратная совместимость).
        $userPromptValue = $userPromptOccurrences === 1
            ? self::USER_PROMPT
            : null;

        try {
            $resolvedCommand = $this->replaceMarkers(
                command: $command,
                systemPromptPath: $systemPromptPath,
                appendPromptValue: $usesCodexSemantics ? $this->escapeTomlString(self::APPEND_PROMPT) : $appendPromptPath,
                userPromptValue: $userPromptValue,
            );
            if ($userPromptValue === null) {
                $resolvedCommand[] = self::USER_PROMPT;
            }

            return new ConnectivityResolvedCommandVo(
                roleName: $target->getRoleName(),
                command: $resolvedCommand,
                cleanupPaths: $cleanupPaths,
            );
        } catch (\Throwable $e) {
            $this->cleanupPaths($cleanupPaths);

            throw $e;
        }
    }

    #[Override]
    public function cleanup(ConnectivityResolvedCommandVo $resolvedCommand): void
    {
        $this->cleanupPaths($resolvedCommand->getCleanupPaths());
    }

    /**
     * @param list<string> $command
     */
    private function usesCodexSemantics(array $command): bool
    {
        $executable = basename($command[0] ?? '');

        return $executable === 'codex' || str_contains($executable, 'codex');
    }

    /**
     * @param list<string> $command
     */
    private function containsMarker(array $command, string $marker): bool
    {
        foreach ($command as $argument) {
            if (str_contains($argument, $marker)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Считает полные вхождения маркера по всем элементам команды (substring-семантика:
     * два слота в одном элементе — тоже два вхождения).
     *
     * @param list<string> $command
     */
    private function countMarkerOccurrences(array $command, string $marker): int
    {
        $occurrences = 0;
        foreach ($command as $argument) {
            $occurrences += substr_count($argument, $marker);
        }

        return $occurrences;
    }

    /**
     * @param list<string> $command
     * @param string|null $userPromptValue значение слота @user-prompt или null, если слота нет
     * @return list<string>
     */
    private function replaceMarkers(
        array $command,
        ?string $systemPromptPath,
        ?string $appendPromptValue,
        ?string $userPromptValue = null,
    ): array {
        $resolved = [];

        foreach ($command as $argument) {
            $value = $argument;

            if ($systemPromptPath !== null) {
                $value = str_replace(self::SYSTEM_MARKER, $systemPromptPath, $value);
            }

            if ($appendPromptValue !== null) {
                $value = str_replace(self::APPEND_MARKER, $appendPromptValue, $value);
            }

            if ($userPromptValue !== null) {
                $value = str_replace(self::USER_PROMPT_MARKER, $userPromptValue, $value);
            }

            $resolved[] = $value;
        }

        return $resolved;
    }

    private function createTempPromptFile(string $kind, string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), sprintf('to-connectivity-%s-', $kind));
        if ($path === false) {
            throw new RuntimeException(sprintf('Failed to create temporary %s prompt file.', $kind));
        }

        if (file_put_contents($path, $content . PHP_EOL) === false) {
            if (is_file($path)) {
                unlink($path);
            }

            throw new RuntimeException(sprintf('Failed to write temporary %s prompt file: %s', $kind, $path));
        }

        return $path;
    }

    private function escapeTomlString(string $value): string
    {
        $escaped = str_replace('\\', '\\\\', trim($value));
        $escaped = str_replace('"', '\\"', $escaped);
        $escaped = str_replace("\n", '\\n', $escaped);
        $escaped = str_replace("\t", '\\t', $escaped);
        $escaped = str_replace("\r", '\\r', $escaped);

        return $escaped;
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
