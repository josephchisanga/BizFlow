<?php

declare(strict_types=1);

namespace App;

final class AdminAuth
{
    private static ?array $cachedAdmin = null;

    public static function login(array $admin): void
    {
        session_regenerate_id(true);
        unset($_SESSION['user_id'], $_SESSION['admin_mfa_pending']);
        $_SESSION['admin_id'] = (int) $admin['id'];
        $_SESSION['last_seen'] = time();
        self::$cachedAdmin = [
            'id' => (int) $admin['id'],
            'name' => (string) $admin['name'],
            'email' => (string) $admin['email'],
            'role' => (string) ($admin['role'] ?? 'coadmin'),
        ];
    }

    public static function check(): bool
    {
        return isset($_SESSION['admin_id']);
    }

    public static function id(): ?int
    {
        return self::check() ? (int) $_SESSION['admin_id'] : null;
    }

    public static function user(): ?array
    {
        if (!self::check()) {
            return null;
        }
        if (self::$cachedAdmin === null) {
            self::$cachedAdmin = AdminDatabase::first(
                'SELECT id, name, email, role, active FROM admin_identities WHERE id = ? LIMIT 1',
                [(int) $_SESSION['admin_id']]
            );
            if (self::$cachedAdmin === null || (int) self::$cachedAdmin['active'] !== 1) {
                self::logout();
                return null;
            }
            unset(self::$cachedAdmin['active']);
            self::$cachedAdmin['id'] = (int) self::$cachedAdmin['id'];
        }
        return self::$cachedAdmin;
    }

    public static function logout(): void
    {
        self::$cachedAdmin = null;
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
}
