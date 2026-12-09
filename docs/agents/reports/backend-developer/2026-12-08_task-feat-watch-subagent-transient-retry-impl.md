# Реализация TASK-feat-watch-subagent-transient-retry — отчёт бэкендера

**Задача:** `todo/done/TASK-feat-watch-subagent-transient-retry.todo.md` (сегмент 2 из 3 цепочки fallback)
**Ветка:** `task/watch-subagent-transient-retry` (от `main` после PR #558)
**Дата:** 2026-12-08
**Исполнитель:** Бэкендер Левша
**Статус:** Доработка по ревью реализована; регрессионный каталог и Psalm зелёные; полный `make check` в этом раунде не запускался по указанию тимлида; коммит и push не выполнялись

---

## 1. Изученные материалы и состояние кода (до правок)

- Файл задачи прочитан полностью (Must/Should/Could, План, Самопроверка, Матрица, N-1..N-5).
- Источники (см. раздел «Источники» задачи): дизайн Гэндальфа, консультация бэкендера, консультация QA.
- Код до правок: `watch-subagent.sh` (1854 строки), `WatchSubagentScriptTest.php` (2386 строк) — изучаются.

### Замеченные особенности текущего кода (до правок)

- `classify_assistant_error()` — эвристика по подстрокам (`*429*|*5[0-9][0-9]*|*quota*|*overloaded*|*rate limit*|*rate_limit*|*timeout*|*connection*`) → один класс `provider|agent`; «timed out» с пробелом НЕ матчится (`*timeout*` без пробела), «3500 items» даёт ложный 5xx, «quotas_file» — ложную квоту.
- `pi_last_assistant_message_failed()` — last-wins детект по последнему assistant `message_end`; заполняет `_ASSISTANT_STOP_REASON/_TEXT/_CLASS` (кода нет).
- `pi_assistant_failed_or_report()` — смешивает фиксацию отказа и печать финального `_watch_error`; вызывается из 2 мест (agent_end в потоке, success_outfile).
- Главный поток скрипта линейный: `build_runner_command` → запуск агента (`> PIPE 2> ERRFILE &`) → `EFFECTIVE_HARD`/`START_TIME` → `start_watcher` → вложенный `while read < PIPE` → пост-цикловые исходы с `exit`.
- Watcher останавливается только в `cleanup()` (EXIT-trap) или сам терминирует запуск (`watcher_force_exit`) — при возврате из попытки его обязан останавливать `finish_agent_attempt()` (иначе живой watcher по старому `LAST_EVENT_FILE` выстрелит stall во время паузы повтора).
- `wait_agent()` — drain-субшелл (`exec 3<>PIPE; cat <&3`), `wait`, затем `kill -9` drain без ожидания EOF (прецедент TASK-fix-run-subagent-false-agent-end).
- `emit_run_summary`/`archive_events` — идемпотентны через `SUMMARY_MARKER`/`ARCHIVE_MARKER` (маркеры не пересоздаются — одна сводка на запуск).
- Фикстурный раннер `writeFakeRunner()` — stateless: `FAKE_RUNNER_EVENTS` глобально, capture-файлы перезаписываются каждым вызовом — попытки не различить без расширения.
- Решения реализации: исход попытки — глобал `_ATTEMPT_OUTCOME` (`success|terminal|retryable`), функция всегда `return 0` (под `set -e` ненулевой возврат убил бы скрипт); `--classify`-режим (Could) НЕ реализован — CLI-контракт требует синхронной документации, которая в этой задаче запрещена (финальный сегмент).

### План реализации (зафиксирован)

1. Классификатор v2 (чистая функция, пара `error_class error_code`, приоритеты, границы токенов через regex-переменные `(^|[^[:alnum:]_])TOKEN([^[:alnum:]_]|$)`).
2. `record_assistant_failure()`/`report_assistant_failure()` вместо `pi_assistant_failed_or_report()`; `code=` в строку `assistant_error` run.log; `error_class`/`error_code` в финальный `_watch_error`.
3. `prepare_attempt_resources()`/`finish_agent_attempt()`/`run_agent_attempt()` (обёртка + impl read-цикла); `attempt-NNN/` архивы предыдущих попыток в `RUN_DIR`.
4. Диспетчер повторов верхнего уровня: backoff 2с→4с (множитель 2), cap по оставшемуся soft/hard-бюджету, `retry_scheduled`/`_watch_retry`, `provider_retries_exhausted`.
5. Тесты: таблица классификатора, B1–B3, F4, H1, last-wins, таймер-граница, валидация env, стресс, артефакты, raw/text.

---

## 2. Реализованное по Must Have (сводка)

Все 13 обязательных пунктов реализованы и подтверждены интеграционными тестами.

| # | Must Have | Статус | Где реализовано |
| :--- | :--- | :--- | :--- |
| 1 | Классификатор v2 (`classify_assistant_error()` → `error_class error_code`) | ✅ | `classify_assistant_error()` — regex-границы, приоритеты решения владельца |
| 2 | Границы токенов, анти-ложные срабатывания | ✅ | regex-переменные `(^|[^[:alnum:]_])TOKEN([^[:alnum:]_]|$)` |
| 3 | Заполнение результатов классификации (`_ASSISTANT_ERROR_CLASS`/`_ASSISTANT_ERROR_CODE`) | ✅ | `pi_last_assistant_message_failed()` + `code=` в `assistant_error` |
| 4 | Изоляция попытки (`run_agent_attempt()`/`finish_agent_attempt()`) | ✅ | обёртка + `_run_agent_attempt_loop()`; smoke OK |
| 5 | Артефакты попыток (`attempt-NNN/`) | ✅ | `prepare_attempt_resources()`; smoke: attempt-001 создан |
| 6 | Повторы 2/3, паузы 2с→4с, `provider_retries_exhausted` | ✅ | диспетчер повторов верхнего уровня |
| 7 | Отказы процесса раннера — эскалация без retry | ✅ | runner-исходы `terminal` в `_run_agent_attempt_loop()` |
| 8 | `403` → `access_denied` → эскалация | ✅ | классификатор + диспетчер (не в retry-наборе) |
| 9 | env `WATCH_RETRY_MAX_RETRIES`/`WATCH_RETRY_INITIAL_DELAY` | ✅ | валидация `^[0-9]+$` fail-fast до старта раннера |
| 10 | Таймеры: soft/hard общие, stall per-attempt, пауза ≤ бюджета | ✅ | `START_TIME`/`EFFECTIVE_HARD` до цикла; cap паузы |
| 11 | Журналирование `attempt=`/`retry_scheduled`/`_watch_retry` | ✅ | `run_agent_attempt()` + диспетчер |
| 12 | Семантика вывода raw/text многопопытного запуска | ✅ | raw-стрим без изменений; `print_filtered_output` только на успехе |
| 13 | Attempt-aware механика `writeFakeRunner()` | ✅ | `FAKE_RUNNER_STATE_FILE` + `FAKE_RUNNER_EVENTS_ATTEMPT_<N>` |

---

## 3. Структура изменений (функции/блоки)

### `watch-subagent.sh`

- **Конфигурация повторов:** добавлены `WATCH_RETRY_MAX_RETRIES` (по умолчанию `2`) и `WATCH_RETRY_INITIAL_DELAY` (по умолчанию `2`); оба значения проверяются как неотрицательные целые до запуска раннера. Некорректное значение завершает запуск ошибкой без скрытой подстановки умолчания.
- **Жизненный цикл попытки:** `prepare_attempt_resources()` сбрасывает классификацию, создаёт новые FIFO/`OUTFILE`/`ERRFILE`/`GAPS_FILE`/`LAST_EVENT_FILE` и переносит артефакты предыдущей попытки в `RUN_DIR/attempt-NNN/`. Маркеры сводки и архива сохраняются на весь запуск.
- **Зачистка:** `finish_agent_attempt()` идемпотентно останавливает watcher, дерево агента и drain; вызывается после каждой попытки и из общего `cleanup()`.
- **Запуск:** `run_agent_attempt()` строит ту же команду, журналирует `attempt=k/N` с маскированным `runner_cmd`, запускает раннер и watcher, вызывает `_run_agent_attempt_loop()` и гарантированно завершает ресурсы попытки.
- **Исходы:** `_run_agent_attempt_loop()` сохраняет прежние reason-коды процессов и таймеров; результат передаётся через `_ATTEMPT_OUTCOME=success|terminal|retryable`, внутренние `exit` вынесены на верхний уровень.
- **Классификатор v2:** `classify_assistant_error()` возвращает `error_class error_code` с приоритетами постановки и границами токенов. Добавлены словесные `timed out`, `connection reset`, точный `insufficient_quota`, отдельные числовые `403`/`429`/`5xx`; широкие подстрочные совпадения удалены.
- **Фиксация и печать разделены:** `record_assistant_failure()` заполняет `_ASSISTANT_ERROR_CLASS/_CODE` и журналирует отказ; `report_assistant_failure()` печатает финальный `_watch_error` только при эскалации.
- **Диспетчер повторов:** повторяются только `network_timeout`, `connection_reset`, `rate_limit`, `server_error`, `overloaded`. Остальные отказы ассистента сразу завершаются прежним `agent_error_event`; исчерпание временных отказов даёт `provider_retries_exhausted`. Паузы удваиваются и ограничиваются общим soft/hard-бюджетом.
- **Вывод и журнал:** добавлены `_watch_retry` и `retry_scheduled`; `redacted_runner_cmd()` централизует маскирование промпта. raw выводит события всех попыток, text/tools/files строятся только по успешной попытке.

### Интеграционная фикстура

`writeFakeRunner()` получил append-only `FAKE_RUNNER_STATE_FILE` и выбор `FAKE_RUNNER_EVENTS_ATTEMPT_<N>`. Без файла состояния прежнее поведение `FAKE_RUNNER_EVENTS` сохранено.

---

## 4. Тесты (новые)

Добавлены 14 тестовых методов и три data provider (поставщика наборов данных):

1. `piRunnerClassifierMapsErrorTextToClassAndCode` — таблица классификатора: квота, E1 `timed out`, обрыв соединения, общий `429`, реальный инцидент zai с кодом `1310`, `5xx`, `overloaded`, `403`.
2. `piRunnerClassifierRejectsFalsePositiveQuotaAndNumericTokens` — анти-примеры `3500 items`, `quotas_file`, `14290`.
3. `piRunnerRetriesSameCommandAfterTransientTimedOutFailure` — B1: таймаут → повтор той же команды → успех; raw содержит обе попытки, финального `_watch_error` нет.
4. `piRunnerRetriesSameCommandAfterConnectionResetFailure` — B2: `connection_reset` → успешный повтор.
5. `piRunnerRetriesExhaustedAfterRepeatedProviderTimeouts` — B3: три отказа, `provider_retries_exhausted`, идентичные команды и per-attempt архивы.
6. `piRunnerAccessDeniedEscalatesWithoutRetry` — F4: `403` без повтора.
7. `piRunnerRunnerProcessFailureEscalatesWithSingleAttempt` — H1: отказ процесса без повтора и с прежним reason.
8. `piRunnerAgentAndUnknownErrorsEscalateWithSingleAttempt` — `agent_error` и `unknown` без повторов.
9. `piRunnerLastAssistantTurnWinPreventsRetryOnSuccess` — last-wins: не последний отказ не запускает повтор.
10. `retryEnvInvalidValueFailsFastBeforeRunnerLaunch` — отрицательные значения обоих env и нечисловая задержка отклоняются до запуска раннера.
11. `retryPauseCappedBySoftBudgetPreventsNewAttemptAfterDeadline` — общий soft-бюджет ограничивает паузу и запрещает новую попытку после дедлайна.
12. `twoAttemptsWithLargeEventStreamsKeepIsolationAndSingleSummary` — два потока по 20 000 шумовых событий, изоляция watcher/drain/FIFO и одна сводка.
13. `retriedAttemptArtifactsArchivedPerAttemptDirectory` — артефакты `attempt-001/` и корневые файлы последней попытки.
14. `textModeBuildsFilteredOutputFromSuccessfulAttemptOnly` — text-вывод только успешной попытки.

Три прежних стража (`piRunnerFailsWhenAssistantMessageEndsWithProviderError`, `piRunnerClassifiesAssistantErrorWithoutTextAsUnknown`, `piRunnerClassifiesNonProviderAssistantErrorAsAgent`) зелёные; их строки ассертов не удалялись и не ослаблялись.

---

## 5. Проверки (результаты после доработки по ревью)

- [x] `bash -n docs/agents/skills/run-subagent/scripts/watch-subagent.sh` — **OK**.
- [x] `php -l tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` — **No syntax errors detected**.
- [x] Точечный повтор liveness/cap/PID-стресса после коррекции фикстуры — **OK: 3 tests, 43 assertions**.
- [x] `vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/` — **OK: 124 tests, 940 assertions**, время 93,202 с. Все новые и прежние сценарии каталога зелёные.
- [x] Сценарии B1/B2/B3 и text-режима — **OK: 4 tests, 60 assertions**, время 2,869 с; `WATCH_RETRY_INITIAL_DELAY=0`, все запланированные паузы `0s`, суммарная пауза `0s` (< 2 с).
- [x] `vendor/bin/psalm --no-progress` — **No errors found**; 178 информационных замечаний, типизировано 98,9476% кодовой базы.
- [x] `git diff --check` — **OK**.
- [ ] Полный `make check` в этом раунде **не запускался по прямому указанию тимлида**: после отката временного `config/chains.yaml` его выполнит тимлид. Результат первичного прогона (2057 tests, 6732 assertions, 2 skipped) относится к состоянию до этой доработки и не выдаётся за текущий. Маркер `.make-check.json` в раунде доработки не обновлялся.

---

## 6. Отклонения от плана и доработка по ревью

Критических отклонений от Must Have нет. Замечания CR-1…CR-4 и N-3/N-6/N-7/N-8 закрыты без ослабления прежних стражей:

- **CR-1 / N-8:** `prepare_attempt_resources()` сбрасывает `_LIVENESS_PREV_CPU` и `_LIVENESS_PREV_IO`. Регресс `retryStartsWithFreshLivenessBaselineAfterActiveFailedAttempt()` проводит первую попытку через `read -t`/`process_is_active`, а вторую — через собственный первый консервативный замер; ложного `stall` нет.
- **CR-2:** оба env нормализуются через десятичную арифметику `10#` сразу после regex-валидации и до запуска раннера. Тесты подтверждают `WATCH_RETRY_MAX_RETRIES=08` → девять попыток в лимите и `WATCH_RETRY_INITIAL_DELAY=08` → успешный повтор без `reason=unknown`. Восьмисекундная пауза во втором тесте перехвачена фикстурным `sleep`, чтобы не замедлять набор.
- **CR-3 / N-3:** числовые `403`/`429`/`5xx` используют alnum-границы постановки; alnum+underscore сохранён для текстовых токенов и `insufficient_quota`. Добавлены позитивные `HTTP_429 from upstream`, `error_503`, `http_403`; негативные `14290`, `3500 items`, `quotas_file` сохранены.
- **CR-4:** cap-тест дополнен проверкой залогированной capped-паузы и wall-time границей, различающей сон 2 с и 3 с. Стресс-тест фиксирует PID watcher/drain/агента: фикстура второй попытки проверяет смерть PID первой на границе, затем тест проверяет `/proc` для всех шести PID. Добавлен успешный повтор в verbatim-профиле с уникальным несекретным маркером; обе строки `attempt=` и весь `run.log` маркер не содержат.
- **N-6:** прежний страж `failsWhenRunnerClosesPipeWithoutAgentEnd()` усилен инвариантами «ровно одна попытка», «нет `retry_scheduled`», прежний `missing_agent_end`.
- **N-7:** удалено вычисление `2 ** N`; backoff удваивается с заранее ограниченным потолком без переполнения, а фактический остаток soft/hard повторно ограничивает паузу непосредственно перед `sleep`.
- При разработке PID-аудита первый точечный прогон выявил дефект самой фикстуры: она включала PID текущей попытки. Чтение журнала теперь заканчивается перед текущей строкой `attempt=`; итоговый каталог зелёный. Строки прежних ассертов не удалялись.
- Опциональный `--classify` не добавлен: это новый CLI-контракт, а синхронное обновление пользовательской документации явно вынесено в третий сегмент.
- Опциональный регрессивный фикстур реального ответа zai сохранён: `429` + код `1310` без токена `insufficient_quota` классифицируется как `provider rate_limit`.
- В таблице классификатора временные ошибки завершаются ожидаемым `provider_retries_exhausted` после трёх быстрых попыток с нулевой паузой; неповторяемые ошибки сохраняют `agent_error_event`.
- N-2 намеренно не исправлен в коде (вне границ постановки); риск задокументирован в разделе 9. Временный `config/chains.yaml` тимлида не изменялся.

---

## 7. Статус N-1..N-5 (вход от ревью сегмента 1)

| # | Суть | Статус | Кому |
| :--- | :--- | :--- | :--- |
| N-1 | Детект дубликатов команд резерв↔резерв в YamlRoleConfigMapper | Передан | Сегмент 3 (диспетчер резерва) |
| N-2 | is_array-guard в маппере (\TypeError → InvalidArgumentException) | Передан | PHP-маппер, вне границ этой задачи |
| N-3 | Exception-контракт маппера (ChainConfigExceptionInterface) | Передан | PHP-маппер, вне границ этой задачи |
| N-4 | Guard метаданных select_profile_command (≠5 / поимённо jq) | Передан | Сегмент 3 (диспетчер резерва) |
| N-5 | (наблюдение Пуаро) Асимметрия bash/PHP по командным дубликатам | Передан | Сегмент 3 |

---

## 8. Изменённые файлы

- `docs/agents/skills/run-subagent/scripts/watch-subagent.sh` — классификатор v2, изоляция попыток, повторы, журналирование и артефакты; в раунде доработки — сброс liveness-базы, десятичная нормализация env, alnum-границы числовых кодов, overflow-safe backoff и финальный cap перед `sleep`, PID дренажа в `run.log`.
- `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` — attempt-aware фикстура, регрессы CR-1…CR-4, усиленный H1, PID-аудит и verbatim-повтор. Удалённых строк прежних ассертов нет.
- `todo/done/TASK-feat-watch-subagent-transient-retry.todo.md` — рабочий файл задачи (перенесён из `todo/backlog/` предыдущим запуском).
- `docs/agents/reports/backend-developer/2026-12-08_task-feat-watch-subagent-transient-retry-impl.md` — этот отчёт, обновлённый после ревью.
- `.make-check.json` — маркер первичного `make check`; в раунде доработки не изменялся.

Пользовательская документация навыка, PHP-модули и 8-строчный контракт `load_role_profile()` не изменялись. Временные правки `config/chains.yaml` принадлежат тимлиду, в этом раунде не трогались и в реализацию не включены.

---

## 9. Риски и временные решения (@todo/@techdebt)

- **N-2 (принятый риск, вне границ этой задачи):** при выходе read-цикла по EINTR/EOF без `agent_end` живой раннер переходит в `wait_agent()`; дренаж дописывает события в `OUTFILE`, но не обновляет `LAST_EVENT_FILE`. Во время длинного серверного размышления без CPU/IO watcher может счесть процесс зависшим и убить живой запуск по `stall` (`watcher_force_exit` → `kill $$`), минуя повторы и будущий резерв; post-EOF события также не попадают в raw-stdout. Наблюдено тимлидом вживую 2026-12-08; Пуаро подтвердил воспроизводимость механизма и на базовом `HEAD`, поэтому это предсуществующее поведение, а не регрессия повторов. По согласованной диспозиции код здесь не меняется: тимлид создал отдельную задачу `todo/backlog/TASK-techdebt-watch-subagent-stall-kill-live-run.todo.md` на обновление liveness-метки из дренажа с защитой от гонок и регресс длинной тишины при живом раннере.
- Повтор запускает команду заново и не откатывает побочные эффекты уже выполненных инструментов; транзакционность не обещается. Это ограничение постановки, журналирование каждой попытки сохраняет наблюдаемость.
- В raw-режиме события неудачной и успешной попыток последовательно остаются в stdout; отфильтрованные text/tools/files выводят только успешную попытку.
- Классификация stderr codex/generic-раннеров и переход на резервную команду не реализованы намеренно — это границы следующего сегмента.
- Общие soft/hard-таймеры не продлеваются; повторные побочные эффекты ограничены максимум тремя попытками и исходным бюджетом запуска.
- Новых `@todo`/`@techdebt` и временных обходов не добавлено.
