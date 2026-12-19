<?php

declare(strict_types=1);

namespace TaskOrchestrator\Common\Module\AgentRunner\Domain\ValueObject;

use TaskOrchestrator\Common\Exception\DomainExceptionInterface;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Enum\CommandProfileSlotEnum;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Enum\SlotResolvePolicyEnum;
use TaskOrchestrator\Common\Module\AgentRunner\Domain\Exception\InvalidCommandProfileException;

/**
 * Value Object командного профиля роли: слот-контракт подстановки именованных
 * слотов в CLI-команду запуска агента (дом — модуль AgentRunner, docs/guide/roles.md).
 *
 * Профиль — полная CLI-команда (argv-массив) с необязательными именованными
 * слотами ({@see CommandProfileSlotEnum}). Единый дом правил контракта для всех
 * потребителей (PHP-раннеры pi/codex — напрямую как свой Domain; внешние
 * потребители — через Application API модуля ResolveSlotsQuery; bash-копия в
 * watch-subagent.sh неизбежна и закреплена тестами-шпильками).
 *
 * Правила контракта:
 *
 * - скан слотов — substring-семантика: слот распознаётся в целом элементе argv
 *   и во встроенных формах (`--system-prompt=@system-prompt`); подставляются
 *   ВСЕ вхождения; один элемент может нести несколько разных слотов;
 * - место скана — авторский профиль ДО любых подстановок; подстановки не
 *   пересканируются (однопроходная сборка): литерал слота в подставленном
 *   значении (содержимое файла роли, путь, промпт) не считается вхождением
 *   и сохраняется дословно;
 * - guard-инвариант единственного `@user-prompt` (по вхождениям, не элементам)
 *   проверяется внутри КАЖДОГО публичного сценария и не обходится им: повтор —
 *   fail-fast до запуска (промпт был бы продублирован);
 * - политики резолва ({@see SlotResolvePolicyEnum}): strict — дополнительно
 *   fail-fast на слот без резолвнутого значения (литерал не уходит в CLI);
 *   softPreservingLiterals — слот без значения остаётся литералом (семантика
 *   codex-раннера, осознанное отступление — §9.2 задачи
 *   TASK-techdebt-slot-contract-component); низкоуровневые guard/scan-композиции
 *   приватны — публичны только сценарии полного прохода;
 * - приоритет именованных слотов над резолвом «@файл → содержимое» — предикат
 *   {@see self::elementContainsAnySlot()}: файл с именем `user-prompt` в рабочей
 *   директории не перехватывает слот; сборка из непересекающихся источников —
 *   типизированный план {@see self::buildResolvePlan()} (без callable и I/O);
 * - доставка значения в команду — формула ENSURE_DELIVERY
 *   ({@see self::resolveSlotsEnsuringDelivery()}, exact-or-append): точное
 *   наличие маркера в команде → подстановка значения, маркера нет — дописывание
 *   пары «флаг + значение»; маркер и флаг типизированы
 *   ({@see CommandProfileSlotEnum}, таблица «тип → маркер → флаг → семантика»
 *   в его PHPDoc) и живут только в компоненте.
 *
 * Value-семантика слота `@append-system-prompt` (путь к файлу | TOML-
 * экранированное содержимое) — runner-специфичный контракт: стратегии значения
 * — {@see AppendPromptSlotValueVo}; при ENSURE_DELIVERY по runner=codex
 * экранирование выполняется внутри модуля над сырым содержимым.
 *
 * VO намеренно не знает источники значений слотов (runnerArgs, файловая
 * система, промпты запроса) и не выполняет I/O: источники и доставка промпта
 * без слота — ответственность потребителя.
 */
