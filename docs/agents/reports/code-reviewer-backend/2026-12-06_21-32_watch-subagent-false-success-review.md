# Ревью: фикс ложного успеха watch-subagent.sh при отказе провайдера

**Роль:** Ревьювер Бэка Пуаро (code-reviewer-backend)
**Дата:** 2026-12-06
**Объект:** рабочее дерево ветки `task/watch-subagent-false-success` относительно HEAD `80251d49` (реализация не закоммичена):
`docs/agents/skills/run-subagent/scripts/watch-subagent.sh`, `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php`, `docs/agents/skills/run-subagent/README.md`, `CHANGELOG.md`, файл задачи, `.make-check.json`
**Задача:** TASK-fix-watch-subagent-false-success-on-provider-error

---

## Вердикт

**Change Request** — к апруву готово после одного should-fix (тест на сценарий «ошибка → ретрай успешным ходом»). Блокирующих замечаний нет. Постановка выполнена по Must Have полностью, главный риск (ложное срабатывание на успешных потоках) закрыт корректно и защищён детектом.

## Метод

Статическое сопоставление дельты `git diff HEAD` с постановкой (MoSCoW раздел 3, критерии приёмки раздел 5, риски раздел 7); точечный запуск затронутого теста; ручная верификация спорных участков bash/jq в изолированном каталоге `/tmp`. Код исполнителем не исправлялся в ходе ревью.

Рефлексия: 🧩 сложность 6/10, 🗂️ контекст 9/10, 🛡️ риск 3/10 — запрос не проблемный.

## Результаты проверок

### 1. Полнота против Must Have и критериев приёмки — ✅ соответствует

| Требование | Статус | Свидетельство |
| :--- | :--- | :--- |
| exit ≠ 0, `_EXIT_REASON=agent_error_event` | ✅ | `pi_assistant_failed_or_report()` (watch-subagent.sh:1090–1099) вызывается на обоих путях успеха pi: agent_end в потоке (строка 1480) и success-event в outfile (строка 1576); `exit 1` → EXIT-trap `cleanup` пишет `reason=agent_error_event` в RUN SUMMARY |
| Текст ошибки в run.log одной строкой | ✅ | `log_run "assistant_error class=… stop_reason=… text=…"` (строка 1094); jq `@tsv` экранирует `\n`/`\t`/`\\` — многострочный `errorMessage` остаётся одной строкой. Проверено вручную: `"line1\nline2\twith tab"` → `error	line1\nline2\twith tab` (одна строка) |
| Текст ошибки в stderr с сохранением маскирования | ✅ | `print_runner_error` + `print_assistant_error_text` (строки 1078–1082); маскирование `@user-prompt` в `runner_cmd_redacted` (строки 1401–1409) не тронуто; формат `_watch_error` переиспользован, тексты существующих ошибок не изменены |
| `error_class` в RUN SUMMARY | ✅ | `emit_run_summary` (строки 1170–1176) пишет `error_class=` только при непустом `_ASSISTant_ERROR_CLASS`, порядок строки совпадает с README |
| Тест инцидента | ✅ | `piRunnerFailsWhenAssistantMessageEndsWithProviderError` (WatchSubagentScriptTest.php:1033): форма инцидента — `content:[]`, нулевой `usage`, `stopReason:"error"`, `errorMessage` с 429, затем `agent_end`, exit 0 → ассерты: exit ≠ 0, `agent_error_event`, `error_class=provider`, `429`/`insufficient_quota` в stderr и run.log |

### 2. Главный риск (раздел 7): защита от ложных срабатываний — ✅ детект корректен, покрытие почти полное

Детект строго по `stopReason == "error"` ИЛИ непустому `errorMessage` ПОСЛЕДНЕГО assistant `message_end` (`pi_last_assistant_message_failed`, строки 1043–1078; условие на строках 1065–1067). Сценарии:

