<?php

declare(strict_types=1);

namespace App;

use PDO;

final class AdminDatabase
{
    public static function pdo(): PDO
    {
        return Database::adminPdo();
    }

    public static function all(string $sql, array $params = []): array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function first(string $sql, array $params = []): ?array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function call(string $procedure, array $params = []): void
    {
        $stmt = self::prepareCall($procedure, $params);
        $stmt->execute($params);
        $stmt->closeCursor();
    }

    /** Calls a procedure and returns the first row it selects, if any. */
    public static function callFirst(string $procedure, array $params = []): ?array
    {
        $stmt = self::prepareCall($procedure, $params);
        $stmt->execute($params);
        $row = $stmt->fetch();
        $stmt->closeCursor();
        return $row === false ? null : $row;
    }

    private static function prepareCall(string $procedure, array $params): \PDOStatement
    {
        if (!preg_match('/^admin_[a-z_]+$/', $procedure)) {
            throw new \InvalidArgumentException('Invalid admin procedure name.');
        }
        $placeholders = implode(',', array_fill(0, count($params), '?'));
        return self::pdo()->prepare('CALL ' . $procedure . '(' . $placeholders . ')');
    }
}
