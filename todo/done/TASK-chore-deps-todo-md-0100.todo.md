---
type: chore
created: 2026-12-18 05:43:01 UTC (1797572581)
due: 
started: 2026-12-18 05:43:02 UTC (1797572582)
completed: 2026-12-18 05:48:12 UTC (1797572892)
cancelled: 
value: V2
complexity: C2
priority: P2
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Тимлид Алекс (pi@glm-5.3-flash~high)
assignee: Бэкендер Тони (pi@glm-5.3-flash~high)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/todo-md-0.10.0-bump
pr: https://github.com/prikotov/task-orchestrator/pull/589
status: done
---

# TASK-chore-deps-todo-md-0100: Обновить prikotov/todo-md до v0.10.0

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Вышел prikotov/todo-md v0.10.0 (PR prikotov/todo-md#68: ключи `--model`/`--thinking` обязательны в `create`/`start` и переходах с `--assignee`; Fixed — сортировки дашборда). Потребитель на `^0.9.0`: CLI-правила пакета и правила проекта (`todo/AGENTS.md`) разошлись.

### Варианты или путь решения (Solution Sketch)
- Bump констрейнта до `^0.10.0` (`composer update prikotov/todo-md`), синхронизация копии `todo/AGENTS.md` из пакета (копии `docs/todo-md/*` идентичны — синхронизация не требуется).

### Ожидаемый результат (Expected Result)
- `composer.lock` на v0.10.0, `todo/AGENTS.md` соответствует пакету, проверки зелёные.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> (заполнить)

### Цель по SMART (Goal)
- (заполнить)

## 2. Контекст и Границы (Context and Scope)

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [ ] Констрейнт `^0.10.0`, lock обновлён, `todo/AGENTS.md` синхронизирован с пакетом; `make check` зелёный.
### ⚫ Won't Have (Не будем делать)
- (заполнить)

## 4. План реализации (Implementation Plan)
1. [ ] (заполнить)

## 5. Критерии приёмки (Definition of Done)
- [ ] (заполнить)

## 6. Самопроверка (Verification)
```bash
php vendor/bin/todo-md validate
```

## 7. Риски и зависимости (Risks and Dependencies)
- (заполнить)

## 8. Источники (Sources)

## 9. Комментарии (Comments)

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-18 05:43:01 UTC (1797572581) | Тимлид Алекс (pi@glm-5.3-flash~high) | Создание задачи |
| 2026-12-18 05:48:12 UTC (1797572892) | Тимлид Алекс (pi@glm-5.3-flash~high) | Завершение: PR #589 открыт, зависимости обновлены, задача переведена в done |
