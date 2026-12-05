---
name: task-orchestrator
description: Запуск оркестрации ИИ-агентов по цепочке: статические и динамические цепочки, контрольные точки качества, отчёты, возобновление
---

# Использование Task Orchestrator

Инструкция для ИИ-агента по запуску оркестрации цепочек через `task-orchestrator`.

## Когда использовать

- Пользователь просит запустить цепочку, оркестрировать задачу
- Нужно выполнить задачу через последовательность AI-агентов
- Требуется динамическое обсуждение (мозговой штурм, ревью кода)
- Нужно проверить конфигурацию цепочек
- Нужно проверить, что настроенные роли запускаются и отвечают

## Конфигурация

Цепочки описываются в `chains.yaml` — две секции: `roles` (роли агентов) и `chains` (цепочки). Подробный формат и описание всех полей — в [README.md](README.md). Полный пример конфига — в [assets/chains-example.yaml](assets/chains-example.yaml).

## Синтаксис

```bash
php vendor/bin/task-orchestrator agent:orchestrate [options] [--] <task>
```

`<task>` — описание задачи для агентов. Обязательный позиционный аргумент.

## Опции

| Опция | Сокращение | Описание | По умолчанию |
|-------|------------|----------|--------------|
| `--chain` | `-c` | Имя цепочки из `chains.yaml` | `implement` |
| `--working-dir` | `-d` | Рабочая директория | Текущая |
| `--timeout` | `-t` | Таймаут на шаг (секунды) | `600` |
| `--dry-run` | — | Показать план без запуска | — |
| `--config` | — | Путь к файлу `chains.yaml` (переопределяет путь по умолчанию) | — |
| `--task-id` | — | Идентификатор задачи `TASK-*`: сложность читается из обязательного поля `complexity` файла `todo/<id>.todo.md` (`todo/`, `done/`, `backlog/`, `cancelled/`; файл должен найтись ровно один); при `--resume` игнорируется | — |
| `--complexity` | — | Явная сложность задачи `C0–C5` (приоритет над `--task-id` и уровнем `session.json` при `--resume`). Выбирает команду роли из отклонений `commands_by_complexity` | — (обязателен `--complexity` или `--task-id`) |
| `--validate-config` | — | Проверить конфигурацию без запуска | — |
| `--resume` | — | Путь к директории сессии для возобновления | — |
| `--report-format` | — | Формат отчёта: `text`, `json`, `none` | `text` |
| `--report-file` | — | Путь к файлу для записи отчёта | стандартный вывод |
| `--no-audit-log` | — | Отключить аудит-логирование | — |
| `--no-context-files` | — | Не загружать AGENTS.md/CLAUDE.md | — |

**Уровень сложности обязателен.** Запуск без `--complexity` и без `--task-id` (включая `--dry-run`) — ошибка `Complexity is required: pass --complexity C0-C5 or --task-id TASK-* with a complexity field.` с кодом `5`; план и запуск не выполняются. Файл задачи без поля `complexity` (или с пустым полем) — ошибка `Missing complexity in task "<TASK-ID>": expected "complexity: C0-C5" or explicit --complexity.` (код `5`). Исключения: `--validate-config` (уровень не используется) и `--resume` (уровень — из `session.json`, `--task-id` игнорируется, явный `--complexity` — переопределение). Валидация уровня срабатывает раньше поиска цепочки (несуществующий `--chain` без уровня даёт код `5` «Complexity is required…», с уровнем — код `3`). Явная опция `--complexity` принимает только строгие `C0`–`C5` (`c2` — ошибка `Invalid complexity "c2": expected C0-C5.`), поле `complexity` файла задачи читается без учёта регистра. Вывод `--dry-run` содержит строку выбранного уровня `Complexity: C<n>`.

Дополнительно для динамических цепочек:

| Опция | Описание | По умолчанию |
|-------|----------|--------------|
| `--topic` | Тема обсуждения | = `<task>` |
| `--max-rounds` | Максимум раундов | Из конфига |
| `--max-time` | Макс. время сессии в секундах | `3600` |
| `--facilitator` | Роль фасилитатора | Из конфига |
| `--participants` | Участники через запятую | Из конфига |

## Примеры

### Проверка конфигурации

