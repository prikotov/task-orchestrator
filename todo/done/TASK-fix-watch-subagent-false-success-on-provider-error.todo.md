---
type: fix
created: 2026-12-06 10:32:30 (1796553150)
due: 
started: 2026-12-06 12:46:11 (1796561171)
completed: 2026-12-06 15:16:59 (1796570219)
cancelled: 
value: V2
complexity: C2
priority: P2
cost_plan: 
cost_fact: 
depends_on: 
epic: 
author: Тимлид Алекс (pi@glm-5.4~high)
assignee: Бэкендер Левша (pi)
consultants: []
reviewer: 
approver: 
informed: []
branch: task/watch-subagent-false-success
pr: "#557"
status: done
---

# TASK-fix-watch-subagent-false-success-on-provider-error: Ложный успех watch-subagent.sh при отказе провайдера (429) без контента ассистента

## 0. Простое описание (Human Brief)

### Проблема простыми словами (Problem)
- Когда провайдер модели отказывает (например, исчерпана квота — HTTP 429), раннер `pi` завершает ход с ошибкой и без ответа, но скрипт запуска сабагентов `watch-subagent.sh` видит событие «агент завершился» и сообщает **успех** (код выхода 0). Тимлид или оркестратор считает этап пройденным, получает пустой «результат», а настоящая причина видна только в журнале сессии pi.
- Инцидент 2026-12-06: ревью Ревьювера Бэка Пуаро (профиль `qwen-token-plan-individual`) «прошло» за 2 секунды: `exit_code=0 reason=success_agent_end`, в сессии — единственное сообщение ассистента с `stopReason: "error"`, `errorMessage: "429: … insufficient_quota"`, пустым `content` и нулевым `usage`.

### Варианты или путь решения (Solution Sketch)
- В потоке событий pi последнее сообщение ассистента несёт `stopReason == "error"` и `errorMessage`. Скрипт должен считать такое завершение **неуспехом**: ненулевой код выхода, явная причина (например, `agent_error_event`), текст ошибки провайдера — в `run.log` и выводе ошибки.
- Дополнительно классифицировать причину (`provider` / `agent` / `unknown`) по паттернам из README навыка (`429`, `5xx`, quota, overloaded, rate limit, timeout, Connection) и писать её в RUN SUMMARY — это вход для будущих потребителей (автоматический резервный запуск).

### Ожидаемый результат (Expected Result)
- Отказ провайдера завершает запуск с ошибкой и понятной причиной; «пустой успех» больше невозможен.
- Успешный запуск с ответом и ветка `codex` (уже различает `turn.failed`) работают как раньше.

## 1. Концепция и Цель (Concept and Goal)

### История (User Story)
> **User Story:** Как тимлид, запускающий сабагентов через `run-subagent`, я хочу, чтобы отказ провайдера (429/квита/перегрузка) завершал запуск с ошибкой и причиной, а не ложным успехом, чтобы конвейер «реализация → ревью → PR» не считал этап пройденным впустую.

### Цель по SMART (Goal)
- **S (конкретно):** в pi-ветке `watch-subagent.sh` завершение, где последнее сообщение ассистента имеет `stopReason == "error"` или непустой `errorMessage`, трактуется как неуспех запуска (ненулевой exit, явный `_EXIT_REASON`, текст ошибки в `run.log`/выводе); в RUN SUMMARY добавляется `error_class=provider|agent|unknown`.
- **M (измеримо):** тест с фикстурным pi-раннером, воспроизводящим форму потока инцидента, даёт `exit ≠ 0`, ожидаемый reason и `error_class=provider`; существующие успешные сценарии и codex-сценарии (`turn.failed`) — без изменений.
- **A (достижимо):** поток уже разбирается `jq`-фильтрами скрипта; фикстурные раннеры — `WatchSubagentScriptTest::writeFakeRunner()`.
- **R (релевантно):** обязательный предшественник автоматического резервного запуска (TASK-feat-runner-provider-fallback): без обнаружения отказа резерв не запустить.
- **T (ограничено):** один PR.

## 2. Контекст и Границы (Context and Scope)

