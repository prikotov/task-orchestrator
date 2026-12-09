# Приёмочное QA (сегмент 3 цепочки fallback): независимая проверка готовности

**Роль:** Тестировщик Бэка Хаус
**Дата:** 2026-12-09
**Объект:** рабочее дерево ветки `task/runner-provider-fallback` (от `main@52b841a9`, изменения НЕ закоммичены): `docs/agents/skills/run-subagent/scripts/watch-subagent.sh`, `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php`, `docs/agents/skills/run-subagent/SKILL.md`, `docs/agents/skills/run-subagent/README.md`, `docs/guide/troubleshooting.md`, `docs/guide/roles.md`, `config/chains.yaml`, два исторических консульт-отчёта; перенос `todo/backlog/TASK-feat-runner-provider-fallback.todo.md` → `todo/`.
**Задача:** TASK-feat-runner-provider-fallback (сегмент 3 из 3; статус `in_progress`)
**Входы:** постановка (разделы 3, 5, 6; матрица ошибок), отчёт исполнителя (включая раздел 9 «Доработка по ревью» — фикс-раунд), ревью Пуаро (одобрить, CR-1…CR-6), ревью Локи (одобрить, N-1…N-6).

---

## Классификация запроса

- 🧩 сложность запроса: 8 из 10 — приёмочная проверка многосоставная: регресс, аудит силы ассертов матрицы A1–I1, предпроверки фикс-раунда, DoD-команды, ручной сквозной прогон, вердикт.
- 🗂️ уровень контекста: 9 из 10 — постановка, отчёт исполнителя, оба ревью и состав diff'а заданы явно.
- 🛡️️ риск ошибки: 4 из 10 — все выводы опираются на собственные прогоны; основной риск — интерпретационный (вердикт приёмки).

Допущения: (1) проверяется незакоммиченное дерево — выводы действительны на момент проверки 2026-12-09; (2) локальная среда PHP 8.5.13 (точный CI-стенд PHP 8.4.1 локально невоспроизводим — средовые smoke остаются за CI); (3) полный `make check`, коммиты, правки кода — запрещены заданием; провайдер `qwen-token-plan-individual` не использовался. Внешние источники не использовались. 📚 — внешних ссылок нет.

---

## Вердикт: **ГОТОВ К ПРИЁМКЕ**

Блокирующих находок нет. Все пункты Must Have подтверждены собственными прогонами и аудитом ассертов (не по отчёту исполнителя): матрица A1–I1 покрыта сквозными сценариями с точными счётчиками вызовов, идентичностью `argv` и маркерными ассертами артефактов; предпроверка цепочки до запуска агента работает и закреплена тестами; наблюдаемость переходов подтверждена ручным сквозным прогоном; вход ревью сегмента 2 (N-4, N-5, G-1, G-2) закрыт; DoD-команды раздела 6 — зелёные. Неблокирующие находки G-1…G-6 — раздел 8.

---

## 1. Фактические прогоны (сводка)

| Проверка | Команда | Фактический результат |
| :--- | :--- | :--- |
| Регресс-каталог | `WATCH_RETRY_INITIAL_DELAY=0 vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/` | **OK (139 tests, 1238 assertions)**, Time 01:36.271, Memory 12.00 MB |
| Матрица (фильтр из раздела 6) | `WATCH_RETRY_INITIAL_DELAY=0 vendor/bin/phpunit --filter 'Fallback\|Retry\|Escalat\|Classif' …` | **OK (51 tests, 457 assertions)**, Time 00:33.253 |
| Страж контракта | `vendor/bin/phpunit tests/…/ProfileContractEquivalenceTest.php` | **OK (14 tests, 266 assertions)**, Time 00:02.642 |
| Стражи фикс-раунда | `--filter 'fallbackProfileWithDuplicatePromptSlot…\|piFallbackProfileFlagsWarn…\|fallbackTransitionDoesNotExtendSoftBudget'` | **OK (3 tests, 25 assertions)**, Time 00:04.174 |
| Psalm | `vendor/bin/psalm` | **No errors found!**, exit 0, inference 98.9476% |
| Синтаксис | `bash -n watch-subagent.sh`; `php -l WatchSubagentScriptTest.php` | OK; No syntax errors detected |
| Чистота diff | `git diff --check` | exit 0 |
| Валидатор задачи | `php vendor/bin/todo-md validate TASK-feat-runner-provider-fallback` | **0 error(s)**, 1 warning (предсуществующий `history-author`, вне объёма задачи) |
| Grep-стражи запрещённых фраз | три команды раздела 6 | пустой вывод, **exit 1** по каждой |
| Полный `make check` | — | **НЕ запускался** (прямое ограничение тимлида; за исполнителем перед PR) |

