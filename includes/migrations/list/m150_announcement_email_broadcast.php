<?php

return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM announcement_broadcast_jobs LIKE 'send_email'");
    if (!$column) throw new RuntimeException('m150 failed checking announcement broadcast email support: ' . $conn->error);
    if ($column->num_rows === 0 && !$conn->query("ALTER TABLE announcement_broadcast_jobs ADD COLUMN send_email TINYINT(1) NOT NULL DEFAULT 0 AFTER messaging_mode")) {
        throw new RuntimeException('m150 failed adding announcement email support: ' . $conn->error);
    }

    if (!$conn->query("ALTER TABLE announcement_broadcast_jobs MODIFY messaging_mode ENUM('sms','whatsapp') NULL")) {
        throw new RuntimeException('m150 failed making the phone channel optional: ' . $conn->error);
    }

    $index = $conn->query("SHOW INDEX FROM announcement_broadcast_jobs WHERE Key_name='uq_announcement_broadcast'");
    if (!$index) throw new RuntimeException('m150 failed checking the announcement broadcast key: ' . $conn->error);
    if ($index->num_rows > 0 && !$conn->query('ALTER TABLE announcement_broadcast_jobs DROP INDEX uq_announcement_broadcast')) {
        throw new RuntimeException('m150 failed replacing the announcement broadcast key: ' . $conn->error);
    }
    if (!$conn->query('ALTER TABLE announcement_broadcast_jobs ADD UNIQUE KEY uq_announcement_broadcast (institution_id, announcement_id)')) {
        throw new RuntimeException('m150 failed creating the announcement broadcast key: ' . $conn->error);
    }
    return true;
};
