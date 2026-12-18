---
type: chore
created: 2026-12-18
value: V1
complexity: C1
priority: P3
depends_on:
epic:
author: Тимлид Алекс (pi@glm-5.3-flash~max)
assignee: Бэкендер Левша (pi@glm-5.3-flash~max)
branch:
pr:
status: in_progress
started: 2026-12-18 09:06:05 UTC (1797584765)
---

# TASK-techdebt-git-identity-review-nits: Закрыть нит-замечания ревью модуля GitIdentity (N-1…N-4, N-6…N-9)

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
Полное ревью PR #590 подтвердило код, но оставило восемь нит-замечаний (не блокирующих):
неточная верификация прав, непокрытая ветка chmod, непробиваемый журнал теста, почти тавтологичный
assert, неоформленные подавления `@`, косметика порядка константы, неточный тип-замок в CLI-тесте.
Оставить их незамеченными нельзя — но и в основном PR они не влезали (scope discipline).

### Варианты или путь решения (Solution Sketch)
Закрыть все восемь нит-замечаний точечно по формулировкам из отчёта ревью (раздел 8): `fstat`
вместо повторного `fileperms`, режим `chmodFails` в тестовом stream wrapper, путь в событии
журнала, удаление тавтологии, комментарии причин для `@`-подавлений, порядок константы,
`assertSame` класса исключения.

### Ожидаемый результат (Expected Result)
Все восемь нит-замечаний закрыты; тесты стали точнее (покрыта ветка `chmod === false`, замок
«без подкласса» усилен); `make check` зелёный, поведение кода не изменилось.

## 1. Concept and Goal (Концепция и Цель)

### Story (Job Story)
Когда ревью подтвердило безопасность правок PR #590, я хочу закрыть оставленные нит-замечания,
чтобы тест-инфраструктура кеша токена была «непробиваемой» (точная верификация прав и порядок
операций), а стиль соответствовал чеклисту функционального ревью.

### Goal (Цель по SMART)
Закрыть N-1, N-2, N-3, N-4, N-6, N-8, N-9 из отчёта ревью PR #590 (N-5 и CR-1/CR-2 уже закрыты
в основном PR). Поведение продакшн-кода не меняется (только точность/честность проверок и
комментарии), `make check` — зелёный.

## 2. Context and Scope (Контекст и Границы)

* **Источник:** раздел 8 («Ниты») отчёта
  `docs/agents/reports/code-reviewer-backend/2026-12-18_15-17_git-identity-hardening-review.md`.
* **Где делаем:**
  - `src/Module/GitIdentity/Infrastructure/Service/FilesystemTokenCacheService.php` (N-1, N-6);
  - `tests/Unit/Module/GitIdentity/Infrastructure/Service/Stub/RecordingCacheStreamWrapper.php` (N-2, N-3);
  - `tests/Unit/Module/GitIdentity/Infrastructure/Service/FilesystemTokenCacheServiceTest.php` (N-2, N-4, N-8);
  - `tests/Integration/Module/GitIdentity/Command/AgentTokenCommandTest.php` (N-9).
* **N-7 (близнец L4 в `RoleSkillsCommand`/`InstallBecomeRoleService`) в эту задачу НЕ входит** —
  выделен в `TASK-techdebt-console-render-exceptions`.
* **Границы (Out of Scope):**
  - изменение продакшн-логики `atomicWrite` (кроме точности верификации N-1) — она одобрена ревью;
  - многопроцессный тест конкурентной записи (наблюдение 3 самопроверки PR #590 — остаётся решением
    «flock сохранён, многопроцессный тест не пишем»).

## 3. Requirements (Требования, MoSCoW)

### 🔴 Must Have (Обязательно)

- [ ] **N-1.** `FilesystemTokenCacheService:193`: верификацию прав после `chmod` перевести с
      `fileperms($tmp)` на `fstat($handle)` — проверяется тот дескриптор, в который пойдёт запись,
      без гонки «разрешение пути между chmod и проверкой» и без лишнего обращения к ФС по имени.
- [ ] **N-2.** Покрыть ветку `!@chmod(...)` (системный вызов вернул `false`): добавить в
      `RecordingCacheStreamWrapper` режим `chmodFails` (metadata-вызов возвращает `false`), тест:
      сервис fail-fast («Failed to restrict permissions»), секрет не записан, temp удалён.
- [ ] **N-3.** Событие журнала wrapper для chmod дополнить ключом файла (`chmod:%o:<key>`), чтобы
      assert порядка операций был привязан к конкретному temp-файлу.
- [ ] **N-9.** `AgentTokenCommandTest::jsonRenderingFailureThrowsInvalidArgumentException`:
      заменить `catch (\InvalidArgumentException $e)` на строгий замок класса —
      `assertSame(\InvalidArgumentException::class, $e::class)` (подкласс не должен проходить).

