<?php

declare(strict_types=1);

namespace CodexWeb;

/**
 * Tiny JSON file store with atomic writes and one global lock for
 * read-modify-write cycles. Everything lives under the data directory.
 */
final class Store
{
    private static int $lockDepth = 0;
    /** @var resource|null */
    private static $lockHandle = null;

    public static function root(): string
    {
        $root = Config::str('data');
        if (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root)) {
            throw new ApiError('storage', 'Cannot create the data directory: ' . $root, 500);
        }
        return $root;
    }

    /** Absolute path of a sub-directory, created on demand. */
    public static function dir(string $sub): string
    {
        $path = self::root() . '/' . trim($sub, '/');
        if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) {
            throw new ApiError('storage', 'Cannot create directory: ' . $path, 500);
        }
        return $path;
    }

    public static function id(): string
    {
        return bin2hex(random_bytes(8));
    }

    public static function validId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[a-f0-9]{16}$/', $id) === 1;
    }

    public static function read(string $path, mixed $default = null): mixed
    {
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return $default;
        }
        $data = json_decode($raw, true);
        return $data === null ? $default : $data;
    }

    public static function write(string $path, mixed $data): void
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT);
        if ($json === false) {
            throw new ApiError('storage', 'Cannot encode data', 500);
        }
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $json) === false) {
            throw new ApiError('storage', 'Cannot write: ' . $path, 500);
        }
        @chmod($tmp, 0600);
        $renamed = false;
        for ($attempt = 0; $attempt < 8 && !$renamed; $attempt++) {
            $renamed = @rename($tmp, $path);
            if (!$renamed) {
                usleep(25_000);
            }
        }
        if (!$renamed) {
            @unlink($tmp);
            throw new ApiError('storage', 'Cannot replace: ' . $path, 500);
        }
    }

    /**
     * Run $fn while holding the global lock. Re-entrant within one process.
     *
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public static function locked(callable $fn): mixed
    {
        if (self::$lockDepth > 0) {
            self::$lockDepth++;
            try {
                return $fn();
            } finally {
                self::$lockDepth--;
            }
        }
        $handle = fopen(self::root() . '/.lock', 'cb');
        if ($handle === false) {
            throw new ApiError('storage', 'Cannot open the lock file', 500);
        }
        flock($handle, LOCK_EX);
        self::$lockHandle = $handle;
        self::$lockDepth = 1;
        try {
            return $fn();
        } finally {
            self::$lockDepth = 0;
            self::$lockHandle = null;
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
