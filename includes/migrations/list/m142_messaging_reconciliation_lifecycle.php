<?php

return function(mysqli $conn): bool {
    $table = $conn->query("SHOW TABLES LIKE 'sms_queue'");
    if (!$table) throw new RuntimeException('m142 failed checking sms_queue: ' . $conn->error);
    if ($table->num_rows === 0) {
        $table->free();
        return true;
    }
    $table->free();

    $addColumn = static function(string $name, string $definition) use ($conn): void {
        $escaped = $conn->real_escape_string($name);
        $check = $conn->query("SHOW COLUMNS FROM sms_queue LIKE '{$escaped}'");
        if (!$check) throw new RuntimeException("m142 failed checking sms_queue.{$name}: " . $conn->error);
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE sms_queue ADD COLUMN {$definition}")) {
            throw new RuntimeException("m142 failed adding sms_queue.{$name}: " . $conn->error);
        }
    };

    $addColumn('reconciliation_attempts', '`reconciliation_attempts` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `provider_message_id`');
    $addColumn('reconciliation_last_at', '`reconciliation_last_at` DATETIME NULL AFTER `reconciliation_attempts`');
    $addColumn('reconciliation_next_at', '`reconciliation_next_at` DATETIME NULL AFTER `reconciliation_last_at`');
    $addColumn('provider_last_status', '`provider_last_status` VARCHAR(64) NULL AFTER `reconciliation_next_at`');
    $addColumn('provider_last_status_at', '`provider_last_status_at` DATETIME NULL AFTER `provider_last_status`');

    $index = $conn->query("SHOW INDEX FROM sms_queue WHERE Key_name='idx_sms_queue_reconcile_due'");
    if (!$index) throw new RuntimeException('m142 failed checking reconciliation index: ' . $conn->error);
    $hasIndex = $index->num_rows > 0;
    $index->free();
    if (!$hasIndex && !$conn->query(
        'ALTER TABLE sms_queue ADD KEY idx_sms_queue_reconcile_due
         (institution_id,status,reconciliation_next_at,accepted_at,id)'
    )) {
        throw new RuntimeException('m142 failed adding reconciliation index: ' . $conn->error);
    }

    if (!$conn->query(
        "UPDATE sms_queue
         SET reconciliation_next_at = COALESCE(processed_at, accepted_at, created_at)
         WHERE status='provider_accepted' AND reconciliation_next_at IS NULL"
    )) {
        throw new RuntimeException('m142 failed scheduling accepted legacy rows: ' . $conn->error);
    }
    return true;
};
