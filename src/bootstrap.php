<?php

declare(strict_types=1);

/**
 * Manual PSR-4 autoloader supaya prototype bisa dijalankan tanpa `composer install`.
 * Untuk environment dev penuh (dengan PHPUnit dsb.), pakai composer autoload biasa.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    $baseDir = __DIR__ . '/';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = $baseDir . str_replace('\\', '/', $relative) . '.php';

    if (is_file($file)) {
        require $file;
    }
});
