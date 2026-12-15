<?php
declare(strict_types=1);

namespace Jsr\Controller;

use Jsr\App;
use Jsr\Catalog;

final class SitemapController
{
    public static function show(array $params = []): string
    {
        $base = rtrim((string) App::config('base_url', ''), '/');
        header('Content-Type: application/xml; charset=utf-8');
        $urls = [['/', null], ['/disclaimer', null]];
        try {
            foreach (Catalog::allPublic() as $p) {
                $urls[] = ['/paper/' . $p['ref_code'], substr((string) $p['lastmod'], 0, 10)];
            }
        } catch (\PDOException $e) {
            App::log('sitemap: database unavailable', ['error' => $e->getMessage()]);
        }
        $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
        foreach ($urls as [$path, $lastmod]) {
            foreach (['ar', 'en'] as $lang) {
                $x .= '<url><loc>' . e($base . lurl($path, $lang)) . '</loc>';
                foreach (['ar', 'en'] as $alt) {
                    $x .= '<xhtml:link rel="alternate" hreflang="' . $alt . '" href="' . e($base . lurl($path, $alt)) . '"/>';
                }
                $x .= $lastmod ? '<lastmod>' . e($lastmod) . '</lastmod>' : '';
                $x .= "</url>\n";
            }
        }
        return $x . "</urlset>\n";
    }
}
