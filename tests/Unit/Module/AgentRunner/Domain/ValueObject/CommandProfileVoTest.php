<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\AgentRunner\Domain\ValueObject;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Enum\CommandProfileSlotEnum;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Enum\SlotResolvePolicyEnum;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Exception\InvalidCommandProfileException;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\CommandProfileResolvePlanItemVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\CommandProfileSlotValuesVo;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject\CommandProfileVo;

#[CoversClass(CommandProfileVo::class)]
#[CoversClass(CommandProfileSlotValuesVo::class)]
#[CoversClass(CommandProfileResolvePlanItemVo::class)]
final class CommandProfileVoTest extends TestCase
{
    // ──── Конструкция и доступ к авторскому профилю ─────────────────────

    #[Test]
    public function getCommandReturnsAuthorProfileVerbatim(): void
    {
        $command = ['pi', '--mode', 'json', '-p', '--system-prompt', '@system-prompt', '@user-prompt'];
        $profile = new CommandProfileVo($command);

        self::assertSame($command, $profile->getCommand());
    }

    #[Test]
    public function constructorNormalizesAssociativeInputToList(): void
    {
        // Нормализация в конструкторе: вход-словарь переиндексируется в list
        // (авторские элементы argv по порядку).
        $profile = new CommandProfileVo([
            'exe' => 'pi',
            'flag' => '--system-prompt',
            'slot' => '@system-prompt',
        ]);

        $resolved = $profile->resolveSlotsEnsuringDelivery(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md'),
            'pi',
        );

        self::assertSame(['pi', '--system-prompt', '/tmp/base.md'], $resolved);
    }

    // ──── containsSlot: substring-семантика ─────────────────────────────

    #[Test]
    public function containsSlotDetectsExactElement(): void
    {
        $profile = new CommandProfileVo(['pi', '--system-prompt', '@system-prompt']);

        self::assertTrue($profile->containsSlot(CommandProfileSlotEnum::systemPrompt));
        self::assertFalse($profile->containsSlot(CommandProfileSlotEnum::appendSystemPrompt));
        self::assertFalse($profile->containsSlot(CommandProfileSlotEnum::userPrompt));
    }

    #[Test]
    public function containsSlotDetectsEmbeddedForm(): void
    {
        $profile = new CommandProfileVo([
            'pi',
            '--system-prompt=@system-prompt',
            '-c', 'model_instructions_file=@append-system-prompt',
            '--prompt=@user-prompt',
        ]);

        self::assertTrue($profile->containsSlot(CommandProfileSlotEnum::systemPrompt));
        self::assertTrue($profile->containsSlot(CommandProfileSlotEnum::appendSystemPrompt));
        self::assertTrue($profile->containsSlot(CommandProfileSlotEnum::userPrompt));
    }

    // ──── resolveSlots: substring-подстановка по авторскому профилю ─────

    #[Test]
    public function resolveSlotsSubstitutesExactElement(): void
    {
        $profile = new CommandProfileVo(['pi', '--mode', 'json', '@user-prompt']);

        $resolved = $profile->resolveSlots(
            new CommandProfileSlotValuesVo(userPrompt: '[Задача]: write code'),
            SlotResolvePolicyEnum::strict,
        );

        self::assertSame(['pi', '--mode', 'json', '[Задача]: write code'], $resolved);
    }

    #[Test]
    public function resolveSlotsSubstitutesEmbeddedForm(): void
    {
        $profile = new CommandProfileVo(['pi', '--prompt=@user-prompt']);

        $resolved = $profile->resolveSlots(
            new CommandProfileSlotValuesVo(userPrompt: '[Задача]: write code'),
            SlotResolvePolicyEnum::strict,
        );

        self::assertSame(['pi', '--prompt=[Задача]: write code'], $resolved);
    }

