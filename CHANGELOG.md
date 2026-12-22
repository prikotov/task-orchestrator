# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.16.1] - 2026-12-22

[Сравнение v0.16.0...v0.16.1](https://github.com/prikotov/task-orchestrator/compare/v0.16.0...v0.16.1)

Патч-релиз: сохранение `started_at` сессии динамической цепочки при перезаписи, правило о соавторах коммитов и обновление dev-зависимости `prikotov/git-workflow` до `v0.4.4`. Несовместимых изменений нет.

### Fixed

- DynamicLoop: `ChainSessionWriter` сохраняет `started_at` сессии при последующих записях состояния (#608); добавлен `ChainSessionWriterStartedAtTest`.

### Docs

- `AGENTS.md`: добавлена ссылка на правило о запрете инструментов в `Co-authored-by` (#604).

### Changed

- `prikotov/git-workflow` (dev-зависимость) обновлён с `v0.4.3` до `v0.4.4` (#604).

## [0.16.0] - 2026-12-19

[Сравнение v0.15.1...v0.16.0](https://github.com/prikotov/task-orchestrator/compare/v0.15.1...v0.16.0)

Единый контракт командных профилей (профиль роли — полная команда со слотами и единственный источник истины) и цепочка резервных профилей сабагента с повторами при временных отказах провайдера. Несовместимые изменения — в «Changed (breaking)».

### Added

- Доменный компонент слот-контракта командных профилей в домене агента (TASK-techdebt-slot-contract-component): `CommandProfileVo` + `CommandProfileSlotEnum` + `AppendPromptSlotValueVo` + `SlotResolvePolicyEnum` в `src/Module/AgentRunner/Domain/` — единый дом имён слотов и правил подстановки (substring-скан, место скана по авторскому профилю без пересканирования подстановок, guard на повтор `@user-prompt` по вхождениям внутри каждого публичного сценария, явные политики резолва strict/softPreservingLiterals — codex-раннер сохраняет предсуществующую soft-семантику, приоритет именованных слотов над `@файл`-резолвом, точная операция fallback-команды с формулой доставки ENSURE_DELIVERY, стратегии значения `@append-system-prompt` с единой реализацией TOML-экранирования). Копии слот-логики удалены: `PiAgentRunnerService` (strict + план резолва, файловый I/O в Infrastructure), `CodexAgentRunnerService` (явная soft-политика) и `ProductionLikeConnectivityCommandResolverService` переведены на компонент; методы `resolveSlot` со строковым `$marker` удалены из интерфейсов и реализаций форматтеров (в DynamicLoop — как мёртвые без вызовов; в ChainExecution единственный вызов — резолв fallback-команды — заменён семантическим `FormatPromptServiceInterface::deliverSystemPrompt`).
- Application API модуля AgentRunner для внешних потребителей (TASK-techdebt-slot-contract-component): `ResolveSlotsQuery` + Handler + DTO (ADR-011) — семантический слот-резолв (`command`, `runner`, `semanticSlots`, политика доставки ENSURE_DELIVERY); литералы маркеров и флагов слотов живут только в модуле AgentRunner; доменные исключения транслируются в `ResolveSlotsFailedException` с деталями (имя слота, число вхождений). Потребители подключены через Integration ACL своих модулей: `ChainDefinition\CommandSlotResolverService` (connectivity-резолвер, guard дублей выполняет компонент — `RuntimeException` с контекстом роли сохранён), `ChainExecution` (`ResolveChainRunnerService`, `PromptFormatterService`); DynamicLoop в ACL не нуждается — его мёртвый `resolveSlot` удалён без замены.
- Слот `@user-prompt` командного профиля: подставляет финальный пользовательский промпт на своей позиции. Опционален: без него промпт доставляется по прежнему — PHP-оркестратор добавляет последним позиционным аргументом, `watch-subagent.sh` передаёт через stdin (обратная совместимость). Повтор слота — fail-fast до запуска. Поддержан в `PiAgentRunnerService`, `watch-subagent.sh` и connectivity-резолвере (TASK-feat-unified-profile-command-contract).
- Слот `@user-prompt` в `CodexAgentRunnerService` (TASK-techdebt-codex-user-prompt-slot): промпт подставляется на позиции слота в codex-профиле — точная и встроенная формы (подсчёт вхождений и fail-fast едины с `PiAgentRunnerService` и `watch-subagent.sh`; место скана runner-специфично — codex сканирует авторский профиль до любых подстановок, подстановки не пересканируются), повтор вхождения — fail-fast до запуска; без слота — историческое поведение (промпт последним позиционным аргументом). Кейсы эквивалентности codex-профиля со слотом (обе формы) добавлены в `ProfileContractEquivalenceTest` — argv совпадает по всем элементам, кроме элемента с финальным пользовательским промптом (его состав — ответственность потребителя).
- Валидатор pi-профилей: предупреждение (не ошибка), если команда таргетирует pi без машиночитаемых флагов `--mode json -p` — такой запуск даёт пустой поток без JSONL-событий (класс дефекта host TasK 21.11.2026). Предупреждение пишется оркестратором (logger `PiAgentRunnerService`) и `watch-subagent.sh` (stderr).
- Интеграционный тест эквивалентности потребителей `ProfileContractEquivalenceTest`: один и тот же профиль даёт идентичный argv у `PiAgentRunnerService::buildCommand()` и `watch-subagent.sh` (кроме состава финального промпта).
- Участниковая метрика в отчётах и сессиях динамических цепочек (#487): в `audit.jsonl` и `session.json` (`rounds[]`) фиксируются токены с кеш-разбивкой (`usage.cacheRead`/`cacheWrite`) и модель шага; в text/json-отчётах — секция «Participants metrics» (модель, выступления, фасилитатор, время, токены, cache %, cost); resume старых сессий без новых полей показывает «н/д» без падений.
- Контракт цепочки резервных профилей роли (сегмент 1/3 цепочки резервного запуска сабагента, TASK-feat-role-fallback-chain-contract): необязательное поле `roles.<role>.fallback.profiles` в `config/chains.yaml` — упорядоченный список имён `command_profiles` уровня роли; конфликт с `fallback.command` и некорректные значения — fail-fast до запуска агента; `watch-subagent.sh` передаёт цепочку base64-конвертом `TO_PROFILE_CHAIN_V1` (без резерва — 8-строчный контракт профиля байт-в-байт прежний); проекции `getCommand()`/`getRunnerName()` сохраняют обратную совместимость PHP-потребителей (#558).
- Повторы при временных отказах провайдера и изоляция попытки (сегмент 2/3, TASK-feat-watch-subagent-transient-retry): классификатор ошибок v2 `classify_assistant_error()` → `error_class`/`error_code` (`insufficient_quota`, `rate_limit`, `overloaded`, `server_error`, `network_timeout`, `connection_reset` и др.); ресурсы попытки изолированы (артефакты `attempt-NNN/`); повторяются только временные классы — 2 повтора (3 попытки) с паузами 2с→4с и cap по soft/hard-бюджету; env `WATCH_RETRY_MAX_RETRIES`/`WATCH_RETRY_INITIAL_DELAY` с fail-fast валидацией; исчерпание — `reason=provider_retries_exhausted`; в raw-выводе события всех попыток, в text/tools/files — только успешной (#559).
- Диспетчер перехода на резервные профили при исчерпании квоты (сегмент 3/3, TASK-feat-runner-provider-fallback): при `insufficient_quota` запуск продолжается следующей командой цепочки (primary → fallback1 → …), повторы на резерве — та же политика; успех резерва = успех запуска; исчерпание списка — exit 1, `reason=fallback_exhausted`, перечень пройденных профилей; слоты и pi-флаги всей цепочки предпроверяются до запуска агента; наблюдаемость: события `fallback_transition`/`fallback_profile_active`, счётчики `attempts_total`/`retries_total`/`fallbacks_total`/`fallback_used`/`final_profile` в RUN SUMMARY; конфиг без цепочки — прежнее поведение (#560).

### Changed

- Единое правило места скана слотов (TASK-techdebt-slot-contract-component): скан — по авторскому профилю роли до любых подстановок, подстановки не пересканируются — правило действует для всех PHP-потребителей без runner-исключений; pi-раннер приведён к общему правилу (ранее сканировал уже собранную команду после runnerArgs и резолва `@файл → содержимое`; для реалистичных профилей поведение совпадает). Реализация — `CommandProfileVo`; `docs/guide/roles.md` описывает правило без runner-исключений.
- `watch-subagent.sh` (скилл `run-subagent`, CONTRACT v2): командный профиль роли исполняется дословно — единственный путь исполнения; hard-coded per-runner шаблоны pi/codex удалены (решение владельца 2026-12-01), роль без командного профиля — fail-fast ошибка запуска. Профиль с любой консольной командой (не только pi/codex) запускается без правок скрипта: для неизвестных раннеров успех определяется по exit-коду процесса, форматы вывода `text/tools/files` недоступны (только `raw`). Флагов `--runner`/`--provider`/`--model`/`--reasoning` нет (удалены, см. Changed (breaking)); слот `@append-system-prompt` подставляется путём к файлу роли (эквивалентно PHP-оркестратору). Extract метаданных provider/model/thinking сохранён (run-лог, событийные фильтры) — TASK-feat-unified-profile-command-contract.
- `watch-subagent.sh`: полный текст промпта больше не пишется в run-log (риск утечки секретов и лишний объём): при профиле со слотом `@user-prompt` элемент argv со слотом маскируется, вместо значения — отпечаток (длина + SHA-256); без слота промпт идёт через stdin, лог argv не менялся.
- `PiAgentRunnerService`: все именованные слоты (`@system-prompt`, `@append-system-prompt`, `@user-prompt`) подставляются внутри элемента (substring-семантика — единая с `watch-subagent.sh` и codex-раннером): встроенные формы `--system-prompt=@system-prompt` и `-c model_instructions_file=@append-system-prompt` теперь работают и в PHP; пара флаг/значение не дублируется. Повтор `@user-prompt` — fail-fast по вхождениям (в том числе два слота в одном элементе). Валидатор pi-профиля распознаёт встроенную форму `--mode=json` (ложные срабатывания на валидный профиль устранены).
- `ProductionLikeConnectivityCommandResolverService`: слот `@user-prompt` подменяется тестовым промптом на своей позиции; без слота промпт по-прежнему добавляется последним позиционным аргументом.
- `PiAgentRunnerService` (доработка архитектурного ревью 2026-12-01, A-CR-1/A-CR-2): слот `@system-prompt`/`@append-system-prompt` без резолвнутого значения — fail-fast `InvalidArgumentException` до запуска (литерал слота больше не уходит в CLI); в одном элементе подставляются ВСЕ вхождения слотов (несколько разных слотов в одном элементе допустимы — семантика едина с `watch-subagent.sh` и codex-раннером); подавление пары `--system-prompt` симметрично append-паре — по любому вхождению слота (не-флаговое встраивание `model_instructions_file=@system-prompt` больше не дублирует пару из запроса).
- `validate:connectivity` (A-CR-4): повтор слота `@user-prompt` в команде роли — ошибка валидации (реальные потребители отклоняют дубль до запуска, валидация не должна одобрять профиль, который молча не запустится).
- Документация: контракт слотов и примеры pi/codex/другого CLI — `docs/guide/roles.md`, скилл `run-subagent` (`SKILL.md`), примеры в `config/chains.yaml`; зафиксировано расхождение value-семантики `@append-system-prompt` в codex-профилях (PHP-раннер — содержимое/TOML, навык — путь; унификация — техдолг `todo/backlog/TASK-techdebt-codex-user-prompt-slot.todo.md`).
- Контракт `@append-system-prompt` (TASK-techdebt-codex-user-prompt-slot, A-CR-3): runner-специфичное значение слота зафиксировано как контракт, а не расхождение — PHP codex-раннер подставляет TOML-экранированное содержимое (`developer_instructions` codex принимает только текст), pi-раннер и навык — путь, connectivity-резолвер воспроизводит обе ветки по `usesCodexSemantics`. `@techdebt`-пометки в `CodexAgentRunnerService` и формулировки «расхождение/техдолг/унификация» в `docs/guide/roles.md` сняты: семантика описана как правило контракта (правило переноса codex-профилей со слотом между потребителями сохранено).
- Локальная заслонка перед пушем (`make gate`, TASK-build-local-push-gate): `bin/local-gate` классифицирует изменения относительно merge-base с `origin/main` — правки кода прогоняют `bin/local-check-proof` (доказательство прогона — строка-трейлер `Local-Check-Proof: <sha>` в теле финального коммита PR, ссылается на последний кодовый коммит; уточнено в #599), docs/todo-only — `validate-todo` + `md-links`; хук pre-push вызывает заслонку, `install-hooks` идемпотентен; чеклисты `AGENTS.md` и скиллов `task-via-subagents`/`epic-via-subagents` обновлены (#584).
- Усиление модуля GitIdentity: токен пишется в кеш после `chmod 0600` с верификацией прав (fail-fast), права и содержимое PEM проверяются по `realpath` (symlink не обходит проверку), `GitIdentityException` реализует `DomainExceptionInterface` (#590, нит-замечания — #592).
- Обновление зависимостей: `prikotov/*` подняты до актуальных; обновлены `twig/twig` (v3.28.0 → v3.31.1) (#514) и `symfony/twig-bundle` (v8.1.2 → v8.1.9) (#520); все зависимости обновлены в рамках ограничений (#520); dev-зависимости: `prikotov/coding-standard` v0.34.0 → v0.36.1 (#514, #541, #567), `prikotov/todo-md` ^0.4.0 → ^0.10.0 (#507, #578, #586, #589).

### Fixed

- `watch-subagent.sh` (скилл `run-subagent`): отказ провайдера во время хода ассистента больше не маскируется под успех запуска (инцидент 2026-12-06: HTTP 429 `insufficient_quota` — ход с `stopReason:"error"`, пустым `content` и нулевым usage, затем `agent_end` — давал `exit 0 reason=success_agent_end`). Последний `message_end` ассистента с `stopReason:"error"` или непустым `errorMessage` завершает запуск ошибкой: `reason=agent_error_event`, exit ≠ 0, текст ошибки провайдера — в stderr запуска и `run.log` (маскирование промпта не тронуто), в `RUN SUMMARY` — `error_class=provider|agent|unknown` по паттернам README навыка (`429`, `5xx`, `quota`, `overloaded`, `rate limit`, `timeout`, `Connection` → `provider`; иная ошибка хода → `agent`; отказ без текста → `unknown`) — вход для будущего автоматического резервного запуска (TASK-feat-runner-provider-fallback). Детект строго по `stopReason`/`errorMessage` последнего хода: `stopReason:"stop"`/`"length"` с пустым контентом и внутренние ретраи pi не считаются отказом; codex-ветка (`turn.failed`) и существующие причины (`missing_agent_end`, `runner_failed_event`) без изменений (TASK-fix-watch-subagent-false-success-on-provider-error).
- `watch-subagent.sh` (скилл `run-subagent`): файл задачи без поля `complexity` (или с пустым полем) больше не уходит на молчаливый `C0` — берётся уровень по умолчанию `C3` (именованная константа фрагмента; решение владельца 2026-12-06: автономная работа сабагентов без остановки на уточнение уровня), в `run.log` источник уровня для такого пути отмечается `source=default` (раньше были только `explicit`/`task-file`). Вводящее в заблуждение `Invalid complexity "---"` для пустого поля перед разделителем `---` front matter больше не появляется (пустое поле приравнено к отсутствующему); шаблоны разбора поля не пересекают границу строки (дословно как эталонный парсер PHP-команд `TaskComplexityResolverService::fromTaskFile()`), поэтому значение на следующей строке за пустым полем не читается — оба угла симметрично дают умолчание `C3`; невалидное непустое значение в строке поля по-прежнему даёт прежний отказ `Invalid complexity "<значение>" in task "<TASK-ID>".`. Контракт PR #479 не меняется: явный `--complexity` важнее файла задачи, отсутствие обоих источников — отказ (TASK-fix-watch-subagent-task-file-complexity-required).
- `CodexAgentRunnerService`: исправлен путь к задаче техдолга в `@techdebt`-комментарии (`todo/backlog/TASK-techdebt-codex-user-prompt-slot.todo.md`, A-CR-5 ревью 2026-12-01).
- resume dynamic-цепочки: аргумент `task` доходит до промптов фасилитатора — блок «Дополнение от Лида» в `facilitator_continue`/`facilitator_start`; пустой addendum не рендерится, resume без `task` — прежнее поведение (#486).
- `ChainSessionWriter::startSession()` сбрасывает накопленное состояние прежней сессии (`roundFiles`, `invocation`, `budget`, `resumedState`) — повторное использование экземпляра после resume не наследует поля; нормализация пустого `error_message` при resume задокументирована (`''` эквивалентно отсутствию ключа) (#530).
- `parseRoundFiles()` dynamic-loop: is_string-гейты для опциональных полей файла раунда (`response_file`, `error_file`, `error_message`) и типизация `system`/`user`/`role` — повреждённая запись раунда не роняет resume неинформативной ошибкой типов (#533, #534).
- Гейт `make validate-todo` — один вызов `todo-md validate` с агрегированным кодом возврата: невалидная задача в любой позиции выборки краснит цель (ранее цикл по файлам мог пропустить битую в середине) (#539).
- System-преамбула сессии brainstorm (`config/prompts/brainstorm/brainstorm_system.txt`) переписана без мёртвых плейсхолдеров — нейтральный русский preamble; интеграционный линт-тест не допускает возврата плейсхолдеров (#543).
- Прокси-мост HTTPS: accept-цикл разблокирован для параллельных туннелей — последовательные соединения больше не блокируют accept (#547).
- Наблюдатель stall больше не убивает живые запуски `watch-subagent.sh`: построчный дренаж `wait_agent` обновляет метку последнего события, маркер дренажа защищает хвостовое окно финализации; раннер в сетевом ожидании (epoll-семейство `wchan`) не подлежит stall ни в цикле, ни в watcher — детект реальных зависаний сохранён (#561).
- Флаки-тест прокси-моста: харнесс терял 8153 байта payload при медленном ответе CONNECT (`readUntil()` отбрасывал остаток после `\r\n\r\n`); остаток сохраняется и подставляется в начало чтения; в продукте — страховка: дочитка буферизованных OpenSSL-байтов (`drainTlsBufferedBytes()`) в обоих циклах моста (#562).
- Атрибуция сигналов и изоляция логов параллельных инстансов `watch-subagent.sh` (инцидент 2026-12-10 — внешний SIGTERM за 5 секунд до старта запуска потребителя): RUN START фиксирует `watch_pid`/`parent_pid`/`parent_cmd`; TERM/INT/HUP печатаются в RUN SUMMARY (`signal=`); env `WATCH_LOG_AREA` изолирует области логов (`var/log/watch-subagent-<area>`); pgrep/pkill по имени скрипта запрещены контрактом скилла; тестовая фикстура по умолчанию пишет в область `tests` (#563, изоляция фикстуры — #564).
- Пакет мелких ремонтов `watch-subagent.sh`: снапшот потомков до отправки TERM (остатки завершаются по снапшоту), атомарная запись метки последнего события (tmp+mv) в обоих писателях, настоящие переводы строк в сообщениях PHP-фрагмента, `|| true` в `_process_is_dead_or_zombie` против срыва `set -e` (#582).

### Changed (breaking)

- Скрытые runner-default подстановки в PHP удалены: пустая команда роли (`AgentRunRequestVo::$command` пуста) в `PiAgentRunnerService::buildCommand()` и `CodexAgentRunnerService::buildCommand()` больше не подменяется шаблоном `pi --mode json -p` / `codex exec ...` — бросается fail-fast `InvalidArgumentException` «у роли X нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml» (паритет с bash-контрактом «профиль — единственный источник истины», решение владельца 2026-12-01, пункт 16 ревью). Тот же fail-fast добавлен в `PromptFormatterService::buildAgentInvocation()` модулей ChainExecution и DynamicLoop (там пустая команда тихо давала pi-шаблон в строке вызова). Транспортные VO (`AgentRunRequestVo`, `RunAgentCommand`) допускают пустую команду — ранняя валидация на границе, проверка исполняемости — в потребителях; connectivity-резолвер и `DynamicRoleCommandHelper` уже были fail-fast, продакшн-роли в `config/chains.yaml` все имеют `command_profile`.
- Fallback-шаблоны pi/codex в `watch-subagent.sh` удалены: роль без командного профиля завершается ошибкой «у роли X нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml» — это задача валидации конфигурации, а не fallback. Осознанное отступление от Must Have постановки «fallback для пустых профилей сохранён + warning» — решение владельца 2026-12-01 (запись в `todo/done/TASK-feat-unified-profile-command-contract.todo.md`).
- `agent:run` больше не собирает команду из CLI-флагов: командный профиль роли резолвится из `config/chains.yaml` (`command_profile`/`commands_by_complexity`) по тому же ACL-пути, что у `agent:orchestrate`. Добавлены опции `--complexity` (C0–C5) и `--task-id` (сложность из файла задачи); роль без командного профиля — fail-fast ошибка запуска. Ранее команда жила за счёт удалённого скрытого дефолта `pi --mode json -p` и падала для любой роли с неисполнимой подсказкой (CR-1 ревью 2026-12-01, решение владельца — вариант A «паритет с agent:orchestrate»).
- `agent:run`: флаги `--runner`/`--model` стали проверками согласованности с командным профилем роли (в `watch-subagent.sh` решением владельца принята более строгая политика — флаги удалены вовсе, см. ниже): не переданы — ок, совпали — no-op, расхождение — ошибка «профиль — единственный источник истины — измените командный профиль». Опции `--tools`/`--context`/`--working-dir`/`--no-context-files` работают как прежде; `--timeout` — тоже, но таймаут роли из `config/chains.yaml` (`timeout`) теперь приоритетнее CLI `--timeout` (паритет с путём цепочек; в хост-конфиге ни одна роль таймаут не задаёт, поэтому фактическое поведение CLI без правок конфига не изменилось).
- Model из запроса шага цепочки больше не доставляется в argv: модель задаёт только командный профиль роли (паритет pi/codex раннеров, CR-2 ревью 2026-12-01). Инъекция `--model` из запроса удалена из `PiAgentRunnerService::buildCommand()` и обоих `PromptFormatterService::buildAgentInvocation()` (ChainExecution, DynamicLoop) — строка invocation в отчётах/сессии соответствует фактическому argv. Значение `model` сохраняется в метаданных запроса/отчётов.
- Проекты-потребители, вызывающие `watch-subagent.sh` с явными `--runner`/`--model`/`--provider`/`--reasoning`: флаги удалены (доработка решения владельца 2026-12-01 — рудимент: значений не поставляли, вызывателей нет). Нераспознанный аргумент вида `--xxx` — ошибка запуска exit 1 с подсказкой «значения runner/provider/model/reasoning берутся из командного профиля роли (config/chains.yaml)»; раньше нераспознанный флаг молча попадал в позиционный промпт. Позиционный промпт, не начинающийся с «--», и промпт через stdin работают как прежде. Переносите нужные значения в командный профиль роли (`commands_by_complexity` или `command_profile`).
- Env `RUNNER`/`PROVIDER`/`MODEL`/`REASONING` больше не читаются: команда и метаданные берутся только из командного профиля роли.
- Командные профили codex в навыке: скрипт больше не добавляет `-o last_message`, `--dangerously-bypass-approvals-and-sandbox`, `additional_instructions` и базовый системный промпт сам — профиль обязан быть полной командой (включая `-c model_instructions_file=@system-prompt`). Ответ скилла извлекается из потока JSONL-событий codex (`turn.completed`/`item.completed`) — флаг `-o` для этого не нужен; rollout-журналы/ephemeral настраиваются флагами внутри профиля (env `WATCH_CODEX_EPHEMERAL` удалён).
- Роли с командным профилем через навык run-subagent: bootstrap-инструкция become-role и базовый системный промпт больше не добавляются скриптом — профиль обязан содержать слоты `@system-prompt`/`@append-system-prompt`, иначе роль и базовый промпт не инжектятся вовсе. Все профили всех ролей host-конфига `config/chains.yaml` содержат слоты; закреплено config-линт тестом `everyHostRoleProfileContainsRoleInjectionSlot` (watch-subagent скрипт-тест).
- Единый строгий контракт входа уровня сложности на CLI-границе (TASK-fix-complexity-input-contract) — ужесточение поведения, описанного в пункте ниже (TASK-fix-orchestrate-complexity-required), устраняет его несовместимые входы. Три выравнивания: (1) `--task-id` у `agent:run` объявлен «значение обязательно» (`VALUE_REQUIRED`, как у `agent:orchestrate`): голая опция без значения — ошибка разбора ввода Symfony `The "--task-id" option requires a value.` (код `1`) вместо прежней неточной подсказки «Complexity is required…»; (2) поле `complexity` файла задачи читается **только из YAML front matter** (блок от первой строки `---` до следующей `---`; BOM в начале файла игнорируется) — строки `complexity: …` в теле документа (цитата чужой шапки, пример в тексте) больше не читаются: у `agent:orchestrate`/`agent:run` это «Missing complexity…», у `watch-subagent.sh` — умолчание `C3 source=default` (синхронный встроенный парсер скрипта приведён к тому же контракту); (3) каноничная форма значения — строгий верхний регистр `C0–C5` в обоих источниках, как у явной опции: `complexity: c2` в файле — ошибка `Invalid complexity "c2" in task "<TASK-ID>".` вместо молчаливого «исправления» в `C2` (флаг регистронезависимости удалён из шаблонов резолвера и парсера обёртки). Проекты-потребители: переносите поле `complexity` в шапку файла задачи и храните значение в верхнем регистре (`C0–C5`); файлы со строчным значением или полем только в теле перестанут читаться. Успешные запуски с валидным заглавным полем в шапке не меняются (коды выхода, тексты, выбранные команды ролей); `--complexity`, умолчание обёртки `DEFAULT_TASK_COMPLEXITY = 3`, модель resume — без изменений.
- `agent:orchestrate` и `agent:run` больше не подставляют `C3` при отсутствии уровня сложности (TASK-fix-orchestrate-complexity-required): запуск без `--complexity` и без `--task-id` (включая `--dry-run`) завершается ошибкой валидации до поиска цепочки — у `agent:orchestrate` код `5` (`invalidConfig`), у `agent:run` код `1`; текст общий: `Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.` Файл задачи/эпика без поля `complexity` (или с пустым полем) — ошибка `Missing complexity in task "<TASK-ID>": expected "complexity: C0-C5" or explicit --complexity.` (те же коды `5`/`1`). Исключения: `--validate-config` (уровень не используется — ранний выход до резолва) и `--resume` (уровень — из `session.json`; `--task-id` при resume игнорируется, явный `--complexity` — переопределение). Приоритет ошибок: валидация уровня срабатывает раньше поиска цепочки — `agent:orchestrate "test" --dry-run --chain=no_such_chain` без уровня даёт код `5` «Complexity is required…», с уровнем — код `3` (`chainNotFound`). Вывод `--dry-run` печатает строку выбранного уровня `Complexity: C<n>`. Явная опция `--complexity` принимает только строгие `C0`–`C5` (`c2` — ошибка `Invalid complexity "c2": expected C0-C5.`); поле `complexity` файла задачи читалось без учёта регистра — это поведение отменено последующим ужесточением контракта (см. предыдущий пункт): поле теперь разбирается только из YAML front matter и только в строгом верхнем регистре `C0–C5`, строчное значение — ошибка.
- Проекты-потребители и ручные вызовы `agent:orchestrate`/`agent:run`: передавайте уровень явно — `--complexity C0–C5` либо `--task-id TASK-*` с обязательным полем `complexity` в файле `todo/<id>.todo.md` (файл ищется ровно один в `todo/`, `todo/done/`, `todo/backlog/`, `todo/cancelled/`). Скрипты, конвейеры и внешние обёртки, запускавшие команды без уровня, перестанут работать до добавления опции; для `--resume` и `--validate-config` уровень не требуется. Уровень выбирает команду роли из отклонений `commands_by_complexity` — сейчас они заданы у 3 ролей из 10 (`backend_developer_levsha`, `backend_developer_tony`, `code_reviewer_backend_puaro`), у остальных уровень запускаемую команду не меняет.

## [0.15.1] - 2026-11-12

[Сравнение v0.15.0...v0.15.1](https://github.com/prikotov/task-orchestrator/compare/v0.15.0...v0.15.1)

Обратная связь постановщику в ретроспективе и обновление dev-зависимости todo-md до v0.4.0. Несовместимых изменений нет.

### Added

- Скилл `retrospective`: обратная связь постановщику — Шаг 2 («Анализ ролей и постановки») определяет постановщика предмета ретро по файлу, RACI и первоисточникам сессии и формирует четыре блока (что и когда делать, чего и когда не делать, что делают хорошо, что следует изменить) с доказательствами по контракту; Шаг 6 — обязательный раздел в файле ретро, Шаг 8 — блок в отчёте; шаблон ретро и README дополнены. Адресат-владелец — только по работам, где постановку делал он сам (#481).

### Changed

- `prikotov/todo-md` (dev-зависимость) обновлён с `v0.3.0` до `v0.4.0`: CLI `create`/`start` принимает модель и уровень мышления явными ключами `--model`/`--thinking`; ограничение `^0.3.0` → `^0.4.0` (#482).

## [0.15.0] - 2026-11-11

[Сравнение v0.14.1...v0.15.0](https://github.com/prikotov/task-orchestrator/compare/v0.14.1...v0.15.0)

Обязательный уровень сложности при запуске сабагентов (`run-subagent`) и строка сложности в run-log. Несовместимое изменение: `watch-subagent.sh` больше не запускается без `--task-id`/`--complexity`.

### Changed

- `watch-subagent.sh` (скилл `run-subagent`): обязателен один из параметров `--task-id`/`--complexity` — запуск без них завершается ошибкой до старта раннера. Некорректное значение `--complexity` (вне `C0–C5`) также отклоняется до запуска. Причина: ~96% запусков в проектах-потребителях падали в дефолт, из-за чего тиры моделей `commands_by_complexity` не включались. В `RUN START` run-log добавлена строка `complexity=<C0–C5> source=<explicit|task-file> task_id=<ID|none>` (#479).
- Документация скиллов `run-subagent`, `task-via-subagents`, `epic-via-subagents` и `docs/guide/roles.md` синхронизирована с новым требованием (#479).

### Несовместимость

- Проекты-потребители, вызывающие `watch-subagent.sh` без параметров сложности (вне-задачные запуски — ретро, диагностики, внешние обёртки), должны передавать `--complexity C0–C5` (для задач с файлом — `--task-id TASK-*`).

## [0.14.1] - 2026-11-10

[Сравнение v0.14.0...v0.14.1](https://github.com/prikotov/task-orchestrator/compare/v0.14.0...v0.14.1)

Актуализация скилла `pi-native-rendering` под pi 1.5.1 и новые research-постановки.

### Changed

- Скилл `pi-native-rendering` актуализирован под pi 1.5.1: рисуемые типы диаграмм расширены (`pie`, `mindmap`, `timeline`, `gitGraph`), запрет перенесён на нерисуемые (`gantt`, `journey`, `quadrantChart`, `sankey`); добавлен блок «Кликабельность ссылок» — эталон `file://`/`https://` и отказ для голых/относительных/тильда-путей (#476).
- Обновлены выводы ZCode: bundled headless CLI (desktop v3.17.2) (#473).

### Added

- Research-постановки: память агента (Anthropic, Osinara), агентное ревью кода (Anthropic), гид Google по agent skills, feasibility dsh, X-пост dsh (#471, #474, #475).

## [0.14.0] - 2026-11-08

[Сравнение v0.13.0...v0.14.0](https://github.com/prikotov/task-orchestrator/compare/v0.13.0...v0.14.0)

Скилл встроенного рендеринга pi в каталоге пакета и полный каталог skills в PHAR.

### Added

- Скилл `pi-native-rendering` в каталоге пакета (`docs/agents/skills/`): встроенный рендеринг pi для ролей — mermaid (flowchart/sequence/state/class/er), LaTeX, GFM-таблицы, kitty-картинки; подключён 7 пакетным ролям (Гэндальф, Локи, Шерлок, Гермиона, Остап, Левша, Тони); downstream-хосты переопределяют per-skill (#469).

### Fixed

- PHAR пакует весь каталог `docs/agents/skills` вместо одного `become-role`: smoke-фаза `[layout]` падала на ролях со скиллом, отсутствующим в PHAR (#469).

## [0.13.0] - 2026-11-07

[Сравнение v0.12.0...v0.13.0](https://github.com/prikotov/task-orchestrator/compare/v0.12.0...v0.13.0)

Пер-скилл приоритет каталогов навыков: host-проект дополняет и переопределяет skills пакета.

### Added

- Резолвинг skills по упорядоченному списку каталогов (host-проект → package): первый каталог, содержащий `<name>/SKILL.md`, выигрывает — host-проект переопределяет одноимённые skills и добавляет свои, не отключая пакетные (#466).
- `HostPackageLayoutResolver::resolveSkillsDirs()` — существующие каталоги skills в порядке приоритета с дедупликацией корней (#466).
- Env-процессор layout: дискриминатор `skills_dirs` и динамический параметр `task_orchestrator.skills_dirs` (выбор каталогов не запекается в контейнер — QA-3) (#466).

### Changed

- **Internal BC:** конструктор `YamlLoadSkillFrontmatterService` изменил аргумент `$skillsDir` → `$skillsDirs` (строка-список через «|»); сервис internal Infrastructure-слоя, внешних потребителей нет (#466).

## [0.12.0] - 2026-11-06

[Сравнение v0.11.0...v0.12.0](https://github.com/prikotov/task-orchestrator/compare/v0.11.0...v0.12.0)

Выбор команд по сложности во всех типах цепочек, упрощённый системный промпт ролей и обновление пакетов `prikotov/*`.

### Changed

- Для запуска ролей Pi используется собственный упрощённый системный промпт через `--system-prompt`, без штатной преамбулы и документации Pi; схемы инструментов и навыки сохраняются (#460).
- **Несовместимо:** resume dynamic chain требует целочисленное поле `complexity` (`0–5`) в `session.json`; сессии без него отклоняются с ошибкой вместо неявного `C3` (#460).

### Added

- Выбор команды роли по сложности задачи в PHP-оркестраторе: `agent:orchestrate` принимает `--task-id TASK-*` (поле `complexity` файла задачи в `todo/`) и явный `--complexity C0–C5` (приоритет; по умолчанию `C3`). Отклонения `commands_by_complexity` применяются на ACL-границе мапперов ChainExecution/DynamicLoop (`RoleConfigVo::resolveCommandByComplexity()`, правило «точный уровень → ближайший выше → ближайший ниже, базовая команда = C3») — единое правило с `watch-subagent.sh` (навык run-subagent) (#460).
- `YamlChainLoaderService` резолвит `commands_by_complexity` в полные команды при загрузке: имена профилей из `command_profiles` и inline-команды попадают в `RoleConfigVo`; валидация fail-fast сохранена (уровни `C0`–`C5`, существование профилей, непустота inline-команд) (#460).

## [0.11.0] - 2026-11-05

[Сравнение v0.10.0...v0.11.0](https://github.com/prikotov/task-orchestrator/compare/v0.10.0...v0.11.0)

### Added

- Выбор именованного командного профиля сабагента по сложности `TASK-*` через `--task-id` или явный `--complexity`, а также разделение базового и ролевого системных промптов (#457, #458).

## [0.10.0] - 2026-11-03

[Сравнение v0.9.2...v0.10.0](https://github.com/prikotov/task-orchestrator/compare/v0.9.2...v0.10.0)

### Added

- Runtime-резолвинг host-layout: `package_dir` и `phar_path` вычисляются в рантайме (`src/Component/Layout`) вместо заморозки в кеше контейнера — пакет работает из любых расположений хоста (#440, #448).
- Автоматическая очистка устаревших PHAR-кеш-корней (`src/Component/PharCache`): при запуске PHAR из нового расположения прежний корень `<sys_tmp>/task-orchestrator/<hash>` удаляется сам — маркер владения с self-hash, boot-time `flock`-арбитр активности, очистка только в PHAR-режиме, проверки через `lstat` без перехода по симлинкам; активные (чужой `flock`), чужие по владельцу, неизвестные (без маркера, включая legacy) и симлинковые узлы сохраняются. Сбой очистки даёт warning-диагностику (только счётчики) и не меняет exit code команды (#443).
- `bin/phar-smoke`: production-safe сборка PHAR с проверкой точной версии и регистрации команд.

### Fixed

- `watch-subagent.sh`: дефолтный `NO_PROXY` для локальных адресов (#434); публикуемый скрипт без приватных хостов, обход прокси — через окружение проекта (#435).
- Профили ролей `config/chains.yaml` синхронизированы с принятыми раскладками моделей, включая mimo (#442).

### Changed

- Профили делегирования переведены на flash-first модели и умеренные режимы рассуждения; расклад владельца (Z.AI GLM, Kimi, MiMo, Ollama) — на контракт API не влияет (#442, #449).
- Dev-зависимость `prikotov/coding-standard` → 0.33.2 (#441).

## [0.9.2] - 2026-09-25

[Сравнение v0.9.1...v0.9.2](https://github.com/prikotov/task-orchestrator/compare/v0.9.1...v0.9.2)

### Changed

- Правила soft-таймаута сабагентов для задач с большим объёмом чтения: C3 поднят до 1800 с с сохранением правила увеличения при перезапуске; руководство оформлено примечанием к таблице таймаутов (#423).

## [0.9.1] - 2026-09-25

[Сравнение v0.9.0...v0.9.1](https://github.com/prikotov/task-orchestrator/compare/v0.9.0...v0.9.1)

### Changed

- Навык `epic-via-subagents`, Шаг 4 (таймаут): оркестратор не коммитит чужую незавершённую работу сабагента — незакоммиченный diff остаётся точкой продолжения для перезапуска.
- Навыки `epic-via-subagents` и `task-via-subagents`: при перезапуске после таймаута soft-таймаут увеличивается относительно предыдущего запуска, а не повторяется.
- Навык `epic-via-subagents`, Шаг 8: финализация эпика без дублирования правил подтверждения слияния проекта-потребителя.

## [0.9.0] - 2026-09-21

[Сравнение v0.8.2...v0.9.0](https://github.com/prikotov/task-orchestrator/compare/v0.8.2...v0.9.0)

### Added

- В Composer-пакет добавлены навыки `task-definition`, `epic-definition`, `epic-decomposition` и общий протокол; SDLC и RACI дополнены в Composer-пакете и PHAR, а ретроспективы и контроль согласованного объёма уточнены (#400, #401).

## [0.8.2] - 2026-09-17

### Fixed

- `run-subagent/SKILL.md`: все 10 блоков команд запуска переведены на плейсхолдер-форму `<skill-dir>/scripts/watch-subagent.sh` (защита от слепого копирования относительной команды — тот же класс `exit 127`, что закрыт для `become-role` в 0.8.1); упоминания в тексте остаются относительными (#398).

## [0.8.1] - 2026-09-17

### Fixed

- Слепое копирование команды запуска скилла из `SKILL.md` (источник `exit 127` в host-проектах) устранено плейсхолдер-формой: команды запуска скриптов записываются как `<skill-dir>/scripts/foo.sh` с подстановкой каталога `SKILL.md` из `<location>` раннера — дословное копирование невозможно. Конвенция `SKILL-CREATION.md` обновлена (якорь-комментарий упразднён как недостаточная защита — по фактуре самоотчёта исполнителя); `become-role/SKILL.md` и README переведены на новую форму (#396).

## [0.8.0] - 2026-09-17

### Fixed

- `become-role.sh` больше не падает молча при пути к файлу роли, переданном от произвольного cwd: относительные пути резолвятся по базисам (cwd CLI-процесса, логический PWD вызывающего с семантикой `cd -L` без физического раскрытия симлинков, корень host-проекта); несуществующий путь даёт явную диагностику «Файл роли не найден» с перечнем базисов и подсказкой вместо бессмысленной ошибки CLI (#393).

### Changed

- Резолвинг аргумента «имя роли | путь к файлу роли» перенесён из bash-скрипта в модуль `AgentRole` (PHP): CLI `agent:role-skills` принимает `<role|file>` и новую опцию `--logical-pwd` (логический PWD вызывающего); `become-role.sh` сокращён до bootstrap-обёртки. Логика резолвинга покрыта unit-тестами, включая лексическое сворачивание `..` на базисе-симлинке (#393).
- `SKILL.md` скилла `become-role` приведён к стандарту Agent Skills (agentskills.io, using-scripts): форма команды только относительная (`scripts/…`) с якорь-комментарием, аргумент — имя роли; правила резолва путей не дублируются текстом — это контракт раннера (#393).

## [0.7.0] - 2026-09-16

### Added

- Расширенные E2E-гарантии PHAR-дистрибутива вынесены из shell-smoke в PHPUnit E2E-тест `apps/console/tests/E2E/Phar/PharDistributionTest.php` (локальная пред-PR цель `make phar-e2e`): сборка настоящего PHAR через Box один раз на класс, полная матрица `agent:init` (установка, идемпотентность, конфликт без `--force`, замена через `--force`), запуск установленного `become-role.sh` через runtime-привязку и регрессия перемещения PHAR A → B на дефолтном кеше без ручной чистки. `bin/phar-smoke` сокращён до короткой production-safe smoke-проверки (без PHPUnit и dev-зависимостей): сборка PHAR, точный `--version` и регистрация команд модулей из checkout и чужого CWD.
- Полная поддержка `agent:init`/`become-role` в PHAR-дистрибутиве: `php task-orchestrator.phar agent:init` устанавливает управляемую копию skill в `.agents/skills/become-role` (вместо недопустимого симлинка на `phar://`) со служебной runtime-привязкой `.phar-binding` — физическим путём PHAR-архива. Повторный запуск идемпотентен, отличающаяся установка заменяется только с `--force`, установленный скрипт запускается публично через `bash`. PHAR должен оставаться по исходному физическому пути: после перемещения или удаления архива требуется `agent:init --force` из нового расположения. Общий статус PHAR как secondary/best-effort канала не меняется.

### Fixed

- `run-subagent` больше не возвращает ложный код `141` при вычислении сводки длинного журнала через shell pipeline (#390).
- Исправлен путь скрипта `validate-md-links` в Composer-команде проверки документации.

## [0.6.0] - 2026-09-10

### Changed

- **Несовместимое изменение конфигурации (breaking change):** локаль AI-ролей (выбор `role file`, язык заголовков каталога skills) управляется переменной окружения `TASK_ORCHESTRATOR_LOCALE`; `APP_LOCALE` больше не является контрактом task-orchestrator и не читается им. Безопасная миграция для Composer host: добавьте `TASK_ORCHESTRATOR_LOCALE=ru` в окружение host-проекта (`.env.local`); `APP_LOCALE` сохраните, если его использует само host-приложение, — удаляйте только при отсутствии других потребителей. Порядок поиска role file без локали, поведение локали Symfony-переводчика и кеша — в [`docs/releases/v0.6.0/release-plan.md`](docs/releases/v0.6.0/release-plan.md) (#380).
- Полное обновление зависимостей до устойчивых линий: runtime `symfony/*` выровнен на линию 8.1.x, dev-инструментарий — `prikotov/coding-standard` 0.33, `phpunit/phpunit` 13.3, `deptrac/deptrac` 4.7, PHPStan 2.2 (#381).
- Тестовые двойники (test doubles) PHPUnit модернизированы под PHPUnit 13: набор тестов проходит без notices и deprecations PHPUnit, в `phpunit.xml.dist` включены защитные fail-флаги (#382).

## [0.5.3] - 2026-09-03

### Changed

- Обновлена dev-зависимость `prikotov/coding-standard` до `^0.32.0` (новое правило `ReservedLayerSegment` для phpcs и deptrac: зарезервированные имена слоёв запрещены как вложенные сегменты namespace; обновлены эталонные deptrac-коллекторы) и транзитивно `phpstan/phpdoc-parser` до 2.3.5 (#378).

## [0.5.2] - 2026-08-27

### Changed

- В правила создания навыков добавлен обязательный раздел «Скрипты и пути»: форма команды в `SKILL.md` — только стандартная относительная, резолв пути — контракт раннера, скрипты самонастраивающиеся, тесты покрывают оба контекста запуска (#374).

### Added

- Исследование CLI-агента кодинга hax в `docs/research` (#373).

## [0.5.1] - 2026-08-23

### Fixed

- Потребители Composer-пакета снова загружают профиль роли; кэш Symfony CLI изолирован по версии пакета (#371).

## [0.5.0] - 2026-08-23

### Added

- Сохранение нативных сессий Pi и Codex в стандартных каталогах CLI для последующего сбора usage-метрик (#369).

### Changed

- Стандартные команды запуска агентов больше не отключают persistence сессий; обновлены профили ролей, тесты и документация (#369).

## [0.4.1] - 2026-08-22

### Changed

- Синхронизация потребителя с upstream-каноном «done до запроса апрува»: корневой `AGENTS.md` (порядок перевода задачи в `done`, мини-чеклист), скиллы `epic-via-subagents` (фикс перехода ревью → мерж) и `task-via-subagents`, запись реестра ретро о снятии апрува done-коммитом переведена в `resolved` (#367).

### Updated

- `prikotov/git-workflow` 0.3.1 → 0.3.2: раздел «Подготовка PR» — задача переводится в `done` до запроса апрува, после апрува в PR-ветку не пушится ничего (#367).
- `prikotov/todo-md` 0.0.11 → 0.0.12: модель `review`/`done` (done = «представлена к приёмке»), механика git-порядка вынесена из формата задач, front matter `package:` в распределяемых документах (#367).

## [0.4.0] - 2026-08-21

### Added

- Added Use Case command and query buses (`CommandBusComponentInterface` / `QueryBusComponentInterface`): handlers are wired automatically by a PHAR-safe compiler pass, and all 16 direct handler invocations in CLI commands and Integration services were migrated to bus dispatch (#364).

### Changed

- Updated `prikotov/coding-standard` to 0.30.0 with PHPStan rules now wired into the project (`coding-standard-verify` passes); expanded single `use` imports where the new sniffer disallows group use (#364).
- Updated `prikotov/todo-md` to 0.0.11 (#364).

## [0.3.1] - 2026-08-20

### Fixed

- Anchored the `become-role` script invocation in `SKILL.md` with an explicit run-directory comment (run from the skill root, the directory containing `SKILL.md`) so agents that copy the command literally stop failing with "No such file or directory" in host installations (#362).

## [0.3.0] - 2026-08-20

### Added

- Added locale-aware role resolution for `become-role`, including `APP_LOCALE` support (#318, #319, #320).

### Changed

- Standardized release history in `main`; future releases are prepared and tagged from this branch (#360).

### Fixed

- Hardened Pi/Codex runner lifecycle and timeouts; `run-subagent` now uses the consumer project's role profile in Composer installations (#352, #354, #357, #359).

## [0.2.3] - 2026-07-17

### Changed

- `become-role` skill catalog and `become-role/SKILL.md` now explain how to resolve in-skill relative paths (`scripts/`, `references/`) via `<location>` — prefix with the skill directory — so agents stop looking for skill scripts in the project root in host installations (#315).

## [0.2.2] - 2026-07-17

### Fixed

- Fix `become-role` skill script path for host (Composer) installations: use a path relative to the skill directory per the Agent Skills standard so the script resolves in any context; reference the standard as the source of truth in `SKILL-CREATION` (#313).

## [0.2.1] - 2026-07-16

### Fixed

- Report the exact package version from PHAR and Composer-installed binaries instead of the fallback `1.0.0.0`; v0.2.1 now reports `Task Orchestrator 0.2.1` (#310).

## [0.2.0] - 2026-07-15

### Added

- Add universal role skill discovery and the `become-role` workflow, including `agent:init` and `agent:role-skills` support for source and Composer installations (#289, #307).
- Add GitHub App identity support for AI agents through the `agent:token` command and cached installation tokens (#275).
- Add liveness-adaptive execution for Pi and Codex runners: active processes can continue working, while idle processes are stopped without waiting for the hard timeout (#297, #298, #308).

### Changed

- Require PHP >= 8.4.1 with `ext-openssl` and `ext-zlib`; production installation and PHAR release checks now verify the exact runtime contract (#306).
- Make module registration explicit and PHAR-safe across the package root, components, modules, and console application (#282).
- Stream Pi and Codex JSONL output instead of buffering complete process output, reducing memory use on long agent runs (#285).
- Strengthen release gates with Composer-host, PHAR, and Linux process-liveness smoke tests (#306, #307, #308).

### Fixed

- Preserve static-chain system prompts across the primary and retry execution paths, including resolution of `@system-prompt` and `@append-system-prompt` file markers (#299, #300, #304).
- Recognize Pi model errors instead of reporting them as empty output, and route Pi HTTPS traffic through the configured proxy bridge (#286, #290).
- Make runner liveness probing platform-safe without depending on `ps`, `pgrep`, or procps; unavailable probes now fall back to the hard timeout (#308).
- Keep active subagents alive while enforcing wall-clock and idle timeouts, and eliminate pipe backpressure in the watcher read loop (#273, #292, #295).
- Enable transient retries for dynamic-chain steps (#293).

### Known limitations

- The PHAR distribution does not install the `become-role` skill through `agent:init`; use the Composer distribution for that workflow until full PHAR support is implemented (#307).

## [0.1.24] - 2026-06-16

### Fixed

- Stop `--timeout`/`--max-time` CLI defaults from silently overriding `chain.timeout`/`chain.max_time`: the options no longer carry a default in `addOption()`, so an unset option resolves to `null` and the execution strategy applies precedence `explicit CLI → chain.* → hard default` (#267).
- Stop token burn on runaway subagents: `watch-subagent.sh` `soft-timeout` now kills the run by default instead of only warning; `run-subagent` skill gains per-run logging and post-mortem event archives (#266).
- Restore fail-fast guard for `fix_iterations` in the deprecated `ChainDefinitionVo` and sync the validator with the specification (#262, #263).

### Changed

- Eliminate PHPMD baseline suppressions (12 → 0) through specification + factory + mapper + owned-component redesign of `ChainDefinition` and `DynamicLoopExecution` (#261).
- Move domain `ChainDefinition` contracts out of the Integration path (#249).

## [0.1.23] - 2026-06-06

### Changed

- Move ChainExecution and DynamicLoop ChainDefinition provider contracts from `Domain/Service/Integration` to `Domain/Service/ChainDefinition`, keeping Integration-layer implementations and DI aliases explicit.

## [0.1.22] - 2026-06-05

### Fixed

- Add end-to-end Phar smoke coverage before tagging releases: `make phar-smoke` and `bin/phar-smoke` validate the built `task-orchestrator.phar`, and CI runs `test` plus `phar-smoke` for `main` and `release/**` branches.
- Harden `Release Phar` workflow to use `make phar-smoke`, fail on smoke errors, and publish release assets with `permissions: contents: write`.
- Fix Symfony service discovery for Phar builds by resolving services from `%task_orchestrator.package_dir%` and excluding `src/**/Resources/` from service discovery.

## [0.1.21] - 2026-06-05

### Fixed

- Fix `Release Phar` workflow to build Phar with `box.json.dist` (`box compile --config=box.json.dist`), so release assets include bundled configuration files such as `config/services.yaml`, `config/console_services.yaml`, and `config/chains.yaml`.

## [0.1.20] - 2026-06-05

### Fixed

- Fix `Release Phar` workflow path mismatch: use generated `bin/task-orchestrator.phar` for smoke test and GitHub Release asset upload.

## [0.1.19] - 2026-06-04

### Changed

- Update `prikotov/git-workflow` from `v0.1.0` to `v0.2.0` and raise Composer constraint from `^0.1.0` to `^0.2.0`.
- Keep other direct `prikotov/*` dependencies up to date.

## [0.1.18] - 2026-06-04

### Added

- Add `validate:connectivity` CLI command to check startup of roles configured in `chains.yaml`.
- Strengthen AI agent role-file validation and support role runner profiles for subagent delegation.

### Fixed

- Stabilize static chain metrics integration test.

### Security

- Update `prikotov/*` tooling dependencies and Symfony security patches; `composer audit` reports no advisories.

## [0.1.17] - 2026-05-25

### Changed

- AGENTS.md: added documentation consistency rule to mini-checklist

## [0.1.16] - 2026-05-25

### Fixed

- Add missing `agent:orchestrate` command name in brainstorm SKILL.md, cli.md, troubleshooting.md examples

## [0.1.15] - 2026-05-25

### Changed

- Rename CLI commands: `app:agent:*` → `agent:*` (drop redundant `app:` prefix)
- Use `php vendor/bin/task-orchestrator` in all documentation examples
- Fix binary name in README code examples (`TasK-orchestrator` → `task-orchestrator`)

## [0.1.14] - 2026-05-25

### Added

- Rename CLI commands: `app:agent:*` → `agent:*` (drop redundant `app:` prefix)

## [0.1.13] - 2026-05-25

### Fixed

- Fix console services path resolution in vendor context: use `task_orchestrator.package_dir` instead of `kernel.project_dir` for locating console commands and event subscribers

## [0.1.12] - 2026-05-23

### Changed

- Sync AGENTS.md working-with-code rules from TasK: conventions check, `make check` gate, simplified merge workflow

## [0.1.11] - 2026-05-23

### Changed

- Unified CLI command in docs: `bin/console app:agent:orchestrate` → `vendor/bin/task-orchestrator`

## [0.1.10] - 2026-05-23

### Changed

- Bump `prikotov/coding-standard` ^0.19.0 (was ^0.18.0)

## [0.1.9] - 2026-05-23

### Changed

- Bump `prikotov/coding-standard` ^0.18.0 (was ^0.17.1)
- Move Domain DTOs from `Domain/Dto/` to `Domain/Service/Audit/` (new PHPCS convention)

### Fixed

- Fix flaky test `staticChainAggregatedMetricsAreAccumulated` — `assertGreaterThan` → `assertGreaterThanOrEqual`

## [0.1.8] - 2026-05-23

### Changed

- Bump `prikotov/coding-standard` ^0.17.1 (was ^0.17.0)

## [0.1.7] - 2026-05-22

### Changed

- Bump `prikotov/coding-standard` ^0.17.0 (was ^0.16.0)

## [0.1.6] - 2026-05-22

### Changed

- Rename `InMemoryMetricsCollector` → `InMemoryMetricsCollectorService`, move to `Infrastructure/Service/Metrics/` (PHPCS convention)
- Require `prikotov/coding-standard` ^0.16.0 (was ^0.14.0)

## [0.1.5] - 2026-05-22

### Changed

- Move `prikotov/coding-standard` from `require` to `require-dev`

## [0.1.4] - 2026-05-22

### Added

- PHPStan 2.1 static analysis at level 8

### Changed

- Require `prikotov/coding-standard` ^0.14.0 (was ^0.13.0)

## [0.1.3] - 2026-05-19

## [0.1.2] - 2026-05-12

## [0.1.1] - 2026-04-28

## [0.1.0] - 2026-04-16

### Added

- Initial extraction from TasK monorepo as standalone library
- **Domain layer**: entities (`DynamicLoopExecution`, `StaticChainExecution`), 25 value objects, enums, domain services and interfaces
- **Application layer**: command/query handlers (`OrchestrateChain`, `RunAgent`, `GenerateReport`, `GetRunners`), events, mappers
- **Infrastructure layer**: `PiAgentRunner` with JSONL streaming, `YamlChainLoader`, `JsonlAuditLogger`, `QualityGateRunner`, `RolePromptBuilder`
- **Symfony Bundle** (`TaskOrchestratorBundle`) for auto-configuration in Symfony projects
- **Retry** decorator for agent runners with configurable policy (exponential backoff)
- **Circuit breaker** decorator for agent runners with state tracking (closed → open → half-open)
- **Dynamic loop orchestration** with facilitator-driven multi-agent rounds and budget control
- **Static chain orchestration** with fixed step sequences, fix iteration groups, and cross-model quality gates
- **Fallback runners** — configurable alternative commands when primary runner fails
- **Audit trail** — JSONL-based logging of chain execution steps and results
- **Budget control** — per-chain and per-step cost limits
- Own marker interfaces (`CommandInterface`, `QueryInterface`) — self-contained, no external framework dependencies
