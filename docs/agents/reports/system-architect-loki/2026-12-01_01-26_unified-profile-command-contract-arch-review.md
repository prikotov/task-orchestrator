# Архитектурное ревью: TASK-feat-unified-profile-command-contract — единый контракт consumption `command_profiles` (contract v2)

**Роль:** Архитектор Локи (system-architect)
**Дата:** 2026-12-01
**Объект:** ветка `task/unified-profile-command-contract`, незакоммиченные изменения рабочего дерева (`git diff` + 3 untracked), база `main` `82fdd2ff`
**Задача:** TASK-feat-unified-profile-command-contract
**Трек:** архитектурное ревью (RACI RV-A). Функциональное ревью с верификацией — Ревьювер Бэка Пуаро, `docs/agents/reports/code-reviewer-backend/2026-12-01_00-42_unified-profile-command-contract-review.md` (содержательный вердикт — апрув). Настоящий проход — только архитектурная сторона: целостность контракта, двойные источники истины, слои, расширяемость, слепые зоны, цена сложности.

---

## 1. Вердикт

**Change Request (архитектурный трек).**

Изменение по сути правильное: слот-контракт (contract v2) устраняет главный design smell — per-runner шаблоны в bash как второй источник истины; verbatim-исполнение профиля обоими потребителями закрывает класс дефекта host TasK; расширяемость навыка достигнута. Но заявленная «единая семантика» не выдержана в граничных случаях контракта, а сам слот-контракт размножен по кодовой базе в ≥4 независимые реализации — и копии **уже разъехались** (значение слота, fail-fast, substring vs exact, многослотовые элементы).

- **A-CR-1** (важное) — «слот без значения»: литерал `@append-system-prompt`/`@system-prompt` молча уходит в CLI (воспроизведено пробой).
- **A-CR-2** (важное) — два слота в одном элементе: Pi разрешает только первый, bash/codex/connectivity — все; плюс асимметрия подавления пары `--system-prompt` (воспроизведено пробой).
- **A-CR-3** (важное) — `@append-system-prompt` в codex-цепочке: код подставляет **содержимое** файла, документ контракта — **путь**; утверждение об эквивалентности вызовов неверно для codex-профилей. Минимум — правка документа + задача техдолга.
- **A-CR-4** (среднее) — `validate:connectivity` не применяет правило «повтор слота — fail-fast», одобряя профили, которые оба реальных потребителя отклонят.
- **A-CR-5** (мелкое) — незакрытый остаток V-r-1 Пуаро: битая ссылка в `@techdebt`-комментарии.

Плюс 3 задачи (A-T-1…A-T-3, не блокируют) и 4 наблюдения (A-O-1…A-O-4). Замечания Пуаро CR-1…CR-8 / O-1…O-7 в архитектурной части перепроверены там, где пересекаются с контрактом: их устранение подтверждаю.

## 2. Метод и доказательная база

- `git diff` рабочего дерева: 20 изменённых файлов `+1610/−116`, 3 untracked; чтение всех четырёх потребителей слот-контракта, [docs/guide/roles.md](../../../../docs/guide/roles.md), тестов (`WatchSubagentScriptTest`, `ProfileContractEquivalenceTest`, `PiAgentRunnerTest`, connectivity-тест).
- **Пробы на реальном [`PiAgentRunnerService`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php)** (стаб `RunAgentProcessLifecycleServiceInterface`, файлы в `/tmp`; код репозитория не изменялся) — 5 кейсов, протокол в разделе 4. Пробник: `/tmp/loki-probe/probe.php`, `/tmp/loki-probe/probe4.php`.
- Внешние источники не использовались. 📚 — нет.

## 3. Результаты по пунктам задания

### (1) Целостность единого контракта — ⚠ частично

Ядро контракта целостно: три слота (`@system-prompt`, `@append-system-prompt`, `@user-prompt`), substring-семантика, `@user-prompt` опционален с каналом по умолчанию — согласовано в [roles.md:7-58](../../../../docs/guide/roles.md) и подтверждено тестами. Однако «единая семантика» держится только для одиночных слотов в одиночных элементах и только для pi-семейства значений:

