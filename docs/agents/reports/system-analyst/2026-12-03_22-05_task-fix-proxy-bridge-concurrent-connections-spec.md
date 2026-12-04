# Постановка TASK-fix-proxy-bridge-concurrent-connections — отчёт подготовки

**Роль:** Аналитик Шерлок
**Дата:** 2026-12-03
**Объект:** `todo/TASK-fix-proxy-bridge-concurrent-connections.todo.md`; исходники моста: `src/Module/AgentRunner/Infrastructure/Service/Codex/Resources/bridge.php`, `src/Module/AgentRunner/Infrastructure/Service/Codex/HttpsProxyBridge.php`, `src/Module/AgentRunner/Infrastructure/Service/Lifecycle/RunAgentProcessLifecycleService.php`, `src/Module/AgentRunner/Infrastructure/Service/ProcessLivenessWatcher.php`
**Задача:** TASK-fix-proxy-bridge-concurrent-connections

---

## Что сделано

Создана и заполнена постановка `TASK-fix-proxy-bridge-concurrent-connections` (CLI `todo-md create`) в ветке `task/fix-proxy-bridge-concurrent-connections`. Метаданные: `type: fix`, `value: V3`, `complexity: C2`, `priority: P1`, `status: todo`, `author: Аналитик Шерлок (pi)`. Поле `branch` оставлено пустым (по правилу: ветка только для постановки не указывается). Коммит не выполнялся, код не менялся — только файл задачи.

Заполнены: Human Brief (проблема / путь решения / ожидаемый результат), User Story + SMART, Context and Scope (In/Out), MoSCoW (Must / Should / Could / Won't), Implementation Plan (варианты A и B на выбор исполнителя с обоснованием), DoD, Verification, Risks, Sources.

## Проверенные факты (внесены в постановку)

1. **Какой путь моста реально работает в падениях — форк-путь.** В CLI PHP проекта `pcntl` загружен, `pcntl_fork` доступен (PHP 8.5.12 cli, проверено `function_exists`). Значит основной дефект — блокировка родителя в `pipeStream` после `pcntl_fork` (строки ~203–207 `bridge.php`) с «зависанием» `stream_socket_accept` (строка ~67); лимит 300 с в `forwardSelect` (строка ~256) относится к fallback-пути без `pcntl`, но остаётся латентным дефектом и включён в Must.
2. **Третье место с лимитом.** В `ProcessLivenessWatcher` есть idle-порог `AGENT_RUNNER_IDLE_TIMEOUT_SEC` (по умолчанию 330 с) и hard cap `AGENT_RUNNER_HARD_TIMEOUT_SEC` (1800 с) — они убивают процесс раннера целиком (симптом был бы «Agent idle…»), а не туннель. Код `bridge.php` на форк-пути лимита ~5 мин не содержит. Наблюдаемый обрыв ~5 мин на форк-пути **не объяснен** — кандидаты: idle-kill liveness (330 с), таймауты HTTP-клиента pi, лимиты upstream-прокси. Вынесено в Risks + Should с требованием подтвердить/исключить до закрытия задачи.
3. **Покрытие тестов.** `HttpsProxyBridgeTest` (юнит) и `HttpsProxyBridgeIntegrationTest` покрывают одиночный CONNECT; их приёмы запуска моста и фейкового TLS-upstream назначены как база для новых регрессионных тестов (параллельность + туннель >300 с).

## Стиль

Постановка написана в стиле ретро-уроков: только текущее состояние, без истории расследования и номеров ревью. Факты воспроизведения и эксперименты — в разделах Sources / Risks.

## Валидация

- `php vendor/bin/todo-md validate TASK-fix-proxy-bridge-concurrent-connections` — **0 ошибок, 0 предупреждений**.
- Глобальный `php vendor/bin/todo-md validate` — 36 ошибок / 77 предупреждений, все предсуществующие в чужих файлах (формат `author` в backlog-задачах и др.); файл этой задачи в выводе — `✓` чистый.

## Риски и открытые вопросы для исполнителя

- Зомби-процессы дочерних обработчиков, утечка дескрипторов, «осиротевшие» туннели — отражены в Risks и в явных пунктах плана (реап `SIGCHLD`/`pcntl_waitpid WNOHANG`, закрытие обоих сокетов при обрыве).
- Fallback без `pcntl` обязан соблюдать тот же контракт параллельности (внешние окружения без расширения).
- Источник обрыва ~5 мин на форк-пути — подтвердить/исключить до приёмки, иначе фикс моста может не убрать симптом полностью.
