<?php
/** Store a distinct collection remark for admission form voucher payments. */
return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM `admission_form_vouchers` LIKE 'payment_notes'");
    if (!$column) {
        error_log('m207 could not inspect admission_form_vouchers.payment_notes: ' . $conn->error);
        return false;
    }
    if ($column->num_rows === 0
        && !$conn->query("ALTER TABLE `admission_form_vouchers` ADD COLUMN `payment_notes` VARCHAR(500) NULL DEFAULT NULL AFTER `payment_method`")) {
        error_log('m207 could not add admission_form_vouchers.payment_notes: ' . $conn->error);
        return false;
    }
    return true;
};
