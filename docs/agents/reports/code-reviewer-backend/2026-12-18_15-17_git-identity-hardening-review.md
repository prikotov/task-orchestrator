# Ревью: усиление безопасности и стиля модуля GitIdentity (L1/L2/L4/INFO/CR-2)

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend_puaro)
**Дата:** 2026-12-18
**Объект:** ветка `task/git-identity-hardening`, HEAD `0bb14cee` + незакоммиченные изменения рабочего дерева: 10 изменённых файлов (+260 / −15) + 4 новых файла
**Задача:** TASK-techdebt-git-identity-hardening

---

## 1. Вердикт

**Change Request — не апрув.**

Уязвимостей нет: окно утечки секрета (L1) закрыто по существу, обход проверки прав через symlink (L2) закрыт, секреты в сообщения исключений и в журналы тестов не протекают, Presentation не получил зависимостей от Domain (deptrac — 0 нарушений). Функциональное ядро постановки выполнено, все пункты DoD закрыты либо на уровне «выполнено с оговоркой».

Апрув блокируют два замечания к коду и один процедурный блок:

| # | Замечание | Уровень |
| :-- | :--- | :--- |
| CR-1 | L2: `realpath()` заменил `is_file()` вместо того, чтобы дополнить его — потерян инвариант «PEM — регулярный файл»; FIFO/устройство с правами 0600 вешает процесс вместо fail-fast (регрессия) | обязательное |
| CR-2 | L4: `AgentTokenRenderingFailedException extends RuntimeException` не реализует категорийный интерфейс — проектное исключение без `*Interface`; по конвенции Presentation внутреннее нарушение инварианта — это голый `\InvalidArgumentException` | обязательное (либо оформить осознанное отступление) |
| §7 | Процедура: маркер `make check`, чекбоксы DoD/Implementation Plan, Change History, статус задачи | до запроса апрува |
| N-1…N-8 | Ниты: `fileperms` вместо `fstat`, непокрытая ветка `chmod === false`, журнал wrapper без пути, тавтологичный assert, комментарии-спекуляции | не блокируют |

Апрув возможен после закрытия CR-1 и CR-2 (либо оформления CR-2 как осознанного отступления) и процедурных шагов §7.

---

## 2. Что и как проверялось

Метод — статическое сопоставление diff с постановкой (§3 «Requirements», §4 «Implementation Plan», §5 «DoD», §7 «Risks» файла задачи) + независимый прогон всех проверок проекта и точечные эксперименты над спорным поведением. Изменения не закоммичены, PR не создан (`pr:` в задаче пусто) — ревью выполнено по рабочему дереву на базе `0bb14cee`. Если правки будут переписаны — нужен повторный проход.

| Проверка | Команда | Результат |
| :--- | :--- | :--- |
| Тесты модуля | `vendor/bin/phpunit tests/Unit/Module/GitIdentity/ tests/Integration/Module/GitIdentity/` | ✅ `OK (156 tests, 391 assertions)` |
| Тесты проекта | `vendor/bin/phpunit` | ✅ `Tests: 2139, Assertions: 7435, Skipped: 2` |
| Psalm | `vendor/bin/psalm --no-progress` | ✅ `No errors found` |
| Deptrac | `make deptrac` | ✅ `Violations 0`, `Warnings 0`, `Uncovered 221` |
| PHPStan | `vendor/bin/phpstan analyse` | ✅ `No errors` |
| PHPMD | `vendor/bin/phpmd analyze src … --baseline-file=phpmd.baseline.xml` | ✅ новых нарушений нет |
| Стиль | `make phpcs` (полный охват `src/ tests/ apps/console/tests/`) | ✅ `PHPCS: OK` |
| Ссылки в Markdown | `make md-links` | ✅ все внутренние ссылки валидны |
| Валидация задач/ролей/языка | `make validate-todo`, `validate-roles`, `validate-language` | ✅ 0 ошибок; 3 warning — в чужих EPIC-файлах; наш файл задачи — ✓ |
| Info-уровень Psalm по изменённым файлам | `psalm --show-info=true` (фильтр по изменённым файлам) | ⚠️ 3 замечания — все предсуществующие (`FilesystemTokenCacheService:116,226,249`), новых нет |
| Прогон FIFO/каталога через `LoadGitIdentityConfigService` | точечный скрипт, см. §5 | ❌ подтверждена регрессия (зависание / неверный текст ошибки) |

`.make-check.json` в diff обновлён на `0bb14cee` (07:57 UTC) — это **до** появления правок кода; полный `make check` на итоговом состоянии не прогонялся (см. §7).

---

## 3. Соответствие постановке и DoD

