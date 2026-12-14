# Проектирование инварианта «сложность задаётся явно» в модулях ChainExecution и DynamicLoop

**Роль:** Архитектор Гэндальф
**Дата:** 2026-12-14
**Объект:** контракты Application/Domain/Integration/Infrastructure модулей ChainExecution и DynamicLoop (инвентарь задачи), вызывающие CLI-команды (только чтение), тесты
**Задача:** TASK-refactor-orchestration-complexity-invariants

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
| Стратегии, путь `execute()` | `?? 3` / `?? DEFAULT_COMPLEXITY` → `?? throw new LogicException(...)` | Ранний отказ-инвариант (защита прямых вызовов стратегий мимо handler); это отказ, а не запасной вариант |

**Тексты отказов (фиксируются для тестов):**

- Новое исключение `MissingComplexityException` (граница Application):
  `Complexity is required for a new chain start: expected integer 0-5 (C0-C5); null is allowed only for resume.`
- Guard стратегий (`LogicException`):
  `Complexity is not set for a new chain start; OrchestrateChainCommandHandler must reject it before execution.`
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
| 9 | `src/Module/ChainExecution/Application/Service/Chain/StaticExecutionStrategyService.php:45–47` | удалить оправдывающий комментарий; `$command->complexity ?? 3` → `?? throw new LogicException(...)` |
| 10 | `src/Module/ChainExecution/Application/Service/Chain/ConditionalExecutionStrategyService.php:49–51` | аналогично |
| 11 | `src/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommand.php` (PHPDoc поля `complexity`) | дополнить: связка охраняется handler (отказ до загрузки цепочки); `null` — только resume. Сигнатуру не менять |

**Integration / Infrastructure:**

| # | Точка | Действие |
| :--- | :--- | :--- |
| 12 | `src/Module/ChainExecution/Integration/Service/ChainDefinition/ChainExecutionDefinitionMapperService.php:68,77,89,108` | убрать `= 3` (4 сигнатуры) |
| 13 | `src/Module/DynamicLoop/Integration/Service/ChainDefinition/DynamicLoopDefinitionMapperService.php:37,49` | убрать `= 3` (2 сигнатуры) |
| 14 | `src/Module/DynamicLoop/Integration/Service/ChainExecution/DynamicExecutionStrategy.php:59` | `?? DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY` → `?? throw new LogicException(...)`; **:125 (resume) не трогать** |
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
3. **Should (защита прямых вызовов стратегий):** по одному тесту отказа `execute()` с `null`-уровнем → `LogicException` в `StaticExecutionStrategyTest`, `DynamicExecutionStrategyTest` и `ConditionalExecutionStrategyTest` (tests/Unit/Module/ChainDefinition/...).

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
