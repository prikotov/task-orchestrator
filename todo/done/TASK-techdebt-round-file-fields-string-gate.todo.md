---
type: fix
created: 2026-11-29 04:13:58 (1795925638)
due: 
started: 2026-11-29 04:35:22 (1795926922)
completed: 2026-11-29 05:18:19 (1795929499)
cancelled: 
value: V1
complexity: C1
priority: P3
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Тимлид Алекс (pi)
assignee: Бэкендер Левша (pi)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/round-file-fields-string-gate
pr: https://github.com/prikotov/task-orchestrator/pull/534
status: done
---

# TASK-techdebt-round-file-fields-string-gate: is_string-гейты для response_file/error_file и типизация system/user/role в parseRoundFiles()

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Наблюдение CR-4 ревью Пуаро ветки `task/round-error-message-string-gate` (отчёт от 2026-11-29, probe на копии сессии в `/tmp`): гейт `is_string` в `parseRoundFiles()` закрыл только `error_message` (сестринская задача `TASK-techdebt-round-error-message-string-gate`). Опциональные строковые поля формы `error?: string` и `response?: string` по-прежнему пропускают не-строки: `error_file: 123` → в форме `error === 123 (int)`, после перезаписи в `session.json` снова `123`; `response_file: 456` → `response === 456 (int)`. Тот же класс дефекта, что OBS-1 ревью PR #530.
- Дополнительно: утверждение о «кастах по конвенции формы» для неопциональных полей фактически неверно — `system`/`user`/`role` (`ChainSessionWriter.php:332-333`) кастов не имеют: `system_prompt_file: 789` даёт `system === 789 (int)` в форме при объявленной форме `system: string`.
- Форма записи канонизирована в `DynamicLoopSessionReaderInterface::getRoundFiles()`; passthrough не-строк нарушает declared shape так же, как это было для `error_message`.

### Варианты или путь решения (Solution Sketch)
- В `parseRoundFiles()` добавить `is_string`-гейты для `response_file`/`error_file` симметрично гейту `error_message`: значение не строкового типа (включая `null`) ведёт себя как отсутствие ключа — в форму не попадает и при перезаписи не восстанавливается. Контракт `'' ≡ «нет артефакта»` (пустая строка = отсутствие) сохраняется.
- Для `system`/`user`/`role` — приведение к объявленной форме: не-строка (включая `null`) ведёт себя как отсутствие ключа → fallback `''` (текущий семантика `?? ''` сохраняется для строк); деталь реализации — на усмотрение исполнителя по конвенциям формы.
- Дополнить док-гарды (`parseRoundFiles()`, `resumeSession()`) описанием гейтов (только текст).
- Закрепить unit-тестами с мутационной проверкой (удаление гейта роняет тест), по образцу тестов `ChainSessionWriterStateResetTest`.

### Ожидаемый результат (Expected Result)
- Все опциональные строковые поля раунда (`error_message`, `error`/`error_file`, `response`/`response_file`) в `parseRoundFiles()` защищены `is_string`-гейтом; passthrough не-строк устранён.
- `system`/`user`/`role` гарантированно строки в форме при любых входных данных `session.json`.
- Поведение задокументировано док-гардами и закреплено unit-тестами с мутационной проверкой.
- Формат `session.json` и публичные контракты не меняются; статические аналитики и полный PHPUnit зелёные без новых подавлений.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> Как сопровождающий проекта, я хочу, чтобы разбор `session.json` приводил нестроковые значения всех строковых полей формы раунда к семантике «нет значения»/fallback, чтобы повреждённый или сторонний файл не приводил к нарушению формы `getRoundFiles()` и консистентности перезаписи.

