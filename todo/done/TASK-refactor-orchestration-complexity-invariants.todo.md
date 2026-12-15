---
type: refactor
created: 2026-12-05 12:04:56 (1796472296)
due: 
started: 2026-12-15 05:55:18 (1797314118)
completed: 2026-12-15 06:14:33 (1797315273)
cancelled: 
value: V2
complexity: C3
priority: P3
cost_plan: 
cost_fact: 
depends_on: TASK-fix-orchestrate-complexity-required
epic: 
author: Аналитик Шерлок (pi@mimo-v2.6-pro~high)
assignee: Архитектор Гэндальф (pi)
consultants: ["Архитектор Локи (pi@mimo-v2.6-pro~high)", "Тимлид Алекс (pi@glm-5.4~high)"]
reviewer: Ревьювер Бэка Пуаро (pi)
approver: 
informed: []
branch: task/orchestration-complexity-invariants
pr: https://github.com/prikotov/task-orchestrator/pull/575
status: done
---

# TASK-refactor-orchestration-complexity-invariants: Гарантировать явный уровень сложности типами модулей ChainExecution и DynamicLoop

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Правило «уровень сложности задаётся всегда явно» сейчас держится на проверках на границе командной строки, но не подкреплено типами: в коде модулей исполнения цепочек (ChainExecution) и динамических циклов (DynamicLoop) зашито значение `3` «по умолчанию», которое молча подставляется, когда уровень не передан (свойства, параметры методов, конструкторы).
- Кому это мешает: команде разработки и архитектору — инвариант «сложность всегда задана» нельзя проверить компилятором, каждый новый вызов вне командной строки (тест, внутренний сервис, будущий потребитель) рискует молча получить уровень C3.
- К чему это приводит: после удаления запасного уровня из CLI (TASK-fix-orchestrate-complexity-required) «тихий дефолт» останется внутри модулей; контракты bash-скрипта, CLI и Application будут жить по разным правилам, а ложное ощущение защищённости приведёт к повторению дефекта при следующем изменении.

### Варианты или путь решения (Solution Sketch)
- Сделать уровень обязательным на контрактах модулей: убрать значения по умолчанию (обязательные параметры) либо ввести тип, исключающий «не задано», для новых запусков; продолжение (resume) по-прежнему берёт уровень из состояния сессии — это законный источник, а не запасной вариант.
- Форму решения (обязательный параметр vs тип; разделение контрактов старта и продолжения) проектирует архитектор до правки кода; реализация — отдельный PR с обоснованием (широкая правка сигнатур в двух модулях).

### Ожидаемый результат (Expected Result)
- Поиском по коду модулей ChainExecution и DynamicLoop не находятся значения сложности «по умолчанию»: новый вызов без уровня либо невозможен (ошибка типов), либо получает ранний понятный отказ — до запуска агента.
- Внешнее поведение системы не меняется (задача типа `refactor`): успешные сценарии работают как раньше, меняется только гарантия контракта.
- Инвариант «сложность всегда задаётся явно» становится проверяемым средствами языка, а не договорённостью при ревью.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> **User Story:** Как архитектор, я хочу, чтобы инвариант «сложность задаётся явно» был гарантирован типами модулей ChainExecution и DynamicLoop, чтобы контракт обязательного уровня нельзя было обойти вызовом вне командной строки.

### Цель по SMART (Goal)
- **S (конкретно):** убрать значения сложности по умолчанию из публичных контрактов Application/Domain/Integration модулей ChainExecution и DynamicLoop (инвентарь — раздел 2), заменив их обязательным параметром либо типом, исключающим «не задано»; для resume сохранить источник «состояние сессии».
- **M (измеримо):** поиск по коду не находит запасных значений; тест на отказ без уровня на раннем шаге зелёный; `vendor/bin/psalm` и Deptrac зелёные.
- **A (достижимо):** правки ограничены заранее описанным инвентарём (проверен поиском 2026-12-05); форму решения проектирует архитектор (Гэндальф), реализацию ведёт бэкендер.
- **R (релевантно):** закрывает техдолг, выявленный при консультациях по TASK-fix-orchestrate-complexity-required (пункты Q4 отчёта Гэндальфа, Q2.3/Q2.4 отчёта Локи).
- **T (ограничено):** отдельный PR после слияния TASK-fix-orchestrate-complexity-required.

