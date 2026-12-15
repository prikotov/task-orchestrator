# Ревью бэкенда: инвариант «уровень сложности задаётся явно» в модулях ChainExecution и DynamicLoop

**Роль:** Ревьювер Бэка Пуаро
**Дата:** 2026-12-15 (прогон ревью пересекает полночь; работа задачи — 2026-12-14)
**Объект:** ветка `task/orchestration-complexity-invariants`, незакоммиченные изменения рабочего дерева — 28 файлов (`git diff --stat`: +199/−128) плюс два новых файла:
`src/Module/ChainExecution/Application/Exception/MissingComplexityException.php`,
`tests/Unit/Common/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommandHandlerComplexityRequiredTest.php`.
Затронуты модули `ChainExecution` (Application / Domain / Integration) и `DynamicLoop` (Domain / Infrastructure / Integration), а также 13 существующих тестовых файлов и `.make-check.json`.
**Задача:** TASK-refactor-orchestration-complexity-invariants
**Проект решения:** отчёт Архитектора Гэндальфа `docs/agents/reports/system-architect-gandalf/2026-12-14_23-08_orchestration-complexity-invariants-design.md` (D1 — форма инварианта и тексты отказов, D2 — карта 15 точек, D4 — тесты).

---

## 1. Вердикт

**Change Request — одно замечание, механическое (M-1).**

> **Обновление от 2026-12-15 (после доработки):** M-1 и R-1 устранены, R-2…R-6 корректно оставлены без изменений. Итоговый вердикт — **✅ Апрув**; подробности в §11 «Верификационное ревью». Текст ниже сохранён как исторический вердикт полного прохода.

- **Блокирующих по существу — нет.** Все 15 точек карты D2 закрыты, форма инварианта D1 воспроизведена буквально (включая точные тексты отказов), внешнее поведение не изменилось (`apps/console` не тронут ни одним байтом), поведения resume не коснулись (`DynamicExecutionStrategy::resume()` — единственное законное `??`, строка 126), тесты не ослаблены, проверки зелёные: PHPUnit 2101/2101, Psalm 0 ошибок, Deptrac 0 нарушений, PHPStan 0, PHPMD 0, `make phpcs` OK.
- **M-1 (обязательно к исправлению до merge, повторное полное ревью не требуется):** диффом удалена **41 пустая строка**, разделявшая логические секции тестов (Act и Assert, блоки Arrange) во всех 10 тестовых файлах, где правились аргументы. Это нарушает [code-style.md:145](../../../../docs/conventions/principles/code-style.md) («одна пустая строка между логическими секциями внутри метода»), ломает читаемость AAA-структуры в тех самых тестах, которые правились, и добавляет дифф-шум вне объёма задачи. Правка — механическая (вернуть строки), логика тестов не меняется.
- **Рекомендаций — 6 (R-1 … R-6), плюс одно наблюдение (OBS-1).** Ни одна не блокирует.
- **Процессных условий до PR — 2 (P-1, P-2):** маркер `.make-check.json` сейчас указывает на документационный коммит и не пройдёт CI-проверку `local-check-proof`; файл задачи не отражает выполнение пунктов 2–4 плана и DoD.

Код ревьюер не менял (запрет постановки ревью соблюдён): в рабочем дереве появился только этот файл отчёта.

---

## 2. Метод и проверки

Статическое сопоставление диффа с постановкой и отчётом проектирования + точечные прогоны проверок и затронутых тестов. Каждая команда запускалась отдельно, код возврата — фактический.

| Команда | Код | Итог |
| :--- | :--- | :--- |
| `vendor/bin/phpunit --no-coverage` (весь набор, 3м48с) | **0** | `OK, but some tests were skipped! Tests: 2101, Assertions: 7277, Skipped: 2` |
| Точечно 9 затронутых unit-файлов (в т.ч. новый) | **0** | 98 тестов, 394 утверждения; новый файл — `OK (3 tests, 12 assertions)` |
| `vendor/bin/psalm --no-progress` | **0** | `No errors found!` (178 info-уровня — предсуществующие; `PropertyNotSetInConstructor` по `ChainSessionWriter` не возникает) |
| `vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress` | **0** | `Violations 0, Errors 0, Warnings 0`, `Allowed 1867` |
| `vendor/bin/phpstan analyse --no-progress` | **0** | `[OK] No errors` |
| `vendor/bin/phpmd analyze src --ruleset=phpmd.xml --baseline-file=phpmd.baseline.xml` | **0** | Нарушений нет |
| `make phpcs` (гейт по `src/`) | **0** | `PHPCS: OK` |
| `vendor/bin/phpcs` по всем изменённым файлам (включая `tests/`) | **1** | 18 ошибок в 8 тестовых файлах — **все предсуществующие**: пофайловые счётчики совпадают с версией HEAD (сверено `git show HEAD:<file> \| phpcs --stdin-path`). Новый тест-файл и все изменённые `src/`-файлы — чисто |
| `vendor/bin/coding-standard-verify` | **0** | `prikotov/coding-standard is wired and up to date` |
| `make md-links` | **0** | `All internal links valid` (545 файлов — с учётом этого отчёта) |
| `make validate-todo` | **0** | `Validated 18 file(s): 0 error(s), 64 warning(s)` (предупреждения предсуществующие) |
| `git diff --check` | **0** | Пробельных ошибок нет |

