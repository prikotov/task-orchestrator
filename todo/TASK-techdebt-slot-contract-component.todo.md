---
type: refactor
created: 2026-12-03 02:14:44 (1796264084)
due: 
started: 2026-12-03 02:26:11 (1796264771)
completed: 
cancelled: 
value: V2
complexity: C3
priority: P2
cost_plan: 
cost_fact: 
depends_on: TASK-techdebt-codex-user-prompt-slot
epic: 
author: Архитектор Локи (pi)
assignee: Бэкендер Левша (pi)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/slot-contract-component
pr: 
status: in_progress
---

# TASK-techdebt-slot-contract-component: Доменный компонент слот-контракта командных профилей

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Правила подстановки спец-меток в команде запуска агента (слоты командного профиля: базовый системный промпт, ролевой промпт, финальный промпт задачи) продублированы в пяти местах PHP-кода и в bash-скрипте навыка run-subagent. Каждая копия хранит свои имена меток и свою версию правил: где искать метки, как считать дубли, чем подставляется ролевой промпт, как экранируется значение — копии уже различаются в деталях.
- Любое изменение правил требует синхронных правок во всех копиях; расхождение между копиями обнаруживается только интеграционными тестами и ручной сверкой. Это мешает разработчикам, меняющим контракт запуска агентов, и делает каждое такое изменение дорогим и рискованным.

### Варианты или путь решения (Solution Sketch)
- Выделить общий доменный компонент слот-контракта — один дом для имен слотов и правил подстановки — и перевести на него все пять PHP-реализаций.
- Значения слотов оставить ответственностью потребителей: стратегия подстановки ролевого промпта (путь к файлу или экранированное содержимое) различается по видам запускаемых CLI, но её реализация живёт в общем компоненте.
- bash-копию в скрипте навыка оставить (в этом месте скрипт не вызывает PHP-код) и закрепить тестами-эквивалентностями; копии слот-логики в PHP-части скрипта не допускать.

### Ожидаемый результат (Expected Result)
- Правила слот-контракта правятся в одном месте и распространяются на всех PHP-потребителей; расхождения копий исключены архитектурно, а не бдительностью. Разработчик меняет правило контракта одной правкой компонента и его тестов.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> **Как** разработчик, меняющий контракт запуска агентов, **я хочу** единый доменный компонент слот-контракта командных профилей, **чтобы** менять правила подстановки слотов в одном месте и не поддерживать пять копий логики.

### Цель по SMART (Goal)
- **S:** компонент слот-контракта в Domain модуля ChainDefinition (рядом с `RoleConfigVo::resolveCommandByComplexity`): имена слотов, сканирование по авторскому профилю с подстановкой без пересканирования, проверки дублей и неразрешённых слотов, стратегии значения слота ролевого промпта; пять PHP-реализаций переведены на компонент, дубли удалены.
- **M:** `vendor/bin/phpunit`, `vendor/bin/psalm`, `make deptrac` зелёные; acceptance-тесты подстановки и фиксатора расхождения зелёные без изменения их смысла; строковые литералы имён слотов в исполняемом коде `src/` и `apps/` встречаются только в компоненте.
- **A:** паттерн «поведение в Domain VO» уже применён в проекте (`RoleConfigVo::resolveCommandByComplexity`, кросс-модульно через общий тип); тесты-эквивалентности потребителей существуют и покрывают контракт.
- **R:** снимает техдолг дублей контракта командных профилей; снижает стоимость и риск изменений контракта запуска агентов.
- **T:** одна задача, один PR; завершение — по критериям приёмки.

## 2. Контекст и Границы (Context and Scope)

