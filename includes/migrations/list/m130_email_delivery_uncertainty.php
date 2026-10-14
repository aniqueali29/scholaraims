<?php

return function(mysqli $conn): bool {
    $check = $conn->query("SHOW COLUMNS FROM `email_queue` LIKE 'delivery_started_at'");
    if (!$check) {
        throw new RuntimeException('m130 failed checking delivery_started_at: ' . $conn->error);
    }
    $exists = $check->num_rows > 0;
    $check->free();
    if (!$exists && !$conn->query(
        "ALTER TABLE `email_queue`
         ADD COLUMN `delivery_started_at` DATETIME DEFAULT NULL AFTER `lease_expires_at`"
    )) {
        throw new RuntimeException('m130 failed adding delivery_started_at: ' . $conn->error);
    }
    return true;
};
