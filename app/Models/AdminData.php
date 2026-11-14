<?php

declare(strict_types=1);

namespace App\Models;

use App\AdminDatabase;

final class AdminData
{
    public static function loginAccount(string $email): ?array
    {
        return AdminDatabase::first(
            'SELECT id, name, email, password_hash, mfa_secret, role, active
             FROM admin_login_accounts WHERE email = ? LIMIT 1',
            [strtolower(trim($email))]
        );
    }

    public static function identity(int $id): ?array
    {
        return AdminDatabase::first(
            'SELECT id, name, email, role, active FROM admin_identities WHERE id = ? LIMIT 1',
            [$id]
        );
    }

    public static function administrators(): array
    {
        return AdminDatabase::all(
            "SELECT id, name, email, role, active, last_login_at, created_at
             FROM admin_identities ORDER BY role = 'owner' DESC, active DESC, created_at ASC"
        );
    }

    public static function updateOwnProfile(int $adminId, string $name, string $email): void
    {
        AdminDatabase::call('admin_update_own_profile', [$adminId, $name, $email]);
    }

    public static function changeOwnPassword(int $adminId, string $passwordHash): void
    {
        AdminDatabase::call('admin_change_own_password', [$adminId, $passwordHash]);
    }

    public static function createCoAdmin(
        int $actorId,
        string $name,
        string $email,
        string $passwordHash,
        string $mfaSecret
    ): void {
        AdminDatabase::call('admin_create_coadmin', [
            $actorId,
            $name,
            $email,
            $passwordHash,
            $mfaSecret,
        ]);
    }

    public static function deactivateCoAdmin(int $actorId, int $targetId): void
    {
        AdminDatabase::call('admin_deactivate_coadmin', [$actorId, $targetId]);
    }

    public static function reactivateCoAdmin(int $actorId, int $targetId): void
    {
        AdminDatabase::call('admin_reactivate_coadmin', [$actorId, $targetId]);
    }

    public static function clearFailedLoginAttempts(string $email): void
    {
        AdminDatabase::call('admin_login_cleared', [strtolower(trim($email))]);
    }

    public static function failedLoginCount(string $email): int
    {
        $row = AdminDatabase::first(
            'SELECT COUNT(*) AS attempts FROM admin_login_attempt_view
             WHERE email = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE',
            [strtolower(trim($email))]
        );
        return (int) ($row['attempts'] ?? 0);
    }

    public static function recordFailedLogin(string $email): void
    {
        AdminDatabase::call('admin_login_failed', [strtolower(trim($email))]);
    }

    public static function recordSuccessfulLogin(int $adminId): void
    {
        AdminDatabase::call('admin_login_succeeded', [$adminId]);
    }

    public static function logEvent(?int $adminId, string $event, ?int $targetUserId = null, ?string $actorEmail = null): void
    {
        AdminDatabase::call('admin_log_event', [$adminId, $event, $targetUserId, $actorEmail]);
    }

    public static function dashboard(): array
    {
        $stats = AdminDatabase::first('SELECT * FROM admin_dashboard_stats') ?? [
            'total_users' => 0,
            'active_users' => 0,
            'suspended_users' => 0,
            'deactivated_users' => 0,
        ];
        $stats = array_map('intval', $stats);
        $stats['pending_recovery'] = (int) (AdminDatabase::first(
            "SELECT COUNT(*) AS total FROM admin_recovery_queue WHERE request_status = 'pending'"
        )['total'] ?? 0);

        $overview = AdminDatabase::first('SELECT * FROM admin_platform_overview') ?? [];

        return [
            'stats' => $stats,
            'overview' => array_map('intval', $overview),
            'registrations' => AdminDatabase::all(
                'SELECT id, name, email, account_status, created_at
                 FROM admin_recent_registrations ORDER BY created_at DESC LIMIT 8'
            ),
            'activity' => AdminDatabase::all(
                'SELECT user_id, name, email, event_type, activity_at
                 FROM admin_account_activity ORDER BY activity_at DESC LIMIT 10'
            ),
        ];
    }

