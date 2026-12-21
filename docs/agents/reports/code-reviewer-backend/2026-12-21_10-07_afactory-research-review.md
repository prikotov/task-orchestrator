# Ревью: исследование afactory как конвейерного оркестратора (этап 1r) — ветка `task/research-agent-frameworks-batch`

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend_puaro)
**Дата:** 2026-12-21, окно проверки 09:55–10:07 UTC (16:55–17:07 +07)
**Объект:** незакоммиченное рабочее дерево ветки `task/research-agent-frameworks-batch`. Состав набора:
- новый [afactory-comparison.md](../../../research/framework-comparisons/afactory-comparison.md) (254 строки, untracked);
- правка [agent-frameworks-summary.md](../../../research/agent-frameworks-summary.md) (+43/−21): строка #41, счётчики 41/41, Executive Summary, блок рекомендаций `#### afactory`, тренды (agent loop / SKILL.md / MCP / compression / security / sub-agents / уровни абстракции), языковая таблица, §14 «Отдельные наблюдения», Change History;
- правка [TASK-research-afactory.todo.md](../../../../todo/done/TASK-research-afactory.todo.md) (+36/−35): чекбоксы Must/Should/план/DoD, запись в Change History (строки 160–166);
- правка [EPIC-research-agent-frameworks-comparison.todo.md](../../../../todo/EPIC-research-agent-frameworks-comparison.todo.md) (+2/−1): строка этапа 1r, запись в Change History (строки 209–257);
- новый отчёт аналитика [2026-12-21_09-49_afactory-research.md](../system-analyst/2026-12-21_09-49_afactory-research.md) (92 строки, untracked);
- в дереве есть также неотносящаяся к задаче правка [TASK-research-orchestration-flow-kit.todo.md](../../../../todo/done/TASK-research-orchestration-flow-kit.todo.md) (+1/−1, поле `branch`) — см. O7.

**Задача:** TASK-research-afactory (эпик EPIC-research-agent-frameworks-comparison, этап 1r)

---

## Вердикт

**CHANGES REQUESTED** — 1 блокирующее замечание (R1), 8 минорных (N1–N8), 7 наблюдений (O1–O7).

Содержательная часть сильная: классификация верна, механики описаны по первоисточникам, счётчики и тренды пересчитаны арифметически верно (41/41; 20/31/22/15; security 8→9; sub-agents 27→28; уровни 19→20), устаревших «40/40» нет, секретов и мусора нет, чекбоксы Won't Have не отмечены, front matter и Change History оформлены. Блокирует одно: центральное сравнительное утверждение «у afactory нет `fix_iterations`-паритета» не подтверждается снапшотом `v0.15.4` — в нём есть first-class механика bounded repair после embedded review и конфигурируемая политика раундов ревью, которые в отчёте не разобраны вовсе.

---

## 1. Объём и метод проверки

- Diff прочитан целиком (5 файлов), новые файлы — полностью.
- Утверждения сверены со снапшотами, которые использовал аналитик: `/tmp/research/afactory-v0154` (тег `v0.15.4`) и `/tmp/research/afactory-main` (main на 2026-12-21). Привязка снапшотов перепроверена **независимо** от аналитика через GitHub API (blob-SHA файлов): см. §5.1.
- Запрошены первоисточники: `README.md`, `docs/architecture.md`, `docs/tasks.md`, `docs/task-execution/`, `docs/providers.md`, `docs/non-goals.md`, `docs/design/`, `docs/adr/`, `schemas/`, `crates/` (35+ файлов), `.af/`.
- Прогнаны `php vendor/bin/todo-md validate`, `make md-links`, `make validate-todo`; отдельно — гигиена (секреты, гомоглифы, CR/zero-width, trailing whitespace).
- `af` не запускался — рантайм-поведение не проверялось (совпадает с ограничением самого отчёта).

## 2. Блокирующие замечания (R)

### R1. Утверждение «нет `fix_iterations`-паритета» не подтверждено: в `v0.15.4` есть bounded repair после embedded review и first-class политика раундов