| Пункт | Статус | Подтверждение |
| :--- | :--- | :--- |
| **L1.** Права 0600 до записи токена | ✅ | `FilesystemTokenCacheService.php:184-200`: `chmod 0600` → верификация `fileperms` → и только затем `fwrite`. Порядок доказан тестом `FilesystemTokenCacheServiceTest.php:205-236` (журнал wrapper: `chmod:` раньше `write:`), плюс итоговая мода 0600 и отсутствие `.tmp`-остатков (:232-235) |
| **L1.** «Желательно: assert, что в момент записи права уже 0600» | ✅ | Тест на порядок операций через stream wrapper (:205) + тест на no-op chmod (:240) |
| **L2.** Symlink не обходит проверку прав PEM | ⚠️ выполнено с регрессией | `LoadGitIdentityConfigService.php:173-193`: `realpath` + `fileperms`/`file_get_contents` по реальному пути; тесты symlink→secure (:145), symlink→insecure (:160), dangling (:179). **Но** `is_file()` удалён, а не дополнен → **CR-1** |
| **L2.** «Зафиксировать выбор в коде и тесте» | ✅ | Выбор (realpath) зафиксирован комментарием в коде (`:164-172`) и в PHPDoc класса (`:34-36`), поведение — тестами, пользовательское — `docs/guide/agent-identity.md:109` |
| **L4.** Убрать голое `\RuntimeException` в CLI | ⚠️ выполнено формально | `AgentTokenCommand.php:157` бросает `AgentTokenRenderingFailedException`; в `apps/console/src/Module/GitIdentity/` базовых PHP-исключений больше нет. **Но** новый класс без категорийного интерфейса → **CR-2** |
| **INFO.** `RepoSlugVo::fromString` → `createFromString` | ✅ (сделано ранее) | Переименование уже в HEAD (коммит `9a319cc5`); все вызовы (`ObtainTokenCommandHandler.php:80`, тесты) используют `createFromString`. В этом diff — только выравнивание имён тестовых методов (`RepoSlugVoTest.php:18,28,37,59`), правок поведения нет |
| **CR-2.** `DomainExceptionInterface` + `implements` у `GitIdentityException`, родитель не меняется | ✅ | `src/Exception/DomainExceptionInterface.php` (namespace `TaskOrchestrator\Common\Exception`), `GitIdentityException implements DomainExceptionInterface` с сохранённым `extends \RuntimeException`; VO/Application/Presentation не тронуты; контракт-тест `tests/Unit/Module/GitIdentity/Domain/Exception/GitIdentityExceptionTest.php` покрывает базовый класс, `InvalidConfigurationException`, `GitHubApiException` и сохранение базового класса; deptrac — 0 нарушений |
| **CR-2.** «Только один интерфейс, без резерва» | ✅ | Резервных интерфейсов/классов категорий не заведено; PHPDoc прямо фиксирует отсутствие общего класса категории |
| **DoD.** Проверки зелёные | ✅ | см. §2 |
| **DoD.** Нет регрессий в тестах модуля | ✅ | 156 тестов GitIdentity зелёные (было 119 в PR #275); полный прогон 2139 — OK |
| **Scope.** Ничего сверх постановки | ⚠️ одно расширение | Сверх DoD добавлен fail-fast при no-op chmod (`FilesystemTokenCacheService.php:193-200`). Считаю допустимым: это прямая реализация цели L1 «не писать секрет в файл с открытыми правами». Требует фиксации в задаче (§7) |
| **Scope.** `ObtainTokenFailedException` и handler не тронуты | ✅ | В diff нет; `AgentTokenCommand.php:106` по-прежнему ловит `ObtainTokenFailedException`, handler — `GitIdentityException` |

Вне scope, но проверено: `RoleSkillsCommand.php:198` содержит точно такой же голый `\RuntimeException('Failed to render JSON output.')` — после правки в кодовой базе два разных паттерна на одну ситуацию. Рекомендация — отдельная задача техдолга (N-7), в рамках этой задачи не блокирует.

---

## 4. Безопасность

### L1 — окно утечки действительно закрыто

Порядок операций в `atomicWrite()` (`FilesystemTokenCacheService.php:171-222`):

1. `fopen($tmp, 'wb')` — файл создаётся с правами по umask (обычно 0644), **но пустой**;
2. `chmod($tmp, 0o600)` — при неудаче: `fclose` + `unlink` + `GitIdentityException`;
3. верификация `fileperms($tmp)`: `false` либо `$perms & 0o077 !== 0` → `fclose` + `unlink` + исключение;
4. только теперь `flock` → `ftruncate` → `fwrite($json)` → `fflush`;
5. `rename($tmp, $path)` — атомарная публикация под именем кеша.

Секрет ни на одном шаге не оказывается в файле с открытыми правами: между созданием и сужением прав файл пуст, а запись выполняется только после успешной верификации прав. Остаточное окно — «файл существует с 0644, но пуст», утечки нет. Требование постановки («на момент записи токена в файл прав уже были 0600») выполнено буквально.

`fopen` идёт после `random_bytes(8)`-имени `$tmp` (`:171`), поэтому подсунуть заранее созданный symlink на предсказуемое имя практически невозможно; каталог кеша — 0700 (`:257`).

### Fail-fast не оставляет секрет на диске

Оба fail-fast пути срабатывают **до** `fwrite`, поэтому:
- секрет не записан вообще (подтверждено тестом: нет события `write:` — `FilesystemTokenCacheServiceTest.php:268-271`);
- временный файл удаляется (`:275-283`, assert на событие `unlink:…tmp.`);
- если `unlink` сам не удастся (например, read-only каталог), останется **пустой** файл — без секрета.

### Секреты не протекают в сообщения и журналы

- Сообщения исключений содержат только пути (`:187-189`, `:197-199`), ни токена, ни JSON-полезной нагрузки;
- тест проверяет отсутствие `ghs_` в сообщении (`:274`), CLI-тест — `'Failed to render JSON output.'` без полезной нагрузки (`AgentTokenCommandTest.php:200-206`);
- новый stub `RecordingCacheStreamWrapper` держит журнал и «файловое состояние» в памяти, ничего не печатает и не пишет на диск — секрет в вывод тестов не попадает;
- новый интерфейс и исключение не содержат значений секретов.

### L2 — обход закрыт, легитимные сетапы сохранены

Проверяются права и читается содержимое **разрешённого** пути (`realpath`), симлинк-цепочка разрешается полностью — валидируется ровно тот файл, который получит приложение. Легитимный сетап (ссылка на файл с 0600) продолжает работать (`LoadGitIdentityConfigServiceTest.php:145-157`), висячая ссылка даёт понятную ошибку «file not found» (:179-193). Пользовательское поведение задокументировано: `docs/guide/agent-identity.md:109`.

Честная оговорка ревьювера: на POSIX `fileperms()` и `is_file()` и до правки шли по симлинку, то есть «дыра», описанная в постановке, на Linux не воспроизводилась. Правка — это эксплицитная защита и lock поведения, а не починка наблюдаемой уязвимости (см. N-5 к формулировке комментария). Тест `symlinkDoesNotBypassInsecureTargetCheck` был бы зелёным и без правки — как доказательство изменения он не работает, как регрессионный замок — полезен. Для DoD этого достаточно.

### Изменение поведения fail-closed (принять и знать)

Раньше неудача `chmod` игнорировалась (`@chmod` без проверки) — токен кешировался с открытыми правами. Теперь невозможность сузить права — отказ в работе `agent:token`. На файловых системах, где `chmod` не сужает права (Windows-семантика, часть сетевых монтирований), команда станет неработоспособной. Это правильная сторона отказа (fail-closed), но поведение стоит явно упомянуть в гайде; при этом модуль уже вёл себя жёстко для PEM-пути (там 0600 требуется всегда), так что принципиально нового ограничения нет.

---

## 5. CR-1 (обязательное). L2: потерян инвариант «регулярный файл»

**Файл:** `src/Module/GitIdentity/Infrastructure/Service/LoadGitIdentityConfigService.php:173-177`

Было:

```php
if (!is_file($path)) { throw …; }
```

Стало:

```php
$realPath = realpath($path);
if ($realPath === false) { throw …; }
```

`realpath()` возвращает путь и для каталога, и для FIFO, и для символьного устройства — проверка «это регулярный файл» исчезла, а не была дополнена. Последствия проверены экспериментально (сценарии воспроизведены на этом рабочем дереве):

| Что указано в `AGENT_PRIVATE_KEY_PATH` | До правки | После правки |
| :--- | :--- | :--- |
| FIFO с правами 0600 | `InvalidConfigurationException: … file not found` (fail-fast) | проверки прав проходят, затем `file_get_contents()` блокируется — **процесс висит** (проверено: `timeout 8` → код 124) |
| каталог с 0700 | `… file not found` | `… Failed to read private key file` (текст вводит в заблуждение: файл существует) |

Зависание в коде, документированный контракт которого — fail-fast при «недоступности PEM-файла» (PHPDoc класса, строки 32-37), это регрессия. Уязвимости нет (утечки/повышения прав нет), но инвариант потерян.

**Запрос на изменение:** сохранить проверку типа файла, добавив её к `realpath`:

```php
$realPath = realpath($path);
if ($realPath === false || !is_file($realPath)) {
    throw new InvalidConfigurationException(
        sprintf('GitHub App private key file not found: %s', $path),
    );
}
```

`is_file($realPath)` уже после `realpath` — без следования по ссылкам (путь разрешён), поэтому обход L2 не возвращается.

**Тест:** в `tests/Unit/Module/GitIdentity/Infrastructure/Service/LoadGitIdentityConfigServiceTest.php` добавить кейс «путь указывает на каталог → `private key file not found`» (`posix_mkfifo`-кейс — по желанию, но каталог проверяется одной строкой и без платформенных оговорок).

---

## 6. CR-2 (обязательное). L4: проектное исключение без категорийного интерфейса

**Файлы:** `apps/console/src/Module/GitIdentity/Exception/AgentTokenRenderingFailedException.php:27`, `apps/console/src/Module/GitIdentity/Command/AgentTokenCommand.php:157`

Голый `\RuntimeException` действительно убран — постановка в этой части выполнена. Но выбранный способ расходится с двумя действующими конвенциями:

1. `docs/conventions/core-patterns/exception.md`, «Интерфейсы исключений»: «**Каждое проектное исключение реализует интерфейс (`*Interface`)**. В `catch` и `@throws` указывают интерфейс…» — `AgentTokenRenderingFailedException extends RuntimeException` не реализует ни одного проектного интерфейса.
2. `docs/conventions/layers/presentation/console-command.md:31`: «**Внутренние инварианты Presentation** — по общему правилу Presentation-слоя», а общее правило (`exception.md`, раздел «Непосредственный `\InvalidArgumentException` в Presentation-слое») предписывает для внутренних нарушений инварианта Presentation **сам класс `\InvalidArgumentException` — без подкласса и без интерфейса**, без `catch` (исключение доходит до обработчика = сигнал дефекта кода).

То есть реализация — гибрид: это уже не «голое базовое исключение» (класс свой), но ещё и не проектное исключение по конвенции (нет интерфейса), и при этом подкласс там, где конвенция подкласс запрещает. Ни один catch его не ловит (проверено: класс встречается только в команде, тесте и собственном файле), публичное поведение CLI не меняется (`agent:token` по-прежнему печатает `Failed to render JSON output.` и падает) — риск функциональный нулевой, риск стилевой — реальный.

**Запрос на изменение — на выбор исполнителя (приоритет у первого варианта, он соответствует Конвенциям):**

- **Вариант A (по Конвенциям).** Удалить `AgentTokenRenderingFailedException` и `apps/console/src/Module/GitIdentity/Exception/`; в `AgentTokenCommand::renderJson()` бросать голый `\InvalidArgumentException` (Presentation, внутренний инвариант), `@throws \InvalidArgumentException` в PHPDoc (в Presentation это разрешено). Тест `AgentTokenCommandTest::jsonRenderingFailureThrowsTypedException` переписать под `\InvalidArgumentException` (в том числе проверку `getPrevious()`); в задаче зафиксировать, что L4 закрыт по правилу Presentation.
- **Вариант B (оставить класс).** Тогда класс обязан реализовать категорийный интерфейс (минимум `DomainExceptionInterface` уже существует), а решение «типизированное исключение вместо голого `\InvalidArgumentException` для внутреннего инварианта Presentation» оформить как **осознанное отступление** в файле задачи с причиной и утверждением тимлида ([функциональное ревью](../../../guide/review-functional.md), раздел «Отклонение»). Отступление без такой записи — отклонение, и замечание остаётся.

Замечу отдельно: постановка L4 сама предлагала «типизированное исключение модуля», так что формально исполнитель шёл за постановкой. Приоритет источников (AGENTS.md: Конвенции → AGENTS.md → постановка → существующий код) делает выбор варианта обязательным, а не вкусовым.

---

## 7. Процедурные требования до запроса апрува

1. **Маркер `.make-check.json`.** Сейчас в diff маркер указывает на `0bb14cee` (doc-коммит) при незакоммиченных правках кода. `bin/local-check-proof` сверяет маркер с `HEAD^` маркерного коммита, поэтому нужен полный `make check` **на итоговом состоянии кода** и коммит маркера последним коммитом PR. Иначе либо красный `local-check`, либо (если код и маркер попадут в один коммит) зелёная проверка на основании устаревшего прогона — то есть проверка, которая ничего не проверяет.
2. **Чекбоксы задачи.** В `todo/TASK-techdebt-git-identity-hardening.todo.md` разделы §3 и §4 не отмечены (по-прежнему `[ ]`), хотя все пункты выполнены. Перед запросом апрува — отметить выполненные пункты DoD и Implementation Plan.
3. **Change History.** Зафиксировать принятые в реализации решения и отклонения от текста постановки:
   - **L2:** выбран `realpath` (а не запрет symlink) — поведение для ссылочных сетапов прозрачно, задокументировано в `docs/guide/agent-identity.md`;
   - **L1:** добавлен fail-fast при no-op/неудачном `chmod` (сверх буквы DoD) — это осознанное усиление, а не случайность;
   - **CR-2:** путь интерфейса — `src/Exception/DomainExceptionInterface.php` (namespace `TaskOrchestrator\Common\Exception`), а не `src/Common/Exception/…` как написано в постановке. Постановка в этой части содержит ошибку: PSR-4 маппинг `TaskOrchestrator\Common\` → `src/` (composer.json) и `docs/conventions/symfony-folder-structure.md:50` («`Exception/` — общие исключения проекта») требуют именно `src/Exception/`. Реализация верна, текст задачи — нет; путь в задаче стоит поправить, чтобы DoD совпадал с фактом;
   - **L4:** выбранное решение (см. CR-2).
4. **Статус и PR.** После закрытия CR-1/CR-2 и апрува — `status: done`, перенос в `todo/done/`, заполнение `pr:` полным URL.

---

## 8. Ниты (не блокируют)

| # | Место | Замечание |
| :-- | :--- | :--- |
| N-1 | `FilesystemTokenCacheService.php:193` | `fileperms($tmp)` повторно разрешает путь между `chmod` и верификацией. Для «проверяю именно тот дескриптор, в который буду писать» точнее `fstat($handle)` (без гонки и без ещё одного обращения к ФС по имени). В текущем виде не эксплуатируется (имя случайное, каталог 0700), но `fstat` строже и на один порядок честнее |
| N-2 | `FilesystemTokenCacheService.php:184-190` | Ветка `!@chmod(...)` (системный вызов вернул `false`) не покрыта тестом: stub всегда возвращает `true` на `STREAM_META_ACCESS` (`RecordingCacheStreamWrapper.php:135`). Второй fail-fast покрыт, первый — нет. Дешёвое усиление — режим `chmodFails` в stub |
| N-3 | `RecordingCacheStreamWrapper.php:130` | Событие журнала не содержит пути: `chmod:%o` против `write:%d`. Порядок доказывается «в целом по процессу», а не «для этого файла». Для текущего единственного файла достаточно, но событие вида `chmod:%o:<key>` сделало бы assert непробиваемым |
| N-4 | `FilesystemTokenCacheServiceTest.php:273` | `assertStringNotContainsString('ghs_cached', $file['data'])` почти тавтологичен: после fail-fast в «файловой системе» остались только каталог и (после `unlink`) ничего. Смысл несут два других assert (:268-271 и :275-283). Либо убрать цикл, либо проверять конкретный состав `$files` |
| N-5 | `LoadGitIdentityConfigService.php:165-167` | Комментарий утверждает, что «на отдельных платформах проверка прав может сработать по самому симлинку» — утверждение не подтверждено и на POSIX неверно. Комментарий, объясняющий **цель** (валидируем и читаем ровно тот файл, который получит приложение; эксплицитность вместо неявного следования), был бы точнее спекуляции |
| N-6 | `FilesystemTokenCacheService.php:184,193` | Новый `@fileperms` (плюс унаследованные `@chmod/@unlink/@rename/@mkdir` в этом же файле) — подавление проверки оператором `@`; чеклист [функционального ревью](../../../guide/review-functional.md) требует для подавлений комментарий причины и техдолг-задачу. Причина здесь фактически изложена в комментарии L1, поэтому считаю приемлемым, но при следующем касании файла стоит оформить единообразно |
| N-7 | `apps/console/src/Module/Orchestrator/Command/RoleSkillsCommand.php:198` (вне scope) | Тот же самый `\RuntimeException('Failed to render JSON output.', 0, $e)` — близнец L4 остался. После этой задачи в проекте два паттерна на одну ситуацию; стоит отдельная задача техдолга (там же `apps/console/src/Module/Orchestrator/Skill/Service/InstallBecomeRoleService.php:166`) |
| N-8 | `FilesystemTokenCacheServiceTest.php:322` | `private const string WRAPPER_SCHEME` объявлена после методов — вопреки порядку «сначала константы» в остальных классах файла. Косметика |

---

## 9. Проверено и признано допустимым (замечаний нет)

- **Ошибка пути в постановке CR-2** (`src/Common/Exception/…`): реализация права, править нужно текст задачи (§7.3). Имя интерфейса — ровно `DomainExceptionInterface`, как в конвенции; маркер без членов и без «резерва» — обоснован.
- **`DomainExceptionInterface extends \Throwable`** — допустимая форма категорийного интерфейса: реализовать его сможет только потомок `Exception`/`Error`, что и требуется; psalm/phpstan зелёные.
- **`GitIdentityException` остаётся `\RuntimeException`** — решение зафиксировано в PHPDoc и не переклассифицирует I/O-ошибки кеша; catch-контракт handler'а не сломан. Побочный эффект: будущий `catch (DomainExceptionInterface)` поймает и I/O-ошибки кеша — это принятый в CR-2 компромисс, не дефект.
- **Тест через `ReflectionMethod` на приватный `renderJson`** (`AgentTokenCommandTest.php:186-206`) — вынужденная мера: публичный путь защищён `TOKEN_SAFE_PATTERN`, ветка недостижима; привязка к приватному имени оправдана и задокументирована в комментарии.
- **Размещение stub** (`tests/Unit/…/Service/Stub/`) — совпадает со сложившейся практикой модуля (`tests/Integration/Module/GitIdentity/Stub/`); расхождение с `docs/conventions/testing/index.md:313` (`tests/Stub/`) предсуществующее, вне scope.
- **Изоляция тестов:** `LoadGitIdentityConfigServiceTest` чистит все `AGENT_*` переменные в `setUp`/`tearDown` (:38-72), временные каталоги удаляются вместе с symlink'ами; wrapper регистрируется/снимается в `finally`, статическое состояние сбрасывается (:324-336). Полный прогон 2139 тестов не выявил протечек состояния.
- **Ложного покрытия не нашёл:** все новые тесты содержат содержательные assert на наблюдаемое поведение (порядок операций, наличие/отсутствие секрета, события ФС, тексты ошибок); тестов-заглушек без assert нет.
- **Число и характер изменений** (10 файлов, +260/−15, 4 новых) — соразмерно постановке; архитектурных изменений нет.

---

## 10. Итоговая формулировка запроса на изменение

> **CR-1.** `LoadGitIdentityConfigService.php:173-177`: верни проверку типа файла — `if ($realPath === false || !is_file($realPath))`. Сейчас FIFO/устройство с 0600 вешает `agent:token` (проверено: зависание до таймаута), каталог даёт неверный текст ошибки. Плюс тест на каталог.
>
> **CR-2.** `AgentTokenRenderingFailedException` не реализует ни одного `*Interface`, а `console-command.md:31` для внутреннего инварианта Presentation предписывает голый `\InvalidArgumentException` без подкласса. Либо убери класс и бросай `\InvalidArgumentException` (вариант по Конвенциям, с правкой теста), либо реализуй категорийный интерфейс и оформи решение как осознанное отступление в файле задачи.
>
> **§7.** Прогони полный `make check` на итоговом коде, закоммить маркер последним коммитом PR, отметь DoD/Implementation Plan, допиши Change History (включая ошибку пути `src/Common/Exception` в постановке), переведи задачу в `done` перед запросом апрува.

Безопасность правок L1/L2/CR-2 подтверждаю: утечки секрета нет, обхода проверки прав нет, секреты в сообщения и журналы не попадают.

---

## 11. Допущения и ограничения ревью

- Ревью выполнено по незакоммиченному рабочему дереву на HEAD `0bb14cee`; после правок нужен повторный проход (минимум по CR-1/CR-2).
- Целевая платформа — POSIX/Linux (как CI): поведение `realpath`/`fileperms`/symlink проверялось там. Windows-семантика прав не проверялась; замечание о fail-closed (§4) — оценочное.
- Точечные эксперименты выполнены на реальном сервисе и временных объектах ФС (`mkfifo`, каталог 0700), код не изменялся.
- Изменения в код ревьювером **не вносились** (по условию задачи), коммиты не создавались.

---

## 12. Верификационное ревью

**Дата:** 2026-12-18 15:33
**Объект:** ветка `task/git-identity-hardening`, HEAD `0bb14cee` + незакоммиченное рабочее дерево (10 изменённых файлов, +278 / −15, 4 новых файла)
**Предмет:** только устранение замечаний CR-1, CR-2 (вариант A) и нита N-5 из §1/§5/§6/§8 настоящего отчёта. Полное ревью не повторялось; разделы 1–11 остаются в силе как история.
**Задача:** TASK-techdebt-git-identity-hardening

Верификационное ревью отдельного файла отчёта не создаёт — по условию задачи выполнен инкремент этого отчёта.

### 12.1. Результат по проверяемым замечаниям

| # | Замечание (из §1) | Где проверено | Результат |
| :-- | :--- | :--- | :--- |
| CR-1 | L2: восстановить инвариант «PEM — регулярный файл» поверх `realpath` | `src/Module/GitIdentity/Infrastructure/Service/LoadGitIdentityConfigService.php:172-179`, PHPDoc класса `:34-37`; тест `LoadGitIdentityConfigServiceTest.php:194` | ✅ **устранено** |
| CR-2 | L4: убрать классовое исключение без категорийного интерфейса (вариант A — голый `\InvalidArgumentException`) | `apps/console/src/Module/GitIdentity/Command/AgentTokenCommand.php:140,149-160`; каталог `apps/console/src/Module/GitIdentity/` = только `Command/`; тест `AgentTokenCommandTest.php:185` | ✅ **устранено** |
| N-5 | Комментарий-спекуляция про «отдельные платформы» → формулировка через цель проверки | `LoadGitIdentityConfigService.php:165-171` | ✅ **устранено** |

### 12.2. CR-1 — инвариант «регулярный файл» восстановлен

Код (`:172-179`) ровно в предложенной форме:

```php
$realPath = realpath($path);
if ($realPath === false || !is_file($realPath)) {
    throw new InvalidConfigurationException(
        sprintf('GitHub App private key file not found: %s', $path),
    );
}
```

Порядок правильный: `is_file()` применяется к **разрешённому** пути, поэтому неявного следования по ссылкам не возвращается — обход L2 остаётся закрытым, `fileperms`/`file_get_contents` по-прежнему работают с `$realPath` (`:181`, `:193`).

Регрессия из §5 подтверждена как устранённая экспериментально (тот же точечный прогон, что и в §5):

| Что указано в `AGENT_PRIVATE_KEY_PATH` | До правки (полное ревью) | Сейчас |
| :--- | :--- | :--- |
| FIFO с правами 0600 | проверки прав проходили, `file_get_contents()` блокировался — процесс висел (код 124) | `InvalidConfigurationException: GitHub App private key file not found: …`, **0.001 с**, без зависания |
| каталог с 0700 | `… Failed to read private key file` (текст вводил в заблуждение) | `… private key file not found` — корректно |

Тест `privateKeyPathToDirectoryThrowsNotFound` (`:194-206`) есть, проверяет тип исключения и текст `private key file not found`, платформенных оговорок не требует. Комментарий к тесту формулирует цель проверки, а не пересказ реализации.

### 12.3. CR-2 — вариант A выполнен по Конвенциям

- Каталог `apps/console/src/Module/GitIdentity/Exception/` удалён: в `apps/console/src/Module/GitIdentity/` остался только `Command/`. `git status` больше не показывает этот путь (файл был неотслеживаемым, поэтому в diff его нет — удаление подтверждается листингом каталога).
- `renderJson()` (`AgentTokenCommand.php:149-160`) бросает голый `\InvalidArgumentException('Failed to render JSON output.', 0, $e)`; `@throws \InvalidArgumentException` в PHPDoc (`:140`). Комментарий в теле ссылается на `exception.md` / `console-command.md` — то есть решение оформлено как применение правила, а не как вкусовой выбор.
- Сверка с Конвенциями выполнена заново, цитатами: `docs/conventions/core-patterns/exception.md:29-40` — «Основания броска: валидация внешнего ввода и **нарушение внутренних инвариантов Presentation**… Бросок: только сам класс `\InvalidArgumentException` — **без подкласса и без интерфейса**… `@throws`: в Presentation допустим `@throws \InvalidArgumentException` (сам класс)»; `docs/conventions/layers/presentation/console-command.md:31` — «Внутренние инварианты Presentation — по общему правилу Presentation-слоя». Реализация попадает в правило буквально, отступления не требуется.
- Тест переписан: `jsonRenderingFailureThrowsInvalidArgumentException` (`:185-206`) — ожидает `\InvalidArgumentException`, проверяет текст сообщения, `getPrevious()` как `JsonException` и отсутствие `ghs_` в сообщении. Причина вызова приватного метода через reflection (`TOKEN_SAFE_PATTERN` делает ветку недостижимой по публичному пути) задокументирована в комментарии теста — как и в предыдущем проходе, считаю это оправданным.

### 12.4. N-5 — комментарий переформулирован

`:165-171`: «валидируем и читаем ровно тот файл, который получит приложение. `realpath` разрешает всю цепочку симлинков явно — эксплицитное разрешение ссылок вместо неявного следования по ним при `is_file()`/`fileperms()`…». Утверждения о поведении прав «на отдельных платформах» удалено; текст описывает цель проверки и её следствие для валидации. PHPDoc класса (`:34-37`) синхронизирован: «PEM обязан быть регулярным файлом (каталог, FIFO или устройство отвергаются как „file not found“)».

### 12.5. Регрессии — не обнаружены

| Проверка | Команда | Результат |
| :--- | :--- | :--- |
| Остаточные ссылки на удалённый класс | `grep -rn "AgentTokenRenderingFailed\|GitIdentity/Exception"` (без `vendor/`, `.git/`) по `*.php/*.md/*.yaml/*.json/*.xml` + baselines (`phpstan-baseline.neon`, `phpmd.baseline.xml`, `psalm-baseline.xml`, `depfile.yaml`) | ✅ упоминания только в этом отчёте (история); в коде, конфигурации и baselines — нет |
| Тесты модуля | `vendor/bin/phpunit tests/Unit/Module/GitIdentity/ tests/Integration/Module/GitIdentity/` | ✅ `OK (157 tests, 393 assertions)` — 156 → 157 (+1: тест каталога) |
| Тесты проекта | `vendor/bin/phpunit` | ✅ `Tests: 2140, Assertions: 7437, Skipped: 2` — 2139 → 2140, удалённых/сломанных нет |
| Psalm | `vendor/bin/psalm --no-progress` | ✅ `No errors found` |
| Deptrac | `make deptrac` | ✅ `Violations 0`, `Warnings 0`, `Uncovered 221` |
| Стиль | `vendor/bin/phpcs --standard=phpcs.xml.dist src/Module/GitIdentity apps/console/src/Module/GitIdentity tests/Unit/Module/GitIdentity tests/Integration/Module/GitIdentity` | ✅ `exit 0` |
| Публичное поведение CLI | `grep` по `apps/console/src/Module/GitIdentity/` + чтение `execute()`/`render()`/`renderJson()` | ✅ сообщение `Failed to render JSON output.` не изменилось, коды завершения и порядок проверок те же; `catch` вокруг `renderJson` нет — исключение доходит до обработчика, как и раньше; базовых `\RuntimeException` в консольном модуле GitIdentity не осталось |
| Перехват нового исключения | `grep -rn "catch (\\\\InvalidArgumentException\|catch (InvalidArgumentException" apps/ src/` | ✅ два попадания — `RunCommand.php:89` и `OrchestrateCommand.php:169`; оба охватывают только резолв сложности (валидация ввода), рендеринг вывода не перехватывают → публичная семантика не изменилась |
| Контракты модуля | `git diff --stat`, `git diff` по `src/Module/GitIdentity/Domain/...` | ✅ в этом проходе `src/` менялся только `LoadGitIdentityConfigService` (CR-1); `GitIdentityException`, `FilesystemTokenCacheService`, `docs/guide/agent-identity.md` — diff идентичен полному ревью, новых правок нет; Domain/Application-контракты (VO, handler, DTO) не тронуты |

### 12.6. Остаток до merge (код не блокирует)

| # | Что | Уровень |
| :-- | :--- | :--- |
| V-1 | Файл задачи `todo/TASK-techdebt-git-identity-hardening.todo.md` не обновлён: DoD §5 «L4: в CLI нет базовых PHP-исключений, используется **типизированное**» и Implementation Plan п.3 «заменить `\RuntimeException` на типизированное исключение» теперь **противоречат факту** (вариант A = голый `\InvalidArgumentException` по правилу Presentation). CR-2 вариант A требовал зафиксировать это в задаче; записи нет. Нужно: переформулировать L4/DoD («внутренний инвариант Presentation → `\InvalidArgumentException` по exception.md/console-command.md, без подкласса и без интерфейса») + строка в Change History | процедурное, до merge |
| V-2 | `§7.1`: маркер `.make-check.json` по-прежнему указывает на `0bb14cee` (doc-коммит) при незакоммиченных правках кода. Прогон выше сделан ревьювером вручную, маркер не обновлялся и не коммитился (по условию задачи коммитов не делаю). Нужен полный `make check` на итоговом коде и маркер последним коммитом PR | процедурное, до merge |
| V-3 | `§7.2`: чекбоксы §3 и §4 задачи по-прежнему `[ ]` при фактически выполненных пунктах | процедурное, до запроса апрува |
| V-4 | `§7.4`: `status: done`, перенос в `todo/done/`, заполнение `pr:` полным URL — после апрува; PR ещё не создан | процедурное, после апрува |
| N-9 | Нит на новый тест (`AgentTokenCommandTest.php:200`): `catch (\InvalidArgumentException)` пропустит и подкласс, тогда как правило требует «без подкласса». Точнее — `self::assertSame(\InvalidArgumentException::class, $e::class)` (или проверка `::class` внутри `catch`). Не блокирует | нит |

### 12.7. Вердикт верификационного ревью

**Замечания CR-1, CR-2 (вариант A) и N-5 — устранены. Код одобряю.**

Устранение проверено не по описанию доработки, а по коду, тестам и независимому прогону: инвариант «регулярный файл» восстановлен и подтверждён экспериментом (FIFO больше не вешает загрузчик, каталог даёт корректный текст), классовое исключение Presentation удалено и заменено ровно тем, что предписывают `exception.md:29-40` и `console-command.md:31`, комментарий больше не содержит неподтверждённых платформенных утверждений. Регрессий нет: 157 тестов модуля и 2140 тестов проекта зелёные, psalm/deptrac/phpcs чистые, публичное поведение `agent:token` и контракты модуля не изменены.

Апрув относится к трём проверявшимся замечаниям (§1: CR-1, CR-2, N-5). Merge по-прежнему требует закрытия процедурных пунктов V-1…V-3 из §12.6 и §7 полного ревью и явного подтверждения владельца. Замечание V-1 — содержательное: пока постановка требует «типизированное исключение», а код сознательно следует Конвенциям, трассировка требования расходится с фактом; это правка текста задачи, не кода.

### 12.8. Допущения и ограничения верификации

- Верификация выполнена по незакоммиченному рабочему дереву на HEAD `0bb14cee`. После любых новых правок кода нужен ещё один проход по тем же трём пунктам.
- Ревьювер код не исправлял и коммитов не создавал (условие задачи). Проверки (`phpunit`, `psalm`, `deptrac`, `phpcs`) запускались ревьювером самостоятельно; `.make-check.json` не обновлялся.
- Целевая платформа экспериментов — POSIX/Linux (как CI): `mkfifo`, каталог 0700, `realpath`. Windows-семантика прав не проверялась.
- Наблюдение вне scope, повторно подтверждено: в `apps/console/src/Module/AgentRole/Command/RoleSkillsCommand.php:198` остался близнец прежнего L4 — голый `\RuntimeException('Failed to render JSON output.', 0, $e)`. После этой задачи в кодовой базе два паттерна на одну ситуацию; остаётся кандидатом в отдельную задачу техдолга (бывший N-7).