Среда: PHP 8.5.13 (CLI). Числа совпадают с отчётом исполнителя (139/1238 после фикс-раунда). Базовые числа раздела 6 постановки (74/507 от 2026-12-07; 9/134 для `ProfileContractEquivalenceTest`) устарели закономерно: сегменты 1–2 и эта задача выросли каталог до 139 тестов; ожидание раздела 6 — «OK», выполнено.

## 2. Матрица A1–I1: аудит силы ассертов (п.2 задания)

Каждый сценарий найден по имени метода, ассерты прочитаны. Проверялось не «exit code», а точные последовательности (append-only capture `FAKE_RUNNER_ARGV_CAPTURE_FILE`: `call=N model=… model_attempt=M argv=…`), счётчики вызовов (`substr_count`/`assertCount`), per-command `attempt=k/N` в `run.log`, маркеры и негативные ассерты.

| Сценарий | Тест (метод) | Сила ассертов — что доказано помимо exit code |
| :--- | :--- | :--- |
| **A1** квота → резерв → успех | `piRunnerFallsBackToReserveProfileAfterInsufficientQuota` | exit 0; **0 `_watch_error`**; предупреждение «Предупреждение: работа продолжается на резервном профиле reserve_one»; `_watch_fallback` с `from`/`to`; `fallback_transition` с полным словарём (error_class/error_code/text); `fallback_profile_active` (profile/runner/provider/model/reasoning); `fallback_runner_cmd` + `--task <user-prompt masked>`; **полный промпт отсутствует во всём run.log**; `attempt=1/3 profile=primary_pi` и `attempt=1/3 profile=reserve_one` — ровно по 1; 0 `retry_scheduled`; **ровно 1 `=== RUN SUMMARY ===`**; `attempts_total=2 retries_total=0`; `fallbacks_total=1 fallback_used=yes final_profile=reserve_one`; capture: **ровно 2 вызова**, call=1 primary/attempt=1, call=2 reserve/attempt=1; per-model счётчики = 1/1 |
| **A2** все квоты → исчерпание | `piRunnerFallbackExhaustionReportsLastFailureAndAllProfiles` | exit 1; `fallback_exhausted` + `error_class=provider` + `error_code=insufficient_quota` + `profile=reserve_two` + `attempts_total=3` в JSON stderr; человекочитаемое «Резервные профили исчерпаны: primary_pi → reserve_one → reserve_two; последний отказ: insufficient_quota: …»; 2 `fallback_transition`; **3 вызова** (по 1 на профиль); **N-4/G-2**: `attempt-001/events.ndjson` содержит отказ primary, `attempt-002/` — отказ reserve_one, корневой `events/events.ndjson` — отказ reserve_two **и негативный ассерт: НЕ содержит отказ primary** |
| **Повтор на резерве** | `piRunnerRetriesTransientFailureOnReserveWithIdenticalCommand` | exit 0; `attempt=1/3` primary, `attempt=1/3` + `attempt=2/3` reserve_one, **0 `attempt=3/3`** (сброс per-command счётчика); `retry_scheduled next_attempt=2 reason=network_timeout`; `attempts_total=3 retries_total=1` (переход не засчитан как retry); **argv повтора идентичен первому вызову резерва — `assertSame` по суффиксам capture**; G-2: корневой архив содержит маркер именно успешного повтора, attempt-001/002 не затёрты |
| **Last-wins на резерве** | `piRunnerLastAssistantTurnWinsOnReserveProfile` | exit 0; **ровно 2 вызова**; ровно 1 `fallback_transition` (стейл-квота резерва НЕ вызвала новый переход); ровно 1 `assistant_error`; стейл-отказ отсутствует в run.log; `reason=success_agent_end` |
| **B1** таймаут → повтор → успех | `piRunnerRetriesSameCommandAfterTransientTimedOutFailure` | ровно 2 попытки (`attempt=1/3`, `attempt=2/3`, 0 `attempt=3/3`); **runner_cmd попыток идентичен** (regex-сравнение строк `attempt=…`); 0 `fallback` в run.log; `success_agent_end` |
| **B2** connection reset → повтор | `piRunnerRetriesSameCommandAfterConnectionResetFailure` | та же структура: 2 попытки, `retry_scheduled … reason=connection_reset`, успех без резерва |
| **B3** исчерпание повторов без перехода | `piRunnerRetriesExhaustedAfterRepeatedProviderTimeouts` + `piRunnerTransientExhaustionDoesNotTraverseConfiguredFallbackChain` | **ровно 3 вызова primary** (state-файл `1,2,3`; capture 3 строк с `model_attempt=1/2/3`), argv ×3 идентичны (`assertSame` массива); `provider_retries_exhausted`; **0 `_watch_fallback` / 0 `fallback_transition` даже при настроенной цепочке**; `fallbacks_total=0 fallback_used=no final_profile=primary_pi`; 2 `_watch_retry` и негативный «no fallback» в первом (legacy) тесте |
| **C1** агентская ошибка | датасет `C1 agent error` в `piRunnerNonFallbackErrorsEscalateWithSinglePrimaryAttempt` | **ровно 1 вызов** (substr_count `argv=pi`=1, `reserve-model` отсутствует в capture); `agent_error_event`; 0 `fallback_transition`; `attempt=1/3` ×1; `attempts_total=1 retries_total=0`; `fallbacks_total=0` |
| **C2** unknown | `piRunnerUnknownErrorEscalatesWithSinglePrimaryAttemptAndConfiguredChain` | 1 вызов; `assistant_error class=unknown code=unknown`; 0 переходов; `attempts_total=1` |
| **D1/D2** анти-ложные | датасеты в escalation-тесте + `piRunnerClassifierRejectsFalsePositiveQuotaAndNumericTokens` (3 анти-примера, вкл. `14290ms`) | `3500 items`, `quotas_file` и др. → `class=agent code=agent_error`, `agent_error_event`, эскалация |
| **E1** словесный таймаут | датасет `verbal timed out (E1)` в `piRunnerClassifierMapsErrorTextToClassAndCode` + B1 | `Request timed out after 30s` → `provider/network_timeout` + повтор (регрессивный фикс сохранён) |
| **F4** 403 | `piRunnerAccessDeniedEscalatesWithoutRetry` | `access_denied`; **ровно 1 попытка** (state='1', 0 `attempt=2/3`, 0 `retry_scheduled`) |
| **G1/G2** не-последний ход | `piRunnerSucceedsWhenProviderErrorIsNotLastAssistantTurn`, `piRunnerLastAssistantTurnWinPreventsRetryOnSuccess` + last-wins на резерве | непоследний отказ — успех без повтора/перехода: `attempt=2/3` отсутствует, 0 `retry_scheduled`, `assistant_error`/`error_class` отсутствуют в run.log |
| **H1** отказ процесса | `piRunnerRunnerProcessFailureEscalatesWithSingleAttempt` + `piRunnerProcessFailureDoesNotTraverseConfiguredFallbackChain` | `runner_failed_after_agent_end`; **ровно 1 вызов**; без `error_class` в stderr (детект не срабатывал); 0 переходов при настроенной цепочке |
| **I1** конфиг без списка | `piRunnerQuotaWithoutConfiguredFallbackKeepsLegacyAgentError` | `agent_error_event` (прежний терминальный код); **0 вхождений строки `fallback` во всём run.log** (сильнее, чем «без `fallback_exhausted`»); 1 вызов; прежний словарь (`error_class=provider error_code=insufficient_quota` есть, fallback-полей нет) |
| **Граница: переход не продлевает soft/hard** (фикс-раунд CR-2/N-4) | `fallbackTransitionDoesNotExtendSoftBudget` | квота primary за пределами soft → exit 1, терминальный `_watch_timeout` с `reason=soft`; **0 `_watch_fallback`, 0 `_watch_error`; ровно 1 вызов раннера** (state='1', capture 1 строка); `reason=soft_timeout`; 0 переходов; 1 сводка |

