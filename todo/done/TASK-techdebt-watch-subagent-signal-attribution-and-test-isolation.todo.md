---
type: fix
created: 2026-12-10 19:08:30 (1796904510)
due: 
started: 2026-12-10 12:35:00 (1796906100)
completed: 2026-12-10 22:25:44 (1796916344)
cancelled: 
value: V2
complexity: C2
priority: P2
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Тимлид Алекс (pi@glm-5.4~high)
assignee: Тимлид Алекс (pi)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/watch-subagent-test-log-isolation
pr: #564
status: done
---

# TASK-techdebt-watch-subagent-signal-attribution-and-test-isolation: атрибуция внешних сигналов и изоляция тестовых запусков watch-subagent

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Инцидент 2026-12-10: два реальных запуска сабагентов (задача TASK-fix-proxy-bridge-slow-reader-stall) получили внешний SIGTERM (`reason=external_signal`, exit 143, 16:39:20 и ранее) во время параллельной работы другого конвейера (проект stocks2, использующий те же рельсы) и прогона интеграционных тестов RunSubagent. Источник сигнала установить невозможно: скрипт не журналирует PPID/cmdline родителя и контекст получения сигнала.
- Тестовые микрозапуски (WatchSubagentScriptTest, фикстуры `/tmp/watch-subagent-test-<hex>`, сотни каталогов за прогон) пишут в общий `var/log/watch-subagent/` и неотличимы от боевых запусков — захламление и ошибочные интерпретации при разборе инцидентов.
- Параллельные инстансы (разные проекты на одних рельсах, параллельные тесты) — поддерживаемый сценарий: взаимные kill через код исключены (все kill строго по собственным PID — проверено grep по скрипту и тестам), но наблюдаемости для расследования нет.

### Варианты или путь решения (Solution Sketch)
- Журналирование в run.log при старте: PPID, cmdline родителя (до 256 символов), полный chain (watch → runner → агент) — уже частично есть (agent_started pid), добавить родителя.
- При ловле TERM/INT/HUP — журналировать сигнал, и если возможно мгновенно доступный контекст (uptime до сигнала, фаза).
- Тестовые запуски: env-маркер (например, `WATCH_LOG_AREA=test`) в WatchSubagentScriptTest-фикстурах → отдельный подкаталог `var/log/watch-subagent-tests/` (или суффикс `-test` в имени каталога) — общие каталоги остаются только для боевых запусков.
- Опционально: в README навыка — раздел «Параллельная работа нескольких инстансов/проектов» (изоляция гарантирована, атрибуция сигналов по run.log).

### Ожидаемый результат (Expected Result)
- Любой внешний SIGTERM в run.log атрибуируем: кто был родителем watch-процесса, в какой фазе получен сигнал.
- Тестовые прогоны не попадают в боевой каталог логов.

## 1. Концепция и Цель (Concept and Goal)

- Как тимлид/владелец, расследующий инциденты параллельной работы конвейеров, я хочу по run.log установить источник внешнего сигнала и отличать тестовые запуски от боевых — расследование занимает минуты, а не гадание.

## 2. Контекст и Границы (Context and Scope)

- Код: `docs/agents/skills/run-subagent/scripts/watch-subagent.sh` (стартовые журналы, trap TERM/INT/HUP), `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` (фикстуры tempDir), README навыка.
- Границы: реального «отправителя» сигнала средствами bash определить нельзя — журналируем максимум контекста (PPID-цепочка, фаза). Существующие kill-механики (по PID) не меняются.

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [x] В run.log при старте: PPID и cmdline родительского процесса watch-subagent.
- [x] В trap-обработчиках TERM/INT/HUP: журналировать номер сигнала и фазу до выхода (reason=external_signal сохраняется, дополняется).
- [x] Тестовые запуски WatchSubagentScriptTest — в изолированный каталог логов (env-маркер из фикстуры).

### 🟡 Желательно (Should Have)
- [x] README: раздел «Параллельная работа» (изоляция, атрибуция).

### ⚫ Won't Have (Не будем делать)
- Определение фактического отправителя сигнала (нет поддерживаемого API; journalctl-интеграция вне объёма).
- Изменение kill-механик (по PID) и stall/дренаж-логики.

## 4. План реализации (Implementation Plan)
1. Журналирование PPID/cmdline в старте run.
2. Обогащение trap-обработчиков.
3. Тестовая изоляция каталога логов + чистка фикстур.
4. README-раздел; тесты каталога зелёные.

## 5. Критерии приёмки (Definition of Done)
- [x] Интеграционный тест: тестовый запуск пишет лог в изолированный каталог; боевой — в общий (watchLogAreaIsolatesDefaultLogDirectory).
- [x] Интеграционный тест: TERM на watch-процесс даёт запись с сигналом и фазой (externalTermIsLoggedWithSignalAndReason: signal=TERM, reason=external_signal, parent_pid).
- [x] Существующие тесты каталога зелёные; make check зелёный.

## 6. Самопроверка (Verification)
- `WATCH_RETRY_INITIAL_DELAY=0 vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/` — зелёный.
- `make check` — зелёный.

