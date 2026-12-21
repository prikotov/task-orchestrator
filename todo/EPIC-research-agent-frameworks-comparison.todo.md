---
# Metadata (Метаданные)
type: epic
created: 2026-04-21
value: V3
complexity: C4
priority: P2
author: Тимлид Алекс (pi)
assignee:
branch: task/research-agent-frameworks-batch
status: in_progress
reopened: 2026-09-11
pr: https://github.com/prikotov/task-orchestrator/pull/606
---

# EPIC-research-agent-frameworks-comparison: Исследование AI-agent фреймворков и оркестраторов

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
Архитектурные решения task-orchestrator требуют систематического сравнения с существующими AI-agent фреймворками и оркестраторами.

### Варианты или путь решения (Solution Sketch)
Исследовать продукты по единой методологии, подготовить отдельные comparison-отчёты и свести применимые паттерны в общую таблицу.

### Ожидаемый результат (Expected Result)
Для каждого исследованного продукта зафиксированы архитектурные характеристики, применимость и вердикт для task-orchestrator.

### Режим ведения трека (evergreen)
Трек ведётся в evergreen-режиме (вечнозелёный): появление нового агент-оркестратора → новая задача Этапа 1 + строка в сводной таблице. Фиксированный дедлайн Goal («до конца Q2 2026») не применяется, текст Goal сохраняется как исторический.

## 1. Concept and Goal (Концепция и цель)
### Story (Job Story)
Когда мы развиваем архитектуру task-orchestrator, я хочу провести систематическое исследование AI-agent фреймворков и оркестраторов, чтобы понять лучшие паттерны оркестрации, обработки ошибок, state management — и определить, что стоит заимствовать, а от чего отказаться.

### Goal (Цель по SMART)
Исследовать 10+ AI-agent фреймворков и инструментов, составить единый сравнительный отчёт со сводной таблицей (модель оркестрации, state management, error handling, extensibility, применимость). По каждому — вердикт: заимствовать паттерны / использовать как dependency / не подходит. Отчёт в `docs/research/` до конца Q2 2026.

## 2. Context and Scope (Контекст и границы)
*   **In Scope (Что делаем):**
    *   Исследование каждого фреймворка/инструмента по единой методологии
    *   Индивидуальные comparison-отчёты в `docs/research/`
    *   Сводная таблица с классификацией и рекомендациями
*   **Out of Scope (Чего НЕ делаем):**
    *   Написание кода интеграции — только исследование
    *   Глубокий code review исходников — анализ на уровне архитектуры и паттернов

## 3. Requirements (Требования, MoSCoW)

### 🔴 Must Have (Блокирующие требования)
- [x] Каждый фреймворк исследован по единой методологии (модель оркестрации, state, error handling, extensibility)
- [x] По каждому фреймворку создан отчёт в `docs/research/` по формату существующих comparison-документов
- [x] Сводная таблица в `docs/research/agent-frameworks-summary.md` со всеми фреймворками
- [x] Чёткий вердикт по каждому: заимствовать / dependency / не подходит

### 🟡 Should Have (Важные требования)
- [x] Сравнительная таблица с группировкой по категориям (multi-agent, single-agent, cloud, meta-orchestration)
- [x] Рекомендации по приоритетам заимствования паттернов

### 🟢 Could Have (Желательно)
- [ ] Визуализация (Mermaid-диаграммы) ключевых архитектурных различий

### ⚫ Won't Have (Не в этот раз)
- [ ] Код интеграции любого из фреймворков
- [ ] Performance-бенчмарки

## 4. Solution Design (Техническое решение)

Исследование проводится в два этапа:

**Этап 1 — Индивидуальные research-задачи:** каждая задача изучает один фреймворк (или группу), пишет отдельный comparison-документ **и заполняет свою строку** в сводной таблице `docs/research/agent-frameworks-summary.md`. Задачи независимы, могут выполняться параллельно.

**Этап 2 — Финализация:** после завершения всех индивидуальных исследований финальная задача проверяет полноту таблицы, выявляет тренды и составляет итоговые рекомендации.

Все отчёты размещаются в `docs/research/` рядом с уже существующими:
- `agent-bernstein-comparison.md`
- `agent-orchestrator-comparison.md`
- `superpowers-brainstorming-comparison.md`

**Сводная таблица** `docs/research/agent-frameworks-summary.md` создаётся заранее (пустой шаблон) и заполняется инкрементально — каждая задача Этапа 1 добавляет свою строку при выполнении.

## 5. Implementation Plan (План реализации)

### Этап 1: Индивидуальные исследования (параллельные)

- [x] [TASK-research-charmbracelet-crush](done/TASK-research-charmbracelet-crush.todo.md) — Charmbracelet Crush (Go, CLI-agent)
- [x] [TASK-research-pi-agent-rust](done/TASK-research-pi-agent-rust.todo.md) — pi_agent_rust (Rust)
- [x] [TASK-research-crewai-langgraph-autogen](done/TASK-research-crewai-langgraph-autogen.todo.md) — CrewAI, LangGraph, AutoGen (Python multi-agent)
- [x] [TASK-research-openhands-sdk](done/TASK-research-openhands-sdk.todo.md) — OpenHands SDK (Python, SDK-подход)
- [x] [TASK-research-archon-ai-planner](done/TASK-research-archon-ai-planner.todo.md) — Archon (Python, мета-оркестрация)
- [x] [TASK-research-metagpt-openclaw](done/TASK-research-metagpt-openclaw.todo.md) — MetaGPT, OpenClaw (Python, SOP/роли)
- [x] [TASK-research-mastra-ai](done/TASK-research-mastra-ai.todo.md) — Mastra AI (TypeScript, workflows)
- [x] [TASK-research-claude-code](done/TASK-research-claude-code.todo.md) — Claude Code (проприетарный, agent loop)
- [x] [TASK-research-copilot-agent-hq](done/TASK-research-copilot-agent-hq.todo.md) — GitHub Copilot Agent HQ (проприетарный, cloud)
- [x] [TASK-research-docker-agent-codex](done/TASK-research-docker-agent-codex.todo.md) — Docker Agent, OpenAI Codex (проприетарный, sandboxing)
- [x] [TASK-research-agno](done/TASK-research-agno.todo.md) — Agno / бывший Phi (Python, multi-agent teams)

### Этап 1b: Дополнительные исследования (2026-04-28)

- [x] [TASK-research-paperclip-ai](done/TASK-research-paperclip-ai.todo.md) — Paperclip AI
- [x] [TASK-research-agentcraft](done/TASK-research-agentcraft.todo.md) — AgentCraft

### Этап 1c: Дополнительные исследования (2026-05-04)

