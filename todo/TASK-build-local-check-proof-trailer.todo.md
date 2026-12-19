---
type: build
created: 2026-12-18 15:45:00 UTC (1797608700)
due: 
started: 2026-12-19 06:09:45 UTC (1797660585)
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
assignee: Бэкендер Тони (pi@glm-5.3-flash~high)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/build-local-check-proof-trailer
pr: 
status: in_progress
---

# TASK-build-local-check-proof-trailer: Маркер локального make check через commit trailer вместо .make-check.json

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
Маркер локального прогона `make check` хранится в отслеживаемом файле `.make-check.json`, который обязан меняться в **каждом** PR с правками кода (ссылается на конкретный SHA коммита). Из-за этого любые два параллельно открытых PR с кодом конфликтуют по этому файлу; после слияния одного PR остальные требуют синхронизации ветки (новый push) → GitHub сбрасывает апрув (`require_last_push_approval`) и владелец вынужден апрувить заново. Проблема повторяется (ретро 2026-11-29, 2026-12-16; в этой сессии — PR #595, #597, #598).

### Варианты или путь решения (Solution Sketch)
Перенести доказательство локального прогона из файла в **сообщение коммита** (commit trailer), которое при слияниях не конфликтует: `make check` после успеха печатает готовую строку-трейлер `Local-Check-Proof: <sha проверенного HEAD>`; финальный коммит PR (docs/todo, после кодовых) несёт этот трейлер в теле сообщения. `bin/local-check-proof` читает трейлер из `HEAD`-коммита вместо файла и по-прежнему требует, чтобы он ссылался на `HEAD^`. Файл `.make-check.json` удаляется из репозитория и добавляется в `.gitignore`.

### Ожидаемый результат (Expected Result)
PR с правками кода больше не содержат изменений `.make-check.json` → параллельные PR не конфликтуют; CI-джоба `local-check-proof` сохраняет ту же строгость (трейлер в HEAD ссылается на HEAD^); `make check` и документация обновлены; `make check` зелёный.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> Как тимлид/владелец, я хочу, чтобы доказательство локального `make check` не было отдельным файлом в diff каждого PR, чтобы параллельные PR не конфликтовали и не требовали повторных апрувов после синхронизации.

### Цель по SMART (Goal)
За 2026-12-18 перевести механику `local-check-proof` с файла `.make-check.json` на commit trailer `Local-Check-Proof: <sha>` с сохранением текущей строгости проверки (трейлер финального коммита == `HEAD^`), обновив `Makefile`, `bin/local-check-proof`, `.gitignore`, `AGENTS.md`, `docs/git-workflow/pull-request.md` и комментарий в `.github/workflows/ci.yml`.

## 2. Контекст и Границы (Context and Scope)

* **Где делаем:** `bin/local-check-proof`, `Makefile` (цель `check`, `local-check-proof`, pre-push хук), удаление `.make-check.json`, `.gitignore`, `.github/workflows/ci.yml` (комментарий), `AGENTS.md`, `docs/git-workflow/pull-request.md`.
* **Текущее состояние:** `make check` пишет `.make-check.json` (`{"commit": HEAD, "epoch", "utc"}`); `bin/local-check-proof` читает `commit` из файла и сравнивает с `git rev-parse HEAD^`; при отсутствии изменений кода — пропускает проверку; при изменении файла в PR — конфликт при параллельных PR.
* **Новая механика:**
  - `make check` (после успеха) печатает: готовую строку-трейлер `Local-Check-Proof: <full sha HEAD>` и подсказку добавить её в тело финального коммита PR (docs/todo), который создаётся **после** кодовых коммитов; файл не пишет.
  - `bin/local-check-proof`: для PR с правками кода читает тело `HEAD` (`git log -1 --format=%B`), ищет строку `^Local-Check-Proof: ([0-9a-f]{40})$`, требует её наличия и равенства `git rev-parse HEAD^`; для docs/todo-only PR — прежний пропуск.
  - `.make-check.json` удаляется из git и добавляется в `.gitignore` (локальные остатки не всплывают).
* **Границы (Out of Scope):**
  - изменение правил branch protection в GitHub (владелец);
  - изменение состава проверок `make check`;
  - механический pre-commit/pre-push гейт порядка (ретро-кандидат С-1) — не в этой задаче;
  - переименование job в `ci.yml` (оставить имя как есть, чтобы не ломать required checks).

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [ ] **R1.** `bin/local-check-proof` проверяет трейлер `Local-Check-Proof: <sha>` в теле `HEAD`-коммита (regex `^Local-Check-Proof: [0-9a-f]{40}$`) и требует равенства `HEAD^`; поведение для docs/todo-only PR и коды выхода сохранены. Сообщения об ошибках подсказывают новый порядок (кодовый коммит → `make check` → финальный коммит с трейлером).
- [ ] **R2.** `Makefile`: цель `check` после успеха не пишет `.make-check.json`, а печатает готовый трейлер с `git rev-parse HEAD` и подсказку; цель `local-check-proof` и pre-push хук работают с новым скриптом.
- [ ] **R3.** `.make-check.json` удалён из репозитория (`git rm`) и добавлен в `.gitignore`.
- [ ] **R4.** Документация согласована: `AGENTS.md` (раздел «Предварительные проверки»), `docs/git-workflow/pull-request.md` (раздел «Обязательные проверки»), комментарий в `.github/workflows/ci.yml`.
- [ ] **R5.** `make check` — зелёный; финальный коммит ветки несёт трейлер `Local-Check-Proof` с `HEAD^` (самопроверка новой механики на этой же ветке).

### 🟡 Желательно (Should Have)
- [ ] **S1.** Проверка новой механики на смоделированных сценариях: (а) валидный трейлер → pass; (б) отсутствующий/несовпадающий трейлер → fail; (в) docs/todo-only diff → pass без трейлера (команды фиксируются в отчёте исполнителя).
- [ ] **S2.** Комментарии-заголовки в `bin/local-check-proof` отражают новую механику.

### ⚫ Won't Have (Не будем делать)
- Не менять имя job «Local make check proof (marker)» в CI и required checks.
- Не добавлять pre-commit/pre-push автогенерацию трейлера.

## 4. План реализации (Implementation Plan)

*Заполняется исполнителем перед стартом. Ориентир:*

1. [ ] `bin/local-check-proof`: замена чтения файла на парсинг трейлера `HEAD`.
2. [ ] `Makefile`: вывод трейлера вместо записи маркера.
3. [ ] `git rm .make-check.json`, `.gitignore`.
4. [ ] Документация: `AGENTS.md`, `docs/git-workflow/pull-request.md`, `ci.yml`-комментарий.
5. [ ] Проверка сценариев S1 + `make check`.

## 5. Критерии приёмки (Definition of Done)

- [ ] `bin/local-check-proof` работает по трейлеру; ручная проверка: без трейлера на code-PR — fail с понятным сообщением; с трейлером на `HEAD^` — pass.
- [ ] `.make-check.json` отсутствует в репозитории и в `.gitignore`.
- [ ] Документация и комментарии не упоминают старую механику как действующую (grep `make-check.json` по `AGENTS.md`, `docs/git-workflow/pull-request.md`, `Makefile`, `ci.yml` — только исторические/пояснительные упоминания или отсутствуют).
- [ ] `make check` — зелёный.

## 6. Самопроверка (Verification)

```bash
grep -rn "make-check.json" AGENTS.md docs/git-workflow/pull-request.md Makefile .github/workflows/ci.yml bin/local-check-proof
git log -1 --format=%B | grep -E '^Local-Check-Proof: [0-9a-f]{40}$'
make check
```

## 7. Риски и зависимости (Risks and Dependencies)
- **Риск:** `git commit` с несколькими `-m`/редактором должен сохранять трейлер в теле — проверить, что regex ищет по строкам тела, а не только в последнем параграфе.
- **Риск:** открытые PR #597/#598 конфликтнуют с удалением `.make-check.json` (modify/delete) — разрешается при их синхронизации с `main` принятием удаления (вне этой задачи).
- **Зависимостей нет.**

## 8. Источники (Sources)
- `bin/local-check-proof`, `Makefile` (цели `check`, `local-check-proof`, `hooks-install`).
- Ретро: `docs/agents/team-retro/2026-11-29_09-25_writer-session-reset-pr530.md` (структурный конфликт «маркер — последний коммит PR»), `docs/agents/team-retro/2026-12-16_15-47-watch-subagent-small-fixes-batch.md` (П-1).

## 9. Комментарии (Comments)

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-18 15:45:00 UTC (1797608700) | Тимлид Алекс (pi@glm-5.3-flash~max) | Создание задачи |
