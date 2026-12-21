---
type: docs
created: 2026-12-18 10:39:54 UTC (1797590394)
due: 
started: 2026-12-21 10:28:19 UTC (1797848899)
completed: 2026-12-21 11:31:19 UTC (1797852679)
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
branch: task/research-agent-frameworks-batch
pr: https://github.com/prikotov/task-orchestrator/pull/606
status: done
---

# TASK-research-orchestration-flow-kit: Ресёрч: orchestration-flow-kit (Kacep91) — командная конфигурация ИИ-агентов для Pi: 21 роль, review-раунды, маршрутизация моделей по квотам

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Наш процесс role-based оркестрации AI-агентов (роли команды, скиллы, конвенции, циклы task-via-subagents/epic-via-subagents) развивается без систематического сравнения с orchestration-flow-kit (`Kacep91/orchestration-flow-kit`) — переносимой командной конфигурацией ИИ-агентов для харнеса Pi 1.10.0: 21 роль агента, 6 процедур-скиллов, 5 локальных расширений, заявлено 19 npm-пакетов. Слоган: «Вы ставите задачу один раз. Одна модель пишет код, другая пишет тесты, третья проверяет результат».
- Ключевые механики не исследованы с позиций нашей архитектуры и процесса: prepass-ревьюеры (code-reviewer-prepass, simplicity-review-prepass, architecture-review-prepass — дешёвый фильтр перед дорогим ревьюером), независимые review-раунды (скилл handoff + `review_round.py`), маршрутизатор моделей по квотам (`fast-explorer-router.ts`: выбор модели по квоте/паузе провайдера/модальности входа — текст/изображение, резервные провайдеры, запись ошибок квот; три сценария в тестах на подставных ответах), plan-review как gate (plan-reviewer + plan-simplicity проверяют выполнимость плана до реализации), разделение исполнителей по видам работ (worker / test-worker / super-worker / pilot-worker / explorers), разрешительная модель AGENTS.md (Fast-режим только по прямому указанию владельца), manifest.json + `test_manifest.py` (валидатор состава комплекта) и curated-skills (ограничение набора скиллов).
- Неизвестно, что из этого применимо к нашим ролям (docs/agents/roles/team/), скиллам (docs/agents/skills/), циклам ревью и выбору модели раннера.

### Варианты или путь решения (Solution Sketch)
- Research-задача по методологии эпика: comparison-отчёт `docs/research/framework-comparisons/orchestration-flow-kit-comparison.md` с маппингом каждой механики на роли/скиллы/циклы task-orchestrator и вердиктом заимствовать / dependency / не подходит.
- Объект исследования — открытый репозиторий и документация; предварительный ресерч уже выполнен тимлидом (клон в `/tmp/orchestration-flow-kit`, снапшот main `a56997b` от 2026-12-18) — исполнитель проверяет выводы по первоисточникам, а не копирует их.

### Ожидаемый результат (Expected Result)
- Comparison-документ `docs/research/framework-comparisons/orchestration-flow-kit-comparison.md`.
- Следующая свободная строка сводной таблицы `docs/research/agent-frameworks-summary.md` (сейчас #41; сверить при реализации с afactory — задача этапа 1r также в работе), актуализация счётчиков и затронутых сравнительных выводов.
- Чёткий вердикт: какие паттерны заимствовать (кандидаты: prepass-ревью, формализованные review-раунды, квотный маршрутизатор моделей, plan-review gate, manifest-валидатор состава), что изучить дополнительно, что неприменимо.
- Обновлённый эпик: стадия 1t, история изменений.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story / Job Story)
> **Job Story:** Когда мы развиваем процесс role-based оркестрации AI-агентов (роли, скиллы, конвенции, циклы реализации и ревью), я хочу исследовать orchestration-flow-kit — командную конфигурацию ИИ-агентов для Pi с независимыми review-раундами, prepass-ревьюерами и маршрутизацией моделей по квотам, — чтобы выявить применимые паттерны качества ревью и управления моделями, и не изобретать колёса.