**Оценка силы ассертов:** достаточная. Во всех новых сценариях — точные счётчики и последовательности (capture argv, per-model/per-attempt счётчики), идентичность `argv` повторов (`assertSame`), негативные ассерты (`_watch_error`, `reserve-model`, полный промпт, стейл-отказ, «root archive не содержит чужой попытки»), ровно одна сводка. Ослабленных ассертов и удалённых прежних `assert`-строк не обнаружено (дополнительно: `git diff | grep -c "^-.*assert"` → 0).

## 3. Предпроверка цепочки до запуска агента (фикс-раунд N-3/CR-3/CR-4) — подтверждено

- **Код** (`watch-subagent.sh:956–965`): при `PROFILE_CHAIN_LENGTH > 1` стартовый блок проходит **все** резервные элементы: `select_profile_command(i)` → `validate_user_prompt_slots "резервном командном профиле"` → `warn_pi_profile_without_jsonl_flags`, затем `select_profile_command 0` восстанавливает primary — всё до первого запуска агента. Те же помощники вызываются при фактической активации резерва (`:2215`, `:2226`); недостижимый поздний отказ активации имеет осмысленный `reason=fallback_profile_invalid` (`:2213`). Дублирование подсчёта слотов устранено общим `count_user_prompt_slots()` (`:889`).
- **Тесты:** `fallbackProfileWithDuplicatePromptSlotFailsFastBeforePrimaryAttempt` — резерв с двумя `@user-prompt` → exit 1 с диагностикой «в резервном командном профиле … более одного раза (2)», без `_watch_error`, и **`assertFileDoesNotExist(runnerCaptureFile)`** — primary не стартовал, токены/побочные эффекты не израсходованы. `piFallbackProfileFlagsWarnAtPreflightAndActivation` — pi-резерв без `--mode json -p`: предупреждение напечатано **ровно 2 раза** (предпроверка + активация), текст «(отсутствуют: --mode json)», запуск продолжается (2 вызова).
- **Точечный прогон** трёх стражей фикс-раунда: OK (3 tests, 25 assertions). ✅

