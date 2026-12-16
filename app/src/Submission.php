<?php
declare(strict_types=1);

namespace Jsr;

/**
 * Submission form: reference data, validation and saving.
 * Validation returns translated error messages; nothing is written until everything is valid.
 */
final class Submission
{
    public const PDF_MAX = 10 * 1024 * 1024;
    public const PROOF_MAX = 5 * 1024 * 1024;
    public const PER_IP_PER_DAY = 5;
    public const CONFIRM_DAYS = 7; // unconfirmed submissions are deleted after this
    public const MIN_SECONDS = 20; // a person cannot fill this form faster (config submit_min_seconds overrides, for tests)

    public const ENUMS = [
        'track' => ['rejected', 'idea'],
        'language' => ['ar', 'en', 'other'],
        'research_type' => ['experimental', 'observational', 'review', 'theoretical', 'case', 'other'],
        'ai_level' => ['none', 'assist', 'partial', 'full'],
        'venue_type' => ['journal', 'conference', 'thesis', 'funding', 'preprint', 'other'],
        'rejection_stage' => ['desk', 'review', 'revision'],
        'license' => ['CC BY 4.0', 'CC BY-NC 4.0'],
    ];

    public static function minSeconds(): int
    {
        return max(0, (int) App::config('submit_min_seconds', self::MIN_SECONDS));
    }

    /** Signed time the form was first shown. Kept across error pages, tabs and expired sessions. */
    public static function stamp(?string $posted = null): string
    {
        if ($posted !== null && self::stampTime($posted) !== null) {
            return $posted;
        }
        $t = (string) time();
        return $t . '.' . substr(hash_hmac('sha256', 'form|' . $t, App::secret()), 0, 32);
    }

    /** Time inside a valid stamp, or null. */
    public static function stampTime(string $stamp): ?int
    {
        if (!preg_match('/^(\d{9,11})\.([a-f0-9]{32})$/', $stamp, $m)) {
            return null;
        }
        $ok = hash_equals(substr(hash_hmac('sha256', 'form|' . $m[1], App::secret()), 0, 32), $m[2]);
        return $ok && (int) $m[1] <= time() ? (int) $m[1] : null;
    }

    /** String values of an array field; nested arrays and other junk are dropped. */
    public static function strings(mixed $v): array
    {
        return array_values(array_filter((array) $v, 'is_string'));
    }

    /** Categories open for submission: those with an editor, or all when config open_all_sections is true. */
    public static function openCategories(): array
    {
        $all = (bool) App::config('open_all_sections', false);
        return Db::all('SELECT id, slug, name_ar, name_en FROM categories WHERE is_active = 1'
            . ($all ? '' : ' AND editor_id IS NOT NULL') . ' ORDER BY sort_order, id');
    }

    public static function reasons(): array
    {
        return Db::all('SELECT id, code, label_ar, label_en FROM rejection_reasons ORDER BY sort_order, id');
    }

    /** Latest active version of each declaration. */
    public static function declarations(): array
    {
        return Db::all(
            'SELECT d.id, d.code, d.track, d.text_ar, d.text_en FROM declarations d
             WHERE d.is_active = 1 AND d.version = (SELECT MAX(v.version) FROM declarations v WHERE v.code = d.code AND v.is_active = 1)
             ORDER BY d.sort_order, d.id'
        );
    }

    public static function words(string $s): int
    {
        $parts = preg_split('/\s+/u', trim($s), -1, PREG_SPLIT_NO_EMPTY);
        return $parts === false ? 0 : count($parts);
    }

    public static function validOrcid(string $id): bool
    {
        if (!preg_match('/^\d{4}-\d{4}-\d{4}-\d{3}[\dX]$/', $id)) {
            return false;
        }
        $d = str_replace('-', '', $id);
        $total = 0;
        for ($i = 0; $i < 15; $i++) {
            $total = ($total + (int) $d[$i]) * 2;
        }
        $check = (12 - $total % 11) % 11;
        return $d[15] === ($check === 10 ? 'X' : (string) $check);
    }