### 🟡 Should Have (Желательно)

- [ ] **N-4.** Удалить почти тавтологичный assert «secret must never be stored» в
      `tokenIsNotWrittenWhenPermissionsCannotBeRestricted` (смысл несут соседние asserts на
      отсутствие `write:` и на cleanup temp) либо заменить на проверку конкретного состава
      `$files`.
- [ ] **N-6.** Для подавлений `@` в `FilesystemTokenCacheService` (включая унаследованные
      `@chmod/@unlink/@rename/@mkdir`) добавить краткий комментарий причины (чеклист
      функционального ревью требует причину для каждого подавления).
- [ ] **N-8.** `FilesystemTokenCacheServiceTest`: константу `WRAPPER_SCHEME` перенести к началу
      класса (порядок «сначала константы» — как в остальных классах файла).

### ⟫ Won't Have (Не будем делать)

- N-5, CR-1, CR-2 — уже закрыты в PR #590 (не дублировать).
- N-7 — выделен в `TASK-techdebt-console-render-exceptions`.
- Многопроцессный тест конкурентной записи — осознанное решение (см. Границы).

## 4. Implementation Plan (План реализации)

*Заполняется исполнителем перед стартом. Ориентир:*

1. [ ] N-1: `fstat($handle)` в `atomicWrite`.
2. [ ] N-2: режим `chmodFails` в wrapper + тест ветки `chmod === false`.
3. [ ] N-3: событие `chmod:%o:<key>` + усиление asserts порядка.
4. [ ] N-9: строгий замок класса исключения в CLI-тесте.
5. [ ] N-4, N-6, N-8: чистка теста, комментарии `@`, порядок константы.
6. [ ] Проверки: `vendor/bin/phpunit tests/Unit/Module/GitIdentity/ tests/Integration/Module/GitIdentity/`,
       затем `make check` — зелёные.

## 5. Definition of Done (Критерии приёмки)

- [ ] N-1: верификация прав через `fstat($handle)`, тесты порядка операций зелёные.
- [ ] N-2: ветка `chmod === false` покрыта тестом (fail-fast, секрет не записан, temp удалён).
- [ ] N-3: событие chmod в журнале содержит путь; asserts привязаны к temp-файлу.
- [ ] N-9: замок класса исключения — `assertSame(...::class, $e::class)`.
- [ ] N-4/N-6/N-8: тавтология убрана, причины `@` прокомментированы, константа в начале класса.
- [ ] Поведение продакшн-кода не изменилось (кроме N-1 — точность верификации).
- [ ] `make check` — зелёный, без регрессий (модуль: не меньше 157 тестов).

## 6. Verification (Самопроверка)

```bash
# Тесты модуля
vendor/bin/phpunit tests/Unit/Module/GitIdentity/ tests/Integration/Module/GitIdentity/

# Подавления с причинами (каждое @ рядом с комментарием)
grep -n -B1 "@chmod\|@unlink\|@rename\|@mkdir\|@fileperms" src/Module/GitIdentity/Infrastructure/Service/FilesystemTokenCacheService.php

# Все проверки проекта
make check
```

> Правило A (прогон): команды прогоняются исполнителем после реализации; в текущем состоянии
> репозитория `make check` зелёный (проверено в PR #590), grep выдаёт существующие `@`-подавления
> без комментариев причин — ожидаемое «до»-состояние.

## 7. Risks and Dependencies (Риски и зависимости)

- **Риск регрессии `atomicWrite`:** замена `fileperms` на `fstat` меняет механику верификации —
  stream wrapper должен корректно обрабатывать `fstat` на record-режиме (проверить `stream_stat`).
- **Зависимостей нет** — все файлы уже в `main` (PR #590 слит).
- Приоритет низкий (P3): задача не влияет на поведение, только на точность проверок и стиль.

## 8. Sources (Источники)

- Отчёт ревью PR #590, раздел 8 (N-1…N-4, N-6, N-8, N-9):
  `docs/agents/reports/code-reviewer-backend/2026-12-18_15-17_git-identity-hardening-review.md`.
- Прецедент: PR #590 (`TASK-techdebt-git-identity-hardening`).

## 9. Comments (Комментарии)

Замечания низкого severity из ревью, вынесенные из основного PR ради scope discipline. В сумме
повышают «непробиваемость» тест-инфраструктуры credential-кода и соответствие чеклисту
функционального ревью. Хороший кандидат на быстрый прогон одним исполнителем (C1).

## Change History (История изменений)

| Дата | Автор (роль) | Изменение |
| :--- | :--- | :--- |
| 2026-12-18 | Тимлид Алекс (pi@glm-5.3-flash~max) | Создание задачи по итогам полного ревью PR #590 (ниты N-1…N-4, N-6…N-9; N-5 и CR-1/CR-2 закрыты в основном PR, N-7 выделен в TASK-techdebt-console-render-exceptions). |
