# Ревью бэкенда (полный повторный проход): пересмотренная форма инварианта «уровень сложности задаётся явно»

**Роль:** Ревьювер Бэка Пуаро
**Дата:** 2026-12-15 12:22
**Объект:** ветка `task/orchestration-complexity-invariants`, незакоммиченные изменения рабочего дерева поверх HEAD `091b7004` — 12 изменённых файлов (`git diff --numstat` по ним: +298/−103), плюс удаление файла задачи из `todo/done/` (−192) и новый неотслеживаемый файл `todo/TASK-refactor-orchestration-complexity-invariants.todo.md` (194 строки). Код: модули `ChainExecution` (Application) и `DynamicLoop` (Integration), 4 тестовых файла. Документация: [ADR-006](../../../adr/006-execution-strategy-composition.md), отчёт проектирования Гэндальфа, файл задачи.
**Задача:** TASK-refactor-orchestration-complexity-invariants
**PR:** https://github.com/prikotov/task-orchestrator/pull/575 (не слит)
**Проект пересмотра:** раздел «Пересмотр D1.1 (2026-12-15, по директиве владельца)» отчёта [отчёт проектирования](../system-architect-gandalf/2026-12-14_23-08_orchestration-complexity-invariants-design.md), пункты R1–R7.
**Предыдущее ревью (доредакционная форма):** [2026-12-15_00-23_orchestration-complexity-invariants-review.md](2026-12-15_00-23_orchestration-complexity-invariants-review.md) — APPROVE после верификации M-1.

Директива владельца, к которой восходит пересмотр: «для гарантии "уровень задан" нужно выставить поле not null и не городить лишний код». Реализация пересмотра: рантайм-защиты `?? throw new LogicException(...)` в трёх стратегиях удалены, контракт `ExecutionStrategyInterface::execute()` получил обязательный третий параметр `int $complexity`.

---

## 1. Вердикт

**✅ APPROVE.**

- **Блокирующих замечаний — 0. Замечаний (Change Request) — 0.**
- Пересмотр R1–R7 воспроизведён буквально: guard границы Application на месте и остаётся первым действием; `execute()` контракта типизирован `int $complexity` (без default, без nullable); handler передаёт `$command->complexity`; три рантайм-защиты удалены вместе со своими текстами; resume-путь, `ChainSessionWriter` и CLI не затронуты ни одной строкой.
- Тесты не ослаблены: удалены ровно 3 guard-теста стратегий, добавленных первым проходом; 31 вызов `execute()` получил третий аргумент; тест границы **усилен** (`with(...)` по третьему аргументу). Диффом не удалено ни одного утверждения вне удалённых тестов.
- Проверки зелёные: PHPUnit 2098/2098 (2 skipped), Psalm 0 ошибок, PHPStan 0, Deptrac 0 нарушений, PHPMD 0, PHPCS по `src/` OK, PHPCS по тестам — счёт нарушений идентичен HEAD, md-links OK, validate-todo 0 ошибок, validate-language и validate-roles OK.
- **Наблюдений — 5** (§9). Все без обязательных действий: это остаточные риски и точки будущей точности, решения по которым — за тимлидом. Ни одно не является отклонением от постановки или от принятого проекта.
- **Процессных условий до merge — 2** (§10): маркер `.make-check.json` обязан переехать на новый кодовый коммит; задача сейчас `in_progress` и возвращена в `todo/` — перед merge её нужно вернуть в `todo/done/` со статусом `done`.

Код ревьюер не менял (запрет постановки соблюдён) — в рабочем дереве появился только этот файл отчёта.

---

## 2. Дельта к доредакционной форме

