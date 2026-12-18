# Ревью: перевод VO пяти модулей на категорийный доменный контракт исключений

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend_puaro)
**Дата:** 2026-12-18
**Объект:** ветка `task/techdebt-vo-exceptions-domain-contract`, база — HEAD `0427d3ae` (клейм-коммит
задачи), изменения — **незакоммиченные** в рабочем дереве: 37 изменённых файлов
(+201 / −154: 35 VO + `.make-check.json` + файл задачи), 5 новых классов исключений,
5 новых контракт-тестов
**Задача:** TASK-techdebt-vo-exceptions-domain-contract

> ⚑ **2026-12-18 21:33** — верификационный проход по замечанию **N-1**: устранено (6/6),
> вердикт — апрув по N-1. Детали — §11 в конце документа.

---

## 1. Вердикт

**Апрув по функциональным критериям.** R1–R4 и S1–S2 выполнены, регрессий не найдено,
catch-контракты сохранены, тесты реальные (не заглушки), scope соблюдён, безопасности
не касается.

Одно замечание уровня **«закрыть до открытия PR»** — N-1 (`@throws` указывает класс, а конвенция
`exception.md` в непрезентационных слоях требует интерфейс). Правка механическая, 6 строк.
Остальное — ниты и наблюдения вне scope, блокировки нет.

## 2. Метод и независимые прогоны

Статическое сопоставление diff с постановкой + собственные прогоны (нулевое доверие к отчёту
исполнителя). Локальный PHP — 8.5.13 (CI-контур закреплён на 8.4.1, см. §7).

| Проверка | Команда | Результат |
|---|---|---|
| Голые IAE в VO пяти модулей | `git grep -c "new InvalidArgumentException" HEAD -- 'src/Module/*/Domain/ValueObject/*.php'` | до: **95** в **35** файлах — совпало с постановкой ровно |
| То же в рабочем дереве | `grep -rn "new InvalidArgumentException" src/Module/*/Domain/ValueObject/` | **0** |
| Голые IAE в любых `*Vo.php` проекта | `grep -rn "new \\?\InvalidArgumentException" src/ apps/ --include=*Vo.php` | **0** (в т.ч. `AgentRunner/Infrastructure/Service/Pi/ValueObject`) |
| Модульные броски | подсчёт `new <Module>Exception` в VO | AgentRole 10, AgentRunner 7, ChainDefinition 48, ChainExecution 18, DynamicLoop 12 = **95** |
| Границы правки | `git diff -U0 -- src/Module` без строк с именами исключений | **пусто** — менялся только тип, ни одного сообщения/условия/сигнатуры |
| PHPUnit (полный) | `vendor/bin/phpunit` | 2157 тестов, 7466 assertions, 2 skipped, **1 error** — флейк окружения, см. §6/P-2 |
| PHPUnit (новые тесты) | `phpunit tests/Unit/Module/...` | **OK (15 tests, 20 assertions)** |
| Psalm | `vendor/bin/psalm` | 0 ошибок; 178 info — по новым файлам info **нет** |
| PHPStan | `vendor/bin/phpstan analyse` | **No errors** |
| Deptrac | `vendor/bin/deptrac analyse` | 0 нарушений, 0 warnings (новые `Domain/Exception` попали в слой `DomainException`) |
| PHPCS | `phpcs` по новым/изменённым файлам | чисто |
| PHPMD | `phpmd src,tests` | 1 находка — `PiAgentRunnerService::buildCommand()` 103 строки: **предсуществующая**, файл веткой не тронут |
| coding-standard | `coding-standard-verify` | OK |
| Ссылки/задачи/роли | `make md-links validate-todo validate-roles` | OK (3 warning в `validate-todo` — EPIC-файлы, не наш) |
| Локализация | `validate-language` | 20 файлов warning mode — предсуществующие `docs/releases`, как и указано в отчёте исполнителя |

## 3. Трассировка требований постановки

