---
type: docs
created: 2026-12-10 16:14:38 (1796919278)
due: 
started: 2026-12-11 03:36:14 (1796960174)
completed: 2026-12-12 11:03:32 (1797073412)
cancelled: 
value: V2
complexity: C1
priority: P1
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Архитектор Гэндальф (pi@k3.1-pro~high)
assignee: Архитектор Гэндальф (pi@k3.1-pro~high)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/publish-exception-cli-conventions
pr: https://github.com/prikotov/coding-standard/pull/148
status: done
---

# TASK-docs-publish-exception-cli-conventions: Перенести правила исключений границы CLI в coding-standard

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Согласованные правила исключений границы CLI сейчас существуют только в локальной копии `docs/conventions/`, исключённой из Git. Следующая синхронизация с пакетом может их затереть, а разработчики других проектов не получат исправление.

### Варианты или путь решения (Solution Sketch)
- Перенести итоговые правки `exception.md` и `console-command.md` в исходный репозиторий `prikotov/coding-standard`, опубликовать их по регламенту пакета и затем синхронизировать локальную копию task-orchestrator.

### Ожидаемый результат (Expected Result)
- Правила версионируются в исходном пакете и воспроизводятся после установки зависимостей без ручного восстановления локальных правок.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> Как архитектор, я хочу хранить согласованные конвенции в исходном пакете, чтобы обновление зависимостей не возвращало противоречие об исключениях CLI.

### Цель по SMART (Goal)
- Перенести без смысловых изменений итоговые версии `docs/conventions/core-patterns/exception.md` и `docs/conventions/layers/presentation/console-command.md` в `prikotov/coding-standard`, пройти проверки пакета и подтвердить совпадение синхронизированной копии в task-orchestrator.

## 2. Контекст и Границы (Context and Scope)
- **Где делаем:** исходный репозиторий `prikotov/coding-standard`; затем локальная синхронизация `docs/conventions/` в task-orchestrator.
- **Текущее состояние:** каталог `docs/conventions/` исключён через `docs/.gitignore`; рабочие правки не версионируются этим репозиторием.
- **Критичные конвенции:** [Исключения](../../docs/conventions/core-patterns/exception.md), [Console Command](../../docs/conventions/layers/presentation/console-command.md).
- **Границы (Out of Scope):** новые архитектурные решения, правки кода приложения и смежных примеров из TASK-docs-align-exception-examples.

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [x] В исходный пакет перенесены именно утверждённые формулировки TASK-docs-exception-conventions-cli-boundary.
- [x] Проверки документации и ссылок исходного пакета успешны.
- [x] После синхронизации две локальные конвенции совпадают с опубликованной версией пакета.
### ⚫ Won't Have (Не будем делать)
- Не использовать `git add -f` для публикации копии `docs/conventions/` в task-orchestrator.
- Не менять правила по содержанию в ходе механического переноса.

## 4. План реализации (Implementation Plan)
1. [x] Скопировать итоговые файлы в рабочую ветку исходного пакета и сверить дельту.
2. [x] Выполнить проверки пакета и опубликовать изменения по его регламенту.
3. [x] Синхронизировать зависимость в task-orchestrator и подтвердить отсутствие расхождений.

## 5. Критерии приёмки (Definition of Done)
- [x] Изменения доступны в версионируемом источнике `prikotov/coding-standard`.
- [x] Локальная копия воспроизводится из пакета; проверки ссылок зелёные.

## 6. Самопроверка (Verification)
```bash
diff -u <путь-к-пакету>/docs/conventions/core-patterns/exception.md docs/conventions/core-patterns/exception.md
diff -u <путь-к-пакету>/docs/conventions/layers/presentation/console-command.md docs/conventions/layers/presentation/console-command.md
make md-links
php vendor/bin/todo-md validate TASK-docs-publish-exception-cli-conventions --strict
```

## 7. Риски и зависимости (Risks and Dependencies)
- До завершения задачи синхронизация пакета может затереть локальные правки; исходные утверждённые тексты сохранены в рабочем дереве TASK-docs-exception-conventions-cli-boundary.
- Публикация и обновление зависимости выполняются по регламентам соответствующих репозиториев и требуют необходимых подтверждений владельца.

## 8. Источники (Sources)
- TASK-docs-exception-conventions-cli-boundary — утверждённое правило и итоговые тексты.
- `docs/agents/reports/system-architect-loki/2026-12-10_23-09_task-docs-exception-conventions-cli-boundary-architectural-review.md` — рекомендация №4 о трекере переноса.

## 9. Комментарии (Comments)
- Задача создана как отдельный трекер публикации по рекомендации Локи №4; она не блокирует содержательную проверку локальных текстов.
- В пакете создана ветка `task/publish-exception-cli-conventions` от `master` (`c910904f`); обе конвенции побайтово совпадают с источниками, проверки пакета успешны. Коммит и PR ожидают действий владельца.
- 2026-12-12: владелец в ревью PR пакета #148 запросил сжатие формулировок; сжал Остап (раздел 23→12 строк, пункт 11→7, без потери несжимаемых условий), верифицировал Гэндальф, запушено в PR #148 (коммит `67b2324`).

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-10 16:14:38 (1796919278) | Архитектор Гэндальф (pi@k3.1-pro~high) | Создание задачи |
| 2026-12-10 16:16:53 (1796919413) | Архитектор Гэндальф (pi@k3.1-pro~high) | Заполнена постановка переноса согласованных конвенций в исходный пакет |
| 2026-12-11 03:40:48 (1796960448) | Архитектор Гэндальф (pi@k3.1-pro~high) | Перенос в ветку пакета и проверки выполнены; коммит и PR оставлены владельцу |
| 2026-12-12 11:03:32 (1797073412) | Тимлид Алекс (pi) | Опубликовано в пакете: PR #148 (смержен), сжатие формулировок в ревью, релиз v0.36.1 (PR #149, тег v0.36.1); зависимость в task-orchestrator обновлена, копия docs/conventions/ побайтово синхронна с релизом (diff -rq пуст) |
