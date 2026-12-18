---
type: chore
created: 2026-12-18
value: V1
complexity: C1
priority: P3
depends_on:
epic:
author: Тимлид Алекс (pi@glm-5.3-flash~max)
assignee: Бэкендер Тони (pi@deepseek-v4.1-flash-1214~high)
branch: task/techdebt-console-render-exceptions
pr: https://github.com/prikotov/task-orchestrator/pull/594
status: done
started: 2026-12-18 12:43:17 UTC (1797597797)
completed: 2026-12-18 13:18:01 UTC (1797599881)
---

# TASK-techdebt-console-render-exceptions: Убрать голые `\RuntimeException` в Console-рендеринге (близнец L4)

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
В CLI-слое осталось место, которое бросает базовое PHP-исключение `\RuntimeException` при сбое
JSON-рендеринга — точно тот же паттерн, что был исправлен в модуле GitIdentity (PR #590, пункт L4,
вариант A). После этого исправления в проекте два разных подхода к одной и той же ситуации.
Второе место из замечания N-7 ревью (`InstallBecomeRoleService.php:166`) — другой паттерн
(ошибка среды PHAR, не рендеринг) — вынесено в Should Have как отдельный анализ.

### Варианты или путь решения (Solution Sketch)
По конвенциям (`exception.md`, `console-command.md`): внутренний инвариант Presentation — голый
`\InvalidArgumentException` (без подкласса и без интерфейса). Заменить `\RuntimeException` на
`\InvalidArgumentException` в месте рендеринга, актуализировать PHPDoc `@throws` и тесты (если есть);
для PHAR-ошибки в `InstallBecomeRoleService` — провести анализ по конвенциям и зафиксировать решение.

### Ожидаемый результат (Expected Result)
В `apps/console/` нет `\RuntimeException` в путях JSON-рендеринга; место в `RoleSkillsCommand`
использует `\InvalidArgumentException` по конвенции; по PHAR-ошибке в `InstallBecomeRoleService`
есть зафиксированное конвенционное решение; публичное поведение CLI не изменилось; `make check`
зелёный.

## 1. Concept and Goal (Концепция и Цель)

### Story (Job Story)
Когда CLI-команда не может отрендерить JSON-вывод, я хочу, чтобы проект бросал исключение по
правилам конвенций Presentation (голый `\InvalidArgumentException`), чтобы все места проекта
следовали одному паттерну, а не двум разным.

### Goal (Цель по SMART)
Заменить оба `\RuntimeException` на `\InvalidArgumentException` (внутренний инвариант Presentation),
обновить PHPDoc и тесты. `make check` — зелёный, без регрессий.

## 2. Context and Scope (Контекст и Границы)

* **Где делаем:** `apps/console/src/`:
  - `apps/console/src/Module/AgentRole/Command/RoleSkillsCommand.php:198` — `throw new \RuntimeException('Failed to render JSON output.', 0, $e);` (обёртка `JsonException`) — точный близнец L4;
  - `apps/console/src/Module/Orchestrator/Skill/Service/InstallBecomeRoleService.php:166` — голый `\RuntimeException` «физический путь запущенного PHAR недоступен» — другой паттерн (ошибка среды, не инвариант рендеринга; путь/строку в отчёте ревью N-7 Пуаро объединил неточно — фактический контекст проверен 2026-12-18).
* **Прецедент:** PR #590 (`TASK-techdebt-git-identity-hardening`) — пункт L4, вариант A:
  `AgentTokenCommand::renderJson()` бросает голый `\InvalidArgumentException` для внутреннего
  инварианта Presentation. Отчёт ревью:
  `docs/agents/reports/code-reviewer-backend/2026-12-18_15-17_git-identity-hardening-review.md`
  (раздел 6 — обоснование, раздел 8 — N-7).
* **Границы (Out of Scope):**
  - другие `\RuntimeException` в кодовой базе (если найдутся вне рендеринга) — отдельным анализом;
  - введение типизированных исключений/интерфейсов — запрещено конвенцией для этого случая (голый
    IAE без подкласса);
  - рефакторинг самих команд.

## 3. Requirements (Требования, MoSCoW)

### 🔴 Must Have (Обязательно)

- [x] **R1.** `RoleSkillsCommand.php:198`: заменить `throw new \RuntimeException(...)` на
      `throw new \InvalidArgumentException(...)` (сообщение, code и previous — без изменений).