| Файл | +/− | Что сделано |
| :--- | :--- | :--- |
| [`ExecutionStrategyInterface.php`](../../../../src/Module/ChainExecution/Application/Contract/Chain/ExecutionStrategyInterface.php) | +8/−1 | `execute()` — третий обязательный параметр `int $complexity`; PHPDoc объясняет источник и границу гарантии |
| [`OrchestrateChainCommandHandler.php`](../../../../src/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommandHandler.php) | +4/−1 | диспетчеризация передаёт уровень третьим аргументом; PHPDoc дополнен; guard не тронут |
| [`StaticExecutionStrategyService.php`](../../../../src/Module/ChainExecution/Application/Service/Chain/StaticExecutionStrategyService.php) | +6/−5 | сигнатура + `$complexity` вместо `?? throw LogicException(...)` |
| [`ConditionalExecutionStrategyService.php`](../../../../src/Module/ChainExecution/Application/Service/Chain/ConditionalExecutionStrategyService.php) | +6/−5 | то же |
| [`DynamicExecutionStrategy.php`](../../../../src/Module/DynamicLoop/Integration/Service/ChainExecution/DynamicExecutionStrategy.php) | +5/−5 | сигнатура; локальное присваивание с защитой удалено целиком |
| [`OrchestrateChainCommand.php`](../../../../src/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommand.php) | +4/−0 | PHPDoc: в execute-пути уровень идёт `int`-параметром; поле остаётся транспортом CLI и источником resume-override |
| `tests/.../StaticExecutionStrategyTest.php` | +8/−24 | −1 guard-тест, +третий аргумент в 5 вызовах, комментарий |
| `tests/.../DynamicExecutionStrategyTest.php` | +19/−22 | −1 guard-тест, +третий аргумент в 16 вызовах, комментарий |
| `tests/.../ConditionalExecutionStrategyTest.php` | +13/−30 | −1 guard-тест и заголовок секции, +третий аргумент в 10 вызовах, комментарий |
| `tests/.../OrchestrateChainCommandHandlerComplexityRequiredTest.php` | +12/−1 | тест границы усилен `with(...)`; шапка описывает новую форму |
| [`docs/adr/006-execution-strategy-composition.md`](../../../adr/006-execution-strategy-composition.md) | +47/−2 | статус, дата, датированный блок, раздел дополнения |
| [отчёт проектирования](../system-architect-gandalf/2026-12-14_23-08_orchestration-complexity-invariants-design.md) | +166/−7 | шапка-указатель, правки инвентаря с зачёркиванием, раздел пересмотра R1–R7 |
| `todo/done/TASK-refactor-orchestration-complexity-invariants.todo.md` → `todo/…` | −192 / новый файл | задача переоткрыта (`in_progress`), ссылки поправлены под новую глубину каталога |

Исполняемого кода в `src/` стало меньше: удалены три рантайм-защиты (по 3–4 строки каждая) и дубль текста отказа, добавлен только тип в контракте и один аргумент в диспетчеризации. Это ровно директива владельца.

---

## 3. Проверки

Все команды запускались отдельно, код возврата — фактический. Рабочее окружение: PHP 8.5.13 (как и в предыдущем проходе; CI фиксирует 8.4.1).

