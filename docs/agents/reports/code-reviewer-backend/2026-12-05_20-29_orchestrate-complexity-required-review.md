# Ревью бэкенда: обязательный уровень сложности в `agent:orchestrate` / `agent:run`

**Роль:** Ревьювер Бэка Пуаро
**Дата:** 2026-12-05
**Объект:** незакоммиченные изменения ветки `task/orchestrate-complexity-required` (10 файлов, +336/−179):
`apps/console/src/Module/Orchestrator/Command/OrchestrateCommand.php`,
`apps/console/src/Module/Orchestrator/Command/RunCommand.php`,
`apps/console/src/Module/Orchestrator/Service/TaskComplexityResolverService.php`,
`apps/console/src/Module/Orchestrator/Service/TaskComplexityResolverServiceInterface.php`,
`src/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommand.php`,
`src/Module/DynamicLoop/Domain/ValueObject/DynamicLoopSessionStateVo.php`,
`tests/Unit/Console/Module/Orchestrator/Command/OrchestrateCommandTest.php`,
`tests/Unit/Console/Module/Orchestrator/Command/RunCommandTest.php`,
`tests/Unit/Console/Module/Orchestrator/Service/TaskComplexityResolverServiceTest.php` (новый),
`tests/Integration/Console/AgentRunCommandProfileIntegrationTest.php`
**Задача:** TASK-fix-orchestrate-complexity-required

---

## 1. Вердикт

**Change Request.**

- Блокирующих замечаний — **нет**: молчаливого фолбэка `C3` на CLI-границе не осталось, уязвимостей не найдено, критерии приёмки раздела 5 выполнены на уровне кода и тестов.
- Обязательное замечание — **одно** (M-1): правка шаблонов в `fromTaskFile()` (CR-1 исполнителя) внесла регрессию разбора файлов задачи с CRLF — валидное поле `complexity: C2` теперь трактуется как отсутствующее.
- Рекомендаций — 9 (R-1 … R-9).

Апрув — после исправления M-1 (или оформленного отступления: запись в файле задачи с причиной и утверждением тимлида). Повторное ревью — короткий верификационный проход по M-1 и зелёным проверкам.

Матрица семантики ошибок (раздел 3 постановки) закрыта **полностью**: каждая строка имеет код, текст и тест; CLI-пробы на живом приложении подтверждают коды выхода и тексты. Документация и `CHANGELOG.md` в это ревью не входят (по указанию тимлида их оценивает отдельный этап).

---

## 2. Проверки (каждая команда запущена отдельно, без пайпов, маскирующих код возврата)

| Команда | Код возврата | Последняя строка вывода |
| :--- | :--- | :--- |
| `vendor/bin/phpunit` | **0** | `OK, but some tests were skipped! Tests: 1975, Assertions: 6239, Skipped: 2.` |
| `vendor/bin/psalm` | **0** | `Psalm was able to infer types for 98.9480% of the codebase` (итог: `No errors found!`, 173 pre-existing info-issues) |
| `vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress` | **0** | `Errors 0, Warnings 0, Allowed 1860, Uncovered 216, Violations 0` |
| `make phpcs` | **0** | `PHPCS: OK` |

Дополнительно (вне обязательного списка, для полноты картины):

