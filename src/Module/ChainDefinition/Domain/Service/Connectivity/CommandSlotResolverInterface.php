<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\ChainDefinition\Domain\Service\Connectivity;

use TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\CommandSlotResolutionFailedException;
use TaskOrchestrator\Common\Module\ChainDefinition\Domain\ValueObject\CommandSlotResolutionVo;

/**
 * Порт резолва слотов командного профиля (единственная точка входа модуля
 * ChainDefinition в слот-контракт): дом слот-контракта — модуль AgentRunner
 * (подстановка промптов в команду запуска агента — знание домена агента),
 * внешний потребитель получает резолв по пути «порт своего Domain → Integration
 * ACL → чужой Application (ResolveSlotsQuery)» (ADR-011, кросс-модульного
 * шаринга Domain нет — решение владельца 2026-12-03).
 *
 * Операции семантические: маркеры слотов и флаги доставки — знание модуля
 * AgentRunner (таблица «тип → маркер → флаг → семантика» в его PHPDoc),
 * строковые литералы слотов здесь не возникают.
 *
 * Реализация — Integration ACL модуля
 * ({@see \TaskOrchestrator\Common\Module\ChainDefinition\Integration\Service\AgentRunner\CommandSlotResolverService}).
 */
interface CommandSlotResolverInterface
{
    /**
     * Резолвит семантические слоты командного профиля: маркер слота найден в
     * команде (substring-семантика) → подстановка значения (без пересканирования
     * подстановок); маркера нет → дописывание пары «флаг + значение»
     * (ENSURE_DELIVERY, флаг по runner-контракту модуля AgentRunner).
     * Слоты без значения (null) проходят сквозь — их резолв остаётся за
     * downstream-раннером.
     *
     * Значение append-слота — «путь либо сырое содержимое» по runner-семантике:
     * pi — путь; codex — СЫРОЕ содержимое (TOML-экранирование выполняется внутри
     * модуля AgentRunner, единственная реализация).
     *
     * Guard-инвариант единственного слота финального промпта (по вхождениям) выполняется
     * компонентом модуля AgentRunner; нарушение —
     * {@see CommandSlotResolutionFailedException} со структурированными деталями
     * (имя слота, число вхождений) — сами доменные исключения AgentRunner
     * границу модуля не пересекают.
     *
     * @param list<string> $command авторская команда (профиль роли)
     * @param string $runnerName имя runner-контракта (`pi`, `codex`) — выбирает
     *        флаг доставки и runner-семантику значений
     * @param string|null $systemPrompt значение слота системного промпта (путь); null — не резолвится
     * @param string|null $appendSystemPrompt значение слота ролевого промпта
     *        (путь либо сырое содержимое — см. выше); null — не резолвится
     * @param string|null $userPrompt значение финального промпта; null — не резолвится
     *
     * @throws CommandSlotResolutionFailedException нарушен guard-инвариант слот-контракта
     */
    public function resolveSlots(
        array $command,
        string $runnerName,
        ?string $systemPrompt,
        ?string $appendSystemPrompt,
        ?string $userPrompt,
    ): CommandSlotResolutionVo;
}
