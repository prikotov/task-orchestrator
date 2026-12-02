# Ревью: TASK-feat-unified-profile-command-contract — единый контракт consumption `command_profiles` (contract v2)

**Роль:** Ревьювер Бэка Пуаро
**Дата:** 2026-12-01
**Объект:** ветка `task/unified-profile-command-contract`, база `main` `82fdd2ff`; незакоммиченные правки рабочего дерева — 18 изменённых файлов + 1 неотслеживаемый тест
**Задача:** TASK-feat-unified-profile-command-contract

---

## 1. Вердикт

**Change Request.**

- Функциональное ядро изменения **соответствует постановке**: единый контракт слотов реализован у обоих потребителей, матрица сценариев обратной совместимости покрыта тестами, `codex-bridge`/PHAR/`session.json` не затронуты, `[Unreleased]` в `CHANGELOG.md` правомерна по прецеденту и политике релизов.
- **Два блокирующих дефекта** в новой семантике подстановки:
  - **CR-1** — `${var//slot/value}` в `watch-subagent.sh` искажает промпт, содержащий `&` (bash ≥ 5.2 `patsub_replacement` включён по умолчанию). Воспроизведено на реальном скрипте: `Run make check && git push` → `Run make check @user-prompt@user-prompt git push`. Молчаливая порча текста задачи — основание блокировки.
  - **CR-2** — документально заявленная «подстановка внутри элемента» для `@system-prompt`/`@append-system-prompt` в `PiAgentRunnerService` **не реализована** (только точное совпадение элемента), тогда как `watch-subagent.sh` её выполняет. Одна форма профиля даёт расходящийся argv у потребителей — нарушение DoD № 1 «одинаковый профиль → консистентные вызовы».
- Требуют правки в этом PR: неполнота раздела breaking в `CHANGELOG.md` (CR-3), утечка полного промпта в run-log (CR-4), недокументированное ограничение `@user-prompt` для codex-раннера PHP (CR-5), ложные срабатывания валидатора pi-профиля (CR-6), утраченное покрытие fallback-режима (CR-7), несинхронизированный `chains-example.yaml` (CR-8).
- Все проверки репозитория по факту прогонов локально зелёные (§3).

Сводка: 2 блокирующих, 6 важных запросов на изменение (CR-1…CR-8), 7 наблюдений без блокировки (O-1…O-7), 3 пункта готовности PR (B-1…B-3).

## 2. Что ревьюил