### Цель по SMART (Goal)
- **S — конкретно:** добавить `is_string`-гейты для `response_file`/`error_file` и fallback-типизацию `system`/`user`/`role` в `parseRoundFiles()`, дополнить док-гарды, закрепить unit-тестами.
- **M — измеримо:** мутация «удалить гейт» роняет тест; probe-значения `error_file: 123` / `response_file: 456` / `system_prompt_file: 789` после resume отсутствуют в форме (или fallback `''`) и не возвращаются при перезаписи.
- **A — достижимо:** правки одного метода + тесты в существующих тестовых каталогах (`ChainSessionWriterStateResetTest`, при необходимости `ChainSessionWriterTest`); паттерн гейта и мутационных проверок готов в сестринской задаче.
- **R — релевантно:** закрывает CR-4 ревью ветки `round-error-message-string-gate` — завершает класс дефекта OBS-1 на всех полях формы.
- **T — ограничено во времени:** дедлайн не назначен (`P3`, backlog-приоритет очереди); одна итерация, один PR.

## 2. Контекст и Границы (Context and Scope)

*   **Где делаем:** `src/Module/DynamicLoop/Infrastructure/Service/ChainSessionWriter.php` (`parseRoundFiles()` — условия попадания `response`/`error` в форму и построения `system`/`user`/`role`; док-гарды в `parseRoundFiles()` и `resumeSession()` — только текст); тесты — `tests/Unit/Infrastructure/Service/Chain/`.
*   **Текущее поведение:** `response_file`/`error_file` попадают в форму при любом не-пустом значении независимо от типа; `system`/`user`/`role` строятся через `?? ''` без приведения типа.
*   **Прецеденты для гейтов:** `error_message` (гейт из сестринской задачи), `model`/`provider`/`thinking`/`invocation` — `isset() && is_string()`.
*   **Критичные конвенции:** [Infrastructure](../../docs/conventions/layers/infrastructure.md); [Тестирование](../../docs/conventions/testing/index.md).
*   **Границы (Out of Scope):** не менять формат `session.json` и публичные контракты (`getRoundFiles()`, `resumeSession()`); не менять нормализацию пустой строки `''` для `error_message` и семантику `'' ≡ «нет артефакта»` для `response_file`/`error_file`; не трогать сторож- и roundtrip-тесты PR #527/#530; не вводить подавления Psalm/PHPStan.

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [x] `parseRoundFiles()`: значения `response_file`/`error_file` не строкового типа не попадают в форму `getRoundFiles()` (семантика «нет артефакта», симметрично гейту `error_message`); `system`/`user`/`role` — гарантированно `string` (не-строка ≡ отсутствие ключа → fallback `''`); unit-тесты с мутационной проверкой (удаление гейта роняет тест).
- [x] Док-гарды в `parseRoundFiles()` и `resumeSession()` дополнены описанием гейтов (только текст).
- [x] `vendor/bin/psalm --no-progress`, `vendor/bin/phpstan analyse --no-progress`, полный `vendor/bin/phpunit` — зелёные без новых подавлений.
### ⚫ Won't Have (Не будем делать)
- [x] Не менять формат `session.json` и публичные контракты (`getRoundFiles()`, `resumeSession()`) — подтверждено ревью: `writeSessionJson()` и публичные интерфейсы не тронуты.
- [x] Не менять нормализацию пустой строки `''` (`''` ≡ «нет сообщения»/«нет артефакта» — контракт закреплён PR #530) и не трогать сторож- и roundtrip-тесты PR #527/#530 — подтверждено: гейты сохраняют `!== ''`, сторож- и roundtrip-тесты зелёные.

## 4. План реализации (Implementation Plan)
1. [x] Добавить `is_string`-гейты для `response_file`/`error_file` и fallback-типизацию `system`/`user`/`role`. **Проверка:** unit-тесты зелёные; мутация «убрать гейт» роняет тест — подтверждено фактически (исполнителем, обоими ревьюверами и верификацией).
2. [x] Дополнить док-гарды (текст). **Проверка:** описание соответствует коду — сверено построчно на ревью.
3. [x] Прогнать `vendor/bin/psalm --no-progress`, `vendor/bin/phpstan analyse --no-progress`, `vendor/bin/phpunit`. **Проверка:** зелёные, без новых подавлений.
4. [x] Оформить отдельный PR по Conventional Commits, обновить задачу (История изменений).

## 5. Критерии приёмки (Definition of Done)
- [x] Тесты добавлены и подтверждены мутационной проверкой.
- [x] Диф ограничен `ChainSessionWriter.php` + тесты + задача (+ отчёты ревью).
- [x] Статический анализ и полный PHPUnit зелёные; отдельный PR от актуального `main`; задача переведена в `done` по регламенту.

## 6. Самопроверка (Verification)

```bash
vendor/bin/psalm --no-progress                                     # ожидаемый вывод: No errors found!; фактический: No errors found! ✅
vendor/bin/phpstan analyse --no-progress                           # ожидаемый вывод: [OK] No errors; фактический: [OK] No errors (level 8) ✅
vendor/bin/phpunit tests/Unit/Infrastructure/Service/Chain/        # ожидаемый вывод: OK; фактический: OK (171 tests, 649 assertions) ✅
vendor/bin/phpunit                                                 # ожидаемый вывод: OK, регрессий нет; фактический: OK — 1801 тест / 5520 утверждений / 2 предсуществующих skip (PHAR-смоки, вне дифа) ✅
php vendor/bin/todo-md validate TASK-techdebt-round-file-fields-string-gate # ожидаемый вывод: 0 errors; фактический: 0 error(s), 0 warning(s) ✅
```

Мутационные проверки выполнены фактически на всех этапах (реализация → самопроверка → ревью → верификация): удаление каждого гейта роняет ровно заявленный тест, включая поштучные мутации «вернуть только `role` к `?? ''`» (CR-1, исправлено `role: null` → `role: 42`) и «снять `!== ''`» (QA-1, добавлен 4-й тест на `''`-контракт `response_file`/`error_file`).

Дополнительно: `make check` — все проверки (phpstan, deptrac, psalm, phpmd, phpcs, md-links, validate-todo/roles/language, tests) — зелёный; маркер `.make-check.json` закоммичен после кодового коммита.

## 7. Риски и зависимости (Risks and Dependencies)
- Риск: сторона, записавшая в `session.json` нестроку в `response_file`/`error_file`, перестанет видеть её в форме — принимается: форма декларирует `response?: string`/`error?: string`, нестрока вне контракта.
- Риск: гейты меняют поведение перезаписи для повреждённых файлов — соответствует семантике «нет артефакта»; тело файла артефакта при наличии валидного пути сохраняется.
- Зависимости: строится поверх состояния `main` после сестринской задачи `TASK-techdebt-round-error-message-string-gate` (гейт `error_message`) — выполнять после её слияния, от актуального `main`.

## 8. Источники (Sources)
- [Ревью ветки round-error-message-string-gate (CR-4, probe)](../../docs/agents/reports/code-reviewer-backend/2026-11-29_11-06_round-error-message-string-gate-review.md)
- Сестринская задача: `TASK-techdebt-round-error-message-string-gate` (гейт `error_message`, паттерн тестов и мутационных проверок)

## 9. Комментарии (Comments)
- Задача создана Тимлидом по CR-4 ревью ветки `task/round-error-message-string-gate` (решение по оформлению расхождения — вариант «б»: отдельная задача техдолга; код ветки сестринской задачи правками не затрагивается).
- Оценка консервативная: V1/C1/P3 — тот же паттерн, что в сестринской задаче.

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-11-29 04:13:58 (1795925638) | Тимлид Алекс (pi) | Создание задачи |
| 2026-11-29 | Бэкендер Левша (pi) | Реализация: гейты `is_string` для `response_file`/`error_file`, fallback-типизация `system`/`user`/`role`, док-гарды, unit-тесты с фактической мутационной проверкой (3 теста) |
| 2026-11-29 | Бэкендер Левша (pi) | Доработка по ревью: CR-1 (Пуаро) — `role: null` → `role: 42` (дискриминирующее значение); QA-1 (Хаус) — 4-й тест на `''`-контракт `response_file`/`error_file` (итого 4 теста / 36 утверждений); мутации перепроверены фактически |
| 2026-11-29 | Тимлид Алекс (pi) | Пайплайн завершён: самопроверка ✅, полное ревью Пуаро (одобрено) + верификация ✅, QA Хауса (одобрено) ✅, `make check` зелёный, PR #534, задача переведена в `done` |
