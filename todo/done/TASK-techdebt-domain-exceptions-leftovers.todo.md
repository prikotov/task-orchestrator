---
type: chore
created: 2026-12-18 15:12:00 UTC (1797606720)
due: 
started: 2026-12-18 15:37:43 UTC (1797608263)
completed: 2026-12-18 16:59:45 UTC (1797613185)
cancelled: 
value: V2
complexity: C2
priority: P3
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Тимлид Алекс (pi@glm-5.3-flash~max)
assignee: Бэкендер Левша (pi@glm-5.3-flash~max)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/techdebt-domain-exceptions-leftovers
pr: https://github.com/prikotov/task-orchestrator/pull/597
status: done
---

# TASK-techdebt-domain-exceptions-leftovers: Закрыть остатки контракта исключений в Domain (фабрики и VO)

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
После PR #595 VO пяти модулей переведены на `DomainExceptionInterface`, но в Domain-слое остались места, нарушающие конвенцию `exception.md`:
(a) 9 голых `\InvalidArgumentException` в фабриках `ChainDefinition` (`ChainStepFactory` — 5, `ChainDefinitionFactory` — 4);
(b) `InvalidCommandProfileException` (AgentRunner) и `InvalidFallbackConfigException` (ChainDefinition) не реализуют `DomainExceptionInterface` — у первого нет проектного интерфейса вовсе;
(c) в `@throws` трёх VO (`CommandProfileVo`, `FallbackConfigVo`, `RepoSlugVo`) указаны **классы** исключений вместо **интерфейсов** — конвенция требует интерфейсы в непрезентационных слоях.

