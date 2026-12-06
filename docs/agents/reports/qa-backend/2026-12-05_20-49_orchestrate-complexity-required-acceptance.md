# QA-проверка реализации TASK-fix-orchestrate-complexity-required

**Роль:** Тестировщик бэка (Хаус)
**Дата:** 2026-12-05
**Объект:** незакоммиченные изменения ветки `task/orchestrate-complexity-required`: `OrchestrateCommand`, `RunCommand`, `TaskComplexityResolverService` (+ интерфейс), `OrchestrateChainCommand` (PHPDoc), `DynamicLoopSessionStateVo` (PHPDoc/techdebt), тесты (`TaskComplexityResolverServiceTest` — новый, `OrchestrateCommandTest`, `RunCommandTest`, `AgentRunCommandProfileIntegrationTest`), `CHANGELOG.md` (+4 строки).
**Задача:** TASK-fix-orchestrate-complexity-required

---

## 1. Вердикт

**Пройдено.** Дефектов не обнаружено. Все проверяемые критерии приёмки (раздел 5 постановки, код/тесты) и строки матрицы (раздел 3) подтверждены на реальных командах `bin/console`; отрицательные сайд-эффекты отсутствуют.

## 2. Критерии приёмки — факт по реальным командам

Фикстуры: `/tmp/qa-house-fixture/{todo,todo/done,todo/backlog}` (файлы с `complexity: C2`, без поля, с пустым полем, с `complexity: C9`, дубликат `TASK-dup` в `todo/` и `todo/done/`). Реальные сессии не запускались: позитив — только `--dry-run`, resume — только с несуществующим каталогом.

| # | Команда (сокращённо) | Ожидание (постановка) | Факт: exit / вывод | Итог |
|---|---|---|---|---|
| 1 | `agent:orchestrate "test" --dry-run` | **5**, `[ERROR] Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.`, плана нет | **5**, текст точный, `DRY RUN` отсутствует | ✅ |
| 2 | `agent:orchestrate "test" --dry-run --complexity=C2` | **0**, `DRY RUN`, `Complexity: C2`, «Запуск не будет выполнен» | **0**, все три элемента на месте | ✅ |
| 3 | `agent:orchestrate "test" --dry-run --task-id=TASK-fix-orchestrate-complexity-required` | **0**, `Complexity: C2`; unit-тест передаёт **2** в Application | **0**, `Complexity: C2`; `OrchestrateCommandTest:774` — `assertSame(2, $capturedCommand->complexity)` | ✅ |
| 4 | `--task-id=TASK-nofield-fixture --working-dir=<fixture>` | **5**, `Missing complexity in task "…": expected "complexity: C0-C5" or explicit --complexity.` | **5**, текст точный | ✅ |
| 5 | `agent:run --role=backend_developer_levsha --task="test"` | **1**, тот же `Complexity is required…`, профиль/раннер не запускаются | **1**, текст точный | ✅ |
| 6 | `agent:orchestrate "continue" --resume=/tmp/qa-house-no-such-session --chain=brainstorm` | **1**, `Session directory not found`, **не** `Complexity is required` | **1**, `Session directory not found: /tmp/qa-house-no-such-session`; статическая цепочка: `Static chain does not support resume.` | ✅ |
| 7 | `agent:orchestrate "test" --validate-config --chain=implement` | **0**, без уровня | **0**, `Config is valid (1 chain: implement)` | ✅ |
| 8 | `vendor/bin/phpunit` | зелёный | **0**, `OK, but some tests were skipped! Tests: 1979, Assertions: 6249, Skipped: 2.` (2 skip — предсуществующие Phar-смоуки; совпадает с отчётом исполнителя) | ✅ |
| 9 | `vendor/bin/psalm` | зелёный | **0** (`No errors found` — подтверждено независимо) | ✅ |
| 10 | `CHANGELOG.md` | запись о несовместимости | есть (+4 строки, в т.ч. приоритет «валидация уровня раньше поиска цепочки», строгая опция/регистр файла) | ✅ |

