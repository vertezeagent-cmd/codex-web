<?php

declare(strict_types=1);

/**
 * Front controller. Used as the router script of PHP's built-in server:
 *   php -S 127.0.0.1:8765 -t public public/index.php
 * It also works behind Apache or nginx when every request is rewritten here.
 */

require __DIR__ . '/../src/bootstrap.php';

use CodexWeb\Api;
use CodexWeb\Auth;
use CodexWeb\Http;
use CodexWeb\Page;

$path = Http::path();

if (PHP_SAPI === 'cli-server' && $path !== '/') {
    $file = realpath(__DIR__ . $path);
    if ($file !== false && is_file($file) && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) && !str_ends_with($file, '.php')) {
        return false;
    }
}

Http::guardHost();

if (str_starts_with($path, '/api/')) {
    Api::dispatch($path);
}

if ($path === '/manifest.webmanifest') {
    Page::manifest();
}

if ($path === '/login' && Http::method() === 'POST') {
    Http::securityHeaders(true);
    try {
        Http::guardOrigin();
    } catch (\CodexWeb\ApiError) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Blocked: the request did not come from this page (Origin mismatch).\n";
        exit;
    }
    $token = is_string($_POST['token'] ?? null) ? trim($_POST['token']) : '';
    if (Auth::login($token)) {
        Http::redirect('/');
    }
    Page::login('invalid');
}

if ($path === '/') {
    $query = $_GET['token'] ?? null;
    if (is_string($query) && $query !== '' && Auth::enabled() && Auth::login($query)) {
        Http::redirect('/');
    }
    if (!Auth::check()) {
        Page::login();
    }
    Page::app();
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo "Not found\n";
