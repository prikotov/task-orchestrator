# Ревью: доменный компонент слот-контракта командных профилей

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend)
**Дата:** 2026-12-03
**Объект:** ветка `task/slot-contract-component`: рабочий дифф на базе `ca38bcda` — 10 изменённых файлов (`git diff` — 1233 строки, −586/+285 по `git diff --stat`) и 6 новых файлов (1005 строк); компонент `src/Module/ChainDefinition/Domain/` (`CommandProfileVo`, `CommandProfileSlotEnum`, `AppendPromptSlotValueVo`, `InvalidCommandProfileException`), пять потребителей, `docs/guide/roles.md`, `CHANGELOG.md`, `.make-check.json`
**Задача:** TASK-techdebt-slot-contract-component

---

## 0. Оценка запроса (рефлексия)

- 🧩 **сложность запроса: 9 из 10** — миграция контракта с пятью потребителями в четырёх модулях, кросс-модульные ограничения Deptrac, поведенческая миграция места скана у pi, требования к эквивалентности с bash-копией навыка.
- 🗂️ **уровень контекста: 7 из 10** — есть постановка с MoSCoW, DoD, планом и зависимостью; не хватает зафиксированного «до»-снимка семантики пяти копий (пришлось восстанавливать по `git show HEAD:`), а дифф не закоммичен, поэтому список изменений брался из `git status` рабочего дерева.
- 🛡️ **риск ошибки: 6 из 10** — ключевые утверждения проверены исполнением (полный прогон тестов, статический анализ, Deptrac, grep-контроль литералов), а не только чтением диффа; остаточный риск — оценка «сохранения поведения» в патологичных профилях, для которых тестов не существует.

**Допущения:**
1. Объект ревью — рабочее дерево ветки (изменения не закоммичены: единственный коммит ветки — `ca38bcda` с постановкой задачи).
2. «Сохранение поведения» оценивалось по существующим тестам потребителей: осознанно изменённая семантика у pi (место скана) принята как согласованная постановкой (§7 «Риски», DoD).

---

## 1. Вердикт

**Change Request.** Одно блокирующее замечание — **CR-1** (нарушение пункта DoD «документация не противоречит компоненту»: в `roles.md` одновременно утверждается «литерал слота никогда не уходит в CLI» и «codex-раннер оставляет литерал»). Три замечания — **CR-2…CR-4** — по коду и документации, закрываются дёшево; каждое либо исправляется, либо оформляется допустимым способом ([функциональное ревью](../../../../docs/guide/review-functional.md): техдолг-задача / запись в файле задачи с утверждением тимлида).

Миграция по существу выполнена корректно: компонент — единственный дом имён слотов и правил подстановки, все пять PHP-реализаций переведены, дубли удалены, поведение потребителей сохранено, тесты осмысленные и непустые. После закрытия CR-1…CR-4 повторное полное ревью не требуется — достаточно верификационного прохода по диффу правок.

---

## 2. Выполненные проверки

| Проверка | Команда | Результат |
|---|---|---|
| Модульные + интеграционные тесты | `vendor/bin/phpunit` | ✅ `OK, but some tests were skipped` — 1922 теста, 5989 утверждений, 2 пропуска (предсуществующие, вне затронутых участков) |
| Тесты нового компонента | `vendor/bin/phpunit tests/Unit/Module/ChainDefinition/` | ✅ 97 тестов, 261 утверждение |
| Psalm | `vendor/bin/psalm` | ✅ `No errors found` |
| PHPStan | `make phpstan` | ✅ `No errors` |
| PHPMD | `make phpmd` | ✅ `No violations` |
| PHPCS | `make phpcs` | ✅ `PHPCS: OK` (417 файлов `src/`) |
| Deptrac (`CrossModuleDomainRule`) | `make deptrac` | ✅ 0 нарушений, 0 пропущенных, 1803 разрешённых |
| Внутренние ссылки | `make md-links` | ✅ `All internal links valid` (450 файлов) |
| Структура ролей | `make validate-roles` | ✅ `All checks passed` |
| Валидация задач | `make validate-todo` | ✅ `todo/TASK-techdebt-slot-contract-component.todo.md` — без ошибок (13 файлов, 0 ошибок) |
| Валидация англицизмов | `make validate-language` | ⚠️ предупреждения режима warning по релизным планам — к диффу не относятся |

