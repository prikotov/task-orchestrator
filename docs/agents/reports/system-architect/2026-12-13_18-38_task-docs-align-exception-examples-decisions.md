# Архитектурные решения по согласованию примеров исключений (TASK-docs-align-exception-examples)

**Роль:** Архитектор Гэндальф
**Дата:** 2026-12-13
**Объект:** `prikotov/coding-standard`, ветка `task/docs-align-exception-examples` (рабочее дерево, `git diff` +12/−9); файлы `docs/conventions/core-patterns/enum.md`, `docs/conventions/layers/domain/calculator.md`, `docs/conventions/layers/infrastructure/repository.md`, `docs/conventions/layers/presentation/twig-component.md`, связанный `docs/conventions/layers/infrastructure/examples/InMemoryServiceStatusRepository.php`, контракты `docs/conventions/layers/domain/repository.md`, правило `docs/conventions/core-patterns/exception.md`; зеркала `/home/dp/MyProjects/task-orchestrator/docs/conventions/`
**Задача:** TASK-docs-align-exception-examples

---

## 1. Мандат и метод

Регламент владельца: решения по содержанию конвенций (категории, disposition находок, финальный результат) принимает архитектор; исполнитель и ревьювер решений не принимают. Настоящий документ — решения по вопросам Q1–Q8. **Файлы конвенций архитектором не редактировались**; правки выполняет исполнитель механически по предписаниям ниже, затем верификационное ревью (Ревьювер Бэка Пуаро).

Метод: чтение диффа и полных текстов затронутых конвенций, `exception.md`, `value-object.md`, прецедентов (`entity.md`, `console-command.md`, задача TASK-convention-vo-validation-and-exceptions), отчёта ревьювера Пуаро от 2026-12-13 18:12; целевые проверки фактов:

