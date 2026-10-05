CREATE TABLE IF NOT EXISTS `addon_licenses` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `license_key` VARCHAR(96) NOT NULL,
    `addon_slug` VARCHAR(64) NOT NULL,
    `customer_email` VARCHAR(191) NULL,
    `status` VARCHAR(16) NOT NULL DEFAULT 'active',
    `expires_at` DATETIME NULL,
    `domain` VARCHAR(255) NULL,
    `app_instance_id` CHAR(64) NULL,
    `activation_token` VARCHAR(255) NULL,
    `institution_id` INT UNSIGNED NULL,
    `activation_date` DATETIME NULL,
    `last_check` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_addon_license_key` (`license_key`),
    KEY `idx_addon_status` (`addon_slug`, `status`),
    KEY `idx_addon_instance` (`app_instance_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
