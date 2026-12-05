# Постановка TASK-build-ci-drop-phpunit-duplicate: убрать дублирующий phpunit из CI

**Роль:** Аналитик Шерлок
**Дата:** 2026-12-05
**Объект:** `todo/TASK-build-ci-drop-phpunit-duplicate.todo.md`, `.github/workflows/ci.yml`, `Makefile`, `bin/local-check-proof`, `README.md`, `docs/guide/chains.md`, `docs/git-workflow/pull-request.md`
**Задача:** TASK-build-ci-drop-phpunit-duplicate

---

## 1. Итог

Постановка задачи создана командой `php vendor/bin/todo-md create TASK-build-ci-drop-phpunit-duplicate --type=build --author="Аналитик Шерлок (pi)" --value=V3 --complexity=C1 --priority=P1 --status=todo` и заполнена по `docs/todo-md/AGENTS_TASK_WRITING_GUIDE.md`. Валидация: `php vendor/bin/todo-md validate TASK-build-ci-drop-phpunit-duplicate` — **0 ошибок, 0 предупреждений**. Коммит не выполнялся, код не изменялся.

Решение владельца зафиксировано в §9 задачи без обсуждения: полный `vendor/bin/phpunit` в GitHub Actions не запускается; тесты — локально (`make check`), CI проверяет факт прогона механизмом `.make-check.json` + `bin/local-check-proof` (job `local-check`); средовые smoke-проверки (`liveness-smoke`, `phar-smoke`, `composer-host-smoke`) в CI остаются.

## 2. Проверенные факты (сверка контекста с кодовой базой)

| Утверждение контекста | Факт в кодовой базе |
| :--- | :--- |
| job `test` = setup-php 8.4 + setup-node 22 + composer install + `make liveness-smoke` + `vendor/bin/phpunit` | ✅ подтверждено (`.github/workflows/ci.yml`) |
| механизм `.make-check.json` + `bin/local-check-proof`, job «local-check-proof» | ✅ механизм подтверждён; фактический id job — `local-check` (name «Local make check proof (marker)»), цель Makefile — `local-check-proof`, скрипт — `bin/local-check-proof`; в постановке использованы точные имена |
| фильтр кода `bin/local-check-proof`: `src/\|apps/\|tests/\|config/\|bin/\|Makefile\|composer.*\|phpunit.xml.dist\|psalm.xml\|...` | ✅ подтверждён; `.github/` и документы в фильтр не входят — маркер для PR этой задачи не обязателен (зафиксировано в §6 задачи) |
| `HttpsProxyBridgeIntegrationTest` (TLS-прокси, `pcntl_fork`, 16 МиБ туннели, тайминговые бюджеты), локально 13 с | ✅ подтверждён путь `tests/Integration/Infrastructure/Service/AgentRunner/Codex/HttpsProxyBridgeIntegrationTest.php` |
| комментарий владельца в `bin/local-check-proof` от 2026-11-26 | ✅ подтверждён (шапка скрипта: «CI не запускает проверки — проверяет, что локальный прогон был») |
| README.md и docs/guide/chains.md — «упоминания phpunit в CI» | ⚠️ не подтверждено: упоминания `vendor/bin/phpunit` там — примеры команды шага `quality_gate` в YAML цепочек (функциональность продукта), а не описание CI проекта (см. §3, F-2) |
| docs/git-workflow/pull-request.md — обновить правило | ⚠️ файл вне git-дерева проекта (см. §3, F-1) |

## 3. Находки (дыры в исходной постановке)

- **F-1 (критичная): `docs/git-workflow/` не отслеживается git.** `docs/.gitignore` игнорирует `conventions/`, `git-workflow/`, `todo-md/` — это копии документации composer-пакетов (`prikotov/git-workflow`, `prikotov/todo-md`). `git ls-files docs/git-workflow/` — пусто. Правка `docs/git-workflow/pull-request.md` не попадёт в git/PR этого репозитория и не будет проверена CI. Варианты: (а) правка в upstream-пакете `prikotov/git-workflow` + обновление через composer; (б) дублирование правила в отслеживаемом документе проекта. Записано в задачу как риск R2; решение — за тимлидом/владельцем до старта исполнителя.
- **F-2: упоминания phpunit в `README.md` (строка quality_gate-примера) и `docs/guide/chains.md` (пример шага `quality_gate`) не относятся к CI проекта.** Пункт Must «3 документа обновлены» может не выполниться буквально: по двум файлам из трёх ожидаемый результат — вывод «правка не требуется». Записано как риск R4 с требованием уточнить объём у тимлида.
- **F-3: переименование job `test` меняет имя статус-проверки.** Если имя job входит в required status checks защиты ветки, после переименования PR будет ждать несуществующую проверку; нужна синхронизация настроек репозитория (вне git). Записано как риск R5 и шаг плана; защита ветки при этом не ослабляется (согласование с Out of Scope).
- **F-4 (мелкое): расхождение в списке прогонов.** В описании инцидента — 2 успеха и 1 падение (main success, PR #548 success, PR #549 failure), в переданных ID — 1 success и 2 failure (47477945334 / 47481464875 / 47476759465). Соответствие ID веткам не задано; в §8/§9 задачи ID приведены как есть, с явной оговоркой.

## 4. Что вошло в постановку

- §0 Human Brief: проблема (CI дублирует локальный прогон; нестабильные сетевые/fork-тесты на shared-раннере 13 с / 2:40 / 5:17; блокировка docs-only PR #549), путь (убрать дубликат, оставить smoke + proof), результат.
- §2 Scope: In — `ci.yml` (job `test` без `vendor/bin/phpunit`, переименование job), `README.md`, `docs/guide/chains.md`, `docs/git-workflow/pull-request.md`; Out — механизм маркера, `local-check`, `HttpsProxyBridgeIntegrationTest`, защита ветки, состав `make check`, поведение smoke-проверок.
- §3 MoSCoW: Must — удаление `vendor/bin/phpunit` (grep-критерий), сохранение `liveness-smoke`, переименование job, 3 документа, зелёный CI; Won't — удаление `local-check-proof`, ослабление защиты ветки, `@skip` сетевых тестов, изменение состава `make check`, запуск проверок в CI.
- §5 DoD: `grep -rn "vendor/bin/phpunit" .github/` — пусто; во всех документах CI-запуск phpunit не упоминается как обязательный; required checks согласованы; CI на PR зелёный.
- §7 Risks: R1 — маркер можно подделать (существующий осознанный компромисс, записан явно); R3 — CI больше не ловит «зелёный локально, красный на PHP 8.4.1» (смягчение: smoke-проверки на точном PHP 8.4.1 ловят контракты окружения); R2/R4/R5 — находки выше.
- §8 Sources: файлы и прогоны GitHub Actions с ID 47477945334 (success), 47481464875 (failure), 47476759465 (failure).

## 5. Проверки

- `php vendor/bin/todo-md validate TASK-build-ci-drop-phpunit-duplicate` — 0 ошибок, 0 предупреждений.
- Общий `php vendor/bin/todo-md validate` показывает 36 ошибок / 77 предупреждения — все в ранее существующих legacy-файлах `todo/backlog/*` (старый формат; см. `TASK-chore-todo-md-legacy-validation`), к данной задаче отношения не имеют.
- PHPUnit/Psalm не запускались и не требуются: изменения ограничены файлом задачи в `todo/` (правки кода отсутствуют; исключение «Предварительные проверки» AGENTS.md).
