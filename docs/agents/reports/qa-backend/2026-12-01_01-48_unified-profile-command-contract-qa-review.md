# QA-ревью: TASK-feat-unified-profile-command-contract — тест-покрытие контрактной матрицы, мутационная чувствительность, регрессии, DoD

**Роль:** Тестировщик Бэка Хаус (qa_backend)
**Дата:** 2026-12-01
**Объект:** ветка `task/unified-profile-command-contract` (база `main` `82fdd2ff`), незакоммиченные изменения рабочего дерева: 20 изменённых файлов + 3 untracked. Код QA в ходе проверки не исправлялся (мутации — временные, с верифицированным откатом).
**Задача:** TASK-feat-unified-profile-command-contract

---

## 1. Вердикт

**QA sign-off (одобрение).**

Этап QA по матрице RACI пройден. Все запрошенные проверки выполнены на фактических прогонах:

1. **Контрактная матрица покрыта** — все 8 групп сценариев (роль с профилем/без, `--runner` совпал/не совпал, unknown-CLI, codex verbatim, слоты в разных формах, `&`-промпт, дубли слотов, слоты без значения) имеют тесты обеих сторон контракта (PHP unit + bash integration) и/или equivalence-теста, прогоняющего реальный `watch-subagent.sh` и реальный `PiAgentRunnerService::buildCommand()` на одном профиле (§3).
2. **Мутационная чувствительность доказана** — 3 целевые мутации защит (CR-1 `patsub_replacement`, fail-fast дубля слота PHP+bash, маскирование run.log CR-4) каждая поймана целевыми тестами; neighboring-тесты остаются зелёными (точность мутаций) (§4).
3. **Регрессий нет** — полный `vendor/bin/phpunit`: 1843 теста, 5734 assertions, 2 skipped (предсуществующие); `vendor/bin/psalm`: No errors, exit 0 (§2).
4. **DoD задачи выполнен построчно** — все 3 критерия подтверждены тестами и прогонами (§5).

Замечания ревью закрыты: CR-1…CR-8 Пуаро (верифицированы им же 01:10) и A-CR-1…A-CR-5 Локи (01:26) — все устранены в текущем рабочем дереве, проверено по коду и тестам (§6).

Блокирующих замечаний нет. Процессные шаги финализации PR (не содержательные) перечислены в §8.

## 2. Фактические прогоны (2026-12-01, 01:35–01:47)

| Команда | Результат |
| :--- | :--- |
| `vendor/bin/phpunit` (полный набор) | ✅ `OK, but some tests were skipped!` — `Tests: 1843, Assertions: 5734, Skipped: 2` (02:04); +6 тестов к верификации Пуаро 01:10 (1837/5706) — правки по A-CR-1/A-CR-2/CR-4 принесли новые тесты |
| `vendor/bin/psalm --no-cache` | ✅ `No errors found!`, exit 0 |
| `vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/` (чистый, после мутаций) | ✅ `OK (58 tests, 379 assertions)` |
| `vendor/bin/phpunit tests/Unit/Infrastructure/Service/AgentRunner/Pi/ tests/Unit/Infrastructure/Service/Connectivity/` (чистый) | ✅ `OK (82 tests, 224 assertions)` |

Чистота рабочего дерева до и после мутационных прогонов верифицирована: `git diff --stat` по мутантам (`watch-subagent.sh`, `PiAgentRunnerService.php`) байт-в-байт совпадает с до-мутационным состоянием.

## 3. Покрытие контрактной матрицы

Задание QA: «все сценарии совместимости покрыты тестами обеих сторон контракта + equivalence-тестом». Фактическое покрытие:

