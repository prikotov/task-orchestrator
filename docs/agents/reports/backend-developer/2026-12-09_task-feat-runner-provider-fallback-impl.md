# Реализация TASK-feat-runner-provider-fallback — отчёт бэкендера

**Задача:** `todo/done/TASK-feat-runner-provider-fallback.todo.md` (сегмент 3 из 3 цепочки резервных профилей)  
**Ветка:** `task/runner-provider-fallback` (от `main@52b841a9`)  
**Дата:** 2026-12-09  
**Исполнитель:** Бэкендер Левша  
**Статус:** реализация и регрессионный каталог зелёные; полный `make check` не запускался по прямому указанию тимлида; коммит и push не выполнялись

---

## 1. Резюме

В `watch-subagent.sh` реализован автоматический обход настроенной цепочки команд при
`insufficient_quota`: primary → первая резервная → следующие резервные. Переход
выполняется между полностью завершёнными попытками; для каждой новой команды счётчик
`attempt=k/N` начинается заново, а глобальные счётчики запуска и каталоги `attempt-NNN/`
сохраняют монотонность.

Временные отказы по-прежнему получают только повторы той же команды. Отказы агента,
`unknown`, `403 Forbidden` и сбои процесса раннера эскалируются без повтора и резерва.
Старая конфигурация без цепочки при квоте сохраняет `agent_error_event`. Успех на резерве
завершает запуск с exit 0; отказ всех команд по квоте — с `fallback_exhausted` и последней
классификацией.

Добавлены наблюдаемость переходов, итоговые счётчики, stateful profile-aware фикстура с
append-only capture полного `argv`, сквозные сценарии матрицы и пользовательская
документация. Изменения после восстановления прерванного запуска не переделывали уже
сохранённый каркас: инвентаризация подтвердила его полноту, затем были обновлены
`README.md` навыка, `troubleshooting.md`, исторические примеры поиска и выполнены все
разрешённые проверки.

---

## 2. Что изменено

### 2.1. Диспетчер `watch-subagent.sh`

- При `insufficient_quota` выбирается следующий элемент уже разобранного конверта
  `TO_PROFILE_CHAIN_V1` через `select_profile_command()`.
- `activate_fallback_profile()` переносит метаданные runner/provider/model/reasoning,
  пересчитывает слот `@user-prompt` и активное имя профиля; команда собирается прежним
  `build_runner_command()`.
- Переход выполняется только после возврата `run_agent_attempt()`, то есть после
  `finish_agent_attempt()` и остановки watcher/drain/дерева процессов.
- На новой команде `_retry_attempt=1`; временные отказы резерва используют прежние два
  повтора с идентичным `argv` и теми же паузами.
- Перед запуском резерва проверяются общие soft/hard-бюджеты; переход их не продлевает.
- Исчерпание цепочки печатает `reason=fallback_exhausted`, последние
  `error_class`/`error_code`, последний `profile`, `attempts_total`, перечень пройденных
  профилей и текст последнего отказа.
- Квота без настроенной цепочки использует прежний `report_assistant_failure()` и
  `agent_error_event`.
- `_ATTEMPT_OUTCOME=retryable` переименован в нейтральный `classified_failure` (N-5):
  классификация сама по себе не обещает повтор для квоты, 403, agent/unknown.
- `prepare_attempt_resources()` принимает глобальный монотонный номер запуска (N-4), поэтому
  сброс per-command номера на резерве не перезаписывает `attempt-NNN/`.

### 2.2. Журналы, stderr и сводка

При переходе добавлены:

- `fallback_transition from=… to=… error_class=provider error_code=insufficient_quota text=…`;
- `fallback_profile_active profile=… runner=… provider=… model=… reasoning=…`;
- `fallback_runner_cmd` через прежнее маскирование `@user-prompt`;
- предупреждение с префиксом `Предупреждение:` в `run.log` и stderr;
- промежуточное машинное `_watch_fallback`, не `_watch_error`.

