<?php

declare(strict_types=1);

/**
 * Minimal PSR-4-style autoloader for Config\ and App\ namespaces.
 * Keeps the backend 100% framework- and Composer-free.
 */
spl_autoload_register(static function (string $class): void {
    $root = dirname(__DIR__);

    $prefixes = [
        'Config\\' => $root . '/config/',
        'App\\Core\\' => $root . '/app/core/',
        'App\\Helpers\\' => $root . '/app/helpers/',
        'App\\Middleware\\' => $root . '/app/middleware/',
        'App\\Models\\' => $root . '/app/models/',
        'App\\Services\\' => $root . '/app/services/',
        'App\\Controllers\\' => $root . '/app/controllers/',
    ];

    foreach ($prefixes as $prefix => $baseDir) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }

        $relativeClass = substr($class, strlen($prefix));
        $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

        if (is_file($file)) {
            require_once $file;
        }
        return;
    }
});