| Аспект | Pi (PHP) | watch-subagent.sh | Codex (PHP) | connectivity |
| :--- | :--- | :--- | :--- | :--- |
| Substring-подстановка | да | да | да | да |
| Несколько слотов в одном элементе | **только первый** (A-CR-2) | все | все | все |
| Слот без значения | **литерал в CLI** (A-CR-1) | значения всегда есть | литерал в CLI | fabricate temp-файл |
| Повтор `@user-prompt` | fail-fast | fail-fast | n/a (техдолг) | **молча подставляет** (A-CR-4) |
| Значение `@append-system-prompt` | путь | путь | **содержимое (TOML)** (A-CR-3) | путь / содержимое по `codex`-ветке (A-CR-3) |

Эквивалентность Pi↔bash закреплена [`ProfileContractEquivalenceTest.php`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php) (5 кейсов), но матрица выше показывает: тест шпильшует узкую полосу, а контракт декларирует больше.

### (2) Устранение двойного источника истины — ✅ для запуска, ⚠️ появились новые копии

- **Per-runner знание из bash основного пути ушло:** `case pi|codex`-шаблоны построения команды уступили verbatim-режиму ([`watch-subagent.sh:656-698`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh)), deprecated-шаблоны остались только в fallback-ветке с предупреждением — это санкционировано постановкой.
- **Остались осознанно** (санкция задачи): извлечение метаданных provider/model/thinking из профиля и валидатор pi-флагов. Валидатор, впрочем, теперь дублируется в PHP и bash — CR-6 Пуаро пришлось чинить в обеих копиях.
- **Новый двойной источник истины:** контракт слотов воспроизведён как минимум в 4 PHP-реализациях (A-CR-1…A-CR-3 — их фактические расхождения) + bash-копия. Копии уже не эквивалентны.
- **Скрытые новые связи:**
  - [`ProductionLikeConnectivityCommandResolverService`](../../../../src/Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php) (ChainDefinition) несёт codex-специфику: `usesCodexSemantics` + свой дубль TOML-эскейпинга ([строки 49, 66, 94, 167](../../../../src/Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php)) — per-runner знание не исчезло, а мигрировало в чужой модуль;
  - `AgentDtoMapper` ([строка 33](../../../../src/Module/ChainExecution/Integration/Service/AgentRunner/AgentDtoMapper.php)) берёт имя раннера из `command[0]` без `basename`, а bash — с `basename` (A-T-3);
  - `load_role_profile` в bash содержит внутренний 7-строчный позиционный протокол PHP-heredoc ↔ bash (строки 1-7, base64/NUL) — приемлемо в пределах одного файла, но магические номера строк растут.

### (3) Слоистая дисциплина — ✅ без нарушений, с оговоркой о домене контракта

Deptrac чист (0 violations — прогоны Пуаро, §3 его отчёта); слот-резолв размещён в Infrastructure потребителей, что корректно для сборки CLI; запрет Ports&Adapters-терминологии соблюдён. Оговорка: у контракта нет доменного дома — [`RoleConfigVo`](../../../../src/Module/ChainDefinition/Domain/ValueObject/RoleConfigVo.php) (Domain) только документирует, а имена слотов и семантика живут строковыми литералами/константами в Infrastructure. Для трёх слотов это терпимо, но это и есть корень A-CR-2/A-CR-3 (см. A-T-2). Точки `resolveSlot` с exact-семантикой в [`ChainExecution/PromptFormatterService`](../../../../src/Module/ChainExecution/Infrastructure/Service/Chain/PromptFormatterService.php) (строки 83-103) и [`DynamicLoop/PromptFormatterService`](../../../../src/Module/DynamicLoop/Infrastructure/Service/PromptFormatterService.php) (строки 118-138) — предсуществующие потребители слота `@system-prompt` со **старой** семантикой: встраивание `--system-prompt=@system-prompt` в fallback-команду не резолвится, а сверху аппендится пара `--system-prompt <путь>` — класс дефекта CR-2, живущий в незатронутых диффом местах.

### (4) Расширяемость — ✅ с задокументированными ограничениями

Навык: профиль с unknown-CLI запускается verbatim без правок скрипта (DoD № 2, тест `unknownCliProfileRunsVerbatimWithoutScriptChanges`). PHP: нужен зарегистрированный раннер (задокументировано в [roles.md:11-13](../../../../docs/guide/roles.md)); тонкость `basename`-vs-сырое `command[0]` — A-T-3. Событийные фильтры и метаданные остаются pi/codex-only — для unknown-CLI деградация оговорена (raw + предупреждение), по метаданным — тихая (A-O-4).