- `make md-links` — код **2**, 5 битых ссылок в `docs/agents/reports/code-reviewer-backend/2026-12-05_13-23_ci-drop-phpunit-duplicate-review.md` — **предсуществующий** блокер `main` (чинится в PR #552), к этому diff отношения не имеет; новых битых ссылок не добавлено (замер до записи этого отчёта и после — тот же список).
- `vendor/bin/phpcs --standard=phpcs.xml.dist apps/console/src/Module/Orchestrator/ tests/Unit/Console/Module/Orchestrator/ tests/Integration/Console/AgentRunCommandProfileIntegrationTest.php` — код **1**, но все нарушения **предсуществующие** (неиспользуемые импорты в `OrchestrateCommandTest.php:13,24,27,30,32`, сортировка `use` и предупреждения в хелперах `:547,599-601`, `RunCommandTest.php:15`, `AgentRunCommandProfileIntegrationTest.php:36`). Новый файл `TaskComplexityResolverServiceTest.php` — чист. Причина отдельного прогона: цель `make phpcs` (`Makefile:63`) ограничена каталогом `src/`, `apps/console` и `tests/` в гейт не входят (известный техдолг `TASK-techdebt-phpcs-tests-coverage`).
- `make check` — не запускался по указанию тимлида (красный из-за внешних битых ссылок).

Тесты: 1975 против 1975 в самопроверке исполнителя — состав совпадает, регрессий от пересадки тестов нет.

---

## 3. Трассировка: матрица ошибок (раздел 3) → код → тест → CLI-проба

Правило: текст ошибки живёт **только** в сервисе (`TaskComplexityResolverService::REQUIRED_MESSAGE`, строки 30 и 99), команды лишь переводят `InvalidArgumentException` в свой код выхода — требование «единый источник правил» выполнено.

| Строка матрицы | Код | Код-точка | Тест | CLI-проба (факт) |
| :--- | :--- | :--- | :--- | :--- |
| Нет уровня, новый запуск `agent:orchestrate` | 5 | сервис `:43` → `OrchestrateCommand:169-172` | `executeWithoutComplexitySourceFailsWithInvalidConfig` (`OrchestrateCommandTest:690`), handler `expects(never)` | `--dry-run` без уровня → **5**, текст из матрицы ✔ |
| `--dry-run` без уровня, плана нет | 5 | `OrchestrateCommand:168` (резолв до `LoadChainQuery:198`) | `dryRunWithoutComplexityFailsWithInvalidConfigBeforePlan` (`:436`), `loadChainHandler expects(never)` + нет `DRY RUN` | ✔ |
| Нет уровня, `agent:run` | 1 | `RunCommand:88-92` | `complexityRequiredFailsWithoutSource` (`RunCommandTest:205`), `capturedRequest === null` | `agent:run --role=backend_developer_levsha --task=test` → **1** ✔ |
| `--task-id`, файла нет | 5 / 1 | сервис `:78-83` | `executeWithMissingTaskFileFailsWithInvalidConfig` (`:839`), `taskIdMissingFileFails` (`RunCommandTest:317`), сервис `fromTaskFileRejectsMissingTaskIdWithoutSubstitutingDefault` (`:152`) | ✔ |
| `--task-id`, файл неоднозначен | 5 | сервис `:78-83` | `executeWithAmbiguousTaskIdFailsWithInvalidConfig` (`:866`), сервис `fromTaskFileRejectsAmbiguousTaskId` (`:163`) | ✔ |
| `--task-id`, файл не читается | 5 | сервис `:85-89` | **нет** (обоснование принято, см. §5) | — |
| Файл без поля `complexity` | 5 / 1 | сервис `:99-102` | `executeWithTaskIdWithoutComplexityFieldFailsWithInvalidConfig` (`:782`), `taskIdWithoutComplexityFieldFails` (`RunCommandTest:286`) | проба с фикстурой → **5** и **1**, текст точный ✔ |
| Невалидное поле | 5 / 1 | сервис `:95-98` | `executeWithInvalidComplexityInTaskFileFailsWithInvalidConfig` (`:813`), сервис `fromTaskFileRejectsInvalidComplexityValue` (`:187`) | ✔ |
| `--resume` без уровня | из `session.json` | `OrchestrateCommand:291-293` (null) → `DynamicExecutionStrategy::resume()` (`$command->complexity ?? $state->getComplexity()`) | `resumeWithoutComplexityOptionsPassesNullToHandler` (`:958`), `resumeWithExplicitComplexityC4Passes4ToHandler` (`:980`), `resumeWithTaskIdIgnoresTaskIdAndPassesNullToHandler` (`:1003`) | `--resume=/tmp/no-such-session-dir --chain=brainstorm` → **1** `Session directory not found`, **не** `Complexity is required` ✔ |
| `--validate-config` без уровня | 0 | `OrchestrateCommand:115-119` (ранний выход до резолва и до лока) | `validateConfigAllChainsValid` (`:456`) и др. — выполняются **без** `--complexity` | `--validate-config --chain=implement` → **0** `Config is valid (1 chain: implement)` ✔ |
| `--dry-run --complexity=C2` | 0 + строка уровня | `OrchestrateCommand:382` (`Complexity: C%d`) | `dryRunShowsPlanAndReturnsSuccess` (`:392`), `dryRunShowsLevelResolvedFromTaskFile` (`:409`) | → **0**, `Complexity: C2`, «Запуск не будет выполнен» ✔ |
| `--dry-run --task-id=TASK-fix-orchestrate-complexity-required` | 0 + `C2` | `fromTaskFile()` | `executeWithTaskIdReadsComplexityFromTaskFile` (`:748`) подтверждает передачу `2` в Application | `Complexity: C2` ✔ |

Граничные уровни: `C0`/`C5` — `resolveWithExplicitOptionBoundariesC0AndC5` (`:41`), `fromOptionNormalizesBoundaries` (`:108`), на уровне команды `C5` → `5` (`:894`). `C0` на CLI не закреплён отдельным тестом команды — покрыт на уровне сервиса (см. R-4).

Тестов, закрепляющих подстановку `C3`, не осталось: grep по трём тестовым файлам и сервисному тесту даёт только явный `--complexity => 'C3'` (сохранение базового профиля роли в успешных сценариях, как требует план п. 8) и `fromOption('C3')` (разбор **явного** значения, а не дефолт) — легитимно.

---

## 4. Замечания

### Блокирующие

Нет.

### M-1. Обязательное. Регрессия разбора CRLF-файлов задачи в `fromTaskFile()`

**Где:** `apps/console/src/Module/Orchestrator/Service/TaskComplexityResolverService.php:91` и `:95`.

**Что:** при доработке CR-1 класс `\s` заменён на `[ \t]`, чтобы пустое поле не «переезжало» на закрывающий `---`. Побочный эффект: в PCRE с флагом `m` символ `$` матчится только перед `\n`, поэтому `\r` (CRLF) в конце строки теперь не поглощается ни одним `[ \t]*` — обе регулярки перестают матчить валидное поле в файле с CRLF.

**Эффект:** файл задачи с `complexity: C2` и CRLF-переводами строк даёт `Missing complexity in task "<id>": expected "complexity: C0-C5" or explicit --complexity.` и код 5. До правки (HEAD) тот же файл читался как `C2` (`\s*` поглощал `\r`). Ошибка громкая и не подставляет дефолт, то есть цель задачи не нарушена, но поведение валидного входа ухудшено: `.gitattributes`/`.editorconfig` в репозитории отсутствуют, CRLF-файл появляется от редактора на Windows или из «копипаста» — и пользователь получает ложное «поля нет».

**Воспроизведение:**

```bash
mkdir -p /tmp/crlf/todo && printf -- "---\r\ntype: feature\r\ncomplexity: C2\r\n---\r\n" > /tmp/crlf/todo/TASK-crlf.todo.md
bin/console agent:orchestrate "test" --dry-run --task-id=TASK-crlf --working-dir=/tmp/crlf   # факт: 5 + "Missing complexity…"
```

Проверка шаблонов на наборе входов (факт): LF → `C2`; CRLF → нет матча; CRLF + пробелы → нет матча; старый `\s`-вариант на CRLF → `C2`.

**Предлагаемое исправление (минимальное):** допустить необязательный `\r` перед концом строки, например `'/^complexity:[ \t]*(C[0-5])[ \t]*\r?$/mi'` и `'/^complexity:[ \t]*(\S+)[ \t]*\r?$/mi'`, либо нормализовать содержимое перед разбором (`str_replace("\r\n", "\n", $content)`). Плюс тест: фикстура с CRLF и `complexity: C2` → `2` (и CRLF-фикстура с пустым полем → `Missing complexity…`).

### Рекомендации

**R-1. `assert()` в производственном коде.** `apps/console/src/Module/Orchestrator/Command/OrchestrateCommand.php:208` — `assert($complexity !== null)` работает только при `zend.assertions=1`; в боевом профиле это no-op, и при нарушении инварианта пользователь получит `TypeError` из `sprintf()` вместо внятной диагностики. Инвариант действительно держится (resume-ветка возвращает управление раньше, `--resume=''` уходит в `resolve()`), а прецедент в коде есть (`DynamicExecutionStrategy:114`), поэтому не обязательное замечание. Чище: развернуть проверку в явную ветку `if ($complexity === null) { return invalidConfig; }` либо считать `$complexity` `int` через отдельную переменную после resume-развилки.

**R-2. Регистр значения: несимметрично `--complexity` и файл.** Пробы: `--dry-run --complexity=c2` → **5** `Invalid complexity "c2": expected C0-C5.`; файл с `complexity: c2` → **C2** (флаг `i` в шаблоне). Поведение предсуществующее (`fromOption()` не менялся), но при обязательном уровне расхождение становится заметным пользователю. Решение о каноничном регистре зафиксировать в документации (этап техписателя) либо выровнять в рамках `TASK-refactor-orchestration-complexity-invariants`.

**R-3. Оператор подавления `@` в новых тестах.** `tests/Unit/Console/Module/Orchestrator/Command/RunCommandTest.php:310-312` и `:338-339` — `@unlink()`/`@rmdir()` в `finally` новых тестов. По `docs/guide/review-functional.md` оператор `@` — подавление проверки, требующее комментария причины и техдолг-задачи. Прецедент есть в том же файле (существующий `taskIdReadsComplexityFromTaskFile:279-281`), поэтому рекомендация: заменить на явные проверки `is_file()`/`is_dir()` перед удалением либо оставить `@` с комментарием причины.

**R-4. Матрица для `agent:run` закреплена на уровне сервиса, не команды.** Строки «невалидное поле» и «неоднозначный/нечитаемый файл» для `agent:run` (код 1) не имеют командного теста — покрыты сервисными тестами и трансляцией кода (одинаковой для всех строк). Формально матрица требует 5/1 по обеим командам; один командный кейс на «невалидное поле» (код 1) закрыл бы строку целиком. То же касается `--complexity=C0` на уровне команды.

**R-5. Дублирование в `OrchestrateCommandTest`.** 16 одинаковых замыканий вида `$capturedCommand = null; …->willReturnCallback(function (OrchestrateChainCommand $cmd) use (&$capturedCommand) …)` и повторяющийся трёхстрочный стаб `createStaticChainDefinition()` + `loadChainHandler`. Новые три resume-теста воспроизводят тот же шаблон. Хелпер `captureOrchestrateCommand(): callable` и фикстура `createTaskFile()` (сейчас продублирована в трёх тестовых классах в трёх вариантах) сократили бы файл и снизили цену следующей правки.

**R-6. Unit-тест сервиса работает с реальной файловой системой.** `tests/Unit/Console/Module/Orchestrator/Service/TaskComplexityResolverServiceTest.php` создаёт временные каталоги; `docs/conventions/testing/index.md` определяет unit-тесты как изолированные от файловой системы. Прецедент в наборе есть (`OrchestrateCommandTest`), виртуальной ФС в зависимостях нет, поэтому рекомендация: зафиксировать выбор в PHPDoc теста (как сделано для «нечитаемого файла») либо перенести файловые кейсы в интеграционный тест.

**R-7. Тексты ошибок закреплены подстрокой.** `expectExceptionMessage()` и `assertStringContainsString()` не поймают суффикс, добавленный к тексту матрицы. Для двух зафиксированных в матрице текстов достаточно одного точного ассерта (`assertSame($expected, $e->getMessage())` в `resolveWithoutAnySourceThrows` и `fromTaskFileRejectsMissingComplexityFieldWithoutSubstitutingDefault`).

**R-8. Мелочи в тестах.**
`OrchestrateCommandTest:690` — стаб `loadChainHandler` создаётся, но не используется (поток падает до `LoadChainQuery`): либо `expects(never)`, либо убрать стаб и создание `$chain` (ср. с CR-1, где такой же избыточный стаб уже убран из dry-run теста).
Сервисный тест `:152` назван `fromTaskFileRejectsMissingTaskIdWithoutSubstitutingDefault`, хотя кейс — **отсутствующий файл** для валидного id; имя вводит в заблуждение.
Сервисный тест `:97` передаёт `'TASK-any'`, который никогда не читается (ошибка в `fromOption`): `null` был бы честнее.

**R-9. Документация контракта опций.** Описание `--task-id` (`OrchestrateCommand:104`, `RunCommand:58`) не говорит, что при `--resume` опция игнорируется (матрица: уровень — из `session.json`). PHPDoc `OrchestrateCommand::resolveComplexity()` (строки 269-274) перечисляет приоритет линейно (`explicit > session.json > файл`), хотя фактически файл при resume не читается; оговорка в скобках убрала бы двусмысленность.

---

## 5. Проверено и **не** является замечанием

- **Ветка «нечитаемый файл» без модульного теста — обоснование принимаю.** Ветка (`:85-89`) diff'ом не менялась, а любая симуляция (`file_get_contents` по каталогу или `chmod 000`) даёт PHP-warning; в `phpunit.xml.dist:7` включён `failOnWarning="true"`, то есть тест был бы красным по причине окружения, а не по поведению. Зафиксировано в разделе 4 плана (п. 6) и в самопроверке — оформленное отступление, а не отклонение.
- **`assert()` в `OrchestrateCommand`** — прецедент `DynamicExecutionStrategy:114`; см. R-1.
- **`complexity: c2` в файле читается как C2** — предсуществующее поведение шаблона (`i`-флаг не менялся), см. R-2.
- **Удаление `public const DEFAULT_COMPLEXITY` из `OrchestrateCommand` и из интерфейса сервиса** — выполнено; перекрёстных ссылок не осталось (`grep DEFAULT_COMPLEXITY`: только `DynamicLoopSessionStateVo` и его потребители — вне объёма задачи, помечены `@techdebt`).
- **`DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY` оставлен** — соответствует разделу 3 (Won't Have) и разделу 2 постановки; пометка `@techdebt 2026-12-05 …, TASK-refactor-orchestration-complexity-invariants` содержит дату, причину и ссылку на задачу — требования AGENTS.md и `docs/guide/review-functional.md` соблюдены.
- **PHPDoc `OrchestrateChainCommand:28-45` правдив:** `DynamicExecutionStrategy::resume()` действительно берёт `$command->complexity ?? $state->getComplexity()`, а `ChainSessionWriter::resumeSession()` (`:229-237`) отклоняет `session.json` без валидного `complexity` — утверждение «legacy-сессия = C3» удалено обоснованно.
- **`--task-id` без `--working-dir`** — база поиска = `getcwd()`; проверено пробой из корня репозитория: `Complexity: C2` по файлу этой задачи. Отдельного теста нет (зависит от cwd) — приемлемо.
- **Пустая строка в `--complexity`** (`--complexity=`) → **5** «Complexity is required…», покрыто `resolveWithEmptySourcesThrows` (`:86`) и `resolveWithEmptyOptionTreatedAsNotPassed` (`:48`) — соответствует трактовке `''` как «опция не передана».
- **Опасных изменений нет:** resume-модель не тронута (null на границе, уровень из сессии), `--validate-config` не требует уровня, секретов/ввода в логи нет, новых зависимостей и статического состояния нет, N+1 отсутствует.
- **Смена приоритета ошибок — осознанное следствие порядка валидации** (см. §6, OBS-1).

---

## 6. Наблюдения (без действий в этом PR)

- **OBS-1. Приоритет ошибок изменился.** `agent:orchestrate "test" --dry-run --chain=no_such_chain` без уровня теперь даёт **5** («Complexity is required») вместо **3** (`ChainNotFound`); с уровнем — по-прежнему **3**. Это соответствует конвенции console-command («валидацию формы входа выполняем до вызова Application») и матрицей не описано — стоит упомянуть в CHANGELOG/документации на соответствующем этапе.
- **OBS-2. Гейт `make phpcs` не покрывает `apps/console` и `tests`** (`Makefile:63` — только `src/`). Новые нарушения стиля этим diff не внесены (ручной прогон по затронутым каталогам — только предсуществующие), но защита остаётся неполной — известный техдолг `TASK-techdebt-phpcs-tests-coverage`.
- **OBS-3. `vendor/bin/psalm`** — 173 info-issue (предсуществующие), ошибок нет.
- **OBS-4. `vendor/bin/phpunit`** — 2 skip (`PharSmokeScriptTest` и др., средовые, к правкам не относятся).
- **OBS-5. Вне объёма кода:** в рабочем дереве также перемещён файл задачи (`todo/backlog/…` → `todo/…`) и появились неотслеживаемые отчёты других ролей — в ревью не оценивались.

---

## 7. Границы этого ревью

- Документация (`README*.md`, `docs/guide/*`, навыки), `CHANGELOG.md`, `make check` и `.make-check.json` — вне объёма по указанию тимлида; консистентность документации оценивается отдельным этапом.
- Инструментальный замер покрытия не выполнялся (нет в обязательном списке проверок); оценка полноты тестов — статическая: новый сервис покрыт 20 тестами, не покрыты только две ветки отказов файловой системы (`glob() === false`, `file_get_contents() === false`), вторая — с оформленным обоснованием.
- Behaviour-пробы выполнялись только на «сухих» путях (`--dry-run`, `--validate-config`, отказы валидации) — реальный запуск агентов не производился.

---

## 8. Верификационное ревью (2026-12-05, 20:47)

**Объект повторного прохода:** незакоммиченная доработка ветки `task/orchestrate-complexity-required` по замечаниям этого отчёта — M-1, R-3, R-4, R-6–R-9; оценка отклонений по R-1, R-2, R-5. Полное ревью не повторялось: проверялось только устранение замечаний и отсутствие новых дефектов в затронутых фрагментах.
**Новый файл отчёта:** не создавался (по указанию тимлида) — раздел дописан в этот отчёт.

### 8.1. Проверки (каждая команда — отдельно, без пайпов, маскирующих код возврата)

| Команда | Код возврата | Последняя строка вывода |
| :--- | :--- | :--- |
| `vendor/bin/phpunit` | **0** | `Tests: 1979, Assertions: 6249, Skipped: 2.` (итог: `OK, but some tests were skipped!`) |
| `vendor/bin/psalm` | **0** | `Psalm was able to infer types for 98.9480% of the codebase` (итог: `No errors found!`) |
| `vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress` | **0** | `Violations 0`, `Skipped violations 0`, `Uncovered 216`, `Allowed 1860`, `Warnings 0`, `Errors 0` |
| `make phpcs` | **0** | `PHPCS: OK` |

- Дельта к прогону §2: 1975 → **1979** тестов, 6239 → **6249** ассертов (+4 теста: 2 CRLF-теста сервиса, 2 командных теста `agent:run`; +10 ассертов) — соответствует заявленному в комментарии задачи (+4).
- Дополнительно (вне обязательного списка): `vendor/bin/phpcs --standard=phpcs.xml.dist apps/console/src/Module/Orchestrator/ tests/Unit/Console/Module/Orchestrator/ tests/Integration/Console/AgentRunCommandProfileIntegrationTest.php` — код **1**, но нарушения только **предсуществующие** (тот же список, что в §2: `OrchestrateCommandTest.php:13,24,27,30,32,547,599-601`, `RunCommandTest.php:15`, `AgentRunCommandProfileIntegrationTest.php:36`). Новый сервисный тест и новые фрагменты — чисты. Причина отдельного прогона — OBS-2 (гейт `make phpcs` покрывает только `src/`).
- `make check`, `.make-check.json`, `make md-links` — не запускались (внешний блокер `main`: 5 битых ссылок в чужом отчёте, PR #552), статус прежний.
- **Состояние рабочего дерева во время прохода:** кодовые и тестовые файлы не менялись с 20:36–20:38 — проверенная дельта идентична описанной в шапке (9 изменённых файлов, +418/−102, плюс неотслеживаемый сервисный тест). В 20:44–20:46 в дереве появились правки **этапа документации** (`CHANGELOG.md`, `README.md`/`README.en.md`/`README.zh.md`, `docs/guide/cli.md`, `roles.md`, `troubleshooting.md`, четыре `SKILL.md`/`README.md` навыков) — они **вне объёма** этого прохода и не оценивались; на прогоны Psalm/Deptrac/PHPCS они не влияют (Markdown не разбирается), PHPUnit выполнен до их появления на неизменной кодовой дельте.

### 8.2. M-1 (обязательное). Регрессия CRLF в `fromTaskFile()` — **устранено**

**Код:** `apps/console/src/Module/Orchestrator/Service/TaskComplexityResolverService.php:93,97` — в оба шаблона добавлен необязательный `\r` перед концом строки (`[ \t]*\r?$`); PHPDoc метода (строки 60–69) правдиво описывает поддержку CRLF и равную семантику пустого поля для LF/CRLF.

**Воспроизведение пробы из отчёта (факт, 2026-12-05):**

| Проба | Ожидание | Факт |
| :--- | :--- | :--- |
| CRLF-файл `todo/TASK-crlf.todo.md`, поле `complexity: C2` | код 0, `Complexity: C2` | **0**, `Complexity: C2`, «Запуск не будет выполнен» ✔ |
| CRLF-файл, поле `complexity:` (пустое) | код 5, `Missing complexity…` | **5**, `Missing complexity in task "TASK-crlf-empty": expected "complexity: C0-C5" or explicit --complexity.` ✔ |

**Расширенная матрица входов (шаблоны прогнаны напрямую + CLI):** CRLF + `complexity:   ` (пробелы) → `Missing`; CRLF + `complexity: C9` → `Invalid complexity "C9" in task …`; CRLF + `complexity:\tC2\t` → `C2`; LF-контроль `complexity: C4` → `C4` (регрессии LF нет); «переезд значения со следующей строки» не воспроизводится ни для LF, ни для CRLF; последняя строка без завершающего `\n` — читается. Файлы с одиночным CR (Mac Classic) по-прежнему не читаются — **предсуществующее** ограничение (с `^` в `/m` строка без `\n` не начинается заново), не регрессия от CR-1 и вне объёма задачи.

**Тесты:** `fromTaskFileReadsFieldInCrlfFile` (`TaskComplexityResolverServiceTest.php:253`), `fromTaskFileTreatsEmptyFieldInCrlfFileAsMissing` (`:263`); хелпер `createTaskFile(..., crlf: true)` эмулирует файл из Windows-редактора. Оба зелёные (отдельный прогон по именам: `OK (4 tests, 14 assertions)` вместе с LF-кейсами пустого поля и табуляции).

**Побочных эффектов правки нет:** `\r?` перед концом строки не даёт обхода якоря `^`, не расширяет допустимые значения (в валидном шаблоне по-прежнему `C0–C5`), не меняет семантику «пустое поле = отсутствующее».

### 8.3. Рекомендации R-3, R-4, R-6–R-9 — **устранены**

| № | Статус | Доказательство |
| :--- | :--- | :--- |
| R-3 (`@` в новых тестах) | **Устранено** | Новые тесты используют хелпер `removeTaskFixture()` (`RunCommandTest.php:566`) с явными `is_file()`/`is_dir()` перед удалением; вызовы — `:338, :364, :390`. `git diff -U0` по файлу не добавляет ни одного `@`-оператора (единственное совпадение — `@param` в PHPDoc хелпера). Остаточные `@unlink/@rmdir` (`:307-309`, тест `taskIdReadsComplexityFromTaskFile`) существуют в HEAD (`git show HEAD:…:269-271`) — вне дельты, как и указано исполнителем; этот `@` уже оценивался в R-3 как прецедент. |
| R-4 (командные тесты `agent:run`) | **Устранено** | `taskIdWithInvalidComplexityFieldFails` (`:343`): файл с `complexity: C9` → код **1**, текст `Invalid complexity "C9" in task "TASK-run-badfield".`, `capturedRequest === null` (раннер не запускается); `explicitComplexityC0PassesZeroToProfile` (`:238`): `--complexity=C0` → код 0 и `capturedComplexity === 0` (захват через стаб `loadRoleProfile`; профиль C0 отдаёт `low-model`-команду, поэтому ассерт не вырожденный). Оба зелёные (прогон по именам: `OK (3 tests, 8 assertions)`). Живая проба: `agent:run --task-id=TASK-crlf-bad` (поле `C9`) → код **1**, текст из матрицы ✔ |
| R-6 (PHPDoc сервисного теста) | **Устранено** | Классовый PHPDoc `TaskComplexityResolverServiceTest.php:20-25` фиксирует осознанный выбор: реальная ФС в `sys_get_temp_dir()`, виртуальной ФС в зависимостях нет, прецедент `OrchestrateCommandTest`, очистка в `tearDown()`. |
| R-7 (точные ассерты) | **Устранено** | `resolveWithoutAnySourceThrows` (`:81`) и `fromTaskFileRejectsMissingComplexityFieldWithoutSubstitutingDefault` (`:188`) сравнивают полный текст через `assertSame($expected, $e->getMessage())` — суффикс теперь роняет тест. |
| R-8 (три мелочи) | **Устранено** | (а) `OrchestrateCommandTest::executeWithoutComplexitySourceFailsWithInvalidConfig` (`:690`) — стаб `loadChainHandler` и создание цепочки убраны, осталось `orchestrateHandler->expects(self::never())`; (б) тест переименован в `fromTaskFileRejectsMissingTaskFile` (`:163`); (в) `resolveWithInvalidOptionThrows` (`:107`) передаёт `null` вместо `'TASK-any'` с комментарием. |
| R-9 (документация опций и PHPDoc resume) | **Устранено** (с правомерным частичным отклонением) | `OrchestrateCommand`: описание `--task-id` дополнено «при --resume игнорируется — уровень берётся из session.json» (`:103`); PHPDoc `resolveComplexity()` (`:269-281`) — «Файл задачи при resume не читается: --task-id игнорируется независимо от его наличия». Утверждение правдиво: `DynamicExecutionStrategy::resume()` берёт `$command->complexity ?? $state->getComplexity()`, а в `OrchestrateCommand` resume-ветка (`:175`) возвращает `null` до чтения файла. `RunCommand` не тронут — у команды **нет** ни опции `--resume`, ни resume-пути (проверено grep по `RunCommand.php`), матрица раздела 3 говорит «не применимо»: упоминание resume в описании вводило бы в заблуждение. Отклонение принимаю как закрытие R-9 для фактического контракта. |

### 8.4. Отклонённые рекомендации R-1, R-2, R-5 — оценка оснований

| № | Основание исполнителя | Оценка ревьювера |
| :--- | :--- | :--- |
| R-1 (`assert()` в `OrchestrateCommand:208`) | Одобрено Архитектором Локи (п. 1.2: «допустим и достаточен»): запрета в Конвенциях нет, есть прецеденты, инвариант держится, жёсткий страж — тип `int` параметра `renderDryRun()` | **Принимаю.** Проверил независимо: `resolveComplexity()` возвращает `null` только в ветке `resumeDir !== null && resumeDir !== ''` (`:295`), а resume-ветка `execute()` (`:175-201`) возвращает управление **раньше** dry-run — значит на пути `--dry-run` уровень либо `int`, либо исключение. Прецеденты `assert()` в производственном коде: 9 до этой правки (`DynamicExecutionStrategy.php:114`, `ChainExecutionDefinitionMapperService.php:53,71,80` и др.) — заявленное число подтверждено. Отклонение правомерно. |
| R-2 (регистр значения `complexity` в файле) | Вне объёма: поведение предсуществующее, `i`-флаг и `fromOption()` не менялись; каноничный регистр — этап техписателя; кандидат — `TASK-refactor-orchestration-complexity-invariants` | **Принимаю по коду** (проверено: `i`-флаг и `fromOption('/^C[0-5]$/')` в HEAD идентичны, дельта их не касается). Но фиксация решения пока **не сделана нигде**: ни в документации (этап впереди), ни в задаче `TASK-refactor-orchestration-complexity-invariants` (поиск по «регистр/case» — пусто). Неблокирующий остаток — см. §8.5. |
| R-5 (дробление тестовых хелперов) | Отдельная правка: дублирование замыканий/фикстур предсуществующее, рефакторинг в этом PR увеличил бы дифф без изменения поведения | **Принимаю.** Рекомендация гигиены тестов, не требование матрицы; новых нарушений дублирование не вносит. Отложить допустимо, но желательно зафиксировать в задаче тестовой гигиены (неблокирующий остаток). |

### 8.5. Остаток (не блокирует код-апрув)

1. **R-2, трассируемость:** решение о каноничном регистре значения в файле не зафиксировано ни в документации (этап техписателя), ни в `TASK-refactor-orchestration-complexity-invariants`. Достаточно одной строки в задачу рефакторинга либо явного требования в документации.
2. **R-5:** отложенный рефакторинг тестовых хелперов (`captureOrchestrateCommand()`, общий `createTaskFile()`) — кандидат в задачу тестовой гигиены; на код и поведение не влияет.
3. **Условия апрува из архитектурного ревью Локи (№5 — атомарная поставка документации/`CHANGELOG.md`; №6 — численный замер покрытия)** — вне объёма код-ревью. Правки этапа документации уже появились в рабочем дереве (см. §8.1), но их полнота и консистентность — предмет отдельного ревью; численный замер покрытия остаётся открытым до этапа перед запросом апрува PR.
4. **`make check` / `.make-check.json` / `make md-links`** — не запускались (внешний блокер на `main`, PR #552); статус не изменился.
5. **Замечание трассируемости (не код):** в комментарии исполнителя к доработке указано «17 тестов» сервисного теста — фактически `#[Test]` в файле 22 (17 + 3 CR-1 + 2 M-1). На выводы не влияет, но при следующей правке комментарий стоит актуализировать.

### 8.6. Вердикт верификации

**Апрув по коду.** M-1 (единственное обязательное замечание) устранено и подтверждено пробой из отчёта, расширенной матрицей входов и тестами; R-3, R-4, R-6–R-9 устранены, R-1, R-2, R-5 отклонены обоснованно. Новых дефектов в затронутых фрагментах не найдено, четыре обязательные проверки зелёные (1979 тестов, Psalm — без ошибок, Deptrac — 0 нарушений, PHPCS — OK).

Остаток (§8.5) — неблокирующие рекомендации и внешние условия апрува PR (документация/`CHANGELOG.md`, численный замер покрытия), не требующие доработки этого diff.