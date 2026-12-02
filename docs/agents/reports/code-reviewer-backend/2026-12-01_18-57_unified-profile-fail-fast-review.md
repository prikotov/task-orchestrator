# Ревью: TASK-feat-unified-profile-command-contract — полное удаление fallback, fail-fast и проверки согласованности (RV-F, второй проход)

**Роль:** Ревьювер Бэка Пуаро
**Дата:** 2026-12-01
**Объект:** ветка `task/unified-profile-command-contract` — незакоммиченные правки рабочего дерева, 18 файлов (`git diff`), база `c95e589b`; решение владельца 2026-12-01 («профиль = единственный источник истины»)
**Задача:** TASK-feat-unified-profile-command-contract

---

## 1. Вердикт

**Change Request.**

- Функциональное ядро доработки **соответствует решению владельца**: fallback-режим в `watch-subagent.sh` удалён без остатков, fail-fast у обоих потребителей реализован, проверки согласованности четырёх флагов работают в обе стороны, env-переопределения не читаются, документация и `CHANGELOG` переписаны честно и согласованно, тесты fallback-режима заменены эквивалентными по строгости.
- **Один блокирующий дефект (CR-1):** побочный эффект PHP-паритета — документированная публичная команда `agent:run` **перестала работать для любой роли** (её путь никогда не резолвил командный профиль и жил исключительно за счёт удалённого hidden default). Сообщение об ошибке при этом отправляет пользователя править `config/chains.yaml`, который `agent:run` не читает. Тест `RunCommandTest` этого не ловит: раннер в нём — заглушка (ложное покрытие).
- **Один важный запрос на изменение (CR-2):** на PHP-стороне осталась инъекция `--model` в обход профиля (`PiAgentRunnerService`), при том что у codex-раннера она вырезана — асимметрия контракта и тихое расхождение в обе стороны.
- Наблюдения без блокировки: непокрытый позитивный кейс `--provider`, непокрытые новые fail-fast ветки `load_role_profile`, вводящая в заблуждение строка run-лога codex, устаревший backlog-документ, мелкая полировка сообщений, судьба маркера `.make-check.json`.

Сводка: 1 блокирующий, 1 важный запрос на изменение (CR-1…CR-2), 7 наблюдений (O-1…O-7), 2 пункта финализации PR (B-1…B-2).

## 2. Что ревьюил

| Файл | Предмет |
| :--- | :--- |
| [`watch-subagent.sh`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) | удаление `PROFILE_VERBATIM`, fallback-шаблонов pi/codex, env `RUNNER/PROVIDER/MODEL/REASONING`, `WATCH_CODEX_EPHEMERAL`, `LAST_MESSAGE_FILE`; fail-fast пустого профиля; проверки согласованности; generic-путь |
| [`PiAgentRunnerService.php`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php) | fail-fast пустой команды, порядок «fail-fast → валидатор pi-профиля», остаточная инъекция `--model` |
| [`CodexAgentRunnerService.php`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php) | fail-fast пустой команды, удаление codex-шаблона и инъекции модели |
| [`PromptFormatterService.php` (ChainExecution)](../../../../src/Module/ChainExecution/Infrastructure/Service/Chain/PromptFormatterService.php), [`PromptFormatterService.php` (DynamicLoop)](../../../../src/Module/DynamicLoop/Infrastructure/Service/PromptFormatterService.php) | fail-fast пустой команды вместо тихого `pi --mode json -p --no-session`; остаточная инъекция `--model` |
| [`AgentRunRequestVo.php`](../../../../src/Module/AgentRunner/Domain/ValueObject/AgentRunRequestVo.php) | PHPDoc контракта: пустая команда недопустима на запуске |
| [`WatchSubagentScriptTest.php`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php) | удаление/замена fallback-тестов, новые mismatch/match/env/config-линт тесты |
| [`PiAgentRunnerTest.php`](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Pi/PiAgentRunnerTest.php), [`CodexAgentRunnerTest.php`](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Codex/CodexAgentRunnerTest.php), [`PromptFormatterServiceTest.php` (Chain)](../../../../tests/Unit/Infrastructure/Service/Chain/PromptFormatterServiceTest.php), [`PromptFormatterServiceTest.php` (DynamicLoop)](../../../../tests/Unit/Common/Module/DynamicLoop/Infrastructure/Service/PromptFormatterServiceTest.php) | перевод тестов с дефолта на явные команды, новые fail-fast тесты |
| [`README.md`](../../../../docs/agents/skills/run-subagent/README.md), [`SKILL.md`](../../../../docs/agents/skills/run-subagent/SKILL.md), [`docs/guide/roles.md`](../../../../docs/guide/roles.md), [`docs/guide/codex.md`](../../../../docs/guide/codex.md), [`CHANGELOG.md`](../../../../CHANGELOG.md) | согласованность контракта v2, env-таблицы, breaking-раздел |
| [`TASK-feat-unified-profile-command-contract.todo.md`](../../../../todo/done/TASK-feat-unified-profile-command-contract.todo.md) | оформление осознанного отступления от Must Have |
| [`.make-check.json`](../../../../.make-check.json) | маркер локального прогона |

Правок вне скоупа не обнаружено (см. §6, O-7 — только про порядок финализации). `codex-bridge`, PHAR-упаковка и формат `session.json` не затронуты.

## 3. Фактические прогоны

