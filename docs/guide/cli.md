# CLI-команды

> Консольные команды для управления оркестрацией AI-агентов.

## Установка

```bash
composer install
php vendor/bin/task-orchestrator list
```

## Команды

### `agent:orchestrate`

Основная команда оркестрации — запускает цепочку агентов (Static или Dynamic).

```bash
php vendor/bin/task-orchestrator agent:orchestrate <task> [options]
```

| Опция | Сокращение | Описание | По умолчанию |
|---|---|---|---|
| `--chain` | `-c` | Имя цепочки | `implement` |
| `--runner` | `-r` | Движок запуска агента | `pi` |
| `--model` | `-m` | Модель LLM | — |
| `--working-dir` | `-d` | Рабочая директория проекта | — |
| `--dry-run` | — | Показать план цепочки без запуска | — |
| `--timeout` | `-t` | Таймаут на один шаг (секунды). При явном указании переопределяет `chain.timeout` | из `chain.timeout`, иначе `600` (static/dynamic) |
| `--topic` | — | Тема для dynamic-цепочки (по умолчанию = task) | — |
| `--max-rounds` | — | Макс. раундов (dynamic) | — |
| `--max-time` | — | Макс. время сессии в секундах (dynamic). При явном указании переопределяет `chain.max_time` | из `chain.max_time`, иначе `3600` |
| `--facilitator` | — | Роль фасилитатора (dynamic) | — |
| `--participants` | — | Участники через запятую (dynamic) | — |
| `--resume` | — | Путь к директории сессии для resume | — |
| `--audit-log` | — | Путь к JSONL audit-логу | — |
| `--no-audit-log` | — | Отключить audit-логирование | — |
| `--report-format` | — | Формат отчёта: `text`, `json`, `none` | `text` |
| `--report-file` | — | Путь к файлу для записи отчёта | — |
| `--no-context-files` | — | Не загружать AGENTS.md/CLAUDE.md | — |
| `--validate-config` | — | Проверить конфигурацию без запуска | — |
| `--config` | — | Путь к файлу `chains.yaml` (переопределяет путь по умолчанию) | — |
| `--task-id` | — | Идентификатор задачи `TASK-*`: сложность читается из поля `complexity` YAML front matter файла `todo/<id>.todo.md` (ищется ровно один в `todo/`, `todo/done/`, `todo/backlog/`, `todo/cancelled/`); форма `C0–C5`; при `--resume` игнорируется | — |
| `--complexity` | — | Явная сложность задачи `C0–C5` (приоритет над `--task-id` и уровнем `session.json` при `--resume`). Выбирает команду роли из отклонений `commands_by_complexity` | — (обязателен `--complexity` или `--task-id`)

**Уровень сложности обязателен.** Запуск без `--complexity` и без `--task-id` (включая `--dry-run`) — ошибка валидации `Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.` с кодом `5` (`invalidConfig`); план и запуск не выполняются. Файл задачи без поля `complexity` (или с пустым полем) — ошибка `Missing complexity in task "<TASK-ID>": expected "complexity: C0-C5" or explicit --complexity.` (тот же код `5`). Исключения: `--validate-config` (уровень не используется) и `--resume` (уровень — из `session.json`, `--task-id` игнорируется, явный `--complexity` — переопределение). Валидация уровня срабатывает раньше поиска цепочки: без уровня `--chain=<несуществующая>` даёт код `5` «Complexity is required…», с уровнем — код `3` (`chainNotFound`). Вывод `--dry-run` содержит строку выбранного уровня `Complexity: C<n>`. Каноничная форма уровня — строгий верхний регистр `C0–C5` в обоих источниках, как и у опции: `--complexity c2` — ошибка `Invalid complexity "c2": expected C0-C5.`, поле `complexity: c2` в файле — ошибка `Invalid complexity "c2" in task "<TASK-ID>".` (молчаливого исправления регистра нет). Поле читается только из YAML front matter — блока от первой строки `---` до следующей строки `---` (BOM в начале файла игнорируется): строка `complexity: …` в теле документа (цитата чужой шапки, пример) уровень задачи не задаёт.

**Примеры:**

