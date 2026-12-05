# Повторное архитектурное ревью: доменный компонент слот-контракта (итерация 2)

**Роль:** Архитектор Гэндальф (system_architect_gandalf), RACI RV-A  
**Дата:** 2026-12-05  
**Объект:** ветка `task/slot-contract-component`, HEAD `2a618293`, база `main` = merge-base `5dd27cff`; `AgentRunner/Domain`, `AgentRunner/Application`, раннеры pi/codex, Integration ACL модулей ChainDefinition и ChainExecution, потребители и удаление мёртвого контракта DynamicLoop  
**Задача:** TASK-techdebt-slot-contract-component  
**Предыдущее ревью:** [`2026-12-03_11-05_slot-contract-component-architecture-review.md`](2026-12-03_11-05_slot-contract-component-architecture-review.md) — A-CR-1…A-CR-3

---

## 0. Рефлексия, скоуп и допущения

🧩 **Сложность запроса: 8 из 10** — проверяются закрытие трёх архитектурных блокеров, границы четырёх модулей, Application API и долгосрочная расширяемость.  
🗂️ **Уровень контекста: 9 из 10** — даны постановка, решение владельца, прошлое ревью, верификация функционального ревью и точные критерии.  
🛡️ **Риск ошибки: 7 из 10** — Deptrac намеренно слеп к кросс-модульным VO/Enum, а зелёные тесты сами по себе не доказывают направление зависимостей и невозможность обхода инвариантов.

**Допущения:**
1. Текущий HEAD содержит итерацию 2 после верификации Пуаро; функциональные находки и поведенческая эквивалентность повторно не ревьюятся.
2. Решение владельца о единственном доме `AgentRunner/Domain` и запрете кросс-модульного Domain-шаринга обязательно и не оспаривается.
3. Полный `make check` зелёный (1948 тестов) принят как входное доказательство; полный прогон в этом RV-A не дублировался. Независимо выполнены целевые тесты и статические grep-проверки.

## 1. Вердикт

✅ **Approve — архитектурный апрув выдан.**

**A-CR-1, A-CR-2 и A-CR-3 закрыты. Блокирующих замечаний нет.** Компонент находится в домене владельца, внешние модули используют только Application API, VO не выполняет callback/I/O, а все полные публичные сценарии резолва применяют duplicate-guard до выбора политики. Независимость AgentRunner по исходящим модульным зависимостям восстановлена.

Есть одна некритичная документационная правка и ранее оформленные техдолги; они не отменяют апрув (разделы 7–8).

## 2. Закрытие A-CR-1: владение и направление зависимостей

### 2.1 Независимые grep-проверки

| Проверка | Результат |
|---|---|
| Импорты `AgentRunner\Domain` вне `src/Module/AgentRunner` | **0** |
| Импорты любых других модулей из `AgentRunner` | **0** |
| `Infrastructure → чужой Application` во всех модулях | **0** |
| `Infrastructure → своё Integration` во всех модулях | **0** |
| Исполняемые/документирующие литералы `@system-prompt`, `@append-system-prompt`, `@user-prompt` вне `AgentRunner` в `src/` и `apps/` | **0** |
| `resolveSlot(...)` после миграции | **0** вызовов; старые методы удалены |

Проверка выполнялась разбором `use`-импортов по файлам, а не только результатом Deptrac. Это существенно: `vendor/prikotov/coding-standard/src/Deptrac/CrossModuleDomainRule.php:149-155` явно исключает `ValueObject` и `Enum`.

Предсуществующие кросс-модульные VO/Enum в старых Integration/Domain-мапперах остаются известной слепой зоной §9.6, но новых импортов `AgentRunner\Domain` вне модуля этот diff не создаёт.

### 2.2 Фактические цепочки

**ChainDefinition:**

```text
ProductionLikeConnectivityCommandResolverService (Infrastructure)
  → CommandSlotResolverInterface (свой Domain)
  → CommandSlotResolverService (свой Integration ACL)
  → QueryBus → ResolveSlotsQueryHandler (AgentRunner Application)
  → CommandProfileVo (AgentRunner Domain)
```

Доказательства:
- `src/Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php:48-50` — Infrastructure зависит только от собственного `CommandSlotResolverInterface`;
- `src/Module/ChainDefinition/Domain/Service/Connectivity/CommandSlotResolverInterface.php:45-61` — семантический порт без маркеров/флагов и чужих типов;
- `src/Module/ChainDefinition/Integration/Service/AgentRunner/CommandSlotResolverService.php:9-15` — ACL импортирует Application API AgentRunner и собственные Domain-типы;
- `src/Module/ChainDefinition/Resource/config/services.yaml:41-42` — alias порта ведёт в Integration ACL.

