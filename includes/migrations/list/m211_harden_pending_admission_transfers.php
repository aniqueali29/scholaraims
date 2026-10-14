<?php
/**
 * Reserve one pending transfer and destination roll per admission/institution.
 * Existing records are preserved; migration fails closed if conflicting legacy
 * pending requests require an operator decision.
 */

return function(mysqli $conn): bool {
    $columns = [
        'pending_admission_key' => "ALTER TABLE `student_transfer_requests`
            ADD COLUMN `pending_admission_key` INT GENERATED ALWAYS AS
            (CASE WHEN `status` = 'pending_payment' THEN `admission_id` ELSE NULL END) STORED",
        'pending_roll_key' => "ALTER TABLE `student_transfer_requests`
            ADD COLUMN `pending_roll_key` VARCHAR(50) GENERATED ALWAYS AS
            (CASE WHEN `status` = 'pending_payment' THEN NULLIF(TRIM(`new_roll_number`), '') ELSE NULL END) STORED",
    ];

    foreach ($columns as $name => $sql) {
        $safeName = $conn->real_escape_string($name);
        $exists = $conn->query("SHOW COLUMNS FROM `student_transfer_requests` LIKE '{$safeName}'");
        if (!$exists || $exists->num_rows === 0) {
            if (!$conn->query($sql)) return false;
        }
    }

    $indexes = [
        'uniq_str_pending_admission_any' => "ALTER TABLE `student_transfer_requests`
            ADD UNIQUE KEY `uniq_str_pending_admission_any` (`institution_id`, `pending_admission_key`)",
        'uniq_str_pending_roll' => "ALTER TABLE `student_transfer_requests`
            ADD UNIQUE KEY `uniq_str_pending_roll` (`institution_id`, `pending_roll_key`)",
        'uniq_str_invoice' => "ALTER TABLE `student_transfer_requests`
            ADD UNIQUE KEY `uniq_str_invoice` (`institution_id`, `invoice_id`)",
    ];

    foreach ($indexes as $name => $sql) {
        $safeName = $conn->real_escape_string($name);
        $exists = $conn->query("SHOW INDEX FROM `student_transfer_requests` WHERE Key_name = '{$safeName}'");
        if (!$exists || $exists->num_rows === 0) {
            if (!$conn->query($sql)) return false;
        }
    }

    return true;
};
