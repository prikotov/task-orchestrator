# Ревью: исследование fx (Vercel Labs) как сабагента — ветка `task/research-coding-agents-batch`

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend_puaro)
**Дата:** 2026-12-21, окно проверки 08:10–08:25 UTC (15:10–15:25 +07)
**Объект:** незакоммиченное рабочее дерево ветки `task/research-coding-agents-batch` (HEAD `071393fa`, коммитов и PR нет). Состав набора:
- новый [comparison-отчёт fx](../../../research/coding-agents/fx-comparison.md) (427 строк, untracked);
- правка [сводной таблицы](../../../research/coding-agents-summary.md) (+41/−26): строка fx #4, перенумерация 5–25, новые строки в таблицах К1–К10, приложение, счётчики «21 из 25»/«4 из 25», примечание tie-break;
- правка [файла задачи](../../../../todo/done/TASK-research-fx-coding-agent.todo.md) (+26/−25): metadata (`started`/`assignee`/`branch`/`status`), чекбоксы Must/Should/Plan/DoD, запись в Change History;
- правка [эпика](../../../../todo/EPIC-research-coding-agents-comparison.todo.md) (+2/−1): чекбокс этапа 1n, строка Change History;
- два новых отчёта аналитика: [отчёт о ресёрче](../system-analyst/2026-12-21_15-05_fx-coding-agent-research.md) (67 строк) и [self-review](../system-analyst/2026-12-21_15-11_fx-coding-agent-self-review.md) (61 строка), оба untracked.

**Задача:** TASK-research-fx-coding-agent (эпик EPIC-research-coding-agents-comparison, этап 1n)
**PR:** не создан (ветка не отправлена; `pr` в задаче пуст — см. O-4)

---

## 1. Вердикт

**CHANGES REQUESTED** — 2 обязательных замечания (R-1, R-2), 6 нитов (N-1…N-6), 7 наблюдений (O-1…O-7).

Работа по существу **сильная и проверяемая**. Я не поверил отчёту на слово: заново выгрузил `fx.sh/llms-full.txt` (583 757 байт, помечен v0.0.21), `CHANGELOG.md` (1366 строк), `README.md`, `setup.sh` (350 строк), GitHub API (метаданные + релизы + assets), лендинг `fx.sh`, и заново прогнал сам бинарник v0.0.21 из `/tmp/fx-sandbox` (без ключей, изолированный `FX_HOME`). Сверил **каждое** число, флаг, лимит и цитату — от `--json`-контракта и `MissingCredentials` до 64 КиБ на `prompt.md` и правила симлинков скиллов. Содержательно сошлось всё: версия (v0.0.21, 2026-12-18), вердикт ✅ Подходит (8/10, 27/30), К1 ⚠️ и К6 ✅, SDK-профиль libfx 8/10, К5 на реальном репозитории, 273 модели, размеры артефактов.

Блокируют два места — **обе в блоке примечаний Части 1 сводной таблицы**, и оба возникли именно из-за вставки fx на позицию #4:

