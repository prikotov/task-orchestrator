# Реализация и протокол S1 — TASK-build-local-check-proof-trailer (доработка по ревью)

**Задача:** `todo/TASK-build-local-check-proof-trailer.todo.md` (перенос доказательства локального `make check` с файла `.make-check.json` на commit-трейлер `Local-Check-Proof`)
**Ветка:** `task/build-local-check-proof-trailer` (база `main` = `900f302c`)
**Дата:** 2026-12-19
**Исполнитель:** Бэкендер Тони
**Статус:** доработка по ревью Пуаро (`docs/agents/reports/code-reviewer-backend/2026-12-19_13-43_local-check-proof-trailer-review.md`) — замечания N-1…N-5 закрыты; коммиты не выполняются (запрещены постановкой), финальный коммит с трейлером — за владельцем

---

## 1. Резюме доработки

- **N-1:** `docs/git-workflow/commits.md` (локальная git-ignored копия пакета `prikotov/git-workflow`, в PR не входит) — строки про старую механику маркера переписаны на трейлер; снято устаревшее исключение «merge-коммит с конфликтом маркера требует `--no-verify`» (маркера больше нет). В файле задачи R4/DoD переформулированы: поставляются `AGENTS.md` + `ci.yml` (+ `Makefile`/`bin`), `docs/git-workflow/` — копия пакета.
- **N-2:** протокол S1 сохранён настоящим отчётом (§2); в DoD добавлен пункт «R5 — условие merge (за владельцем)».
- **N-3:** добавлен интеграционный тест `prePushRejectsLegacyMarkerFile` — старый `.make-check.json` с верным sha `HEAD^` больше не принимается.
- **N-4:** `bin/local-check-proof` ищет трейлер построчно **только в теле** коммита (`git log -1 --format=%b` вместо `%B`): трейлер в subject-строке не считается доказательством. Добавлен тест `prePushRejectsTrailerInSubjectOnly`. Формулировка комментариев скрипта приведена в соответствие.
- **N-5:** опечатка в PHPDoc фикстуры исправлена: «постатрочный» → «построчный».

Целевой срез тестов после доработки: `vendor/bin/phpunit tests/Integration/Bin/` — 43 теста, 113 assertions, 2 skipped (средовые) — зелёный; `vendor/bin/phpcs tests/Integration/Bin/` — чисто; `sh -n bin/local-check-proof` — чисто.

## 2. Протокол S1 (сценарии на изолированном клоне)

**Подготовка клона** (системный `/tmp`, вне рабочего каталога проекта; удалён после прогона):

```bash
rm -rf /tmp/s1-protocol-clone
git clone --quiet /home/dp/MyProjects/task-orchestrator /tmp/s1-protocol-clone
cd /tmp/s1-protocol-clone
cp /home/dp/MyProjects/task-orchestrator/bin/local-check-proof bin/local-check-proof
cp /home/dp/MyProjects/task-orchestrator/Makefile Makefile   # финальные версии из рабочего дерева
BASE=$(git merge-base HEAD origin/main)                       # 900f302c — база PR
```

Запуск каждого сценария: `bin/local-check-proof "$BASE"` (прямой вызов скрипта — тот же бинарник, что дёргают pre-push-хук и CI-джоба).