---

## 3. Трассировка: карта D2 → код → тест

### 3.1. Все 15 точек закрыты

| # | Точка D2 | Факт в рабочем дереве | Статус |
| :--- | :--- | :--- | :--- |
| 1 | `ChainExecution/Domain/Service/Chain/ChainConfigMapperInterface.php` | `mapStaticChain`/`mapConditionalChain` без default; PHPDoc «обязательная», упоминания «по умолчанию C3 / дефолт подставляет CLI-граница» удалены | ✅ |
| 2 | `ChainExecution/Domain/Service/ChainDefinition/ChainDefinitionProviderInterface.php` | `loadStaticChainConfig`/`loadConditionalChainConfig` без default; «По умолчанию — C3» заменено контрактом обязательного уровня | ✅ |
| 3 | `DynamicLoop/Domain/Service/ChainDefinition/ChainDefinitionProviderInterface.php` | `loadDynamicChainConfig(string, int)` без default; PHPDoc переписан | ✅ |
| 4 | `DynamicLoop/Domain/Service/DynamicLoopConfigMapperInterface.php` | `map(DynamicChainDefinitionVo, int)` без default | ✅ |
| 5 | `DynamicLoop/Domain/ValueObject/DynamicLoopSessionStateVo.php` | константа `DEFAULT_COMPLEXITY` и её PHPDoc/`@techdebt` удалены; `private int $complexity` (строка 25) без default | ✅ |
| 6 | `ChainExecution/Application/.../RunAgent/RunAgentCommand.php` | `public int $complexity` (строка 21) — обязательный, перенесён после `$task`; PHPDoc фиксирует обязательность и отсутствие дефолта | ✅ |
| 7 | `.../OrchestrateChain/OrchestrateChainCommandHandler.php` | guard `resumeDir === null && complexity === null` — **строки 43–47**, первое действие `__invoke()`, до `loadChainInfo()`; `@throws MissingComplexityException` в PHPDoc | ✅ |
| 8 | `ChainExecution/Application/Exception/MissingComplexityException.php` | новый файл: `final class … extends \InvalidArgumentException` (строка 14) в своём модуле и слое | ✅ |
| 9 | `StaticExecutionStrategyService.php` | `$command->complexity ?? throw new LogicException(...)` — строка 45, оправдывающий комментарий удалён | ✅ |
| 10 | `ConditionalExecutionStrategyService.php` | то же — строка 49 | ✅ |
| 11 | `OrchestrateChainCommand.php` (PHPDoc) | сигнатура `?int $complexity = null` не менялась (строка 46); PHPDoc переписан на связку «guard в handler» + «null только для resume» | ✅ |
| 12 | `ChainExecution/Integration/.../ChainExecutionDefinitionMapperService.php` | 4 сигнатуры (`loadStaticChainConfig`, `loadConditionalChainConfig`, `mapStaticChain`, `mapConditionalChain`) без default; `$complexity` прокидывается в `mapRoles()` | ✅ |
| 13 | `DynamicLoop/Integration/.../DynamicLoopDefinitionMapperService.php` | 2 сигнатуры без default | ✅ |
| 14 | `DynamicLoop/Integration/.../DynamicExecutionStrategy.php` | `execute()` — `?? throw new LogicException(...)` (строка 58); **resume не тронут**: `$command->complexity ?? $state->getComplexity()` (строка 126); неиспользуемый import VO удалён | ✅ |
| 15 | `DynamicLoop/Infrastructure/Service/ChainSessionWriter.php` | `private ?int $complexity = null` (строка 37) + guard в `writeSessionJson()` (строки 396–398), текст — как у `assertActiveSession()` | ✅ |

Точка 14 — resume-источник сохранён без изменений, как требует Must Have раздела 3 постановки.

### 3.2. Тексты отказов — совпадают с D1.1 дословно

| Механизм | Текст | Где |
| :--- | :--- | :--- |
| Guard Application | `Complexity is required for a new chain start: expected integer 0-5 (C0-C5); null is allowed only for resume.` | `OrchestrateChainCommandHandler.php:44-46` |
| Guard стратегий (×3) | `Complexity is not set for a new chain start; OrchestrateChainCommandHandler must reject it before execution.` | `StaticExecutionStrategyService.php:45`, `ConditionalExecutionStrategyService.php:49`, `DynamicExecutionStrategy.php:58` |
| Guard writer | `No active session. Call startSession() first.` | `ChainSessionWriter.php:397` |

Все три текста закреплены тестами (см. §6), то есть контракт сообщений не «повис в воздухе».

### 3.3. Границы задачи соблюдены

