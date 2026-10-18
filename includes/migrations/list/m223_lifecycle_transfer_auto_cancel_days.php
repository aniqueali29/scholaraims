<?php

return function(mysqli $conn): bool {
    $exists = $conn->query("SHOW COLUMNS FROM `global_attendance_settings` LIKE 'lifecycle_transfer_auto_cancel_days'");
    if (!$exists) {
        throw new RuntimeException('m223 could not inspect the transfer auto-cancellation setting: ' . $conn->error);
    }
    if ($exists->num_rows === 0 && !$conn->query("ALTER TABLE `global_attendance_settings`
        ADD COLUMN `lifecycle_transfer_auto_cancel_days` SMALLINT UNSIGNED NOT NULL DEFAULT 0
        AFTER `small_payment_due_days`")) {
        throw new RuntimeException('m223 could not add the transfer auto-cancellation setting: ' . $conn->error);
    }
    return true;
};
