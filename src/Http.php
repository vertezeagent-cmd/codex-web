<?php

declare(strict_types=1);

namespace CodexWeb;

final class Http
{
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;
    private const MAX_BODY = 2_000_000;

    public static function method(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public static function path(): string
    {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        return is_string($path) && $path !== '' ? rawurldecode($path) : '/';
    }

    public static function query(string $key, string $default = ''): string
    {
        $value = $_GET[$key] ?? $default;
        return is_string($value) ? $value : $default;
    }

    /** Host name from the Host header, lower-cased, without port. */
    public static function hostName(): string
    {
        $raw = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
        if (preg_match('/^\[([^\]]+)\](?::\d+)?$/', $raw, $m) === 1) {
            return $m[1];
        }
        return explode(':', $raw, 2)[0];
    }

    /**
     * Reject unexpected Host headers. A DNS-rebinding page would reach us with
     * its own domain name, while normal use is a literal IP address or localhost.
     */
    public static function guardHost(): void
    {
        $host = self::hostName();
        $ok = $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || in_array($host, (array) Config::get('hosts'), true);
        if (!$ok) {
            http_response_code(421);
            header('Content-Type: text/plain; charset=utf-8');
            echo "Unexpected Host header. Add it to CODEX_WEB_ALLOWED_HOSTS to allow it.\n";
            exit;
        }
    }

    /** Cross-site and CSRF protection for API calls. */
    public static function guardRequest(): void
    {
        $fetchSite = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
        if ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'none'], true)) {
            throw new ApiError('forbidden', 'Cross-site requests are not allowed', 403);
        }
        $method = self::method();
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            if (($_SERVER['HTTP_X_CODEX_WEB'] ?? '') !== '1') {
                throw new ApiError('forbidden', 'Missing client header', 403);
            }
            self::guardOrigin();
        }
    }

    public static function guardOrigin(): void
    {
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin === '') {
            return;
        }
        $parts = parse_url($origin);
        $authority = strtolower(($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : ''));
        $expected = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($authority === '' || $authority !== $expected) {
            throw new ApiError('forbidden', 'Origin mismatch', 403);
        }
    }

    public static function securityHeaders(bool $page = false): void
    {
        header('X-Content-Type-Options: nosniff');
        // same-origin (not no-referrer): browsers then send the real Origin on form posts instead of "null".
        header('Referrer-Policy: same-origin');
        header('X-Frame-Options: DENY');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Resource-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        if ($page) {
            header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
                . "img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; manifest-src 'self'; "
                . "base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
        }
    }

    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, self::JSON_FLAGS);
        exit;
    }

    public static function error(ApiError $e): never
    {
        self::json(['error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]], $e->status);
    }

    /** Decoded JSON request body. */
    public static function body(): array
    {
        $raw = (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        if (strlen($raw) > self::MAX_BODY) {
            throw new ApiError('too_large', 'Request body is too large', 413);
        }
        if ($raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new ApiError('bad_json', 'Invalid JSON body', 400);
        }
        return $data;
    }

    public static function redirect(string $to): never
    {
        header('Location: ' . $to, true, 303);
        exit;
    }

    /** Remove every output buffer so streamed bytes leave immediately. */
    public static function unbuffer(): void
    {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        @ini_set('zlib.output_compression', '0');
        @ini_set('implicit_flush', '1');
        ob_implicit_flush(true);
    }
}
