# Исполнение задачи D: контракт getById — какое исключение ждать при неполном входе и при отсутствии сущности

**Роль:** Архитектор Гэндальф
**Дата:** 2026-12-14
**Объект:** `prikotov/coding-standard`, ветка `task/docs-align-exception-examples`; файлы `docs/conventions/layers/domain/repository.md`, `docs/conventions/layers/infrastructure/repository.md`; зеркало `/home/dp/MyProjects/task-orchestrator/docs/conventions/`
**Задача:** TASK-docs-repository-getbyid-contract

---

## 0. Простое описание

Метод репозитория «загрузить сущность по идентификатору» принимает два необязательных параметра — числовой ID и UUID. Если разработчик не передал ни один из них, программа бросает ошибку «неполные входные данные», но документация об этом молчала: контракт обещал только ошибку «сущность не найдена». Тот, кто ловил только «не найдено», не узнал бы об ошибке входа. Теперь документация прямо описывает оба случая, а в учебном примере убран мёртвый код — бросок, до которого выполнение никогда не доходит.

## 1. Суть правок (механическое исполнение утверждённого Solution Sketch)

### `docs/conventions/layers/domain/repository.md` (+4/−2)

1. **Булет `getById` в «Рекомендуемых методах»** (строка 20): дополнен по Sketch — «…при отсутствии сущности выбрасывает `NotFoundExceptionInterface`, если не передан ни `$id`, ни `$uuid` — `ValidationExceptionInterface` (**не nullable**)». Ссылки на конвенцию «Исключения» сохранены и добавлены для обоих интерфейсов. Сигнатура `getById(?int $id = null, ?Uuid $uuid = null): Entity` не менялась: PHP не умеет выразить «хотя бы один из двух» в сигнатуре (мотивировка Q1), «оба null» запрещается контрактом и runtime-стражем, а не типами параметров.
2. **Булет маппинга ORM/SDK** (строка 31): добавлено разграничение — маппинг ошибок хранилища остаётся `NotFoundExceptionInterface`/`InfrastructureExceptionInterface`; валидация предусловия входа (не передан ни ID, ни UUID) — не маппинг ORM/SDK, бросается `ValidationExceptionInterface`.
3. **Пример `PaymentRepositoryInterface`**: добавлен use-импорт `ProjectName\Common\Exception\ValidationExceptionInterface` (алфавитно после `NotFoundExceptionInterface`) и `@throws ValidationExceptionInterface` рядом с `@throws NotFoundExceptionInterface`.

### `docs/conventions/layers/infrastructure/repository.md` (+1/−2)

4. **Правило 4** оставлено как правило маппинга Doctrine-исключений; добавлено **правило 5**: «Предусловие входа валидируется до запроса: если не передан ни `$id`, ни `$uuid`, бросается `ValidationException` (см. Исключения)» — формулировка Sketch; «Исключения» оформлено ссылкой на конвенцию `docs/conventions/core-patterns/exception.md`.
5. **Doctrine-пример `ProjectRepository::getById`**: удалён недостижимый финальный `throw new NotFoundException(sprintf('%s not found', ...))` (бывшая строка 109). После стража «оба null» (бросок `ValidationException`) и двух веток, каждая из которых возвращает сущность или бросает `NotFoundException`, все пути выполнения покрыты — финальный бросок мёртв.

## 2. Размер изменения

`git diff --numstat` (задача D):

| Файл | + | − |
|---|---|---|
| `docs/conventions/layers/domain/repository.md` | 4 | 2 |
| `docs/conventions/layers/infrastructure/repository.md` | 1 | 2 |

Итого: 5 добавленных, 4 удалённых строки. Тексты правил, не перечисленные в Sketch, остальные примеры и чек-листы не тронуты.

## 3. Проверки

| Проверка | Результат |
|---|---|
| `composer check` (PHPUnit 345 тестов / 1050 утверждений, sniff-tests, validate-docs 76 файлов, validate-md-links 149 файлов, validate-language ≤1.9%, validate-todo 5/0, phpstan OK, phpcs src/ OK) | зелёный, exit=0 |
| `make md-links` (task-orchestrator, 536 файлов) | все внутренние ссылки валидны |
| Зеркало `diff -rq docs/conventions /home/dp/MyProjects/task-orchestrator/docs/conventions` | побайтно идентично |
| `php -l docs/conventions/layers/infrastructure/examples/InMemoryServiceStatusRepository.php` | No syntax errors detected |
| `grep -c ValidationExceptionInterface docs/conventions/layers/domain/repository.md` | 4 (булет контракта, булет маппинга, use-импорт, `@throws`) |

## 4. Границы, допущения и риски

- **Расхождение пути в пункте 3 партии.** В постановке владельца удаление недостижимого броска адресовано файлу `examples/InMemoryServiceStatusRepository.php`, однако утверждённый Sketch (план задачи, пункт 5; решение архитектора Q6.5 отчёта 2026-12-13_18-38) целится в `infrastructure/repository.md:109` — Doctrine-пример. В файле примера финальный бросок — достижимый `ValidationException` для случая «оба null» (стража сверху там нет), его удаление сломало бы пример. Описание в скобках («после стража "оба null" и двух возвращающих веток все пути покрыты») дословно описывает Doctrine-сниппет. Исполнено по Sketch: мёртвый бросок удалён в Doctrine-примере; файл примера в задаче D не менялся (его правки — задача E, синхронизация со сниппетом).
- Категории исключений в согласованных примерах не менялись (Won't Have задачи соблюдён); именованные исключения не добавлялись.
- Зеркальная копия в task-orchestrator синхронизирована копированием изменённых файлов; каталог зеркала игнорируется git (`docs/.gitignore`), рабочее дерево task-orchestrator не пачкается.
- Коммиты не выполнялись (условие владельца). В `git status` пакета — изменённые файлы партий D и E и предсуществующий неотслеживаемый `tmp/` (в коммит попадать не должен).
- Остаточный риск до слияния: вызывающий код, ловящий только `NotFoundExceptionInterface`, не поймает ошибку предусловия — приемлемо, категория клиентской ошибки (4xx) по умолчанию распространяется до Presentation (мотивировка Q6).

## 5. Источники

- Отчёт архитектора `docs/agents/reports/system-architect/2026-12-13_18-38_task-docs-align-exception-examples-decisions.md` (task-orchestrator), Q1, Q6 (F5).
- Задача `todo/TASK-docs-repository-getbyid-contract.todo.md` (пакет coding-standard), Solution Sketch и план реализации.
- Конвенции: `docs/conventions/layers/domain/repository.md`, `docs/conventions/layers/infrastructure/repository.md`, `docs/conventions/core-patterns/exception.md` (пакет).
