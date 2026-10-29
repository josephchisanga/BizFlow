<?php

declare(strict_types=1);

namespace App\Models;

use App\Database;

/**
 * Password-reset codes (table password_resets). Only a hash of each 4-digit
 * code is stored. Times are worked out by the database (NOW()), so the PHP
 * and MySQL clocks can never disagree about when a code expires.
 */
final class PasswordReset
{
    /** Save a new code for the user, valid for $minutes. Returns its id. */
    public static function create(int $userId, string $codeHash, int $minutes): int
    {
        return Database::insert(
            'INSERT INTO password_resets (user_id, code_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ' . (int) $minutes . ' MINUTE)',
            [$userId, $codeHash]
        );
    }

    /** The newest code that is unused and not expired, or null. */
    public static function active(int $userId): ?array
    {
        return Database::first(
            'SELECT * FROM password_resets
              WHERE user_id = ? AND used_at IS NULL AND expires_at > NOW()
              ORDER BY id DESC LIMIT 1',
            [$userId]
        );
    }

    /** Count one wrong try on a code. */
    public static function addAttempt(int $id): void
    {
        Database::run('UPDATE password_resets SET attempts = attempts + 1 WHERE id = ?', [$id]);
    }

    /** Use up one code (after it was entered correctly, or after too many wrong tries). */
    public static function markUsed(int $id): void
    {
        Database::run('UPDATE password_resets SET used_at = NOW() WHERE id = ? AND used_at IS NULL', [$id]);
    }

    /** Stop every unused code of the user (a new code was asked for, or the password changed). */
    public static function invalidateAll(int $userId): void
    {
        Database::run('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$userId]);
    }

    /** How many codes the user asked for in the last $minutes. */
    public static function countRecent(int $userId, int $minutes): int
    {
        $row = Database::first(
            'SELECT COUNT(*) AS c FROM password_resets WHERE user_id = ? AND created_at > NOW() - INTERVAL ' . (int) $minutes . ' MINUTE',
            [$userId]
        );
        return (int) ($row['c'] ?? 0);
    }

    /** Seconds since the user's last code was asked for (null if none today). */
    public static function secondsSinceLast(int $userId): ?int
    {
        $row = Database::first(
            'SELECT TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) AS s FROM password_resets
              WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 DAY',
            [$userId]
        );
        return isset($row['s']) ? (int) $row['s'] : null;
    }

    /** Wrong code tries for the user in the last $hours (all codes together). */
    public static function wrongTriesSince(int $userId, int $hours): int
    {
        $row = Database::first(
            'SELECT COALESCE(SUM(attempts), 0) AS a FROM password_resets WHERE user_id = ? AND created_at > NOW() - INTERVAL ' . (int) $hours . ' HOUR',
            [$userId]
        );
        return (int) ($row['a'] ?? 0);
    }

    /** Remove codes that expired more than a day ago. */
    public static function purgeOld(): void
    {
        Database::run('DELETE FROM password_resets WHERE expires_at < NOW() - INTERVAL 1 DAY');
    }
}
