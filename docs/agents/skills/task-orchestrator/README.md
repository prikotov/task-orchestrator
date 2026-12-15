# Установка Task Orchestrator

Инструкция по установке `task-orchestrator` — утилиты командной строки для оркестрации ИИ-агентов.

## Требования

- **PHP >= 8.4.1**
- **Расширение PHP OpenSSL (`ext-openssl`)**
- **Расширение PHP Zlib (`ext-zlib`)**
- **Composer** (для варианта A)

## Вариант A: Composer (рекомендуется)

Глобальная установка (CLI доступен везде):

```bash
composer global require prikotov/task-orchestrator
```

В существующий проект:

```bash
composer require prikotov/task-orchestrator
```

Если Composer не установлен — см. [официальную инструкцию](https://getcomposer.org/).

Проверка:

```bash
~/.composer/vendor/bin/task-orchestrator --version   # глобальная установка
vendor/bin/task-orchestrator --version                # установка в проекте
```

## Вариант B: PHAR (альтернатива)

Скачать из [релизов GitHub](https://github.com/prikotov/task-orchestrator/releases):

```bash
curl -L -o task-orchestrator.phar https://github.com/prikotov/task-orchestrator/releases/latest/download/task-orchestrator.phar
chmod +x task-orchestrator.phar
mv task-orchestrator.phar /usr/local/bin/task-orchestrator
task-orchestrator --version
```

> **Примечание:** PHAR публикуется по мере возможности. Для основной поддержки дистрибутива используйте Composer; `agent:init`/`become-role` из PHAR поддерживаются полностью.

## Матрица возможностей

| Возможность | Исходники/Composer | PHAR |
|---|---|---|
| Основные CLI-команды | Полная поддержка | Вторичная поддержка по мере возможности |
| `agent:init` и установка `become-role` | Поддерживаются полностью: относительный симлинк на skill пакета | Поддерживаются полностью: управляемая копия в `.agents/skills/` + runtime-привязка `.phar-binding` |
| Запуск установленного `become-role` | `bash .agents/skills/become-role/scripts/become-role.sh <role\|file>` | Та же команда через `bash`; CLI запускается по пути из `.phar-binding` |

PHAR-установка фиксирует физический путь архива в `.phar-binding`: после перемещения или удаления PHAR повторите `php task-orchestrator.phar agent:init --force` из нового расположения (ручная чистка кеша не нужна — кеш контейнера изолируется по физическому пути архива, а устаревший кеш-корень прежнего расположения удаляется автоматически при следующем запуске).

## Подключение `become-role`

В проекте-потребителе Composer после установки пакета выполните:

```bash
php vendor/bin/task-orchestrator agent:init
bash .agents/skills/become-role/scripts/become-role.sh <role|file>
```

В локальной копии исходников используйте `bin/console agent:init`. Из PHAR — `php task-orchestrator.phar agent:init` из корня host-проекта (архив должен оставаться по исходному физическому пути; после перемещения — `agent:init --force`). Запуск установленного навыка одинаков для всех дистрибутивов:

```bash
bash .agents/skills/become-role/scripts/become-role.sh <role|file>
```

## Первый запуск

Проверить конфигурацию цепочек:

```bash
php vendor/bin/task-orchestrator agent:orchestrate --validate-config "check"
```

Проверить, что роли из `chains.yaml` запускаются и отвечают:

```bash
php vendor/bin/task-orchestrator validate:connectivity --dry-run
php vendor/bin/task-orchestrator validate:connectivity --timeout=30
```

Запустить цепочку (уровень сложности обязателен: `--complexity C0–C5` или `--task-id TASK-*`):

```bash
php vendor/bin/task-orchestrator agent:orchestrate "Ваша задача" --complexity C2
```

## Уровень сложности сессии

Уровень сложности — обязательный параметр запуска `agent:orchestrate` и `agent:run`: без источника уровня команда завершается ошибкой до плана и запуска. Молчаливой подстановки по умолчанию нет.

Источники уровня — по приоритету:

1. `--complexity C0–C5` — явная опция; принимает только строгие значения (`c2` — ошибка `Invalid complexity "c2": expected C0-C5.`).
2. Поле `complexity` файла задачи из `--task-id TASK-*` — файл ищется ровно один в `todo/`, `todo/done/`, `todo/backlog/`, `todo/cancelled/`; значение читается из YAML front matter (блок от первой строки `---` до следующей строки `---`; строки в теле документа игнорируются), форма строго `C0–C5` (`c2` — ошибка `Invalid complexity "c2" in task "<TASK-ID>".`).
3. Источников нет — ошибка.

Тексты ошибок и коды выхода (контракт общего резолвера уровня):

**Нет источника уровня** — нет `--complexity` и нет `--task-id`, включая `--dry-run`. План и запуск не выполняются:

```text
Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.
```

**Файл задачи не найден, найден неоднозначно или не читается** — уровень не подставляется:

```text
Expected exactly one task file for task "<ID>" in todo/ (todo, done, backlog, cancelled).
```

**В файле нет поля `complexity` (или оно пустое)**:

```text
Missing complexity in task "<ID>": expected "complexity: C0-C5" or explicit --complexity.
```

**Поле невалидно (вне `C0–C5`)** — уровень не подставляется:

```text
Invalid complexity "<значение>" in task "<ID>".
```

Все четыре случая дают код выхода `5` («Неверная конфигурация или аргументы») у `agent:orchestrate` и код `1` у `agent:run`. Валидация уровня срабатывает раньше поиска цепочки: несуществующий `--chain` без уровня даёт код `5` «Complexity is required…», с уровнем — код `3`.

Исключения:

- `--validate-config` — конфигурация проверяется без уровня (ранний выход до резолва).
- `--resume` — уровень берётся из `session.json` прерванной сессии; `--task-id` игнорируется, явный `--complexity` — осознанное переопределение.

Вывод `--dry-run` содержит строку выбранного уровня, например `Complexity: C2`.

## Конфигурация (`chains.yaml`)

Конфигурация состоит из двух секций: `roles` (роли агентов) и `chains` (цепочки).

Полный пример со всеми возможностями (повторные попытки, бюджет, альтернативный путь, контрольные точки качества, динамические цепочки, разные CLI-раннеры) — в [assets/chains-example.yaml](assets/chains-example.yaml).

По умолчанию используется путь к `chains.yaml` из Symfony-конфигурации. Чтобы указать произвольный конфиг — опция `--config`:

```bash
php vendor/bin/task-orchestrator agent:orchestrate --config=path/to/chains.yaml "Задача" --complexity C2
```

## Устранение неполадок

| Проблема | Решение |
|----------|---------|
| `php: command not found` | Установить PHP >= 8.4.1, добавить в `$PATH` |
| Composer сообщает об отсутствии `ext-openssl` | Установить и включить расширение PHP OpenSSL |
| Composer сообщает об отсутствии `ext-zlib` | Установить и включить расширение PHP Zlib |
| `composer: command not found` | Установить Composer: [getcomposer.org](https://getcomposer.org) |
| `task-orchestrator: command not found` | Добавить `~/.composer/vendor/bin` в `$PATH` или использовать полный путь |
| `Could not find package` | Проверьте имя и доступность пакета на Packagist; из PHAR полностью поддерживаются `agent:init`/`become-role`, остальные возможности — вторичная поддержка из матрицы выше |
| `Chain not found` | Проверьте путь к `chains.yaml` в конфигурации |
