<?php

/**
 * HTTPS→HTTP прокси-мост для CodexAgentRunner.
 *
 * Запускается как отдельный PHP-процесс через proc_open из HttpsProxyBridge.
 * Слушает на 127.0.0.1:0 (ОС назначает свободный порт), принимает HTTP CONNECT-запросы
 * и пересылает их через TLS на upstream HTTPS-прокси.
 *
 * Причина существования моста: клиент раннера (reqwest в codex CLI, а также клиент pi)
 * не поддерживает схему https:// у прокси. Поэтому раннеру подставляется локальный
 * http:// URL моста, а мост сам ходит на upstream через TLS с Proxy-Authorization.
 *
 * Причина переработки (замена прежней реализации): старый мост после pcntl_fork
 * перекачивал данные туннеля в родительском процессе — цикл приёма
 * stream_socket_accept блокировался на всё время жизни туннеля, и параллельные
 * CONNECT-соединения клиента ждали в очереди до клиентского таймаута (в оркестрации
 * проявлялось как `terminated: other side closed (UND_ERR_SOCKET)` на длинных шагах
 * сабагентов с множеством одновременных соединений). Кроме того, fallback-режим
 * обрывал любой туннель абсолютным лимитом 300 с независимо от активности.
 *
 * Модель параллельности (process-per-connection):
 * — родитель: цикл stream_socket_accept → pcntl_fork → сразу возврат к приёму новых
 *   соединений (один туннель никогда не блокирует приём следующих);
 * — ребёнок: полный жизненный цикл одного соединения — CONNECT-рукопожатие с upstream
 *   и двунаправленная пересылка данных до EOF/ошибки любой из сторон.
 *
 * При неудачном pcntl_fork (например, исчерпан лимит процессов) соединению
 * отказывается явно — HTTP 503 и закрытие сокета, причина в stderr моста
 * (handleForkFailure). Inline-обслуживание туннеля в родителе недопустимо:
 * оно блокирует accept-цикл и возвращает дефект «мост без параллельности»
 * (см. TD-1 архитектурного ревью от 2026-12-04).
 *
 * Пересылка данных: per-direction pending-буфер записи. Частичная запись fwrite на
 * non-blocking потоке не теряет остаток — он дописывается, когда получатель снова
 * готов принимать (сокет в write-наборе stream_select). Чтение из источника
 * приостановлено, пока буфер его направления не опустеет (backpressure) — иначе
 * остаток выбрасывался бы молча и портил TLS-поток (регрессия CR-1 задачи
 * TASK-fix-proxy-bridge-concurrent-connections).
 *
 * Реап дочерних процессов: SIGCHLD (async-сигналы) + pcntl_waitpid(..., WNOHANG) в
 * обработчике и периодическая зачистка в цикле приёма — зомби не накапливаются.
 * SIGTERM родителя пересылается всем детям — «осиротевших» процессов моста не остаётся.
 *
 * Лимит времени жизни туннеля: абсолютного лимита нет. Туннель закрывается по EOF/ошибке
 * любой из сторон либо по idle-таймауту BRIDGE_IDLE_TIMEOUT секунд без трафика в ОБЕ
 * стороны (по умолчанию 900 с — заведомо больше времени штатного длинного шага агента;
 * 0 = туннель без idle-лимита).
 *
 * Fallback без pcntl: единый stream_select над слушателем и всеми активными туннелями.
 * Туннели обслуживаются параллельно; фазы рукопожатия нового соединения последовательны
 * (до ~25 с worst-case при недоступном upstream) — документированное ограничение режима.
 * Второе ограничение fallback-режима: под stream_select лежит классический select() с
 * потолком FD_SETSIZE (~1024 дескрипторов на типичном Linux). Каждый туннель занимает
 * два дескриптора плюс слушатель — при очень большом числе одновременных туннелей
 * дескрипторы выше потолка молча выпадают из наблюдения. Штатная нагрузка моста
 * (десятки соединений) потолка не достигает.
 *
 * Структура: этот файл — точка входа (чтение env, запуск режима); все функции
 * и константы — в bridge-functions.php рядом (файл без побочных эффектов, включаемый
 * также юнит-тестами).
 *
 * Конфигурация передаётся через environment variables:
 *   BRIDGE_UPSTREAM_HOST   — хост upstream HTTPS-прокси
 *   BRIDGE_UPSTREAM_PORT   — порт upstream HTTPS-прокси
 *   BRIDGE_AUTH_HEADER     — заголовок Proxy-Authorization (пустая строка если не нужен)
 *   BRIDGE_CONNECT_TIMEOUT — таймаут соединения с upstream (секунды)
 *   BRIDGE_HOST            — локальный адрес моста (обычно 127.0.0.1)
 *   BRIDGE_IDLE_TIMEOUT    — idle-таймаут туннеля в секундах (по умолчанию 900; 0 = без лимита)
 *
 * @see \TaskOrchestrator\Common\Module\AgentRunner\Infrastructure\Service\Codex\HttpsProxyBridge
 */

declare(strict_types=1);

require __DIR__ . '/bridge-functions.php';

$upstreamHost = getenv('BRIDGE_UPSTREAM_HOST');
$upstreamPort = getenv('BRIDGE_UPSTREAM_PORT');
$authHeader = getenv('BRIDGE_AUTH_HEADER');
$connectTimeout = (int) getenv('BRIDGE_CONNECT_TIMEOUT');
$bridgeHost = getenv('BRIDGE_HOST');

if ($upstreamHost === false || $upstreamPort === false || $bridgeHost === false) {
    fwrite(STDERR, "Bridge: missing required environment variables.\n");
    exit(1);
}

if ($connectTimeout <= 0) {
    $connectTimeout = 15;
}

$idleTimeoutRaw = getenv('BRIDGE_IDLE_TIMEOUT');
$idleTimeoutSec = ($idleTimeoutRaw === false || $idleTimeoutRaw === '')
    ? BRIDGE_DEFAULT_IDLE_TIMEOUT
    : max(0, (int) $idleTimeoutRaw);

// Отсутствующий заголовок авторизации эквивалентен пустому (см. контракт env-переменных)
$authHeader = $authHeader === false ? '' : $authHeader;

// ─── TCP Server ────────────────────────────────────────────────────────

$server = @stream_socket_server('tcp://' . $bridgeHost . ':0', $errno, $errstr);
if ($server === false) {
    fwrite(STDERR, "Bridge: cannot create server: $errstr ($errno)\n");
    exit(1);
}

$addr = stream_socket_get_name($server, false);
$localPort = (int) parse_url('tcp://' . ($addr !== false ? $addr : ''), PHP_URL_PORT);
echo "PORT:{$localPort}\n";
flush();

$upstreamPort = (int) $upstreamPort;

if (function_exists('pcntl_fork')) {
    runForkedAcceptLoop($server, $upstreamHost, $upstreamPort, $authHeader, $connectTimeout, $idleTimeoutSec);
} else {
    runSelectLoop($server, $upstreamHost, $upstreamPort, $authHeader, $connectTimeout, $idleTimeoutSec);
}
