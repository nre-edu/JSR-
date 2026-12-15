<?php
declare(strict_types=1);

namespace Jsr;

/** Editorial decisions: allowed transitions, checklist, notes, audit log and the emails that follow. */
final class Editorial
{
    /** Suitability checklist (from the policy draft). required = a "no" means the paper cannot be approved. */
    public const CHECKLIST = [
        ['key' => 'c1', 'required' => true],   // declarations signed, corresponding author verified
        ['key' => 'c2', 'required' => true],   // rejected: proof of rejection / idea: never submitted, nothing hidden
        ['key' => 'c3', 'required' => true],   // no personal data
        ['key' => 'c4', 'required' => true],   // no prohibited content (idea: no fabricated reference)
        ['key' => 'c5', 'required' => true],   // rejected: reason clear / idea: real discussion value, limits stated
        ['key' => 'c6', 'required' => false],  // extra notice needed?
        ['key' => 'c7', 'required' => false],  // field and keywords correct
    ];

    /** action => statuses it may start from */
    public const TRANSITIONS = [
        'approved' => ['pending', 'escalated', 'revision'],
        'revision' => ['pending', 'escalated'],
        'escalated' => ['pending', 'revision'],
        'rejected' => ['pending', 'escalated', 'revision'],
        'removed' => ['approved'],
        'restored' => ['removed'],
    ];
    public const NOTICES = ['none', 'medical', 'financial', 'legal'];

    public static function checklistLabel(string $key, string $track): string
    {
        $k = 'ed.' . $key . ($track === 'idea' && in_array($key, ['c2', 'c4', 'c5'], true) ? '_idea' : '');
        return t($k);
    }

    /** Actions this editor may take on this paper now. */
    public static function allowedActions(array $paper, array $user): array
    {
        $out = [];
        foreach (self::TRANSITIONS as $action => $from) {
            if (!in_array($paper['status'], $from, true)) {
                continue;
            }
            // Referred papers, health papers and restores need the editor-in-chief (or admin).
            // A section editor may remove (urgent takedown is protective; the chief can restore).
            if (!Auth::isChief($user) && ($action === 'restored' || $paper['status'] === 'escalated'
                    || ($action === 'approved' && (int) $paper['needs_chief_approval'] === 1))) {
                continue;
            }
            if ($action === 'escalated' && Auth::isChief($user)) {
                continue; // nothing above the editor-in-chief
            }
            $out[] = $action;
        }
        return $out;
    }