| Команда | Результат | Сжатый вывод |
| :--- | :--- | :--- |
| `vendor/bin/phpunit --filter WatchSubagentScriptTest` | ✅ | `OK (47 tests, 280 assertions)` (00:47) |
| `vendor/bin/phpunit tests/Unit/Infrastructure/Service/AgentRunner` | ✅ | `OK (71 tests, 157 assertions)` |
| `vendor/bin/phpunit` (оба `PromptFormatterServiceTest` + `ProfileContractEquivalenceTest`) | ✅ | `OK (33 tests, 141 assertions)` |
| `vendor/bin/psalm --no-cache` (4 изменённых файла `src/`) | ✅ | `No errors found!` |
| `vendor/bin/phpcs` (5 изменённых файлов `src/`) | ✅ | без замечаний |
| `vendor/bin/validate-language` | ⚠ предсуществующие | 20 файлов `docs/releases/*` сверх порога (warning mode); по изменённым файлам — чисто |
| `bash -n watch-subagent.sh` | ✅ | синтаксис валиден |
| `make check` целиком | ⛔ не запускался осознанно | перезаписал бы проверяемый маркер `.make-check.json` (см. B-2) |
| `bin/console agent:run -r team_lead_alex -t …` (живой прогон, PATH без `pi`/`codex`) | 🔴 | `[ERROR] У роли "team_lead_alex" нет командного профиля…`, exit 1 — см. CR-1 |

## 4. Проверка RV-F по пунктам

### 4.1. (1) Полнота удаления fallback

**Bash — чисто.** Поиск по всем потребителям: `PROFILE_VERBATIM`, `RUNNER_EXPLICIT`/`PROVIDER_EXPLICIT`/`MODEL_EXPLICIT`/`REASONING_EXPLICIT`, `PROVIDER_CLI_EXPLICIT`, `WATCH_CODEX_EPHEMERAL`, `LAST_MESSAGE_FILE`, `case "$RUNNER"` с шаблонами — **не осталось ни одного вхождения**. Env `RUNNER/PROVIDER/MODEL/REASONING` не читаются нигде (`RUNNER`/`PROVIDER`/`MODEL`/`REASONING` инициализируются только из `PROFILE_*`, строки 537–540). Единственные упоминания «fallback» в скрипте — пояснения об удалении и `sha256sum fallback — shasum` (не относится к теме).

**Bash — нет и «теневых переключений»:** `build_runner_command()` больше не имеет ветвлений по раннеру, всегда исполняется `PROFILE_COMMAND`; `RUNNER_CMD` пустым быть не может, т.к. пустой профиль отсекается раньше. `apply_proxy_env_defaults()` к команде отношения не имеет.

**PHP — fail-fast вместо дефолта:** все три точки (`PiAgentRunnerService::buildCommand`, `CodexAgentRunnerService::buildCommand`, оба `PromptFormatterService::buildAgentInvocation`) больше не подменяют пустую команду шаблоном. Grep по `'pi'`/`'codex'`/`--mode`/`danger-full-access` в `src/` не находит ни одного оставшегося hardcoded-шаблона команды.

**PHP — остаток найден:** инъекция `--model` из запроса в непустую команду профиля жива в `PiAgentRunnerService` и в обоих `PromptFormatterService` (см. CR-2). Это не «дефолт», но это переопределение в обход профиля — прямо то, что решение владельца объявляет удалённым.

**Env-пути PHP:** `getenv`/`$_ENV` в `apps/console/src`, `ChainDefinition`, `ChainExecution`, `AgentRunner` используются только для прокси/моста/таймаутов — env-переопределений команды нет.

### 4.2. (2) Корректность fail-fast

Воспроизведено на песочнице (фейковый `pi`, свой `chains.yaml`):

| Сценарий | Сообщение | exit |
| :--- | :--- | :--- |
| роль без профиля | `Ошибка: у роли 'pi_role' нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml` | 1 |
| нет `chains.yaml` | `Ошибка: конфигурация ролей не найдена: … — командный профиль роли 'pi_role' недоступен` | 1 |
| битый YAML | `Unable to parse "…": Malformed inline YAML string at line 2.` | 1 |
| несовпадение `--runner` | `Ошибка: профиль роли 'pi_role' использует раннер 'pi', передан --runner 'codex'; профиль — единственный источник истины` | 1 |
| `--provider` при отсутствии в профиле | `Ошибка: --provider 'zai' не совпадает с командным профилем роли 'pi_role' (''); … измените командный профиль` | 1 |

- Роль в сообщении присутствует везде; подсказка «что делать» — в 4 из 5 случаев.
- Exit-код единообразный (1); внутренний `exit(2)` PHP-хелпера корректно отображается на `exit 1` через `|| exit 1`.
- Fail-fast происходит **до** старта агента и **до** создания run-каталога (тесты `assertFileDoesNotExist($this->runnerCaptureFile)` это закрепляют).
- Замечание: два новых сообщения (недоступный autoload/битый YAML) — на английском, остальные на русском (O-2).

### 4.3. (3) Проверки согласованности

- Покрыты все четыре флага, сверка идёт с извлечёнными из профиля метаданными, «обе стороны» (значение из CLI и значение из профиля) выводятся в сообщение.
- Ложных срабатываний при совпадении нет: живая песочница — `--provider zai` при профиле `--provider zai` → exit 0, argv без изменений; `--provider zai --model pm --reasoning high` → exit 0.
- Отсутствие флага — no-op (`[[ -n "$*_CLI" ]]`), значения из env больше не подставляются.
- Извлечение метаданных устойчиво к равноправным формам: `--model X` и `--model=X`, `--thinking`/`--reasoning`, codex `-c model_reasoning_effort="xhigh"` (кавычки снимаются), `extractOption` не падает на последнем элементе.
- Ложных ошибок при «профиль не содержит модель/провайдера, а флаг не передан» нет (проверка пропускается).

### 4.4. (4) Тесты