### Варианты или путь решения (Solution Sketch)
Фабрики `ChainDefinition` переводятся на уже существующий `InvalidChainDefinitionException` (реализует `DomainExceptionInterface`, создан в PR #595). `InvalidCommandProfileException` и `InvalidFallbackConfigException` реализуют `DomainExceptionInterface` с сохранением текущих родителей и существующих интерфейсов/контрактов. `@throws` в трёх VO приводится к интерфейсам.

### Ожидаемый результат (Expected Result)
`grep` по `src/Module/*/Domain/Factory/` не находит голых `new InvalidArgumentException`; `InvalidCommandProfileException` и `InvalidFallbackConfigException` реализуют `DomainExceptionInterface` (остальные доменные исключения модулей сознательно вне scope — см. «Границы»); `@throws` в затронутых VO и фабриках указывают интерфейсы; catch-контракты и тесты не сломаны; `make check` зелёный.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> Как разработчик, я хочу, чтобы весь Domain-слой (включая фабрики и VO-контракты) следовал единому контракту исключений (`DomainExceptionInterface`, `@throws` интерфейсом), чтобы код зависел от категории ошибки, а не от реализации.

### Цель по SMART (Goal)
Устранить остатки нарушения `exception.md` в Domain-слое трёх модулей (ChainDefinition, AgentRunner, GitIdentity) к 2026-12-18, сохранив все catch-контракты и зелёный `make check`.

## 2. Контекст и Границы (Context and Scope)

* **Где делаем:**
  - `src/Module/ChainDefinition/Domain/Factory/ChainStepFactory.php` (5 голых IAE), `ChainDefinitionFactory.php` (4);
  - `src/Module/AgentRunner/Domain/Exception/InvalidCommandProfileException.php`, `src/Module/ChainDefinition/Domain/Exception/InvalidFallbackConfigException.php`;
  - `@throws` в `src/Module/AgentRunner/Domain/ValueObject/CommandProfileVo.php` (7 мест), `src/Module/ChainDefinition/Domain/ValueObject/FallbackConfigVo.php`, `src/Module/GitIdentity/Domain/ValueObject/RepoSlugVo.php`.
* **Прецедент:** PR #595 (`TASK-techdebt-vo-exceptions-domain-contract`) — `InvalidChainDefinitionException extends \InvalidArgumentException implements DomainExceptionInterface`; `GitIdentityException implements DomainExceptionInterface`.
* **Ключевой риск:** `InvalidFallbackConfigException` уже реализует `ChainConfigExceptionInterface`; его catch-сайты (`ValidateChainConfigQueryHandler` и др.) не должны начать перехватывать VO-ошибки — расширение за счёт `DomainExceptionInterface` безопасно, а вот перенос/смена иерархии — нет. `InvalidCommandProfileException` наследует `\InvalidArgumentException` ради совместимости с раннерами — родитель сохраняется, добавляется только интерфейс.
* **Границы (Out of Scope):**
  - `\LogicException` в VO (SPL, без проектного интерфейса) — отдельно;
  - остальные исключения вне перечисленных модулей/мест;
  - изменение сообщений и условий валидации;
  - правка конвенций.

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [x] **R1.** 9 голых `new InvalidArgumentException(...)` в `ChainDefinition/Domain/Factory/*` заменены на `InvalidChainDefinitionException` (сообщения/условия не меняются); `use InvalidArgumentException` в этих файлах удалён, `@throws` актуализирован.
- [x] **R2.** `InvalidCommandProfileException` и `InvalidFallbackConfigException` реализуют `DomainExceptionInterface`; текущие родители (`\InvalidArgumentException`) и существующие интерфейсы (`ChainConfigExceptionInterface`) сохранены.
- [x] **R3.** `@throws` в `CommandProfileVo` (7 мест), `FallbackConfigVo`, `RepoSlugVo` указывают интерфейс, а не класс.
- [x] **R4.** Анализ catch-сайтов до правок: ни один внешний перехват не расширен и не потерян; тесты обновлены/добавлены по необходимости.
- [x] **R5.** `make check` — зелёный.

### 🟡 Желательно (Should Have)
- [x] **S1.** Контракт-тест на `DomainExceptionInterface` для `InvalidCommandProfileException`/`InvalidFallbackConfigException` (по образцу контракт-тестов PR #595).
- [x] **S2.** PHPDoc классов/методов актуализирован по факту (интерфейс в `@throws`).

### ⚫ Won't Have (Не будем делать)
- Не менять иерархию наследования `\InvalidArgumentException` → другой базовый класс (ломает catch-контракты и тесты).
- Не трогать `\LogicException` в VO и прочие исключения вне списка.
- Не создавать новые категорийные интерфейсы.

## 4. План реализации (Implementation Plan)

*Заполнен исполнителем (Бэкендер Левша) перед стартом (Reverse Briefing), 2026-12-18.*

**R4 — карта catch-сайтов до правок (grep по src/, apps/, tests/):**

| Сайт | Что ловит | Влияние правок |
| :--- | :--- | :--- |
| `apps/console/.../OrchestrateCommand.php:169`, `RunCommand.php:89` + 3 integration / 5 unit-тестов | `InvalidArgumentException` | Без изменений: `InvalidChainDefinitionException` и оба исключения сохраняют родителя IAE (instanceof-совместимость) |
| `AgentRunner/Application/.../ResolveSlotsQueryHandler.php:76` | `InvalidCommandProfileException` (класс) | Без изменений: имя класса не меняется, добавляется только интерфейс |
| `ChainDefinition/Application/.../ValidateChainConfigQueryHandler.php:54,90` | `ChainConfigExceptionInterface` | Без изменений: `InvalidFallbackConfigException` сохраняет этот интерфейс |
| `catch (DomainExceptionInterface)` | — | **В кодовой базе отсутствует** — добавление `implements` двум исключениям не может расширить ни один перехват |
| `FallbackConfigVoTest`, `CommandProfileVoTest`, тесты фабрик | `expectException(...)` | Остаются валидными (родители/классы сохранены) |

Вывод R4: расширение `implements DomainExceptionInterface` безопасно; перенос/смена иерархии не выполняется (Won't Have).

**Выбор интерфейсов для `@throws` (R3, наиболее специфичный по контексту):**

* `CommandProfileVo` → `DomainExceptionInterface` — единственный категорийный интерфейс
  `InvalidCommandProfileException` (модульного интерфейса в AgentRunner нет); прецедент —
  `ChainExecution/ConditionExpressionVo` из PR #595;
* `FallbackConfigVo` → `ChainConfigExceptionInterface` — наиболее специфичный модульный
  интерфейс конфигурации цепочек; его ловит `ValidateChainConfigQueryHandler` (контракт потребителя);
* `RepoSlugVo` → `DomainExceptionInterface` — `InvalidConfigurationException` наследует
  `GitIdentityException` (класс, не интерфейс); проектный интерфейс в дереве один.

Шаги:

1. [x] R4: карта catch-сайтов (таблица выше) — расширений/потерь перехвата нет.
2. [x] R1: замена 9 throw в фабриках ChainDefinition на `InvalidChainDefinitionException` (+ импорт, + `@throws` в PHPDoc).
3. [x] R2: добавить `implements DomainExceptionInterface` двум исключениям (родители и `ChainConfigExceptionInterface` сохранены); deptrac — зависимость Domain от `Common\Exception` уже легальна (прецедент PR #595).
4. [x] R3: `@throws` в трёх VO → интерфейсы (выбор — таблица выше).
5. [x] S1/S2: контракт-тесты двух исключений по образцу PR #595; `make check` — зелёный.

## 5. Критерии приёмки (Definition of Done)

*Актуализировано исполнителем по факту реализации, 2026-12-18:*

- [x] `grep -rn "new InvalidArgumentException" src/Module/ChainDefinition/Domain/Factory/` — пусто (9 throw заменены на `InvalidChainDefinitionException`, импорт IAE удалён, `@throws` актуализированы).
- [x] `InvalidCommandProfileException` и `InvalidFallbackConfigException` реализуют `DomainExceptionInterface` (проверено контракт-тестами `InvalidCommandProfileExceptionTest` и `InvalidFallbackConfigExceptionTest`; родители IAE и `ChainConfigExceptionInterface` сохранены).
- [x] `@throws` в `CommandProfileVo` (7), `FallbackConfigVo` (→ `ChainConfigExceptionInterface`), `RepoSlugVo` (→ `DomainExceptionInterface`) — интерфейсы.
- [x] catch-контракты сохранены (карта в плане; `catch (DomainExceptionInterface)` в кодовой базе отсутствует — расширений/потерь перехвата нет), тесты зелёные: 2166 tests / 7487 assertions, 2 skipped (существующие пропуски).
- [x] `make check` — зелёный (PHPStan, Psalm, PHPCS, Deptrac, PHPUnit — OK; validate-language — warning mode по существующим файлам docs/releases).

## 6. Самопроверка (Verification)

```bash
grep -rn "new InvalidArgumentException" src/Module/ChainDefinition/Domain/Factory/
grep -rn "@throws" src/Module/AgentRunner/Domain/ValueObject/CommandProfileVo.php src/Module/ChainDefinition/Domain/ValueObject/FallbackConfigVo.php src/Module/GitIdentity/Domain/ValueObject/RepoSlugVo.php
make check
```

## 7. Риски и зависимости (Risks and Dependencies)
- **Риск:** тестовые `expectException(InvalidArgumentException::class)` — остаются валидными при сохранении родителя IAE.
- **Риск:** расширение перехвата `catch (DomainExceptionInterface)` в существующих обработчиках — проверить карту R4.
- **Зависимостей нет.**

## 8. Источники (Sources)
- Отчёт ревью PR #595: `docs/agents/reports/code-reviewer-backend/2026-12-18_21-22_vo-exceptions-domain-contract-review.md` (наблюдения вне scope: голые IAE в фабриках, `InvalidCommandProfileException`, `@throws` классом).
- Конвенция: `docs/conventions/core-patterns/exception.md`.

## 9. Комментарии (Comments)

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-18 15:12:00 UTC (1797606720) | Тимлид Алекс (pi@glm-5.3-flash~max) | Создание задачи |
| 2026-12-18 16:36:22 UTC (1797611782) | Бэкендер Левша (pi@glm-5.3-flash~max) | Реализация R1–R5, S1–S2 и доработка по ревью Пуаро (2026-12-18_23-23): 9 голых IAE фабрик ChainDefinition → `InvalidChainDefinitionException` (сообщения без изменений); оба исключения → `implements DomainExceptionInterface`; `@throws` фабрик → интерфейсы `DomainExceptionInterface`/`ChainConfigExceptionInterface` (N-1, включая предсуществующие строки `InvalidFixIterationsException`); 9 ожиданий фабричных тестов → `InvalidChainDefinitionException::class` (N-2); PHPDoc `InvalidChainDefinitionException` (класс фабричный, `ChainConfigExceptionInterface` намеренно не реализует) и `ChainDefinitionFactory` (оба типа) (N-3); `@throws` конструктора `RepoSlugVo` и причина `nonListCommand` в `FallbackConfigVo` (N-4); контракт-тесты двух исключений (S1); §0 приведён к факту, чекбоксы отмечены (P-2); catch-карта (R4) без расширений/потерь перехвата; `make check` зелёный |
