<?php
declare(strict_types=1);

use Jsr\Controller\EditorController;
use Jsr\Controller\HomeController;
use Jsr\Controller\InstallController;
use Jsr\Controller\PaperController;
use Jsr\Controller\ReportController;
use Jsr\Controller\SubmitController;
use Jsr\Controller\SitemapController;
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
$router->get('/{lang}/paper/{ref}', [PaperController::class, 'show']);
$router->get('/{lang}/paper/{ref}/pdf', [ReportController::class, 'pdf']);
$router->get('/{lang}/paper/{ref}/report', [ReportController::class, 'form']);
$router->post('/{lang}/paper/{ref}/report', [ReportController::class, 'submit']);
$router->get('/{lang}/submit', [SubmitController::class, 'form']);
$router->post('/{lang}/submit', [SubmitController::class, 'submit']);
$router->get('/{lang}/submit/done', [SubmitController::class, 'done']);
$router->get('/{lang}/submit/confirm/{token}', [SubmitController::class, 'confirmForm']);
$router->post('/{lang}/submit/confirm/{token}', [SubmitController::class, 'confirm']);
$router->get('/{lang}/consent/{token}', [EditorController::class, 'consentForm']);
$router->post('/{lang}/consent/{token}', [EditorController::class, 'consentSave']);

// Editor area
$router->get('/{lang}/editor', [EditorController::class, 'queue']);
$router->get('/{lang}/editor/login', [EditorController::class, 'loginForm']);
$router->post('/{lang}/editor/login', [EditorController::class, 'login']);
$router->post('/{lang}/editor/logout', [EditorController::class, 'logout']);
$router->get('/{lang}/editor/password/{token}', [EditorController::class, 'passwordForm']);
$router->post('/{lang}/editor/password/{token}', [EditorController::class, 'passwordSave']);
$router->get('/{lang}/editor/paper/{id}', [EditorController::class, 'paper']);
$router->post('/{lang}/editor/paper/{id}', [EditorController::class, 'decide']);
$router->get('/{lang}/editor/paper/{id}/file/{kind}', [EditorController::class, 'file']);
$router->get('/{lang}/editor/reports', [EditorController::class, 'reports']);
$router->post('/{lang}/editor/report/{id}', [EditorController::class, 'handleReport']);
$router->get('/{lang}/editor/outbox', [EditorController::class, 'outbox']);
$router->post('/{lang}/editor/outbox/{id}', [EditorController::class, 'outboxDone']);
$router->get('/{lang}/editor/users', [EditorController::class, 'users']);
$router->post('/{lang}/editor/users', [EditorController::class, 'userSave']);
$router->get('/{lang}/disclaimer', [HomeController::class, 'disclaimer']);
$router->get('/sitemap.xml', [SitemapController::class, 'show']);
$router->get('/robots.txt', static function (array $p): string {
    header('Content-Type: text/plain; charset=utf-8');
    $base = rtrim((string) Jsr\App::config('base_url', ''), '/');
    $out = "User-agent: *\nDisallow: /install\nDisallow: /ar/editor\nDisallow: /en/editor\nDisallow: /ar/consent/\nDisallow: /en/consent/\nDisallow: /ar/submit/confirm/\nDisallow: /en/submit/confirm/\n";
    // Crawlers only read robots.txt at a domain root, and Sitemap must be an absolute URL.
    if (preg_match('#^https?://#', $base)) {
        $out .= "\nSitemap: " . $base . url('/sitemap.xml') . "\n";
    }
    return $out;
});

$router->get('/install', [InstallController::class, 'form']);
$router->post('/install', [InstallController::class, 'submit']);

return $router;
