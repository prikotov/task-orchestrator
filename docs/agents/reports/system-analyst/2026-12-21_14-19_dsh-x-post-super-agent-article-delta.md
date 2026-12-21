# X-статья @DeepSeekHarness «Exploring Super-agent Design» — фиксация содержимого и дельта продукта dsh

**Роль:** Аналитик Шерлок (system analyst)
**Дата:** 2026-12-21
**Объект:** X-пост/статья аккаунта [DeepSeek Harness](https://x.com/DeepSeekHarness) (status `2116857257245987236`); дельта репозитория `deepseek-ai/deepseek-harness` относительно снапшота `47f9438` (2026-08-13) и registry-версий npm/PyPI
**Задача:** TASK-research-dsh-x-post (эпик EPIC-research-coding-agents-comparison, этап 1m «Дельта-исследования»)

---

## 1. Метод добычи данных (воспроизводимость)

- Домены `x.com` и `t.co` из рабочего окружения напрямую недоступны; использован HTTPS-прокси из переменной `CODEX_HTTP_PROXY` (`.env.local`). **Значение прокси — секрет: в отчёте не приводится и никуда не записано.**
- Цепочка добычи (все запросы 2026-12-21, интервал 07:12–07:22 UTC — между стартом задачи (`started` 07:12:24 UTC) и записью отчёта; wall-clock 14:12–14:22 +07):
  1. `publish.twitter.com/oembed?url=…status/2116857257245987236` (через прокси, HTTP 200) — тело поста, дата, автор.
  2. Разрешение сокращённой ссылки `https://t.co/gwwIHtyCRQ` (через прокси): ответ 200 с meta-refresh → `https://x.com/i/article/2116829218935857152` (X-статья, article-ID `2116829218935857152`).
  3. Прямая страница статьи и поста через прокси отдаёт только JS-оболочку (`<title>X</title>`, og-метатеги пустые) — текст статьи из HTML недоступен.
  4. Публичные зеркала-читатели **FixTweet** (`api.fxtwitter.com/DeepSeekHarness/status/2116857257245987236`, HTTP 200, 74 КБ JSON) и **VxTwitter** (`api.vxtwitter.com/...`, HTTP 200) — **перекрёстная проверка**: оба вернули идентичные заголовок, дату публикации, тело поста и полное содержимое статьи (143 draft-js-блока). Полный текст статьи взят из JSON FixTweet.
- Продуктовая дельта (GitHub REST API доступен без прокси; запросы 2026-12-21):
  - `repos/deepseek-ai/deepseek-harness` (метаданные), `/releases`, `/tags`, `/compare/47f9438…master`, `/commits?path=packages/<имя>&until=2026-08-16` (проверка существования путей на дату снапшота), `/contents/packages`, `/search/repositories?q=dsh-superagent-prototype`;
  - `raw.githubusercontent.com/.../master/README.md`, `apps/cli/README.md`, `apps/cli/reference/README.md`;
  - `registry.npmjs.org/@deepseek-ai/dsh`, `pypi.org/pypi/deepseek-harness-sdk/json`.

## 2. Пост — первичная фиксация (дословно, с датой)

| Поле | Значение |
|---|---|
| URL поста | https://x.com/DeepSeekHarness/status/2116857257245987236 (ID `2116857257245987236`) |
| Автор | DeepSeek Harness (`@DeepSeekHarness`), био «Everything is a plugin.», ≈93 098 подписчиков (2026-12-21) |
| Опубликован | 2026-11-01 11:37:54 UTC |
| Тело поста | единственная ссылка: `https://t.co/gwwIHtyCRQ` (oEmbed: «\<a href="https://t.co/gwwIHtyCRQ"\>…\</a\>»); перенаправляет на X-статью `https://x.com/i/article/2116829218935857152` |
| Язык поста | `zxx` (без словесного текста) |
| Метрики на 2026-12-21 | ≈13 826 лайков, ≈1 718 репостов, ≈512 ответов, ≈18 227 закладок, ≈3 395 667 просмотров |

- **Тред:** пост **не является ответом** (`replyingTo = null`, `conversationID` = ID самого поста); цепочки ответов автора к нему не обнаружено (оба зеркала). **Pinned-посты аккаунта** через публичные API недоступны (нужна авторизация X) — ограничение зафиксировано; учитывая, что пост содержит всю статью (см. ниже), потери содержания из-за этого нет.
- og-метатеги, на которые опиралась постановка задачи (2026-11-08), при сегодняшнем запросе на HTML-странице не отданы (JS-SPA); тема подтверждена по содержимому статьи из зеркал.

## 3. Статья — полное содержимое (структура и ключевые цитаты)

**Заголовок:** «Exploring Super-agent Design: Towards a More Autonomous Agent System» (Super-agent — «суперагент»: постоянно онлайн агент, ведущий множество задач из единого непрерывного контекста).
**Обложка:** `https://pbs.twimg.com/media/HWCG3p_a4AAGJPI.jpg` (2400×960).
**Объём:** 143 блока статьи, из них 14 atomic (13 media-вложений — диаграммы, текстом не извлекаются); ≈43 150 символов машинного перевода.
**Дисклеймеры (дословно):**

> «The original article is in Chinese. This is a machine translation.»
> «This article discusses architectural ideas. It is not an introduction to existing features of DeepSeek Harness.»

**Разделы (все 9, краткое содержание по блокам):**

1. **Super-agent.** Контекст: модели всё меньше нуждаются в пошаговом контроле, роль человека сдвигается к решениям и sign-off; личные агенты показали «always-online, event-driven» стиль работы. Главный барьер — сессия как единица работы: «A user running several tasks in parallel has to switch between sessions by hand … a person can usually follow only 3 to 5 active sessions at once»; мультизадачность ограничена человеческим вниманием. Определение: «the agent should be one continuous entity that keeps its context across sessions and works on several complex tasks at once … We call this kind of agent and its system architecture a Super-agent». Пример внутреннего инстанса: ведёт одну задачу разработки через IM и GitHub, без @-упоминания сам находит первопричины в групповых чатах и открывает Pull Request'ы на исправление. **Четыре характеристики (дословно): Continuous («Users can interact with it directly where they already work, such as IM chats and GitHub comments, and it always feels like one agent»); Productive («responds quickly and completes several complex tasks in parallel … can take the next instruction before the previous command or task has finished»); Proactive («monitors events in its environment, acts on anything worth handling, and stays quiet otherwise»); Persistent («always online, connects directly to the user's real working environments, and recovers automatically from anomalies»).** «No single ReAct loop can provide all four characteristics at once» — свойства даёт системная архитектура: пять модулей (разделы 2–6).
2. **Two-Level Architecture (Router/Worker).** Трейд-офф непрерывности и пропускной способности: один длинный Router-сеанс (только взаимодействие с человеком и диспетчеризация, может работать без Bash) + изолированные Worker-сеансы с полным набором инструментов; «Sessions should be an implementation detail of the system, not a mental burden on its users». Отличие от Agent Team: Router не декомпозирует задачи; для Router «a lighter model can usually provide both speed and quality». Батчинг Trigger-ов сглаживает нагрузку (раздел 7.2).
3. **Event-Driven Triggers.** Вход системы — не ручные промпты, а полуструктурированные события среды (сообщения чатов, письма, календарь, комментарии ревью, результаты CI). 3.1 — двухступенчатая фильтрация Fast/Slow Path (детерминированный код до LLM, семантические политики — LLM). 3.2 — маршрутизация: Thread как поток событий; подписки Worker'ов на Thread, «pass-through» следующих событий мимо Router (many-to-many); Router видит всё, но решает только новые/холодные случаи. 3.3 — организация контекста: контекстное окно как кэш, операции Inline/Spill, «Chain of Recall» — многошаговое вспоминание по графу ссылок ID объектов. 3.4 — «Acting Ahead» (спекулятивное исполнение): пример политики «silently reproduce and fix» — агент молча воспроизводит баг и готовит фикс, сообщает только при подтверждённом результате.
4. **Full-Duplex Multi-Channel Interaction.** 4.1 — асинхронный ReAct: «replace time-consuming command and tool calls with asynchronous `start()` and `stop()` calls»; **прямое указание на код продукта: «DeepSeek Harness already implements this asynchronous task mechanism, but it is not yet enabled by default.»** 4.2 — нормы по каналам: IM — короткие ответы («a cap of 100 words per reply»), асинхронные каналы (GitHub/email/документы) — структурированные полные тексты.
5. **Separating Compute, State and Environments.** 5.1 — вычисления Agent Loop в stateless-контейнерах, состояние — в базе (агент переживёт сон/офлайн устройства). 5.2 — среды исполнения остаются на машинах пользователей, подключение лёгким демоном: **BYOM (Bring Your Own Machine)**; сравнение с подходом Anthropic «Decoupling the brain from the hands» (у Anthropic — управляемый сервис и песочницы; здесь — личные машины).
6. **Watchdog.** Внешний независимый Control Loop — Watchdog-сеанс по расписанию: живость инфраструктуры + «whether each Worker is making substantive progress or drifting from the overall goal»; через него же можно править поведение системы на ходу.
7. **Preliminary Experiments** (синтетика, «results below are indicative only»). 7.1 — абляция, 4 дизайна × 5 прогонов, ≈300 сообщений (≈20 рабочих запросов): Super-agent — p50 12,4 мин / p95 15,7 мин; single-session с subagent-инструментом: neutral-промпт — ни одного делегирования за 5 прогонов, p95 29,5 мин; delegation-first — делегирование в 4 из 5. Pass-through: время то же, но решений Router на ≈30% больше и cache-read-токенов 31,8M против 23,2M (≈+37%). 7.2 — батчинг Router (реальная модель, mock-Worker'ы): рост потока решаемых Trigger-ов 1→40/мин: средний батч 1,0→2,8, время запроса 2,5→3,9 с, амортизированное время на решение 6,4→1,6 с.
8. **Open Problems.** 8.1 масштабирование двух уровней (шардирование Router, связь Worker'ов, ко-дизайн модели, долгая память); 8.2 UX без сессий (проект-менеджмент, точечное вмешательство); 8.3 границы контекста и A2A (агент-к-агенту) между инстансами; 8.4 безопасность/приватность (компрометация Agent Loop → захват конечных устройств; «The agent therefore needs a way to use credentials without ever seeing them»).
9. **Conclusion.** «Rather than proposing new theory, this design applies classic engineering ideas from computer systems to building agent systems».

**Закрывающие блоки (дословно):**

> «Parts of the design in this article are implemented in dsh-superagent-prototype. This plugin is only a prototype for validating the technical approach, not an official DeepSeek product.»
> «Author & Acknowledgements — This article is based on shared work by the DeepSeek Harness team. Yujia Qiao implemented the system and wrote the article. …» (+ 15 перечисленных имён и „and others“)

**Статус содержания:** это **концепт-манифест** (архитектурное направление), а не анонс возможностей продукта; готовый код в dsh заявлен только для асинхронных задач (и те «not yet enabled by default»), остальное — прототип/направление.

## 4. Продуктовая дельта 47f9438 → master (все данные на 2026-12-21)

| Показатель | Снапшот #22 (2026-08-13/16) | На 2026-12-21 | Источник |
|---|---|---|---|
| GitHub Releases | 0 (developer preview, «no releases») | **50 prerelease-релизов**; первый `dsh-v0.1.0-rc.7` (2026-08-17), последний `dsh-v0.3.0-rc.4` (2026-12-17) | GitHub API `/releases?per_page=100` (50 записей, все `prerelease: true`, draft: false) |
| npm `@deepseek-ai/dsh` | 0.1.0-rc.6 (2026-08-10) | **0.3.0-rc.4** (2026-12-17); 55 версий; dist-tags `latest`/`next` = 0.3.0-rc.4, `alpha` = 0.3.0-alpha.1 | `registry.npmjs.org/@deepseek-ai/dsh` |
| PyPI `deepseek-harness-sdk` | 0.1.0rc6 | **0.3.0rc2** (2026-12-15) | `pypi.org/pypi/deepseek-harness-sdk/json` |
| Коммиты `47f9438…master` | — | **≥10 000** (compare API возвращает потолок 10 000) | GitHub API `/compare` |
| ★ / forks | ≈116,8k / ≈11,4k | **298 077 / 37 564** | GitHub API `/repos` |
| README | «Developer preview … THERE WILL BE COMPATIBILITY-BREAKING CHANGES» | **без изменений** (дословно те же строки) | raw `master/README.md` |
| Каталог `packages/` | sdk, skill, subagent, llm, context/agent-instructions и др. | **61 запись**; новые после снапшота (проверено `commits?path=…&until=2026-08-16` = 0): **`team`** (первый коммит 2026-10-30, история из 72 коммитов не обрезана; AgentTeam — вышел в релизе 0.2.2-rc.2 «SubAgent supports named, multi-level collaboration, while AgentTeam can be enabled per session») и **`connector`** (≤2026-11-17; страница Connectors в 0.3.0). Существовали на снапшоте: `spill`, `jobs`, `schedule`, `session-query` (есть коммиты до 2026-08-16) | GitHub API |

Ключевые фичи релизов за период (из changelog'ов `/releases`): фоновые jobs («Move long commands and workflows into background jobs, show live output in the job panel, and wake their sessions when jobs finish»); управление запланированными задачами по всему Host; Session API подписок («read snapshots and continuously subscribe to Session event logs, execution state, and event-projection data», 0.2.2-alpha.2); resume сессий в TS/Python SDK; worktrees/Change requests; экспериментальный Auto review в headless (0.2.2-alpha.2); Computer Use/cua-mcp; Claude Code и Codex bundles в профилях headless/SDK/ACP (0.2.1); экспериментальный SQLite-бэкенд журнала сессий (JSONL остаётся значением по умолчанию). Фоновые jobs (первое упоминание — `dsh-v0.1.7-rc.1`, 2026-09-23, до статьи) не противоречат оговорке статьи «not yet enabled by default» (2026-11-01): механизм поставляется в релизах, но по умолчанию выключен. Ломающие изменения продолжаются: удаление invariant-плагинов (0.2.1-alpha.1), `session/wait` для кастомных SDK-runtime (0.2.1-alpha.2), миграция `Session.create`/SessionStore/SessionData (0.2.3-alpha.4 → 0.3.0), приоритет `engines.dsh` в проверках совместимости плагинов.

Проверка «К6-поверхности» (headless CLI) на master 2026-12-21 — `apps/cli/README.md` + `apps/cli/reference/README.md`: поведение без изменений — «creates one fresh persisted Agent … prints only the final text on stdout, and exits 0 for `completed`, else 1»; JSON/JSONL-флагов вывода в справочнике CLI нет (grep по `--json`, `--format`, `jsonl`, `machine-readable` — пусто).

## 5. Влияние дельты на вердикт #22

| Критерий (методология comparison-отчёта) | Было (#22) | Стало | Обоснование |
|---|---|---|---|
| «Запуск как сабагент» (К6: JSONL stdout) | ⚠️ | ⚠️ без изменений | headless CLI на master по-прежнему печатает только финальный текст; события — в журнале сессии/SDK, не в stdout |
| «Токены и стоимость» (К7) | ⚠️ | ⚠️ без изменений | расчёт $ в релизах не появился |
| «Лицензия» (К10) | ✅ | ✅ без изменений | MIT; репозиторий тот же |
| Preview-фактор (качественный фактор, не критерий-балл) | developer preview без релизов | **developer preview с релизной дисциплиной** | 50 prerelease-релизов, теги, release-ветки, changelog — положительная динамика; статус preview и ломающие изменения сохраняются |
| SDK-поверхность | ✅ 9/10 | ✅ 9/10 подтверждена | resume, подписки на события, `permissionMode` усиливают; до 10/10 не поднимают (К7, preview) |
| Прочие К1–К5, К8–К9 | ✅/⚠️ | точечно не пересматривались | признаков изменений в AGENTS.md/скиллах/провайдерах в changelog'ах нет; полный ресерч не требуется |

**Вывод: вердикт #22 остаётся в силе — ⚠️ Частично подходит (7/10, 26/30; SDK ✅ 9/10). Полный повторный ресерч не нужен.**

## 6. Найденные несостыковки и ограничения

1. **Нумерация критериев в постановке расходится с методологией comparison-отчёта:** постановка говорит «К2 — JSONL stdout» и «preview-статус К10», тогда как в `deepseek-harness-comparison.md` JSON-режим headless — это **К6** («Запуск как сабагент»), К2 — «Промпт агента / роль», а К10 — «Лицензия» (preview — качественный фактор итоговой оценки без балла). В документах дельты использована нумерация методологии, критерии продублированы именами. Формулировки постановки не менялись (зона тимлида).
2. **Устаревший факт в сводной таблице:** стоящее примечание «developer preview без релизов» с 2026-08-17 не соответствует действительности; поправка внесена примечанием-дельтой 2026-12-21 без правки исходной строки (прецедент дельты ZCode от 2026-11-09).
3. **Ограничения добычи:** og-метатеги x.com сегодня пустые (JS-SPA) — содержание подтверждено зеркалами FixTweet/VxTwitter (перекрёстно) и oEmbed; статья — **машинный перевод с китайского** (прямая оговорка в самом тексте); pinned-посты и полная лента аккаунта без авторизации X недоступны; диаграммы статьи (13 media-вложений) текстом не извлекались; полный текст (≈43k символов) в репозиторий не копировался — зафиксированы структура и дословные ключевые цитаты, источник доступен по URL.
4. **Секреты:** значение `CODEX_HTTP_PROXY` в отчёте, документах и логах не приводится.

## 7. Выводы и рекомендации

- Пост — **концепт-манифест** вендора о Super-agent-архитектуре (Router/Worker, Trigger-и, full-duplex, разделение compute/state/сред, Watchdog) с исследовательским прототипом; дельта вердикта #22 — нулевая, строка #22 обновлена маркером «дельта 2026-12-21».
- Watch-list из ресерча #22 остаётся: пересмотр — после первого **не-prerelease** релиза (сейчас 50 prerelease).
- Для продуктового направления «платформа разработки на базе dsh» (референс `zhu1090093659/dsh-trading`): пост и прототип `deepseek-ai/dsh-superagent-prototype` (MIT, ≈25,6k★) — прямое подтверждение, что вендор сам развивает это направление; экосистема портов уже возникает (`aicodewith-team/pi-superagent`, `aicodeking/dsh-superagent-gui`, `saltapp/dsh-superagent-prototype-cn`). Материал передан для постановки направления — решение за владельцем (задачу не создавал, согласно границам задачи).

## 8. Self-review (2026-12-21)

Self-review изменённой партии (ветка `task/research-coding-agents-batch`, без коммита). Перепроверено живыми запросами 2026-12-21 ~14:25 +07 (07:25 UTC):

- **Факты дельты подтверждены повторно:** GitHub — 50 prerelease-релизов (первый `dsh-v0.1.0-rc.7` 2026-08-17, последний `dsh-v0.3.0-rc.4` 2026-12-17), звёзды 298 088 / форки 37 564 (суточный дрейф +11 от записанных утром 298 077 — в пределах точности «на 2026-12-21»); npm `latest`/`next` = 0.3.0-rc.4, `alpha` = 0.3.0-alpha.1, 55 версий; PyPI 0.3.0rc2 (2026-12-15); прототип — MIT, 2026-10-31, 25 646★; `packages/` — 61 запись; `team` — нет коммитов до 2026-08-17, первый 2026-10-30; `connector` — нет до 2026-08-17, есть к 2026-11-17; `spill`/`jobs`/`schedule` (до 2026-08-13) и `session-query` (до 2026-08-14) существовали на снапшоте.
- **Пост перепроверен по FixTweet:** дата 2026-11-01 11:37:54 UTC, заголовок статьи, метрики (лайки 13 828, просмотры 3 395 675, подписчики 93 097 — суточный дрейф в пределах записанных ≈-значений), текст статьи — 143 блока / 43 150 символов, дословно как в разделе 3.
- **Секрет:** значение `CODEX_HTTP_PROXY` grep'ом по всем изменённым файлам не найдено.
- **Исправлено:** окно времени запросов в разделе 1 — было «07:00–07:40 UTC» (не согласуется со стартом задачи 07:12:24 UTC и записью отчёта 07:22 UTC), стало «07:12–07:22 UTC».
- **Статус задачи:** переведён `in_progress` → `review` (`todo-md review`) — результат на проверке до приёмки.
- Проверки после правок: `todo-md validate` 0/0, `make md-links` ✓, `validate-language` — мои файлы вне предупреждений.
