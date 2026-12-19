---
type: build
created: 2026-12-18 15:45:00 UTC (1797608700)
due: 
started: 2026-12-19 06:09:45 UTC (1797660585)
completed: 2026-12-19 07:13:17 UTC (1797664397)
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
pr: https://github.com/prikotov/task-orchestrator/pull/599
status: done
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
  - `bin/local-check-proof`: для PR с правками кода читает тело `HEAD` (`git log -1 --format=%b`), ищет строку `^Local-Check-Proof: ([0-9a-f]{40})$`, требует её наличия и равенства `git rev-parse HEAD^`; для docs/todo-only PR — прежний пропуск.
  - `.make-check.json` удаляется из git и добавляется в `.gitignore` (локальные остатки не всплывают).
* **Границы (Out of Scope):**
  - изменение правил branch protection в GitHub (владелец);
  - изменение состава проверок `make check`;
  - механический pre-commit/pre-push гейт порядка (ретро-кандидат С-1) — не в этой задаче;
  - переименование job в `ci.yml` (оставить имя как есть, чтобы не ломать required checks).

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [x] **R1.** `bin/local-check-proof` проверяет трейлер `Local-Check-Proof: <sha>` в теле `HEAD`-коммита (regex `^Local-Check-Proof: [0-9a-f]{40}$`) и требует равенства `HEAD^`; поведение для docs/todo-only PR и коды выхода сохранены. Сообщения об ошибках подсказывают новый порядок (кодовый коммит → `make check` → финальный коммит с трейлером).
- [x] **R2.** `Makefile`: цель `check` после успеха не пишет `.make-check.json`, а печатает готовый трейлер с `git rev-parse HEAD` и подсказку; цель `local-check-proof` и pre-push хук работают с новым скриптом.
- [x] **R3.** `.make-check.json` удалён из репозитория (`git rm`) и добавлен в `.gitignore`.
- [x] **R4.** Документация согласована. Поставляемая в PR часть — `AGENTS.md` (раздел «Предварительные проверки») и комментарий в `.github/workflows/ci.yml` (+ `Makefile`/`bin/local-check-proof` из R1–R2). Каталог `docs/git-workflow/` — git-ignored локальная копия документации пакета `prikotov/git-workflow` (решение по TASK-build-ci-drop-phpunit-duplicate: перенос в upstream не планируется, правило действует из `AGENTS.md` проекта), в PR не входит: правки `pull-request.md` («Обязательные проверки») и `commits.md` (трейлер вместо маркера, снято устаревшее исключение про `--no-verify` при конфликте маркера) выполнены в локальной копии.
- [x] **R5.** `make check` — зелёный; финальный коммит ветки несёт трейлер `Local-Check-Proof` с `HEAD^` (самопроверка новой механики на этой же ветке; механика самопроверена на изолированных клонах). Завершающий шаг закрывается владельцем финальным коммитом (коммиты исполнителю запрещены постановкой) — условие merge, апрув кода его не отменяет.

### 🟡 Желательно (Should Have)
- [x] **S1.** Проверка новой механики на смоделированных сценариях: (а) валидный трейлер → pass; (б) отсутствующий/несовпадающий трейлер → fail; (в) docs/todo-only diff → pass без трейлера. Протокол (команды и выводы, 8 сценариев) сохранён отчётом исполнителя: [`docs/agents/reports/backend-developer/2026-12-19_13-55_task-build-local-check-proof-trailer-impl.md`](../../docs/agents/reports/backend-developer/2026-12-19_13-55_task-build-local-check-proof-trailer-impl.md).
- [x] **S2.** Комментарии-заголовки в `bin/local-check-proof` отражают новую механику.

### ⚫ Won't Have (Не будем делать)
- Не менять имя job «Local make check proof (marker)» в CI и required checks.
- Не добавлять pre-commit/pre-push автогенерацию трейлера.

## 4. План реализации (Implementation Plan)

*Заполнено исполнителем (Бэкендер Тони) перед стартом. Ориентир:*

1. [x] `bin/local-check-proof`: замена чтения файла на парсинг трейлера `HEAD` — тело через `git log -1 --format=%b`, ровно одна строка по regex `^Local-Check-Proof: [0-9a-f]{40}$` (0 → fail с подсказкой порядка, >1 → fail), sha из трейлера сравнивается с `git rev-parse HEAD^`; regex по строкам всего тела — трейлер в любом абзаце тела (несколько `-m`) ловится; коды выхода и docs/todo-пропуск без изменений.
2. [x] `Makefile`: цель `check` — убрать запись `.make-check.json`, печатать готовую строку `Local-Check-Proof: <full sha HEAD>` + подсказку (финальный docs/todo-коммит после кодовых); описание цели `local-check-proof` — «трейлер» вместо «маркер».
3. [x] `git rm --cached .make-check.json` + строка `/.make-check.json` в `.gitignore` (локальные остатки не всплывают).
4. [x] Документация: `AGENTS.md` («Предварительные проверки» — трейлер вместо маркера), `docs/git-workflow/pull-request.md` («Обязательные проверки» + порядок кодовый коммит → `make check` → финальный коммит с трейлером), `.github/workflows/ci.yml` — два комментария (шапка job `test` и job `local-check`) без смены имени job и id.
5. [x] Проверка сценариев S1 в изолированном клоне (`tmp/`, коммиты только там — рабочая ветка не коммитится): (а) валидный трейлер на HEAD^ → pass; (б) нет трейлера / неверный sha / два трейлера / не 40 hex → fail; (в) docs-only diff → pass без трейлера. Затем `make check` в основном репо.

## 5. Критерии приёмки (Definition of Done)

