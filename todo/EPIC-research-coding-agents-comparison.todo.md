---
# Metadata (Метаданные)
type: epic
created: 2026-05-09
value: V3
complexity: C4
priority: P2
author: Тимлид Алекс (pi)
assignee: Аналитик Шерлок (pi)
status: in_progress
reopened: 2026-09-13
pr: https://github.com/prikotov/task-orchestrator/pull/605
branch: task/research-coding-agents-batch
---

# EPIC-research-coding-agents-comparison: Сравнительное исследование CLI-агентов кодинга

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
Подключение AI-агентов как сабагентов к ролям команды (docs/agents/roles/team/) требует выбора CLI-агентов кодинга, но выбор шел бессистемно: нет единой методологии сравнения, вердиктов «подходит / частично / не подходит» и сводной базы по кандидатам.

### Варианты или путь решения (Solution Sketch)
Серия исследовательских задач по единой методологии из 10 критериев: каждый CLI-агент изучается отдельной задачей, по нему пишется comparison-отчёт с вердиктом; результаты сводятся в таблицу `docs/research/coding-agents-summary.md` с ранжированием и рекомендациями по интеграции.

### Ожидаемый результат (Expected Result)
Обоснованный выбор кандидатов для интеграции в систему ролей, скиллов и системных промптов task-orchestrator: по каждому CLI-агенту есть вердикт с оценкой по критериям, сводная таблица актуальна, новые агенты пополняют трек в evergreen-режиме.

## 1. Concept and Goal (Концепция и цель)
### Story (Job Story)
> **Job Story:** Когда мы подключаем AI-агенты как сабагентов к ролям команды (docs/agents/roles/team/), я хочу провести систематическое исследование CLI-агентов кодинга, чтобы определить, какие из них подходят для работы с нашей системой ролей, скиллов и системных промптов — и выбрать лучших кандидатов для интеграции.

### Goal (Цель по SMART)
Исследовать 21 CLI-агент кодинга по единой методологии из 10 критериев (системный промпт, роль, скиллы, AGENTS.md, запуск как сабагент, токены, free tier, провайдеры, лицензия). По каждому — вердикт: подходит / частично подходит / не подходит. Сводная таблица в `docs/research/coding-agents-summary.md`. Срок: до конца Q2 2026.

### Режим ведения трека (evergreen)
Трек ведётся в evergreen-режиме (вечнозелёный): появление нового CLI-агента кодинга → новая задача Этапа 1 + строка в сводной таблице. Фиксированный дедлайн Goal не применяется, текст Goal сохраняется как исторический.

## 2. Context and Scope (Контекст и границы)
*   **In Scope (Что делаем):**
    *   Исследование каждого CLI-агента по единой методологии (10 критериев)
    *   Индивидуальные comparison-отчёты в `docs/research/coding-agents/`
    *   Сводная таблица с классификацией и рекомендациями в `docs/research/coding-agents-summary.md`
    *   Чёткий вердикт по каждому агенту
*   **Out of Scope (Чего НЕ делаем):**
    *   Написание кода интеграции — только исследование
    *   Глубокий code review исходников — анализ на уровне документации и CLI-интерфейса
    *   Бенчмарки производительности

## 3. Requirements (Требования, MoSCoW)

### 🔴 Must Have (Блокирующие требования)
- [x] Каждый агент исследован по единой методологии из 10 критериев
- [x] По каждому агенту создан отчёт в `docs/research/coding-agents/<agent-slug>-comparison.md`
- [x] Сводная таблица в `docs/research/coding-agents-summary.md` со всеми исследованными агентами (21)
- [x] Чёткий вердикт по каждому: подходит / частично подходит / не подходит — с обоснованием
- [x] Итоговые рекомендации по приоритетам интеграции

### 🟡 Should Have (Важные требования)
- [x] Сравнительная таблица с группировкой по категориям (open source, проприетарный)
- [x] Ранжирование агентов по степени пригодности для сабагент-интеграции
- [x] Выявление общих паттернов CLI-интерфейсов агентов

