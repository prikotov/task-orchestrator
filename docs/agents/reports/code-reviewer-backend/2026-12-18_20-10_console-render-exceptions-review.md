# Ревью: убрать голые `\RuntimeException` в Console-рендеринге (близнец L4 / N-7)

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend_puaro)
**Дата:** 2026-12-18
**Объект:** ветка `task/techdebt-console-render-exceptions`, HEAD `0331fa62` + незакоммиченные изменения рабочего дерева: 5 изменённых файлов (+106/−20) + 1 новый файл (`tests/Integration/Module/AgentRole/Command/RoleSkillsCommandTest.php`)
**Задача:** TASK-techdebt-console-render-exceptions

---

## 1. Вердикт

**Апрув.** Блокирующих замечаний нет.

Функциональное ядро постановки выполнено полностью и точно: оба голых `\RuntimeException` в `apps/console/src/` заменены на `\InvalidArgumentException` по конвенции Presentation, `@throws` актуализирован, обе ветки заперты тестами со строгим замком класса. Публичное поведение CLI не изменилось — и это подтверждено не только чтением кода, но и независимой проверкой catch-контрактов и полным прогоном набора тестов. Уязвимостей нет, утечки данных в сообщения нет, границы задачи не размыты, регрессий не найдено.

Замечания ниже — ниты (не блокируют апрув), плюс один процедурный блок, который нужно закрыть **до** создания PR (маркер `make check`, статус задачи).

| # | Замечание | Уровень | Действие |
| :-- | :--- | :--- | :--- |
| N-1 | `InstallBecomeRoleService.php:161-163`: `@throws` перечисляет только `\InvalidArgumentException`, но метод также бросает Symfony `IOException` (прямо — `:222`, `:285`, `:290`; транзитивно из `copyTree()` `:453`, `:468`, `:487`, `:493` и `commitRename()` `:507`) | нит | закрыть одной строкой в этом PR **или** подтвердить осознанное отступление (предсуществующие throw-сайты, вне scope задачи) |
| N-2 | Две доктрины в одном PR: `RoleSkillsCommand.php:201-204` — «без `catch`, доходит до обработчика», `InstallBecomeRoleService.php:172-173` — «внешний `catch (Throwable)` маппит в result-DTO». Перехват голого IAE вне CLI-валидации ввода запрещён (`exception.md:26-27`, `:36-37`); перехват предсуществующий, но теперь им обосновано решение S2 | нит | кандидат в отдельную задачу техдолга (`install()` → `catch (Throwable)`); в рамках PR не блокирует — DoD требует неизменного публичного поведения |
| N-3 | Нет поведенческого замка публичного пути для PHAR-ветки: тест-замок проверяет класс исключения через reflection, но ни один тест не утверждает, что `install()` на этой ветке по-прежнему даёт `BecomeRoleInstallOutcomeEnum::error` и то же сообщение (утверждение «публичное поведение не изменилось» доказано чтением `catch (Throwable)` в `:92`, а не тестом) | нит (опционально) | добавить 3-строчный assert публичного пути — тогда DoD-утверждение станет проверяемым |
| N-4 | `RoleSkillsCommandTest.php:46`: `assertStringNotContainsString("role\xB1\x1Cbroken", …)` тавтологичен после `:43` (`assertSame('Failed to render JSON output.', …)`) — сообщение литерально | нит | действий не требуется: повторяет прецедент L4 (`AgentTokenCommandTest.php:207`) и документирует намерение |

---

## 2. Что и как проверялось

Метод — статическое сопоставление diff с постановкой (§3 «Requirements», §4 «Implementation Plan», §5 «DoD», §7 «Risks» файла задачи) + независимый прогон проверок проекта + точечные эксперименты над спорным поведением (`S2`).

Изменения **не закоммичены**, PR не создан (`pr:` в задаче пусто) — ревью выполнено по рабочему дереву на базе `0331fa62`. Новый тестовый файл — untracked. Если правки будут переписаны, нужен повторный проход.

