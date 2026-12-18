---
type: chore
created: 2026-12-18 15:12:00 UTC (1797606720)
due: 
started: 2026-12-18 15:37:43 UTC (1797608263)
completed: 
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
pr: 
status: in_progress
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
`grep` по `src/Module/*/Domain/Factory/` не находит голых `new InvalidArgumentException`; все доменные исключения модулей реализуют `DomainExceptionInterface`; `@throws` в VO указывают интерфейсы; catch-контракты и тесты не сломаны; `make check` зелёный.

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
- [ ] **R1.** 9 голых `new InvalidArgumentException(...)` в `ChainDefinition/Domain/Factory/*` заменены на `InvalidChainDefinitionException` (сообщения/условия не меняются); `use InvalidArgumentException` в этих файлах удалён, `@throws` актуализирован.
- [ ] **R2.** `InvalidCommandProfileException` и `InvalidFallbackConfigException` реализуют `DomainExceptionInterface`; текущие родители (`\InvalidArgumentException`) и существующие интерфейсы (`ChainConfigExceptionInterface`) сохранены.
- [ ] **R3.** `@throws` в `CommandProfileVo` (7 мест), `FallbackConfigVo`, `RepoSlugVo` указывают интерфейс, а не класс.
- [ ] **R4.** Анализ catch-сайтов до правок: ни один внешний перехват не расширен и не потерян; тесты обновлены/добавлены по необходимости.
- [ ] **R5.** `make check` — зелёный.

### 🟡 Желательно (Should Have)
- [ ] **S1.** Контракт-тест на `DomainExceptionInterface` для `InvalidCommandProfileException`/`InvalidFallbackConfigException` (по образцу контракт-тестов PR #595).
- [ ] **S2.** PHPDoc классов/методов актуализирован по факту (интерфейс в `@throws`).

### ⚫ Won't Have (Не будем делать)
- Не менять иерархию наследования `\InvalidArgumentException` → другой базовый класс (ломает catch-контракты и тесты).
- Не трогать `\LogicException` в VO и прочие исключения вне списка.
- Не создавать новые категорийные интерфейсы.

## 4. План реализации (Implementation Plan)

*Заполняется исполнителем перед стартом. Ориентир:*

1. [ ] R4: grep catch-сайтов `InvalidArgumentException`, `ChainConfigExceptionInterface`, `InvalidCommandProfileException`, `InvalidFallbackConfigException` — карта до правок.
2. [ ] R1: замена 9 throw в фабриках ChainDefinition на `InvalidChainDefinitionException`.
3. [ ] R2: добавить `implements DomainExceptionInterface` двум исключениям; проверить deptrac/слои.
4. [ ] R3: `@throws` в трёх VO → интерфейс (`DomainExceptionInterface`/`ChainConfigExceptionInterface` — по контексту конвенции).
5. [ ] R4/S1: тесты и контракт-тесты; `make check`.

## 5. Критерии приёмки (Definition of Done)

- [ ] `grep -rn "new InvalidArgumentException" src/Module/ChainDefinition/Domain/Factory/` — пусто.
- [ ] `InvalidCommandProfileException` и `InvalidFallbackConfigException` реализуют `DomainExceptionInterface` (проверено контракт-тестами).
- [ ] `@throws` в `CommandProfileVo`, `FallbackConfigVo`, `RepoSlugVo` — интерфейсы.
- [ ] catch-контракты сохранены (карта в плане/PR), тесты зелёные.
- [ ] `make check` — зелёный.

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
