# Исполнение задачи B: пример обработки ValueError в enum.md приведён к правилам исключений

**Роль:** Архитектор Гэндальф
**Дата:** 2026-12-14
**Объект:** `prikotov/coding-standard`, ветка `task/docs-align-exception-examples`; файл `docs/conventions/core-patterns/enum.md` (пример обработки `\ValueError`); зеркало `/home/dp/MyProjects/task-orchestrator/docs/conventions/core-patterns/enum.md`
**Задача:** TASK-docs-enum-valueerror-example

---

## 0. Простое описание

Пример оборачивания ошибки `\ValueError` (возникает при создании enum из невалидного значения) терял причину сбоя: исходная ошибка не передавалась в поле `previous`, а сообщение `'Unknown value.'` не называло само невалидное значение. Блок был оформлен без `<?php` и `declare(strict_types=1);`. Теперь пример сохраняет исходную ошибку, называет невалидное значение в сообщении и оформлен как полноценный копируемый PHP-фрагмент.

## 1. Суть правки (механическое исполнение утверждённого Solution Sketch)

Файл: `docs/conventions/core-patterns/enum.md`, блок «Пример обработки исключения `\ValueError`» (строки 109–121 после правки).

Было:
```php
use ProjectName\Common\Exception\ValidationException;

try {
    $enum = ProjectStatusEnum::from($input);
} catch (\ValueError) {
    throw new ValidationException('Unknown value.');
}
```

Стало:
```php
<?php

declare(strict_types=1);

use ProjectName\Common\Exception\ValidationException;
use ProjectName\Common\Module\Project\Application\Enum\ProjectStatusEnum;

try {
    $enum = ProjectStatusEnum::from($input);
} catch (\ValueError $e) {
    throw new ValidationException(sprintf('Unknown project status value: %s.', $input), previous: $e);
}
```

- Перехват `catch (\ValueError $e)` — исходная ошибка доступна для передачи в `previous`.
- Бросок `ValidationException` с информативным сообщением `sprintf('Unknown project status value: %s.', $input)` и `previous: $e` — общее правило `exception.md` «при оборачивании всегда передавать previous» выполнено; сообщение называет невалидное значение.
- Блок оформлен по формату примеров пакета (AGENTS.md): `<?php`, пустая строка, `declare(strict_types=1);`, пустая строка, use-импорты, затем `try`/`catch`.
- Категория `ValidationException` (ошибка клиента, 4xx) сохранена — решение архитектора: остаются общие классы категорий, именованные исключения не добавляются (отчёт 2026-12-13_18-38, Q7/Q8a).
- Перехват `\ValueError` законен: `enum.md` прямо предписывает оборачивать его; в запретном списке `exception.md` его нет. Не путать с запретом бросков базовых исключений.

### Оформление use-импортов (уточнение в рамках Sketch)

Solution Sketch предписывает «use-импортами по формату примеров пакета». Добавлены оба импорта, необходимые для копируемости фрагмента:
- `ProjectName\Common\Exception\ValidationException` (бросаемое исключение);
- `ProjectName\Common\Module\Project\Application\Enum\ProjectStatusEnum` (класс, referenced в `ProjectStatusEnum::from($input)`).

Импорт `ProjectStatusEnum` взят из соседнего примера этого же файла (пример `match` в `StatusBadge`, строка 80) — тот же namespace `…\Module\Project\Application\Enum`. Это обеспечивает Expected Result задачи («полноценный PHP-фрагмент, который можно копировать») и согласованность с форматом примеров пакета. Namespace в блоке не добавляется: это процедурная иллюстрация try/catch, не класс (как и исходный блок). Переменная `$input` — иллюстративный внешний вход (по аналогии с `$handler`/`$dto` в примере перехвата `exception.md`); `php -l` проверяет синтаксис, не определённость переменных.

## 2. Размер изменения

`git diff --stat`: `docs/conventions/core-patterns/enum.md | 9 +++++++--` (блок расширен заголовком `<?php`/`declare`, вторым импортом, `$e` в catch, `sprintf`+`previous` в броске). Прочие примеры файла (создание enum, `match`/StatusBadge) и текст правил не тронуты.

## 3. Проверки

| Проверка | Результат |
|---|---|
| `php -l` извлечённого сниппета обработки `\ValueError` | `No syntax errors detected` |
| `grep -nE 'previous: \$e\|Unknown project status value' docs/conventions/core-patterns/enum.md` | строка 120 — оба присутствуют |
| `composer check` (PHPUnit 345/1050, sniff-tests, validate-docs 76, validate-md-links 149, validate-language ≤1.9%, validate-todo 8/0, phpstan OK, phpcs src/ OK) | зелёный |
| `make md-links` (task-orchestrator, 533 файла) | все внутренние ссылки валидны |
| Зеркало `diff -rq docs/conventions …/task-orchestrator/docs/conventions` | побайтно идентично |

## 4. Границы и допущения

- Изменён только блок обработки `\ValueError`; остальные примеры и текст правил не менялись (Out of Scope соблюдён).
- Перехват `\ValueError` не убирался (Won't Have); именованные исключения не добавлялись (Won't Have).
- Допущение по оформлению: второй use-импорт (`ProjectStatusEnum`) добавлен для копируемости фрагмента в рамках формулировки Sketch «use-импортами по формату примеров пакета»; namespace-строка не добавлялась (процедурная иллюстрация). Зафиксировано явно для ревьювера.
- Зеркало синхронизировано копированием; побайтная идентичность подтверждена.
- Коммиты не выполнялись (правит рабочее дерево архитектор, коммитит тимлид).

## 5. Источники

- Отчёт архитектора `docs/agents/reports/system-architect/2026-12-13_18-38_task-docs-align-exception-examples-decisions.md` (task-orchestrator), Q8a и Q7.
- Конвенция «Enum»: `docs/conventions/core-patterns/enum.md` (пакет).
- Конвенция «Исключения»: `docs/conventions/core-patterns/exception.md` (пакет).
- Формат примеров: `AGENTS.md` пакета (раздел «Форматирование»).