| Требование | Статус | Доказательство (проверено мной) |
|---|---|---|
| **R1.** Карта catch-сайтов до правок | ✅ | `catch (InvalidArgumentException` в `src/` — **0**; в `apps/` — ровно 2: `apps/console/src/Module/Orchestrator/Command/OrchestrateCommand.php:169` и `RunCommand.php:89`. Прочитал оба try-блока: `OrchestrateCommand.php:166-170` и `RunCommand.php:87-92` охватывают **только** резолв сложности (`TaskComplexityResolverService`) — Application/цепочки вне try, VO там не создаются. Плюс к карте проверил то, чего в ней не было: `catch (DomainExceptionInterface` в `src/`+`apps/` — **0**, то есть новый интерфейс не расширяет ни один существующий перехват |
| **R2.** Модульные исключения с `DomainExceptionInterface` | ✅ | 5 классов, все `final class ... extends \InvalidArgumentException implements DomainExceptionInterface`: `src/Module/{AgentRole,AgentRunner,ChainDefinition,ChainExecution}/Domain/Exception/...`, `src/Module/DynamicLoop/Domain/Exception/DynamicLoopException.php` |
| **R3.** Контракт-тесты | ✅ | 5 тестов × 3 кейса (интерфейс / IAE-родитель / репрезентативный бросок VO с проверкой сообщения) — `tests/Unit/Module/{AgentRole,AgentRunner,ChainDefinition}/Domain/Exception/*Test.php`, `tests/Unit/Module/ChainExecution/Domain/Exception/ChainExecutionExceptionTest.php`, `tests/Unit/Module/DynamicLoop/Domain/Exception/DynamicLoopExceptionTest.php`. `#[CoversClass]`, `#[Test]`, strict types — по конвенциям; ассерты содержательные, заглушек нет |
| **R4.** Сохранение catch-контрактов | ✅ | Наследование от IAE сохраняет перехваты и все существующие `expectException(InvalidArgumentException::class)`; ни один production-catch не правился. Отдельно проверил смежные модульные перехваты: `ResolveRoleSkillsQueryHandler.php:49` (`AgentRoleException`) и `ValidateChainConfigQueryHandler.php:54,90` (`ChainConfigExceptionInterface`) — новые классы их не реализуют, значит перехват не расширился (поведение не изменилось); и не сузился (раньше там был голый IAE, тоже не ловившийся) |
| **S1.** Единообразие имён | ✅ с оговоркой | Имена осознанно выбраны и зафиксированы в Implementation Plan п. 2 (файл задачи); `final` у «модульных» имён — см. N-3 |
| **S2.** PHPDoc VO | ✅ с замечанием | 6 строк `@throws` заменены (список — N-1); фактический тип в них верный, форма — нет |

Границы задачи соблюдены: `apps/console/` не тронут, `docs/conventions` не тронут, GitIdentity
не тронут, новые категорийные интерфейсы не вводились, сообщения и условия валидации VO
не изменены (доказано пустым диффом «все строки — только имена исключений», §2).

## 4. Корректность выбора родительских классов

Проверял отдельно, потому что это единственное необратимое решение ветки.

**`extends \InvalidArgumentException` — верно, обоснование принимаю:**

- семантика: VO отвергает недопустимое значение — нарушение инварианта (logic), не I/O;
  правило «runtime для I/O, logic для инвариантов» из ревью PR #590 соблюдено;
- конвенция `exception.md` сама даёт такой шаблон: `WrongPhoneFormatException extends
  \InvalidArgumentException implements ValidationExceptionInterface`;
- категория `Domain` (а не `Validation`): значения приходят не от клиента, а из конфигурации/файлов —
  по `exception.md` «Ошибки по вине клиента» не подходят, `DomainExceptionInterface` требует и
  `value-object.md` буквально;
- совместимость: сохранены все `expectException(InvalidArgumentException)` в VO-тестах
  (проверено зелёным прогоном) и оба CLI-catch.

**Отвергнутые альтернативы оценены правильно** (Implementation Plan п. 2): `AgentRoleException`
(`RuntimeException`) как родитель расширил бы `catch` в `ResolveRoleSkillsQueryHandler`;
`AgentException`/`OrchestratorException` (`\DomainException`) сломали бы IAE-ожидания тестов.

