<?php

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

// Daty meczów są zapisywane w czasie lokalnym, niezależnie od konfiguracji serwera.
date_default_timezone_set('Europe/Warsaw');

spl_autoload_register(static function (string $class): void {
    $path = __DIR__ . '/' . str_replace('\\', '/', $class) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

require_once __DIR__ . '/Web/helpers.php';