## 2. Контекст и Границы (Context and Scope)

*   **Где делаем (инвентарь запасных значений, проверен поиском 2026-12-05; пути и строки актуальны для ветки `task/orchestrate-complexity-required` — перепроверить перед реализацией):**
    > **Пометка архитектора (2026-12-14, Гэндальф):** инвентарь перепроверен поиском в ветке `task/orchestration-complexity-invariants` (HEAD `0c481a86`, после слияния TASK-fix-orchestrate-complexity-required). Все точки подтверждены; сместились только строки `DynamicLoopSessionStateVo.php` (константа :18→:26, дефолт конструктора :31→:39 — из-за расширения PHPDoc в CLI-задаче). Актуализированный список точек правки с действиями и дополнительными PHPDoc-точками — в отчёте проектирования, раздел D2: [отчёт проектирования](../../docs/agents/reports/system-architect-gandalf/2026-12-14_23-08_orchestration-complexity-invariants-design.md).
    - `src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommand.php:27` — `public int $complexity = 3` (конструктор команды).
    - `src/Module/ChainExecution/Application/Service/Chain/StaticExecutionStrategyService.php:47` и `src/Module/ChainExecution/Application/Service/Chain/ConditionalExecutionStrategyService.php:51` — `$command->complexity ?? 3` (плюс оправдывающие комментарии на строках 46 и 50).
    - `src/Module/ChainExecution/Domain/Service/Chain/ChainConfigMapperInterface.php:27,36` — параметры `int $complexity = 3` в `mapStaticChain`/`mapConditionalChain`.
    - `src/Module/ChainExecution/Domain/Service/ChainDefinition/ChainDefinitionProviderInterface.php:35,44` — параметры `int $complexity = 3` в `loadStaticChainConfig`/`loadConditionalChainConfig`.
    - `src/Module/ChainExecution/Integration/Service/ChainDefinition/ChainExecutionDefinitionMapperService.php:68,77,89,108` — те же сигнатуры в реализации.
    - `src/Module/DynamicLoop/Domain/Service/ChainDefinition/ChainDefinitionProviderInterface.php:27` — `int $complexity = 3` в `loadDynamicChainConfig`.
    - `src/Module/DynamicLoop/Domain/Service/DynamicLoopConfigMapperInterface.php:25` — `int $complexity = 3` в `map` (в исходной сводке путь указан как `ChainConfigMapperInterface.php` — фактическое имя файла `DynamicLoopConfigMapperInterface.php`, исправлено при проверке).
    - `src/Module/DynamicLoop/Integration/Service/ChainDefinition/DynamicLoopDefinitionMapperService.php:37,49` — те же сигнатуры в реализации.
    - `src/Module/DynamicLoop/Domain/ValueObject/DynamicLoopSessionStateVo.php:26,39` — константа `DEFAULT_COMPLEXITY = 3` и дефолт конструктора `private int $complexity = self::DEFAULT_COMPLEXITY` (строки актуализированы 2026-12-14; в постановке 2026-12-05 были :18,:31).
    - `src/Module/DynamicLoop/Infrastructure/Service/ChainSessionWriter.php:37` — свойство `private int $complexity = DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY`.
    - `src/Module/DynamicLoop/Integration/Service/ChainExecution/DynamicExecutionStrategy.php:59` — `$command->complexity ?? DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY`.
    - **Исключение (законный источник, не запасной вариант):** `src/Module/DynamicLoop/Integration/Service/ChainExecution/DynamicExecutionStrategy.php:125` — `$command->complexity ?? $state->getComplexity()`: уровень продолжения (resume) берётся из состояния сессии; поведение сохранить без изменений.
*   **Текущее поведение:** уровень сложности обязателен только на CLI-границе; внутри модулей отсутствие уровня молча превращается в `3` (C3) — инвариант «сложность всегда задаётся явно» не гарантирован типами.
*   **Прецеденты для переиспользования:**
    - `tests/Unit/Infrastructure/Service/Chain/ChainSessionWriterResumeComplexityTest.php` — образец теста на отказ: продолжение без поля `complexity` в `session.json` отклоняется; тот же стиль отказа — для нового запуска без уровня.
    - `tests/Unit/Common/Module/ChainExecution/Integration/Service/ChainDefinition/ChainExecutionDefinitionMapperServiceTest.php` — существующие тесты мапперов, где вызовы с явным уровнем станут образцом успешных сценариев.
