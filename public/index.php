<?php
declare(strict_types=1);

/*
 * JSR front controller. Every request that is not a real file comes here (see .htaccess).
 *
 * Finding the app folder:
 *  - in the repository: public/../  (has the .jsr-root marker)
 *  - on Hostinger: public_html/jsr/index.php with the app in domains/a-eso.com/jsr_app/
 *  - or set JSR_APP_ROOT (e.g. "SetEnv JSR_APP_ROOT /home/USER/domains/a-eso.com/jsr_app" in .htaccess).
 */

// Built-in dev server (php -S): serve real files directly.
if (PHP_SAPI === 'cli-server') {
    $f = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($f !== __DIR__ . '/' && is_file($f)) {
        return false;
    }
}

$root = getenv('JSR_APP_ROOT') ?: null;
if ($root === null) {
    // Server layout first, so a stray copy of the repo inside public_html is never picked.
    foreach ([dirname(__DIR__, 2) . '/jsr_app', dirname(__DIR__)] as $candidate) {
        if (is_file($candidate . '/.jsr-root')) {
            $root = $candidate;
            break;
        }
    }
}
if ($root === null || !is_file($root . '/app/bootstrap.php')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit("JSR app folder not found.\n");
}

define('JSR_PUBLIC', __DIR__);
require $root . '/app/bootstrap.php';

use Jsr\App;
use Jsr\Controller\ErrorController;
use Jsr\Http;
use Jsr\Lang;

Http::sendSecurityHeaders();
header('Content-Type: text/html; charset=utf-8');

$path = Http::path();

// Language comes from the URL prefix; other pages use the saved or browser language.
if (preg_match('#^/(ar|en)(/|$)#', $path, $m)) {
    Lang::set($m[1]);
    if (($_COOKIE[Lang::COOKIE] ?? '') !== $m[1]) {
        Http::setCookie(Lang::COOKIE, $m[1]);
    }
} else {
    header('Vary: Accept-Language, Cookie');
    Lang::set(Lang::detect($_COOKIE, (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')));
}

/** @var Jsr\Router $router */
$router = require JSR_ROOT . '/app/routes.php';

try {
    [$status, $handler, $params] = $router->match(Http::method(), $path);
    $body = match ($status) {
        200 => $handler($params),
        405 => ErrorController::methodNotAllowed(),
        default => ErrorController::notFound(),
    };
} catch (Throwable $e) {
    App::log('unhandled', ['error' => $e->getMessage(), 'file' => $e->getFile() . ':' . $e->getLine(), 'path' => $path]);
    if (App::isDev()) {
        throw $e;
    }
    $body = ErrorController::server();
}

if (Http::method() !== 'HEAD') {
    echo $body;
}
