---
type: feat
created: 2026-12-07 12:17:46 (1796645866)
due: 
started: 2026-12-08 01:53:27 (1796694807)
completed: 2026-12-08 05:35:36 (1796708136)
cancelled: 
value: V2
complexity: C3
priority: P3
cost_plan: 
cost_fact: 
depends_on: TASK-feat-role-fallback-chain-contract
epic: 
author: Тимлид Алекс (pi@glm-5.4~high)
assignee: Бэкендер Левша (pi)
consultants: ["Архитектор Гэндальф (pi)", "Бэкендер Левша (pi)", "Тестировщик Бэка Хаус (pi)"]
reviewer: Ревьювер Бэка Пуаро (pi)
approver: 
informed: []
branch: task/watch-subagent-transient-retry
pr: https://github.com/prikotov/task-orchestrator/pull/559
status: done
---

# TASK-feat-watch-subagent-transient-retry: Повторы той же команды при временных отказах провайдера и изоляция попытки в watch-subagent.sh

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Временный сбой сети (обрыв соединения, таймаут запроса) останавливает шаг конвейера: хотя в большинстве случаев достаточно просто повторить ту же команду, сабагент завершается ошибкой, и человек перезапускает шаг вручную.
- Скрипт запуска сабагента ненадёжно понимает, чем именно закончился запуск: фраза «timed out» («время вышло») вообще не распознаётся как сетевой сбой, а случайные числа и слова в тексте ошибки («3500 items», «quotas_file», «14290») ошибочно считаются отказом сервера или исчерпанием квоты — из-за этого возможны и ложные срабатывания, и пропуски настоящих сбоев.
- Повторный запуск команды сопряжён с риском «смешения»: события и процессы первой попытки (наблюдатель таймеров, дренаж потока вывода) могут уцелеть и испортить вторую попытку — вплоть до принудительного убийства уже работающей команды.

### Варианты или путь решения (Solution Sketch)
- Точно классифицировать причину отказа последнего хода ассистента: «класс» (поставщик/агент/неизвестно) плюс «код» (исчерпание квоты, таймаут сети, обрыв соединения, лимит частоты, ошибка сервера, перегрузка, отказ доступа) — с границами токенов (точные совпадения слов и чисел), чтобы случайные подстроки не путали классификатор.
- Выделить одну попытку выполнения команды в отдельный изолированный блок: свои потоки событий, свой наблюдатель, свой дренаж — и гарантированно убирать их за собой перед следующей попыткой.
- При временных отказах повторять ту же команду до двух раз с растущей паузой (2 секунды, затем 4); общие таймеры всего запуска не продлеваются. Перехода на резервную команду в этой задаче нет.

### Ожидаемый результат (Expected Result)
- Временные сетевые сбои закрываются автоматическими повторами той же команды без участия человека; попытки идентичны и различимы в журнале запуска.
- Если все попытки исчерпаны — запуск завершается понятной причиной `provider_retries_exhausted` («повторы провайдера исчерпаны»), без тихого перехода на другую команду.
- Настоящие ошибки задания (длинный промпт, ошибки инструментов) и отказы самого процесса запуска не маскируются повторами: они сразу видны человеку; события попыток не смешиваются.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story или Job Story)
> **Job Story:** Когда поставщик модели сабагента временно недоступен (таймаут, обрыв соединения), я хочу, чтобы скрипт сам повторил ту же команду несколько раз с паузой, чтобы конвейер не вставал из-за мимолётного сбоя и ручного перезапуска.

