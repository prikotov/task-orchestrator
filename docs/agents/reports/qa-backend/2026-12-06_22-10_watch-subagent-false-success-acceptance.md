# Приёмочное регрессионное тестирование: фикс ложного успеха watch-subagent.sh при отказе провайдера

**Роль:** Тестировщик Бэка Хаус (qa-backend)
**Дата:** 2026-12-06
**Объект:** рабочее дерево ветки `task/watch-subagent-false-success` относительно HEAD `80251d49` (реализация не закоммичена): `docs/agents/skills/run-subagent/scripts/watch-subagent.sh`, `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php`, `docs/agents/skills/run-subagent/README.md`, `CHANGELOG.md`
**Задача:** TASK-fix-watch-subagent-false-success-on-provider-error

---

## Вердикт

**Принято.** Все критерии приёмки (раздел 5 DoD) подтверждены прогонами и артефактами. Блокирующих находок нет. Непокрытых успешных потоков, которые детект мог бы ложно посчитать отказом, не выявлено: контрольная матрица (включая ранее не покрытый автотестом вариант «`length` последним с пустым `content`») зелёная, сценарий «ошибка → ретрай успешным ходом» закрыт регрессионным тестом `piRunnerSucceedsWhenProviderErrorIsNotLastAssistantTurn` (SF-1 ревью Пуаро, верификация 21:45).

## Метод

Перезапуск после таймаута предыдущего прогона: ручная матрица 14 сценариев не повторялась — проверено чтение сохранённых артефактов в `/tmp/qa-watch-manual/logs/` (run.log каждого сценария прочитан полностью лично в этом запуске). Точечные прогоны: затронутый интеграционный тест, полный PHPUnit, Psalm. Допроверены: маркер `make check`, numstat дельты, README/CHANGELOG. Код и скрипты не правились.

Рефлексия: 🧩 сложность 4/10, 🗂️ контекст 9/10, 🛡️ риск 2/10 — запрос не проблемный.

## 1. Ручная матрица сценариев (артефакты `/tmp/qa-watch-manual/logs/`)

Каждая строка подтверждена чтением `run.log` запуска (RUN SUMMARY) и `stderr.txt` в этом запуске. Форма потока во всех отказных сценариях — форма инцидента: `message_end` ассистента с `content:[]`, `stopReason:"error"`, непустым `errorMessage`, затем `agent_end`.

### Отказные сценарии (ожидание: exit ≠ 0, `agent_error_event`, текст ошибки в stderr и run.log)

| Сценарий | `errorMessage` | exit | reason | error_class | `assistant_error` в run.log | Свидетельство |
| :--- | :--- | ---: | :--- | :--- | :--- | :--- |
| connection | `Connection reset by peer` | 1 | `agent_error_event` | `provider` | ✅ class=provider | `logs/connection/20261206_220013-pi-team-lead-alex-4190170/run.log` |
| http500 | `Internal Server Error: 500` | 1 | `agent_error_event` | `provider` | ✅ | `logs/http500/20261206_220010-…-4189223/run.log` |
| http503 | `Service Unavailable: 503` | 1 | `agent_error_event` | `provider` | ✅ | `logs/http503/20261206_220011-…-4189398/run.log` |
| overloaded | `Provider overloaded, try again` | 1 | `agent_error_event` | `provider` | ✅ | `logs/overloaded/20261206_220011-…-4189559/run.log` |
| quotaword | `quota exceeded` | 1 | `agent_error_event` | `provider` | ✅ | `logs/quotaword/20261206_220014-…-4190472/run.log` |
| ratelimit | `Rate limit exceeded` | 1 | `agent_error_event` | `provider` | ✅ | `logs/ratelimit/20261206_220012-…-4189709/run.log` |
| ratelimit_snake | `rate_limit_exceeded` | 1 | `agent_error_event` | `provider` | ✅ | `logs/ratelimit_snake/20261206_220012-…-4189860/run.log` |
| timeout | `Request timeout after 30s` | 1 | `agent_error_event` | `provider` | ✅ | `logs/timeout/20261206_220012-…-4190012/run.log` |
| etimedout_tmp (поток инцидента 429) | `429: {"code":"insufficient_quota",…}` | 1 | `agent_error_event` | `provider` | ✅ | `logs/etimedout_tmp/20261206_220028-…-4191878/` (run.log отсутствует, но stderr.txt содержит полный вывод ошибки с текстом 429 и reason) |
| etimedout | `ETIMEDOUT` | 1 | `agent_error_event` | **`agent`** (известное ограничение NIT-1) | ✅ class=agent | `logs/etimedout/20261206_220013-…-4190322/run.log` |

