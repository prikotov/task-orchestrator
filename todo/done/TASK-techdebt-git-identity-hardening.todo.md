---
type: chore
created: 2026-06-20
value: V1
complexity: C2
priority: P3
depends_on:
epic:
author: Тимлид Алекс (pi)
assignee: Бэкендер Левша (pi@glm-5.3-flash~max)
branch: task/git-identity-hardening
pr: https://github.com/prikotov/task-orchestrator/pull/590
status: done
started: 2026-12-18 07:42:54 UTC (1797579774)
completed: 2026-12-18 08:42:22 UTC (1797583342)
---

# TASK-techdebt-git-identity-hardening: Усиление безопасности и стиля модуля GitIdentity

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
Модуль GitIdentity работает, но в защите «вглубь» и стиле остались слабые места: при записи токена в кеш-файл есть короткое окно, когда файл доступен для чтения чужим; символическая ссылка (symlink) может обмануть проверку прав ключа; в коде используются базовые PHP-исключения вместо своих; фабричный метод Value Object назван не по конвенции.

### Варианты или путь решения (Solution Sketch)
Каждое замечание закрыть точечно: создавать кеш-файл сразу с закрытыми правами (0600 до записи данных); отсечь symlink в проверке PEM; заменить базовые исключения на типизированные; переименовать фабрику Value Object по конвенции. Это не баги — работа не сломана, задача про запас прочности и единообразие.

### Ожидаемый результат (Expected Result)
Окно утечки устранено, symlink не обходит проверку прав, нет базовых исключений в CLI, фабрика Value Object по конвенции. `phpunit`/`psalm`/`deptrac` зелёные, без регрессий.

## 1. Concept and Goal (Концепция и Цель)

### Story (Job Story)

Когда модуль GitIdentity уже работает и прошёл code review, я хочу закрыть оставшиеся
«слабые места в броне» (defense-in-depth), чтобы каждый слой безопасности держал сам по себе,
а стиль кода полностью соответствовал конвенциям проекта.

### Goal (Цель по SMART)