- `diff -rq coding-standard/docs/conventions task-orchestrator/docs/conventions` → расхождений нет (зеркала идентичны).
- `php -l` на извлечённом сниппете `calculator.md` (строки 62–102): `Fatal error: strict_types declaration must be the very first statement in the script` — F2 подтверждён firsthand. После переноса `declare` выше `namespace` — `No syntax errors detected`. Вариант с `if ($vectorA === [])` — также зелёный. Локальный PHP 8.5.13 (не проектный 8.4.1); правило порядка `strict_types` от версии не зависит.
- Фенсы `enum.md`: 55/69, 73/105, 109/117 парные; строка 126 — непарный открывающий фенс последней строкой файла — F4 подтверждён.
- `repository.md`: правило 4 — строка 21; бросок `ValidationException` — 84; in-memory бросок `NotFoundException` — 206; блок импортов in-memory — 168. `domain/repository.md`: bullet `getById` — 20, маппинг ORM — 31, `@throws NotFoundExceptionInterface` — 70.
- Связанный полный пример `docs/conventions/layers/infrastructure/examples/InMemoryServiceStatusRepository.php` существует и содержит тот же дефект F1 (строка 73, `NotFoundException` при «no ID or UUID provided»), написан в стиле `App\` вместо `ProjectName\`.
- Прецедент категорий: `value-object.md:21` — «В `{ProjectName}\Common\Exception` это `DomainException` … новое исключение создавайте, только когда готовые не подходят»; `entity.md:122,133` — внутренние инварианты бросают `DomainException`; `console-command.md:67-68` — плоские импорты `Common\Exception\*Interface`.

Внешние источники не использовались.

Рефлексия: сложность запроса 6/10 (семантика категорий + процессные границы объёма), уровень контекста 8/10 (дифф, постановка, ревью, правила доступны и проверены), риск ошибки 4/10 (решения по документации, обратимы, факты верифицированы). Запрос не проблемный.

## 2. Решения по вопросам

### Q1. Выбор категорий в четырёх примерах — УТВЕРДИТЬ все четыре

| Файл:строка | Тип | Решение | Мотивировка |
| :--- | :--- | :--- | :--- |
| `enum.md:95` | `DomainException` | утвердить | `default` в `match` по типизированному enum — неожиданный бизнес-кейс (новый case без маппинга), а не клиентский ввод: значение уже типизировано enum'ом. Определение `DomainException` в `exception.md` («неожиданный бизнес-кейс») и прецедент `entity.md:122,133`. Бросок общего исключения из Presentation законен («наружу выбрасываются только исключения слоя или общие»). `\ValueError`/`\UnhandledMatchError` — базовые SPL, запрещены. |
| `twig-component.md:88` | `DomainException` | утвердить | Тот же случай, тот же вывод. |
| `calculator.md:85,88` | `DomainException` + `@throws DomainExceptionInterface` | утвердить | Калькулятор — доменный сервис с типизированным входом (`list<float>`); нарушение предусловия (размерность, пустота) — внутренний инвариант, не данные клиента. `ValidationException` перекладывал бы ответственность на клиента, который этот класс не разбирает. `@throws` с интерфейсом — эталонное исполнение правила «выбрасываем реализацию, ловим интерфейс». |
| `repository.md:84` | `ValidationException` | утвердить | «Не передан ни ID, ни UUID» — отсутствующий обязательный параметр, клиент передал неполные данные **до поиска сущности**. Прямое совпадение с определением `ValidationException` в `exception.md` («не указан получатель при отправке письма»). `NotFoundException` семантически неверен: данные не запрашивались. Рекомендованная сигнатура `getById(?int $id = null, ?Uuid $uuid = null)` делает состояние «оба null» выразимым, а PHP не умеет выразить «хотя бы один из двух» в сигнатуре — runtime-страж необходим. Прецедент VO-задачи: ввод клиента → `ValidationException`. |

Альтернатива для `repository.md:84` («оба null — инвариант программиста → `DomainException`») отвергнута: конвенция трактует это как валидацию входа, категория клиентской ошибки (4xx) корректно propagates (распространяется) до Presentation без перехвата в Application.

### Q2 (F1). `repository.md:206` — ИСПРАВИТЬ В ЭТОЙ ВЕТКЕ, с расширением на связанный полный пример

Предписание исполнителю (механически):

1. `docs/conventions/layers/infrastructure/repository.md:206`:
   `throw new NotFoundException('Service status not found: no ID or UUID provided.');`
   → `throw new ValidationException('Either an ID or a UUID must be provided for ServiceStatus.');`
2. В блок импортов in-memory примера (`repository.md:168`) добавить `use ProjectName\Common\Exception\ValidationException;` (алфавитно после `NotFoundException`).
3. **Связанный полный пример** `docs/conventions/layers/infrastructure/examples/InMemoryServiceStatusRepository.php:73`: тот же бросок → `ValidationException` с тем же текстом сообщения; добавить `use App\Exception\ValidationException;` (сохраняя собственный стиль файла `App\`).

Мотивировка: задача существует ровно ради устранения противоречивых смежных образцов; один доменный метод `getById` не может показывать две разные категории для одного предусловия ни в одном файле, ни между сниппетом и его «полным примером». Правка механическая, новых смысловых решений не требует (категория уже решена в Q1). Расширение объёма — только примеры кода, без текста правил; требует дельта-ревью. Прочие расхождения полного примера (`App\` vs `ProjectName\`, конструктор, docblock) — отдельный backlog-пункт Q8d, в эту ветку не входят.

### Q3 (F2). `calculator.md:63-65` — ИСПРАВИТЬ В ЭТОЙ ВЕТКЕ

Предписание: в первом PHP-примере перенести `declare(strict_types=1);` выше `namespace` (порядок: `<?php` → пустая строка → `declare(strict_types=1);` → пустая строка → `namespace ...;`). Перенос двух строк, без смысловых изменений. Проверено: текущий сниппет даёт Fatal error, после переноса `php -l` зелёный.

Мотивировка: AGENTS.md пакета запрещает псевдокод — пример обязан быть реальным PHP. Сниппет уже изменён этой веткой (импорты, `@throws`, броски); отгружать некомпилируемый образец, вокруг которого усилена документация об исключениях, недопустимо. Аргумент «предсуществующее» не освобождает: файл в диффе.

### Q4 (F3). `calculator.md:87` (`$n` не определена) — ТЕХДОЛГ с принятым решением

Задача: **TASK-docs-calculator-example-fix** в `coding-standard/todo/` (type `docs`, value V2, complexity C1, priority P2; создать до merge).

Принятое решение по содержанию (исполнителю — механически):

- Заменить `if ($n === 0)` на `if ($vectorA === [])`. Пустота = строгое сравнение первого вектора с пустым массивом: после проверки равенства размерностей пустота второго следует автоматически; `=== []` — O(1), без вызова `count()`, однозначно для `list<float>`. Вариант `count($vectorA) === 0` эквивалентен, но отвергнут как более шумный.
- Сообщение `'Vectors must not be empty.'` и тип `DomainException` сохранить.
- В эту же задачу (тот же файл, одна атомарная правка примера): `calculator.md:73` `final class CosineSimilarityCalculator` → `final readonly class CosineSimilarityCalculator` — пример обязан соответствовать собственному чек-листу файла (`calculator.md:161` «Класс является `readonly`»).
- DoD: извлечённый сниппет проходит `php -l`; `grep '$n ==='` по файлу пуст; `composer check` зелёный; зеркала синхронизированы побайтно.

Мотивировка отнесения к техдолгу: правка меняет смысл примера (решение о семантике пустоты принял архитектор, но это уже не «согласование исключений»); смешивать её с диффом согласования — раздувать объём после апрува. Решение зафиксировано здесь, задача выполняется механически.

### Q5 (F4). `enum.md:126` — ИСПРАВИТЬ В ЭТОЙ ВЕТКЕ

Предписание: удалить строку 126 (непарный открывающий фенс ``` последней строкой файла). Проверено: остальные фенсы парные (55/69, 73/105, 109/117).

