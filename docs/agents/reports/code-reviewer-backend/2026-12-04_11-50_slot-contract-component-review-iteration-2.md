# Повторное функциональное ревью: доменный компонент слот-контракта (итерация 2)

**Роль:** Ревьювер Бэка Пуаро
**Дата:** 2026-12-04
**Объект:** ветка `task/slot-contract-component` — 22 изменённых файла (`git diff`: 477+/727−) и 25 новых файлов (2521 строка); компонент перенесён в `src/Module/AgentRunner/Domain/`, внешние потребители переведены на `ResolveSlotsQuery`
**Задача:** TASK-techdebt-slot-contract-component
**Предыдущее ревью (отклонённая итерация):** [`2026-12-03_11-02_slot-contract-component-review.md`](2026-12-03_11-02_slot-contract-component-review.md)
**Вердикт:** 🔴 **Change Request** — 6 блокирующих замечаний (база ветки, согласованность документации, перезапись исторических отчётов, незафиксированное изменение поведения). Ядро кода (Domain-компонент, Application API, ACL, раннеры) замечаний по существу не имеет.

---

## 1. Метод и фактически выполненные проверки

Метод — статическое сопоставление diff и постановки, grep-самопроверки декрета владельца, отдельная проверка архитектурных правил скриптом (Deptrac слеп к VO/Enum — не доверял), точечные и полные прогоны тестов.

| Проверка | Команда | Результат |
|---|---|---|
| Полный набор тестов | `vendor/bin/phpunit` | ✅ 1939 тестов, 6043 assertions, 2 skipped (2:08) |
| Новые тесты модулей | `vendor/bin/phpunit tests/Unit/Module/AgentRunner tests/Unit/Module/ChainDefinition tests/Unit/Module/ChainExecution` | ✅ 161 тест, 395 assertions |
| Acceptance A/B + фиксатор | `--filter '(buildCommandIgnoresUserPromptLiteralInjectedViaAppendPromptRoleContent\|buildCommandAppendsUserPromptPositionallyWhenOnlyRoleContentMentionsSlot\|codexAppendSystemPromptSlotDivergenceIsFixedByBothConsumers)'` | ✅ 3 теста, 17 assertions |
| Psalm | `vendor/bin/psalm --no-progress` | ✅ exit 0, «No errors found!» |
| Deptrac | `vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress` | ✅ 0 violations (216 uncovered — pre-existing) |
| PHPCS `src/` | `vendor/bin/phpcs --standard=phpcs.xml.dist -n src/` (изменённые файлы) | ✅ 0 ошибок |
| PHPCS тестов | изменённые/новые тесты | ⚠️ 3 ошибки: 2 pre-existing (`PiAgentRunnerTest.php:16` group use, `PromptFormatterServiceTest.php:10` порядок use), 1 новое — см. **O-5** |
| Декрет владельца (литералы слотов) | `grep -rn "@system-prompt\|@append-system-prompt\|@user-prompt" src/ apps/ --include="*.php"` | ✅ только `src/Module/AgentRunner/**` (9 файлов) |
| Кросс-модульные импорты Domain | собственный скрипт: `use TaskOrchestrator\Common\Module\<X>\<Layer>\…` в `Application/Integration/Infrastructure` | ✅ новых нарушений нет; `AgentRunner\Domain` вне AgentRunner не импортируется; pre-existing `Integration → foreign Domain VO` (ChainExecution/DynamicLoop) — не из этого PR |
| Infrastructure → своё Integration / чужой Application | тот же скрипт | ✅ нет |
| Новые подавления анализаторов | `git diff main -- '*.php' \| grep '^+' \| grep -E '@psalm-suppress\|@SuppressWarnings\|@phpstan-ignore'` | ✅ пусто |
| `watch-subagent.sh`, acceptance/fixture-тесты | `git status` | ✅ файлы не изменены (`CodexAgentRunnerTest`, `ProfileContractEquivalenceTest`, `WatchSubagentScriptTest`, скрипт навыка) |

Внешние источники не использовались — все ссылки локальные (ADR, Конвенции, отчёты).

---

## 2. Соответствие постановке (MoSCoW)

### 🔴 Must Have

