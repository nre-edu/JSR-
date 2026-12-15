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
        try {
            $vars = [
                'categories' => Catalog::categories(),
                'papers' => Catalog::latest(20),
                'counts' => Catalog::counts(),
                'dbError' => false,
            ];
        } catch (\PDOException $e) {
            App::log('home: database unavailable', ['error' => $e->getMessage()]);
            http_response_code(503);
            $vars = ['categories' => [], 'papers' => [], 'counts' => ['total' => 0, 'rejected' => 0, 'idea' => 0], 'dbError' => true];
        }
        return View::render('home', $vars + ['title' => t('site.tagline'), 'page' => 'home']);
    }
}
