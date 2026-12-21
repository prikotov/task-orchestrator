# Ресёрч fx (Vercel Labs) — CLI coding agent на Zig

**Роль:** Аналитик (Шерлок)
**Дата:** 2026-12-21
**Объект:** fx v0.0.21 (`vercel-labs/fx`, https://fx.sh/, Zig, Apache-2.0) — документация (`fx.sh/llms-full.txt`, v0.0.21), README, CHANGELOG, setup.sh, GitHub API; живая проверка бинарника в песочнице `/tmp/fx-sandbox` (linux-x86_64, без ключей провайдеров)
**Задача:** TASK-research-fx-coding-agent (Эпик EPIC-research-coding-agents-comparison, этап 1n)

---

## Кратко

fx исследован по 10 критериям CLI-трека. **Вердикт: ✅ Подходит (8/10, 27/30)** — уровень Qwen Code/Deep Agents, вставлен в сводную таблицу как **#4** (25 исследований в треке). Отдельный SDK-профиль libfx: **8/10**.

Артефакты:

- Отчёт: [docs/research/coding-agents/fx-comparison.md](../../../research/coding-agents/fx-comparison.md)
- Сводная таблица: [docs/research/coding-agents-summary.md](../../../research/coding-agents-summary.md) — fx #4, детальные таблицы К1–К10, приложения

## Находки

### 🟢 Интеграционные блокеры закрыты (главный вопрос задачи)

1. **К6 (headless/JSON) ✅ — полный контракт, проверен в песочнице.** `fx ask --json` — один JSON-объект (`output`, `final_output`, `exit_code`, `model`, `usage` с input/output/cache, `tool_calls[]` с call_id/длительностями/маскированием секретов, `subagents[]` с per-subagent usage); `fx ask --stream-events` — JSONL (`turn_start`/`tool_start`/`tool_end`/`result`); `--no-save` — ephemeral; `--timeout` — лимит shell-команд; `fx acp` — ACP-сервер (JSON-RPC 2.0, стрим обновлений, steering, append-only systemPrompt). Живой тест без ключей: структурированный JSON-отказ `{"error":"MissingCredentials","exit_code":1}` — pipe-friendly; `--stream-events` заворачивает даже ошибку в событие `result`. Пробелы против Pi: нет text deltas, `--no-save` несовместим с сабагентами.
2. **К1 (промпт под роль) ⚠️ — рабочий обходной путь.** `fx ask --system <text>` заменяет базовый промпт на один запрос («tool, skill, project, and runtime context still apply»); CLI-append-флага нет, а agent-профили (`prompt.md`, `prompt: replace|append`) **не работают с `fx ask`** (`--profile` интерактивен). Для wrapper-сценария роль собирается в `--system` — функциональный эквивалент пары флагов Pi, но контракт тоньше.

### 🟡 Важные замечания

3. **Версия в постановке устарела:** от v0.0.18 вышли 0.0.19–0.0.21 (текущий stable v0.0.21, 2026-12-18). Оценка по v0.0.21; experimental-статус сохраняется («Use at your own risk», ломающие изменения в каждом релизе).
4. **SDK libfx — 8/10, не 9.** Контракт встраивания сильный (нативный событийный стрим с cursor-replay, durability-журнал уникален для трека, приложение контролирует storage/tools/network), но: 8 миграционных гайдов libfx за 8 релизов (0.0.13→0.0.21; страница Stability разрешает ломать API в каждом релизе), WASM-путь требует JSPI (браузеры только с поддержкой JSPI; в WASM нет процессов/файловой системы, tool-вызовы последовательны), нет готового AGENTS.md/скилл-слоя (приложение собирает само), для PHP-оркестратора нужен Node-sidecar. Пересмотр до 9/10 — после стабилизации API.
5. **К5 подтверждён на реальном проекте:** `fx doctor skills` из корня task-orchestrator просканировал наш `.agents/skills/`; симлинк внутрь workspace (`become-role`) загрузился, симлинк наружу (`knowledge-extraction`) — предупреждение с fix-подсказкой (`skill_symlink_authorities`). Правило документации воспроизведено точно.
6. **Расхождение источников (зафиксировано):** страница Skills в llms-full.txt (v0.0.21) всё ещё перечисляет `.claude/skills/` и др. как корни обнаружения, тогда как README+changelog v0.0.21 объявили их удаление (только `.fx/skills/` и `.agents/skills/`). Для интеграции существенно только совпадающее: `.agents/skills/` ✅.

### ⚪ Прочее

7. К9 ⚠️: 4 встроенных провайдера (AI Gateway/Google/Codex/Grok) + custom connections (3 протокола: OpenAI Chat Completions/Responses, Anthropic Messages → OpenRouter/Ollama/vLLM); каталог Gateway — 273 модели (проверено `fx models` без ключа). Декларация постановки «switch provider в сессии» документацией не подтверждена.
8. Кросс-ссылка на TASK-research-microsoft-freehand выполнена: fx — продуктовый минимализм (toolbox-on-demand, ленивые скиллы/MCP), независимое подтверждение, что минимализм совместим с полным headless-контрактом; продукты не смешаны.
9. Декларации сайта о производительности (2 ms CI-бенчмарки, «85% less memory», «30× faster») приняты как маркетинговые метрики — на вердикт не влияют, в отчёте отделены.

## Рекомендации

1. **Не подключать сейчас** — следовать стандартному пути трека: fx пополнит пул «✅ Подходит» и станет кандидатом следующей волны интеграции (после omp/Pi); вердикт зафиксирован на v0.0.21 — при переходе fx к 0.1.x нужна дельта-проверка К1/К6 по прецеденту ZCode.
2. Если потребуется раннер с ACP — fx `acp` валидный кандидат (одна сессия/промпт на соединение — учесть в адаптере).
3. Паттерны для заимствования (в наш wrapper-контракт): `result`-событие как универсальный финал JSONL (ошибка — тоже JSON); маскирование секретов на границе вывода; симлинк-авторитеты для скиллов.

## Изменённые файлы

| Файл | Изменение |
|------|-----------|
| `docs/research/coding-agents/fx-comparison.md` | создан (отчёт по 10 критериям, SDK-профиль libfx, сравнение с Pi) |
| `docs/research/coding-agents-summary.md` | fx #4 (27/30, ✅ 8/10), перенумерация 5–25, детальные таблицы К1–К10, приложения, счётчики 21/25 |
| `todo/done/TASK-research-fx-coding-agent.todo.md` | чекбоксы Must/Should/Plan/DoD, Change History; front matter: `started` (заполнен), `assignee` (заполнен), `branch` (`task/research-coding-agents-batch`), `status` (`todo` → `review`) |
| `todo/EPIC-research-coding-agents-comparison.todo.md` | чекбокс этапа 1n, Change History |

## Проверки

- `make md-links` — ✓ All checks passed
- `make validate-todo` — ✓ 0 ошибок; 3 pre-existing предупреждения вне набора (`assignee` у эпика agent-frameworks, `pr` у agent-frameworks и coding-agents)
- `make validate-language` — ✓
- `php vendor/bin/todo-md validate TASK-research-fx-coding-agent` — ✓ 0 error(s), 0 warning(s)

## Источники (дата обращения 2026-12-21)

1. https://fx.sh/llms-full.txt — полная документация v0.0.21 одним файлом
2. https://github.com/vercel-labs/fx/blob/main/README.md и CHANGELOG.md
3. https://api.github.com/repos/vercel-labs/fx + releases (v0.0.21 от 2026-12-18, assets + sha256)
4. https://fx.sh/setup.sh — установочный скрипт
5. Живая проверка: бинарник v0.0.21 linux-x86_64 (`--version/--help/ask --help/acp --help/status --json/ask --json/--stream-events/doctor skills/models`)