## 5. Замечания

### N-1. `@throws` указывает класс исключения, конвенция в непрезентационных слоях требует интерфейс (закрыть до PR)

**Файлы и строки:**

- `src/Module/ChainDefinition/Domain/ValueObject/ConditionExpressionVo.php:40`
- `src/Module/ChainExecution/Domain/ValueObject/ConditionExpressionVo.php:37`
- `src/Module/ChainDefinition/Domain/ValueObject/RoleConfigVo.php:100`
- `src/Module/DynamicLoop/Domain/ValueObject/FacilitatorFinalizeRunContextVo.php:30`
- `src/Module/DynamicLoop/Domain/ValueObject/FacilitatorRunContextVo.php:33`
- `src/Module/DynamicLoop/Domain/ValueObject/ParticipantRunContextVo.php:34`

**Норма:** `docs/conventions/core-patterns/exception.md:25` — «в `@throws` phpDoc также указываем
интерфейсы; отступление для Presentation — ниже»; `:40` — «в остальных слоях — только интерфейсы»;
`:104` — «В `catch` и `@throws` указывают **интерфейс, а не класс**». Domain — не Presentation,
отступление не распространяется. Тот же вывод зафиксирован в моём ревью
`docs/agents/reports/code-reviewer-backend/2026-12-13_18-12_task-docs-align-exception-examples-review.md`
(раздел про `calculator.md:81`, `@throws DomainExceptionInterface` — «интерфейс, ровно как требует
`exception.md:24-26`»).

**Что делать (выбрать одно):**

1. Заменить на `@throws DomainExceptionInterface` + `use TaskOrchestrator\Common\Exception\DomainExceptionInterface;`
   в каждом из 6 файлов — правка механическая, семантика та же (интерфейс реализуется бросаемым классом).
2. Либо оформить **осознанное отступление** записью в файле задачи (по
   `docs/guide/review-functional.md`: «осознанное отступление — запись в файле задачи с причиной
   и утверждением тимлида»), и тогда завести техдолг на выравнивание, потому что тот же паттерн
   уже есть в `src/Module/GitIdentity/Domain/ValueObject/RepoSlugVo.php:43`.

Молча оставлять нельзя: ветка приходит ровно с задачей «актуализировать PHPDoc по конвенции»,
а актуализирует его в форме, которую конвенция запрещает трижды.

### N-2. Существующие VO-тесты пинят `InvalidArgumentException` — новый контракт защищён только 5 тестами (нит, рекомендация)

`tests/Unit/Module/AgentRole/Domain/ValueObject/RoleNameVoTest.php:25,32,39`,
`tests/Unit/Module/AgentRole/Domain/ValueObject/SkillNameVoTest.php`,
`tests/Unit/Domain/ValueObject/BudgetVoTest.php:122,131`,
`tests/Unit/Domain/ValueObject/ChainStepVoTest.php:45,54,123,135`,
`tests/Unit/Domain/ValueObject/ChainStepVoToolTest.php:46`,
`tests/Unit/Domain/ValueObject/QualityGateVoTest.php`,
`tests/Unit/Domain/ValueObject/{Facilitator,FacilitatorFinalize,Participant}RunContextVoTest.php` и др.

Эти тесты остаются валидными (модульное исключение — потомок IAE), и это по DoD допустимо. Но
статическая оценка покрытия: после ветки **ни один** из них не поймает регрессию «VO снова бросает
голый `InvalidArgumentException`» — тест останется зелёным. Контракт держат только 5 репрезентативных
кейсов. Рекомендация: миграция ожиданий этих тестов на модульное исключение (механически, sed по
`expectException`) — или отдельная техдолг-задача. Не блокирует: DoD этого не требовал.

### N-3. `final` у «модульных» имён закрывает путь S1 (нит)

