# Ревью: убрать голые `\RuntimeException` в Infrastructure и Component (25 мест, 11 файлов)

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend_puaro)
**Дата:** 2026-12-19
**Объект:** ветка `task/techdebt-infrastructure-runtime-exceptions`, HEAD `09e93821` (клейм-коммит задачи),
изменения — **незакоммиченные** в рабочем дереве: 16 изменённых файлов (+163/−64 в `src/` и `tests/`,
плюс `.make-check.json` и файл задачи) и 24 новых PHP-файла (19 в `src/`, 5 контракт-тестов)
**Задача:** TASK-techdebt-infrastructure-runtime-exceptions

---

## 1. Вердикт

**Апрув по функциональным критериям.** R1–R5 и S1–S2 выполнены, регрессий не найдено,
catch-контракты сохранены, сообщения не изменились, тесты содержательные (не заглушки),
scope соблюдён, безопасности не касается.

Блокирующих замечаний по коду нет. Ниже: 4 нита (N-1…N-4, один из них опциональный),
2 процедурных условия **до открытия PR** (P-1, P-2) и 5 наблюдений вне scope (OBS-1…OBS-5).

| # | Замечание | Уровень | Действие |
| :-- | :--- | :--- | :--- |
| N-1 | `src/Module/ChainDefinition/Domain/Service/Chain/ResolveYamlDynamicPromptsServiceInterface.php:35` — `@throws \RuntimeException` в контракте изменённого сервиса; реализация теперь объявляет `@throws InfrastructureExceptionInterface` (`ResolveYamlDynamicPromptsService.php:76`). Контракт и реализация описывают один и тот же бросок по-разному, и форма контракта нарушает `exception.md` («в `@throws` указываем интерфейсы») | нит | закрыть одной строкой в этом PR (`\RuntimeException` → `InfrastructureExceptionInterface`; интерфейс лежит в общем `Common\Exception`, доступен всем слоям) **или** оформить техдолг-заметкой |
| N-2 | Новый тип не объявлен в `@throws` **публичного** контракта — документирован только приватный помощник (асимметрия): `JsonlAuditLogger.php:36,47,60,95` (документирован приватный `append()` `:124`), `JsonlAuditLoggerService.php:34,45,58,88` (приватный `append()` `:115`), `ResolveYamlDynamicPromptsService.php:50` (приватный `readFile()` `:76`), `PiJsonlParser.php:75` (приватный `getTextDeltaFallbackStream()` `:385` — без `@throws` вовсе) | нит | добавить `@throws InfrastructureExceptionInterface` на 11 публичных методов (по одной строке) — либо осознанно оставить, зафиксировав решение |
| N-3 | `src/Module/AgentRunner/Infrastructure/Service/Lifecycle/RunAgentProcessLifecycleService.php:209` — устаревший `@throws RuntimeException` («при ошибке запуска моста»), хотя `HttpsProxyBridge::start()` теперь объявляет `@throws InfrastructureExceptionInterface`; `createBridgeIfNeeded()` (`:128`, интерфейс `RunAgentProcessLifecycleServiceInterface.php:65`) вообще без `@throws`, хотя бросок пробрасывается через него | нит | синхронизировать аннотации с новым контрактом моста |
| N-4 | `tests/Unit/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverServiceTest.php:162-179` — тест-замок не проверяет `getPrevious()`, то есть сквозное сохранение `previous` при оборачивании (R3) подтверждено только юнит-тестом класса исключения | нит (опционально) | добавить 2-строчный `try/catch` с `assertInstanceOf(CommandSlotResolutionFailedException::class, $e->getPrevious())` |
| P-1 | Файл задачи: `status: in_progress`, `completed:` пуст, файл лежит в `todo/` | процедурное, **до PR** | по AGENTS.md («после зелёного CI и до запроса апрува») — перевести `status: done`, заполнить `completed:`, перенести в `todo/done/`, обновить ссылки |
| P-2 | `.make-check.json` указывает на `09e93821` = текущий HEAD (клейм-коммит задачи) | процедурное, **до PR** | после кодового коммита перезапустить `make check` и закоммитить маркер **последним** коммитом: `bin/local-check-proof:37-41` сравнивает поле `commit` с `HEAD^`, сейчас маркер станет устаревшим сразу после коммита кода |
| OBS-1 | `ConnectivityCommandProfileException` реализует новый общий `ConfigurationExceptionInterface`, но **не** реализует существующий модульный `ChainConfigExceptionInterface` (`src/Module/ChainDefinition/Domain/Exception/ChainConfigExceptionInterface.php:16`), хотя оборачиваемое им `CommandSlotResolutionFailedException` этот интерфейс реализует — в одном модуле теперь две категории конфигурационных ошибок | наблюдение | поведение не меняется (оба варианта не перехватывались и раньше), блокировки нет; рекомендуется либо реализовать оба интерфейса, либо зафиксировать решение строкой в файле задачи |
| OBS-2 | `AgentRunErrorException` нигде не бросается — используется как носитель текста ошибки для метрик/лога (`RetryingAgentRunnerService.php:81-84`); чек-лист `exception.md` предупреждает «исключение не используется для управления потоком выполнения» | наблюдение, вне scope | сохранять статус-кво в этом PR (смена на строку меняла бы логику, что запрещено Won't Have); кандидат в отдельную техдолг-задачу |
| OBS-3 | `DynamicLoop\Infrastructure\Exception\AuditLogException` и `ChainExecution\Infrastructure\Exception\AuditLogException` — два класса-близнеца (тело и PHPDoc идентичны) | наблюдение | соответствует конвенции «частные исключения — в своём модуле»; держать синхронно, объединять в общий класс не нужно |
| OBS-4 | `src/Exception/InfrastructureExceptionInterface.php:19-21` — PHPDoc общего namespace ссылается на конкретный модульный класс (`DynamicLoop\...\ChainSessionException` как «пример дерева»); у `DomainExceptionInterface` такой ссылки нет | нит-док | заменить пример на нейтральный (модуль не должен протекать в описание общего контракта) |
| OBS-5 | 8 из 16 листовых классов имеют конструктор, который только делегирует `$message` родителю | наблюдение | стилистика; допустимо (явный узкий контракт «только сообщение»), действий не требуется |

---

## 2. Метод и независимые прогоны

Нулевое доверие к отчёту исполнителя: всё, что заявлено в §4–§6 файла задачи, перепроверено
собственными командами. Локальный PHP — 8.5.13 (CI-контур проекта закреплён на 8.4.1 — расхождение
предсуществующее и не связано с веткой).

| Проверка | Команда | Результат |
| :--- | :--- | :--- |
| Полнота замены (до) | `git grep -nE "new (\\?RuntimeException)" 09e93821 -- 'src/*.php'` | **25** вхождений в 11 файлах — точно совпало с постановкой |
| Полнота замены (после) | `grep -rnE "new (\\?RuntimeException)" src/ --include=*.php` | **0** — ни одного голого `RuntimeException` во всём `src/` |
| Один-к-одному | подсчёт `throw new <ProjectException>` по 11 файлам против `git grep -c "new RuntimeException" 09e93821:<файл>` | 5/4/3/2/2/2/2/2/1/1/1 → **5/4/3/2/2/2/2/2/1/1/1** — ни один бросок не потерян и не добавлен |
| Отсутствие скрытых правок логики | `git diff -U0 -- src/` с фильтром строк, не относящихся к исключениям/PHPDoc | пусто, кроме переноса строки `sprintf('Module must implement %s interface', …)` внутрь класса исключения и замены `previous: $e` → `$e` (поведение идентично) |
| Catch-карта | `grep -rn "catch (RuntimeException" src/ apps/` | **0** — карта R1 верна: сужения перехватов нет |
| Catch-карта (продолжение) | `grep -rn "catch (\\Exception"`; `grep -rn "catch (\\Throwable" \| wc -l` | `\Exception` — **0**; `\Throwable` — **11** (совпадает с картой в задаче) — новые типы внутри `\Throwable`, поведение сохранено |
| PHPUnit (полный) | `vendor/bin/phpunit` | ✅ `Tests: 2181, Assertions: 7543, Skipped: 2` — совпадает с заявленным |
| PHPStan | `vendor/bin/phpstan analyse --no-progress` | ✅ `[OK] No errors` |
| Psalm | `vendor/bin/psalm --no-cache --no-progress` | ✅ exit 0, ошибок нет; baseline не менялся |
| PHPMD | `vendor/bin/phpmd analyze src --ruleset=phpmd.xml --baseline-file=phpmd.baseline.xml` | ✅ exit 0; baseline не менялся |
| PHPCS | `vendor/bin/phpcs --standard=phpcs.xml.dist -n src/ tests/ apps/console/tests/` | ✅ exit 0 |
| Deptrac | `vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress` | ✅ `Violations 0`, `Uncovered 269`, `Allowed 1964`, `Errors 0` |
| Пакет стандарта | `vendor/bin/coding-standard-verify`; `coding-standard-di-check` | ✅ OK; OK (DI-check корректно пропущен) |
| Задачи/ссылки/локализация | `php vendor/bin/todo-md validate todo --exclude=backlog,cancelled,done`; `make md-links`; `vendor/bin/validate-language` | ✅ 17 файлов, 0 ошибок, 3 warning (EPIC-файлы, не наши); md-links зелёный; язык — 20 файлов в warning mode (предсуществующие `docs/releases`) |
| Новые подавления анализаторов | `git status` по `psalm-baseline.xml`, `phpmd.baseline.xml`; grep по новым файлам | **нет** — ни одного нового `@phpstan-ignore`/`@psalm-suppress`/baseline-элемента |

---

## 3. Трассировка требований постановки

| Требование | Статус | Доказательство (проверено мной) |
| :--- | :--- | :--- |
| **R1.** Классификация 25 мест + карта catch-сайтов + решение по иерархии до правок | ✅ | §4 файла задачи: таблица категорий (Infrastructure 19 / Configuration 6 — арифметика сходится: 8+6+3+2 = 19 и 2+2+2 = 6, итого 25), карта перехватов (`catch (RuntimeException)` — 0, `catch (\Throwable)` — 11), решение по иерархии (общие marker-интерфейсы + модульные деревья + правило «runtime для I/O, logic для инвариантов»). Карту перехватов перепроверил независимо — верна. Замечание к полноте: нумерация #1…#25 в таблице не расшифрована отдельным списком; при сверке по файлам неоднозначностей не возникло |
| **R2.** Все 25 заменены на проектные типизированные исключения с интерфейсом категории; `@throws` — интерфейс | ✅ с нитом | 25 → 25 (таблица §2). Все 17 классов реализуют `InfrastructureExceptionInterface` или `ConfigurationExceptionInterface`; `@throws` в изменённых файлах указывает интерфейсы. Ниты N-1…N-3 — про места, где документирован непубличный помощник вместо публичного метода, и про два устаревших `@throws` в контрактах потребителей/интерфейсах |
| **R3.** Catch-контракты сохранены, `previous` сохранён | ✅ | `catch (RuntimeException`/`catch (\Exception` в `src/`+`apps/` — 0; 11 перехватов `\Throwable` совместимы. Родители новых классов остаются в ветке `RuntimeException` (11 классов) или `LogicException` (6 классов) — оба `Throwable`. Проверил ключевые пути: `ValidateConnectivityCommand.php:60` (`catch (\Throwable)` → `$io->error()` + `FAILURE`) и `RunRoleStartupCheckCommandHandler.php:44` (бросок вне `try` — прокидывается как раньше); Symfony `Compiler::compile()` перебрасывает исключение без обёртки (прочитал `vendor/symfony/dependency-injection/Compiler/Compiler.php:69-96`) — смена родителя на `LogicException` не меняет ни тип на выходе, ни код завершения CLI (`getCode() === 0` → 1 в обоих случаях). `previous` передаётся в `ConnectivityCommandProfileException.php:36` и заперт тестом `ChainDefinitionInfrastructureExceptionsTest.php:66` |
| **R4.** Тесты: контракт-тест на каждый класс + актуализация ожиданий | ✅ | 5 новых тестовых файлов покрывают все 17 классов (`#[CoversClass]` на каждый), 21 тест-метод; 4 существующих ожидания `\RuntimeException` заменены на конкретные типы; в логгер ChainExecution **добавлен** отсутствовавший failure-тест (`JsonlAuditLoggerTest.php:152-167`) |
| **R5.** `make check` зелёный | ✅ | Независимый прогон всех составляющих — см. §2 (PHPUnit 2181/7543, PHPStan, Psalm, PHPMD, PHPCS, Deptrac, coding-standard, md-links, validate-todo/roles/language) |
| **S1.** Сообщения сохранены дословно | ✅ | Сверил построчно каждый из 25 бросоков со старой версией файлов (`git show 09e93821:<файл>`): тексты совпадают символ-в-символ, включая `sprintf('Module must implement %s interface', ModuleInterface::class)`, `'No active session. Call startSession() first.'` (2 места), `'Invalid complexity value in session.json of %s: expected integer 0-5 (C0-C5).'`. Дополнительно тексты заперты `assertSame` в контракт-тестах |
| **S2.** PHPDoc новых классов с обоснованием родителя/категории | ✅ | У всех 17 классов и 2 интерфейсов есть развёрнутый PHPDoc: категория, родитель и причина выбора («runtime для I/O, logic для инвариантов», ревью PR #590), ссылка на `exception.md` — как в прецеденте `GitIdentityException` (#595) |

---

## 4. Аудит классификации 25 мест (Infrastructure vs Configuration)

Проверял каждое место по семантике броска и по родителю. Нумерация — по порядку файлов постановки.

| # | Место (строка до правки) | Новый класс | Категория / родитель | Вердикт |
| :-- | :--- | :--- | :--- | :--- |
| 1 | `ChainSessionWriter:212` — каталог сессии отсутствует | `SessionNotFoundException` | Infra / `RuntimeException` | ✅ состояние файловой системы — окружение. Спорно в теории (`NotFoundException` — «клиент запросил несуществующие данные»), но вход приходит из конфигурации resume, а не из запроса клиента; прежний тип — `RuntimeException`, поведение сохранено |
| 2 | `ChainSessionWriter:218` — `session.json` не декодируется | `InvalidSessionDataException` | Infra / `RuntimeException` | ✅ повреждённый артефакт на диске |
| 3 | `ChainSessionWriter:232` — `complexity` вне 0–5 | `InvalidSessionDataException` | Infra / `RuntimeException` | ✅ та же природа (недостоверное восстановленное состояние) |
| 4 | `ChainSessionWriter:306` — `assertActiveSession()` | `NoActiveSessionException` | Infra / `RuntimeException` | ✅ с оговоркой: это нарушение протокола использования, не I/O; PHPDoc честно фиксирует «нарушен протокол использования session-writer». Ни одна категория конвенции не подходит точнее, менять на `LogicException` значило бы переклассифицировать семейство — принимаю |
| 5 | `ChainSessionWriter:397` — `writeSessionJson()` без complexity | `NoActiveSessionException` | Infra / `RuntimeException` | ✅ тот же инвариант, тот же текст сообщения |
| 6-8 | `ChainSessionFileStorage:23,33,45` — mkdir/write/read | `SessionFileStorageException` | Infra / `RuntimeException` | ✅ чистый I/O |
| 9-10 | `JsonlAuditLogger:127,137` — mkdir/append | `AuditLogException` | Infra / `RuntimeException` | ✅ I/O, fail-fast осознан |
| 11-12 | `JsonlAuditLoggerService:118,128` — mkdir/append | `AuditLogException` | Infra / `RuntimeException` | ✅ то же в модуле ChainExecution (отдельный класс — по конвенции) |
| 13-14 | `HttpsProxyBridge:144,161` — `proc_open` false / нет `PORT:` | `ProxyBridgeStartFailedException` | Infra / `RuntimeException` | ✅ внешний процесс |
| 15 | `PiJsonlParser:396` — `fopen('php://temp')` вернул false | `StreamCreationFailedException` | Infra / `RuntimeException` | ✅ окружение (поток), не дефект данных |
| 16 | `RetryingAgentRunnerService:81` — error-result внешнего агента | `AgentRunErrorException` | Infra / `RuntimeException` | ✅ по категории (ошибка внешнего сервиса); по существу — носитель сообщения, см. OBS-2 |
| 17 | `ResolveYamlDynamicPromptsService:80` — `file_get_contents` false | `PromptFileReadException` | Infra / `RuntimeException` | ✅ I/O |
| 18-19 | `ProductionLikeConnectivityCommandResolverService:146,155` — дубль слота финального промпта | `ConnectivityCommandProfileException` | **Config** / `LogicException` | ✅ конфигурация цепочек, детерминированный fail-fast; родитель-«logic» согласуется с оборачиваемым `CommandSlotResolutionFailedException` (`\InvalidArgumentException`); `previous` сохранён |
| 20-21 | `ProductionLikeConnectivityCommandResolverService:177,185` — `tempnam`/`file_put_contents` | `TempPromptFileException` | Infra / `RuntimeException` | ✅ I/O |
| 22-23 | `ModuleKernelTrait:48,53` — класса нет / не реализует `ModuleInterface` | `ModuleClassNotFoundException`, `InvalidModuleClassException` | **Config** / `LogicException` | ✅ реестр модулей — конфигурация; ошибка детерминирована, перезапуск не помогает |
| 24-25 | `TwigCompilerPass:39,43` — дубликат пути/namespace | `DuplicateTemplatePathException`, `DuplicateTemplateNamespaceException` | **Config** / `LogicException` | ✅ инвариант регистрации модуля, обнаруживается на компиляции контейнера |

**Итог:** ни одной классификации, которую я бы переклассифицировал как ошибочную. Две спорные
(№1 и №4) обоснованы в PHPDoc и не меняют поведения; отдельно отмечу, что решение
«6 мест → `ConfigurationExceptionInterface` + `LogicException`» — единственное место, где меняется
**родитель** (`RuntimeException` → `LogicException`). Проверил, что оно не ломает ни один перехват
и ни один код завершения CLI.

---

## 5. Иерархия и имена: сверка с `exception.md`

| Требование конвенции | Факт | Вердикт |
| :--- | :--- | :--- |
| Общие интерфейсы категорий — в `{ProjectName}\Common\Exception`, без подкаталога категории | `src/Exception/InfrastructureExceptionInterface.php`, `src/Exception/ConfigurationExceptionInterface.php` (namespace `TaskOrchestrator\Common\Exception`) | ✅ |
| Marker-интерфейс без членов, `extends \Throwable` | оба интерфейса пустые, `extends \Throwable` | ✅ (симметрично `DomainExceptionInterface` из #595) |
| Частные исключения — в своём модуле, в соответствующем слое | `Common\Module\{Module}\Infrastructure\Exception\…` для 12 классов, `Common\Component\ModuleSystem\Exception\…` для 4 | ✅; для `Component` конвенция отдельного пути не задаёт — вложенность внутри компонента корректна (компонент переносим, исключения приватны) |
| Имя заканчивается на `Exception` и отражает причину | все 17 — да (`SessionNotFoundException`, `ProxyBridgeStartFailedException`, `DuplicateTemplateNamespaceException`, …) | ✅; `ChainSessionException` — базовое имя дерева, прецедент `GitIdentityException` |
| Исключения сторонних библиотек оборачиваются с `previous` | `ConnectivityCommandProfileException` оборачивает `CommandSlotResolutionFailedException` и сохраняет `previous` | ✅ |
| Слои не выбрасывают исключения чужих слоёв | Infrastructure/Component бросают только свои классы + общий `Common\Exception` | ✅ |
| `final` у листовых, не-`final` у базового | 16 `final`, `ChainSessionException` — `class … extends \RuntimeException` (как `GitIdentityException`) | ✅ |
| Базовый класс дерева не бросается наружу как единственный тип | дерево DL: `ChainSessionException` + 4 потомка, базовый нигде не бросается | ✅ |

**Слои и Deptrac:** новые `Infrastructure\Exception` попали в существующий слой `Infrastructure`
(коллектор `Common\Module\…\Infrastructure\…`, `vendor/prikotov/coding-standard/config/deptrac/depfile.yaml:56-68`),
`Common\Exception` и `Common\Component\…` — вне слоёв (uncovered, как и `DomainExceptionInterface`);
`ReservedLayerSegmentRule` не срабатывает (вложенных имён слоёв в путях нет); `Violations 0`, `Errors 0`.
Дополнительно: `coding-standard-di-check` подтвердил, что новые классы исключений не попали в DI-исключения.

---

## 6. Статическая оценка тестов

| Критерий | Оценка |
| :--- | :--- |
| Полнота по классам | ✅ 17/17 (`#[CoversClass]` на каждый), 21 тест-метод в 5 файлах |
| Содержательность (не заглушки) | ✅ контракт-тесты проверяют три вещи: категорийный интерфейс, родителя и **дословный** текст сообщения (`assertSame`), то есть работают как замок S1 |
| Поведенческие тесты (не только `new` + `instanceof`) | ✅ 6 штук: `TwigCompilerPass` на дубликат пути и namespace (`ModuleSystemExceptionsTest.php:80-108`), `resume` на отсутствующий каталог (`DynamicLoopInfrastructureExceptionsTest.php:96`), запись без активной сессии (`:112`), отказ чтения файла (`:128`), отказ записи audit-лога в ChainExecution (`JsonlAuditLoggerTest.php:150`) |
| Актуализация существующих ожиданий | ✅ 4 замены `\RuntimeException` → конкретный класс (`ChainSessionWriterResumeComplexityTest`, оба `JsonlAuditLoggerTest`, `ResolveYamlDynamicPromptsServiceTest`, `ProductionLikeConnectivityCommandResolverServiceTest`); ни одного «висящего» `expectException(RuntimeException::class)` на затронутых путях не осталось |
| Ложное покрытие | не обнаружено. Единственная слабость — сервисный тест не проверяет `previous` (N-4); юнит-тест класса это компенсирует |
| Соответствие конвенциям тестирования | ✅ `declare(strict_types=1)`, `final class … extends TestCase`, атрибуты `#[Test]`/`#[CoversClass]`, README-комментарий о том, что именно проверяется; тесты изолированы (временные каталоги `sys_get_temp_dir()`, `set_error_handler` для честного глушения `E_WARNING` вместо запрещённого PHPMD оператора `@` — прецедент существующих тестов) |
| Тестопригодность | ✅ новые исключения имеют узкие конструкторы, что позволяет бросать их без обязательного контекста; DI не затрагивался |

---

## 7. Границы scope

| Что | Статус |
| :--- | :--- |
| 11 файлов постановки | ✅ ровно они изменены в `src/`, 25/25 бросоков |
| Файлы вне списка | ✅ не тронуты — `git diff --name-status main -- src tests` показывает только 11 файлов `src/` + 5 тестовых файлов |
| Голые `InvalidArgumentException` в Application/Infrastructure (58 мест, отдельная задача) | ✅ не тронуты — задача их не касалась, и в diff их нет |
| `\LogicException` в VO | ✅ не тронуты (проверил: 17 `new LogicException` в `src/` — все предсуществующие, в diff ни одного) |
| Конвенции `docs/conventions` | ✅ не тронуты |
| Изменение поведения/сообщений | ✅ не менялось (см. §2, §3/S1) |
| Новые категорийные интерфейсы | ✅ два, ровно из таблицы категорий `exception.md` — S/Won't-Have-оговорка («без опоры на `exception.md`») не нарушена |

Отдельно отмечу пробел постановки (не вина исполнителя): **`src/Exception/*Interface` — не модульный путь**,
имя «`Common\Exception`» в постановке не было предписано, но конвенция (`exception.md`, «Расположение»)
требует именно его, и исполнитель его использовал — верно.

---

## 8. Безопасность

| Проверка | Результат |
| :--- | :--- |
| Секреты в сообщениях новых исключений | ✅ нет: тексты содержат пути файлов/каталогов, имя роли, имя класса модуля. Секретов (PEM, токены, пароли) нет; `HttpsProxyBridge` не выводит upstream-креды в сообщение |
| Утечка окружения в логи | ✅ не расширена: тексты совпадают со старыми (S1) |
| Пользовательский ввод в сообщениях | ✅ только то, что попадало раньше (`roleName` из chains.yaml, пути). Новых интерфейсов ввода задача не добавляет |
| Влияние на обработку ошибок в CLI | ✅ без изменений: `catch (\Throwable)` в командах, код завершения зависит от `getCode()`, а он у всех новых классов `0` → 1, как и раньше |
| Подавления анализаторов | ✅ новых нет; существующие `@phpstan-ignore`/`@techdebt` в `HttpsProxyBridge` не добавлялись, только переформулирован комментарий |

---

## 9. Чек-лист ревью по `exception.md`

- [x] Исключение относится к правильной категории (Infrastructure / Configuration) — все 25 проверены поштучно (§4)
- [x] Имя исключения заканчивается на `Exception` — 17/17
- [x] Исключение не используется для управления потоком — единственное исключение-носитель `AgentRunErrorException` предсуществовало и зафиксировано как OBS-2
- [x] Сообщение информативно и без секретов (§8)
- [x] На Presentation исключения маппятся в сообщение/код завершения — не менялось, `catch (\Throwable)` в `ValidateConnectivityCommand.php:60`
- [x] Непосредственный `\InvalidArgumentException` — в Presentation (`ValidateConnectivityCommand::parsePositiveInt`) остаётся разрешённым, задача его не касалась
- [x] «Выбрасываем реализацию, ловим интерфейс» — `@throws` в изменённых файлах указывает интерфейсы; исключения — N-1…N-3

---

## 10. Что нужно сделать перед открытием PR (сводка)

1. **N-1…N-3** (по желанию — это ниты, правки по одной строке; N-1 и N-3 убирают расхождение
   контракт/реализация, N-2 закрывает пробел в публичном PHPDoc).
2. **P-1:** перевести задачу в `status: done`, заполнить `completed:`, перенести
   `todo/TASK-techdebt-infrastructure-runtime-exceptions.todo.md` → `todo/done/`, обновить ссылки.
3. **P-2:** после кодового коммита перезапустить `make check` и закоммитить `.make-check.json`
   **последним** коммитом (маркер должен ссылаться на `HEAD^` — см. `bin/local-check-proof:37-41`).
4. **OBS-1:** либо реализовать `ChainConfigExceptionInterface` у `ConnectivityCommandProfileException`,
   либо записать осознанное решение в файл задачи (тогда замечание снимается как оформленное —
   `docs/guide/review-functional.md`, раздел «Отклонение»).
5. **OBS-2:** при желании — отдельная техдолг-задача «убрать исключение-носитель в
   `RetryingAgentRunnerService`».

---

## 11. Допущения и ограничения ревью

* Ревью выполнено по **незакоммиченному** рабочему дереву на базе `09e93821`; после переписывания
  правок нужен повторный проход (особенно по нитам N-1…N-3 и по маркеру P-2).
* Локальный PHP — 8.5.13, CI-контур — 8.4.1. Расхождение версии может маскировать часть
  deprecated-замечаний, но статический анализ (PHPStan/Psalm/PHPMD/PHPCS) настроен на версию
  из конфигурации и прошёл без ошибок.
* Функциональное ревью не включает нагрузочные/поведенческие эксперименты на реальном железе —
  только статическое сопоставление, точечные прогоны и полный набор тестов.