## 4. DoD по разделу 6 постановки — фактические выводы

- Все команды раздела 6, кроме `make check` и ручного smoke, выполнены самостоятельно (таблица в разделе 1): каталог зелёный 139/1238, фильтр-прогон 51/457, `ProfileContractEquivalenceTest` 14/266 OK, Psalm «No errors found!», три grep — пусто/exit 1, `todo-md validate` — 0 error(s), 1 предсуществующий warning.
- `make check` **не запускался** — прямое ограничение тимлида на этот раунд; остаётся шагом 7 плана исполнителя перед PR (Psalm-периметр `src/` не затронут: `git status --porcelain src/` пуст).
- Ручной smoke на живом провайдере (Should) — **отложен**: требует реального инцидента `insufficient_quota`; фикстуры контракт подтверждают, но не доступность внешнего провайдера. Провайдер `qwen-token-plan-individual` не использовался (0 вхождений в добавленных строках diff).
- Won't Have-запреты проверены: `src/` не тронут; хунки diff скрипта в зоне PHP-фрагмента (460, 598, 673–680) — **только комментарии** (актуализация N-5, «будущие задачи» → описание реализованного диспетчера); 8-строчный контракт вывода кодом не менялся; `config/chains.yaml` — только комментированный пример; env-канал списка резервов не введён.