| Сценарий | PHP (unit) | bash (integration) | Equivalence (обе стороны на одном профиле) |
| :--- | :--- | :--- | :--- |
| Роль **с** командным профилем | `buildCommandUsesCustomCommandWhenProvided`, `buildCommandResolvesSystemPromptMarkerToPath`, `buildCommandResolvesAppendSystemPromptMarkerToPath` | `usesRoleCommandProfileWhenRunnerModelAndReasoningAreNotExplicit`, `roleSystemPromptFileOverrideReplacesPackagedPromptForPiRunner`, `usesPiProviderModelAndReasoningFromRoleCommandProfile` | `bothConsumersBuildEquivalentArgvForProfileWithUserPromptSlot` |
| Роль **без** профиля (пустой/отсутствует) | `buildCommandUsesDefaultWhenCommandIsEmpty`, `buildCommandAppendsUserPromptAtEnd` | `emptyProfileFallsBackToDeprecatedTemplateWithWarning` + warning проверен | `bothConsumersDeliverPromptByDefaultChannelWithoutSlot` (каналы: argv vs stdin) |
| Явный `--runner` **совпал** с профилем | n/a (PHP маршрутизирует по `command[0]`, не по CLI-флагу — задокументировано в `roles.md:11-14`) | `cliOverridesAreIgnoredInVerbatimProfileModeWithWarning`, `explicitRunnerMatchingRoleCommandProfileUsesRoleModelAndReasoningDefaults`, `envOverridesRoleCommandProfile` | покрывается косвенно (verbatim-режим) |
| Явный `--runner` **не совпал** | n/a | `explicitRunnerMismatchIgnoresProfileCommandWithWarning`, `explicitRunnerDifferentFromRoleCommandProfileDoesNotUseRoleModelAndReasoningDefaults`, `codexRunnerPersistsRolloutAndRequestsLastMessageByDefault` | n/a (bash-специфика) |
| Unknown-CLI (не pi/codex) | `buildCommandRejectsNonPiCommand` (PHP требует зарегистрированный раннер — задокументированное ограничение, не дефект) | `unknownCliProfileRunsVerbatimWithoutScriptChanges`, `cliProviderOnlyWarnsInVerbatimGenericProfileMode` | — |
| Codex verbatim | codex-раннер вне скоупа задачи (Out); `CodexAgentRunnerTest`: `buildCommandUsesCustomCommandWhenProvided`, `buildCommandResolvesSystemPromptAsPath`, `buildCommandResolvesAppendSlotAsContent` | `roleSystemPromptFileOverrideReplacesPackagedPromptForCodexRunner` (TOML-форма `model_instructions_file=@system-prompt`), `cliProviderOnlyWarnsInVerbatimCodexProfileMode` | — |
| Слоты в разных формах (точный элемент / `--flag=@slot` / TOML-встроенный / несколько слотов в одном элементе) | `buildCommandResolvesEmbeddedSystemPromptSlotInsideElement`, `buildCommandResolvesSystemPromptSlotInTomlStyleElement`, `buildCommandResolvesEmbeddedAppendPromptSlotWithoutDuplicatePair`, `buildCommandSubstitutesUserPromptSlotInsideElement`, `buildCommandResolvesAllSlotsInSingleElement`, `buildCommandDoesNotDuplicateSystemPromptPairAfterNonFlagSlotEmbedding` | через equivalence-тесты (реальный скрипт) + codex-тест выше | `bothConsumersBuildEquivalentArgvForEmbeddedUserPromptSlot`, `bothConsumersBuildEquivalentArgvForEmbeddedPathSlots`, `bothConsumersResolveAllSlotsInSingleElement` |
| `&`-промпт (CR-1) | в equivalence-кейсе (str_replace не искажает) | `verbatimProfileDeliversPromptWithAmpersandsVerbatim` | `bothConsumersDeliverPromptWithAmpersandsVerbatim` (`&&`, `\&`, кавычки) |
| Дубли слотов (fail-fast) | `buildCommandRejectsDuplicateUserPromptSlot`, `buildCommandRejectsDuplicateUserPromptSlotInEmbeddedForm`, `buildCommandRejectsDuplicateUserPromptSlotWithinSingleElement` | `duplicateUserPromptSlotFailsFastBeforeRunnerLaunch`, `duplicateUserPromptSlotWithinSingleElementFailsFast` | n/a (fail-fast, не argv); третий потребитель: connectivity `rejectsDuplicateUserPromptSlotLikeRealConsumers` (A-CR-4) |
| Слоты без значения (A-CR-1) | `buildCommandRejectsSystemPromptSlotWithoutResolvableValue`, `buildCommandRejectsAppendPromptSlotWithoutResolvableValue` | n/a по конструкции: `SYSTEM_PROMPT_FILE`/`ROLE_FILE` всегда резолвятся (роль → packaged fallback, `fallsBackToPackagedSystemPromptWhenRoleHasNoOverride`), литерал невозможен | — |

Вывод: матрица постановки покрыта полностью; каждая сторона контракта проверена своими тестами, сквозная эквивалентность закреплена отдельным тестом, запускающим **оба** реальных потребителя. Тесты именованы по конвенциям, негативные кейсы ожидают конкретные исключения/сообщения — ложного покрытия нет.

## 4. Мутационное тестирование

Методика: оригинал файла → `/tmp`; одна целевая мутация защиты; точечный прогон; восстановление; верификация `diff` пуст. Воспроизведение каждой мутации ниже — изменение аналогично моему.

### M1 — снятие защиты `patsub_replacement` (CR-1), `watch-subagent.sh:684`

Мутация: `shopt -u patsub_replacement` → `:` (no-op), подстановка слотов выполняется с опцией по умолчанию (bash 5.3.9, `patsub_replacement on`).

```
vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php --filter Ampersands
→ FAIL verbatimProfileDeliversPromptWithAmpersandsVerbatim:
  actual:   'run --task Run make check @user-prompt@user-prompt git push R&D "100% done"'
  expected: '--task Run make check && git push R\&D "100% done"'
vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php
→ 1 failure из 6: bothConsumersDeliverPromptWithAmpersandsVerbatim (тот же мусор в argv)
```

