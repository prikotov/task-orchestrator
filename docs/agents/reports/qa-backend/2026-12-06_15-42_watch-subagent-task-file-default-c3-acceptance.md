# QA-проверка (регрессионная приёмка) TASK-fix-watch-subagent-task-file-complexity-required

**Роль:** Тестировщик бэка (Хаус)
**Дата:** 2026-12-06
**Объект:** незакоммиченные изменения ветки `task/watch-subagent-task-file-default-c3` (`git diff` против `bb8e395d`; 8 файлов, +412/−9): `docs/agents/skills/run-subagent/scripts/watch-subagent.sh`, `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` (+317, только добавления), `docs/agents/skills/run-subagent/README.md`, `docs/guide/roles.md`, `docs/guide/troubleshooting.md`, `CHANGELOG.md`, `.make-check.json`, файл задачи. Код не менялся — только проверки.
**Задача:** TASK-fix-watch-subagent-task-file-complexity-required

---

## 1. Вердикт

**Принято.** Дефектов и блокирующих замечаний нет. Сценарий по постановке (разделы 0–2) воспроизведён на рабочем дереве без запуска раннера: файл задачи без поля `complexity` → резолв `C3`, источник `default`, exit=0 (было: молчаливый `C0`); все три контрольных случая — дословно как в разделе 2 постановки. Матрица раздела 2 закрыта тестами (57 зелёных, +3 доработки), тиры различимы, путь по умолчанию не замаскирован. Полный `vendor/bin/phpunit` — зелёный (одно средовое падение сетевого теста вне дельты при первом прогоне, см. §5). Документация понятна и непротиворечива. Наблюдения — 3 (не дефекты дельты, кандидаты в существующие техдолг-кандидаты).

## 2. Сценарий использования по постановке (разделы 0–2) — факт рабочего дерева

Метод: awk-экстракция встроенного PHP-фрагмента `load_role_profile` из `watch-subagent.sh` (команды из раздела 2 постановки), `php -l` — чисто (223 строки); запуск фрагмента напрямую с `ROLE_PROFILE_*`, раннер не выполнялся. Фикстура: `/tmp/qa-house-c3/repro` — роль `backend_developer_levsha` с базовым профилем (`base-model`) и отклонением `C5` (`c5-model`, лестница отклонений), файлы задач в `todo/`.

| # | Вход | Ожидание (постановка) | Факт (строки 6/8 вывода, exit) | Итог |
|---|---|---|---|---|
| 1 | Файл задачи **без поля** `complexity` (дефект из раздела 2) | `C3`, `source=default`, exit=0 (было: молча `C0`) | `C3` / `default`, exit=0; команда — базовый профиль (`base-model`, тир `C' . DEFAULT_TASK_COMPLEXITY`); ровно 8 строк вывода | ✅ дефект устранён |
| 2 | `complexity: C4` | `C4`, exit=0, без изменений | `C4` / `task-file`, exit=0, команда C5-отклонения (`c5-model`) — лестница отклонений работает | ✅ |
| 3 | `--complexity C9` (explicit-ветка фрагмента: `ROLE_PROFILE_COMPLEXITY=C9`) | `Invalid complexity "C9": expected C0-C5.`, exit=2 | дословно тот же текст, exit=2 | ✅ |
| 4 | Без флагов (`ROLE_PROFILE_TASK_ID` и `ROLE_PROFILE_COMPLEXITY` пусты) | `Complexity is required: pass --complexity C0-C5 or --task-id TASK-*`, exit=2 | дословно тот же текст, exit=2 | ✅ |

Примечание: на bash-уровне `--complexity C9` перехватывается раньше русской ошибкой «Ошибка: --complexity ожидает значение C0-C5…» (exit=1) — блок валидации (`watch-subagent.sh:228-241`) дельтой не менялся и закреплён предсуществующим тестом `failsFastWhenComplexityFormatIsInvalid`; случай «нет обоих флагов» — `failsFastWhenNeitherTaskIdNorComplexityIsProvided` (с `injectDefaultComplexity: false`, маскировки нет). Контракт PR #479 подтверждён с обеих сторон.

## 3. Матрица раздела 2 → тест-план (`WatchSubagentScriptTest`, 57 тестов)

Каждая строка матрицы имеет тест, проверяющий **выбранную команду профиля** (тир), точную строку `run.log` и/или отказ до старта раннера:

