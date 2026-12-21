# Шаг 1 TASK-research-dsh-dev-platform — сбор входных данных для brainstorm

**Роль:** Аналитик Шерлок (system analyst)
**Дата:** 2026-12-21
**Объект:** входные данные для brainstorm-сессии по вопросу «платформа разработки на базе dsh»: ресерч #22 (дельта 2026-12-21), актуальное состояние `deepseek-ai/deepseek-harness` и `zhu1090093659/dsh-trading` (GitHub API/npm/raw, запросы 2026-12-21 ~11:40–11:47 UTC), файловая экосистема task-orchestrator
**Задача:** TASK-research-dsh-dev-platform (Шаг 1 плана: собрать вход; brainstorm и feasibility — следующие шаги, в границах задачи не выполнялись)

---

## 1. Что сделано

1. Изучены внутренние источники: [deepseek-harness-comparison.md](../../../../docs/research/coding-agents/deepseek-harness-comparison.md) (включая раздел «Обновление 2026-12-21»), строка #22 сводной таблицы, дельта-отчёт X-поста `2026-12-21_14-19_dsh-x-post-super-agent-article-delta.md`, постановка задачи, `config/chains.yaml`, `docs/guide/architecture.md`, `todo/AGENTS.md`, роли/скиллы, `var/log/audit.jsonl`.
2. Живые запросы 2026-12-21 (GitHub REST API — без прокси, npm registry, raw.githubusercontent; x.com не запрашивался — данные взяты из дельта-отчёта):
   - `repos/deepseek-ai/deepseek-harness`: 298 169★ / 37 574 forks, pushed 2026-12-17, MIT, README без изменений (developer preview); `/releases` — 50 записей, все prerelease, первый `dsh-v0.1.0-rc.7` (2026-08-17), последний `dsh-v0.3.0-rc.4` (2026-12-17), стабильных 0.
   - npm `@deepseek-ai/dsh` 0.3.0-rc.4; PyPI `deepseek-harness-sdk` 0.3.0rc2 (2026-12-15).
   - `repos/zhu1090093659/dsh-trading`: **397★ / 64 forks** (постановка от 2026-11-08 знала ≈315★), создан 2026-08-30, пуш **сегодня** (коммит `33ab4c6d381b`, 2026-12-21 11:37 UTC), TypeScript, license NOASSERTION → файл LICENSE = **PolyForm NC 1.0.0**; теги до `v0.12.8`; npm `@dshtrading/base` 0.12.8 (35 версий).
   - raw README.md (334 строки) и docs/current-state.md: роли (master + 3 delegate-пресета + trader/instrument-researcher/risk-reviewer), 16 скиллов `.agents/skills/`, dual-track approval gate (dry-run default + интерактивное одобрение + Ed25519 authority, headless fail-closed), append-only dual-track журналы, 23 коннектора, hot-swap data plane, Web GUI + desktop (Electron + Go/WebView), DSH Baseline пинн 0.2.3-alpha.3, 17 гейтов `pnpm gates:all`, авто-торговля в приватном сателлите `dsh-trading-bot` (2026-10-03).
   - `contents/.agents/skills` dsh-trading — 16 каталогов (формат SKILL.md идентичен нашему).
3. Зафиксированы дельты против постановки задачи: dsh-trading 315★→397★, коннекторы 19+→23, DSH baseline 0.2.2-rc.1→0.2.3-alpha.3, появление desktop-релизов и выноса авто-торговли в сателлит; dsh — без изменений вердикта #22 (50 prerelease / 0 stable подтверждено).
4. Найден факт для полноты картины: **dsh-раннера в нашей кодовой базе нет** (`src/Module/AgentRunner/Infrastructure/Service/`: Pi, Codex, retry/circuit breaker) — ресерч #22 завершился рекомендацией «интегрировать через Python SDK», реализация не начиналась.
5. Создан входной документ: `docs/research/dsh-dev-platform/input-brief.md` (папка создана). Разделы: снимок на 2026-12-21 (dsh + dsh-trading), известное из ресерча #22, наша экосистема сегодня, таблица переносимости паттерна (11 элементов), поверхности dsh для control plane/UI, 7 рисков, **10 открытых вопросов для brainstorm** (включая стоимость, preview-риск, второй рантайм, альтернативы а/б/в, конкуренцию с вендором), источники.

## 2. Ключевые факты для штурма (выжимка)

- **Паттерн «платформа на dsh» доказан** dsh-trading: Cordis-плагины поверх dsh без форка, ~60 npm-пакетов, Web GUI + desktop, ролевая команда, скиллы, fail-closed approval, append-only журналы, 397★ и живая разработка (пуш сегодня).
- **Переносится паттерн, не код** (PolyForm NC 1.0.0 у dsh-trading; наш проект потенциально публичный). Домены не пересекаются: трейдинг → задачи/цепочки/роли/метрики.
- **Поверхности dsh для control plane**: Web UI (approvals, plugin manager, Performance & Usage — токены/спенд), Session API подписок (0.2.2-alpha.2), JSON-RPC SDK TS+Python (9/10 по ресерчу #22), Cordis-плагины, ACP, headless CLI (plain-text stdout — события не в stdout).
- **Главные риски**: developer preview dsh (50 prerelease / 0 stable; dsh-trading сам пиннит baseline и несёт миграции); второй рантайм TS+PHP; нестабильный контракт control plane; конкуренция с вендором (Web UI, jobs, scheduled tasks, Super-agent-направление с прототипом ≈25,6k★); стоимость (платформа = эпик; калибровка: brainstorm-сессия 2026-04-18 — 29 шагов, ≈654k input токенов, ≈52,5 мин, cost=0 на подписке).
- **Наша боль, которую закрывает доска**: нет UI (статусы задач — правки front matter), нет живого мониторинга сессий, approval — только чат/CLI, метрики audit.jsonl не агрегируются.

## 3. Допущения и ограничения

- Данные dsh-trading собраны по README/current-state/структуре через GitHub API — без запуска (согласно границам задачи).
- Метрики звёзд/форков — точечный снапшот 2026-12-21 ~11:40–11:47 UTC (суточный дрейф нормален).
- X-пост/статья не перезапрашивались: полная фиксация в дельта-отчёте того же дня — достаточна.
- Секреты: значение `CODEX_HTTP_PROXY` не выводилось и никуда не записано (GitHub API отвечал и без прокси).

## 4. Вне границ (сознательно не сделано)

- Brainstorm-сессия (Шаг 2) и feasibility-отчёт (Шаг 4) — следующие шаги задачи.
- Файл задачи (`todo/done/TASK-research-dsh-dev-platform.todo.md`) не менялся: front matter не трогал. Предсуществующая незакоммиченная модификация front matter (started 11:42:58 UTC, assignee, branch, status in_progress — проставлены при старте задачи до моей сессии) осталась как есть — о ней доложено владельцу.
- Ничего не коммитилось и не пушилось (по прямому требованию).

## 5. Проверки

- `make md-links` — ✓ All internal links valid / All checks passed.
- `validate-language` — по файлу `docs/research/dsh-dev-platform/input-brief.md` замечаний нет (20 файлов с предупреждениями — предсуществующие, вне задачи).
- PHPUnit/Psalm — не запускались: изменения только в документации (исключение по AGENTS.md).
