---
type: fix
created: 2026-11-11 03:44:58 (1794368698)
due: 
started: 2026-12-05 12:47:18 (1796474838)
completed: 2026-12-05 15:55:40 (1796486140)
cancelled: 
value: V3
complexity: C2
priority: P3
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Тимлид Алекс (pi)
assignee: Бэкендер Левша (pi)
consultants: ["Архитектор Гэндальф (pi@k3.1-pro~high)", "Архитектор Локи (pi@mimo-v2.6-pro~high)", "Тестировщик Бэка Хаус (pi@glm-5.3-flash~high)", "Аналитик Шерлок (pi@mimo-v2.6-pro~high)"]
reviewer: Ревьювер Бэка Пуаро (pi)
approver: Тимлид Алекс (pi@glm-5.4~high)
informed: []
branch: task/orchestrate-complexity-required
pr: https://github.com/prikotov/task-orchestrator/pull/554
status: done
---

# TASK-fix-orchestrate-complexity-required: Убрать фолбэк C3 в agent:orchestrate — требовать явный уровень сложности

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- CLI-команды `agent:orchestrate` и `agent:run` при отсутствии `--complexity` и поля `complexity` в файле задачи (`--task-id`) молча применяют фолбэк `C3` (`OrchestrateCommand::resolveComplexity()`, `TaskComplexityResolverService::resolve()`/`fromTaskFile()`).
- Это тот же паттерн «тихого дефолта», что устранён в `watch-subagent.sh` (TASK-fix-watch-subagent-complexity-required): выбор уровня невидим, а его влияние на команду роли (отклонения `commands_by_complexity`) неочевидно.

### Варианты или путь решения (Solution Sketch)
- Сделать уровень обязательным: запуск без `--complexity` и без `--task-id` (или без валидного поля `complexity` в файле задачи) — ошибка валидации на CLI-границе, с фиксированными кодами выхода и текстами ошибок.
- Правила держать в общем сервисе `TaskComplexityResolverService` (команды только переводят ошибку в свои коды выхода); показать выбранный уровень в выводе `--dry-run`; синхронизировать документацию и CHANGELOG.

### Ожидаемый результат (Expected Result)
- Уровень сложности задаётся явно (или читается из валидного файла задачи/эпика) у обоих исполнителей, молчаливого фолбэка `C3` нет; выбранный уровень видно в выводе `--dry-run`; выбранная команда роли детерминирована и описана в документации честно (отклонения `commands_by_complexity` есть у 3 ролей из 10).

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> **User Story:** Как владелец оркестратора, я хочу единообразную дисциплину сложности у обоих исполнителей (`watch-subagent.sh`, `agent:orchestrate`, `agent:run`), чтобы уровень задавался явно, а его применение к команде роли было наблюдаемым.

### Цель по SMART (Goal)
- Убрать фолбэк `C3` из CLI-резолва сложности команд `agent:orchestrate` и `agent:run` (общий сервис `TaskComplexityResolverService`): запуск без источника уровня — ошибка с фиксированным кодом выхода (5 у `agent:orchestrate`, 1 у `agent:run`) и текстом; выбранный уровень отображается строкой в выводе `--dry-run`; тесты и синхронизированная документация — один PR.
- Честная формулировка цели (по замечанию Архитектора Локи, Q3): это фикс **входа** и **видимости**, а не «тиры моделей включаются всегда» — отклонения `commands_by_complexity` есть у 3 ролей из 10 (`levsha`, `tony`, `puaro`), и даже явный уровень выбирает команду по лестнице отклонений (ближайший отклонённый уровень ≥ запрошенного, иначе ≤).

## 2. Контекст и Границы (Context and Scope)

*   **Где делаем (инвентарь затронутого, пути и строки проверены 2026-12-05; перепроверить перед реализацией):**
    - Код (CLI-граница, Presentation): `apps/console/src/Module/Orchestrator/Command/OrchestrateCommand.php` (строки 76 — `DEFAULT_COMPLEXITY`, 109 — описание опции `--complexity` «по умолчанию C3», 285–306 — `resolveComplexity()`); `apps/console/src/Module/Orchestrator/Service/TaskComplexityResolverService.php` (35 — `return self::DEFAULT_COMPLEXITY;`, 82 — то же в `fromTaskFile()`); `apps/console/src/Module/Orchestrator/Service/TaskComplexityResolverServiceInterface.php`; `apps/console/src/Module/Orchestrator/Command/RunCommand.php` (57 — описание опции `--complexity` «по умолчанию C3», 88 — вызов `resolve()`).
    - Неверные PHPDoc (описывают изменяемый контракт): `src/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommand.php:28-40` («CLI … > C3», «legacy-сессия без поля трактуется как C3» — ложь), `src/Module/DynamicLoop/Domain/ValueObject/DynamicLoopSessionStateVo.php:15-18` («Сессии, созданные до появления поля complexity, считаются C3» — ложь).
    - Тесты: `tests/Unit/Console/Module/Orchestrator/Command/OrchestrateCommandTest.php` (≈20 вызовов `execute()` без уровня), `tests/Unit/Console/Module/Orchestrator/Command/RunCommandTest.php` (≈17), `tests/Integration/Console/AgentRunCommandProfileIntegrationTest.php` (≈4); отдельного модульного теста `TaskComplexityResolverService` нет. Образец теста на отказ: `tests/Unit/Infrastructure/Service/Chain/ChainSessionWriterResumeComplexityTest.php`.
    - Документация: `docs/guide/roles.md:149-157`, `docs/guide/cli.md:44,154`, `docs/guide/troubleshooting.md:354,375-376`, `README.md`, `README.en.md`, `README.zh.md`, `docs/agents/skills/task-orchestrator/SKILL.md` и его `README.md`, `docs/agents/skills/brainstorm/SKILL.md`.
*   **Текущее поведение:** при отсутствии `--complexity`, `--task-id` и (для `--resume`) уровня в `session.json` CLI молча подставляет `C3`; `--dry-run` не показывает выбранный уровень; PHPDoc утверждает, что «legacy-сессия = C3», — код и тест это опровергают.
*   **Объём (In Scope):**
    - `agent:run` — в объёме: он и `agent:orchestrate` используют общий сервис `TaskComplexityResolverService`, изменение «только orchestrate» сломало бы единый контракт (Архитектор Локи, D1; Архитектор Гэндальф, Q2).
    - `--dry-run` без уровня — ошибка, как при реальном запуске (валидация dry-run обязана повторять валидацию реального запуска).
    - Исключения из требования уровня: `--validate-config` (сложность не используется, ранний выход до резолва) и `--resume` (источник — `complexity` из `session.json`).
    - Неверные комментарии в коде (PHPDoc), описывающие изменяемый контракт, — в объёме.
*   **Прецеденты для переиспользования:** `tests/Unit/Infrastructure/Service/Chain/ChainSessionWriterResumeComplexityTest.php` — образец теста на отказ (сессия без поля `complexity` отклоняется); `OrchestrateCommandTest` (раздел `--validate-config`) — образец тестов раннего выхода; `docs/agents/reports/system-architect-gandalf/2026-12-05_16-42_orchestrate-complexity-required-design.md`, Q7 — готовые тексты ошибок и формы проб.
*   **Критичные конвенции:** [Консольная команда (Console Command)](../../docs/conventions/layers/presentation/console-command.md) (`OrchestrateCommand`, `RunCommand`), [Сервис (Service)](../../docs/conventions/core-patterns/service.md) (`TaskComplexityResolverService` и его интерфейс), [DTO](../../docs/conventions/core-patterns/dto.md) (`OrchestrateChainCommand`), [Value Object](../../docs/conventions/core-patterns/value-object.md) (`DynamicLoopSessionStateVo`), [Enum](../../docs/conventions/core-patterns/enum.md) (`OrchestrateExitCodeEnum`).
*   **Границы (Out of Scope):**
    - Domain и Application: скрытый `C3` остаётся в `StaticExecutionStrategyService:47`, `ConditionalExecutionStrategyService:51`, `RunAgentCommand.php:27`, default-параметрах `int $complexity = 3` интерфейсов `ChainConfigMapperInterface` (`src/Module/ChainExecution/Domain/Service/Chain/ChainConfigMapperInterface.php:27,36`) и `ChainDefinitionProviderInterface` (`src/Module/ChainExecution/Domain/Service/ChainDefinition/ChainDefinitionProviderInterface.php:35,44`) — отдельная задача `TASK-refactor-orchestration-complexity-invariants` (в отчётах архитекторов — `TASK-techdebt-orchestration-complexity-invariants`), см. раздел 7.
    - Миграция старых сессий DynamicLoop — вне объёма. При этом поведения «устаревшая сессия = C3» **не существует**: сессия без поля `complexity` уже отклоняется ошибкой (`src/Module/DynamicLoop/Infrastructure/Service/ChainSessionWriter.php:230-237`, тест `tests/Unit/Infrastructure/Service/Chain/ChainSessionWriterResumeComplexityTest.php`); миграцию/восстановление старых `session.json` не добавлять.
    - `watch-subagent.sh` (дефект: файл задачи без поля `complexity` даёт молчаливый `C0`) — отдельная задача `TASK-fix-watch-subagent-task-file-complexity-required`.
    - Лестница отклонений `RoleConfigVo::resolveCommandByComplexity` (ближайший отклонённый уровень ≥ запрошенного, иначе ≤) — документированный дизайн маппинга, не менять.

