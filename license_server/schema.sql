-- ============================================================================
-- Scholar Aims — License Server Database Schema
-- Database: sharelimitless  (as referenced in config.php — rename if you want)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `licenses` (
    `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    -- Admin-issued licensing (licenses.php / api/verify-license.php)
    `license_key`      VARCHAR(64)  NULL,
    `email`             VARCHAR(191) NULL,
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
    `ip_address`        VARCHAR(45)  NULL,
    `activation_date`   DATETIME     NULL,
    `last_check`        DATETIME     NULL,
    `created_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY `uniq_license_key` (`license_key`),
    UNIQUE KEY `uniq_purchase_code` (`purchase_code`),
    KEY `idx_email` (`email`),
    KEY `idx_envato_username` (`envato_username`),
    KEY `idx_domain` (`domain`),
    KEY `idx_status` (`status`),
    KEY `idx_is_flagged` (`is_flagged`),
    KEY `idx_last_check` (`last_check`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `admins` (
    `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `email`            VARCHAR(191) NOT NULL,
    `password_hash`    VARCHAR(255) NOT NULL,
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
