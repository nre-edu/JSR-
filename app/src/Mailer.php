<?php
declare(strict_types=1);

namespace Jsr;

/**
 * Every email goes to mail_outbox first. With config mail.enabled = true it is also sent with PHP mail()
 * (Hostinger delivers it from the site's domain). Otherwise it waits as 'manual' for an editor to send by hand.
 */
final class Mailer
{
    public static function enabled(): bool
    {
        return (bool) App::config('mail.enabled', false);
    }

    public static function queue(string $to, string $subject, string $body, ?int $paperId = null): string
    {
        $subject = str_replace(["\r", "\n"], ' ', $subject);
        $status = 'manual';
        if (self::enabled() && filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $from = (string) App::config('mail.from', '');
            $name = (string) App::config('mail.from_name', 'JSR');
            $headers = [
                'MIME-Version' => '1.0',
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Transfer-Encoding' => '8bit',
                'From' => '=?UTF-8?B?' . base64_encode($name) . '?= <' . $from . '>',
            ];
            $ok = filter_var($from, FILTER_VALIDATE_EMAIL)
                && @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-f' . $from);
            $status = $ok ? 'sent' : 'failed';
            if (!$ok) {
                App::log('mail: sending failed', ['to' => $to]);
            }
        }
        Db::run('INSERT INTO mail_outbox (paper_id, to_email, subject, body, status, sent_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$paperId, $to, $subject, $body, $status, $status === 'sent' ? gmdate('Y-m-d H:i:s') : null]);
        return $status;
    }
}
