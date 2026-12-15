<?php
declare(strict_types=1);

namespace Jsr\Controller;

use Jsr\View;

final class ErrorController
{
    public static function notFound(): string
    {
        http_response_code(404);
        return View::render('error', ['title' => t('error.404_title'), 'message' => t('error.404_text'), 'code' => 404, 'page' => 'error', 'noindex' => true]);
    }

    public static function methodNotAllowed(): string
    {
        http_response_code(405);
        return View::render('error', ['title' => t('error.405_title'), 'message' => t('error.405_text'), 'code' => 405, 'page' => 'error', 'noindex' => true]);
    }

    public static function server(): string
    {
        http_response_code(500);
        return View::render('error', ['title' => t('error.500_title'), 'message' => t('error.500_text'), 'code' => 500, 'page' => 'error', 'noindex' => true]);
    }
}
