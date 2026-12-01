<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Infrastructure\Service\Chain;

use InvalidArgumentException;
use LogicException;
use Override;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Chain\Shared\PromptFormatterInterface;
use TaskOrchestrator\Common\Module\ChainExecution\Domain\ValueObject\ChainRunRequestVo;

/**
 * Форматирует промпты и собирает артефакты запуска агентов в цепочке.
 */
final readonly class PromptFormatterService implements PromptFormatterInterface
{
    #[Override]
    public function buildStaticContext(
        string $role,
        string $previousOutput,
        string $task,
    ): string {
        return sprintf(
            "[Контекст от предыдущего агента — %s]:\n%s\n\n[Задача]:\n%s",
            $role,
            $previousOutput,
            $task,
        );
    }

    #[Override]
    public function buildFacilitatorContext(
        string $startPrompt,
        string $continuePrompt,
        string $topic,
        string $facilitatorSummary,
        string $responseFilesList,
    ): string {
        return ($facilitatorSummary !== '' || $responseFilesList !== '')
            ? sprintf($continuePrompt, $topic, $facilitatorSummary, $responseFilesList)
            : sprintf($startPrompt, $topic);
    }

    #[Override]
    public function buildFinalizeContext(
        string $finalizePrompt,
        string $topic,
        string $responseFilesList,
    ): string {
        return sprintf($finalizePrompt, $topic, $responseFilesList);
    }

    #[Override]
    public function buildParticipantUserPrompt(
        string $userPromptTemplate,
        string $topic,
        string $responseFilesList,
        bool $hasPreviousResponses,
        ?string $challenge,
    ): string {
        $userPrompt = sprintf($userPromptTemplate, $topic, $responseFilesList);

        if (!$hasPreviousResponses) {
            $userPrompt = preg_replace(
                '/\n+Выступления предыдущих участников.*$/s',
                '',
                $userPrompt,
            ) ?? $userPrompt;
        }

        if ($challenge !== null) {
            $userPrompt = $challenge . "\n\n" . $userPrompt;
        }

        return $userPrompt;
    }

    /**
     * @param array<string> $command
     * @return list<string>
     */
    #[Override]
    public function resolveSlot(
        array $command,
        string $marker,
        string $sessionFilePath,
        string $fallbackKey,
    ): array {
        $found = false;
        foreach ($command as $i => $value) {
            if ($value === $marker) {
                $command[$i] = $sessionFilePath;
                $found = true;
                break;
            }
        }

        if (!$found) {
            $command[] = $fallbackKey;
            $command[] = $sessionFilePath;
        }

        return array_values($command);
    }

    #[Override]
    public function buildAgentInvocation(
        ChainRunRequestVo $request,
        string $userPromptFile,
    ): string {
        $command = $request->getCommand();

        // Контракт командных профилей: пустой профиль — fail-fast (паритет с
        // раннерами AgentRunner и watch-subagent.sh, решение владельца 2026-12-01).
        if ($command === []) {
            throw new InvalidArgumentException(sprintf(
                'У роли "%s" нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml.',
                $request->getRole(),
            ));
        }

        $parts = array_map(
            fn(string $arg) => str_starts_with($arg, '/')
                    ? (file_exists($arg) ? basename($arg) : throw new LogicException(
                        sprintf('Prompt file not found: %s', $arg),
                    ))
                    : $arg,
            $command,
        );

        if ($request->getTools() === '') {
            $parts[] = '--no-tools';
        } elseif ($request->getTools() !== null) {
            $parts[] = '--tools';
            $parts[] = $request->getTools();
        }

        // Model из запроса не доставляется: модель задаёт командный профиль
        // (профиль — единственный источник истины); строка вызова соответствует
        // фактическому argv раннера.

        if ($request->getSystemPrompt() !== null && !in_array('--system-prompt', $parts, true)) {
            $parts[] = '--system-prompt';
            $parts[] = 'system_prompt.txt';
        }

        $parts[] = $userPromptFile;

        if ($request->getWorkingDir() !== null) {
            $parts[] = sprintf('# cwd: %s', $request->getWorkingDir());
        }

        return implode(' ', $parts);
    }

    #[Override]
    public function buildUserPromptFileName(
        int $step,
        int $round,
        string $role,
    ): string {
        $stepPadded = str_pad((string)$step, 3, '0', STR_PAD_LEFT);
        $roundPadded = str_pad((string)$round, 3, '0', STR_PAD_LEFT);

        return sprintf('step_%s_round_%s_%s_2_user.md', $stepPadded, $roundPadded, $role);
    }
}
