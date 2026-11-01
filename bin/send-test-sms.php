<?php
/**
 * Check that BizFlow can send text messages with the current settings (CLI).
 *
 *     php bin/send-test-sms.php 0971234567
 *
 * Uses the same SMS settings as sign-up codes (config/config.php,
 * config/secrets.php or SMS_* environment variables). Prints "Sent" or the
 * reason it failed (never the API key). A real send costs one message.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
require dirname(__DIR__) . '/app/bootstrap.php';

$to = App\Sms::normalise((string) ($argv[1] ?? ''));
if ($to === null) {
    fwrite(STDERR, "Usage: php bin/send-test-sms.php 0971234567\n");
    exit(1);
}

$cfg = $GLOBALS['config']['sms'];
echo "Driver: {$cfg['driver']}  To: {$to}\n";

$sms = App\Sms::fromConfig();
if ($sms->send($to, 'This is a test from BizFlow. If you can read it, sign-up codes by SMS will work.')) {
    echo $cfg['driver'] === 'log'
        ? "Written to {$cfg['log_file']} (log driver; nothing was sent).\n"
        : "Accepted by {$cfg['driver']}. It should arrive within a minute.\n";
    exit(0);
}
fwrite(STDERR, 'Not sent: ' . $sms->lastError() . "\n");
exit(1);
