-- ============================================================================
-- Scholar Aims — License Server Database Schema
-- Database: sharelimitless  (as referenced in config.php — rename if you want)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `licenses` (
    `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    -- Admin-issued licensing (licenses.php / api/verify-license.php)
    `license_key`      VARCHAR(64)  NULL,
    `email`             VARCHAR(191) NULL,
    `institution_name`  VARCHAR(191) NULL,
    `license_type`      VARCHAR(32)  NULL DEFAULT 'single',   -- single | extended | developer
    `expires`           VARCHAR(32)  NULL DEFAULT 'lifetime', -- lifetime | 1 year | 6 months

    -- Legacy Envato-style licensing (api/activate.php / api/verify.php)
    `purchase_code`     VARCHAR(64)  NULL,
    `envato_username`   VARCHAR(191) NULL,

    -- Shared fields
    `status`            VARCHAR(16)  NOT NULL DEFAULT 'active', -- active | blocked
    `is_flagged`        TINYINT(1)   NOT NULL DEFAULT 0,
    `collision_count`   INT UNSIGNED NOT NULL DEFAULT 0,
    `domain`            VARCHAR(255) NULL,
    `instance_id`       CHAR(64)     NULL,
    `activation_token`  VARCHAR(255) NULL,
    `ip_address`        VARCHAR(45)  NULL,
    `activation_date`   DATETIME     NULL,
    `last_check`        DATETIME     NULL,
    `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY `uniq_license_key` (`license_key`),
    UNIQUE KEY `uniq_purchase_code` (`purchase_code`),
    KEY `idx_email` (`email`),
    KEY `idx_envato_username` (`envato_username`),
    KEY `idx_domain` (`domain`),
    KEY `idx_instance_id` (`instance_id`),
    KEY `idx_status` (`status`),
    KEY `idx_is_flagged` (`is_flagged`),
    KEY `idx_last_check` (`last_check`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `addon_licenses` (
    `id`                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `license_key`         VARCHAR(96) NOT NULL,
    `addon_slug`          VARCHAR(64) NOT NULL,
    `customer_email`      VARCHAR(191) NULL,
    `status`              VARCHAR(16) NOT NULL DEFAULT 'active',
    `expires_at`          DATETIME NULL,
    `domain`              VARCHAR(255) NULL,
    `app_instance_id`     CHAR(64) NULL,
    `activation_token`    VARCHAR(255) NULL,
    `institution_id`      INT UNSIGNED NULL,
    `activation_date`     DATETIME NULL,
    `last_check`        DATETIME     NULL,
    `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY `uniq_addon_key` (`license_key`),
    KEY `idx_addon_slug` (`addon_slug`),
    KEY `idx_addon_customer` (`customer_email`),
    KEY `idx_addon_domain` (`domain`),
    KEY `idx_addon_instance` (`app_instance_id`),
    KEY `idx_addon_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `addons` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug` VARCHAR(64) NOT NULL,
    `name` VARCHAR(128) NOT NULL,
    `description` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_addon_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `license_reminders` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `license_type` ENUM('portal', 'addon') NOT NULL,
    `license_id` INT UNSIGNED NOT NULL,
    `reminder_days` INT NOT NULL,
    `expiry_date` DATE NOT NULL,
    `sent_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_reminder` (`license_type`, `license_id`, `reminder_days`, `expiry_date`),
    KEY `idx_license_type_id` (`license_type`, `license_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `license_email_outbox` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `message_id` CHAR(36) NOT NULL,
    `message_type` VARCHAR(48) NOT NULL,
    `license_type` ENUM('portal', 'addon') NOT NULL,
    `license_id` INT UNSIGNED NOT NULL,
    `reminder_days` INT NULL,
    `expiry_date` DATE NULL,
    `recipient` VARCHAR(191) NOT NULL,
    `subject` VARCHAR(255) NOT NULL,
    `payload_ciphertext` MEDIUMTEXT NOT NULL,
    `idempotency_key` VARCHAR(191) NOT NULL,
    `status` VARCHAR(24) NOT NULL DEFAULT 'pending',
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `scheduled_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `claim_token` CHAR(64) NULL,
    `lease_expires_at` DATETIME NULL,
    `delivery_started_at` DATETIME NULL,
    `provider_message_id` VARCHAR(255) NULL,
    `last_error` VARCHAR(500) NULL,
    `accepted_at` DATETIME NULL,
    `delivered_at` DATETIME NULL,
    `bounced_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_license_mail_message` (`message_id`),
    UNIQUE KEY `uniq_license_mail_idempotency` (`idempotency_key`),
    KEY `idx_license_mail_due` (`status`, `scheduled_at`),
    KEY `idx_license_mail_lease` (`status`, `lease_expires_at`),
    KEY `idx_license_mail_owner` (`license_type`, `license_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `license_email_provider_events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `provider` VARCHAR(24) NOT NULL,
    `provider_event_id` VARCHAR(100) NOT NULL,
    `message_id` CHAR(36) NOT NULL,
    `event_type` VARCHAR(32) NOT NULL,
    `recipient` VARCHAR(191) NOT NULL,
    `provider_message_id` VARCHAR(255) NULL,
    `payload_hash` CHAR(64) NOT NULL,
    `occurred_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_license_provider_event` (`provider`, `provider_event_id`),
    KEY `idx_license_event_message` (`message_id`, `occurred_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `admins` (
    `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `email`            VARCHAR(191) NOT NULL,
    `password_hash`    VARCHAR(255) NOT NULL,
    `role`             VARCHAR(16)  NOT NULL DEFAULT 'owner',
    `two_factor_secret` TEXT NULL,
    `two_factor_recovery_codes` TEXT NULL,
    `two_factor_enabled` TINYINT(1) NOT NULL DEFAULT 0,
    `two_factor_confirmed_at` DATETIME NULL,
    `is_active`        TINYINT(1)   NOT NULL DEFAULT 1,
    `created_at`       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_login`       DATETIME     NULL,

    UNIQUE KEY `uniq_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `admin_activity_log` (
    `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `admin_id`         INT UNSIGNED NULL,
    `admin_email`      VARCHAR(191) NULL,
    `action`           VARCHAR(64)  NOT NULL,
    `details`          VARCHAR(255) NULL,
    `ip_address`       VARCHAR(45)  NULL,
    `created_at`       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    KEY `idx_admin_id` (`admin_id`),
    KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `api_logs` (
    `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ip_address`     VARCHAR(45) NOT NULL,
    `endpoint`       VARCHAR(32) NOT NULL,  -- login | activate | verify
    `request_time`   TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,

    KEY `idx_ip_endpoint_time` (`ip_address`, `endpoint`, `request_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `license_rate_limits` (
    `bucket_key`        CHAR(64)     NOT NULL PRIMARY KEY,
    `endpoint`          VARCHAR(64)  NOT NULL,
    `window_started_at` DATETIME     NOT NULL,
    `attempt_count`     INT UNSIGNED NOT NULL DEFAULT 0,
    `updated_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    KEY `idx_updated_at` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `license_server_settings` (
    `setting_key` VARCHAR(64) NOT NULL PRIMARY KEY,
    `setting_value` VARCHAR(255) NOT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `license_server_settings` (`setting_key`, `setting_value`) VALUES ('require_two_factor', '0');

-- ----------------------------------------------------------------------------
-- Optional: housekeeping event to auto-prune old rate-limit logs so the table
-- doesn't grow forever. Requires the MySQL/MariaDB event scheduler to be ON
-- (SET GLOBAL event_scheduler = ON;). Safe to skip if you'd rather prune
-- manually or via a cron job.
-- ----------------------------------------------------------------------------
-- CREATE EVENT IF NOT EXISTS `purge_old_api_logs`
-- ON SCHEDULE EVERY 1 DAY
-- DO
--   DELETE FROM `api_logs` WHERE `request_time` < (NOW() - INTERVAL 7 DAY);
