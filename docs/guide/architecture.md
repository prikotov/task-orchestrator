# Архитектура

Библиотека следует чистой архитектуре (Clean Architecture): Domain → Application → Infrastructure/Integration. Presentation — в приложении-хосте (например, `apps/console/` в TasK).

Визуальный обзор слоёв, модулей и взаимодействий — в [Диаграммы](diagrams.md).

## Трёхмодульная структура

Бандл состоит из трёх модулей + модуля движка AI-агента, каждый со своими DDD-слоями:

```
src/Module/
├── AgentRunner/                 # Модуль движка AI-агента
│   ├── Domain/                  # Контракт движка: AgentRunnerInterface, VO, Registry
│   ├── Application/             # Сценарии использования: RunAgentCommandHandler, GetRunners
│   └── Infrastructure/          # Реализации: PiAgentRunner, Retry, Circuit Breaker
├── ChainDefinition/             # Загрузка, валидация, VO определений цепочек
│   ├── Domain/                  # ChainLoaderInterface, ChainDefinitionVo, Enums
│   ├── Application/             # LoadChain, ListChains, ValidateChainConfig, LoadRawChain
│   └── Infrastructure/          # YamlChainLoader
├── ChainExecution/              # Выполнение цепочек Static и Conditional
│   ├── Domain/                  # ExecutionStrategy, Budget, Hooks, Audit, VO
│   ├── Application/             # OrchestrateChainCommandHandler, Static/Conditional стратегии
│   ├── Integration/             # ChainDefinitionProvider (← ChainDefinition.Application)
│   └── Infrastructure/          # Prompt, Audit, Hooks, Step execution
└── DynamicLoop/                 # Выполнение циклов Dynamic
    ├── Domain/                  # DynamicLoop entity, Session, Budget, Audit, VO
    ├── Application/             # DynamicExecutionStrategy, Round/Session events
    ├── Integration/             # ChainDefinitionProvider, RunAgentService (← ChainExecution.Application)
    └── Infrastructure/          # Session, Audit, Agent runner, Prompt
```

### Правило межмодульного взаимодействия

Модули взаимодействуют **только через Application-слой**: Integration обращается к Application другого модуля (`QueryHandler` / `CommandHandler`), а не к Domain другого модуля. Domain каждого модуля — чёрный ящик. Подробнее — в [ADR-011: Межмодульное взаимодействие через Application](../adr/011-cross-module-application-api.md).

### Модуль `AgentRunner`

Отвечает за запуск AI-агента через конкретный CLI-инструмент. Не знает об оркестрации и цепочках.

**Domain-слой:**
- `AgentRunnerInterface` — контракт движка: `run()`, `getName()`, `isAvailable()`
- `AgentRunnerRegistryService` — реестр по имени → `AgentRunnerInterface`
- `AgentRunnerRegistryServiceInterface` — интерфейс реестра
- `RetryableRunnerFactoryInterface` — фабрика обёртки с повторами
- VO: `AgentResultVo`, `AgentRunRequestVo`, `AgentTurnResultVo`, `RetryPolicyVo`, `CircuitBreakerStateVo`
- Перечисление: `CircuitStateEnum` (closed | half_open | open)
- Исключения: `AgentException`, `RunnerNotFoundException`, `NotFoundExceptionInterface`

**Application-слой:**
- `RunAgentCommandHandler` — запуск агента с повторами, выбор запускателя по имени из реестра
- `GetRunnersQueryHandler` — список доступных запускателей
- `GetRunnerByNameQueryHandler` — получение запускателя по имени
- DTO: `RunAgentCommand`, `RunAgentResultDto`, `GetRunnersQuery`, `GetRunnersResultDto`

**Infrastructure-слой:**
- `PiAgentRunner` — реализация для pi CLI
- `PiJsonlParser` — парсер JSONL-вывода pi
- `RetryingAgentRunner` — обёртка с политикой повторов (экспоненциальная задержка)
- `CircuitBreakerAgentRunner` — обёртка Circuit Breaker (closed → open → half_open)
- `RetryableRunnerFactory` — фабрика для создания обёртки с повторами

### Модуль `ChainDefinition`

Отвечает за загрузку, валидацию и определение цепочек. Не зависит ни от кого — единственный независимый модуль.

**Domain-слой:**
- `ChainLoaderInterface` — контракт загрузки цепочек
- VO: `ChainDefinitionVo`, `SharedChainDefinitionVo`, `ChainStepVo`, и др.
- Перечисления: `ChainStepTypeEnum`, `ChainTypeEnum`
- Исключения: `ChainNotFoundException`, `OrchestratorException`

**Application-слой:**
- Сценарии применения: `LoadChainQueryHandler`, `ListChainsQueryHandler`, `ValidateChainConfigQueryHandler`, `LoadRawChainQueryHandler`
- DTO запросов и результатов

**Infrastructure-слой:**
- `YamlChainLoader` — загрузка из YAML-файлов

### Модуль `ChainExecution`

Отвечает за выполнение статических и условных цепочек. Зависит от `ChainDefinition` (через Integration) и `AgentRunner` (через Integration).

