---
type: feat
created: 2026-11-22 13:40:00 (1795326000)
due:
started: 2026-11-30 16:21:42 (1796055702)
completed: 2026-11-30 18:59:15 (1796065155)
cancelled:
value: V3
complexity: C3
priority: P2
cost_plan:
cost_fact:
depends_on:
epic:
author: Лид Арагорн (pi, host: TasK)
assignee: Бэкендер Левша (pi@glm-5.3-flash~high)
consultants: []
reviewer:
approver:
informed: []
branch: task/unified-profile-command-contract
pr: https://github.com/prikotov/task-orchestrator/pull/544
status: done
---

# TASK-feat-unified-profile-command-contract: Единый контракт consumption command_profiles (профиль = команда с плейсхолдерами, без per-runner шаблонов)

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Сейчас `command_profiles` потребляются ДВУМЯ потребителями с РАЗНЫМИ контрактами:
  - PHP-оркестратор (`PiAgentRunnerService::buildCommand`) **исполняет** массив команды как есть (+ аппендит аргументы, поддерживает слот `@append-system-prompt`) — профиль обязан быть полной командой;
  - `watch-subagent.sh` (скилл run-subagent) **игнорирует** массив команды как команду: извлекает только runner/provider/model/thinking и строит команду по СВОИМ per-runner шаблонам (`case pi) ... codex) ...` — профиль с любой другой консольной командой (и даже с pi, но без распознанного `runner`) через скилл не запустится (RUNNER_CMD останется пустым).
- Следствие — двойной источник истины и скрытые требования к формату: профиль должен одновременно быть «полной командой» (для PHP) и «метаданными для case» (для bash). Дефект был воспроизведён на host TasK: профили без `--mode json -p` ломали PHP-путь (пустой ответ, 0 токенов), хотя скилл работал — потому что скилл свои флаги хардкодит (см. TASK-feat-dynamic-chain-participant-metrics и историю 21.11.2026).
- Отзыв владельца host (21.11.2026): «watch-subagent.sh не должен знать тонкости запуска консольных приложений, а по максимуму пользоваться тем, что дают, за исключением редких тонкостей».

### Варианты или путь решения (Solution Sketch)
- Единый контракт: **профиль = полная команда с плейсхолдерами**, оба потребителя исполняют её verbatim, подставляя значения:
  - `@append-system-prompt` — слот role system prompt (уже поддержан в PiAgentRunnerService);
  - `@user-prompt` — слот финального промпта задачи (новый, опционально; по умолчанию аппендится в конец — обратная совместимость);
  - runner-специфика (например, codex `-c model_instructions_file=...`) — остаётся ВНУТРИ профиля: каждый профиль и так таргетирует один runner, поэтому несоответствие «одна универсальная команда для всех CLV» не требуется.
- `watch-subagent.sh`: убрать per-runner case-шаблоны в основной путь; взять профиль verbatim, подставить плейсхолдеры, дополнить только общими обязательствами (промпт, роль). Hardcoded шаблоны pi/codex оставить как fallback ТОЛЬКО для профилей с пустой командой (совместимость) и пометить deprecated.
- Метаданные (provider/model/thinking для CLI-приоритетов и отчётов) — продолжить extracting из профиля (совместимо).

### Ожидаемый результат (Expected Result)
Один и тот же профиль даёт эквивалентные вызовы у всех потребителей: PHP-оркестратор и `watch-subagent.sh` исполняют команду профиля verbatim с подстановкой слотов; профиль с unknown-CLI запускается скиллом без правки скрипта; пустые профили уходят в deprecated fallback с предупреждением. Добавление нового runner-CLI — только новый профиль, без правок потребителей.

## 1. Concept and Goal (Концепция и Цель)
- Один профиль = одна самодостаточная команда для ЛЮБОГО потребителя: PHP-оркестратор, bash-скилл, будущие consumers. Добавление нового runner-CLI не требует правки скилла — только нового профиля.

## 2. Context and Scope (Контекст и Границы)
- In: `watch-subagent.sh` (основной путь построения команды), `PiAgentRunnerService` (слот-контракт — расширить `@user-prompt`), документация профилей (docs/guide/roles.md), host-примеры (config/chains.yaml).
- Out: codex-bridge модули (`Module/AgentRunner/.../Codex/*`), PHAR-runtime, изменение формата `session.json`.

## 3. Requirements (Требования, MoSCoW)

### 🔴 Must Have (Обязательно)
- watch-subagent.sh: профиль с командой исполняется verbatim + подстановка `@append-system-prompt`/`@user-prompt`; пустой профиль → deprecated fallback-шаблоны pi/codex (совместимость) + warning.
- PiAgentRunnerService: поддержка `@user-prompt` слота (опционального) — без него текущее поведение (аппенд в конец).
- Документация: контракт профилей (полная команда + плейсхолдеры), примеры pi/codex/любой другой CLI.
- Тесты: оба потребителя на одном профиле дают эквивалентные вызовы; unknown-CLI профиль исполняется verbatim.

### 🟡 Should Have (Желательно)
- Валидатор профилей: warning если в команде pi отсутствуют `--mode json -p` (ловит класс дефекта host TasK 21.11).

### ⚫ Won't Have (Не будем делать)
- Ретро-миграция всех host-конфигов; изменение PHAR-упаковки.

## 4. Implementation Plan (План реализации)
1. Спека плейсхолдеров (список, приоритеты подстановки, экранирование).
2. watch-subagent.sh: verbatim-путь + fallback; сохранение extract-метаданных.
3. PiAgentRunnerService: `@user-prompt` слот.
4. Тесты (bash + PHP), обновление docs/guide/roles.md и примеров.

## 5. Definition of Done (Критерии приёмки)
- [x] Один и тот же профиль даёт консистентные вызовы в обоих потребителях (интеграционный тест `ProfileContractEquivalenceTest`, 6 кейсов; QA-мутационная проверка Хауса).
- [x] Профиль с unknown-CLI (не pi/codex) исполняется скиллом verbatim (тесты `unknownCliProfileRunsVerbatim…`).
- [ ] Fallback для пустых профилей сохранён + warning — **отменено решением владельца (2026-12-01)**: fallback-шаблоны удалены полностью, переопределения в обход профиля тоже (см. Comments).
- [x] Fallback удалён; роль без командного профиля → fail-fast ошибка запуска; `--runner`/`--provider`/`--model`/`--reasoning` — проверки согласованности; env-переопределения удалены (решение владельца 2026-12-01).
- [x] `make check` репозитория зелёный (1872 теста, 5888 assertions; финальное состояние после решений владельца 2026-12-01 — QA sign-off Хауса, мутационные пробы 5/5).

## 6. Verification (Самопроверка)
- Golden-тесты собранных команд для pi/codex/unknown-CLI; прогон скилла и orchestrator на общем профиле.

## 7. Risks and Dependencies (Риски и зависимости)
- Обратная совместимость host-конфигов (TasK и др.) — сохранена через fallback.
- Разъезд контрактов между PHP и bash при будущих правках — mitigation: общий тест-фикстура профилей.

## 8. Sources (Источники)
- Host TasK, 21–22.11.2026: дефект «профили без `--mode json -p`» (PHP-путь), ревью Снейпа PR #3213 (безопасность правки), отзыв владельца о design smell.

## 9. Comments (Комментарии)
- Связана: TASK-feat-dynamic-chain-participant-metrics (общий контекст consumption command_profiles).
- Замечание ревью Снейпа M2 (sync-check host/vendor промптов) — вне этой задачи, отдельным chore.
- 2026-12-01, решение владельца (по результатам ревью README PR #544): ПРОФИЛЬ = ЕДИНЫЙ ИСТОЧНИК ИСТИНЫ. Fallback-режим удаляется ПОЛНОСТЬЮ, вместе с переопределениями в обход профиля — осознанное отступление от Must Have «fallback сохранён + warning» (формулировки исходной постановки не менялись, см. раздел 3). Суть доработки: deprecated fallback-шаблоны pi/codex и переменная PROFILE_VERBATIM удалены из watch-subagent.sh; пустой профиль → fail-fast «у роли X нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml»; явные `--runner`/`--provider`/`--model`/`--reasoning` — проверки согласованности (совпали — no-op, расхождение — ошибка запуска); env `RUNNER`/`PROVIDER`/`MODEL`/`REASONING` больше не читаются; env `WATCH_CODEX_EPHEMERAL` удалён вместе с fallback (добавлял только --ephemeral в fallback-шаблон codex); метаданные provider/model/thinking из профиля сохранены (run-лог, отчёты). Все командные профили host-конфига `config/chains.yaml` уже содержат `@system-prompt`/`@append-system-prompt` — миграция не потребовалась, закреплена config-линт тестом `everyHostRoleProfileContainsRoleInjectionSlot`.
- 2026-12-01, доработка по пункту 16 ревью (решение тимлида): паритет контракта на PHP-стороне — скрытые runner-default подстановки удалены: `PiAgentRunnerService::buildCommand()` и `CodexAgentRunnerService::buildCommand()` при пустой команде роли бросают fail-fast `InvalidArgumentException` с той же подсказкой (ранее тест `buildCommandUsesDefaultWhenCommandIsEmpty` закреплял подмену `['pi','--mode','json','-p']`); тот же fail-fast добавлен в `PromptFormatterService::buildAgentInvocation()` (ChainExecution и DynamicLoop, ранее тихий pi-шаблон в строке вызова); connectivity-резолвер и `DynamicRoleCommandHelper` уже были fail-fast. Фикстуры/тесты, полагавшиеся на дефолт, получают явные команды — проверки не ослаблены.
- 2026-12-01, доработка по CR-1/CR-2 полного ревью Пуаро (решение владельца — вариант A «паритет с agent:orchestrate»): `agent:run` резолвит командный профиль роли из `config/chains.yaml` по тому же ACL-пути, что и `agent:orchestrate` (новый query `LoadRoleProfileQuery` в ChainDefinition.Application, Integration-сервис `RoleProfileProviderService` в ChainExecution); добавлены `--complexity` (C0–C5, default C3) и `--task-id` (файл задачи, общий резолвер `TaskComplexityResolver` с agent:orchestrate); `--runner`/`--model` — проверки согласованности с профилем; интеграционный тест собирает argv через реальный `PiAgentRunnerService::buildCommand` на host-конфиге (роль team_lead_alex → профиль glm_flash_high), `RunCommandTest` переведён на реальный `RunAgentCommandHandler`. CR-2: инъекция `--model` из запроса удалена из `PiAgentRunnerService::buildCommand` и обоих `PromptFormatterService::buildAgentInvocation` — модель задаёт только профиль (паритет с codex), строка invocation соответствует фактическому argv. Наблюдения Пуаро: O-1 (тест совпадения `--provider`), O-3 (fail-fast ветки `load_role_profile` — нет конфига/битый YAML), O-4 (комментарий в backlog-задаче о невозможном override), O-5 (подсказка «в профиле не задан» вместо `('')`, подсказка в сообщении `--runner`), O-6 (usage `--runner <runner>`), O-7 (нейтральный `codex_flags=per-profile` в run summary). O-2 (англ. сообщения) — осознанно не блокирует, оставлено.
