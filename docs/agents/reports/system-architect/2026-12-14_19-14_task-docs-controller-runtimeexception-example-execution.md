# Исполнение задачи C: голые базовые исключения в примере контроллера + решение о категориях

**Роль:** Архитектор Гэндальф
**Дата:** 2026-12-14
**Объект:** `prikotov/coding-standard`, ветка `task/docs-align-exception-examples`; файл `docs/conventions/layers/presentation/controller.md` (строки 101 и 168); зеркало `/home/dp/MyProjects/task-orchestrator/docs/conventions/layers/presentation/controller.md`
**Задача:** TASK-docs-controller-runtimeexception-example

---

## 0. Простое описание

В примере контроллера два места бросали «голые» стандартные PHP-исключения, которые конвенция запрещает: `\LogicException` (строка 101, подстановка значения после валидации формы) и `\RuntimeException` (строка 168, проверка параметра `kernel.project_dir` при загрузке файла). Оба заменены так, чтобы пример не противоречил правилам исключений. Ниже — архитектурное решение о том, что именно бросать в каждом месте и почему.

## 1. Решение архитектора о категории (по семантике броска)

| Место | Семантика броска | Решение | Интерфейс | HTTP |
|---|---|---|---|---|
| `controller.md:101` | Нарушение **внутреннего инварианта Presentation**: форма прошла `$form->isValid()`, но `$model->getName()` оказался `null` — дефект контракта формы/модели, не вина клиента | **Голый `\InvalidArgumentException`** (разрешение Presentation-слоя) | нет (отступление для этого класса) | 500 (сигнал дефекта кода) |
| `controller.md:168` | Некорректный **параметр конфигурации** контейнера: `kernel.project_dir` не является строкой | **`ConfigurationException`** (проектная категория) | `ConfigurationExceptionInterface` | 500 |

### 1.1. Почему `:101` — голый `\InvalidArgumentException`, а не проектное исключение с интерфейсом

1. **Конвенция прямо разрешает.** `exception.md`, раздел «Непосредственный `\InvalidArgumentException` в Presentation-слое»: основания броска — «валидация внешнего ввода **и нарушение внутренних инвариантов Presentation** — например, новый case enum без маппинга в компоненте»; бросок — «только сам класс `\InvalidArgumentException` — без подкласса и без интерфейса». Случай `:101` (null-имя после валидной формы) — ровно нарушение внутреннего инварианта Presentation.
2. **Решение владельца 2026-12-14.** Отчёт `2026-12-14_13-29_presentation-invalidargument-rule-extension-formulation.md`: разрешение расширено на **весь** Presentation-слой, включая внутренние инварианты; прочие базовые исключения (`\RuntimeException`, `\LogicException`, `\Throwable`) голое бросать нельзя ни в каком слое. `\LogicException` в `:101` под запретом, `\InvalidArgumentException` — разрешён.
3. **Находка ревью прямо относит этот случай к разрешению.** Отчёт ревью `2026-12-13_18-12_…-review.md`, раздел 17, пункт 3 (строка 784): `controller.md:101` — «ровно тот сценарий „enum без маппинга“, который … разрешает только через `\InvalidArgumentException`».
4. **Прецедент в том же пакете.** Соседний пример `enum.md` (`match`/StatusBadge, ветка `default`) после решения владельца бросает голый `InvalidArgumentException` для идентичного сценария «внутренний инвариант Presentation». Единый стандарт внутри пакета.
5. **Ни одна проектная категория не подходит семантически.** `ValidationException` = ошибка клиента (4xx) — неверно: форма уже провалидирована, это дефект кода (5xx), а не вина клиента. `DomainException` = неожиданный бизнес-кейс — неверно: это инвариант формы, не бизнес-правило. `ConfigurationException`/`InfrastructureException` — не конфигурация и не внешняя среда. Канонический носитель для инварианта Presentation — голый `\InvalidArgumentException` (→ 500 через `ExceptionSubscriber`).
6. **Собственный текст задачи поддерживает это.** Раздел «Проблема» задачи C: случай `:101` — «тот же сценарий …, который правило разрешает только через `\InvalidArgumentException`».

### 1.2. Почему `:168` — `ConfigurationException` (проектное исключение с интерфейсом)

