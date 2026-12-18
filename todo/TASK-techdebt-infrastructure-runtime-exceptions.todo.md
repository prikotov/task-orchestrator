---
type: chore
created: 2026-12-18 15:20:00 UTC (1797607200)
due: 
started: 2026-12-18 17:00:31 UTC (1797613231)
completed: 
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
pr: 
status: in_progress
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

*Заполняется исполнителем перед стартом. Ориентир:*

1. [ ] R1: классификация 25 мест + карта catch-сайтов и тестовых ожиданий.
2. [ ] Решение по иерархии исключений (категорийный класс/интерфейс в `src/Exception` и/или модульные), зафиксировать в PR.
3. [ ] Замены по файлам (по модулю/компоненту на коммит): типы исключений + `@throws`.
4. [ ] R4: контракт-тесты и обновление существующих тестов.
5. [ ] R5: `make check` — зелёный.

## 5. Критерии приёмки (Definition of Done)

- [ ] `grep -rn "new RuntimeException" <11 файлов>` — пусто (было 25).
- [ ] Каждый заменённый throw бросает проектное исключение с интерфейсом категории; `@throws` — интерфейсы.
- [ ] Catch-контракты сохранены (карта в плане/PR), тесты зелёные.
- [ ] `make check` — зелёный.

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
