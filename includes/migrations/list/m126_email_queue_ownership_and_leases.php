<?php

return function(mysqli $conn): bool {
    $addColumn = static function(string $name, string $definition) use ($conn): void {
        $check = $conn->query("SHOW COLUMNS FROM `email_queue` LIKE '" . $conn->real_escape_string($name) . "'");
        if (!$check) {
            throw new RuntimeException("m126 failed checking email_queue.{$name}: " . $conn->error);
        }
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE `email_queue` ADD COLUMN {$definition}")) {
            throw new RuntimeException("m126 failed adding email_queue.{$name}: " . $conn->error);
        }
    };

    $addColumn('message_id', "`message_id` CHAR(36) NULL AFTER `id`");
    $addColumn('claim_token', "`claim_token` CHAR(64) DEFAULT NULL AFTER `attempts`");
    $addColumn('lease_expires_at', "`lease_expires_at` DATETIME DEFAULT NULL AFTER `claim_token`");

    if (!$conn->query("UPDATE `email_queue` SET `message_id` = UUID() WHERE `message_id` IS NULL OR `message_id` = ''")) {
        throw new RuntimeException('m126 failed backfilling email message IDs: ' . $conn->error);
    }

    if (!$conn->query(
        "DELETE q FROM `email_queue` q
         LEFT JOIN `institutions` i ON i.id = q.institution_id
         WHERE q.institution_id IS NULL OR i.id IS NULL"
    )) {
        throw new RuntimeException('m126 failed removing orphaned queue rows: ' . $conn->error);
    }

    if (!$conn->query("ALTER TABLE `email_queue` MODIFY COLUMN `message_id` CHAR(36) NOT NULL, MODIFY COLUMN `institution_id` INT NOT NULL")) {
        throw new RuntimeException('m126 failed enforcing queue ownership: ' . $conn->error);
    }

    $messageIndex = $conn->query("SHOW INDEX FROM `email_queue` WHERE Key_name = 'uq_email_queue_message_id'");
    if ($messageIndex && $messageIndex->num_rows === 0
        && !$conn->query("ALTER TABLE `email_queue` ADD UNIQUE KEY `uq_email_queue_message_id` (`message_id`)")) {
        throw new RuntimeException('m126 failed adding message ID index: ' . $conn->error);
    }
    if ($messageIndex) $messageIndex->free();

    $leaseIndex = $conn->query("SHOW INDEX FROM `email_queue` WHERE Key_name = 'idx_email_queue_lease'");
    if ($leaseIndex && $leaseIndex->num_rows === 0
        && !$conn->query("ALTER TABLE `email_queue` ADD KEY `idx_email_queue_lease` (`status`, `lease_expires_at`)")) {
        throw new RuntimeException('m126 failed adding lease index: ' . $conn->error);
    }
    if ($leaseIndex) $leaseIndex->free();

    $foreignKey = $conn->query(
        "SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE()
           AND TABLE_NAME = 'email_queue'
           AND CONSTRAINT_NAME = 'fk_email_queue_institution'"
    );
    if ($foreignKey && $foreignKey->num_rows === 0
        && !$conn->query("ALTER TABLE `email_queue` ADD CONSTRAINT `fk_email_queue_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE")) {
        throw new RuntimeException('m126 failed adding queue institution foreign key: ' . $conn->error);
    }
    if ($foreignKey) $foreignKey->free();

    return true;
};
