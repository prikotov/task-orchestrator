---
type: chore
created: 2026-12-22 12:04:06 UTC (1797941046)
due: 
started: 2026-12-22 12:04:41 UTC (1797941081)
completed: 2026-12-22 12:11:20 UTC (1797941480)
cancelled: 
value: V2
complexity: C2
priority: P2
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Аналитик Шерлок (pi@deepseek-v4.1-flash-1214~high)
assignee: Аналитик Шерлок (pi@deepseek-v4.1-flash-1214~high)
consultants: []
reviewer: 
approver: 
informed: []
branch: release/0.16.1
pr: https://github.com/prikotov/task-orchestrator/pull/609
status: done
---

# TASK-release-v0-16-1-preparation: Подготовить релиз v0.16.1

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- В `main` после `v0.16.0` вошли исправление сохранения `started_at` сессии динамической цепочки (#608) и указатель на правило о соавторах коммитов (#604) с обновлением dev-зависимости `prikotov/git-workflow` до `v0.4.4`; потребители ещё не получили эти изменения в релизе.

### Варианты или путь решения (Solution Sketch)
- Ветка `release/0.16.1` от актуального `main` (`6bda0ad5`): добавить секцию `[0.16.1]` в `CHANGELOG.md`, создать `docs/releases/v0.16.1/release-plan.md`, пройти предрелизные проверки, открыть PR в `main` от имени бота; после слияния и подтверждения владельца — тег `v0.16.1` и GitHub Release с PHAR-asset.

### Ожидаемый результат (Expected Result)
- PR `release/0.16.1` → `main` с `CHANGELOG.md` и планом релиза; после слияния — тег `v0.16.1`, успешный workflow `Release Phar` и GitHub Release с PHAR-asset.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> **Job Story:** Когда downstream-проект обновляет пакет, я хочу получить патч-релиз `v0.16.1` с исправлением `started_at` и актуальным правилом коммитов, чтобы не терять метку старта сессии при перезаписи.

### Цель по SMART (Goal)
- Подготовить выпуск `v0.16.1` (`patch`: в диапазоне только `fix` и `docs`/`chore`), с обновлённым CHANGELOG, планом релиза, зелёными проверками и PR в `main` — 2026-12-22.

## 2. Контекст и Границы (Context and Scope)

- База: `main` — `6bda0ad5`; ветка `release/0.16.1`.
- Scope: `CHANGELOG.md` (секция `[0.16.1] - 2026-12-22`), `docs/releases/v0.16.1/release-plan.md`, эта задача, предрелизные проверки.
- Out of scope: правки кода в `src/`/`tests/`, слияние PR, тег и GitHub Release (после подтверждения владельца), задачи из `todo/backlog`.

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [x] Версия `0.16.1` (`patch`): в `v0.16.0..HEAD` только `fix` (#608) и `docs`/`chore` (#604).
- [x] `CHANGELOG.md`: секция `[0.16.1] - 2026-12-22` с compare-ссылкой `v0.16.0...v0.16.1`, короткой summary-строкой и явным указанием отсутствия несовместимых изменений.
- [x] `docs/releases/v0.16.1/release-plan.md` по шаблону `docs/git-workflow/templates/release-plan.template.md`.
- [x] Предрелизные проверки зелёные: `composer validate --strict`, `vendor/bin/phpunit`, `vendor/bin/psalm`, `vendor/bin/deptrac`, `make phar-smoke PHAR_EXPECTED_VERSION=dev`, `make phar-e2e`.
- [x] PR `release/0.16.1` → `main` создан от имени `prikotov-agent[bot]` с меткой `pi`, задача переведена в `done` до апрува.
### ⚫ Won't Have (Не будем делать)
- Изменение кода в `src/`/`tests/`, слияние PR и публикация тега в рамках подготовки, правка опубликованных тегов.

## 4. План реализации (Implementation Plan)
1. [x] Создать задачу подготовки релиза в ветке `release/0.16.1`.
2. [ ] Добавить секцию `[0.16.1]` в `CHANGELOG.md`.
3. [ ] Создать `docs/releases/v0.16.1/release-plan.md`.
4. [ ] Прогнать предрелизные проверки.
5. [ ] Создать PR `release/0.16.1` → `main` и перевести задачу в `done`.

## 5. Критерии приёмки (Definition of Done)
- [x] `CHANGELOG.md` содержит секцию `[0.16.1] - 2026-12-22` с составом `fix`/`docs`/`chore` диапазона `v0.16.0..HEAD`.
- [x] `docs/releases/v0.16.1/release-plan.md` содержит метаданные, состав, риски, порядок публикации, проверки до/после, действия при проблеме.
- [x] Предрелизные проверки зелёные (composer validate --strict, phpunit, psalm, deptrac, phar-smoke, phar-e2e).
- [x] PR `release/0.16.1` → `main` создан и ждёт апрува владельца: https://github.com/prikotov/task-orchestrator/pull/609.

## 6. Самопроверка (Verification)
```bash
composer validate --strict
vendor/bin/phpunit
vendor/bin/psalm
vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress
make phar-smoke PHAR_EXPECTED_VERSION=dev
make phar-e2e
php vendor/bin/todo-md validate
```

## 7. Риски и зависимости (Risks and Dependencies)
- Риск исправления #608: меняется поведение `ChainSessionWriter` при перезаписи сессии — покрыто тестом `ChainSessionWriterStartedAtTest`; обратная совместимость сохранена.
- Миграций данных и изменений переменных окружения нет.
- Зависимость: слияние PR и публикация тега — только по явному подтверждению владельца.
- `make phar-e2e` требует Box — Box доступен.

## 8. Источники (Sources)
- [x] [RELEASE-POLICY.md](../../docs/releases/RELEASE-POLICY.md)
- [x] [release.md](../../docs/git-workflow/release.md)
- [x] Образцы прошлых релизов: [release-plan.md v0.16.0](../../docs/releases/v0.16.0/release-plan.md), задача `todo/done/TASK-release-v0-16-0-preparation.todo.md`

## 9. Комментарии (Comments)

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-22 12:04:06 UTC (1797941046) | Аналитик Шерлок (pi@deepseek-v4.1-flash-1214~high) | Создание задачи |