**Domain-слой:**
- `RunAgentServiceInterface` — интеграционный интерфейс запуска AI-агента
- `AuditLoggerInterface` — интерфейс для журналирования аудита
- `PromptProviderInterface` — интерфейс для системных промптов
- Сервисы: бюджет, перехватчики, статическая и условная стратегии, промпт, аудит
- Entity: `StaticChainExecution`
- VO: `ChainRunRequestVo`, `ChainRunResultVo`, `FallbackAttemptVo`, и др.

**Application-слой:**
- Сценарии применения: `OrchestrateChainCommandHandler` (диспетчер стратегий), `RunAgentCommandHandler`, `RunAgentQueryHandler`, `GetPromptFilePathQueryHandler`, `GenerateReportQueryHandler`
- Стратегии: `ExecutionStrategyInterface`, `StaticExecutionStrategy`, `ConditionalExecutionStrategy`
- Сервисы: `ExecuteStaticChainService`, `DynamicExecutionStrategy` (делегирует в `DynamicLoop` через Integration)
- DTO: команды и результаты

**Integration-слой:**
- `ChainExecutionDefinitionMapper` — загрузка и маппинг определений из `ChainDefinition` (через `LoadRawChainQueryHandler` — Application другого модуля)
- `RunAgentService` — реализует `RunAgentServiceInterface`, делегирует в `AgentRunner` Application
- `StaticAuditService` — реализует интерфейс аудита

**Infrastructure-слой:**
- `JsonlAuditLogger` — JSONL журнал аудита (реализует `AuditLoggerInterface`)
- `RolePromptBuilder`, `ExecuteConditionalStepService`, `ResolveChainRunnerService`

### Модуль `DynamicLoop`

Отвечает за выполнение динамических циклов (сессия, раунд, контекст, фасилитатор). Зависит от `ChainDefinition` (через Integration) и `ChainExecution` (через Integration → Application другого модуля).

**Domain-слой:**
- `RunDynamicLoopAgentServiceInterface` — интерфейс запуска агента
- `DynamicLoopAuditLoggerInterface` — интерфейс аудита
- `ChainDefinitionProviderInterface` — интерфейс получения определений цепочек
- Сервисы: динамический цикл, сессия, бюджет, аудит
- Entity: `DynamicLoopExecution`
- VO: `DynamicRoundResultVo`, `DynamicLoopResultVo`, `ChainSessionStateVo`, и др.

**Application-слой:**
- Сервисы: `DynamicExecutionStrategy`, `DispatchRoundEventService`, `DispatchSessionCompletedEventService`

**Integration-слой:**
- `DynamicLoopDefinitionMapper` — загрузка и маппинг определений из `ChainDefinition` (через `LoadRawChainQueryHandler` — Application другого модуля)
- `RunDynamicLoopAgentService` — реализует `RunDynamicLoopAgentServiceInterface`, делегирует в `RunAgentQueryHandler` (`ChainExecution`.Application) и `GetPromptFilePathQueryHandler`

**Infrastructure-слой:**
- `JsonlAuditLogger` — JSONL журнал аудита (реализует `DynamicLoopAuditLoggerInterface`)
- `ChainSessionLogger`, `ChainSessionReader`, `ChainSessionWriter`, `CheckDynamicBudgetService`, `FacilitatorResponseParserService`

## Паттерн `ExecutionStrategy`

Оркестрация использует **Strategy** для разделения поведенческих путей статических, динамических и условных цепочек. Паттерн введён в ADR-006.

**Как работает:**

1. `OrchestrateChainCommandHandler` — чистый диспетчер. Две зависимости: `ChainDefinitionProviderInterface` + `iterable<ExecutionStrategyInterface>` (tagged iterator).
2. Стратегия определяется через `supports(ChainDefinitionVo): bool` — каждая проверяет тип цепочки.
3. Найденная стратегия выполняет `execute()` или `resume()`.

**Стратегии:**

| Стратегия | Модуль | Тип цепочки | Описание |
|---|---|---|---|
| `StaticExecutionStrategy` | `ChainExecution` | static | Делегирует в `ExecuteStaticChainServiceInterface`. Возобновление не поддерживается. |
| `ConditionalExecutionStrategy` | `ChainExecution` | conditional | Условное ветвление шагов. Возобновление не поддерживается. |
| `DynamicExecutionStrategy` | `DynamicLoop` | dynamic | Полный цикл: сессия, контекст, цикл, завершение, маппинг DTO, отправка события. |

**Конфигурация DI:**

