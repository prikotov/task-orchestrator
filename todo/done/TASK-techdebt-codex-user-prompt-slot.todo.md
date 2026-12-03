---
type: refactor
created: 2026-12-01
value: V2
complexity: C2
priority: P3
depends_on:
epic:
author: Бэкендер Левша (pi)
assignee: Бэкендер Левша (pi)
branch: task/codex-user-prompt-slot
pr: https://github.com/prikotov/task-orchestrator/pull/546
status: done
started: 2026-12-02 14:36:52 (1796222212)
completed: 2026-12-03 01:49:28 (1796262568)
---

# TASK-techdebt-codex-user-prompt-slot: Поддержка слота @user-prompt в CodexAgentRunnerService и унификация value-семантики @append-system-prompt (contract v2)

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)

Единый контракт командных профилей (contract v2, `docs/guide/roles.md`) обещает слот
`@user-prompt` для всех потребителей, но в PHP он поддержан только раннером pi
(`PiAgentRunnerService`). `CodexAgentRunnerService` слот не распознаёт: профиль codex
со слотом уйдёт в CLI литералом `@user-prompt`, а финальный промпт добавится последним
позиционным аргументом — двойная доставка не происходит, но литерал засоряет argv и
слот-семантика не работает. Навык run-subagent (`watch-subagent.sh`) слот поддерживает
для любого профиля — расхождение потребителей для codex-ролей.

Ограничение зафиксировано в `docs/guide/roles.md` и `@techdebt`-комментарием в
`CodexAgentRunnerService` (CR-5 ревью TASK-feat-unified-profile-command-contract,
2026-12-01).

Дополнение (2026-12-01, A-CR-3 архитектурного ревью той же задачи): у задачи появился
второй контур — value-семантика слота `@append-system-prompt`. PHP codex-раннер
(`CodexAgentRunnerService`) подставляет СОДЕРЖИМОЕ файла роли (TOML-экранированное),
навык run-subagent (`watch-subagent.sh`) — ПУТЬ к файлу; connectivity-резолвер
переключается по `usesCodexSemantics`. Контракт `docs/guide/roles.md` фиксирует
расхождение; перенос codex-профиля со слотом `@append-system-prompt` между
потребителями до унификации невозможен.

### Варианты или путь решения (Solution Sketch)

- В `CodexAgentRunnerService::buildCommand()` добавить подсчёт вхождений слота
  `@user-prompt` (substring-семантика, fail-fast на повтор — как в
  `PiAgentRunnerService::resolveUserPromptSlot()`), заменить слот значением
  `buildUserPrompt()`; без слота — историческое поведение (промпт последним аргументом).
- Учтите codex-специфику: позиционный промпт у `codex exec` — последний аргумент; слот
  чаще всего нужен для embedded-форм (`--prompt=@user-prompt`) у CLI без stdin.
- Синхронизировать тесты эквивалентности (`ProfileContractEquivalenceTest`) с codex-кейсом.
- Дополнительно (A-CR-3): выровнять value-семантику `@append-system-prompt` между
  `CodexAgentRunnerService` (содержимое, TOML), навыком (путь) и connectivity-резолвером
  (`usesCodexSemantics`): либо привести codex-раннер к path-семантике, либо явно разделить
  слоты; рассмотреть вынос TOML-эскейпинга/семантики слота в общий компонент
  (A-T-2 архитектурного ревью) — после унификации снять пометку о расхождении в
  `docs/guide/roles.md`.

### Ожидаемый результат (Expected Result)

Профиль codex со слотом `@user-prompt` в PHP-оркестраторе даёт argv с подставленным
промптом на позиции слота, без литералов; поведение описано в `docs/guide/roles.md`
без пометки об ограничении; ограничение снимается.

## 1. Concept and Goal (Концепция и Цель)

- Устранить последнее расхождение потребителей единого контракта слотов (contract v2):
  PHP-оркестратор должен поддерживать `@user-prompt` для обоих раннеров (pi, codex).

## 2. Context and Scope (Контекст и Границы)

- In: `src/Module/AgentRunner/Infrastructure/Service/Codex/CodexAgentRunnerService.php`,
  unit/интеграционные тесты раннера, `docs/guide/roles.md` (снятие ограничения),
  `CHANGELOG.md`.
- Out: pi-раннер (уже поддержан), `watch-subagent.sh`, connectivity-резолвер.

## 3. Requirements (Требования, MoSCoW)

### 🔴 Must Have (Обязательно)
- Слот `@user-prompt` в `CodexAgentRunnerService`: substring-семантика, fail-fast на
  повтор вхождений, без слота — прежнее поведение.
