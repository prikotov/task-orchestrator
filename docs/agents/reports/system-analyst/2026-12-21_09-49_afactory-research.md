# Research: afactory (PakhomovAlexander) — comparison-отчёт и строка #41

**Роль:** Аналитик Шерлок
**Дата:** 2026-12-21
**Объект:** afactory (`PakhomovAlexander/afactory`, релиз `v0.15.4` от 2026-12-09, main `278b5cdec0e790bc08e7209a5c8a54c0343e4af3` от 2026-12-21) — comparison-отчёт `docs/research/framework-comparisons/afactory-comparison.md`, сводная таблица `docs/research/agent-frameworks-summary.md`, эпик `EPIC-research-agent-frameworks-comparison` (stage 1r)
**Задача:** TASK-research-afactory

---

## 1. Резюме работы

Исследование afactory выполнено по методологии эпика: классификация, описание механик с маппингом на `task-orchestrator`, сравнение с аналогами трека, проверка 7 гипотез тимлида, вердикт по каждой механике.

**Вердикт:** 🟡 **заимствовать паттерны** (plan-before-spend, gate fail-closed с first-class `not_run` и vacuous-gate правилом, per-worker бюджет с резервированием до старта, state-документ `phase/outcome/cause + next_action`, spend-отчёт как артефакт, digest pinning конвейера) / 🔴 **не dependency** (Rust CLI public alpha, сам является оркестратором — интеграция означала бы замену `ChainExecution`).

Ключевое сравнительное открытие: afactory — **первый из 41 проекта трека с подтверждённым частичным прямым паритетом нашего chain-набора** (обязательные гейты, бюджеты с ограничением попыток, state machine с resume, постатейный ledger), при отсутствии у него circuit breaker, fallback routing, cost-бюджета; `fix_iterations` отсутствует как chain-level конструктор (функциональный аналог — bounded repair после embedded review и политика раундов ревью; уточнено по результатам ревью 2026-12-21_10-07).

## 2. Изменённые файлы

