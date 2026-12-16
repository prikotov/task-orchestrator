# Исследование: Paseo — многоповерхностная (multi-surface) ADE со слоем событийной автоматизации над внешними агентами

> **Проект:** [github.com/getpaseo/paseo](https://github.com/getpaseo/paseo), [paseo.sh](https://paseo.sh/)
> **Дата анализа:** 2026-12-15 (дата обращения к источникам; окно анализа 17:33–17:45 UTC)
> **Язык:** TypeScript (Node.js daemon + Expo-клиент + Electron-оболочка)
> **Лицензия:** Apache-2.0 (верифицировано по тексту LICENSE; GitHub API отдаёт `NOASSERTION` — см. раздел 3)
> **Версия:** релиз `v0.21.3` (2026-12-13, заявленный в задаче snapshot); в ходе анализа вышел `v0.21.4` (2026-12-14)
> **Snapshot (снимок):** ветка `main`, фиксация (commit) [`9b3fbfe577679e34e991d52f9f05fba40e21ebb4`](https://github.com/getpaseo/paseo/tree/9b3fbfe577679e34e991d52f9f05fba40e21ebb4) от 2026-12-15 15:42 UTC — HEAD на момент анализа (17:33–17:45 UTC); подтверждение привязки — §16 «Источники»
> **Аналитик:** Аналитик (Шерлок)

---

## 1. Резюме

**Paseo** — локальная `agentic development environment` (среда агентной разработки, ADE): клиент-серверная система, где daemon (фоновый сервер на Node.js) на машине разработчика управляет процессами внешних coding-агентов (агентов программирования), а клиенты — desktop (Electron, macOS/Windows/Linux), mobile (Expo, iOS/Android с полной паритетностью), web (самохостинг с того же HTTP-сервера) и CLI — подключаются к нему по одному WebSocket-протоколу. Собственного цикла `LLM → tool call → observation` у Paseo нет: рассуждение и правки кода выполняют внешние агенты (Claude Code через Agent SDK, Codex через AppServer, Copilot/OpenCode/Pi/Antigravity/Muse Code и ~37 агентов ACP-каталога), а Paseo владеет их жизненным циклом, таймлайнами, рабочими пространствами и деревьями Git.

Предварительная гипотеза «ручная control surface или автоматизация?» разрешается так: **Paseo — оба варианта сразу, в трёх раздельных слоях**. Слой 1 — ручная работа с нескольких поверхностей (параллельные агенты в workspaces/worktrees, split-панели, subagent track). Слой 2 — агентная (LLM-управляемая) оркестрация: daemon внедряет агентам нейтральный к транспорту каталог инструментов (создание агентов, промпты другим агентам с режимами `queue`/`steer`/`interrupt`, workspaces, расписания, наблюдение за PR) через MCP либо нативные определения инструментов; рецепты делегирования вынесены в устанавливаемые orchestration skills (`/paseo-handoff`, `/paseo-committee`, `/paseo-advisor`). Слой 3 — детерминированная автоматизация: cron-schedules (новый агент на каждый запуск), heartbeats (периодический промпт в тот же агент), PR/MR-watches (события forge будят агента), Hub (события GitHub/Linear/Slack/Discord/webhooks → YAML-триггеры → агенты на ваших машинах) и пакет `@getpaseo/workflows` — устойчивая (durable) машина состояний процессов с DSL/YAML/IR и шагами `agent`/`integration`/`gate`/`sleep`/`wait_workflow`.

**Вердикт для task-orchestrator:**

- 🔴 **не использовать как зависимость**: иной стек (TypeScript/Node), другой класс продукта (интерактивная ADE с daemon, а не chain-движок), нет chain-level retry/backoff/CB (повторов с задержкой и предохранителя отказов уровня цепочки), quality gates (shell-проверок качества), бюджетного контроля и `fix_iterations`;
- 🟡 **заимствовать паттерны**: журнал создания с idempotency keys (ключами идемпотентности) и receipts (доказательствами) с исходом «неизвестно» вместо слепого повтора; разделение schedule/heartbeat/watch как три независимых автомата продолжения работы; YAML→IR→устойчивый процесс с gate-шагами; владение worktree и чтение конфигурации из закоммиченной базовой ветки; replica-синхронизация монотонными последовательностями; семантическая модель разрешений (additive allows без deny-приоритета); режимы продолжения `conversation`/`key`/`new`;
- 🟢 **допустим как опциональная ручная/автоматизационная среда рядом с проектом**: локален, без телеметрии, Apache-2.0, самохостируемый релей и Hub.

## 2. Проверка гипотез задачи

| # | Гипотеза постановки | Результат | Доказательство |
|---|---|---|---|
| Г1 | Лицензия: GitHub `NOASSERTION` при заявлении сайта «open source» — вероятно, кастомная/source-available | **Опровергнута** — открытое ПО подтверждено: LICENSE содержит полный текст Apache-2.0 с короткой преамбулой; `NOASSERTION` — артефакт детектора лицензий, не споткнувшегося о преамбулу | Раздел 3 |
| Г2 | Модель оркестрации: ручная control surface или автоматизация? | **Уточнена** — трёхслойная модель: ручная поверхность + LLM-управляемая агентная оркестрация через каталог инструментов + детерминированная автоматизация (schedules/heartbeats/watches/Hub/workflows). Deterministic chain engine (движок детерминированных цепочек) с retry/CB/gates/budget отсутствует | Раздел 5 |
| Г3 | Remote-модель: встроенный E2EE-релей, что через него ходит | **Подтверждена с деталями** — исходящее соединение daemon → релей, нулевое знание (zero-knowledge), Noise `NK` с защитой от повтора по умолчанию; production-релей — отдельный Elixir-сервис, самохостируемый; Hub идёт по отдельному исходящему соединению, минуя релей | Раздел 6 |
| Г4 | Schedules / Release Radar: реальная автоматизация или маркетинг | **Уточнена** — schedules (cron, часовой пояс, run-once, логи) и heartbeats реальны и зрелы; PR/MR-watches реальны (v0.17.1, 2026-11-21); «Release Radar» — подпись в маркетинговом макете главной страницы: отдельной страницы документации и записи в CHANGELOG нет | Раздел 7 |
| Г5 | Потребление артефактов агентов (skills/AGENTS.md) | **Уточнена** — Paseo не управляет `AGENTS.md`/`CLAUDE.md` пользователя (их читают сами обёрнутые CLI); Paseo — producer (производитель) собственных orchestration skills в формате `SKILL.md` и допускает инструкции плагинов; точечные файлы (`.env`, dotfiles) копируются в worktree через `.worktreeinclude`; desktop явно «не управляет навыками агента» | Раздел 10 |

## 3. Лицензия: верификация по тексту LICENSE

Постановка задачи зафиксировала риск: GitHub API отдаёт `license.spdx_id = NOASSERTION` («Other») при заявлении сайта «open source». Верификация по тексту LICENSE (sha `2f590314…`, 11 708 байт, ветка `main`, 2026-12-15) даёт однозначный ответ.

**Текст LICENSE** начинается с блока:

```text
Copyright (c) 2025-present Mohamed Boudra

Portions of this software are licensed as follows:

* Third-party components incorporated into Paseo remain licensed under
  the licenses provided by their respective copyright holders.
* Except for those third-party components, Paseo is licensed under the
  Apache License, Version 2.0, reproduced below.
```

далее следует **полный стандартный текст Apache License 2.0** без модификаций (все 9 разделов, приложение). Дополнительных ограничений, полей «Commons Clause», термино-надстроек, требований брендинга или ограничений коммерческого использования в тексте нет. В корне репозитория файла `NOTICE` нет.

**Кросс-проверка:** README («Paseo is open source», секция License — «Apache-2.0»), страница «Why Paseo?» («Paseo is open source under Apache-2.0, with no telemetry, tracking, or required Paseo account»), `package.json` пакета `@getpaseo/workflows` (`"license": "Apache-2.0"`), LICENSE отдельных пакетов (например, `packages/workflows/LICENSE`).

**Вывод:**

1. **Заявление сайта «open source» истинно**: код распространяется под Apache-2.0 — одобренный OSI (Open Source Initiative) лицензией с патентной оговоркой (раздел 3) и правом создания производных работ (раздел 4).
2. **`NOASSERTION` — технический артефакт**: детектор лицензий GitHub (licensee) сопоставляет файлы, начинающиеся со стандартного текста; короткая преамбула о третьих компонентах (стандартная для проектов с вендоренными зависимостями) мешает точному сопоставлению, поэтому GitHub помечает лицензию как «Other».
3. **Риск по лицензии для заимствования паттернов — нулевой**; гипотетическая зависимость также была бы лицензионно совместима (Apache-2.0), хотя и неактуальна по стеку (см. вердикт).
4. Копирайт — физическое лицо (Mohamed Boudra, независимый проект «built by one person», спонсорство GitHub Sponsors): это риск автобуса поддержки (bus factor), а не лицензионный риск.

## 4. Архитектура и поток управления

```mermaid
flowchart LR
    U[Пользователь или автоматизация]
    D[Desktop Electron]
    M[Mobile Expo iOS/Android]
    W[Web самохостинг]
    C[CLI paseo]
    DAEMON[Daemon Node.js: HTTP + WebSocket + SQLite]
    RELAY[Релей E2EE, Elixir, опционально]
    HUB[Hub: hub.paseo.sh или self-hosted, опционально]
    EV[События: GitHub / Linear / Slack / Discord / Webhooks / Cron]
    TC[Каталог инструментов Paseo, MCP или нативный]
    P[Provider-адаптеры: Claude SDK / Codex AppServer / ACP / Pi RPC]
    A[Внешние coding-агенты]
    G[Git: проекты, workspaces, worktrees]

    U --> D
    U --> M
    U --> W
    U --> C
    D <--> DAEMON
    M <-.->|E2EE Noise NK| RELAY
    RELAY <-.-> DAEMON
    W <--> DAEMON
    C <--> DAEMON
    EV --> HUB
    HUB <-->|исходящее WS, hub.execute| DAEMON
    DAEMON <--> TC
    TC --> P
    P <--> A
    A <--> G
    DAEMON <--> G
```

Ключевые свойства архитектуры:

- **Локальность первична (local-first):** «Your code never leaves your machine». Daemon по умолчанию слушает `127.0.0.1:6767`; PTY терминалов живут в отдельном worker-процессе, переживающем рестарт daemon.
- **Один протокол на все поверхности:** `packages/protocol` — источник истины WebSocket-схем; схемы append-only (только добавление полей), возможности (capabilities) принадлежат физическому сокету, обратная совместимость через гейтинг новых enum-значений. Это зрелая дисциплина контрактов — редкая для трека.
- **Многохостовость:** daemon может регистрировать другие daemon'ы как connected hosts; инструменты принимают `serverId`, оркестрация охватывает несколько машин (skill `/paseo` учит агентов вызовам с `serverId`).
- **Monorepo:** `packages/server` (daemon), `app` (Expo mobile/web), `cli`, `desktop`, `relay` (транспорт и шифрование), `client` (SDK-фасад `@getpaseo/client`), `protocol`, `workflows` (DSL/IR/YAML-компилятор), `website`, `plugin`, `highlight`.

## 5. Модель оркестрации: три слоя

### 5.1. Слой 1 — ручная работа с нескольких поверхностей

Workspace (рабочее пространство) — стабильный контейнер задачи: рабочая директория + сессии (агенты, терминалы, браузер, диффы) как табы. Изоляция: локальная директория / новое worktree (создаёт ветку) / существующее worktree. Пользователь запускает параллельных агентов, наблюдает диффы, терминалы и встроенный браузер; статус workspace — агрегат состояний агентов per `workspaceId` (владение никогда не выводится из `cwd`). Полная паритетность mobile-клиента декларируется и подтверждается архитектурой: тот же протокол, тот же daemon.

### 5.2. Слой 2 — агентная оркестрация (мозг = LLM-агент)

Daemon внедряет агентам **каталог инструментов, нейтральный к транспорту** (`server/agent/tools/`): поставщикам с нативной поддержкой инструментов каталог передаётся напрямую (`supportsNativePaseoTools`), остальным — через встроенный MCP-сервер. Каталог покрывает: `create_agent` (в т.ч. `detached`, подписки), `send_agent_prompt` (режимы доставки: по умолчанию сообщение ждёт конца хода; `steer` — вливается в текущий ход; `interrupt` — прерывает), `list_agents`, создание/архивацию workspaces с worktree-изоляцией, управление schedules/heartbeats, PR-watches, инструменты браузера и файлов.

Оркестрационные решения принимает LLM: агент читает **agent profiles** (профили: поставщик+модель+режим+заметки «When to use») и выбирает исполнителя; рецепты делегирования вынесены в устанавливаемые skills (`npx skills add getpaseo/paseo`): `/paseo-handoff` (передача задачи с брифингом), `/paseo-committee` (два независимых анализа разных поставщиков), `/paseo-advisor` (второе мнение без делегирования). Субагенты появляются в **Subagents track** родителя; два вида: managed Paseo-субагенты (полноценные агенты с диалогом) и provider-native субагенты (протокол задач Claude Code, `child_session` OMP — read-only таймлайн). Каскадная архивация родителя убирает флот субагентов; detach (отсоединение) переводит субагента в самостоятельный корневой агент.

Граница с task-orchestrator: это наша модель «агент оркестирует через инструменты» (`task-via-subagents`), но без детерминированной машины цепочек: последовательность вызовов инструментов выбирает модель, а не YAML.

### 5.3. Слой 3 — детерминированная автоматизация

| Механизм | Что делает | Триггер | Продолжение |
|---|---|---|---|
| **Schedules** | Новый агент на каждый запуск: промпт + репо + настройки агента | cron (канонический формат, пресеты `5m`/`1h` компилируются в cron, часовой пояс) | Каждый запуск — fresh agent; workspace с опцией `archiveOnFinish` (по умолчанию true) |
| **Heartbeats** | Периодический промпт в **тот же** агент, разговор продолжается | cron | Тот же conversation; лёгкий: создать/удалить через MCP |
| **PR/MR watches** | Агент наблюдает change request: новые checks/reviews/comments | События forge (GitHub/GitLab) | Будят агента; статус **Waiting** (v0.21.0) отличает «ждёт внешнее событие» от «закончил» |
| **Hub triggers** | Событие → YAML-триггер → агент на целевом daemon | `github.*`, `linear.*`, `slack.mention`, `discord.mention`, `schedule.tick`, `webhook.received`, `manual.run` | `continuation`: `conversation` (тот же агент по треду/issue), `key` (по выражению), `new`; `max_runtime`/`idle_timeout`; контракт `reply`/`finish_execution` с `executionId` |
| **Workflows (пакет)** | Устойчивая машина состояний: DSL (TypeScript) + YAML → IR; шаги `agent`, `integration`, `wait_workflow`, `gate`, `sleep`; переходы, терминальные статусы, выражения `outcome()`/`attempts()` | Используется Hub-автоматизацией | Subject-keyed (ключ по субъекту) durability; `timeoutMs`/`startupTimeoutMs`/`idleTimeoutMs` на шагах; gate = выбор человека |

**Вывод по оси «модель оркестрации»:** Paseo не chain engine. Детерминированная часть (schedules/watches/Hub/workflows) — это **событийные продолжения** («когда X — промптни агента Y») и устойчивые процессы с gates, а не цепочки шагов с quality gates, бюджетом, `fix_iterations` и circuit breaker. Workflows-DSL ближе всего к нашей нише, но: шаг `agent` = один промпт агенту (без повторов уровня цепочки), retry выражается вручную через циклы переходов по `outcome()`, shell-проверок качества нет.

## 6. Remote-модель: E2EE-релей и Hub

**Релей** — опциональный мост для доступа к daemon за файрволом:

- Daemon открывает **исходящее** соединение к релею; клиент встречает его там. Открытые порты не нужны.
- **Нулевое знание:** релей видит только IP, тайминги, размеры сообщений, session IDs и открытые handshake-фреймы (публичные ключи). Содержимое и код не читает.
- **Криптография (docs/relay-endpoint-security.md, `packages/relay`):** два режима. `protected` (по умолчанию с v0.19.0, `daemon.relay.requireProtectedSecurity=true`): `Noise_NK_25519_ChaChaPoly_SHA256`, счётчики записей, свежая ephemeral-ключевая пара daemon на сессию → защита от повтора (replay) зафиксированных transcript'ов; отказ от legacy-клиентов с кодом `1008`. `legacy`: X25519 + NaCl `box`, случайные nonce, **без защиты от повтора** — допустим только явным `requireProtectedSecurity=false` (задокументированная известная уязвимость этого режима). Клиент закрепляет (pins) `minimumSecurityMode: protected` за идентичностью daemon после первого защищённого рукопожатия.
- **Сопряжение (pairing):** QR-ссылка несёт публичный ключ daemon в URL-фрагменте (`#offer=…`) — фрагмент не отправляется веб-серверу; изменение идентичности хоста вызывает предупреждение с отпечатками ключей.
- **Production-релей** — отдельный репозиторий `getpaseo/paseo-relay` (Elixir, распределённый); Cloudflare-реализация в монорепо помечена legacy. Самохостинг поддержан (`useTls`).
- Опциональный пароль daemon (bcrypt) передаётся только внутри зашифрованного канала; владелец-эндпоинт локального управления — Unix-сокет `0600`/named pipe.

**Hub** — отдельная услуга автоматизации **поверх** daemon'ов, соединение daemon → Hub исходящее и **не через релей**. Явный opt-in (`paseo hub connect` + enrollment token); разрешение `hub.execute` даёт Hub право создавать/продолжать агентов, но не управлять daemon'ом/терминалами/кредами; revocable (отзываемо) `paseo hub permissions revoke`. Самохостинг: `npx @getpaseo/hub` + embedded DB → PostgreSQL.

**Применимость к task-orchestrator:** сама потребность (управление долгоживущими фон-агентами с телефона/чужой машины) — вне текущего контура проекта (CLI-оркестратор), но паттерн «исходящий E2EE-канал + нулевое знание + pairing как якорь доверия + закрепление минимального режима безопасности» — эталонный референс, если у проекта появится удалённая управляющая поверхность. Это R&D-уровень, не текущая задача.

## 7. Schedules / Release Radar: проверка деклараций сайта

Главная страница в hero-макете перечисляет «Schedules» и «Release Radar». Сверка с CHANGELOG и документацией:

| Декларация | Статус | Доказательство |
|---|---|---|
| Schedules | **Реализовано, зрелое** | `paseo schedule create/ls/inspect/update/pause/resume/run-once/logs/delete`; файлы `$PASEO_HOME/schedules/`; выравнивание cron по часовому поясу (#1232), серия исправлений распределения слотов cron (#6532, #8607, #8611); хук «не перечитывать неизменённые файлы расписания на каждом тике» (#13287, v0.21.4) |
| Heartbeats | **Реализовано** | `paseo heartbeat create/update/delete`; MCP-создание; статус Waiting с счётчиком (v0.21.0, #12252/#12654/#12611); retired-навык `paseo-loop` выведен из обращения (#12475 — PR подтверждает вывод навыка) |
| PR/MR watches | **Реализовано** | v0.17.1 (2026-11-21, #10148/#10279/#10280): агент наблюдает checks/reviews/comments change request и получает уведомления; буферизация обновлений между рестартами (#12318); «Never reporting passing checks…» исправлено в v0.21.4 (#13321/#13322) |
| **Release Radar** | **Не подтверждено как отдельная функция** | Единственное вхождение строки «Release Radar» — подпись в hero-макете главной страницы; страницы документации нет, в CHANGELOG упоминаний нет. Реальный функциональный аналог — PR/MR watches + «Update providers in Paseo» (#9568). В строке сводной таблицы учитываем как маркетинговую поверхность, не как верифицированную возможность |

Паттерн для task-orchestrator: разделение «регулярный fresh run» (schedule), «продолжение того же разговора по кадансу» (heartbeat) и «пробуждение внешним событием» (watch) — три разных автомата с разными жизненными циклами, а не один универсальный cron. Для наших DynamicLoop: heartbeat ≈ периодическая итерация dynamic loop поверх той же сессии; schedule ≈ повторный запуск chain «с чистого листа»; watch ≈ событийное продолжение после внешнего события (например, CI/PR-статуса).

## 8. State management

- **Daemon-сторона:** записи агентов — атомарные JSON-файлы `$PASEO_HOME/agents/{cwd}/{agentId}.json` (Zod-валидация); таймлайны и очереди сообщений — SQLite `paseo.db`; реестры projects/workspaces — JSON (`workspaces.v2.json`); конфигурация, расписание, ключевые пары — отдельные файлы.
- **Таймлайн:** append-only последовательности с epoch'ами (каждый запуск — новая эпоха); live-стрим — для immediacy, авторитетный `fetch_agent_timeline` + постраничный догоняющий fetch (catch-up) — для корректности; дедупликация на клиенте по sequence-номерам.
- **Клиентская реплика (replica-cache):** независимые монотонные последовательности на тип сущности + общий daemon generation + ограниченные tombstone'ы; daemon хранит **только последнюю проекцию**, не журнал событий; курсор старого поколения → полный snapshot. Паттерн прямо применим к нашей границе «движок → будущий дашборд».
- **Журнал создания (creation journal, `server/creation/`):** идемпотентные ключи создания агента и workspace (раздельные пространства имён), кумулятивные milestone, «Resource reservations — это идентичности, не готовые записи»; **прерванный побочный эффект без доказательства возвращает исход «неизвестно» вместо повтора**; replay не пересылает промпт; receipts доставки сообщений — отдельно, с журналированием подтверждённой доставки. Это самый дисциплинированный подход к идемпотентности побочных эффектов во всём треке — сильнее, чем unchanged-prefix replay у bb (#36), потому что разделяет «операция» и «попытка» явно.
- **Персистентные хэндлы сессий** (`PersistenceHandle`): provider-специфичные хэндлы возобновления (Claude resume token, Codex thread ID, Pi session file); нативные файлы сессий поставщиков остаются каноническими для импорта истории.
- **Владение workspace/worktree:** `cwd` = точная директория исполнения, `worktreeRoot` = корень бэк-чек-аута; reconciliation обновляет изменяемые факты, но никогда не «переселяет» workspace и не меняет projectId/cwd/baseBranch; base-ветка закрепляется в git-метаданных чек-аута и зеркалится во все записи workspaces; восстановление worktree — из `mainRepoRoot` + относительный путь; **удаление только созданных Paseo worktrees после архивации последнего workspace**; `paseo.json` читается из **закоммиченной версии выбранной base-ветки** (незакоммиченные правки других веток не применяются) — элегантное решение проблемы конфигурации в parallel worktrees.

## 9. Error handling

- **Жизненный цикл агента:** `initializing → idle ⇄ running → error → closed` (`closed` = живая запись без runtime, возобновляемая); `requiresAttention` + `attentionReason: finished|error|permission` + mobile push — человеческая маршрутизация внимания.
- **Восстановление после рестарта:** opt-in `agents.resumeOnStartup` — best-effort: «нет recovery retry loop и нет гарантии exactly-once turn» (дословно в docs/agent-lifecycle.md); отключение поглощает pending intent. Честная декларация границ — редкость.
- **Сбор неактивных runtime:** час простоя + **provider-специфичные veto** (Claude roster фоновых задач, Codex pending requests, OpenCode исполнения/PTY, Pi стримы/компакции, OMP `isSettled`): коллектор не убьёт runtime с живой фоновой работой. Продуманная модель «базовое правило + veto поставщика».
- **Доставка промптов:** очередь с режимами `queue`/`steer`/`interrupt` — контролируемое вмешательство в работающий агент (аналог steer-механики pragmatic-orchestration #38, но протокольная, не файловая).
- **Автоматизация:** `max_runtime`/`idle_timeout` у Hub-триггеров; `timeoutMs`/`startupTimeoutMs`/`idleTimeoutMs` у шагов workflows; повторов уровня цепочки, backoff, circuit breaker, классификации ошибок, budget/`fix_iterations` **нет** — внутренние повторы принадлежат поставщикам, а «Waiting»-статус отличает ожидание события от ошибки.
- **Итог по оси:** уровень «управляемое внимание + устойчивые хэндлы + идемпотентный журнал создания», но без машинной устойчивости цепочки — существенно ниже нашей parity (retry+backoff+CB+gates+budget).

## 10. Потребление артефактов агентов (skills / AGENTS.md / dotfiles)

- **AGENTS.md/CLAUDE.md:** Paseo **не управляет** ими — обёрнутые CLI читают свои файлы инструкций сами, в cwd workspace. В монорепо самого Paseo есть собственные `AGENTS.md`/`CLAUDE.md` (инструкции для агентов, разрабатывающих Paseo) — это практика репозитория, не продукт.
- **Skills:** Paseo — **producer** устанавливаемых навыков: каталог `skills/` (`paseo`, `paseo-handoff`, `paseo-committee`, `paseo-advisor`, `paseo-help`, `paseo-plugin`) в формате `SKILL.md`, установка через `npx skills add getpaseo/paseo` или карточку настроек хоста («Tools & prompts → Paseo skills»), хост обновляет выбранные навыки на старте; `server/orchestration-skills/` — bundled каталог, выбор хоста, конвергенция и транзакции каталога навыков. Плагины могут добавлять агентам собственные инструкции (#9781). Навыки самих агентов остаются у агентов: desktop явно «не управляет навыками агента» (только legacy-миграция `skill-selection.json`).
- **Dotfiles/точечные файлы:** `.worktreeinclude` копирует gitignored-файлы (`.env`, локальные конфиги) из исходного чек-аута в новый worktree перед setup-хуками; подпись «Pinned skills / dotfiles» в hero-макете — маркетинговая проекция этого механизма + нативного потребления навыков обёрнутыми CLI.
- **Сравнение с аналогами:** по сравнению с qm (#32, org-governance общих навыков) и omnigent (#33, консюмер `.claude/skills`) Paseo скромнее как консюмер, но сильнее как producer + интегратор: его навыки учат агентов оркестрировать саму платформу.

## 11. Extensibility

- **Плагины:** выполняются на daemon и автоматически появляются во **всех** клиентах (тот же UI на desktop/web/iOS/Android); вклады: экраны/сайдбар/панели workspace/Command Center/slash-команды/composer pills/источники вложений/timeline items/темы; хуки жизненного цикла агента (конфигурация, ответы на permission-запросы, follow-up по завершению хода); **провайдеры как плагины** (новый агент как поставщик). Установка из реестра (`paseo plugin add owner/slug`), Git, локального пути; scorecards и история обновлений; approval-промпт перед первым запуском кода плагина. **Доверие:** плагин работает с доступом к машине daemon без песочницы — доверенный код, риск цепочки поставки (документировано самим проектом: «install only code you trust»).
- **Провайдеры:** `AgentClient`-интерфейс (`agent/agent-sdk-types.ts`); базовый класс `ACPAgentClient` (spawn, stdio, сессии, стриминг, permissions, discovery моделей); custom binary override; tool policy per-session (`AgentSessionConfig.toolPolicy`); систематическая документация готчей каждого поставщика (docs/providers.md — 758 строк).
- **SDK/CLI/MCP:** TypeScript SDK `@getpaseo/client` (`client.agents.create(...)`, `agent.waitForFinish()`); полный CLI-паритет операций; MCP-сервер для внешних клиентов (`/mcp`, токены, эфемерные туннели).
- **Workflows DSL** публикуется как пакет `@getpaseo/workflows` (DSL + IR + YAML-компилятор + тестовый харнес) — программируемая автоматизация как библиотека.

## 12. Безопасность и приватность

- Заявление «без телеметрии» согласуется с архитектурой: локальный daemon, без обязательного входа; нюанс — мобильные push-уведомления идут через Expo push (`push-tokens.json`): это пользовательская функция доставки, не телеметрия, но токен устройства покидает машину. Релей и Hub — опциональны и самохостируемы.
- Сильная транспортная/периметровая безопасность: Noise NK + replay-защита по умолчанию, pairing-якорь доверия, предупреждение о смене идентичности хоста, bcrypt-пароль, owner-эндпоинт `0600`, Host-header allowlist против DNS rebinding, sandbox для превью HTML (opaque origin + жёсткий CSP, задокументированный остаточный gap самонавигации), file API отказывает в доступе к секретам `$PASEO_HOME`, gate на setup-скрипты при чек-ауте change request из чужого репозитория.
- **Семантическая модель разрешений** (`docs/permissions.md`): `daemon.read/manage`, `tunnel.manage`, `access.manage`, `workspace.read/write/manage`, `automation.manage`, `hub.execute`; принципы «permissions are additive allows», «missing authority denies», «no deny precedence», «делегирующий может передать только то, чем владеет»; возможности принадлежат сокету. Это готовый референс для нашего будущего API-слоя.
- **Чего нет:** песочницы выполнения агентов/плагинов нет — агенты и плагины работают с правами пользователя daemon; провайдер-нативные ограничения (sandbox_mode Codex, sandbox Claude Code, permission OpenCode) передаются прозрачно. По шкале «8 продвинутых моделей безопасности» сводки Paseo не входит в числитель: периметр — сильный, исполнение — без изоляции.

## 13. Сравнение с аналогами трека

| Ось | Paseo #40 | Orca ADE #30 | qm #32 | omnigent #33 | Herdr #34 | bb #36 | T3 Code #37 |
|---|---|---|---|---|---|---|---|
| Ядро | Daemon-центричная ADE: desktop+mobile+web+CLI над внешними агентами | Electron+mobile ADE, ручной fan-out в worktrees | Multi-tenant платформа над harness'ами | Meta-harness + multi-device + песочницы | Терминальный runtime реальных PTY | Agentic IDE + опц. durable workflows | GUI-оркестратор, durable threads |
| Автоматизация | schedules+heartbeats+watches+Hub+workflows DSL | experimental dispatches/tasks | background crons/watches | policies, supervision | — | опц. Workflows plugin (off по умолчанию) | remote RPC |
| Remote | E2EE-релей (Noise NK, self-host) + Hub + полная паритетность mobile | mobile companion | Slack/web/admin | multi-device surfaces | SSH attach | web/mobile/CLI | RPC, mobile |
| Идемпотентность | creation journal + receipts + «unknown outcome» | — | durable sandbox, audit | — | ownership/панели | call ledger + prefix replay | command receipts |
| Extensibility | плагины (единый UI на всех клиентах + lifecycle hooks + провайдеры как плагины) + AgentClient/ACP (37 в каталоге) + TS SDK/CLI/MCP + orchestration skills + workflows DSL-пакет | BYO CLI-агентов + Orca Skills (SKILL.md) + MCP + computer-use | `Harness`-интерфейс + skill packs из git + sandbox-субстраты + плагины поверхностей (Slack/web/admin) | custom YAML-агенты + 12+ харнесов + policies (function/CEL) + OS-песочницы + MCP | 90-методный CLI/socket API + events + executable plugins + SKILL.md | public provider/plugin SDK + плагины server/app/host/CLI + SKILL.md | 6 harness-адаптеров + permission modes + multi-account |
| Лицензия | Apache-2.0 (+преамбула; GitHub `NOASSERTION`) | MIT | MIT | Apache-2.0 | Apache-2.0 | MIT | проприетарная |
| Chain-level resilience | нет | dispatch-level retry (experimental) | нет | микроуровень | нет | 2 retry + bounded backoff (Workflows) | capability checks |

**Позиция:** Paseo — **самый полный open-source продукт класса «ADE над внешними агентами»** в треке: единственный с полной паритетностью мобильного клиента, самохостируемым E2EE-релеем, событийным слоем автоматизации поверх собственных daemon'ов и plugin-системой с единым UI на всех устройствах. При этом именно в оси «детерминированная устойчивость цепочки» (наша ниша) он не даёт ничего, что мы уже не имеем: retry/backoff/CB/gates/budget отсутствуют и здесь.

## 14. Маппинг паттернов на модули task-orchestrator

| Паттерн Paseo | Модуль-получатель | Суть переноса | Приоритет |
|---|---|---|---|
| Creation journal: idempotency key ≠ attempt, receipts, «unknown outcome» вместо слепого повтора | `ChainExecution`, `AgentRunner` | Перед dispatch шага фиксировать намерение (operation key); повтор после сбоя возвращает durable-исход, а не повторяет побочный эффект; недоказанный исход = «неизвестно» → политика, а не авто-retry | 🟡 P2 |
| Schedule / heartbeat / watch как три автомата | `DynamicLoop`, планирование | heartbeat = продолжение сессии по кадансу (аналог итерации dynamic loop); schedule = fresh chain run; watch = событийное пробуждение (CI/PR-статус как условие продолжения) | 🟡 P2–P3 |
| YAML→IR→durable процесс с `gate`-шагами | `ChainDefinition`, quality gates | gate как человеко-выбор с фиксацией выбора в состоянии процесса — усиление наших approval-точек; выражения `outcome()`/`attempts()` для ручных циклов повторов | 🟡 P3 |
| Владение worktree + конфигурация из закоммиченной base-ветки | `GitIdentity`, работа с worktree | Удалять только созданные оркестратором worktrees; `worktreeinclude`-аналог; чтение chain-конфигурации из committed ref, а не рабочей копии | 🟡 P2 |
| Replica-синхронизация (seq + generation + tombstone, latest projection) | будущий дашборд/API | Если появится веб-поверхность состояния chain runs — брать эту модель, не event-log-репликацию | 🔵 R&D |
| Семантические разрешения (additive allows, no deny precedence) | будущий API/auth | Референс модели прав для CLI/API-слоя | 🔵 R&D |
| E2EE-релей (Noise NK, outbound, zero-knowledge, pinning) | remote-поверхность (если появится) | Эталонная конструкция удалённого доступа без открытых портов | 🔵 R&D |
| Continuation modes (`conversation`/`key`/`new`) | `DynamicLoop` | Явные политики «тот же диалог / группировка по ключу / fresh run» при повторных активациях | 🟡 P3 |
| Agent profiles с заметками «When to use» | `ChainDefinition` (roles/runners) | Декларативные подсказки маршрутизации «какую роль/модель для какой работы» | 🟢 уже близко |

**Не переносить:** LLM-центричную агентную оркестрацию как основной механизм (мы держим детерминированный YAML-контракт); плагины с правами daemon без изоляции; маркетинговые наименования без документированной реализации («Release Radar»).

## 15. Вердикт

**Классификация:** `multi-device ADE / control surface + event-driven automation layer over external coding agents` (многоповерхностная среда агентной разработки со слоем событийной автоматизации над внешними агентами). Не coding agent, не chain engine. Девятнадцатый уровень абстракции сводной таблицы; ближайшие аналоги — Orca ADE (#30), qm (#32), omnigent (#33), Herdr (#34), bb (#36), T3 Code (#37); по полноте продукта — новый максимум трека, по устойчивости цепочки — паритета с task-orchestrator нет.

- 🔴 **Не dependency:** другой стек и класс продукта; интерактивная ADE, а не embeddable-движок; нет chain-level retry/backoff/CB/quality gates/budget/`fix_iterations`; риск автобуса поддержки (bus factor): проект одного человека.
- 🟡 **Заимствовать паттерны:** идемпотентный журнал создания с receipts и исходом «неизвестно»; тройное разделение автоматизации (schedule/heartbeat/watch); gate-шаги и выражения `outcome()/attempts()` в durable-процессах; дисциплина владения worktree и чтение конфигурации из committed ref; replica-модель синхронизации; семантические разрешения; continuation-политики.
- 🟢 **Опциональная среда:** Apache-2.0 (верифицировано), без телеметрии, релей/Hub самохостируемы — может использоваться как ручная/автоматизационная оболочка рядом с движком; для владельца проекта это также кандидат «управления нашими CLI-агентами с телефона», если когда-нибудь понадобится.

## 16. Источники

Все проверены 2026-12-15 в окне 17:33–17:45 UTC по `main`, SHA `9b3fbfe577679e34e991d52f9f05fba40e21ebb4` (коммит от 15:42 UTC), и релизам `v0.21.3`/`v0.21.4`. Привязка снимка подтверждена постфактум (2026-12-16) по журналу сессии анализа (`pushed_at` репозитория 17:25:33 UTC зафиксирован в окне анализа) и по цепочке коммитов GitHub API: `9b3fbfe5` — прямой родитель `0296c561` («reconcile 0.21.5», 17:49 UTC), промежуточных коммитов нет, поэтому `main` HEAD в течение всего окна анализа — `9b3fbfe5`:

- <https://paseo.sh/> — позиционирование, hero-макет («Release Radar», «Schedules», «Pinned skills / dotfiles»)
- <https://github.com/getpaseo/paseo> — монорепо; LICENSE (sha `2f590314…`); README; CHANGELOG (`0.21.4` … `0.20.0`); `docs/architecture.md`, `docs/data-model.md`, `docs/agent-lifecycle.md`, `docs/relay-endpoint-security.md`, `docs/providers.md`, `docs/permissions.md`, `docs/hub.md`; `SECURITY.md`
- Публичная документация (`public-docs/`): orchestration, orchestration-workflows, schedules, skills, workspaces, worktrees, updates, security, why, `supported-providers/index.md`, `hub/index.md`, `hub/triggers/index.md`, `hub/security.md`
- Код: `packages/workflows/src/{dsl,ir,yaml,index}.ts` (устойчивая машина состояний), `skills/paseo/SKILL.md`
- GitHub API: репозиторий (28 137★, 3 501 fork, 2 254 open issues, created 2025-10-13, pushed 2026-12-15, license `NOASSERTION`), релизы (`v0.20.0` 2026-12-07 → `v0.21.4` 2026-12-14)
- Прецеденты трека: `docs/research/agent-frameworks-summary.md` — строки Orca ADE (#30), qm (#32), omnigent (#33), Herdr (#34), bb (#36), T3 Code (#37), pragmatic-orchestration (#38)