- Unit-тесты: подстановка в точной и встроенной форме, fail-fast на дубль, без слота —
  совместимость.
- `docs/guide/roles.md`: снять ограничение CR-5; `@techdebt`-комментарий удалить.

### 🟡 Should Have (Желательно, A-CR-3 — решено, см. §9)
- Value-семантика `@append-system-prompt`: семантика явно разделена как
  runner-специфичный контракт (codex-раннер — TOML-содержимое, pi-раннер и навык —
  путь); `docs/guide/roles.md` без пометки о расхождении; тест-фиксатор расхождения
  codex-профиля со слотом `@append-system-prompt` в `ProfileContractEquivalenceTest`.

### ⚫ Won't Have (Не будем делать)
- Изменения pi-раннера, `watch-subagent.sh` и connectivity-резолвера (слот уже поддержан);
- изменение формата `session.json` и PHAR-упаковки.

## 4. Implementation Plan (План реализации)
1. `CodexAgentRunnerService`: подсчёт/замена слота по образцу `PiAgentRunnerService`.
2. Тесты раннера + кейс эквивалентности потребителей для codex-профиля.
3. Документация: roles.md, CHANGELOG.

## 5. Definition of Done (Критерии приёмки)
- [x] `vendor/bin/phpunit` и `vendor/bin/psalm` зелёные.
- [x] Профиль codex со слотом даёт эквивалентный argv в PHP и навыке (интеграционный тест).
- [x] Ограничение из `docs/guide/roles.md` снято.
- [x] (A-CR-3) Значение слота `@append-system-prompt` одинаково у codex-раннера и
      навыка (или семантика явно разделена); пометка о расхождении в `roles.md` снята.

## 6. Verification (Самопроверка)
- Golden-тест argv для codex-профиля со слотом/без слота.

## 7. Risks and Dependencies (Риски и зависимости)
- Не ломать историческое поведение codex-профилей без слота (промпт последним аргументом).
- Независимая задача: не требует завершения других работ.

## 8. Sources (Источники)
- Ревью TASK-feat-unified-profile-command-contract (Пуаро, 2026-12-01), CR-5.
- Архитектурное ревью TASK-feat-unified-profile-command-contract (Локи, 2026-12-01),
  A-CR-3: `docs/agents/reports/system-architect-loki/2026-12-01_01-26_unified-profile-command-contract-arch-review.md`.

## 9. Comments (Комментарии)
- Родительская задача: TASK-feat-unified-profile-command-contract (контракт v2).
- Дополнено A-CR-3 (2026-12-01): второй контур задачи — value-семантика
  `@append-system-prompt` (содержимое/TOML в codex-раннере против пути в навыке).
- Решение по A-CR-3 (2026-12-02, ревью RV-F Пуаро / RV-A Локи, подтверждено тимлидом):
  Should Have «одинаковое значение слота @append-system-prompt у codex-раннера и навыка»
  НЕ выполняется — семантика явно разделена как runner-специфичный контракт (ветка DoD
  «семантика явно разделена»): PHP codex-раннер подставляет TOML-экранированное содержимое,
  pi-раннер и навык — путь. Причина: `developer_instructions` codex CLI принимает только
  текст, а правка навыка и connectivity-резолвера запрещена Won't Have постановки —
  path-унификация в границах задачи недостижима. Вместо кейса эквивалентности «на равенство»
  добавлен тест-фиксатор расхождения
  `ProfileContractEquivalenceTest::codexAppendSystemPromptSlotDivergenceIsFixedByBothConsumers`,
  закрепляющий обе стороны контракта (PHP — содержимое, навык — путь): тихий дрейф любой
  из сторон краснит тест.
- Скоуп будущей задачи A-T-2 (общий компонент слот-контракта, A-CR-8 ревью Локи 2026-12-02)
  расширен: в него включаются (1) per-runner value-стратегия append-слота (путь vs
  TOML-содержимое + TOML-экранирование) и (2) правило места скана (скан слотов — по
  авторскому профилю, подстановки не пересканируются). Acceptance миграции — сохранение
  тестов сценариев A/B (`buildCommandIgnoresUserPromptLiteralInjectedViaAppendPromptRoleContent`,
  `buildCommandAppendsUserPromptPositionallyWhenOnlyRoleContentMentionsSlot`) и фиксатора
  расхождения; миграция «по pi-образцу» (скан по собранной команде) регрессирует их —
  и должна быть отвергнута.
