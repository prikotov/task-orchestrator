# Ревью: закрытие остатков контракта исключений в Domain — фабрики ChainDefinition и VO трёх модулей

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend_puaro)
**Дата:** 2026-12-18
**Объект:** ветка `task/techdebt-domain-exceptions-leftovers`, база — `main`, HEAD `3a0f386d`
(docs-коммит постановки). Код — **незакоммиченные** правки рабочего дерева: 7 файлов `src/`
(+43/−33), 2 новых контракт-теста (136 строк), `.make-check.json`, файл задачи. PR не создан.
**Задача:** TASK-techdebt-domain-exceptions-leftovers
**Статус:** итерация 2 (2026-12-18 23:53 +07) — замечания N-1…N-4 и P-2 устранены, **апрув**
(см. [§11 «Верификационное ревью»](#11-верификационное-ревью-итерация-2)); вердикт §1 — история.

---

## 1. Вердикт

**Change Request.** *(снят итерацией 2 — см. [§11](#11-верификационное-ревью-итерация-2))*

Функционально ветка делает то, что просит постановка: **R1–R5 и S1 выполнены**, регрессий нет,
catch-контракты сохранены, scope соблюдён, безопасности не касается. Но апрув не выдаю из-за одного
замечания — **N-1**: в шести обновлённых строках `@throws` фабрик указан **класс**
`InvalidChainDefinitionException`, тогда как
[`exception.md`](../../../../docs/conventions/core-patterns/exception.md) в непрезентационных слоях
требует **интерфейс** (строки 25, 40, 104 нормы). Это ровно тот дефект, который в PR #595 был закрыт
как N-1 (6 VO-файлов); здесь он воспроизведён заново в фабриках — и прямо противоречит **S2**
постановки («PHPDoc классов/методов актуализирован по факту (**интерфейс в `@throws`**)»,
`todo/TASK-techdebt-domain-exceptions-leftovers.todo.md:75`). Правка механическая: 6 строк + 1 импорт
на файл.

Ниты N-2…N-4 (тесты не пинят новый тип исключения фабрик; PHPDoc класса-исключения и класса-фабрики
не актуализированы по факту; два неполных `@throws`) блокером не считаю, но N-2 и N-3 прошу закрыть
в этой же итерации: они дешёвые и относятся к R4/S2, которые в файле задачи уже отмечены `[x]`.
Процессные P-1/P-2 — обязательны до PR.

## 2. Метод и независимые прогоны

Статическое сопоставление diff с постановкой + собственные прогоны (нулевое доверие к отчёту
исполнителя). Локальный PHP — 8.5.13, CI-контур закреплён на 8.4.1 (см. §8).

| Проверка | Команда | Результат |
|---|---|---|
| Границы правки | `git status --short`, `git diff --stat` | 7 файлов `src/` + `.make-check.json` + файл задачи + 2 новых теста; `apps/`, `config/`, `docs/conventions/`, `depfile.yaml` не тронуты — scope соблюдён |
| Голые IAE в фабриках Domain | `grep -rn "new InvalidArgumentException" src/Module/*/Domain/Factory/` | **0** |
| Голые IAE во всём Domain | `grep -rn "new \\?\InvalidArgumentException" src/Module/*/Domain/` | **0** |
| База: 9 замен | `git grep -n "throw new InvalidArgumentException" HEAD -- 'src/Module/ChainDefinition/Domain/Factory/*.php'` | **9** (ChainStepFactory 5, ChainDefinitionFactory 4) — совпало с постановкой |
| Сообщения/условия не менялись | `git diff -U0 -- src/` без строк с именами исключений/`@throws`/`use` | только переносы строк PHPDoc-абзацев — ни одного изменения текста сообщения или условия |
| Catch-карта (src) | `grep -rn "catch (\\?InvalidArgumentException" src/` | **0** |
| Catch-карта (apps) | то же по `apps/` | **2**: `OrchestrateCommand.php:169`, `RunCommand.php:89` — оба вокруг резолва сложности (`try` ограничен вызовом `resolveComplexity()`), загрузка цепочек вне `try` |
| Catch/`instanceof` `DomainExceptionInterface` | `grep -rn "DomainExceptionInterface" src/ apps/ tests/` | в production-коде — **0** (только `implements`, `@throws` и тесты) → добавление интерфейса не расширяет ни один перехват |
| Целевые тесты (2 новых + 2 файла фабрик) | `vendor/bin/phpunit tests/Unit/Module/.../InvalidCommandProfileExceptionTest.php tests/Unit/Module/.../InvalidFallbackConfigExceptionTest.php tests/Unit/Domain/Factory/{ChainStepFactory,ChainDefinitionFactory}Test.php` | **OK (42 tests, 84 assertions)** |
| Полный PHPUnit | `vendor/bin/phpunit --no-coverage` | **OK, 2166 tests, 7487 assertions, 2 skipped** (3м53с) — цифра DoD подтверждена |
| PHPStan | `vendor/bin/phpstan analyse --no-progress` | **No errors** |
| Psalm | `vendor/bin/psalm --no-progress --no-cache` | **0 ошибок**, 178 info; по изменённым файлам info нет, кроме предсуществующих `Mixed*` в `FallbackConfigVo.php:74-88` (строки не тронуты) |
| Deptrac | `vendor/bin/deptrac analyse --config-file=depfile.yaml` | **0 violations, 0 warnings** — Domain → `Common\Exception` разрешена слоями |
| PHPCS | `make phpcs` (весь `src/ tests/ apps/console/tests/`) | **OK** |
| PHPMD | `make phpmd` (baseline) | **No violations** |
| Прочие гейты | `make md-links validate-todo validate-roles validate-language`, `coding-standard-verify`, `coding-standard-di-check` | md-links/validate-roles/verify/DI — OK; validate-todo — 3 warning в EPIC-файлах (не наш); validate-language — 20 warning-mode в `docs/releases` (предсуществующие, как и указано в DoD) |
| Подавления анализаторов в правках | `grep -n "psalm-suppress\|phpstan-ignore\|SuppressWarnings"` по изменённым файлам | **0** |

## 3. Трассировка требований постановки

| Требование | Статус | Доказательство (проверено мной) |
|---|---|---|
| **R1.** 9 голых IAE в фабриках → `InvalidChainDefinitionException`; `use IAE` удалён; `@throws` актуализирован | ✅ по заменам, ⚠️ по форме `@throws` | 9/9 заменены (`ChainStepFactory.php:63,107,113,152,158`, `ChainDefinitionFactory.php:69,105,148,154` в базе → сейчас соответственно 6 строк фабрик), импорты `InvalidArgumentException` удалены, `grep` пуст; сообщения идентичны базе. **Но** `@throws` теперь указывает класс — N-1 |
| **R2.** `InvalidCommandProfileException` и `InvalidFallbackConfigException` реализуют `DomainExceptionInterface`; родители и `ChainConfigExceptionInterface` сохранены | ✅ | `InvalidCommandProfileException.php:26`, `InvalidFallbackConfigException.php:25`: `extends InvalidArgumentException implements ...`; named constructors и сигнатуры не тронуты (diff — только докблок + объявление) |
| **R3.** `@throws` в трёх VO → интерфейсы | ✅ | `CommandProfileVo.php:117,146,185,233,252,365,395` — `DomainExceptionInterface` (7/7); `FallbackConfigVo.php:53` — `ChainConfigExceptionInterface`; `RepoSlugVo.php:44` — `DomainExceptionInterface`. Все три интерфейса реально реализуются бросаемыми классами — `@throws` правдив |
| **R4.** Анализ catch-сайтов; ни один перехват не расширен/потерян; тесты обновлены/добавлены | ✅ по анализу, ⚠️ по тестам | Карта в плане (файл задачи, §4) верна: расширений/потерь нет (см. §4); `ResolveSlotsQueryHandler.php:76` ловит класс — имя не менялось; `ValidateChainConfigQueryHandler.php:54,90` — `InvalidChainDefinitionException` **не** реализует `ChainConfigExceptionInterface`, перехват не расширился. Тесты фабрик не обновлены — N-2 |
| **R5.** `make check` зелёный | ✅ | Все компоненты `make check` прогнал сам (§2); полный набор 2166/7487/2 skipped |
| **S1.** Контракт-тесты двух исключений по образцу PR #595 | ✅ | `tests/Unit/Module/{AgentRunner,ChainDefinition}/Domain/Exception/*Test.php`: `#[CoversClass]`, `#[Test]`, strict types, ассерты содержательные (интерфейс / IAE-родитель / репрезентативный бросок VO с точным сообщением; для `InvalidFallbackConfigException` дополнительно — сохранение `ChainConfigExceptionInterface`) — заглушек нет |
| **S2.** PHPDoc актуализирован по факту (интерфейс в `@throws`) | ❌ частично | VO — да; фабрики — нет (N-1); PHPDoc класса `InvalidChainDefinitionException` и класса `ChainDefinitionFactory` по факту не актуализированы (N-3) |

Границы задачи соблюдены: `apps/` не тронут, конвенции не правились, иерархия наследования
(`\InvalidArgumentException` → SPL `\LogicException`) не менялась, новые категорийные интерфейсы
не вводились, `@techdebt`/`@todo` не требуются.

## 4. Catch-контракты: почему поведение не изменилось (проверка, а не доверие)

1. **Родители сохранены.** `InvalidChainDefinitionException.php:35`, `InvalidCommandProfileException.php:26`,
   `InvalidFallbackConfigException.php:25` — все три остаются потомками `\InvalidArgumentException`.
   Значит, `expectException(InvalidArgumentException::class)` в 12 местах фабричных тестов и оба CLI-catch
   остаются валидными — это подтверждено зелёным полным прогоном.
2. **Перехваты не расширены.** В `src/` и `apps/` **нет** ни одного `catch (DomainExceptionInterface)` и
   ни одного `instanceof DomainExceptionInterface` — добавление интерфейса двум исключениям не может
   «втянуть» их в чужой обработчик.
3. **Перехваты не сужены.** `ValidateChainConfigQueryHandler` ловит `ChainConfigExceptionInterface`;
   `InvalidChainDefinitionException` его **не** реализует — ровно как и голый IAE до правки, то есть
   поведение `validate-chain-config` на guard-ошибках фабрик не изменилось (падаем, а не отдаём
   `isValid: false`). Это важно зафиксировать: превращение класса в «config-исключение» было бы
   сменой контракта, и здесь этого осознанно не сделано.
4. **Текст ошибок идентичен** — `git diff` не содержит изменённых строк сообщений; CLI-вывод для
   пользователя не изменился ни на символ.
5. **Структурированные детали** (`slotName`, `occurrenceCount`, raw-входы `InvalidFixIterationsException`)
   не тронуты — трансляция в `ResolveSlotsFailedException::fromDomain()` продолжает работать.

Вывод: правки **поведенчески инертны**; риск регрессии — только через статический контракт `@throws`,
и именно там единственное блокирующее замечание.

## 5. Замечания

### N-1. `@throws` фабрик указывает класс, конвенция требует интерфейс (блокирующее, закрыть до апрува)

**Файлы и строки (рабочее дерево):**

- `src/Module/ChainDefinition/Domain/Factory/ChainStepFactory.php:45, 94, 140`
- `src/Module/ChainDefinition/Domain/Factory/ChainDefinitionFactory.php:56, 92, 126`

**Норма:** [`exception.md`](../../../../docs/conventions/core-patterns/exception.md):25 — «в `@throws`
phpDoc также указываем интерфейсы; отступление для Presentation — ниже»; :40 — «в остальных слоях —
только интерфейсы»; :104 — «В `catch` и `@throws` указывают **интерфейс, а не класс**». Domain — не
Presentation. Тот же вывод зафиксирован в Domain-примере
[`calculator.md`](../../../../docs/conventions/layers/domain/calculator.md):81 (`@throws DomainExceptionInterface`)
и реализован в PR #595 для 6 VO-файлов по замечанию N-1 того ревью.

Предупреждаю возражение: в `docs/conventions/principles/code-style.md:329-330,403` примеры `@throws`
показывают классы. Но нормативный текст `exception.md` говорит это трижды, Domain-пример конвенции —
интерфейс, а `AGENTS.md` ставит `Конвенции` выше примеров. Кроме того, **S2 постановки** прямо
требует «интерфейс в `@throws`» (`todo/…:75`), а исполнитель в плане (п. 5) отметил S2 выполненным.

**Что делать (механически):**

1. В шести строках заменить `@throws InvalidChainDefinitionException` на
   `@throws DomainExceptionInterface` (описание причины сохранить) и добавить
   `use TaskOrchestrator\Common\Exception\DomainExceptionInterface;` в оба файла. Deptrac это
   разрешает (проверено: 0 нарушений, слой `DomainException` уже собирает интерфейс).
2. **Рекомендую** в тех же докблоках привести к интерфейсам и предсуществующие строки
   `ChainDefinitionFactory.php:55, 91, 190` (`@throws InvalidFixIterationsException` →
   `@throws ChainConfigExceptionInterface`): файл уже тронут, а смесь «интерфейс + класс» в одном
   докблоке — небрежность. Если решено не делать сейчас — оформить техдолг-задачей и строкой в файле
   задачи (по [`review-functional.md`](../../../../docs/guide/review-functional.md) расхождение
   становится принятым решением только после оформления).

Альтернатива (оставить классы) допустима только как **осознанное отступление** с записью в файле
задачи и утверждением тимлида — молча оставлять нельзя, потому что это противоречит S2 и прецеденту
предыдущего ревью.

### N-2. Ни один тест не пинит новый тип исключения фабрик (нит, рекомендация — но прошу сделать)

`tests/Unit/Domain/Factory/ChainStepFactoryTest.php:95, 251, 264, 350, 363` и
`tests/Unit/Domain/Factory/ChainDefinitionFactoryTest.php:107, 120, 133, 155` — 9 ожиданий
`\InvalidArgumentException::class`, по одному на каждый из 9 guard-ов. Тесты остаются зелёными и
**до**, и **после** правки (потому что новый класс — потомок IAE): откат R1 не будет замечен ни одним
тестом. Это тот же класс риска, что N-2 прошлого ревью.

**Запрос (дёшево):** заменить в этих 9 местах ожидание на `InvalidChainDefinitionException::class`
(сообщения уже проверяются и совпадают). Это 9 однострочных правок; отдельного тестового файла не
нужно. Как альтернатива — один контракт-тест «`ChainStepFactory::createAgent('', …)` бросает
`InvalidChainDefinitionException` и реализует `DomainExceptionInterface`», но замена ожиданий
полезнее: она чинит все 9 мест сразу.

### N-3. PHPDoc класса `InvalidChainDefinitionException` и класса фабрики устарели по факту (нит, S2)

- `src/Module/ChainDefinition/Domain/Exception/InvalidChainDefinitionException.php:10` — «Выбрасывается
  VO модуля ChainDefinition» и перечень причин (`:12-17`) не включает новые фабричные guard-и;
- `:30-33` — абзац «Отличать от типизированных config-исключений **фабрик загрузки** … реализуют
  `ChainConfigExceptionInterface`» теперь читается двусмысленно: этот же класс стал фабричным, но
  интерфейса не реализует. Это ровно та «развилка», которую просил зафиксировать N-4 прошлого ревью;
- `src/Module/ChainDefinition/Domain/Factory/ChainDefinitionFactory.php:29-35` — сказано только про
  `InvalidFixIterationsException`, второй бросаемый тип не упомянут.

**Запрос:** добавить в PHPDoc класса причины фабричного уровня (нет шагов; пустые role/command/label;
нет фасилитатора/участников) и одну фразу: «`ChainConfigExceptionInterface` намеренно не реализуется:
`ValidateChainConfigQueryHandler` такие ошибки не перехватывает — поведение сохранено от прежнего
голого IAE»; в PHPDoc фабрики — упомянуть оба исключения. Документация — часть публичного контракта
исключения, а S2 в задаче отмечен выполненным.

### N-4. Два неполных `@throws` в затронутых файлах VO (нит)

- `src/Module/GitIdentity/Domain/ValueObject/RepoSlugVo.php:24-39` — публичный конструктор бросает
  `InvalidConfigurationException`, но `@throws` у него нет вовсе (метод `createFromString` в том же
  файле — с `@throws`, а конструктор — без). Ветка трогала файл как раз ради формы `@throws`.
- `src/Module/ChainDefinition/Domain/ValueObject/FallbackConfigVo.php:53-54` — перечень причин:
  «пустой элемент цепочки, не-строковый аргумент команды или конфликт `$commands/$command`» — пропущен
  четвёртый случай `nonListCommand` («элемент цепочки — не массив»), который бросается в `:73`.

Оба пункта предсуществующие, но строки уже правились — логично добить одной строкой каждый в этой же
итерации.

## 6. Процессные пункты до PR (не код, но без них PR не пройдёт)

- **P-1 (обязательно).** Правки **не закоммичены**, `.make-check.json` ссылается на `3a0f386d` —
  docs-коммит, в котором **нет ни строки кода**. `make check` пишет маркер от `HEAD` (`Makefile:126`),
  а `bin/local-check-proof` сравнивает маркер с `HEAD^`: после коммитов нужно **заново** прогнать
  `make check` и закоммитить маркер **последним** коммитом PR, иначе CI-джоба `local-check` (и
  pre-push хук) отвергнут PR.
- **P-2 (обязательно перед `done`).** Файл задачи расходится с кодом и с регламентом:
  `todo/…:18` `reviewer:` пуст, `:22` `pr:` пуст, `:23` `status: in_progress`, чекбоксы R1–R5/S1–S2
  (`:67-75`) не отмечены, хотя DoD (§5) отмечен, в `Change History` (`:145`) нет записи о реализации.
  Отдельно: §0 «Ожидаемый результат» (`:40`) обещает «**все** доменные исключения модулей реализуют
  `DomainExceptionInterface`» — это шире R2 и противоречит Out of Scope. Факт: в `src/` 14 классов
  исключений без `implements` в объявлении, из них 2 наследуют интерфейс от `GitIdentityException`,
  остальные **12** не реализуют ни одного проектного интерфейса (например, `AgentRoleException`,
  `AgentException`, `OrchestratorException`, `ResolveSlotsFailedException`), а
  `InvalidFixIterationsException`/`CommandSlotResolutionFailedException` — только
  `ChainConfigExceptionInterface`. Формулировку §0 нужно привести к фактическому результату R2, иначе
  задача уйдёт в `done` с ложным обещанием (аналог V-1 прошлого ревью).

## 7. Наблюдения вне scope (вход в техдолг, замечаниями не считаю)

- **O-1.** После ветки в `src/` осталось **58** голых `new InvalidArgumentException` — в
  `Infrastructure/` (раннеры pi/codex, `YamlChainLoaderService`, `YamlConnectivityRoleTargetProviderService`)
  и в `Application/` (`RunRoleStartupCheckCommandHandler.php:32,83,96` — Application-слой бросает SPL
  IAE, что конвенцией не разрешено). Вне границ задачи (только Domain), но кандидат в техдолг.
- **O-2.** Асимметрия config-исключений ChainDefinition: `InvalidFallbackConfigException` теперь
  реализует и `ChainConfigExceptionInterface`, и `DomainExceptionInterface`, а его соседи
  `InvalidFixIterationsException.php:28` и `CommandSlotResolutionFailedException.php:27` — только
  маркерный интерфейс. Поведение не ломается, но «каждое проектное исключение реализует категорийный
  интерфейс» в модуле выполнено частично — кандидат в техдолг либо в осознанно зафиксированное решение.
- **O-3.** `ResolveSlotsFailedException` (`src/Module/AgentRunner/Application/Exception/…:22`) —
  Application-граница модуля, в который транслируется `InvalidCommandProfileException`, — не реализует
  ни одного проектного интерфейса. Прямо смежно с этой задачей, но вне её scope.
- **O-4.** `\LogicException` в VO (`ChainStepVo.php:313,331`, `CommandProfileResolvePlanItemVo.php:57,69`,
  `ChainDefinitionVo.php:379` и др.) сознательно оставлены (Won't Have) — статус не менялся.
- **O-5.** Предсуществующий битый суффикс ссылки `core_patterns` остался в двух затронутых веткой
  файлах: `ChainStepFactory.php:24`, `ChainDefinitionFactory.php:39` (известный кандидат техдолга из
  `RETRO-ROADMAP.md:447`; `make md-links` PHPDoc не проверяет).

## 8. Ограничения ревью

- Проверялось **рабочее дерево** против `main`/HEAD `3a0f386d`, а не слитый коммит: после коммитов
  хеши в отчёте устареют, содержание правок — нет.
- Локальный PHP 8.5.13, CI закреплён на 8.4.1: в диффе только имена исключений, докблоки и тесты —
  языкового риска нет.
- Полный PHPUnit шёл 3м53с в один поток; два skip — предсуществующие (не связаны с веткой).
- Интеграционные сценарии вне окна catch-карты (§4) отдельно не переигрывал — их покрывает полный
  PHPUnit, PHPStan, Psalm и Deptrac.

## 9. Чек-лист функционального ревью

- [x] Изменения сопоставлены с постановкой и критериями приёмки — R1–R5, S1–S2 трассированы (§3)
- [x] Отклонений без оформления, кроме N-1 (требует правки либо оформления отступления)
- [x] Уязвимостей нет; секретов в коде/сообщениях нет (сообщения — только имена цепочек/ролей/runner'ов)
- [x] Строгие типы, `declare(strict_types=1)`, мёртвого кода, магических чисел и N+1 в правках нет
- [x] Именование/структура — по Конвенциям, кроме формы `@throws` в фабриках (N-1)
- [x] Подавлений анализаторов в правках нет
- [x] Тесты по конвенциям, заглушек нет; риск непокрытой регрессии R1 — N-2

## 10. Источники

- Постановка: `todo/TASK-techdebt-domain-exceptions-leftovers.todo.md`
- Нормы: [`exception.md`](../../../../docs/conventions/core-patterns/exception.md),
  [`value-object.md`](../../../../docs/conventions/core-patterns/value-object.md),
  [`factory.md`](../../../../docs/conventions/core-patterns/factory.md),
  [`calculator.md`](../../../../docs/conventions/layers/domain/calculator.md)
- Правила трека: [`review-functional.md`](../../../../docs/guide/review-functional.md)
- Прецедент: `docs/agents/reports/code-reviewer-backend/2026-12-18_21-22_vo-exceptions-domain-contract-review.md`
  (N-1 — `@throws` интерфейсом; N-4 — развилка `InvalidChainDefinitionException` ↔ `ChainConfigExceptionInterface`)
- Внешние источники не использовались.

## 11. Верификационное ревью (итерация 2)

**Дата:** 2026-12-18 23:53 (+07). **Объект:** то же рабочее дерево ветки
`task/techdebt-domain-exceptions-leftovers`, HEAD по-прежнему `3a0f386d` (код не закоммичен).
**Объём:** только устранение N-1…N-4 и P-2 из §5–§6 — повторного полного ревью не делал.
Вне объёма итерации: наблюдения O-1…O-5 (§7) и процессный P-1 (§6).

### 11.1. Результат по замечаниям

| Замечание | Что просил | Факт в дереве | Статус |
|---|---|---|---|
| **N-1** `@throws` фабрик классом | 6 строк → интерфейс + импорт; рекомендовано добить 3 предсуществующие строки `InvalidFixIterationsException` | `ChainStepFactory.php:46,95,141` — `DomainExceptionInterface`; `ChainDefinitionFactory.php:63,99,133` — `DomainExceptionInterface`; предсуществующие `:62,98,197` — `ChainConfigExceptionInterface`; импорты на месте, `use InvalidArgumentException` в фабриках нет, голых `new InvalidArgumentException` в `Domain/Factory/` — 0 | ✅ устранено |
| **N-2** тесты не пинят новый тип | 9 ожиданий → `InvalidChainDefinitionException::class` | `ChainStepFactoryTest.php:96,252,265,351,364` + `ChainDefinitionFactoryTest.php:108,121,134,156` — точный класс, сообщения сохранены. Оставшиеся 4 `\InvalidArgumentException` в `ChainDefinitionFactoryTest:186,210,230,266` относятся к `InvalidFixIterationsException` (родитель IAE сознательно не менялся) — правка не требовалась | ✅ устранено |
| **N-3** PHPDoc класса и фабрики устарели | перечислить фабричные guard-и + зафиксировать развилку `ChainConfigExceptionInterface`; в PHPDoc фабрики — оба типа | `InvalidChainDefinitionException.php:10-21` — фабричные guard-и с ссылками на обе фабрики; `:34-41` — «стал фабричным, но `ChainConfigExceptionInterface` намеренно не реализует: `ValidateChainConfigQueryHandler` такие ошибки не перехватывает … fail-fast, а не `isValid: false`». Утверждение проверено: обработчик ловит только `ChainConfigExceptionInterface` (`ValidateChainConfigQueryHandler.php:54,90`), класс его не реализует. `ChainDefinitionFactory.php:31-38` — оба бросаемых типа | ✅ устранено |
| **N-4** неполные `@throws` в VO | `@throws` конструктора `RepoSlugVo`; причина `nonListCommand` в `FallbackConfigVo` | `RepoSlugVo.php:25` — `@throws DomainExceptionInterface` у конструктора (правдив: `InvalidConfigurationException extends GitIdentityException implements DomainExceptionInterface`); `FallbackConfigVo.php:53-56` — 4 причины, включая «элемент цепочки не-массив (nonListCommand)» | ✅ устранено |
| **P-2** файл задачи расходится с кодом и регламентом | §0 привести к факту; чекбоксы; запись в Change History | §0 «Ожидаемый результат» сузил обещание до R2 и границ; R1–R5/S1–S2 отмечены `[x]`; план заполнен (catch-карта + выбор интерфейсов); DoD с фактическими числами; Change History — запись от 16:36:22 | ✅ закрыто по существу |

Проверка правдивости новых `@throws` (не только формы): все 19 строк `@throws` в восьми
затронутых файлах указывают интерфейс, и каждый из двух интерфейсов реально реализуется
фактически бросаемыми классами — `DomainExceptionInterface` (`InvalidChainDefinitionException`,
`InvalidCommandProfileException`, `InvalidConfigurationException`),
`ChainConfigExceptionInterface` (`InvalidFallbackConfigException`, `InvalidFixIterationsException`).
Транзитивные броски из фабрик (`ChainStepVo`, `StaticChainDefinitionVo`,
`ConditionalChainDefinitionVo`, `DynamicChainDefinitionVo`, `PromptConfigurationVo`, `BudgetVo`)
— тоже `InvalidChainDefinitionException`; `\LogicException` в этих VO остался только в геттере
`ChainDefinitionVo::getPromptConfiguration()` и конвертерах шага, из фабричного пути недостижим.
Форма соответствует [`exception.md`](../../../../docs/conventions/core-patterns/exception.md):25,40,104.

**Поля процесса в файле задачи:** `reviewer:` пуст, `pr:` пуст, `status: in_progress`.
Расхождением с кодом не считаю: PR не создан, задача не переведена в `done`; `reviewer` —
необязательное поле ([`todo/AGENTS.md`](../../../../todo/AGENTS.md):34), `make validate-todo`
файл проходит. Заполнить при переходе в `done`/создании PR.

### 11.2. Независимые прогоны (итерация 2, нулевое доверие к отчёту исполнителя)

| Проверка | Команда | Результат |
|---|---|---|
| Целевые тесты (2 файла фабрик + 2 контракт-теста) | `vendor/bin/phpunit` по 4 файлам | **OK (42 tests, 84 assertions)** |
| Полный PHPUnit | `vendor/bin/phpunit --no-coverage` | **OK, 2166 tests, 7487 assertions, 2 skipped** — цифры DoD подтверждены |
| PHPStan | `vendor/bin/phpstan analyse` по 8 изменённым файлам | **No errors** |
| Psalm | `vendor/bin/psalm` по изменённым файлам и точечно | **No errors**, `100%` типизация |
| PHPCS | `vendor/bin/phpcs` по 8 файлам `src/` + 4 тестам | **OK** |
| PHPMD | `vendor/bin/phpmd analyze` по затронутым каталогам (baseline) | **No violations** |
| Deptrac | `vendor/bin/deptrac analyse --config-file=depfile.yaml` | **0 violations, 0 warnings** (Domain → `Common\Exception` легальна) |
| Задача/ссылки | `make validate-todo`, `make md-links` | файл задачи ✓ (0 ошибок), md-links — все 574 файла валидны |
| Подавления анализаторов в правках | `grep` по 8 изменённым файлам | **0** |
| Голые IAE в фабриках / расширение `catch (DomainExceptionInterface)` | `grep` по `src/Module/*/Domain/Factory/`, `src/`, `apps/` | **0** / **0** — перехваты не расширены |

### 11.3. Остаточные ниты (не блокируют, отдельной задачи не требуют)

- **V-1 (косметика).** `ChainDefinitionFactory.php:32-33` использует FQCN в `{@see}`
  (`\TaskOrchestrator\Common\Exception\DomainExceptionInterface`), хотя интерфейс импортирован
  строкой 7; [`code-style.md`](../../../../docs/conventions/principles/code-style.md):322 показывает
  короткое имя. Сократить при следующем касании файла. Нарушением не считаю: PHPCS/PHPStan молчат,
  FQCN в `{@see}` — предсуществующая практика файла.
- **V-2 (процесс, до коммита).** Два новых контракт-теста
  (`tests/Unit/Module/AgentRunner/Domain/Exception/InvalidCommandProfileExceptionTest.php`,
  `tests/Unit/Module/ChainDefinition/Domain/Exception/InvalidFallbackConfigExceptionTest.php`)
  и этот отчёт ревью — **untracked**. Их нужно добавить явно (`git add`): `git commit -a`
  их пропустит, и PR уйдёт без S1-тестов.
- **V-3 (напоминание P-1, вне объёма итерации).** Код всё ещё не закоммичен, маркер
  `.make-check.json` ссылается на `3a0f386d` — docs-коммит без кода. Перед пушем: закоммитить
  код, затем **заново** прогнать `make check` и закоммитить маркер последним коммитом, иначе
  `bin/local-check-proof` (CI `local-check` и pre-push хук) сравнит маркер с `HEAD^` и отвергнет PR.

### 11.4. Вердикт итерации 2

**Апрув — Change Request снят.** Все пять замечаний (N-1, N-2, N-3, N-4, P-2) устранены по
существу, а не формально: интерфейсы в `@throws` правдивы и проверены по объявлениям классов,
9 guard-ов фабрик запинены точным классом, PHPDoc фиксирует развилку
`InvalidChainDefinitionException` ↔ `ChainConfigExceptionInterface`, §0 задачи больше не обещает
лишнего. Новых блокирующих замечаний доработка не внесла; поведение осталось инертным
(изменены только докблоки и ожидания тестов), полный набор тестов и статические анализаторы
зелёные.

**Условия для открытия PR (не код, организационные):** закрыть V-2 (`git add` новых тестов и
отчёта) и V-3 (маркер `make check` последним коммитом). Дальше — PR от имени
`prikotov-agent[bot]` по безопасному HTTPS-рецепту.