Мотивировка: файл уже в диффе; удаление одной строки механично и не требует решений. Отгружать заведомо битую разметку в трогаемом файле — та же логика, что F2: трогаемый файл должен выходить чистым. Техдолг ради одной строки в уже редактируемом файле — избыточная процессная нагрузка.

### Q6 (F5). Контракты не отражают `ValidationException` — ТЕХДОЛГ с принятым решением (не отступление, не в этой ветке)

Задача: **TASK-docs-repository-getbyid-contract** в `coding-standard/todo/` (type `docs`, value V2, complexity C1, priority P1; создать **до merge**).

Принятые решения по содержанию (исполнителю — механически):

1. `docs/conventions/layers/domain/repository.md:20` (bullet `getById`): дополнить — «…при отсутствии сущности выбрасывает `NotFoundExceptionInterface`, **если не передан ни `$id`, ни `$uuid` — `ValidationExceptionInterface`** (не nullable)». Ссылки на `exception.md` сохранить/добавить.
2. `docs/conventions/layers/domain/repository.md:70` (пример `PaymentRepositoryInterface`): добавить `@throws ValidationExceptionInterface` рядом с `@throws NotFoundExceptionInterface` и `use ProjectName\Common\Exception\ValidationExceptionInterface;`.
3. `docs/conventions/layers/domain/repository.md:31` (маппинг ORM/SDK): добавить разграничение — маппинг ORM/SDK остаётся `NotFoundExceptionInterface`/`InfrastructureExceptionInterface`; валидация предусловия входа (не передан ни ID, ни UUID) — `ValidationExceptionInterface`.
4. `docs/conventions/layers/infrastructure/repository.md:21` (правило 4): оставить как правило маппинга Doctrine-исключений; добавить правило 5: «Предусловие входа валидируется до запроса: если не передан ни `$id`, ни `$uuid`, бросается `ValidationException` (см. Исключения)».
5. `docs/conventions/layers/infrastructure/repository.md:109`: удалить недостижимый финальный `throw new NotFoundException(...)` — после стража «оба null» и двух возвращающих веток все пути покрыты; мёртвый код в примере не нужен.
6. DoD: контракт и правила согласованы с примерами; `composer check`, `validate-md-links` зелёные; зеркала синхронизированы.

Мотивировка disposition:

