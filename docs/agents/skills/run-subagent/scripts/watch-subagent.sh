#!/usr/bin/env bash
#
# watch-subagent.sh — запуск AI-агента по командному профилю роли с контролем таймаутов по потоку событий.
#
# ЕДИНЫЙ КОНТРАКТ КОМАНДНЫХ ПРОФИЛЕЙ (docs/guide/roles.md):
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
#   ПРОФИЛЬ — ЕДИНЫЙ ИСТОЧНИК ИСТИНЫ: роль без командного профиля — fail-fast
#   ошибка запуска. Значения runner/provider/model/reasoning извлекаются из
#   командного профиля роли. Любой нераспознанный аргумент вида --xxx —
#   fail-fast ошибка запуска; промпт передаётся позиционным аргументом
#   или через stdin.
#   Цепочка резервов роли (fallback.profiles или legacy fallback.command) передаётся
#   в строке 7 резолва версионированным конвертом TO_PROFILE_CHAIN_V1 — восьмистрочный
#   контракт не меняется; на старте исполняется primary (элемент 0), при
#   insufficient_quota диспетчер последовательно активирует резервные элементы.
#
# Использование:
#   ./watch-subagent.sh -s <soft-timeout> [options] <<'PROMPT'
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
#   --task-id <TASK-*>   — прочитать complexity из файла задачи.
#   --complexity <C0-C5> — явно задать сложность (приоритет над --task-id).
#   Обязателен хотя бы один источник уровня: --task-id или --complexity
#   (если переданы оба, действует --complexity). Запуск без уровня — ошибка
#   (fail-fast): иначе тиры моделей commands_by_complexity не включаются
#   и запуск незаметно уходит на базовый профиль.
#   <prompt text>      — задание: позиционным аргументом или через stdin (heredoc).
#                          Аргумент, начинающийся с «--», — ошибка запуска (см. выше);
#                          промпт, начинающийся с «--», передавайте через stdin.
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
#                            С TASK-techdebt-watch-subagent-stall-kill-live-run:
#                            в heartbeat есть поле drain=active|idle (фаза дренажа
#                            wait_agent); в этой фазе stall для ЖИВОГО запуска не
#                            стреляет (см. WATCH_STALL_RESPECT_LIVENESS), страховка —
#                            soft/hard.
#   WATCH_STALL_RESPECT_LIVENESS=0 — отключить liveness-gate для stall-timeout.
#                            По умолчанию (1) при тишине в потоке процесс НЕ
#                            убивается, если он активен (грузит CPU/IO — например,
#                            ретраит провайдера, ожидание длинного ответа)
#                            или заблокирован в ожидании сети (epoll-семейство
#                            в /proc/<pid>/wchan дерева процесса — Mitigation-B;
#                            проверяется только для idle, fork — только в
#                            stall-ветке): watcher ждёт до hard-timeout. Убивает
#                            только реально простаивающий (idle БЕЗ сетевого
#                            признака) процесс. Linux-only (/proc).
#                            Исключения (тот же techdebt): в фазе дренажа wait_agent
#                            (маркер drain_active) stall по умолчанию НЕ убивает и
#                            idle-живой процесс — дренаж может потреблять события
#                            без read-цикла, а ожидание сети/финализации не есть
#                            зависание; маркер живёт до остановки watcher'а
#                            (снимает его finish_agent_attempt) — хвостовое окно
#                            финализации тоже защищено; страховка — soft/hard.
#                            Значение 0 возвращает строгое поведение (убивать по
#                            тишине без исключений).
#                            Дренаж wait_agent построчный: каждая потреблённая
#                            строка обновляет LAST_EVENT_FILE — stall_gap остаётся
#                            честным и в фазе дренажа.
#   WATCH_RETRY_MAX_RETRIES — число ПОВТОРОВ той же команды при временных
#                            отказах провайдера (default: 2, всего попыток — 3).
#                            Повторяются: network_timeout, connection_reset,
#                            rate_limit, server_error, overloaded. НЕ повторяются:
#                            insufficient_quota, access_denied, agent_error,
#                            unknown, отказы процесса раннера и таймеры скрипта
#                            (soft/hard/stall). Исчерпание повторов —
#                            reason=provider_retries_exhausted, БЕЗ перехода на
#                            резерв: он запускается только при insufficient_quota.
#   WATCH_RETRY_INITIAL_DELAY — стартовая пауза повтора в секундах (default: 2);
#                            каждая следующая пауза удваивается (2с → 4с) и
#                            ограничена оставшимся soft/hard-бюджетом запуска.
#                            Оба параметра — канал ТАЙМИНГОВ для тестов,
#                            НЕ env-конфигурация резерва (список резервных команд
#                            — только config/chains.yaml).
#
#   Значения runner/provider/model/reasoning извлекаются из командного профиля
#   роли; окружение их не поставляет.
#
# Наблюдаемость: каждый запуск пишет run-log в WATCH_LOG_DIR/<ts>-<runner>-<role>.log
# (RUN START с runner-cmd/timeouts, RUN SUMMARY с reason/duration/event-counts/
# max-gap). Полный текст промпта в run-log не пишется (секреты/объём): в дословном
# режиме элемент argv со слотом @user-prompt маскируется, вместо значения —
# отпечаток (длина + SHA-256). При ненормальном завершении (timeout/stall/
# missing_agent_end/внешний сигнал) TMPDIR архивируется в
# WATCH_LOG_DIR/<run-id>/events/ для постмортема. Отказ провайдера во время хода
# ассистента (pi: последнее message_end с stopReason:"error"/errorMessage) —
# тоже ненормальное завершение: reason=agent_error_event, error_class
# (provider|agent|unknown) в RUN SUMMARY, текст ошибки — в выводе и run.log.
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
#   exit 1 — агент убит по таймауту, ошибке или повторам провайдера
#            (provider_retries_exhausted).
#
# ПОВТОРЫ ТОЙ ЖЕ КОМАНДЫ (TASK-feat-watch-subagent-transient-retry): при
# классифицированном временном отказе провайдера (error_code из списка повторов)
# команда запускается заново ДО 2 раз (всего 3 попытки) с паузой 2с → 4с.
# Попытки изолированы: свои FIFO/файлы событий, свой watcher и дренаж; команда
# идентична (индекс профиля неизменен); таймеры soft/hard — общие на весь запуск
# от первого START_TIME, stall — новая база liveness на каждую попытку.
# Каждая попытка — строка attempt=<k>/<N> в run.log; повтор — retry_scheduled и
# машинночитаемое _watch_retry (stderr). Финальный _watch_error — только при
# истинном неуспехе запуска. Артефакты предыдущих попыток сохраняются в
# RUN_DIR/attempt-001/ и т.д.; последняя попытка держит корневые имена
# (events/events.ndjson, runner.stderr, gaps.tsv — совместимость стражей архива).

set -euo pipefail

HARD_TIMEOUT=1800
STALL_TIMEOUT=360
SOFT_TIMEOUT=""
WATCHER_INTERVAL="${WATCH_WATCHER_INTERVAL:-5}"
OUTPUT="raw"
ROLE_FILE=""
# Значения runner/provider/model/reasoning извлекаются из командного профиля
# роли. Нераспознанный аргумент вида --xxx — ошибка запуска, а не
# позиционный промпт (защита от тихой порчи промпта).
TASK_ID=""
COMPLEXITY=""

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
        --task-id)          TASK_ID="$2"; shift 2 ;;
        --complexity)       COMPLEXITY="$2"; shift 2 ;;
        -h|--help)
            echo "Использование: $0 -s <soft-timeout> [options] <prompt text>"
            echo "  -s, --soft-timeout   базовый таймаут в секундах (обязателен)"
            echo "  -m, --hard-timeout   абсолютный максимум в секундах (default: 1800)"
            echo "  -t, --stall-timeout  секунд без событий до зависания (default: 360)"
            echo "  -o, --output         формат вывода через запятую: raw, text, tools, files (default: raw)"
            echo "  -r, --role-file <file> путь к файлу описания роли (обязателен)"
            echo "  --task-id <TASK-*>   прочитать complexity из файла задачи"
            echo "  --complexity <C0-C5> явно задать сложность (приоритет над --task-id)"
            echo "                       обязателен хотя бы один из --task-id/--complexity"
            echo "  <prompt text>      задание: позиционным аргументом или через stdin (heredoc);"
            echo "                      аргумент с «--» в начале — ошибка (не промпт)"
            echo "  -h, --help           эта справка"
            echo
            echo "  Значения runner/provider/model/reasoning берутся только из командного"
            echo "  профиля роли (config/chains.yaml); переопределить их из вызова нельзя."
            exit 0
            ;;
        --*)
            # Нераспознанный --xxx — всегда ошибка запуска: в позиционном промпте
            # флаг и его значение молча стали бы текстом задачи. Промпт,
            # начинающийся с «--», передавайте через stdin.
            echo "Ошибка: неизвестный флаг '$1'; значения runner/provider/model/reasoning берутся из командного профиля роли (config/chains.yaml); см. --help" >&2
            exit 1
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
# запуска. PHP-потребитель передаёт путь из prompt_file.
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

    if [[ ! -f "$CHAINS_CONFIG" ]]; then
        echo "Ошибка: конфигурация ролей не найдена: $CHAINS_CONFIG — командный профиль роли '$role_name' недоступен" >&2
        return 1
    fi
    if ! command -v php >/dev/null 2>&1; then
        echo "Ошибка: php недоступен в PATH — невозможно прочитать командный профиль роли '$role_name' из $CHAINS_CONFIG" >&2
        return 1
    fi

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
    // Профиль — единственный источник истины: без него запуск невозможен.
    // Тихий пропуск (бывший exit(0)) уводил запуск в пустой профиль — теперь fail-fast.
    fwrite(STDERR, sprintf('Unable to resolve role profile: autoload="%s" config="%s".' . "\n", $autoload, $configPath));
    exit(2);
}

require $autoload;

try {
    $config = \Symfony\Component\Yaml\Yaml::parseFile($configPath);
} catch (\Throwable $error) {
    fwrite(STDERR, sprintf('Unable to parse "%s": %s' . "\n", $configPath, $error->getMessage()));
    exit(2);
}

// Уровень сложности по умолчанию для файла задачи без поля `complexity` (или
// с пустым полем). Решение владельца (2026-12-06): сабагенты работают
// автономно, без остановки на уточнение уровня, — средний C3 вместо прежнего
// молчаливого C0. Отказ запуска для этого случая не вводится.
// Связь с резолвом команды ниже: базовый command_profile роли регистрируется
// под тиром 'C' . DEFAULT_TASK_COMPLEXITY — один инвариант «файл задачи без
// поля → базовая команда роли» (README: «базовый command_profile соответствует
// C3»). Смена значения константы переносит и тир базовой команды.
const DEFAULT_TASK_COMPLEXITY = 3;

