# Итоговая QA-проверка: TASK-feat-unified-profile-command-contract — контрактная матрица, мутационная чувствительность, полные прогоны, DoD (QA sign-off)

**Роль:** Тестировщик Бэка Хаус (qa_backend)
**Дата:** 2026-12-01
**Объект:** ветка `task/unified-profile-command-contract` — незакоммиченное рабочее дерево на базе `c95e589b` (39 изменённых файлов + 8 untracked), финальное состояние перед PR
**Задача:** TASK-feat-unified-profile-command-contract
**Этап:** QA по RACI. Входные материалы: решение владельца 2026-12-01 (Comments задачи), ревью Пуаро [`docs/agents/reports/code-reviewer-backend/2026-12-01_18-57_unified-profile-fail-fast-review.md`](../../code-reviewer-backend/2026-12-01_18-57_unified-profile-fail-fast-review.md) (§10 — верификация CR-1/CR-2), ревью Локи [`docs/agents/reports/system-architect-loki/2026-12-01_22-42_unified-profile-contract-re-review.md`](../../system-architect-loki/2026-12-01_22-42_unified-profile-contract-re-review.md) (верификация A-CR-1)

🧩 сложность запроса: 8 из 10 — контрактная матрица на 4 потребителей (bash, `agent:run`, цепочки, dynamic-цикл), мутационные пробы на финальном рабочем дереве, полный phpunit+psalm, аудит DoD построчно.
🗂️ уровень контекста: 8 из 10 — постановка, файл задачи с решением владельца, два верифицированных ревью.
🛡️️ риск ошибки: 6 из 10 — главный риск: мутационные пробы касаются дерева, объявленного финальным перед PR; купирован копией файла + md5-верификацией восстановления каждого файла (раздел 3).

---

## 1. Вердикт

**QA sign-off выдан.** Все ячейки контрактной матрицы подтверждены тестами и статическим анализом; мутационная чувствительность трёх ключевых защит доказана (5 проб, каждая ловится минимум одним тестом, дерево восстановлено побайтово); полный phpunit и psalm зелёные; DoD выполнен построчно с учётом отмены владельцем пункта «fallback сохранён».

Блокирующих замечаний по коду и тестам нет. Перед merge остаются два организационных пункта финализации PR (QA-1): перегенерация `make check` на финальном дереве и коммит маркера `.make-check.json` последним коммитом (те же B-1/B-2 Пуаро, §9 — остаются в силе); запись DoD-5 в файле задачи содержит устаревшие числа прогона.

Код не правился. Мутации — временные, с гарантированным восстановлением (протокол в разделе 3).

## 2. Контрактная матрица финального состояния (пункт 1 задания)

### 2.1. Пустой профиль → fail-fast у всех потребителей — ✅

| Потребитель | Защита | Тесты (все зелёные) |
| :--- | :--- | :--- |
| bash (`watch-subagent.sh`) | `apply_role_profile_defaults()`: пустая строка 7 / пустой base64 → `exit 1` до старта раннера | `emptyProfileFailsFastWithValidationError` (текст + `assertFileDoesNotExist(runnerCaptureFile)`), `missingChainsConfigFailsFast`, `brokenYamlChainsConfigFailsFast` |
| `agent:run` | `RunAgentCommandHandler`: `roleConfig === null \|\| command === []` → `InvalidArgumentException` до запуска | `RunAgentCommandHandlerTest::roleWithoutProfileFailsFast`, `RunCommandTest::roleWithoutProfileFailsFastWithActionableHint`, `AgentRunCommandProfileIntegrationTest::roleWithoutProfileFailsFastWithExecutableHint` |
| цепочки (static) | `PiAgentRunnerService::buildCommand`, `CodexAgentRunnerService::buildCommand`, `ChainExecution\PromptFormatterService::buildAgentInvocation` → `InvalidArgumentException` | `buildCommandThrowsWhenCommandIsEmpty` ×2, `Chain\PromptFormatterServiceTest::buildAgentInvocationThrowsWhenCommandIsEmpty` |
| dynamic-цикл | `DynamicLoop\PromptFormatterService::buildAgentInvocation` → `InvalidArgumentException` | `DynamicLoop\PromptFormatterServiceTest::buildAgentInvocationThrowsWhenCommandIsEmpty` |

