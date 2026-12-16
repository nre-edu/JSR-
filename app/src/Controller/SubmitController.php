<?php
declare(strict_types=1);

namespace Jsr\Controller;

use Jsr\App;
use Jsr\Db;
use Jsr\Http;
use Jsr\Submission;
use Jsr\View;

final class SubmitController
{
    public static function form(array $params = []): string
    {
        return self::page([], []);
    }

    public static function submit(array $params = []): string
    {
        header('Cache-Control: no-store');
        $hasFiles = !empty($_FILES['file']['name']) || !empty($_FILES['proof']['name']);
        $again = static fn (array $errors): array => $hasFiles ? array_merge($errors, [t('v.files_again')]) : $errors;
        // A body bigger than post_max_size arrives empty: treat it like an expired form.
        if (!Http::checkCsrf($_POST['_csrf'] ?? null)) {
            http_response_code(400);
            return self::page($again([t('v.csrf')]), $_POST);
        }
        // Honeypot field and minimum fill time (signed stamp from when the form was first shown).
        $started = Submission::stampTime(Submission::str($_POST, 'form_stamp'));
        if (Submission::str($_POST, 'website') !== '' || $started === null || time() - $started < Submission::minSeconds()) {
            App::log('submit: rejected as bot', ['ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
            http_response_code(400);
            return self::page($again([t('v.bot')]), $_POST);
        }
        try {
            if (Submission::ipLimitReached(Submission::ipBin())) {
                http_response_code(429);
                return self::page([t('v.rate')], $_POST);
            }
            $categories = Submission::openCategories();
            [$errors, $data] = Submission::validate($_POST, $_FILES, $categories, Submission::reasons(), Submission::declarations());
            if (!$errors && ($dup = Submission::recentDuplicate($data)) !== null) {
                // Same paper sent twice (double click, reload): show the first one's receipt, store nothing.
                // If it is still unconfirmed, send a fresh confirmation link (the first email may not have arrived).
                if ($dup['status'] === 'incomplete' && Submission::mayResendConfirmation((int) $dup['id'])) {
                    $paper = Db::one('SELECT id, ref_code, title_ar, title_en FROM papers WHERE id = ?', [$dup['id']]);
                    Submission::sendConfirmation($paper, $data['author_email'], $data['author_name'], Submission::newConfirmToken((int) $dup['id']));
                }
                $_SESSION['submitted_ref'] = $dup['ref_code'];
                Http::redirect(lurl('/submit/done'), 303);
            }
            if (!$errors && $data['track'] === 'idea' && Submission::ideaLimitReached($data['author_email'])) {
                $errors['idea_limit'] = t('v.idea_limit');
            }
            if ($errors) {
                http_response_code(422);
                return self::page($again(array_values($errors)), $_POST, array_keys($errors));
            }
            try {
                Submission::purgeUnconfirmed();
            } catch (\Throwable $e) {
                App::log('submit: purge failed', ['error' => $e->getMessage()]); // never blocks a submission
            }
            [$id, $ref, $token] = Submission::save($data, $_FILES);
            Submission::sendConfirmation(['id' => $id, 'ref_code' => $ref, 'title_ar' => $data['title_ar'], 'title_en' => $data['title_en']],
                $data['author_email'], $data['author_name'], $token);
        } catch (\PDOException | \RuntimeException $e) {
            App::log('submit: could not save', ['error' => $e->getMessage()]);
            http_response_code(503);
            return self::page($again([t('home.db_error')]), $_POST);
        }
        App::log('submit: received', ['ref' => $ref, 'track' => $data['track']]);
        $_SESSION['submitted_ref'] = $ref;
        Http::redirect(lurl('/submit/done'), 303);
    }

    public static function done(array $params = []): string
    {
        Http::startSession();
        $ref = $_SESSION['submitted_ref'] ?? null;
        if (!is_string($ref)) {
            Http::redirect(lurl('/submit'));
        }
        header('Cache-Control: no-store');
        return View::render('submit_done', ['ref' => $ref, 'title' => t('sub.thanks_title'), 'page' => 'submit', 'noindex' => true]);
    }

    /** Link from the confirmation email. GET only shows a button: mail scanners open links, people press buttons. */
    public static function confirmForm(array $params): string
    {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $p = Submission::findByConfirmToken((string) ($params['token'] ?? ''));
        $done = $p === null && isset($_GET['ok']);
        if ($p === null && !$done) {
            http_response_code(404);
        }
        return View::render('submit_confirm', ['p' => $p, 'done' => $done, 'title' => t('sub.confirm_title'), 'page' => 'submit', 'noindex' => true]);
    }

    public static function confirm(array $params): string
    {
        header('Cache-Control: no-store');
        $token = (string) ($params['token'] ?? '');
        $p = Submission::findByConfirmToken($token);
        if ($p === null || !Http::checkCsrf($_POST['_csrf'] ?? null)) {
            http_response_code($p === null ? 404 : 400);
            return View::render('submit_confirm', ['p' => $p, 'done' => false, 'title' => t('sub.confirm_title'), 'page' => 'submit', 'noindex' => true]);
        }
        Submission::confirm((int) $p['id']);
        App::log('submit: email confirmed', ['ref' => $p['ref_code']]);
        Http::redirect(lurl('/submit/confirm/' . $token) . '?ok=1', 303);
    }

    private static function page(array $errors, array $old, array $errorFields = []): string
    {
        Http::startSession();
        try {
            $vars = [
                'categories' => Submission::openCategories(),
                'reasons' => Submission::reasons(),
                'declarations' => Submission::declarations(),
                'dbError' => false,
            ];
        } catch (\PDOException $e) {
            App::log('submit form: database unavailable', ['error' => $e->getMessage()]);
            http_response_code(503);
            $vars = ['categories' => [], 'reasons' => [], 'declarations' => [], 'dbError' => true];
        }
        $old = array_map(static fn ($v) => is_string($v) ? (mb_check_encoding($v, 'UTF-8') ? $v : '') : $v, $old);
        return View::render('submit', $vars + [
            'errors' => $errors,
            'errorFields' => $errorFields,
            'old' => $old,
            'stamp' => Submission::stamp(is_string($old['form_stamp'] ?? null) ? $old['form_stamp'] : null),
            'title' => t('sub.title'),
            'page' => 'submit',
        ]);
    }
}
