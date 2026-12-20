---
# Metadata (Метаданные)
type: epic
created: 2026-07-29
value: V3
complexity: C3
priority: P2
author: Тимлид Алекс (pi)
assignee: Аналитик Шерлок (pi@glm-5.3-flash~high)
status: in_progress
branch: task/research-orchestration-articles
pr: https://github.com/prikotov/task-orchestrator/pull/602
started: 
---

# EPIC-research-orchestration-articles: Исследование статей по оркестрации (Orchestration Patterns, Saga, Choreography vs Orchestration)

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
Движок оркестрации AI-агентов развивается без систематического обзора классических и современных паттернов оркестрации (orchestrator tax, saga, choreography vs orchestration, compensation, failure handling). Архитектурные решения принимаются вслепую: команда рискует повторно изобретать колёса и упускать проверенные решения, которые уже описаны в литературе по распределённым системам.

### Варианты или путь решения (Solution Sketch)
Серия исследовательских задач по единой методологии из 6 критериев: каждая статья изучается отдельной задачей, по ней пишется research-отчёт с маппингом на компоненты task-orchestrator и вердиктом apply / study / skip. Финальная задача сводит результаты в таблицу с классификацией и рекомендациями.

### Ожидаемый результат (Expected Result)
По каждому известному паттерну оркестрации есть обоснованный вердикт: применять его в task-orchestrator или нет — с маппингом на конкретные модули и оценкой усилий. Сводная таблица с ранжированием паттернов служит основой для планирования доработок движка.

## 1. Concept and Goal (Концепция и цель)
### Story (Job Story)
> **Job Story:** Когда мы проектируем и улучшаем нашу систему оркестрации AI-агентов (chain-based execution, retry, circuit breaker, dynamic loops), я хочу систематически исследовать классические и современные статьи по оркестрации (orchestrator tax, saga pattern, choreography vs orchestration, saga interactions, failure handling, compensation), чтобы определить, какие паттерны и anti-patternы применимы к нашему движку — и избежать повторного изобретения колёс.

### Goal (Цель по SMART)
Исследовать серию статей по оркестрации по единой методологии из 6 критериев. По каждой статье — research-отчёт в `docs/research/orchestration-articles/` с маппингом на нашу архитектуру (chain execution, retry, circuit breaker, dynamic loops) и вердиктом: apply (применить) / study (изучить детально) / skip (пропустить). Сводная таблица с классификацией и рекомендациями в `docs/research/orchestration-articles-summary.md`.

### Режим ведения трека (evergreen)
Трек ведётся в evergreen-режиме (вечнозелёный): появление новой значимой статьи об оркестрации AI-агентов → новая задача Этапа 1 + строка в сводной таблице. Фиксированный дедлайн Goal не применяется, текст Goal сохраняется как исторический. Закрытие — только явным решением владельца.

## 2. Context and Scope (Контекст и границы)
* **In Scope (Что делаем):**
  * Исследование каждой статьи по единой методологии (6 критериев)
  * Индивидуальные research-отчёты в `docs/research/orchestration-articles/`
  * Сводная таблица с классификацией и рекомендациями в `docs/research/orchestration-articles-summary.md`
  * Чёткий вердикт по каждой статье: apply / study / skip — с обоснованием
  * Явный маппинг каждого паттерна на компоненты task-orchestrator (AgentRunner, ChainExecution, DynamicLoop, GitIdentity)
* **Out of Scope (Чего НЕ делаем):**
  * Написание кода реализации паттернов — только исследование и рекомендации
  * Полное перепроектирование архитектуры — только при наличии явных gaps
  * Бенчмарки производительности

## 3. Requirements (Требования, MoSCoW)

### 🔴 Must Have (Блокирующие требования)
- [ ] Каждая статья исследована по единой методологии из 6 критериев
- [ ] По каждой статье создан отчёт в `docs/research/orchestration-articles/<article-slug>-research.md`
- [ ] Сводная таблица в `docs/research/orchestration-articles-summary.md`
- [ ] Чёткий вердикт по каждой: apply / study / skip — с обоснованием
- [ ] Явный маппинг каждого паттерна на компоненты task-orchestrator

