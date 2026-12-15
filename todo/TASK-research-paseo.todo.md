---
type: docs
created: 2026-12-14 14:21:48 (1797258108)
due: 
started: 2026-12-15 17:33:04 (1797355984)
completed: 
cancelled: 
value: V3
complexity: C3
priority: P2
cost_plan: 
cost_fact: 
depends_on: 
epic: EPIC-research-agent-frameworks-comparison
author: Тимлид Алекс (pi@glm-5.3-flash~high)
assignee: Аналитик Шерлок (pi@glm-5.3-flash~high)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/research-paseo
pr: 
status: in_progress
---

# TASK-research-paseo: Ресёрч: Paseo — open source среда параллельной оркестрации coding-агентов (desktop + mobile)

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Владелец нашёл продукт **Paseo** (https://paseo.sh/, репозиторий `getpaseo/paseo`) и попросил добавить его в evergreen-трек сравнения AI-agent фреймворков и оркестраторов (`EPIC-research-agent-frameworks-comparison`).
- **Paseo** (проверено 2026-12-14: сайт + GitHub API) — «agentic development environment» (среда агентной разработки): нативное приложение (macOS/Windows/Linux + iOS/Android с полной паритетностью функций) для параллельного запуска множества **внешних** coding-агентов (Claude Code, Codex, Copilot, OpenCode, Pi, Hermes и ещё 30+) на своих машинах — с рабочего стола и с телефона. TypeScript, ~28k звёзд, версия `v0.21.3`, активная разработка (последний push — 2026-12-14). На сайте заявлено: без телеметрии, встроенный E2EE-релей (сквозное шифрование для удалённого доступа), open source, независимый вендор.
- Заявленные возможности (главная страница): Orchestration (оркестрация агентов), Remote (управление с телефона), Code review, Pull requests, Plugins (плагины), Workspaces (рабочие пространства с CI-статусами задач), History (история), Schedules (расписания), Release Radar (радар релизов), пиннинг skills/dotfiles, редактор/терминалы/diff'ы/браузер в одном окне.
- Неизвестно: реальная модель оркестрации (это ручной multi-agent surface или есть автоматизация?), как устроены state management и сессии, лицензия (GitHub API отдаёт `NOASSERTION` — «Other», кастомная, хотя сайт заявляет «open source»), глубина интеграции с агентами, применимые паттерны для task-orchestrator.

### Варианты или путь решения (Solution Sketch)
- Исследовать Paseo по единой методологии эпика: модель оркестрации, state management, error handling, extensibility, применимость.
- Источники: главная страница https://paseo.sh/, репозиторий https://github.com/getpaseo/paseo (README, исходники, релизы `v0.21.3`), документация и changelog на сайте; при недоступности — Wayback Machine.
- Проверить отдельно: лицензия (сайт заявляет «open source», GitHub API отдаёт `NOASSERTION` — зафиксировать реальный текст лицензии и её ограничения), модель remote-доступа (E2EE-релей, что ходит через него), schedules/release radar (автоматизация против ручной оркестрации), потребление артефактов агентов (skills/AGENTS.md).
- Классифицировать по прецедентам эпика: ожидаемый класс — `multi-agent orchestration platform / control surface (ADE) над внешними coding-агентами`, ближайшие аналоги qm (#32), omnigent (#33), Herdr (#34), Orca ADE (#30), bb (#36), T3 Code (#37).
- Написать comparison-отчёт `docs/research/paseo-comparison.md` и добавить строку в сводную таблицу `docs/research/agent-frameworks-summary.md` с вердиктом.

### Ожидаемый результат (Expected Result)
- Comparison-документ `docs/research/paseo-comparison.md` по единой методологии эпика (модель оркестрации, state, error handling, extensibility, применимость).
- Строка в сводной таблице `docs/research/agent-frameworks-summary.md` с классификацией и чётким вердиктом: заимствовать паттерны / использовать как dependency / не подходит.
- Зафиксированный вердикт по лицензии (что реально разрешает кастомная лицензия) и по remote-модели (E2EE-релей).
- Аналитический отчёт в `docs/agents/reports/system-analyst/`.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> **Job Story:** Когда мы развиваем оркестрацию task-orchestrator и уже исследовали класс «control surface над внешними агентами» (qm, omnigent, Herdr, Orca ADE, bb, T3 Code), я хочу исследовать Paseo — открытую ADE с параллельным запуском 30+ внешних агентов, управлением с телефона и E2EE-релеем — чтобы определить, какие паттерны (multi-surface, schedules, release radar, workspace-модель, remote-модель) применимы к нашему движку, и обновить сводную таблицу.

### Цель по SMART (Goal)
Исследовать Paseo (`getpaseo/paseo`, `v0.21.3`, snapshot 2026-12-14) по единой методологии эпика (5 осей). Создать `docs/research/paseo-comparison.md` и строку #40 в `docs/research/agent-frameworks-summary.md` с классификацией и вердиктом (заимствовать / dependency / не подходит) с обоснованием.

## 2. Контекст и Границы (Context and Scope)

- **Объект:** Paseo — «agentic development environment» для параллельной работы с множеством внешних coding-агентов с desktop и mobile. Ключевые блоки для анализа: модель оркестрации (ручной multi-agent surface против автоматизации: schedules, release radar), workspace-модель (рабочие пространства, история, CI-статусы задач), remote-модель (мобильное приложение, встроенный E2EE-релей — что именно ходит через релей и как обеспечивается безопасность), интеграция агентов (30+ внешних агентов: Claude Code, Codex, Copilot, OpenCode, Pi, Hermes; пиннинг skills/dotfiles; BYO subscription (подключение собственных подписок)), плагины и расширяемость, code review/pull request-поверхность, позиция по приватности (без телеметрии).
- **Где делаем:** `docs/research/paseo-comparison.md`, `docs/research/agent-frameworks-summary.md`, `todo/EPIC-research-agent-frameworks-comparison.todo.md` (change history), отчёт в `docs/agents/reports/system-analyst/`.
- **Текущее состояние трека:** 39 строк сводной таблицы заполнены (последние — Strands Harness SDK #39, pragmatic-orchestration #38, bb #36, T3 Code #37); Paseo — кандидат в строку #40.
- **Границы (Out of Scope):** написание кода интеграции — только исследование; глубокий ревью всех исходников — анализ на уровне архитектуры и паттернов; развёртывание Paseo и живые эксперименты с продуктом; бенчмарки производительности.

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [ ] Исследование по единой методологии эпика: модель оркестрации, state management, error handling, extensibility, применимость для task-orchestrator
- [ ] Отчёт `docs/research/paseo-comparison.md` в формате существующих comparison-документов, с датой обращения и версией snapshot
- [ ] Строка в `docs/research/agent-frameworks-summary.md` с классификацией и чётким вердиктом: заимствовать паттерны / dependency / не подходит
- [ ] Явная классификация по прецедентам эпика (ожидаемо: control surface / ADE над внешними агентами; ближайшие аналоги qm #32, omnigent #33, Herdr #34, Orca ADE #30, bb #36, T3 Code #37)
- [ ] Зафиксированный факт по лицензии: реальный текст (GitHub: `NOASSERTION`) и что он разрешает; расхождение с заявлением сайта «open source» отмечено явно
- [ ] Разбор remote-модели: роль E2EE-релея, что проходит через него, безоблачная ли архитектура (self-hosted против SaaS-зависимостей)
### 🟡 Желательно (Should Have)
- [ ] Разбор schedules / release radar: какая автоматизация возможна без человека и как это соотносится с нашими chain/dynamic loop
- [ ] Потребление артефактов агентов (skills, dotfiles, AGENTS.md) — по прецеденту qm/omnigent
- [ ] Кросс-ссылки на аналоги трека в отчёте (что Paseo берёт/даёт против qm, omnigent, Herdr, bb)
### 🟢 Опционально (Could Have)
- [ ] Mermaid-диаграмма архитектуры (desktop app ↔ relay ↔ mobile ↔ agents)
### ⚫ Не будем делать (Won't Have)
- [ ] Код интеграции, развёртывание продукта, performance-бенчмарки, покупка/установка мобильных приложений

## 4. План реализации (Implementation Plan)
1. [ ] Добыть материал: https://paseo.sh/ (главная, docs, blog, changelog), репозиторий https://github.com/getpaseo/paseo (README, LICENSE, исходники ключевых модулей, релиз `v0.21.3`); зафиксировать дату обращения и версию snapshot
2. [ ] Проверить лицензию: скачать LICENSE из репозитория, определить реальный тип и ограничения; сопоставить с заявлением «open source» на сайте
3. [ ] Оценить 5 осей методологии эпика; классифицировать по прецедентам трека (аналоги #30/#32/#33/#34/#36/#37)
4. [ ] Разобрать remote-модель (E2EE-релей) и автоматизацию (schedules, release radar) — что применимо к task-orchestrator
5. [ ] Написать `docs/research/paseo-comparison.md` с маппингом паттернов на модули task-orchestrator (AgentRunner, ChainExecution, DynamicLoop, ChainDefinition, GitIdentity) и вердиктом
6. [ ] Добавить строку в `docs/research/agent-frameworks-summary.md`; аналитический отчёт в `docs/agents/reports/system-analyst/`; обновить change history эпика; `php vendor/bin/todo-md validate`

## 5. Критерии приёмки (Definition of Done)
- [ ] Отчёт создан: все 5 осей методологии оценены, версия snapshot и дата обращения зафиксированы
- [ ] Лицензия верифицирована по тексту LICENSE, вывод зафиксирован в отчёте и строке таблицы
- [ ] Классификация и вердикт (заимствовать / dependency / не подходит) — с обоснованием и ссылками на аналоги трека
- [ ] Строка добавлена в `docs/research/agent-frameworks-summary.md`; аналитический отчёт создан
- [ ] `php vendor/bin/todo-md validate TASK-research-paseo` — зелёный

## 6. Самопроверка (Verification)
```bash
php vendor/bin/todo-md validate TASK-research-paseo
```
- Ожидаемый вывод: валидация без ошибок; фактический вывод на момент постановки: артефактов ещё нет (задача в `todo`), проверка исполнителем после реализации.
- После выполнения задачи (прогоняет исполнитель):
```bash
ls docs/research/paseo-comparison.md
grep -in "paseo" docs/research/agent-frameworks-summary.md | head
```

## 7. Риски и зависимости (Risks and Dependencies)
- **Лицензия.** GitHub API отдаёт `license: NOASSERTION` («Other») при заявлении сайта «open source»: вероятно, кастомная/_source-available лицензия. До верификации текста лицензии не считать продукт «открытым» в строгом смысле; вердикт по dependency дополнительно проверять через призму лицензии.
- **Продукт быстро развивается** (создан 2025-10, релизы каждые несколько дней): выводы привязывать к snapshot `v0.21.3` и дате обращения 2026-12-14; переносить только паттерны, не версии.
- **Маркетинговая поверхность.** Часть возможностей (Release Radar, Schedules) может быть частично реализована — сверять по changelog и исходникам, декларации сайта не принимать за факт.
- Зависимостей от других задач нет; эпик ведётся в evergreen-режиме.

## 8. Источники (Sources)

- [Paseo — главная страница](https://paseo.sh/) — позиционирование, список возможностей, download (проверено 2026-12-14)
- [getpaseo/paseo — репозиторий](https://github.com/getpaseo/paseo) — исходники, лицензия, релизы (`v0.21.3`); GitHub API: TypeScript, ~28k звёзд (проверено 2026-12-14)
- Прецеденты класса: `docs/research/agent-frameworks-summary.md` — строки qm (#32), omnigent (#33), Herdr (#34), Orca ADE (#30), bb (#36), T3 Code (#37)

## 9. Комментарии (Comments)

- Задача добавлена по находке владельца (2026-12-14) в evergreen-трек `EPIC-research-agent-frameworks-comparison` как этап 1s.
- Исполнитель по умолчанию для трека — Аналитик Шерлок; перед стартом — Reverse Briefing (подтверждение плана).

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-14 14:21:48 (1797258108) | Тимлид Алекс (pi@glm-5.3-flash~high) | Создание задачи |
| 2026-12-14 | Тимлид Алекс (pi@glm-5.3-flash~high) | Наполнение постановки: Human Brief, границы, MoSCoW, план, DoD, риски (лицензия NOASSERTION, snapshot v0.21.3) |