Тест падает ровно на задокументированном дефекте CR-1; остальные 5 equivalence-кейсов зелёные — чувствительность целевая, без ложного расширения отказа.

### M2 — снятие fail-fast на дубль слота `@user-prompt`

Мутация 2a (PHP, `PiAgentRunnerService::resolveUserPromptSlot()`): `throw InvalidArgumentException` при `$occurrences > 1` заменён на молчаливую подстановку.

```
vendor/bin/phpunit tests/Unit/Infrastructure/Service/AgentRunner/Pi/PiAgentRunnerTest.php --filter Duplicate
→ 3 failures: buildCommandRejectsDuplicateUserPromptSlot,
  buildCommandRejectsDuplicateUserPromptSlotInEmbeddedForm,
  buildCommandRejectsDuplicateUserPromptSlotWithinSingleElement
  («Failed asserting that exception of type "InvalidArgumentException" is thrown»)
```

Мутация 2b (bash, `watch-subagent.sh:555-560`): `exit 1` при `user_prompt_slot_count > 1` заменён на сброс счётчика.

```
vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php --filter Duplicate
→ 2 failures: duplicateUserPromptSlotFailsFastBeforeRunnerLaunch,
  duplicateUserPromptSlotWithinSingleElementFailsFast
```

Обе стороны fail-fast мутационно защищены: ни одна из 5 тест-ловушек не пропустила мутанта.

### M3 — снятие маскирования промпта в run.log (CR-4), `watch-subagent.sh:~1317`

Мутация: `log_run "runner_cmd_redacted: ${runner_cmd_redacted[*]}"` → `log_run "runner_cmd_redacted: ${RUNNER_CMD[*]}"` (полный argv с промптом в лог).

```
vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php --filter runLog
→ 1 failure: runLogMasksPromptInVerbatimMode
  (run.log содержит 'Deploy secret-token-abc123 to production' — маска снята)
→ runLogKeepsFullRunnerCmdInFallbackMode — зелёный (корректно: мутация не затрагивает fallback-ветку)
```

Тесты точны: ловят утечку именно в verbatim-ветке и не требуют лишнего от fallback.

**Итог мутационного прохода:** 3/3 защит доказаны живыми тестами. Требование «докажи, что тесты падают при выведении защиты» выполнено.

## 5. DoD задачи построчно

| Критерий | Вердикт | Доказательство |
| :--- | :--- | :--- |
| «Один и тот же профиль даёт консистентные вызовы в обоих потребителях (интеграционный тест)» | ✅ | `tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php` — 6 кейсов (точный слот, embedded `--prompt=@user-prompt`, `&`-промпт, embedded path-слоты, multi-slot элемент, каналы по умолчанию без слота), поэлементное сравнение argv реального скрипта и реального `buildCommand()`. Зелёный; мутационно чувствителен (M1) |
| «Профиль с unknown-CLI (не pi/codex) исполняется скиллом verbatim» | ✅ | `unknownCliProfileRunsVerbatimWithoutScriptChanges` + `cliProviderOnlyWarnsInVerbatimGenericProfileMode`; PHP-сторона — задокументированное ограничение (`RunnerNotFoundException`, `roles.md:11-14`), в постановке DoD требует только скилл |
| «Fallback для пустых профилей сохранён + warning; `make check` репозитория зелёный» | ✅ | `emptyProfileFallsBackToDeprecatedTemplateWithWarning`, покрытие fallback-ветки восстановлено (`fallbackTemplateAppliesExplicitModelAndReasoning`, CR-7); полный phpunit + psalm зелёные на текущем дереве (§2); маркер `.make-check.json` указывает на HEAD `82fdd2ff` (условие `marker.commit == HEAD^` выполнится при коммите маркера последним — см. §8, B-3) |

Should Have «валидатор pi-профиля» — реализован в обеих копиях (PHP `hasPiModeJsonFlag()`, bash-цикл), обе формы `--mode json` / `--mode=json` покрыты позитивно и негативно (`buildCommandWarnsWhenPiProfileLacksMachineReadableFlags`, `buildCommandDoesNotWarnForCompliantPiProfile`, `buildCommandDoesNotWarnForEqualsFormModeFlag`, `piProfileWithoutMachineReadableFlagsWarnsButRuns`, `piProfileWithEqualsFormFlagsDoesNotWarn`). CR-6 закрыт.

## 6. Сверка с замечаниями ревью (состояние рабочего дерева после ревью Локи)

Отчёт Локи (01:26) — Change Request по A-CR-1…A-CR-5. Проверка факта устранения (QA-проход 01:48):

