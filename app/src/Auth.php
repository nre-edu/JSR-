<?php
declare(strict_types=1);

namespace Jsr;

/**
 * Editor accounts: sign-in with throttling, session checks, roles, invitation and reset links.
 * Authors have no accounts.
 */
final class Auth
{
    public const IDLE_SECONDS = 7200;          // signed out after 2 hours without activity
    public const MAX_FAILS_ACCOUNT = 5;        // per email per 15 minutes
    public const MAX_FAILS_IP = 20;            // per IP per 15 minutes
    public const TOKEN_HOURS = ['invite' => 72, 'reset' => 2];
    public const ROLES = ['section_editor', 'editor_in_chief', 'admin'];

    private static ?array $user = null;
    private static bool $loaded = false;

    /** @return string|null error key, or null on success */
    public static function login(string $email, string $password): ?string
    {
        $email = strtolower(trim($email));
        // One sign-in check per account at a time, so a burst of parallel guesses cannot pass the count together.
        $lock = 'jsr_login_' . substr(hash('sha256', $email), 0, 40); // lock names: 64 chars max
        if ((int) Db::value('SELECT GET_LOCK(?, 5)', [$lock]) !== 1) {
            return 'ed.login_locked';
        }
        try {
            return self::attempt($email, $password);
        } finally {
            Db::value('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private static function attempt(string $email, string $password): ?string
    {
        $ip = Submission::ipBin();
        $since = gmdate('Y-m-d H:i:s', time() - 900);
        Db::run('DELETE FROM login_attempts WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
        $byEmail = (int) Db::value('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND created_at >= ?', [$email, $since]);
        $byIp = $ip === null ? 0 : (int) Db::value('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at >= ?', [$ip, $since]);
        if ($byEmail >= self::MAX_FAILS_ACCOUNT || $byIp >= self::MAX_FAILS_IP) {
            return 'ed.login_locked';
        }
        $u = Db::one('SELECT id, password_hash, is_active, session_version FROM users WHERE email = ?', [$email]);
        // Always run password_verify so a missing account takes as long as a wrong password.
        $hash = $u['password_hash'] ?? '$2y$10$K8aTdp1/tFTFsTLnx267Ee7PpbkZZ8PtAQgzKxgWWLSyi8Di6PNDy';
        $ok = password_verify($password, $hash) && $u !== null && (int) $u['is_active'] === 1;
        if (!$ok) {
            Db::run('INSERT INTO login_attempts (ip, email) VALUES (?, ?)', [$ip, mb_substr($email, 0, 190)]);
            App::log('editor: failed sign-in', ['email' => $email]);
            return 'ed.login_failed';
        }
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            Db::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
        }
        Db::run('DELETE FROM login_attempts WHERE email = ?', [$email]);
        Db::run('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?', [$u['id']]);
        self::begin((int) $u['id'], (int) $u['session_version']);
        App::log('editor: signed in', ['user' => (int) $u['id']]);
        return null;
    }

    public static function begin(int $userId, int $version): void
    {
        Http::startSession();
        session_regenerate_id(true);
        $_SESSION['uid'] = $userId;
        $_SESSION['uver'] = $version;
        $_SESSION['seen'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        self::$loaded = false;
    }

    public static function logout(): void
    {
        Http::startSession();
        $_SESSION = [];
        session_regenerate_id(true);
        self::$user = null;
        self::$loaded = true;
    }

    /** Signed-in, active editor, or null. Reads the account on every request so deactivation works at once. */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        if (!isset($_COOKIE['jsr_sess'])) {
            return null;
        }
        Http::startSession();
        $id = (int) ($_SESSION['uid'] ?? 0);
        if ($id === 0) {
            return null;
        }
        if (time() - (int) ($_SESSION['seen'] ?? 0) > self::IDLE_SECONDS) {
            self::logout();
            return null;
        }
        $u = Db::one('SELECT id, name, email, role, is_active, session_version FROM users WHERE id = ?', [$id]);
        if (!$u || (int) $u['is_active'] !== 1 || (int) $u['session_version'] !== (int) ($_SESSION['uver'] ?? 0)) {
            self::logout();
            return null;
        }
        $_SESSION['seen'] = time();
        return self::$user = $u;
    }

    public static function isChief(?array $u = null): bool
    {
        $u ??= self::user();
        return $u !== null && in_array($u['role'], ['editor_in_chief', 'admin'], true);
    }

    public static function isAdmin(?array $u = null): bool
    {
        $u ??= self::user();
        return $u !== null && $u['role'] === 'admin';
    }

    /** SQL condition limiting papers to what this editor may see (section editors: their sections only). */
    public static function scope(array $u, string $alias = 'p'): array
    {
        if (self::isChief($u)) {
            return ['1 = 1', []];
        }
        return ["$alias.category_id IN (SELECT id FROM categories WHERE editor_id = ?)", [(int) $u['id']]];
    }

    /** Creates an invitation or reset link token. Returns the raw token (only its hash is stored). */
    public static function createToken(int $userId, string $purpose): string
    {
        $token = bin2hex(random_bytes(32));
        Db::run('UPDATE password_tokens SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL', [$userId]);
        Db::run('INSERT INTO password_tokens (user_id, token_hash, purpose, expires_at) VALUES (?, ?, ?, ?)',
            [$userId, hash('sha256', $token), $purpose, gmdate('Y-m-d H:i:s', time() + 3600 * self::TOKEN_HOURS[$purpose])]);
        return $token;
    }

    /** The valid, unused token row joined with its user, or null. */
    public static function findToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        return Db::one(
            'SELECT t.id, t.user_id, t.purpose, u.name, u.email FROM password_tokens t JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.used_at IS NULL AND t.expires_at > UTC_TIMESTAMP() AND u.is_active = 1',
            [hash('sha256', $token)]
        );
    }

    /** Sets a new password, burns the token and signs out every other session of that user. */
    public static function usePasswordToken(array $row, string $password): void
    {
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $n = Db::run('UPDATE password_tokens SET used_at = UTC_TIMESTAMP() WHERE id = ? AND used_at IS NULL', [$row['id']]);
            if ($n !== 1) {
                throw new \RuntimeException('token already used');
            }
            Db::run('UPDATE users SET password_hash = ?, session_version = session_version + 1 WHERE id = ?',
                [password_hash($password, PASSWORD_DEFAULT), $row['user_id']]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function passwordError(string $password, string $confirm): ?string
    {
        if (mb_strlen($password) < 12) {
            return 'ed.pw_short';
        }
        if (strlen($password) > 200) {
            return 'ed.pw_long';
        }
        if (!hash_equals($password, $confirm)) {
            return 'ed.pw_mismatch';
        }
        return null;
    }
}
