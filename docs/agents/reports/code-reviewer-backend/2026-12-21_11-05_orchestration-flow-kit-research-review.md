# Ревью: исследование orchestration-flow-kit (этап 1t) — ветка `task/research-agent-frameworks-batch`

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend_puaro)
**Дата:** 2026-12-21, окно проверки 10:45–11:05 UTC (17:45–18:05 +07)
**Объект:** незакоммиченное рабочее дерево ветки `task/research-agent-frameworks-batch` (HEAD `5d65c025`, afactory stage 1r уже закоммичен). Состав набора:
- новый [orchestration-flow-kit-comparison.md](../../../research/framework-comparisons/orchestration-flow-kit-comparison.md) — 244 строки, untracked;
- правка [agent-frameworks-summary.md](../../../research/agent-frameworks-summary.md) — +38/−19: строка #42, счётчики 41/41 → 42/42, Executive Summary, рекомендации, тренды (agent loop / SKILL.md / MCP / compression / security / sub-agents / error classification / уровни абстракции), языковая таблица, §14, Change History;
- новый отчёт аналитика [2026-12-21_10-45_orchestration-flow-kit-research.md](../system-analyst/2026-12-21_10-45_orchestration-flow-kit-research.md) — 98 строк, untracked;
- правка [TASK-research-orchestration-flow-kit.todo.md](../../../../todo/done/TASK-research-orchestration-flow-kit.todo.md) — +29/−28: чекбоксы, Change History;
- правка [EPIC-research-agent-frameworks-comparison.todo.md](../../../../todo/EPIC-research-agent-frameworks-comparison.todo.md) — +2/−1: строка этапа 1t, Change History; чекбокс стадии намеренно не отмечен.

**Задача:** TASK-research-orchestration-flow-kit (эпик EPIC-research-agent-frameworks-comparison, этап 1t)

---

## 1. Вердикт

**CHANGES REQUESTED** — 1 блокирующее замечание (R-1), 6 минорных (N-1…N-6), 5 наблюдений (O-1…O-5).

Исследование по существу сильное и проверяемое: снапшот действительно привязан к `a56997ba89…` (я перепроверил это независимо по blob-SHA восьми файлов через GitHub API, §6.1), опровержение «одного коммита» и разрешение противоречия «GitHub description vs README» подтверждаются первоисточником, ключевые числа (21/6/5/19, 15 коммитов, 150 файлов, +19 168/−13 554, 17★, 778 KB), объёмы файлов и тесты сошлись — я перезапустил все шесть наборов локальных проверок комплекта и получил те же результаты (243 теста, из них 7 skipped; §6.3). Арифметика счётчиков и трендов верна: 42 строки, 20/32/22/15/9/29/8 при знаменателе 42, уровни 21 на 42 проекта, устаревших «41/41» в активном тексте нет. Артефакты отделены от деклараций (README-заявления сверены с `manifest.json`/деревом; npm-пакеты названы декларациями; маршрутизатор проверен на подставных ответах, работа с реальными подписками не заявлена). Секретов, гомоглифов, битых таблиц и ссылок нет.

Блокирует одно: **ролевая топология заявлена полной (21 роль, «все 21 подтверждены `manifest.json`»), но в таблице §3 перечислены 20 профилей; пропущен `code-reviewer` — нативная Medium-линия (Sol 6.2), на которую опирается собственное утверждение отчёта о «Light/Medium lane» и которая по `handoff` включается при недоступности внешнего Claude.** Это несоответствие Must Have №3 постановки и внутренне противоречивое утверждение в документе; исправление точечное, но обязательное.

Остальные замечания — фактические неточности в цифрах и цитатах (manifest 74, а не 84; атрибуция 7 skipped; неотмеченный план; недословные цитаты; обобщённый frontmatter; переоценка нашего пробела с валидатором), они не меняют вердиктов и рекомендаций, но копируются дальше в сводку, эпик и следующие стадии — править до приёмки.

---

## 2. Объём и метод проверки

- Diff прочитан полностью (3 изменённых файла), новые файлы — целиком (comparison 244 строки, отчёт аналитика 98 строк).
- Снапшот `/tmp/orchestration-flow-kit` сверен с коммитом `a56997b` **независимо от аналитика**: 8 blob-SHA файлов совпали с GitHub API (§6.1). В каталоге нет `.git`, поэтому привязка сделана по содержимому, а не по `git rev-parse`.
- Первоисточники запрошены через `CODEX_HTTP_PROXY` из `.env.local` (значение не печаталось и не записывалось): репозиторий, коммит `a56997b`, родитель `534a2fee`, список коммитов, теги, релизы, дерево `.codex/` до пересборки.
- Локально перезапущены все шесть наборов проверок комплекта в снапшоте, включая `test_quota_router.mjs` против реального Pi SDK 1.10.0 (плоский `PI_INSTALL_ROOT` собран во `/tmp` вне репозитория).
- Прогнаны `php vendor/bin/todo-md validate`, `make validate-todo`, `make md-links`; отдельно — гигиена (секреты, гомоглифы, CR/NUL/zero-width, trailing whitespace, консистентность таблиц).
- PHPUnit/Psalm не запускались: изменения строго в `docs/` и `todo/`, код и конфигурации не затронуты (исключение 1 из «Предварительных проверок» AGENTS.md).
- Реализация задачи не менялась, `git commit`/`git push` не выполнялись, статус и front matter не переписывались.

---

## 3. Блокирующее замечание (R)

### R-1. Ролевая топология заявлена полной (21), но описаны 20 профилей: пропущен `code-reviewer` — нативная Medium-линия

**Где:**
- [orchestration-flow-kit-comparison.md](../../../research/framework-comparisons/orchestration-flow-kit-comparison.md):18 (§0 — «21 роль … подтверждены подсчётом»);
- там же :67–78 (§3: «Состав (все 21 подтверждены `manifest.json`)») — в таблице ровно 20 профилей;
- там же :98 (§5 «Уровни и линии»: Medium описан только как «внешний Claude»);
- там же :102 (§5 «Availability» — замена описана без имени нативной линии);
- там же :59 (§2: «Sol-авторство переключает Light/Medium lane на `astra-reviewer`» — «Medium lane» в тексте есть, а профиля, который её образует, в документе нет).

**Что показывает первоисточник (снапшот `a56997b`):**
- `agents/` содержит **21** профиль; сверка имён таблицы §3 с деревом даёт ровно один пропуск — `code-reviewer` (20 из 21);
- `agents/code-reviewer.md:1–9` — «Sol 6.2 Medium reviewer for the Medium tier when external Opus is unavailable», `model: openai-codex/gpt-6.2-sol`, `thinking: medium`, `locked: [thinking, inherit_context]`;
- `skills/handoff/SKILL.md:51–69` — два Medium-случая: при подтверждённой квоте подписки назначается независимая нативная линия `code-reviewer` или `astra-reviewer`; при прочей недоступности — нативная линия `code-reviewer`; при Sol-авторстве линия — `astra-reviewer`; `extensions/fast-explorer-router.ts:23–25` держит `code-reviewer` в `FIXED_ROLES` (без cross-model резервов).

