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
pr:
status: in_progress
started: 2026-12-18 13:25:20 UTC (1797600320)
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

*Заполняется исполнителем перед стартом. Ориентир:*

1. [ ] R1: карта catch-сайтов по пяти модулям (grep + чтение обработчиков Symfony).
2. [ ] Решение по структуре: общий подход для всех пяти модулей (единый базовый механизм) или
       per-module; зафиксировать в PR-описании ДО правок.
3. [ ] По модулю (один коммит на модуль): базовое исключение + VO-замены + контракт-тест;
       модульный порядок: AgentRole → AgentRunner → ChainDefinition → ChainExecution → DynamicLoop
       (от меньшего к большему — уточнить по числу файлов).
4. [ ] R4: обновление catch-сайтов по карте из шага 1.
5. [ ] Проверки после каждого модуля: `vendor/bin/phpunit`, `vendor/bin/psalm`, `make deptrac`.
6. [ ] Финал: `make check` — зелёный.

## 5. Definition of Done (Критерии приёмки)

- [ ] `grep -rn "new InvalidArgumentException" src/Module/*/Domain/ValueObject/` — пусто (0 вхождений;
      было 95 в 35 файлах).
- [ ] Каждый из пяти модулей имеет доменное исключение, реализующее `DomainExceptionInterface`,
      с контракт-тестом.
- [ ] Карта catch-сайтов составлена и применена; ни один внешний catch не потерян.
- [ ] `make check` — зелёный (phpunit/psalm/deptrac/phpcs и прочие).
- [ ] PHPDoc VO актуализирован.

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
