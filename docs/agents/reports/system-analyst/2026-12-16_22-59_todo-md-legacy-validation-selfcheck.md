# Самопроверка правок TASK-chore-todo-md-legacy-validation (ветка task/todo-md-legacy-validation)

**Роль:** Аналитик Шерлок
**Дата:** 2026-12-16
**Объект:** 12 файлов каталога `todo/` (11 правок + перемещение самой задачи из `todo/backlog/` в `todo/`), ветка `task/todo-md-legacy-validation`
**Задача:** TASK-chore-todo-md-legacy-validation

---

## Вердикт

**Подтверждаю: правки полны, соответствуют постановке. В ходе самопроверки найден и устранён один edge case** — битая навигационная ссылка в ретро-документе, следствие перемещения файла задачи (детали в п. 4). Коммит не выполнялся (по условию проверки).

## 1. Полнота (git status / git diff)

`git status` — ровно 12 логических позиций, все в `todo/`, вне скоупа не тронуто:

- 5 backlog-файлов с ошибками валидатора: `TASK-feat-parallel-execution`, `TASK-feat-docker-sandboxing`, `TASK-feat-dag-orchestration`, `TASK-chore-packagist-register`, `TASK-chore-watch-subagent-log-cleanup`.
- 6 активных файлов с предупреждениями формата акторов: `EPIC-research-agent-frameworks-comparison`, `EPIC-research-approaches-comparison`, `EPIC-research-coding-agents-comparison`, `EPIC-research-orchestration-articles`, `TASK-research-afactory`, `backlog/TASK-techdebt-git-identity-hardening`.
- Сама задача `TASK-chore-todo-md-legacy-validation` — перемещена из `todo/backlog/` в `todo/` (в git: `D` старый путь + untracked новый; при коммите зафиксируется как rename). Перемещение корректно по `todo/AGENTS.md`: задача вышла из бэклога в исполнение (`in_progress`).
- `todo/done/`, `todo/cancelled/`, код, конфиги — не затронуты. `git diff --stat`: 12 файлов, +192/−161, только markdown.

## 2. Соответствие постановке (Must Have / Won't Have)

- 🔴 Must Have 1: валидатор — 0 ошибок — выполнено (см. п. 4).
- 🔴 Must Have 2: 5 backlog-файлов структурированы — добавлены секции Human Brief (Problem/Solution Sketch/Expected Result), Won't Have, Verification; `priority` P4→P3 (dag-orchestration, docker-sandboxing — P3 из канона P0–P3); `depends_on` у dag-orchestration приведён к plain ID `TASK-feat-parallel-execution` (цель существует в `todo/backlog/`); `author` заполнен каноном «Тимлид Алекс (pi)». Содержание сохранено: секции выводятся из исходных Job Story / Context / Границ, факты не выдуманы (проверено сличением с HEAD).
- 🔴 Must Have 3–4: формат акторов нормализован в 6 файлах, предупреждения устранены.
- ⚫ Won't Have соблюдён: архив не тронут; код пакета todo-md не менялся; предупреждения `pr`-URL (×2) и пустой `assignee` у живых ресёрч-эпиков (×1) не правились — ровно 3 оставшихся предупреждения валидатора.

## 3. Качество

- **Строки «История изменений»: программная сверка старой и новой версий всех 11 файлов — 94 пары строк.** Совпадение по колонкам «дата» и «текст» во всех парах; отличалась только колонка актора (`Тимлид (Алекс)` → `Тимлид Алекс (pi)`, `Аналитик (Шерлок)` → `Аналитик Шерлок (pi)`, `Технический писатель (Гермиона)` → `Технический писатель Гермиона (pi)`, `Тимлид Алекс` (без агента) → `Тимлид Алекс (pi)`).
- **Комбинированная строка (единственное содержательное отличие):** `Тимлид (Алекс) + Пуаро + Локи` → актор `Тимлид Алекс (pi)`, участники перенесены в текст: «Постфактум ревью всех 11 отчётов через сабагентов (участие: Ревьювер Бэка Пуаро, Архитектор Локи)». Ничего не удалено, смысл сохранён — ровно предусмотренный риском №1 постановки механизм.
- Структура таблиц истории сохранена, включая исходные пустые строки-разделители и нехронологический порядок первых строк (записи не переписывались).
- Во все правленые файлы добавлена запись о нормализации с каноничным актором `Аналитик Шерлок (pi)`; в watch-subagent-log-cleanup — в формате его собственного списка (не таблицы), соответствует стилю файла.
- Новые Won't Have секции не противоречат исходникам: packagist-register — выведены из «Границ» («Не настраиваем CI pipeline / Phar publishing» сохранены в секции 2); dag-orchestration — «циклы в графе» (DAG ацикличен по определению); docker-sandboxing — Kubernetes/multi-container/GUI (в исходнике отсутствуют); parallel-execution — DAG отнесён к TASK-feat-dag-orchestration (согласовано с его Risks); watch-subagent-log-cleanup — «авто-ротация не нужна» (дословно из исходной записи истории задачи).
- Факты в новых Human Brief подтверждены исходниками: docker-sandboxing «Security Policy отменён» (строка 26 старой версии), watch-subagent-log-cleanup «232 МБ / 1627 каталогов / до 201 МБ» (строки 37–38, 119–120 старой версии).
- Метаданные самой задачи: `author`/`assignee` — `Аналитик Шерлок (pi)` (канон: роли из `.todo-md.php` + агент `pi`), `priority` P3, `depends_on` пуст (автономная задача), `branch`/`started` заполнены, статус `in_progress`.

