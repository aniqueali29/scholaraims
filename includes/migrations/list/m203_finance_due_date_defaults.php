<?php
/**
 * Migration m203: Institution-scoped default due dates for finance workflows.
 */
return function(mysqli $conn): bool {
    $columns = [
        'admission_form_voucher_due_date',
        'admission_package_due_date',
        'tuition_first_due_date',
        'shift_transfer_due_date',
        'technology_transfer_due_date',
        'one_off_invoice_due_date',
        'bulk_invoice_due_date',
    ];

    foreach ($columns as $column) {
        $check = $conn->query("SHOW COLUMNS FROM `global_attendance_settings` LIKE '{$column}'");
        if (!$check) {
            throw new RuntimeException("m203 could not inspect global_attendance_settings.{$column}: " . $conn->error);
        }
        if ($check->num_rows === 0
            && !$conn->query("ALTER TABLE `global_attendance_settings` ADD COLUMN `{$column}` DATE NULL DEFAULT NULL AFTER `provisional_seat_hold_hours`")) {
            throw new RuntimeException("m203 could not add global_attendance_settings.{$column}: " . $conn->error);
        }
    }

    return true;
};
