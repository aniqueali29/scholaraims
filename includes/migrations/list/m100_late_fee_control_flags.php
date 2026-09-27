<?php
/**
 * Migration: m100_late_fee_control_flags
 * Adds explicit controls for late fee policy enablement and print-time auto application.
 */

return function(mysqli $conn): bool {
    $dbName = $conn->query("SELECT DATABASE()")->fetch_row()[0] ?? '';

    $columns = [
        'late_fee_enabled' => "ALTER TABLE `global_attendance_settings` ADD COLUMN `late_fee_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `late_fee_grace_days`",
        'late_fee_apply_on_print' => "ALTER TABLE `global_attendance_settings` ADD COLUMN `late_fee_apply_on_print` TINYINT(1) NOT NULL DEFAULT 0 AFTER `late_fee_enabled`",
    ];

    foreach ($columns as $column => $alterSql) {
        $stmt = $conn->prepare("
            SELECT 1
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'global_attendance_settings' AND COLUMN_NAME = ?
            LIMIT 1
        ");
        if (!$stmt) {
            error_log("Migration m100 Error preparing column check for {$column}: " . $conn->error);
            return false;
        }
        $stmt->bind_param('ss', $dbName, $column);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();

        if (!$exists && !$conn->query($alterSql)) {
            error_log("Migration m100 Error adding {$column}: " . $conn->error);
            return false;
        }
    }

    return true;
};