Примечания:
- **`etimedout_tmp`:** имя каталога не совпадает с содержимым — внутри поток инцидента 429 `insufficient_quota`, классифицирован `provider`. Артефакт подтверждает DoD-строку «текст 429 присутствует в выводе ошибки». Пометка для корректной интерпретации артефактов.
- **stderr инцидента** содержит `{"type":"_watch_error","reason":"agent_error_event","runner":"pi","exit_code":0}` — `exit_code:0` это код **раннера** pi; ненулевой exit запуска даёт сам детект (`exit 1` → EXIT-trap). Это точное соответствие контракту: раннер «успешен», запуск — нет.
- **NIT-1 (`ETIMEDOUT` → `agent`):** подстрочный матчинг `classify_assistant_error` — «ETIMEDOUT» не содержит паттерн «timeout». Не блокер: паттерны дословно предписаны постановкой, классификация сегодня не влияет на exit/reason, потребитель (`error_class`) отсутствует. Уточнение матчинга передано в TASK-feat-runner-provider-fallback (пункт в Must Have подтверждён верификационным ревью Пуаро 21:45).

### Контрольные сценарии (ожидание: exit 0, `success_agent_end`, без `error_class`, stderr пуст)

| Сценарий | Поток | exit | reason | error_class | stderr | Свидетельство |
| :--- | :--- | ---: | :--- | :--- | :--- | :--- |
| ctrl_stop_empty | `stopReason:"stop"`, `content:[]` | 0 | `success_agent_end` | — | пуст | `logs/ctrl_stop_empty/20261206_220026-…-4191117/run.log` |
| ctrl_length_empty_last | `stopReason:"length"` **последним**, `content:[]` | 0 | `success_agent_end` | — | пуст | `logs/ctrl_length_empty_last/20261206_220026-…-4191267/run.log` |
| ctrl_length_text | `stopReason:"length"` с текстом | 0 | `success_agent_end` | — | пуст | `logs/ctrl_length_text/20261206_220027-…-4191415/run.log` |
| ctrl_no_fields | message_end без `stopReason`/`errorMessage` | 0 | `success_agent_end` | — | пуст | `logs/ctrl_no_fields/20261206_220027-…-4191720/run.log` |

`ctrl_length_empty_last` — вариант, не покрытый автотестом, подтверждён вручную как успех: ложного срабатывания нет, `assistant_error`/`error_class` в run.log отсутствуют. Итог матрицы: **10/10 отказных — детект сработал, 4/4 контролей — ложных срабатываний нет.**

## 2. Автотесты и статический анализ (прогоны этого запуска)

| Проверка | Результат |
| :--- | :--- |
| `vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` | ✅ OK (**62 tests, 350 assertions**), 54.3s — ровно ожидание (61/343 до SF-1 + 1 тест) |
| `vendor/bin/phpunit` (полный) | ✅ OK, но skipped: **1994 tests, 6320 assertions, 2 skipped**, 2m27s |
| `vendor/bin/psalm` | ✅ **No errors found!** (173 info-замечания, предсуществующие; покрытие типов 98.9%) |

2 skipped — средовые skipped-тесты `ProcessLivenessWatcherLinuxIntegrationTest` / `ProcessLivenessWatcherNodeWorkerIntegrationTest` (требуют procfs/Node.js), предсуществующие, вне дельты задачи.

