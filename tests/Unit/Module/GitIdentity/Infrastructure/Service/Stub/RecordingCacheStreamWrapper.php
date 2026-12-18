<?php

declare(strict_types=1);

namespace TaskOrchestrator\Tests\Unit\Module\GitIdentity\Infrastructure\Service\Stub;

/**
 * Тестовый stream wrapper файловой системы с журналом операций.
 *
 * Назначение — доказать порядок операций атомарной записи кеша GitIdentity:
 * `chmod(0600)` обязан выполниться ДО первой записи данных в файл (L1).
 * Перехватывает open/chmod/lock/write/close/rename/unlink/mkdir для схемы
 * `gitidrec://` и хранит журнал в статическом состоянии.
 *
 * Режим `applyChmod = false` имитирует файловую систему, где chmod не
 * изменяет фактические права (вызов успешен, состояние нет): сервис обязан
 * отказаться писать секрет.
 * Режим `chmodFails = true` имитирует сбой системного вызова chmod
 * (stream_metadata возвращает false): сервис обязан уйти в fail-fast
 * до записи секрета.
 * Режим `statFails = true` имитирует отказ чтения метаданных открытого
 * файла (stream_stat возвращает false): сервис не может проверить права
 * дескриптора и обязан уйти в fail-fast до записи секрета.
 */
final class RecordingCacheStreamWrapper
{
    private const string SCHEME_PREFIX = 'gitidrec://';

    /** @var list<string> журнал операций в порядке выполнения */
    private static array $events = [];

    /** @var array<string, array{data: string, mode: int}> состояние «файловой системы» */
    private static array $files = [];

    /** Применять ли chmod к состоянию (false — chmod фиксируется, но не действует). */
    private static bool $applyChmod = true;

    /** Возвращать ли false из stream_metadata на chmod (имитация сбоя системного вызова). */
    private static bool $chmodFails = false;

    /** Возвращать ли false из stream_stat на fstat (имитация отказа чтения метаданных). */
    private static bool $statFails = false;

    public $context;

    private string $currentKey = '';

    private int $position = 0;

    public static function reset(
        bool $applyChmod = true,
        bool $chmodFails = false,
        bool $statFails = false,
    ): void {
        self::$events = [];
        self::$files = [];
        self::$applyChmod = $applyChmod;
        self::$chmodFails = $chmodFails;
        self::$statFails = $statFails;
    }

    /** @return list<string> */
    public static function events(): array
    {
        return self::$events;
    }

    /** @return array<string, array{data: string, mode: int}> */
    public static function files(): array
    {
        return self::$files;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        self::$events[] = 'open:' . $this->key($path);
        $key = $this->key($path);
        if (!isset(self::$files[$key])) {
            self::$files[$key] = ['data' => '', 'mode' => 0o100644];
        }
        $this->currentKey = $key;
        $this->position = 0;

        return true;
    }

    public function stream_read(int $count): string
    {
        return '';
    }

    public function stream_write(string $data): int
    {
        self::$events[] = sprintf('write:%d', strlen($data));
        self::$files[$this->currentKey]['data'] .= $data;
        $this->position += strlen($data);

        return strlen($data);
    }

    public function stream_tell(): int
    {
        return $this->position;
    }

    public function stream_eof(): bool
    {
        return true;
    }

    public function stream_seek(int $offset, int $whence = SEEK_SET): bool
    {
        $this->position = 0;

        return true;
    }

    public function stream_lock(int $operation): bool
    {
        self::$events[] = 'lock';

        return true;
    }

    public function stream_flush(): bool
    {
        return true;
    }

    public function stream_truncate(int $newSize): bool
    {
        self::$files[$this->currentKey]['data'] = substr(self::$files[$this->currentKey]['data'], 0, $newSize);

        return true;
    }

    public function stream_close(): void
    {
        self::$events[] = 'close';
    }

    /**
     * Информация об открытом файле: вызывается fstat() на дескрипторе
     * (в отличие от url_stat(), работающего по пути).
     */
    public function stream_stat(): array|false
    {
        if (self::$statFails) {
            return false;
        }

        return isset(self::$files[$this->currentKey]) ? self::statFor($this->currentKey) : false;
    }

    public function stream_metadata(string $path, int $option, mixed $value): bool
    {
        if ($option !== STREAM_META_ACCESS) {
            return false;
        }
        self::$events[] = sprintf('chmod:%o:%s', $value, $this->key($path));
        if (self::$chmodFails) {
            return false;
        }
        if (self::$applyChmod && isset(self::$files[$this->key($path)])) {
            self::$files[$this->key($path)]['mode'] = 0o100000 | $value;
        }

        return true;
    }

    public function url_stat(string $path, int $flags): array|false
    {
        $key = $this->key($path);

        return isset(self::$files[$key]) ? self::statFor($key) : false;
    }

    public function mkdir(string $path, int $mode, int $options): bool
    {
        self::$events[] = 'mkdir:' . $this->key($path);
        self::$files[$this->key($path)] = ['data' => '', 'mode' => 0o040000 | $mode];

        return true;
    }

    public function rename(string $pathFrom, string $pathTo): bool
    {
        self::$events[] = 'rename';
        $fromKey = $this->key($pathFrom);
        $toKey = $this->key($pathTo);
        if (!isset(self::$files[$fromKey])) {
            return false;
        }
        self::$files[$toKey] = self::$files[$fromKey];
        unset(self::$files[$fromKey]);

        return true;
    }

    public function unlink(string $path): bool
    {
        self::$events[] = 'unlink:' . $this->key($path);
        unset(self::$files[$this->key($path)]);

        return true;
    }

    public function rmdir(string $path, int $options): bool
    {
        unset(self::$files[$this->key($path)]);

        return true;
    }

    private function key(string $path): string
    {
        return str_replace(self::SCHEME_PREFIX, '', $path);
    }

    /**
     * @return array<int|string, int>
     */
    private static function statFor(string $key): array
    {
        $file = self::$files[$key];

        return [
            0 => 0,
            1 => 0,
            2 => $file['mode'],
            3 => 0,
            4 => 0,
            5 => 0,
            6 => 0,
            7 => strlen($file['data']),
            8 => 0,
            9 => 0,
            10 => 0,
            11 => -1,
            12 => -1,
            'dev' => 0,
            'ino' => 0,
            'mode' => $file['mode'],
            'nlink' => 0,
            'uid' => 0,
            'gid' => 0,
            'rdev' => 0,
            'size' => strlen($file['data']),
            'atime' => 0,
            'mtime' => 0,
            'ctime' => 0,
            'blksize' => -1,
            'blocks' => -1,
        ];
    }
}