    /** Trimmed string from POST; arrays and bad UTF-8 become ''. */
    public static function str(array $post, string $key): string
    {
        $v = $post[$key] ?? '';
        if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) {
            return '';
        }
        return trim(str_replace("\r\n", "\n", $v));
    }

    /**
     * @return array{0:array<string>,1:array} [errors, clean data]
     */
    public static function validate(array $post, array $files, array $categories, array $reasons, array $declarations): array
    {
        $err = [];
        $d = [];
        $s = static fn (string $k) => self::str($post, $k);
        $label = static fn (string $key) => rtrim(t($key), ' *');
        $need = static function (string $field, string $labelKey, int $max) use (&$err, &$d, $s, $label): void {
            $d[$field] = $s($field);
            if ($d[$field] === '') {
                $err[$field] = t('v.required', ['field' => $label($labelKey)]);
            } elseif (mb_strlen($d[$field]) > $max) {
                $err[$field] = t('v.too_long', ['field' => $label($labelKey), 'max' => $max]);
            }
        };
        $opt = static function (string $field, string $labelKey, int $max) use (&$err, &$d, $s, $label): void {
            $d[$field] = $s($field);
            if (mb_strlen($d[$field]) > $max) {
                $err[$field] = t('v.too_long', ['field' => $label($labelKey), 'max' => $max]);
            }
            if ($d[$field] === '') {
                $d[$field] = null;
            }
        };
        $enum = static function (string $field, string $labelKey) use (&$err, &$d, $s, $label): void {
            $d[$field] = $s($field);
            if (!in_array($d[$field], self::ENUMS[$field], true)) {
                $err[$field] = $d[$field] === '' ? t('v.required', ['field' => $label($labelKey)]) : t('v.choice', ['field' => $label($labelKey)]);
            }
        };
        $wordsBetween = static function (string $field, string $labelKey, int $min, int $max) use (&$err, &$d, $label): void {
            if (!isset($err[$field]) && $d[$field] !== null && $d[$field] !== '') {
                $n = self::words($d[$field]);
                if ($n < $min || $n > $max) {
                    $err[$field] = t('v.words', ['field' => $label($labelKey), 'min' => $min, 'max' => $max, 'n' => $n]);
                }
            }
        };

        $enum('track', 'sub.track');
        $track = $d['track'];
        $need('why_publish', 'sub.why', 3000);

        $need('title_ar', 'sub.title_ar', 300);
        $need('title_en', 'sub.title_en', 300);
        $catSlug = $s('category');
        $cat = null;
        foreach ($categories as $c) {
            if ($c['slug'] === $catSlug) {
                $cat = $c;
            }
        }
        if ($cat === null) {
            $err['category'] = t($catSlug === '' ? 'v.required' : 'v.choice', ['field' => $label('sub.category')]);
        }
        $d['category_id'] = $cat['id'] ?? null;
        $enum('language', 'sub.language');
        $need('abstract_ar', 'sub.abstract_ar', 5000);
        $need('abstract_en', 'sub.abstract_en', 5000);
        $wordsBetween('abstract_ar', 'sub.abstract_ar', 150, 300);
        $wordsBetween('abstract_en', 'sub.abstract_en', 150, 300);
        $need('keywords', 'sub.keywords', 300);
        if (!isset($err['keywords'])) {
            $kw = array_values(array_filter(array_map('trim', preg_split('/[,،;؛]+/u', $d['keywords']) ?: [])));
            if (count($kw) < 3 || count($kw) > 6) {
                $err['keywords'] = t('v.keywords');
            }
            $d['keywords'] = implode('، ', $kw);
        }
        $enum('research_type', 'sub.rtype');

        $enum('ai_level', 'sub.ai_level');
        $opt('ai_tools', 'sub.ai_tools', 300);
        if (($d['ai_level'] ?? '') !== 'none' && !isset($err['ai_level']) && $d['ai_tools'] === null) {
            $err['ai_tools'] = t('v.ai_tools');
        }
        $d['ai_logs_kept'] = !empty($post['ai_logs_kept']) ? 1 : 0;

        // Track-specific fields. The other track's fields are cleared, never stored.
        foreach (['venue_type', 'venue_name', 'rejected_on', 'rejection_stage', 'rejection_summary', 'lessons',
                     'idea_sentence', 'core_idea', 'expected_rejection', 'limitations', 'test_plan'] as $f) {
            $d[$f] = null;
        }
        $d['hide_venue'] = 0;
        $d['reason_ids'] = [];
        if ($track === 'rejected') {
            $enum('venue_type', 'sub.venue_type');
            $enum('rejection_stage', 'sub.stage');
            $need('venue_name', 'sub.venue_name', 200);
            $d['hide_venue'] = !empty($post['hide_venue']) ? 1 : 0;
            $d['rejected_on'] = $s('rejected_on');
            $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $d['rejected_on']);
            if (!$dt || $dt->format('Y-m-d') !== $d['rejected_on'] || $dt > new \DateTimeImmutable('tomorrow') || $dt < new \DateTimeImmutable('1950-01-01')) {
                $err['rejected_on'] = t('v.date');
            }
            $valid = array_column($reasons, 'id', 'code');
            foreach (self::strings($post['reasons'] ?? null) as $code) {
                if (isset($valid[$code])) {
                    $d['reason_ids'][] = (int) $valid[$code];
                }
            }
            $d['reason_ids'] = array_values(array_unique($d['reason_ids']));
            if (!$d['reason_ids']) {
                $err['reasons'] = t('v.reasons');
            }
            $need('rejection_summary', 'sub.summary', 6000);
            $wordsBetween('rejection_summary', 'sub.summary', 100, 500);
            $opt('lessons', 'sub.lessons', 3000);
        } elseif ($track === 'idea') {
            $need('idea_sentence', 'sub.idea_sentence', 200);
            $need('core_idea', 'sub.core_idea', 3000);
            $need('expected_rejection', 'sub.expected', 3000);
            $need('limitations', 'sub.limits', 3000);
            $opt('test_plan', 'sub.test_plan', 3000);
        }

        $need('author_name', 'sub.name', 120);
        $need('affiliation', 'sub.affiliation', 200);
        $d['author_email'] = strtolower($s('author_email'));
        if (!filter_var($d['author_email'], FILTER_VALIDATE_EMAIL) || strlen($d['author_email']) > 190) {
            $err['author_email'] = t('v.email');
        }
        $d['orcid'] = strtoupper($s('orcid'));
        if ($d['orcid'] === '') {
            $d['orcid'] = null;
        } elseif (!self::validOrcid($d['orcid'])) {
            $err['orcid'] = t('v.orcid');
        }
        $d['show_author'] = !empty($post['show_author']) ? 1 : 0;

        $d['coauthors'] = [];
        $lines = array_values(array_filter(array_map('trim', explode("\n", $s('coauthors')))));
        if (count($lines) > 20) {
            $err['coauthors'] = t('v.coauthors_max');
        } else {
            foreach ($lines as $i => $line) {
                $parts = array_map('trim', explode('|', $line));
                $email = strtolower($parts[2] ?? '');
                if (count($parts) !== 3 || $parts[0] === '' || mb_strlen($parts[0]) > 120 || mb_strlen($parts[1]) > 200
                    || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
                    $err['coauthors'] = t('v.coauthor', ['n' => $i + 1]);
                    break;
                }
                if ($email === $d['author_email'] || in_array($email, array_column($d['coauthors'], 'email'), true)) {
                    $err['coauthors'] = t('v.coauthor_dup', ['n' => $i + 1]);
                    break;
                }
                $d['coauthors'][] = ['name' => $parts[0], 'affiliation' => $parts[1] ?: null, 'email' => $email];
            }
        }

        $hs = $s('human_subjects');
        if ($hs !== '0' && $hs !== '1') {
            $err['human_subjects'] = t('v.required', ['field' => $label('sub.human')]);
        }
        $d['human_subjects'] = (int) $hs;
        $opt('ethics_ref', 'sub.ethics_ref', 120);
        if ($hs === '1' && $d['ethics_ref'] === null) {
            $err['ethics_ref'] = t('v.ethics');
        }
        $need('coi', 'sub.coi', 300);
        $opt('data_url', 'sub.data_url', 255);
        if ($d['data_url'] !== null && (!preg_match('#^https?://#i', $d['data_url']) || !filter_var($d['data_url'], FILTER_VALIDATE_URL))) {
            $err['data_url'] = t('v.url');
        }
        $enum('license', 'sub.license');

        // Declarations: every active one for 'all' and for the chosen track.
        $d['declaration_ids'] = [];
        $accepted = self::strings($post['decl'] ?? null);
        $missing = false;
        foreach ($declarations as $decl) {
            if ($decl['track'] !== 'all' && $decl['track'] !== $track) {
                continue;
            }
            if (!in_array((string) $decl['id'], $accepted, true)) {
                $missing = true;
            }
            $d['declaration_ids'][] = (int) $decl['id'];
        }
        if ($missing || !$d['declaration_ids']) {
            $err['decl'] = t('v.decl');
        }
        $need('signature', 'sub.signature', 120);
        if (!isset($err['signature']) && !isset($err['author_name'])
            && mb_strtolower(preg_replace('/\s+/u', ' ', $d['signature'])) !== mb_strtolower(preg_replace('/\s+/u', ' ', $d['author_name']))) {
            $err['signature'] = t('v.signature');
        }

        // Files last, so their messages come after the field messages.
        $e = Upload::check($files['file'] ?? null, Upload::PDF, self::PDF_MAX, true);
        if ($e) {
            $err['file'] = t($e, ['field' => $label('sub.file'), 'mb' => 10]);
        }
        if ($track === 'rejected') {
            $e = Upload::check($files['proof'] ?? null, Upload::PROOF, self::PROOF_MAX, true);
            if ($e) {
                $err['proof'] = t($e, ['field' => $label('sub.proof'), 'mb' => 5]);
            }
        }
        return [$err, $d];
    }

    /** Same author and title in the last 30 minutes (double click, second tab, reload): that paper's id, ref and status. */
    public static function recentDuplicate(array $d): ?array
    {
        return Db::one(
            'SELECT p.id, p.ref_code, p.status FROM papers p JOIN authors a ON a.paper_id = p.id AND a.is_corresponding = 1
             WHERE a.email = ? AND p.title_en = ? AND p.track = ? AND p.submitted_at >= ? ORDER BY p.id DESC LIMIT 1',
            [$d['author_email'], $d['title_en'], $d['track'], gmdate('Y-m-d H:i:s', time() - 1800)]
        );
    }

    /** Re-sending is allowed at most every 10 minutes and 3 times per paper (no mail bombing through duplicates). */
    public static function mayResendConfirmation(int $paperId): bool
    {
        $r = Db::one("SELECT COUNT(*) AS n, MAX(created_at) AS last FROM mail_outbox WHERE paper_id = ? AND subject LIKE '%Confirm your submission%'", [$paperId]);
        return (int) $r['n'] < 3 && ($r['last'] === null || strtotime($r['last'] . ' UTC') < time() - 600);
    }

    /** New confirmation token for a paper (old links stop working). Returns the raw token. */
    public static function newConfirmToken(int $paperId): string
    {
        $token = bin2hex(random_bytes(32));
        Db::run("UPDATE papers SET confirm_hash = ? WHERE id = ? AND status = 'incomplete'", [hash('sha256', $token), $paperId]);
        return $token;
    }

    /** Unconfirmed paper for a link token, still within CONFIRM_DAYS, or null. */
    public static function findByConfirmToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        return Db::one(
            "SELECT id, ref_code, title_ar, title_en, status FROM papers
             WHERE confirm_hash = ? AND status = 'incomplete' AND submitted_at >= ?",
            [hash('sha256', $token), gmdate('Y-m-d H:i:s', time() - 86400 * self::CONFIRM_DAYS)]
        );
    }

    /** incomplete -> pending. Returns false if it was confirmed meanwhile. */
    public static function confirm(int $paperId): bool
    {
        return Db::run("UPDATE papers SET status = 'pending', confirmed_at = UTC_TIMESTAMP(), confirm_hash = NULL
                        WHERE id = ? AND status = 'incomplete'", [$paperId]) === 1;
    }

    /** Deletes unconfirmed submissions older than CONFIRM_DAYS, with their files. Best effort, runs on new submissions. */
    public static function purgeUnconfirmed(): int
    {
        $old = Db::all("SELECT id, file_path, proof_path, reviews_path FROM papers WHERE status = 'incomplete' AND submitted_at < ? LIMIT 50",
            [gmdate('Y-m-d H:i:s', time() - 86400 * self::CONFIRM_DAYS)]);
        foreach ($old as $p) {
            if (Db::run("DELETE FROM papers WHERE id = ? AND status = 'incomplete'", [$p['id']]) === 1) {
                Upload::delete($p['file_path']);
                Upload::delete($p['proof_path']);
                Upload::delete($p['reviews_path']);
            }
        }
        return count($old);
    }

    /** Writes (and, when mail is on, sends) the confirmation email in Arabic and English. */
    public static function sendConfirmation(array $paper, string $email, string $name, string $token): void
    {
        $base = rtrim((string) App::config('base_url', ''), '/');
        $vars = ['name' => $name, 'ref' => $paper['ref_code'], 'days' => self::CONFIRM_DAYS];
        $ar = Lang::t('mail.confirm_body', $vars + ['title' => $paper['title_ar'], 'link' => $base . url('/ar/submit/confirm/' . $token)], 'ar');
        $en = Lang::t('mail.confirm_body', $vars + ['title' => $paper['title_en'], 'link' => $base . url('/en/submit/confirm/' . $token)], 'en');
        $subject = Lang::t('mail.confirm_subject', $vars, 'ar') . ' / ' . Lang::t('mail.confirm_subject', $vars, 'en');
        $status = Mailer::queue($email, $subject, $ar . "\n\n— — —\n\n" . $en . "\n", (int) $paper['id']);
        if ($status === 'sent') {
            // Once delivered, the outbox copy must not hold a working link (only its hash is stored elsewhere).
            Db::run("UPDATE mail_outbox SET body = REPLACE(body, ?, '[…]') WHERE paper_id = ? AND status = 'sent'", [$token, $paper['id']]);
        }
    }

    /** Idea track: one submission per corresponding author per calendar month. */
    public static function ideaLimitReached(string $email): bool
    {
        return (int) Db::value(
            "SELECT COUNT(*) FROM papers p JOIN authors a ON a.paper_id = p.id AND a.is_corresponding = 1
             WHERE a.email = ? AND p.track = 'idea' AND p.status <> 'incomplete' AND p.submitted_at >= ?",
            [$email, gmdate('Y-m-01 00:00:00')]
        ) > 0;
    }

    public static function ipLimitReached(?string $ipBin): bool
    {
        if ($ipBin === null) {
            return false;
        }
        return (int) Db::value('SELECT COUNT(*) FROM papers WHERE submitter_ip = ? AND submitted_at >= ?',
            [$ipBin, gmdate('Y-m-d H:i:s', time() - 86400)]) >= self::PER_IP_PER_DAY;
    }

    public static function ipBin(): ?string
    {
        $bin = @inet_pton((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        return $bin === false ? null : $bin;
    }

    /**
     * Stores files and rows in one transaction; removes the files if anything fails.
     * The paper starts 'incomplete' until the author confirms their email. Returns [paper id, reference, confirmation token].
     */
    public static function save(array $d, array $files): array
    {
        $stored = [];
        $pdo = Db::pdo();
        try {
            $stored['file'] = Upload::store($files['file'], Upload::PDF);
            if ($d['track'] === 'rejected') {
                $stored['proof'] = Upload::store($files['proof'], Upload::PROOF);
            }
            for ($attempt = 1; ; $attempt++) {
                $pdo->beginTransaction();
                try {
                    $ref = self::nextRef();
                    $token = bin2hex(random_bytes(32));
                    $id = self::insert($d, $stored, $ref, hash('sha256', $token));
                    $pdo->commit();
                    return [$id, $ref, $token];
                } catch (\PDOException $e) {
                    $pdo->rollBack();
                    // 23000 duplicate key, 40001 deadlock: a simultaneous submission, try again
                    if (!in_array((string) $e->getCode(), ['23000', '40001'], true) || $attempt >= 3) {
                        throw $e;
                    }
                }
            }
        } catch (\Throwable $e) {
            foreach ($stored as $rel) {
                Upload::delete($rel);
            }
            throw $e;
        }
    }

    /**
     * Next reference number from a per-year counter row (row lock, no gap locks).
     * The first number of a year continues after any existing JSR-YYYY-n (demo or imported papers).
     */
    private static function nextRef(): string
    {
        $year = (int) gmdate('Y');
        $start = (int) Db::value('SELECT COALESCE(MAX(CAST(SUBSTRING(ref_code, 10) AS UNSIGNED)), 0) FROM papers WHERE ref_code LIKE ?', ["JSR-$year-%"]) + 1;
        Db::run('INSERT INTO ref_counters (year, n) VALUES (?, LAST_INSERT_ID(?)) ON DUPLICATE KEY UPDATE n = LAST_INSERT_ID(GREATEST(n + 1, ?))', [$year, $start, $start]);
        $n = (int) Db::value('SELECT LAST_INSERT_ID()');
        return sprintf('JSR-%d-%04d', $year, $n);
    }

    private static function insert(array $d, array $stored, string $ref, string $confirmHash): int
    {
        $cols = ['ref_code' => $ref, 'track' => $d['track'], 'why_publish' => $d['why_publish'],
            'title_ar' => $d['title_ar'], 'title_en' => $d['title_en'], 'category_id' => $d['category_id'],
            'language' => $d['language'], 'abstract_ar' => $d['abstract_ar'], 'abstract_en' => $d['abstract_en'],
            'file_path' => $stored['file'], 'keywords' => $d['keywords'], 'research_type' => $d['research_type'],
            'proof_path' => $stored['proof'] ?? null, 'ai_level' => $d['ai_level'], 'ai_tools' => $d['ai_tools'],
            'ai_logs_kept' => $d['ai_logs_kept'], 'venue_type' => $d['venue_type'], 'venue_name' => $d['venue_name'],
            'hide_venue' => $d['hide_venue'], 'rejected_on' => $d['rejected_on'], 'rejection_stage' => $d['rejection_stage'],
            'rejection_summary' => $d['rejection_summary'], 'idea_sentence' => $d['idea_sentence'], 'core_idea' => $d['core_idea'],
            'expected_rejection' => $d['expected_rejection'], 'limitations' => $d['limitations'], 'test_plan' => $d['test_plan'],
            'lessons' => $d['lessons'], 'human_subjects' => $d['human_subjects'], 'ethics_ref' => $d['ethics_ref'],
            'coi' => $d['coi'], 'data_url' => $d['data_url'], 'license' => $d['license'], 'show_author' => $d['show_author'],
            'signature' => $d['signature'], 'status' => 'incomplete', 'submitter_ip' => self::ipBin(), 'confirm_hash' => $confirmHash];
        Db::run('INSERT INTO papers (' . implode(', ', array_keys($cols)) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')', array_values($cols));
        $id = (int) Db::pdo()->lastInsertId();

        Db::run('INSERT INTO authors (paper_id, name, affiliation, email, orcid, is_corresponding, sort_order) VALUES (?, ?, ?, ?, ?, 1, 0)',
            [$id, $d['author_name'], $d['affiliation'], $d['author_email'], $d['orcid']]);
        foreach ($d['coauthors'] as $i => $a) {
            Db::run('INSERT INTO authors (paper_id, name, affiliation, email, is_corresponding, consent_token, sort_order) VALUES (?, ?, ?, ?, 0, ?, ?)',
                [$id, $a['name'], $a['affiliation'], $a['email'], bin2hex(random_bytes(32)), $i + 1]);
        }
        foreach ($d['reason_ids'] as $rid) {
            Db::run('INSERT INTO paper_reasons (paper_id, reason_id) VALUES (?, ?)', [$id, $rid]);
        }
        foreach ($d['declaration_ids'] as $did) {
            Db::run('INSERT INTO paper_declarations (paper_id, declaration_id) VALUES (?, ?)', [$id, $did]);
        }
        return $id;
    }
}
