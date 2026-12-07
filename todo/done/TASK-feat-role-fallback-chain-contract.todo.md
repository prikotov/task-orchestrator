---
type: feat
created: 2026-12-07 12:17:46 (1796645866)
due: 
started: 2026-12-07 12:41:01 (1796647261)
completed: 2026-12-07 16:27:52 (1796660872)
cancelled: 
value: V2
complexity: C2
priority: P3
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Тимлид Алекс (pi@glm-5.4~high)
assignee: Бэкендер Левша (pi)
consultants: ["Архитектор Гэндальф (pi)", "Бэкендер Левша (pi)", "Тестировщик Бэка Хаус (pi)"]
reviewer: 
approver: 
informed: []
branch: task/role-fallback-chain-contract
pr: https://github.com/prikotov/task-orchestrator/pull/558
status: done
---

# TASK-feat-role-fallback-chain-contract: Контракт цепочки профилей роли: fallback.profiles и конверт TO_PROFILE_CHAIN_V1

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- У сабагента (вспомогательного AI-исполнителя) можно настроить только одну команду запуска: когда поставщик модели отказывает, шаг конвейера встаёт, и человек вручную подбирает замену. Нужен механизм резервных команд — «как хосты в строке подключения»: основная, а за ней список запасных.
- Сейчас невозможно передать сабагенту список запасных команд: его скрипт запуска получает ровно одну команду через жёсткий восьмистрочный контракт вывода, менять который нельзя (сломается всё существующее). Пока способ передачи не определён и не защищён тестами, разработчики повторов и резервного запуска сделают две разные схемы, которые разъедятся.
- В PHP-части конфигурации роль та же проблема в миниатюре: старое поле резерва хранит одну команду, а новые ключи конфигурации молча теряются при загрузке — опечатка в имени поля обнаружится только в самый неподходящий момент.

### Варианты или путь решения (Solution Sketch)
- Описать единое поле конфигурации роли `fallback.profiles` — упорядоченный список имён командных профилей из `config/chains.yaml` (общий для всех тиров сложности); старое поле `fallback.command` остаётся резервом из одной команды. Ошибочная конфигурация (дубликат, неизвестное имя, конфликт полей) отклоняется сразу, до запуска агента.
- Передавать список запасных команд в существующей седьмой строке вывода резолва роли — версионированным «конвертом» (упакованным форматом) `TO_PROFILE_CHAIN_V1`, не меняя ни число строк, ни их порядок: без резерва вывод остаётся прежним байт-в-байт, с резервом строка получает новое содержимое, которое bash-скрипт умеет отличить по префиксу.
- Научить bash-скрипт разбирать конверт и выбирать команду по индексу (основная = индекс 0); повреждённый или неизвестный формат — немедленная ошибка, без запуска.

### Ожидаемый результат (Expected Result)
- Роль с настроенным списком резервов резолвится в упорядоченную цепочку команд: сначала основная (по тиру сложности), затем запасные — и скрипт сабагента получает их все, не изменяя восьмистрочный контракт.
- Старые конфигурации без резерва работают и выглядят точно как раньше: существующие тесты-стражи контракта не меняются.
- Ошибки конфигурации (конфликт полей, дубликат, неизвестный профиль, совпадение резерва с основной командой) видны сразу при загрузке с понятным сообщением — до того, как агент потратит токены.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story или Job Story)
> **Job Story:** Когда поставщик модели сабагента отказывает (например, исчерпана квота), я хочу, чтобы у роли был заранее заданный список запасных командных профилей, и чтобы сабагент гарантированно получал этот список без изменения работающего контракта вывода, чтобы следующие задачи цепочки (повторы и резервный запуск) опирались на один проверенный контракт, а не на две несовместимые схемы.