*   **Где делаем:**
    *   `docs/agents/skills/run-subagent/scripts/watch-subagent.sh` — watch-цикл и итоговая сверка (приблизительно строки 1348–1380: `agent_end` → `_EXIT_REASON="success_agent_end"`; 1457–1483: `missing_agent_end`); прецедент для codex — детект `turn.failed` (строки ~1015, ~1039).
    *   Тесты: `tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php` — прецеденты `failsWhenRunnerClosesPipeWithoutAgentEnd`, `failsWhenRunnerExitsWithNonZeroStatusAndShowsStderr`, `codexRunnerFailsOnTurnFailed`, фикстурный pi-раннер `writeFakeRunner('pi')`.
    *   Документация: `docs/agents/skills/run-subagent/README.md`, раздел «HTTP-ошибки провайдера» (строки ~198–206).
*   **Форма потока инцидента (журнал сессии pi, 2026-12-06):** `{"type":"message","message":{"role":"assistant","content":[],"provider":"…","model":"…","stopReason":"error","errorMessage":"429: {\"code\":\"insufficient_quota\", …}","usage":{"input":0,"output":0,…}}}`, затем `{"type":"agent_end"}`. В `run.log` запуска `20261206_144001-pi-code-reviewer-backend-puaro-2896734`: `events_total=11 agent_end_count=1 … exit_code=0 reason=success_agent_end`.
*   **Границы (Out of Scope):**
    *   Автоматический повтор/резервный запуск на другой профиль — TASK-feat-runner-provider-fallback (зависит от этой задачи).
    *   Контракты событий pi/codex, таймауты, stall-логика, формат вывода профиля (строки 1–8).
    *   Тексты существующих ошибок скрипта и PHP-фрагмента (в т.ч. литеральный `\n` — TASK-techdebt-watch-subagent-literal-newline).

## 3. Требования, MoSCoW (Requirements)
### 🔴 Обязательно (Must Have)
- [x] pi-раннер: если последнее сообщение ассистента в потоке имеет `stopReason == "error"` или непустой `errorMessage`, запуск считается неуспешным: код выхода ≠ 0, `_EXIT_REASON` — явная причина (не `success_*`), например `agent_error_event`; текст ошибки провайдера попадает в `run.log` и в вывод ошибки (с сохранением существующего маскирования секретов).
- [x] В RUN SUMMARY пишется `error_class=provider|agent|unknown`: `429`, `5xx`, `quota`, `overloaded`, `rate limit`, `timeout`, `Connection` → `provider`; иная ошибка ассистента → `agent`; не распознано → `unknown`. Классификация — по тексту `errorMessage`, без обращения к провайдеру.
- [x] Тесты в `WatchSubagentScriptTest`: фикстурный pi-раннер воспроизводит поток инцидента (message_end ассистента с `stopReason: "error"`, пустым `content`, затем `agent_end`) → `exit ≠ 0`, ожидаемый reason, `error_class=provider`, текст 429 присутствует в выводе; контрольный успешный поток — `exit 0` без изменений.
- [x] Codex-ветка (`turn.failed`) и существующие сценарии отказов (`missing_agent_end`, `runner_failed_event`) не меняют поведение; тесты на них зелёные.
- [x] README навыка: раздел «HTTP-ошибки провайдера» описывает, что отказ провайдера теперь виден как неуспех запуска с причиной.

### ⚫ Won't Have (Не будем делать)
- Не вводить автоматический retry/fallback — отдельная задача TASK-feat-runner-provider-fallback.
- Не менять таймауты, stall-логику, контракты событий, формат строк 1–8 профиля.
- Не менять тексты существующих ошибок скрипта и фрагмента.

## 4. План реализации (Implementation Plan)
1. [x] Воспроизвести инцидент фикстурным pi-раннером (тест красный на текущем коде).
2. [x] Детект в watch-цикле/итоговой сверке: jq-фильтр по последнему `message_end` ассистента (`stopReason`, `errorMessage`, `content`).
3. [x] Код выхода, `_EXIT_REASON`, вывод ошибки, `error_class` в RUN SUMMARY.
4. [x] Тесты: инцидент, успешный поток, codex `turn.failed` — без изменений.
5. [x] README навыка; CHANGELOG (Fixed).
6. [x] `make check`.

