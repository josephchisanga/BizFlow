<?php

declare(strict_types=1);

namespace App;

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Sends email (password-reset codes) over SMTP with PHPMailer.
 *
 * SMTP uses STARTTLS for "tls" and implicit TLS for "ssl". The server
 * certificate is checked unless mail.verify_peer is false.
 *
 * The "log" driver writes the email to storage/mail.log instead; it only runs
 * when the app is in debug mode (this computer), for development and tests.
 */
final class Mailer
{
    private string $error = '';

    public function __construct(private array $cfg)
    {
    }

    public static function fromConfig(): self
    {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
        return new self($GLOBALS['config']['mail'] ?? []);
    }

    /** The reason the last send failed (no secrets in it). */
    public function lastError(): string
    {
        return $this->error;
    }

    /** True when emails can really be sent with the current settings. */
    public function isConfigured(): bool
    {
        if (($this->cfg['driver'] ?? '') === 'log') {
            return !empty($GLOBALS['config']['app']['debug']);
        }
        return ($this->cfg['driver'] ?? '') === 'smtp'
            && class_exists(PHPMailer::class)
            && ($this->cfg['host'] ?? '') !== ''
            && in_array(strtolower((string) ($this->cfg['encryption'] ?? 'tls')), ['tls', 'ssl', 'none'], true)
            && (int) ($this->cfg['port'] ?? 0) > 0
            && (int) ($this->cfg['port'] ?? 0) <= 65535
            && (empty($this->cfg['username']) || !empty($this->cfg['password']))
            && filter_var($this->from(), FILTER_VALIDATE_EMAIL) !== false;
    }

    /** Send a plain-text email (with a simple HTML copy). Returns true when the server accepted it. */
    public function send(string $to, string $subject, string $text, ?string $html = null): bool
    {
        $this->error = '';
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false || preg_match('/[\r\n]/', $to . $subject)) {
            return $this->fail('Invalid recipient or subject.');
        }
        if (!$this->isConfigured()) {
            return $this->fail('Email is not set up (see config/secrets.example.php).');
        }