final readonly class CommandProfileVo
{
    /**
     * Профиль в виде list (авторские элементы по порядку): ассоциативный вход
     * нормализуется array_values в конструкторе.
     *
     * @var list<string>
     */
    private array $command;

    /**
     * @param array<string> $command авторский профиль роли (до любых подстановок)
     */
    public function __construct(array $command)
    {
        $this->command = array_values($command);
    }

    /**
     * Возвращает авторский профиль роли (до любых подстановок).
     *
     * @return list<string>
     */
    public function getCommand(): array
    {
        return $this->command;
    }

    /**
     * Содержит ли профиль слот в любом месте любого элемента (substring-семантика).
     *
     * Публичный read-предикат для runner-специфичных решений потребителя
     * (подавление пар из runnerArgs, позиционная доставка промпта).
     */
    public function containsSlot(CommandProfileSlotEnum $slot): bool
    {
        foreach ($this->command as $element) {
            if (str_contains($element, $slot->value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Подстановка слотов по скану авторского профиля с явной политикой резолва.
     *
     * Guard-инварианты внутри сценария: повтор `@user-prompt` — всегда;
     * слот без резолвнутого значения — при strict (литерал не уходит в CLI).
     * Однопроходная подстановка: место скана — АВТОРСКИЙ профиль, до любых
     * подстановок (правило docs/guide/roles.md); подставленные значения
     * физически не пересканируются — литерал слота в подставленном значении
     * сохраняется дословно.
     *
     * @return list<string> команда после подстановки всех вхождений всех слотов
     *
     * @throws DomainExceptionInterface нарушен guard-инвариант политики
     */
    public function resolveSlots(CommandProfileSlotValuesVo $values, SlotResolvePolicyEnum $policy): array
    {
        $this->assertSlotOccursAtMostOnce(CommandProfileSlotEnum::userPrompt);

        if ($policy === SlotResolvePolicyEnum::strict) {
            $this->assertSlotsResolvable($values);
        }

        return $this->substituteSlots($values);
    }

    /**
     * Типизированный план резолва для сборки из двух непересекающихся
     * источников (сценарий pi-раннера). Политика — строго strict.
     *
     * Слот-элементы (в любой форме встраивания) уже содержат все подстановки
     * по скану АВТОРСКОЙ строки; внешние элементы несут АВТОРСКУЮ строку ДО
     * любых подстановок — для внешнего резолва потребителя (например,
     * «@файл → содержимое»; файловое чтение и итоговая сборка argv — в
     * Infrastructure). Приоритет именованных слотов над внешним резолвом —
     * предикат {@see self::elementContainsAnySlot()}: подставленные значения
     * внешнему резолву не передаются, поэтому резолв не зависит от их формата
     * (промпт с previousContext вида "@notes.txt" файлом не подменяется).
     *
     * Guard-инварианты внутри сценария: повтор `@user-prompt` и слот без
     * резолвнутого значения (strict) — fail-fast до сборки.
     *
     * @throws DomainExceptionInterface нарушен guard-инвариант strict-политики
     */
    public function buildResolvePlan(CommandProfileSlotValuesVo $values): CommandProfileResolvePlanVo
    {
        $this->assertSlotOccursAtMostOnce(CommandProfileSlotEnum::userPrompt);
        $this->assertSlotsResolvable($values);

        $items = [];
        foreach ($this->command as $element) {
            $items[] = $this->elementContainsAnySlot($element)
                ? CommandProfileResolvePlanItemVo::createSlotElement($this->replaceScannedSlots($element, $values))
                : CommandProfileResolvePlanItemVo::createExternalElement($element);
        }

        return new CommandProfileResolvePlanVo($items);
    }

    /**
     * Формула ENSURE_DELIVERY (exact-or-append): слот с переданным значением
     * доставляется в команду — маркер найден (substring) → подстановка
     * всех вхождений, маркера нет → дописывание пары «флаг + значение» в конец
     * (только для слота с флагом в runner-контракте — см. ниже).
     * Флаг доставки выбирается по runner-контракту (таблица «тип → маркер →
     * флаг → семантика» — в PHPDoc {@see CommandProfileSlotEnum}); слоты без
     * переданного значения проходят сквозь без изменений (их резолв —
     * ответственность downstream-раннера); переданное значение слота без
     * флага при отсутствии маркера — fail-fast slotNotDeliverable, а не
     * пропуск.
     *
     * Значение append-слота при runner=codex трактуется как СЫРОЕ содержимое
     * и TOML-экранируется внутри модуля ({@see AppendPromptSlotValueVo} —
     * единственная реализация экранирования); при runner=pi — как путь.
     *
     * Guard-инвариант единственного `@user-prompt` — внутри сценария.
     *
     * @param string $runnerName имя runner-контракта (`pi`, `codex`)
     *
     * @return list<string> команда после доставки всех переданных значений
     *
     * @throws DomainExceptionInterface повтор `@user-prompt`, неизвестный runner
     *         или доставка парой недоставляемого слота
     */
    public function resolveSlotsEnsuringDelivery(CommandProfileSlotValuesVo $values, string $runnerName): array
    {
        $this->assertSlotOccursAtMostOnce(CommandProfileSlotEnum::userPrompt);

        $preparedValues = $this->prepareValuesForRunner($values, $runnerName);

        $substitutionValues = new CommandProfileSlotValuesVo();
        $appendedPairs = [];
        foreach ($preparedValues->providedSlots() as $slot) {
            $value = (string) $preparedValues->get($slot);

            if ($this->containsSlot($slot)) {
                $substitutionValues = $substitutionValues->with($slot, $value);
                continue;
            }

            $appendedPairs = [...$appendedPairs, ...$this->buildDeliveryPair($slot, $value, $runnerName)];
        }

        // Подстановка — soft-семантикой: слоты БЕЗ переданного значения проходят
        // сквозь (downstream-раннер); все ПЕРЕДАННЫЕ значения доставляются всегда
        // (подстановкой или дописыванием) — литерал предоставленного слота не остаётся.
        return [...$this->substituteSlots($substitutionValues), ...$appendedPairs];
    }

    /**
     * Содержит ли элемент argv какой-либо именованный слот (в любом месте строки).
     */
    private function elementContainsAnySlot(string $element): bool
    {
        foreach (CommandProfileSlotEnum::cases() as $slot) {
            if (str_contains($element, $slot->value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Fail-fast на повтор слота: профиль должен содержать слот не более одного
     * раза — по ВХОЖДЕНИЯМ, не элементам (подстановка внутри элемента и два
     * слота в одном элементе — тоже дубль). Скан — по авторскому профилю,
     * до любых подстановок.
     *
     * @throws DomainExceptionInterface слот встречается более одного раза
     *
     * @return int число вхождений слота в авторском профиле (1 — после успешной проверки)
     */
    private function assertSlotOccursAtMostOnce(CommandProfileSlotEnum $slot): int
    {
        $occurrences = $this->countSlotOccurrences($slot);

        if ($occurrences > 1) {
            throw InvalidCommandProfileException::duplicateSlot($slot->value, $occurrences);
        }

        return $occurrences;
    }

    /**
     * Fail-fast на слот без резолвнутого значения: литерал слота не уходит в CLI
     * (раннер получил бы, например, `--system-prompt '@system-prompt'`).
     *
     * @throws DomainExceptionInterface слот присутствует в профиле, но значение не резолвнуто
     */
    private function assertSlotsResolvable(CommandProfileSlotValuesVo $values): CommandProfileSlotValuesVo
    {
        foreach (CommandProfileSlotEnum::cases() as $slot) {
            if ($this->containsSlot($slot) && $values->get($slot) === null) {
                throw InvalidCommandProfileException::unresolvableSlot($slot->value);
            }
        }

        return $values;
    }

    /**
     * Число вхождений слота по всем элементам профиля (substring-семантика:
     * два слота в одном элементе — тоже два вхождения).
     */
    private function countSlotOccurrences(CommandProfileSlotEnum $slot): int
    {
        $occurrences = 0;
        foreach ($this->command as $element) {
            $occurrences += substr_count($element, $slot->value);
        }

        return $occurrences;
    }

    /**
     * Однопроходная подстановка слотов по скану авторского профиля.
     *
     * @return list<string> команда после подстановки всех вхождений всех слотов
     */
    private function substituteSlots(CommandProfileSlotValuesVo $values): array
    {
        $resolved = [];
        foreach ($this->command as $element) {
            $resolved[] = $this->replaceScannedSlots($element, $values);
        }

        return $resolved;
    }

    /**
     * Однопроходно заменяет вхождения слотов в строке авторского элемента.
     *
     * На каждой итерации ищется ближайшее вхождение любого слота с доступным
     * значением; найденное вхождение заменяется ровно один раз, скан
     * продолжается ПОСЛЕ него в исходной строке — подставленные значения не
     * пересканируются (структурный инвариант: строка скана не содержит
     * подстановок). Слот с null-значением пропускается — литерал остаётся.
     */
    private function replaceScannedSlots(string $element, CommandProfileSlotValuesVo $values): string
    {
        $result = '';
        $offset = 0;
        $length = strlen($element);

        while ($offset < $length) {
            $nextSlot = $this->findNextSlotOccurrence($element, $offset, $values);

            if ($nextSlot === null) {
                $result .= substr($element, $offset);
                break;
            }

            $slot = $nextSlot[0];
            $position = $nextSlot[1];
            $value = (string) $values->get($slot);

            $result .= substr($element, $offset, $position - $offset) . $value;
            $offset = $position + strlen($slot->value);
        }

        return $result;
    }

    /**
     * Ближайшее (по позиции от $offset) вхождение слота с резолвнутым значением;
     * null — вхождений нет.
     *
     * @return array{0: CommandProfileSlotEnum, 1: int}|null слот и позиция вхождения
     */
    private function findNextSlotOccurrence(
        string $element,
        int $offset,
        CommandProfileSlotValuesVo $values,
    ): ?array {
        $nextSlot = null;
        $nextPosition = null;
        foreach (CommandProfileSlotEnum::cases() as $slot) {
            if ($values->get($slot) === null) {
                continue;
            }
            $position = strpos($element, $slot->value, $offset);
            if ($position !== false && ($nextPosition === null || $position < $nextPosition)) {
                $nextSlot = $slot;
                $nextPosition = $position;
            }
        }

        if ($nextSlot === null || $nextPosition === null) {
            return null;
        }

        return [$nextSlot, $nextPosition];
    }

    /**
     * Runner-специфичная подготовка значений (семантика значений слотов —
     * runner-контракт модуля, см. таблицу в PHPDoc CommandProfileSlotEnum):
     * append-слот при codex — сырым содержимым, TOML-экранируется внутри
     * модуля; при pi и для остальных слотов значения проходят как есть.
     *
     * @throws DomainExceptionInterface неизвестный runner
     */
    private function prepareValuesForRunner(CommandProfileSlotValuesVo $values, string $runnerName): CommandProfileSlotValuesVo
    {
        $appendValue = $values->get(CommandProfileSlotEnum::appendSystemPrompt);

        $preparedAppendValue = match ($runnerName) {
            'pi' => $appendValue === null
                ? null
                : AppendPromptSlotValueVo::createFilePath($appendValue)->getValue(),
            'codex' => $appendValue === null
                ? null
                : AppendPromptSlotValueVo::createTomlEscapedContent($appendValue)->getValue(),
            default => throw InvalidCommandProfileException::unknownRunner($runnerName),
        };

        if ($preparedAppendValue === $appendValue) {
            return $values;
        }

        return $values->with(CommandProfileSlotEnum::appendSystemPrompt, $preparedAppendValue);
    }

    /**
     * Пара «флаг + значение» для доставки слота без маркера в команде
     * (формула ENSURE_DELIVERY). Флаг — по runner-контракту; слоты, не
     * доставляемые парой (append-промпт, user-промпт), — доменное исключение.
     *
     * @return list<string>
     *
     * @throws DomainExceptionInterface неизвестный runner или недоставляемый слот
     */
    private function buildDeliveryPair(CommandProfileSlotEnum $slot, string $value, string $runnerName): array
    {
        if ($slot !== CommandProfileSlotEnum::systemPrompt) {
            throw InvalidCommandProfileException::slotNotDeliverable($slot->value);
        }

        return match ($runnerName) {
            'pi' => ['--system-prompt', $value],
            'codex' => ['-c', sprintf('model_instructions_file="%s"', $value)],
            default => throw InvalidCommandProfileException::unknownRunner($runnerName),
        };
    }
}