- [x] [TASK-research-sandcastle](done/TASK-research-sandcastle.todo.md) — Sandcastle (Matt Pocock)
- [x] [TASK-research-hermes-agent](done/TASK-research-hermes-agent.todo.md) — Hermes Agent (Nous Research)
- [x] [TASK-research-oh-my-openagent](done/TASK-research-oh-my-openagent.todo.md) — Oh My OpenAgent (форк OpenCode, TypeScript + паттерны оркестрации)

### Этап 1d: Дополнительные исследования (2026-05-13)

- [x] [TASK-research-duet](done/TASK-research-duet.todo.md) — Duet (Aomni, cloud/SaaS, team AI-агент)
- [x] [TASK-research-multica](done/TASK-research-multica.todo.md) — Multica (open-source, project management для human + agent teams)

### Этап 1e: Дополнительные исследования (2026-05-20)

- [x] [TASK-research-zeroclaw](done/TASK-research-zeroclaw.todo.md) — Zeroclaw (zeroclaw-labs, AI-agent orchestration)

### Этап 1f: Дополнительные исследования (2026-06-12)

- [x] [TASK-research-odysseus-ai-workspace](done/TASK-research-odysseus-ai-workspace.todo.md) — Odysseus (PewDiePie archdaemon, self-hosted AI workspace)

### Этап 1g: Дополнительные исследования (2026-06-13)

