<?php

declare(strict_types=1);

namespace App;

use App\Models\User;

/**
 * Session-based authentication.
 * Stores only the user id in the session; the user record is loaded on demand
 * and cached per-request.
 */
final class Auth
{
    private static ?array $cachedUser = null;

    /** Log a user in: regenerate the session id and store the user id. */
    public static function login(array $user): void
    {
        // Prevent session fixation.
        session_regenerate_id(true);
        unset($_SESSION['admin_id'], $_SESSION['admin_mfa_pending']);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['last_seen'] = time();
        self::$cachedUser = $user;
    }

    /** Log the current user out and destroy the session data. */
    public static function logout(): void
    {
        self::$cachedUser = null;
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    /** Is someone logged in? */
    public static function check(): bool
    {
        return isset($_SESSION['user_id']);
    }

    /** The logged-in user's id, or null. */
    public static function id(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    /** Drop the cached user so the next user() call reloads from the database. */
    public static function refresh(): void
    {
        self::$cachedUser = null;
    }

    /** The full logged-in user record, or null. Loaded once per request. */
    public static function user(): ?array
    {
        if (!self::check()) {
            return null;
        }
        if (self::$cachedUser === null) {
            self::$cachedUser = User::findById((int) $_SESSION['user_id']);
            // If the account vanished (e.g. deleted), clear the stale session.
            if (self::$cachedUser === null || (self::$cachedUser['account_status'] ?? 'active') !== 'active') {
                self::logout();
            }
        }
        return self::$cachedUser;
    }
}