`src/Module/ChainExecution/Domain/Exception/ChainExecutionException.php:29` и
`src/Module/DynamicLoop/Domain/Exception/DynamicLoopException.php:29` названы как базовые классы
модуля (S1, аналогия с `GitIdentityException`), но объявлены `final` и не являются родителями
существующих исключений модуля (`ChainNotFoundException`, `RoleNotFoundException` остаются
отдельными корнями). Прецедент `GitIdentityException` намеренно **не** `final` — именно чтобы
появились типизированные потомки. Сейчас это не дефект (потомков не требуется, решение по именам
зафиксировано в плане), но PHPDoc стоит дополнить строкой «final осознанно, потомки не планируются»
либо снять `final` — чтобы следующий исполнитель не спотыкался.

### N-4. Не зафиксировано, что `InvalidChainDefinitionException` осознанно не реализует `ChainConfigExceptionInterface` (нит)

`src/Module/ChainDefinition/Domain/Exception/InvalidChainDefinitionException.php:30-33` объясняет
отличие от config-исключений фабрик (`ChainConfigExceptionInterface`), но не фиксирует следствие:
`ValidateChainConfigQueryHandler.php:54,90` ловит `ChainConfigExceptionInterface` и **не** поймает
VO-ошибку. Поведение при этом сохранено (раньше голый IAE тоже не ловился) — то есть это не
регрессия, а недокументированная развилка: если кто-то «улучшит» класс, добавив
`ChainConfigExceptionInterface`, `validate-chain-config` начнёт возвращать `isValid: false` вместо
падения, и это уже смена контракта. Прошу одну строку в PHPDoc или план.

## 6. Наблюдения вне scope (полезны как вход в техдолг, замечанием не считаю)

- **O-1.** После ветки в Domain пяти модулей остались **9** голых `new InvalidArgumentException`:
  `src/Module/ChainDefinition/Domain/Factory/ChainStepFactory.php:63,107,113,152,158` и
  `src/Module/ChainDefinition/Domain/Factory/ChainDefinitionFactory.php:69,105,148,154`. Это вне
  объявленной границы («Где делаем: `.../Domain/ValueObject/`») и DoD-грep чисто по VO, но по
  `exception.md` голый IAE в Domain — нарушение. Просится отдельная задача по фабрикам.
- **O-2.** `ResolveRoleSkillsQueryHandler.php:49` оборачивает только `AgentRoleException`; новый
  `InvalidAgentDefinitionException` минует Application-границу и уходит в Presentation как доменное
  исключение. Поведение не изменилось (раньше уходил голый IAE), но граница модуля теперь
  «протекает» явным доменным типом — кандидат на отдельную задачу.
- **O-3.** `src/Module/AgentRunner/Domain/Exception/InvalidCommandProfileException.php:22` не
  реализует ни одного проектного интерфейса — сосед нового исключения в том же модуле; тоже
  кандидат в техдолг.
- **O-4.** В VO остались `LogicException` (`ChainDefinitionVo.php:379`, `ChainStepVo.php:313,326`,
  `CommandProfileResolvePlanItemVo.php:57,69`) — конвенция запрещает только `\InvalidArgumentException`,
  посему осознанно вне scope; фиксирую как остаточный долг, не как замечание.
- **O-5.** Цифра R1 «~59 тестовых `expectException(IAE)`» одним grep не воспроизводится из-за
  легаси-раскладки (`tests/Unit/Domain/...` vs `tests/Unit/Module/...`); по проекту таких ожиданий
  **152**. Сути не меняет, но карту стоит уточнить при переносе в отчёт по PR.

## 7. Процессные блокеры до PR / merge

- **P-1 (обязательно).** Изменения **не закоммичены**, файл задачи в статусе `in_progress`, поле `pr`
  пустое. `.make-check.json` содержит `0427d3ae` — клейм-коммит, в котором **нет ни строки кода**.
  `make check` перезаписывает маркер `git rev-parse HEAD` (`Makefile:126`) и требует коммита
  маркера последним коммитом PR, а CI-job проверяет связь с последним кодовым коммитом
  (`bin/local-check-proof`, `.github/workflows/ci.yml:95-104`). То есть **после** коммита правок нужно
  прогнать `make check` заново, иначе `local-check-proof` отвергнет PR. До запроса апрува: коммиты
  (Conventional Commits, по модулю), задача → `done` + перенос в `todo/done/`, PR от
  `prikotov-agent[bot]` ссылкой `https://github.com/prikotov/task-orchestrator/pull/<N>`.
