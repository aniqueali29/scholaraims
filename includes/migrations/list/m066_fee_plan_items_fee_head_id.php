<?php
/**
 * Migration: m066_fee_plan_items_fee_head_id
 * Optionally links fee plan line items to the institution's master fee_heads catalog.
 */
return function(mysqli $conn): bool {
    $queries = [
        "ALTER TABLE `fee_plan_items` ADD COLUMN IF NOT EXISTS `fee_head_id` INT(11) NULL AFTER `plan_id`",
        "ALTER TABLE `fee_plan_items` ADD KEY IF NOT EXISTS `idx_fee_plan_items_fee_head_id` (`fee_head_id`)",
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            // Check if error is harmless (e.g. duplicate key if IF NOT EXISTS wasn't supported for key in older MariaDB)
            if (strpos($conn->error, 'Duplicate key') === false) {
                throw new Exception('Failed to update fee_plan_items fee_head_id: ' . $conn->error);
            }
        }
    }

    return true;
};