## 3. Требования, MoSCoW (Requirements)

### Матрица семантики ошибок (зафиксировать до правки кода)

Источники уровня: `--complexity` (explicit) > поле `complexity` файла `--task-id` > ошибка. Значения по умолчанию нет ни в одном случае.

| Случай | `agent:orchestrate` | `agent:run` |
| :--- | :--- | :--- |
| Нет уровня: нет `--complexity` и нет `--task-id` (новый запуск, в т.ч. `--dry-run`) | Код **5** (`OrchestrateExitCodeEnum::invalidConfig`); `[ERROR] Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.`; план и запуск не выполняются | Код **1** (`Command::FAILURE`); тот же текст; профиль и раннер не запускаются |
| `--task-id` задан, файла задачи нет / найден неоднозначно / не читается | Код **5**; существующие тексты (`Expected exactly one task file…` и др.); уровень не подставляется | Код **1**; те же тексты |
| Файл найден, поля `complexity` нет | Код **5**; `Missing complexity in task "<TASK-ID>": expected "complexity: C0-C5" or explicit --complexity.` | Код **1**; тот же текст |
| Поле `complexity` невалидно (вне C0–C5) | Код **5**; существующий текст `Invalid complexity "<значение>" in task "<TASK-ID>".` | Код **1**; тот же текст |
| `--dry-run` без уровня | Код **5**; `Complexity is required…`; план не печатается | Не применимо (опции `--dry-run` нет) |
| `--resume` без уровня | Уровень — из `session.json`; ошибок уровня нет; `--task-id` при resume игнорируется, `--complexity` — осознанное переопределение | Не применимо (опции `--resume` нет) |
| `--validate-config` без уровня | Код **0** (ранний выход до резолва: сложность не используется) | Не применимо (опции `--validate-config` нет) |

### 🔴 Обязательно (Must Have)
- [x] Матрица семантики ошибок выше реализована без отступлений; тексты ошибок — из матрицы (зафиксированы до правки кода).
- [x] Запуск `agent:orchestrate` без источника уровня, включая `--dry-run`, — ошибка с кодом **5** (`OrchestrateExitCodeEnum::invalidConfig`, см. [Enum](../../docs/conventions/core-patterns/enum.md)) и текстом `Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.`; план и запуск не выполняются.
- [x] Запуск `agent:run` без источника уровня — ошибка с кодом **1** (`Command::FAILURE`) и тем же текстом; профиль и раннер не запускаются. Код выхода `agent:run` не менять (кода 5 у него нет; смена — отдельное решение о CLI-совместимости).
- [x] Файл задачи/эпика без поля `complexity` — ошибка `Missing complexity in task "<TASK-ID>": expected "complexity: C0-C5" or explicit --complexity.`; невалидное поле — существующий текст `Invalid complexity…`; уровень в обоих случаях не подставляется. Коды выхода — по матрице (5 / 1).
- [x] Исключения: `--validate-config` и `--resume` работают без уровня. Для `--resume`: уровень — из `session.json`, `--task-id` игнорируется, `--complexity` — переопределение (модель процесса, решения 2.3 и 2.6). Закрепить unit-тестами: «resume без опции передаёт `null` в Application», «resume + `--complexity=C4` передаёт `4`», «resume + `--task-id` передаёт уровень `session.json`».
- [x] Единый источник правил — [Service](../../docs/conventions/core-patterns/service.md) `TaskComplexityResolverService`: исключение `InvalidArgumentException` возбуждает сервис, [Console Command](../../docs/conventions/layers/presentation/console-command.md) только переводят его в свои коды выхода; `null` из сервиса не выходит (nullable остаётся только на границе resume в `OrchestrateCommand`). Контракт без смены сигнатур (Архитектор Гэндальф, Q1): `resolve(?string $complexityOption, ?string $taskId, ?string $workingDir): int`, `fromOption(string $complexityOption): int`, `fromTaskFile(string $taskId, ?string $workingDir): int`; порядок `resolve()`: explicit → task file → `InvalidArgumentException`. Удалить `DEFAULT_COMPLEXITY` из интерфейса сервиса и `OrchestrateCommand`.
- [x] Модель процесса, решение 2.4: строка выбранного уровня (например, `Complexity: C2`) — в выводе `--dry-run`; закрепить тестом на текст вывода.
- [x] Неверные PHPDoc исправить (они описывают изменяемый контракт): `OrchestrateChainCommand:28-40` ([DTO](../../docs/conventions/core-patterns/dto.md)), `DynamicLoopSessionStateVo:15-18` ([Value Object](../../docs/conventions/core-patterns/value-object.md)), `TaskComplexityResolverService`/`TaskComplexityResolverServiceInterface` («отсутствие поля = C3», приоритеты), `OrchestrateCommand::resolveComplexity()` и `DEFAULT_COMPLEXITY`, описания опций `--complexity`/`--task-id` обеих команд («по умолчанию C3» — убрать).
- [x] Тесты: отдельные модульные тесты `TaskComplexityResolverService` (оба источника, приоритет explicit > file, ошибки: нет уровня, нет файла, файл без поля, невалидное поле, неоднозначный файл); тесты, закрепляющие подстановку `C3`, заменены тестами отказа; успешные CLI-сценарии обеих команд передают уровень явно (около 40 вызовов `execute()` без уровня: `OrchestrateCommandTest` ≈20, `RunCommandTest` ≈17, `AgentRunCommandProfileIntegrationTest` ≈4; resume-тестам уровень не нужен). Покрытие затронутых участков — не ниже 80%. — покрытие: численный замер локально невозможен (среда, см. «Итоги конвейера» в разделе 9), полнота подтверждена инвентарём веток (QA)
- [x] Документация синхронизирована полностью (список — раздел 2, инвентарь): `docs/guide/roles.md:149-157`, `docs/guide/cli.md:44,154`, `docs/guide/troubleshooting.md:354,375-376`, `README.md`, `README.en.md`, `README.zh.md`, `docs/agents/skills/task-orchestrator/SKILL.md` и его `README.md`, `docs/agents/skills/brainstorm/SKILL.md`; во всех примерах уровень обязателен, кроме `--resume` и `--validate-config`; исторические файлы (отчёты, ретро, планы релизов) не переписывать.
- [x] `CHANGELOG.md`: запись с явной пометкой о несовместимости (breaking change): `agent:orchestrate` и `agent:run` больше не подставляют `C3`; ручные вызовы и внешние обёртки обязаны передавать `--complexity` или `--task-id`.

### 🟡 Желательно (Should Have)
- [x] Ожидаемое поведение лестницы отклонений `RoleConfigVo::resolveCommandByComplexity` (ближайший отклонённый уровень ≥ запрошенного, иначе ≤; пример: запрос `C4` у `levsha` даёт команду `C5`) зафиксировано в документации как документированный дизайн маппинга (Архитектор Локи, Q2.2) — без редизайна.
- [x] Формулировки документации честны про влияние уровня: тир меняется не всегда (отклонения — у 3 ролей из 10: `levsha`, `tony`, `puaro`); уровни «хвостов» (C0, C4/C5) и роль `tony` на C2 упомянуты в примерах.
- [x] Финальная consistency-проверка после технического писателя: поиск по ключевым словам (имена команд, опций) + `make md-links` + validate-language.
- [ ] Критерии и тесты покрывают «хвосты» C0/C4/C5 (фикстуры ролей с отклонениями), а не только C2/C3 (Архитектор Локи, Q3).

### 🟢 Опционально (Could Have)
- [ ] (нет позиций: объём и так широк — матрица случаев × два контракта, синхронизация девяти документов и пересадка ~40 тестов)