### Цель по SMART (Goal)
- **S (конкретно):** в `config/chains.yaml` введено поле `roles.<role>.fallback.profiles` (упорядоченный список имён из `command_profiles`, уровень роли, общий для всех тиров сложности) с правилами fail-fast (отказ до запуска агента) и поддержкой legacy `fallback.command` как singleton-резерва (одна запасная команда); в выводе `load_role_profile()` строка 7 при наличии резерва содержит base64 конверта `TO_PROFILE_CHAIN_V1:{json}` (элементы: `name`, `runner`, `provider`, `model`, `reasoning`, `command_b64`; основная команда — элемент 0); bash-скрипт декодирует конверт и выбирает профиль по индексу (`select_profile_command`).
- **M (измеримо):** `ProfileContractEquivalenceTest` подтверждает совпадение argv (списка аргументов команды) каждого профиля цепочки у bash и PHP и неизменность old-config сценария (без резерва); `WatchSubagentScriptTest` — конфликт полей `command`+`profiles`, повреждённый конверт, singleton legacy; unit-тесты маппера и объекта-значения — зелёные; все существующие сценарии каталога проходят без правок.
- **A (достижимо):** прецеденты уже есть — `parseFallbackConfig()`/`FallbackConfigVo` (одиночный резерв PHP-стороны), стражи контракта `ProfileContractEquivalenceTest` и `WatchSubagentScriptTest`; разбор ошибок YAML и резолв профилей реализованы.
- **R (релевантно):** фундамент цепочки из трёх задач (`TASK-feat-role-fallback-chain-contract` → `TASK-feat-watch-subagent-transient-retry` → `TASK-feat-runner-provider-fallback`): без зафиксированного контракта повторы и резервный запуск не сходятся между собой; инциденты 2026-06-17 и 2026-12-06 — прямой следственный интерес.
- **T (ограничено):** первый PR цепочки из трёх PR (выполняется первым, от актуального `main`, без stacked PR); примеры конфигурации не используют провайдер `qwen-token-plan-individual` до 2026-12-09.

## 2. Контекст и Границы (Context and Scope)

*   **Где делаем:**
    *   `config/chains.yaml` — новое поле `roles.<role>.fallback.profiles` и его схема (примеры конфигурации — только на доступных провайдерах, не `qwen-token-plan-individual`).
    *   `src/Module/ChainDefinition/Infrastructure/Mapper/Chain/YamlRoleConfigMapper.php` (`parseFallbackConfig`) — резолв имён профилей и валидация резерва.
    *   `src/Module/ChainDefinition/Domain/ValueObject/FallbackConfigVo.php` — упорядоченный список команд; `src/Module/ChainDefinition/Domain/ValueObject/RoleConfigVo.php` — только PHPDoc.
    *   PHP-фрагмент `load_role_profile()` в `docs/agents/skills/run-subagent/scripts/watch-subagent.sh` (~стр. 254) — формирование цепочки в строке 7; bash-часть: `apply_role_profile_defaults()` (~стр. 499) и новый выбор профиля по индексу.
    *   Тесты: `tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php`, `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` (стражи контракта), `tests/Unit/Infrastructure/Mapper/Chain/YamlRoleConfigMapperTest.php`, `tests/Unit/Infrastructure/Service/Chain/YamlChainLoaderTest.php`, `tests/Unit/Domain/ValueObject/` (новый тест `FallbackConfigVo`).