Секретов в коде, тестах, логах и тексте диффа нет: новых значений окружения, токенов, PEM-блоков не добавлено; в тестах используются только временные файлы в `sys_get_temp_dir()`.

---

## 3. Трассировка постановки

### 🔴 Must Have

| Требование | Статус | Доказательство |
|---|---|---|
| Компонент в `ChainDefinition/Domain` формой VO/Enum: имена трёх слотов, substring-скан, несколько слотов в элементе, место скана по авторскому профилю без пересканирования, fail-fast на повтор `@user-prompt` по вхождениям, fail-fast на слот без значения, приоритет над `@файл`, точная операция fallback-команды | ✅ | [`CommandProfileSlotEnum`](../../../../src/Module/ChainDefinition/Domain/Enum/CommandProfileSlotEnum.php), [`CommandProfileVo`](../../../../src/Module/ChainDefinition/Domain/ValueObject/CommandProfileVo.php): `containsSlot()`:80, `countSlotOccurrences()`:95, `assertSlotOccursAtMostOnce()`:115, `elementContainsAnySlot()`:138, `assertSlotsResolvable()`:159, `resolveSlots()`:192, `resolveSlotsOrFiles()`:225, `resolveSlotExactly()`:252. Однопроходная подстановка `replaceScannedSlots()`:281 сканирует **исходную** строку и продолжает скан за вхождением — подстановки физически не пересканируются |
| Пять PHP-реализаций переведены, дублей нет; вызывающие берут маркер из enum | ✅ | pi: [`PiAgentRunnerService`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php):74–101; codex: [`CodexAgentRunnerService`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php):122–133; connectivity: [`ProductionLikeConnectivityCommandResolverService`](../../../../src/Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php):51–91; [`ChainExecution/PromptFormatterService`](../../../../src/Module/ChainExecution/Infrastructure/Service/Chain/PromptFormatterService.php):97, [`DynamicLoop/PromptFormatterService`](../../../../src/Module/DynamicLoop/Infrastructure/Service/PromptFormatterService.php):132; маркер из enum — [`ResolveChainRunnerService`](../../../../src/Module/ChainExecution/Infrastructure/Service/Agent/ResolveChainRunnerService.php):55–61. Удалены: 3 константы слотов × 2 раннера, `NAMED_PROMPT_SLOTS`, `resolvePromptMarkers()`, `resolveUserPromptSlot()`, `containsNamedSlot()`, `resolveSlotsByAuthorScan()`, `countUserPromptSlotOccurrences()`, `replaceScannedSlots()` (codex), `containsMarker()`, `countMarkerOccurrences()`, `replaceMarkers()`, `escapeTomlString()` × 2 |
| Стратегии значения `@append-system-prompt` + единое TOML-экранирование | ✅ | [`AppendPromptSlotValueVo`](../../../../src/Module/ChainDefinition/Domain/ValueObject/AppendPromptSlotValueVo.php): `createFilePath()`:31, `createTomlEscapedContent()`:44. Живая реализация экранирования ровно одна (`grep createTomlEscapedContent src/` — только компонент + два вызова потребителей) |
| Единое правило места скана для всех PHP-потребителей; `roles.md` без runner-исключений | ✅ | pi переведён с «собранной команды» на авторский профиль ([`PiAgentRunnerService.php:92-101`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php)); [`roles.md:59-72`](../../../../docs/guide/roles.md) — правило изложено едино, прежняя оговорка про runner-специфичность места скана удалена (см. дифф `roles.md`) |
| Acceptance-тесты зелёные без изменения смысла | ✅ | `CodexAgentRunnerTest.php:327`, `:363`, `ProfileContractEquivalenceTest.php:397` — в дифф не входят (в тестах изменён только `PiAgentRunnerTest.php`, и только добавлением), прогон зелёный |
| Bash-копия остаётся, закреплена шпильками; в PHP-части скрипта дублей нет | ✅ | [`watch-subagent.sh`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) не изменён (в диффе отсутствует); `ProfileContractEquivalenceTest`, `WatchSubagentScriptTest` зелёные; все вхождения литералов слотов в скрипте — bash-контекст (строки 8–14, 91, 219, 444–445, 517, 527–539, 617–636, 1216–1227), PHP-heredoc слотов не касается |
| Поведение потребителей сохранено; осознанное изменение — только место скана у pi | ✅ (с оговоркой CR-1/CR-2) | `PiAgentRunnerTest`, `CodexAgentRunnerTest`, `ProductionLikeConnectivityCommandResolverServiceTest`, `PromptFormatterServiceTest` (оба), `ValidateConnectivityCommandTest` — зелёные, не изменялись (кроме аддитивных pi-тестов). Семантика pi в патологичных профилях (`@file`/литерал слота в `runnerArgs`, литерал слота в содержимом `@file`) меняется согласно §7 постановки |
| Новый код Domain покрыт модульными тестами (≥80% затронутых участков) | ✅ | [`CommandProfileVoTest`](../../../../tests/Unit/Module/ChainDefinition/Domain/ValueObject/CommandProfileVoTest.php) — 33 теста, все публичные методы и все ветви; [`AppendPromptSlotValueVoTest`](../../../../tests/Unit/Module/ChainDefinition/Domain/ValueObject/AppendPromptSlotValueVoTest.php) — 8 тестов, все пять замен + отсутствие тримминга + композитный кейс |
| PHPDoc/документация без противоречий; `CHANGELOG.md` дополнен | ❌ / ⚠️ | `CHANGELOG.md` — Added + Changed записи есть, формулировки точны. Документация: **CR-1** (внутреннее противоречие в `roles.md`), **CR-4** (устаревшее описание контракта в `RoleConfigVo`) |

