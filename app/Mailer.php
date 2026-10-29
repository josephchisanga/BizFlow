<?php

declare(strict_types=1);

namespace App;

/**
 * Sends email (password-reset codes) over SMTP, the standard protocol every
 * mail provider supports, so no extra library or paid service is needed.
 *
 * - "tls" (port 587) upgrades the connection with STARTTLS before logging in;
 *   if the server does not offer it, nothing is sent (the password is never
 *   sent unencrypted). "ssl" (port 465) is encrypted from the start.
 * - The server's certificate is checked unless mail.verify_peer is false.
 * - Addresses and subjects are checked so no extra headers can be slipped in.
 * - Problems are written to the PHP error log, never the mail password.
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
            && ($this->cfg['host'] ?? '') !== ''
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
        $message = $this->build($to, $subject, $text, $html);

        if (($this->cfg['driver'] ?? '') === 'log') {
            $file = (string) ($this->cfg['log_file'] ?? '');
            if ($file === '' || (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0700, true))) {
                return $this->fail('Mail log folder is not writable.');
            }
            $ok = @file_put_contents($file, "=== " . date('c') . " ===\n" . $message . "\n\n", FILE_APPEND | LOCK_EX);
            return $ok !== false ? true : $this->fail('Could not write the mail log.');
        }
        return $this->smtp($to, $message);
    }

    /* ------------------------------ SMTP ------------------------------- */

    private function smtp(string $to, string $message): bool
    {
        $host = (string) $this->cfg['host'];
        $port = (int) ($this->cfg['port'] ?? 587);
        $enc = strtolower((string) ($this->cfg['encryption'] ?? 'tls'));
        $timeout = max(5, (int) ($this->cfg['timeout'] ?? 15));
        $verify = (bool) ($this->cfg['verify_peer'] ?? true);

        $ctx = stream_context_create(['ssl' => [
            'verify_peer'       => $verify,
            'verify_peer_name'  => $verify,
            'allow_self_signed' => !$verify,
            'peer_name'         => $host,
            'SNI_enabled'       => true,
        ]]);
        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $sock = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            return $this->fail("Could not connect to {$host}:{$port} ({$errstr}).");
        }
        stream_set_timeout($sock, $timeout);

        try {
            $this->expect($sock, [220]);
            $features = $this->ehlo($sock);

            if ($enc === 'tls') {
                if (!preg_match('/^STARTTLS\b/mi', $features)) {
                    throw new \RuntimeException('The mail server does not offer STARTTLS; not sending without encryption.');
                }
                $this->command($sock, 'STARTTLS', [220]);
                $methods = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT
                    | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0);
                if (@stream_socket_enable_crypto($sock, true, $methods) !== true) {
                    throw new \RuntimeException('Could not start an encrypted connection (certificate or TLS problem).');
                }
                $features = $this->ehlo($sock);
            }

            $user = (string) ($this->cfg['username'] ?? '');
            if ($user !== '') {
                $pass = (string) ($this->cfg['password'] ?? '');
                if (preg_match('/^AUTH\b.*\bPLAIN\b/mi', $features)) {
                    $this->command($sock, 'AUTH PLAIN ' . base64_encode("\0" . $user . "\0" . $pass), [235], 'AUTH PLAIN ***');
                } elseif (preg_match('/^AUTH\b.*\bLOGIN\b/mi', $features)) {
                    $this->command($sock, 'AUTH LOGIN', [334]);
                    $this->command($sock, base64_encode($user), [334], '***');
                    $this->command($sock, base64_encode($pass), [235], '***');
                } else {
                    throw new \RuntimeException('The mail server offers no supported login method.');
                }
            }

            $this->command($sock, 'MAIL FROM:<' . $this->from() . '>', [250]);
            $this->command($sock, 'RCPT TO:<' . $to . '>', [250, 251]);
            $this->command($sock, 'DATA', [354]);
            // Lines starting with a dot get a second dot (SMTP "dot-stuffing").
            $body = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $message));
            $this->write($sock, str_replace("\n", "\r\n", $body) . "\r\n.\r\n");
            $this->expect($sock, [250], 'the message');
            $this->command($sock, 'QUIT', [221]);
            return true;
        } catch (\Throwable $e) {
            return $this->fail($e->getMessage());
        } finally {
            fclose($sock);
        }
    }

    private function ehlo($sock): string
    {
        $name = preg_replace('/[^A-Za-z0-9.-]/', '', (string) (gethostname() ?: 'localhost')) ?: 'localhost';
        return $this->command($sock, 'EHLO ' . $name, [250]);
    }

    /** Send one command and check the reply code. $shown replaces the command in error messages (for passwords). */
    private function command($sock, string $line, array $ok, ?string $shown = null): string
    {
        $this->write($sock, $line . "\r\n");
        return $this->expect($sock, $ok, $shown ?? $line);
    }

    private function write($sock, string $data): void
    {
        for ($done = 0, $len = strlen($data); $done < $len; $done += $n) {
            $n = @fwrite($sock, substr($data, $done));
            if ($n === false || $n === 0) {
                throw new \RuntimeException('The connection to the mail server was lost.');
            }
        }
    }

    /** Read a (possibly multi-line) reply and check its code. */
    private function expect($sock, array $ok, string $after = 'connect'): string
    {
        $reply = '';
        while (($line = fgets($sock, 1024)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        if ($reply === '') {
            $meta = stream_get_meta_data($sock);
            throw new \RuntimeException(($meta['timed_out'] ?? false) ? 'The mail server did not answer in time.' : 'The mail server closed the connection.');
        }
        $code = (int) substr($reply, 0, 3);
        if (!in_array($code, $ok, true)) {
            $first = preg_replace('/^\d{3}[ -]/m', '', strtok($reply, "\n"));
            $verb = strtok($after, ' ');
            throw new \RuntimeException("The mail server refused {$verb}: {$code} " . trim((string) $first));
        }
        // The features list without the reply codes (for EHLO).
        return preg_replace('/^\d{3}[ -]/m', '', $reply);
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
