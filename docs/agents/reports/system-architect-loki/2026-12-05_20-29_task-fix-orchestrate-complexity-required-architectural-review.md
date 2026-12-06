# Архитектурное ревью изменений TASK-fix-orchestrate-complexity-required (незакоммиченная дельта ветки task/orchestrate-complexity-required)

**Роль:** Архитектор Локи
**Дата:** 2026-12-05
**Объект:** незакоммиченные изменения (`git diff`) в `OrchestrateCommand`, `RunCommand`, `TaskComplexityResolverService(+Interface)`, `OrchestrateChainCommand`, `DynamicLoopSessionStateVo`, тестах (`TaskComplexityResolverServiceTest` — новый, `OrchestrateCommandTest`, `RunCommandTest`, `AgentRunCommandProfileIntegrationTest`)
**Задача:** TASK-fix-orchestrate-complexity-required

---

## 0. Что проверялось и чем верифицировано

Источники: постановка (разделы 2–3, Must Have / Won't Have), матрица семантики ошибок, консультация Локи (D1–D5, Q1–Q6), проект Гэндальфа, Конвенции (`exception.md`, `console-command.md`, `service.md`), `depfile.yaml`, `watch-subagent.sh:224-236`.

Выполнено (кроме чтения кода):
- `vendor/bin/phpunit` по 4 затронутым тестовым файлам — `OK (83 tests, 248 assertions)`.
- `vendor/bin/psalm --no-cache` — exit 0, `No errors found!`.
- `make deptrac` — `Errors 0, Warnings 0`.
- Пробы приёмки на живом CLI: `agent:orchestrate "test" --dry-run` → **5** + текст матрицы; `--dry-run --complexity=C2` → **0**, строка `Complexity: C2`; `agent:run` без уровня → **1** + тот же текст; `--validate-config --chain=implement` без уровня → **0**; `--dry-run --task-id=TASK-fix-orchestrate-complexity-required` → **0**, `Complexity: C2`. Всё совпало с матрицей.

## 1. Проверка по пунктам задания на ревью

### 1.1. Границы слоёв — ✅ с одним замечанием-долгом (№1)

- Команды (`OrchestrateCommand`, `RunCommand`) зависят только от `TaskComplexityResolverServiceInterface` (constructor DI, `OrchestrateCommand.php:77`, `RunCommand.php:39`); исключения возбуждает сервис, команды лишь маппят в коды выхода (5 / 1). Application вызывается только через `commandBus`/`queryBus` с DTO (`OrchestrateChainCommand`, `RunAgentCommand`). Deptrac — 0 нарушений (проверено прогоном).
- **№1 (обязательное, follow-up, вне дельты):** `InvalidArgumentException` на границе — расхождение с `docs/conventions/core-patterns/exception.md`: «Не перехватываем базовые PHP-исключения (`\Throwable`, `\RuntimeException`, `\InvalidArgumentException`)», «выбрасываем реализацию, ловим интерфейс», категория клиента — `ValidationException`/`ValidationExceptionInterface`. Однако `docs/conventions/layers/presentation/console-command.md:169` в собственном примере бросает `\InvalidArgumentException` за валидацию опций — **конвенции внутренне противоречивы**. Дельта не вводит новый анти-паттерн: тип заморожен постановкой (Гэндальф, Q1) и существовал до правки. Альтернативы: (а) типизированная `ValidationException` (Interface) в модуле Console + перевод catch-ов на интерфейс; (б) согласовать `exception.md` с `console-command.md`. Решение — отдельной задачей/ADR; в этот PR не тащить.

### 1.2. Контракт — ✅

- Сигнатуры `resolve()/fromOption()/fromTaskFile()` не менялись; `DEFAULT_COMPLEXITY` удалён из интерфейса, сервиса и `OrchestrateCommand` (grep — висячих ссылок нет, `DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY` — легально, вне объёма). `null` — только на resume-границе (`OrchestrateCommand.php:291-295`: resume возвращает `null` до любого обращения к файлу задачи); тесты закрепляют: resume → `null`, resume + `--complexity=C4` → `4`, resume + `--task-id` → `null`, файл не ищется.
- `assert($complexity !== null)` (`OrchestrateCommand.php:208`) — **допустим и достаточен**: запрета в Конвенциях нет; прецеденты — 9 мест в кодовой базе (в т.ч. `DynamicExecutionStrategy.php:114`). При `zend.assertions=-1` assert компилируется в no-op, но (а) `null` недостижим по управлению — resume-ветка возвращает управление раньше dry-run, а при пустом `--resume` `resolveComplexity()` всегда возвращает `int`; (б) `renderDryRun(..., int $complexity)` — тип параметра остаётся жёстким стражом: нарушение даёт `TypeError`, который ловит общий `catch (\Throwable)` (`OrchestrateCommand.php:255-261`). Альтернатива (явная проверка с ошибкой) — избыточна. Комментарий над assert описывает инвариант честно.

### 1.3. Семантика ошибок — ✅ с двумя рекомендациями (№2, №3)

Матрица `{нет уровня, нет файла/неоднозначный/нечитаемый, файл без поля, невалидное поле} × {agent:orchestrate, agent:run}` реализована без расхождений: тексты дословно из матрицы (`TaskComplexityResolverService.php:30` REQUIRED_MESSAGE, `:99-102` Missing complexity…, `:96` Invalid complexity…, `:79/:88` — существующие тексты файловых ошибок), коды 5 (`OrchestrateExitCodeEnum::invalidConfig`) / 1 (`Command::FAILURE`); код 5 у `agent:run` не появился (Won't Have соблюдён). Исключения (`--validate-config` → 0, `--resume` → уровень из `session.json`) — в порядке, закреплены тестами. Проверено и чтением, и пробами CLI (раздел 0).

- **№2 (рекомендация): CRLF-регрессия от CR-1.** Замена `\s` → `[ \t]` (`TaskComplexityResolverService.php:91,95`) починила «переезд значения со следующей строки», но файл задачи с CRLF (`complexity: C2\r\n`) перестал сматчиваться: `\r` не входит в `[ \t]`, `$` в `/m` не сработает перед `\r` → пользователь получит `Missing complexity…` при валидном поле (до CR-1 `\s*` глотал `\r`). Альтернатива: `[ \t]*\r?$` в обоих шаблонах (или нормализация EOL перед разбором). Риск низкий (репозиторий LF), но файлы задач пишутся вручную и вне git.
- **№3 (рекомендация): тексты vs навык `run-subagent`.** Семантически согласованы (`watch-subagent.sh:224-236`: fail-fast до старта раннера, оба источника названы), но дословно разные и на разных языках: bash — «Ошибка: не задан уровень сложности…», PHP — `Complexity is required…`. Матрица требует именно английские тексты PHP — выполнено; унификация текстов вне объёма (bash-правки идут в `TASK-fix-watch-subagent-task-file-complexity-required`). Рекомендация: включить унификацию формулировок/языка ошибок в ту задачу — иначе два инструмента одного навыка говорят по-разному.

### 1.4. Скрытые запасные уровни — ✅ с одним напоминанием (№4)

- В затронутых файлах фолбэков нет (grep `DEFAULT_COMPLEXITY` вне DynamicLoop — пусто). PHPDoc `DynamicLoopSessionStateVo.php:15-28` и `OrchestrateChainCommand.php:28-42` описывают **реальное** поведение (CLI-дефолта нет; `null` — только resume; `session.json` без поля отклоняется `ChainSessionWriter::resumeSession()` — тест `ChainSessionWriterResumeComplexityTest`), ничего не обещают сверх кода; `@techdebt` ведёт на `TASK-refactor-orchestration-complexity-invariants`, сам `const` оставлен — верно.
- **№4 (рекомендация):** тест `tests/Unit/Application/UseCase/Command/RunAgent/RunAgentCommandHandlerTest.php:343` `complexityDefaultsToC3` остался — он фиксирует Application-дефолт `int $complexity = 3`, который честно вне объёма. Это мина для `TASK-refactor-orchestration-complexity-invariants`: при удалении дефолта его надо переписать тестом отказа. Упомянуть в той задаче.

### 1.5. Слепые зоны из консультации (D1–D5, Q3, Q6) и риски

- **№5 (обязательное, условие слияния, вне кода): атомарность поставки (D4/D5, Q6-5) сейчас не выполнена.** В дельте нет `CHANGELOG.md` с пометкой breaking change, синхронизации доков и навыков (это делает техписатель следующим шагом). Риск для проектов-потребителей и внешних обёрток: ручные вызовы `agent:orchestrate`/`agent:run` без уровня мгновенно ломаются без предупреждения. PR нельзя финализировать без доков+CHANGELOG в том же слиянии (или нужно явное решение владельца о разнесении с пересмотром P3 → P2).
- **№6 (обязательное): критерий покрытия ≥80% не подтверждён замером.** У исполнителя — observation №4 «замер покрытия вне объёма доработки»; у меня замер тоже не удался (PHPUnit 13.4.8 не видит доступный `pcov` как line-coverage драйвер). Фактически новые ветки покрыты хорошо (17+3 тестов сервиса, включая обе ошибки и CR-1-ветки), но числовой замер нужен: сделать в среде с рабочим coverage-драйвером (CI/xdebug) и приложить цифры к задаче.
- **Риски скриптов-обёрток проверены:** `bin/phar-smoke` только проверяет регистрацию команд (`list --raw`, `SMOKE_COMMANDS`) — `agent:run` не выполняется, не затронут; в `.github/workflows` и `Makefile` вызовов `agent:orchestrate`/`agent:run` нет (grep). Единственный внешний риск — №5.
- **Q3 («хвосты» C0/C4/C5):** границы C0/C5 в новом сервисном тесте покрыты (`resolveWithExplicitOptionBoundariesC0AndC5`, `fromOptionNormalizesBoundaries`); CLI-сценарии с отклонёнными ролями (`levsha`/`tony`/`puaro`) не добавлены — это Should Have постановки, остаётся открытым (не блокирует).
- **Мелочь (косметика, вне объёма):** `--task-id` объявлен `VALUE_REQUIRED` у `agent:orchestrate` и `VALUE_OPTIONAL` у `agent:run` — предсуществующая несогласованность (поведение одинаковое: пустое = не передано). И `fromTaskFile()` ищет `^complexity:` по всему тексту файла, а не только во frontmatter (предсуществующее): строка в теле документа читается как поле. Оба пункта — кандидаты в `TASK-refactor-orchestration-complexity-invariants` или отдельную мелочёвку.

## 2. Сводка замечаний

| № | Серьёзность | Где | Суть | Альтернатива |
| :-- | :-- | :-- | :-- | :-- |
| 5 | Обязательное (условие слияния) | вне кода: CHANGELOG, доки, навыки | Breaking change не сопровождён документацией в этой дельте (D4/D5 атомарность) | Добавить в тот же PR силами техписателя; либо явное решение о разнесении + пересмотр P3→P2 |
| 6 | Обязательное | тесты/CI | Покрытие ≥80% не подтверждено численно (ни исполнителем, ни ревью) | Замер в среде с рабочим coverage-драйвером, цифры — в задачу |
| 1 | Обязательное (follow-up) | `exception.md` vs `console-command.md:169` | `InvalidArgumentException` противоречит правилам `exception.md` (ловим интерфейсы), но согласуется с примером `console-command.md` — конвенции противоречивы | Задача/ADR: типизированная `ValidationExceptionInterface` либо согласование конвенций |
| 2 | Рекомендация | `TaskComplexityResolverService.php:91,95` | CR-1: CRLF-файл задачи → ложное `Missing complexity…` | `[ \t]*\r?$` в обоих шаблонах |
| 3 | Рекомендация | `watch-subagent.sh:224-236` | Тексты ошибок PHP/bash семантически согласованы, дословно разные (EN/RU) | Унификация в `TASK-fix-watch-subagent-task-file-complexity-required` |
| 4 | Рекомендация | `RunAgentCommandHandlerTest.php:343` | `complexityDefaultsToC3` — мина для `TASK-refactor-orchestration-complexity-invariants` | Упомянуть в задаче рефакторинга |
| 7 | Косметика | `RunCommand.php:58` / `TaskComplexityResolverService.php:60-65` | `--task-id`: `VALUE_OPTIONAL` vs `VALUE_REQUIRED`; парсинг `^complexity:` вне frontmatter | Привести в той же задаче рефакторинга |

## 3. Вердикт

**Код и тесты — одобряю.** Матрица семантики ошибок реализована без расхождений между командами, контракт сервиса не менялся, `null` остался только на resume-границе, скрытых фолбэков в затронутых файлах нет, PHPDoc описывают реальное поведение, `assert` допустим и достаточен. Пробы CLI и прогоны (PHPUnit по затронутым файлам, Psalm, Deptrac) — зелёные.

**Условия:** замечания №5 и №6 закрыть до запроса апрува (атомарная поставка доков+CHANGELOG; численный замер покрытия). №1 — завести follow-up-задачу на согласование `exception.md`/`console-command.md`. №2–№4, №7 — по усмотрению владельца (рекомендации, дельту не блокируют).

Незакрытые Should Have постановки (не блокируют): «хвосты» C0/C4/C5 в CLI-тестах отклонённых ролей; финальная consistency-проверка доков после техписателя (`make md-links`, validate-language, поиск по ключевым словам).