## 5. Наблюдаемость руками: ручной сквозной прогон A1 (п.5 задания)

Воспроизведено окружение теста A1 вне PHPUnit: временный каталог, chains.yaml с цепочкой `configurePiFallbackChain()` (primary_pi → reserve_one → reserve_two), фикстурный `pi`-раннер (точная копия `writeFakeRunner()` из тестового файла), реальный системный PHP для резолва роли (конверт `TO_PROFILE_CHAIN_V1` собран продакшн-путём), `WATCH_RETRY_INITIAL_DELAY=0`, `--complexity C3`, промпт-маркер `fallback-verbatim-nonsecret-marker`.

Фактический результат: **EXIT=0**; capture — ровно 2 вызова (`call=1 model=primary-model model_attempt=1`, `call=2 model=reserve-model model_attempt=1`).

stderr (полные строки):
```
Предупреждение: работа продолжается на резервном профиле reserve_one; причина: insufficient_quota
{"type":"_watch_fallback","from":"primary_pi","to":"reserve_one","error_class":"provider","error_code":"insufficient_quota","attempts_total":1}
```

run.log (ключевые строки, таймстампы опущены для читаемости):
```
attempt=1/3 profile=primary_pi runner_cmd=pi --mode json -p --provider primary-provider --model primary-model --thinking high --task <user-prompt masked>
runner_cmd_redacted: pi --mode json -p --provider primary-provider --model primary-model --thinking high --task <user-prompt masked>
assistant_error class=provider code=insufficient_quota stop_reason=error text=429: {"code":"insufficient_quota","error":"primary quota exhausted"}
fallback_transition from=primary_pi to=reserve_one error_class=provider error_code=insufficient_quota text=429: {"code":"insufficient_quota","error":"primary quota exhausted"}
fallback_profile_active profile=reserve_one runner=pi provider=reserve-provider model=reserve-model reasoning=medium
fallback_runner_cmd: pi --mode json -p --provider reserve-provider --model reserve-model --thinking medium --task <user-prompt masked>
attempt=1/3 profile=reserve_one runner_cmd=pi --mode json -p --provider reserve-provider --model reserve-model --thinking medium --task <user-prompt masked>
=== RUN SUMMARY ===
ended=… duration=1s exit_code=0 reason=success_agent_end source=main
attempts_total=2 retries_total=0
fallbacks_total=1 fallback_used=yes final_profile=reserve_one
```

Дополнительно в ручном прогоне: `grep -c` полного промпта по run.log → **0**, по stderr → **0**; `=== RUN SUMMARY ===` → **ровно 1**. Всё ожидаемое из Must-пункта наблюдаемости подтверждено живым прогоном, включая сброс `attempt=1/3` на резерве и redaction слота.

## 6. Закрытие входа ревью сегмента 2 (п.6 задания) — подтверждено