**Почему это блокирующее, а не косметика.** Must Have №3 постановки требует «описать ролевую топологию: 21 роль», а документ прямо утверждает полноту состава («все 21 подтверждены `manifest.json`») — при этом один профиль не описан нигде, ни в таблице, ни в линиях. Пропущен не рядовой исполнитель, а **каноническая Medium-линия**, то есть часть той самой механики ревью, ради которой этап и делался: §5 описывает Medium как «внешний Claude», что верно только для дефолта и неверно для случаев недоступности (там работает `code-reviewer`). Читатель, открывший §2/§5, видит ссылку на «Medium lane», которой в документе нет. Это внутреннее противоречие и незакрытый пункт постановки; исправление — 2–3 строки.

**Требуемое исправление:**
1. §3, строка «Каноническое ревью»: добавить `code-reviewer` с точной ролью — нативная Medium-линия (Sol 6.2) при недоступности внешнего Claude; при Sol-авторстве линия — `astra-reviewer`; профиль входит в `FIXED_ROLES` (без cross-model резервов).
2. §5 «Уровни и линии» и/или «Availability»: назвать нативную Medium-линию и правило её включения (подтверждённая квота → `code-reviewer`/`astra-reviewer`; прочая недоступность → `code-reviewer`), чтобы «Medium lane» из §2 имела адресата.
3. Синхронно проверить, не нужно ли упоминание в сводке/эпике: строка #42 и строка этапа 1t уже содержат `code-reviewer` в перечне ролей — правки не требуются, если формулировка остаётся.
4. Добавить **новую** запись в Change History задачи/эпика (старые записи не переписывать).

---

## 4. Минорные замечания (N)

### N-1. `manifest.json` — 74 файла, а не 84
**Где:** [отчёт аналитика](../system-analyst/2026-12-21_10-45_orchestration-flow-kit-research.md):31 — «`manifest.json` (pi 1.10.0, 84 файла)».
**Факт:** `manifest.json` = `{"pi":"1.10.0","files":[…]}`; в списке **74** записи; в дереве снапшота 75 файлов, из них сам `manifest.json` исключён тестом (`tests/test_manifest.py:13–14`), то есть инвентарь 74 = 74. Число 84 не подтверждается ни манифестом, ни деревом, ни тестом.
**Требуемое исправление:** «74 файла» (и, если угодно, «74 = инвентарь репозитория, тест `test_manifest.py` зелёный»).

### N-2. «7 skipped — совместимость с `session-metrics`» и «243 проверки зелёные» неточны
**Где:** [comparison](../../../research/framework-comparisons/orchestration-flow-kit-comparison.md):17; [отчёт аналитика](../system-analyst/2026-12-21_10-45_orchestration-flow-kit-research.md):41 и :44; [сводка](../../../research/agent-frameworks-summary.md):62; [задача](../../../../todo/done/TASK-research-orchestration-flow-kit.todo.md):174; [эпик](../../../../todo/EPIC-research-agent-frameworks-comparison.todo.md):260.
**Факт (перезапуск):** `test_review_round.py` — 131 тест, `OK (skipped=7)`. Пропуски распадаются на **6** × `session-metrics plugin not available` (`PluginContract`) и **1** × `real restricted check needs macOS sandbox-exec` (`test_restricted_process_reads_scratch_copies_and_not_the_task_card`). Все сущностные прогоны зелёные, но формулировка «7 skipped — совместимость с внешним плагином `session-metrics`» приписывает плагину все семь, а «243 проверки зелёные» считает skipped тесты зелёными: строго — **236 passed + 7 skipped = 243**.
**Требуемое исправление:** везде писать «131 тест, 7 skipped (6 — нет внешнего плагина `session-metrics`, 1 — macOS-only restricted check)», сумму — «243 проверки: 236 passed, 7 skipped».

### N-3. План реализации не отмечен, хотя отчёт аналитика утверждает обратное
**Где:** [TASK-research-orchestration-flow-kit.todo.md](../../../../todo/done/TASK-research-orchestration-flow-kit.todo.md):93–99 — все семь пунктов плана `- [ ]`; [отчёт аналитика](../system-analyst/2026-12-21_10-45_orchestration-flow-kit-research.md):23 — «Отмечены чекбоксы: Must Have 13, Should Have 4, **план 7**, DoD 7».
**Факт:** Must Have 13/13 ✅, Should Have 4/4 ✅, DoD 7/7 ✅, Won't Have 5/5 не отмечены ✅ — а план 0/7. Правило проекта: «Прогресс фиксируется чекбоксами `[ ]` / `[x]` в плане реализации» ([todo/AGENTS.md](../../../../todo/AGENTS.md):141). Поскольку все семь шагов фактически выполнены, отчёт о процессе описывает состояние, которого нет.
**Требуемое исправление:** отметить план 7/7 (или явно записать, почему план остаётся открытым) и привести формулировку в отчёте аналитика в соответствие; при необходимости — новая запись в Change History.

### N-4. Часть цитат в «» не дословна
**Где и что:**
- [comparison](../../../research/framework-comparisons/orchestration-flow-kit-comparison.md):60 — «**«trusted local, not a sandbox»** — прямо и многократно». Дословно в источниках: «trusted local **tools**, not a sandbox» (`skills/code-reviewer/SKILL.md:14`), «This trusted local mode is not a sandbox» (`agents/code-reviewer.md:19`), «trusted local execution, not a sandbox» (`agents/astra-reviewer.md:21`).
- там же :20 — «пакеты в репозитории отсутствуют («Пакетов из settings.json в репозитории нет»)». Такой фразы в README нет; есть «В репозитории нет учётных данных, сессий, персональных прав и `node_modules`. Настройки не дают доступа к моделям или подпискам» (`README.md:133`) и «Это декларации, а не подтверждение установки или загрузки» (`README.md:223`).
- там же :59 — склейка двух несмежных предложений без многоточия: «…are the same identity. Fresh context does not create independence»; в источнике между ними стоит «Do this before each dispatch or reserve, taking in-flight candidates into account.» (`skills/handoff/SKILL.md:22–24`).
- там же :28 и :147 — русские переводные paraphrase в «» («нет инструмента/доказательства — это не PASS», «если достаточная проверка есть, новый тест не нужен», «тест не заменяет проверку…»); это пересказ, а не цитата (источники: `AGENTS.md:69`, `skills/writing-plans/references/tests.md:10,84`).
**Требуемое исправление:** либо дать дословный оригинал (англ.) с указанием файла/строки, либо пометить «перевод/пересказ» и снять кавычки; в склейке поставить «…».

### N-5. «Валидатора состава конфигурации у нас нет» — переоценка пробела
**Где:** [comparison](../../../research/framework-comparisons/orchestration-flow-kit-comparison.md):185 (§12, строка 7 — «Пробел у нас: Валидатора состава конфигурации нет»); там же :200 (§13, гипотеза 6); [сводка](../../../research/agent-frameworks-summary.md):508.
**Факт:** у нас есть `bin/validate-roles` (front matter, `agent` = имя файла, snake_case Latin, допустимые personality-секции, формат имени, H1) и цель `make validate-roles`, включённая в `make check` (`Makefile`:80–84, 117–120; тест `tests/Integration/Bin/ValidateRolesScriptTest.php`). Пробел уже: **нет сверки инвентаря с индексными документами** и нет валидатора скиллов/конвенций. Формулировка «нет валидатора» читается как «писать с нуля» и завышает объём P3-рекомендации.
**Требуемое исправление:** «структурная валидация ролей есть (`bin/validate-roles` в `make check`); нет валидатора инвентаря (файлы ↔ индексные документы) и валидатора скиллов/конвенций» — синхронно в §12, §13 и рекомендации сводки.

