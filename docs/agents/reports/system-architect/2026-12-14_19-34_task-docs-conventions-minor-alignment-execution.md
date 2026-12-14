# Исполнение задачи E (партия из трёх пунктов): один канонический StatusBadge, полный пример репозитория в стиле конвенций, шаблон размещения исключений

**Роль:** Архитектор Гэндальф
**Дата:** 2026-12-14
**Объект:** `prikotov/coding-standard`, ветка `task/docs-align-exception-examples`; файлы `docs/conventions/core-patterns/enum.md`, `docs/conventions/core-patterns/exception.md`, `docs/conventions/core-patterns/value-object.md`, `docs/conventions/layers/infrastructure/examples/InMemoryServiceStatusRepository.php`; зеркало `/home/dp/MyProjects/task-orchestrator/docs/conventions/`
**Задача:** TASK-docs-conventions-minor-alignment

---

## 0. Простое описание

В трёх местах документация показывала разработчику противоречивые образцы. Первый: один и тот же компонент «бейдж статуса» в двух соседних конвенциях рисовал новый статус разным цветом и разным способом присваивания — теперь оба файла показывают один канонический вариант. Второй: полный учебный пример репозитория был написан в чужом стиле имён (`App\` вместо `ProjectName\`) и отличался от своего краткого образца в конвенции — теперь пример побайтно совпадает со сниппетом. Третий: правило «где живут исключения» описывало только именованные исключения и молчало про общие классы категорий, которые фактически используют все примеры, — теперь описаны оба случая, а правило «новое исключение создавайте, только когда готовые не подходят» перенесено в конвенцию исключений без дублирования.

## 1. Суть правок (механическое исполнение утверждённого Solution Sketch)

### 1.1. Канонический StatusBadge — `docs/conventions/core-patterns/enum.md` (+3/−7)

Пример выровнен под канонический вариант из `docs/conventions/layers/presentation/twig-component.md` (профильная конвенция — источник истины, не менялась):

- `ProjectStatusEnum::new => Badge::PRIMARY` → `Badge::WARNING`;
- локальная переменная `$type` с последующим `$this->type = $type` → прямое присваивание `$this->type = match (...)`;
- `sprintf(...)` в `default`-ветке свёрнут в одну строку — как в каноническом варианте.

**Тип бросаемого исключения не менялся**: непосредственный `\InvalidArgumentException` (решение владельца 2026-12-14). PHP-блок `StatusBadge` в `enum.md` теперь побайтно идентичен блоку в `twig-component.md` (проверено извлечением и сравнением).

### 1.2. Полный пример репозитория — `docs/conventions/layers/infrastructure/examples/InMemoryServiceStatusRepository.php` (+9/−37)

Файл приведён к стилю конвенций и синхронизирован со сниппетом in-memory репозитория в `docs/conventions/layers/infrastructure/repository.md` (сниппет — образец, пример приводится к нему):

- namespace `App\Module\Health\…` → `ProjectName\Common\Module\Health\…`; все use-импорты `App\…` → `ProjectName\…`;
- удалены конструктор с предзаполнением сервисов (`initializeDefaultServices()`, `addService()`) и связанные импорты (`ServiceCategoryEnum`, `ServiceStatusEnum`, `ServiceNameVo`) — в сниппете их нет; конструктор явно перечислен в Sketch как расхождение (Q8d);
- docblock приведён к сниппету: «Используется для тестов и сценариев без требования персистентности» (вместо «для хранения результатов health checks» и строки `@see`);
- тело класса (методы `getById`, `getOneByCriteria`, `getByCriteria`, `getCountByCriteria`, `exists`, `save`, `delete`, `matchesCriteria`) побайтно совпадает со сниппетом, включая финальный бросок `ValidationException` для случая «оба null» — в этой структуре он достижим и является согласованной категорией предусловия (Q1/Q2).

Файл записан извлечением PHP-блока сниппета, идентичность гарантирована конструктивно. Правки задачи D в этом файле не выполнялись: недостижимый бросок задачи D находился в Doctrine-примере `repository.md` (см. отчёт по задаче D, раздел 4).

### 1.3. Шаблон размещения исключений — `docs/conventions/core-patterns/exception.md` (+3/−1) и `docs/conventions/core-patterns/value-object.md` (+1/−1)

Раздел «Расположение» `exception.md` уточнён:

- общие классы и интерфейсы категорий (`DomainException`, `ValidationExceptionInterface` и т.п.) лежат непосредственно в `{ProjectName}\Common\Exception` — без подкаталога категории;
- шаблон `{ProjectName}\Common\Exception\{Category}\{ExceptionName}Exception` — для именованных общих исключений;
- туда же перенесена формулировка «Новое исключение создавайте, только когда готовые не подходят» (источник — `value-object.md:21`, решение Q7/Q8e); в `value-object.md` она удалена — перенос без дублирования, ссылка на конвенцию «Исключения» сохранена.

## 2. Размер изменения

`git diff --numstat` (задача E):

| Файл | + | − |
|---|---|---|
| `docs/conventions/core-patterns/enum.md` | 3 | 7 |
| `docs/conventions/core-patterns/exception.md` | 3 | 1 |
| `docs/conventions/core-patterns/value-object.md` | 1 | 1 |
| `docs/conventions/layers/infrastructure/examples/InMemoryServiceStatusRepository.php` | 9 | 37 |

Итого: 16 добавленных, 46 удалённых строк. Канонический вариант в `twig-component.md` не менялся; категории исключений и тексты сообщений в Domain/Infrastructure-примерах не менялись (Won't Have соблюдён).

## 3. Проверки

| Проверка | Результат |
|---|---|
| `composer check` (PHPUnit 345 тестов / 1050 утверждений, sniff-tests, validate-docs 76 файлов, validate-md-links 149 файлов, validate-language ≤1.9%, validate-todo 5/0, phpstan OK, phpcs src/ OK) | зелёный, exit=0 |
| `make md-links` (task-orchestrator, 536 файлов) | все внутренние ссылки валидны |
| Зеркало `diff -rq docs/conventions /home/dp/MyProjects/task-orchestrator/docs/conventions` | побайтно идентично |
| `php -l docs/conventions/layers/infrastructure/examples/InMemoryServiceStatusRepository.php` | No syntax errors detected |
| PHP-блоки `StatusBadge` в `enum.md` и `twig-component.md` (извлечение + сравнение) | побайтно идентичны |
| `grep -n "^use App\\" …/examples/InMemoryServiceStatusRepository.php` | пусто |
| `grep -rn "только когда готовые" docs/` | ровно одно вхождение — `exception.md` (перенос без дублирования) |

## 4. Границы, допущения и риски

- **Объём партии.** Владелец перечислил три пункта (= раздел Solution Sketch задачи). Пункты 4–5 Must Have задачи, добавленные 2026-12-14 (пояснение «`DomainException` — имя категории, а не Domain-слой» в `exception.md`; короткий комментарий над `default`-веткой в обоих примерах StatusBadge), в перечисление партии не входят и по условию «ничего сверх Sketch» не выполнялись. **Остаток задачи открыт**: до их выполнения DoD задачи не закрыт, перевод в `done` преждевременен. Канонический вариант `twig-component.md` при выравнивании не тронут, поэтому будущее добавления комментариев затронет оба файла симметрично.
- **Удаление конструктора** в полном примере — исполнение пункта «конструктор» расхождения Q8d: сниппет является образцом, пример приведён к нему. Иллюстрация предзаполнения health-сервисов удалена как не входящая в канонический образец; возврат этой иллюстрации потребовал бы отдельного решения (расширение сниппета), в Sketch не значится.
- Тип исключения в примере StatusBadge (`\InvalidArgumentException`) сохранён — решение владельца 2026-12-14, выравнивались только цвет и стиль присваивания.
- Зеркальная копия в task-orchestrator синхронизирована копированием изменённых файлов; каталог зеркала игнорируется git (`docs/.gitignore`), рабочее дерево task-orchestrator не пачкается.
- Коммиты не выполнялись (условие владельца). В `git status` пакета — изменённые файлы партий D и E и предсуществующий неотслеживаемый `tmp/` (в коммит попадать не должен).
- Тестовые фикстуры пакета (`tests/fixtures/src/.../InMemoryServiceStatusRepository.inc`) — отдельный файл для sniff-тестов, не связан с документационным примером; правок не потребовал (подтверждено зелёным `composer check`).

## 5. Источники

- Отчёт архитектора `docs/agents/reports/system-architect/2026-12-13_18-38_task-docs-align-exception-examples-decisions.md` (task-orchestrator), Q7, Q8c, Q8d, Q8e.
- Задача `todo/backlog/TASK-docs-conventions-minor-alignment.todo.md` (пакет coding-standard), Solution Sketch; история изменений 2026-12-14 (пункты 4–5 Must Have — остаток вне партии).
- Отчёт по задаче D этой партии: `docs/agents/reports/system-architect/2026-12-14_19-34_task-docs-repository-getbyid-contract-execution.md` (task-orchestrator).
- Конвенции: `docs/conventions/core-patterns/enum.md`, `docs/conventions/core-patterns/exception.md`, `docs/conventions/core-patterns/value-object.md`, `docs/conventions/layers/presentation/twig-component.md`, `docs/conventions/layers/infrastructure/repository.md` (пакет).
