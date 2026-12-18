# Уточнение постановки TASK-techdebt-git-identity-hardening: решение по CR-2

**Роль:** Аналитик Шерлок (system_analyst)
**Дата:** 2026-12-18
**Объект:** `todo/backlog/TASK-techdebt-git-identity-hardening.todo.md` (пункт CR-2), конвенции `docs/conventions/core-patterns/{value-object,exception}.md`, код `src/Module/GitIdentity/`, `apps/console/src/Module/GitIdentity/Command/AgentTokenCommand.php`
**Задача:** TASK-techdebt-git-identity-hardening

---

## Исходный открытый вопрос (CR-2)

Постановка утверждала, что конвенция `value-object.md` предписывает «При нарушении инвариантов
выбрасывайте `InvalidArgumentException`», а VO GitIdentity бросают
`InvalidConfigurationException extends GitIdentityException extends \RuntimeException`.

## Ключевая находка: постановка устарела

**Цитата из постановки в действующей конвенции не существует** (grep по `docs/conventions/` — 0
вхождений). Текущая редакция `value-object.md` требует противоположного:

> «Если данные недопустимы, VO выбрасывает проектное исключение, которое реализует
> `DomainExceptionInterface`. … Прямое `\InvalidArgumentException` использовать запрещено.»

Согласуется с `console-command.md` («Domain: `\InvalidArgumentException` запрещён — проектное
исключение, «реализация + интерфейс»») и каноническим примером из `exception.md`
(`WrongPhoneFormatException extends \InvalidArgumentException implements ValidationExceptionInterface`).

## Факты по коду (проверено grep'ом)

1. `TaskOrchestrator\Common\Exception` в проекте **не существует** — ни `DomainException`, ни
   `DomainExceptionInterface` нет нигде в `src/` и `apps/`. Конвенции ссылаются на дерево
   категорий, которого в проекте ещё нет.
2. 35 VO-файлов других модулей (`AgentRole`, `AgentRunner`, `ChainDefinition`, `ChainExecution`,
   `DynamicLoop`) бросают голый `InvalidArgumentException` — устаревший паттерн относительно
   действующей конвенции (техдолг «соседей», по AGENTS.md не эталон).
3. GitIdentity: 6 из 7 VO бросают `InvalidConfigurationException`; `InstallationTokenVo` бросает
   `GitHubApiException` (в постановке CR-2 он ошибочно числился среди ICE-бросающих).
4. Catch-сайты: `GitIdentityException` ловится ровно в двух местах —
   `ObtainTokenCommandHandler:70` и `FilesystemTokenCacheService:74`; ни один catch в проекте
   не ловит `\RuntimeException` от этого модуля. Application оборачивает всё в
   `ObtainTokenFailedException` (Application), CLI ловит только его. Смена контракта дерева не
   затрагивает ни одного catch-сайта.
5. deptrac: `Domain\Exception\.*` → слой `DomainException`; ruleset разрешает `DomainVo` →
   `DomainException` и `ApplicationCommandHandler` → `DomainException`. Классов-коллекторов на
   `TaskOrchestrator\Common\Exception` нет — новый интерфейс будет вне слоёв, нарушений не создаёт.
   Кастомные правила (`CrossModuleDomainRule`, `ServiceContractDependencyRule`) не задействуют
   `Common\Exception`.
6. `docs/conventions` не трекается git этого репозитория — это внешняя копия пакета
   `prikotov/coding-standard` (deptrac-конфиг импортируется из `vendor/prikotov/coding-standard`).

## Принятое решение (модифицированный вариант «а»)

Дерево модульных исключений GitIdentity остаётся в `Domain/Exception/`, но получает категорийный
интерфейс, требуемый действующей конвенцией:

1. **Создать** `src/Common/Exception/DomainExceptionInterface.php`
   (`TaskOrchestrator\Common\Exception\DomainExceptionInterface extends \Throwable`) — только
   этот интерфейс, без резерва остальных категорий.
2. **`GitIdentityException`**: добавить `implements DomainExceptionInterface`; родителя НЕ менять
   (`\RuntimeException` — дерево несёт и I/O-ошибки кеша из `TokenCacheInterface`, для которых
   runtime-семантика верна; смена на `InvalidArgumentException` переклассифицировала бы их в
   logic-ошибки). Актуализировать PHPDoc.
3. **VO НЕ менять** — после шага 2 каждое нарушение инварианта VO транзитивно реализует
   `DomainExceptionInterface`. `InstallationTokenVo` (`GitHubApiException`) не менять: пустой
   token в 200-ответе — повреждённый ответ API, семантика корректна.
4. **Application/Presentation НЕ менять** — handler продолжает ловить один базовый класс,
   boundary-контракт модуля сохранён без изменений.

### Отклонённые варианты

| Вариант | Причина отклонения |
|---|---|
| (а) буквально: VO → голый `InvalidArgumentException` | Действующая конвенция прямо запрещает; голый IAE перестал бы ловиться handler'ом и утёк бы в Presentation (нарушение «наружу — только исключения слоя») |
| (б) правка конвенции под доменное дерево | Конвенции — внешний пакет `prikotov/coding-standard`, правка вне scope репозитория; не нужна — конвенция уже разрешает модульные частные исключения при наличии интерфейса |
| Смена родителя `GitIdentityException` на `InvalidArgumentException` | Переклассифицирует I/O-ошибки кеша из runtime в logic; пользы для контракта нет |

## Изменения в постановке

- **CR-2** — переписан: финальное решение, порядок правок, файлы, тесты, проверка deptrac,
  отклонённые варианты, вне-scope техдолг (35 VO других модулей).
- **Implementation Plan (раздел 4)** — добавлен шаг 5 по CR-2.
- **Definition of Done (раздел 5)** — добавлен критерий приёмки по CR-2.
- **Change History** — добавлена запись от 2026-12-18.

Прочие пункты (L1, L2, L4, INFO, Won't Have) не менялись. Код не тронут, коммит не выполнялся.

## Блокеры и примечания

- ⚠️ **Предсуществующий дефект файла задачи:** валидатор `todo-md` сообщает
  `files in todo/backlog/ must have status: backlog`, а в frontmatter стоит `status: in_progress`.
  Рассинхрон статус/папка возник до моего вмешательства и вне scope уточнения постановки — статус
  не менял, требует решения владельца (вернуть в `todo/` или сбросить статус).
- Запись в «Историю изменений» добавлена вручную в формате существующих строк: CLI
  `todo-md history` отказывается писать в невалидный (по статусу) файл.
- Рекомендация на будущее: отдельная задача на перевод 35 VO других модулей с голого
  `InvalidArgumentException` на категорийные исключения (теперь есть готовый шаблон решения
  из CR-2).