**ChainExecution:**

```text
ResolveChainRunnerService (Infrastructure)
  → FormatPromptServiceInterface::deliverSystemPrompt (свой Domain)
  → FormatPromptService (свой Integration ACL)
  → QueryBus → ResolveSlotsQueryHandler (AgentRunner Application)
```

Доказательства:
- `src/Module/ChainExecution/Infrastructure/Service/Agent/ResolveChainRunnerService.php:25-29` — только собственные Domain-порты;
- `src/Module/ChainExecution/Domain/Service/Static/FormatPromptServiceInterface.php:43-48` — семантическая операция `deliverSystemPrompt`, без `$marker`/`$fallbackKey`;
- `src/Module/ChainExecution/Integration/Service/Prompt/FormatPromptService.php:10-14,47-67` — Integration → Application AgentRunner через QueryBus;
- `src/Module/ChainExecution/Resource/config/services.yaml:68-69` — alias порта ведёт в Integration ACL.

**DynamicLoop:** третий ACL не нужен. На `main` `resolveSlot` существовал только как объявление и реализация, вызовов не было; в итерации 2 мёртвый метод удалён из `DynamicLoopPromptFormatterInterface` и `DynamicLoop/Infrastructure/Service/PromptFormatterService.php`. Отсутствие ACL здесь — устранение ненужной связи, а не обход ADR-011.

**Итог:** A-CR-1 закрыт полностью. Направление соответствует ADR-011; зелёный Deptrac не использовался как единственное доказательство.

## 3. Закрытие A-CR-2: чистый VO и типизированный план

- `src/Module/AgentRunner/Domain/ValueObject/CommandProfileVo.php` не содержит `callable`, `Closure`, filesystem/process/DI-вызовов. Его операции детерминированно преобразуют авторский `list<string>` и типизированные значения.
- `buildResolvePlan()` (`CommandProfileVo.php:147-161`) возвращает `CommandProfileResolvePlanVo`, элементы которого — `CommandProfileResolvePlanItemVo` двух явных категорий: уже разрешённый slot-element либо авторский external-element.
- Некорректный доступ к категории элемента защищён в `CommandProfileResolvePlanItemVo.php:51-70`; порядок элементов плана соответствует авторскому профилю.
- I/O находится в Infrastructure: `PiAgentRunnerService.php:153-163` собирает argv по плану, а `PiAgentRunnerService.php:374-395` выполняет `file_exists`/`file_get_contents` только для external-element. Чтение append-файла codex также остаётся в `CodexAgentRunnerService.php:208-266`.
- Подставленные slot-элементы не передаются файловому резолверу; приоритет именованных слотов и отсутствие пересканирования сохранены без callback.

**Итог:** A-CR-2 закрыт. План устраняет не только синтаксический `callable`, но и саму возможность управления внешними побочными эффектами из Domain VO.

## 4. Закрытие A-CR-3: политика и не обходимый инвариант

### 4.1 Код

Политика `src/Module/AgentRunner/Domain/Enum/SlotResolvePolicyEnum.php:27-33` содержит ровно `strict` и `softPreservingLiterals`; soft выбирается явно.

| Публичный полный сценарий | Duplicate-guard до ветвления/резолва | Strict-проверка значений |
|---|---|---|
| `CommandProfileVo::resolveSlots()` — `:118-128` | `:120`, до `if ($policy === strict)` | `:122-124`, только strict |
| `CommandProfileVo::buildResolvePlan()` — `:147-161` | `:149` | `:150`, сценарий всегда strict |
| `CommandProfileVo::resolveSlotsEnsuringDelivery()` — `:187-207` | `:189`, до подготовки значений и ветвления runner | Каждое переданное значение подставляется либо доставляется парой; недоставляемая пара — fail-fast |

Низкоуровневые `assertSlotOccursAtMostOnce`, `assertSlotsResolvable`, scan/substitute/delivery-композиции приватны. `containsSlot()` и `getCommand()` — read-only операции, а не альтернативные сценарии резолва, поэтому обхода guard через них нет.

В pi выбран strict через строгий `buildResolvePlan()` (`PiAgentRunnerService.php:135-158`), в codex soft указан явно (`CodexAgentRunnerService.php:128-138`). Application API не импортирует `SlotResolvePolicyEnum`: внешний потребитель может выбрать только `SlotDeliveryPolicyEnum::ensureDelivery`. Поэтому soft-семантика codex недоступна внешним потребителям, а «strict по переданным значениям» соблюдается.