Сообщение единое у всех шести PHP/bash-точек: «У роли "X" нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml». Grep подтверждает ровно 6 копий, fallback-строк нет.

### 2.2. Проверки согласованности `--runner`/`--model`/`--provider`/`--reasoning` — ✅

**bash — все четыре флага:** расхождение — `explicitRunnerMismatchFailsFast`, `cliModelMismatchWithProfileFailsFast`, `cliReasoningMismatchWithProfileFailsFast`, `cliProviderMismatchWithProfileFailsFast` + `cliProviderMismatchWithGenericProfileFailsFast`; совпадение — `explicitRunnerMatchingRoleCommandProfileRunsProfileVerbatim`, `cliProviderMatchingProfileRunsProfileVerbatim`, `cliOverridesMatchingProfileRunSuccessfully` (runner+model+reasoning вместе); отсутствие — no-op, `usesRoleCommandProfileWhenRunnerModelAndReasoningAreNotExplicit`. Сообщение включает подсказку «измените командный профиль» и явную формулировку «в профиле не задан» вместо `('')` (O-5 закрыт, `runnerMismatchMessageIncludesProfileHint`).

**agent:run — `--runner`/`--model`:** расхождение — на трёх уровнях: unit-handler (`RunAgentCommandHandlerTest::explicitRunnerMismatchFailsFast`, `explicitModelMismatchFailsFast`, `explicitModelWithoutProfileModelFailsFast`), unit-CLI (`RunCommandTest::runnerMismatchFailsFastWithProfileHint`, `modelMismatchFailsFastWithProfileValue`), интеграционный (`AgentRunCommandProfileIntegrationTest::runnerMismatchAgainstRealProfileFailsFast`, `modelMismatchAgainstRealProfileFailsFast`); совпадение — `explicitRunnerMatchingProfileIsAccepted`, `runnerPassedMatchingProfileIsNoOp`; отсутствие — `runCommandBuildsArgvFromRoleCommandProfile`, `executeWithRequiredOptions`. Проверка `--model` срабатывает и при отсутствии модели в профиле («модель в профиле не задана»).

**`--provider`/`--reasoning` в `agent:run` опций нет — это осознанная асимметрия, задокументированная честно:** таблица [`docs/guide/cli.md`](../../../../docs/guide/cli.md) (раздел `agent:run`) содержит только `--runner`/`--model`; в [`docs/guide/roles.md`](../../../../docs/guide/roles.md) формулировка четырёх флагов стоит в контексте `watch-subagent.sh`. Соответствует записи Comments о PHP-паритете («--runner/--model — проверки согласованности», вариант A владельца). Нарушения контракта не образует (см. QA-4).

### 2.3. env-переопределения не действуют — ✅

- bash: `envRunnerModelProviderAndReasoningDoNotInfluenceCommand` — `RUNNER/PROVIDER/MODEL/REASONING` из окружения не попадают в команду; `RUNNER="$PROFILE_RUNNER"`… инициализируются только из профиля (строки 537–540). `WATCH_CODEX_EPHEMERAL`, `PROFILE_VERBATIM` — по grep отсутствуют в коде и скрипте.
- PHP: grep `getenv`/`$_ENV`/`Dotenv` по всем шести файлам потребления профиля и по диффу `src/`+`apps/` — пусто. Env читается только прокси/мостом (вне контракта команды).

### 2.4. Модель из запроса не инжектится в argv — ✅

- `PiAgentRunnerTest::buildCommandDoesNotInjectRequestModelIntoExplicitCommand`, `CodexAgentRunnerTest::buildCommandDoesNotInjectRequestModelIntoExplicitCommand` + `buildCommandKeepsModelFromProfileCommand` + `buildCommandDoesNotAddModelWhenNotProvided`, `Chain\PromptFormatterServiceTest::buildAgentInvocationDoesNotInjectRequestModel`, `DynamicLoop\PromptFormatterServiceTest::buildAgentInvocationDoesNotInjectRequestModel` — все утверждают отсутствие модели запроса и ровно один `--model` из профиля.
- В `RunAgentCommandHandler::buildRequest()` модель уходит только метаданными (комментарий-контракт); сквозной grep `--model` по `src/`+`apps/` — только чтение/проверка согласованности, добавлений нет.

### 2.5. Профиль с абсолютным путём раннера — ✅ (agent:run, dynamic-цикл; цепочки — предсуществующее)

