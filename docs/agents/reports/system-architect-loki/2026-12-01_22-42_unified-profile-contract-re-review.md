# Архитектурное ревью (повторное, полное): TASK-feat-unified-profile-command-contract — «профиль = единственный источник истины» (contract v2.1)

**Роль:** Архитектор Локи (system-architect)
**Дата:** 2026-12-01
**Объект:** ветка `task/unified-profile-command-contract`, незакоммиченное рабочее дерево на базе `c95e589b` (`git diff`, 36 файлов +6 untracked), повторное полное ревью после решения владельца 2026-12-01
**Задача:** TASK-feat-unified-profile-command-contract
**Трек:** архитектурное ревью (RACI RV-A). Функциональная часть — ревью Пуаро `docs/agents/reports/code-reviewer-backend/2026-12-01_18-57_unified-profile-fail-fast-review.md`; настоящий проход — архитектурная сторона: слои, границы модулей, двойные источники истины, целостность контракта, расширяемость, слепые зоны.

🧩 сложность запроса: 8 из 10 (полное ревью 36 файлов + 6 untracked, 4 модуля + bash-контракт, повторный проход с проверкой закрытия прежних находок)
🗂️ уровень контекста: 8 из 10 (постановка содержит решения владельца, перечень доработок, прежние A-T-*; отсутствует только финальное состояние смежных веток)
🛡️ риск ошибки: 6 из 10 (главный риск — ложное подтверждение закрытия A-T-3 и пропуск достижимых веток; купировано пробами на реальном коде)

---

## 1. Вердикт

**Change Request (архитектурный трек) — ровно один обязательный пункт.**

Доработка в целом архитектурно здорова: удаление fallback-режима устранило второй источник истины полностью и симметрично в bash и PHP; `agent:run` получил паритет с `agent:orchestrate` через переиспользуемый ACL-путь, а не копию; слоистая дисциплина выдержана. Блокирует одно: **заявленное закрытие A-T-3 (basename) не подтверждается** — файл и строка, названные в A-T-3, не тронуты, дефектная ветка воспроизводится пробой.

- **A-CR-1** (среднее, обязательно) — A-T-3 закрыт только для `agent:run`: [`AgentDtoMapper.php:33`](../../../../src/Module/ChainExecution/Integration/Service/AgentRunner/AgentDtoMapper.php) по-прежнему берёт `command[0]` **без `basename`**, ветка достижима через DynamicLoop → `RunnerNotFoundException` для профиля с абсолютным путём. Доказательства — раздел 4.

Не блокируют (задачи/наблюдения): A-T-4 (дубль маппинга `RoleConfigVo` → `ExecutionRoleConfigVo`), A-T-5 (копии знания «профиль = источник истины»: сообщение fail-fast ×6, парсинг опций, `basename`, task-file-парсинг), актуализация A-T-2, слепые зоны S-2…S-6.

Прежние находки: A-CR-1…A-CR-5 прошлого ревью — **устранены** (подтверждено кодом и пробами, раздел 6); A-T-1 — **выполнено**; A-T-3 — **частично** (см. A-CR-1); A-T-2 — **актуальна**.

## 2. Метод и доказательная база

- `git diff` рабочего дерева к `c95e589b` + чтение 6 untracked-файлов; полный проход всех PHP-потребителей контракта (`PiAgentRunnerService`, `CodexAgentRunnerService`, оба `PromptFormatterService`, `RunAgentCommandHandler`, `ExecuteAgentStepService`, connectivity-резолвер), bash-контракта (`watch-subagent.sh`, включая PHP-heredoc `load_role_profile`), новых контрактов (`ChainLoaderInterface::loadRole`, `LoadRoleProfileQuery/Handler`, `RoleProfileProviderInterface/Service`, `TaskComplexityResolverService`).
- **Пробы на реальном коде** (репозиторий не изменялся, пробник `/tmp/loki-probe-2/probe.php`): `AgentDtoMapper::mapToRunAgentCommand` при `runnerName=null` + команда с абсолютным путём отдаёт в реестр сырой `command[0]` — раздел 4.
- **Прогон проверок на рабочем дереве:** PHPUnit — 1870 тестов, 5878 assertions, OK (2 skipped, env-зависимые); Psalm — `No errors found!`; Deptrac — 0 errors (по `depfile.yaml` с кастомными правилами `CrossModuleDomainRule`, `ServiceContractDependencyRule`); дельта метрик — `var/metrics-review/comparison.json` (прогон `coding-standard-metrics-review --base=c95e589b`).
- Внешние источники не использовались. 📚 — нет.