1. **Точное попадание в определение категории.** `exception.md`: `ConfigurationException` — «Неверные или отсутствующие параметры в конфигурации». `kernel.project_dir` — параметр контейнера Symfony (конфигурация); проверка `!is_string($projectDir)` выявляет некорректный параметр конфигурации. Буквальный, не натянутый случай.
2. **Это НЕ отвергнутый владельцем вариант.** Отклонение `ConfigurationException` в отчёте `2026-12-14_13-29` относилось к **CLI-примеру**, где бросок был об некорректном **аргументе команды** («в примере не конфигурация, это аргумент» — натяжка). Здесь же — реальный параметр конфигурации контейнера, не аргумент пользователя. Основание отклонения неприменимо.
3. **Категория выполнения (5xx), не ошибка клиента.** Дефект конфигурации → `ConfigurationExceptionInterface extends ServerErrorExceptionInterface` → HTTP 500. Подтверждено работающим кодом потребителя `stocks2` (`ConfigurationExceptionInterface → 500`, отчёт `2026-12-14_12-57`, факт 3) и прецедентом пакета `criteria-mapper.md`.
4. **Проектное исключение с интерфейсом — общее правило.** `ConfigurationException extends \LogicException implements ConfigurationExceptionInterface` (шаблон `config/exceptions/ConfigurationException.php`). Бросаем реализацию (`ConfigurationException`), ловим интерфейс (`ConfigurationExceptionInterface`) — правило «выбрасываем реализацию, ловим интерфейс» выполнено.
5. **Разрешение Presentation — не рекомендация заменять проектные категории.** Решение владельца: разрешение на голый `\InvalidArgumentException` — осознанное отступление, а не рекомендация заменять проектные категории базовым исключением. Там, где проектная категория подходит точно (`ConfigurationException` для параметра конфигурации), канонический выбор — она.

## 2. Суть правки

Файл: `docs/conventions/layers/presentation/controller.md`.

| Строка | Было | Стало |
|---|---|---|
| 101 | `ApplicationProviderEnum::from($model->getName()?->value ?? throw new \LogicException()),` | `ApplicationProviderEnum::from($model->getName()?->value ?? throw new \InvalidArgumentException()),` |
| 168 | `        throw new \RuntimeException('Invalid project dir parameter');` | `        throw new ConfigurationException('Invalid project dir parameter');` |

- Сообщение `'Invalid project dir parameter'` сохранено.
- Прочие примеры файла (основной `CreateController`, FormModel/FormType загрузки) и текст правил/чек-лист не тронуты.

## 3. Согласованность с exception.md (бросок / перехват / @throws)

- **Бросок реализации, перехват интерфейса.** `:168` бросает реализацию `ConfigurationException`; перехват (если бы был) — по `ConfigurationExceptionInterface`. В примере контроллера **перехвата нет**: исключения отдаются `ProjectName\Web\EventSubscriber\ExceptionSubscriber` (`controller.md`, «Как используем», п. 6; чек-лист). Это согласовано с `exception.md` («В web перехвата нет: исключение доходит до обработчика ошибок фреймворка … HTTP 500»). Добавлять catch в контроллер не требуется и запрещено правилом web-перехвата.
- **`:101` — отступление Presentation.** Голый `\InvalidArgumentException` без интерфейса; в web не перехватывается, уходит в `ExceptionSubscriber` → 500 (сигнал дефекта кода). `@throws \InvalidArgumentException` в Presentation допустим (сам класс); в примере `@throws`-блок не добавлялся (вне Sketch).
- **Запрет голых базовых исключений соблюдён.** `\RuntimeException` и `\LogicException` удалены; `grep -nE 'RuntimeException|LogicException'` по файлу пуст.

## 4. Оформление use-импортов (пояснение к пункту Sketch «обновить use-импорты примера»)

- **`:101` (`\InvalidArgumentException`)** — глобальный класс через FQCN. По `code-style.md` («✅ Допустимо: глобальный класс и исключение через FQCN») импорт не требуется; строка use-блока основного примера не меняется. FQCN согласован с нотацией `exception.md` и исходным FQCN `\LogicException`.
- **`:168` (`ConfigurationException`)** — проектный класс, по `code-style.md` используется коротким именем через use («❌ Плохо: FQCN вместо use» для проектных классов). Бросок находится в **выдержке из метода** («**Контроллер:**», блок загрузки файла), которая начинается с `if ($formModel->uploadFile …)` и **не содержит собственного use-блока** (как и остальные классы этой выдержки: `UploadedFile`, `AsciiSlugger`, `CreateByFileCommand` — короткие имена, подразумевающие импорты объявляющего контроллера). `use` внутри тела метода синтаксически невозможен, поэтому отдельная строка импорта в выдержку не добавляется. Короткое имя `ConfigurationException` согласовано со стилем выдержки; реальный контроллер импортирует `ProjectName\Common\Exception\ConfigurationException`. В основной пример `CreateController` импорт `ConfigurationException` **не добавлялся** — он там не используется (неиспользуемый импорт был бы дефектом).
- Итог: правок строк use-блока нет, поскольку затронутый бросок `:168` расположен в выдержке без use-блока, а `:101` — глобальный FQCN. Это зафиксировано явно для ревьювера/тимлида.

## 5. Размер изменения

`git diff --stat`: `docs/conventions/layers/presentation/controller.md | 4 ++--` (2 строки: классы исключений в двух бросках). Прочие примеры, текст правил и чек-лист не тронуты.

## 6. Проверки

