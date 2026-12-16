---
type: docs
created: 2026-12-14 14:21:48 (1797258108)
due: 
started: 2026-12-15 17:33:04 (1797355984)
completed: 2026-12-15 18:08:11 (1797358091)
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
pr: https://github.com/prikotov/task-orchestrator/pull/580
status: done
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
- [x] Исследование по единой методологии эпика: модель оркестрации, state management, error handling, extensibility, применимость для task-orchestrator
- [x] Отчёт в формате существующих comparison-документов, с датой обращения и версией snapshot (`docs/research/framework-comparisons/paseo-comparison.md`; все comparison-документы трека живут в `framework-comparisons/`)
- [x] Строка в `docs/research/agent-frameworks-summary.md` с классификацией и чётким вердиктом: заимствовать паттерны / dependency / не подходит
- [x] Явная классификация по прецедентам эпика: `multi-device ADE / control surface + event-driven automation layer over external coding agents`; ближайшие аналоги Orca ADE #30, qm #32, omnigent #33, Herdr #34, bb #36, T3 Code #37
- [x] Зафиксированный факт по лицензии: LICENSE = полный текст Apache-2.0 с преамбулой о третьих компонентах; `NOASSERTION` — артефакт детектора; заявление сайта «open source» истинно
- [x] Разбор remote-модели: E2EE-релей (Noise NK, outbound, zero-knowledge, replay protection по умолчанию, самохостинг; production — отдельный Elixir-сервис), Hub — отдельное исходящее соединение мимо релея
### 🟡 Желательно (Should Have)
- [x] Разбор schedules / release radar: schedules/heartbeats/PR-watches реальны; «Release Radar» — маркетинговый макет без документированной реализации
- [x] Потребление артефактов агентов: Paseo — producer orchestration skills (SKILL.md); AGENTS.md не управляется; dotfiles через `.worktreeinclude`
- [x] Кросс-ссылки на аналоги трека в отчёте (qm, omnigent, Herdr, bb, Orca, T3 Code — сравнительная таблица по 7 осям)
### 🟢 Опционально (Could Have)
- [x] Mermaid-диаграмма архитектуры (клиенты ↔ daemon ↔ релей/Hub ↔ провайдеры ↔ агенты)
### ⚫ Не будем делать (Won't Have)
- [x] Код интеграции, развёртывание продукта, performance-бенчмарки, покупка/установка мобильных приложений

