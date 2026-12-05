<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainExecution\Domain\Service\Static;

/**
 * Интеграционный сервис форматирования промптов для StaticExecution Domain.
 *
 * Делегирует вызов в Orchestrator\PromptFormatterInterface.
 * Работает только с примитивами и array — Orchestrator VO не импортирует.
 */
interface FormatPromptServiceInterface
{
    /**
     * Формирует контекст промпта шага static-цепочки от предыдущего агента.
     */
    public function buildStaticContext(
        string $role,
        string $previousOutput,
        string $task,
    ): string;

    /**
     * Доставляет значение системного промпта в команду (fallback-команда роли),
     * формула ENSURE_DELIVERY (exact-or-append): маркер слота системного промпта
     * найден в команде → подстановка значения; маркера нет → дописывание пары
     * «флаг + значение». Маркер и флаг — знание слот-контракта, их дом — модуль
     * AgentRunner (таблица «тип → маркер → флаг → семантика» в PHPDoc
     * CommandProfileSlotEnum): строковые литералы маркера и флага здесь не
     * возникают, флаг выбирается по имени runner'а внутри модуля.
     *
     * @param list<string> $command fallback-команда роли
     * @param string $runnerName имя runner'а fallback-команды (выбирает флаг доставки)
     * @param string $systemPromptPath путь к файлу системного промпта
     *
     * @return list<string>
     *
     * @throws \RuntimeException нарушение слот-контракта (повтор слота финального
     *         промпта; доменное исключение AgentRunner транслировано в
     *         Application-исключение с деталями: имя слота, число вхождений)
     */
    public function deliverSystemPrompt(
        array $command,
        string $runnerName,
        string $systemPromptPath,
    ): array;
}
