# Запуск Codex CLI

Инструкция по запуску Codex CLI в проекте task-orchestrator.

## Прокси (обязательно)

Codex CLI требует HTTPS-прокси: без него — `403 Forbidden` на `chatgpt.com` (Cloudflare IP-block по региону). Это не баг codex — нужен только прокси в окружении.

Прокси лежит в `.env.local` (переменная `CODEX_HTTP_PROXY`).

## Через watch-subagent.sh (автоматически)

`watch-subagent.sh` source-ит `.env.local` и выставляет `HTTPS_PROXY`/`HTTP_PROXY` из `CODEX_HTTP_PROXY` для codex-раннера. Вместе с прокси выставляется дефолтный `NO_PROXY` для loopback (`localhost`, `127.0.0.1`, `::1`). Прочие локальные хосты и сети (например, внутрисетевой ollama) задаются в этом же `.env.local` переменными `NO_PROXY`/`no_proxy` — значение окружения имеет приоритет над дефолтом; без него запросы к локальным сервисам уходят во внешний прокси и падают.

## Прямой запуск codex

Вне `watch-subagent.sh`:

```bash
set -a; . ./.env.local; set +a
codex exec --json --skip-git-repo-check -o /tmp/codex-last-message.txt "..."
```

или `export HTTPS_PROXY="$CODEX_HTTP_PROXY" HTTP_PROXY="$CODEX_HTTP_PROXY"` перед вызовом.

Codex-специфика (rollout-журналы в `~/.codex/sessions`, `--ephemeral`, файл последнего
сообщения `-o last_message.txt`) настраивается только внутри командного профиля роли:
профиль — единственный источник истины (contract v2), скрипт codex-флаги не добавляет
(решение владельца 2026-12-01: fallback-шаблон codex с этими гарантиями удалён,
`WATCH_CODEX_EPHEMERAL` больше не читается). Ответ скилла извлекается из потока
JSONL-событий codex (`turn.completed` / `item.completed`) — флаг `-o` для этого не нужен.

Для всех раннеров `watch-subagent.sh` использует stall-порог 360 секунд, а
PHP-раннер — общий idle-порог `AGENT_RUNNER_IDLE_TIMEOUT_SEC=330`. Модели любых
провайдеров могут молчать до ~5 минут в фазе ожидания или восстановления (stream
idle budget), поэтому меньшие общие пороги преждевременно срывают штатные
автоповторы. При необходимости пользователь может задать любое значение `-t`.

## Шум `Reconnecting…` — это нормально

При `CODEX_HTTP_PROXY` со схемой `https://` codex пишет `Reconnecting... Proxy URL scheme not supported` и падает на WebSocket — сразу следует fallback на HTTPS-transport, и запрос проходит. Не ошибка, не воспринимать как сбой.

## Не изобретать обходы

🔴 Запрещено «изобретать» обходы (`HttpsProxyBridge` standalone, PHP-мосты, костыли) для запуска codex вне PHP-раннера. Прокси в env — единственное решение. `HttpsProxyBridge` используется только внутри `CodexAgentRunnerService` (PHP, через `bin/console`), для `watch-subagent.sh` он не нужен.