| Случай матрицы | Тест | Чем различается |
|---|---|---|
| Поле есть и валидно (`complexity: C4`) | `selectsTaskFileComplexityWhenFieldIsValid` | `--model high-model` + `effort="high"` + `complexity=C4 source=task-file` в `run.log` |
| Поле отсутствует | `resolvesDefaultC3WhenTaskFileHasNoComplexityField` | `--model mid-model` + `effort="medium"` + полная строка `complexity=C3 source=default task_id=<ID>` |
| Поле пустое (конец файла) | `resolvesDefaultC3WhenComplexityFieldIsEmptyAtTaskFileEnd` | `mid-model` + `complexity=C3 source=default` |
| Поле пустое (перед `---`) | `resolvesDefaultC3WhenComplexityFieldIsEmptyBeforeFrontMatterDelimiter` | `mid-model` + `assertStringNotContainsString('Invalid complexity', stderr)` — прежний `Invalid complexity "---"` не вернётся |
| Поле невалидно (`complexity: abc`) | `failsFastWhenTaskComplexityFieldIsInvalid` | exit≠0, точный текст `Invalid complexity "abc" in task "<ID>".`, `assertFileDoesNotExist(runnerCaptureFile)` — раннер не стартует |
| Файл не найден | `failsFastWhenTaskFileIsMissing` | exit≠0, точный текст `Expected exactly one file for task "<ID>".`, раннер не стартует |
| Явный `--complexity` важнее файла | `prefersExplicitComplexityOverTaskFileWithoutField` | `--model low-model` + `effort="low"` + `complexity=C2 source=explicit` |
| Нет ни `--task-id`, ни `--complexity` | предсуществующий `failsFastWhenNeitherTaskIdNorComplexityIsProvided` | bash-ошибка «не задан уровень сложности», раннер не стартует |
| Доработка: `C2` на строке за пустым полем | `resolvesDefaultC3WhenLevelLikeTokenFollowsEmptyFieldOnNextLine` | `mid-model` + `source=default` — раньше этот вход читался как `C2 task-file` |
| Доработка: `abc` на строке за пустым полем | `resolvesDefaultC3WhenForeignTokenFollowsEmptyFieldOnNextLine` | `mid-model` + `source=default` + Negative-ассерт `Invalid complexity` — раньше был отказ exit 2 |
| Доработка: CRLF/табы валидного поля | `readsValidComplexityFieldWithCrlfAndTabPadding` | `low-model` + `complexity=C2 source=task-file` — сужение `\s*`→`[ \t]*\r?$` не сломало совместимость |

**Тиры действительно различаются:** фикстура `runScriptWithConsumerTask` (`WatchSubagentScriptTest.php:1622-1711`) задаёт `C2→low-model / C3→mid-model / C4→high-model`; ассерты по `--model`/effort невырожденны: если бы дефолт молча вернулся к `C0`, лестница отклонений дала бы `low-model` (ближайший выше — C2), и ассерт `mid-model` упал бы; `C4` и `C2` различаются от `C3` тем же способом. Уровень проверяется и по команде, и по точной строке `run.log` — двойное подтверждение.

**Путь по умолчанию не замаскирован:** новый helper всегда передаёт `--task-id` (PHPDoc `WatchSubagentScriptTest.php:1613-1616` фиксирует причину), поэтому подстановка `--complexity C3` в старом helper `runScript()` (`:1553-1568`) не активируется (срабатывает только при отсутствии **обоих** флагов, отключается `injectDefaultComplexity: false`); source в `run.log` для пути по умолчанию ассертится как `default`, а не `explicit`/`task-file`.

Изолированный прогон: `vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` → **OK (57 tests, 323 assertions)**, 01:10.

## 4. Поиск дырок — фактическое поведение (ожидание — по постановке и её Out of Scope)

Та же фикстура, пробы фрагмента (строки 6/8, exit). Глоб фрагмента: `todo/{,done/,backlog/,cancelled/}` (`watch-subagent.sh:327`).

