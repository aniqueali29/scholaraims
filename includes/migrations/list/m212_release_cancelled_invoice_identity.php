<?php
/**
 * Let a cancelled invoice retain its original title and due date without
 * blocking a replacement invoice for the same student.
 *
 * The generated date remains populated for every live financial state, so the
 * existing duplicate guard is preserved for unpaid, overdue, partial, paid,
 * and exempted invoices. Cancelled rows receive NULL, which MySQL/MariaDB
 * permits more than once in a unique index.
 */
return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM `fee_invoices` LIKE 'active_identity_due_date'");
    if (!$column) {
        return false;
    }
    if ($column->num_rows === 0 && !$conn->query("ALTER TABLE `fee_invoices`
        ADD COLUMN `active_identity_due_date` DATE GENERATED ALWAYS AS
        (CASE WHEN `status` = 'cancelled' THEN NULL ELSE `due_date` END) STORED
        AFTER `due_date`")) {
        return false;
    }

    $legacyIndex = $conn->query("SHOW INDEX FROM `fee_invoices` WHERE Key_name = 'unique_invoice'");
    if (!$legacyIndex) {
        return false;
    }
    if ($legacyIndex->num_rows > 0 && !$conn->query("ALTER TABLE `fee_invoices` DROP INDEX `unique_invoice`")) {
        return false;
    }

    $activeIndex = $conn->query("SHOW INDEX FROM `fee_invoices` WHERE Key_name = 'unique_active_invoice'");
    if (!$activeIndex) {
        return false;
    }
    if ($activeIndex->num_rows === 0 && !$conn->query("ALTER TABLE `fee_invoices`
        ADD UNIQUE KEY `unique_active_invoice`
        (`student_id`, `title`, `active_identity_due_date`, `institution_id`)")) {
        return false;
    }

    return true;
};