В одну `RUN SUMMARY` добавлены `attempts_total`, `retries_total`, а для настроенной цепочки —
`fallbacks_total`, `fallback_used`, `final_profile`. Строка классификации содержит и
`error_class`, и `error_code`. После успешного резерва прежняя ошибка не печатается как
финальная; `fallback_used=yes`.

### 2.3. Тестовая фикстура

`writeFakeRunner()` расширен без изменения прежнего режима:

- глобальный счётчик вызовов остаётся append-only;
- добавлен per-model счётчик через `FAKE_RUNNER_MODEL_STATE_DIR`;
- полный `argv` каждого вызова добавляется в `FAKE_RUNNER_ARGV_CAPTURE_FILE`;
- ответ выбирается по `FAKE_RUNNER_EVENTS_MODEL_<MODEL>` и
  `FAKE_RUNNER_EVENTS_MODEL_<MODEL>_ATTEMPT_<N>`, затем — по прежним attempt/global
  переменным;
- старые capture-файлы и сценарии без profile-aware переменных сохраняют прежнюю семантику.

Новые сценарии проверяют не только exit code, но и точное число вызовов, порядок моделей,
per-model номера попыток и идентичность `argv` повторов.

### 2.4. Конфигурация и документация

- `config/chains.yaml`: добавлен только комментированный пример `fallback.profiles`; активные
  профили ролей не изменены, недоступный провайдер не использован.
- `SKILL.md`: объявление цепочки, матрица ошибок, лимиты попыток, переходы, сводка,
  last-wins, ограничение pi-классификации, общие soft/hard и per-attempt stall, raw/text
  семантика, выбор элемента в момент перехода без повторного чтения YAML, побочные эффекты,
  расход токенов, ограничение PHP-исполнителя.
- `README.md` навыка: актуализированы резолв цепочки, `RUN SUMMARY`, reason-коды,
  классификация, автоматические повторы/резерв и порядок диагностики.
- `docs/guide/roles.md`: устаревшие утверждения заменены описанием фактического обхода
  цепочки в bash и ограничения PHP.
- `docs/guide/troubleshooting.md`: раздел разделён на диагностику `watch-subagent.sh` и
  PHP-исполнителя; описаны маркеры, причины отсутствия перехода, конфигурация и таймеры.
- Исторические отчёты аналитика и QA: примеры поиска записаны regex-шаблонами, которые не
  совпадают сами с собой; устаревшая цитата заменена пересказом. Это необходимо для
  буквально пустого результата обязательного поиска по всему `docs/`.

---

## 3. Карта тестов

Регрессионный каталог вырос со стартовых 124 тестов / 940 проверок до 136 тестов / 1213
проверок: +12 тестовых случаев и +273 проверки. Добавлено девять тестовых методов, один из
которых имеет четыре набора данных.