**Допущения:**
1. Профиль с абсолютным путём в `command[0]` (`/usr/local/bin/pi …`) — валидный сценарий: его исполняет bash-контракт (`basename`), и A-T-3 был заведён именно на него. Альтернатива (закрепить «`command[0]` — только короткое имя зарегистрированного раннера» оговоркой в `roles.md`) остаётся приемлемой, но тогда A-T-3 надо закрывать оговоркой, а не заявлением «закрыт».
2. История закоммиченных коммитов ветки не пересматривалась — ревью по рабочему дереву, как и поставлено.
3. «Эквивалентность вызовов» трактуется по DoD задачи: один профиль → согласованный argv/поведение у всех потребителей (PHP-оркестратор, `agent:run`, `watch-subagent.sh`, dynamic-цикл).

## 3. Результаты по пунктам задания

### (1) Слоистая дисциплина новых контрактов — ✅ без нарушений

Путь зависимости нового контракта (проверен по коду и deptrac):

```
ChainExecution.Application (RunAgentCommandHandler)
  → ChainExecution.Domain (RoleProfileProviderInterface, ExecutionRoleConfigVo)   ← свой Domain, интерфейсы
    → ChainExecution.Integration (RoleProfileProviderService)                     ← ACL-граница модуля
      → QueryBus → ChainDefinition.Application (LoadRoleProfileQuery/Handler)    ← единственный разрешённый
        → ChainDefinition.Domain (ChainLoaderInterface, RoleConfigVo)               межмодульный путь (Integration → foreign Application)
```

- **Domain ChainDefinition НЕ протекает в ChainExecution Application:** [`RunAgentCommandHandler.php`](../../../../src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommandHandler.php) импортирует только свой Domain (`RoleProfileProviderInterface`, `ExecutionRoleConfigVo`, `ChainRunRequestVo`). В Application-слой ChainDefinition попадает только `LoadRoleProfileQuery`/`Handler` (свой модуль, Application → свой Domain — корректно).
- **Импорты чужого Domain — только в Integration:** [`RoleProfileProviderService.php`](../../../../src/Module/ChainExecution/Integration/Service/ChainDefinition/RoleProfileProviderService.php) использует `RoleConfigVo`/`FallbackConfigVo` (ChainDefinition.Domain). По depfile `Integration → DomainVo` разрешено, `CrossModuleDomainRule` исключает общие типы данных (VO/Enum/Dto) — инструмент зелёный **и семантически это совпадает с правилами**: паттерн повторяет существующий `ChainExecutionDefinitionMapperService` (тот же QueryBus + трансляция VO на ACL-границе). Прецедент соблюдён.
- **Domain-контракт расширен чисто:** [`ChainLoaderInterface::loadRole()`](../../../../src/Module/ChainDefinition/Domain/Service/Chain/ChainLoaderInterface.php) возвращает свой Domain VO, реализация в Infrastructure ([`YamlChainLoaderService.php`](../../../../src/Module/ChainDefinition/Infrastructure/Service/Chain/YamlChainLoaderService.php)) с отдельным кэшем ролей — не завязан на наличие цепочек. Оговорка: `RoleConfigVo` — «сквозной» VO (наружу через QueryHandler в чужой модуль); допустимо сегодняшними правилами, но при ужесточении границ потребуется Application-DTO. Не блокирует.
- **Ошибки конфигурации не тонут:** `QueryBus::query()` бросает `QueryBusException` при незарегистрированном handler (не тихий null) — ложного fail-fast «нет профиля» из-за молчаливого пропуска не будет.

### (2) Новое дублирование знания о слотах/профиле — ⚠️ копии резолва нет, копии смежного знания появились