**Отсутствие сайд-эффектов в негативах:** до/после 9 негативных прогонов — `var/sessions` не изменён (метки времени прежние), в `var/log/prod.log` нет записей `Complexity is required`/`Missing complexity`/`Invalid complexity` (только DEBUG о захвате/освобождении лока); обработчик и раннер не вызываются — закреплены unit-тестами: `OrchestrateCommandTest` — `$this->orchestrateHandler->expects(self::never())->method('__invoke')` (`executeWithoutComplexitySourceFailsWithInvalidConfig:694`, `executeWithTaskIdWithoutComplexityFieldFails…:790`), `RunCommandTest:219` — `assertNull($this->capturedRequest)`.

## 3. Матрица раздела 3 — факт/ожидание

| Случай | `agent:orchestrate` ожидание | Факт | `agent:run` ожидание | Факт |
|---|---|---|---|---|
| Нет уровня (новый запуск, вкл. dry-run) | **5**, `Complexity is required…`, план/запуск нет | **5**, текст точный | **1**, тот же текст, раннер нет | **1**, текст точный |
| Файла нет / неоднозначный / нечитаемый | **5**, `Expected exactly one task file…` | **5** (нет файла и дубликат `TASK-dup` в `todo/`+`todo/done/` — проверено реально; нечитаемый — ветка не менялась в диффе, unit-покрытие осознанно отсутствует: PHP-warning при `failOnWarning`) | **1**, те же тексты | **1** — нет файла/без поля/невалидное поле проверены реально; нет файла — дополнительно `RunCommandTest:369` |
| Файл найден, поля нет | **5**, `Missing complexity in task…` | **5**, текст точный (реально) | **1**, тот же текст | **1**, текст точный (реально) |
| Поле невалидно (вне C0–C5) | **5**, `Invalid complexity "C9" in task…` | **5**, текст точный | **1**, тот же текст | **1**, текст точный |
| `--dry-run` без уровня | **5**, план не печатается | **5**, `DRY RUN` нет | Н/П | Н/П |
| `--resume` без уровня | уровень из `session.json`, task-id игнорируется | несуществующий каталог → **1** `Session directory not found` (не `Complexity is required`); unit: resume без опций → `null`, `--complexity=C4` → `4`, с `--task-id` → `null` (`OrchestrateCommandTest:957,979,1002`) | Н/П | Н/П |
| `--validate-config` без уровня | **0**, ранний выход | **0** | Н/П | Н/П |

Расхождений с матрицей нет.

## 4. Крайние случаи (реальные команды)

| Случай | Факт | Оценка |
|---|---|---|
| `--complexity=` (пустое) | **5**, `Complexity is required…` — пустое = не передана | ✅ соответствует матрице |
| `--complexity=" C2 "` | **5**, `Invalid complexity " C2 ": expected C0-C5.` — trim не делается | ✅ детерминировано, тихой починки нет |
| `--complexity=c2` | **5**, `Invalid complexity "c2": expected C0-C5.` | ✅ см. наблюдение о регистре |
| `--task-id` без `--working-dir` | поиск в cwd: чужой ID → **5** `Expected exactly one task file…`; валидный ID из репо — работает (критерий №3) | ✅ |
| Файл задачи в `todo/done/` | **0**, `Complexity: C2` (фикстура в `done/`) | ✅ |
| Эпик вместо задачи | `--task-id=EPIC-research-approaches-comparison` → **0**, `Complexity: C4` — «файл задачи/эпика» из User Story | ✅ (см. наблюдение) |
| `--dry-run --resume` вместе | resume-ветка возвращается раньше: **1** `Session directory not found`; dry-run не достигается (`assert($complexity !== null)` валиден) | ✅ |

## 5. Аудит тестов

