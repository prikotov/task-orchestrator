# Исполнение задачи A: пример калькулятора косинусного сходства (пустые векторы + readonly)

**Роль:** Архитектор Гэндальф
**Дата:** 2026-12-14
**Объект:** `prikotov/coding-standard`, ветка `task/docs-align-exception-examples`; файл `docs/conventions/layers/domain/calculator.md` (первый PHP-пример); зеркало `/home/dp/MyProjects/task-orchestrator/docs/conventions/layers/domain/calculator.md`
**Задача:** TASK-docs-calculator-example-fix

---

## 0. Простое описание

В учебном примере калькулятора была проверка `if ($n === 0)`, обращающаяся к несуществующей переменной `$n` — скопированный код не запускался. Кроме того, класс был объявлен без `readonly`, хотя чек-лист того же файла требует `readonly`. Пример приведён в рабочее состояние: проверка пустоты теперь сравнивает первый вектор с пустым массивом, класс объявлен `final readonly`. Других правок в примере нет.

## 1. Суть правки (механическое исполнение утверждённого Solution Sketch)

Файл: `docs/conventions/layers/domain/calculator.md`, первый PHP-пример «Общий калькулятор косинусного сходства».

| Строка (до) | Было | Стало |
|---|---|---|
| 74 | `final class CosineSimilarityCalculator` | `final readonly class CosineSimilarityCalculator` |
| 88 | `        if ($n === 0) {` | `        if ($vectorA === []) {` |

- Семантика пустоты — утверждённый вариант: строгое сравнение первого вектора с пустым массивом `=== []` (O(1), без `count()`, однозначно для `list<float>`). После проверки равенства размерностей (`count($vectorA) !== count($vectorB)`) пустота второго вектора следует автоматически. Вариант `count($vectorA) === 0` отвергнут как более шумный (решение архитектора, отчёт 2026-12-13_18-38, Q4/F3).
- Сообщение `'Vectors must not be empty.'` и тип `DomainException` сохранены без изменений.
- `readonly` приведён в соответствие с чек-листом файла («Класс является `readonly`»).
- Согласованность с `exception.md`: бросается реализация `DomainException`, в `@throws` указан интерфейс `DomainExceptionInterface` — правило «выбрасываем реализацию, ловим интерфейс» выполнено (в примере уже было так, правок не потребовало).

## 2. Размер изменения

`git diff --stat`: `docs/conventions/layers/domain/calculator.md | 4 ++--` (2 строки изменены: объявление класса и условие пустоты). Прочие примеры файла (бизнес-калькулятор скидки), текст правил и чек-лист не тронуты.

## 3. Проверки

| Проверка | Результат |
|---|---|
| `php -l` извлечённого первого PHP-сниппета | `No syntax errors detected` |
| `grep -n '\$n ===' docs/conventions/layers/domain/calculator.md` | пусто |
| `grep -c 'final readonly class CosineSimilarityCalculator'` | 1 |
| `composer check` (PHPUnit 345/1050, sniff-tests, validate-docs 76 файлов, validate-md-links 149, validate-language ≤1.9%, validate-todo 8/0, phpstan OK, phpcs src/ OK) | зелёный |
| `make md-links` (task-orchestrator, 533 файла) | все внутренние ссылки валидны |
| Зеркало `diff -rq docs/conventions …/task-orchestrator/docs/conventions` | побайтно идентично |

## 4. Границы и допущения

- Изменён ровно один файл примера; текст правил, остальные примеры и чек-лист не менялись (Out of Scope задачи соблюдён).
- Зеркальная копия в task-orchestrator синхронизирована копированием изменённого файла; побайтная идентичность подтверждена `diff -rq`.
- Коммиты не выполнялись (по условию владельца: правит рабочее дерево архитектор, коммитит тимлид). В `git status` пакета — только 3 изменённых файла примеров (A/B/C) и предсуществующий неотслеживаемый каталог `tmp/` (не относится к правкам).

## 5. Источники

- Отчёт архитектора `docs/agents/reports/system-architect/2026-12-13_18-38_task-docs-align-exception-examples-decisions.md` (task-orchestrator), Q4/F3 и Q8b.
- Конвенция «Калькулятор»: `docs/conventions/layers/domain/calculator.md` (пакет).
- Конвенция «Исключения»: `docs/conventions/core-patterns/exception.md` (пакет).