    public static function users(string $search, string $status, int $page, string $contact = ''): array
    {
        $conditions = [];
        $params = [];
        if ($contact === 'none') {
            $conditions[] = '(email_verified = 0 AND phone_verified = 0)';
        } elseif ($contact === 'never') {
            $conditions[] = 'last_login_at IS NULL';
        }
        if ($search !== '') {
            $conditions[] = '(name LIKE ? OR email LIKE ?)';
            $needle = '%' . $search . '%';
            $params[] = $needle;
            $params[] = $needle;
        }
        if (in_array($status, ['active', 'suspended', 'deactivated'], true)) {
            $conditions[] = 'account_status = ?';
            $params[] = $status;
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $count = (int) (AdminDatabase::first(
            'SELECT COUNT(*) AS total FROM admin_user_accounts' . $where,
            $params
        )['total'] ?? 0);
        $perPage = 20;
        $pages = max(1, (int) ceil($count / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;
        $rows = AdminDatabase::all(
            'SELECT id, name, email, account_status, created_at, last_login_at,
                    email_verified, phone_verified, terms_version, terms_accepted_at
             FROM admin_user_accounts' . $where . ' ORDER BY created_at DESC LIMIT '
                . $perPage . ' OFFSET ' . $offset,
            $params
        );
        return ['users' => $rows, 'count' => $count, 'page' => $page, 'pages' => $pages];
    }

    public static function user(int $id): ?array
    {
        return AdminDatabase::first(
            'SELECT id, name, email, account_status, created_at, last_login_at,
                    email_verified, phone_verified, terms_version, terms_accepted_at
             FROM admin_user_accounts WHERE id = ? LIMIT 1',
            [$id]
        );
    }

    public static function resetContact(int $id): ?array
    {
        return AdminDatabase::first(
            'SELECT id, email, email_verified_at, phone, phone_verified_at
             FROM admin_reset_contacts WHERE id = ? LIMIT 1',
            [$id]
        );
    }

    public static function setStatus(int $adminId, int $userId, string $status): void
    {
        AdminDatabase::call('admin_set_user_status', [$adminId, $userId, $status]);
    }

    public static function issuePasswordReset(int $adminId, int $userId, string $codeHash): void
    {
        AdminDatabase::call('admin_issue_password_reset', [$adminId, $userId, $codeHash]);
    }

    public static function revokePasswordResets(int $adminId, int $userId): void
    {
        AdminDatabase::call('admin_revoke_password_resets', [$adminId, $userId]);
    }

    public static function recovery(string $status = 'pending'): array
    {
        if (!in_array($status, ['pending', 'resolved'], true)) {
            $status = 'pending';
        }
        return AdminDatabase::all(
            'SELECT request_id, user_id, name, email, request_type, request_status, created_at
             FROM admin_recovery_queue WHERE request_status = ?
             ORDER BY created_at DESC LIMIT 100',
            [$status]
        );
    }

    public static function resolveRecovery(int $adminId, int $requestId): void
    {
        AdminDatabase::call('admin_resolve_recovery', [$adminId, $requestId]);
    }

    /** Plain-English names for audit events, grouped for the audit-log filter. */
    public const AUDIT_EVENTS = [
        'sign_in' => [
            'admin_login_succeeded' => 'Administrator signed in',
            'admin_login_failed' => 'Failed administrator sign-in',
            'admin_mfa_failed' => 'Wrong authenticator code',
        ],
        'accounts' => [
            'account_suspended' => 'Trader account suspended',
            'account_reactivated' => 'Trader account reactivated',
            'account_deactivated' => 'Trader account deactivated',
            'password_reset_requested' => 'Reset code sent to trader',
            'password_reset_delivery_failed' => 'Reset code could not be delivered',
            'password_reset_rate_limited' => 'Reset code blocked (too many)',
            'recovery_resolved' => 'Recovery request resolved',
        ],
        'administrators' => [
            'admin_profile_updated' => 'Administrator profile changed',
            'admin_password_changed' => 'Administrator password changed',
            'admin_coadmin_created' => 'Co-admin added',
            'admin_coadmin_deactivated' => 'Co-admin deactivated',
            'admin_coadmin_reactivated' => 'Co-admin reactivated',
        ],
        'incidents' => [
            'incident_recorded' => 'Security incident recorded',
            'incident_updated' => 'Security incident updated',
            'incident_traders_added' => 'Affected traders added to incident',
            'incident_commissioner_notified' => 'Commissioner notification recorded',
            'incident_trader_notified' => 'Trader told about incident',
            'incident_closed' => 'Security incident closed',
        ],
    ];

    /**
     * Hours within which the Data Protection Commissioner should be told about
     * a breach (Data Protection Act No. 3 of 2021, section 49, as summarised by
     * legal commentary; check the Act's own wording).
     */
    public const COMMISSIONER_HOURS = 24;

    /** The kinds of BizFlow data an incident can involve. */
    public const INCIDENT_DATA = [
        'account' => 'Account details (name, email, mobile number)',
        'passwords' => 'Passwords (stored hashed)',
        'transactions' => 'Transaction records (amounts, dates, notes)',
        'counterparties' => "Customers' and suppliers' names and numbers in imported rows",
        'statements' => 'Statement check figures (balances)',
        'unknown' => 'Not yet known',
    ];

    public static function incidents(string $status = ''): array
    {
        $where = '';
        $params = [];
        if ($status === 'active') {
            $where = " WHERE status <> 'closed'";
        } elseif ($status === 'closed') {
            $where = " WHERE status = 'closed'";
        }
        return AdminDatabase::all(
            'SELECT * FROM admin_security_incidents' . $where . ' ORDER BY discovered_at DESC, id DESC LIMIT 200',
            $params
        );
    }

    public static function incident(int $id): ?array
    {
        return AdminDatabase::first('SELECT * FROM admin_security_incidents WHERE id = ? LIMIT 1', [$id]);
    }

    public static function incidentTraders(int $id): array
    {
        return AdminDatabase::all(
            'SELECT user_id, name, email, email_verified, phone_verified, notified_at, channel, seen_at
             FROM admin_incident_traders WHERE incident_id = ? ORDER BY name, user_id',
            [$id]
        );
    }

    /** Counts for the dashboard: open incidents, and those past the Commissioner deadline. */
    public static function incidentSummary(): array
    {
        $row = AdminDatabase::first(
            "SELECT COUNT(*) AS open_incidents,
                    COALESCE(SUM(commissioner_notified_at IS NULL
                        AND discovered_at < NOW() - INTERVAL " . self::COMMISSIONER_HOURS . " HOUR), 0) AS overdue,
                    COALESCE(SUM(trader_message IS NOT NULL AND affected_count > notified_count), 0) AS traders_waiting
             FROM admin_security_incidents WHERE status <> 'closed'"
        ) ?? [];
        return array_map('intval', $row + ['open_incidents' => 0, 'overdue' => 0, 'traders_waiting' => 0]);
    }

    public static function recordIncident(
        int $adminId,
        string $title,
        string $what,
        string $discoveredAt,
        string $data,
        string $risk,
        string $actions,
        string $message
    ): int {
        $row = AdminDatabase::callFirst('admin_incident_record', [
            $adminId, $title, $what, $discoveredAt, $data, $risk, $actions, $message,
        ]);
        return (int) ($row['incident_id'] ?? 0);
    }

    public static function updateIncident(int $adminId, int $id, string $status, string $actions, string $message): void
    {
        AdminDatabase::call('admin_incident_update', [$adminId, $id, $status, $actions, $message]);
    }

    /** A null user adds every trader account. */
    public static function addIncidentTraders(int $adminId, int $id, ?int $userId): void
    {
        AdminDatabase::call('admin_incident_add_traders', [$adminId, $id, $userId]);
    }

    public static function recordCommissioner(int $adminId, int $id, string $notifiedAt, string $reference): void
    {
        AdminDatabase::call('admin_incident_commissioner', [$adminId, $id, $notifiedAt, $reference]);
    }

    public static function markTraderNotified(int $adminId, int $id, int $userId, string $channel): void
    {
        AdminDatabase::call('admin_incident_trader_notified', [$adminId, $id, $userId, $channel]);
    }

    public static function userIdByEmail(string $email): ?int
    {
        $row = AdminDatabase::first(
            'SELECT id FROM admin_user_accounts WHERE email = ? LIMIT 1',
            [strtolower(trim($email))]
        );
        return $row === null ? null : (int) $row['id'];
    }

    public static function auditLabel(string $event): string
    {
        foreach (self::AUDIT_EVENTS as $events) {
            if (isset($events[$event])) {
                return $events[$event];
            }
        }
        return ucfirst(str_replace('_', ' ', $event));
    }

    public static function auditLog(string $group = ''): array
    {
        $where = '';
        $params = [];
        if (isset(self::AUDIT_EVENTS[$group])) {
            $events = array_keys(self::AUDIT_EVENTS[$group]);
            $where = ' WHERE event_type IN (' . implode(',', array_fill(0, count($events), '?')) . ')';
            $params = $events;
        }
        return AdminDatabase::all(
            'SELECT id, admin_email, event_type, target_user_id, target_name, created_at
             FROM admin_audit_events' . $where . ' ORDER BY created_at DESC, id DESC LIMIT 200',
            $params
        );
    }
}