1. после перенумерации три примечания продолжают ссылаться на **старые позиции** (#22 → теперь Factory Droid, #6 → теперь OpenCode, #5 → теперь Deep Agents) — канонический документ трека сам себе противоречит;
2. сноска `*` жёстко объявляет «SDK 9/10» и покритериальную разбивку deepagents, тогда как строка fx теперь тоже помечена `*`, но со значением **SDK libfx 8/10** — читатель получает ложный факт об оценке fx.

Оба замечания — правка одной-двух строк, ресёрча не требуют. Остальное — ниты гигиены: счётчики трендов остались с знаменателем 24, три опечатки/искажённый термин, доказательство `fx doctor skills` не показывает того, что утверждается рядом с ним, и не сверены декларации лендинга о размере бинарника и браузерах (именно те, что фигурируют в постановке).

Уязвимостей нет (это docs-задача, кода нет). Секретов нет — проверял и по шаблонам, и по значениям: в наборе встречаются только **имена** переменных (`AI_GATEWAY_API_KEY`, `GEMINI_API_KEY`, `VERCEL_OIDC_TOKEN`, `FX_HOME`, `FX_AUTO_UPGRADE`) и JSON-поля (`input_tokens`, `token_pass_remaining`), значений нет.

---

## 2. Методика и фактическая база

Проверка статическая (сопоставление diff и постановки) плюс **независимая выгрузка первоисточников** тем же окружением: `curl` к `api.github.com`, `raw.githubusercontent.com`, `fx.sh` (лендинг, `llms-full.txt`, `setup.sh`), прогон бинарника v0.0.21 в `/tmp/fx-sandbox` с изолированным `FX_HOME`. Файлы набора не правил, коммитов и пушей не делал.

| Что проверялось | Результат | Доказательство |
| :--- | :--- | :--- |
| Версия, дата релиза | ✅ точно | GitHub API `/releases/tags/v0.0.21`: `published_at` 2026-12-18T22:13:20Z; бинарник `fx --version` → `0.0.21` |
| «От v0.0.18 вышли 0.0.19–0.0.21» | ✅ | Релизы: v0.0.18 2026-11-25, v0.0.19 2026-12-08, v0.0.20 2026-12-09, v0.0.21 2026-12-18 |
| Метаданные репозитория | ✅ (мелкий дрейф) | `stargazers_count` 4396 («≈4.4k»), `forks` 516, `open_issues` 534 (в отчёте «≈532»), `created_at` 2026-08-11, `pushed_at` 2026-12-21, `license` Apache-2.0, `language` Zig — см. O-3 |
| Размеры | ✅ точно | v0.0.21 `fx-linux-x86_64.tar.gz` 8 296 614 Б = 8.30 МБ / 7.91 МиБ; распакованный `fx` 18 405 032 Б = 18.41 МБ / 17.55 МиБ — совпадает с «8.3 МБ (7.9 МиБ) / 18.4 МБ (17.6 МиБ)» |
| SHA-256 рядом с каждым asset | ✅ | 8 assets в релизе: 4 tarball + 4 `.sha256` |
| `fx ask --help`: состав флагов | ✅ полностью | `--system`, `--json`, `--stream-events`, `--no-save` («incompatible with `--resume`»), `--timeout`, `--resume`, `--quiet`, `--prompt-permissions`, `--provider/--model/--effort`, `--image`, `--config`. Флага `--profile` в `fx ask` **нет** |
| К6 живой отказ без ключей | ✅ посимвольно | `fx ask --json --no-save "…"` → `{"output":"","final_output":"","exit_code":1,"model":"","resolved_provider":null,"session_id":"","steps":0,"tool_calls":[],"usage":{"input_tokens":null,"output_tokens":null},"error":"MissingCredentials","notices":[]}`; `--stream-events` → единственная строка `{"type":"result",…,"error":"MissingCredentials"…}` |
| `--json` поля: `recovery`/`partial`/`subagents` | ✅ | llms-full: `recovery` = `{state, attempt, cause, message, need, auth_failure}`; `partial` при обрыве; `subagents[]` только если сабагент работал; «Subagent usage and dollar spend are excluded» из `usage` |
| `--stream-events`: имена событий | ✅ | `turn_start` (`session_id`,`model`,`provider`), `tool_start` (`call_id`,`name`,`target`; +`arguments`,`started_at`), `tool_end` (`call_id`,`name`,`status`,`error`; +`ended_at`,`duration_ms`), `result`; SIGTERM → 143 без `result`, SIGINT → 130 |
| `--no-save` несовместим с сабагентами | ✅ дословно | «Subagents need a saved session, so a `--no-save` run can't start them» |
| Ретраи и «нужен человек» | ✅ | Ретраи до 5 минут после первого сбоя; `need_user` (`quota`/`daily_limit`/`content_filter`/`rejected`/`too_long`) → «the run ends at once with exit status 1» |
| ACP: методы, апдейты, лимиты | ✅ | `session/new|load|resume|close|list|prompt|cancel`; `agent_message_chunk`/`agent_thought_chunk`/`tool_call`/`tool_call_update`/`usage_update`; «Each connection runs one session and one prompt at a time»; `systemPrompt` — append-only, 64 КиБ (`session/new`) |
| К1: `--system` = замена | ✅ дословно | `--help`: «--system replaces only the built-in base prompt for this request; tool, skill, project, and runtime context still apply» |
| К1: append только в профилях/ACP | ✅ | `--profile` → «`--profile` works only for interactive sessions; `fx ask` doesn't accept it»; профиль `prompt.json`: `"prompt": "append"` (default) / `"replace"`; ACP `systemPrompt` append-only |
| Профили: лимиты и безопасность | ✅ | `profile.json` ≤ 64 КиБ, `prompt.md` ≤ 256 КиБ; «A repository's profile can't set `permission_mode`. fx ignores the key there»; сабагент — «runs in the stricter of two modes»; вложенность «at most two levels deep»; `["*", "!subagent"]` |
| К3: скиллы | ✅ | SKILL.md (agentskills.io); `/skills install <src> --skill <name>`, `/skills create|remove|show|path`, tool `install_skill`; ленивая выдача инструкций; гейтинг профилем через `skill`/`toolbox`/`["*","!skill"]`; per-run фильтра нет |
| К4: AGENTS.md | ✅ | CWD + walk-up «up to, but excluding, your home directory»; `~/.fx/AGENTS.md`/`$FX_HOME/AGENTS.md`; вложенные — при первом обращении к папке; лимиты 64 КиБ на файл / 128 КиБ суммарно / 32 файла; `context: false`; hot-reload и multi-repo — см. N-6 |
| К5: симлинки скиллов | ✅ | «a skill folder can be a symbolic link … when the link resolves inside the folder that holds the root»; в `~/.fx/skills/` симлинки не следуются; `skill_symlink_authorities` — до 32 абсолютных путей |
| К5: живой прогон `doctor skills` | ✅ по факту, ⚠️ по подаче | На репозитории воспроизвёл посимвольно: `! skills … knowledge-extraction was skipped … 0 ok · 1 warning · 0 failures`. Отдельно проверил в изолированном workspace: та же раскладка (`become-role → ../../docs/agents/skills/become-role`) проходит как «✓ every skill file loads» — см. N-3 |
| Расхождение источников по корням скиллов | ✅ зафиксировано верно | llms-full (v0.0.21) перечисляет `.opencode/skills/`, `.codex/skills/`, `.claude/skills/`, `.claw/skills/`, `skills/`; CHANGELOG 0.0.21, Breaking Changes: «fx no longer loads skills from other tools' folders or a bare `skills/` directory» |
| К7: токены и деньги | ✅ | `usage` в `--json` (+`cache_read_tokens`/`cache_write_tokens` при отчёте провайдера, per-subagent в `subagents[]`); `fx usage [--period today|7d|month] [--json]`; `fx credits --json` → `token_pass_remaining`/`token_pass_resets_at`; `$` в объекте ответа нет |
| К8: BYOK, локальные, телеметрия | ✅ | `AI_GATEWAY_API_KEY`/`GEMINI_API_KEY`/`VERCEL_OIDC_TOKEN`; bearer из приватных `.key`-файлов профиля (changelog 0.0.21); «fx does not send product telemetry or usage analytics»; `FX_AUTO_UPGRADE=0` |
| К9: провайдеры, каталог | ✅ | 4 резервных имени (`gateway`, `google`, `codex`, `grok`); custom connections с `protocol` `openai-chat-completions`/`openai-responses`/`anthropic-messages`; HTTPS везде, кроме loopback (`localhost`/`127.0.0.1`/`[::1]`); `fx models` без ключа → `[models] 273 available` (anthropic 19, openai 60, google 19, deepseek 16, zai 19, moonshotai 8…) |
| К10: лицензия и артефакты | ✅ | Apache-2.0 + `THIRD_PARTY_NOTICES.md` в tarball; публичные релизы; данные в `~/.fx`; авто-обновление в фоне (отключаемо); «old name keeps working for a few releases … warning» |
| libfx: контракт SDK | ✅ | `createFxAgent({model, instructions, tools, durability})`; `instructions` ≤ 64 КиБ; `durability: local({dir})`/`memory()`/`vercel()`/`world()`; `agent.session(id, {model, instructions, context})`; `turn.readable` — NDJSON; `session.stream(cursor)`; `turn.result` → `{stopReason, usage}`; `steer` 64 КиБ/64 шт/1 МиБ; `turn.yield()`; `observe`; `createSkillsAdapter()`/`loadSkillFile()` (≤64 скилла, ≤64 КиБ); tool result 64 КиБ + до 8 изображений; native — до 16 параллельно, `writes: true` не перекрывается; «A process that was replaced while it ran is refused at its next write» (fencing, `FxFencedError`) |
| libfx: WASM-ограничения | ✅ дословно | «WebAssembly can't start native processes or reach a native keychain or filesystem. Tool calls run one after another»; каждый WASM-путь требует JSPI, `supportsJspi()`; Node 24 → `--experimental-wasm-jspi`; сообщение демо — «desktop Chrome or Edge» |
| libfx: миграции | ✅ | 8 гайдов (0.0.13…0.0.20); «Migrating from 0.0.20» — «There are no breaking API changes»; `hooks`→`observe`, `createFxAgent`↔`createFxEngine` (0.0.13), журнал v4 в 0.0.15→0.0.16 и требование «Upgrade every worker sharing a session store» |
| Статус experimental и dev-канал | ✅ | Страница Stability: «any release can change or remove commands, flags, settings, saved-data formats, and the libfx API»; dev-канал — «a new build about every 30 minutes» |
| `setup.sh` | ✅ | `FX_INSTALL_DIR`, `uname -s/-m` (linux/macos), PATH-механика (`export PATH=…` для posix/fish) — 350 строк |
| Прокси: только `http://` | ✅ дословно | Живое предупреждение бинарника; llms-full: «The proxy URL must start with `http://` … fx sends an HTTPS request through the proxy as a `CONNECT` tunnel» |
| Арифметика баллов | ✅ | К1⚠️ К2⚠️ К3✅ К4✅ К5✅ К6✅ К7✅ К8✅ К9⚠️ К10✅ = 2+2+3+3+3+3+3+3+2+3 = **27/30**; вердикт «8/10» согласован с уровнем Qwen (27 → 8/10) |
| Согласованность строки fx по всем артефактам | ✅ | Часть 1 (`:29`), 10 таблиц К1–К10 (`:94,120,146,172,198,224,250,276,302,328`), «Детальные отчёты» (`:536`), приложение (`:566`), Приложение Б отчёта, Change History задачи/эпика — значения 27/30 и 8/10 не расходятся |
| Секреты | ✅ чисто | Шаблоны (`ghs_`, `ghp_`, `sk-…`, `AIza…`, PEM, `xox*`, JWT) — 0 совпадений в 6 файлах набора |
| Ссылки и якоря | ✅ | `make md-links` — 611 файлов, «All internal links valid» (было 608 до набора: +3 новых файла) |

**Ограничения ревью:**

- Проверка шла по документации v0.0.21 и живому CLI **без ключей**: успешный полный прогон `fx ask` (с реальным ответом модели) не выполнялся — как и у исполнителя, и это в постановке явно вне рамок (Won't Have).
- JSPI-путь в браузере не проверялся (нет браузера/JSPI в песочнице) — оценка по документации, что в отчёте и заявлено.
- Счётчики GitHub дрейфуют в пределах суток (см. O-3); фиксация «на 2026-12-21» с «≈» корректна.

---

## 3. Обязательные замечания (R)

### R-1. `docs/research/coding-agents-summary.md:58, 60` — после вставки fx #4 примечания ссылаются на старые позиции рейтинга

**Что в файле сейчас.** Блок примечаний Части 1:

- [:58](../../../research/coding-agents-summary.md): «**Дельта-обновление 2026-11-09 (строка #22, ZCode desktop v3.17.2)**»;
- [:60](../../../research/coding-agents-summary.md): «Для DeepSeek Harness (**#6**, 26/30) SDK-оценка 9/10 … При равной сумме 26 с OpenCode (**#5**) dsh ниже…».

**Что показывает таблица после перенумерации.** Строка #22 — **Factory Droid** (17/30), ZCode ушёл на #23; #6 — **OpenCode**, dsh — #7; #5 — **Deep Agents**. Проверил по `git show HEAD`: до правки dsh и правда был #6, OpenCode #5, ZCode #22 — то есть примечания были консистентны, а рассинхрон **внесён этой задачей** и не устранён.

**Почему блокирующее.** Сводная таблица — канонический артефакт трека (эпик прямо фиксирует: «Пока эпик открыт — сводная таблица остаётся актуальной»). Сейчас внутри одного документа примечание про dsh указывает на OpenCode, а примечание про ZCode — на Factory Droid. Это ровно тот класс дефекта, за который в этом треке уже выставлялся R на дельта-правке ZCode (внутреннее противоречие документа самому себе).

**Что требуется.** Привести ссылки к актуальным позициям (`#23` для ZCode, `#7` для dsh, `#6` для OpenCode) либо убрать позиции из текста примечаний и оставить имена агентов — тогда перенумерация больше не будет их ломать. Прецедент безопасной формулировки уже есть в [:62](../../../research/coding-agents-summary.md): «строка #22 таблицы «Детальные отчёты»» (явно названа таблица).

### R-2. `docs/research/coding-agents-summary.md:56` — сноска `*` объявляет «SDK 9/10», но у fx `*` означает SDK libfx **8/10**

**Что в файле сейчас.** Сноска [:56](../../../research/coding-agents-summary.md): «`*` SDK 9/10 — отдельная качественная оценка программного API по шкале 10 (НЕ часть CLI-суммы…). Покритериально: К1–К5, К7–К10 ✅; К6 ⚠️ (ACP/`astream` есть, но готового `watch-subagent.sh` JSONL contract нет — нужен Python-runner или ACP/client adapter). Именно К6 ограничивает итог до 9/10. Детальная SDK-таблица по 10 критериям — в `deepagents-comparison.md`».

**Что добавлено этой задачей.** Строка [:29](../../../research/coding-agents-summary.md): «✅ Подходит (8/10; **SDK libfx 8/10\***)». То есть `*` теперь маркирует два разных значения (9/10 у Deep Agents и DeepSeek Harness, 8/10 у fx), а сноска объясняет только 9/10 и ведёт в deepagents. Дополнительно: в таблице «Детальные отчёты» [:536](../../../research/coding-agents-summary.md) та же строка fx стоит **без** `*` («SDK libfx 8/10») — то есть маркер используется непоследовательно.

**Почему блокирующее.** Сноска — часть легенды: читатель ранжирования видит у fx «SDK libfx 8/10\*» и по сноске получает «SDK 9/10» с чужой покритериальной разбивкой (там К6 ⚠️, `astream`, Python-runner — всё это к libfx не относится; в [fx-comparison.md:376](../../../research/coding-agents/fx-comparison.md) SDK-разбор другой: «Оценка SDK: 8/10», и ограничения иные — JSPI, миграционные гайды, отсутствие контекстного слоя, JS-граница для PHP). Это ложный факт об оценке fx в самом читаемом месте документа. SDK-оценка fx — один из двух результатов задачи (Must Have), поэтому её искажение в легенде блокирует.

**Что требуется.** Расширить сноску до общего правила, например: «`*` — отдельная качественная оценка SDK по шкале 10 (не входит в CLI-сумму): 9/10 у Deep Agents ([deepagents-comparison.md](../../../research/coding-agents/deepagents-comparison.md)) и DeepSeek Harness ([deepseek-harness-comparison.md](../../../research/coding-agents/deepseek-harness-comparison.md)), 8/10 у fx/libfx ([fx-comparison.md](../../../research/coding-agents/fx-comparison.md))». Либо убрать `*` у fx и оставить в ячейке только «SDK libfx 8/10». Заодно выровнять [:536](../../../research/coding-agents-summary.md).

---

## 4. Ниты (N)

### N-1. `docs/research/coding-agents-summary.md:463–471, 487, 490` — счётчики трендов остались со знаменателем 24 и без fx

Таблица §5.1 и список §5.3 не тронуты, хотя fx добавляет ✅ в пять строк:

| Место | Сейчас | Должно быть (с fx) |
| :--- | :--- | :--- |
| [:463](../../../research/coding-agents-summary.md) Agent Skills standard | 19/24 (79%) | 20/25 (80%) |
| [:464](../../../research/coding-agents-summary.md) AGENTS.md автосканирование | 16/24 (67%) | 17/25 (68%) |
| [:465](../../../research/coding-agents-summary.md) `.agents/skills/` автосканирование | 15/24 (63%) | 16/25 (64%) |
| [:466](../../../research/coding-agents-summary.md) JSON/JSONL/RPC headless | 15/24 (63%) | 16/25 (64%) |
| [:471](../../../research/coding-agents-summary.md) native subagents | 12/24 (50%) | 13/25 (52%) |
| [:487](../../../research/coding-agents-summary.md) §5.3 «AGENTS.md стал cross-agent стандартом» | 16 из 24 | 17 из 25 |
| [:490](../../../research/coding-agents-summary.md) §5.3 «ACP/RPC» | 10 из 24 (42%) | 11 из 25 (44%) |

Прецедент: задача codehamr (24-й агент) в DoD прямо содержала «обновление … счётчиков трендов» — сейчас этот шаг пропущен. Отдельно обратите внимание, что строки с знаменателями 22/23 (`Ephemeral` 6/23, `--append-system-prompt` 4/22, `CLI-фильтрация` 5/22, `Стоимость в $` 5/22) требуют решения: fx по ним Ephemeral ✅ (`--no-save`), append ❌, CLI-фильтр ❌, `$` ⚠️ (только `fx usage`). Молча оставлять 22/23 при содержимом-25 тоже нельзя.

### N-2. `docs/agents/reports/system-analyst/2026-12-21_15-05_fx-coding-agent-research.md:51` — «front matter не менялся» не соответствует diff

В таблице «Изменённые файлы»: «`todo/done/TASK-research-fx-coding-agent.todo.md` | чекбоксы Must/Should/Plan/DoD, Change History (**front matter не менялся**)». Фактически front matter изменён: `started` (заполнен), `assignee` (заполнен), `branch` (`task/research-coding-agents-batch`), `status` (`todo` → `review`). Отчёт — трассировочный артефакт, и такое утверждение в нём читается как «metadata не трогали», что неверно. Достаточно исправить формулировку на «front matter: `started`, `assignee`, `branch`, `status`».

### N-3. `docs/research/coding-agents/fx-comparison.md:19, 143–154` — доказательство `fx doctor skills` не показывает того, что утверждает текст рядом

Приведённый вывод заканчивается «`0 ok · 1 warning · 0 failures`» и упоминает **только** `knowledge-extraction`. Текст ниже утверждает: «`become-role …` загрузился без замечаний». Проверил семантику счётчика экспериментом (v0.0.21, изолированный `FX_HOME`):

- три скилла в `.agents/skills/` (валидный plain + валидный внутренний симлинк + внешний симлинк) → «`0 ok · 1 warning`»;
- два валидных скилла в двух разных корнях (`.agents/skills/` и `.fx/skills/`) → «`1 ok · 0 warnings`».

То есть `N ok` считает **проверки** (у doctor одна проверка «skills»), а не скиллы, и «0 ok» означает «единственная проверка имеет одно предупреждение», а не «ни один скилл не загрузился». Отдельным прогоном с той же раскладкой `become-role → ../../docs/agents/skills/become-role` подтвердил: «`✓ skills every skill file loads / 1 ok`» — утверждение отчёта **верно**. Проблема только в подаче: читатель вывода «0 ok» может сделать противоположный вывод. Рекомендация: либо добавить этот контрольный прогон второй строкой доказательства, либо одной фразой пояснить, что «0 ok» — счётчик проверок doctor, а не число загруженных скиллов.

### N-4. Опечатки и искажённый термин в `docs/research/coding-agents/fx-comparison.md`

| Строка | Сейчас | Замечание |
| :--- | :--- | :--- |
| [:374](../../../research/coding-agents/fx-comparison.md) | «Node-sid**е**сar-раннер» | Кириллическая «е» внутри латинского термина (sidecar) — ломает поиск по «sidecar» |
| [:397](../../../research/coding-agents/fx-comparison.md) | «SDK \| **pi-ai/ Ridingmodes RPC**» | Несуществующий термин. В треке Pi SDK описывается как `@earendil-works/pi-ai` + `--mode rpc` ([pi-coding-agent-comparison.md:188](../../../research/coding-agents/pi-coding-agent-comparison.md)), ср. [deepseek-harness-comparison.md:23](../../../research/coding-agents/deepseek-harness-comparison.md) («LLM-адаптер на `@earendil-works/pi-ai`»). «Ridingmodes» — не термин ни одного источника |
| [:427](../../../research/coding-agents/fx-comparison.md) | «release-**н**otes» | Кириллическая «н» |

(`validate-language` эти опечатки не ловит — для него это предупреждения-доли; нашёл отдельным поиском смешанных алфавитов.)

### N-5. Декларации лендинга о размере и браузерах не сверены — а именно они стоят в постановке

Постановка несёт две декларации сайта: «бинарник 6.87 MiB» и «демо … требует JSPI — Safari 27+/Chrome». Проверил лендинг `fx.sh` (v0.0.21) — там: заголовок «Tiny, open, native coding agent», описание «Model-agnostic, with a **~6mb binary**», строка релиза «**7.54mib**», демо «available in browsers with WebAssembly JSPI support, like **Safari 27+ and Chrome**», рендер через `just-bash`.

В отчёте: размеры даны только измеренные (8.3 МБ tarball / 18.4 МБ бинарник — верно), JSPI-браузеры даны как «desktop Chrome или Edge» (тоже верно для docs, self-review поправку фиксирует), но **нигде не сказано**, что декларации постановки/лендинга разошлись с фактом и с документацией: измеренный бинарник v0.0.21 — 17.6 МиБ, а не «~6/7.54 MiB»; лендинг обещает Safari 27+, docs — Chrome/Edge. Это ровно тот пункт DoD («декларации сайта сверены»), и молчаливая замена цифры на другую без пометки оставляет читателя с вопросом, куда делись 6.87 MiB. Рекомендация: одна строка в разделе «Декларации сайта» в конце отчёта — «лендинг заявляет ~6 МБ бинарник (в постановке 6.87 MiB) и Safari 27+/Chrome; по факту v0.0.21: tarball 7.91 МиБ, бинарник 17.55 МиБ; docs-демо ожидает desktop Chrome или Edge; расхождение — устаревшая декларация сайта». (Для справки: v0.0.18 тоже не сходится — tarball 4.93 МиБ, бинарник 9.12 МиБ.)

### N-6. `docs/research/coding-agents/fx-comparison.md:124` — «Динамика» в К4 читается как противоречие и смешивает два разных источника

Ячейка: «Горячая перезагрузка изменений на следующем ходе (v0.0.21); **мультирепозиторные задачи берут AGENTS.md каждого проекта** (доп. директории AGENTS.md не подгружают — только основная workspace)».

Оба тезиса подтверждаются, но разными источниками и про **разные** механизмы: hot-reload и multi-repository — CHANGELOG 0.0.21 («fx hot-reloads `AGENTS.md` changes on the next turn without a restart», «When a task spans multiple repositories, fx uses each project's own `AGENTS.md` instructions»), а «additional directories» — страница Additional workspaces («do not load those directories' `AGENTS.md` files or configuration»). В нынешней формулировке одно предложение отменяет другое. Рекомендация: разделить и атрибутировать («по changelog 0.0.21: …; дополнительно — docs: …»).

---

## 5. Наблюдения (O)

### O-1. `todo/EPIC-research-coding-agents-comparison.todo.md:55, 168` — устаревшие счётчики эпика («21»)

- [:55](../../../../todo/EPIC-research-coding-agents-comparison.todo.md): «Сводная таблица … со всеми исследованными агентами (21)»;
- [:168](../../../../todo/EPIC-research-coding-agents-comparison.todo.md): «- [x] Все 21 индивидуальное research-исследование выполнено».

При 25 исследованиях и живом evergreen-режиме это pre-existing расхождение (было неверно и при 24), задача его не создавала и не обязана была править. Но пока эпик открыт и служит реестром трека, стоит отдельной chore-задачей привести формулировки к «все исследования этапов 1…1n» без числового потолка.

### O-2. `todo/done/TASK-research-fx-coding-agent.todo.md:101` — «фактический вывод: `OK`» не совпадает с реальным выводом валидатора

`php vendor/bin/todo-md validate TASK-research-fx-coding-agent` печатает «✓ todo/… Validated 1 file(s): 0 error(s), 0 warning(s)», а не `OK`. Текст pre-existing (был в постановке), задача его не меняла — правка косметическая и на вердикт не влияет.

### O-3. Дрейф метрик GitHub между отчётом, self-review и моим снимком

Отчёт: «≈4.4k★, ≈516 форков, ≈532 issues». Self-review: 4397★ / 516 / 534. Мой снимок (08:12 UTC): 4396★ / 516 / 534. Всё в пределах «≈» и суточного дрейфа; практика трека (фиксация «на дату» + «≈») соблюдена.

### O-4. `pr:` пуст при `status: review`

К содержанию набора отношения не имеет: по регламенту (`todo/AGENTS.md`) поле заполняется при создании PR, затем задача переводится в `done`. Напоминание к шагу перед мержем.

### O-5. Декларация постановки про `just-bash` не отражена в отчёте

В §2 постановки указано «демо на сайте через just-bash». Лендинг это подтверждает (ссылка на `justbash.dev`), llms-full v0.0.21 стек демо не описывает. На вердикт не влияет (веб-демо вне CLI-профиля), но полнота «декларации сайта» была бы чище с одной фразой.

### O-6. Аномалия порядка ранжирования (Factory Droid 17 выше ZCode 19) — сохранилась

Порядок унаследован и, что важно, **документирован**: примечание дельты ZCode [:58](../../../research/coding-agents-summary.md) прямо говорит «Позиция в рейтинге не пересортирована (дельта-правка одной строки)». К этой задаче претензий нет; отмечаю, чтобы при следующей перенумерации аномалию не приняли за ошибку.

### O-7. Отчёт аналитика §«Проверки» показывает `make validate-todo` как «✓», а прогон даёт 3 предупреждения

Фактический прогон (мой, 08:20 UTC): 9 файлов, 0 error(s), **3 warning(s)** — `assignee` у эпика agent-frameworks, `pr` у agent-frameworks и coding-agents. Все три pre-existing и не относятся к набору; self-review их честно перечисляет. Замечание только к отчёту о ресёрче: он читается как «всё чисто», тогда как честнее «✓ без ошибок, 3 предупреждения (pre-existing, вне набора)».

---

## 6. Полнота против постановки

### 6.1. Критерии приёмки (DoD задачи)

| DoD | Статус | Как проверено |
| :--- | :--- | :--- |
| Отчёт создан: все 10 критериев с evidence, вердикт с баллами | ✅ | 10 разделов К1–К10 + «Оценка» у каждого + «Вердикт» 8/10, 27/30; evidence — цитаты docs/help, живой вывод, GitHub API |
| К6 и К1 разобраны явно, по фактической CLI-поверхности | ✅ | К6: `--json`/`--stream-events`/`--no-save`/`--timeout`/resume/ACP + живой `MissingCredentials`; К1: `--system` (замена) + отсутствие append + ограничение `--profile` интерактивом |
| SDK-профиль libfx отдельно, включая WASM/JSPI | ✅ | Раздел «SDK-профиль libfx»: контракт, 5 ограничений (нет AGENTS.md-слоя, JSPI, нестабильность API, нет $, JS-граница для PHP), честная оценка 8/10 и условие пересмотра |
| Строка в сводной таблице добавлена/обновлена | ✅ (с оговорками R-1, R-2, N-1) | Строка #4, перенумерация 5–25, 10 таблиц К1–К10, «Детальные отчёты» #25, приложение, счётчики 21/25 и 4/25; не выровнены примечания и SDK-сноска |
| Аналитический отчёт создан | ✅ | [Отчёт 15-05](../system-analyst/2026-12-21_15-05_fx-coding-agent-research.md) + [self-review 15-11](../system-analyst/2026-12-21_15-11_fx-coding-agent-self-review.md) |
| `todo-md validate` зелёный | ✅ | 0 error(s), 0 warning(s) |

### 6.2. Must / Should Have постановки

| Пункт | Статус |
| :--- | :--- |
| К1–К10 с evidence | ✅ (см. §6.1) |
| Акцент на К6/К1 | ✅ — это и есть ось вердикта, а не пересказ лендинга |
| Вердикт с баллами (макс. 30) | ✅ 27/30, арифметика сходится |
| SDK-оценка libfx | ✅ 8/10 с обоснованием «почему не 9» |
| Строка в сводной таблице + сверка деклараций сайта | ⚠️ строка ✅, декларации — частично (N-5: размер/браузеры не сверены) |
| Сопоставление с Pi/OMP | ✅ Приложение А (fx vs Pi) + тезисы про toolbox против схем |
| Кросс-ссылка на Freehand, без смешивания продуктов | ✅ раздел «Кросс-ссылка: минимализм fx и Freehand»; продукты явно разведены |
| Проверка установки/setup.sh в песочнице без ключей | ✅ `setup.sh` разобран, бинарник прогнан живьём |
| Won't Have не нарушен | ✅ кода интеграции, бенчмарков, покупок нет |

---

## 7. Прогоны проверок (независимо, 2026-12-21 08:15–08:25 UTC)

| Команда | Результат |
| :--- | :--- |
| `php vendor/bin/todo-md validate TASK-research-fx-coding-agent` | ✓ `Validated 1 file(s): 0 error(s), 0 warning(s)` |
| `php vendor/bin/todo-md validate EPIC-research-coding-agents-comparison` | 0 error(s), 1 warning — `pr` не URL (pre-existing: front matter эпика не менялся) |
| `make validate-todo` | 9 файлов, 0 error(s), 3 warning(s) — все pre-existing (см. O-7), файл задачи ✓ |
| `make md-links` | ✓ 611 markdown-файлов до добавления этого отчёта (608 в HEAD + 3 новых файла набора), «All internal links valid»; после добавления отчёта — 612, тоже ✓ |
| `make validate-language` | warning-mode: 20 файлов выше порога — **все** `docs/releases/*`; ни один файл набора в предупреждениях не значится |
| Секреты (шаблоны + имена) | ✓ 0 совпадений значений; только имена переменных и JSON-поля |
| PHPUnit / Psalm | не требуются: изменения только в `docs/` и `todo/` — исключение 1 [AGENTS.md](../../../../AGENTS.md) |
| Git | ✓ `HEAD` = `071393fa`, коммитов и пушей нет, дерево не закоммичено; я набор не менял |

---

## 8. Что требуется для апрува

1. **R-1** — привести примечания Части 1 к новым позициям (или убрать из них номера, оставив имена агентов).
2. **R-2** — расширить сноску `*` под два значения SDK (9/10 и 8/10) либо снять `*` у fx; выровнять строку [:536](../../../research/coding-agents-summary.md).
3. **N-1…N-6** — желательны в том же проходе (все — правки текста, ресёрча не требуют): счётчики трендов, формулировка про front matter, доказательство `doctor skills`, три опечатки, сверка деклараций лендинга (размер/Safari), атрибуция в К4.
4. **O-1…O-7** — на усмотрение тимлида; блокирующими не считаю. По O-1 (устаревшие «21» в эпике) рекомендую отдельную chore-задачу, а не правку внутри research-набора.
5. **Регламент:** при создании PR заполнить `pr:`, затем перевести задачу в `done` и перенести файл в `todo/done/`.
6. **Коммиты и push** — только по явному слову владельца; merge — только по явному подтверждению пользователя.

**Что я делал и чего не делал:** перепроверил независимо все ключевые внешние источники (GitHub API, `llms-full.txt`, CHANGELOG, README, setup.sh, лендинг), прогнал бинарник v0.0.21 в песочнице без ключей, сверил баллы, нумерацию, таблицы К1–К10, приложения, tie-break и Change History; выполнил `todo-md validate`, `md-links`, `validate-todo`, `validate-language` и проверку секретов. Реализацию набора **не менял**, коммитов и пушей не делал; создал только этот файл отчёта.

---

## 9. Верификационное ревью

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend_puaro)
**Дата:** 2026-12-21, окно проверки 08:26–08:35 UTC (15:26–15:35 +07)
**Объект проверки:** исправления по [fix-отчёту аналитика](../system-analyst/2026-12-21_15-25_fx-coding-agent-review-fixes.md) к вердикту §1 настоящего отчёта: `docs/research/coding-agents-summary.md` (M), `docs/research/coding-agents/fx-comparison.md` (untracked), [отчёт 15-05](../system-analyst/2026-12-21_15-05_fx-coding-agent-research.md) (untracked), [файл задачи](../../../../todo/done/TASK-research-fx-coding-agent.todo.md) (M)
**Задача:** TASK-research-fx-coding-agent
**Состояние дерева:** `HEAD` = `071393fa`, ветка `task/research-coding-agents-batch`, коммитов и PR нет, набор остался незакоммиченным; эпик и §1–§8 выше — без изменений (история исходного прохода сохранена).

### 9.1. Вердикт верификации

**CHANGES REQUESTED** — осталось **одно** блокирующее замечание **R-3** (одна строка в соседнем отчёте трека, устаревшая из-за перенумерации этой задачи) и один нит **N-7** (счётчик правок в Change History). Замечания исходного прохода **R-1, R-2, N-1…N-6** и наблюдения **O-5, O-7** — **закрыты**, проверены независимо и в неизменном виде; вердикт трека и баллы сохранены.

Логика вердикта: R-3 — тот же класс дефекта, за который был выставлен R-1 (перенумерация ломает ссылки на позиции рейтинга), и он же нарушает правило проекта «Согласованность документации» ([AGENTS.md](../../../../AGENTS.md): после изменения проверить поиском, что ни в одном документе не остался устаревший вариант). Понизить до нита не могу без потери симметрии с R-1; при этом цена правки — минута.

### 9.2. Закрытые замечания (проверено поимённо)

| # | Замечание | Статус | Чем проверено |
| :-- | :--- | :--- | :--- |
| R-1 | Примечания Части 1 ссылались на старые позиции | ✅ закрыто | [:58](../../../research/coding-agents-summary.md) — «(ZCode desktop v3.17.2)» без `#22`; [:60](../../../research/coding-agents-summary.md) — «Для DeepSeek Harness (26/30)», «с OpenCode» без номеров. Номеров **рейтинга** в примечаниях не осталось ни одного → переживёт следующую перенумерацию. Сохранённый `#22` явно атрибутирован таблице «Детальные отчёты» ([:62](../../../research/coding-agents-summary.md)), нумерация которой append-only — сверено: таблица пронумерована 1…25 последовательно, #22 = DeepSeek Harness ✅. Примечание tie-break [:54](../../../research/coding-agents-summary.md) «fx #4 vs Deep Agents #5» — соответствует текущему рейтингу ✅ |
| R-2 | Сноска `*` объявляла «SDK 9/10» для fx с 8/10 | ✅ закрыто | Сноска [:56](../../../research/coding-agents-summary.md) переписана как общее правило: **9/10** у Deep Agents и DeepSeek Harness (обе ссылки на месте), **8/10** у fx/libfx со ссылкой на раздел «SDK-профиль libfx»; покритериальная разбивка 9/10 явно привязана к 9/10, для 8/10 дан отдельный короткий разбор (нестабильность 0.0.x, JSPI, отсутствие контекстного слоя). Строка «Детальные отчёты» [:536](../../../research/coding-agents-summary.md) выровнена с Частью 1: `SDK libfx 8/10*` ✅. Ложного факта в легенде больше нет |
| N-1 | Счётчики трендов с знаменателем 24 и без fx | ✅ закрыто | Все 9 строк §5.1 и 3 пункта §5.3 пересчитаны. **Арифметика сверена побуквенно:** 20/25 = 80%; 17/25 = 68%; 16/25 = 64% (×2); 7/25 = 28%; 4/25 = 16%; 5/25 = 20%; 6/25 = 24%; 13/25 = 52%; 11/25 = 44% — все проценты верны. **Числители сверены пересчётом списков** (см. 9.3). Хвостов `22`/`23`/`24` в знаменателях не осталось (`grep` по `docs/research/coding-agents-summary.md` — 0 совпадений) |
| N-2 | «front matter не менялся» в отчёте 15-05 | ✅ закрыто | [:51](../system-analyst/2026-12-21_15-05_fx-coding-agent-research.md): «front matter: `started` (заполнен), `assignee` (заполнен), `branch` (`task/research-coding-agents-batch`), `status` (`todo` → `review`)» — совпадает с diff файла задачи |
| N-3 | Доказательство `fx doctor skills` не показывало заявленного | ✅ закрыто | Пояснение [:156](../../../research/coding-agents/fx-comparison.md) корректно по семантике: `N ok` в `doctor` считает проверки, не скиллы (мой независимый эксперимент дал тот же результат: один валидный скилл → «1 ok», валидный+проблемный → «0 ok · 1 warning»). Добавлен контрольный прогон с выводом `✓ skills every skill file loads` / `1 ok · 0 warnings · 0 failures` — утверждение «`become-role` загрузился» теперь доказано, а не постулировано |
| N-4 | Три опечатки/искажённый термин | ✅ закрыто | [:383](../../../research/coding-agents/fx-comparison.md) «Node-sidecar-раннер»; [:406](../../../research/coding-agents/fx-comparison.md) «`@earendil-works/pi-ai` + `--mode rpc`» (совпадает с терминологией трека: [pi-coding-agent-comparison.md:188](../../../research/coding-agents/pi-coding-agent-comparison.md), [deepseek-harness-comparison.md:23](../../../research/coding-agents/deepseek-harness-comparison.md)); [:436](../../../research/coding-agents/fx-comparison.md) «release-notes». Сплошной скан на смешанные алфавиты по 6 файлам набора: совпадение только одно — цитата исходной опечатки в самом fix-отчёте (ожидаемо) |
| N-5 | Декларации лендинга о размере/браузерах не сверены | ✅ закрыто (+ O-5) | Финальный абзац [:438](../../../research/coding-agents/fx-comparison.md): «~6mb binary» (в постановке 6.87 MiB) и «7.54mib» против измеренных 7.91 МиБ tarball / 17.55 МиБ бинарник; Safari 27+/Chrome против docs Chrome/Edge; стек just-bash. **Перепроверил живьём в этом проходе:** лендинг отдаёт `~6mb`, `7.54mib`, `Safari 27+`, `Chrome`; tarball v0.0.21 = 8 296 614 Б = 7.91 МиБ; v0.0.18 = 5 167 171 Б = 4.93 МиБ — цифры отчёта верны. Противоречия с «≈8.3 МБ (7.9 МиБ)» в Сводке нет (округление одного и того же измерения) |
| N-6 | К4 «Динамика» читалась как самопротиворечие | ✅ закрыто | [:124](../../../research/coding-agents/fx-comparison.md): hot-reload и multi-repository AGENTS.md атрибутированы changelog 0.0.21; «дополнительные директории не подгружают AGENTS.md/конфигурацию» вынесено как отдельный механизм с указанием страницы docs (Additional workspaces). Взаимоисключения в предложении больше нет |
| O-7 | `validate-todo` описан как «✓» без оговорки | ✅ закрыто | [:57](../system-analyst/2026-12-21_15-05_fx-coding-agent-research.md): «✓ 0 ошибок; 3 pre-existing предупреждения вне набора (`assignee` у эпика agent-frameworks, `pr` у agent-frameworks и coding-agents)» — совпало с моим прогоном 1:1 |

### 9.3. Пересчёт счётчиков: сверка числителей со списками и таблицами

Счётчик — это утверждение о 25 агентах, поэтому проверил не только проценты, но и состав списков:

| Строка §5.1 / §5.3 | Стало | Сверка со списком | Сверка с таблицами К1–К10 |
| :--- | :--- | :--- | :--- |
| Agent Skills standard | 20/25 (80%) | Пересчитал имена в ячейке — ровно 20 | fx К3 ✅ → включён обоснованно |
| AGENTS.md автосканирование | 17/25 (68%) | 17 имён | fx К4 ✅ |
| `.agents/skills/` автосканирование | 16/25 (64%) | 16 имён | fx К5 ✅ |
| JSON/JSONL/RPC headless | 16/25 (64%) | 16 имён | fx К6 ✅ |
| Ephemeral / no-session | 7/25 (28%) | 7 имён | таблица К6: ✅ у omp, Pi, Goose, Codex, Zeroclaw, hax, fx — совпадает |
| `--append-system-prompt` | 4/25 (16%) | omp, Pi, Qwen, Claude | fx К1 — CLI-append ❌ → корректно **не** добавлен |
| CLI-фильтрация/выбор скиллов | 5/25 (20%) | 5 имён | fx: «per-run фильтра нет» → корректно **не** добавлен |
| Стоимость в $ в CLI/JSON | 6/25 (24%) | 6 имён, fx с оговоркой | fx: `$` в ответе `ask` нет, но `fx usage --json` — это CLI/JSON, критерий строки выполнен; ZCode исключён верно (его `--json` отдаёт только `usage`-токены), Deep Agents исключён по тому же критерию (его `$` — SDK/LangSmith, не CLI/JSON). Решение исполнителя принимаю, оговорка в ячейке снимает двусмысленность |
| native subagents | 13/25 (52%) | 13 имён | fx К2: нативные сабагенты ✅ |
| §5.3 п. 2 / п. 3 / п. 6 | 80% / 17 из 25 / 11 из 25 (44%) | п. 6: пересчитал список — ровно 11 | fx (`fx acp`) в п. 6 обоснован |

Заголовки групп тоже сходятся: «2.1 Open Source (21 из 25)» — в таблицах раздела ровно 21 агент (210 строк `**` = 21 × 10 критериев), «2.2 Проприетарные (4 из 25)», приложение — 21 + 4 = 25 ✅.

### 9.4. Вердикт и баллы сохранены

| Место | Значение | Статус |
| :--- | :--- | :--- |
| Часть 1, строка #4 | ✅ Подходит (8/10; SDK libfx 8/10\*) | ✅ совпадает с Приложением Б |
| 10 таблиц К1–К10 | ⚠️ ⚠️ ✅ ✅ ✅ ✅ ✅ ✅ ⚠️ ✅ | ✅ арифметика 2+2+3+3+3+3+3+3+2+3 = **27/30** |
| «Детальные отчёты» #25 | ✅ Подходит (8/10; SDK libfx 8/10\*) | ✅ выровнено с Частью 1 |
| Приложение (сводка по группам) | 8/10 (#4) | ✅ |
| [fx-comparison.md](../../../research/coding-agents/fx-comparison.md) — Вердикт и Приложение Б | 27/30, ✅ Подходит (8/10), SDK 8/10 | ✅ без изменений |
| Change History задачи и эпика | 8/10, 27/30, #4 | ✅ |

### 9.5. Остающееся блокирующее замечание

#### R-3. `docs/research/coding-agents/deepseek-harness-comparison.md:231` — позиции соседей по рейтингу устарели после вставки fx на #4

**Что в файле сейчас:**

```
| | **dsh** | omp (#1) | Pi (#2) | Deep Agents (#4) | OpenCode (#5) |
```

**Что показывает рейтинг после вставки fx.** Часть 1: #4 — fx, #5 — **Deep Agents**, #6 — **OpenCode** ([:29–35](../../../research/coding-agents-summary.md)). То есть две из четырёх позиций в этой таблице теперь указывают не на тех агентов.

**Почему это внесено именно этой задачей.** До набора `#4`/`#5` были верны (см. удалённые строки в diff [сводной таблицы](../../../research/coding-agents-summary.md): было «4 | Deep Agents», «5 | OpenCode») — файл [deepseek-harness-comparison.md](../../../research/coding-agents/deepseek-harness-comparison.md) не менялся (`git diff HEAD` по нему пуст), то есть его сломала перенумерация, а не собственная правка.

**Почему блокирующее.** Ровно тот класс, за который выставлен R-1: перенумерация рейтинга делает текст трека ложным по факту. Дополнительно нарушено правило проекта «Согласованность документации» ([AGENTS.md](../../../../AGENTS.md)): после изменения проверять поиском (`(#N)`, `#N`, «место N»), что устаревших вариантов не осталось ни в одном документе. Поиск по `docs/research/` даёт единственное оставшееся вхождение — эта строка.

**Что требуется (одна строка, ресёрча не требует).** Любое из двух, как в R-1: заменить на `(#5)`/`(#6)` **или** убрать позиции и оставить имена (`| | **dsh** | omp | Pi | Deep Agents | OpenCode |`). Второй вариант устойчивее — следующий агент снова сдвинет нумерацию.

**Допустимая альтернатива (правило трека).** Если тимлид/владелец считает, что исторические comparison-отчёты не перенумеровываются, расхождение оформляется как **осознанное отступление** — запись в файле задачи с причиной и утверждением ([функциональное ревью](../../../guide/review-functional.md): «Оформленное расхождение — принятое решение, а не отклонение»). Тогда замечание снимается без правки текста.

### 9.6. Нит

#### N-7. `todo/done/TASK-research-fx-coding-agent.todo.md` (Change History, запись 15:25) — счётчик правок расходится с фактическим diff

Запись гласит: «счётчики §5.1/§5.3 пересчитаны на знаменатель 25 … (**6 строк §5.1** … и **2 строки §5.3**)».

Факт по diff: в §5.1 изменено **9** строк (Agent Skills, AGENTS.md, `.agents/skills/`, JSON/JSONL/RPC, Ephemeral, `--append-system-prompt`, CLI-фильтрация, Стоимость в $, native subagents), в §5.3 — **3** пункта (2, 3, 6). Те же 9 + 3 = 12 строк перечислены в таблице N-1 самого [fix-отчёта](../system-analyst/2026-12-21_15-25_fx-coding-agent-review-fixes.md) — то есть Change History противоречит собственному отчёту о доработке.

Сами пересчитанные значения верны (см. 9.3) — дефект только в трассировочной записи. Правка: поставить 9 и 3 либо убрать количественные уточнения.

### 9.7. Наблюдения (не блокируют)

- **O-8. Списки §5.1 не строго производны от таблиц К1–К10** — pre-existing, набором не вносилось: например, Factory Droid с К4 «✅ Авто» отсутствует в строке «AGENTS.md автосканирование», а Deep Agents с К7 ✅ (genai-prices / LangSmith) — в строке «Стоимость в $». Для fx вхождение обосновано (оговорка в ячейке), но при следующем пересчёте стоит либо уточнить имя строки («стоимость в $ в CLI/JSON самого агента»), либо синхронизировать списки с таблицами. К этой задаче претензий нет.
- **O-9.** [omp-comparison.md:335](../../../research/coding-agents/omp-comparison.md) — «Сводный ранг: #1 среди **18** исследований»: устаревший счётчик (сейчас 25), pre-existing, вне набора.
- **O-10.** `todo/done/TASK-research-fx-coding-agent.todo.md:71` — «концise tool schemas» (кириллица внутри латинского термина), pre-existing; задача правила эту строку только по чекбоксу, но правка была бы уместна в том же проходе.
- **O-11 (продолжение O-1).** Эпик по-прежнему утверждает «Все **21** индивидуальное research-исследование выполнено» ([:168](../../../../todo/EPIC-research-coding-agents-comparison.todo.md)) и рядом, в новой записи Change History этой же задачи, «Сводная таблица обновлена до 25 исследований» ([:214](../../../../todo/EPIC-research-coding-agents-comparison.todo.md)). Расхождение оформлено как отложенное по указанию владельца, но chore-задача ещё не создана — рекомендация в силе.
- **O-4 (без изменений).** `pr:` пуст при `status: review` — заполняется при создании PR, затем задача переводится в `done`.

### 9.8. Прогоны проверок (независимо, 2026-12-21 08:26–08:35 UTC)

| Команда | Результат |
| :--- | :--- |
| `php vendor/bin/todo-md validate TASK-research-fx-coding-agent` | ✓ `Validated 1 file(s): 0 error(s), 0 warning(s)` |
| `php vendor/bin/todo-md validate EPIC-research-coding-agents-comparison` | 0 error(s), 1 warning — `pr` не URL (pre-existing) |
| `make validate-todo` | 9 файлов, 0 error(s), **3 warning(s)** — те же pre-existing (`assignee` у agent-frameworks, `pr` у agent-frameworks и coding-agents); файл задачи ✓ |
| `make md-links` | ✓ **613** markdown-файлов (608 в HEAD + 3 новых файла набора + отчёт 15-18 + fix-отчёт), «All internal links valid» |
| `make validate-language` | warning-mode: **20** файлов выше порога — **все** `docs/releases/*`; ни один файл набора (summary, fx-comparison, отчёты 15-05/15-25, файл задачи, эпик) в списке не значится |
| Секреты (шаблоны `ghs_`/`ghp_`/`sk-`/`AIza`/`xox*`/PEM/JWT + значения) | ✓ 0 совпадений в 6 файлах набора; встречаются только имена переменных (`AI_GATEWAY_API_KEY`, `GEMINI_API_KEY`, `VERCEL_OIDC_TOKEN`, `FX_HOME`, `FX_AUTO_UPGRADE`) и JSON-поля |
| Смешанные алфавиты (скан всех слов) | ✓ единственное совпадение — цитата исправленной опечатки в fix-отчёте; в артефактах трека чисто (кроме pre-existing O-10 в файле задачи) |
| Внешняя сверка цифр N-5 | ✓ лендинг `~6mb` / `7.54mib` / `Safari 27+` / `Chrome`; GitHub API: v0.0.21 tarball 8 296 614 Б (7.91 МиБ), v0.0.18 — 5 167 171 Б (4.93 МиБ) |
| PHPUnit / Psalm | не требуются: изменения только в `docs/` и `todo/` — исключение 1 [AGENTS.md](../../../../AGENTS.md) |
| Git | ✓ коммитов, пушей и merge нет; набор не изменён этим проходом — дописан только этот раздел отчёта |

### 9.9. Что требуется для апрува

1. **R-3** — одна строка [deepseek-harness-comparison.md:231](../../../research/coding-agents/deepseek-harness-comparison.md): обновить позиции (#5/#6) или убрать их. Альтернатива — оформить осознанное отступление записью в файле задачи.
2. **N-7** — поправить счётчики в записи Change History (9 строк §5.1, 3 пункта §5.3).
3. **O-8…O-11** — на усмотрение тимлида, блокирующими не считаю.
4. Регламент прежний: заполнить `pr:`, перевести задачу в `done`, перенести файл в `todo/done/` — до запроса апрува; merge — только по явному подтверждению пользователя.

**Что я делал и чего не делал в этом проходе:** перечитал diff `docs/research/coding-agents-summary.md` и файла задачи, полный текст `fx-comparison.md` (все разделы, включая правки N-3…N-6) и отчёт 15-05; пересчитал все проценты и числители §5.1/§5.3, сверил их с таблицами К1–К10 и со списками имён; проверил, что знаменателей 22/23/24 не осталось; выполнил поиск устаревших ссылок на позиции по `docs/research/` и `todo/` (нашёл R-3); заново выгрузил GitHub API и лендинг для N-5; прогнал `todo-md validate`, `md-links`, `validate-todo`, `validate-language`, скан секретов и смешанных алфавитов. **Реализацию набора не менял, коммитов и пушей не делал, новых файлов не создавал** — дописан только этот раздел в существующий отчёт.

---

## 10. Верификация второго прохода

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend_puaro)
**Дата:** 2026-12-21, окно проверки 08:36–08:44 UTC (15:36–15:44 +07)
**Объект:** исправления второго прохода, заявленные в [fix-отчёте аналитика, раздел «Второй проход»](../system-analyst/2026-12-21_15-25_fx-coding-agent-review-fixes.md), к вердикту §9: [deepseek-harness-comparison.md](../../../research/coding-agents/deepseek-harness-comparison.md) (+2/−2) и [файл задачи](../../../../todo/done/TASK-research-fx-coding-agent.todo.md) (Change History, +2 записи)
**Задача:** TASK-research-fx-coding-agent
**Состояние дерева:** `HEAD` = `071393fa`, ветка `task/research-coding-agents-batch`, коммитов и PR нет, набор остаётся незакоммиченным. Во втором проходе изменились **только два** файла (`mtime` 15:37); [сводная таблица](../../../research/coding-agents-summary.md) и [fx-comparison.md](../../../research/coding-agents/fx-comparison.md) — 15:25, эпик — 15:10. То есть артефакты, проверенные в §9, вторым проходом не переписывались.

### 10.1. Вердикт

**APPROVE.**

| Что проверялось | Итог |
| :--- | :--- |
| R-3 — позиции рейтинга в таблице аналогов dsh | ✅ закрыто |
| Сопутствующая правка «кандидат в топ-5» | ✅ принято, дефект реальный |
| N-7 — счётчики правок в Change History | ✅ закрыто |
| Остатки сломанных позиций рейтинга | ✅ в живых документах трека не осталось |
| Регрессии по R-1, R-2, N-1…N-6 | ✅ нет (артефакты не тронуты, spot-check пройден) |
| Секреты, смешанные алфавиты | ✅ 0 новых |
| `todo-md validate`, `md-links`, `validate-todo` | ✅ зелёные |

Блокирующих замечаний — 0, нитов — 0. Наблюдения O-12…O-14 (раздел 10.9) блокирующими не считаю.

**Оговорка о собственной точности.** Grep-развёртка исполнителя оказалась шире моей из §9.5: она нашла ещё одно сломанное позиционное утверждение — «кандидат в топ-5» в [:249](../../../research/coding-agents/deepseek-harness-comparison.md), — которого мой поиск по `(#N)`/`#N` не увидел, потому что в нём нет знака решётки. Находка верна (проверка в 10.3), развёртка §9.5 была неполной. Фиксирую явно: замечание второго прохода не «придумано исполнителем», а закрывает мой пробел.

### 10.2. R-3 — закрыто

| Что проверял | Факт в дереве | Статус |
| :--- | :--- | :--- |
| Заголовок таблицы «Сравнение с ближайшими аналогами» [:231](../../../research/coding-agents/deepseek-harness-comparison.md) | пустая ячейка, `**dsh**`, `omp`, `Pi`, `Deep Agents`, `OpenCode` — позиций нет | ✅ выбран второй из двух допустимых в §9.5 вариантов (устойчив к следующей перенумерации) |
| Структура таблицы не поехала | все 10 строк таблицы имеют ровно по 6 ячеек, как и разделитель (проверено подсчётом разделителей строк) | ✅ |
| Имена аналогов сохранены | omp, Pi, Deep Agents, OpenCode — тот же набор, что был до правки | ✅ ресёрч не затронут |
| Утверждение fix-отчёта об актуальных позициях | omp #1 [:26](../../../research/coding-agents-summary.md), Pi #2 [:27](../../../research/coding-agents-summary.md), Deep Agents #5 [:30](../../../research/coding-agents-summary.md), OpenCode #6 [:31](../../../research/coding-agents-summary.md) | ✅ 1:1 с Частью 1 |
| Оценки в строках таблицы (К1/К4/К5/К6/К7/К9, субагенты, стабильность) | не изменялись — правка ограничена заголовком (word-diff, раздел 10.6) | ✅ |
| Прочие позиционные утверждения в этом файле | `топ` — 1 совпадение и оно внутри слова «топиком» (`dsh-plugin`); `рейтинг` — 0; `позици` — 9 строк, все внутри слова «композиция» | ✅ позиционного смысла не осталось |

Живая проверка проблемы (для протокола): до правки `#4`/`#5` указывали на Deep Agents и OpenCode, а после вставки fx на #4 эти номера стали означать fx/Deep Agents — то есть две из четырёх позиций были ложными. Сейчас номеров в файле нет вовсе, поэтому класс дефекта закрыт не «подстановкой верных цифр», а удалением зависимости от нумерации.

### 10.3. Сопутствующая правка «топ-5» — принято

| Что проверял | Факт | Статус |
| :--- | :--- | :--- |
| Диагноз дефекта | до fx «потенциально выше OpenCode» = #5 = топ-5; после вставки fx на #4 OpenCode стал #6, значит «выше OpenCode» = #6, и «кандидат в топ-5» начало противоречить самому себе | ✅ диагноз верен |
| Что именно убрано | [:249](../../../research/coding-agents/deepseek-harness-comparison.md): «(кандидат в топ-5, потенциально выше OpenCode: …)» → «(потенциально выше OpenCode: …)» | ✅ удалён только позиционный квантификатор |
| Содержательная часть сохранена | «К3–К5/К8–К10 сильнее при равной сумме 26» — на месте; вывод не ослаблен | ✅ |
| «omp #1 / Pi fallback» не тронут | omp #1 и Pi #2 — актуальны [:26–27](../../../research/coding-agents-summary.md) | ✅ корректно оставлено |
| Согласованность с примечанием сводной таблицы | [:60](../../../research/coding-agents-summary.md) — «при равной сумме 26 с OpenCode dsh ниже из-за developer preview»; [:249](../../../research/coding-agents/deepseek-harness-comparison.md) — «потенциально выше после пересмотра вердикта»; это разные условия, противоречия нет | ✅ |

### 10.4. N-7 — закрыто

| Что проверял | Факт | Статус |
| :--- | :--- | :--- |
| Запись Change History 15:25 [:137](../../../../todo/done/TASK-research-fx-coding-agent.todo.md) | «счётчики §5.1/§5.3 пересчитаны на знаменатель 25 с fx (**9 строк §5.1**, включая устранение знаменателей 22/23, и **3 пункта §5.3**)» | ✅ цифры исправлены |
| Фактическое число строк §5.1 | ровно 9 изменённых строк [:463–471](../../../research/coding-agents-summary.md): Agent Skills, AGENTS.md, `.agents/skills/`, JSON/JSONL/RPC, Ephemeral, `--append-system-prompt`, CLI-фильтрация, Стоимость в $, native subagents | ✅ 9 |
| Фактическое число пунктов §5.3 | 3 пункта [:483–491](../../../research/coding-agents-summary.md): 2 (80%), 3 (17 из 25), 6 (11 из 25, 44%) | ✅ 3 |
| Утверждение «в fix-отчёте числа были верны с первого прохода» | таблица N-1 fix-отчёта содержит 12 строк (9 §5.1 + 3 §5.3), «Изменённые файлы» — «§5.1 — 9 строк, §5.3 — 3 пункта» | ✅ подтверждено |
| Новая запись 15:36 [:138](../../../../todo/done/TASK-research-fx-coding-agent.todo.md) | описывает R-3, сопутствующую правку «топ-5», N-7 и прогоны; сверенные факты (позиции omp #1 / Deep Agents #5 / OpenCode #6, «#22» = строка append-only таблицы «Детальные отчёты») совпадают с деревом | ✅ трассировка полна |
| Валидность «#22» | dsh — строка 22 таблицы «Детальные отчёты» [:533](../../../research/coding-agents-summary.md); fx добавлен 25-й строкой, нумерация append-only, сдвига нет | ✅ |

### 10.5. Остатки сломанных позиций — независимая развёртка

Искал сам, не доверяя таблице fix-отчёта; развёртка по всему репозиторию, не только по `docs/research/coding-agents/`:

| Область | Найдено | Классификация |
| :--- | :--- | :--- |
| `(#N)` в `docs/research/coding-agents/` | 0 вхождений | ✅ чисто |
| `#N` в `docs/research/coding-agents/` | dsh [:8](../../../research/coding-agents/deepseek-harness-comparison.md) «стадия 1l, строка #22», [:268](../../../research/coding-agents/deepseek-harness-comparison.md) «Снапшот #22», [:279](../../../research/coding-agents/deepseek-harness-comparison.md) «в ресерче #22», [:249](../../../research/coding-agents/deepseek-harness-comparison.md) «omp #1»; hermes [:24](../../../research/coding-agents/hermes-agent-comparison.md)/[:75](../../../research/coding-agents/hermes-agent-comparison.md) «slot #1 в system prompt»; omp [:335](../../../research/coding-agents/omp-comparison.md) «Сводный ранг: #1 среди 18 исследований» | «#22» — номер исследования и строка append-only таблицы (валидно); «omp #1» актуален; «slot #1» — не рейтинг; omp-ранг — pre-existing O-9 |
| `топ`/`топ-5`/«место N»/«ранг N» по треку | dsh — 0 позиционных; `hax-comparison.md:359` «топ plain-text fallback-кандидат» — качественная характеристика без номера | ✅ |
| `docs/research/framework-comparisons/`, `agent-frameworks-summary.md` | `(#21)` Kilo, `(#22)` OpenCode и др. | нумерация **другого** трека; сверил по его сводной таблице — Kilo #21 [:41](../../../research/agent-frameworks-summary.md), OpenCode #22 [:42](../../../research/agent-frameworks-summary.md): ✅ совпадает |
| [сводная таблица трека](../../../research/coding-agents-summary.md) | `#4` ([:4](../../../research/coding-agents-summary.md), [:54](../../../research/coding-agents-summary.md), [:566](../../../research/coding-agents-summary.md)), `#5` ([:54](../../../research/coding-agents-summary.md)), `#1` ([:546](../../../research/coding-agents-summary.md)), `#22` ([:62](../../../research/coding-agents-summary.md)) | все актуальны: fx #4 [:29](../../../research/coding-agents-summary.md), Deep Agents #5 [:30](../../../research/coding-agents-summary.md), OpenCode #6 [:31](../../../research/coding-agents-summary.md), dsh #7 [:32](../../../research/coding-agents-summary.md) — ✅ |
| `warp-agent-comparison.md:603` | `#400` — идентификатор GitHub-дискуссии | ✅ не позиция |
| `todo/done/TASK-research-deepseek-harness.todo.md:29` | «Deep Agents (#4)», «OpenCode (#5)» | исторический артефакт выполненной задачи — не переписывается (O-13) |
| Отчёты в `docs/agents/reports/` | цитата старого заголовка в §9.5 настоящего отчёта и в fix-отчёте ([раздел «Второй проход»](../system-analyst/2026-12-21_15-25_fx-coding-agent-review-fixes.md)) | трассировочные артефакты ревью, так и должно быть — ✅ |

### 10.6. Регрессии: контроль по закрытым замечаниям и по структуре

| Контроль | Как проверено | Результат |
| :--- | :--- | :--- |
| Объём второго прохода | `git diff --word-diff` по dsh: ровно две правки (заголовок таблицы, «топ-5»); иных изменений в файле нет | ✅ |
| Артефакты первого прохода не переписаны | `mtime`: summary и fx-comparison — 15:25, эпик — 15:10 (до второго прохода) | ✅ |
| R-1 (примечания без позиций) | [:58](../../../research/coding-agents-summary.md), [:60](../../../research/coding-agents-summary.md) — имён без номеров; `#22` сохранён только с явной атрибуцией таблицы «Детальные отчёты» [:62](../../../research/coding-agents-summary.md) | ✅ как в §9.2 |
| R-2 (сноска `*`) | [:56](../../../research/coding-agents-summary.md) — два значения (9/10 и 8/10) со ссылками; строка «Детальные отчёты» [:566](../../../research/coding-agents-summary.md) — `8/10 (#4)` | ✅ как в §9.2 |
| N-1 (счётчики §5.1/§5.3) | spot-check арифметики: 20/25=80%, 17/25=68%, 16/25=64%, 7/25=28%, 4/25=16%, 5/25=20%, 6/25=24%, 13/25=52%; §5.3 — 80% / 17 из 25 / 11 из 25 (44%) | ✅ пересчёт верен |
| Рейтинг не пересортирован | fx #4, Deep Agents #5, OpenCode #6, dsh #7 — совпадает с §9.4 | ✅ |
| Markdown-структура | таблица аналогов — 6 ячеек в каждой строке; блок примечаний Части 1 целостен ([:52](../../../research/coding-agents-summary.md), [:54](../../../research/coding-agents-summary.md), [:56](../../../research/coding-agents-summary.md), [:58](../../../research/coding-agents-summary.md), [:60](../../../research/coding-agents-summary.md), [:62](../../../research/coding-agents-summary.md)); пустая строка [:55](../../../research/coding-agents-summary.md) была и до набора (`git show HEAD:…`) | ✅ регрессий нет |
| Front matter задачи | `status: review`, `pr:` пуст, `started`/`assignee`/`branch` заполнены — как в §9 | ✅ не менялось |

### 10.7. Безопасность и гигиена

| Проверка | Результат |
| :--- | :--- |
| Секреты: шаблоны `ghs_`, `ghp_`, `github_pat_`, `sk-…`, `AIza…`, `xox*`, PEM, JWT | 0 совпадений в 6 файлах набора |
| Длинные base64/hex-блоки (возможная утечка) | совпадения только внутри URL и технических строк (`…/status/2116857257245987236`, пути `harness/blob/master/docs/…`) — значений секретов нет |
| Смешанные алфавиты (скан всех слов) | 2 совпадения: pre-existing «концise» в [задаче :71](../../../../todo/done/TASK-research-fx-coding-agent.todo.md) (O-10) и цитата исправленной опечатки «сar» в fix-отчёте [:62](../system-analyst/2026-12-21_15-25_fx-coding-agent-review-fixes.md); новых нет |
| Уязвимости | поверхность отсутствует: изменения только в `docs/` и `todo/`, кода нет |

### 10.8. Прогоны проверок (независимо, 2026-12-21 08:36–08:44 UTC)

| Команда | Результат |
| :--- | :--- |
| `php vendor/bin/todo-md validate TASK-research-fx-coding-agent` | ✓ `Validated 1 file(s): 0 error(s), 0 warning(s)` |
| `php vendor/bin/todo-md validate EPIC-research-coding-agents-comparison` | 0 error(s), 1 warning — `pr` не URL (pre-existing, front matter эпика не менялся) |
| `make validate-todo` | 9 файлов, 0 error(s), **3 warning(s)** — те же pre-existing (`assignee` у agent-frameworks, `pr` у agent-frameworks и coding-agents); файл задачи ✓ |
| `make md-links` | ✓ **613** markdown-файлов, «All internal links valid» |
| `make validate-language` | warning-mode: **20** файлов выше порога — все pre-existing (`docs/releases/*`, `pi-native-rendering/SKILL.md`, один retro); ни один файл набора в списке не значится |
| Секреты и смешанные алфавиты | ✓ 0 новых (см. 10.7) |
| PHPUnit / Psalm | не требуются: изменения только в `docs/` и `todo/` — исключение 1 [AGENTS.md](../../../../AGENTS.md) |
| Git | ✓ коммитов, пушей и merge нет; набор не изменён — дописан только этот раздел |

### 10.9. Наблюдения (не блокируют)

- **O-12. Формулировка про «записи не переписывать».** Fix-отчёт [:128](../system-analyst/2026-12-21_15-25_fx-coding-agent-review-fixes.md) поясняет: «Запись исправлена на фактические значения; по регламенту «записи не переписывать» коррекция зафиксирована отдельной новой записью Change History (15:36)». Факт: запись 15:25 в дереве уже содержит исправленные «9 строк §5.1 / 3 пункта §5.3», и дополнительно добавлена запись 15:36. Регламент — [todo/AGENTS.md:152](../../../../todo/AGENTS.md): «Записи не удалять и не переписывать — добавлять только новые». Нарушения нет: вся Change History этой задачи (три записи) добавлена в том же незакоммиченном наборе, опубликованная история не переписана. Но ссылку на правило как обоснование правки на месте лучше заменить на «правка в пределах незакоммиченного набора + отдельная запись 15:36 для трассировки» — иначе следующая роль прочтёт это как разрешение редактировать записи журнала.
- **O-13. Исторический артефакт в `todo/done/`.** [TASK-research-deepseek-harness.todo.md:29](../../../../todo/done/TASK-research-deepseek-harness.todo.md) содержит «Deep Agents (#4)», «OpenCode (#5)» — состояние рейтинга на 2026-08-16, до fx. Классификацию исполнителя принимаю: это архив выполненной задачи, состояние на дату, переписывать не следует; область R-3 была `docs/research/`, живые документы приведены.
- **O-14. Pre-existing, вне второго прохода.** Не закрыты и не должны были закрываться здесь: O-9 ([omp-comparison.md:335](../../../research/coding-agents/omp-comparison.md) «#1 среди 18 исследований»), O-10 («концise» в [задаче :71](../../../../todo/done/TASK-research-fx-coding-agent.todo.md) — строка правилась чекбоксом, опечатка осталась; правка в одну букву, дешевле всего сделать в этом же PR), O-11 (эпик «Все 21 индивидуальное research-исследование» [:168](../../../../todo/EPIC-research-coding-agents-comparison.todo.md), chore-задача не создана).

### 10.10. Что требуется перед апрувом/мержем

1. Блокирующих правок **нет** — набор готов к PR-процедуре.
2. Регламент: заполнить `pr:` полным URL, перевести задачу в `done`, перенести файл в `todo/done/`, обновить ссылку в эпике; затем запрос апрува.
3. `merge` — только по явному подтверждению владельца; пушить PR-ветку — только по [безопасному HTTPS-рецепту](../../../../docs/guide/agent-identity.md).
4. O-12…O-14 — на усмотрение тимлида; O-10 (опечатка) рекомендую закрыть в этом же PR одной правкой.

**Что я делал и чего не делал в этом проходе:** проверил второй проход независимо — `git diff` и `git diff --word-diff` по [deepseek-harness-comparison.md](../../../research/coding-agents/deepseek-harness-comparison.md) (ровно две правки), Change History файла задачи, содержимое fix-отчёта (раздел «Второй проход»), структуру таблицы и блока примечаний; сделал собственную grep-развёртку по всему репозиторию (`(#N)`, `#N`, «топ», «место/ранг/позиция» с числами) и классифицировал каждое вхождение; пересчитал счётчики §5.1/§5.3 и проценты; сверил `mtime` файлов, чтобы убедиться, что артефакты первого прохода не переписаны; прогнал `todo-md validate` (задача и эпик), `md-links`, `validate-todo`, `validate-language`, скан секретов и смешанных алфавитов. Внешние источники в этом проходе **не выгружал** — второй проход не менял ни одного внешнего факта (только внутреннюю нумерацию и запись журнала). Реализацию набора **не менял**, коммитов и пушей не делал, новых файлов не создавал — дописан только этот раздел в существующий отчёт.