*   **Критичные конвенции:** [DTO](../../docs/conventions/core-patterns/dto.md) (команды `RunAgentCommand` и аналоги), [Value Object](../../docs/conventions/core-patterns/value-object.md) (`DynamicLoopSessionStateVo`), [Service](../../docs/conventions/core-patterns/service.md) (стратегии исполнения, мапперы), [Use Case](../../docs/conventions/layers/application/use-case.md) (граница Application — место раннего отказа).
*   **Границы (Out of Scope):**
    - CLI-команды `agent:orchestrate`/`agent:run` и их запасной вариант `C3` — TASK-fix-orchestrate-complexity-required (не смешивать: разные слои и разные PR).
    - `docs/agents/skills/run-subagent/scripts/watch-subagent.sh` — TASK-fix-watch-subagent-task-file-complexity-required.
    - Поведение resume и формат `session.json`: уровень из состояния сессии — законный источник; миграцию старых сессий не добавлять (поведения «legacy-сессия = C3» не существует: `ChainSessionWriter` уже отклоняет `session.json` без поля `complexity`).
    - Правило лестницы отклонений `commands_by_complexity` (`RoleConfigVo::resolveCommandByComplexity`) — документированный дизайн маппинга.
    - Внешнее поведение не менять: это `refactor` — без новых функций, без смены кодов выхода и текстов успешных сценариев.
    - Массовое перемещение/переименование файлов и рефакторинг «всего рядом» не делать.
*   **Находки ревью TASK-fix-orchestrate-complexity-required (учесть при удалении запасных уровней, 2026-12-05; источники — раздел 8):**
    - Тест `tests/Unit/Application/UseCase/Command/RunAgent/RunAgentCommandHandlerTest.php:343` `complexityDefaultsToC3` закрепляет запасной уровень Application (`int $complexity = 3`): при удалении запасного значения переписать этот тест тестом отказа — успешный сценарий с явным уровнем плюс отказ без уровня на раннем шаге (Локи, №4).
    - `--task-id` объявлен `VALUE_REQUIRED` у `agent:orchestrate` и `VALUE_OPTIONAL` у `agent:run` при одинаковом поведении (пустое значение = не передано) — привести объявления опции к одному виду (Локи, №7).
    - `TaskComplexityResolverService::fromTaskFile()` ищет `^complexity:` по всему тексту файла, а не только во front matter: строка в теле документа читается как поле. Решить, входит ли строгий разбор front matter в инвариант этой задачи или это отдельное улучшение (Локи, №7).
    - Регистр значения несимметричен: явная опция `--complexity` строга (`c2` — ошибка `Invalid complexity "c2"`), а поле файла читается без учёта регистра (флаг `i` в шаблоне) и `complexity: c2` даёт `C2`. Выровнять поведение либо зафиксировать каноничный регистр как явный контракт (Пуаро, R-2).
    - Пункты про `--task-id` и разбор front matter касаются CLI-границы/резолвера уровня, объявленных в Out of Scope как задача TASK-fix-orchestrate-complexity-required: включить их в объём этой задачи (расширение границ) либо вынести в отдельную мелочёвку — решение фиксирует Архитектор Гэндальф в пункте 1 плана реализации.

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [x] Форма инварианта зафиксирована архитектором до правки кода: обязательный параметр вместо значения по умолчанию либо тип, исключающий «не задано» (для новых запусков); выбранная форма применена единообразно во всех точках инвентаря.
- [x] Весь инвентарь раздела 2 проработан: ни одного запасного значения сложности в контрактах и реализациях модулей ChainExecution и DynamicLoop (default-параметры `int $complexity = 3`, `?? 3`, `?? DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY`, свойства/конструкторы с подстановкой).
- [x] Поведение resume сохранено: уровень из состояния сессии (`DynamicExecutionStrategy:125`) остаётся законным источником и работает как раньше.
- [x] Тест на отказ без уровня на самом раннем шаге (граница Application — до запуска агента): вызов нового запуска без уровня невозможен (ошибка типов) либо отклоняется с понятной ошибкой.
- [x] `vendor/bin/phpunit`, `vendor/bin/psalm` и Deptrac (`make deptrac`) зелёные; существующие успешные сценарии остаются зелёными без изменения ожиданий по выводу.

