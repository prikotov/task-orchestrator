---
type: docs
created: 2026-12-10 16:14:38 (1796919278)
due: 
started: 2026-12-13 17:22:45 (1797157365)
completed: 
cancelled: 
value: V2
complexity: C1
priority: P2
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Архитектор Гэндальф (pi@k3.1-pro~high)
assignee: Технический писатель Гермиона (pi)
consultants: [Архитектор Гэндальф (pi@k3.1-pro~high)]
reviewer: 
approver: 
informed: []
branch: task/docs-align-exception-examples
pr: 
status: in_progress
---

# TASK-docs-align-exception-examples: Согласовать смежные примеры с общим правилом исключений

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Несколько примеров в конвенциях бросают базовое `InvalidArgumentException` вне разрешённой границы CLI. Это противоречит общему правилу проектных исключений и вводит разработчиков в заблуждение при выборе образца.

### Варианты или путь решения (Solution Sketch)
- Для каждого примера выбрать проектное исключение подходящей категории и его интерфейс либо переписать пример без броска базового исключения. Сохранить отдельный запрет прямого `InvalidArgumentException` для Value Object.

### Ожидаемый результат (Expected Result)
- Примеры во всех смежных конвенциях подчиняются одному правилу, а исключение для внешнего ввода CLI не выглядит общим разрешением для Domain, Infrastructure и внутренних инвариантов.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> Как разработчик, я хочу видеть согласованные примеры исключений во всех конвенциях, чтобы не переносить ошибочный паттерн в код.

### Цель по SMART (Goal)
- Согласовать примеры в `enum.md`, `calculator.md`, `repository.md` и `twig-component.md` с `exception.md`; проверить отсутствие неоправданных бросков базового `InvalidArgumentException` в этих примерах и валидность ссылок.

## 2. Контекст и Границы (Context and Scope)
- **Где делаем:** `docs/conventions/core-patterns/enum.md`, `docs/conventions/layers/domain/calculator.md`, `docs/conventions/layers/infrastructure/repository.md`, `docs/conventions/layers/presentation/twig-component.md` в исходном пакете `prikotov/coding-standard`.
- **Текущее состояние:** перечисленные примеры бросают базовое `InvalidArgumentException`; `value-object.md` уже содержит отдельный корректный запрет такого броска для VO.
- **Критичные конвенции:** [Исключения](../docs/conventions/core-patterns/exception.md), [Value Object](../docs/conventions/core-patterns/value-object.md).
- **Границы (Out of Scope):** массовая замена существующих бросков в коде `src/`, `apps/console/` и тестах; изменение правила границы CLI.

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [ ] Каждый из четырёх примеров согласован с общим правилом «выбрасываем реализацию, ловим интерфейс».
- [ ] Запрет прямого `InvalidArgumentException` для Value Object сохранён.
- [ ] Правки перенесены в исходный пакет; проверки документации и ссылок успешны.
### ⚫ Won't Have (Не будем делать)
- Не легализовать броски базовых исключений в Domain, Infrastructure или для внутренних инвариантов Presentation.
- Не менять код приложения и тестовые перехваты в рамках документационной задачи.

## 4. План реализации (Implementation Plan)
1. [ ] Для каждого примера определить категорию ошибки и корректный проектный интерфейс.
2. [ ] Исправить примеры и проверить перекрёстные ссылки.
3. [ ] Выполнить проверки исходного пакета и синхронизировать локальную копию.

## 5. Критерии приёмки (Definition of Done)
- [ ] Поиск по четырём файлам не находит прежних неоправданных примеров базового `InvalidArgumentException`.
- [ ] Правила CLI и VO не ослаблены; внутренние ссылки валидны.

## 6. Самопроверка (Verification)
```bash
grep -n "InvalidArgumentException" docs/conventions/core-patterns/enum.md docs/conventions/layers/domain/calculator.md docs/conventions/layers/infrastructure/repository.md docs/conventions/layers/presentation/twig-component.md
make md-links
php vendor/bin/todo-md validate TASK-docs-align-exception-examples --strict
```

## 7. Риски и зависимости (Risks and Dependencies)
- Выбор категории исключения зависит от смысла каждого примера; нельзя механически заменять все броски одним типом.
- Кодовые расхождения остаются отдельным объёмом и этой задачей не закрываются.

## 8. Источники (Sources)
- TASK-docs-exception-conventions-cli-boundary — решение оставить смежные расхождения вне объёма и завести трекер.
- `docs/agents/reports/system-architect-loki/2026-12-10_23-09_task-docs-exception-conventions-cli-boundary-architectural-review.md` — рекомендация №4 о задаче техдолга.

## 9. Комментарии (Comments)
- Задача создана по рекомендации Локи №4. Пять тестовых перехватов относятся к отдельному статусу тестового кода и здесь не рассматриваются.

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-10 16:14:38 (1796919278) | Архитектор Гэндальф (pi@k3.1-pro~high) | Создание задачи |
| 2026-12-10 16:16:53 (1796919413) | Архитектор Гэндальф (pi@k3.1-pro~high) | Заполнена постановка согласования смежных примеров исключений |