### 🟡 Should Have

| Требование | Статус | Комментарий |
|---|---|---|
| Описания правил в PHPDoc потребителей сокращены до ссылки на компонент | ⚠️ | pi/codex/connectivity — да, дублирующие абзацы заменены ссылками (`{@see CommandProfileVo}`). Осталось дублирующее (и неточное) описание в профильном VO того же модуля — **CR-4** |

### ⚫ Won't Have — не нарушено

Контракт слотов и value-семантика append-слота не изменены (path для pi/навыка, TOML-содержимое для codex — сохранено и закреплено тестом-фиксатором); смежные дубли (сообщение «нет профиля» ×6, парсинг опций, `basename`, парсинг сложности) не тронуты; `watch-subagent.sh` на PHP не переписан; формат `session.json`, PHAR, `config/chains.yaml` не тронуты; новых composer-зависимостей нет.

**Проверка отсутствия дублей имён слотов (grep-контроль):** в `src/` и `apps/` (`*.php`) литералы `@system-prompt` / `@append-system-prompt` / `@user-prompt` встречаются **только** в компоненте (`CommandProfileSlotEnum:23,26,29`) и в PHPDoc-комментариях (докблоки `CommandProfileVo`, `AppendPromptSlotValueVo`, `InvalidCommandProfileException`, `RoleConfigVo`, потребителей). Исполняемых литералов вне компонента нет — DoD выполнен.

---

## 4. Замечания (Change Request)

### CR-1 🔴 Блокирующее. `docs/guide/roles.md` — прямое самопротиворечие по fail-fast

**Файл/строки:** [`docs/guide/roles.md:45-51`](../../../../docs/guide/roles.md) против [`docs/guide/roles.md:64-72`](../../../../docs/guide/roles.md).

Строка 48 (правило без изменений) утверждает абсолютно:

> `Литерал слота никогда не уходит в CLI.`

Строки 68–69 (добавлены этим диффом) утверждают обратное для codex:

> `... и на слот без резолвнутого значения (строгая семантика pi-раннера; codex-раннер оставляет литерал — предсуществующее поведение, кандидат в техдолг)`

Плюс тематическое смешение: оговорка о value/поведении codex попала в пункт про **место скана**, а не в пункт про **fail-fast**.

