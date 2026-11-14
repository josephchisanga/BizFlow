<?php
/**
 * The only database objects the restricted admin login (DB_ADMIN_USER) may use.
 * bin/setup.php grants exactly these, and tests/e2e/admin.mjs uses the same
 * list. The admin login never gets direct access to any table, so it cannot
 * read transactions, amounts or statement figures.
 */

return [
    'views' => [
        'admin_login_attempt_view',
        'admin_login_accounts',
        'admin_identities',
        'admin_user_accounts',
        'admin_reset_contacts',
        'admin_dashboard_stats',
        'admin_platform_overview',
        'admin_recent_registrations',
        'admin_account_activity',
        'admin_recovery_queue',
        'admin_audit_events',
        'admin_security_incidents',
        'admin_incident_traders',
    ],
    'procedures' => [
        'admin_log_event',
        'admin_login_failed',
        'admin_login_cleared',
        'admin_login_succeeded',
        'admin_set_user_status',
        'admin_issue_password_reset',
        'admin_revoke_password_resets',
        'admin_resolve_recovery',
        'admin_update_own_profile',
        'admin_change_own_password',
        'admin_create_coadmin',
        'admin_deactivate_coadmin',
        'admin_reactivate_coadmin',
        'admin_incident_record',
        'admin_incident_update',
        'admin_incident_add_traders',
        'admin_incident_commissioner',
        'admin_incident_trader_notified',
    ],
];
