<?php

return function(mysqli $conn): bool {
    $columns = [
        'recipient_user_id' => 'INT NULL AFTER student_id',
        'recipient_name_snapshot' => 'VARCHAR(150) NULL AFTER recipient_user_id',
    ];

    foreach ($columns as $name => $definition) {
        $result = $conn->query("SHOW COLUMNS FROM sms_queue LIKE '" . $conn->real_escape_string($name) . "'");
        if (!$result) throw new RuntimeException("m148 failed checking sms_queue.{$name}: " . $conn->error);
        $exists = $result->num_rows > 0;
        $result->free();
        if (!$exists && !$conn->query("ALTER TABLE sms_queue ADD COLUMN {$name} {$definition}")) {
            throw new RuntimeException("m148 failed adding sms_queue.{$name}: " . $conn->error);
        }
    }

    $index = $conn->query("SHOW INDEX FROM sms_queue WHERE Key_name='idx_sms_queue_recipient_user'");
    if (!$index) throw new RuntimeException('m148 failed checking recipient user index: ' . $conn->error);
    $hasIndex = $index->num_rows > 0;
    $index->free();
    if (!$hasIndex && !$conn->query('ALTER TABLE sms_queue ADD KEY idx_sms_queue_recipient_user (institution_id, recipient_user_id, id)')) {
        throw new RuntimeException('m148 failed adding recipient user index: ' . $conn->error);
    }
    return true;
};