    #[Test]
    public function resolveSlotsSubstitutesAllOccurrencesInSingleElement(): void
    {
        // Все вхождения слота в одном элементе подставляются (guard уникальности
        // стоит только на слоте финального промпта: его повтор — отдельный кейс).
        $profile = new CommandProfileVo(['pi', 'a=@system-prompt b=@system-prompt']);

        $resolved = $profile->resolveSlots(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md'),
            SlotResolvePolicyEnum::strict,
        );

        self::assertSame(['pi', 'a=/tmp/base.md b=/tmp/base.md'], $resolved);
    }

    #[Test]
    public function resolveSlotsSubstitutesSeveralSlotsInSingleElement(): void
    {
        // Несколько разных слотов в одном элементе подставляются ВСЕ.
        $profile = new CommandProfileVo(['pi', 'prompts=base:@system-prompt,role:@append-system-prompt']);

        $resolved = $profile->resolveSlots(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md', appendSystemPrompt: '/tmp/role.md'),
            SlotResolvePolicyEnum::strict,
        );

        self::assertSame(['pi', 'prompts=base:/tmp/base.md,role:/tmp/role.md'], $resolved);
    }

    #[Test]
    public function resolveSlotsSubstitutesAcrossElements(): void
    {
        $profile = new CommandProfileVo([
            'pi',
            '--system-prompt', '@system-prompt',
            '--append-system-prompt', '@append-system-prompt',
        ]);

        $resolved = $profile->resolveSlots(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md', appendSystemPrompt: '/tmp/role.md'),
            SlotResolvePolicyEnum::strict,
        );

        self::assertSame([
            'pi',
            '--system-prompt', '/tmp/base.md',
            '--append-system-prompt', '/tmp/role.md',
        ], $resolved);
    }

    #[Test]
    public function resolveSlotsKeepsCommandWithoutValues(): void
    {
        $command = ['pi', '--mode', 'json', '-p'];
        $profile = new CommandProfileVo($command);

        $resolved = $profile->resolveSlots(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md', appendSystemPrompt: '/tmp/role.md', userPrompt: 'prompt'),
            SlotResolvePolicyEnum::strict,
        );

        self::assertSame($command, $resolved, 'profile without slots must stay verbatim');
    }

    // ──── resolveSlots: место скана — авторский профиль ─────────────────

    #[Test]
    public function resolveSlotsDoesNotRescanSubstitutedValues(): void
    {
        // Инъецированное содержимое роли с литералом @user-prompt сохраняется
        // дословно: подстановка выполняется по вхождениям АВТОРСКОЙ строки,
        // подставленные значения физически не пересканируются.
        $profile = new CommandProfileVo(['codex', '-c', 'developer_instructions="@append-system-prompt"']);

        $resolved = $profile->resolveSlots(
            new CommandProfileSlotValuesVo(
                appendSystemPrompt: 'Role text mentions the literal @user-prompt as data.',
                userPrompt: '[Задача]: task',
            ),
            SlotResolvePolicyEnum::softPreservingLiterals,
        );

        self::assertSame(
            ['codex', '-c', 'developer_instructions="Role text mentions the literal @user-prompt as data."'],
            $resolved,
            'injected content with a slot literal must stay verbatim',
        );
    }

    #[Test]
    public function resolveSlotsDoesNotResolveSlotLiteralsInsideSubstitutedPrompt(): void
    {
        // Промпт с литералом @system-prompt подставляется в слот @user-prompt
        // и не уходит в резолв остальных слотов.
        $profile = new CommandProfileVo(['codex', '-c', 'model_instructions_file="@system-prompt"', '--prompt=@user-prompt']);

        $resolved = $profile->resolveSlots(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md', userPrompt: 'mention the @system-prompt slot in the report'),
            SlotResolvePolicyEnum::strict,
        );

        self::assertSame(
            [
                'codex',
                '-c', 'model_instructions_file="/tmp/base.md"',
                '--prompt=mention the @system-prompt slot in the report',
            ],
            $resolved,
            'literal @system-prompt inside the substituted prompt must stay verbatim',
        );
    }