| Сценарий риска | Защита | Тест |
| :--- | :--- | :--- |
| `stopReason:"length"`/`"stop"` с пустым текстом | ✅ не триггерит (условие `stop_reason != "error" && -z "$error_text"` → нет отказа) | ✅ `piRunnerSucceedsWhenAssistantStopsWithoutErrorEvenWithEmptyContent` (строка 1074): `stopReason:"stop"` с `content:[]` — exit 0 |
| Несколько `message_end` (ошибка → ретрай успешным ходом) | ✅ last-wins по `tail -n 1`; проверено вручную: ошибка 429 → успешный ход → success | ❌ **теста нет** — замечание SF-1 |
| `message_end` user-роли с ошибочными полями | ✅ фильтр `.message?.role? == "assistant"` отсекает | ❌ косвенно не покрыт — предлагаю включить в SF-1 |
| Отсутствие `stopReason` (старые потоки) | ✅ пустые `stop_reason`/`error_text` → нет отказа | ✅ существующий `piRunnerDoesNotTreatAgentEndInToolResultAsSuccessEvent` (message_end без stopReason) зелёный |
| codex / generic-раннеры | ✅ гвард `[[ "$RUNNER" == "pi" ]]` (строка 1091) | ✅ codex-тесты зелёные |

### 3. Классификация `error_class` (вопрос самопроверки исполнителя) — nit, допустимо с передачей в fallback-задачу

Вручную подтверждены все три озвученных вектора: `"parsed 3500 items"` → `provider` (подстрока `500`), `"quotas_file not found"` → `provider` (подстрока `quota`), `"Request timed out after 30s"` → `agent` (не ловится словами «timed out»).

Оценка: **не блокер и не should-fix в этой задаче**. Основания:
- паттерны дословно предписаны постановкой (Must Have № 2: `429`, `5xx`, `quota`, `overloaded`, `rate limit`, `timeout`, `Connection`) — расхождения реализации с постановкой нет, значит по правилам функционального ревью это не «отклонение»;
- потребитель отсутствует: `error_class` сегодня только в run.log, на exit-код и reason не влияет — текущий blast radius нулевой;
- эвристичность задокументирована: комментарий `classify_assistant_error` (строки 1018–1022) и README (раздел «HTTP-ошибки провайдера», паттерны перечислены буквально).

Условие принятия: при заведении TASK-feat-runner-provider-fallback перенести в неё требование уточнить матчинг (границы слова, «timed out», «connection reset» и др.) — уточнение классификации обязанность той задачи, до её появления поведение фиксируется как эвристика.

### 4. Качество bash и отсутствие регрессов — ✅

- jq-фильтр: `fromjson?` + `-R` (паттерн существующего `is_runner_failure_event`) — повреждённая строка потока пропускается, скан не прерывается; `@tsv`-экранирование верифицировано; `cut -f1/-f2` корректны, т.к. реальные табуляция/перевод строки внутри значений экранированы.
- Guard-ветка `[[ -n "${OUTFILE:-}" && -s "$OUTFILE" ]]` — пустой/отсутствующий outfile не даёт ложного отказа.
- Обнуление глобалов в начале `pi_last_assistant_message_failed` исключает протокол между вызовами двух путей.
- codex-ветка (`turn.failed`), `missing_agent_end`, `runner_failed_event` — код не изменён, все существующие тесты зелёные.
- Существующие тесты не правились: в диффе тестового файла только добавления (+114, удалений нет).
- Инъекций нет: текст ошибки нигде не попадает в `eval`/командную строку; `_watch_error` собирается из статических строк. Уязвимостей не обнаружено; секреты в код/логи не протекают (текст ошибки — ответ провайдера, печатается так же, как и существующий tail ERRFILE без маскирования — консистентно с прежним поведением).

### 5. Границы Won't Have — ✅ не нарушены

Retry/fallback не введён (README явно отправляет в TASK-feat-runner-provider-fallback); таймауты, stall-логика, формат строк 1–8 профиля, контракты событий, тексты существующих ошибок — не тронуты (в диффе скрипта только добавления и уточнение шапки).