**Где:**
- [afactory-comparison.md](../../../research/framework-comparisons/afactory-comparison.md): строка 24 (§1, «нет … `fix_iterations`-паритета»), строка 167 (§12, «Error handling», колонка «у нас — … циклы исправления», вывод «CB и fallback у afactory нет»), строка 183 (§13, строка сравнения с `task-orchestrator`);
- [agent-frameworks-summary.md](../../../research/agent-frameworks-summary.md): строка 61 (ячейка `Error handling` строки #41 — «нет CB/fallback/fix_iterations»), строка 80 (Executive Summary №1), строка 84 (Executive Summary №3), строка 887 (запись Change History — не переписывать, только добавить новую);
- [EPIC-research-agent-frameworks-comparison.todo.md](../../../../todo/EPIC-research-agent-frameworks-comparison.todo.md): строка 169 (строка этапа 1r — «без CB/fallback/cost-бюджета/`fix_iterations`»).

**Что показывает первоисточник (снапшот `v0.15.4`):**
- `docs/task-execution/bounded-repair.md` — отдельная документированная механика: `implement → embedded Review → checks → reviewers → review_accept`; при исходе `failed` выполняется **bounded repair** (repair original claims → seal S2 → rebind claims → check S2 → независимый fix verifier → targeted acceptance) с потолком «three-Attempt ceiling» на repair-вызов и одним родительским лимитом задачи;
- `schemas/task-catalog-v2.json` — политика ревью каталога содержит **required** `max_rounds`, а также `clean_rounds` и `allow_targeted_repairs`; собственный `.af/task-catalog.toml` afactory: `generation = 2`, `gate = "major"`, `clean_rounds = 1`, `max_rounds = 2`, `allow_targeted_repairs = false`;
- `docs/task-execution/heavy-review.md:46` — `allow_targeted_repairs` как ось политики маршрута ревью.

Иными словами, «прогон ревью → правки → повторная проверка с потолком итераций» у afactory есть: как доменная механика раундов ревью и bounded repair. Чего нет — универсального chain-level конструктора `fix_iterations` (именованные группы шагов произвольной цепочки). Формулировка «нет `fix_iterations`-паритета» в текущем виде читается как «циклов исправления нет вообще» и вводит читателя в заблуждение; она же — опора центрального вывода «первый проект с частичным паритетом».

**Требуемое исправление:**
1. Добавить в comparison-отчёт разбор механики: новый подпункт в §8/§12 (или отдельный §) про `review_accept → bounded repair → targeted acceptance`, политику `max_rounds`/`clean_rounds`/`allow_targeted_repairs`, потолок попыток и «один родительский allowance».
2. Переформулировать вывод в §1, §12, §13: не «нет `fix_iterations`-паритета», а, например, «нет chain-level конструктора `fix_iterations` (именованные группы шагов); функциональный аналог — bounded repair после embedded review + политика раундов ревью (`max_rounds`, `clean_rounds`, `allow_targeted_repairs`), без настраиваемых пользователем групп».
3. Синхронно поправить сводку (строка #41 в колонке `Error handling`, Executive Summary №1 и №3) и строку этапа 1r эпика; добавить **новую** запись в Change History обоих файлов (старые записи не переписывать).

## 3. Минорные замечания (N)

### N1. Перечень раннеров/провайдеров неполон: пропущены Antigravity и Kimi Code CLI
**Где:** [afactory-comparison.md](../../../research/framework-comparisons/afactory-comparison.md):22 (§1: «`claude -p`, `codex exec` и Pi … а также обычные shell-команды»), :43 (mermaid, «claude -p / codex exec / Pi + commands»), :169 (§12 `Extensibility`: «runner-адаптеры (claude/codex/pi)»); [agent-frameworks-summary.md](../../../research/agent-frameworks-summary.md):61 (та же формулировка).
**Факт по снапшоту `v0.15.4`:** в воркспейсе 5 раннеров — `af-runner-claude`, `af-runner-codex`, `af-runner-pi`, **`af-runner-antigravity`** (1452 строк, `agy acp --stdio`), **`af-runner-kimi-cli`** (2927 строк); `docs/providers.md:113` — `af provider detect` сканирует CLI-контексты Claude, Codex, **Antigravity** и **Kimi**; :124–136 — «Antigravity (`agy`) и Kimi Code CLI (`kimi`) разделяют этот реестр».
**Требуемое исправление:** перечислить пять адаптеров (или сказать «claude/codex/pi/antigravity/kimi + command workers») в §1, §10, §12 и в строке #41 сводки. Заодно снимается унаследованное из постановки утверждение «раннеры только Claude/Codex/Pi».

### N2. «~сотню пинов пакетов» не соответствует снапшоту
**Где:** [afactory-comparison.md](../../../research/framework-comparisons/afactory-comparison.md):71.
**Факт:** `.af/task-catalog.toml` содержит **37** записей `[packages.*]` (36 строк `sha256:`), `.af/af.lock` — 6 `[workers.*]`; всего 18 `instructions.md` и 16 `pipeline.toml` в `.af/task-packages/`. «Сотня» завышена примерно втрое.
**Требуемое исправление:** заменить на точное число («37 пинов пакетов и 6 воркеров») или нейтральное «несколько десятков пинов».

### N3. В сводке остался устаревший счётчик: §1 «Уникальная позиция task-orchestrator»
**Где:** [agent-frameworks-summary.md](../../../research/agent-frameworks-summary.md):514 — «**По 40 подготовленным исследовательским артефактам** не найден проект с тем же полным набором…».
**Проблема:** Executive Summary (строка 80) и преамбула трендов (строка 510) обновлены до 41 и упоминают afactory, а §1 — нет. Это тот же класс дефекта, что и прошлый рассинхрон 39→40: читатель получает два разных счётчика в одном документе.
**Требуемое исправление:** «По 41 подготовленным…», добавить afactory как проект с частичным паритетом (полный набор по-прежнему не найден — формулировка остаётся верной).

### N4. Гомоглиф в §13
**Где:** [afactory-comparison.md](../../../research/framework-comparisons/afactory-comparison.md):180 — «…гейтами и **постатейным** учётом», где в середине слова стоит латинская `a` вместо кириллической (визуально неотличимо).
**Требуемое исправление:** «постатейным».

### N5. Нерасшифровываемый термин «post-artem» в §11
**Где:** [afactory-comparison.md](../../../research/framework-comparisons/afactory-comparison.md):159 — «span-каталог телеметрии с **post-artem** атрибутами процессов».
**Проблема:** такого слова нет ни в отчёте, ни в источниках; читатель не понимает, о чём речь.
**Требуемое исправление:** заменить на проверяемое описание, например «атрибутами процессов по завершении попытки (`af.rusage.user_ms`/`system_ms`/`max_rss_bytes`, `af.stdout_bytes`, `af.stderr_bytes`)» — см. `docs/telemetry.md:117–118`.

### N6. Неточности в отчёте аналитика
**Где:** [2026-12-21_09-49_afactory-research.md](../system-analyst/2026-12-21_09-49_afactory-research.md):22, :24.
- «полный comparison-отчёт (17 разделов)» — фактически **18** разделов (§0 «Ограничения» + §1–§17);
- «Must Have (12)» — фактически **13** пунктов (`grep -c` по секции: 13 отмеченных);
- «Front matter (`status`/`pr`/`assignee`/`started`) не менялся» — на момент проверки эти поля заполнены (`status: review`, `started: 2026-12-21 09:35:50 UTC`, `assignee`, `branch`) тимлидом; корректнее «аналитик front matter не менял».
**Требуемое исправление:** уточнить три формулировки (это отчёт о процессе, статус задачи он не меняет).

### N7. Эпик: в строке этапа 1r указан статус `in_progress`, задача уже в `review`
**Где:** [EPIC-research-agent-frameworks-comparison.todo.md](../../../../todo/EPIC-research-agent-frameworks-comparison.todo.md):169 — «Статус: in_progress (research-артефакты готовы; приёмка, done и чекбокс стадии — за тимлидом)».
**Требуемое исправление:** привести к фактическому состоянию («Статус: review — на приёмке у тимлида; чекбокс стадии не отмечен намеренно»). Запись Change History от 2026-12-21 (строка 257) не переписывать — она историческая.

### N8. Чекбоксы отмечены против буквальных критериев «#40 / 40/40»
**Где:** [TASK-research-afactory.todo.md](../../../../todo/done/TASK-research-afactory.todo.md):75 (Must Have), :97 (план п. 6), :105 (DoD) — все `[x]`, при этом буквальный текст требует «строка #40, счётчики (40/40)», а фактически сделано #41/41.
**Оценка:** расхождение **задокументировано** (Change History задачи, строка 166; эпика, строка 257; §0 отчёта) — по [функциональному ревью](../../../guide/review-functional.md) осознанное отступление оформляется записью в файле задачи **с причиной и утверждением тимлида**. Причина есть, утверждения пока нет — это шаг приёмки.
**Требуемое исправление:** либо аннотировать пункты («фактически #41/41 — номер #40 занят Paseo, см. Change History»), либо явно зафиксировать утверждение отступления в записи Change History при приёмке. Формулировки постановки менять только по слову тимлида.

## 4. Наблюдения (O)

- **O1. Ранжирование безопасности без критерия.** §12, строка 170: «afactory — самая зрелая модель безопасности трека **после Codex**». В таблице тренда безопасности девять проектов, и Zeroclaw (6 слоёв), Claude Code, OpenHands SDK сопоставимы по глубине; критерий ранга не назван. Либо дать критерий, либо снять «после Codex».
- **O2. Нет методики подтверждения привязки снапшота.** В stage 1s ревью требовало именно этого. Я проверил независимо (§5.1) — привязка верна, но её стоит задокументировать в отчёте (как §16 у Paseo): тег `v0.15.4` = commit `ab2bd5b3…`, снапшот main = `278b5cde` (blob-SHA файлов совпали).
- **O3. Эпик сохраняет устаревшие числа рядом с результатами.** Строка 169: «воркспейс ~20 крейтов, 357 ADR» и в том же предложении результаты исследования, где фактически **30** крейтов и **376** файлов ADR. Стоит выровнять или пометить «по постановке».
- **O4. Критерий числителя тренда безопасности.** Sandcastle (sandbox isolation как ядро продукта) остаётся вне девятки при сопоставимом с afactory профиле — особенность пред-существующая, но после добавления afactory её стоит проговорить явно.
- **O5. «`af onboard`-превью тоже token-free» (§4, строка 81)** — прямой формулировки в `docs/` нет (превью пишет файлы и сообщает о недостающих провайдерах; token-free зафиксирован для плана: `docs/agents.md:36`). Снизить категоричность или дать ссылку.
- **O6. Drive-by правка без записи в Change History.** Сводка, строка 749: «не включён в числитель **25**» → «**28**». Правка корректна (прежнее значение было устаревшим ещё с #39), но в Change History не отражена, в отличие от соседних счётчиков.
- **O7. Изменение вне scope задачи.** В дереве правится [TASK-research-orchestration-flow-kit.todo.md](../../../../todo/done/TASK-research-orchestration-flow-kit.todo.md) (поле `branch`), не упомянутое ни в отчёте аналитика, ни в наборе изменений TASK-research-afactory. Либо включить в описание PR как подготовку пакета, либо вынести отдельно.

## 5. Проверка фактической достоверности

### 5.1. Привязка снапшотов (независимая сверка)

| Проверка | Результат |
|---|---|
| GitHub API: репозиторий | Apache-2.0, Rust, **102★**, **9 forks**, **364 open issues**, created **2026-08-22**, pushed **2026-12-21T08:44:17Z** — совпадает с шапкой отчёта |
| Тег `v0.15.4` | commit **`ab2bd5b33a65cf0c578f40e49fc2ed2738d33a00`**, published **2026-12-09T12:55:03Z** — совпадает |
| Снапшот `/tmp/research/afactory-v0154` ↔ коммит тега | blob-SHA `docs/architecture.md` = `b681b6d5…` совпал с API для `ab2bd5b3` — **привязка верна** |
| main `278b5cde…` | commit существует, дата **2026-12-21T07:37:19Z** — совпадает |
| Снапшот `/tmp/research/afactory-main` ↔ `278b5cde` | blob-SHA `docs/architecture.md` и `CHANGELOG.md` совпали с API — **привязка верна** |
| Текущий main на момент ревью | `0412bb4c` (2026-12-21T09:42:37Z) — main ушёл вперёд, это нормально: отчёт привязан к воспроизводимому снапшоту |

### 5.2. Выборочная сверка утверждений отчёта с первоисточниками (32 проверки)

| Утверждение | Первоисточник (v0.15.4) | Результат |
|---|---|---|
| «reserve before spending, and charge what was spent even when it was wasted» | `crates/af-attempt/src/budget.rs`, первая строка модуля | ✅ дословно |
| «tightest limit refuses by name» | там же: «the tightest binding limit is the one that refuses, and the error says which» | ✅ |
| Резервирование до dispatch, all-or-nothing, отказ по имени лимита; overrun закрывает новые admission | `docs/tasks.md` (task settlement), `budget.rs` | ✅ |
| Onboard-дефолты: 400 000 токенов / 30 мин на Attempt ревьюера; 6 000 000 / 16 попыток / ~6 ч; verification-резерв 2 000 000 / 8 попыток / 3 ч | `crates/af/src/onboard/templates/{correctness,bugs}/worker.toml`:84–85; `crates/af/src/onboard/tasks.rs:6` | ✅ (6 000 000; 16; wall 22 000 000 мс ≈ 6,1 ч; 2 000 000/8/10 800 000) |
| `not_run` — first-class статус с причиной, блокирует гейт как отказ | `docs/architecture.md` §Check nodes; `crates/af-check/src/gate.rs:119` (тест `a_check_that_could_not_run_blocks_exactly_like_a_failure`) | ✅ |
| Vacuous gate блокирует | `docs/architecture.md:318` («pinned by `a_vacuous_gate_blocks` в `crates/af-check/src/gate.rs`»), `gate.rs:134` | ✅ |
| Typed argument slots: программа/опции — доверенные литералы, значения из диффа untrusted | `docs/architecture.md` §Typed argument slots | ✅ |
| Каждое исполнение — неизменяемый `CheckResult@1` | `docs/architecture.md` §Check nodes | ✅ |
| Cause-таксономия: `check_failed` / `check_flaky_then_failed` / `preflight_failed` → `gate_failed` (exit 5) | `docs/tasks.md:318–345` | ✅ |
| Фазы/исходы и exit codes 0/3/4/5/6/7/8 (+1 ошибка, 2 usage) | `docs/tasks.md:310–330` | ✅ |
| Для review: 0 pass / 3 fail / 4 incomplete (missing reviewer → Inconclusive) | `docs/task-execution/review-task.md:84–92` | ✅ |
| `next_action` — машиночитаемый контракт, «never parse the prose» | `docs/agents.md:164`, `docs/tasks.md` §Task states | ✅ |
| `af review plan` / `af task plan` token-free, план записывается, resume `--confirm-plan PLAN_ID` | `docs/agents.md:36, 69, 118, 226` | ✅ |
| Отказ не влезающего в лимиты плана — `af/task-selection@3`, `next_action` = `--fit` | `docs/agents.md:113` | ✅ |
| Инспекция плана `af/task-plan-inspection@8` | `docs/architecture.md:470`; `docs/task-execution/review-task.md:147` | ✅ |
| `af review decide` — zero-token, закрытый batch `af.review-decisions/1`, 1–32 действия, ≤256 KiB, `actor` не кред | `docs/task-execution/review-task.md:113–147` | ✅ («one to 32 actions», «bounded to 256 KiB», «the actor string itself is not an authentication credential») |
| Отчёт `af task report`: PR-блок, per-Node/per-Attempt, `(+N unknown)`, active vs wall, без Provider-label/пути/креда/промпта | `docs/tasks.md:1072–1147` | ✅, включая «report never carries a Provider label, a path, a credential, a prompt or Worker output» |
| Store: `canonical -> cas -> store -> ledger` строго однонаправленно; SQLite WAL, один писатель, плотная sequence; `store_writers` (ADR-0145) | `docs/architecture.md:206, 217, 222–224` | ✅ |
| Телеметрия — отдельный Store, ядром не читается (ADR-0153); span `af.admission` с `reserved_tokens`/`wait_ms` | `docs/architecture.md:540`; `docs/telemetry.md:95`; ADR-0153 | ✅ |
| Provider-реестр: только неконфиденциальная конфигурация, креды у native CLI / Pi SDK host; логин только за человеком (ADR-0112, exit 3 `human_action_required`) | `docs/providers.md:28, 113, 131, 275, 633–638, 911`; ADR-0112 | ✅ |
| Pi — SDK **1.4.0**, host-протокол | `docs/providers.md:24, 98, 660` | ✅ |
| Container-изоляция: `--network=none`, `--pids-limit 4096`, `--cap-drop=ALL`, `no-new-privileges`, `--env-file /dev/null`, отказ при недоступном runtime (не fallback на хост) | `docs/architecture.md:410–420` | ✅ |
| SAFE_SUBCOMMANDS против враждебных git-конфигов; подписанные релизы (minisign); empty env + allowlist | `docs/architecture.md:295, 302, 403`; `docs/dev-release.md`, `docs/nightly.md`, `docs/project.md` (minisign) | ✅ |
| Review: `review_bind` / `check` / `verify` / `review_reduce`, `af.pipeline/6`, `max_parallel = 2`, `nodes.when outcome = passed` | `schemas/pipeline-definition-v6.json`; `crates/af/src/onboard/templates/review-code/pipeline.toml:1–4, 155–235` | ✅ |
| «первый репортёр владеет finding'ом», missing sibling → Incomplete, частичный ledger не публикуется | `docs/architecture.md:361, 366, 486`; `docs/task-execution/review-task.md:44–55, 74` | ✅ |
| Typed outcomes вызова: refused / unavailable / failed / malformed; «command adapter comes first deliberately»; unparseable output сохраняется до парсинга | `docs/architecture.md:348–356` | ✅ дословно |
| Remote Check: две ветки `af-gate/<task-id>/` + один draft PR (ADR-0140) | `docs/task-execution.md:125`; `docs/values.md:196`; `docs/non-goals.md:75` | ✅ |
| `af task deliver … --confirm TASK_ID`; commit/push/PR — за человеком (ADR-0031) | `docs/agents.md:236`; `docs/non-goals.md:68–78`; ADR-0031 | ✅ |
| Схемы: 582 JSON Schema draft 2020-12, parity-тесты | `schemas/` (582 файла, `$schema` — 2020-12); `crates/af-contracts/tests/schema_parity.rs` | ✅ |
| 376 ADR (постановка говорила 357), `~30` крейтов (постановка ~20), `unsafe_code = "forbid"` | `docs/adr/` — 376 файлов; `crates/` — 30; `Cargo.toml:14` | ✅ (исправление постановки корректно) |
| Объёмы docs: architecture 601, tasks 1193, providers 926, CONTEXT 1042, CHANGELOG 8580 | `wc -l` по снапшоту | ✅ |
| Нет circuit breaker, нет fallback routing, нет cost-бюджета в деньгах | поиск по `docs/` и `crates/`: «circuit breaker» — 0 совпадений; `fallback` только `fallback = "refuse"` и ADR-0147 (запрет подмены модели); денежных лимитов нет | ✅ кроме `fix_iterations` — см. R1 |

## 6. Арифметика счётчиков и трендов

| Проверка | Ожидание | Факт | Итог |
|---|---|---|---|
| Строк сводной таблицы | 41 | 41 (нумерация 1…41 без пропусков) | ✅ |
| Статус «все N / N» (строка 17), Executive Summary (78), преамбула трендов (510) | 41 / 41 | 41 / 41 | ✅ |
| Устаревшие «40/40» | только историческая запись Change History 2026-12-16 | так и есть (строка 886) | ✅ |
| Устаревший «40» в тексте | нет | **один остался**: строка 514 | ❌ N3 |
| Agent loop | 20 из 41 | 20 названных проектов | ✅ |
| SKILL.md | 31 из 41 | список 1…31 | ✅ |
| MCP | 22 из 41 | 22 элемента (парсер с учётом скобок) | ✅ |
| Compression | 15 из 41 | 15 | ✅ |
| Security | 9 проектов | таблица из 9 строк, afactory девятый | ✅ |
| Sub-agents | 28 из 41 | 28 записей в «Воспроизводимом списке», afactory №28 | ✅ |
| Уровни абстракции | 20 на 41 проект | 20 строк, суммарно 41 проект, afactory добавлен 20-м | ✅ |
| Строка #41 (afactory) в таблице, ссылка на отчёт | есть | есть, ссылка валидна | ✅ |

## 7. Инструментальные проверки и гигиена

| Проверка | Результат |
|---|---|
| `php vendor/bin/todo-md validate` | 0 ошибок, 2 warning'а — оба в эпике (`assignee` пуст при `in_progress`; `pr` не URL) и **пред-существующие** (front matter эпика не менялся) |
| `make validate-todo` | 0 ошибок, те же 2 warning'а |
| `make md-links` | 613 markdown-файлов, все внутренние ссылки валидны |
| Секреты (`ghs_`/`ghp_`/PAT/PEM/`sk-…`/URL с креденшелами/IP) | не найдено; «sk-orchestrator» — ложное срабатывание на `task-orchestrator`. Значение `CODEX_HTTP_PROXY` не выводилось и в файлы не записывалось |
| Гомоглифы (кириллица + латиница в одном слове без дефиса) | 1 случай — «postатейным» (N4); остальные смешанные токены — легитимные дефисные композиты (`AI-агент`, `JSONL-парсинг`) |
| CR / NUL / zero-width / trailing whitespace | CR 0, NUL 0, zero-width 0; trailing whitespace только в пустых полях front matter (норма todo-md) |
| Front matter задачи | `status: review` ✅, `started: 2026-12-21 09:35:50 UTC (1797845750)` ✅ (epoch сходится), `assignee`, `branch` заполнены; `reviewer`/`approver` пусты — ожидаемо |
| Чекбоксы | Must Have 13/13, Should Have 4/4, план 7/7, DoD 7/7; **Won't Have — 5 не отмечены** ✅ |
| Change History | строки добавлены (задача 166, эпик 257), формат даты и актора соответствует предыдущим; старые строки не переписаны ✅ |

## 8. Соответствие постановке, методологии и формату

- **Методология эпика:** единая матрица (модель оркестрации, state, error handling, extensibility) присутствует в §12 и расширена до 8 критериев; классификация дана; вердикт по каждой механике — §17; сравнение с аналогами #30/#31/#32/#35/#38 — §13. ✅ За исключением пробела в оси error handling (R1).
- **Семь гипотез тимлида** проверены явно, по каждой есть доказательство и уточнение (§15). Сверено выборочно: гипотезы 2, 3, 5, 6 подтверждаются первоисточниками дословно (fail-closed де-факто у нас, reserve-before-dispatch, `next_action`, `af task report` с `(+N unknown)`). ✅
- **Формат comparison-отчёта** соответствует треку и прецеденту Paseo (шапка с версией/снапшотом/лицензией, ограничения, архитектура, механики, матрица, аналоги, маппинг, гипотезы, вердикт, источники). ✅ Отличие: нумерация с §0 — допустимо.
- **Пробелы у нас vs afactory** сформулированы проверяемо (`QualityGateResultVo` без `not_run`, отсутствие резерва и `next_action`, отсутствие сводного spend-артефакта и unknown-маркировки) — сверено с `src/Module/ChainExecution/` (exit codes, гейты) и `docs/guide/observability.md`. ✅
- **Вердикт** 🟡 паттерны / 🔴 не dependency — обоснован и согласуется с прецедентами трека. ✅
- **Отклонения объекта** (v0.15.2 → v0.15.4, строка #40 → #41) задокументированы в §0 отчёта, Change History задачи и эпика — как требует [функциональное ревью](../../../guide/review-functional.md); не хватает только утверждения отступлений тимлидом при приёмке (N8).

## 9. Допущения и ограничения ревью

- Снапшоты `/tmp/research/afactory-v0154` и `/tmp/research/afactory-main` — те же, что использовал аналитик; я перепроверил их привязку к коммитам независимо (blob-SHA через GitHub API), но содержимое 376 ADR не перечитывал.
- Доступ к сети шёл через `CODEX_HTTP_PROXY` из `.env.local`; значение не печаталось и не попало в файлы.
- `af` не запускался: утверждения о рантайм-поведении проверены по коду/документации/схемам, не исполнением. Это ограничение самого отчёта, оно зафиксировано в его §0.
- Ревью документационное: код, конфигурация и статус задачи не менялись.

## 10. Требуемые действия перед приёмкой

1. **R1** — добавить разбор bounded repair + политики раундов; переформулировать «нет `fix_iterations`-паритета» в отчёте, сводке (строка #41, Executive Summary №1/№3) и эпике; новая запись в Change History.
2. **N1** — перечислить всех пять раннеров/провайдеров (claude/codex/pi/antigravity/kimi) в §1, §10, §12 и в строке #41.
3. **N2** — заменить «~сотню пинов» на фактическое число.
4. **N3** — обновить §1 сводки до 41 и упомянуть afactory.
5. **N4, N5** — исправить «postатейным» и «post-artem».
6. **N6** — уточнить «17 разделов» / «Must Have (12)» / «Front matter не менялся» в отчёте аналитика.
7. **N7** — согласовать статус в строке этапа 1r эпика со статусом задачи.
8. **N8** — аннотировать пункты #40/40/40 либо зафиксировать утверждение отступлений при приёмке.
9. **O1–O7** — на усмотрение тимлида; O7 (посторонняя правка файла другой задачи) желательно отразить в описании PR.
10. Повторно прогнать `php vendor/bin/todo-md validate` и `make md-links` после правок.

## 📚 Источники

**Первоисточники afactory (снапшоты `v0.15.4` / main `278b5cde`, привязка подтверждена):**

- [GitHub API: репозиторий](https://api.github.com/repos/PakhomovAlexander/afactory), [теги](https://api.github.com/repos/PakhomovAlexander/afactory/tags), [релизы](https://api.github.com/repos/PakhomovAlexander/afactory/releases), [коммит 278b5cde](https://api.github.com/repos/PakhomovAlexander/afactory/commits/278b5cdec0e790bc08e7209a5c8a54c0343e4af3)
- [docs/architecture.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/architecture.md), [docs/tasks.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/tasks.md), [docs/providers.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/providers.md), [docs/telemetry.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/telemetry.md)
- [docs/task-execution/review-task.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/task-execution/review-task.md), [docs/task-execution/bounded-repair.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/task-execution/bounded-repair.md), [docs/task-execution/heavy-review.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/task-execution/heavy-review.md)
- Снапшоты локально: `crates/af-attempt/src/budget.rs`, `crates/af-check/src/gate.rs`, `crates/af/src/onboard/`, `schemas/task-catalog-v2.json`, `schemas/pipeline-definition-v6.json`, `.af/task-catalog.toml`, `.af/af.lock`, `docs/adr/0031`, `0046`, `0049`, `0112`, `0140`, `0142`, `0143`, `0145`, `0153`

**Внутренние:**

- [Функциональное ревью](../../../guide/review-functional.md) — правила отклонений
- `todo/AGENTS.md` — регламент задач, Change History
- Отчёт аналитика: [2026-12-21_09-49_afactory-research.md](../system-analyst/2026-12-21_09-49_afactory-research.md)
- Предшествующее ревью трека: [2026-12-16_00-54_paseo-research-review.md](2026-12-16_00-54_paseo-research-review.md)

---

## 11. Верификация исправлений (проход 2, 2026-12-21, окно 10:07–10:30 UTC)

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend_puaro)
**Объект прохода:** незакоммиченное рабочее дерево ветки `task/research-agent-frameworks-batch` после доработки аналитика ([fix-отчёт](../system-analyst/2026-12-21_10-13_afactory-review-fixes.md)).
**Метод:** только чтение и статическое сопоставление; реализация задачи, статус и front matter не менялись, `git commit`/`git push` не выполнялись. Новый файл не создавался — раздел дописан в конец настоящего отчёта.

### 11.1. Вердикт прохода

**CHANGES REQUESTED** — 1 блокирующее (R1) **закрыто по существу**, 8 минорных (N1–N8) закрыты 7 из 8, наблюдения O1–O6 закрыты полностью, O7 — не трогался (по указанию владельца, законно). Возвращаются три точечных дефекта, все — текст в одну строку:

| # | Класс | Суть | Файл:строка |
|---|---|---|---|
| **N1-r** | остаток N1 | В §12 (строка `Extensibility`) осталось три адаптера `(claude/codex/pi)`, тогда как §1, §10 и строка #41 перечисляют пять; fix-отчёт заявляет §12 исправленным — заявление не соответствует файлу | [afactory-comparison.md](../../../research/framework-comparisons/afactory-comparison.md):184 |
| **N2-r** | остаток N2 | «37 пинов пакетов (36 — с sha256-digest)» — пересчёт даёт **36** секций `["packages".*]` и **36** строк `sha256:`, то есть все 36 с digest; пара «37/36» неверна в обоих числах. Источник ошибки — мой же счёт в N2 (я посчитал корневую таблицу `["packages"]` как пин); честно фиксирую это как мою неточность и требую выправить артефакт | [afactory-comparison.md](../../../research/framework-comparisons/afactory-comparison.md):72 |
| **N9** | новый | «секция `review` содержит **required** `max_rounds` и опциональные `clean_rounds`, `allow_targeted_repairs`» — в `schemas/task-catalog-v2.json` список required: `reviewers`, `gate`, **`clean_rounds`**, `max_rounds` (сверено в `v0.15.4` и в main). `clean_rounds` — обязательное поле, не опциональное | [afactory-comparison.md](../../../research/framework-comparisons/afactory-comparison.md):135 |

Иных блокирующих дефектов нет: центральное сравнительное утверждение (R1) переписано корректно и подтверждается первоисточником, счётчики и формулировки согласованы, исторические записи Change History не переписаны, чужие файлы не затронуты.

### 11.2. Закрытие R1 (блокирующее)

| Требование R1 | Факт в дереве | Статус |
|---|---|---|
| 1. Добавить разбор механики bounded repair и политики раундов | Новый §7.1 «Bounded repair после embedded review и политика раундов ревью» — 15 строк (отчёт 254 → 269 строк): маршрут, исходы `review_accept`, цепочка `repair claims → seal S2 → attest_fixes → check S2 → fix_verify → repair_accept → targeted acceptance → goal-оценка → delivery`, потолки, два уровня гарантии, heavy route, иммутабельность. Номер раздела выбран подпунктом (`7.1`), чтобы не сломать счётчик «18 разделов» из N6 — решение верное | ✅ |
| 2. Переформулировать вывод в §1, §12 (`Error handling`), §13 | §1: «Chain-level конструктора `fix_iterations` … нет, но функциональный аналог … есть: bounded repair … + политика раундов (`max_rounds`, `clean_rounds`, `allow_targeted_repairs`) — см. §7.1 и §12». §12 `Error handling`: обе стороны названы по существу, добавлен «CB и fallback routing у afactory нет; настраиваемых пользователем групп шагов (chain-level `fix_iterations`) тоже нет». §13, строка `task-orchestrator`: «функциональный аналог наших циклов исправления без настраиваемых пользователем групп шагов» | ✅ |
| 3. Синхронно поправить сводку (строка #41, Executive Summary №1/№3) и эпик | Сводка: строка #41 (`Error handling` — «bounded repair после embedded review … + политика раундов ревью; нет CB/fallback и chain-level конструктора `fix_iterations`»), Executive Summary №1 («`fix_iterations`-паритета нет в смысле chain-level конструктора … функциональный аналог … есть»), №3 (afactory включён в ближайшие аналоги). Дополнительно (сверх перечня) согласованы §1 «Уникальная позиция» (514), ячейка и абзац уровней абстракции (579, 599), §14 (836). Эпик: строка этапа 1r переписана с той же формулировкой | ✅ |
| 4. Добавить новые записи Change History, старые не переписывать | Сводка: +3 записи (в т.ч. R1/N1/N3/O4/O6, отдельная — про привязку снапшотов O2). Эпик: +2 записи (10:12:08 и 09:49:12). Задача: +3 записи (09:48:48 исследование, 10:12:30 утверждение тимлида, 10:12:30 доработка). Старые строки не тронуты (в регионе Change History сводки 0 удалённых строк) | ✅ |

Независимая сверка содержания §7.1 с первоисточником (снапшот `/tmp/research/afactory-v0154`), 14 проверок:

| Утверждение §7.1 | Первоисточник | Результат |
|---|---|---|
| «один родительский allowance (в фикстуре — 8 Attempts)» | `docs/task-execution/bounded-repair.md:8` — «one parent allowance: 8 Attempts» | ✅ дословно |
| «three-Attempt ceiling на repair-вызов (repair, checks, fix verification)» | `bounded-repair.md:40` — «The repair call has a three-Attempt ceiling: repair, checks, and fix verification» | ✅ дословно |
| «защищённые verification-попытки: 3 на initial Review, 2 на repair, 1 на финальную goal-оценку (всего шесть)» | `bounded-repair.md:41–44` — «protects six verification Attempts … three for initial Review, two for repair and one for the final requirements evaluation» | ✅ |
| «child call или retry не создаёт нового бюджета; потерянная Attempt остаётся начисленной» | `bounded-repair.md:45–48` | ✅ |
| «типизированный вход `af/TaskReviewClaims@1` (текст находки, файл/строка, remedy, view IDs, закрытый Round ID; без родительского транскрипта и ambient Ledger)» | `bounded-repair.md:63–66` | ✅ |
| «`attest_fixes`: S2 — прямой sealed потомок S1, пути S1→S2, ребиндинг Ledger на Subject S0→S2 без закрытия раунда» | `bounded-repair.md:67–70` | ✅ |
| «`fix_verify` получает только текущий источник, repair-контекст и прошедшие проверки; отчитывается по каждой original Finding» | `bounded-repair.md:72–74` | ✅ |
| «`repair_accept`: `af/TaskFixReceipt@1` на каждую находку + `RepairAssessment@1` со `scope = targeted_fixes`» | `bounded-repair.md:74–75` | ✅ |
| «требуется repair guarantee AND goal acceptance» | `bounded-repair.md:34–38` (диаграмма маршрута) | ✅ |
| «`af/ReviewedImplementation@1` требует полного Review; targeted branch его не даёт; для targeted нужно `verification = review_or_targeted_fixes`/профиль + `allow_targeted_repairs = true`» | `bounded-repair.md:50–58` | ✅ |
| «original closed Round остаётся неизменным; инспекция показывает `review_rounds` и `repair_assessments` раздельно» | `bounded-repair.md:77–79` | ✅ |
| «heavy route через `review_continue` (`af/TaskReviewContinuation@1`, per-Finding receipts, Round 2 поверх S0+S2+original history); light route — один discovery Round» | `docs/task-execution/heavy-review.md:38–47` | ✅ |
| «`.af/task-catalog.toml`: `generation = 2`, `gate = "major"`, `clean_rounds = 1`, `max_rounds = 2`, `allow_targeted_repairs = false`» | `.af/task-catalog.toml:7–11` | ✅ дословно |
| «`max_rounds` — required в схеме каталога» | `schemas/task-catalog-v2.json` → `review.required` = `reviewers`, `gate`, `clean_rounds`, `max_rounds` | ✅, но перечень required в отчёте сужен — см. N9 |

Вывод по R1: механика разобрана верно, потолки и бюджетные правила не выдуманы, «два уровня гарантии» и оба маршрута (light/heavy) описаны по документации. Блокирующее замечание снято.

### 11.3. Закрытие N1–N8

| # | Замечание | Факт | Статус |
|---|---|---|---|
| N1 | Пять раннеров в §1, §10, §12 и строке #41 | §1:21 — claude/codex/pi/**antigravity**/**kimi-cli** с деталями (`agy acp --stdio`, `af-runner-kimi-cli`); §2 mermaid — `agy / kimi`; §10:167 — «всего пять» + `af provider detect` по четырём CLI-контекстам; строка #41 сводки (ячейки «Модель оркестрации» и «Extensibility») — пять; **§12 → три** | ⚠️ частично (N1-r) |
| N2 | Заменить «~сотню пинов» точным числом | Заменено на «37 пинов пакетов (36 — с sha256-digest) … 6 пинов воркеров в `af.lock`». Пересчёт: 36 секций `["packages".*]`, 36 строк `sha256:`, 6 `[workers.*]`, 4 `[pipelines.*]` → числа неточны | ⚠️ частично (N2-r) |
| N3 | §1 сводки: 40 → 41 | Строка 514: «По 41 подготовленным … не найден проект с тем же полным набором», afactory добавлен как частичный паритет, оговорка «полный набор по-прежнему не найден» сохранена | ✅ |
| N4 | Гомоглиф в слове «постатейным» (латинские `p/o/s/t` вместо кириллических) | Строка 195: «постатейным». Контрольный скан смешанных скриптов по пяти файлам — **0** совпадений | ✅ |
| N5 | «post-artem» | Заменено на «атрибутами процессов по завершении попытки (`af.rusage.user_ms`/`system_ms`/`max_rss_bytes`, `af.stdout_bytes`, `af.stderr_bytes`)»; сверено с `docs/telemetry.md:117–118` — атрибуты существуют. Слово «post-artem» осталось только в настоящем отчёте (§3 N5) и в fix-отчёте как цитата | ✅ |
| N6 | Три неточности отчёта аналитика | «18 разделов: §0 + §1–§17» (структура файла: 18 заголовков `##`) ✅; «Must Have (13)» ✅; «Front matter … аналитик не менял (статусные поля заполнены тимлидом)» ✅. Дополнительно то же утверждение о `fix_iterations` переформулировано с пометкой «уточнено по результатам ревью» | ✅ |
| N7 | Статус этапа 1r | «Статус: review — на приёмке у тимлида; чекбокс стадии не отмечен намеренно»; историческая запись 09:49 не переписана | ✅ |
| N8 | Чекбоксы против буквальных «#40 / 40/40» | Аннотации добавлены к четырём пунктам (64, 75, 97, 105) как постфиксы, формулировки постановки дословно сохранены; в Change History задачи — запись об **утверждении тимлида** с причиной по каждому отклонению, со ссылкой на правила функционального ревью | ✅ |

### 11.4. Закрытие наблюдений O1–O7

| # | Факт | Статус |
|---|---|---|
| O1 | §12 «Безопасность»: ранжирование «после Codex» снято, введён критерий breadth (изоляция исполнения, гигиена окружения, защита от враждебных git-конфигов, подпись релизов + pin, redaction кредов, полномочия логина) и оговорка «сопоставима с Codex и Zeroclaw» | ✅ |
| O2 | §0 comparison-отчёта: пункт «Привязка снапшотов (методика)» — тег → commit `ab2bd5b3…`, main → `278b5cde…`, blob-SHA `docs/architecture.md` = `b681b6d5…`, `CHANGELOG.md` = `8be97c35…`, уход main вперёд (`0412bb4c`) помечен как не влияющий. Совпадает с §5.1 настоящего отчёта; дублирующая запись есть в Change History сводки | ✅ |
| O3 | Эпик: «~20 крейтов, 357 ADR — числа постановки; фактически в `v0.15.4` — 30 крейтов, 376 файлов ADR» | ✅ (для крейтов и ADR; про `73★` — см. O9) |
| O4 | Критерий числителя тренда безопасности проговорён (строка 675), статус Sandcastle объяснён (689) | ✅ |
| O5 | §4: категоричность снята — «прямого утверждения «token-free» для `af onboard`-превью в `docs/` не найдено … фиксируется только отсутствие Attempt-бюджета» | ✅ |
| O6 | Drive-by «25 → 28» сохранён (корректен) и задокументирован новой записью Change History сводки | ✅ |
| O7 | Файл [TASK-research-orchestration-flow-kit.todo.md](../../../../todo/done/TASK-research-orchestration-flow-kit.todo.md) не затронут fix-проходом: diff по-прежнему содержит единственную правку поля `branch` (та же, что зафиксирована в §4 O7 первого прохода) | ✅ (в PR — см. O11) |

### 11.5. Согласованность счётчиков и формулировок

| Проверка | Ожидание | Факт | Итог |
|---|---|---|---|
| Строк сводной таблицы | 41 | 41 (1…41 без пропусков) | ✅ |
| «41 / 41» в трёх местах (17, 78, 510) | 41 | 41 / 41 | ✅ |
| Устаревшие счётчики «40» в тексте | только исторические записи Change History (886) | так и есть; прочие вхождения «40» — номера строк таблицы, allowlist «40+ команд», даты | ✅ |
| §1 «Уникальная позиция» (514) | 41 + afactory как частичный паритет | есть, оговорка сохранена | ✅ |
| Уровни абстракции | заголовок «двадцать уровней», «Все 41 артефактов», afactory — 20-й | 554, 556, 599 — согласованы | ✅ |
| Тренды | agent loop 20/41, SKILL.md 31/41, MCP 22/41, compression 15/41, security 9, sub-agents 28/41 | 528, 604, 650, 658, 675, 699 (список 1–28) — согласованы | ✅ |
| Единая формулировка R1 в 6 местах | summary 61/80/84/514/579/599/836, эпик 169, comparison §1/§12/§13 | расхождений не найдено; везде «chain-level конструктор отсутствует, функциональный аналог — bounded repair + политика раундов» | ✅ |
| §12 comparison `Extensibility` против §1/§10 | пять адаптеров | три | ❌ N1-r |
| §7.1 `clean_rounds` | required в схеме | «опциональные» | ❌ N9 |
| Пины пакетов | 36 / 36 с digest | «37 (36 — с digest)» | ❌ N2-r |

### 11.6. Change History, front matter, чекбоксы, чужие файлы

| Проверка | Результат |
|---|---|
| Старые записи Change History не переписаны | ✅ сводка — только добавления (3 новые строки, 0 удалённых в регионе истории); эпик — +2; задача — +3. Формулировки прежних строк (в т.ч. с «40/40» и «без `fix_iterations`») сохранены как исторические — верно |
| Формат новых записей | ✅ дата + UTC + epoch, актор «Аналитик Шерлок (pi@glm-5.3-flash~high)»; epoch сходится с UTC (`1797847928` = 10:12:08, `1797847950` = 10:12:30, `1797846528` = 09:48:48) |
| Front matter задачи | ✅ не изменён fix-проходом: `status: review`, `started: 2026-12-21 09:35:50 UTC (1797845750)`, `assignee`, `branch` — те же значения, что зафиксированы в §7 первого прохода; `reviewer`/`approver` пусты |
| Чекбоксы | ✅ Must 13/13, Should 4/4, план 7/7, DoD 7/7 (24 `- [x]` + 7 `N. [x]`); **Won't Have — все 5 не отмечены** |
| Постановка не переписана | ✅ формулировки требований и DoD сохранены дословно, отклонения оформлены аннотациями-постфиксами и записью с утверждением тимлида |
| Эпик: чекбокс стадии | ✅ не отмечен (приёмка за тимлидом) |
| Чужой файл (flow-kit) | ✅ не изменён fix-проходом (diff = прежняя правка поля `branch`) |
| Статус задачи в отчётах | ✅ ни аналитик, ни fix-проход статус не переписывали |

### 11.7. Инструментальные проверки и гигиена

| Проверка | Результат |
|---|---|
| `php vendor/bin/todo-md validate` | 12 файлов, **0 ошибок**, 2 warning'а — оба в эпике (`assignee` пуст при `in_progress`, `pr` не URL), пред-существующие: front matter эпика в diff не менялся |
| `make validate-todo` | 7 файлов, **0 ошибок**, те же 2 warning'а |
| `make md-links` | 615 markdown-файлов, «All internal links valid» ✅ |
| Гомоглифы (кириллица + латиница в одном токене без дефиса) | 0 совпадений в 5 проверенных файлах |
| CR / NUL / zero-width / BOM | 0 во всех затронутых и новых файлах |
| Trailing whitespace | добавленных строк с хвостовыми пробелами — 0; 9 строк — пустые поля front matter задачи (норма todo-md, пред-существующие) |
| Секреты (`ghs_`/`ghp_`/PAT/PEM/`sk-…`/URL с креденшелами/IP) | не найдено; значение `CODEX_HTTP_PROXY` в файлы не попало (упомянуто только имя переменной) |
| Внешние ссылки | новых внешних источников fix-проход не вводил; §7.1 опирается на первоисточники, уже перечисленные в 📚 Источники |

### 11.8. Наблюдения второго прохода (не блокируют)

- **O8.** Сводка, строка 599 (абзац об afactory в разделе уровней абстракции): «над внешними CLI (`claude -p` / `codex exec` / Pi host-протокол + command workers)» — три адаптера, тогда как строка #41 и §1/§10 comparison-отчёта дают пять. Это тот же класс рассинхрона, что N1, но в месте, которое N1 не перечислял. Рекомендую дописать `Antigravity` и `Kimi Code CLI`.
- **O9.** Эпик, строка 169: в описательной части постановки осталось «73★» (число постановки), тогда как в артефактах — «102★». O3 закрыл крейты и ADR пометкой «числа постановки», звёзды остались без пометки; для симметрии стоит добавить их к той же пометке.
- **O10.** Задача, строка 156 (§«Связь с треком»): «раннеры только Claude/Codex/Pi» — утверждение постановки, опровергнутое исследованием (пять адаптеров). Переписывать постановку не требовалось и правильно, что не переписали; но аннотации, как у счётчиков #40/41, здесь нет — при следующей правке файла стоит добавить.
- **O11.** Файл [TASK-research-orchestration-flow-kit.todo.md](../../../../todo/done/TASK-research-orchestration-flow-kit.todo.md) остаётся в рабочем дереве с правкой поля `branch`. Решение «не трогать» законно, но правка обязана быть отражена в описании PR (иначе она попадёт в набор изменений TASK-research-afactory молча).
- **O12.** Сводка, строка 61 (ячейка `Error handling`): «`not_run` first-class **со** причиной» — опечатка в предлоге (была и в первом проходе, при правке ячейки не исправлена). Косметика.

### 11.9. Допущения и ограничения прохода

- Первоисточники проверялись по тем же локальным снапшотам `/tmp/research/afactory-v0154` и `/tmp/research/afactory-main`; сеть не использовалась, новых внешних запросов во втором проходе не делалось (привязка снапшотов проверена в §5.1 и воспроизведена аналитиком в §0 отчёта — совпадает).
- `af` не запускался: §7.1 проверен по документации, схемам и конфигам, не исполнением. Рантайм-поведение bounded repair не воспроизводилось — это ограничение самого отчёта, оно зафиксировано в его §0.
- 376 ADR не перечитывались; для §7.1 выборочно проверены ADR-0054 (targeted repair ≠ complete review), ADR-0059 (перенос fix-доказательств в heavy review), ADR-0248 (fix receipts) — упоминания механик совпадают.
- Ревью документационное: код, конфигурация, скрипты и статус задачи не менялись; единственное изменение в дереве, сделанное мной, — этот раздел.

### 11.10. Требуемые действия перед повторной приёмкой

1. **N1-r** — [afactory-comparison.md](../../../research/framework-comparisons/afactory-comparison.md):184: `runner-адаптеры (claude/codex/pi)` → `runner-адаптеры (claude/codex/pi/antigravity/kimi-cli)`.
2. **N2-r** — там же:72: «37 пинов пакетов (36 — с sha256-digest)» → «36 пинов пакетов (все — с sha256-digest)». Методику пересчёта приложить в §0 или в Change History: `grep -c '^\["packages"\.' .af/task-catalog.toml` = 36, `grep -c 'sha256:'` = 36, `grep -c '^\[workers\.' .af/af.lock` = 6. Причина расхождения «37» — подсчёт корневой таблицы `["packages"]` как пина (моя ошибка в N2 первого прохода).
3. **N9** — там же:135: убрать «опциональные» у `clean_rounds`: «`required` `reviewers`, `gate`, `clean_rounds`, `max_rounds`; опциональное — `allow_targeted_repairs`». Синхронно проверить формулировку в строке #41 сводки (там перечисление без пометки «required» — допустимо, но лучше привести к той же точности).
4. **O8–O12** — на усмотрение тимлида вместе с той же правкой (каждое — одна строка).
5. После правок повторно прогнать `php vendor/bin/todo-md validate`, `make md-links`, `make validate-todo`; повторную верификацию достаточно провести статически по трём строкам — реализация и структура не затрагиваются.

**Итог:** по существу работа доведена; до APPROVE остаются три текстовые правки, ни одна из которых не меняет выводы исследования. Возвращаю **CHANGES REQUESTED** — не из упрямства, а потому что артефакт исследовательский, и его ценность ровно в точности чисел и перечней: «37/36» и «опциональные `clean_rounds`» — это те же искажения первоисточника, за которые я в первом проходе держал R1.

---

## 12. Финальная верификация второго прохода (2026-12-21, окно 10:26–10:35 UTC)

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend_puaro)
**Объект прохода:** рабочее дерево ветки `task/research-agent-frameworks-batch` после второго fix-прохода ([fix-отчёт](../system-analyst/2026-12-21_10-13_afactory-review-fixes.md), раздел «Второй проход»; в задании на верификацию он назван `…10-14…` — фактическое имя файла `…10-13…`, ссылки в артефактах ведут на существующий файл, `make md-links` подтверждает).
**Метод:** точечная статическая верификация трёх остаточных дефектов (§11.10 пп. 1–3) и четырёх наблюдений (O8, O9, O10, O12), плюс контроль сохранности истории, front matter и чужих файлов. Первоисточник — локальный снапшот `/tmp/research/afactory-v0154`; сеть не использовалась. Реализация, статус задачи и front matter не менялись, `git commit`/`git push` не выполнялись; новый файл не создавался — раздел дописан в конец настоящего отчёта.

### 12.1. Вердикт

**APPROVE.**

Три остаточных дефекта закрыты по существу, четыре наблюдения закрыты. Переписанной истории, побочных изменений, рассинхронов и новых дефектов не обнаружено. Наблюдения O13–O15 ниже — фиксация, а не требования: правок для приёмки они не требуют.

| # | Что требовалось (§11.10) | Факт в дереве | Статус |
|---|---|---|---|
| **N1-r** | Пять адаптеров в §12 | [afactory-comparison.md](../../../research/framework-comparisons/afactory-comparison.md):184 — «runner-адаптеры (claude/codex/pi/antigravity/kimi-cli)»; полнота перечня совпадает с §1:23, mermaid §2:44, §10:168 и строкой #41 сводки | ✅ |
| **N2-r** | 36 пинов, все с digest | Там же:72 — «36 пинов пакетов (все — с sha256-digest) в `task-catalog.toml` и 6 пинов воркеров в `af.lock`»; пересчёт независимо совпал (см. §12.2) | ✅ |
| **N9** | required: `reviewers`, `gate`, `clean_rounds`, `max_rounds` | Там же:135 — ровно этот набор с пометкой **required**, опциональное — `allow_targeted_repairs`; полный перечень совпал со схемой снапшота | ✅ |
| **N9 sync** | Синхронность в §12 и строке #41 | comparison:182 и [summary](../../../research/agent-frameworks-summary.md):61 — «политика раундов ревью (`required`: `max_rounds`, `clean_rounds`; опционально — `allow_targeted_repairs`)» — одинаковая формулировка в трёх активных местах | ✅ |
| **O8** | Пять CLI в абзаце уровней абстракции | summary:599 — `claude -p` / `codex exec` / Pi host-протокол / Antigravity (`agy`) / Kimi Code CLI + command workers | ✅ |
| **O9** | 73★ как число постановки | [EPIC](../../../../todo/EPIC-research-agent-frameworks-comparison.todo.md):169 — «73★ — число постановки (фактически 102★ на 2026-12-21)», симметрично пометке крейтов/ADR | ✅ |
| **O10** | Аннотация «раннеры только Claude/Codex/Pi» | [TASK](../../../../todo/done/TASK-research-afactory.todo.md):156 — постфикс «(утверждение постановки; фактически в `v0.15.4` — пять runner-адаптеров … см. §10 comparison-отчёта)», формулировка постановки сохранена дословно | ✅ |
| **O12** | «со причиной» → «с причиной» | summary:61 — «`not_run` first-class **с** причиной» | ✅ |

### 12.2. Независимая сверка чисел и схемы с первоисточником

Проверено мной на снапшоте `/tmp/research/afactory-v0154` (тег `v0.15.4`, привязка подтверждена в §5.1), а не по тексту fix-отчёта:

| Проверка | Результат | Вывод |
|---|---|---|
| `grep -c '^\["packages"\.' .af/task-catalog.toml` | **36** | число в артефакте верно |
| `grep -c 'sha256:' .af/task-catalog.toml` | **36** | совпадает с числом пинов |
| Разбор секций: у каждой из 36 секций `["packages".*]` есть строка `sha256:`; вне секций `packages` строк `sha256:` нет; различных ключей пакетов — 36 | 36 / 36 / 0 / 36 | «все — с sha256-digest» — верно, не обобщение |
| `grep -c '^\[workers\.' .af/af.lock` | **6** | «6 пинов воркеров» верно |
| `grep -c '^\[pipelines\.' .af/af.lock` | 4 | в тексте не упоминается — правки не требует |
| Причина прежнего «37» | в `task-catalog.toml:17` есть корневая таблица `["packages"]` без пина; мой счёт в N2 первого прохода принял её за пин | ошибка была моя, артефакт выправлен верно |
| `schemas/task-catalog-v2.json` → `properties.review.required` | `["reviewers", "gate", "clean_rounds", "max_rounds"]` | N9 закрыт точно |
| `properties.review.properties` | `generation`, `reviewers`, `gate`, `clean_rounds`, `max_rounds`, `allow_targeted_repairs` | единственное опциональное сверх required — `allow_targeted_repairs`; `generation` в артефакте не перечисляется, и это корректно (не ось политики раундов) |

### 12.3. Согласованность формулировок после правок

| Проверка | Ожидание | Факт | Итог |
|---|---|---|---|
| Единая формула R1 | «нет chain-level конструктора `fix_iterations`; функциональный аналог — bounded repair + политика раундов» | comparison — 3 вхождения (140, 182, 198), все в этой логике; сводка — 19 вхождений в активном тексте (11, 50, 52–61, 80, 84, 514, 579, 599, 828–836) | ✅ расхождений нет |
| Исторические записи с прежней формулировкой | не переписаны | сводка: 875 и 888 — исторические строки с прежней формулировкой сохранены; эпик: 233, 258 — сохранены | ✅ |
| Политика раундов: 3 активных места | §7.1 (полный required), §12, строка #41 | 135 / 182 / 61 — согласованы; сокращённый вид в §12 и сводке читается как «required-поля политики раундов», полный required-набор дан в §7.1 | ✅ |
| Пять адаптеров: 5 активных мест | §1, §2 (mermaid), §10, §12, строка #41 (+ абзац уровней) | 23, 44, 168, 184, 61 (две ячейки), 599 | ✅ |
| Счётчики | 41 / 41 в трёх местах; 18 разделов comparison; 269 строк | 17, 78, 510; `## `-заголовков 18 (§0 + §1–§17); 269 строк | ✅ правки второго прохода структуру не сдвинули |
| Целостность таблиц | равное число разделителей в строках | §12 — 10 строк × 5 `\|`, §13 — 8 × 4, §14 — 12 × 7; строка #41 сводки — 11 `\|`, как в шапке | ✅ правка ячеек таблицы не сломала |

### 12.4. Сохранность истории, front matter и чужих файлов

| Проверка | Результат |
|---|---|
| Старые записи Change History не переписаны | ✅ пофайловый разбор hunks: удалений в историческом регионе — сводка **0** (история начинается с раздела «Изменения», строка 840; последнее удаление — строка 796), эпик **0** (регион с 209, единственный hunk истории — 257, +3/−0), задача **0** (регион с 160, hunk 166, +4/−0) |
| Новые записи второго прохода | ✅ сводка:890 (N1-r/N2-r/N9/O8/O12 + методика пересчёта), эпик:259 (O9), задача:169 (O10), все — со ссылкой на fix-отчёт |
| Формат и арифметика записей | ✅ `2026-12-21 10:22:00 UTC (1797848520)`; epoch пересчитан — 10:22:00 UTC, сходится; актор «Аналитик Шерлок (pi@glm-5.3-flash~high)» |
| Front matter задачи не изменён fix-проходом | ✅ `status: review`, `started: 2026-12-21 09:35:50 UTC (1797845750)`, `assignee: Аналитик Шерлок (pi@glm-5.3-flash~high)`, `branch: task/research-agent-frameworks-batch`, `reviewer`/`approver` пусты — те же значения, что в §11.6 |
| Front matter эпика | ✅ hunk'ов в строках 1–24 нет; правка только строка 169 (активная) и история 257+ |
| Чужой файл [TASK-research-orchestration-flow-kit.todo.md](../../../../todo/done/TASK-research-orchestration-flow-kit.todo.md) | ✅ fix-проходом не затронут: mtime 09:35:50 UTC (на 47 минут раньше старта прохода 10:13 UTC), diff по-прежнему = одна правка поля `branch` из первого прохода (§4 O7); остаётся обязательство отразить её в описании PR (O11) |
| Статус задачи, чекбоксы, постановка | ✅ не менялись: Must 13/13, Should 4/4, Won't Have — не отмечены; формулировки постановки сохранены, отклонения — аннотации-постфиксы |
| Файлы, изменённые вторым проходом | ✅ ровно заявленные пять: comparison, summary, эпик, задача, fix-отчёт (mtime 10:22–10:23 UTC); больше в дереве ничего не менялось |

### 12.5. Инструментальные проверки и гигиена

| Проверка | Результат |
|---|---|
| `php vendor/bin/todo-md validate` | 12 файлов, **0 ошибок**, 2 warning'а — оба в эпике (`assignee` пуст при `in_progress`, `pr` не URL); пред-существующие, front matter эпика не менялся |
| `make md-links` | 615 markdown-файлов — «All internal links valid» ✅ |
| `make validate-todo` | 7 файлов, **0 ошибок**, те же 2 warning'а |
| Гомоглифы (кириллица + латиница в одном токене) | 0 совпадений в 5 файлах (comparison, summary, эпик, задача, fix-отчёт) |
| CR / zero-width / BOM | 0 во всех проверенных файлах |
| Trailing whitespace | в задаче 9 строк — только пустые поля front matter (`due`, `completed`, `cancelled`, `cost_plan`, `cost_fact`, `depends_on`, `reviewer`, `approver`, `pr`), норма todo-md, пред-существующие; в остальных файлах — 0 |
| Секреты (`ghs_`/`ghp_`/`sk-…`/PEM/IP/URL с креденшелами) | не найдено; `CODEX_HTTP_PROXY` упоминается только именем |
| Внешние ссылки | новых источников второй проход не вводил |

### 12.6. Наблюдения третьего прохода (не блокируют, действий не требуют)

- **O13. Симметрия аннотаций неполная.** Постановочная триада «(Claude/Codex/Pi + plain commands)» осталась без пометки в [эпике:169](../../../../todo/EPIC-research-agent-frameworks-comparison.todo.md) и в пункте Must Have [задачи:65](../../../../todo/done/TASK-research-afactory.todo.md), хотя в той же строке эпика пометка «число постановки» стоит у крейтов, ADR и звёзд, а аналогичное утверждение в задаче:156 аннотировано по O10. Это текст постановки, а не утверждение исследования, поэтому приёмку не блокирует; при следующей правке этих файлов — одна аннотация закрывает асимметрию.
- **O14. Историческая запись хранит выправленное число.** Запись Change History задачи от 10:12:30 ([задача:168](../../../../todo/done/TASK-research-afactory.todo.md)) содержит «37 пинов пакетов» — она описывает первый проход и по правилу «старые записи не переписываем» правке не подлежит; актуальное число живёт в артефакте и в новой записи сводки (890). Так и должно остаться.
- **O15. Сокращённый вид required-перечня.** §12 и строка #41 называют required только `max_rounds`/`clean_rounds` — в контексте «политики раундов ревью» это верно, а полный required-набор (`reviewers`, `gate`, `clean_rounds`, `max_rounds`) дан в §7.1. Формально корректно, но читателю, начинающему с §12, полезно знать, что перечень там ограничен осями раундов.

### 12.7. Допущения и ограничения прохода

- Первоисточники проверялись по тем же локальным снапшотам `/tmp/research/afactory-v0154`; сеть не использовалась, новых внешних запросов не делалось.
- `af` не запускался: числа и схема проверены чтением файлов, не исполнением. Рантайм-поведение bounded repair не воспроизводилось (то же ограничение, что в §9 и §11.9).
- Правки второго прохода — текстовые, в одном-двух словах/ячейках; повторной полной перечитки 269 строк comparison-отчёта не требовалось: проверены затронутые точки и их окружение (§12.2–§12.3).
- Ревью документационное: код, конфигурации, скрипты и статус задачи не менялись; единственное изменение в дереве, сделанное мной, — этот раздел.

### 12.8. Заключение

Артефакт приведён к первоисточнику: пять адаптеров вместо трёх, 36 пинов — все с digest, `clean_rounds` — required, как в схеме. Все три дефекта были одного класса — расхождение текста с проверяемым источником, и все три закрыты именно исправлением текста, без «объяснительных» оговорок. История изменений приросла, а не переписалась; чужие файлы не тронуты; проверки зелёные.

**Вердикт: APPROVE.** Замечаний, блокирующих приёмку, нет. Открытыми остаются только организационные пункты за тимлидом: апрув осознанных отклонений (уже зафиксирован записью в Change History задачи) и отражение правки [TASK-research-orchestration-flow-kit.todo.md](../../../../todo/done/TASK-research-orchestration-flow-kit.todo.md) в описании PR (O7/O11).
