<?php

declare(strict_types=1);

namespace CodexWeb;

if (PHP_VERSION_ID < 80100) {
    fwrite(STDERR, "Codex Web requires PHP 8.1 or newer.\n");
    exit(1);
}

spl_autoload_register(static function (string $class): void {
    $prefix = __NAMESPACE__ . '\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

Config::load();