| # | Случай | Факт | Оценка |
|---|---|---|---|
| 1 | Файл задачи в `todo/done/` (`complexity: C1`) | `C1 task-file`, exit=0 | ✅ матрица «файл не найден» не про этот случай; поиск по четырём каталогам — предсуществующий контракт, glob находит |
| 2 | Файл в `todo/backlog/` (`C2`) | `C2 task-file`, exit=0 | ✅ |
| 3 | Файл в `todo/cancelled/` (`C4`) | `C4 task-file`, exit=0 | ✅ |
| 4 | Одинаковый ID в `todo/` и `todo/done/` | `Expected exactly one file for task "<ID>".`, exit=2 (glob вернул 2 пути — проверено напрямую) | ✅ прежний отказ, текст не изменился (закреплён тестом `failsFastWhenTaskFileIsMissing` для случая 0 путей) |
| 5 | `complexity: C2 # comment` (комментарий в конце строки) | **`C3 default`, exit=0** — значение с хвостовым комментарием молча игнорируется: `[ \t]*(\S+)[ \t]*\r?$` не допускает хвоста после значения | ⚪ не в матрице; поведение **симметрично эталонному PHP-парсеру** `TaskComplexityResolverService::fromTaskFile()` (`apps/console/src/Module/Orchestrator/Service/TaskComplexityResolverService.php:93,97` — те же шаблоны), т.е. два инструмента согласованы; не даёт ни отказа, ни ложного уровня — безопасное умолчание. Фиксирую как факт; в объём задачи не входит (Out of Scope: строгий разбор front matter) |
| 6 | `complexity: c2` (строчное значение) | `C2 task-file` — флаг `i` делает и значение регистронезависимым | ⚪ предсуществующее поведение, задокументировано (`roles.md:157` «поле файла читается без учёта регистра», `troubleshooting.md` Симптом 2) |
| 7 | `Complexity: C2` (имя поля в верхнем регистре) | `C2 task-file` | ⚪ то же, задокументировано |
| 8 | Поле только из пробелов (`complexity:   `) | `C3 default`, exit=0 | ✅ пустое = отсутствующее (решение владельца, допущение тимлида в постановке) |
| 9 | Поле только из таба (`complexity:\t`) | `C3 default`, exit=0 | ✅ |
| 10 | Файл без front matter вовсе | `C3 default`, exit=0 | ✅ = отсутствующее поле; отказа нет — соответствует решению владельца |
| 11 | Поле в теле документа на начале строки (не front matter) | `C4 task-file` | ⚪ известное ограничение «regex матчит поле в любом месте файла» — явно зафиксировано в Out of Scope постановки; симметрично с PHP-парсером; правки вне задачи не предлагаются |

Ни в одном случае не обнаружено: возврата к `C0`, появления `Invalid complexity "---"`, изменения прежних текстов отказов или кодов выхода.

## 5. Регрессии

| Проверка | Результат |
|---|---|
| `vendor/bin/phpunit tests/…/WatchSubagentScriptTest.php` | **0** — `OK (57 tests, 323 assertions)`; смежные сценарии скрипта (профили, slots, stall, stdin, watch/summary, дубли слотов) — все зелёные; дельта теста — только добавления (0 удалений), предсуществующие сценарии не переписаны |
| `vendor/bin/phpunit` (полный) | Прогон 1: 1 падение `bridgeSelectLoopFallbackDeliversAllBytesWhenReaderIsSlow` (`tests/Integration/Infrastructure/Service/AgentRunner/Codex/HttpsProxyBridgeIntegrationTest.php:464` — «частичная запись fwrite потеряла данные»). Файл вне дельты; изолированный прогон файла — `OK (7 tests, 109 assertions)`, точечный — `OK (1 test, 13 assertions)`. **Прогон 2 (повторный полный): `OK, but some tests were skipped! Tests: 1989, Assertions: 6293, Skipped: 2`** (2 skip — предсуществующие Phar-смоуки, как в QA-отчёте 2026-12-05). Вывод: средовая нестабильность таймаут-чувствительного сетевого теста под нагрузкой полного прогона, **не регрессия дельты** (дельта не трогает `src/`, `apps/`, `bridge.php`) |
| `vendor/bin/psalm` | **0** — `No errors found!`, вывод типов 98.9480% |
| DoD-grep по скрипту | Нет пути, где отсутствие/пустота поля даёт `C0`: инициализация — `DEFAULT_TASK_COMPLEXITY = 3`; единственный `= 0` — цикл лестницы вниз (`:384`), легитимный; `Invalid complexity "---"` — только в комментарии кода и записи CHANGELOG (описание устранённого дефекта) |
| Устаревшие упоминания дефекта | «молчаливый C0»/«известный дефект» в живых доках (`docs/guide/`, навык, корневые README) — не найдены; `SKILL.md` не менялся (по постановке): правило «заполни поле или передай `--complexity`» (`SKILL.md:52`) остаётся валидным и не противоречит умолчанию |

## 6. Документация пользователю (README навыка, troubleshooting Симптом 3, roles.md)