| Требование | Статус | Доказательство / замечание |
|---|---|---|
| Компонент в `AgentRunner/Domain`: enum слотов, substring-скан, все вхождения, несколько слотов в элементе, скан по авторскому профилю без пересканирования, guard'ы дубля `@user-prompt` и слота без значения, приоритет над `@файл`, exact-or-append, типизированные маркер/флаг | ✅ | [`CommandProfileVo`](../../../../src/Module/AgentRunner/Domain/ValueObject/CommandProfileVo.php) (406 LOC): `containsSlot()`:93, `countSlotOccurrences()`:266, `assertSlotOccursAtMostOnce()`:234, `elementContainsAnySlot()`:213, `assertSlotsResolvable()`:251, `resolveSlots()`:118, `buildResolvePlan()`:147, `resolveSlotsEnsuringDelivery()`:185, однопроходная `replaceScannedSlots()`:300. Маркер и флаг — [`CommandProfileSlotEnum`](../../../../src/Module/AgentRunner/Domain/Enum/CommandProfileSlotEnum.php) |
| VO чистый, без `callable`/I/O (A-CR-2) | ✅ | `CommandProfileResolvePlanVo`/`CommandProfileResolvePlanItemVo`; файловый I/O — `PiAgentRunnerService::resolveFileElement()` |
| Явные режимы (A-CR-3): `Strict \| SoftPreservingLiterals`, guard не обходится, значения типизированы, низкоуровневые композиции приватны | ✅ | [`SlotResolvePolicyEnum`](../../../../src/Module/AgentRunner/Domain/Enum/SlotResolvePolicyEnum.php); обе политики вызывают guard дубля; тесты `resolveSlotsSoftStillFailsOnDuplicateUserPrompt`, `ensuringDeliveryStillFailsOnDuplicateUserPrompt` |
| Application API — одна `ResolveSlotsQuery` (Query/Handler/DTO, ENSURE_DELIVERY, TOML внутри модуля, трансляция исключений с деталями, маппинг внутри модуля) | ✅ / ⚠️ | [`ResolveSlotsQueryHandler`](../../../../src/Module/AgentRunner/Application/UseCase/Query/CommandProfile/ResolveSlots/ResolveSlotsQueryHandler.php), [`ResolveSlotsFailedException`](../../../../src/Module/AgentRunner/Application/Exception/ResolveSlotsFailedException.php). Формулировка «API строго strict» уже́ фактической семантики — **S-4** |
| Внешние потребители — только «порт своего Domain → Integration ACL → чужой Application»; `$marker`/`$fallbackKey` исчезли | ✅ / ⚠️ | ChainDefinition: [`CommandSlotResolverInterface`](../../../../src/Module/ChainDefinition/Domain/Service/Connectivity/CommandSlotResolverInterface.php) → [`CommandSlotResolverService`](../../../../src/Module/ChainDefinition/Integration/Service/AgentRunner/CommandSlotResolverService.php); ChainExecution: `FormatPromptServiceInterface::deliverSystemPrompt()` → `Integration\Service\Prompt\FormatPromptService`. Формулировка DoD о «флаге» — **S-6** |
| Раннеры pi/codex на компоненте напрямую (pi — strict + план, codex — явная soft), копии удалены | ✅ | [`PiAgentRunnerService`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php):135-158, [`CodexAgentRunnerService`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php):125-141; константы слотов, `replaceScannedSlots`, `countUserPromptSlotOccurrences`, `escapeTomlString` удалены |
| CR-3: в connectivity нет копии guard'а, `RuntimeException` с контекстом роли (текст/тип/`previous`) | ✅ | [`ProductionLikeConnectivityCommandResolverService.php:130-160`](../../../../src/Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php); `countMarkerOccurrences`/`replaceMarkers` удалены; `ProductionLikeConnectivityCommandResolverServiceTest::rejectsDuplicateUserPromptSlotLikeRealConsumers` зелёный |
| CR-1 (roles.md без самопротиворечия), CR-2 (ссылка «A-T-2» удалена, отступление в §9), CR-4 (`RoleConfigVo` PHPDoc) | ✅ | [`roles.md:39-54`](../../../../docs/guide/roles.md); `grep A-T-2 src/ docs/guide` — пусто (осталось только в исторических отчётах/ретро); [`RoleConfigVo.php:18-25`](../../../../src/Module/ChainDefinition/Domain/ValueObject/RoleConfigVo.php) |
| Acceptance-тесты зелёные без изменения смысла + фиксатор | ✅ | Файлы не в diff; прогон 3/3 зелёный |
| bash-копия в `watch-subagent.sh` остаётся, дублей в PHP-heredoc нет | ✅ | Скрипт не изменён; `ProfileContractEquivalenceTest`/`WatchSubagentScriptTest` зелёные |
| Поведение потребителей сохранено; осознанные изменения — только §7 | ⚠️ | Изменение codex-флага fallback-команды не задокументировано — **B-5** |
| Литералы слотов в `src/`/`apps/` — только в AgentRunner; кросс-модульных импортов Domain нет | ✅ | grep выше; исключение — предсуществующие флаги `--system-prompt`/`--append-system-prompt` вне контракта доставки (см. **S-6**) |
| Покрытие нового кода тестами ≥80% | ✅ | 161 тест по трём модулям, все приватные методы компонента покрыты; пробел — duplicate-guard в `buildResolvePlan` (**S-8**) |
| PHPDoc/документация без противоречий, `CHANGELOG` дополнен | ❌ | **B-2**, **B-3**, **B-4**, **S-5**, **S-7**; `CHANGELOG` дополнен ✅ |

### 🟡 Should Have
- Сокращение PHPDoc потребителей до ссылки на компонент — ✅ (раннеры/ACL оставляют только runner-специфику).
- Контрактные тесты «ни один публичный сценарий не пропускает повтор `@user-prompt`; soft недостижим без явной политики» — ⚠️ частично: `resolveSlots` (обе политики) и `resolveSlotsEnsuringDelivery` покрыты, `buildResolvePlan` — нет (**S-8**).