- **P-2 (не блокер, но зафиксировать).** Мой полный прогон дал 1 error:
  `TaskOrchestrator\Tests\Integration\Docs\Agents\Skills\RunSubagent\WatchSubagentScriptTest::externalTermIsLoggedWithSignalAndReason`
  — `ProcessSignaledException: signal 15`. Изолированно тест зелёный (1 test, 7 assertions), файл
  веткой не тронут, набор — про `watch-subagent.sh`. Это флейк окружения (тайминг/сигнал), не
  регрессия ветки; но перед PR стоит перепроверить полный прогон в чистом окружении, чтобы
  «make check зелёный» в файле задачи оставался правдой.

## 8. Ограничения ревью

- Прогоны выполнены на локальном PHP 8.5.13, CI закреплён на 8.4.1 — расхождений языка в диффе нет
  (только имена классов), риск минимален.
- Проверялся diff против `0427d3ae` (рабочее дерево), а не слитый коммит: после коммитов хеши
  в отчёте устареют, содержание правок — нет.
- Интеграционные сценарии за пределами точек catch-карты не анализировались; полный PHPUnit и
  Psalm/PHPStan покрывают этот риск.

## 9. Чек-лист функционального ревью

- [x] Изменения сопоставлены с постановкой и критериями приёмки — R1–R4, S1–S2 трассированы (§3)
- [x] Отклонений без оформления нет; N-1 требует либо правки, либо оформления отступления
- [x] Уязвимостей нет; секретов в коде/сообщениях исключений нет (сообщения — только технические
      инварианты, утечки значений нет)
- [x] Строгие типы, `declare(strict_types=1)`, мёртвого кода и магических чисел в правках нет
- [x] Именование/layout/PHPDoc — по Конвенциям, кроме формы `@throws` (N-1)
- [x] Подавлений анализаторов в новых файлах нет (проверено grep)
- [x] Тесты по конвенциям, ложного покрытия в новых тестах нет; риск непокрытой регрессии — N-2

## 10. Источники

- Постановка: `todo/TASK-techdebt-vo-exceptions-domain-contract.todo.md`
- Конвенции: `docs/conventions/core-patterns/value-object.md`, `docs/conventions/core-patterns/exception.md`
- Правила трека: `docs/guide/review-functional.md`
- Прецедент: `docs/agents/reports/code-reviewer-backend/2026-12-18_15-17_git-identity-hardening-review.md`,
  `src/Module/GitIdentity/Domain/Exception/GitIdentityException.php`
- Внешние источники не использовались.

---

## 11. Верификационное ревью (доработка по N-1)

**Дата:** 2026-12-18, 21:33 (+07) / 14:33 UTC
**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend_puaro)
**Объект:** та же ветка `task/techdebt-vo-exceptions-domain-contract`, база — HEAD `0427d3ae`;
изменения по-прежнему **незакоммичены** в рабочем дереве
**Задача:** TASK-techdebt-vo-exceptions-domain-contract
**Объём:** только устранение **N-1** (§5) — форма `@throws` в шести VO-файлах и отсутствие
аналогичных мест. Замечания N-2…N-4, наблюдения O-1…O-5 и процессные пункты P-1/P-2 не
перепроверялись как «доработка»: их статус не менялся.
**Новый файл отчёта не создавался** — по указанию тимлида раздел дописан в этот документ.

### 11.1 Что проверялось

Норма: `docs/conventions/core-patterns/exception.md:25,40,104` — в непрезентационных слоях в
`@throws` указывается **интерфейс**, а не класс; `Domain` — не Presentation, отступление
`@throws \InvalidArgumentException` не распространяется.