| Файл | Предмет |
| :--- | :--- |
| [`src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php) | слот `@user-prompt`, `NAMED_PROMPT_SLOTS`, защита `@file`-резолва, валидатор pi-профиля, внедрение `LoggerInterface` |
| [`src/Module/ChainDefinition/Domain/ValueObject/RoleConfigVo.php`](../../../../src/Module/ChainDefinition/Domain/ValueObject/RoleConfigVo.php) | PHPDoc контракта слотов (только документация) |
| [`src/Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php`](../../../../src/Module/ChainDefinition/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverService.php) | подстановка `@user-prompt` тестовым промптом в `validate:connectivity` |
| [`docs/agents/skills/run-subagent/scripts/watch-subagent.sh`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) | CONTRACT v2: дословный режим, `PROFILE_COMMAND` (строка 7 профиля), fallback-шаблоны, generic-раннер, валидатор |
| [`tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php) | 10 новых тестов, переписанный тест CLI-переопределений |
| [`tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php) | **новый файл (не в индексе)** — эквивалентность argv двух потребителей, 3 кейса |
| [`tests/Unit/Infrastructure/Service/AgentRunner/Pi/PiAgentRunnerTest.php`](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Pi/PiAgentRunnerTest.php) | 9 новых unit-тестов слота/валидатора + `CapturingLoggerStub` |
| [`tests/Unit/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverServiceTest.php`](../../../../tests/Unit/Infrastructure/Service/Connectivity/ProductionLikeConnectivityCommandResolverServiceTest.php) | подстановка слота в connectivity |
| [`CHANGELOG.md`](../../../../CHANGELOG.md), [`docs/guide/roles.md`](../../../../docs/guide/roles.md), [`docs/guide/cli.md`](../../../../docs/guide/cli.md), [`docs/guide/codex.md`](../../../../docs/guide/codex.md), [`docs/guide/extension.md`](../../../../docs/guide/extension.md), [`docs/guide/troubleshooting.md`](../../../../docs/guide/troubleshooting.md), [`docs/agents/skills/run-subagent/SKILL.md`](../../../../docs/agents/skills/run-subagent/SKILL.md), [`docs/agents/skills/run-subagent/README.md`](../../../../docs/agents/skills/run-subagent/README.md), [`docs/agents/skills/task-orchestrator/SKILL.md`](../../../../docs/agents/skills/task-orchestrator/SKILL.md), [`config/chains.yaml`](../../../../config/chains.yaml) | согласованность контракта (10 документов/конфигов) |
| [`.make-check.json`](../../../../.make-check.json) | маркер локального прогона |

Объём: `+1145 / −98` по 18 файлам + 373 строки нового теста. Правок вне скоупа не обнаружено.

## 3. Фактические прогоны

| Команда | Результат | Сжатый вывод |
| :--- | :--- | :--- |
| `vendor/bin/phpunit` (полный набор) | ✅ | `Tests: 1824, Assertions: 5636, Skipped: 2` (02:08) |
| `vendor/bin/phpunit` (затронутые 4 файла) | ✅ | `OK (90 tests, 412 assertions)` |
| `vendor/bin/psalm --no-cache` | ✅ | exit 0, вывода нет |
| `vendor/bin/phpstan analyse` | ✅ | `[OK] No errors` |
| `vendor/bin/phpcs --standard=phpcs.xml.dist src/` | ✅ | без замечаний |
| `vendor/bin/phpmd analyze src` | ✅ | нарушений нет |
| `vendor/bin/deptrac analyse` | ✅ | `Violations 0`, `Errors 0` |
| `validate-md-links` | ✅ | `All internal links valid` (439 файлов) |
| `bin/validate-roles` | ✅ | `All checks passed` |
| `vendor/bin/validate-language` | ⚠ предсуществующие | предупреждения только по `docs/releases/*` (warning mode); по изменённым файлам — чисто |
| Компиляция контейнера: `getPiAgentRunnerServiceService.php` | ✅ | третий аргумент — `monolog.logger` → warning-канал валидатора реально работает, а не `null` |
| Скрипт на реальном `config/chains.yaml` (фейковый `pi` в PATH) | ✅ по контракту, ⚠ по CR-3 | argv: `--mode json -p --provider zai … --system-prompt <abs>/config/prompts/subagent/base_system.md --append-system-prompt docs/agents/roles/team/code_reviewer_backend_puaro.ru.md`, промпт — в stdin |

## 4. Целевые прогоны (воспроизведение дефектов)

### 4.1. CR-1 — искажение промпта с `&` (блокирующее)

Прогон реального `watch-subagent.sh` с временным `chains.yaml`, профиль `fakeworker run --task @user-prompt`, фейковый раннер сохраняет argv:

| Промпт | Что получил раннер |
| :--- | :--- |
| `Run make check && git push` | `Run make check @user-prompt@user-prompt git push` ❌ |
| `echo $(id) `whoami` R&D \& 100% !x` | `echo $(id) `whoami` R@user-promptD & 100% !x` ❌ |

Причина: bash ≥ 5.2 включает `patsub_replacement` по умолчанию (`shopt patsub_replacement` → `on`, проверено на GNU bash 5.3.9), и в `${var//pat/replacement}` символ `&` в replacement разворачивается в совпавший текст, а `\&` — в литеральный `&`. Безопасны: `$(…)`, обратные кавычки, `%`, `!` (не переразворачиваются). Тот же класс проблемы распространяется на путь в `$SYSTEM_PROMPT_FILE`/`$ROLE_FILE`, если он содержит `&`. В PHP искажения нет (`str_replace`), то есть эквивалентность потребителей теряется молча и **никакой тест этого не ловит** (во всех тестах промпт без `&`).

### 4.2. CR-2 — встроенные слоты путей в `PiAgentRunnerService`

Проба `PiAgentRunnerService::buildCommand()` (реальный сервис, стаб-logger):

| Профиль | argv (PHP) | argv (навык) |
| :--- | :--- | :--- |
| `pi --mode json -p --system-prompt=@system-prompt @user-prompt` | `… --system-prompt=@system-prompt … --system-prompt /tmp/probe_sys.md` ❌ | `… --system-prompt=/tmp/…/sys.md …` |
| `pi … -c developer_instructions=@append-system-prompt @user-prompt` | `… developer_instructions=@append-system-prompt … --append-system-prompt /tmp/probe_role.md` ❌ | `… developer_instructions=/tmp/…/role.md …` |

Следствия: (1) литерал `@…` уходит в CLI; (2) дублируется пара `--system-prompt`/`--append-system-prompt`, потому что проверка «флаг уже есть» — точное сравнение элемента.

### 4.3. CR-6 — ложное срабатывание валидатора

Профиль `pi --mode=json -p` (валидная форма `=`-синтаксиса) → warning `--mode json missing`. Валидатор ищет три отдельных токена `--mode`, `json`, `-p` ([`PiAgentRunnerService.php:316-341`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php), [`watch-subagent.sh:550-566`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh)).

### 4.4. O-1 — повтор слота внутри одного элемента

`pi --mode json -p '--prompt=@user-prompt @user-prompt'` → `--prompt=[Задача]: T [Задача]: T` без fail-fast (PHP и навык ведут себя одинаково). Счёт идёт по элементам, а документация обещает fail-fast на «повтор слота».

## 5. Соответствие постановке

| Пункт постановки | Вердикт | Доказательство |
| :--- | :--- | :--- |
| 🔴 Must 1 — навык исполняет профиль дословно + слоты; пустой профиль → fallback + warning | ✅ | [`watch-subagent.sh:510-580`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh), [`watch-subagent.sh:629-648`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh); тесты `unknownCliProfileRunsVerbatimWithoutScriptChanges`, `emptyProfileFallsBackToDeprecatedTemplateWithWarning` |
| 🔴 Must 1a — подстановка значений слотов без искажений | ❌ | CR-1 (промпт с `&`), CR-2 (встроенные слоты путей в PHP) |
| 🔴 Must 2 — `@user-prompt` в PHP, без слота прежнее поведение | ✅ | [`PiAgentRunnerService.php:140-176`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php), [`PiAgentRunnerService.php:250-288`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php); тесты `buildCommandSubstitutesUserPromptSlot*`, `buildCommandAppendsUserPromptStrictlyLastEvenWithAdditions` |
| 🔴 Must 3 — документация контракта + примеры pi/codex/другой CLI | ✅ с уточнениями | [`roles.md:7-58`](../../../../docs/guide/roles.md) (таблица слотов, правила, три примера), [`config/chains.yaml:222-298`](../../../../config/chains.yaml); неточности — CR-5, O-5, O-6 |
| 🔴 Must 4 — тесты: эквивалентность потребителей + unknown-CLI | ✅ с пробелами | [`ProfileContractEquivalenceTest.php`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php) (3 кейса), `unknownCliProfileRunsVerbatimWithoutScriptChanges`; пробелы — CR-1, CR-2, CR-7 |
| 🟡 Should — валидатор pi без `--mode json -p` | ✅ | оба потребителя; неточность — CR-6 |
| ⚫ Won't — ретро-миграция host-конфигов, PHAR | ✅ соблюдено | `config/chains.yaml` правился только в комментариях-примерах; `box.json`/PHAR-скрипты не тронуты |
| План 1 — спека слотов | ✅ | [`roles.md:7-58`](../../../../docs/guide/roles.md) |
| План 2 — verbatim + fallback, extract-метаданные | ✅ | [`watch-subagent.sh:447-580`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh), метаданные (стр. 1-6 профиля) сохранены |
| План 3 — `@user-prompt` в PHP | ✅ | см. Must 2 |
| План 4 — тесты, документация | ✅ | 20 новых/переписанных тестов, 10 документов |
| DoD 1 — «одинаковый профиль → консистентные вызовы (интеграционный тест)» | ⚠ частично | тест есть и зелёный, но не покрывает `&`-промпт (CR-1) и встроенные слоты путей (CR-2) |
| DoD 2 — unknown-CLI исполняется скиллом verbatim | ✅ | `unknownCliProfileRunsVerbatimWithoutScriptChanges` (+ `cliProviderOnlyWarnsInVerbatimGenericProfileMode`) |
| DoD 3 — fallback пустых профилей + warning, `make check` зелёный | ✅ | `emptyProfileFallsBackToDeprecatedTemplateWithWarning`; проверки — §3 (полный прогон зафиксирован маркером, см. B-3) |

## 6. Матрица сценариев обратной совместимости

| Сценарий | Фактическое поведение | Тест |
| :--- | :--- | :--- |
| Роль с командным профилем, `--runner` не задан | verbatim, `RUNNER` = basename профиля | `usesRoleCommandProfileWhen…`, `usesPiProviderModelAndReasoningFromRoleCommandProfile` |
| Явный `--runner` совпал с профилем | verbatim, `--model/--provider/--reasoning` игнорируются + warning | `cliOverridesAreIgnoredInVerbatimProfileModeWithWarning` |
| Явный `--runner` не совпал с профилем | deprecated fallback + warning | `explicitRunnerMismatchIgnoresProfileCommandWithWarning`, `codexRunnerPersistsRollout…` |
| Пустой профиль | deprecated fallback + warning | `emptyProfileFallsBackToDeprecatedTemplateWithWarning` |
| Unknown-CLI (не pi/codex) | verbatim, успех по exit-коду, доступен только `raw` | `unknownCliProfileRunsVerbatimWithoutScriptChanges` |
| `--provider` при не-pi в fallback | жёсткая ошибка (сохранено) | `cliProviderStillFailsForNonPiFallbackTemplate` |
| `--provider` в verbatim (codex/generic) | warning, значение не попадает в argv | `cliProviderOnlyWarnsInVerbatimCodexProfileMode` / `…GenericProfileMode` |
| Дубль `@user-prompt` в профиле | fail-fast до старта раннера | `duplicateUserPromptSlotFailsFastBeforeRunnerLaunch`, `buildCommandRejectsDuplicateUserPromptSlot*` |
| `@file` не перехватывает именованный слот | ✅ (файл `user-prompt` в рабочей директории игнорируется) | `buildCommandNamedSlotsAreNotHijackedByFileResolution`, `…EmbeddedSlotElementIsNotHijacked…` |
| Fallback: явные `--model`/`--reasoning` применяются | код сохранён, **тест утрачен** | — (CR-7) |

Вывод: матрица постановки покрыта; единственный «слепой» угол — сам текст промпта при подстановке (CR-1) и форма встроенного слота путей (CR-2).

## 7. Запросы на изменение

### 🔴 CR-1 (блокирующее). Подстановка слотов искажает промпт с `&` — [`watch-subagent.sh:640-642`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh)

**Что:** три подстановки через `${profile_arg//slot/value}` при `patsub_replacement` (bash ≥ 5.2, по умолчанию `on`) трактуют `&` в значении как ссылку на совпадение и съедают `\` перед `&`.

**Почему блокирует:** молчаливая порча текста задачи — основного payload прогона; воспроизведено на реальном скрипте (§4.1). Затрагивает оба слота с значением переменной (промпт и, реже, пути). PHP-потребитель не затронут → нарушается эквивалентность, которую декларирует задача.

**Что сделать (любой из вариантов, оба совместимы с bash ≥ 4.4, который требует скрипт):**

1. Отключить опцию на блок подстановки:
   ```bash
   patsub_was_on=0
   if shopt -q patsub_replacement 2>/dev/null; then patsub_was_on=1; shopt -u patsub_replacement; fi
   # ... существующий цикл подстановки ...
   [[ "$patsub_was_on" == "1" ]] && shopt -s patsub_replacement
   ```
2. Либо экранировать `&` в значениях перед подстановкой (`${value//&/\\&}` только при `shopt -q patsub_replacement`).

**Критерий приёмки:** новый тест в [`WatchSubagentScriptTest.php`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php) с промптом, содержащим `&&` и `\&`, доказывает дословную доставку; в [`ProfileContractEquivalenceTest.php`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php) — кейс с `&` в `TASK_PROMPT` (argv обоих потребителей эквивалентны).

### 🔴 CR-2 (блокирующее). Встроенные слоты `@system-prompt`/`@append-system-prompt` не подставляются в PHP при заявленной поддержке — [`PiAgentRunnerService.php:347-365`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php)

**Что:** `resolvePromptMarkers()` заменяет только точное равенство элемента (`$value === '@system-prompt'`, `$value === '@append-system-prompt'`), а [`roles.md:22-23`](../../../../docs/guide/roles.md) и комментарий [`PiAgentRunnerService.php:59-64`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php) обещают подстановку внутри элемента — и `watch-subagent.sh`, и `CodexAgentRunnerService::resolvePromptSlots()` её выполняют (`str_contains` + `str_replace`).

**Почему блокирует:** DoD № 1 «один профиль → консистентные вызовы». Для профиля `--system-prompt=@system-prompt` PHP отдаёт CLI литерал слота **и** дублирующую пару `--system-prompt <путь>` (§4.2). Молчаливый неверный запуск.

**Что сделать:** привести Pi-раннер к substring-семантике, как у Codex-раннера (замена внутри элемента для всех трёх слотов), и расширить проверку «флаг уже присутствует» на формы `--system-prompt=…`/`--append-system-prompt=…`, чтобы не дублировать пару. Альтернатива, если менять раннер не хотят: сузить формулировку в [`roles.md:22-23`](../../../../docs/guide/roles.md) до «внутри элемента поддержан только `@user-prompt`» **и** добавить fail-fast/warning на встроенные слоты путей в Pi-профиле. Первый вариант предпочтителен: он убирает расхождение, а не документирует его.

**Критерий приёмки:** тесты `buildCommand` для `--system-prompt=@system-prompt` и `-c model_instructions_file=@system-prompt`; кейс в `ProfileContractEquivalenceTest` для встроенного слота пути.

### 🟡 CR-3. Раздел «Changed (breaking)» неполон — [`CHANGELOG.md:26-29`](../../../../CHANGELOG.md)

**Что:** перечислены игнорирование `--model/--provider/--reasoning` и codex-специфика, но не отражено главное изменение для pi-ролей: в дословном режиме навык **больше не добавляет bootstrap-инструкцию become-role** в `--append-system-prompt` (подставляется путь к файлу роли), а для профилей **без** слота `@append-system-prompt` роль не инжектится вовсе; базовый системный промпт без слота `@system-prompt` тоже не передаётся.

**Доказательство:** прогон на реальном [`config/chains.yaml`](../../../../config/chains.yaml) (§3) даёт `--append-system-prompt docs/agents/roles/team/code_reviewer_backend_puaro.ru.md`; тест `roleSystemPromptFileOverrideReplacesPackagedPromptForPiRunner` фиксирует это же (`--append-system-prompt Работай от лица роли: …` больше не проверяется).

**Что сделать:** добавить третий пункт в breaking-блок («Роли с командным профилем через навык run-subagent: bootstrap-инструкция become-role и базовый промпт больше не добавляются скриптом — профиль обязан содержать `@system-prompt`/`@append-system-prompt`, иначе роль и промпт не инжектятся»).

### 🟡 CR-4. Полный текст промпта попадает в run-log — [`watch-subagent.sh:1245`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh)

**Что:** `log_run "runner_cmd: ${RUNNER_CMD[*]}"` теперь включает подставленный промпт (раньше промпт шёл через stdin, в лог писался только `prompt_bytes`). Подтверждено: в `var/log/watch-subagent/<run>/run.log` появляется вся строка задачи.

**Почему важно:** промпты содержат текст задач, фрагменты кода и иногда чувствительные значения (токены для вставки в файл). По чек-листу функционального ревью «секреты не протекают в код и логи» это регресс относительно прежнего поведения.

**Что сделать:** в дословном режиме логировать безопасную форму — длину/хэш промпта и argv без элемента, содержащего слот (например, `runner_cmd_redacted`, `prompt_bytes=… prompt_sha256=…`), либо маскировать значение слота.

### 🟡 CR-5. `@user-prompt` в PHP для codex-раннера не поддержан, но контракт заявлен общим — [`roles.md:14-18`](../../../../docs/guide/roles.md)

**Что:** таблица «Источник в PHP» описывает единственный PHP-потребитель (Pi), тогда как `CodexAgentRunnerService` слот `@user-prompt` не знает (проверено: `grep user-prompt` по файлу пуст; промпт по-прежнему добавляется последним аргументом, литерал слота пройдёт в CLI). `CHANGELOG.md:16` точен («Поддержан в `PiAgentRunnerService`…»), [`roles.md:7-18`](../../../../docs/guide/roles.md) — нет.

**Почему важно:** правка codex-раннера — вне скоупа задачи (раздел «Out»), но по [`review-functional.md`](../../../../docs/guide/review-functional.md) нереализованное расхождение должно быть **оформлено** — либо отступлением в файле задачи, либо техдолгом (`@todo`/`@techdebt` + задача в `todo/`), либо точной формулировкой в документации. Сейчас нет ни одного из трёх вариантов.

**Что сделать:** явно указать ограничение в [`roles.md`](../../../../docs/guide/roles.md) (слот `@user-prompt` подставляет PHP-оркестратор в pi-раннере; для codex-профилей — задача техдолга) и, при решении отложить, завести задачу техдолга.

### 🟡 CR-6. Валидатор pi-профиля даёт ложные срабатывания — [`PiAgentRunnerService.php:316-341`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php), [`watch-subagent.sh:550-566`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh)

**Что:** признаки `--mode`, `json`, `-p` ищутся как отдельные элементы; валидный профиль `pi --mode=json -p` получает warning «(--mode json missing)» (§4.3). Warning на неверный профиль полезен, на верный — шум, который приучает игнорировать предупреждения.

**Что сделать:** распознавать обе формы (`--mode json` и `--mode=json`), при желании засчитывать `--print` как синоним `-p`; тест на `--mode=json` без warning. Семантику держать одинаковой у PHP и навыка.

### 🟡 CR-7. Утрачено покрытие fallback-режима для явных `--model`/`--reasoning` — [`WatchSubagentScriptTest.php:434`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php)

**Что:** тест `cliOptionsOverrideEnvAndRoleCommandProfile` переписан в `cliOverridesAreIgnoredInVerbatimProfileModeWithWarning`. Ветка `build_runner_command()` с fallback-шаблоном (`--model "$MODEL"`, `--thinking "$REASONING"`) остаётся живой (deprecated, но поддерживаемой), и теперь её поведение не проверяется ни одним тестом — только `--provider`-ошибка (`cliProviderStillFailsForNonPiFallbackTemplate`).

**Что сделать:** вернуть тест fallback-режима: роль без профиля (или `--runner pi` при codex-профиле) + `--model cli-model --reasoning medium` → значения попадают в argv.

### 🟡 CR-8. Пример `chains-example.yaml` не синхронизирован с контрактом — [`chains-example.yaml:17-19`](../../../../docs/agents/skills/task-orchestrator/assets/chains-example.yaml), [`chains-example.yaml:25-37`](../../../../docs/agents/skills/task-orchestrator/assets/chains-example.yaml)

**Что:** «полный пример со всеми возможностями» (ссылка из `task-orchestrator/README.md` и `SKILL.md`) перечисляет только `@system-prompt`/`@append-system-prompt` и содержит pi-профили **без** слота `@append-system-prompt`. По новому контракту такой профиль в навыке роль не инжектит (сам контракт требует: «Профиль обязан быть самодостаточным», [`roles.md:34-38`](../../../../docs/guide/roles.md)).

**Что сделать:** добавить `@user-prompt` в список плейсхолдеров, дополнить активные pi-примеры слотами `--system-prompt "@system-prompt"` и `--append-system-prompt "@append-system-prompt"`, сослаться на [`roles.md`](../../../../docs/guide/roles.md) как источник контракта.

## 8. Наблюдения (без блокировки)

- **O-1.** Fail-fast на дубль считает элементы, а не вхождения: `'--prompt=@user-prompt @user-prompt'` подставляет промпт дважды (§4.4), хотя [`roles.md:27`](../../../../docs/guide/roles.md) обещает «Повтор слота — fail-fast». Либо считать вхождения (`substr_count`/цикл по подстрокам), либо уточнить формулировку до «повтор в разных элементах».
- **O-2.** `containsUserPromptSlot()` и `resolveUserPromptSlot()` дважды сканируют команду ([`PiAgentRunnerService.php:146-147`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php), [`291-303`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php)) — достаточно одного прохода, возвращающего флаг и результат (DRY).
- **O-3.** `warnOnIncompletePiMode()` вызывается на каждый `buildCommand()` (шаги цепочки, ретраи) — при неверном профиле лог получает одинаковый warning многократно. Разумнее один раз на команду/профиль.
- **O-4.** Слот `@append-system-prompt` в навыке подставляет `$ROLE_FILE` как есть; при относительном `--role-file` в argv уходит относительный путь (реальный прогон: `docs/agents/roles/team/…`). PHP-потребитель передаёт путь из `prompt_file`. Стоит абсолютизировать значение слота, чтобы путь не зависел от рабочей директории.
- **O-5.** [`roles.md:11-12`](../../../../docs/guide/roles.md): «добавление нового runner-CLI не требует правок потребителей — только нового профиля». Для навыка верно, для PHP — нет: `AgentDtoMapper::mapToRunAgentCommand()` выбирает раннер по `command[0]` через `AgentRunnerRegistryService`, неизвестное имя → `RunnerNotFoundException`. Формулировку стоит ограничить навыком (или «PHP требует зарегистрированного раннера»).
- **O-6.** [`roles.md:215-221`](../../../../docs/guide/roles.md): пример codex использует `-c 'developer_instructions=@append-system-prompt'`, а следующий абзац объясняет, что этот параметр принимает текст, а слот даёт путь. Пример противоречит собственному предупреждению — заменить значение на текстовую инструкцию или убрать строку из примера.
- **O-7.** `mapfile -d '' PROFILE_COMMAND < <(… | base64 -d)` ([`watch-subagent.sh:466-469`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh)) не проверяет успех декодирования: при сбое `base64` профиль молча станет пустым и запуск уйдёт в deprecated fallback. Плюс `base64 -d` — GNU-форма (BSD/macOS исторически `-D`). Стоит fail-fast, если строка 7 непустая, а массив пуст.

## 9. Границы scope

| Граница из постановки | Факт |
| :--- | :--- |
| `Module/AgentRunner/…/Codex/*` не трогать | ✅ diff по `Codex*` пуст (ограничение зафиксировано в CR-5) |
| PHAR-упаковка | ✅ `box.json`/скрипты сборки не изменены |
| `session.json` | ✅ формат/чтение не тронуты |
| Ретро-миграция host-конфигов | ✅ `config/chains.yaml` — только комментарии-примеры; активные профили уже были с слотами |

## 10. Согласованность документации

Обновлены и согласованы: `CHANGELOG.md`, `docs/guide/roles.md` (новый раздел контракта + 3 примера), `docs/guide/cli.md`, `docs/guide/codex.md`, `docs/guide/extension.md`, `docs/guide/troubleshooting.md`, `docs/agents/skills/run-subagent/SKILL.md`, `docs/agents/skills/run-subagent/README.md`, `docs/agents/skills/task-orchestrator/SKILL.md`, `config/chains.yaml` — устаревших утверждений о `--model/--runner`, о содержимом `@system-prompt` и о fallback-поведении поиском не найдено (`task-via-subagents`/`epic-via-subagents` описывают только `--task-id/--complexity` — правки не требуются; `README*.md` содержат валидные под новым контрактом pi-примеры).

Пробелы: `task-orchestrator/assets/chains-example.yaml` (CR-8), неточности в `roles.md` (CR-5, O-5, O-6), неполный breaking-раздел `CHANGELOG.md` (CR-3).

## 11. `CHANGELOG` и политика релизов

- [`RELEASE-POLICY.md`](../../../../docs/releases/RELEASE-POLICY.md) регулирует подготовку релиза из `main` (ветка `task/release-vX-Y-Z`, обновление `CHANGELOG.md` + `release-plan.md` + задачи) и **не запрещает** рабочую секцию `[Unreleased]` в PR фичи.
- Прецедент прямого аналога: коммит `940a6284` (PR #479, breaking-изменение `--task-id/--complexity`) добавил в ветку фичи ровно `## [Unreleased]` + `### Changed (breaking)`; при релизе 0.15.0 секция была сведена в `### Несовместимость`. Текущая правка идёт тем же путём → **правомерна**.
- Заголовок `### Changed (breaking)` не из Keep-a-Changelog 1.1.0, но повторяет проектную практику (`940a6284`); на финализации релиза блок стоит свести в `### Несовместимость`, как в 0.15.0 (информационно, не CR).
- Содержательно раздел неполон — CR-3.

## 12. Готовность PR

- **B-1.** [`ProfileContractEquivalenceTest.php`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php) — **не в индексе** (untracked). Без него DoD № 1 в PR не поставляется; добавить в коммит.
- **B-2.** Задача в `todo/TASK-feat-unified-profile-command-contract.todo.md`: `status: in_progress`, чекбоксы DoD не отмечены. По `AGENTS.md` до запроса апрува статус → `done`, файл → `todo/done/`, ссылки в связанных задачах обновлены.
- **B-3.** [`.make-check.json`](../../../../.make-check.json) указывает на `82fdd2ff` (= текущий `HEAD`). [`bin/local-check-proof`](../../../../bin/local-check-proof) требует `marker.commit == HEAD^`: если правки уйдут одним коммитом вместе с маркером — условие выполнится; если код отдельным коммитом — маркер нужно перегенерировать `make check` **после** кодового коммита и закоммитить последним.

## 13. Чек-лист функционального ревью

- [x] Изменения сопоставлены с постановкой и критериями приёмки (§5)
- [ ] Отклонения оформлены допустимым способом — **нет** для codex/`@user-prompt` (CR-5)
- [ ] Уязвимостей нет; секреты не протекают в логи — **регресс** по логам (CR-4); инъекций нет (argv-массив, без `eval`, `&`-дефект — порча данных, не RCE)
- [x] Строгие типы; нет N+1, мёртвого кода, магических чисел (замечание стиля — O-2, O-3)
- [x] Именование, DTO, PHPDoc соответствуют конвенциям (неточности PHPDoc — часть CR-2)
- [x] Подавлений анализаторов не добавлено; существующее `@psalm-suppress` в `PiAgentRunnerService` — предсуществующее, не в скоупе
- [ ] Тесты соответствуют конвенциям, ложного покрытия нет — **пробелы** CR-1/CR-2/CR-7

---

**Итог:** изменение по сути правильное и аккуратно оформленное (документация, тесты, scope-дисциплина на высоком уровне), но в текущем виде выпускать нельзя: подстановка слотов портит промпты с `&` (CR-1) и расходится с задокументированной семантикой для встроенных слотов путей (CR-2). После правки CR-1…CR-8 и пунктов B-1…B-3 — повторное ревью (достаточно точечного прохода по дельте).

---

## 14. Верификационное ревью (2026-12-01 01:10), после доработки

**Роль:** Ревьювер Бэка Пуаро
**Дата:** 2026-12-01 01:10
**Объект:** та же ветка `task/unified-profile-command-contract`, HEAD `82fdd2ff`; рабочее дерево — 20 изменённых файлов + 3 untracked (включая этот отчёт, `ProfileContractEquivalenceTest.php` и задачу техдолга). Код ревьювером не исправлялся.
**Границы проверки:** только устранение CR-1…CR-8 (§7) и наблюдений O-1…O-7 (§8). Полного повторного прохода по §2–§6 не было. Пункты B-1…B-3 — процессные шаги финализации, проверены как отложенные и содержательный вердикт не блокируют.

Разделы §1–§13 — запись прохода 2026-12-01 00:42; актуальный вердикт — в конце этого раздела.

### Результат по замечаниям

| Замечание | Результат |
| :--- | :--- |
| 🔴 CR-1 — искажение промпта с `&` | **Устранено** |
| 🔴 CR-2 — встроенные слоты путей в PHP | **Устранено** |
| 🟡 CR-3 — неполный breaking-раздел `CHANGELOG` | **Устранено** |
| 🟡 CR-4 — утечка промпта в run-log | **Устранено** |
| 🟡 CR-5 — ограничение `@user-prompt` для codex | **Устранено** (остаток V-R-1, не блокирует) |
| 🟡 CR-6 — ложный warning валидатора на `--mode=json` | **Устранено** |
| 🟡 CR-7 — утраченное покрытие fallback `--model/--reasoning` | **Устранено** |
| 🟡 CR-8 — несинхронизированный `chains-example.yaml` | **Устранено** (остаток V-R-2, не блокирует) |
| ⚪ O-1 — дубль слота внутри элемента | **Устранено** |
| ⚪ O-2 — двойное сканирование команды | **Устранено** |
| ⚪ O-3 — повтор warning на каждый `buildCommand()` | **Не устранялось; пропуск принят** |
| ⚪ O-4 — относительный путь в `@append-system-prompt` | **Устранено** |
| ⚪ O-5 — неточность про новый runner-CLI | **Устранено** |
| ⚪ O-6 — противоречивый codex-пример | **Устранено** |
| ⚪ O-7 — сбой `base64 -d` уходил в fallback | **Устранено** (остаток V-R-3, не блокирует) |

### CR-1 — подстановка слотов больше не портит `&` (устранено)

[`watch-subagent.sh:675-698`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) снимает `patsub_replacement` (`shopt -u`) на блок подстановки и восстанавливает исходное состояние после цикла; на bash < 5.2 и при выключенной опции — no-op. Механизм проверен независимо: при включённой опции `${p//@user-prompt/$v}` даёт `@user-prompt@user-prompt` в replacement, после `shopt -u` — дословное значение.

Прогон реального скрипта с профилем `fakeworker run --task @user-prompt` и промптом ``Run make check && git push R\&D $(id) `whoami` "100% done"`` дал в argv ровно этот текст (без искажений), stdin пуст. Регрессии: [`verbatimProfileDeliversPromptWithAmpersandsVerbatim`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php) и [`bothConsumersDeliverPromptWithAmpersandsVerbatim`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php) — зелёные. Критерий приёмки CR-1 выполнен.

### CR-2 — встроенные слоты путей в PHP (устранено)

[`PiAgentRunnerService::resolvePromptMarkers()`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php) переведён на substring-семантику для `@system-prompt`/`@append-system-prompt`; [`hasSystemPromptFlag()`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php) распознаёт и отдельный флаг, и `--system-prompt=...`, поэтому пара не дублируется. Проба реального `buildCommand()`:

| Профиль | Результат |
| :--- | :--- |
| `pi --mode json -p --system-prompt=@system-prompt @user-prompt` | `--system-prompt=/tmp/...`, литералов слотов нет, флаг ровно один |
| `pi ... -c model_instructions_file=@append-system-prompt @user-prompt` | `-c model_instructions_file=/tmp/...`, литералов нет |
| `pi ... --append-system-prompt=@append-system-prompt --user-prompt-x=@user-prompt` | встроенные формы подставлены, дубля пары нет |

Тесты: `buildCommandResolvesEmbeddedSystemPromptSlotInsideElement`, `buildCommandResolvesSystemPromptSlotInTomlStyleElement`, `buildCommandResolvesEmbeddedAppendPromptSlotWithoutDuplicatePair` ([`PiAgentRunnerTest.php`](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Pi/PiAgentRunnerTest.php)); интеграционный `bothConsumersBuildEquivalentArgvForEmbeddedPathSlots` ([`ProfileContractEquivalenceTest.php`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php)) — зелёные. DoD № 1 для встроенных форм восстановлен.

### CR-3 — breaking-раздел `CHANGELOG` (устранено)

В [`CHANGELOG.md:28-32`](../../../../CHANGELOG.md) добавлен третий пункт breaking-блока: роли с командным профилем через навык больше не получают bootstrap-инструкцию become-role и базовый промпт от скрипта; профиль обязан содержать `@system-prompt`/`@append-system-prompt`. Формулировка соответствует фактическому поведению (проверено прогоном на реальном `config/chains.yaml`: argv содержит абсолютные пути к `base_system.md` и файлу роли).

### CR-4 — маскирование промпта в run.log (устранено)

[`watch-subagent.sh:1310-1325`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) в дословном режиме со слотом пишет `runner_cmd_redacted:` (элемент заменён на `<user-prompt masked>`) и `prompt_fingerprint:` (длина + SHA-256); полный `runner_cmd` остаётся только в fallback-режиме, где промпт идёт через stdin. Прогон с промптом-маркером `Deploy secret-token-abc123...` дал в логе `runner_cmd_redacted: fakeworker run --task <user-prompt masked>`, `prompt_fingerprint: bytes=58 sha256=...`; поиск промпта в логе — 0 вхождений. Тесты `runLogMasksPromptInVerbatimMode` и `runLogKeepsFullRunnerCmdInFallbackMode` — зелёные.

### CR-5 — ограничение codex-раннера оформлено (устранено, остаток V-R-1)

[`docs/guide/roles.md:22-27`](../../../../docs/guide/roles.md) явно фиксирует: `@user-prompt` в PHP поддержан только `PiAgentRunnerService`, codex-раннер слот не подставляет; до закрытия техдолга не использовать слот в PHP-профилях codex-ролей. В [`CodexAgentRunnerService.php:107-113`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php) стоит `@techdebt 2026-12-01` с причиной и ссылкой на задачу; задача [`todo/backlog/TASK-techdebt-codex-user-prompt-slot.todo.md`](../../../../todo/backlog/TASK-techdebt-codex-user-prompt-slot.todo.md) заведена (status `backlog`, DoD, план).

**V-R-1 (не блокирует).** В `@techdebt`-комментарии путь указан как `todo/TASK-techdebt-codex-user-prompt-slot.todo.md`, фактически файл лежит в `todo/backlog/`. Поправить путь в этом же коммите — иначе ссылка для читателя битая; на содержательный вердикт не влияет.

### CR-6 — валидатор понимает `--mode=json` (устранено)

PHP: [`hasPiModeJsonFlag()`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php) принимает и `--mode json`, и `--mode=json`; навык: цикл в [`watch-subagent.sh:575-585`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) аналогично. Тесты `buildCommandDoesNotWarnForEqualsFormModeFlag` и `piProfileWithEqualsFormFlagsDoesNotWarn` — зелёные; ложный warning на валидный профиль снят, семантика потребителей совпадает.

### CR-7 — покрытие fallback `--model/--reasoning` (устранено)

Тест [`fallbackTemplateAppliesExplicitModelAndReasoning`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php) возвращён: роль без профиля + `--runner pi --model cli-model --reasoning medium` → argv fallback-шаблона содержит `--model cli-model` и `--thinking medium`. Ветка остаётся покрытой.

### CR-8 — `chains-example.yaml` синхронизирован (устранено, остаток V-R-2)

Активные pi-профили `analyst`/`developer`/`reviewer` дополнены парой `--append-system-prompt "@append-system-prompt"`, в шапку добавлен `@user-prompt`, есть ссылка на `docs/guide/roles.md` ([`chains-example.yaml:16-24,39-74`](../../../../docs/agents/skills/task-orchestrator/assets/chains-example.yaml)). Критерий CR-8 (активные примеры) выполнен.

**V-R-2 (не блокирует).** Закомментированные продвинутые примеры `developer_with_fallback` и `developer_with_tools` по-прежнему без `@append-system-prompt`; шапка файла уже требует самодостаточности профиля, поэтому при следующем касании файла их стоит привести к контракту. Вне критерия CR-8 (там речь об активных примерах), на вердикт не влияет.

### Наблюдения

* **O-1 — устранено.** Оба потребителя считают вхождения, а не элементы: PHP — `substr_count` ([`resolveUserPromptSlot()`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php)), навык — цикл `while` ([`watch-subagent.sh:544-562`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh)). Тесты `buildCommandRejectsDuplicateUserPromptSlotWithinSingleElement` и `duplicateUserPromptSlotWithinSingleElementFailsFast` — зелёные.
* **O-2 — устранено.** `containsUserPromptSlot()` удалён, сканирование и подстановка собраны в `resolveUserPromptSlot()`; дублирования логики нет.
* **O-3 — пропуск принят.** Warning по-прежнему возможен на каждый `buildCommand()`; это идемпотентное сообщение в лог, функционального дефекта нет. Дедупликация потребовала бы состояния на профиль; согласованный пропуск не блокирует.
* **O-4 — устранено.** [`watch-subagent.sh:234`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) абсолютизирует `ROLE_FILE`; реальный прогон на `config/chains.yaml` дал абсолютный `--append-system-prompt /home/.../code_reviewer_backend_puaro.ru.md`, как и PHP-потребитель.
* **O-5 — устранено.** [`roles.md:11-14`](../../../../docs/guide/roles.md): добавление нового CLI не требует правок навыка, но PHP-оркестратору нужен зарегистрированный раннер (`RunnerNotFoundException`).
* **O-6 — устранено.** Codex-пример использует `-c model_instructions_file=@system-prompt`, а следующий абзац объясняет, что `developer_instructions` принимает текст, а не путь ([`roles.md:215-233`](../../../../docs/guide/roles.md)); противоречие снято.
* **O-7 — устранено.** [`watch-subagent.sh:476-483`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) fail-fast, если строка 7 непуста, а массив после `base64 -d` пуст. Проверено подменой `base64` на failing-заглушку: exit 1, сообщение «команда профиля роли ... пуста после декодирования base64», раннер не стартует. **V-R-3 (не блокирует):** `base64 -d` остаётся GNU-формой; для BSD/macOS понадобится `-D`/fallback — вне критерия O-7 (там требовался fail-fast).

### Повторные прогоны (2026-12-01, 01:00–01:10)

| Команда | Результат |
| :--- | :--- |
| `vendor/bin/phpunit` (полный набор) | ✅ `OK, but some tests were skipped!` — `Tests: 1837, Assertions: 5706, Skipped: 2` (02:05); +13 тестов к проходу 00:42 (было 1824/5636) |
| `vendor/bin/phpunit` (RunSubagent) | ✅ `OK (57 tests, 364 assertions)` |
| `vendor/bin/phpunit` (Pi + Connectivity) | ✅ `OK (46 tests, 118 assertions)` |
| `vendor/bin/psalm --no-cache` | ✅ `No errors found` (168 info, не ошибки) |
| `vendor/bin/phpstan analyse --no-progress` | ✅ `[OK] No errors` |
| `make deptrac`, `make phpmd`, `make phpcs`, `make md-links`, `make validate-todo`, `make validate-roles` | ✅ exit 0 по каждой цели |
| `vendor/bin/coding-standard-verify`, `coding-standard-di-check` | ✅ exit 0 |
| `make validate-language` | ⚠ предсуществующие предупреждения (20 файлов: `docs/releases/*` и два несвязанных docs-файла, warning mode); по изменённым файлам чисто |
| `php vendor/bin/todo-md validate TASK-techdebt-codex-user-prompt-slot` | ✅ `Validated 1 file(s): 0 error(s), 0 warning(s)` |
| `git diff --check` | ✅ чисто |
| Скомпилированный контейнер `getPiAgentRunnerServiceService.php` | ✅ третий аргумент — `monolog.logger` (валидатор пишет в warning-канал, а не в `null`) |

Ручные пробы: (1) реальный `config/chains.yaml` + фейковый `pi` — argv корректен, путь роли абсолютный, промпт в лог не попал; (2) профиль `fakeworker run --task @user-prompt` с `&&`, `\&`, `$()` и обратными кавычками — argv дословный, stdin пуст, run-log с маской и отпечатком; (3) PHP-проба встроенных слотов — литералов не осталось, дублей пар нет; (4) failing-`base64` — fail-fast до старта раннера. `lint:container` в этом проекте неприменим (кастомное console-приложение без `getKernel()`); вместо него проверен скомпилированный сервис-файл.

### Вердикт

**CR-1…CR-8 устранены. O-1, O-2, O-4, O-5, O-6, O-7 устранены; O-3 — принятый обоснованный пропуск. Содержательный вердикт — апрув.**

Замечания, блокирующие выпуск, сняты: подстановка слотов больше не искажает `&` (CR-1), встроенные формы слотов путей работают в PHP и совпадают с навыком (CR-2), breaking-раздел полон (CR-3), промпт не утекает в run-log (CR-4), ограничение codex оформлено техдолгом (CR-5), валидатор не шумит на `--mode=json` (CR-6), fallback-покрытие восстановлено (CR-7), пример chains синхронизирован (CR-8).

Не блокируют и повторного ревью не требуют: **V-R-1** (путь в `@techdebt`-комментарии — поправить на `todo/backlog/...` в этом же коммите), **V-R-2** (закомментированные примеры `chains-example.yaml`), **V-R-3** (BSD/macOS-форма `base64 -d`).

**B-1…B-3 — отложенные шаги финализации, вне содержательного вердикта.** На момент прохода: `ProfileContractEquivalenceTest.php` существует и зелёный, но ещё не в индексе (B-1 — включить в коммит); задача `in_progress`, DoD не отмечены (B-2 — `done` + `todo/done/` до запроса апрува); `.make-check.json` указывает на `82fdd2ff` = текущий HEAD, обновлён после последней правки (01:01) — при коммите всех правок одним коммитом с маркером последним условие `marker.commit == HEAD^` выполнится (B-3).

**Рефлексия по запросу:** сложность 4/10 (верификация дельты по 8 CR и 7 наблюдениям), уровень контекста 9/10 (отчёт предыдущего прохода, постановка, рабочее дерево и тесты в распоряжении), риск ошибки 3/10 (ключевые дефекты воспроизведены прогонами, остаточная неопределённость — только в трактовке необязательных остатков V-R-1…V-R-3). Запрос не является проблемным по формуле AGENTS.md.