### (5) Слепые зоны — ⚠ см. A-CR-1…A-CR-4, A-O-1

Не покрыты ни тестами, ни документацией: слот без значения (A-CR-1), многослотовый элемент (A-CR-2), расхождение «путь/содержимое» для `@append-system-prompt` (A-CR-3), дубль слота в connectivity (A-CR-4), fallback-команды со слотами вне substring-контракта (A-O-1).

### (6) Цена решения — ✅ оправдана при плане удаления fallback

`watch-subagent.sh` вырос до 1497 строк (`+292`). Разбор — в разделе 7.

## 4. Запросы на изменение

### A-CR-1 (важное). Слот без значения молча уходит литералом в CLI — [`PiAgentRunnerService.php:415-435`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php)

**Что:** `resolvePromptMarkers()` подставляет значение только если оно найдено (`$systemPath !== null`, `$appendPath !== null`); иначе литерал слота остаётся в argv. Контракт ([roles.md:18-20](../../../../docs/guide/roles.md)) поведение «слот есть, значения нет» не определяет.

**Доказательство (проба, реальный сервис):**

```
Проба 2: профиль … '--append-system-prompt', '@append-system-prompt', '@user-prompt', runnerArgs=[]
  → argv: [… '--append-system-prompt', '@append-system-prompt', '[Задача]: T' …]   ← литерал в CLI
Проба 3: профиль … '--system-prompt=@system-prompt', …, systemPrompt='just inline text, not a file'
  → argv: [… '--system-prompt=@system-prompt', '[Задача]: T' …]                    ← литерал в CLI
```

**Почему важно:** bash всегда имеет значения (`$ROLE_FILE`, `$SYSTEM_PROMPT_FILE`), connectivity создаёт temp-файлы — только PHP-путь молча портит запуск (класс «маличливой порчи» из CR-1 Пуаро). Противоречит правилу AGENTS.md «не подставляй предполагаемые значения… немедленно завершай работу с ошибкой».

**Что сделать:** fail-fast (`InvalidArgumentException`) при присутствии слота и отсутствии значения — в [`resolvePromptMarkers()`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php); правило явно добавить в «Правила контракта» [roles.md:29-58](../../../../docs/guide/roles.md); тесты на оба случая. Альтернатива (если fail-fast сочтут резким) — warning-лог + задача, но поведение обязано стать определённым.

### A-CR-2 (важное). Два слота в одном элементе: Pi разрешает только первый; асимметрия подавления пары `--system-prompt` — [`PiAgentRunnerService.php:415-435`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php), [`PiAgentRunnerService.php:330-340`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php)

**Что:** `resolvePromptMarkers()` после подстановки первого слота делает `continue` (строки 424, 428) и не проверяет второй слот в том же элементе. В [`watch-subagent.sh:690-692`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) выполняются три последовательные замены на элемент, в [`CodexAgentRunnerService::resolvePromptSlots()`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php) и connectivity — тоже все. Дополнительно: подавление пары `--append-system-prompt` идёт через `containsNamedSlot()` (все формы встраивания, [строка 136](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php)), а подавление пары `--system-prompt` — через `hasSystemPromptFlag()` (только флаговые формы, [строки 330-340](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php)).

**Доказательство (пробы):**

```
Проба 1: элемент 'sys=@system-prompt,role=@append-system-prompt'
  → Pi: 'sys=/tmp/probe_sys.md,role=@append-system-prompt'   ← второй слот литералом
  → bash: 'sys=<path>,role=<path>'                            ← оба разрешены
Проба 4: элемент 'model_instructions_file=@system-prompt' (не-флаговый)
  → Pi: слот разрешён, НО пара '--system-prompt', '/tmp/probe_sys.md' продублирована в конец
```

**Почему важно:** DoD № 1 «один профиль → консистентные вызовы»; многослотовый элемент — заявленная форма контракта («подстановка внутри элемента», [roles.md:32-33](../../../../docs/guide/roles.md)). Двойная пара — тот самый класс дефекта, который чинил CR-2.

**Что сделать:** (a) в `resolvePromptMarkers()` убрать `continue` — обрабатывать оба слота в элементе (как codex/bash); (b) подавление system-пары перевести на `containsNamedSlot(self::SYSTEM_PROMPT_SLOT)` (та же семантика, что у append-пары) либо явно задокументировать исключение; (c) тест: элемент с двумя слотами, элемент `model_instructions_file=@system-prompt` без дубля пары; кейс в [`ProfileContractEquivalenceTest.php`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php).

