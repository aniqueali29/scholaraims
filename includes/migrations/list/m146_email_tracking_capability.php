<?php

return function(mysqli $conn): bool {
    $add = static function(string $table, string $name, string $definition) use ($conn): void {
        $check = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '" . $conn->real_escape_string($name) . "'");
        if (!$check) throw new RuntimeException("m146 failed checking {$table}.{$name}: " . $conn->error);
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE `{$table}` ADD COLUMN {$definition}")) {
            throw new RuntimeException("m146 failed adding {$table}.{$name}: " . $conn->error);
        }
    };
    $add('email_queue', 'tracking_mode', "`tracking_mode` VARCHAR(20) NOT NULL DEFAULT 'unknown' AFTER `provider_message_id`");
    $add('email_queue', 'final_confirmation_due_at', "`final_confirmation_due_at` DATETIME NULL AFTER `tracking_mode`");
    $add('email_logs', 'tracking_mode', "`tracking_mode` VARCHAR(20) NOT NULL DEFAULT 'unknown' AFTER `provider_message_id`");

    $index = $conn->query("SHOW INDEX FROM email_queue WHERE Key_name='idx_email_queue_tracking_due'");
    if (!$index) throw new RuntimeException('m146 failed checking tracking index: ' . $conn->error);
    $exists = $index->num_rows > 0;
    $index->free();
    if (!$exists && !$conn->query(
        'ALTER TABLE email_queue ADD KEY idx_email_queue_tracking_due (status,tracking_mode,final_confirmation_due_at)'
    )) throw new RuntimeException('m146 failed adding tracking index: ' . $conn->error);
    if (!$conn->query(
        "UPDATE email_queue
         SET tracking_mode = 'legacy',
             final_confirmation_due_at = DATE_ADD(COALESCE(accepted_at, sent_at, updated_at), INTERVAL 72 HOUR)
         WHERE status = 'provider_accepted' AND tracking_mode = 'unknown'"
    )) throw new RuntimeException('m146 failed scheduling legacy accepted email review: ' . $conn->error);
    return true;
};
