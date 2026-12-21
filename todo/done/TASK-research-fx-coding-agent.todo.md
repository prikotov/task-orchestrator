---
type: docs
created: 2026-12-05 07:51:39 (1796457099)
due: 
started: 2026-12-21 07:50:44 UTC (1797839444)
completed: 2026-12-21 08:48:49 UTC (1797842929)
cancelled: 
value: V3
complexity: C3
priority: P2
cost_plan: 
cost_fact: 
depends_on: 
epic: EPIC-research-coding-agents-comparison
author: Тимлид Алекс (pi@glm-5.3-flash~high)
assignee: Аналитик Шерлок (pi@glm-5.3-flash~high)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/research-coding-agents-batch
pr: https://github.com/prikotov/task-orchestrator/pull/605
status: done
---

# TASK-research-fx-coding-agent: Ресёрч: fx (Vercel Labs) — CLI coding agent на Zig

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- В evergreen-треке CLI-агентов кодинга накоплено 24+ исследованных кандидата для сабагент-интеграции в роли команды task-orchestrator, но новый кандидат не исследован: **fx** (https://fx.sh/, https://github.com/vercel-labs/fx) — coding agent harness и CLI, написанные на **Zig** от Vercel Labs (Apache-2.0, v0.0.18, бинарник 6.87 MiB, статус experimental).
- Заявленные особенности: минимализм и производительность «от системного промпта до набора инструментов»; shell-like UI (сохранение scroll-истории, активность инструментов внутри разговора, полный транскрипт по требованию); экономия контекста (компактные tool-схемы, скиллы и MCP-схемы загружаются по необходимости); одиночный запрос без фонового сервиса (`fx ask`); встраиваемость (**libfx** как библиотека, включая WebAssembly — агент и терминал в браузере, приложение контролирует storage/tools/network); model/provider agnostic (локальные модели, гейтвеи типа LiteLLM, прямые API, подписки); `llms.txt`/`llms-full.txt` для больших контекстов.
- Неизвестно: реальный CLI-поверхность и headless/JSON-режим (К6 — главный блокер интеграции), поддержка замены/дополнения системного промпта (К1), формат скиллов (свой или agentskills.io SKILL.md) и `.agents/skills/` (К3/К5), AGENTS.md (К4), вывод токенов/стоимости (К7), зрелость (v0.0.x, «use at your own risk») — без этого нельзя решить, подходит ли fx как сабагент для ролей команды.

### Варианты или путь решения (Solution Sketch)
- Добыть полное содержание источников: документацию https://fx.sh/docs/ (включая `llms-full.txt` — все страницы одним файлом), репозиторий vercel-labs/fx (README, исходники, changelog), установочный скрипт setup.sh; зафиксировать с датой обращения.
- Исследовать fx по единой методологии CLI-трека из 10 критериев (К1 промпт, К2 роль, К3 скиллы, К4 AGENTS.md, К5 .agents/skills/, К6 JSON-режим, К7 токены, К8 free tier, К9 провайдеры, К10 лицензия); акцент на К6 (headless/JSON для сабагент-запуска) и К1 (замена системного промпта под роль).
- Проверить embeddability-заявления (libfx, WASM) — как библиотечный контракт для встраивания агента в larger systems: это отдельный профиль полезности помимо CLI (прецедент оценки SDK: deepagents, deepseek-harness).
- Написать comparison-отчёт `docs/research/coding-agents/fx-comparison.md` и добавить строку в сводную таблицу `docs/research/coding-agents-summary.md`.

### Ожидаемый результат (Expected Result)
- Comparison-документ `docs/research/coding-agents/fx-comparison.md` по 10 критериям CLI-трека с evidence и вердиктом: подходит / частично подходит / не подходит.
- Обновлённая сводная таблица `docs/research/coding-agents-summary.md` (новая строка, ранжирование при необходимости).
- Отдельный вывод по SDK-профилю: пригоден ли libfx для программной интеграции в task-orchestrator (помимо CLI-сабагента).
- Аналитический отчёт в `docs/agents/reports/system-analyst/`.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> **Job Story:** Когда мы подключаем AI-агентов как сабагентов к ролям команды и выбираем кандидатов по систематическим критериям, я хочу исследовать fx (Vercel Labs, Zig) — минималистичный, встраиваемый и model-agnostic CLI-агент — чтобы по единой методологии решить, пригоден ли он как сабагент для ролей и/или как встраиваемая библиотека (libfx) для программной интеграции.

### Цель по SMART (Goal)
Исследовать fx (v0.0.18, vercel-labs/fx) по единой методологии из 10 критериев CLI-трека. Создать отчёт `docs/research/coding-agents/fx-comparison.md` с evidence по каждому критерию и вердиктом подходит/частично/не подходит; обновить строку в `docs/research/coding-agents-summary.md`; дать отдельную оценку SDK-профиля libfx (включая WASM-ограничения) — по прецеденту deepagents/deepseek-harness.

## 2. Контекст и Границы (Context and Scope)

- **Объект:** fx — coding agent harness и CLI на Zig от Vercel Labs. Ключевые блоки содержания: бинарник 6.87 MiB без фонового сервиса; `fx ask` — одиночный запрос; shell-like UI (scroll history, tool activity в разговоре); context-efficient (компактные tool-схемы; ленивая загрузка скиллов и MCP-схем); libfx для встраивания + WebAssembly (агент/терминал в браузере; приложение контролирует storage, tools, network; демо на сайте через just-bash, требует JSPI — Safari 27+/Chrome); model/provider agnostic (локальные модели, гейтвеи, прямые API, подписки — switch provider в сессии не заявлен); `llms.txt`/`llms-full.txt`; статус experimental («use at your own risk, frequent changes»); лицензия Apache-2.0; платформы macOS/Linux.
- **Где делаем:** `docs/research/coding-agents/fx-comparison.md`, `docs/research/coding-agents-summary.md`, `todo/EPIC-research-coding-agents-comparison.todo.md` (change history), отчёт в `docs/agents/reports/system-analyst/`.
- **Прецеденты для переиспользования:** структура comparison-отчётов и строки сводной таблицы — `docs/research/coding-agents/deepseek-harness-comparison.md` (последний полный отчёт), `docs/research/coding-agents/nanocoder-comparison.md`; оценка SDK-профиля — `todo/done/TASK-research-deepagents.todo.md` (SDK: ✅ отдельная программная интеграция 9/10), `todo/done/TASK-research-deepseek-harness.todo.md` (JSON-RPC SDK TS+Python).
- **Связь с нашим процессом (для маппинга):** наш базовый харнесс Pi и форк OMP — кандидаты-лидеры CLI-трека; минимализм fx пересекается с тезисом Freehand (Microsoft) «меньше структуры — лучше» (`todo/done/TASK-research-microsoft-freehand.todo.md` — параллельное исследование в треке подходов: fx не заявляет bitter lesson, но тоже минималистичен); embeddability libfx родственна нашей задаче запуска раннеров (`src/Module/AgentRunner/`). **Не путать:** fx (Vercel Labs, Zig) и Freehand (Microsoft Research, Python) — разные продукты.
- **Текущее состояние трека:** 24+ агента исследованы (evergreen); лидер — OMP (10/10), базовый Pi — fallback/baseline.
- **Границы (Out of Scope):** написание кода интеграции — только исследование; performance-бенчмарки; глубокий реверс всех исходников Zig — анализ на уровне документации, CLI-поверхности и публичного кода (README, changelog, примеры); покупка подписок/ключей провайдеров для проверки free tier.

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [x] **Критерии 1–10** по единой методологии эпика (К1 промпт, К2 роль, К3 скиллы, К4 AGENTS.md, К5 .agents/skills/, К6 JSON-режим, К7 токены, К8 free tier, К9 провайдеры, К10 лицензия) — с evidence (цитаты/снимки документации и CLI)
- [x] Акцент на интеграционных блокерах: К6 (headless/JSON для сабагент-запуска — есть ли он, потоковый ли) и К1 (замена/дополнение системного промпта под роль)
- [x] Вердикт: подходит / частично подходит / не подходит — с обоснованием и баллами (макс. 30)
- [x] SDK-оценка libfx отдельным профилем: контракт встраивания (storage/tools/network под контролем приложения), WASM-ограничения (JSPI), пригодность для программной интеграции в task-orchestrator
- [x] Строка в `docs/research/coding-agents-summary.md` обновлена; декларации сайта (стоимость, «концise tool schemas») сверены по документации/репозиторию

### 🟡 Желательно (Should Have)
- [x] Сопоставление философии fx (Zig-минимализм, ленивые скиллы/MCP) с нашими лидерами (Pi/OMP) — что из их экономии контекста релевантно запуску наших сабагентов
- [x] Кросс-ссылка на `TASK-research-microsoft-freehand` (трек подходов): сопоставить «минимализм инструментов» двух продуктов, не смешивая их
- [x] Проверка установки (setup.sh → бинарник) в песочнице без ключей: фактический CLI-хелп, доступность `fx ask` без фонового сервиса

### ⚫ Won't Have (Не будем делать)
- [ ] Код интеграции, бенчмарки производительности, реверс закрытых компонентов, покупка подписок

## 4. План реализации (Implementation Plan)
1. [x] Добыть содержание: https://fx.sh/docs/ (через llms-full.txt), репозиторий vercel-labs/fx (README, changelog, публичный код), setup.sh; зафиксировать дату обращения
2. [x] Актуализировать методологию и формат: `docs/research/coding-agents-summary.md`, прецеденты отчётов (deepseek-harness, nanocoder, deepagents)
3. [x] Проверить критерии по документации и (по возможности) локальному CLI в песочнице; декларации пометить явно
4. [x] Оценить 10 критериев; составить вердикт с баллами; отдельно — SDK-профиль libfx
5. [x] Создать отчёт `docs/research/coding-agents/fx-comparison.md` и строку в `docs/research/coding-agents-summary.md`
6. [x] Аналитический отчёт в `docs/agents/reports/system-analyst/`; обновить change history эпика; `make md-links validate-todo validate-language`

## 5. Критерии приёмки (Definition of Done)
- [x] Отчёт создан: все 10 критериев оценены с evidence, вердикт с баллами сформулирован
- [x] К6 и К1 (интеграционные блокеры) разобраны явно — с фактическим CLI-поверхностью, а не маркетинговым описанием
- [x] SDK-профиль libfx оценён отдельно (включая ограничения WASM/JSPI)
- [x] Строка в `docs/research/coding-agents-summary.md` добавлена/обновлена
- [x] Аналитический отчёт создан
- [x] `php vendor/bin/todo-md validate TASK-research-fx-coding-agent` — зелёный

## 6. Самопроверка (Verification)
```bash
php vendor/bin/todo-md validate TASK-research-fx-coding-agent
```
- Ожидаемый вывод: валидация без ошибок; фактический вывод: `OK` (прогон автора при постановке — успешно).
- После выполнения задачи (прогон исполнителя 2026-12-21; артефакты на месте):
```bash
ls docs/research/coding-agents/fx-comparison.md
grep -n "fx" docs/research/coding-agents-summary.md | head
make md-links validate-todo validate-language
```

## 7. Риски и зависимости (Risks and Dependencies)
- **Experimental-статус и v0.0.x.** Сами авторы предупреждают «frequent changes, use at your own risk»: вердикт может устареть к моменту интеграции — фиксировать версию (v0.0.18) и дату обращения; при заметном обновлении — дельта-обновление строки таблицы по прецеденту ZCode.
- **Маркетинг против CLI.** Часть особенностей (компактные схемы, ленивая загрузка) — декларации лендинга; сверять по документации/репозиторию/CLI-хелпу.
- **WASM-ограничения.** Демо в браузере требует JSPI (Safari 27+/Chrome) — не переносить веб-возможности на CLI-вердикт автоматически.
- Зависимостей от других задач нет; эпик ведётся в evergreen-режиме.

## 8. Источники (Sources)

- [fx.sh — сайт проекта](https://fx.sh/) — лендинг: описание, фичи, установка
- [vercel-labs/fx — репозиторий](https://github.com/vercel-labs/fx) — исходники, README, changelog
- [Документация fx](https://fx.sh/docs/) и [llms-full.txt](https://fx.sh/llms-full.txt) — все страницы одним файлом для больших контекстов

**Внутренние источники:**

- `docs/research/coding-agents-summary.md` — методология 10 критериев и сводная таблица (новая строка)
- `todo/done/TASK-research-pi-coding-agent.todo.md`, `todo/done/TASK-research-omp-coding-agent.todo.md` — базовый харнесс и лидер трека
- `todo/done/TASK-research-deepagents.todo.md`, `todo/done/TASK-research-deepseek-harness.todo.md` — прецеденты SDK-оценки
- `todo/done/TASK-research-microsoft-freehand.todo.md` — параллельное исследование минимализма в треке подходов (кросс-ссылка, не смешивать продукты)

## 9. Комментарии (Comments)

**Контекст постановки (для исполнителя):** задача добавлена по запросу владельца (2026-12-05) в evergreen-трек CLI-агентов вместе с задачами подходов TASK-research-microsoft-freehand и TASK-research-cairn-graph-orchestration. fx — классический кандидат CLI-трека (10 критериев); особое внимание — К6 (headless/JSON) и К1 (промпт под роль): без них сабагент-интеграция невозможна независимо от элегантности Zig-минимализма. SDK-профиль libfx — вторичный результат: если контракт встраивания окажется зрелым, это отдельная ценность для программной интеграции (прецедент deepagents).

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-05 07:51:39 (1796457099) | Тимлид Алекс (pi@glm-5.3-flash~high) | Создание задачи |
| 2026-12-21 08:04:11 (1797840251) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Исследование выполнено по fx v0.0.21 (снапшот 2026-12-21; от постановки v0.0.18 вышли 0.0.19–0.0.21). Вердикт CLI: ✅ Подходит (8/10, 27/30) — К6 ✅ (`--json` + `--stream-events` JSONL + `--no-save` + `--timeout` + ACP; проверено в песочнице без ключей вплоть до структурированного JSON-отказа `MissingCredentials`), К1 ⚠️ (замена `--system` есть, append-флага нет; append — только профили/ACP, профили не работают с `fx ask`). SDK-профиль libfx: 8/10 (нативный событийный стрим + durability уникально для трека, но 8 миграционных гайдов libfx за 8 релизов, WASM требует JSPI, AGENTS.md-слой не входит; для PHP-оркестратора нужен Node-sidecar). К5 проверен на реальном проекте (`fx doctor skills` просканировал `.agents/skills/`, правило симлинков воспроизведено). Отчёт: `docs/research/coding-agents/fx-comparison.md`; сводная таблица — fx #4 (25 исследований). |
| 2026-12-21 15:25:29 (1797841529) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Доработка по ревью 2026-12-21 (CHANGES REQUESTED, см. docs/agents/reports/code-reviewer-backend/2026-12-21_15-18_fx-coding-agent-research-review.md). R-1: примечания Части 1 приведены к именам агентов без позиций рейтинга (ZCode/dsh/OpenCode), дельта-ссылка dsh на «Детальные отчёты» сверена и сохранена. R-2: сноска `*` расширена до общего правила (SDK 9/10 у Deep Agents и DeepSeek Harness, 8/10 у fx/libfx, со ссылками); строка fx #25 в «Детальных отчётах» выровнена с `*`. N-1: счётчики §5.1/§5.3 пересчитаны на знаменатель 25 с fx (9 строк §5.1, включая устранение знаменателей 22/23, и 3 пункта §5.3). N-2/O-7: отчёт 15-05 — front matter описан фактически, validate-todo — 3 pre-existing предупреждения. N-3: пояснён счётчик doctor («0 ok» = проверка с предупреждением, не скиллы) + контрольный прогон с внутренним симлинком. N-4: Node-sidecar, `@earendil-works/pi-ai` + `--mode rpc`, release-notes. N-5/O-5: блок расхождений деклараций лендинга (размер ~6mb vs 7.91/17.55 МиБ, Safari 27+ vs Chrome/Edge, стек just-bash). N-6: атрибуция hot-reload/multi-repo (changelog 0.0.21) vs additional workspaces (docs). O-1 (устаревшие «21» в эпике) — вне этой задачи. Прогоны: todo-md validate, md-links, validate-todo, validate-language — зелёные. Отчёт о доработке: docs/agents/reports/system-analyst/2026-12-21_15-25_fx-coding-agent-review-fixes.md. |
| 2026-12-21 15:36:33 (1797842193) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Второй проход по верификационному ревью §9 отчёта 15-18 (R-3, N-7). R-3: deepseek-harness-comparison.md — из заголовка таблицы «Сравнение с ближайшими аналогами» убраны позиции рейтинга (`omp (#1) / Pi (#2) / Deep Agents (#4) / OpenCode (#5)` → имена без номеров; вариант R-1, устойчив к перенумерациям; актуальные позиции на момент правки — Deep Agents #5, OpenCode #6). Grep-развёртка по docs/research/coding-agents/ на старые позиции #4/#5/#6/#22 в контексте рейтинга: других сломанных ссылок нет (dsh :8/:268/:279 — «#22» это номер исследования трека и строка append-only таблицы «Детальные отчёты», валидно; «omp #1» в :249 актуален; summary/fx-comparison чисты). Сопутствующая правка того же класса: в :249 убран позиционный квантификатор «кандидат в топ-5» (после вставки fx «выше OpenCode» = #6, а не топ-5), содержательное сравнение «выше OpenCode» сохранено. N-7: счётчики правок в записи 15:25 исправлены на фактические — 9 строк §5.1, 3 пункта §5.3 (в fix-отчёте 15-25 числа были верны с первого прохода). Прогоны: todo-md validate, md-links, validate-language — зелёные. Отчёт: docs/agents/reports/system-analyst/2026-12-21_15-25_fx-coding-agent-review-fixes.md (раздел «Второй проход»). |
| 2026-12-21 | Тимлид Алекс (pi) | Ревью и верификация — APPROVE (§10 отчёта code-reviewer-backend 2026-12-21_15-18); замечания R-1…R-3 и N-1…N-7 закрыты. Задача переведена в `done`, перенесена в `todo/done/`, PR: https://github.com/prikotov/task-orchestrator/pull/605. |