### N-6. Frontmatter профилей описан обобщённо: `inherit_context: false` и `prompt_mode: replace` верны не для всех 21
**Где:** [comparison](../../../research/framework-comparisons/orchestration-flow-kit-comparison.md):67 — «Профили — Markdown с YAML-frontmatter: `model`, `thinking`, `tools`, `prompt_mode: replace`, `inherit_context: false`, `locked`…».
**Факт (подсчёт по `agents/*.md`):** `inherit_context: false` — у **19** профилей, `true` — у `plan-simplicity`, ключа нет у `general-purpose`; `prompt_mode: replace` — у **20**, `append` — у `general-purpose`. То есть исключения есть, и они не случайные (`plan-simplicity` сознательно наследует контекст, `general-purpose` — встроенный профиль с `append`).
**Требуемое исправление:** «у большинства профилей `prompt_mode: replace` и `inherit_context: false`; исключения — `plan-simplicity` (`inherit_context: true`) и `general-purpose` (`prompt_mode: append`, без `inherit_context`)».

---

## 5. Наблюдения (O)

- **O-1. «5 аспектов» и шесть пунктов.** [comparison](../../../research/framework-comparisons/orchestration-flow-kit-comparison.md):46, :86, :179 — «5 аспектов», после чего перечислены 6 пунктов. Источник говорит «five aspects, six if the sixth applies» (`skills/handoff/SKILL.md:93,97–102`), так что счёт верен, но нумерация 1–6 рядом с «5 аспектов» выглядит как ошибка счёта. Стоит написать «пять обязательных аспектов; шестой — условный (change-specific boundary)».
- **O-2. Неточная группировка и словоупотребление в отчёте аналитика.** [Отчёт](../system-analyst/2026-12-21_10-45_orchestration-flow-kit-research.md):31 — `review_round.py` указан внутри «5 расширений `extensions/`», хотя это скрипт скилла `skills/handoff/scripts/`; там же «EN-версия **билинейна**» — вероятно, имелось в виду «двуязычная/параллельная».
- **O-3. Три разных числа для одной команды `php vendor/bin/todo-md validate`.** Постановка ([задача](../../../../todo/done/TASK-research-orchestration-flow-kit.todo.md):121) — «23 file(s), 3 warning(s)» (состояние на 2026-12-18); отчёт аналитика (:88) — «25 file(s), 3 warning(s)» (на 10:45); у меня сейчас — «12 file(s), 0 error(s), 2 warning(s)», потому что часть задач уехала в `done`. Это не ошибка аналитика, но без пометки «на дату/на момент» читатель видит противоречие. Заодно: в :88 сказано «все 3 предупреждения пред-существующие (пустой `assignee` и legacy-`pr` у эпика)» — названы два источника на три предупреждения; третий не назван.
- **O-4. Легенда вердиктов сводки расходится с фактическим употреблением (pre-existing).** [Сводка](../../../research/agent-frameworks-summary.md):73 — легенда `🟡 dependency`, тогда как все строки, включая новую #42, используют 🟡 для «заимствовать паттерны». Строка #42 это не вводит, но при касании таблицы стоило бы поправить легенду отдельной правкой.
- **O-5. «Посимвольно» про manifest-валидатор.** [Сводка](../../../research/agent-frameworks-summary.md):508 — «manifest == инвентарь репозитория, **посимвольно**»; `test_manifest.py` сравнивает **отсортированный список путей** (равенство множеств/списка), а не содержимое файлов. Лучше «совпадение списка путей (sorted, без дублей)».

---

## 6. Фактическая достоверность

### 6.1. Привязка снапшота (независимая сверка)

| Проверка | Результат |
|---|---|
| GitHub API: репозиторий | **17★**, 1 fork, 0 open issues, created **2026-08-05T13:29:08Z**, pushed **2026-12-18T07:51:38Z**, size **778 KB**, GPL-3.0, language **Python** — совпадает с шапкой |
| Описание GitHub | «Portable reference kit … bounded Luna execution, Sol orchestration … browser validation … Adapt it to your Codex host before use» — совпадает с цитатой постановки |
| Коммит `a56997ba892db1483788ad6dd3e8bf2ad82834d5` | дата **2026-12-18T07:51:36Z**, сообщение «Rebuild Orchestration Flow Kit for Pi with Russian and English guides», родитель **`534a2fee4ffc84486c854b2333731653312ddefc`** (2026-09-10T10:46:43Z) |
| Всего коммитов | **15** (`Link: … page=15; rel="last"`) — утверждение «история сжата в один коммит» опровергнуто верно |
| Статистика `a56997b` | **150** файлов, **+19 168 / −13 554**, статусы: 66 added / 76 removed / 8 modified — совпадает |
| Теги и релизы | **0 / 0** — «тегов и релизов нет» верно |
| Дерево до пересборки (`.codex/`) | `agents/`: `luna-worker.toml`, `browser-tester.toml`, `premortem-reviewer.toml`, `code-reviewer.toml`, `docs-reader.toml`, `docs-updater.toml`, `explorer.toml`, `luna-fast-worker.toml`, `simple-code-reviewer.toml` — dual-host-трактовка подтверждена |
| Привязка локального снапшота к `a56997b` | blob-SHA **8/8 совпали** с API: `AGENTS.md` `e40a2877…`, `manifest.json` `ff9e0041…`, `skills/handoff/SKILL.md` `c0290df4…`, `extensions/fast-explorer-router.ts` `7887e29b…`, `tests/test_manifest.py` `ca8916f6…`, `LICENSE` `f288702d…`, `README.md` `ca955eea…`, `agents/plan-reviewer.md` `4d104293…`. **Привязка верна** |

### 6.2. Выборочная сверка утверждений (37 проверок)