- Тестов в `WatchSubagentScriptTest` стало 47 против 49 в базе: удалены 12 fallback-специфичных, добавлены 10 новых; все удалённые удалены вместе с удалённой веткой кода.
- Новое покрытие по заявленным кейсам: пустой профиль (`emptyProfileFailsFastWithValidationError`), mismatch `--runner`/`--model`/`--reasoning`/`--provider` (в т.ч. generic-профиль), совпадение (`cliOverridesMatchingProfileRunSuccessfully`, `explicitRunnerMatchingRoleCommandProfileRunsProfileVerbatim`), env не влияет (`envRunnerModelProviderAndReasoningDoNotInfluenceCommand`), config-линт слотов (`everyHostRoleProfileContainsRoleInjectionSlot`), PHP fail-fast ×4 (`buildCommandThrowsWhenCommandIsEmpty` ×2, `buildAgentInvocationThrowsWhenCommandIsEmpty` ×2).
- **Фикстуры не ослаблены:** `setUp()` и helper `runScript()` в диффе не менялись; тесты, полагавшиеся на дефолт, получили явные команды (`command: ['pi', '--mode', 'json', '-p']`, `['codex', 'exec', '--json']`), а не заглушки; `runLogKeepsFullRunnerCmdWhenPromptGoesThroughStdin` усилен (`assertStringNotContainsString` на промпт в логе).
- Config-линт честен: резолвит `command_profile`/`command`/`commands_by_complexity` и требует слот инъекции роли в каждом профиле хоста (`config/chains.yaml` — все 10 ролей проходят).
- **Пробелы:** нет теста на совпадение `--provider` (O-1); нет тестов на новые fail-fast ветки `load_role_profile` (O-3); нет интеграционного теста `agent:run` — `RunCommandTest` подменяет `RunAgentServiceInterface` заглушкой и дефект CR-1 не видит.

### 4.5. (5) Документация

- `README.md`, `SKILL.md`, `docs/guide/roles.md`, `docs/guide/codex.md`, `CHANGELOG.md` переписаны согласованно: «два режима» → «единый путь», таблица параметров, env-секции, breaking-раздел, версия контракта `v2` (заодно исправлено расхождение README «v1» против шапки скрипта `CONTRACT: v2`).
- Env-таблицы честные: строки `RUNNER/PROVIDER/MODEL/REASONING` и `WATCH_CODEX_EPHEMERAL` удалены из таблиц, вместо них — явные блоки «больше не читаются»; в таблице параметров прямо указано, что `--provider`/`--model` дают ошибку, если значения в профиле нет.
- `validate-language` по изменённым файлам — чисто.
- **Расхождения:** `docs/guide/cli.md` (§`agent:run`), `docs/guide/troubleshooting.md:371`, `docs/guide/chains.md:173`, `docs/guide/extension.md:535` продолжают описывать `agent:run` как рабочий путь (CR-1). `todo/backlog/TASK-feat-runner-provider-fallback.todo.md:31` описывает «текущее поведение» через CLI-override, который теперь невозможен (O-4).

### 4.6. (6) Границы scope

Диф — ровно заявленный: скрипт навыка, 5 PHP-файлов (`src/`), 4 тестовых файла, 5 документов, файл задачи, маркер. Ничего из `Out`-списка постановки (codex-bridge, PHAR, `session.json`) не затронуто. Единственное расширение радиуса поражения — `agent:run` (CR-1), оно не заявлено ни в задаче, ни в `CHANGELOG`.

## 5. Запросы на изменение

### 🔴 CR-1 (блокирующий). `agent:run` перестал работать и врёт про причину

**Файлы и строки:**

- [`src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommandHandler.php:31-45`](../../../../src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommandHandler.php) — `ChainRunRequestVo` создаётся **без** `command`; роль в `config/chains.yaml` не читается вообще;
- [`src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php:124-130`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php) и [`CodexAgentRunnerService.php:84-90`](../../../../src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php) — пустая команда теперь бросает исключение;
- [`apps/console/src/Module/Orchestrator/Command/RunCommand.php:46-47,118-127`](../../../../apps/console/src/Module/Orchestrator/Command/RunCommand.php) — нет опции для передачи команды, `--runner` по умолчанию `pi`;
- [`docs/guide/cli.md:134-170`](../../../../docs/guide/cli.md), [`docs/guide/troubleshooting.md:371`](../../../../docs/guide/troubleshooting.md), [`docs/guide/chains.md:173`](../../../../docs/guide/chains.md), [`docs/guide/extension.md:535`](../../../../docs/guide/extension.md) — команда документирована как рабочая, в troubleshooting — как диагностический шаг, в extension — как способ проверить новую роль;
- [`tests/Unit/Console/Module/Orchestrator/Command/RunCommandTest.php`](../../../../tests/Unit/Console/Module/Orchestrator/Command/RunCommandTest.php) — единственный тест команды подменяет `RunAgentServiceInterface` заглушкой, поэтому зелёный.

**Воспроизведение** (роль `team_lead_alex` **имеет** `command_profile: glm_flash_high`; PATH ограничен, чтобы исключить реальный запуск агента):

```text
$ PATH=/usr/bin:/bin php bin/console agent:run -r team_lead_alex -t "probe"
 🤖 Running agent: team_lead_alex @ pi
 [ERROR] У роли "team_lead_alex" нет командного профиля — задайте
         command_profile/commands_by_complexity в config/chains.yaml.
exit=1
```

То же с `--runner codex`. До правки эти вызовы работали за счёт удалённых hidden defaults (`['pi','--mode','json','-p']` и codex-шаблона) — это подтверждается удалённым тестом `buildCommandUsesDefaultWhenCommandIsEmpty`.

**Почему это дефект, а не следствие решения:**