| Вход | Подтверждение (код/тесты, собственные) |
| :--- | :--- |
| **N-4** глобальная монотонность `attempt-NNN/` | `prepare_attempt_resources "$_retry_attempt" "$RUN_ATTEMPTS_TOTAL"` (`watch-subagent.sh:2248`); `global_attempt_index="${2:-$1}"` (`:1344`) — каталоги нумеруются глобальным счётчиком запуска, per-command `attempt=k/N` в журнале сохранён. Тесты с маркерами содержимого: A2 (`attempt-001`=primary, `attempt-002`=reserve_one, корень=reserve_two + негативный ассерт) и повтор на резерве (`attempt-002`=таймаут резерва, корень=успешный повтор) — при per-command нумерации эти тесты ловили бы перезапись. ✅ |
| **N-5** `retryable` → нейтральное значение | `grep retryable` по скрипту/тестам — **0 совпадений**; `classified_failure` в объявлении контракта (`:1906`) и точках классификации (`:2020`, `:2121`), диспетчер ветвится по `!= classified_failure` (`:2254`). Комментарий (`:1215`) фиксирует нейтральность: фиксация без обещания повтора. ✅ |
| **G-1** точный счёт `attempt=`/идентичность `runner_cmd` | `piRunnerClassifierMapsErrorTextToClassAndCode` (11 датасетов): для каждой строки таблицы — точное число строк `attempt=k/3` (3 для transient, 1 для остальных), **все `runner_cmd` попыток идентичны** (`assertSame` массива), негативный ассерт `attempt=k+1/3`, `attempts_total`/`retries_total` по строке. ✅ |
| **G-2** корневый архив = последняя попытка | Маркерные ассерты `events/events.ndjson` в A2 (корень содержит маркер третьей и НЕ содержит маркер первой попытки) и в повторе на резерве (корень = маркер успешного повтора) — постоянные стражи, не разовые. ✅ |
| Точка перехвата | `insufficient_quota` → переход (`:2254–2303`); исчерпание цепочки → `fallback_exhausted`; без цепочки → `report_assistant_failure 0` (точная копия прежней ветки). Временные коды → повтор/`provider_retries_exhausted` **без перехода**, включая резервную позицию (явный комментарий `:2319–2321`). ✅ |

## 7. Фикс-раунд по ревью (раздел 9 отчёта исполнителя) — статусы

| Пункт | Статус по моей проверке |
| :--- | :--- |
| 1. N-3+CR-3+CR-4 предпроверка всей цепочки | ✅ код + 2 теста + точечный прогон (раздел 3) |
| 2. CR-2+N-4 единый таймерный инвариант `check_run_time_budget()` | ✅ функция `:2184`, вызовы `:2263` (перед переходом), `:2328`/`:2371` (до/после паузы повтора); тест `fallbackTransitionDoesNotExtendSoftBudget` зелёный |
| 3. N-5 комментарии | ✅ хунки 460/598/673 — только комментарии, «будущие задачи» убраны |
| 4. N-2(2) предупреждение о stall/hard-kill | ✅ `SKILL.md:102–105` («прерывает запуск **целиком**», ссылка на техдолг), `troubleshooting.md:276` |
| 5. CR-6 `_fallback_from` | ✅ `:2265/:2274/:2282`, внешние поля `from=`/`"from"` сохранены (ручной прогон) |
| Не взято (N-1/CR-1, N-2(1), CR-5, N-6) | диспозиции объявлены исполнителем; см. раздел 8 |

## 8. Пробелы, риски и неблокирующие находки (G-N)

