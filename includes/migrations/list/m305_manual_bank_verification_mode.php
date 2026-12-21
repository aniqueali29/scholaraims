<?php

/** Let each institution choose immediate staff confirmation or bank reconciliation for manual bank evidence. */
return static function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM global_attendance_settings LIKE 'manual_bank_verification_mode'");
    if ($column && $column->num_rows === 0
        && !$conn->query("ALTER TABLE global_attendance_settings ADD manual_bank_verification_mode ENUM('direct','reconciliation') NOT NULL DEFAULT 'direct' AFTER admission_collect_student_invoices_enabled")) {
        throw new RuntimeException('m305 could not add the manual bank verification mode: ' . $conn->error);
    }
    return true;
};