### ⚫ Won't Have
Не нарушено: контракт слотов и value-семантика `@append-system-prompt` не менялись; bash-логика навыка не переписана; `InspectSlotsQuery` не заведён; новых composer-зависимостей нет; `config/chains.yaml` и формат `session.json` не тронуты.

---

## 3. 🔴 Блокирующие замечания

### B-1. Ветка отстала от `main`: PR откатит fix прокси-моста (#547)

**Файлы/строки:** `git merge-base main HEAD` = `15e15d0d`; в `main` есть `5dd27cff` (#547). `git diff main --stat` показывает удаление `src/Module/AgentRunner/Infrastructure/Service/Codex/Resources/bridge-functions.php` (−646), правки `HttpsProxyBridge.php` (удалён `getProcessId()`, `BRIDGE_IDLE_TIMEOUT`), переписанный `bridge.php`, удаление `tests/Integration/.../BridgeScriptForkFailureTest.php`, сокращение `HttpsProxyBridgeIntegrationTest.php` (−748), правки `phpmd.xml` и удаление трёх отчётов по proxy-bridge.

**Почему блокирует:** при создании PR этот diff войдёт в него целиком — слияние откатит уже принятый fix параллельных туннелей и удалит его тесты. Это ровно «смешение целей в диффе»: файлы не менялись в ветке, они устарели относительно базы.

**Запрос:** перебазировать ветку на актуальный `main` (или влить `main`), затем повторить `make check` (маркер `.make-check.json` пишется от HEAD) и приложить к PR `git diff main --stat`, в котором остаются только файлы слот-контракта (`AgentRunner`, `ChainDefinition`, `ChainExecution`, `DynamicLoop`, тесты, `roles.md`, `CHANGELOG.md`, `phpmd.baseline.xml`, файл задачи).

### B-2. `docs/guide/troubleshooting.md` ссылается на удалённый метод

**Файл/строка:** [`docs/guide/troubleshooting.md:267`](../../../../docs/guide/troubleshooting.md) — «Слот `@system-prompt` в fallback-команде автоматически резолвится в путь к `prompt_file` роли через `PromptFormatterInterface::resolveSlot()`».

**Почему блокирует:** метод `resolveSlot()` удалён из `PromptFormatterInterface` этим PR; правило AGENTS.md «Согласованность документации» прямо требует обновлять `docs/guide/troubleshooting.md` при изменении контрактов. Других живых упоминаний удалённого метода нет (`grep resolveSlot src/ tests/ docs/guide` — только новый `resolveSlots`), исторические `docs/releases/*` и отчёты не в счёт.

**Запрос:** заменить на актуальную цепочку — «доставка значения системного промпта в fallback-команду выполняется семантически (`FormatPromptServiceInterface::deliverSystemPrompt()` → Application API модуля AgentRunner, `ResolveSlotsQuery`)» — или дать ссылку на `docs/guide/roles.md`.

### B-3. Битая ссылка на Конвенцию в новом доменном исключении

**Файл/строка:** [`CommandSlotResolutionFailedException.php:25`](../../../../src/Module/ChainDefinition/Domain/Exception/CommandSlotResolutionFailedException.php) — `docs/conventions/core_patterns/exception.md`; каталог называется `docs/conventions/core-patterns/` (дефис).

**Почему блокирует:** файл новый — тиражировать битую ссылку в новом коде нельзя (это единственная новая такая ссылка; остальные — предсуществующие, см. ниже).

**Запрос:** исправить на `docs/conventions/core-patterns/exception.md`.

**Проверка «есть ли ещё такие»:** да, шесть предсуществующих (вне скоупа, кандидаты в мелкую уборку/техдолг):
`src/Module/ChainDefinition/Domain/Exception/ChainConfigExceptionInterface.php:14`, `src/Module/ChainDefinition/Domain/Factory/ChainStepFactory.php:24`, `src/Module/ChainDefinition/Domain/Factory/ChainDefinitionFactory.php:39`, `src/Module/ChainDefinition/Infrastructure/Mapper/Chain/YamlChainStepMapper.php:25`, `src/Module/ChainDefinition/Infrastructure/Mapper/Chain/YamlRetryPolicyMapper.php:16`, `src/Module/GitIdentity/Infrastructure/Component/GitHub/GitHubHttpComponentInterface.php:14`.

### B-4. PHPDoc контракта ENSURE_DELIVERY противоречит коду

**Файлы/строки:**
- [`CommandProfileVo.php:168-171`](../../../../src/Module/AgentRunner/Domain/ValueObject/CommandProfileVo.php) — «слоты без переданного значения проходят сквозь…; слоты, не доставляемые парой (append-промпт, user-промпт), **при отсутствии маркера не дописываются**».
- [`CommandProfileVo.php:394-398`](../../../../src/Module/AgentRunner/Domain/ValueObject/CommandProfileVo.php) — `buildDeliveryPair()` для такого случая **бросает** `InvalidCommandProfileException::slotNotDeliverable()`, а не пропускает.
- [`CommandProfileSlotEnum.php:30-31`](../../../../src/Module/AgentRunner/Domain/Enum/CommandProfileSlotEnum.php) — та же формулировка «без слота ничего не дописывается» и одновременно «Флаг доставки (pi) `--append-system-prompt <путь>`».
- [`CommandProfileVoTest.php:604-619`](../../../../tests/Unit/Module/AgentRunner/Domain/ValueObject/CommandProfileVoTest.php) — тест закрепляет **исключение**, а не пропуск.

**Почему блокирует:** это публичный контракт Application API (`ResolveSlotsQuery`→`resolveSlotsEnsuringDelivery`); потребитель, передавший значение append-/user-слота в профиль без маркера, получит `ResolveSlotsFailedException`, а не «ничего не дописано». Сейчас живые call-site так не делают, но контракт описан неверно — следующий потребитель попадёт в ловушку.

**Запрос:** привести PHPDoc к коду (переданное значение недоставляемого слота без маркера → доменное исключение с именем слота; сквозь проходят только слоты **без переданного значения**) и синхронизировать таблицу `CommandProfileSlotEnum` (убрать «флаг» у append-слота либо явно пометить его как «не используется при доставке парой»). Альтернатива — реализовать пропуск, но тогда менять и тест `ensuringDeliveryRejectsPairDeliveryForNonSystemSlots`.

### B-5. Незафиксированное изменение поведения: флаг доставки системного промпта в fallback-команде

**Файлы/строки:** [`ResolveChainRunnerService.php:58-66`](../../../../src/Module/ChainExecution/Infrastructure/Service/Agent/ResolveChainRunnerService.php) передаёт `$fallbackRunnerName`; [`CommandProfileVo.php:400-404`](../../../../src/Module/AgentRunner/Domain/ValueObject/CommandProfileVo.php) для codex даёт `['-c', 'model_instructions_file="<путь>"']`. На `main` тот же вызов был `resolveSlot(..., '@system-prompt', ..., '--system-prompt')` — жёстко `--system-prompt` для **любого** раннера.

**Почему блокирует (оформление):** DoD задачи требует «осознанные изменения — только перечисленные в §7»; §7 перечисляет место скана у pi, `@файл` в runnerArgs и сужение контрактов форматтеров — этого изменения там нет. Побочно: fallback-профиль с раннером вне `{pi, codex}` теперь падает на `InvalidCommandProfileException::unknownRunner` до попытки запуска (на `main` он упал бы позже на `RunnerNotFoundException` — итог тот же, тип/точка отказа другие).

**Запрос:** добавить запись в §7/§9 задачи: смена флага — следствие runner-контракта (`codex CLI` не знает `--system-prompt`, флаг выбирается в модуле AgentRunner), тест `ResolveChainRunnerServiceTest::fallbackAppendsCodexFlagWhenMarkerAbsent` её закрепляет; неизвестный раннер — fail-fast. Либо вернуть прежний флаг и не передавать имя раннера.

### B-6. Перезаписаны исторические отчёты ревью (и отчёт ревьювера правит ревьюируемая сторона)

**Файлы/строки:**
- [`docs/agents/reports/code-reviewer-backend/2026-12-03_11-02_slot-contract-component-review.md`](2026-12-03_11-02_slot-contract-component-review.md) — изменены строки 56, 164, 179, 180 (ссылки `ChainDefinition/...` → `AgentRunner/...`).
- [`docs/agents/reports/system-architect/2026-12-03_11-05_slot-contract-component-architecture-review.md`](../system-architect/2026-12-03_11-05_slot-contract-component-architecture-review.md) — строки 28, 78, 91, 114, 133, 151 и блок «Файлы и строки».

**Почему блокирует:** после замены путей отчёты утверждают, что методы `resolveSlotsOrFiles()` и `resolveSlotExactly()` живут в `src/Module/AgentRunner/Domain/ValueObject/CommandProfileVo.php` — их там нет (это API отклонённой итерации). Отчёт — исторический артефакт («история и прослеживаемость», skill `agent-report`); правка отчёта ревьювера ревьюируемой стороной подрывает доверие к треку RV-F.

**Запрос:** откатить правки обоих файлов (`git checkout -- <два файла>`); актуальные замечания и статус закрытия — в этом отчёте и в §9/истории задачи. Если обновление путей нужно — отдельной строкой-примечанием «пути обновлены под итерацию 2» без изменения содержания находок.

---

## 4. 🟡 Не блокирующие замечания

### S-1. Устаревшая ссылка на метод отклонённой итерации в новом тесте
[`PiAgentRunnerTest.php:631`](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Pi/PiAgentRunnerTest.php) — «источники по АВТОРСКОЙ команде (`CommandProfileVo::resolveSlotsOrFiles`)». Метода нет; актуальный публичный сценарий — `buildResolvePlan()`. Запрос: поправить комментарий.

### S-2. Учёт в файле задачи: решение «один PR» не зафиксировано в §9
- [`TASK-techdebt-slot-contract-component.todo.md:52`](../../../../todo/TASK-techdebt-slot-contract-component.todo.md) ссылается на «решение владельца, §9», но записи о решении «одна задача — один PR» в §9 нет.
- §9.5 (стр. 167) по-прежнему «предложение, **требует решения владельца**» — противоречит уже принятому решению и текущему In-scope.
- В «Истории изменений» нет строки на коммит `e4d9fc44` (переработка постановки под один PR), хотя `todo/AGENTS.md:151` требует запись на каждое изменение.

Запрос: добавить §9.9 (решение владельца о single-PR + отклонение ориентира ~600 строк) и строку истории; §9.5 пометить «снято решением владельца».

### S-3. Рост `phpmd.baseline.xml` без ссылки на задачу
`phpmd.baseline.xml:19-25` — новая запись `PHPMD\Rule\CleanCode\StaticAccess` для `CommandProfileVo`. **Легитимность подтверждаю:** это вызовы named constructors (`CommandProfileResolvePlanItemVo::createSlotElement`, `AppendPromptSlotValueVo::createTomlEscapedContent`, `InvalidCommandProfileException::duplicateSlot`), публичный конструктор сломал бы инварианты; комментарий в baseline объясняет причину в терминах контракта. Но `docs/conventions/ops/phpmd-suppressions-guidelines.md` («блокирующий контур») требует «не увеличивать baseline без отдельной согласованной задачи», а для `StaticAccess` предпочитает `phpmd.xml` (`StaticAccess exceptions`) с FQCN. Запрос: дописать в комментарий ID задачи (или перенести FQCN в `phpmd.xml`).

### S-4. «Application API строго strict» — формулировка шире реализации
§4.6 и §7 задачи обещают внешним потребителям strict; фактически `resolveSlotsEnsuringDelivery()` оставляет литералом слот, для которого значение **не передано** (это осознанно: fallback-команда идёт дальше в раннер, см. PHPDoc `ResolveSlotsQueryHandler`). Strict соблюдается для всех **переданных** значений (всегда доставляются подстановкой или парой). Код менять не нужно — он единственно работоспособен для fallback; запрос: уточнить §4.6/§7 или добавить §9-запись, чтобы ревью следующей итерации не «поймало» это как отклонение.

### S-5. Регистр case enum в `roles.md`
[`docs/guide/roles.md:53`](../../../../docs/guide/roles.md) — `SlotResolvePolicyEnum::SoftPreservingLiterals`; в коде case — `softPreservingLiterals` (camelCase, как требует конвенция enum). Запрос: исправить регистр.

### S-6. DoD «литералы маркера и флага нигде вне AgentRunner не возникают» буквально не выполнен
Литералы `--system-prompt`/`--append-system-prompt` вне AgentRunner есть, но **не относятся к контракту доставки слота** — это `runnerArgs`/строка invocation: `ChainExecution/Infrastructure/Service/Chain/PromptFormatterService.php:115-116`, `DynamicLoop/Infrastructure/Service/PromptFormatterService.php:150-151`, `DynamicLoop/Integration/Service/ChainExecution/RunDynamicLoopAgentService.php:87,155,214`, `ChainExecution/Domain/Service/Static/ExecuteAgentStepService.php:72`, `ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommandHandler.php:175`. Самопроверка §6 grep'ает только маркеры слотов — то есть DoD сам себе противоречит. Запрос: уточнить формулировку DoD («флаг доставки значения слота»), чтобы grep-гейт и ревью не расходились.

### S-7. `CHANGELOG` смешивает «переведены на компонент» и «удалены как мёртвые»
`CHANGELOG.md` (Added, п. 1): «Пять PHP-копий слот-логики переведены на компонент и удалены: … оба `PromptFormatterService` …». У форматтеров `resolveSlot` не был слот-логикой (generic replace-or-append `$marker/$fallbackKey`): в DynamicLoop метод был мёртвым (подтверждено `git grep resolveSlot main` — вызовов нет), в ChainExecution единственный вызов (`ResolveChainRunnerService`) переведён на семантический `deliverSystemPrompt`, а сами методы сужены/удалены. Запрос: переформулировать без потери смысла (иначе changelog обещает больше, чем сделано).

### S-8. Пробел в контрактных тестах: duplicate-guard в `buildResolvePlan`
Should Have требует «ни один публичный сценарий не пропускает повтор `@user-prompt`». Покрыты `resolveSlots` (strict и soft) и `resolveSlotsEnsuringDelivery`; у `buildResolvePlan()` (стр. 147-150) guard есть, но отдельного теста на дубль нет. Запрос: один тест `buildResolvePlan` с `['pi', '@user-prompt', '--x=@user-prompt']` → `InvalidCommandProfileException`.

---

## 5. Наблюдения (не блокируют)

- **O-1. Пустой round-trip через VO.** `AppendPromptSlotValueVo::createFilePath($x)->getValue()` возвращает тот же `$x`: `PiAgentRunnerService.php:354`, `CommandProfileVo.php:370-371`. Симметрия с TOML-веткой объяснена, но это церемония; проще `'pi' => $appendValue`.
- **O-2. Валидатор возвращает значение, которое никто не использует.** `CommandProfileVo::assertSlotsResolvable()` (стр. 251) возвращает `CommandProfileSlotValuesVo`, оба вызова (стр. 123, 150) результат игнорируют → `void`.
- **O-3. Нейминг VO-аксессоров.** `CommandProfileSlotValuesVo::get()`/`with()` против конвенции `getXxx()`/`withXxx()` (value-object.md). В модуле есть прецеденты (`FixIterationGroupVo::containsStep()`), поэтому фиксирую как стилевое расхождение, не нарушение.
- **O-4. Дубль тестового двойника QueryBus.** Один и тот же анонимный PSR-11 локатор скопирован в `CommandSlotResolverServiceTest`, `ProductionLikeConnectivityCommandResolverServiceTest`, `ResolveChainRunnerServiceTest` (~20 строк × 3). Кандидат в общий фейк (`tests/Support`), когда/если появится третий потребитель.
- **O-5. Порядок импортов в тесте connectivity.** `ProductionLikeConnectivityCommandResolverServiceTest.php:10` — `use Override;` после `PHPUnit\...\TestCase` (phpcs ругается; тесты не входят в `make phpcs` — гейт это не поймал).
- **O-6. Неиспользуемая переменная в тесте.** `CommandProfileVoTest.php:429` — `$slotItem` создан и не используется.
- **O-7. Замыкание-обёртка только ради `@throws`.** `CommandSlotResolverService.php:53-61`: `$dispatch` с `@throws` внутри — неочевидный приём (сделан, чтобы обойтись без suppress-аннотаций). Стоит назвать в комментарии, какое именно замечание Psalm это снимает, либо заменить на `catch (\RuntimeException $e)` + `instanceof`-проверку (`QueryBusException extends RuntimeException`, Handler-исключение проходит шину без обёртки — проверено по `QueryBus.php:26-41`).
- **O-8. `SlotDeliveryPolicyEnum` docblock.** «…сегодня живой потребитель **один сценарий** — доставка значения системного промпта fallback-команды **и** резолв валидационного профиля connectivity» — «один» и перечислены два.
- **O-9. Handler не валидирует ключи `semanticSlots`.** Опечатка в ключе (`'systemPrompt'` вместо `'system_prompt'`) молча игнорируется; для текущих потребителей не критично (литерал поймает downstream strict-раннер pi), но диагностика ухудшается. Кандидат в Should при появлении второго API-потребителя.
- **O-10. Предсуществующее, подтверждено.** `@файл`-резолв по любому элементу, начинающемуся с `@`, включая абсолютные пути (`/etc/...`) — поведение `main`, профиль считается доверенным конфигом; не регрессия этого PR. Известное отступление §9.7 (`InvalidCommandProfileException extends SPL InvalidArgumentException`) — принимается как оформленное: `DomainExceptionInterface` в кодовой базе действительно отсутствует (grep по `src/` — пусто), Конвенция и код расходятся, отдельная задача предусмотрена.

---

## 6. Что проверено и в порядке (без замечаний)

- **Декрет владельца (2026-12-03):** литералы слотов — только в `AgentRunner` (Domain/Application/Infrastructure); в других модулях их нет; `watch-subagent.sh` — единственная bash-копия, не тронута; в PHP-heredoc скрипта слотов нет.
- **ADR-011:** `ChainDefinition\Infrastructure` → свой порт `CommandSlotResolverInterface` → `ChainDefinition\Integration` → `AgentRunner\Application` (Query/Handler/DTO); `ChainExecution\Infrastructure` → свой `FormatPromptServiceInterface` → `ChainExecution\Integration` → `AgentRunner\Application`. Infrastructure не импортирует ни чужой Application, ни своё Integration; контракт Application API — только DTO/примитивы; доменные исключения AgentRunner границу не пересекают (ACL транслирует в `CommandSlotResolutionFailedException` с `previous`, ChainExecution — в `ResolveSlotsFailedException` как `RuntimeException`, что допускает интерфейс `@throws`).
- **A-CR-2 / A-CR-3:** VO без `callable`, план резолва типизирован, I/O — в Infrastructure; политики явные, guard дубля в обеих политиках и во всех трёх публичных сценариях, низкоуровневые методы приватны.
- **CR-1…CR-4** предыдущего ревью закрыты (см. таблицу Must).
- **Acceptance A/B + фиксатор** не изменены (файлы вне diff) и зелёные; `PiAgentRunnerTest` изменён только аддитивно (2 новых теста, существующие не тронуты).
- **§9.8 (DynamicLoop ACL не нужен)** подтверждён независимо: `git grep resolveSlot main` — у DynamicLoop только объявление и реализация, вызовов нет.
- **Тесты:** ложного покрытия не нашёл — ассерты содержательные, есть негативные кейсы (дубль, неизвестный раннер, недоставляемый слот, не-DTO), DTO/ACL проверяются по факту поведения. `ResolveSlotsQueryHandlerTest` дополнительно фиксирует дефолт политики. Тесты компонента пишут temp-файлы (`PiAgentRunnerTest`) — стиль соседних тестов файла, Unit-конвенция «без ФС» нарушена предсуществующе.
- **Секреты/логи:** значений секретов в коде, тестах и сообщениях исключений нет; содержимое промптов не логируется; новых `@psalm-suppress`/`@phpstan-ignore` нет.
- **N+1/производительность:** значимых изменений нет; connectivity-резолвер делает два вызова QueryBus на роль (probe + реальный резолв) — на объёмах валидации пренебрежимо, но это осознанная плата за fail-fast до temp-файлов.

---

## 7. Что нужно для апрува

- [ ] B-1: ветка перебазирована на `main`; `git diff main --stat` содержит только файлы слот-контракта; `make check` прогнан заново.
- [ ] B-2: `docs/guide/troubleshooting.md:267` обновлён.
- [ ] B-3: `CommandSlotResolutionFailedException.php:25` — ссылка `core-patterns`.
- [ ] B-4: PHPDoc `CommandProfileVo::resolveSlotsEnsuringDelivery()` + таблица `CommandProfileSlotEnum` соответствуют коду.
- [ ] B-5: изменение codex-флага fallback-команды зафиксировано в §7/§9 задачи.
- [ ] B-6: правки двух исторических отчётов откачены.
- [ ] S-1, S-2, S-5, S-8 (обязательны к правке по смыслу «дёшево и полезно»), остальные — на усмотрение автора либо записью в §9.

После закрытия B-1…B-6 и S-1/S-2/S-5/S-8 — готов апрувить: по существу (архитектура, декрет, ADR-011, guard-инварианты, тесты) реализация соответствует постановке.

---

## 8. Риски и допущения

- **Допущение:** маркер `.make-check.json` фиксирует только HEAD, а не чистоту дерева; полный прогон я выполнил сам на текущем рабочем дереве (см. §1), поэтому зелёный статус подтверждён независимо.
- **Риск после мержа:** `CrossModuleDomainRule` по-прежнему разрешает кросс-модульные VO/Enum — регрессия возможна без срабатывания `make deptrac`; компенсируется только grep/ревью (зафиксировано в §9.6 задачи, отдельная задача на ужесточение правила — вне скоупа).
- **Риск долга:** `InvalidCommandProfileException`/`CommandSlotResolutionFailedException` наследуют SPL `InvalidArgumentException` (Конвенция value-object.md против) — оформлено в §9.7, нужна отдельная задача техдолга; иначе следующий ревьювер выставит это снова.
- **Риск объёма:** ~3700 строк added+deleted — существенно за ориентиром; решение «один PR» — владельца, но ревью-нагрузка распределена: Domain-компонент отдельно, Application API/ACL отдельно, потребители отдельно (порядок в §4 плана соблюдён).
---

## 9. Верификационное ревью (2026-12-05)

**Роль:** Ревьювер Бэка Пуаро
**Дата:** 2026-12-05
**Объект:** ветка `task/slot-contract-component`, HEAD `ed7fe27f` (merge `main` — `52ec44ef`, в ветке присутствует #547 `5dd27cff`)
**Скоуп:** только устранение B-1…B-6 и S-1, S-2, S-5, S-8. O-1…O-10 отложены осознанно — **не проверялись**.
**Метод:** статическое сопоставление заявленных правок с кодом/документами, grep-самопроверки, независимые прогоны проверок, мутационная проверка невакуумности одного теста. Код не правился.

### 9.1 Результат по замечаниям

| # | Что проверено | Результат |
|---|---|---|
| **B-1** | `git merge-base main HEAD` = `5dd27cff` = tip `main` (#547 внутри истории); `git diff main --stat` — 48 файлов, среди них нет ни `.../bridge*.php`, ни `phpmd.xml`; в истории ветки есть merge-коммит `52ec44ef` | ✅ **закрыто** |
| **B-2** | [`troubleshooting.md:267`](../../../../docs/guide/troubleshooting.md) описывает актуальную цепочку: `FormatPromptServiceInterface::deliverSystemPrompt()` → `ResolveSlotsQuery` (ENSURE_DELIVERY) + runner-флаги. `grep -rn "resolveSlot" docs/guide/ README*.md src/` — пусто; в `docs/` удалённый метод остался только в архивных отчётах (2026-05-01, 2026-12-01, отчёт итерации 2) | ✅ **закрыто** |
| **B-3** | [`CommandSlotResolutionFailedException.php:25`](../../../../src/Module/ChainDefinition/Domain/Exception/CommandSlotResolutionFailedException.php) → `docs/conventions/core-patterns/exception.md`; `git diff main -- '*.php' \| grep core_patterns` — пусто | ✅ **закрыто** |
| **B-4** | PHPDoc [`CommandProfileVo::resolveSlotsEnsuringDelivery()`:187](../../../../src/Module/AgentRunner/Domain/ValueObject/CommandProfileVo.php) соответствует коду: итерируются только `providedSlots()` (:195), слоты без значения проходят сквозь, а `buildDeliveryPair()` (:396-403) для переданного значения недоставляемого слота бросает `slotNotDeliverable` — PHPDoc называет именно fail-fast, а не пропуск. Таблица [`CommandProfileSlotEnum`:27-31](../../../../src/Module/AgentRunner/Domain/Enum/CommandProfileSlotEnum.php) приведена: append-флаг помечен «парой НЕ доставляется», у append/user-слотов назван `slotNotDeliverable`. Формулировки «не дописываются / ничего не дописывается» в `src/` и `docs/guide/` отсутствуют; тест `ensuringDeliveryRejectsPairDeliveryForNonSystemSlots` (`CommandProfileVoTest.php:617`) по-прежнему закрепляет исключение | ✅ **закрыто** |
| **B-5** | [`§9.10`](../../../../todo/TASK-techdebt-slot-contract-component.todo.md) фиксирует изменение флага (`-c model_instructions_file="<путь>"` для codex против жёсткого `--system-prompt` на `main`), обоснование (codex CLI не принимает `--system-prompt`; флаг — по таблице runner-контракта), закрепление тестом и побочное следствие (неизвестный runner — `unknownRunner` fail-fast). Тест [`ResolveChainRunnerServiceTest::fallbackAppendsCodexFlagWhenMarkerAbsent`:165](../../../../tests/Unit/Module/ChainExecution/Infrastructure/Service/Agent/ResolveChainRunnerServiceTest.php) ассертит точный argv fallback и отсутствие литерала `@system-prompt` | ✅ **закрыто** |
| **B-6** | `git diff 60a2016b -- 2026-12-03_11-02_slot-contract-component-review.md`: ровно 2 изменённые строки — ссылки в O-3 и O-5 превращены в текст (бэктики); исторические утверждения (пути `ChainDefinition/...`, формулы `resolveSlotsOrFiles`/`resolveSlotExactly`) не переписаны. Отчёт архитектора `2026-12-03_11-05_...` не отличается от коммита создания (правки откачены) | ✅ **закрыто** |
| **S-1** | [`PiAgentRunnerTest.php:631`](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Pi/PiAgentRunnerTest.php) ссылается на `CommandProfileVo::buildResolvePlan()`; `grep resolveSlotsOrFiles src/ tests/` — пусто | ✅ **закрыто** |
| **S-2** | §9.9 (решение владельца «один PR») есть; §9.5 помечен «СНЯТО решением владельца, §9.9»; в «Истории изменений» есть строки на `e4d9fc44` и на закрытие ревью итерации 2; «DynamicLoop ACL» вычищен из §2 In-scope, §3 Must, §4 решение 8, §9.8 | ⚠️ **закрыто по существу, один остаток** |
| **S-5** | [`roles.md:53`](../../../../docs/guide/roles.md) — `SlotResolvePolicyEnum::softPreservingLiterals`; регистр совпадает с case (`SlotResolvePolicyEnum.php:30`) | ✅ **закрыто** |
| **S-8** | Тест [`buildResolvePlanStillFailsOnDuplicateUserPrompt`:427](../../../../tests/Unit/Module/AgentRunner/Domain/ValueObject/CommandProfileVoTest.php) есть, ассертит тип и текст (`…at most once, got 2 occurrences`). **Мутационная проверка невакуумности:** удалил `assertSlotOccursAtMostOnce(...)` из `buildResolvePlan()` → `--filter buildResolvePlanStillFailsOnDuplicateUserPrompt` дал **FAIL** («Failed asserting that exception … is thrown»); правка восстановлена, дерево чистое (`git status` пуст). Тест поймал бы регрессию guard'а | ✅ **закрыто** |

**Остаток S-2 (не блокирует):** `§0 Human Brief` — [`TASK-...todo.md:36`](../../../../todo/TASK-techdebt-slot-contract-component.todo.md) (строка внесена коммитом `e4d9fc44`) по-прежнему утверждает, что внешние потребители — «из трёх модулей (ChainDefinition, ChainExecution, DynamicLoop)» и получают резолв через порт → Integration → Application. Это противоречит §2/§3/§4/§9.8 (у DynamicLoop нет ни ACL, ни потребности в резолве). Правка — одна строка; кода, контрактов и DoD-документации (`roles.md`, PHPDoc, `CHANGELOG.md`) не касается, поэтому в блокирующие не вывожу.

### 9.2 Независимые прогоны на HEAD `ed7fe27f`

| Проверка | Результат |
|---|---|
| `vendor/bin/phpunit` (полный) | ✅ 1948 тестов, 6157 assertions, 2 skipped (2:18) |
| `tests/Unit/Module/{AgentRunner,ChainDefinition,ChainExecution}` | ✅ 162 теста, 397 assertions |
| Acceptance A/B + фиксатор + тесты-шпильки (`--filter`) | ✅ 58 тестов, 419 assertions |
| `vendor/bin/psalm --no-progress` | ✅ exit 0, «No errors found!» |
| `vendor/bin/phpcs --standard=phpcs.xml.dist` (изменённые файлы `src/`) | ✅ exit 0 |
| `todo-md validate TASK-techdebt-slot-contract-component` | ✅ 0 ошибок, 0 предупреждений |

**Наблюдение (не замечание):** маркер [`.make-check.json`](../../../../.make-check.json) в диффе указывает на `52ec44ef`, а не на ревьюимый HEAD `ed7fe27f`: запись `make check` не удостоверяет последний коммит ветки. Закрыто независимыми прогонами выше; при обновлении PR маркер стоит перегенерировать (`make check`).

### 9.3 Вердикт верификации

✅ **Апрув.** B-1…B-6 закрыты, S-1, S-5, S-8 закрыты, S-2 закрыт по существу (остаётся одна несоответствующая строка в §0 Human Brief — не блокирует мерж, правится одной строкой). Существенных изменений кода, контрактов и тестов относительно итерации 2 нет; новых замечаний в проверенном скоупе не выявлено. O-1…O-10 не проверялись — отложены осознанно.
