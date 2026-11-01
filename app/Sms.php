<?php

declare(strict_types=1);

namespace App;

/**
 * Sends text messages (sign-up codes) through an SMS gateway's web API, with
 * PHP's own HTTPS client, so no extra library is needed.
 *
 * - "bluepeak" uses Bluepeak SMS (sms.bluepeacktechnologies.com, paid in
 *   kwacha by MoMo or Airtel Money); "africastalking" uses Africa's Talking;
 *   "twilio" uses Twilio. Each needs an account and an API key.
 * - Numbers are sent in the international form (+260971234567).
 * - Problems are written to the PHP error log, never the API key.
 *
 * The "log" driver writes the message to storage/sms.log instead; it only runs
 * when the app is in debug mode (this computer), for development and tests.
 */
final class Sms
{
    private string $error = '';

    public function __construct(private array $cfg)
    {
    }

    public static function fromConfig(): self
    {
        return new self($GLOBALS['config']['sms'] ?? []);
    }

    /** The reason the last send failed (no secrets in it). */
    public function lastError(): string
    {
        return $this->error;
    }

    /** True when text messages can really be sent with the current settings. */
    public function isConfigured(): bool
    {
        return match ($this->cfg['driver'] ?? '') {
            'log'            => !empty($GLOBALS['config']['app']['debug']),
            'bluepeak'       => str_starts_with((string) ($this->cfg['api_key'] ?? ''), 'bp_'),
            'africastalking' => ($this->cfg['username'] ?? '') !== '' && ($this->cfg['api_key'] ?? '') !== '',
            'twilio'         => ($this->cfg['account_sid'] ?? '') !== '' && ($this->cfg['auth_token'] ?? '') !== '' && ($this->cfg['from'] ?? '') !== '',
            default          => false,
        };
    }

    /**
     * A phone number in the international form "+260971234567", or null when it
     * is not a mobile number. Zambian numbers may be typed as 0971234567,
     * 971234567 or 260971234567; other countries need the leading "+".
     */
    public static function normalise(string $phone): ?string
    {
        $digits = preg_replace('/[\s().-]/', '', trim($phone));
        if (preg_match('/^(?:\+?260|0)?((?:7[5-7]|9[5-7])\d{7})$/', $digits, $m)) {
            return '+260' . $m[1];
        }
        return preg_match('/^\+[1-9]\d{7,14}$/', $digits) ? $digits : null;
    }

    /** "+260 97•••••67", so the page shows where the code went without the full number. */
    public static function mask(string $phone): string
    {
        $cc = str_starts_with($phone, '+260') ? '+260 ' : mb_substr($phone, 0, 3) . ' ';
        $rest = substr($phone, strlen(rtrim($cc)));
        return $cc . substr($rest, 0, 2) . str_repeat('•', max(0, strlen($rest) - 4)) . substr($rest, -2);
    }