### A-CR-3 (важное). `@append-system-prompt` в codex-цепочке: код подставляет содержимое, контракт — путь — [`CodexAgentRunnerService.php:37-38,71-72,197-198`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php), [`roles.md:19,230`](../../../../docs/guide/roles.md)

**Что:** таблица контракта и текст ([roles.md:19](../../../../docs/guide/roles.md): «путь к файлу ролевого промпта»; [roles.md:230](../../../../docs/guide/roles.md): «слот подставляет ПУТЬ к файлу роли… не во встроенное значение `developer_instructions`») декларируют path-семантику. Фактически: `CodexAgentRunnerService::resolvePromptSlots()` подставляет **содержимое файла с TOML-экранированием** (PHPDoc [строки 37-38, 71-72](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php)), connectivity — путь или содержимое по `usesCodexSemantics` ([строки 49-66](../../../../src/Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php)), навык — всегда путь ([`watch-subagent.sh:691`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh)).

**Следствия:** профиль `model_instructions_file=@append-system-prompt` работает в навыке и ломается в PHP codex (получит TOML-текст как имя файла); профиль `developer_instructions=@append-system-prompt` — ровно наоборот. Утверждение [roles.md:10-11](../../../../docs/guide/roles.md) «Один и тот же профиль даёт эквивалентные вызовы у обоих потребителей» для codex-профилей неверно. Повторение CR-5 в другом измерении: расхождение не оформлено ни отступлением, ни задачей.

**Что сделать (минимум — в этом PR):** (a) в таблице контракта и утверждении эквивалентности зафиксировать реальное поведение codex-раннера (содержимое/TOML) и сузить claim эквивалентности; (b) завести задачу техдолга на унификацию value-семантики слота (как для `@user-prompt` в CR-5) — например, на вынос TOML-эскейпинга/семантики в общий компонент (A-T-2) и приведение codex-раннера к path-семантике либо явное разделение слотов. Ссылка на задачу — в `@techdebt`-комментарии рядом с [`CodexAgentRunnerService.php:107-113`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php).

### A-CR-4 (среднее). `validate:connectivity` не применяет fail-fast на повтор слота — [`ProductionLikeConnectivityCommandResolverService.php:56-61,120-146`](../../../../src/Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php)

**Что:** дубль `@user-prompt` в команде подставляется молча дважды (`containsMarker` + `replaceMarkers`, счётчика вхождений нет), тогда как контракт ([roles.md:36](../../../../docs/guide/roles.md): «Повтор слота — fail-fast до запуска») и оба реальных потребителя (Pi — `resolveUserPromptSlot()`, навык — цикл подсчёта) профиль отклонят. PHPDoc сервиса сам ссылается на слот-контракт `docs/guide/roles.md`.

**Почему важно:** `validate:connectivity` — предзапускная валидация конфигурации; она одобрит профиль, который молча не запустится. Ложное зелёное — хуже отсутствия проверки.

**Что сделать:** при `containsMarker(…, USER_PROMPT_MARKER)` считать вхождения (`substr_count`) и бросать `RuntimeException` при >1 (та же семантика, что у потребителей); тест на дубль.

### A-CR-5 (мелкое). Битая ссылка в `@techdebt`-комментарии (незакрытый остаток V-R-1 Пуаро) — [`CodexAgentRunnerService.php:113`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php)

**Что:** комментарий указывает `todo/TASK-techdebt-codex-user-prompt-slot.todo.md`, файл фактически в `todo/backlog/TASK-techdebt-codex-user-prompt-slot.todo.md` (задача `TASK-techdebt-codex-user-prompt-slot`; ссылка — по ID без относительного пути: файл задачи переезжает в `todo/done/`). Пуаро просил поправить в этом же коммите — не сделано.

**Что сделать:** поправить путь в комментарии; поиском проверить, что в документах PR нет других ссылок на `todo/TASK-techdebt-codex-user-prompt-slot` без `backlog/`.

## 5. Задачи (не блокируют merge)