| Файл | Изменение |
|---|---|
| `docs/research/framework-comparisons/afactory-comparison.md` | **Создан** — полный comparison-отчёт (18 разделов: §0 «Ограничения» + §1–§17): ограничения, классификация, архитектура (mermaid), 7 ключевых механик (`.af/`-pinning, plan-before-spend, Gate, бюджеты, state machine, ledger, human decisions, providers), матрица сравнения с `task-orchestrator`, аналоги (#30/#31/#32/#35/#38), маппинг 10 паттернов с вердиктами, проверка гипотез, рекомендации P1–P3 |
| `docs/research/agent-frameworks-summary.md` | Строка **#41** (не #40 из постановки — номер занят Paseo stage 1s), счётчики 40/40 → **41/41**, Executive Summary (3 пункта), блок рекомендаций `#### afactory`, тренды: agent loop 20/41, SKILL.md 31/41, MCP 22/41, compression 15/41, security **8→9** (afactory), sub-agents **27→28/41**, уровни абстракции **19→20** (новый уровень «review/task pipeline orchestrator»), языковая таблица (Rust), наблюдение в §14, строка Change History |
| `todo/done/TASK-research-afactory.todo.md` | Чекбоксы: Must Have (13), Should Have (4), план (7), DoD (7) → `[x]`; Won't Have (5) — **не** отмечены; запись в Change History. Front matter (`status`/`pr`/`assignee`/`started`) аналитик не менял (статусные поля заполнены тимлидом) |
| `todo/EPIC-research-agent-frameworks-comparison.todo.md` | Строка stage 1r дополнена результатами исследования (чекбокс **не** отмечен — приёмка за тимлидом); запись в Change History |
| `docs/agents/reports/system-analyst/2026-12-21_09-49_afactory-research.md` | **Создан** — этот отчёт |

## 3. Проверенные первоисточники

Git-клон через прокси невозможен (`git clone`/`ls-remote` падают с `SSL_write()` на транспортном слое прокси; `curl` к тем же хостам работает). Снапшоты получены tarball'ами codeload через `CODEX_HTTP_PROXY` (значение не печаталось и в файлы не записывалось). Предварительный клон тимлида `/tmp/research/afactory` отсутствовал.

| Источник | Проверка |
|---|---|
| [GitHub API: репозиторий](https://api.github.com/repos/PakhomovAlexander/afactory) | Apache-2.0, Rust, 102★/9 forks (в постановке 73★ — вырос), created 2026-08-22, pushed 2026-12-21T08:44:17Z |
| [Releases API](https://api.github.com/repos/PakhomovAlexander/afactory/releases) | `v0.15.2` (2026-11-25, подтверждён), `v0.15.3` (2026-12-05), **`v0.15.4`** (2026-12-09, последний стабильный), `v0.16.0-rc.7` (2026-12-19) |
| [Тег v0.15.4 tarball](https://codeload.github.com/PakhomovAlexander/afactory/tar.gz/refs/tags/v0.15.4) | Основной объект: `README.md`, `docs/architecture.md` (601 стр.), `docs/tasks.md` (1193), `docs/task-execution/review-task.md`, `docs/providers.md` (926), `docs/non-goals.md`, `CONTEXT.md` (1042), `CHANGELOG.md` (8580), `schemas/` (582 JSON Schema), `crates/` (~30), `fixtures/`, `.af/` самого репозитория |
| `crates/af-attempt/src/budget.rs` | Резервирование до dispatch, all-or-nothing, «tightest limit refuses by name» (формат сообщения отказа), charge-wasted-spending |
| `crates/af/src/onboard/templates/` | Дефолтный review-конвейер `af.pipeline/6` (bind → checks → correctness ∥ bugs → reduce), `nodes.when outcome=passed`, слоты `min/max_attempts`, бюджеты `[signature.attempt] tokens=400000 wall_ms=1800000`; task-дефолты 6M/16 попыток + verification-резерв 2M (`onboard/tasks.rs`) |
| `.af/af.lock`, `.af/task-catalog.toml` | Pin релиза af по archive digest per target + worker-пины `version`+`sha256` — саморепликация практики pinning |
| `crates/af-check/src/gate.rs`, `docs/architecture.md` §Check nodes | `not_run` first-class, `a_vacuous_gate_blocks`, typed argument slots (trusted literals / untrusted values) |
| ADR-0046, 0049, 0112, 0140, 0142, 0143, 0145 | Точное подтверждение плана, общие durable Attempts, отказ агент-медиированных логинов, Remote Check, PR report, unknown usage, read-only-what-release-writes |
| `docs/tasks.md` §Task states, `docs/agents.md` | `phase/outcome/cause + next_action`, exit codes 0/3/4/5/6/7/8, `af/task-event@6`, «never parse the prose» |
| `docs/tasks.md` §Report what Tasks cost | `af task report`, `af/task-report@4`, `(+N unknown)`, active vs wall time |

## 4. Принятые решения

1. **Объект исследования — `v0.15.4`, а не `v0.15.2` из постановки.** Постановка фиксировала состояние на 2026-11-26; к дате обращения (2026-12-21) вышли `v0.15.3`/`v0.15.4`. Для воспроизводимости выбран последний стабильный тег; расхождение зафиксировано в §0 отчёта; проверяемые механики из постановки подтверждены по `v0.15.4`.
2. **Строка сводной таблицы — #41.** Номер #40 из постановки к моменту исполнения занял Paseo (stage 1s, сводка 40/40, эпик Change History 2026-12-16). Формулировки пунктов задачи (#40, 40/40) не менялись — расхождение задокументировано в Change History задачи и эпика.
3. **Security-тренд 8→9.** afactory добавлен девятым проектом в таблицу продвинутых моделей безопасности (sandbox-уровни с честной документацией пределов, empty env + allowlist, SAFE_SUBCOMMANDS против враждебных git-конфигов, подписанные релизы, redaction) — критерий «продвинутая модель безопасности» выполнен.
4. **Sub-agents тренд 27→28.** afactory посчитан в числителе как runtime-level параллельная оркестрация воркеров (независимые ревьюеры в изолированных sandbox-копиях с каноническим барьером сведения) — критерий соответствует прецедентам qm/pragmatic-orchestration.
5. **Zero-token decisions — R&D, не quick win.** Механика вплетена в review-домен Findings/Demands, которого у нас нет; перенос возможен только при появлении формальных human-gate точек.
6. Backlog-задачи реализации не создавались (Won't Have задачи).

## 5. Проверка гипотез тимлида (итог)

| # | Гипотеза | Результат |
|---:|---|---|
| 1 | Plan-before-spend как у ALK | ✅ Подтверждена (план захватывает бюджеты — сильнее ALK) |
| 2 | Gate fail-closed у нас | ✅ Подтверждена с уточнением: у нас fail-closed де-факто (исключение → exit 1 → failed), но нет first-class `not_run`, vacuous-gate правила и typed slots — пробел реален |
| 3 | Per-worker budget reservation | ✅ Подтверждена (reserve-before-dispatch, all-or-nothing, отказ по имени лимита, stop-new-work) |
| 4 | Pipeline as committed code + pinning | ✅ Подтверждена (`.af/` + `af.lock` + каталог-пины; у нас версии раннеров/моделей не фиксируются ничем) |
| 5 | Task state machine «следующая команда» | ✅ Подтверждена (`next_action` + стабильные exit codes; у нас exit codes есть, `next_action` нет) |
| 6 | Spend ledger | ✅ Подтверждена (`af task report` с unknown-маркировкой; у нас per-step есть, сводного артефакта нет) |
| 7 | Zero-token human decisions | ✅ Подтверждена с ограничением (zero-token и закрытый batch подтверждены; переносимость ограничена review-доменом) |

## 6. Самопроверка (self-review)

Проверки и их результаты:

- `ls docs/research/framework-comparisons/afactory-comparison.md` — ✅ файл создан;
- `grep -n "afactory" docs/research/agent-frameworks-summary.md` — ✅ строка #41, тренды, рекомендации, наблюдения;
- `php vendor/bin/todo-md validate` — ✅ 0 ошибок (2 warning'а — pre-existing, не из затронутых файлов: пустой `assignee` эпиков и legacy-формат `pr`);
- `make md-links` — ✅ все внутренние ссылки валидны;
- Согласованность счётчиков: 41/41 в статусе таблицы, Executive Summary, трендах и Change History — ✅ (единственное оставшееся «40/40» — историческая запись Change History от 2026-12-16 о Paseo, сохраняется намеренно);
- Отсутствие CR/мусорных символов в отредактированных файлах — ✅;
- Чекбокс stage 1r эпика **не** отмечен, front matter задачи **не** менялся — ✅;
- Won't Have чекбоксы не отмечены — ✅;
- Формулировки пунктов задачи не менялись — ✅.

Рефлексия по процессу: сложность 7/10 (объём первоисточников, 376 ADR, смещение версии объекта), контекст 8/10 (детальная постановка, эталонные отчёты), риск 3/10 (все утверждения привязаны к снапшоту тега; ключевые сверены с кодом и ADR). Запрос проблемный по сложности — работа выполнена по плану постановки без отклонений от scope.

## 7. Риски и ограничения

- `v0.16.0` в rc.7 — активная разработка; выводы привязаны к `v0.15.4` (ADR-0145 требует завершать/сбрасывать Campaigns перед апгрейдом — контракты меняются между релизами).
- GitHub-метрики (102★) растут быстрее постановки — классификация не изменилась, но проект заметно активен (последний пуш в день исследования).
- `af` не запускался; утверждения о runtime-поведении опираются на код, тесты-пиннеры и документацию, не на живое исполнение (отмечено в ограничениях отчёта).

## 8. Источники

📚 Внешние: [репозиторий](https://github.com/PakhomovAlexander/afactory) · [releases API](https://api.github.com/repos/PakhomovAlexander/afactory/releases) · [README v0.15.4](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/README.md) · [docs/architecture.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/architecture.md) · [docs/tasks.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/tasks.md) · [docs/task-execution/review-task.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/task-execution/review-task.md) · [docs/non-goals.md](https://github.com/PakhomovAlexander/afactory/blob/v0.15.4/docs/non-goals.md)

🔗 Внутренние: `docs/guide/architecture.md`, `src/Module/AgentRunner/`, `src/Module/ChainExecution/` (бюджеты/гейты/exit codes), `src/Module/DynamicLoop/`, `docs/guide/observability.md`, comparison-отчёты #30/#31/#32/#35/#38/#39/#40.