| Сценарий / вход | Тест и фактически проверенное поведение |
| :--- | :--- |
| A1 | `piRunnerFallsBackToReserveProfileAfterInsufficientQuota` — primary квота → reserve_one успех; exit 0; ровно два вызова в порядке primary/reserve; предупреждение, `_watch_fallback`, redacted-команда, одна сводка |
| A2 | `piRunnerFallbackExhaustionReportsLastFailureAndAllProfiles` — три квоты подряд; exit 1; `fallback_exhausted`; последний профиль/текст; три вызова; все `attempt-NNN/` и корневой архив последней попытки |
| Повтор на резерве | `piRunnerRetriesTransientFailureOnReserveWithIdenticalCommand` — primary квота → reserve timeout → идентичный reserve `argv` → успех; `attempt=1/3` сброшен, глобально три запуска |
| Last-wins на резерве | `piRunnerLastAssistantTurnWinsOnReserveProfile` — непоследняя квота резерва не вызывает новый переход; последний успешный ход даёт exit 0 |
| B1 | `piRunnerRetriesSameCommandAfterTransientTimedOutFailure` — timeout → повтор той же команды → успех |
| B2 | `piRunnerRetriesSameCommandAfterConnectionResetFailure` — connection reset → успешный повтор той же команды |
| B3 | `piRunnerRetriesExhaustedAfterRepeatedProviderTimeouts` и `piRunnerTransientExhaustionDoesNotTraverseConfiguredFallbackChain` — три идентичных вызова primary, `provider_retries_exhausted`, ноль переходов даже при настроенной цепочке |
| C1 | Набор `C1 agent error` в `piRunnerNonFallbackErrorsEscalateWithSinglePrimaryAttempt` — один primary, `agent_error_event`, нет резерва |
| C2 | `piRunnerUnknownErrorEscalatesWithSinglePrimaryAttemptAndConfiguredChain` — `stopReason=error` без текста, один primary, `unknown`, нет резерва |
| D1/D2 | Наборы numeric/quota false positive в `piRunnerNonFallbackErrorsEscalateWithSinglePrimaryAttempt` плюс `piRunnerClassifierRejectsFalsePositiveQuotaAndNumericTokens` — `3500 items` и `quotas_file` остаются `agent_error` |
| E1 | Набор `verbal timed out (E1)` в `piRunnerClassifierMapsErrorTextToClassAndCode` и B1 — словесное `timed out` → `network_timeout` и повтор |
| F4 | `piRunnerAccessDeniedEscalatesWithoutRetry` и набор `F4 access denied` — `403 Forbidden` → `access_denied`, ровно одна попытка |
| G1/G2 матрицы | `piRunnerSucceedsWhenProviderErrorIsNotLastAssistantTurn`, `piRunnerLastAssistantTurnWinPreventsRetryOnSuccess` и last-wins на резерве — непоследний отказ не инициирует повтор/переход |
| H1 | `piRunnerRunnerProcessFailureEscalatesWithSingleAttempt` и `piRunnerProcessFailureDoesNotTraverseConfiguredFallbackChain` — прежний `runner_failed_after_agent_end`, один вызов, ноль переходов |
| I1 | `piRunnerQuotaWithoutConfiguredFallbackKeepsLegacyAgentError` — квота без цепочки сохраняет `agent_error_event`, один вызов, прежний словарь журнала без fallback-полей |
| N-4 | A2 и повтор на резерве — глобальные `attempt-001`, `attempt-002`, корневой архив последней попытки; коллизии после сброса per-command номера нет |
| N-5 | Диспетчер использует `classified_failure`; поиск `retryable` по скрипту дал 0 совпадений |
| G-1 ревью | Каждая строка `piRunnerClassifierMapsErrorTextToClassAndCode` проверяет точный `attempt=k/N`, число попыток и идентичный `runner_cmd` для временного кода |
| G-2 ревью | A2 и повтор на резерве содержат маркерные проверки `events/events.ndjson` именно последней попытки, а не только наличие каталогов |

Во всех новых сценариях проверяется ровно одна `=== RUN SUMMARY ===`. Строки прежних
ассертов не удалялись: проверка diff дала 0 удалённых строк с `assert`.

---

## 4. Фактические прогоны

### 4.1. Обязательный регрессионный периметр

```bash
WATCH_RETRY_INITIAL_DELAY=0 vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/
```

Фактический результат после всех правок:

```text
OK (136 tests, 1213 assertions)
Time: 01:32.786, Memory: 12.00 MB
```

Сюда входят новые сценарии, прежние false-success/stall/SIGPIPE-стражи и
`ProfileContractEquivalenceTest`. Отдельный полный набор повторялся дважды в восстановленном
запуске; предыдущий прогон также был зелёным: 136 тестов, 1213 проверок, 01:34.671.

### 4.2. Синтаксис и diff

```text
bash -n docs/agents/skills/run-subagent/scripts/watch-subagent.sh
→ exit 0, вывод пуст

php -l tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php
→ No syntax errors detected

git diff --check
→ exit 0, вывод пуст
```

### 4.3. Запрещённые устаревшие фразы

Каждая команда выполнена после обновления документации:

