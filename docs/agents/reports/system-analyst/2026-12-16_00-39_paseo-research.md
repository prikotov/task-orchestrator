# Ресёрч Paseo: многоповерхностная (multi-surface) ADE со слоем событийной автоматизации

**Роль:** Аналитик Шерлок
**Дата:** 2026-12-16
**Объект:** Paseo (`getpaseo/paseo`) — сайт paseo.sh, монорепозиторий `main` (SHA `9b3fbfe577679e34e991d52f9f05fba40e21ebb4`, окно анализа 2026-12-15 17:33–17:45 UTC), релизы `v0.21.3` (2026-12-13) и `v0.21.4` (2026-12-14); артефакты `docs/research/framework-comparisons/paseo-comparison.md`, строка #40 в `docs/research/agent-frameworks-summary.md`
**Задача:** TASK-research-paseo

---

## Итог

Research-задача этапа 1s evergreen-эпика `EPIC-research-agent-frameworks-comparison` выполнена по единой методологии (5 осей). Создан `docs/research/framework-comparisons/paseo-comparison.md`, добавлена строка #40 в сводную таблицу (40/40 артефактов), пересчитаны затронутые тренды, добавлен девятнадцатый уровень абстракции `Multi-device ADE / control surface + event-driven automation layer`. `make md-links` и `php vendor/bin/todo-md validate TASK-research-paseo` — зелёные. Коммит не выполнялся (по поручению владельца).

## Проверка пяти гипотез постановки

1. **Лицензия — гипотеза риска опровергнута (главная находка).** GitHub API отдаёт `NOASSERTION` («Other»), но текст LICENSE (sha `2f590314…`, проверен 2026-12-15) — короткая преамбула о третьих компонентах + **полный неизменённый текст Apache-2.0**. Ни Commons Clause, ни source-available ограничений, ни NOTICE с надстройками в корне нет; `package.json` и README говорят «Apache-2.0», сайт «open source under Apache-2.0». Вывод: заявление сайта истинно; `NOASSERTION` — артефакт детектора лицензий, не сопоставившего файл из-за преамбулы. Лицензионный риск заимствования паттернов — нулевой. Отдельно зафиксирован нелицензионный риск: проект одного человека (Mohamed Boudra, GitHub Sponsors) — bus factor = 1.
2. **Модель оркестрации — уточнена: три слоя, не «или-или».** (а) Ручная работа с нескольких поверхностей: workspaces/worktrees, split-панели, Subagents track, полная паритетность mobile. (б) Агентная (LLM-управляемая) оркестрация: daemon внедряет агентам нейтральный каталог инструментов (create_agent, send_agent_prompt с режимами queue/steer/interrupt, workspaces, schedules, PR-watches) через MCP или нативно; рецепты — устанавливаемые orchestration skills (`/paseo-handoff`, `/paseo-committee`, `/paseo-advisor`); agent profiles с заметками «When to use». (в) Детерминированная автоматизация: cron-schedules (fresh agent), heartbeats (тот же агент), PR/MR-watches (v0.17.1), Hub-триггеры (GitHub/Linear/Slack/Discord/webhooks, continuation-режимы conversation/key/new), публикуемый пакет `@getpaseo/workflows` — durable машина состояний (DSL+YAML+IR; шаги agent/integration/wait_workflow/gate/sleep; таймауты; выражения outcome()/attempts()). Chain engine (retry/backoff/CB/quality gates/budget/fix_iterations) отсутствует во всех трёх слоях.
3. **Remote-модель — подтверждена с деталями.** Релей: исходящее соединение daemon → релей, zero-knowledge (видит только IP/тайминги/размеры/session IDs), Noise `NK` (ChaChaPoly/SHA256) со счётчиками и защитой от повтора по умолчанию (v0.19.0+), legacy NaCl box — только явный opt-out с задокументированной replay-уязвимостью; pairing через QR с публичным ключом в URL-фрагменте; pinning `minimumSecurityMode: protected` за идентичностью daemon; production-релей — отдельный Elixir-сервис `getpaseo/paseo-relay`, самохостируемый. Hub — отдельный opt-in сервис, исходящее соединение **мимо релея**, разрешение `hub.execute` отзываемо, самохостинг поддержан. Для task-orchestrator — R&D-референс на случай появления удалённой управляющей поверхности.
4. **Schedules / Release Radar — уточнено: реальное и маркетинговое разделены.** Schedules (cron с таймзоной, run-once, pause/resume/logs, серия фиксов распределения слотов) и heartbeats (Waiting-статус v0.21.0) — зрелые; PR/MR-watches — реальны (v0.17.1, 2026-11-21). «Release Radar» — подпись в hero-макете главной страницы: страницы документации нет, в CHANGELOG не упоминается; учитывается как маркетинговая поверхность, реальный функциональный аналог — watches. Это зафиксировано в строке таблицы и отчёте (рисунок «маркетинговая декларация ≠ верифицированная возможность»).
5. **Потребление артефактов агентов — уточнено: producer, не governance.** Paseo не управляет `AGENTS.md`/`CLAUDE.md` (их читают сами обёрнутые CLI); Paseo — producer устанавливаемых навыков `skills/*` в формате `SKILL.md` (установка `npx skills add getpaseo/paseo`, серверный модуль `orchestration-skills` с транзакциями каталога); плагины добавляют инструкции агентам; dotfiles/`.env` копируются в worktree через `.worktreeinclude`; desktop явно «не управляет навыками агента».