- **`agent:run` — переиспользование, не копия.** Резолв профиля идёт в ту же точку, что у цепочек: `RoleProfileProviderService` → `LoadRoleProfileQuery` → [`ChainLoaderInterface::loadRole`](../../../../src/Module/ChainDefinition/Domain/Service/Chain/ChainLoaderInterface.php) → [`RoleConfigVo::resolveCommandByComplexity()`](../../../../src/Module/ChainDefinition/Domain/ValueObject/RoleConfigVo.php). Третьей копии алгоритма выбора по сложности в PHP не появилось. Это главный плюс доработки — вариант A «паритет» реализован через общий контракт.
- **Но смежное знание размножилось (A-T-4, A-T-5):**
  - **A-T-4 (задача).** [`RoleProfileProviderService.php:41-55`](../../../../src/Module/ChainExecution/Integration/Service/ChainDefinition/RoleProfileProviderService.php) повторяет трансляцию [`ChainExecutionDefinitionMapperService::mapRoles()` (строки 226-241)](../../../../src/Module/ChainExecution/Integration/Service/ChainDefinition/ChainExecutionDefinitionMapperService.php) слово в слово (`command/timeout/promptFile/commandsByComplexity/systemPromptFile/fallback`) + свой `mapFallback`. Два маппинга одного и того же VO-перехода разъедутся при первом добавлении поля в `ExecutionRoleConfigVo`. Что сделать: вынести общий маппер (private-сервис Integration-слоя) либо отдать `loadRoleProfile` внутрь существующего mapper-сервиса.
  - **A-T-5 (задача, расширить A-T-2).** Знание «профиль = единственный источник истины» теперь в 6 копиях текста fail-fast «У роли X нет командного профиля…» ([`RunAgentCommandHandler.php:43-48`](../../../../src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommandHandler.php), [`PiAgentRunnerService.php:126-131`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php), [`CodexAgentRunnerService.php:86-90`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php), [`ChainExecution/PromptFormatterService.php`](../../../../src/Module/ChainExecution/Infrastructure/Service/Chain/PromptFormatterService.php), [`DynamicLoop/PromptFormatterService.php`](../../../../src/Module/DynamicLoop/Infrastructure/Service/PromptFormatterService.php), [`watch-subagent.sh`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh)) + парсинг опций в двух экземплярах (`extractOptionValue` в `RunAgentCommandHandler` и `$extractOption` в bash-heredoc — с дрейфом семантики, см. S-3) + `basename(command[0])` в трёх PHP-местах + task-file-парсинг сложности в двух PHP-местах ([`TaskComplexityResolverService`](../../../../apps/console/src/Module/Orchestrator/Service/TaskComplexityResolverService.php) и копия в bash-heredoc `load_role_profile`). Что сделать: константа/сообщение в одном месте (Domain-контракт профиля), опции/имя раннера — рядом с `resolveCommandByComplexity`.
- **Метрики подтверждают направление:** `RunAgentCommandHandler` — LCOM4 компоненты 2→6, WMC 5→21, LOC 73→181 (дельта `var/metrics-review/comparison.json`) — хендлер впитал проверки согласованности, извлечение опций и сборку запроса; при A-T-5 он разгружается. Остальная дельта — рост Ca/Ce контрактных VO (ожидаемо для расширения контракта), WMC `PiAgentRunnerService`/`PromptFormatterService` — улучшился.

### (3) Целостность «единственного источника истины» — ✅ с задокументированными оговорками

- **Fallback-режим удалён полностью:** grep по репозиторию — `PROFILE_VERBATIM`, `WATCH_CODEX_EPHEMERAL`, deprecated-шаблоны `case pi|codex`, env `RUNNER/PROVIDER/MODEL/REASONING`, `RUNNER_EXPLICIT` не встречаются ни в коде, ни в скрипте (только в историческом контексте CHANGELOG/docs/задачи). Скрытые дефолты удалены во всех заявленных местах: `PiAgentRunnerService`, `CodexAgentRunnerService`, оба `PromptFormatterService::buildAgentInvocation` — везде fail-fast; bash: `load_role_profile` больше не «exit(0) тихо», пустой профиль — ошибка.
- **Инъекция `--model` из запроса удалена везде:** grep по `'--model'` в `src/`/`apps/` — только чтение/парсинг/валидация, добавления в argv нет; `request->model` — метаданные (сохранено в отчётах, паритет pi/codex).
- **Оговорки (задокументированы, не скрыты):**
  - **Значения слотов потребитель-специфичны.** Таблица контракта ([`roles.md:20-23`](../../../../docs/guide/roles.md)) честно фиксирует разные источники: `@system-prompt` в bash — `system_prompt_file` или пакетный `subagent_system.txt`, в PHP — `systemPrompt` запроса; `@append-system-prompt` — `--role-file` (bash) vs `prompt_file` (PHP), плюс codex-исключение (содержимое vs путь). «Единый источник истины» = единая **команда**; единых **значений слотов** для ролей без `system_prompt_file` не существует (S-2).
  - **Расхождение обязательности сложности:** bash требует `--task-id|--complexity`, PHP (`agent:run`/`agent:orchestrate`) дефолтит C3 — зафиксировано в [`roles.md:127-131`](../../../../docs/guide/roles.md).
  - **`agent:run`: таймаут роли приоритетнее CLI `--timeout`** — новое поведение задокументировано в `cli.md` и CHANGELOG (breaking-секция), паритет с путём цепочек.