    // ──── resolveSlots: guard-инвариант единственного @user-prompt ──────

    #[Test]
    public function resolveSlotsFailsOnDuplicateUserPromptAcrossElements(): void
    {
        $profile = new CommandProfileVo(['pi', '@user-prompt', '--prompt=@user-prompt']);

        $this->expectException(InvalidCommandProfileException::class);
        $this->expectExceptionMessage('must contain the @user-prompt slot at most once, got 2 occurrences');

        $profile->resolveSlots(
            new CommandProfileSlotValuesVo(userPrompt: 'prompt'),
            SlotResolvePolicyEnum::strict,
        );
    }

    #[Test]
    public function resolveSlotsFailsOnDuplicateUserPromptWithinSingleElement(): void
    {
        // По вхождениям, не элементам: два слота в одном элементе — тоже дубль.
        $profile = new CommandProfileVo(['pi', '@user-prompt@user-prompt']);

        $this->expectException(InvalidCommandProfileException::class);
        $this->expectExceptionMessage('must contain the @user-prompt slot at most once, got 2 occurrences');

        $profile->resolveSlots(
            new CommandProfileSlotValuesVo(userPrompt: 'prompt'),
            SlotResolvePolicyEnum::softPreservingLiterals,
        );
    }

    #[Test]
    public function resolveSlotsCarriesDuplicateDetailsInException(): void
    {
        // Структурированные детали для трансляции в Application-исключение.
        $profile = new CommandProfileVo(['pi', '@user-prompt', '-c', 'prompt=@user-prompt']);

        try {
            $profile->resolveSlots(
                new CommandProfileSlotValuesVo(userPrompt: 'prompt'),
                SlotResolvePolicyEnum::strict,
            );
            self::fail('duplicate slot must fail');
        } catch (InvalidCommandProfileException $e) {
            self::assertSame('@user-prompt', $e->slotName);
            self::assertSame(2, $e->occurrenceCount);
        }
    }

    // ──── resolveSlots: политики strict / soft ──────────────────────────

    #[Test]
    public function resolveSlotsStrictFailsWhenPresentSlotHasNoValue(): void
    {
        // Strict: слот без резолвнутого значения — fail-fast (литерал не уходит в CLI).
        $profile = new CommandProfileVo(['pi', '--system-prompt=@system-prompt']);

        $this->expectException(InvalidCommandProfileException::class);
        $this->expectExceptionMessage('Command profile contains the @system-prompt slot, but no resolvable value was provided for it.');

        $profile->resolveSlots(
            new CommandProfileSlotValuesVo(),
            SlotResolvePolicyEnum::strict,
        );
    }

    #[Test]
    public function resolveSlotsStrictPassesWhenAllPresentSlotsHaveValues(): void
    {
        $profile = new CommandProfileVo([
            'pi',
            '--system-prompt=@system-prompt',
            '--append-system-prompt=@append-system-prompt',
            '@user-prompt',
        ]);

        $resolved = $profile->resolveSlots(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md', appendSystemPrompt: '/tmp/role.md', userPrompt: 'prompt'),
            SlotResolvePolicyEnum::strict,
        );

        self::assertSame(
            ['pi', '--system-prompt=/tmp/base.md', '--append-system-prompt=/tmp/role.md', 'prompt'],
            $resolved,
        );
    }

    #[Test]
    public function resolveSlotsStrictPassesWhenAbsentSlotHasNoValue(): void
    {
        // Слота нет в профиле — отсутствие значения не ошибка (подстановка no-op).
        $profile = new CommandProfileVo(['pi', '--mode', 'json']);

        $resolved = $profile->resolveSlots(
            new CommandProfileSlotValuesVo(),
            SlotResolvePolicyEnum::strict,
        );

        self::assertSame(['pi', '--mode', 'json'], $resolved);
    }