- [x] [TASK-research-agent-skills](done/TASK-research-agent-skills.todo.md) — Agent Skills (Addy Osmani, production-grade engineering skills for AI coding agents) *(PR #258)*

### Этап 1h: Дополнительные исследования (2026-06-18)

- [x] [TASK-research-swarm-forge](done/TASK-research-swarm-forge.todo.md) — SwarmForge (unclebob / Robert C. Martin, tmux-based swarm orchestration: git worktrees per role, layered constitution, handoff-протокол, config-driven topology) *(PR #272)*

### Этап 1i: Дополнительные исследования (2026-07-10)

- [x] [TASK-research-onorca-ade](done/TASK-research-onorca-ade.todo.md) — Orca ADE (stablyai/orca, MIT, TypeScript/Electron + mobile; «AI Orchestrator» — параллельная ручная оркестрация coding-агентов в изолированных git worktrees: fan-out prompt → N agents → merge winner; BYO subscription; Ghostty-class terminal IDE; mobile companion; Orca Tasks/Automations; `orca.yaml`) *(verdict 🟡 паттерны / 🔴 не dependency; code review Approval)*

### Этап 1j: Дополнительные исследования (2026-07-26)

- [x] [TASK-research-bx-dev-skill](done/TASK-research-bx-dev-skill.todo.md) — bx-dev (`bish-x/bx-dev-skill`, Codex-skill/manual workflow harness; session branch from `origin/dev`, state `.bx-dev/<session-id>/`, single-shot Codex subagents: Dev → review → conventional commit → optional post-commit QA → Merger; strict flags `--solo`/`--careful`/`--no-review`/`--plan-approve`/`--no-sop`; MERGE-PROTOCOL; 105 support skills / 9 categories) *(verdict 🟡 паттерны / 🔴 не dependency; code review Approval — 1 CR устранён)*

### Этап 1k: Дополнительные исследования (2026-08-03)

- [x] [TASK-research-qm](done/TASK-research-qm.todo.md) — qm (`yc-software/qm`, TypeScript/Node, MIT, ≈8.8k★; multiplayer/multi-tenant agent-платформа-оркестратор над внешними харнесами Pi/OpenCode/Codex/Claude Code: per-employee scopes, Slack+web, per-scope durable sandbox, shared skills с org-governance, security postures Strict/Auto/Dangerous + command policy, deployment-directory контракт + `qm` CLI, interface-backed субстраты; потребляет `SKILL.md`/`.claude/skills`/`.codex/skills`/`AGENTS.md`). Классификация: multiplayer/multi-tenant platform-оркестратор / harness-over-external-agents, ближайший аналог Orca ADE (#30), по прецеденту OmO (#23)/bx-dev (#31). Предварительный verdict: 🟡 паттерны / 🔴 не dependency. Статус: done, PR #347.

### Этап 1l: Дополнительные исследования (2026-08-03)

- [x] [TASK-research-omnigent](done/TASK-research-omnigent.todo.md) — omnigent (`omnigent-ai/omnigent`, Python, Apache-2.0, ≈8k★, **alpha**; open-source meta-harness над внешними coding-агентами Claude Code/Codex/Cursor/OpenCode/Hermes/Pi + custom YAML-агенты: multi-device surfaces (terminal/browser/phone/desktop), cloud sandboxes (Modal/E2B/K8s/…), OS-sandboxing (bwrap/seatbelt/Job Objects + L7 egress), policies (approval/spend/tool-limits), multi-agent supervision, collaboration; потребляет `.claude/skills`/`AGENTS.md`). Классификация: open-source meta-harness / orchestration platform over external agents, ближайший аналог qm (#32), по прецеденту Orca ADE (#30)/OmO (#23). Предварительный verdict: 🟡 паттерны / 🔴 не dependency. Статус: done, PR #346.

### Этап 1m: Дополнительное исследование (2026-08-11)

- [x] [TASK-research-herdr](done/TASK-research-herdr.todo.md) — Herdr (`herdrdev/herdr` `v0.8.0`, Rust, Apache-2.0; постоянный фоновый server (сервер) реальных PTY-терминалов для 19+ внешних coding agents (агентов программирования), состояния `idle/working/blocked/done/unknown`, 90-method CLI/socket API, события, Git worktrees, native resume, experimental live handoff, executable plugins и release-matched `SKILL.md`). Классификация: `terminal agent runtime / control surface` (терминальная среда выполнения и управляющая поверхность), не coding agent и не chain engine. Исследование выполнено; строка #34 добавлена как 32-й завершённый результат из 34 запланированных на момент stage `1m`. После stage `1n` общий прогресс указан ниже в новой строке ALK. Verdict: 🟡 паттерны / 🔴 не core dependency / 🟢 опциональная ручная среда.

### Этап 1n: Дополнительное исследование (2026-08-12)

- [x] [TASK-research-agent-lifecycle-kit](done/TASK-research-agent-lifecycle-kit.todo.md) — Agent Lifecycle Kit (`avksp/agent-lifecycle-kit` `v1.62.0`, Python 3.11–3.14, Apache-2.0; provider-neutral lifecycle/evidence controller — нейтральный контроллер жизненного цикла и доказательств — вокруг внешних coding agents: draft intake (черновой вход) → reviewed/frozen plan (проверенный/замороженный план) → bounded host-owned execution (ограниченное исполнение внешним хостом) → implementation audit (аудит реализации) → final proof (финальное доказательство); file-backed (файловые) workflow state/runner state/receipts, public JSON schemas, 12 adapter descriptors/capability manifests, Review Mesh, model-class routing, sandbox/proof integrity receipts). Классификация: `provider-neutral lifecycle controller / evidence layer`, не coding agent (не агент программирования) и не chain engine (не движок цепочек). Исследование завершено, прошло self-review (самопроверку) и независимое Approval (одобрение) Пуаро; PR #342 создан. Строка #35 добавлена как 33-й завершённый research-результат из 35 запланированных, при этом #32 (`qm`) и #33 (`omnigent`) остаются незавершёнными и не входят в completed-счётчик. Verdict (вердикт): 🟡 заимствовать frozen-plan/proof/adapter-support patterns (паттерны замороженного плана, доказательств и поддержки адаптеров); 🔴 не core dependency (не основная зависимость).

### Этап 1o: Дополнительное исследование (2026-08-29)

- [x] [TASK-research-bb-agent-ide](done/TASK-research-bb-agent-ide.todo.md) — bb (`get-bb/bb`, `bb-app` 0.40.0, snapshot `fc94f46c13b89f54e9c8ba53600352df64b81798`; `agentic IDE / programmable control surface + optional workflow engine` над внешними coding agents Claude Code, Codex, Cursor/ACP, Pi, OpenCode, Grok Build, omp и Hermes, а не самостоятельный coding agent). Исследованы threads, Git worktrees, plugins/self-customization, multi-provider orchestration, отключённый по умолчанию durable Workflows plugin, CLI/HTTP API/SDK, local-first модель, telemetry/security и применимость к `task-orchestrator`; `bb-comparison.md` и строка #36 в summary доводят готовый набор исследовательских артефактов до 36/36. Verdict: 🟡 provider/thread/durable-replay/worktree patterns / 🔴 не core dependency / 🟢 optional manual environment после проверки ownership/security.
- [x] [TASK-research-t3-code](done/TASK-research-t3-code.todo.md) — T3 Code (pingdotgg) «agent harness control surface» (https://t3.codes). Категория: GUI-orchestrator / meta-orchestration (один класс с AgentCraft #16). Вердикт: apply — capability-контракт раннера и BYO subscription; study — worktree, durable threads, совместимость продолжения, remote, permissions; skip — one-button PR.

### Этап 1p: Дополнительное исследование (2026-09-22)

- [x] [TASK-research-pragmatic-orchestration](done/TASK-research-pragmatic-orchestration.todo.md) — pragmatic-orchestration (`CodeAlive-AI/pragmatic-orchestration`, Python 3.11+ + Bash, MIT, создан 2026-09-17, snapshot main 2026-09-21; orchestration-слой над внешними CLI-агентами в форме Agent Skills + `porch` CLI: steerable delegation (стерируемая делегация — перенаправление работающего агента: файловый mailbox + supervisor + адаптеры харнесов, режимы auto/queue/interrupt, evidence-ранги доставки), мульти-модельное ревью с LLM-судьёй (basic/specialists/super/ultra), закрытая схема событий PorchEvent, fail-closed матрица режимов доступа, sessions-поиск по историям харнесов, quota; поддержка Codex CLI, Claude Code, OpenCode, Grok Build, Devin CLI, Gemini — review-only; скилл remote-agents — выделенные хосты SSH-over-SSM/WireGuard/Terraform). Классификация: `orchestration skill suite / delegation layer over external agents` (не агент, не chain engine), ближайшие аналоги qm (#32) / omnigent (#33) / bx-dev (#31) / Herdr (#34). Предварительный verdict: 🟡 паттерны (steer-механика, закрытая схема событий, deviation journal, fail-closed матрица) / 🔴 не dependency (Python+Bash skill, не встраивается в PHP-движок).

### Этап 1q: Дополнительное исследование (2026-09-23)

- [x] [TASK-research-strands-harness-sdk](done/TASK-research-strands-harness-sdk.todo.md) — Strands Harness SDK (`strands-agents/harness-sdk`, snapshot `fec042766488cfb2627f1998897b1cc0fc238d3f`; Python 3.10+ и TypeScript, Apache-2.0; `SDK / agent framework with assembled harness`: встроенный цикл `model → tool → model`, собранный `create_harness()`, lifecycle controls, hooks/interventions, sessions/memory/context, `Graph`/`Swarm`/A2A, Evals SDK и OpenTelemetry). Исследовательские артефакты: `strands-harness-sdk-comparison.md`, строка #39, сводка 39/39. Ревью Бэка Пуаро: одобрено (20 сверок, 19 подтверждены, 2 минорных CR устранены). Verdict: 🟡 паттерны (termination/policy/defaults/state/observability/eval) / 🔴 не dependency.

### Этап 1r: Дополнительное исследование (2026-11-26)

- [x] [TASK-research-afactory](done/TASK-research-afactory.todo.md) — afactory (`PakhomovAlexander/afactory`, релиз `v0.15.2` от 2026-11-25, snapshot main `7760fd1cf85674f538b08ae8d2b7ee9d3adca37f` от 2026-11-26; Rust, Apache-2.0, 73★ — число постановки (фактически 102★ на 2026-12-21), public alpha; «Multi-agent coding factory made fast»: CLI `af` запускает coding-агентов (Claude/Codex/Pi + plain commands) конвейерами поверх Git-репозитория — `af review` (параллельные ревьюеры → verdict) и `af task` (реализация с верификацией); pipeline = коммиченные файлы `.af/` с pinning воркеров по digest, plan-before-spend (token-free `af review plan` + resume по `--confirm-plan`), Gate (check-команда проекта перед ревьюерами, «не запущенная проверка — не pass»), per-worker токен-бюджеты с резервированием до старта, task state machine («состояние называет следующую команду»), ledger/report постатейного учёта расходов, zero-token human decisions (`af review decide`), provider-реестр (креды у native CLI или Pi SDK host); воркспейс ~20 крейтов, 357 ADR — числа постановки; фактически в `v0.15.4` — 30 крейтов, 376 файлов ADR). Классификация: `multi-agent review/task pipeline orchestrator / harness over external coding agents` (не агент, не chain engine), ближайшие аналоги ALK (#35) / pragmatic-orchestration (#38) / bx-dev (#31) / Orca ADE (#30) / qm (#32). Предварительный verdict: 🟡 паттерны (plan-before-spend, gate fail-closed, per-worker budgets, digest pinning, task state machine, spend ledger) / 🔴 не dependency. Исследование выполнено 2026-12-21 (Шерлок) по релизу `v0.15.4` (2026-12-09; после постановки вышли `v0.15.3`/`v0.15.4`, `v0.16.0` в rc.7) и main `278b5cde` от 2026-12-21: создан `afactory-comparison.md`, строка **#41** (номер #40 из постановки к моменту исполнения занял Paseo stage 1s), сводка 41/41; 7 гипотез проверены: 6 подтверждены (2 — с подтверждением пробела у нас: у гейтов нет first-class `not_run`, у бюджетов нет резерва и unknown-маркировки), 1 с ограничением. Итоговый verdict: 🟡 паттерны (plan-before-spend, gate fail-closed `not_run`/vacuous-gate/typed-slots, budget reservation, state-doc `next_action`, spend report, digest pinning; zero-token decisions — R&D) / 🔴 не dependency. Ключевое сравнение: afactory — первый проект трека с частичным прямым паритетом chain-набора (гейты/бюджеты/попытки/state machine/ledger), но без CB/fallback/cost-бюджета и chain-level конструктора `fix_iterations` (функциональный аналог циклов исправления есть: bounded repair после embedded review с потолком попыток и политикой раундов ревью `max_rounds`/`clean_rounds`/`allow_targeted_repairs` — разобрано в §7.1 comparison-отчёта по результатам ревью). Статус: review — на приёмке у тимлида; чекбокс стадии не отмечен намеренно (приёмка, done и чекбокс стадии — за тимлидом).

### Этап 1s: Дополнительное исследование (2026-12-14)

- [ ] [TASK-research-paseo](done/TASK-research-paseo.todo.md) — Paseo (`getpaseo/paseo`, релиз `v0.21.3`, snapshot 2026-12-14; TypeScript, ~28k★; «agentic development environment» — среда агентной разработки: нативное приложение desktop (macOS/Windows/Linux) + mobile (iOS/Android, полная паритетность) для параллельной работы с 30+ внешними coding-агентами (Claude Code, Codex, Copilot, OpenCode, Pi, Hermes): orchestration, remote-управление с телефона, code review, pull requests, плагины, workspaces с CI-статусами задач, history, schedules, release radar, пиннинг skills/dotfiles; без телеметрии, встроенный E2EE-релей для remote-доступа). Классификация (подтверждена): `multi-device ADE / control surface + event-driven automation layer over external coding agents`, ближайшие аналоги Orca ADE (#30) / qm (#32) / omnigent (#33) / Herdr (#34) / bb (#36) / T3 Code (#37). Verdict: 🟡 паттерны / 🔴 не dependency / 🟢 optional manual environment; лицензия верифицирована по тексту LICENSE: Apache-2.0 с преамбулой (GitHub `NOASSERTION` — артефакт детектора), заявление сайта «open source» истинно. Статус: done (PR https://github.com/prikotov/task-orchestrator/pull/580).

### Этап 1t: Дополнительное исследование (2026-12-18)

- [x] [TASK-research-orchestration-flow-kit](done/TASK-research-orchestration-flow-kit.todo.md) — orchestration-flow-kit (`Kacep91/orchestration-flow-kit`, GPL-3.0, 12★ — число постановки (фактически 17★ на 2026-12-21), снапшот main `a56997b` от 2026-12-18; утверждение постановки «репозиторий пересобран в один коммит» опровергнуто — 15 коммитов, пересборка `a56997b` имеет родителя `534a2fee`; переносимая командная конфигурация ИИ-агентов для Pi 1.10.0: 21 роль агента (worker / test-worker / super-worker / pilot-worker / explorers / plan-reviewer / code-reviewer + prepass-варианты / astra-тройка / docs-reader / docs-updater), 6 процедур-скиллов (writing-plans, test-writer, handoff с review-раундами, code-reviewer, claude-worker, claude-review), 5 расширений (fast-explorer-router — маршрутизация моделей по квотам/модальности входа/паузам провайдеров с тестами на подставных ответах; smoke-break; prompt-context; pi-web-fetch-only; curated-skills), разрешительная модель AGENTS.md (Fast-режим только по прямому указанию владельца), manifest.json + `test_manifest.py`, subagents.json `maxConcurrent: 20`). Классификация (подтверждена): `role-topology team kit / workflow config-harness over Pi` (не агент, не chain engine), ближайшие аналоги Agent Skills (#28) / SwarmForge (#29) / bx-dev (#31) / pragmatic-orchestration (#38). Противоречие «GitHub description (Luna/Sol, Codex host) vs README (Pi)» разрешено по истории: до пересборки комплект был dual-host (`.codex/` + `.pi/` overlay), описание относится к прежней версии; Luna/Sol — имена моделей Codex-провайдера, используемые и сейчас. Исследование выполнено 2026-12-21 (Шерлок) по снапшоту `a56997ba89…` (совпадает с постановкой и актуален на дату анализа): создан `orchestration-flow-kit-comparison.md`, строка **#42** (номер из постановки подтверждён — #41 занят afactory), сводка 41/41 → 42/42; 7 гипотез подтверждены (3 — с уточнениями, 2 — с подтверждением пробела у нас: независимого дешёвого фильтра перед полным ревью нет; структурная валидация ролей есть (`bin/validate-roles` в `make check`), нет валидатора инвентаря (файлы ↔ индексные документы) и валидатора скиллов/конвенций); локальные проверки комплекта прогнаны (243 теста, маршрутизатор — против реального Pi SDK 1.10.0 на подставных ответах). Итоговый verdict: 🟡 паттерны (prepass-мини-ревью как advisory-фильтр перед ревью, лимит 4 review-раундов с эскалацией к владельцу и секцией «Закрытие замечаний» per-finding, fail-closed отчёт «пропущенная проверка ≠ пройдено» + исход incomplete, confirmed-quota routing vs обычный 429 + персистентный cooldown между процессами, manifest-валидатор состава, формат публичной «истории ошибки»; plan-gate ready/revise/incomplete ≤2 проходов — R&D) / 🔴 не dependency (GPL-3.0, конфигурация поверх Pi без движка, в PHP-движок не встраивается; личные подписки автора). Статус: research-артефакты готовы; приёмка, done и чекбокс стадии — за тимлидом.

### Этап 2: Сводный анализ (после завершения Этапа 1)

- [x] [TASK-research-agent-frameworks-summary](done/TASK-research-agent-frameworks-summary.todo.md) — Сводная таблица и итоговые рекомендации

## 6. Definition of Done (Критерии приёмки эпика)
- [x] Все индивидуальные research-задачи выполнены
- [x] Каждый comparison-документ создан в `docs/research/`
- [x] Сводная таблица в `docs/research/agent-frameworks-summary.md` создана
- [x] По каждому фреймворку есть вердикт: заимствовать / dependency / не подходит
- [x] Выделены конкретные паттерны для заимствования с приоритетами
- [ ] Evergreen-режим (решение владельца 2026-09-11): эпик закрывается ТОЛЬКО явным решением владельца, а не автоматически по исчерпанию задач. Пока эпик открыт — сводная таблица `docs/research/agent-frameworks-summary.md` остаётся актуальной: comparison-артефакт и строка на каждый исследованный продукт.

## 7. Release Notes and Deployment (Инструкция по релизу)
Не требуется — эпик содержит только исследовательские задачи (docs).

## 8. Risks and Dependencies (Риски и зависимости)
- 10+ фреймворков — значительный объём исследования
- Многие продукты активно развиваются — информация может устареть
- Проприетарные продукты (Claude Code, Copilot, Codex) — анализ только по документации
- Разные языки/экосистемы (Python, TypeScript, Rust, Go) — нужна аккуратность при переносе паттернов в PHP
- Риск незавершённой процессной приёмки TASK-research-bb-agent-ide снят: задача завершена после зелёного CI, все 36/36 исследовательских артефактов приняты.
- ALK быстро развивается; выводы stage `1n` (стадии 1n) привязаны к release (выпуску) `v1.62.0` и main snapshot (снимку основной ветки) 2026-08-12, переносить можно только проверенные паттерны, не Python dependency (зависимость Python).

## 9. Sources (Источники)
- Существующие comparison-документы: `docs/research/framework-comparisons/agent-bernstein-comparison.md`, `docs/research/framework-comparisons/agent-orchestrator-comparison.md`, `docs/research/framework-comparisons/superpowers-brainstorming-comparison.md`
- Ссылки на репозитории и документацию — в индивидуальных задачах

## 10. Comments (Комментарии)
Эпик объединяет все накопившиеся research-задачи в единый трек с чётким финальным артефактом — сводной таблицей. Задачи Этапа 1 можно выполнять в любом порядке и параллельно. Задача Этапа 2 запускается только после завершения всех исследований.

## Change History (История изменений)
| Дата | Автор (роль) | Изменение |
| :--- | :--- | :--- |
| 2026-08-14 | Тимлид Алекс (pi) | Stage 1k, отчёт qm и строка #32 готовы к review, задача не done. |
| 2026-04-21 | Тимлид Алекс (pi) | Создание эпика |
| 2026-04-22 | Технический писатель Гермиона (pi) | Все 11 задач выполнены. Эпик завершён. |
| 2026-04-22 | Тимлид Алекс (pi) | Постфактум ревью всех 11 отчётов через сабагентов (участие: Ревьювер Бэка Пуаро, Архитектор Локи). 5 критических и 15+ значимых исправлений. PR #52. |
| 2026-06-13 | Тимлид Алекс (pi) | Добавлена research-задача по addyosmani/agent-skills. |
| 2026-06-13 | Аналитик Шерлок (pi) | Stage 1g: исследование Agent Skills подготовлено, задача ожидает review и финализацию оркестратором. |
| 2026-06-13 | Тимлид Алекс (pi) | Stage 1g: TASK-research-agent-skills принята, переведена в done и подготовлена к merge PR #258. |
| 2026-06-18 | Тимлид Алекс (pi) | Эпик reopened: добавлена стадия 1h — TASK-research-swarm-forge (unclebob/swarm-forge, tmux-based swarm orchestration от R.C. Martin). SwarmForge концептуально ближе всего к нашей системе ролей/AGENTS.md/conventions; предварительный verdict: заимствовать паттерны, не dependency. |
| 2026-06-18 | Тимлид Алекс (pi) | Stage 1h: TASK-research-swarm-forge принята (PR #272, verdict 🟡 паттерны / 🔴 не dependency, 29/29). Эпик возвращён в `done`. |
| 2026-07-10 | Аналитик Шерлок (pi) | Эпик reopened (статус `in_progress`, стадия `1i`): добавлена постановка TASK-research-onorca-ade — Orca ADE (stablyai/orca, MIT, TypeScript/Electron, ≈15.3k★, YC-backed). Orca — система ручной оркестрации (ADE/harness поверх coding-агентов в worktrees), не coding-агент → отнесён в этот эпик по прецеденту oh-my-openagent (#23). Ближайшие аналоги: SwarmForge (#29), AgentCraft (#16), Sandcastle (#20). Предварительный verdict: 🟡 паттерны / 🔴 не dependency. |
| 2026-07-10 | Тимлид Алекс (pi) | Stage 1i: TASK-research-onorca-ade выполнена — comparison-отчёт `orca-ade-comparison.md`, строка `Orca ADE` (#30) в summary (`30 / 30`). Verdict 🟡 заимствовать паттерны (parallel fan-out comparison, structured worker_done/dispatch-id, BYO runner ergonomics, worktree isolation, live monitoring) / 🔴 не dependency. Code review Архитектор Локи → Approval (5 CR устранены, сверено с `skills/orchestration/SKILL.md` и `src/main/runtime/orchestration/db.ts`). Задача перенесена в `done/`. |
| 2026-07-26 | Аналитик Шерлок (pi) | Эпик reopened (статус `in_progress`, стадия `1j`): добавлено исследование `TASK-research-bx-dev-skill` — `bish-x/bx-dev-skill` (`$bx-dev`, Codex-skill/manual workflow harness). Классификация: система оркестрации/harness, не coding-агент, по прецеденту oh-my-openagent #23 / Orca ADE #30. Предварительный verdict: 🟡 паттерны (session-state `.bx-dev/`, strict flags, scout-plan gate, MERGE-PROTOCOL, conventional commit per task, optional QA, skill-library governance) / 🔴 не dependency (Codex-specific, no retry/CB/quality gates/budget/fix_iterations parity). |
| 2026-07-26 | Тимлид Алекс (pi) | Stage 1j: TASK-research-bx-dev-skill выполнена — comparison-отчёт `bx-dev-skill-comparison.md`, строка `bx-dev` (#31) в summary (`31 / 31`). Verdict 🟡 заимствовать паттерны (strict workflow flags, scout-plan approval gate, session-state resume metadata, structured single-shot subagent report/close contract, optional post-commit QA flag, MERGE-PROTOCOL artifact, skill-library router/manifest) / 🔴 не dependency (Codex-specific, нет retry/CB/quality gates/budget/fix_iterations). Code review Архитектор Локи → 1 CR (порядок commit/QA в lifecycle) → доработка Шерлока → повторное ревью Approval (св. со `skills/bx-dev/SKILL.md` Step 9/10). `make md-links`/`validate-todo` — зелёные. Задача перенесена в `done/`. |
| 2026-08-03 | Тимлид Алекс (pi) | TASK-research-deepagents перенесён из этого эпика в `EPIC-research-coding-agents-comparison` (стадия `1k` там): deepagents — CLI-агент кодинга по аналогии с Claude Code («Inspired by Claude Code»), не фреймворк оркестрации. |
| 2026-08-03 | Тимлид Алекс (pi) | Эпик reopened (стадия `1k`): добавлена постановка TASK-research-qm — `yc-software/qm` (TypeScript/Node, MIT, ≈8.8k★; multiplayer/multi-tenant agent-платформа-оркестратор над внешними харнесами Pi/OpenCode/Codex/Claude Code: scopes, Slack+web, per-scope durable sandbox, shared skills governance, security postures + command policy, deployment-directory контракт + `qm` CLI, interface-backed субстраты). Классификация: multiplayer/multi-tenant platform-оркестратор / harness-over-external-agents, ближайший аналог Orca ADE (#30), по прецеденту OmO (#23)/bx-dev (#31). Предварительный verdict: 🟡 паттерны / 🔴 не dependency. |
| 2026-08-03 | Тимлид Алекс (pi) | Эпик reopened (стадия `1l`): добавлена постановка TASK-research-omnigent — `omnigent-ai/omnigent` (Python, Apache-2.0, ≈8k★, alpha; open-source meta-harness над Claude Code/Codex/Cursor/OpenCode/Hermes/Pi + custom YAML: multi-device, cloud+OS sandboxing, policies, multi-agent supervision). Классификация: meta-harness / orchestration platform over external agents, ближайший аналог qm (#32), по прецеденту Orca ADE (#30)/OmO (#23). Предварительный verdict: 🟡 паттерны / 🔴 не dependency. |
| 2026-08-11 | Аналитик Шерлок (pi) | Эпик reopened стадией `1m`: добавлена и выполнена постановка TASK-research-herdr по `herdrdev/herdr` `v0.8.0`. Herdr классифицирован как terminal agent runtime / control surface над внешними coding agents, а не chain engine. Создан `herdr-comparison.md`, заполнена строка #34; текущий прогресс — 32 завершённых из 34 запланированных исследований. Verdict: 🟡 заимствовать lifecycle/wait/ownership/worktree patterns; 🔴 не core dependency; 🟢 допустим как опциональная ручная среда. |
| 2026-08-11 | Тимлид Алекс (pi) | Stage 1m: TASK-research-herdr принята пользователем, переведена в `done` и подготовлена к слиянию PR #340 (замена PR #339 из-за неверной идентичности отправителя). |
| 2026-08-12 | Тимлид Алекс (pi) | Для Stage 1m создан PR #340 с отправкой ветки только от GitHub App; PR #339 заменён из-за блокировки правилом последнего отправителя. |
| 2026-08-12 | Аналитик Шерлок (pi) | Эпик reopened стадией `1n`: создана и выполнена research-задача TASK-research-agent-lifecycle-kit по `avksp/agent-lifecycle-kit` `v1.62.0`. ALK классифицирован как provider-neutral lifecycle/evidence controller (нейтральный контроллер жизненного цикла и доказательств) вокруг внешних coding agents (агентов программирования), не coding agent и не chain engine (движок цепочек). Создан `agent-lifecycle-kit-comparison.md`, заполнена строка #35; текущий прогресс — 33 завершённых из 35 запланированных исследований, #32 `qm` и #33 `omnigent` остаются незавершёнными. Verdict (вердикт): 🟡 заимствовать frozen-plan/proof/adapter-support patterns (паттерны замороженного плана, доказательств и поддержки адаптеров); 🔴 не core dependency (не основная зависимость). |
| 2026-08-12 | Аналитик Шерлок (pi) | Stage 1n: TASK-research-agent-lifecycle-kit принята после self-review (самопроверки) и независимого Approval (одобрения) Пуаро, переведена в `done`, ссылка обновлена на `todo/done/`, создан PR #342. |
| 2026-08-14 | Аналитик Шерлок (pi) | Stage 1l: артефакты TASK-research-omnigent подготовлены к review — создан `omnigent-comparison.md`, заполнена строка сводки #33, verdict 🟡 паттерны / 🔴 не dependency (Python, alpha, multi-device collaboration-платформа, нет chain-level resilience). Задача помечена «Статус: review» и не отмечена done — ожидает review и PR. |

| 2026-08-15 | Тимлид Алекс (pi) | Stage 1l: TASK-research-omnigent принята, переведена в `done`; ссылка обновлена на `TASK-research-omnigent.todo.md`, PR #346 готов к слиянию. |

| 2026-08-15 | Тимлид Алекс (pi) | Stage 1k: TASK-research-qm принята, переведена в `done`; ссылка обновлена на `TASK-research-qm.todo.md`, PR #347 готов к слиянию. |
| 2026-08-29 06:34:56 (1787960096) | Аналитик Шерлок (pi) | Эпик reopened стадией `1o`: создана постановка TASK-research-bb-agent-ide по `getbb.app`. bb предварительно классифицирован как `agentic IDE / control surface` над внешними coding agents, а не самостоятельный coding agent; ближайшие аналоги — Orca ADE, qm, omnigent и Herdr. Исследование и research-артефакты на этапе постановки не выполнялись. |
| 2026-08-29 | Аналитик Шерлок (pi) | Stage `1o`: по `bb-app` 0.40.0 / snapshot `fc94f46c13b89f54e9c8ba53600352df64b81798` подготовлены `bb-comparison.md` и строка #36, поэтому набор исследовательских артефактов составляет 36/36. Классификация уточнена: core — provider-neutral agentic IDE/control surface, дополнительно поставляется отключённый по умолчанию durable QuickJS Workflows plugin. Verdict: 🟡 паттерны / 🔴 не core dependency / 🟢 optional manual environment после проверки ownership/security. TASK и чекбокс стадии оставлены `in_progress` до процессной приёмки; процессный статус не уменьшает готовый набор артефактов. |
| 2026-08-29 | Аналитик Шерлок (pi) | Повторная самопроверка: критерий «Все индивидуальные research-задачи выполнены» возвращён в незавершённое состояние в соответствии с `status: in_progress` задачи bb; устаревший риск о незавершённых qm и omnigent заменён актуальной процессной зависимостью от приёмки bb. |
| 2026-08-29 | Аналитик Шерлок (pi) | Stage `1o`: research-артефакты доработаны по замечаниям Ревьювера Бэка Пуаро; усилены доказательства Ajv и политики повторов, унифицирован формат отчёта и уточнены границы утверждений о поставщиках и MCP. |
| 2026-08-29 | Аналитик Шерлок (pi) | Stage `1o`: после процессной приёмки TASK-research-bb-agent-ide и зелёного CI задача переведена в `done`; завершены все индивидуальные research-задачи и 36/36 исследовательских артефактов, эпик возвращён в `done`. |
| 2026-09-11 | Тимлид Алекс (pi) | Эпик переоткрыт: в трек перенесено исследование TASK-research-t3-code (T3 Code) из EPIC-research-orchestration-articles по решению владельца — T3 Code является продуктом-оркестратором, а не статьёй. |
| 2026-09-11 | Тимлид Алекс (pi) | По решению владельца за эпиком закреплён evergreen-режим: новые агент-оркестраторы пополняют трек новыми задачами Этапа 1; закрытие — только явным решением владельца. |
| 2026-09-22 | Тимлид Алекс (pi) | Эпик открыт стадией `1p`: создана постановка TASK-research-pragmatic-orchestration по итогам предварительного ресерча `CodeAlive-AI/pragmatic-orchestration` (предложение пользователя подтверждено). Классификация предварительно: orchestration skill suite / delegation layer над внешними CLI-агентами; исследование и research-артефакты на этапе постановки не выполнялись. |
| 2026-09-22 | Аналитик Шерлок (pi) | Stage `1p`: по snapshot main 2026-09-21 (commit `a72695dd…`) подготовлены `pragmatic-orchestration-comparison.md`, строка #38 в summary (сводка 38/38, синхронизированы также тренды за T3 Code #37) и отчёт агента; 7 гипотез тимлида проверены (5 подтверждены, 2 с уточнениями). Ревью Бэка Пуаро: одобрено, 12/12 выборочных сверок с первоисточником, 4 минорных замечания устранены. |
| 2026-09-22 | Тимлид Алекс (pi) | Stage `1p`: после зелёного CI задача переведена в `done`; итоговый verdict: 🟡 паттерны (steer delivery lifecycle, closed events, fail-closed матрица, deviation journal, fake-CLI tests) / 🔴 не dependency. PR #406 готов к апруву. |
| 2026-09-22 | Аналитик Шерлок (pi) | Stage `1p`: по snapshot `a72695dded7e2f28c185c3a2d770b26eb45528fa` подготовлены `pragmatic-orchestration-comparison.md`, отчёт агента и строка #38; сводка доведена до 38/38. Подтверждены паттерны steer mailbox/evidence, closed events, fail-closed capabilities, deviation journal, native session locators и fake-CLI tests; уточнено, что semantic dedup review выполняет LLM-судья. Verdict: 🟡 паттерны / 🔴 не dependency; ACP не рекомендован для текущего batch-контракта. TASK и чекбокс стадии оставлены `in_progress` до процессной приёмки. |
| 2026-09-23 | Аналитик Шерлок (pi) | Stage `1q`: по snapshot `fec042766488cfb2627f1998897b1cc0fc238d3f` подготовлены `strands-harness-sdk-comparison.md` и строка #39; сводка доведена до 39/39. Проверены семь гипотез: три подтверждены, две уточнены, одна подтверждена с отрицательным текущим решением, одна опровергнута терминологически при подтверждённой потребности. Verdict: 🟡 заимствовать termination/policy/defaults/state/observability/eval patterns / 🔴 не dependency. TASK и чекбокс стадии оставлены `in_progress` до процессной приёмки. |
| 2026-09-23 | Тимлид Алекс (pi) | Stage `1q`: самопроверка (2 замечания — терминология doc-style и неоднозначность ограничителей A2A) и ревью Бэка Пуаро (20 выборочных сверок, 19 подтверждены) пройдены, 2 минорных CR ревью устранены. Задача переведена в `done`, PR #407 создан от имени `prikotov-agent[bot]` и готов к апруву. |
| 2026-11-26 | Тимлид Алекс (pi) | Эпик открыт стадией `1r`: создана постановка TASK-research-afactory по итогам предварительного ресерча `PakhomovAlexander/afactory` (предложение пользователя подтверждено). Классификация предварительно: multi-agent review/task pipeline orchestrator / harness over external coding agents (Claude/Codex/Pi), ближайшие аналоги ALK (#35) / pragmatic-orchestration (#38); исследование и research-артефакты на этапе постановки не выполнялись. |
| 2026-12-14 | Тимлид Алекс (pi@glm-5.3-flash~high) | Эпик открыт стадией `1s` (evergreen): создана постановка TASK-research-paseo по находке владельца — Paseo (`getpaseo/paseo` `v0.21.3`, TypeScript, ~28k★, «agentic development environment»: desktop + mobile control surface над 30+ внешними coding-агентами, E2EE-релей, schedules/release radar). Классификация предварительно: multi-agent orchestration platform / control surface (ADE) over external agents, ближайшие аналоги Orca ADE (#30) / qm (#32) / omnigent (#33) / Herdr (#34) / bb (#36) / T3 Code (#37). Риск лицензии (`NOASSERTION` против «open source») зафиксирован в постановке; исследование и research-артефакты на этапе постановки не выполнялись. |
| 2026-12-16 | Аналитик Шерлок (pi@glm-5.3-flash~high) | Stage `1s`: по snapshot `main` 2026-12-15 (SHA `9b3fbfe57767…`, окно анализа 17:33–17:45 UTC; релизы v0.21.3 и v0.21.4) подготовлены `paseo-comparison.md` и строка #40; сводка доведена до 40/40. Пять гипотез постановки проверены: риск лицензии опровергнут (LICENSE = Apache-2.0 с преамбулой, `NOASSERTION` — артефакт детектора), модель оркестрации уточнена (три слоя: ручная поверхность + агентная оркестрация через инструменты + детерминированная автоматизация), remote-модель подтверждена (Noise NK E2EE-релей, zero-knowledge, самохостинг; Hub — мимо релея), «Release Radar» признан маркетинговым макетом без документированной реализации (реальны schedules/heartbeats/PR-watches), потребление артефактов уточнено (producer SKILL.md, AGENTS.md не управляется). Пересчитаны тренды: agent loop 20/40, SKILL.md 31/40, MCP 22/40, compression 15/40, sub-agents 27/40; добавлен девятнадцатый уровень абстракции. Verdict: 🟡 паттерны / 🔴 не dependency / 🟢 optional manual environment. TASK и чекбокс стадии оставлены `in_progress` до процессной приёмки. |
| 2026-12-16 | Тимлид Алекс (pi@glm-5.3-flash~high) | Stage `1s`: самопроверка и ревью пройдены — полное ревью Бэка Пуаро (32 выборочные сверки с первоисточниками, фактических ошибок не найдено) дало 1 обязательное замечание (таблица сравнения 6 осей против заявленных 7) и 4 мелких; после доработки Шерлока (добавлена ось Extensibility, снимок привязан к SHA с методикой подтверждения, терминология и подсчёты исправлены) верификационное ревью — одобрено. Задача переведена в `done`, PR https://github.com/prikotov/task-orchestrator/pull/580 создан от имени `prikotov-agent[bot]` и готов к апруву. |
| 2026-12-16 | Аналитик Шерлок (pi) | Нормализация формата акторов (author/assignee и строки «История изменений») к канону «роль (агент)» по задаче TASK-chore-todo-md-legacy-validation; содержание строк сохранено. |
| 2026-12-18 | Тимлид Алекс (pi@glm-5.3-flash~high) | Эпик открыт стадией `1t` (evergreen): создана постановка TASK-research-orchestration-flow-kit по находке владельца — orchestration-flow-kit (`Kacep91/orchestration-flow-kit`, GPL-3.0, 12★, снапшот main `a56997b` от 2026-12-18; переносимая командная конфигурация ИИ-агентов для Pi 1.10.0: 21 роль, 6 процедур, 5 расширений, независимые review-раунды, prepass-ревьюеры, маршрутизация моделей по квотам, manifest-валидатор состава). Классификация предварительно: role-topology team kit / workflow config-harness over Pi, ближайшие аналоги Agent Skills (#28) / SwarmForge (#29) / bx-dev (#31) / pragmatic-orchestration (#38). Противоречие «описание репозитория на GitHub (Luna/Sol, Codex host) против README (Pi 1.10.0)» зафиксировано в постановке; исследование и research-артефакты на этапе постановки не выполнялись. |
| 2026-12-21 09:49:12 UTC (1797846552) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Stage 1r: по TASK-research-afactory подготовлены research-артефакты — docs/research/framework-comparisons/afactory-comparison.md и строка #41 в summary (41/41; номер #40 из постановки к моменту исполнения занял Paseo stage 1s). Объект — релиз v0.15.4 (2026-12-09) и main 278b5cde от 2026-12-21 (постановка фиксировала v0.15.2/7760fd1c; расхождение задокументировано). Гипотезы: 6 подтверждены (2 с пробелом у нас), 1 с ограничением. Verdict: 🟡 паттерны / 🔴 не dependency. Чекбокс стадии не отмечен, задача остаётся in_progress — приёмка за тимлидом. |
| 2026-12-21 10:12:08 UTC (1797847928) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Доработка по ревью Бэка Пуаро (docs/agents/reports/code-reviewer-backend/2026-12-21_10-07_afactory-research-review.md, вердикт CHANGES REQUESTED): R1 — переформулировано сравнение по error handling в строке этапа 1r (у afactory есть bounded repair после embedded review и политика раундов ревью `max_rounds`/`clean_rounds`/`allow_targeted_repairs`; нет chain-level конструктора `fix_iterations`, CB и fallback routing); N7 — статус этапа 1r приведён к `review`; O3 — числа постановки (~20 крейтов, 357 ADR) помечены как числа постановки с фактическими 30 крейтов/376 файлов ADR для `v0.15.4`. Синхронные правки comparison-отчёта (§1/§7.1/§10/§12/§13), summary (строка #41, Executive Summary, §1 трендов, Change History) и задачи описаны в их записях Change History и в отчёте о доработке. Файл TASK-research-orchestration-flow-kit.todo.md (поле branch, другая задача) не затрагивался. |
| 2026-12-21 10:22:00 UTC (1797848520) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Второй проход по верификации ревьюера (§11 отчёта docs/agents/reports/code-reviewer-backend/2026-12-21_10-07_afactory-research-review.md): O9 — 73★ в строке этапа 1r помечено как число постановки с фактическим 102★ на 2026-12-21 (симметрично закрытию O3 по крейтам/ADR). Правки второго прохода в других артефактах (N1-r/N2-r/N9 — comparison-отчёт и summary; O8/O12 — summary; O10 — задача) описаны в Change History соответствующих файлов и в fix-отчёте docs/agents/reports/system-analyst/2026-12-21_10-13_afactory-review-fixes.md (раздел «Второй проход»). Больше строка этапа и front matter эпика не менялись. |
| 2026-12-21 10:45:50 UTC (1797849950) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Stage `1t`: по TASK-research-orchestration-flow-kit подготовлены research-артефакты — docs/research/framework-comparisons/orchestration-flow-kit-comparison.md и строка #42 в summary (42/42; номер #42 подтверждён — #41 занят afactory stage 1r). Объект — снапшот main a56997ba892db1483788ad6dd3e8bf2ad82834d5 от 2026-12-18 (совпадает с постановкой и актуален на 2026-12-21; репозиторий получен самостоятельно через прокси). Расхождения с постановкой: «история сжата в один коммит» опровергнуто (15 коммитов, у пересборки есть родитель 534a2fee), 12★ → фактически 17★. Противоречие «GitHub description vs README» разрешено: до пересборки комплект был dual-host (.codex/ + .pi/ overlay), описание устарело. Гипотезы: все 7 подтверждены (3 — с уточнениями, 2 — с подтверждением пробела у нас). Локальные проверки комплекта прогнаны: manifest 1, policy 12, claude-review runner 53, jev-advice 17, review-round 131 (7 skip — задокументированная совместимость), quota-router 29/29 против реального Pi SDK 1.10.0 на подставных ответах. Пересчёт трендов: agent loop 20/42, SKILL.md 32/42, MCP 22/42, compression 15/42, security 9/42, sub-agents 29/42, уровни абстракции 20→21, языковая таблица. Verdict: 🟡 паттерны (prepass, лимит раундов+dispositions, fail-closed отчёт, confirmed-quota routing, manifest-валидатор, «история ошибки»; plan-gate — R&D) / 🔴 не dependency (GPL-3.0, конфигурация поверх Pi без движка). Чекбокс стадии не отмечен, задача in_progress — приёмка, done и чекбокс стадии за тимлидом. |
| 2026-12-21 11:12:56 UTC (1797851576) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Stage `1t`: доработка research-артефактов по ревью Бэка Пуаро (docs/agents/reports/code-reviewer-backend/2026-12-21_11-05_orchestration-flow-kit-research-review.md, вердикт CHANGES REQUESTED). R-1 — в comparison-отчёте добавлен пропущенный профиль `code-reviewer` (нативная Medium-линия, Sol 6.2, входит в `FIXED_ROLES`): §3 «Каноническое ревью» и §5 «Уровни и линии»/«Availability» (правило включения нативной Medium-линии); сводка #42 и строка этапа 1t выше синхронны. N-1 — manifest.json: 74 файла (не 84). N-2 — skipped везде уточнён: 131 тест, 7 skipped = 6 — нет `session-metrics` + 1 — macOS-only restricted check; 243 = 236 passed + 7 skipped. N-3 — план реализации задачи отмечен 7/7. N-4 — цитаты приведены к дословным/помечены пересказы. N-5 — пробел с валидатором переформулирован (структурная валидация ролей есть — `bin/validate-roles`; нет валидатора инвентаря и скиллов/конвенций). N-6 — frontmatter-исключения (`plan-simplicity`, `general-purpose`). O-1…O-5 — закрыты (условный шестой аспект prepass, группировка в отчёте аналитика, датировка чисел todo-md validate, легенда вердиктов сводки, «совпадение списка путей» вместо «посимвольно»). Предыдущие записи Change History не переписывались. Отчёт о доработке — docs/agents/reports/system-analyst/2026-12-21_11-15_orchestration-flow-kit-review-fixes.md. Чекбокс стадии по-прежнему не отмечен — приёмка за тимлидом. |
| 2026-12-21 | Тимлид Алекс (pi) | Батч этапов 1r/1t завершён и закрыт: TASK-research-afactory (afactory v0.15.4 — 🟡 паттерны / 🔴 не dependency; строка #41, 41/41) и TASK-research-orchestration-flow-kit (orchestration-flow-kit a56997b — 🟡 паттерны / 🔴 не dependency; строка #42, 42/42; 42 исследования). Обязательные замечания и верификационные проходы закрыты (APPROVE); задачи перенесены в `todo/done/`, чекбоксы этапов 1r/1t отмечены. PR: https://github.com/prikotov/task-orchestrator/pull/606. |