- **CLI не тронут:** `git diff --stat -- apps/` пуст. При этом проверено, что CLI действительно не нуждается в правках: `OrchestrateCommand:168` резолвит уровень до вызова Application и передаёт его именованным аргументом в обеих ветках (`:188` resume, `:230` новый запуск), `RunCommand:88` — то же для `agent:run`. Ни один CLI-путь не может передать `null` для нового запуска, поэтому новый guard недостижим снаружи → коды выхода и тексты успешных сценариев не меняются.
- **Won't Have не нарушены:** `watch-subagent.sh` не тронут, `session.json` и миграция старых сессий не менялись, правило лестницы `RoleConfigVo::resolveCommandByComplexity()` не тронуто, массовых перемещений/переименований нет.
- **Лишнего в диффе нет**, кроме M-1 (удалённые пустые строки) и `.make-check.json` (маркер прогона — обязателен по процессу, см. P-1).
- **Инвентарь D4.3 выполнен полностью:** 13 существующих тестовых файлов из таблицы + новый; фактических файлов в диффе — ровно 14 по списку D4.3.

### 3.4. Отсутствие запасных значений (проверка по DoD)

`grep -rnE "complexity = 3|complexity \?\? 3|\?\? DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY|complexity: 3" src/` → **совпадений нет** (код возврата 1).
`grep -rn "DEFAULT_COMPLEXITY" src/ tests/ apps/` → **совпадений нет**; висячих ссылок на удалённую константу не осталось (единственное упоминание в репозитории — исторические отчёты `docs/agents/reports/**`, они не являются контрактом кода).
`grep -rniE "по умолчанию.{0,15}C3|дефолт.{0,15}(C3|сложност)" src/` → **пусто**; в изменённых `src/`-файлах остались только `DEFAULT_*_TIMEOUT`/`DEFAULT_DYNAMIC_MAX_TIME`, к сложности не относящиеся.

---

## 4. Замечание

### M-1 (обязательное, механическое). Удалены пустые строки между логическими секциями тестов

**Где:** 41 пустая строка к восстановлению в 10 тестовых файлах (счёт — `git diff -U0 -- tests/`, сверен скриптом по хункам); ещё одна удалена законно — внутри намеренно заменённого `complexityDefaultsToC3`:

| Файл | Удалено | К восстановлению | Где именно |
| :--- | ---: | ---: | :--- |
| `tests/Unit/Application/Service/Chain/DynamicExecutionStrategyTest.php` | 9 | 9 | внутри Arrange, после `DynamicLoopSessionStateVo` |
| `tests/Unit/Application/UseCase/Command/RunAgent/RunAgentCommandHandlerTest.php` | 8 | 7 | между вызовом и `self::assert*` (восьмая — в заменённом тесте, восстанавливать не нужно) |
| `tests/Integration/Application/UseCase/Command/OrchestrateChain/ConditionalChainIntegrationTest.php` | 5 | 5 | строки 156, 202, 237, 277, 308 — перед `// Assert` |
| `tests/Unit/Application/Service/Chain/StaticExecutionStrategyTest.php` | 4 | 4 | строки 126, 163, 199 — перед `// Assert`; ещё одна — перед `self::assertInstanceOf` |
| `tests/Integration/Application/UseCase/Command/OrchestrateChain/StaticChainIntegrationTest.php` | 4 | 4 | строки 125, 174, 218, 262 — перед `// Assert` |
| `tests/Integration/Application/UseCase/Command/OrchestrateChain/DynamicChainIntegrationTest.php` | 4 | 4 | строки 136, 188, 225, 256 — перед `// Assert` |
| `tests/Integration/Application/UseCase/Command/OrchestrateChain/ResumeDynamicChainIntegrationTest.php` | 3 | 3 | внутри Arrange, после `DynamicLoopSessionStateVo` |
| `tests/Unit/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommandHandlerTest.php` | 2 | 2 | между вызовом и `self::assert*` |
| `tests/Integration/Application/UseCase/Command/OrchestrateChain/TaskImplementChainIntegrationTest.php` | 2 | 2 | строки 269, 326 — перед `// Assert` |
| `tests/Unit/Module/ChainDefinition/Application/Service/Chain/ConditionalExecutionStrategyTest.php` | 1 | 1 | после `new OrchestrateChainCommand(...)`, перед `$config = …` |
| **Итого** | **42** | **41** | из них 18 — непосредственно перед `// Assert` |

Номера строк — текущее рабочее дерево; для строк с `// Assert` указана сама строка комментария.

**Что:** узор одинаковый во всех точках — вместе с вставкой `complexity: …,` из диффа выпала следующая пустая строка. Там, где блоки были подписаны `// Assert`, комментарий теперь стоит вплотную к действию (`));` и `// Assert` подряд); там, где подписи не было, пустую строку потеряло разделение «вызов → `self::assert*`» (7 случаев) или «создание VO → настройка стабов» (9 + 3 случая в dynamic-тестах).

**Почему это замечание, а не вкусовщина:** [code-style.md:145](../../../../docs/conventions/principles/code-style.md) прямо требует «одну пустую строку между логическими секциями внутри метода». Практика ревью проекта это уже фиксировала как критерий (например, `2026-11-27_13-43_cpu-coverage-process-is-active-review.md`, `2026-11-28_21-15_writer-session-reset-review.md`: «AAA-структура выдержана, секции разделены пустыми строками»). Изменение не связано с задачей и увеличивает шум диффа в 41 точке тестов.

