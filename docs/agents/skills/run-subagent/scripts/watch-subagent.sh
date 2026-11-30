#!/usr/bin/env bash
# CONTRACT: v2
#
# watch-subagent.sh — запуск AI-агента по командному профилю роли с контролем таймаутов по потоку событий.
#
# ЕДИНЫЙ КОНТРАКТ КОМАНДНЫХ ПРОФИЛЕЙ (v2, docs/guide/roles.md):
#   Профиль = ПОЛНАЯ команда (argv-массив в config/chains.yaml) с именованными слотами.
#   Скрипт исполняет команду профиля ДОСЛОВНО, подставляя значения слотов:
#     @system-prompt         — путь к файлу базового системного промпта
#                              (roles.<role>.system_prompt_file или пакетный subagent_system.txt);
#     @append-system-prompt  — путь к файлу роли (--role-file);
#     @user-prompt           — финальный промпт задачи (новый, опциональный).
#   Слот распознаётся в целом элементе argv; допускается подстановка внутри элемента
#   (встроенные значения — TOML codex). Повтор @user-prompt — fail-fast до запуска.
#   Без слота @user-prompt промпт передаётся через stdin (обратная совместимость);
#   со слотом — только в слот (stdin не подаётся).
#   Профиль с любой консольной командой (не только pi/codex) запускается без правок
#   скрипта: для раннеров, отличных от pi/codex, событийного контракта нет — успех
#   определяется по exit-коду процесса после закрытия потока (generic-семантика),
#   форматы text/tools/files недоступны (только raw).
#   DEPRECATED FALLBACK: hard-coded шаблоны pi/codex используются ТОЛЬКО если у роли
#   пустой командный профиль или явный --runner не совпал с исполняемым профиля —
#   с предупреждением в stderr. Явные --model/--provider/--reasoning действуют только
#   в fallback-режиме: в дословном режиме профиль — единственный источник истины.
#
# Использование:
#   ./watch-subagent.sh -s <soft-timeout> --runner <pi|codex> [options] <<'PROMPT'
#   <prompt>
#   PROMPT
#
# Параметры:
#   -s, --soft-timeout   — базовый таймаут в секундах (обязателен). ЦЕЛЕВОЕ время
#                          задачи: по умолчанию превышение soft УБИВАЕТ запуск
#                          (pi крутит turn'ы без лимита — soft это страховка от
#                          сжигания токенов). Env WATCH_SOFT_WARN_ONLY=1 → только
#                          предупреждать, не убивать (для экспериментов).
#   -m, --hard-timeout   — абсолютный максимум в секундах (default: 1800).
#   -t, --stall-timeout  — секунд без событий до признания зависания
#                            (default: 360 для всех раннеров).
#   -o, --output         — формат вывода через запятую: raw, text, tools, files (default: raw).
#   -r, --role-file <file> — путь к файлу описания роли (обязателен).
#   --runner <pi|codex>  — раннер fallback-шаблона (priority: CLI > env RUNNER > role profile > pi).
#                          Дословный режим: совпадает с исполняемым профиля — профиль;
#                          не совпал — команда профиля игнорируется, fallback-шаблон (deprecated).
#   --provider <string>  — провайдер pi, только fallback-режим (priority: CLI > env PROVIDER > role profile).
#   --model <string>     — модель, только fallback-режим (priority: CLI > env MODEL > role profile).
#   --reasoning <string> — reasoning/thinking effort, только fallback-режим (priority: CLI > env REASONING > role profile).
#   --task-id <TASK-*>   — прочитать complexity из файла задачи.
#   --complexity <C0-C5> — явно задать сложность (приоритет над --task-id).
#   Обязателен хотя бы один источник уровня: --task-id или --complexity
#   (если переданы оба, действует --complexity). Запуск без уровня — ошибка
#   (fail-fast): иначе тиры моделей commands_by_complexity не включаются
#   и запуск незаметно уходит на базовый профиль.
#   [prompt text]        — промпт. Если не указан — читается из stdin.
#
# Базовый системный промпт: по умолчанию scripts/subagent_system.txt (рядом со
# скриптом). Если в config/chains.yaml у роли задан roles.<role>.system_prompt_file
# (относительный путь от PROJECT_ROOT, абсолютный — как есть) — используется этот
# файл: единый базовый промпт для skill и PHP-оркестратора. Become-role
# append-промпт не меняется. Файл по ключу, но отсутствующий на диске — ошибка
# запуска (fail-fast), а не тихий откат на дефолт.
#
# Переменные окружения (наблюдаемость):
#   WATCH_LOG_DIR          — каталог run-логов (default: var/log/watch-subagent).
#   WATCH_KEEP_TMP=1       — сохранять TMPDIR (events.ndjson, gaps.tsv, stderr)
#                            ВСЕГДА, даже при успехе (по умолчанию — только при сбое).
#   WATCH_SOFT_WARN_ONLY=1 — soft-timeout только предупреждает, НЕ убивает
#                            (по умолчанию soft-timeout УБИВАЕТ, т.к. pi крутит
#                            turn'ы без лимита и soft — основная защита от сжигания
#                            токенов). Использовать только для экспериментов.
#   WATCH_WATCHER_INTERVAL — интервал опроса фонового watcher в секундах (default: 5).
#                            Watcher = страховка по wall-clock: проверки soft/hard/
#                            stall живут внутри read-цикла и исполняются только
#                            когда read вернул строку. Если read завис (real-pi
#                            edge case, см. зависания 2026-06-18 на pi 0.79.6),
#                            in-loop проверки не исполняются. Watcher не блокирован
#                            в read и терминирует запуск по часам, САМ пишет
#                            RUN SUMMARY + архив events/ (bash trap не сработает,
#                            пока read блокирован) и каждые WATCH_WATCHER_INTERVAL
#                            секунд пишет heartbeat в run-log — диагностическая
#                            улика «основной цикл завис» (растущий stall_gap).
#   WATCH_STALL_RESPECT_LIVENESS=0 — отключить liveness-gate для stall-timeout.
#                            По умолчанию (1) при тишине в потоке процесс НЕ
#                            убивается, если он активен (грузит CPU/IO — например,
#                            ретраит провайдера, ожидание длинного ответа):
#                            watcher ждёт до hard-timeout. Убивает только реально
#                            простаивающий (idle) процесс. Linux-only (/proc).
#   WATCH_CODEX_EPHEMERAL=1 — добавить --ephemeral в codex-запуск. По
#                            умолчанию rollout-журналы сохраняются.
#
# Переменные окружения (наследование от внешней обёртки):
#   RUNNER/PROVIDER/MODEL/REASONING — см. приоритеты выше.
#
# Наблюдаемость: каждый запуск пишет run-log в WATCH_LOG_DIR/<ts>-<runner>-<role>.log
# (RUN START с runner-cmd/timeouts, RUN SUMMARY с reason/duration/event-counts/
# max-gap). Полный текст промпта в run-log не пишется (секреты/объём): в дословном
# режиме элемент argv со слотом @user-prompt маскируется, вместо значения —
# отпечаток (длина + SHA-256). При ненормальном завершении (timeout/stall/
# missing_agent_end/внешний сигнал) TMPDIR архивируется в
# WATCH_LOG_DIR/<run-id>/events/ для постмортема.
#
# ⚠️ ВАЖНО про внешние обёртки (bash `timeout` и т.п.): НЕ оборачивайте запуск в
# внешний timeout МЕНЬШЕ hard-timeout скрипта — скрипт сам корректно завершится
# через свой stall/hard-timeout с правильным reason и архивом. Внешний kill
# раньше времени ловится (reason=external_signal), но теряет детальную причину.
# Если обёртка нужна — ставьте её timeout ≥ hard-timeout + 60с buffer.
#
# Выход:
#   stdout — отфильтрованный вывод (зависит от -o).
#   exit 0 — агент завершился сам (pi: agent_end, codex: turn.completed).
#   exit 1 — агент убит по таймауту или ошибке.

set -euo pipefail

HARD_TIMEOUT=1800
STALL_TIMEOUT=360
SOFT_TIMEOUT=""
WATCHER_INTERVAL="${WATCH_WATCHER_INTERVAL:-5}"
OUTPUT="raw"
ROLE_FILE=""
RUNNER="${RUNNER:-}"
PROVIDER="${PROVIDER:-}"
MODEL="${MODEL:-}"
REASONING="${REASONING:-}"
TASK_ID=""
COMPLEXITY=""
RUNNER_EXPLICIT=false
PROVIDER_EXPLICIT=false
PROVIDER_CLI_EXPLICIT=false
MODEL_EXPLICIT=false
REASONING_EXPLICIT=false
[[ -n "$RUNNER" ]] && RUNNER_EXPLICIT=true
[[ -n "$PROVIDER" ]] && PROVIDER_EXPLICIT=true
[[ -n "$MODEL" ]] && MODEL_EXPLICIT=true
[[ -n "$REASONING" ]] && REASONING_EXPLICIT=true

