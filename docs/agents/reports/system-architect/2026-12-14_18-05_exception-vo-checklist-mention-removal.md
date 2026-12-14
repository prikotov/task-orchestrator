# Удаление «и в VO» из чек-листа ревью exception.md (решение владельца, продолжение)

**Роль:** Архитектор Гэндальф
**Дата:** 2026-12-14
**Объект:** `docs/conventions/core-patterns/exception.md` (task-orchestrator) и зеркало `coding-standard/docs/conventions/core-patterns/exception.md`
**Задача:** решение владельца по остаточному упоминанию из отчёта `2026-12-14_18-03_exception-vo-mention-removal.md` — убрать дублирование запрета для Value Object в чек-листе exception.md; правило полностью покрыто value-object.md (общие правила, строка 21; чек-лист, строка 151)

---

## 1. Выполненная правка

Строка 177 (чек-лист ревью), единственное изменение в файле:

* Было: `…в остальных слоях и в VO — проектное исключение с интерфейсом.`
* Стало: `…в остальных слоях — проектное исключение с интерфейсом.`

Грамматика сохранена, иных изменений текста нет. Смысл запрета не ослаблен: безусловный запрет непосредственного `\InvalidArgumentException` для VO действует через value-object.md в любом слое.

## 2. Остаточные упоминания

`grep "VO\|Value Object" docs/conventions/core-patterns/exception.md` — **0 совпадений** (grep exit 1). Упоминаний Value Object / VO в exception.md не осталось.

## 3. Размер и синхронизация зеркала

* Размер exception.md: **11429 → 11420 байта** (−9 байт, ровно удалённый фрагмент «и в VO »).
* До правки зеркало (`/home/dp/MyProjects/coding-standard`, ветка `task/docs-align-exception-examples`) побайтно совпадало с оригиналом (`cmp`).
* После правки файл скопирован в зеркало: `cmp` — идентично; `diff -rq docs/conventions` между проектами — расхождений нет.
* Коммит не выполнялся (по требованию задачи). В coding-standard изменение остаётся незакоммиченным (`M docs/conventions/core-patterns/exception.md`); каталог `docs/conventions/` в task-orchestrator исключён из git, канонический носитель — coding-standard.

## 4. Проверки

* `composer check` (task-orchestrator) — ✓ All checks passed (md-links по 529 файлам, валидация conventions по 76 файлам).
* `make md-links` — ✓ All internal links valid (529 файлов).
* PHPUnit/Psalm пропущены по исключению: правка строго документационная (`docs/conventions/*.md`), код, конфигурации и скрипты не затронуты.
* Наблюдение (не блокирует, существовало до правки, зафиксировано в предыдущем отчёте): предупреждение composer «You made a reference to a non-existent script @test» — итог проверок зелёный; при желании — отдельная задача техдолга.

## Риски и допущения

* Риск минимальный: удаление дублирующей формулировки, действующий запрет value-object.md не изменён.
* Допущение (как в предыдущем отчёте): зеркалом считается рабочий репозиторий `/home/dp/MyProjects/coding-standard`; копия в `vendor/prikotov/coding-standard` — установленный пакет, не синхронизировалась.
* В coding-standard присутствует незакоммиченный посторонний каталог `tmp/` (существовал до правки) — не трогал.
