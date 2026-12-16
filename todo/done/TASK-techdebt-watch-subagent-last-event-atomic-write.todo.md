---
type: fix
created: 2026-12-10 13:23:54 (1796883834)
due: 
started: 2026-12-16 05:14:40 (1797398080)
completed: 2026-12-16 07:51:08 (1797407468)
cancelled: 
value: V2
complexity: C1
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

# TASK-techdebt-watch-subagent-last-event-atomic-write: атомарная запись LAST_EVENT_FILE (tmp+mv)

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- `LAST_EVENT_FILE` пишут два независимых писателя (read-цикл и построчный дренаж `wait_agent`) предсуществующим truncate-then-write (`echo > файл`). Watcher читает метку на каждом тике: между truncate и записью он может прочитать пустой/частичный файл; guard `^[0-9]+$` смягчает (трактовка «нет метки»), но stall_gap на такой тик недостоверен.
- CR-2 Пуаро (код-ревью TASK-techdebt-watch-subagent-stall-kill-live-run, 2026-12-10): неблокирующее, предсуществующий паттерн — не расширять без техдолга.

### Варианты или путь решения (Solution Sketch)
- Атомарная запись: временный файл в том же каталоге + `mv` (атомарен в пределах ФС).
- Related: наблюдение 2 Локи (верификация 2026-12-10) — микро-окно `AGENT_PID=""` на входе `wait_agent`: финализация без подавления, если раннер не стартовал/уже зачищен; закрывается безусловной постановкой маркера дренажа в начале `wait_agent` (можно в этом же PR).

### Ожидаемый результат (Expected Result)
- Watcher никогда не читает пустую/частичную метку; stall_gap достоверен на каждом тике.
- (Опционально) Маркер дренажа ставится безусловно на входе wait_agent.

## 1. Концепция и Цель (Concept and Goal)

- Как диагност инцидентов, читающий `stall_gap` в heartbeat, я хочу, чтобы метка последнего события была всегда целой — недостоверный gap уводит разбор инцидента не туда.

## 2. Контекст и Границы (Context and Scope)

- Код: писатели `LAST_EVENT_FILE` (read-цикл `_run_agent_attempt_loop`, дренаж `wait_agent`), читатель `start_watcher`.
- Границы: формат метки (`EPOCHSECONDS`) не меняется; guard читателя сохраняется.

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [x] Атомарная запись метки (tmp+mv) в обоих писателях.

### 🟡 Желательно (Should Have)
- [x] Безусловная постановка маркера дренажа на входе `wait_agent` (наблюдение 2 Локи).

### ⚫ Won't Have (Не будем делать)
- Переход на единый писатель через FIFO/сокет (перестройка архитектуры наблюдения).

## 4. План реализации (Implementation Plan)
1. [x] Общий helper атомарной записи (tmp+mv), применить в обоих писателях.
2. [x] (Should) Маркер дренажа безусловно на входе wait_agent.

## 5. Критерии приёмки (Definition of Done)
- [x] Тест/проверка отсутствия пустых чтений метки watcher'ом (новый тест archivedLastEventFileIsWellFormedEpochLine — формат ровно «epoch + \n»; freshness — существующие drain-тесты; сама непрерывность чтений — структурное свойство tmp+mv, микро-гонка не воспроизводима детерминированно).
- [x] Существующие тесты каталога зелёные.

## 6. Самопроверка (Verification)
- [x] `WATCH_RETRY_INITIAL_DELAY=0 vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/` — зелёный (финальное состояние пакета: 156 тестов, 1370 утверждений, 2026-12-16).
- [x] `make check` — зелёный (финальный прогон после всех пяти задач пакета, на итоговом дереве; 2026-12-16: все проверки успешны, 2117 тестов / 7358 утверждений / 2 skipped; маркер `.make-check.json` закоммичен последним коммитом PR).

## 7. Риски и зависимости (Risks and dependencies)
- Нет внешних зависимостей; `mv` в пределах одного каталога атомарен на ext4/tmpfs.

## 8. Источники (Sources)
- CR-2 и верификационный раунд Пуаро: `docs/agents/reports/code-reviewer-backend/2026-12-10_task-techdebt-watch-subagent-stall-kill-live-run-review.md`; наблюдение 2 Локи: `docs/agents/reports/system-architect-loki/2026-12-10_task-techdebt-watch-subagent-stall-kill-live-run-review.md`.

## 9. Комментарии (Comments)
- Создана тимлидом 2026-12-10 из CR-2 Пуаро + наблюдения 2 Локи (сталл-kill конвейер).
- Реализация (Левша, 2026-12-16): helper `write_last_event` (tmp+mv, tmp-имя уникально BASHPID+RANDOM), применён в read-цикле и дренаже wait_agent; маркер дренажа перенесён на безусловный вход wait_agent (снимает только finish_agent_attempt). Запись в prepare_attempt_resources не менялась: в этот момент watcher отсутствует (старый убит, новый ещё не стартован) — окно truncate-then-write недостижимо для читателя.
- Находка регрессии первого варианта: наивный tmp+mv звал внешний mv (fork) на каждую строку горячего цикла — на потоке 20000 событий ловился pipe-backpressure (soft_timeout на тестах большого потока; пред-условие цикла «без fork»). Добавлен дедуп по значению (события одной секунды несут одинаковое значение метки — пропуск повторной записи наблюдаемо эквивалентен), база дедупа сбрасывается на попытку. Содержимое метки не изменилось ни в какой момент времени.

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-10 | Тимлид Алекс (pi@glm-5.4~high) | Создание задачи |
| 2026-12-16 | Бэкендер Левша (pi) | Реализация: атомарная запись в обоих писателях + дедуп против fork-backpressure + безусловный маркер дренажа; чекбоксы отмечены |
