<?php
/**
 * Migration: m098_admission_form_voucher_payment_method
 *
 * Stores the collection method used when an admission form voucher is paid.
 */

return function(mysqli $conn): bool {
    $dbName = $conn->query("SELECT DATABASE()")->fetch_row()[0] ?? '';
    $stmt = $conn->prepare("
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'admission_form_vouchers' AND COLUMN_NAME = 'payment_method'
        LIMIT 1
    ");
    if (!$stmt) {
        error_log('Migration m098 Error preparing column check: ' . $conn->error);
        return false;
    }
    $stmt->bind_param('s', $dbName);
    $stmt->execute();
    $exists = (bool)$stmt->get_result()->fetch_row();
    $stmt->close();

    if ($exists) {
        return true;
    }

    if (!$conn->query("ALTER TABLE `admission_form_vouchers` ADD COLUMN `payment_method` VARCHAR(50) DEFAULT NULL AFTER `paid_amount`")) {
        error_log('Migration m098 Error adding payment_method to admission_form_vouchers: ' . $conn->error);
        return false;
    }

    return true;
};