    #[Test]
    public function resolveSlotsSoftKeepsLiteralWhenValueIsNull(): void
    {
        // Soft: слот без значения (null) — литерал остаётся (codex-семантика).
        $profile = new CommandProfileVo(['codex', '-c', 'model_instructions_file="@system-prompt"']);

        $resolved = $profile->resolveSlots(
            new CommandProfileSlotValuesVo(),
            SlotResolvePolicyEnum::softPreservingLiterals,
        );

        self::assertSame(['codex', '-c', 'model_instructions_file="@system-prompt"'], $resolved);
    }

    #[Test]
    public function resolveSlotsSoftStillFailsOnDuplicateUserPrompt(): void
    {
        // Guard-инвариант единственного @user-prompt выполняется в ОБЕИХ политиках:
        // soft недостижим случайным пропуском guard.
        $profile = new CommandProfileVo(['codex', '@user-prompt', '--x=@user-prompt']);

        $this->expectException(InvalidCommandProfileException::class);
        $this->expectExceptionMessage('must contain the @user-prompt slot at most once');

        $profile->resolveSlots(
            new CommandProfileSlotValuesVo(userPrompt: 'prompt'),
            SlotResolvePolicyEnum::softPreservingLiterals,
        );
    }

    #[Test]
    public function resolveSlotsExceptionIsCompatibleWithRunnerContract(): void
    {
        // Совместимость с контрактом потребителей (раннеры pi/codex исторически
        // ожидают InvalidArgumentException): доменное исключение наследует SPL-тип.
        $profile = new CommandProfileVo(['pi', '@user-prompt', '@user-prompt']);

        $this->expectException(\InvalidArgumentException::class);

        $profile->resolveSlots(
            new CommandProfileSlotValuesVo(userPrompt: 'prompt'),
            SlotResolvePolicyEnum::strict,
        );
    }

    // ──── buildResolvePlan: типизированный план без callable и I/O ──────

    #[Test]
    public function buildResolvePlanSubstitutesSlottedElementsAndKeepsExternalOnes(): void
    {
        $profile = new CommandProfileVo([
            'pi',
            '--mode',
            'json',
            '-p',
            '@user-prompt',
            '@notes.txt',
            'plain',
        ]);

        $plan = $profile->buildResolvePlan(
            new CommandProfileSlotValuesVo(userPrompt: '[Задача]: task'),
        );

        $items = $plan->getItems();
        self::assertCount(7, $items);

        self::assertFalse($items[0]->isSlotElement(), 'executable is an external element');
        self::assertSame('pi', $items[0]->getExternalElement());
        self::assertFalse($items[3]->isSlotElement(), 'flag element passes as external');
        self::assertSame('-p', $items[3]->getExternalElement());
        self::assertTrue($items[4]->isSlotElement(), 'user prompt slot element is pre-substituted');
        self::assertSame('[Задача]: task', $items[4]->getResolvedElement());
        self::assertFalse($items[5]->isSlotElement(), 'authored element passes as external for @file resolve');
        self::assertSame('@notes.txt', $items[5]->getExternalElement(), 'external element carries the authored string');
        self::assertSame('plain', $items[6]->getExternalElement());
    }

    #[Test]
    public function buildResolvePlanDoesNotDelegateEmbeddedSlotElement(): void
    {
        $profile = new CommandProfileVo(['@user-prompt=extra']);

        $plan = $profile->buildResolvePlan(
            new CommandProfileSlotValuesVo(userPrompt: 'PROMPT'),
        );

        $items = $plan->getItems();
        self::assertCount(1, $items);
        self::assertTrue($items[0]->isSlotElement(), 'embedded slot element must be substituted, not delegated');
        self::assertSame('PROMPT=extra', $items[0]->getResolvedElement());
    }

    #[Test]
    public function buildResolvePlanRejectsSlotWithoutValue(): void
    {
        // Слот без переданного значения в плане... недостижим: план строго strict —
        // слот без значения в профиле отклоняется до сборки.
        $profile = new CommandProfileVo(['@user-prompt']);

        $this->expectException(InvalidCommandProfileException::class);
        $this->expectExceptionMessage('no resolvable value');

        $profile->buildResolvePlan(new CommandProfileSlotValuesVo());
    }

