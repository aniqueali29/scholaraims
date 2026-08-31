-- Idempotent migration: owner-controlled enforcement policy for administrator 2FA.
CREATE TABLE IF NOT EXISTS `license_server_settings` (
    `setting_key` VARCHAR(64) NOT NULL PRIMARY KEY,
    `setting_value` VARCHAR(255) NOT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `license_server_settings` (`setting_key`, `setting_value`) VALUES ('require_two_factor', '0');
