<?php
declare(strict_types=1);

namespace Jsr\Controller;

use Jsr\App;
use Jsr\Auth;
use Jsr\Db;
use Jsr\Editorial;
use Jsr\Http;
use Jsr\Mailer;
use Jsr\Submission;
use Jsr\Upload;
use Jsr\View;

/** Editor area under /{lang}/editor. Every page needs a signed-in editor; nothing here is indexed or cached. */
final class EditorController
{
    public const STATUSES = ['pending', 'escalated', 'revision', 'approved', 'rejected', 'removed'];

    // ------------------------------------------------------------------ sign-in

    public static function loginForm(array $params = []): string
    {
        self::private();
        if (Auth::user()) {
            Http::redirect(lurl('/editor'));
        }
        return self::render('editor/login', ['errors' => [], 'email' => ''], t('ed.login_title'));
    }

    public static function login(array $params = []): string
    {
        self::private();
        if (!Http::checkCsrf($_POST['_csrf'] ?? null)) {
            http_response_code(400);
            return self::render('editor/login', ['errors' => [t('v.csrf')], 'email' => ''], t('ed.login_title'));
        }
        $email = Submission::str($_POST, 'email');
        $err = Auth::login($email, is_string($_POST['password'] ?? null) ? $_POST['password'] : '');
        if ($err !== null) {
            http_response_code($err === 'ed.login_locked' ? 429 : 401);
            return self::render('editor/login', ['errors' => [t($err)], 'email' => mb_check_encoding($email, 'UTF-8') ? $email : ''], t('ed.login_title'));
        }
        Http::redirect(lurl('/editor'), 303);
    }

    public static function logout(array $params = []): string
    {
        self::private();
        if (Http::checkCsrf($_POST['_csrf'] ?? null)) {
            Auth::logout();
        }
        Http::redirect(lurl('/editor/login'), 303);
    }

    /** Invitation or reset link: choose a password. */
    public static function passwordForm(array $params): string
    {
        self::private();
        $row = Auth::findToken((string) ($params['token'] ?? ''));
        if (!$row) {
            http_response_code(404);
            return self::render('editor/password', ['row' => null, 'errors' => [t('ed.token_invalid')]], t('ed.pw_title'));
        }
        return self::render('editor/password', ['row' => $row, 'errors' => []], t('ed.pw_title'));
    }

    public static function passwordSave(array $params): string
    {
        self::private();
        $row = Auth::findToken((string) ($params['token'] ?? ''));
        if (!$row) {
            http_response_code(404);
            return self::render('editor/password', ['row' => null, 'errors' => [t('ed.token_invalid')]], t('ed.pw_title'));
        }
        if (!Http::checkCsrf($_POST['_csrf'] ?? null)) {
            http_response_code(400);
            return self::render('editor/password', ['row' => $row, 'errors' => [t('v.csrf')]], t('ed.pw_title'));
        }
        $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $err = Auth::passwordError($pw, is_string($_POST['confirm'] ?? null) ? $_POST['confirm'] : '');
        if ($err !== null) {
            http_response_code(422);
            return self::render('editor/password', ['row' => $row, 'errors' => [t($err)]], t('ed.pw_title'));
        }
        try {
            Auth::usePasswordToken($row, $pw);
        } catch (\RuntimeException) {
            http_response_code(409);
            return self::render('editor/password', ['row' => null, 'errors' => [t('ed.token_invalid')]], t('ed.pw_title'));
        }
        App::log('editor: password set', ['user' => (int) $row['user_id'], 'purpose' => $row['purpose']]);
        $u = Db::one('SELECT id, session_version FROM users WHERE id = ?', [$row['user_id']]);
        Auth::begin((int) $u['id'], (int) $u['session_version']);
        Http::redirect(lurl('/editor'), 303);
    }

    // ------------------------------------------------------------------ queue and paper