    #[Test]
    public function buildResolvePlanStillFailsOnDuplicateUserPrompt(): void
    {
        // Контрактный тест Should Have: guard-инвариант единственного
        // @user-prompt — внутри КАЖДОГО публичного сценария, включая план резолва.
        $profile = new CommandProfileVo(['pi', '@user-prompt', '--x=@user-prompt']);

        $this->expectException(InvalidCommandProfileException::class);
        $this->expectExceptionMessage('must contain the @user-prompt slot at most once, got 2 occurrences');

        $profile->buildResolvePlan(new CommandProfileSlotValuesVo(userPrompt: 'prompt'));
    }

    #[Test]
    public function resolvePlanItemGettersRejectWrongCategory(): void
    {
        $externalItem = CommandProfileResolvePlanItemVo::createExternalElement('@notes.txt');

        $this->expectException(\LogicException::class);
        $externalItem->getResolvedElement();
    }

    #[Test]
    public function resolvePlanItemExternalGetterRejectsSlotItem(): void
    {
        $slotItem = CommandProfileResolvePlanItemVo::createSlotElement('resolved');

        $this->expectException(\LogicException::class);
        $slotItem->getExternalElement();
    }

    // ──── resolveSlotsEnsuringDelivery: ENSURE_DELIVERY (exact-or-append) ──

    #[Test]
    public function ensuringDeliverySubstitutesWhenMarkerPresent(): void
    {
        $profile = new CommandProfileVo(['pi', '--mode', 'json', '--system-prompt', '@system-prompt']);

        $resolved = $profile->resolveSlotsEnsuringDelivery(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md'),
            'pi',
        );

        self::assertSame(['pi', '--mode', 'json', '--system-prompt', '/tmp/base.md'], $resolved);
    }

    #[Test]
    public function ensuringDeliverySubstitutesEmbeddedMarker(): void
    {
        // Подстановка — substring-семантика: встроенная форма маркера тоже вхождение.
        $profile = new CommandProfileVo(['pi', '--system-prompt=@system-prompt']);

        $resolved = $profile->resolveSlotsEnsuringDelivery(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md'),
            'pi',
        );

        self::assertSame(['pi', '--system-prompt=/tmp/base.md'], $resolved);
    }

    #[Test]
    public function ensuringDeliveryAppendsPiPairWhenMarkerAbsent(): void
    {
        $profile = new CommandProfileVo(['pi', '--mode', 'json']);

        $resolved = $profile->resolveSlotsEnsuringDelivery(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md'),
            'pi',
        );

        self::assertSame(['pi', '--mode', 'json', '--system-prompt', '/tmp/base.md'], $resolved);
    }

    #[Test]
    public function ensuringDeliveryAppendsCodexPairWhenMarkerAbsent(): void
    {
        // Флаг доставки по runner-контракту: codex — `-c model_instructions_file="<путь>"`.
        $profile = new CommandProfileVo(['codex', 'exec', '--full-auto']);

        $resolved = $profile->resolveSlotsEnsuringDelivery(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md'),
            'codex',
        );

        self::assertSame(
            ['codex', 'exec', '--full-auto', '-c', 'model_instructions_file="/tmp/base.md"'],
            $resolved,
        );
    }

    #[Test]
    public function ensuringDeliveryEscapesCodexAppendValueWithToml(): void
    {
        // Значение append-слота при codex — СЫРОЕ содержимое: TOML-экранирование
        // выполняется внутри модуля (единственная реализация).
        $profile = new CommandProfileVo(['codex', '-c', 'developer_instructions="@append-system-prompt"']);

        $resolved = $profile->resolveSlotsEnsuringDelivery(
            new CommandProfileSlotValuesVo(appendSystemPrompt: "Role \"text\"\nnext line"),
            'codex',
        );

        self::assertSame(
            ['codex', '-c', 'developer_instructions="Role \\"text\\"\\nnext line"'],
            $resolved,
        );
    }

