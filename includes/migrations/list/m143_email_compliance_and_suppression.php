<?php

return function(mysqli $conn): bool {
    $addColumn = static function(string $table, string $name, string $definition) use ($conn): void {
        $check = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '" . $conn->real_escape_string($name) . "'");
        if (!$check) throw new RuntimeException("m143 failed checking {$table}.{$name}: " . $conn->error);
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE `{$table}` ADD COLUMN {$definition}")) {
            throw new RuntimeException("m143 failed adding {$table}.{$name}: " . $conn->error);
        }
    };

    $addColumn('email_queue', 'compliance_status', "`compliance_status` VARCHAR(30) DEFAULT NULL AFTER `dead_letter_reason`");
    $addColumn('email_queue', 'compliance_at', "`compliance_at` DATETIME DEFAULT NULL AFTER `compliance_status`");
    $addColumn('email_logs', 'compliance_status', "`compliance_status` VARCHAR(30) DEFAULT NULL AFTER `bounced_at`");
    $addColumn('email_logs', 'compliance_at', "`compliance_at` DATETIME DEFAULT NULL AFTER `compliance_status`");

    if (!$conn->query(
        "CREATE TABLE IF NOT EXISTS `email_suppressions` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT NOT NULL,
            `recipient` VARCHAR(254) NOT NULL,
            `reason` VARCHAR(50) NOT NULL,
            `source` VARCHAR(50) NOT NULL,
            `allow_essential` TINYINT(1) NOT NULL DEFAULT 0,
            `details` VARCHAR(500) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_email_suppression_recipient` (`institution_id`,`recipient`),
            KEY `idx_email_suppression_reason` (`institution_id`,`reason`,`updated_at`),
            CONSTRAINT `fk_email_suppression_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    )) {
        throw new RuntimeException('m143 failed creating email_suppressions: ' . $conn->error);
    }
    return true;
};