- **A-T-1. Завести задачу на удаление deprecated fallback-шаблонов pi/codex из `watch-subagent.sh`.** Скрипт обещает «будут удалены» ([`watch-subagent.sh:702-705`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh)), но в `todo/` задачи на удаление нет — временная сложность рискует стать постоянной (единственная близкая задача — `TASK-feat-runner-provider-fallback`, это другое). Либо задача, либо явное решение о бессрочности.
- **A-T-2. Общий компонент слот-контракта в PHP.** Выделить имена слотов + substring-резолв + fail-fast дублей + правила подавления пар в один компонент (проектный прецедент — [`src/Component/`](../../../../src/Component/) для сквозного) и мигрировать на него Pi/Codex-раннеры и connectivity-резолвер; `resolveSlot` ChainExecution/DynamicLoop перевести на substring-семантику либо явно вывести fallback-команды из зоны действия контракта (дописать в [roles.md](../../../../docs/guide/roles.md)). Bash-копия остаётся единственной неизбежной — её шпильшует [`ProfileContractEquivalenceTest.php`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php). Это одновременно устраняет корень A-CR-2/A-CR-3/A-CR-4.
- **A-T-3. Маршрутизация раннера: `basename` vs сырое `command[0]`.** [`AgentDtoMapper.php:33`](../../../../src/Module/ChainExecution/Integration/Service/AgentRunner/AgentDtoMapper.php) берёт `command[0]` как есть, реестр ищет точное имя ([`AgentRunnerRegistryService::get()`](../../../../src/Module/AgentRunner/Domain/Service/AgentRunnerRegistryService.php)): профиль `/usr/bin/pi …` работает в навыке (basename `pi`) и даёт `RunnerNotFoundException` в PHP. Либо нормализация через `basename`, либо оговорка в [roles.md](../../../../docs/guide/roles.md) («`command[0]` — точное имя зарегистрированного раннера»).

## 6. Наблюдения (без блокировки)

- **A-O-1.** Fallback-команды (`roles.<role>.fallback.command`, [roles.md:84](../../../../docs/guide/roles.md)) содержат слот `@system-prompt`, но резолвятся [`resolveSlot()`](../../../../src/Module/ChainExecution/Infrastructure/Service/Agent/ResolveChainRunnerService.php) (строки 54-60) со **старой** exact-семантикой: встроенная форма не резолвится, пара `--system-prompt <путь>` аппендится поверх — доходит до `buildCommand` уже с дублем. Предсуществующее, вне диффа; фиксируется задачей A-T-2 или оговоркой в документации.
- **A-O-2.** Утверждение [roles.md:10-11](../../../../docs/guide/roles.md) «эквивалентные вызовы у обоих потребителей» верно только для профилей со слотом `@user-prompt`: без слота каналы доставки разные (argv последним элементом в PHP vs stdin в навыке) — это задокументировано ниже ([roles.md:34-36](../../../../docs/guide/roles.md)) и закреплено тестом `bothConsumersDeliverPromptByDefaultChannelWithoutSlot`, но вводная фраза шире факта. Сузить формулировку.
- **A-O-3.** 7-строчный позиционный протокол PHP-heredoc ↔ bash в `load_role_profile` ([`watch-subagent.sh:430-448`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh), NUL + base64 в строке 7) — внутренний мини-контракт с магическими номерами строк. В пределах одного файла терпимо (fail-fast на строке 7 есть — O-7 Пуаро), но при следующем расширении протокола стоит перейти на одну JSON-строку.
- **A-O-4.** Для unknown-CLI деградация событийных фильтров оговорена предупреждением, а деградация метаданных (provider/model/thinking в отчётах и CLI-приоритетах) — тихая. Стоит одной оговорки в [roles.md](../../../../docs/guide/roles.md) («метаданные извлекаются best-effort по флагам pi/codex»).

## 7. Цена решения (сложность `watch-subagent.sh`)

1497 строк (`+292`). Разбор по статьям:

| Статья | Оценка |
| :--- | :--- |
| Verbatim-путь подстановки слотов ([`watch-subagent.sh:656-698`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh)) | Оправдан: одна подстановка против прежнего знания о флагах каждого раннера; включая защиту `patsub_replacement` (CR-1) — узкая, но необходимая |
| Deprecated fallback-шаблоны ([`watch-subagent.sh:702-725`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh)) | Временная цена постановки (совместимость host-конфигов); оправдана **только** с задачей на удаление (A-T-1) |
| Валидатор pi-профилей + маскирование промпта в run-log | Согласованы постановкой/чек-листом безопасности; ~45 строк |
| **Итог** | Цена скрипта приемлемая и контрактом оправдана; непогашенная цена решения — не скрипт, а дублирование слот-логики в PHP (A-T-2) и бессрочный fallback (A-T-1) |

