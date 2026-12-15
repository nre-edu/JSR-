<?php
declare(strict_types=1);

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
$router->get('/{lang}/disclaimer', [HomeController::class, 'disclaimer']);
$router->get('/sitemap.xml', [SitemapController::class, 'show']);
$router->get('/robots.txt', static function (array $p): string {
    header('Content-Type: text/plain; charset=utf-8');
    $base = rtrim((string) Jsr\App::config('base_url', ''), '/');
    $out = "User-agent: *\nDisallow: /install\n";
    // Crawlers only read robots.txt at a domain root, and Sitemap must be an absolute URL.
    if (preg_match('#^https?://#', $base)) {
        $out .= "\nSitemap: " . $base . url('/sitemap.xml') . "\n";
    }
    return $out;
});

$router->get('/install', [InstallController::class, 'form']);
$router->post('/install', [InstallController::class, 'submit']);

return $router;