| Замечание | Факт в рабочем дереве | Тесты |
| :--- | :--- | :--- |
| A-CR-1 слот без значения — литерал в CLI | ✅ `resolvePromptMarkers()` бросает `InvalidArgumentException` для обоих слотов (`PiAgentRunnerService.php:433-465`); правило внесено в `roles.md:39-41` | `buildCommandRejectsSystemPromptSlotWithoutResolvableValue`, `buildCommandRejectsAppendPromptSlotWithoutResolvableValue` |
| A-CR-2 два слота в одном элементе; асимметрия подавления пары | ✅ `continue` устранён — все вхождения в элементе резолвятся; подавление system-пары через `containsNamedSlot` (симметрично append-паре, `PiAgentRunnerService.php:144,192`) | `buildCommandResolvesAllSlotsInSingleElement`, `buildCommandDoesNotDuplicateSystemPromptPairAfterNonFlagSlotEmbedding` + equivalence `bothConsumersResolveAllSlotsInSingleElement` |
| A-CR-3 codex path vs content | ✅ без правки codex-раннера (Out-скоуп): исключение зафиксировано в таблице контракта (`roles.md:23,249`), `@techdebt 2026-12-01` в `CodexAgentRunnerService.php:174-178`, задача `todo/backlog/TASK-techdebt-codex-user-prompt-slot.todo.md`; diff codex-раннера — только комментарий (+17−1) | существующие codex-тесты фиксируют content-семантику честно (`buildCommandResolvesAppendSlotAsContent`) |
| A-CR-4 connectivity пропускает дубль слота | ✅ `countMarkerOccurrences()` (substr_count) + `RuntimeException` при >1 (`ProductionLikeConnectivityCommandResolverService.php:47-56`) | `rejectsDuplicateUserPromptSlotLikeRealConsumers` |
| A-CR-5 битая ссылка в `@techdebt` | ✅ обе ссылки указывают `todo/backlog/TASK-techdebt-codex-user-prompt-slot.todo.md`; поиск по `src/`/`docs/`/`todo/` других некорректных ссылок не нашёл | — |

Замечания Пуаро CR-1…CR-8 (верификация 01:10) не перепроверялись построчно — поверх них шёл только фикс A-CR-1…A-CR-5, чья дельта покрыта новыми тестами (§2: +6 тестов к прогону 01:10), полный прогон зелёный.

## 7. Наблюдения QA (не блокируют, в todo не требуют)

- **Q-O-1.** В `WatchSubagentScriptTest` нет отдельного (вне equivalence) теста bash-стороны embedded-форм path-слотов. Покрытие есть — equivalence-кейсы `bothConsumersBuildEquivalentArgvForEmbeddedPathSlots`/`…MultiSlot` запускают реальный скрипт с этими формами — приёмлемо; отдельный тест дал бы диагностику без чтения сравнения argv. При следующем касании файла.
- **Q-O-2.** Прямого PHP-теста на `&` в промпте вне equivalence нет (`buildCommandSubstitutesUserPromptSlot*` используют текст без `&`). PHP `str_replace` искажений не даёт по конструкции; `&`-кейс закреплён equivalence-тестом, проверяющим обе стороны. Приемлемо.

## 8. Процессные шаги финализации PR (повтор пунктов B-1…B-3 Пуаро; содержательный вердикт не затрагивают)

- **B-1.** `tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php` — по-прежнему untracked. Без него DoD № 1 не поставляется в PR — включить в коммит обязательно.
- **B-2.** Задача: `status: in_progress`, чекбоксы DoD не отмечены (по факту — выполнены, см. §5). По `AGENTS.md`: до запроса апрува — `done`, файл → `todo/done/`, ссылки в связанных задачах обновлены.
- **B-3.** `.make-check.json` → `82fdd2ff` (= HEAD). Если код уйдёт одним коммитом вместе с маркером последним — условие `marker.commit == HEAD^` выполнится; если отдельным кодовым коммитом — перегенерировать `make check` после кодового коммита.

## 9. Метод и границы

- Прогоны: полный phpunit, psalm, точечные наборы до/после каждой мутации (§2, §4).
- Мутационное тестирование выполнено на рабочем дереве с обязательным откатом; исходные файлы сохранены в `/tmp/qa-mut-*.orig`, восстановление верифицировано `diff` и `git diff --stat`. В коммит мутации не попали.
- Читаны: постановка задачи, отчёт Пуаро (00:42 + верификация 01:10), отчёт Локи (01:26), `docs/conventions/testing/index.md`, `PiAgentRunnerService.php`, `watch-subagent.sh` (verbatim-ветка, fail-fast, логирование), все 4 тест-файла контракта.
- Внешние источники не использовались. 📚 — нет.
- Вне трека QA: код-ревью (Пуаро), архитектура (Локи), безопасность host-инфраструктуры.