| № | Сценарий (команды) | Ожидание | Факт | Вывод |
|---|---|---|---|---|
| a | код-коммит `src/Example.php` → sha `c66a15d8`; `git commit --allow-empty -m 'docs(todo): final commit with trailer' -m "Local-Check-Proof: $CODE"` | pass | exit 0: «Локальный make check подтверждён: трейлер ссылается на c66a15d8…» | ✅ |
| b | код-коммит `src/Second.php`, трейлера нет | fail | exit 1: `::error::В PR правки кода, но в теле HEAD-коммита нет строки "Local-Check-Proof: <40 hex>"…` | ✅ |
| c | трейлер на чужой sha (`HEAD~3` = `269897f4`) | fail | exit 1: «Трейлер ссылается на 269897f4…, а последний кодовый коммит ветки (HEAD^) — aecfe7d0…» | ✅ |
| d | две строки трейлера в теле (два `-m` с одинаковым трейлером) | fail | exit 1: «В теле HEAD-коммита несколько строк Local-Check-Proof (2) — оставь ровно одну» | ✅ |
| e | мусорный формат: `-m 'Local-Check-Proof: abc123'` | fail как отсутствие | exit 1: «нет строки … <40 hex>» | ✅ |
| f | docs-only: ветка `s1-docs` от `origin/main`, коммит только `docs/note.md` | pass без трейлера | exit 0: «Правок кода нет (доки/todo) — make check не требуется, трейлер не проверяется» | ✅ |
| g | трейлер **только в subject**: `git commit --allow-empty -m "Local-Check-Proof: $CODE"` (один `-m`) | fail (N-4: тело-only) | exit 1: «нет строки … <40 hex>» | ✅ |
| h | старый `.make-check.json` с верным sha `HEAD^` (`9a374100…`) поверх код-коммита | fail (N-3: файл — не источник истины) | exit 1: «нет строки … <40 hex>» | ✅ |

Замечания к протоколу (честная фиксация):

- **Сценарий f** требует чистой ветки от `origin/main`: diff считается от базы PR, поэтому после кодовых коммитов docs-only коммит на той же ветке всё ещё содержит правки кода (первая попытка дала корректный fail «нет строки»; сценарий перезапущен на чистой ветке — результат выше).
- **Сценарий h**: `git reset --hard` при подготовке откатил и некоммиченную копию скрипта в клоне — один прогон прошёл по старой версии (`exit 0` со старой формулировкой «маркер ссылается»). Инцидент обнаружен по выводу, скрипт восстановлен из рабочего дерева, сценарий перезапущен — в таблице только результат финальной версии. Побочный эффект остался внутри клона в `/tmp`, основной репозиторий не затронут.
- Итоговый список коммитов клона (сценарии a…h): `c66a15d8` → `docs(todo): final commit with trailer` → … → `chore: write local check marker`; ветка `s1-docs` — для сценария f.

## 3. Соответствие ревью

| Замечание | Закрытие |
|---|---|
| N-1 (документация) | §1; правки `commits.md` в локальной копии, R4/DoD переформулированы в файле задачи |
| N-2 (артефакты S1/R5) | настоящий отчёт + пункт «R5 — условие merge (за владельцем)» в DoD |
| N-3 (регресс-тест маркера) | `prePushRejectsLegacyMarkerFile` (дубль сценария h) |
| N-4 (трейлер только в теле) | `%B` → `%b` + тест `prePushRejectsTrailerInSubjectOnly` (дубль сценария g) |
| N-5 (опечатка) | «построчный» в `LocalCheckProofRepoFixture.php` |

## 4. Прогоны

- `vendor/bin/phpunit tests/Integration/Bin/` — OK: 43 теста, 113 assertions, 2 skipped (средовые).
- `make check` — зелёный, EXIT=0: PHPUnit **2163 теста, 7492 assertions, 2 skipped** (средовые); Psalm OK, PHPStan «No errors», Deptrac 0 errors/0 warnings, PHPMD «No violations», PHPCS чисто; validate-todo 0 errors (3 warnings — pre-existing, EPIC-research); validate-language — warning mode (14 файлов, изменённые файлы в список не попали). В конце напечатана строка-трейлер для финального коммита владельца: `Local-Check-Proof: 6325a18c…` (sha HEAD на момент прогона; после кодового коммита владельца `make check` перезапускается — трейлер будет от нового HEAD).

## 5. Что дальше (за владельцем)

1. Закоммитить правки (последний кодовый коммит).
2. `make check` → скопировать напечатанный трейлер.
3. Финальный docs/todo-коммит (перенос задачи в `todo/done/`, поле PR) с телом: subject + строка `Local-Check-Proof: <sha>`; условие merge — зелёная джоба `local-check`.
