# Постановка TASK-fix-complexity-input-contract: единый контракт входа уровня сложности CLI

**Роль:** Аналитик Шерлок
**Дата:** 2026-12-15
**Объект:** CLI-граница уровня сложности — `apps/console/src/Module/Orchestrator/Command/OrchestrateCommand.php`, `apps/console/src/Module/Orchestrator/Command/RunCommand.php`, `apps/console/src/Module/Orchestrator/Service/TaskComplexityResolverService.php` (+ интерфейс), встроенный парсер `docs/agents/skills/run-subagent/scripts/watch-subagent.sh`; документация `docs/guide/cli.md`, `docs/guide/troubleshooting.md`, `docs/guide/roles.md`
**Задача:** TASK-fix-complexity-input-contract

---

## Итог

Создана постановка `todo/TASK-fix-complexity-input-contract.todo.md` (type: fix, V2, C2, P3; author: Аналитик Шерлок (pi@qwen4-max~high); assignee: Бэкендер Тони (pi); reviewer: Ревьювер Бэка Пуаро (pi); status: todo). Предмет — три находки ревью CLI-границы уровня сложности, вынесенные решением Архитектора Гэндальфа D3.1 в одну задачу:

1. `--task-id`: `VALUE_REQUIRED` у `agent:orchestrate` vs `VALUE_OPTIONAL` у `agent:run` (Локи, №7) → выравнивание обоих объявлений до `VALUE_REQUIRED`.
2. `fromTaskFile()` ищет `^complexity:` по всему файлу (флаг `m`), а не только во front matter (Локи, №7) → строгий разбор блока front matter.
3. Несимметричный регистр: опция строгая, файл читается без учёта регистра (флаг `i`) (Пуаро, R-2) → каноничный верхний `C0–C5`, оба входа строгие (рекомендация Гэндальфа).

Код не менялся; коммит не выполнялся (по поручению тимлида коммит делает он сам).

## Инвентарь перепроверен (2026-12-15, ветка task/complexity-input-contract)

- `OrchestrateCommand.php:103` — `--task-id` `VALUE_REQUIRED`; `:104` — `--complexity` `VALUE_REQUIRED`.
- `RunCommand.php:58` — `--task-id` `VALUE_OPTIONAL` (асимметрия); `:57` — `--complexity` `VALUE_REQUIRED`.
- `TaskComplexityResolverService.php:93,:97` — шаблоны `/^complexity:[ \t]*(C[0-5])[ \t]*\r?$/mi` и `/^complexity:[ \t]*(\S+)[ \t]*\r?$/mi` (флаги `m` — весь файл, `i` — регистронезависимо); `fromOption()` :50-56 — строгий `/^C[0-5]$/`.
- Живые пробы: `agent:orchestrate "probe" --task-id --dry-run` → код 1, `The "--task-id" option requires a value.`; `agent:run -r backend_developer_levsha -t "probe" --task-id` → код 1, `Complexity is required: …` (пустое значение = не передано).
- Потребители резолвера: только `OrchestrateCommand.php:304` и `RunCommand.php:88`; DI — `config/services.yaml:128-131`.
- Файлов задач со строчным `complexity:` в `todo/` нет (поиск `^complexity: c` — пусто): ужесточение регистра существующие задачи не ломает.
- Утверждение «поле complexity файла задачи читается без учёта регистра» зафиксировано в трёх документах: `docs/guide/cli.md:46`, `docs/guide/troubleshooting.md:448`, `docs/guide/roles.md:203` — подлежат актуализации (M6 постановки).

## Ключевое обнаружение: вторая реализация парсера (включена в объём, M4)

Встроенный PHP-парсер `watch-subagent.sh:390-407` дословно копирует шаблоны резолвера, и комментарий :390 прямо декларирует идентичность эталонному парсеру `TaskComplexityResolverService::fromTaskFile()`. Правка только PHP-резолвера без скрипта ломает декларацию и даёт расхождение двух инструментов одного навыка run-subagent. В постановке синхронизация включена в Must Have (M4) с сохранением намеренного расхождения — умолчания `DEFAULT_TASK_COMPLEXITY = 3` при отсутствии поля (решение владельца 2026-12-06, `watch-subagent.sh:368`, документировано в `docs/guide/roles.md:203`). Это расширение относительно трёх исходных файлов Presentation — тимлиду подтвердить при передаче задачи; при исключении скрипта из объёма обязательны follow-up-задача и правка комментария скрипта в этом же PR (риск R1 постановки).

## Зафиксированные решения и границы

- Прецедент извлечения front matter — `vendor/prikotov/todo-md/src/TodoMd/Parser.php:73` (`parseFrontMatter()`, `removeBom()` :60); пакет — require-dev (`composer.json:34`), в production-код не подключается: минимальное извлечение реализуется в резолвере по тому же правилу. BOM обрабатывается (защита от регрессии класса M-1/CRLF).
- Тексты ошибок и коды выхода существующих сценариев сохраняются; единственное ожидаемое изменение текста — `--task-id` без значения у `agent:run` (ошибка разбора ввода вместо «Complexity is required…»).
- Out of Scope: `src/` (инвариант ниже CLI-границы закрыт TASK-refactor-orchestration-complexity-invariants), `.env`-дефолт уровня, умолчание C3 обёртки, resume, `fromOption()`, лестница отклонений `RoleConfigVo`, новые зависимости.
- Открытый вопрос владельца «дефолт уровня в .env» раскрыт в разделе 9 постановки: плюсы (удобство входа), минусы (отмена решения 2026-12-05 «уровень обязателен на входе»; скрытая зависимость от окружения; тихое поведение при отсутствии .env; невидимость источника уровня), рекомендация команды — НЕ в эту задачу, отдельное решение владельца. В Must Have не включён.
- Окончательное решение по регистру делегировано исполнителю с ревью (Гэндальф, D3.1); постановка фиксирует рекомендуемый контракт (каноничный верхний, оба входа строгие), отклонение — с обоснованием в обратном брифинге.

## Проверки постановки

- `php vendor/bin/todo-md validate TASK-fix-complexity-input-contract --strict` — ✓ 0 ошибок, 0 предупреждений.
- `make validate-todo` — ✓ 18 файлов, 0 ошибок (64 предупреждения — предсуществующие в других задачах, к новой задаче не относятся).
- `make md-links` — ✓ все внутренние ссылки валидны.
- PHPUnit/Psalm не запускались: изменений кода нет, только документация (исключение AGENTS.md).

## Допущения и риски

- Направление выравнивания `--task-id` → `VALUE_REQUIRED` и каноничный верхний регистр — рекомендации аналитика на основе D3.1; альтернативы отклонены с обоснованием в постановке (M1, M3, раздел 9).
- Несовместимость входов (строчное поле, поле в теле документа) требует записи в CHANGELOG с пометкой — включено в M6; ручные файлы вне git могут существовать (риск R2).
- Строки инвентаря актуальны на 2026-12-15; при расхождении к моменту реализации исполнитель перепроверяет поиском (план, п. 1).
