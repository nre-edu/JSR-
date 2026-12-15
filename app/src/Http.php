<?php
declare(strict_types=1);

namespace Jsr;

/** Request helpers, security headers, session and CSRF. */
final class Http
{
    private static ?string $nonce = null;

    /** Folder the site is served from, taken from config base_url: '' at a domain root, '/jsr' in a sub-folder. */
    public static function basePath(): string
    {
        $path = (string) parse_url((string) App::config('base_url', ''), PHP_URL_PATH);
        return rtrim($path, '/');
    }

    /** Request path without the base folder and query string; always starts with '/'. */
    public static function path(): string
    {
        $uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $base = self::basePath();
        if ($base !== '' && ($uri === $base || str_starts_with($uri, $base . '/'))) {
            $uri = substr($uri, strlen($base));
        }
        $uri = '/' . ltrim($uri, '/');
        if (str_ends_with($uri, '/index.php')) {
            $uri = substr($uri, 0, -9);
        }
        return $uri;
    }

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function isHttps(): bool
    {
        // X-Forwarded-Proto is not trusted: Hostinger terminates TLS on the same server.
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    public static function nonce(): string
    {
        return self::$nonce ??= base64_encode(random_bytes(16));
    }

    public static function sendSecurityHeaders(): void
    {
        $n = self::nonce();
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$n'; style-src 'self' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), interest-cohort=()');
        if (self::isHttps() && !App::isDev()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }

    public static function redirect(string $to, int $status = 302): never
    {
        header('Location: ' . $to, true, $status);
        exit;
    }

    public static function setCookie(string $name, string $value, int $days = 365): void
    {
        setcookie($name, $value, [
            'expires' => time() + $days * 86400,
            'path' => self::basePath() . '/',
            'secure' => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('jsr_sess');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => self::basePath() . '/',
            'secure' => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        session_start();
    }

    public static function csrfToken(): string
    {
        self::startSession();
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function checkCsrf(?string $token): bool
    {
        self::startSession();
        return is_string($token) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
    }
}