## 4. План реализации (Implementation Plan)
1. [x] Добыть материал: paseo.sh (главная, docs, changelog), репозиторий getpaseo/paseo (README, LICENSE, docs/, public-docs/, packages/workflows, релизы v0.21.3/v0.21.4); дата обращения 2026-12-15, snapshot main (push 2026-12-15)
2. [x] Проверить лицензию: LICENSE (sha 2f590314…) = Apache-2.0 с преамбулой; GitHub NOASSERTION — артефакт детектора
3. [x] Оценить 5 осей методологии эпика; классифицировать по прецедентам трека (новый 19-й уровень; аналоги #30/#32/#33/#34/#36/#37)
4. [x] Разобрать remote-модель (E2EE-релей Noise NK + Hub) и автоматизацию (schedules/heartbeats/watches/Hub/workflows DSL)
5. [x] Написать `docs/research/framework-comparisons/paseo-comparison.md` с маппингом паттернов на модули task-orchestrator (ChainExecution, AgentRunner, DynamicLoop, ChainDefinition, GitIdentity) и вердиктом
6. [x] Добавить строку #40 в `docs/research/agent-frameworks-summary.md` (тренды: agent loop 20/40, SKILL.md 31/40, MCP 22/40, compression 15/40, sub-agents 27/40; 19-й уровень); аналитический отчёт в `docs/agents/reports/system-analyst/`; обновлена change history эпика; `php vendor/bin/todo-md validate TASK-research-paseo` — зелёный

## 5. Критерии приёмки (Definition of Done)
- [x] Отчёт создан: все 5 осей методологии оценены, версия snapshot и дата обращения зафиксированы (`docs/research/framework-comparisons/paseo-comparison.md`, snapshot main 2026-12-15)
- [x] Лицензия верифицирована по тексту LICENSE, вывод зафиксирован в отчёте и строке таблицы (Apache-2.0; NOASSERTION — артефакт детектора)
- [x] Классификация и вердикт (заимствовать / dependency / не подходит) — с обоснованием и ссылками на аналоги трека
- [x] Строка добавлена в `docs/research/agent-frameworks-summary.md` (#40); аналитический отчёт создан (`docs/agents/reports/system-analyst/2026-12-16_00-39_paseo-research.md`)
- [x] `php vendor/bin/todo-md validate TASK-research-paseo` — зелёный (0 ошибок, 0 предупреждений)

## 6. Самопроверка (Verification)
```bash
php vendor/bin/todo-md validate TASK-research-paseo
ls docs/research/framework-comparisons/paseo-comparison.md
grep -in "paseo" docs/research/agent-frameworks-summary.md | head
make md-links
```
- Фактический вывод исполнителя (2026-12-16): validate — «Validated 1 file(s): 0 error(s), 0 warning(s)»; `make md-links` — «All internal links valid»; отчёт и строка #40 на месте.
- Примечание: comparison-документы трека живут в `docs/research/framework-comparisons/`, поэтому путь из исходной проверки `ls docs/research/paseo-comparison.md` заменён на фактический.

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
- 2026-12-16: research-артефакты готовы (`framework-comparisons/paseo-comparison.md`, строка #40, сводка 40/40); задача остаётся `in_progress` до review и процессной приёмки (прецедент стадий 1o/1p/1q); коммит не выполнялся — по поручению владельца.
- 2026-12-16 01:01: доработка по ревью `code-reviewer-backend/2026-12-16_00-54_paseo-research-review.md` (1 обязательное + 4 мелких замечания), все пять закрыты: **CR-1** — критерий «7 осей» выполнен добавлением оси Extensibility в таблицу §13 (выбор осознанный: материал §11 + колонка extensibility сводной таблицы, критерий сохранён, а не ослаблен переформулировкой под 6 осей); **CR-2** — снимок привязан к SHA `9b3fbfe577679e34e991d52f9f05fba40e21ebb4` (подтверждён по журналу сессии анализа 17:33–17:45 UTC и цепочке коммитов GitHub API: прямой родитель `0296c561` от 17:49 UTC, без промежуточных) — в шапке отчёта и §16; **CR-3** — калька «многосюрфейсная» заменена на «многоповерхностная (multi-surface)»/«с нескольких поверхностей» в трёх файлах; **CR-4** — подсчёт исправлен: 40 comparison-документов + 1 review-файл; **CR-5** — формулировка про `paseo-loop` смягчена до «выведен из обращения (#12475)». Проверки: `make md-links`, `todo-md validate`, `make validate-todo` — зелёные. Коммит не выполняется — по поручению владельца.

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-14 14:21:48 (1797258108) | Тимлид Алекс (pi@glm-5.3-flash~high) | Создание задачи |
| 2026-12-14 | Тимлид Алекс (pi@glm-5.3-flash~high) | Наполнение постановки: Human Brief, границы, MoSCoW, план, DoD, риски (лицензия NOASSERTION, snapshot v0.21.3) |
| 2026-12-16 00:44:38 (1797356678) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Исследование выполнено по snapshot main 2026-12-15 (релизы v0.21.3/v0.21.4): отчёт `framework-comparisons/paseo-comparison.md`, строка #40 (сводка 40/40), тренды пересчитаны (agent loop 20/40, SKILL.md 31/40, MCP 22/40, compression 15/40, sub-agents 27/40), 19-й уровень абстракции, отчёт агента. Гипотезы: лицензия Apache-2.0 (NOASSERTION — артефакт детектора) — риск опровергнут; оркестрация — три слоя; «Release Radar» — маркетинг; remote — Noise NK релей. Verdict: 🟡 паттерны / 🔴 не dependency / 🟢 optional manual environment. Отклонение: файл размещён в `framework-comparisons/` по конвенции трека. Задача оставлена in_progress до review; проверок кода (PHPUnit/Psalm) нет — изменения только документационные. Коммит не выполнялся (поручение владельца). |
| 2026-12-16 01:01:50 (1797357710) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Устранение замечаний ревью `code-reviewer-backend/2026-12-16_00-54_paseo-research-review.md`. CR-1 (обяз.): добавлена 7-я ось Extensibility в таблицу §13 (материал §11 отчёта + верифицированные данные сводной таблицы), критерий «7 осей» выполнен без переформулировки. CR-2: snapshot зафиксирован SHA `9b3fbfe577679e34e991d52f9f05fba40e21ebb4` в шапке и §16 отчёта (подтверждение: журнал сессии анализа + цепочка коммитов GitHub API). CR-3: «многосюрфейсная» → «многоповерхностная (multi-surface)»/«с нескольких поверхностей» (8 вхождений, 3 файла). CR-4: «41 существующих comparison-документа» → «40 + 1 review-файл». CR-5: «paseo-loop заменён heartbeats» → «выведен из обращения (#12475)». Проверки зелёные; коммит не выполнялся (поручение владельца). |