| Утверждение | Первоисточник (снапшот) | Результат |
|---|---|---|
| 21 роль / 6 процедур / 5 расширений / 19 npm-пакетов | `agents/` = 21, `skills/` = 6, `extensions/` = 5, `settings.json.packages` = 19 | ✅ |
| `manifest.json` = инвентарь, тест зелёный | 74 записи = 74 файла инвентаря; `test_manifest.py` OK | ✅ (кроме «84» — N-1) |
| Слоган «Одна модель пишет код, другая тесты, третья проверяет» | `README.md:9` | ✅ дословно |
| `AGENTS.md` 85 строк, README 251 строка | `wc -l` | ✅ |
| `review_round.py` 1464 строки, подкоманды `freeze/scaffold/packet/verify/record/stats` | `wc -l` = 1464; `sub.add_parser` для всех шести | ✅ |
| `fast-explorer-router.ts` 345 строк, 29 тестов | 345; `node --test` = 29/29 | ✅ |
| `curated-skills.ts` 11 строк, блокирует `skill_manage create` | 11 строк, `{ block: true }` | ✅ |
| Лимит 4 раунда, далее `--owner-continue` | `MAX_AUTO_ROUNDS = 4`, `freeze` отказывает на 5+ | ✅ |
| Контракт результата `accepted/needs_changes/incomplete`, JSON `{status, findings, evidence, residual_risks}` | `STATUSES`, `SKILL.md:235` | ✅ |
| Prepass: 5 аспектов + simplicity + условный architecture; read-only; ≤3 наблюдений; без вердикта | `handoff:93–114`, `agents/code-reviewer-prepass.md` | ✅ (см. O-1) |
| Plan-gate: `ready/revise/incomplete`, ≤2 автоматических проходов | `plan-review.md:30–49` | ✅ |
| Scout-цепочка Ember → MiniMax → Terra | `scoutLines`, `EMBER/MINIMAX/TERRA`, `line(CC/GO/CODEX)` | ✅ |
| Четыре вида квоты + обычный 429 не переключает | `quotaFor`: `weekly-plan`, `codex-plan`, `go-plan`, `insufficient_quota`; 429 без полного сигнала не даёт quota | ✅ |
| Cooldown-файл 0600 / `O_NOFOLLOW` / `nlink == 1` / 15 мин | `openSync(..., O_NOFOLLOW, 0o600)`, `file.nlink !== 1`, `UNKNOWN_RESET_MS = 15*60_000` | ✅ |
| `Pi quota exclusions:` первой строкой; `ctx.abort()`; `agent_settled`; запись `subscription-quota-route` | regex, `ctx.abort()`, `pi.on("agent_settled")`, `appendEntry` | ✅ |
| `FIXED_ROLES` без cross-model резервов (`astra-reviewer`, `code-reviewer`, `simple-code-reviewer`) | `FIXED_ROLES` | ✅ |
| Независимость по физической модели, aliases = одна идентичность | `handoff:20–24` | ✅ (цитата склеена — N-4) |
| «GLM-идентичность не канонический ревьюер»; Sol-авторство → `astra-reviewer` | `handoff:63–69` | ✅ |
| «Запрет в профиле — это инструкция для роли, а не техническая изоляция» | `AGENTS.md:54` | ✅ дословно |
| «trusted local, not a sandbox» | «trusted local **tools**, not a sandbox» и др. | ❌ N-4 |
| «one line can remove a permission check» | `handoff:16` | ✅ дословно |
| «a candidate never approves itself» | `handoff:132` | ✅ дословно |
| «capacity is a limit, not a fanout target» | `subagent-runtime.md:8–9` | ✅ (регистр) |
| «out-of-scope write is a hard failure» | `writing-plans/SKILL.md:228` | ✅ дословно |
| Fast-режим: «по фасту», «быстро», «сам», `$fast`; не переносится; не расширяет разрешения | `AGENTS.md:11–14` | ✅ |
| Карточка `~/.pi/task-storage/<date-slug-uuid8>/task.md` (0700), «Решения владельца», `План:`/`Scope +`/`Уровень ревью` | `AGENTS.md:43–44`, `task-card.md:16` | ✅ |
| `subagents.json` maxConcurrent 20, retention 120 мин | файл | ✅ |
| 2–3 параллельных автора, один писатель на файл | `writing-plans/SKILL.md:232–234` | ✅ |
| «если достаточная проверка есть, новый тест не нужен» | `tests.md:10` (англ.) | ⚠️ перевод в кавычках — N-4 |
| Роль `code-reviewer` (нативная Medium-линия) | `agents/code-reviewer.md:1–9` | ❌ R-1 |
| Frontmatter: `inherit_context: false`, `prompt_mode: replace` у всех | 19 false / 1 true / 1 нет; 20 replace / 1 append | ❌ N-6 |
| «Пакетов из settings.json в репозитории нет» | `README.md:133,223` — иная формулировка | ❌ N-4 |
| Luna/Sol как имена моделей (`gpt-6-luna`, `gpt-6.2-sol`) | `fast-explorer-router.ts:18`, `test_quota_router.mjs:152`, `agent models` | ✅ |
| Роль `browser-tester` в снапшоте отсутствует | `agents/` — нет | ✅ |
| Наш процесс: 10 ролей, «Подбор исполнителя», RACI, `audit.jsonl`, `fix_iterations` | `docs/agents/roles/team/` = 10; таблица в роли Тимлида; `docs/guide/observability.md`; `FixIterationGroupVo` | ✅ |
| «Валидатора состава конфигурации нет» | `bin/validate-roles` + `make validate-roles` в `make check` | ❌ N-5 |
| 7 skipped — все `session-metrics` | 6 `session-metrics`, 1 macOS `sandbox-exec` | ❌ N-2 |

### 6.3. Перезапуск локальных проверок комплекта

| Проверка | Результат (мой прогон) | Совпадает с отчётом |
|---|---|---|
| `python3 -B tests/test_manifest.py` | 1 тест OK | ✅ |
| `python3 -B skills/handoff/scripts/test_policy_structure.py` | 12 тестов OK | ✅ |
| `python3 -B skills/claude-review/scripts/test_run_claude_review.py` | 53 теста OK | ✅ |
| `node --test skills/writing-plans/jev-advice.test.mjs` | 17 pass | ✅ |
| `HOME=<tmp> python3 -B skills/handoff/scripts/test_review_round.py` | 131 тест, `OK (skipped=7)` (6 session-metrics + 1 macOS) | ✅ по числу, ❌ по атрибуции (N-2) |
| `PI_INSTALL_ROOT=<flat> node --test skills/handoff/scripts/test_quota_router.mjs` | **29/29 pass** против реального Pi SDK **1.10.0** на `fauxProvider` | ✅ |
| Итого | **243** (236 passed + 7 skipped) | ✅ |

Плоский `PI_INSTALL_ROOT` собран во `/tmp/ofk-install-root` из глобальной установки `@earendil-works/pi-coding-agent@1.10.0`; в репозиторий ничего не ставилось. Работа маршрутизатора с реальными подписками не проверялась и не заявлена — граница корректна.

---

## 7. Арифметика счётчиков и трендов

| Проверка | Ожидание | Факт | Итог |
|---|---|---|---|
| Строк сводной таблицы | 42 | 42 (1…42 без пропусков) | ✅ |
| «42 / 42» в активных местах | строка 17, Executive Summary (79), преамбула трендов (518) | 42 / 42 во всех трёх | ✅ |
| Устаревшие «41/41», «из 41», «40/40» | только исторические записи Change History | 0 вхождений «41» вне `afactory`/истории | ✅ |
| Agent loop | 20 из 42 | 20 названных проектов | ✅ |
| SKILL.md | 32 из 42 | нумерованный список 1…32 | ✅ |
| MCP | 22 из 42 | 22 проекта в списке | ✅ |
| Compression | 15 из 42 | 15 | ✅ |
| Security | 9 (без знаменателя в тексте) | «**9 проектов**», OFK — не-числитель | ✅ |
| Sub-agents | 29 из 42 | «Воспроизводимый список 29» — 29 записей, OFK №29 | ✅ |
| Error classification | 8 | «**8 проектов**», OFK — не-числитель (прецедент Agno) | ✅ |
| Уровни абстракции | 21 на 42 проекта | 21 строка, сумма проектов 42, OFK — 21-й | ✅ |
| Языковая таблица | Python + OFK | добавлен с пометкой о primary artifact | ✅ |
| Рекомендации OFK | 7 (как §14 comparison) | 7 пунктов в сводке | ✅ |
| Строка #42, ссылка на отчёт | есть и валидна | есть | ✅ |