**Что сделать:** вернуть по одной пустой строке в перечисленных местах (41 строка). Логика тестов не меняется, ожидания не трогаются. Повторное полное ревью после этого не требуется.

---

## 5. Рекомендации (не блокируют)

**R-1. Имя теста обещает больше, чем проверяет.**
`tests/Unit/Application/Service/Chain/DynamicExecutionStrategyTest.php:721-739` — `executeWithoutComplexityThrowsBeforeSessionStart()`. `$this->sessionLogger` в `setUp()` — **стаб** (`createStub`, строка 49), поэтому «до старта сессии» ничем не проверено: утверждается только `expects(self::never())` на `loadDynamicChainConfig`. Соседние тесты того же инварианта названы честнее — `…ThrowsBeforeProviderCall` (`StaticExecutionStrategyTest:242`, `ConditionalExecutionStrategyTest:485`). Предложение: переименовать в `executeWithoutComplexityThrowsBeforeProviderCall` (одна строка) либо, если хочется закрепить «до сессии», сделать стражей явной — это уже потребует замены стаба на мок и правки `setUp()`, что для refactor-задачи неоправданно.

**R-2. Литерал отказа продублирован в трёх файлах.**
`StaticExecutionStrategyService.php:45-47`, `ConditionalExecutionStrategyService.php:49-51`, `DynamicExecutionStrategy.php:58-60` — один и тот же текст в двух модулях. Divergence-риск реальный (правка в одном месте оставит два других с устаревшим текстом). Это не отступление от проекта D1.1 (текст зафиксирован там), но кандидат на один именованный источник (`throw new LogicException(self::MISSING_COMPLEXITY_MESSAGE)` в `ChainExecution\Application` — зависимость `DynamicLoop.Integration → ChainExecution.Application` разрешена). Оставить как есть тоже допустимо — отмечено для решения тимлида.

**R-3. Конструкция `?? throw` в аргументе вызова читается хуже, чем отдельная строка.**
`StaticExecutionStrategyService.php:43-48`, `ConditionalExecutionStrategyService.php:47-52` — бросок спрятан внутрь списка аргументов `load*ChainConfig(...)`. В `DynamicExecutionStrategy.php:58` тот же инвариант оформлен отдельной переменной и читается однозначно. Предложение (по желанию): поднять проверку в отдельную строку перед вызовом — заодно исчезнет визуальная «магия» с запятой после `throw`.

**R-4. `MissingComplexityException` не реализует интерфейс.**
`src/Module/ChainExecution/Application/Exception/MissingComplexityException.php:14` — прямой наследник `\InvalidArgumentException`. [exception.md](../../../../docs/conventions/core-patterns/exception.md) («каждое проектное исключение реализует интерфейс») формально требует `*Interface`, но в проекте нет `Common\Exception` и категорийных интерфейсов — D1.1 это прямо зафиксировал, это **оформленное решение, а не отклонение**. В D3.4 стандартизация категорий исключений названа кандидатом в отдельную задачу, однако файла задачи в `todo/` пока нет. Предложение: завести техдолг, когда/если команда захочет закрыть этот класс долга — тогда `MissingComplexityException` получит `ValidationExceptionInterface` вместе с остальными.

**R-5. Точность PHPDoc команды.**
`OrchestrateChainCommand.php:29` — первая строка: «Сложность задачи уровнем 0–5 (C0–C5) **или null, если CLI не задал её явно**». По новому контракту `null` означает ровно одно — resume; формулировка читается шире (следующий абзац это исправляет, но первая строка — то, что видно в подсказке IDE). Предложение: «…или `null` — только для resume (уровень берётся из `session.json`)».

**R-6. Тестовый хелпер повторяет удалённый дефолт.**
`tests/Unit/Application/Service/Chain/DynamicExecutionStrategyTest.php:1452` — `private function setUpDynamicConfig(..., int $complexity = 3)`. Это тестовый код, инвариант он не нарушает, но новый тест, забывший уровень, молча получит 3 — ровно тот класс ошибок, который задача закрывает. Предложение на будущее: сделать параметр обязательным при следующей правке файла (27 вызовов хелпера, механически).

**OBS-1 (действий не требует).** `ChainSessionWriter` — guard в `writeSessionJson()` недостижим через публичный API: `startSession()` и `resumeSession()` всегда устанавливают уровень (либо бросают), а `completeSession()`, `logRound()`, `writeContextFile()` и др. сначала вызывают `assertActiveSession()`. Единственный теоретический путь — перехватить исключение `resumeSession()` (оно оставляет `currentSessionDir` установленным при `complexity === null`) и продолжить работу; ни один потребитель так не делает. Как следствие, тест на этот guard без рефлексии невозможен. Решение соответствует D1.1 («недостижим после startSession/resumeSession») — принято, отметка для полноты.

---

## 6. Статическая оценка тестов

### 6.1. Новый тест отказа — `tests/Unit/Common/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommandHandlerComplexityRequiredTest.php`

- Три сценария по D4.2.1 — все есть: `newStartWithoutComplexityThrowsBeforeAnyWork`, `resumeWithoutComplexityDelegatesToResume`, `newStartWithExplicitComplexityDelegatesToExecute`.
- **Отказ до любого I/O проверен по-настоящему:** `$this->chainProvider->expects(self::never())->method('loadChainInfo')`, `$this->strategy->expects(self::never())->method('execute')`, `->method('resume')` — три «never»-ожидания на двух моках. Пустой отказ не прошёл бы: если guard переедет ниже `loadChainInfo()` или в стратегию, тест покраснеет.
- Resume-сценарий страхует законный `null`: `resumeDir: '/tmp/resume-dir'`, уровень не передан → `resume()` вызван ровно один раз, результат сравнивается по идентичности.
- Успешный сценарий с явным уровнем делегирует в `execute()` — то есть снимается риск «guard перекрыл нормальный путь».
- Стиль по образцу `ChainSessionWriterResumeComplexityTest`: шапка-инвариант, `#[Test]`, `#[CoversClass]`, `expectException` до `Act`, утверждения через `self::`. Ложного покрытия нет: каждый сценарий имеет проверяемый наблюдаемый эффект.

### 6.2. Переписанный `complexityDefaultsToC3` → `complexityIsRequired`

`tests/Unit/Application/UseCase/Command/RunAgent/RunAgentCommandHandlerTest.php:348-360` — ожидание `\ArgumentCountError` при `new RunAgentCommand(role: 'test', task: 'task')`. Проверено, что смысл не потерян: положительный путь «уровень доходит до провайдера ролей» остался в `complexityIsPassedToRoleProfileProvider` (`:319-346`, `->with('test', 1)` + утверждение на выбранной команде), его ожидания не менялись. То есть удалён ровно один тест, закреплявший запасной уровень, и заменён тестом инварианта — не «ослабление ради зелёного».

### 6.3. Should-тесты трёх стратегий

`StaticExecutionStrategyTest:241-256`, `ConditionalExecutionStrategyTest:483-499`, `DynamicExecutionStrategyTest:721-739` — в каждом: `expects(self::never())` на загрузку конфигурации + `expectException(LogicException)` + `expectExceptionMessage(<текст D1.1>)`. Это защита прямых вызовов стратегий мимо handler — ровно то, что просят D4.2.3 и Should-пункт «единый стиль отказа».

### 6.4. Расстановка `complexity: 3` и резюм-точки с `null` (D4.3)

Проверено скриптом по всем `new OrchestrateChainCommand(` / `new DynamicLoopSessionStateVo(` / `new RunAgentCommand(` в `src/`, `apps/`, `tests/`:

- `OrchestrateChainCommand` — 69 конструирований; без уровня остались ровно 22, из них **18 — с заданным `resumeDir`** (законный `null` на resume-пути, включая resume-отказы static/conditional стратегий) и **4 — намеренные тесты нового отказа** (`OrchestrateChainCommandHandlerComplexityRequiredTest:53`, `StaticExecutionStrategyTest:252`, `DynamicExecutionStrategyTest:734`, `ConditionalExecutionStrategyTest:495`). Ни одного случайно забытого нового запуска.
- `DynamicLoopSessionStateVo` — 15 конструирований, **все** с явным уровнем: 12 обновлены диффом, 2 уже имели (`complexity: 5` в тестах resume-приоритета), 1 — `ChainSessionWriter::resumeSession()` (уровень из `session.json`, проверен на 0–5).
- `RunAgentCommand` — 25 конструирований; 9 без уровня — это DTO **другого** модуля (`AgentRunner\Application\...\RunAgentCommand`: `AgentDtoMapper.php:43` и `tests/Unit/Common/Module/AgentRunner/...`) и новый тест отказа. Совпадает с D1.4.
- Дифф добавил 66 строк `complexity: 3,`; в 18 resume-точках `null` сохранён; `DynamicExecutionStrategy::resume()` не тронут; `resumeUsesSavedComplexityFromSessionState` и `resumeExplicitComplexityOverridesSessionState` (оба — строки 1358 и 1402) не менялись и зелёные, то есть приоритет «явная `--complexity` > `session.json`» закреплён как раньше.
- Позиционных конструирований DTO нет ни одного (проверено скриптом) — перенос параметра `RunAgentCommand` безопасен, как и утверждает D1.4.
- Мапперы: вызовов с одним аргументом не осталось (`mapStaticChain(..., 3)`, `map(..., 3)` в тестах; в `src/` уровень передаётся всегда).
- Ожидания успешных сценариев не менялись: в диффе тестов нет ни одной удалённой строки `self::assert*`/`expect*`, кроме тела заменённого `complexityDefaultsToC3`.

---

## 7. Безопасность и качество кода