| Путь | Механизм | Тесты |
| :--- | :--- | :--- |
| `agent:run` | `basename($roleCommand[0])` в `RunAgentCommandHandler` | `RunAgentCommandHandlerTest::profileWithAbsoluteRunnerPathResolvesBasenameRunner` |
| dynamic-цикл | `basename` в fallback-ветке `AgentDtoMapper` + интеграционная цепочка до реестра | `AgentDtoMapperTest::mapToRunAgentCommandResolvesRunnerNameByBasenameFromAbsoluteCommandPath`, `RunDynamicLoopAgentServiceProfileIntegrationTest::dynamicLoopResolvesAbsoluteRunnerPathInRegistryByBasename` (реестр с `codex` первым — ловит пустое/сырое имя через `getDefault()`) |
| цепочки (static) | `ExecuteAgentStepService::extractRunnerNameFromCommand()` — `basename`, предсуществующий код (вне диффа) | прямого теста на абсолютный путь нет (QA-3, тест-долг) |
| bash | `basename` в `$extractRunner`/PHP-heredoc `load_role_profile` | `explicitRunnerMatchingRoleCommandProfileRunsProfileVerbatim` и профиль-фикстуры |

### 2.6. codex-профиль verbatim, ответ из JSONL — ✅

- bash: `codexRunnerCompletesOnTurnCompletedAndExtractsItemText`, `codexRunnerPrefersTurnCompletedItemsOverItemCompletedFallback`, `codexRunnerFailsOnTurnFailed`, `codexRunnerPersistsRolloutPerProfileFlags`.
- PHP: `CodexAgentRunnerTest::runStreamsChunkedJsonlAndFlushesLastLineWithoutNewline`, `runHandlesEmptyOutputWithoutCrash`, `runReturnsErrorWhenProcessExitsBeforeTurnCompleted`, TOML-экранирование append-слота (`buildCommandEscapesTomlInAppendContent`).
- Ограничение известно и задокументировано: слот `@user-prompt` в codex-раннере не поддержан (`@techdebt`, задача `TASK-techdebt-codex-user-prompt-slot`) — S-2 ревью Локи, не блокирует.

### 2.7. Эквивалентность bash ↔ PHP — ✅

`ProfileContractEquivalenceTest` — ровно 6 кейсов (слот `@user-prompt`, встроенный слот, промпт с `&`, встроенные path-слоты, все слоты в одном элементе, дефолтный канал без слота), в прогоне сьюта: 60 тестов / 418 assertions, OK.

## 3. Мутационная чувствительность трёх ключевых защит (пункт 2 задания)

Протокол каждой пробы: `cp` файла в `/tmp/qa-mutation-backup/` → точечная мутация (python, 1 вхождение, assert на уникальность) → целевой прогон → восстановление из копии → **сверка md5 с зафиксированным до проб значением**. Все 4 файла восстановлены побайтово (md5 совпали); `git status`/`git diff --stat` после проб идентичны исходному состоянию (39 файлов, 1665/830).

| № | Защита | Мутация | Ожидание и факт (тест ПАДАЕТ) |
| :--- | :--- | :--- | :--- |
| M1 | fail-fast пустого профиля (bash) | `exit 1` заменён на fallback-шаблон `('pi','--mode','json','-p')` + `return 0` | `emptyProfileFailsFastWithValidationError` — падает: сообщение «нет командного профиля» не появляется (вместо него — mismatch раннера из профиля-заглушки). Тест ловит |
| M2 | fail-fast пустого профиля (PHP, Pi) | throw заменён на `if ($command === []) { $command = ['pi','--mode','json','-p']; }` | `PiAgentRunnerTest::buildCommandThrowsWhenCommandIsEmpty` — «Failed asserting that exception … is thrown». Тест ловит |
| M3 | проверка согласованности (bash, `--runner`) | `exit 1` → `:` (mismatch → no-op) | `explicitRunnerMismatchFailsFast` — «Failed asserting that 0 is not identical to 0»: скрипт молча запускает раннер с чужим `--runner`. Тест ловит опасное тихое поведение |
| M4 | проверка согласованности (PHP, `--runner`) | условие → `if (false)` | Падают все три уровня: `RunAgentCommandHandlerTest::explicitRunnerMismatchFailsFast` (исключение не брошено), `RunCommandTest::runnerMismatchFailsFastWithProfileHint` (exit 0 ≠ 1), `AgentRunCommandProfileIntegrationTest::runnerMismatchAgainstRealProfileFailsFast` (exit 0 ≠ 1). Тесты ловят |
| M5 | `basename` в `AgentDtoMapper` | `basename(...)` → сырой `command[0]` | Unit: `AgentDtoMapperTest::mapToRunAgentCommandResolvesRunnerNameByBasenameFromAbsoluteCommandPath` — `'pi'` ≠ `'/usr/local/bin/pi'`. Интеграционный: `RunDynamicLoopAgentServiceProfileIntegrationTest` — `RunnerNotFoundException: Agent runner "/usr/local/bin/pi" not found` (цепочка `RunDynamicLoopAgentService:259` → реестр). Тесты ловят |

