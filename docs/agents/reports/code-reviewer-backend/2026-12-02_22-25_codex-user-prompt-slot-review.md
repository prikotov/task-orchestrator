# Ревью: TASK-techdebt-codex-user-prompt-slot — слот `@user-prompt` в codex-раннере и разделение value-семантики `@append-system-prompt` (RV-F)

**Роль:** Ревьювер Бэка Пуаро
**Дата:** 2026-12-02
**Объект:** ветка `task/codex-user-prompt-slot` — незакоммиченные правки рабочего дерева, 8 файлов (`git diff`), база `3f075473` (`chore(todo): start codex-user-prompt-slot task`)
**Задача:** TASK-techdebt-codex-user-prompt-slot

**Рефлексия запроса:** 🧩 сложность запроса: 7 из 10 (полное функциональное ревью: код раннера + unit/интеграционные тесты + контрактная документация + процессные артефакты) · 🗂️ уровень контекста: 9 из 10 (постановка с MoSCoW, DoD, A-CR-3, конвенции, база ветки) · 🛡️ риск ошибки: 4 из 10 (поведение подтверждено прогонами и двумя точечными пробами, а не только чтением диффа).

Допущения ревью: (1) предмет — текущее рабочее дерево, а не коммит (правки не закоммичены); (2) задача будет переведена в `done` и перенесена в `todo/done/` до запроса апрува (процесс `AGENTS.md`) — это влияет на CR-1; (3) DoD §5 допускает альтернативу «семантика явно разделена», поэтому разделение `@append-system-prompt` я не считаю отклонением само по себе (см. CR-3 — там про Should-Have и его оформление).

---

## 1. Вердикт

**Change Request.**