| Команда | Код | Итог |
| :--- | :--- | :--- |
| `vendor/bin/phpunit` (весь набор, 3м50с) | **0** | `OK, but some tests were skipped! Tests: 2098, Assertions: 7271, Skipped: 2` (было 2101 / 7277) |
| `vendor/bin/psalm --no-progress` | **0** | `No errors found!`; 178 info-уровня (число совпадает с прошлым проходом); сужение nullable-свойства в handler подтверждено без suppress |
| `vendor/bin/deptrac analyse --config-file=depfile.yaml --no-progress` | **0** | `Violations 0`, `Errors 0`, `Warnings 0`, `Allowed 1867`, `Uncovered 216` |
| `vendor/bin/phpstan analyse --no-progress` | **0** | `[OK] No errors` |
| `vendor/bin/phpmd analyze src --ruleset=phpmd.xml --baseline-file=phpmd.baseline.xml` | **0** | `No violations.` |
| `vendor/bin/phpcs --standard=phpcs.xml.dist -n src/` | **0** | Чисто |
| `vendor/bin/phpcs` по 4 изменённым тестовым файлам | **1** | 6 нарушений, **все предсуществующие**: пофайловые счётчики совпадают с версией HEAD (сверено `git show HEAD:<file> \| phpcs --stdin-path`): `DynamicExecutionStrategyTest` 1, `ConditionalExecutionStrategyTest` 5, остальные 0 |
| `vendor/bin/coding-standard-verify` | **0** | `prikotov/coding-standard is wired and up to date` |
| `vendor/bin/coding-standard-di-check` | **0** | `OK: non-service classes are excluded from Symfony DI` (пропуск DI-проверки — предсуществующее предупреждение инструмента) |
| `make md-links` | **0** | `All internal links valid` (545 файлов; проверен и якорь ссылок на раздел пересмотра и на раздел ADR-006) |
| `make validate-todo` | **0** | `Validated 18 file(s): 0 error(s), 65 warning(s)` (было 64 — см. §10 P-2) |
| `php vendor/bin/todo-md validate TASK-refactor-orchestration-complexity-invariants --strict` | **0** | `0 error(s), 1 warning(s)` |
| `make validate-language` | **0** | Warning-режим; ADR-006 и отчёт проектирования в списке превышений не появились |
| `make validate-roles` | **0** | OK |
| `git diff --check` | **0** | Пробельных ошибок нет |

Целевой `make check` как единая цель не запускался: он перезаписывает `.make-check.json`, а это артефакт исполнителя (ревьюер его не трогает). Все его составляющие прогнаны по отдельности — см. таблицу.

---

## 4. Соответствие пересмотру R1–R7

| Пункт | Требование | Факт | Статус |
| :--- | :--- | :--- | :--- |
| **R1** | Обязательный `int $complexity` третьим параметром `execute()`, защит нет | [`ExecutionStrategyInterface.php:30-35`](../../../../src/Module/ChainExecution/Application/Contract/Chain/ExecutionStrategyInterface.php) — третий параметр `int $complexity` (строка 33), без default и без nullable; реализации: Static `:41-45`, Conditional `:45-49`, Dynamic `:56-60` | ✅ |
| **R1** | Уровень резолвится один раз в handler'е после guard'а и передаётся аргументом | [`OrchestrateChainCommandHandler.php:57`](../../../../src/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommandHandler.php) — `$strategy->execute($chainInfo, $command, $command->complexity)` | ✅ |
| **R1** | Guard границы Application — первым действием, без изменений | `:46-50` — условие `resumeDir === null && complexity === null` и текст `MissingComplexityException` дословно прежние; отказ стоит до `loadChainInfo()` (`:52`) и `resolveStrategy()` (`:53`) | ✅ |
| **R1** | Стратегии используют параметр, `use LogicException;` сохранён для resume-отказов | Static `:46-49` и Conditional `:50-53` передают `$complexity` в провайдер; Dynamic использует `$complexity` в `loadDynamicChainConfig` (`:61`) и `startSession()` (`:70-76`). `LogicException` остаётся используемым: Static `:66`, Conditional `:111`, Dynamic `:122` — отказы resume | ✅ |
| **R1** | `ChainSessionWriter` не тронут | Файл отсутствует в `git status`/`git diff`; `private ?int $complexity = null` (`:37`) и guard в `writeSessionJson()` (`:397`) на месте | ✅ |
| **R2** | Отклонённые варианты не просочились в код | Сигнатура менялась (не «убрать защиты без смены сигнатуры»); VO/enum не появились; Start/Resume-контракты не разделялись; guard не переехал после `loadChainInfo()`; параметр дописан в конец | ✅ |
| **R3** | ADR-006: статус, датированный блок, раздел, история | См. §5.3 | ✅ |
| **R4** | Карта правок R4.1–R4.10 | Все точки закрыты; подробности — §5.1 и §6 | ✅ |
| **R4.5** | `resume()` и resume-источник не трогать | [`DynamicExecutionStrategy.php:112`](../../../../src/Module/DynamicLoop/Integration/Service/ChainExecution/DynamicExecutionStrategy.php) — сигнатура `resume()` двухпараметрическая; `:126` — `$complexity = $command->complexity ?? $state->getComplexity()` без изменений. Прогноз проекта «строка сместится на ~:123» не реализовался: удаление трёх строк присваивания (−3) компенсировано расширением сигнатуры (+3), строка осталась 126 | ✅ |
| **R4.6** | PHPDoc команды | [`OrchestrateChainCommand.php:41-44`](../../../../src/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommand.php) — новый абзац; сигнатура `?int $complexity = null` (`:50`) не менялась | ✅ |
| **R5** | Тест-план: guard-тесты удалить, тест границы усилить, провайдерские ожидания не менять | См. §6 | ✅ |
| **R6** | Won't Have: CLI, resume, формат session.json, внешнее поведение | `git diff --stat -- apps/` пуст; resume не тронут; формат сессии не менялся; успешные сценарии тестов не меняли ожиданий | ✅ |
| **R7** | Дельта объёма: меньше исполняемого кода | `src/` суммарно +33/−17, и весь прирост — типы, сигнатуры и PHPDoc; исполняемая логика сократилась (три защиты и локальное присваивание ушли) | ✅ |