```text
grep -rn "Повтор/резервный[[:space:]]запуск" docs/ README.md
→ exit 1, output_bytes=0

grep -rn "скрипт[[:space:]]ничего[[:space:]]не[[:space:]]перезапускает" docs/
→ exit 1, output_bytes=0

grep -rn "fallback \(—\|-\) отдельная задача" docs/
→ exit 1, output_bytes=0
```

### 4.4. Валидатор задачи и дополнительные инварианты

```text
php vendor/bin/todo-md validate TASK-feat-runner-provider-fallback
→ Validated 1 file(s): 0 error(s), 1 warning(s)
```

Предупреждение прежнее и относится к автору истории `Тимлид (Алекс)`; постановка и история
не переписывались.

Дополнительно:

```text
Удалённые строки с assert в diff WatchSubagentScriptTest.php: 0
qwen-token-plan-individual в implementation diff: 0
retryable в watch-subagent.sh: 0
Изменённые PHP-файлы из запрещённого списка: пусто
```

Полный `make check`, Psalm и ручной запуск к реальному провайдеру в этом раунде не
выполнялись. Первые два исключены прямым ограничением тимлида на текущий раунд; реальный
smoke относится к Should и требует реального инцидента квоты, который фикстурными тестами
не подменяется.

---

## 5. Самопроверка Must Have

| # | Пункт | Фактическое подтверждение |
| :--- | :--- | :--- |
| 1 | Квота запускает следующую команду; на резерве сбрасывается per-command счётчик и работают повторы | A1: primary/reserve, exit 0, два вызова. Повтор на резерве: timeout → идентичный `argv` → успех; `attempt=1/3`, затем `attempt=2/3`; глобально три вызова |
| 2 | Исчерпание списка даёт `fallback_exhausted`, последнюю классификацию и перечень профилей | A2: exit 1, `profile=reserve_two`, `attempts_total=3`, `primary_pi → reserve_one → reserve_two`, последний текст `reserve two exhausted` |
| 3 | Без резерва сохраняется `agent_error_event` | I1: один запуск primary, exit 1, `agent_error_event`, ноль `_watch_fallback` и fallback-полей |
| 4 | Журналы перехода, redacted-команда, предупреждение и `_watch_fallback` | A1 проверяет `assistant_error`, `fallback_transition`, `fallback_profile_active`, `fallback_runner_cmd`, `<user-prompt masked>`, отсутствие маркера промпта; прежний `runLogMasksPromptInVerbatimMode` зелёный |
| 5 | Поля и единственность `RUN SUMMARY`, корректный успех/исчерпание | A1/A2 и все новые тесты: одна сводка; `attempts_total`, `retries_total`, `fallbacks_total`, `fallback_used`, `final_profile`; успех резерва без финального `_watch_error` |
| 6 | Stateful profile-aware раннер и append-only capture | Фикстура ведёт глобальный/per-model счётчики и полный `argv`; A1/A2/B3/повтор резерва проверяют последовательности и число вызовов |
| 7 | Матрица A1–I1, last-wins и отсутствие ложного успеха | Полный каталог: 136 тестов, 1213 проверок, OK. A2 дополнительно доказывает, что квота на второй и третьей командах не принимается за успех |
| 8 | Документация и комментированный пример обновлены | Изменены `SKILL.md`, `README.md`, `roles.md`, `troubleshooting.md`, `config/chains.yaml`; активные профили не тронуты |
| 9 | Grep-список запрещённых фраз пуст | Все три команды: exit 1, 0 байт вывода |

---

## 6. Соответствие Won't Have и ограничениям

- Контракт цепочки и классификатор не реализовывались заново. В механике сегмента 2 сделаны
  только согласованные входом ревью интеграционные изменения N-4/N-5: глобальный номер
  артефакта и нейтральное имя исхода классификации.
- Повторы 2/3, классификатор v2, backoff и таймеры не переписаны; диспетчер использует их.
- Балансировка, динамический подбор модели, обязательная личная валидация Тимлида и ручной
  override не добавлялись.
