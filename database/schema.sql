-- ===========================================================================
-- BizFlow, database schema (MySQL / MariaDB)
--
-- Safe to run multiple times (uses IF NOT EXISTS). Import via phpMyAdmin, or run
-- the setup script:  php bin/setup.php
--
-- Tables are introduced per build phase. Phase 1 establishes the database and
-- the foundational `users` table; later phases add their own tables.
-- ===========================================================================

CREATE DATABASE IF NOT EXISTS `bizflow`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE `bizflow`;

-- ---------------------------------------------------------------------------
-- users, platform accounts (traders / SME owners)
-- Authentication logic is added in Phase 2; the table is created here as part
-- of the foundational schema so later tables can reference it.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(120) NOT NULL,
  `email`         VARCHAR(190) NOT NULL,
  `phone`         VARCHAR(30)  DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `business_name` VARCHAR(160) DEFAULT NULL,
  `post_days`     VARCHAR(20)  DEFAULT NULL,  -- posting plan: ISO weekdays, e.g. "1,3,5" (Mon, Wed, Fri)
  `post_hour`     TINYINT UNSIGNED DEFAULT NULL, -- reminder hour (0-23) for the phone calendar
  `post_done_on`  DATE         DEFAULT NULL,  -- last day the trader ticked "Done for today"
  `email_verified_at` DATETIME DEFAULT NULL,  -- when a sign-up code sent to the email was entered
  `phone_verified_at` DATETIME DEFAULT NULL,  -- when a sign-up code sent by SMS was entered
  `terms_version`     VARCHAR(20) DEFAULT NULL, -- which Terms and Conditions were agreed to at sign-up
  `terms_accepted_at` DATETIME DEFAULT NULL,  -- when the Terms box was ticked
  `account_status` ENUM('active','suspended','deactivated') NOT NULL DEFAULT 'active',
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Separate administrator identities. They are never ordinary users and are
-- created by the CLI bootstrap command or the audited admin settings flow.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_users` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(120) NOT NULL,
  `email`         VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `mfa_secret`    VARCHAR(64) NOT NULL,
  `role`          ENUM('owner','coadmin') NOT NULL DEFAULT 'coadmin', -- the owner manages other administrators
  `active`        TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admin_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Account-only activity; financial activity is deliberately not recorded.
CREATE TABLE IF NOT EXISTS `user_activity` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `event_type` VARCHAR(30) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_activity_time` (`created_at`),
  CONSTRAINT `fk_user_activity_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Recovery requests contain only a fixed category, never free-form content.
CREATE TABLE IF NOT EXISTS `recovery_requests` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      INT UNSIGNED NOT NULL,
  `request_type` ENUM('password_reset','sign_in') NOT NULL,
  `status`       ENUM('pending','resolved') NOT NULL DEFAULT 'pending',
  `created_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `resolved_at`  DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_recovery_status_time` (`status`, `created_at`),
  KEY `idx_recovery_user_time` (`user_id`, `created_at`),
  CONSTRAINT `fk_recovery_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only audit records; admin runtime has no direct write/delete grant.
