# QA-отчёт: TASK-feat-role-fallback-chain-contract (контракт цепочки профилей роли)

**Роль:** Тестировщик Бэка Хаус (qa_backend_house)
**Дата:** 2026-12-07
**Объект:** незакоммиченные изменения рабочего дерева ветки `task/role-fallback-chain-contract` (14 изменённых + 4 новых файла; HEAD `0b4955cf`)
**Задача:** TASK-feat-role-fallback-chain-contract — контракт цепочки профилей роли (`fallback.profiles`, конверт `TO_PROFILE_CHAIN_V1`); первый сегмент цепочки из трёх. Поведения retry/fallback не реализуются — это граница сегмента (Won't Have), не дефект.

---

## Метод и классификация

- 🧩 сложность запроса: 5 из 10 — мультичастная QA-проверка (DoD, команды раздела 6, матрица покрытия, регресс-периметр, граничные сценарии), все шаги формализованы в задании.
- 🗂️ уровень контекста: 9 из 10 — постановка, ревью RV-F (Пуаро, апрув) и RV-A (Локи, апрув), консультация QA, диффы и тесты доступны в полном объёме.
- 🛡️️ риск ошибки: 3 из 10 — выводы опираются на фактические прогоны PHPUnit/make check и построчное чтение diff'ов, а не на заявление исполнителя.

Запрос **не проблемный** — работа выполнена полностью: код не менялся, коммиты не создавались.

**Входы:** постановка `todo/TASK-feat-role-fallback-chain-contract.todo.md`; ревью `docs/agents/reports/code-reviewer-backend/2026-12-07_task-feat-role-fallback-chain-contract-review.md`, `docs/agents/reports/system-architect-loki/2026-12-07_task-feat-role-fallback-chain-contract-review.md`; консультация `docs/agents/reports/qa-backend/2026-12-07_task-feat-runner-provider-fallback-consult.md`; конвенция `docs/conventions/testing/index.md`; `git diff` + untracked файлы.

---

## Вердикт

**✅ Готово к приёмке. Дефектов не найдено.**

Все пункты DoD выполнены и подтверждены фактическими прогонами; каждая команда раздела 6 «Самопроверка» запущена, вывод совпал с ожиданием по Правилу B. Все девять Must Have имеют реальные тесты (имена проверены по файлам и diff'ам, не по заявлению). Заявленного, но несуществующего покрытия нет. Один минорный пробел покрытия (см. «Пробелы», G-1) — не противоречит постановке и не блокирует приёмку; решение о техдолге за тимлидом.

---

## 1. DoD (раздел 5 постановки) — пункт-за-пунктом

| # | Критерий | Статус | Чем подтверждено |
| :--- | :--- | :--- | :--- |
| 1 | Все Must Have выполнены и проверены командами раздела «Самопроверка» | ✅ | Матрица в разделе 3 (все 9 пунктов покрыты реальными тестами); все команды раздела 6 зелёные (раздел 2) |
| 2 | Конфигурации без резерва и legacy singleton работают без изменений; 8-строчный контракт не изменён | ✅ | `ProfileContractEquivalenceTest::resolveOutputForRoleWithoutFallbackStaysEightLinesWithLegacyLineSeven` (строка 7 — дословный `assertSame` на `base64(NUL)`); `WatchSubagentScriptTest::runsPrimaryProfileForLegacyFallbackSingletonCommand`; `git diff --numstat` по 4 тестовым файлам — **0 удалённых строк** (439/0, 371/0, 140/0, 122/0); каталог OK (92 tests, 684 assertions) |
| 3 | Каждое fail-fast-правило покрыто отдельным тестом; ошибки до запуска агента | ✅ | 5 отдельных bash-тестов (раздел 3, MH-3), в каждом: `assertNotSame(0, exitCode)` + `assertStringContainsString` (текст нарушения) + `assertFileDoesNotExist($this->runnerCaptureFile)` («агент не должен запускаться»); зеркала в `YamlRoleConfigMapperTest` (4 теста-throw) и `YamlChainLoaderTest` (2 теста-throw) |
| 4 | argv каждого профиля цепочки у bash совпадает с PHP `buildCommand()` | ✅ | `ProfileContractEquivalenceTest::bothConsumersBuildEquivalentArgvForEachChainElement`: поэлементный `assertSame` всех трёх элементов (primary + 2 резерва) между argv harness'а `select_profile_command`+`build_runner_command` и PHP `orchestratorArgv()`; имя профиля в элементе тоже сверяется |
| 5 | Поведения повторов и резервного запуска отсутствуют: при отказе — прежний `agent_error_event` | ✅ | В новых тестах нет ни одного retry/transition-сценария (проверено по именам всех добавленных тестов); `git diff --name-only -- src/` = ровно 3 файла (VO, RoleConfigVo, маппер) + новый доменный exception; `build_runner_command`, `classify_assistant_error`, `emit_run_summary` — вне diff; grep diff на `retry_scheduled`/`fallback_triggered`/`fallback_exhausted` — 0 совпадений |
| 6 | Unit + Integration; нет регрессий; `make check` зелёный | ✅ | `make check` — EXIT=0, «✓ All checks passed»; полный PHPUnit: 2032 tests, 6544 assertions, 2 skipped (предсуществующие средозависимые пропуски liveness/PharCache — posix/права каталогов, вне diff этой задачи; не регрессия) |

---

## 2. Команды раздела 6 «Самопроверка» — фактические прогоны

| Команда | Ожидание (Правило B) | Фактический вывод | Статус |
| :--- | :--- | :--- | :--- |
| `vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/` | OK (все тесты каталога), включая old-config без правок | `OK (92 tests, 684 assertions)` (58 с) | ✅ |
| `vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php` | OK (в постановке зафиксирован снапшот до реализации: 9 tests, 134 assertions) | `OK (14 tests, 266 assertions)` | ✅ (см. примечание ниже) |
| `vendor/bin/phpunit tests/Unit/Infrastructure/Mapper/Chain/YamlRoleConfigMapperTest.php` | OK («не прогонялось — Правило A», прогоняет исполнитель/QA) | `OK (17 tests, 40 assertions)` | ✅ |
| `vendor/bin/phpunit tests/Unit/Infrastructure/Service/Chain/YamlChainLoaderTest.php` | OK (Правило A) | `OK (75 tests, 274 assertions)` | ✅ |
| `vendor/bin/phpunit tests/Unit/Domain/ValueObject/FallbackConfigVoTest.php` | OK (Правило A) | `OK (9 tests, 18 assertions)` | ✅ |
| `make check` | EXIT=0 (Правило A; прогнан по заданию пользователя) | EXIT=0; «✓ All checks passed»; PHPUnit (all): `OK, but some tests were skipped! Tests: 2032, Assertions: 6544, Skipped: 2`; маркер обновлён: `.make-check.json` → `0b4955cf` | ✅ |
| `php vendor/bin/todo-md validate TASK-feat-role-fallback-chain-contract` | `Validated 1 file(s): 0 error(s)` | `Validated 1 file(s): 0 error(s), 0 warning(s)`, EXIT=0 | ✅ |

**Примечание к `ProfileContractEquivalenceTest`:** ожидание «OK (9 tests, 134 assertions)» — это зафиксированный в постановке снапшот состояния **до** реализации. Сейчас 14 тестов: 9 прежних (0 удалённых строк, подтверждено numstat) + 5 новых сценариев этой задачи (`resolveOutputForRoleWithoutFallbackStaysEightLinesWithLegacyLineSeven`, `resolveOutputForChainConfigKeepsEightLinesAndEncodesEnvelope`, `complexityChoiceSwapsPrimaryButKeepsFallbackChainOrder`, `bothConsumersBuildEquivalentArgvForChainConfigRole`, `bothConsumersBuildEquivalentArgvForEachChainElement`). Рост плановый (MH-7 требует новые сценарии именно в этом файле), ожидание «OK» выполнено. Отклонением не считается.

**Примечание к 2 skipped:** оба — условные пропуски по среде («Cleanup is skipped when posix functions unavailable», «Foreign owned base directory with private mode is skipped») в `tests/Integration/Infrastructure/Service/AgentRunner/*` / PharCache-области. Эти файлы вне diff задачи, пропуски предсуществующие.

---

## 3. Матрица покрытия Must Have → реальные тесты

Все тесты существующие (запущены, зелёные); имена выверены по файлам, а не по описанию. Ложного покрытия нет.

| Must Have | Тесты (фактические имена) | Статус |
| :--- | :--- | :--- |
| MH-1: `fallback.profiles` — упорядоченный список уровня роли; смена тира меняет только primary | `YamlRoleConfigMapperTest::complexityChoiceSwapsPrimaryButKeepsFallbackOrder` (C0/C5, `assertNotSame` на primary); `ProfileContractEquivalenceTest::complexityChoiceSwapsPrimaryButKeepsFallbackChainOrder` (хвост конверта на C0 и C5 идентичен); `YamlChainLoaderTest::loadParsesFallbackProfilesChainFromRole`; `YamlRoleConfigMapperTest::mapsFallbackProfilesChainInDeclaredOrder` | ✅ |
| MH-2: legacy singleton; конфликт `command`+`profiles` — fail-fast | `FallbackConfigVoTest::legacyCommandArgumentBecomesSingletonChain`; `WatchSubagentScriptTest::runsPrimaryProfileForLegacyFallbackSingletonCommand` (singleton проходит резолв, исполняется primary); конфликт: `YamlRoleConfigMapperTest::throwsWhenFallbackCommandAndProfilesConflict` + `YamlChainLoaderTest::loadThrowsWhenFallbackCommandAndProfilesConflict` + `WatchSubagentScriptTest::failsFastWhenFallbackCommandAndProfilesConflict` (единый текст ошибки в PHP и bash) | ✅ |
| MH-3: 5 fail-fast-правил, отдельный тест на каждое, до запуска агента | bash: `failsFastWhenFallbackProfileNameIsUnknown`, `failsFastWhenFallbackProfilesListIsEmpty`, `failsFastWhenFallbackProfilesElementIsNotAString`, `failsFastWhenFallbackProfilesContainsDuplicateName`, `failsFastWhenFallbackProfileResolvesToPrimaryCommand`. PHP: `throwsOnUnknownProfileInFallbackProfiles`, `throwsOnEmptyFallbackProfilesList`, `throwsOnNonStringFallbackProfilesElement`, `throwsOnDuplicateProfileInFallbackProfiles`; сквозной: `loadThrowsOnUnknownProfileInFallbackProfiles`. Бонус сверх постановки: `failsFastWhenTwoFallbackProfilesResolveToSameCommand` (резерв↔резерв). Каждый bash-тест: ненулевой exit + текст + `assertFileDoesNotExist(runnerCaptureFile)` | ✅ |
| MH-4: без резерва — байт-в-байт прежний вывод | `ProfileContractEquivalenceTest::resolveOutputForRoleWithoutFallbackStaysEightLinesWithLegacyLineSeven` (`assertSame(base64_encode(implode("\0", …)), $lines[6])` — дословно); numstat-страж: 0 удалённых строк; каталог зелёный | ✅ |
| MH-5: `FallbackConfigVo` — цепочка, проекции, legacy-конструктор, доменные инварианты | `FallbackConfigVoTest`: `storesOrderedCommandChain`, `projectsFirstChainElementThroughLegacyAccessors`, `legacyCommandArgumentBecomesSingletonChain`, `emptyConfigRepresentsMissingFallback`, `normalizesDictionaryKeysToListNumbering`, `throwsDomainExceptionWhenCommandsAndLegacyCommandConflict`, `throwsDomainExceptionOnEmptyChainCommand`, `throwsDomainExceptionOnNonListChainElement`, `throwsDomainExceptionOnNonStringCommandArgument` — все 4 инварианта на `InvalidFallbackConfigException` (не голый `InvalidArgumentException`), с проверкой сообщений | ✅ |
| MH-6: `parseFallbackConfig()` — резолв, валидации, ключ не теряется | `YamlRoleConfigMapperTest`: 8 новых тестов (таблицы выше) + предсуществующий `mapsFallbackCommand` (легаси, вне diff — не ослаблен); `YamlChainLoaderTest`: `loadParsesFallbackProfilesChainFromRole`, `loadThrowsWhenFallbackCommandAndProfilesConflict`, `loadThrowsOnUnknownProfileInFallbackProfiles`; `RoleConfigVoTest` отсутствует в diff (без структурных изменений, как требуется) | ✅ |
| MH-7: строка 7 — NUL-формат без резерва / конверт с резервом, ровно 8 строк | `resolveOutputForRoleWithoutFallbackStaysEightLinesWithLegacyLineSeven`; `resolveOutputForChainConfigKeepsEightLinesAndEncodesEnvelope` (порядок имён цепочки, `command_b64` каждого элемента против ожидаемого argv, метаданные runner/provider/model/reasoning); `assertCount(8, …)` в harness `resolveOutputLines()` | ✅ |
| MH-8: bash-декодирование, выбор по индексу, fail-fast на конверт | `WatchSubagentScriptTest::failsFastOnDamagedProfileChainEnvelope`, `failsFastOnEmptyProfileChainEnvelope`, `failsFastOnUnknownProfileChainEnvelopeVersion` (V2 с текстом версии), `failsFastOnChainElementWithEmptyCommand` (пустой argv[0]); выбор: `runsPrimaryProfileWhenFallbackChainConfigured` (элемент 0 исполнен, резерв НЕ запущен — по argv-фикстуре); `bothConsumersBuildEquivalentArgvForEachChainElement` (`build_runner_command` на элементах 0..N) | ✅ |
| MH-9: стражи не ослаблены | `git diff --numstat`: 439/0, 371/0, 140/0, 122/0 — только добавления; каталог OK целиком; старые 9 тестов `ProfileContractEquivalenceTest` и все прежние сценарии `WatchSubagentScriptTest` дословно сохранены | ✅ |

**Should (TOCTOU):** комментарий «TOCTOU-семантика цепочки» присутствует в PHP-фрагменте `load_role_profile()` рядом с формированием конверта («резолв выполняется ОДИН РАЗ на старте запуска… повторный резолв… не выполняется»); конверт содержит все элементы на момент резолва — `resolveOutputForChainConfigKeepsEightLinesAndEncodesEnvelope`. ✅

**Could (имя профиля в диагностике):** `failsFastWhenFallbackProfileResolvesToPrimaryCommand` — `assertStringContainsString('same_as_primary', …)`; `failsFastWhenTwoFallbackProfilesResolveToSameCommand` — `assertStringContainsString('reserve_copy', …)`; во всех сообщениях присутствует имя роли. ✅

**Won't Have (границы):**

- Поведений переходов нет — grep добавленных тестов и diff'а на `retry_scheduled`/`fallback_triggered`/`fallback_exhausted` — 0; `src/` — ровно 3 изменённых файла + 1 новый (`InvalidFallbackConfigException.php`, Domain).
- PHP-исполнители (`CircuitBreakerAgentRunnerService`, `ResolveChainRunnerService`, `ExecuteAgentStepService`, `ExecutionFallbackConfigVo`, `DynamicLoopFallbackConfigVo`) — вне diff. ✅
- Env-канала конфигурации нет (`FALLBACK_CHAIN` и т.п. — 0 совпадений в diff). ✅
- 8 строк / порядок — охраняются `assertCount(8)` (тест) и счётчиком строк (bash). ✅
- `fallback` внутри `command_profiles`/`commands_by_complexity` не появился (diff `config/chains.yaml` — только документирующий пример на уровне роли). ✅
- Профили `qwen-token-plan-individual` (`deepseek_flash_1017_max`, `qwen_max_medium`, `qwen_max_xhigh`) в diff `config/chains.yaml`/`tests/`/`src/` — 0 совпадений; пример в `chains.yaml` использует `mimo_pro_high` (строка 50) и `kimi_high` (строка 82) — существуют в `command_profiles`. ✅

---

## 4. Регресс-периметр

| Периметр | Результат |
| :--- | :--- |
| `tests/Integration/Docs/Agents/Skills/RunSubagent/` целиком | OK (92 tests, 684 assertions) — все прежние сценарии (false-success, stall/liveness, SIGPIPE/FIFO, маскирование промпта `runLogMasksPromptInVerbatimMode`, конфиг-линт `everyHostRoleProfileContainsRoleInjectionSlot`) зелёные дословно |
| Unit VO/маппера/loader | `FallbackConfigVoTest` OK (9/18), `YamlRoleConfigMapperTest` OK (17/40), `YamlChainLoaderTest` OK (75/274) |
| Смежный потребитель `FallbackConfigVo` (регрессия проекции `getCommand()`) | прогон Пуаро: `ResolveChainRunnerServiceTest` в составе OK (80 tests, 294 assertions); косвенно подтверждено полным `make check` (2032 tests) |
| Статический анализ в составе `make check` | Psalm, phpcs, phpmd (с baseline), deptrac, validate-language, md-links — «✓ All checks passed», EXIT=0 |

---

## 5. Граничные сценарии из консультации QA (применимые к сегменту 1)

| Сценарий (источник — консультация) | Статус | Чем покрыт |
| :--- | :--- | :--- |
| Конфиг **без резерва** — прежнее поведение, эскалация без изменений (аналог I1) | ✅ | `resolveOutputForRoleWithoutFallbackStaysEightLinesWithLegacyLineSeven`; все прежние эскалационные тесты каталога (`piRunnerFailsWhenAssistantMessageEndsWithProviderError` и др.) зелёные без правок; ветка `if ($fallbackChain === [])` содержит дословно прежний `echo base64_encode(implode("\0", $command)), "\n";` |
| **Legacy singleton** — конфиг валиден, primary исполняется, резерв не запускается на старте | ✅ | `WatchSubagentScriptTest::runsPrimaryProfileForLegacyFallbackSingletonCommand` (`assertStringContainsString('legacy-primary-model')` + `assertStringNotContainsString('legacy-reserve-model')`); VO: `legacyCommandArgumentBecomesSingletonChain`; снисходительность legacy (пустой/немассивный `command`) симметрична в PHP-маппере и bash-фрагменте |
| **Fail-fast до запуска агента** — агент не должен стартовать при ошибке конфигурации | ✅ | Все 5 bash fail-fast-тестов: `assertFileDoesNotExist($this->runnerCaptureFile, 'агент не должен запускаться при ошибке конфигурации')`; все 4 конверт-теста: тот же ассерт; check выполняется в PHP-фрагменте резолва до старта раннера |
| **Байт-в-байт строка 7 без резерва** | ✅ | Дословный `assertSame(base64_encode(implode("\0", $this->profileWithUserPromptSlot)), $lines[6], 'line 7 without fallback must stay byte-identical legacy base64(NUL command)')` — сравнение полного содержимого, не подстроки |
| Фиксатор MH-1 консультации: «резолв роли С полем списка не меняет 8-строчный контракт» | ✅ | `resolveOutputForChainConfigKeepsEightLinesAndEncodesEnvelope` + `assertCount(8, …)` в `resolveOutputLines()` |

---

## 6. Пробелы и наблюдения

### G-1 (minor, пробел покрытия — не противоречит постановке)

**bash-guard «ровно 8 строк» не имеет собственного негативного теста.** Guard добавлен в `apply_role_profile_defaults()` (`watch-subagent.sh`: `profile_line_count != 8 → exit 1`) — это новый защитный код. Фикстура `writeFakePhp()` эмитит ровно 8 строк; ни один тест не подаёт 9 строк и не проверяет сообщение «контракт вывода профиля нарушен — ожидалось ровно 8 строк». Формально Проверка MH-9 этого не требует (только зелёный каталог + неизменённые старые тесты — выполнено), корректность guard'а статически верифицирована RV-F. Но защитный код без прямого негативного теста может регрессировать незамеченно.

**Рекомендация:** добавить негативный тест (вариант `writeFakePhp` с девятой строкой + ассерт ошибки guard'а) — в сегмент 2 или отдельным техдолгом на усмотрение тимлида. Код в этом сегменте не трогать.

### Наблюдения (не замечания)

1. **Известные неблокирующие замечания Локи N-1…N-5** (дубликаты по команде ловит только bash; `\TypeError` на не-массивном `command` профиля; «голый» `InvalidArgumentException` мимо `ChainConfigExceptionInterface` в маппере; guard метаданных `< 5`; наследование имени primary) — задокументированы в RV-A с переносом на сегмент 2. Дефектами сегмента 1 не классифицируются; моё чтение diff'ов их подтверждает, новых рассинхронов PHP↔bash не нашла.
2. **`.make-check.json` ссылается на HEAD `0b4955cf`.** После коммита изменений хеш изменится — перед открытием PR повторить `make check` (CI `local-check-proof` проверяет связь маркера с последним кодовым коммитом). Повторяю наблюдение Пуаро — оно остаётся в силе.
3. **Ожидание раздела 6 по `ProfileContractEquivalenceTest`** зафиксировано снапшотом до реализации (9 тестов) — фактические 14 тестов планово; при следующем обновлении постановки имеет смысл обновить комментарий в разделе 6, чтобы не вводить в заблуждение следующий прогон.
4. Документация синхронизирована: `docs/guide/roles.md` (включая разделение fail-fast-правил по слоям — правка CR-1 присутствует, сверена с фактическим поведением обоих слоёв), `docs/agents/skills/run-subagent/README.md`, комментарии `config/chains.yaml` — единая картина; примеры только на доступных профилях.

---

## Итог

- Вердикт: **готово к приёмке** — дефектов нет, DoD выполнен полностью и подтверждён прогонами.
- Команды раздела 6: 7/7 зелёные с фактическими выводами (включая `make check` по прямому указанию пользователя).
- Покрытие: все 9 Must Have + Should + Could имеют реальные тесты; ложного покрытия нет.
- Пробел: G-1 (bash-guard 8 строк без негативного теста) — минорный, вне требований постановки, рекомендация зафиксирована.
- Код не менялся, коммиты не создавались — регламент соблюдён.
