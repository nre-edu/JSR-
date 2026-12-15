<?php
declare(strict_types=1);

namespace Jsr;

/** Configuration, paths and error handling. */
final class App
{
    private static array $config = [];
    private static bool $booted = false;

    public static function boot(?array $config = null): void
    {
        self::$config = $config ?? self::loadConfig();
        self::$booted = true;
        date_default_timezone_set('UTC');
        mb_internal_encoding('UTF-8');

        $dev = self::isDev();
        error_reporting(E_ALL);
        ini_set('display_errors', $dev ? '1' : '0');
        ini_set('log_errors', '1');
        $logDir = self::storagePath('logs');
        if (is_dir($logDir) && is_writable($logDir)) {
            ini_set('error_log', $logDir . '/php-error.log');
        }
    }

    private static function loadConfig(): array
    {
        $file = getenv('JSR_CONFIG') ?: JSR_ROOT . '/config/config.php';
        if (!is_file($file)) {
            http_response_code(503);
            header('Content-Type: text/plain; charset=utf-8');
            exit("JSR is not configured yet. Copy config/config.example.php to config/config.php and fill it in.\n");
        }
        $cfg = require $file;
        if (!is_array($cfg)) {
            throw new \RuntimeException('Config file must return an array.');
        }
        return $cfg;
    }

    /** Dotted lookup: App::config('db.host'). */
    public static function config(string $key, mixed $default = null): mixed
    {
        $value = self::$config;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    public static function isDev(): bool
    {
        return self::config('env', 'production') === 'development';
    }

    public static function storagePath(string $sub = ''): string
    {
        $base = self::config('storage_path') ?: JSR_ROOT . '/storage';
        return rtrim($base, '/') . ($sub !== '' ? '/' . ltrim($sub, '/') : '');
    }

    /** Server-side key for signing small values. config app_secret if set, else derived from the private database settings. */
    public static function secret(): string
    {
        $s = (string) self::config('app_secret', '');
        return $s !== '' ? $s : hash('sha256', 'jsr|' . json_encode(self::config('db')) . '|' . JSR_ROOT);
    }

    public static function log(string $message, array $context = []): void
    {
        $line = sprintf("[%s] %s %s\n", gmdate('c'), $message, $context ? json_encode($context, JSON_UNESCAPED_UNICODE) : '');
        $dir = self::storagePath('logs');
        if (is_dir($dir) && is_writable($dir)) {
            @file_put_contents($dir . '/app.log', $line, FILE_APPEND | LOCK_EX);
        } else {
            error_log(rtrim($line));
        }
    }
}