### 4.2 Контрактные тесты

- `tests/Unit/Module/AgentRunner/Domain/ValueObject/CommandProfileVoTest.php:427-439` — `buildResolvePlanStillFailsOnDuplicateUserPrompt` проверяет и тип, и число вхождений.
- Там же покрыты duplicate-guard для strict, soft и ENSURE_DELIVERY.
- `tests/Unit/Module/AgentRunner/Application/UseCase/Query/CommandProfile/ResolveSlots/ResolveSlotsQueryHandlerTest.php:106-126` — проверяет трансляцию дубликата с деталями и `previous`.

Целевой прогон этих и ACL/fallback-тестов: **53 теста, 107 assertions, OK**.

**Итог:** A-CR-3 закрыт кодом и тестами. Текущий API не позволяет получить soft случайным пропуском проверки.

## 5. Application API `ResolveSlotsQuery`: честный разрез ADR-011

### 5.1 Вход и выход

- `ResolveSlotsQuery` — `final readonly` data-only объект: `command`, `runner`, `semanticSlots`, Application-enum `SlotDeliveryPolicyEnum`.
- `ResolveSlotTypeEnum` и `SlotDeliveryPolicyEnum` принадлежат Application AgentRunner, а не Domain; внешний ACL оперирует семантическими типами, не доменными маркерами.
- `ResolveSlotsQueryHandler.php:31-63` возвращает `ResolveSlotsResultDto`: `list<string>` и три boolean-признака. Чужой Domain VO/Enum в публичном результате отсутствует.
- Импорты Domain есть только у Handler — внутренней реализации Application; Query, DTO и Application-enum таких импортов не имеют.

Это строже признанной слепой зоны `LoadRoleProfileQueryHandler`, который возвращает `RoleConfigVo`. Новый API не воспроизводит этот долг.

### 5.2 Маппинг и исключения

- Семантические типы преобразуются в `CommandProfileSlotValuesVo` внутри Handler (`ResolveSlotsQueryHandler.php:42-47`).
- Маркер, runner-семантика значения и флаг доставки остаются внутри AgentRunner: таблица — `CommandProfileSlotEnum.php:21-32`, runner mapping — `CommandProfileVo.php:366-408`.
- Доменное `InvalidCommandProfileException` перехватывается в `ResolveSlotsQueryHandler.php:69-79` и переводится в `ResolveSlotsFailedException`; `fromDomain()` (`Application/Exception/ResolveSlotsFailedException.php:37-47`) сохраняет сообщение, `slotName`, `occurrenceCount` и `previous`.
- ChainDefinition ACL дополнительно переводит Application-исключение в собственное `CommandSlotResolutionFailedException` (`CommandSlotResolverService.php:62-70`) и маппит DTO в собственный VO (`:79-84`).
- ChainExecution ACL возвращает наружу только `list<string>`; его Domain-интерфейс декларирует общий `RuntimeException`, не тип чужого Domain.

### 5.3 CLI-лексика

В executable-контракте Query/DTO нет маркеров `@…`, конкретных флагов `--system-prompt`, `-c`, `model_instructions_file` или `developer_instructions`. Поле `runner` и массив `command` относятся к домену запуска агента, а не к утечке Presentation/Console. Литералы слотов встречаются лишь в PHPDoc внутри AgentRunner и не становятся входными строковыми ключами внешних потребителей.

**Итог:** разрез соответствует ADR-011 и не протекает Domain- или CLI-деталями через публичные типы.

## 6. Дом компонента, расширяемость и влияние на ADR-001

### 6.1 Дом

`AgentRunner/Domain` — обоснованный владелец: компонент выражает контракт запуска агента, а не загрузку YAML или оркестрацию цепочки. ChainDefinition сохраняет знание источника профиля и роли, ChainExecution — выбор fallback и состав запроса, Infrastructure раннеров — файловые операции и специфику процесса. Runner-специфичный TOML-формат допустим здесь как явно зафиксированная часть runner-контракта (§4.9 задачи), а не как файловый I/O.

### 6.2 Точки роста

