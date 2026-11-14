<?php
/**
 * Database access layer (PDO / MySQL).
 * Provides a single shared connection and small query helpers used across the app.
 */

declare(strict_types=1);

namespace App;

use PDO;
use PDOException;

final class Database
{
    private static ?PDO $pdo = null;

    /** Get the shared PDO connection, creating it on first use. */
    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $cfg = self::config();
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $cfg['host'],
            $cfg['port'],
            $cfg['name'],
            $cfg['charset']
        );

        try {
            self::$pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            throw new \RuntimeException(
                'Database connection failed: ' . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }

        return self::$pdo;
    }

    /**
     * Connect to the MySQL server WITHOUT selecting a database.
     * Used by the setup script to create the database if it does not exist.
     */
    public static function serverPdo(): PDO
    {
        $cfg = self::config();
        $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', $cfg['host'], $cfg['port'], $cfg['charset']);

        return new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }

    /** Run a query with bound params and return all rows. */
    public static function all(string $sql, array $params = []): array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Run a query and return the first row (or null). */
    public static function first(string $sql, array $params = []): ?array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Run an INSERT/UPDATE/DELETE and return the affected row count. */
    public static function run(string $sql, array $params = []): int
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /** Run an INSERT and return the new auto-increment id. */
    public static function insert(string $sql, array $params = []): int
    {
        self::run($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }

    /** Lightweight connectivity probe used by the health check. Never throws. */
    public static function healthy(): array
    {
        try {
            $ok = self::pdo()->query('SELECT 1')->fetchColumn();
            return ['ok' => (int) $ok === 1];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /** A connection restricted to admin-safe views and stored procedures. */
    public static function adminPdo(): PDO
    {
        static $pdo = null;
        if ($pdo instanceof PDO) {
            return $pdo;
        }

        $cfg = $GLOBALS['config']['admin_db'] ?? [];
        $testAdminConnection = getenv('BIZFLOW_TEST') === '1'
            && in_array(PHP_SAPI, ['cli', 'cli-server'], true);
        if (($cfg['user'] ?? '') === '' || (($cfg['pass'] ?? '') === '' && !$testAdminConnection)) {
            throw new \RuntimeException('Admin database credentials are not configured.');
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $cfg['host'],
            $cfg['port'],
            $cfg['name'],
            $cfg['charset']
        );
        try {
            $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            throw new \RuntimeException(
                'Admin database connection failed: ' . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
        return $pdo;
    }

    /** @return array{host:string,port:string,name:string,user:string,pass:string,charset:string} */
    private static function config(): array
    {
        static $db = null;
        if ($db === null) {
            $config = require dirname(__DIR__) . '/config/config.php';
            $db = $config['db'];
        }
        return $db;
    }
}