## Сводная таблица: пересчитанные тренды

- agent loop: 20/40 (Paseo не execution layer — provider-адаптеры, цикл у поставщика);
- SKILL.md: 31/40 (Paseo — producer orchestration skills);
- MCP: 22/40 (двусторонне: MCP-сервер каталога инструментов для агентов + `/mcp` для внешних клиентов + агенты подключают MCP-серверы);
- compression: 15/40 (без изменений — compaction у обёрнутых CLI);
- sub-agents/multi-agent: 27/40 (managed субагенты любого поставщика + нормализация provider-native субагентов);
- уровень абстракции: 19-й (`Multi-device ADE / control surface + event-driven automation layer`), язык TypeScript дополнен;
- индивидуальные рекомендации Paseo добавлены в полный перечень (8 пунктов, P2…R&D).

## Вердикт

Классификация: `multi-device ADE / control surface + event-driven automation layer over external coding agents`. Ближайшие аналоги Orca ADE #30 / qm #32 / omnigent #33 / Herdr #34 / bb #36 / T3 Code #37; по полноте продукта — новый максимум трека.

- 🔴 **не dependency** — TypeScript/Node, интерактивная ADE, нет chain-level resilience; bus factor = 1;
- 🟡 **заимствовать паттерны** — creation journal (idempotency keys ≠ attempts, receipts, «unknown outcome» вместо слепого повтора; сильнее prefix-replay bb #36) → `ChainExecution`/`AgentRunner`; тройное разделение автоматизации schedule/heartbeat/watch → `DynamicLoop`; владение worktree + чтение конфигурации из committed base-ветки → `GitIdentity`; gate-шаги и outcome()/attempts(); replica-sync (seq+generation+tombstones); continuation-режимы; семантические additive-разрешения;
- 🟢 **optional manual/automation environment** — Apache-2.0, без телеметрии, релей/Hub самохостируемы.

## Отклонения от буквы постановки

- Файл отчёта размещён в `docs/research/framework-comparisons/paseo-comparison.md` (как в постановке Human Brief), а не `docs/research/paseo-comparison.md`: все 40 существовавших на тот момент comparison-документов (плюс один review-файл — `oh-my-openagent-review.md`, всего 41 файл) живут в `framework-comparisons/`, ссылочный формат сводной таблицы и `make md-links` требуют именно этот путь. Проверка `ls docs/research/paseo-comparison.md` из раздела 6 постановки из-за этого не применима дословно; фактический файл — `ls docs/research/framework-comparisons/paseo-comparison.md`.
- Snapshot: задача заявляла `v0.21.3` (2026-12-14); анализ выполнен 2026-12-15 по `main` (SHA `9b3fbfe577679e34e991d52f9f05fba40e21ebb4`, окно 17:33–17:45 UTC); в ходе анализа вышел `v0.21.4` (2026-12-14) — зафиксирован в шапке отчёта, выводы привязаны к дате обращения.

## Статус процесса

Задача и чекбокс стадии 1s оставлены `in_progress` до процессной приёмки (прецедент стадий 1o/1p/1q): ожидается review (по традиции трека — Ревьювер Бэка Пуаро), затем приёмка тимлидом, перевод в done и PR. Коммит не выполнялся — по явному поручению владельца.

## Пропущенные проверки

PHPUnit/Psalm не запускались: изменения строго документационные (`docs/**`, `todo/**`), код и конфигурации не затронуты (исключение 1 из AGENTS.md).

## Доработка по результатам ревью (2026-12-16, та же ветка)

Ревью: `docs/agents/reports/code-reviewer-backend/2026-12-16_00-54_paseo-research-review.md` (Ревьювер Бэка Пуаро; вердикт «изменения требуются» — 1 обязательное и 4 мелких замечания). Все пять закрыты:

1. **CR-1 (обязательное) — закрыт добавлением 7-й оси, критерий задачи сохранён.** В таблицу §13 добавлена ось **Extensibility**: плагины/провайдеры/SDK/CLI/MCP/навыки/DSL по всем семи колонкам. Выбор осознанный, против альтернативы («переформулировать критерий под 6 осей»): (а) замысел критерия — широкое сравнение с аналогами, сужение критерия ослабило бы артефакт; (б) материал оси уже верифицирован — §11 отчёта и колонка extensibility сводной таблицы (строки #30/#32/#33/#34/#36/#37/#40 — принятые факты трека); (в) ось Extensibility не пересекается с уже имеющимися (state частично покрыт осью «Идемпотентность», error handling — осью «Chain-level resilience», extensibility не был покрыт вовсе).
2. **CR-2 — снимок привязан к commit SHA `9b3fbfe577679e34e991d52f9f05fba40e21ebb4`** (гипотеза ревьювера подтверждена). Как подтверждён: (а) журнал аналитической сессии (2026-12-15, 17:33:17–17:45:30 UTC) фиксирует `pushed_at` репозитория 17:25:33 UTC, но не сам SHA; (б) GitHub API (проверка 2026-12-16): `9b3fbfe5` «Keep a tall question card…» (#13461, 15:42:42 UTC) — прямой родитель `0296c561` «reconcile 0.21.5» (17:49:01 UTC), промежуточных коммитов нет; (в) окно анализа 17:33–17:45 UTC лежит строго между 15:42 и 17:49 → `main` HEAD в течение всего анализа — `9b3fbfe5`. SHA добавлен в шапку comparison-отчёта (в стиле свежих отчётов трека — bb #36, Strands #39, T3 Code #37) и в §16.
3. **CR-3 — калька «многосюрфейсная» устранена (8 вхождений, 3 файла).** Заменено на «многоповерхностная (multi-surface)» (заголовки, классификация) и «ручная работа с нескольких поверхностей» (слой 1) — согласовано с глоссарием сводки («control surface — управляющая поверхность»); глоссирование английским термина — при первом упоминании в каждом документе.
4. **CR-4 — подсчёт в разделе «Отклонения» исправлен:** «все 40 существовавших на тот момент comparison-документов (плюс один review-файл — `oh-my-openagent-review.md`, всего 41 файл)».
5. **CR-5 — формулировка смягчена до подтверждаемой:** «retired-навык `paseo-loop` выведен из обращения (#12475 — PR подтверждает вывод навыка)»; связка «заменён heartbeats» удалена как не подтверждённая источником.

Перепроверки после правок: `make md-links` — зелёный; `php vendor/bin/todo-md validate TASK-research-paseo` — 0 ошибок/0 предупреждений; `make validate-todo` — без новых ошибок (исторические предупреждения метаданных эпиков). Коммит по-прежнему не выполняется — по поручению владельца.