```bash
# Запуск цепочки "implement" с задачей (уровень сложности обязателен)
php vendor/bin/task-orchestrator agent:orchestrate "Add user registration endpoint" --complexity C2

# Предварительный запуск — показать план без выполнения (выводит строку Complexity: C<n>)
php vendor/bin/task-orchestrator agent:orchestrate "Refactor billing" --dry-run --complexity C2

# Цепочка Dynamic с пользовательскими участниками
php vendor/bin/task-orchestrator agent:orchestrate "Design API" -c dynamic --participants "architect,analyst" --max-rounds 5 --complexity C3

# Возобновление прерванной сессии (уровень берётся из session.json — --complexity/--task-id не нужны)
php vendor/bin/task-orchestrator agent:orchestrate "Fix bug" --resume var/sessions/2026-04-16_abc123

# Запуск с пользовательской моделью и журналом аудита
php vendor/bin/task-orchestrator agent:orchestrate "Add tests" -m claude-4-sonnet --audit-log var/log/audit.jsonl --complexity C3

# Кастомный конфиг цепочек
php vendor/bin/task-orchestrator agent:orchestrate --config=path/to/chains.yaml "Задача" --complexity C2

# Валидация кастомного конфига (уровень не требуется)
php vendor/bin/task-orchestrator agent:orchestrate --config=path/to/chains.yaml --validate-config "check"

# Сложность из файла задачи (поле complexity: C2) — ID должен указывать на существующий файл задачи
php vendor/bin/task-orchestrator agent:orchestrate "Implement feature" --task-id TASK-fix-orchestrate-complexity-required

# Явная сложность (приоритетнее --task-id) — C4 без связанной задачи
php vendor/bin/task-orchestrator agent:orchestrate "Implement feature" --complexity C4
```

**Коды завершения:**

| Код | Константа | Значение |
|------|----------|---------|
| `0` | `success` | Успех |
| `1` | `chainFailed` | Ошибка шага/агента |
| `3` | `chainNotFound` | Цепочка не найдена |
| `4` | `budgetExceeded` | Превышен бюджет |
| `5` | `invalidConfig` | Неверная конфигурация или аргументы |
| `6` | `timeout` | Превышен таймаут шага/раунда |

**Повторный запуск** заблокирован (mutex-lock). Если команда уже выполняется — повторный вызов будет пропущен с предупреждением.

---

### Проверка запуска ролей из chains.yaml (`validate:connectivity`)

Проверяет, что top-level `roles` из `chains.yaml` запускаются и возвращают непустой stdout.
Команда читает только секцию `roles`, резолвит слоты `@system-prompt`/`@append-system-prompt`, запускает каждую `command` как argv array (без shell-строки) и добавляет user prompt последним argv-аргументом: `Ответь ровно ok без Markdown.` Если команда содержит слот `@user-prompt`, промпт подставляется на его позиции вместо добавления в конец; повтор слота `@user-prompt` — ошибка валидации (реальные потребители отклоняют дубль до запуска; слот-контракт — `docs/guide/roles.md`).

```bash
php vendor/bin/task-orchestrator validate:connectivity [options]
```

| Опция | Сокращение | Описание | По умолчанию |
|---|---|---|---|
| `--config` | — | Путь к файлу `chains.yaml` | `config/chains.yaml` из конфигурации |
| `--role` | — | Проверить только одну роль | — |
| `--timeout` | — | Таймаут на одну роль в секундах, положительное целое | `30` |
| `--dry-run` | — | Показать роли и resolved command preview (превью разрешённой команды) без запуска процессов | — |

Успех роли: exit code процесса `0`, stdout после `trim()` не пустой, timeout не сработал.
Вывод — таблица `Role | Status | Time | Error`.

**Примеры:**

```bash
# Проверить все роли из конфига по умолчанию
php vendor/bin/task-orchestrator validate:connectivity

# Показать команды без запуска LLM/процессов
php vendor/bin/task-orchestrator validate:connectivity --dry-run

# Проверить одну роль
php vendor/bin/task-orchestrator validate:connectivity --role=backend_developer_tony

# Кастомный конфиг и таймаут
php vendor/bin/task-orchestrator validate:connectivity --config=path/to/chains.yaml --timeout=60
```

**Коды завершения:**

| Код | Значение |
|------|---------|
| `0` | Все выбранные роли ответили успешно |
| `1` | Хотя бы одна роль завершилась с ошибкой, timeout, пустым stdout или входные параметры невалидны |

---

### `agent:run`

Запуск одного агента с указанной ролью. Команда агента резолвится из **командного
профиля роли** в `config/chains.yaml` (`command_profile`/`commands_by_complexity`) —
тот же единый контракт «профиль = единственный источник истины», что у
`agent:orchestrate` и навыка `run-subagent`. Сложность задачи (`--complexity` или
`--task-id`) выбирает команду роли из отклонений `commands_by_complexity`.

Роль без командного профиля — ошибка запуска (fail-fast до старта агента):
`у роли "X" нет командного профиля — задайте command_profile/commands_by_complexity
в config/chains.yaml`.

```bash
php vendor/bin/task-orchestrator agent:run --role=<role> --task=<task> [options]
```

