# ADR-006: Композиция стратегий выполнения (ExecutionStrategy Composition)

| Поле        | Значение                                             |
|-------------|------------------------------------------------------|
| Статус      | Принято (дополнено 2026-12-15: обязательный `int $complexity` в `execute()`) |
| Дата        | 2026-04-29 (дополнено 2026-12-15)                                          |
| Автор       | Архитектор (Гэндальф)                                |
| Участники   | Гэндальф, Локи, Левша, Шерлок                       |
| Источник    | Brainstorm-сессия: декомпозиция модуля Orchestrator   |

## Контекст

`OrchestrateChainCommandHandler` (328 строк) содержит два поведенческих пути: выполнение `static-chain` (C1) и выполнение `dynamic-loop` (C4). Выбор пути реализован через проверки `isDynamic()` в 5 точках кода. Динамический путь занимает ~170 строк и превращает CommandHandler в божественный объект (God object), объединяющий диспетчеризацию, оркестрацию и обработку ошибок.

Текущие проблемы:

1. **Switch-точки:** 5 мест с `isDynamic()` растут линейно с каждой новой стратегией выполнения (conditional branching, параллельное выполнение, sub-agents).
  2. **Божественный объект CommandHandler (God object):** 328 строк, 2 совершенно разных поведенческих пути в одном классе. При добавлении conditional branching количество путей вырастет до 3, и handler станет нечитаемым.
3. **Roadmap-тренды:** анализ 16 AI-agent фреймворков (Archon, Agno, Mastra AI) показывает паттерн движка рабочих процессов (workflow engine) с типизированными стратегиями выполнения.

## Решение

Применить паттерн **«Стратегия + Композиция» (Strategy + Composition)**: выделить `ExecutionStrategyInterface` в Application-слое.

### Контракт ExecutionStrategyInterface

```php
interface ExecutionStrategyInterface
{
    public function execute(ChainDefinitionVo $chain, OrchestrateChainCommand $command): OrchestrateChainResultDto;
    public function resume(ChainDefinitionVo $chain, OrchestrateChainCommand $command): OrchestrateChainResultDto;
    public function supports(ChainDefinitionVo $chain): bool;
}
```

### Реализации

- **`StaticExecutionStrategy`** (C1): обёртка над `static-chain` execution (~2 часа реализации).
- **`DynamicExecutionStrategy`** (C4): обёртка над `dynamic-loop` path — `execute()` + `resume()` + `finalize` + маппингом DTO, 4 зависимости в конструкторе (~1–1.5 дня).

### CommandHandler → чистый диспетчер

`OrchestrateChainCommandHandler` переписывается как диспетчер (~30 строк):

```php
protected function handle(OrchestrateChainCommand $command): OrchestrateChainResultDto
{
    $chain = $this->chainLoader->load($command->chainName);
    $strategy = $this->resolveStrategy($chain);

    return $command->isResume
        ? $strategy->resume($chain, $command)
        : $strategy->execute($chain, $command);
}
```

### Симметричность resume()

`resume()` принимает `ChainDefinitionVo` — симметрично с `execute()`. Это устраняет `ChainLoaderInterface` из DI `DynamicExecutionStrategy` (4 зависимости вместо 5), поскольку `ChainDefinitionVo` передаётся через параметр, а не загружается внутри стратегии.

### Критерий реализации

Реализация откладывается до появления задачи на **conditional branching**. ADR фиксирует направление и контракт, чтобы предотвратить повторное обсуждение (re-litigation) и «ловушку отложенного рефакторинга» (стоимость введения стратегии при 3+ типах цепочек выше, чем при 2).

## Обоснование