### 🟢 Could Have (Желательно)
- [x] Визуализация (Mermaid-диаграммы) ключевых различий
- [x] Практические примеры запуска каждого агента в JSON-режиме

### ⚫ Won't Have (Не в этот раз)
- [x] Код интеграции любого из агентов
- [x] Performance-бенчмарки
- [x] Глубокий анализ исходного кода агентов

## 4. Solution Design (Техническое решение)

Исследование проводится в два этапа:

**Этап 1 — Индивидуальные research-задачи (18 базовых задач + дополнительные стадии, параллельные):** каждая задача изучает один CLI-агент, пишет отдельный comparison-документ и заполняет свою строку в сводной таблице `docs/research/coding-agents-summary.md`. Задачи независимы, могут выполняться параллельно разными сабагентами.

**Этап 2 — Финальная задача:** после завершения всех актуальных исследований финальная задача проверяет полноту таблицы, выявляет тренды, ранжирует агенты и составляет итоговые рекомендации.

Все отчёты размещаются в `docs/research/coding-agents/`.

**Единая методология — 10 критериев оценки:**

1. **Системный промпт** — замена, дополнение, передача файла роли
2. **Промпт агента / роль** — инъекция контекста роли через CLI/env/файл
3. **Скиллы (skills)** — встроенная поддержка, подключение файлов/каталогов
4. **AGENTS.md** — автообнаружение, отключение, альтернативные форматы
5. **Стандартная папка .agents/skills/** — автосканирование, явное подключение
6. **Запуск как сабагент** — JSON-режим, programmatic API, контроль таймаутов
7. **Токены и стоимость** — отслеживание потребления, расчёт стоимости
8. **Free tier** — наличие бесплатного тарифа, лимиты
9. **Провайдеры и модели** — список провайдеров, BYOK, локальные модели
10. **Лицензия** — open source / проприетарный, тип лицензии

```mermaid
flowchart LR
    A[Research Tasks] -->|individual reports| B[docs/research/coding-agents/]
    A -->|fill rows| C[coding-agents-summary.md]
    D[Summary Task] -->|verify & analyze| C
    D -->|rank & recommend| E[Final Recommendations]
```

## 5. Implementation Plan (План реализации)

### Этап 1: Индивидуальные исследования (параллельные)

- [x] [TASK-research-pi-coding-agent](done/TASK-research-pi-coding-agent.todo.md) — Pi Coding Agent (Node.js/TypeScript, @earendil-works/pi-coding-agent)
- [x] [TASK-research-codex-cli](done/TASK-research-codex-cli.todo.md) — Codex CLI (OpenAI, Rust) ✅ Частично подходит (6/10)
- [x] [TASK-research-opencode-cli](done/TASK-research-opencode-cli.todo.md) — OpenCode (Go)
- [x] [TASK-research-kilocode-cli](done/TASK-research-kilocode-cli.todo.md) — Kilo Code CLI (TypeScript)
- [x] [TASK-research-gemini-cli](done/TASK-research-gemini-cli.todo.md) — Gemini CLI (Google, TypeScript)
- [x] [TASK-research-claude-code-agent](done/TASK-research-claude-code-agent.todo.md) — Claude Code (Anthropic, проприетарный)
- [x] [TASK-research-qwen-cli](done/TASK-research-qwen-cli.todo.md) — Qwen CLI (Alibaba/Qwen, Python)
- [x] [TASK-research-goose-agent](done/TASK-research-goose-agent.todo.md) — Goose (Block/Square, Go)
- [x] [TASK-research-droid-agent](done/TASK-research-droid-agent.todo.md) — Droid
- [x] [TASK-research-warp-agent](done/TASK-research-warp-agent.todo.md) — Warp (Warp AI, Rust-терминал)
- [x] [TASK-research-crush-agent](done/TASK-research-crush-agent.todo.md) — Crush (Charmbracelet, Go)
- [x] [TASK-research-openclaw-agent](done/TASK-research-openclaw-agent.todo.md) — OpenClaw (Python)
- [x] [TASK-research-copilot-cli](done/TASK-research-copilot-cli.todo.md) — GitHub Copilot CLI (проприетарный)
- [x] [TASK-research-hermes-agent](done/TASK-research-hermes-agent.todo.md) — Hermes (Nous Research)


### Этап 1i: Дополнительные исследования (2026-07-24)

- [x] [TASK-research-omp-coding-agent](done/TASK-research-omp-coding-agent.todo.md) — omp / Oh My Pi (`@oh-my-pi/pi-coding-agent`, MIT, TypeScript+Bun+Rust), форк Pi от can1357. Вердикт ✅ Подходит (10/10): новый кандидат #1, Pi остаётся fallback/baseline.

### Этап 2: Сводный анализ (после завершения Этапа 1)

- [x] [TASK-research-coding-agents-summary](done/TASK-research-coding-agents-summary.todo.md) — Сводная таблица и итоговые рекомендации

### Этап 1d: Дополнительные исследования (2026-05-13)

- [x] [TASK-research-codebuff](done/TASK-research-codebuff.todo.md) — Codebuff (TypeScript, Apache-2.0, мультиагентный)

### Этап 1e: Дополнительные исследования (2026-05-20)

- [x] [TASK-research-zeroclaw-agent](done/TASK-research-zeroclaw-agent.todo.md) — Zeroclaw (zeroclaw-labs, Rust, agent runtime)

- [x] ~~TASK-research-oh-my-openagent~~ → перенесён в EPIC-research-agent-frameworks-comparison (OmO — система оркестрации, не кодинг-агент)

### Этап 1h: Дополнительные исследования (2026-06-17)

- [x] [TASK-research-zcode-coding-agent](done/TASK-research-zcode-coding-agent.todo.md) — ZCode (Z.AI / Zhipu, desktop GUI-агент, GLM-5.2) *(PR #269, merge подтверждён пользователем)*

### Этап 1j: Дополнительные исследования (2026-07-28)

- [x] [TASK-research-nanoclaw](done/TASK-research-nanoclaw.todo.md) — NanoClaw (`nanocoai/nanoclaw`, security-first alternative to OpenClaw, Anthropic Agents SDK). **❌ Не подходит (4/10, 21/30)** — К6-блокер сохранён (архитектурно ≡ OpenClaw, Docker-only). Канонический репозиторий — `nanocoai/nanoclaw` (`gavrielc/nanoclaw` — раннее зеркало).
- [x] [TASK-research-nanocoder](done/TASK-research-nanocoder.todo.md) — Nanocoder (`Nano-Collective/nanocoder`, `@nanocollective/nanocoder`, local-first, MIT). **⚠️ Частично (7/10, 22/30)** — К6 (CLI JSON) закрыт (`--json` + `--acp`), BYOM (Ollama/OpenRouter/OpenAI-compatible).

### Этап 1k: Дополнительные исследования (2026-08-03)

- [x] [TASK-research-deepagents](done/TASK-research-deepagents.todo.md) — Deep Agents (`langchain-ai/deepagents`, Python, MIT, ≈27.3k★; agent-харнес на LangGraph + CLI-продукт **Deep Agents Code** «similar to Claude Code or Cursor», «Inspired by Claude Code»; sub-agents, filesystem, context management, HITL, skills-on-demand, tools/MCP, BYO LLM/model-agnostic). Перенесён из `EPIC-research-agent-frameworks-comparison` (зеркальный прецедент строки 125: OmO ушли отсюда в frameworks; deepagents возвращён как coding-агент). Статус: done, PR #345; вердикт CLI: ⚠️ Частично подходит (7/10, 27/30); SDK: ✅ Подходит для отдельной программной интеграции (9/10).

### Этап 1l: Дополнительные исследования (2026-08-16)

- [x] [TASK-research-deepseek-harness](done/TASK-research-deepseek-harness.todo.md) — DeepSeek Harness (`deepseek-ai/deepseek-harness`, `dsh`, TypeScript, MIT, ≈116.8k★; агентный харнес «Everything is a Plugin» на Cordis + продуктовые поверхности Web UI / headless CLI / JSON-RPC SDK TS+Python / ACP; эталонные AGENTS.md и `.agents/skills`; субагент-провайдеры codex/claude-code/acp/dsh-sdk; LLM-каталог pi-ai как у Pi). Вердикт: ⚠️ Частично (7/10, 26/30; SDK ✅ 9/10) — developer preview без релизов, CLI без JSONL stdout.

### Этап 1m: Дельта-исследования (evergreen, 2026-11-08)

- [x] [TASK-research-dsh-x-post](done/TASK-research-dsh-x-post.todo.md) — X-пост @DeepSeekHarness «Exploring Super-agent Design: Towards a More Autonomous Agent System» (https://x.com/DeepSeekHarness/status/2116857257245987236). Дельта-ресерч dsh относительно снапшота #22 (47f9438): полный текст поста (доступ через HTTPS-прокси `CODEX_HTTP_PROXY`), новые релизы/версии, влияние на вердикт (К2 JSONL stdout, К10 preview-статус); вывод — вердикт без изменений / изменён / нужен полный ресерч. Концепт-манифест без дельты кода — тоже фиксируется как результат.

### Этап 1n: Дополнительные исследования (evergreen, 2026-12-05)

- [x] [TASK-research-fx-coding-agent](done/TASK-research-fx-coding-agent.todo.md) — fx (`vercel-labs/fx`, https://fx.sh/, Vercel Labs): coding agent harness и CLI на **Zig**, Apache-2.0, v0.0.18, бинарник 6.87 MiB, experimental. Минимализм «от промпта до инструментов», shell-like UI, экономия контекста (компактные tool-схемы, ленивые скиллы/MCP), `fx ask`, model/provider agnostic, `llms.txt`. Акцент: К6 (headless/JSON) и К1 (промпт под роль) — блокеры сабагент-интеграции; отдельно — SDK-профиль libfx (встраивание, WASM). Не путать с Freehand (Microsoft) — задача TASK-research-microsoft-freehand в треке подходов.

## 6. Definition of Done (Критерии приёмки эпика)
- [x] Все 21 индивидуальное research-исследование выполнено
- [x] Каждый comparison-документ создан в `docs/research/coding-agents/`
- [x] Сводная таблица `docs/research/coding-agents-summary.md` создана и заполнена
- [x] По каждому агенту есть вердикт: подходит / частично подходит / не подходит
- [x] Финальная задача с ранжированием и рекомендациями выполнена
- [ ] Evergreen-режим (решение владельца 2026-09-13): эпик закрывается ТОЛЬКО явным решением владельца, а не автоматически по исчерпанию задач. Пока эпик открыт — сводная таблица `docs/research/coding-agents-summary.md` остаётся актуальной: comparison-артефакт и строка на каждый исследованный агент.

## 7. Release Notes and Deployment (Инструкция по релизу)
Не требуется — эпик содержит только исследовательские задачи (docs).

## 8. Risks and Dependencies (Риски и зависимости)
- 21 агент — значительный объём исследования
- Многие агенты активно развиваются — информация может устареть
- Проприетарные продукты (Claude Code, Factory Droid, ZCode, GitHub Copilot CLI) — анализ только по документации
- Названия некоторых агентов могут быть неоднозначны — нужно уточнять, какой именно проект имеется в виду
- Разные языки/экосистемы (TypeScript, Rust, Go, Python) — оценка применимости паттернов

## 9. Sources (Источники)
- Прецедент: `EPIC-research-agent-frameworks-comparison.todo.md`
- Существующие comparison-документы: `docs/research/`
- Ссылки на репозитории и документацию — в индивидуальных задачах

## 10. Comments (Комментарии)
Эпик объединяет исследование CLI-агентов кодинга в единый трек с чётким финальным артефактом — сводной таблицей. Задачи Этапа 1 можно выполнять в любом порядке и параллельно. Задача Этапа 2 запускается после завершения актуального набора исследований. Pi Coding Agent уже подключён как сабагент — его исследование послужит референс-точкой и бенчмарком для остальных.

## Change History (История изменений)
| Дата | Автор (роль) | Изменение |
| :--- | :--- | :--- |
| 2026-05-09 | Тимлид Алекс (pi) | Создание эпика |
| 2026-06-17 | Аналитик Шерлок (pi) | Stage 1h: исследование ZCode (Z.AI) добавлено. Вердикт ❌ Не подходит (4/10) — desktop GUI без headless/JSON-режима (К6 — блокер). Возникший вопрос о необходимости research во втором эпике (`agent-frameworks`) закрыт: субагенты ZCode (read-only Explore + roadmap кастомных) — feature продукта, а не система оркестрации; отдельного исследования в `EPIC-research-agent-frameworks-comparison` не требуется. |
| 2026-07-24 | Аналитик Шерлок (pi) | Stage 1i: добавлено исследование omp (Oh My Pi). Сводка обновлена до 18 исследований; omp поставлен #1 как надмножество Pi, Pi сохранён как baseline/fallback. |
| 2026-07-28 | Тимлид Алекс (pi) | Stage 1j (post-epic): постановка research-задач на NanoClaw и Nanocoder. Происхождение: проверка по телеграм-посту — из «zero, nano, pi» уже ресерчены `zero`=ZeroClaw (#7, 6/10) и `pi` (#2, 10/10); `nano` отсутствует → два кандидата (NanoClaw как Claw-семейство, Nanocoder как независимый local-first агент). Сводная таблица обновляется один раз для обоих во избежание конфликта слияния. |
| 2026-07-28 | Аналитик Шерлок (pi) | Stage 1j выполнен: исследования NanoClaw и Nanocoder завершены. NanoClaw (`nanocoai/nanoclaw`) — ❌ Не подходит (4/10, 21/30), К6-блокер сохранён (≡ OpenClaw, Docker-only). Nanocoder (`Nano-Collective/nanocoder`) — ⚠️ Частично (7/10, 22/30), К6 закрыт (`--json`+`--acp`), local-first BYOM. Сводная таблица обновлена до 20 исследований (NanoClaw #14, Nanocoder #11). PR #331. |
| 2026-08-03 | Тимлид Алекс (pi) | Эпик reopened (статус `in_progress`, стадия `1k`): добавлена постановка TASK-research-deepagents — `langchain-ai/deepagents` (Python, MIT, ≈27.3k★; agent-харнес на LangGraph + CLI-продукт Deep Agents Code «similar to Claude Code», «Inspired by Claude Code»; BYO LLM/model-agnostic, skills/MCP, HITL, sub-agents, programmatic API). Перенесён из `EPIC-research-agent-frameworks-comparison` по решению пользователя (coding-агент по аналогии с Claude Code). Предварительный verdict: ✅ Подходит (подтвердить по 10 критериям). |
| 2026-08-14 | Аналитик Шерлок (pi) | Stage 1k подготовлен к review: исследование Deep Agents / Deep Agents Code оформлено. CLI-вердикт: ⚠️ Частично подходит (7/10, 27/30) из-за отсутствия подтверждённых `--system-prompt`/`--append-system-prompt` и JSONL event stream в `dcode -n`; SDK-вердикт: ✅ Подходит для отдельной программной интеграции (9/10). Сводная таблица обновлена до 21 исследования, Deep Agents добавлен в рейтинг как #4 по сумме 27/30 и в детальные отчёты как #21. |

| 2026-08-15 | Тимлид Алекс (pi) | Stage 1k: TASK-research-deepagents принята, переведена в `done`; ссылка обновлена на `TASK-research-deepagents.todo.md`, PR #345 готов к слиянию. |
| 2026-08-16 | Аналитик Шерлок (pi) | Stage 1l: добавлена постановка TASK-research-deepseek-harness — `deepseek-ai/deepseek-harness` по явной классификации пользователя («агент, не фреймворк»; прецедент deepagents). Исследование выполнено: вердикт ⚠️ Частично (7/10, 26/30; SDK ✅ 9/10) — developer preview (без релизов, ломающие изменения задекларированы), CLI headless печатает plain text без JSONL-событий; при этом К3–К5/К8–К10 ✅ (эталонные AGENTS.md + `.agents/skills`, MIT, pi-ai-каталог провайдеров, токен-метр без $). Сводная таблица обновлена до 22 исследований (dsh #6 по сумме 26, после OpenCode при равной сумме из-за preview-статуса). |
| 2026-08-16 | Тимлид Алекс (pi) | Stage 1l: PR #349 апрувнут, задача переведена в `done` (ссылки актуализированы на `done/…`), PR готов к слиянию. |
| 2026-09-13 | Тимлид Алекс (pi) | По решению владельца эпик возвращён из архива (`todo/done/` → `todo/`, статус `in_progress`, `reopened: 2026-09-13`) и переведён в evergreen-режим: новые CLI-агенты кодинга пополняют трек задачами Этапа 1; закрытие — только явным решением владельца. Предыдущее закрытие (PR #171) сохраняется в истории. |
| 2026-11-08 | Тимлид Алекс (pi) | Добавлена задача TASK-research-dsh-x-post (предложена владельцем, evergreen, новый этап 1m «Дельта-исследования»): X-пост @DeepSeekHarness (https://x.com/DeepSeekHarness/status/2116857257245987236) — дельта-ресерч dsh относительно снапшота #22 (47f9438): содержание поста, новые релизы/версии npm/PyPI, влияние на вердикт (К2 JSONL stdout, К10 preview-статус). Размещение в продуктовом треке по прецеденту T3 Code: предмет поста — продукт, дельта знания живёт в строке #22. Доступ к x.com из окружения заблокирован — добыча содержания через владельца/VPN; выдумывание запрещено. |
| 2026-11-08 | Тимлид Алекс (pi) | Уточнение постановки TASK-research-dsh-x-post: x.com доступен через HTTPS-прокси (`CODEX_HTTP_PROXY` из `.env.local`); тема зафиксирована по og-метатегам — «Exploring Super-agent Design: Towards a More Autonomous Agent System». Метод добычи в плане/рисках обновлён; постановка дополнена темой (полный текст треда добывает исполнитель). |
| 2026-11-09 | Аналитик Шерлок (pi) | Дельта-обновление Stage 1h (ZCode, внеочередное): в desktop v3.17.2 обнаружен штатный headless CLI (`zcode-cli` 0.17.1 внутри AppImage, `apps/zcode-cli`) — `--prompt`/`--json`, OAuth `login zai|bigmodel`, потоковый протокол `app-server` («ZCode Protocol» v1: `session/setModel` `{providerId, modelId, options.reasoningLevel}`, `session/send` с `modelSelection`, `provider/refreshRegistry`), Anthropic-совместимые эндпоинты подписок (Individual Coding Plan — `https://api.z.ai/api/anthropic`; Start plan — `https://zcode.z.ai/api/v1/zcode-plan/anthropic`, `GLM-5.3-Flash`). Проверено экспериментально (протокол отработан на локальной модели; переход на GLM ожидает однократного `login zai`). Пересмотр: К6 ❌→⚠️, К7 ⚠️→✅, 17→19/30, вердикт ❌→⚠️ Условно (6/10). Сводная таблица обновлена по строке #22 (без пересортировки); сравнительный отчёт дополнен разделом «Обновление 2026-11-09» с ограничениями (интерфейс не документирован, CLI только внутри desktop-пакета, К1/К2 без изменений). |
| 2026-12-05 | Тимлид Алекс (pi@glm-5.3-flash~high) | Добавлена задача TASK-research-fx-coding-agent (предложена владельцем, evergreen, новый этап 1n): fx (`vercel-labs/fx`, fx.sh, Vercel Labs) — coding agent harness и CLI на Zig, Apache-2.0, v0.0.18, бинарник 6.87 MiB; минимализм, shell-like UI, экономия контекста, libfx/WASM-встраивание, model/provider agnostic. Акцент методологии — К6/K1 (блокеры сабагент-интеграции) и отдельный SDK-профиль libfx по прецедентам deepagents/deepseek-harness. |
| 2026-12-16 | Аналитик Шерлок (pi) | Нормализация формата акторов (author/assignee и строки «История изменений») к канону «роль (агент)» по задаче TASK-chore-todo-md-legacy-validation; содержание строк сохранено. |
| 2026-12-21 | Аналитик Шерлок (pi@glm-5.3-flash~high) | Этап 1m выполнен (TASK-research-dsh-x-post): X-статья @DeepSeekHarness «Exploring Super-agent Design: Towards a More Autonomous Agent System» (status `2116857257245987236`, 2026-11-01) — концепт-манифест Super-agent (Router/Worker, Trigger-и, full-duplex, разделение compute/state/сред, Watchdog); части дизайна — в исследовательском прототипе `deepseek-ai/dsh-superagent-prototype` (MIT, 2026-10-31), не в продукте. Продуктовая дельта dsh с снапшота 47f9438: 50 prerelease-релизов (первый `dsh-v0.1.0-rc.7` 2026-08-17, последний `dsh-v0.3.0-rc.4` 2026-12-17), npm 0.3.0-rc.4, PyPI 0.3.0rc2, новые пакеты `team` (AgentTeam) и `connector`; README по-прежнему preview + breaking changes, headless CLI по-прежнему без JSONL stdout. Вердикт #22 **без изменений** (⚠️ Частично 7/10, 26/30; SDK 9/10) — полный ресерч не требуется; строка #22 помечена «дельта 2026-12-21», comparison-отчёт дополнен разделом «Обновление 2026-12-21». Кросс-ссылка для направления «платформа разработки на базе dsh» — в отчёте агента; постановка направления — за владельцем. |
| 2026-12-21 | Аналитик Шерлок (pi@glm-5.3-flash~high) | Этап 1n выполнен (TASK-research-fx-coding-agent): fx (vercel-labs/fx, fx.sh) v0.0.21 — снапшот 2026-12-21 (от постановки v0.0.18 вышли 0.0.19–0.0.21). Вердикт CLI: ✅ Подходит (8/10, 27/30), вставлен в рейтинг как **#4** (после Qwen, при равной сумме 27 с Deep Agents — за счёт полного К6). К6 ✅: headless-контракт полный (`fx ask --json` объект с usage/tool_calls/subagents + `--stream-events` JSONL turn/tool/result + `--no-save` + `--timeout` + resume + ACP-сервер), проверен в песочнице без ключей. К1 ⚠️: замена `fx ask --system` есть, CLI-append нет (append — профили/ACP; профили не работают с `ask`). SDK-профиль libfx: 8/10 (native addon + WASM/JSPI, durability, event-stream с cursor-replay; caveat — 8 миграционных гайдов libfx (0.0.13→0.0.21), нет AGENTS.md-слоя, для PHP нужен Node-sidecar). К5 подтверждён живой проверкой на репозитории task-orchestrator (`fx doctor skills`). Сводная таблица обновлена до 25 исследований. Отчёт: `docs/research/coding-agents/fx-comparison.md`. |
| 2026-12-21 | Тимлид Алекс (pi) | Батч этапов 1m/1n завершён и закрыт: TASK-research-dsh-x-post (дельта dsh, вердикт #22 без изменений) и TASK-research-fx-coding-agent (fx v0.0.21 — ✅ Подходит 8/10, 27/30, #4; 25 исследований). Обязательные замечания ревью и верификационные проходы закрыты (APPROVE); задачи перенесены в `todo/done/`, чекбоксы этапов 1m/1n отмечены. PR: https://github.com/prikotov/task-orchestrator/pull/605. |
