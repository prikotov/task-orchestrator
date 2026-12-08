# Ревью: TASK-feat-role-fallback-chain-contract (контракт цепочки профилей роли)

**Роль:** Ревьювер Бэка Пуаро (code_reviewer_backend)
**Дата:** 2026-12-07
**Объект:** незакоммиченные изменения рабочего дерева ветки `task/role-fallback-chain-contract` (14 изменённых файлов + 2 новых, `git diff` + untracked); HEAD на момент ревью — `0b4955cf`
**Задача:** TASK-feat-role-fallback-chain-contract — контракт цепочки профилей роли (`fallback.profiles`, конверт `TO_PROFILE_CHAIN_V1`); первый сегмент цепочки из трёх задач (поведения retry/fallback в этой задаче не реализуются — это не дефект, см. Won't Have постановки)

---

## Вердикт

**Change Request — 2 минорных замечания, блокирующих нет.**

Функционально реализация полна: все Must Have постановки выполнены и покрыты тестами, Should (TOCTOU) и Could (диагностика с именем профиля) — выполнены, границы Won't Have соблюдены. Качество тестов высокое: ассерты конкретные, fail-fast-ветки обеих реализаций (bash-фрагмент и PHP-маппер) покрыты отдельными тестами, ложного покрытия не обнаружено. Стражи контракта не ослаблены (diff тестов строго добавляющий: `git diff --numstat` — 0 удалённых строк во всех четырёх тестовых файлах).

Замечания касаются точности одной формулировки документации и оформления роста `phpmd.baseline.xml` (см. «Замечания»). После их устранения — готов апрувить.

## Проверки (команды и результат)

| Проверка | Результат |
| :--- | :--- |
| `vendor/bin/phpunit tests/Unit/Domain/ValueObject/FallbackConfigVoTest.php tests/Unit/Infrastructure/Mapper/Chain/YamlRoleConfigMapperTest.php` | OK (26 tests, 58 assertions) |
| `vendor/bin/phpunit tests/Unit/Infrastructure/Service/Chain/YamlChainLoaderTest.php tests/Unit/Module/ChainExecution/Infrastructure/Service/Agent/ResolveChainRunnerServiceTest.php` | OK (80 tests, 294 assertions) — включая смежного потребителя `FallbackConfigVo` (регрессия проекции) |
| `vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/` | OK (92 tests, 684 assertions) — стражи контракта целиком |
| `vendor/bin/psalm` | No errors found |
| `vendor/bin/phpcs` (5 затронутых PHP-файлов) | 0 нарушений |
| `vendor/bin/phpmd src text phpmd.xml --baseline-file phpmd.baseline.xml` | exit 0 |
| `vendor/bin/deptrac analyse` | Errors 0, Warnings 0 (границы слоёв не нарушены) |

Примечание: локальная среда ревью — PHP 8.5.12 (CI-смоук точного PHP 8.4.1 не воспроизводим локально; не является замечанием к изменениям).

## Соответствие постановке — по пунктам

### 🔴 Must Have — все выполнены

1. **Поле `roles.<role>.fallback.profiles`** — ✅. Валидация в `YamlRoleConfigMapper::parseFallbackConfig()`/`resolveFallbackProfiles()` (резолв имён в команды из `command_profiles`, синтаксис значений тот же, что у `commands_by_complexity`); в `config/chains.yaml` — документирующий пример на доступных профилях (`mimo_pro_high`, `kimi_high` — существуют, строки 50/82). Резолв тира: unit `YamlRoleConfigMapperTest::complexityChoiceSwapsPrimaryButKeepsFallbackOrder` (C0/C5 — разная primary через `resolveCommandByComplexity`, резерв неизменен, `assertNotSame` на primary); интеграционный `ProfileContractEquivalenceTest::complexityChoiceSwapsPrimaryButKeepsFallbackChainOrder` (хвост конверта идентичен: `array_slice(..., 1)` на C0 и C5); `YamlChainLoaderTest::loadParsesFallbackProfilesChainFromRole` — сквозная загрузка.
2. **Legacy `fallback.command` = singleton, конфликт полей — fail-fast** — ✅. VO транслирует legacy-аргумент в singleton-цепочку (`FallbackConfigVoTest::legacyCommandArgumentBecomesSingletonChain`); конфликт `command`+`profiles` отклоняется в маппере (тест маппера + `YamlChainLoaderTest::loadThrowsWhenFallbackCommandAndProfilesConflict`) и в bash-фрагменте (`WatchSubagentScriptTest::failsFastWhenFallbackCommandAndProfilesConflict`) с одинаковым текстом; singleton проходит резолв (`runsPrimaryProfileForLegacyFallbackSingletonCommand`). Снисходительное legacy-поведение (пустой/немассивный `command` → резерв не задан) сохранено симметрично в обеих реализациях.
3. **Пять fail-fast-правил до запуска агента** — ✅. Отдельный тест на каждое правило в `WatchSubagentScriptTest`: неизвестное имя (`failsFastWhenFallbackProfileNameIsUnknown`), пустой список (`failsFastWhenFallbackProfilesListIsEmpty`), не-строковый элемент (`failsFastWhenFallbackProfilesElementIsNotAString`), дубликат имени (`failsFastWhenFallbackProfilesContainsDuplicateName`), совпадение с primary (`failsFastWhenFallbackProfileResolvesToPrimaryCommand`). В каждом: ненулевой exit code + текст ошибки + `assertFileDoesNotExist($this->runnerCaptureFile)` (агент не запускался). Те же правила в маппере покрыты `YamlRoleConfigMapperTest` (6 тестов). Молчаливое пропускание исключено.
4. **Без резерва — вывод байт-в-байт** — ✅. Ветвление `if ($fallbackChain === [])` содержит дословно прежний `echo base64_encode(implode("\0", $command)), "\n";`; вычисление `$command` до строки 7 не изменено (добавлены только переменные `$selectedName`/`$levelCommand`, не мутирующие `$command`). Тест-страж `resolveOutputForRoleWithoutFallbackStaysEightLinesWithLegacyLineSeven` фиксирует строку 7 как `base64(NUL-команда)` и все 8 строк. Существующие тесты не переписаны (0 удалённых строк), каталог зелёный.
5. **`FallbackConfigVo`** — ✅. `final readonly`, `list<list<string>>`, `getCommands()`, проекции `getCommand()`/`getRunnerName()` (первый элемент), named-аргумент `command:` сохранён — оба существующих вызова конструктора в `src/` используют named arguments (`command:`/`commands:`), потребители `getCommand()` в `ChainExecution` (2 места) не тронуты, смежные тесты зелёные. Инварианты — доменное исключение `InvalidFallbackConfigException` (реализует `ChainConfigExceptionInterface`, named constructors, прецедент `InvalidFixIterationsException` — не «голый» `InvalidArgumentException`). Тест VO: 9 тестов — список, проекция, legacy, пустой конфиг, нормализация ключей, 4 инварианта с проверкой сообщений.
6. **`YamlRoleConfigMapper::parseFallbackConfig()`** — ✅. Резолв имён в полные команды, конфликт полей, пустой список, не-строковый элемент, дубликат, неизвестное имя; новый ключ не теряется молча (fail-fast на формат `profiles`, legacy-снисходительность сохранена и задокументирована). `YamlRoleConfigMapperTest` — все 7 требуемых сценариев; `YamlChainLoaderTest` — сквозная загрузка; `RoleConfigVoTest` не изменён (отсутствует в diff).
7. **Строка 7 / конверт** — ✅. Без резерва — прежний формат; с резервом — `base64("TO_PROFILE_CHAIN_V1:" + JSON)` с элементами `{name, runner, provider, model, reasoning, command_b64}`, primary — элемент 0, ровно 8 строк (гвардится с обеих сторон: bash-счётчик `wc -l` и `resolveOutputLines()` в тесте с `assertCount(8, ...)`). `resolveOutputForChainConfigKeepsEightLinesAndEncodesEnvelope` проверяет порядок имён цепочки и `command_b64` каждого элемента против ожидаемого argv, а также метаданные runner/provider/model/reasoning по элементам.
8. **bash-декодирование и выбор профиля** — ✅. `apply_role_profile_defaults()`: guard ровно 8 строк (корректен: command substitution отбрасывает хвостовые переводы строк, `printf '%s\n'` добавляет один); распознавание префикса по декодированным байтам с честным комментарием о том, что NUL-байты отбрасываются и декод годен только для распознавания префикса (сама команда всегда собирается `mapfile` из base64-строки); иначе — прежний NUL-формат. `select_profile_command(index)`: заполняет все шесть `PROFILE_*`, проверяет индекс (регекс + диапазон), `command_b64`, метаданные (5 полей) и непустой argv[0]. Повреждённый JSON / пустой список / неизвестная версия (`TO_PROFILE_CHAIN_*` без V1) / пустая команда элемента — fail-fast (4 отдельных теста с фикстурным php, подающим произвольную строку 7). `build_runner_command()` не изменён — слоты и маскирование промпта не дублируются; argv-эквивалентность bash↔PHP доказана harness'ом на фактических функциях скрипта для каждого элемента цепочки (`bothConsumersBuildEquivalentArgvForEachChainElement`).
9. **Стражи не ослаблены** — ✅. `git diff --numstat` по tests/: 439/0, 371/0, 140/0, 122/0 — только добавления; каталог `tests/Integration/Docs/Agents/Skills/RunSubagent/` — OK целиком.

### 🟡 Should Have

- **TOCTOU-семантика** — ✅. Комментарий «TOCTOU-семантика цепочки» присутствует в PHP-фрагменте `load_role_profile()` рядом с формированием конверта: резолв один раз на старте, конверт фиксирует состояние `config/chains.yaml`, повторный резолв при переходе не выполняется (E.2). Конверт содержит все элементы на момент резолва (подтверждено тестом `resolveOutputForChainConfigKeepsEightLinesAndEncodesEnvelope`). Обновление формулировки Should в файле задачи оформлено записью в Change History (автор — Тимлид Алекс) — допустимое оформление.

### 🟢 Could Have

- **Имя профиля в диагностике fail-fast** — ✅. Сообщения bash содержат имя роли и проблемного профиля; тесты проверяют наличие имени (`assertStringContainsString('same_as_primary', ...)`, `('reserve_copy', ...)`).

### ⚫ Won't Have — границы соблюдены

- Поведений повторов/переходов нет — тестов на переходы в diff нет; при отказе — прежний `agent_error_event` (код не тронут).
- PHP-исполнители не тронуты: `git diff --name-only -- src/` = ровно 3 файла (`FallbackConfigVo.php`, `RoleConfigVo.php` — только PHPDoc, `YamlRoleConfigMapper.php`). `CircuitBreakerAgentRunnerService`, `ResolveChainRunnerService`, `ExecuteAgentStepService`, `ExecutionFallbackConfigVo`, `DynamicLoopFallbackConfigVo` — без изменений.
- Env-канала нет: поиск по diff `FALLBACK_CHAIN`-подобных имён — 0 совпадений; источник истины один — `config/chains.yaml`.
- Число/порядок строк вывода не менялись (8 строк, guard добавлен, не убавлен).
- Список резервов — только уровень роли; `fallback` внутри `command_profiles`/`commands_by_complexity` не появился.
- Профили `qwen-token-plan-individual` (`deepseek_flash_1017_max`, `qwen_max_medium`, `qwen_max_xhigh`) в diff отсутствуют (grep — 0 совпадений); новые примеры/фикстуры используют `glm_*`, `mimo_pro_*`, `kimi_*`, `zai`, `xiaomi-token-plan-sgp`.

## Безопасность

- Секретов/токенов в diff нет; фикстуры используют вымышленные имена моделей и провайдеров.
- Маскирование промпта сохранено: `build_runner_command()` и обработка слотов (`@system-prompt`, `@append-system-prompt`, `@user-prompt`) не изменялись; тест `bothConsumersBuildEquivalentArgvForChainConfigRole` дополнительно проверяет пустой stdin при использовании слота.
- Сообщения об ошибках печатают только имена ролей/профилей и префиксы версий — значения команд (base64) в stderr не попадают.

## Замечания (Change Request, minor)

### CR-1 (minor): `docs/guide/roles.md:172–176` — fail-fast-правила сформулированы без разделения по слоям

Формулировка «Fail-fast-правила (проверяются до запуска агента...): неизвестное имя профиля, пустой список, не-строковый элемент, дубликат в списке, **совпадение резерва с выбранной primary или другим резервом**, одновременное задание `fallback.command` и `fallback.profiles`» читается как единый список, проверяемый при загрузке конфигурации. Фактически правило «совпадение резерва с выбранной primary или другим резервом» проверяется **только в bash-фрагменте `watch-subagent.sh`** (там primary известна после выбора тира сложности); PHP-загрузка (`YamlRoleConfigMapper`, путь `agent:orchestrate`/`agent:run`) это правило не проверяет — и в рамках постановки не должна (тир резолвится на границе модулей). Реализация соответствует постановке — расхождение только в тексте документации: без уточнения читатель ожидает fail-fast при загрузке конфига в PHP-пути и не получит его.

**Запрос на изменение:** в `docs/guide/roles.md` (строки 172–176) уточнить, где проверяется какое правило — например: «неизвестное имя, пустой список, не-строковый элемент, дубликат имени и конфликт полей проверяются при загрузке конфигурации (PHP) и в watch-subagent.sh; совпадение резерва с выбранной primary или другим резервом проверяется в watch-subagent.sh при резолве роли (primary зависит от тира сложности)».

### CR-2 (minor): `phpmd.baseline.xml:26–34` — рост baseline без отдельной техдолг-задачи

Добавлена запись `<violation rule="PHPMD\Rule\CleanCode\StaticAccess" file=".../FallbackConfigVo.php"/>`. Содержательно подавление допустимо: named constructors доменного исключения — статические фабрики, известный false positive (матрица решений гайлайна подавлений допускает `StaticAccess` для статических фабрик; прецедент — `CommandProfileVo` выше по файлу), причина задокументирована в комментарии. Однако правило-шлюз того же гайлайна: «не увеличивать baseline без отдельной согласованной задачи», а чек-лист ревью требует «причину и техдолг-задачу». В комментарии указана текущая фича-задача (TASK-feat-role-fallback-chain-contract) — она не является задачей на подавление/снятие подавления; соседний прецедент оформлен ссылкой на `TASK-techdebt-slot-contract-component`.

**Запрос на изменение (один из двух способов):**
1. создать техдолг-задачу в `todo/` на инвентаризацию/оформление подавлений `StaticAccess` для named constructors и сослаться на неё в комментарии baseline (по образцу `CommandProfileVo`); либо
2. оформить осознанное отступление в файле задачи (запись с причиной и утверждением тимлида) — тогда замечание снимается без правки кода.

## Наблюдения (не замечания, к сведению)

1. **Асимметрия bash/PHP по командным дубликатам:** bash дополнительно отклоняет «резерв совпадает с другим резервом» (не только с primary); PHP-маппер проверяет только дубликаты имён. Постановка этого для PHP не требует; полный обход списка PHP-исполнителем — отдельная задача, там валидацию уместно свести к единому набору правил. Зафиксировано здесь, чтобы не потерять при реализации следующего сегмента.
2. **`.make-check.json` в рабочем дереве** ссылается на текущий HEAD (`0b4955cf`). После коммита изменений хеш изменится — перед открытием PR необходимо повторить `make check`, чтобы маркер был связан с последним кодовым коммитом (CI `local-check-proof`).
3. Диагностика сценария «роль без командного профиля» не деградировала: фрагмент всегда печатает 8 строк (пустая строка 7), guard счётчика строк этот сценарий не перехватывает, прежнее сообщение сохранено (существующий тест на строке 614 `WatchSubagentScriptTest` зелёный).
4. Изменение постановки (уточнение Should Have по TOCTOU) оформлено записью в Change History файла задачи — допустимое оформление, замечание не выставляется.
5. Отчёт исполнителя (вывод сабагента) недоступен — ревью выполнено статически по diff и постановке, спорные места проверены точечным запуском затронутых тестов (все зелёные).

## Внешние источники

📚 Внешние источники не использовались — только материалы репозитория: постановка, конвенции (`docs/conventions/index.md`, `core-patterns/value-object.md`, `core-patterns/exception.md`, `core-patterns/mapper.md`, `ops/phpmd-suppressions-guidelines.md`), `docs/guide/review-functional.md`, `docs/conventions/testing/index.md`, диффы и код.

---

## Верификационное ревью (дополнение от 2026-12-07 21:05)

**Тип:** верификационный проход после доработки — проверялось только устранение замечаний CR-1 и CR-2 из настоящего отчёта. HEAD не изменился (`0b4955cf`), изменения по-прежнему незакоммичены; полный повторный осмотр не проводился. Новый файл отчёта не создавался — по регламенту верификационное ревью дополняет этот отчёт.

### CR-1 (minor): `docs/guide/roles.md` — разделение fail-fast-правил по слоям — ✅ Устранено

Новая формулировка (строки 172–179) явно разделяет правила:

- неизвестное имя профиля, пустой список, не-строковый элемент, дубликат имени и одновременное задание `fallback.command` + `fallback.profiles` — «проверяются дважды: при загрузке конфигурации (PHP, `YamlRoleConfigMapper`) и при резолве роли в `watch-subagent.sh`»;
- совпадение резерва с выбранной primary или другим резервом — «проверяется только при резолве роли в `watch-subagent.sh`» с объяснением причины: primary зависит от тира сложности, поэтому PHP-загрузка конфигурации это правило не проверяет.

Текст сверен с фактическим поведением кода, а не принят на слово:

- PHP-слой (`YamlRoleConfigMapper`): конфликт полей (`:209`), пустой список (`:243`), не-строковый элемент (`:254`), дубликат имени (`:263`), неизвестное имя (`:272`) — проверяются; совпадения с primary/резервом — нет. Соответствует тексту. ✅
- Bash-слой (`watch-subagent.sh`): конфликт (`:447`), пустой список (`:455`), не-строковый элемент (`:461`), дубликат (`:465`), неизвестное имя (`:470`), «резерв = selected primary» (`:496`), «резерв = более ранний резерв» (`:504`). Соответствует тексту. ✅

Доработка — правкой только `docs/guide/roles.md`; код и тесты не менялись, стражи обеих реализаций зелёные (см. таблицу ниже).

### CR-2 (minor): `phpmd.baseline.xml` — осознанное отступление — ✅ Устранено (вариант 2)

Тимлид оформил отступление допустимым способом, код не менялся:

- запись в разделе «Комментарии» файла задачи от 2026-12-07 (автор — тимлид): причина (матрица подавлений допускает `StaticAccess` для статических фабрик named constructors — известный false positive), прецедент `CommandProfileVo`, фиксация «замечание снято вариантом 2 из ревью»;
- запись в Change History (2026-12-07 21:00:45, Тимлид Алекс, «по ревью RV-F CR-2»);
- комментарий в baseline ссылается на задачу `TASK-feat-role-fallback-chain-contract` (само подавление не менялось с момента полного ревью).

Оформление соответствует `docs/guide/review-functional.md` («осознанное отступление — запись в файле задачи с причиной и утверждением тимлида»; оформленное расхождение замечанием не считается). Проверка `PHPMD` с baseline — exit 0 (см. таблицу ниже).

### Проверки верификационного прохода

| Проверка | Результат |
| :--- | :--- |
| `vendor/bin/phpmd src text phpmd.xml --baseline-file phpmd.baseline.xml` | exit 0 |
| `vendor/bin/phpunit tests/Unit/Infrastructure/Mapper/Chain/YamlRoleConfigMapperTest.php tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` | OK (92 tests, 435 assertions) |

### Вердикт верификации

**Апрув.** Оба замечания устранены: CR-1 — правкой документации, точно соответствующей фактическому поведению обоих слоёв проверки; CR-2 — осознанным отступлением, оформленным утверждённым тимлидом вариантом 2. Новых замечаний нет. Изменения готовы к коммиту и открытию PR.

Напоминание из «Наблюдений» полного ревью (не замечание): перед открытием PR повторить `make check` — маркер `.make-check.json` должен быть связан с последним кодовым коммитом (CI `local-check-proof`).