Вывод: снятие любой из трёх защит детектируется тестами; у защиты согласованности `agent:run` детекция сработала на всех трёх уровнях (unit-handler, unit-CLI, integration), у защиты basename — и на ассерте имени, и на исключении реестра. Проверки `--model`/`--provider`/`--reasoning` — тот же механизм, что M3/M4, с собственными тестами (раздел 2.2).

## 4. Полные прогоны (пункт 3 задания)

| Команда | Результат |
| :--- | :--- |
| `vendor/bin/phpunit` (полный, финальное дерево) | ✅ `OK, but some tests were skipped! Tests: 1872, Assertions: 5888, Skipped: 2` (02:03) — 2 штатных env-зависимых пропуска предсуществующих интеграционных тестов; совпадает с финальной верификацией Локи (1872/5888) |
| `vendor/bin/psalm --no-cache` | ✅ ошибок нет (173 info-замечания — известные информационные, вне ошибок; выход 0) |
| Матричные наборы (до мутаций): bash-сьюты `RunSubagent/`, `AgentRunCommandProfileIntegrationTest`, `tests/Integration/Module/DynamicLoop/`, unit-набор handler+CLI+mapper, раннеры+форматтеры | ✅ 60/418, 4/31, 1/8, 48/170, 275/693 — все OK |

`make check` целиком сознательно не запускался: перезаписал бы маркер `.make-check.json`, который в этом PR является проверяемым артефактом (та же причина у Пуаро §8.2 и Локи). Ядро гейта (phpunit + psalm) выполнено полностью.

## 5. DoD задачи построчно (пункт 4 задания)

| DoD | Статус | Подтверждение |
| :--- | :--- | :--- |
| «Один и тот же профиль даёт консистентные вызовы в обоих потребителях (`ProfileContractEquivalenceTest`, 6 кейсов; QA-мутационная проверка Хауса)» — [x] | ✅ подтверждено | Тест существует, ровно 6 кейсов, зелёный (§2.7). QA-мутационная проверка выполнена настоящим отчётом (M1–M5). Оговорка: эквивалентность шпильшует pi-семейство; codex-слот — `@techdebt` (S-2 Локи), DoD в границах своей формулировки |
| «Профиль с unknown-CLI исполняется скиллом verbatim (тесты `unknownCliProfileRunsVerbatim…`)» — [x] | ✅ подтверждено (форма) | Тест `unknownCliProfileRunsVerbatimWithoutScriptChanges` зелёный (дословный argv, промпт с `&`). Формулировка «тесты» во множественном числе: прямой тест один, плюс смежный `cliProviderMismatchWithGenericProfileFailsFast` на generic-профиль (QA-2, косметика формулировки) |
| «Fallback для пустых профилей сохранён + warning» — [ ] | ⛔ отменено владельцем (2026-12-01, Comments) | Проверяется в новой редакции «fallback удалён полностью»: grep — `PROFILE_VERBATIM`, `WATCH_CODEX_EPHEMERAL`, deprecated-шаблоны, env-чтения отсутствуют; пустой профиль → fail-fast у всех потребителей (§2.1) + мутационное доказательство M1/M2. Оформление отступления (чекбокс без галочки + явная запись в Comments с причиной и решением владельца) корректно |
| «Fallback удалён; роль без командного профиля → fail-fast; `--runner`/`--provider`/`--model`/`--reasoning` — проверки согласованности; env-переопределения удалены» — [x] | ✅ подтверждено | §2.1–2.3: fail-fast ×4 потребителя; bash — все 4 флага (совпадение/отсутствие/расхождение); `agent:run` — `--runner`/`--model` (по записи Comments о PHP-паритете, вариант A); env не действуют в bash и PHP. Асимметрия «4 флага в bash против 2 в agent:run» задокументирована в cli.md (QA-4) |
| «`make check` репозитория зелёный (1843 теста, 5734 assertions)» — [x] | ⚠️ устаревшие числа | Финальный набор: **1872 теста / 5888 assertions** (мой полный прогон — OK; эволюция: 1843 → 1869 у Пуаро §10 → 1872 у Локи). Зелёность финального дерева подтверждена, но запись в задаче и маркер `.make-check.json` (ссылается на `c95e589b`, epoch 1796140418) требуют обновления перед merge — QA-1 |

