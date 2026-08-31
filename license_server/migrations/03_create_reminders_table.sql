-- Migration 03: Create License Reminders table
CREATE TABLE IF NOT EXISTS `license_reminders` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `license_type` ENUM('portal', 'addon') NOT NULL,
    `license_id` INT UNSIGNED NOT NULL,
    `reminder_days` INT NOT NULL,
    `sent_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_reminder` (`license_type`, `license_id`, `reminder_days`),
    KEY `idx_license_type_id` (`license_type`, `license_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
