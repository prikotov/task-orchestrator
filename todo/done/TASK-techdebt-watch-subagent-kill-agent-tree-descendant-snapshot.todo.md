---
type: fix
created: 2026-12-10 13:23:54 (1796883834)
due: 
started: 2026-12-16 05:14:40 (1797398080)
completed: 2026-12-16 07:51:08 (1797407468)
cancelled: 
value: V1
complexity: C2
priority: P3
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Тимлид Алекс (pi@glm-5.4~high)
assignee: Бэкендер Левша (pi)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/watch-subagent-small-fixes
pr: https://github.com/prikotov/task-orchestrator/pull/582
status: done
---

# TASK-techdebt-watch-subagent-kill-agent-tree-descendant-snapshot: kill_agent_tree теряет потомков при TERM-смерти родителя (сироты-пайпхолдеры)

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- `kill_agent_tree()` (`watch-subagent.sh`, ~строка 1300) сначала посылает SIGTERM раннеру и только потом собирает потомков (`_get_descendants` → `pgrep -P`). Bash-раннер умирает от TERM мгновенно; его дети (например, `sleep 600`, запущенный раннером `make check`) перепадают init (PPID=1); `pgrep -P <мёртвый pid>` возвращает пусто → `kill -9` до сироты не доходит.
- Сирота наследует stdout/stderr (пишущие концы пайпов) и держит их открытыми: `make check` (подстановка `$(...)`) и `phpunit | tee/tail` висят до конца жизни сироты — воспроизведено Пуаро в код-ревью TASK-techdebt-watch-subagent-stall-kill-live-run (2026-12-10).
- В продакшене реальный `pi` с дочерними процессами при SIGTERM-смерти оставит тех же сирот (инцидент 2026-12-08: раннер выполнял `make check`).

### Варианты или путь решения (Solution Sketch)
- Снапшот `_get_descendants` ДО отправки TERM; TERM → сбор потомков по снапшоту → `kill -9` остатков.
- Фикстурная гигиена (exec sleep) уже применена в PR stall-kill — она маскирует тесты, но не чинит продакшен-класс.

### Ожидаемый результат (Expected Result)
- После `kill_agent_tree` не остаётся потомков прежнего раннера ни в одном порядке смерти родителя.
- Регресс-тест на сироту (TERM-смерть bash-родителя с долгоживущим ребёнком).

## 1. Концепция и Цель (Concept and Goal)

- Как тимлид, запускающий сабагентов и полные проверки (`make check`), я хочу, чтобы остановка раннера гарантированно уносила всё его дерево процессов — иначе конвейеры висят минутами на сиротах-пайпхолдерах.

## 2. Контекст и Границы (Context and Scope)

- Код: `kill_agent_tree()`, `_get_descendants()` в `docs/agents/skills/run-subagent/scripts/watch-subagent.sh`.
- Границы: порядок TERM→снапшот меняется только внутри `kill_agent_tree`; политику сигналов (TERM → пауза → kill -9) сохраняем.

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [x] Снапшот потомков до отправки TERM; завершение по снапшоту.
- [x] Регресс-тест: долгоживущий ребёнок не переживает остановку раннера.

### ⚫ Won't Have (Не будем делать)
- Пересмотр сигнальной политики и таймингов между TERM и kill -9.

## 4. План реализации (Implementation Plan)
1. [x] Снапшот потомков в `kill_agent_tree` до TERM.
2. [x] Регресс-тест сироты.

## 5. Критерии приёмки (Definition of Done)
- [x] Дерево раннера не оставляет сирот в любом порядке смерти родителя (тест).
- [x] Существующие тесты каталога зелёные.

## 6. Самопроверка (Verification)
- [x] `WATCH_RETRY_INITIAL_DELAY=0 vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/` — зелёный (финальное состояние пакета: 156 тестов, 1370 утверждений, 2026-12-16).
- [x] `make check` — зелёный (финальный прогон после всех пяти задач пакета, на итоговом дереве; 2026-12-16: все проверки успешны, 2117 тестов / 7358 утверждений / 2 skipped; маркер `.make-check.json` закоммичен последним коммитом PR).

## 7. Риски и зависимости (Risks and dependencies)
- Зависимость от `/proc` (Linux-only) — как у существующего liveness-gate.

## 8. Источники (Sources)
- CR-1 прим. и верификационный раунд Пуаро: `docs/agents/reports/code-reviewer-backend/2026-12-10_task-techdebt-watch-subagent-stall-kill-live-run-review.md`.

## 9. Комментарии (Comments)
- Создана тимлидом 2026-12-10 из примечания Пуаро (CR-1, верификационный раунд stall-kill). Фикстурная часть закрыта exec-sleep в том PR; здесь — продакшен-класс.
- Related: наблюдение 2 Локи (верификация stall-kill, 2026-12-10) — микро-окно AGENT_PID на входе wait_agent; закрыто в этом же пакете безусловной постановкой маркера дренажа (задача TASK-techdebt-watch-subagent-last-event-atomic-write, Should Have).
- 2026-12-16 (решение тимлида, утверждено): zombie-aware пауза `_process_is_dead_or_zombie` формально касается области Won't Have («тайминги между TERM и kill -9»): grace-пауза жёстко ограничена прежними ~3 с (до и после правки) и прекращается сразу по факту смерти родителя — следствие в том, что kill по снапшоту больше не теряется из-за зомби, а не в удлинении окна; сигнальная политика TERM → пауза → kill -9 не менялась. Отступление осознанное: без этой правки фикс не работает — wait-цикл считал зомби живым, и гонка с finish_agent_attempt прерывала watcher до kill по снапшоту. Зафиксировано в отчёте ревью от 2026-12-16 (docs/agents/reports/code-reviewer-backend/2026-12-16_14-12_watch-subagent-small-fixes-review.md).
- Остаточный риск (самопроверка Левши, 2026-12-16, информационно): потомки, рождённые раннером ПОСЛЕ снапшота в окне «снапшот → kill», в снапшот не попадут; кандидат в отдельную задачу «второй сбор потомков после паузы для пережившего TERM родителя» — вне границ текущей задачи.
- Реализация (Левша, 2026-12-16): снапшот+TERM в `kill_agent_tree`, регресс-тест `orphanedDescendantDoesNotSurviveRunnerStopWhenBashParentDiesFromTerm` (фикстура FAKE_RUNNER_SPAWN_SLEEPER; красный на старом коде, зелёный на новом — проверено подменой функции).
- Находка регресс-теста: wait-цикл kill_agent_tree считал зомби живым (`kill -0` по зомби = 0) и ждал 3с у мёртвого PID; на watcher-пути гонка с finish_agent_attempt основного цикла прерывала watcher до SIGKILL по снапшоту — сирота выживала. Добавлен `_process_is_dead_or_zombie` (/proc/<pid>/stat state=Z): пауза прекращается при фактической смерти, политика сигналов TERM→пауза→kill -9 сохранена (нет /proc — консервативно старое поведение).

## История изменений (Change History)
- 2026-12-10: создана (Тимлид Алекс).
- 2026-12-16: реализована Бэкендером Левшей (снапшот до TERM + zombie-aware grace + регресс-тест; чекбоксы Must Have/DoD отмечены).
