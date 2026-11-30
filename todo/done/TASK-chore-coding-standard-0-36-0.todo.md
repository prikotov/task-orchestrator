---
type: chore
created: 2026-11-30 12:11:37 (1796040697)
due: 
started: 2026-11-30 12:12:40 (1796040760)
completed: 2026-11-30 12:19:55 (1796041195)
cancelled: 
value: V2
complexity: C0
priority: P2
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Тимлид Алекс (pi)
assignee: Бэкендер Тони (pi)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/coding-standard-0-36-0
pr: https://github.com/prikotov/task-orchestrator/pull/541
status: done
---

# TASK-chore-coding-standard-0-36-0: Подъём prikotov/coding-standard до v0.36.0

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Релиз `v0.36.0` пакета `prikotov/coding-standard` (PR [#145](https://github.com/prikotov/coding-standard/pull/145), тег `v0.36.0`, задача `TASK-chore-init-no-config-flag` пакета) вводит флаг `--no-config` в `coding-standard-init` — защитный механизм, ради которого создавалась задача-предшественник `TASK-build-md-links-ci-and-task-id-links` (кандидат апстрима). Constraint `^0.35.0` в `composer.json` не разрешает minor-переход — требуется явное обновление ограничения (README «Обновление»).

### Варианты или путь решения (Solution Sketch)
- `composer require --dev prikotov/coding-standard:^0.36 --with-all-dependencies`; локальное штатное обновление документации — по новому рецепту `--force --no-config` (пост-чек релизного плана v0.36.0).

### Ожидаемый результат (Expected Result)
- `composer show prikotov/coding-standard` → v0.36.0; `.coding-standard.php` не изменён при `--force --no-config` (байт-в-байт); `make check` зелёный; CI зелёный.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> Как сопровождающий, я хочу потреблять актуальный релиз пакета, чтобы защитный флаг `--no-config` был доступен штатно, а рецептура обновления документации не держалась на неявном отсутствии `--force`.

### Цель по SMART (Goal)
- (заполнить)

## 2. Контекст и Границы (Context and Scope)

*   **Где делаем:** `composer.json` (constraint), `composer.lock`; локальная материализация пакетных документов — по рецепту `--force --no-config`.
*   **Прецеденты:** подъём 0.35.0 → 0.35.1 в PR #538 (в составе других правок).
*   **Границы (Out of Scope):** правки пакета; правки документации; использование флага в CI (job отсутствует — проверки локальные).

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [x] Constraint `composer.json` → `^0.36`; lock → v0.36.0. **Проверка:** `composer show` — v0.36.0.
- [x] Пост-чек релизного плана: `--force --no-config` — конфиг байт-в-байт, docs обновлены, `make md-links` зелёный.
### ⚫ Won't Have (Не будем делать)
- Правки пакета и его релизного процесса; переход на `--force --no-config` в CI (job отсутствует).


## 4. План реализации (Implementation Plan)
1. [x] `composer require --dev prikotov/coding-standard:^0.36 --with-all-dependencies`. **Проверка:** `composer show` — v0.36.0.
2. [x] Пост-чек релизного плана v0.36.0 (п. «План проверок после выкладки»): конфиг сохранён, md-links зелёный.
3. [ ] `make check`, PR, задача в `done`.


## 5. Критерии приёмки (Definition of Done)
- [x] v0.36.0 в lock; конфиг сохранён при `--force --no-config`.
- [x] `make check` зелёный (маркер последним коммитом); CI PR #541 — все job pass.
- [x] Задача в `done`, PR заполнен.


## 6. Самопроверка (Verification)
```bash
php vendor/bin/todo-md validate
```

## 7. Риски и зависимости (Risks and Dependencies)
- Зависимость: релиз `v0.36.0` опубликован (тег в origin, GitHub Release создан) — выполнено до начала задачи.
- Риск минимальный: флаг опционален, дефолтное поведение пакета не менялось; сниффы и конфигурации пакета не менялись (только init-скрипт + тесты).


## 8. Источники (Sources)

- Релиз `v0.36.0`: PR [#145](https://github.com/prikotov/coding-standard/pull/145), release-PR [#146](https://github.com/prikotov/coding-standard/pull/146), GitHub Release `v0.36.0`.
- Ретро `docs/agents/team-retro/2026-11-30_13-43-md-links-series-local-checks.md` — контекст серии.
- Запрос владельца 2026-11-30: «релизни, обнови».

## 9. Комментарии (Comments)

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-11-30 19:19:55 (1796041195) | Тимлид Алекс (pi) | Финализация: PR #541, CI зелёный, задача в done |
| 2026-11-30 12:11:37 (1796040697) | Тимлид Алекс (pi) | Создание задачи |
