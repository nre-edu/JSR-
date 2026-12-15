<?php
declare(strict_types=1);

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('JSR needs PHP 8.1 or newer.');
}

define('JSR_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'Jsr\\')) {
        return;
    }
    $file = JSR_ROOT . '/app/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require JSR_ROOT . '/app/helpers.php';

Jsr\App::boot();