| Проверка | Команда | Результат |
| :--- | :--- | :--- |
| Затронутые тесты | `vendor/bin/phpunit tests/Integration/Module/AgentRole/Command/RoleSkillsCommandTest.php tests/Integration/Module/Orchestrator/Skill/InstallBecomeRoleServiceTest.php` | ✅ `OK (23 tests, 95 assertions)` |
| Весь набор тестов | `vendor/bin/phpunit` | ✅ `Tests: 2144, Assertions: 7458, Skipped: 2` — совпадает с заявленным в задаче |
| Psalm | `vendor/bin/psalm --no-progress` | ✅ `No errors found!` |
| PHPStan (level 8, `src/` + `apps/console/src/`) | `vendor/bin/phpstan analyse --no-progress` | ✅ `[OK] No errors` |
| Deptrac | `vendor/bin/deptrac analyse` | ✅ `Violations 0`, `Warnings 0`, `Errors 0` |
| Стиль | `vendor/bin/phpcs` по 4 изменённым PHP-файлам + новый тест | ✅ новый тест и `InstallBecomeRoleService.php` чисты; 3 ошибки в `RoleSkillsCommand.php:17,136` — **предсуществующие** (воспроизводятся на `git show HEAD:…`, вне охвата `make phpcs`, см. OBS-2) |
| Coding standard / DI | `vendor/bin/coding-standard-verify`, `coding-standard-di-check` | ✅ OK |
| Ссылки Markdown | `validate-md-links` | ✅ все внутренние ссылки валидны |
| Задачи todo-md | `todo-md validate todo --exclude=backlog,cancelled,done` | ✅ 17 файлов, 0 ошибок (3 warning — в чужих файлах); наш файл ✓ |
| Массовый grep `RuntimeException` в `apps/console/src/` | `grep -rn "RuntimeException" apps/console/src/ --include="*.php"` | ✅ пусто (до правок — 2 вхождения) |
| Catch-контракты | `grep -rn "catch (RuntimeException\|catch (LogicException"` по `src/ apps/ tests/` | ✅ в путях изменённых вызовов перехватов нет (единственный `catch (RuntimeException` — `CircuitBreakerAgentRunnerTest.php:610`, не связан) |
| Эксперимент по `S2` | мини-PHAR + `Phar::running(false)` при запуске через stream wrapper | ✅ подтверждает классификацию инварианта (см. §5) |

---

## 3. Соответствие постановке и DoD

| Пункт | Статус | Подтверждение |
| :--- | :--- | :--- |
| **R1.** Замена `\RuntimeException` → `\InvalidArgumentException` (сообщение, code, previous — без изменений) | ✅ | `RoleSkillsCommand.php:205`: `throw new \InvalidArgumentException('Failed to render JSON output.', 0, $e)` — сообщение то же, код `0`, `previous = $e` (`JsonException`). Никаких других изменений в методе |
| **R2.** PHPDoc `@throws` актуализирован | ✅ | `RoleSkillsCommand.php:178-180`: `@throws \InvalidArgumentException при невозможности сериализации вывода.` — формулировка и место совпадают с прецедентом `AgentTokenCommand.php:139-141` |
| **R3.** Тесты ветки обновлены/добавлены; утечки данных в сообщениях нет | ✅ | Новый `tests/Integration/Module/AgentRole/Command/RoleSkillsCommandTest.php:20-48`: reflection на приватный `renderJson()`, невалидный UTF-8 в `roleName`, строгий замок `assertSame(\InvalidArgumentException::class, $e::class)` (`:42`), сообщение статично (`:43`), `previous` — `JsonException` (`:44`), отдельный assert на отсутствие данных в тексте (`:46`) |
| **S1.** Grep-аудит `apps/console/` | ✅ (перепроверено) | Независимый grep: в `apps/console/src/` не осталось ни одного `RuntimeException`; в `apps/console/tests/E2E/Phar/PharDistributionTest.php` два `RuntimeException` — тестовый код, к рендерингу/сериализации не относится (вне scope). Дополнительно: оба оставшихся `json_encode` в `apps/console/src/` (`AgentTokenCommand.php:145`, `RoleSkillsCommand.php:184`) используют `JSON_THROW_ON_ERROR` — непроверенных `false`-веток нет |
| **S2.** Анализ PHAR-ошибки по конвенциям + зафиксированное решение | ✅ | `InstallBecomeRoleService.php:161-174`: `@throws \InvalidArgumentException` + комментарий-обоснование; `use RuntimeException;` удалён; тест-замок `InstallBecomeRoleServiceTest.php:567-589`. Классификация «внутренний инвариант Presentation» проверена независимо — см. §5 |
| Won't Have соблюдён | ✅ | Классы исключений/интерфейсы не создавались; `src/` не тронут; рефакторинга команд нет. Единственные файлы: 2 источника, 2 теста, файл задачи, маркер `make check` |
| **DoD-1.** В `apps/console/` нет `\RuntimeException('Failed to render JSON output.')` | ✅ | grep пусто |
| **DoD-2.** PHPDoc `@throws` соответствует факту | ✅ для `renderJson`; ⚠️ неполон для `installManagedCopy()` — N-1 |
| **DoD-3.** По PHAR-ошибке есть зафиксированное решение | ✅ | Решение оформлено в задаче (Reverse Briefing, §3 S2, §4 п.4) и в коде; консультация ревьювера не потребовалась — с классификацией согласен (§5) |
| **DoD-4.** `make check` зелёный, без регрессий | ✅ (проверено по частям) | Полный `vendor/bin/phpunit` — 2144/7458/2 skip; psalm/phpstan/deptrac/phpcs/validate-* — зелёные. Прогон `make check` целиком ревьювером не повторялся (см. §9 про маркер) |

