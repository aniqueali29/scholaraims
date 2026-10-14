<?php
/**
 * Migration m111: allow expired provisional admissions to retire unpaid invoices.
 */
return function(mysqli $conn): bool {
    $sql = "ALTER TABLE `fee_invoices`
        MODIFY COLUMN `status` ENUM('paid','partial','unpaid','overdue','cancelled') DEFAULT 'unpaid'";
    if (!$conn->query($sql)) {
        throw new RuntimeException('m111 failed adding the cancelled fee invoice status: ' . $conn->error);
    }
    return true;
};
