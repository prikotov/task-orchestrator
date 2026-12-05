<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots;

use TaskOrchestrator\Common\Module\AgentRunner\Application\Exception\ResolveSlotsFailedException;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Enum\CommandProfileSlotEnum;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Exception\InvalidCommandProfileException;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\CommandProfileSlotValuesVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\CommandProfileVo;

/**
 * Резолвит слоты командного профиля по ENSURE_DELIVERY
 * ({@see SlotDeliveryPolicyEnum::ensureDelivery}): маркер слота найден в команде
 * → подстановка значения (substring, без пересканирования подстановок); маркера
 * нет → дописывание пары «флаг + значение» (флаг — по runner-контракту модуля,
 * таблица в PHPDoc CommandProfileSlotEnum). Значение append-слота при
 * runner=codex — сырое содержимое, TOML-экранируется внутри модуля
 * (единственная реализация — AppendPromptSlotValueVo).
 *
 * Маппинг «тип → маркер → флаг → семантика» — внутри модуля: контракт запроса
 * — только семантические типы и примитивы, доменные VO/Enum не пересекают
 * границу модуля (ADR-011). Guard-инварианты слот-контракта (повтор
 * `@user-prompt` по вхождениям) выполняются доменным компонентом; доменные
 * исключения транслируются в {@see ResolveSlotsFailedException} с деталями
 * (имя слота, число вхождений). Слоты без переданного значения проходят сквозь
 * (их резолв — downstream-раннера), поэтому soft-семантика «оставить литерал
 * переданного слота» через API недостижима — Application API строго strict
 * по переданным значениям.
 */
final readonly class ResolveSlotsQueryHandler
{
    public function __invoke(ResolveSlotsQuery $query): ResolveSlotsResultDto
    {
        return $this->handle($query);
    }

    /**
     * @throws ResolveSlotsFailedException нарушен guard-инвариант слот-контракта
     */
    public function handle(ResolveSlotsQuery $query): ResolveSlotsResultDto
    {
        $values = new CommandProfileSlotValuesVo(
            systemPrompt: $query->semanticSlots[ResolveSlotTypeEnum::systemPrompt->value] ?? null,
            appendSystemPrompt: $query->semanticSlots[ResolveSlotTypeEnum::appendSystemPrompt->value] ?? null,
            userPrompt: $query->semanticSlots[ResolveSlotTypeEnum::userPrompt->value] ?? null,
        );

        $profile = new CommandProfileVo($query->command);

        $command = match ($query->policy) {
            SlotDeliveryPolicyEnum::ensureDelivery => $this->resolveEnsuringDelivery($profile, $values, $query->runner),
        };

        return new ResolveSlotsResultDto(
            command: $command,
            hasSystemPromptSlot: $profile->containsSlot(CommandProfileSlotEnum::systemPrompt),
            hasAppendSystemPromptSlot: $profile->containsSlot(CommandProfileSlotEnum::appendSystemPrompt),
            hasUserPromptSlot: $profile->containsSlot(CommandProfileSlotEnum::userPrompt),
        );
    }

    /**
     * @return list<string>
     *
     * @throws ResolveSlotsFailedException нарушен guard-инвариант слот-контракта
     */
    private function resolveEnsuringDelivery(
        CommandProfileVo $profile,
        CommandProfileSlotValuesVo $values,
        string $runnerName,
    ): array {
        try {
            return $profile->resolveSlotsEnsuringDelivery($values, $runnerName);
        } catch (InvalidCommandProfileException $e) {
            throw ResolveSlotsFailedException::fromDomain($e);
        }
    }
}