- **Секретов и PII** в диффе нет (проверка по шаблонам `ghs_`, `ghp_`, `PRIVATE KEY`, `password=` — совпадений нет); в тексты отказов попадают только статические формулировки.
- **Уязвимостей не появилось:** новых входов извне нет; guard сужает допустимые состояния, а не расширяет; пользовательские данные в сообщения исключений не подставляются.
- **Подавлений анализаторов не добавлено:** единственный `phpcs:ignore` в `OrchestrateChainCommandHandler` — предсуществующий и не изменён; новых `@psalm-suppress`/`@phpstan-ignore`/`@` нет.
- **Слоистость:** `MissingComplexityException` — в `ChainExecution/Application/Exception` (свой модуль, свой слой), новых зависимостей между слоями нет, Deptrac 0 нарушений. Guard живёт на границе Application, как требует [use-case.md / command-handler.md](../../../../docs/conventions/layers/application/command-handler.md) («лёгкие guard-проверки… основная валидация — на Command Handler»); в конструктор DTO проверка не уехала — [DTO](../../../../docs/conventions/core-patterns/dto.md) остаётся data-only.
- **Строгая типизация:** `declare(strict_types=1)` во всех затронутых файлах; nullable-свойство `ChainSessionWriter` типизировано и закрыто guard'ом, `Mixed*`-замечания Psalm в этом файле — предсуществующие.
- **`OrchestrateChainCommandHandler`:** предикат guard'а — то же выражение, что и ветвление диспетчеризации (`$command->resumeDir !== null`), поэтому «дыры» между проверкой и маршрутизацией нет.

---

## 8. Процессные условия до PR (не правки кода)

**P-1. Маркер `.make-check.json` не пройдёт CI в текущем виде.**
Сейчас в дереве: `{"commit":"20e2a7fb…"}` — это **HEAD, документационный коммит** (`docs(arch): orchestration complexity invariant design`), кодовые правки ещё не закоммичены. `bin/local-check-proof` требует `checked_sha == HEAD^` (последний кодовый коммит). Порядок для исполнителя: закоммитить код и тесты → прогнать `make check` на этом коммите → закоммитить обновлённый `.make-check.json` последним коммитом ветки. Сейчас проверка упадёт с сообщением «Маркер ссылается на …, а последний кодовый коммит ветки — …».

**P-2. Файл задачи не отражает выполнение.**
`todo/TASK-refactor-orchestration-complexity-invariants.todo.md`: пункты 2–4 плана реализации и все чекбоксы раздела 5 (DoD) не отмечены, `status: in_progress`, `reviewer` пуст. По AGENTS.md задача переводится в `done`, переносится в `todo/done/` и ссылки в зависимых задачах актуализируются **до** запроса апрува. Замечанием к коду это не является, но без этого merge запрещён правилами проекта.

---

## 9. Что не проверялось и остаточные риски

- **Полный `make check` не запускался как единая цель** — по той причине, что цель перезаписывает `.make-check.json` (это артефакт исполнителя, ревьюер его не трогает). Вместо этого прогнаны все входящие в неё проверки по отдельности: PHPStan, Deptrac, Psalm, PHPMD, PHPCS, md-links, validate-todo, PHPUnit — все зелёные; `coding-standard-verify` — OK; `coding-standard-di-check` — OK (проверка DI не нашла модульного `services.yaml` с импортом и была пропущена самим инструментом с предупреждением — к диффу не относится, новый класс исключения не сервис).
- **PHP 8.5.13 локально** против зафиксированного в CI 8.4.1 — смок-проверка версии PHP остаётся на CI; поведение конструктора с обязательным параметром между необязательными (`RunAgentCommand`) на 8.4 и 8.5 идентично, deprecation-пути нет: обязательный параметр стоит **до** первого необязательного.
- **CLI-пробы на живом приложении** не выполнялись: `apps/console` диффом не тронут, а вывод «guard недостижим снаружи» получен чтением `OrchestrateCommand::resolveComplexity()`/`RunCommand::execute()` (обе ветки передают `int`). Если тимлид хочет живую пробу — достаточно двух запусков: `agent:orchestrate --chain=… --task=…` (без уровня → код 5 от CLI, не от нового guard) и `--resume=<каталог>` (код зависит от сессии).
- **Политика старых `session.json`** — вне объёма (D3.2), в `var/sessions` 66 файлов без поля `complexity`; поведение отказа не менялось.
- **Остаточный риск (низкий):** скрытый «третий источник» уровня в тестах — хелпер с `int $complexity = 3` (R-6); на продовый инвариант не влияет.

---

## 10. Итоговая памятка исполнителю

1. Вернуть 41 пустую строку (M-1) — механика, без изменения логики.
2. По желанию: R-1 (переименование теста), R-5 (формулировка PHPDoc), остальные — на усмотрение тимлида.
3. Перезапустить `make check` на кодовом коммите, маркер — последним коммитом (P-1).
4. Отметить пункты 2–4 плана и DoD, перевести задачу в `done`, перенести в `todo/done/` (P-2).
5. После этого — апрув; повторное полное ревью не требуется, достаточно зелёных проверок и подтверждения M-1.

---

## 11. Верификационное ревью (2026-12-15, 00:32)

**Объект повторного прохода:** незакоммиченная доработка ветки `task/orchestration-complexity-invariants` по замечаниям этого отчёта — M-1 (обязательное) и R-1 (принятая рекомендация); для R-2…R-6 подтверждено, что они сознательно не исполнялись. Полное ревью не повторялось: проверялось устранение замечаний и отсутствие побочных правок.
**Новый файл отчёта:** не создавался (по указанию тимлида) — раздел дописан в этот отчёт.

### 11.1. Дельта к §1 сходится до строки