> **Дополнение (2026-12-15):** контракт `execute()` изменён — добавлен обязательный
> параметр `int $complexity` (не nullable, без default): уровень резолвится
> `OrchestrateChainCommandHandler`'ом после guard'а границы Application и передаётся
> стратегиям типизированным аргументом; ниже границы Application not-null гарантирует
> сам тип, рантайм-защиты стратегий удалены по директиве владельца. Контракт `resume()`
> не менялся (уровень из состояния сессии — законный источник). Фактическое имя VO
> идентификации цепочки — `ExecutionChainInfoVo` (переименование при реализации;
> сниппет ниже сохранён как история). Детали — раздел
> [«Дополнение 2026-12-15: обязательный int $complexity в execute()»](#дополнение-2026-12-15-обязательный-int-complexity-в-execute).

| Критерий                      | Текущее состояние                        | После ExecutionStrategy                |
|-------------------------------|------------------------------------------|----------------------------------------|
| Switch-точки                  | 5 проверок `isDynamic()`                 | 0 (стратегия определяется через `supports()`) |
| CommandHandler размер         | 328 строк, божественный объект (God object)        | ~30 строк, чистый диспетчер           |
| Добавление новой стратегии    | Редактирование handler + 5 switch-точек  | Новый класс стратегии, 0 изменений handler |
| Зависимости `DynamicStrategy`   | 5 (включая ChainLoaderInterface)         | 4 (ChainDefinitionVo через параметр)  |
| Тестируемость                 | Интеграционный тест 1095 строк           | Unit-тесты на каждую стратегию отдельно |

## Последствия

### Положительные

- **Принцип открытости/закрытости (OCP):** новые стратегии (conditional branching, параллельное выполнение) добавляются без изменения существующего кода.
- CommandHandler становится читаемым (~30 строк), ответственность — только диспетчеризация.
- Каждая стратегия тестируется изолированно, без mock-наворотов 1095-строчного интеграционного теста.
- Симметричность `resume()` и `execute()` снижает количество DI-зависимостей в DynamicExecutionStrategy.

### Отрицательные

- Отложенная реализация означает, что switch-точки и божественный объект (God object) сохраняются до триггера (conditional branching).
- Существующий интеграционный тест CommandHandler (1095 строк) потребует разделения/адаптации при реализации.

### Риски

- Если conditional branching появится раньше, чем ожидается, стоимость реализации растёт за счёт параллельного рефакторинга. Митигируется фиксацией контракта в данном ADR.

## Альтернативы

1. **Наследование (типовая иерархия):** `ChainDefinition (abstract) → StaticChainDefinition / DynamicChainDefinition`. Отвергнуто — хрупкий базовый класс (fragile base class) при каждом новом подклассе. Гэндальф отозвал предложение после анализа roadmap-фич (раунд 5).

2. **Теговое/дискриминированное объединение (tagged/discriminated union):** тип-сумма для ChainDefinition. Отвергнуто — PHP не поддерживает `tagged union` нативно. Эмуляция через enum + VO добавляет сложность без пользы (benefit).

3. **«Ждать 3-ю стратегию»:** не рефакторить до появления conditional branching. Отвергнуто — «ловушка отложенного рефакторинга» (Шерлок, раунд 18): при 3 стратегиях стоимость выше из-за большего радиуса последствий (blast radius). ADR фиксирует направление сейчас, реализация — по триггеру.

4. **Полностью плагинная архитектура (full plugin architecture):** реестр стратегий с конфигурацией, хуками событий и промежуточными слоями (event hooks, middleware). Отвергнуто — избыточное усложнение (overengineering) для текущих потребностей, нет потребителя.

## Дополнение 2026-12-15: обязательный `int $complexity` в `execute()`

### Контекст дополнения

Исходный контракт фиксировал `execute(ChainDefinitionVo $chain, OrchestrateChainCommand $command)` — без параметра уровня. При реализации инварианта «новый запуск ⇒ уровень задан» (2026-12-15, задача TASK-refactor-orchestration-complexity-invariants) в стратегиях появились рантайм-защиты `?? throw new LogicException(...)` на чтении `$command->complexity`. По директиве владельца «not null и не городить лишний код» защита ниже границы Application избыточна: если контракт типизирован `int`, гарантию выставляет сам язык (`\ArgumentCountError` при пропуске, `\TypeError` при `null`).

### Актуальный контракт

```php
interface ExecutionStrategyInterface
{
    /**
     * $complexity — уровень, резолвнутый OrchestrateChainCommandHandler'ом
     * после guard'а границы Application; ниже границы not-null гарантирует тип.
     */
    public function execute(
        ExecutionChainInfoVo $chainInfo,
        OrchestrateChainCommand $command,
        int $complexity,
    ): OrchestrateChainResultDto;

    public function resume(ExecutionChainInfoVo $chainInfo, OrchestrateChainCommand $command): OrchestrateChainResultDto;
    public function supports(ExecutionChainInfoVo $chainInfo): bool;
}
```

Уровень резолвится в handler'е один раз: guard (`MissingComplexityException`) первым действием отклоняет связку «новый запуск без уровня», после чего `execute()`-ветка передаёт `$command->complexity` типизированным аргументом. Дополнительный рантайм-код (assert, повторный if) не нужен.

### Мотивировка

- Инвариант «новый запуск ⇒ уровень задан» охраняется на границе Application guard'ом; ниже границы not-null гарантирует тип — проверки уровня языка не тестируются (тот же принцип, что у `RunAgentCommand`).
- Рантайм-защиты трёх стратегий удалены вместе с дублированным текстом отказа (риск расхождения копий).
- Контракт `resume()` не менялся: двухпараметрическая сигнатура, уровень берётся из состояния сессии (`$command->complexity ?? $state->getComplexity()` в `DynamicExecutionStrategy`) — законный источник, не запасной вариант.
- Фактическое имя VO идентификации цепочки — `ExecutionChainInfoVo`; имя `ChainDefinitionVo` в исходном сниппете выше сохранено как история документа.
