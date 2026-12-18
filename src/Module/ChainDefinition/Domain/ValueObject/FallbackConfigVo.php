<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject;

use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\ChainConfigExceptionInterface;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\InvalidFallbackConfigException;

/**
 * Value Object конфигурации fallback для роли.
 *
 * Хранит упорядоченную цепочку резервных CLI-команд: поле
 * `roles.<role>.fallback.profiles` (несколько резервов) либо legacy
 * `roles.<role>.fallback.command` (singleton-цепочка из одного элемента).
 * Используется при недоступности основного runner'а; полный обход списка
 * PHP-исполнителем — отдельная задача (TASK-feat-runner-provider-fallback),
 * сейчас потребители читают первую команду через {@see getCommand()}.
 *
 * Первый элемент каждой команды — имя runner'а (маршрутизируется через
 * RunAgentService по runnerName в ChainRunRequestVo). Остальные элементы —
 * CLI-параметры (--model, --system-prompt и т.д.).
 *
 * Пример YAML:
 *   fallback:
 *     profiles:            # упорядоченный список имён из command_profiles
 *       - codex_profile
 *       - mimo_pro_high
 *   # или legacy singleton:
 *   fallback:
 *     command:
 *       - codex
 *       - --model
 *       - gpt-4o
 *       - --full-auto
 */
final readonly class FallbackConfigVo
{
    /** @var list<list<string>> */
    private array $commands;

    /**
     * @param array<mixed> $commands упорядоченный список полных резервных
     *        CLI-команд (цепочка: применяются по порядку, начиная с первой);
     *        ожидаемая фигура — list<list<string>>, проверяется и нормализуется
     *        в конструкторе (VO — граница валидации raw-данных).
     * @param array<mixed> $command legacy-аргумент: singleton-резерв — одна
     *        полная CLI-команда (эквивалентно commands: [$command]). Именованный
     *        аргумент сохранён для обратной совместимости существующих
     *        потребителей; задавать его одновременно с $commands запрещено
     *        (конфликт источников резерва).
     *
     * @throws ChainConfigExceptionInterface при элементе цепочки не-массиве
     *         (nonListCommand), пустом элементе цепочки, не-строковом аргументе
     *         команды или конфликте $commands/$command.
     */
    public function __construct(
        array $commands = [],
        array $command = [],
    ) {
        if ($commands !== [] && $command !== []) {
            throw InvalidFallbackConfigException::conflictingInput();
        }

        // Legacy-аргумент транслируется в singleton-цепочку: единое внутреннее
        // представление (list<list<string>>), потребители не знают о двух формах.
        if ($commands === [] && $command !== []) {
            $commands = [$command];
        }

        $normalized = [];
        foreach ($commands as $commandIndex => $commandElement) {
            if (!is_array($commandElement)) {
                throw InvalidFallbackConfigException::nonListCommand(
                    $commandIndex,
                    get_debug_type($commandElement),
                );
            }

            if ($commandElement === []) {
                throw InvalidFallbackConfigException::emptyCommand($commandIndex);
            }

            $normalizedCommand = [];
            foreach ($commandElement as $argumentIndex => $argument) {
                if (!is_string($argument)) {
                    throw InvalidFallbackConfigException::nonStringCommandArgument(
                        $commandIndex,
                        $argumentIndex,
                        get_debug_type($argument),
                    );
                }
                $normalizedCommand[] = $argument;
            }

            $normalized[] = $normalizedCommand;
        }

        $this->commands = $normalized;
    }

    /**
     * Возвращает упорядоченную цепочку резервных CLI-команд.
     *
     * @return list<list<string>> список полных CLI-команд (пустой — fallback
     *         не сконфигурирован).
     */
    public function getCommands(): array
    {
        return $this->commands;
    }

    /**
     * Возвращает имя fallback runner'а (первый элемент первой команды цепочки).
     *
     * Проекция первого элемента — обратная совместимость PHP-потребителей
     * (полный обход списка — отдельная задача). Если цепочка пуста —
     * возвращает null (fallback не сконфигурирован).
     */
    public function getRunnerName(): ?string
    {
        return $this->commands[0][0] ?? null;
    }

    /**
     * Возвращает первую команду цепочки (проекция первого элемента).
     *
     * Обратная совместимость существующих потребителей (Integration-мапперы
     * ChainExecution/DynamicLoop): до введения цепочки хранилась ровно одна
     * команда. Если цепочка пуста — возвращает [].
     *
     * @return list<string>
     */
    public function getCommand(): array
    {
        return $this->commands[0] ?? [];
    }
}
