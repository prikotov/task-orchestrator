---
type: chore
created: 2026-12-19 11:05:42 UTC (1797678342)
due: 
started: 2026-12-19 11:23:18 UTC (1797679398)
completed: 2026-12-19 11:48:11 UTC (1797680891)
cancelled: 
value: V2
complexity: C2
priority: P2
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Аналитик Шерлок (pi@glm-5.3-flash~high)
assignee: Аналитик Шерлок (pi)
consultants: []
reviewer: 
approver: 
informed: []
branch: release/0.16.0
pr: https://github.com/prikotov/task-orchestrator/pull/600
status: done
---

# TASK-release-v0-16-0-preparation: Подготовить релиз v0.16.0

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- В `main` накоплен диапазон `v0.15.1..HEAD` (115 коммитов): новые `feat` (#544, #546, #558–#560, #584, #487), несовместимые изменения контракта командных профилей и уровня сложности, серия фиксов устойчивости `run-subagent` — потребители ещё не получили релиз.

### Варианты или путь решения (Solution Sketch)
- Ветка `release/0.16.0` от актуального `main` (`0904c291`): вырезать секцию `[0.16.0]` из `[Unreleased]` в `CHANGELOG.md` со сверкой состава по `git log v0.15.1..HEAD`, создать `docs/releases/v0.16.0/release-plan.md`, прогнать предрелизные проверки (включая `make phar-e2e`), открыть PR в `main`; после слияния и подтверждения владельца — тег `v0.16.0` и GitHub Release.

### Ожидаемый результат (Expected Result)
- PR `release/0.16.0` → `main` с обновлённым `CHANGELOG.md` и планом релиза; после слияния — тег `v0.16.0`, GitHub Release с PHAR-asset, зелёный workflow `Release Phar`.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> **Job Story:** Когда downstream-проект обновляет пакет, я хочу получить релиз `v0.16.0` с единым контрактом командных профилей и цепочкой резервных профилей сабагентов, чтобы обновление было предсказуемым, а все несовместимости были явно задокументированы.

### Цель по SMART (Goal)
- Подготовить выпуск `v0.16.0` (minor по SemVer для 0.x: в диапазоне есть `feat` и несовместимые изменения): CHANGELOG со сверкой состава, план релиза, зелёные предрелизные проверки и PR в `main` — 2026-12-19.

## 2. Контекст и Границы (Context and Scope)
- База: актуальный `main` — `0904c291`; ветка `release/0.16.0`.
- Scope: `CHANGELOG.md` (секция `[0.16.0] - 2026-12-19`, секция `[Unreleased]` удаляется по образцу прошлых релизов), `docs/releases/v0.16.0/release-plan.md`, эта задача, предрелизные проверки.
- Out of scope: правки кода в `src/`/`tests/`, слияние PR, создание тега и GitHub Release (после апрува и подтверждения владельца), задачи из `todo/backlog`.

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [x] Версия `0.16.0` (minor): в диапазоне `v0.15.1..HEAD` есть `feat` и несовместимые изменения (breaking → minor для 0.x по SemVer).
- [x] `CHANGELOG.md`: секция `[0.16.0] - 2026-12-19` с compare-ссылкой `v0.15.1...v0.16.0`, короткой summary-строкой, явной фиксацией несовместимости и категориями; состав сверен с `git log v0.15.1..HEAD` — `feat`/`fix`/breaking не потеряны (добавлены отсутствовавшие в `[Unreleased]` #486, #487, #530, #533/#534, #539, #543, #547, #558–#560, #561–#564, #582, #584, #590/#592 и агрегированные обновления зависимостей).
- [x] `docs/releases/v0.16.0/release-plan.md` по шаблону `docs/git-workflow/templates/release-plan.template.md`.
- [x] Предрелизные проверки зелёные: `composer validate --strict`, `vendor/bin/phpunit`, `vendor/bin/psalm`, `vendor/bin/deptrac`, `make phar-smoke PHAR_EXPECTED_VERSION=dev`, `make phar-e2e` (все зелёные, Box доступен — [отчёт о подготовке](../../docs/agents/reports/system-analyst/2026-12-19_18-17_release-v0-16-0-preparation.md)).
- [x] PR `release/0.16.0` → `main` создан (метка агента, CI), задача переведена в `done` до апрува: https://github.com/prikotov/task-orchestrator/pull/600
### ⚫ Won't Have (Не будем делать)
- Изменение кода в `src/` и `tests/`, слияние PR и публикация тега в рамках подготовки, правка опубликованных тегов.

## 4. План реализации (Implementation Plan)
1. [x] Создать задачу подготовки релиза в ветке `release/0.16.0`.
2. [x] Вырезать секцию `[0.16.0]` из `[Unreleased]` в `CHANGELOG.md` со сверкой состава диапазона.
3. [x] Создать `docs/releases/v0.16.0/release-plan.md`.
4. [x] Прогнать предрелизные проверки.
5. [x] Создать PR `release/0.16.0` → `main` — https://github.com/prikotov/task-orchestrator/pull/600.

## 5. Критерии приёмки (Definition of Done)
- [x] `CHANGELOG.md` содержит секцию `[0.16.0] - 2026-12-19`; состав `feat`/`fix`/breaking соответствует диапазону `v0.15.1..HEAD`; секция `[Unreleased]` удалена (пустая) по принятому образцу.
- [x] `docs/releases/v0.16.0/release-plan.md` содержит метаданные, состав, риски и несовместимость (с действиями для потребителей), порядок публикации, проверки до/после публикации, действия при проблеме.
- [x] Предрелизные проверки зелёные (composer validate --strict, phpunit, psalm, deptrac, phar-smoke, phar-e2e).
- [x] PR `release/0.16.0` → `main` создан и ждёт апрува владельца: https://github.com/prikotov/task-orchestrator/pull/600.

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
- Несовместимые изменения для потребителей (все описаны в «Changed (breaking)» CHANGELOG и в плане релиза): удалены fallback-шаблоны и флаги/env `runner`/`provider`/`model`/`reasoning` в `watch-subagent.sh`; роль без командного профиля не запускается; `agent:orchestrate`/`agent:run` требуют явный уровень сложности; поле `complexity` читается только из YAML front matter в строгом верхнем регистре.
- Риск: `make phar-e2e` требует Box — при недоступности зафиксировать в отчёте и плане релиза.
- Зависимость: слияние PR и публикация тега — только по явному подтверждению владельца; до апрува задача остаётся в `in_progress`/`review`.

## 8. Источники (Sources)
- [x] [RELEASE-POLICY.md](../../docs/releases/RELEASE-POLICY.md)
- [x] [release.md](../../docs/git-workflow/release.md)
- [x] Образцы прошлых релизов: [release-plan.md v0.15.1](../../docs/releases/v0.15.1/release-plan.md), задача `todo/done/TASK-release-v0-14-1-preparation.todo.md`

## 9. Комментарии (Comments)

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-19 11:05:42 UTC (1797678342) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Создание задачи |
| 2026-12-19 11:23:18 UTC (1797679398) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Самопроверка: состав CHANGELOG сверен с git log v0.15.1..HEAD (все feat/fix/breaking покрыты), план релиза сверен с шаблоном и планом v0.15.1; исправлен пункт #584 (после #599 маркер заменён трейлером Local-Check-Proof в теле финального коммита PR), отмечен Must-критерий предрелизных проверок по отчёту, проставлено started |
| 2026-12-19 11:38:42 UTC (1797680322) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Доработка по ревью Пуаро 2026-12-19 (CHANGES REQUESTED): CHANGELOG — снято ложное «по умолчанию C3» у --complexity (R-1), версии зависимостей сверены с composer.lock (R-2), summary сжата до 243 символов (R-3), убраны пустые строки списка Changed (breaking) (N-4); план релиза — плановая дата с поясом UTC, риски выкладки уточнены (115 коммитов), Box переформулирован как требование окружения, строка «Зависимости» синхронизирована с CHANGELOG (N-1…N-3); отчёты — 17 fix с #486, единая версия про «host TasK» (не опечатка), RELEASE-POLICY зафиксировано как наблюдение вне скоупа (N-5…N-7) |