- **`TaskComplexityResolverServiceTest` (новый, 20 тестов):** все изменённые ветки покрыты — `resolve()`: explicit (C0/C4/C5), приоритет explicit > file, пустая опция → file, ошибка без источников (дважды: `null` и `''`, точный текст через `assertSame`); `fromOption()`: границы + отказы `C6`/`urgent`; `fromTaskFile()`: валидное поле, `done/`, нет файла, неоднозначный, нет поля (точный текст), невалидное поле, пустое поле, поле из пробелов, табы вокруг значения, CRLF-валидное, CRLF-пустое.
- **`OrchestrateCommandTest`:** отказы — код 5, точный текст, handler `expects(never())`; dry-run печатает уровень (explicit и из файла), dry-run без уровня — отказ до плана; resume: `null`/`C4`→4/task-id игнорируется; все успешные вызовы передают уровень явно.
- **`RunCommandTest`:** `complexityRequiredFailsWithoutSource` — код 1, текст, раннер не запускается (`capturedRequest` null); отказы «файл без поля», «невалидное поле», «файла нет» — без оператора `@`; `explicitComplexityC0PassesZeroToProfile` — C0 не теряется как falsy; успешные вызовы — с явным `--complexity`.
- **`AgentRunCommandProfileIntegrationTest`:** `--complexity=C3` во всех 4 `execute()`.
- **Поиск `C3`/`Default`/`default` по тестам обеих команд:** остаточные вхождения — только явные входы `'--complexity' => 'C3'` и `timeoutDefaultsTo300` (таймаут, не сложность). Тестов, закрепляющих подстановку C3, нет — заменены тестами отказа. ✅

## 6. Покрытие (критерий ≥80%)

Замер невозможен средово: CLI PHP **8.5.12**, pcov загружен (`pcov\collect` существует), но PHPUnit 13.4.8: `No code coverage driver available that supports line coverage`; `-d pcov.enabled=1` → `Failed to set "pcov.enabled=1"` и `No tests executed!`. Компенсация — инвентарь веток изменённых методов: каждая изменённая ветка `resolve()` (3), `fromOption()` (2), `fromTaskFile()` (5 из 6) имеет конкретный тест (перечень в разделе 5); непокрытая ветка «нечитаемый файл» в диффе не менялась (контекст). Условие ≥80% по затронутым участкам считаю выполненным.

## 7. Наблюдения (не дефекты)

1. **Асимметрия регистра:** поле `complexity` файла читается без учёта регистра (`i`-флаг: `complexity: c2` → 2, проверено реально), явная опция — строго (`c2` → 5). Предсуществующее поведение файла, осознанно отклонено (R-2 ревью), зафиксировано в CHANGELOG.
2. **Эпики принимаются `--task-id` без ограничения префикса** (`EPIC-*` работает, если есть поле). Соответствует формулировке «файл задачи/эпика» в постановке; сообщение об ошибке упоминает только `TASK-*` — косметика, не дефект.
3. **Документация** (`docs/guide/*`, `README*`, `SKILL.md`) в ветке не правится — по процессу её синхронизирует техписатель после ревью кода; до этого критерий «документация синхронизирована» остаётся открытым пунктом (не дефект кода).
4. Локальный прогон выполнен на PHP 8.5.12 (проект таргетирует 8.4.1 — точную версию проверяет CI smoke); suite зелёный и на 8.5.
5. `make check`/`make md-links` в моём объёме не запускались (`md-links` красный на `main` по внешней причине — 5 битых ссылок в чужом отчёте, `TASK-fix-md-links-ci-drop-phpunit-report`); в этом отчёте markdown-ссылки не используются.

## 8. Команды воспроизведения (ключевые)

```bash
bin/console agent:orchestrate "test" --dry-run                                   # 5, Complexity is required…
bin/console agent:orchestrate "test" --dry-run --complexity=C2                   # 0, DRY RUN + Complexity: C2
bin/console agent:orchestrate "test" --dry-run --task-id=TASK-c2-fixture --working-dir=/tmp/qa-house-fixture
bin/console agent:run --role=backend_developer_levsha --task="test"              # 1, Complexity is required…
bin/console agent:orchestrate "continue" --resume=/tmp/no-such --chain=brainstorm # 1, Session directory not found
vendor/bin/phpunit                                                                # 0, Tests: 1979, Skipped: 2
```