| Изменение | Цена и безопасность расширения |
|---|---|
| Новый слот | Добавляются case в Domain/Application enum, явное поле и ветки `match` в `CommandProfileSlotValuesVo`, семантика в таблице и при необходимости DTO/порт потребителя. Это локальная типизированная работа; substring scan и guard переиспользуются через `cases()`. Неизвестный слот не получает доставку парой молча — `buildDeliveryPair()` отклоняет всё, кроме явно поддержанного system-слота. |
| Новый runner | Обычный strict/soft-резолв доступен без изменения компонента. Для ENSURE_DELIVERY нужно сознательно расширить runner mapping в `prepareValuesForRunner()` и `buildDeliveryPair()`; `default` даёт fail-fast вместо молчаливого неверного флага. Это приемлемая цена закрытого runner-контракта. |
| Вторая политика | Существующая вторая политика `softPreservingLiterals` явно выбирается и сохраняет duplicate-guard. Application `SlotDeliveryPolicyEnum` использует исчерпывающий `match`, поэтому новая delivery-политика потребует явной ветки Handler. |

**Рекомендация на будущее, не текущий дефект:** при добавлении третьей `SlotResolvePolicyEnum` заменить `if ($policy === strict)` в `CommandProfileVo.php:122-125` на исчерпывающий `match` по обоим существующим case. Сейчас обе политики корректны, но гипотетический третий case без правки получил бы soft-ветку. До появления такого case это не обход инварианта и не блокер.

### 6.3 Независимость AgentRunner

ADR-001 требует возможности переиспользовать AgentRunner без оркестрации. Это свойство сохранено: **AgentRunner не импортирует ChainDefinition, ChainExecution или DynamicLoop**. Новые связи направлены внутрь:

```text
ChainDefinition.Integration ─┐
                             ├→ AgentRunner.Application → AgentRunner.Domain
ChainExecution.Integration ──┘
```

Это нормальное, предусмотренное ADR-001/ADR-011 направление: потребитель зависит от стабильного Application API поставщика, а поставщик не знает потребителей. Циклической зависимости нет. Для ChainExecution такой канал уже существовал через запуск агента; для ChainDefinition он новый, но является осознанной ценой решения владельца, а не утечкой Domain.

## 7. Известные отступления

| Отступление | Оценка |
|---|---|
| `InvalidCommandProfileException extends SPL InvalidArgumentException` (§9.7) | **Приемлемо как оформленный техдолг, не блокер.** `DomainExceptionInterface` в `src/` действительно отсутствует; наследование сохраняет исторический контракт раннеров. На внешней границе доменный тип замощён Application-исключением и собственным исключением ChainDefinition. Отдельного todo-файла для введения общего Domain-интерфейса не обнаружено — его стоит завести при учёте обещанной отдельной задачи, не раздувая этот PR. |
| codex fallback `-c model_instructions_file="<путь>"` (§9.10) | **Приемлемо.** Изменение задокументировано, знание флага находится у владельца runner-контракта, выбор fallback-runner остаётся в ChainExecution. Тест `ResolveChainRunnerServiceTest.php:165-185` фиксирует точный argv. Неизвестный runner отклоняется fail-fast. |
| DynamicLoop без ACL (§9.8) | **Приемлемо и предпочтительно.** ACL для удалённого мёртвого метода создавал бы fictitious coupling; текущих вызовов и потребности в слот-резолве нет. |
| Deptrac слеп к VO/Enum (§9.6) | **Остаточный процессный риск, не дефект реализации.** Для этого PR компенсирующий grep выполнен. Ужесточение `CrossModuleDomainRule` и исправление старого `LoadRoleProfileQuery` остаются отдельными задачами. |

## 8. Неблокирующее замечание

### A-TD-1 🟡 Документация модуля ChainDefinition устарела

**Файл/строка:** `docs/guide/architecture.md:63-65` — «ChainDefinition … Не зависит ни от кого — единственный независимый модуль»; обзор дерева `:17-20` также не показывает его Integration.

**Факт:** новый `ChainDefinition/Integration/Service/AgentRunner/CommandSlotResolverService.php` законно зависит от Application AgentRunner. Domain ChainDefinition по-прежнему изолирован, но модуль целиком уже не является беззависимым.

**Запрос:** при ближайшей документационной правке заменить абсолют на точную формулировку: ChainDefinition имеет Integration ACL к AgentRunner Application для слот-резолва; его Domain не зависит от других модулей. Добавить Integration в обзор дерева и новую строку в таблицу межмодульных зависимостей.

**Почему не блокирует:** код реализует явное решение владельца и ADR-011; проблема ограничена описанием уже одобренного направления, не создаёт скрытый runtime/API-контракт и не требует пересмотра реализации.

## 9. Проверки и дельта метрик