- **Не в этой ветке:** правка текста правил и шестого файла (`domain/repository.md`) выходит за объявленный объём («только примеры и use-импорты») и DoD; задача отревьюена и одобрена в этом объёме. Расширение после апрува другим классом изменений (правила, не примеры) требует отдельного цикла.
- **Не «осознанное отступление»:** контрактный пробел — дефект, подлежащий устранению, а не постоянное исключение из правил. Отступление легализовало бы расхождение навсегда.
- Зарегистрированная задача с уже принятым решением = контролируемое временное расхождение. Риск на окно до выполнения: вызывающий Application, ловящий только `NotFoundExceptionInterface`, не поймает ошибку предусловия; приемлемо, т.к. категория клиентской ошибки (4xx) по умолчанию propagates до Presentation, а примеры иллюстративны.

### Q7. Именованные исключения в этих примерах — НЕ ТРЕБУЮТСЯ, общие категории оставить

Решение: в четырёх примерах остаются общие классы категорий (`DomainException`, `ValidationException`). Именованные исключения вида `VectorDimensionMismatchException extends DomainException implements DomainExceptionInterface` — правильный выбор в реальном коде, когда вызывающий должен отличать ошибку по типу, а не по тексту сообщения; образец именованного исключения уже есть в `exception.md` (`WrongPhoneFormatException`).

Мотивировка: конвенция уже содержит правило — `value-object.md:21`: «В `{ProjectName}\Common\Exception` это `DomainException`; **новое исключение создавайте, только когда готовые не подходят**». Общие классы категорий — легитимные реализации («выбрасываем реализацию, ловим интерфейс» выполнено). Учебные примеры минимальны: их цель — выбор категории, а не каталог именованных исключений; добавление определений классов раздуло бы примеры и сместило фокус. Требование именованных исключений во всех примерах противоречило бы действующему правилу «только когда готовые не подходят». Опциональное улучшение discoverability (правила видимости) — перенести формулировку «только когда готовые не подходят» в `exception.md` — backlog-пункт Q8e.

### Q8. Прочие проблемы в затронутых конвенциях

