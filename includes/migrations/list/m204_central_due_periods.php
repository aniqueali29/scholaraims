<?php
/**
 * Migration m204: Rolling due periods for small charges and manual/bulk invoices.
 */
return function(mysqli $conn): bool {
    $columns = [
        'small_payment_due_days' => 4,
        'invoice_due_days' => 10,
    ];

    foreach ($columns as $column => $default) {
        $check = $conn->query("SHOW COLUMNS FROM `global_attendance_settings` LIKE '{$column}'");
        if (!$check) {
            throw new RuntimeException("m204 could not inspect global_attendance_settings.{$column}: " . $conn->error);
        }
        if ($check->num_rows === 0) {
            if (!$conn->query("ALTER TABLE `global_attendance_settings` ADD COLUMN `{$column}` SMALLINT UNSIGNED NOT NULL DEFAULT {$default} AFTER `bulk_invoice_due_date`")) {
                throw new RuntimeException("m204 could not add global_attendance_settings.{$column}: " . $conn->error);
            }
            $source = $column === 'small_payment_due_days'
                ? 'admission_form_voucher_due_date'
                : 'COALESCE(bulk_invoice_due_date, one_off_invoice_due_date)';
            if (!$conn->query("UPDATE global_attendance_settings SET `{$column}` = LEAST(365, GREATEST(0, DATEDIFF({$source}, CURDATE()))) WHERE {$source} IS NOT NULL")) {
                throw new RuntimeException("m204 could not migrate global_attendance_settings.{$column}: " . $conn->error);
            }
        }
    }

    return true;
};
