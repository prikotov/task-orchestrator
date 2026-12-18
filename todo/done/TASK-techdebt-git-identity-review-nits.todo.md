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
branch: task/git-identity-review-nits
pr: https://github.com/prikotov/task-orchestrator/pull/592
status: done
started: 2026-12-18 09:06:05 UTC (1797584765)
completed: 2026-12-18 09:38:28 UTC (1797586708)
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

- [x] **N-1.** `FilesystemTokenCacheService:193`: верификацию прав после `chmod` перевести с
      `fileperms($tmp)` на `fstat($handle)` — проверяется тот дескриптор, в который пойдёт запись,
      без гонки «разрешение пути между chmod и проверкой» и без лишнего обращения к ФС по имени.
- [x] **N-2.** Покрыть ветку `!@chmod(...)` (системный вызов вернул `false`): добавить в
      `RecordingCacheStreamWrapper` режим `chmodFails` (metadata-вызов возвращает `false`), тест:
      сервис fail-fast («Failed to restrict permissions»), секрет не записан, temp удалён.
- [x] **N-3.** Событие журнала wrapper для chmod дополнить ключом файла (`chmod:%o:<key>`), чтобы
      assert порядка операций был привязан к конкретному temp-файлу.
- [x] **N-9.** `AgentTokenCommandTest::jsonRenderingFailureThrowsInvalidArgumentException`:
      заменить `catch (\InvalidArgumentException $e)` на строгий замок класса —
      `assertSame(\InvalidArgumentException::class, $e::class)` (подкласс не должен проходить).

### 🟡 Should Have (Желательно)

- [x] **N-4.** Удалить почти тавтологичный assert «secret must never be stored» в
      `tokenIsNotWrittenWhenPermissionsCannotBeRestricted` (смысл несут соседние asserts на
      отсутствие `write:` и на cleanup temp) либо заменить на проверку конкретного состава
      `$files`.
- [x] **N-6.** Для подавлений `@` в `FilesystemTokenCacheService` (включая унаследованные
      `@chmod/@unlink/@rename/@mkdir`) добавить краткий комментарий причины (чеклист
      функционального ревью требует причину для каждого подавления).
- [x] **N-8.** `FilesystemTokenCacheServiceTest`: константу `WRAPPER_SCHEME` перенести к началу
      класса (порядок «сначала константы» — как в остальных классах файла).

### ⟫ Won't Have (Не будем делать)

- N-5, CR-1, CR-2 — уже закрыты в PR #590 (не дублировать).
- N-7 — выделен в `TASK-techdebt-console-render-exceptions`.
- Многопроцессный тест конкурентной записи — осознанное решение (см. Границы).

## 4. Implementation Plan (План реализации)

*Заполняется исполнителем перед стартом. Ориентир:*

1. [x] N-1: `fstat($handle)` в `atomicWrite`.
2. [x] N-2: режим `chmodFails` в wrapper + тест ветки `chmod === false`.
3. [x] N-3: событие `chmod:%o:<key>` + усиление asserts порядка.
4. [x] N-9: строгий замок класса исключения в CLI-тесте.
5. [x] N-4, N-6, N-8: чистка теста, комментарии `@`, порядок константы.
6. [x] Проверки: `vendor/bin/phpunit tests/Unit/Module/GitIdentity/ tests/Integration/Module/GitIdentity/`,
       затем `make check` — зелёные. (Прогоны 2026-12-18: 159 тестов / 408 ассертов зелёные,
       psalm/phpcs зелёные; полный `make check` — после кодового коммита, маркер последним —
       P-3 ревью от 2026-12-18.)

## 5. Definition of Done (Критерии приёмки)

- [x] N-1: верификация прав через `fstat($handle)`, тесты порядка операций зелёные.
- [x] N-2: ветка `chmod === false` покрыта тестом (fail-fast, секрет не записан, temp удалён).
- [x] N-3: событие chmod в журнале содержит путь; asserts привязаны к temp-файлу.
- [x] N-9: замок класса исключения — `assertSame(...::class, $e::class)`.
- [x] N-4/N-6/N-8: тавтология убрана, причины `@` прокомментированы, константа в начале класса.
- [x] Поведение продакшн-кода не изменилось (кроме N-1 — точность верификации; плюс O-2 ревью:
      для `stat === false` выделен отдельный текст исключения `Failed to verify cache file permissions`).
- [x] `make check` — зелёный, без регрессий (модуль: не меньше 157 тестов). — финальный полный
      прогон после кодового коммита (P-3 ревью); на 2026-12-18 модуль: 159 тестов / 408 ассертов
      зелёные, psalm/phpcs зелёные.

## 6. Verification (Самопроверка)

```bash
# Тесты модуля
vendor/bin/phpunit tests/Unit/Module/GitIdentity/ tests/Integration/Module/GitIdentity/

# Подавления с причинами (каждое @ рядом с комментарием // @:; шаблон покрывает все функции —
# старый список @chmod/@unlink/@rename/@mkdir/@fileperms не видел @fopen/@file_get_contents)
grep -rnE "@[a-z_]+\(" src/Module/GitIdentity/Infrastructure/Service/FilesystemTokenCacheService.php

# Все проверки проекта
make check
```

> Правило A (прогон): команды прогоняются исполнителем после реализации. Состояние на
> 2026-12-18: в сервисе 9 подавлений `@`, у каждого комментарий причины `// @:` (9/9 —
> проверено grep'ом выше); `make check` — финальный полный прогон после кодового коммита
> (маркер коммитится последним, P-3 ревью).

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
| 2026-12-18 | Бэкендер Левша (pi@glm-5.3-flash~max) | Реализация N-1…N-4, N-6, N-8, N-9 + закрытие R-1/O-2 ревью от 2026-12-18: `fstat($handle)` вместо `fileperms` (N-1), режимы `chmodFails`/`statFails` в RecordingCacheStreamWrapper (N-2 и ветка `stat === false` — O-2), событие `chmod:%o:<key>` (N-3), строгий замок класса исключения (N-9), assert заменён на проверку состава «файловой системы» (N-4 — вариант ревью), причины `// @:` для всех 9 подавлений (N-6/R-1), константа к началу класса (N-8). Для `stat === false` выделен отдельный текст исключения `Failed to verify cache file permissions` — разные причины отказа не смешиваются в диагностике (конвенция exception.md: сообщение информативно). Тесты модуля: 159 тестов / 408 ассертов зелёные, psalm/phpcs зелёные. |
| 2026-12-18 | Бэкендер Левша (pi@glm-5.3-flash~max) | Осознанное отступление по N-6 (разбор — §7.2 ревью): подавления `@` в FilesystemTokenCacheService — постоянный fail-safe контракт credential-кода (результат каждого вызова проверяется явно, ошибки не маскируются), НЕ временные; новых подавлений нет (10 → 9, `@fileperms` устранён вместе с N-1), у каждого причина. Требование чек-листа о техдолг-задаче применимо только к временным подавлениям (phpmd-suppressions-guidelines), поэтому задача техдолга по ним не создаётся — решение ревьювера Пуаро от 2026-12-18: `docs/agents/reports/code-reviewer-backend/2026-12-18_16-20_git-identity-review-nits-review.md`. |
| 2026-12-18 | Бэкендер Левша (pi@glm-5.3-flash~max) | `stream_stat()` в RecordingCacheStreamWrapper — не расширение scope, а выполнение требования риска §7 («stream wrapper должен корректно обрабатывать `fstat` — проверить `stream_stat`»): файл wrapper уже в scope §2 (N-2, N-3), необходимость метода доказана мутацией M3 (§8 ревью). |