### ⚫ Не будем делать (Won't Have)
- [ ] Показ команд ролей с отклонениями `commands_by_complexity` в выводе `--dry-run` — вне объёма (основание: модель процесса, решение 2.4 — инициатору достаточно строки уровня; полный показ маппинга при необходимости — отдельная задача).
- [ ] Строка уровня в отчёте сессии (`result.md`) — вне объёма (основание: модель процесса, решение 2.4 — уровень уже зафиксирован в `session.json` и команде запуска, шаблон отчёта — контракт модуля DynamicLoop).
- [ ] Устранение скрытого `C3` в Application и Domain (`StaticExecutionStrategyService:47`, `ConditionalExecutionStrategyService:51`, `RunAgentCommand.php:27`, default-параметры `int $complexity = 3`) — `TASK-refactor-orchestration-complexity-invariants`.
- [ ] Миграция/восстановление старых `session.json` — не делать (поведения «устаревшая сессия = C3» не существует: такие сессии уже отклоняются ошибкой).
- [ ] Фикс `watch-subagent.sh` (файл задачи без поля `complexity` → молчаливый `C0`) — `TASK-fix-watch-subagent-task-file-complexity-required`.
- [ ] Редизайн лестницы отклонений `RoleConfigVo::resolveCommandByComplexity` — документированный дизайн, сохранить.
- [ ] Смена кода выхода `agent:run` с `1` на `5` — отдельное решение о CLI-совместимости.

## 4. План реализации (Implementation Plan)
<!-- AI:
Пошаговый план работ. Заполняется исполнителем (агентом) перед стартом.
-->
Заполнил исполнитель (Бэкендер Левша, Reverse Briefing, 2026-12-05). Порядок и файлы:

1. **Сервис — единый источник правил:** `apps/console/src/Module/Orchestrator/Service/TaskComplexityResolverService.php` — удалить оба возврата `DEFAULT_COMPLEXITY`: в `resolve()` при отсутствии обоих источников — `InvalidArgumentException` с текстом из матрицы «Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.»; в `fromTaskFile()` при отсутствии поля — `InvalidArgumentException` «Missing complexity in task "<TASK-ID>": expected "complexity: C0-C5" or explicit --complexity.». PHPDoc класса: приоритет «explicit > task file > ошибка». Тексты остальных ошибок (нет/неоднозначный/нечитаемый файл, невалидное поле) не меняются.
2. **Интерфейс:** `TaskComplexityResolverServiceInterface.php` — удалить `DEFAULT_COMPLEXITY`, PHPDoc приоритетов и `fromTaskFile()` («отсутствие поля = C3» → «отсутствие поля = ошибка»). Сигнатуры `resolve()/fromOption()/fromTaskFile()` не меняются.
3. **`OrchestrateCommand`:** удалить `public const DEFAULT_COMPLEXITY`; описание опции `--complexity` — убрать «по умолчанию C3»; `resolveComplexity()` — последний fallback делегировать в `resolve()` сервиса (сервис возбуждает ошибку, команда уже переводит её в код 5); PHPDoc метода — убрать «> C3»; `renderDryRun()` — новый параметр `int $complexity`, строка `Complexity: C%d` после строки Task; точка вызова передаёт резолвнутый уровень.
4. **`RunCommand`:** описание опции `--complexity` — убрать «(по умолчанию C3)»; перевод ошибки сервиса в `Command::FAILURE` (код 1) уже есть — не меняется.
5. **PHPDoc в Application/Domain (только комментарии, без смены поведения):** `OrchestrateChainCommand` (свойство `complexity`): убрать «> C3» и «legacy-сессия без поля трактуется как C3»; правдиво: CLI валидирует уровень до вызова Application (новый запуск — всегда int), `null` — только resume, уровень берётся из `session.json` (обязательное поле: `ChainSessionWriter::resumeSession()` отклоняет session.json без поля), явная `--complexity` приоритетнее session.json. `DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY`: убрать ложное «Сессии… считаются C3»; пометить `@techdebt` → `TASK-refactor-orchestration-complexity-invariants` (сам const/дефолт-параметр не удалять — вне объёма).
6. **Новый модульный тест:** `tests/Unit/Console/Module/Orchestrator/Service/TaskComplexityResolverServiceTest.php` (структура повторяет `apps/console/src/...`): `resolve()` — явная опция (C0/C4/C5), приоритет explicit > task file, ошибка без источников (в т.ч. пустые строки); `fromOption()` — границы C0/C5 и невалид; `fromTaskFile()` — валидное поле, нет файла, неоднозначный файл, нет поля, невалидное поле. Нечитаемый файл не покрывается unit-тестом: ветка не меняется, а симуляция (`file_get_contents` по каталогу/chmod) даёт PHP-warning при `failOnWarning=true`.
7. **`OrchestrateCommandTest`:** тесты подстановки C3 (`executeWithoutComplexityOptionsPassesDefaultC3ToHandler`, `executeWithTaskIdWithoutComplexityFieldUsesDefault`) → тесты отказа (код 5, текст из матрицы, handler не вызывается); явный `--complexity` добавить во все успешные `execute()` (~15); resume-тесты без уровня; новые: dry-run без уровня → 5 и плана нет; dry-run печатает `Complexity: C2`; `--task-id` (fixture C2) → `complexity === 2` в Application; resume: без опций → `null`, `--complexity=C4` → `4`, `--resume` + `--task-id` (файла нет) → `null`, task-id игнорируется.
8. **`RunCommandTest`:** `complexityDefaultsToC3` → тест отказа (код 1, тот же текст, раннер не запускается); явный `--complexity` во все успешные `execute()` (~12, включая mismatch/timeout/context-сценарии — резолв уровня в коде идёт раньше их); новые отказы: файл задачи без поля, файла нет.
9. **`AgentRunCommandProfileIntegrationTest`:** явный `--complexity=C3` во все 4 `execute()` (базовый профиль роли не меняется).
10. **Проверки (по отдельности, без пайпов):** `vendor/bin/phpunit`, `vendor/bin/psalm`, `vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress`, `make phpcs`. `make check` не запускать (красный по внешней причине — 5 битых ссылок в чужом отчёте, чинится отдельно); `make md-links` не запускать (документация в объёме не правится). Фактические результаты — комментарием в раздел 9.

Не меняется: сигнатуры сервиса; коды выхода прочих сценариев (3/4/6 и таблица exit codes в шапке команды); модель resume (`null` на CLI-границе → уровень из `session.json`); ранний выход `--validate-config`; лестница отклонений `RoleConfigVo`; скрытые дефолты Domain/Application (вне объёма).

## 5. Критерии приёмки (Definition of Done)

Основа — таблица Q7 отчёта Архитектора Гэндальфа (`docs/agents/reports/system-architect-gandalf/2026-12-05_16-42_orchestrate-complexity-required-design.md`) и дополнения Архитектора Локи (`docs/agents/reports/system-architect-loki/2026-12-05_16-45_task-fix-orchestrate-complexity-required-consultation.md`, Q3) и модели процесса (решение 2.4).

- [x] `bin/console agent:orchestrate "test" --dry-run` → **5**; `[ERROR] Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.`; плана и запуска нет.
- [x] `bin/console agent:orchestrate "test" --dry-run --complexity=C2` → **0**; `DRY RUN`, список шагов, строка уровня `Complexity: C2`, «Запуск не будет выполнен».
- [x] `bin/console agent:orchestrate "test" --dry-run --task-id=TASK-fix-orchestrate-complexity-required` → **0**; `DRY RUN`, строка уровня `Complexity: C2`; отдельный unit-тест подтверждает передачу **2** в Application.
- [x] `bin/console agent:orchestrate "test" --dry-run --task-id=TASK-without-complexity --working-dir=<fixture>` → **5**; `Missing complexity in task "TASK-without-complexity": expected "complexity: C0-C5" or explicit --complexity.`; handler и раннер не вызываются.
- [x] `bin/console agent:run --role=backend_developer_levsha --task="test"` → **1**; тот же `Complexity is required…`; профиль и раннер не запускаются.
- [x] `bin/console agent:orchestrate "continue" --resume=<гарантированно-несуществующий-каталог> --chain=brainstorm` → **1**; `Session directory not found` (на статической цепочке — `Static chain does not support resume`), в обоих случаях **не** `Complexity is required`; unit-тесты: resume без опции передаёт `null`, с `--complexity=C4` — `4`, с `--task-id` — уровень `session.json`.
- [x] `bin/console agent:orchestrate "test" --validate-config --chain=implement` → **0**; конфигурация проверяется без уровня (исключение из требования).
- [x] Модульные тесты `TaskComplexityResolverService` (оба источника, приоритет, ошибки по матрице) — зелёные; тестов, закрепляющих `...DefaultC3...`, нет — они заменены тестами отказа; успешные CLI-тесты передают уровень явно.
- [ ] `vendor/bin/phpunit`, `vendor/bin/psalm`, `make deptrac`, `make check` — зелёные; `make check` обновляет `.make-check.json` перед PR.
- [x] `CHANGELOG.md` содержит запись с пометкой о несовместимости; документация и навыки синхронизированы (проверка — поиском по ключевым словам `--complexity`, `--task-id`, `C3`).