| Опция | Сокращение | Описание | По умолчанию |
|---|---|---|---|
| `--role` | `-r` | Роль агента (например, `system_analyst_sherlock`) | — (обязательный) |
| `--task` | `-t` | Задача для агента | — (обязательный) |
| `--complexity` | — | Явная сложность задачи C0–C5 (приоритет над `--task-id`): выбирает команду роли из `commands_by_complexity` | — (обязателен `--complexity` или `--task-id`) |
| `--task-id` | — | Идентификатор задачи `TASK-*`: сложность читается из поля `complexity` YAML front matter файла `todo/<id>.todo.md` (приоритет ниже `--complexity`); форма `C0–C5` | — (опция требует значения: голый `--task-id` — ошибка разбора ввода) |
| `--runner` | — | Проверка согласованности: движок командного профиля роли; совпал — no-op, отличается — ошибка запуска | — |
| `--model` | `-m` | Проверка согласованности: модель командного профиля роли; совпала — no-op, отличается или в профиле не задана — ошибка запуска | — |
| `--tools` | — | Список инструментов | — |
| `--working-dir` | `-d` | Рабочая директория | — |
| `--timeout` | — | Таймаут выполнения агента в секундах (0 = без лимита); таймаут роли из `config/chains.yaml` (`timeout`) приоритетнее CLI | `300` |
| `--context` | — | Дополнительный контекст для агента (JSON-строка) | — |

Флаги `--runner`/`--model` **не переопределяют** профиль: команда и модель берутся
только из командного профиля роли. Расхождение завершает запуск ошибкой:
`профиль роли 'X' использует раннер 'Y', передан --runner 'Z'; профиль —
единственный источник истины — измените командный профиль (config/chains.yaml)`.

Приоритет таймаута — паритет с путём цепочек (`agent:orchestrate`): таймаут роли
из `config/chains.yaml` (`timeout`) приоритетнее CLI `--timeout`; если роль таймаут
не задаёт, действует значение CLI `--timeout` (по умолчанию `300`).

**Примеры:**

Запуск без источника уровня невозможен: без `--complexity` и без `--task-id` команда завершается ошибкой `Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.` (код `1`) до старта профиля и раннера. Опция `--task-id` объявлена «значение обязательно» (как `--complexity`): забытый аргумент после `--task-id` ловится на разборе ввода — `The "--task-id" option requires a value.` (код `1`), а не подсказкой про сложность. Поле файла — только YAML front matter, форма строго `C0–C5` (см. раздел «Уровень сложности обязателен» команды `agent:orchestrate` выше).

```bash
# Запуск аналитика (команда — из командного профиля роли)
php vendor/bin/task-orchestrator agent:run -r system_analyst_sherlock -t "Analyze requirements for payment module" --complexity C3

# Уровень сложности C1 — у backend_developer_levsha есть отклонения commands_by_complexity,
# но по лестнице C1 уходит к базовой команде уровня C3 (см. docs/guide/roles.md)
php vendor/bin/task-orchestrator agent:run -r backend_developer_levsha -t "Implement DTO" --complexity C1

# Сложность из файла задачи — поле complexity файла todo/<ID>.todo.md;
# ID должен указывать на существующий файл задачи
php vendor/bin/task-orchestrator agent:run -r backend_developer_levsha -t "Implement DTO" --task-id TASK-fix-orchestrate-complexity-required

# Проверка согласованности: модель должна совпадать с профилем роли
php vendor/bin/task-orchestrator agent:run -r backend_developer_levsha -t "Implement DTO" -m glm-5.3-flash --complexity C3

# С таймаутом 600 секунд (если роль не задаёт таймаут в chains.yaml —
# таймаут роли приоритетнее CLI)
php vendor/bin/task-orchestrator agent:run -r backend_developer_levsha -t "Implement DTO" --timeout 600 --complexity C3

# С дополнительным контекстом
php vendor/bin/task-orchestrator agent:run -r backend_developer_levsha -t "Implement DTO" --context '{"project":"task-orchestrator","language":"PHP"}' --complexity C3

# Без лимита времени
php vendor/bin/task-orchestrator agent:run -r backend_developer_levsha -t "Refactor module" --timeout 0 --complexity C3
```

Метрики (tokens, cost, turns) отображаются при запуске с `-v`.

---

### `agent:runners`

Показать список зарегистрированных движков и их доступность.

```bash
php vendor/bin/task-orchestrator agent:runners
```

Вывод — таблица с колонками `Runner` и `Status` (Available/Unavailable).

---

### `agent:init`

Устанавливает общий skill `become-role` в host-проект в `<project>/.agents/skills/`, чтобы AI-инструменты (pi, codex и др.) видели его как нативный skill через кросс-клиентскую конвенцию `.agents/skills/`.

Механизм установки зависит от дистрибутива:

- **Source/Composer** — относительный симлинк `.agents/skills/become-role` на skill внутри пакета task-orchestrator (сам skill остаётся в пакете);
- **PHAR** — управляемая копия skill в `.agents/skills/become-role` с runtime-привязкой: служебный файл `.phar-binding` в корне копии хранит физический путь PHAR-архива, по которому `become-role.sh` вызывает CLI.