- `YamlRoleConfigMapper`, `FallbackConfigVo`, `CircuitBreakerAgentRunnerService`,
  `ResolveChainRunnerService`, `ExecuteAgentStepService` и остальная PHP-сторона не
  изменялись.
- Отдельный env-канал списка резервов не добавлен; источник остаётся `config/chains.yaml`.
- Восьмистрочный позиционный контракт `load_role_profile()` не изменён;
  `ProfileContractEquivalenceTest` зелёный в общем каталоге.
- `qwen-token-plan-individual` не используется в примерах и тестах.
- Поведение вне утверждённой матрицы не добавлено.
- Коммит, push и merge не выполнялись.

---

## 7. Находки, допущения и риски

1. **Повторные побочные эффекты.** Повтор или резерв заново исполняет тот же промпт в том же
   рабочем каталоге. Записи файлов и команды инструментов не откатываются; транзакционность
   не обещается. Это задокументировано в `SKILL.md`, `README.md` и troubleshooting.
2. **Расход и качество.** Каждая команда может получить до трёх попыток; резервная модель
   может быть слабее primary. Общие soft/hard ограничивают время, а счётчики делают расход
   попыток наблюдаемым. Предупреждение обязательно.
3. **Классификация только pi.** Codex/generic stderr тем же классификатором не обрабатывается;
   это осознанное ограничение постановки, а не скрытый резервный путь.
4. **TOCTOU YAML.** Конверт цепочки разбирается на старте. Следующий элемент выбирается в
   момент перехода, но YAML повторно не читается; изменения файла относятся к следующему
   запуску. Документация фиксирует эту семантику.
5. **Raw stdout.** В raw остаются события всех попыток; text/tools/files строятся только по
   успешной попытке. Уже выданный raw-поток отозвать нельзя.
6. **PHP/bash не унифицированы полностью.** PHP берёт первую резервную команду через
   `getCommand()`; полный обход остаётся отдельной задачей.
7. **Предсуществующий stall-kill живого запуска.** Техдолг EINTR/stall вынесен в
   `TASK-techdebt-watch-subagent-stall-kill-live-run`; в этой задаче не изменялся.
8. **Ручной smoke не выполнен.** Нужен реальный инцидент `insufficient_quota`; фикстуры
   подтверждают контракт, но не доступность конкретного внешнего провайдера.
9. **Проверка среды.** PHPUnit выполнялся на доступном PHP 8.5.13; точный средовой PHP 8.4.1
   из CI локально не воспроизводился. Полный `make check` и средовые smoke остаются за
   тимлидом/CI.

Новых `@todo`/`@techdebt`, временных обходов и скрытых значений по умолчанию не добавлено.

---

## 8. Вывод

Все обязательные пункты сегмента 3 реализованы и подтверждены зелёным регрессионным
каталогом. Диспетчер переходит на резерв только при квоте, не смешивает резерв с временными
повторами, сохраняет обратную совместимость без цепочки и выдаёт наблюдаемый финальный
результат. Матрица A1–I1, повтор и last-wins на резерве, вход N-4/N-5/G-1/G-2 и запреты
Won't Have закрыты.

Рабочее дерево готово к проверке тимлида. Остаются внешние к этому раунду шаги: полный
`make check`, средовые CI-проверки, ревью и — при наличии реального инцидента — Should-smoke
на живом провайдере.

---

## 9. Доработка по ревью

**Дата:** 2026-12-09  
**Вход:** одобрение Пуаро с CR-1…CR-6 и одобрение Локи с N-1…N-6; в работу взяты
только пункты фикс-раунда 1–5. Коммит и push не выполнялись.

### 9.1. Что изменено