- [x] `bin/local-check-proof` работает по трейлеру (поиск построчно только в теле коммита, `%b`; трейлер в subject-строке не принимается); ручная проверка: без трейлера на code-PR — fail с понятным сообщением; с трейлером на `HEAD^` — pass. Подтверждено интеграционными тестами `LocalCheckProofHooksTest` (16 тестов: дубликат, некорректный формат, трейлер только в subject, старый `.make-check.json` с верным sha) и протоколом S1 на изолированном клоне (отчёт — см. S1).
- [x] **R5 — условие merge (за владельцем):** финальный docs/todo-коммит ветки обязан нести в теле трейлер `Local-Check-Proof: <sha HEAD^>` (строка печатается `make check`); до этого коммита CI-джоба `local-check` на ветке красная — ожидаемо. Апрув кода это условие не отменяет.
- [x] `.make-check.json` отсутствует в репозитории и в `.gitignore` (`git rm --cached` + `/.make-check.json` в `.gitignore`, локальный остаток игнорируется).
- [x] Документация и комментарии не упоминают старую механику как действующую (grep `make-check.json` по `AGENTS.md`, `docs/git-workflow/pull-request.md`, `Makefile`, `ci.yml` — только исторические/пояснительные упоминания или отсутствуют; остались 2 исторических: пояснение в `ci.yml` «раньше — файл-маркер» и в шапке `bin/local-check-proof` со ссылкой на задачу).
- [x] `make check` — зелёный (2163 тестов, 7492 assertions, 2 skipped — средовые; Psalm/PHPStan/Deptrac/PHPMD/PHPCS — чисто; трейлер печатается в конце прогона).

## 6. Самопроверка (Verification)

```bash
grep -rn "make-check.json" AGENTS.md docs/git-workflow/pull-request.md Makefile .github/workflows/ci.yml bin/local-check-proof
git log -1 --format=%b | grep -E '^Local-Check-Proof: [0-9a-f]{40}$'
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

* Исполнитель (2026-12-19): помимо перечисленных файлов обновлены интеграционные тесты механики — `tests/Integration/Bin/LocalCheckProofHooksTest.php` (сценарии переведены на трейлер, добавлены кейсы «дубликат трейлера» и «не 40 hex», 14 тестов) и фикстура `tests/Integration/Bin/LocalCheckProofRepoFixture.php` (`writeMarker`/`stage` → `commitTrailer`).
* Исполнитель (2026-12-19): финальный коммит с трейлером — за владельцем (коммиты запрещены постановкой). Порядок: закоммитить правки (последний кодовый коммит) → `make check` (напечатает трейлер с sha этого коммита) → финальный docs/todo-коммит (перенос задачи в `todo/done/`, поле PR) с телом: subject + строка `Local-Check-Proof: <sha из вывода make check>` (второй `-m`). Проверка: `git log -1 --format=%b | grep -E '^Local-Check-Proof: [0-9a-f]{40}$'` + `make local-check-proof BASE_SHA=<merge-base с main>`.
* Исполнитель (2026-12-19): при прогоне S1 ошибочный `cd` временно создал ветку `s1-code` с 6 пустыми коммитами в основном репозитории — состояние восстановлено (ветка удалена, HEAD задачи не тронут, правки рабочего каталога целы); S1 перезапущен корректно с абсолютными путями.
* Исполнитель (2026-12-19): `validate-language` в warning mode (20 файлов) — не блокирует; статус pre-existing, вне скоупа задачи.
* Исполнитель (2026-12-19, доработка по ревью Пуаро, отчёт `docs/agents/reports/code-reviewer-backend/2026-12-19_13-43_local-check-proof-trailer-review.md`): N-1 — `docs/git-workflow/commits.md` обновлён в локальной git-ignored копии пакета (трейлер вместо маркера, снято устаревшее исключение про `--no-verify`); R4/DoD переформулированы (поставляются `AGENTS.md` + `ci.yml` + `Makefile`/`bin`, `docs/git-workflow/` — копия пакета). N-2 — протокол S1 сохранён отчётом в `docs/agents/reports/backend-developer/` (8 сценариев на свежем изолированном клоне в системном `/tmp`, по финальной версии скрипта); R5 помечен в DoD как условие merge, закрываемое владельцем. N-3 — добавлен тест `prePushRejectsLegacyMarkerFile`. N-4 — поиск трейлера переведён с `%B` на `%b` (subject исключён; трейлер в subject не принимается) + тест `prePushRejectsTrailerInSubjectOnly`. N-5 — опечатка «постатрочный» → «построчный» исправлена.

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-18 15:45:00 UTC (1797608700) | Тимлид Алекс (pi@glm-5.3-flash~max) | Создание задачи |
| 2026-12-19 06:24:29 UTC (1797661469) | Бэкендер Тони (pi@glm-5.3-flash~high) | Реализация: маркер .make-check.json заменён на commit trailer Local-Check-Proof (bin/local-check-proof, Makefile, .gitignore, AGENTS.md, docs/git-workflow/pull-request.md, ci.yml-комментарии); интеграционные тесты переведены на трейлер + 2 новых кейса; S1 на изолированных клонах; make check зелёный. Коммиты и финальный трейлер — за владельцем. |
| 2026-12-19 06:55:00 UTC (1797663300) | Бэкендер Тони (pi@glm-5.3-flash~high) | Доработка по ревью Пуаро (N-1…N-5): commits.md в локальной копии пакета; R4/DoD — поставка AGENTS.md+ci.yml(+Makefile/bin); протокол S1 отчётом; R5 в DoD — условие merge за владельцем; тест «старый .make-check.json не принимается»; поиск трейлера только в теле (%b) + тест subject-only; опечатка «построчный». |
