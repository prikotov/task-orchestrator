---
type: chore
created: 2026-11-28 04:28:23 (1795840103)
due: 
started: 2026-12-16 15:49:27 (1797436167)
completed: 2026-12-16 16:18:38 (1797437918)
cancelled: 
value: V1
complexity: C1
priority: P3
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Аналитик Шерлок (pi)
assignee: Аналитик Шерлок (pi)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/todo-md-legacy-validation
pr: https://github.com/prikotov/task-orchestrator/pull/585
status: done
---

# TASK-chore-todo-md-legacy-validation: Привести старые файлы задач и эпиков todo/ к валидному состоянию

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
Часть файлов задач/эпиков в todo/ (корень и backlog/) создана до введения строгого валидатора todo-md и не проходит `php vendor/bin/todo-md validate`: отсутствуют обязательные секции (Human Brief, Won't Have, Verification), невалидные значения `priority`, сломанный формат `depends_on`, пустые/неканонические author.

### Варианты или путь решения (Solution Sketch)
Привести активные файлы (todo/ корень + todo/backlog/) к валидному состоянию по точному выводу валидатора: дозаполнить недостающие секции, нормализовать priority/depends_on/author и формат акторов в строках «История изменений». Содержание задач сохраняется, секции добавляются без выдумывания нового. Архив todo/done/ и todo/cancelled/ не трогается — он исключён из валидации настройкой `exclude => ['done', 'cancelled']` в .todo-md.php.

### Ожидаемый результат (Expected Result)
`php vendor/bin/todo-md validate` — 0 ошибок; предупреждения формата актора (author/assignee/строки истории изменений) в активных файлах устранены.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> Как владелец проекта, я хочу, чтобы все активные задачи и эпики проходили строгую валидацию todo-md, чтобы процессная автоматизация (создание, старт, done) работала без шума, а постановки были единообразными.

### Цель по SMART (Goal)
- **Конкретный:** активные файлы todo/ (корень + backlog/) валидны по чек-листу валидатора todo-md.
- **Измеримый:** `php vendor/bin/todo-md validate` — 0 ошибок (✗); предупреждения формата актора в активных файлах устранены.
- **Достижимый:** правки только markdown-файлов каталога todo/ по точному выводу валидатора.
- **Relevant:** строгий валидатор — процессный контур качества постановок; наследие до его введения тонет в предупреждениях и маскирует реальные проблемы.
- **Time-bound:** один спринт (постановка согласована владельцем в текущем спринте).

## 2. Контекст и Границы (Context and Scope)

* **Где делаем:** только markdown-файлы каталога todo/ (корень и todo/backlog/); код, конфиги, CI не затрагиваются.
* **Скоуп:** 5 файлов todo/backlog/ с ошибками валидатора (TASK-feat-parallel-execution, TASK-feat-docker-sandboxing, TASK-feat-dag-orchestration, TASK-chore-packagist-register, TASK-chore-watch-subagent-log-cleanup) + нормализация формата акторов в активных файлах с предупреждениями (EPIC-research-agent-frameworks-comparison, EPIC-research-approaches-comparison, EPIC-research-coding-agents-comparison, EPIC-research-orchestration-articles, TASK-research-afactory, backlog/TASK-techdebt-git-identity-hardening).
* **Архив вне валидации:** todo/done/ и todo/cancelled/ исключены настройкой `exclude` в .todo-md.php и не правятся.
* **Точки входа:** `php vendor/bin/todo-md validate [ID]`; канонические роли/агенты — `roles`/`agents` в .todo-md.php.

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [x] `php vendor/bin/todo-md validate` — 0 ошибок (✗) на полном прогоне.
- [x] 5 файлов todo/backlog/ структурированы по обязательным секциям (Human Brief, Won't Have, Verification; priority P0–P3; depends_on — plain ID; author заполнен), содержание задач сохранено.
- [x] Формат акторов (author/assignee и строки «История изменений») нормализован в 6 активных файлах с предупреждениями.
- [x] Предупреждения формата актора (author/assignee/строки истории изменений) в активных файлах устранены.
### ⚫ Won't Have (Не будем делать)
- Правки файлов в todo/done/ и todo/cancelled/ (архив исключён из валидации).
- Изменение кода пакета todo-md.
- Правка предупреждений `pr is not an http(s) URL` и `assignee must not be empty for status in_progress` у живых ресёрч-эпиков (вне скоупа).

## 4. План реализации (Implementation Plan)
1. [x] Зафиксировать скоуп в этой постановке.
2. [x] Исправить 5 файлов todo/backlog/ с ошибками валидатора (секции, priority, depends_on, author).
3. [x] Нормализовать формат акторов в 6 активных файлах с предупреждениями.
4. [x] Прогнать `php vendor/bin/todo-md validate`, добиться 0 ошибок.
5. [x] Отметить чекбоксы плана и DoD в этой задаче.

## 5. Критерии приёмки (Definition of Done)
- [x] `php vendor/bin/todo-md validate` — 0 ошибок.
- [x] Предупреждения формата актора (author/assignee/строки истории изменений) в активных файлах устранены.

## 6. Самопроверка (Verification)
```bash
php vendor/bin/todo-md validate
```
- [x] Полный прогон выполнен 2026-12-16: 0 ошибок, 3 предупреждения вне скоупа (`pr`-URL ×2, пустой `assignee` у in_progress ресёрч-эпиков ×1).

## 7. Риски и зависимости (Risks and Dependencies)
- Комбинированные строки «История изменений» (напр. `Тимлид (Алекс) + Пуаро + Локи`) не выражаются одним актором: приводятся к канону «роль (агент)» с переносом упоминания участников в текст изменения (смысл сохраняется).
- Нормализация строк истории — единственное допустимое исключение из правила «записи не переписывать»: правится только формат актора, содержание строки сохраняется (постановка согласована владельцем проекта в этом спринте).
- Битая ссылка в TASK-chore-packagist-register (`../docs/...` из backlog/) — исправляется на корректный относительный путь `../../docs/...` без смены цели ссылки.

## 8. Источники (Sources)
- [todo/AGENTS.md](../AGENTS.md) — правила оформления задач.
- [.todo-md.php](../../.todo-md.php) — канонические роли/агенты, `exclude` архива.
- Вывод `php vendor/bin/todo-md validate` — точный список ошибок/предупреждений по файлам.

## 9. Комментарии (Comments)

Исполнитель — Аналитик Шерлок (pi), ветка `task/todo-md-legacy-validation`; правки только в markdown-файлах каталога todo/, коммит выполняет тимлид.

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-11-28 04:28:23 (1795840103) | Аналитик Шерлок (pi) | Создание задачи |
| 2026-12-16 22:52:48 (1797436368) | Аналитик Шерлок (pi) | Часть 1 — заполнена постановка: Problem/Solution Sketch/Expected Result, User Story, SMART-цель, скоуп и границы, MoSCoW, план, DoD, риски, источники. |
| 2026-12-16 16:16:19 (1797437779) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Выполнена работа по частям 2–3: 5 backlog-файлов приведены к обязательным секциям (Human Brief, Won't Have, Verification) с сохранением содержания, нормализованы priority/depends_on/author; формат акторов нормализован в 6 активных файлах; исправлена ссылка на перемещённую задачу в ретро от 2026-11-28; чекбоксы плана и DoD отмечены. Валидатор: 0 ошибок, 3 предупреждения вне скоупа. |
