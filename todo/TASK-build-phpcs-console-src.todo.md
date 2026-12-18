---
type: build
created: 2026-12-18 15:05:49 UTC (1797606349)
due: 
started: 2026-12-18 15:06:06 UTC (1797606366)
completed: 
cancelled: 
value: V1
complexity: C1
priority: P3
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Тимлид Алекс (pi@glm-5.3-flash~max)
assignee: Бэкендер Тони (pi@glm-5.3-flash~high)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/build-phpcs-console-src
pr: 
status: in_progress
---

# TASK-build-phpcs-console-src: Расширить make phpcs на apps/console/src

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
`make phpcs` (`Makefile:63`) проверяет `src/`, `tests/` и `apps/console/tests/`, но **не проверяет `apps/console/src/`** — production-код CLI-слоя (Presentation) остаётся без контроля стиля в `make check` и CI. При этом в `apps/console/src/Module/AgentRole/Command/RoleSkillsCommand.php` уже есть 3 нарушения PHPCS (сортировка `use` в строке 17; `\is_string()` вместо `is_string()` в строке 136 ×2), которые видны только при ручном запуске.

### Варианты или путь решения (Solution Sketch)
Добавить `apps/console/src/` в область проверки `make phpcs` (`Makefile`) и исправить существующие нарушения в `apps/console/src/` (автофиксом `phpcbf` или вручную).

### Ожидаемый результат (Expected Result)
`make phpcs` проверяет `apps/console/src/`; в `apps/console/src/` нет нарушений PHPCS; `make check` зелёный.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> Как разработчик, я хочу, чтобы `make phpcs` проверял `apps/console/src/`, чтобы стилевые нарушения в коде CLI-приложения ловились автоматически в `make check` и CI, а не только вручную.

### Цель по SMART (Goal)
Расширить цель `phpcs` в `Makefile` на каталог `apps/console/src/` и устранить все существующие нарушения PHPCS в этом каталоге к 2026-12-18, оставив `make check` зелёным.

## 2. Контекст и Границы (Context and Scope)

* **Где делаем:** `Makefile` (цель `phpcs`), `apps/console/src/`.
* **Текущее состояние:** `Makefile:63` — `vendor/bin/phpcs --standard=phpcs.xml.dist --no-colors -n src/ tests/ apps/console/tests/`. Ручной прогон по `apps/console/src/` даёт 3 ошибки в `apps/console/src/Module/AgentRole/Command/RoleSkillsCommand.php` (строки 17, 136), автоисправимы через `phpcbf`.
* **Границы (Out of Scope):**
  - изменение `phpcs.xml.dist` (правила и исключения) — только добавление каталога в Makefile;
  - стилевой рефакторинг кода вне исправлений, требуемых PHPCS;
  - изменение поведения CLI.

## 3. Требования, MoSCoW (Requirements)

### 🔴 Обязательно (Must Have)
- [ ] **R1.** Цель `phpcs` в `Makefile` включает каталог `apps/console/src/` (наряду с `src/ tests/ apps/console/tests/`).
- [ ] **R2.** В `apps/console/src/` нет нарушений PHPCS (`vendor/bin/phpcs --standard=phpcs.xml.dist apps/console/src/` — 0 ошибок).
- [ ] **R3.** `make check` зелёный.

### 🟡 Желательно (Should Have)
- [ ] **S1.** Проверить, что расширение области не требует правок `phpcs.xml.dist` и не порождает ложных срабатываний.

### ⚫ Won't Have (Не будем делать)
- Изменение набора правил PHPCS или добавление исключений.
- Правка стиля в файлах вне `apps/console/src/`.

## 4. План реализации (Implementation Plan)

*Заполняется исполнителем перед стартом. Ориентир:*

1. [ ] Добавить `apps/console/src/` в цель `phpcs` (`Makefile`).
2. [ ] Прогнать `phpcs` по `apps/console/src/`, исправить найденные нарушения (`phpcbf` / вручную).
3. [ ] `make check` — зелёный.

## 5. Критерии приёмки (Definition of Done)

- [ ] `Makefile`: цель `phpcs` содержит `apps/console/src/`.
- [ ] `vendor/bin/phpcs --standard=phpcs.xml.dist apps/console/src/` — 0 ошибок.
- [ ] `make check` — зелёный.

## 6. Самопроверка (Verification)

```bash
grep -n "phpcs --standard" Makefile
vendor/bin/phpcs --standard=phpcs.xml.dist --no-colors -n apps/console/src/
make check
```

## 7. Риски и зависимости (Risks and Dependencies)
- **Риск:** в `apps/console/src/` могут найтись нарушения помимо `RoleSkillsCommand` — исправляются в этой же задаче (правки стиля без изменения поведения).
- **Зависимостей нет.**

## 8. Источники (Sources)
- Отчёт ревью PR #595 (`docs/agents/reports/code-reviewer-backend/2026-12-18_21-22_vo-exceptions-domain-contract-review.md`), наблюдение OBS-2.
- `Makefile` (цель `phpcs`).

## 9. Комментарии (Comments)

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-18 15:05:49 UTC (1797606349) | Тимлид Алекс (pi@glm-5.3-flash~max) | Создание задачи |
