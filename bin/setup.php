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
        "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `account_status` ENUM('active','suspended','deactivated') NOT NULL DEFAULT 'active' AFTER `terms_accepted_at`",
        "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `last_login_at` DATETIME DEFAULT NULL AFTER `account_status`",
        "ALTER TABLE `admin_audit_log` ADD COLUMN IF NOT EXISTS `actor_email_snapshot` VARCHAR(190) DEFAULT NULL AFTER `admin_id`",
        "ALTER TABLE `admin_users` ADD COLUMN IF NOT EXISTS `role` ENUM('owner','coadmin') NOT NULL DEFAULT 'coadmin' AFTER `mfa_secret`",
    ];
    foreach ($migrations as $m) {
        $pdo->exec($m);
    }
    echo "  [ok] Applied " . count($migrations) . " column migration(s).\n";

    // 2c) There must be one owner administrator. When none exists yet (for
    //     example a database made before roles were added), the earliest
    //     active administrator becomes the owner.
    $owners = (int) $pdo->query("SELECT COUNT(*) FROM `admin_users` WHERE `role` = 'owner' AND `active` = 1")->fetchColumn();
    if ($owners === 0) {
        $first = $pdo->query('SELECT MIN(`id`) FROM `admin_users` WHERE `active` = 1')->fetchColumn();
        if ($first) {
            $pdo->prepare("UPDATE `admin_users` SET `role` = 'owner' WHERE `id` = ?")->execute([(int) $first]);
            echo "  [ok] Administrator #{$first} is now the owner administrator.\n";
        }
    }

    // 3) Install admin-safe views and stored procedures. This file uses
    // DELIMITER directives, which PDO does not understand directly.
    $pdo->exec("USE `{$db['name']}`");
    $adminSql = file_get_contents(BASE_DIR . '/database/admin-objects.sql');
    if ($adminSql === false) {
        throw new RuntimeException('Admin database objects file could not be read.');
    }
    $delimiter = ';';
    $buffer = '';
    foreach (preg_split('/\R/', $adminSql) as $line) {
        if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $match)) {
            $delimiter = $match[1];
            continue;
        }
        if (preg_match('/^\s*--/', $line)) {
            continue;
        }
        $buffer .= $line . "\n";
        while (($end = strpos($buffer, $delimiter)) !== false) {
            $statement = trim(substr($buffer, 0, $end));
            $buffer = substr($buffer, $end + strlen($delimiter));
            if ($statement !== '') {
                // Procedures are always replaced so changes reach existing
                // databases. Dropping a procedure removes its EXECUTE grants,
                // so step 3b grants them again.
                if (preg_match('/^CREATE\s+PROCEDURE\s+([a-zA-Z0-9_]+)/i', $statement, $object)) {
                    $pdo->exec('DROP PROCEDURE IF EXISTS `' . $object[1] . '`');
                }
                if (preg_match('/^CREATE\s+TRIGGER\s+([a-zA-Z0-9_]+)/i', $statement, $object)) {
                    $exists = $pdo->prepare(
                        'SELECT 1 FROM information_schema.TRIGGERS
                         WHERE TRIGGER_SCHEMA = ? AND TRIGGER_NAME = ?'
                    );
                    $exists->execute([$db['name'], $object[1]]);
                    if ($exists->fetchColumn()) {
                        continue;
                    }
                }
                $pdo->exec($statement);
            }
        }
    }
    if (trim($buffer) !== '') {
        throw new RuntimeException('Admin database objects file has an unterminated statement.');
    }
    echo "  [ok] Installed admin-safe database views and procedures.\n";

    // 3b) Give the restricted admin database login (DB_ADMIN_USER) exactly the
    //     views and procedures in database/admin-grants.php, nothing else.
    //     Skipped for the test database: tests make their own admin login.
    $adminUser = (string) ($config['admin_db']['user'] ?? '');
    $adminHost = (string) ($config['admin_db']['host'] ?? '127.0.0.1');
    $grantList = require BASE_DIR . '/database/admin-grants.php';
    if ($adminUser === '' || getenv('BIZFLOW_TEST') === '1') {
        echo "  [--] No admin database login to update (DB_ADMIN_USER not set or test run).\n";
    } else {
        $known = $pdo->prepare('SELECT COUNT(*) FROM mysql.user WHERE User = ? AND Host = ?');
        $known->execute([$adminUser, $adminHost]);
        if ((int) $known->fetchColumn() === 0) {
            echo "  [!!] Admin database login {$adminUser}@{$adminHost} does not exist yet; see database/admin-privileges.example.sql.\n";
        } else {
            $who = $pdo->quote($adminUser) . '@' . $pdo->quote($adminHost);
            foreach ($grantList['views'] as $view) {
                $pdo->exec("GRANT SELECT ON `{$db['name']}`.`{$view}` TO {$who}");
            }
            foreach ($grantList['procedures'] as $procedure) {
                $pdo->exec("GRANT EXECUTE ON PROCEDURE `{$db['name']}`.`{$procedure}` TO {$who}");
            }
            echo '  [ok] Admin database login can use ' . count($grantList['views']) . ' views and '
                . count($grantList['procedures']) . " procedures.\n";
        }
    }

    // 4) Verify the users table exists.
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    echo "  [ok] Tables: " . (empty($tables) ? '(none)' : implode(', ', $tables)) . "\n";

    echo "Done. Database is ready.\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "\n[ERROR] Setup failed: " . $e->getMessage() . "\n");
    fwrite(STDERR, "Check that MySQL is running and the credentials in config/config.php are correct.\n");
    exit(1);
}