### 6. Тесты — ✅ за исключением SF-1

Фикстурный pi-раннер (`writeFakeRunner` + `FAKE_RUNNER_EVENTS`) воспроизводит форму инцидента точно; тесты изолированы (tempDir, WATCH_LOG_DIR), внешних сервисов нет; имена говорящие; комментарии-обоснования на русском со ссылкой на задачу; дублирования нет — общий хелпер `runScript()`. Прогон: `vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` — **OK (61 test, 343 assertions)**.

### 7. Документация — ✅

README: новый раздел «HTTP-ошибки провайдера (`agent_error_event`)» согласован с кодом построчно (reason, stderr, строка `assistant_error …` в run.log, `error_class`, семантика last-wins и «stop»/«length»); строка `error_class` в блоке RUN SUMMARY — в фактическом порядке вывода; таблица `reason` дополнена. CHANGELOG: запись в `Fixed`, полное и точное описание, ID задач указаны. SKILL.md: устаревших упоминаний нет (проверено поиском по `success_agent_end`/`agent_error_event`/`error_class`/«HTTP-ошибки провайдера»). Шапка скрипта (строки 91–95) обновлена.

### 8. Конвенции и стиль — ✅

Комментарии в коде на русском, ссылаются на задачу и инцидент; именование bash-функций (snake_case) и тестов (camelCase + `#[Test]`) соответствует существующим соглашениям набора; интеграционный тест соответствует конвенциям тестирования (изоляция, ассерты, без внешних сервисов); подавлений анализаторов нет (bash psalm не покрывает).

---

## Замечания (Change Request)

### SF-1 (should-fix): нет регрессионного теста на «ошибка → ретрай успешным ходом»

- **Файл:** `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` — добавить тест после `piRunnerSucceedsWhenAssistantStopsWithoutErrorEvenWithEmptyContent` (строка 1074; вставка перед `piRunnerClassifiesAssistantErrorWithoutTextAsUnknown`, строка 1093).
- **Суть:** README навыка явно декларирует: «если ход с отказом был не последним (pi доработал после внутреннего ретрая) — запуск считается успешным», и раздел 7 задачи относит сценарий «несколько message_end (ошибка → ретрай успешным ходом)» к главному риску. Поведение в коде корректно (last-wins, проверено вручную), но застраховано только моим ручным прогоном — регрессия `tail -n 1` на `head -1`/`grep` пройдёт незамеченной.
- **Ожидаемое решение:** один тест с потоком вида `assistant message_end stopReason:"error"` + `429` → (опционально `message_end` роли `user` с ошибочными полями — закроет и фильтр ролей) → `assistant message_end` успешный ход → `agent_end`; ассерт: exit 0. Имя, например, `piRunnerSucceedsWhenProviderErrorIsNotLastAssistantTurn`.

### NIT-1 (nit): подстрочная классификация `error_class` — передать в TASK-feat-runner-provider-fallback

- **Файл:** `docs/agents/skills/run-subagent/scripts/watch-subagent.sh:1023–1031` (`classify_assistant_error`).
- **Суть:** ложные `provider` («3500 items», «quotas_file») и пропуск «timed out» подтверждены. В этой задаче правка не требуется (см. раздел 3 выше). Действие: при заведении TASK-feat-runner-provider-fallback внести в неё пункт «уточнить матчинг классификации (границы слова, „timed out“, формы connection-ошибок)».

### NIT-2 (nit, процесс): маркер `.make-check.json` потребует обновления после коммита

- **Файл:** `.make-check.json:1` — маркер сейчас ссылается на HEAD `80251d49`, реализация ещё не закоммичена. После коммита изменений повторить `make check`, чтобы CI-проверка `local-check-proof` (связь маркера с последним кодовым коммитом) осталась зелёной. На вердикт ревью не влияет.

---

## Примечания процесса

