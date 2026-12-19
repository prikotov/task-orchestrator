---
type: chore
created: 2026-12-18 15:20:00 UTC (1797607200)
due: 
started: 2026-12-18 17:00:31 UTC (1797613231)
completed: 2026-12-18 18:10:47 UTC (1797617447)
cancelled: 
value: V2
complexity: C3
priority: P3
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Тимлид Алекс (pi@glm-5.3-flash~max)
assignee: Бэкендер Левша (pi@glm-5.3-flash~max)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/techdebt-infrastructure-runtime-exceptions
pr: https://github.com/prikotov/task-orchestrator/pull/598
status: done
---

# TASK-techdebt-infrastructure-runtime-exceptions: Убрать голые RuntimeException в Infrastructure и Component

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
В слое Infrastructure и компонентах `src/` осталось **25 голых `new \RuntimeException(...)`** в 11 файлах. Конвенция `exception.md` требует проектных типизированных исключений с интерфейсом категории; сейчас эти ошибки среды/IO не отличимы от случайных runtime-ошибок PHP и не могут быть пойманы по категории.

Затронутые файлы (25 вхождений):
- `Module/DynamicLoop/Infrastructure/Service/ChainSessionWriter.php` (5)
- `Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php` (4)
- `Module/DynamicLoop/Infrastructure/Service/ChainSessionFileStorage.php` (3)
- `Module/DynamicLoop/Infrastructure/Service/JsonlAuditLogger.php` (2)
- `Module/ChainExecution/Infrastructure/Service/Audit/JsonlAuditLoggerService.php` (2)
- `Module/AgentRunner/Infrastructure/Service/Codex/HttpsProxyBridge.php` (2)
- `Component/ModuleSystem/ModuleKernelTrait.php` (2)
- `Component/ModuleSystem/DependencyInjection/TwigCompilerPass.php` (2)
- `Module/ChainDefinition/Infrastructure/Service/Chain/ResolveYamlDynamicPromptsService.php` (1)
- `Module/AgentRunner/Infrastructure/Service/RetryingAgentRunnerService.php` (1)
- `Module/AgentRunner/Infrastructure/Service/Pi/PiJsonlParser.php` (1)

### Варианты или путь решения (Solution Sketch)
Классифицировать каждое место по семантике (ошибка окружения/IO/внешнего сервиса vs внутренний инвариант/некорректные данные) и заменить на проектные исключения по `exception.md`: модульные типизированные исключения в `Infrastructure/Exception` (или `Component/...`), реализующие категорийный интерфейс (`InfrastructureExceptionInterface`/конфигурационный и т.п.). Решение по общему категорийному исключению (`TaskOrchestrator\Common\Exception\InfrastructureException`/интерфейс — в проекте пока отсутствуют) зафиксировать в плане/PR до правок.

### Ожидаемый результат (Expected Result)
В перечисленных файлах нет голых `new RuntimeException(...)`; каждое место бросает проектное типизированное исключение, реализующее интерфейс категории; catch-контракты сохранены; `make check` зелёный.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> Как разработчик, я хочу, чтобы Infrastructure-ошибки (файловая система, внешние сервисы, аудит-логи) были типизированными проектными исключениями с категорийным интерфейсом, чтобы их можно было перехватывать по категории и отличать от дефектов кода.

### Цель по SMART (Goal)
Заменить все 25 голых `\RuntimeException` в 11 файлах Infrastructure/Component на проектные типизированные исключения по конвенции `exception.md`, сохранив catch-контракты и зелёный `make check`, к 2026-12-18.

## 2. Контекст и Границы (Context and Scope)