### Цель по SMART (Goal)
Исследовать репозиторий `Kacep91/orchestration-flow-kit` (GPL-3.0, 12★, снапшот main `a56997b` от 2026-12-18) по методологии эпика: README (русская и английская версии), `AGENTS.md`, все 21 роль `agents/`, 6 скиллов `skills/` (writing-plans, test-writer, handoff, code-reviewer, claude-worker, claude-review) с их скриптами (`review_round.py`, `test_quota_router.mjs` и др.), 5 расширений `extensions/` (`fast-explorer-router.ts`, smoke-break, prompt-context, pi-web-fetch-only, curated-skills), `manifest.json`, `settings.json`, `subagents.json`, `tests/test_manifest.py`. Создать comparison-отчёт в `docs/research/framework-comparisons/orchestration-flow-kit-comparison.md` с маппингом ключевых механик на роли/скиллы/циклы task-orchestrator, вердиктом по каждой и сравнением с аналогами трека (Agent Skills #28, SwarmForge #29, bx-dev #31, pragmatic-orchestration #38). Добавить строку сводной таблицы в `docs/research/agent-frameworks-summary.md`. Срок — в рамках evergreen-режима эпика.

## 2. Контекст и Границы (Context and Scope)

- **Объект:** orchestration-flow-kit (`Kacep91/orchestration-flow-kit`; GPL-3.0; 12★, 1 fork; создан 2026-08-05; последний пуш 2026-12-18; GitHub primary language: Python — скрипты проверок; в остальном Markdown + TypeScript). Репозиторий пересобран 2026-12-18 в единый коммит `a56997b` «Rebuild Orchestration Flow Kit for Pi with Russian and English guides» — история разработки сжата в один коммит. Состав: `agents/` — 21 роль (worker, test-worker, super-worker, pilot-worker, explorer/fast-explorer/hard-explorer, general-purpose, Plan, plan-reviewer, plan-simplicity, code-reviewer + code-reviewer-prepass, simple-code-reviewer + simplicity-review-prepass, architecture-review-prepass, astra-resolver/astra-reviewer/astra-worker, docs-reader, docs-updater); `skills/` — 6 процедур (writing-plans с референсами plan-review/jev-advice, test-writer, handoff с `review_round.py` и `test_quota_router.mjs`, code-reviewer с quality-lens, claude-worker, claude-review с probe-скриптами); `extensions/` — 5 расширений (fast-explorer-router — маршрутизация запросов между моделями по квотам/паузам провайдеров/модальности входа с тестами на подставных ответах; smoke-break; prompt-context; pi-web-fetch-only; curated-skills); `AGENTS.md` — правила и полномочия (Fast-режим только по прямому указанию владельца; явное согласие на установку зависимостей и публикацию); `manifest.json` — состав комплекта (ориентир Pi 1.10.0) + `tests/test_manifest.py`; `settings.json` — провайдеры/модели/пакеты (заявлено 19 npm-пакетов); `subagents.json` — `maxConcurrent: 20`. README заявляет маршрут «Разобраться → Спланировать → Изменить и проверить → Посмотреть со стороны» и историю ошибки scout (модальность входа и паузы провайдера) с тремя сценариями в тестах маршрутизатора.
- **Классификация (предварительная, проверить):** `role-topology team kit / workflow config-harness over Pi` (командный комплект ролей и процедур поверх харнеса Pi) — не coding-агент и не chain engine (движок цепочек). Ближайшие аналоги трека: Agent Skills (#28, skill-pack поверх хост-агента), SwarmForge (#29, ролевая топология + handoff-протокол), bx-dev (#31, workflow-harness с ролями Dev → reviewers → Merger), pragmatic-orchestration (#38, skill suite поверх CLI-агентов).
- **Противоречие для проверки:** описание репозитория на GitHub — «…bounded Luna execution, Sol orchestration… Adapt it to your Codex host before use» — противоречит README комплекта (ориентир Pi 1.10.0); вероятная причина — устаревшее описание от прежней Codex-ориентированной версии до пересборки 2026-12-18. В отчёте зафиксировать, какая трактовка соответствует снапшоту.
- **Где делаем:** `docs/research/framework-comparisons/orchestration-flow-kit-comparison.md`, `docs/research/agent-frameworks-summary.md`, эпик.
- **Текущее поведение:** наши роли (`docs/agents/roles/team/`, 10 ролей) и скиллы (`docs/agents/skills/`) образуют процесс поверх pi-харнеса; цикл task-via-subagents: реализация → self-review → code review → доработка → PR; подбор исполнителя — таблица «Подбор исполнителя» + RACI. Модель задаётся на запуск (`PI_MODEL`, `--model`), квот/резервов/авто-fallback нет; независимой проверки плана до реализации нет (план подтверждает исполнитель — Reverse Briefing); prepass-этапа перед ревью нет; manifest-валидатора состава конфигурации нет.
- **Границы (Out of Scope):** написание кода/конфигов, изменение архитектуры и процесса (adopt/adapt-решения — отдельными задачами вне эпика), бенчмарки, установка и запуск комплекта (описываем по коду и документации), аудит безопасности исходников и npm-пакетов, перенос конфигурации в наш репозиторий (GPL-3.0).

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [x] Зафиксировать дату исследования и воспроизводимый идентификатор версии: снапшот main `a56997b` от 2026-12-18 (клон в `/tmp/orchestration-flow-kit`), отмечая, что история репозитория пересобрана в один коммит.
- [x] Проверить по первичным источникам классификацию как командного комплекта ролей/процедур поверх харнеса Pi (config-harness); отделить от coding-агентов и chain engine; разрешить противоречие «GitHub description (Luna/Sol, Codex host) vs README (Pi)».
- [x] Описать ролевую топологию: 21 роль, маршрут «Разобраться → Спланировать → Изменить и проверить → Посмотреть со стороны», разделение исполнителей (worker / test-worker / super-worker / pilot-worker / explorers); сравнить с нашими ролями и таблицей «Подбор исполнителя».
- [x] Описать prepass-ревьюеров (code-reviewer-prepass, simplicity-review-prepass, architecture-review-prepass): что фильтрует prepass перед полным ревьюером; сравнить с нашим полным ревью Пуаро.
- [x] Описать review-раунды: скилл handoff (`review_round.py`), свод замечаний пилотом, лимиты раундов; сравнить с нашим циклом task-via-subagents (реализация → self-review → code review → доработка).
- [x] Описать маршрутизатор моделей по квотам (`fast-explorer-router.ts`): выбор по квоте/паузе провайдера/модальности входа, резервные провайдеры, запись ошибок квот, три тестовых сценария на подставных ответах; сравнить с нашим выбором модели (`PI_MODEL` на запуск, без fallback).
- [x] Описать plan-review как gate (plan-reviewer, plan-simplicity, референсы writing-plans): проверка выполнимости плана до реализации; сравнить с нашей постановкой задачи и Reverse Briefing.
- [x] Описать управляющие механики: разрешительная модель AGENTS.md (включая Fast-режим), manifest.json + `test_manifest.py`, curated-skills, `subagents.json` (maxConcurrent 20); сравнить с нашими конвенциями/AGENTS.md и модульной системой.
- [x] Сравнить orchestration-flow-kit с `task-orchestrator` по единой матрице трека (модель оркестрации, state mgmt, error handling, extensibility) и с аналогами: Agent Skills (#28), SwarmForge (#29), bx-dev (#31), pragmatic-orchestration (#38).
- [x] Проверить гипотезы тимлида (секция «Комментарии») — подтверждены/опровергнуты, явно.
- [x] Создать `docs/research/framework-comparisons/orchestration-flow-kit-comparison.md` по формату существующих comparison-документов, со ссылками на первичные источники, ограничениями и чётким вердиктом: заимствовать паттерны / использовать как зависимость / не подходит.
- [x] Обновить `docs/research/agent-frameworks-summary.md`: следующая свободная строка (сверить нумерацию с afactory 1r), счётчики, затронутые сравнительные выводы и тренды.
- [x] Обновить эпик: стадия 1t в плане, запись в истории изменений.

### 🟡 Желательно (Should Have)
- [x] Выделить 3–7 потенциально переносимых паттернов с приоритетом, ожидаемой пользой, ограничениями и необходимой последующей проверкой.
- [x] Оценить применимость квотного маршрутизатора к нашим раннерам (несколько провайдеров/моделей, паузы, модальность входа) — наш `watch-subagent.sh` и выбор модели сейчас статичны.
- [x] Оценить паттерн prepass-ревью для нашего цикла (дешёвый фильтр замечаний перед полным ревью Бэка Пуаро).
- [x] Зафиксировать пробелы документации как неизвестные данные, не подменяя их предположениями (комплект пересобран 2026-12-18; README-заявления сверять с конфигами и тестами).

### ⚫ Не будем делать (Won't Have)
- [ ] Не считать маркетинговые заявления («одна модель пишет код, другая тесты, третья проверяет», «19 npm-пакетов») подтверждёнными фактами — только как заявления авторов, проверяемые по конфигам и коду.
- [ ] Не проводить полный аудит безопасности исходников и npm-пакетов, бенчмарки производительности.
- [ ] Не интегрировать комплект и не добавлять его как зависимость; не менять код, конфигурацию, процесс и архитектуру `task-orchestrator` (GPL-3.0 исключает и прямое копирование текстов).
- [ ] Не исследовать все 19 npm-пакетов из `settings.json` по отдельности — только роль комплекта в целом.
- [ ] Не создавать задачи реализации без отдельного решения пользователя.

## 4. План реализации (Implementation Plan)
1. [x] Изучить снапшот `/tmp/orchestration-flow-kit` (main `a56997b` от 2026-12-18): `README.md` (ru/en), `AGENTS.md`, `agents/` (21 роль), `skills/` (6 процедур + скрипты), `extensions/` (5 расширений, прежде всего `fast-explorer-router.ts` и его тесты), `manifest.json`, `settings.json`, `subagents.json`, `tests/test_manifest.py`.
2. [x] Актуализировать знание нашего процесса: `docs/agents/roles/team/`, `docs/agents/skills/`, `AGENTS.md`, циклы task-via-subagents / epic-via-subagents, `docs/guide/architecture.md`.
3. [x] Сопоставить по единой матрице трека; сравнить с Agent Skills (#28), SwarmForge (#29), bx-dev (#31), pragmatic-orchestration (#38).
4. [x] Проверить гипотезы тимлида (секция «Комментарии»).
5. [x] Создать `docs/research/framework-comparisons/orchestration-flow-kit-comparison.md`.
6. [x] Обновить `docs/research/agent-frameworks-summary.md` (следующая свободная строка, счётчики, тренды).
7. [x] Обновить эпик (стадия 1t, история изменений); выполнить `php vendor/bin/todo-md validate`.

## 5. Критерии приёмки (Definition of Done)
- [x] Comparison-документ создан по формату трека; все ключевые механики описаны с маппингом на роли/скиллы/циклы task-orchestrator и ссылками на первичные источники.
- [x] Вердикт по каждой механике: заимствовать / dependency / не подходит — с обоснованием.
- [x] Гипотезы тимлида проверены явно (подтверждены/опровергнуты); противоречие «GitHub description vs README» разрешено.
- [x] Сравнение с аналогами трека (Agent Skills, SwarmForge, bx-dev, pragmatic-orchestration) выполнено.
- [x] Строка сводной таблицы добавлена в `docs/research/agent-frameworks-summary.md`, счётчики и затронутые тренды актуализированы.
- [x] Эпик обновлён (стадия 1t, история изменений).
- [x] `php vendor/bin/todo-md validate` для затронутых файлов — без ошибок.

## 6. Самопроверка (Verification)
```bash
ls docs/research/framework-comparisons/orchestration-flow-kit-comparison.md
grep -n "orchestration-flow-kit" docs/research/agent-frameworks-summary.md
php vendor/bin/todo-md validate
```

Проверки постановки (Правило B — команда + ожидаемый вывод + фактический вывод):

- `php vendor/bin/todo-md validate TASK-research-orchestration-flow-kit` — ожидаемо: без ошибок; фактически: `Validated 1 file(s): 0 error(s), 0 warning(s).` ✅
- Первые две команды зависят от артефактов реализации (отчёт и строка сводки ещё не созданы) — по Правилу A их прогон выполняет исполнитель по мере готовности.
- Полный `php vendor/bin/todo-md validate`: `23 file(s): 0 error(s), 3 warning(s)` — все 3 предупреждения существовали до постановки (в т. ч. 2 у эпика: пустой `assignee` и `pr` не URL — pre-existing, вне рамок задачи).

## 7. Риски и зависимости (Risks and Dependencies)
- История репозитория пересобрана в один коммит (`a56997b`, 2026-12-18): нет истории разработки для анализа эволюции; выводы привязывать к снапшоту `a56997b`.
- Описание репозитория на GitHub противоречит README (Luna/Sol, «Codex host» против Pi-ориентированного комплекта) — вероятно, остаток прежней версии; трактовку фиксировать по снапшоту, не по описанию.
- README богат заявлениями (21 роль / 6 процедур / 5 расширений / 19 пакетов, маршрутизация квот) — сверять с `manifest.json`, `settings.json`, кодом расширений и тестами, не по README.
- Проект молодой (2026-08-05, 12★) — мало независимых источников; опираться на первоисточники.
- Часть механик (квоты, паузы провайдеров, резервные модели) требует живого окружения Pi 1.10.0 с платными провайдерами: тесты на подставных ответах не подтверждают работу с реальными квотами — границы утверждений фиксировать явно.
- GPL-3.0: прямое копирование текстов конфигурации юридически затруднено — заимствование возможно только как идей/паттернов; отразить в вердикте.
- Зависимость от afactory (этап 1r, тоже в работе): нумерация строки сводной таблицы и счётчики — согласовать при реализации, кто какую строку занимает.

## 8. Источники (Sources)

📚 **Внешние источники** (до 5, кратким списком):

- [github.com/Kacep91/orchestration-flow-kit](https://github.com/Kacep91/orchestration-flow-kit) — репозиторий (README ru/en, agents/, skills/, extensions/, tests/)
- [README: «Что, если модель не видит скриншот?»](https://github.com/Kacep91/orchestration-flow-kit#%D0%BE%D1%82%D0%BB%D0%B8%D1%87%D0%B8%D0%B5-%D0%B8%D1%81%D1%82%D0%BE%D1%80%D0%B8%D1%8F-scout) — история ошибки scout и три сценария тестов маршрутизатора
- [AGENTS.md](https://github.com/Kacep91/orchestration-flow-kit/blob/main/AGENTS.md) — правила, полномочия, условия Fast-режима
- [extensions/fast-explorer-router.ts](https://github.com/Kacep91/orchestration-flow-kit/blob/main/extensions/fast-explorer-router.ts) — маршрутизатор моделей по квотам/модальности/паузам
- [skills/handoff/SKILL.md](https://github.com/Kacep91/orchestration-flow-kit/blob/main/skills/handoff/SKILL.md) — порядок ревью и review-раунды

🔗 **Внутренние источники:**

- `docs/guide/architecture.md` — архитектура проекта
- `docs/agents/roles/team/` — наши роли команды
- `docs/agents/skills/` — наши скиллы
- `docs/research/agent-frameworks-summary.md` — сводная таблица трека (аналоги: Agent Skills #28, SwarmForge #29, bx-dev #31, pragmatic-orchestration #38)

## 9. Комментарии (Comments)

**Резюме объекта исследования (для контекста исполнителя, НЕ заменяет самостоятельного изучения источников):**

orchestration-flow-kit — переносимая командная конфигурация ИИ-агентов поверх харнеса Pi 1.10.0 (GPL-3.0, 12★, репозиторий пересобран в один коммит 2026-12-18). Это не фреймворк и не движок, а «команда как конфигурация»: 21 agent-роль, 6 процедур-скиллов и 5 расширений, которые превращают одиночный Pi-агент в конвейер «план → реализация → тесты → независимое ревью». Концептуально ближе всего к нашему процессу (роли + скиллы + AGENTS.md), но с механиками, которых у нас нет: prepass-ревьюеры как дешёвый фильтр перед дорогим ревьюером, формализованные review-раунды с лимитами, маршрутизация запросов между моделями по квотам/паузам/модальности, независимая проверка плана отдельной ролью до реализации, manifest-валидатор состава комплекта. Примечательна и публичная инженерная культура: в README разобрана реальная ошибка scout (маршрутизатор не менял модель при смене модальности входа и не учитывал паузы провайдера) с тремя добавленными тестовыми сценариями. Пересборка репозитория в один коммит и расхождение описания с README — признаки недавней радикальной переделки комплекта: опираться только на снапшот.

**Гипотезы тимлида к проверке:**

1. **Prepass-ревью:** пары «prepass → основной ревьюер» (code-reviewer-prepass → code-reviewer, simplicity-review-prepass → simple-code-reviewer) — дешёвый фильтр замечаний перед дорогим полным ревью. У нас ревью Пуаро всегда полное. Вопрос: нужен ли prepass-этап в нашем цикле (self-review уже есть, но выполняет автор — независимого дешёвого фильтра нет)?
2. **Формализованные review-раунды:** скилл handoff + `review_round.py` — раунды ревью конкретной версии изменений с лимитами, свод замечаний у пилота («что сделано, что проверено, что осталось открытым»). Сравнить с нашим task-via-subagents (реализация → self-review → code review → доработка): есть ли у нас лимит раундов и формализованный свод статуса?
3. **Квотный маршрутизатор моделей:** `fast-explorer-router.ts` — выбор модели по квоте/паузе провайдера/модальности входа, резервные провайдеры, запись ошибок квот, остановка при отсутствии резерва. У нас `PI_MODEL` один на запуск. Вопрос: нужен ли per-task/per-step выбор модели с fallback и учётом пауз?
4. **Plan-review как gate:** отдельные роли plan-reviewer и plan-simplicity проверяют, можно ли по плану выполнить задачу и принять результат, до начала реализации. У нас план подтверждает исполнитель (Reverse Briefing), независимой проверки плана нет. Вопрос: нужен ли нам gate «проверка плана до запуска сабагентов»?
5. **Разделение исполнителей по видам работ:** worker / test-worker / super-worker / pilot-worker / explorers — отдельные agent-промпты с разными разрешениями и глубиной. Сравнить с нашей таблицей «Подбор исполнителя» (роли + скиллы): что даёт выделение test-worker и explorer-градаций (fast/hard) как отдельных сущностей?
6. **Manifest и curated skills:** `manifest.json` описывает состав комплекта, `tests/test_manifest.py` проверяет целостность, `curated-skills.ts` ограничивает набор скиллов. Аналогия с нашей модульной системой и скиллами. Вопрос: нужен ли нам валидатор состава конфигурации (роли/скиллы/конвенции не разошлись с документацией)?
7. **Документирование истории ошибки:** реальный сбой scout описан в README публично: причина → исправление → три новых сценария в тестах маршрутизатора. Сравнить с нашими ретроспективами и реестром ретро (RETRO-ROADMAP): теряются ли наши находки без публичного «истории ошибки» формата?

**Связь с треком:** ближайшие аналоги — Agent Skills (#28, skill-pack поверх хост-агента), SwarmForge (#29, ролевая топология + handoff-протокол), bx-dev (#31, workflow-harness с ролями и merge-протоколом), pragmatic-orchestration (#38, skill suite поверх CLI-агентов). Отличия orchestration-flow-kit: это чистая конфигурация (Markdown-роли + TS-расширения) без собственного движка или CLI-обёртки — жизненный цикл, state и ошибки остаются в харнесе Pi; из всего трека сильнее всего давит на качество ревью (prepass, независимые раунды, quality-lens) и на экономику моделей (квоты, паузы, модальность). Единственный в треке комплект с публичной историей ошибки и тестами маршрутизатора на подставных ответах.

**Предварительный вердикт тимлида (уточнить по итогам):** 🟡 заимствовать паттерны (prepass-ревью, формализованные review-раунды с лимитами, квотный маршрутизатор моделей, plan-review gate, manifest-валидатор состава, публичный формат «истории ошибки») / 🔴 не dependency (GPL-3.0; конфигурация поверх Pi без движка, в PHP-движок не встраивается; принятие комплекта означало бы смену процесса, а не интеграцию).

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-18 10:39:54 UTC (1797590394) | Тимлид Алекс (pi@glm-5.3-flash~high) | Создание задачи |
| 2026-12-18 | Тимлид Алекс (pi@glm-5.3-flash~high) | Заполнена постановка по итогам предварительного ресерча (снапшот main `a56997b` от 2026-12-18): методология эпика, 7 гипотез, противоречие «GitHub description vs README», предварительный вердикт. Исполнитель — Аналитик Шерлок (pi). |
| 2026-12-21 10:45:50 UTC (1797849950) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Исследование выполнено по снапшоту main `a56997ba892db1483788ad6dd3e8bf2ad82834d5` от 2026-12-18 (совпадает с постановкой; на 2026-12-21 актуален; репозиторий получен самостоятельно через прокси — codeload tarball + GitHub API). Создан `docs/research/framework-comparisons/orchestration-flow-kit-comparison.md`; строка #42 добавлена в summary, сводка 41/41 → 42/42 (тренды: agent loop 20/42, SKILL.md 32/42, MCP 22/42, compression 15/42, security 9/42, sub-agents 29/42, уровни абстракции 20→21, языковая таблица). Гипотезы: все 7 подтверждены (3 — с уточнениями, 2 — с подтверждением пробела у нас); противоречие «GitHub description vs README» разрешено (dual-host до пересборки); утверждение постановки «история сжата в один коммит» опровергнуто (15 коммитов, родитель 534a2fee); звёзды 12★ (постановка) → 17★ (факт). Локальные проверки комплекта прогнаны: 1+12+53+17+131+29 тестов OK (review-round — 131, из них 7 skipped — задокументированная совместимость с session-metrics; маршрутизатор — против реального Pi SDK 1.10.0 на подставных ответах). Итоговый verdict: 🟡 паттерны (prepass-фильтр, лимит review-раундов+dispositions, fail-closed отчёт, confirmed-quota routing+cooldown, manifest-валидатор, plan-gate R&D, формат «истории ошибки») / 🔴 не dependency (GPL-3.0, конфигурация поверх Pi без движка). Отчёт агента — docs/agents/reports/system-analyst/2026-12-21_10-45_orchestration-flow-kit-research.md. Статус in_progress сохранён — приёмка, done и чекбокс стадии за тимлидом. |
| 2026-12-21 11:12:56 UTC (1797851576) | Аналитик Шерлок (pi@glm-5.3-flash~high) | Доработка по ревью Бэка Пуаро (docs/agents/reports/code-reviewer-backend/2026-12-21_11-05_orchestration-flow-kit-research-review.md, вердикт CHANGES REQUESTED). R-1 — в comparison-отчёте добавлен пропущенный профиль `code-reviewer` (нативная Medium-линия, Sol 6.2, `openai-codex/gpt-6.2-sol`, входит в `FIXED_ROLES`): строка «Каноническое ревью» §3 и §5 «Уровни и линии»/«Availability» (правило включения: подтверждённая квота → `code-reviewer`/`astra-reviewer`, прочая недоступность → `code-reviewer`, Sol-авторство → `astra-reviewer`); «Medium lane» из §2 получила адресата; сводка #42 и эпик 1t синхронизированы. N-1 — manifest.json: 84 → 74 файла (отчёт аналитика §3). N-2 — атрибуция skipped уточнена в comparison §0, отчёте аналитика и сводке #42: 131 тест, 7 skipped = 6 — нет внешнего плагина `session-metrics` + 1 — macOS-only restricted check `sandbox-exec`; сумма 243 = 236 passed + 7 skipped. N-3 — план реализации отмечен 7/7 (шаги выполнены, чекбоксы оставались пустыми; правило todo/AGENTS.md о прогрессе чекбоксами). N-4 — цитаты приведены к дословным (`trusted local tools/mode/execution, not a sandbox` по трём источникам; пакетов README — `README.md:133/223`; склейка независимости — многоточие; пересказы помечены с ссылками `AGENTS.md:62/69`, `README.md:11/122`). N-5 — пробел переформулирован в §12.7/§13.6/§14.5 и сводке: структурная валидация ролей есть (`bin/validate-roles` в `make check`), нет валидатора инвентаря (файлы ↔ индексные документы) и скиллов/конвенций. N-6 — frontmatter-обобщение уточнено с исключениями (`plan-simplicity` inherit_context: true; `general-purpose` prompt_mode: append, без inherit_context). O-1 — «5 аспектов» уточнено до «5 обязательных + условный шестой» (comparison §2/§4/§12, сводка). O-2 — группировка расширений/скриптов и «билинейна» исправлены в отчёте аналитика. O-3 — числа todo-md validate помечены «на момент прогона». O-4 — легенда вердиктов сводки приведена к фактическому употреблению. O-5 — «посимвольно» заменено на «совпадение списка путей (sorted, без дублей)». Предыдущие записи Change History не переписывались; устаревшие формулировки skipped в записи 10:45 оставлены как история, актуальные — в документах. Отчёт о доработке — docs/agents/reports/system-analyst/2026-12-21_11-15_orchestration-flow-kit-review-fixes.md. |
| 2026-12-21 | Тимлид Алекс (pi) | Ревью и верификация — APPROVE (§12 отчёта code-reviewer-backend 2026-12-21_11-05); замечания R-1, N-1…N-6 и O-1…O-5 закрыты (наблюдения N-7/N-8 и O-6/O-7 учтены в приёмке: формулировка этапа 1t про валидатор синхронизирована). Задача переведена в `done`, перенесена в `todo/done/`, PR: https://github.com/prikotov/task-orchestrator/pull/606. |