**Почему блокирует:** пункт DoD «PHPDoc и документация не противоречат компоненту: семантика слотов и правило места скана описаны едино». Два взаимоисключающих утверждения в одном списке правил — это не «едино»: читатель (разработчик, меняющий контракт) не может определить фактическое поведение, а именно он — целевая аудитория задачи.

**Что сделать:** перенести оговорку в пункт fail-fast (строки 45–51) и убрать из пункта про место скана. Формулировка, согласованная с кодом: «PHP: pi-раннер и connectivity-резолвер — fail-fast (`InvalidCommandProfileException extends InvalidArgumentException`); codex-раннер оставляет литерал (мягкая семантика, предсуществующее поведение) — см. `CommandProfileVo::resolveSlots()` / `assertSlotsResolvable()`. В `watch-subagent.sh` значения есть всегда». Абсолютное «литерал никогда не уходит в CLI» либо удалить, либо ограничить pi-раннером.

### CR-2 🟡 Расхождение codex (мягкая семантика) не оформлено допустимым способом

**Файлы/строки:** [`CodexAgentRunnerService.php:48-51`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php) (докблок класса: «кандидат в техдолг A-T-2»), [`CodexAgentRunnerService.php:125-127`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php) (inline-комментарий), [`docs/guide/roles.md:68-69`](../../../../docs/guide/roles.md) («кандидат в техдолг»).

Само поведение претензий не вызывает: постановка прямо требует «поведение потребителей сохранено», тесты `CodexAgentRunnerTest.php:518`, `:570` фиксируют сохранение литерала — то есть мягкая семантика обязательна. Претензия к **оформлению расхождения** «правило ролей говорит fail-fast — codex не делает fail-fast»:

1. Ссылка «кандидат в техдолг **A-T-2**» ложная: A-T-2 — это реестровая запись именно этой, закрываемой задачи (см. `docs/agents/team-retro/2026-12-02_19-09-profile-contract-brainstorm-prompt-series.md:82`), а не будущая задача. После мержа ссылка будет указывать в закрытую задачу.
2. Задачи техдолга в `todo/` на strict-fail-fast в codex нет (`grep -rn "@user-prompt" ...` по `todo/` — только эта и завершённые); тега `@techdebt`/`@todo` с идентификатором рядом с кодом нет.
3. В файле задачи (`todo/TASK-techdebt-slot-contract-component.todo.md`, §9 «Комментарии») расхождение не записано.

**Что сделать (любое допустимое оформление):**
- либо завести задачу техдолга (например, «strict fail-fast для `@system-prompt`/`@append-system-prompt` в `CodexAgentRunnerService`, паритет с pi») и заменить «кандидат в техдолг A-T-2» на её идентификатор + добавить `@techdebt TASK-…` в докблок codex-раннера;
- либо записать в §9 файла задачи осознанное отступление с причиной (сохранение поведения по DoD) и утверждением тимлида и сослаться на эту запись из PHPDoc/`roles.md` вместо «кандидата».

Замечание предсуществующее по существу, но дифф правит ровно эти формулировки (и в `roles.md`, и в докблоке codex-раннера) — значит, закрыть его дешевле всего здесь. Ранее тот же пункт поднимался как O-3 в `docs/agents/reports/code-reviewer-backend/2026-12-02_22-25_codex-user-prompt-slot-review.md:142`.

### CR-3 🟡 Connectivity-резолвер дублирует правило «не более одного `@user-prompt`»

**Файл/строки:** [`ProductionLikeConnectivityCommandResolverService.php:55-64`](../../../../src/Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php).

```php
$userPromptOccurrences = $profile->countSlotOccurrences(CommandProfileSlotEnum::userPrompt);
if ($userPromptOccurrences > 1) {
    throw new RuntimeException(...);
}
```

Подсчёт вхождений действительно делегирован компоненту, но **решение** («больше одного — ошибка») и его оформление продублированы рядом с `CommandProfileVo::assertSlotOccursAtMostOnce()`:159-172. Must Have требует: «не содержат собственных копий правил (имена слотов, алгоритмы подстановки, **проверки дублей**)». Сейчас изменение правила в компоненте (например, разрешить два слота) не доедет до валидации профилей — ровно та деградация, от которой задача защищает.