*   **Текущее поведение:** роль резолвится в единственную команду профиля; строка 7 — base64 NUL-разделённой (разделитель — нулевой байт) команды; PHP-сторона умеет хранить один резерв (`fallback.command`), `watch-subagent.sh` его не использует; неизвестные ключи в секции роли молча игнорируются маппером (новое поле без правки было бы потеряно).
*   **Прецеденты для переиспользования:** `parseFallbackConfig()` (одиночный резерв, синтаксис команды тот же, что у `command_profiles`); `FallbackConfigVo` (хранение команды `list<string>`); тесты `ProfileContractEquivalenceTest` (сверка argv bash и PHP) и `WatchSubagentScriptTest::writeFakeRunner()` (фикстурный pi-раннер).
*   **Критичные конвенции:** [Value Object](../../docs/conventions/core-patterns/value-object.md) (`FallbackConfigVo`), [Mapper](../../docs/conventions/core-patterns/mapper.md) (`YamlRoleConfigMapper`), [Service](../../docs/conventions/core-patterns/service.md) (при правках сервисов резолва).
*   **Границы (Out of Scope):**
    *   **Поведения повторов и резервного запуска отсутствуют** — классификация ошибок, повторы и переход на резерв реализуются в `TASK-feat-watch-subagent-transient-retry` и `TASK-feat-runner-provider-fallback`; в этой задаче любой отказ по-прежнему завершает запуск существующим `agent_error_event`.
    *   Обход списка резервов PHP-исполнителем (`CircuitBreakerAgentRunnerService`, `ResolveChainRunnerService`, `ExecuteAgentStepService`, `ExecutionFallbackConfigVo`, `DynamicLoopFallbackConfigVo`) — отдельная задача; `getCommand()` продолжает возвращать первую команду.
    *   Изменение числа или порядка восьми строк вывода `load_role_profile()` (~стр. 440) — breaking change, запрещён.
    *   Отдельный env-канал конфигурации цепочки резервных команд (`FALLBACK_CHAIN` и т.п.) — источник истины один: `config/chains.yaml` (решение владельца 2026-12-07, п. 5).
    *   Профили провайдера `qwen-token-plan-individual` (`deepseek_flash_1017_max`, `qwen_max_medium`, `qwen_max_xhigh`) в примерах и фикстурах — до восстановления 2026-12-09.

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [x] В `config/chains.yaml` объявлено поле `roles.<role>.fallback.profiles` — непустой упорядоченный список имён из `command_profiles`, уровень роли, общий для всех тиров сложности (`C0..C5`); цепочка = primary (существующий резолв по сложности) → `profiles[0]` → `profiles[1]` → …; при смене тира меняется только primary, хвост резервов одинаков. **Проверка:** unit-тест резолва: для тира `C0` и `C5` — разная primary и одинаковый порядок резервов; тест `YamlChainLoaderTest` загружает конфиг с новым полем.
- [x] Legacy `roles.<role>.fallback.command` остаётся валидным и трактуется как singleton-резерв (цепочка из двух элементов); одновременное задание `fallback.command` и `fallback.profiles` — fail-fast (ошибка конфигурации, не приоритет одного поля над другим). **Проверка:** тесты: singleton legacy проходит резолв; конфликт `command`+`profiles` отклоняется с понятным сообщением до запуска агента.
- [x] Fail-fast-правила конфигурации проверяются до запуска агента: неизвестное имя профиля, пустой список, не-scalar (не-строковый) элемент, дубликат в списке, совпадение резерва с выбранной primary → ошибка с указанием нарушения; молчаливое пропускание запрещено. **Проверка:** отдельный тест на каждое правило (5 тестов); в каждом — ненулевой выход, сообщение об ошибке, агент не запускался.
- [x] Поле `fallback.profiles`/`fallback.command` отсутствует → цепочка из одной primary, вывод `load_role_profile()` байт-в-байт как сейчас (обратная совместимость без миграции). **Проверка:** `ProfileContractEquivalenceTest` (old-config сценарий) и `WatchSubagentScriptTest` зелёные без правок существующих тестов.
- [x] `FallbackConfigVo` ([Value Object](../../docs/conventions/core-patterns/value-object.md)) хранит упорядоченный список команд `list<list<string>>` и отдаёт его через `getCommands()`; существующие `getCommand()`/`getRunnerName()` сохранены как проекция первого элемента (обратная совместимость PHP-потребителей); старый именованный аргумент `command:` не удаляется; нарушения инвариантов (пустая команда в элементе) — проектное исключение домена, не голый `InvalidArgumentException`. **Проверка:** тест `FallbackConfigVo`: список, проекция первого элемента, legacy-конструктор, инварианты.
- [x] `YamlRoleConfigMapper` ([Mapper](../../docs/conventions/core-patterns/mapper.md)) `parseFallbackConfig()`: резолвит имена `fallback.profiles` в полные команды из `command_profiles` (синтаксис значений тот же, что у `commands_by_complexity`), валидирует конфликт полей и некорректные значения, неизвестные имена; новый ключ `profiles` не теряется молча (строгость к формату нового поля). **Проверка:** `YamlRoleConfigMapperTest` (отсутствие резерва, `profiles`, legacy `command`, неизвестный профиль, пустой список, дубликаты, конфликт `command + profiles`); `YamlChainLoaderTest` — сквозная загрузка нового формата; `RoleConfigVoTest` без структурных изменений.
- [x] Строка 7 контракта: без резерва — прежний формат (base64 NUL-разделённой primary) без изменений; с резервом — base64 конверта `TO_PROFILE_CHAIN_V1:{json}` с элементами `{name, runner, provider, model, reasoning, command_b64}` (`command_b64` — base64 команды в старом NUL-формате); основная команда — элемент 0; ровно восемь строк, назначение и порядок строк 1–6 и 8 не меняются (описывают primary). **Проверка:** `ProfileContractEquivalenceTest`: old-config без резерва; цепочка primary + два резерва; argv каждого элемента конверта совпадает с PHP `buildCommand()`; выбор тира сложности меняет primary, но не переставляет резерв.
- [x] bash-декодирование и выбор профиля: `apply_role_profile_defaults()` проверяет ровно восемь строк, распознаёт префикс `TO_PROFILE_CHAIN_V1:` после base64-декодирования (иначе — текущий NUL-формат); `select_profile_command(index)` заполняет `PROFILE_COMMAND`, `PROFILE_RUNNER`, `PROFILE_PROVIDER`, `PROFILE_MODEL`, `PROFILE_REASONING`, `PROFILE_NAME` и проверяет непустую команду; повреждённый JSON, неизвестная версия конверта, пустой список — fail-fast; `build_runner_command()` продолжает работать с одним `PROFILE_COMMAND`, слоты и маскирование промпта не дублируются. **Проверка:** `WatchSubagentScriptTest`: повреждённый конверт → fail-fast; неизвестная версия → fail-fast; выбор профиля по индексу запускает команду элемента цепочки (по argv-фикстуре).
- [x] Стражи контракта не ослаблены: ни один существующий тест каталога не меняется смыслово (old-config suite); отсутствие девятой строки охраняется строгим guard-проверкой восьми строк. **Проверка:** `vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/` — зелёный целиком; diff тестов не содержит изменений поведения старых сценариев.

