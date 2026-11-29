# Ревью ветки `task/round-file-fields-string-gate` (is_string-гейты `response_file`/`error_file` и типизация `system`/`user`/`role` в `parseRoundFiles()`)

**Роль:** Ревьювер бэка Пуаро
**Дата:** 2026-11-29
**Объект:** ветка `task/round-file-fields-string-gate`, HEAD `848becdc` (`docs(todo): start TASK-techdebt-round-file-fields-string-gate`) + незакоммиченный рабочий диф; база — `main` `4d0b1e24` (сестринский гейт `error_message`, PR #533), ветка на 1 коммит впереди, расхождения с базой нет (`git rev-list --left-right --count main...HEAD` → `0 1`).
**Задача:** [`todo/TASK-techdebt-round-file-fields-string-gate.todo.md`](../../../../todo/done/TASK-techdebt-round-file-fields-string-gate.todo.md) — CR-4 ревью ветки `round-error-message-string-gate` (вариант «б»: отдельная задача техдолга).

| Файл | Тип | Содержание |
| :--- | :--- | :--- |
| `src/Module/DynamicLoop/Infrastructure/Service/ChainSessionWriter.php` | изменён (24 / −15) | `is_string`-гейты `response_file` (`:352`) и `error_file` (`:355`) в `parseRoundFiles()`; типизация `system`/`user`/`role` через локальные переменные и `is_string` (`:336-342`); док-гарды в `resumeSession()` (`:198-205`) и `parseRoundFiles()` (`:315-322`) |
| `tests/Unit/Infrastructure/Service/Chain/ChainSessionWriterStringFieldGateTest.php` | новый (240 строк) | 3 теста: нестроковые `response_file`, `error_file`, `system`/`user`/`role`; хелперы `startSessionWithRound()`, `writeSessionJson()`, `decodeSessionJson()`, `rmdirRecursive()` |

---

## 1. Вердикт

**ОДОБРЕНО по коду (approve-with-notes). Блокирующих замечаний нет.**

Реализация полная и в границах постановки: Must Have §3 закрыт (гейты обоих опциональных файловых полей, типизация трёх обязательных строк, док-гарды, зелёные анализаторы без подавлений), Won't Have соблюдён (формат `session.json`, публичные контракты, нормализация `''`, сторож- и roundtrip-тесты PR #527/#530 не тронуты). Заявленные в докблоке теста мутационные проверки **воспроизведены независимо** (8 мутаций, §4): удаление гейта `response_file`/`error_file` и возврат группы `system`/`user`/`role` к `?? ''` роняют заявленные тесты; обратная мутация «гейт слишком узкий» ловится roundtrip- и контрактным тестами.

Одно замечание к точности теста (**CR-1**, не блокирует функциональность): для поля `role` подставлено значение `null`, а `null ?? ''` даёт `''` и в старой реализации — поэтому мутация «вернуть только `role` к `?? ''`» остаётся зелёной. Правка — одна строка теста.

Два процедурных пункта — к финализации (**CR-2**, **CR-3**): файл задачи не актуализирован результатами, маркер `.make-check.json` ещё не сформирован (порядок финализации критичен, см. ретро PR #530).

---

## 2. Соответствие постановке

### Must Have (§3, строки 69-71)

| Требование | Статус | Доказательство |
| :--- | :--- | :--- |
| `response_file`/`error_file` не строкового типа не попадают в форму; симметрично гейту `error_message` | ✅ | `ChainSessionWriter.php:352`, `:355` — `isset(...) && is_string(...) && ... !== ''`, байт-в-байт по образцу `:358` (`error_message`) и `:346-348` (`model`/`provider`/`thinking`). Поведенческий probe (§5): `456`, `123`, `null`, `false` → ключа в форме нет; `'ok.md'` → сохраняется |
| `system`/`user`/`role` гарантированно `string` (нестрока ≡ отсутствие ключа → `''`) | ✅ | `:336-338` — чтение в локальные переменные; `:340-342` — `is_string(...) ? ... : ''`. Probe: `789` (int), `['a','b']` (array), `42` (int), `null` → `''` в форме и `''` после перезаписи `session.json` |
| Док-гарды в `parseRoundFiles()` и `resumeSession()` дополнены описанием гейтов (только текст) | ✅ | `:198-205`, `:315-322`; в телах методов, кроме условий гейтов и чтения в локальные, изменений нет (полный диф — +24 / −15, из них 16 добавленных строк — докблоки) |
| `psalm`, `phpstan`, полный `phpunit` зелёные без новых подавлений | ✅ | §3; в изменённых файлах нет `@psalm-suppress`, `@phpstan-ignore*`, `@SuppressWarnings`, оператора `@` (grep пуст), конфиги анализаторов и baseline-файлы не менялись |

### Won't Have (§3, строки 73-74) — границы соблюдены

| Ограничение | Проверка |
| :--- | :--- |
| Не менять формат `session.json` и публичные контракты | `writeSessionJson()` (`:394-441`) не тронут, белый список ключей прежний; `DynamicLoopSessionReaderInterface`/`DynamicLoopSessionWriterInterface` в диффе отсутствуют; `ChainSessionWriterRoundTripAllFieldsTest` и `ChainSessionReaderRoundFilesContractTest` зелёные |
| Не менять нормализацию `''` | Условия `!== ''` сохранены в обоих новых гейтах; probe: `response_file: ''` → ключ отброшен (как до правки), `getRoundFiles()` без `response` |
| Не трогать сторож- и roundtrip-тесты PR #527/#530 | `git status --porcelain -uall` — ровно 2 записи (`M` Writer, `??` новый тест). `ChainSessionRoundShapeGuardTest`, `ChainSessionWriterRoundTripAllFieldsTest`, `ChainSessionWriterStateResetTest` не изменены; новый тест вынесен в отдельный файл, парные тесты PR #530 не тронуты |
| Не вводить подавления Psalm/PHPStan | ✅ (см. выше) |

### DoD (§5, строки 83-85)

| Критерий | Статус |
| :--- | :--- |
| Тесты добавлены и подтверждены мутационной проверкой | ✅ с оговоркой CR-1 (для `role` — только групповая чувствительность) |
| Диф ограничен `ChainSessionWriter.php` + тесты + задача | ✅ по коду (2 файла); файл задачи пока только стартовый коммит `848becdc` — актуализация в CR-2 |
| Статический анализ и полный PHPUnit зелёные | ✅ (§3) |
| Отдельный PR от актуального `main`; задача в `done` | ⏳ не выполнено: PR нет, `status: in_progress` (CR-2) |

---

## 3. Независимые прогоны (2026-11-29, 11:35–11:55, текущее рабочее дерево)

| Команда | Результат |
| :--- | :--- |
| `vendor/bin/psalm --no-progress` | `No errors found!`; 168 info-issue (база `848becdc` — 167, см. OBS-3) |
| `vendor/bin/phpstan analyse --no-progress` | `[OK] No errors` (level 8, `reportUnmatchedIgnoredErrors: true`) |
| `vendor/bin/phpunit` | `OK, but some tests were skipped! Tests: 1800, Assertions: 5511, Skipped: 2` (база PR #533 — 1797 / 5484; дельта ровно `+3` теста / `+27` утверждений = новый файл) |
| `vendor/bin/phpunit tests/Unit/Infrastructure/Service/Chain/` | `OK (170 tests, 640 assertions)` |
| `vendor/bin/phpunit tests/Unit/Infrastructure/Service/Chain/ChainSessionWriterStringFieldGateTest.php` | `OK (3 tests, 27 assertions)` |
| `vendor/bin/phpunit tests/Integration/Bin/PharSmokeScriptTest.php --display-skipped` | 2 пропуска — предсуществующие (`Box is installed locally; full PHAR build is covered in CI release-phar`), диффа не касаются |
| `vendor/bin/phpcs --standard=phpcs.xml.dist` по обоим файлам | exit 0, замечаний нет |
| `vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress` | 0 violations, 0 warnings (208 uncovered — как и до правки) |
| `php vendor/bin/todo-md validate TASK-techdebt-round-file-fields-string-gate` | `0 error(s), 0 warning(s)` |

Целостность после мутаций: `sha256` файла Writer до и после серии мутаций — `3f9b9941cb62ba8e8d74d93579c3652d92ffdc3334c2b60b6bda63f32308d3a2`; хеш `git diff` — `e9f309e49cbac6d26ab06ad9db7ad11361ea19d81946af8ffe05092b39a7858c` (до и после); `git status` — те же 2 записи.

---

## 4. Мутационная верификация (проведена независимо)

Метод: резервная копия `ChainSessionWriter.php` в `/tmp`, точечная мутация, прогон `vendor/bin/phpunit tests/Unit/Infrastructure/Service/Chain/`, возврат копии с контролем `sha256`.

| # | Мутация | Ожидание | Факт |
| :--- | :--- | :--- | :--- |
| M1 | `:352` — вернуть `($rd['response_file'] ?? '') !== ''` | падает `nonStringResponseFileOnResumeBehavesAsMissingKey()` | ✅ `1) …::nonStringResponseFileOnResumeBehavesAsMissingKey` |
| M2 | `:355` — вернуть `($rd['error_file'] ?? '') !== ''` | падает `nonStringErrorFileOnResumeBehavesAsMissingKey()` | ✅ `1) …::nonStringErrorFileOnResumeBehavesAsMissingKey` |
| M3 | `:336-342` — вернуть всю группу к `?? ''` | падает `nonStringSystemUserAndRoleFallBackToEmptyString()` | ✅ `1) …::nonStringSystemUserAndRoleFallBackToEmptyString` |
| M4 | `:342` — вернуть только `'role' => $role ?? ''` | (проверка поштучной чувствительности) | ❌ **не ловится** — тест зелёный: `null ?? ''` даёт `''` и в старой реализации (CR-1) |
| M5 | `:352` — снять `&& $rd['response_file'] !== ''` | (проверка контракта `'' ≡ нет артефакта`) | ❌ **не ловится** — контракт `''` для `response`/`error` тестами не закреплён (OBS-4, предсуществующий пробел: диф поведение `''` не меняет) |
| M6 | `:352` — гейт «слишком узкий» (`if (false)`) | падает roundtrip/контрактный тест | ✅ `ChainSessionWriterRoundTripAllFieldsTest::successRecordWithAllFieldsSurvivesResumeAndRewriteWithoutLoss`, `ChainSessionReaderRoundFilesContractTest::resumeWithNonSequentialStepsReturnsListAndKeepsInternalSteps` |
| M7 | `:340` — вернуть только `system` к `?? ''` | падает `nonStringSystemUserAndRoleFallBackToEmptyString()` | ✅ |
| M8 | `:341` — вернуть только `user` к `?? ''` | падает `nonStringSystemUserAndRoleFallBackToEmptyString()` | ✅ |

Вывод: заявленные в докблоке теста три мутации (§4 M1, M2, M3) подтверждены дословно — формулировка докблока правдива. Поштучная чувствительность есть для `response_file`, `error_file`, `system`, `user`; для `role` её нет (M4) → CR-1. Защита от противоположной ошибки («гейт режет легальные значения») обеспечена существующими тестами (M6).

---

## 5. Поведенческий probe (независимо, вне тестов)

Скрипт во `/tmp`, временные каталоги сессий, файлы репозитория не менялись. После `resumeSession()` → `getRoundFiles()` → `updateSessionState(1)` (перезапись `session.json`):

| Подмена в `session.json` | Форма после resume | `session.json` после перезаписи |
| :--- | :--- | :--- |
| `response_file: 456` | `response` отсутствует, прочие поля целы | `response_file` отсутствует |
| `error_file: 123` (+ `error_message: 'msg'`) | `error` отсутствует, `response` цел | `error_file` отсутствует |
| `system_prompt_file: 789` | `system === ''` | `system_prompt_file === ''` |
| `user_prompt_file: ['a','b']` | `user === ''` | `user_prompt_file === ''` |
| `role: 42` | `role === ''` | `role === ''` |
| `role: null` | `role === ''` | `role === ''` |
| `response_file: null` | `response` отсутствует | `response_file` отсутствует |
| `response_file: ''` | `response` отсутствует (контракт `''` сохранён) | `response_file` отсутствует |
| `response_file: 'ok.md'` | `response === 'ok.md'` | `response_file === 'ok.md'` |
| `response_file: false` | `response` отсутствует | `response_file` отсутствует |

Повторный resume после перезаписи стабилен (все значения — строки), информация об артефактах на диске не теряется.

---

## 6. Качество тестов

**Признано корректным:**

1. **AAA** с разделением секций комментариями, стиль повторяет парные тесты PR #530 — читается предсказуемо.
2. **Ассерты по литералам, не «сам с собой»**: `assertCount(1, …)`, `assertArrayNotHasKey('response'…)`, `assertSame('backend_developer_levsha', …)`, повторная проверка **после** перезаписи `session.json` (`:79-81`, `:131-134`, `:161-171`) — закрыты оба уровня: форма и файл.
3. **Нет ложного покрытия от неудавшейся подмены файла**: если бы `writeSessionJson()` не сработал, значения остались бы валидными строками и `assertArrayNotHasKey`/`assertSame('', …)` упали бы. Хелпер `writeSessionJson()` (`:206-212`) закрывает nit OBS-3 предыдущего ревью (там был «сырой» `file_put_contents()`).
4. **Тест `error_file` проверяет, что артефакт на диске не удалён** (`assertFileExists`, `:127`) и что `error_message` не задет (`:126`, `:134`) — фиксируется именно «нет значения», а не «раунд потерян».
5. **Нестроки разных типов**: `int` (`:145`, `:66`), `bool` (`:146`), `null` (`:147`) — кроме `null` для `role`, который не дискриминирует реализацию (CR-1).
6. **Изоляция и уборка**: tmp-каталог на тест (`uniqid()`), рекурсивное удаление в `tearDown()`, без оператора `@`; после прогонов остаточных каталогов `/tmp/chain_session_string_gate_test_*` не остаётся.
7. **Независимость от парного файла**: новый класс вместо правки `ChainSessionWriterStateResetTest` — прямое следствие Won't Have «не трогать тесты PR #530»; дублирование хелперов (`decodeSessionJson`, `rmdirRecursive`) осознанно, замечанием не является.
8. **Прослеживаемость**: докблок класса (`:13-38`) связывает CR-4 → код → тесты → мутации, как в сестринской задаче.

**Замечание:** см. CR-1 (чувствительность `role`).

---

## 7. Док-гарды: сверка с кодом

| Док-гард | Утверждение | Факт |
| :--- | :--- | :--- |
| `resumeSession()` (`:198-205`) | «для опциональных `response`/`error`/`error_message` отсутствие ключа, пустая строка и нестрока ≡ „нет значения“; при разборе ключ отбрасывается; перезапись не восстанавливает; артефакты в каталоге сессии сохраняются; обязательные `system`/`user`/`role` → fallback `''`» | Соответствует `:340-342`, `:352`, `:355`, `:358` и `writeSessionJson()` `:410-419`; probe §5 подтверждает сохранение артефактов и стабильность перезаписи |
| `parseRoundFiles()` (`:315-322`) | «`''` ≡ „нет артефакта“/„нет сообщения“; нестроки вне контракта форм отбрасываются как отсутствие ключа; перезапись не восстанавливает; `system`/`user`/`role` приводятся к `string`» | Соответствует; перекрёстная ссылка на `resumeSession()` замыкает пару, как в PR #533 |
| Докблок теста (`ChainSessionWriterStringFieldGateTest.php:13-38`) | контракт, перечень мутаций, неприкосновенность `''` | Мутации M1/M2/M3 подтверждены дословно (§4); утверждение о `''` верно (probe §5) |

Формулировка «не-строка (включая null) эквивалентна отсутствию ключа — fallback `''`» точна: для обязательных полей ключ в форме всегда присутствует со значением `''`; «эквивалентность отсутствию» относится к входным данным. Двусмысленности не создаёт.

---

## 8. Конвенции: слои, типизация, стиль, подавления, безопасность

* **Слои** — правка целиком в Infrastructure (`Infrastructure/Service/ChainSessionWriter.php`); добавлена защитная типизация разбора файла, не бизнес-логика; Domain/Application не затронуты, deptrac — 0 нарушений. Требования [`infrastructure.md`](../../../conventions/layers/infrastructure.md) соблюдены.
* **Типизация** — после гейтов `$roundFile['system'|'user'|'role'|'response'|'error']` гарантированно `string`; объявленная форма `getRoundFiles()` и PHPDoc `parseRoundFiles()` не менялись (Won't Have) и теперь соответствуют фактическим типам строже, чем до правки; `declare(strict_types=1)` на месте, новых `mixed`-утечек в контракт нет.
* **Согласованность с потребителями** — `ChainSessionReader::getResponseFilePaths()` (`:35-38`) склеивает `$data['response']` в путь (до правки нестрока молча попадала в путь), `DynamicLoopExecution::restoreFromRoundFiles()` (`:251-253`) уже сам делает `is_string` для `role`. Правка выравнивает продюсера формы с потребителями — регрессий не создаёт, дублирующая защита не конфликтует.
* **Стиль** — phpcs exit 0; условия построены по образцу соседних гейтов; форма записи раунда не тронута, сторож `ChainSessionRoundShapeGuardTest` зелёный.
* **Подавления статанализа** — новых нет (grep по диффу и по тесту пуст), baseline/конфиги не менялись; требование [`phpmd-suppressions-guidelines.md`](../../../conventions/ops/phpmd-suppressions-guidelines.md) выполнено.
* **Безопасность** — внешнего ввода нет, секретов в коде/логах нет; разбор повреждённого/стороннего `session.json` стал типобезопаснее (нестрока больше не протекает в путь артефакта). Уязвимостей не найдено.
* **Документация** — `session.json` и форма раунда не описаны в `docs/guide`/`docs/conventions` (grep: упоминания только в отчётах и ретро), поэтому Markdown-доки не требуют обновления; док-гарды PHPDoc — единственная точка контракта.

---

## 9. Границы диффа

* Отслеживаемые изменения: 1 файл `+24 / −15` (из 24 добавленных строк 16 — докблоки) + 1 новый тестовый файл (240 строк). Плюс стартовый коммит задачи `848becdc` (только front matter).
* Нет правок в `psalm.xml`, `phpstan.neon.dist`, `phpcs.xml.dist`, `depfile.yaml`, Domain-интерфейсах, `ChainSessionLogger`, `ChainSessionReader`, `writeSessionJson()`, сторож- и roundtrip-тестах, `.make-check.json`.
* Нет стекового PR: ветка от актуального `main` `4d0b1e24`, 0 behind / 1 ahead.
* Допущение: маркер `.make-check.json` и актуализация файла задачи выполняются при финализации (CR-2, CR-3); предмет этого ревью — код и тесты.

---

## 10. Запросы на изменения

### 🟡 CR-1. Тест не чувствителен к гейту `role` (нестрока `null` не дискриминирует реализацию)

**Файл/строка:** [`tests/Unit/Infrastructure/Service/Chain/ChainSessionWriterStringFieldGateTest.php:147`](../../../../tests/Unit/Infrastructure/Service/Chain/ChainSessionWriterStringFieldGateTest.php) — `$damaged['rounds'][0]['role'] = null;` (и комментарий `:141` «role (null)»).

**Суть:** при `role = null` старая семантика `$rd['role'] ?? ''` даёт тот же результат `''`, что и новый гейт `is_string($role) ? $role : ''`. Проверено мутацией M4: возврат **только** строки `:342` к `?? ''` оставляет `nonStringSystemUserAndRoleFallBackToEmptyString()` зелёным. Инвариант «`role` гарантированно `string`» сейчас держится на коде, но не на тесте: будущая правка, снимающая `is_string` только у `role`, не будет поймана — `role: 42` снова протечёт в форму как `int`.

**Запрос:** заменить значение на нестроку, отличную от `null` (`role: 42`), и поправить комментарий `:141` («role (int)»). После правки мутация M4 обязана падать — проверить тем же способом. Отдельный кейс на `null` можно не добавлять: поведение `null` одинаково в обеих реализациях и зафиксировано probe (§5).

### 🟡 CR-2. Файл задачи не актуализирован результатами (процедурный, до PR)

**Файл/строки:** [`todo/TASK-techdebt-round-file-fields-string-gate.todo.md:69-71`](../../../../todo/done/TASK-techdebt-round-file-fields-string-gate.todo.md) (MoSCoW), `:82-85` (DoD), `:90-94` (§6 — «фактический: не прогонялось (Правило A)»), `:110+` (История изменений).

**Суть:** §6 содержит маркер «не прогонялось (Правило A)», относящийся к моменту публикации постановки, а не к реализации; отметок `[x]` в §3/§5 и записи о реализации в Истории изменений нет. Тот же дефект ловился ревью PR #526 и ретро PR #530 («запись причин по памяти»).

**Запрос:** заполнить §6 фактическими выводами из §3 этого отчёта (`psalm — No errors found!`, `phpstan — [OK] No errors`, `phpunit — 1800 тестов / 5511 утверждений / 2 предсуществующих пропуска`, `Chain/ — OK (170 tests, 640 assertions)`, новый файл — `OK (3 tests, 27 assertions)`, `todo-md validate — 0 errors`), результат мутаций M1–M3 (+ M4 после CR-1), поставить `[x]` в §3/§5, **дописать** строки в Историю изменений, не переписывая существующие формулировки (ретро PR #530, CR-1), затем `status: done` и перенос в `todo/done/` со ссылками в зависимых задачах.

### 🟡 CR-3. Порядок финализации маркера `.make-check.json` (процедурный, до PR)

**Файл:** [`.make-check.json`](../../../../.make-check.json) (сейчас без изменений), правило — [`bin/local-check-proof:28-38`](../../../../bin/local-check-proof).

**Суть:** `bin/local-check-proof` требует, чтобы маркер ссылался на последний **кодовый** коммит (`HEAD^` финального коммита). Ретро PR #530 зафиксировало этот структурный конфликт как повтор (реестр: «Done-коммит после маркерного ломает CI `local-check-proof`», счётчик 2, порог 3) — повтор в этой задаче доведёт счётчик до порога.

**Запрос:** строго в порядке: (1) закоммитить код + тест + отчёт; (2) `make check` на этом коммите; (3) маркер `.make-check.json` — последним коммитом кодовой части; (4) done-перенос задачи — до шага (2) либо с повторным `make check` и повторным маркером, чтобы `HEAD^` указывал на проверенный кодовый коммит.

---

## 11. Наблюдения (без запроса на изменение)

* **OBS-1.** Два идиома проверки в одном методе: новые поля читаются в локальные переменные (`:336-338`) с `is_string(...) ? ... : ''`, а соседние `model`/`provider`/`thinking` (`:346-348`) используют inline `isset(...) && is_string(...) ? ... : null`. Поведение идентично (`?? null` эквивалентен `isset`), но чтение метода стало неоднородным. Унификация (inline-форма или приватный хелпер `stringOrEmpty()`) — по желанию исполнителя, замечанием не считаю.
* **OBS-2.** Имена локальных переменных `$systemPromptFile`/`$userPromptFile`/`$role` подразумевают `string`, но фактически хранят `mixed` до проверки; в доменном потребителе принят суффикс `Raw` (`DynamicLoopExecution::restoreFromRoundFiles():251` — `$roleRaw`). Рассмотреть `$systemPromptFileRaw`/`$userPromptFileRaw`/`$roleRaw` при следующей правке метода.
* **OBS-3.** Psalm info-issues: 167 → 168 (+1). Источник: три новых `MixedAssignment` на `:336-338` вместо двух прежних на присваиваниях `$roundFile['response'|'error']` (после гейтов эти присваивания стали типизированными). Уровень — info, ошибок нет, подавлений не добавлено, сборка зелёная. Отдельного действия не требую.
* **OBS-4.** Контракт `'' ≡ «нет артефакта»` для `response_file`/`error_file` тестами не закреплён (мутация M5 не ловится); поведение диффом **не менялось**, пробел предсуществующий (у `error_message` парный контракт закрыт `emptyErrorMessageOnResumeIsEquivalentToMissingKey()`). Кандидат в отдельную задачу техдолга — по образцу CR-4 этой ветки.
* **OBS-5.** `invocation` (`:361-362`) при разборе сохраняет пустую строку в форме (в отличие от остальных опциональных строковых полей). Поведение предсуществующее и явно вне scope (Won't Have «не менять нормализацию `''`»); фиксирую как факт, находкой не считаю.
* **OBS-6.** `psalm` (projectFiles = `src`) и `phpstan` (paths = `src/`, `apps/console/src/`) не анализируют `tests/` — новый тест вне статического анализа типов. Общепроектная настройка, диффом не менялась.
* **OBS-7.** Раскладка `tests/Unit/Infrastructure/Service/Chain/` не зеркалит `src/Module/DynamicLoop/Infrastructure/Service/` (конвенция тестирования: «`tests/Unit/` повторяет структуру `src/`»). Дрейф общепроектный, путь задан постановкой; перенос — только отдельной задачей (правило «массовое перемещение файлов — отдельный PR»).
* **OBS-8.** Nit именования: `nonStringSystemUserAndRoleFallBackToEmptyString` — «FallBack» вместо «Fallback» (парные тесты файла используют camelCase без такого словообразования). Косметика.

---

## 12. Процедурный чек-лист финализации (для тимлида)

1. CR-1 — правка теста (`role: 42`) + повторная мутация M4 (обязана падать) и прогон `ChainSessionWriterStringFieldGateTest`.
2. CR-2 — актуализация файла задачи: §6 фактами, `[x]` в §3/§5, дописать Историю изменений, `status: done`, перенос в `todo/done/`, ссылки в зависимых задачах.
3. Кодовый коммит (`fix(dynamic-loop): …`) — код + тест + этот отчёт; в коммит-сообщении отразить, что закрыт CR-4 предыдущего ревью.
4. CR-3 — `make check` на кодовом коммите → маркер `.make-check.json` последним коммитом кодовой части; при появлении коммитов после маркера — повтор.
5. PR от `prikotov-agent[bot]` по безопасному HTTPS-рецепту, метка AI-агента; merge — только после явного подтверждения владельца.

---

## Приложение: доказательства

* **Полный диф:** `git diff --stat` → `src/Module/DynamicLoop/Infrastructure/Service/ChainSessionWriter.php | 39 ++++++++-------` (24 insertions, 15 deletions); `git status --porcelain -uall` → `M src/…/ChainSessionWriter.php`, `?? tests/Unit/Infrastructure/Service/Chain/ChainSessionWriterStringFieldGateTest.php`.
* **Целостность:** `sha256sum src/…/ChainSessionWriter.php` = `3f9b9941cb62ba8e8d74d93579c3652d92ffdc3334c2b60b6bda63f32308d3a2` (до и после мутаций); `git diff | sha256sum` = `e9f309e49cbac6d26ab06ad9db7ad11361ea19d81946af8ffe05092b39a7858c` (до и после).
* **Мутационный стенд (временные файлы в `/tmp`, после ревью удалены):** резервная копия `ChainSessionWriter.php` + скрипт точечных замен по строкам `:336-342`, `:352`, `:355`; 8 мутаций M1–M8 из §4; возврат копии с контролем `sha256` после каждой. Временный `git worktree` на `848becdc` использован только для снятия базового числа info-issue Psalm (167) и удалён (`git worktree list` — одна запись).
* **Поведенческий probe (временный скрипт в `/tmp`, удалён после ревью):** 10 кейсов §5 на временных каталогах сессий; файлы репозитория не менялись, каталоги удалены.
* **Ссылки на правила:** [функциональное ревью](../../../guide/review-functional.md), [слой Infrastructure](../../../conventions/layers/infrastructure.md), [тестирование](../../../conventions/testing/index.md), [подавления PHPMD](../../../conventions/ops/phpmd-suppressions-guidelines.md), [`bin/local-check-proof`](../../../../bin/local-check-proof), [ретро PR #530](../../team-retro/2026-11-29_09-25-writer-session-reset-pr530.md), [ревью сестринской ветки](./2026-11-29_11-06_round-error-message-string-gate-review.md).
---

## Верификационное ревью (после доработки)

**Дата:** 2026-11-29 12:12
**Роль:** Ревьювер бэка Пуаро
**Объект:** ветка `task/round-file-fields-string-gate`, HEAD `848becdc` + рабочее дерево (`git status --porcelain -uall`: `M` Writer, `??` тест, `??` два отчёта). После полного ревью (11:55) изменён **только** тестовый файл (240 → 276 строк); производственный код не менялся.
**Основание:** верификация устранения CR-1 (этот отчёт) и QA-1 (QA-отчёт Хауса [`2026-11-29_12-07_round-file-fields-string-gate-qa-review.md`](../../qa-backend/2026-11-29_12-07_round-file-fields-string-gate-qa-review.md)); контроль неизменности дифа `ChainSessionWriter.php`; быстрый прогон `Chain/`. Новый файл отчёта не создаётся.

### В-1. Контроль неизменности объекта ревью

| Контроль | Полное ревью 11:55 / QA 12:07 | Факт 12:12 | Итог |
| :--- | :--- | :--- | :--- |
| `sha256 ChainSessionWriter.php` | `3f9b9941cb62…08d3a2` | `3f9b9941cb62ba8e8d74d93579c3652d92ffdc3334c2b60b6bda63f32308d3a2` | ✅ совпал |
| `sha256 git diff` (tracked) | `e9f309e49cba…7858c` | `e9f309e49cbac6d26ab06ad9db7ad11361ea19d81946af8ffe05092b39a7858c` | ✅ совпал |
| `git diff --stat` | 1 файл, `+24 / −15` | 1 файл, `+24 / −15` | ✅ без изменений |
| `git status --porcelain -uall` | Writer, тест (+ отчёты) | Writer, тест, 2 отчёта | ✅ новых файлов нет |

Доработка не затронула гейты `response_file` (`:352`), `error_file` (`:355`), типизацию `system`/`user`/`role` (`:336-342`) и док-гарды — они байт-в-байт те же, что в §2–§3. Хеш Writer после каждой мутации возвращался к контрольному (сверено 4 раза).

### В-2. CR-1 (тест не чувствителен к гейту `role`)

| Пункт запроса | Факт | Результат |
| :--- | :--- | :--- |
| `role: null` → `role: 42` | [`ChainSessionWriterStringFieldGateTest.php:154`](../../../../tests/Unit/Infrastructure/Service/Chain/ChainSessionWriterStringFieldGateTest.php) — `$damaged['rounds'][0]['role'] = 42;` | ✅ |
| Комментарий «role (int)» | `:145` — «…user_prompt_file (bool) и role (int) — нестроки разных типов», `:146-148` — почему `42` дискриминирующее (ссылка на CR-1 полного ревью) | ✅ |
| Мутация «вернуть только `role` к `?? ''`» роняет тест | `'role' => $role ?? '',` → `FAILURES! Tests: 171, Assertions: 642, Failures: 1`; `nonStringSystemUserAndRoleFallBackToEmptyString` — «Failed asserting that 42 is identical to ''» (`:164`) | ✅ **устранено** |

Групповая мутация M3 («вся группа → `?? ''`») на обновлённом файле перепроверена — падает на том же тесте.

### В-3. QA-1 (контракт `'' ≡ «нет артефакта»` для `response_file`/`error_file`)

| Пункт запроса | Факт | Результат |
| :--- | :--- | :--- |
| 4-й тест на `''`-контракт | `emptyStringFileFieldsOnResumeAreEquivalentToMissingKey()` (`:182-208`): `response_file = ''` (`:189`), `error_file = ''` (`:190`); после resume — `assertArrayNotHasKey('response'|'error')` (`:198-199`); после `updateSessionState(1)` — `assertArrayNotHasKey('response_file'|'error_file')` (`:206-207`) | ✅ |
| Мутационная привязка в докблоке | `:40-41` — «снять `!== ''` у response_file или error_file → `emptyStringFileFieldsOnResumeAreEquivalentToMissingKey()`» | ✅ |
| Мутация «снять `!== ''` у `response_file`» (`:352`) | падает `emptyStringFileFieldsOnResumeAreEquivalentToMissingKey` — «Failed asserting that an array does not have the key 'response'» (`:198`); `Tests: 171, Assertions: 643, Failures: 1` | ✅ **устранено** |
| Мутация «снять `!== ''` у `error_file`» (`:355`) | падает тот же тест — «…does not have the key 'error'» (`:199`); `Tests: 171, Assertions: 644, Failures: 1` | ✅ **устранено** |
| Неточность докблока OBS-QA-3 (PR #530 закреплял `''` только для `error_message`) | исправлено: `:28-30` — «для error_message закреплён PR #530, для response/error закреплён `emptyStringFileFieldsOnResumeAreEquivalentToMissingKey()`» | ✅ |
| Прочие докб-привязки остались правдивыми | перепроверено: M1 → `nonStringResponseFileOnResumeBehavesAsMissingKey`, M2 → `nonStringErrorFileOnResumeBehavesAsMissingKey`, M3 → `nonStringSystemUserAndRoleFallBackToEmptyString` (по 1 падению, ровно заявленный тест, соседние не задеты) | ✅ |

### В-4. Прогоны (2026-11-29 12:08–12:12, текущее рабочее дерево)

| Команда | Результат |
| :--- | :--- |
| `vendor/bin/phpunit tests/Unit/Infrastructure/Service/Chain/` | `OK (171 tests, 649 assertions)` — к полному ревью `+1` тест / `+9` утверждений, ровно новый 4-й тест; утверждения тестов 1–3 не изменились (`36 − 9 = 27`, как в §3) |
| `vendor/bin/phpunit tests/Unit/Infrastructure/Service/Chain/ChainSessionWriterStringFieldGateTest.php` | `OK (4 tests, 36 assertions)` |
| `vendor/bin/phpcs --standard=phpcs.xml.dist` по тестовому файлу | exit 0, замечаний нет |
| grep подавлений (`@psalm-suppress`, `@phpstan-ignore`, `@SuppressWarnings`) по тестовому файлу | пусто |

Полный `phpunit`/`psalm`/`phpstan` в этом проходе не запускались осознанно: производственный диф не изменился (контрольные хеши совпали), добавлен только unit-тест вне области статического анализа (§11 OBS-6); результаты полного прогона на идентичном коде — в §3.

### В-5. Остаток

Замечаний к доработке по CR-1 и QA-1 нет — **оба устранены**. Вне scope верификации остаются процедурные пункты к финализации:

* **CR-2** — файл задачи [§6](../../../../todo/done/TASK-techdebt-round-file-fields-string-gate.todo.md) по-прежнему «фактический: не прогонялось (Правило A)», `status: in_progress`; факты для актуализации — §3 полного ревью + §В-4 этого раздела.
* **CR-3** — порядок: кодовый коммит → `make check` → маркер `.make-check.json` последним коммитом кодовой части.

Наблюдения §11 (OBS-1…OBS-8) и §8 QA-отчёта остаются в силе как необязательные; блокирующими не были и не стали.

### В-6. Вердикт

**ОДОБРЕНО.** CR-1 и QA-1 устранены и подтверждены независимым мутационным перепрогоном (5 мутаций: M4, M5a, M5b + регрессионные M1/M2/M3), производственный код не менялся (контрольные хеши совпали), `Chain/` зелёный (`171` тест / `649` утверждений), phpcs чист, подавлений нет. Блокирующих замечаний нет: ветка готова к кодовому коммиту, далее — финализация по CR-2/CR-3.