*   **In scope:** общий компонент слот-контракта в `src/Module/ChainDefinition/Domain/`; перевод пяти PHP-реализаций слот-логики на компонент (`PiAgentRunnerService`, `CodexAgentRunnerService`, `ProductionLikeConnectivityCommandResolverService`, `ChainExecution/PromptFormatterService::resolveSlot`, `DynamicLoop/PromptFormatterService::resolveSlot`) и вызывающей стороны с литералом маркера (`ResolveChainRunnerService`); единая реализация TOML-экранирования; единое правило места скана; тесты компонента и потребителей; `docs/guide/roles.md` (правило места скана), `CHANGELOG.md`.
*   **Out of scope:** смежные дубли знания контракта профиля (перечислены в Комментариях) — отдельная будущая задача; изменение самого контракта слотов и value-семантики слота ролевого промпта; переписывание `watch-subagent.sh` на вызов PHP.
*   **Где делаем:** `src/Module/ChainDefinition/Domain/` (новый компонент), `src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php`, `src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php`, `src/Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php`, `src/Module/ChainExecution/Infrastructure/Service/Chain/PromptFormatterService.php`, `src/Module/DynamicLoop/Infrastructure/Service/PromptFormatterService.php`, `src/Module/ChainExecution/Infrastructure/Service/Agent/ResolveChainRunnerService.php`, тесты, `docs/guide/roles.md`, `CHANGELOG.md`.
*   **Текущее поведение:** контракт слотов описан в `docs/guide/roles.md`; слот-логика продублирована в пяти PHP-реализациях и в bash-части `docs/agents/skills/run-subagent/scripts/watch-subagent.sh`; место скана и значение слота ролевого промпта — runner-специфичны; TOML-экранирование реализовано двумя копиями; у контракта нет доменного дома — имена слотов и правила продублированы в каждой реализации.
*   **Прецеденты для переиспользования:** `RoleConfigVo::resolveCommandByComplexity` — поведение в Domain VO, используемое кросс-модульно (общий тип); `tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php`, `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` — тесты-шпильки контракта потребителей; `tests/Unit/Infrastructure/Service/AgentRunner/Codex/CodexAgentRunnerTest.php` и `tests/Unit/Infrastructure/Service/AgentRunner/Pi/PiAgentRunnerTest.php` — тесты сценариев подстановки; `tests/Unit/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverServiceTest.php` — тесты connectivity-резолвера.
*   **Критичные конвенции:** `docs/conventions/index.md` (слои DDD; Domain не зависит от Infrastructure); архитектурное правило Deptrac `CrossModuleDomainRule`: кросс-модульно доступны только общие типы (ValueObject/Enum/Dto) и Integration→Application — поэтому компонент принимает форму VO/Enum, а не Domain-сервиса; именование без Port/Adapter.

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [ ] Компонент слот-контракта в `src/Module/ChainDefinition/Domain/` (форма VO/Enum — общие типы): имена слотов `@system-prompt`, `@append-system-prompt`, `@user-prompt`; substring-сканирование (целый элемент и встроенные формы, подстановка всех вхождений, несколько слотов в одном элементе); правило места скана — по авторскому профилю до подстановок, подстановки не пересканируются; fail-fast на повтор `@user-prompt` (по вхождениям) и на слот без резолвнутого значения (литерал не уходит в CLI); приоритет именованных слотов над резолвом `@файл → содержимое`; точная операция для fallback-команды (точное совпадение маркера → подстановка пути, маркера нет — дописывание пары ключ+путь).
- [ ] Пять PHP-реализаций переведены на компонент и не содержат собственных копий правил (имена слотов, алгоритмы подстановки, проверки дублей); вызывающие стороны берут маркер из enum компонента, а не строковым литералом.
- [ ] Значение слота `@append-system-prompt` подставляется стратегиями компонента: путь к файлу или TOML-экранированное содержимое — с единой реализацией TOML-экранирования (вместо двух копий); выбор стратегии за потребителем (runner-специфичный контракт `docs/guide/roles.md` в этой части не меняется).
- [ ] Единое правило места скана (по авторскому профилю, подстановки не пересканируются) действует для всех PHP-потребителей; `docs/guide/roles.md` описывает это правило без runner-исключений. Вариант со сканом по собранной команде не применяется — он регрессирует acceptance-сценарии ниже.
- [ ] Acceptance-тесты зелёные без изменения их смысла: `buildCommandIgnoresUserPromptLiteralInjectedViaAppendPromptRoleContent`, `buildCommandAppendsUserPromptPositionallyWhenOnlyRoleContentMentionsSlot`, `codexAppendSystemPromptSlotDivergenceIsFixedByBothConsumers`.
- [ ] bash-копия слот-логики в `docs/agents/skills/run-subagent/scripts/watch-subagent.sh` остаётся и закреплена тестами-шпильками `ProfileContractEquivalenceTest` и `WatchSubagentScriptTest` (зелёные); в PHP-части скрипта (heredoc с composer-autoload) дублей слот-логики нет.
- [ ] Поведение потребителей сохранено: существующие тесты `PiAgentRunnerTest`, `CodexAgentRunnerTest`, `ProductionLikeConnectivityCommandResolverServiceTest`, `PromptFormatterServiceTest`, `ValidateConnectivityCommandTest` зелёные без изменения их смысла; осознанное изменение — только место скана у pi (приводится к общему правилу; для реалистичных профилей поведение совпадает).
- [ ] Новый код Domain покрыт модульными тестами правил контракта (substring и встроенные формы, несколько слотов в элементе, fail-fast на повтор и на неразрешённый слот, отсутствие пересканирования подстановок, приоритет именованных слотов, точная операция fallback-команды, TOML-экранирование) — не менее 80% покрытия затронутых участков.
- [ ] PHPDoc и документация не противоречат компоненту: семантика слотов и правило места скана описаны едино; `CHANGELOG.md` дополнен.
### 🟡 Желательно (Should Have)
- [ ] Описания правил в PHPDoc потребителей сокращены до ссылки на компонент (без дублирования формулировок правил).
### ⚫ Won't Have (Не будем делать)
- Изменение контракта слотов и value-семантики слота `@append-system-prompt` (путь vs TOML-экранированное содержимое — зафиксированный runner-специфичный контракт).
- Смежные дубли знания контракта профиля (перечислены в Комментариях) — отдельная будущая задача техдолга, в этой задаче не трогаются.
- Переписывание bash-слот-логики `watch-subagent.sh` на вызов PHP-компонента; изменения формата `session.json`, PHAR-упаковки, `config/chains.yaml`.
- Новые composer-зависимости; рефакторинг «всего рядом» без отдельной задачи.

