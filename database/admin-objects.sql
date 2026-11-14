-- Admin-safe read surfaces and controlled writes. These views/procedures are
-- installed by bin/setup.php and are the only objects granted to DB_ADMIN_USER.
DELIMITER $$

CREATE OR REPLACE SQL SECURITY DEFINER VIEW admin_login_attempt_view AS
SELECT email, attempted_at FROM admin_login_attempts$$

CREATE OR REPLACE SQL SECURITY DEFINER VIEW admin_login_accounts AS
SELECT id, name, email, password_hash, mfa_secret, role, active
FROM admin_users$$

CREATE OR REPLACE SQL SECURITY DEFINER VIEW admin_identities AS
SELECT id, name, email, role, active, last_login_at, created_at
FROM admin_users$$

-- Verification is shown only as yes/no, so the admin never sees phone numbers.
CREATE OR REPLACE SQL SECURITY DEFINER VIEW admin_user_accounts AS
SELECT id, name, email, account_status, created_at, last_login_at,
       (email_verified_at IS NOT NULL) AS email_verified,
       (phone_verified_at IS NOT NULL) AS phone_verified,
       terms_version, terms_accepted_at
FROM users$$

CREATE OR REPLACE SQL SECURITY DEFINER VIEW admin_reset_contacts AS
SELECT id, email, email_verified_at, phone, phone_verified_at
FROM users$$

CREATE OR REPLACE SQL SECURITY DEFINER VIEW admin_dashboard_stats AS
SELECT COUNT(*) AS total_users,
       COALESCE(SUM(account_status = 'active'), 0) AS active_users,
       COALESCE(SUM(account_status = 'suspended'), 0) AS suspended_users,
       COALESCE(SUM(account_status = 'deactivated'), 0) AS deactivated_users
FROM users$$

-- Platform-wide counts only: no amounts, descriptions or per-trader figures.
CREATE OR REPLACE SQL SECURITY DEFINER VIEW admin_platform_overview AS
SELECT
  (SELECT COUNT(*) FROM users WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) AS new_this_month,
  (SELECT COUNT(*) FROM users WHERE last_login_at >= NOW() - INTERVAL 30 DAY) AS signed_in_30d,
  (SELECT COUNT(*) FROM users WHERE last_login_at IS NULL) AS never_signed_in,
  (SELECT COUNT(*) FROM users WHERE email_verified_at IS NULL AND phone_verified_at IS NULL) AS no_verified_contact,
  (SELECT COUNT(*) FROM users WHERE terms_accepted_at IS NULL) AS no_terms_record,
  (SELECT COUNT(*) FROM transactions WHERE created_at >= NOW() - INTERVAL 30 DAY) AS records_30d,
  (SELECT COUNT(DISTINCT user_id) FROM transactions WHERE created_at >= NOW() - INTERVAL 30 DAY) AS recording_users_30d,
  (SELECT COUNT(*) FROM statement_checks WHERE created_at >= NOW() - INTERVAL 30 DAY) AS statement_checks_30d,
  (SELECT COUNT(*) FROM statement_checks WHERE matches = 0 AND created_at >= NOW() - INTERVAL 30 DAY) AS statement_mismatches_30d,
  (SELECT COUNT(*) FROM login_attempts WHERE attempted_at >= NOW() - INTERVAL 1 DAY) AS trader_failed_logins_24h,
  (SELECT COUNT(*) FROM admin_login_attempts WHERE attempted_at >= NOW() - INTERVAL 1 DAY) AS admin_failed_logins_24h$$

CREATE OR REPLACE SQL SECURITY DEFINER VIEW admin_recent_registrations AS
SELECT id, name, email, account_status, created_at
FROM users$$

CREATE OR REPLACE SQL SECURITY DEFINER VIEW admin_account_activity AS
SELECT a.id AS activity_id, u.id AS user_id, u.name, u.email,
       a.event_type, a.created_at AS activity_at
FROM user_activity a
JOIN users u ON u.id = a.user_id$$

CREATE OR REPLACE SQL SECURITY DEFINER VIEW admin_recovery_queue AS
SELECT r.id AS request_id, u.id AS user_id, u.name, u.email,
       r.request_type, r.status AS request_status, r.created_at
FROM recovery_requests r
JOIN users u ON u.id = r.user_id$$