### 🟡 Желательно (Should Have)
- [x] PHPDoc, описывающие прежние подстановки, приведены в соответствие с новым контрактом: комментарии «совпадает с `int $complexity = 3` в `ChainDefinitionProviderInterface`» (`StaticExecutionStrategyService:46`, `ConditionalExecutionStrategyService:50`) и «дефолт подставляет CLI-граница» (`ChainConfigMapperInterface`).
- [x] Единый стиль отказа в тестах (образец — `ChainSessionWriterResumeComplexityTest`).

### 🟢 Опционально (Could Have)
- [ ] Сократить дублирование сигнатур между Domain-интерфейсами и Integration-реализациями, если выбранный архитектором вариант это допускает без смены слоёв.

### ⚫ Не будем делать (Won't Have)
- [ ] Не менять CLI-команды, их опции и коды выхода (задача TASK-fix-orchestrate-complexity-required).
- [ ] Не менять поведение resume и формат `session.json`; не добавлять миграцию старых сессий.
- [ ] Не трогать `watch-subagent.sh` и правило лестницы отклонений `commands_by_complexity`.
- [ ] Не менять внешнее поведение успешных сценариев (это `refactor`, не `fix`/`feat`).
- [ ] Не делать массовые перемещения/переименования и рефакторинг за пределами инвентаря.

