<?php
/** Allow institutions to opt the Admission desk into standard student invoice collection. */
return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM `global_attendance_settings` LIKE 'admission_collect_student_invoices_enabled'");
    if (!$column) {
        error_log('m208 could not inspect admission_collect_student_invoices_enabled: ' . $conn->error);
        return false;
    }
    if ($column->num_rows === 0
        && !$conn->query("ALTER TABLE `global_attendance_settings` ADD COLUMN `admission_collect_student_invoices_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `admission_collect_shift_transfer_enabled`")) {
        error_log('m208 could not add admission_collect_student_invoices_enabled: ' . $conn->error);
        return false;
    }
    return true;
};