Закрыть low-severity замечания code review Пуаро (PR #275): устранить окно утечки секрета
при записи кеша, отсечь symlink-обход проверки прав, убрать базовые PHP-исключения, привести
имя фабричного метода Value Object к конвенции. Результат — чистый `make deptrac`/`psalm`/`phpunit`,
без регрессий, безопасность модуля усилена «вглубь».

> ⚠️ **Это не баги.** Модуль работает корректно. Задача — про «эшелонированную защиту» (defense-in-depth)
> и чистоту стиля: каждое замечание в одиночку маловероятно приведёт к проблеме, но в сумме они снижают
> запас прочности. Приоритет низкий (P3) — можно делать спокойно, без спешки.

## 2. Context and Scope (Контекст и Границы)

* **Где делаем:** `src/Module/GitIdentity/` (модуль из PR #275), конкретно:
  - `Infrastructure/Service/FilesystemTokenCacheService.php`
  - `Infrastructure/Service/LoadGitIdentityConfigService.php`
  - `Application/UseCase/Command/ObtainToken/ObtainTokenCommandHandler.php`
  - `apps/console/src/Module/GitIdentity/Command/AgentTokenCommand.php`
  - `Domain/ValueObject/RepoSlugVo.php`
* **Текущее поведение:** модуль работает, все проверки (phpunit/psalm/deptrac) зелёные, но есть
  несколько мест, где защита «вглубь» или стиль можно усилить (см. раздел 3).
* **Зависимость:** задача выполнена после merge PR #275 (`TASK-chore-bot-account-for-agent`),
  т.к. правит код, введённый в нём.
* **Границы (Out of Scope):**
  - Не меняем архитектуру модуля (Domain/Application/Infrastructure) — она устояла на review.
  - Не трогаем рабочую логику получения токена (она корректна).
  - Не расширяем функциональность (новые features — отдельными задачами).

## 3. Requirements (Требования, MoSCoW)

### 🔴 Must Have (Обязательно)

- [ ] **L1 — убрать окно утечки при atomic-write кеша.**
      `FilesystemTokenCacheService::atomicWrite()` создаёт временный файл через `fopen($tmp, 'wb')`
      (права по umask, обычно 0644), пишет туда токен, и только потом делает `chmod($tmp, 0600)`.
      В короткий момент между «создал» и «закрыл права» файл доступен для чтения группе/остальным.
      **Фикс:** создавать файл сразу с закрытыми правами. Варианты: `fopen` с последующим `chmod`
      ДО записи данных; либо `touch` + `chmod 0600` + затем `fopen`. Цель — на момент записи токена
      в файл прав уже были 0600. Покрыть тестом: после записи права файла = 0600 даже если создать
      без него в начале (это уже есть), плюс — желательно assert, что в момент записи права уже 0600.

- [ ] **L2 — отсечь symlink-обход проверки прав PEM.**
      `LoadGitIdentityConfigService::resolvePrivateKey()` использует `is_file()`, который следует
      по symlink. Symlink с chmod 0600 может указывать на файл с открытыми правами (0644) — проверка
      пройдёт, хотя ключ фактически доступен шире.
      **Фикс:** использовать `is_link()` для отсечения (запретить symlink на PEM) ИЛИ проверять
      права по реальному пути (`realpath` + `fileperms`). Зафиксировать выбор в коде и тесте.

### 🟡 Should Have (Желательно)

- [x] **L4 — убрать голое `\RuntimeException` в CLI.**
      `AgentTokenCommand.php` бросал `throw new \RuntimeException(...)` (базовое PHP-исключение).
      **Решение (по итогам ревью Пуаро, приоритет Конвенций над исходной формулировкой):**
      внутренний инвариант Presentation — голый `\InvalidArgumentException` без подкласса и без
      интерфейса (exception.md «Непосредственный `\InvalidArgumentException` в Presentation-слое»,
      console-command.md). Исходная идея «типизированное исключение модуля» отклонена ревью (CR-2
      отчёта от 2026-12-18). **Выполнено:** `renderJson()` бросает `\InvalidArgumentException`,
      `@throws` в PHPDoc, публичное поведение CLI сохранено.

- [x] **INFO — привести `RepoSlugVo::fromString()` к конвенции `createFromString()`.**
      Конвенция Value Object предписывает фабричные методы с префиксом `createFrom*()` (а не `from*()`).
      Примечание: сама фабрика была переименована ранее (коммит 9a319cc5); по этой ветке выполнена
      оставшаяся часть — выравнивание имён тестовых методов `RepoSlugVoTest`.

- [ ] **CR-2 (из review PR #275) — привести доменные исключения GitIdentity к категорийному контракту конвенций.**
      **Принятое решение (финальное, без альтернатив):** модульное exception-дерево остаётся в
      `Domain/Exception/` (как разрешает [exception.md](../../docs/conventions/core-patterns/exception.md):
      «Частные исключения располагаются в своём модуле, в соответствующем слое»), но получает
      категорийный интерфейс, который требует действующая редакция
      [value-object.md](../../docs/conventions/core-patterns/value-object.md): «VO выбрасывает проектное
      исключение, которое реализует `DomainExceptionInterface`; прямое `\InvalidArgumentException`
      использовать запрещено». Проект этого интерфейса пока не имеет — создаём.
      Порядок правок:
      1. Создать `src/Exception/DomainExceptionInterface.php` —
         `TaskOrchestrator\Common\Exception\DomainExceptionInterface extends \Throwable`.
         Только этот один интерфейс; остальные категории (`ValidationExceptionInterface` и т.п.)
         не вводить — нет требования (запрет резерва по AGENTS.md).
      2. `src/Module/GitIdentity/Domain/Exception/GitIdentityException.php`: добавить
         `implements DomainExceptionInterface`; родителя НЕ менять (остаётся `\RuntimeException` —
         дерево несёт и I/O-ошибки кеша из `TokenCacheInterface`, для которых
         `RuntimeException` семантически верен). Актуализировать PHPDoc.
      3. **VO НЕ менять.** Шесть из семи VO (`AppIdVo`, `PrivateKeyVo`, `RepoSlugVo`,
         `InstallationIdVo`, `JwtTokenVo`, `GitIdentityConfigVo`) продолжают бросать
         `InvalidConfigurationException extends GitIdentityException` — после шага 2 каждое
         нарушение инварианта VO автоматически реализует `DomainExceptionInterface`, что и
         требуется конвенцией. Седьмой VO `InstallationTokenVo` бросает `GitHubApiException`
         (тоже наследник `GitIdentityException`) — не менять: пустой token в 200-ответе GitHub —
         это повреждённый ответ API, семантика корректна; транзитивно тоже покрывается интерфейсом.
      4. **Application и Presentation НЕ менять.** `ObtainTokenCommandHandler` продолжает ловить
         один базовый класс `GitIdentityException` (проверено: это единственные catch данного типа —
         второй в `FilesystemTokenCacheService`; ни один catch в проекте не ловит
         `\RuntimeException` от этого модуля), CLI ловит `ObtainTokenFailedException`.
      **Отклонённые варианты (зафиксировано, чтобы не переоткрывать):**
      - «VO → голый `\InvalidArgumentException`» — отклонено: действующая редакция value-object.md
        прямо запрещает прямое `\InvalidArgumentException` в VO (цитата «При нарушении инвариантов
        выбрасывайте `InvalidArgumentException`» из старой постановки в конвенции больше не существует —
        редакция изменена); кроме того, голый IAE перестал бы ловиться handler'ом и утёк бы через
        boundary в Presentation — нарушение exception.md «наружу — только исключения слоя».
      - «Править конвенцию под доменное exception-дерево» — отклонено: `docs/conventions` — внешняя
        копия пакета `prikotov/coding-standard` (не трекается git этого репозитория), правка вне scope;
        и не нужна: конвенция уже разрешает модульные частные исключения при наличии интерфейса.
      - «Сменить родителя `GitIdentityException` на `\InvalidArgumentException`» — отклонено:
        переклассифицирует I/O-ошибки кеша из runtime в logic-ошибки; для контракта ловли одного
        базового класса пользы не даёт.
      **Файлы к изменению:** `src/Exception/DomainExceptionInterface.php` (новый; namespace
      `TaskOrchestrator\Common\Exception` при PSR-4 `TaskOrchestrator\Common\` → `src/`),
      `src/Module/GitIdentity/Domain/Exception/GitIdentityException.php`.
      **Тесты:** новый unit-тест контракта дерева
      `tests/Unit/Module/GitIdentity/Domain/Exception/GitIdentityExceptionTest.php`:
      `assertInstanceOf(DomainExceptionInterface::class, ...)` для `GitIdentityException`,
      `InvalidConfigurationException`, `GitHubApiException`. Существующие тесты VO
      (`expectException(InvalidConfigurationException::class)`) и handler-тесты
      (`expectException(ObtainTokenFailedException::class)`) проходят без правок.
      **Проверка deptrac:** `make deptrac` — `GitIdentityException` остаётся в слое `DomainException`
      (collector `Common\Module\...\Domain\Exception\.*`); новый интерфейс вне слоёв deptrac
      (collector'а на `TaskOrchestrator\Common\Exception` нет), зависимость
      `DomainException → Common\Exception` нарушений не создаёт; кастомные правила
      (`CrossModuleDomainRule`, `ServiceContractDependencyRule`) не задействуют `Common\Exception`.
      **Вне scope (известный техдолг, отдельной задачей):** 35 VO-файлов других модулей
      (`AgentRole`, `AgentRunner`, `ChainDefinition`, `ChainExecution`, `DynamicLoop`) бросают
      голый `InvalidArgumentException` — устаревший паттерн относительно действующей редакции
      value-object.md. В этой задаче не трогаем («соседний код — не эталон», AGENTS.md).

### ⟫ Won't Have (Не будем делать)

- Не реализуем `null`-TTL для `installation_id_cache` через Configuration (контракт можно пересмотреть
  отдельной задачей, если понадобится no-expiry режим).
- Не переписываем обработку исключений на domain-wide интерфейс — текущая обёртка в Application
  (`ObtainTokenFailedException`) прошла review и адекватна.

## 4. Implementation Plan (План реализации)

*Заполняется исполнителем перед стартом. Ориентир:*

1. [x] L1: переделать `atomicWrite` — права 0600 до записи данных; тест на «права 0600 в момент записи»
       (stream wrapper) + fail-fast при невозможности сузить права (no-op chmod).
2. [x] L2: отсечь symlink в `resolvePrivateKey` — выбрана стратегия realpath (права и содержимое —
       по разрешённому пути, легитимные ссылочные сетапы работают); тесты со symlink; после ревью
       возвращён инвариант «регулярный файл» (`is_file($realPath)`).
3. [x] L4: заменить `\RuntimeException` в `AgentTokenCommand` — по конвенции Presentation голый
       `\InvalidArgumentException` (вариант A ревью; исходная идея «типизированного исключения»
       отклонена).
4. [x] INFO: фабрика `RepoSlugVo::createFromString` (переименована ранее, коммит 9a319cc5); по ветке
       выровнены имена тестовых методов.
5. [x] CR-2: создать `TaskOrchestrator\Common\Exception\DomainExceptionInterface` (`src/Exception/`);
       добавить `implements DomainExceptionInterface` в `GitIdentityException` (родителя не менять); VO,
       Application и Presentation не трогать; unit-тест контракта дерева; `make deptrac` — зелёный.
6. [x] Проверки: `vendor/bin/phpunit`, `vendor/bin/psalm`, `make deptrac` — зелёные, без регрессий.

## 5. Definition of Done (Критерии приёмки)

- [x] L1: окно утечки устранено (права 0600 выставляются до записи токена в файл; верификация прав
      с fail-fast), тесты есть (порядок chmod<write через stream wrapper, no-op chmod).
- [x] L2: symlink не позволяет обойти проверку прав PEM (realpath + is_file), тесты есть
      (secure/insecure/dangling/каталог).
- [x] L4: в CLI нет базовых PHP-исключений; внутренний инвариант Presentation — голый
      `\InvalidArgumentException` по конвенции (решение ревью, см. L4 в разделе 3).
- [x] INFO: фабрика `RepoSlugVo::createFromString` по конвенции, вызовы и имена тестов обновлены.
- [x] CR-2: `DomainExceptionInterface` создан в `src/Exception/`, `GitIdentityException` его
      реализует; VO не выбрасывают голый `\InvalidArgumentException`; handler продолжает ловить один
      базовый класс `GitIdentityException`; есть unit-тест контракта дерева (interface instanceof для
      `GitIdentityException` / `InvalidConfigurationException` / `GitHubApiException`).
- [x] `vendor/bin/phpunit`, `vendor/bin/psalm`, `make deptrac` — зелёные.
- [x] Нет регрессий в существующих тестах модуля GitIdentity (модуль: 157 тестов / 393 ассерта;
      полный прогон: 2140 тестов, 2 средовых skip).

## 6. Verification (Самопроверка)

```bash
# Тесты модуля (без сети)
vendor/bin/phpunit tests/Unit/Module/GitIdentity/ tests/Integration/Module/GitIdentity/

# Все проверки проекта
vendor/bin/phpunit
vendor/bin/psalm
make deptrac

# Проверка: после L1 права кеш-файла всегда 0600
ls -la var/cache/git-identity/*.json
```

## 7. Risks and Dependencies (Риски и зависимости)

- **Зависимость:** PR #275 (`TASK-chore-bot-account-for-agent`) должен быть слит. Файлы для правок
  появляются в нём. Стартовать после merge.
- **Риск регрессии кеша:** изменение `atomicWrite` может повлиять на гонки при параллельной записи.
  Mitigation: сохранить `flock` + atomic rename, покрыть тестом конкурентной записи.
- **Symlink-запрет может сломать удобные сетапы:** некоторые пользователи могут держать PEM через
  symlink на общий каталог. Решение: если запрещаем — задокументировать в гайде; если realpath —
  поведение прозрачно.

## 8. Sources (Источники)

- Code review Пуаро, PR #275 (разделы L1, L2, L4, INFO).
- Конвенции: `docs/conventions/core-patterns/value-object.md` (фабрики `createFrom*`),
  `docs/conventions/core-patterns/exception.md` (типизированные исключения).
- Принцип defense-in-depth (эшелонированная защита) — OWASP.

## 9. Comments (Комментарии)

Почему эти замечания — low-severity, но заслуживают отдельной задачи:

| Замечание | Реальная вероятность проблемы | Почему всё же стоит закрыть |
|---|---|---|
| L1 (окно утечки кеша) | Низкая (каталог уже 0700, нужен злоумышленник с доступом к машине в долю секунды) | Defense-in-depth: даже если каталог скомпрометирован, файл не должен светиться |
| L2 (symlink) | Очень низкая (нужен кто-то, кто специально подсунул symlink) | Замыкает проверку прав; паранойя для credential-кода оправдана |
| L4 (RuntimeException) | Не влияет на работу | Чистота стиля, соответствие конвенциям |
| INFO (fromString) | Не влияет на работу | Единообразие с другими VO проекта |

## Change History (История изменений)

| Дата | Автор (роль) | Изменение |
| :--- | :--- | :--- |
| 2026-06-20 | Тимлид Алекс (pi) | Создание задачи по итогам code review Пуаро (PR #275). Замечания L1/L2/L4/INFO вынесены из основного PR, чтобы не раздувать его scope. |
| 2026-12-16 | Аналитик Шерлок (pi) | Нормализация формата акторов (author/assignee и строки «История изменений») к канону «роль (агент)» по задаче TASK-chore-todo-md-legacy-validation; содержание строк сохранено. |
| 2026-12-18 | Аналитик Шерлок (pi) | Уточнение постановки (CR-2): зафиксировано финальное решение — VO GitIdentity не переводить на голый `InvalidArgumentException`; создать `TaskOrchestrator\Common\Exception\DomainExceptionInterface`, `GitIdentityException` реализует интерфейс (родитель `RuntimeException` сохранён); Application/Presentation без изменений; отклонённые варианты задокументированы в CR-2; скорректированы Implementation Plan и DoD. Основание: действующая редакция value-object.md запрещает прямое `InvalidArgumentException` в VO и требует исключение с `DomainExceptionInterface`; цитата старой редакции из постановки устарела. |
| 2026-12-18 | Бэкендер Левша (pi@glm-5.3-flash~max) | Реализация L1/L2/L4/INFO/CR-2; самопроверка пройдена. Ключевые решения: L1 — chmod 0600 до записи + верификация fileperms с fail-fast при no-op chmod (сверх буквы DoD — усиление по цели L1); L2 — стратегия realpath (symlink не запрещается, легитимные сетапы работают, поведение задокументировано в docs/guide/agent-identity.md); CR-2 — интерфейс в src/Exception/ (PSR-4 `TaskOrchestrator\Common\` → `src/`; путь src/Common/Exception в постановке был ошибочен), GitIdentityException реализует интерфейс. |
| 2026-12-18 | Ревьювер Бэка Пуаро (pi@deepseek-v4.1-flash-1017~max) | Полное ревью — Change Request (отчёт docs/agents/reports/code-reviewer-backend/2026-12-18_15-17_git-identity-hardening-review.md): CR-1 — потерян инвариант «регулярный файл» (FIFO с 0600 вешал процесс), CR-2 — проектное исключение без категорийного интерфейса в Presentation. Доработка Левши: CR-1 — is_file по realpath + тест на каталог; CR-2 — вариант A: голый `\InvalidArgumentException` (конвенции Presentation), класс AgentTokenRenderingFailedException удалён; N-5 — комментарий без спекуляции. Верификационное ревью (раздел 12 отчёта): замечания устранены, код одобрен. |
| 2026-12-18 08:42 UTC | Тимлид Алекс (pi@glm-5.3-flash~max) | Завершение: PR https://github.com/prikotov/task-orchestrator/pull/590 открыт (метка pi); make check зелёный на кодовом коммите bcf2913b, маркер закоммичен последним коммитом; DoD/Implementation Plan отмечены; задача переведена в done. |
