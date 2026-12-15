<?php
declare(strict_types=1);

use Jsr\Controller\HomeController;
use Jsr\Controller\InstallController;
use Jsr\Http;
use Jsr\Lang;
use Jsr\Router;

$router = new Router();

// "/" sends the visitor to /ar/ or /en/ (saved choice, then browser language).
// Handlers receive one array of URL parameters, e.g. ['lang' => 'ar'].
$router->get('/', static function (array $params): string {
    header('Vary: Accept-Language, Cookie');
    header('Cache-Control: private, no-cache');
    $lang = Lang::detect($_COOKIE, (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
    Http::redirect(lurl('/', $lang));
});

// "/ar" -> "/ar/"
$router->get('/{lang}', static fn (array $p): string => Http::redirect(lurl('/', $p['lang']), 301));

$router->get('/{lang}/', [HomeController::class, 'show']);

$router->get('/install', [InstallController::class, 'form']);
$router->post('/install', [InstallController::class, 'submit']);

return $router;