    public static function queue(array $params = []): string
    {
        $u = self::need();
        $status = in_array($_GET['status'] ?? '', self::STATUSES, true) ? $_GET['status'] : (Auth::isChief($u) ? 'escalated' : 'pending');
        [$where, $args] = Auth::scope($u);
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach (Db::all("SELECT p.status, COUNT(*) n FROM papers p WHERE $where AND p.status <> 'incomplete' GROUP BY p.status", $args) as $r) {
            $counts[$r['status']] = (int) $r['n'];
        }
        if (!isset($_GET['status']) && $counts[$status] === 0) {
            $status = 'pending';
        }
        $papers = Db::all(
            "SELECT p.id, p.ref_code, p.track, p.title_ar, p.title_en, p.status, p.submitted_at, p.reviewed_at,
                    c.name_ar, c.name_en, c.needs_chief_approval,
                    (SELECT COUNT(*) FROM reports r WHERE r.paper_id = p.id AND r.status = 'open') AS open_reports
             FROM papers p JOIN categories c ON c.id = p.category_id
             WHERE $where AND p.status = ? ORDER BY p.submitted_at " . (in_array($status, ['pending', 'escalated'], true) ? 'ASC' : 'DESC') . ' LIMIT 200',
            array_merge($args, [$status])
        );
        $openReports = (int) Db::value("SELECT COUNT(*) FROM reports r JOIN papers p ON p.id = r.paper_id WHERE r.status = 'open' AND $where", $args);
        return self::render('editor/queue', compact('papers', 'counts', 'status', 'openReports'), t('ed.queue_title'));
    }

    public static function paper(array $params): string
    {
        $u = self::need();
        $p = self::loadPaper($params, $u);
        if ($p === null) {
            return ErrorController::notFound();
        }
        return self::paperPage($p, $u, [], $_SESSION['flash'] ?? null);
    }

    public static function decide(array $params): string
    {
        $u = self::need();
        $p = self::loadPaper($params, $u);
        if ($p === null) {
            return ErrorController::notFound();
        }
        if (!Http::checkCsrf($_POST['_csrf'] ?? null)) {
            http_response_code(400);
            return self::paperPage($p, $u, [t('v.csrf')], null, $_POST);
        }
        [$errors, $mails] = Editorial::decide($p, $u, $_POST);
        if ($errors) {
            http_response_code(422);
            return self::paperPage($p, $u, $errors, null, $_POST);
        }
        $_SESSION['flash'] = t('ed.saved', ['n' => $mails]) . ($mails && !Mailer::enabled() ? ' ' . t('ed.saved_manual') : '');
        Http::redirect(lurl('/editor/paper/' . $p['id']), 303);
    }