## 4. План реализации (Implementation Plan)

Дизайн (решения):
1. **Дом компонента** — `src/Module/ChainDefinition/Domain/` рядом с `RoleConfigVo::resolveCommandByComplexity`: контракт командных профилей принадлежит ChainDefinition (модуль владеет YAML-профилями и выбором команды роли). Форма — VO с поведением + enum имён слотов: Deptrac `CrossModuleDomainRule` разрешает кросс-модульное использование только общих типов (ValueObject/Enum/Dto); Domain-сервис ChainDefinition недоступен из AgentRunner/ChainExecution/DynamicLoop без нарушения архитектурного правила.
2. **В компонент (общее знание контракта):** имена трёх слотов; substring-сканирование с подстановкой всех вхождений (в том числе несколько слотов в одном элементе); правило места скана (авторский профиль до подстановок, подстановки не пересканируются — однопроходная сборка); fail-fast на повтор `@user-prompt` (по вхождениям) и на слот без резолвнутого значения; предикат «элемент содержит именованный слот» (приоритет над `@файл`-резолвом); точная операция fallback-команды (маркер → путь, без маркера — дописывание пары ключ+путь — текущая семантика двух `PromptFormatterService::resolveSlot`); стратегии значения `@append-system-prompt` (путь | TOML-экранированное содержимое) с единой реализацией TOML-экранирования.
3. **Runner-специфичное остаётся у потребителей:** выбор стратегии значения `@append-system-prompt` (pi и навык — путь; codex — TOML-содержимое; connectivity-резолвер — обе ветки по `usesCodexSemantics`); источники значений (путь системного промпта, путь ролевого промпта из runnerArgs, сборка финального промпта); доставка промпта без слота (pi/codex — последним позиционным аргументом, навык — stdin).
4. **Границы модулей:** компонент потребляют `ChainDefinition/Infrastructure` (connectivity-резолвер), `AgentRunner/Infrastructure` (pi, codex), `ChainExecution/Infrastructure` и `DynamicLoop/Infrastructure` (делегирование из `resolveSlot` при неизменных сигнатурах `PromptFormatterInterface`/`DynamicLoopPromptFormatterInterface`); направления зависимостей не меняются — кросс-модульно только общий тип (VO/Enum).
5. **Копии:** bash-копия слот-логики в `watch-subagent.sh` неизбежна (скрипт в этом месте не выполняет PHP) — закрепляется тестами-шпильками `ProfileContractEquivalenceTest` + `WatchSubagentScriptTest`; копии в PHP-части скрипта (heredoc с composer-autoload) неизбежными не являются — при необходимости слот-логика берётся из компонента.
6. **Миграция по правилу места скана:** единое правило — скан по авторскому профилю; вариант со сканом по собранной команде отвергается (литерал слота в подставленном значении считался бы вхождением — регрессия acceptance-сценариев).

Шаги:
1. [ ] Компонент (VO + enum) в `src/Module/ChainDefinition/Domain/` + unit-тесты правил контракта.
2. [ ] Перевод пяти PHP-реализаций и вызывающей стороны на компонент; удаление дублей (константы слотов, алгоритмы подстановки, копия TOML-экранирования).
3. [ ] `docs/guide/roles.md` — единое правило места скана; `CHANGELOG.md` — запись.
4. [ ] Прогон всех suites и тестов-шпилек; grep-самопроверка отсутствия дублей имён слотов в исполняемом PHP-коде.