### 🟡 Желательно (Should Have)
- [x] TOCTOU-семантика (гонка «время проверки — время использования»): цепочка резолвится ОДИН раз при старте и фиксируется конвертом строки 7; при переходе на резерв повторный резолв `config/chains.yaml` не выполняется — метаданные берутся из конверта; смена конфигурации между попытками подхватывается только следующим запуском (повторный вызов резолва — отклонённая альтернатива проектирования, E.2). Зафиксировано комментарием в PHP-фрагменте `load_role_profile()`. **Проверка:** комментарий «TOCTOU-семантика цепочки» присутствует рядом с резолвом; конверт содержит все элементы цепочки на момент резолва.

### 🟢 Опционально (Could Have)
- [x] Диагностический вывод при fail-fast содержит имя роли и имя проблемного профиля (не только текст ошибки парсера). **Проверка:** тест fail-fast проверяет наличие имени профиля в сообщении.

### ⚫ Не будем делать (Won't Have)
- [ ] Поведения повторов (retry) и резервного запуска (fallback) при отказах — здесь только контракт; классификация ошибок и переходы — `TASK-feat-watch-subagent-transient-retry` и `TASK-feat-runner-provider-fallback`. **Проверка:** в этой задаче нет тестов на повторы/переходы; при любом отказе — прежний `agent_error_event`.
- [ ] Полный обход списка резервов PHP-исполнителем (`CircuitBreakerAgentRunnerService`, `ResolveChainRunnerService`, `ExecuteAgentStepService`, Integration-мапперы, `ExecutionFallbackConfigVo`, `DynamicLoopFallbackConfigVo`) — отдельная задача (Should всей постановки `TASK-feat-runner-provider-fallback`); в Must Have этой цепочки PHP использует первую резервную команду через `getCommand()`. **Проверка:** перечисленные классы не изменяются.
- [ ] Изменение числа или порядка восьми строк вывода `load_role_profile()` (девятая строка, второй PHP-фрагмент резолва, побочный файл цепочки — отклонённые альтернативы проектирования). **Проверка:** `ProfileContractEquivalenceTest` подтверждает строго восемь строк.
- [ ] Отдельный env-канал конфигурации цепочки резервных команд (`FALLBACK_CHAIN` и т.п.) — источник истины один: `config/chains.yaml` (решение владельца 2026-12-07, п. 5). **Проверка:** env-переменные цепочки в коде не появляются.
- [ ] Список резервов на уровне `command_profiles` или каждого тира `Cx` — цепочка задаётся ролью (решение владельца 2026-12-07, п. 2). **Проверка:** схема полей не содержит `fallback` внутри `command_profiles`/`commands_by_complexity`.
- [ ] Использование профилей `qwen-token-plan-individual` (`deepseek_flash_1017_max`, `qwen_max_medium`, `qwen_max_xhigh`) в примерах конфигурации и фикстурах до 2026-12-09 (ограничение среды). **Проверка:** поиском по diff примеров этих имён нет.

