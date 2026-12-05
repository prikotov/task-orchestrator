---
type: build
created: 2026-12-05 06:00:05 (1796450405)
due: 
started: 2026-12-05 06:09:12 (1796450952)
completed: 2026-12-05 06:37:51 (1796452671)
cancelled: 
value: V3
complexity: C1
priority: P1
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Аналитик Шерлок (pi)
assignee: Бэкендер Тони (pi)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/ci-drop-phpunit-duplicate
pr: https://github.com/prikotov/task-orchestrator/pull/550
status: done
---

# TASK-build-ci-drop-phpunit-duplicate: Убрать дублирующий vendor/bin/phpunit из CI job test (оставить smoke-проверки и local-check-proof)

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Автоматическая проверка на GitHub (CI) на каждом PR повторно запускает все тесты проекта — тот же прогон, что разработчик уже делает локально через `make check`. Повтор ничего нового не показывает, но тратит время и минуты Actions.
- Часть тестов зависит от сети, параллельных процессов и точных таймингов: на общем сервере GitHub один и тот же код даёт время прогона 13 с / 2:40 / 5:17 и падения по таймаутам (превышение лимита времени), тогда как локально тест стабильно проходит за 13 с.
- Из-за этого нестабильный тест, не относящийся к коду PR, заблокировал слияние документационного PR #549: изменения готовы, но проверка красная не из-за них. Пока дубликат остаётся в CI, любой PR может быть заблокирован таким тестом.

### Варианты или путь решения (Solution Sketch)
- Путь решения (по решению владельца): убрать из CI полный прогон тестов как дубликат локального `make check`; оставить в CI только средовые smoke-проверки (быстрые проверки работоспособности окружения) и проверку маркера `local-check-proof` — CI убеждается, что тесты были запущены локально на последнем кодовом коммите.

### Ожидаемый результат (Expected Result)
- CI на PR больше не краснеет из-за нестабильных тестов, не относящихся к коду PR; документационные PR снова сливаются без ожидания чужих тестов. Полнота тестов гарантируется локальным `make check` и маркером, а CI проверяет контракты окружения (точный PHP 8.4.1, Node, Phar-сборка) и факт локального прогона.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> **User Story:** Как владелец репозитория, я хочу убрать из CI дублирующий прогон тестов, чтобы нестабильные сетевые тесты на общем раннере не блокировали слияние PR, а полнота тестов опиралась на локальный `make check` и маркер.