| Файл | Строка `@throws` (сейчас) | Значение |
|---|---|---|
| `src/Module/ChainDefinition/Domain/ValueObject/ConditionExpressionVo.php` | 41 | `DomainExceptionInterface если выражение невалидно` |
| `src/Module/ChainExecution/Domain/ValueObject/ConditionExpressionVo.php` | 38 | `DomainExceptionInterface если выражение невалидно` |
| `src/Module/ChainDefinition/Domain/ValueObject/RoleConfigVo.php` | 101 | `DomainExceptionInterface если уровень вне диапазона 0–5.` |
| `src/Module/DynamicLoop/Domain/ValueObject/FacilitatorFinalizeRunContextVo.php` | 31 | `DomainExceptionInterface если timeout не положительный` |
| `src/Module/DynamicLoop/Domain/ValueObject/FacilitatorRunContextVo.php` | 34 | `DomainExceptionInterface если timeout не положительный` |
| `src/Module/DynamicLoop/Domain/ValueObject/ParticipantRunContextVo.php` | 35 | `DomainExceptionInterface если timeout не положительный` |

### 11.2 Результат: N-1 **устранено (6/6)**

Доказательства (мои прогоны, нулевое доверие к отчёту исполнителя):

1. **Строки заменены** — все шесть `@throws` указывают интерфейс; строк `@throws` с именем класса
   исключения в этих шести файлах — **0** (`grep -rn "@throws"` по шести файлам, вывод выше).
2. **Импорт добавлен в каждый из шести файлов** — `use TaskOrchestrator\Common\Exception\DomainExceptionInterface;`
   (строка 7 во всех шести). `phpcs` даёт 0 замечаний при включённых
   `SlevomatCodingStandard.Namespaces.UnusedUses` и `AlphabeticallySortedUses`
   (`phpcs.xml.dist:17,19`) → импорт признан используемым и отсортирован.
3. **Мусора не осталось** — `use InvalidArgumentException` удалён, остаточных упоминаний
   `InvalidArgumentException` в этих файлах — **0**.
4. **`@throws` правдив, а не «удобен»** — фактически бросаемые классы реализуют интерфейс:
   `InvalidChainDefinitionException` (`:35`), `ChainExecutionException` (`:29`),
   `DynamicLoopException` (`:29`) — все `final class ... extends \InvalidArgumentException
   implements DomainExceptionInterface`. Документируется супертип → ловится по категории, ровно
   как предписывает `exception.md:104`.