**Что сделать:** вызывать компонент и оборачивать его исключение в `RuntimeException` с контекстом роли (сохраняет текущий тип, текст и `previous`, поэтому существующий тест останется зелёным):

```php
try {
    $profile->assertSlotOccursAtMostOnce(CommandProfileSlotEnum::userPrompt);
} catch (InvalidCommandProfileException $e) {
    throw new RuntimeException(sprintf(
        'Command of role "%s" contains the %s slot %d times: ...',
        $target->getRoleName(),
        CommandProfileSlotEnum::userPrompt->value,
        $profile->countSlotOccurrences(CommandProfileSlotEnum::userPrompt),
    ), previous: $e);
}
```

Если сохранение локальной проверки осознанно (свой текст ошибки с ролью), оформить это записью в §9 файла задачи — иначе Must Have формально не выполнен.

### CR-4 🟡 `RoleConfigVo` по-прежнему дублирует и искажает описание контракта слотов

**Файл/строки:** [`RoleConfigVo.php:21-27`](../../../../src/Module/ChainDefinition/Domain/ValueObject/RoleConfigVo.php).

```
*        Маркеры (слоты) вида @system-prompt / @append-system-prompt / @user-prompt резолвятся
*        при сборке команды (единый контракт профилей, docs/guide/roles.md):
*        первые два — в абсолютные пути к файлам промптов (runner читает файл сам),
```

Два дефекта: (1) это **третья** копия формулировки правил в Domain — при том, что у контракта теперь есть дом `CommandProfileVo`/`CommandProfileSlotEnum`; (2) формулировка **неверна** для codex-раннера — `@append-system-prompt` там подставляется TOML-экранированным содержимым, а не путём (runner файл сам не читает). Именно этот VO описывает `command`/`commandsByComplexity` из YAML, поэтому читатель профиля получает ложное правило.

**Что сделать:** сократить до ссылки на компонент: «Имена слотов и правила подстановки — `CommandProfileSlotEnum` / `CommandProfileVo` (`docs/guide/roles.md`); значение `@append-system-prompt` runner-специфично (`AppendPromptSlotValueVo`).» Это закрывает Should Have «описания правил в PHPDoc сокращены до ссылки на компонент».

---

## 5. Наблюдения (не блокируют)