Тег `orchestrator.execution_strategy` регистрируется **на уровне контейнера** (на уровне всего контейнера) в `Kernel::build()` через `registerForAutoconfiguration()`, а не локальным для модуля `_instanceof` (последнее работало только в пределах своего файла и ломалось в PHAR — см. [ADR-012, раздел PHAR-переносимость](../adr/012-module-configuration-convention.md#phar-переносимость-эволюция-автообнаружения-вариант-4)). Поэтому любая реализация `ExecutionStrategyInterface` тегируется автоматически, в каком бы модуле она ни лежала. Итератор по тегам (итератор по тегам) для `OrchestrateChainCommandHandler` остаётся явным определением в модульной конфигурации `ChainExecution`:

```yaml
# src/Module/ChainExecution/Resource/config/services.yaml
services:
    TaskOrchestrator\Common\Module\ChainExecution\Application\UseCase\Command\OrchestrateChain\OrchestrateChainCommandHandler:
        arguments:
            $strategies: !tagged_iterator orchestrator.execution_strategy
```

`DynamicExecutionStrategy` реализован в модуле `DynamicLoop` (контракт `ExecutionStrategyInterface` лежит в `ChainExecution`). С на уровне контейнера autoconfiguration он тегируется автоматически. В `DynamicLoop/services.yaml` на нём оставлен явный `tags: ['orchestrator.execution_strategy']` как опциональная перестраховка (приоритет явного определения):

```yaml
# src/Module/DynamicLoop/Resource/config/services.yaml
services:
    TaskOrchestrator\Common\Module\DynamicLoop\Integration\Service\ChainExecution\DynamicExecutionStrategy:
        tags: ['orchestrator.execution_strategy']
```

Ранее этот явный тег был **обязателен**, потому что `_instanceof` действовал только в пределах своего файла конфигурации и не тегировал межмодульную реализацию (реализацию в другом модуле). После перехода на на уровне контейнера autoconfiguration это ограничение снято.

**Почему Strategy, а не условные операторы:** обработчик не знает о типах цепочек. Новая стратегия — новый класс + тег, обработчик не меняется.

## Integration-слой между модулями

Модули связаны через **Integration-слой**, который обращается к чужому **Application** (`QueryHandler` / `CommandHandler`), а не к чужому Domain. Модель формализована в [ADR-011](../adr/011-cross-module-application-api.md).

### Правило: Integration → Application другого модуля

```
Integration-слой модуля A
  → Application другого модуля (QueryHandler / CommandHandler модуля B)
    → Domain другого модуля (модуля B)
```

**Integration никогда не обращается к Domain другого модуля напрямую.**

### Примеры Integration → Application другого модуля

#### `ChainExecution` ← `ChainDefinition`

```
ChainExecution.Integration.ChainExecutionDefinitionMapper
  → ChainDefinition.Application.LoadRawChainQueryHandler     ✓ Application другого модуля

ChainExecution.Integration.ChainExecutionDefinitionMapper
  → ChainDefinition.Domain.ChainLoaderInterface              ✗ Domain другого модуля (ЗАПРЕЩЕНО)
```

#### `DynamicLoop` ← `ChainExecution`

```
DynamicLoop.Integration.RunDynamicLoopAgentService
  → ChainExecution.Application.RunAgentQueryHandler          ✓ Application другого модуля

DynamicLoop.Integration.RunDynamicLoopAgentService
  → ChainExecution.Domain.RunAgentServiceInterface           ✗ Domain другого модуля (ЗАПРЕЩЕНО)
```

### VO-маппинг на границе модулей

Каждый модуль имеет собственные VO. Integration-слой маппит VO при пересечении границы.

**Принцип:** Domain каждого модуля не зависит от Domain других модулей. VO дублированы намеренно — каждый модуль владеет своими типами.

### Deptrac-верификация

`CrossModuleDomainRule` автоматически верифицирует модель:

```bash
vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress
# → 0 нарушений = модель соблюдается
```

## Зависимости модулей и слоёв

### Внутримодульные зависимости

| Откуда | Куда | Примечание |
|---|---|---|
| Domain (любой модуль) | — | Только PHP std + `Psr\Log\LoggerInterface` |
| Application | Domain (свой модуль) | Через интерфейсы и VO |
| Integration | Domain (свой модуль, интерфейсы) | Реализует интерфейсы своего Domain |
| Infrastructure | Domain (свой модуль, интерфейсы) | Реализует Domain-интерфейсы |

### Межмодульные зависимости

| Откуда | Куда | Примечание |
|---|---|---|
| `ChainExecution.Integration` | `ChainDefinition.Application` | `LoadRawChainQueryHandler` — загрузка определений |
| `DynamicLoop.Integration` | `ChainDefinition.Application` | `LoadRawChainQueryHandler` — загрузка определений |
| `DynamicLoop.Integration` | `ChainExecution.Application` | `RunAgentQueryHandler`, `GetPromptFilePathQueryHandler` |
| `ChainExecution.Integration` | `AgentRunner.Application` | `RunAgentCommandHandler` — запуск агента |
| `DynamicLoop.Integration` | `AgentRunner.Application` | (через `ChainExecution`) |

**Межмодульное правило:** Integration → Application другого модуля (`QueryHandler`/`CommandHandler`). Запрещено Integration → Domain другого модуля.

### Внешние зависимости

| Откуда | Куда | Примечание |
|---|---|---|
| Presentation | Только Application | Внедряет обработчики сценариев применения напрямую или через Bus |

### Правило: Domain не зависит ни от кого

Все модули следуют принципу: Domain-слой не содержит зависимостей на другие слои или сторонние библиотеки (кроме `Psr\Log\LoggerInterface`).

### Почему `CommandHandler` для оркестрации

Оркестрация запускает AI-агентов (побочные эффекты: выполнение команд оболочки, запись файлов, трата токенов).
Поэтому `OrchestrateChainCommandHandler` и `RunAgentCommandHandler` используют паттерн Command.
`CommandHandler` может возвращать DTO — это допустимо для CQRS с побочными эффектами.

### Почему `QueryHandler` для запускателей и отчётов

`GetRunnersQueryHandler` и `GenerateReportQueryHandler` — readonly-операции без побочными эффектами.
Они используют паттерн Query.

## Структура каталогов

### `AgentRunner`

```
src/Module/AgentRunner/
├── Application/
│   └── UseCase/
│       ├── Command/
│       │   └── RunAgent/
│       │       ├── RunAgentCommand.php                    # DTO команды запуска
│       │       ├── RunAgentCommandHandler.php             # обработчик: выбор runner + retry
│       │       └── RunAgentResultDto.php                  # DTO результата
│       └── Query/
│           ├── GetRunnerByName/
│           │   ├── GetRunnerByNameQuery.php
│           │   └── GetRunnerByNameQueryHandler.php
│           └── GetRunners/
│               ├── GetRunnersQuery.php
│               ├── GetRunnersQueryHandler.php
│               ├── GetRunnersResultDto.php
│               └── RunnerDto.php
├── Domain/
│   ├── Enum/
│   │   └── CircuitStateEnum.php                         # closed | half_open | open
│   ├── Exception/
│   │   ├── AgentException.php                           # базовый exception
│   │   ├── NotFoundExceptionInterface.php               # маркерный интерфейс
│   │   └── RunnerNotFoundException.php
│   ├── Service/
│   │   ├── AgentRunnerInterface.php                     # run(), getName(), isAvailable()
│   │   ├── AgentRunnerRegistryService.php               # name → AgentRunnerInterface
│   │   ├── AgentRunnerRegistryServiceInterface.php
│   │   └── RetryableRunnerFactoryInterface.php          # фабрика обёртки с повторами
│   └── ValueObject/
│       ├── AgentResultVo.php
│       ├── AgentRunRequestVo.php
│       ├── AgentTurnResultVo.php
│       ├── CircuitBreakerStateVo.php
│       └── RetryPolicyVo.php
└── Infrastructure/
    └── Service/
        ├── CircuitBreakerAgentRunner.php                # обёртка Circuit Breaker
        ├── Pi/
        │   ├── PiAgentRunner.php
        │   └── PiJsonlParser.php
        ├── RetryableRunnerFactory.php                   # фабрика RetryingAgentRunner
        └── RetryingAgentRunner.php                      # обёртка с политикой повторов
```

### `ChainDefinition`

```
src/Module/ChainDefinition/
├── Domain/
│   ├── Dto/
│   │   ├── ChainResultAuditDto.php
│   │   └── StepAuditStatusDto.php
│   ├── Enum/
│   │   ├── ChainStepTypeEnum.php                        # agent | quality_gate
│   │   └── ChainTypeEnum.php                            # static | dynamic | conditional
│   ├── Exception/
│   │   ├── ChainConfigViolationVo.php
│   │   ├── ChainNotFoundException.php
│   │   └── OrchestratorException.php
│   ├── Service/
│   │   └── Chain/
│   │       └── ChainLoaderInterface.php                # контракт загрузки цепочек
│   └── ValueObject/
│       ├── BudgetVo.php
│       ├── ChainDefinitionVo.php
│       ├── ChainStepVo.php
│       ├── PromptConfigurationVo.php
│       ├── RoleConfigVo.php
│       ├── SharedChainDefinitionVo.php
│       └── ... (definition VO)
├── Application/
│   └── UseCase/
│       └── Query/Chain/
│           ├── ListChains/
│           ├── LoadChain/
│           ├── LoadRawChain/                           # API для Integration других модулей
│           └── ValidateChainConfig/
└── Infrastructure/
    └── Service/Chain/
        └── YamlChainLoader.php                         # загрузка из YAML
```

### `ChainExecution`

```
src/Module/ChainExecution/
├── Domain/
│   ├── Entity/
│   │   └── StaticChainExecution.php
│   ├── Exception/
│   │   ├── NotFoundExceptionInterface.php
│   │   └── RoleNotFoundException.php
│   ├── Service/
│   │   ├── Agent/
│   │   │   └── RunAgentServiceInterface.php            # интеграционный Port
│   │   ├── Chain/Audit/
│   │   │   ├── AuditLoggerInterface.php
│   │   │   └── AuditLoggerFactoryInterface.php
│   │   ├── Hook/
│   │   │   └── HookExecutorInterface.php
│   │   ├── Prompt/
│   │   │   └── PromptProviderInterface.php
│   │   ├── Static/
│   │   │   ├── CheckStaticBudgetServiceInterface.php
│   │   │   ├── ExecuteStaticStepService.php
│   │   │   ├── FormatPromptServiceInterface.php
│   │   │   ├── ResolveChainRunnerServiceInterface.php
│   │   │   └── RunStaticChainService.php
│   │   └── Integration/
│   │       └── ChainDefinitionProviderInterface.php    # Port загрузки определений
│   └── ValueObject/
│       ├── ChainRunRequestVo.php
│       ├── ChainRunResultVo.php
│       ├── ExecutionRetryPolicyVo.php
│       ├── HookResultVo.php
│       └── ... (execution VO)
├── Application/
│   ├── Service/Chain/
│   │   ├── ConditionalExecutionStrategy.php
│   │   ├── ExecuteStaticChainService.php
│   │   ├── ExecutionStrategyInterface.php
│   │   └── StaticExecutionStrategy.php
│   └── UseCase/
│       ├── Command/
│       │   ├── OrchestrateChain/                       # диспетчер стратегий
│       │   └── RunAgent/                                # запуск агента с промптом
│       └── Query/
│           ├── Agent/RunAgent/                          # API для DynamicLoop Integration
│           ├── Prompt/GetPromptFilePath/                # API для DynamicLoop Integration
│           └── GenerateReport/
├── Integration/
│   └── Service/
│       ├── AgentRunner/
│       │   ├── RunAgentService.php                      # → AgentRunner.Application
│       │   └── AgentDtoMapper.php
│       ├── Audit/
│       │   └── StaticAuditService.php
│       └── ChainDefinition/
│           └── ChainExecutionDefinitionMapper.php      # → ChainDefinition.Application
└── Infrastructure/
    └── Service/
        ├── Audit/
        │   └── JsonlAuditLogger.php                    # implements AuditLoggerInterface
        ├── Agent/
        │   └── ResolveChainRunnerService.php
        ├── Chain/
        │   └── ExecuteConditionalStepService.php
        └── Prompt/
            └── RolePromptBuilder.php
```

### `DynamicLoop`

```
src/Module/DynamicLoop/
├── Domain/
│   ├── Dto/
│   │   └── DynamicLoopAuditDto.php
│   ├── Entity/
│   │   └── DynamicLoopExecution.php
│   ├── Service/
│   │   ├── Audit/
│   │   │   └── DynamicLoopAuditLoggerInterface.php    # свой Port
│   │   ├── Budget/
│   │   │   └── CheckDynamicBudgetServiceInterface.php
│   │   ├── Dynamic/
│   │   │   ├── BuildDynamicContextServiceInterface.php
│   │   │   ├── RunDynamicLoopAgentServiceInterface.php
│   │   │   └── RunDynamicLoopServiceInterface.php
│   │   ├── Session/
│   │   │   ├── ChainSessionLoggerInterface.php
│   │   │   ├── ChainSessionReaderInterface.php
│   │   │   └── ChainSessionWriterInterface.php
│   │   └── Integration/
│   │       └── ChainDefinitionProviderInterface.php    # Port загрузки определений
│   └── ValueObject/
│       ├── DynamicLoopResultVo.php
│       ├── DynamicRoundResultVo.php
│       ├── ChainSessionStateVo.php
│       └── ... (dynamic VO)
├── Application/
│   └── Service/
│       ├── DispatchRoundEventService.php
│       ├── DispatchSessionCompletedEventService.php
│       └── DynamicExecutionStrategy.php
├── Integration/
│   └── Service/
│       ├── ChainDefinition/
│       │   └── DynamicLoopDefinitionMapper.php         # → ChainDefinition.Application
│       └── ChainExecution/
│           └── RunDynamicLoopAgentService.php          # → ChainExecution.Application
└── Infrastructure/
    └── Service/
        ├── ChainSessionLogger.php
        ├── ChainSessionReader.php
        ├── ChainSessionWriter.php
        ├── ChainSessionFileStorage.php
        ├── CheckDynamicBudgetService.php
        ├── FacilitatorResponseParserService.php
        ├── JsonlAuditLogger.php                       # implements DynamicLoopAuditLoggerInterface
        └── JsonlAuditLoggerFactory.php
```

### DI Infrastructure

```
src/
├── Kernel.php                                       # Symfony Kernel: BaseKernel + MicroKernelTrait + ModuleKernelTrait
├── Component/
│   ├── ModuleSystem/                                # ModuleInterface, ModuleServiceRegistrar, ModuleCompilerPass, ModuleKernelTrait
│   ├── CommandBus/                                  # CommandBusComponentInterface, CommandBus, UseCaseBusCompilerPass
│   ├── QueryBus/                                    # QueryBusComponentInterface, QueryBus
│   └── Clock/                                        # SystemClock (PSR-20 Psr\Clock\ClockInterface)
config/
├── bundles.php                                      # Реестр bundles (FrameworkBundle, TwigBundle, MonologBundle)
├── modules.php                                      # Реестр доменных модулей: GitIdentity, AgentRunner, ChainDefinition, ChainExecution, DynamicLoop
├── packages/                                        # Конфигурация bundles (framework, twig, translation, monolog)
├── services.yaml                                    # Общие компоненты + alias Psr\Clock\ClockInterface + импорт console_services.yaml
└── console_services.yaml                             # Presentation-слой apps/console (команды, EventDispatcher, Lock)

src/Module/<Name>/
├── <Name>Module.php                                 # ModuleInterface: пути модуля и Resource/config
└── Resource/config/services.yaml                     # DI-конфигурация конкретного модуля
```

Контейнер собирается `Kernel` через `MicroKernelTrait` (`config/packages/*` + `config/services.yaml`) и
`ModuleKernelTrait`. `config/modules.php` содержит 5 модулей: `GitIdentity`, `AgentRunner`,
`ChainDefinition`, `ChainExecution`, `DynamicLoop`. Для каждого модуля `ModuleKernelTrait`
регистрирует `ModuleCompilerPass`, который подгружает `Resource/config/services.yaml` модуля, а
затем запускает `ModuleServiceRegistrar` — PHAR-safe auto-discovery сервисов через
`RecursiveDirectoryIterator` (подробности ниже).

Общий `config/services.yaml` остаётся тонким: импортирует `console_services.yaml`, объявляет общий alias `Psr\Clock\ClockInterface` → `SystemClock` (сам `SystemClock` — единственный concrete-сервис `src/Component/` — задан явным определением). Алиасы интерфейсов, scalar arguments (скалярные аргументы), tagged iterators (итераторы по тегам) конкретных модулей живут в модульных `src/Module/<Name>/Resource/config/services.yaml`. Никаких операторов `resource:`/`exclude:` в корневых YAML не осталось — все они ломались в PHAR через `GlobResource` (см. ниже) и заменены на PHAR-safe регистрацию.

Корень пакета (каталог пакета с `src/`, `apps/`, `config/`) разрешается через `Kernel::packageDir() = dirname(__DIR__)` — CWD-независимо (наследуемый `getProjectDir()` в PHAR даёт неверный `phar://.../src`, т.к. `composer.json` не упакован в PHAR). Метод публичный: `Kernel` реализует `PharRuntimePathsProviderInterface` (`src/Component/PharRuntime/`) — провайдер путей запущенного кода для DI (см. ниже). `packageDir()` используется для `config/modules.php`, параметра `task_orchestrator.package_dir` (runtime-разрешение) и базовых путей PHAR-safe регистрации.

### PHAR-safe регистрация сервисов модуля

Auto-discovery классов модуля выполняется **не** оператором Symfony `resource:`/`exclude:`, а
программно через `ModuleServiceRegistrar` (`src/Component/ModuleSystem/DependencyInjection/`).

Use Case шины (диспетчеризация Command/Query Handler-ов по конвенции
`docs/conventions/layers/application/use-case.md`) — компоненты `src/Component/CommandBus/` и
`src/Component/QueryBus/`: `Kernel::build()` регистрирует `UseCaseBusCompilerPass`, который по
рефлексии связывает каждый invokable-хендлер (`Application\UseCase\{Command,Query}\...Handler`)
с классом его сообщения и подставляет PSR-11 ServiceLocator в шины. Ручная конфигурация
не нужна: новый хендлер подхватывается автоматически; хендлеры вызываются только через
`CommandBusComponentInterface::execute()` / `QueryBusComponentInterface::query()`.
Причина: `GlobResource` (механизм `resource:`) возвращает 0 файлов по путям `phar://` и
молча опустошал DI-контейнер собранного PHAR. Полное обоснование и рассмотренные альтернативы —
в [ADR-012, раздел PHAR-переносимость](../adr/012-module-configuration-convention.md#phar-переносимость-эволюция-автообнаружения-вариант-4).

Как это работает:

- **Конфигурация из модуля.** `ModuleServiceRegistrar` берёт namespace и exclude-пути из контракта
  модуля — `ModuleInterface::getServiceNamespace()` и `getServiceExcludePaths()` (базовый набор —
  константа `DEFAULT_SERVICE_EXCLUDE_PATHS`). Сами операторы `resource:`/`exclude:` в модульных
  `services.yaml` отсутствуют.
- **Явные определения побеждают (приоритет явного определения).** Регистратор запускается **после** загрузки
  `services.yaml`, поэтому alias'ы, scalar-аргументы, tagged iterators и service maps из YAML
  имеют приоритет: регистратор не перетирает уже заданный `Definition`/`Alias`.
- **Container-wide autoconfiguration вместо `_instanceof`.** Теги интерфейсов (`agent.runner`,
  `orchestrator.execution_strategy`, `chain_execution.step_runner`) регистрируются в `Kernel::build()`
  через `registerForAutoconfiguration()` и применяются ко всем `autoconfigured`-сервисам независимо
  от модуля и способа регистрации. Module-local `_instanceof` больше не используется.
- **За пределами доменных модулей.** Тот же `ModuleServiceRegistrar` (generic: параметр `serviceDir`, опция `public`) применяется в `ConsoleServicesRegistrar` (`src/Component/ModuleSystem/DependencyInjection/`, вызывается из `Kernel::build()`) для регистрации команд и подписчиков `apps/console/src/Module/*/Command|EventSubscriber/` (теги `console.command`/`kernel.event_subscriber` добавляются на уровне контейнера autoconfig Symfony).

Параметры `task_orchestrator.*` задаются в `Kernel::getKernelParameters()` на самом раннем этапе; их состав собирает `KernelParametersRegistrar` (там же, рядом с `ConsoleServicesRegistrar`).
В Composer-host контейнер CLI кешируется отдельно от контейнера основного приложения: `<host>/var/cache/task-orchestrator/<release-version>/<env>`. Сегмент версии предотвращает повторное использование несовместимого DI-контейнера после обновления пакета. В PHAR writable-корень уходит в системный временный каталог и изолируется по паре (host-проект, физический путь архива): phar-зависимые параметры `package_dir`/`phar_path` НЕ замораживаются в кеш — они разрешаются в runtime (см. ниже), поэтому даже переиспользованный контейнер ссылается на запущенный архив, а изоляция по пути архива дополнительно даёт свежую компиляцию после перемещения PHAR без ручной чистки кеша. Явный `APP_CACHE_DIR` сохраняет приоритет и задаёт пользовательский корень кеша.

Phar-зависимые параметры ядра `task_orchestrator.package_dir` и `task_orchestrator.phar_path` — динамические env-плейсхолдеры (`%env(task_orchestrator_phar:package_dir)%` и т.п.): значения НЕ запекаются в скомпилированный контейнер, а разрешаются в момент обращения к параметру env-процессором `TaskOrchestratorPharEnvVarProcessor` (`src/Component/PharRuntime/`) от провайдера путей запущенного кода — самого ядра (`Kernel` реализует `PharRuntimePathsProviderInterface`: `packageDir()` — location-based, `runningPharPath()` — защищённый шов `resolvePharPath()` = `Phar::running(false)`). После перемещения PHAR потребители (layout-резолвер package-fallback, привязка `.phar-binding` команды `agent:init`) получают пути от ЗАПУЩЕННОГО архива даже при переиспользовании персистентного кеша контейнера в `debug=false`: `ConfigCache` в этом режиме не проверяет свежесть (`is_file()`), поэтому runtime-разрешение — единственный источник актуальных путей (шаг (A) решения П2, `docs/research/phar-cache-roots-prevention.md`). Аргументы env-процессора — только сервисы без env-зависимостей (провайдер — alias на ядро); `%env(...)%` в аргументах процессора запрещён — рекурсия `Container::getEnv()`.
Модульные файлы используют собственные параметры `module.<name>.*`, при необходимости ссылаясь на
`task_orchestrator.*` как на источник. Параметр `base_path` — с dual-context resolution (разрешение путей
для двух контекстов: standalone и vendor-binary).

#### Жизненный цикл и очистка кеш-корней PHAR (FR-4)

Каждое перемещение PHAR материализует новый кеш-корень `<sys_tmp>/task-orchestrator/<hash>`, поэтому ядро
поддерживает их жизненный цикл: захват владения и ограниченную очистку устаревших корней (`src/Component/PharCache/`).

**Захват владения (boot-time).** В PHAR-режиме до `parent::boot()` ядро выполняет фиксированную
последовательность `mkdir` (права `0700`) → эксклюзивный `flock(LOCK_EX|LOCK_NB)` → запись маркера владения
и удерживает дескриптор блокировки до завершения процесса. Занятая блокировка означает активный корень
другого процесса (параллельного запуска); невозможность захвата не прерывает загрузку. Маркер
`.task-orchestrator-owner.json` хранит self-hash (хеш пары host-проект + физический путь PHAR), обязанный
совпадать с именем каталога; корень без маркера (созданный до введения маркера или оборванный посреди
создания) считается неизвестным и не удаляется. На POSIX владение подтверждается совпадением `fileowner`
с `posix_getuid()`; узлы чужого владельца не занимаются.

**Ограниченная очистка.** Очистка выполняется только в PHAR-режиме (вне PHAR — no-op, операция-пустышка).
Диспетчер перебирает узлы базового каталога через `lstat` (без перехода внутрь по симлинку) и удаляет только
подтверждённо устаревший корень — при полном наборе признаков: это каталог (не симлинк, не файл), владелец —
текущий пользователь, маркер присутствует и его self-hash совпадает с именем каталога, повторный `flock`
свободен. Сохраняются: текущий корень, активный (занятый чужим `flock`), неизвестный (без маркера — legacy
и незавершённые), каталоги чужого владельца; узел-симлинк отсоединяется `unlink` без затрагивания цели.
Очистка идемпотентна: гонки параллельных запусков разрешаются `flock`/`lstat`, исчезнувший узел пропускается.

**Сбой очистки — warning-семантика.** Ошибка удаления не прерывает перебор и НЕ меняет exit code команды:
в `STDERR` выдаётся безопасная диагностика (только счётчики «рассмотрено/удалено/сохранено/ошибок», без путей
и содержимого кеша). Повторная попытка — при следующем запуске.

**Ограничения и особые случаи:**

- **NFS** (сетевая файловая система): `flock` на NFS ненадёжен — арбитраж активности может не сработать;
  неоднозначный каталог сохраняется (очистка консервативна).
- **Windows**: POSIX-функции (`posix_getuid`, `fileowner`-сравнение) недоступны — очистка не выполняется;
  изоляция корней и блокировка при этом работают.
- **Аварийное завершение процесса**: дескриптор блокировки закрывается и `flock` освобождается ОС;
  корень с маркером прежнего расположения удаляется при следующем запуске, незавершённый корень без
  маркера сохраняется.
- **Legacy-корни** (созданные до введения маркера) не идентифицируются и сохраняются до ручной чистки
  (`rm -rf <sys_tmp>/task-orchestrator/<hash>`) или ротации системного временного каталога — осознанная
  цена совместимости.

**Runtime layout (`roles_dir`/`skills_dir`/`chains_yaml`).** Layout-пути НЕ замораживаются в
скомпилированном контейнере: `Kernel::getKernelParameters()` задаёт их как динамические env-плейсхолдеры
`%env(task_orchestrator_layout:roles_dir)%` и т.п., а выбор host/package выполняется при каждом запуске
тонким env-процессором `TaskOrchestratorLayoutEnvVarProcessor` (`src/Component/Layout/`) поверх чистого
резолвера `HostPackageLayoutResolver` без Symfony-зависимостей (только `is_dir`/`is_file`): host-путь при
наличии ресурса в host-проекте, иначе package-путь (fallback упакованных ресурсов). Поэтому роли, skills и
`config/chains.yaml`, созданные в host-проекте после первого запуска PHAR, доступны уже при следующем
запуске без ручной очистки кеша (ранее выбор запекался при первой компиляции — дефект QA-3). При отсутствии
И host-, И package-ресурса резолвер бросает явное `LayoutResourceNotFoundException` («дистрибутив повреждён»),
а не возвращает несуществующий путь. Аргументы env-процессора — только plain-параметр контейнера
(`%task_orchestrator.base_path%`) и сервисы без env-зависимостей: package-корень процессор берёт в runtime
у провайдера путей запущенного кода `PharRuntimePathsProviderInterface` (alias на ядро, `Component/PharRuntime`),
а НЕ параметром `%task_orchestrator.package_dir%` — тот стал env-плейсхолдером (шаг (A) решения П2);
`%env(...)%` в аргументах процессора запрещён — рекурсия `Container::getEnv()`; имя после префикса
(`roles_dir` и др.) — дискриминатор ресурса, не env-переменная.

### Presentation-слой (в приложении-хосте)

```
# Пример: apps/console/ в TasK
apps/console/src/Module/Agent/
├── AgentModule.php
├── Command/
│   ├── OrchestrateCommand.php
│   ├── RunCommand.php
│   └── RunnersCommand.php
├── EventSubscriber/
│   └── OrchestrateEventSubscriber.php                  # обработка событий раунда
└── Resource/config/services.yaml

apps/console/config/agent_chains.yaml
```

## Конфигурация

Инструмент настраивается через параметры, которые передаются при запуске (`bin/task-orchestrator`).

### Параметры

| Параметр | Описание |
|---|---|
| `roles_dir` | Путь к role prompt файлам (`.md`) |
| `skills_dir` | Путь к каталогу skills (файлы `SKILL.md`) |
| `chains_yaml` | Путь к YAML-конфигурации цепочек |
| `chains_session_dir` | Путь к каталогу сессий оркестрации |
| `base_path` | Корень проекта для построения относительных путей |

### Значения по умолчанию

Layout-пути (`roles_dir`, `skills_dir`, `chains_yaml`) разрешаются при каждом запуске: host-путь при наличии
ресурса в host-проекте, иначе package-путь (fallback) — см. параграф «Runtime layout» выше. Остальные пути фиксируются по корню host-проекта (standalone — package root):

```yaml
task_orchestrator:
    roles_dir: '<host_root или package_root>/docs/agents/roles/team'
    skills_dir: '<host_root или package_root>/docs/agents/skills'
    chains_yaml: '<host_root или package_root>/config/chains.yaml'
    chains_session_dir: '<host_root>/var/sessions'
    base_path: '<host_root>'
```

## Мультидвижковая архитектура

- `AgentRunnerInterface` — контракт движка: `run()`, `getName()`, `isAvailable()`
- `AgentRunnerRegistryService` — реестр по имени → `AgentRunnerInterface`
- `PiAgentRunner` — реализация для pi CLI
- `RetryingAgentRunner` — обёртка с политикой повторов (экспоненциальная задержка)
- `CircuitBreakerAgentRunner` — обёртка Circuit Breaker (closed → open → half_open)
- `RetryableRunnerFactory` — фабрика для создания обёртки с повторами
- Новый движок: создать класс в модуле `AgentRunner`, реализующий `AgentRunnerInterface`. Тег
  `agent.runner` ставится автоматически через на уровне контейнера autoconfiguration (`Kernel::build()` →
  `registerForAutoconfiguration()`) — единообразно для классов модуля `AgentRunner` и любых
  реализаций в других модулях; общий `config/services.yaml` для этого не изменяется. Module-local
  `_instanceof` больше не используется (см. [ADR-012, раздел PHAR-переносимость](../adr/012-module-configuration-convention.md#phar-переносимость-эволюция-автообнаружения-вариант-4)).

Подробнее о повторах и Circuit Breaker — в [Надёжность](reliability.md).

## Deptrac

Архитектурные правила зависимостей между слоями верифицируются через [Deptrac](https://github.com/qossmic/deptrac). Конфигурация — `depfile.yaml`. Результат: **0 violations**.

Deptrac гарантирует, что Domain не зависит от Application/Infrastructure, Integration не нарушает границы, и слои соблюдаются.

Тестовая битая ссылка: [несуществующий файл](nonexistent-broken-link-target.md)