### Цель по SMART (Goal)
- **S (конкретно):** в `docs/agents/skills/run-subagent/scripts/watch-subagent.sh`: (а) классификатор ошибок v2 — `classify_assistant_error()` возвращает пару `error_class` (`provider|agent|unknown`, обратная совместимость) + `error_code` (`insufficient_quota|network_timeout|connection_reset|rate_limit|server_error|overloaded|access_denied|agent_error|unknown`) с границами токенов; (б) изолированная попытка — `run_agent_attempt()`/`finish_agent_attempt()` (FIFO, watcher, drain — на попытку); (в) диспетчер повторов — до 2 повторов (3 попытки) на команду с паузами 2с → 4с для `network_timeout|connection_reset|rate_limit|server_error|overloaded`, терминальный `reason=provider_retries_exhausted` без перехода на резерв.
- **M (измеримо):** интеграционные тесты с фикстурным pi-раннером: сбой → повторы той же команды → успех (ровно 2 вызова одной команды); исчерпание → ровно 3 вызова, `exit 1`, `reason=provider_retries_exhausted`, резерв не вызывался; таблица классификатора (вход текста ошибки → класс/код) зелёна, включая анти-примеры «3500 items»/«quotas_file»/«14290»; после каждой попытки нет живых процессов (watcher/drain/агент); все существующие сценарии каталога и стражи контракта — зелёные без правок.
- **A (достижимо):** прецеденты: классификация отказа (PR #557, `TASK-fix-watch-subagent-false-success-on-provider-error`), дедлок FIFO/drain (`TASK-fix-run-subagent-false-agent-end`), фикстурные раннеры `WatchSubagentScriptTest::writeFakeRunner()`, env-прецеденты таймингов (`WATCH_WATCHER_INTERVAL` и др.).
- **R (релевантно):** второй сегмент цепочки: механика попыток — фундамент диспетчера резервного запуска (`TASK-feat-runner-provider-fallback`); снятие человека из цикла реакции на мимолётные сбои (инциденты 2026-06-17, 2026-12-06).
- **T (ограничено):** второй PR цепочки из трёх PR (после `TASK-feat-role-fallback-chain-contract`, от актуального `main`, без stacked PR); тесты повторов проходят с суммарной паузой менее 2 секунд (env-инъекция таймингов).

## 2. Контекст и Границы (Context and Scope)

*   **Где делаем:**
    *   `docs/agents/skills/run-subagent/scripts/watch-subagent.sh` (весь контур запуска): классификация (`classify_assistant_error()` ~стр. 1023, `pi_last_assistant_message_failed()` ~стр. 1043, `pi_assistant_failed_or_report()`), подготовка ресурсов (~стр. 860–890), точка запуска агента и исходы (~стр. 1396–1590), `wait_agent()` (~стр. 955), `start_watcher()`/`watcher_force_exit`, `cleanup()` (~стр. 1344), `emit_run_summary()` (~стр. 1153).
    *   Тесты: `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` (включая минимальную attempt-aware механику фикстуры для повторов).
*   **Текущее поведение:** один запуск = одна попытка; при отказе последнего хода ассистента — `agent_error_event` с `error_class=provider|agent|unknown` (PR #557); классификатор эвристический (подстроки `*timeout*`, `*connection*`, `*quota*`): словесное «timed out» не распознаётся, «3500 items» даёт ложный `5xx`, «quotas_file» — ложный `quota`; механизмов повторов нет; таймеры soft/hard/stall считаются на единственный запуск.
*   **Прецеденты для переиспользования:** `TASK-fix-run-subagent-false-agent-end` (правила дренажа: `wait_agent()` ведёт drain параллельно с `wait`, не ждать EOF, завершение drain принудительное); `TASK-fix-watch-subagent-false-success-on-provider-error` (детект отказа последнего хода ассистента — вход классификации); `writeFakeRunner()` (фикстурный pi-раннер, `FAKE_RUNNER_EVENTS`); env-прецеденты `WATCH_WATCHER_INTERVAL`, `WATCH_STALL_RESPECT_LIVENESS`, `WATCH_KEEP_TMP`.
*   **Критичные конвенции:** кодовая база этой задачи — bash-скрипт навыка (вне DDD-слоёв, [Содержание конвенций](../../docs/conventions/index.md) к нему не применяется); при правках тестов — общие правила [Тестирования](../../docs/conventions/testing/index.md).
*   **Границы (Out of Scope):**
    *   **Перехода на резервную команду нет** (нет fallback ни при каком исходе): `insufficient_quota` до `TASK-feat-runner-provider-fallback` завершается прежним `agent_error_event`; список резервов читается контрактом `TASK-feat-role-fallback-chain-contract`, но диспетчер перехода — третья задача цепочки.
    *   Документация пользовательского контура (`SKILL.md`, `README.md` навыка, `docs/guide/troubleshooting.md`, примеры в `config/chains.yaml`) — финальный сегмент `TASK-feat-runner-provider-fallback` («Согласованность документации» требует обновить все документы разом); здесь — только PHPDoc-подобные комментарии кода и пояснения в тестах.
    *   Полный stateful-фикстурный раннер (выбор ответа по имени профиля/модели, append-only capture argv) и сквозные сценарии матрицы ошибок — `TASK-feat-runner-provider-fallback`; здесь — минимальная attempt-aware механика для тестов повторов.
    *   Новые терминальные `reason` кроме `provider_retries_exhausted` (`fallback_exhausted` — третья задача); новые поля `RUN SUMMARY` (счётчики `attempts_total`/`retries_total`/`fallbacks_total`/`fallback_used`/`final_profile`) — третья задача; здесь — строки `attempt=` и `retry_scheduled` в `run.log` и промежуточный `_watch_retry`.
    *   Классификация stderr `codex` и generic-раннеров (текстовый контракт нестабилен — допущение проектирования): их исходы не меняются.
    *   Изменение 8-строчного контракта `load_role_profile()`; правки PHP-модулей; env-канал конфигурации резерва.

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [x] Классификатор v2: `classify_assistant_error()` — чистая функция текста ошибки → пара `error_class error_code`; `error_class` — `provider|agent|unknown` (обратная совместимость), `error_code` — `insufficient_quota|network_timeout|connection_reset|rate_limit|server_error|overloaded|access_denied|agent_error|unknown` (решение владельца 2026-12-07, раунд 2, п. 14); приоритет матчинга: `insufficient_quota` → `access_denied` → `rate_limit` → `overloaded` → `server_error` → сеть (`network_timeout`/`connection_reset`) → `agent_error`; пустой текст при `stopReason=error` → `unknown unknown`. **Проверка:** таблица фикстур «вход `errorMessage` → ожидаемые класс/код» интеграционными тестами (включая E1: «Request timed out after 30s» → `provider network_timeout`, регрессивный фикс: сегодня даёт `agent`).
- [x] Границы токенов и анти-ложные срабатывания: `429` и `5[0-9]{2}` распознаются только как отдельные числовые токены (`(^|[^[:alnum:]])429([^[:alnum:]]|$)` — не внутри `14290`, не в «3500 items»); `insufficient_quota` — точный токен (подчёркивание — часть токена), общий матчинг `quota` не используется; фразы `timed out`, `connection reset by peer` — с одним или несколькими пробелами между словами; паттерны `*connection*`, `*quota*`, `*timeout*`, `*5[0-9][0-9]*` запрещены. **Проверка:** негативные тесты: «Indexed 3500 items» → `agent_error`, «Loaded quotas_file for project» → `agent_error`, «14290» → не `rate_limit`; позитивные: «429: {"code":"insufficient_quota"}» → `insufficient_quota`, «Connection reset by peer» → `connection_reset`.
- [x] Заполнение результатов классификации: `pi_last_assistant_message_failed()` устанавливает `_ASSISTANT_ERROR_CLASS` и `_ASSISTANT_ERROR_CODE`; `pi_assistant_failed_or_report()` разделена на фиксацию отказа и печать финальной ошибки — промежуточный отказ попытки не печатает финальный `_watch_error` всего запуска. **Проверка:** тест «повтор успешен после сбоя» — stdout/stderr не содержит финального `_watch_error`, `exit 0`; финальный `_watch_error` присутствует только при истинном неуспехе и содержит `error_class`/`error_code`.
- [x] Изоляция попытки: `run_agent_attempt()` (запуск агента, `start_watcher`, read-цикл, `wait_agent`, определение исхода) и `finish_agent_attempt()` (идемпотентная остановка `WATCHER_PID`/`AGENT_PID`/`PIPE_DRAIN_PID`; не ждать EOF drain, завершать принудительно — правила прецедента `TASK-fix-run-subagent-false-agent-end`); на каждую попытку — новые FIFO, `OUTFILE`/`ERRFILE`/`GAPS_FILE`/`LAST_EVENT_FILE`; маркеры сводки (`SUMMARY_MARKER`/`ARCHIVE_MARKER`) не пересоздаются — одна `RUN SUMMARY` на запуск; `EFFECTIVE_HARD`/`START_TIME` вычисляются один раз до цикла; внутренние `exit` заменены на результат функции, окончательный `exit` и `trap cleanup` — на верхнем уровне. **Проверка:** стресс-тест «две попытки, каждая с большим потоком событий» — нет дедлока/SIGPIPE; после каждой попытки нет живых PID (watcher/drain/агент); ассерты «ровно одна `=== RUN SUMMARY ===`» в новых тестах.
- [x] Артефакты попыток: предыдущие попытки сохраняются в каталогах `attempt-001/`, `attempt-002/` … внутри `RUN_DIR`; одиночная попытка сохраняет текущие корневые имена (`events/events.ndjson`, `runner.stderr`, `gaps.tsv`) — старые стражи архива зелёные; при повторах последняя попытка держит корневые имена. **Проверка:** тест одиночной попытки (существующие стражи архива не тронуты); тест двух попыток (каталоги попыток существуют, финальные имена указывают на последнюю).
- [x] Повторы: 2 повтора (3 попытки на команду), паузы 2с → 4с (множитель задержки фиксирован 2; решение владельца 2026-12-07, раунд 2, п. 10); повторяются `network_timeout`, `connection_reset`, `rate_limit`, `server_error`, `overloaded` (429 без `insufficient_quota` — Retry с паузой, 5xx — Retry, `overloaded` — Retry с паузой; решение владельца, раунд 2, п. 8); **не** повторяются `insufficient_quota`, `access_denied`, `agent_error`, `unknown` и отказы процесса раннера; исчерпание повторов → `reason=provider_retries_exhausted`, **без** перехода на резерв (решение владельца, раунд 2, п. 15); обёртка повторов — вокруг `run_agent_attempt()`, не рекурсивный перезапуск скрипта. **Проверка:** B1 («Request timed out» → повтор → успех: ровно 2 вызова одной команды, `exit 0`); B2 («Connection reset by peer» → повтор → успех); B3 (все 3 попытки сбой: ровно 3 вызова, `exit 1`, `reason=provider_retries_exhausted`, резерв не вызывался); счёт попыток — по строкам `attempt=` в `run.log`.
- [x] Отказы процесса раннера вне потока событий (`runner_failed_after_agent_end`, `runner_failed`, `missing_agent_end` и прочие исходы не-ассистента) → эскалация без retry и fallback, ровно одна попытка; существующие reason-коды этих исходов сохраняются (решение владельца, раунд 2, п. 9 — строка матрицы ошибок). **Проверка:** тест H1 (`agent_end` + ненулевой exit; pipe закрыт без `agent_end`) — `exit 1`, 1 `attempt=`, прежний `reason`.
- [x] `403 Forbidden` (`access_denied`) → эскалация без повторов и без резерва (решение владельца, раунд 2, п. 8). **Проверка:** тест F4 — ровно 1 попытка, `error_code=access_denied`, `exit 1`.
- [x] env-инъекция таймингов повторов: `WATCH_RETRY_MAX_RETRIES` (по умолчанию 2) и `WATCH_RETRY_INITIAL_DELAY` (по умолчанию 2) — переопределяемы для тестов, с валидацией неотрицательных целых; это канал таймингов, **не** env-канал конфигурации резерва (список команд — только `config/chains.yaml`; разграничение по решению владельца, раунд 2, п. 10). **Проверка:** тесты повторов выполняются с `WATCH_RETRY_INITIAL_DELAY=0` и проходят с суммарной паузой менее 2 секунд; тест валидации отрицательного значения.
- [x] Таймеры: `soft_timeout`/`hard_timeout` — общие на весь запуск от первого `START_TIME`, не продлеваются и не умножаются на число попыток; `stall_timeout` — от последнего события текущего процесса (база liveness — новая на каждую попытку); пауза повтора ограничивается оставшимся бюджетом (пробуждения за пределами потолка не происходит); `soft_timeout|hard_timeout|stall` самого скрипта — терминальные исходы, не «timed out» провайдера (не повторяются). **Проверка:** тест «общий soft срабатывает во время паузы повтора» — запуск завершается по soft, новая попытка не стартует; таймерные тесты без настроенного резерва не изменили поведения.
- [x] Журналирование повторов: старт попытки — строка `attempt=<k>/<N> profile=<имя> runner_cmd=<redacted>` (маскирование `@user-prompt` сохраняется — `runLogMasksPromptInVerbatimMode` зелёный); повтор — `retry_scheduled next_attempt=<k> reason=<error_code> pause=<s>s`; промежуточные события — машинночитаемый `_watch_retry` (не `_watch_error`); финальный `_watch_error` содержит `error_class`, `error_code`, `reason`. **Проверка:** ассерты строк `run.log` в тестах B1–B3; промпт не течёт в `run.log` при повторах; в выводе нет `_watch_error` при успехе после повтора.
- [x] Семантика вывода многопопытного запуска (консультация бэкендера, требование Т3): в `raw`-режиме события всех попыток остаются в stdout в порядке поступления (смешение неизбежно — события уже ушли потребителю); предупреждения и ошибки — в stderr; в `text`/`tools`/`files` отфильтрованный вывод строится только по успешной попытке. **Проверка:** тест «повтор в raw» — stdout содержит события обеих попыток; тест «повтор в text» — только вывод успешной попытки.
- [x] Минимальная attempt-aware механика фикстуры для тестов повторов: `writeFakeRunner()` получает счётчик вызовов (append-only) и выбор событий по номеру попытки (например, `FAKE_RUNNER_EVENTS_ATTEMPT_2`); полный stateful-фикстурный раннер (выбор по имени профиля/модели, append-only capture argv) — в `TASK-feat-runner-provider-fallback`. **Проверка:** тесты B1/B3 используют механику (события попыток различаются), счётчик вызовов переживает все попытки.

### 🟡 Желательно (Should Have)
- [x] Граница «last wins» (последний ход решает): отказ не-последнего хода ассистента внутри одной попытки не запускает повтор, если попытка в итоге успешна — прежнее поведение сохраняется явным тестом-границей. **Проверка:** существующий `piRunnerSucceedsWhenProviderErrorIsNotLastAssistantTurn` зелёный + новый ассерт «повторов нет».

### 🟢 Опционально (Could Have)
- [ ] Выделение классификатора в вызываемый режим скрипта (например, `--classify "<текст>"`) для точечных тестов функции без полного прогона. **Проверка:** команда возвращает пару `error_class error_code` для переданного текста.

### ⚫ Не будем делать (Won't Have)
- [x] Перехода на резервную команду при любом исходе: `insufficient_quota` до `TASK-feat-runner-provider-fallback` завершается прежним `agent_error_event` (диспетчер перехода — третья задача цепочки). **Проверка:** в тестах этой задачи нет настроенного списка резервов; `fallback_*`-маркеры не появляются.
- [x] Полный stateful-фикстурный раннер (выбор ответа по имени профиля/модели, append-only capture argv) и сквозные сценарии матрицы ошибок (A1/A2, G, I1 и др.) — `TASK-feat-runner-provider-fallback`. **Проверка:** фикстура расширяется только минимальной механикой попыток.
- [x] Документации пользовательского контура (`SKILL.md`, `README.md` навыка, `docs/guide/troubleshooting.md`, примеры `config/chains.yaml`) — финальный сегмент цепочки; здесь — только комментарии кода и тестов. **Проверка:** diff не содержит изменений перечисленных документов.
- [x] Новых терминальных `reason` кроме `provider_retries_exhausted`; новых полей `RUN SUMMARY` (`attempts_total`, `retries_total`, `fallbacks_total`, `fallback_used`, `final_profile`) — третья задача. **Проверка:** `emit_run_summary()` не получает новых полей.
- [x] Классификации текстов ошибок `codex`/generic-раннеров (допущение проектирования: стабильного контракта нет) — их исходы не меняются. **Проверка:** существующие codex/generic-сценарии зелёные без правок.
- [x] Квота (`insufficient_quota`) не повторяется и не подпадает под retry (решение владельца 2026-12-07: fallback только при квоте, квота не ретраится). **Проверка:** тест «429 insufficient_quota» — ровно 1 попытка, перехода/повторов нет.
- [x] Env-канал конфигурации цепочки резервных команд (`FALLBACK_CHAIN` и т.п.) — только `config/chains.yaml` (решение владельца 2026-12-07, п. 5). **Проверка:** env-переменные цепочки в коде не появляются.
- [x] Сброса `soft_timeout`/`hard_timeout` на каждую попытку (скрытое умножение бюджета — отклонённая альтернатива проектирования). **Проверка:** `START_TIME` один на запуск.
- [x] Использования профилей `qwen-token-plan-individual` (`deepseek_flash_1017_max`, `qwen_max_medium`, `qwen_max_xhigh`) в фикстурах до 2026-12-09. **Проверка:** поиском по diff этих имён нет.

## 4. План реализации (Implementation Plan)
*Шаги проектирования (раздел B.1, шаги 5–7 и retry-часть 8–10); порядок — по мере готовности, итоговый порядок уточняет исполнитель. Классификатор — предшественник: повторы без точного матчинга начнут ретраить не то.*

1. [ ] Классификатор v2: переписать `classify_assistant_error()` как чистую функцию (пара `error_class error_code`, приоритеты, границы токенов); заполнение `_ASSISTANT_ERROR_CLASS`/`_ASSISTANT_ERROR_CODE`; разделение `pi_assistant_failed_or_report()` (фиксация отказа / печать финальной ошибки).
2. [ ] Тесты классификатора: таблица фикстур (вход → класс/код), анти-примеры «3500 items»/«quotas_file»/«14290», словесные формы «timed out»/«Connection reset by peer», `stopReason=error` без текста.
3. [ ] Изоляция попытки: `run_agent_attempt()`/`finish_agent_attempt()` (перенос участка ~1396–1590 в функцию, замена `exit` на результат, идемпотентная остановка PID, пересоздание FIFO/файлов попытки, `attempt-NNN/` архивы); верхний уровень — единственный `exit` и `trap cleanup`; стресс-тесты FIFO/watcher/drain на границе попыток.
4. [ ] Диспетчер повторов: обёртка вокруг `run_agent_attempt()`, backoff 2с/4с, env `WATCH_RETRY_MAX_RETRIES`/`WATCH_RETRY_INITIAL_DELAY` с валидацией, учёт оставшегося soft/hard-бюджета перед паузой, `provider_retries_exhausted`; общие soft/hard, per-attempt stall.
5. [ ] Журналирование: строки `attempt=`/`retry_scheduled` (redacted), `_watch_retry`, `error_class`/`error_code` в финальном `_watch_error`; семантика stdout raw/text.
6. [ ] Тесты повторов и исходов (B1–B3, C1, C2, D1, D2, E1, F4, H1, G-границы) с минимальной attempt-aware фикстурой; env-инъекция таймингов в тестах.
7. [ ] Комментарии кода; прогон Verification и `make check`.

## 5. Критерии приёмки (Definition of Done)
- [x] Все пункты «Must Have» выполнены и проверены командами раздела «Самопроверка».
- [x] Решённые строки матрицы ошибок покрыта тестами: временные сбои (`network_timeout`, `connection_reset`, `rate_limit`, `server_error`, `overloaded`) → повторы той же команды, исчерпание → `provider_retries_exhausted` без резерва; `insufficient_quota`/`access_denied`/агентские/`unknown`/отказы процесса раннера → эскалация с одной попыткой.
- [x] Повторы идентичны: одна и та же команда во всех попытках, счёт вызовов точный (по `attempt=` в `run.log`), перехода на резерв нет ни в одном сценарии.
- [x] После каждой попытки нет живых watcher/drain/агент; две попытки с большим потоком событий не дают дедлока/SIGPIPE; `=== RUN SUMMARY ===` ровно одна на запуск.
- [x] Сценарий протестирован (Integration; уровень Unit к bash-скрипту неприменим); нет регрессий в смежных сценариях (62 существующих + стражи контракта зелёные без правок); `make check` зелёный; тесты повторов проходят с суммарной паузой менее 2 секунд.

## 6. Самопроверка (Verification)
```bash
# Регресс-периметр: все сценарии запуска и стражи (существуют до этой задачи; фактический прогон 2026-12-07: OK (74 tests, 507 assertions))
vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/
# Ожидание: OK (все тесты каталога), старые сценарии без правок

# Новые тесты классификатора и повторов
# — не прогонялось (Правило A): тесты создаются этой задачей, до реализации их нет;
#   прогонит исполнитель при реализации (шаги 2, 6 плана), ожидаемый вывод — OK
vendor/bin/phpunit --filter 'Classif' tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php
vendor/bin/phpunit --filter 'Retry|RetriesExhausted|TimedOut|ConnectionReset|FalsePositive' tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php
# Ожидание: OK; «timed out» → provider/network_timeout (сегодня — agent: тест фиксирует изменение поведения);
# B3: ровно 3 attempt= одной команды, exit 1, reason=provider_retries_exhausted

# Стражи контракта (фактический прогон 2026-12-07 — в составе каталога: OK)
vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php
# Ожидание: OK (фактический прогон 2026-12-07: OK (9 tests, 134 assertions))

# Полный локальный чек
# — не прогонялось (Правило A): включает тесты этой задачи, до реализации цель неинформативна;
#   прогонит исполнитель перед PR (шаг 7 плана), ожидаемый вывод — EXIT=0
make check

php vendor/bin/todo-md validate TASK-feat-watch-subagent-transient-retry   # проверка файла задачи
# Ожидание: Validated 1 file(s): 0 error(s) (фактический прогон 2026-12-07: 0 error(s))
```

## 7. Риски и зависимости (Risks and Dependencies)
- **Риски (по проектированию D.4/E и консультации бэкендера Т8):**
  - **Гонка watcher/drain на границе попыток** (Т8(а), главный источник флакующих тестов): живой watcher первой попытки выстреливает `watcher_force_exit` (kill `$$`) в середине второй; невыпитый drain осушает FIFO новой попытки в общий файл → митигация: обязательный порядок «остановить watcher → `wait_agent` (drain параллельно с `wait`, завершение принудительное) → пересборка ресурсов → старт»; стресс-тесты большого потока; проверка живых PID.
  - Потеря потока первой попытки при итоговом успехе (Т8(д)): существующая политика «успех не архивируем» оставит события первой попытки только строкой `run.log` → митигация: per-attempt архивы `attempt-NNN/` (Must), природа потери задокументирована в комментариях.
  - Смешение raw-stdout (Т8(б)): события до отказа уже ушли в stdout → митигация: зафиксированная семантика (Must) + ассерты тестов; искажение смысла не скрывать.
  - Замедление suite без переопределяемой паузы (Т8(в)): каждый ретрай-тест добавил бы 10–15 с → митигация: env-инъекция `WATCH_RETRY_INITIAL_DELAY=0` (Must), бюджет тестов повторов < 2 с.
  - Повторные побочные эффекты (E.1): повтор/резерв не откатывает уже выполненные инструменты (writes/commands) → митигация: журналирование каждого повтора; транзакционность не обещается (описание — в документации финального сегмента).
  - Расход токенов и времени (E.1): максимум 3 попытки на команду, общие soft/hard не продлеваются, пауза ограничена бюджетом.
  - Ложное терминирование/ложный успех: успешный путь попытки может быть написан в обход `pi_assistant_failed_or_report()` → митигация: каждый успех проходит существующий детект; тест-граница «попытка 2 после fallback...» — в третьей задаче; здесь — «успех после повтора не печатает ложный `_watch_error`».
  - Регрессия ложного срабатывания retry на эскалацию: «429» без списка резервов обязан остаться прежним `agent_error_event` → митигация: существующие тесты false-success (`piRunnerFailsWhenAssistantMessageEndsWithProviderError` и др.) без правок.
- **Зависимости:**
  - `TASK-feat-role-fallback-chain-contract` (задаваемая зависимость `depends_on`): контракт цепочки профилей (выбор профиля по индексу) — механика попыток опирается на него; выполнять после него.
  - `TASK-fix-watch-subagent-false-success-on-provider-error` (done, PR #557) — детект отказа последнего хода ассистента как вход классификации.
  - `TASK-fix-run-subagent-false-agent-end` (done) — правила дренажа FIFO, обязательные на каждой попытке.
  - Ограничение среды до 2026-12-09: профили `deepseek_flash_1017_max`, `qwen_max_medium`, `qwen_max_xhigh` (провайдер `qwen-token-plan-individual`) не используются в фикстурах.

## 8. Источники (Sources)
- Проектирование (источник решений, разделы A–E; сегмент B.2 «Шаги 5–7 и retry-часть 8–10», разделы C.3, C.4): `docs/agents/reports/system-architect/2026-12-07_task-feat-runner-provider-fallback-design.md`.
- Консультация реализации (Т1, Т2, Т4, Т6, Т8; пп. 2.1, 2.6 — карта кода и риски границ попыток): `docs/agents/reports/backend-developer/2026-12-07_task-feat-runner-provider-fallback-consult.md`.
- Консультация тестирования (MH-3, MH-5, MH-6, тест-матрица B1–B3/C/D/E/F4/H1, разделы 4.1–4.3, 4.5): `docs/agents/reports/qa-backend/2026-12-07_task-feat-runner-provider-fallback-consult.md`.
- Черновик постановки раунда 1: `docs/agents/reports/system-analyst/2026-12-07_10-27_task-feat-runner-provider-fallback-spec-draft.md`.
- Исходная постановка цепочки: `todo/backlog/TASK-feat-runner-provider-fallback.todo.md`.
- Код: `docs/agents/skills/run-subagent/scripts/watch-subagent.sh` (`classify_assistant_error()` ~стр. 1023, `pi_last_assistant_message_failed()` ~стр. 1043, `wait_agent()` ~стр. 955, `cleanup()` ~стр. 1344, `emit_run_summary()` ~стр. 1153, запуск/исходы ~стр. 1396–1590); `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` (`writeFakeRunner`, сценарии отказа провайдера).
- Прецеденты: `todo/done/TASK-fix-watch-subagent-false-success-on-provider-error.todo.md` (PR #557), `todo/done/TASK-fix-run-subagent-false-agent-end.todo.md` (дедлок FIFO/drain).

## 9. Комментарии (Comments)
- Эта задача — **второй сегмент цепочки из трёх** (решение владельца 2026-12-07, раунд 2, п. 7): `TASK-feat-role-fallback-chain-contract` → `TASK-feat-watch-subagent-transient-retry` → `TASK-feat-runner-provider-fallback`. Выполняется от актуального `main` после первого сегмента, без stacked PR.
- Переход на резерв в этой задаче отсутствует **намеренно** (диспетчер перехода — третья задача): `insufficient_quota` классифицируется корректно (`provider insufficient_quota`), но завершается прежним `agent_error_event` — до ввода диспетчера это правильное обратно совместимое поведение.
- Вход от ревью сегмента 1 (PR #558, 2026-12-07) — учесть при реализации:
  - N-1 (Локи): дубликаты по резолвнутой команде «резерв↔резерв» ловит только bash-фрагмент — добавить детект идентичных команд между резервами в YamlRoleConfigMapper (коллизию с primary оставить bash-уровню — тир-зависима).
  - N-2 (Локи): некорректный command профиля в маппере даёт \TypeError вместо InvalidArgumentException — добавить is_array-guard.
  - N-3 (Локи): ошибки маппера fallback — «голый» InvalidArgumentException мимо ChainConfigExceptionInterface (ошибки VO — с интерфейсом) — выровнять exception-контракт.
  - N-4 (Локи): guard метаданных в select_profile_command (< 5) пропускает избыточные поля при значении с \n — ужесточить до != 5 или читать поля поимённо через jq.
  - Наблюдение Пуаро: асимметрия bash/PHP по командным дубликатам — при доработке маппера свести к единому набору правил.
- Страховка от двойной работы: минимальная attempt-aware механика фикстуры (счётчик вызовов, выбор событий по номеру попытки) вводится здесь, потому что без неё тесты повторов невозможны; полный stateful-раннер (append-only capture argv, выбор по имени профиля/модели) и сквозные сценарии матрицы — в `TASK-feat-runner-provider-fallback`, механика переиспользуется и расширяется без переписывания.

- 2026-12-08 (тимлид, итоги конвейера): реализация — Бэкендер Левша (2 раунда: реализация + доработка по ревью, отчёт docs/agents/reports/backend-developer/2026-12-08_task-feat-watch-subagent-transient-retry-impl.md); RV-F Пуаро — Change Request CR-1..CR-4 закрыты доработкой, верификационный раунд — «одобрить» (docs/agents/reports/code-reviewer-backend/2026-12-08_task-feat-watch-subagent-transient-retry-review.md, раздел 9); RV-A Локи — «одобрить», N-1 (временный конфиг тимлида) закрыт откатом до коммита, N-3/N-6/N-7/N-8 закрыты, N-4/N-5 → сегмент 3, N-2 → техдолг todo/backlog/TASK-techdebt-watch-subagent-stall-kill-live-run.todo.md; QA Хаус — «готово к приёмке», G-1/G-2 (неблокирующие усиления стражей) → сегмент 3. Could-пункт (--classify) не реализован осознанно: новый CLI-контракт требует синхронной документации — вынесено в сегмент 3. Вход от ревью сегмента 1 (N-1..N-5) — обработан: все вне bash-границ, переданы в сегмент 3 (см. задачу TASK-feat-runner-provider-fallback, комментарий 2026-12-08).

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-07 12:17:46 (1796645866) | Тимлид Алекс (pi@glm-5.4~high) | Создание задачи |
| 2026-12-07 12:28:38 (1796646518) | Аналитик Шерлок (pi@mimo-v2.6-pro~high) | Заполнение постановки: классификатор v2, изоляция попытки, повторы 2/3 с паузами 2/4, второй сегмент цепочки из трёх задач |
| 2026-12-08 12:20:00 (1796707200) | Тимлид Алекс (pi@glm-5.4~high) | Итоги конвейера: Левша (2 раунда), Пуаро RV-F — одобрено после верификации, Локи RV-A — одобрено, QA Хаус — готово к приёмке; техдолг N-2 выделен в TASK-techdebt-watch-subagent-stall-kill-live-run |
