<?php
declare(strict_types=1);

namespace Jsr\Controller;

use Jsr\App;
use Jsr\Catalog;
use Jsr\View;

final class HomeController
{
    public static function show(array $params = []): string
    {
        $empty = ['items' => [], 'total' => 0, 'pages' => 1, 'page' => 1];
        try {
            $categories = Catalog::categories();
            $filters = Catalog::filters($_GET, array_column($categories, 'slug'));
            $vars = [
                'categories' => $categories,
                'filters' => $filters,
                'result' => Catalog::search($filters),
                'counts' => Catalog::counts(),
                'dbError' => false,
            ];
        } catch (\PDOException $e) {
            App::log('home: database unavailable', ['error' => $e->getMessage()]);
            http_response_code(503);
            $vars = ['categories' => [], 'filters' => Catalog::filters([], []), 'result' => $empty,
                'counts' => ['total' => 0, 'rejected' => 0, 'idea' => 0], 'dbError' => true];
        }
        $f = $vars['filters'];
        $filtered = $f['track'] !== '' || $f['plang'] !== '' || $f['cat'] !== '' || $f['q'] !== '' || $f['page'] > 1;
        return View::render('home', $vars + [
            'title' => t('site.tagline'),
            'page' => 'home',
            'filtered' => $filtered,
            'noindex' => $filtered, // filtered lists are not separate pages for search engines
        ]);
    }

    public static function disclaimer(array $params = []): string
    {
        return View::render('disclaimer', ['title' => t('disc.title'), 'page' => 'disclaimer']);
    }
}
