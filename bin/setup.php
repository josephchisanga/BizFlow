<?php
/**
 * Database setup / migration script (CLI).
 *
 * Creates the `bizflow` database if needed and applies database/schema.sql.
 * Idempotent, safe to run repeatedly.
 *
 * Usage:   php bin/setup.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

define('BASE_DIR', dirname(__DIR__));

$config = require BASE_DIR . '/config/config.php';
$db = $config['db'];

echo "BizFlow, database setup\n";
echo "  Host: {$db['host']}:{$db['port']}  Database: {$db['name']}  User: {$db['user']}\n";

try {
    // 1) Connect to the server (no database selected yet).
    $dsn = "mysql:host={$db['host']};port={$db['port']};charset={$db['charset']}";
    $pdo = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    echo "  [ok] Connected to MySQL server.\n";

    // 2) Run the schema file. It contains CREATE DATABASE + USE + CREATE TABLE.
    $schemaPath = BASE_DIR . '/database/schema.sql';
    if (!is_file($schemaPath)) {
        throw new RuntimeException("Schema file not found: {$schemaPath}");
    }
    $sql = file_get_contents($schemaPath);
    // The schema names the database `bizflow`; use the configured one instead
    // (e.g. bizflow_test when BIZFLOW_TEST=1 sets up the test database).
    $sql = str_replace('`bizflow`', '`' . str_replace('`', '', $db['name']) . '`', $sql);

    // Strip full-line SQL comments (-- ...) so they don't confuse splitting.
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);

    // Split into individual statements on semicolons.
    $statements = array_filter(
        array_map('trim', explode(';', $sql)),
        static fn ($s) => $s !== ''
    );

    foreach ($statements as $stmt) {
        $pdo->exec($stmt);
    }
    echo "  [ok] Applied schema (" . count($statements) . " statements).\n";

    // 2b) Idempotent column migrations for databases created before a column
    //     existed. MariaDB supports ADD COLUMN IF NOT EXISTS.
    $pdo->exec("USE `{$db['name']}`");
    $migrations = [
        "ALTER TABLE `transactions` ADD COLUMN IF NOT EXISTS `fee` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `amount`",
        "ALTER TABLE `transactions` ADD COLUMN IF NOT EXISTS `is_agent` TINYINT(1) NOT NULL DEFAULT 0 AFTER `category`",
        "ALTER TABLE `transactions` ADD COLUMN IF NOT EXISTS `source_fee` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `fee`",
        "ALTER TABLE `transactions` ADD COLUMN IF NOT EXISTS `levy` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `fee`",
        "ALTER TABLE `transactions` ADD COLUMN IF NOT EXISTS `charge_kind` VARCHAR(20) DEFAULT NULL AFTER `levy`",
        "ALTER TABLE `transactions` ADD COLUMN IF NOT EXISTS `data_flag` VARCHAR(40) DEFAULT NULL AFTER `note`",
        "ALTER TABLE `transactions` ADD COLUMN IF NOT EXISTS `scope` ENUM('business','personal') NOT NULL DEFAULT 'business' AFTER `is_agent`",
        // Owner money and transfers between own wallets (kept out of profit).
        "ALTER TABLE `transactions` MODIFY `scope` ENUM('business','personal','owner','transfer') NOT NULL DEFAULT 'business'",
        "ALTER TABLE `transactions` ADD COLUMN IF NOT EXISTS `client_ref` VARCHAR(40) DEFAULT NULL AFTER `data_flag`",
        "CREATE UNIQUE INDEX IF NOT EXISTS `uq_tx_client_ref` ON `transactions` (`user_id`, `client_ref`)",
        "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `phone` VARCHAR(30) DEFAULT NULL AFTER `email`",
        "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `post_days` VARCHAR(20) DEFAULT NULL AFTER `business_name`",
        "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `post_hour` TINYINT UNSIGNED DEFAULT NULL AFTER `post_days`",
        "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `post_done_on` DATE DEFAULT NULL AFTER `post_hour`",
        "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `email_verified_at` DATETIME DEFAULT NULL AFTER `post_done_on`",
        "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `phone_verified_at` DATETIME DEFAULT NULL AFTER `email_verified_at`",
        "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `terms_version` VARCHAR(20) DEFAULT NULL AFTER `phone_verified_at`",
        "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `terms_accepted_at` DATETIME DEFAULT NULL AFTER `terms_version`",
    ];
    foreach ($migrations as $m) {
        $pdo->exec($m);
    }
    echo "  [ok] Applied " . count($migrations) . " column migration(s).\n";

    // 3) Verify the users table exists.
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    echo "  [ok] Tables: " . (empty($tables) ? '(none)' : implode(', ', $tables)) . "\n";

    echo "Done. Database is ready.\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "\n[ERROR] Setup failed: " . $e->getMessage() . "\n");
    fwrite(STDERR, "Check that MySQL is running and the credentials in config/config.php are correct.\n");
    exit(1);
}
