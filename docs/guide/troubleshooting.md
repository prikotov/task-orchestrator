# Устранение неполадок

Типичные проблемы при работе Orchestrator, их симптомы, причины и решения.

## Содержание

- [Запускатель не найден](#запускатель-не-найден)
- [Цепочка не найдена](#цепочка-не-найдена)
- [Роль не найдена](#роль-не-найдена)
- [`become-role` не видит роль Composer-host](#become-role-не-видит-роль-composer-host)
- [Таймаут выполнения](#таймаут-выполнения)
- [Ошибка парсинга JSONL](#ошибка-парсинга-jsonl)
- [Circuit Breaker заблокировал вызов](#circuit-breaker-заблокировал-вызов)
- [Превышен бюджет — цепочка прервана](#превышен-бюджет-цепочка-прервана)
- [Резервный запускатель не сработал](#резервный-запускатель-не-сработал)
- [Проверка качества не пройдена](#проверка-качества-не-пройдена)
- [Ошибки конфигурации](#ошибки-конфигурации)
- [Отладочные команды](#отладочные-команды)
- [`agent:init` и `become-role` в PHAR](#agentinit-и-become-role-в-phar)
- [PHAR собирается, но команды модулей недоступны (пустой контейнер)](#phar-собирается-но-команды-модулей-недоступны-пустой-контейнер)
- [Предупреждение о сбое очистки кеш-корней PHAR](#предупреждение-о-сбое-очистки-кеш-корней-phar)
- [Таблица исключений](#таблица-исключений)

---

## Запускатель не найден

**Симптом:**
```
Agent runner "codex" not found.
```

**Причина:** Запрашиваемый runner не зарегистрирован в DI-контейнере через тег `agent.runner`. `AgentRunnerRegistryService` заполняется только классами, реализующими `AgentRunnerInterface` и имеющими тег.

**Решение:**

1. Убедитесь, что класс запускателя реализует `AgentRunnerInterface`:
   ```php
   final class CodexAgentRunner implements AgentRunnerInterface { ... }
   ```

2. Проверьте, что класс не исключён из автообнаружения сервисов.
   Автообнаружение выполняет `ModuleServiceRegistrar` (PHAR-safe регистратор), а исключения
   объявляются в контракте модуля — `ModuleInterface::getServiceExcludePaths()` (а не в `services.yaml`).
   Тег `agent.runner` назначается автоматически через на уровне контейнера autoconfiguration
   (`Kernel::build()` → `registerForAutoconfiguration()`), единообразно для классов модуля
   `AgentRunner` и реализаций в других модулях. Module-local `_instanceof` не используется.

3. При использовании `--runner=<name>` убедитесь, что `getName()` возвращает то же имя.

---

## Цепочка не найдена

**Симптом:**
```
Chain "brainstorm" not found.
```

**Причина:** Цепочка с указанным именем отсутствует в секции `chains` YAML-конфигурации.

**Решение:**

1. Проверьте, что цепочка определена в YAML (параметр `%task_orchestrator.chains_yaml%`).

2. Проверьте отступы — YAML чувствителен к пробелам. Ключи в `chains:` должны иметь 2-пробельный отступ.

3. Проверьте валидность YAML:
   ```bash
   php -r "var_dump(Symfony\Component\Yaml\Yaml::parseFile('path/to/chains.yaml'));"
   ```

---

## Роль не найдена

**Симптом:**
```
Agent role "verifier" not found.
```

**Причина:** Файл роли `<role_name>.ru.md` отсутствует в директории ролей (параметр `%task_orchestrator.roles_dir%`). `RolePromptBuilder` сканирует эту директорию по паттерну `*.ru.md` и маппит имя файла (без `.ru`) на роль.

**Решение:**

1. Проверьте, что файл существует в директории, указанной в `%task_orchestrator.roles_dir%`.

2. Убедитесь, что имя файла совпадает с именем роли в YAML-конфигурации (без суффикса `.ru.md`).

3. Файл должен содержать заголовок `# Имя Роли` — из него извлекается описание:
   ```markdown
   # Verifier
   Описание роли...
   ```

4. Параметр `task_orchestrator.roles_dir` задаётся ядром `TaskOrchestrator\Common\Kernel` как динамический env-параметр (`%env(task_orchestrator_layout:roles_dir)%`): при каждом запуске берётся host-путь `<project_root>/docs/agents/roles/team` при наличии каталога, иначе — корень пакета/PHAR. Роль, созданная в host-проекте после первого запуска, видна уже на следующем запуске — ручная очистка кеша контейнера не нужна. Независимой YAML-настройки этого параметра нет — путь определяется каталогами ядра.

---

## `become-role` не видит роль Composer-host

**Симптом:** роль существует в `<host>/docs/agents/roles/team`, но запуск из `.agents/skills/become-role` сообщает `Role "<name>" file not found` с путём внутри `vendor/prikotov/task-orchestrator`. После обновления пакета прямой вызов `vendor/bin/task-orchestrator` также может завершиться `TypeError` при создании CLI-команды.

**Причина в старых версиях:** каталог skill является симлинком в `vendor/`. После перехода в него физический рабочий каталог указывал на пакет, и CLI ошибочно принимал пакет за host-проект. Дополнительно контейнер CLI делил `<host>/var/cache/<env>` с приложением и предыдущими версиями пакета.

**Решение:** обновите `prikotov/task-orchestrator` до версии с Composer-host fix (исправлением). `become-role.sh` восстанавливает host-root по логическому пути skill, а CLI использует отдельный версионированный кеш:

```text
<host>/var/cache/task-orchestrator/<version>/<env>
```

Для временного обхода на старой версии запускайте обёртку из корня host-проекта с изолированным кешем:

```bash
cache_dir="$(mktemp -d)"
APP_CACHE_DIR="$cache_dir" \
  bash .agents/skills/become-role/scripts/become-role.sh <role|file>
rm -rf "$cache_dir"
```

Не удаляйте общий кеш host-приложения только ради `become-role`. Исправленный пакет не читает и не изменяет его.

---

## Таймаут выполнения

**Симптом:**
```
Agent timed out after 1800 seconds.
```
Или на более раннем этапе — процесс pi не отвечает.

**Причина:** Долгий ответ LLM-провайдера, сложная задача с большим контекстом, или проблемы с сетью.

**Решение:**

1. Увеличьте таймаут (в секундах). Действует порядок приоритета (от высшего к низшему):

   **явный CLI `--timeout`** → **`chain.timeout`** (YAML) → **hard default**.

   Жёсткое значение по умолчанию — **600 с** (10 мин) для Static, Dynamic и Conditional; для Dynamic также
   `max_time=3600` с (1 ч). Значение передаётся в `Symfony Process::setTimeout()`.

   > CLI-опция `--timeout` учитывается **только при явном указании** — значение по умолчанию
   > из `--help` не затирает `chain.timeout`. Поэтому static-цепочка без `chain.timeout`
   > использует таймаут 600 с (как и dynamic). Подробности: [chains.md → Таймаут уровня цепочки](chains.md#chain-level-timeout-и-maxtime).

2. Если проблема в сети — проверьте доступность API-эндпоинта LLM-провайдера.

3. Разбейте задачу на более мелкие — используйте цепочку `analyze` вместо `implement`.

4. Проверьте нагрузку через журнал аудита.

---

## Ошибка парсинга JSONL

**Симптом:** Результат пустой (`outputText` = `""`), либо токены = 0, либо runner возвращает `AgentResultVo::createFromError`.

**Причина:** Pi вернул нестандартный JSONL-поток — отсутствует `message_end` или `agent_end`, нарушена структура JSON, или pi упал до завершения.

**Решение:**

1. Запустите pi вручную для проверки вывода:
   ```bash
   pi --mode json -p --no-session "Simple test"
   ```

2. `PiJsonlParser` ожидает строки с `"type": "message_end"` (usage-метрики) и `"type": "agent_end"` (текст ответа). Если хотя бы одна отсутствует — результат может быть неполным.

3. Проверьте версию pi — JSON-режим мог измениться:
   ```bash
   pi --version
   ```

4. Если pi использует `message_update` → `text_delta` — парсер собирает текст из дельт как fallback.

---

## Circuit Breaker заблокировал вызов

**Симптом:**
```
Circuit breaker is open for runner "pi". CircuitBreaker(state=open, failures=5/5, resetTimeout=60s, lastFailure=1713123456)
```

**Причина:** Runner последовательно упал N раз (достигнут `failureThreshold`). Circuit Breaker перешёл в состояние `open` — вызовы блокируются на `resetTimeoutSeconds`.

**Решение:**

1. Выясните причину падений запускателя (недоступность API, неверные ключи, таймауты).

2. Circuit Breaker хранит состояние **в памяти** — перезапуск процесса сбрасывает состояние.

3. После `resetTimeoutSeconds` Breaker переходит в `half_open` — один пробный вызов. При успехе → `closed`, при ошибке → снова `open`.

4. Подробнее о состояниях Circuit Breaker — в [Надёжность](reliability.md#circuit-breaker).

---

## Превышен бюджет — цепочка прервана

**Симптом:**
```
💰 Budget exceeded: spent $5.2340 of $5.00 limit. Chain interrupted.
```

**Причина:** Суммарная стоимость цепочки превысила `max_cost_total` из секции `budget` в YAML-конфигурации. Проверка выполняется до и после каждого шага.

**Решение:**

1. Увеличьте бюджет:
   ```yaml
   budget:
     max_cost_total: 10.0
   ```

2. Используйте более дешёвую модель для части шагов:
   ```yaml
   steps:
     - { type: agent, role: system_analyst_sherlock, model: glm-4.7 }
     - { type: agent, role: backend_developer_levsha, model: glm-5-turbo }
   ```

3. Ограничьте бюджет на отдельные роли через `per_role`:
   ```yaml
   budget:
     max_cost_total: 5.0
     per_role:
       backend_developer_levsha:
         max_cost_total: 2.0
   ```

4. О стоимости и наблюдаемости — в [Наблюдаемость](observability.md).

---

## Резервный запускатель не сработал

### `watch-subagent.sh`: цепочка профилей

**Симптом:** основной профиль завершился ошибкой, но в `run.log` нет
`fallback_transition`, либо запуск завершился `fallback_exhausted`.

**Диагностика и решение:**

1. Прочитай финальные `reason`, `error_class` и `error_code` в `RUN SUMMARY`.
   Автоматический переход выполняется только для `insufficient_quota`.
   `provider_retries_exhausted`, `access_denied`, `agent_error`, `unknown` и
   отказы процесса раннера намеренно не запускают резерв.
2. Проверь `attempt=…`, `retry_scheduled`, `fallback_transition`,
   `fallback_profile_active` и `fallback_runner_cmd` в `run.log`. Последняя
   команда записывается с маскированием `@user-prompt`. При
   `fallback_exhausted` в stderr перечислены пройденные профили и текст
   последнего отказа; исправлять нужно конфигурацию или доступность этих
   профилей, а не повторять тот же запуск вслепую.
3. Проверь упорядоченный список в `config/chains.yaml`:
   ```yaml
   roles:
     backend_developer_levsha:
       command_profile: glm_flash_max
       fallback:
         profiles:
           - mimo_pro_high
           - kimi_high
   ```
   Имена должны ссылаться на существующие `command_profiles`. Пустой список,
   неизвестное имя, дубликат, совпадение команды с primary или одновременные
   `fallback.command` и `fallback.profiles` отклоняются до запуска агента.
4. Учитывай общий бюджет: soft/hard-таймеры не продлеваются на паузы, повторы
   и переходы. Если до перехода истёк лимит, финальным будет `soft_timeout`
   или `hard_timeout`. Повтор и резерв не откатывают уже выполненные команды
   и записи файлов.
   Терминальный stall/hard-kill фонового наблюдателя прерывает запуск **целиком**,
   без повторов, резерва и финального `_watch_error`; сводка записывается в
   режиме best-effort. Живой запуск по stall не снимается: в фазе дренажа
   wait_agent (подавление `watcher_stall_suppressed reason=drain_phase`) и при
   сетевом ожидании живого раннера — epoll в дереве процесса
   (`reason=network_wait`); страховка — soft/hard. По stall снимаются только
   реально зависшие процессы (idle без сетевого ожидания; строгий
   `WATCH_STALL_RESPECT_LIVENESS=0` — без исключений). Контекст:
   [техдолг stall-kill](../../todo/done/TASK-techdebt-watch-subagent-stall-kill-live-run.todo.md).
5. Автоматическая классификация работает по последнему `message_end`
   ассистента pi. Для codex/generic похожий текст в stderr не активирует
   цепочку.

### PHP-исполнитель цепочек

**Симптом:** в логе приложения:
```
[ResolveChainRunnerService] Fallback runner "codex" not found: ...
```
или
```
[ResolveChainRunnerService] Fallback runner "codex" also failed for role "backend_developer_levsha": ...
```

**Причина:** резервный запускатель не зарегистрирован в реестре, его команда
содержит ошибку либо резерв тоже завершился неуспешно.

**Решение:**

1. Убедись, что резервный запускатель зарегистрирован (см. [Запускатель не найден](#запускатель-не-найден)).
2. Проверь YAML. Legacy `fallback.command` задаёт одну команду; при
   `fallback.profiles` PHP-исполнитель пока берёт только первую резервную
   команду через `FallbackConfigVo::getCommand()` и не обходит весь список.
   Это отдельное ограничение PHP-стороны, а не поведение `watch-subagent.sh`.
3. Доставка значения системного промпта в fallback-команду выполняется семантически: `FormatPromptServiceInterface::deliverSystemPrompt()` → Application API модуля AgentRunner (`ResolveSlotsQuery`, политика ENSURE_DELIVERY). Слот `@system-prompt` в команде подставляется путём к `prompt_file` роли; если маркера в команде нет, пара «флаг + значение» дописывается по runner-контракту (pi — `--system-prompt <путь>`, codex — `-c model_instructions_file="<путь>"`; см. [Контракт командных профилей](roles.md)).
4. При ошибке резервного запуска `ResolveChainRunnerService` возвращает
   `null`, шаг считается упавшим.

---

## Проверка качества не пройдена

**Симптом:**
```
[5/7] 🔍 PHP CodeSniffer: ✗ (11s)
Quality gate "PHP CodeSniffer" failed (exit code 1)
```

**Причина:** Команда оболочки проверки качества вернула ненулевой код завершения. Проверка не прерывает цепочку, но помечается как неуспешная с предупреждением.

**Решение:**

1. Запустите команду вручную для диагностики.

2. Проверьте `timeout_seconds` — команда могла не успеть:
   ```yaml
   - type: quality_gate
     command: 'make tests-unit'
     label: 'Unit Tests'
     timeout_seconds: 120
   ```

3. Используйте `fix_iterations`, чтобы прогонять gate итерационно вместе с шагом исправления:
   ```yaml
   fix_iterations:
     - group: dev-review
       steps: [implement, review]
       max_iterations: 3
   ```

---

## Ошибки конфигурации

### PR-ветка отправлена от имени владельца

**Симптом:** владелец не может дать учитываемое одобрение, хотя PR создан от GitHub App.

**Возможная причина:** PR-ветку пушили через SSH или обычный `git push` с учётными данными владельца.

**Решение для локального режима сопровождения этого репозитория:** не применяйте force-push или `--admin`. Остановитесь и согласуйте восстановление с пользователем. Новые ветки с первого push отправляйте по [безопасному HTTPS-рецепту настроенного GitHub App](agent-identity.md#локальный-режим-проекта-push-pr-веток-токеном-бота).

**Симптом:**
```
The service "TaskOrchestrator\Common\Module\ChainDefinition\Infrastructure\Service\Prompt\RolePromptBuilder" has a dependency on a non-existent parameter "task_orchestrator.roles_dir".
```

**Причина:** Параметры `task_orchestrator.*` задаются ядром `TaskOrchestrator\Common\Kernel` на этапе `getKernelParameters()` — это самый ранний шаг сборки контейнера (до любого импорта конфигурации). Если параметр отсутствует, значит ядро не собралось либо собралось в неверном контексте путей.

**Решение:**

1. Проверьте, что контейнер собирается ядром. Entry points (`bin/console`, `bin/task-orchestrator`) создают `new Kernel($env, $debug, $projectRoot)`, затем `boot()` и `getContainer()`. Если ядро падает на этапе сборки — запустите любую команду, и Symfony покажет причину:
   ```bash
   bin/console agent:token --help
   ```
   Ошибка `Kernel`/compile укажет на отсутствующий bundle, модуль или битый `config/services.yaml`.

2. Параметры вычисляются в `Kernel::getKernelParameters()` из двух каталогов: **корень пакета** (`packageDir()` = `dirname(__DIR__)` от `src/Kernel.php` — CWD-независимо, источник `config/`, `task_orchestrator.package_dir`) и **проект-потребитель** (`getProjectRoot()`, источник ролей, цепочек и `base_path`). Phar-зависимые параметры (`package_dir`/`phar_path`) разрешаются в runtime от запущенного кода/архива (env-процессор `Component/PharRuntime`) — их устаревшее значение после перемещения PHAR не является причиной ошибки. Проверьте, что файлы существуют и разрешаются корректно:
   - роли: `<project_root>/docs/agents/roles/team` (fallback на корень пакета);
   - цепочки: `<project_root>/config/chains.yaml` (fallback на корень пакета);
   - конфигурация контейнера: `config/bundles.php`, `config/modules.php`, `config/packages/`, `config/services.yaml`, `config/console_services.yaml`.

3. Если параметр нужен доменному модулю — убедитесь, что модуль зарегистрирован в `config/modules.php` и содержит `Resource/config/services.yaml` (его подгружает `ModuleCompilerPass` через `ModuleKernelTrait`).

---

## Отладочные команды

> **Примечание:** Команды ниже относятся к Presentation-слою приложения `apps/console`. В библиотечном режиме (vendor binary) путь `bin/console` заменяется на `vendor/bin/task-orchestrator`, а имена команд остаются прежними.

### Проверить доступные движки

```bash
bin/console agent:runners
```

Вывод: таблица Runner | Status (available/unavailable).

### Показать план без запуска

```bash
vendor/bin/task-orchestrator agent:orchestrate "Test task" --chain=implement --dry-run --complexity C2
```

Выводит список шагов цепочки с ролями и запускателями без фактического запуска и строку выбранного уровня `Complexity: C2`. Уровень для `--dry-run` обязателен, как и для реального запуска.

### Проверка запуска ролей из chains.yaml (`validate:connectivity`)

```bash
vendor/bin/task-orchestrator validate:connectivity --dry-run
vendor/bin/task-orchestrator validate:connectivity --role=system_analyst_sherlock --timeout=30
```

Проверяет top-level `roles` из `chains.yaml`: резолвит слоты `@system-prompt`/`@append-system-prompt`/`@user-prompt`, запускает `command` как argv array; при отсутствии слота `@user-prompt` добавляет минимальный user prompt последним argv-аргументом и считает роль успешной при exit code `0` и непустом stdout. Повтор слота `@user-prompt` — ошибка конфигурации (fail-fast до запуска, как у реальных потребителей).

### Ручной запуск одного агента

```bash
bin/console agent:run --role=system_analyst_sherlock --task="Analyze codebase" --complexity C3
```

Команда агента резолвится из командного профиля роли в `config/chains.yaml`
(`command_profile`/`commands_by_complexity`); уровень сложности обязателен: `--complexity C0-C5`
или `--task-id TASK-*` (из поля `complexity` YAML front matter файла задачи, форма `C0–C5`). Роль без командного
профиля — ошибка запуска; флаги `--runner`/`--model` — только проверки согласованности
с профилем (расхождение — ошибка; профиль — единственный источник истины).

Полезно для проверки, что CLI командного профиля роли корректно запускается и
возвращает валидный JSONL.

### Ошибки уровня сложности: `Complexity is required…` и `Missing complexity in task…`

**Симптом 1:** `agent:orchestrate` или `agent:run` завершается без запуска цепочки/агента:

```
[ERROR] Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.
```

Коды выхода: `5` (`invalidConfig`) у `agent:orchestrate`, `1` у `agent:run`.

**Причина:** запуск без источника уровня сложности — не переданы ни `--complexity`, ни `--task-id` (молчаливая подстановка `C3` удалена). Валидация уровня срабатывает раньше поиска цепочки: `agent:orchestrate "test" --dry-run --chain=no_such_chain` без уровня даёт код `5` с этим текстом, с уровнем — код `3` (`chainNotFound`).

**Решение:** передайте `--complexity C0–C5` явно или `--task-id TASK-*` (уровень читается из поля `complexity` файла задачи). Исключения: `--validate-config` (уровень не используется) и `--resume` (уровень — из `session.json`).

**Симптом 2:** файл задачи найден, но уровня в нём нет:

```
[ERROR] Missing complexity in task "<TASK-ID>": expected "complexity: C0-C5" or explicit --complexity.
```

Коды выхода те же: `5` у `agent:orchestrate`, `1` у `agent:run`.

**Причина:** у файла `todo/<TASK-ID>.todo.md` отсутствует поле `complexity` (или оно пустое). Уровень в таких случаях не подставляется.

**Решение:** добавьте поле `complexity: C0-C5` в файл задачи (согласуйте с автором постановки) либо передайте уровень явно через `--complexity`. Каноничная форма — строгий верхний регистр `C0–C5` в обоих источниках: `--complexity c2` — ошибка `Invalid complexity "c2": expected C0-C5.`, поле `complexity: c2` в файле — ошибка `Invalid complexity "c2" in task "<TASK-ID>".`. Поле читается только из YAML front matter — блока от первой строки `---` до следующей строки `---` (BOM в начале файла игнорируется): строка `complexity: …` в теле документа уровень задачи не задаёт — это тот же случай «Missing complexity».

**Симптом 2.а:** `agent:run` с голой опцией `--task-id` (забыто значение) завершается до `execute()`:

```
The "--task-id" option requires a value.
```

Код выхода `1`. Это ошибка разбора ввода Symfony — опция `--task-id` объявлена «значение обязательно» (как `--complexity`), одинаково у `agent:orchestrate` и `agent:run`; профиль и раннер не стартуют. Раньше `agent:run` молча считал пустое значение «не передано» и давал неточную подсказку «Complexity is required…». Передавайте значение: `--task-id TASK-…`.

**Симптом 3:** скрипт сабагентов `watch-subagent.sh` (навык `run-subagent`) завершается до запуска агента при `--task-id`:

```
Invalid complexity "abc" in task "TASK-…".
```

**Причина:** у файла задачи непустое поле `complexity` вне `C0–C5` — строчное значение (`complexity: c2`) теперь тоже отказ, каноничная форма — строго верхний регистр. Поле разбирается только из YAML front matter — блока от первой строки `---` до следующей `---` (как в README навыка `run-subagent`). Отсутствующий или неоднозначный файл задачи даёт `Expected exactly one file for task "TASK-…".` — обе ошибки происходят до старта раннера.

**Решение:** исправьте поле на `complexity: C0-C5` либо передайте уровень явно через `--complexity` (имеет приоритет над файлом задачи).

Поведение по умолчанию (не ошибка): файл задачи без поля `complexity` (или с пустым) не останавливает `watch-subagent.sh` — запуск продолжается на уровне по умолчанию `C3`, в `run.log` фиксируется `source=default` (решение владельца 2026-12-06: автономная работа сабагентов). То же умолчание `C3` включает поле, записанное только в теле документа (не в front matter): строка `complexity: …` в теле не читается. Пустым считается и непрочитанное значение: с хвостовым комментарием (`complexity: C2 # comment`) или на следующей строке за пустым полем — разбор не пересекает границу строки, как и в PHP-командах. Это отличается от `agent:orchestrate`/`agent:run`, где отсутствие поля — ошибка (симптом 2); не полагайтесь на умолчание — заполняйте поле или передавайте `--complexity` явно.

### Проверить журнал аудита

```bash
cat var/log/agent_audit.jsonl | python3 -m json.tool
```

Каждая строка — JSON с метриками шага: токены, стоимость, длительность.

---

## `agent:init` и `become-role` в PHAR

### Старая PHAR-сборка завершается с кодом `1`

**Симптом:** `php task-orchestrator.phar agent:init` (или с `--force`) завершается с кодом `1` и предлагает использовать Composer.

**Причина:** PHAR-сборки `v0.6.0` и более ранние используют безопасный fail-fast контракт: команда завершается до любых файловых записей, не создаёт `.agents` и не изменяет существующие файлы.

**Решение:** скачайте свежий `task-orchestrator.phar` из [релизов GitHub](https://github.com/prikotov/task-orchestrator/releases) и повторите установку:

```bash
php task-orchestrator.phar agent:init
bash .agents/skills/become-role/scripts/become-role.sh <role|file>
```

### PHAR перемещён или удалён после установки

**Симптом:** `bash .agents/skills/become-role/scripts/become-role.sh <role|file>` завершается ошибкой `PHAR из runtime-привязки не найден`.

**Причина:** PHAR-установка создаёт управляемую копию skill и фиксирует в служебном файле `.agents/skills/become-role/.phar-binding` физический путь PHAR-архива. После перемещения или удаления архива привязка устаревает.

**Решение:** верните PHAR на исходный путь либо выполните повторную установку из нового расположения:

```bash
php /новый/путь/task-orchestrator.phar agent:init --force
```

Ручная чистка кеша не требуется: кеш контейнера PHAR изолируется по паре (host-проект, физический путь архива), поэтому запуск из нового расположения компилирует свежий контейнер вместо устаревшего кеша прежнего пути. Устаревший кеш-корень прежнего расположения удаляется автоматически при следующем запуске PHAR: политика очистки описана в [архитектуре](architecture.md#жизненный-цикл-и-очистка-кеш-корней-phar-fr-4); корни без маркера владения не идентифицируются и сохраняются — при желании их можно удалить вручную из `<sys_tmp>/task-orchestrator/`.

### PHAR не видит роли/skills/цепочки, созданные в host-проекте

**Симптом:** после первого запуска PHAR в host-проект добавлены роли (`docs/agents/roles/team/`), skills (`docs/agents/skills/`) или `config/chains.yaml`, но CLI продолжает использовать встроенные ресурсы PHAR.
**Причина (устаревшие сборки):** устаревшие сборки запекают выбор host/package при первой компиляции контейнера — до ручной очистки кеша новые host-ресурсы не замечались.
**Решение:** обновите PHAR до версии с runtime layout: пути `roles_dir`/`skills_dir`/`chains_yaml` разрешаются при каждом запуске (env-процессор `task_orchestrator_layout`), поэтому созданные позже host-ресурсы подхватываются уже на следующем запуске без очистки кеша. При отсутствии и host-, и package-ресурса запуск завершается явной ошибкой «Ни host-, ни package-ресурс не найден — дистрибутив повреждён» (повреждённая сборка, скачайте свежий архив).

Если `.phar-binding` существует, но пуст или содержит только пробелы, `become-role.sh` завершается с явной диагностикой `runtime-привязка PHAR пуста или повреждена` и той же подсказкой `agent:init --force` (скрипт не пытается запускать отсутствующий host-бинарник).

### Конфликт установки без `--force`

**Симптом:** повторный `php task-orchestrator.phar agent:init` завершается с кодом `1` и предлагает `--force`.

**Причина:** `.agents/skills/become-role` существует, но отличается от ожидаемой установки из PHAR: изменённые, лишние или отсутствующие файлы либо симлинк вместо каталога. Без `--force` существующий объект не изменяется.

**Решение:** если локальные изменения не нужны, замените установку:

```bash
php task-orchestrator.phar agent:init --force
```

Отдельный отказ с диагностикой возникает, если `.agents` или `.agents/skills` — симлинк или не каталог: замените их обычными каталогами и повторите запуск.

Полный контракт и матрица возможностей приведены в разделе [`agent:init`](cli.md#agentinit).

---

## PHAR собирается, но команды модулей недоступны (пустой контейнер)

**Симптом:** собранный `task-orchestrator.phar` запускается (`--version` работает), но `list` не показывает команд модулей (`agent:init`, `agent:role-skills`, `agent:token`, `agent:run`, `validate:connectivity`), либо команда падает на этапе autowire (автосвязывания) с `ServiceNotFoundException`.

**Причина:** контейнер собран «пустым» по модулям (пустым). Обычно это сборка, зависящая от рабочего каталога в PHAR:

- сломан корень пакета: наследуемый `getProjectDir()` в PHAR даёт неверный `phar://.../src` (`composer.json` не упакован в PHAR) → `getModules()` возвращает `[]` → ни один модуль не грузится. Фикс — `Kernel::packageDir() = dirname(__DIR__)`;
- сломан PHAR-safe регистратор (`ModuleServiceRegistrar`): если вместо него остался оператор `resource:` — `GlobResource` возвращает 0 файлов по `phar://`.

**Диагностика:**

```bash
# Команды модулей должны быть видны из произвольного CWD (не только из checkout):
cd /tmp && php /path/to/task-orchestrator.phar list \
  | grep -E 'agent:init|agent:role-skills|agent:token|agent:run|validate:connectivity'
```

Если пусто — контейнер пуст. Проверьте, что production-safe проверка `bin/phar-smoke` зелёная из рабочего каталога распространяемой версии: она проверяет регистрацию команд и специально ловит этот случай (`--version` ложнозелёный и проходит даже при hollow). См. [ADR-012, раздел PHAR-переносимость](../adr/012-module-configuration-convention.md#phar-переносимость-эволюция-автообнаружения-вариант-4).

---

## Предупреждение о сбое очистки кеш-корней PHAR

**Симптом:** при запуске PHAR в `STDERR` появляется сообщение вида:

```text
task-orchestrator: не удалось полностью очистить устаревшие кеш-каталоги (приложение работает; рассмотрено: 2, удалено: 0, сохранено: 2, ошибок: 1); повторная попытка — при следующем запуске.
```

**Причина:** автоматическая очистка устаревших кеш-корней (`<sys_tmp>/task-orchestrator/`) не смогла удалить один из подтверждённо устаревших корней — обычно из-за прав файловой системы (вложенный каталог без права записи, сторонний процесс удерживает файл) или гонки параллельных запусков.

**Это не ошибка команды:** предупреждение не меняет exit code и не влияет на результат выполняемой команды — приложение работает из собственного корня кеша. Повторная попытка выполняется при следующем запуске PHAR.

**Если предупреждение повторяется:** закройте другие запущенные процессы task-orchestrator (копии PHAR из других расположений) и повторите команду; при устойчивом повторении проверьте права на `<sys_tmp>/task-orchestrator/` и убедитесь, что файловая система не NFS (на ней блокировка `flock` ненадёжна — неоднозначные каталоги консервативно сохраняются). Диагностика намеренно не раскрывает пути: полный перечень корней можно посмотреть вручную в `<sys_tmp>/task-orchestrator/`. Подробная политика очистки и ограничения (NFS, Windows, аварийное завершение, legacy-корни) — в [архитектуре](architecture.md#жизненный-цикл-и-очистка-кеш-корней-phar-fr-4).

---

## Таблица исключений

Все исключения библиотеки находятся в namespace `TaskOrchestrator\`.

| Исключение | Полный класс | Когда возникает |
|---|---|---|
| `RunnerNotFoundException` | `TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\RunnerNotFoundException` | Runner не найден в реестре (`AgentRunnerRegistryService::get()`) |
| `ChainNotFoundException` | `TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\ChainNotFoundException` | Цепочка не найдена в YAML (`YamlChainLoader::load()`) |
| `RoleNotFoundException` | `TaskOrchestrator\Common\Module\ChainDefinition\Domain\Exception\RoleNotFoundException` | Файл роли не найден (`RolePromptBuilder::getPrompt()`) |
| `InvalidArgumentException` | `\InvalidArgumentException` | Некорректная конфигурация YAML: отсутствует `type`, `role`, `command` в шаге и т.д. |
| `ProcessTimedOutException` | `Symfony\Process\Exception\ProcessTimedOutException` | Превышен таймаут Symfony Process — перехватывается в `PiAgentRunner::run()` |
| `RuntimeException` | `\RuntimeException` | Невозможно прочитать файл промпта (`YamlChainLoader::readFile()`) |
