<?php
/**
 * Check that BizFlow can send email with the current settings (CLI).
 *
 *     php bin/send-test-email.php you@example.com
 *
 * Uses the same mail settings as password-reset codes (config/config.php,
 * config/secrets.php or MAIL_* environment variables). Prints "Sent" or the
 * reason it failed (never the mail password).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

$to = trim((string) ($argv[1] ?? ''));
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php bin/send-test-email.php you@example.com\n");
    exit(1);
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
require dirname(__DIR__) . '/app/bootstrap.php';

$cfg = $GLOBALS['config']['mail'];
echo "Driver: {$cfg['driver']}";
if ($cfg['driver'] === 'smtp') {
    echo "  Server: {$cfg['host']}:{$cfg['port']} ({$cfg['encryption']})  Login: " . ($cfg['username'] ?: '(none)');
}
echo "\n";

$mailer = App\Mailer::fromConfig();
$ok = $mailer->send(
    $to,
    'BizFlow test email',
    "This is a test from BizFlow. If you can read it, password-reset emails will work.\n"
);
if ($ok) {
    echo $cfg['driver'] === 'log' ? "Written to {$cfg['log_file']} (log driver; nothing was sent).\n" : "Sent to {$to}. Check the inbox (and the spam folder).\n";
    exit(0);
}
fwrite(STDERR, 'Not sent: ' . $mailer->lastError() . "\n");
exit(1);
