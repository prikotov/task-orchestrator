# Исследование afactory: конвейерный оркестратор ревью/задач над внешними coding-агентами

> **Проект:** [`PakhomovAlexander/afactory`](https://github.com/PakhomovAlexander/afactory) — «Multi-agent coding factory made fast» (мульти-агентная фабрика кодинга); CLI `af` запускает coding-агентов конвейерами (pipelines) поверх Git-репозитория пользователя
> **Дата анализа:** 2026-12-21
> **Язык:** Rust (workspace ~30 крейтов, `unsafe_code = "forbid"`)
> **Лицензия:** Apache-2.0 (проверена по файлу `LICENSE` в снапшоте и метаданным GitHub API)
> **Snapshot:** релиз-тег [`v0.15.4`](https://github.com/PakhomovAlexander/afactory/releases/tag/v0.15.4) от 2026-12-09 (commit `ab2bd5b33a65cf0c578f40e49fc2ed2738d33a00`), tarball codeload; ветка `main` на дату анализа — `278b5cdec0e790bc08e7209a5c8a54c0343e4af3` (коммит от 2026-12-21T07:37:19Z), релиз `v0.16.0` на стадии rc.7
> **GitHub metadata:** 102★, 9 forks, 364 open issues, created 2026-08-22, pushed 2026-12-21T08:44:17Z, default branch `main`
> **Аналитик:** Аналитик (Шерлок)

---

## 0. Ограничения исследования

- **Объект исследования сместился относительно постановки.** Постановка задачи фиксировала релиз `v0.15.2` (2026-11-25) и снапшот `main` `7760fd1c` от 2026-11-26. На дату анализа последний стабильный релиз — `v0.15.4` (2026-12-09); после `v0.15.2` вышли `v0.15.3` и `v0.15.4`, `v0.16.0` — в rc.7. Исследование выполнено по воспроизводимому тегу `v0.15.4`; все утверждения привязаны к нему. Ключевые механики из постановки (plan-before-spend, Gate, бюджеты, pinning, state machine, ledger, human decisions) присутствуют в `v0.15.4` и проверены по нему; существенных расхождений с проверяемыми утверждениями `v0.15.2` не зафиксировано (см. §15, гипотезы 3–6).
- `af` не устанавливался и не запускался: исследование по исходникам, документации, схемам (`schemas/`, 582 JSON Schema), конфигам `.af/` самого репозитория и фикстурам. Производительность и полный аудит безопасности исходников не проводились.
- 376 файлов ADR не перечитывались целиком: выборочно проверены ADR, на которые опираются проверяемые утверждения (ADR-0046, ADR-0049, ADR-0112, ADR-0140, ADR-0142, ADR-0143, ADR-0145).
- Заявления README («made fast», «budget reserved before it starts», «pinned by digest») сверены с `docs/architecture.md`, `docs/tasks.md`, `docs/task-execution/review-task.md`, `docs/providers.md`, кодом `crates/af-attempt/src/budget.rs`, onboarding-шаблонами `crates/af/src/onboard/templates/`, конфигами `.af/af.lock` и `.af/task-catalog.toml`. Маркетинговая часть («made fast») как факт не принималась.
- **Привязка снапшотов (методика):** тег `v0.15.4` = commit `ab2bd5b33a65cf0c578f40e49fc2ed2738d33a00` (published 2026-12-09T12:55:03Z); снапшот `main` = commit `278b5cdec0e790bc08e7209a5c8a54c0343e4af3` (2026-12-21T07:37:19Z). Метод: blob-SHA локальных файлов (`git hash-object`) сверены со значениями GitHub API — `docs/architecture.md` = `b681b6d589137e8eb0283ddee0a16d2d5d533c78` (в снапшоте тега совпадает с API для `ab2bd5b3`; тот же blob в снапшоте main), `CHANGELOG.md` main = `8be97c35a38d9292246f4bd995ee01ae0db1b1fa` — совпадения подтверждают привязку; независимо перепроверено при ревью (см. отчёт ревью 2026-12-21_10-07, §5.1). На момент ревью main ушёл вперёд (`0412bb4c`, 2026-12-21T09:42:37Z) — на выводы не влияет: отчёт привязан к воспроизводимому снапшоту.

## 1. Краткий вывод и классификация

afactory — **`multi-agent review/task pipeline orchestrator / harness over external coding agents`** (конвейерный оркестратор ревью и задач над внешними coding-агентами). Это не coding-агент (агент программирования) и не chain engine (движок цепочек) в нашем смысле: рассуждение и правки выполняют внешние CLI — `claude -p`, `codex exec`, Pi (структурированный host-протокол, `af-runner-pi`), Antigravity (`agy acp --stdio` + stream-json, `af-runner-antigravity`) и Kimi Code CLI (`af-runner-kimi-cli`), а также обычные shell-команды как Command Workers. Движок afactory владеет конвейером: захват неизменяемых снапшотов исходника, типизированный граф конвейера (`af.pipeline/6`), обязательный Gate проекта, бюджеты попыток с резервированием, state machine задачи, канонический ledger находок и постатейный отчёт расходов.

**Принципиальное отличие от всех предыдущих аналогов трека:** afactory — первый исследованный проект, у которого **подтверждён частичный паритет с нашим chain-набором**: shell-гейты с fail-closed (отказ по умолчанию) семантикой, токен-бюджеты с резервированием до старта, ограниченные попытки (attempts) с повтором на прочном фидбеке, устойчивое состояние в SQLite-Store, детерминированный агрегатор результатов и постатейный учёт расходов. При этом в его наборе нет circuit breaker (предохранителя отказов), нет fallback routing (маршрутизации на запасной раннер/модель), нет cost-бюджета в деньгах. Chain-level конструктора `fix_iterations` (наших именованных групп шагов произвольной цепочки) нет, но функциональный аналог циклов «ревью → правки → перепроверка» есть: bounded repair после embedded review с потолком попыток и конфигурируемой политикой раундов ревью (`max_rounds`, `clean_rounds`, `allow_targeted_repairs`) — см. §7.1 и §12.

**Итоговый вердикт:**

- 🟡 **заимствовать паттерны:** token-free план с точным подтверждением (`PLAN_ID`); first-class статус `not_run` и правило vacuous gate (пустой гейт блокирует) для quality gates; резервирование бюджета до запуска воркера с отказом «по имени самого жёсткого лимита»; state-документ `phase/outcome/cause + next_action` со стабильными exit codes; сводный spend-отчёт как артефакт (включая явную маркировку «usage unknown»); pinning версий раннеров/воркеров по digest (аналог `af.lock` для наших цепочек);
- 🟡 **изучить отдельно:** typed outcome-словарь для вызовов раннеров (refused/unavailable/failed/malformed); zero-token human decision tasks с закрытым batch-контрактом; warm-кэш результатов проверок по fingerprint;
- 🔴 **не использовать как core dependency (основную зависимость):** Rust-CLI public alpha, который сам является оркестратором — интеграция означала бы замену `ChainExecution` на чужой движок с собственным SQLite-Store, CAS и release-pinning; стилистически и архитектурно несовместимо с PHP/Symfony DDD-ядром;
- 🔴 **не переносить:** content-addressed store (CAS) и rebuild-only ledger как реализацию; Scenarios/Ants (отдельная подсистема планирования); 376 ADR-дисциплину как обязательную.

## 2. Архитектура и границы ответственности

```mermaid
flowchart LR
    R[Git-репозиторий] -->|offline read-only capture| S[Snapshot<br/>content-addressed]
    S --> G[af-graph: typed pipeline<br/>af.pipeline/6]
    C[".af/ committed config<br/>task-catalog + af.lock + code-policy"] --> G
    T[Task file<br/>kind: review / implementation] --> P[af: plan token-free]
    P -->|resume --confirm-plan PLAN_ID| RT[af-runtime scheduler]
    RT --> GATE[Gate: check nodes<br/>not_run is a status]
    GATE -->|passed| W[Workers: model adapters<br/>claude -p / codex exec / Pi / agy / kimi + commands]
    W --> SB[Sandbox: trusted_local / container<br/>sealed mutation capture]
    SB --> RD[review-reduce barrier<br/>canonical Finding Set]
    RD --> LD[Store: SQLite WAL + CAS<br/>append-only log, ledger projection]
    LD --> REP[report / ledger / inspect<br/>spend + findings + next_action]
    REP --> H{Human decision}
    H -->|af review decide<br/>zero-token| LD
```

Границы принципиальны и проверяемы по документации:

- **external CLI владеет agent loop (циклом агента)** — afactory только готовит снапшот, контекст, бюджет и sandbox, разбирает типизированный ответ (`review.kernel/ReviewerResult@2`);
- **движок никогда не меняет checkout пользователя** — воркеры работают в копиях; результат задачи уходит в новую ветку и worktree (`af task deliver --confirm TASK_ID`); commit/push/PR остаются за человеком (non-goals, ADR-0031);
- **публикация — отдельная авторизация** — opt-in Remote Check пушит ровно две `af-gate/<task-id>/` ветки и один draft PR ради запуска CI-проверки (ADR-0140); Scenario publication Actions требуют отдельно авторизованного адаптера и подписанного человеческого решения;
- **model output не даёт полномочий** — каждый сгенерированный план требует подписанного подтверждения разработчика, ключи подписания afactory не хранит (ADR-0046).

## 3. Конвейер как коммиченный код: `.af/`, каталоги и digest pinning

`.af/` — это «shared like code» (разделяемый как код) артефакт, читаемый только из коммита:

| Файл | Роль |
|---|---|
| `af.toml` | проектная политика и ограниченные дефолты задач |
| `af.lock` | pin релиза af по archive digest per target + digest'ы воркеров (версии вида `1.2.1`) |
| `task-catalog.toml` | точные pin'ы Pipeline/Worker-пакетов (`version` + `sha256:…`) и Provider-алиасы |
| `code-policy.toml` | обязательные проверки проекта (Gate) |
| `task-packages/…` | `pipeline.toml` (граф, слоты, порты), `worker.toml` (сигнатура, инструкции, бюджет), JSON-схемы входов/выходов |

Сам репозиторий afactory работает на собственном движке: его `.af/` содержит 36 пинов пакетов (все — с sha256-digest) в `task-catalog.toml` и 6 пинов воркеров в `af.lock`, и каждый PR несёт `af task report` (ADR-0142) — механика самоприменима и живая, не декларативная.

Пайплайн — закрытая форма `af.pipeline/6`: типизированные входы/выходы с артефакт-типами и affinity (привязкой), слоты воркеров с `min/max_attempts` и ролями, узлы-операторы (`review_bind`, `check`, `verify`, `review_reduce`), условное выполнение `nodes.when`. Пример дефолтного review-конвейера (`crates/af/src/onboard/templates/review-code/pipeline.toml`): `bind → checks → (correctness ∥ bugs, только при checks passed) → reduce`, `max_parallel = 2`. Бюджет живёт в `worker.toml` (`[signature.attempt] tokens = 400000, wall_ms = 1800000`).

**Изменение конвейера = ревьюемый дифф в репозитории**; конфликт версий решается `af onboard --refresh-lock` с сохранением «receipted» пинов. Ближайшая аналогия у нас — `config/chains.yaml`: он тоже коммитится, но версии раннеров, моделей и их конфигурации не пинятся ни в цепочке, ни в lock-файле — воспроизводимость запуска между машинами у нас не гарантируется ничем.

## 4. Plan-before-spend: токен-бесплатный план и точное подтверждение

Ключевая механика управления расходами: **план строится и показывается до первого потраченного токена**.

- `af review plan` / `af task plan` — token-free (без расхода токенов): печатает checks, reviewers, bindings и захваченные бюджеты, ничего не пишет и не запускает Attempt (`docs/agents.md:36`). Про `af onboard`-превью прямого утверждения «token-free» в `docs/` не найдено (превью записывает файлы и сообщает о недостающих провайдерах) — здесь фиксируется только отсутствие Attempt-бюджета, а не общий вывод.
- План **записывается** (recorded plan) и получает идентификатор; исполнение начинается только через `af task run ID --execute` (подтверждение при запуске) либо `af resume --confirm-plan PLAN_ID` — подтверждение **точно прочитанного плана**, а не «свежепересчитанного».
- План, не влезающий в лимиты, **отказывается** с типизированным документом (`af/task-selection@3`), в котором `next_action` — команда `--fit`.
- Инспекция `af review inspect TASK_ID --json` (`af/task-plan-inspection@8`) показывает захваченный план и точные identity вызовов — что воркер получит и что от него требуется — до и после исполнения.

Это та же дисциплина «frozen plan» (замороженный план), что у ALK (#35), но встроенная в бюджетную модель: план фиксирует не только шаги, но и зарезервированные лимиты. У нас `orchestrate` стартует исполнение цепочки без отдельного артефакта плана; «предпросмотр» фактически совмещён с исполнением.

## 5. Gate: fail-closed проверка проекта перед ревьюерами

`docs/contract-gate.md` описывает собственный CI-контракт afactory, но пользовательский Gate — это check-узлы конвейера (`af-check`, `docs/tasks.md`, architecture.md §Check nodes), и его семантика — самая зрелая из встреченных в треке:

- **Gate до ревьюеров:** review-конвейер запускает `checks` до воркеров, ревьюеры conditioned на `outcome = passed` (`nodes.when`) — «models review only what passes your checks».
- **`not_run` — first-class статус** со своей причиной (`check-result-v1.json`): проверка, которая не смогла запуститься (отказ команды, ошибка типизации аргументов, недоступная изоляция), блокирует обязательный гейт **как** отказ, а не как «ран и упал» или «пропущен».
- **Vacuous gate блокирует:** гейт без обязательных проверок не проходит — «самый опасный зелёный» (`a_vacuous_gate_blocks` в `crates/af-check/src/gate.rs`).
- **Typed argument slots:** команда проверки — не строка. Программа и опции — доверенные литералы из конфига; значения из диффа — untrusted (без ведущего `-`, без `@response-file`, без NUL) и могут попасть только в объявленные слоты. Отказ типизации = `not_run`, а не «ran and failed», потому что ничего не было проверено.
- **Cause-таксономия гейта:** `check_failed` / `check_flaky_then_failed` (flaky-тесты зафиксированы до отказа) / `preflight_failed` (не дошло до тестов) → разные причины одного исхода `gate_failed` (exit 5).
- **Каждое исполнение — отдельный неизменяемый `CheckResult@1`;** повторный прогон не перезаписывает предыдущий результат.
- Дополнительно: Remote Check (CI через два gate-ветки + draft PR, ADR-0140), warm-кэш результатов по fingerprint (`af/check-fingerprint@1`), опциональная `require_container`-изоляция проверок.

У нас `QualityGateRunnerService` де-факто fail-closed: исключение при запуске процесса даёт `exitCode = 1` и `passed = false`. Но нет first-class различия «не запустилось» vs «запустилось и упало» (`QualityGateResultVo` не несёт статуса `not_run` с причиной), нет правила пустого гейта и нет типизации аргументов команды.

## 6. Бюджеты: резервирование до старта и учёт неизрасходованного

`crates/af-attempt/src/budget.rs` документирует модель в первой строке: **«reserve before spending, and charge what was spent even when it was wasted»** (резервируй до траты и начисляй потраченное, даже если оно потрачено впустую):

- **Reserve before dispatch:** запуск воркера без успешного резервирования не происходит; резервирование по нескольким scope (токены/попытки/wall) — **all-or-nothing**: отказ любого scope отменяет всё;
- **Tightest limit refuses by name:** сообщение отказа называет scope, лимит, уже зафиксированное, зарезервированное и запрошенное (`budget exhausted: limit …, already committed …, reserved …, requested …`);
- **Лимит останавливает новые работы, не идущий вызов:** overrun закрывает последующие admission, но не прерывает запущенный вызов — фактический расход учитывается и остаётся в учёте;
- **Onboard-дефолты:** 400 000 токенов / 30 мин на Attempt ревьюера; 6 000 000 токенов / 16 попыток / ~6 ч на задачу; отдельный verification-резерв 2 000 000 токенов / 8 попыток / 3 ч;
- **Unknown usage — явная категория** (ADR-0143): запуск без отчёта об использовании фиксируется как «usage unknown» с нулевой начисленной стоимостью, и суммарные цифры маркируются `(+N unknown)` — не оценка и не тишина;
- **Child-бюджетов нет:** embedded review, preflight и повтор живут в бюджете исходной задачи; переход не сбрасывает потраченное (ADR-0049).

Наши `ExecutionBudgetVo`/`CheckStaticBudgetService` проверяют cost-бюджеты (в долларах) до и после шага с предупреждением на 80% — семантика «стоп на границе шагов» совпадает с afactory («лимит останавливает новые работы»), но нет резервирования до старта, нет отказа по имени лимита и нет маркировки неизвестного расхода.

## 7. State machine задачи: «состояние называет следующую команду»

Каждый показывающий задачу CLI печатает состояние `phase/outcome/cause` и `next_action` — команду, которую нужно выполнить следующей (`af help task-states` документирует таблицы состояний):

- **Фазы:** `planned → running → finished`, плюс `waiting` (ревью плана, ресурсы, ввод или решение) и `abandoned` (остановилась, писателя нет);
- **Исходы = стабильные exit codes:** `verified` 0, `changes_requested` 3, `gate_failed` 5, `execution_failed` 8, `provider_failed` 6, `cancelled` 4, `exhausted` 4, `expired` 7; 1 — ошибка, 2 — usage error; для review: 0 pass / 3 fail / 4 incomplete;
- **`next_action` — машиночитаемый контракт:** `af help json` перечисляет документы, несущие `state.outcome` и `state.next_action`; инструкция для агента гласит «branch on `state.outcome`, run `state.next_action`; never parse the prose»;
- **Один JSON-документ на stdout**, прогресс на stderr; отказ — типизированный `af/error@2` с тем же exit code; событийный поток задачи — `af/task-event@6` с gap-free sequence и terminal-записью;
- **Resume:** прерванная/отменённая задача возобновляется той же командой `af task run ID` на прочном записанном фидбеке; `--detach` + `af task wait --timeout` (124 при таймауте ожидания) — контракт фонового запуска.

У нас уже есть типизированные exit codes (`OrchestrateExitCodeEnum`: 0/1/3/4/5/6) и JSON-отчёт, но нет state-документа с `next_action`: после падения шага агент-потребитель должен сам догадываться, какую команду вызвать (`orchestrate` заново, `resume` динамического цикла и т.д.).

### 7.1 Bounded repair после embedded review и политика раундов ревью

Цикл «ревью → правки → перепроверка с потолком итераций» в afactory реализован как доменная механика task-execution, а не как конфигурируемая цепочка произвольных шагов. Первоисточники: `docs/task-execution/bounded-repair.md`, `schemas/task-catalog-v2.json` (секция `review`), `docs/task-execution/heavy-review.md` (ADR-0059).

- **Основной маршрут:** `implement → embedded Review → checks → reviewers → review_accept`. Исходы `review_accept`: `passed` — S1 принят (receipt со `scope = complete_review`); `failed` — запускается **bounded repair**; `incomplete` — S1 неполный.
- **Bounded repair (targeted):** repair original claims (типизированный вход `af/TaskReviewClaims@1`: текст находки, файл/строка, remedy, view IDs, закрытый Round ID — без родительского транскрипта и ambient Ledger) → seal S2 → `attest_fixes` (S2 — прямой sealed потомок S1; вычисление изменённых путей S1→S2; ребиндинг оригинального Ledger на Subject S0→S2 без закрытия нового раунда) → `check S2` → **независимый fix verifier** (`fix_verify` получает только текущий источник, repair-контекст и прошедшие проверки; его typed reply обязан отчитаться по каждой original Finding) → `repair_accept` (`af/TaskFixReceipt@1` на каждую находку + `RepairAssessment@1` со `scope = targeted_fixes`) → **targeted acceptance** → typed Select финального снапшота → независимая goal-оценка → требуется `repair guarantee AND goal acceptance` → delivery.
- **Потолки:** repair-вызов имеет **three-Attempt ceiling** (repair, checks, fix verification); у родительской задачи **один allowance** (в фикстуре — 8 Attempts), внутри которого резервируются защищённые verification-попытки (в фикстуре: 3 на initial Review, 2 на repair, 1 на финальную goal-оценку); child call или retry не создаёт нового бюджета, потерянная Attempt остаётся начисленной.
- **Политика раундов ревью:** в `schemas/task-catalog-v2.json` секция `review` содержит **required** `reviewers`, `gate`, `clean_rounds`, `max_rounds`; опциональное — `allow_targeted_repairs`; собственный каталог afactory (`.af/task-catalog.toml`): `generation = 2`, `gate = "major"`, `clean_rounds = 1`, `max_rounds = 2`, `allow_targeted_repairs = false`.
- **Два уровня гарантии:** `af/ReviewedImplementation@1` требует полного Review текущего снапшота — targeted repair такой receipt не даёт. Для targeted-приёмки задача явно запрашивает `verification = "review_or_targeted_fixes"` (или профиль `repair_allowed_implementation`), и политика проекта должна включить `allow_targeted_repairs = true`; receipt — `af/RepairAllowedImplementation@1` (`scope = complete_review | targeted_fixes`). Целевая ветка не может удовлетворить задачу, требующую полный S2-Review.
- **Heavy route:** тяжёлая стратегия может потребовать полный Review отремонтированного снапшота — новый discovery Round через `review_continue` (`af/TaskReviewContinuation@1`, per-Finding receipts), Round 2 поверх `S0 + S2 + original history`; все раунды расходуют тот же родительский allowance, `max_rounds` ограничивает их число; у light route — отдельный контракт `af/RepairAllowedImplementation@1` и один discovery Round.
- **Иммутабельность:** original closed Round остаётся неизменным и finding-bearing; инспекция показывает `review_rounds` и `repair_assessments` раздельно; bounds и selected values сохраняются через resume.

Для сравнения: наш `fix_iterations` — chain-level конструктор (именованные группы шагов произвольной цепочки, настраиваемые в YAML). У afactory такого конструктора нет; паритет функциональный: ограниченный цикл «ревью → repair → перепроверка» существует, но встроен в review-домен (bounded repair + политика раундов), а не предоставляется пользователю как универсальная конструкция.

## 8. Ledger и отчётность: постатейный учёт расходов

- **`af task report TASK_ID…`** — только чтение Store (без воркеров и провайдеров), печатает markdown-блок для PR-описания: конвейер с шагами и воркерами, на задачу — состояние, причину, находки по severity, токены (с `(+N unknown)`), active time; на раунд — свёрнутая таблица по узлам (роль, воркер, попытки, токены, elapsed) и причинам отказов попыток с токенами; итоговая строка `Total`. Схема `af/task-report@4` дублирует то же в JSON. В отчёте нет ни Provider-label, ни пути, ни креда, ни промпта — только kind/model/effort.
- **`af review ledger TASK_ID --json`** (`af/review-ledger@3`) — полная каноническая Finding Set с оригинальными Report-конвертами, статусами, severity-счётчиками и reviewer-покрытием; частичных авторитетных ledger не публикуется (missing reviewer → Incomplete, exit 4).
- **Store-архитектура:** `canonical → cas → store → ledger`, строго однонаправленно; SQLite WAL с одним писателем и плотной sequence (порядок — sequence, не время); ledger только rebuild; отказ ссылаться на отсутствующий артефакт CAS; таблица `store_writers` запрещает реплей Store другим релизом (ADR-0145 «read only what this release writes»).
- **Телеметрия** — отдельный Store, ядром не читается (ADR-0153); каталог span'ов (`af.attempt`, `af.admission` с `reserved_tokens`/`wait_ms`, `af.usage.account`, `af.gate`, `af.check`) — образец постатейной наблюдаемости.

У нас per-step стоимость есть в `audit.jsonl` (`input_tokens`/`output_tokens`/`cost`/`cache_read`/`cache_write`), но нет сводного spend-отчёта как артефакта, нет маркировки unknown usage и нет разделения active/wall time.

## 9. Человеческие решения как zero-token задачи

`af review decide NEW --from TASK --file decisions.json` планирует **детерминированную задачу решения без воркеров, без резерва токенов и без Attempt**:

- Вход — **закрытый batch-контракт** `af.review-decisions/1` (JSON, ≤256 KiB, 1–32 действия): `attach/satisfy/reuse/reuse_evidence/waive/resolve/challenge/policy_time/group`; каждая операция типизирована схемой и проверяется против точных identity Finding/Demand;
- **Инспекция и подтверждение точного плана** обязательны (`inspect` → `resume --confirm-plan`), либо одна команда `decide --execute`; отредактированный файл не перечитывается при resume — батч фиксируется;
- Задача решения **не тратит токены, не сбрасывает счётчики и не стирает историю**: она реплеит выбранный полный раунд, применяет канонические переходы и публикует новые наборы/историю через общий fenced lease;
- Строка `actor` — не аутентификационный кред (документировано), полномочия даёт подтверждённый точный план под исходной политикой и Subject.

Это формализованный human-in-the-loop (человек в контуре) на уровне домена находок и требований (Demand). У нас приёмка человека живёт в процессе PR (апрув владельца, запрет merge без подтверждения) — контракт есть, но не как артефакт цепочки с нулевой стоимостью.

## 10. Provider-модель и границы полномочий

- **Реестр провайдеров машинно-локальный** (`af provider detect/setup/status`), хранит только неконфиденциальную конфигурацию: ID, kind, каталог логина. **Креды остаются у native CLI** (`claude`/`codex`) или у Pi SDK host; af их не проксирует и не хранит.
- **Логин — только за человеком:** `af provider setup --login` требует интерактивный терминал на stdin/stdout/stderr; иначе exit 3 `human_action_required` с командой для человека (ADR-0112 — refuse agent-mediated logins). OAuth URL и код — «credentials in transit», не должны попадать в пайпы/логи/транскрипты.
- **Preflight-допуск провайдера** — короткий платный шаг перед dispatch; Worker каждого запуска требует именованного Provider из реестра.
- **Empty environments:** каждый воркер/гейт/провайдер-процесс стартует из пустого окружения + allowlist — переменные shell (включая API-ключи) не протекают, если не названы явно.
- **Runner-адаптеры** (`af-runner-claude`, `af-runner-codex`, `af-runner-pi`, `af-runner-antigravity`, `af-runner-kimi-cli` — всего пять) — digest-pinned Worker-пакеты за единым контрактом; Pi подключается структурным host-протоколом с явной Pi 1.4.0-настройкой OAuth/API-key/cloud; Antigravity — `agy acp --stdio` для token-free проб и stream-json для исполнения с adapter-owned `--sandbox`/`--settings`; Kimi Code CLI — `kimi` (`~/.kimi-code`, OAuth/API-key). `af provider detect` сканирует CLI-контексты Claude, Codex, Antigravity и Kimi (`docs/providers.md`).

С нашей стороны: креды у раннеров — тот же принцип (раннер читает свои env/конфиг); реестра провайдеров и preflight-допуска у нас нет, GitIdentity решает только авторство коммитов.

## 11. Store, телеметрия и наблюдаемость (кратко)

Наблюдаемость afactory трёхслойная: (1) task-события `af/task-event@6` с gap-free sequence и терминальной записью состояния; (2) span-каталог телеметрии с атрибутами процессов по завершении попытки (`af.rusage.user_ms`/`af.rusage.system_ms`/`af.rusage.max_rss_bytes`, `af.stdout_bytes`, `af.stderr_bytes`) в отдельном Store, который ядро не читает; (3) постатейный отчёт расходов с явной маркировкой неизвестного. Модель «telemetry never steers the kernel» (наблюдаемость не влияет на решения ядра) — прямая аналогия нашего разделения audit trail / бизнес-логики.

## 12. Единая матрица сравнения

| Критерий | afactory | task-orchestrator | Вывод |
|---|---|---|---|
| Модель оркестрации | Закрытый типизированный граф `af.pipeline/6`: узлы-операторы, слоты воркеров, условные `when`, параллельные ревьюеры; две категории задач (review / implementation) | Декларативные YAML-цепочки (static/conditional стратегии) + DynamicLoop-раунды; роли/скиллы | Оба — конвейеры над внешними агентами; у afactory граф строже (закрытая схема), у нас богаче роли и динамические циклы. |
| State management | SQLite WAL Store: append-only event log, CAS-артефакты, rebuild-only ledger, content-addressed снапшоты, fenced lease | In-memory исполнение + `audit.jsonl` + file-backed state динамических циклов | У afactory несоизмеримо устойчивее и воспроизводимее; уровень решения превышает текущие потребности наших CLI-цепочек. |
| Error handling | Typed outcomes вызова (refused/unavailable/failed/malformed); `not_run` гейтов; bounded attempts на узел; cause-таксономия; recovery без повторной оплаты; bounded repair после embedded review (`review_accept → repair S2 → rebind → check → независимый fix verifier → targeted acceptance`; three-Attempt ceiling на repair-вызов, один родительский allowance — см. §7.1) + политика раундов ревью (`required`: `max_rounds`, `clean_rounds`; опционально — `allow_targeted_repairs`) | Retry+backoff (RetryingAgentRunner), Circuit Breaker, fallback routing, budget, quality gates, `fix_iterations` (chain-level конструктор именованных групп шагов) | Разные акценты: afactory — типизация, «не запустилось ≠ упало» и ограниченные repair-циклы (§7.1); у нас — автоматическая устойчивость (CB/fallback) и свободно конфигурируемые циклы исправления `fix_iterations`. CB и fallback routing у afactory нет; настраиваемых пользователем групп шагов (chain-level `fix_iterations`) тоже нет. |
| Бюджеты | Токен-резервирование до старта воркера, all-or-nothing, отказ по имени лимита, unknown usage, verification-резерв | Cost-бюджет ($) до/после шага, 80% warning, markBudgetExceeded | Семантика «стоп новых работ» совпадает; у afactory резерв/учёт точнее — заимствовать паттерн. |
| Extensibility | Закрытые JSON Schema 2020-12 (`schemas/`, 582), worker-пакеты с digest-пинами, runner-адаптеры (claude/codex/pi/antigravity/kimi-cli), provider-реестр, Scenarios/Ants | DDD-интерфейсы, DI, YAML chains/roles, runner-абстракция | Оба расширяются контрактами; у afactory контракт — внешний schema-артефакт с parity-тестами, у нас — PHP-интерфейсы. |
| Безопасность | Sandbox-уровни (trusted_local ≠ изоляция, container: `--network=none`, `--cap-drop=ALL`, no-new-privileges), empty env + allowlist, SAFE_SUBCOMMANDS git-allowlist против враждебных конфигов, подписанные релизы + pin по digest, redaction кредов | Процессные запреты + runner flags; песочницы нет | afactory — самая многослойная модель безопасности среди harness-оркестраторов трека; критерий ранжирования — breadth документированных слоёв (изоляция исполнения, гигиена окружения, защита от враждебных git-конфигов, подпись релизов + pin, redaction кредов, полномочия логина). По этому критерию afactory сопоставима с Codex и Zeroclaw из таблицы тренда безопасности, а не строго «следом» за Codex; паттерны заимствовать. |
| Наблюдаемость | task-events, span-каталог в отдельном Store, `af task report` с per-Attempt расходом и `(+N unknown)` | `audit.jsonl` per-step cost + отчёты chain/session | Наш audit уже per-step; нет сводного spend-артефакта и unknown-маркировки. |
| Публикация | Никогда не пишет в checkout; delivery → новая ветка/worktree по `--confirm TASK_ID`; push/PR — opt-in с явной авторизацией | Запрет автоматических коммитов/merge; PR — от бота по подтверждению | Философия совпадает почти дословно. |

## 13. Сравнение с ближайшими аналогами трека

| Проект | Сходство с afactory | Отличие afactory |
|---|---|---|
| Agent Lifecycle Kit (#35) | Точная приёмка: план → подтверждение → исполнение → доказательства; model output не даёт полномочий | ALK — Python lifecycle-контроллер с файловыми манифестами; afactory — настоящий runtime с Store, бюджетами и попытками: дисциплина та же, исполнение глубже. |
| pragmatic-orchestration (#38) | Review fan-out над внешними CLI, закрытые схемы, fail-closed | `porch` — тонкий skill+CLI без собственного состояния задач; afactory — детерминированный движок с ledger, бюджетами и pinning. |
| bx-dev (#31) | Workflow «реализуй → проверь → ревью» поверх одного агента | bx-dev — Markdown-навык с session-state; afactory — движок с типизированным графом, гейтами и постатейным учётом. |
| Orca ADE (#30) | Параллельные ревьюеры, «сравнение мнений» | Orca — ручной fan-out в worktrees; afactory автоматизирует fan-out с гейтом, бюджетом и каноническим сведением находок (первый репортёр владеет finding'ом). |
| qm (#32) | Harness-over-external-agents, политики допуска | qm — multi-tenant control plane поверх харнесов; afactory — одно-машинный, проектно-локальный конвейер без тенантности. |
| task-orchestrator | Конвейеры + гейты + бюджеты + repeat + state machine + постатейный учёт | У нас есть CB, fallback routing, `fix_iterations` (chain-level конструктор именованных групп шагов), cost-бюджеты и DDD-ядро на PHP; у afactory — резервирование бюджета, digest-pinning, state-doc с `next_action`, Store/CAS, подписанные релизы и bounded repair после embedded review с политикой раундов ревью — функциональный аналог наших циклов исправления без настраиваемых пользователем групп шагов. Первый проект трека с частичным прямым паритетом. |

## 14. Маппинг паттернов и вердикты

| # | Паттерн | Маппинг на task-orchestrator | Пробел у нас | Вердикт | Приоритет |
|---:|---|---|---|---|---|
| 1 | Token-free план + recorded plan + `--confirm-plan PLAN_ID` | `OrchestrateChainCommandHandler`, `config/chains.yaml` | Цепочка стартует без артефакта плана; подтверждение совмещено с исполнением | **study/apply**: dry-plan режим + план-артефакт для дорогих цепочек | P1 |
| 2 | `not_run` first-class + vacuous-gate правило + typed argument slots | `QualityGateRunnerService`, `QualityGateResultVo`, `ExecutionQualityGateVo` | Недоступный гейт неотличим от упавшего; пустой гейт не блокирует; команда — сырая строка | **apply**: минимальная, острая доработка | P1 |
| 3 | Reserve-before-dispatch бюджет + отказ по имени лимита + unknown usage | `ExecutionBudgetVo`, `CheckStaticBudgetService`, отчёт | Бюджет в $ проверяется по границам шагов; нет резерва/именованного отказа/unknown-маркировки | **study/apply**: требует токен-учёта от раннеров (уже есть в `AgentResultVo` — проверить полноту) | P2 |
| 4 | Pipeline as committed code + digest pinning (`af.lock`) | `ChainDefinition`, `config/chains.yaml` | Версии раннеров/моделей/конфига не пинятся; воспроизводимость запуска не гарантируется | **study**: lock-файл раннеров/моделей per chain — отдельное архитектурное решение | P2/P3 |
| 5 | State-doc `phase/outcome/cause + next_action` + стабильные exit codes | `OrchestrateExitCodeEnum`, `GenerateReportQueryHandler` | Exit codes есть; `next_action` в отчёте нет — потребитель угадывает следующую команду | **apply**: расширить JSON-отчёт полем next_action | P2 |
| 6 | Spend-ledger как артефакт (per-node/per-attempt, PR-блок, `(+N unknown)`) | `audit.jsonl`, `GenerateReport` | Есть per-step записи; нет сводного отчёта и unknown-маркировки | **apply** | P2 |
| 7 | Typed outcome-словарь вызова раннера (refused/unavailable/failed/malformed) | `AgentResultVo`, парсеры JSONL | Сбой и «ничего не нашёл» различимы слабо | **study** | P2 |
| 8 | Zero-token human decision tasks (закрытый batch, точное подтверждение) | Human-in-the-loop точки цепочки | Приёмка живёт в процессе PR, не как артефакт цепочки | **R&D**: применимо при появлении formal gate-точек с человеком | P3 |
| 9 | Warm-кэш проверок по fingerprint | Quality gates (повторные прогоны `make check`) | Кэширования результатов гейтов нет | **R&D** | P3 |
| 10 | CAS-Store, rebuild-only ledger, подписанные релизы | — | Уровень решения превышает потребности | **не переносить как реализацию** | — |

Backlog-задачи реализации в рамках исследования не создавались: это требует отдельного решения пользователя.

## 15. Проверка гипотез тимлида

| # | Гипотеза | Результат | Доказательство и уточнение |
|---:|---|---|---|
| 1 | Plan-before-spend = «замороженный план» как у ALK; нужен ли нам plan artifact | **Подтверждена** | `af review plan`/`af task plan` token-free, план записывается с ID, исполнение через `--confirm-plan` точного плана; отказ не влезающего в лимиты плана типизирован (`af/task-selection@3` + `--fit`). Сильнее ALK: план захватывает бюджеты. У нас исполнение стартует без артефакта плана — кандидат P1. |
| 2 | Gate fail-closed: есть ли у нас явная семантика «сам гейт не запустился ≠ pass» | **Подтверждена с уточнением** | У afactory семантика явная: `not_run` — first-class статус с причиной, блокирует как отказ; пустой гейт блокирует; типизация аргументов. У нас fail-closed **де-факто** (исключение → exitCode 1 → failed), но неявно: `QualityGateResultVo` не различает «не запустилось» и «упало», причин нет, пустой гейт не блокирует. Пробел реальный, закрывается малой доработкой. |
| 3 | Per-worker budget reservation: нужен ли per-step резерв и «мягкая» остановка | **Подтверждена** | Резервирование до dispatch, all-or-nothing по scope'ам, отказ по имени самого жёсткого лимита, лимит закрывает новые admission, не прерывая идущий вызов; overrun сохраняет фактический расход (ADR-0049, ADR-0143). Наша семантика «стоп на границе шагов» совпадает; резерва и именованного отказа нет. |
| 4 | Pipeline as committed code + digest pinning: чем у нас обеспечена воспроизводимость | **Подтверждена** (пробел подтверждён) | `.af/` читается только из коммита; `af.lock` пинит релиз af по archive digest; каталог пинит воркеры (`version` + sha256); релиз-пин обновляется отдельным pin-PR. У нас `chains.yaml` коммитится, но версии раннеров/моделей нигде не фиксируются — воспроизводимость между машинами не обеспечена ничем. |
| 5 | Task state machine: можем ли формализовать «состояние → следующая команда» | **Подтверждена** | `phase/outcome/cause + next_action` во всех state-документах, стабильные exit codes (0/3/4/5/6/7/8), один JSON-документ, `af/error@2` для отказов, «never parse the prose». У нас exit codes типизированы, но state-документа и `next_action` нет. |
| 6 | Spend ledger: есть ли у нас per-run расход в отчётности | **Подтверждена** (пробел подтверждён) | `af task report` — сводный артефакт per-Task/per-Node/per-Attempt с `(+N unknown)` и разделением active/wall time; ядро его не читает. У нас per-step стоимость в `audit.jsonl` есть, сводного spend-артефакта и unknown-маркировки нет. |
| 7 | Human decisions as zero-token tasks | **Подтверждена с ограничением** | `af review decide` — подтверждённо zero-token: без воркеров, резерва и Attempt; закрытый batch `af.review-decisions/1` (≤256 KiB, 1–32 действия), точное подтверждение плана, immutable история. Ограничение переносимости: механика вплетена в review-домен Findings/Demands, которого у нас нет; для наших цепочек это R&D при появлении формальных human-gate точек. |

**Итог:** шесть гипотез подтверждены (две — с одновременным подтверждением пробела у нас), одна подтверждена с ограничением; полностью опровергнутых нет. Дополнительный факт сверх гипотез: afactory — первый проект трека с частичным прямым паритетом нашего chain-набора (гейты/бюджеты/попытки/state machine/ledger), что делает его самым содержательным источником паттернов из всех 41 исследования.

## 16. Приоритетные рекомендации

1. **P1 — fail-closed семантика гейтов:** добавить в `QualityGateResultVo` статус `not_run` с причиной (процесс не стартовал, отказ типизации), правило «гейт без обязательных проверок не проходит» и, при расширении конфигурации гейтов, типизированные слоты аргументов вместо сырой строки команды.
2. **P1 — план-артефакт для дорогих запусков:** dry-plan режим `orchestrate` (резолв цепочки, шаги, раннеры, ожидаемые бюджеты — без вызова агентов) + подтверждение точного плана перед исполнением; для динамических циклов — фиксация плана раунда.
3. **P2 — state-документ с `next_action`:** расширить JSON-отчёт `GenerateReport` полем `next_action` (какая команда возобновляет/повторяет) и выровнять набор исходов exit codes с новыми статусами (`gate_not_run`).
4. **P2 — токен-бюджет с резервированием:** перевести `ExecutionBudgetVo` на модель «резерв до старта шага + отказ по имени лимита + unknown usage», опираясь на токен-данные, которые раннеры уже возвращают; cost-бюджет оставить производной метрикой.
5. **P2 — spend-отчёт как артефакт:** агрегатор поверх `audit.jsonl` (per-step/per-run/per-chain, unknown-маркировка), пригодный для вставки в PR-описание задачи.
6. **P2/P3 — pinning раннеров/моделей:** изучить lock-файл (runner binary version + model) рядом с `chains.yaml`; решение — отдельная архитектурная задача.
7. **P3 R&D — typed outcomes и human decision artifacts:** закрытый словарь исходов вызова раннера; формализованные decision-артефакты для human-in-the-loop точек.

## 17. Итоговый вердикт

afactory — самый содержательный проект трека для task-orchestrator: **первый с подтверждённым частичным паритетом нашего chain-набора** (обязательные гейты с fail-closed семантикой, бюджеты с ограничением попыток, state machine с resume, постатейный учёт) и одновременно — с механиками, которых у нас нет ни в одном виде: token-free план с точным подтверждением, резервирование бюджета до старта воркера, digest-pinning конвейера и релиза, state-doc «состояние называет следующую команду», zero-token human decisions.

### Вердикт по каждой механике

| Механика | Вердикт |
|---|---|
| Plan-before-spend (token-free план + `--confirm-plan`) | 🟡 заимствовать (P1) |
| Gate fail-closed (`not_run`, vacuous gate, typed slots) | 🟡 заимствовать (P1) |
| Per-worker бюджет с резервированием | 🟡 заимствовать (P2) |
| Pipeline as committed code + digest pinning | 🟡 заимствовать концепт (P2/P3) |
| State machine `phase/outcome/cause + next_action` + exit codes | 🟡 заимствовать (P2, next_action) |
| Spend ledger / `af task report` | 🟡 заимствовать (P2) |
| Zero-token human decision tasks | 🟡 изучать отдельно (P3 R&D) |
| CAS-Store / rebuild-only ledger / подписанные релизы | 🔴 не переносить как реализацию |
| afactory как dependency | 🔴 не подходит: Rust-CLI public alpha, сам является оркестратором; интеграция = замена собственного движка |

### Источники

📚 Внешние первоисточники:

- [README на теге v0.15.4](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/README.md) — позиционирование, Quickstart, Boundaries, For agents, Configuration.
- [docs/architecture.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/architecture.md) — воркспейс крейтов, Store, check-узлы, reviewer-адаптеры, sandboxes, бюджеты попыток, span-каталог.
- [docs/tasks.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/tasks.md) — жизненный цикл задач, состояния, `next_action`, отчёт расходов, Storage Budget.
- [docs/task-execution/review-task.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/task-execution/review-task.md) — review-конвейер, ledger, Human Review decisions (закрытый batch-контракт).
- [docs/non-goals.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/non-goals.md) — границы: delivery, plan approval, локальные bindings, второй бюджет.

Дополнительные первоисточники (снапшот v0.15.4): `crates/af-attempt/src/budget.rs` (резервирование), `crates/af/src/onboard/templates/` (pipeline/worker дефолты, бюджеты 400k/6M), `.af/af.lock` и `.af/task-catalog.toml` (пиннинг), `schemas/` (582 схемы), `crates/af-check/src/gate.rs` (vacuous gate), ADR-0046/0049/0112/0140/0142/0143/0145.
