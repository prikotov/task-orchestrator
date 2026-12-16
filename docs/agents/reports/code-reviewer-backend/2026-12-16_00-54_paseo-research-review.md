# Ревью research-артефактов Paseo (stage 1s)

**Роль:** Ревьювер Бэка Пуаро
**Дата:** 2026-12-16
**Объект:** ветка `task/research-paseo` — [`paseo-comparison.md`](../../../research/framework-comparisons/paseo-comparison.md) (новый), [`agent-frameworks-summary.md`](../../../research/agent-frameworks-summary.md) (строка #40, тренды, 19-й уровень), [`EPIC-research-agent-frameworks-comparison.todo.md`](../../../../todo/EPIC-research-agent-frameworks-comparison.todo.md), [`TASK-research-paseo.todo.md`](../../../../todo/done/TASK-research-paseo.todo.md), [отчёт аналитика](../system-analyst/2026-12-16_00-39_paseo-research.md)
**Задача:** TASK-research-paseo

---

## 1. Вердикт

**Изменения требуются (Change Request) — 1 обязательное замечание и 4 мелких.**

**Обновление 2026-12-16 (верификационный проход):** все пять замечаний устранены, итоговый вердикт изменён на «Одобрено» — см. §11.

Содержательная часть сильная: все пять гипотез постановки покрыты; из 32 выборочных сверок с первоисточниками (paseo.sh, `raw.githubusercontent.com`, GitHub API, CHANGELOG, `docs/`, `public-docs/`, исходники `packages/workflows` и `packages/server`) 30 подтверждены полностью, одна отражает нормальный дрейф счётчиков GitHub, одна — неточную привязку источника. Фактических ошибок в отчёте не найдено. Сводная таблица пересчитана корректно: 40/40, тренды 20/31/22/15/27, 19 уровней на 40 проектов без дублей и потерь.

Блокирует приёмку одно формальное несоответствие критерию задачи: декларированная «таблица по 7 осям» фактически содержит 6 осей (CR-1). Остальные замечания — точность ссылки, калька в терминологии, привязка снимка и подсчёт в отчёте агента; правятся за минуты.

Документированные отступления приняты как допустимые: путь в `framework-comparisons/`, снимок `main` 2026-12-15 вместо заявленного 2026-12-14, уточнение классификации до нового 19-го уровня.

## 2. Что проверялось

1. Полнота отчёта против постановки: 5 гипотез, лицензия, remote-модель, schedules / Release Radar, артефакты агентов.
2. Выборочные сверки ключевых фактов с первоисточниками (32 сверки, раздел 4).
3. Согласованность строки #40, трендов, счётчика 40/40, уровня абстракции и пересчёта смежных строк сводки (раздел 5).
4. Формат отчёта относительно существующих comparison-документов трека, стиль русской документации, корректность ссылок.
5. Корректность обновлений `todo/` (эпик и задача): статусы, чекбоксы, валидность.

## 3. Полнота относительно постановки

| Пункт постановки | Где в отчёте | Статус |
|---|---|---|
| Все 5 гипотез (Г1–Г5) | §2, таблица «Проверка гипотез задачи» | ✅ Полно: опровергнута / уточнена / подтверждена с деталями |
| Лицензия: реальный текст и ограничения | §3 (полный разбор преамбулы, сверка README/`package.json`/пакетного LICENSE) | ✅ |
| Модель оркестрации (ручная / автоматизация) | §5 (три слоя), §7 (автоматизация) | ✅ Уточнено: «оба варианта в трёх слоях» |
| Remote-модель: E2EE-релей, что через него ходит | §6 (релей, Hub, pairing, pinning) | ✅ |
| Schedules / Release Radar | §7, таблица «декларация ↔ статус» | ✅ Маркетинговая декларация отделена от реализации |
| Артефакты агентов: skills, AGENTS.md, dotfiles | §10 (+ `.worktreeinclude`, `orchestration-skills`) | ✅ |
| 5 осей методологии эпика | §5 (оркестрация), §8 (state), §9 (ошибки), §11 (extensibility), §14 (применимость) | ✅ |
| Классификация и вердикт | §15 | ✅ |
| Кросс-ссылки на аналоги трека | §13 | 🟡 Таблица есть, но осей 6, а не 7 — CR-1 |
| Mermaid-диаграмма | §4 | ✅ Валидный синтаксис, отражает клиенты ↔ daemon ↔ релей/Hub ↔ провайдеры ↔ агенты |
| Без кода интеграции и бенчмарков | — | ✅ Won't Have соблюдён |

## 4. Выборочные сверки с первоисточниками

Проверка выполнена 2026-12-16 по `main` репозитория `getpaseo/paseo` (HEAD на момент проверки — `0296c561`, «reconcile 0.21.5», 17:49 UTC 2026-12-15), через GitHub API, `raw.githubusercontent.com`, HTML главной страницы и `sitemap.xml` paseo.sh.

| № | Утверждение отчёта | Чем проверено | Итог |
|---|---|---|---|
| 1 | LICENSE = полный Apache-2.0 с преамбулой о третьих компонентах | `main/LICENSE`, git-blob-хеш | ✅ blob `2f5903143b08…` — совпадает с указанным `2f590314…`; размер 11 708 байт совпадает |
| 2 | Копирайт — `Copyright (c) 2025-present Mohamed Boudra` | `main/LICENSE` | ✅ Дословно |
| 3 | В корне нет `NOTICE` | GitHub tree API корня `main` | ✅ Файла нет |
| 4 | GitHub API отдаёт `NOASSERTION` / «Other» | GitHub API `repos/getpaseo/paseo` | ✅ `spdx_id: NOASSERTION`, `url: null` |
| 5 | Репозиторий создан 2025-10-13, push 2026-12-15 17:25 UTC | GitHub API | ✅ `created_at` 2025-10-13T12:27Z; `pushed_at` 2026-12-15T17:25:33Z |
| 6 | 28 137★ / 3 501 fork / 2 254 open issues | GitHub API | 🟡 Дрейф: на момент проверки 28 139 / 3 500 / 2 255 (нормально для снимка; см. раздел 7) |
| 7 | `v0.21.3` — 2026-12-13, `v0.21.4` — 2026-12-14 | `CHANGELOG.md`, GitHub Releases | ✅ Разделы «0.21.3 — 2026-12-13», «0.21.4 — 2026-12-14» |
| 8 | PR/MR-watches — v0.17.1 (2026-11-21), #10148/#10279/#10280 | `CHANGELOG.md` §0.17.1 | ✅ «Watch PRs and MRs…» с этими номерами |
| 9 | Waiting-статус — v0.21.0, #12252/#12654/#12611 | `CHANGELOG.md` §0.21.0 | ✅ «Waiting status and heartbeats…» |
| 10 | Исправления watches #13321/#13322 — v0.21.4 | `CHANGELOG.md` §0.21.4 | ✅ |
| 11 | `paseo-loop` выведен из обращения (#12475) | `CHANGELOG.md` | 🟡 PR подтверждает вывод навыка, но не связку «заменён heartbeats» — CR-5 |
| 12 | Schedules: cron/таймзона, `archiveOnFinish` по умолчанию true | `public-docs/schedules.md`, `schedules-cli.md` | ✅ |
| 13 | CLI `paseo schedule create/ls/inspect/update/pause/resume/run-once/logs/delete` | `public-docs/schedules-cli.md` | ✅ Все команды на месте |
| 14 | Релей: `Noise_NK_25519_ChaChaPoly_SHA256`, счётчики, свежий ephemeral, replay-защита | `docs/relay-endpoint-security.md` | ✅ Дословно |
| 15 | `legacy` = X25519 + NaCl `box`, случайные nonce, без replay-защиты | там же | ✅ Таблица двух режимов |
| 16 | `protected` по умолчанию с v0.19.0, флаг `daemon.relay.requireProtectedSecurity`, отказ `1008`, pinning `minimumSecurityMode: "protected"` | там же + `CHANGELOG.md` §0.19.0 | ✅ |
| 17 | Production-релей — отдельный Elixir-сервис `getpaseo/paseo-relay` | GitHub API `repos/getpaseo/paseo-relay` | ✅ Elixir, «A distributed, protocol-compatible relay», Apache-2.0 |
| 18 | Hub — исходящее WS мимо релея, `hub.execute`, `paseo hub permissions revoke`, `npx @getpaseo/hub` + embedded DB → PostgreSQL | `docs/hub.md`, `public-docs/hub/index.md`, `public-docs/cli.md` | ✅ |
| 19 | Семантические разрешения: additive allows, no deny precedence, делегирование только своих прав, список permission | `docs/permissions.md` | ✅ Дословно; список совпадает |
| 20 | Lifecycle `initializing → idle ⇄ running → error → closed`; `resumeOnStartup` off; «no recovery retry loop or exactly-once turn guarantee» | `docs/agent-lifecycle.md` | ✅ Цитата точная |
| 21 | Час простоя + provider-veto (`canStopRuntime()`, OMP `isSettled`) | `docs/agent-lifecycle.md` | ✅ |
| 22 | Creation journal: idempotency key, receipts, «unknown outcome», reservations как идентичности | `docs/architecture.md` + `packages/server/src/server/creation/index.ts` (`identityFor(kind, key)`, `${kind}_request_outcome_unknown`) | ✅ Включая раздельные пространства имён по виду операции |
| 23 | Replica: независимые монотонные seq + daemon generation + bounded tombstones, latest projection без event log | `docs/architecture.md` | ✅ Дословно |
| 24 | Схемы WebSocket append-only; capabilities принадлежат сокету | `docs/architecture.md` | ✅ «WebSocket schemas are append-only…», «Each socket owns its capabilities» |
| 25 | `paseo.json` читается из закоммиченной base-ветки; `.worktreeinclude`; удаление worktree после последнего workspace | `public-docs/worktrees/index.md`, `worktreeinclude.md` | ✅ |
| 26 | 10 нативных провайдеров + 37 в ACP-каталоге | `public-docs/supported-providers/index.md` | ✅ 10 и ровно 37 |
| 27 | Workflows: шаги `agent`/`integration`/`wait_workflow`/`gate`/`sleep`; пакет `@getpaseo/workflows` Apache-2.0; автоматического retry нет | `packages/workflows/src/{ir,dsl}.ts`, `packages/workflows/package.json` | ✅ `attempts()` есть, retry/backoff нет |
| 28 | Skills: `paseo`, `-handoff`, `-committee`, `-advisor`, `-help`, `-plugin`; `npx skills add getpaseo/paseo`; хост обновляет навыки на старте; `orchestration-skills` | GitHub contents API, `public-docs/skills.md`, `docs/architecture.md` | ✅ |
| 29 | «Release Radar» — только подпись в hero-макете; в CHANGELOG и документации нет | HTML `paseo.sh`, `sitemap.xml` (290 URL, ни одной страницы про radar), `CHANGELOG.md` | ✅ Одно вхождение в разметке макета |
| 30 | Daemon слушает `127.0.0.1:6767`; bcrypt-пароль; owner-эндпоинт `0600`/named pipe; file API не отдаёт секреты; HTML-превью opaque origin + CSP с остаточным gap; Host allowlist | `public-docs/security.md`, `SECURITY.md` | ✅ |
| 31 | MCP: `/mcp`, токены, OAuth, эфемерный туннель; SDK `client.agents.create` / `agent.waitForFinish()` | `docs/mcp-server.md`, `public-docs/sdk/index.md` | ✅ |
| 32 | README: «open source… built by one person», Apache-2.0; цитата страницы «Why Paseo?» | `README.md`, `public-docs/why.md` | ✅ Цитата дословная |

**Итог сверок:** 30 подтверждены полностью, 1 — дрейф счётчиков (не ошибка), 1 — неточная привязка источника (CR-5). Фактических ошибок в отчёте не найдено.

## 5. Согласованность сводной таблицы

- **Счётчик:** «40 / 40» в шапке (строка 17) и в преамбуле трендов (строка 497) — согласован.
- **Тренды:** agent loop 20/40 — 20 имён в числителе; SKILL.md 31/40 — нумерованный список 1…31 без дублей; MCP 22/40 — 22 позиции; compression 15/40 — 15 позиций; sub-agents 27/40 — 1…27. Пересчёт соответствует приросту только за счёт Paseo.
- **Уровни:** 19 строк, 40 проектов, дублей нет, Paseo ровно один раз; текст «девятнадцать уровней» соответствует таблице.
- **Строка #40 ↔ отчёт:** категория, модель оркестрации, state, error handling, extensibility, вердикт и ссылка совпадают с §1/§8/§9/§11/§15 отчёта.
- **Смежные строки:** Paseo добавлен во все восемь трендов (включая вынесение из числителей с обоснованием), языковую таблицу, блок ближайших аналогов и индивидуальные рекомендации; пропусков не найдено.
- **Секция безопасности** («8 проектов») счётчик не меняет: Paseo явно вынесен с обоснованием — корректно.

## 6. Замечания (Change Request)

### CR-1 (обязательное) — критерий «7 осей» не выполнен

- **Где:** [`TASK-research-paseo.todo.md`, строка 75](../../../../todo/done/TASK-research-paseo.todo.md) (`Should Have`, чекбокс `[x]`) против [`paseo-comparison.md`, §13, строки 201–208](../../../research/framework-comparisons/paseo-comparison.md).
- **Что не так:** критерий декларирует «сравнительная таблица по 7 осям», фактически в таблице 6 строк-осей: Ядро, Автоматизация, Remote, Идемпотентность, Лицензия, Chain-level resilience. Чекбокс отмечен выполненным при невыполненном критерии.
- **Что сделать (одно из двух):**
  1. добавить седьмую ось в таблицу §13 (напрашиваются State / Error handling / Extensibility — материал уже есть в §8–§11), либо
  2. исправить формулировку критерия на «по 6 осям» и зафиксировать выбор в change history задачи.

### CR-2 (мелкое) — снимок не привязан к commit SHA

- **Где:** [`paseo-comparison.md`, шапка (строки 4–8)](../../../research/framework-comparisons/paseo-comparison.md) и §16 «Источники».
- **Что не так:** снимок задан как «ветка `main` на 2026-12-15 (последний push 17:25 UTC)». За сутки `main` ушёл вперёд: HEAD на момент ревью — `0296c561` («reconcile 0.21.5», 17:49 UTC 2026-12-15). Сверки фактов воспроизвести по дате нельзя; свежие отчёты трека (bb #36, Strands #39, T3 Code #37) фиксируют SHA снимка.
- **Что сделать:** указать в шапке commit SHA, на котором выполнялся анализ (по времени анализа вероятен `9b3fbfe577679e34e991d52f9f05fba40e21ebb4` — проверить по журналу сессии), и продублировать его в §16.

### CR-3 (мелкое) — калька «многосюрфейсная»

- **Где:** 8 вхождений: [`paseo-comparison.md`](../../../research/framework-comparisons/paseo-comparison.md) строки 1, 17, 108, 230; [`agent-frameworks-summary.md`](../../../research/agent-frameworks-summary.md) строки 60, 565; [отчёт аналитика](../system-analyst/2026-12-16_00-39_paseo-research.md) строки 1, 17.
- **Что не так:** «многосюрфейсная» — транслитерация `multi-surface`, в русском тексте проекта слово «сюрфейс» больше нигде не встречается, а глоссарий сводки уже определяет «control surface — управляющая поверхность». Проект требует русский термин, английский — в скобках при первом упоминании.
- **Что сделать:** заменить на «многоповерхностная (multi-surface)» либо «с несколькими поверхностями» — единообразно во всех трёх файлах.

### CR-4 (мелкое) — подсчёт comparison-документов в отчёте агента

- **Где:** [`2026-12-16_00-39_paseo-research.md`, строка 42](../system-analyst/2026-12-16_00-39_paseo-research.md).
- **Что не так:** «все 41 существующих comparison-документа живут в `framework-comparisons/`». До Paseo в каталоге было 40 comparison-документов и один `oh-my-openagent-review.md` (всего 41 файл); после — 41 comparison и 42 файла.
- **Что сделать:** «40 существующих comparison-документов (плюс один review-файл)».

### CR-5 (мелкое) — неточная привязка источника

- **Где:** [`paseo-comparison.md`, строка 154 (§7, Heartbeats)](../../../research/framework-comparisons/paseo-comparison.md).
- **Что не так:** «retired-навык `paseo-loop` заменён heartbeats (#12475)». PR #12475 подтверждает только вывод навыка из обращения (предложение удалить оставшиеся копии), но не связку «заменён heartbeats».
- **Что сделать:** убрать «заменён heartbeats» либо добавить источник, подтверждающий замену.

## 7. Наблюдения (в этом PR не блокируют)

- **Дрейф счётчиков GitHub.** 28 137★ / 3 501 fork / 2 254 issues на момент анализа против 28 139 / 3 500 / 2 255 на момент ревью — нормальное поведение снимка. В вердикте сводки («2 254 open issues») уместно добавить «на момент снимка», чтобы число не читалось как константа.
- **Раздел «Ограничения исследования».** Есть в трёх последних comparison-документах (pragmatic #38, Strands #39, T3 Code #37), у Paseo отсутствует. Формального требования нет; для единообразия трека стоит добавить (границы: глубина анализа исходников, отсутствие запуска продукта, дрейф ветки).
- **Символ «跨» в сводке.** Строки 563 и 581 (`collaboration и跨-device surfaces`) — артефакт, пришедший с коммитом omnigent `9c365801`; к этому изменению отношения не имеет, но стоит убрать отдельной правкой.
- **Метаданные эпика.** `branch: task/research-t3-code`, `pr` без #407/#346 — известный долг, зафиксированный в отчёте от 2026-11-06; к stage 1s не относится.
- **Новый 19-й уровень.** Решение вынести Paseo в отдельный уровень, а не в существующий «ADE / Manual agent harness», обосновано в §15 и соответствует практике трека (каждая новая стадия добавляла уровень). Принято.

## 8. Выполненные проверки

```bash
php vendor/bin/todo-md validate TASK-research-paseo   # Validated 1 file(s): 0 error(s), 0 warning(s)
make validate-todo                                    # 0 error(s), 64 warning(s) — исторические метаданные эпиков
make md-links                                         # All internal links valid
vendor/bin/validate-language                          # новых предупреждений нет (docs/research и docs/agents/reports исключены конфигурацией)
```

Сверка внешних источников — 32 позиции (раздел 4). PHPUnit/Psalm не запускались: изменение строго документационное, что соответствует исключению 1 из AGENTS.md.

## 9. Допущения и границы ревью

- Сверки выполнялись по текущему `main` (после снимка): проверялись только утверждения, устойчивые к дрейфу (документация, лицензия, CHANGELOG, код). Счётчики GitHub намеренно не считаются ошибкой.
- SHA `9b3fbfe5…` в CR-2 — гипотеза по времени анализа, а не факт; автору нужно подтвердить по журналу сессии.
- Глубокий аудит исходников Paseo не выполнялся (это вне scope ревью и вне scope исследования); проверялись документированные контракты и точечные файлы кода.
- Файлы исследования я не правил: замечания переданы как запрос на изменение.

## 10. Итоговая рекомендация

1. Устранить **CR-1** (обязательное), желательно сразу **CR-2…CR-5** — это правки в несколько строк.
2. После правок — повторная проверка `make md-links` и `validate`, затем процессная приёмка и перевод задачи в `done`.
3. Формально: снятие чекбокса `Should Have` с «7 осей» без правки таблицы не допускается — либо ось, либо корректная формулировка.

## 11. Верификационное ревью (2026-12-16)

**Проверка выполнена:** 2026-12-16 ~01:05 (+07) — внешние источники опрашивались 2026-12-15 около 18:05 UTC.

**Объект:** доработка по замечаниям CR-1…CR-5 в ветке `task/research-paseo`; отчёт исполнителя — [`2026-12-16_01-06_paseo-review-fixes.md`](../system-analyst/2026-12-16_01-06_paseo-review-fixes.md). Проверялись **только** замечания предыдущего полного ревью: новых замечаний не искал, содержимое исследования повторно не перепроверял, кроме выборочной сверки новой оси Extensibility. Файлы исследования не правил; изменён только этот отчёт.

### 11.1. Статус замечаний

| Замечание | Проверка | Результат |
|---|---|---|
| **CR-1** — «7 осей» | Строки 201–209 §13: Ядро, Автоматизация, Remote, Идемпотентность, **Extensibility**, Лицензия, Chain-level resilience — 7 осей; во всех 9 строках таблицы (шапка + разделитель + 7 осей) ровно 8 колонок, обрывов и сдвигов нет | ✅ Устранено |
| **CR-2** — привязка снимка к SHA | Шапка (строка 8) и §16 несут SHA `9b3fbfe577679e34e991d52f9f05fba40e21ebb4` и окно анализа 17:33–17:45 UTC; методика подтверждения изложена в §16 (журнал сессии: `pushed_at` 17:25:33 UTC; цепочка коммитов GitHub API) | ✅ Устранено |
| **CR-3** — калька «многосюрфейсная» | `grep` по трём файлам: живых вхождений «сюрфейс» нет; термин заменён на «многоповерхностная (multi-surface)» (глосс при первом упоминании в каждом документе) и «ручная работа с нескольких поверхностей»; согласовано с глоссарием сводки («control surface — управляющая поверхность») | ✅ Устранено |
| **CR-4** — подсчёт comparison-документов | Формулировка в [отчёте аналитика, строка 42](../system-analyst/2026-12-16_00-39_paseo-research.md): «40 существовавших… (плюс один review-файл — `oh-my-openagent-review.md`, всего 41 файл)»; фактический состав каталога сверен | ✅ Устранено |
| **CR-5** — привязка источника про `paseo-loop` | §7: «retired-навык `paseo-loop` выведен из обращения (#12475 — PR подтверждает вывод навыка)»; связка «заменён heartbeats» удалена | ✅ Устранено |

### 11.2. Независимая сверка подтверждений

- **SHA и цепочка коммитов (CR-2)** — сверено по GitHub API (2026-12-15, 18:05 UTC): `9b3fbfe5…` — «Keep a tall question card on screen with Dismiss and Submit pinned (#13461)», 2026-12-15T15:42:42Z, родитель `384572923e94` (13:50:26Z); `0296c561…` — «chore(release): reconcile 0.21.5 (DO NOT MERGE until Ship) (#13475)», 2026-12-15T17:49:01Z, **прямой родитель — `9b3fbfe5…`**. Промежуточных коммитов в `main` нет, окно анализа (17:33–17:45 UTC) лежит строго между 15:42 и 17:49 — вывод «HEAD на момент анализа = `9b3fbfe5…`» воспроизводим. ✅ Гипотеза о SHA из CR-2 подтверждена автором.
- **Подсчёт каталога (CR-4)** — `docs/research/framework-comparisons/`: 42 файла = 41 comparison + 1 review (`oh-my-openagent-review.md`); до Paseo было 40 comparison + 1 review. Формулировка исполнителя верна. ✅
- **PR #12475 (CR-5)** — «Offer to remove retired paseo-loop skills», merged 2026-12-08; тело PR: «Paseo stopped bundling the skill but left its name out of the list used to detect retired copies». Смягчённая формулировка ровно это и утверждает. ✅

### 11.3. Выборочная сверка новой оси Extensibility (5 фактов)

| № | Утверждение оси §13 | Первоисточник / сверка | Итог |
|---|---|---|---|
| 1 | Paseo: «AgentClient/ACP (37 в каталоге)» | `public-docs/supported-providers/index.md` (пересчёт 2026-12-15: 10 нативных + 37 записей в блоке «More agents through ACP»); §11 отчёта — `ACPAgentClient` | ✅ 37 и 10 сходятся |
| 2 | Paseo: «плагины — единый UI на всех клиентах + провайдеры как плагины» | `public-docs/plugins/index.md`: «Client contributions run on every Paseo client connected to that daemon, including mobile», «connect a coding agent as a provider»; отдельная страница `plugins/hooks.md` (lifecycle hooks); §11 | ✅ Дословно |
| 3 | Paseo: «workflows DSL-пакет» | `packages/workflows/package.json`: `@getpaseo/workflows` v0.1.0, Apache-2.0, «Durable, subject-keyed workflow state machine, IR, DSL, and YAML compiler» | ✅ |
| 4 | T3 Code #37: «6 harness-адаптеров» | Сводка, строка #37; [`t3-code-comparison.md`](../../../research/framework-comparisons/t3-code-comparison.md): Claude Code, Codex, Cursor, Grok Build, OpenCode, Antigravity — ровно 6 | ✅ |
| 5 | Orca ADE #30: «computer-use» | Сводка, строка #30 (`SSH/mobile/emulator/computer-use`); [`orca-ade-comparison.md`](../../../research/framework-comparisons/orca-ade-comparison.md), §Extensibility | ✅ |

Остальные ячейки оси (qm #32, omnigent #33, Herdr #34, bb #36) сверены с колонкой extensibility сводной таблицы: сокращения не искажают факты. Ось не дублирует существующие (state частично покрыт «Идемпотентностью», обработка ошибок — «Chain-level resilience»), новых фактов не вводит. Критерий задачи «по 7 осям» стал фактически истинным — переформулировка критерия не потребовалась.

### 11.4. Остаточные наблюдения (не блокируют)

- Привязка «HEAD на момент анализа» остаётся выводом из цепочки коммитов, а не прямым логом HEAD; §16 честно называет это подтверждением постфактум. Для воспроизводимости достаточно: SHA указан, цепочка проверяема.
- Вхождения «сюрфейс» остались только как цитата удалённой кальки в отчётах агентов (разделы «Доработка») — это ссылка на замечание, не словоупотребление; действий не требует.
- Наблюдения раздела 7 полного ревью (пометка «на момент снимка» у счётчиков, раздел «Ограничения исследования», символ «跨» в сводке, метаданные эпика) остаются вне объёма этого прохода — как и было заявлено, отдельное процессное решение.

### 11.5. Verdict верификации

**Одобрено (Approve).** Все пять замечаний CR-1…CR-5 устранены; остатка для доработки нет. Блокирующих и новых замечаний не выявлено. Задача может идти на процессную приёмку и перевод в `done`; слияние — только после отдельного явного подтверждения владельца.

### 11.6. Выполненные проверки

```bash
make md-links                                        # All internal links valid
php vendor/bin/todo-md validate TASK-research-paseo   # 0 error(s), 0 warning(s)
vendor/bin/validate-language                         # новых предупреждений нет (20 исторических в docs/releases)
```

PHPUnit/Psalm не запускались: изменение строго документационное (исключение 1 из AGENTS.md). Во время сверки обращался к первоисточникам: GitHub API `getpaseo/paseo` (коммиты, PR #12475), `raw.githubusercontent.com` (`public-docs/supported-providers/index.md`, `public-docs/plugins/index.md`, `packages/workflows/package.json`).

📄 Отчёт: `code-reviewer-backend/2026-12-16_00-54_paseo-research-review.md`
