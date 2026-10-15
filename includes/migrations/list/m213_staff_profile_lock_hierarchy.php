<?php
/**
 * Add explicit, auditable staff-profile protection levels.
 * Existing accounts remain unlocked; role hierarchy is enforced in StaffService.
 */
return function(mysqli $conn): bool {
    $columns = [
        'profile_lock_level' => "ALTER TABLE `users` ADD COLUMN `profile_lock_level` ENUM('none','admin','super_admin') NOT NULL DEFAULT 'none' AFTER `profile_photo`",
        'profile_locked_by' => "ALTER TABLE `users` ADD COLUMN `profile_locked_by` INT NULL AFTER `profile_lock_level`",
        'profile_locked_at' => "ALTER TABLE `users` ADD COLUMN `profile_locked_at` DATETIME NULL AFTER `profile_locked_by`",
        'profile_lock_reason' => "ALTER TABLE `users` ADD COLUMN `profile_lock_reason` VARCHAR(255) NULL AFTER `profile_locked_at`",
    ];

    foreach ($columns as $name => $sql) {
        $safeName = $conn->real_escape_string($name);
        $exists = $conn->query("SHOW COLUMNS FROM `users` LIKE '{$safeName}'");
        if (!$exists || $exists->num_rows === 0) {
            if (!$conn->query($sql)) return false;
        }
    }

    return true;
};