| Проверка | Результат |
|---|---|
| Полный `make check` | Входное доказательство пользователя: зелёный, 1948 тестов; не дублировался в RV-A |
| Верификация Пуаро | 1948 тестов, 6157 assertions, 2 skipped; Psalm/PHPCS/todo validation зелёные; функциональный апрув принят |
| Целевой PHPUnit RV-A | ✅ 53 теста, 107 assertions; Domain guard, Application Handler, ChainDefinition ACL, ChainExecution fallback |
| Grep/разбор импортов | ✅ Все целевые проверки A-CR-1 дали 0 нарушений |
| `git diff --check main...HEAD` | Только trailing whitespace в историческом отчёте итерации 1; production diff чист |
| Новые suppress/baseline | Новых PHP suppress-аннотаций не найдено; рост `phpmd.baseline.xml` уже объяснён и снабжён контекстом задачи |
| Свежая дельта метрик | Сформирована `vendor/bin/coding-standard-metrics-review --base=main --output=var/metrics-review-slot-contract-iteration-2`: 51 improved, 33 regressed, 82 informational |

Свежая дельта сняла регрессию итерации 1: у `Common:AgentRunner` **нет** изменения `outgoing_dependencies`, `cohesion` или `external_dependency_share`; есть только ожидаемый рост `incoming_dependencies` 5→12 и `external_interface_size` 4→8 из-за нового Application API. Это согласуется с независимым разбором импортов.

Новые исходящие связи лежат на разрешённом направлении: `ChainDefinition.outgoing_dependencies` 0→4, `ChainExecution.outgoing_dependencies` 19→22, `project.inter_module_dependencies` 65→72. Они соответствуют Integration → Application и DTO/enum Application, а не Domain-шарингу. При этом документационное следствие для ChainDefinition вынесено в A-TD-1.

Сложность потребителей в основном улучшилась: WMC pi 74→56, codex 42→26, connectivity 30→23; покрытие строк 67.59%→68.07%. Рост `PiAgentRunnerService::buildCommand` CC 19→21 и LCOM4 `ChainExecution/Integration/FormatPromptService` 1→2 — локальная цена явной сборки runner-аргументов и второго ACL-канала, не признак нарушения границы. Не расширять `FormatPromptService` дальше без пересмотра разреза; текущий класс остаётся небольшим и не требует преждевременного дробления.

Coverage-pipeline завершил 1695 unit-тестов с 59 предсуществующими предупреждениями о Console coverage targets; инструмент использовал завершённое покрытие. Эти предупреждения не относятся к diff и не меняют архитектурный вердикт.

Старый артефакт `var/metrics-review-slot-contract/summary.md` датирован 2026-12-03 и описывает отклонённую итерацию 1 (в частности, исходящие зависимости AgentRunner 0→6); для текущего вердикта используется только свежая дельта `var/metrics-review-slot-contract-iteration-2/`.

## 10. Итоговый чек-лист RV-A

- [x] Применимые Конвенции, ADR-001/007/011 и правила архитектурного ревью прочитаны.
- [x] A-CR-1 закрыт: Domain AgentRunner инкапсулирован, зависимости направлены через Integration → Application.
- [x] A-CR-2 закрыт: VO без callback/I/O, план типизирован, файловая работа в Infrastructure.
- [x] A-CR-3 закрыт: strict/soft явны, guard выполняется во всех полных публичных сценариях и покрыт тестами.
- [x] Application Query возвращает DTO, доменные исключения транслируются с деталями.
- [x] CLI-маркеры/флаги не переданы внешним потребителям.
- [x] Расширение слота/runner/политики имеет явные точки и fail-fast по умолчанию, кроме отмеченной рекомендации для гипотетической третьей resolve-политики.
- [x] AgentRunner остаётся независимым по исходящим межмодульным зависимостям.
- [x] Известные отступления §9.7/§9.8/§9.10 приемлемы и не блокируют.
- [x] Код ревьювером не изменялся.

## 11. Источники

Внешние источники не использовались. 📚 Внутренние основания:

- `docs/conventions/core-patterns/value-object.md`, `dto.md`, `exception.md`;
- `docs/conventions/layers/application/query-handler.md`, `docs/conventions/layers/integration.md`;
- `docs/guide/architecture.md`, `docs/guide/review-architectural.md`;
- `docs/adr/001-module-decomposition.md`, `007-vo-acl-boundary.md`, `011-cross-module-application-api.md`;
- постановка `TASK-techdebt-slot-contract-component`, прошлое RV-A и верификационный раздел RV-F Пуаро.
