---
type: fix
created: 2026-12-06 10:32:30 (1796553150)
due: 
started: 2026-12-16 05:14:40 (1797398080)
completed: 2026-12-16 07:51:08 (1797407468)
cancelled: 
value: V1
complexity: C1
priority: P3
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Тимлид Алекс (pi@glm-5.4~high)
assignee: Бэкендер Левша (pi)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/watch-subagent-small-fixes
pr: https://github.com/prikotov/task-orchestrator/pull/582
status: done
---

# TASK-techdebt-watch-subagent-literal-newline: Литеральный перевод строки в текстах ошибок PHP-фрагмента watch-subagent.sh

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Встроенный PHP-фрагмент `load_role_profile` скрипта `watch-subagent.sh` печатает сообщения об ошибках через `fwrite(STDERR, sprintf('…\n', …))` с **одинарными** кавычками. В PHP одинарные кавычки не разворачивают `\n`, поэтому в терминал попадает литеральный текст `\n` (бэкслеш и буква), а не перевод строки. Следующая строка вывода bash «приклеивается» к сообщению об ошибке.
- Подтверждено 2026-12-06 (`od -c`): `Invalid complexity "abc" in task "TASK-probe".\n` — последние два байта `\` и `n`. Касается всех сообщений фрагмента: `Complexity is required…`, `Unable to resolve role profile…`, `Unable to parse…`, `Expected exactly one file…`, `Unable to read task…`, `Invalid complexity …` (оба), `Unknown command profile…`.

### Варианты или путь решения (Solution Sketch)
- Заменить одинарные кавычки на двойные в `sprintf("…\n", …)` (или использовать `PHP_EOL`) во всех сообщениях фрагмента. Тексты сообщений при этом не меняются — меняется только завершающий перевод строки.

### Ожидаемый результат (Expected Result)
- Каждое сообщение об ошибке фрагмента заканчивается настоящим переводом строки; в выводе bash за ним идёт отдельная строка.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> **User Story:** Как разработчик, читающий вывод `watch-subagent.sh` в терминале, я хочу, чтобы сообщения об ошибках заканчивались переводом строки, чтобы текст `\n` не смешивался с выводом bash и лог читался однозначно.

### Цель по SMART (Goal)
- **S:** во всех `fwrite(STDERR, sprintf('…\n', …))` PHP-фрагмента `watch-subagent.sh` литерал `\n` становится переводом строки; тексты сообщений — без изменений.
- **M:** тест в `WatchSubagentScriptTest` на любое сообщение фрагмента (например, невалидное поле `complexity`) утверждает, что stderr заканчивается байтом перевода строки и не содержит литерала `\n` после точки.
- **A:** правка в одном файле, без изменения логики.
- **R:** читаемость диагностики запусков сабагентов; устранение косметического дефекта, отмеченного исполнителем и QA в PR #556.
- **T:** один PR (можно объединить с TASK-fix-watch-subagent-false-success-on-provider-error при последовательном выполнении — тот же фрагмент).

## 2. Контекст и Границы (Context and Scope)
*   **Где делаем:** `docs/agents/skills/run-subagent/scripts/watch-subagent.sh`, встроенный PHP-фрагмент (`php <<'PHP' … PHP`), все вызовы `fwrite(STDERR, sprintf('…\n'…))`.
*   **Тесты:** `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` — существующие отказные сценарии (`failsFastWhenTaskComplexityFieldIsInvalid`, `failsFastWhenTaskFileIsMissing` и др.) — добавить утверждение на завершающий перевод строки.
*   **Границы (Out of Scope):** тексты bash-ошибок скрипта (`echo "Ошибка: …" >&2`) — там перевод строки есть; тексты сообщений не менять (Won't Have задачи TASK-fix-watch-subagent-task-file-complexity-required и других).

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [x] Все сообщения PHP-фрагмента заканчиваются настоящим переводом строки (`\n` в двойных кавычках или `PHP_EOL`); тексты сообщений — посимвольно прежние.
- [x] Тест: для минимум двух сообщений фрагмента (например, `Invalid complexity "abc" in task "…".` и `Expected exactly one file for task "…".`) stderr завершается `\n` и не содержит последовательность `\n` литералом (бэкслеш + `n`).

### ⚫ Won't Have (Не будем делать)
- Не менять тексты сообщений, коды выхода, порядок проверок фрагмента.
- Не трогать bash-сообщения скрипта и сообщения PHP-команд (`agent:orchestrate`/`agent:run`).

## 4. План реализации (Implementation Plan)
1. [x] Заменить кавычки в `sprintf` всех сообщений фрагмента.
2. [x] Добавить утверждения на перевод строки в существующие отказные тесты.
3. [x] `make check` (финальный прогон после всех четырёх задач пакета).

## 5. Критерии приёмки (Definition of Done)
- [x] `awk`-извлечённый фрагмент при невалидном поле печатает сообщение, завершающееся байтом `0a` (`od -c`), без литерала `\n` (проверено 2026-12-16: хвост `"TASK-probe" . \n`-байт 0a).
- [x] Тесты зелёные; целевой каталог — зелёный (финальное состояние пакета: 156 тестов / 1370 утверждений, 2026-12-16); `vendor/bin/phpunit`+`psalm` — в финальном `make check` (2117 / 7358 / 2 skipped, все проверки успешны).

## 6. Самопроверка (Verification)
```bash
awk "/^    php <<'PHP'\$/{f=1;next} /^PHP\$/{f=0} f" docs/agents/skills/run-subagent/scripts/watch-subagent.sh > /tmp/frag.php
# фикстура файла задачи с complexity: abc → запустить фрагмент с ROLE_PROFILE_* и проверить stderr:
… 2>&1 >/dev/null | od -c | tail -3      # ожидание: последние байты "." и "\n" (0a), а не "\" и "n"
vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php
vendor/bin/phpunit && vendor/bin/psalm
```

## 7. Риски и зависимости (Risks and dependencies)
- Риск минимальный: меняется только завершающий байт сообщений; существующие тесты используют `assertStringContainsString` и не зависят от хвоста.
- Файл общий с TASK-fix-watch-subagent-false-success-on-provider-error — выполнять последовательно.

## 8. Источники (Sources)
- PR #556, отчёт Бэкендера Левши о доработке (наблюдение 2) и отчёт QA Хауса `docs/agents/reports/qa-backend/2026-12-06_15-42_watch-subagent-task-file-default-c3-acceptance.md` (наблюдение 3).
- Воспроизведение тимлида (2026-12-06): `php /tmp/wsl-frag.php 2>&1 >/dev/null | od -c` → `… "TASK-probe" . \ n`.

## 9. Комментарии (Comments)
- Косметический дефект, отмечен в PR #556 вне границ задачи (Won't Have «тексты ошибок не менять»); заведён отдельной задачей по указанию владельца.
- Реализация (Левша, 2026-12-16): фактических мест с литеральным «\n» в одинарных кавычках — 4 (`Invalid complexity … expected C0-C5`, `Expected exactly one file…`, `Unable to read task…`, `Invalid complexity … in task…`); остальные сообщения уже корректны (`"…\n"` или `'…' . "\n"` — были поправлены более ранними задачами). Замена на двойные кавычки с экранированием вложенных `"`; тексты посимвольно прежние (см. diff). Утверждения (ends-with \n, нет литерала «\n») — только в тестах, реально доходящих до фрагмента (CR-4 ревью 2026-12-16): failsFastWhenTaskComplexityFieldIsInvalid и failsFastWhenFrontMatterFieldIsLowercase (`Invalid complexity … in task…`), failsFastWhenTaskFileIsMissing (`Expected exactly one file…`), failsFastWhenTaskFileIsUnreadable (`Unable to read task…`, добавлен по CR-4). failsFastWhenComplexityFormatIsInvalid остался тестом bash-слоя: `--complexity C9` отсекается валидацией bash до запуска фрагмента (ветка `Invalid complexity … expected C0-C5` из CLI недостижима), утверждения фрагмента из него сняты.

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-06 10:32:30 (1796553150) | Тимлид Алекс (pi@glm-5.4~high) | Создание задачи |
| 2026-12-16 14:21:15 (1797405675) | Бэкендер Левша (pi@glm-5.3-flash~high) | CR-4 ревью 2026-12-16: утверждения фрагмента переставлены на сценарии, реально доходящие до фрагмента; добавлен тест failsFastWhenTaskFileIsUnreadable (4-е сообщение «Unable to read task»); failsFastWhenComplexityFormatIsInvalid оставлен тестом bash-слоя без ассертов фрагмента |
