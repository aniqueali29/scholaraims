<?php

return function(mysqli $conn): bool {
    $columns = [
        'last_retention_at' => "`last_retention_at` DATETIME DEFAULT NULL AFTER `last_finished_at`",
        'retention_rows_total' => "`retention_rows_total` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `processed_total`",
    ];
    foreach ($columns as $name => $definition) {
        $check = $conn->query("SHOW COLUMNS FROM `email_worker_heartbeats` LIKE '" . $conn->real_escape_string($name) . "'");
        if (!$check) throw new RuntimeException('m129 failed checking ' . $name . ': ' . $conn->error);
        $exists = $check->num_rows > 0;
        $check->free();
        if (!$exists && !$conn->query("ALTER TABLE `email_worker_heartbeats` ADD COLUMN {$definition}")) {
            throw new RuntimeException('m129 failed adding ' . $name . ': ' . $conn->error);
        }
    }
    return true;
};
