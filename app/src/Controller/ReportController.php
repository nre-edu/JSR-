<?php
declare(strict_types=1);

namespace Jsr\Controller;

use Jsr\App;
use Jsr\Catalog;
use Jsr\Db;
use Jsr\Http;
use Jsr\Submission;
use Jsr\Upload;
use Jsr\View;

/** Reader reports (takedown requests) and the PDF download of published papers. */
final class ReportController
{
    public const REASONS = ['copyright', 'personal_data', 'harmful', 'defamation', 'other'];
    public const PER_IP_PER_DAY = 5;

    public static function form(array $params): string
    {
        $paper = self::paperOr404($params);
        if (is_string($paper)) {
            return $paper;
        }
        return self::page($paper, [], []);
    }

    public static function submit(array $params): string
    {
        header('Cache-Control: no-store');
        $paper = self::paperOr404($params);
        if (is_string($paper)) {
            return $paper;
        }
        if (!Http::checkCsrf($_POST['_csrf'] ?? null)) {
            http_response_code(400);
            return self::page($paper, [t('v.csrf')], $_POST);
        }
        if (Submission::str($_POST, 'website') !== '') {
            http_response_code(400);
            return self::page($paper, [t('v.bot')], $_POST);
        }
        $reason = Submission::str($_POST, 'reason');
        $details = Submission::str($_POST, 'details');
        $email = strtolower(Submission::str($_POST, 'email'));
        $errors = [];
        if (!in_array($reason, self::REASONS, true)) {
            $errors[] = t('v.required', ['field' => rtrim(t('rep.reason'), ' *')]);
        }
        if ($details === '') {
            $errors[] = t('v.required', ['field' => rtrim(t('rep.details'), ' *')]);
        } elseif (mb_strlen($details) > 5000) {
            $errors[] = t('v.too_long', ['field' => rtrim(t('rep.details'), ' *'), 'max' => 5000]);
        }
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190)) {
            $errors[] = t('v.email');
        }
        if ($errors) {
            http_response_code(422);
            return self::page($paper, $errors, $_POST);
        }
        $ip = Submission::ipBin();
        if ($ip !== null && (int) Db::value('SELECT COUNT(*) FROM reports WHERE reporter_ip = ? AND created_at >= ?',
                [$ip, gmdate('Y-m-d H:i:s', time() - 86400)]) >= self::PER_IP_PER_DAY) {
            http_response_code(429);
            return self::page($paper, [t('v.rate')], $_POST);
        }
        Db::run('INSERT INTO reports (paper_id, reason, details, reporter_email, reporter_ip) VALUES (?, ?, ?, ?, ?)',
            [$paper['id'], $reason, $details, $email !== '' ? $email : null, $ip]);
        App::log('report: received', ['ref' => $paper['ref_code'], 'reason' => $reason]);
        $_SESSION['report_sent'] = $paper['ref_code'];
        Http::redirect(lurl('/paper/' . $paper['ref_code'] . '/report?sent=1'), 303);
    }

    /** Streams the PDF of a published paper. */
    public static function pdf(array $params): string
    {
        $ref = (string) ($params['ref'] ?? '');
        $paper = Catalog::paper($ref);
        $path = $paper ? Upload::resolve(Catalog::filePath((int) $paper['id'])) : null;
        if ($path === null || Upload::detect($path, Upload::PDF) === null) {
            return ErrorController::notFound();
        }
        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($path));
        // Download, not inline: a submitted PDF never renders inside the site's origin.
        header('Content-Disposition: attachment; filename="' . $paper['ref_code'] . '.pdf"');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        header('Cache-Control: private, max-age=300'); // a takedown must take effect quickly
        if (Http::method() !== 'HEAD') {
            readfile($path);
        }
        exit;
    }

    /** @return array|string the paper, or a rendered 404 page */
    private static function paperOr404(array $params): array|string
    {
        $paper = Catalog::paper((string) ($params['ref'] ?? ''));
        return $paper ?? ErrorController::notFound();
    }

    private static function page(array $paper, array $errors, array $old): string
    {
        Http::startSession();
        $sent = isset($_GET['sent']) && ($_SESSION['report_sent'] ?? '') === $paper['ref_code'];
        return View::render('report', [
            'p' => $paper,
            'errors' => $errors,
            'old' => array_map(static fn ($v) => is_string($v) && mb_check_encoding($v, 'UTF-8') ? $v : '', $old),
            'sent' => $sent,
            'reasons' => self::REASONS,
            'title' => t('rep.title'),
            'page' => 'report',
            'noindex' => true,
        ]);
    }
}