---

## 4. Безопасность

Уязвимостей нет.

- **Секретов нет:** ни в коде, ни в тестах, ни в сообщениях исключений; замена типа исключения не меняет состав диагностики.
- **Утечка данных в исключение:** сообщение `'Failed to render JSON output.'` статично, значения DTO (в том числе имя роли) в текст не попадают — заперто тестом `RoleSkillsCommandTest.php:43,46`. Поведение совпадает с прецедентом L4, где тем же способом закрыта утечка токена.
- **PHAR-ветка:** сообщение `'физический путь запущенного PHAR недоступен; обновите PHAR-дистрибутив'` не содержит ни абсолютных путей, ни схемы `phar://` — утечки внутренних путей нет (соответствует политике модуля, зафиксированной в PHPDoc `copyTree()`).
- **Обработка пользовательского ввода:** не меняется; `\InvalidArgumentException` здесь не про внешний ввод, а про внутренний инвариант, поэтому правило «перехват только вокруг разбора ввода» не активируется.
- **Подавлений анализаторов** в diff нет (ни `@psalm-suppress`, ни `@phpstan-ignore`, ни `@`, ни `@SuppressWarnings`).

---

## 5. Catch-контракты и отсутствие регрессий

### 5.1 Смена типа исключения безопасна для поведения CLI

- `\InvalidArgumentException` — потомок `\LogicException`; `\RuntimeException` — его «брат». Все `catch`-сайты в проекте проверены: перехватов `RuntimeException` в путях изменённых вызовов нет (единственный `catch (RuntimeException` — в `CircuitBreakerAgentRunnerTest.php:610`, другой модуль), перехватов `LogicException` нет вовсе.
- **`RoleSkillsCommand`:** `execute()` → `render()` → `renderJson()`; исключение никем не ловится внутри команды и доходит до Symfony Console. У `Application` нет маппинга по классу исключения: код завершения = `getCode()` (`0` → `1`) и тот же рендер. До и после правки — одинаково.
- **`InstallBecomeRoleService`:** публичный `install()` ловит `Throwable` (`:92`) и маппит в `BecomeRoleInstallResultDto(error, …)` с тем же текстом. Класс исключения наружу не наблюдаем, публичный контракт (outcome + сообщение) не изменился. Независимая проверка: других тестов, ожидавших `RuntimeException`/содержащих это сообщение, в репозитории нет (`grep` — единственное вхождение в новом тесте).
- **Риск из §7 задачи** («обработчики, ловящие `\RuntimeException` вокруг вызовов») — проверен и не реализовался.

### 5.2 Классификация S2 подтверждена экспериментом, а не только рассуждением

Заявленный инвариант: ветка `installManagedCopy()` достижима только при `$isPhar = true`, а `runningPharPath() === null` означает «исполнение вне архива» — такое сочетание возможно лишь при сломанном состоянии.