**Обновление (2026-12-02, верификационное ревью):** CR-1, CR-2, CR-3 устранены — вердикт изменён на **Approve**, см. [§9](#9-верификационное-ревью-2026-12-02-2318).

- **Функциональное ядро — принимаю.** Слот `@user-prompt` в `CodexAgentRunnerService` реализован честно: substring-семантика, fail-fast на повтор вхождений, подстановка на позиции слота, без слота — историческое поведение. Скан по авторскому профилю до `resolvePromptSlots()` — верное решение для codex-специфики (инъекция TOML-контента роли), и оно закрыто тестами сценариев A/B. Ложного покрытия не нашёл: оба новых интеграционных кейса не вакуумные — при отключённой подстановке падают и `assertCount` (лишний позиционный аргумент), и `assertSame` на элементе слота.
- **Блокирующее замечание одно (CR-1), и оно не в коде:** правка архивного отчёта Локи увела ссылку на **переходный** путь `todo/TASK-…todo.md`. Файл задачи по процессу переезжает в `todo/done/` — в этот момент `md-links` в `make check` краснеет (проверено экспериментом, §3). Это ровно тот анти-паттерн, который запрещает конвенция скилла `agent-report` («задача — по ID, без относительного пути»).
- **Два запроса на изменение (🟡):** завышенное утверждение об эквивалентности потребителей в `roles.md` и `CHANGELOG` (CR-2) и нереализованный/неоформленный Should-Have A-CR-3 — кейс эквивалентности codex-профиля со слотом `@append-system-prompt` (CR-3).
- Наблюдения без блокировки: O-1 (подстановка `str_replace` по всему элементу ломает гарантию PHPDoc в экзотической конфигурации — подтверждено пробой), O-2 (дублирование логики слота с pi + место скана не зафиксировано в правилах контракта), O-3 (предсуществующее: codex оставляет литералы `@system-prompt`/`@append-system-prompt`, а `roles.md` обещает fail-fast), O-4 (`PromptFormatterService` не знает слота — предсуществующее), O-5 (нит: рекомендация размещать слот последним элементом).
- Пункты финализации: B-1 (статус/чекбоксы/перенос задачи в `done`), B-2 (маркер `.make-check.json` не соответствует финальному дереву), B-3 (повторный `make check` после финализации с учётом CR-1).

Сводка: 🔴 1, 🟡 2, наблюдений 5, пунктов финализации 3.

---

## 2. Что ревьюил

| Файл | Предмет ревью |
| :--- | :--- |
| [`CodexAgentRunnerService.php`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php) | `USER_PROMPT_SLOT` (:62), `findUserPromptSlotElement()` (:272-299), `applyUserPromptSlotValue()` (:318-327), порядок в `buildCommand()` (:119-155), удаление двух `@techdebt`, PHPDoc-контракт (:37-55, :198-207, :247-299) |
| [`PiAgentRunnerService.php`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php) | только PHPDoc (:46-47): снята оговорка «слот поддержан лишь pi-раннером» — поведения не меняет |
| [`CodexAgentRunnerTest.php`](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Codex/CodexAgentRunnerTest.php) | 6 новых unit-тестов (:224-398): точная и встроенная форма, дубль в разных элементах и в одном, совместный резолв со `@system-prompt`, сценарии A/B инъекции литерала |
| [`ProfileContractEquivalenceTest.php`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php) | 2 новых кейса (:316-386), `writeFakeCodexRunner()` (:504-519), параметризация `orchestratorArgv(..., runner:)` (:392-427) |
| [`roles.md`](../../../../docs/guide/roles.md) | снятие ограничения CR-5 (:26-30), таблица контракта (:21, :23), фактор «runner-специфичное значение» (:187-190, :244-264), пример codex-профиля со слотом (:244) |
| [`CHANGELOG.md`](../../../../CHANGELOG.md) | две записи в `Unreleased` (:20 — `Added`, :33 — `Changed`) |
| [`2026-12-01_01-26_unified-profile-command-contract-arch-review.md`](../../../../docs/agents/reports/system-architect-loki/2026-12-01_01-26_unified-profile-command-contract-arch-review.md) | правки путей в архивном отчёте (:128, :193) |
| [`.make-check.json`](../../../../.make-check.json) | маркер локального прогона проверок |

Смешения целей в диффе не нашёл: правки pi-раннера — только комментарий (не поведение; требование Must Have «снять ограничение в документации» без него не выполнить), `watch-subagent.sh`, connectivity-резолвер, формат `session.json` и PHAR-упаковка не затронуты.

---

## 3. Фактические прогоны

| Команда | Результат | Сжатый вывод |
| :--- | :--- | :--- |
| `vendor/bin/phpunit` (все тесты) | ✅ | `OK, but some tests were skipped! Tests: 1877, Assertions: 5912, Skipped: 2` |
| `vendor/bin/phpunit tests/Unit/.../Codex/CodexAgentRunnerTest.php` | ✅ | `OK (31 tests, 72 assertions)` |
| `vendor/bin/phpunit tests/Integration/.../ProfileContractEquivalenceTest.php` | ✅ | `OK (8 tests, 123 assertions)` |
| `vendor/bin/psalm --no-cache --no-progress` | ✅ | ошибок нет |
| `vendor/bin/phpstan analyse --no-progress` | ✅ | `[OK] No errors` |
| `vendor/bin/phpcs --standard=phpcs.xml.dist src/` | ✅ | без замечаний |
| `vendor/bin/phpmd analyze src --ruleset=phpmd.xml` | ✅ | нарушений нет (baseline не расширялся) |
| `vendor/bin/deptrac analyse --config-file=depfile.yaml` | ✅ | `Violations 0`, `Errors 0` |
| `php vendor/prikotov/coding-standard/bin/validate-md-links` | ✅ (текущее дерево) | `All internal links valid` (448 файлов) |
| `php vendor/bin/todo-md validate todo --exclude=backlog,cancelled,done` | ✅ | `0 error(s)`; 64 warning — в других задачах, файл этой задачи `✓` |
| Проба поведения codex-раннера, сценарий «оба слота в одном элементе» | ⚠️ | `[4] x="Role text mentions the literal [Задача]: do the task as data." y="[Задача]: do the task"` — литерал в инъецированном контенте **подменён** (см. O-1) |
| Проба поведения: промпт содержит литерал `@user-prompt` | ✅ | `--prompt=[Задача]: add the @user-prompt slot to the runner` — без пересканирования и без дубля |
| Эксперимент `md-links` на битую ссылку в `docs/**` | ❌ (ожидаемо) | `broken-link: file not found: ../../todo/TASK-techdebt-codex-user-prompt-slot.todo.md` — подтверждает механизм CR-1 (временный пробный файл удалён, дерево чистое) |

Метод: статическое сопоставление диффа и постановки; точечные прогоны затронутых тестов и статики для спорных мест; две поведенческие пробы через публичный `buildCommand()` (без правок кода).

---

## 4. Соответствие постановке (MoSCoW и DoD)

| Требование | Статус | Доказательство |
| :--- | :--- | :--- |
| **Must.** Слот `@user-prompt` в codex: substring-семантика, fail-fast на повтор, без слота — прежнее поведение | ✅ | [`:272-299`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php), [`:130-155`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php); `substr_count` по элементам, `InvalidArgumentException` с тем же текстом, что у pi |
| **Must.** Unit-тесты: точная и встроенная формы, fail-fast на дубль, совместимость без слота | ✅ | [`CodexAgentRunnerTest.php:230,246,262,279,295`](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Codex/CodexAgentRunnerTest.php); совместимость без слота — существующий `buildCommandAppendsUserPromptAtEnd` (:90) |
| **Must.** `roles.md`: снять ограничение CR-5; `@techdebt`-комментарий удалить | ✅ | [`roles.md:26-30`](../../../../docs/guide/roles.md); поиск `техдолг\|расхожд\|унификац` по `roles.md`/`SKILL.md`/`README.md`/`codex.md` — пусто |
| **Should (A-CR-3).** Унификация value-семантики `@append-system-prompt` | ⚠️ не унифицировано | Реализована альтернатива DoD §5 — «семантика явно разделена»; оформление решения как отступления — CR-3 |
| **Should (A-CR-3).** `roles.md` без пометки о расхождении | ✅ | [`roles.md:23,244-264`](../../../../docs/guide/roles.md) — семантика описана как правило контракта |
| **Should (A-CR-3).** Кейс эквивалентности codex-профиля со слотом `@append-system-prompt` в `ProfileContractEquivalenceTest` | ❌ отсутствует | Хелпер явно исключает append-пару для codex, [`ProfileContractEquivalenceTest.php:406-410`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php); в файле задачи не оформлено — CR-3 |
| **Won't.** Изменения pi-раннера, `watch-subagent.sh`, connectivity-резолвера | ✅ | pi — только PHPDoc (:46-47); два других файла не тронуты |
| **Won't.** Формат `session.json`, PHAR-упаковка | ✅ | диффом не затронуты |
| **DoD.** `phpunit` + `psalm` зелёные | ✅ | §3 |
| **DoD.** codex-профиль со слотом даёт эквивалентный argv в PHP и навыке (интеграционный тест) | ✅ (с оговоркой) | Оба новых кейса; элемент с финальным промптом сравнивается раздельно — состав промпта по-прежнему ответственность потребителя (CR-2 — про формулировку, не про поведение) |
| **DoD.** Ограничение в `roles.md` снято | ✅ | [`roles.md:26-30`](../../../../docs/guide/roles.md) |
| **DoD.** A-CR-3: значение одинаково **или** семантика явно разделена; пометка снята | ✅ | Разделение описано в таблице и в разделе примеров; `@techdebt` удалён |

Архитектура и слои: изменения целиком в `Infrastructure` модуля `AgentRunner` (реализация раннера) + тесты и документация; Domain/Application не затронуты, Deptrac чист. Безопасность: новых векторов нет — команда собирается как argv-массив (без shell), значения слотов не логируются, секретов в диффе нет; fail-fast до запуска процесса сохранён.

---

## 5. Запросы на изменение

### 🔴 CR-1. Архивный отчёт: ссылка на переходный путь — `md-links` покраснеет при переносе задачи в `todo/done/`

**Файл/строки:** [`2026-12-01_01-26_unified-profile-command-contract-arch-review.md:128`](../../../../docs/agents/reports/system-architect-loki/2026-12-01_01-26_unified-profile-command-contract-arch-review.md) и [`:193`](../../../../docs/agents/reports/system-architect-loki/2026-12-01_01-26_unified-profile-command-contract-arch-review.md) — ссылки теперь ведут на `../../../../todo/TASK-techdebt-codex-user-prompt-slot.todo.md`.

**Что не так (два независимых дефекта):**

1. **Ломается CI ровно на обязательном шаге процесса.** По `AGENTS.md` задача перед запросом апрува переводится в `done` и переносится в `todo/done/`. После переноса цель ссылки исчезает, а `md-links` сканирует `docs/` и **не** исключает каталог отчётов: в [`.md-links.php`](../../../../.md-links.php) в исключениях только `todo/done/`, `todo/cancelled/`, `todo/backlog/`. Механизм проверен экспериментом (§3): битая ссылка вида `../../todo/TASK-…todo.md` даёт `broken-link: file not found`. Итог — `make check` красный в момент финализации, ровно как предупреждает конвенция скилла [`agent-report`](../../../../docs/agents/skills/agent-report/SKILL.md): «Поле „Задача“ заполняй по ID (`TASK-…`) без относительного пути к файлу: файл задачи переезжает в `todo/done/` после завершения, и относительная ссылка в отчёте ломается».
2. **Переписан исторический факт в архиве.** Было «файл фактически в `todo/backlog/…`» — стало «файл фактически в `todo/…`». На дату отчёта (2026-12-01) файл лежал именно в `todo/backlog/`; правка путей в архиве допустима как механическая, но она не должна менять утверждение о состоянии на момент ревью. Побочно: в той же таблице строка ниже ([`:193`](../../../../docs/agents/reports/system-architect-loki/2026-12-01_01-26_unified-profile-command-contract-arch-review.md)) по-прежнему утверждает «оба комментария … указывают `todo/backlog/…`» — внутри одной таблицы теперь два разных «фактических» пути.

**Что сделать (одно из двух, предпочтительно первое):**

- убрать относительную ссылку и сослаться на задачу **по ID**: `` `TASK-techdebt-codex-user-prompt-slot` `` в backtick-спане (без `[]()`); текст A-CR-5 вернуть к историческому «файл фактически в `todo/backlog/…`» — архив снова truthful, ссылок, которые сломаются, нет;
- либо отложить правку до финализации и указать итоговый путь `todo/done/TASK-…` (путь в исключениях `md-links`, ссылка не ломается никогда) — но тогда архив всё равно утверждает не то, что было на дату ревью.

**Почему блокирую:** это не косметика архивного документа, а гарантированный красный `make check` на следующем же обязательном шаге + прямое нарушение конвенции отчётов. Правка стоит двух строк.

### 🟡 CR-2. Завышенное утверждение об эквивалентности потребителей: `roles.md` и `CHANGELOG`

**Файл/строки:** [`roles.md:11-14`](../../../../docs/guide/roles.md), [`CHANGELOG.md:20`](../../../../CHANGELOG.md).

**Что не так.** Новый текст утверждает: «Слоты `@system-prompt` и `@user-prompt` дают **одинаковые значения у всех потребителей**», а `CHANGELOG` — «argv обоих потребителей **идентичен**». Это противоречит:

- таблице контракта четырьмя строками ниже ([`roles.md:21`](../../../../docs/guide/roles.md)): у `@user-prompt` источники разные — PHP: «previous context + `[Задача]: task`», навык: «промпт, переданный навыку»;
- собственному docblock интеграционного теста ([`ProfileContractEquivalenceTest.php:30-34`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php)): «идентичны по всем элементам, **кроме** финального пользовательского промпта»;
- ассертам новых кейсов: элемент слота сравнивается не на равенство, а двумя раздельными проверками ([`:333-343`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php), [`:367-376`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php));
- `@system-prompt`: «одинаковое значение» верно только когда `systemPrompt` запроса и `system_prompt_file` роли — один и тот же файл (в тесте так и есть, в общем случае — нет).

Это тот же класс дефекта, который команда уже ловила (S-2 ре-ревью Локи: «утверждение эквивалентности шире доказательной базы»), только с другой стороны: раньше claim был слишком широк в части `@append-system-prompt`, теперь — в части `@user-prompt`.

**Что сделать.** Сузить формулировку до фактической, например: «Слоты `@system-prompt` и `@user-prompt` резолвятся всеми потребителями контракта; argv совпадает по всем элементам, кроме элемента с финальным пользовательским промптом — его состав остаётся ответственностью потребителя (для pi- и codex-профилей это закреплено `ProfileContractEquivalenceTest`)». В `CHANGELOG:20` — заменить «argv обоих потребителей идентичен» на ту же оговорку (в соседней записи `:22` формулировка «кроме состава финального промпта» уже правильная — привести к единому виду).

### 🟡 CR-3. Should-Have A-CR-3 не реализован и не оформлен как осознанное отступление

**Файл/строки:** [`ProfileContractEquivalenceTest.php:406-410`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php); файл задачи, §3 (Should Have) и §9 (Comments).

**Что не так.** Should-Have прямо просит «кейс эквивалентности codex-профиля со слотом `@append-system-prompt` в `ProfileContractEquivalenceTest`». Кейса нет, а хелпер его исключает комментарием; значит **документированное исключение контракта ничем не защищено от тихого дрейфа**: если `CodexAgentRunnerService::resolvePromptSlots()` перестанет подставлять TOML-содержимое (или навык начнёт подставлять содержимое), ни один тест не покраснеет — обе стороны «эквивалентности» останутся зелёными в своих наборах.

DoD §5 допускает альтернативу «семантика явно разделена», и по поведению я претензий не имею. Но по [`review-functional.md`](../../../../docs/guide/review-functional.md) расхождение с Should-Have перестаёт быть отклонением только двумя способами: техдолг-задача либо **запись в файле задачи с причиной и утверждением тимлида**. Ни того, ни другого в диффе нет: §9 файла задачи содержит только исходное дополнение про A-CR-3, решения «не унифицируем, разделяем» с обоснованием и апрувом — нет.

**Что сделать (минимум — второй пункт):**

1. добавить «фиксатор расхождения» — кейс `codexProfileWithAppendSystemPromptSlot`, который проверяет **разные** ожидаемые значения у потребителей: PHP — `developer_instructions="<TOML-экранированный текст>"`, навык — `developer_instructions=<путь к файлу роли>`. Тест-фиксатор дороже комментария ровно на 20 строк и защищает контракт от дрейфа;
2. либо внести в §9 файла задачи запись: «Should-Have A-CR-3: унификация не выполняется, семантика разделена как контракт (причина: `developer_instructions` codex принимает только текст); кейс эквивалентности заменён фиксацией разделения; утверждено <тимлид>, <дата>» — и не забыть, что тогда Should-Have в §3 тоже надо привести в соответствие.

---

## 6. Наблюдения (не блокируют merge)

- **O-1. `str_replace` по всему элементу ломает гарантию PHPDoc в одной экзотической конфигурации** — [`CodexAgentRunnerService.php:323`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php), docblock [`:49-55`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php) и [`:305-310`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php). Если `@append-system-prompt` и `@user-prompt` стоят **в одном элементе** (`-c 'x="@append-system-prompt" y="@user-prompt"'`), а текст роли содержит литерал `@user-prompt`, то после инъекции `str_replace` подменяет **оба** вхождения (проба в §3: `x="…literal [Задача]: do the task as data."`), хотя docblock обещает «литерал `@user-prompt` в нём сохраняется дословно / не подменяется». Конфигурация экзотическая (обе пары в одном TOML-элементе смысла почти не имеют), поэтому не блокирую; лечится либо подстановкой ровно одного вхождения, либо сужением формулировки PHPDoc до «скан не пересканирует инъекцию; при совмещении слотов в одном элементе литерал в инъецированном тексте не сохраняется».
- **O-2. Дублирование логики слота с pi и незафиксированное правило «скан по авторскому профилю»** — [`CodexAgentRunnerService.php:272-327`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php) vs [`PiAgentRunnerService::resolveUserPromptSlot()`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php) (≈25 строк почти дословно, включая текст исключения; отличается только форма возврата). Место скана при этом **разное**: pi сканирует уже собранную команду (после runnerArgs, `@file`-резолва и маркеров), codex — авторский профиль. Для реалистичных профилей поведение совпадает (pi подставляет пути, инъекции контента у него нет), но утверждение «семантика едина» в [`roles.md`](../../../../docs/guide/roles.md) и PHPDoc стоит уточнить, а правило «скан `@user-prompt` — по авторскому профилю» — внести в раздел «Правила контракта» (сейчас оно живёт только в комментариях кода и в тестах). A-T-2 (общий компонент слот-контракта) после разделения семантики `@append-system-prompt` остаётся открытым — отдельной задачи в `todo/` на него не нашёл.
- **O-3. Предсуществующее: codex по-прежнему отдаёт литералы слотов в CLI, а `roles.md` обещает fail-fast у PHP-оркестратора** — [`roles.md:37-42`](../../../../docs/guide/roles.md) («Слот без резолвнутого значения — fail-fast … Литерал слота никогда не уходит в CLI») против [`CodexAgentRunnerService.php:206`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php) («литерал слота в CLI недостижим при корректных данных») и тестов [`CodexAgentRunnerTest.php:430`](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Codex/CodexAgentRunnerTest.php), [`:483`](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Codex/CodexAgentRunnerTest.php), которые фиксируют обратное — литерал остаётся в команде. Вне скоупа задачи и не введено этим диффом, но дифф касается ровно этого файла и правит контрактную документацию — стоит записать техдолгом (fail-fast для `@system-prompt`/`@append-system-prompt` в codex-раннере, как A-CR-1 у pi), иначе правило в `roles.md` остаётся ложным для одного из двух PHP-потребителей.
- **O-4. Предсуществующее: строка «invocation» не знает слота** — [`PromptFormatterService.php:148` (ChainExecution)](../../../../src/Module/ChainExecution/Infrastructure/Service/Chain/PromptFormatterService.php) и [`PromptFormatterService.php:183` (DynamicLoop)](../../../../src/Module/DynamicLoop/Infrastructure/Service/PromptFormatterService.php) добавляют файл промпта последним элементом, не проверяя слот. Для профиля codex/pi со слотом «invocation» в round-файлах и логах покажет литерал `@user-prompt` **и** позиционный файл, т.е. разойдётся с фактическим argv. На исполнение не влияет (argv собирает раннер), но диагностическая строка вводит в заблуждение. Территория A-T-2/A-T-5 Локи.
- **O-5. Нит для документации:** «правила контракта» не упоминают, что `@user-prompt` следует ставить **последним** элементом профиля: `runnerArgs` дописываются после профиля ([`:132-135`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php)), и для `codex exec` позиционный промпт, за которым идут ещё аргументы, будет прочитан как продолжение промпта. Пример в [`roles.md:244`](../../../../docs/guide/roles.md) слот последним и ставит — достаточно одной фразы в правилах, чтобы это не осталось случайностью примера.

---

## 7. Пункты финализации (до запроса апрува)

- **B-1. Файл задачи не обновлён:** статус `in_progress`, все чекбоксы §5 DoD не отмечены, файл не перенесён в `todo/done/` (дифф задачу не трогает). По `AGENTS.md` это обязательный шаг «после зелёного CI и до запроса апрува».
- **B-2. `.make-check.json` не соответствует финальному дереву:** маркер фиксирует `3f075473` (коммит старта задачи, `utc: 2026-12-02 15:10:00`), а правки не закоммичены; после финализации `make check` нужно прогнать заново и закоммитить маркер последним коммитом PR (правило из `Makefile`, цель `check`).
- **B-3. Повторный `make check` после финализации** — в том числе `md-links`: при текущем состоянии CR-1 даст красный на шаге переноса задачи в `todo/done/`.

---

## 8. Что проверено и чего не проверял

Проверено: сопоставление диффа с MoSCoW/DoD/A-CR-3; поведение слота в обеих формах, fail-fast на дубль, совместимость без слота, инъекция литерала в текст роли (сценарии A/B), отсутствие пересканирования подставленного промпта; паритет с `watch-subagent.sh` (чтение реализации счёта вхождений и подстановки, [`:527-543`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh), [`:619-636`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh)); connectivity-резолвер (`usesCodexSemantics`, обе ветки — [`:66-88, 111-116`](../../../../src/Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php)); полный набор проверок `make check`-уровня, кроме `coding-standard-verify|di-check` и `validate-roles|validate-language` (в диффе нет внешних пакетных документов, ролей и PHAR-упаковки).

Не проверял и не мог проверить статически: фактическое поведение реального `codex exec` при `--prompt=<многострочный промпт>` (внешний CLI в тестах не запускается — это соответствует конвенции «без реальных внешних сервисов»); поведение при нестандартных YAML-профилях хоста (в `config/chains.yaml` боевых codex-профилей нет — только комментарии-примеры).

Источники внешние не использовались; внутренние — ссылки в тексте отчёта.

---

## 9. Верификационное ревью (2026-12-02, 23:18)

**Объект:** рабочее дерево ветки `task/codex-user-prompt-slot` после доработки — 9 изменённых файлов + 2 новых отчёта (`git diff`/`git status`, база `3f075473`). Правки не закоммичены.
**Скоуп:** **только** устранение CR-1, CR-2, CR-3 из §5. Полное ре-ревью не выполняется; наблюдения O-1…O-5 и пункты финализации B-1…B-3 остаются в силе (актуальные остатки — §9.3).
**Метод:** статическое сопоставление правок с формулировками замечаний; прогоны затронутых и полного набора проверок; две **мутационные пробы** невакуумности теста-фиксатора (правка раннера/навыка в памяти процесса с восстановлением по контрольной сумме); симуляция обязательного переноса задачи в `todo/done/` для проверки `md-links`.

### 9.1. Результат по замечаниям

| Замечание | Результат | Доказательство |
| :--- | :--- | :--- |
| **CR-1** 🔴 архивный отчёт Локи: ссылка на переходный путь | ✅ **устранено** | [`:128`](../../../../docs/agents/reports/system-architect-loki/2026-12-01_01-26_unified-profile-command-contract-arch-review.md) и [`:193`](../../../../docs/agents/reports/system-architect-loki/2026-12-01_01-26_unified-profile-command-contract-arch-review.md): конструкция `[]()` убрана, задача названа по ID; историческая формулировка «файл фактически в `todo/backlog/…`» возвращена. Проверки — §9.2.1 |
| **CR-2** 🟡 завышенный claim эквивалентности | ✅ **устранено** | [roles.md:11-16](../../../../docs/guide/roles.md) и [CHANGELOG.md:20](../../../../CHANGELOG.md) сужены до «argv совпадает по всем элементам, кроме элемента с финальным промптом»; поиск `идентичен\|одинаковые значения\|одинаковое значение` по `CHANGELOG.md`/`roles.md` — пусто. Проверки — §9.2.2 |
| **CR-3** 🟡 тест-фиксатор расхождения append-слота + запись в §9 задачи | ✅ **устранено** | Фиксатор [`codexAppendSystemPromptSlotDivergenceIsFixedByBothConsumers`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php) (PHP — TOML-содержимое `# Contract role`, навык — путь к файлу роли); запись решения в §9 файла задачи (причина, ветка DoD, имя фиксатора, расширенный скоуп A-T-2 с acceptance-тестами). Невакуумность доказана пробами — §9.2.3 |

### 9.2. Что именно проверено

#### 9.2.1. CR-1

- `git diff` архивного отчёта — ровно две точечные правки (строки 128 и 193), обе снимают относительную ссылку; живых markdown-ссылок на `todo/` в отчёте не осталось: `grep -E '\]\([^)]*todo/'` по архивному отчёту и по двум новым отчётам (`2026-12-02_22-48` Локи, `2026-12-02_22-25` Пуаро) — **пусто**.
- Внутренняя непротиворечивость восстановлена: строка A-CR-5 (сейчас «оба комментария … указывают `todo/backlog/…`») и утверждение «файл фактически в `todo/backlog/…`» снова говорят об одном и том же состоянии на дату ревью.
- **Симуляция финализации** (главный критерий замечания): файл `TASK-techdebt-codex-user-prompt-slot.todo.md` перемещён в `todo/done/`, прогнан `validate-md-links` → `Validating internal links in 449 markdown files · ✓ All internal links valid`; файл возвращён в `todo/`, контрольная сумма до/после совпала (`010e93fb…`). Дополнительно подтверждено, что `todo/done/` входит в исключения [`.md-links.php`](../../../../.md-links.php), поэтому собственные относительные ссылки файла задачи после переезда не проверяются (в файле задач markdown-ссылок нет вовсе).
- В текущем дереве `validate-md-links` — `450 markdown files · ✓ All internal links valid`.

#### 9.2.2. CR-2

- [roles.md:11-16](../../../../docs/guide/roles.md): claim заменён на формулировку из замечания почти дословно — «Слоты `@system-prompt` и `@user-prompt` резолвятся всеми потребителями контракта; argv совпадает по всем элементам, кроме элемента с финальным пользовательским промптом — его состав остаётся ответственностью потребителя (… закреплено интеграционным тестом `ProfileContractEquivalenceTest`)», и сразу за ним — runner-специфичное значение `@append-system-prompt`.
- [CHANGELOG.md:20](../../../../CHANGELOG.md): «argv обоих потребителей идентичен» заменено на «argv совпадает по всем элементам, кроме элемента с финальным пользовательским промптом (его состав — ответственность потребителя)»; совпадает с соседней записью `:22`-класса, где эта оговорка уже была.
- Остаточная нитка (не блокирует, вне формулировки замечания): claim в [roles.md:11-12](../../../../docs/guide/roles.md) не оговаривает, что для профиля **со** слотом `@append-system-prompt` расходятся два элемента, а не один; смысл восстанавливается следующей фразой абзаца (примеры и таблица ниже), но точнее было бы «…кроме элемента с финальным промптом; для профилей со слотом `@append-system-prompt` — также элемента этого слота». Pre-existing строка [roles.md:38](../../../../docs/guide/roles.md) («семантика всех потребителей одинаковая») диффом не менялась и относится к правилу подстановки всех вхождений в элементе — за пределами CR-2.

#### 9.2.3. CR-3

- Тест-фиксатор существует, имя в §9 задачи совпадает с фактическим: `codexAppendSystemPromptSlotDivergenceIsFixedByBothConsumers` ([:396-441](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php)). Профиль `$codexProfileWithAppendSystemPromptSlot` (`-c developer_instructions="@append-system-prompt"`); ожидания сторон разные и заданы литералами: PHP — `developer_instructions="# Contract role"` (TOML-содержимое файла роли), навык — `developer_instructions="<путь к файлу роли>"`; прочие элементы argv сравниваются на равенство, промпт профиля без `@user-prompt` проверяется по stdin.
- **Проба 1 (дрейф PHP).** `resolveEscapedAppendValue()` временно возвращал `/tmp/mutated-role-path.md` вместо экранированного содержимого → тест **упал**: `Failed asserting that two strings are identical: 'developer_instructions="# Contract role"' vs 'developer_instructions="/tmp/mutated-role-path.md"'` ([:426](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php)). Файл восстановлен, sha256 до/после совпал (`980bf309…`).
- **Проба 2 (дрейф навыка).** [watch-subagent.sh:635](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) временно подставлял `$(cat "$ROLE_FILE")` вместо `$ROLE_FILE` → тест **упал**: ожидался путь, получено содержимое ([:430](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php)). Файл восстановлен, sha256 до/после совпал (`c07efb45…`).
- Вывод: фиксатор **не вакуумный** — тихий дрейф любой из сторон краснит тест, как и требовалось. TOML-экранирование этим кейсом не проверяется (роль — `# Contract role`), но покрыто отдельным unit-тестом `buildCommandEscapesTomlInAppendContent`; для фиксатора расхождения этого достаточно.
- Запись в §9 файла задачи: причина (`developer_instructions` принимает только текст + Won't Have запрещает правку навыка/connectivity-резолвера), ветка DoD «семантика явно разделена», имя фиксатора, расширение скоупа A-T-2 (per-runner value-стратегия + правило места скана) с acceptance-тестами — соответствует [функциональному ревью](../../../../docs/guide/review-functional.md) («запись в файле задачи с причиной и утверждением тимлида»). Цитата A-CR-8 RV-A Локи корректна.

### 9.3. Фактические прогоны (текущее дерево)

| Команда | Результат | Сжатый вывод |
| :--- | :--- | :--- |
| `vendor/bin/phpunit` | ✅ | `OK, but some tests were skipped! Tests: 1880, Assertions: 5927, Skipped: 2` |
| `vendor/bin/phpunit tests/Integration/.../ProfileContractEquivalenceTest.php` | ✅ | `OK (9 tests, 134 assertions)` |
| `vendor/bin/phpunit tests/Unit/.../Codex/CodexAgentRunnerTest.php` | ✅ | `OK (33 tests, 76 assertions)` |
| `vendor/bin/psalm --no-cache --no-progress` | ✅ | `No errors found!` (173 info) |
| `vendor/bin/phpcs --standard=phpcs.xml.dist src/` | ✅ | без замечаний |
| `vendor/bin/phpmd analyze src --ruleset=phpmd.xml` | ✅ | нарушений нет |
| `vendor/bin/deptrac analyse --config-file=depfile.yaml` | ✅ | `Violations 0`, `Errors 0` |
| `php vendor/prikotov/coding-standard/bin/validate-md-links` | ✅ | `450 files · All internal links valid` |
| То же после симуляции переноса задачи в `todo/done/` | ✅ | `449 files · All internal links valid` |
| `php vendor/bin/todo-md validate todo --exclude=backlog,cancelled,done` | ✅ | `13 file(s): 0 error(s), 64 warning(s)`; файл задачи `✓` |

Дерево изменилось после полного ревью: O-1 закрыт однопроходной сборкой `replaceScannedSlots()` (слоты больше не подставляются `str_replace` по элементу) и закреплён тестом `buildCommandPreservesUserPromptLiteralInRoleContentWhenSlotsShareElement`; содержимое этой правки вне заявленного скоупа верификации (полное ре-ревью — отдельный проход RV-A Локи), но наборы тестов и статика зелёные.

### 9.4. Остатки и пункты до апрува (верификацию CR не блокируют)

- **B-4 (новое, мелкое).** Should-Have §3 файла задачи не приведён в соответствие с решением §9: §3 по-прежнему требует «одинаковое значение слота» и кейс эквивалентности, а §9 фиксирует разделение семантики. Отклонение оформлено (§9), но внутреннее противоречие в одном файле остаётся — привести §3 к решению до переноса задачи в `todo/done/`.
- **B-1 (актуально).** Задача: `status: in_progress`, чекбоксы §5 не отмечены, файл не перенесён в `todo/done/`.
- **B-2 (актуально, обновлено).** Маркер [`.make-check.json`](../../../../.make-check.json) — `3f075473`, `2026-12-02 16:11:45 UTC` (локально 23:11:45), а `CodexAgentRunnerService.php` изменён в 23:14:52, т.е. **после** последнего прогона: маркер не соответствует дереву. `make check` — заново, маркер — последним коммитом PR.
- **Допущение.** Формулировка «подтверждено тимлидом» в §9 задачи не проверяема артефактами репозитория — требует фактического подтверждения тимлида при апруве (для §9 это и есть условие легальности отступления).

### 9.5. Вердикт верификационного ревью

**Approve.** CR-1, CR-2, CR-3 **устранены** в полном объёме и с доказательствами (§9.2): блокирующее замечание снято — относительной ссылки на переходный путь больше нет, `md-links` остаётся зелёным даже после обязательного переноса задачи в `todo/done/` (проверено симуляцией); утверждения об эквивалентности сужены до фактических; тест-фиксатор расхождения существует, проверен мутационно и защищает обе стороны контракта; решение по A-CR-3 оформлено записью в файле задачи.

Остаток для доработки — только пункты финализации B-1, B-2, B-4 (§9.4) и подтверждение тимлида; новых замечаний по коду, безопасности и тестам верификация не выявила. Код ревьювером не правился: обе пробы выполнены с восстановлением файлов по контрольной сумме, дерево после проверок совпадает с исходным.