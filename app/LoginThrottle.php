<?php

declare(strict_types=1);

namespace App;

/**
 * Stops password guessing: after MAX_FAILS wrong passwords for one email
 * within WINDOW_MINUTES, signing in to that email is paused until the oldest
 * of those attempts is WINDOW_MINUTES old. Only the email and the time are
 * kept (no IP address), and rows older than a day are removed.
 *
 * Counting is by email whether or not an account exists, so the pause itself
 * never reveals which emails are registered.
 */
final class LoginThrottle
{
    public const MAX_FAILS = 5;
    public const WINDOW_MINUTES = 15;

    /** Minutes left before this email may try again, or 0 when allowed. */
    public static function minutesLeft(string $email): int
    {
        $row = Database::first(
            'SELECT COUNT(*) AS c,
                    TIMESTAMPDIFF(SECOND, NOW(), MIN(attempted_at) + INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE) AS secs
             FROM login_attempts
             WHERE email = ? AND attempted_at > NOW() - INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE',
            [self::key($email)]
        );
        if ((int) ($row['c'] ?? 0) < self::MAX_FAILS) {
            return 0;
        }
        return max(1, (int) ceil(((int) $row['secs']) / 60));
    }

    /** Record one wrong password for this email. */
    public static function fail(string $email): void
    {
        Database::run('INSERT INTO login_attempts (email) VALUES (?)', [self::key($email)]);
        Database::run('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
    }

    /** Forget the failed attempts after a successful sign-in. */
    public static function clear(string $email): void
    {
        Database::run('DELETE FROM login_attempts WHERE email = ?', [self::key($email)]);
    }

    private static function key(string $email): string
    {
        return substr(strtolower(trim($email)), 0, 190);
    }
}