Альтернатива (рассмотрена и отвергнута как избыточная сейчас): генерация bash-версии контракта из единого описания — окупится только при добавлении слотов; достаточная мера — общий PHP-компонент (A-T-2) + существующий equivalence-тест.

## 8. Границы ревью

- Проверено: пункты (1)-(6) задания; пересечение с CR-1…CR-8/O-1…O-7 Пуаро — только архитектурная часть (подтверждаю устранение CR-1, CR-2, CR-4, CR-6, O-1, O-4, O-7 по коду).
- Не проверялось (вне трека): безопасность/секреты (функциональный трек Пуаро), полный прогон `make check` (код не менялся, прогоны Пуаро от 01:00-01:10 актуальны), содержимое PHAR/codex-bridge (заявлены Out).
- Процессные пункты B-1…B-3 из отчёта Пуаро остаются в силе (untracked тест в коммит, статус задачи, маркер `.make-check.json`).
- Код в ходе ревью не изменялся (пробы — только в `/tmp`).

---

**Рефлексия по запросу:** `сложность запроса` 6/10 (сквозной контракт на 4 потребителей + bash, но материал полностью в руках: дифф, постановка, отчёт Пуаро), `уровень контекста` 9/10 (постановка + функциональное ревью + рабочее дерево + тесты), `риск ошибки` 4/10 (ключевые находки воспроизведены пробами на реальном сервисе; суждения по слоям/цене — экспертные). Запрос не является проблемным по формуле AGENTS.md.

---

## Верификационное ревью

**Дата:** 2026-12-01
**Роль:** Архитектор Локи (system-architect)
**Объект:** доработка в ветке `task/unified-profile-command-contract` (рабочее дерево, база `main` `82fdd2ff`)
**Задача:** TASK-feat-unified-profile-command-contract
**Область проверки:** только устранение замечаний A-CR-1…A-CR-5 настоящего ревью и перенос отчёта в `system-architect-loki/`. Задачи A-T-1…A-T-3 — вне проверки (решение тимлида: предложит владельцу отдельными задачами после PR). Наблюдения A-O-1…A-O-4 не перепроверялись. Функциональная сторона (безопасность, полный `make check`) — трек Пуаро.

### Метод

- Чтение диффа рабочего дерева по всем файлам, связанным с замечаниями; чтение `docs/guide/roles.md`, `todo/backlog/TASK-techdebt-codex-user-prompt-slot.todo.md`, тестов.
- **Новые пробы на реальных сервисах** (стаб `RunAgentProcessLifecycleServiceInterface`, файлы в `/tmp`; код репозитория не изменялся) — 6 кейсов V1…V6, протокол ниже. Пробник: `/tmp/loki-probe/probe5.php`.
- Поиск по репозиторию живых ссылок на `todo/TASK-techdebt-codex-user-prompt-slot` и старый путь отчёта.
- Прогон проверок ветки: `vendor/bin/phpunit`, `vendor/bin/psalm`.
- Внешние источники не использовались. 📚 — нет.

### Проверенные замечания и результат

| Замечание | Результат | Доказательство |
| :--- | :--- | :--- |
| A-CR-1 (слот без значения — fail-fast) | **устранено** | пробы V1, V2; тесты `buildCommandRejectsSystemPromptSlotWithoutResolvableValue`, `buildCommandRejectsAppendPromptSlotWithoutResolvableValue`; правило в [roles.md](../../../../docs/guide/roles.md) («Правила контракта») |
| A-CR-2 (все слоты в элементе + симметрия подавления пар) | **устранено** | пробы V3, V4; тесты `buildCommandResolvesAllSlotsInSingleElement`, `buildCommandDoesNotDuplicateSystemPromptPairAfterNonFlagSlotEmbedding` |
| A-CR-3 (codex путь/содержимое: контракт + задача техдолга) | **устранено** (в минимуме из запроса на изменение) | [roles.md](../../../../docs/guide/roles.md): исключение в таблице контракта, сужение claim эквивалентности до pi-профилей, раздел «Примеры профилей для разных CLI»; задача техдолга `TASK-techdebt-codex-user-prompt-slot` дополнена вторым контуром |
| A-CR-4 (connectivity валит дубль `@user-prompt`) | **устранено** | проба V5 (дубль — `RuntimeException` до создания temp-файлов), V6 (одиночный слот — подстановка в позиции); тест `rejectsDuplicateUserPromptSlotLikeRealConsumers` |
| A-CR-5 (путь в `@techdebt`-комментарии) | **устранено** | оба комментария в [`CodexAgentRunnerService.php`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php) указывают `todo/backlog/…`; поиском других живых ссылок без `backlog/` не найдено |
| Перенос отчёта в `system-architect-loki/` | **выполнено** | файл в `docs/agents/reports/system-architect-loki/`, в `system-architect/` копии нет; относительные ссылки живы (глубина пути не изменилась); ссылка в задаче техдолга обновлена |