## 4. План реализации (Implementation Plan)
*Контрактные шаги проектирования (раздел B.1, шаги 1–4 отчёта архитектора); порядок — по мере готовности, итоговый порядок уточняет исполнитель.*

1. [ ] Схема YAML и тесты совместимости: `YamlRoleConfigMapperTest` (семь сценариев Must о конфигурации), `YamlChainLoaderTest` (сквозная загрузка), отдельный тест `FallbackConfigVo`.
2. [ ] PHP-представление: `FallbackConfigVo` (список `list<list<string>>`, `getCommands()`, проекция `getCommand()`/`getRunnerName()`, исключение домена), `YamlRoleConfigMapper::parseFallbackConfig()` (резолв имён, валидация), `RoleConfigVo` — только PHPDoc.
3. [ ] PHP-фрагмент `load_role_profile()`: резолв `fallback.profiles` либо singleton `fallback.command` после выбора primary; fail-fast-проверки (неизвестные/пустые ссылки, дубликаты, совпадение с primary); без резерва — существующий `echo base64_encode(...)` без изменений; с резервом — конверт `TO_PROFILE_CHAIN_V1` в строке 7.
4. [ ] bash: `apply_role_profile_defaults()` (guard восьми строк, распознавание префикса), `select_profile_command(index)`, пересборка `build_runner_command()` от текущего профиля.
5. [ ] Стражи: `ProfileContractEquivalenceTest` (old-config; цепочка из трёх профилей; argv каждого против PHP), `WatchSubagentScriptTest` (конфликт полей, повреждённый конверт, неизвестная версия, singleton legacy); старые сценарии без правок.
6. [ ] PHPDoc/комментарии контракта (семантика резолва в момент перехода); прогон Verification и `make check`.

## 5. Критерии приёмки (Definition of Done)
- [x] Все пункты «Must Have» выполнены и проверены командами раздела «Самопроверка».
- [x] Конфигурации без резерва и legacy singleton работают без изменений; 8-строчный контракт не изменён — `ProfileContractEquivalenceTest` и `WatchSubagentScriptTest` зелёные.
- [x] Каждое fail-fast-правило конфигурации покрыто отдельным тестом; ошибки конфигурации возникают до запуска агента.
- [x] argv каждого профиля цепочки у bash совпадает с PHP `buildCommand()` (сверка стражем).
- [x] Поведения повторов и резервного запуска отсутствуют: при отказе провайдера — прежний `agent_error_event`.
- [x] Сценарий протестирован (Unit + Integration); нет регрессий в смежных модулях; `make check` зелёный.

