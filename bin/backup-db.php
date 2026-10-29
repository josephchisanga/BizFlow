<?php
/**
 * Database backup (CLI): saves the whole BizFlow database to
 * storage/backups/bizflow-YYYY-MM-DD-HHMMSS.sql with mysqldump.
 *
 * The backup holds real traders' transactions, so it stays out of git
 * (.gitignore) and storage/ is blocked from the web (.htaccess). The database
 * password is passed to mysqldump in its environment (MYSQL_PWD), never on the
 * command line. The newest 10 backups are kept.
 *
 * Usage:    php bin/backup-db.php
 * Restore:  mysql -u root bizflow < storage/backups/bizflow-....sql
 *           (XAMPP: C:\xampp\mysql\bin\mysql.exe)
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

define('BASE_DIR', dirname(__DIR__));

$config = require BASE_DIR . '/config/config.php';
date_default_timezone_set($config['app']['timezone'] ?? 'UTC');   // file names in BizFlow's time (Lusaka)
$db = $config['db'];
$keep = 10;

// mysqldump: MYSQLDUMP_PATH, then XAMPP's copy, then whatever is on the PATH.
$dump = getenv('MYSQLDUMP_PATH') ?: '';
if ($dump === '') {
    $dump = is_file('C:/xampp/mysql/bin/mysqldump.exe') ? 'C:/xampp/mysql/bin/mysqldump.exe' : 'mysqldump';
}

$dir = BASE_DIR . '/storage/backups';
if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
    fwrite(STDERR, "[ERROR] Could not create {$dir}\n");
    exit(1);
}
$file = $dir . '/bizflow-' . date('Y-m-d-His') . '.sql';

$cmd = [
    $dump,
    '--host=' . $db['host'],
    '--port=' . $db['port'],
    '--user=' . $db['user'],
    '--single-transaction',   // a consistent copy without locking the tables
    '--routines',
    '--default-character-set=utf8mb4',
    '--result-file=' . $file,
    $db['name'],
];
$env = getenv();
if ((string) $db['pass'] !== '') {
    $env['MYSQL_PWD'] = (string) $db['pass'];
}

$proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, BASE_DIR, $env);
if (!is_resource($proc)) {
    fwrite(STDERR, "[ERROR] Could not run mysqldump ({$dump}).\n");
    exit(1);
}
stream_get_contents($pipes[1]);
$err = trim((string) stream_get_contents($pipes[2]));
fclose($pipes[1]);
fclose($pipes[2]);
$code = proc_close($proc);

if ($code !== 0 || !is_file($file) || filesize($file) === 0) {
    @unlink($file);
    fwrite(STDERR, "[ERROR] Backup failed" . ($err !== '' ? ": {$err}" : '') . "\n");
    exit(1);
}
// A finished mysqldump ends with "-- Dump completed".
$tail = (string) file_get_contents($file, false, null, max(0, filesize($file) - 200));
if (!str_contains($tail, 'Dump completed')) {
    fwrite(STDERR, "[ERROR] The backup file looks incomplete: {$file}\n");
    exit(1);
}

// Keep the newest $keep backups.
$all = glob($dir . '/bizflow-*.sql') ?: [];
rsort($all);
foreach (array_slice($all, $keep) as $old) {
    @unlink($old);
}

printf("Backup saved: storage/backups/%s (%s KB)\n", basename($file), number_format(filesize($file) / 1024, 1));
exit(0);