1. Сообщение отправляет править `config/chains.yaml`, но `agent:run` его не читает — подсказка неисполнима, диагностика ложная (а диагностичность сообщений — требование владельца к fail-fast).
2. Решение владельца сформулировано про роли без командного профиля у **двух потребителей** (`watch-subagent.sh` и PHP-оркестратор цепочек); `agent:run` — третья поверхность, у которой нет канала поставки профиля. Её поломка — незаявленное расширение scope: ни в файле задачи, ни в `CHANGELOG` `agent:run` не упомянут.
3. Инструмент используется людьми и документацией (в т.ч. как единственный «рабочий путь с прокси-мостом» из ретро 2026-06-30/07-01) — молчаливая поломка стоит дорого.

**Что сделать (одно из двух, до merge):**

- **(A) Паритет с `agent:orchestrate`:** резолвить команду роли из `config/chains.yaml` (`command_profile`/`command`/`commands_by_complexity` с учётом `--complexity`) в пути `agent:run` — тогда профиль остаётся единственным источником истины и команда снова работает.
- **(B) Явная отмена:** если `agent:run` выводится из контракта — отдельным решением: диагностическое сообщение, специфичное для этого пути («`agent:run` не использует командные профили; используйте `agent:orchestrate`»), правка `docs/guide/cli.md`, `troubleshooting.md:371`, `chains.md:173`, `extension.md:535`, запись в `CHANGELOG` (breaking) и тест, закрепляющий новое поведение.

В любом варианте обязателен тест, который проходит через реальный раннер (интеграционный, с фейковым `pi`/`codex` в PATH), а не через заглушку `RunAgentServiceInterface`.

### 🟡 CR-2 (важный). Остаточная инъекция `--model` в обход профиля на PHP-стороне

**Файлы и строки:**

- [`src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php:179-182`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php) — `--model` из запроса дописывается в команду профиля, если в ней нет `--model`;
- [`src/Module/ChainExecution/Infrastructure/Service/Chain/PromptFormatterService.php:132-135`](../../../../src/Module/ChainExecution/Infrastructure/Service/Chain/PromptFormatterService.php) и [`src/Module/DynamicLoop/Infrastructure/Service/PromptFormatterService.php:167-170`](../../../../src/Module/DynamicLoop/Infrastructure/Service/PromptFormatterService.php) — `--model` дописывается **без** проверки наличия флага в профиле (при совпадении в строке вызова получаются два `--model`: `<из профиля> … --model <из запроса>`).

**Суть:** у codex-раннера инъекцию убрали (и закрепили тестом `buildCommandDoesNotInjectRequestModelIntoExplicitCommand`), у pi — оставили, а тест `buildCommandAddsModelWhenProvided` продолжает закреплять старое поведение. Итог: один и тот же шаг цепочки с `model:` даёт «модель из шага победила» на pi и «шаг молча проигнорирован» на codex; строка `invocation` в отчётах/сессии расходится с фактическим argv.

**Что сделать:** привести к одному контракту — либо убрать инъекцию во всех трёх местах (профиль единственный источник, `model` шага становится недействительным — тогда это правка документации и, при необходимости, задача техдолга), либо оставить и оформить явно: тесты на оба раннера, ветка предупреждения при расхождении (по аналогии с bash-проверками) и строка в `CHANGELOG`. Молчаливая асимметрия — худший из трёх вариантов.

## 6. Наблюдения без блокировки

| № | Место | Наблюдение | Рекомендация |
| :--- | :--- | :--- | :--- |
| O-1 | [`WatchSubagentScriptTest.php`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php) | Позитивный кейс `--provider` не покрыт тестом (mismatch покрыт дважды). Проверено вручную в песочнице: `--provider zai` при профиле `--provider zai` → exit 0, argv дословный. | Добавить один тест на совпадение (pi-профиль, `--provider zai`) — 5 строк. |
| O-2 | [`watch-subagent.sh:301-312`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) | Новые сообщения о битом YAML и недоступном autoload — на английском, остальные сообщения скрипта на русском; раньше эти ветки были невидимы (`exit 0`). | Привести к русскому стилю остальных ошибок. |
| O-3 | [`watch-subagent.sh:263-275`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) | Новые fail-fast ветки `load_role_profile` (нет `chains.yaml`, нет `php` в PATH, битый YAML, недоступный autoload) не покрыты тестами; для проектов-потребителей без `chains.yaml` это новое breaking-поведение. | Добавить тесты на «нет конфига» и «битый YAML»; при желании — строку в breaking-раздел `CHANGELOG` про отсутствующий `config/chains.yaml`. |
| O-4 | [`todo/backlog/TASK-feat-runner-provider-fallback.todo.md:31`](../../../../todo/backlog/TASK-feat-runner-provider-fallback.todo.md) | Раздел «Текущее поведение» описывает ручной override `--runner pi --provider zai --model …`, который теперь завершается ошибкой; план задачи опирается на несуществующий механизм. | Обновить формулировку (override — только правкой профиля) при следующем касании задачи. |
| O-5 | [`watch-subagent.sh:549-556`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) | Сообщение `--provider` при отсутствии провайдера в профиле печатает `('')`; сообщение `--runner` — единственное без подсказки «измените командный профиль». | Полировка текста: «в профиле провайдер не задан» вместо `('')`; добавить подсказку в `--runner`. |
| O-6 | [`watch-subagent.sh:44`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) | В блоке «Параметры» осталось `--runner <pi|codex>`, хотя по контракту раннер — любой CLI из профиля (проверка согласованности принимает любое совпадающее значение). | Заменить на `<runner>` с пояснением. |
| O-7 | [`watch-subagent.sh:1064-1069`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) | В `RUN SUMMARY` для codex пишется константа `codex_rollout_dir=~/.codex/sessions (per-profile flags)` — она не выводится из профиля и врёт, если профиль задаёт `--ephemeral`; тестом не закреплена. | Либо убрать строку, либо писать нейтрально (`codex_flags=per-profile`). |

