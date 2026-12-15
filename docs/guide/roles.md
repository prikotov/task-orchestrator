# Роли

Роли конфигурируются в секции `roles` YAML-конфигурации (параметр `%task_orchestrator.chains_yaml%`).
Каждая роль ссылается на `.md` файл и определяет CLI-команду для запуска.

## Контракт командных профилей (слоты)

Профиль роли — **полная CLI-команда** (argv-массив) с необязательными именованными слотами.
Потребители — PHP-оркестратор (`PiAgentRunnerService`, `CodexAgentRunnerService`,
connectivity-резолвер `ProductionLikeConnectivityCommandResolverService`) и
`watch-subagent.sh` (навык run-subagent) — исполняют команду профиля дословно, подставляя
значения слотов. Имена слотов и правила распознавания/подстановки (substring-скан,
место скана, fail-fast на повтор и на слот без значения, TOML-экранирование значения
append-слота, точная операция fallback-команды) живут в одном доменном компоненте —
`CommandProfileVo` + `CommandProfileSlotEnum` (`src/Module/AgentRunner/Domain/`; раннеры
pi/codex используют его напрямую как свой Domain, внешние потребители получают
слот-резолв через Application API модуля AgentRunner — `ResolveSlotsQuery`; docs ниже
описывают контракт с точки зрения потребителя). Слоты `@system-prompt` и
`@user-prompt` резолвятся всеми потребителями
контракта; argv совпадает по всем элементам, кроме элемента с финальным пользовательским
промптом — его состав остаётся ответственностью потребителя (для pi- и codex-профилей
это закреплено интеграционным тестом `ProfileContractEquivalenceTest`); слот
`@append-system-prompt` в PHP codex-раннере имеет runner-специфичное значение — CLI codex
принимает ролевые инструкции только текстом (см. таблицу ниже и раздел «Примеры профилей
для разных CLI"). Добавление нового runner-CLI
в навык run-subagent не требует правок — только нового профиля; PHP-оркестратору
дополнительно нужен зарегистрированный раннер: неизвестный исполняемый в команде
вызывает `RunnerNotFoundException`.

| Слот | Подставляемое значение | Источник в PHP | Источник в watch-subagent.sh |
|---|---|---|---|
| `@system-prompt` | путь к файлу базового системного промпта | `systemPrompt` запроса (если существующий файл) | `roles.<role>.system_prompt_file` или пакетный `subagent_system.txt` |
| `@append-system-prompt` | путь к файлу ролевого промпта. Runner-специфичное значение: PHP codex-раннер подставляет СОДЕРЖИМОЕ файла, TOML-экранированное (`developer_instructions` codex принимает только текст; connectivity-резолвер воспроизводит обе ветки по `usesCodexSemantics`) | `runnerArgs --append-system-prompt` (`prompt_file` роли) | файл роли из `--role-file` (абсолютный путь) |
| `@user-prompt` | финальный пользовательский промпт | previous context + `[Задача]: task` | промпт, переданный навыку |

Слот `@user-prompt` поддержан всеми потребителями: PHP-раннерами pi и codex
(`PiAgentRunnerService`, `CodexAgentRunnerService` — подсчёт вхождений (substring) и
fail-fast на повтор едины; состав финального промпта — ответственность потребителя)
и навыком run-subagent для любого профиля. Литерал слота в CLI не уходит
(strict-потребители; исключение codex — см. правило fail-fast ниже).

Правила контракта:

- Слот распознаётся в целом элементе argv; допускается подстановка внутри элемента
  (встроенные значения — например, TOML codex: `model_instructions_file=@system-prompt`).
  В одном элементе подставляются ВСЕ вхождения слотов; элемент может нести несколько
  разных слотов — семантика всех потребителей одинаковая.
- Слот без резолвнутого значения — fail-fast до запуска:
  PHP-оркестратор бросает `InvalidArgumentException` (например, слот `@system-prompt`
  при отсутствии существующего `system_prompt_file` роли; слот `@append-system-prompt`
  при отсутствии `prompt_file`). Для strict-потребителей литерал слота никогда не
  уходит в CLI. Исключение — codex-раннер: он работает в soft-режиме
  (`SlotResolvePolicyEnum::softPreservingLiterals`) и слот без резолвнутого значения
  оставляет литералом — осознанное отступление, утверждено владельцем (§9.2 задачи
  TASK-techdebt-slot-contract-component). В
  `watch-subagent.sh` значения слотов есть всегда (файл роли и базовый промпт
  обязательны).
- Слот `@user-prompt` опционален: без него промпт доставляется по умолчанию —
  PHP добавляет его последним позиционным аргументом, навык передаёт через stdin
  (обратная совместимость). Со слотом промпт подставляется в позицию слота;
  навык не дублирует его в stdin. Повтор слота — fail-fast до запуска.
- Именованные слоты приоритетнее резолва `@файл → содержимое`: файл с именем
  `user-prompt` в рабочей директории не перехватит слот.
- Значение подставляется как один элемент argv без пересканирования; экранирование
  shell не требуется (команда — argv-массив, не строка shell).
- Скан слотов — по авторскому профилю роли; подстановки не пересканируются: вхождения
  слотов ищутся в авторских элементах профиля до любых подстановок, поэтому литерал
  слота в подставленном значении (содержимое файла роли, путь, сам промпт) не считается
  вхождением и не заменяется. Правило едино для всех потребителей — PHP-раннеры pi и
  codex, connectivity-резолвер, `watch-subagent.sh` (в навыке значения слотов
  резолвятся из параметров навыка и файлов роли, до любых подстановок). Дом
  контракта — `CommandProfileVo` (`src/Module/AgentRunner/Domain/ValueObject/`):
  имена слотов (`CommandProfileSlotEnum`), substring-скан и подстановка всех
  вхождений, fail-fast на повтор слота `@user-prompt` (по вхождениям) и на слот
  без резолвнутого значения (strict-политика; codex-раннер — soft-политика,
  осознанное отступление — §9.2 задачи TASK-techdebt-slot-contract-component),
  TOML-экранирование значения append-слота (`AppendPromptSlotValueVo`), точная
  операция fallback-команды.
  Подсчёт вхождений (substring) и fail-fast на повтор слота `@user-prompt` едины
  для всех потребителей.
- Профиль таргетирует один runner: runner-специфика (например, `-c model_instructions_file=...`
  codex) остаётся внутри профиля.
- Профиль без слота не получает соответствующую подстановку вовсе: если профиль
  не содержит `@system-prompt`, потребители ведут себя по-разному —
  PHP-оркестратор при заданном `system_prompt_file` роли сам добавляет пару
  `--system-prompt <путь>` (если в команде ещё нет ни слота `@system-prompt` в любой
  форме встраивания, ни флага — подавление пары симметрично append-паре); скилл
  run-subagent базовый промпт не передаёт. Профиль обязан быть самодостаточным.
- `watch-subagent.sh` исполняет профиль дословно; профиль — единственный источник
  истины: роль без командного профиля завершается ошибкой запуска (задайте
  command_profile/commands_by_complexity в config/chains.yaml). Значения runner/provider/model/
  reasoning извлекаются из командного профиля роли; нераспознанный аргумент вида
  `--xxx` — ошибка запуска.
- Паритет в PHP: пустой командный профиль роли —
  fail-fast `InvalidArgumentException` у всех PHP-потребителей (`PiAgentRunnerService`,
  `CodexAgentRunnerService`, оба `PromptFormatterService::buildAgentInvocation()`) —
  runner-default (`pi --mode json -p`, codex-шаблон) не подставляется.
- Раннер, отличный от pi/codex, запускается с generic-семантикой: у скрипта нет
  событийного контракта для неизвестного CLI, успех определяется по exit-коду процесса,
  форматы вывода `text/tools/files` недоступны (только `raw`).

Валидатор профилей: pi-команда без машиночитаемых флагов `--mode json -p` вызывает
предупреждение (не ошибку) в оркестраторе (logger) и в `watch-subagent.sh` (stderr):
такой запуск даёт пустой поток без JSONL-событий (пустой ответ, 0 токенов). Пара
`--mode json` распознаётся в обеих формах — раздельные элементы и встроенная
`--mode=json` (equals-форма валидна).

## Конфигурация роли

```yaml
roles:
  system_analyst:
    prompt_file: docs/agents/roles/team/system_analyst.ru.md
    system_prompt_file: config/prompts/subagent/base_system.md
    command:
      - pi
      - --mode
      - json
      - -p
      - --model
      - glm-4.7
      - --system-prompt
      - "@system-prompt"        # собственный упрощённый промпт
      - --append-system-prompt
      - "@append-system-prompt" # опционально, не у всех ролей
      - --tools
      - "read,grep,find,ls"
    fallback:                       # опционально
      command:
        - codex
        - --model
        - gpt-4o
        - --full-auto
        - --system-prompt
        - "@system-prompt"
    # Или цепочка резервных профилей (вместо command — задавать оба поля нельзя):
    # fallback:
    #   profiles:
    #     - mimo_pro_high
    #     - kimi_high
```

**Поля конфигурации роли:**

| Поле | Обязательное | Описание |
|---|---|---|
| `prompt_file` | да | Путь к .md файлу роли. При наличии `system_prompt_file` передаётся через `--append-system-prompt` |
| `system_prompt_file` | нет | Собственный упрощённый системный промпт вместо штатного. Схемы инструментов и навыки Pi сохраняются, текстовые разделы штатного промпта не добавляются. Применяется PHP-оркестратором (`agent:orchestrate`, `agent:run`) и `watch-subagent.sh`; путь относительный от корня проекта, отсутствующий файл — ошибка запуска |
| `command` | нет | Полная CLI-команда с необязательными слотами (см. «Контракт командных профилей»); считается базовой командой уровня `C3` |
| `command_profile` | нет | Имя профиля из верхнеуровневой `command_profiles`; альтернатива явной `command` |
| `commands_by_complexity` | нет | Отклонения от базовой команды: уровень → имя профиля или inline-команда. Применяются всеми потребителями командного профиля: `watch-subagent.sh` (навык run-subagent), `agent:orchestrate` и `agent:run` |
| `fallback` | нет | Резервная конфигурация при недоступности основного runner: `command` — legacy singleton-резерв (одна команда) или `profiles` — упорядоченная цепочка резервных профилей. Задавать оба поля одновременно нельзя (ошибка конфигурации) |

### Цепочка резервных профилей (fallback.profiles)

Поле `roles.<role>.fallback.profiles` задаёт упорядоченный список резервных
профилей уровня роли: имена из верхнеуровневой `command_profiles` (синтаксис
значений тот же, что у `commands_by_complexity`). Цепочка запуска:

1. primary — команда, выбранная правилом сложности задачи (`command_profile` /
   `command` / `commands_by_complexity`);
2. затем `fallback.profiles[0]`, `profiles[1]` и т.д.

Список фиксирован для роли и не зависит от тира: при смене сложности меняется
только primary, порядок резервов одинаков. Legacy `fallback.command` трактуется
как singleton-резерв (цепочка из одного элемента). В `watch-subagent.sh`
временные отказы провайдера получают до двух повторов той же команды, а
`insufficient_quota` вызывает переход к следующему профилю. Исчерпание повторов
не запускает резерв; исчерпание цепочки по квоте завершается
`fallback_exhausted`. Подробная матрица — в
[`run-subagent/README.md`](../agents/skills/run-subagent/README.md).

Fail-fast-правила (проверяются до запуска агента, нарушение — ошибка
конфигурации, агент не запускается). Неизвестное имя профиля, пустой список,
не-строковый элемент, дубликат имени и одновременное задание
`fallback.command` + `fallback.profiles` проверяются дважды: при загрузке
конфигурации (PHP, `YamlRoleConfigMapper`) и при резолве роли в
`watch-subagent.sh`. Совпадение резерва с выбранной primary или другим
резервом проверяется только при резолве роли в `watch-subagent.sh`: primary
зависит от тира сложности, поэтому PHP-загрузка конфигурации это правило не
проверяет.

**Транспорт цепочки (внутренний контракт `watch-subagent.sh`).** Резолв роли
(`load_role_profile()`) печатает прежние восемь строк; без резерва строка 7 —
`base64(NUL-разделённая команда)`, байт-в-байт как раньше. При настроенном
резерве строка 7 содержит `base64("TO_PROFILE_CHAIN_V1:" + JSON-конверт)` —
упорядоченный массив элементов `{name, runner, provider, model, reasoning,
command_b64}`, где элемент 0 — primary, `command_b64` — команда в прежнем
NUL-формате. Скрипт распознаёт префикс конверта, выбирает элемент по индексу
(`select_profile_command`; на старте — элемент 0) и не запускается при
повреждённом JSON, неизвестной версии конверта или пустой команде элемента.
PHP-потребители (`FallbackConfigVo`) пока читают первую резервную команду через
`getCommand()`; полный обход списка — отдельная задача.

## Выбор команды по сложности задачи

Сложность задачи определяет, какая команда роли будет запущена. Её можно задать явно или прочитать из файла задачи. Потребители командного профиля — три:

- `watch-subagent.sh` (навык run-subagent) принимает `--task-id TASK-*` и читает `complexity` из соответствующего файла в `todo/`; явный `--complexity C0–C5` имеет приоритет. Один из параметров обязателен: если не передан ни один, запуск завершается ошибкой до старта раннера.
- PHP-оркестратор `agent:orchestrate` принимает те же `--task-id` и `--complexity`: сложность вычисляется на CLI-границе (явная опция > поле `complexity` файла задачи > ошибка) и применяется при маппинге цепочки, до запуска любого агента. Запуск без источника уровня (включая `--dry-run`) — ошибка валидации: код `5` (`invalidConfig`) и текст `Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.`
- CLI-команда `agent:run` принимает те же `--complexity` и `--task-id` с тем же приоритетом (явная опция > поле `complexity` файла задачи > ошибка); сложность выбирает команду роли из отклонений до запуска агента. Запуск без источника уровня — ошибка с кодом `1` и тем же текстом.

У всех троих отсутствующий или неоднозначный файл задачи и недопустимое значение поля вызывают ошибку. Файл без поля `complexity` (или с пустым полем): у `agent:orchestrate` и `agent:run` — ошибка `Missing complexity in task "<TASK-ID>": expected "complexity: C0-C5" or explicit --complexity.`; у `watch-subagent.sh` — умолчание `C3`: запуск продолжается, в `run.log` источник уровня отмечается `source=default` (решение владельца 2026-12-06: автономная работа сабагентов без остановки на уточнение уровня, TASK-fix-watch-subagent-task-file-complexity-required). Исключения из требования уровня: `--validate-config` (уровень не используется) и `--resume` (уровень — из `session.json`; `--task-id` при resume игнорируется, явный `--complexity` — переопределение). Каноничная форма уровня — строгий верхний регистр `C0–C5` во всех источниках, как у явной опции: `--complexity c2` — ошибка `Invalid complexity "c2": expected C0-C5.`, поле `complexity: c2` в файле — ошибка `Invalid complexity "c2" in task "<TASK-ID>".` (молчаливого исправления регистра нет). Поле читается только из YAML front matter файла задачи — блока от первой строки `---` до следующей строки `---` (BOM в начале файла игнорируется); строка `complexity: …` в теле документа (цитата чужой шапки, пример) уровень задачи не задаёт — у PHP-команд это случай «Missing complexity», у обёртки — умолчание `C3`.

```yaml
command_profiles:
  glm_flash_high:
    command:
      - pi
      - --mode
      - json
      - -p
      - --provider
      - zai
      - --model
      - glm-5.3-flash
      - --thinking
      - high
      - --system-prompt
      - "@system-prompt"
      - --append-system-prompt
      - "@append-system-prompt"
  glm_flash_max:
    command:
      - pi
      - --mode
      - json
      - -p
      - --provider
      - zai
      - --model
      - glm-5.3-flash
      - --thinking
      - max
      - --system-prompt
      - "@system-prompt"
      - --append-system-prompt
      - "@append-system-prompt"
  kimi_high:
    command:
      - pi
      - --mode
      - json
      - -p
      - --provider
      - kimi-coding
      - --model
      - k3.1-pro
      - --thinking
      - high
      - --system-prompt
      - "@system-prompt"
      - --append-system-prompt
      - "@append-system-prompt"

roles:
  backend_developer_levsha:
    prompt_file: docs/agents/roles/team/backend_developer_levsha.ru.md
    command_profile: glm_flash_max
    commands_by_complexity:
      C0: glm_flash_high
      C5: kimi_high
```

Слоты `@system-prompt`/`@append-system-prompt` резолвятся всеми потребителями в пути к
файлам промптов (читать файлы раннеры умеют сами; runner-специфичное значение — PHP
codex-раннер для `@append-system-prompt`, см. раздел «Примеры профилей для разных CLI»). Слот
`@user-prompt` подставляет финальный промпт задачи на своей позиции — удобен для CLI без
потоковой передачи stdin; поддержан PHP-раннерами pi и codex.

Базовая `command` или `command_profile` неявно регистрируется как уровень `C3`. **Лестница выбора команды — документированный дизайн маппинга** (изменяется отдельной задачей, а не по ходу использования; редизайн не предполагается): выбирается точный уровень, иначе ближайший настроенный уровень не ниже запрошенного (включая неявную базу `C3`), иначе ближайший настроенный уровень ниже. На примере конфигурации ниже (`C0: glm_flash_high`, `C5: kimi_high`, базовый `glm_flash_max`): `C0` даёт профиль из `C0`, `C1–C3` — базовый `glm_flash_max`, `C4–C5` — `kimi_high`; запрос `C4` у `backend_developer_levsha` даёт команду уровня `C5`. Крайние `C0` и `C5` удобно использовать для нижнего и верхнего профилей; промежуточные уровни также поддерживаются. Без отклонений базовая команда используется для всех уровней. Явные (inline) команды в `commands_by_complexity` также поддерживаются для обратной совместимости.

Честно про влияние уровня: отклонения `commands_by_complexity` заданы у 3 ролей из 10 (`backend_developer_levsha`, `backend_developer_tony`, `code_reviewer_backend_puaro` — состав виден в `config/chains.yaml`, ключи `commands_by_complexity`); у остальных ролей уровень не меняет запускаемую команду.

Отклонения `commands_by_complexity` применяют все три потребителя: `watch-subagent.sh` (навык run-subagent), PHP-оркестратор `agent:orchestrate` и `agent:run` — правило выбора у них единое. В PHP отклонения резолвятся в `RoleConfigVo::resolveCommandByComplexity()` на ACL-границе мапперов ChainExecution/DynamicLoop: в Execution/DynamicLoop VO уходит уже выбранная целая команда. При загрузке YAML лоадер валидирует поле fail-fast: уровни строго `C0`–`C5`, значения — существующие профили из `command_profiles` либо непустые inline-команды; в `RoleConfigVo` сохраняются только полные команды.

## Примеры профилей для разных CLI

Каждый профиль таргетирует один runner: runner-специфика живёт внутри профиля. Слоты
`@system-prompt`/`@append-system-prompt`/`@user-prompt` подставляются всеми
потребителями контракта (PHP-оркестратор `agent:orchestrate`/`agent:run` и навык run-subagent).

**pi** (машиночитаемый поток JSONL обязателен — `--mode json -p`):

```yaml
command_profiles:
  glm_flash_max:
    command:
      - pi
      - --mode
      - json
      - -p
      - --provider
      - zai
      - --model
      - glm-5.3-flash
      - --thinking
      - max
      - --system-prompt
      - "@system-prompt"
      - --append-system-prompt
      - "@append-system-prompt"
```

**codex** (TOML-конфигурация через `-c`; значения TOML — в кавычках):

```yaml
command_profiles:
  codex_high:
    command:
      - codex
      - exec
      - --json
      - --dangerously-bypass-approvals-and-sandbox
      - --skip-git-repo-check
      - --model
      - gpt-5.1-codex
      - -c
      - 'model_reasoning_effort="high"'
      - -c
      - model_instructions_file=@system-prompt
      - "@user-prompt"                # финальный промпт на позиции слота — без позиционного аргумента
```

Значение слота `@append-system-prompt` в codex-профилях — runner-специфичное (контракт,
см. таблицу выше): значение определяется CLI-контрактом потребителя:

- PHP-оркестратор (`CodexAgentRunnerService`) подставляет СОДЕРЖИМОЕ файла роли,
  TOML-экранированное: `developer_instructions` codex принимает только текст — встроенная
  форма `developer_instructions=@append-system-prompt` работает, а
  `model_instructions_file=@append-system-prompt` — нет (содержимое уйдёт как имя файла);
- навык run-subagent подставляет ПУТЬ к файлу роли — в навыке работает
  `model_instructions_file=@append-system-prompt`, а `developer_instructions=@append-system-prompt`
  получит путь вместо текста;
- connectivity-резолвер (`validate:connectivity`) воспроизводит обе ветки: для
  codex-команд подставляет TOML-экранированный тестовый текст, для остальных — путь к
  временному тест-файлу (переключение по `usesCodexSemantics`).

Из-за runner-специфичного значения перенос codex-профиля со слотом `@append-system-prompt`
между PHP и навыком не даёт одинакового argv. Рекомендация: инструкцию роли доставляйте
через `model_instructions_file=@system-prompt` (путь, семантика одинаковая у всех
потребителей), в сам профиль или в промпт задачи — не во встроенное значение
`developer_instructions`.

**Другой CLI** (пример: вымышленный `worker`; добавление нового runner — только новый
профиль, без правок потребителей):

```yaml
command_profiles:
  worker_high:
    command:
      - worker
      - run
      - --model
      - worker-pro
      - --no-confirm
      - --system-instructions
      - "@system-prompt"
      - --task
      - "@user-prompt"
```

Слот `@user-prompt` здесь подставляет промпт задачи на своей позиции — навык не будет
передавать его через stdin (для CLI, не читающих stdin, это рабочий способ доставки
промпта). Раннеры, отличные от pi/codex, в навыке run-subagent работают с
generic-семантикой (успех по exit-коду, формат вывода только `raw`).

## Маппинг имени → файл

- `system_analyst` → `system_analyst.ru.md`
- `backend_developer` → `backend_developer_levsha.ru.md`
- и т.д.

Путь к директории с ролями — параметр `%task_orchestrator.roles_dir%`.
