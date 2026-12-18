---
type: chore
created: 2026-12-18
value: V2
complexity: C3
priority: P3
depends_on:
epic:
author: Тимлид Алекс (pi@glm-5.3-flash~max)
assignee: Бэкендер Левша (pi@glm-5.3-flash~max)
branch: task/techdebt-vo-exceptions-domain-contract
pr: https://github.com/prikotov/task-orchestrator/pull/595
status: done
started: 2026-12-18 13:25:20 UTC (1797600320)
completed: 2026-12-18 14:46:16 UTC (1797605176)
---

# TASK-techdebt-vo-exceptions-domain-contract: Перевести VO модулей с голого `InvalidArgumentException` на категорийный контракт

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
35 VO-файлов пяти модулей (`AgentRole`, `AgentRunner`, `ChainDefinition`, `ChainExecution`,
`DynamicLoop`) — 95 вхождений — бросают голый `\InvalidArgumentException` при нарушении инвариантов.
Действующая
редакция конвенции `value-object.md` это прямо запрещает: «VO выбрасывает проектное исключение,
которое реализует `DomainExceptionInterface`; прямое `\InvalidArgumentException` использовать
запрещено». В проекте уже есть работающий шаблон решения — модуль GitIdentity (PR #590).

### Варианты или путь решения (Solution Sketch)
По шаблону GitIdentity (PR #590, пункт CR-2): базовое исключение модуля реализует
`TaskOrchestrator\Common\Exception\DomainExceptionInterface`; VO бросают модульное типизированное
исключение; catch-контракты сохраняются. Перед правками — анализ catch-сайтов каждого модуля
(голый IAE может ловиться шире, чем модульные исключения).

### Ожидаемый результат (Expected Result)
Ни один VO проекта не бросает голый `\InvalidArgumentException`; каждый модуль имеет
конвенционное доменное исключение с `DomainExceptionInterface`; deptrac/phpunit/psalm зелёные;
catch-контракты не сломаны.

## 1. Concept and Goal (Концепция и Цель)

### Story (Job Story)
Когда VO любого модуля отвергает недопустимые данные, я хочу, чтобы он бросал проектное исключение
с категорийным контрактом `DomainExceptionInterface` (по действующей конвенции `value-object.md`),
чтобы доменные ошибки были различимы, ловимы по контракту и единообразны во всех модулях.

### Goal (Цель по SMART)
Перевести все VO пяти модулей (`AgentRole`, `AgentRunner`, `ChainDefinition`, `ChainExecution`,
`DynamicLoop`) с голого `\InvalidArgumentException` на модульные исключения, реализующие
`DomainExceptionInterface`, сохранив catch-контракты и зелёный `make check`.

## 2. Context and Scope (Контекст и Границы)

* **Где делаем:** `src/Module/{AgentRole,AgentRunner,ChainDefinition,ChainExecution,DynamicLoop}/Domain/ValueObject/`
  (35 файлов / 95 вхождений голого IAE; подсчёт Шерлока 2026-12-18, уточнён grep'ом при создании
  задачи: AgentRole — 4, AgentRunner — 2, ChainDefinition — 16, ChainExecution — 6, DynamicLoop — 7
  файлов).
* **Шаблон решения:** PR #590 (`TASK-techdebt-git-identity-hardening`, пункт CR-2):
  - `src/Exception/DomainExceptionInterface.php` — уже существует, создавать не нужно;
  - базовое исключение модуля в `Domain/Exception/` реализует интерфейс; VO бросают его потомков;
  - родительская семантика исключений выбирается по содержанию (runtime для I/O, logic для инвариантов);
  - контракт-тест дерева исключений — как `tests/Unit/Module/GitIdentity/Domain/Exception/GitIdentityExceptionTest.php`.
* **Ключевой риск (из ревью PR #590):** голый `\InvalidArgumentException` может ловиться ВНЕ модуля
  (глобальные обработчики Symfony/console, catch по базовому классу). Перевод на модульные исключения
  меняет тип — catch-сайты нужно найти и сохранить контракт ДО правок.
* **Границы (Out of Scope):**
  - модуль GitIdentity — уже переведён (PR #590);
  - правка конвенций (`docs/conventions` — внешний пакет `prikotov/coding-standard`);
  - рефакторинг логики валидации VO (меняется только тип исключения, не условия);
  - `apps/console/` — см. TASK-techdebt-console-render-exceptions.

## 3. Requirements (Требования, MoSCoW)

### 🔴 Must Have (Обязательно)

- [ ] **R1. Анализ catch-сайтов (до правок).** Для каждого из пяти модулей: grep всех
      `catch (InvalidArgumentException` / `catch (\InvalidArgumentException` в `src/`, `apps/`,
      конфигурации Symfony (listener'ы) — составить карту: какие места полагаются на голый IAE от
      этих VO. Результат анализа — в Implementation Plan ветки/PR.
- [ ] **R2. Модульные исключения по шаблону GitIdentity.** Для каждого модуля: базовое доменное
      исключение (или осознанное переиспользование существующего дерева модуля, если оно уже есть),
      реализующее `DomainExceptionInterface`; VO бросают его (или существующих потомков).
- [ ] **R3. Контракт-тесты.** Для каждого модуля — тест дерева исключений (instanceof
      `DomainExceptionInterface` для базового класса и потомков).
- [ ] **R4. Сохранение catch-контрактов.** Ни один внешний обработчик не должен потерять ловлю:
      либо catch-сайты обновлены осознанно (с обоснованием в PR), либо тип исключения совместим.

### 🟡 Should Have (Желательно)

- [ ] **S1.** Единообразие имён: `<Модуль>Exception` как базовый класс модуля (как
      `GitIdentityException`), типизированные потомки там, гдеVO-инварианты различимы по смыслу.
- [ ] **S2.** PHPDoc VO актуализирован (какой тип бросает, на каком основании).

### ⟫ Won't Have (Не будем делать)

- Не переводим модуль GitIdentity (готово в PR #590).
- Не вводим новые категорийные интерфейсы (`ValidationExceptionInterface` и пр.) — запрет резерва;
  только существующий `DomainExceptionInterface`.
- Не трогаем условия валидации VO (сообщения, проверки) — меняется только тип исключения.
- Не правим конвенции.

## 4. Implementation Plan (План реализации)

*Заполнено исполнителем (Бэкендер Левша) перед стартом — Reverse Briefing 2026-12-18.*

1. [x] **R1: карта catch-сайтов (выполнена до правок).**
   - Production `catch (InvalidArgumentException)` — ровно **2**, оба на CLI-границе:
     `apps/console/.../OrchestrateCommand.php:169` и `RunCommand.php:89` — вокруг
     `TaskComplexityResolverService` (Presentation-сервис бросает **свой** голый IAE —
     разрешено конвенцией exception.md для валидации CLI-ввода). VO пяти модулей в
     этих try-блоках не участвуют → контракты не затрагиваются.
   - `catch (InvalidArgumentException)` в `src/` — **0**. Остальные `use InvalidArgumentException`
     в Application/Infrastructure — собственные броски сервисов (вне scope задачи).
   - `catch (\Throwable)` / `catch (\Exception)` (12 мест в Infrastructure/Presentation) —
     класс-агностичны, тип не различают.
   - Catch модульных баз: только `catch (AgentRoleException)` —
     `ResolveRoleSkillsQueryHandler` (Application AgentRole, оборачивает в
     `ResolveRoleSkillsFailedException`).
   - Тестовые `expectException(InvalidArgumentException)` — ~59 мест по VO пяти модулей;
     остаются валидными при наследовании модульного исключения от IAE
     (PHPUnit expectException — instanceof-семантика).
2. [x] **Решение по структуре — единый механизм для всех пяти модулей.** В каждом модуле
   создаётся VO-дерево: базовое исключение в `Domain/Exception/`,
   `extends \InvalidArgumentException implements DomainExceptionInterface`; VO бросают
   базовый класс напрямую (инварианты семантически однородны — «недопустимое значение»;
   типизированные потомки сейчас не требуются). Обоснование:
   - Parent IAE = logic-семантика нарушения инвариантов (правило «runtime для I/O,
     logic для инвариантов» из ревью PR #590); шаблон самой конвенции exception.md —
     `WrongPhoneFormatException extends \InvalidArgumentException implements ...Interface`.
   - Наследование от IAE сохраняет **все** существующие перехваты и тестовые ожидания
     (R4 «тип исключения совместим»): ни один production catch не правится, тесты не ломаются.
   - Существующие базы НЕ используются как тип броска VO (осознанно):
     `AgentRoleException` (RuntimeException: дерево несёт I/O-ошибки; его catch в
     `ResolveRoleSkillsQueryHandler` расширил бы перехват на VO-ошибки — изменение
     поведения), `AgentException`/`OrchestratorException` (\DomainException — не
     IAE-семейство, сломали бы ~41 тестовых `expectException(IAE)`).
   - Имена: AgentRole → `InvalidAgentDefinitionException` (VO валидируют определения
     роль/skill); AgentRunner → `InvalidRunnerPolicyException` (retry/circuit breaker);
     ChainDefinition → `InvalidChainDefinitionException`; ChainExecution →
     `ChainExecutionException` (имя свободно, S1); DynamicLoop → `DynamicLoopException`
     (имя свободно, S1).
3. [x] По модулю: базовое исключение + VO-замены (throw + `use` + `@throws`) + контракт-тест;
   порядок: AgentRole → AgentRunner → ChainDefinition → ChainExecution → DynamicLoop.
   Примечание: при переносе `use`-импортов сортировка доведена phpcbf
   (Enum → Exception → ValueObject); инцидент race-condition (edit+sed по одному файлу
   параллельно обнулили CircuitBreakerStateVo.php) исправлен восстановлением из git и
   последовательным применением правок.
4. [x] **R4: catch-сайты не требуют правок** — тип совместим по наследованию от IAE
   (см. п. 1); ни один внешний перехват не потерян и не расширен.
5. [x] Проверки после правок: `vendor/bin/phpunit` (2157 тестов, 7472 assertions, OK;
   2 skipped — средовые, существовали до правок), `vendor/bin/psalm` (0 ошибок),
   `make deptrac` (0 ошибок, 0 warnings), phpcs (0 ошибок).
6. [x] Финал: `make check` — зелёный («✅ Все проверки завершены успешно»;
   validate-language — warning mode по существующим документам docs/releases, не блокирует).

## 5. Definition of Done (Критерии приёмки)

- [x] `grep -rn "new InvalidArgumentException" src/Module/*/Domain/ValueObject/` — пусто (0 вхождений;
      было 95 в 35 файлах).
- [x] Каждый из пяти модулей имеет доменное исключение, реализующее `DomainExceptionInterface`,
      с контракт-тестом: `InvalidAgentDefinitionException`, `InvalidRunnerPolicyException`,
      `InvalidChainDefinitionException`, `ChainExecutionException`, `DynamicLoopException` —
      контракт-тесты в `tests/Unit/Module/<Module>/Domain/Exception/` (по 3 теста: интерфейс,
      logic-родитель IAE, репрезентативный VO-бросок).
- [x] Карта catch-сайтов составлена и применена; ни один внешний catch не потерян
      (правки catch-сайтов не потребовались: оба CLI-catch не пересекаются с вызовами VO,
      остальные 59 тестовых `expectException(IAE)` остаются валидными по instanceof-наследованию).
- [x] `make check` — зелёный (phpunit/psalm/deptrac/phpcs/phpstan/phpmd/md-links/validate-*).
- [x] PHPDoc VO актуализирован по конвенции exception.md: `@throws` указывает интерфейс
      `DomainExceptionInterface` (непрезентационные слои) — ConditionExpressionVo ×2, RoleConfigVo,
      Facilitator/Participant RunContextVo; `use` модульных исключений сохранён (классы бросаются).

## 6. Verification (Самопроверка)

```bash
# Голые IAE в VO модулей (до задачи: 95 вхождений в 35 файлах; после — 0)
grep -rn "new InvalidArgumentException" src/Module/*/Domain/ValueObject/

# Интерфейс реализован модульными исключениями
grep -rln "DomainExceptionInterface" src/Module/*/Domain/Exception/

# Все проверки проекта
make check
```

> Правило A (прогон): команды прогоняются исполнителем после реализации. В текущем состоянии
> репозитория grep по VO выдаёт 95 вхождений в 35 файлах (проверено grep'ом при создании задачи
> 2026-12-18 — ожидаемое «до»-состояние); `make check` зелёный (проверено в PR #590).

## 7. Risks and Dependencies (Риски и зависимости)

- **Главный риск — сломанные catch-контракты.** Голый IAE ловится многими фреймворк-обработчиками;
  модульное исключение может «просочиться» выше. Mitigation: R1 (карта catch-сайтов до правок) +
  обновление обработчиков в том же PR.
- **Объём:** 35 файлов в 5 модулях — задача размываемая. Mitigation: один модуль = один коммит;
  при затягивании — разбить на подзадачи по модулям в этом же scope (согласовать с тимлидом).
- **Deptrac:** новые классы в `Domain/Exception/` должны попасть в слой `DomainException`
  (collector `Common\Module\...\Domain\Exception\.*`) — проверить после каждого модуля.
- **Зависимостей от других задач нет** (интерфейс `DomainExceptionInterface` уже в `main`).

## 8. Sources (Источники)

- Отчёт Шерлока по CR-2:
  `docs/agents/reports/system-analyst/2026-12-18_13-45_task-cr2-git-identity-exceptions.md`
  (подсчёт 35 VO-файлов, анализ deptrac, шаблон решения).
- Отчёт ревью PR #590:
  `docs/agents/reports/code-reviewer-backend/2026-12-18_15-17_git-identity-hardening-review.md`.
- Прецедент: PR #590 (`TASK-techdebt-git-identity-hardening`, пункт CR-2).
- Конвенции: `docs/conventions/core-patterns/value-object.md`, `docs/conventions/core-patterns/exception.md`.

## 9. Comments (Комментарии)

| Аспект | Оценка |
|---|---|
| Вероятность проблемы без задачи | Средняя: конвенция нарушена массово; голый IAE не различим по модулю, ловля «поbase классу» расползается |
| Почему стоит закрыть | Единообразие доменных контрактов; готовый шаблон делает задачу механической; закрывает долг, отмеченный Шерлоком при CR-2 |
| Сложность | C3: много файлов + анализ catch-контрактов + deptrac-инварианты |

## Change History (История изменений)

| Дата | Автор (роль) | Изменение |
| :--- | :--- | :--- |
| 2026-12-18 | Тимлид Алекс (pi@glm-5.3-flash~max) | Создание задачи: техдолг, выявленный при уточнении CR-2 в PR #590 (вне-scope находка Шерлока + наблюдение ревью Пуаро). |
| 2026-12-18 | Бэкендер Левша (pi@glm-5.3-flash~max) | Реализация: карта catch-сайтов (R1), единый механизм — пять VO-деревьев `extends \InvalidArgumentException implements DomainExceptionInterface` (35 VO-файлов, 95 бросков), 5 контракт-тестов (R3), план/DoD по факту; `make check` зелёный. Коммиты — за владельцем. |
| 2026-12-18 14:42:00 UTC (1797604920) | Бэкендер Левша (pi@glm-5.3-flash~max) | Доработка по ревью N-1: @throws в шести VO переведён на интерфейс DomainExceptionInterface; уточнена формулировка DoD (V-1); верификационное ревью — апрув. |