### Цель по SMART (Goal)
- **S:** из job `test` workflow [`.github/workflows/ci.yml`](../../.github/workflows/ci.yml) удалить шаг `vendor/bin/phpunit`, переименовать job по смыслу (например, `liveness-smoke`), сохранить `make liveness-smoke` и jobs `phar-smoke`/`composer-host-smoke`/`local-check`; актуализировать три документа: [`README.md`](../../README.md), [`docs/guide/chains.md`](../../docs/guide/chains.md), [`docs/git-workflow/pull-request.md`](../../docs/git-workflow/pull-request.md).
- **M:** `grep -rn "vendor/bin/phpunit" .github/` — пусто; во всех документах CI-запуск phpunit не упоминается как обязательный; CI на PR зелёный.
- **A:** изменения ограничены CI-workflow и документацией; механизм маркера локального прогона уже работает.
- **R:** устраняет дублирование локального прогона и блокировки PR нестабильными тестами (инцидент PR #549).
- **T:** одна ветка `task/ci-drop-phpunit-duplicate`, один PR.

## 2. Контекст и Границы (Context and Scope)

*   **Где делаем:** [`.github/workflows/ci.yml`](../../.github/workflows/ci.yml) (job `test`), [`README.md`](../../README.md), [`docs/guide/chains.md`](../../docs/guide/chains.md), [`docs/git-workflow/pull-request.md`](../../docs/git-workflow/pull-request.md).
*   **Текущее поведение:** job `test` = `setup-php 8.4` + `setup-node 22` + `composer install` + `make liveness-smoke` + `vendor/bin/phpunit`. Средовые smoke-проверки уже вынесены в jobs `phar-smoke` и `composer-host-smoke`; проверка маркера локального прогона — job `local-check` («Local make check proof (marker)») через цель `make local-check-proof` → [`bin/local-check-proof`](../../bin/local-check-proof).
*   **Прецеденты для переиспользования:** механизм маркера `.make-check.json` (пишет цель `check` в [`Makefile`](../../Makefile), верифицирует [`bin/local-check-proof`](../../bin/local-check-proof)); задача [`TASK-build-doc-checks-ci`](TASK-build-doc-checks-ci.todo.md) — прецедент «CI не запускает проверки, а проверяет след локального прогона».
*   **Критичные конвенции:** классы не создаются (правки только в CI-workflow и документации); коммиты — Conventional Commits, типы `ci`/`docs` (см. [Коммиты](../../docs/git-workflow/commits.md)).
*   **Границы (Out of Scope):** сам механизм `.make-check.json` + `bin/local-check-proof` (не менять); job `local-check` по существу; [`tests/Integration/Infrastructure/Service/AgentRunner/Codex/HttpsProxyBridgeIntegrationTest.php`](../../tests/Integration/Infrastructure/Service/AgentRunner/Codex/HttpsProxyBridgeIntegrationTest.php) (не чинить — локально стабилен); защита ветки (не ослаблять; синхронизация required checks — см. R5); состав `make check` и цели проверок в [`Makefile`](../../Makefile); поведение средовых smoke-проверок (`liveness-smoke`, `phar-smoke`, `composer-host-smoke`).

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [x] Из job `test` workflow [`.github/workflows/ci.yml`](../../.github/workflows/ci.yml) удалён шаг `vendor/bin/phpunit`: `grep -rn "vendor/bin/phpunit" .github/` — пусто.
- [x] `make liveness-smoke` в этом же job сохранён.
- [x] Имя job `test` сохранено (id и отсутствие `name:`) — required status check защиты ветки `main` привязан к контексту `test`; переименование сломало бы защиту до ручной синхронизации владельцем. Комментарий-контракт в `ci.yml` фиксирует причину (см. §9).
- [x] Три документа актуализированы: [`README.md`](../../README.md) и [`docs/guide/chains.md`](../../docs/guide/chains.md) — упоминания `vendor/bin/phpunit` в контексте CI; [`docs/git-workflow/pull-request.md`](../../docs/git-workflow/pull-request.md) — правило: полнота тестов = локальный `make check` + маркер `.make-check.json`, CI = smoke-проверки + `local-check-proof` (см. риски R2 и R4).
- [x] CI на PR зелёный (все jobs workflow проходят; имя required check `test` не менялось — синхронизация не требуется).
### ⚫ Won't Have (Не будем делать)
- Удаление job `local-check` и механизма `.make-check.json` + `bin/local-check-proof`.
- Ослабление защиты ветки.
- Пометка сетевых тестов `@skip`, отключение их или изменение их поведения.
- Изменение состава `make check` и целей проверок в [`Makefile`](../../Makefile).
- Запуск тестов и проверок в CI (решение владельца, §9).

## 4. План реализации (Implementation Plan)
1. [x] [`.github/workflows/ci.yml`](../../.github/workflows/ci.yml): удалить шаг `- run: vendor/bin/phpunit` из job `test`; имя job (id и `name:`) не менять — required status check; остальные шаги и jobs не менять.
2. [x] Синхронизация required status checks не требуется: имя job `test` сохранено.
3. [x] [`README.md`](../../README.md) и [`docs/guide/chains.md`](../../docs/guide/chains.md): проверить упоминания `vendor/bin/phpunit` на CI-контекст и актуализировать; если упоминания — только примеры команды шага `quality_gate` цепочек продукта (текущее состояние), зафиксировать вывод «правка не требуется» в отчёте исполнителя — см. R4.
4. [x] [`docs/git-workflow/pull-request.md`](../../docs/git-workflow/pull-request.md): зафиксировать правило из Must; способ фиксации определить по R2 (upstream-пакет `prikotov/git-workflow` либо отслеживаемый документ проекта) — определить до начала правок.
5. [x] Выполнить самопроверку (§6), добиться зелёного CI на PR.

## 5. Критерии приёмки (Definition of Done)
- [x] `grep -rn "vendor/bin/phpunit" .github/` — пусто.
- [x] `make liveness-smoke` присутствует в workflow; jobs `phar-smoke`, `composer-host-smoke`, `local-check` не изменены по существу.
- [x] Имя job `test` сохранено; required status check защиты ветки не затронут (R5 не сработал).
- [x] Во всех документах CI-запуск phpunit не упоминается как обязательный; правило «полнота тестов = локальный `make check` + маркер; CI = smoke-проверки + `local-check-proof`» зафиксировано в [`docs/git-workflow/pull-request.md`](../../docs/git-workflow/pull-request.md) способом из R2.
- [x] CI на PR зелёный.
- [x] Задача переведена в `done`, поле `pr` заполнено (по процессу проекта).

## 6. Самопроверка (Verification)
```bash
grep -rn "vendor/bin/phpunit" .github/                        # пусто
grep -rni "phpunit" README.md docs/guide/ docs/git-workflow/  # нет «CI запускает тесты» как обязательного
php vendor/bin/todo-md validate                               # задачи валидны
make md-links                                                 # внутренние ссылки документов
```
Примечание: PHPUnit/Psalm для этого изменения не требуются — правки ограничены CI-workflow и документацией (исключение «Предварительные проверки» AGENTS.md); при любом затрагивании кода — `make check` и маркер `.make-check.json`. Маркер для данного PR не обязателен: правки `.github/` и документов не попадают в фильтр кода `bin/local-check-proof`.

## 7. Риски и зависимости (Risks and Dependencies)
- **R1 (главный): маркер можно подделать.** `.make-check.json` записывается локально, CI проверяет только его содержимое — SHA можно указать вручную без запуска `make check`. Это существующий осознанный компромисс проекта (комментарий владельца в [`bin/local-check-proof`](../../bin/local-check-proof) от 2026-11-26: «CI не запускает проверки — проверяет, что локальный прогон был»). Записано явно; задачей не устраняется.
- **R2: `docs/git-workflow/pull-request.md` не в git-дереве проекта.** Каталог `docs/git-workflow/` — gitignore-копия документации пакета `prikotov/git-workflow` (`docs/.gitignore`: `git-workflow/`; `git ls-files docs/git-workflow/` — пусто). Правка этого файла не попадёт в git/PR этого репозитория. Способ фиксации правила согласовать: (а) upstream-пакет `prikotov/git-workflow` + обновление через composer; (б) продублировать правило в отслеживаемом документе проекта. ⚠️ Расхождение с исходной постановкой — решение за тимлидом/владельцем.
- **R3: CI перестаёт ловить «зелёный локально, красный на PHP 8.4.1» для бизнес-тестов.** Смягчение: `liveness-smoke` и `phar-smoke` выполняются на точном PHP 8.4.1-cli и ловят контракты окружения, а не бизнес-тесты; полнота бизнес-тестов закрыта локальным `make check` + маркером.
- **R4: упоминания phpunit в `README.md` и `docs/guide/chains.md` — не про CI.** По факту [`README.md`](../../README.md) и [`docs/guide/chains.md`](../../docs/guide/chains.md) содержат `vendor/bin/phpunit` как пример команды шага `quality_gate` в YAML цепочек (функциональность продукта), а не описание CI проекта. Ожидаемый объём правки по этим файлам может сократиться до вывода «правка не требуется» — уточнить объём у тимлида (влияет на пункт Must «3 документа обновлены»).
- **R5: переименование job ломает required status checks.** Имя проверки в защите ветки совпадает с именем job; после переименования `test` старое имя перестанет приходить, и PR будет ждать несуществующую проверку. Нужна синхронизация настроек защиты ветки (вне git, от владельца). Это не ослабление защиты, а поддержание её согласованности (см. Out of Scope).
- **Зависимости:** нет.

## 8. Источники (Sources)
- [x] [`.github/workflows/ci.yml`](../../.github/workflows/ci.yml) — job `test` (`setup-php 8.4`, `setup-node 22`, `composer install`, `make liveness-smoke`, `vendor/bin/phpunit`), jobs `phar-smoke`, `composer-host-smoke`, `local-check`.
- [x] [`Makefile`](../../Makefile) — цели `check` (запись маркера `.make-check.json`), `local-check-proof`, `liveness-smoke`, `phar-smoke`, `composer-host-smoke`.
- [x] [`bin/local-check-proof`](../../bin/local-check-proof) — верификация маркера; комментарий владельца от 2026-11-26 о компромиссе (маркер можно подделать; CI проверяет след, а не запускает проверки).
- [x] [`tests/Integration/Infrastructure/Service/AgentRunner/Codex/HttpsProxyBridgeIntegrationTest.php`](../../tests/Integration/Infrastructure/Service/AgentRunner/Codex/HttpsProxyBridgeIntegrationTest.php) — источник нестабильности (TLS-прокси, `pcntl_fork`, туннели 16 МиБ, тайминговые бюджеты); локально стабильно 13 с.
- [x] Прогоны GitHub Actions: [47477945334](https://github.com/prikotov/task-orchestrator/actions/runs/47477945334) (success), [47481464875](https://github.com/prikotov/task-orchestrator/actions/runs/47481464875) (failure), [47476759465](https://github.com/prikotov/task-orchestrator/actions/runs/47476759465) (failure) — на одном коде 13 с / 2:40 / 5:17; PR #549 (docs-only) заблокирован 2 падениями по таймаутам чужого теста.
- [x] [`README.md`](../../README.md), [`docs/guide/chains.md`](../../docs/guide/chains.md), [`docs/git-workflow/pull-request.md`](../../docs/git-workflow/pull-request.md) — документы для актуализации.
- [x] Задача [`TASK-build-doc-checks-ci`](TASK-build-doc-checks-ci.todo.md) — прецедент механизма маркера локального прогона.

## 9. Комментарии (Comments)
- **Решение владельца (зафиксировано, не оспаривается):** полный `vendor/bin/phpunit` в GitHub Actions не запускать — тесты выполняются локально (`make check`), а CI проверяет, что тесты были запущены и отработали: механизм `.make-check.json` + `bin/local-check-proof` (job `local-check`). Средовые smoke-проверки (`liveness-smoke`, `phar-smoke`, `composer-host-smoke` — требуют точного PHP 8.4.1-cli, Node, Phar-сборки, локально невоспроизводимы) в CI остаются.
- **Отступление от Must Have (переименование job `test`), утверждено тимлидом:** job не переименован — ни id, ни `name:`. Причина: required status check защиты ветки `main` привязан к контексту `test`, а в GitHub Actions контекст чека = display `name:` job'а, при его отсутствии — id; любое изменение сломало бы защиту до ручной синхронизации владельцем. Причина зафиксирована комментарием-контрактом в `ci.yml`. Постановка приведена к фактическому поведению; R5 (риск синхронизации) не сработал.
- **Решение тимлида по R2 (вариант б):** правило «полнота тестов = локальный `make check` + маркер `.make-check.json`; CI = средовые smoke-проверки + `local-check-proof`» зафиксировано в отслеживаемом документе проекта — [`AGENTS.md`](../../AGENTS.md), раздел «Предварительные проверки». Каталог [`docs/git-workflow/`](../../docs/git-workflow) — gitignore-копия документации пакета `prikotov/git-workflow`; правки этих файлов в PR не попадают. Перенос правила в upstream-пакет — перенос в upstream-пакет не планируется — правило действует из `AGENTS.md` проекта.
- **Замечание к исходным данным (не блокирует):** в описании инцидента — два успеха и одно падение (main — success, PR #548 — success, PR #549 — failure), а в списке Sources — один success и два failure ID прогонов; соответствие ID прогонов веткам/PR не задано. ID приведены как переданы, без домысливания соответствия.

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-05 06:00:05 (1796450405) | Аналитик Шерлок (pi) | Создание задачи |
| 2026-12-05 06:19:54 (1796451594) | Бэкендер Тони (pi) | §9: зафиксировано решение тимлида по R2 (вариант б) — правило полноты тестов в AGENTS.md; docs/git-workflow/ — gitignore-копия пакета, upstream-синк — отдельный техдолг |