- `$isPhar` — **compile-time** параметр контейнера: `Kernel::isPhar()` = `str_starts_with(__FILE__, 'phar://')` (`src/Kernel.php:471-474`) → `%task_orchestrator.is_phar%` (`KernelParametersRegistrar.php:69`).
- `runningPharPath()` — **runtime**: `Phar::running(false)` через `PharRunningPathResolver` (`src/Component/PharRuntime/PharRunningPathResolver.php:27-36`, `Kernel.php:218-222`).
- **Эксперимент** (собран мини-PHAR, вход подключён снаружи через `phar://` из обычного скрипта): `str_starts_with(__FILE__, "phar://") = true`, `Phar::running(false) = '/tmp/t.phar'`. То есть даже нештатный запуск через stream wrapper **не** даёт расхождения — «путь есть, флага нет» либо «флаг есть, пути нет» действительно означают нерабочее состояние, а не легальный способ запуска.
- Дополнительно: кеш контейнера изолирован по физическому пути PHAR (`Kernel::writableRoot()` — `:370-379`), поэтому «прогретый» контейнер с `is_phar = true` не может быть переиспользован не-PHAR-процессом. Расхождение сигналов не воспроизводится легальной конфигурацией.

**Вывод ревьювера:** решение `\InvalidArgumentException` (единственный разрешённый конвенцией голый класс в Presentation, область — «нарушение внутренних инвариантов Presentation», `exception.md:29-40`) конвенционно корректно. Создавать `InfrastructureException(+Interface)` ради одного throw-сайта — против `Won't Have` задачи (YAGNI). Согласен с «решение однозначно, консультация не требуется»; сохраняющийся перехват в `install()` — предсуществующее отклонение, вынесено в N-2 как кандидат в техдолг.

---

## 6. Качество кода и конвенции

- **`exception.md`:** бросок — сам класс, без подкласса и без интерфейса (`:35`); `@throws` в Presentation — сам класс (`:40`); имя исключения не нужно (`:178-181` чек-лист). ✅
- **`console-command.md`:** «Внутренние инварианты Presentation — по общему правилу Presentation-слоя» (`:31`) — соблюдено; новые зависимости Presentation от Domain/Infrastructure не появились (deptrac 0). ✅
- **Мёртвый код:** `use RuntimeException;` удалён, новых неиспользуемых импортов нет; порядок `use` в `InstallBecomeRoleService.php` остался алфавитным (phpcs чист). Пустые строки `RoleSkillsCommand.php:21-24` — предсуществующие, не трогали.
- **Дублирование сообщения в тесте и коде:** осознанно (контракт-замок), соответствует прецеденту.
- **Магических чисел** новых нет (`0` в `throw` — сохранённый контрактный код).
- **Симметрия комментариев:** оба комментария ссылаются на `exception.md`/`console-command.md` и объясняют, почему это инвариант, а не внешний ввод — паттерн и формулировки совпадают с L4, что и было целью задачи. Единственная асимметрия — утверждение о перехвате (N-2).

---

## 7. Статическая оценка тестов

Тесты не формальные, ложного покрытия нет.

- **`RoleSkillsCommandTest` (новый):** публичный путь недостижим для этой ветки (данные роли — валидный UTF-8), поэтому reflection на приватный метод — вынужденная и задокументированная мера (комментарий `:22-26`), идентичная одобренному прецеденту L4. Проверяются 4 независимых свойства: класс исключения (строго, без подкласса), сообщение, `previous`, отсутствие данных в тексте. Тест падает, если класс заменят подклассом, если потеряют `previous`, если начнут подмешивать значения DTO.
- **`InstallBecomeRoleServiceTest::managedCopyWithoutPharPathThrowsInvalidArgumentException` (новый):** корректно объяснено, почему проверка идёт через reflection (публичный `install()` глотает исключение в DTO) — комментарий `:570-574`; путь сконструирован через существующий helper `createService(null)` (`:618`); класс-группа `#[Group('integration')]` наследуется. Пробел — отсутствие поведенческого assert публичного пути (N-3).
- **AAA:** оба теста соблюдают (Arrange → Act → Assert), `self::fail()` в `try` не перехватывается ( `AssertionFailedError` — не `InvalidArgumentException`), поэтому тест не может «зеленеть» при отсутствии исключения.
- **Тестопригодность:** оба теста не требуют ядра/БД, изолированы, быстрые (23 теста за 0.03 s).
- **Размещение:** `tests/Integration/Module/<Module>/Command/` — совпадает с прецедентом (`tests/Integration/Module/GitIdentity/Command/AgentTokenCommandTest.php`) и со сложившейся практикой (31 из 37 файлов `tests/Integration` наследуют `TestCase`, а не `KernelTestCase`); строгая буква `docs/conventions/testing/index.md:33` уже нарушена массово — предсуществующее расхождение, вне scope этой задачи (OBS-3).

