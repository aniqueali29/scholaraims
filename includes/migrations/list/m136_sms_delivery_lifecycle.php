<?php

return function(mysqli $conn): bool {
    $table = $conn->query("SHOW TABLES LIKE 'sms_queue'");
    if (!$table) {
        throw new RuntimeException('m136 failed checking sms_queue: ' . $conn->error);
    }
    if ($table->num_rows === 0) {
        $table->free();
        return true;
    }
    $table->free();

    $addColumn = static function(string $name, string $definition) use ($conn): void {
        $escaped = $conn->real_escape_string($name);
        $check = $conn->query("SHOW COLUMNS FROM `sms_queue` LIKE '{$escaped}'");
        if (!$check) {
            throw new RuntimeException("m136 failed checking sms_queue.{$name}: " . $conn->error);
        }
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE `sms_queue` ADD COLUMN {$definition}")) {
            throw new RuntimeException("m136 failed adding sms_queue.{$name}: " . $conn->error);
        }
    };

    $addIndex = static function(string $name, string $definition) use ($conn): void {
        $escaped = $conn->real_escape_string($name);
        $check = $conn->query("SHOW INDEX FROM `sms_queue` WHERE Key_name = '{$escaped}'");
        if (!$check) {
            throw new RuntimeException("m136 failed checking index {$name}: " . $conn->error);
        }
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE `sms_queue` ADD {$definition}")) {
            throw new RuntimeException("m136 failed adding index {$name}: " . $conn->error);
        }
    };

    $addColumn('message_uuid', "`message_uuid` CHAR(36) NULL AFTER `id`");
    $addColumn('idempotency_key', "`idempotency_key` CHAR(64) DEFAULT NULL AFTER `message_uuid`");
    $addColumn('business_type', "`business_type` VARCHAR(50) DEFAULT NULL AFTER `source`");
    $addColumn('business_id', "`business_id` VARCHAR(100) DEFAULT NULL AFTER `business_type`");
    $addColumn('template_key', "`template_key` VARCHAR(100) DEFAULT NULL AFTER `business_id`");
    $addColumn('template_version', "`template_version` VARCHAR(32) DEFAULT NULL AFTER `template_key`");
    $addColumn('provider', "`provider` VARCHAR(32) DEFAULT NULL AFTER `status`");
    $addColumn('provider_message_id', "`provider_message_id` VARCHAR(191) DEFAULT NULL AFTER `provider`");
    $addColumn('safe_error_code', "`safe_error_code` VARCHAR(64) DEFAULT NULL AFTER `error_message`");
    $addColumn('scheduled_at', "`scheduled_at` DATETIME DEFAULT NULL AFTER `safe_error_code`");
    $addColumn('next_attempt_at', "`next_attempt_at` DATETIME DEFAULT NULL AFTER `scheduled_at`");
    $addColumn('claim_token', "`claim_token` CHAR(64) DEFAULT NULL AFTER `attempts`");
    $addColumn('claimed_at', "`claimed_at` DATETIME DEFAULT NULL AFTER `claim_token`");
    $addColumn('lease_expires_at', "`lease_expires_at` DATETIME DEFAULT NULL AFTER `claimed_at`");
    $addColumn('delivery_started_at', "`delivery_started_at` DATETIME DEFAULT NULL AFTER `lease_expires_at`");
    $addColumn('accepted_at', "`accepted_at` DATETIME DEFAULT NULL AFTER `processed_at`");
    $addColumn('delivered_at', "`delivered_at` DATETIME DEFAULT NULL AFTER `accepted_at`");
    $addColumn('failed_at', "`failed_at` DATETIME DEFAULT NULL AFTER `delivered_at`");
    $addColumn('canceled_at', "`canceled_at` DATETIME DEFAULT NULL AFTER `failed_at`");

    if (!$conn->query(
        "ALTER TABLE `sms_queue` MODIFY COLUMN `status`
         ENUM('pending','processing','provider_accepted','delivered','sent','retry','failed','dead_letter','uncertain','blocked','canceled')
         NOT NULL DEFAULT 'pending'"
    )) {
        throw new RuntimeException('m136 failed expanding SMS lifecycle states: ' . $conn->error);
    }

    if (!$conn->query("UPDATE `sms_queue` SET `message_uuid` = UUID() WHERE `message_uuid` IS NULL OR `message_uuid` = ''")) {
        throw new RuntimeException('m136 failed backfilling message UUIDs: ' . $conn->error);
    }
    if (!$conn->query("UPDATE `sms_queue` SET `scheduled_at` = `created_at` WHERE `scheduled_at` IS NULL")) {
        throw new RuntimeException('m136 failed backfilling schedule time: ' . $conn->error);
    }
    if (!$conn->query(
        "UPDATE `sms_queue`
         SET `safe_error_code` = COALESCE(`safe_error_code`, 'LEGACY_DELIVERY_UNVERIFIED')
         WHERE `status` = 'sent'"
    )) {
        throw new RuntimeException('m136 failed labeling legacy sent rows: ' . $conn->error);
    }
    $addIndex('uq_sms_queue_message_uuid', "UNIQUE KEY `uq_sms_queue_message_uuid` (`message_uuid`)");
    $addIndex('uq_sms_queue_idempotency', "UNIQUE KEY `uq_sms_queue_idempotency` (`institution_id`,`idempotency_key`)");
    $addIndex('idx_sms_queue_claim_due', "KEY `idx_sms_queue_claim_due` (`institution_id`,`status`,`next_attempt_at`,`scheduled_at`,`id`)");
    $addIndex('idx_sms_queue_lease', "KEY `idx_sms_queue_lease` (`status`,`lease_expires_at`)");
    $addIndex('idx_sms_queue_provider_id', "KEY `idx_sms_queue_provider_id` (`provider`,`provider_message_id`)");

    $orphanResult = $conn->query(
        "SELECT COUNT(*) AS total FROM `sms_queue` q
         LEFT JOIN `institutions` i ON i.id = q.institution_id
         WHERE i.id IS NULL"
    );
    if (!$orphanResult) {
        throw new RuntimeException('m136 failed checking SMS queue ownership: ' . $conn->error);
    }
    $orphanCount = (int)($orphanResult->fetch_assoc()['total'] ?? 0);
    $orphanResult->free();
    if ($orphanCount > 0) {
        throw new RuntimeException("m136 found {$orphanCount} orphaned SMS queue row(s); repair tenant ownership before retrying.");
    }

    $queueForeignKey = $conn->query(
        "SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE()
           AND TABLE_NAME = 'sms_queue'
           AND CONSTRAINT_NAME = 'fk_sms_queue_institution'"
    );
    if (!$queueForeignKey) {
        throw new RuntimeException('m136 failed checking SMS queue institution foreign key: ' . $conn->error);
    }
    $hasQueueForeignKey = $queueForeignKey->num_rows > 0;
    $queueForeignKey->free();
    if (!$hasQueueForeignKey && !$conn->query(
        "ALTER TABLE `sms_queue` ADD CONSTRAINT `fk_sms_queue_institution`
         FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE"
    )) {
        throw new RuntimeException('m136 failed adding SMS queue institution foreign key: ' . $conn->error);
    }

    if (!$conn->query(
        "CREATE TABLE IF NOT EXISTS `sms_delivery_events` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `institution_id` INT NOT NULL,
            `sms_queue_id` INT NOT NULL,
            `event_type` VARCHAR(40) NOT NULL,
            `provider_event_id` VARCHAR(191) DEFAULT NULL,
            `safe_code` VARCHAR(64) DEFAULT NULL,
            `safe_detail` VARCHAR(500) DEFAULT NULL,
            `occurred_at` DATETIME NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_sms_provider_event` (`provider_event_id`),
            KEY `idx_sms_events_queue` (`institution_id`,`sms_queue_id`,`occurred_at`),
            CONSTRAINT `fk_sms_event_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_sms_event_queue` FOREIGN KEY (`sms_queue_id`) REFERENCES `sms_queue` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    )) {
        throw new RuntimeException('m136 failed creating sms_delivery_events: ' . $conn->error);
    }

    if (!$conn->query(
        "CREATE TABLE IF NOT EXISTS `sms_worker_heartbeats` (
            `worker_key` VARCHAR(64) NOT NULL,
            `owner_token` CHAR(64) DEFAULT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'idle',
            `started_at` DATETIME DEFAULT NULL,
            `heartbeat_at` DATETIME NOT NULL,
            `last_finished_at` DATETIME DEFAULT NULL,
            `last_error` VARCHAR(500) DEFAULT NULL,
            `processed_total` BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (`worker_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    )) {
        throw new RuntimeException('m136 failed creating sms_worker_heartbeats: ' . $conn->error);
    }

    return true;
};