#### Протокол проб (реальные сервисы)

```
V1 (A-CR-1): append-слот без значения (runnerArgs без --append-system-prompt)
  → InvalidArgumentException: "…contains the @append-system-prompt slot, but no resolvable append prompt file…"
  (было по пробе 2: литерал '@append-system-prompt' в argv)
V2 (A-CR-1): system-слот, systemPrompt = inline-текст (не файл)
  → InvalidArgumentException: "…contains the @system-prompt slot, but no resolvable system prompt file…"
  (было по пробе 3: литерал '--system-prompt=@system-prompt' в argv)
V3 (A-CR-2): элемент 'sys=@system-prompt,role=@append-system-prompt'
  → 'sys=/tmp/probe_sys.md,role=/tmp/probe_role.md'   ← оба слота разрешены
  (было по пробе 1: второй слот литералом)
V4 (A-CR-2): элемент 'model_instructions_file=@system-prompt' (не-флаговый)
  → слот разрешён, flagCount(--system-prompt) = 0   ← пары из request не дублируются
  (было по пробе 4: пара '--system-prompt', '<путь>' продублирована в конец)
V5 (A-CR-4): connectivity, '@user-prompt' в двух элементах
  → RuntimeException: "…contains the @user-prompt slot 2 times…" (до создания temp-файлов)
V6 (A-CR-4): connectivity, одиночный '@user-prompt'
  → промпт в позиции слота, хвостового append нет
```

Дополнительно сверена аргументация A-CR-4: `watch-subagent.sh` действительно валит дубль `@user-prompt` по **вхождениям** (не элементам) — строки 545-557 скрипта; семантика connectivity-фикса (`substr_count` по элементам) симметрична обоим реальным потребителям.

#### Замечания к результату (не блокируют)

- **A-CR-3 — остаток осознанный:** сама унификация value-семантики не сделана (это и не входило в минимум «правка документа + задача техдолга») — она лежит в дополненной задаче техдолга (Should Have + DoD). До её закрытия расхождение codex «содержимое vs путь» задокументировано, claim эквивалентности сужен — утверждение «единая семантика» больше не выдаётся за факт без оговорки.
- **Формулировка «Повтор слота — fail-fast»** в `roles.md` стоит в буллете про `@user-prompt` и кодом истолкована именно так (дубль `@system-prompt`/`@append-system-prompt` подставляется всеми вхождениями, не валится) — при следующей правке документа стоит расширить до «Повтор слота `@user-prompt`», чтобы не читалось как всеобщее правило.

### Верификация проверок ветки

- `vendor/bin/phpunit` — **OK**: 1843 теста, 5734 assert, 2 пропуска (прежние, окружение).
- `vendor/bin/psalm` — **0 ошибок** (168 info-замечаний, не ошибки).

### Вердикт

**Одобрено (архитектурный трек).** Все проверенные замечания — A-CR-1, A-CR-2, A-CR-3 (в заявленном минимуме), A-CR-4, A-CR-5 — устранены с тестами и документацией, перенос отчёта выполнен. Остатков по проверяемой области нет. A-T-1…A-T-3 остаются в силе как будущие задачи (вне проверки, решение тимлида); процессные пункты B-1…B-3 из отчёта Пуаро не перепроверялись.

---

**Рефлексия по верификационному запросу:** `сложность запроса` 4/10 (пять точечных замечаний и перенос файла, материал в руках), `уровень контекста` 9/10 (постановка + первичное ревью + дифф + пробы), `риск ошибки` 3/10 (каждое замечание воспроизведено пробой на реальном сервисе либо проверено поиском по репозиторию). Запрос не является проблемным по формуле AGENTS.md.