- [x] **R2.** PHPDoc `@throws` метода актуализирован на `\InvalidArgumentException`.
- [x] **R3.** Тесты, проверяющие эту ветку (если есть), обновлены на новый тип; отсутствие
      утечки чувствительных данных в сообщениях — сохранено.

### 🟡 Should Have (Желательно)

- [x] **S1.** Проверить grep'ом, что в `apps/console/` не осталось других голых `\RuntimeException`
      в аналогичных ситуациях (рендеринг/сериализация); находки — либо в этом же PR (если точечно),
      либо в отчёте для отдельной задачи.
- [x] **S2.** `InstallBecomeRoleService.php:166` (PHAR-путь недоступен): проанализировать по
      конвенциям (`exception.md`) и зафиксировать решение: средовый runtime-сбой — допустим ли
      `\RuntimeException` (семантика runtime-ошибки среды), или требуется типизированное/
      категорийное исключение. При неоднозначности — консультация ревьювера (Пуаро) до правки;
      реализация — только если решение однозначно, иначе оформить как открытый вопрос в отчёте.
      → Решение однозначно (см. Reverse Briefing): противоречие сигналов `isPhar` /
      `runningPharPath()` — инвариант Presentation, заменено на голый
      `\InvalidArgumentException`; консультация ревьювера не потребовалась.

### ⟫ Won't Have (Не будем делать)

- Не создаём классы исключений и интерфейсы — для внутреннего инварианта Presentation конвенция
  предписывает именно голый `\InvalidArgumentException`.
- Не трогаем паттерны в `src/` (модули) — у них свои конвенционные деревья.

## 4. Implementation Plan (План реализации)

*Заполняется исполнителем перед стартом. Ориентир:*

1. [x] R1–R2: замена `\RuntimeException` → `\InvalidArgumentException` в `RoleSkillsCommand` + PHPDoc.
2. [x] R3: обновление тестов — существующих не было, добавлен новый integration-тест
       `RoleSkillsCommandTest::jsonRenderingFailureThrowsInvalidArgumentException()`
       (reflection на приватный `renderJson()`, строгий замок класса, previous =
       `JsonException`, сообщение без данных поля).
3. [x] S1: grep-аудит выполнен — в `apps/console/` больше нет `\RuntimeException`
       (оба места исправлены в этом PR), catch-сайтов вокруг изменённых методов нет.
4. [x] S2: анализ по exception.md — вывод однозначен (противоречие runtime-сигналов
       = внутренний инвариант Presentation), выполнена замена на голый
       `\InvalidArgumentException` + тест-замок класса в `InstallBecomeRoleServiceTest`.
5. [x] Проверки: `make check` — зелёный (2026-12-18: PHPUnit 2144 теста, 7458
       assertions, 2 skip — существующие; psalm/phpcs/deptrac — без замечаний).

### Reverse Briefing (Бэкендер Тони, 2026-12-18, до правок)

Факты по коду (проверено):

- **R1/R2.** `RoleSkillsCommand.php:198` — точный близнец L4: `catch (JsonException)` →
  `\RuntimeException('Failed to render JSON output.', 0, $e)`. PHPDoc `@throws` на методах
  отсутствует → добавлю на `renderJson()` по образцу прецедента
  `AgentTokenCommand::renderJson()` + поясняющий комментарий про инвариант Presentation.
- **R3.** Существующих тестов на эту ветку нет (`tests/` не проверяет `renderJson`
  RoleSkillsCommand) → новый integration-тест по образцу
  `AgentTokenCommandTest::jsonRenderingFailureThrowsInvalidArgumentException()`:
  reflection на приватный `renderJson()`, невалидный UTF-8 в поле DTO, строгий замок класса
  (`assertSame(\InvalidArgumentException::class, ...)`), previous = `JsonException`,
  сообщение статично (без утечки данных поля). Файл:
  `tests/Integration/Module/AgentRole/Command/RoleSkillsCommandTest.php`.
- **S1 (grep-аудит выполнен до правок).** В `apps/console/src/` ровно два голых
  `\RuntimeException` — оба в границах этой задачи (RoleSkillsCommand:198,
  InstallBecomeRoleService:166); других в путях рендеринга/сериализации нет. Catch-сайтов
  `catch (RuntimeException)` вокруг изменённых мест нет (единственный по проекту —
  `CircuitBreakerAgentRunnerTest`, не связан; public-поведение не меняется).