## 7. Что проверено и в порядке

- Удаление fallback в bash — полное, без «мёртвых» переменных и веток; `set -u` не спотыкается (`RUNNER`/`PROVIDER`/`MODEL`/`REASONING` инициализируются из профиля до первого использования).
- Fail-fast у обоих потребителей симметричен по тексту («у роли X нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml») и по точке срабатывания (до старта процесса).
- Проверки согласованности не дают ложных ошибок при совпадении и при отсутствии флага — проверено песочницей и тестами.
- Порядок «fail-fast → валидатор pi-профиля» логичен: предупреждение о `--mode json -p` печатается только для реально исполняемого профиля.
- Config-линт хоста зелёный: все роли и все их профили несут `@system-prompt`/`@append-system-prompt` — миграция конфигурации действительно не требовалась.
- Тесты не ослаблены; `.make-check.json` и файл задачи — штатные артефакты; осознанное отступление от Must Have оформлено в разделе 9 файла задачи (запись 2026-12-01) с причиной и решением владельца — по правилам [функционального ревью](../../../../docs/guide/review-functional.md) это принятое решение, а не отклонение.
- `CHANGELOG` раздел «Changed (breaking)» описывает ровно то, что изменилось, включая удаление `WATCH_CODEX_EPHEMERAL` и переход флагов в проверки согласованности.

## 8. Допущения и ограничения

1. Ревью — по `git diff` рабочего дерева на базе `c95e589b`; коммитов после базы нет, состав изменений принят как итоговый.
2. Полный `make check` не запускался: он перезаписал бы `.make-check.json`, который в этом PR и является проверяемым артефактом (маркер). Вместо него — целевые прогоны (§3).
3. `agent:run` проверялся живым запуском с урезанным PATH, чтобы исключить реальный вызов агента; вывод команды приведён дословно.
4. Поведение «до правки» для `agent:run` восстановлено по коду базы (`c95e589b`, ветка `$command === []` → шаблон) и по удалённому тесту — отдельный прогон на базе не выполнялся (потребовал бы правки рабочего дерева).
5. Секретов в диффе нет; значения прокси/токенов не выводились.

## 9. Готовность PR

- **B-1.** После CR-1/CR-2: перегенерировать `make check` и закоммитить `.make-check.json` **последним коммитом** PR (маркер обязан ссылаться на предыдущий коммит ветки).
- **B-2.** Текущий маркер в рабочем дереве ссылается на `c95e589b` (HEAD **без** этих правок, epoch 1796125656). Если закоммитить его как есть после кодового коммита, `bin/local-check-proof` упадёт: «Маркер ссылается на c95e589b, а последний кодовый коммит ветки — …». Прогон `make check` на финальном дереве обязателен (повторяющийся сценарий из ретро 2026-11-28 и 2026-11-29).

---

## 10. Верификационное ревью (доработка после Change Request)

**Дата:** 2026-12-01, 22:06 (+07)
**Предмет:** устранение CR-1 и CR-2 и наблюдений O-1, O-3, O-4, O-5, O-6, O-7 в ветке `task/unified-profile-command-contract` (незакоммиченное рабочее дерево на базе `c95e589b`, 35 изменённых файлов + 7 новых, включая этот отчёт). O-2 оставлено осознанно.
**Метод:** статическое сопоставление diff с постановкой и с прежними замечаниями, целевые и полные прогоны проверок, живой запуск `agent:run` с подставным `pi` в PATH. Код не правился.

### 10.1. Результат по замечаниям

| № | Замечание | Статус | Чем подтверждено |
| :--- | :--- | :--- | :--- |
| CR-1 | `agent:run` не резолвил командный профиль (вариант A владельца) | ✅ устранён | §10.2: код, живой прогон, интеграционный тест через реальный раннер-путь |
| CR-2 | Инъекция `--model` из запроса в обход профиля (`pi` + два форматтера) | ✅ устранён | §10.3: инъекция удалена, тесты переписаны с «adds model» на «does not inject» |
| O-1 | Нет позитивного кейса `--provider` | ✅ закрыт | [`WatchSubagentScriptTest::cliProviderMatchingProfileRunsProfileVerbatim()`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php) — exit 0, argv дословный |
| O-3 | Нет тестов fail-fast ветвей `load_role_profile` | ✅ закрыт в заказанном объёме | [`missingChainsConfigFailsFast()`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php), [`brokenYamlChainsConfigFailsFast()`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php). Ветви «нет `php` в PATH» и «недоступен autoload» по-прежнему без тестов (в заказ не входили) |
| O-4 | Устаревшее «текущее поведение» в backlog-задаче | ✅ закрыт | Комментарий 2026-12-01 в [`TASK-feat-runner-provider-fallback.todo.md`](../../../../todo/backlog/TASK-feat-runner-provider-fallback.todo.md) |
| O-5 | `('')` в сообщении `--provider`, нет подсказки в `--runner` | ✅ закрыт | [`watch-subagent.sh:543,548-565`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) + [`runnerMismatchMessageIncludesProfileHint()`](../../../../tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php) |
| O-6 | Usage с перечислением `<pi\|codex>` при контракте «любой CLI» | ✅ закрыт | [`watch-subagent.sh:44-45,190`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) — `--runner <runner>` |
| O-7 | Ложная константа `codex_rollout_dir` в RUN SUMMARY | ✅ закрыт | [`watch-subagent.sh:1078-1079`](../../../../docs/agents/skills/run-subagent/scripts/watch-subagent.sh) — `codex_flags=per-profile` + пояснение |
| O-2 | Английские сообщения о битом YAML/autoload | ⏸ оставлено осознанно | Решение исполнителя и тимлида; тест `brokenYamlChainsConfigFailsFast` фиксирует текущий текст `Unable to parse` |

