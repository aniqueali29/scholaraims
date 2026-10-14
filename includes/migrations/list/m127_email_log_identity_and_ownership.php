<?php

return function(mysqli $conn): bool {
    $messageId = $conn->query("SHOW COLUMNS FROM `email_logs` LIKE 'message_id'");
    if (!$messageId) {
        throw new RuntimeException('m127 failed checking email_logs.message_id: ' . $conn->error);
    }
    if ($messageId->num_rows === 0
        && !$conn->query("ALTER TABLE `email_logs` ADD COLUMN `message_id` CHAR(36) NULL AFTER `id`")) {
        throw new RuntimeException('m127 failed adding email_logs.message_id: ' . $conn->error);
    }
    $messageId->free();

    if (!$conn->query("UPDATE `email_logs` SET `message_id` = UUID() WHERE `message_id` IS NULL OR `message_id` = ''")) {
        throw new RuntimeException('m127 failed backfilling email log message IDs: ' . $conn->error);
    }
    if (!$conn->query(
        "DELETE l FROM `email_logs` l
         LEFT JOIN `institutions` i ON i.id = l.institution_id
         WHERE l.institution_id IS NULL OR i.id IS NULL"
    )) {
        throw new RuntimeException('m127 failed removing unowned email logs: ' . $conn->error);
    }
    if (!$conn->query("ALTER TABLE `email_logs` MODIFY COLUMN `message_id` CHAR(36) NOT NULL, MODIFY COLUMN `institution_id` INT NOT NULL")) {
        throw new RuntimeException('m127 failed enforcing email log ownership: ' . $conn->error);
    }

    $index = $conn->query("SHOW INDEX FROM `email_logs` WHERE Key_name = 'idx_email_logs_message_id'");
    if ($index && $index->num_rows === 0
        && !$conn->query("ALTER TABLE `email_logs` ADD KEY `idx_email_logs_message_id` (`message_id`, `created_at`)")) {
        throw new RuntimeException('m127 failed adding email log message index: ' . $conn->error);
    }
    if ($index) $index->free();

    $foreignKey = $conn->query(
        "SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE()
           AND TABLE_NAME = 'email_logs'
           AND CONSTRAINT_NAME = 'fk_email_logs_institution'"
    );
    if ($foreignKey && $foreignKey->num_rows === 0
        && !$conn->query("ALTER TABLE `email_logs` ADD CONSTRAINT `fk_email_logs_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE")) {
        throw new RuntimeException('m127 failed adding email log institution foreign key: ' . $conn->error);
    }
    if ($foreignKey) $foreignKey->free();

    return true;
};