| Метрика | §1 (до доработки) | Сейчас | Дельта |
| :--- | ---: | ---: | :--- |
| Файлов в диффе | 28 + 2 новых | 28 + 2 новых | без изменений |
| `git diff --stat` | +199/−128 | **+199/−87** | −41 удаление |
| Удалено пустых строк в `tests/` | 42 | **1** | −41 = карта M-1 |
| Удалено пустых строк в `src/` | 1 | 1 | без изменений (блок `DEFAULT_COMPLEXITY`) |
| Вставок в `tests/` | 130 | 130 | без изменений |

Сходимость точная: **41 восстановленная строка = итог карты M-1 (§4)**, вставок не прибавилось — переименование R-1 выполнено внутри уже нового (вставляемого) теста, поэтому статистику диффа не меняет. Дельта удалений по файлам совпадает с колонкой «К восстановлению» карты M-1 один в один (см. 11.2).

Проверено точечно (не исчерпывающе): `src/`-фрагменты §3.1, точки 5–8, 14, 15 (VO, `RunAgentCommand`, handler-guard, `ChainSessionWriter`, `DynamicExecutionStrategy`) перечитаны в диффе — идентичны описанным, посторонних правок нет.

### 11.2. M-1 — **устранено** (41/41)

| Файл | Удалено строк в §1 | Сейчас (ins/del) | Восстановлено |
| :--- | ---: | :---: | ---: |
| `tests/Unit/Application/Service/Chain/DynamicExecutionStrategyTest.php` | 9 | 44 / **0** | 9 ✔ |
| `tests/Unit/Application/UseCase/Command/RunAgent/RunAgentCommandHandlerTest.php` | 8 | 21 / **13** | 7 ✔ (+1 законное удаление внутри заменённого теста) |
| `tests/Integration/.../OrchestrateChain/ConditionalChainIntegrationTest.php` | 5 | 5 / **0** | 5 ✔ |
| `tests/Unit/Application/Service/Chain/StaticExecutionStrategyTest.php` | 4 | 21 / **0** | 4 ✔ |
| `tests/Integration/.../OrchestrateChain/StaticChainIntegrationTest.php` | 4 | 4 / **0** | 4 ✔ |
| `tests/Integration/.../OrchestrateChain/DynamicChainIntegrationTest.php` | 4 | 4 / **0** | 4 ✔ |
| `tests/Integration/.../OrchestrateChain/ResumeDynamicChainIntegrationTest.php` | 3 | 3 / **0** | 3 ✔ |
| `tests/Unit/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommandHandlerTest.php` | 2 | 3 / **0** | 2 ✔ |
| `tests/Integration/.../OrchestrateChain/TaskImplementChainIntegrationTest.php` | 2 | 2 / **0** | 2 ✔ |
| `tests/Unit/Module/ChainDefinition/.../ConditionalExecutionStrategyTest.php` | 1 | 20 / **0** | 1 ✔ |
| **Итого** | **42** | **130 / 17** | **41** ✔ |

**Почему это доказательство, а не наблюдение:** ноль удалений в файле означает, что каждая строка версии HEAD на месте в прежнем порядке, а все вставки — только строки `complexity: …,` и новые тесты. Порядок разделов сохранился бы и при «переносе» пустой строки, но перенос дал бы `−1/+1`; здесь удалений нет вовсе, значит восстановление — это отмена удаления, а не компенсация в другом месте.

**Адресность (18 точек «перед `// Assert`»):** сквозной скрипт по всем изменённым тестовым файлам — ни одного случая, где `));` стоит вплотную к `// Assert` (**0 совпадений**). Секции `// Assert` на месте: 5 / 4 / 4 в `ConditionalChain` / `StaticChain` / `DynamicChain` интеграционных тестах; в `StaticExecutionStrategyTest` восстановлена и пустая строка перед `self::assertInstanceOf`.

**Побочных эффектов нет:** в `tests/` добавлено 10 пустых строк, и все они — внутри трёх новых Should-тестов (3 + 3 + 4: разделение «стаб → ожидания → Act»); в существующие методы не добавлено ни одной пустой строки; двойных пустых строк нет (проверено скриптом). Две добавленные в `src/` пустые строки (`OrchestrateChainCommandHandler`, `ChainSessionWriter`) — из уже проверенных guard-правок, не новые.

**Единственное законное удаление пустой строки** — `RunAgentCommandHandlerTest` внутри заменённого `complexityDefaultsToC3` → `complexityIsRequired`: там удалено тело старого теста (13 строк), и пустая строка между настройкой handler'а и вызовом ушла вместе с ним. Логика и текст нового теста соответствуют §6.2 (`\ArgumentCountError` при конструировании DTO без уровня).

### 11.3. R-1 — **устранено**

- `tests/Unit/Application/Service/Chain/DynamicExecutionStrategyTest.php:722` — `executeWithoutComplexityThrowsBeforeProviderCall()`: имя теперь описывает ровно то, что утверждается (провайдер не вызывается), и совпадает по стилю с `StaticExecutionStrategyTest:246` и `ConditionalExecutionStrategyTest` (`testExecuteWithoutComplexityThrowsBeforeProviderCall`).
- Старое имя: `grep -rn "ThrowsBeforeSessionStart" --include=*.php .` → **0 совпадений**; в репозитории оно осталось только в историческом тексте §5 этого отчёта и в настоящем разделе (описание находки, не код и не тест).
- Тело теста не ослаблено: `expects(self::never())->method('loadDynamicChainConfig')`, `expectException(LogicException::class)`, `expectExceptionMessage(<текст D1.1>)`, конструирование без уровня.
- Прогон файла — в составе 11.5: `OK`.

