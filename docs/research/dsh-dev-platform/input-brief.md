# Платформа разработки на базе dsh — входной брифинг для brainstorm-сессии

**Дата:** 2026-12-21 (снапшот внешних данных: 2026-12-21 ~11:40–11:47 UTC, GitHub REST API + npm registry + raw.githubusercontent)
**Задача:** [TASK-research-dsh-dev-platform](../../../todo/done/TASK-research-dsh-dev-platform.todo.md) — Шаг 1 плана (сбор входа); brainstorm-протокол и feasibility-отчёт — следующие шаги
**Автор:** Аналитик Шерлок
**Назначение:** входной документ для участников штурма. Читается до сессии. Вердикты здесь нет — только факты, переносимость паттерна и открытые вопросы.

**Тема штурма (закреплена в задаче):** стоит ли строить платформу разработки на базе dsh (доска задач как интерфейс к dsh, метрики проекта, агенты, цепочки с удобными интерфейсами — экосистема task-orchestrator внутри dsh). Альтернативы для спора:

- **(а)** платформа на базе dsh (deepseek-ai/deepseek-harness, далее dsh);
- **(б)** UI-слой над нашим PHP-оркестратором без dsh;
- **(в)** не строить / отложить.

---

## 1. Снимок на 2026-12-21

### 1.1 dsh — `deepseek-ai/deepseek-harness`