### 10.2. CR-1 (вариант A «паритет с `agent:orchestrate`») — что проверено

**Путь резолва профиля (ACL, без обхода слоёв):**

```text
RunCommand (Presentation)
  └─ RunAgentCommand.complexity
       └─ RunAgentCommandHandler (ChainExecution.Application)
            └─ RoleProfileProviderInterface (ChainExecution.Domain)
                 └─ RoleProfileProviderService (ChainExecution.Integration)
                      └─ LoadRoleProfileQuery → LoadRoleProfileQueryHandler (ChainDefinition.Application)
                           └─ ChainLoaderInterface::loadRole() → YamlChainLoaderService (host config/chains.yaml)
                                └─ RoleConfigVo::resolveCommandByComplexity()
```

- `deptrac` — **0 нарушений**: Integration-сервис ходит в чужой Application через `QueryBus`, Domain-контракт ссылается только на свой VO ([`RoleProfileProviderInterface.php`](../../../../src/Module/ChainExecution/Domain/Service/ChainDefinition/RoleProfileProviderInterface.php)).
- Кэш ролей отделён от кэша цепочек, сбрасывается в `setYamlPath()`; `loadAll()` переиспользует тот же маппер ([`YamlChainLoaderService.php:95-130`](../../../../src/Module/ChainDefinition/Infrastructure/Service/Chain/YamlChainLoaderService.php)).
- [`RunAgentCommandHandler.php:40-57`](../../../../src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommandHandler.php): сначала резолв профиля, затем fail-fast при `null`/пустой команде, затем проверки согласованности, и только потом сборка запроса и запуск. Порядок исключает старт процесса при невалидном профиле.
- `--runner`/`--model` реализованы как проверки (совпало — no-op, расхождение — `InvalidArgumentException`), значения профиля попадают в текст ошибки; `--model` не доставляется в argv — только метаданные.
- Сборка запроса ([`buildRequest()`](../../../../src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommandHandler.php)) повторяет путь цепочек [`ExecuteAgentStepService`](../../../../src/Module/ChainExecution/Domain/Service/Static/ExecuteAgentStepService.php): `system_prompt_file` → `--system-prompt`, `prompt_file` → пара `--append-system-prompt`, таймаут роли приоритетнее CLI. Паритет подтверждён живым argv (ниже).
- `--complexity`/`--task-id` вынесены в общий [`TaskComplexityResolver`](../../../../apps/console/src/Module/Orchestrator/Service/TaskComplexityResolver.php): код извлечён из `OrchestrateCommand` без изменения поведения (тесты `OrchestrateCommandTest` + `OrchestrateCommandValidateConfigTest` — 35 шт. — зелёные), приоритет `--complexity` > файл задачи > C3, ошибки дают exit 1.

**Живой прогон `agent:run` с подставным `pi` в PATH** (реальный контейнер, реальная сборка argv, процесс агента — заглушка):

| Сценарий | Результат |
| :--- | :--- |
| `-r team_lead_alex -t probe` | exit 0; argv = `--mode json -p --provider zai --model glm-5.3-flash --thinking high --system-prompt config/prompts/subagent/base_system.md --append-system-prompt docs/agents/roles/team/team_lead_alex.ru.md <prompt>` — профиль `glm_flash_high`, дефект «нет командного профиля» не воспроизводится |
| `--runner codex` | exit 1, «использует раннер 'pi', передан --runner 'codex' … измените командный профиль» |
| `-m claude-4` | exit 1, «--model 'claude-4' не совпадает … ('glm-5.3-flash')» |
| `-m glm-5.3-flash` | exit 0, в argv ровно один `--model` (из профиля) |
| `-r no_such_role` | exit 1, «У роли "no_such_role" нет командного профиля — задайте … config/chains.yaml» |
| `-r code_reviewer_backend_puaro --complexity C5` | exit 0, argv из отклонения `qwen_max_xhigh` (`--provider qwen-token-plan-individual --model qwen4-max`) |
| `--task-id TASK-feat-unified-profile-command-contract` | exit 0, complexity C3 из файла задачи |
| `--complexity C9` / неизвестный `--task-id` | exit 1 с внятным сообщением |

**Тест через реальный раннер-путь (ключевой аргумент прошлого ревью):**

- [`AgentRunCommandProfileIntegrationTest`](../../../../tests/Integration/Console/AgentRunCommandProfileIntegrationTest.php) собирает argv реальным `PiAgentRunnerService::buildCommand()`: подменён **только финальный запуск процесса** (обёртка раннера), всё остальное — реальные классы: `RunCommand` → `RunAgentCommandHandler` → `RunAgentCommandHandler` AgentRunner-модуля → `AgentDtoMapper` → реестр раннеров; резолв профиля — реальные `RoleProfileProviderService` → `LoadRoleProfileQueryHandler` → `YamlChainLoaderService` на реальном `config/chains.yaml`.
- Тест падал бы ровно на дефекте CR-1: он утверждает непустую команду и префикс профиля `pi --mode json -p --provider zai --model glm-5.3-flash --thinking high`, наличие `--system-prompt`/`--append-system-prompt` с существующими файлами, ровно один `--model` и позиционный промпт в конце. Негативные кейсы (mismatch `--runner`, mismatch `--model`, роль без профиля) проверяют fail-fast **до** старта агента (`builtArgv === []`).
- Ограничение: контейнер Symfony в тесте не поднимается (ручная проводка), поэтому DI-алиасы тестом не покрыты. Компенсировано живым прогоном через `bin/console` (таблица выше) — проводка `RoleProfileProviderInterface → …Service` и `TaskComplexityResolver` в контейнере проверена.
- [`RunCommandTest`](../../../../tests/Unit/Console/Module/Orchestrator/Command/RunCommandTest.php) больше не ложно-зелёный: он работает на **реальном** `RunAgentCommandHandler`; стаб — только `RoleProfileProviderInterface` и раннер. Ключевые успешные кейсы утверждают `getCommand() === PROFILE_COMMAND` и `getRunnerName() === 'pi'`, поэтому игнорирование профиля обработчиком тест не пройдёт. Добавлены кейсы: расхождение `--runner`/`--model`, роль без профиля, `--complexity` C3/C1, `--task-id`, невалидная сложность.

