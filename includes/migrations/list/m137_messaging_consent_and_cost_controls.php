<?php

return function(mysqli $conn): bool {
    $addColumn = static function(string $table, string $name, string $definition) use ($conn): void {
        $tableEsc = str_replace('`', '', $table);
        $nameEsc = $conn->real_escape_string($name);
        $check = $conn->query("SHOW COLUMNS FROM `{$tableEsc}` LIKE '{$nameEsc}'");
        if (!$check) throw new RuntimeException("m137 failed checking {$tableEsc}.{$name}: " . $conn->error);
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE `{$tableEsc}` ADD COLUMN {$definition}")) {
            throw new RuntimeException("m137 failed adding {$tableEsc}.{$name}: " . $conn->error);
        }
    };

    $addColumn('global_attendance_settings', 'sms_require_consent', "`sms_require_consent` TINYINT(1) NOT NULL DEFAULT 0 AFTER `sms_batch_delay`");
    $addColumn('global_attendance_settings', 'sms_daily_segment_limit', "`sms_daily_segment_limit` INT UNSIGNED NOT NULL DEFAULT 10000 AFTER `sms_require_consent`");
    $addColumn('global_attendance_settings', 'sms_max_segments_per_message', "`sms_max_segments_per_message` SMALLINT UNSIGNED NOT NULL DEFAULT 6 AFTER `sms_daily_segment_limit`");
    $addColumn('sms_queue', 'segment_count', "`segment_count` SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER `message`");
    $addColumn('sms_queue', 'consent_basis', "`consent_basis` VARCHAR(32) DEFAULT NULL AFTER `segment_count`");
    $addColumn('sms_queue', 'content_redacted_at', "`content_redacted_at` DATETIME DEFAULT NULL AFTER `canceled_at`");

    $tables = [
        "CREATE TABLE IF NOT EXISTS `messaging_consents` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT NOT NULL,
            `phone_number` VARCHAR(16) NOT NULL,
            `channel` ENUM('sms','whatsapp') NOT NULL,
            `status` ENUM('granted','denied','revoked') NOT NULL,
            `legal_basis` VARCHAR(32) NOT NULL DEFAULT 'consent',
            `source` VARCHAR(50) NOT NULL DEFAULT 'manual',
            `actor_email` VARCHAR(255) DEFAULT NULL,
            `granted_at` DATETIME DEFAULT NULL,
            `revoked_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_messaging_consent_recipient` (`institution_id`,`phone_number`,`channel`),
            KEY `idx_messaging_consent_status` (`institution_id`,`channel`,`status`),
            CONSTRAINT `fk_messaging_consent_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `messaging_suppressions` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT NOT NULL,
            `phone_number` VARCHAR(16) NOT NULL,
            `channel` ENUM('sms','whatsapp') NOT NULL,
            `reason` VARCHAR(100) NOT NULL,
            `source` VARCHAR(50) NOT NULL DEFAULT 'manual',
            `actor_email` VARCHAR(255) DEFAULT NULL,
            `expires_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_messaging_suppression_recipient` (`institution_id`,`phone_number`,`channel`),
            KEY `idx_messaging_suppression_active` (`institution_id`,`channel`,`expires_at`),
            CONSTRAINT `fk_messaging_suppression_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `messaging_daily_usage` (
            `institution_id` INT NOT NULL,
            `usage_date` DATE NOT NULL,
            `channel` ENUM('sms','whatsapp') NOT NULL,
            `segments_used` INT UNSIGNED NOT NULL DEFAULT 0,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`institution_id`,`usage_date`,`channel`),
            CONSTRAINT `fk_messaging_usage_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach ($tables as $sql) {
        if (!$conn->query($sql)) throw new RuntimeException('m137 failed creating messaging policy table: ' . $conn->error);
    }
    return true;
};
