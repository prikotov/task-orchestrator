# Self-review исследования fx (TASK-research-fx-coding-agent)

**Роль:** Аналитик (Шерлок)
**Дата:** 2026-12-21
**Объект:** черновик ветки `task/research-coding-agents-batch` (без коммитов): `docs/research/coding-agents/fx-comparison.md`, `docs/research/coding-agents-summary.md`, `docs/agents/reports/system-analyst/2026-12-21_15-05_fx-coding-agent-research.md`, `todo/done/TASK-research-fx-coding-agent.todo.md`, `todo/EPIC-research-coding-agents-comparison.todo.md`
**Задача:** TASK-research-fx-coding-agent (самопроверка исполнителя до передачи на review)

---

## Метод проверки

Все факты отчёта сверены с первоисточниками повторно, а не по памяти:

- GitHub API (live, 2026-12-21): vercel-labs/fx — stars 4397 (≈4.4k ✓), forks 516 ✓, created 2026-08-11 ✓, pushed 2026-12-21 ✓, license Apache-2.0 ✓; open_issues 534 (в отчёте «≈532 (2026-12-21)» — дрейф счётчика за день, при ≈-оценке с датой корректно, оставлено).
- Повторный прогон бинарника v0.0.21 в песочнице `/tmp/fx-sandbox` (без ключей): `ask --json` → `{"error":"MissingCredentials","exit_code":1,...}` ✓ (посимвольно), `--stream-events` → событие `result` с ошибкой ✓, `doctor skills` на репозитории task-orchestrator ✓, `status --json` ✓, `fx models` → `[models] 273 available` ✓ (zai/ 19, moonshotai/ 8, deepseek/ 16 — в отчёте «moonshot» это компания.slug `moonshotai/`, корректно).
- Цитаты README/Stability/Skills-удаление/`--system` help — сверены с кэшированными первоисточниками (README, CHANGELOG, llms-full.txt v0.0.21) ✓.
- Детальный контракт `tool_calls[]` (`call_id`, `arguments` с маскированием, 4096 байт, `started_at`/`ended_at`/`duration_ms`) — подтверждён встроенной документацией бинарника (строки `fx ask --help`) ✓, не выдумка.
- Лимиты libfx: prompt.md 256 KiB / profile.json 64 KiB / ACP systemPrompt append-only 64 KiB / steer «до 64, 1 MiB суммарно» / tool result 64 KiB + до 8 изображений / 64 скилла ≤64 KiB / native «до 16 параллельно, кроме writes: true» / WASM «одна за другой, нет процессов/файловой системы/keychain» / SIGTERM 143, SIGINT 130 / ретраи до 5 минут / `--profile` только интерактивно (docs: «`fx ask` doesn't accept it») / repo-профиль не задаёт permission_mode / правило симлинков скиллов — все сверены по llms-full ✓.
- «8 миграционных гайдов (0.0.13→0.0.21)» — подтверждено docs/lib/node: ровно 8 гайдов Migrating from 0.0.13…0.0.20 ✓; при этом гайд «from 0.0.20» заявляет «no breaking API changes» — формулировки исправлены (см. ниже).
- Размеры: tarball 8 296 614 Б = 8.30 МБ (7.9 МиБ); бинарник 18 405 032 Б = 18.41 МБ (17.6 МиБ) — в отчёте значения совпадали с десятичными МБ, но единицы были «МиБ» — исправлено.

## Что исправлено (замечания самопроверки)

1. **Единицы размеров (fx-comparison.md, Сводка):** «≈8.3 МиБ / ≈18.4 МиБ» → «≈8.3 МБ (7.9 МиБ) / ≈18.4 МБ (17.6 МиБ)» — значения были десятичными МБ при единицах МиБ.
2. **Браузеры для JSPI (fx-comparison.md, SDK-ограничения):** «ожидает свежие Chrome/Safari» → «desktop Chrome или Edge» — точная формулировка сообщения демо в документации; Safari в llms-full v0.0.21 не упоминается.
3. **«8 ломающих миграций API»** (agent-report §4, Change History задачи и эпика, SDK-оценка fx-comparison.md) → «8 миграционных гайдов libfx за 8 релизов (0.0.13→0.0.21)»: ровно 8 гайдов, но один из них (0.0.20→0.0.21) без ломающих изменений API; тезис нестабильности API сохранён через цитату страницы Stability.
4. **Хвостовая `|` строки Change History эпика** — добавлена (строка таблицы была без закрывающего разделителя).
5. **Tie-break #4/#5 в сводной таблице:** добавлено примечание (fx и Deep Agents по 27/30; fx выше — полный К6 и вердикт ✅) по прецеденту примечания dsh/OpenCode — раньше обоснование было только в Change History эпика.

## Проверено, отклонений не найдено

- §3 Must (5/5) и Should (3/3) выполнены с evidence; Won't не тронут; чекбоксы Plan/DoD соответствуют фактам; `status: review`, `pr` пуст — не менялись (по инструкции владельца).
- Баллы: К1⚠️ К2⚠️ К3✅ К4✅ К5✅ К6✅ К7✅ К8✅ К9⚠️ К10✅ = 27/30, вердикт ✅ 8/10 — сходится с методологией легенды (✅=3, ⚠️=2) и уровнем Qwen (27 → 8/10); строка сводной таблицы, все 10 детальных таблиц К1–К10 и приложение согласованы; счётчики «21 из 25» / «4 из 25» корректны.
- Декларации сайта («2 ms», «85% less memory», «30× faster») явно помечены как маркетинговые и не влияют на вердикт; живая проверка CLI описана честно (отказ `MissingCredentials` — тоже задокументирован как результат проверки контракта, а не скрыт).
- Секретов нет: grep по ключам/токенам/PEM в 5 файлах — только имена переменных окружения (`GEMINI_API_KEY` и т.п.) и JSON-поля (`input_tokens`), значений нет.
- Расхождение источников по корням скиллов (llms-full vs README+changelog 0.0.21) зафиксировано в отчёте с выводом по совпадающему подмножеству — корректно.

## Предсуществующее (вне зоны задачи, не тронуто)

- Предупреждение `todo-md` для эпика «`pr` is not an http(s) URL» — front matter эпика не менялся этой задачей.
- DoD эпика «Все 21 индивидуальное исследование» — устаревшая формулировка evergreen-эпика, осталась с прошлых этапов.

## Проверки (после правок)

- `make md-links` — ✓ All checks passed
- `make validate-todo` — 9 файлов: 0 error(s), 3 warning(s) (все — предсуществующие, кроме task fx: 0/0)
- `php vendor/bin/todo-md validate TASK-research-fx-coding-agent` — 0 error(s), 0 warning(s)
- `php vendor/bin/todo-md validate EPIC-research-coding-agents-comparison` — 0 error(s), 1 pre-existing warning (`pr`)
- `make validate-language` — warning-mode; файлы задачи в списке предупреждений отсутствуют

## Изменённые файлы (итоговое состояние рабочей копии)

| Файл | Правки self-review |
|------|---------------------|
| `docs/research/coding-agents/fx-comparison.md` | единицы МБ/МиБ; Chrome/Edge; «миграционных гайдов» |
| `docs/research/coding-agents-summary.md` | примечание tie-break fx/Deep Agents |
| `todo/EPIC-research-coding-agents-comparison.todo.md` | формулировка «миграционных гайдов»; хвостовая `\|` |
| `todo/done/TASK-research-fx-coding-agent.todo.md` | формулировка «миграционных гайдов» в Change History |
| `docs/agents/reports/system-analyst/2026-12-21_15-05_fx-coding-agent-research.md` | формулировка «миграционных гайдов» в находке 4 |

Git-коммиты не выполнялись (по инструкции владельца).