### (4) Расширяемость — ✅

- **Новый runner-CLI:** профиль = полная команда — bash исполняет generic-семантикой без правок; PHP — регистрация `AgentRunnerInterface` в реестре (задокументировано `roles.md`, оговорка S-6).
- **Новая точка входа** (команда/контроллер): готовый Application-API — `LoadRoleProfileQuery` + [`TaskComplexityResolverServiceInterface`](../../../../apps/console/src/Module/Orchestrator/Service/TaskComplexityResolverServiceInterface.php) (Presentation-контракт, общий для `agent:run`/`agent:orchestrate`). Риск: проверки согласованности и `basename` живут приватными методами `RunAgentCommandHandler` — новая точка входа соблазнится их скопировать (A-T-5); после A-T-2/A-T-5 они должны стать Domain-сервисом профиля.
- Извлечение сложности в общий сервис (`TaskComplexityResolverService`) — правильный шаг: дубль из `OrchestrateCommand` удалён, `DEFAULT_COMPLEXITY` — одна константа.

### (5) Слепые зоны

- **S-1 → A-CR-1 (блокирует).** A-T-3 закрыт не полностью — раздел 4.
- **S-2. Утверждение эквивалентности шире доказательной базы.** `ProfileContractEquivalenceTest` (6 кейсов) шпильшует pi-семейство: codex (`@append-system-prompt` = содержимое vs путь) — `@techdebt` + задача, роли без `system_prompt_file` — слот-значения расходятся по таблице `roles.md`. DoD «консистентные вызовы у всех потребителей» выполняется с этими оговорками; при закрытии `TASK-techdebt-codex-user-prompt-slot` утверждение станет полным.
- **S-3. Дрейф парсинга опций bash ↔ PHP.** bash `$extractOption` делает `trim($value, "\"'")` для `--provider/--model`, PHP [`extractOptionValue`](../../../../src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommandHandler.php) — нет: профиль со значением в кавычках даст в bash no-op проверки, в PHP — ошибку. В YAML-массивах кавычки редкость — низкий риск, но **проверки согласованности не покрыты кросс-тестом эквивалентности** (в матрице `ProfileContractEquivalenceTest` этой ячейки нет). Что сделать: добавить кейс «флаги согласованности» в equivalence-тест или зафиксировать расхождение в `roles.md`.
- **S-4. Эвристика имени раннера.** [`PiAgentRunnerService.php:137`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php) (`str_contains($command[0], 'pi')`) пропускает как pi-профиль любой исполняемый с «pi» в имени (`python`); аналогично codex. Предсуществующее, вне диффа; при A-T-2 — точное имя/реестр.
- **S-5. `extractOptionValue`** отдаёт следующий элемент как значение, даже если это флаг (`--model --thinking` → модель «--thinking»). Граничный случай, bash-копия ведёт себя так же (паритет в дефекте). Зафиксировать при A-T-5.
- **S-6.** generic-CLI профиль через `agent:run`/dynamic-цикл упрётся в `RunnerNotFoundException` (реестр — pi/codex), bash такое исполняет. Задокументировано (`roles.md:11-13`, A-O-4 прошлого ревью) — наблюдение без действий.

## 4. A-CR-1 (обязательно): A-T-3 закрыт не полностью — `AgentDtoMapper` отдаёт в реестр сырое `command[0]`