```bash
# Все цепочки
php vendor/bin/task-orchestrator agent:orchestrate --validate-config "check"

# Конкретная цепочка
php vendor/bin/task-orchestrator agent:orchestrate --validate-config --chain=implement "check"

# С кастомным конфигом
php vendor/bin/task-orchestrator agent:orchestrate --config=path/to/chains.yaml --validate-config "check"
```

`<task>` обязателен, но при `--validate-config` игнорируется — подойдёт любая строка.

Коды завершения: `0` — конфиг корректен, `5` — ошибки (подробности в выводе).

### Проверка запуска ролей из chains.yaml (`validate:connectivity`)

```bash
# Показать роли и команды без запуска процессов
php vendor/bin/task-orchestrator validate:connectivity --dry-run

# Проверить все роли из config/chains.yaml
php vendor/bin/task-orchestrator validate:connectivity

# Проверить одну роль с кастомным таймаутом
php vendor/bin/task-orchestrator validate:connectivity --role=backend_developer_tony --timeout=60
```

Команда читает верхнеуровневую секцию `roles`, разрешает слоты `@system-prompt`/`@append-system-prompt`/`@user-prompt`, запускает каждую `command` как массив аргументов; при отсутствии слота `@user-prompt` добавляет минимальный запрос пользователя `Ответь ровно ok без Markdown.` последним аргументом. Коды завершения: `0` — все роли успешно проверены, `1` — есть ошибка, превышение таймаута, пустой вывод или неверные входные данные.

### План без запуска (dry-run)

```bash
php vendor/bin/task-orchestrator agent:orchestrate --dry-run --complexity=C2 "Создать REST API"
php vendor/bin/task-orchestrator agent:orchestrate --dry-run --chain=analyze --complexity=C3 "Анализ архитектуры"
```

Вывод содержит строку выбранного уровня, например `Complexity: C2`.

### Кастомный конфиг цепочек

```bash
# Указать произвольный chains.yaml
php vendor/bin/task-orchestrator agent:orchestrate --config=/path/to/chains.yaml --complexity=C2 "Задача"

# Валидация кастомного конфига
php vendor/bin/task-orchestrator agent:orchestrate --config=/path/to/chains.yaml --validate-config "check"
```

Без `--config` используется путь по умолчанию (из Symfony-конфигурации). Несуществующий файл → код завершения `5`.

### Статическая цепочка

```bash
# Полный цикл реализации (`implement`)
php vendor/bin/task-orchestrator agent:orchestrate --complexity=C3 "Создать endpoint POST /users"

# Анализ без реализации
php vendor/bin/task-orchestrator agent:orchestrate --chain=analyze --complexity=C2 "Проанализировать архитектуру"

# Срочный фикс
php vendor/bin/task-orchestrator agent:orchestrate --chain=hotfix --complexity=C1 "Исправить NPE в UserService"

# JSON-отчёт в файл
php vendor/bin/task-orchestrator agent:orchestrate --report-format=json --report-file=report.json --complexity=C2 "Задача"

# С увеличенным таймаутом
php vendor/bin/task-orchestrator agent:orchestrate --timeout=600 --complexity=C4 "Сложная задача"
```

### Dynamic-цепочка (brainstorm)

```bash
# Со значениями по умолчанию из конфига
php vendor/bin/task-orchestrator agent:orchestrate --chain=brainstorm --complexity=C3 "Архитектура платёжного модуля"

# Переопределить участников
php vendor/bin/task-orchestrator agent:orchestrate --chain=brainstorm --participants=dev1,dev2 --complexity=C3 "Тема"
```

### Возобновление прерванной цепочки

```bash
# Уровень не требуется: он берётся из session.json прерванной сессии
php vendor/bin/task-orchestrator agent:orchestrate --resume=var/agent/chains/implement_2026-04-24_12-30 "Продолжить"
```

## Результат

CLI выводит ход выполнения: роль, runner, токены, стоимость, время.

Коды завершения:

| Код | Значение |
|------|---------|
| `0` | Успех |
| `1` | Ошибка шага/агента |
| `3` | Цепочка не найдена |
| `4` | Превышен бюджет |
| `5` | Неверная конфигурация или аргументы |
| `6` | Превышен таймаут шага/раунда |

Отчёт — в выбранном формате (`text`/`json`; `none` — отключить). JSONL-журнал аудита — в `var/agent_audit.jsonl` (если не отключён).