**Вывод по CR-1:** дефект устранён по варианту A; сообщение об ошибке теперь исполнено (handler действительно читает `config/chains.yaml`); поведение задокументировано в [`cli.md`](../../../../docs/guide/cli.md), [`troubleshooting.md`](../../../../docs/guide/troubleshooting.md), [`chains.md`](../../../../docs/guide/chains.md), [`extension.md`](../../../../docs/guide/extension.md) и `CHANGELOG`.

### 10.3. CR-2 — инъекция `--model` удалена

- [`PiAgentRunnerService::buildCommand()`](../../../../src/Module/AgentRunner/Infrastructure/Service/Pi/PiAgentRunnerService.php) — блок инъекции заменён комментарием-контрактом; `--model` в argv появляется только из профиля.
- [`PromptFormatterService` (ChainExecution)](../../../../src/Module/ChainExecution/Infrastructure/Service/Chain/PromptFormatterService.php) и [`PromptFormatterService` (DynamicLoop)](../../../../src/Module/DynamicLoop/Infrastructure/Service/PromptFormatterService.php) — инъекция удалена; строка вызова соответствует фактическому argv.
- Сквозной `grep` по `src/` и `apps/console/src`: `--model` остался только в проверке согласованности [`RunAgentCommandHandler`](../../../../src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommandHandler.php) (извлечение значения из профиля). Инъекций нет.
- Тесты переписаны, а не удалены: [`PiAgentRunnerTest::buildCommandDoesNotInjectRequestModelIntoExplicitCommand()`](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Pi/PiAgentRunnerTest.php), [`PromptFormatterServiceTest::buildAgentInvocationDoesNotInjectRequestModel()`](../../../../tests/Unit/Infrastructure/Service/Chain/PromptFormatterServiceTest.php), одноимённый тест DynamicLoop, codex-паритет — [`CodexAgentRunnerTest`](../../../../tests/Unit/Infrastructure/Service/AgentRunner/Codex/CodexAgentRunnerTest.php). Каждый утверждает отсутствие модели запроса и ровно один `--model` из профиля.

### 10.4. Ограничения проверки

1. Diff — незакоммиченное рабочее дерево на базе `c95e589b`; состав принят как итоговый (коммитов доработки нет).
2. Полный `make check` не запускался: он перезапишет маркер `.make-check.json`, который сам является проверяемым артефактом (см. §9, B-1/B-2). Вместо него — покомпонентные цели и полный `phpunit`.
3. Живой `agent:run` проверялся с подставным `pi` в PATH: реальный вызов модели не выполнялся (стоимость/лимиты).
4. Наблюдение N-2 (имя раннера) проверено отдельным одноразовым скриптом на реальном `RunAgentCommandHandler` с профилем, начинающимся с абсолютного пути; скрипт удалён, код репозитория не менялся.

### 10.5. Замечания доработки, не блокирующие merge (N-1…N-5)

| № | Место | Наблюдение | Рекомендация |
| :--- | :--- | :--- | :--- |
| N-1 | [`TaskComplexityResolver.php`](../../../../apps/console/src/Module/Orchestrator/Service/TaskComplexityResolver.php) | Класс лежит в каталоге `Service/`, но не является сервисом по конвенции: `phpcs` (снифф coding-standard «Service») требует имя `*Service` и интерфейс. `make phpcs` сканирует только `src/`, поэтому гейт зелёный — соглашение в `apps/console` не проверяется автоматически. | Переименовать в `TaskComplexityResolverService` + интерфейс (по образцу `InstallBecomeRoleService`) либо вынести из `Service/`. Правка косметическая, но конвенция — источник истины |
| N-2 | [`RunAgentCommandHandler.php:53`](../../../../src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommandHandler.php) | `runnerName` берётся как `command[0]` без `basename()`, тогда как путь цепочек и `watch-subagent.sh` применяют `basename()` (`ExecuteAgentStepService::extractRunnerNameFromCommand()`). Для профиля с абсолютным путём (`/usr/local/bin/pi`) `agent:run` передаст в реестр `/usr/local/bin/pi` → `RunnerNotFoundException`, а `agent:orchestrate` сработает. Проверено скриптом: `runnerName = /usr/local/bin/pi` против `pi` в цепочном пути. Хост-конфиг использует короткое `pi`, поэтому сейчас не проявляется. | Привести к `basename()` (одна строка) — полный паритет с цепочным путём и bash |
| N-3 | [`RunAgentCommandHandler.php:169`](../../../../src/Module/ChainExecution/Application/UseCase/Command/RunAgent/RunAgentCommandHandler.php), [`CHANGELOG.md:43`](../../../../CHANGELOG.md) | Таймаут роли из `chains.yaml` теперь приоритетнее CLI `--timeout` (паритет с цепочками), но `CHANGELOG` утверждает, что `--timeout` «работает как прежде», а `cli.md` приоритет не описывает. В хост-конфиге ни одна роль `timeout` не задаёт — фактического изменения поведения нет. | Дописать приоритет в `cli.md` и уточнить формулировку `CHANGELOG` |
| N-4 | [`cli.md:172-190`](../../../../docs/guide/cli.md), [`chains.md:173`](../../../../docs/guide/chains.md), [`troubleshooting.md:371`](../../../../docs/guide/troubleshooting.md), [`extension.md:535`](../../../../docs/guide/extension.md) | Примеры используют роли, которых нет в `config/chains.yaml`: `system_analyst`, `backend_developer`, `data_engineer`. После fail-fast такие команды из документации сразу завершаются ошибкой «нет командного профиля» — примеры не воспроизводимы копипастом. | Заменить на реальные роли (`system_analyst_sherlock`, `backend_developer_levsha`, `team_lead_alex`) |
| N-5 | [`roles.md:120,128,200`](../../../../docs/guide/roles.md) | Страница контракта по-прежнему говорит про «обоих исполнителей» и перечисляет только `watch-subagent.sh` + `agent:orchestrate`; `agent:run` стал третьим потребителем `commands_by_complexity`/`--complexity`/`--task-id`. | Дополнить перечисление потребителей контракта |

