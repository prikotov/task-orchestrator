---
type: docs
created: 2026-12-05 07:51:39 (1796457099)
due: 
started: 
completed: 
cancelled: 
value: V3
complexity: C3
priority: P2
cost_plan: 
cost_fact: 
depends_on: 
epic: EPIC-research-coding-agents-comparison
author: Тимлид Алекс (pi@glm-5.3-flash~high)
assignee: 
consultants: []
reviewer: 
approver: 
informed: []
branch: 
pr: 
status: todo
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
- [ ] **Критерии 1–10** по единой методологии эпика (К1 промпт, К2 роль, К3 скиллы, К4 AGENTS.md, К5 .agents/skills/, К6 JSON-режим, К7 токены, К8 free tier, К9 провайдеры, К10 лицензия) — с evidence (цитаты/снимки документации и CLI)
- [ ] Акцент на интеграционных блокерах: К6 (headless/JSON для сабагент-запуска — есть ли он, потоковый ли) и К1 (замена/дополнение системного промпта под роль)
- [ ] Вердикт: подходит / частично подходит / не подходит — с обоснованием и баллами (макс. 30)
- [ ] SDK-оценка libfx отдельным профилем: контракт встраивания (storage/tools/network под контролем приложения), WASM-ограничения (JSPI), пригодность для программной интеграции в task-orchestrator
- [ ] Строка в `docs/research/coding-agents-summary.md` обновлена; декларации сайта (стоимость, «концise tool schemas») сверены по документации/репозиторию

### 🟡 Желательно (Should Have)
- [ ] Сопоставление философии fx (Zig-минимализм, ленивые скиллы/MCP) с нашими лидерами (Pi/OMP) — что из их экономии контекста релевантно запуску наших сабагентов
- [ ] Кросс-ссылка на `TASK-research-microsoft-freehand` (трек подходов): сопоставить «минимализм инструментов» двух продуктов, не смешивая их
- [ ] Проверка установки (setup.sh → бинарник) в песочнице без ключей: фактический CLI-хелп, доступность `fx ask` без фонового сервиса

### ⚫ Won't Have (Не будем делать)
- [ ] Код интеграции, бенчмарки производительности, реверс закрытых компонентов, покупка подписок

## 4. План реализации (Implementation Plan)
1. [ ] Добыть содержание: https://fx.sh/docs/ (через llms-full.txt), репозиторий vercel-labs/fx (README, changelog, публичный код), setup.sh; зафиксировать дату обращения
2. [ ] Актуализировать методологию и формат: `docs/research/coding-agents-summary.md`, прецеденты отчётов (deepseek-harness, nanocoder, deepagents)
3. [ ] Проверить критерии по документации и (по возможности) локальному CLI в песочнице; декларации пометить явно
4. [ ] Оценить 10 критериев; составить вердикт с баллами; отдельно — SDK-профиль libfx
5. [ ] Создать отчёт `docs/research/coding-agents/fx-comparison.md` и строку в `docs/research/coding-agents-summary.md`
6. [ ] Аналитический отчёт в `docs/agents/reports/system-analyst/`; обновить change history эпика; `make md-links validate-todo validate-language`

## 5. Критерии приёмки (Definition of Done)
- [ ] Отчёт создан: все 10 критериев оценены с evidence, вердикт с баллами сформулирован
- [ ] К6 и К1 (интеграционные блокеры) разобраны явно — с фактическим CLI-поверхностью, а не маркетинговым описанием
- [ ] SDK-профиль libfx оценён отдельно (включая ограничения WASM/JSPI)
- [ ] Строка в `docs/research/coding-agents-summary.md` добавлена/обновлена
- [ ] Аналитический отчёт создан
- [ ] `php vendor/bin/todo-md validate TASK-research-fx-coding-agent` — зелёный

## 6. Самопроверка (Verification)
```bash
php vendor/bin/todo-md validate TASK-research-fx-coding-agent
```
- Ожидаемый вывод: валидация без ошибок; фактический вывод: `OK` (прогон автора при постановке — успешно).
- После выполнения задачи (прогоняет исполнитель; сейчас артефактов ещё нет — прогон невозможен, см. Правило A):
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
