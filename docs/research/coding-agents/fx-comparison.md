# fx (Vercel Labs) — Исследование для интеграции как сабагент

**Роль:** Аналитик (Шерлок)
**Дата:** 2026-12-21
**Объект:** fx v0.0.21 (`vercel-labs/fx`, Zig, Apache-2.0, ≈4.4k★ GitHub; сайт [fx.sh](https://fx.sh/))
**Задача:** TASK-research-fx-coding-agent · Эпик: EPIC-research-coding-agents-comparison (evergreen; исследование №25 по его методологии)

---

## Сводка

fx — это **минималистичный CLI-агент кодинга, написанный на Zig** и собранный в один статический нативный бинарник (без рантайма; установочный tarball ≈8.3 МБ (7.9 МиБ), распакованный бинарник ≈18.4 МБ (17.6 МиБ)). Заявление README — «Tiny, open, embeddable, native coding agent»; статус — **experimental**: релизы 0.0.x, «any release can change or remove commands, flags, settings, saved-data formats, and the libfx API» (страница Stability). Дата снапшота: 2026-12-21; версия v0.0.21 (релиз 2026-12-18). Важно: постановка задачи упоминала v0.0.18 — за время от постановки вышли v0.0.19–v0.0.21, оценка выполнена по v0.0.21.

Ключевые факты, проверенные в песочнице (бинарник v0.0.21 linux-x86_64, без ключей провайдеров):

- CLI-поверхность полная и машиночитаемая: `fx ask --help` раскрыл все флаги, включая `--system`, `--json`, `--stream-events`, `--no-save`, `--timeout`, `--resume`, `--quiet`.
- `fx ask --json` без ключей завершается **структурированной JSON-ошибкой** `{"error":"MissingCredentials","exit_code":1,...}` — чистый контракт отказа, удобный для wrapper-скрипта.
- `fx status --json` отдаёт конфигурацию и рантайм (модель, auth, permission_mode, workspace, fx_home, mcp) одним JSON-объектом.
- `.agents/skills/` нашего проекта fx реально просканировал: `fx doctor skills` увидел оба скилла-симлинка; симлинк внутрь workspace (`become-role`) загрузился, симлинк наружу (`knowledge-extraction`) помечен предупреждением с готовым fix-подсказом — ровно по задокументированному правилу symlink-авторитетов.

Декларация сайта о «компактных tool-схемах» подтверждается документацией механизмом `toolbox`: вместо отправки всех скиллов и MCP-схем каждым запросом агент получает один инструмент-меню и открывает/ищет нужное по требованию (lazy loading (ленивая загрузка)); это же экономит контекст и сохраняет кэш промпта.

| Паспорт | Значение |
|---------|----------|
| Язык / рантайм | Zig; один статический бинарник (macOS/Linux, x86_64+arm64) |
| Лицензия | Apache-2.0 |
| Звёзды GitHub | ≈4.4k; форки ≈516; открытых issues ≈532 (2026-12-21) |
| Создан / активность | 2026-08-11 / пуш 2026-12-21 (активная ежедневная разработка) |
| Версия | v0.0.21 (2026-12-18); каналы stable/dev (dev-сборки ≈каждые 30 минут) |
| Статус | Experimental: «Use at your own risk», ломающие изменения в каждом релизе (раздел Breaking Changes в changelog) |
| Провайдеры | AI Gateway (Vercel, OAuth/API-key), Google (план AI Ultra / Gemini API key), Codex (подписка ChatGPT), Grok (подписка) + custom connections (openai-chat-completions, openai-responses, anthropic-messages) |
| Локальные модели | ✅ Ollama, vLLM, LM Studio — через custom connections (HTTPS везде, кроме loopback) |
| Скиллы | SKILL.md (agentskills.io); `.fx/skills/`, `.agents/skills/` (+ пользовательские корни) |
| Контекстные файлы | AGENTS.md (CWD + walk-up + вложенные) + `~/.fx/AGENTS.md` |
| Поверхности | интерактивная оболочка; `fx ask` (one-shot, JSON/JSONL); `fx acp` (ACP-сервер); libfx (JS SDK: native addon + WASM) |
| Платформы | macOS, Linux; Windows — только через WASM-fallback libfx |

---

## Критерий 1. Системный промпт (акцент задачи)

### Возможности

| Механизм | Поведение |
|----------|-----------|
| `fx ask --system <text>` (CLI) | **Замена** встроенного системного промпта на один запрос. Контракт из `--help`: «--system replaces only the built-in base prompt for this request; tool, skill, project, and runtime context still apply» — то есть AGENTS.md, скиллы и инструменты продолжают действовать. |
| Append через CLI | ❌ Флага вида `--append-system-prompt` нет (проверено по полному `fx ask --help`). |
| Файловая замена | ✅ Agent profile: `~/.fx/agents/<name>/prompt.md` (до 256 КиБ) + `"prompt": "replace"` в `profile.json` — заменяет системный промпт, в т.ч. под встроенными именами (`main`, `agent`). |
| Файловое дополнение | ✅ Тот же `prompt.md` c `"prompt": "append"` (значение по умолчанию). |
| ACP | ✅ Дополнение через `systemPrompt` в `session/new` (append-only, лимит 64 КиБ). |
| libfx | ✅ Параметр `instructions` в `createFxAgent()` и на уровне сессии. |

### Критическое ограничение для headless-интеграции

Флаг `--profile` принимают **только интерактивные сессии**: в документации CLI commands прямо сказано, что для `ask`, `pr`, `issue`, `acp` агент-флаги профилей дают ошибку. Значит, для сабагент-запуска роль инжектируется через `fx ask --system "<текст роли>"` (замена базового промпта; проектный контекст подмешивается из AGENTS.md) — функционально эквивалентно паре `--system-prompt`+`--append-system-prompt` у Pi, но за один флаг: wrapper собирает строку промпта сам. Append-on-top-of-default для one-shot недоступен; append возможен только через профили (не для `ask`) и через ACP `sessionPrompt`.

### Сравнение с Pi

| Возможность | Pi | fx |
|-------------|-----|-----|
| Полная замена (CLI) | `--system-prompt <text>` ✅ | `fx ask --system <text>` ✅ |
| Дополнение (CLI) | `--append-system-prompt <text>` ✅ | ❌ Нет |
| Файловая замена | `.pi/SYSTEM.md` | Профиль `prompt.md` + `"prompt": "replace"` ✅ (но не для `ask`) |
| Файловое дополнение | `.pi/APPEND_SYSTEM.md` | Профиль `prompt.md` + `"prompt": "append"` ✅ (но не для `ask`) |

### Оценка: ⚠️ Частичная поддержка

Три из четырёх механизмов (CLI-замена, файловые замена и дополнение) — это сильнее, чем у hax (только env) и Codex (только config), но отсутствует per-request append-флаг — именно им пользуется наш канонический wrapper (`--append-system-prompt "Возьми на себя роль из файла"`). Компенсация тривиальна (конкатенация в `--system`), поэтому блокером не является, но по классу — ⚠️, самый сильный ⚠️ в когорте.

---

## Критерий 2. Промпт агента / Роль

### Подход — agent profiles как роли первого класса

| Механизм | Поведение |
|----------|-----------|
| Agent profile | Папка `~/.fx/agents/<name>/` или `.fx/agents/<name>/` (проектный): `profile.json` (до 64 КиБ) + `prompt.md`. Поля: `description` (виден главному агенту при выборе профиля для сабагента), `tools` (с `"*"`/`"!name"`), `mcp_servers`, `permission_mode`, `model`, `effort`, `prompt: append\|replace`. |
| Запуск в роли | `fx --profile reviewer` — вся сессия в профиле. **Только интерактивно**; `fx ask` профили не принимает. |
| Сабагенты в профиле | Главный агент знает имена/описания всех профилей и стартует сабагента в нужном по имени; сабагент наследует то, что профиль задал, остальное — от родителя. Ограничение безопасности: проектный профиль не может задать `permission_mode` (fx игнорирует ключ, чтобы клонированный репозиторий не ослаблял режим); сабагент работает в строгом из двух режимов. |
| Изоляция | ✅ У сабагента собственная беседа; вложенность максимум 2 уровня; запрет внутренних сабагентов — `["*", "!subagent"]`. Worktree-изоляции git нет (в отличие от omp `task`). |
| Роли в headless | Только через `fx ask --system` (замена). Профили и нативные subagents в one-shot-режиме недоступны напрямую, но `fx ask` дожидается сабагентов, которых запустил сам агент, и отчитывается по ним в JSON (`subagents[]`). |

Пример из документации — профиль ревьюера «только чтение» (`tools: ["read_file", "glob_files", "grep_files"]`) — точно наш паттерн роль-как-ограниченный-инструментарий.

### Оценка: ⚠️ Частичная поддержка

Механизм ролей богатый (профили = роль в терминах инструментов/модели/промпта/режима), но не доступен из headless-запуска: `--profile` интерактивен. Для нашего сценария (запуск роли через wrapper) роль задаётся `--system`-замена; для интерактивных сценариев профили полноценны. По классу — как Deep Agents (роль через конфиг/промпт, а не через флаг one-shot-запуска).

---

## Критерий 3. Скиллы

### Поведение

| Аспект | Поведение |
|--------|-----------|
| Формат | ✅ `SKILL.md` (agentskills.io): YAML-заголовок `name` + `description`, инструкции телом. Без `name` в заголовке скилл не грузится. |
| CLI-управление | ✅ `/skills install <repo> --skill <name>` (Git URL, `owner/repo`, skills.sh, `npx skills add`), `/skills create`, `/skills remove`, `/skills show`, `/skills path`; модель может ставить скиллы через инструмент `install_skill` (по permission-правилам). Per-run фильтра (`--skill <path>`/`--no-skills`) нет. |
| Загрузка | ✅ Ленивая: модель видит имена и описания; полные инструкции уходят с ходом, который вызвал скилл, и кэшируются в нём («Named skills send their full instructions with the turn that invokes them»). |
| Per-role наборы | ⚠️ Прямой настройкой «этому профилю — эти скиллы» нет; гейтинг через `tools` профиля: `skill` (только открывать), `toolbox` (искать/открывать/запускать), `["*", "!skill"]` (запрещает чтение скиллов). |

### Расхождение источников (зафиксировано)

Страница Skills в `llms-full.txt` (помечена v0.0.21) перечисляет в корнях обнаружения также `.opencode/skills/`, `.codex/skills/`, `.claude/skills/`, `.claw/skills/`. Но README и changelog v0.0.21 (Breaking Changes) говорят обратное: «fx no longer loads skills from other tools' folders or a bare `skills/` directory, so move them to `.fx/skills` or `.agents/skills`». Для интеграции существенно только совпадающее в обоих источниках: `.fx/skills/`, `.agents/skills/` и пользовательские `~/.fx/skills/`, `~/.agents/skills/` — именно они официально поддержаны в v0.0.21.

### Оценка: ✅ Полная поддержка

Стандарт SKILL.md + CLI-установка + ленивая загрузка: по сумме сильнее Crush (✅ без CLI) и OpenCode (⚠️ без CLI), при отсутствии per-run фильтра — как omp (там тоже фильтр через config, не через флаг).

---

## Критерий 4. AGENTS.md (контекстные файлы)

### Поведение

| Механизм | Поведение |
|----------|-----------|
| Проектный | `AGENTS.md` из CWD; для проектов под домашней директорией — walk-up по родителям до home (не включая). Вложенные `AGENTS.md` подгружаются для своей папки при первом обращении инструмента к ней; при конфликте побеждает ближайший к файлу. |
| Личный | `~/.fx/AGENTS.md` или `$FX_HOME/AGENTS.md` (можно симлинк в dotfiles). Промпты пользователя приоритетнее инструкций. |
| CLAUDE.md | ❌ Автоматически не читается; допустим только как цель симлинка рядом (symmetry: «a `CLAUDE.md` beside it» — линк должен вести внутрь своей папки). |
| Бюджеты | Файл ≤64 КиБ (обрезка по последней полной строке), суммарно ≤128 КиБ (лишние файлы отбрасываются: сначала личные, потом ближайшие к работе), максимум 32 папочных AGENTS.md за раз. |
| Отключение | ✅ `context: false` в `.fx.json` проекта или в `~/.fx/settings.json`. |
| Динамика | По changelog 0.0.21: горячая перезагрузка (hot-reload) изменений AGENTS.md на следующем ходе без рестарта; при задаче через несколько репозиториев fx использует AGENTS.md каждого проекта. Отдельный механизм (docs, страница Additional workspaces): дополнительные директории (additional workspaces) не подгружают свои AGENTS.md и конфигурацию — обрабатывается только основная workspace. |

### Оценка: ✅ Полная поддержка

Автообнаружение + walk-up + вложенность + личный уровень + бюджеты + явное отключение — полный набор, из исследованных агентов сопоставимо с omp/Pi/hax.

---

## Критерий 5. Стандартная папка `.agents/skills/`

### Поведение и живая проверка

| Локация | Статус |
|---------|--------|
| `.agents/skills/` (проект) | ✅ автосканирование — **проверено в песочнице** на нашем репозитории |
| `~/.agents/skills/` (личная) | ✅ (README: «the shared folders of the Agent Skills standard») |
| `.fx/skills/`, `~/.fx/skills/` | ✅ штатные корни fx |
| Симлинки | Скилл-папка может быть симлинком, если ссылка разрешается **внутрь папки, содержащей корень** (workspace/home); расширение списка доверенных путей — `skill_symlink_authorities` в `~/.fx/settings.json` (до 32 абсолютных путей). Символы в `~/.fx/skills/` не следуются вовсе. |

Живое доказательство (2026-12-21, fx v0.0.21, `fx doctor skills` из корня task-orchestrator, `FX_HOME` изолирован):

```text
Skills
  ! skills     /home/dp/MyProjects/task-orchestrator/.agents/skills/knowledge-extraction
               was skipped: its link does not lead to a readable folder
               fix: repair or remove the link

0 ok · 1 warning · 0 failures
```

`become-role -> ../../docs/agents/skills/become-role` (разрешается внутри workspace) загрузился без замечаний; `knowledge-extraction -> ../../../../MyProjects/knowledge-extraction` (наружу) — пропущен с actionable-подсказкой. Правило документации воспроизведено точно; для подключения чужих каталогов предусмотрен `skill_symlink_authorities`.

Пояснение к счётчику: «0 ok · 1 warning» — это счётчик **проверок** doctor, а не число загруженных скиллов (у `doctor skills` одна проверка «skills»): «0 ok» означает «единственная проверка завершилась с одним предупреждением», а не «ни один скилл не загрузился» — `become-role` при этом загрузился. Контрольный прогон 2026-12-21 (изолированный workspace, один скилл-симлинк внутрь workspace, та же раскладка `become-role -> ../../docs/agents/skills/become-role`):

```text
Skills
  ✓ skills     every skill file loads

1 ok · 0 warnings · 0 failures
```

### Оценка: ✅ Полная поддержка

`.agents/skills/` поддержан и проверен на нашем реальном проекте; наши скиллы подключаются симлинком без конвертации (симлинк на каталог скиллов должен разрешаться внутри workspace — наш случай `../../docs/agents/skills/...` подходит; внешние ссылки — через `skill_symlink_authorities`).

---

## Критерий 6. Запуск как сабагент (JSON-режим) — главный акцент задачи

### CLI-surface (проверено по `fx ask --help` v0.0.21 и документации)

```bash
fx ask "задача"                       # one-shot: ответ Markdown -> stdout, диагностика -> stderr
fx ask --json "задача"                # один JSON-объект результата
fx ask --stream-events "задача"       # JSONL событий в stdout по мере выполнения
fx ask --no-save "задача"             # ephemeral: не создавать сессию
fx ask --resume last "продолжай"      # продолжить сессию headless
fx ask --timeout 60 --auto "задача"   # таймаут shell-команд + режим прав
printf "промпт\n" | fx ask            # промпт из stdin
```

### Контракт `--json` (один объект)

`output` (накопленный Markdown), `final_output` (финальный ответ или пусто), `exit_code`, `model`, `resolved_provider`, `session_id`, `steps`, `usage` (`input_tokens`, `output_tokens`, опционально `cache_read_tokens`/`cache_write_tokens`; null, если провайдер не отчитался), `tool_calls[]` (в v0.0.21: `call_id`, `name`, `arguments` с маскированием секретов, `started_at`, `ended_at`, `duration_ms`, `result` — первые 4096 байт с маркером обрезки), `subagents[]` (по каждому сабагенту `name`, `id`, `usage`), `recovery` (ретраи/причины), `error`, `notices`. `partial: true` при обрыве без финального ответа.

### Контракт `--stream-events` (JSONL)

| Событие | Поля |
|---------|------|
| `turn_start` | `session_id`, `model`, `provider` |
| `tool_start` | `call_id`, `name`, `target` (+ `arguments`, `started_at` в v0.0.21) |
| `tool_end` | `call_id`, `name`, `status` (`completed`/`failed`), `error` (+ `ended_at`, `duration_ms`) |
| `result` | полное содержимое `--json` (последняя строка) |

Текст ассистента отдельными событиями не стримится (только в `result`) — deltas нет, в отличие от Pi `--mode json`. Секреты в JSON/JSONL маскируются (безопасность v0.0.21). При SIGTERM fx сохраняет уже напечатанные `turn_start`/`tool_start`, не пишет `result` и выходит с кодом 143; SIGINT — 130.

### Ephemeral, таймауты, отказоустойчивость

- ✅ `--no-save` — без записи сессии (в JSON `session_id` пустой). **Caveat:** сабагенты требуют сохранённой сессии — «Subagents need a saved session, so a `--no-save` run can't start them»; для чистого one-shot без внутренних сабагентов это не мешает.
- ✅ `--timeout <seconds>` — лимит на каждую shell-команду; полный таймаут запуска — внешний `timeout`.
- ✅ Ретраи сетевых/провайдерных сбоев до 5 минут с отчётом в `recovery`; «нужен человек» (квота, лимит) — немедленный выход 1, а не зависание; `--prompt-permissions` разрешает Y/N-подтверждения только на TTY.
- ✅ ACP-сервер `fx acp` — полнофункциональный JSON-RPC 2.0 over stdio: `session/new|load|resume|close|list|prompt|cancel`, стрим обновлений (`agent_message_chunk`, `tool_call`/`tool_call_update`, `usage_update`), steering, append-only `systemPrompt`, отмена; ограничение — одна сессия и один промпт на соединение.

### Живая проверка без ключей (2026-12-21)

```text
$ fx ask --json --no-save "reply with the word ok"
{"output":"","final_output":"","exit_code":1,"model":"","resolved_provider":null,
 "session_id":"","steps":0,"tool_calls":[],"usage":{"input_tokens":null,
 "output_tokens":null},"error":"MissingCredentials","notices":[]}

$ fx ask --system "You are a test role" --stream-events --no-save "hi"
{"type":"result",...,"error":"MissingCredentials","notices":[]}
```

Флаги парсятся, контракт отказа структурированный, `--stream-events` даже ошибку заворачивает в событие `result` — pipe-friendly. Побочное подтверждение документации: fx предупреждает, что `https://`-прокси не поддерживает (только `http://` CONNECT).

### Сравнение с Pi

| Возможность | Pi | fx |
|-------------|-----|-----|
| JSONL-стрим | `--mode json` (события сообщений и инструментов, deltas) | `--stream-events` (turn/tool/result; без text deltas) |
| Один JSON-объект | — (стрим) | ✅ `--json` |
| Ephemeral | `--no-session` | `--no-save` (без сабагентов) |
| Таймауты | wrapper | `--timeout` (shell) + внешний |
| Токены в выводе | ✅ в JSONL | ✅ в `--json`/`result` |
| Editor-протокол | `--mode rpc`/ACP | ✅ ACP |
| Замена промпта в headless | ✅ оба флага | ✅ `--system` (замена; append нет) |

### Оценка: ✅ Полная поддержка

Полный headless-контракт: машиночитаемый результат + событийный JSONL + ephemeral + таймаут + resume + ACP + exit-коды + чистое разделение stdout/stderr. Пробелы против Pi: нет text deltas в стриме и нет append-промпта; против нашего wrapper-контракта (`watch-subagent.sh`): события `tool_start/tool_end/result` маппятся на наш адаптер тривиально, но это не Pi-схема 1-в-1 — нужен тонкий конвертер (как для любого не-Pi агента трека).

---

## Критерий 7. Токены и стоимость

| Механизм | Поведение |
|----------|-----------|
| `fx ask --json` → `usage` | ✅ `input_tokens`/`output_tokens` (+ `cache_read_tokens`/`cache_write_tokens`, когда провайдер отчитывается); только main-agent, хелперы и сабагенты отдельно (`subagents[].usage`); `$` в этом объекте нет (документировано). |
| `fx usage --json` | ✅ Spend, requests, токены по периодам `today/7d/month` с разбивкой по моделям (AI Gateway); Google AI Ultra — остаток месячной квоты (`google.remaining_percent`); Codex/Grok — лимиты плана и сброс. |
| `fx credits --json` | ✅ Баланс AI Gateway (+ Token Pass: `token_pass_remaining`, `token_pass_resets_at`). |
| Прочее | Cache warming (продление кэша Claude через Gateway), `/usage` TUI с per-model деталями; стоимость доп. запросов (титулы, ревью auto-режима, компакция) документирована отдельно. |

### Оценка: ✅ Полная поддержка

Токены per-run в JSON (включая per-subagent) + spend/запросы/модели через `fx usage --json` — машинно извлекаемо на обоих уровнях; слабее omp/Pi только тем, что `$` не в том же объекте, что ответ (для wrapper некритично: телеметрия запускается отдельно).

---

## Критерий 8. Free tier / лицензия / BYOK / Ollama-LM Studio

| Аспект | Значение |
|--------|----------|
| Сам инструмент | Бесплатный, open source (Apache-2.0), без телеметрии («fx sends requests directly from your computer … collects no telemetry»); авто-апдейты отключаются (`FX_AUTO_UPGRADE=0`). |
| BYOK | ✅ Ключи через env: `AI_GATEWAY_API_KEY`, `GEMINI_API_KEY`, `VERCEL_OIDC_TOKEN`; custom connections — bearer из env или `.key`-файл профиля; маскирование секретов в JSON/ошибках. |
| Подписки | Codex (ChatGPT Plus/Pro/Business/Enterprise/Edu), Grok (SuperGrok/X Premium), Google AI Ultra (пилот), Vercel OAuth — всё опционально. |
| Локальные модели | ✅ Ollama/vLLM/LM Studio через custom connections (`auth: none`, loopback без HTTPS); метаданные моделей (context_window, efforts, supports_tool_use/vision) объявляются явно. |
| Free tier | У самого fx нет платных планов; стоимость определяется провайдером. Дефолтный путь (AI Gateway) требует ключа/кредитов Vercel — для zero-cost сценария использовать custom connection на локальную модель или OpenRouter/free-модели. |

### Оценка: ✅ Бесплатный инструмент + BYOK + локальные модели

---

## Критерий 9. Провайдеры и модели

| Провайдер | Auth | Примечание |
|-----------|------|------------|
| AI Gateway (`gateway`) | OAuth Vercel или API key | Каталог сотен моделей (в песочнице `fx models` без ключа отдал список **273 моделей**: anthropic, openai, google, deepseek, zai, moonshot…); routing `provider_order`/`provider_strict`; Token Pass; Ultrafast-тир |
| Google | План AI Ultra (OAuth) или `GEMINI_API_KEY` | Gemini-модели, effort-уровни |
| Codex | Подписка ChatGPT (`fx login codex`) | Модели Codex на лимитах плана |
| Grok | Подписка xAI (`fx login grok`) | Allowance плана |
| Custom connection | `auth: none` / bearer env / `command` | Любой endpoint: OpenAI Chat Completions, OpenAI Responses, Anthropic Messages → OpenRouter ✅, Ollama ✅, vLLM ✅, LM Studio ✅ |

Итого: 4 встроенных + неограниченные custom-соединения с детальной декларативной конфигурацией (лимиты, усилия, заголовки, таймауты, `fetch_models`). Смена провайдера: `/provider` в интерактиве, `--provider`/`FX_PROVIDER` per-run; внутри сессии переключение на ходу заявлено слабо (документация прямо не обещает switch mid-session — «switch provider в сессии» из постановки задачи подтверждения не нашёл).

### Оценка: ⚠️ Частичная поддержка

Через Gateway доступны «все провайдеры сразу», но это агрегатор Vercel (зависимость от внешнего сервиса по умолчанию), а native-интеграций типа «20+ встроенных провайдеров» у Pi/omp нет — остальное через ручные custom connections. По классу — как Warp Oz (несколько built-in + конфигурация), функционально покрывает все наши сценарии (BYOK + OpenRouter + локальные).

---

## Критерий 10. Лицензия

| Параметр | Значение |
|----------|----------|
| Лицензия | **Apache-2.0** (репозиторий и бинарник; THIRD_PARTY_NOTICES в комплекте) |
| Открытый код | ✅ Zig; сборка CI, публичные релизы с SHA-256 (`*.sha256` рядом с каждым asset) |
| Форк | ✅ |
| Vendor lock-in | ❌ Для инструмента нет: данные локальны (`~/.fx/`), телеметрии нет, провайдер выбирается (Gateway — не единственный путь). ⚠️ Дефолтный провайдер — сервис Vercel; нейтрализуется custom connections. |
| Зрелость | ⚠️ Experimental v0.0.x: «Use at your own risk»; ломающие изменения в каждом релизе (0.0.19–0.0.21 — по разделу Breaking Changes в каждом); авто-обновление в фоне (отключаемо); contract: старые имена флагов мигрируют с предупреждениями. |

### Оценка: ✅ Open source, Apache-2.0 — свободы максимум; caveat — нестабильный API до 1.0

---

## Вердикт

### ✅ Подходит (Score: 8/10)

Сумма по 10 критериям: **27/30** (К1⚠️ К2⚠️ К3✅ К4✅ К5✅ К6✅ К7✅ К8✅ К9⚠️ К10✅ = 2+2+3+3+3+3+3+3+2+3 = 27). Уровень Qwen Code (27/30) и Deep Agents (27/30) — сразу за парой Pi/OMP (30/30).

**База вердикта:** оба интеграционных блокера закрыты. К6 — полный headless-контракт (`--json` + `--stream-events` + `--no-save` + `--timeout` + ACP), проверен в песочнице вплоть до структурированного JSON-отказа без ключей. К1 — замена промпта на запрос есть (`--system`); отсутствующий append-флаг компенсируется конкатенацией в wrapper. К5 проверен на нашем реальном репозитории.

### Причины, почему не 10/10

| # | Проблема | Влияние |
|---|----------|---------|
| 1 | Нет `--append-system-prompt` | Роль в headless — через `--system`-замена; append доступен только в профилях (не для `ask`) и ACP. Компенсируется wrapper'ом. |
| 2 | `--profile` не работает с `fx ask` | Богатая система ролей (профили) недоступна из headless-запуска; per-run роль = только `--system`. |
| 3 | Провайдеры: 4 built-in + агрегатор Gateway | Без Vercel-агрегатора — ручные custom connections; меньше «из коробки», чем Pi/omp. |
| 4 | Experimental 0.0.x | Ломающие изменения каждый релиз; флаги/форматы могут поменяться к моменту интеграции — фиксировать версию и дельта-обновлять по прецеденту ZCode. |

### Сильные стороны (для интеграции и заимствования)

1. **Лучший в треке машиночитаемый one-shot контракт**: `--json` с usage/tool_calls/subagents + `--stream-events` JSONL + структурированные ошибки + маскирование секретов — уровень Pi/omp, а среди plain-text-агентов недостижимый.
2. **ACP-сервер из коробки** — второй канал интеграции (editor/host protocol), с steering и systemPrompt-append.
3. **Agent profiles** — зрелый паттерн «роль = инструменты+модель+режим+промпт» с безопасными умолчаниями (проектный профиль не может ослабить permission_mode; сабагент — в строгом из двух режимов).
4. **Экономия контекста по-настоящему архитектурная**: toolbox-меню вместо отправки всех схем, ленивые скиллы/MCP, `tool_placement`, бюджеты AGENTS.md — паттерны для нашей экономии контекста в сабагент-запусках.
5. **Живой `.agents/skills/`** — проверено на нашем проекте, с корректной политикой симлинков.
6. **Бюджеты и гигиена**: `max_tool_result_bytes`, `read_tool_result`, компакция с сохранением оригинала на диске, маскирование секретов в JSON/trace.
7. **Кросс-платформенный статический бинарник** — отсутствие рантайма упрощает сэндбокс-запуск сабагента (сравнение с hax: тот же класс, но у fx — полноценный JSONL).

### Паттерны для заимствования

| Паттерн | Описание |
|---------|----------|
| **`result`-событие как универсальный финал** | JSONL-стрим всегда завершается событием с полным контрактом `--json`, включая ошибки (`MissingCredentials` — тоже JSON). Наш wrapper-контракт мог бы принять тот же принцип: отказ — валидное событие, а не stderr-мусор. |
| **Профиль-как-роль с запретом ослабления** | Project-профиль не может задать `permission_mode`, сабагент работает в строгом из двух режимов — решает проблему «клонированный репозиторий ослабляет песочницу». |
| **Toolbox / on-demand placement** | Один инструмент-меню вместо N схем в каждом запросе: экономия контекста без потери достижимости. |
| **Маскирование секретов на границе вывода** | JSON/JSONL/trace режут текст перед строкой с `api_key`/`token` и маскируют значения — прямой кандидат в наш стандарт отчётности агентов. |
| **Симлинк-авторитеты для скиллов** | Явный список доверенных каталогов вместо «следовать всем ссылкам» — безопасный способ шарить скиллы между проектами. |

### Кросс-ссылка: минимализм fx и Freehand (трек подходов)

fx не заявляет «bitter lesson», но независимо приходит к смежному тезису TASK-research-microsoft-freehand («меньше структуры — лучше»): один нативный бинарник вместо рантайма, toolbox вместо перечня схем, скиллы вместо MCP-маркетплейсов, ленивая загрузка вместо префетча. Отличие контекстов: Freehand — исследовательский вывод о харнесах single-agent, fx — продуктовая реализация минимализма в CLI-агенте. Для нашего трека это независимое подтверждение, что экономия контекста и структурная лёгкость не противоречат полноценному headless-контракту (fx совмещает и то и другое — в отличие от ряда минималистов без JSON-режима).

---

## SDK-профиль libfx (отдельная оценка встраиваемости)

По прецедентам deepagents (SDK 9/10) и deepseek-harness (SDK 9/10) — отдельная качественная оценка программного API по шкале 10, НЕ входящая в CLI-сумму 30.

### Контракт встраивания

`libfx` — «the fx agent as a JavaScript library»: тот же движок, что в CLI, как native addon (Node.js macOS/Linux x64/arm64) или WebAssembly (браузер и прочее).

```js
import { createFxAgent } from 'libfx'

const agent = createFxAgent({
  model: 'anthropic/claude-opus-5.5',
  instructions: 'You review pull requests.',   // роль/промпт агента
  tools: [{ name, description, inputSchema, idempotent, async execute(input, context) }],
  durability: local({ dir: '.fx/sessions' }),  // или memory(), vercel(), world()
})

const turn = agent.session(sessionId, { model, instructions, context: { userId } }).prompt(text)
for await (const event of turn) { /* text_delta, reasoning_delta, tool_start, tool_end, user_message */ }
const { stopReason, usage } = await turn.result
```

| Аспект | Что даёт |
|--------|----------|
| События | ✅ Полный стрим: `text_delta`, `reasoning_delta`, `tool_start/end`, `user_message`, `turn_start/turn_end`; `turn.readable` — NDJSON для HTTP-роута; `session.stream(cursor)` — переподключение с курсора с любого сервера. |
| Роли | ✅ Несколько именованных агентов (`name` + свои model/instructions/tools); сессия привязана к агенту-создателю; per-session переопределение model/instructions/context. |
| Инструменты | ✅ Свои JS-функции с JSON Schema, `idempotent`/`writes` (краш-безопасность), AbortSignal, 64 КиБ на результат, до 8 изображений; MCP через адаптер; скиллы через `createSkillsAdapter()`/`loadSkillFile()` (до 64, ≤64 КиБ суммарно). |
| Долговечность | ✅ Уникально для трека: журнал промпта/шагов/стрима; продолжение turn из другого процесса после краша/деплоя/таймаута функции; handoff по SIGTERM; fencing против двух писателей. |
| Управление | ✅ `session.cancel()`, AbortSignal, `steer()` (вмешательство в работающий ход, до 64 сообщений/1 МиБ), `messageId`-дедупликация, `turn.yield()` (приостановка на safe-point). |
| Наблюдаемость | ✅ instrumentation-хуки (`observe`) на model requests/tool calls/session storage. |
| Провайдеры | ✅ Gateway/Google/Codex/Grok + OpenAI-compatible; `listModels()`; OIDC на Vercel. |
| Изоляция | ✅ «An embedded agent doesn't inherit the CLI's shell, filesystem, or stored credentials. Its tools run in your application and have only the access you give them» — приложение контролирует storage/tools/network. |

### Ограничения

1. **Контекстные файлы не входят**: AGENTS.md/автосканирование скиллов — уровень CLI; в libfx инструкции и скиллы собирает приложение. Для полной parity с CLI их надо воспроизвести у себя (или запустить CLI).
2. **WASM/JSPI**: каждый WebAssembly-путь требует JSPI (JavaScript Promise Integration): `supportsJspi()` проверка; Node 24 — флаг `--experimental-wasm-jspi`; браузеры — только с поддержкой JSPI (демо в документации ожидает desktop Chrome или Edge). В WASM: нет нативных процессов/файловой системы/keychain, tool-вызовы строго последовательны (в native — до 16 параллельно, кроме `writes: true`).
3. **Нестабильность API**: страница Stability прямо разрешает ломать libfx API каждый релиз; фактическая история — 8 миграционных гайдов (0.0.13→0.0.21, включая переименования `hooks`→`observe`, `createFxAgent`↔`createFxEngine`, смену форматов журнала с требованием поднять все воркеры разом). Интеграция требует пиннинга версии и регресс-контракта.
4. **Нет $-метрик**: `turn.result.usage` — токены; spend — уровень `fx usage` (Gateway), в библиотеке нет.
5. **Экосистема JavaScript**: для task-orchestrator (PHP) интеграция = Node-sidecar-раннер (по прецеденту deepagents: «нужен Python-runner» — здесь «нужен Node-runner»); сам API этому не препятствует (NDJSON-совместимый `turn.readable` ложится на наш wrapper-паттерн).

### Оценка SDK: 8/10

Сильнее deepagents/dsh по К6 (нативный событийный стрим + cursor-replay без адаптеров) и по durability (уникально), но минус за явную контрактную нестабильность 0.0.x (восемь миграционных гайдов за восемь релизов — глубже, чем «preview» у dsh), за отсутствие готового контекстного слоя (AGENTS.md/скиллы — собрать самому) и за JS-границу для PHP-оркестратора. Вывод: **пригоден для отдельной программной интеграции** (встраивание агента в сервис/CLI на Node с собственными инструментами и хранилищем), но не как замена CLI-сабагента и не как direct-drop в текущий PHP-runner; при стабилизации API (1.0) — кандидат на пересмотр до 9/10.

---

## Приложение А. Сравнение с Pi по ключевым критериям

| Критерий | Pi | fx |
|----------|-----|-----|
| Тип | CLI-coding agent (TypeScript/Node) | CLI-coding agent (Zig, статический бинарник) |
| JSON-режим | `--mode json` (JSONL с deltas сообщений) | `--json` (объект) + `--stream-events` (JSONL turn/tool/result) |
| Ephemeral | `--no-session` | `--no-save` (без сабагентов) |
| System prompt (CLI) | `--system-prompt` + `--append-system-prompt` | `--system` (замена); append — только профили/ACP |
| Роли | Роль через append-промпт | Agent profiles (интерактив) + нативные subagents; headless — `--system` |
| Skills (CLI) | `--skill` + `--no-skills` | `/skills install/create/remove`; нет per-run фильтра |
| AGENTS.md | Автообнаружение из CWD | ✅ CWD + walk-up + вложенные + личный + бюджеты + `context: false` |
| `.agents/skills/` | ✅ | ✅ (проверено на нашем репозитории) |
| Провайдеры | 20+ встроенных | 4 built-in + Gateway-агрегатор + custom connections |
| Токены/$ | ✅ в JSONL | ✅ токены в JSON; $ — `fx usage --json` |
| Editor-протокол | RPC/ACP | ACP |
| SDK | `@earendil-works/pi-ai` + `--mode rpc` | libfx (native + WASM/JSPI) с durability |
| Лицензия | MIT | Apache-2.0 |

## Приложение Б. Сводка оценок

| Критерий | Оценка | Балл | Обоснование |
|----------|--------|------|-------------|
| К1. Системный промпт | ⚠️ | 2 | CLI-замена `--system` ✅; CLI-append ❌; файловые замена/дополнение через профили ✅ (но не для `ask`) |
| К2. Роль | ⚠️ | 2 | Профили-как-роли (tools/model/mode/prompt) + нативные subagents; `--profile` интерактивен, headless-роль только `--system` |
| К3. Скиллы | ✅ | 3 | SKILL.md ✅, `/skills install|create|remove` + `install_skill` ✅, ленивая загрузка ✅; per-role — гейтинг через tools профиля |
| К4. AGENTS.md | ✅ | 3 | CWD + walk-up + вложенные + `~/.fx/AGENTS.md` + бюджеты + `context: false` |
| К5. `.agents/skills/` | ✅ | 3 | Проект + `~/.agents/skills`; живая проверка на нашем проекте; правило симлинков + `skill_symlink_authorities` |
| К6. JSON-режим | ✅ | 3 | `--json` + `--stream-events` (turn/tool/result) + `--no-save` + `--timeout` + resume + ACP; без text deltas; caveat `--no-save` без сабагентов |
| К7. Токены и стоимость | ✅ | 3 | usage в `--json` (+ per-subagent, cache); `fx usage --json` spend/модели/периоды; `$` не в объекте ответа |
| К8. Free / BYOK / локальные | ✅ | 3 | Apache-2.0, без телеметрии; BYOK env; Ollama/vLLM/LM Studio через custom connections |
| К9. Провайдеры | ⚠️ | 2 | 4 built-in + Gateway (273 модели в каталоге) + custom connections (3 протокола); native-каталога как у Pi/omp нет |
| К10. Лицензия | ✅ | 3 | Apache-2.0, форк ✅, данные локальны, no lock-in; caveat experimental 0.0.x |
| **Итого** | | **27/30** | **✅ Подходит (8/10)** — уровень Qwen/Deep Agents; №4 в рейтинге трека |

## Источники

Все источники — первичные; дата обращения ко всем: **2026-12-21**; версия снапшота **v0.0.21** (релиз 2026-12-18).

1. [fx.sh/llms-full.txt](https://fx.sh/llms-full.txt) — полная документация одним файлом (Quick start, Installation, Authentication, Stability, Sessions, Subagents, Agent profiles, Project instructions, Skills, MCP, CLI commands, Configuration, Context limits, Tools, fx ask, ACP server, Usage and costs, раздел libfx: Overview/Quick start/Prompts/Tools/Steering/Durability/Node.js/WebAssembly/Skills).
2. [github.com/vercel-labs/fx — README.md](https://github.com/vercel-labs/fx/blob/main/README.md) — позиционирование, install, embed/extend, «For coding agents».
3. [CHANGELOG.md](https://github.com/vercel-labs/fx/blob/main/CHANGELOG.md) — Breaking Changes/Security релизов 0.0.19–0.0.21 (дельта от v0.0.18 из постановки задачи).
4. [GitHub API releases](https://api.github.com/repos/vercel-labs/fx/releases) — v0.0.21 от 2026-12-18, assets linux-x86_64/aarch64 + sha256; метаданные репозитория (Apache-2.0, ~4.4k★).
5. [setup.sh](https://fx.sh/setup.sh) — установочный скрипт: платформы, `FX_INSTALL_DIR`, PATH-механика.
6. Живая проверка: бинарник v0.0.21 linux-x86_64 в песочнице `/tmp/fx-sandbox` без ключей — `--version`, `--help`, `ask --help`, `acp --help`, `status --json`, `ask --json/--stream-events` (структурированный `MissingCredentials`), `doctor skills` (в т.ч. из корня task-orchestrator — скан `.agents/skills/`).

Декларации сайта, принятые без отдельной проверки: «2 ms CI-бенчмарки» и size-лимит релизов (benchmarks/README), «85% less memory»/«30× faster» из release-notes v0.0.21 — маркетинговые метрики производительности, на вердикт интеграции не влияют.

Расхождение деклараций сайта с фактом v0.0.21 (сверка по DoD «декларации сайта сверены»): лендинг fx.sh заявляет «~6mb binary» (в постановке задачи — 6.87 MiB) и строку релиза «7.54mib» — фактически v0.0.21: tarball 7.91 МиБ, распакованный бинарник 17.55 МиБ (измерено в песочнице; для справки v0.0.18 тоже не сходится — tarball 4.93 МиБ / бинарник 9.12 МиБ); расхождение трактуется как устаревшая декларация сайта. Браузеры: лендинг обещает WASM-демо в «Safari 27+ and Chrome» (JSPI), документация — desktop Chrome или Edge; в отчёте принята docs-формулировка. Стек демо — just-bash (рендер через justbash.dev, подтверждён лендингом; в llms-full v0.0.21 стек демо не описан) — веб-демо вне CLI-профиля, на вердикт не влияет.