---

## 8. Инструментальные проверки и гигиена

| Проверка | Результат |
|---|---|
| `php vendor/bin/todo-md validate` | 12 файлов, **0 error(s), 2 warning(s)** — оба у эпика и пред-существующие (`assignee` пуст при `in_progress`; `pr` не URL); задача валидна |
| `make validate-todo` | 7 файлов, 0 error(s), 2 warning(s) (те же) |
| `make md-links` | 618 markdown-файлов (включая настоящий отчёт), все внутренние ссылки валидны |
| Секреты (`ghs_`/`ghp_`/PAT/PEM/`sk-…`/URL с кредами) | не найдено; значение `CODEX_HTTP_PROXY` не выводилось и в файлы не попало |
| Гомоглифы (кириллица + латиница в одном слове) | 0 в пяти файлах |
| CR / NUL / zero-width | 0 / 0 / 0 |
| Trailing whitespace | только пустые поля front matter задачи (норма todo-md) |
| Таблицы comparison | 6 таблиц, у каждой постоянное число колонок — рендер не сломан |
| Front matter задачи | `status: review`, `branch`, `assignee`, `started` заполнены; `reviewer`/`approver` пусты — ожидаемо на этой стадии |
| Чекбоксы | Must Have 13/13, Should Have 4/4, DoD 7/7, **Won't Have 5/5 не отмечены**; план 0/7 — N-3 |
| Change History | по записи в задаче и эпике, формат даты сходится, старые записи не переписаны |
| PHPUnit / Psalm | не запускались — изменения только в документации (исключение 1 AGENTS.md) |
| Git | коммитов и push нет; рабочее дерево — те же 5 файлов, что переданы на ревью |

---

## 9. Соответствие постановке, методологии и формату

