<?php
// Null keeps existing programs and groups active on upgrade.
return static function (mysqli $conn): bool {
    foreach (['departments', 'technologies'] as $table) {
        $columns = $conn->query("SHOW COLUMNS FROM `$table` LIKE 'archived_at'");
        if (!$columns || (!$columns->num_rows && !$conn->query(
            "ALTER TABLE `$table` ADD COLUMN archived_at DATETIME DEFAULT NULL AFTER id"
        ))) {
            return false;
        }
    }
    return true;
};