* **Где делаем:** перечисленные 11 файлов `src/Module/*/Infrastructure/**` и `src/Component/ModuleSystem/**`; при необходимости — новые классы исключений в соответствующих `Infrastructure/Exception/` (и общий категорийный класс/интерфейс в `src/Exception/`, если это решит исполнитель по конвенции).
* **Прецедент:** PR #595/#597 — `DomainExceptionInterface`, `GitIdentityException`, модульные исключения; конвенция `exception.md` (категории, «выбрасываем реализацию, ловим интерфейс», `@throws` интерфейсом в непрезентационных слоях, `previous` при оборачивании).
* **Ключевой риск:** широкие `catch (\RuntimeException)` вне модуля могут перехватывать эти ошибки — карта catch-сайтов и сохранение поведения обязательны (см. R3).
* **Границы (Out of Scope):**
  - голые IAE в Application/Infrastructure (отдельная задача — 58 мест, из отчёта ревью PR #597);
  - `\LogicException` в VO;
  - изменение поведения/сообщений (кроме приведения типа исключения);
  - правка конвенций.

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [ ] **R1 (до правок).** Классификация всех 25 мест по семантике и карта catch-сайтов `\RuntimeException` в `src/`/`apps/`/тестах; решение по иерархии (общий категорийный класс в `src/Exception` vs модульные исключения) зафиксировано в плане/PR.
- [ ] **R2.** Все 25 голых `new RuntimeException(...)` в перечисленных файлах заменены на проектные типизированные исключения, реализующие интерфейс категории; `@throws` в непрезентационных слоях указывает интерфейс.
- [ ] **R3.** Catch-контракты сохранены: ни один внешний перехват не потерян и не расширен (или обновлён осознанно с обоснованием); при оборачивании сохранён `previous`.
- [ ] **R4.** Тесты: обновить/добавить тесты на новые типы (минимум по одному на класс исключения — контракт-тест; существующие ожидания `\RuntimeException` актуализированы).
- [ ] **R5.** `make check` — зелёный.

### 🟡 Желательно (Should Have)
- [ ] **S1.** Сообщения исключений сохранены дословно (или улучшены без утечки чувствительных данных).
- [ ] **S2.** PHPDoc новых классов с обоснованием родителя/категории (как в PR #595).

### ⚫ Won't Have (Не будем делать)
- Не трогать `\RuntimeException` вне перечисленных 11 файлов.
- Не менять условия/логику работы сервисов (только тип исключения).
- Не вводить новые категорийные интерфейсы без опоры на `exception.md` и без обоснования в PR.

## 4. План реализации (Implementation Plan)

*Заполнен исполнителем (Reverse Briefing, Бэкендер Левша, 2026-12-18) до правок.*

#### R1: классификация 25 мест и карта catch-сайтов

Классификация по семантике (категории `exception.md`):

| Категория | Места | Файлы |
|---|---|---|
| Infrastructure (IO/окружение/внешние сервисы) — 19 | #1-#8, #9-#14, #15, #16, #17, #20, #21 | ChainSessionWriter (5), ChainSessionFileStorage (3), JsonlAuditLogger DL (2), JsonlAuditLoggerService CE (2), HttpsProxyBridge (2), PiJsonlParser (1), RetryingAgentRunnerService (1), ResolveYamlDynamicPromptsService (1), temp-файлы Connectivity (2) |
| Configuration (инварианты конфигурации) — 6 | #18, #19 (слот-контракт командного профиля), #22, #23 (реестр модулей), #24, #25 (Twig-пути) | ProductionLikeConnectivityCommandResolverService (2), ModuleKernelTrait (2), TwigCompilerPass (2) |

Карта catch-сайтов (R3): `catch (RuntimeException)` в `src/`/`apps/` — **0 вхождений** (grep); `catch (\Throwable)` — 11 мест, все совместимы с новыми типами (новые классы сохраняют ветку RuntimeException либо LogicException, оба — Throwable):

- `ProductionLikeConnectivityCommandResolverService:95` — catch `\Throwable` → cleanup + `throw $e` (pass-through, контракт сохранён);
- CLI-команды (`OrchestrateCommand`, `RunCommand`, `ValidateConnectivityCommand`), `ResolveChainRunnerService`, `ShellHookExecutorService`, `QualityGateRunnerService`, `RunAgentProcessLifecycleService`, `GitHubRequestInstallationTokenService`, `FilesystemTokenCacheService` — catch `\Throwable`, поведение не меняется.

Карта тестовых ожиданий (подлежат актуализации, R4): `JsonlAuditLoggerTest` (DL), `ResolveYamlDynamicPromptsServiceTest`, `ChainSessionWriterResumeComplexityTest`, `ProductionLikeConnectivityCommandResolverServiceTest`. Не задеваются: `RetryingAgentRunnerTest`/`CircuitBreakerAgentRunnerTest` (stub-throwable от мока inner runner), `AgentRunnerProbeErrorCleanupIntegrationTest` (произвольный throwable), `OrchestrateCommandTest`, `ResolveChainRunnerServiceTest`, `LocalCheckProofRepoFixture` (вне скоупа).

#### Решение по иерархии исключений

По прецеденту PR #595 (`DomainExceptionInterface`, дерево `GitIdentityException`) и конвенции «частные исключения — в своём модуле, в соответствующем слое»:

1. **Категорийные marker-интерфейсы** в `src/Exception/` (общие классы категорий не вводим — «потребности нет, создаётся только контрактный интерфейс», как для `DomainExceptionInterface`):
   - `InfrastructureExceptionInterface extends \Throwable` — ошибки окружения/IO/внешних сервисов;
   - `ConfigurationExceptionInterface extends \Throwable` — неверные/отсутствующие параметры конфигурации.
2. **Модульные исключения** в `{Module}\Infrastructure\Exception\`: базовый класс дерева не final + специфичные final-классы (паттерн GitIdentityException).
3. **Родители по правилу «runtime для I/O, logic для инвариантов»** (ревью PR #590): IO/окружение — `\RuntimeException`; инварианты конфигурации (реестр модулей, Twig-пути, слот-контракт) — `\LogicException`. Родители всех новых классов остаются в ветках RuntimeException/LogicException → все существующие `catch (\Throwable)` сохраняют поведение.
4. **`@throws` — категорийные интерфейсы** (прецедент: `@throws DomainExceptionInterface` в VO).

Состав новых классов: DynamicLoop — `ChainSessionException` (базовый), `SessionNotFoundException`, `InvalidSessionDataException`, `NoActiveSessionException`, `SessionFileStorageException`, `AuditLogException`; ChainExecution — `AuditLogException`; ChainDefinition — `PromptFileReadException`, `ConnectivityCommandProfileException` (Config), `TempPromptFileException`; AgentRunner — `ProxyBridgeStartFailedException`, `StreamCreationFailedException`, `AgentRunErrorException`; Component/ModuleSystem — `ModuleClassNotFoundException`, `InvalidModuleClassException`, `DuplicateTemplatePathException`, `DuplicateTemplateNamespaceException` (Config).

#### Шаги

1. [x] R1: классификация 25 мест + карта catch-сайтов и тестовых ожиданий (выше).
2. [x] Решение по иерархии исключений — зафиксировано выше и будет отражено в PR.
3. [x] Замены по файлам: типы исключений + `@throws` (все 25 мест, 11 файлов).
4. [x] R4: контракт-тесты новых классов (5 файлов) + актуализация существующих ожиданий (5 файлов: 4 ожидания заменены, 1 failure-тест добавлен для CE-логгера).
5. [x] R5: `make check` — зелёный (phpstan, deptrac, psalm, phpmd, phpcs, md-links, validate-todo/roles/language, PHPUnit 2181/7543).

## 5. Критерии приёмки (Definition of Done)

- [x] `grep -rn "new RuntimeException" <11 файлов>` — пусто (было 25; проверено, grep exit 1).
- [x] Каждый заменённый throw бросает проектное исключение с интерфейсом категории (InfrastructureExceptionInterface / ConfigurationExceptionInterface); `@throws` — интерфейсы.
- [x] Catch-контракты сохранены (карта в плане: catch(RuntimeException) — 0, catch(Throwable) — совместимы), тесты зелёные (2181).
- [x] `make check` — зелёный (маркер .make-check.json записан).

## 6. Самопроверка (Verification)

```bash
grep -rn "new RuntimeException" \
  src/Module/DynamicLoop/Infrastructure/Service/ChainSessionWriter.php \
  src/Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php \
  src/Module/DynamicLoop/Infrastructure/Service/ChainSessionFileStorage.php \
  src/Module/DynamicLoop/Infrastructure/Service/JsonlAuditLogger.php \
  src/Module/ChainExecution/Infrastructure/Service/Audit/JsonlAuditLoggerService.php \
  src/Module/AgentRunner/Infrastructure/Service/Codex/HttpsProxyBridge.php \
  src/Component/ModuleSystem/ModuleKernelTrait.php \
  src/Component/ModuleSystem/DependencyInjection/TwigCompilerPass.php \
  src/Module/ChainDefinition/Infrastructure/Service/Chain/ResolveYamlDynamicPromptsService.php \
  src/Module/AgentRunner/Infrastructure/Service/RetryingAgentRunnerService.php \
  src/Module/AgentRunner/Infrastructure/Service/Pi/PiJsonlParser.php
make check
```

## 7. Риски и зависимости (Risks and Dependencies)
- **Риск:** широкие `catch (\RuntimeException)`/`catch (\Throwable)` вокруг сервисов — проверить карту R3.
- **Риск:** объём C3 (11 файлов, 25 мест) — правки механические, но решение по иерархии влияет на deptrac (слои).
- **Зависимостей нет.**

## 8. Источники (Sources)
- Отчёт ревью PR #595: `docs/agents/reports/code-reviewer-backend/2026-12-18_21-22_vo-exceptions-domain-contract-review.md` (OBS-1: 25 голых RuntimeException в Infrastructure).
- Отчёт ревью PR #597: `docs/agents/reports/code-reviewer-backend/2026-12-18_23-23_domain-exceptions-leftovers-review.md` (O-1).
- Конвенция: `docs/conventions/core-patterns/exception.md`.

## 9. Комментарии (Comments)

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-18 15:20:00 UTC (1797607200) | Тимлид Алекс (pi@glm-5.3-flash~max) | Создание задачи |
| 2026-12-18 | Бэкендер Левша (pi@glm-5.3-flash~max) | R1-R5 выполнены: 25 мест заменены на 17 проектных исключений (16 листовых + базовый ChainSessionException) + 2 категорийных интерфейса; контракт-тесты добавлены; make check зелёный (план — раздел 4) |