---

## 8. Замечания (детально)

### N-1. Неполный `@throws` у `installManagedCopy()` — нит

`apps/console/src/Module/Orchestrator/Skill/Service/InstallBecomeRoleService.php:161-163` объявляет только `\InvalidArgumentException`, тогда как метод бросает ещё и `Symfony\Component\Filesystem\Exception\IOException`: напрямую — `:222`, `:285`, `:290`; транзитивно — `copyTree()` `:453`, `:468`, `:487`, `:493`, `commitRename()` `:507`. До правки `@throws` у метода не было вовсе, то есть замечание не о регрессии, а о том, что новый docblock заявлен как контракт и должен быть полным.

Варианты (выбрать один, оба допустимы):
1. дополнить аннотацию второй строкой `@throws IOException` (импорт уже есть);
2. зафиксировать как осознанное отступление: `IOException` от сторонней библиотеки не обёрнут (расхождение с `exception.md:17-18`), предсуществующее — отдельная задача техдолга.

### N-2. Перехват `\InvalidArgumentException` вне CLI-валидации — нит, кандидат в техдолг

`InstallBecomeRoleService.php:92` (`catch (Throwable)`) перехватывает исключение, которое в соседнем файле (`RoleSkillsCommand.php:201-204`) объявлено сигналом дефекта кода, и превращает его в пользовательское сообщение. По `exception.md:26-27,36-37` перехват голого `\InvalidArgumentException` вне CLI-случая запрещён. Перехват предсуществующий и по DoD должен быть сохранён, поэтому в рамках этого PR не блокирует; но так как он теперь явно назван в комментарии как основание решения S2, стоит зарегистрировать техдолг: либо сузить `catch` до ожидаемых типов (`IOException`, `\ErrorException`), либо перевести сигнал в проектное исключение с интерфейсом.

### N-3. Нет поведенческого замка публичного пути PHAR-ветки — нит, опционально

`InstallBecomeRoleServiceTest.php:567-589` проверяет тип исключения напрямую. Утверждение DoD «публичное поведение не изменилось» выводится из чтения `:92` и ничем не заперто. Дешёвое усиление: вызвать `$this->createService(null)->install(false)` и утвердить `outcome === BecomeRoleInstallOutcomeEnum::error` и `assertStringContainsString('физический путь запущенного PHAR недоступен', $result->message)`. Тогда смена типа исключения на любой другой класс, ломающий маппинг (например, `\Error` вместо `\Exception` — тоже ловится `Throwable`, но иные варианты нет), будет замечена тестом.

### N-4. Тавтологичный assert — нит, действий не требуется

`RoleSkillsCommandTest.php:46` — после `assertSame('Failed to render JSON output.', …)` проверка `assertStringNotContainsString("role\xB1\x1Cbroken", …)` не может упасть. Оставлен намеренно как документация инварианта «данные не просачиваются» и повторяет прецедент `AgentTokenCommandTest.php:207`; менять не нужно.

---

## 9. Процедурный блок — закрыть до создания PR / запроса мержа

1. **Коммит отсутствует.** В ветке только `0331fa62 docs(todo): claim …`; все правки — в рабочем дереве, новый тест — untracked. Ревью выполнено по рабочему дереву; после коммита (без правок содержания) повторный проход не нужен, при переписывании — нужен.
2. **Маркер `make check` станет невалидным.** Сейчас `.make-check.json` ссылается на `0331fa62` (docs-коммит). `bin/local-check-proof` требует `marker.commit == git rev-parse HEAD^` (последний **кодовый** коммит) и маркер коммитится последним коммитом PR — иначе CI-job `local-check` упадёт. Порядок: закоммитить правки → выполнить `make check` → закоммитить обновлённый `.make-check.json` последним.
3. **Задача перед апрувом/мержем:** `status: done`, перенос файла в `todo/done/`, заполнение `pr:` **полным** URL, обновление ссылок в зависимых задачах (`todo/AGENTS.md`).
4. **Сообщение коммита** — Conventional Commits, тип `refactor`/`chore` со scope `console`, например: `refactor(console): replace bare RuntimeException with InvalidArgumentException in CLI rendering (#<PR>)`.