## 6. Самопроверка (Verification)

```bash
php vendor/bin/todo-md validate TASK-fix-orchestrate-complexity-required --strict  # 0 error(s), 0 warning(s)
vendor/bin/phpunit                                   # OK, все тесты (включая новые unit-тесты сервиса)
vendor/bin/psalm                                     # No errors found
make deptrac                                         # зависимости слоёв без нарушений
make check                                           # зелёный (lint + валидация + тесты), обновляет .make-check.json
make md-links                                        # внутренние ссылки документов — см. пометку ниже
```

- ⚠️ `make md-links` — **сейчас красная** (проверено 2026-12-05). Что именно не проверено: полная проверка внутренних ссылок документов; команда падает на `main` из-за 5 заведомо битых ссылок в `docs/agents/reports/code-reviewer-backend/2026-12-05_13-23_ci-drop-phpunit-duplicate-review.md`. Почему: блокер на `main`, исправление вынесено в отдельный PR — задача `TASK-fix-md-links-ci-drop-phpunit-report`. Кто и когда прогонит: исполнитель задачи `TASK-fix-md-links-ci-drop-phpunit-report` прогонит `make md-links` в своём PR (там же чинятся 5 битых ссылок); исполнитель текущей задачи повторно прогонит `make md-links` в своём PR после слияния исправления и до запроса апрува. До тех пор критерий — «новые битые ссылки не добавлены» (проверять по diff отчётов и задач).

## 7. Риски и зависимости (Risks and Dependencies)

- **Тестовая пересадка широкая:** около 40 вызовов `execute()` без уровня (`OrchestrateCommandTest` ≈20, `RunCommandTest` ≈17, `AgentRunCommandProfileIntegrationTest` ≈4; часть — resume-тесты, им уровень не нужен) — риск затрат времени и переделок при оценке `C2`; матрица семантики ошибок (раздел 3) снижает этот риск (Архитектор Локи, Q6: без решённой матрицы оценка была бы `C3`).
- **Блокер `make md-links` на `main`:** 5 битых ссылок в `docs/agents/reports/code-reviewer-backend/2026-12-05_13-23_ci-drop-phpunit-duplicate-review.md`; исправление — в отдельном PR, задача `TASK-fix-md-links-ci-drop-phpunit-report`. До его слияния полная проверка ссылок в этой задаче невозможна (см. раздел 6).
- **Связанные задачи, заведённые отдельно и не входящие в объём:**
  - `TASK-fix-watch-subagent-task-file-complexity-required` — дефект `watch-subagent.sh`: файл задачи без поля `complexity` даёт молчаливый `C0` (воспроизведено Архитектором Локи, Q4). После слияния текущей задачи PHP и bash живут разными контрактами — рекомендовано выполнить в том же релизе сразу за/перед этой задачей.
  - `TASK-refactor-orchestration-complexity-invariants` (в отчётах архитекторов — `TASK-techdebt-orchestration-complexity-invariants`) — скрытый `C3` в Application и Domain: `StaticExecutionStrategyService:47`, `ConditionalExecutionStrategyService:51`, `src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommand.php:27`, параметры по умолчанию `int $complexity = 3` в `src/Module/ChainExecution/Domain/Service/Chain/ChainConfigMapperInterface.php:27,36` и `src/Module/ChainExecution/Domain/Service/ChainDefinition/ChainDefinitionProviderInterface.php:35,44`.