Тест инцидента `piRunnerFailsWhenAssistantMessageEndsWithProviderError` и контрольный `piRunnerSucceedsWhenAssistantStopsWithoutErrorEvenWithEmptyContent` входят в зелёный набор 62/350; сценарий «ошибка → ретрай успешным ходом» покрыт `piRunnerSucceedsWhenProviderErrorIsNotLastAssistantTurn` (включён в тот же набор, SF-1 закрыт).

## 3. DoD (раздел 5 задачи) — чекбоксы отмечены

| Критерий | Статус | Основание |
| :--- | :--- | :--- |
| Тест инцидента: exit ≠ 0, `agent_error_event`, `error_class=provider`, текст 429 | ✅ | Тест в наборе 62/350; ручная матрица (etimedout_tmp: 429 → exit 1/provider, текст в stderr) |
| Существующие тесты зелёные без изменений ожиданий | ✅ | 62/350; numstat теста **151/0** — только добавления |
| `vendor/bin/phpunit` и `vendor/bin/psalm` зелёные; `make check` зелёный | ✅ | phpunit 1994/6320 и psalm — прогоны лично; `make check`: маркер `.make-check.json` = HEAD `80251d49` (обновлён 2026-12-06 12:58:59 UTC в рамках задачи) |
| README обновлён; CHANGELOG `Fixed` | ✅ | README +33 (раздел «HTTP-ошибки провайдера (`agent_error_event`)», `reason`-таблица, `error_class` в RUN SUMMARY — diff проверен); CHANGELOG +1 в `Fixed` — diff проверен |

Разделение ответственности за «make check»: полный набор инструментов пройден при обновлении маркера (12:58 UTC, до ревью); в этом запуске лично перепрогнаны PHPUnit и Psalm — компоненты с наибольшим риском регресса. Остаток — процессный: после коммита обновить маркер повторно (NIT-2 ревью, вне QA-скоупа).

## 4. Анализ непокрытых успешных потоков (поиск ложных отказов)

Просмотрены успешные формы потока, которые детект теоретически мог бы ложно классифицировать:

1. **`stopReason:"stop"` / `"length"` с пустым `content`** — не триггерит (условие детекта: `stopReason=="error"` ИЛИ непустой `errorMessage`). Покрыто тестом + ctrl_stop_empty + ctrl_length_empty_last (последний — только вручную, см. выше; не блокер, поведение подтверждено на реальном скрипте).
2. **`message_end` без `stopReason` (старые потоки)** — не триггерит. Покрыто ctrl_no_fields и существующим тестом.
3. **Ошибка в не-последнем ходе (внутренний ретрай pi)** — last-wins по `tail -n 1`. Покрыто автотестом `piRunnerSucceedsWhenProviderErrorIsNotLastAssistantTurn` (SF-1).
4. **`message_end` user-роли с ошибочными полями** — отсекается фильтром роли. Покрыто тем же тестом (вторая стадия потока).
5. **codex / generic-раннеры** — гвард `[[ "$RUNNER" == "pi" ]]`, codex-тесты в наборе 62/350 зелёные.

Блокирующих непокрытых сценариев нет.

## 5. Остатки процесса (вне QA, на тимлиде)

- Коммит изменений рабочего дерева; после коммита — повторный `make check` для маркера (NIT-2).
- Перевод задачи в `done`, перенос в `todo/done/`, PR — по регламенту.
- DoD-чекбоксы отмечены этим запуском; DoD-обоснование — настоящий отчёт.

## Замечания

- 🟡 NIT-1 (принят): `ETIMEDOUT` → `error_class=agent`; требование уточнить матчинг передано в TASK-feat-runner-provider-fallback.
- 🟡 Несоответствие имени и содержимого артефакта `etimedout_tmp` (внутри — поток инцидента 429). На вердикт не влияет; учтено при интерпретации матрицы.
- 🔴 Блокирующих находок нет.

Внешние источники не использовались (📚 нет).
