<?php

declare(strict_types=1);

namespace CodexWeb;

/**
 * Runtime configuration. Everything is driven by environment variables
 * (optionally loaded from a .env file in the project root).
 */
final class Config
{
    public const SANDBOXES = ['read-only', 'workspace-write', 'danger-full-access'];
    public const EFFORTS = ['', 'minimal', 'low', 'medium', 'high', 'xhigh'];

    /** @var array<string, mixed> */
    private static array $values = [];

    public static function load(): void
    {
        $root = dirname(__DIR__);
        self::loadDotEnv($root . '/.env');

        $home = self::home();
        $sandbox = self::env('CODEX_WEB_SANDBOX', 'workspace-write');
        if (!in_array($sandbox, self::SANDBOXES, true)) {
            $sandbox = 'workspace-write';
        }
        $cwd = self::env('CODEX_WEB_CWD', $home);
        $real = realpath($cwd);

        self::$values = [
            'root' => $root,
            'version' => trim((string) @file_get_contents($root . '/VERSION')) ?: '0.0.0',
            'data' => rtrim(self::env('CODEX_WEB_HOME', $home . '/.codex-web'), '/'),
            'codex_bin' => self::env('CODEX_BIN', 'codex'),
            'token' => self::env('CODEX_WEB_TOKEN'),
            'cwd' => $real !== false && is_dir($real) ? $real : $home,
            'sandbox' => $sandbox,
            'model' => self::env('CODEX_WEB_MODEL'),
            'title' => self::env('CODEX_WEB_TITLE', 'Codex Web'),
            'lang' => self::env('CODEX_WEB_LANG', 'auto'),
            'hosts' => array_values(array_filter(array_map(
                static fn(string $h): string => strtolower(trim($h)),
                explode(',', self::env('CODEX_WEB_ALLOWED_HOSTS')),
            ))),
            'max_upload_mb' => max(1, (int) self::env('CODEX_WEB_MAX_UPLOAD_MB', '50')),
            'max_seconds' => max(0, (int) self::env('CODEX_WEB_MAX_SECONDS', '0')),
            'extra_args' => self::env('CODEX_WEB_EXTRA_ARGS'),
            'credit' => self::env('CODEX_WEB_HIDE_CREDIT') === '' || self::env('CODEX_WEB_HIDE_CREDIT') === '0',
        ];
    }

    public static function get(string $key): mixed
    {
        return self::$values[$key] ?? null;
    }

    public static function str(string $key): string
    {
        return (string) (self::$values[$key] ?? '');
    }

    public static function int(string $key): int
    {
        return (int) (self::$values[$key] ?? 0);
    }

    /** Default per-chat settings. */
    public static function defaults(): array
    {
        return [
            'model' => self::str('model'),
            'effort' => '',
            'sandbox' => self::str('sandbox'),
            'cwd' => self::str('cwd'),
        ];
    }

    /** Author credit shown in the footer, the README and the launcher banner. */
    public const AUTHOR = [
        'handle' => 'medou.20',
        'url' => 'https://www.instagram.com/medou.20',
    ];

    /** Home directory of the current user on Linux, macOS, Termux and Windows. */
    public static function home(): string
    {
        foreach (['HOME', 'USERPROFILE'] as $key) {
            $value = self::env($key);
            if ($value !== '') {
                return $value;
            }
        }
        $drive = self::env('HOMEDRIVE');
        $path = self::env('HOMEPATH');
        return $drive !== '' && $path !== '' ? $drive . $path : sys_get_temp_dir();
    }

    public static function env(string $key, string $default = ''): string
    {
        $value = getenv($key);
        return ($value === false || $value === '') ? $default : (string) $value;
    }

    private static function loadDotEnv(string $file): void
    {
        if (!is_file($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }
            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
                $value = substr($value, 1, -1);
            }
            if (getenv($key) === false) {
                putenv($key . '=' . $value);
            }
        }
    }
}
