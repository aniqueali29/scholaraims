<?php
/**
 * Migration m191: stable package-contract ownership for invoice line items.
 *
 * A historical voucher may contain charges from more than one assigned package.
 * Keeping the assignment on each line preserves the original voucher/payment
 * while allowing contract balances to be calculated without guessing.
 */
return function(mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM `fee_invoice_items` LIKE 'fee_assignment_id'");
    if (!$column) {
        throw new RuntimeException('m191 could not inspect fee_invoice_items: ' . $conn->error);
    }
    if ($column->num_rows === 0 && !$conn->query(
        "ALTER TABLE `fee_invoice_items`
         ADD COLUMN `fee_assignment_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `fee_plan_item_id`"
    )) {
        throw new RuntimeException('m191 could not add fee_invoice_items.fee_assignment_id: ' . $conn->error);
    }

    $index = $conn->query("SHOW INDEX FROM `fee_invoice_items` WHERE Key_name = 'idx_fee_item_assignment'");
    if (!$index) {
        throw new RuntimeException('m191 could not inspect the item assignment index: ' . $conn->error);
    }
    if ($index->num_rows === 0 && !$conn->query(
        "ALTER TABLE `fee_invoice_items`
         ADD KEY `idx_fee_item_assignment` (`institution_id`,`fee_assignment_id`,`invoice_id`)"
    )) {
        throw new RuntimeException('m191 could not add the item assignment index: ' . $conn->error);
    }

    return true;
};
