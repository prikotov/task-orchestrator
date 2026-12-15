# Проектирование инварианта «сложность задаётся явно» в модулях ChainExecution и DynamicLoop

**Роль:** Архитектор Гэндальф
**Дата:** 2026-12-14
**Объект:** контракты Application/Domain/Integration/Infrastructure модулей ChainExecution и DynamicLoop (инвентарь задачи), вызывающие CLI-команды (только чтение), тесты
**Задача:** TASK-refactor-orchestration-complexity-invariants

> **Пересмотр (2026-12-15, по директиве владельца):** форма инварианта ниже границы Application изменена — обязательный `int $complexity` в `execute()` стратегий вместо рантайм-защит. Актуальная редакция — раздел [«Пересмотр D1.1 (2026-12-15, по директиве владельца)»](#пересмотр-d11-2026-12-15-по-директиве-владельца) в конце отчёта. Пункты D1.1/D2/D4 с пометкой «пересмотрено 2026-12-15» читать в редакции раздела пересмотра; остальное (граница Application, `RunAgentCommand`, Domain/Integration-сигнатуры, resume, `ChainSessionWriter`) без изменений.

---

## Итог

Пункт 1 плана реализации выполнен. Зафиксирована форма инварианта — **обязательный параметр там, где продолжения (resume) нет, плюс проверка связки «уровень + resume» на границе Application** там, где resume законен:

1. **`RunAgentCommand` (запуск одного агента, resume не существует):** `int $complexity` становится обязательным параметром без значения по умолчанию; параметр переносится в начало списка (после `$task`). Отказ гарантирует сам язык: вызов без уровня — `\ArgumentCountError` в момент конструирования DTO, до любой логики.
2. **`OrchestrateChainCommand` (запуск цепочки + resume):** `?int $complexity = null` сохраняется — `null` законен **только** для resume. Инвариант обеспечивает ранний отказ в `OrchestrateChainCommandHandler::__invoke()`: новый запуск (`resumeDir === null`) без уровня отклоняется **до загрузки конфигурации цепочки и до запуска агента**. Разделение контрактов Start/Resume отклонено: оно потребовало бы правок CLI-команд (запрещено Won't Have) либо непропорциональной перестройки контракта стратегий.
3. **Все запасные значения из инвентаря удаляются:** default-параметры `= 3` в Domain-интерфейсах и Integration-реализациях, `?? 3` и `?? DEFAULT_COMPLEXITY` в стратегиях (заменяются ранним отказом, не подстановкой), константа `DEFAULT_COMPLEXITY` и дефолт конструктора `DynamicLoopSessionStateVo`, дефолт свойства `ChainSessionWriter`.
4. **Поведение resume не меняется:** `DynamicExecutionStrategy.php:125` (`$command->complexity ?? $state->getComplexity()`) остаётся без изменений; явная `--complexity` приоритетнее session.json.

Находки ревью про CLI-границу (`--task-id`, строгий front matter, регистр значения) **выносятся в отдельную задачу** — правки CLI в этой задаче запрещены. Оценка сложности задачи остаётся **C3**.

Допущения: реализацию ведёт бэкендер отдельным PR после подтверждения владельца массовых правок тестов (раздел 7 задачи); код `src/` и `tests/` на этапе проектирования не менялся. Проверки PHPUnit/Psalm/Deptrac не запускались: изменений кода нет (исключение AGENTS.md для документации).

---

## D1. Форма инварианта: решение и обоснование

### D1.1. Выбранная форма

| Контракт | Форма | Механизм отказа |
| :--- | :--- | :--- |
| `RunAgentCommand` (ChainExecution/Application) | Обязательный `int $complexity`, без default; позиция — сразу после `string $task` | `\ArgumentCountError` при конструировании без уровня (уровень языка) |
| `OrchestrateChainCommand` (ChainExecution/Application) | `?int $complexity = null` сохраняется; `null` допустим только при `resumeDir !== null` | Ранний отказ в `OrchestrateChainCommandHandler::__invoke()` — первым действием, до `loadChainInfo()` и диспетчеризации стратегии |
| Domain-интерфейсы мапперов/провайдеров (4 файла) | Обязательный `int $complexity`, без default | Ошибка типов при вызове без уровня |
| `DynamicLoopSessionStateVo` (Domain) | Обязательный `int $complexity` в конструкторе; константа `DEFAULT_COMPLEXITY` удаляется | Ошибка типов при конструировании без уровня |
| `ChainSessionWriter` (Infrastructure) | `private ?int $complexity = null;` + guard в `writeSessionJson()` | `RuntimeException` при попытке записи session.json без установленного уровня (недостижим после startSession/resumeSession — оба устанавливают уровень) |
| Стратегии, путь `execute()` | ~~`?? 3` / `?? DEFAULT_COMPLEXITY` → `?? throw new LogicException(...)`~~ **Пересмотрено 2026-12-15:** обязательный `int $complexity` параметр `execute()`, рантайм-защиты удалены (R1) | Тип гарантирует not-null ниже границы Application; прямой вызов без уровня невозможен (`\ArgumentCountError`/`\TypeError`) |

**Тексты отказов (фиксируются для тестов):**

- Новое исключение `MissingComplexityException` (граница Application):
  `Complexity is required for a new chain start: expected integer 0-5 (C0-C5); null is allowed only for resume.`
- ~~Guard стратегий (`LogicException`):~~ **Пересмотрено 2026-12-15 — текст и защиты удалены** (R1/R4):
  ~~`Complexity is not set for a new chain start; OrchestrateChainCommandHandler must reject it before execution.`~~
- Guard `ChainSessionWriter::writeSessionJson()` — существующий стиль слоя:
  `No active session. Call startSession() first.` (как в `assertActiveSession()`).

**Расположение нового исключения:** `src/Module/ChainExecution/Application/Exception/MissingComplexityException.php` — `final class MissingComplexityException extends \InvalidArgumentException`. Именованное исключение в своём модуле и слое — по конвенции исключений («частные исключения располагаются в своём модуле, в соответствующем слое»; пример конвенции — `WrongPhoneFormatException extends \InvalidArgumentException`). Общие классы категорий (`ValidationException` и интерфейсы) в проекте пока не заведены — заводить их в этом PR не нужно (отдельная стандартизация); голый `\InvalidArgumentException` в Application бросать запрещено конвенцией, именованный наследник — допустимый проектный паттерн (прецеденты: `ChainNotFoundException`, `ResolveSlotsFailedException`).

### D1.2. Обоснование по Конвенциям

- **DTO** (`docs/conventions/core-patterns/dto.md`): DTO — `data-only`, «конструктор не содержит логики», «никаких выбросов исключений… валидация живёт во входных точках или на уровне Application». Поэтому проверка связки «новый запуск ⇒ уровень обязателен» **не может** жить в конструкторе `OrchestrateChainCommand` — её место на границе Application (handler). Обязательный параметр без default — идиоматичный способ выразить «значение обязательно» в data-only DTO.
- **DTO, зависимости Application DTO:** публичные Application DTO ограничены Application DTO/Enum; доменные VO в них запрещены. Тип-обёртка «сложность, исключающая не задано» (VO) в `RunAgentCommand`/`OrchestrateChainCommand` нарушила бы конвенцию. Enum C0–C5 формально допустим, но потянул бы за собой сигнатуры Domain-мапперов, `RoleConfigVo::resolveCommandByComplexity()` и CLI-резолвер (возвращает `int`) — правки CLI запрещены, объём непропорционален инварианту.
- **Value Object** (`docs/conventions/core-patterns/value-object.md`): «каждый публичный способ создания обязан обеспечивать все инварианты VO». Удаление дефолта конструктора `DynamicLoopSessionStateVo` делает невозможным создание состояния с «неявным» уровнем. Единственный производитель — `ChainSessionWriter::resumeSession()` — уже передаёт уровень явно и валидирует диапазон 0–5. **Диапазонную валидацию в конструктор VO в этой задаче не добавляем**: инвариант задачи — «всегда задан явно», диапазон уже охраняется на реальных границах (CLI-резолвер, `resumeSession()`, лестница `RoleConfigVo`); добавление потребует новой категории исключений DynamicLoop и расширит объём (кандидат в отдельную мелкую задачу, см. D3.4).
- **Use Case / Command Handler** (`docs/conventions/layers/application/use-case.md`, `command-handler.md`): UseCase «содержит валидацию входных данных», handler «должен завершиться успешно или выбросить исключение». Guard в `OrchestrateChainCommandHandler` — ровно эта роль: отказ до любого I/O и до запуска агента (Must Have задачи).
- **Service** (`docs/conventions/core-patterns/service.md`): стратегии и мапперы принимают готовый уровень; отказ-инвариант `?? throw` в `execute()` не является «резервным вариантом» (запрещён AGENTS.md без требования) — он не подставляет значение, а прерывает работу с понятной ошибкой.

### D1.3. Отклонённые альтернативы

1. **Разделение контрактов Start/Resume (два DTO).** Оба места конструирования `OrchestrateChainCommand` живут в CLI-команде `apps/console/src/Module/Orchestrator/Command/OrchestrateCommand.php:179` (resume) и `:217` (новый запуск). Разделение DTO потребовало бы правок CLI-команды — запрещено Won't Have («не менять CLI-команды»). Внутреннее разделение (handler маппит транспортный DTO в отдельные Start/Resume-контракты стратегий) сохранило бы CLI, но переписало бы `ExecutionStrategyInterface` (ADR-006), все три стратегии и десятки тестов — непропорционально инварианту и рискованно для refactor без смены поведения.
2. **Тип-обёртка (VO/enum) вместо обязательного параметра.** См. D1.2: запрещена конвенцией DTO для публичных Application DTO (VO) либо непропорциональна (enum через все слои и CLI).
3. **Оставить nullable без guard, полагаясь на CLI.** Именно это состояние задача устраняет: инвариант должен быть проверяем средствами языка/ранним отказом, а не договорённостью (раздел 0 задачи).

### D1.4. Почему перенос параметра `RunAgentCommand` безопасен

В PHP 8.4 обязательный параметр после необязательных — deprecation с неявным обнулением необязательности. Поэтому `int $complexity` переносится **до** первого необязательного параметра (сразу после `string $task`). Все производители проверены поиском: CLI `RunCommand.php:111` и все 16 тестовых конструирований используют **именованные аргументы** — порядок параметров для них не важен. `AgentDtoMapper.php:43` конструирует **другой** DTO (`AgentRunner\Application\...\RunAgentCommand`, без поля complexity) — не затрагивается.

---

## D2. Актуализированный инвентарь (проверен поиском 2026-12-14)

Проверка выполнена в ветке `task/orchestration-complexity-invariants` (HEAD `0c481a86`, после слияния TASK-fix-orchestrate-complexity-required). Команда поиска — раздел 6 задачи, расширена шаблоном `DEFAULT_COMPLEXITY`.

**Отличие от постановки одно:** в `DynamicLoopSessionStateVo.php` строки сместились из-за расширения PHPDoc в CLI-задаче: константа `DEFAULT_COMPLEXITY` теперь **:26** (было :18), дефолт конструктора теперь **:39** (было :31). Остальные точки инвентаря подтверждены без смещений.

### Точки правки (файл:строка → действие)

**Domain:**

| # | Точка | Действие |
| :--- | :--- | :--- |
| 1 | `src/Module/ChainExecution/Domain/Service/Chain/ChainConfigMapperInterface.php:27,36` | убрать `= 3` в `mapStaticChain`/`mapConditionalChain`; PHPDoc :25,:34 — убрать «по умолчанию C3; дефолт подставляет CLI-граница» |
| 2 | `src/Module/ChainExecution/Domain/Service/ChainDefinition/ChainDefinitionProviderInterface.php:35,44` | убрать `= 3`; PHPDoc :17,:33,:42 — «По умолчанию — C3» заменить на контракт обязательного уровня |
| 3 | `src/Module/DynamicLoop/Domain/Service/ChainDefinition/ChainDefinitionProviderInterface.php:27` | убрать `= 3`; PHPDoc :16,:25 — аналогично |
| 4 | `src/Module/DynamicLoop/Domain/Service/DynamicLoopConfigMapperInterface.php:25` | убрать `= 3`; PHPDoc :23 — аналогично |
| 5 | `src/Module/DynamicLoop/Domain/ValueObject/DynamicLoopSessionStateVo.php:26,39` | удалить константу `DEFAULT_COMPLEXITY` (вместе с PHPDoc и пометкой `@techdebt` — долг закрывается этой задачей); убрать дефолт конструктора. Перенос параметра не нужен: все предыдущие параметры обязательные |

**Application:**

| # | Точка | Действие |
| :--- | :--- | :--- |
| 6 | `src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommand.php:27` | `public int $complexity` без default, перенести после `public string $task`; PHPDoc :22–26 — убрать «по умолчанию C3», зафиксировать обязательность |
| 7 | `src/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommandHandler.php` | guard первым действием в `__invoke()`: `resumeDir === null && complexity === null` → `MissingComplexityException`; `@throws` в PHPDoc |
| 8 | `src/Module/ChainExecution/Application/Exception/MissingComplexityException.php` | **новый файл** (D1.1) |
| 9 | `src/Module/ChainExecution/Application/Service/Chain/StaticExecutionStrategyService.php:45–47` | ~~удалить оправдывающий комментарий; `$command->complexity ?? 3` → `?? throw new LogicException(...)`~~ **Пересмотрено 2026-12-15** — R4.1 |
| 10 | `src/Module/ChainExecution/Application/Service/Chain/ConditionalExecutionStrategyService.php:49–51` | ~~аналогично~~ **Пересмотрено 2026-12-15** — R4.2 |
| 11 | `src/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommand.php` (PHPDoc поля `complexity`) | дополнить: связка охраняется handler (отказ до загрузки цепочки); `null` — только resume. Сигнатуру не менять |

**Integration / Infrastructure:**

| # | Точка | Действие |
| :--- | :--- | :--- |
| 12 | `src/Module/ChainExecution/Integration/Service/ChainDefinition/ChainExecutionDefinitionMapperService.php:68,77,89,108` | убрать `= 3` (4 сигнатуры) |
| 13 | `src/Module/DynamicLoop/Integration/Service/ChainDefinition/DynamicLoopDefinitionMapperService.php:37,49` | убрать `= 3` (2 сигнатуры) |
| 14 | `src/Module/DynamicLoop/Integration/Service/ChainExecution/DynamicExecutionStrategy.php:59` | ~~`?? DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY` → `?? throw new LogicException(...)`~~ **Пересмотрено 2026-12-15** — R4.3; **resume-источник (ныне :126) не трогать** |
| 15 | `src/Module/DynamicLoop/Infrastructure/Service/ChainSessionWriter.php:37` | `private ?int $complexity = null;`; в `writeSessionJson()` — guard на `null` (`RuntimeException`, текст D1.1). `startSession()`/`resumeSession()` уже устанавливают уровень; инвариант «currentSessionDir ≠ null ⇒ уровень установлен» сохраняется |

**Вызывающие сервисы — правок не требуется (проверено):**

- `apps/console/src/Module/Orchestrator/Command/OrchestrateCommand.php:179,217` — оба конструирования уже передают `complexity:` именованным аргументом (для нового запуска CLI гарантирует `int` после CLI-задачи; для resume — `?int`).
- `apps/console/src/Module/Orchestrator/Command/RunCommand.php:111` — передаёт резолвнутый `int` именованным аргументом.
- `src/Module/ChainExecution/Integration/Service/AgentRunner/AgentDtoMapper.php:43` — конструирует DTO модуля AgentRunner без поля complexity; вне инвентаря.
- Других потребителей `loadStaticChainConfig`/`loadConditionalChainConfig`/`loadDynamicChainConfig`/`mapStaticChain`/`mapConditionalChain`/`map` с неявным уровнем в `src/` и `apps/` поиском не найдено.

**Could Have (сокращение дублирования сигнатур):** выбранный вариант его не требует — дублирование Domain-интерфейс ↔ Integration-реализация остаётся как есть (это контракт ACL, не долг). Не делаем.

---

## D3. Решения по открытым вопросам раздела 9

### D3.1. Находки ревью CLI-границы — вынести отдельной задачей

Все три находки относятся к Presentation-слою (CLI-команды и резолвер уровня), запрещённому Won't Have этой задачи, и меняют внешнее поведение (это уже не refactor):

1. **`--task-id`: `VALUE_REQUIRED` у `agent:orchestrate` vs `VALUE_OPTIONAL` у `agent:run`** (Локи, №7) — объявление опции CLI-команды. Правка CLI запрещена разделом 3.
2. **Строгий разбор front matter в `TaskComplexityResolverService::fromTaskFile()`** (Локи, №7) — сервис Presentation-границы; изменение разбора меняет поведение на внешних входах.
3. **Регистр значения `complexity`** (Пуаро, R-2) — выравнивание «строгая опция vs регистронезависимое чтение файла» меняет поведение CLI/резолвера; вариант «зафиксировать каноничный регистр в документации» — этап техписателя той же отдельной задачи.

**Решение:** не включать в эту задачу. Завести **одну** смежную задачу (предлагаемый ID: `TASK-fix-complexity-input-contract`, тип `fix`, сложность C1–C2): все три находки живут в одних и тех же файлах Presentation (`TaskComplexityResolverService`, `OrchestrateCommand`, `RunCommand`) — один маленький PR вместо трёх мелочёвок. Формулировку и заведение файла задачи передаю тимлиду (создание файла задачи в объём моего проектирования не входило). Внутри отдельной задачи рекомендую каноничный регистр — верхний (`C0–C5`), как в CLI-опции и шаблонах задач; решение о выравнивании чтения файла — за исполнителем той задачи с ревью.

### D3.2. Политика старых сессий `var/sessions` — проверено, решение не требуется в этой задаче

Проверка каталога выполнена при старте проектирования (как предписано разделом 9): **67 файлов `session.json`, из них 66 без поля `complexity`** (локальные сессии апреля 2026, до появления поля; каталог `var/sessions` в `.gitignore`). Поведение «legacy-сессия = C3» не существует: `ChainSessionWriter::resumeSession()` уже отклоняет такие файлы (`RuntimeException`, тест `ChainSessionWriterResumeComplexityTest`). Миграция запрещена Won't Have. Судьба локальных артефактов (удалить/архивировать/оставить) — гигиеническое решение владельца, при желании отдельная микрозадача; блокером для реализации не является.

### D3.3. Форма инварианта — закрыта решением D1

Открытый вопрос раздела 9 снят: обязательный параметр + проверка связки на границе Application (гибрид по контрактам). Обоснование и отклонённые альтернативы — D1.2–D1.3.

### D3.4. Оценка сложности задачи — оставляю C3

Право корректировки до C2 (раздел 9) не использую: правка не сводится к механической замене сигнатур — добавляются guard границы Application, новое исключение, перенос параметра DTO и актуализация ~86 тестовых точек в ~15 файлах (D4.3). Диапазонная валидация в конструкторе `DynamicLoopSessionStateVo` (требование конвенции VO «все инварианты при создании») в объём не включается ради поведения-нейтральности refactor — кандидат в отдельную мелкую задачу вместе со стандартизацией категорий исключений (в проекте нет общих `ValidationException`/`DomainException`).

---

## D4. План реализации для бэкендера

> **Пересмотр 2026-12-15:** пункты D4.1–D4.3, касающиеся отказов стратегий и guard-тестов, заменены картой правок R4 и тест-планом R5 раздела пересмотра. Остальной план (Domain, `RunAgentCommand`, guard границы, тесты на явный уровень) действует.

### D4.1. Порядок правок

1. **Domain:** точки 1–5 (D2) — интерфейсы мапперов/провайдеров обоих модулей, `DynamicLoopSessionStateVo` (удалить константу и дефолт, снять `@techdebt`).
2. **Application:** точки 6–11 — `RunAgentCommand` (обязательный параметр + перенос), новое `MissingComplexityException`, guard в `OrchestrateChainCommandHandler`, PHPDoc `OrchestrateChainCommand`, отказы в Static/Conditional-стратегиях.
3. **Integration/Infrastructure:** точки 12–15 — реализации мапперов, `DynamicExecutionStrategy:59` (отказ; **:125 не трогать**), `ChainSessionWriter` (nullable-свойство + guard).
4. **Вызывающие сервисы:** правок нет (D2) — CLI уже передаёт уровень явно; ничего в `apps/console` не менять.
5. **Тесты:** D4.2–D4.3.
6. **Самопроверка (раздел 6 задачи):** поиск запасных значений (0 совпадений-подстановок; единственное допустимое `??` — resume-источник `DynamicExecutionStrategy:125`), `vendor/bin/phpunit`, `vendor/bin/psalm`, `make deptrac`, `php vendor/bin/todo-md validate TASK-refactor-orchestration-complexity-invariants --strict`, `make validate-todo`, `make md-links`.

Ориентиры для статического анализа: Psalm — избегать `PropertyNotSetInConstructor` (поэтому nullable-свойство с guard, а не неинициализированное typed-свойство); Deptrac — новых зависимостей нет, `MissingComplexityException` внутри своего модуля, Integration → чужой Application уже разрешён.

### D4.2. Новые тесты отказа

1. **Новый файл (путь фиксируется для критерия приёмки):**
   `tests/Unit/Common/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommandHandlerComplexityRequiredTest.php`
   Стиль — по образцу `tests/Unit/Infrastructure/Service/Chain/ChainSessionWriterResumeComplexityTest.php` (Arrange → expectException → Act, комментарий-инвариант в шапке). Сценарии:
   - `newStartWithoutComplexityThrowsBeforeAnyWork` — `OrchestrateChainCommand(chainName, task)` без уровня и без resumeDir → `MissingComplexityException`; моки провайдера и стратегии ожидают **ноль** вызовов (отказ раньше загрузки цепочки);
   - `resumeWithoutComplexityDelegatesToResume` — `resumeDir` задан, уровень `null` → делегирование в `resume()` (законный источник — сессия);
   - `newStartWithExplicitComplexityDelegatesToExecute` — явный уровень → делегирование в `execute()`.
2. **Переписывание `complexityDefaultsToC3`** (`tests/Unit/Application/UseCase/Command/RunAgent/RunAgentCommandHandlerTest.php:343`) → тест отказа `complexityIsRequired`: `expectException(\ArgumentCountError::class)`; конструирование `new RunAgentCommand(role: 'test', task: 'task')` без уровня. Успешный сценарий с явным уровнем уже есть — `complexityIsPassedToRoleProfileProvider` (:314), его ожидания не менять.
3. ~~**Should (защита прямых вызовов стратегий):** по одному тесту отказа `execute()` с `null`-уровнем → `LogicException` в `StaticExecutionStrategyTest`, `DynamicExecutionStrategyTest` и `ConditionalExecutionStrategyTest`~~ **Пересмотрено 2026-12-15: пункт отменён** — защиты и их тесты удаляются, not-null гарантирует тип параметра (R1, R5).

### D4.3. Тесты на переписывание (явный уровень вместо неявного дефолта)

Проверено скриптом по всем конструированиям DTO/VO в `tests/` (2026-12-14). **Фактический объём больше оценки «~40» из раздела 7 задачи: ~86 точек в ~15 файлах.** Ожидания успешных сценариев не менять: добавляемый явный уровень — `3` (прежний действовавший дефолт), кроме случаев, где тест уже проверяет конкретный уровень.

| Файл | Точки | Действие |
| :--- | :--- | :--- |
| `tests/Unit/Application/UseCase/Command/RunAgent/RunAgentCommandHandlerTest.php` | 15 конструирований без уровня (:77,:105,:130,:168,:184,:200,:221,:240,:253,:278,:306,:356,:384,:404,:427) | 14 — добавить `complexity: 3`; :343 (`complexityDefaultsToC3`) — переписать тестом отказа (D4.2.2) |
| `tests/Unit/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommandHandlerTest.php` | :65,:85,:133 — новые запуски; :107 — resume | трём добавить `complexity: 3`; **:133 (тест «no strategy») обязательно** — guard срабатывает раньше поиска стратегии; resume :107 оставить `null` |
| `tests/Unit/Application/Service/Chain/StaticExecutionStrategyTest.php` | :83,:121,:157,:194 — execute; :212 — resume-отказ | четырём добавить `complexity: 3`; :212 не трогать |
| `tests/Unit/Application/Service/Chain/DynamicExecutionStrategyTest.php` | 15 execute-конструирований (:114,:159,:204,:246,:284,:319,:365,:406,:448,:491,:535,:580,:630,:669,:890); 10 resume (:724,:786,:847,:948,:1006,:1065,:1125,:1186,:1248,:1312); 9 VO без уровня (:737,:805,:905,:963,:1022,:1081,:1142,:1204,:1264) | execute — `complexity: 3`; resume — оставить `null`; VO — добавить `complexity: 3` |
| `tests/Unit/Module/ChainDefinition/Application/Service/Chain/ConditionalExecutionStrategyTest.php` | :488,:568 | добавить `complexity: 3` |
| `tests/Integration/Application/UseCase/Command/OrchestrateChain/ConditionalChainIntegrationTest.php` | :151,:197,:232,:272,:303 — execute; :326 — resume-отказ | пяти добавить `complexity: 3`; :326 не трогать |
| `tests/Integration/Application/UseCase/Command/OrchestrateChain/DynamicChainIntegrationTest.php` | :130,:183,:220,:251 | добавить `complexity: 3` |
| `tests/Integration/Application/UseCase/Command/OrchestrateChain/StaticChainIntegrationTest.php` | :120,:169,:213,:257 — execute; :240 — resume-отказ | четырём добавить `complexity: 3`; :240 не трогать |
| `tests/Integration/Application/UseCase/Command/OrchestrateChain/TaskImplementChainIntegrationTest.php` | :264,:321 | добавить `complexity: 3` |
| `tests/Integration/Application/UseCase/Command/OrchestrateChain/ResumeDynamicChainIntegrationTest.php` | команды :150,:212,:257 — resume; VO :103,:188,:233 | команды оставить `null`; VO — добавить `complexity: 3` |
| `tests/Unit/Common/Module/ChainExecution/Integration/Service/ChainDefinition/ChainExecutionDefinitionMapperServiceTest.php` | :40 — `mapStaticChain` с 1 аргументом | передать уровень явно |
| `tests/Unit/Common/Module/DynamicLoop/Integration/Service/ChainDefinition/DynamicLoopDefinitionMapperServiceTest.php` | :47 — `map` с 1 аргументом | передать уровень явно |
| `tests/Unit/Domain/Service/Chain/Dynamic/ExecuteDynamicTurnServiceTest.php` | :419 — `complexity: DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY` | заменить константу литералом `3` (константа удаляется) |

**Не затрагиваются (проверено):** `OrchestrateCommandTest`, `RunCommandTest`, `AgentRunCommandProfileIntegrationTest` — CLI уже передаёт уровень явно (`'--complexity' => 'C3'` и резолвер), конструирований Application DTO без уровня в них нет; тесты модуля AgentRunner (`tests/Unit/Common/Module/AgentRunner/...`, `RunAgentServiceTest`) работают с другим DTO без поля complexity.

**Итого по объёму:** 39 новых запусков без уровня → явный `3`; 17 resume-конструирований остаются с `null` (законно); 15 `RunAgentCommand` (14 + 1 отказ); 12 `DynamicLoopSessionStateVo` → явный уровень; 2 вызова мапперов с 1 аргументом; 1 использование удаляемой константы.

---

## D5. Риски, допущения, блокеры

- **Массовые правки тестов (~86 точек, ~15 файлов) — только с подтверждения владельца** (раздел 7 задачи, AGENTS.md). Тимлиду подтвердить у владельца объём до старта реализации; запись «Старт работ по подтверждению владельца» в истории задачи покрывает старт проектирования, объём массовых правок тестов явно не фиксировался.
- **Порядок guard в handler:** отказ должен быть первым действием `__invoke()` (до `loadChainInfo()`). Побочный эффект: тест «no strategy» (`OrchestrateChainCommandHandlerTest:133`) без уровня теперь попадёт в guard раньше — лечится добавлением явного уровня (учтено в D4.3).
- **Перенос параметра `RunAgentCommand`:** проверено, что все производители используют именованные аргументы; бэкендеру при реализации повторно убедиться поиском (позиционных конструирований нет на 2026-12-14).
- **Resume-путь:** единственное законное `??` — `DynamicExecutionStrategy:125`; критерий приёмки раздела 5 прямо допускает это исключение. Поведение и формат session.json не меняются.
- **Внешнее поведение:** guard недостижим через CLI (резолвер гарантирует уровень для новых запусков после CLI-задачи) — коды выхода и тексты успешных сценариев не меняются. Отказы стратегий — защита прямых вызовов (тесты, будущие потребители).
- **Блокеров нет.** Смежная задача по находкам CLI-границы (D3.1) заводится тимлидом параллельно, очередность не важна (файлы не пересекаются).

## Проверки

- Поиск по инвентарю (раздел 6 задачи + `DEFAULT_COMPLEXITY`) — выполнен, результаты D2.
- Поиск производителей DTO/VO и вызовов мапперов с неявным уровнем — выполнен (скрипт по `src/`, `apps/`, `tests/`), результаты D1.4, D2, D4.3.
- Проверка `var/sessions` — выполнена (D3.2).
- `vendor/bin/phpunit`, `vendor/bin/psalm`, `make deptrac` — **не запускались**: этап проектирования не меняет код (исключение AGENTS.md для изменений только в документации). Прогонит бэкендер перед запросом ревью.

---

## Архитектурное ревью реализации (2026-12-15)

**Роль:** Архитектор Гэндальф
**Дата:** 2026-12-15 00:42
**Объект:** ветка `task/orchestration-complexity-invariants`, незакоммиченные изменения рабочей копии (28 изменённых файлов + 2 новых: `MissingComplexityException.php` и тест отказа по пути D4.2.1). Функциональное ревью Пуаро пройдено (APPROVE, отчёт `docs/agents/reports/code-reviewer-backend/2026-12-15_00-23_orchestration-complexity-invariants-review.md`, верификационный проход §11) — не дублировалось; настоящий проход отвечает на вопрос «соответствует ли реализация проекту» по пяти фокусам задания.
**Метод:** чтение полного диффа `src/`, независимый прогон Deptrac и полного PHPUnit, перегенерация дельты метрик (`coding-standard-metrics-review --base=HEAD`), проверка правил `depfile.yaml` (импорт из `prikotov/coding-standard`) глазами, поиск запасных значений по критерию приёмки раздела 5 задачи.

### Вердикт: ✅ APPROVE

Реализация буквально воспроизводит зафиксированную форму инварианта D1, границы слоёв и модулей соблюдены, ACL-контракты симметричны, защита от «тихих» вызовов усилена (не ослаблена), ограничения Won't Have не нарушены. Блокирующих и обязательных замечаний нет. Код ревью не менял (запрет задания соблюдён): в рабочем дереве добавлен только настоящий раздел отчёта.

### Фокус 1. Соответствие форме инварианта D1 — подтверждено

- **`RunAgentCommand`:** `public int $complexity` без default, перенесён сразу после `string $task` (до первого необязательного параметра — deprecation-пути PHP 8.4 нет). Производители проверены независимо: `RunCommand.php:111` — именованные аргументы; `AgentDtoMapper.php:43` конструирует DTO модуля AgentRunner (import проверен) — вне контракта. Отказ гарантирует язык (`\ArgumentCountError`), тест `complexityIsRequired` на месте.
- **`OrchestrateChainCommand`:** сигнатура `?int $complexity = null` не менялась; PHPDoc переписан на связку «guard в handler, null только для resume».
- **Guard границы Application:** первое действие `__invoke()` — до `loadChainInfo()` и `resolveStrategy()`. Предикат `resumeDir === null && complexity === null` — точное дополнение предиката диспетчеризации `resumeDir !== null`: «дыры» между проверкой и маршрутизацией нет, `execute()` достижим только с ненулевым уровнем. Текст отказа — дословно D1.1.
- **Стратегии:** `?? throw new LogicException(...)` с текстом D1.1 во всех трёх (`StaticExecutionStrategyService:45`, `ConditionalExecutionStrategyService:49`, `DynamicExecutionStrategy:58`); оправдывающие комментарии удалены. Это отказ-инвариант, не резервный вариант (запрет AGENTS.md не нарушен).
- **Инвентарь D2:** все 15 точек закрыты (сверено по диффу); константа `DEFAULT_COMPLEXITY` и её `@techdebt` удалены, дефолт конструктора VO удалён. Поиск по критерию приёмки (`grep -rnE "complexity = 3|complexity \?\? 3|\?\? DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY" src/Module/ChainExecution src/Module/DynamicLoop`) — **0 совпадений**; `DEFAULT_COMPLEXITY` в `src/`, `apps/`, `tests/` — 0 совпадений.

### Фокус 2. Границы слоёв — соблюдены

- **`MissingComplexityException`** — `final class … extends \InvalidArgumentException` в `ChainExecution/Application/Exception/` (свой модуль, свой слой), без зависимостей. Решение D1.1 (именованный наследник без категорийного интерфейса, которого в проекте нет) применено как зафиксировано; стандартизация категорий исключений остаётся кандидатом в отдельную задачу (D3.4).
- **Domain ничего не знает об Application:** imports всех пяти изменённых Domain-файлов — только Domain-типы своих модулей и ChainDefinition Domain VO (предсуществующий входной контракт ACL). Ссылок на guard, исключение или Application нет.
- **Deptrac прогнан независимо:** `Violations 0, Errors 0, Warnings 0, Allowed 1867` — числа совпадают с ревью Пуаро. Смысл зависимостей проверен по правилам `depfile.yaml`: `ApplicationCommandHandler → Application` (handler → исключение своего модуля) — разрешено; `Integration → Application` (`DynamicExecutionStrategy` → контракт `ExecutionStrategyInterface` ChainExecution) — разрешено и предсуществующее; `Infrastructure → DomainContract/DomainVo` (writer) — разрешено. Новых рёбер между слоями нет; одно ребро **удалено** (import VO из `DynamicExecutionStrategy`).
- **Ослаблений проверок нет:** в диффе нет новых `@psalm-suppress`/`@phpstan-ignore`/`phpcs:ignore`/`@`; `phpmd.baseline.xml`, `psalm.xml`, `depfile.yaml`, `composer.json` не менялись.

### Фокус 3. Симметрия ACL-контрактов — подтверждена

- `ChainExecutionDefinitionMapperService` реализует `ChainExecutionDefinitionMapperServiceInterface` (пустой наследник `ChainDefinitionProviderInterface`) + `ChainConfigMapperInterface`: все 4 сигнатуры (`loadStaticChainConfig`, `loadConditionalChainConfig`, `mapStaticChain`, `mapConditionalChain`) — обязательный `int $complexity` симметрично интерфейсам, `#[Override]` сохранены.
- `DynamicLoopDefinitionMapperService` реализует `DynamicLoopDefinitionMapperServiceInterface` (пустой наследник провайдера) + `DynamicLoopConfigMapperInterface`: обе сигнатуры симметричны.
- Наследующие интерфейсы прочитаны: собственных объявлений методов с дефолтами нет — «второго контракта», который мог бы разъехаться, не существует.
- `ExecutionStrategyInterface` (ADR-006) в диффе отсутствует — контракт стратегий не менялся, как и решено D1.3.

### Фокус 4. Долгосрочные последствия — защита усилена, скрытых связей нет

- **`ChainSessionWriter`:** `startSession()` устанавливает уровень (:70) до установки каталога (:75); `resumeSession()` валидирует 0–5 до присвоения. Единственная теоретическая «дыра» — `resumeSession()` бросает после установки `currentSessionDir` (:215) при `complexity === null`, потребитель перехватывает исключение и продолжает работу: раньше дефолт свойства молча записал бы C3 в session.json, теперь guard `writeSessionJson()` (:396) завершает работу с ошибкой. То есть nullable-свойство + guard **закрывают** последний путь тихой подстановки, а не открывают новый. Формулировка guard «No active session…» для этого теоретического пути слегка неточна (каталог уже установлен), но соответствует стилю слоя и зафиксирована D1.1 — принято.
- **Изоляция resume:** `DynamicExecutionStrategy::resume()` не тронут (`?? $state->getComplexity()`, :126); тесты приоритета «явная --complexity > session.json» не менялись; формат session.json не менялся (добавлен только guard, ключ `complexity` предсуществующий).
- **Межмодульной связи через исключение нет:** DynamicLoop использует `LogicException`, а не `MissingComplexityException` ChainExecution — границы модулей чисты (сознательное решение D1.1).
- **Остаточные кандидаты на будущее (не блокируют, приняты как решения проекта):** дубль текста отказа в трёх файлах (Пуаро R-2 — риск расхождения текста, кандидат на именованный источник); тестовый хелпер `setUpDynamicConfig(..., int $complexity = 3)` (R-6 — «тихий дефолт» только в тестовом коде, сделать обязательным при следующей правке файла); первая строка PHPDoc команды шире контракта (R-5, уточняется следующими абзацами). Заведение задач — за тимлидом, по образцу D3.1.

### Фокус 5. Ограничения Won't Have — соблюдены

- `git diff --stat -- apps/ config/` — пусто: CLI-команды, опции, коды выхода и конфигурация не тронуты; `watch-subagent.sh`, `RoleConfigVo::resolveCommandByComplexity()` не в диффе.
- Миграции старых сессий нет; массовых перемещений/переименований нет (два новых файла — ровно по путям D1.1/D4.2.1).
- Внешнее поведение не изменилось: guard недостижим через CLI (резолвер гарантирует `int` для нового запуска), полный PHPUnit прогнан независимо — **OK, 2101 тест, 7277 утверждений, 2 skipped** (числа совпадают с ревью Пуаро; ожидания успешных сценариев не менялись).

### Дельта метрик качества

Перегенерирована для этого рабочего дерева (`--base=HEAD`; прежняя дельта от 2026-12-07 относилась к другой задаче — ChainDefinition). Картина соответствует замыслу рефакторинга:

- **Ожидаемые локальные «регрессии» — цена guard'ов:** handler `loc +12`, `__invoke cc 2→4`, `ce 5→6` (новое ребро на исключение своего модуля); `writeSessionJson cc 8→9`, writer `loc +4`; `DynamicExecutionStrategy::execute loc +2`. Всё — в границах своих слоёв, пороги не задеты.
- **Улучшения связности:** `DynamicLoopSessionStateVo loc −14`, `ca 5→4` (писатель больше не ссылается на константу); `DynamicExecutionStrategy ce 18→17` (удалён import VO); Domain-интерфейсы `loc −1…−2`; cohesion ChainExecution вырос.
- **Оговорка по покрытию:** дельта `coverage.methods.percent −0.06` **не показательна** — сборщик метрик прогнал частичный набор (1752 теста, «PHPUnit failed, using coverage from completed tests») в своей среде; авторитетный полный прогон в рабочем дереве зелёный (2101/2101, выполнен независимо). На вердикт не влияет.

### Чек-лист архитектурного ревью

- [x] Конвенции и архитектурные правила прочитаны (DTO, VO, UseCase/CommandHandler, exception; правила `depfile.yaml`)
- [x] Логика и зависимости в границах своих слоёв и модулей (Deptrac 0 + проверка смысла глазами)
- [x] Доменное поведение на своём месте (Domain не знает о guard; отказ — на границе Application)
- [x] Контракты и обратная совместимость не сломаны (ACL симметричен; ADR-006 не тронут; CLI не тронут)
- [x] Ослаблений проверок качества нет
- [x] Дельта метрик изучена (перегенерирована; оговорка по покрытию выше)
- [x] DI/конфигурация не затрагивались (ADR-012 не применим)
- [x] Новое архитектурное решение не появлялось — форма инварианта зафиксирована в D1 настоящего отчёта до реализации; отдельный ADR не требуется (новых паттернов нет)

### Допущения и остаток

- Ревью проведено по **незакоммиченной** рабочей копии; после кодового коммита дифф должен остаться идентичным (при отсутствии новых правок повторный проход не требуется).
- Процессные условия Пуаро P-1 (маркер `.make-check.json` на кодовом коммите) и P-2 (отметка пунктов 2–4 плана и DoD, перевод задачи в `done`) остаются за исполнителем — к коду замечаний нет.
- Смежные задачи-кандидаты (стандартизация категорий исключений; находки CLI-границы D3.1; R-2/R-6) заводятся тимлидом отдельно — в объём этой задачи не входят.

**Итог: APPROVE.** Реализация соответствует проекту D1–D4, Конвенциям и границам слоёв; инвариант «сложность задаётся явно» теперь проверяем средствами языка и ранними отказами, а не договорённостью.

---

## Пересмотр D1.1 (2026-12-15, по директиве владельца)

**Роль:** Архитектор Гэндальф
**Дата:** 2026-12-15 12:01
**Объект:** текущая реализация в ветке `task/orchestration-complexity-invariants` (HEAD `091b7004`, PR https://github.com/prikotov/task-orchestrator/pull/575, не слит); строки ниже указаны для этого HEAD.
**Директива владельца (дословный смысл):** «для гарантии "уровень задан" нужно выставить поле not null и не городить лишний код». Рантайм-защиты `?? throw new LogicException(...)` в трёх стратегиях — лишний код: если контракт ниже границы Application типизирован `int`, защиты не нужны, тип гарантирует сам.

Нумерация R1–R7 — подразделы настоящего пересмотра (не находки ревью Пуаро «R-1/R-2/…»). Раздел замещает помеченные пункты D1.1/D2/D4; архитектурное ревью реализации от 2026-12-15 (выше) относилось к доредакционной форме и после пересмотра требует повторного прохода по новой реализации. Повторный проход выполнен — раздел [«Архитектурное ревью пересмотра (2026-12-15)»](#архитектурное-ревью-пересмотра-2026-12-15) в конце отчёта (вердикт APPROVE).

### R1. Выбранная форма: обязательный not-null параметр `execute()`

В PHP «выставить not null» для контракта ниже границы Application выражается **обязательным параметром без default и без nullable**: `int $complexity` в `ExecutionStrategyInterface::execute()`. Уровень резолвится один раз в handler'е (после guard'а) и передаётся стратегиям типизированным аргументом. Рантайм-защиты в стратегиях исчезают: вызов без уровня невозможен (`\ArgumentCountError`), вызов с `null` невозможен (`\TypeError`) — гарантия уровня языка, как у `RunAgentCommand` (D1.1, без изменений).

**Контракт (ChainExecution/Application/Contract):**

```php
interface ExecutionStrategyInterface
{
    /**
     * Выполняет цепочку с нуля.
     *
     * $complexity — уровень, резолвнутый OrchestrateChainCommandHandler'ом
     * после guard'а границы Application; ниже границы not-null гарантирует тип.
     */
    public function execute(ExecutionChainInfoVo $chainInfo, OrchestrateChainCommand $command, int $complexity): OrchestrateChainResultDto;

    // resume() и supports() — без изменений.
}
```

Позиция параметра — третья (дописывание в конец): все параметры обязательные, deprecation-путей PHP 8.4 нет; дифф минимален. Пустые наследники `StaticExecutionStrategyServiceInterface`/`ConditionalExecutionStrategyServiceInterface` собственных объявлений не содержат — правятся только реализации.

**Handler — guard остаётся первым действием, диспетчеризация передаёт уровень:**

```php
if ($command->resumeDir === null && $command->complexity === null) {
    throw new MissingComplexityException(
        'Complexity is required for a new chain start: expected integer 0-5 (C0-C5); null is allowed only for resume.',
    );
}

$chainInfo = $this->chainProvider->loadChainInfo($command->chainName);
$strategy = $this->resolveStrategy($chainInfo);

return $command->resumeDir !== null
    ? $strategy->resume($chainInfo, $command)
    : $strategy->execute($chainInfo, $command, $command->complexity);
```

Guard и текст `MissingComplexityException` — без изменений (владелец подтвердил: «Application слой требует уровень»). В execute-ветке `$command->complexity` доказуемо `int`: guard отклонил связку `resumeDir === null && complexity === null`, а ветка выбирается при `resumeDir === null`. Дополнительного рантайм-кода (assert/повторный if) не нужно.

**Проверка анализатором (выполнена, без правок кода проекта):** точная реплика формы (final readonly DTO, guard первым действием, `loadChainInfo()` + приватный `resolveStrategy()` между guard'ом и диспетчеризацией, тернарник) прогнана проектным Psalm 6.21.4 на черновом стенде во временном каталоге — **ошибок nullable-аргумента нет**: Psalm сохраняет сужение readonly-свойства через вызовы и корректно согласует отрицание конъюнкции guard'а с условием ветки. Запасная форма (захват `$complexity = $command->complexity;` в локальную переменную до guard'а) также проверена и проходит — она не добавляет рантайм-кода и применяется, только если будущая версия Psalm потеряет сужение. Рантайм-корректность от анализатора не зависит: даже при потере сужения передача `null` в `int`-параметр невозможна физически (TypeError на границе вызова).

**Стратегии — используют параметр, защит нет:**

- `StaticExecutionStrategyService::execute()` / `ConditionalExecutionStrategyService::execute()`: в вызове провайдера `$command->complexity ?? throw new LogicException(...)` → `$complexity` (параметр).
- `DynamicExecutionStrategy::execute()`: локальное присваивание `$complexity = $command->complexity ?? throw ...` удаляется целиком — параметр `$complexity` используется напрямую (`loadDynamicChainConfig`, `startSession`).
- `use LogicException;` во всех трёх остаётся: законные отказы resume-путей (`Static chain does not support resume.`, `Conditional chain does not support resume.`, `Failed to resume session from: ...`) не затрагиваются.
- **resume() не меняется:** сигнатура двухпараметрическая, `DynamicExecutionStrategy`resume-источник `$command->complexity ?? $state->getComplexity()` (ныне :126, после удаления guard'а сместится на ~:123) — законный источник по критерию приёмки раздела 5 задачи.

**ChainSessionWriter — без изменений (проверен по тому же принципу владельца).** `?int $complexity = null` + guard в `writeSessionJson()` (:396) здесь **оправдан**: writer — stateful Infrastructure-сервис с легитимным временным состоянием «сессия ещё не начата»; `null` — не «не задано для нового запуска», а фаза жизненного цикла, как `currentSessionDir === null` в существующем `assertActiveSession()` (:303). Оба установщика уровня — `startSession()` (:70) и `resumeSession()` (:237) — вызываются до любой записи session.json; guard недостижим в штатных путях и закрывает теоретическую дыру resume-ошибки (каталог установлен, уровень — нет), то есть является lifecycle-проверкой в стиле слоя, а не избыточной инвариант-защитой. Выразить not-null без усложнения нельзя: неинициализированное typed-свойство даёт `PropertyNotSetInConstructor` (psalm.xml подавляет его только для `*Model.php`) и неконтролируемый `\Error` при доступе; сентинел (`-1`) — замаскированный запасной вариант, запрещён инвариантом задачи. Оставляем как реализовано.

### R2. Отклонённые варианты (по Конвенциям; практика существующего кода — не аргумент, решение владельца)

1. **Оставить `?? throw new LogicException(...)` (текущая реализация).** Отклонено директивой: при типизированном not-null контракте защита — лишний код. Дополнительно исчезает дубль текста отказа в трёх файлах (риск расхождения текстов, находка Пуаро R-2 доредакционного ревью). Голые `LogicException` в других местах кода (отказы resume, «no strategy») — не прецедент для инвариант-защит: это отказы неподдерживаемых операций и диспетчеризации, они остаются.
2. **Убрать защиты без смены сигнатуры** (стратегии читают `$command->complexity` напрямую). Невозможно без ослабления проверок: провайдеры требуют `int`, Psalm даст `PossiblyNullArgument` (стратегия не знает о guard'е handler'а); suppress запрещён. `assert()` — всё равно рантайм-код, директиве не соответствует.
3. **Тип-обёртка (VO/enum) для уровня.** Отклонено конвенцией DTO (публичные Application DTO не содержат доменные VO; enum потянул бы CLI-резолвер — правки CLI запрещены Won't Have). Без изменений относительно D1.3.
4. **Разделение контрактов Start/Resume (два DTO).** Отклонено: правки CLI запрещены Won't Have; внутреннее разделение переписало бы контракт стратегий и десятки тестов непропорционально инварианту. Без изменений относительно D1.3.
5. **Перенос guard'а после `loadChainInfo()` ради «естественного» сужения типа.** Нарушает Must Have задачи (отказ до загрузки конфигурации цепочки и до запуска агента). Не требуется: сужение проверено анализатором (R1).
6. **Параметр вторым (перед `$command`).** Допустимо типами, но увеличивает дифф позиционных вызовов в тестах без выгоды; выбрано дописывание в конец.

### R3. ADR-006: дополнение к контракту (обязательно)

ADR-006 фиксирует контракт `execute(ChainDefinitionVo $chain, OrchestrateChainCommand $command)` — пересмотр меняет сигнатуру, оставлять ADR без правки нельзя (расхождение документа и контракта). Применяется принятая в проекте практика дополнений (образец — ADR-012 «Принято (дополнено 2026-06-25…)»):

- строка «Статус»: `Принято (дополнено 2026-12-15: обязательный int $complexity в execute())`;
- датированный блок «Дополнение (2026-12-15)» с актуальной сигнатурой (R1) и мотивировкой: инвариант «новый запуск ⇒ уровень задан» охраняется guard'ом границы Application, ниже границы not-null гарантирует тип; рантайм-защиты стратегий удалены по директиве владельца; resume-контракт не менялся (уровень из состояния сессии — законный источник);
- исходный сниппет контракта сохраняется как история; в дополнении зафиксировано фактическое имя `ExecutionChainInfoVo` (переименование при реализации, de facto уже расходилось с текстом ADR).

Паттерн «Стратегия + Композиция», диспетчеризация через `supports()`, симметрия resume — не меняются; новый ADR не требуется (направление решения то же, уточняется контракт). `docs/guide/architecture.md` сигнатуру `execute()` не приводит (проверено поиском) — правок не требует.

### R4. Обновлённая карта правок (файл:строка → действие; HEAD `091b7004`)

Замещает точки 9, 10, 14 инвентаря D2 и соответствующие шаги D4.1. Остальные точки D2 (1–8, 11–13, 15) уже реализованы и не меняются.

**Код:**

| # | Файл:строка | Действие |
| :--- | :--- | :--- |
| R4.1 | `src/Module/ChainExecution/Application/Contract/Chain/ExecutionStrategyInterface.php:27` | добавить `int $complexity` третьим параметром `execute()`; PHPDoc (:24–26) — уровень резолвится handler'ом, not-null гарантирует тип |
| R4.2 | `src/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommandHandler.php:54` | `$strategy->execute($chainInfo, $command)` → `$strategy->execute($chainInfo, $command, $command->complexity)`; PHPDoc (:32–38) — дополнить: уровень передаётся в execute() типизированным аргументом. Guard (:43–47) и текст исключения — без изменений |
| R4.3 | `src/Module/ChainExecution/Application/Service/Chain/StaticExecutionStrategyService.php:41,45–47` | сигнатура `execute(..., int $complexity)`; в вызове `loadStaticChainConfig` — `$complexity` вместо `$command->complexity ?? throw ...` |
| R4.4 | `src/Module/ChainExecution/Application/Service/Chain/ConditionalExecutionStrategyService.php:45,49–51` | аналогично R4.3 (`loadConditionalChainConfig`) |
| R4.5 | `src/Module/DynamicLoop/Integration/Service/ChainExecution/DynamicExecutionStrategy.php:56,58–60` | сигнатура `execute(..., int $complexity)`; удалить присваивание `$complexity = $command->complexity ?? throw ...` — параметр используется напрямую. **resume() и источник :126 не трогать** (после правки сместится на ~:123) |
| R4.6 | `src/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommand.php` (PHPDoc поля `complexity`) | дополнить: в execute()-пути стратегии получают уровень явным `int`-параметром от handler'а; поле команды остаётся транспортом CLI и источником resume-override. Сигнатуру не менять |
| R4.7 | `docs/adr/006-execution-strategy-composition.md` | дополнение по R3 (статус + датированный блок) |

**Не меняется:** guard границы и `MissingComplexityException`; `RunAgentCommand` и Domain/Integration-сигнатуры мапперов/провайдеров; `DynamicLoopSessionStateVo`; `ChainSessionWriter` (R1); все CLI-файлы (`apps/`); resume-пути и формат session.json.

**Тесты (удаляется):**

| # | Файл:строка | Действие |
| :--- | :--- | :--- |
| R4.8 | `tests/Unit/Application/Service/Chain/StaticExecutionStrategyTest.php:245–260` | удалить тест `executeWithoutComplexityThrowsBeforeProviderCall` (вместе с `#[Test]`) |
| R4.9 | `tests/Unit/Application/Service/Chain/DynamicExecutionStrategyTest.php:721–739` | удалить тест `executeWithoutComplexityThrowsBeforeProviderCall` (вместе с `#[Test]`) |
| R4.10 | `tests/Unit/Module/ChainDefinition/Application/Service/Chain/ConditionalExecutionStrategyTest.php:483–499` | удалить тест `testExecuteWithoutComplexityThrowsBeforeProviderCall` вместе с заголовком секции «execute() — complexity invariant» |

Импорты `use LogicException;` в этих тестах остаются — используются resume-тестами отказов (проверено).

**Тесты (правится):** третий аргумент `complexity:` во все вызовы `$this->strategy->execute(...)` — **31 точка**; значение равно уровню в команде этого же теста (обычно `3`; `4` — где тест проверяет передачу 4; `2` — Conditional :107). Вызовы через handler/CLI (интеграционные тесты, `OrchestrateChainCommandHandlerTest`, `OrchestrateChainCommandHandlerComplexityRequiredTest`) сигнатурно не затрагиваются: PHPUnit-моки `ExecutionStrategyInterface` генерируются под новую сигнатуру автоматически, `method('execute')` без `with()` продолжает работать.

| Файл | Точки вызова execute() | Аргумент |
| :--- | :--- | :--- |
| `tests/Unit/Application/Service/Chain/StaticExecutionStrategyTest.php` | :83, :122, :159, :197, :238 (5) | `3`, кроме :238 → `4` |
| `tests/Unit/Application/Service/Chain/DynamicExecutionStrategyTest.php` | :112, :158, :204, :247, :286, :322, :369, :411, :454, :498, :543, :589, :640, :680, :711, :924 (16) | `3`, кроме :711 → `4` |
| `tests/Unit/Module/ChainDefinition/Application/Service/Chain/ConditionalExecutionStrategyTest.php` | :107, :146, :198, :244, :306, :356, :401, :440, :477, :539 (10) | `3`, кроме :107 → `2` |

### R5. Обновлённый тест-план (замещает D4.2.3; D4.2.1–D4.2.2 и D4.3 действуют)

1. **Тест границы (Must Have) — остаётся**, путь без изменений: `tests/Unit/Common/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommandHandlerComplexityRequiredTest.php`. Три сценария действуют; сценарий `newStartWithExplicitComplexityDelegatesToExecute` (:80–97) **усилить**: ожидание `execute()` задать с `with()` по третьему аргументу — уровню `3` (например `->with(self::isInstanceOf(ExecutionChainInfoVo::class), self::isInstanceOf(OrchestrateChainCommand::class), 3)`). Это заменяет удалённые guard-тесты стратегий проверкой «стратегия получает резолвнутый not-null уровень от handler'а» — инвариант тестируется на границе, где он и живёт.
2. **Guard-тесты стратегий (Should) — удаляются** (R4.8–R4.10): защита прямых вызовов теперь уровня языка (`\ArgumentCountError`/`\TypeError`), тестировать гарантию компилятора не нужно — тот же принцип, что у `RunAgentCommand` (тест `complexityIsRequired` проверяет отказ конструирования DTO, а не работу защит).
3. **Успешные сценарии стратегий** — ожидания не менять; добавить третий аргумент по таблице R4. Провайдерские ожидания `->with(name, level)` уже проверяют доставку уровня — после правки они сторожат передачу параметра, а не поля команды.
4. **D4.3 (явный уровень в конструированиях DTO/VO) — без изменений**: все конструирования уже несут явный уровень после первой реализации; resume-конструирования сохраняют законный `null`.
5. **Регрессия:** полный PHPUnit, Psalm, Deptrac — обязательны перед повторным ревью (изменение публичного контракта Application).

### R6. Проверка Won't Have и критериев приёмки

- **CLI не трогаем:** `?int $complexity = null` в `OrchestrateChainCommand` остаётся — для resume CLI передаёт `null`, неустранимо без правок CLI (запрещено). CLI конструирует только команду и не вызывает стратегии напрямую — новый параметр `execute()` его не касается. `apps/` — ноль правок. ✔
- **Resume не меняется:** сигнатура `resume()` двухпараметрическая; `?? $state->getComplexity()` остаётся единственным законным `??` (критерий приёмки раздела 5; строка сместится :126 → ~:123 — поисковый критерий по образцу, не по номеру строки). ✔
- **Формат session.json и `ChainSessionWriter` не меняются.** ✔
- **Внешнее поведение успешных сценариев не меняется:** провайдеры получают тот же int, что и раньше (резолв handler'а совпадает с полем команды для новых запусков); коды выхода и тексты CLI не затрагиваются. ✔
- **Поиск запасных значений (раздел 6 задачи):** после правки по-прежнему 0 подстановок; удалённые защиты не были подстановками и их удаление критерий не нарушает. ✔
- **Массовых перемещений/переименований нет.** ✔

### R7. Дельта объёма, риски, процесс

**Дельта относительно текущей реализации ветки:**

- **Удаляется:** 3 рантайм-защиты `?? throw new LogicException(...)` (Static :45–47, Conditional :49–51, Dynamic :58–60) вместе с дублем текста отказа; 3 guard-теста стратегий (~50 строк).
- **Добавляется:** обязательный `int $complexity` в 4 сигнатурах (интерфейс + 3 стратегии); передача аргумента в handler'е (1 строка); третий аргумент в 31 тестовом вызове; усиление `with()` в тесте границы; PHPDoc-уточнения (интерфейс, handler, команда); дополнение ADR-006.
- **Не меняется:** guard границы + `MissingComplexityException`, `RunAgentCommand`, Domain/Integration-сигнатуры мапперов/провайдеров, VO, `ChainSessionWriter`, resume, CLI.
- **Итог:** исполняемого кода становится меньше (защиты и их тесты уходят, добавляется только тип в контракте); инвариант ниже границы становится проверяемым средствами языка — ровно директива владельца. Оценка сложности задачи C3 не пересматривается (объём пересмотра меньше первичной реализации).

**Риски:**

- Сужение readonly-свойства в handler'е — поведение Psalm, проверенное на точной реплике (6.21.4); при будущей потере сужения запасная форма — захват в локальную переменную до guard'а (R1), без рантайм-кода. Рантайм-гарантия от анализатора не зависит.
- Смена публичного контракта Application (`ExecutionStrategyInterface`) — все реализации в репозитории перечислены (3 стратегии, проверено поиском `implements ExecutionStrategyInterface`); внешних потребителей библиотеки контракт касается как любой refactor сигнатур — фиксируется в CHANGELOG при релизе.
- Тестовые вызовы позиционные — пропуск третьего аргумента даст `\ArgumentCountError` на прогоне (быстро обнаруживается), тихих путей нет.

**Процесс (блокеров нет, решение за тимлидом):** задача уже переведена в `done` и перенесена в `todo/done/`, PR https://github.com/prikotov/task-orchestrator/pull/575 не слит. Пересмотр — новая реализация поверх текущей ветки: тимлиду решить, переоткрывать эту задачу или оформить доработку в рамках того же PR до апрува; после правок бэкендера обязательны повторные функциональное и архитектурное ревью (прежние APPROVE относились к доредакционной форме). Код в рамках настоящего пересмотра не менялся, коммитов нет.

**Проверки этапа пересмотра:** поиск реализаций/вызовов `execute()` и guard-тестов по `src/`, `apps/`, `tests/` — выполнен (карта R4); форма handler'а верифицирована проектным Psalm 6.21.4 на черновом стенде вне репозитория (ошибок nullable-аргумента нет). PHPUnit/Psalm/Deptrac по проекту не запускались: изменения только в документации (исключение AGENTS.md); прогонит бэкендер после реализации пересмотра.

---

## Архитектурное ревью пересмотра (2026-12-15)

**Роль:** Архитектор Гэндальф
**Дата:** 2026-12-15 12:31
**Объект:** ветка `task/orchestration-complexity-invariants`, незакоммиченные изменения рабочей копии поверх HEAD `091b7004` — реализация пересмотра R1–R7 (6 файлов `src/`: контракт `ExecutionStrategyInterface`, handler, команда, Static/Conditional-стратегии, `DynamicExecutionStrategy`; 4 тестовых файла; дополнение ADR-006; переоткрытие задачи `todo/done/` → `todo/`).
**Задача:** TASK-refactor-orchestration-complexity-invariants
**PR:** https://github.com/prikotov/task-orchestrator/pull/575 (не слит)
**Функциональное ревью пересмотра:** Пуаро APPROVE — `docs/agents/reports/code-reviewer-backend/2026-12-15_12-22_orchestration-complexity-invariants-review-revision.md`. Его проверки (PHPUnit 2098/2098, Psalm 0, PHPStan 0, PHPMD 0, PHPCS, md-links, validate-todo) не дублировались; настоящий проход отвечает на вопрос «соответствует ли реализация пересмотра проекту» по пяти фокусам задания.
**Метод:** чтение полного диффа `src/` и ADR-006, сверка с R1–R7 и полными текстами контракта/handler'а/стратегий; независимый прогон Deptrac; перегенерация дельты метрик (`vendor/bin/coding-standard-metrics-review --base=HEAD`); поиск запасных значений, новых подавлений, реализаций контракта и путей вызова `execute()`; проверка DI-обвязки стратегий (`src/Kernel.php`, module `Resource/config/services.yaml`); чтение применимых Конвенций (Application/Integration-слои, DTO, Service) и ADR-006/008/010.

### Вердикт: ✅ APPROVE

Реализация буквально воспроизводит пересмотр R1–R7: not-null ниже границы Application гарантируется типом, guard границы — единственный, рантайм-защит нет; контракт ADR-006 эволюционировал согласованно с дополнением; границы слоёв и модулей не нарушены, новых зависимостей нет; общая форма инварианта непротиворечива; Won't Have соблюдён. Блокирующих и обязательных замечаний нет. Код ревью не менял (запрет задания соблюдён): в рабочем дереве добавлен только настоящий раздел отчёта и навигационная ссылка на него в шапке раздела пересмотра.

### Фокус 1. Соответствие форме R1 — подтверждено

- **Контракт:** `ExecutionStrategyInterface::execute()` — третий параметр `int $complexity`, обязательный, без default, без nullable; PHPDoc фиксирует источник («резолвнутый handler'ом после guard'а») и границу гарантии («ниже границы not-null гарантирует тип»). Позиция — дописывание в конец, все параметры обязательные: deprecation-путей PHP 8.4 нет. Пустые наследники `StaticExecutionStrategyServiceInterface`/`ConditionalExecutionStrategyServiceInterface` собственных объявлений не содержат (прочитаны полностью) — «второго контракта», который мог бы разъехаться, нет.
- **Guard-единственный на границе:** первое действие `OrchestrateChainCommandHandler::__invoke()` — предикат `resumeDir === null && complexity === null` и текст `MissingComplexityException` дословно прежние, отказ до `loadChainInfo()` и `resolveStrategy()`. Ниже границы рантайм-защит нет: `grep "complexity ?? throw" src/ apps/` — 0; `DEFAULT_COMPLEXITY` — 0; поисковый критерий приёмки раздела 6 задачи (`complexity = 3|complexity ?? 3|?? DEFAULT_COMPLEXITY`) — 0. Три стратегии используют параметр напрямую: Static/Conditional — в вызове провайдера, Dynamic — в `loadDynamicChainConfig()` и `startSession()`; локальное присваивание с защитой удалено целиком.
- **Окно между guard'ом и вызовом невозможно:** команда `final readonly`, мутировать `complexity` нельзя; предикат guard'а — точное отрицание условия resume-ветки, execute-ветка достижима только с `int`. Дополнительного рантайм-кода (assert/повторный if) в handler'е нет — как и решено R1. Psalm-сужение подтверждено функциональным ревью (0 ошибок, без suppress); запасная форма R1 (локальная переменная) не понадобилась.
- **`use LogicException;` сохранён обоснованно:** во всех трёх стратегиях остались законные отказы resume-путей и диспетчеризации («no strategy») — это отказы неподдерживаемых операций, не инвариант-защиты (разграничение R2.1 соблюдено).
- **`ChainSessionWriter` не тронут** (файла нет в диффе): `?int $complexity = null` + guard `writeSessionJson()` — lifecycle-проверка stateful Infrastructure-сервиса, оправданная R1; не является рантайм-защитой инварианта нового запуска.

### Фокус 2. Контракт ADR-006 и будущие потребители — согласовано

- **Дополнение ADR-006 выполнено по принятой практике** (образец ADR-012): строка «Статус» и «Дата» с пометкой дополнения, датированный блок в «Обосновании» с якорем, отдельный раздел «Дополнение 2026-12-15» (контекст, актуальный контракт, мотивировка). Актуальная сигнатура в сниппете совпадает с кодом один в один (включая `resume()`/`supports()`); фактическое имя `ExecutionChainInfoVo` зафиксировано, исходный сниппет с `ChainDefinitionVo` сохранён как история. Паттерн «Стратегия + Композиция», диспетчеризация через `supports()`, симметрия resume — не менялись; новый ADR не требуется (уточнение контракта в рамках того же решения). `docs/guide/architecture.md` приводит `execute()` без сигнатуры (:138) — правок не требует; иные упоминания контракта в `docs/` — исторические отчёты/исследования, не живые контракты.
- **Плагинные стратегии (будущие потребители):** обвязка проверена — `Kernel::registerForAutoconfiguration(ExecutionStrategyInterface::class)` навешивает тег `orchestrator.execution_strategy`, handler получает `!tagged_iterator orchestrator.execution_strategy` (`ChainExecution/Resource/config/services.yaml`). Новая реализация контракта автоматически обнаруживается и получает уровень от handler'а типизированным аргументом; несоответствие сигнатуре реализации — ошибка наследования PHP на этапе загрузки контейнера, тихих путей нет. DI-конфигурация в диффе не менялась (ADR-012 не затронут).
- **Скрытых связей нет:** execute-путь стратегий больше не читает `$command->complexity` — единственная точка доставки уровня в стратегию теперь параметр `execute()`; поле команды осталось транспортом CLI и источником resume-override (законное `??` только в `DynamicExecutionStrategy::resume()` :126). Зависимость «стратегия знает о guard'е handler'а» (текст отказа ссылался на handler) удалена вместе с защитами — контракт стал чище. Реализаций контракта в репозитории ровно 3 (поиск `implements`), наследников handler'а нет, динамических вызовов (`call_user_func`/Reflection по `execute`) нет — подтверждено независимо, совпадает с §8 Пуаро.
- **ADR-008 (общее ядро):** принцип «новая стратегия = дочерний интерфейс + реализация, нулевые изменения существующих интерфейсов» относится к контракту данных цепочки (`ChainDefinitionInterface`), а не к сигнатуре `execute()`; разовая эволюция контракта стратегии зафиксирована дополнением ADR-006 — расхождения нет.
- **Внешняя совместимость:** смена сигнатуры публичного Application-контракта — breaking для внешних реализаций; осознанное решение R7, фиксируется в CHANGELOG при релизе (практика проекта — `docs/git-workflow/release.md`: CHANGELOG обновляется в `release/x.y.z`). Остаточное обязательство релиза, не блокер PR; в текущем `CHANGELOG.md` записи этой задачи нет и не должно быть до релиза.

### Фокус 3. Границы слоёв после переноса — соблюдены

- **Дифф не касается Domain и Infrastructure:** изменены только Application (ChainExecution) и Integration (DynamicLoop) файлы `src/`. Зависимостей «вверх» не появилось: handler (`ApplicationCommandHandler`) → контракт/исключение своего Application — разрешено правилами `depfile.yaml`; стратегии Application → `DomainContract` (провайдеры) — вниз; `DynamicExecutionStrategy` (Integration DynamicLoop) → контракт ChainExecution Application — разрешено (`Integration → Application`) и предсуществующее.
- **Расположение контракта корректно:** `Application/Contract/Chain/` — не `Service\`, поэтому `ServiceContractDependencyRule` (проверен по коду правила: считает сервисами только интерфейсы под `Service\`) не трактует межмодульную реализацию как cross-module сервис; docblock интерфейса это объясняет. Переездов не было.
- **Deptrac прогнан независимо:** `Violations 0, Skipped 0, Errors 0, Warnings 0, Allowed 1867, Uncovered 216` — совпадает с функциональным ревью. Новых рёбер между слоями/модулями нет; сигнатурное изменение не добавляет импортов (тип `int` — скаляр).
- **Ослаблений проверок нет:** в диффе нет новых `@psalm-suppress`/`@phpstan-ignore`/`phpcs:ignore`/`@`/baseline; `psalm.xml`, `phpmd.baseline.xml`, `depfile.yaml`, `composer.json` не менялись. Существующий `phpcs:ignore` в handler'е (CommandHandlerReturnType) — предсуществующий, с ссылкой на техдолг-задачу, в дифф не входит.

### Фокус 4. Целостность общей формы инварианта — единая непротиворечивая система

- **`RunAgentCommand` (resume не существует):** `public int $complexity` без default, сразу после `string $task` и до первого необязательного параметра — отказ гарантирует язык (`\ArgumentCountError`), тест `complexityIsRequired` пиннит отсутствие default. Без изменений относительно D1.1.
- **`OrchestrateChainCommand` (resume законен):** `?int $complexity = null` сохранён; `null` законен только при resume; guard handler'а — ранний отказ до любого I/O. PHPDoc поля дополнен абзацем про execute-путь (уровень идёт `int`-параметром, поле остаётся транспортом CLI и источником resume-override) — противоречий с PHPDoc handler'а, контракта и ADR-006 нет, формулировки взаимно согласованы.
- **Типизированный поток ниже границы:** обязательный `int` в `execute()` → обязательные `int`-сигнатуры провайдеров/мапперов Domain/Integration (все 35 объявлений `int $complexity` в `src/` обязательные и не-nullable, подтверждено поиском независимо; единственные два `?int` — lifecycle-свойство writer'а и транспорт команды). Различие форм (обязательный параметр DTO vs nullable + guard) обосновано наличием/отсутствием resume — система непротиворечива: «не задано» физически не может пройти ниже границы Application ни в одном из трёх путей (новый запуск цепочки, resume, запуск одного агента).
- **Наблюдения Пуаро O-1/O-2** (тесты стратегий не различают параметр и поле команды; отсутствие default в `execute()` не закреплено reflection-пином) — архитектурно принимаю как остаточные риски, не отклонения: контракт типизирован, регресс «вернуть default» отлавливается ревью и статическим анализом использования, а не тестами. Reflection-пин (параметр без default и не nullable) — дешёвое будущее усиление без правок исполняемого кода; решение о заведении — за тимлидом. Наблюдения O-3/O-4 (inline-указатель в историческом сниппете ADR; формулировка «резолвнутый guard'ом») — точность документации, не влияют на контракт; поддерживаю как необязательные.

### Фокус 5. Won't Have — соблюдён

- `git diff --stat -- apps/ config/ bin/` — пусто: CLI-команды, опции, коды выхода, конфигурация не тронуты.
- **Resume не тронут:** сигнатура `resume()` двухпараметрическая во всех стратегиях; единственный дифф-хунк `DynamicExecutionStrategy` — только `execute()`; resume-источник `$command->complexity ?? $state->getComplexity()` (:126) без изменений (прогноз смещения на ~:123 не реализовался — удаление присваивания компенсировано многострочной сигнатурой; критерий приёмки по образцу, не по номеру строки, выполнен).
- **`ChainSessionWriter` не тронут**, формат session.json не менялся (Infrastructure-файлов в диффе нет).
- Массовых перемещений/переименований в `src/` нет; перенос файла задачи `todo/done/` → `todo/` — процессное переоткрытие (R7, P-2 Пуаро), не архитектурное изменение.

### Дельта метрик качества

Перегенерирована для текущего рабочего дерева (`--base=HEAD`, дельта только пересмотра; прежняя дельта от 00:37 относилась к доредакционной форме). Картина соответствует замыслу:

- **Формальные «регрессии» — цена оформления, не усложнения:** 10 изменений, все — физический `loc` (+1…+7): многострочные сигнатуры `execute()` (интерфейс +7, Static/Conditional +1 каждая) и PHPDoc (команда +4, handler +3). Метрики сложности (`cc`, `wmc`) и связности (`ce`, `ca`, lcom) не изменились ни у одного класса/метода; новых зависимостей нет. `DynamicExecutionStrategy::execute` — `loc` без изменений (−3 строки защиты компенсированы +4 строками сигнатуры). Исполняемой логики стало меньше (три `?? throw` и локальное присваивание удалены), физические строки слегка выросли за счёт формата и документации — расхождения с R7 нет.
- **Оговорка по покрытию:** дельта `coverage.lines.percent −0.03` не показательна — сборщик метрик прогнал частичный набор в своём worktree (1758 тестов, 90 предупреждений «not a valid target for code coverage» для Console-тестов, «PHPUnit failed, using coverage from completed tests»); авторитетный полный прогон — у Пуаро (2098/2098, OK). На вердикт не влияет.
- Пороги не задеты; подавлений и baseline-роста нет.

### Чек-лист архитектурного ревью

- [x] Применимые Конвенции, ADR и архитектурные правила прочитаны (Application/Integration-слои, DTO, Service; ADR-006 с дополнением, ADR-008, ADR-010; правила `depfile.yaml` и `ServiceContractDependencyRule` по коду)
- [x] Логика и зависимости в границах своих слоёв и модулей (Deptrac 0 независимо + проверка смысла глазами)
- [x] Доменное поведение на своём месте (Domain не затронут; валидация связки — на границе Application, ниже границы — гарантия типа)
- [x] Контракты и обратная совместимость: изменение `execute()` осознанное, зафиксировано дополнением ADR-006; внешним реализациям — breaking, обязательство CHANGELOG при релизе (R7); CLI/resume/session.json не тронуты
- [x] Ослаблений проверок качества нет
- [x] Дельта метрик изучена (перегенерирована; оговорка по покрытию выше)
- [x] DI и конфигурация не затрагивались (ADR-012 не применим; обвязка тегов проверена чтением)
- [x] Надёжность (повторы, бюджеты, транзакции) не затрагивалась
- [x] Внешние зависимости в допустимом слое (новых нет)
- [x] Секреты через границы не протекают (не затрагивалось)
- [x] Новое архитектурное решение записано: эволюция контракта — дополнение ADR-006 (новый ADR не требуется)

### Допущения и остаток

- Ревью проведено по **незакоммиченной** рабочей копии поверх HEAD `091b7004`; после кодового коммита дифф должен остаться идентичным (при отсутствии новых правок повторный проход не требуется).
- Функциональные проверки приняты по отчёту Пуаро от 2026-12-15 12:22 (APPROVE, все команды зелёные); независимо повторены только архитектурные: Deptrac и дельта метрик.
- Процессные условия до merge остаются за исполнителем/тимлидом: P-1 (маркер `.make-check.json` на новом кодовом коммите), P-2 (задача в `done`, файл в `todo/done/`, полный URL в поле `pr`) — по отчёту Пуаро §10; переоткрытие задачи в `todo/` согласуется с процессным решением R7.
- Наблюдения O-1…O-5 Пуаро и остаточные кандидаты прошлых проходов (стандартизация категорий исключений, находки CLI-границы D3.1, тестовый хелпер с дефолтом) — заводятся тимлидом отдельно, в объём этой задачи не входят; ни одно не блокирует.
- Обязательство релиза: запись о смене сигнатуры `ExecutionStrategyInterface::execute()` (breaking для внешних реализаций) в CHANGELOG и плане релиза — при подготовке `release/x.y.z`.

**Итог: APPROVE.** Реализация пересмотра соответствует проекту R1–R7, Конвенциям и границам слоёв; инвариант «сложность задаётся явно» ниже границы Application гарантируется типом, на границе — единственным guard'ом, рантайм-защиты удалены без потери проверяемости.
