<?php

declare(strict_types=1);

namespace CodexWeb;

/** Server-rendered HTML pages. */
final class Page
{
    public static function app(): never
    {
        $lang = Lang::resolve();
        $languages = Lang::available();
        $dir = $languages[$lang]['dir'] ?? 'ltr';
        $strings = Lang::strings($lang);

        $boot = [
            'version' => Config::str('version'),
            'title' => Config::str('title'),
            'lang' => $lang,
            'dir' => $dir,
            'languages' => array_map(static fn(array $l): string => $l['name'], $languages),
            'strings' => $strings,
            'auth' => Auth::enabled(),
            'defaults' => Config::defaults(),
            'serverTime' => time(),
            'transport' => self::transport(),
            'credit' => Config::get('credit') ? Config::AUTHOR + ['logo' => is_file(Config::str('root') . '/public/assets/icons/instagram.svg')] : null,
        ];
        self::render('app', [
            'lang' => $lang,
            'dir' => $dir,
            't' => $strings,
            'title' => Config::str('title'),
            'credit' => $boot['credit'],
            'boot' => json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        ]);
    }

    /**
     * Live updates use server-sent events when the server can serve several
     * requests at once. PHP's built-in server on Windows is single threaded, so
     * the browser polls there instead.
     */
    public static function transport(): string
    {
        if (Proc::isWindows()) {
            return 'poll';
        }
        if (PHP_SAPI === 'cli-server' && (int) getenv('PHP_CLI_SERVER_WORKERS') < 2) {
            return 'poll';
        }
        return 'sse';
    }

    public static function login(?string $error = null): never
    {
        $lang = Lang::resolve();
        $languages = Lang::available();
        self::render('login', [
            'lang' => $lang,
            'dir' => $languages[$lang]['dir'] ?? 'ltr',
            't' => Lang::strings($lang),
            'title' => Config::str('title'),
            'credit' => Config::get('credit') ? Config::AUTHOR + ['logo' => is_file(Config::str('root') . '/public/assets/icons/instagram.svg')] : null,
            'error' => $error,
        ], 401);
    }

    public static function manifest(): never
    {
        $lang = Lang::resolve();
        $languages = Lang::available();
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: no-cache');
        echo json_encode([
            'name' => Config::str('title'),
            'short_name' => Config::str('title'),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'lang' => $lang,
            'dir' => $languages[$lang]['dir'] ?? 'ltr',
            'background_color' => '#121218',
            'theme_color' => '#121218',
            'icons' => [
                ['src' => '/assets/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/assets/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/assets/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** @param array<string,mixed> $vars */
    private static function render(string $view, array $vars, int $status = 200): never
    {
        Http::securityHeaders(true);
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        extract($vars, EXTR_SKIP);
        $e = static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $asset = static function (string $path): string {
            $file = Config::str('root') . '/public' . $path;
            return $path . '?v=' . (is_file($file) ? filemtime($file) : Config::str('version'));
        };
        require Config::str('root') . '/views/' . $view . '.php';
        exit;
    }
}