    /** Send one text message. Returns true when the gateway accepted it. */
    public function send(string $to, string $text): bool
    {
        $this->error = '';
        if (self::normalise($to) !== $to) {
            return $this->fail('Invalid phone number.');
        }
        if (!$this->isConfigured()) {
            return $this->fail('SMS is not set up (see config/secrets.example.php).');
        }

        try {
            return $this->deliver($to, $text);
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
    }

    private function deliver(string $to, string $text): bool
    {
        switch ($this->cfg['driver']) {
            case 'log':
                $file = (string) ($this->cfg['log_file'] ?? '');
                if ($file === '' || (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0700, true))) {
                    return $this->fail('SMS log folder is not writable.');
                }
                $ok = @file_put_contents($file, '=== ' . date('c') . " ===\nTo: {$to}\n{$text}\n\n", FILE_APPEND | LOCK_EX);
                return $ok !== false ? true : $this->fail('Could not write the SMS log.');

            case 'africastalking':
                $user = (string) $this->cfg['username'];
                $host = $user === 'sandbox' ? 'api.sandbox.africastalking.com' : 'api.africastalking.com';
                $fields = ['username' => $user, 'to' => $to, 'message' => $text];
                if (($this->cfg['from'] ?? '') !== '') {
                    $fields['from'] = (string) $this->cfg['from'];
                }
                [$status, $body] = $this->post("https://{$host}/version1/messaging", $fields, [
                    'apiKey: ' . $this->cfg['api_key'],
                    'Accept: application/json',
                ]);
                // A 201 can still hold a refused recipient, so check its status too.
                $json = json_decode($body, true);
                $recipient = $json['SMSMessageData']['Recipients'][0]['status'] ?? '';
                return $status === 201 && $recipient === 'Success'
                    ? true
                    : $this->fail("Africa's Talking refused the message: {$status} " . ($recipient ?: trim(substr($body, 0, 160))));

            case 'bluepeak':
                // 202 means queued: the balance is charged and a gateway phone sends it
                // over its SIM within seconds. A failed send is refunded by Bluepeak.
                $base = rtrim((string) ($this->cfg['base_url'] ?? '') ?: 'https://sms.bluepeacktechnologies.com', '/');
                [$status, $body] = $this->post($base . '/api/v1/sms', ['to' => $to, 'message' => $text], [
                    'X-API-Key: ' . $this->cfg['api_key'],
                    'Accept: application/json',
                ], true);
                $json = json_decode($body, true) ?: [];
                if ($status === 202 && ($json['success'] ?? false) === true) {
                    return true;
                }
                $why = match ($status) {
                    401     => 'the API key is missing, wrong or revoked',
                    402     => 'not enough balance (top up at ' . ($json['topup_url'] ?? 'the Bluepeak dashboard') . ')',
                    403     => 'the account is suspended',
                    503     => 'Bluepeak cannot send right now (' . ($json['error'] ?? 'service unavailable') . '); try again later or contact Bluepeak',
                    default => trim(($json['error'] ?? substr($body, 0, 160)) . (isset($json['details']) ? ' ' . json_encode($json['details']) : '')),
                };
                return $this->fail("Bluepeak refused the message: {$status} {$why}");

            case 'twilio':
                $sid = (string) $this->cfg['account_sid'];
                [$status, $body] = $this->post(
                    'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json',
                    ['To' => $to, 'From' => (string) $this->cfg['from'], 'Body' => $text],
                    ['Authorization: Basic ' . base64_encode($sid . ':' . $this->cfg['auth_token'])]
                );
                return $status >= 200 && $status < 300
                    ? true
                    : $this->fail("Twilio refused the message: {$status} " . (json_decode($body, true)['message'] ?? ''));
        }
        return $this->fail('Unknown SMS driver.');
    }

    /** POST a form (or JSON) over HTTPS. Returns [status code, body]. */
    private function post(string $url, array $fields, array $headers, bool $json = false): array
    {
        // A Wi-Fi or DNS hiccup often clears within a second, so look the
        // gateway up once more. Only the lookup is retried: retrying the send
        // itself could text (and charge for) the same message twice.
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (!filter_var($host, FILTER_VALIDATE_IP) && gethostbyname($host) === $host) {
            error_log("BizFlow SMS: could not look up {$host}; trying again.");
            usleep(1500000);
            if (gethostbyname($host) === $host) {
                throw new \RuntimeException("Could not reach the SMS gateway ({$host}): its address could not be looked up. Check the internet connection.");
            }
        }

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => implode("\r\n", array_merge($headers, ['Content-Type: ' . ($json ? 'application/json' : 'application/x-www-form-urlencoded')])),
                'content'       => $json ? json_encode($fields) : http_build_query($fields),
                'timeout'       => max(5, (int) ($this->cfg['timeout'] ?? 15)),
                'ignore_errors' => true,   // read the body of 4xx/5xx replies too
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $status = (int) $m[1];
            }
        }
        if ($body === false && $status === 0) {
            throw new \RuntimeException('Could not reach the SMS gateway (' . parse_url($url, PHP_URL_HOST) . ').');
        }
        return [$status, (string) $body];
    }

    private function fail(string $why): bool
    {
        $this->error = $why;
        error_log('BizFlow SMS: ' . $why);
        return false;
    }
}