- **G-1 [низкая, тест-пробел]: нет стража «исчерпание повторов на резервной команде не уходит на следующий резерв».** Сценарий: primary — квота → переход на reserve_one; reserve_one — `timed out` ×3 → ожидание `provider_retries_exhausted` **без** перехода на reserve_two. Поведение гарантируется общим циклом диспетчера (код профиль-агностичен, комментарий `:2319–2321` явно оговаривает резервную позицию), и primary-позиция закреплена (`piRunnerTransientExhaustionDoesNotTraverseConfiguredFallbackChain`), но комбинация «transient-исчерпание именно на резерве» тестом не закреплена. Рекомендация: техдолг-тест (фикстура уже умеет `FAKE_RUNNER_EVENTS_MODEL_<MODEL>_ATTEMPT_<N>` — тест займёт ~40 строк).
- **G-2 [принято]: Should-smoke на живом провайдере отложен** — требует реального инцидента квоты; в конфигурации примеров и тестах `qwen-token-plan-individual` не используется. Формат «команда + ожидаемый вывод + фактический вывод» из раздела 6 останется незаполненным до инцидента — это осознанный остаток, зафиксированный исполнителем и обоими ревью.
- **G-3 [принято]: средовая разница PHP 8.5.13 (локально) vs 8.4.1 (CI)** — изменения bash + интеграционный тест, риск низкий; средовые smoke — за CI.
- **G-4 [процесс]: полный `make check` не запускался никем в этом раунде** (ограничение тимлида) — обязателен перед PR (шаг 7 плана, маркер `.make-check.json` для CI `local-check-proof`).
- **G-5 [принято, вне сегмента]: техдолг stall-kill (`TASK-techdebt-watch-subagent-stall-kill-live-run`) остаётся открытым** — терминальный stall/hard-kill наблюдателя прерывает запуск целиком, минуя повторы/резерв/финальный `_watch_error`; экспозиция выросла до 3×N попыток. Документационная часть N-2(2) выполнена (`SKILL.md:102–105`, `troubleshooting.md:276`); синхронизация зависимости — на владельце (N-2 Локи).
- **G-6 [на решение владельца]: правка двух исторических консульт-отчётов (CR-1/N-1)** — literal grep-примеры переведены в regex-формы, цитата в spec-draft заменена пересказом. По diff правки минимальны и семантику поиска не ослабляют (мои прогоны трёх команд раздела 6: пусто по каждой). Нужна явная фиксация решения: либо принять, либо исключить `docs/agents/reports/` из области MH-7 с откатом правок.
- **G-7 [принято, классификатор сегмента 2]: `text=` в `fallback_transition`/`assistant_error` не нормализован к одной строке** (CR-5) — построчные постмортем-парсеры run.log теоретически уязвимы к многострочному `errorMessage`; на практике сообщения однострочные. Единая нормализация — в классификаторе, не в этом сегменте.
- **Утечки промпта:** не обнаружены — тесты проверяют отсутствие полного промпта во всём run.log (A1, `runLogMasksPromptInVerbatimMode`, успешный повтор в verbatim-профиле) + ручной прогон (0 в run.log и stderr). Слоты пересчитываются при активации резерва — `fallback_runner_cmd` маскируется.
- **Побочные эффекты/расход:** повтор/резерв исполняет тот же промпт в том же каталоге без отката инструментов; расход до 3×N попыток ограничен общими soft/hard; предупреждение «Предупреждение:» на каждом переходе. Всё задокументировано (`SKILL.md` ⚠️-раздел, README, troubleshooting) и соответствует компенсации по решению владельца 4.
- **N-6 (гейт `profile`/`attempts_total` на настроенную цепочку)** — осознанное расхождение с буквой плана шага 3, защищённое тестом I1 (словарь старой конфигурации не изменяется); принято обоими ревью.

## 9. Вывод

Сегмент 3 реализован и проверен независимо: диспетчер переходит по цепочке строго при `insufficient_quota` и строго между завершёнными попытками, повторяет резерв той же политикой 2/3 с идентичным `argv`, не продлевает общие таймеры, терминально завершает исчерпание списка (`fallback_exhausted`) и сохраняет legacy-поведение без цепочки (`agent_error_event`, словарь журнала не изменён). Матрица A1–I1 закреплена тестами с точными последовательностями и счётчиками; предпроверка цепочки и таймерная граница (фикс-раунд) работают и покрыты; наблюдаемость переходов подтверждена ручным прогоном; вход ревью сегмента 2 закрыт полностью (N-4, N-5, G-1, G-2, точка перехвата). Блокирующих находок нет. **ГОТОВ К ПРИЁМКЕ**; перед PR остаются: полный `make check` (G-4), решение владельца по G-6/N-2-синхронизации, техдолг-тест G-1 по желанию.

Проверка не изменяла код, не коммитила и не пушила; артефакты ручного прогона — `/tmp/qa-fallback-a1/` (вне репозитория).