- **O-1. `elementContainsAnySlot()` не использует состояние VO.** [`CommandProfileVo.php:138`](../../../../src/Module/ChainDefinition/Domain/ValueObject/CommandProfileVo.php) — метод-предикат без обращения к `$this->command`, из-за чего в тестах приходится конструировать VO-пустышку (`new CommandProfileVo(['pi'])` — `CommandProfileVoTest.php:155,167`). Кандидат в `private static`/`hasAnySlot()` без экземпляра, либо в тест через `resolveSlotsOrFiles()` (публичное поведение), чтобы не закреплять в тестах фиктивную конструкцию.
- **O-2. Fluent-guard без потребителя.** `assertSlotOccursAtMostOnce()`:115 и `assertSlotsResolvable()`:159 возвращают `static`, но ни один вызов в `src/` не чейнится (pi/codex вызывают как оператор). Либо сделать `void`, либо оставить осознанно — но тогда это стоит зафиксировать в PHPDoc как часть контракта (сейчас fluent-контракт закреплён только тестом).
- **O-3. Потеря контекста в сообщении fail-fast.** Обобщённое сообщение [`CommandProfileVo::assertSlotsResolvable()`:163-167](../../../../src/Module/ChainDefinition/Domain/ValueObject/CommandProfileVo.php) («...no resolvable value was provided for it») заменило прежние адресные подсказки pi-раннера («`request.systemPrompt` must be a path to an existing file» / «`runnerArgs` must contain `--append-system-prompt <existing file>`»). Текст теперь developer-facing без подсказки, какое поле чинить. Дешёвый вариант: в pi — ловить `InvalidCommandProfileException` и добавлять контекст, либо передавать в VO необязательный источник значения для сообщения.
- **O-4. Именование bool-предикатов.** `containsSlot()`/`elementContainsAnySlot()` — по [конвенции VO](../../../../docs/conventions/core-patterns/value-object.md) для `bool` аксессоров предписаны префиксы `is*`/`has*`. В модуле есть прецедент `FixIterationGroupVo::containsStep()`, поэтому трактую как стилевое расхождение, а не нарушение: либо переименовать в `hasSlot()`/`hasAnySlot()`, либо принять как принятый в модуле стиль.
- **O-5. Domain знает про TOML.** [`AppendPromptSlotValueVo::createTomlEscapedContent()`:44](../../../../src/Module/ChainDefinition/Domain/ValueObject/AppendPromptSlotValueVo.php) — формат внешнего CLI внутри Domain. Это ровно дизайн, утверждённый постановкой (§4, решение 2: «стратегии значения `@append-system-prompt` с единой реализацией TOML-экранирования» в Domain), поэтому замечания не выставляю — фиксирую как осознанное следствие постановки.
- **O-6. Экранирование неполно для TOML basic string.** Перенесено дословно (5 замен: `\`, `"`, LF, TAB, CR), но управляющие символы U+0000–U+0008, U+000B, U+000C, U+000E–U+001F, U+007F в TOML basic string недопустимы и не эскейпятся — экзотический ролевой файл сделает `developer_instructions` невалидным. Предсуществующее, вне скоупа (Won't Have «изменение value-семантики»), кандидат в техдолг вместе с CR-2.
- **O-7. Новые тесты pi не различают старую и новую семантику места скана.** [`PiAgentRunnerTest.php:594`](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Pi/PiAgentRunnerTest.php) и [:628](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Pi/PiAgentRunnerTest.php) осмысленны и непусты (падают при будущем «сканировании собранной команды»), но на старом коде прошли бы тоже — миграцию места скана у pi не закрепляют. Дискриминирующий кейс: `@файл`, содержимое которого содержит литерал `@user-prompt` (старое поведение подставило бы промпт внутрь содержимого файла). Постановка риск фиксирует и теста не требует — слепая зона отмечена, не блокирует.
- **O-8. Тесты компонента пишут на диск** (`tempnam`, `mkdir`, `@unlink`) в `tests/Unit/` — соответствует стилю соседних тестов этого файла (9 таких же `@unlink` уже есть), поэтому претензии не выставляю; помечаю, что по [конвенции тестирования](../../../../docs/conventions/testing/index.md) модульные тесты предполагаются без файловой системы.

---

## 6. Что проверено отдельно (замечаний нет)

- **Корректность однопроходной подстановки.** `replaceScannedSlots()` ищет ближайшее вхождение среди слотов с непустым значением, заменяет его ровно один раз и продолжает скан за вхождением по **исходной** строке; подставленные значения в строку скана не возвращаются. Неоднозначности позиции нет: ни один слот не является префиксом другого (`@system-prompt` / `@append-system-prompt` / `@user-prompt`), поэтому сравнение «строго меньше» при равных позициях недостижимо. Слот с `null` корректно сохраняет литерал и не мешает подстановке последующих слотов (проверено тестами `resolveSlotsLeavesLiteralWhenValueIsNull`, `resolveSlotsKeepsCommandWithoutValues`).
- **Несколько слотов в одном элементе, встроенные формы, `@файл`-инъекции, литералы в значениях.** Покрыто `CommandProfileVoTest` (`resolveSlotsSubstitutesSeveralSlotsInSingleElement`, `resolveSlotsSubstitutesAllOccurrencesInSingleElement`, `resolveSlotsSubstitutesEmbeddedForm`, `resolveSlotsDoesNotRescanSubstitutedValues`, `resolveSlotsDoesNotResolveSlotLiteralsInsideSubstitutedPrompt`).
- **Приоритет именованных слотов над `@файл`.** `resolveSlotsOrFiles()` отдаёт внешнему резолву только элементы без слотов; слот-элемент до резолвера не доходит (`resolveSlotsOrFilesDoesNotDelegateEmbeddedSlotElement`), слот с `null` тоже не уходит наружу (`resolveSlotsOrFilesKeepsLiteralForSlotWithoutValue`); pi-обёртка `resolveFileElement()` сохраняет прежнее поведение «файла нет — элемент дословно» и trim содержимого.
- **Точная операция fallback-команды.** `resolveSlotExactly()` воспроизводит прежнюю семантику двух `PromptFormatterService::resolveSlot` один в один: первое точное совпадение заменяется, встроенная форма точным совпадением не считается, при отсутствии маркера дописывается пара «ключ + значение»; `array_values`-нормализация перенесена в конструктор VO. `PromptFormatterServiceTest` (оба) зелёные без изменений.
- **Слои и Deptrac.** Компонент — Domain ChainDefinition, зависит только от собственных Enum/VO/исключения (конвенция VO «никаких зависимостей от других модулей и слоёв» соблюдена). Кросс-модульные потребители импортируют только `Domain\ValueObject\*` и `Domain\Enum\*` — ровно разрешённые `CrossModuleDomainRule` общие типы; `Domain\Exception\*` кросс-модульно не импортируется ни одним потребителем (только тестами), поэтому правило не нарушено. Deptrac: 0 нарушений.
- **Типизация и мёртвый код.** `declare(strict_types=1)`, `final readonly`, `list<string>` в PHPDoc, `@throws` проектным исключением; неиспользуемых импортов и приватных методов после миграции нет (psalm/phpstan/phpmd/phpcs зелёные).
- **Смешение целей в диффе.** Все изменения относятся к слот-контракту, документации и тестам задачи. Единственный сопутствующий файл — [`.make-check.json`](../../.make-check.json) (артефакт `make check`, фиксирует `ca38bcda` — HEAD без этих изменений); это штатная практика репозитория (файл обновляется в каждом PR), к перезаписи после коммита.
- **Секреты.** В диффе, тестах и PHPDoc нет значений секретов, токенов, ключей; временные файлы только в системном temp.

---

## 7. Процессные шаги до апрува (не код)

1. Изменения не закоммичены, PR отсутствует: единственный коммит ветки — `ca38bcda` (создание задачи). Ревью проведено по рабочему дереву.
2. Файл задачи `todo/TASK-techdebt-slot-contract-component.todo.md`: `status: in_progress`, все чекбоксы §3/§4/§5 пусты, `reviewer`/`approver` не заполнены, записей «История изменений» об исполнении нет. По AGENTS.md перед запросом апрува: чекбоксы DoD, `status: done`, перенос в `todo/done/`, обновление ссылок, затем PR.
3. CR-2 требует записи в §9 файла задачи (если выбран вариант «осознанное отступление») — удобно сделать одновременно с п.2.

---

## 8. Источники

- [`docs/guide/review-functional.md`](../../../../docs/guide/review-functional.md) — правила трека функционального ревью, оформление отклонений.
- [`docs/conventions/core-patterns/value-object.md`](../../../../docs/conventions/core-patterns/value-object.md) — VO: `final readonly`, фабрики `create*()`, аксессоры `get*/is*/has*`, исключения Domain.
- [`docs/conventions/core-patterns/exception.md`](../../../../docs/conventions/core-patterns/exception.md) — проектное исключение поверх SPL + интерфейс категории (`InvalidCommandProfileException` соответствует прецеденту `InvalidFixIterationsException`).
- [`docs/conventions/testing/index.md`](../../../../docs/conventions/testing/index.md) — уровни тестов и изоляция.
- [`docs/conventions/modules/index.md`](../../../../docs/conventions/modules/index.md), `vendor/prikotov/coding-standard/src/Deptrac/CrossModuleDomainRule.php` — кросс-модульные ограничения (`ValueObject\*`, `Enum\*` — общие типы).
- Предшествующие отчёты: `docs/agents/reports/code-reviewer-backend/2026-12-02_22-25_codex-user-prompt-slot-review.md` (O-3 — тот же пункт), `docs/agents/reports/system-architect-loki/2026-12-01_22-42_unified-profile-contract-re-review.md` (A-T-2, A-O-1).