## 6. Самопроверка (Verification)
```bash
# Стражи контракта и регресс-периметр (существуют до этой задачи; фактический прогон 2026-12-07: OK (74 tests, 507 assertions))
vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/
# Ожидание: OK (все тесты каталога), включая old-config сценарии без правок

# Страж 8-строчного контракта и эквивалентности argv (существует; фактический прогон 2026-12-07 — в составе каталога: OK)
vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php
# Ожидание: OK (фактический прогон 2026-12-07: OK (9 tests, 134 assertions))

# Новые тесты конфигурации и объекта-значения
# — не прогонялось (Правило A): тесты создаются этой задачей, до реализации их нет;
#   прогонит исполнитель при реализации (шаги 1–2 плана), ожидаемый вывод — OK
vendor/bin/phpunit tests/Unit/Infrastructure/Mapper/Chain/YamlRoleConfigMapperTest.php
vendor/bin/phpunit tests/Unit/Infrastructure/Service/Chain/YamlChainLoaderTest.php
vendor/bin/phpunit tests/Unit/Domain/ValueObject/FallbackConfigVoTest.php

# Полный локальный чек
# — не прогонялось (Правило A): make check включает тесты этой задачи, до реализации цель неинформативна;
#   прогонит исполнитель перед PR (шаг 6 плана), ожидаемый вывод — EXIT=0
make check

php vendor/bin/todo-md validate TASK-feat-role-fallback-chain-contract   # проверка файла задачи
# Ожидание: Validated 1 file(s): 0 error(s) (фактический прогон 2026-12-07: 0 error(s))
```

## 7. Риски и зависимости (Risks and Dependencies)
- **Риски (по проектированию D.4/E и консультации бэкендера Т8):**
  - Рассинхронизация схем bash и PHP (риск E.1 «Рассинхронизация bash/PHP схемы») → митигация: общий YAML, обязательные тесты маппера/VO и эквивалентность argv каждого элемента стражем.
  - Старый потребитель строки 7 получает конверт (риск E.1) → митигация: конверт появляется только при настроенном резерве; префикс-версия и guard-проверка формата обязательны; внешних вызовов `load_role_profile()` в репозитории нет, но контракт внутренний — версия защищает.
  - Молчаливый пропуск неизвестных ключей маппером (C.1 «(в) Строгость PHP»): `fallback.profiles` без правки был бы потерян → митигация: явная валидация нового поля, fail-fast.
  - TOCTOU повторного резолва (Т8(г)) → митигация: семантика «резолв в момент перехода» (Should), зафиксирована в PHPDoc.
  - Несовпадение primary и резерва на разных тирах (D.4) → митигация: список фиксирован для роли; документируется, что резерв — профиль уровня роли, а не тира.
  - Секрет/полный промпт в журнале (E.1) → митигация: при логировании выбранной команды используется существующее маскирование `@user-prompt`.
- **Зависимости:**
  - Зависимых задач нет (`depends_on` пусто); эта задача — первая в цепочке из трёх: `TASK-feat-watch-subagent-transient-retry` и `TASK-feat-runner-provider-fallback` зависят от неё.
  - Решения владельца 2026-12-07 (раунды 1–2) и проектирование `docs/agents/reports/system-architect/2026-12-07_task-feat-runner-provider-fallback-design.md` (разделы C.1, C.2, B.2) — неизменяемые ограничения.
  - Ограничение среды до 2026-12-09: профили `deepseek_flash_1017_max`, `qwen_max_medium`, `qwen_max_xhigh` (провайдер `qwen-token-plan-individual`) не используются.