1. **N-3 + CR-3 + CR-4 — предпроверка всей цепочки.** Добавлены общие помощники
   `count_user_prompt_slots()`, `validate_user_prompt_slots()` и
   `warn_pi_profile_without_jsonl_flags()`. Слоты `@user-prompt` и предупреждение о
   pi-профиле без `--mode json`/`-p` проверяются для primary и каждого резервного
   элемента конверта до первого запуска агента; после read-only предпроверки
   восстанавливается primary. Те же помощники вызываются при активации резерва.
   Для недостижимого после предпроверки позднего отказа активации установлен
   осмысленный `reason=fallback_profile_invalid` вместо `unknown`. Новые стражи:
   резерв с двумя слотами отклоняется без единого вызова primary; предупреждение
   резерва без JSONL-флагов печатается на предпроверке и при активации.
2. **CR-2 + N-4 — единый таймерный инвариант.** Общая проверка остатка
   soft/hard, терминального `_watch_timeout`, `reason` и `exit 1` вынесена в
   `check_run_time_budget()`. Она используется перед переходом, перед расчётом
   паузы повтора и после паузы; остатки `hard_remaining`/`soft_remaining` по-прежнему
   ограничивают backoff. Тест `fallbackTransitionDoesNotExtendSoftBudget` подаёт
   квоту primary после исчерпания soft и подтверждает `exit 1`, терминальный
   `_watch_timeout`/`reason=soft_timeout`, ноль `_watch_fallback`, ровно один вызов
   раннера и одну сводку.
3. **N-5 — комментарии.** Из `watch-subagent.sh` убраны устаревшие утверждения о
   повторах/резерве как будущих задачах и о любом отказе как прежнем
   `agent_error_event`. Комментарии теперь описывают реализованные диспетчер и
   TOCTOU-семантику; код восьмистрочного вывода `load_role_profile()` не менялся.
4. **N-2(2) — предупреждение о stall/hard-kill.** В `SKILL.md` и
   `docs/guide/troubleshooting.md` зафиксировано: терминальный stall/hard-kill
   наблюдателя прерывает запуск целиком, без повторов, резерва и финального
   `_watch_error`; сводка best-effort. Добавлены ссылки на
   `todo/backlog/TASK-techdebt-watch-subagent-stall-kill-live-run.todo.md`.
5. **CR-6 — именование.** Глобал `fallback_from` переименован в `_fallback_from`;
   внешние поля журналов и JSON `from=…`/`"from"` сохранены.

### 9.2. Фактические проверки фикс-раунда

```text
WATCH_RETRY_INITIAL_DELAY=0 vendor/bin/phpunit \
  --filter 'fallbackProfileWithDuplicatePromptSlotFailsFastBeforePrimaryAttempt|piFallbackProfileFlagsWarnAtPreflightAndActivation|fallbackTransitionDoesNotExtendSoftBudget' \
  tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php
→ OK (3 tests, 25 assertions), Time: 00:04.169

WATCH_RETRY_INITIAL_DELAY=0 vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/
→ OK (139 tests, 1238 assertions), Time: 01:38.036, Memory: 12.00 MB

bash -n docs/agents/skills/run-subagent/scripts/watch-subagent.sh
→ exit 0, вывод пуст

php -l tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php
→ No syntax errors detected

git diff --check
→ exit 0, вывод пуст

Удалённые строки с assert в diff WatchSubagentScriptTest.php: 0
```

Регрессионный каталог вырос со 136 тестов / 1213 проверок до 139 тестов / 1238
проверок исключительно за счёт трёх новых стражей. Прогон выполнен на доступном
PHP 8.5.13. Полный `make check` не запускался по прямому ограничению тимлида.

### 9.3. Диспозиции невзятых замечаний

- **N-1 / CR-1:** судьба правок исторических консульт-отчётов и области обязательного
  grep — решение владельца; в этом фикс-раунде исторические отчёты не редактировались.
- **N-2(1):** синхронизация задач и закрытие/принятие риска stall-kill живого запуска —
  решение владельца; выполнена только предписанная документационная часть N-2(2).
- **CR-5:** риск многострочного `text=` принят; единая нормализация относится к
  классификатору сегмента 2 и здесь не менялась.
- **N-6:** гейт `profile`/`attempts_total` на настроенную цепочку оставлен как осознанный,
  по комментарию тимлида; словарь старой конфигурации не изменялся.
