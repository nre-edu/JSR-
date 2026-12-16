<?php
declare(strict_types=1);

namespace Jsr;

/**
 * Minimal SMTP client (implicit TLS on port 465, AUTH LOGIN) for sending through the host's mailbox,
 * so mail carries the domain's DKIM/SPF. No Composer needed. One message per connection.
 */
final class Smtp
{
    /** @var resource|null */
    private $fp = null;

    public function __construct(
        private string $host,
        private int $port,
        private string $user,
        private string $pass,
        private int $timeout = 15,
    ) {
    }

    /** @throws \RuntimeException on any failure */
    public function send(string $from, string $fromName, string $to, string $subject, string $body): void
    {
        foreach ([$from, $to] as $addr) {
            if (!filter_var($addr, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n<>]/', $addr)) {
                throw new \RuntimeException('bad address');
            }
        }
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $this->host]]);
        $fp = @stream_socket_client('ssl://' . $this->host . ':' . $this->port, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new \RuntimeException("connect failed: $errstr");
        }
        $this->fp = $fp;
        stream_set_timeout($fp, $this->timeout);
        try {
            $this->expect(220);
            $this->cmd('EHLO ' . (gethostname() ?: 'localhost'), 250);
            $this->cmd('AUTH LOGIN', 334);
            $this->cmd(base64_encode($this->user), 334);
            $this->cmd(base64_encode($this->pass), 235, true);
            $this->cmd('MAIL FROM:<' . $from . '>', 250);
            $this->cmd('RCPT TO:<' . $to . '>', [250, 251]);
            $this->cmd('DATA', 354);
            $headers = [
                'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
                'From: ' . self::encode($fromName) . ' <' . $from . '>',
                'To: <' . $to . '>',
                'Subject: ' . self::encode($subject),
                'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($from, '@'), 1) . '>',
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
            ];
            $data = implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($body), 76, "\r\n")) . "\r\n.";
            $this->cmd($data, 250);
            $this->write('QUIT');
        } finally {
            fclose($fp);
            $this->fp = null;
        }
    }

    /** RFC 2047: non-ASCII text as encoded-words of at most 75 characters, folded; ASCII with specials is quoted. */
    public static function encode(string $s): string
    {
        $s = trim(str_replace(["\r", "\n"], ' ', $s));
        if (!preg_match('/[^\x20-\x7e]/', $s)) {
            return preg_match('/[()<>@,;:\\\\".\[\]]/', $s) ? '"' . addcslashes($s, '"\\') . '"' : $s;
        }
        $words = [];
        foreach (mb_str_split($s) as $ch) {
            $last = count($words) - 1;
            if ($last >= 0 && strlen($words[$last] . $ch) <= 42) { // 42 bytes -> 56 base64 chars + 12 = 68
                $words[$last] .= $ch;
            } else {
                $words[] = $ch;
            }
        }
        return implode("\r\n ", array_map(static fn ($w) => '=?UTF-8?B?' . base64_encode($w) . '?=', $words));
    }

    private function cmd(string $line, int|array $ok, bool $secret = false): void
    {
        $this->write($line);
        $this->expect($ok, $secret ? 'AUTH' : strtok($line, ' :'));
    }

    private function write(string $line): void
    {
        if (fwrite($this->fp, $line . "\r\n") === false) {
            throw new \RuntimeException('write failed');
        }
    }

    private function expect(int|array $ok, string $what = 'greeting'): void
    {
        $reply = '';
        while (($line = fgets($this->fp, 1024)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($reply, 0, 3);
        if (!in_array($code, (array) $ok, true)) {
            throw new \RuntimeException("SMTP $what failed: " . trim(substr($reply, 0, 200)));
        }
    }
}
