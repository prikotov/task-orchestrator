<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\AgentRunner\Application\Exception\ResolveSlotsFailedException;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotsQuery;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotsQueryHandler;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotsResultDto;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\ResolveSlotTypeEnum;
use TaskOrchestrator\Common\Module\AgentRunner\Application\UseCase\Query\CommandProfile\ResolveSlots\SlotDeliveryPolicyEnum;

#[CoversClass(ResolveSlotsQueryHandler::class)]
#[CoversClass(ResolveSlotsQuery::class)]
#[CoversClass(ResolveSlotsResultDto::class)]
final class ResolveSlotsQueryHandlerTest extends TestCase
{
    private ResolveSlotsQueryHandler $handler;

    protected function setUp(): void
    {
        $this->handler = new ResolveSlotsQueryHandler();
    }

    #[Test]
    public function substitutesMarkerInCommandAndReportsPresence(): void
    {
        $result = $this->handler->handle(new ResolveSlotsQuery(
            command: ['pi', '--mode', 'json', '-p', '@user-prompt', '--system-prompt', '@system-prompt'],
            runner: 'pi',
            semanticSlots: [
                ResolveSlotTypeEnum::systemPrompt->value => '/tmp/base.md',
                ResolveSlotTypeEnum::userPrompt->value => '[Задача]: task',
            ],
        ));

        self::assertSame(
            ['pi', '--mode', 'json', '-p', '[Задача]: task', '--system-prompt', '/tmp/base.md'],
            $result->command,
        );
        self::assertTrue($result->hasSystemPromptSlot);
        self::assertFalse($result->hasAppendSystemPromptSlot);
        self::assertTrue($result->hasUserPromptSlot);
    }

    #[Test]
    public function appendsFlagValuePairWhenMarkerAbsent(): void
    {
        // ENSURE_DELIVERY: маркера нет → дописывание пары «флаг + значение»;
        // флаг — по runner-контракту модуля (литералы слотов и флагов — только там).
        $result = $this->handler->handle(new ResolveSlotsQuery(
            command: ['codex', 'exec', '--full-auto'],
            runner: 'codex',
            semanticSlots: [
                ResolveSlotTypeEnum::systemPrompt->value => '/tmp/base.md',
            ],
        ));

        self::assertSame(
            ['codex', 'exec', '--full-auto', '-c', 'model_instructions_file="/tmp/base.md"'],
            $result->command,
        );
        self::assertFalse($result->hasSystemPromptSlot);
    }

    #[Test]
    public function passesThroughSlotsWithoutValues(): void
    {
        // Слоты без значения проходят сквозь (их резолв — downstream-раннер),
        // поэтому soft-семантика «оставить литерал переданного слота» недостижима.
        $command = ['pi', '--mode', 'json', '-p', '@user-prompt'];
        $result = $this->handler->handle(new ResolveSlotsQuery(
            command: $command,
            runner: 'pi',
            semanticSlots: [],
        ));

        self::assertSame($command, $result->command);
        self::assertTrue($result->hasUserPromptSlot);
    }

    #[Test]
    public function escapesCodexAppendValueWithTomlInsideModule(): void
    {
        // Значение append-слота передаётся СЫРЫМ содержимым: TOML-экранирование —
        // внутри модуля AgentRunner, единственная реализация.
        $result = $this->handler->handle(new ResolveSlotsQuery(
            command: ['codex', '-c', 'developer_instructions="@append-system-prompt"'],
            runner: 'codex',
            semanticSlots: [
                ResolveSlotTypeEnum::appendSystemPrompt->value => "Role \"text\"",
            ],
        ));

        self::assertSame(
            ['codex', '-c', 'developer_instructions="Role \\"text\\""'],
            $result->command,
        );
    }

    #[Test]
    public function translatesDuplicateSlotViolationWithDetails(): void
    {
        // Доменные исключения AgentRunner не пересекают границу модуля:
        // трансляция в Application-исключение с деталями (имя слота, число вхождений).
        try {
            $this->handler->handle(new ResolveSlotsQuery(
                command: ['pi', '@user-prompt', '-c', 'prompt=@user-prompt'],
                runner: 'pi',
                semanticSlots: [
                    ResolveSlotTypeEnum::userPrompt->value => 'prompt',
                ],
            ));
            self::fail('duplicate slot must fail');
        } catch (ResolveSlotsFailedException $e) {
            self::assertSame('@user-prompt', $e->slotName);
            self::assertSame(2, $e->occurrenceCount);
            self::assertNotNull($e->getPrevious(), 'previous chain preserved for context');
        }
    }

    #[Test]
    public function translatesUnknownRunnerViolation(): void
    {
        $this->expectException(ResolveSlotsFailedException::class);
        $this->expectExceptionMessage('Unknown runner "claude" for command profile slot delivery.');

        $this->handler->handle(new ResolveSlotsQuery(
            command: ['claude', '--mode', 'json'],
            runner: 'claude',
            semanticSlots: [
                ResolveSlotTypeEnum::systemPrompt->value => '/tmp/base.md',
            ],
        ));
    }

    #[Test]
    public function defaultPolicyIsEnsureDelivery(): void
    {
        $query = new ResolveSlotsQuery(
            command: ['pi'],
            runner: 'pi',
            semanticSlots: [],
        );

        self::assertSame(SlotDeliveryPolicyEnum::ensureDelivery, $query->policy);
    }
}