### 🟡 Should Have (Важные требования)
- [ ] Выявление gaps в нашей архитектуре, которые статья подсвечивает
- [ ] Оценка усилий внедрения (effort) для каждого apply-решения
- [ ] Сравнительная таблица с группировкой по категориям (pattern type, domain, failure handling)

### 🟢 Could Have (Желательно)
- [ ] Визуализация (Mermaid-диаграммы) ключевых паттернов и маппинга на нашу архитектуру

### ⚫ Won't Have (Не в этот раз)
- [ ] Код реализации любого из паттернов
- [ ] Изменение архитектуры по результатам — отдельными задачами вне эпика

## 4. Solution Design (Техническое решение)

Исследование проводится в два этапа:

**Этап 1 — Индивидуальные research-задачи (параллельные):** каждая задача изучает одну статью, пишет отдельный research-документ и заполняет свою строку в сводной таблице `docs/research/orchestration-articles-summary.md`. Задачи независимы, могут выполняться параллельно разными сабагентами.

**Этап 2 — Финальная задача:** после завершения серии исследований финальная задача проверяет полноту таблицы, выявляет тренды, ранжирует паттерны и составляет итоговые рекомендации.

Все отчёты размещаются в `docs/research/orchestration-articles/`.

**Единая методология — 6 критериев оценки статьи:**

1. **Тезис / проблема** — какую проблему оркестрации решает статья
2. **Паттерн / концепция** — ключевая идея (orchestrator tax, saga, choreography, compensation, retries)
3. **Область применения (domain)** — микросервисы, workflows, AI-агенты, distributed systems
4. **Failure handling** — как обрабатываются сбои (retry, circuit breaker, compensation, sagas)
5. **Маппинг на нашу архитектуру** — соответствие компонентам task-orchestrator (AgentRunner, ChainExecution, DynamicLoop, GitIdentity)
6. **Применяемость (вердикт)** — apply / study / skip + оценка усилий + выявленные gap'ы

```mermaid
flowchart LR
    A[Research Tasks] -->|individual reports| B[docs/research/orchestration-articles/]
    A -->|fill rows| C[orchestration-articles-summary.md]
    D[Summary Task] -->|verify & analyze| C
    D -->|rank & recommend| E[Final Recommendations]
```

## 5. Implementation Plan (План реализации)

### Этап 1: Индивидуальные исследования (параллельные)