Команда идемпотентна: повторный запуск безопасен и ничего не изменяет, если установленное состояние актуально.

```bash
bin/console agent:init [--force]                       # source checkout (локальная копия исходников)
php vendor/bin/task-orchestrator agent:init [--force]  # Composer host
php task-orchestrator.phar agent:init [--force]        # PHAR
```

PHAR-архив может лежать в любом каталоге, но `agent:init` устанавливает skill в текущий каталог — запускайте из корня host-проекта:

```bash
cd ~/projects/my-app
php ~/tools/task-orchestrator.phar agent:init
```

После успешной установки вызывайте навык только по установленному пути и через `bash` (прямой executable-bit не гарантируется, в том числе в копии из PHAR):

```bash
bash .agents/skills/become-role/scripts/become-role.sh <role|file>
```

#### Матрица возможностей дистрибутивов

| Возможность | Исходники/Composer | PHAR |
|---|---|---|
| Регистрация команды `agent:init` | Да | Да |
| Установка `become-role` | Относительный симлинк на skill пакета | Управляемая копия + runtime-привязка `.phar-binding` |
| Запуск установленного `become-role` | `bash .agents/skills/become-role/scripts/become-role.sh <role\|file>` | Та же команда через `bash`; CLI запускается по пути из `.phar-binding` |

Полная поддержка `agent:init`/`become-role` не меняет общий статус каналов: Composer — основной дистрибутив, PHAR остаётся secondary/best-effort каналом (публикация по мере возможностей, без self-update и иных общих гарантий).

Runtime-привязка фиксирует физический путь PHAR на момент установки. После перемещения или удаления архива повторите установку из нового расположения — иначе `become-role.sh` завершится ошибкой с подсказкой:

```bash
php task-orchestrator.phar agent:init --force
```

Ручная чистка кеша не нужна: кеш контейнера PHAR изолируется по паре (host-проект, физический путь архива), поэтому запуск из нового расположения компилирует свежий контейнер, а устаревший кеш-корень прежнего расположения удаляется автоматически при следующем запуске (политика очистки — [архитектура](architecture.md#жизненный-цикл-и-очистка-кеш-корней-phar-fr-4)). Пустая или повреждённая привязка `.phar-binding` даёт в `become-role.sh` явную диагностику с той же подсказкой `agent:init --force`.

| Опция | Описание |
|---|---|
| `--force`, `-f` | Заменить существующую установку, если она отличается от ожидаемой (Source/Composer: пересоздать симлинк; PHAR: заменить управляемую копию) |

**Коды завершения:** `0` — успех (или уже установлен); `1` — skill не найден в пакете/PHAR, `.agents` или `.agents/skills` не являются обычными каталогами либо обнаружен конфликт без `--force`.

---

### `agent:role-skills`

Резолвит skills (навыки) роли и выводит их каталог для включения в system prompt агента. Используется мета-скиллом `become-role` для динамического объявления skills роли в контексте (универсально для pi и codex).

```bash
php vendor/bin/task-orchestrator agent:role-skills <role|file> [--format=block|list|json] [--logical-pwd=DIR]
```

| Аргумент/опция | Описание | По умолчанию |
|---|---|---|
| `role` (аргумент) | Имя роли (snake_case), как в `config/chains.yaml` `roles.<role>`, ИЛИ путь к файлу роли: абсолютный либо относительный от одного из базисов (cwd процесса, `--logical-pwd`) | — (обязательный) |
| `--format` | Формат вывода: `block` (XML-каталог `<available_skills>`), `list`, `json` | `block` |
| `--logical-pwd` | Логический PWD вызывающего (семантика `cd -L`): базис для относительных путей — актуально после `cd` в каталог скилла по симлинку, где физический cwd указывает в `vendor/` | не задан |

Каталог разворачивает транзитивные зависимости skills (`depends_on` в frontmatter `SKILL.md`): зависимости помещаются перед зависящими от них skills, дубликаты исключаются. Если роль не декларирует skills — выводится пустая строка (по стандарту Agent Skills пустой блок не выводится).

**Примеры:**

```bash
# XML-каталог навыков тимлида для системного промпта
php vendor/bin/task-orchestrator agent:role-skills team_lead_alex --format=block

# Человекочитаемый список
php vendor/bin/task-orchestrator agent:role-skills team_lead_alex --format=list

# JSON (имя, описание, путь каждого навыка + готовый каталог)
php vendor/bin/task-orchestrator agent:role-skills team_lead_alex --format=json
```

**Коды завершения:**

| Код | Значение |
|------|---------|
| `0` | Успех |
| `1` | Роль или файл роли не найдены (в т.ч. путь не резолвится ни от одного базиса), skill не найден, цикл `depends_on` (fail-fast) |
| `2` | Неверное значение `--format` |