    /**
     * Applies a decision. Returns [errors, emails queued].
     * $in: action, checklist (array of keys), editor_note (public), internal_note, extra_notice.
     */
    public static function decide(array $paper, array $user, array $in): array
    {
        $action = (string) ($in['action'] ?? '');
        $errors = [];
        if (!in_array($action, self::allowedActions($paper, $user), true)) {
            return [[t('ed.err_action')], 0];
        }
        $checked = array_values(array_intersect(Submission::strings($in['checklist'] ?? null), array_column(self::CHECKLIST, 'key')));
        $note = trim((string) ($in['editor_note'] ?? ''));
        $internal = trim((string) ($in['internal_note'] ?? ''));
        $notice = (string) ($in['extra_notice'] ?? $paper['extra_notice']);
        if (!in_array($notice, self::NOTICES, true)) {
            $errors[] = t('ed.err_notice');
        }
        if (mb_strlen($note) > 3000 || mb_strlen($internal) > 5000) {
            $errors[] = t('ed.err_long');
        }
        if ($action === 'approved') {
            foreach (self::CHECKLIST as $c) {
                if ($c['required'] && !in_array($c['key'], $checked, true)) {
                    $errors[] = t('ed.err_checklist');
                    break;
                }
            }
        }
        if (in_array($action, ['revision', 'rejected', 'removed', 'escalated'], true) && $internal === '' && $note === '') {
            $errors[] = t('ed.err_reason');
        }
        if ($errors) {
            return [$errors, 0];
        }

        $status = $action === 'restored' ? 'approved' : $action;
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            // Re-check the status inside the transaction: two editors may act at the same time.
            $current = Db::value('SELECT status FROM papers WHERE id = ? FOR UPDATE', [$paper['id']]);
            if (!in_array($current, self::TRANSITIONS[$action], true)) {
                $pdo->rollBack();
                return [[t('ed.err_changed')], 0];
            }
            Db::run(
                'UPDATE papers SET status = ?, editor_id = ?, editor_note = ?, editor_internal_note = ?, extra_notice = ?,
                    reviewed_at = UTC_TIMESTAMP(), published_at = IF(? = \'approved\', COALESCE(published_at, UTC_TIMESTAMP()), published_at)
                 WHERE id = ?',
                [$status, $user['id'], $note !== '' ? $note : null, $internal !== '' ? $internal : null, $notice, $status, $paper['id']]
            );
            Db::run('INSERT INTO editorial_log (paper_id, editor_id, action, checklist, note) VALUES (?, ?, ?, ?, ?)',
                [$paper['id'], $user['id'], $action, json_encode($checked), $internal !== '' ? $internal : null]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        App::log('editor: decision', ['paper' => $paper['ref_code'], 'action' => $action, 'user' => $user['id']]);
        // Emails only after the commit: none for a decision that was rolled back, and no lock held while sending.
        $mails = self::emails($paper, $action, $note);
        return [[], $mails];
    }

    /** Emails that follow a decision, in Arabic and English. Returns how many were queued. */
    private static function emails(array $paper, string $action, string $note): int
    {
        if (!in_array($action, ['approved', 'revision', 'rejected', 'removed'], true)) {
            return 0;
        }
        $base = rtrim((string) App::config('base_url', ''), '/');
        $authors = Db::all('SELECT id, name, email, is_corresponding, consent_token, consented_at FROM authors WHERE paper_id = ? ORDER BY sort_order', [$paper['id']]);
        $n = 0;
        $both = static function (string $key, array $p) use ($paper): array {
            return [Lang::t($key, $p + ['ref' => $paper['ref_code']], 'ar'), Lang::t($key, $p + ['ref' => $paper['ref_code']], 'en')];
        };
        foreach ($authors as $a) {
            if ((int) $a['is_corresponding'] !== 1) {
                continue;
            }
            [$sa, $se] = $both('mail.' . $action . '_subject', []);
            $link = $base . url('/ar/paper/' . $paper['ref_code']);
            $vars = ['name' => $a['name'], 'title' => $paper['title_ar'], 'link' => $link, 'note' => $note !== '' ? $note : '—'];
            $bodyAr = Lang::t('mail.' . $action . '_body', $vars, 'ar');
            $bodyEn = Lang::t('mail.' . $action . '_body', ['title' => $paper['title_en'], 'link' => $base . url('/en/paper/' . $paper['ref_code'])] + $vars, 'en');
            Mailer::queue($a['email'], $sa . ' / ' . $se, $bodyAr . "\n\n— — —\n\n" . $bodyEn . "\n", (int) $paper['id']);
            $n++;
        }
        if ($action === 'approved') {
            foreach ($authors as $a) {
                if ((int) $a['is_corresponding'] === 1 || $a['consented_at'] !== null || !$a['consent_token']) {
                    continue;
                }
                $vars = ['name' => $a['name'], 'title' => $paper['title_ar'], 'ref' => $paper['ref_code']];
                $bodyAr = Lang::t('mail.consent_body', $vars + ['link' => $base . url('/ar/consent/' . $a['consent_token'])], 'ar');
                $bodyEn = Lang::t('mail.consent_body', ['title' => $paper['title_en'], 'link' => $base . url('/en/consent/' . $a['consent_token'])] + $vars, 'en');
                [$sa, $se] = $both('mail.consent_subject', []);
                Mailer::queue($a['email'], $sa . ' / ' . $se, $bodyAr . "\n\n— — —\n\n" . $bodyEn . "\n", (int) $paper['id']);
                $n++;
            }
        }
        return $n;
    }
}