| Проверка | Результат |
|---|---|
| `grep -nE 'RuntimeException\|LogicException' docs/conventions/layers/presentation/controller.md` | пусто |
| Новые броски: `:101` `\InvalidArgumentException`, `:168` `ConfigurationException` | подтверждено grep |
| `composer check` (PHPUnit 345/1050, sniff-tests, validate-docs 76, validate-md-links 149, validate-language ≤1.9%, validate-todo 8/0, phpstan OK, phpcs src/ OK) | зелёный |
| `make md-links` (task-orchestrator, 533 файла) | все внутренние ссылки валидны |
| Зеркало `diff -rq docs/conventions …/task-orchestrator/docs/conventions` | побайтно идентично |

## 7. Реконсиляция с формулировкой Must Have задачи (важно для тимлида/владельца)

Must Have задачи C гласит: «Голый `\RuntimeException` (`:168`) и голый `\LogicException` (`:101`) заменены на **проектные исключения с интерфейсами**; категории утверждены архитектором». Эта формулировка — **плейсхолдер тимлида до решения архитектора** (задача явно оговаривает: «выбор категории без архитектора — не исполнять», «категории утверждены архитектором»; раздел «Проблема» той же задачи относит `:101` к сценарию, разрешённому «только через `\InvalidArgumentException`»).

**Решение архитектора уточняет плейсхолдер:**
- `:168` → проектное исключение с интерфейсом (`ConfigurationException` / `ConfigurationExceptionInterface`) — буквально соответствует Must Have.
- `:101` → **голый `\InvalidArgumentException`** (разрешение Presentation-слоя, без интерфейса) — **не** проектное исключение с интерфейсом, поскольку: (а) конвенции первичны и прямо разрешают этот носитель для внутренних инвариантов Presentation; (б) решение владельца 2026-12-14 расширило разрешение на весь Presentation; (в) находка ревью (раздел 17) и прецедент StatusBadge относят этот сценарий именно к `\InvalidArgumentException`; (г) ни одна проектная категория не подходит семантически (см. 1.1).

Расхождение с буквой Must Have по `:101` — осознанное, в пользу Конвенций (высший приоритет) и решения владельца. Вынесено явно; если владелец настаивает на проектном исключении с интерфейсом и для `:101`, потребуется отдельное решение о категории (ни одна из существующих не подходит без натяжки) — на текущий момент архитектурно честный выбор — голый `\InvalidArgumentException`.

## 8. Границы, допущения, риски

- Изменены ровно два броска в одном файле; прочие примеры и текст правил не менялись (Out of Scope соблюдён).
- Допущение по оформлению: `ConfigurationException` в выдержке загрузки — короткое имя без отдельной строки use (выдержка из метода без use-блока; согласовано с `code-style.md` и стилем выдержки). Зафиксировано в разделе 4.
- Риск: формулировка Must Have по `:101` может быть прочитана буквально как «проектное исключение с интерфейсом»; реконсиляция вынесена в раздел 7, чтобы тимлид/владелец видели основание выбора. Блокировкой не является — выбор согласован с Конвенциями и решением владельца.
- Зеркало синхронизировано копированием; побайтная идентичность подтверждена `diff -rq`.
- Коммиты не выполнялись (правит рабочее дерево архитектор, коммитит тимлид). В `git status` пакета — только 3 изменённых файла примеров (A/B/C) и предсуществующий неотслеживаемый каталог `tmp/`.

## 9. Источники

- Конвенция «Исключения»: `docs/conventions/core-patterns/exception.md` (пакет) — раздел «Непосредственный `\InvalidArgumentException` в Presentation-слое», категории, интерфейсы, «Общие правила» (бросок реализации / перехват интерфейса).
- Конвенция «Контроллер»: `docs/conventions/layers/presentation/controller.md` (пакет).
- Стиль кода: `docs/conventions/principles/code-style.md` (пакет) — FQCN для глобальных классов, use для проектных.
- Отчёт архитектора `docs/agents/reports/system-architect/2026-12-14_13-29_presentation-invalidargument-rule-extension-formulation.md` (task-orchestrator) — решение владельца 2026-12-14 о расширении разрешения на весь Presentation.
- Отчёт ревью `docs/agents/reports/code-reviewer-backend/2026-12-13_18-12_task-docs-align-exception-examples-review.md` (task-orchestrator), раздел 17, пункт 3 (строка 784) — отнесение `:101` к `\InvalidArgumentException`.
- Отчёт архитектора `docs/agents/reports/system-architect/2026-12-14_12-57_statusbadge-domainexception-alternatives.md` (task-orchestrator) — прецедент `criteria-mapper.md`, web-маппер `stocks2` (`ConfigurationExceptionInterface → 500`).
- Шаблоны исключений: `config/exceptions/ConfigurationException.php`, `config/exceptions/ConfigurationExceptionInterface.php` (пакет).