## 4. План реализации (Implementation Plan)
1. [x] Архитектор (Гэндальф): выбрать и зафиксировать форму инварианта (обязательный параметр vs тип; разделение контрактов старта и продолжения либо проверка связки уровня и resume на границе Application), актуализировать инвентарь раздела 2.
   > **Выполнено 2026-12-14 (Гэндальф).** Зафиксированная форма: обязательный `int $complexity` без default там, где resume не существует (`RunAgentCommand` — с переносом параметра после `$task`; Domain-интерфейсы и Integration-реализации мапперов/провайдеров; конструктор `DynamicLoopSessionStateVo` без дефолта и без константы `DEFAULT_COMPLEXITY`); для `OrchestrateChainCommand` сохраняется `?int $complexity = null` (null законен только для resume) + ранний отказ на границе Application в `OrchestrateChainCommandHandler::__invoke()` (новый запуск без уровня → новое `MissingComplexityException` до загрузки цепочки и запуска агента). Разделение контрактов Start/Resume отклонено (потребовало бы правок CLI — запрещено Won't Have). В стратегиях `?? 3`/`?? DEFAULT_COMPLEXITY` заменяются отказом `?? throw new LogicException(...)`; resume-источник `DynamicExecutionStrategy:125` не меняется; `ChainSessionWriter` — nullable-свойство + guard в `writeSessionJson()`. CLI-правки не требуются (уже передают уровень явно). Решение по находкам ревью CLI-границы — вынести отдельной задачей (раздел 9). Полный отчёт с обоснованием по конвенциям, актуализированным инвентарём (D2), планом для бэкендера и списком тестов (~86 точек, ~15 файлов): [отчёт проектирования](../../docs/agents/reports/system-architect-gandalf/2026-12-14_23-08_orchestration-complexity-invariants-design.md). Путь нового теста отказа: `tests/Unit/Common/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommandHandlerComplexityRequiredTest.php`.
   > **Пересмотр (2026-12-15, Гэндальф, по директиве владельца).** Форма ниже границы Application изменена: `execute()` контракта `ExecutionStrategyInterface` получает обязательный `int $complexity` третьим параметром — уровень резолвится handler'ом один раз после guard'а; рантайм-защиты `?? throw new LogicException(...)` в трёх стратегиях и их guard-тесты (Should) удаляются — not-null гарантирует сам тип. Guard границы Application (`MissingComplexityException`), resume-путь (`?? $state->getComplexity()`), `ChainSessionWriter` и CLI не меняются; `?int` в `OrchestrateChainCommand` остаётся (resume передаёт null — неустранимо без правок CLI). Требуется дополнение ADR-006 (датированный блок по образцу ADR-012). Выбранная форма, отклонённые варианты, карта правок (R4) и обновлённый тест-план (R5) — раздел «Пересмотр D1.1 (2026-12-15, по директиве владельца)» отчёта: [отчёт проектирования](../../docs/agents/reports/system-architect-gandalf/2026-12-14_23-08_orchestration-complexity-invariants-design.md). Реализация пересмотра — за бэкендером, после неё обязательны повторные ревью (прежние APPROVE относились к доредакционной форме); статус задачи и судьбу PR #575 определяет тимлид.
2. [x] Бэкендер: применить решение по инвентарю — от Domain-интерфейсов и [Value Object](../../docs/conventions/core-patterns/value-object.md) к Integration/Infrastructure и вызывающим сервисам; resume-путь не менять.
   > **Выполнено 2026-12-15 (Левша).** 15/15 точек D2; новый `MissingComplexityException`; guard первым действием handler'а; CLI/apps не тронуты; resume-источник не изменён. Самопроверка: исправлено 24 дефекта форматирования, новых нарушений стиля нет.
3. [x] Тесты: отказ без уровня на раннем шаге + успешные сценарии с явным уровнем (по образцам из раздела 2).
   > **Выполнено 2026-12-15 (Левша).** Новый `OrchestrateChainCommandHandlerComplexityRequiredTest` (3 сценария, отказ до любого I/O); `complexityDefaultsToC3` переписан тестом отказа `complexityIsRequired`; guard-тесты трёх стратегий; ~70 конструирований с явным уровнем; 18 resume-точек с законным `null`.
4. [x] Самопроверка (раздел 6): поиск по коду на запасные значения, полный прогон тестов, Psalm, Deptrac.
   > **Выполнено 2026-12-15 (Левша, повторено ревьюверами).** grep — 0 подстановок (единственный законный `??` — resume-источник); PHPUnit 2101/2101; Psalm 0 ошибок; Deptrac 0 нарушений; `make check` зелёный (маркер на кодовом коммите `61b2260b`). Ревью: Пуаро APPROVE (M-1 устранён, верификация 2026-12-15), Гэндальф APPROVE.

## 5. Критерии приёмки (Definition of Done)
- [x] Поиск по `src/Module/ChainExecution` и `src/Module/DynamicLoop` не находит запасных значений сложности (образцы для проверки: `grep -rnE "complexity = 3|complexity \?\? 3|\?\? DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY" src/Module/ChainExecution src/Module/DynamicLoop` — 0 совпадений-подстановок); единственное допустимое исключение — значение, прочитанное из состояния сессии при resume (`DynamicExecutionStrategy:125`).
- [x] Тест на отказ без уровня на самом раннем шаге (граница Application, до запуска агента) добавлен и зелёный; путь тест-файла зафиксировать в плане реализации (ориентир — `tests/Unit/Common/Module/...`).
- [x] `vendor/bin/phpunit` зелёный; `vendor/bin/psalm` зелёный; `make deptrac` (или `vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress`) зелёный.
- [x] Внешнее поведение не изменилось: успешные сценарии тестов не меняли ожидания по выводу и кодам.
- [x] PHPDoc из пункта Should обновлены либо зафиксировано решение оставить их с обоснованием.
- [x] `php vendor/bin/todo-md validate TASK-refactor-orchestration-complexity-invariants --strict`, `make validate-todo` и `make md-links` зелёные (известные 5 битых ссылок в `docs/agents/reports/code-reviewer-backend/2026-12-05_13-23_ci-drop-phpunit-duplicate-review.md` чинятся в PR #553 — новых битых ссылок не добавлять).

## 6. Самопроверка (Verification)
```bash
grep -rnE "complexity = 3|complexity \?\? 3|\?\? DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY" \
  src/Module/ChainExecution src/Module/DynamicLoop    # поиск запасных значений (после правки — 0)
vendor/bin/phpunit        # полный прогон — регрессии
vendor/bin/psalm          # статический анализ
make deptrac              # архитектурные зависимости слоёв
php vendor/bin/todo-md validate TASK-refactor-orchestration-complexity-invariants --strict
make validate-todo
make md-links
```

**Самопроверка автора постановки (2026-12-05, Аналитик Шерлок):**
- ✅ Инвентарь (раздел 2) проверен поиском по коду автором: все перечисленные строки подтверждены; найдена и исправлена одна ошибка исходной сводки (имя файла `DynamicLoopConfigMapperInterface.php`); подтверждено, что `DynamicExecutionStrategy:125` — resume-источник, а не подстановка.
- ✅ `grep` из раздела 6 прогнан автором ДО правки: находит перечисленные подстановки (это текущее состояние, см. раздел 2) — критий приёмки «0 совпадений» достижим только после реализации.
- ✅ `php vendor/bin/todo-md validate TASK-refactor-orchestration-complexity-invariants --strict` и `make validate-todo` — прогнаны автором при публикации постановки.
- ⚠️ `make md-links` — прогнано автором: красный из-за 5 известных битых ссылок в `docs/agents/reports/code-reviewer-backend/2026-12-05_13-23_ci-drop-phpunit-duplicate-review.md` (чинятся в PR #553); новые битые ссылки файлами задач не добавлены.
- ❌ `vendor/bin/phpunit`, `vendor/bin/psalm`, `make deptrac` — не проверено автором: постановка не меняет код, критерии относятся к реализации. Прогонит Бэкендер Левша (реализация) перед запросом ревью; архитектурное ревью — Гэндальф.

## 7. Риски и зависимости (Risks and Dependencies)
- **Риск (высокий):** широкая правка сигнатур в двух модулях (ChainExecution, DynamicLoop) — по AGENTS.md масштабный рефакторинг допустим только отдельным PR с обоснованием; смешивать с CLI-задачей запрещено.
- **Риск (высокий):** массовые правки (десятки файлов и вызовов, включая тестовые) — только с подтверждения владельца (AGENTS.md). До подтверждения реализацию не начинать.
- **Риск (средний):** инвентарь может сместиться после слияния TASK-fix-orchestrate-complexity-required (там правятся PHPDoc и часть точек Application) — поэтому запускать после её слияния и перепроверить инвентарь поиском до правок.
- **Риск (средний):** nullable-уровень сейчас означает и «не задано для нового запуска», и «взять из сессии при resume»; при разделении контрактов не потерять resume-путь (критерий приёмки прямо требует сохранения поведения).
- **Риск (низкий):** около 40 тестовых вызовов без уровня (сводка архитекторов: `OrchestrateCommandTest`, `RunCommandTest`, `AgentRunCommandProfileIntegrationTest`) могут касаться Application-контракта; успешные сценарии должны передавать уровень явно, ожидания не менять.
- **Зависимости и связи (по ID):**
  - TASK-fix-orchestrate-complexity-required — `depends_on`: запускать после её слияния (инвентарь может сместиться; источник техдолга — раздел 9 этой задачи и Q4 отчёта Гэндальфа).
  - TASK-fix-watch-subagent-task-file-complexity-required — смежная (общий инвариант «сложность задаётся явно», файлы не пересекаются); очередность не важна.
- **Консультации подготовки постановки:** Архитектор Гэндальф (Q4: состав техдолга и три пункта), Архитектор Локи (Q2.3–Q2.4: тихие подстановки и их судьба).

## 8. Источники (Sources)
- `docs/agents/reports/system-architect-gandalf/2026-12-05_16-42_orchestrate-complexity-required-design.md` — Q4: вынести в задачу о техдолге (инвариант Application, убрать фолбэки стратегий и dynamic start, политика legacy-сессий).
- `docs/agents/reports/system-architect-loki/2026-12-05_16-45_task-fix-orchestrate-complexity-required-consultation.md` — Q2.3–Q2.5: инвентарь тихих подстановок, опровержение «legacy = C3».
- TASK-fix-orchestrate-complexity-required — раздел 9 (владелец подтвердил заведение обеих задач 2026-12-05).
- [DTO](../../docs/conventions/core-patterns/dto.md), [Value Object](../../docs/conventions/core-patterns/value-object.md), [Service](../../docs/conventions/core-patterns/service.md), [Use Case](../../docs/conventions/layers/application/use-case.md) — конвенции для типов классов, которые задача дорабатывает.
- `tests/Unit/Infrastructure/Service/Chain/ChainSessionWriterResumeComplexityTest.php` — образец теста на отказ.
- `docs/agents/reports/system-architect-loki/2026-12-05_20-29_task-fix-orchestrate-complexity-required-architectural-review.md` — находки №4 (`complexityDefaultsToC3`) и №7 (`--task-id`, разбор `^complexity:` вне front matter), учтённые в разделе 2.
- `docs/agents/reports/code-reviewer-backend/2026-12-05_20-29_orchestrate-complexity-required-review.md` — R-2 (регистр значения `complexity`: строгая опция vs чтение файла без учёта регистра), учтён в разделе 2.

## 9. Комментарии (Comments)

**Открытые вопросы и допущения (2026-12-05, Аналитик Шерлок):**
- **Форма инварианта — открытый вопрос:** обязательный параметр vs тип, исключающий «не задано»; разделение контрактов старта и продолжения (Start/Resume) vs проверка связки уровня и resume на границе Application. Решение проектирует Архитектор Гэндальф (это и закреплено в `assignee`: по решению владельца 2026-12-05 проектирование ведёт архитектор, реализацию — бэкендер по матрице ответственности типа `refactor`). До зафиксированного решения задача не стартует в реализации.
  > **Решение (2026-12-14, Архитектор Гэндальф):** вопрос закрыт — обязательный параметр без default для контрактов без resume + проверка связки «уровень + resume» на границе Application (`OrchestrateChainCommandHandler`) для `OrchestrateChainCommand`; разделение Start/Resume и тип-обёртка отклонены (правки CLI запрещены Won't Have; конвенция DTO запрещает VO в публичных Application DTO). Обоснование — раздел D1 отчёта: [отчёт проектирования](../../docs/agents/reports/system-architect-gandalf/2026-12-14_23-08_orchestration-complexity-invariants-design.md). Реализацию можно начинать после подтверждения владельца массовых правок тестов (раздел 7).
- **Тип задачи `refactor`:** категории `techdebt` в справочнике типов todo-md нет; техдолг оформлен как `refactor` с сохранением пометки «технический долг» в тексте. В отчётах архитекторов фигурирует рабочее имя `TASK-techdebt-orchestration-complexity-invariants`; владелец утвердил ID `TASK-refactor-orchestration-complexity-invariants` (2026-12-05) — это одна и та же задача.
- **Пункт 3 из Q4 отчёта Гэндальфа (политика legacy `session.json`) НЕ включён в объём:** по Q5 отчёта Локи поведения «legacy-сессия = C3» не существует — `ChainSessionWriter` уже отклоняет `session.json` без поля `complexity` (тест `ChainSessionWriterResumeComplexityTest`). Открытый вопрос: если в `var/sessions` есть старые сессии без поля — решение по ним (явный уровень или отказ) вынести в отдельную задачу; проверку каталога выполняет исполнитель при старте.
  > **Проверка выполнена (2026-12-14, Гэндальф):** в `var/sessions` 67 файлов `session.json`, из них 66 без поля `complexity` (локальные сессии до появления поля; каталог в `.gitignore`). Отказ уже работает (`ChainSessionWriter::resumeSession()`), миграция не нужна и запрещена Won't Have. Судьба локальных артефактов (удалить/архивировать/оставить) — гигиеническое решение владельца, при желании отдельная микрозадача; блокером не является. См. D3.2 отчёта.
- **Допущение:** инвентарь актуален для ветки `task/orchestrate-complexity-required` на 2026-12-05; после слияния TASK-fix-orchestrate-complexity-required строки могут сместиться — перепроверка поиском обязательна (пункт плана 1).
- **Оценка `complexity: C3`** (по справочнику COMPLEXITY.md — сложная задача с множеством зависимостей): два модуля, три слоя (Domain/Application/Integration), обязательное архитектурное решение и широкая правка сигнатур. Исполнитель вправе скорректировать оценку до C2, если выбранный архитектором вариант сведёт правку к механической замене сигнатур (по AGENTS.md сложность корректирует исполнитель).
  > **Пометка (2026-12-14, Гэндальф):** оставляю C3 — правка не механическая: guard границы Application, новое исключение, перенос параметра DTO и ~86 тестовых точек в ~15 файлах (D3.4, D4.3 отчёта).
- **Оценка `value: V2`** (по справочнику VALUES.md — средняя ценность): задача повышает надёжность и поддерживаемость существующих функций (защита от тихих подстановок), прямой пользовательской ценности не даёт; `priority: P3` — решение владельца 2026-12-05.
- **Границы объёма находок ревью (раздел 2, 2026-12-05) — открытый вопрос:** пункты про `--task-id` (`VALUE_REQUIRED`/`VALUE_OPTIONAL`) и строгий разбор front matter формально относятся к CLI-границе/резолверу уровня, исключённым из Out of Scope этой задачи. Объём (включить сюда с расширением границ vs отдельная мелочёвка) и форму инварианта разбора файла фиксирует Архитектор Гэндальф; решение о каноничном регистре значения (Пуаро, R-2) — либо выравнивание поведения, либо явный контракт в документации — фиксируется там же или этапом техписателя.
  > **Решение (2026-12-14, Архитектор Гэндальф):** все три находки (`--task-id`, строгий front matter, регистр значения) НЕ включаются в эту задачу — они живут в Presentation-слое (CLI-команды и `TaskComplexityResolverService`), правки которого запрещены Won't Have, и меняют внешнее поведение (не refactor). Вынести ОДНОЙ смежной задачей (предлагаемый ID `TASK-fix-complexity-input-contract`, тип fix, C1–C2): все три пункта в одних файлах Presentation — один маленький PR; заведение файла задачи — за тимлидом. Каноничный регистр рекомендован верхний (C0–C5); окончательное решение (выравнивание vs документирование) — за исполнителем той задачи с ревью. Мотивировка — D3.1 отчёта: [отчёт проектирования](../../docs/agents/reports/system-architect-gandalf/2026-12-14_23-08_orchestration-complexity-invariants-design.md).

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-05 12:04:56 (1796472296) | Аналитик Шерлок (pi@mimo-v2.6-pro~high) | Создание задачи |
| 2026-12-05 13:54:17 (1796478857) | Аналитик Шерлок (pi@mimo-v2.6-pro~high) | Дополнение раздела 2 находками ревью (Локи №4, №7; Пуаро R-2): тест complexityDefaultsToC3 переписать тестом отказа, согласовать VALUE_REQUIRED/VALUE_OPTIONAL у --task-id, решить строгий разбор front matter и регистр значения complexity; источники добавлены в раздел 8 |
| 2026-12-14 23:01:31 (1797264091) | Тимлид Алекс (pi@glm-5.3-flash) | Старт работ по подтверждению владельца: status in_progress, ветка task/orchestration-complexity-invariants |
| 2026-12-14 23:08:00 (1797264480) | Архитектор Гэндальф (pi) | Проектирование (пункт 1 раздела 4) выполнено: форма инварианта зафиксирована (обязательный параметр + guard границы Application для resume-контракта), инвентарь раздела 2 перепроверен и актуализирован (строки DynamicLoopSessionStateVo :26,:39), решения по открытым вопросам раздела 9 (находки CLI-границы — отдельной задачей; legacy-сессии проверены; C3 оставлен). Отчёт: docs/agents/reports/system-architect-gandalf/2026-12-14_23-08_orchestration-complexity-invariants-design.md |
| 2026-12-14 17:51:25 (1797270685) | Тимлид Алекс (pi) | Реализация завершена: 15/15 точек D2, новый MissingComplexityException, guard в OrchestrateChainCommandHandler, тесты по D4.2–D4.3; ревью Пуаро APPROVE (верификация 2026-12-15), архитектурное Гэндальф APPROVE; make check зелёный; PR #575 |
| 2026-12-15 12:01:08 (1797310868) | Архитектор Гэндальф (pi) | Пересмотр формы по директиве владельца: обязательный int $complexity в execute() стратегий вместо рантайм-защит (not-null гарантирует тип); пометка в пункте 1 раздела 4, раздел «Пересмотр D1.1 (2026-12-15, по директиве владельца)» отчёта проектирования (R1–R7: форма, отклонённые варианты, дополнение ADR-006, карта правок, тест-план, Won't Have, дельта объёма) |
| 2026-12-15 05:33:34 (1797312814) | Тимлид Алекс (pi) | Пересмотр D1.1 по директиве владельца (not null без лишнего кода): рантайм-защиты стратегий удалены, execute() получил обязательный int $complexity, ADR-006 дополнен; ревью пересмотра Пуаро APPROVE и Гэндальф APPROVE; PR #575 |
| 2026-12-15 06:14:33 (1797315273) | Тимлид Алекс (pi) | Упрощение комментариев по директиве владельца — только невидимое из кода (выполнил Тони, верификация Пуаро APPROVE); PR #575 |
