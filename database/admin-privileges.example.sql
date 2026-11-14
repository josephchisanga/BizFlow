-- Run as a MySQL/MariaDB administrator after `php bin/setup.php`.
-- Replace both the database name and password. The host part must match
-- DB_ADMIN_HOST and the connecting app server; do not use '%' unless required.
-- After this first setup, php bin/setup.php re-grants the list in
-- database/admin-grants.php to DB_ADMIN_USER automatically.
CREATE USER 'bizflow_admin'@'127.0.0.1' IDENTIFIED BY 'REPLACE_WITH_A_LONG_RANDOM_PASSWORD';

GRANT SELECT ON `bizflow`.`admin_login_attempt_view` TO 'bizflow_admin'@'127.0.0.1';
GRANT SELECT ON `bizflow`.`admin_login_accounts` TO 'bizflow_admin'@'127.0.0.1';
GRANT SELECT ON `bizflow`.`admin_identities` TO 'bizflow_admin'@'127.0.0.1';
GRANT SELECT ON `bizflow`.`admin_user_accounts` TO 'bizflow_admin'@'127.0.0.1';
GRANT SELECT ON `bizflow`.`admin_reset_contacts` TO 'bizflow_admin'@'127.0.0.1';
GRANT SELECT ON `bizflow`.`admin_dashboard_stats` TO 'bizflow_admin'@'127.0.0.1';
GRANT SELECT ON `bizflow`.`admin_platform_overview` TO 'bizflow_admin'@'127.0.0.1';
GRANT SELECT ON `bizflow`.`admin_recent_registrations` TO 'bizflow_admin'@'127.0.0.1';
GRANT SELECT ON `bizflow`.`admin_account_activity` TO 'bizflow_admin'@'127.0.0.1';
GRANT SELECT ON `bizflow`.`admin_recovery_queue` TO 'bizflow_admin'@'127.0.0.1';
GRANT SELECT ON `bizflow`.`admin_audit_events` TO 'bizflow_admin'@'127.0.0.1';

GRANT EXECUTE ON PROCEDURE `bizflow`.`admin_log_event` TO 'bizflow_admin'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `bizflow`.`admin_login_failed` TO 'bizflow_admin'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `bizflow`.`admin_login_cleared` TO 'bizflow_admin'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `bizflow`.`admin_login_succeeded` TO 'bizflow_admin'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `bizflow`.`admin_set_user_status` TO 'bizflow_admin'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `bizflow`.`admin_issue_password_reset` TO 'bizflow_admin'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `bizflow`.`admin_revoke_password_resets` TO 'bizflow_admin'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `bizflow`.`admin_resolve_recovery` TO 'bizflow_admin'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `bizflow`.`admin_update_own_profile` TO 'bizflow_admin'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `bizflow`.`admin_change_own_password` TO 'bizflow_admin'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `bizflow`.`admin_create_coadmin` TO 'bizflow_admin'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `bizflow`.`admin_deactivate_coadmin` TO 'bizflow_admin'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `bizflow`.`admin_reactivate_coadmin` TO 'bizflow_admin'@'127.0.0.1';