        if (($this->cfg['driver'] ?? '') === 'log') {
            $message = $this->build($to, $subject, $text, $html);
            $file = (string) ($this->cfg['log_file'] ?? '');
            if ($file === '' || (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0700, true))) {
                return $this->fail('Mail log folder is not writable.');
            }
            $ok = @file_put_contents($file, "=== " . date('c') . " ===\n" . $message . "\n\n", FILE_APPEND | LOCK_EX);
            return $ok !== false ? true : $this->fail('Could not write the mail log.');
        }
        return $this->smtp($to, $subject, $text, $html);
    }

    /* ------------------------------ SMTP ------------------------------- */

    private function smtp(string $to, string $subject, string $text, ?string $html): bool
    {
        $enc = strtolower((string) ($this->cfg['encryption'] ?? 'tls'));
        $verify = (bool) ($this->cfg['verify_peer'] ?? true);
        $mailer = new PHPMailer(true);
        try {
            $mailer->isSMTP();
            $mailer->Host = (string) $this->cfg['host'];
            $mailer->Port = (int) ($this->cfg['port'] ?? 587);
            $mailer->Timeout = max(5, (int) ($this->cfg['timeout'] ?? 15));
            $mailer->SMTPAuth = !empty($this->cfg['username']);
            $mailer->Username = (string) ($this->cfg['username'] ?? '');
            $mailer->Password = (string) ($this->cfg['password'] ?? '');
            $mailer->SMTPDebug = 0;
            $mailer->SMTPAutoTLS = $enc === 'tls';
            $mailer->SMTPSecure = match ($enc) {
                'tls' => PHPMailer::ENCRYPTION_STARTTLS,
                'ssl' => PHPMailer::ENCRYPTION_SMTPS,
                default => '',
            };
            $mailer->SMTPOptions = ['ssl' => [
                'verify_peer'       => $verify,
                'verify_peer_name'  => $verify,
                'allow_self_signed' => !$verify,
                'peer_name'         => (string) $this->cfg['host'],
                'SNI_enabled'       => true,
            ]];
            $mailer->CharSet = PHPMailer::CHARSET_UTF8;
            $mailer->setFrom($this->from(), preg_replace('/[\r\n"]/', '', (string) ($this->cfg['from_name'] ?? 'BizFlow')));
            $mailer->addAddress($to);
            $mailer->Subject = $subject;
            $mailer->isHTML($html !== null);
            $mailer->Body = $html ?? $text;
            if ($html !== null) {
                $mailer->AltBody = $text;
            }
            // A Wi-Fi or DNS hiccup often clears within a second, so connect once
            // more before giving up. Nothing has been sent yet, so this cannot
            // send the email twice. A refused login is not retried.
            for ($try = 1; ; $try++) {
                try {
                    $mailer->smtpConnect();
                    break;
                } catch (\Throwable $e) {
                    if ($try === 2 || str_contains($e->getMessage() . $mailer->ErrorInfo, 'authenticate')) {
                        throw $e;
                    }
                    error_log('BizFlow mail: could not connect to ' . $mailer->Host . ':' . $mailer->Port . '; trying again.');
                    $mailer->smtpClose();
                    usleep(1500000);
                }
            }
            $mailer->send();
            return true;
        } catch (\Throwable $e) {
            $reason = $mailer->ErrorInfo !== '' ? $mailer->ErrorInfo : $e->getMessage();
            $password = (string) ($this->cfg['password'] ?? '');
            if ($password !== '') {
                $reason = str_replace($password, '[redacted]', $reason);
            }
            $reason = preg_replace('/\s*Detail:.*$/s', '', $reason);
            $reason = preg_replace('/[\x00-\x1F\x7F-\xFF]/', ' ', $reason);
            $reason = substr(trim(preg_replace('/\s+/', ' ', $reason)), 0, 500);
            return $this->fail(trim(preg_replace('/[\r\n]+/', ' ', $reason)));
        }
    }

    /* --------------------------- The message --------------------------- */

    private function from(): string
    {
        $from = (string) ($this->cfg['from_address'] ?? '');
        if ($from === '') {
            $from = (string) ($this->cfg['username'] ?? '');
        }
        // The development log needs no real sender.
        return $from === '' && ($this->cfg['driver'] ?? '') === 'log' ? 'no-reply@bizflow.local' : $from;
    }

    private function build(string $to, string $subject, string $text, ?string $html): string
    {
        $fromName = preg_replace('/[\r\n"]/', '', (string) ($this->cfg['from_name'] ?? 'BizFlow'));
        $domain = substr(strrchr($this->from(), '@') ?: '@bizflow.local', 1);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . $this->encodeHeader($fromName) . ' <' . $this->from() . '>',
            'To: <' . $to . '>',
            'Subject: ' . $this->encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
        ];
        $part = static fn (string $type, string $body): string =>
            "Content-Type: {$type}; charset=UTF-8\nContent-Transfer-Encoding: base64\n\n"
            . rtrim(chunk_split(base64_encode($body), 76, "\n"));

        if ($html === null) {
            return implode("\n", $headers) . "\n" . $part('text/plain', $text);
        }
        $b = 'bf_' . bin2hex(random_bytes(10));
        $headers[] = "Content-Type: multipart/alternative; boundary=\"{$b}\"";
        return implode("\n", $headers) . "\n\n"
            . "--{$b}\n" . $part('text/plain', $text) . "\n"
            . "--{$b}\n" . $part('text/html', $html) . "\n"
            . "--{$b}--";
    }

    private function encodeHeader(string $value): string
    {
        return preg_match('/[^\x20-\x7E]/', $value) ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
    }

    private function fail(string $why): bool
    {
        $this->error = $why;
        error_log('BizFlow mail: ' . $why);
        return false;
    }
}