## 5. Критерии приёмки (Definition of Done)
- [x] Тест с потоком инцидента: `exit ≠ 0`, reason `agent_error_event` (или иной явный, зафиксированный в тесте), `error_class=provider`, текст `429` присутствует в выводе ошибки и `run.log`.
- [x] Существующие тесты `WatchSubagentScriptTest` зелёные без изменений ожиданий.
- [x] `vendor/bin/phpunit` и `vendor/bin/psalm` зелёные; `make check` зелёный.
- [x] README навыка обновлён; в CHANGELOG запись в `Fixed`.

## 6. Самопроверка (Verification)
```bash
vendor/bin/phpunit tests/Integration/Docs/Agents/Skills/RunSubagent/WatchSubagentScriptTest.php
vendor/bin/phpunit
vendor/bin/psalm
make check
```
Реальный провайдер с исчерпанной квотой в тестах не используется — только фикстурный раннер.

## 7. Риски и зависимости (Risks and dependencies)
- **Риск (высокий):** скрипт используется каждым запуском сабагента; ложное срабатывание на успешных потоках (например, `stopReason: "length"` или `stop` с пустым текстом) заблокирует работу. Детект — строго по `stopReason == "error"`/`errorMessage`, не по пустоте текста; контрольные успешные тесты обязательны.
- **Зависимости:** блокирует TASK-feat-runner-provider-fallback (автоматический вариант); связана с TASK-fix-watch-subagent-task-file-complexity-required (тот же фрагмент/скрипт, PR #556 — слить раньше).

## 8. Источники (Sources)
- `var/log/watch-subagent/20261206_144001-pi-code-reviewer-backend-puaro-2896734/run.log` — `exit_code=0 reason=success_agent_end` при отказе провайдера.
- Журнал сессии pi `2026-12-06T07-40-01-426Z_01a24a4b-a610-73e0-ae55-f6118de76fc3.jsonl` — форма сообщения ассистента при 429 (`stopReason: "error"`, `errorMessage`, пустой `content`).
- `docs/agents/reports/system-architect-loki/2026-12-06_14-57_watch-subagent-task-file-default-c3-architectural-review.md` — наблюдение о ложном успехе (одной строкой, вне дельты).
- `docs/agents/skills/run-subagent/scripts/watch-subagent.sh` — строки ~1348–1380, ~1457–1483, ~1015/~1039.
- `docs/agents/skills/run-subagent/README.md` — раздел «HTTP-ошибки провайдера» (~198–206).
- История задачи TASK-fix-watch-subagent-task-file-complexity-required (todo/done/) — запись тимлида о внедрении с `--complexity C0` из-за квоты.

## 9. Комментарии (Comments)
- Задача заведена тимлидом в PR #556 по явному указанию владельца (2026-12-06) как кандидат в техдолг, выявленный в ходе конвейера; приоритет P2 — дефект маскирует отказы провайдера в каждом запуске сабагента.

## История изменений (Change History)
| Дата | Автор | Изменение |
| :--- | :--- | :--- |
| 2026-12-06 10:32:30 (1796553150) | Тимлид Алекс (pi@glm-5.4~high) | Создание задачи |
| 2026-12-06 15:16:59 (1796570219) | Тимлид Алекс (pi@glm-5.4~high) | Задача выполнена: PR #557 (CI зелёный). Цикл: реализация и доработка — Левша; самопроверка; RV-F Пуаро — Change Request (SF-1: тест last-wins) → верификационное ревью апрув; запуск Пуаро на C2 упёрся в 429 insufficient_quota (фикс отработал в бою: exit 1 agent_error_event error_class=provider), ревью перезапущено с --complexity C0; QA Хаус — принято (14 сценариев). NIT-1 (матчинг classify_assistant_error) перенесён в TASK-feat-runner-provider-fallback; запись истории fallback-задачи не добавлена — legacy-формат, TASK-chore-todo-md-legacy-validation. |