---

## 5. Конвенции и документация

### 5.1. Контракт и слои

- Интерфейс остался на месте — `ChainExecution/Application/Contract/Chain/` (Application-слой), что соответствует обоснованию в его docblock (`ServiceContractDependencyRule` не считает его cross-module сервисом). Переездов и новых зависимостей между слоями нет: Deptrac 0 нарушений.
- Параметр обязательный и стоит последним; все параметры обязательные, deprecation-путей PHP 8.4/8.5 нет.
- Пустые наследники `StaticExecutionStrategyServiceInterface`/`ConditionalExecutionStrategyServiceInterface` собственных объявлений не имеют — правки реализаций достаточно.
- `MissingComplexityException` не тронут (Application-исключение своего модуля).

### 5.2. PHPDoc

Противоречий и остатков старой формы нет — проверено поиском:

- `grep -rn "must reject it before execution" src/ tests/ apps/ config/` → **0**;
- `grep -rn "DEFAULT_COMPLEXITY" src/ tests/ apps/` → **0**;
- `grep -rn "complexity ?? throw" src/ tests/ apps/` → **0**;
- `grep -rniE "по умолчанию C3|дефолт.{0,15}(C3|сложност)"` по затронутым файлам → ни одного упоминания дефолта сложности. Остались только не связанные с инвариантом формулировки: «Дефолтный таймаут / max_time» (`DynamicExecutionStrategy:39,42`, про секунды) и «дефолта нет, запуск без уровня невозможен» (`RunAgentCommand:19`).

Актуальность формулировок: интерфейс объясняет источник уровня и границу гарантии (`:27-29`), handler — что в execute-ветке уровень уже `int` (`:37-39`), команда — что поле остаётся транспортом CLI и источником resume-override (`:41-44`). Формулировка «резолвнутый guard'ом» в handler'е — неточность стиля (guard валидирует, а не резолвит), но она пришла из проекта R1 дословно; отмечена в §9 как наблюдение, не как замечание.

### 5.3. ADR-006

Проверено по шаблону принятой в проекте практики (образец — ADR-012):

| Требование R3 | Факт |
| :--- | :--- |
| Строка «Статус» | `Принято (дополнено 2026-12-15: обязательный int $complexity в execute())` — форма совпадает с ADR-012 (`Принято (дополнено 2026-06-25: …)`) |
| Дата | `2026-04-29 (дополнено 2026-12-15)` — как в ADR-012 |
| Датированный блок в «Обосновании» | `> **Дополнение (2026-12-15):** …` со ссылкой-якорем на раздел |
| Отдельный раздел | `## Дополнение 2026-12-15: обязательный \`int $complexity\` в \`execute()\`` с подразделами «Контекст дополнения», «Актуальный контракт», «Мотивировка» |
| Актуальная сигнатура | Приведена полностью (интерфейс + `resume()` + `supports()`) и совпадает с кодом один в один |
| Фактическое имя VO | Зафиксировано `ExecutionChainInfoVo`; исходный сниппет с `ChainDefinitionVo` сохранён как история |
| История сохранена | Исходный контракт, критерии, последствия, альтернативы — без правок; дополнение только добавляет |
| Якоря | Ссылка `#дополнение-2026-12-15-обязательный-int-complexity-в-execute` соответствует заголовку; `make md-links` зелёный |