# Определяем пути относительно расположения скрипта. При установке Composer
# скрипт находится в <проект>/vendor/prikotov/task-orchestrator/...: профили
# ролей и .env.local принадлежат потребляющему проекту, а не пакету.
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PACKAGE_ROOT="$(cd "$SCRIPT_DIR/../../../../.." && pwd)"
VENDOR_DIR="$(cd "$PACKAGE_ROOT/../.." && pwd)"

if [[ -f "$VENDOR_DIR/autoload.php" ]]; then
    PROJECT_ROOT="$(cd "$VENDOR_DIR/.." && pwd)"
    AUTOLOAD_FILE="$VENDOR_DIR/autoload.php"
else
    # Скрипт запущен из checkout пакета, а не из Composer-зависимости.
    PROJECT_ROOT="$PACKAGE_ROOT"
    AUTOLOAD_FILE="$PROJECT_ROOT/vendor/autoload.php"
fi

# Дефолт: упакованный упрощённый промпт рядом со скриптом. Переопределяется
# roles.<role>.system_prompt_file из chains.yaml (см. apply_role_profile_defaults).
SYSTEM_PROMPT_FILE="$SCRIPT_DIR/subagent_system.txt"
CHAINS_CONFIG="${CHAINS_CONFIG:-$PROJECT_ROOT/config/chains.yaml}"

# Подгружаем .env.local проекта, если есть: codex требует HTTPS-прокси для обхода
# Cloudflare IP-block на chatgpt.com (CODEX_HTTP_PROXY в .env.local). Без этого
# codex падает с 403. Секреты из .env.local попадают только в окружение процесса
# и не выводятся скриптом. См. чек-лист в AGENTS.md «Запуск codex».
ENV_LOCAL="$PROJECT_ROOT/.env.local"
if [[ -f "$ENV_LOCAL" ]]; then
    set -a
    # shellcheck disable=SC1090
    . "$ENV_LOCAL"
    set +a
fi

while [[ $# -gt 0 ]]; do
    case "$1" in
        -s|--soft-timeout)  SOFT_TIMEOUT="$2"; shift 2 ;;
        -m|--hard-timeout)  HARD_TIMEOUT="$2"; shift 2 ;;
        -t|--stall-timeout) STALL_TIMEOUT="$2"; shift 2 ;;
        -o|--output)        OUTPUT="$2"; shift 2 ;;
        -r|--role-file)     ROLE_FILE="$2"; shift 2 ;;
        --runner)           RUNNER="$2"; RUNNER_EXPLICIT=true; shift 2 ;;
        --provider)         PROVIDER="$2"; PROVIDER_EXPLICIT=true; PROVIDER_CLI_EXPLICIT=true; shift 2 ;;
        --model)            MODEL="$2"; MODEL_EXPLICIT=true; shift 2 ;;
        --reasoning)        REASONING="$2"; REASONING_EXPLICIT=true; shift 2 ;;
        --task-id)          TASK_ID="$2"; shift 2 ;;
        --complexity)       COMPLEXITY="$2"; shift 2 ;;
        -h|--help)
            echo "Использование: $0 -s <soft-timeout> [options] [prompt text]"
            echo "  -s, --soft-timeout   базовый таймаут в секундах (обязателен)"
            echo "  -m, --hard-timeout   абсолютный максимум в секундах (default: 1800)"
            echo "  -t, --stall-timeout  секунд без событий до зависания (default: 360)"
            echo "  -o, --output         формат вывода через запятую: raw, text, tools, files (default: raw)"
            echo "  -r, --role-file <file> путь к файлу описания роли (обязателен)"
            echo "  --runner <pi|codex>  раннер (priority: CLI > env RUNNER > role profile > pi)"
            echo "  --provider <string>  провайдер pi (priority: CLI > env PROVIDER > role profile)"
            echo "  --model <string>     модель (priority: CLI > env MODEL > role profile)"
            echo "  --reasoning <string> reasoning effort (priority: CLI > env REASONING > role profile)"
            echo "  --task-id <TASK-*>   прочитать complexity из файла задачи"
            echo "  --complexity <C0-C5> явно задать сложность (приоритет над --task-id)"
            echo "                       обязателен хотя бы один из --task-id/--complexity"
            echo "  -h, --help           эта справка"
            exit 0
            ;;
        *) break ;;
    esac
done