## 7. Риски и зависимости (Risks and dependencies)
- cmdline родителя может быть длинным/секретным — обрезать до 256 символов, секретов в argv быть не должно (токены идут через env).

## 8. Источники (Sources)
- Инцидент 2026-12-10: `var/log/watch-subagent/20261210_162734-pi-backend-developer-levsha-1003890/run.log` (reason=external_signal), отчёт задачи TASK-fix-proxy-bridge-slow-reader-stall.

## 9. Комментарии (Comments)
- Создана тимлидом 2026-12-10 по указанию владельца («тот проект работает по твоим рельсам — косяк твой»): устойчивость к параллельным инстансам — зона ответственности рельс. Взаимные kill через код исключены (проверено), пробел — атрибуция и изоляция логов.
- Подтверждение владельца (2026-12-10, вечер): stocks2-конвейер гоняет сабагентов по тем же рельсам весь день (9 запусков, логи корректно изолированы в stocks2/var/log). Тайминг-цепочка убийства 16:39:20: внешний SIGTERM моему запуску → 16:39:25 stocks2 запускает Гэндальфа (163925-pi-system-architect-gandalf-1010674) — разрыв 5с, паттерн «убрать старое → запустить новое». Канал: обвязка stocks2 проверяет `pgrep -f "[w]atch-subagent"` (матчит ЛЮБЫЕ watch-subagent на машине, включая task-orchestrator) и, вероятно, чистит тем же широким паттерном перед перезапуском.
- - Коммитный охват части 1 (PR task/watch-subagent-parallel-docs): PPID/cmdline при старте, signal= в RUN SUMMARY + best-effort external_signal строка, WATCH_LOG_AREA-изоляция (26 тестовых прогонов в var/log/watch-subagent-smoke-sig3 при верификации), README/SKILL разделы. Часть 2 (следующий PR): изоляция тестов через env в фикстурах WatchSubagentScriptTest (тесты каталога пока пишут в общий каталог при обычном прогоне).
- Часть 2 (PR task/watch-subagent-test-log-isolation): дефолт WATCH_LOG_AREA=tests в runScript-фикстуре (явный WATCH_LOG_DIR теста перекрывает — приоритет контрактный), асинх-режим runScript (async: true) для TERM-сценария, три интеграционных теста (изоляция дефолтного каталога; приоритет WATCH_LOG_DIR над WATCH_LOG_AREA; внешний TERM → signal=TERM + reason=external_signal + parent_pid в RUN SUMMARY). Тесты вскрыли и устранили баг части 1: в best-effort строке external_signal остался $_sig после рефактора на _RECEIVED_SIGNAL (unset под set -u, trap падал до log_run, exit 1 вместо 143; RUN SUMMARY при этом печатался верно). Каталог 149/1310 зелёный; боевой каталог не вырос за прогон (15482 → 15482). Чекбокс Must «Тестовые запуски в изолированный каталог» отмеченный в части 1 фактически закрывается этим PR (тогда был готов только механизм скрипта, фикстура не подключена).
Рекомендация для обвязок (в README раздел «Параллельная работа»): матчить pgrep/pkill по уникальному маркеру СВОЕГО запуска — `--out-file /tmp/<uniq>.txt` (попадает в cmdline) или абсолютному пути своего проекта (`stocks2/vendor/prikotov/task-orchestrator.*watch-subagent`); общий паттерн «watch-subagent» при параллельных инстансах запрещён.

## История изменений (Change History)
- 2026-12-10 19:30:48 (1796905848): дополнена подтверждением владельца и тайминг-цепочкой инцидента 16:39:20 (stocks2), рекомендацией pgrep-паттерна для обвязок.
- 2026-12-10 19:08:30 (1796904510): создана (Тимлид Алекс).
- 2026-12-10 19:47:23 (1796906843): часть 1 реализована тимлидом: watch_pid/parent_pid/parent_cmd в RUN START, external_signal signal=X в RUN SUMMARY и best-effort строка в trap, WATCH_LOG_AREA (изоляция областей логов, конфликт с WATCH_LOG_DIR устранён — приоритет явному WATCH_LOG_DIR), раздел «Параллельные инстансы» в SKILL.md и README, env-таблица; каталог тестов 146/1294 зелёный (26 тестовых прогонов изолированно при верификации); инцидентная рекомендация pgrep-паттерна для обвязок включена |
- 2026-12-10 22:12:43 (1796915563): часть 2 реализована тимлидом: WATCH_LOG_AREA=tests дефолт в runScript-фикстуре (WATCH_LOG_DIR перекрывает), async-режим runScript, три интеграционных теста (изоляция дефолтного каталога / приоритет WATCH_LOG_DIR / внешний TERM с signal=TERM и parent_pid); тесты вскрыли баг части 1 ($_sig→_RECEIVED_SIGNAL в best-effort строке, trap падал под set -u) — исправлен; каталог 149/1310, боевой каталог не растёт |
- 2026-12-10 22:25:44 (1796916344): задача закрыта: часть 1 (#563), часть 2 (#564) слиты; DoD выполнен полностью (PPID/cmdline-атрибуция, signal= в RUN SUMMARY, WATCH_LOG_AREA-изоляция, фикс trap, env-изоляция фикстур, 149/1310) |