## 4. Edge cases

- **Ссылка в packagist-register:** файл лежит в `todo/backlog/`, ссылка исправлена `../docs/...` → `../../docs/research/rfc/cli-distribution-rfc.md`; от каталога файла это `todo/backlog/` → корень → `docs/research/rfc/cli-distribution-rfc.md`. Файл существует (12633 байта). Цель ссылки не менялась.
- **Чекбоксы самой задачи:** Must Have 4/4 `[x]`, план 5/5 `[x]`, DoD 2/2 `[x]`, Verification `[x]`.
- **Побочный эффект перемещения задачи (найден и исправлен):** `make md-links` после перемещения упал — навигационная markdown-ссылка в `docs/agents/team-retro/2026-11-28_11-27-getroundfiles-contract-task.md:65` указывала на старый путь `../../../todo/backlog/TASK-chore-todo-md-legacy-validation.todo.md`. Исправлена на `../../../todo/TASK-chore-todo-md-legacy-validation.todo.md` (цель не менялась, только путь). Это 13-й файл — вне исходного списка 12, но обязательное сопровождение перемещения (эквивалент автоактуализации ссылок, которую `todo-md done` делает сам; при ручном переносе делается вручную). Второе вхождение старого пути в `docs/agents/team-retro/2026-12-12_18-47-exception-cli-conventions-chain.md:52` — inline-код в исторической записи ретро («доказательство…», состояние на 2026-12-12), не ссылка: не правится, историческая точность сохранена.
- **После фикса:** `make md-links` — ✓ All checks passed; `php vendor/bin/todo-md validate` — 0 ошибок, 3 предупреждения (вне скоупа).
- **Валидатор:** `php vendor/bin/todo-md validate` — `Validated 23 file(s): 0 error(s), 3 warning(s)`. Все 12 правленых файлов — ✓. Три предупреждения — точно вне скоупа по Won't Have: `assignee` пуст при `in_progress` у `EPIC-research-agent-frameworks-comparison`; `pr` не http(s) URL у `EPIC-research-agent-frameworks-comparison` и `EPIC-research-coding-agents-comparison`. Заявление в секции Verification задачи («0 ошибок, 3 предупреждения вне скоупа: pr-URL ×2, пустой assignee ×1») подтверждено фактическим прогоном.
- **Ссылки на задачу в документах:** grep по `todo/backlog/TASK-chore-todo-md-legacy-validation` — 2 вхождения; ссылка в ретро от 2026-11-28 исправлена (см. выше), упоминание в ретро от 2026-12-12 — inline-код в исторической записи, не правится.

## Наблюдения (без запросов на изменения)

1. packagist-register: границы «Не настраиваем CI pipeline / Phar publishing» теперь продублированы в секции 2 (Границы) и в новой Won't Have — следствие неразрушающего добавления секций («содержание сохраняется»); допустимо.
2. Записи о нормализации используют единую формулировку «(author/assignee и строки „История изменений“)» и в файлах, где front matter уже был каноничным и менялись только строки истории (afactory, approaches, orchestration-articles) — формулировка описывает тип операции, не ложное утверждение о конкретном файле.
3. Перемещение задачи в git пока выглядит как `D` + untracked; при коммите тимлидом зафиксируется как rename — действий не требует.

## Метод проверки

`git status --short`, `git diff` / `git diff --stat` / `git show HEAD:<file>`, программная построчная сверка колонок таблиц истории (Python, 94 пары), сверка фактов новых секций с HEAD-версиями, `ls` целевого файла ссылки, `php vendor/bin/todo-md validate`, `make md-links`, grep по старому пути задачи. Внешние источники не использовались.

## Итоговое состояние ветки (для тимлида, без коммита)

- 12 файлов каталога `todo/` по скоупу задачи (включая rename самой задачи).
- 13-й файл — `docs/agents/team-retro/2026-11-28_11-27-getroundfiles-contract-task.md` (только путь в одной ссылке).
- Отчёт самопроверки — `docs/agents/reports/system-analyst/2026-12-16_22-59_todo-md-legacy-validation-selfcheck.md` (untracked, включить в коммит ветки по усмотрению тимлида).
