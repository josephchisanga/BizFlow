<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This command must be run from the command line.\n");
}

require __DIR__ . '/../app/bootstrap.php';

use App\AdminTotp;
use App\Database;

$email = strtolower(trim((string) getenv('ADMIN_EMAIL')));
$password = (string) getenv('ADMIN_PASSWORD');
$name = trim((string) (getenv('ADMIN_NAME') ?: 'BizFlow Administrator'));
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190) {
    fwrite(STDERR, "Set ADMIN_EMAIL to a valid administrator email address.\n");
    exit(2);
}
if (strlen($password) < 14 || strlen($password) > 200) {
    fwrite(STDERR, "Set ADMIN_PASSWORD to a unique password between 14 and 200 characters.\n");
    exit(2);
}
if ($name === '' || strlen($name) > 120) {
    fwrite(STDERR, "ADMIN_NAME must be between 1 and 120 characters.\n");
    exit(2);
}

if (Database::first('SELECT id FROM admin_users WHERE email = ? LIMIT 1', [$email]) !== null) {
    fwrite(STDERR, "An administrator with this email already exists.\n");
    exit(1);
}
// The first administrator becomes the owner (who can add co-admins). Later
// administrators made here are co-admins; owners add them from Settings.
$hasOwner = Database::first("SELECT id FROM admin_users WHERE role = 'owner' AND active = 1 LIMIT 1") !== null;
$role = $hasOwner ? 'coadmin' : 'owner';
$secret = AdminTotp::generateSecret();
Database::insert(
    'INSERT INTO admin_users (name, email, password_hash, mfa_secret, role) VALUES (?, ?, ?, ?, ?)',
    [$name, $email, password_hash($password, PASSWORD_DEFAULT), $secret, $role]
);
echo "Administrator created: {$email} ({$role})\n";
echo "Add this account to an authenticator app using this URI:\n";
echo AdminTotp::provisioningUri($email, $secret) . "\n";
echo "Keep the authenticator private. The secret will not be shown again.\n";