Ни одно из N-1…N-5 не влияет на корректность и безопасность доработки; N-1 — единственное, что стоит закрыть до merge (переименование) либо оформить задачей техдолга.

### 10.6. Прогоны

| Команда | Результат | Сжатый вывод |
| :--- | :--- | :--- |
| `vendor/bin/phpunit` (полный) | ✅ | `OK, but some tests were skipped! Tests: 1869, Assertions: 5875, Skipped: 2` (2:13) — 2 штатных environment-skip существующих интеграционных тестов; в затронутых наборах пропусков нет |
| `vendor/bin/phpunit AgentRunCommandProfileIntegrationTest RunCommandTest RunAgentCommandHandlerTest` | ✅ | `OK (39 tests, 132 assertions)` |
| `vendor/bin/phpunit tests/Unit/Infrastructure/Service/AgentRunner + оба PromptFormatterServiceTest` | ✅ | `OK (275 tests, 693 assertions)` |
| `vendor/bin/phpunit WatchSubagentScriptTest` | ✅ | `OK (51 tests, 296 assertions)` (было 47; +1 O-1, +2 O-3, +1 O-5) |
| `vendor/bin/phpunit OrchestrateCommandTest + OrchestrateCommandValidateConfigTest` | ✅ | `OK (35 tests, 96 assertions)` |
| `vendor/bin/psalm` (полный проект) | ✅ | `No errors found!` (173 info-замечания — вне ошибок). Пофайловый прогон даёт 2 `RedundantCast` на `(bool) $input->getOption(...)` — артефакт пофайлового анализа, полный прогон чист |
| `make phpcs` (`src/`) | ✅ | `PHPCS: OK` |
| `vendor/bin/deptrac analyse` | ✅ | `Violations 0`, `Uncovered 214`, `Allowed 1765` |
| `vendor/bin/phpmd analyze src` | ✅ | exit 0, без нарушений |
| `make md-links` | ✅ | `All internal links valid` (444 файла) |
| `vendor/bin/validate-language` | ⚠ предсуществующие | 20 файлов `docs/releases/*` сверх порога (warning mode); по изменённым файлам — чисто |
| `phpcs` по новому файлу в `apps/console` | ⚠ | 1 нарушение конвенции «Service» → N-1 (в `make phpcs` каталог не входит) |

### 10.7. Подтверждение по `docs/guide/cli.md:25-26`

Дефект **предсуществующий и вне текущего PR**:

1. Строки таблицы `--runner` (сокращение `-r`, «Движок запуска агента», по умолчанию `pi`) и `--model` (сокращение `-m`, «Модель LLM») присутствуют в таблице `agent:orchestrate` уже в `main` (`git show main:docs/guide/cli.md`) — они пришли коммитом `0e154d17 docs(guide): add CLI commands reference`.
2. В [`OrchestrateCommand::configure()`](../../../../apps/console/src/Module/Orchestrator/Command/OrchestrateCommand.php) таких опций нет: `addOption()` объявляет `--chain`, `--working-dir`, `--dry-run`, `--timeout`, `--topic`, `--max-rounds`, `--facilitator`, `--participants`, `--resume`, `--no-audit-log`, `--report-format`, `--report-file`, `--no-context-files`, `--validate-config`, `--config`, `--max-time`, `--task-id`, `--complexity`.
3. Diff текущего PR по `cli.md` трогает только строки 90, 133 и 143 (раздел `validate:connectivity` и раздел `agent:run`), таблицу `agent:orchestrate` не касается.

Вывод: подтверждаю — это отдельный дефект документации, к текущему PR не относится; правится отдельной docs-правкой (удалить строки либо реализовать опции).

### 10.8. Вердикт

**Одобрено (Approved).** CR-1 и CR-2 устранены, наблюдения O-1, O-3, O-4, O-5, O-6, O-7 закрыты, O-2 оставлено осознанно и зафиксировано. Блокирующих и важных замечаний не осталось.

Остаток: N-1…N-5 — не блокируют merge. N-1 (переименование `TaskComplexityResolver` → `TaskComplexityResolverService` + интерфейс) рекомендую закрыть до merge или отдельной задачей техдолга; N-2 (basename для имени раннера) — кандидат в ту же задачу, если требуется полный паритет с `agent:orchestrate` на профилях с абсолютными путями.

Перед merge остаются в силе организационные пункты §9: `make check` на финальном дереве и `.make-check.json` **последним коммитом** PR (B-1/B-2).