PROMPT=""
if [[ $# -ge 1 ]]; then
    PROMPT="$*"
elif [[ ! -t 0 ]]; then
    PROMPT=$(cat)
fi

if [[ -z "$SOFT_TIMEOUT" ]]; then
    echo "Ошибка: -s/--soft-timeout обязателен" >&2
    exit 1
fi

if [[ -z "$PROMPT" ]]; then
    echo "Ошибка: промпт не задан" >&2
    exit 1
fi

if [[ -z "$ROLE_FILE" ]]; then
    echo "Ошибка: -r/--role-file обязателен" >&2
    exit 1
fi

if [[ ! -f "$ROLE_FILE" ]]; then
    echo "Ошибка: файл роли не найден: $ROLE_FILE" >&2
    exit 1
fi

# Абсолютный путь к файлу роли: слот @append-system-prompt подставляет ROLE_FILE
# в argv дословно — относительный --role-file зависел бы от рабочей директории
# запуска (O-4 ревью 2026-12-01). PHP-потребитель передаёт путь из prompt_file.
ROLE_FILE="$(cd "$(dirname "$ROLE_FILE")" && pwd)/$(basename "$ROLE_FILE")"

# Обязателен один из параметров --task-id/--complexity: он выбирает командный
# профиль роли (commands_by_complexity в chains.yaml). Fail-fast до старта
# раннера — ноль расхода токенов: без параметров тиры моделей не включаются,
# и запуск незаметно уходит на базовый профиль.
COMPLEXITY_SOURCE=""
if [[ -n "$COMPLEXITY" ]]; then
    if [[ ! "$COMPLEXITY" =~ ^C[0-5]$ ]]; then
        echo "Ошибка: --complexity ожидает значение C0-C5, получено: '$COMPLEXITY'" >&2
        exit 1
    fi
    COMPLEXITY_SOURCE="explicit"
elif [[ -z "$TASK_ID" ]]; then
    echo "Ошибка: не задан уровень сложности. Укажите --task-id <TASK-*> (уровень читается из поля complexity файла задачи) или --complexity <C0-C5> (для запуска без файла задачи)." >&2
    exit 1
else
    COMPLEXITY_SOURCE="task-file"
fi

derive_role_name() {
    local role_file="$1"
    local file_name role_name
    file_name="$(basename "$role_file")"
    role_name="${file_name%.md}"
    role_name="${role_name%.[a-z][a-z]}"
    echo "$role_name"
}

load_role_profile() {
    local role_name="$1"

    [[ -f "$CHAINS_CONFIG" ]] || return 0
    command -v php >/dev/null 2>&1 || return 0

    ROLE_PROFILE_AUTOLOAD="$AUTOLOAD_FILE" \
    ROLE_PROFILE_CONFIG="$CHAINS_CONFIG" \
    ROLE_PROFILE_NAME="$role_name" \
    ROLE_PROFILE_PROJECT_ROOT="$PROJECT_ROOT" \
    ROLE_PROFILE_TASK_ID="$TASK_ID" \
    ROLE_PROFILE_COMPLEXITY="$COMPLEXITY" \
    php <<'PHP'
<?php

declare(strict_types=1);

$autoload = getenv('ROLE_PROFILE_AUTOLOAD') ?: '';
$configPath = getenv('ROLE_PROFILE_CONFIG') ?: '';
$roleName = getenv('ROLE_PROFILE_NAME') ?: '';
$projectRoot = getenv('ROLE_PROFILE_PROJECT_ROOT') ?: '';
$taskId = getenv('ROLE_PROFILE_TASK_ID') ?: '';
$complexityOption = getenv('ROLE_PROFILE_COMPLEXITY') ?: '';

if ($complexityOption === '' && $taskId === '') {
    // Оборонительный fail-fast: bash-валидация отсекает этот случай раньше,
    // но прямой вызов load_role_profile не должен молча уходить в дефолт.
    fwrite(STDERR, "Complexity is required: pass --complexity C0-C5 or --task-id TASK-*.\n");
    exit(2);
}

if ($autoload === '' || $configPath === '' || $roleName === '' || !is_file($autoload) || !is_file($configPath)) {
    exit(0);
}

require $autoload;

try {
    $config = \Symfony\Component\Yaml\Yaml::parseFile($configPath);
} catch (\Throwable) {
    exit(0);
}

$complexity = 0;
if ($complexityOption !== '') {
    if (preg_match('/^C[0-5]$/', $complexityOption) !== 1) {
        fwrite(STDERR, sprintf('Invalid complexity "%s": expected C0-C5.\n', $complexityOption));
        exit(2);
    }
    $complexity = (int) substr($complexityOption, 1);
} elseif ($taskId !== '') {
    $paths = glob(rtrim($projectRoot, '/') . '/todo/{,done/,backlog/,cancelled/}' . $taskId . '.todo.md', GLOB_BRACE);
    if ($paths === false || count($paths) !== 1) {
        fwrite(STDERR, sprintf('Expected exactly one file for task "%s".\n', $taskId));
        exit(2);
    }
    $content = file_get_contents($paths[0]);
    if ($content === false) {
        fwrite(STDERR, sprintf('Unable to read task "%s".\n', $taskId));
        exit(2);
    }
    if (preg_match('/^complexity:\s*(C[0-5])\s*$/mi', $content, $matches) === 1) {
        $complexity = (int) substr($matches[1], 1);
    } elseif (preg_match('/^complexity:\s*(\S+)\s*$/mi', $content, $matches) === 1) {
        fwrite(STDERR, sprintf('Invalid complexity "%s" in task "%s".\n', $matches[1], $taskId));
        exit(2);
    }
}

$role = $config['roles'][$roleName] ?? [];
$profiles = $config['command_profiles'] ?? [];
$resolveProfile = static function (mixed $command) use ($profiles): array {
    if (is_string($command)) {
        if (!isset($profiles[$command]['command']) || !is_array($profiles[$command]['command'])) {
            throw new \InvalidArgumentException(sprintf('Unknown command profile "%s".', $command));
        }
        return $profiles[$command]['command'];
    }
    return is_array($command) ? $command : [];
};

try {
    $command = $resolveProfile($role['command_profile'] ?? $role['command'] ?? []);
    $commands = $role['commands_by_complexity'] ?? [];
    if ($command !== [] && !isset($commands['C3'])) {
        $commands['C3'] = $command;
    }
    $selected = $command;
    $found = false;
    foreach (range($complexity, 5) as $level) {
        if (isset($commands['C' . $level])) {
            $selected = $resolveProfile($commands['C' . $level]);
            $found = true;
            break;
        }
    }
    if (!$found) {
        for ($level = $complexity - 1; $level >= 0; --$level) {
            if (isset($commands['C' . $level])) {
                $selected = $resolveProfile($commands['C' . $level]);
                break;
            }
        }
    }
    $command = $selected;
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(2);
}

$command = array_map(
    static fn(mixed $value): string => is_scalar($value) ? (string) $value : '',
    array_values($command),
);

$extractOption = static function (array $command, array $options): string {
    foreach ($command as $index => $argument) {
        foreach ($options as $option) {
            if ($argument === $option && isset($command[$index + 1])) {
                return $command[$index + 1];
            }

            $prefix = $option . '=';
            if (str_starts_with($argument, $prefix)) {
                return substr($argument, strlen($prefix));
            }
        }
    }

    return '';
};

$extractRunner = static function (array $command): string {
    $candidate = $command[0] ?? '';
    if ($candidate === '' || str_starts_with($candidate, '-')) {
        return '';
    }

    return basename($candidate);
};

$extractReasoningConfig = static function (string $value): string {
    if (preg_match('/model_reasoning_effort\s*=\s*["\']?([^"\'\s]+)["\']?/', $value, $matches) === 1) {
        return $matches[1];
    }

    return '';
};

$extractReasoning = static function (array $command) use ($extractOption, $extractReasoningConfig): string {
    $reasoning = $extractOption($command, ['--reasoning', '--thinking']);
    if ($reasoning !== '') {
        return trim($reasoning, "\"'");
    }

    foreach ($command as $index => $argument) {
        if ($argument === '-c' && isset($command[$index + 1])) {
            $reasoning = $extractReasoningConfig($command[$index + 1]);
            if ($reasoning !== '') {
                return $reasoning;
            }
        }

        $reasoning = $extractReasoningConfig($argument);
        if ($reasoning !== '') {
            return $reasoning;
        }
    }

    return '';
};

echo $extractRunner($command), "\n";
echo trim($extractOption($command, ['--provider']), "\"'"), "\n";
echo trim($extractOption($command, ['--model']), "\"'"), "\n";
echo $extractReasoning($command), "\n";
// Строка 5: roles.<role>.system_prompt_file (относительный путь от PROJECT_ROOT;
// пусто — использовать упакованный subagent_system.txt).
$systemPromptFile = $role['system_prompt_file'] ?? '';
echo is_string($systemPromptFile) ? $systemPromptFile : '', "\n";
// Строка 6: резолв-уровень сложности C<n> — для строки complexity в RUN START.
echo 'C', $complexity, "\n";
// Строка 7: полная резолвнутая команда профиля (NUL-разделённая, base64) — единый
// контракт v2: скрипт исполняет команду профиля дословно, подставляя слоты
// (@system-prompt, @append-system-prompt, @user-prompt). Пустая строка = профиля нет
// (устаревший fallback-шаблон).
echo base64_encode(implode("\0", $command)), "\n";
PHP
}

apply_role_profile_defaults() {
    local role_name="$1"
    local profile_output profile_runner profile_provider profile_model profile_reasoning profile_system_prompt
    local apply_profile_pair=true
    local resolved_system_prompt
    local profile_command_b64

    profile_output="$(load_role_profile "$role_name")"
    profile_runner="$(sed -n '1p' <<< "$profile_output")"
    profile_provider="$(sed -n '2p' <<< "$profile_output")"
    profile_model="$(sed -n '3p' <<< "$profile_output")"
    profile_reasoning="$(sed -n '4p' <<< "$profile_output")"
    profile_system_prompt="$(sed -n '5p' <<< "$profile_output")"
    # Глобальная (не local): читается в RUN START. Пусто, если конфигурация
    # ролей недоступна (нет chains.yaml/php) — тогда профиль не выбирался.
    PROFILE_COMPLEXITY="$(sed -n '6p' <<< "$profile_output")"

    # Глобальные: резолвнутая команда профиля (строка 7) и её исполняемый файл.
    # Пустой PROFILE_COMMAND = у роли нет командного профиля → fallback-шаблон.
    PROFILE_RUNNER="$profile_runner"
    PROFILE_COMMAND=()
    profile_command_b64="$(sed -n '7p' <<< "$profile_output")"
    if [[ -n "$profile_command_b64" ]]; then
        mapfile -d '' PROFILE_COMMAND < <(printf '%s' "$profile_command_b64" | base64 -d)
        # Сбой base64 -d не прерывает mapfile (process substitution): при ошибке
        # декодирования профиль молча стал бы пустым и запуск ушёл бы в deprecated
        # fallback-шаблон вместо команды роли (O-7 ревью 2026-12-01).
        if [[ ${#PROFILE_COMMAND[@]} -eq 0 ]]; then
            echo "Ошибка: команда профиля роли '$role_name' пуста после декодирования base64 (строка 7 непуста) — проверьте chains.yaml" >&2
            exit 1
        fi
    fi

    # Override базового системного промпта из chains.yaml: единый промпт для
    # skill и PHP-оркестратора. Ключ отсутствует — дефолт (subagent_system.txt);
    # ключ задан, но файла нет — fail-fast, тихий откат скрыл бы неверный промпт.
    if [[ -n "$profile_system_prompt" ]]; then
        if [[ "$profile_system_prompt" == /* ]]; then
            resolved_system_prompt="$profile_system_prompt"
        else
            resolved_system_prompt="$PROJECT_ROOT/$profile_system_prompt"
        fi
        if [[ ! -f "$resolved_system_prompt" ]]; then
            echo "Ошибка: roles.$role_name.system_prompt_file не найден: $resolved_system_prompt" >&2
            exit 1
        fi
        SYSTEM_PROMPT_FILE="$resolved_system_prompt"
    fi

    if [[ "$RUNNER_EXPLICIT" == true && "$RUNNER" != "$profile_runner" ]]; then
        apply_profile_pair=false
    fi

    if [[ "$RUNNER_EXPLICIT" == false && -z "$RUNNER" && -n "$profile_runner" ]]; then
        RUNNER="$profile_runner"
    fi

    if [[ "$apply_profile_pair" == true && "$PROVIDER_EXPLICIT" == false && -z "$PROVIDER" && -n "$profile_provider" ]]; then
        PROVIDER="$profile_provider"
    fi

    if [[ "$apply_profile_pair" == true && "$MODEL_EXPLICIT" == false && -z "$MODEL" && -n "$profile_model" ]]; then
        MODEL="$profile_model"
    fi

    if [[ "$apply_profile_pair" == true && "$REASONING_EXPLICIT" == false && -z "$REASONING" && -n "$profile_reasoning" ]]; then
        REASONING="$profile_reasoning"
    fi
}

ROLE_NAME="$(derive_role_name "$ROLE_FILE")"
apply_role_profile_defaults "$ROLE_NAME"

# ============================================================================
# Выбор режима исполнения: дословный профиль или deprecated fallback-шаблон
# ============================================================================
# Дословный режим: у роли есть командный профиль И явный --runner не указан
# ИЛИ совпадает с исполняемым профиля. Иначе — fallback-шаблон pi/codex
# (deprecated; совместимость с ролями без профиля).
PROFILE_VERBATIM=false
PROFILE_HAS_USER_PROMPT_SLOT=false
# Индекс элемента RUNNER_CMD с подставленным промптом (слот @user-prompt);
# -1 — слота нет. Используется для маскирования промпта в run-log (CR-4).
USER_PROMPT_ARG_INDEX=-1
if [[ ${#PROFILE_COMMAND[@]} -gt 0 ]]; then
    if [[ "$RUNNER_EXPLICIT" == false || "$RUNNER" == "$PROFILE_RUNNER" ]]; then
        PROFILE_VERBATIM=true
        RUNNER="$PROFILE_RUNNER"
    fi
fi

if [[ "$PROFILE_VERBATIM" == true ]]; then
    # Слот @user-prompt: подсчёт ВХОЖДЕНИЙ, не элементов (подстановка внутри
    # элемента тоже считается; два слота в одном элементе — тоже дубль: промпт
    # был бы подставлен дважды — O-1 ревью 2026-12-01).
    user_prompt_slot_count=0
    for profile_arg in "${PROFILE_COMMAND[@]}"; do
        slot_scan="$profile_arg"
        while [[ "$slot_scan" == *'@user-prompt'* ]]; do
            user_prompt_slot_count=$((user_prompt_slot_count + 1))
            slot_scan="${slot_scan#*@user-prompt}"
        done
    done
    if (( user_prompt_slot_count > 1 )); then
        echo "Ошибка: слот @user-prompt встречается в командном профиле роли '$ROLE_NAME' более одного раза ($user_prompt_slot_count)" >&2
        exit 1
    fi
    if (( user_prompt_slot_count == 1 )); then
        PROFILE_HAS_USER_PROMPT_SLOT=true
    fi

    # Явные переопределения модели/провайдера/reasoning в дословном режиме
    # игнорируются: профиль — единственный источник истины (contract v2).
    if [[ "$MODEL_EXPLICIT" == true || "$PROVIDER_EXPLICIT" == true || "$REASONING_EXPLICIT" == true ]]; then
        echo "Предупреждение: профиль роли '$ROLE_NAME' исполняется дословно — --model/--provider/--reasoning игнорируются; измените командный профиль" >&2
    fi

    # Валидатор профиля (Should Have): pi без машиночитаемых флагов --mode json -p
    # даёт пустой поток (класс дефекта host TasK 21.11.2026). Некритично: запуск продолжается.
    # Пара --mode json распознаётся в обеих формах — раздельные элементы и
    # встроенная --mode=json (CR-6 ревью 2026-12-01: equals-форма валидна,
    # ложный warning приучает игнорировать предупреждения).
    if [[ "$(basename "${PROFILE_COMMAND[0]}")" == "pi" ]]; then
        pi_mode_json=false
        pi_prev_arg=""
        for profile_arg in "${PROFILE_COMMAND[@]}"; do
            if [[ "$profile_arg" == "--mode=json" ]]; then
                pi_mode_json=true
            elif [[ "$profile_arg" == "json" && "$pi_prev_arg" == "--mode" ]]; then
                pi_mode_json=true
            fi
            pi_prev_arg="$profile_arg"
        done
        pi_print_present=false
        for profile_arg in "${PROFILE_COMMAND[@]}"; do
            if [[ "$profile_arg" == "-p" ]]; then
                pi_print_present=true
                break
            fi
        done
        pi_missing_flags=""
        if [[ "$pi_mode_json" == false ]]; then
            pi_missing_flags="--mode json"
        fi
        if [[ "$pi_print_present" == false ]]; then
            pi_missing_flags="${pi_missing_flags:+$pi_missing_flags }-p"
        fi
        if [[ -n "$pi_missing_flags" ]]; then
            echo "Предупреждение: профиль pi роли '$ROLE_NAME' без флагов --mode json -p (отсутствуют: $pi_missing_flags) — pi запустится без потока JSONL, ответ будет пустым; дополните командный профиль" >&2
        fi
    fi
else
    if [[ ${#PROFILE_COMMAND[@]} -eq 0 ]]; then
        if [[ -z "$RUNNER" ]]; then
            RUNNER="pi"
        fi
        echo "Предупреждение: у роли '$ROLE_NAME' пустой командный профиль — используется deprecated fallback-шаблон '$RUNNER'; перенесите флаги в командный профиль роли (contract v2, docs/guide/roles.md)" >&2
    else
        echo "Предупреждение: --runner '$RUNNER' не совпадает с исполняемым командного профиля роли ('$PROFILE_RUNNER') — команда профиля игнорируется, используется deprecated fallback-шаблон '$RUNNER'" >&2
    fi

    case "$RUNNER" in
        pi|codex) ;;
        *)
            echo "Ошибка: неизвестный раннер fallback-шаблона '$RUNNER' (допустимо: pi, codex)" >&2
            exit 1
            ;;
    esac
fi

# --provider применим только к pi-шаблону fallback-режима. В дословном режиме
# профиль — единственный источник истины: значение игнорируется с предупреждением
# (см. выше), ошибка не нужна (verbatim-профиль codex/generic + --provider валиден).
if [[ "$PROFILE_VERBATIM" == false ]]; then
    if [[ "$RUNNER" != "pi" && "$PROVIDER_CLI_EXPLICIT" == true && -n "$PROVIDER" ]]; then
        echo "Ошибка: --provider поддерживается только для раннера pi" >&2
        exit 1
    fi
    if [[ "$RUNNER" != "pi" ]]; then
        PROVIDER=""
    fi
fi

IFS=',' read -ra FORMATS <<< "$OUTPUT"
VALID="raw text tools files"
for fmt in "${FORMATS[@]}"; do
    fmt=$(xargs <<< "$fmt")  # trim
    if ! echo "$VALID" | grep -qw "$fmt"; then
        echo "Ошибка: неизвестный формат вывода '$fmt' (допустимо: raw, text, tools, files)" >&2
        exit 1
    fi
done

has_format() {
    for fmt in "${FORMATS[@]}"; do
        [[ "$(xargs <<< "$fmt")" == "$1" ]] && return 0
    done
    return 1
}

# ============================================================================
# Per-runner: построение команды
# ============================================================================

RUNNER_CMD=()

# Generic-раннер (не pi/codex): событийного контракта нет (неизвестен формат потока);
# успех определяется по exit-коду процесса (см. пост-цикловую обработку EOF).
is_known_event_runner() {
    case "$RUNNER" in
        pi|codex) return 0 ;;
        *) return 1 ;;
    esac
}

build_runner_command() {
    # Дословный режим (contract v2): команда профиля исполняется как есть,
    # подставляются только именованные слоты. Подстановка — в каждый элемент
    # (поддерживает и встроенные значения вида model_instructions_file=@system-prompt).
    if [[ "$PROFILE_VERBATIM" == true ]]; then
        RUNNER_CMD=()
        USER_PROMPT_ARG_INDEX=-1
        local profile_arg slot_index=0 patsub_was_on=0
        # patsub_replacement (bash >= 5.2, включён по умолчанию) разворачивает '&'
        # в replacement как совпавший паттерн, а '\&' — как литеральный '&': промпт
        # «make check && push» молча превращался в мусор при подстановке
        # ${var//slot/value} (CR-1 ревью 2026-12-01). Отключаем опцию на время
        # подстановки слотов и восстанавливаем исходное состояние; на bash < 5.2
        # и при выключенной опции — no-op.
        if shopt -q patsub_replacement 2>/dev/null; then
            patsub_was_on=1
            shopt -u patsub_replacement
        fi
        for profile_arg in "${PROFILE_COMMAND[@]}"; do
            if [[ "$profile_arg" == *'@user-prompt'* ]]; then
                USER_PROMPT_ARG_INDEX=$slot_index
            fi
            profile_arg="${profile_arg//@system-prompt/$SYSTEM_PROMPT_FILE}"
            profile_arg="${profile_arg//@append-system-prompt/$ROLE_FILE}"
            profile_arg="${profile_arg//@user-prompt/$PROMPT}"
            RUNNER_CMD+=("$profile_arg")
            slot_index=$((slot_index + 1))
        done
        if [[ "$patsub_was_on" == 1 ]]; then
            shopt -s patsub_replacement
        fi
        return 0
    fi

    # DEPRECATED FALLBACK (только пустой профиль или явный --runner, не совпавший
    # с профилем): hard-coded шаблоны знают тонкости pi/codex и будут удалены;
    # переносите флаги в командный профиль роли (contract v2, docs/guide/roles.md).
    case "$RUNNER" in
        pi)
            # Собственный упрощённый промпт; схемы инструментов и навыки Pi сохраняются.
            RUNNER_CMD=(pi --mode json -p --system-prompt "$SYSTEM_PROMPT_FILE")
            [[ -n "$PROVIDER" ]] && RUNNER_CMD+=(--provider "$PROVIDER")
            [[ -n "$MODEL" ]] && RUNNER_CMD+=(--model "$MODEL")
            [[ -n "$REASONING" ]] && RUNNER_CMD+=(--thinking "$REASONING")
            RUNNER_CMD+=(--append-system-prompt "Работай от лица роли: $ROLE_NAME. Войди в роль через skill become-role (он доступен как нативный skill и объявит твои skills вместе с файлом роли), затем выполняй задачу.")
            ;;
        codex)
            RUNNER_CMD=(codex exec --json --dangerously-bypass-approvals-and-sandbox --skip-git-repo-check)
            [[ "${WATCH_CODEX_EPHEMERAL:-0}" == "1" ]] && RUNNER_CMD+=(--ephemeral)
            RUNNER_CMD+=(-o "$LAST_MESSAGE_FILE")
            [[ -n "$MODEL" ]] && RUNNER_CMD+=(--model "$MODEL")
            [[ -n "$REASONING" ]] && RUNNER_CMD+=(-c "model_reasoning_effort=$REASONING")
            # codex использует системный промпт через instructions
            RUNNER_CMD+=(-c "model_instructions_file=$SYSTEM_PROMPT_FILE")
            RUNNER_CMD+=(-c "additional_instructions=Работай от лица роли: $ROLE_NAME. Войди в роль через skill become-role (он доступен как нативный skill и объявит твои skills вместе с файлом роли), затем выполняй задачу.")
            ;;
    esac
}

apply_proxy_env_defaults() {
    # Приоритет прокси: CODEX_HTTP_PROXY (для codex, обход Cloudflare IP-block)
    # выше ALL_PROXY/all_proxy. Значение загружается из .env.local выше (source).
    local proxy="${CODEX_HTTP_PROXY:-${ALL_PROXY:-${all_proxy:-}}}"

    if [[ -z "$proxy" ]]; then
        return 0
    fi

    export HTTP_PROXY="${HTTP_PROXY:-$proxy}"
    export HTTPS_PROXY="${HTTPS_PROXY:-$proxy}"
    export http_proxy="${http_proxy:-$proxy}"
    export https_proxy="${https_proxy:-$proxy}"

    # Loopback не должен уходить во внешний прокси — бесспорный дефолт.
    # Прочие локальные хосты и сети (например, внутрисетевой ollama) — настройка
    # проекта-потребителя: переменные NO_PROXY/no_proxy в окружении или .env.local
    # (загружается выше с экспортом); значение окружения имеет приоритет над
    # дефолтом. Скрипт публикуемый — приватных хостов в дефолте быть не должно.
    local default_no_proxy="localhost,127.0.0.1,::1"
    export NO_PROXY="${NO_PROXY:-$default_no_proxy}"
    export no_proxy="${no_proxy:-$default_no_proxy}"
}

# ============================================================================
# Per-runner: фильтрация вывода
# ============================================================================

# --- pi ---

filter_text_pi() {
    jq -r 'select(.type == "message_end" and .message.role == "assistant")
           | .message.content[]
           | select(.type == "text")
           | .text' "$1" 2>/dev/null || true
}

filter_tools_pi() {
    jq -c 'select(.type == "tool_execution_start")
           | {toolName, args}' "$1" 2>/dev/null || true
}

filter_files_pi() {
    jq -c 'select(.type == "tool_execution_start"
                  and (.toolName == "edit" or .toolName == "write"))
           | {toolName, args}' "$1" 2>/dev/null || true
}

# --- codex ---

filter_text_codex() {
    jq -Rrn '
        def item_text($item):
            if (($item.type // "") != "agent_message") then
                ""
            elif (($item.text // "") != "") then
                $item.text
            elif (($item.content // null) | type) == "array" then
                [$item.content[]? | select(type == "object" and (.type // "") == "text") | (.text // "")]
                | join("")
            elif (($item.content // null) | type) == "string" then
                $item.content
            else
                ""
            end;

        def turn_text($event):
            [($event.turn.items // [])[]? | select((.type // "") == "agent_message") | item_text(.) | select(. != "")]
            | last // "";

        reduce (inputs | fromjson? | select(type == "object")) as $event ({item: "", turn: ""};
            if (($event.type // "") == "item.completed") then
                (item_text($event.item // {}) as $text
                 | if $text != "" and .turn == "" then .item = $text else . end)
            elif (($event.type // "") == "turn.completed") then
                (turn_text($event) as $text
                 | if $text != "" then .turn = $text else . end)
            else
                .
            end
        )
        | if .turn != "" then .turn else .item end' "$1" 2>/dev/null || true
}

filter_tools_codex() {
    jq -Rrc 'fromjson?
           | select(type == "object" and .type == "item.completed")
           | .item as $item
           | select(($item.type // "") | test("tool|function_call|custom_tool_call|local_shell_call|command_execution"))
           | {
               toolName: ($item.name // $item.call_type // $item.type),
               args: ($item.arguments // $item.input // $item)
             }' "$1" 2>/dev/null || true
}

filter_files_codex() {
    jq -Rrc 'fromjson?
           | select(type == "object" and .type == "item.completed")
           | .item as $item
           | select(($item.type // "") | test("tool|function_call|custom_tool_call|local_shell_call|command_execution"))
           | {
               toolName: ($item.name // $item.call_type // $item.type),
               args: ($item.arguments // $item.input // $item)
             }
           | select((((.toolName | tostring) + " " + (.args | tostring)) | test("apply_patch|edit|write|file"; "i")))' "$1" 2>/dev/null || true
}

# --- Dispatchers ---

filter_text() {
    case "$RUNNER" in
        pi)    filter_text_pi "$@" ;;
        codex) filter_text_codex "$@" ;;
    esac
}

filter_tools() {
    case "$RUNNER" in
        pi)    filter_tools_pi "$@" ;;
        codex) filter_tools_codex "$@" ;;
    esac
}

filter_files() {
    case "$RUNNER" in
        pi)    filter_files_pi "$@" ;;
        codex) filter_files_codex "$@" ;;
    esac
}

# ============================================================================
# Подготовка и запуск
# ============================================================================

# --- Наблюдаемость (observability) -----------------------------------------
# Run-log и архив TMPDIR помогают постмортем-анализу зависаний: pi иногда не
# доходит до agent_end на длинных задачах (network stall провайдера, обрыв
# стрима), и без логов невозможно понять, что именно произошло.
# Логи пишутся в var/ (gitignored), контракт CLI не меняется.
LOG_DIR="${WATCH_LOG_DIR:-$PROJECT_ROOT/var/log/watch-subagent}"
RUN_TS=$(date +%Y%m%d_%H%M%S)
RUN_ROLE_SLUG=$(basename "$ROLE_FILE" | sed 's/\.[a-z][a-z]\.md$//' | tr -c '[:alnum:]' '-' | tr -s '-' | sed 's/^-//;s/-$//')
RUN_ID="${RUN_TS}-${RUNNER}-${RUN_ROLE_SLUG}-$$"
# Один запуск = один каталог: run.log и (при сбое) events/ лежат вместе.
# PID в RUN_ID исключает коллизию: два запуска в одну секунду с тем же
# runner+role не перемешают логи/дампы друг друга.
RUN_DIR="$LOG_DIR/${RUN_ID}"
RUN_LOG="$RUN_DIR/run.log"
LAST_MESSAGE_FILE="$RUN_DIR/last_message.txt"
_EXIT_REASON="unknown"
mkdir -p "$RUN_DIR"

log_run() {
    # Best-effort запись в run-log (не падать, если файл недоступен).
    printf '[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" >> "$RUN_LOG" 2>/dev/null || true
}

prompt_fingerprint() {
    # Отпечаток промпта для run-log без утечки содержимого (секреты/объём,
    # CR-4 ревью 2026-12-01): длина + SHA-256 (sha256sum, fallback — shasum).
    local hash
    hash=$(printf '%s' "$PROMPT" | sha256sum 2>/dev/null | awk '{print $1}')
    if [[ -z "$hash" ]]; then
        hash=$(printf '%s' "$PROMPT" | shasum -a 256 2>/dev/null | awk '{print $1}')
    fi
    printf 'bytes=%s sha256=%s' "$(printf '%s' "$PROMPT" | wc -c | xargs)" "${hash:-unavailable}"
}

log_run "=== RUN START ==="
log_run "runner=$RUNNER role=$ROLE_FILE role_slug=$RUN_ROLE_SLUG"
log_run "system_prompt=$SYSTEM_PROMPT_FILE"
log_run "provider=${PROVIDER:-<none>} model=${MODEL:-<none>} reasoning=${REASONING:-<none>}"
log_run "complexity=${PROFILE_COMPLEXITY:-<unresolved>} source=${COMPLEXITY_SOURCE} task_id=${TASK_ID:-<none>}"
log_run "soft_timeout=${SOFT_TIMEOUT}s hard_timeout=${HARD_TIMEOUT}s stall_timeout=${STALL_TIMEOUT}s output=${OUTPUT}"
log_run "effective_hard=${EFFECTIVE_HARD:-<computed-later>}s"
log_run "run_log=$RUN_LOG"
log_run "watch_keep_tmp=${WATCH_KEEP_TMP:-0}"

TMPDIR=$(mktemp -d)
PIPE="$TMPDIR/events.pipe"
OUTFILE="$TMPDIR/events.ndjson"
ERRFILE="$TMPDIR/runner.stderr"
GAPS_FILE="$TMPDIR/gaps.tsv"   # ts<TAB>gap_since_prev_event_s<TAB>event_type — для анализа пауз
# Состояние/маркеры для фонового watcher: watcher читает LAST_EVENT_FILE,
# чтобы считать stall по wall-clock; маркеры гарантируют единственность
# RUN SUMMARY и архива (race между in-loop cleanup и watcher).
LAST_EVENT_FILE="$TMPDIR/last_event"
SUMMARY_MARKER="$TMPDIR/.summary_written"
ARCHIVE_MARKER="$TMPDIR/.archive_done"
mkfifo "$PIPE"

AGENT_PID=""
WATCHER_PID=""
PIPE_DRAIN_PID=""

# Рекурсивно собрать все PID-потомки процесса
_get_descendants() {
    local pid=$1
    local children
    children=$(pgrep -P "$pid" 2>/dev/null || true)
    for child in $children; do
        echo "$child"
        _get_descendants "$child"
    done
}

# Убиваем агент и ВСЕ его дочерние процессы (включая orphaned)
kill_agent_tree() {
    if [[ -n "$AGENT_PID" ]]; then
        # 1. SIGTERM (даём шанс graceful shutdown)
        kill "$AGENT_PID" 2>/dev/null || true
        # 2. Ждём до 3 сек
        local waited=0
        while [[ $waited -lt 3 ]] && kill -0 "$AGENT_PID" 2>/dev/null; do
            sleep 1
            waited=$((waited + 1))
        done
        # 3. Собираем ВСЕХ потомков (pgrep -P рекурсивно)
        local all_pids
        all_pids=$(_get_descendants "$AGENT_PID")
        # 4. SIGKILL всех потомков (младшие → старшие)
        for pid in $(echo "$all_pids" | tac); do
            kill -9 "$pid" 2>/dev/null || true
        done
        # 5. SIGKILL агент
        kill -9 "$AGENT_PID" 2>/dev/null || true
        AGENT_PID=""
    fi
}

wait_agent() {
    local exit_code=0

    if [[ -n "$AGENT_PID" ]]; then
        # После события завершения основной цикл больше не читает FIFO. Осушаем
        # его параллельно с wait, иначе pi может заблокироваться на заполненном
        # буфере. Сценарий зафиксирован в TASK-fix-run-subagent-false-agent-end.
        (
            # O_RDWR не блокируется, если раннер уже закрыл write-end FIFO.
            # FD 3 удерживает локальный write-end до остановки drain.
            exec 3<>"$PIPE"
            exec cat <&3
        ) >> "$OUTFILE" &
        PIPE_DRAIN_PID=$!

        set +e
        wait "$AGENT_PID" 2>/dev/null
        exit_code=$?
        set -e
        AGENT_PID=""

        # После завершения раннера читатель больше не нужен. Не ждём EOF: его
        # может удерживать дочерний процесс раннера с унаследованным stdout.
        # TERM ненадёжен в окне до первого исполнения сабшелла (наследованные обработчики): доказано трейсом и стресс-тестом в TASK-fix-run-subagent-false-agent-end; KILL пережить нельзя.
        # kill может оборвать cat посреди записи: хвостовая строка events.ndjson
        # может быть обрезана, но это косметически и не влияет на функциональность.
        kill -9 "$PIPE_DRAIN_PID" 2>/dev/null || true
        wait "$PIPE_DRAIN_PID" 2>/dev/null || true
        PIPE_DRAIN_PID=""
    fi

    return "$exit_code"
}

print_runner_error() {
    local reason="$1"
    local exit_code="$2"

    echo "{\"type\":\"_watch_error\",\"reason\":\"${reason}\",\"runner\":\"${RUNNER}\",\"exit_code\":${exit_code}}" >&2

    if [[ -s "$ERRFILE" ]]; then
        echo "--- ${RUNNER} stderr (last 80 lines) ---" >&2
        tail -n 80 "$ERRFILE" >&2
    fi
}

is_runner_success_event() {
    local line="$1"

    case "$RUNNER" in
        pi)
            # Подстрочный матч ложноположителен для tool result с текстом
            # agent_end и приводит к дедлоку FIFO (TASK-fix-run-subagent-false-agent-end).
            [[ "$line" == '{"type":"agent_end",'* || "$line" == '{"type":"agent_end"}' ]]
            ;;
        codex)
            jq -Rre 'fromjson? | select(type == "object" and .type == "turn.completed")' <<< "$line" >/dev/null 2>&1
            ;;
        *) return 1 ;;
    esac
}

is_runner_failure_event() {
    local line="$1"

    case "$RUNNER" in
        pi)
            return 1
            ;;
        codex)
            jq -Rre 'fromjson? | select(type == "object" and .type == "turn.failed")' <<< "$line" >/dev/null 2>&1
            ;;
        *) return 1 ;;
    esac
}

outfile_has_success_event() {
    case "$RUNNER" in
        pi)
            grep -qE '^\{"type":"agent_end"(,|\})' "$OUTFILE" 2>/dev/null
            ;;
        codex)
            jq -Rre 'fromjson? | select(type == "object" and .type == "turn.completed")' "$OUTFILE" >/dev/null 2>&1
            ;;
        *) return 1 ;;
    esac
}

outfile_has_failure_event() {
    case "$RUNNER" in
        pi)
            return 1
            ;;
        codex)
            jq -Rre 'fromjson? | select(type == "object" and .type == "turn.failed")' "$OUTFILE" >/dev/null 2>&1
            ;;
        *) return 1 ;;
    esac
}

print_filtered_output() {
    if has_format text; then filter_text "$OUTFILE"; fi
    if has_format tools; then filter_tools "$OUTFILE"; fi
    if has_format files; then filter_files "$OUTFILE"; fi
}

# ----------------------------------------------------------------------------
# Helpers для RUN SUMMARY и архива events/. Вынесены из cleanup(), чтобы их же
# мог вызвать фоновый watcher, когда основной цикл завис в read и trap EXIT
# основного процесса не сработает (bash исполняет traps между builtin'ами, а
# блокированный read их откладывает). Маркеры гарантируют единственность записи
# на запуск (race между cleanup и watcher).
# ----------------------------------------------------------------------------

emit_run_summary() {
    local reason="$1"
    local exit_code="$2"
    local source="${3:-main}"
    local now_epoch end_ts duration

    # Идемпотентность: только одна RUN SUMMARY на запуск.
    [[ -f "$SUMMARY_MARKER" ]] && return 0
    { mkdir -p "$(dirname "$SUMMARY_MARKER")" 2>/dev/null; : > "$SUMMARY_MARKER"; } 2>/dev/null || true

    now_epoch=$(date +%s)
    end_ts=$(date '+%Y-%m-%d %H:%M:%S')
    duration=$((now_epoch - ${START_TIME:-0}))

    log_run "=== RUN SUMMARY ==="
    log_run "ended=$end_ts duration=${duration}s exit_code=$exit_code reason=$reason source=$source"
    log_run "agent_pid_at_exit=${AGENT_PID:-none}"
    if [[ -f "${OUTFILE:-}" ]]; then
        local total agent_end_count last_type
        total=$(wc -l < "$OUTFILE" 2>/dev/null || echo 0)
        agent_end_count=$(grep -cE '^\{"type":"agent_end"(,|\})' "$OUTFILE" 2>/dev/null || true)
        last_type=$(tail -1 "$OUTFILE" 2>/dev/null | jq -r '.type // "?"' 2>/dev/null || echo "?")
        log_run "events_total=$total agent_end_count=$agent_end_count last_event_type=$last_type"
        # head -8 в конвейере — early-closing consumer: на потоке с большим числом
        # уникальных типов uniq -c раздувает вывод за буфер канала, head закрывается
        # раньше sort, sort ловит SIGPIPE и под pipefail обрывает EXIT-trap успешного
        # запуска кодом 141 (TASK-fix-watch-subagent-sigpipe-exit-141). awk читает
        # весь ввод до EOF и не закрывает канал раньше времени.
        log_run "events_by_type: $(jq -r '.type' "$OUTFILE" 2>/dev/null | sort | uniq -c | sort -rn | awk 'NR <= 8' | tr '\n' '|' | sed 's/|$//')"
    fi
    if [[ -f "${GAPS_FILE:-}" ]]; then
        local max_gap gaps_count avg_gap
        gaps_count=$(wc -l < "$GAPS_FILE" 2>/dev/null || echo 0)
        # Максимум одним проходом awk: `awk | sort -rn | head -1` — early-closing
        # consumer, на больших gaps.tsv (>64KB — буфер канала) head закрывает канал
        # после первой строки, sort ловит SIGPIPE, pipefail превращает присваивание
        # в 141 и errexit обрывает EXIT-trap успешного запуска
        # (TASK-fix-watch-subagent-sigpipe-exit-141). Семантика прежняя: пустой
        # файл → пустая строка (${max_gap:-0}), нулевые гэпы → 0.
        max_gap=$(awk -F'\t' '{ gap = $2 + 0; if (gap > max) max = gap } END { if (NR > 0) print max }' "$GAPS_FILE" 2>/dev/null)
        avg_gap=$(awk -F'\t' '{s+=$2; n++} END {if(n>0) printf "%d", s/n; else print 0}' "$GAPS_FILE" 2>/dev/null)
        log_run "gaps_recorded=$gaps_count max_gap=${max_gap:-0}s avg_gap=${avg_gap:-0}s"
    fi
    if [[ "$RUNNER" == "codex" ]]; then
        if [[ "${WATCH_CODEX_EPHEMERAL:-0}" == "1" ]]; then
            log_run "codex_rollout_dir=disabled ephemeral=1 last_message=${LAST_MESSAGE_FILE} last_message_saved=$([[ -f "$LAST_MESSAGE_FILE" ]] && echo yes || echo no)"
        else
            log_run "codex_rollout_dir=~/.codex/sessions ephemeral=0 last_message=${LAST_MESSAGE_FILE} last_message_saved=$([[ -f "$LAST_MESSAGE_FILE" ]] && echo yes || echo no)"
        fi
    fi
    log_run "=== END SUMMARY ==="
}

archive_events() {
    local reason="$1"

    [[ -f "$ARCHIVE_MARKER" ]] && return 0
    { : > "$ARCHIVE_MARKER"; } 2>/dev/null || true

    # Успешные запуски не архивируем (кроме WATCH_KEEP_TMP=1), чтобы не копить
    # гигабайты. run.log уже лежит в RUN_DIR.
    if [[ "$reason" != success_* ]] || [[ "${WATCH_KEEP_TMP:-0}" == "1" ]]; then
        if cp -r "$TMPDIR" "$RUN_DIR/events" 2>/dev/null; then
            log_run "events_archived_to=$RUN_DIR/events"
            echo "[watch-subagent] run archived (reason=$reason): $RUN_DIR/events" >&2
        fi
    fi
}

# Фоновый watcher терминирует зависший запуск по wall-clock. Вызывается
# watcher'ом, когда основной цикл не отдаёт управление (read завис) и его
# trap EXIT не сможет отработать. Watcher сам пишет summary + архив, затем
# убивает дерево агента и основной процесс (SIGTERM → grace → SIGKILL).
watcher_force_exit() {
    local reason="$1"

    emit_run_summary "$reason" 124 watcher
    archive_events "$reason"
    kill_agent_tree

    # Будим основной процесс: SIGTERM может не пробить блокированный read
    # (trap отложен), поэтому после grace даём SIGKILL.
    kill -TERM "$$" 2>/dev/null || true
    local waited=0
    while [[ $waited -lt 2 ]] && kill -0 "$$" 2>/dev/null; do
        sleep 1
        waited=$((waited + 1))
    done
    kill -9 "$$" 2>/dev/null || true
}

# Liveness процесса-агента по CPU/IO. Возвращает 0 (active), если с прошлого
# вызова процесс потребил CPU (ps times суммирует потоки) или сделал IO
# (/proc/<pid>/io: rchar+wchar, включает сетевой IO). Иначе 1 (idle/замер).
# Первый замер инициализирует базу и консервативно считает процесс активным
# (чтобы не убить на старте). Состояние дельты — в глобалах; у watcher'а (subshell)
# и у основного цикла — свои независимые базы.
process_is_active() {
    local pid="${1:-}"
    [[ -n "$pid" ]] || return 0
    kill -0 "$pid" 2>/dev/null || return 1

    local cpu_now=0 io_now=0
    local t
    t=$(ps --no-headers -o times= -p "$pid" 2>/dev/null | tr -d '[:space:]') || true
    if [[ "$t" =~ ^[0-9]+$ ]]; then cpu_now=$t; fi
    if [[ -r "/proc/$pid/io" ]]; then
        local io
        io=$(awk '/^(rchar|wchar):/ { s += $2 } END { print s+0 }' "/proc/$pid/io" 2>/dev/null) || io=0
        if [[ "$io" =~ ^[0-9]+$ ]]; then io_now=$io; fi
    fi

    local prev_cpu="${_LIVENESS_PREV_CPU:-}"
    local prev_io="${_LIVENESS_PREV_IO:-}"
    _LIVENESS_PREV_CPU=$cpu_now
    _LIVENESS_PREV_IO=$io_now

    # Первый замер — базы нет: консервативно active.
    [[ -z "$prev_cpu" ]] && return 0

    if (( cpu_now > prev_cpu )) || (( io_now > prev_io )); then
        return 0
    fi
    return 1
}

# Фоновый watcher: enforce soft/hard/stall по wall-clock + heartbeat-диагностика.
# Запускается отдельным подпроцессом (не блокирован в read) как страховка поверх
# in-loop проверок. Heartbeat в run-log — главная улика «цикл завис»: stall_gap
# растёт, новых событий нет, agent жив.
start_watcher() {
    (
        local w_start="$START_TIME"
        local w_last="$START_TIME"
        local w_now w_elapsed w_stall w_read
        local w_agent_alive

        while true; do
            sleep "$WATCHER_INTERVAL" 2>/dev/null || sleep 5
            w_now=$(date +%s)
            w_read=$(cat "$LAST_EVENT_FILE" 2>/dev/null || echo "$w_start")
            [[ "$w_read" =~ ^[0-9]+$ ]] || w_read="$w_start"
            w_last="$w_read"
            w_elapsed=$((w_now - w_start))
            w_stall=$((w_now - w_last))
            if kill -0 "${AGENT_PID:-}" 2>/dev/null; then w_agent_alive=yes; else w_agent_alive=no; fi

            # Liveness: грузит ли CPU/IO (дельта с прошлого heartbeat). Решает,
            # убивать ли при тишине (idle=завис) или ждать до hard (active=работает).
            w_live="n/a"
            if [[ "$w_agent_alive" == "yes" ]]; then
                if process_is_active "${AGENT_PID:-}"; then w_live=active; else w_live=idle; fi
            fi

            log_run "watcher_heartbeat elapsed=${w_elapsed}s stall_gap=${w_stall}s agent_alive=$w_agent_alive live=$w_live"

            # hard — абсолютный потолок по wall clock
            if [[ $w_elapsed -ge $EFFECTIVE_HARD ]]; then
                log_run "watcher_fired reason=hard_timeout elapsed=${w_elapsed}s limit=${EFFECTIVE_HARD}s"
                watcher_force_exit "hard_timeout"
                exit 0
            fi
            # soft — целевое время (если не warn-only)
            if [[ -n "${SOFT_TIMEOUT:-}" ]] \
               && [[ "${WATCH_SOFT_WARN_ONLY:-0}" != "1" ]] \
               && [[ $w_elapsed -ge $SOFT_TIMEOUT ]]; then
                log_run "watcher_fired reason=soft_timeout elapsed=${w_elapsed}s limit=${SOFT_TIMEOUT}s"
                watcher_force_exit "soft_timeout"
                exit 0
            fi
            # stall — нет событий дольше STALL_TIMEOUT. НЕ убиваем, если процесс
            # активен (работает, но молчит в потоке): ждём до hard-timeout.
            if [[ $w_stall -ge $STALL_TIMEOUT ]]; then
                if [[ "${WATCH_STALL_RESPECT_LIVENESS:-1}" != "1" ]] || [[ "$w_live" != "active" ]]; then
                    log_run "watcher_fired reason=stall stall_gap=${w_stall}s limit=${STALL_TIMEOUT}s live=$w_live"
                    watcher_force_exit "stall"
                    exit 0
                fi
            fi
        done
    ) &
    WATCHER_PID=$!
    log_run "watcher_started pid=$WATCHER_PID interval=${WATCHER_INTERVAL}s"
}

cleanup() {
    local exit_code=$?
    # Сохраняем reason до того, как что-либо затрёт $?.
    local reason="${_EXIT_REASON:-unknown}"

    # Останавливаем watcher, чтобы не сделал двойной работы после нашего exit.
    if [[ -n "${WATCHER_PID:-}" ]]; then
        kill "${WATCHER_PID}" 2>/dev/null || true
        wait "${WATCHER_PID}" 2>/dev/null || true
        WATCHER_PID=""
    fi

    # Сначала освобождаем ресурсы агента.
    kill_agent_tree

    if [[ -n "$PIPE_DRAIN_PID" ]]; then
        kill -9 "$PIPE_DRAIN_PID" 2>/dev/null || true
        wait "$PIPE_DRAIN_PID" 2>/dev/null || true
        PIPE_DRAIN_PID=""
    fi

    # --- Run summary + архив (best-effort, идемпотентно через маркеры) ---
    emit_run_summary "$reason" "$exit_code" main
    archive_events "$reason"

    rm -rf "$TMPDIR"
}
trap cleanup EXIT

# Внешний kill (bash timeout, Ctrl-C, OOM-killer) — фиксируем reason,
# иначе cleanup увидит unknown и нельзя отличить «скрипт сам упал» от «убили снаружи».
trap '_EXIT_REASON="external_signal"; exit 143' TERM
trap '_EXIT_REASON="external_signal"; exit 130' INT

# Формируем команду раннера
build_runner_command
apply_proxy_env_defaults

# Для generic-раннера (не pi/codex) событийные фильтры text/tools/files недоступны:
# формат потока неизвестен, парсить его скрипт не может (contract v2).
if ! is_known_event_runner && [[ "$OUTPUT" != "raw" ]]; then
    echo "Предупреждение: для раннера '$RUNNER' нет событийных фильтров (известны только pi, codex) — формат вывода '$OUTPUT' вернёт пустой результат" >&2
fi

# Запускаем. Со слотом @user-prompt промпт уже в команде — stdin не подаётся,
# иначе раннер с позиционным промптом мог бы получить его дважды.
if [[ "$PROFILE_HAS_USER_PROMPT_SLOT" == true ]]; then
    "${RUNNER_CMD[@]}" </dev/null > "$PIPE" 2> "$ERRFILE" &
else
    "${RUNNER_CMD[@]}" <<< "$PROMPT" > "$PIPE" 2> "$ERRFILE" &
fi
AGENT_PID=$!
log_run "agent_started pid=$AGENT_PID prompt_bytes=$(printf '%s' "$PROMPT" | wc -c)"
log_run "profile_mode=$([[ "$PROFILE_VERBATIM" == true ]] && echo verbatim || echo fallback_template) user_prompt_slot=$([[ "$PROFILE_HAS_USER_PROMPT_SLOT" == true ]] && echo yes || echo no)"
# Полный промпт в run-log не пишется (секреты/объём, CR-4): в дословном режиме
# элемент argv со слотом @user-prompt маскируется, вместо значения — отпечаток.
if [[ "$USER_PROMPT_ARG_INDEX" -ge 0 ]]; then
    runner_cmd_redacted=()
    for cmd_index in "${!RUNNER_CMD[@]}"; do
        if [[ "$cmd_index" -eq "$USER_PROMPT_ARG_INDEX" ]]; then
            runner_cmd_redacted+=("<user-prompt masked>")
        else
            runner_cmd_redacted+=("${RUNNER_CMD[$cmd_index]}")
        fi
    done
    log_run "runner_cmd_redacted: ${runner_cmd_redacted[*]}"
    log_run "prompt_fingerprint: $(prompt_fingerprint)"
else
    log_run "runner_cmd: ${RUNNER_CMD[*]}"
fi

# Вычисляем таймауты: soft — основной, hard — абсолютный потолок
# SOFT_TIMEOUT обязателен, hard не может быть < soft
# Если -m не задан явно, hard = max(soft*2, 1800)
EFFECTIVE_HARD=${HARD_TIMEOUT}
if [[ -n "$SOFT_TIMEOUT" ]]; then
    computed_hard=$((SOFT_TIMEOUT * 2))
    if [[ $computed_hard -gt $EFFECTIVE_HARD ]]; then
        EFFECTIVE_HARD=$computed_hard
    fi
fi

START_TIME=$(date +%s)
last_event_time=$START_TIME
echo "$START_TIME" > "$LAST_EVENT_FILE"
STREAM_RAW=false
has_format raw && STREAM_RAW=true

# Фоновый watcher — страховка по wall-clock поверх in-loop проверок.
# Запускаем после того, как известны START_TIME/EFFECTIVE_HARD/AGENT_PID.
start_watcher

# Внешний цикл переживает stall, если процесс активен: read -t выходит при
# тишине, но если агент работает (CPU/IO), перезапускаем ожидание, а не убиваем.
while true; do
while IFS= read -r -t "$STALL_TIMEOUT" line; do
    echo "$line" >> "$OUTFILE"

    # ⚠️ Без fork в горячем цикле: $(date) и $(jq) на каждой строке давали
    # pipe-backpressure — FIFO переполнялся, pi блокировался на write в stdout
    # и выглядел зависшим (тишина/stderr пуст/0 error-events). EPOCHSECONDS
    # (bash 5+) и builtin-парсинг type — без fork.
    now=${EPOCHSECONDS:-$(printf '%(%s)T' -1)}
    event_gap=$((now - last_event_time))
    event_type="?"
    if [[ "$line" == *'"type":"'* ]]; then
        event_type="${line#*\"type\":\"}"
        event_type="${event_type%%\"*}"
    fi
    # Записываем паузу между событиями для анализа stall'ов (best-effort).
    if [[ -n "${GAPS_FILE:-}" ]]; then
        printf '%s\t%s\t%s\n' "$now" "$event_gap" "$event_type" >> "$GAPS_FILE"
    fi
    last_event_time=$now
    echo "$now" > "$LAST_EVENT_FILE"
    elapsed=$((now - START_TIME))

    # raw — стримим на stdout сразу
    $STREAM_RAW && echo "$line"

    # Агент завершился сам
    if is_runner_success_event "$line"; then
        runner_exit_code=0
        wait_agent || runner_exit_code=$?
        if [[ $runner_exit_code -ne 0 ]]; then
            if [[ "$RUNNER" == "pi" ]]; then
                print_runner_error "runner_failed_after_agent_end" "$runner_exit_code"
            else
                print_runner_error "runner_failed_after_success_event" "$runner_exit_code"
            fi
            _EXIT_REASON="runner_failed_after_agent_end"
            exit 1
        fi

        _EXIT_REASON="success_agent_end"
        print_filtered_output
        exit 0
    fi

    if is_runner_failure_event "$line"; then
        runner_exit_code=0
        wait_agent || runner_exit_code=$?
        print_runner_error "runner_failed_event" "$runner_exit_code"
        _EXIT_REASON="runner_failure_event_instream"
        exit 1
    fi

    # Проверяем soft timeout — целевое время задачи.
    # ПО УМОЛЧАНИЮ УБИВАЕТ: превышение soft = задача застряла/модель зациклилась
    # (pi крутит turn'ы без лимита, см. retro 2026-06-15). Убийство на soft-timeout
    # экономит токены vs ожидание hard-timeout (раньше soft только предупреждал,
    # и pi сжигал токены ещё soft→hard минут).
    # Env WATCH_SOFT_WARN_ONLY=1 возвращает старое поведение (только warning) для
    # экспериментов/длинных задач, где soft — мягкий ориентир.
    if [[ -n "$SOFT_TIMEOUT" ]] && [[ $elapsed -ge $SOFT_TIMEOUT ]]; then
        if [[ "${WATCH_SOFT_WARN_ONLY:-0}" == "1" ]]; then
            if [[ -z "${_SOFT_WARNED:-}" ]]; then
                _SOFT_WARNED=1
                echo '{"type":"_watch_timeout","reason":"soft","elapsed":'${elapsed}',"limit":'${SOFT_TIMEOUT}'}' >&2
            fi
        else
            echo '{"type":"_watch_timeout","reason":"soft","elapsed":'${elapsed}',"limit":'${SOFT_TIMEOUT}'}' >&2
            _EXIT_REASON="soft_timeout"
            exit 1
        fi
    fi

    # Проверяем жёсткий таймаут — УБИВАЕМ
    if [[ $elapsed -ge $EFFECTIVE_HARD ]]; then
        echo '{"type":"_watch_timeout","reason":"hard","elapsed":'${elapsed}',"limit":'${EFFECTIVE_HARD}'}' >&2
        _EXIT_REASON="hard_timeout"
        exit 1
    fi
done < "$PIPE"

    # read вышел по таймауту (тишина) или EOF. При тишине, если процесс активен —
    # не убиваем: логируем и перезапускаем ожидание (ждём до hard-timeout).
    now=$(date +%s)
    elapsed=$((now - last_event_time))
    if [[ $elapsed -ge $STALL_TIMEOUT ]] \
       && [[ "${WATCH_STALL_RESPECT_LIVENESS:-1}" == "1" ]] \
       && kill -0 "${AGENT_PID:-}" 2>/dev/null \
       && process_is_active "$AGENT_PID"; then
        echo '{"type":"_watch_stall_suppressed","reason":"process_active","gap":'${elapsed}',"limit":'${STALL_TIMEOUT}'}' >&2
        continue
    fi
    break
done

# read вернул ошибку — либо stall, либо pipe закрылся
now=$(date +%s)
elapsed=$((now - last_event_time))

if [[ $elapsed -ge $STALL_TIMEOUT ]]; then
    echo '{"type":"_watch_timeout","reason":"stall","stalled":'${elapsed}',"limit":'${STALL_TIMEOUT}'}' >&2
    _EXIT_REASON="stall"
    exit 1
fi

# Generic-раннер (не pi/codex, contract v2): событийного контракта нет —
# успех определяется по exit-коду процесса после закрытия потока.
if ! is_known_event_runner; then
    runner_exit_code=0
    wait_agent || runner_exit_code=$?
    if [[ $runner_exit_code -eq 0 ]]; then
        _EXIT_REASON="success_exit_code"
        print_filtered_output
        exit 0
    fi
    print_runner_error "runner_failed" "$runner_exit_code"
    _EXIT_REASON="runner_failed_exit_code"
    exit 1
fi

# Pipe закрылся без agent_end — считаем запуск некорректным
runner_exit_code=0
wait_agent || runner_exit_code=$?
if [[ $runner_exit_code -ne 0 ]]; then
    print_runner_error "runner_failed" "$runner_exit_code"
    _EXIT_REASON="runner_failed_pipe_closed"
    exit 1
fi

if outfile_has_success_event; then
    _EXIT_REASON="success_outfile"
    print_filtered_output
    exit 0
fi

if outfile_has_failure_event; then
    print_runner_error "runner_failed_event" "$runner_exit_code"
    _EXIT_REASON="runner_failure_event_outfile"
    exit 1
fi

if [[ "$RUNNER" == "pi" ]]; then
    print_runner_error "missing_agent_end" "$runner_exit_code"
else
    print_runner_error "missing_success_event" "$runner_exit_code"
fi
_EXIT_REASON="missing_agent_end"
exit 1
