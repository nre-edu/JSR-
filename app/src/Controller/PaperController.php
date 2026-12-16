<?php
declare(strict_types=1);

namespace Jsr\Controller;

use Jsr\App;
use Jsr\Catalog;
use Jsr\Http;
use Jsr\View;

final class PaperController
{
    /** One view per browser per paper per day; prefetches and bots are not counted. Not fraud-proof. */
    private static function countViewOnce(int $id): void
    {
        if (Http::method() !== 'GET'
            || preg_match('/prefetch|prerender/i', ($_SERVER['HTTP_SEC_PURPOSE'] ?? '') . ($_SERVER['HTTP_PURPOSE'] ?? ''))) {
            return;
        }
        $seen = array_filter(explode('.', (string) ($_COOKIE['jsr_seen'] ?? '')), 'ctype_digit');
        if (in_array((string) $id, $seen, true)) {
            return;
        }
        Catalog::countView($id, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $seen[] = (string) $id;
        Http::setCookie('jsr_seen', implode('.', array_slice($seen, -50)), 1);
    }

    public static function show(array $params): string
    {
        $ref = strtoupper((string) ($params['ref'] ?? ''));
        if ($ref !== ($params['ref'] ?? '') && preg_match(Catalog::REF_PATTERN, $ref)) {
            Http::redirect(lurl('/paper/' . $ref), 301); // jsr-2026-0001 -> JSR-2026-0001
        }
        try {
            $paper = Catalog::paper($ref);
        } catch (\PDOException $e) {
            App::log('paper: database unavailable', ['error' => $e->getMessage()]);
            http_response_code(503);
            return View::render('error', ['title' => t('error.500_title'), 'message' => t('home.db_error'), 'code' => 503, 'page' => 'error', 'noindex' => true]);
        }
        if ($paper === null) {
            return ErrorController::notFound();
        }
        self::countViewOnce((int) $paper['id']);
        return View::render('paper', [
            'p' => $paper,
            'title' => loc($paper, 'title'),
            'description' => mb_substr(loc($paper, 'abstract'), 0, 300),
            'page' => 'paper',
            'noindex' => !empty($paper['is_demo']), // fictional example: keep it out of search engines
        ]);
    }
}
