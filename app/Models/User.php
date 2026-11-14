<?php

declare(strict_types=1);

namespace App\Models;

use App\Database;
use App\Sms;

/**
 * User model, data access for the `users` table.
 */
final class User
{
    /** The Terms and Conditions version a new account agrees to (the "Last updated" date on /terms). */
    public const TERMS_VERSION = '2026-11-03';

    /** Find a user by email (case-insensitive), or null. */
    public static function findByEmail(string $email): ?array
    {
        return Database::first(
            'SELECT * FROM users WHERE email = ? LIMIT 1',
            [strtolower(trim($email))]
        );
    }

    /** Find a user by id, or null. */
    public static function findById(int $id): ?array
    {
        return Database::first('SELECT * FROM users WHERE id = ? LIMIT 1', [$id]);
    }

    /** True when an account already uses this email. */
    public static function emailExists(string $email): bool
    {
        return self::findByEmail($email) !== null;
    }

    /**
     * Accounts whose mobile number is $phone (international form, +260...).
     * Numbers saved before they were stored in that form ("097 123 4567") are
     * compared in that form too, so they still match.
     * @return array<int, array<string, mixed>>
     */
    public static function allByPhone(string $phone): array
    {
        $rows = Database::all("SELECT * FROM users WHERE phone IS NOT NULL AND phone <> ''");
        return array_values(array_filter($rows, static fn (array $u): bool => Sms::normalise((string) $u['phone']) === $phone));
    }

    /** The one account with this mobile number, or null (none, or more than one). */
    public static function findByPhone(string $phone): ?array
    {
        $found = self::allByPhone($phone);
        return count($found) === 1 ? $found[0] : null;
    }

    /** True when another account (not $exceptId) already uses this mobile number. */
    public static function phoneTaken(string $phone, ?int $exceptId = null): bool
    {
        foreach (self::allByPhone($phone) as $u) {
            if ((int) $u['id'] !== $exceptId) {
                return true;
            }
        }
        return false;
    }

    /**
     * Create a new user with a securely hashed password.
     * @return int the new user's id
     */
    public static function create(string $name, string $email, string $plainPassword, ?string $businessName = null, ?string $phone = null): int
    {
        $hash = password_hash($plainPassword, PASSWORD_DEFAULT);

        return Database::insert(
            'INSERT INTO users (name, email, phone, password_hash, business_name)
             VALUES (?, ?, ?, ?, ?)',
            [
                trim($name),
                strtolower(trim($email)),
                self::clean($phone),
                $hash,
                self::clean($businessName),
            ]
        );
    }

    /**
     * Create an account from a finished sign-up: the password is already a hash,
     * and $verified ("email" or "phone") is the contact the sign-up code went to.
     * @return int the new user's id
     */
    public static function createVerified(string $name, string $email, string $phone, string $passwordHash, string $verified, int $termsAt): int
    {
        $id = Database::insert(
            'INSERT INTO users (name, email, phone, password_hash, email_verified_at, phone_verified_at, terms_version, terms_accepted_at)
             VALUES (?, ?, ?, ?, ' . ($verified === 'email' ? 'NOW()' : 'NULL') . ', ' . ($verified === 'phone' ? 'NOW()' : 'NULL') . ', ?, FROM_UNIXTIME(?))',
            [trim($name), strtolower(trim($email)), $phone, $passwordHash, self::TERMS_VERSION, $termsAt]
        );
        self::recordActivity($id, 'registration');
        return $id;
    }

    /** Update the editable profile fields (name, phone, business name). */
    public static function updateProfile(int $id, string $name, ?string $phone, ?string $businessName): int
    {
        return Database::run(
            'UPDATE users SET name = ?, phone = ?, business_name = ? WHERE id = ?',
            [trim($name), self::clean($phone), self::clean($businessName), $id]
        );
    }

    /** Set a new password (stored only as a hash). */
    public static function updatePassword(int $id, string $plainPassword): int
    {
        return Database::run(
            'UPDATE users SET password_hash = ? WHERE id = ?',
            [password_hash($plainPassword, PASSWORD_DEFAULT), $id]
        );
    }

    /** Record account-only activity for the administrator's anonymised platform view. */
    /** Record that an existing account agreed to the current Terms and Conditions. */
    public static function acceptTerms(int $id): void
    {
        Database::run('UPDATE users SET terms_version = ?, terms_accepted_at = NOW() WHERE id = ?', [self::TERMS_VERSION, $id]);
        self::recordActivity($id, 'terms_accepted');
    }

    public static function recordActivity(int $id, string $event): void
    {
        if (!in_array($event, ['registration', 'login', 'password_reset', 'terms_accepted'], true)) {
            throw new \InvalidArgumentException('Unsupported account activity event.');
        }
        Database::run('INSERT INTO user_activity (user_id, event_type) VALUES (?, ?)', [$id, $event]);
        if ($event === 'login') {
            Database::run('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$id]);
        }
    }

    /** Permanently delete an account; its transactions go with it (ON DELETE CASCADE). */
    public static function delete(int $id): int
    {
        return Database::run('DELETE FROM users WHERE id = ?', [$id]);
    }

    /** Normalise an optional string: trimmed value, or null when empty. */
    private static function clean(?string $value): ?string
    {
        return ($value !== null && trim($value) !== '') ? trim($value) : null;
    }

    /** Verify a plaintext password against the stored hash. */
    public static function verifyPassword(array $user, string $plainPassword): bool
    {
        return isset($user['password_hash'])
            && password_verify($plainPassword, $user['password_hash']);
    }
}