---

## 10. Проверено и признано допустимым (замечаний нет)

- **«Точный близнец L4»** — правка действительно дословно повторяет одобренное решение PR #590 (`AgentTokenCommand.php:142-160`): тот же класс, то же сообщение, тот же `previous`, тот же стиль комментария. Симметрия паттернов восстановлена — цель задачи достигнута.
- **Отказ от `InfrastructureException`** для PHAR-ветки — обоснован: одиночный throw-сайт, YAGNI, прямое противоречие `Won't Have`.
- **Отказ от подкласса/интерфейса для `\InvalidArgumentException`** — соответствует `exception.md:35` («только сам класс — без подкласса и без интерфейса»).
- **`@throws` на приватном методе** (`InstallBecomeRoleService.php:161-163`) — уместно: конвенция требует объявлять исключения как часть контракта, приватность это не отменяет.
- **Правка не изменила ни одного текста, кода завершения и outcome-DTO** — проверено по diff и по прогону тестов модуля `Orchestrator/Skill` и `AgentRole`.
- **Файл задачи:** R1–R3/S1–S2 и DoD отмечены обоснованно (проверял каждый пункт отдельно), Change History дополнена, Reverse Briefing содержит проверяемые факты (включая замеченную ранее неточность пути в N-7 — `…/Orchestrator/Command/RoleSkillsCommand.php` вместо `…/AgentRole/…`; в задаче это отражено корректно).
- **Прогон полного набора** — 2144/7458/2 skip: полностью совпадает с цифрами, заявленными исполнителем; протечек состояния от новых тестов (reflection, tmp-каталоги) не обнаружено.

---

## 11. Наблюдения вне scope (не замечания к этому PR)

- **OBS-1.** В `src/` остаётся **25** голых `new RuntimeException(...)` в Infrastructure-слоях (`AgentRunner/…/HttpsProxyBridge.php:144,161`, `PiJsonlParser.php:396`, `RetryingAgentRunnerService.php:81`, `ChainDefinition/…` 6 шт., `DynamicLoop/…` 6 шт., `ChainExecution/…` и др.). По `exception.md`/`console-command.md:32` вне Presentation базовые PHP-исключения должны быть заменены проектными («реализация + интерфейс»). `Won't Have` задачи такие места исключает — кандидат в отдельную задачу техдолга.
- **OBS-2.** `make phpcs` покрывает `src/ tests/ apps/console/tests/`, но **не** `apps/console/src/` (`Makefile:63`). Поэтому изменённые файлы Presentation-слоя стиль-проверкой CI не контролируются: предсуществующие ошибки `RoleSkillsCommand.php:17` (порядок `use`) и `:136` (`\is_string()` через FQN + лишний `\`) видны только при ручном прогоне, а `phpcbf` их исправит автоматически. Кандидат в отдельную задачу: расширить охват `make phpcs` на `apps/console/src/` и закрыть накопленные нарушения.
- **OBS-3.** 31 из 37 файлов `tests/Integration` наследуют `PHPUnit\Framework\TestCase` вместо `KernelTestCase` (`docs/conventions/testing/index.md:33`) — системное предсуществующее расхождение; новый тест следует сложившейся практике и прецеденту, отдельного замечания не заслуживает.

---

## 12. Итог

| Критерий | Оценка |
| :--- | :--- |
| Полнота R1–R3 | ✅ полностью |
| S1–S2 | ✅ полностью (классификация S2 подтверждена экспериментом) |
| Конвенции `exception.md`, `console-command.md` | ✅ соблюдены (N-1/N-2 — периферия, предсуществующие throw/перехват-сайты) |
| Безопасность | ✅ уязвимостей нет, утечек нет |
| Catch-контракты | ✅ не сломаны, публичное поведение сохранено |
| Регрессии | ✅ не обнаружены (2144 теста, статический анализ зелёный) |
| Границы задачи | ✅ не размыты |
| Тесты | ✅ осмысленные, ложного покрытия нет; N-3 — точка усиления |

**Вердикт: апрув.** N-1 — желательно закрыть в этом же PR (одна строка), N-2/N-3 — на решение исполнителя и тимлида (техдолг/опция), N-4 — без действий. Перед созданием PR обязателен §9 (коммит, перезапуск `make check`, маркер последним, статус задачи).