## 8. Источники (Sources)
- Проектирование (источник решений, разделы A–E; сегмент B.2 «Шаги 1–4»): `docs/agents/reports/system-architect/2026-12-07_task-feat-runner-provider-fallback-design.md`.
- Консультация реализации (Т1–Т8, пп. 2.2–2.3): `docs/agents/reports/backend-developer/2026-12-07_task-feat-runner-provider-fallback-consult.md`.
- Консультация тестирования (MH-1, MH-5, тест-матрица): `docs/agents/reports/qa-backend/2026-12-07_task-feat-runner-provider-fallback-consult.md`.
- Черновик постановки раунда 1 (распределение требований): `docs/agents/reports/system-analyst/2026-12-07_10-27_task-feat-runner-provider-fallback-spec-draft.md`.
- Исходная постановка цепочки: `todo/backlog/TASK-feat-runner-provider-fallback.todo.md`.
- Код: `config/chains.yaml` (`command_profiles`, `roles.<role>.command_profile`, `commands_by_complexity`, legacy-пример `fallback.command` ~стр. 341); `src/Module/ChainDefinition/Infrastructure/Mapper/Chain/YamlRoleConfigMapper.php` (`parseFallbackConfig`); `src/Module/ChainDefinition/Domain/ValueObject/FallbackConfigVo.php`; `src/Module/ChainDefinition/Domain/ValueObject/RoleConfigVo.php`; `docs/agents/skills/run-subagent/scripts/watch-subagent.sh` (`load_role_profile()` ~стр. 254, контракт ~стр. 440, `apply_role_profile_defaults()` ~стр. 499).
- Стражи: `tests/Integration/Docs/Agents/Skills/RunSubagent/ProfileContractEquivalenceTest.php`, `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php`.

## 9. Комментарии (Comments)
- Эта задача — **первый сегмент цепочки из трёх** (решение владельца 2026-12-07, раунд 2, п. 7): `TASK-feat-role-fallback-chain-contract` → `TASK-feat-watch-subagent-transient-retry` → `TASK-feat-runner-provider-fallback`. Порядок выполнения — последовательно от актуального `main`, без stacked PR (стековых запросов на слияние).
- Поведения повторов и резервного запуска в этой задаче отсутствуют **намеренно**: сегмент фиксирует только контракт (YAML-схема, VO/маппер, конверт строки 7, выбор профиля в bash), чтобы механика попыток и диспетчер переходов строились на одном проверенном контракте.
- Примеры конфигурации в этой задаче используют только доступные профили (`glm_*`, `mimo_pro_*`, `kimi_*` и т.п.) — провайдер `qwen-token-plan-individual` недоступен до 2026-12-09.
- 2026-12-07 (тимлид, по ревью RV-F CR-2): осознанное отступление — запись `StaticAccess` в `phpmd.baseline.xml` для named constructors `FallbackConfigVo` добавлена без отдельной техдолг-задачи. Обоснование: матрица подавлений (docs/conventions/ops/phpmd-suppressions-guidelines.md) допускает `StaticAccess` для статических фабрик именованных конструкторов (false positive), прецедент — `CommandProfileVo`; причина задокументирована в комментарии baseline со ссылкой на эту задачу.

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-07 12:17:46 (1796645866) | Тимлид Алекс (pi@glm-5.4~high) | Создание задачи |
| 2026-12-07 12:28:38 (1796646518) | Аналитик Шерлок (pi@mimo-v2.6-pro~high) | Заполнение постановки: контракт цепочки профилей (fallback.profiles, legacy singleton, fail-fast, конверт TO_PROFILE_CHAIN_V1), первый сегмент цепочки из трёх задач |
| 2026-12-07 20:40:07 (1796650807) | Тимлид Алекс (pi@glm-5.4~high) | Уточнение Should Have (TOCTOU): цепочка резолвится один раз на старте и фиксируется конвертом; повторный резолв при переходе — отклонённая альтернатива проектирования. Основание: находка самопроверки исполнителя (наблюдение 2), проектирование C.2/E.2 |
| 2026-12-07 21:00:45 (1796652045) | Тимлид Алекс (pi@glm-5.4~high) | По ревью RV-F (Пуаро): CR-2 оформлен как осознанное отступление (StaticAccess в phpmd.baseline.xml для named constructors — прецедент CommandProfileVo, матрица подавлений допускает); замечание снято вариантом 2 из ревью |
