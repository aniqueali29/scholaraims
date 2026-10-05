<?php

return function(mysqli $conn): bool {
    if (!$conn->query(
        "CREATE TABLE IF NOT EXISTS `email_worker_heartbeats` (
            `worker_key` VARCHAR(64) NOT NULL,
            `owner_token` CHAR(64) DEFAULT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'idle',
            `started_at` DATETIME DEFAULT NULL,
            `heartbeat_at` DATETIME NOT NULL,
            `last_finished_at` DATETIME DEFAULT NULL,
            `last_error` VARCHAR(1000) DEFAULT NULL,
            `processed_total` BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (`worker_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    )) {
        throw new RuntimeException('m128 failed creating email worker heartbeat storage: ' . $conn->error);
    }
    return true;
};
