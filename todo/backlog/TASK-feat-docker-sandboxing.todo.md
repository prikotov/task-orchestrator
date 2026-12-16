---
type: feat
created: 2026-05-02
value: V3
complexity: C5
priority: P3
depends_on:
epic:
author: Тимлид Алекс (pi)
assignee:
branch:
pr:
status: backlog
---

# TASK-feat-docker-sandboxing: Изоляция выполнения агентов в Docker-контейнерах

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
AI-агент выполняет shell-команды с полными правами пользователя: текстовая Security Policy отменена и не защищает от реальных команд — агент может выйти за пределы рабочей директории и тронуть критичные системные ресурсы.

### Варианты или путь решения (Solution Sketch)
Выполнять shell-команды внутри Docker-контейнера с минимальными правами и ограниченными ресурсами: контейнер = sandbox для одного запуска цепочки, интеграция через `ShellHookExecutor` или отдельный `SandboxedProcessRunner`.

### Ожидаемый результат (Expected Result)
Агент не может выйти за пределы рабочей директории, ресурсы ограничены (memory, CPU caps), CI/CD pipeline работает в sandbox; документация по настройке и использованию обновлена.

## 1. Concept and Goal (Концепция и Цель)
### Story (Job Story)
Когда AI-агент выполняет shell-команды через оркестратор, я хочу быть уверен что он не может выйти за пределы рабочей директории и не имеет доступа к критичным системным ресурсам.

### Goal (Цель по SMART)
Ограничить выполнение shell-команд внутри Docker-контейнера с минимальными правами. Контейнер = sandbox для одного запуска цепочки.

## 2. Context and Scope (Контекст и Границы)
* **Текущее состояние:** Агент работает с полными правами пользователя. Security Policy отменён — текстовые правила не защищают от реальных shell-команд.
* **Границы (Out of Scope):**
  - Kubernetes orchestration
  - Multi-container setup
  - GUI/X11 sandboxing

## 3. Requirements (Требования, MoSCoW)
### 🔴 Must Have (Обязательно)
- [ ] Docker-образ с минимальным набором инструментов (PHP, Composer, git)
- [ ] Монтирование рабочей директории read-write, остальное read-only
- [ ] Ограничение ресурсов (memory, CPU, network)
- [ ] Интеграция с оркестратором через `ShellHookExecutor` или отдельный `SandboxedProcessRunner`

### 🟡 Should Have (Желательно)
- [ ] Кеширование Docker-образа между запусками
- [ ] Конфигурация sandbox через YAML (какие ресурсы доступны)

### ⚫ Won't Have (Не будем делать)
- Kubernetes orchestration.
- Multi-container setup.
- GUI/X11 sandboxing.

## 4. Implementation Plan (План реализации)
TBD — задача в бэклоге, план будет при приоритизации.

## 5. Definition of Done (Критерии приёмки)
- [ ] Агент не может выйти за пределы рабочей директории
- [ ] Ресурсы ограничены (memory, CPU caps)
- [ ] CI/CD pipeline работает в sandbox
- [ ] Документация по настройке и использованию

## 6. Verification (Самопроверка)
```bash
vendor/bin/phpunit tests/Unit/ tests/Integration/
```

## 7. Risks and Dependencies (Риски и зависимости)
- Docker overhead: +5-15с на создание контейнера
- Сложность отладки внутри контейнера
- Network access: нужен для Composer, но опасен для произвольных команд

## 8. Sources (Источники)
- Research: Codex (Docker sandbox), Claude Code (permissions)

## Change History (История изменений)
| Дата | Автор (роль) | Изменение |
| :--- | :--- | :--- |
| 2026-05-02 | Тимлид Алекс (pi) | Создание задачи (бэклог) |
| 2026-12-16 | Аналитик Шерлок (pi) | Файл приведён к формату todo-md: добавлены секции Human Brief (Problem/Solution Sketch/Expected Result), Won't Have и Verification; priority P4→P3; author заполнен; содержание сохранено. |