    #[Test]
    public function ensuringDeliveryKeepsPiAppendValueAsPath(): void
    {
        // Значение append-слота при pi — путь (без экранирования).
        $profile = new CommandProfileVo(['pi', '--append-system-prompt', '@append-system-prompt']);

        $resolved = $profile->resolveSlotsEnsuringDelivery(
            new CommandProfileSlotValuesVo(appendSystemPrompt: '/tmp/role.md'),
            'pi',
        );

        self::assertSame(['pi', '--append-system-prompt', '/tmp/role.md'], $resolved);
    }

    #[Test]
    public function ensuringDeliveryPassesThroughSlotsWithoutValues(): void
    {
        // Слоты без значения проходят сквозь без изменений (downstream-раннер):
        // литерал слота без переданного значения сохраняется; слот С переданным
        // значением без маркера в команде доставляется парой (ENSURE_DELIVERY).
        $profile = new CommandProfileVo(['pi', '--mode', 'json', '@user-prompt']);

        $resolved = $profile->resolveSlotsEnsuringDelivery(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md'),
            'pi',
        );

        self::assertSame(
            ['pi', '--mode', 'json', '@user-prompt', '--system-prompt', '/tmp/base.md'],
            $resolved,
            'valueless slot stays for downstream runner; valued slot delivered as appended pair',
        );
    }

    #[Test]
    public function ensuringDeliveryAppendedPairIsNotRescanned(): void
    {
        // Дописанная пара добавляется ПОСЛЕ подстановки и не пересканируется:
        // значение с литералом другого слота сохраняется дословно.
        $profile = new CommandProfileVo(['pi', '--mode', 'json']);

        $resolved = $profile->resolveSlotsEnsuringDelivery(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/@user-prompt.md'),
            'pi',
        );

        self::assertSame(['pi', '--mode', 'json', '--system-prompt', '/tmp/@user-prompt.md'], $resolved);
    }

    #[Test]
    public function ensuringDeliveryStillFailsOnDuplicateUserPrompt(): void
    {
        // Guard-инвариант единственного @user-prompt — внутри сценария доставки.
        $profile = new CommandProfileVo(['pi', '@user-prompt', '--x=@user-prompt']);

        $this->expectException(InvalidCommandProfileException::class);
        $this->expectExceptionMessage('must contain the @user-prompt slot at most once, got 2 occurrences');

        $profile->resolveSlotsEnsuringDelivery(
            new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md'),
            'pi',
        );
    }

    #[Test]
    public function ensuringDeliveryRejectsUnknownRunner(): void
    {
        // Флаг доставки определён только для известных runner-контрактов модуля.
        $profile = new CommandProfileVo(['claude', '--mode', 'json']);

        try {
            $profile->resolveSlotsEnsuringDelivery(
                new CommandProfileSlotValuesVo(systemPrompt: '/tmp/base.md'),
                'claude',
            );
            self::fail('unknown runner must fail');
        } catch (InvalidCommandProfileException $e) {
            self::assertSame('Unknown runner "claude" for command profile slot delivery.', $e->getMessage());
            self::assertNull($e->slotName);
        }
    }

    #[Test]
    public function ensuringDeliveryRejectsPairDeliveryForNonSystemSlots(): void
    {
        // Append- и user-слоты доставляются только подстановкой: переданное
        // значение при отсутствии маркера — fail-fast slotNotDeliverable (пара
        // не дописывается; слот без переданного значения проходит сквозь —
        // доставляет downstream-раннер).
        $profile = new CommandProfileVo(['pi', '--mode', 'json']);

        $this->expectException(InvalidCommandProfileException::class);
        $this->expectExceptionMessage('delivered by substitution only');

        $profile->resolveSlotsEnsuringDelivery(
            new CommandProfileSlotValuesVo(userPrompt: 'prompt'),
            'pi',
        );
    }
}