| Показатель | Значение на 2026-12-21 | Источник |
|---|---|---|
| Звёзды / форки | 298 169 / 37 574 | [GitHub API /repos](https://api.github.com/repos/deepseek-ai/deepseek-harness) |
| Статус | **developer preview** — README без изменений («THERE WILL BE COMPATIBILITY-BREAKING CHANGES») | [README master](https://github.com/deepseek-ai/deepseek-harness/blob/master/README.md) |
| Релизы | **50, все prerelease; 0 стабильных.** Первый `dsh-v0.1.0-rc.7` (2026-08-17), последний `dsh-v0.3.0-rc.4` (2026-12-17); последний пуш 2026-12-17 | [Releases](https://github.com/deepseek-ai/deepseek-harness/releases) |
| npm `@deepseek-ai/dsh` | 0.3.0-rc.4, 55 версий | [npm](https://www.npmjs.com/package/@deepseek-ai/dsh) |
| PyPI `deepseek-harness-sdk` | 0.3.0rc2 (2026-12-15) | [PyPI](https://pypi.org/project/deepseek-harness-sdk/) |
| Лицензия | MIT | GitHub API |
| Поверхности | Web UI (`dsh web`, 127.0.0.1:3080); headless CLI (plain-text stdout); JSON-RPC SDK TypeScript + Python; ACP-сервер (stdio); plugin-архитектура Cordis «Everything is a Plugin» | ресерч #22 + релизы |
| Новое после снапшота #22 (2026-08-13) | пакеты `team` (AgentTeam, релиз 0.2.2-rc.2 «named, multi-level collaboration») и `connector` (страница Connectors в 0.3.0); фоновые jobs с панелью и wake-сессиями; запланированные задачи; **Session API подписок** на журнал событий (0.2.2-alpha.2); resume сессий в TS/Python SDK; worktrees / Change requests; экспериментальные Auto review в headless и SQLite-бэкенд журнала; Computer Use; Claude Code/Codex bundles в профилях headless/SDK/ACP | changelog'и [Releases](https://github.com/deepseek-ai/deepseek-harness/releases), дельта-отчёт |
| Курс вендора | X-статья «Exploring Super-agent Design» (2026-11-01, ≈3,4M просмотров) — концепт-манифест; прототип [`deepseek-ai/dsh-superagent-prototype`](https://github.com/deepseek-ai/dsh-superagent-prototype) (MIT, ≈25,6k★, 2026-10-31) | [дельта-отчёт X-поста](../../agents/reports/system-analyst/2026-12-21_14-19_dsh-x-post-super-agent-article-delta.md) |

Ключевое для штурма: вендор сам движется в сторону «платформы с интерфейсом» (Web UI, фоновые jobs, scheduled tasks, Session API, plugin manager у экосистемных проектов). Это и подтверждение направления, и риск конкуренции с собственными продуктами вендора.

### 1.2 dsh-trading — `zhu1090093659/dsh-trading` (референс паттерна «платформа на dsh»)

| Показатель | Значение на 2026-12-21 | Источник |
|---|---|---|
| Звёзды / форки | **397 / 64** (в постановке задачи от 2026-11-08 было ≈315★) | [GitHub API /repos](https://api.github.com/repos/zhu1090093659/dsh-trading) |
| Активность | создан 2026-08-30; последний пуш **2026-12-21** (коммит `33ab4c6d381b`, сегодня); теги до `v0.12.8`; npm `@dshtrading/base` 0.12.8 (35 версий) | GitHub API / npm registry |
| Язык / лицензия | TypeScript; **PolyForm NC 1.0.0** (некоммерческое использование; коммерческое — по письменному разрешению автора) | [LICENSE](https://github.com/zhu1090093659/dsh-trading/blob/main/LICENSE) |
| База | **DSH Baseline 0.2.3-alpha.3** (пиннатая версия dsh) + Cordis-микроядро; ~60 npm-пакетов `@dshtrading/*` как плагины dsh | [README](https://github.com/zhu1090093659/dsh-trading#architecture-at-a-glance) |
| Роли | `master` (лид multi-agent команды) + 3 delegate-пресета (`researcher_subagent` / `trader_subagent` / `risk_reviewer_subagent`) + `trader`, `instrument-researcher` (двухступенчатая загрузка тулов), `risk-reviewer`. Делегаты отдают **только текст-анализ** — исполнение остаётся у master за гейтом | [README «What does agent-native mean»](https://github.com/zhu1090093659/dsh-trading#what-does-agent-native-mean) |
| Плейбуки/скиллы | 16 каталогов `.agents/skills/` (тот же формат `SKILL.md`, что у нас): 6 рыночных risk-checklist, company-analysis, trading-strategy-paradigms, knowledge-curation, **trading-notes-setup — dual-track журнал «что сделал агент / что сделал человек», append-only, аудируемый**, weekly-trading-plan, content-insight и др. | [`.agents/skills`](https://github.com/zhu1090093659/dsh-trading/tree/main/.agents/skills) |
| Approval gate | **Zero-trust dual-track**: dry-run по умолчанию (нельзя тихо выключить env-переменной); live-ордера требуют `liveTrading: true` + интерактивного человеческого одобрения (approval-слой dsh) + **Ed25519-гранта** (`packages/authority`); headless — fail-closed; агент не имеет доступа к материалу подписи | [README Zero-Trust](https://github.com/zhu1090093659/dsh-trading#zero-trust-safety--execution-discipline), [current-state.md](https://github.com/zhu1090093659/dsh-trading/blob/main/docs/current-state.md) |
| UI | **Web GUI** (three-column: watchlist / центральная сцена Quotes–Strategies–Knowledge / правый кокпит из 6 панелей: Scheduled Tasks, Holdings Ledger, News, Macro Calendar, Workspace Files, FOMC Odds) + **desktop-клиент** (Electron и Go/WebView, бандлит Node/pnpm/DSH-хост, in-app updater); plugin manager прямо в UI (установка из npm/git, вкл/выкл, rollback); встроенная статистика dsh «Performance & Usage» — живой поток токенов и спенд по сессиям | [README](https://github.com/zhu1090093659/dsh-trading#the-terminal-itself-must-be-real-software-first) |
| Изоляция | собственный DSH-дом `~/.dsh-trading` (не трогает `~/.dsh`); профили `trading-web` (GUI) / `trading-dev` / `trading-all` (headless) / `trading-bot` (приватный сателлит) | [README Quick Start](https://github.com/zhu1090093659/dsh-trading#quick-start) |
| Коннекторы | **23** (в постановке было 19+) — маркет-данные/брокеры; hot-swap: «Settings → Trading» перенаправляет любой рынок на любого провайдера без рестарта | [README Connectors](https://github.com/zhu1090093659/dsh-trading#supported-markets--broker-connectors) |
| Дисциплина | `pnpm gates:all` — 17 гейтов (patch-id, connector-dataplane, tool-contract, live-order, live-trading, i18n, home-guard, repo-boundary…); авто-торговля вынесена 2026-10-03 в приватный сателлит `dsh-trading-bot`, публичное репо держит только швы (`authority`, `bot-api`); 6 архитектурных инвариантов, в т.ч. «bundle patches строго insert-only» и «GUI-шелл заменяем, контракты данных неизменны» | [current-state.md](https://github.com/zhu1090093659/dsh-trading/blob/main/docs/current-state.md) |
| Модели | DeepSeek V4.1/V3/R1, Claude, GPT, Gemini, Kimi, GLM, custom OpenAI-compatible (Ollama/vLLM) — через тот же pi-ai каталог, что у нас | [README FAQ](https://github.com/zhu1090093659/dsh-trading#frequently-asked-questions-faq) |

Сами авторы dsh-trading платят налог за preview dsh: пиннуют baseline-версию и несут миграционные издержки при каждом обновлении dsh (следы миграций видны в их current-state).

---

## 2. Что уже известно из ресерча #22

Полное исследование: [deepseek-harness-comparison.md](../coding-agents/deepseek-harness-comparison.md) (+ дельта 2026-12-21 в конце документа); строка #22 [сводной таблицы](../../research/coding-agents-summary.md). Повторный полный ресерч не нужен — для штурма достаточно этого:

| Что | Вердикт #22 | Значение для платформы |
|---|---|---|
| Общая оценка CLI | ⚠️ Частично (7/10, 26/30) | как сабагент не заменяет omp/Pi; **но мы оцениваем не сабагента, а платформу** — критерии другие |
| SDK (TS + Python) | ✅ Подходит (9/10) | лучшая программная поверхность в выборке: JSON-RPC turns, cancellation, персистентные сессии, resume, подписки на события, `permissionMode` |
| AGENTS.md (К4) | ✅ эталон | наши AGENTS.md подхватываются нативно (бюджет 65 536 байт, +CLAUDE.md, +.local) |
| `.agents/skills/` (К5) | ✅ | наш каталог скиллов подключается как rank 200/500 или `customSkillDirs` — нулевая конверсия |
| Роль/системный промпт (К1/К2) | ⚠️ | механика есть (`PromptSection` с `complete: true`, persona, `DSH_SYSTEM_PROMPT` в SDK, patch-слой), но «ролей как продукта» нет — наши 10 ролей внедряются вручную-детерминированно |
| Headless CLI (К6) | ⚠️ | печатает только финальный текст; **JSONL-событий в stdout нет** — наш контракт `watch-subagent.sh` не выполняется; события берутся из журнала сессии/SDK/Session API |
| Токены/стоимость (К7) | ⚠️ | токен-метр есть, расчёта $ нет |
| Preview | главный риск | 50 prerelease, 0 стабильных; watch-list: пересмотр после первого стабильного релиза |

---

## 3. Наша экосистема сегодня

**Стек:** PHP 8.4 / Symfony 8.0, DDD/Clean Architecture ([architecture.md](../../guide/architecture.md)): 6 модулей — AgentRole, AgentRunner, ChainDefinition, ChainExecution, DynamicLoop, GitIdentity. Точка входа — CLI (Symfony Console): `agent:orchestrate`, `agent:run`, `agent:runners`, `agent:role-skills`, `agent:token`, `agent:init`.

**Runner:** pi (`pi --mode json`, JSONL-контракт) с Codex-fallback, retry/circuit breaker. **dsh-раннера нет** — ресерч #22 завершился выводом «интегрировать через Python SDK», реализация не начиналась.

**Файловая экосистема (вместо UI):**

- Задачи: `todo/*.todo.md` с YAML front matter (type/value/complexity/priority/cost/участники/статусы/ветка/PR); папки `todo/`, `backlog/`, `done/` (193), `cancelled/` (1); 4 активных эпика; CLI `todo-md` (validate/review/done) — правила в [todo/AGENTS.md](../../../todo/AGENTS.md).
- Роли: 10 файлов `docs/agents/roles/team/*.ru.md`, вход через скилл `become-role`.
- Скиллы: 12 каталогов `docs/agents/skills/` (brainstorm, run-subagent, task-definition, retrospective и др.).
- Цепочки: `config/chains.yaml` — command_profiles (GLM/DeepSeek/Mimo), секции roles + 5 цепочек: `implement`, `task-implement`, `analyze`, `hotfix`, `brainstorm` (dynamic: фасилитатор team_lead_alex, участники, `max_rounds: 20`, `max_time: 3600`, quality gates, бюджеты).
- Журналы: `var/log/audit.jsonl` (события `step_result`/`chain_result`: токены, длительность, статус; `cost: 0` — подписочные планы) + пер-сессионные `var/sessions/<chain>/<ts>/`; репорты агентов `docs/agents/reports/<роль>/`; ретроспективы — скиллом.
- Взаимодействие владельца: чат-агент + CLI + git (апрув PR вручную через `gh`; merge — только явным словом).

**Сильные стороны** (что платформа должна сохранить):

- формализованная ролевая модель и конвенции как источник истины; задачи — контракт с трассировкой epic→task;
- файловый формат задач — версионируемый git'ом, машиночитаемый интеграционный контракт (готовая «БД» для доски);
- метрики уже собираются (audit.jsonl: токены/время/статусы) — есть данные для дашборда;
- надёжность движка: retry, fallback, circuit breaker, бюджеты, quality gates.

**Слабые стороны** (боль, которую мог бы закрыть UI/доска):

- **доски нет**: статусы задач — правки front matter; обзор состояния — `ls` + grep, владельцу неудобно;
- **нет живого наблюдения** сессий/шагов — чтение JSONL-логов руками;
- approval-процесс — только чат и CLI, нет кнопок approve/deny для критичных действий;
- **нет агрегации метрик** — audit.jsonl пишется, но не визуализируется; ретроспективы собираются вручную;
- вмешательство в живую сессию ограничено (watch-subagent kill/stall — только аварийные сценарии).

Калибровка масштаба сессий: полная brainstorm-сессия 2026-04-18 — 29 шагов, ≈654k input + ≈140k output токенов, ≈52,5 минуты (audit.jsonl). Доска с живым прогрессом по таким сессиям — не роскошь, а способ видеть, куда уходят часы и токены.

---

## 4. Переносимость паттерна dsh-trading на разработку

| Элемент | В dsh-trading | Переносимо? | Почему |
|---|---|---|---|
| **Ролевая multi-agent команда** | master + 3 delegate-пресета + трое специалистов; persona pinning; делегаты — только анализ, исполнение у master | ✅ концепт, у нас уже есть | Наши 10 ролей `docs/agents/roles/team/` — то же самое, но оркестрация у нас PHP-движком через CLI-раннер, а в dsh — субагент-провайдерами + AgentTeam. Перенос ролей в dsh требует механики К1/К2 (persona/`DSH_SYSTEM_PROMPT`) — работает, но без «продукта ролей» |
| **Плейбуки/чек-листы как skills** | 16 каталогов `.agents/skills/`, формат `SKILL.md` | ✅ 1-в-1 | Тот же стандарт; наши скиллы подключаются к dsh без конверсии (К5 ✅) |
| **Approval gate** | dual-track: dry-run по умолчанию + интерактивное одобрение + Ed25519-грант; headless fail-closed; агент не видит ключ подписи | ⚠️ модель переносима, механика другая | У нас гейт — git/PR-центричный: апрув владельца + `gh pr merge` вручную. Кнопка approve в UI = обёртка над существующим процессом. Ed25519-плоскость для merge/push избыточна (нет денежных рисков), но fail-closed-принцип «агент не может сам себя авторизовать» напрямую ложится на наши правила запрета `gh pr merge` |
| **Append-only журнал** | dual-track trading journals (агент/человек), аудируемый | ✅ уже есть | Наш `audit.jsonl` + agent-reports; UI добавляет отображение, не источник |
| **Доска/панели** | центральная сцена + кокпит: Scheduled Tasks, Holdings, News, Calendar, Files | ⚠️ частично | Домен другой: holdings/quotes/новости не переносятся. Переносятся Scheduled Tasks (→ очередь/расписание цепочек), watchlist (→ список задач), Performance & Usage dsh (→ живые токены/спенд) |
| **Коннекторы** | 23 маркет-коннектора, hot-swap data plane | ❌ реализация, ✅ паттерн | Маркет-коннекторы неприменимы. Паттерн hot-swap = наш provider fallback/command_profiles (уже есть) |
| **Web UI как продукт** | `@dshtrading/gui` поверх `dsh web` + отдельная сцена | ✅ это и есть ядро идеи | Прецедент доказан: прикладная платформа = plugin-bundle с UI поверх dsh, без форка dsh |
| **Plugin-архитектура (Cordis)** | ~60 npm-пакетов `@dshtrading/*`, insert-only bundle patches | ✅ механизм, с оговоркой | «Everything is a Plugin» — путь строить платформу без форка. Оговорка: пакеты пиннуют версию dsh (baseline 0.2.3-alpha.3) — обновления требуют миграций |
| **Desktop-клиент** | Electron + Go/WebView, бандл Node/pnpm/DSH-хост, updater | ⚠️ не MVP | Для одного владельца-пользователя desktop — оверинжиниринг; изоляция `~/.dsh-trading` от `~/.dsh` — полезный паттерн профилей |
| **Приватный сателлит-репо** | авто-торговля вынесена в приватный `dsh-trading-bot`, публичное репо — швы | ✅ паттерн | Полезен при разделении «платформа / инфраструктура»; для приватного проекта — опционально |
| **Дисциплина гейтов** | 17 гейтов `pnpm gates:all`, coverage-грейдер, repo-boundary | ✅ аналог есть | У нас `make check` + PHPUnit/Psalm/Deptrac/validate-language; масштаб поддержки виден по dsh-trading |

**Вывод по таблице:** переносится не код (и нельзя — PolyForm NC), а **архитектурный паттерн**: прикладная платформа = Cordis-плагины поверх dsh (base/gui/api-пакеты) + ролевая команда + скиллы + fail-closed approval + append-only журналы + профили с изолированным домом. Доменная часть (рынки, ордера, котировки) не переносится — наш домен: задачи, цепочки, роли, метрики.

---

## 5. Поверхности dsh, пригодные для control plane / UI

| Поверхность | Что даёт | Зрелость |
|---|---|---|
| **Web UI** (`dsh web`) | сессии, approvals, presets, plugin manager, Performance & Usage (живые токены/спенд), фоновые jobs с панелью, scheduled tasks | shipped, но версии 0.x |
| **Session API подписок** | чтение снапшотов и непрерывная подписка на журнал событий/состояние сессий — данные для доски и метрик | 0.2.2-alpha.2 |
| **JSON-RPC SDK (TS + Python)** | программный control plane: turns API, resume, cancellation, `permissionMode`; Python SDK с bundled runtime | 0.3.0rc2, ресерч #22: ✅ 9/10 |
| **Cordis-плагины** | свои тулы, скиллы, провайдеры, GUI-панели без форка dsh (прецедент `@dshtrading/*`) | архитектурный фундамент dsh |
| **ACP-сервер** (stdio) | интероп-транспорт для внешних клиентов | automation-only, вне shipped-профилей |
| **Headless CLI** | one-shot воркер, plain-text stdout (JSONL нет — события не для stdout) | shipped |

Варианты посадки нашего домена: (1) доска как GUI-плагин в Web UI dsh; (2) отдельное web-приложение поверх Session API/SDK; (3) наш PHP-движок остаётся оркестратором, dsh — интерфейс и/или раннер. Выбор — предмет штурма.

---

## 6. Риски (сведённый список для спора)

1. **Developer preview dsh:** 50 prerelease, 0 стабильных релизов, ломающие изменения в каждом поколении (0.2→0.3 миграции продолжаются). Пиннинг версии (как у dsh-trading) обязателен, обновления — миграционные проекты.
2. **Второй рантайм TS+PHP:** платформа на dsh — это TypeScript/Node 24/26/pnpm в дополнение к PHP-движку. Либо дублирование оркестрации в двух рантаймах, либо перенос домена в TS (потеря PHP-тестов/конвенций), либо тонкий мост (PHP-движок → dsh как UI/раннер).
3. **Нестабильный контракт control plane:** Session API — alpha, SDK — 0.x; UI, построенный на них, ломается вместе с ними.
4. **Конкуренция с вендором:** dsh сам развивает Web UI, фоновые jobs, scheduled tasks, Session API, Super-agent-направление (прототип ≈25,6k★, экосистема портов). Есть реальный шанс, что часть нашего домена вендор закроет нативно — строить стоит то, что вендор вряд ли сделает (task-board для агентной разработки с нашими конвенциями).
5. **Стоимость:** платформа — не задача, а эпик (UI + мост + поддержка при каждом обновлении dsh). Текущая калибровка: одна brainstorm-сессия ≈650k input токенов ≈ 52 мин; dsh-trading как индикатор полной стоимости паттерна: 17 CI-гейтов, 3 OS, десктоп-сборки, updater.
6. **Лицензия референса:** PolyForm NC 1.0.0 у dsh-trading — код не копируется ни при каком раскладе (плюс наш проект потенциально публичный); референс — только для чтения паттерна.
7. **Секреты и безопасность:** BYOK-ключи в Web UI (loopback); approval-модель для опасных действий (merge/push/деньги) должна остаться fail-closed — UI не должен стать способом обойти запрет `gh pr merge` без явного слова владельца.

---

## 7. Открытые вопросы для brainstorm

1. **Архитектура интеграции (ключевой вопрос).** Какой вариант посадки: (a) dsh — интерфейс/раннер над нашим PHP-движком (мост через Python SDK — ресерч #22 рекомендовал именно его), (b) перенос оркестрации в dsh (AgentTeam, Cordis-плагины, потеря PHP-стека), (c) сосуществование двух оркестраторов над общим файловым контрактом `todo/*.todo.md`? Что является control-plane-контрактом: файлы markdown (git), Session API или JSON-RPC SDK?
2. **MVP и стоимость.** Что входит в минимальную первую итерацию — доска задач (kanban из `todo/`), живой мониторинг сессий, кнопки approve, агрегация метрик из audit.jsonl? Оценка в эпиках/неделях и окупаемость для одного владельца-пользователя: какая боль сегодня количественно измерима (сколько раз в неделю владелец просит «покажи статус»/«что там по токенам»)?
3. **Preview-риск и стратегия обновлений.** Пиннинг какой версии dsh; процесс миграций при каждом обновлении; критерий выхода из ставки — первый стабильный (не-prerelease) релиз dsh (watch-list ресерча #22) или что-то другое? Имеет ли смысл ждать?
4. **Второй рантайм.** Принимаем ли TS/Cordis как постоянный второй стек команды (кто его будет поддерживать — Левша/Тони пишут на PHP), или ограничиваемся тонким мостом, чтобы TS-поверхность была заменяемой?
5. **Альтернатива (б): UI над PHP без dsh.** Сколько ценности доски достижимо тонким web-слоем (read-only дашборд из `todo/` + audit.jsonl) силами нашего стека за 20% усилий? Закрывает ли это боль владельца без dsh вообще — и тогда зачем dsh?
6. **Альтернатива (в): не строить.** Что конкретно теряем; при каких условиях пересматривать (выход dsh из preview; рост команды >1 владельца; нативный plugin-маркетплейс dsh)?
7. **Конкуренция с вендором.** Какие элементы нашего домена dsh закроет нативно в горизонте 2–3 релизов (task board? scheduled chains? метрики?) и что строить только там, где вендор не пойдёт (наши конвенции, todo-md-контракт, PR-гейты)?
8. **Роли и оркестрация.** Кто ведёт команду агентов в целевой картине: наш PHP-движок запускает dsh-сессий как сабагентов (через SDK, с persona из наших 10 ролей) — или dsh AgentTeam становится оркестратором, а наш движок уходит? Совместим ли наш `become-role`-контракт с механикой К1/К2 dsh без потерь?
9. **Approval gate и безопасность.** Что переносим из fail-closed-модели dsh-trading (агент не авторизует сам себя; headless fail-closed; dry-run по умолчанию) на операции merge/push/запуск дорогих цепочек? Может ли кнопка approve в UI считаться «явным словом владельца» по нашим правилам?
10. **Метрики доски.** Что показываем (токены, $-оценка, длительность, pass/fail гейтов, статус задач/эпиков) и из какого источника: наш `audit.jsonl`, Session API dsh или оба? Считаем ли $ (у dsh расчёта нет — ресерч #22 К7)?

---

## 8. Источники

**Внешние (проверены живыми запросами 2026-12-21 ~11:40–11:47 UTC):**

- [deepseek-ai/deepseek-harness](https://github.com/deepseek-ai/deepseek-harness) — репозиторий, [Releases](https://github.com/deepseek-ai/deepseek-harness/releases), [README](https://github.com/deepseek-ai/deepseek-harness/blob/master/README.md)
- [zhu1090093659/dsh-trading](https://github.com/zhu1090093659/dsh-trading) — [README](https://github.com/zhu1090093659/dsh-trading/blob/main/README.md), [docs/current-state.md](https://github.com/zhu1090093659/dsh-trading/blob/main/docs/current-state.md), [LICENSE](https://github.com/zhu1090093659/dsh-trading/blob/main/LICENSE), [`.agents/skills`](https://github.com/zhu1090093659/dsh-trading/tree/main/.agents/skills)
- [npm @deepseek-ai/dsh](https://www.npmjs.com/package/@deepseek-ai/dsh), [PyPI deepseek-harness-sdk](https://pypi.org/project/deepseek-harness-sdk/), [npm @dshtrading/base](https://www.npmjs.com/package/@dshtrading/base)
- [deepseek-ai/dsh-superagent-prototype](https://github.com/deepseek-ai/dsh-superagent-prototype) — курс вендора на Super-agent
- GitHub REST API `/repos`, `/releases`, `/tags`, `/contents` — метрики и структура

**Внутренние:**

- [deepseek-harness-comparison.md](../coding-agents/deepseek-harness-comparison.md) — ресерч #22 с дельтой 2026-12-21; строка #22 [coding-agents-summary.md](../coding-agents-summary.md)
- [Дельта-отчёт X-поста](../../agents/reports/system-analyst/2026-12-21_14-19_dsh-x-post-super-agent-article-delta.md) — фиксация статьи и продуктовой дельты
- [TASK-research-dsh-dev-platform](../../../todo/done/TASK-research-dsh-dev-platform.todo.md) — постановка задачи и тема штурма
- [architecture.md](../../guide/architecture.md), [AGENTS.md](../../../AGENTS.md), `config/chains.yaml`, [todo/AGENTS.md](../../../todo/AGENTS.md) — наша экосистема
- `var/log/audit.jsonl` — метрики сессий (пример brainstorm 2026-04-18)

> Примечание о секретах: внешние запросы выполнялись с учётом правил доступа из `.env.local` (HTTPS-прокси при необходимости); значения секретов в документ не попали.
