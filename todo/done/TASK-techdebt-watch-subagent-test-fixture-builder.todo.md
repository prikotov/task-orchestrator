---
type: refactor
created: 2026-12-06 10:32:04 (1796553124)
due: 
started: 2026-12-16 05:14:40 (1797398080)
completed: 2026-12-16 07:51:08 (1797407468)
cancelled: 
value: V1
complexity: C1
priority: P3
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Тимлид Алекс (pi@glm-5.4~high)
assignee: Бэкендер Левша (pi)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/watch-subagent-small-fixes
pr: https://github.com/prikotov/task-orchestrator/pull/582
status: done
---

# TASK-techdebt-watch-subagent-test-fixture-builder: Общий builder фикстур WatchSubagentScriptTest

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- В интеграционном тесте скрипта `watch-subagent.sh` («проект-потребитель»: навык установлен через Composer во временный каталог) сборка окружения пишется вручную дважды: в тесте `usesConsumerProjectRoleProfileWhenInstalledThroughComposer` и в helper `runScriptWithConsumerTask` (~40 строк: mkdir/copy/chmod/symlink + сборка `Process`). Каждый новый сценарий копирует их снова; расхождение фикстур трудно заметить.
- Ревью PR #556 (Пуаро R-3, Локи №3/R-3) признали дублирование оправданным для той задачи и рекомендовали общий builder отдельной задачей тестовой гигиены.

### Варианты или путь решения (Solution Sketch)
- Выделить один helper установки «потребительского» окружения (например, `installConsumerSkill(string $root): string` + `writeConsumerChains(array $tiers)`), параметризованный тирами сложности и `system_prompt_file`; оба существующих места и будущие тесты используют его.
- Поведение тестируемых сценариев не меняется — только способ сборки фикстур.

### Ожидаемый результат (Expected Result)
- Один способ собрать фикстуру; новые тесты матрицы сложности пишутся в 3–5 строк; существующие тесты зелёные без изменения ожиданий.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> **User Story:** Как бэкендер, добавляющий сценарии к `WatchSubagentScriptTest`, я хочу один helper сборки «потребительского» окружения, чтобы не копировать ~40 строк фикстуры и не расходиться в деталях.

### Цель по SMART (Goal)
- **S:** в `WatchSubagentScriptTest` один helper строит потребительский проект (навык, роль, `chains.yaml` с тирами, `todo/`); `usesConsumerProjectRoleProfileWhenInstalledThroughComposer` и `runScriptWithConsumerTask` переведены на него.
- **M:** все 57+ тестов файла зелёные с прежними ожиданиями; дублирование блоков установки устранено (поиск по `installedSkillDir`/`symlink($projectRoot . '/vendor/autoload.php'` — одно место).
- **A:** чистый рефакторинг теста, без изменения скрипта.
- **R:** снижение стоимости добавления сценариев (матрица случаев будет расти: TASK-fix-watch-subagent-false-success-on-provider-error и fallback).
- **T:** один PR.

## 2. Контекст и Границы (Context and Scope)
*   **Где делаем:** `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` — `usesConsumerProjectRoleProfileWhenInstalledThroughComposer` (~161–266), `runScriptWithConsumerTask` (~1600–1710), `consumerTaskDir()`.
*   **Конвенции:** `docs/conventions/testing/index.md`.
*   **Границы (Out of Scope):** скрипт `watch-subagent.sh`; семантика старого helper `runScript()` (`injectDefaultComplexity`) — не менять; строгий разбор front matter во фрагменте — не в этой задаче (опечатки в поле `complexity` ловит валидатор `todo-md validate` в штатном потоке `create`/`start`/`done` и `make check`).

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [x] Один helper сборки потребительского окружения с параметрами: корень, тиры `commands_by_complexity`, содержимое роли/конфига, файл задачи (или его отсутствие); оба существующих места используют его (installConsumerProject + runConsumerScript).
- [x] Все существующие тесты файла зелёные; ожидания не менялись (diff теста — только рефакторинг фикстур).
- [x] Изоляция сохранена: `tempDir` на тест, очистка в `tearDown()`.

### 🟡 Желательно (Should Have)
- [x] PHPDoc helper описывает, почему фикстура отличается от запуска в корне репозитория (`PROJECT_ROOT` скрипта = потребитель, `--task-id` ищет файл в его `todo/`).

### ⚫ Won't Have (Не будем делать)
- Не менять скрипт, его поведение и документацию.
- Не менять `runScript()` и подстановку `--complexity C3`.
- Не добавлять строгий разбор front matter и не менять regex фрагмента.

## 4. План реализации (Implementation Plan)
1. [x] Выделить helper, перевести два существующих места, прогнать файл тестов.
2. [x] Поиском убедиться, что ручная сборка фикстуры осталась в одном месте (`installedSkillDir`/symlink autoload — только внутри installConsumerProject).
3. [x] `make check` (финальный прогон после всех четырёх задач пакета) — зелёный, 2026-12-16.

## 5. Критерии приёмки (Definition of Done)
- [x] `vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` — зелёный (финальное состояние пакета: 156 тестов, 1370 утверждений, 2026-12-16); число тестов не уменьшилось (+2 теста из задач atomic-write и literal-newline); ассерты composer-теста посимвольно прежние (7).
- [x] Дублирование устранено; `vendor/bin/psalm` зелёный (подтверждено финальным `make check` 2026-12-16: psalm без ошибок, ручная сборка фикстуры — в одном месте).

## 6. Самопроверка (Verification)
```bash
vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php
vendor/bin/psalm
grep -n "installedSkillDir\|vendor/autoload.php" tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php   # сборка фикстуры — одно место
```

## 7. Риски и зависимости (Risks and dependencies)
- Риск низкий: рефакторинг только тестов. Файл общий с TASK-fix-watch-subagent-false-success-on-provider-error — выполнять последовательно.

## 8. Источники (Sources)
- `docs/agents/reports/code-reviewer-backend/2026-12-06_14-47_watch-subagent-task-file-default-c3-review.md` — R-3.
- `docs/agents/reports/system-architect-loki/2026-12-06_14-57_watch-subagent-task-file-default-c3-architectural-review.md` — №3 (раздел 1.2), сводка.

## 9. Комментарии (Comments)
- Заведена тимлидом в PR #556 по указанию владельца (2026-12-06) как кандидат в техдолг из ревью.
- Реализация (Левша, 2026-12-16): пара helper'ов — installConsumerProject (корень, опциональный YAML конфига — иначе каноничные три тира role_low/mid/high, опциональный файл задачи) + runConsumerScript (фиксированные -s 2 -t 2 -m 4, --task-id, capture-файлы и WATCH_LOG_DIR потребителя). runScriptWithConsumerTask сохраняет сигнатуру (делегирует helper'ам); scenario-specific фикстура composer-теста (system_prompt_file + base_system.md) остаётся на месте вызова.

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-06 10:32:04 (1796553124) | Тимлид Алекс (pi@glm-5.4~high) | Создание задачи |