- **`docs/agents/skills/run-subagent/README.md`**: таблица отказов (4 строки) + абзац «Единственный не-отказной из аномальных случаев — файл задачи без поля `complexity` (или с пустым полем)… C3… `source=default`… Не полагайся на умолчание» — сценарий описан однозначно, прежняя пометка «⚠️ известный дефект» удалена; словарь `run.log` (`README.md:144`) дополнен `default`; описание поиска файла в четырёх каталогах (`todo/`, `done/`, `backlog/`, `cancelled/`) соответствует glob фрагмента (подтверждено пробами §4.1–4.3).
- **`docs/guide/troubleshooting.md` (Симптом 3)**: невалидное непустое поле (`Invalid complexity "abc" in task…`) и «файл не найден/неоднозначен» с пометкой «обе ошибки происходят до старта раннера»; отдельный абзац «Поведение по умолчанию (не ошибка)» с явным контрастом к Симптому 2 (у `agent:orchestrate`/`agent:run` отсутствие поля — ошибка). Пользовательское различие трёх симптомов читается без погружения в код.
- **`docs/guide/roles.md` (:157)**: один абзац разделяет поведение всех трёх потребителей (явная опция > поле файла > отказ/умолчание), поведение `watch-subagent.sh` (умолчание `C3`, `source=default`, ссылка на задачу) отделено от PHP-команд; упоминание «сегодня молчаливый C0 (дефект)» удалено.
- Непротиворечивость между тремя документами и фактическим поведением: подтверждена (каждое документированное утверждение сверено с пробами §2 и §4); `CHANGELOG.md:40` соответствует факту, включая симметрию углов «значение на следующей строке».

## 7. Наблюдения (не дефекты дельты; правки вне задачи не предлагаются)

1. **Нестабильный сетевой тест в полном прогоне** — `HttpsProxyBridgeIntegrationTest::bridgeSelectLoopFallbackDeliversAllBytesWhenReaderIsSlow` упал 1 раз из 2 полных прогонов (вне дельты, изолированно зелёный). Регрессионный сигнал полного `phpunit` на этой машине может быть шумным — кандидат в техдолг по тестовой инфраструктуре (не этой задачи). Воспроизведение: `vendor/bin/phpunit` (полный), файл `tests/Integration/Infrastructure/Service/AgentRunner/Codex/HttpsProxyBridgeIntegrationTest.php`.
2. **Хвостовой комментарий в строке поля** (`complexity: C2 # comment`) молча даёт умолчание `C3` — поведение симметрично эталонному PHP-парсеру и безопасно (безопасное умолчание вместо ложного уровня), но нигде не документировано. Логичное место при следующей итерации — абзац умолчания в README навыка либо кандидатская техдолг-задача «строгий разбор front matter» (уже фигурирует как формальный остаток R-1 Пуаро, §10.1 его отчёта).
3. **Литеральный `\n` в текстах `sprintf('…\n')` фрагмента** (`Invalid complexity "%s": expected C0-C5.\n` печатает бэкслеш-n, т.к. строка в одинарных кавычках) — предсуществующее поведение, дословно совпадает с фактом из раздела 2 постановки и не менялось дельтой (Won't Have: тексты не менять). Фиксирую для истории, действия не требуются.

## 8. Команды воспроизведения (ключевые)

```bash
# Воспроизведение раздела 2 (без раннера)
awk "/^    php <<'PHP'\$/{f=1;next} /^PHP\$/{f=0} f" \
  docs/agents/skills/run-subagent/scripts/watch-subagent.sh > /tmp/qa-house-c3/frag.php
ROLE_PROFILE_AUTOLOAD=vendor/autoload.php ROLE_PROFILE_CONFIG=<fixture>/chains.yaml \
ROLE_PROFILE_NAME=backend_developer_levsha ROLE_PROFILE_PROJECT_ROOT=<fixture> \
ROLE_PROFILE_TASK_ID=TASK-t-no-field ROLE_PROFILE_COMPLEXITY= \
php /tmp/qa-house-c3/frag.php          # C3 / default, exit=0

vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php  # OK (57 tests, 323 assertions)
vendor/bin/phpunit          # OK (1989 tests, 6293 assertions, Skipped: 2) — 2-й прогон
vendor/bin/psalm            # No errors found!
```

## 9. Границы этой проверки

Пробы выполнены на извлечённом фрагменте (как в разделе 2 постановки) — раннер не запускался; сквозной путь «фрагмент → bash → run.log» покрыт запуском полного скрипта в 11 тестах helper'а (§3). Коды выхода ассертятся в тестах как `assertNotSame(0, …)` — стиль консистентен с файлом (Пуаро OBS-1); точный код `2` не ассерился и мной не перепроверялся. `make check`/`make md-links`/`todo-md validate` — не в объёме QA-приёмки (процессные условия перед PR — R-4 Пуаро / №5 Локи). Ревью Пуаро (2026-12-06_14-47, §10) и Локи (2026-12-06_14-57, §4) — одобрены; их верификационные разделы с результатами моих независимых проверок не расходятся.
