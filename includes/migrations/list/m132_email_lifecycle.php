<?php

return function(mysqli $conn): bool {
    $addColumn = static function(string $table, string $name, string $definition) use ($conn): void {
        $check = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '" . $conn->real_escape_string($name) . "'");
        if (!$check) throw new RuntimeException("m132 failed checking {$table}.{$name}: " . $conn->error);
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE `{$table}` ADD COLUMN {$definition}")) {
            throw new RuntimeException("m132 failed adding {$table}.{$name}: " . $conn->error);
        }
    };

    foreach ([
        'channel' => "`channel` VARCHAR(30) NOT NULL DEFAULT 'GENERAL' AFTER `template_key`",
        'policy_version' => "`policy_version` VARCHAR(20) NOT NULL DEFAULT 'v1' AFTER `channel`",
        'business_type' => "`business_type` VARCHAR(64) DEFAULT NULL AFTER `policy_version`",
        'business_id' => "`business_id` VARCHAR(100) DEFAULT NULL AFTER `business_type`",
        'recipient_owner_type' => "`recipient_owner_type` VARCHAR(32) DEFAULT NULL AFTER `business_id`",
        'recipient_owner_id' => "`recipient_owner_id` BIGINT UNSIGNED DEFAULT NULL AFTER `recipient_owner_type`",
        'idempotency_key' => "`idempotency_key` VARCHAR(128) DEFAULT NULL AFTER `recipient_owner_id`",
        'expires_at' => "`expires_at` DATETIME DEFAULT NULL AFTER `scheduled_at`",
        'provider_message_id' => "`provider_message_id` VARCHAR(255) DEFAULT NULL AFTER `sent_at`",
        'accepted_at' => "`accepted_at` DATETIME DEFAULT NULL AFTER `provider_message_id`",
        'delivered_at' => "`delivered_at` DATETIME DEFAULT NULL AFTER `accepted_at`",
        'bounced_at' => "`bounced_at` DATETIME DEFAULT NULL AFTER `delivered_at`",
        'dead_letter_reason' => "`dead_letter_reason` VARCHAR(1000) DEFAULT NULL AFTER `bounced_at`",
    ] as $name => $definition) {
        $addColumn('email_queue', $name, $definition);
    }

    foreach ([
        'provider_status' => "`provider_status` VARCHAR(30) DEFAULT NULL AFTER `status`",
        'provider_message_id' => "`provider_message_id` VARCHAR(255) DEFAULT NULL AFTER `provider_status`",
        'delivered_at' => "`delivered_at` DATETIME DEFAULT NULL AFTER `sent_at`",
        'bounced_at' => "`bounced_at` DATETIME DEFAULT NULL AFTER `delivered_at`",
    ] as $name => $definition) {
        $addColumn('email_logs', $name, $definition);
    }

    $index = $conn->query("SHOW INDEX FROM `email_queue` WHERE Key_name = 'uq_email_queue_idempotency'");
    if ($index && $index->num_rows === 0
        && !$conn->query("ALTER TABLE `email_queue` ADD UNIQUE KEY `uq_email_queue_idempotency` (`institution_id`,`idempotency_key`)")) {
        throw new RuntimeException('m132 failed adding idempotency index: ' . $conn->error);
    }
    if ($index) $index->free();

    if (!$conn->query(
        "CREATE TABLE IF NOT EXISTS `email_delivery_attempts` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `message_id` CHAR(36) NOT NULL,
            `institution_id` INT NOT NULL,
            `attempt_no` SMALLINT UNSIGNED NOT NULL,
            `state` VARCHAR(30) NOT NULL,
            `response_code` VARCHAR(20) DEFAULT NULL,
            `provider_message_id` VARCHAR(255) DEFAULT NULL,
            `safe_error` VARCHAR(1000) DEFAULT NULL,
            `started_at` DATETIME NOT NULL,
            `completed_at` DATETIME DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_email_attempt` (`message_id`,`attempt_no`),
            KEY `idx_email_attempt_inst_started` (`institution_id`,`started_at`),
            CONSTRAINT `fk_email_attempt_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    )) {
        throw new RuntimeException('m132 failed creating email_delivery_attempts: ' . $conn->error);
    }

    if (!$conn->query(
        "CREATE TABLE IF NOT EXISTS `email_provider_events` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `provider` VARCHAR(30) NOT NULL,
            `provider_event_id` VARCHAR(100) NOT NULL,
            `message_id` CHAR(36) NOT NULL,
            `institution_id` INT NOT NULL,
            `event_type` VARCHAR(30) NOT NULL,
            `recipient` VARCHAR(254) NOT NULL,
            `reason` VARCHAR(1000) DEFAULT NULL,
            `payload_hash` CHAR(64) NOT NULL,
            `occurred_at` DATETIME NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_email_provider_event` (`provider`,`provider_event_id`),
            KEY `idx_email_event_message` (`message_id`,`occurred_at`),
            KEY `idx_email_event_inst_type` (`institution_id`,`event_type`,`occurred_at`),
            CONSTRAINT `fk_email_event_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    )) {
        throw new RuntimeException('m132 failed creating email_provider_events: ' . $conn->error);
    }

    return true;
};