## 5. Критерии приёмки (Definition of Done)
- [ ] `vendor/bin/phpunit`, `vendor/bin/psalm`, `make deptrac` зелёные.
- [ ] Acceptance-тесты зелёные без изменения их смысла: `buildCommandIgnoresUserPromptLiteralInjectedViaAppendPromptRoleContent`, `buildCommandAppendsUserPromptPositionallyWhenOnlyRoleContentMentionsSlot`, `codexAppendSystemPromptSlotDivergenceIsFixedByBothConsumers`; миграция со сканом по собранной команде не применялась.
- [ ] Тесты-шпильки `ProfileContractEquivalenceTest`, `WatchSubagentScriptTest` зелёные.
- [ ] Существующие тесты потребителей зелёные без изменения их смысла: `PiAgentRunnerTest`, `CodexAgentRunnerTest`, `ProductionLikeConnectivityCommandResolverServiceTest`, `PromptFormatterServiceTest`, `ValidateConnectivityCommandTest`.
- [ ] Строковые литералы имён слотов в исполняемом коде `src/` и `apps/` (`.php`) встречаются только в компоненте; в `watch-subagent.sh` — только bash-копия; в PHP-части (heredoc) скрипта дублей слот-логики нет.
- [ ] Новый код Domain покрыт модульными тестами (не менее 80% затронутых участков).
- [ ] `docs/guide/roles.md` описывает место скана едино (по авторскому профилю, без runner-исключений); `CHANGELOG.md` дополнен; PHPDoc компонента описывает контракт слотов.

## 6. Самопроверка (Verification)
```bash
php vendor/bin/phpunit
vendor/bin/psalm
make deptrac
grep -rn "@system-prompt\|@append-system-prompt\|@user-prompt" src/ apps/ --include="*.php"   # литералы слотов — только компонент и тесты
php vendor/bin/todo-md validate TASK-techdebt-slot-contract-component
```

## 7. Риски и зависимости (Risks and Dependencies)
- Миграция места скана у pi (собранная команда → авторский профиль) меняет поведение на патологичных профилях (литерал слота в runnerArgs или в содержимом файла); для реалистичных профилей поведение совпадает, тестов на старую семантику нет. При обнаружении расхождения — вынести вопрос владельцу, не править тесты втихую.
- Форма компонента ограничена архитектурным правилом: Domain-сервис кросс-модульно недоступен потребителям — компонент обязан быть VO/Enum; иная форма ломает `make deptrac`.
- Объём: пять потребителей и их тесты — риск разрастания diff (ориентир декомпозиции — около 600 строк); при разрастании делить по потребителям отдельными задачами, не раздувать одну.
- `watch-subagent.sh` без dry-run запускает реальных агентов при прямом вызове — проверки эквивалентности только через существующие интеграционные тесты.
- Зависимость `TASK-techdebt-codex-user-prompt-slot` выполнена (value-семантика слота `@append-system-prompt` зафиксирована как runner-специфичный контракт) — блокеров нет.

## 8. Источники (Sources)
- [Контракт командных профилей (слоты)](../docs/guide/roles.md)
- [Value-семантика слота `@append-system-prompt` и границы скоупа компонента](done/TASK-techdebt-codex-user-prompt-slot.todo.md)
- [Отчёт архитектурного ревью: дубли слот-контракта](../docs/agents/reports/system-architect-loki/2026-12-01_22-42_unified-profile-contract-re-review.md)
- [Ретроспектива серии: реестр обещаний владельцу](../docs/agents/team-retro/2026-12-02_19-09-profile-contract-brainstorm-prompt-series.md)

## 9. Комментарии (Comments)
- Смежные дубли знания контракта профиля — вне скоупа, отдельная будущая задача техдолга (файл не заводится): сообщение fail-fast об отсутствии командного профиля (6 копий), парсинг опций командной строки (2 копии: PHP-метод и bash-версия), `basename(command[0])` (3–4 места), парсинг уровня сложности из task-файла (2 места). Естественный домен той задачи — тот же компонент, рядом с `RoleConfigVo`.
- Состав финального промпта (previous context + задача) — ответственность потребителя, в компонент не входит.

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-03 02:14:44 (1796264084) | Архитектор Локи (pi) | Создание задачи |
| 2026-12-03 02:24:09 (1796264649) | Архитектор Локи (pi) | Постановка заполнена: Human Brief, цель, контекст и границы, MoSCoW, план реализации (DS), DoD, риски, источники |