- **Must Have:** 13/13 отмечены; фактически выполнены, кроме полноты ролевой топологии (R-1).
- **Should Have:** 4/4 — переносимые паттерны с приоритетами (§12, §14), применимость маршрутизатора (§7), prepass для нашего цикла (§4), пробелы как unknown (§0, §13).
- **Won't Have:** не отмечены — корректно; аудит npm/безопасности не проводился и заявлен как граница; backlog-задачи не создавались.
- **Проверка гипотез:** 7/7 разобраны явно, 3 — с уточнениями, 2 — с подтверждением пробела у нас; доказательства по каждой (§13). Выборочно сверил гипотезы 1, 3, 4, 6, 7 — подтверждаются источниками.
- **Противоречие «GitHub description vs README»** разрешено по дереву родителя (`534a2fee`: `.codex/` + `.pi/` overlay) и текущему составу; Luna/Sol — актуальные имена моделей Codex-провайдера (`gpt-6-luna` в роутере, `gpt-6.2-sol` в профилях). ✅
- **«Один коммит»** опровергнут по API (15 коммитов, родитель `534a2fee`). ✅
- **Артефакты vs декларации:** README-заявления (21/6/5/19, маршрут, история scout) сверены с конфигами/деревом/тестами; npm-пакеты названы декларациями; тесты маршрутизатора — на подставных ответах, реальные квоты не заявлены. ✅
- **Формат comparison-отчёта:** шапка (проект/дата/язык/лицензия/snapshot/GitHub metadata), §0 ограничений, архитектура (mermaid), ролевая топология, механики, единая матрица (§10), аналоги (#28/#29/#31/#38/#41), маппинг с вердиктами (§12), гипотезы (§13), рекомендации (§14), итоговый вердикт и источники (§15) — соответствует треку. ✅
- **Эпик:** строка этапа 1t обновлена, чекбокс стадии не отмечен, Change History +1 — как требовалось. ✅
- **Отклонения постановки** («один коммит», 12★→17★) задокументированы в §0, Change History задачи и эпика, формулировки постановки не переписаны. ✅

---

## 10. Допущения и ограничения ревью

- Снапшот `/tmp/orchestration-flow-kit` — тот же, на который опирался аналитик; в каталоге нет `.git`, поэтому привязка сделана по blob-SHA восьми файлов через GitHub API (все совпали). Полное содержимое 74 файлов не перечитывалось — точечно проверены ключевые.
- Доступ к сети шёл через `CODEX_HTTP_PROXY` из `.env.local`; значение не печаталось и не записывалось.
- Для `test_quota_router.mjs` собран плоский `PI_INSTALL_ROOT` из глобальной установки Pi 1.10.0 во `/tmp` — это особенность окружения (в репозитории `node_modules` нет), не дефект комплекта.
- Маршрутизатор не запускался с реальными подписками/квотами; выводы о поведении — по коду и тестам на `fauxProvider`, как и заявлено в отчёте.
- Числа `todo-md validate` у аналитика (25 файлов / 3 warning) не воспроизводимы сейчас: состав `todo/` изменился после его прогона (сейчас 12 файлов / 2 warning). Оценено как O-3, не как дефект.
- Ревью документационное: код, конфигурация, статус задачи и front matter не менялись.

---

## 11. Требуемые действия перед приёмкой

1. **R-1** — добавить `code-reviewer` в §3 и §5 comparison-отчёта (нативная Medium-линия, правило включения, `FIXED_ROLES`); проверить, что «Medium lane» из §2 имеет адресата; новая запись в Change History.
2. **N-1** — «84 файла» → «74 файла» в отчёте аналитика.
3. **N-2** — везде уточнить skipped: «6 — `session-metrics`, 1 — macOS restricted check»; сумму писать «236 passed + 7 skipped = 243».
4. **N-3** — отметить план 7/7 в задаче (или оформить причину) и привести в соответствие утверждение отчёта аналитика.
5. **N-4** — привести цитаты в «» к дословному виду (или пометить перевод/пересказ), поставить «…» в склейке.
6. **N-5** — переформулировать пробел с валидатором: структурная валидация ролей есть, нет инвентарной сверки и валидатора скиллов/конвенций.
7. **N-6** — уточнить frontmatter-обобщение с исключениями (`plan-simplicity`, `general-purpose`).
8. **O-1…O-5** — на усмотрение тимлида; O-1 и O-3 желательно закрыть вместе с N-правками.
9. После правок — повторно `php vendor/bin/todo-md validate`, `make validate-todo`, `make md-links`; новые записи в Change History добавлять, старые не переписывать.

---

## 📚 Источники

**Первоисточники orchestration-flow-kit (снапшот `a56997ba89…`, привязка подтверждена):**

- [GitHub API: репозиторий](https://api.github.com/repos/Kacep91/orchestration-flow-kit), [коммит `a56997b`](https://api.github.com/repos/Kacep91/orchestration-flow-kit/commits/a56997ba892db1483788ad6dd3e8bf2ad82834d5), [родитель `534a2fee`](https://api.github.com/repos/Kacep91/orchestration-flow-kit/commits/534a2fee4ffc84486c854b2333731653312ddefc), [коммиты](https://api.github.com/repos/Kacep91/orchestration-flow-kit/commits), [теги](https://api.github.com/repos/Kacep91/orchestration-flow-kit/tags), [релизы](https://api.github.com/repos/Kacep91/orchestration-flow-kit/releases)
- [README.md](https://github.com/Kacep91/orchestration-flow-kit/blob/main/README.md), [AGENTS.md](https://github.com/Kacep91/orchestration-flow-kit/blob/main/AGENTS.md), [manifest.json](https://github.com/Kacep91/orchestration-flow-kit/blob/main/manifest.json), [settings.json](https://github.com/Kacep91/orchestration-flow-kit/blob/main/settings.json), [subagents.json](https://github.com/Kacep91/orchestration-flow-kit/blob/main/subagents.json)
- [agents/code-reviewer.md](https://github.com/Kacep91/orchestration-flow-kit/blob/main/agents/code-reviewer.md), [agents/plan-reviewer.md](https://github.com/Kacep91/orchestration-flow-kit/blob/main/agents/plan-reviewer.md), [agents/astra-reviewer.md](https://github.com/Kacep91/orchestration-flow-kit/blob/main/agents/astra-reviewer.md), [skills/handoff/SKILL.md](https://github.com/Kacep91/orchestration-flow-kit/blob/main/skills/handoff/SKILL.md), [skills/code-reviewer/SKILL.md](https://github.com/Kacep91/orchestration-flow-kit/blob/main/skills/code-reviewer/SKILL.md), [skills/writing-plans/references/plan-review.md](https://github.com/Kacep91/orchestration-flow-kit/blob/main/skills/writing-plans/references/plan-review.md), [skills/writing-plans/references/subagent-runtime.md](https://github.com/Kacep91/orchestration-flow-kit/blob/main/skills/writing-plans/references/subagent-runtime.md), [skills/writing-plans/references/tests.md](https://github.com/Kacep91/orchestration-flow-kit/blob/main/skills/writing-plans/references/tests.md)
- [extensions/fast-explorer-router.ts](https://github.com/Kacep91/orchestration-flow-kit/blob/main/extensions/fast-explorer-router.ts), [extensions/curated-skills.ts](https://github.com/Kacep91/orchestration-flow-kit/blob/main/extensions/curated-skills.ts), [skills/handoff/scripts/review_round.py](https://github.com/Kacep91/orchestration-flow-kit/blob/main/skills/handoff/scripts/review_round.py), [skills/handoff/scripts/test_quota_router.mjs](https://github.com/Kacep91/orchestration-flow-kit/blob/main/skills/handoff/scripts/test_quota_router.mjs), [tests/test_manifest.py](https://github.com/Kacep91/orchestration-flow-kit/blob/main/tests/test_manifest.py)

**Внутренние:**

- [Функциональное ревью](../../../guide/review-functional.md) — правила отклонений
- [todo/AGENTS.md](../../../../todo/AGENTS.md) — регламент задач и чекбоксов плана
- [orchestration-flow-kit-comparison.md](../../../research/framework-comparisons/orchestration-flow-kit-comparison.md), [agent-frameworks-summary.md](../../../research/agent-frameworks-summary.md)
- [Отчёт аналитика](../system-analyst/2026-12-21_10-45_orchestration-flow-kit-research.md)
- [TASK-research-orchestration-flow-kit.todo.md](../../../../todo/done/TASK-research-orchestration-flow-kit.todo.md), [EPIC-research-agent-frameworks-comparison.todo.md](../../../../todo/EPIC-research-agent-frameworks-comparison.todo.md)
- Предшествующее ревью трека: [2026-12-21_10-07_afactory-research-review.md](2026-12-21_10-07_afactory-research-review.md)

---

## 12. Верификация исправлений (проход 2, 2026-12-21, окно 11:05–11:35 UTC)

**Объект:** незакоммиченное рабочее дерево ветки `task/research-agent-frameworks-batch` после fix-прохода аналитика (по [fix-отчёту](../system-analyst/2026-12-21_11-15_orchestration-flow-kit-review-fixes.md), окно 11:09–11:15 UTC). HEAD не менялся — `5d65c025`; коммитов и push нет. Фактические mtime (местное +07 → UTC): comparison 11:12:07, задача 11:13:17, эпик 11:13:31, fix-отчёт 11:14:21, отчёт аналитика 11:14:46, сводка 11:14:50. Настоящий ревью-отчёт fix-проходом не тронут (mtime 11:06:19, до старта правок).

### 12.1. Вердикт прохода

**APPROVE.** Блокирующее замечание R-1 закрыто, минорные N-1…N-6 закрыты, наблюдения O-1…O-5 закрыты. Новых блокирующих и новых минорных замечаний нет; четыре наблюдения этого прохода (§12.8) действий не требуют. Регрессий, рассинхронов счётчиков, переписанной истории, изменённого front matter и сломанных чужих артефактов не найдено.

### 12.2. Закрытие R-1 (блокирующее)

| Требование R-1 | Факт в дереве | Сверка с первоисточником (`a56997b`) | Итог |
|---|---|---|---|
| §3: добавить `code-reviewer` с точной ролью | [comparison](../../../research/framework-comparisons/orchestration-flow-kit-comparison.md):76 — `code-reviewer` (нативная Medium-линия: Sol 6.2, `openai-codex/gpt-6.2-sol`, `thinking: medium`; при недоступности внешнего Claude; при Sol-авторстве — `astra-reviewer`; входит в `FIXED_ROLES` без cross-model резервов) | `agents/code-reviewer.md:1–9` (description «Sol 6.2 Medium reviewer… when external Opus is unavailable», model, thinking, `locked: [thinking, inherit_context]`); `extensions/fast-explorer-router.ts:23–25` — `FIXED_ROLES` = `astra-reviewer`, `code-reviewer`, `simple-code-reviewer` | ✅ |
| Полнота состава 21/21 в §3 | перебор имён таблицы §3 против дерева `agents/` — совпадение множеств 21/21, пропусков и лишних нет | `agents/*.md` = 21 | ✅ |
| §5 «Уровни и линии»: назвать нативную Medium-линию | :98 — Medium по умолчанию внешний Claude, «нативная Medium-линия — `code-reviewer` (Sol 6.2, `openai-codex/gpt-6.2-sol`)» | `handoff`: Medium = одна линия внешнего Claude; нативная — `code-reviewer` | ✅ |
| §5 «Availability»: правило включения | :102 — подтверждённая квота подписки («голый 429 — не подтверждение») → независимая нативная линия `code-reviewer`/`astra-reviewer`; прочая недоступность → `code-reviewer`; Sol-авторство → `astra-reviewer`; независимой линии нет → `incomplete` | `skills/handoff/SKILL.md:51–61` (два Medium-случая, включая строку 61 «record `incomplete`») | ✅ (ссылка `:51–60` — на строку короче, см. N-8) |
| «Medium lane» из §2 имеет адресата | :59 (независимость, Sol-авторство → `astra-reviewer`) + :76/:98/:102 (нативная линия `code-reviewer`) | `handoff:69–83` (правило смены линии) | ✅ |
| Синхронизация сводки/эпика | сводка #42 — явные имена линий (`simple-code-reviewer`/`code-reviewer`/`astra-reviewer` + внешний Claude); строка этапа 1t эпика уже содержала `code-reviewer` — не сломана | — | ✅ |
| Новая запись Change History | задача :175, эпик :261 (обе — `11:12:56 UTC (1797851576)`, epoch сверен) | — | ✅ |

### 12.3. Закрытие N-1…N-6

| # | Требование | Факт | Итог |
|---|---|---|---|
| N-1 | «84 файла» → «74» | [отчёт аналитика](../system-analyst/2026-12-21_10-45_orchestration-flow-kit-research.md):31 — «`manifest.json` (pi 1.10.0, 74 файла инвентаря; `test_manifest.py` зелёный)». Независимо: `{"pi":"1.10.0","files":[…]}` → **74** записи; в дереве 75 файлов, минус сам манифест = 74 | ✅ |
| N-2 | Атрибуция skipped и сумма | comparison:17, отчёт аналитика :41 и :44, сводка #42 — «131 тест, `skipped=7`: 6 — отсутствие внешнего плагина `session-metrics`, 1 — macOS-only restricted check `sandbox-exec`»; сумма «243: 236 passed + 7 skipped». Независимо по коду: `test_review_round.py:474` — `@unittest.skipUnless(… "session-metrics plugin not available")` над классом `PluginContract`, в котором ровно **6** `def test_`; `:2073–2074` — `skipTest("real restricted check needs macOS sandbox-exec")`. Формулировки «7 skipped — совместимость с `session-metrics`» и «243 проверки зелёные» в активном тексте отсутствуют | ✅ |
| N-3 | План 7/7 | задача §4 — 7/7 `[x]` (подсчёт); в отчёте аналитика :23 добавлена пометка «план 7 (отмечен 7/7 при доработке по ревью… — N-3)»; зафиксировано записью Change History | ✅ |
| N-4 | Дословность цитат | три «sandbox»-цитаты дословны: `skills/code-reviewer/SKILL.md:14` («Your tools are trusted local tools, not a sandbox»), `agents/code-reviewer.md:19` («This trusted local mode is not a sandbox»), `agents/astra-reviewer.md:21` («This is trusted local execution, not a sandbox»); фиктивная цитата про пакеты заменена дословными `README.md:133` и `:223`; в склейке независимости стоит «…» с указанием пропущенного предложения; пересказ `AGENTS.md:69` помечен как пересказ; `AGENTS.md:62` и `README.md:11/:122` — дословно | ✅ (ссылка `:21–23` вместо `:22–24`, см. N-8) |
| N-5 | Пробел с валидатором | синхронно в четырёх местах: comparison §12.7 (:185) — «Структурная валидация ролей есть (`bin/validate-roles` в `make check`); нет валидатора инвентаря (файлы ↔ индексные документы) и валидатора скиллов/конвенций»; §13.6 (:200) — то же с `make validate-roles`; §14.5 (:211) — «дополняем её, а не пишем с нуля»; сводка :508 — та же формулировка | ✅ |
| N-6 | Frontmatter-исключения | comparison:67 — «у большинства `prompt_mode: replace` и `inherit_context: false` (20 из 21 / 19 из 21); исключения — `plan-simplicity` (`inherit_context: true`) и `general-purpose` (`prompt_mode: append`, без `inherit_context`)». Независимо: 21 профиль, `inherit_context: true` — только `plan-simplicity`, ключа нет — только `general-purpose`, `prompt_mode: append` — только `general-purpose` | ✅ |

### 12.4. Закрытие O-1…O-5

| # | Требование | Факт | Итог |
|---|---|---|---|
| O-1 | «5 аспектов» + шесть пунктов | comparison §2 mermaid «5 аспектов + условный 6-й», §4 «5 обязательных аспектов; шестой — условный» с дословным «five aspects, six if the sixth applies», §12.1; сводка #42, :506, :854 — «5 обязательных аспектов + условный шестой» | ✅ |
| O-2 | Группировка и «билинейна» | отчёт аналитика :31 — `review_round.py` выведен в «скрипты скиллов `skills/handoff/scripts/`»; формулировка заменена на «`README.md` (251 строка, русская) + `README.en.md` (двуязычная пара ru/en)». Вхождение «билинейн» осталось только в тексте моего ревью (цитата дефекта) | ✅ |
| O-3 | Датировка чисел `todo-md validate` | отчёт аналитика :88 — «25 file(s) … состояние на момент прогона (2026-12-21 10:45 UTC)», дрейф состава `todo/` объяснён, неполная атрибуция трёх warning'ов заменена нейтральной | ✅ |
| O-4 | Легенда вердиктов | сводка :73 — `🟡 заимствовать паттерны`, `🔴 не подходит / не dependency`, `🟢 optional manual runtime/environment`, `✅ уже есть` (резерв) + пояснение `✅` в колонке «Отчёт». Проверено скриптом по всем 42 строкам: 27 — только 🟡, 12 — 🔴+🟡, 3 — 🔴+🟡+🟢 (`optional manual runtime/environment`), 0 строк с ✅ в колонке «Вердикт», ✅ в колонке «Отчёт» — 42/42 | ✅ |
| O-5 | «Посимвольно» | сводка :508 — «manifest == инвентарь — совпадение списка путей, sorted, без дублей»; comparison §13.6 — та же семантика (`test_manifest.py` сравнивает сортированный список) | ✅ |

### 12.5. Регрессии, счётчики, формулировки

| Проверка | Ожидание | Факт | Итог |
|---|---|---|---|
| Строки сводной таблицы | 42, нумерация без пропусков | 42; номера 1…42 подряд | ✅ |
| «42 / 42» в активных местах | :17, Executive Summary :79, преамбула трендов :518 | 42 / 42 во всех трёх | ✅ |
| Устаревшие «41/41», «из 41», «40/40» | только исторические записи Change History | 2 вхождения — записи :904 (paseo) и :905 (afactory) | ✅ |
| Agent loop | 20 из 42 | 20 номеров в перечне числителя | ✅ |
| SKILL.md | 32 из 42 | нумерованный список 1…32 | ✅ |
| MCP | 22 из 42 | 22 имени в списке | ✅ |
| Compression | 15 из 42 | 15 имён | ✅ |
| Security | 9 | «**9 проектов**», OFK — не-числитель | ✅ |
| Sub-agents | 29 из 42 | «Воспроизводимый список 29» — 29 пунктов, OFK №29 | ✅ |
| Error classification | 8 | «**8 проектов**», OFK — не-числитель | ✅ |
| Уровни абстракции | 21 | 21 строка таблицы | ✅ |
| Таблицы comparison | 6, постоянное число колонок | 6 таблиц, ширины 4/5/4/7/5/3 — в каждой строке совпадают | ✅ |
| Единственный «сбойный» ряд в сводке | — | экранированный `\|` в P2-таблице (:111) — пред-существующий, вне diff | ✅ (не дефект) |
| Сумма проверок в активном тексте | «236 passed + 7 skipped» | нет ни «243 зелёные», ни «все 7 — session-metrics» | ✅ |

### 12.6. Change History, front matter, чекбоксы, чужие файлы

| Проверка | Факт | Итог |
|---|---|---|
| Старые записи Change History не переписаны | hunks истории — чистые добавления: задача `@@ -171,3 +171,5 @@`, эпик `@@ -257,3 +257,5 @@`, сводка `@@ -890,0 +909,2 @@`; удалений в историческом регионе **0** (все `-`-строки diff'а — пред-fix содержимое и строка легенды) | ✅ |
| Новые записи | задача :175, эпик :261, сводка :910 — со ссылками на мой отчёт и fix-отчёт; формат даты и epoch сходятся (`1797851576` = 2026-12-21 11:12:56 UTC) | ✅ |
| Front matter задачи не изменён fix-проходом | `status: review`, `started: 2026-12-21 10:28:19 UTC (1797848899)`, `assignee: Аналитик Шерлок (pi@glm-5.3-flash~high)`, `branch: task/research-agent-frameworks-batch`, `reviewer`/`approver` пусты — ровно то состояние, что зафиксировано в §8 | ✅ |
| Чекбокс стадии 1t в эпике | :177 — `- [ ]`, не отмечен; front matter эпика fix-проход не трогал | ✅ |
| Чекбоксы задачи | Must Have 13/13, Should Have 4/4, **Won't Have 5/5 не отмечены**, DoD 7/7, план 7/7 | ✅ |
| Закоммиченные afactory-артефакты и чужие файлы | `git status` — ровно 3 `M` (сводка, задача, эпик) и 4 untracked (comparison, отчёт 10:45, fix-отчёт, этот отчёт); `afactory-comparison.md`, `todo/done/*`, отчёты dsh/fx — без изменений; `make md-links` проходит по 619 файлам | ✅ |

### 12.7. Инструментальные проверки и гигиена

| Проверка | Результат |
|---|---|
| `php vendor/bin/todo-md validate` | 12 файлов, **0 error(s), 2 warning(s)** — оба у эпика (`assignee` пуст при `in_progress`, `pr` не URL), пред-существующие; front matter эпика не менялся |
| `make validate-todo` | 7 файлов, 0 error(s), те же 2 warning'а |
| `make md-links` | 619 markdown-файлов — «All internal links valid» |
| Сверка с первоисточником `a56997b` | 21 профиль / 6 `SKILL.md` / 5 расширений / 19 npm-пакетов; `manifest.json` = 74; `review_round.py` = 1464 строки; `fast-explorer-router.ts` = 345 строк; `FIXED_ROLES` содержит `code-reviewer`; цитаты `AGENTS.md:54/62/69`, `README.md:11/122/133/223`, `handoff:22–24`, `code-reviewer/SKILL.md:14`, `agents/{code,astra}-reviewer.md:19/21` — дословно |
| Секреты (`ghs_`/`ghp_`/PEM/`sk-…`/URL с креденшелами) | не найдено; `CODEX_HTTP_PROXY` — только именем |
| Гомоглифы (кириллица + латиница в одном токене) | 0 в шести файлах |
| CR / NUL / zero-width / BOM | 0 / 0 / 0 |
| Trailing whitespace | comparison — 0; сводка — 2 строки (:443, :679), обе вне hunks (пред-существующие); задача — только пустые поля front matter (норма todo-md) |
| PHPUnit / Psalm | не запускались — изменения строго в `docs/` и `todo/` (исключение 1 AGENTS.md) |
| Git | HEAD `5d65c025` без изменений; коммитов/push нет; статус задачи не переписывался |

### 12.8. Наблюдения второго прохода (не блокируют, действий не требуют)

- **N-7. Эпик сохранил сжатую формулировку пробела.** Строка этапа 1t ([эпик](../../../../todo/EPIC-research-agent-frameworks-comparison.todo.md):177) по-прежнему говорит «валидатора состава конфигурации нет», тогда как N-5 признал такую формулировку переоценкой пробела. Формально не ложно (инвентарного валидатора действительно нет), но акцент расходится с исправленным §13.6 comparison. Рекомендация на будущее касание строки (приёмка): «структурная валидация ролей есть; нет валидатора инвентаря и скиллов/конвенций». Блокирующим не считаю: авторитетные артефакты исправлены, эпик — сводка.
- **N-8. Ссылки на строки `handoff` сдвинуты на одну.** [comparison](../../../research/framework-comparisons/orchestration-flow-kit-comparison.md):59 цитирует `skills/handoff/SKILL.md:21–23`, но последняя цитируемая фраза «Fresh context does not create independence» стоит на строке 24 (точный диапазон — 22–24); :102 цитирует `:51–60`, тогда как правило заканчивается строкой 61 («record `incomplete`»). Смысл и дословность не затронуты.
- **O-6. Дрейф номеров строк в fix-отчёте больше заявленного «±1».** §3 «Каноническое ревью» указан как :82 (фактически :76), §14.5 — как :219 (фактически :211). Fix-отчёт не является артефактом задачи; правка не требуется.
- **O-7. Исторические записи хранят прежнюю атрибуцию skipped.** Задача :174, эпик :260, сводка :909 сохраняют «7 skipped — совместимость с `session-metrics`». Это соответствует требованию «старые записи не переписывать»; в задаче (:175) прямо сказано, что это история, в эпике и сводке такой пометки нет — связь читается по времени и по новой записи.

### 12.9. Допущения и ограничения прохода

- Снапшот `/tmp/orchestration-flow-kit` — тот же, что в §6; привязка к `a56997b` подтверждена ранее по blob-SHA и повторно по API не проверялась (сеть в этом проходе не использовалась).
- Полный перезапуск шести наборов тестов комплекта не повторялся: атрибуция skipped проверена по коду (`test_review_round.py:474`, :2073–2074, шесть `def test_` в `PluginContract`) и согласуется с прогоном §6.3. Сумма 236 + 7 = 243 арифметически сходится.
- Проверялись затронутые точки и их окружение, а не полная перечитка 244 строк comparison и 910 строк сводки; счётчики и таблицы перепроверены скриптом.
- Ревью документационное: правок реализации, коммитов, push и изменения статуса нет; единственное изменение в дереве от этого прохода — настоящий раздел.

### 12.10. Заключение

Исправления соответствуют замечаниям: `code-reviewer` добавлен в §3 и §5, «Medium lane» из §2 получила адресата и правило включения (21/21 профилей в таблице — сверено множествами); manifest 74, атрибуция skipped (6 + 1) и сумма 236 + 7 = 243 выправлены в активных местах, план отмечен 7/7, цитаты приведены к дословным или помечены пересказом, пробел с валидатором переформулирован в четырёх местах, frontmatter-исключения названы; O-1…O-5 закрыты, легенда вердиктов теперь совпадает с употреблением во всех 42 строках. История не переписана, front matter задачи и Won't Have не тронуты, закоммиченные afactory-артефакты целы, проверки (`todo-md validate`, `make validate-todo`, `make md-links`) зелёные.

**Вердикт: APPROVE.** Блокирующих и минорных замечаний не осталось; открытые пункты — только организационные (отметка чекбокса стадии 1t, перевод задачи в `done`, приёмка) и необязательные косметические правки N-7/N-8 при следующем касании файлов.