- **S2 (анализ по exception.md — вывод однозначен, правка в этом PR).**
  `InstallBecomeRoleService::installManagedCopy()` достижима ТОЛЬКО при `$isPhar === true`
  (`%task_orchestrator.is_phar%` = `str_starts_with(__FILE__, 'phar://')` в Kernel), а
  `runningPharPath()` = null означает «код исполняется НЕ из архива» (`Phar::running(false)`).
  Строка 166 = противоречие двух runtime-сигналов одного факта — нарушение внутреннего
  инварианта Presentation (дефект кода/сборки), а НЕ средовый сбой и НЕ внешний ввод.
  По exception.md единственный разрешённый голый класс в Presentation —
  `\InvalidArgumentException`; `\RuntimeException` конвенцией нигде не разрешён;
  типизированный `InfrastructureException(+Interface)` потребовал бы создания общего класса
  ради одного throw-сайта (YAGNI; против духа Won't Have задачи). Публичное поведение
  не меняется: внешний `catch (Throwable)` в `install()` маппит исключение в result-DTO
  с тем же сообщением (команда по-прежнему показывает текст и возвращает failure).
  Итог: замена на голый `\InvalidArgumentException` (сообщение без изменений), импорт
  `RuntimeException` удалить, `@throws` на приватном методе, тест-замок класса через
  reflection в существующем `InstallBecomeRoleServiceTest` (публичный путь глотает
  исключение в DTO — тип проверяется только напрямую).

## 5. Definition of Done (Критерии приёмки)

- [x] В `apps/console/` нет `\RuntimeException('Failed to render JSON output.')` (место в
      `RoleSkillsCommand` заменено).
- [x] PHPDoc `@throws` соответствует факту.
- [x] По PHAR-ошибке `InstallBecomeRoleService` есть зафиксированное решение (правка или
      обоснованное оставление с консультацией ревьювера).
- [x] `make check` — зелёный, без регрессий.

## 6. Verification (Самопроверка)

```bash
# Не осталось голых RuntimeException в Console (рендеринг)
grep -rn "Failed to render JSON output" apps/console/src/ --include="*.php"
grep -rn "RuntimeException" apps/console/src/ --include="*.php"

# Все проверки проекта
make check
```

> Правило A (прогон): команды выполняются исполнителем после реализации; в текущем состоянии
> репозитория `make check` зелёный (проверено в рамках PR #590), grep выдаёт два известных
> вхождения из раздела 2 — это ожидаемое «до»-состояние.

## 7. Risks and Dependencies (Риски и зависимости)

- **Зависимостей нет** — правки локальны, прецедент слит в `main` (PR #590).
- **Риск:** обработчики, ловящие `\RuntimeException` вокруг этих вызовов. Проверить grep'ом catch-сайты
  вокруг изменённых методов: по прецеденту L4 catch вокруг рендеринга отсутствует (исключение
  доходит до обработчика как сигнал дефекта кода — это и требует конвенция).

## 8. Sources (Источники)

- Отчёт ревью PR #590:
  `docs/agents/reports/code-reviewer-backend/2026-12-18_15-17_git-identity-hardening-review.md`
  (раздел 6 — CR-2/вариант A, раздел 8 — N-7).
- Конвенции: `docs/conventions/core-patterns/exception.md` (Presentation-инварианты),
  `docs/conventions/layers/presentation/console-command.md`.

## 9. Comments (Комментарии)

Маленькая точечная задача (C1): две однострочные замены + PHPDoc + тесты. Ценность —
единообразие паттерна после прецедента PR #590 (близнец L4, N-7 ревью).

## Change History (История изменений)

| Дата | Автор (роль) | Изменение |
| :--- | :--- | :--- |
| 2026-12-18 | Тимлид Алекс (pi@glm-5.3-flash~max) | Создание задачи по итогам полного ревью PR #590 (замечание N-7, близнец L4). |
| 2026-12-18 | Бэкендер Тони (pi@deepseek-v4.1-flash-1214~high) | Reverse Briefing; R1–R3, S1, S2 выполнены: обе замены на голый `\InvalidArgumentException`, тест-замки в `RoleSkillsCommandTest` и `InstallBecomeRoleServiceTest`; `make check` зелёный. |