5. **Границы правки не расширились** — `git diff -U0 -- src/Module` без строк, содержащих имена
   исключений, `@throws` или `use`, — **пусто**; по этим шести файлам — тоже **пусто**. Значит
   сообщения, условия валидации и сигнатуры VO не тронуты (соблюден Won't Have постановки).
6. **Проверки не сломаны** (прогоны этого прохода):

| Проверка | Команда | Результат |
|---|---|---|
| Целевые VO-тесты (5 классов на 6 VO) | `vendor/bin/phpunit tests/Unit/Domain/ValueObject/{ConditionExpression,RoleConfig,FacilitatorRunContext,FacilitatorFinalizeRunContext,ParticipantRunContext}VoTest.php` | **OK (44 tests, 116 assertions)** |
| Полный набор | `vendor/bin/phpunit` | **OK, 2157 тестов, 7472 assertions, 2 skipped**; флейк `WatchSubagentScriptTest` (P-2, §7) **не воспроизвёлся** |
| Psalm | `vendor/bin/psalm --no-progress --no-cache` | **0 ошибок**, 178 info |
| PHPCS (шесть файлов) | `vendor/bin/phpcs <6 файлов>` | **0 замечаний** |
| Deptrac | `vendor/bin/deptrac analyse --config-file=depfile.yaml` | **0 нарушений, 0 warnings** — новый `use` Domain → `Common\Exception` разрешён слоями; архитектура не расширена |
| Границы диффа | `git diff -U0 -- src/Module \| grep -vE "Exception\|@throws\|use "` | **пусто** |

Отдельно отмечу: доработка добавила в Domain-слой шесть `use` на `TaskOrchestrator\Common\Exception\DomainExceptionInterface`
— это единственный реальный риск итерации (архитектурная зависимость), и он снят прогоном Deptrac
(0 нарушений, слой `DomainException` уже собирает этот интерфейс).

### 11.3 Отсутствие аналогичных мест

- **В VO, переведённых этой веткой (35 файлов), аналогичных N-1 мест нет.** Остались `@throws` с
  классом только для `\LogicException`: `ChainDefinitionVo.php:375`, `ChainStepVo.php:308,326` —
  это SPL-класс, проектного интерфейса у него нет, и он осознанно вне scope (уже O-4). Случаев
  «бросается проектное модульное исключение, а в `@throws` — класс» в ветке — **0**.
- **В пяти новых классах исключений `@throws` нет** — новых аналогичных мест не добавлено.
- **Вне ветки (предсуществующее, не трогалось, статус не менялся):**
  `src/Module/AgentRunner/Domain/ValueObject/CommandProfileVo.php` (7 × `@throws InvalidCommandProfileException`;
  сам класс не реализует проектный интерфейс — O-3), `src/Module/ChainDefinition/Domain/ValueObject/FallbackConfigVo.php:52`
  (`InvalidFallbackConfigException`), `src/Module/ChainExecution/Domain/ValueObject/ExecutionStepVo.php:152,170`
  (`LogicException`), `src/Module/GitIdentity/Domain/ValueObject/RepoSlugVo.php:43`
  (`InvalidConfigurationException`), плюс 14 × `@throws InvalidArgumentException` в фабриках/мапперах/
  инфраструктуре ChainDefinition (O-1). Это **не остаток N-1**, а вход в отдельную техдолг-задачу —
  как и фиксировалось в §6.

### 11.4 Ниты этой итерации (не блокируют)

- **V-1.** DoD в файле задачи (`todo/TASK-techdebt-vo-exceptions-domain-contract.todo.md:169`)
  описывает результат как «`@throws` заменены на модульные исключения», фактически заменены на
  `DomainExceptionInterface`. Перед переводом задачи в `done` формулировку стоит привести к
  фактической форме (интерфейс), иначе документ расходится с кодом. На код не влияет.
- **V-2.** В `Change History` файла задачи записи о доработке по ревью (`@throws` → интерфейс)
  нет, хотя доработка выполнена. Прошу строку-запись — иначе следующий читатель решит, что
  ветка пришла ровно в том виде, в каком её завернуло полное ревью.
- **V-3** (бухгалтерия, из §7 P-1). Статус задачи `in_progress`, `pr:` пуст, критерии приёмки
  R2–R4/S1–S2 в `todo/…:80-92` остаются `[ ]`, хотя DoD отмечен. К снятию перед PR.

### 11.5 Остаются открытыми (не были предметом доработки)

- **P-1** — изменения не закоммичены, `.make-check.json` указывает на `0427d3ae` (клейм-коммит без
  строк кода). После коммитов обязателен повторный `make check` (маркер пишется от `HEAD`):
  иначе `local-check-proof` отвергнет PR.
- **N-2, N-3, N-4** — ниты полного ревью, к доработке не заявлялись; блокерами не считаются.
- **P-2** — флейк `WatchSubagentScriptTest` в этот раз не воспроизвёлся; оставлен как наблюдение.

### 11.6 Вердикт верификации

**Апрув по N-1: замечание устранено полностью (6/6), аналогичных мест ветка не оставила.**
Правка выполнена в точном соответствии с `exception.md:25,40,104`: интерфейс вместо класса,
импорт на месте, семантика и сообщения не изменены, тесты/Psalm/PHPCS/Deptrac зелёные.

Блокеров по коду нет. Единственное, что отделяет ветку от PR, — процессные пункты P-1 и V-3
(коммиты Conventional Commits по модулям, повторный `make check`, задача → `done` с переносом в
`todo/done/`, затем PR от `prikotov-agent[bot]`). Код в этой итерации ревьювер **не правил**.

### 11.7 Ограничения верификации

- Проверялось рабочее дерево против `0427d3ae`, а не слитый коммит: после коммитов хеши устареют,
  содержание проверок — нет.
- Локальный PHP 8.5.13, CI закреплён на 8.4.1; в правке — только имена/докблоки, риска нет.