CREATE TABLE IF NOT EXISTS `admin_audit_log` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id`       INT UNSIGNED DEFAULT NULL,
  `actor_email_snapshot` VARCHAR(190) DEFAULT NULL,
  `event_type`     VARCHAR(64) NOT NULL,
  `target_user_id` INT UNSIGNED DEFAULT NULL,
  `created_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_admin_audit_time` (`created_at`),
  KEY `idx_admin_audit_actor_time` (`admin_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_login_attempts` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email`        VARCHAR(190) NOT NULL,
  `attempted_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_admin_login_email_time` (`email`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- transactions, mobile-money transactions (full CRUD in Phase 4; reports in
-- Phase 5). Created here so the dashboard (Phase 3) can compute real summaries.
-- Each row belongs to one user; deleting a user removes their transactions.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `transactions` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED NOT NULL,
  `type`        ENUM('income','expense') NOT NULL,  -- derived from operation + is_agent
  `category`    VARCHAR(60)  NOT NULL,               -- operation: Deposit or Withdraw
  `is_agent`    TINYINT(1)   NOT NULL DEFAULT 0,     -- 1 = agent line (flips income/expense)
  `scope`       ENUM('business','personal','owner','transfer') NOT NULL DEFAULT 'business', -- business = trading, owner = owner's money in/out, transfer = between own wallets (these two stay out of profit), personal = kept out of everything
  `amount`      DECIMAL(12,2) NOT NULL,
  `fee`         DECIMAL(12,2) NOT NULL DEFAULT 0.00,  -- expected charge from the tariff table (the true cost)
  `levy`        DECIMAL(12,2) NOT NULL DEFAULT 0.00,  -- government levy: the part of `fee` that is tax, not the network's charge
  `charge_kind` VARCHAR(20)  DEFAULT NULL,      -- which charge applied: withdraw, send, other_network, bank, merchant, none
  `source_fee`  DECIMAL(12,2) NOT NULL DEFAULT 0.00,  -- fee PRINTED on the statement (MoMo shows it, Airtel does not)
  `provider`    VARCHAR(40)  DEFAULT NULL,     -- Airtel Money or MTN Money
  `reference`   VARCHAR(80)  DEFAULT NULL,     -- optional mobile-money reference
  `note`        VARCHAR(255) DEFAULT NULL,
  `data_flag`   VARCHAR(40)  DEFAULT NULL,     -- data-quality flag, e.g. 'unclassified' (never guess silently)
  `client_ref`  VARCHAR(40)  DEFAULT NULL,     -- id made on the phone for offline entries (stops duplicate syncs)
  `occurred_on` DATE         NOT NULL,         -- date of the transaction (for reports)
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tx_user` (`user_id`),
  KEY `idx_tx_user_date` (`user_id`, `occurred_on`),
  UNIQUE KEY `uq_tx_client_ref` (`user_id`, `client_ref`),
  CONSTRAINT `fk_tx_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- login_attempts, wrong-password attempts used to pause password guessing
-- (5 in 15 minutes per email). Only the email and time are kept; rows older
-- than one day are deleted automatically.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email`        VARCHAR(190) NOT NULL,
  `attempted_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_login_email_time` (`email`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- password_resets, 4-digit codes emailed for "Forgot your password?". Only a
-- hash of each code is kept. A code works once (used_at), for 10 minutes
-- (expires_at), and stops after 5 wrong tries (attempts). Rows go when the
-- account is deleted and are cleared a day after they expire.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `code_hash`  VARCHAR(255) NOT NULL,
  `attempts`   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` DATETIME     NOT NULL,
  `used_at`    DATETIME     DEFAULT NULL,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_reset_user_time` (`user_id`, `created_at`),
  CONSTRAINT `fk_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- statement_checks, one row per imported statement that prints its balances:
-- the statement's opening and closing balance, and the closing balance BizFlow
-- gets from that opening plus the rows it recorded (amounts and fees). They
-- match when every row was read and charged correctly. Balances keep three
-- decimals because Airtel prints them that way.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `statement_checks` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`           INT UNSIGNED NOT NULL,
  `provider`          VARCHAR(40)  NOT NULL,
  `period_label`      VARCHAR(60)  DEFAULT NULL,
  `rows_read`         INT UNSIGNED NOT NULL,
  `opening`           DECIMAL(14,3) NOT NULL,
  `statement_closing` DECIMAL(14,3) NOT NULL,
  `bizflow_closing`   DECIMAL(14,3) NOT NULL,
  `matches`           TINYINT(1)   NOT NULL,
  `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_check_user_time` (`user_id`, `created_at`),
  CONSTRAINT `fk_check_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- security_incidents, the breach register. An administrator records what
-- happened, what data was involved, what was done to stop it, and when the
-- Data Protection Commissioner and the affected traders were told. Rows are
-- never deleted, so the register shows every incident ever recorded.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `security_incidents` (
  `id`                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title`                    VARCHAR(160) NOT NULL,
  `what_happened`            TEXT NOT NULL,
  `discovered_at`            DATETIME NOT NULL,
  `data_involved`            VARCHAR(255) NOT NULL DEFAULT '', -- comma list of fixed keys
  `risk`                     ENUM('low','high','unknown') NOT NULL DEFAULT 'unknown',
  `actions_taken`            TEXT DEFAULT NULL,
  `trader_message`           TEXT DEFAULT NULL,                -- what affected traders are told
  `status`                   ENUM('open','contained','closed') NOT NULL DEFAULT 'open',
  `commissioner_notified_at` DATETIME DEFAULT NULL,
  `commissioner_reference`   VARCHAR(120) DEFAULT NULL,
  `traders_notified_at`      DATETIME DEFAULT NULL,
  `recorded_by`              INT UNSIGNED DEFAULT NULL,
  `created_at`               TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `closed_at`                DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_incident_status` (`status`, `discovered_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Which traders an incident affects, and when and how each one was told.
-- The trader sees the notice in BizFlow until they mark it as read.
CREATE TABLE IF NOT EXISTS `security_incident_traders` (
  `incident_id` INT UNSIGNED NOT NULL,
  `user_id`     INT UNSIGNED NOT NULL,
  `notified_at` DATETIME DEFAULT NULL,
  `channel`     ENUM('email','sms','in_app') DEFAULT NULL,
  `seen_at`     DATETIME DEFAULT NULL,
  PRIMARY KEY (`incident_id`, `user_id`),
  KEY `idx_incident_trader_user` (`user_id`, `notified_at`),
  CONSTRAINT `fk_incident_trader_incident` FOREIGN KEY (`incident_id`) REFERENCES `security_incidents` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_incident_trader_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
