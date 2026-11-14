<?php

declare(strict_types=1);

namespace App\Models;

use App\Database;

/**
 * Security notices a trader sees in BizFlow after an administrator tells them
 * about a security incident that affects their account. A notice stays at the
 * top of every page until the trader marks it as read.
 */
final class SecurityNotice
{
    public static function unread(int $userId): array
    {
        return Database::all(
            'SELECT s.id, s.title, s.trader_message, s.discovered_at, t.notified_at
             FROM security_incident_traders t
             JOIN security_incidents s ON s.id = t.incident_id
             WHERE t.user_id = ? AND t.notified_at IS NOT NULL AND t.seen_at IS NULL
             ORDER BY t.notified_at DESC',
            [$userId]
        );
    }

    public static function markRead(int $userId, int $incidentId): void
    {
        Database::run(
            'UPDATE security_incident_traders SET seen_at = NOW()
             WHERE user_id = ? AND incident_id = ? AND notified_at IS NOT NULL AND seen_at IS NULL',
            [$userId, $incidentId]
        );
    }
}