- [x] [TASK-research-orchestrator-tax](done/TASK-research-orchestrator-tax.todo.md) — Martin Fowler «Orchestrator Tax» (https://martinfowler.com/articles/orchestrator-tax.html). Overhead от централизованной оркестрации, альтернативы (choreography), когда стоит платить цену.
- [x] [TASK-research-omega-reliable-frameworks](done/TASK-research-omega-reliable-frameworks.todo.md) — книга Ω «Инженерия надёжных фреймворков на AI-агентах» (первоисточник без внешнего URL — локальная копия в репозитории: `docs/research/orchestration-articles/sources/omega-reliable-ai-agent-frameworks.html`). Роли, спецификация, workflow как state machine, hooks/permissions, многоуровневая верификация, recovery, экономика, параллелизм и delivery control plane.
- [x] [TASK-research-agentic-design-patterns](done/TASK-research-agentic-design-patterns.todo.md) — каталог «Agentic Design Patterns» (Кирилл Мокевнин, https://mokevnin.github.io/agentic-coding-design-patterns/ru/). Каталог паттернов агентного программирования (срез 2026-10-25: 28 паттернов + 5 антипаттернов + 3 обзора): постановка задачи, контекст, верификация, организация + антипаттерны.
- [x] [TASK-research-aipdlc-whitepaper](done/TASK-research-aipdlc-whitepaper.todo.md) — белая книга «AI-Disrupt PDLC» v2.0 (https://aipdlc.ru/documents/ru/whitepaper_full_ru.pdf, 175 стр.). Двухпетлевая модель, мультиагентные паттерны, eval-driven development, validation spine, governance mesh, Guardian Agents, метрики.
- [x] [TASK-research-agent-pipelines-textbook](done/TASK-research-agent-pipelines-textbook.todo.md) — учебник «Агентные пайплайны: контроль, верификация и надёжность разработки» (издание 1, 2026-09-12; первоисточник без внешнего URL — локальная копия: `docs/research/orchestration-articles/sources/agent-pipelines-textbook.pdf`). Основной цикл (бриф → воркеры → верификаторы → loop), матрица хуков, принципы контроля, теория надёжности, конечный автомат.
- [x] [TASK-research-agents-vibe-coding](done/TASK-research-agents-vibe-coding.todo.md) — курс «Агенты и вайб-кодинг» (сборка по переписке практиков, 2026-08-10, 194 стр., 10 модулей; первоисточник без внешнего URL — локальная копия: `docs/research/orchestration-articles/sources/agents-and-vibe-coding.pdf`). Постановка задачи, обвязка, делегирование, многоагентность, проверка, автономность, безопасность, экономика.
- [x] [TASK-research-pi-durable](done/TASK-research-pi-durable.todo.md) — пост Earendil Works «Pi Durable» (https://earendil.com/posts/pi-durable/). Долговечное исполнение AI-агентов: чекпойнты после каждого шага и resume, replay-семантика вызовов, saga-компенсация bottom-up, ожидание задач `failFast`, документы-состояние в атомарных коммитах, компакция контекста, смена кода без остановки.
- [x] [TASK-research-anthropic-code-review](done/TASK-research-anthropic-code-review.todo.md) — статья Anthropic «Solving Code Review» (https://claude.dev/blog/solving-code-review-at-anthropic/). Агентный code review: ревью-агенты, роли человек/агент, качество и границы автономности ревью. Маппинг на наш review-процесс (Пуаро/Хаус, RACI, SDLC) и на движок (ревью как шаги цепочки). Добыча первоисточника — через HTTPS-прокси (`CODEX_HTTP_PROXY`), локальная копия в `sources/`.
- [x] [TASK-research-anthropic-agent-memory](done/TASK-research-anthropic-agent-memory.todo.md) — статья Anthropic «The components of agent memory» (https://www.anthropic.com/research/components-of-agent-memory). Память агента: memory notes, dreaming (офлайн-рефлексия над логами), salience, wiki-представления, иерархия с инжектируемым верхним слоем. Проверка гипотезы владельца о трёх горизонтах памяти проекта; сопоставление ретро-механизма с dreaming. Маппинг на процесс (AGENTS.md/конвенции/todo/ретро) и на движок (dreaming как шаг цепочки, контроль качества заметок). Добыча первоисточника — через HTTPS-прокси, локальная копия в `sources/`.
- [x] [TASK-research-osinara-agent-memory](done/TASK-research-osinara-agent-memory.todo.md) — техдок Osinara «Как устроена память агента» (первоисточник без внешнего URL — локальная копия: `docs/research/orchestration-articles/sources/osinara-agent-memory.pdf`). Вторая задача memory-трека: три слоя памяти (активный контекст / журнал / claims с нитями), атомарная запись в одной транзакции, локальный retrieval (E5 + pgvector), групповое ревью памяти, границы доступа с HITL-approval. Проверка гипотезы о трёх горизонтах против работающей реализации; маппинг на процесс и движок.
- [x] [TASK-research-google-agent-skills](done/TASK-research-google-agent-skills.todo.md) — гид Google «Навыки агентов» (май 2026, рус. перевод v2; первоисточник без внешнего URL — локальная копия: `docs/research/orchestration-articles/sources/google-agent-skills-ru.pdf`). Дисциплина скиллов: анатомия SKILL.md по стандарту agentskills.io, прогрессивное раскрытие, типология отказов (триггер/исполнение/бюджет/регрессия), оценка (ReliabilityBench), прод-цикл, мета-навыки, композиция. Сверка нашей скилл-модели (`docs/agents/skills/*`) с каноном; связка «навыки = процедурная память» с memory-треком; кросс-сравнение с addyosmani-сравнением июня 2026.

### Этап 2: Сводный анализ (после завершения серии исследований)

- [ ] TASK-research-orchestration-articles-summary — Сводная таблица и итоговые рекомендации (создаётся по мере накопления статей)

## 6. Definition of Done (Критерии приёмки эпика)
- [ ] Все индивидуальные research-задачи выполнены
- [ ] Каждый research-документ создан в `docs/research/orchestration-articles/`
- [ ] Сводная таблица `docs/research/orchestration-articles-summary.md` создана и заполнена
- [ ] По каждой статье есть вердикт: apply / study / skip
- [ ] Финальная задача с ранжированием и рекомендациями выполнена
- [ ] Evergreen-режим (решение владельца 2026-09-13): эпик закрывается ТОЛЬКО явным решением владельца, а не автоматически по исчерпанию задач. Пока эпик открыт — сводная таблица `docs/research/orchestration-articles-summary.md` остаётся актуальной: comparison-артефакт и строка на каждую исследованную статью.

## 7. Release Notes and Deployment (Инструкция по релизу)
Не требуется — эпик содержит только исследовательские задачи (docs).

## 8. Risks and Dependencies (Риски и зависимости)
- Статьи могут быть недоступны напрямую (paywall, archived) — использовать добросовестные вторичные источники
- Паттерны из микросервисов могут не полностью映射 на AI-агентов — маппинг с осторожностью
- Некоторые статьи могут быть устаревшими — учитывать дату публикации

## 9. Sources (Источники)
- Прецеденты: `todo/EPIC-research-approaches-comparison.todo.md`, `todo/EPIC-research-coding-agents-comparison.todo.md`, `todo/done/EPIC-research-agent-frameworks-comparison.md`
- Существующие research-документы: `docs/research/`
- Первоисточники: Martin Fowler, blogposts, conference talks

## 10. Comments (Комментарии)
Эпик открывает четвёртый ресерч-профиль — «статьи по оркестрации» (patterns, anti-patterns, choreography vs orchestration, saga), дополняющий три трека: подходы/процессы (`EPIC-research-approaches-comparison`), CLI-агенты кодинга (`EPIC-research-coding-agents-comparison`), фреймворки оркестрации (`EPIC-research-agent-frameworks-comparison`). В отличие от трека «подходы/процессы» (SDLC/PDLC, dark vs lit factory), этот трек фокусируется на **технических паттернах оркестрации** (orchestrator tax, sagas, compensation, choreography). Задачи Этапа 1 можно выполнять в любом порядке и параллельно.

## Change History (История изменений)
| Дата | Автор (роль) | Изменение |
| :--- | :--- | :--- |
| 2026-07-29 | Тимлид Алекс (pi) | Создание эпика. Четвёртый ресерч-трек: статьи по оркестрации (patterns, anti-patterns). Первая задача — TASK-research-orchestrator-tax. |
| 2026-08-16 | Бэкендер Левша (pi) | Миграция на формат todo-md 0.0.10: файл переименован в `EPIC-*.todo.md`, статус `pending` → `todo`, добавлены разделы Human Brief и поле `pr`, формат author/assignee приведён к виду «Роль (агент)». |
| 2026-09-11 | Тимлид Алекс (pi) | Добавлена задача TASK-research-t3-code (предложена пользователем): T3 Code — оркестратор агент-харнесов (BYO harness, branch-per-thread, one-button PR, remote control). Продукт/репозиторий как первоисточник паттернов — прецедент TASK-research-agents-crew. |
| 2026-09-11 | Тимлид Алекс (pi) | Stage 1: TASK-research-t3-code выполнена (PR #385) — оценка 18/18, apply (capability-контракт, BYO subscription) / study (worktree, durable threads, совместимость продолжения, remote, permissions) / skip (one-button PR). Гипотезы: 4 подтверждены, 1 частично, 1 частично опровергнута. Файл задачи перенесён в `todo/done/`. Эпик остаётся в работе (Этап 2 — сводный анализ — после накопления источников). |
| 2026-09-11 | Тимлид Алекс (pi) | Задача TASK-research-t3-code исключена из эпика и перенесена в продуктовый трек EPIC-research-agent-frameworks-comparison (переоткрыт) по решению владельца: T3 Code — продукт, а не статья. |
| 2026-09-13 | Тимлид Алекс (pi) | По решению владельца за эпиком закреплён evergreen-режим: новые значимые статьи об оркестрации пополняют трек задачами Этапа 1; закрытие — только явным решением владельца, а не автоматически по исчерпанию задач. |
| 2026-09-24 | Тимлид Алекс (pi) | Добавлена задача TASK-research-omega-reliable-frameworks (предложена владельцем): книга Ω «Инженерия надёжных фреймворков на AI-агентах» — 12 глав о надёжности AI-agent фреймворков. Прецедент хранения первоисточника: локальная копия без внешнего URL размещена в `docs/research/orchestration-articles/sources/`. |
| 2026-09-24 | Тимлид Алекс (pi) | Добавлена задача TASK-research-agentic-design-patterns (предложена владельцем): каталог «Agentic Design Patterns» Кирилла Мокевнина (~40 паттернов, публичный URL). |
| 2026-09-24 | Тимлид Алекс (pi) | Добавлена задача TASK-research-aipdlc-whitepaper (предложена владельцем): белая книга «AI-Disrupt PDLC» v2.0 (175 стр., публичный PDF). Акцент — Часть 2 «Архитектурное ядро PDLC»; методологические части — обзорно с разграничением доменов; кросс-ссылка на трек approaches-comparison при пересечениях. |
| 2026-09-24 | Тимлид Алекс (pi) | Добавлена задача TASK-research-agent-pipelines-textbook (предложена владельцем): учебник «Агентные пайплайны» (7 глав, без внешнего URL). Первоисточник сохранён в `docs/research/orchestration-articles/sources/` рядом с книгой Ω — папка материалов трека. |
| 2026-09-24 | Тимлид Алекс (pi) | Добавлена задача TASK-research-agents-vibe-coding (предложена владельцем): курс «Агенты и вайб-кодинг» (194 стр., 10 модулей, сборка по переписке). Первоисточник — без внешнего URL — сохранён в папку материалов `sources/`; акцент разбора — модули М2/М3/М5/М6/М7; кросс-ссылки на треки approaches/coding-agents при пересечениях. |
| 2026-10-24 | Аналитик Шерлок (pi) | Добавлена и выполнена задача TASK-research-pi-durable (предложена владельцем, evergreen): пост Earendil Works «Pi Durable» — долговечное исполнение AI-агентов. Отчёт `docs/research/orchestration-articles/pi-durable-research.md` — оценка 18/18: `study` (durable-журнал с resume, saga-компенсация, документы-состояние, summary-компакция) / `apply` (replay-классификация шагов, `failFast`-контракт для parallel/DAG, «store names, never code») / `skip` (malleable, буквальный API). Первый источник трека с живой реализацией компенсации и replay-семантики. Сводная таблица дополнена строкой #2 и backlog-рекомендациями 6–12. Файл задачи перенесён в `todo/done/`. |
| 2026-10-24 | Аналитик Шерлок (pi) | Выполнена задача TASK-research-omega-reliable-frameworks (PR #427): книга Ω «Инженерия надёжных фреймворков на AI-агентах» — 12 глав, все покрыты маппингом. Отчёт `docs/research/orchestration-articles/omega-reliable-frameworks-research.md` — оценка 18/18: `apply` (валидация архитектуры: компоненты ядра книги = наши модули; fix-итерации = bounded rework; бюджеты; портфель моделей) / `study` (enforcement-хуки и write boundary — главный gap, словарь классов отказов, dispatch-бюджеты, parking, baseline provenance, adversarial-верификация, production eval) / `skip` (ночная автономность, waves, founder-интерфейс, числа конвейера Ω). Самооценка по шкале книги: L2 «Verified pipeline» с элементами L3. Факты прошли двойную проверку (прямое чтение + RAG-допрос). Сводная таблица дополнена строкой #3, backlog-рекомендациями 13–22 и трендами 6–8. Файл задачи перенесён в `todo/done/`. |
| 2026-10-26 | Тимлид Алекс (pi) | Выполнена задача TASK-research-agentic-design-patterns (PR #429): каталог «Agentic Design Patterns» Кирилла Мокевнина — срез 2026-10-25 (42 содержательные страницы: 28 паттернов + 5 антипаттернов + 3 обзора инструментов + 6 служебных; состав пересчитан и сверен по первоисточнику). Отчёт `docs/research/orchestration-articles/agentic-design-patterns-research.md` — оценка 17/18: `apply` (процессный слой: правила промптов/скиллов/todo/, валидация цепочки implement как EPCC, писатель-рецензент на разных моделях, петля обратной связи) / `study` (триаж-автомат, эвалы outcome/trajectory, плановое обслуживание окружения, guardrails-инвентаризация) / `skip` (rewind/fork харнесов, инструментальные каталоги, служебные страницы). Гипотеза «одиночный агент vs оркестрация» подтверждена дословными формулировками: каталог — парная модель без конвейера агентов; конфликтов ни с одной главой нет. Метод: RAG-допрос по протоколу полного покрытия скилла knowledge-extraction (40 вопросов по главам + уточнения + сверка цитат по локальной сборке). Сводная таблица дополнена строкой #5, backlog-рекомендациями 34–44 и трендом 10. Самопроверка (2 раунда, 7 находок закрыты) + ревью документации (Гермиона, одобрено). Файл задачи перенесён в `todo/done/`. |
| 2026-10-26 | Тимлид Алекс (pi) | Выполнена задача TASK-research-aipdlc-whitepaper (PR #431): белая книга «AI-Disrupt PDLC» v2.0 (175 стр., 8 частей) — метод: скилл knowledge-extraction (RAG-допрос по протоколу полного покрытия: 26 вопросов чата + 7 поисков; ограничения индекса зафиксированы в §0/§13 отчёта). Отчёт `docs/research/orchestration-articles/aipdlc-whitepaper-research.md` — оценка 18/18: `apply` (валидация каркаса: двухпетлевая модель = цепочка + fix_iterations, валидация — встроенный слой, не третья петля; «LLM решает — детерминированные правила исполняют»; принцип 0,5X; консерватизм по мультиагентности — 15× токенов, 60–70 % задач одиночному агенту) / `study` (#50 budget-эскалация 80 %, #51 evals эскалаций, #52 Session Handoff из 4 артефактов, #53 событийный контур с конфигурацией запуска, #56 R-лестница автономии, #57 градуированная компакция) / `skip` (регуляторика Части 8, IDP/Tiny Teams, Guardian T3–T5, CTOR, числовые нормативы). Гипотезы: (а) подтверждена по существу, (б) частично, (в) подтверждена как направление. Сводная таблица дополнена строкой #7, рекомендациями 50–57 и трендом 12. Самопроверка (10 пунктов) + ревью документации (Гермиона, одобрено с замечаниями — 5 замечаний закрыты). Файл задачи перенесён в `todo/done/`. |
| 2026-11-08 | Тимлид Алекс (pi) | Добавлена задача TASK-research-anthropic-code-review (предложена владельцем, evergreen): статья Anthropic «Solving Code Review» (https://claude.dev/blog/solving-code-review-at-anthropic/) — агентный code review: ревью-агенты, роли человек/агент, качество и границы автономности ревью. Маппинг на две плоскости: наш review-процесс (Пуаро/Хаус, RACI, SDLC, ретро-реестр) и движок (ревью как шаги цепочки, контроль качества). Первый в треке источник про агентный ревью как отдельную дисциплину. |
| 2026-11-08 | Тимлид Алекс (pi) | Уточнение постановки TASK-research-anthropic-code-review: первоисточник доступен через HTTPS-прокси (`CODEX_HTTP_PROXY` из `.env.local`), проверено HTTP 200 без редиректа; метод добычи в плане/рисках обновлён (без VPN/копии владельца), локальная копия в `sources/` сохраняется как требование. |
| 2026-11-09 | Тимлид Алекс (pi) | Добавлена задача TASK-research-anthropic-agent-memory (предложена владельцем, evergreen): статья Anthropic «The components of agent memory» (Engineering, 2026-11-06) — память агента: memory notes, dreaming, salience, wiki-представления, иерархия с инжектируемым верхним слоем. Гипотеза владельца: трёхслойная модель проекта (долгосрочная = инструкции/конвенции, среднесрочная = задачи `todo/`, краткосрочная = сессии) + ретро как dreaming-контур. Первый в треке источник про память агента как отдельную дисциплину. Первоисточник доступен через HTTPS-прокси (проверено 2026-11-09: HTTP 200); скилл knowledge-extraction временно недоступен (HTTP 401) — в постановке предусмотрен fallback на прямое чтение копии. |
| 2026-11-10 | Тимлид Алекс (pi) | Добавлена задача TASK-research-osinara-agent-memory (предложена владельцем, evergreen): техдок Osinara «Как устроена память агента» (15.08.2026) — вторая задача memory-трека: три слоя памяти (активный контекст хода / журнал переписки / долговременные claims с нитями), атомарная запись в одной транзакции PostgreSQL, локальный retrieval (E5 + pgvector), групповое ревью памяти, границы доступа с HITL-approval. Первоисточник без внешнего URL — локальная копия добавлена в `sources/osinara-agent-memory.pdf` при постановке (прецедент книги Ω и учебника). Задача независима от Anthropic-memory — параллельное выполнение допустимо, кросс-сравнение двух реализаций памяти — Should Have. |
| 2026-11-10 | Тимлид Алекс (pi) | Добавлена задача TASK-research-google-agent-skills (предложена владельцем, evergreen): гид Google «Навыки агентов» (май 2026, рус. перевод v2, 38 стр.) — дисциплина скиллов: анатомия SKILL.md (стандарт agentskills.io), прогрессивное раскрытие, типология отказов, оценка (ReliabilityBench), прод-цикл, мета-навыки, композиция, выбор из сотен. Сверка нашей скилл-модели (`docs/agents/skills/*`) с каноном; связка «навыки = процедурная память» с memory-треком; кросс-сравнение с addyosmani-сравнением июня 2026 (строка #28 frameworks-трека). Трек определён по прецеденту T3 Code: документ (не продукт-оркестратор) → статейный трек. Первоисточник без внешнего URL — локальная копия в `sources/google-agent-skills-ru.pdf` при постановке. |
| 2026-12-16 | Аналитик Шерлок (pi) | Нормализация формата акторов (строки «История изменений») к канону «роль (агент)» по задаче TASK-chore-todo-md-legacy-validation; содержание строк сохранено. |
| 2026-12-20 | Тимлид Алекс (pi) | Stage 1: выполнены 4 задачи эпика — TASK-research-anthropic-code-review (строка #8, 17/18), TASK-research-anthropic-agent-memory (строка #9, 17/18), TASK-research-osinara-agent-memory (строка #10, 18/18), TASK-research-google-agent-skills (строка #11, 18/18). Все прошли ревью Пуаро (CHANGES REQUESTED → доработка → верификационное ревью APPROVE). Сводная таблица: строки #8–#11, рекомендации #58–#84, тренды 13–16. Файлы задач перенесены в `todo/done/`. PR: https://github.com/prikotov/task-orchestrator/pull/602. Эпик остаётся открытым (evergreen; Этап 2 — сводный анализ). |
