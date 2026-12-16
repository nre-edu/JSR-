<?php
declare(strict_types=1);

namespace Jsr;

/**
 * Every email is recorded in mail_outbox. With config mail.enabled = true it is also sent (SMTP through the
 * journal mailbox, or PHP mail()); otherwise it waits as 'manual' for an editor to send by hand.
 */
final class Mailer
{
    public static function enabled(): bool
    {
        return (bool) App::config('mail.enabled', false);
    }

    /** Sends one message with the configured transport ('smtp' recommended on Hostinger, or PHP 'mail'). */
    private static function deliver(string $to, string $subject, string $body): bool
    {
        $from = (string) App::config('mail.from', '');
        $name = (string) App::config('mail.from_name', 'JSR');
        try {
            // SMTP when asked for, or by default once an SMTP password is configured; otherwise PHP mail().
            $transport = (string) App::config('mail.transport', (string) App::config('mail.smtp.pass', '') !== '' ? 'smtp' : 'mail');
            if ($transport === 'smtp') {
                $c = (array) App::config('mail.smtp', []);
                (new Smtp((string) ($c['host'] ?? 'smtp.hostinger.com'), (int) ($c['port'] ?? 465), (string) ($c['user'] ?? $from), (string) ($c['pass'] ?? '')))
                    ->send($from, $name, $to, $subject, $body);
                return true;
            }
            if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('mail.from is not set');
            }
            $headers = ['MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => '8bit',
                'From' => Smtp::encode($name) . ' <' . $from . '>'];
            if (!@mail($to, str_replace("\r\n ", ' ', Smtp::encode($subject)), $body, $headers, '-f' . $from)) {
                throw new \RuntimeException('mail() returned false');
            }
            return true;
        } catch (\Throwable $e) {
            App::log('mail: sending failed', ['to' => $to, 'error' => $e->getMessage()]);
            return false;
        }
    }

    public static function queue(string $to, string $subject, string $body, ?int $paperId = null): string
    {
        $subject = str_replace(["\r", "\n"], ' ', $subject);
        $status = 'manual';
        if (self::enabled() && filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $status = self::deliver($to, $subject, $body) ? 'sent' : 'failed';
        }
        Db::run('INSERT INTO mail_outbox (paper_id, to_email, subject, body, status, sent_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$paperId, $to, $subject, $body, $status, $status === 'sent' ? gmdate('Y-m-d H:i:s') : null]);
        return $status;
    }
}