- **Несовместимость CLI-контракта:** изменение ломающее (breaking change) — обязательна запись в `CHANGELOG.md` с пометкой о несовместимости; ручные вызовы и внешние обёртки без `--complexity`/`--task-id` перестанут работать.
- **Атомарность поставки:** без одновременной правки навыков и документации агенты, копирующие примеры `brainstorm`, в момент слияния получат жёсткую ошибку (Архитектор Локи, D4/D5) — один PR: код, тесты, PHPDoc, CHANGELOG и все потребители документации.
- **Зависимость (реализована):** TASK-fix-watch-subagent-complexity-required (PR #479) — контекст и эталон поведения «явный уровень обязателен».
- **Условие приоритета:** `P3` допустим только при атомарной поставке документации и навыков; если синхронизация «уедет» — пересмотреть на `P2` (агенты ежедневно копируют эти примеры).

## 8. Источники (Sources)

- [ ] Отчёты консультаций (внутренние пути, без ссылок): `docs/agents/reports/system-architect-gandalf/2026-12-05_16-42_orchestrate-complexity-required-design.md` (Q1–Q7), `docs/agents/reports/system-architect-loki/2026-12-05_16-45_task-fix-orchestrate-complexity-required-consultation.md` (D1–D5, Q1–Q6).
- [ ] Модель процесса: `docs/agents/reports/team-lead/2026-12-05_18-56_brainstorm-complexity-step-model.md` (решения 2.1–2.6); сценарии отказов: `docs/agents/reports/qa-backend/2026-12-05_18-58_brainstorm-complexity-failure-scenarios-pm2.md` (С1–С10).
- [ ] Код: `apps/console/src/Module/Orchestrator/Command/OrchestrateCommand.php`, `apps/console/src/Module/Orchestrator/Service/TaskComplexityResolverService.php` (+ интерфейс), `apps/console/src/Module/Orchestrator/Command/RunCommand.php`, `src/Module/DynamicLoop/Infrastructure/Service/ChainSessionWriter.php:230-237`.
- [ ] Регламенты: [Консольная команда (Console Command)](../../docs/conventions/layers/presentation/console-command.md), [Сервис (Service)](../../docs/conventions/core-patterns/service.md), [DTO](../../docs/conventions/core-patterns/dto.md), [Value Object](../../docs/conventions/core-patterns/value-object.md), [Enum](../../docs/conventions/core-patterns/enum.md), [Сложность (Complexity)](../../docs/todo-md/reference/COMPLEXITY.md).

## 9. Комментарии (Comments)

### 2026-12-05 — Консультация архитекторов (по запросу владельца)

Участники: Архитектор Гэндальф, Архитектор Локи. Отчёты:
- `docs/agents/reports/system-architect-gandalf/2026-12-05_16-42_orchestrate-complexity-required-design.md`
- `docs/agents/reports/system-architect-loki/2026-12-05_16-45_task-fix-orchestrate-complexity-required-consultation.md`

Оба поддержали: включить `agent:run` (общий сервис); `--dry-run` без уровня — ошибка, `--validate-config` и `--resume` — исключения; домен и старые сессии — вне объёма, неверные PHPDoc — в этом PR; один PR без ADR; дефект `watch-subagent.sh` (файл без поля `complexity` → C0, воспроизведено) — отдельная задача.

Уточнения к разделам 2 и 7 (внести при доработке постановки):
- поведения «legacy-сессия = C3» не существует: `ChainSessionWriter::resumeSession()` отклоняет `session.json` без поля `complexity` ошибкой (тест `ChainSessionWriterResumeComplexityTest`); вне объёма — не добавлять миграцию старых сессий;
- скрытый C3 остаётся в Application и Domain: `StaticExecutionStrategyService`, `ConditionalExecutionStrategyService`, `RunAgentCommand`, default-параметры `int $complexity = 3` интерфейсов `ChainConfigMapperInterface` и `ChainDefinitionProviderInterface` — вынести в задачу о техдолге;
- тестов, закрепляющих подстановку C3, около 40 вызовов `execute()` без уровня (`OrchestrateCommandTest` — 20, `RunCommandTest` — 17, `AgentRunCommandProfileIntegrationTest` — 4), а не три;
- отклонения `commands_by_complexity` есть у 3 ролей из 10: цель точнее формулировать как «уровень задаётся явно, выбранная команда видна в выводе», а не «тиры включаются всегда»;
- навык `brainstorm` получает новое условие запуска (уровень сессии) — это изменение процесса, не редакционная правка; нужен цикл проектирования процесса либо зафиксированное отступление — решение владельца.

### 2026-12-05 — Доработка постановки до Definition of Ready (этап AN, Аналитик Шерлок)

Внесены решения владельца 2026-12-05 и результаты консультаций: границы (раздел 2, включая `agent:run` и инвентарь затронутого), требования по MoSCoW с матрицей семантики ошибок до кода (раздел 3), критерии приёмки «команда → код выхода и вывод» (раздел 5), самопроверка с пометкой о красной команде (раздел 6), риски и зависимости (раздел 7). Раздел 4 не заполнялся — план заполняет исполнитель при подтверждении понимания. Метаданные (`value` V3, `complexity` C2, `priority` P3) не менялись: при решённой заранее матрице ошибок и учтённых ~40 тестах оценка `C2` приемлема (Архитектор Локи, Q6).

### Прежние формулировки, заменённые по существу (сводка)

- «тиры моделей работают всегда» (раздел 1) → «уровень задаётся явно, применение видно в выводе»: отклонения `commands_by_complexity` есть у 3 ролей из 10, тир меняется не всегда.
- «Out of scope: сессии DynamicLoop (legacy-сессии без поля `complexity` требуют решения по миграции)» (раздел 2) → поведения «устаревшая сессия = C3» не существует: сессии без поля `complexity` уже отклоняются ошибкой (`ChainSessionWriter:230-237`); миграция — вне объёма.
- «`watch-subagent.sh` (готов)» (раздел 2) → дефект: файл задачи без поля `complexity` даёт молчаливый `C0`; вынесен в `TASK-fix-watch-subagent-task-file-complexity-required`.
- «тестов, закрепляющих подстановку C3, три» (раздел 7) → около 40 вызовов `execute()` без уровня в трёх тестовых файлах.

### Подтверждение понимания исполнителя (Reverse Briefing, Бэкендер Левша, 2026-12-05)

**Что меняется в контракте команд:** у `agent:orchestrate` и `agent:run` исчезает единственный вид молчаливого дефолта на CLI-границе — подстановка C3 при отсутствии источника уровня. Запуск без `--complexity` и без валидного `--task-id` (включая `--dry-run`) становится ошибкой валидации: сервис `TaskComplexityResolverService` возбуждает `InvalidArgumentException` с текстом «Complexity is required…», команды лишь переводят его в свои коды выхода — 5 (`OrchestrateExitCodeEnum::invalidConfig`) и 1 (`Command::FAILURE`) соответственно; текст ошибки общий. Файл задачи без поля `complexity` — ошибка «Missing complexity in task…» с теми же кодами. `--dry-run` проходит ту же валидацию, что реальный запуск, и печатает строку выбранного уровня `Complexity: C?` (формат строки фиксирую исполнителем по решению 2.4 модели процесса, ревью — за Пуаро). `DEFAULT_COMPLEXITY` удаляется из интерфейса сервиса и `OrchestrateCommand`; описания опций и PHPDoc перестают утверждать дефолт C3.

**Что не меняется:** сигнатуры `resolve()/fromOption()/fromTaskFile()`; модель resume — на CLI-границе по-прежнему `null`, уровень берётся из `session.json` (обязательное поле: сессия без поля отклоняется `ChainSessionWriter::resumeSession()`), `--task-id` при resume игнорируется, `--complexity` — переопределение; `--validate-config` — ранний выход без уровня; коды выхода прочих сценариев; лестница отклонений `RoleConfigVo::resolveCommandByComplexity`; скрытые дефолты C3 в Domain/Application (`StaticExecutionStrategyService`, `ConditionalExecutionStrategyService`, `RunAgentCommand`, дефолт-параметры мапперов, `DynamicLoopSessionStateVo`) — вне объёма, задача `TASK-refactor-orchestration-complexity-invariants`. Блокирующий открытый вопрос №1 (значения уровней в примерах `brainstorm/SKILL.md`) исполнителя не блокирует: документация и навыки в моём объёме не правятся (по указанию тимлида их синхронизирует технический писатель после ревью кода), код можно начинать — это прямо указано в самой постановке. Постановка непротиворечива, данных достаточно — приступаю к реализации.

### Самопроверка исполнителя (Бэкендер Левша, 2026-12-05, фактические результаты прогонов)

Проверки выполнены по отдельности, без пайпов, маскирующих код возврата (вывод в файл, код возврата самой команды):

- `vendor/bin/phpunit` — код выхода **0**, последняя строка: `OK, but some tests were skipped! Tests: 1972, Assertions: 6228, Skipped: 2.` Два skip — предсуществующие средовые (`PharSmokeScriptTest`, Phar-смоук невоспроизводим локально), к правкам не относятся.
- `vendor/bin/psalm` — код выхода **0**, последняя строка: `No errors found!`
- `vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress` — код выхода **0**, итог: `Errors 0, Warnings 0, Allowed 1860`.
- `make phpcs` — код выхода **0**, последняя строка: `PHPCS: OK`.
- `php vendor/bin/todo-md validate TASK-fix-orchestrate-complexity-required --strict` — код выхода **0**: `Validated 1 file(s): 0 error(s), 0 warning(s).`
- `make check` — в этом прогоне не запускался по указанию тимлида (5 битых ссылок в чужом отчёте, исправление вынесено в PR #553). Полный прогон перед PR выполняет тимлид после синхронизации ветки с `main`: итоги — маркер `.make-check.json` и финальная запись в истории изменений.
- `make md-links` — не запускался: документация в объёме не правилась (по указанию тимлида её синхронизирует технический писатель), новых битых ссылок не добавлено.

Что сделано фактически:

- Сервис `TaskComplexityResolverService`: оба возврата C3 удалены; `resolve()` без источников возбуждает `InvalidArgumentException` «Complexity is required…», `fromTaskFile()` без поля — «Missing complexity in task…»; тексты прочих ошибок не менялись. `DEFAULT_COMPLEXITY` удалён из сервиса, интерфейса и `OrchestrateCommand`; сигнатуры не менялись.
- `OrchestrateCommand`: `resolveComplexity()` при отсутствии обоих источников делегирует ошибку в `resolve()` сервиса (перевод в код 5 уже был); `--dry-run` печатает строку `Complexity: C%d` (формат строки уровня зафиксирован исполнителем по открытому вопросу №5 — как в примере решения 2.4 модели процесса); описание опций `--complexity`/`--task-id` больше не упоминает дефолт C3.
- `RunCommand`: убрано «(по умолчанию C3)» из описания опции; перевод ошибки в код 1 уже был — не менялся.
- PHPDoc исправлены: `OrchestrateChainCommand` (свойство `complexity` — без «> C3» и «legacy-сессия = C3»), `DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY` (правдивое описание + `@techdebt` → `TASK-refactor-orchestration-complexity-invariants`), `TaskComplexityResolverService`/интерфейс (приоритеты, обязательность поля).
- Тесты: новый `tests/Unit/Console/Module/Orchestrator/Service/TaskComplexityResolverServiceTest.php` (17 тестов: оба источника, приоритет, границы C0/C5, все ошибки матрицы; ветка «нечитаемый файл» не покрыта unit-тестом — симуляция даёт PHP-warning при `failOnWarning=true`, код ветки не менялся; см. план, п. 6); `OrchestrateCommandTest` — тесты подстановки C3 заменены тестами отказа (код 5, handler не вызывается), явный уровень во всех успешных вызовах, dry-run без уровня — отказ, dry-run печатает уровень (explicit и из файла задачи), resume: без опций → `null`, `--complexity=C4` → `4`, `--task-id` игнорируется; `RunCommandTest` — `complexityDefaultsToC3` заменён тестом отказа (код 1), добавлены отказы «файл без поля» и «файла нет», явный уровень во всех успешных вызовах; `AgentRunCommandProfileIntegrationTest` — `--complexity=C3` во всех 4 вызовах.
- Авторские ожидания в разделах 5–6 не переписывались. Раздел 4 заполнен (Reverse Briefing), подтверждение понимания — выше в этом разделе.

### Доработка по CR-1 (Бэкендер Левша, 2026-12-05, по результатам самопроверки)

Что изменено:

- **CR-1** (`TaskComplexityResolverService::fromTaskFile()`, оба регулярных выражения): `\s` заменён на `[ \t]` — класс пробельных символов больше не пересекает границу строки: пустое поле `complexity:` (в том числе только пробелы или табуляция) приравнивается к отсутствующему (`Missing complexity…`), а значение не может «переехать» со следующей строки frontmatter (раньше `\S+` мог сматчить закрывающий `---` или первое слово соседней строки). PHPDoc метода дополнен: пустое поле приравнивается к отсутствующему, пробельные классы не пересекают границу строки. Поле с пробелами/табуляцией вокруг значения (`complexity:  C2  `) по-прежнему читается как `2` — матрица раздела 3 не нарушена.
- **Тесты** (`tests/Unit/Console/Module/Orchestrator/Service/TaskComplexityResolverServiceTest.php`, +3): пустое поле в конце frontmatter перед закрывающим `---` → точный текст `Missing complexity in task "TASK-emptyfield": expected "complexity: C0-C5" or explicit --complexity.`; поле только с пробелами → тот же текст; поле с табуляцией вокруг значения (`complexity:\tC2\t`) → читается как `2`.
- **Косметика** (`OrchestrateCommandTest::dryRunWithoutComplexityFailsWithInvalidConfigBeforePlan`): удалён избыточный stub `method('__invoke')->willReturn(...)` (вместе с локальной `$chain`), остался только `expects(self::never())` — мок никогда не вызывается, стаб возвращаемого значения в тесте отказа не используется.
- Наблюдения из самопроверки №2 (регистр значения `complexity`) и №4 (замер покрытия) — вне объёма этой доработки, не менялись.

Самопроверка после правки (каждая команда отдельно, без пайпов, маскирующих код возврата):

- `vendor/bin/phpunit` — код выхода **0**, последняя строка: `Tests: 1975, Assertions: 6239, Skipped: 2.` (итог `OK, but some tests were skipped!`; +3 теста к прошлому прогону, 2 skip — те же предсуществующие средовые, к правкам не относятся).
- `vendor/bin/psalm` — код выхода **0**, итог: `No errors found!` (последняя строка вывода: `Psalm was able to infer types for 98.9480% of the codebase`).
- `vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress` — код выхода **0**, итог: `Violations 0`, `Errors 0`, `Allowed 1860`, `Uncovered 216`.
- `make phpcs` — код выхода **0**, последняя строка: `PHPCS: OK`.

Отметки по разделу 4: п. 6 дополнен тремя случаями пустого поля/табуляции (в рамках того же пункта — тесты `fromTaskFile()`); п. 10 — проверки перевыполнены после доработки, результаты выше. Коммит и push — только по явному запросу пользователя.

### Доработка по ревью: M-1, R-3, R-4, R-6–R-9 (Бэкендер Левша, 2026-12-05)

По отчётам ревью: `docs/agents/reports/code-reviewer-backend/2026-12-05_20-29_orchestrate-complexity-required-review.md` (Пуаро: M-1, R-1…R-9), `docs/agents/reports/system-architect-loki/2026-12-05_20-29_task-fix-orchestrate-complexity-required-architectural-review.md` (№2 совпадает с M-1).

Исправлено:

- **M-1 (обязательное, CRLF-регрессия):** в обоих шаблонах `fromTaskFile()` допущен необязательный `\r` перед концом строки (`[ \t]*\r?$`): файл с CRLF и полем `complexity: C2` читается как `2`; пустое поле в CRLF-файле — по-прежнему «Missing complexity…» (`\r` — пробельный символ, `\S+` его не матчит). PHPDoc метода дополнен: CRLF поддерживается, семантика пустого поля совпадает с LF. Тесты: `fromTaskFileReadsFieldInCrlfFile` (CRLF + валидное поле → `2`), `fromTaskFileTreatsEmptyFieldInCrlfFileAsMissing` (CRLF + пустое поле → точный текст); хелпер `createTaskFile()` получил параметр `crlf` (эмуляция файла из Windows-редактора).
- **R-3:** в новых тестах `RunCommandTest` (`taskIdWithoutComplexityFieldFails`, `taskIdMissingFileFails`, новый `taskIdWithInvalidComplexityFieldFails`) убран оператор подавления `@` — очистка фикстур вынесена в хелпер `removeTaskFixture()` с явными `is_file()`/`is_dir()` перед удалением. Предсуществующий `@` в `taskIdReadsComplexityFromTaskFile` (вне дельты — прецедент по ревью) не тронут.
- **R-4:** командные тесты `agent:run` добавлены: `taskIdWithInvalidComplexityFieldFails` (файл с `complexity: C9` → код 1, `Invalid complexity "C9" in task "TASK-run-badfield".`, раннер не запускается) и `explicitComplexityC0PassesZeroToProfile` (`--complexity=C0` → в Application передаётся `0`; захват уровня через стаб `loadRoleProfile`, свойство `$capturedComplexity`).
- **R-6:** PHPDoc `TaskComplexityResolverServiceTest` зафиксировал осознанный выбор: тест работает с реальной файловой системой во временном каталоге (виртуальной ФС в зависимостях нет; прецедент — `OrchestrateCommandTest`); очистка — в `tearDown()`.
- **R-7:** для двух текстов матрицы добавлены точные ассерты (`assertSame` полного текста вместо подстроки): `resolveWithoutAnySourceThrows`, `fromTaskFileRejectsMissingComplexityFieldWithoutSubstitutingDefault`.
- **R-8:** в `executeWithoutComplexitySourceFailsWithInvalidConfig` убраны неиспользуемый стаб `loadChainHandler` и создание цепочки (поток падает до `LoadChainQuery`); сервисный тест `fromTaskFileRejectsMissingTaskIdWithoutSubstitutingDefault` переименован в `fromTaskFileRejectsMissingTaskFile` (суть кейса — отсутствующий файл для валидного ID); в `resolveWithInvalidOptionThrows` вместо `'TASK-any'` передан `null` (ID никогда не читается).
- **R-9:** в описание `--task-id` у `agent:orchestrate` добавлено «при --resume игнорируется — уровень берётся из session.json»; в PHPDoc `OrchestrateCommand::resolveComplexity()` — «Файл задачи при resume не читается: --task-id игнорируется независимо от его наличия». **Частичное отклонение:** для `agent:run` (`RunCommand`) правка не внесена — у команды нет ни опции `--resume`, ни resume-пути (матрица раздела 3: «Не применимо (опции --resume нет)»); упоминание resume в описании вводило бы пользователей в заблуждение. Если нужна симметрия текстов — вопрос к этапу документации (техписатель), не к коду.

Отклонённые рекомендации (с основанием):

- **R-1 (assert в производственном коде)** — не делать: одобрено архитектором Локи (пункт 1.2 отчёта): запрета в Конвенциях нет, прецедент `DynamicExecutionStrategy:114`, инвариант держится (resume-ветка возвращает управление раньше dry-run), жёсткий страж — тип `int` параметра `renderDryRun()` (нарушение даёт TypeError, ловимый общим catch).
- **R-2 (регистр значения `complexity` в файле)** — вне объёма: предсуществующее поведение шаблона (`i`-флаг не менялся); каноничный регистр фиксирует документация/этап техписателя; кандидат — `TASK-refactor-orchestration-complexity-invariants`.
- **R-5 (дробление тестовых хелперов)** — отдельная правка: дублирование замыканий/фикстур в основном предсуществующее; рефакторинг тестов в этом же PR увеличил бы дифф без изменения поведения.

Самопроверка после правки (каждая команда отдельно, без пайпов, маскирующих код возврата):

- `vendor/bin/phpunit` — код выхода **0**, последняя строка: `OK, but some tests were skipped! Tests: 1979, Assertions: 6249, Skipped: 2.` (+4 теста и +10 ассертов к прогону ревью; 2 skip — те же предсуществующие средовые Phar-смоуки).
- `vendor/bin/psalm` — код выхода **0**, итог: `No errors found!` (последняя строка: `Psalm was able to infer types for 98.9480% of the codebase`; 173 info-issues — предсуществующие).
- `vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress` — код выхода **0**, итог: `Violations 0`, `Skipped violations 0`, `Errors 0`, `Warnings 0`, `Allowed 1860`, `Uncovered 216`.
- `make phpcs` — код выхода **0**, последняя строка: `PHPCS: OK`. Дополнительно (вне обязательного списка, как в ревью): ручной прогон phpcs по затронутым файлам `apps/console/…` и `tests/…` — единственное нарушение предсуществующее (`RunCommandTest.php:15`, неиспользуемый импорт, присутствует в `main`, в диффе не менялся); новые и правленые файлы чисты.
- `make check` / `make md-links` — в этом прогоне не запускались (тот же режим, что в основном прогоне: внешние битые ссылки чинятся в PR #553; документация в объёме этой доработки не правилась). Полный прогон перед PR выполняет тимлид: итоги — маркер `.make-check.json` и финальная запись в истории изменений.

### Открытые вопросы

Блокирующие:
1. **Значения уровней в примерах `docs/agents/skills/brainstorm/SKILL.md`** (Архитектор Локи, D4: значение станет конвенцией — решение владельца, не писателя). В материалах конкретные значения не зафиксированы; модель процесса требует только «примеры содержат разные уровни с обоснованием» (PM3). Нужно решение владельца: утвердить значения либо явно передать выбор исполнителю по правилу «разные обоснованные уровни». Блокирует только финализацию примеров навыка; код и остальные документы можно начинать.

Неблокирующие:
2. **Формулировка цели.** Фраза владельца «выбранная команда видна в выводе» прочитана как «строка выбранного уровня в выводе `--dry-run`» (модель процесса, решение 2.4): показ команд ролей с отклонениями в `--dry-run` — Won't Have. Подтвердить формулировку, чтобы «выбранная команда» не читалась как команда роли из `commands_by_complexity`.
3. **ID задачи техдолга.** В поручении владельца — `TASK-techdebt-orchestration-complexity-invariants`; фактически создана и утверждена владельцем 2026-12-05 задача `TASK-refactor-orchestration-complexity-invariants` (см. `docs/agents/reports/system-analyst/2026-12-05_19-16_orchestrate-complexity-required-followup-tasks.md`). В разделах 3 и 7 использован фактический ID; каноничное имя подтвердить.
4. **ID/статус задачи `TASK-fix-md-links-ci-drop-phpunit-report`.** Файла задачи в `todo/` нет (есть только ветка `task/md-links-ci-drop-phpunit-report`); уточнить ID и статус — от него зависит формулировка критерия `make md-links` (раздел 6).
5. **Формат строки уровня в `--dry-run`.** Модель (решение 2.4) приводит `Complexity: C2` как пример («например»); точный формат фиксирует исполнитель, ревью — Ревьювер Бэка Пуаро.
6. **Назначение участников.** `assignee`, `reviewer`, `approver` задачи не назначены — назначает владелец/тимлид перед стартом.

### 2026-12-05 — Итоги конвейера (Тимлид Алекс: Шаги 2–5 `task-via-subagents`, этапы AC и PM5)

- **Реализация и доработки (Бэкендер Левша):** обратный брифинг и план (раздел 4); самопроверка — CR-1 (пустое поле `complexity:` давало ложное `Invalid complexity "---"`) исправлен; ревью — M-1 (регрессия CRLF после CR-1) исправлена, рекомендации R-3, R-4, R-6–R-9 выполнены; R-1 (оставлен `assert` — одобрен архитектором), R-2 (регистр значения — вынесен в документацию и в TASK-refactor-orchestration-complexity-invariants), R-5 (дробление тестовых хелперов — отдельная правка) отклонены с основанием. Уточнение по замечанию ревьювера: в `TaskComplexityResolverServiceTest` 22 теста (17 + 3 по CR-1 + 2 по M-1), а не 17. Итог прогонов: `vendor/bin/phpunit` — 1979 тестов, 6249 ассертов, 2 предсуществующих средовых skip; `vendor/bin/psalm` — без ошибок; Deptrac — 0 нарушений; `make phpcs` — OK.
- **Ревью кода:** Ревьювер Бэка Пуаро — полное ревью (`docs/agents/reports/code-reviewer-backend/2026-12-05_20-29_orchestrate-complexity-required-review.md`) и верификационное ревью — **апрув по коду**. Архитектор Локи — архитектурное ревью (`docs/agents/reports/system-architect-loki/2026-12-05_20-29_task-fix-orchestrate-complexity-required-architectural-review.md`) — **код и тесты одобрены**; условия: №5 (атомарная поставка документации и CHANGELOG) — выполнено (см. ниже), №6 (численный замер покрытия) — см. «Открытые моменты», №1 (противоречие конвенций `exception.md` и `console-command.md`) — заведена задача TASK-docs-exception-conventions-cli-boundary; №2 исправлена (M-1); №3, №4, №7 — внесены в постановки TASK-fix-watch-subagent-task-file-complexity-required и TASK-refactor-orchestration-complexity-invariants.
- **QA:** Тестировщик Бэка Хаус — проверка критериев приёмки на реальных командах `bin/console`: **пройдено**, дефектов нет, матрица раздела 3 подтверждена по всем строкам (`docs/agents/reports/qa-backend/2026-12-05_20-49_orchestrate-complexity-required-acceptance.md`).
- **Документация (PM4, Технический писатель Гермиона):** CHANGELOG (раздел `Changed (breaking)`), README на трёх языках, `docs/guide/{roles,cli,troubleshooting,chains,extension}.md`, навыки `task-orchestrator` (SKILL.md и README.md), `brainstorm` (новый Шаг 3 «Уровень сложности сессии» по модели процесса), `run-subagent`, `task-via-subagents`, `epic-via-subagents`; отчёт `docs/agents/reports/technical-writer/2026-12-05_20-56_orchestrate-complexity-required-docs.md`.
- **Согласованность (PM5, Тимлид Алекс):** повторный поиск по ключевым словам (`agent:orchestrate`, `agent:run`, `--complexity`, `--task-id`, `C3`, «по умолчан») — остаток только законный (`--resume`, `--validate-config`, синтаксические строки, многострочные команды с уровнем на следующей строке); `make validate-language` — код 0 (режим предупреждений, тот же список файлов); `make validate-todo` — 0 ошибок; `make md-links` — ровно пять известных битых ссылок в чужом отчёте (PR #553), новых нет.

**Открытые моменты:**
1. **Численный замер покрытия ≥80% локально невозможен:** PHP 8.5.12, расширение pcov 1.0.12 загружено, но его функции не экспортированы (`function_exists('pcov_start') === false` при `extension_loaded('pcov') === true`), PHPUnit предупреждает «Class … is not a valid target for code coverage»; xdebug и phpdbg отсутствуют. Компенсация — инвентарь веток: каждая изменённая ветка `resolve()`, `fromOption()`, `fromTaskFile()` покрыта тестом, кроме непроверяемой в unit-среде ветки «нечитаемый файл» (не менялась). Вопрос владельцу — окружение для замера.
2. **`make check` и маркер `.make-check.json`** — выполнено тимлидом перед PR после синхронизации с `main` (блокер устранён PR #553): полный прогон — код выхода 0 (`Tests: 1979, Assertions: 6249, Skipped: 2`; Psalm `No errors`; Deptrac — 0 нарушений; `PHPCS: OK`; `make md-links` — зелёный; `make validate-todo` — `0 error(s), 64 warning(s)`); маркер `.make-check.json` обновлён и закоммичен последним коммитом PR, проверка CI `Local make check proof` — зелёная.
3. **Должно (Should Have) без галочки:** CLI-сценарии с «хвостами» C0/C4/C5 на ролях с отклонениями (Локи: не блокирует) — остаётся открытым; Candidate — в TASK-refactor-orchestration-complexity-invariants.
4. **Решения владельца (неблокирующие для кода):** значения уровней в примерах навыка brainstorm — использованы предложенные C1, C3, C4 (при возражении — правка примеров отдельным коммитом до слияния); трактовка «выбранная команда видна в выводе» — как строка `Complexity: C<n>` в `--dry-run`.

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-11-11 03:44:58 (1794368698) | Тимлид Алекс (pi) | Создание задачи |
| 2026-12-05 09:51:10 (1796464270) | Тимлид Алекс (pi@glm-5.4~high) | Консультация архитекторов по запросу владельца (Гэндальф — проектирование контракта, Локи — критика и слепые зоны); отчёты в разделе 9, уточнения к разделам 2 и 7 зафиксированы там же |
| 2026-12-05 12:40:25 (1796474425) | Аналитик Шерлок (pi@mimo-v2.6-pro~high) | AN: разделы 1-2 — цель переформулирована (явный уровень и видимость вместо «тиры всегда»), объём включает agent:run и общий сервис TaskComplexityResolverService, инвентарь затронутого; домен и миграция старых сессий — вне объёма |
| 2026-12-05 12:40:25 (1796474425) | Аналитик Шерлок (pi@mimo-v2.6-pro~high) | AN: раздел 3 — требования MoSCoW и матрица семантики ошибок до кода (нет уровня, нет файла, файла без поля complexity, невалидное поле × agent:orchestrate, agent:run; плюс resume, dry-run, validate-config) с кодами выхода и текстами ошибок |
| 2026-12-05 12:40:25 (1796474425) | Аналитик Шерлок (pi@mimo-v2.6-pro~high) | AN: разделы 5-7 — критерии приёмки «команда → код выхода и вывод» (база Q7 Гэндальфа, дополнения Локи и модели 2.4), самопроверка с пометкой о красной make md-links, риски и связи с TASK-fix-watch-subagent-task-file-complexity-required и TASK-refactor-orchestration-complexity-invariants |
| 2026-12-05 12:40:25 (1796474425) | Аналитик Шерлок (pi@mimo-v2.6-pro~high) | AN: раздел 9 — открытые вопросы (1 блокирующий, 5 неблокирующих) и сводка заменённых по существу формулировок; раздел 4 оставлен исполнителю; метаданные V3/C2/P3 не менялись |
| 2026-12-05 14:01:22 (1796479282) | Тимлид Алекс (pi@glm-5.4~high) | Реализация, самопроверка и доработки (Бэкендер Левша): сервис — единый источник ошибок уровня, DEFAULT_COMPLEXITY удалён, строка Complexity в --dry-run, PHPDoc, тесты (1979 зелёные); CR-1 и M-1 (пустое поле, CRLF) исправлены |
| 2026-12-05 14:01:22 (1796479282) | Тимлид Алекс (pi@glm-5.4~high) | Ревью: Пуаро — полный проход и верификация, апрув по коду; Локи — архитектурное ревью, код и тесты одобрены (условия: документация в том же PR — выполнено; замер покрытия — открыт, среда; конвенции об исключениях — задача TASK-docs-exception-conventions-cli-boundary); QA (Хаус) — пройдено на реальных командах |
| 2026-12-05 14:01:22 (1796479282) | Тимлид Алекс (pi@glm-5.4~high) | Документация (Гермиона, PM4): CHANGELOG с пометкой о несовместимости, README x3, руководства, навыки (brainstorm — шаг «Уровень сложности сессии» по модели процесса); согласованность (тимлид, PM5): поиск, validate-language, validate-todo зелёные, md-links — только пять известных битых ссылок (PR #552). Ожидание: merge PR #552, синхронизация с main, make check, PR |
| 2026-12-05 15:39:43 (1796485183) | Тимлид Алекс (pi@glm-5.4~high) | Ссылка на исправление блокера make md-links обновлена: PR #552 закрыт (по ошибке создан от личного аккаунта владельца), заменён на PR #553 от имени бота — та же ветка и коммиты; ссылки в разделах 6-9 и в трёх связанных постановках обновлены |
| 2026-12-05 15:55:40 (1796486140) | Тимлид Алекс (pi@glm-5.4~high) | Задача переведена в done: PR #554 открыт от имени бота, все 5 проверок CI зелёные; make check перед PR — код выхода 0 (1979 тестов, 6249 утверждений, 2 пропуска по окружению; Psalm — No errors; Deptrac — 0 нарушений; PHPCS: OK; md-links и validate-todo зелёные), маркер .make-check.json обновлён последним коммитом; ссылки на путь файла в отчётах конвейера и в плане релиза v0.15.0 заменены на ID задачи |
| 2026-12-06 02:01:43 (1796522503) | Тимлид Алекс (pi@glm-5.4~high) | Замечание владельца на PR #554: навык brainstorm перегружен справкой об уровне сложности. Технический писатель Остап перенёс справочный материал (шкала, приоритеты источников, каталоги поиска, тексты ошибок и коды, resume, внутренности, примеры с пояснениями) из SKILL.md в README навыков — создан brainstorm/README.md, в task-orchestrator и run-subagent справка ушла в README; в SKILL.md осталась только процедура. Факты README сверены тимлидом с кодом и живыми запусками; отчёт docs/agents/reports/technical-writer/2026-12-06_08-59_orchestrate-complexity-required-skill-docs-split.md |
| 2026-12-06 02:21:20 (1796523680) | Тимлид Алекс (pi@glm-5.4~high) | Решение владельца (PR #554): пользователь не оценивает уровень сложности и не получает вопросов об уровне — цель внедрения в автономной работе без микроменеджмента. Тимлид (малые точечные правки по решению): в навыке brainstorm оставлены два источника уровня — связанная задача/эпик (--task-id) и оценка агента по шкале (--complexity); случай «файл не дал уровня» решается оценкой по шкале с обоснованием, а не остановкой работы; модель процесса PM1 — редакция 4, обязательная запись обоснования — три случая. Код не менялся |
| 2026-12-06 02:27:58 (1796524078) | Тимлид Алекс (pi@glm-5.4~high) | Уточнение владельца правила навыков: README навыка агент не читает, поэтому в SKILL.md остаётся всё нужное для запуска и решений (команда, опции, примеры, шкала); в README — только справка (тексты ошибок, коды, внутренности). Таблица опций и примеры brainstorm/SKILL.md не переносятся; в Шаг 3 добавлена шкала C0–C5, по которой агент принимает решение (её не было в SKILL.md); правило записано в docs/agents/skills/SKILL-CREATION.md (принцип 5 и пункт чеклиста). Тимлид, точечные правки |
| 2026-12-06 02:31:53 (1796524313) | Тимлид Алекс (pi@glm-5.4~high) | Указание владельца: шкала C0–C5 должна быть в brainstorm/SKILL.md, ссылок из SKILL.md на README быть не должно — агент README не читает. Шкала с примерами перенесена в Шаг 3 SKILL.md (в README — указатель на неё); правила решений (где записывать обоснование, роли с отклонениями, каталоги поиска файла, resume) возвращены в SKILL.md; ссылки на README удалены из всех SKILL.md (brainstorm, task-orchestrator, run-subagent — в двух последних они были и прежде); правило дополнено в SKILL-CREATION.md. Тимлид, точечные правки |
| 2026-12-06 02:58:24 (1796525904) | Тимлид Алекс (pi@glm-5.4~high) | По поручению владельца в PR #554 включена постановка TASK-fix-proxy-bridge-slow-reader-stall (флаки-тест HttpsProxyBridgeIntegrationTest::bridgeSelectLoopFallbackDeliversAllBytesWhenReaderIsSlow — 2 отказа из 7 полных прогонов make check за 2026-12-05 и 2026-12-06, код не менялся); владелец уточнил объём теста: 16 МиБ синтетических данных, только loopback, без внешних сервисов и платных API — ответ внесён в постановку |
| 2026-12-06 03:43:13 (1796528593) | Тимлид Алекс (pi@glm-5.4~high) | Замечание владельца: отдельный раздел «Шаг 3: Уровень сложности сессии» в brainstorm/SKILL.md неуместен — там описываются опции команды agent:orchestrate --chain=brainstorm. Уровень перенесён в шаг запуска (после таблицы опций): выбор источника, шкала C0–C5 с примерами, где записывать обоснование; нумерация шагов восстановлена (3 — запуск, 4 — анализ, 5 — работа с результатом). Тимлид, точечные правки |
| 2026-12-06 03:55:14 (1796529314) | Тимлид Алекс (pi@glm-5.4~high) | Замечание владельца: не рассказывать агенту, как работает скрипт. В таблицах опций и тексте навыков описание сведено к «что передать»: --task-id — «Связанная задача или эпик», --complexity — «Явное указание уровня сложности»; убраны сведения о каталогах поиска, источнике уровня, session.json, приоритетах и ролях с отклонениями (brainstorm, run-subagent, task-orchestrator; в run-subagent поправлены и две прежние строки). Правило дописано в SKILL-CREATION.md. Тимлид, точечные правки |
| 2026-12-06 04:18:09 (1796530689) | Тимлид Алекс (pi@glm-5.4~high) | Замечание владельца: из навыка brainstorm убраны фразы «Уровень определяешь ты; спрашивать его у пользователя не нужно — навык работает без микроменеджмента» и «Ставь C3 всегда запрещено»; в README навыка — аналогичные пояснения. Тимлид, точечные правки |
| 2026-12-06 04:32:14 (1796531534) | Тимлид Алекс (pi@glm-5.4~high) | Замечание владельца: в brainstorm/SKILL.md перебор примеров — убраны три примера с явными уровнями (C1, C3, C4); осталось пять, обе формы передачи уровня показаны (--task-id и --complexity). Критерий модели о трёх разных уровнях в примерах снят решением владельца. Тимлид, точечные правки |
| 2026-12-06 04:46:14 (1796532374) | Тимлид Алекс (pi@glm-5.4~high) | Замечание владельца: комментарий примера «Стандартный brainstorm» — без пояснений; слово «уровень» без контекста непонятно — в brainstorm/SKILL.md и README везде «уровень сложности». Тимлид, точечные правки |
| 2026-12-06 05:34:08 (1796535248) | Тимлид Алекс (pi@glm-5.4~high) | Замечание владельца: дополнение про отсутствие поля complexity в навыках epic-via-subagents и task-via-subagents не нужно — контракт запуска сабагента ведёт навык run-subagent. Оба файла возвращены к состоянию main. Тимлид, точечные правки |