Итог по DoD: все пункты выполнены или корректно отменены владельцем; один пункт (QA-1) требует организационного обновления артефактов на финальном дереве.

## 6. Замечания (не блокирующие)

| № | Место | Замечание |
| :--- | :--- | :--- |
| QA-1 | `.make-check.json`, `todo/done/TASK-feat-unified-profile-command-contract.todo.md` (DoD-5) | Маркер ссылается на базу `c95e589b`, числа в DoD-5 устарели (1843/5734 против финальных 1872/5888). Перед merge: перегенерировать `make check` на финальном дереве, закоммитить маркер **последним** коммитом PR (B-1/B-2 ревью Пуаро §9 — остаются в силе), числа в DoD-5 актуализировать. Мой полный phpunit+psalm уже подтверждает кодовую готовность дерева |
| QA-2 | `todo/done/TASK-feat-unified-profile-command-contract.todo.md` (DoD-2) | Формулировка «тесты `unknownCliProfileRunsVerbatim…`» (мн. ч.) против фактического одного прямого теста. Косметика, поведение покрыто |
| QA-3 | `ExecuteAgentStepService::extractRunnerNameFromCommand()` | Цепочный путь резолвит `basename`, но прямого unit-теста на абсолютный путь в этом пути нет (код предсуществующий, вне диффа; матрица задания требовала agent:run + dynamic-цикл — оба покрыты, включая интеграционный). Кандидат в задачу тест-долга при следующем касании |
| QA-4 | `agent:run` vs bash | Асимметрия набора флагов согласованности (bash: 4, `agent:run`: 2 — опций `--provider`/`--reasoning` нет вовсе). Задокументировано честно в `cli.md`; соответствует решению владельца (вариант A). Для полноты матрицы зафиксировано здесь; действий не требует |
| QA-5 | O-2 ревью Пуаро | Английские сообщения ветвей `load_role_profile` (битый YAML/autoload) остаются осознанным решением — тест `brokenYamlChainsConfigFailsFast` фиксирует текущий текст; не блокирует |

## 7. Ограничения проверки

1. Объект — незакоммиченное рабочее дерево на базе `c95e589b`; состав изменений принят как итоговый (постановка пользователя).
2. Мутационные пробы выполнялись на рабочем дереве с восстановлением по копии; каждый из 4 затронутых файлов верифицирован md5, `git diff --stat` после проб идентичен исходному (39 файлов, 1665/830). Копии в `/tmp/qa-mutation-backup/` — вне репозитория.
3. `make check` целиком не запускался (перезаписал бы проверяемый маркер `.make-check.json`) — выполнено его ядро: полный phpunit + psalm. phpcs/deptrac/phpmd/md-links на финальном дереве — зелёные по прогонам ревью Пуаро (§10.6) и Локи; мной не повторялись, поскольку не входят в задание QA-этапа.
4. Живой запуск агентов (реальный вызов модели) не выполнялся — стоимость/лимиты; рантайм-поведение покрыто интеграционными тестами с фейковыми раннерами и живыми прогонами ревью Пуаро (§10.2).
5. Внешние источники не использовались. 📚 — нет.

## 8. Итог

Контракт «профиль = единственный источник истины» в финальном состоянии подтверждён тестами на всех четырёх потребителях, три ключевые защиты мутационно чувствительны (тесты падают ровно на снятии защиты), полный phpunit (1872/5888) и psalm зелёные, DoD выполнен построчно с учётом отмены владельцем пункта о fallback. **QA sign-off выдан** — при условии штатной финализации PR по QA-1 (маркер `make check` последним коммитом, актуализация чисел в DoD-5).