`docs/guide/architecture.md` сигнатуру `execute()` не приводит (проверено: упоминания — `:94`, `:136`, `:150`, `:160` — без параметров) — правок не требует. Внешних документов с полной сигнатурой нет (`grep "ExecutionStrategyInterface" docs/` — только перечисления имён и ADR).

### 5.4. Отчёт проектирования

- Шапка содержит блок «Пересмотр (2026-12-15, по директиве владельца)» с якорем на раздел пересмотра; старые пункты D1.1/D2/D4 не удалены, а зачёркнуты с пометкой «Пересмотрено 2026-12-15» — история решений прослеживается.
- Раздел пересмотра содержит R1–R7 (форма и проверка анализатором, отклонённые варианты, ADR, карта правок, тест-план, проверка Won't Have, дельта/риски/процесс). Карта R4 сходится с кодом: R4.1–R4.7 реализованы, R4.8–R4.10 удалены.
- Нумерация «R1–R7» пересмотра не конфликтует с «R-1…R-6» рекомендаций прошлого ревью — в разделе это оговорено явно.

---

## 6. Статическая оценка тестов

### 6.1. Удалённые тесты — ровно три, все — guard-тесты стратегий

`git diff -- tests/ | grep "^-.*function "` → три строки, и это полный список удалённых методов:

| Файл | Метод | Строки в HEAD |
| :--- | :--- | :--- |
| `tests/Unit/Application/Service/Chain/StaticExecutionStrategyTest.php` | `executeWithoutComplexityThrowsBeforeProviderCall` | `:245-260` |
| `tests/Unit/Application/Service/Chain/DynamicExecutionStrategyTest.php` | `executeWithoutComplexityThrowsBeforeProviderCall` | `:721-739` |
| `tests/Unit/Module/ChainDefinition/Application/Service/Chain/ConditionalExecutionStrategyTest.php` | `testExecuteWithoutComplexityThrowsBeforeProviderCall` + заголовок секции «execute() — complexity invariant» | `:483-499` |

Счёт сходится арифметически и по факту прогона: 2101 − 3 = **2098** теста, 7277 − 9 + 3 = **7271** утверждение. Проверка аддитивности: каждый удалённый guard-тест давал три утверждения (`expects(never)` + `expectException` + `expectExceptionMessage`) → −9; тест границы до пересмотра давал 12 утверждений, сейчас — **15** (три ограничения добавленного `with()`), то есть +3. Итог −6 совпадает с наблюдаемой дельтой.

Добавленных тестов-заглушек нет: `git diff -- tests/ | grep "^+.*function "` → пусто. Все 10 удалённых пустых строк приходятся на тела удалённых тестов (проверено хунками `git diff -U0`), двойных пустых строк в изменённых файлах нет — замечание M-1 прошлого прохода не вернулось.

### 6.2. 31 вызов `execute()` — третий аргумент во всех

Скрипт с разбором скобок и запятых верхнего уровня по трём файлам: **31 вызов, у всех ровно 3 аргумента**, значения совпадают с картой R4:

| Файл | Вызовов | Строки (значение третьего аргумента) |
| :--- | ---: | :--- |
| `StaticExecutionStrategyTest.php` | 5 | 83→3, 122→3, 159→3, 197→3, 239→4 |
| `DynamicExecutionStrategyTest.php` | 16 | 112, 159, 206, 250, 290, 327, 375, 418, 462, 507, 553, 600, 652, 693, 920 → 3; 726 → 4 |
| `ConditionalExecutionStrategyTest.php` | 10 | 108 → 2; 147, 199, 245, 307, 357, 402, 441, 478, 522 → 3 |

Совпадает с тест-планом R4/R5 (включая особые значения: 4 в тестах передачи уровня и 2 в conditional-тесте). Вызовов через handler/CLI сигнатура не касается: моки `ExecutionStrategyInterface` PHPUnit генерирует под новую сигнатуру автоматически, `method('execute')` без `with()` продолжает работать (`OrchestrateChainCommandHandlerTest:63,84`).

### 6.3. Тест границы усилен

[`OrchestrateChainCommandHandlerComplexityRequiredTest.php:90-96`](../../../../tests/Unit/Common/Module/ChainExecution/Application/UseCase/Command/OrchestrateChain/OrchestrateChainCommandHandlerComplexityRequiredTest.php): к `expects(once())->method('execute')` добавлено `->with(self::isInstanceOf(ExecutionChainInfoVo::class), self::isInstanceOf(OrchestrateChainCommand::class), 3)` — это строго сильнее прежнего «вызван один раз». Два других сценария не менялись: отказ до любого I/O (`expects(never)` на `loadChainInfo`, `execute`, `resume` + тип и текст `MissingComplexityException`) и lawful-`null` при resume. Шапка файла описывает новую форму инварианта и объясняет, почему защит в стратегиях больше нет.

### 6.4. Ничего не ослаблено

Доказательство по диффу, а не по ощущению:

- Единственные удалённые утверждения — внутри трёх удалённых тестов; вне них удалена одна строка `$this->strategy->expects(self::once())->method('execute')->willReturn($executeResult);`, и она **заменена** более строгой версией с `with(...)` (п. 6.3).
- Комментарии в трёх тестах приведены в соответствие: «Уровень, переданный параметром `execute()`, доходит до провайдера» (`StaticExecutionStrategyTest:226-228`, `DynamicExecutionStrategyTest:710-712`, `ConditionalExecutionStrategyTest:91-93`) — формулировка соответствует тому, что вызов теперь передаёт уровень явно, а не читает поле команды.
- Импорты `use LogicException;` в трёх файлах не стали мёртвыми: в каждом файле осталось ровно по одному использованию — отказы resume (проверено счётчиком `LogicException::class`); PHPCS/PHPStan замечаний по неиспользуемым импортам не дают.
- Двойной критики «мёртвое покрытие» нет: удалённые сценарии описывали поведение, которого больше не существует (защита удалена), а не пропущенную ветку живого кода.

---

## 7. Целостность

- **Раздел 6 постановки** (`grep -rnE "complexity = 3|complexity \?\? 3|\?\? DynamicLoopSessionStateVo::DEFAULT_COMPLEXITY" src/Module/ChainExecution src/Module/DynamicLoop`) → **0 совпадений** (код возврата 1).
- **Законные остаточные `??`:** единственное `complexity ??` — resume-источник [`DynamicExecutionStrategy.php:126`](../../../../src/Module/DynamicLoop/Integration/Service/ChainExecution/DynamicExecutionStrategy.php) `$command->complexity ?? $state->getComplexity()` (критерий приёмки раздела 5 задачи). Остальные `??` по модулям — не про сложность (`timeout`, `maxTime`, `facilitator`, `participants`, конфиг ретраев и т. п.).
- **`int $complexity` без default:** в `src/` нет ни одного `int $complexity = …` (`grep -rn "int \$complexity = " src/` → только два `?int`-объявления: `ChainSessionWriter:37` — фаза жизненного цикла сессии, и `OrchestrateChainCommand:50` — транспорт CLI, который при resume законно передаёт `null`). Все остальные 35 объявлений `int $complexity` в `src/` — обязательные и не-nullable: Domain-интерфейсы мапперов/провайдеров обоих модулей, их Integration-реализации, `DynamicLoopSessionStateVo:25`, `RunAgentCommand:21`, `ChainSessionWriter::startSession()` и три `execute()` стратегий.
- **Psalm-сужение readonly-свойства** в handler: `vendor/bin/psalm` → `No errors found!`; новых подавлений не добавлено (`@psalm-suppress` в затронутых файлах — только предсуществующий `ArgumentTypeCoercion` для `array_map` в `StaticExecutionStrategyService.php:78`). Запасная форма из R1 (локальная переменная) не понадобилась.

---

## 8. Псевдо-глухие места: может ли `null` дойти до стратегии мимо guard'а

Проверено поиском и вручную — **путей нет**.

1. **Единственная точка вызова `execute()` в продакшн-коде** — `OrchestrateChainCommandHandler.php:57`. `grep -rn -- "->execute(" src/ apps/` даёт только несвязанные вызовы (`staticChainExecutor`, `dynamicLoopRunner`, `hookExecutor`, `commandBus`, `runner`). В `apps/` вызовов стратегий нет вообще: CLI создаёт команду и отдаёт её в `CommandBus`.
2. **Других реализаций и наследников нет:** `implements ...Static/ConditionalExecutionStrategyServiceInterface` — по одной (стратегии), `implements ExecutionStrategyInterface` — DynamicExecutionStrategy; `extends OrchestrateChainCommandHandler` — 0 совпадений.
3. **Динамических обходов нет:** `call_user_func`, `ReflectionMethod` по `execute` — 0 совпадений в `src/`, `apps/`, `bin/`.
4. **Стратегии конструируются напрямую только в тестах** (`new …Strategy` — 9 точек, все в `tests/`), и интеграционные тесты вызывают их через handler (прямых `$strategy->execute(...)` в `tests/Integration/` нет).
5. **Окно между guard'ом и диспетчеризацией невозможно:** `OrchestrateChainCommand` — `final readonly`, мутировать `complexity` между проверкой и вызовом нельзя; предикат guard'а — точное отрицание условия resume-ветки (`resumeDir === null && complexity === null` ↔ `resumeDir !== null ? resume : execute`), поэтому «execute-ветка при null-уровне» недостижима.
6. **Рантайм-страховка последней линии:** даже при будущей ошибке в guard передача `null` в `int $complexity` даёт `\TypeError` до входа в тело стратегии — но в текущем коде этот путь недостижим.

---

## 9. Наблюдения (действий не требуют; решение — за тимлидом)

**O-1. Тесты стратегий не различают «параметр» и «поле команды».**
Во всех 31 вызове третий аргумент равен `complexity` в команде того же теста. Если реализация начнёт читать `$command->complexity` вместо параметра, тесты этого не заметят (в handler'е значения совпадают по построению). Сейчас такой регресс ловится статическим анализом (`?int` в `int`-аргумент → `PossiblyNullArgument`), а не тестами. Вариант усиления — один тест, где значения расходятся (`command complexity: 3`, параметр `4`), — но это уже про форму проверки, а не про контракт.

**O-2. Отсутствие default в `execute()` ничем не закреплено.**
У `RunAgentCommand` есть тест, который пиннит именно это: `RunAgentCommandHandlerTest:354` `complexityIsRequired` ждёт `\ArgumentCountError` при конструировании без уровня — если кто-то вернёт default, тест покраснеет. Для стратегий аналогичного пина нет: `int $complexity = 3` в сигнатуре `execute()` не покраснит ни один тест (все вызовы передают три аргумента) и не вызовет ошибки Psalm — то есть единственный способ вернуть «тихий дефолт» теперь отлавливается только ревью. Проект R5.2 сознательно не тестирует гарантии языка, поэтому это остаточный риск, а не отклонение. При желании закрывается одним reflection-тестом (параметр без default и не nullable) без правок исполняемого кода.

**O-3. В ADR-006 исходный сниппет контракта не имеет inline-указателя на дополнение.**
Раздел «Контракт ExecutionStrategyInterface» (`:26-33`) сохраняет исторический `execute(ChainDefinitionVo $chain, …)`. Указатели есть выше (строка «Статус») и сразу ниже (датированный блок в «Обосновании»), но читающий только раздел контракта может процитировать устаревшую сигнатуру. Одна строка-ссылка в этом разделе сняла бы риск.

**O-4. Формулировка PHPDoc handler'а.** `:37` — «уровень уже гарантированно int: резолвнутый guard'ом». Guard уровень не резолвит (резолв — на CLI, handler лишь валидирует связку «новый запуск + уровень»). Формулировка пришла из проекта R1 дословно; при следующей правке файла её стоит уточнить.

**O-5. В файле задачи осталась историческая формулировка.** Пункт 3 плана (`Тесты: …`) в выполненной пометке перечисляет «guard-тесты трёх стратегий», которых больше нет; пересмотр оговорён в пометке к пункту 1. Читателю, открывшему только пункт 3, может показаться, что тесты на месте.

---

## 10. Процессные условия до merge (не правки кода)

**P-1. Маркер `.make-check.json` относится к предыдущему кодовому коммиту.**
Сейчас: `{"commit":"e6c52aec…"}` при HEAD `091b7004`. Пересмотр добавляет правки в `src/`, `tests/` — значит после коммита правок CI-проверка `local-check-proof` (`bin/local-check-proof`) потребует `checked_sha == HEAD^`. Порядок для исполнителя: закоммитить код и тесты → прогнать `make check` на этом коммите → закоммитить обновлённый маркер последним коммитом ветки. Иначе CI упадёт с сообщением о несовпадении SHA. Ревьюер маркер не трогает.

**P-2. Статус задачи и поле `pr`.**
Задача возвращена в `todo/` со `status: in_progress` (правомерно для переоткрытой доработки: `completed` заполнен и трактуется как «пройденный» этап — валидатор `todo-md --strict` даёт 0 ошибок). До merge по AGENTS.md нужно: отметить выполнение, перевести в `done`, перенести файл в `todo/done/`, актуализировать ссылки. Дополнительно: `pr: '#575'` даёт единственное предупреждение валидатора (`pr is not an http(s) URL`) — это +1 к счётчику предупреждений (64 → 65); предупреждение не фатально и совпадает по форме с другими активными задачами, но полный URL был бы уместнее: https://github.com/prikotov/task-orchestrator/pull/575.

---

## 11. Что не проверялось и остаточные риски

- **`make check` единой целью** не запускался (перезаписывает маркер исполнителя); все составляющие прогнаны отдельно и зелёные.
- **PHP 8.5.13 локально** против 8.4.1 в CI — как и в прошлом проходе; поведение обязательного параметра без default идентично, deprecation-путей нет (все параметры `execute()` обязательные).
- **Живые CLI-пробы** не запускались: `apps/` не тронут, guard недостижим снаружи (CLI всегда передаёт уровень при новом запуске), коды выхода не менялись.
- **Политика старых `session.json`** — вне объёма задачи (D3.2 проекта).
- **Тестовый хелпер с дефолтом** `DynamicExecutionStrategyTest:1458` — `int $complexity = 3`: тестовый код, инвариант не нарушает, отмечен ещё в прошлом ревью (R-6), в пересмотр не входил.
- **Внешние потребители библиотеки:** смена сигнатуры публичного Application-контракта — осознанное решение проекта (R7), фиксируется в CHANGELOG при релизе; в `docs/` иного места с полной сигнатурой нет, кроме ADR-006 (обновлён).

---

## 12. Памятка

1. Код пересмотра принят как есть — правок по итогам ревью не требуется.
2. Перед коммитом: прогнать `make check` на кодовом коммите и закоммитить `.make-check.json` последним коммитом (P-1).
3. Перед merge: задача в `done`, файл в `todo/done/`, ссылки актуализированы, в `pr` — полный URL (P-2).
4. Наблюдения O-1…O-5 — на усмотрение тимлида: ни одно не влияет на корректность инварианта и ни одно не требует переделки.
5. PR: https://github.com/prikotov/task-orchestrator/pull/575 — после P-1/P-2 готов к апруву владельца.