### 11.4. R-2…R-6 — **не исполнялись (корректно)**

Все шесть — рекомендации, не блокирующие; постановка этого прохода прямо фиксирует их как решения проекта. Факт проверен:

| № | Ожидание | Факт |
| :--- | :--- | :--- |
| R-2 | Литерал отказа остаётся в трёх файлах | `grep "Complexity is not set for a new chain start" src/` → 3 совпадения (`DynamicExecutionStrategy.php:59`, `ConditionalExecutionStrategyService.php:50`, `StaticExecutionStrategyService.php:46`); `grep "MISSING_COMPLEXITY"` → 0. Именованной константы не появилось |
| R-3 | `?? throw` остаётся внутри списка аргументов | `StaticExecutionStrategyService.php:43-48` (бросок — 45, текст — 46), `ConditionalExecutionStrategyService.php:47-52` (бросок — 49, текст — 50) — без изменений |
| R-4 | Исключение без интерфейса, техдолг не заведён | `MissingComplexityException` — по-прежнему `final class … extends \InvalidArgumentException`; файла техдолга про категории исключений в `todo/` нет |
| R-5 | Первая строка PHPDoc команды не менялась | `OrchestrateChainCommand.php:29` — «…или null, если CLI не задал её явно.»; контракт уточняют следующие абзацы (как и было) |
| R-6 | Хелпер сохраняет дефолт `= 3` | `DynamicExecutionStrategyTest.php:1461` — `int $complexity = 3`; сдвиг 1452 → 1461 ровно на **9** восстановленных пустых строк этого файла (независимое подтверждение 11.2) |
| OBS-1 | Действий не требует | Guard `ChainSessionWriter::writeSessionJson()` (строки 396–398) не тронут |

### 11.5. Контрольные проверки

| Команда | Код | Итог |
| :--- | :--- | :--- |
| `git diff --check` | **0** | Пробельных ошибок нет |
| `vendor/bin/phpunit --no-coverage` — 5 затронутых unit-файлов | **0** | `OK (75 tests, 323 assertions)` |
| `vendor/bin/phpunit --no-coverage` — 5 интеграционных + 3 unit-маппера/сервиса + новый тест отказа | **0** | `OK (52 tests, 295 assertions)` |
| **Итого по 14 затронутым файлам** | **0** | **127 тестов, 618 утверждений**, падений нет |
| `vendor/bin/psalm --no-progress` | **0** | `No errors found!`; 178 info — **число совпадает с §2** (не изменилось) |
| `vendor/bin/deptrac analyse … --no-progress` | **0** | `Violations 0`, `Allowed 1867`, `Warnings 0`, `Errors 0` — **как в §2** |
| `vendor/bin/phpcs` по всем изменённым тестовым файлам | **1** | `18 ERRORS … IN 8 FILES` — **ровно как в §2**, все предсуществующие; новых нет |

Полный набор PHPUnit и `make check` не запускались: доработка не меняет продакшн-код и не добавляет тестов-сценариев, а полный прогон на кодовом коммите — шаг исполнителя по P-1. Выборочное подтверждение по указанию тимлида выполнено: пять «содержательных» файлов (три стратегии + оба handler-теста) и весь интеграционный блок зелёные.

### 11.6. Процессные условия — статус не изменился (вне вердикта по доработке)

| № | Факт сейчас |
| :--- | :--- |
| P-1 | `.make-check.json` — `{"commit":"20e2a7fb…"}`, тот же документационный HEAD. Порядок из §8 в силе: кодовый коммит → `make check` на нём → маркер последним коммитом |
| P-2 | Файл задачи: `status: in_progress`, `reviewer:` пуст, `completed:` пуст, чекбоксы §5 (DoD) не отмечены — до PR выполнить |

Это не замечания к коду: без них merge запрещён правилами проекта, но вердикт по доработке они не меняют.

### 11.7. Вердикт верификационного прохода

**✅ Апрув (APPROVE).** Обязательное M-1 устранено полностью (41/41, адресность подтверждена скриптом), принятая рекомендация R-1 выполнена, R-2…R-6 корректно оставлены как решения проекта, новых замечаний нет, контрольные проверки зелёные и совпадают по числам с полным проходом. Повторное полное ревью не требуется.
Остаток для доработки — **нулевой по коду**; открыты только процедурные P-1 и P-2 (§11.6).

---

**Внешние источники:** не использовались. Все ссылки — внутри репозитория: [code-style.md](../../../../docs/conventions/principles/code-style.md), [exception.md](../../../../docs/conventions/core-patterns/exception.md), [dto.md](../../../../docs/conventions/core-patterns/dto.md), [command-handler.md](../../../../docs/conventions/layers/application/command-handler.md), [review-functional.md](../../../../docs/guide/review-functional.md).