    /** Private files: paper PDF, rejection proof, reviewer reports. Always downloaded, never shown inline. */
    public static function file(array $params): string
    {
        $u = self::need();
        $p = self::loadPaper($params, $u);
        $col = ['file' => 'file_path', 'proof' => 'proof_path', 'reviews' => 'reviews_path'][$params['kind'] ?? ''] ?? null;
        $path = ($p && $col) ? Upload::resolve($p[$col]) : null;
        if ($path === null) {
            return ErrorController::notFound();
        }
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        $type = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg'][$ext] ?? 'application/octet-stream';
        header('Content-Type: ' . $type);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $p['ref_code'] . '-' . $params['kind'] . '.' . $ext . '"');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        if (Http::method() !== 'HEAD') {
            readfile($path);
        }
        exit;
    }

    // ------------------------------------------------------------------ reports

    public static function reports(array $params = []): string
    {
        $u = self::need();
        [$where, $args] = Auth::scope($u);
        $show = ($_GET['show'] ?? '') === 'all' ? 'all' : 'open';
        $reports = Db::all(
            "SELECT r.*, p.id AS pid, p.ref_code, p.title_ar, p.title_en, p.status AS paper_status, h.name AS handler
             FROM reports r JOIN papers p ON p.id = r.paper_id LEFT JOIN users h ON h.id = r.handled_by
             WHERE $where" . ($show === 'open' ? " AND r.status = 'open'" : '') . ' ORDER BY r.created_at DESC LIMIT 300',
            $args
        );
        return self::render('editor/reports', ['reports' => $reports, 'show' => $show, 'flash' => self::flash()], t('ed.reports_title'));
    }

    public static function handleReport(array $params): string
    {
        $u = self::need();
        [$where, $args] = Auth::scope($u);
        $id = ctype_digit((string) ($params['id'] ?? '')) ? (int) $params['id'] : 0;
        $r = Db::one("SELECT r.id FROM reports r JOIN papers p ON p.id = r.paper_id WHERE r.id = ? AND $where", array_merge([$id], $args));
        $status = Submission::str($_POST, 'status');
        if (!$r || !Http::checkCsrf($_POST['_csrf'] ?? null) || !in_array($status, ['resolved', 'dismissed', 'open'], true)) {
            http_response_code(400);
            return ErrorController::notFound();
        }
        Db::run('UPDATE reports SET status = ?, handled_by = ?, handled_at = UTC_TIMESTAMP(), handling_note = ? WHERE id = ?',
            [$status, $u['id'], mb_substr(Submission::str($_POST, 'note'), 0, 3000) ?: null, $id]);
        $_SESSION['flash'] = t('ed.report_saved');
        Http::redirect(lurl('/editor/reports'), 303);
    }

    // ------------------------------------------------------------------ outbox

    public static function outbox(array $params = []): string
    {
        $u = self::need();
        [$where, $args] = Auth::scope($u);
        // Section editors see emails of their papers; account emails (no paper) only for admins.
        $mails = Db::all(
            "SELECT m.* , p.ref_code FROM mail_outbox m LEFT JOIN papers p ON p.id = m.paper_id
             WHERE m.status IN ('manual','failed') AND (p.id IS NULL OR p.status <> 'incomplete') AND " . (Auth::isAdmin($u) ? "(m.paper_id IS NULL OR $where)" : "m.paper_id IS NOT NULL AND $where") . '
             ORDER BY m.created_at LIMIT 200',
            $args
        );
        return self::render('editor/outbox', ['mails' => $mails, 'enabled' => Mailer::enabled(), 'flash' => self::flash()], t('ed.outbox_title'));
    }

    public static function outboxDone(array $params): string
    {
        $u = self::need();
        [$where, $args] = Auth::scope($u);
        $id = ctype_digit((string) ($params['id'] ?? '')) ? (int) $params['id'] : 0;
        if (!Http::checkCsrf($_POST['_csrf'] ?? null)) {
            http_response_code(400);
            return ErrorController::notFound();
        }
        Db::run("UPDATE mail_outbox m LEFT JOIN papers p ON p.id = m.paper_id SET m.status = 'done', m.sent_at = UTC_TIMESTAMP()
                 WHERE m.id = ? AND m.status IN ('manual','failed') AND " . (Auth::isAdmin($u) ? "(m.paper_id IS NULL OR $where)" : "m.paper_id IS NOT NULL AND $where"),
            array_merge([$id], $args));
        Http::redirect(lurl('/editor/outbox'), 303);
    }

    // ------------------------------------------------------------------ users and sections (admin)

    public static function users(array $params = []): string
    {
        self::needAdmin();
        return self::usersPage([], [], self::flash());
    }

    public static function userSave(array $params = []): string
    {
        $admin = self::needAdmin();
        if (!Http::checkCsrf($_POST['_csrf'] ?? null)) {
            http_response_code(400);
            return self::usersPage([t('v.csrf')], $_POST);
        }
        $op = Submission::str($_POST, 'op');
        $id = (int) Submission::str($_POST, 'id');
        $link = null;
        if ($op === 'create') {
            $name = Submission::str($_POST, 'name');
            $email = strtolower(Submission::str($_POST, 'email'));
            $role = Submission::str($_POST, 'role');
            $errors = [];
            if ($name === '' || mb_strlen($name) > 120) {
                $errors[] = t('v.required', ['field' => t('ed.u_name')]);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
                $errors[] = t('v.email');
            } elseif (Db::value('SELECT id FROM users WHERE email = ?', [$email])) {
                $errors[] = t('ed.u_exists');
            }
            if (!in_array($role, Auth::ROLES, true)) {
                $errors[] = t('v.choice', ['field' => t('ed.u_role')]);
            }
            if ($errors) {
                http_response_code(422);
                return self::usersPage($errors, $_POST);
            }
            // Unusable random password until the person opens the invitation link.
            Db::run('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)',
                [$name, $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $role]);
            $id = (int) Db::pdo()->lastInsertId();
            $link = self::inviteLink($id, 'invite', $name, $email);
        } elseif ($op === 'link' && $id > 0 && ($row = Db::one('SELECT id, name, email FROM users WHERE id = ? AND is_active = 1', [$id]))) {
            $link = self::inviteLink($id, 'reset', $row['name'], $row['email']);
        } elseif (in_array($op, ['deactivate', 'activate'], true) && $id > 0 && $id !== (int) $admin['id']) {
            Db::run('UPDATE users SET is_active = ?, session_version = session_version + 1 WHERE id = ?', [$op === 'activate' ? 1 : 0, $id]);
            if ($op === 'deactivate') {
                Db::run('UPDATE categories SET editor_id = NULL WHERE editor_id = ?', [$id]);
            }
        } elseif ($op === 'role' && $id > 0 && $id !== (int) $admin['id'] && in_array($role = Submission::str($_POST, 'role'), Auth::ROLES, true)) {
            Db::run('UPDATE users SET role = ?, session_version = session_version + 1 WHERE id = ?', [$role, $id]);
        } elseif ($op === 'sections') {
            $editors = array_column(Db::all('SELECT id FROM users WHERE is_active = 1'), 'id');
            $chief = Submission::strings($_POST['chief'] ?? null);
            $posted = is_array($_POST['editor'] ?? null) ? $_POST['editor'] : [];
            foreach (Db::all('SELECT id FROM categories WHERE is_active = 1') as $c) {
                $e = $posted[$c['id']] ?? '';
                $eid = is_string($e) && in_array((int) $e, array_map('intval', $editors), true) ? (int) $e : null;
                Db::run('UPDATE categories SET editor_id = ?, needs_chief_approval = ? WHERE id = ?',
                    [$eid, in_array((string) $c['id'], $chief, true) ? 1 : 0, $c['id']]);
            }
        } else {
            http_response_code(400);
            return self::usersPage([t('ed.err_action')], []);
        }
        App::log('admin: users/sections changed', ['op' => $op, 'by' => (int) $admin['id'], 'user' => $id]);
        $_SESSION['flash'] = t('ed.u_saved');
        if ($link !== null) {
            $_SESSION['invite_link'] = $link;
        }
        Http::redirect(lurl('/editor/users'), 303);
    }

    // ------------------------------------------------------------------ co-author consent (public, by link)

    public static function consentForm(array $params): string
    {
        $a = self::consentRow($params);
        if ($a === null) {
            return ErrorController::notFound();
        }
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        return View::render('consent', ['a' => $a, 'done' => $a['consented_at'] !== null, 'title' => t('consent.title'), 'page' => 'consent', 'noindex' => true]);
    }

    public static function consentSave(array $params): string
    {
        $a = self::consentRow($params);
        if ($a === null || !Http::checkCsrf($_POST['_csrf'] ?? null)) {
            return ErrorController::notFound();
        }
        Db::run('UPDATE authors SET consented_at = UTC_TIMESTAMP() WHERE id = ? AND consented_at IS NULL', [$a['id']]);
        App::log('consent: co-author confirmed', ['author' => (int) $a['id']]);
        Http::redirect(lurl('/consent/' . $params['token']), 303);
    }

    // ------------------------------------------------------------------ helpers

    private static function consentRow(array $params): ?array
    {
        $token = (string) ($params['token'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        return Db::one('SELECT a.id, a.name, a.consented_at, p.ref_code, p.title_ar, p.title_en, p.status
                        FROM authors a JOIN papers p ON p.id = a.paper_id
                        WHERE a.consent_token = ? AND a.is_corresponding = 0 AND p.status = \'approved\'', [$token]);
    }

    private static function inviteLink(int $id, string $purpose, string $name, string $email): string
    {
        $token = Auth::createToken($id, $purpose);
        $base = rtrim((string) App::config('base_url', ''), '/');
        $link = $base . lurl('/editor/password/' . $token);
        $hours = Auth::TOKEN_HOURS[$purpose];
        Mailer::queue($email, t('mail.invite_subject'), t('mail.invite_body', ['name' => $name, 'link' => $link, 'hours' => $hours]));
        return $link;
    }

    private static function usersPage(array $errors, array $old, ?string $flash = null): string
    {
        $link = $_SESSION['invite_link'] ?? null;
        unset($_SESSION['invite_link']);
        return self::render('editor/users', [
            'users' => Db::all('SELECT id, name, email, role, is_active, last_login_at FROM users ORDER BY is_active DESC, name'),
            'categories' => Db::all('SELECT id, slug, name_ar, name_en, editor_id, needs_chief_approval FROM categories WHERE is_active = 1 ORDER BY sort_order, id'),
            'errors' => $errors,
            'old' => array_map(static fn ($v) => is_string($v) && mb_check_encoding($v, 'UTF-8') ? $v : '', $old),
            'flash' => $flash,
            'inviteLink' => $link,
            'me' => Auth::user(),
        ], t('ed.users_title'));
    }

    private static function loadPaper(array $params, array $u): ?array
    {
        $id = ctype_digit((string) ($params['id'] ?? '')) ? (int) $params['id'] : 0;
        [$where, $args] = Auth::scope($u);
        $p = Db::one("SELECT p.*, c.name_ar AS cat_ar, c.name_en AS cat_en, c.needs_chief_approval
                      FROM papers p JOIN categories c ON c.id = p.category_id WHERE p.id = ? AND p.status <> 'incomplete' AND $where", array_merge([$id], $args));
        return $p ?: null;
    }

    private static function paperPage(array $p, array $u, array $errors, ?string $flash, array $old = []): string
    {
        unset($_SESSION['flash']);
        $id = (int) $p['id'];
        return self::render('editor/paper', [
            'p' => $p,
            'authors' => Db::all('SELECT name, affiliation, email, orcid, is_corresponding, consented_at FROM authors WHERE paper_id = ? ORDER BY sort_order', [$id]),
            'reasons' => Db::all('SELECT r.label_ar, r.label_en FROM paper_reasons pr JOIN rejection_reasons r ON r.id = pr.reason_id WHERE pr.paper_id = ? ORDER BY r.sort_order', [$id]),
            'decls' => Db::all('SELECT d.code, d.version, d.text_ar, d.text_en, pd.accepted_at FROM paper_declarations pd JOIN declarations d ON d.id = pd.declaration_id WHERE pd.paper_id = ? ORDER BY d.sort_order', [$id]),
            'log' => Db::all('SELECT l.action, l.note, l.created_at, u.name FROM editorial_log l JOIN users u ON u.id = l.editor_id WHERE l.paper_id = ? ORDER BY l.id DESC', [$id]),
            'reports' => Db::all('SELECT reason, details, status, created_at FROM reports WHERE paper_id = ? ORDER BY id DESC', [$id]),
            'actions' => Editorial::allowedActions($p, $u),
            'errors' => $errors,
            'flash' => $flash,
            'old' => $old,
        ], $p['ref_code'] . ' · ' . t('ed.review'));
    }

    private static function flash(): ?string
    {
        $f = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return is_string($f) ? $f : null;
    }

    /** No caching, no indexing, no referrer leaks for the whole editor area. */
    private static function private(): void
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        Http::startSession();
    }

    private static function need(): array
    {
        self::private();
        $u = Auth::user();
        if ($u === null) {
            Http::redirect(lurl('/editor/login'));
        }
        return $u;
    }

    private static function needAdmin(): array
    {
        $u = self::need();
        if (!Auth::isAdmin($u)) {
            http_response_code(403);
            echo ErrorController::notFound();
            exit;
        }
        return $u;
    }

    private static function render(string $tpl, array $vars, string $title): string
    {
        $nav = ['editor/queue' => 'queue', 'editor/paper' => 'queue', 'editor/reports' => 'reports', 'editor/outbox' => 'outbox', 'editor/users' => 'users'][$tpl] ?? '';
        return View::render($tpl, $vars + ['title' => $title, 'page' => 'editor', 'noindex' => true, 'editor' => Auth::user(), 'edNav' => $nav]);
    }
}
