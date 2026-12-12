# Ревью переноса: публикация конвенций CLI-исключений в пакет coding-standard

- **Дата:** 2026-12-11 10:47
- **Роль:** Технический писатель Остап
- **Ревьюируемое:** ветка `task/publish-exception-cli-conventions` репозитория `/home/dp/MyProjects/coding-standard` (пакет `prikotov/coding-standard`)
- **Трекеры:** `task-orchestrator/todo/TASK-docs-publish-exception-cli-conventions.todo.md`, `coding-standard/todo/TASK-docs-publish-exception-cli-conventions.todo.md`
- **Источник переноса:** PR [task-orchestrator #566](https://github.com/prikotov/task-orchestrator/pull/566) — MERGED, reviewDecision: APPROVED

## Вердикт

**Одобряю.** Перенос механический и без искажений: обе конвенции побайтово совпадают с утверждёнными источниками, дельта ветки чистая, трекер заполнен по регламенту пакета, все документационные проверки пакета зелёные. Запросов на изменение текста нет.

## Результаты по пунктам проверки

### 1. Перенос без искажений — ✅ пройдено

`cmp` обеих пар файлов: побайтовое совпадение (IDENTICAL):

- `coding-standard/docs/conventions/core-patterns/exception.md` ↔ `task-orchestrator/docs/conventions/core-patterns/exception.md`;
- `coding-standard/docs/conventions/layers/presentation/console-command.md` ↔ `task-orchestrator/docs/conventions/layers/presentation/console-command.md`.

Дополнительная верификация источника: в task-orchestrator ветка `main`, рабочее дерево по `docs/conventions/` чистое, PR #566 в состоянии MERGED/APPROVED — значит, источники действительно утверждённые, а не промежуточные правки.

### 2. Дельта ветки против master — ✅ пройдено, с одним процессным замечанием

- Коммитов поверх `master` нет: `git log master..HEAD` пуст, `git diff master...HEAD` пуст. HEAD ветки = HEAD master (`c910904`).
- Вся дельта — незакоммиченное рабочее дерево: ровно два файла конвенций (`exception.md` — 180 строк, `console-command.md` — 274 строки; суммарно +66/−20) плюс неотслеживаемый трекер пакета. Посторонних правок нет: `config/`, `src/`, `bin/`, `index.md` — не тронуты.
- ⚠️ Замечание (процессное, не текстовое): в рабочем дереве лежит незакоммиченный каталог `tmp/` (черновики прошлых задач: `pr-body-cognitive-complexity.md`, `release-v0.35.0.md`, `release-v0.35.1.md`). Он не входит в `.gitignore` пакета — при `git add .` владельцем рискует уехать в PR мусор. Трекер задачи декларирует дельту «два файла + трекер». Рекомендация: не добавлять `tmp/` при коммите (или почистить каталог). Текстам не вредит, на вердикт не влияет.

### 3. Трекер пакета — ✅ пройдено

- Строгая валидация: `php vendor/bin/todo-md validate todo/TASK-docs-publish-exception-cli-conventions.todo.md --strict` → 0 ошибок, 0 предупреждений. Валидация всего каталога `composer validate-todo` → 4 файла, 0 ошибок.
- Front matter полный: `type: docs`, `value: V2`, `complexity: C2`, `priority: P2`, `author`/`assignee`, `created`/`started` в формате `YYYY-MM-DD HH:MM:SS (unix_ts)`, `branch` заполнен, `status: in_progress`.
- Секции 0–9 на месте (Human Brief, цель SMART, контекст и Out of scope, MoSCoW, план, DoD, самопроверка, риски, источники, комментарии), раздел «История изменений» — три записи с корректным форматом дат, отражают реальный ход работы.
- Ссылки на источник корректны: [PR task-orchestrator #566](https://github.com/prikotov/task-orchestrator/pull/566) (полный URL, сущность реально MERGED), указаны исходная задача `TASK-docs-exception-conventions-cli-boundary` и внешний трекер публикации в task-orchestrator (файл существует).
- Пустой `pr` — корректно: статус `in_progress`, план шага 3 прямо относит заполнение `pr` и перевод в `review` на момент после коммита владельцем. Противоречий с регламентом `todo/AGENTS.md` нет.

### 4. Правила документации пакета — ✅ пройдено

Для обоих изменённых файлов (`AGENTS.md`, раздел «Правила написания документации»):

- Front matter: `name`, `type: rule`, `description` — присутствуют (плюс штатное для пакета поле `package`).
- Обязательная структура `type: rule`: «Общие правила», «Зависимости», «Расположение», «Как используем», «Пример», «Чек-лист» — подтверждено `composer validate-docs` (All required sections present).
- Относительные ссылки между конвенциями (`exception.md` → `console-command.md` и обратно) валидны — `composer validate-md-links` (All internal links valid).
- Доля англицизмов 1,9% — `composer validate-language --strict` проходит.
- Индекс `docs/conventions/index.md` обновлять не требовалось: новые файлы не добавлялись, оба документа уже проиндексированы.
- Псевдокод запрещён — примеры в конвенциях реальные PHP с `<?php` и `declare(strict_types=1);` (не менялись переносом).

### 5. Проверки пакета — ✅ пройдено (выборочно)

Перепроверено вручную на текущем рабочем дереве:

| Проверка | Результат |
|---|---|
| `composer validate-docs` | ✓ All checks passed |
| `composer validate-md-links` | ✓ All internal links valid |
| `composer validate-language --strict` | ✓ highest ratio 1.9% |
| `composer validate-todo` | ✓ 4 файла, 0 ошибок |
| `todo-md validate --strict` (трекер) | ✓ 0 ошибок, 0 предупреждений |

Полный `composer check` (тесты, sniff-тесты, PHPStan, PHPCS) не перезапускался — по условию ревью достаточно выборочной проверки, а в трекере (раздел 9) зафиксирован зелёный прогон: 345 тестов, 1050 утверждений. Код при переносе не менялся, поэтому риска для неперепроверенных проверок нет.

## Замечания и запросы на изменения

Текстовых замечаний нет — перенос не искажает утверждённые тексты, и по условию задачи смысловая редактура запрещена.

Единственное замечание — процессное, владельцу на этапе коммита:

1. **Не включать `tmp/` в коммит** (файл: рабочий каталог `tmp/`, не в `.gitignore`). Каталог содержит черновики прошлых задач и не заявлен в дельте трекера. Достаточно не добавлять его при `git add`; отдельной правки не требует.

## Примечания

- Коммиты и push не выполнялись — по условию задачи (владелец коммитит сам; это зафиксировано и в Won't Have трекера пакета).
- Состояние «ветка без собственных коммитов, дельта в рабочем дереве» — ожидаемое по постановке, не дефект.
