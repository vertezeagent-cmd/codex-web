<?php

declare(strict_types=1);

namespace CodexWeb;

/**
 * Optional shared-token authentication. When CODEX_WEB_TOKEN is empty the
 * server is open, which is only safe while it is bound to a loopback address.
 */
final class Auth
{
    private const COOKIE = 'cw_auth';

    public static function enabled(): bool
    {
        return Config::str('token') !== '';
    }

    public static function check(): bool
    {
        if (!self::enabled()) {
            return true;
        }
        $cookie = $_COOKIE[self::COOKIE] ?? '';
        if (is_string($cookie) && $cookie !== '' && hash_equals(self::cookieValue(), $cookie)) {
            return true;
        }
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        if (stripos($header, 'Bearer ') === 0) {
            return hash_equals(Config::str('token'), trim(substr($header, 7)));
        }
        return false;
    }

    /** Try to sign in with a token; sets the session cookie on success. */
    public static function login(string $token): bool
    {
        if (!self::enabled()) {
            return true;
        }
        if ($token === '' || !hash_equals(Config::str('token'), $token)) {
            usleep(800_000);
            return false;
        }
        setcookie(self::COOKIE, self::cookieValue(), [
            'expires' => time() + 60 * 60 * 24 * 30,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        return true;
    }

    private static function cookieValue(): string
    {
        return hash_hmac('sha256', 'codex-web-session', Config::str('token'));
    }
}
