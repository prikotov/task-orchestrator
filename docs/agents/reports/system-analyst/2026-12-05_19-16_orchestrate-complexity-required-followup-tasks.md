# Постановки двух задач из TASK-fix-orchestrate-complexity-required

**Роль:** Аналитик Шерлок
**Дата:** 2026-12-05
**Объект:** `watch-subagent.sh` (встроенный PHP-фрагмент), модули ChainExecution и DynamicLoop, постановки задач в `todo/`
**Задача:** TASK-fix-orchestrate-complexity-required

---

## Итог

Подготовлены и опубликованы две постановки, вытекающие из раздела 9 черновика TASK-fix-orchestrate-complexity-required (владелец подтвердил заведение обеих задач 2026-12-05):

1. `TASK-fix-watch-subagent-task-file-complexity-required` — `todo/TASK-fix-watch-subagent-task-file-complexity-required.todo.md` (тип `fix`, `assignee` — Бэкендер Левша, `priority` P3).
2. `TASK-refactor-orchestration-complexity-invariants` — `todo/TASK-refactor-orchestration-complexity-invariants.todo.md` (тип `refactor`, `assignee` — Архитектор Гэндальф, `priority` P3).

Обе постановки прошли `php vendor/bin/todo-md validate <ID> --strict` без ошибок и предупреждений. `make validate-todo` — 0 ошибок (64 предупреждения — до изменений, к новым файлам не относятся). `make md-links` — ровно 5 известных битых ссылок в `docs/agents/reports/code-reviewer-backend/2026-12-05_13-23_ci-drop-phpunit-duplicate-review.md` (чинятся в PR #552); новые битые ссылки файлами задач и отчёта не добавлены (в постановках на задачи ссылки — только по ID, пути к файлам — инлайн-кодом и проверенными относительными ссылками на конвенции). Код, документация и чужие файлы задач не менялись; сабагенты не запускались; коммитов нет.

## Дефект `watch-subagent.sh`: воспроизведение без запуска раннера

Метод: встроенный PHP-фрагмент (`load_role_profile`, строки ~270–447 скрипта) извлечён во временный каталог и запущен напрямую с переменными `ROLE_PROFILE_*` — раннер не выполнялся ни разу. Ориентир по вызову скрипта в тестах — `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php`.

Факт (2026-12-05): файл задачи **без поля** `complexity` → резолв-строка `C0`, базовая команда профиля, `exit=0` — молчаливый запасной уровень вопреки контракту скрипта (строки 42–46, 224–236) и контракту PR #479.

Полная матрица (факт → ожидание после задачи):

| Случай | Факт 2026-12-05 | Ожидание |
|---|---|---|
| Поле есть и валидно (`C4`) | `exit 0`, резолв `C4`, команда C5 (лестница отклонений) | без изменений |
| Поле отсутствует | **`exit 0`, молча `C0` — дефект** | отказ до запуска, `exit 2`, сообщение с файлом задачи и полем |
| Поле пустое (`complexity:`) | **молча `C0` (в конце файла) либо `Invalid complexity "---"` (перед `---`) — дефект** | тот же отказ, что для отсутствующего/невалидного |
| Поле невалидно (`abc`) | `Invalid complexity "abc" ...`, `exit 2` | без изменений |
| Файл не найден | `Expected exactly one file for task ...`, `exit 2` | без изменений |
| `--complexity` явно (+ файл без поля) | `exit 0`, резолв `C2` — приоритет explicit | без изменений |

Дополнительно к сводке тимлида найден граничный случай: **пустое поле** `complexity:` в конце файла тоже даёт молчаливый `C0`; пустое поле перед `---` даёт ошибку с вводящим в заблуждение текстом `Invalid complexity "---"` (regex `\s*` переносит разбор на следующую строку). Оба случая включены в матрицу требований задачи 1.

## Инвентарь технического долга: проверка поиском

Все позиции сводки подтверждены `grep`-ом по `src/Module/ChainExecution` и `src/Module/DynamicLoop` (default-параметры `int $complexity = 3`, `?? 3`, `DEFAULT_COMPLEXITY`). Одна ошибка исходной сводки исправлена: файл `src/Module/DynamicLoop/Domain/Service/ChainConfigMapperInterface.php` не существует — фактический класс `src/Module/DynamicLoop/Domain/Service/DynamicLoopConfigMapperInterface.php:25`. Подтверждено, что `src/Module/DynamicLoop/Integration/Service/ChainExecution/DynamicExecutionStrategy.php:125` — законный resume-источник (уровень из состояния сессии), а не запасной вариант: в постановке зафиксировано его сохранить. Пункт 3 из Q4 отчёта Гэндальфа (политика legacy `session.json`) в объём не включён: по Q5 отчёта Локи поведения «legacy = C3» не существует — `ChainSessionWriter` уже отклоняет сессии без поля (`ChainSessionWriterResumeComplexityTest`).

## Документация к правке (задача 1, поиском по слову `complexity`)

`docs/agents/skills/run-subagent/SKILL.md` (строки 36, 42, 47–50, 82–83), `docs/agents/skills/run-subagent/README.md` (48, 51, 57, 133), `docs/agents/skills/epic-via-subagents/SKILL.md` (176–178), `docs/agents/skills/task-via-subagents/SKILL.md` (54, 192), `docs/guide/roles.md` (153), `docs/guide/troubleshooting.md` (разделы о запуске агентов), `CHANGELOG.md` (новая запись с пометкой об ужесточении контракта). Исторические файлы (прошлые записи CHANGELOG, отчёты, ретро) не переписывать.

## Самопроверка отчёта

- ✅ `php vendor/bin/todo-md validate TASK-fix-watch-subagent-task-file-complexity-required --strict` и `... TASK-refactor-orchestration-complexity-invariants --strict` — прогнаны автором: 0 ошибок, 0 предупреждений.
- ✅ `make validate-todo` — прогнано автором: 17 файлов, 0 ошибок.
- ⚠️ `make md-links` — прогнано автором до и после записи отчёта: красный только из-за 5 известных битых ссылок в `docs/agents/reports/code-reviewer-backend/2026-12-05_13-23_ci-drop-phpunit-duplicate-review.md` (PR #552); новые битые ссылки не добавлены. Полностью зелёный станет после PR #552 — прогонят в этом PR.
- ❌ `vendor/bin/phpunit` / `vendor/bin/psalm` — не прогонялись: постановки не меняют код (правки только в `todo/` и этом отчёте). Критерии прогонов закреплены в разделах 5–6 обеих задач; прогонят исполнители задач.

## Открытые вопросы и допущения

1. **Текст ошибки о недостающем поле (задача 1).** Автор предлагает `Missing complexity in task "<TASK-ID>": expected "complexity: C0-C5" or explicit --complexity.` (согласован смыслом с TASK-fix-orchestrate-complexity-required); финальную формулировку фиксирует исполнитель в PR, ревью — Ревьюер Бэка Пуаро.
2. **Форма инварианта (задача 2).** Обязательный параметр vs тип, исключающий «не задано»; разделение контрактов старта и продолжения vs проверка связки уровня и resume на границе Application — решение проектирует Архитектор Гэндальф до правки кода (закреплено в `assignee` по решению владельца 2026-12-05; реализацию ведёт бэкендер по матрице `refactor`).
3. **Старые `session.json` (задача 2).** Если в `var/sessions` есть сессии без поля `complexity` — решение по ним (явный уровень или отказ) выносится в отдельную задачу; проверку каталога выполняет исполнитель при старте.
4. **Очерёдность.** Задача 1 не имеет жёсткой зависимости от TASK-fix-orchestrate-complexity-required (разные файлы, порядок «сразу за/перед» — на выбор исполнителя, рекомендация Локи), поэтому `depends_on` не установлен; задача 2 — `depends_on: TASK-fix-orchestrate-complexity-required` (инвентарь может сместиться после её слияния).
5. **Оценки.** Задача 1: `value` V2 (латентный дефект — все 171 файл задач репозитория содержат поле; ценность — защита контракта и качества запусков), `complexity` C1 (правка одного скрипта + его интеграционного теста). Задача 2: `value` V2 (надёжность и поддерживаемость), `complexity` C3 (два модуля, три слоя, обязательное архитектурное решение; исполнитель вправе скорректировать до C2 при механическом варианте).
6. **Допущение по идентификаторам.** В отчётах архитекторов задачи названы как «отдельная fix-задача для bash-C0» и `TASK-techdebt-orchestration-complexity-invariants`; владелец утвердил IDs `TASK-fix-watch-subagent-task-file-complexity-required` и `TASK-refactor-orchestration-complexity-invariants` (2026-12-05). Задача 1 не является повтором уже реализованной TASK-fix-watch-subagent-complexity-required (PR #479) — она закрывает оставшийся путь «файл задачи без поля».

## Источники

- `todo/backlog/TASK-fix-orchestrate-complexity-required.todo.md` — раздел 9 (черновик постановки, решения владельца).
- `docs/agents/reports/system-architect-gandalf/2026-12-05_16-42_orchestrate-complexity-required-design.md` — Q4, Q6.
- `docs/agents/reports/system-architect-loki/2026-12-05_16-45_task-fix-orchestrate-complexity-required-consultation.md` — Q2.3–Q2.5, Q4, Q5.
- PR #479 (v0.15.0/v0.15.1) — контракт обязательного уровня сложности для `watch-subagent.sh`.