CREATE OR REPLACE SQL SECURITY DEFINER VIEW admin_audit_events AS
SELECT a.id, a.admin_id, COALESCE(a.actor_email_snapshot, i.email) AS admin_email, a.event_type,
       a.target_user_id, u.name AS target_name, a.created_at
FROM admin_audit_log a
LEFT JOIN admin_users i ON i.id = a.admin_id
LEFT JOIN users u ON u.id = a.target_user_id$$

CREATE PROCEDURE admin_log_event(
    IN p_admin_id INT UNSIGNED,
    IN p_event_type VARCHAR(64),
    IN p_target_user_id INT UNSIGNED,
    IN p_actor_email VARCHAR(190)
)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_actor_email VARCHAR(190) DEFAULT NULL;
    IF p_event_type NOT IN (
        'admin_login_failed', 'admin_mfa_failed', 'admin_login_succeeded',
        'account_suspended', 'account_reactivated', 'account_deactivated',
        'password_reset_requested', 'password_reset_delivery_failed', 'password_reset_rate_limited',
        'recovery_resolved'
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid admin audit event';
    END IF;
    SET v_actor_email = COALESCE(
        (SELECT email FROM admin_users WHERE id = p_admin_id),
        LOWER(TRIM(p_actor_email))
    );
    INSERT INTO admin_audit_log (admin_id, actor_email_snapshot, event_type, target_user_id)
    VALUES (p_admin_id, v_actor_email, p_event_type, p_target_user_id);
END$$

CREATE PROCEDURE admin_login_failed(IN p_email VARCHAR(190))
SQL SECURITY DEFINER
BEGIN
    INSERT INTO admin_login_attempts (email) VALUES (LOWER(TRIM(p_email)));
    DELETE FROM admin_login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY;
    CALL admin_log_event(NULL, 'admin_login_failed', NULL, LOWER(TRIM(p_email)));
END$$

CREATE PROCEDURE admin_login_cleared(IN p_email VARCHAR(190))
SQL SECURITY DEFINER
BEGIN
    DELETE FROM admin_login_attempts WHERE email = LOWER(TRIM(p_email));
END$$

CREATE PROCEDURE admin_login_succeeded(IN p_admin_id INT UNSIGNED)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_email VARCHAR(190);
    UPDATE admin_users SET last_login_at = NOW()
    WHERE id = p_admin_id AND active = 1;
    IF ROW_COUNT() <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator is not active';
    END IF;
    SELECT email INTO v_email FROM admin_users WHERE id = p_admin_id;
    CALL admin_login_cleared(v_email);
    CALL admin_log_event(p_admin_id, 'admin_login_succeeded', NULL, NULL);
END$$

CREATE PROCEDURE admin_set_user_status(
    IN p_admin_id INT UNSIGNED,
    IN p_user_id INT UNSIGNED,
    IN p_status VARCHAR(20)
)
SQL SECURITY DEFINER
BEGIN
    IF p_status NOT IN ('active', 'suspended', 'deactivated') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid account status';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM admin_users WHERE id = p_admin_id AND active = 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator is not active';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM users WHERE id = p_user_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'User account not found';
    END IF;
    UPDATE users SET account_status = p_status WHERE id = p_user_id;
    CALL admin_log_event(
        p_admin_id,
        CASE p_status
            WHEN 'active' THEN 'account_reactivated'
            WHEN 'suspended' THEN 'account_suspended'
            ELSE 'account_deactivated'
        END,
        p_user_id,
        NULL
    );
END$$

CREATE PROCEDURE admin_issue_password_reset(
    IN p_admin_id INT UNSIGNED,
    IN p_user_id INT UNSIGNED,
    IN p_code_hash VARCHAR(255)
)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_recent_count INT DEFAULT 0;
    DECLARE v_wrong_tries INT DEFAULT 0;
    DECLARE v_last_created DATETIME DEFAULT NULL;
    IF NOT EXISTS (SELECT 1 FROM admin_users WHERE id = p_admin_id AND active = 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator is not active';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM users WHERE id = p_user_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'User account not found';
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM users WHERE id = p_user_id
          AND (email_verified_at IS NOT NULL OR phone_verified_at IS NOT NULL)
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No verified reset contact';
    END IF;
    SELECT COUNT(*), MAX(created_at) INTO v_recent_count, v_last_created
    FROM password_resets
    WHERE user_id = p_user_id AND created_at > NOW() - INTERVAL 1 HOUR;
    SELECT COALESCE(SUM(attempts), 0) INTO v_wrong_tries
    FROM password_resets
    WHERE user_id = p_user_id AND created_at > NOW() - INTERVAL 1 DAY;
    IF v_recent_count >= 3 OR (v_last_created IS NOT NULL AND v_last_created > NOW() - INTERVAL 1 MINUTE)
        OR v_wrong_tries >= 15 THEN
        CALL admin_log_event(p_admin_id, 'password_reset_rate_limited', p_user_id, NULL);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Password reset limit reached';
    END IF;
    UPDATE password_resets SET used_at = NOW()
    WHERE user_id = p_user_id AND used_at IS NULL;
    INSERT INTO password_resets (user_id, code_hash, expires_at)
    VALUES (p_user_id, p_code_hash, NOW() + INTERVAL 10 MINUTE);
    CALL admin_log_event(p_admin_id, 'password_reset_requested', p_user_id, NULL);
END$$

CREATE PROCEDURE admin_revoke_password_resets(
    IN p_admin_id INT UNSIGNED,
    IN p_user_id INT UNSIGNED
)
SQL SECURITY DEFINER
BEGIN
    IF NOT EXISTS (SELECT 1 FROM admin_users WHERE id = p_admin_id AND active = 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator is not active';
    END IF;
    UPDATE password_resets SET used_at = NOW()
    WHERE user_id = p_user_id AND used_at IS NULL;
    CALL admin_log_event(p_admin_id, 'password_reset_delivery_failed', p_user_id, NULL);
END$$

CREATE PROCEDURE admin_resolve_recovery(
    IN p_admin_id INT UNSIGNED,
    IN p_request_id BIGINT UNSIGNED
)
SQL SECURITY DEFINER
BEGIN
    IF NOT EXISTS (SELECT 1 FROM admin_users WHERE id = p_admin_id AND active = 1) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator is not active';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM recovery_requests WHERE id = p_request_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Recovery request not found';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM recovery_requests WHERE id = p_request_id AND status = 'pending') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Recovery request is already resolved';
    END IF;
    UPDATE recovery_requests
    SET status = 'resolved', resolved_at = COALESCE(resolved_at, NOW())
    WHERE id = p_request_id;
    CALL admin_log_event(
        p_admin_id,
        'recovery_resolved',
        (SELECT user_id FROM recovery_requests WHERE id = p_request_id),
        NULL
    );
END$$

CREATE PROCEDURE admin_update_own_profile(
    IN p_admin_id INT UNSIGNED,
    IN p_name VARCHAR(120),
    IN p_email VARCHAR(190)
)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_current_email VARCHAR(190) DEFAULT NULL;
    SELECT email INTO v_current_email
    FROM admin_users WHERE id = p_admin_id AND active = 1;
    IF v_current_email IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator is not active';
    END IF;
    IF TRIM(p_name) = '' OR p_email = '' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator name and email are required';
    END IF;
    IF EXISTS (
        SELECT 1 FROM admin_users
        WHERE LOWER(email) = LOWER(TRIM(p_email)) AND id <> p_admin_id
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator email already in use';
    END IF;
    UPDATE admin_users
    SET name = TRIM(p_name), email = LOWER(TRIM(p_email))
    WHERE id = p_admin_id AND active = 1;
    INSERT INTO admin_audit_log (admin_id, actor_email_snapshot, event_type)
    VALUES (p_admin_id, LOWER(TRIM(p_email)), 'admin_profile_updated');
END$$

CREATE PROCEDURE admin_change_own_password(
    IN p_admin_id INT UNSIGNED,
    IN p_password_hash VARCHAR(255)
)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_email VARCHAR(190) DEFAULT NULL;
    SELECT email INTO v_email
    FROM admin_users WHERE id = p_admin_id AND active = 1;
    IF v_email IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator is not active';
    END IF;
    IF p_password_hash = '' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A password hash is required';
    END IF;
    UPDATE admin_users SET password_hash = p_password_hash
    WHERE id = p_admin_id AND active = 1;
    INSERT INTO admin_audit_log (admin_id, actor_email_snapshot, event_type)
    VALUES (p_admin_id, v_email, 'admin_password_changed');
END$$

CREATE PROCEDURE admin_create_coadmin(
    IN p_actor_id INT UNSIGNED,
    IN p_name VARCHAR(120),
    IN p_email VARCHAR(190),
    IN p_password_hash VARCHAR(255),
    IN p_mfa_secret VARCHAR(64)
)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_actor_email VARCHAR(190) DEFAULT NULL;
    SELECT email INTO v_actor_email
    FROM admin_users WHERE id = p_actor_id AND active = 1 AND role = 'owner';
    IF v_actor_email IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only the owner administrator can manage administrators';
    END IF;
    IF TRIM(p_name) = '' OR p_email = '' OR p_password_hash = '' OR p_mfa_secret = '' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator details are required';
    END IF;
    IF EXISTS (SELECT 1 FROM admin_users WHERE LOWER(email) = LOWER(TRIM(p_email))) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator email already in use';
    END IF;
    INSERT INTO admin_users (name, email, password_hash, mfa_secret, role)
    VALUES (TRIM(p_name), LOWER(TRIM(p_email)), p_password_hash, p_mfa_secret, 'coadmin');
    INSERT INTO admin_audit_log (admin_id, actor_email_snapshot, event_type)
    VALUES (p_actor_id, v_actor_email, 'admin_coadmin_created');
END$$

CREATE PROCEDURE admin_deactivate_coadmin(
    IN p_actor_id INT UNSIGNED,
    IN p_target_id INT UNSIGNED
)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_actor_email VARCHAR(190) DEFAULT NULL;
    DECLARE v_target_email VARCHAR(190) DEFAULT NULL;
    DECLARE v_active_count INT DEFAULT 0;
    SELECT email INTO v_actor_email
    FROM admin_users WHERE id = p_actor_id AND active = 1 AND role = 'owner';
    IF v_actor_email IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only the owner administrator can manage administrators';
    END IF;
    IF p_actor_id = p_target_id THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'An administrator cannot deactivate their own account';
    END IF;
    SELECT email INTO v_target_email
    FROM admin_users WHERE id = p_target_id AND active = 1 AND role = 'coadmin';
    IF v_target_email IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Co-admin is not active';
    END IF;
    SELECT COUNT(*) INTO v_active_count FROM admin_users WHERE active = 1;
    IF v_active_count <= 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The last active administrator cannot be deactivated';
    END IF;
    UPDATE admin_users SET active = 0 WHERE id = p_target_id AND active = 1;
    INSERT INTO admin_audit_log (admin_id, actor_email_snapshot, event_type)
    VALUES (p_actor_id, v_actor_email, 'admin_coadmin_deactivated');
END$$

CREATE PROCEDURE admin_reactivate_coadmin(
    IN p_actor_id INT UNSIGNED,
    IN p_target_id INT UNSIGNED
)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_actor_email VARCHAR(190) DEFAULT NULL;
    SELECT email INTO v_actor_email
    FROM admin_users WHERE id = p_actor_id AND active = 1 AND role = 'owner';
    IF v_actor_email IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only the owner administrator can manage administrators';
    END IF;
    UPDATE admin_users SET active = 1
    WHERE id = p_target_id AND active = 0 AND role = 'coadmin';
    IF ROW_COUNT() <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Co-admin is not inactive';
    END IF;
    INSERT INTO admin_audit_log (admin_id, actor_email_snapshot, event_type)
    VALUES (p_actor_id, v_actor_email, 'admin_coadmin_reactivated');
END$$

-- ---------------------------------------------------------------------------
-- Security incidents (breach register). Any active administrator can record an
-- incident, list affected traders and update what was done. Only the owner can
-- record that the Data Protection Commissioner was told, tell the traders, or
-- close an incident. Incidents are never deleted, and a closed one is final.
-- ---------------------------------------------------------------------------
CREATE OR REPLACE SQL SECURITY DEFINER VIEW admin_security_incidents AS
SELECT s.id, s.title, s.what_happened, s.discovered_at, s.data_involved, s.risk,
       s.actions_taken, s.trader_message, s.status, s.commissioner_notified_at,
       s.commissioner_reference, s.traders_notified_at, s.created_at, s.closed_at,
       a.email AS recorded_by_email,
       (SELECT COUNT(*) FROM security_incident_traders t WHERE t.incident_id = s.id) AS affected_count,
       (SELECT COUNT(*) FROM security_incident_traders t WHERE t.incident_id = s.id AND t.notified_at IS NOT NULL) AS notified_count,
       (SELECT COUNT(*) FROM security_incident_traders t WHERE t.incident_id = s.id AND t.seen_at IS NOT NULL) AS seen_count
FROM security_incidents s
LEFT JOIN admin_users a ON a.id = s.recorded_by$$

-- Verification is shown as yes/no only. Contacts are read through admin_reset_contacts.
CREATE OR REPLACE SQL SECURITY DEFINER VIEW admin_incident_traders AS
SELECT t.incident_id, u.id AS user_id, u.name, u.email,
       (u.email_verified_at IS NOT NULL) AS email_verified,
       (u.phone_verified_at IS NOT NULL) AS phone_verified,
       t.notified_at, t.channel, t.seen_at
FROM security_incident_traders t
JOIN users u ON u.id = t.user_id$$

CREATE PROCEDURE admin_incident_record(
    IN p_admin_id INT UNSIGNED,
    IN p_title VARCHAR(160),
    IN p_what TEXT,
    IN p_discovered_at DATETIME,
    IN p_data VARCHAR(255),
    IN p_risk VARCHAR(10),
    IN p_actions TEXT,
    IN p_message TEXT
)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_email VARCHAR(190) DEFAULT NULL;
    DECLARE v_id INT UNSIGNED DEFAULT NULL;
    SELECT email INTO v_email FROM admin_users WHERE id = p_admin_id AND active = 1;
    IF v_email IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator is not active';
    END IF;
    IF TRIM(COALESCE(p_title, '')) = '' OR TRIM(COALESCE(p_what, '')) = '' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Incident title and description are required';
    END IF;
    IF p_discovered_at IS NULL OR p_discovered_at > NOW() + INTERVAL 1 DAY THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Discovery time is not valid';
    END IF;
    IF p_risk NOT IN ('low', 'high', 'unknown') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid incident risk';
    END IF;
    INSERT INTO security_incidents
        (title, what_happened, discovered_at, data_involved, risk, actions_taken, trader_message, recorded_by)
    VALUES (TRIM(p_title), TRIM(p_what), p_discovered_at, COALESCE(p_data, ''), p_risk,
            NULLIF(TRIM(p_actions), ''), NULLIF(TRIM(p_message), ''), p_admin_id);
    SET v_id = LAST_INSERT_ID();
    INSERT INTO admin_audit_log (admin_id, actor_email_snapshot, event_type)
    VALUES (p_admin_id, v_email, 'incident_recorded');
    SELECT v_id AS incident_id;
END$$

CREATE PROCEDURE admin_incident_update(
    IN p_admin_id INT UNSIGNED,
    IN p_incident_id INT UNSIGNED,
    IN p_status VARCHAR(12),
    IN p_actions TEXT,
    IN p_message TEXT
)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_email VARCHAR(190) DEFAULT NULL;
    DECLARE v_role VARCHAR(10) DEFAULT NULL;
    DECLARE v_status VARCHAR(12) DEFAULT NULL;
    DECLARE v_told DATETIME DEFAULT NULL;
    DECLARE v_message TEXT DEFAULT NULL;
    SELECT email, role INTO v_email, v_role FROM admin_users WHERE id = p_admin_id AND active = 1;
    IF v_email IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator is not active';
    END IF;
    SELECT status, traders_notified_at, trader_message INTO v_status, v_told, v_message
    FROM security_incidents WHERE id = p_incident_id;
    IF v_status IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Incident not found';
    END IF;
    IF v_status = 'closed' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Closed incidents cannot be changed';
    END IF;
    IF p_status NOT IN ('open', 'contained', 'closed') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid incident status';
    END IF;
    IF p_status = 'closed' AND v_role <> 'owner' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only the owner administrator can close an incident';
    END IF;
    IF v_told IS NOT NULL AND NOT (v_message <=> NULLIF(TRIM(p_message), '')) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The trader message cannot change after traders were told';
    END IF;
    UPDATE security_incidents
    SET status = p_status,
        actions_taken = NULLIF(TRIM(p_actions), ''),
        trader_message = NULLIF(TRIM(p_message), ''),
        closed_at = IF(p_status = 'closed', NOW(), NULL)
    WHERE id = p_incident_id;
    INSERT INTO admin_audit_log (admin_id, actor_email_snapshot, event_type)
    VALUES (p_admin_id, v_email, IF(p_status = 'closed', 'incident_closed', 'incident_updated'));
END$$

-- A NULL p_user_id adds every trader account.
CREATE PROCEDURE admin_incident_add_traders(
    IN p_admin_id INT UNSIGNED,
    IN p_incident_id INT UNSIGNED,
    IN p_user_id INT UNSIGNED
)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_email VARCHAR(190) DEFAULT NULL;
    SELECT email INTO v_email FROM admin_users WHERE id = p_admin_id AND active = 1;
    IF v_email IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Administrator is not active';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM security_incidents WHERE id = p_incident_id AND status <> 'closed') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Incident is closed or not found';
    END IF;
    IF p_user_id IS NULL THEN
        INSERT IGNORE INTO security_incident_traders (incident_id, user_id)
        SELECT p_incident_id, id FROM users;
    ELSE
        IF NOT EXISTS (SELECT 1 FROM users WHERE id = p_user_id) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'User account not found';
        END IF;
        INSERT IGNORE INTO security_incident_traders (incident_id, user_id)
        VALUES (p_incident_id, p_user_id);
    END IF;
    INSERT INTO admin_audit_log (admin_id, actor_email_snapshot, event_type, target_user_id)
    VALUES (p_admin_id, v_email, 'incident_traders_added', p_user_id);
END$$

CREATE PROCEDURE admin_incident_commissioner(
    IN p_admin_id INT UNSIGNED,
    IN p_incident_id INT UNSIGNED,
    IN p_notified_at DATETIME,
    IN p_reference VARCHAR(120)
)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_email VARCHAR(190) DEFAULT NULL;
    SELECT email INTO v_email FROM admin_users WHERE id = p_admin_id AND active = 1 AND role = 'owner';
    IF v_email IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only the owner administrator can record the Commissioner notification';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM security_incidents WHERE id = p_incident_id AND status <> 'closed') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Incident is closed or not found';
    END IF;
    IF p_notified_at IS NULL OR p_notified_at > NOW() + INTERVAL 1 DAY THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Notification time is not valid';
    END IF;
    UPDATE security_incidents
    SET commissioner_notified_at = p_notified_at,
        commissioner_reference = NULLIF(TRIM(p_reference), '')
    WHERE id = p_incident_id;
    INSERT INTO admin_audit_log (admin_id, actor_email_snapshot, event_type)
    VALUES (p_admin_id, v_email, 'incident_commissioner_notified');
END$$

-- Records that one affected trader was told, and how. Called after sending.
CREATE PROCEDURE admin_incident_trader_notified(
    IN p_admin_id INT UNSIGNED,
    IN p_incident_id INT UNSIGNED,
    IN p_user_id INT UNSIGNED,
    IN p_channel VARCHAR(10)
)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_email VARCHAR(190) DEFAULT NULL;
    SELECT email INTO v_email FROM admin_users WHERE id = p_admin_id AND active = 1 AND role = 'owner';
    IF v_email IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only the owner administrator can notify traders';
    END IF;
    IF p_channel NOT IN ('email', 'sms', 'in_app') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid notification channel';
    END IF;
    IF NOT EXISTS (
        SELECT 1 FROM security_incidents
        WHERE id = p_incident_id AND status <> 'closed' AND TRIM(COALESCE(trader_message, '')) <> ''
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Incident is closed, not found, or has no trader message';
    END IF;
    UPDATE security_incident_traders
    SET notified_at = NOW(), channel = p_channel
    WHERE incident_id = p_incident_id AND user_id = p_user_id AND notified_at IS NULL;
    IF ROW_COUNT() <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Trader is not waiting to be told about this incident';
    END IF;
    UPDATE security_incidents SET traders_notified_at = COALESCE(traders_notified_at, NOW())
    WHERE id = p_incident_id;
    INSERT INTO admin_audit_log (admin_id, actor_email_snapshot, event_type, target_user_id)
    VALUES (p_admin_id, v_email, 'incident_trader_notified', p_user_id);
END$$

CREATE TRIGGER admin_audit_no_update
BEFORE UPDATE ON admin_audit_log
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Admin audit records are append-only';
END$$

CREATE TRIGGER admin_audit_no_delete
BEFORE DELETE ON admin_audit_log
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Admin audit records are append-only';
END$$

DELIMITER ;
