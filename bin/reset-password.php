<?php
/**
 * Reset a trader's password (CLI, for the BizFlow administrator).
 *
 * When a trader forgets their password and asks for help (from the email they
 * signed up with), run:
 *
 *     php bin/reset-password.php trader@example.com
 *
 * It sets a new temporary password, prints it once, and lifts any sign-in
 * pause for that email. Give the password to the trader in person or by
 * phone, and ask them to change it at once on the Profile page
 * (Change password). Their transactions are not touched.
 *
 * Only works from the command line; bin/ is blocked from the web.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

define('BASE_DIR', dirname(__DIR__));

$email = strtolower(trim((string) ($argv[1] ?? '')));
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php bin/reset-password.php trader@example.com\n");
    exit(1);
}

$config = require BASE_DIR . '/config/config.php';
$db = $config['db'];

try {
    $pdo = new PDO(
        "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset={$db['charset']}",
        $db['user'],
        $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    $find = $pdo->prepare('SELECT id, name FROM users WHERE email = ? LIMIT 1');
    $find->execute([$email]);
    $user = $find->fetch();
    if (!$user) {
        fwrite(STDERR, "No BizFlow account uses {$email}.\n");
        exit(1);
    }

    // 12 random characters, without ones that are easy to misread (0/O, 1/l/I).
    $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
    $temp = '';
    for ($i = 0; $i < 12; $i++) {
        $temp .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        if ($i === 3 || $i === 7) {
            $temp .= '-';
        }
    }

    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($temp, PASSWORD_DEFAULT), (int) $user['id']]);
    $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);

    echo "Password reset for {$user['name']} ({$email}).\n";
    echo "Temporary password: {$temp}\n";
    echo "Give it to the trader in person or by phone, and ask them to change it\n";
    echo "on the Profile page (Change password) straight after signing in.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Could not reset the password: ' . $e->getMessage() . "\n");
    exit(1);
}