**Файл и строка:**
- [`src/Module/ChainExecution/Integration/Service/AgentRunner/AgentDtoMapper.php:32-34`](../../../../src/Module/ChainExecution/Integration/Service/AgentRunner/AgentDtoMapper.php) — `$runnerName = $valueObject->getCommand()[0];` **без `basename`** (файл и строка, названные в A-T-3, не изменены);
- достижимость через [`src/Module/DynamicLoop/Integration/Service/ChainExecution/RunDynamicLoopAgentService.php:77, 146, 204`](../../../../src/Module/DynamicLoop/Integration/Service/ChainExecution/RunDynamicLoopAgentService.php) — все три конструирования `DynamicLoopRunRequestVo` **без** `runnerName` (null), далее строка 255 прокидывает null в `ChainRunRequestVo`.

**Цепочка дефекта:** DynamicLoop-запрос (`runnerName=null`) → `AgentDtoMapper::mapToRunAgentCommand` (fallback на сырое `command[0]`) → `AgentRunnerRegistryService::get('/usr/local/bin/pi')` → `RunnerNotFoundException`. Для профиля `pi …` (короткое имя) работает — поэтому дефект тихий.

**Проба (рабочий код репозитория, `/tmp/loki-probe-2/probe.php`):**

```
runnerName для реестра: [/usr/local/bin/pi]
basename был бы: [pi]
```

**Почему это нарушение контракта:** тот же профиль с абсолютным путём корректно проходит в bash (`basename` в `load_role_profile`/`apply_role_profile_defaults`), в `agent:run` ([`RunAgentCommandHandler.php:57`](../../../../src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommandHandler.php) — `basename`, закрыто тестом `profileWithAbsoluteRunnerPathResolvesBasenameRunner`) и в цепочках ([`ExecuteAgentStepService::extractRunnerNameFromCommand`](../../../../src/Module/ChainExecution/Domain/Service/Static/ExecuteAgentStepService.php) — `basename`), но ломается в dynamic-цикле. DoD № 1 «один профиль → консистентные вызовы у всех потребителей» для этого класса профилей не выполняется, а заявление «A-T-3 закрыт» неверифицируемо.

**Что сделать (минимум — в этом PR):**
1. Нормализовать [`AgentDtoMapper.php:33`](../../../../src/Module/ChainExecution/Integration/Service/AgentRunner/AgentDtoMapper.php) через `basename()` — **либо** убрать fallback и явно проставлять `runnerName` в [`RunDynamicLoopAgentService.php:77/146/204`](../../../../src/Module/DynamicLoop/Integration/Service/ChainExecution/RunDynamicLoopAgentService.php) (второе строже: mapper перестанет угадывать);
2. закрыть ветку тестом: в [`AgentDtoMapperTest`](../../../../tests/Unit/Integration/Service/AgentRunner/AgentDtoMapperTest.php) ветка «`command` непуст + `runnerName` null» сегодня **не покрыта вовсе** (тест `mapToRunAgentCommandDefaultsRunnerNameToEmptyWhenNull` проверяет только пустую команду) — ни фиксация, ни опровержение поведения;
3. альтернатива (если владелец выберет): закрепить в [`roles.md`](../../../../docs/guide/roles.md) правило «`command[0]` — точное имя зарегистрированного раннера, абсолютные пути запрещены» + валидатор — тогда A-T-3 закрывается оговоркой, но bash-приём абсолютных путей придётся сузить, иначе расхождение останется.

## 5. Задачи (не блокируют PR)

- **A-T-4. Вынести общий маппер `RoleConfigVo` → `ExecutionRoleConfigVo`.** Дубль: [`RoleProfileProviderService.php:41-55`](../../../../src/Module/ChainExecution/Integration/Service/ChainDefinition/RoleProfileProviderService.php) ↔ [`ChainExecutionDefinitionMapperService::mapRoles()` (226-241)](../../../../src/Module/ChainExecution/Integration/Service/ChainDefinition/ChainExecutionDefinitionMapperService.php) (+ `mapFallback` в обоих).
- **A-T-5. Консолидировать знание контракта профиля (дополнить A-T-2).** Сообщение fail-fast ×6, `extractOptionValue`/`$extractOption` (S-3/S-5), `basename(command[0])` ×3-4, task-file-парсинг сложности ×2. Естественный домен — рядом с `RoleConfigVo::resolveCommandByComplexity`; заодно разгружает `RunAgentCommandHandler` (LCOM4 2→6 по дельте метрик).
- **A-T-2 (пересмотрена — остаётся).** Слот-контракт по-прежнему живёт в ≥5 реализациях (Pi `resolvePromptMarkers`, Codex `resolvePromptSlots`, connectivity-резолвер, два `PromptFormatterService::resolveSlot` с точной семантикой, bash). Частные расхождения закрыты точечно (A-CR-1…A-CR-4 прошлого ревью), но корень — «у контракта нет доменного дома» — остался. Оценка актуальности: **высокая, но порядок — после `TASK-techdebt-codex-user-prompt-slot`** (та задача унифицирует value-семантику слота; общий компонент станет её естественным решением и закроет A-T-2/A-T-5 разом). Bash-копия остаётся единственной неизбежной (шпильшуется `ProfileContractEquivalenceTest` + `WatchSubagentScriptTest`); копии внутри PHP-heredoc bash-скрипта (алгоритм `resolveCommandByComplexity`, task-file-парсинг) — неизбежными не являются (heredoc уже грузит composer-autoload).