| # | Находка | Disposition |
| :--- | :--- | :--- |
| a | `enum.md:109-117`, пример обработки `\ValueError`: оборачивание **без `previous`** (нарушает общее правило `exception.md` «всегда передавать previous»), неинформативное сообщение `'Unknown value.'`, блок без `<?php`/`declare(strict_types=1);` (нарушает формат AGENTS.md пакета). Сам перехват `\ValueError` законен: `enum.md` прямо предписывает оборачивать его, в запретном списке `exception.md` его нет. | **Техдолг до merge**: TASK-docs-enum-valueerror-example (`docs`, V1, C1, P2). Решение принято: `catch (\ValueError $e)`; бросок `ValidationException` с информативным сообщением, включающим невалидное значение (`sprintf('Unknown project status value: %s.', $input)`), и `previous: $e`; блок оформить с `<?php`, `declare(strict_types=1);` и use-импортами. |
| b | `calculator.md:73` — класс не `readonly` при требовании чек-листа `:161`. | В задаче TASK-docs-calculator-example-fix (Q4). |
| c | Два варианта одного `StatusBadge`: `enum.md` — `new => Badge::PRIMARY` через локальную `$type`; `twig-component.md` — `new => Badge::WARNING` с прямым присваиванием. Разные цвета одного статуса в смежных конвенциях. | **Backlog**: канонический вариант — `twig-component.md` (профильная конвенция); выровнять пример `enum.md` под него. |
| d | Полный пример `examples/InMemoryServiceStatusRepository.php` написан в стиле `App\` вместо `ProjectName\`, расходится со сниппетом (конструктор, docblock, импорты). Бросок предусловия выравнивается в этой ветке (Q2). | **Backlog**: привести полный пример к стилю конвенций и синхронизировать со сниппетом. |
| e | `exception.md` «Расположение»: шаблон `{ProjectName}\Common\Exception\{Category}\{ExceptionName}Exception` не описывает плоские общие классы/интерфейсы категорий (`Common\Exception\DomainException` и т.п.), которые фактически используют все примеры, `value-object.md:21` и `console-command.md`. Плоские FQCN в новых импортах этой ветки — корректны (прецедент подтверждён). | **Backlog**: уточнить в `exception.md`, что общие классы и интерфейсы категорий лежат непосредственно в `Common\Exception`, шаблон `{Category}\…` — для именованных исключений; туда же перенести формулировку «новое исключение — только когда готовые не подходят» (Q7). |

Backlog-пункты c+d+e оформить одной задачей **TASK-docs-conventions-minor-alignment** (`docs`, V1, C1, P3, `todo/backlog/`) с тремя перечисленными пунктами; при исполнении допустима декомпозиция. Создать до merge вместе с остальными задачами техдолга.

Процессное: в рабочем дереве `coding-standard` есть неотслеживаемый `tmp/` — в коммит попасть не должен; добавление в `.gitignore` — отдельное изменение, не в этой ветке.

## 3. Итоговый объём ветки после решений

**Правки исполнителя в этой ветке (только примеры, без текста правил):**

1. Q1 — уже выполнено, утверждено без изменений.
2. Q2/F1 — `repository.md:206` + импорт; `examples/InMemoryServiceStatusRepository.php:73` + импорт.
3. Q3/F2 — перенос `declare` выше `namespace` в первом примере `calculator.md`.
4. Q5/F4 — удаление строки `enum.md:126`.

**Задачи техдолга в `coding-standard/todo/` (создать до merge, решения по содержанию приняты выше):**

| Задача | Объём | Приоритет |
| :--- | :--- | :--- |
| TASK-docs-repository-getbyid-contract | Q6/F5: контракты и правила `getById`, удаление мёртвого броска | P1 |
| TASK-docs-calculator-example-fix | Q4/F3: `$vectorA === []`; `readonly` | P2 |
| TASK-docs-enum-valueerror-example | Q8a: `previous`, сообщение, формат блока | P2 |
| TASK-docs-conventions-minor-alignment | Q8 c+d+e | P3 (backlog) |

**Обязательные шаги после правок:** `composer check`, `make md-links` (`validate-md-links`), `php vendor/bin/todo-md validate --strict`; повторная побайтная синхронизация зеркал (`diff -rq` по `docs/conventions/`); верификационное ревью дельты (Пуаро); перекрёстные ссылки на задачи техдолга — в комментарии исходной задачи. Далее штатный процесс: `status: done` до запроса апрува, заполнение `PR`; merge — только по явному подтверждению владельца.

## 4. Допущения и риски

- Общие классы исключений (`ProjectName\Common\Exception\*`) в примерах — иллюстративные FQCN; проект-потребитель task-orchestrator собственные категории `Common\Exception` пока не реализует (модульные исключения наследуют SPL). Расхождение кода с конвенциями — отдельный объём, явно вне этой задачи (раздел 2 постановки, Won't Have).
- `php -l` выполнялся на локальном PHP 8.5.13, не на проектном 8.4.1; вывод о порядке `strict_types` от версии не зависит.
- Категория `ValidationException` для `repository.md:84` опирается на трактовку «оба null» как неполного ввода вызывающего (рекомендованная сигнатура это допускает). Если владелец впоследствии решит считать это инвариантом программиста, категория сменится на `DomainException` — на сегодня решение архитектора: `ValidationException`.
- Расширение объёма ветки (полный пример, фенс, порядок `declare`) — только примеры кода; требует дельта-ревью, текст правил не затрагивает.
- Архитектор файлы конвенций не редактировал; сохранён только настоящий отчёт (обязательный выход роли по скиллу agent-report).

## 5. Источники

- `coding-standard/docs/conventions/core-patterns/exception.md`, `value-object.md`, `enum.md`
- `coding-standard/docs/conventions/layers/domain/calculator.md`, `domain/repository.md`, `domain/entity.md`, `infrastructure/repository.md`, `infrastructure/examples/InMemoryServiceStatusRepository.php`, `presentation/twig-component.md`, `presentation/console-command.md`
- `coding-standard/AGENTS.md`, `coding-standard/todo/AGENTS.md`, справочники `docs/todo-md/reference/`
- `task-orchestrator/todo/TASK-docs-align-exception-examples.todo.md`
- `task-orchestrator/docs/agents/reports/code-reviewer-backend/2026-12-13_18-12_task-docs-align-exception-examples-review.md`