- Статус задачи `in_progress`, DoD (раздел 5) не отмечен — корректно; перевод в `done` и перенос в `todo/done/` — после зелёного CI по установленному регламенту.
- `psalm`/`deptrac` на bash-скрипт не распространяются; полный `make check` исполнителем запускался (маркер обновлён 2026-12-06 12:58 UTC), reviewer ограничился точечным прогоном затронутого набора тестов согласно методу ревью.
- Внешние источники не использовались (📚 нет).

---

## Верификационное ревью (доработка)

**Дата:** 2026-12-06 21:45
**Объект:** рабочее дерево ветки `task/watch-subagent-false-success` относительно HEAD `80251d49` (реализация по-прежнему не закоммичена)
**Метод:** только проверка устранения замечаний из этого отчёта; код не исправлялся.

| Замечание | Результат | Свидетельство |
| :--- | :--- | :--- |
| SF-1: регрессионный тест «ошибка → ретрай успешным ходом» | ✅ устранено | Тест `piRunnerSucceedsWhenProviderErrorIsNotLastAssistantTurn` (WatchSubagentScriptTest.php:1094) вставлен точно в предписанное место — между `piRunnerSucceedsWhenAssistantStopsWithoutErrorEvenWithEmptyContent` (строка 1074) и `piRunnerClassifiesAssistantErrorWithoutTextAsUnknown` (строка 1131). Поток соответствует решению из замечания: assistant `message_end` с `stopReason:"error"`, пустым `content`, `429 insufficient_quota` → user `message_end` с ошибочными полями (дополнительно закрывает фильтр ролей) → assistant `message_end` успешного хода (`stopReason:"stop"`, непустой текст) → `agent_end`. Ассерты шире требовавшихся и корректны: exit 0, `exit_code=0 reason=success_agent_end` в run.log, отсутствие `assistant_error` и `error_class` в run.log. Скрипт не тронут: все строки-свидетельства прошлого ревью совпадают (`pi_last_assistant_message_failed` 1043, условие 1065–1067, `pi_assistant_failed_or_report` 1090–1099, `tail -n 1` на 1059, вызовы 1480/1576); диф тестового файла — только добавления (151/0). Прогон: точечно — OK (1 test, 7 assertions); весь набор — OK (62 tests, 350 assertions) против 61/343 на прошлом ревью — ровно +1 тест без регрессий |
| NIT-1: перенос требования уточнить матчинг `classify_assistant_error` в TASK-feat-runner-provider-fallback | ✅ условие принятия выполнено | В `todo/backlog/TASK-feat-runner-provider-fallback.todo.md`, раздел 3 «Must Have», пункт добавлен сразу после пункта про классификацию ошибок; содержание покрывает требование ревью: границы слова для 429/5xx/quota с конкретными ложными срабатываниями («3500 items», «quotas_file»), формы «timed out»/«connection reset», явная пометка «эвристика», ссылки на отчёт ревью и README скилла. Отсутствие записи в «Историю изменений» принято как обоснованное отклонение: валидатор подтверждает предсуществующие ошибки формата файла (`missing section: Human Brief`, формат `depends_on`), а документированное поведение `todo-md history` — «an invalid file is left unchanged», т.е. инструмент отказывается от записи; ручная вписка строки в обход валидации нарушила бы контракт инструмента. Исправление формата — скоуп существующей техдолг-задачи `TASK-chore-todo-md-legacy-validation` (существует в `todo/backlog/`). Отклонение оформлено корректно |
| NIT-2: маркер `.make-check.json` | ⏸ вне скоупа | По инструкции верификации — на тимлиде после коммита; не проверялось |

### Вердикт

**Апрув.** Оба проверяемых замечания (SF-1, NIT-1) устранены: SF-1 — тестом в предписанном месте с точным потоком и ассертами; NIT-1 — пунктом в Must Have fallback-задачи, отклонение по истории изменений обосновано и оформлено через существующий техдолг. Блокирующих и оставшихся замечаний нет. Остаток процесса (не код): коммит изменений, обновление маркера `make check` после коммита (NIT-2), перевод задачи в `done` — по регламенту.