## 6. Прежние находки — статус

| Находка | Статус | Подтверждение |
| :--- | :--- | :--- |
| A-CR-1 «слот без значения → литерал в CLI» | ✅ устранена | fail-fast в [`PiAgentRunnerService::resolvePromptMarkers`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php) (A-CR-1 в комментарии), `roles.md:43-47` |
| A-CR-2 «два слота в одном элементе / асимметрия подавления пары» | ✅ устранена | подстановка всех вхождений, подавление пары по любому вхождению (`PiAgentRunnerService.php:190-200`) |
| A-CR-3 «codex: содержимое vs путь» | ✅ купирована | таблица контракта `roles.md:22`, `@techdebt` с валидной ссылкой на `todo/backlog/TASK-techdebt-codex-user-prompt-slot.todo.md` (файл существует) |
| A-CR-4 «connectivity не fail-fast на повтор слота» | ✅ устранена | `ProductionLikeConnectivityCommandResolverService.php:46` (A-CR-4 в комментарии) |
| A-CR-5 «битая ссылка в @techdebt» | ✅ устранена | ссылки проверены |
| A-T-1 «задача на удаление fallback» | ✅ выполнено | fallback удалены полностью (греп по репозиторию, раздел 3) |
| A-T-3 «basename vs command[0]» | ⚠️ частично | см. A-CR-1 |
| A-O-1 «resolveSlot точной семантики в fallback-команде» | сохраняется | вне диффа, фиксируется A-T-2 |

## 7. Чек-лист архитектурного ревью

- [x] Конвенции, ADR и архитектурные правила прочитаны
- [x] Логика и зависимости в границах слоёв и модулей (раздел 3.1)
- [x] Доменное поведение на своём месте (DDD) — резолв профиля в Domain VO, сценарии в Application, ACL в Integration
- [x] Контракты и обратная совместимость — breaking-изменения (env, флаги, fallback, приоритет таймаута) задокументированы в `CHANGELOG.md` (Changed (breaking)) и `docs/guide/cli.md`/`roles.md`
- [x] Ослабления проверок качества — не вносились (suppress/exclude/baseline в диффе отсутствуют)
- [x] Дельта метрик изучена (`var/metrics-review/comparison.json`): 43 improved / 88 neutral / 57 regressed; значимая регрессия — `RunAgentCommandHandler` (LCOM4/WMC) → учтена в A-T-5
- [x] DI и конфигурация: новые сервисы зарегистрированы ([`config/services.yaml`](../../../../config/services.yaml) — явное определение + alias, [`ChainExecution/Resource/config/services.yaml`](../../../../src/Module/ChainExecution/Resource/config/services.yaml) — alias на Integration-сервис); QueryBus-локатор собирается compiler pass автоматически
- [x] Надёжность: таймауты (роль > CLI), retry-fallback-конфиг сохранён как есть
- [x] Внешние зависимости — не добавлялись; секреты — промпт маскируется в run-log (сохранено)
- [x] Новое архитектурное решение — «профиль = единственный источник истины» зафиксировано в `CHANGELOG.md`, `docs/guide/roles.md`, комментариях кода и решении владельца в задаче; отдельный ADR не требуется (эволюция контракта модуля, не новый паттерн). Наблюдение A-O-5: принцип имеет силу общепроектной Конвенции, но живёт только в `docs/guide/roles.md` — если владелец закрепит его как глобальное правило, перенести в `docs/conventions/` (сейчас — несоответствие «Конвенции первичны» только потенциальное).

## 8. Итог

