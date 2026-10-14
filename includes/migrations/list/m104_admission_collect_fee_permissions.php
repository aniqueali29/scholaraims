<?php
/**
 * Migration: m104_admission_collect_fee_permissions
 * Adds Finance Settings switches for Admission desk fee collection scope.
 */

return function(mysqli $conn): bool {
    $dbName = $conn->query("SELECT DATABASE()")->fetch_row()[0] ?? '';

    $columns = [
        'admission_collect_form_vouchers_enabled' => "ALTER TABLE `global_attendance_settings` ADD COLUMN `admission_collect_form_vouchers_enabled` TINYINT(1) NOT NULL DEFAULT 1 AFTER `late_fee_apply_on_print`",
        'admission_collect_shift_transfer_enabled' => "ALTER TABLE `global_attendance_settings` ADD COLUMN `admission_collect_shift_transfer_enabled` TINYINT(1) NOT NULL DEFAULT 1 AFTER `admission_collect_form_vouchers_enabled`",
    ];

    foreach ($columns as $column => $alterSql) {
        $stmt = $conn->prepare("
            SELECT 1
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'global_attendance_settings' AND COLUMN_NAME = ?
            LIMIT 1
        ");
        if (!$stmt) {
            error_log("Migration m104 Error preparing column check for {$column}: " . $conn->error);
            return false;
        }
        $stmt->bind_param('ss', $dbName, $column);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();

        if (!$exists && !$conn->query($alterSql)) {
            error_log("Migration m104 Error adding {$column}: " . $conn->error);
            return false;
        }
    }

    return true;
};