$complexity = DEFAULT_TASK_COMPLEXITY;
$complexitySource = 'default';
if ($complexityOption !== '') {
    if (preg_match('/^C[0-5]$/', $complexityOption) !== 1) {
        fwrite(STDERR, sprintf("Invalid complexity \"%s\": expected C0-C5.\n", $complexityOption));
        exit(2);
    }
    $complexity = (int) substr($complexityOption, 1);
    $complexitySource = 'explicit';
} elseif ($taskId !== '') {
    $paths = glob(rtrim($projectRoot, '/') . '/todo/{,done/,backlog/,cancelled/}' . $taskId . '.todo.md', GLOB_BRACE);
    if ($paths === false || count($paths) !== 1) {
        fwrite(STDERR, sprintf("Expected exactly one file for task \"%s\".\n", $taskId));
        exit(2);
    }
    $content = file_get_contents($paths[0]);
    if ($content === false) {
        fwrite(STDERR, sprintf("Unable to read task \"%s\".\n", $taskId));
        exit(2);
    }
    // Контракт парсинга (2026-12-15, TASK-fix-complexity-input-contract): поле
    // complexity читается только из YAML front matter — блока от первой строки
    // --- до следующей строки --- (строки в теле документа игнорируются), BOM
    // в начале файла игнорируется, значение — строго верхний регистр C0–C5
    // (`c2` — отказ). Оба шаблона line-safe и дословно совпадают с эталонным
    // парсером PHP-команд TaskComplexityResolverService::fromTaskFile(), как и
    // извлечение блока (алгоритм Parser::parseFrontMatter()/removeBom():
    // разделители — строки, обрезанные trim() до ---; склейка строк через \n).
    // Классы [ \t] и \r? не пересекают границу строки. Следствия (симметричны
    // для обоих шаблонов): пустое поле приравнено к отсутствующему — прежний
    // `Invalid complexity "---"` за разделителем front matter исчез, а значение
    // на следующей строке за пустым полем больше не читается (раньше `\s*`
    // первого шаблона принимало `C2` со следующей строки как task-file, а `abc`
    // в том же углу давало отказ) — в обоих углах остаёмся на
    // DEFAULT_TASK_COMPLEXITY, источник — default. Невалидное непустое значение
    // в строке поля front matter — прежний отказ; поле только в теле —
    // умолчание (не читается).
    $extractFrontMatter = static function (string $content): ?string {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        $lines = preg_split('/\r\n|\r|\n/', $content);
        if ($lines === false || $lines === [] || trim($lines[0]) !== '---') {
            return null;
        }
        $lineCount = count($lines);
        for ($i = 1; $i < $lineCount; ++$i) {
            if (trim($lines[$i]) === '---') {
                return implode("\n", array_slice($lines, 1, $i - 1));
            }
        }
        return null;
    };
    $frontMatter = $extractFrontMatter($content) ?? '';
    if (preg_match('/^complexity:[ \t]*(C[0-5])[ \t]*\r?$/m', $frontMatter, $matches) === 1) {
        $complexity = (int) substr($matches[1], 1);
        $complexitySource = 'task-file';
    } elseif (preg_match('/^complexity:[ \t]*(\S+)[ \t]*\r?$/m', $frontMatter, $matches) === 1) {
        fwrite(STDERR, sprintf("Invalid complexity \"%s\" in task \"%s\".\n", $matches[1], $taskId));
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
    $primarySource = $role['command_profile'] ?? $role['command'] ?? [];
    $command = $resolveProfile($primarySource);
    // Имя primary-профиля для конверта цепочки (строка 7 с резервом): имя из
    // command_profile/commands_by_complexity, '' — для inline-команды (имени
    // нет). Выбор тира сложности меняет primary, но не переставляет резерв:
    // fallback-список — уровень роли, общий для всех тиров C0–C5.
    $selectedName = is_string($primarySource) ? $primarySource : '';
    $commands = $role['commands_by_complexity'] ?? [];
    // Базовый профиль роли = команда уровня умолчания: ключ производный от
    // DEFAULT_TASK_COMPLEXITY (см. выше), не самостоятельная литера «C3» —
    // константа и маппинг не могут разойтись незаметно.
    if ($command !== [] && !isset($commands['C' . DEFAULT_TASK_COMPLEXITY])) {
        $commands['C' . DEFAULT_TASK_COMPLEXITY] = $command;
    }
    $selected = $command;
    $found = false;
    foreach (range($complexity, 5) as $level) {
        if (isset($commands['C' . $level])) {
            $levelCommand = $commands['C' . $level];
            $selected = $resolveProfile($levelCommand);
            // Имя профиля уровня: строковое значение поля — имя профиля;
            // inline-массив — имени нет (''), кроме baseline-ключа
            // 'C'.DEFAULT_TASK_COMPLEXITY, хранящего резолвнутую команду
            // primary (наследует имя источника primary).
            $selectedName = is_string($levelCommand)
                ? $levelCommand
                : ($levelCommand === $command ? $selectedName : '');
            $found = true;
            break;
        }
    }
    if (!$found) {
        for ($level = $complexity - 1; $level >= 0; --$level) {
            if (isset($commands['C' . $level])) {
                $levelCommand = $commands['C' . $level];
                $selected = $resolveProfile($levelCommand);
                $selectedName = is_string($levelCommand)
                    ? $levelCommand
                    : ($levelCommand === $command ? $selectedName : '');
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
$primaryCommandKey = implode("\0", $command);

// ============================================================================
// Цепочка резервных профилей (TASK-feat-role-fallback-chain-contract).
// Источник резерва — ровно один: fallback.profiles (упорядоченный список имён
// command_profiles, уровень роли — общий для всех тиров сложности) либо legacy
// fallback.command (singleton-резерв). Одновременное задание — конфликт
// источников → fail-fast. Все нарушения (пустой список, не-строковый элемент,
// дубликат, неизвестное имя, совпадение резерва с выбранной primary или другим
// резервом) отклоняются здесь, до запуска агента. Временные отказы получают
// повторы той же команды, insufficient_quota — переход к следующему элементу;
// прочие отказы эскалируются без повтора и резерва.
// ============================================================================
$fallbackChain = [];
$fallbackSection = $role['fallback'] ?? null;
if (is_array($fallbackSection)) {
    $hasLegacyFallback = array_key_exists('command', $fallbackSection);
    $hasFallbackProfiles = array_key_exists('profiles', $fallbackSection);

    if ($hasLegacyFallback && $hasFallbackProfiles) {
        fwrite(STDERR, sprintf('Role "%s": fallback cannot define both "command" (legacy singleton) and "profiles" (chain); pass exactly one reserve source.' . "\n", $roleName));
        exit(2);
    }

    $fallbackEntries = [];
    if ($hasFallbackProfiles) {
        $fallbackNames = $fallbackSection['profiles'];
        if (!is_array($fallbackNames) || $fallbackNames === []) {
            fwrite(STDERR, sprintf('Role "%s": fallback.profiles must be a non-empty ordered list of command profile names.' . "\n", $roleName));
            exit(2);
        }
        $seenFallbackNames = [];
        foreach (array_values($fallbackNames) as $fallbackIndex => $fallbackName) {
            if (!is_string($fallbackName)) {
                fwrite(STDERR, sprintf('Role "%s": fallback.profiles[%d] must be a command profile name, %s given.' . "\n", $roleName, $fallbackIndex, get_debug_type($fallbackName)));
                exit(2);
            }
            if (isset($seenFallbackNames[$fallbackName])) {
                fwrite(STDERR, sprintf('Role "%s": fallback.profiles contains duplicate command profile "%s".' . "\n", $roleName, $fallbackName));
                exit(2);
            }
            $seenFallbackNames[$fallbackName] = true;
            if (!isset($profiles[$fallbackName]['command']) || !is_array($profiles[$fallbackName]['command'])) {
                fwrite(STDERR, sprintf('Unknown command profile "%s" for role "%s" in fallback.profiles.' . "\n", $fallbackName, $roleName));
                exit(2);
            }
            $fallbackEntries[] = ['name' => $fallbackName, 'command' => $profiles[$fallbackName]['command']];
        }
    } elseif ($hasLegacyFallback) {
        $legacyCommand = $fallbackSection['command'];
        // Снисходительное поведение legacy (симметрично YamlRoleConfigMapper):
        // пустой или немассивный fallback.command — резерв не задан.
        if (is_array($legacyCommand) && $legacyCommand !== []) {
            $fallbackEntries[] = ['name' => '', 'command' => array_values($legacyCommand)];
        }
    }

    $seenFallbackCommands = [];
    foreach ($fallbackEntries as $fallbackEntry) {
        $normalizedFallback = array_map(
            static fn(mixed $value): string => is_scalar($value) ? (string) $value : '',
            array_values($fallbackEntry['command']),
        );
        $fallbackKey = implode("\0", $normalizedFallback);
        if ($fallbackKey === $primaryCommandKey) {
            fwrite(STDERR, sprintf(
                'Role "%s": fallback "%s" resolves to the same command as the selected primary profile — remove the duplicate reserve.' . "\n",
                $roleName,
                $fallbackEntry['name'] === '' ? 'command (legacy singleton)' : $fallbackEntry['name'],
            ));
            exit(2);
        }
        if (isset($seenFallbackCommands[$fallbackKey])) {
            fwrite(STDERR, sprintf(
                'Role "%s": fallback "%s" resolves to the same command as an earlier reserve in the chain — remove the duplicate reserve.' . "\n",
                $roleName,
                $fallbackEntry['name'] === '' ? 'command (legacy singleton)' : $fallbackEntry['name'],
            ));
            exit(2);
        }
        $seenFallbackCommands[$fallbackKey] = true;
        $fallbackChain[] = ['name' => $fallbackEntry['name'], 'command' => $normalizedFallback];
    }
}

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

// Конверт цепочки (строка 7 с резервом): метаданные элемента вычисляются теми
// же извлечениями, что строки 1–4 primary — метаданные перехода берутся из
// элемента конверта, строки 1–8 повторно не запрашиваются.
// TOCTOU-семантика цепочки: резолв выполняется ОДИН РАЗ на старте запуска —
// конверт фиксирует состояние config/chains.yaml на момент запуска; повторный
// резолв альтернативы в момент перехода не выполняется: диспетчер повторов и
// резерва потребляет зафиксированный элемент конверта.
// Смена chains.yaml между попытками допустима: новый конфиг подхватит только
// следующий запуск.
$profileChainElement = static function (string $name, array $elementCommand) use ($extractRunner, $extractOption, $extractReasoning): array {
    return [
        'name' => $name,
        'runner' => $extractRunner($elementCommand),
        'provider' => trim($extractOption($elementCommand, ['--provider']), "\"'"),
        'model' => trim($extractOption($elementCommand, ['--model']), "\"'"),
        'reasoning' => $extractReasoning($elementCommand),
        'command_b64' => base64_encode(implode("\0", $elementCommand)),
    ];
};

// ============================================================================
// КОНТРАКТ ВЫВОДА ФРАГМЕНТА: ровно 8 строк, позиционный протокол — bash-сторона
// читает sed -n 'Np' (зеркальный блок-комментарий — в apply_role_profile_defaults):
//   1: runner (basename исполняемого из команды профиля)
//   2: provider (--provider; пусто — не задан)
//   3: model (--model)
//   4: reasoning (--thinking/--reasoning или model_reasoning_effort)
//   5: system_prompt_file (пусто — использовать упакованный subagent_system.txt)
//   6: резолв-уровень C<n>
//   7: без резерва — base64(NUL-разделённая команда профиля), прежний формат
//      байт-в-байт; с резервом — base64("TO_PROFILE_CHAIN_V1:" + JSON-конверт:
//      упорядоченный массив {name, runner, provider, model, reasoning,
//      command_b64} (command_b64 — base64 команды в прежнем NUL-формате),
//      элемент 0 — primary); пусто = профиля нет → fail-fast
//   8: источник уровня explicit|task-file|default; пустой/посторонний → fail-fast
// Строки 1–6 и 8 описывают выбранную primary, как раньше. Изменение числа или
// порядка строк — ломающее изменение контракта: стражи bash-стороны (счёт
// строк, строки 7 и 8) пресекают дрейф до старта раннера.
// ============================================================================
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
// Строка 7: без резерва — прежний формат байт-в-байт (base64 NUL-разделённой
// команды профиля); с резервом — base64 конверта TO_PROFILE_CHAIN_V1 (см.
// блок-комментарий контракта выше). Пустая строка = профиля нет
// → fail-fast на bash-стороне.
if ($fallbackChain === []) {
    echo base64_encode(implode("\0", $command)), "\n";
} else {
    $envelope = [$profileChainElement($selectedName, $command)];
    foreach ($fallbackChain as $fallbackEntry) {
        $envelope[] = $profileChainElement($fallbackEntry['name'], $fallbackEntry['command']);
    }
    $envelopeJson = json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($envelopeJson === false) {
        fwrite(STDERR, 'Unable to encode TO_PROFILE_CHAIN_V1 envelope: ' . json_last_error_msg() . "\n");
        exit(2);
    }
    echo base64_encode('TO_PROFILE_CHAIN_V1:' . $envelopeJson), "\n";
}
// Строка 8: источник резолв-уровня (explicit|task-file|default) — bash-обвязка
// читает её в COMPLEXITY_SOURCE для строки source= в RUN START. Только фрагмент
// различает «поле в файле задачи» и «уровень по умолчанию C3»: bash-валидация
// знает лишь explicit/task-file.
echo $complexitySource, "\n";
PHP
}

# ============================================================================
# Конверт цепочки профилей (строка 7 при настроенном резерве):
# TO_PROFILE_CHAIN_V1:{json} — упорядоченный массив элементов
# {name, runner, provider, model, reasoning, command_b64}, элемент 0 — primary.
# Строка 7 БЕЗ резерва — прежний NUL-формат (см. блок-комментарий в
# load_role_profile). Конверт здесь только разбирается, и на старте выбирается
# элемент 0 (primary); диспетчер повторов и резерва использует остальные элементы
# при классифицированных отказах.
# ============================================================================

# Разбор конверта: глобальные выходы PROFILE_CHAIN (JSON-массив элементов, без
# префикса версии) и PROFILE_CHAIN_LENGTH. Повреждённый JSON, не-массив,
# пустой список или элемент без строкового command_b64 — fail-fast:
# молчаливый переход на пустой профиль скрыл бы неверный запуск.
parse_profile_chain() {
    local role_name="$1"
    local envelope_json="$2"

    if ! printf '%s' "$envelope_json" | jq -e 'type == "array" and length > 0' >/dev/null 2>&1; then
        echo "Ошибка: повреждённый конверт цепочки профилей роли '$role_name' (TO_PROFILE_CHAIN_V1): строка 7 не разбирается как непустой JSON-массив — проверьте chains.yaml и версию watch-subagent.sh" >&2
        exit 1
    fi
    if ! printf '%s' "$envelope_json" | jq -e 'all(.command_b64 != null and (.command_b64 | type == "string"))' >/dev/null 2>&1; then
        echo "Ошибка: повреждённый конверт цепочки профилей роли '$role_name' (TO_PROFILE_CHAIN_V1): элемент без строкового command_b64 — проверьте chains.yaml и версию watch-subagent.sh" >&2
        exit 1
    fi

    PROFILE_CHAIN="$envelope_json"
    PROFILE_CHAIN_LENGTH="$(printf '%s' "$envelope_json" | jq -e 'length')"
}

# Выбор профиля цепочки по индексу (0 — primary): заполняет глобальные
# PROFILE_NAME, PROFILE_RUNNER, PROFILE_PROVIDER, PROFILE_MODEL,
# PROFILE_REASONING и PROFILE_COMMAND из элемента конверта. Повреждённый
# элемент, индекс вне диапазона или пустая команда (нет argv[0]) — fail-fast.
# Вход: PROFILE_CHAIN, PROFILE_CHAIN_LENGTH (см. parse_profile_chain).
select_profile_command() {
    local index="$1"
    local element_b64
    local -a element_meta_fields=()

    if ! [[ "$index" =~ ^[0-9]+$ ]] || (( index >= PROFILE_CHAIN_LENGTH )); then
        echo "Ошибка: индекс профиля цепочки вне диапазона: $index (всего $PROFILE_CHAIN_LENGTH)" >&2
        exit 1
    fi

    element_b64="$(jq -er --argjson idx "$index" '.[$idx].command_b64' <<< "$PROFILE_CHAIN" 2>/dev/null)" || {
        echo "Ошибка: повреждённый конверт цепочки профилей: нет элемента с индексом $index — проверьте chains.yaml и версию watch-subagent.sh" >&2
        exit 1
    }
    if [[ -z "$element_b64" ]]; then
        echo "Ошибка: повреждённый конверт цепочки профилей: пустой command_b64 у элемента с индексом $index — проверьте chains.yaml" >&2
        exit 1
    fi

    # Метаданные элемента (по строке на значение): пустые значения сохраняются
    # как пустые строки (mapfile -t не схлопывает пустые строки, в отличие от
    # read с IFS-табуляцией). Значения — короткие токены профиля без переводов
    # строк (проверено контрактом командных профилей).
    mapfile -t element_meta_fields < <(jq -r --argjson idx "$index" '.[$idx] | [(.name // ""), (.runner // ""), (.provider // ""), (.model // ""), (.reasoning // "")] | .[]' <<< "$PROFILE_CHAIN" 2>/dev/null)
    if (( ${#element_meta_fields[@]} < 5 )); then
        echo "Ошибка: повреждённый конверт цепочки профилей: нет метаданных у элемента с индексом $index — проверьте chains.yaml и версию watch-subagent.sh" >&2
        exit 1
    fi
    PROFILE_NAME="${element_meta_fields[0]}"
    PROFILE_RUNNER="${element_meta_fields[1]}"
    PROFILE_PROVIDER="${element_meta_fields[2]}"
    PROFILE_MODEL="${element_meta_fields[3]}"
    PROFILE_REASONING="${element_meta_fields[4]}"

    # Сбой base64 -d не прерывает mapfile (process substitution) — пустой или
    # урезанный результат ловится проверкой ниже (как в apply_role_profile_defaults).
    PROFILE_COMMAND=()
    mapfile -d '' PROFILE_COMMAND < <(printf '%s' "$element_b64" | base64 -d 2>/dev/null)
    if [[ ${#PROFILE_COMMAND[@]} -eq 0 || -z "${PROFILE_COMMAND[0]:-}" ]]; then
        echo "Ошибка: команда профиля '${PROFILE_NAME:-#'$index'}' цепочки пуста после декодирования base64 (command_b64 элемента $index) — проверьте chains.yaml" >&2
        exit 1
    fi
}

apply_role_profile_defaults() {
    local role_name="$1"
    local profile_output profile_runner profile_provider profile_model profile_reasoning profile_system_prompt
    local resolved_system_prompt
    local profile_command_b64 profile_line_count profile_command_decoded

    profile_output="$(load_role_profile "$role_name")" || exit 1

    # Страж контракта: вывод фрагмента — ровно 8 строк (см. блок-комментарий
    # ниже). Девятая строка или перестановка — дрейф контракта → fail-fast до
    # старта раннера (TASK-feat-role-fallback-chain-contract).
    profile_line_count="$(printf '%s\n' "$profile_output" | wc -l)"
    if [[ "$profile_line_count" != "8" ]]; then
        echo "Ошибка: контракт вывода профиля нарушен — ожидалось ровно 8 строк, получено $profile_line_count; проверьте PHP-фрагмент load_role_profile" >&2
        exit 1
    fi

    # ============================================================================
    # КОНТРАКТ ВЫВОДА ФРАГМЕНТА: ровно 8 строк, позиционный протокол sed -n 'Np'
    # (зеркальный блок-комментарий — в конце PHP-фрагмента load_role_profile):
    #   1 runner | 2 provider | 3 model | 4 reasoning | 5 system_prompt_file
    #   6 резолв-уровень C<n> | 7 base64(NUL-команда профиля) или
    #     base64 конверта TO_PROFILE_CHAIN_V1 (только при настроенном резерве)
    #   8 источник уровня explicit|task-file|default
    # Изменение числа или порядка строк — ломающее изменение контракта: стражи
    # ниже (счёт строк, строка 7 пуста / строка 8 вне словаря) пресекают дрейф
    # до старта раннера.
    # ============================================================================
    profile_runner="$(sed -n '1p' <<< "$profile_output")"
    profile_provider="$(sed -n '2p' <<< "$profile_output")"
    profile_model="$(sed -n '3p' <<< "$profile_output")"
    profile_reasoning="$(sed -n '4p' <<< "$profile_output")"
    profile_system_prompt="$(sed -n '5p' <<< "$profile_output")"
    # Глобальная (не local): читается в RUN START. Пусто, если профиль недоступен —
    # load_role_profile завершится с ошибкой раньше.
    PROFILE_COMPLEXITY="$(sed -n '6p' <<< "$profile_output")"

    # Глобальная (не local): источник резолв-уровня (explicit|task-file|default) —
    # строка 8 вывода фрагмента; перезаписывает предварительную оценку
    # COMPLEXITY_SOURCE из bash-валидации выше: только фрагмент различает
    # «поле в файле задачи» и «уровень по умолчанию C3». Читается в RUN START.
    COMPLEXITY_SOURCE="$(sed -n '8p' <<< "$profile_output")"
    # Страж строки 8: дрейф вывода фрагмента (строку убрали/переставили) иначе
    # молча дал бы пустой source= в run.log — а словарь source= разбирают ретро
    # и постмортемы. Симметрично стражу строки 7 ниже — fail-fast до старта
    # раннера. Сегодня случай недостижим: фрагмент всегда печатает строку 8
    # одним из трёх литералов (все отказные пути выходят раньше).
    if [[ -z "$COMPLEXITY_SOURCE" || ! "$COMPLEXITY_SOURCE" =~ ^(explicit|task-file|default)$ ]]; then
        echo "Ошибка: источник уровня сложности (строка 8 вывода профиля) пуст или вне словаря explicit|task-file|default: '$COMPLEXITY_SOURCE' — проверьте контракт вывода фрагмента строк 1–8" >&2
        exit 1
    fi

    # Глобальные: резолвнутая команда профиля (строка 7) и её исполняемый файл.
    # PROFILE_PROVIDER/MODEL/REASONING — метаданные из профиля (run-лог, отчёты,
    # событийные фильтры). PROFILE_NAME — имя текущего профиля цепочки ('' —
    # legacy NUL-формат или inline-команда). PROFILE_CHAIN/PROFILE_CHAIN_LENGTH —
    # конверт цепочки резервов (пусты — резерва нет), читаются диспетчером
    # повторов и резервных профилей.
    PROFILE_RUNNER="$profile_runner"
    PROFILE_PROVIDER="$profile_provider"
    PROFILE_MODEL="$profile_model"
    PROFILE_REASONING="$profile_reasoning"
    PROFILE_NAME=""
    PROFILE_CHAIN=""
    PROFILE_CHAIN_LENGTH=0
    PROFILE_COMMAND=()
    profile_command_b64="$(sed -n '7p' <<< "$profile_output")"
    if [[ -z "$profile_command_b64" ]]; then
        # Профиль — единственный источник истины: роль без
        # командного профиля не запускается — это задача валидации конфигурации,
        # а не fallback.
        echo "Ошибка: у роли '$role_name' нет командного профиля — задайте command_profile/commands_by_complexity в config/chains.yaml" >&2
        exit 1
    fi
    # Формат строки 7 распознаётся по декодированным БАЙТАМ (см. блок-комментарий
    # в load_role_profile): префикс конверта или прежний NUL-формат. Командная
    # подстановка отбрасывает NUL-байты — decoded годится только для
    # распознавания префикса; сама команда всегда собирается mapfile по
    # base64-строке (process substitution сохраняет NUL).
    if ! profile_command_decoded="$(printf '%s' "$profile_command_b64" | base64 -d 2>/dev/null)"; then
        echo "Ошибка: команда профиля роли '$role_name' пуста после декодирования base64 (строка 7 непуста) — проверьте chains.yaml" >&2
        exit 1
    fi
    if [[ "$profile_command_decoded" == 'TO_PROFILE_CHAIN_V1:'* ]]; then
        parse_profile_chain "$role_name" "${profile_command_decoded#TO_PROFILE_CHAIN_V1:}"
        select_profile_command 0
    elif [[ "$profile_command_decoded" == TO_PROFILE_CHAIN_* ]]; then
        echo "Ошибка: неизвестная версия конверта цепочки профилей роли '$role_name' (ожидался TO_PROFILE_CHAIN_V1, получен '${profile_command_decoded%%:*}'): обновите watch-subagent.sh или откатите формат строки 7 в конфигурации" >&2
        exit 1
    else
        mapfile -d '' PROFILE_COMMAND < <(printf '%s' "$profile_command_b64" | base64 -d)
        # Сбой base64 -d не прерывает mapfile (process substitution): при ошибке
        # декодирования профиль молча стал бы пустым и запуск ушёл бы мимо команды
        # роли.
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
}

ROLE_NAME="$(derive_role_name "$ROLE_FILE")"
apply_role_profile_defaults "$ROLE_NAME"

# ============================================================================
# Метаданные командного профиля: профиль — единственный источник истины.
# Нераспознанный --xxx отвергается парсером до этого места.
# ============================================================================
PROFILE_HAS_USER_PROMPT_SLOT=false
# Индекс элемента RUNNER_CMD с подставленным промптом (слот @user-prompt);
# -1 — слота нет. Используется для маскирования промпта в run-log.
USER_PROMPT_ARG_INDEX=-1
# Метаданные (run-лог, отчёты, событийные фильтры) — только из профиля:
# env RUNNER/PROVIDER/MODEL/REASONING и вызов значения не поставляют.
RUNNER="$PROFILE_RUNNER"
PROVIDER="$PROFILE_PROVIDER"
MODEL="$PROFILE_MODEL"
REASONING="$PROFILE_REASONING"

# Слот @user-prompt: подсчёт ВХОЖДЕНИЙ, не элементов (подстановка внутри
# элемента тоже считается; два слота в одном элементе — тоже дубль: промпт
# был бы подставлен дважды). Результат — глобал USER_PROMPT_SLOT_COUNT.
count_user_prompt_slots() {
    local profile_arg slot_scan
    USER_PROMPT_SLOT_COUNT=0
    for profile_arg in "${PROFILE_COMMAND[@]}"; do
        slot_scan="$profile_arg"
        while [[ "$slot_scan" == *'@user-prompt'* ]]; do
            USER_PROMPT_SLOT_COUNT=$((USER_PROMPT_SLOT_COUNT + 1))
            slot_scan="${slot_scan#*@user-prompt}"
        done
    done
}

validate_user_prompt_slots() {
    local profile_description="$1"
    count_user_prompt_slots
    if (( USER_PROMPT_SLOT_COUNT > 1 )); then
        echo "Ошибка: слот @user-prompt встречается в ${profile_description} роли '$ROLE_NAME' более одного раза ($USER_PROMPT_SLOT_COUNT)" >&2
        exit 1
    fi
}

# Валидатор профиля (Should Have): pi без машиночитаемых флагов --mode json -p
# даёт пустой поток (класс дефекта host TasK 21.11.2026). Некритично: запуск продолжается.
# Пара --mode json распознаётся в обеих формах — раздельные элементы и
# встроенная --mode=json (equals-форма валидна; ложный warning приучает
# игнорировать предупреждения).
warn_pi_profile_without_jsonl_flags() {
    local profile_arg pi_prev_arg="" pi_missing_flags=""
    local pi_mode_json=false pi_print_present=false

    if [[ "$(basename "${PROFILE_COMMAND[0]}")" != "pi" ]]; then
        return 0
    fi
    for profile_arg in "${PROFILE_COMMAND[@]}"; do
        if [[ "$profile_arg" == "--mode=json" ]]; then
            pi_mode_json=true
        elif [[ "$profile_arg" == "json" && "$pi_prev_arg" == "--mode" ]]; then
            pi_mode_json=true
        fi
        pi_prev_arg="$profile_arg"
    done
    for profile_arg in "${PROFILE_COMMAND[@]}"; do
        if [[ "$profile_arg" == "-p" ]]; then
            pi_print_present=true
            break
        fi
    done
    if [[ "$pi_mode_json" == false ]]; then
        pi_missing_flags="--mode json"
    fi
    if [[ "$pi_print_present" == false ]]; then
        pi_missing_flags="${pi_missing_flags:+$pi_missing_flags }-p"
    fi
    if [[ -n "$pi_missing_flags" ]]; then
        echo "Предупреждение: профиль pi роли '$ROLE_NAME' без флагов --mode json -p (отсутствуют: $pi_missing_flags) — pi запустится без потока JSONL, ответ будет пустым; дополните командный профиль" >&2
    fi
}

validate_user_prompt_slots "командном профиле"
if (( USER_PROMPT_SLOT_COUNT == 1 )); then
    PROFILE_HAS_USER_PROMPT_SLOT=true
fi
warn_pi_profile_without_jsonl_flags

# Ошибки любого резервного элемента — ошибки конфигурации всего запуска.
# Проверяем всю цепочку ДО первого запуска агента: primary не должен расходовать
# токены и выполнять инструменты, если поздний переход заведомо невозможен.
if (( PROFILE_CHAIN_LENGTH > 1 )); then
    for ((_profile_validation_index = 1; _profile_validation_index < PROFILE_CHAIN_LENGTH; _profile_validation_index++)); do
        select_profile_command "$_profile_validation_index"
        validate_user_prompt_slots "резервном командном профиле"
        warn_pi_profile_without_jsonl_flags
    done
    # Восстанавливаем primary после read-only предпроверки конверта.
    select_profile_command 0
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
# Повторы той же команды при временных отказах провайдера
# (TASK-feat-watch-subagent-transient-retry). Env-канал — ТОЛЬКО тайминги
# для тестов (прецедент WATCH_WATCHER_INTERVAL), НЕ конфигурация резерва:
# список резервных команд задаётся только config/chains.yaml (контракт цепочки,
# сегмент 1). Невалидное значение — fail-fast до старта раннера (ноль расхода
# токенов): подстановка значения по умолчанию скрыла бы ошибку конфигурации
# среды. Множитель паузы фиксирован (2с → 4с) — решение владельца 2026-12-07.
# ============================================================================
RETRY_MAX_RETRIES="${WATCH_RETRY_MAX_RETRIES:-2}"
RETRY_INITIAL_DELAY="${WATCH_RETRY_INITIAL_DELAY:-2}"
if [[ ! "$RETRY_MAX_RETRIES" =~ ^[0-9]+$ ]]; then
    echo "Ошибка: WATCH_RETRY_MAX_RETRIES должен быть неотрицательным целым, получено: '$RETRY_MAX_RETRIES'" >&2
    exit 1
fi
if [[ ! "$RETRY_INITIAL_DELAY" =~ ^[0-9]+$ ]]; then
    echo "Ошибка: WATCH_RETRY_INITIAL_DELAY должен быть неотрицательным целым, получено: '$RETRY_INITIAL_DELAY'" >&2
    exit 1
fi
# Bash трактует целые с ведущим нулём как восьмеричные: 08/09 проходят regex,
# но падают в арифметике. Нормализуем именно как десятичные ДО запуска раннера.
RETRY_MAX_RETRIES=$((10#$RETRY_MAX_RETRIES))
RETRY_INITIAL_DELAY=$((10#$RETRY_INITIAL_DELAY))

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
    # Профиль — единственный источник истины: команда профиля
    # исполняется как есть, подставляются только именованные слоты. Подстановка —
    # в каждый элемент (поддерживает и встроенные значения вида
    # model_instructions_file=@system-prompt).
    RUNNER_CMD=()
    USER_PROMPT_ARG_INDEX=-1
    local profile_arg slot_index=0 patsub_was_on=0
    # patsub_replacement (bash >= 5.2, включён по умолчанию) разворачивает '&'
    # в replacement как совпавший паттерн, а '\&' — как литеральный '&': промпт
    # «make check && push» при подстановке ${var//slot/value} исказился бы
    # молча. Отключаем опцию на время подстановки слотов и восстанавливаем
    # исходное состояние; на bash < 5.2 и при выключенной опции — no-op.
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
# WATCH_LOG_DIR — полный путь каталога логов (переопределение целиком;
# WATCH_LOG_AREA при этом игнорируется).
# WATCH_LOG_AREA — маркер области логов для параллельных инстансов (например,
# «test» для прогонов интеграционных тестов): только при дефолтном пути
# создаётся подкаталог var/log/watch-subagent-<area>/ — тестовые и боевые
# прогоны не смешиваются.
if [[ -n "${WATCH_LOG_DIR:-}" ]]; then
    LOG_DIR="$WATCH_LOG_DIR"
elif [[ -n "${WATCH_LOG_AREA:-}" ]]; then
    LOG_DIR="$PROJECT_ROOT/var/log/watch-subagent-${WATCH_LOG_AREA}"
else
    LOG_DIR="$PROJECT_ROOT/var/log/watch-subagent"
fi
RUN_TS=$(date +%Y%m%d_%H%M%S)
RUN_ROLE_SLUG=$(basename "$ROLE_FILE" | sed 's/\.[a-z][a-z]\.md$//' | tr -c '[:alnum:]' '-' | tr -s '-' | sed 's/^-//;s/-$//')
RUN_ID="${RUN_TS}-${RUNNER}-${RUN_ROLE_SLUG}-$$"
# Один запуск = один каталог: run.log и (при сбое) events/ лежат вместе.
# PID в RUN_ID исключает коллизию: два запуска в одну секунду с тем же
# runner+role не перемешают логи/дампы друг друга.
RUN_DIR="$LOG_DIR/${RUN_ID}"
RUN_LOG="$RUN_DIR/run.log"
_EXIT_REASON="unknown"
# Состояние детекта отказа хода ассистента (pi): заполняется только на путях
# успеха перед решением об успехе запуска; читается RUN SUMMARY (error_class),
# диспетчером повторов (класс/код) и выводом ошибки. Сбрасывается перед каждой
# попыткой (prepare_attempt_resources): отказ предыдущей попытки не должен
# протекать в исход следующей. Watcher-субшелл этих глобалов не видит (fork до
# цикла) — для watcher-путей error_class в сводку не пишется.
_ASSISTANT_STOP_REASON=""
_ASSISTANT_ERROR_TEXT=""
_ASSISTANT_ERROR_CLASS=""
_ASSISTANT_ERROR_CODE=""
# Исход попытки (run_agent_attempt): success — запуск успешен (вывод напечатан);
# terminal — терминальный исход скрипта (_EXIT_REASON установлен, ошибка
# напечатана, повторы/резерв не применяются); classified_failure — отказ
# последнего хода ассистента классифицирован (_ASSISTANT_ERROR_CLASS/CODE
# заполнены, финальная ошибка НЕ печаталась), но решение о повторе, резерве
# или эскалации ещё не принято. Нейтральное имя не обещает повтор для квоты,
# 403, agent/unknown (N-5).
_ATTEMPT_OUTCOME="terminal"
mkdir -p "$RUN_DIR"

log_run() {
    # Best-effort запись в run-log (не падать, если файл недоступен).
    printf '[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" >> "$RUN_LOG" 2>/dev/null || true
}

prompt_fingerprint() {
    # Отпечаток промпта для run-log без утечки содержимого (секреты/объём):
    # длина + SHA-256 (sha256sum, fallback — shasum).
    local hash
    hash=$(printf '%s' "$PROMPT" | sha256sum 2>/dev/null | awk '{print $1}')
    if [[ -z "$hash" ]]; then
        hash=$(printf '%s' "$PROMPT" | shasum -a 256 2>/dev/null | awk '{print $1}')
    fi
    printf 'bytes=%s sha256=%s' "$(printf '%s' "$PROMPT" | wc -c | xargs)" "${hash:-unavailable}"
}

log_run "=== RUN START ==="
log_run "runner=$RUNNER role=$ROLE_FILE role_slug=$RUN_ROLE_SLUG"
# Атрибуция инцидентов параллельной работы (TASK-techdebt-watch-subagent-signal-attribution):
# кто запустил watch-процесс (PPID-цепочка и cmdline родителя до 256 символов) —
# по этим строкам при внешнем сигнале видно, чей конвейер владел запуском.
_PARENT_PID=$(ps -o ppid= -p "$$" 2>/dev/null | tr -d ' ')
_PARENT_CMD=$(ps -o args= -p "${_PARENT_PID:-0}" 2>/dev/null | cut -c1-256)
log_run "watch_pid=$$ parent_pid=${_PARENT_PID:-unknown} parent_cmd=${_PARENT_CMD:-unknown}"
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
# Маркеры/PATH-файлы создаются/пересоздаются на попытку (prepare_attempt_resources):
# LAST_EVENT_FILE — новая база liveness (stall — от последнего события текущего
# процесса), OUTFILE/ERRFILE/GAPS_FILE — пустые файлы попытки; SUMMARY_MARKER/
# ARCHIVE_MARKER НЕ пересоздаются — одна RUN SUMMARY и один архив на запуск.
LAST_EVENT_FILE="$TMPDIR/last_event"
# Маркер фазы дренажа (TASK-techdebt-watch-subagent-stall-kill-live-run): создаётся
# wait_agent на время «дренажного ожидания» (основной цикл вышел из read, wait_agent
# ждёт живой процесс). Фоновый watcher по нему подавляет stall для ЖИВОГО запуска:
# мягкий/жёсткий лимиты остаются страховкой (см. start_watcher).
DRAIN_ACTIVE_FILE="$TMPDIR/drain_active"
SUMMARY_MARKER="$TMPDIR/.summary_written"
ARCHIVE_MARKER="$TMPDIR/.archive_done"

AGENT_PID=""
WATCHER_PID=""
PIPE_DRAIN_PID=""

# Атомарная запись метки последнего события (tmp+mv в том же каталоге).
# Watcher читает LAST_EVENT_FILE на каждом тике; truncate-then-write
# (`echo > файл`) оставлял окно, в котором читатель видел пустой/частичный
# файл: guard `^[0-9]+$` трактовал это как «нет метки», и stall_gap на таком
# тике был недостоверным (CR-2 Пуаро,
# TASK-techdebt-watch-subagent-last-event-atomic-write). mv в пределах одной
# файловой системы атомарен: читатель видит либо прежнюю, либо новую целую
# метку. Формат прежний: одна строка EPOCHSECONDS + перевод строки.
# Писатели (read-цикл, дренаж wait_agent) во времени не пересекаются, но
# tmp-имя уникально (BASHPID+RANDOM) — защита и от будущих писателей.
# Дедуп по значению обязателен: write_last_event вызывается на каждую строку
# горячего read-цикла, а mv — внешний бинарник (fork). Fork на каждой строке
# большого потока давал pipe-backpressure (runner блокируется на write в
# FIFO и выглядит зависшим — пред-условие горячего цикла «без fork»).
# События одной секунды несут одинаковое значение (EPOCHSECONDS): повторная
# запись того же содержимого наблюдаемо эквивалентна пропуску — метка в
# файле всегда «секунда последнего потреблённого события», содержимое не
# меняется ни в какой момент времени. База дедупа сбрасывается на попытку
# (prepare_attempt_resources).
write_last_event() {
    local value=$1
    if [[ "${_LAST_EVENT_LAST_VALUE:-}" == "$value" ]]; then
        return 0
    fi
    _LAST_EVENT_LAST_VALUE=$value
    local tmp_file="${LAST_EVENT_FILE}.tmp.${BASHPID}.${RANDOM}"
    printf '%s\n' "$value" > "$tmp_file"
    mv -f "$tmp_file" "$LAST_EVENT_FILE"
}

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

# Процесс мёртв для целей grace-паузы kill_agent_tree: запись /proc показывает
# состояние Z (зомби — умер, но ещё не реапнут родителем). kill -0 по зомби
# возвращает 0, поэтому без этой проверки wait-цикл «даём шанс graceful
# shutdown» ждал бы полные 3с у мёртвого PID — а на watcher-путях
# (watcher_force_exit) гонка с finish_agent_attempt основного цикла (TERM
# watcher'а) успевала прервать его до SIGKILL по снапшоту: потомок выживал
# (регресс-тест сироты,
# TASK-techdebt-watch-subagent-kill-agent-tree-descendant-snapshot).
# Записи /proc нет (reap, macOS) — консервативно «жив»: старое поведение
# (пауза до 3с) сохраняется. Linux-only, как liveness-gate.
_process_is_dead_or_zombie() {
    local pid=$1 state
    [[ -n "$pid" ]] || return 1
    # || true: под set -e упавшая подстановка (записи /proc нет — гонка с
    # reap) прервала бы скрипт при любом вызове вне охраняющего условия
    # (CR-5 ревью 2026-12-16: проверено ревьювером, exit 2).
    state=$(sed -n 's/^.*) \(.\).*/\1/p' "/proc/$pid/stat" 2>/dev/null) || true
    if [[ -z "$state" ]]; then
        return 1
    fi
    [[ "$state" == "Z" ]]
}

# Убиваем агент и ВСЕ его дочерние процессы (включая orphaned).
# Порядок снапшот→TERM (TASK-techdebt-watch-subagent-kill-agent-tree-descendant-snapshot):
# потомки собираются ДО сигнала. TERM убивает bash-раннер мгновенно, его дети
# перепадают init (PPID=1), и посмертный pgrep -P <мёртвый pid> вернул бы
# пусто: kill -9 до сироты не дошёл бы, а сирота с унаследованными пишущими
# концами пайпов держала бы читателей $(...)/tee до конца своей жизни.
# Политика сигналов прежняя: TERM → пауза до 3с (до фактической смерти,
# зомби не ждём) → kill -9 остатков.
kill_agent_tree() {
    if [[ -n "$AGENT_PID" ]]; then
        # 1. Снапшот потомков ДО TERM — единственный достоверный момент:
        # пока раннер жив, PPID-цепочки не разорваны.
        local all_pids
        all_pids=$(_get_descendants "$AGENT_PID")
        # 2. SIGTERM (даём шанс graceful shutdown)
        kill "$AGENT_PID" 2>/dev/null || true
        # 3. Ждём до 3 сек — но не дольше фактической смерти (зомби считать
        #    живым нельзя: см. _process_is_dead_or_zombie)
        local waited=0
        while [[ $waited -lt 3 ]] \
            && kill -0 "$AGENT_PID" 2>/dev/null \
            && ! _process_is_dead_or_zombie "$AGENT_PID"; do
            sleep 1
            waited=$((waited + 1))
        done
        # 4. SIGKILL остатков по снапшоту (младшие → старшие); умершие за
        #    время паузы естественно — no-op (|| true)
        for pid in $(echo "$all_pids" | tac); do
            kill -9 "$pid" 2>/dev/null || true
        done
        # 5. SIGKILL агент
        kill -9 "$AGENT_PID" 2>/dev/null || true
        AGENT_PID=""
    fi
}

# ----------------------------------------------------------------------------
# Гарантированная зачистка ресурсов ПОПЫТКИ (TASK-feat-watch-subagent-transient-retry):
# идемпотентная остановка watcher'а, дерева агента и дренажа FIFO. Вызывается
# при любом выходе из run_agent_attempt (обёртка) и в cleanup() — граница
# попыток не оставляет живых процессов (правила прецедента
# TASK-fix-run-subagent-false-agent-end: не ждать EOF drain, завершать
# принудительно; живой watcher предыдущей попытки выстрелил бы
# watcher_force_exit в середине следующей).
# ----------------------------------------------------------------------------
finish_agent_attempt() {
    # Watcher — первым: он следит по wall-clock и может терминировать запуск,
    # пока мы зачищаем остальные ресурсы.
    if [[ -n "${WATCHER_PID:-}" ]]; then
        kill "${WATCHER_PID}" 2>/dev/null || true
        wait "${WATCHER_PID}" 2>/dev/null || true
        WATCHER_PID=""
    fi

    kill_agent_tree

    if [[ -n "${PIPE_DRAIN_PID:-}" ]]; then
        kill -9 "${PIPE_DRAIN_PID}" 2>/dev/null || true
        wait "${PIPE_DRAIN_PID}" 2>/dev/null || true
        PIPE_DRAIN_PID=""
    fi
    # Маркер фазы дренажа снимаем всегда: оставшийся маркер при живом (застрявшем
    # в wait) агенте позволил бы watcher'у следующей попытки/финалу зря подавлять
    # stall. Идемпотентно — вызывается и из run_agent_attempt, и из cleanup.
    rm -f "${DRAIN_ACTIVE_FILE:-}" 2>/dev/null || true
    return 0
}

# ----------------------------------------------------------------------------
# Подготовка ресурсов ОДНОЙ попытки: сброс состояния детекта отказа, пересоздание
# FIFO и per-attempt файлов, перенос артефактов ПРЕДЫДУЩЕЙ попытки в
# RUN_DIR/attempt-NNN/. Маркеры сводки/архива не пересоздаются — одна RUN
# SUMMARY на запуск (идемпотентность emit_run_summary).
# ----------------------------------------------------------------------------
prepare_attempt_resources() {
    local attempt_index="$1"
    # Глобальный монотонный номер запуска для attempt-NNN/: per-command
    # attempt_index сбрасывается на резервной команде, а каталоги артефактов
    # перезаписываться не должны (N-4). Второй аргумент необязателен для
    # совместимости прямых вызовов механики повторов сегмента 2.
    local global_attempt_index="${2:-$1}"
    local prev_dir now_epoch

    # Явный сброс детекта отказа: класс/код предыдущей попытки не должен
    # протекать в исход следующей (смешение причин в _watch_error/сводке).
    _ASSISTANT_STOP_REASON=""
    _ASSISTANT_ERROR_TEXT=""
    _ASSISTANT_ERROR_CLASS=""
    _ASSISTANT_ERROR_CODE=""
    _ATTEMPT_OUTCOME="terminal"
    # CPU/IO-база принадлежит PID конкретной попытки. Новый PID обязан получить
    # собственный первый консервативный замер, а не сравнение со счётчиками
    # завершённого процесса (ложный idle → stall на старте следующей попытки).
    _LIVENESS_PREV_CPU=""
    _LIVENESS_PREV_IO=""
    # База дедупа write_last_event: первая метка попытки обязана записаться,
    # даже если значение секунды совпало с хвостом предыдущей попытки.
    _LAST_EVENT_LAST_VALUE=""

    # Артефакты предыдущей попытки — в отдельный каталог RUN_DIR (сохраняются
    # и после rm -rf TMPDIR на финале). Одиночная попытка корневые имена не
    # двигает (старые стражи архива зелёные); при повторах последняя попытка
    # остаётся в корне TMPDIR со стандартными именами.
    if (( global_attempt_index > 1 )); then
        prev_dir="$(printf '%s/attempt-%03d' "$RUN_DIR" "$((global_attempt_index - 1))")"
        mkdir -p "$prev_dir" 2>/dev/null || true
        if [[ -f "$OUTFILE" ]]; then mv -f "$OUTFILE" "$prev_dir/events.ndjson" 2>/dev/null || true; fi
        if [[ -f "$ERRFILE" ]]; then mv -f "$ERRFILE" "$prev_dir/runner.stderr" 2>/dev/null || true; fi
        if [[ -f "$GAPS_FILE" ]]; then mv -f "$GAPS_FILE" "$prev_dir/gaps.tsv" 2>/dev/null || true; fi
        if [[ -f "$LAST_EVENT_FILE" ]]; then mv -f "$LAST_EVENT_FILE" "$prev_dir/last_event" 2>/dev/null || true; fi
    fi

    OUTFILE="$TMPDIR/events.ndjson"
    ERRFILE="$TMPDIR/runner.stderr"
    GAPS_FILE="$TMPDIR/gaps.tsv"
    LAST_EVENT_FILE="$TMPDIR/last_event"
    DRAIN_ACTIVE_FILE="$TMPDIR/drain_active"
    : > "$OUTFILE"
    : > "$ERRFILE"
    : > "$GAPS_FILE"
    # Маркер фазы дренажа — от предыдущей попытки: после N-2 он живёт до
    # finish_agent_attempt, поэтому его наличие здесь — протечка через границу
    # попыток (оборванная зачистка). Новая попытка начинает с чистого
    # состояния, чтобы watcher не подавлял stall по чужому маркеру. Состояние
    # логируется: stale_removed — диагностический след унаследованного маркера
    # (признак дыры в зачистке), clean — штатная гигиена.
    if [[ -f "$DRAIN_ACTIVE_FILE" ]]; then
        log_run "drain_marker=stale_removed"
    else
        log_run "drain_marker=clean"
    fi
    rm -f "$DRAIN_ACTIVE_FILE" 2>/dev/null || true

    # FIFO пересоздаётся на каждую попытку: после EOF/убийства drain и
    # закрытия читателя старый inode может держать полузакрытые состояния —
    # свежий node дешевле отладки граничных состояний (решение консультации
    # бэкендера 2.1). Порядок «раннер стартует → читатель открывает FIFO»
    # сохраняется внутри run_agent_attempt.
    rm -f "$PIPE" 2>/dev/null || true
    mkfifo "$PIPE"

    # Новая база liveness: stall отсчитывается от последнего события ТЕКУЩЕЙ
    # попытки, а не от метки предыдущей.
    now_epoch=$(date +%s)
    echo "$now_epoch" > "$LAST_EVENT_FILE"
    return 0
}

wait_agent() {
    local exit_code=0

    # Маркер фазы дренажа ставится БЕЗУСЛОВНО на входе (наблюдение 2 Локи,
    # TASK-techdebt-watch-subagent-last-event-atomic-write): микро-окно с
    # пустым AGENT_PID (раннер не стартовал / уже зачищен) вело к финализации
    # попытки БЕЗ подавления stall — watcher мог убить завершающийся запуск
    # по устаревшей метке. Ставим до любых проверок; живёт до остановки
    # watcher'а: снимает только finish_agent_attempt (он первым убивает
    # watcher). Снятие в конце wait_agent открывало бы хвостовое окно
    # финализации (record_assistant_failure + print_filtered_output): тик
    # watcher'а в этом окне при stall_gap >= STALL_TIMEOUT убивал бы уже
    # успешно завершающуюся попытку по stall — регресс N-2
    # (TASK-techdebt-watch-subagent-stall-kill-live-run).
    : > "$DRAIN_ACTIVE_FILE"

    if [[ -n "$AGENT_PID" ]]; then
        # После события завершения основной цикл больше не читает FIFO. Осушаем
        # его параллельно с wait, иначе pi может заблокироваться на заполненном
        # буфере. Сценарий зафиксирован в TASK-fix-run-subagent-false-agent-end.
        # Построчный дренаж вместо cat
        # (TASK-techdebt-watch-subagent-stall-kill-live-run): каждая строка — и в
        # OUTFILE, и в LAST_EVENT_FILE. Раньше дренажил cat, обновлявший только
        # OUTFILE: LAST_EVENT_FILE застаивался, фоновый watcher считал stall по
        # устаревшей метке и убивал живой запуск (инцидент 2026-12-08, pi/kimi:
        # read-цикл вышел при живом раннере в ожидании сети, события шли через
        # дренаж, stall_gap рос до watcher_force_exit "stall"). Метка обновляется
        # только по реально потреблённым событиям — честная свежесть, без
        # слепого heartbeat. Прецедент TASK-fix-run-subagent-false-agent-end
        # сохранён: EOF не ждём, дренаж останавливается kill -9 (ниже); построчное
        # чтение оканчивается тем же EOF/kill'ом, что и cat.
        # Переменные subshell наружу не утекают — local не нужен. Хвостовая строка
        # без перевода строки сбрасывается в OUTFILE (|| [[ -n … ]]), терминальный
        # EOF с пустой строкой завершает цикл. Байтовая честность потока ниже,
        # чем у прежнего cat: printf '%s\n' нормализует отсутствие финального
        # перевода строки, а read теряет NUL-байты — для JSONL-событий оба
        # отклонения приемлемы (диспозиция TASK-techdebt-watch-subagent-stall-kill-live-run).
        (
            # O_RDWR не блокируется, если раннер уже закрыл write-end FIFO.
            # FD 3 удерживает локальный write-end до остановки drain.
            exec 3<>"$PIPE"
            drained_line=""
            while IFS= read -r drained_line <&3 || [[ -n "$drained_line" ]]; do
                printf '%s\n' "$drained_line" >> "$OUTFILE"
                write_last_event "${EPOCHSECONDS:-$(printf '%(%s)T' -1)}"
            done
        ) &
        PIPE_DRAIN_PID=$!
        log_run "pipe_drain_started pid=$PIPE_DRAIN_PID"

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
        # Маркер здесь НЕ снимаем: после возврата wait_agent и до остановки
        # watcher'а (первый шаг finish_agent_attempt) исполняется финализация
        # попытки — подавление stall обязано действовать до смерти watcher'а.
        # Чистый маркер на границе следующей попытки гарантирует
        # prepare_attempt_resources; в finish_agent_attempt удаление
        # идемпотентно. Окно «смерть агента → возврат wait» подавлением не
        # вредит: убивать в нём уже нечего, дальше — зачистка.
    fi

    return "$exit_code"
}

print_runner_error() {
    local reason="$1"
    local exit_code="$2"
    # Класс/код отказа последнего хода ассистента — в финальном _watch_error
    # (заполняет record_assistant_failure; на runner/таймерных исходах пусты).
    local error_fields=""
    if [[ -n "${_ASSISTANT_ERROR_CLASS:-}" ]]; then
        error_fields=",\"error_class\":\"${_ASSISTANT_ERROR_CLASS}\",\"error_code\":\"${_ASSISTANT_ERROR_CODE:-unknown}\""
    fi
    if (( ${PROFILE_CHAIN_LENGTH:-0} > 1 )); then
        error_fields+=",\"profile\":\"${ACTIVE_PROFILE_LABEL:-${PROFILE_NAME:-primary}}\",\"attempts_total\":${RUN_ATTEMPTS_TOTAL:-0}"
    fi

    echo "{\"type\":\"_watch_error\",\"reason\":\"${reason}\",\"runner\":\"${RUNNER}\",\"exit_code\":${exit_code}${error_fields}" >&2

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

# ============================================================================
# Классификатор v2 отказа хода ассистента (TASK-feat-watch-subagent-transient-retry):
# чистая функция текста ошибки → пара "error_class error_code".
#   error_class: provider | agent | unknown (обратная совместимость, PR #557);
#   error_code:  insufficient_quota | access_denied | rate_limit | server_error
#                | overloaded | network_timeout | connection_reset | agent_error
#                | unknown (словарь решения владельца 2026-12-07, раунд 2).
# ПРИОРИТЕТ МАТЧИНГА: insufficient_quota → access_denied → rate_limit →
# overloaded → server_error → сеть (network_timeout/connection_reset) →
# agent_error. Пустой текст при stopReason=error обрабатывает
# pi_last_assistant_message_failed (unknown unknown) — классификатор получает
# только непустой текст.
# ГРАНИЦЫ ТОКЕНОВ (анти-ложные срабатывания, обязательны тестами):
#   — числовые коды (429, 5xx, 403) — граница (^|[^alnum])…([^alnum]|$):
#     «14290» и «3500 items» НЕ коды, а «HTTP_429» и «error_503» — коды;
#   — insufficient_quota — точный токен (подчёркивание — часть токена):
#     общий матчинг «quota» ЗАПРЕЩЁН («quotas_file» → agent_error);
#   — словесные формы «timed out» / «connection reset by peer» — пробел один
#     или несколько между словами;
#   — широкие подстрочные паттерны *connection*, *quota*, *timeout*,
#     *5[0-9][0-9]* ЗАПРЕЩЕНЫ.
# Классификация — по нижнему регистру текста errorMessage, без обращения
# к провайдеру. Вход для диспетчера повторов той же команды.
# ============================================================================
classify_assistant_error() {
    local text_lower="${1,,}"
    local re_quota='(^|[^[:alnum:]_])insufficient_quota([^[:alnum:]_]|$)'
    local re_access_text='(^|[^[:alnum:]_])(access_denied|forbidden)([^[:alnum:]_]|$)'
    local re_access_code='(^|[^[:alnum:]])403([^[:alnum:]]|$)'
    local re_rate_text='(^|[^[:alnum:]_])(rate_limit|rate[[:space:]]+limit|too[[:space:]]+many[[:space:]]+requests)([^[:alnum:]_]|$)'
    local re_rate_code='(^|[^[:alnum:]])429([^[:alnum:]]|$)'
    local re_overloaded='(^|[^[:alnum:]_])overloaded([^[:alnum:]_]|$)'
    local re_server='(^|[^[:alnum:]])5[0-9]{2}([^[:alnum:]]|$)'
    local re_net_timeout='(^|[^[:alnum:]_])(timed[[:space:]]+out|timeout|etimedout)([^[:alnum:]_]|$)'
    local re_conn_reset='(^|[^[:alnum:]_])(connection[[:space:]]+reset|econnreset)([^[:alnum:]_]|$)'

    if [[ "$text_lower" =~ $re_quota ]]; then
        echo "provider insufficient_quota"
    elif [[ "$text_lower" =~ $re_access_text || "$text_lower" =~ $re_access_code ]]; then
        echo "provider access_denied"
    elif [[ "$text_lower" =~ $re_rate_text || "$text_lower" =~ $re_rate_code ]]; then
        echo "provider rate_limit"
    elif [[ "$text_lower" =~ $re_overloaded ]]; then
        echo "provider overloaded"
    elif [[ "$text_lower" =~ $re_server ]]; then
        echo "provider server_error"
    elif [[ "$text_lower" =~ $re_net_timeout ]]; then
        echo "provider network_timeout"
    elif [[ "$text_lower" =~ $re_conn_reset ]]; then
        echo "provider connection_reset"
    else
        echo "agent agent_error"
    fi
}

# Детект неуспешного хода ассистента (pi): ПОСЛЕДНЕЕ message_end ассистента
# в потоке с stopReason == "error" ИЛИ непустым errorMessage (инцидент
# 2026-12-06: HTTP 429 insufficient_quota при пустом content и нулевом usage
# давал ложный success_agent_end). Детект строго по этим полям: пустой
# content/text при stopReason "stop"/"length" — валидное завершение и НЕ
# считается отказом; отказ не последнего хода (внутренний ретрай pi) тоже.
# При обнаружении заполняет _ASSISTANT_STOP_REASON/_ASSISTANT_ERROR_TEXT/
# _ASSISTANT_ERROR_CLASS и возвращает 0.
pi_last_assistant_message_failed() {
    _ASSISTANT_STOP_REASON=""
    _ASSISTANT_ERROR_TEXT=""
    _ASSISTANT_ERROR_CLASS=""
    _ASSISTANT_ERROR_CODE=""

    [[ -n "${OUTFILE:-}" && -s "$OUTFILE" ]] || return 1

    # Однострочная строка «stopReason<TAB>errorMessage» последнего assistant
    # message_end; jq @tsv экранирует управляющие символы (\n, \t, \\) —
    # значение безопасно для однострочных записей run.log/вывода. Режим -R +
    # fromjson? (как в is_runner_failure_event) — невалидная строка потока
    # пропускается, а не прерывает скан до конца файла.
    local last_row stop_reason error_text class_code
    last_row=$(jq -Rr 'fromjson?
        | select(.type? == "message_end" and .message?.role? == "assistant")
        | [.message.stopReason? // "", .message.errorMessage? // ""]
        | @tsv' "$OUTFILE" 2>/dev/null | tail -n 1 || true)
    [[ -n "$last_row" ]] || return 1

    stop_reason=$(printf '%s' "$last_row" | cut -f1)
    error_text=$(printf '%s' "$last_row" | cut -f2)

    if [[ "$stop_reason" != "error" && -z "$error_text" ]]; then
        return 1
    fi

    _ASSISTANT_STOP_REASON="$stop_reason"
    if [[ -n "$error_text" ]]; then
        _ASSISTANT_ERROR_TEXT="$error_text"
        class_code=$(classify_assistant_error "$error_text")
        _ASSISTANT_ERROR_CLASS="${class_code%% *}"
        _ASSISTANT_ERROR_CODE="${class_code##* }"
    else
        # Отказ заявлен (stopReason == "error"), текста для классификации нет.
        _ASSISTANT_ERROR_TEXT="<empty>"
        _ASSISTANT_ERROR_CLASS="unknown"
        _ASSISTANT_ERROR_CODE="unknown"
    fi
    return 0
}

print_assistant_error_text() {
    echo "--- ${RUNNER} assistant error (stop_reason=${_ASSISTANT_STOP_REASON:-<none>}) ---" >&2
    printf '%s\n' "${_ASSISTANT_ERROR_TEXT:-<empty>}" >&2
}

# Разделение бывшей pi_assistant_failed_or_report
# (TASK-feat-watch-subagent-transient-retry): фиксация отказа и печать финальной
# ошибки — разные шаги. Промежуточный отказ попытки только ФИКСИРУЕТСЯ
# (без финального _watch_error всего запуска — решение принимает диспетчер:
# повтор той же команды, переход на резерв или эскалация).

# Фиксация отказа последнего хода ассистента: заполняет _ASSISTANT_* (класс,
# код, текст, stop_reason), пишет строку assistant_error в run.log (code=
# — вход диспетчера повторов и постмортемов). Возвращает 0 при отказе,
# 1 — отказа нет или раннер не pi.
record_assistant_failure() {
    [[ "$RUNNER" == "pi" ]] || return 1
    pi_last_assistant_message_failed || return 1
    log_run "assistant_error class=${_ASSISTANT_ERROR_CLASS} code=${_ASSISTANT_ERROR_CODE} stop_reason=${_ASSISTANT_STOP_REASON:-<none>} text=${_ASSISTANT_ERROR_TEXT:-<empty>}"
    return 0
}

# Печать ФИНАЛЬНОЙ ошибки запуска при эскалации отказа ассистента (формат
# _watch_error — общий с print_runner_error) и выставление reason.
report_assistant_failure() {
    print_runner_error "agent_error_event" "${1:-0}"
    print_assistant_error_text
    _EXIT_REASON="agent_error_event"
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
    log_run "ended=$end_ts duration=${duration}s exit_code=$exit_code reason=$reason source=$source signal=${_RECEIVED_SIGNAL:-none}"
    log_run "agent_pid_at_exit=${AGENT_PID:-none} parent_pid=${_PARENT_PID:-unknown}"
    # Класс и код отказа последнего хода ассистента — вход диспетчера
    # повторов/резерва и постмортем-диагностики. Глобал выставляет детект на
    # путях успеха; watcher-субшелл (fork до цикла) его не видит — для
    # watcher-путей строка не пишется.
    if [[ -n "${_ASSISTANT_ERROR_CLASS:-}" ]]; then
        log_run "error_class=${_ASSISTANT_ERROR_CLASS} error_code=${_ASSISTANT_ERROR_CODE:-unknown}"
    fi
    # Счётчики запуска всегда доступны. Поля со словом fallback добавляются
    # только для настроенной цепочки: журналы старой конфигурации сохраняют
    # прежний словарь (обратная совместимость существующих потребителей).
    log_run "attempts_total=${RUN_ATTEMPTS_TOTAL:-0} retries_total=${RUN_RETRIES_TOTAL:-0}"
    if (( ${PROFILE_CHAIN_LENGTH:-0} > 1 )); then
        log_run "fallbacks_total=${RUN_FALLBACKS_TOTAL:-0} fallback_used=${FALLBACK_USED:-no} final_profile=${ACTIVE_PROFILE_LABEL:-${PROFILE_NAME:-primary}}"
    fi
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
        # (TASK-fix-watch-subagent-sigpipe-exit-141). Семантика: пустой
        # файл → пустая строка (${max_gap:-0}), нулевые гэпы → 0.
        max_gap=$(awk -F'\t' '{ gap = $2 + 0; if (gap > max) max = gap } END { if (NR > 0) print max }' "$GAPS_FILE" 2>/dev/null)
        avg_gap=$(awk -F'\t' '{s+=$2; n++} END {if(n>0) printf "%d", s/n; else print 0}' "$GAPS_FILE" 2>/dev/null)
        log_run "gaps_recorded=$gaps_count max_gap=${max_gap:-0}s avg_gap=${avg_gap:-0}s"
    fi
    if [[ "$RUNNER" == "codex" ]]; then
        # Rollout-журналы и флаги codex настраиваются ВНУТРИ командного профиля
        # роли (профиль — единственный источник истины): скрипт флаги codex не
        # добавляет и путь rollout-журнала не знает.
        log_run "codex_flags=per-profile"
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

# Признак «процесс заблокирован в ожидании сети» (Mitigation-B,
# TASK-techdebt-watch-subagent-stall-kill-live-run): главная нить спит в
# epoll-семействе (do_epoll_wait/do_epoll_pwait/ep_poll — ожидание ответа
# модели на сокете). Это легитимная тишина живого раннера, а не зависание.
# Чтение /proc/<pid>/wchan best-effort: нет procfs/прав — признака нет.
pid_in_network_wait() {
    local pid="${1:-}"
    [[ -n "$pid" ]] || return 1
    local wchan
    wchan=$(cat "/proc/$pid/wchan" 2>/dev/null) || return 1
    [[ "$wchan" =~ epoll|ep_poll ]]
}

# Агрегат по дереву процесса: сам раннер может быть вне epoll (ждёт потомка
# в wait), пока ребёнок висит в epoll_wait (реальный pi: нода в epoll,
# дочерние утилиты — нет). Сетевое ожидание считается обнаруженным, если оно
# есть у раннера ИЛИ любого из его потомков. Вызывается только из
# stall-веток (тишина уже превысила порог) — fork/pgrep в горячем цикле
# не попадают.
runner_tree_in_network_wait() {
    local root="${1:-}"
    [[ -n "$root" ]] || return 1
    pid_in_network_wait "$root" && return 0
    local descendant
    for descendant in $(_get_descendants "$root"); do
        pid_in_network_wait "$descendant" && return 0
    done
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
            # Фаза дренажа — в heartbeat: главный контекст для чтения stall_gap.
            # В этой фазе основной цикл уже передал решение wait_agent; idle при
            # живом агенте — штатное ожидание (сеть/финализация), а не зависание
            # (TASK-techdebt-watch-subagent-stall-kill-live-run).
            w_drain="idle"
            [[ -f "$DRAIN_ACTIVE_FILE" ]] && w_drain="active"

            log_run "watcher_heartbeat elapsed=${w_elapsed}s stall_gap=${w_stall}s agent_alive=$w_agent_alive live=$w_live drain=$w_drain"

            # hard — абсолютный потолок по wall clock
            if [[ $w_elapsed -ge $EFFECTIVE_HARD ]]; then
                log_run "watcher_fired reason=hard_timeout elapsed=${w_elapsed}s limit=${EFFECTIVE_HARD}s drain=$w_drain"
                watcher_force_exit "hard_timeout"
                exit 0
            fi
            # soft — целевое время (если не warn-only)
            if [[ -n "${SOFT_TIMEOUT:-}" ]] \
               && [[ "${WATCH_SOFT_WARN_ONLY:-0}" != "1" ]] \
               && [[ $w_elapsed -ge $SOFT_TIMEOUT ]]; then
                log_run "watcher_fired reason=soft_timeout elapsed=${w_elapsed}s limit=${SOFT_TIMEOUT}s drain=$w_drain"
                watcher_force_exit "soft_timeout"
                exit 0
            fi
            # stall — нет событий дольше STALL_TIMEOUT. НЕ убиваем, если процесс
            # активен (работает, но молчит в потоке): ждём до hard-timeout. В фазе
            # дренажа (маркер DRAIN_ACTIVE_FILE) stall НЕ стреляет и для idle-живого
            # процесса: события могут идти через дренаж wait_agent, минуя
            # LAST_EVENT_FILE read-цикла, а long-ожидание сети/финализации — не
            # зависание (инцидент 2026-12-08,
            # TASK-techdebt-watch-subagent-stall-kill-live-run). Живой раннер в
            # ожидании сети (epoll-семейство в дереве процесса, Mitigation-B) —
            # тоже легитимная тишина в ЛЮБОЙ фазе: подавляем и ждём soft/hard.
            # Idle БЕЗ признака сетевого ожидания — как раньше: stall стреляет
            # (детект реальных зависаний сохранён); WATCH_STALL_RESPECT_LIVENESS=0
            # — строгий режим (режет всегда, подавлений нет).
            if [[ $w_stall -ge $STALL_TIMEOUT ]]; then
                if [[ "${WATCH_STALL_RESPECT_LIVENESS:-1}" != "1" ]]; then
                    log_run "watcher_fired reason=stall stall_gap=${w_stall}s limit=${STALL_TIMEOUT}s live=$w_live drain=$w_drain"
                    watcher_force_exit "stall"
                    exit 0
                elif [[ "$w_live" == "active" ]]; then
                    : # активный процесс молчит в потоке — ждём до hard (как раньше)
                elif [[ "$w_drain" == "active" ]]; then
                    # Фаза дренажа: живой или финализирующийся запуск не трогаем —
                    # мягкий/жёсткий лимиты остаются страховкой. Журналируем
                    # подавление — диагностический след «ждём сознательно».
                    log_run "watcher_stall_suppressed reason=drain_phase stall_gap=${w_stall}s limit=${STALL_TIMEOUT}s live=$w_live drain=$w_drain"
                elif runner_tree_in_network_wait "${AGENT_PID:-}"; then
                    # Живой раннер заблокирован в ожидании сети: легитимная тишина,
                    # не зависание — страховкой остаются soft/hard. Ветка стоит
                    # ПОСЛЕ drain-ветки: внутри дренажа attribution безразличен.
                    log_run "watcher_stall_suppressed reason=network_wait stall_gap=${w_stall}s limit=${STALL_TIMEOUT}s live=$w_live drain=$w_drain"
                else
                    log_run "watcher_fired reason=stall stall_gap=${w_stall}s limit=${STALL_TIMEOUT}s live=$w_live drain=$w_drain"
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

    # Зачистка ресурсов текущей попытки (watcher/агент/дренаж) — идемпотентна:
    # на границе попыток finish_agent_attempt уже отработал, здесь — финал.
    finish_agent_attempt

    # --- Run summary + архив (best-effort, идемпотентно через маркеры) ---
    emit_run_summary "$reason" "$exit_code" main
    archive_events "$reason"

    rm -rf "$TMPDIR"
}
trap cleanup EXIT

# Внешний kill (bash timeout, Ctrl-C, OOM-killer) — фиксируем reason,
# иначе cleanup увидит unknown и нельзя отличить «скрипт сам упал» от «убили снаружи».
# Сигнал и контекст — в run.log до выхода (атрибуция инцидента,
# TASK-techdebt-watch-subagent-signal-attribution).
_signal_log_context() {
    # Сигнал фиксируется в глобале: строка в RUN SUMMARY печатается в
    # EXIT-trap (emit_run_summary) — TERM-trap может быть отложен, пока bash
    # ждёт форграунд-команду (агент/дренаж), а «external_signal signal=…» в
    # теле trap пишется best-effort, когда bash свободен.
    _RECEIVED_SIGNAL="$1"
    local _agent_state="none"
    if [[ -n "${AGENT_PID:-}" ]] && kill -0 "$AGENT_PID" 2>/dev/null; then
        _agent_state="alive"
    elif [[ -n "${AGENT_PID:-}" ]]; then
        _agent_state="exited"
    fi
    log_run "external_signal signal=${_RECEIVED_SIGNAL} agent=${_agent_state} watch_pid=$$ parent_pid=${_PARENT_PID:-unknown}"
}
trap '_EXIT_REASON="external_signal"; _signal_log_context TERM; exit 143' TERM
trap '_EXIT_REASON="external_signal"; _signal_log_context INT; exit 130' INT
trap '_EXIT_REASON="external_signal"; _signal_log_context HUP; exit 129' HUP

# Строка runner_cmd для run-log (правила маскирования — существующие): при
# слоте @user-prompt элемент argv со слотом маскируется (промпт не течёт в
# run.log — страж runLogMasksPromptInVerbatimMode), иначе команда печатается
# целиком (промпт идёт через stdin, в argv его нет —
# runLogKeepsFullRunnerCmdWhenPromptGoesThroughStdin). Используется строкой
# attempt= каждой попытки и существующими строками runner_cmd_redacted/runner_cmd.
redacted_runner_cmd() {
    local cmd_string="" cmd_index
    if [[ "$USER_PROMPT_ARG_INDEX" -ge 0 ]]; then
        for cmd_index in "${!RUNNER_CMD[@]}"; do
            if [[ "$cmd_index" -eq "$USER_PROMPT_ARG_INDEX" ]]; then
                cmd_string+="${cmd_string:+ }<user-prompt masked>"
            else
                cmd_string+="${cmd_string:+ }${RUNNER_CMD[$cmd_index]}"
            fi
        done
    else
        for cmd_index in "${!RUNNER_CMD[@]}"; do
            cmd_string+="${cmd_string:+ }${RUNNER_CMD[$cmd_index]}"
        done
    fi
    printf '%s' "$cmd_string"
}

# ----------------------------------------------------------------------------
# ОДНА ПОПЫТКА запуска агента (TASK-feat-watch-subagent-transient-retry):
# пересборка команды (слоты — детерминированно), запуск, строка attempt= в
# run.log, watcher, read-цикл, wait_agent, определение исхода — и гарантированная
# зачистка ресурсов попытки (finish_agent_attempt) при ЛЮБОМ выходе: обёртка
# ниже вызывает impl и finish последовательно, поэтому ни один путь не оставит
# живой watcher/дренаж/агент следующей попытке.
# Результат — глобал _ATTEMPT_OUTCOME: success | terminal | classified_failure
# (см. описание у объявления). Функция всегда возвращает 0: под set -e ненулевой
# возврат из вызова оборвал бы скрипт до решения диспетчера.
# ----------------------------------------------------------------------------
run_agent_attempt() {
    local attempt_index="$1"
    local attempts_total="$2"
    local runner_cmd_line

    build_runner_command

    # Старт попытки: счётчик попыток/профиль/команда (существующие правила
    # маскирования). profile=primary — имя пусто при legacy NUL-формате или
    # inline-команде роли (именованного профиля нет).
    runner_cmd_line="$(redacted_runner_cmd)"
    log_run "attempt=${attempt_index}/${attempts_total} profile=${ACTIVE_PROFILE_LABEL:-${PROFILE_NAME:-primary}} runner_cmd=${runner_cmd_line}"

    # Запускаем. Со слотом @user-prompt промпт уже в команде — stdin не подаётся,
    # иначе раннер с позиционным промптом мог бы получить его дважды.
    if [[ "$PROFILE_HAS_USER_PROMPT_SLOT" == true ]]; then
        "${RUNNER_CMD[@]}" </dev/null > "$PIPE" 2> "$ERRFILE" &
    else
        "${RUNNER_CMD[@]}" <<< "$PROMPT" > "$PIPE" 2> "$ERRFILE" &
    fi
    AGENT_PID=$!
    log_run "agent_started pid=$AGENT_PID prompt_bytes=$(printf '%s' "$PROMPT" | wc -c)"
    log_run "user_prompt_slot=$([[ "$PROFILE_HAS_USER_PROMPT_SLOT" == true ]] && echo yes || echo no)"
    # Полный промпт в run-log не пишется (секреты/объём): в дословном режиме
    # элемент argv со слотом @user-prompt маскируется, вместо значения — отпечаток.
    if [[ "$USER_PROMPT_ARG_INDEX" -ge 0 ]]; then
        log_run "runner_cmd_redacted: ${runner_cmd_line}"
        log_run "prompt_fingerprint: $(prompt_fingerprint)"
    else
        log_run "runner_cmd: ${runner_cmd_line}"
    fi

    # Фоновый watcher — страховка по wall-clock поверх in-loop проверок.
    # СТАРТОВАЕТ НА КАЖДУЮ ПОПЫТКУ (старый остановлен finish_agent_attempt):
    # живой watcher предыдущей попытки считал бы stall по чужому LAST_EVENT_FILE
    # и выстрелил бы watcher_force_exit в середине текущей попытки.
    start_watcher

    _run_agent_attempt_loop
    finish_agent_attempt
    return 0
}

# ----------------------------------------------------------------------------
# Цикл чтения событий одной попытки и её исходы. Все внутренние exit заменены
# на результат (_ATTEMPT_OUTCOME) — финальный exit и trap cleanup — на верхнем
# уровне. Ветки исходов и reason-коды полностью сохранены
# (TASK-feat-watch-subagent-transient-retry): runner_failed_after_agent_end,
# runner_failure_event_instream, soft/hard/stall, success_exit_code,
# runner_failed_exit_code, runner_failed_pipe_closed, success_outfile,
# runner_failure_event_outfile, missing_agent_end. Отказ последнего хода
# ассистента — classified_failure: фиксация (record_assistant_failure) без
# печати финальной ошибки — решение за диспетчером повторов и резерва.
# ----------------------------------------------------------------------------
_run_agent_attempt_loop() {
    _ATTEMPT_OUTCOME="terminal"
    local runner_exit_code=0
    local line now elapsed event_gap event_type
    local last_event_time
    last_event_time=$(date +%s)

    # Внешний цикл переживает stall, если процесс активен (CPU/IO) или ждёт
    # сеть (epoll-семейство в дереве процесса, Mitigation-B): read -t выходит при
    # тишине, но живой раннер в легитимном ожидании не убивается — перезапускаем
    # ожидание, а не завершаем попытку. Idle БЕЗ сетевого признака падает в
    # пост-цикловой stall — детект зависаний сохранён.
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
        write_last_event "$now"
        elapsed=$((now - START_TIME))

        # raw — стримим на stdout сразу (семантика многопопытного запуска:
        # события уже ушли потребителю — отозвать их невозможно, смешение
        # попыток в raw неизбежно и задокументировано)
        # Диспозиция пост-цикловых событий (TASK-techdebt-watch-subagent-stall-kill-live-run):
        # события, которые после выхода этого read-цикла потребляет дренаж
        # wait_agent (финализация раннера после agent_end; редкий ранний выход
        # цикла при живом раннере), в raw НЕ транслируются — явное ограничение:
        # raw-стрим живёт только внутри read-цикла. Полный поток попадает в
        # events.ndjson (дренаж пишет в OUTFILE, при сбое — архив
        # RUN_DIR/events); на успехе БЕЗ WATCH_KEEP_TMP=1 артефакт эфемерен
        # (TMPDIR удаляется в cleanup) — для потребителя полный поток это
        # text/tools/files-вывод либо WATCH_KEEP_TMP=1. Сырое транслирование из
        # дренажа сломало бы предсказуемость смешения попыток в raw ради
        # хвостовых событий финализации.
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
                return 0
            fi

            # Отказ последнего хода ассистента (провайдер: 429/quota/…) — НЕ успех
            # запуска, даже если раннер завершился с кодом 0 (инцидент 2026-12-06).
            # Промежуточный отказ попытки только фиксируется: финальный _watch_error
            # печатает диспетчер повторов (повтор той же команды или эскалация).
            if record_assistant_failure; then
                _ATTEMPT_OUTCOME="classified_failure"
                return 0
            fi

            _EXIT_REASON="success_agent_end"
            print_filtered_output
            _ATTEMPT_OUTCOME="success"
            return 0
        fi

        if is_runner_failure_event "$line"; then
            runner_exit_code=0
            wait_agent || runner_exit_code=$?
            print_runner_error "runner_failed_event" "$runner_exit_code"
            _EXIT_REASON="runner_failure_event_instream"
            return 0
        fi

        # Проверяем soft timeout — целевое время задачи.
        # ПО УМОЛЧАНИЮ УБИВАЕТ: превышение soft = задача застряла/модель зациклилась
        # (pi крутит turn'ы без лимита, см. retro 2026-06-15). Убийство на soft-timeout
        # экономит токены vs ожидание hard-timeout (раньше soft только предупреждал,
        # и pi сжигал токены ещё soft→hard минут).
        # Env WATCH_SOFT_WARN_ONLY=1 возвращает старое поведение (только warning) для
        # экспериментов/длинных задач, где soft — мягкий ориентир.
        # Таймеры скрипта — ТЕРМИНАЛЬНЫЕ исходы всего запуска: не «timed out»
        # провайдера, повторами не закрываются.
        if [[ -n "$SOFT_TIMEOUT" ]] && [[ $elapsed -ge $SOFT_TIMEOUT ]]; then
            if [[ "${WATCH_SOFT_WARN_ONLY:-0}" == "1" ]]; then
                if [[ -z "${_SOFT_WARNED:-}" ]]; then
                    _SOFT_WARNED=1
                    echo '{"type":"_watch_timeout","reason":"soft","elapsed":'${elapsed}',"limit":'${SOFT_TIMEOUT}'}' >&2
                fi
            else
                echo '{"type":"_watch_timeout","reason":"soft","elapsed":'${elapsed}',"limit":'${SOFT_TIMEOUT}'}' >&2
                _EXIT_REASON="soft_timeout"
                return 0
            fi
        fi

        # Проверяем жёсткий таймаут — УБИВАЕМ
        if [[ $elapsed -ge $EFFECTIVE_HARD ]]; then
            echo '{"type":"_watch_timeout","reason":"hard","elapsed":'${elapsed}',"limit":'${EFFECTIVE_HARD}'}' >&2
            _EXIT_REASON="hard_timeout"
            return 0
        fi
    done < "$PIPE"

        # read вышел по таймауту (тишина) или EOF. При тишине, если процесс активен —
        # не убиваем: логируем и перезапускаем ожидание (ждём до hard-timeout).
        # Живой раннер в ожидании сети (epoll по дереву) — тоже легитимная
        # тишина (Mitigation-B): он idle по CPU/IO, но спит в ep_poll, а не
        # завис; пауза считается локально (last_event_time), поэтому файловая
        # метка/keepalive на эту ветку не влияют. Строгий режим
        # WATCH_STALL_RESPECT_LIVENESS=0 обе подавляющие ветки пропускает и
        # режет по stall как раньше.
        now=$(date +%s)
        elapsed=$((now - last_event_time))
        if [[ $elapsed -ge $STALL_TIMEOUT ]] \
           && [[ "${WATCH_STALL_RESPECT_LIVENESS:-1}" == "1" ]] \
           && kill -0 "${AGENT_PID:-}" 2>/dev/null; then
            if process_is_active "$AGENT_PID"; then
                echo '{"type":"_watch_stall_suppressed","reason":"process_active","gap":'${elapsed}',"limit":'${STALL_TIMEOUT}'}' >&2
                continue
            fi
            # Ветка стоит после process_active: сетевое ожидание имеет смысл
            # различать только для idle-живого процесса. fork на pgrep/cat —
            # только при тишине >= STALL_TIMEOUT, в горячий цикл не попадает.
            if runner_tree_in_network_wait "$AGENT_PID"; then
                echo '{"type":"_watch_stall_suppressed","reason":"network_wait","gap":'${elapsed}',"limit":'${STALL_TIMEOUT}'}' >&2
                continue
            fi
        fi
        break
    done

    # read вернул ошибку — либо stall, либо pipe закрылся
    now=$(date +%s)
    elapsed=$((now - last_event_time))

    if [[ $elapsed -ge $STALL_TIMEOUT ]]; then
        echo '{"type":"_watch_timeout","reason":"stall","stalled":'${elapsed}',"limit":'${STALL_TIMEOUT}'}' >&2
        _EXIT_REASON="stall"
        return 0
    fi

    # Generic-раннер (не pi/codex): событийного контракта нет —
    # успех определяется по exit-коду процесса после закрытия потока.
    if ! is_known_event_runner; then
        runner_exit_code=0
        wait_agent || runner_exit_code=$?
        if [[ $runner_exit_code -eq 0 ]]; then
            _EXIT_REASON="success_exit_code"
            print_filtered_output
            _ATTEMPT_OUTCOME="success"
            return 0
        fi
        print_runner_error "runner_failed" "$runner_exit_code"
        _EXIT_REASON="runner_failed_exit_code"
        return 0
    fi

    # Pipe закрылся без agent_end — считаем запуск некорректным
    runner_exit_code=0
    wait_agent || runner_exit_code=$?
    if [[ $runner_exit_code -ne 0 ]]; then
        print_runner_error "runner_failed" "$runner_exit_code"
        _EXIT_REASON="runner_failed_pipe_closed"
        return 0
    fi

    if outfile_has_success_event; then
        # Аналог пути agent_end в потоке: success-event в outfile при отказе
        # последнего хода ассистента — не успех (детект только для pi).
        if record_assistant_failure; then
            _ATTEMPT_OUTCOME="classified_failure"
            return 0
        fi
        _EXIT_REASON="success_outfile"
        print_filtered_output
        _ATTEMPT_OUTCOME="success"
        return 0
    fi

    if outfile_has_failure_event; then
        print_runner_error "runner_failed_event" "$runner_exit_code"
        _EXIT_REASON="runner_failure_event_outfile"
        return 0
    fi

    if [[ "$RUNNER" == "pi" ]]; then
        print_runner_error "missing_agent_end" "$runner_exit_code"
    else
        print_runner_error "missing_success_event" "$runner_exit_code"
    fi
    _EXIT_REASON="missing_agent_end"
    return 0
}

apply_proxy_env_defaults

# Для generic-раннера (не pi/codex) событийные фильтры text/tools/files недоступны:
# формат потока неизвестен, парсить его скрипт не может.
if ! is_known_event_runner && [[ "$OUTPUT" != "raw" ]]; then
    echo "Предупреждение: для раннера '$RUNNER' нет событийных фильтров (известны только pi, codex) — формат вывода '$OUTPUT' вернёт пустой результат" >&2
fi

# Вычисляем таймауты: soft — основной, hard — абсолютный потолок.
# SOFT_TIMEOUT обязателен, hard не может быть < soft.
# Если -m не задан явно, hard = max(soft*2, 1800).
# ОБЩИЕ НА ВЕСЬ ЗАПУСК: вычисляются ОДИН РАЗ до цикла попыток и НЕ продлеваются
# на повторах (скрытое умножение бюджета отклонено решением владельца):
# пауза повтора ограничена оставшимся бюджетом, пробуждения за пределами
# потолка не происходит. stall — наоборот, новая база liveness на каждую
# попытку (prepare_attempt_resources). Отсчёт с первого START_TIME.
EFFECTIVE_HARD=${HARD_TIMEOUT}
if [[ -n "$SOFT_TIMEOUT" ]]; then
    computed_hard=$((SOFT_TIMEOUT * 2))
    if [[ $computed_hard -gt $EFFECTIVE_HARD ]]; then
        EFFECTIVE_HARD=$computed_hard
    fi
fi

START_TIME=$(date +%s)
STREAM_RAW=false
has_format raw && STREAM_RAW=true

# ============================================================================
# ДИСПЕТЧЕР ПОВТОРОВ И РЕЗЕРВНЫХ ПРОФИЛЕЙ
# (TASK-feat-watch-subagent-transient-retry + TASK-feat-runner-provider-fallback).
# Переход выполняется ТОЛЬКО для insufficient_quota и строго между попытками:
# run_agent_attempt() уже вернул управление после finish_agent_attempt().
# Временные отказы используют прежний backoff и никогда не ведут на резерв.
# ============================================================================

# Общий soft/hard-бюджет запуска. Глобалы now/hard_remaining/soft_remaining
# дополнительно используются расчётом паузы повтора. Исчерпание бюджета —
# терминальный _watch_timeout: ни повтор, ни резерв после него не запускаются.
check_run_time_budget() {
    now=$(date +%s)
    hard_remaining=$((START_TIME + EFFECTIVE_HARD - now))
    soft_remaining=""
    if [[ -n "${SOFT_TIMEOUT:-}" && "${WATCH_SOFT_WARN_ONLY:-0}" != "1" ]]; then
        soft_remaining=$((START_TIME + SOFT_TIMEOUT - now))
        if (( soft_remaining < 1 )); then
            echo '{"type":"_watch_timeout","reason":"soft","elapsed":'$((now - START_TIME))',"limit":'${SOFT_TIMEOUT}'}' >&2
            _EXIT_REASON="soft_timeout"
            exit 1
        fi
    fi
    if (( hard_remaining < 1 )); then
        echo '{"type":"_watch_timeout","reason":"hard","elapsed":'$((now - START_TIME))',"limit":'${EFFECTIVE_HARD}'}' >&2
        _EXIT_REASON="hard_timeout"
        exit 1
    fi
}

# Активировать следующий элемент уже разобранного TO_PROFILE_CHAIN_V1.
# Повторный резолв chains.yaml не выполняется: конверт зафиксирован на старте.
# Метаданные и слот промпта — свойства команды, поэтому пересчитываются здесь;
# build_runner_command() и redacted_runner_cmd() переиспользуются без копий.
activate_fallback_profile() {
    local index="$1"
    local previous_exit_reason="$_EXIT_REASON"

    # Вся цепочка уже проверена на старте. Если поздняя активация всё же
    # обнаружила повреждение, сводка обязана назвать ошибку профиля, не unknown.
    _EXIT_REASON="fallback_profile_invalid"
    select_profile_command "$index"
    validate_user_prompt_slots "резервном командном профиле"
    RUNNER="$PROFILE_RUNNER"
    PROVIDER="$PROFILE_PROVIDER"
    MODEL="$PROFILE_MODEL"
    REASONING="$PROFILE_REASONING"

    PROFILE_HAS_USER_PROMPT_SLOT=false
    USER_PROMPT_ARG_INDEX=-1
    if (( USER_PROMPT_SLOT_COUNT == 1 )); then
        PROFILE_HAS_USER_PROMPT_SLOT=true
    fi
    warn_pi_profile_without_jsonl_flags

    ACTIVE_PROFILE_LABEL="${PROFILE_NAME:-fallback${index}}"
    _EXIT_REASON="$previous_exit_reason"
}

RETRY_ATTEMPTS_TOTAL=$((RETRY_MAX_RETRIES + 1))
RUN_ATTEMPTS_TOTAL=0
RUN_RETRIES_TOTAL=0
RUN_FALLBACKS_TOTAL=0
FALLBACK_USED=no
ACTIVE_PROFILE_LABEL="${PROFILE_NAME:-primary}"
FALLBACK_TRAVERSED_PROFILES="$ACTIVE_PROFILE_LABEL"
_profile_index=0
_retry_attempt=1
while true; do
    # Глобальный номер запуска — одновременно счётчик сводки и монотонный
    # номер attempt-NNN/. Отображаемый attempt=k/N остаётся per-command.
    RUN_ATTEMPTS_TOTAL=$((RUN_ATTEMPTS_TOTAL + 1))
    if (( _retry_attempt > 1 )); then
        RUN_RETRIES_TOTAL=$((RUN_RETRIES_TOTAL + 1))
    fi
    prepare_attempt_resources "$_retry_attempt" "$RUN_ATTEMPTS_TOTAL"
    run_agent_attempt "$_retry_attempt" "$RETRY_ATTEMPTS_TOTAL"

    if [[ "$_ATTEMPT_OUTCOME" == "success" ]]; then
        exit 0
    fi
    if [[ "$_ATTEMPT_OUTCOME" != "classified_failure" ]]; then
        # terminal: исход всего запуска (ошибка напечатана, reason установлен).
        exit 1
    fi

    if [[ "${_ASSISTANT_ERROR_CODE}" == "insufficient_quota" ]]; then
        if (( _profile_index + 1 < PROFILE_CHAIN_LENGTH )); then
            # Общие soft/hard не продлеваются переходом: за пределами бюджета
            # новая команда не стартует, а запуск завершается таймером скрипта.
            check_run_time_budget

            _fallback_from="$ACTIVE_PROFILE_LABEL"
            activate_fallback_profile "$((_profile_index + 1))"
            _profile_index=$((_profile_index + 1))
            RUN_FALLBACKS_TOTAL=$((RUN_FALLBACKS_TOTAL + 1))
            FALLBACK_USED=yes
            FALLBACK_TRAVERSED_PROFILES+=" → ${ACTIVE_PROFILE_LABEL}"

            # Причина относится к предыдущей команде; prepare_attempt_resources()
            # следующей попытки очистит её только после всех записей перехода.
            log_run "fallback_transition from=${_fallback_from} to=${ACTIVE_PROFILE_LABEL} error_class=${_ASSISTANT_ERROR_CLASS} error_code=${_ASSISTANT_ERROR_CODE} text=${_ASSISTANT_ERROR_TEXT:-<empty>}"
            log_run "Предупреждение: работа продолжается на резервном профиле ${ACTIVE_PROFILE_LABEL}; причина: insufficient_quota"
            build_runner_command
            log_run "fallback_profile_active profile=${ACTIVE_PROFILE_LABEL} runner=${RUNNER} provider=${PROVIDER:-<none>} model=${MODEL:-<none>} reasoning=${REASONING:-<none>}"
            log_run "fallback_runner_cmd: $(redacted_runner_cmd)"
            echo "Предупреждение: работа продолжается на резервном профиле ${ACTIVE_PROFILE_LABEL}; причина: insufficient_quota" >&2
            # Промежуточное машинное событие — НЕ _watch_error: запуск ещё может
            # завершиться успехом на резервной команде.
            echo "{\"type\":\"_watch_fallback\",\"from\":\"${_fallback_from}\",\"to\":\"${ACTIVE_PROFILE_LABEL}\",\"error_class\":\"${_ASSISTANT_ERROR_CLASS}\",\"error_code\":\"${_ASSISTANT_ERROR_CODE}\",\"attempts_total\":${RUN_ATTEMPTS_TOTAL}}" >&2

            # Новая команда получает полный независимый бюджет повторов 2/3;
            # глобальные attempts_total и attempt-NNN/ при этом не сбрасываются.
            _retry_attempt=1
            continue
        fi

        if (( PROFILE_CHAIN_LENGTH > 1 )); then
            # Настроенная цепочка пройдена до конца, последняя команда тоже
            # отказала по квоте. Последняя классификация остаётся в _watch_error.
            log_run "fallback_exhausted profiles=${FALLBACK_TRAVERSED_PROFILES} error_class=${_ASSISTANT_ERROR_CLASS} error_code=${_ASSISTANT_ERROR_CODE} text=${_ASSISTANT_ERROR_TEXT:-<empty>}"
            print_runner_error "fallback_exhausted" 0
            print_assistant_error_text
            echo "Резервные профили исчерпаны: ${FALLBACK_TRAVERSED_PROFILES}; последний отказ: insufficient_quota: ${_ASSISTANT_ERROR_TEXT:-<empty>}" >&2
            _EXIT_REASON="fallback_exhausted"
            exit 1
        fi

        # Старой конфигурации без списка резервов — прежний терминальный код.
        report_assistant_failure 0
        exit 1
    fi

    # Остальные неповторяемые отказы ассистента: access_denied, agent_error и
    # unknown сохраняют прежний agent_error_event без резерва и повторов.
    case "${_ASSISTANT_ERROR_CODE}" in
        network_timeout|connection_reset|rate_limit|server_error|overloaded) ;;
        *)
            report_assistant_failure 0
            exit 1
            ;;
    esac

    # Временный отказ провайдера: повтор той же команды или исчерпание повторов.
    if (( _retry_attempt > RETRY_MAX_RETRIES )); then
        # Исчерпание повторов НЕ является поводом для перехода на резерв,
        # в том числе когда временный отказ произошёл уже на резервной команде.
        print_runner_error "provider_retries_exhausted" 0
        print_assistant_error_text
        _EXIT_REASON="provider_retries_exhausted"
        exit 1
    fi

    # Перед расчётом паузы проверяем тот же общий бюджет, что и перед
    # переходом; помощник также возвращает hard_remaining/soft_remaining.
    check_run_time_budget

    # Пауза повтора: 2с → 4с (множитель 2), ограничена оставшимся soft/hard-
    # бюджетом. Не используем 2 ** N: на больших WATCH_RETRY_MAX_RETRIES степень
    # переполняет арифметику Bash. Удвоение заранее обрезается потолком без
    # промежуточного переполнения (budget-delay безопасен: оба значения ≥ 0).
    retry_budget=$hard_remaining
    if [[ -n "$soft_remaining" ]] && (( soft_remaining < retry_budget )); then
        retry_budget=$soft_remaining
    fi
    retry_delay=$RETRY_INITIAL_DELAY
    if (( retry_delay > retry_budget )); then
        retry_delay=$retry_budget
    else
        for ((retry_shift = 1; retry_shift < _retry_attempt; retry_shift++)); do
            if (( retry_delay > retry_budget - retry_delay )); then
                retry_delay=$retry_budget
                break
            fi
            retry_delay=$((retry_delay * 2))
        done
    fi

    log_run "retry_scheduled next_attempt=$((_retry_attempt + 1)) reason=${_ASSISTANT_ERROR_CODE} pause=${retry_delay}s"
    # Промежуточное событие повтора — _watch_retry, НЕ _watch_error: _watch_error
    # означает неуспех всего запуска и печатается только при эскалации/исчерпании.
    echo "{\"type\":\"_watch_retry\",\"next_attempt\":$((_retry_attempt + 1)),\"reason\":\"${_ASSISTANT_ERROR_CODE}\",\"error_class\":\"${_ASSISTANT_ERROR_CLASS}\",\"pause\":${retry_delay}}" >&2

    # После журналирования время уже могло перейти на следующую секунду. Повторно
    # ограничиваем паузу фактическим остатком НЕПОСРЕДСТВЕННО перед sleep: даже
    # это исполнение не должно продлевать пробуждение за общий soft/hard-потолок.
    now=$(date +%s)
    retry_budget=$((START_TIME + EFFECTIVE_HARD - now))
    if [[ -n "${SOFT_TIMEOUT:-}" && "${WATCH_SOFT_WARN_ONLY:-0}" != "1" ]]; then
        soft_remaining=$((START_TIME + SOFT_TIMEOUT - now))
        if (( soft_remaining < retry_budget )); then retry_budget=$soft_remaining; fi
    fi
    if (( retry_budget < 0 )); then retry_budget=0; fi
    if (( retry_delay > retry_budget )); then retry_delay=$retry_budget; fi
    sleep "$retry_delay"

    # Повторная проверка общего бюджета после паузы: soft/hard — общие на весь
    # запуск; проснувшись за пределами целевого времени, новую попытку не стартуем.
    check_run_time_budget

    _retry_attempt=$((_retry_attempt + 1))
done