Архитектурная сторона доработки — заслуженный апрув после одного точечного закрытия: A-CR-1 (basename в `AgentDtoMapper` или явный `runnerName` в `RunDynamicLoopAgentService`, + тест на ветку). Остальное (A-T-4, A-T-5, A-T-2, S-2…S-6) — задачи техдолга/наблюдения, PR не блокируют. После закрытия A-CR-1 повторное ревью остального не требуется — достаточно отчёта о фиксации.

---

## Верификационное ревью

**Дата:** 2026-12-01 (22:58)
**Объём:** только A-CR-1 (A-T-4, A-T-5, A-T-2 — вне проверки; тимлид предложит их владельцу отдельными задачами)
**Метод:** чтение доработанного кода + прогон тестов + мутационная проба (временный откат фикса, восстановление файла с проверкой md5); репозиторий в итоговом состоянии не изменён.

### Результат

| Пункт проверки | Статус | Доказательство |
| :--- | :--- | :--- |
| `basename()` в fallback-ветке `AgentDtoMapper` (`runnerName` null/пуст + `command` непуст) | ✅ | [`AgentDtoMapper.php:39`](../../../../src/Module/ChainExecution/Integration/Service/AgentRunner/AgentDtoMapper.php): `$runnerName = basename($valueObject->getCommand()[0]);` — комментарий фиксирует паритет с `ExecuteAgentStepService`/`RunAgentCommandHandler`/`watch-subagent.sh`; сама команда не трогается (исполняется дословно). Принят вариант 1 из минимумов раздела 4 — допустимо по ревью. |
| Unit-тест на абсолютный путь | ✅ | [`AgentDtoMapperTest::mapToRunAgentCommandResolvesRunnerNameByBasenameFromAbsoluteCommandPath`](../../../../tests/Unit/Integration/Service/AgentRunner/AgentDtoMapperTest.php): закрывает ранее **не покрытую вовсе** ветку «`command` непуст + `runnerName` null» — `/usr/local/bin/pi` → `runnerName='pi'`, команда дословно сохранена. |
| Интеграционный тест dynamic-цикла | ✅ | [`RunDynamicLoopAgentServiceProfileIntegrationTest`](../../../../tests/Integration/Module/DynamicLoop/Integration/Service/ChainExecution/RunDynamicLoopAgentServiceProfileIntegrationTest.php): реальный путь `RunDynamicLoopAgentService` → `RunAgentQueryHandler` → `RunAgentService` → `AgentDtoMapper` → CommandBus → `RunAgentCommandHandler` → **реальный** `AgentRunnerRegistryService`; стабы — только раннеры и периферия dynamic-цикла. В реестре `codex` стоит первым (ловит пустое имя через `getDefault()`), `pi` достижим только через basename; зафиксированы вызов именно `pi` и дословность команды. Тест в `tests/Integration` — автодискаверится тест-сьютом. |
| Проба `/tmp/loki-probe-2` | ✅ | `runnerName для реестра: [pi]` (было `[/usr/local/bin/pi]`) — подтверждено прогоном на текущем дереве. |
| Мутационная проба (тесты ловят дефект) | ✅ | При временном откате `basename` unit-тест падает ровно на ассерте (`'pi'` vs `'/usr/local/bin/pi'`), интеграционный — `RunnerNotFoundException: Agent runner "/usr/local/bin/pi" not found` по цепочке из раздела 4 (`RunDynamicLoopAgentService.php:259`). После восстановления файла md5 совпал с исходным, повторный прогон — зелёный. |

**Прогон проверок на итоговом дереве:** PHPUnit — 1872 tests, 5888 assertions, OK (2 skipped, env-зависимые; к прежним 1870 добавились 2 новых теста); Psalm — `No errors found!`.

### Вердикт

**A-CR-1 устранён — одобрено (архитектурный апрув).** Вердикт «Change Request» из раздела 1 закрыт настоящим разделом. A-T-4, A-T-5, A-T-2 остаются задачами техдолга вне данного проверочного прохода (владельцу — отдельными задачами от тимлида); наблюдения S-2…S-6 без изменений.

Остаточное наблюдение (не блокирует, вне проверки): `basename()` в PHP на Linux не нормализует backslash-пути — паритетно bash-контракту, для целевой среды неактуально; fallback-«угадывание» имени в mapper сохранено (строжайший вариант 2 «явный `runnerName` в `RunDynamicLoopAgentService`» владельцем не выбран — допустимо по разделу 4).
