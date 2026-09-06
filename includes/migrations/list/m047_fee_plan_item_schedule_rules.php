<?php
/**
 * Add optional schedule metadata to fee plan items.
 */
return function(mysqli $conn): bool {
    $queries = [
        "ALTER TABLE `fee_plan_items` ADD COLUMN IF NOT EXISTS `installment_no` TINYINT UNSIGNED NULL AFTER `amount`",
        "ALTER TABLE `fee_plan_items` ADD COLUMN IF NOT EXISTS `academic_year_no` TINYINT UNSIGNED NULL AFTER `installment_no`",
        "ALTER TABLE `fee_plan_items` ADD COLUMN IF NOT EXISTS `skip_for_direct_entry` TINYINT(1) NOT NULL DEFAULT 0 AFTER `academic_year_no`",
    ];

    foreach ($queries as $sql) {
        if (!$conn->query($sql)) {
            throw new Exception('Failed to update fee plan item schedule rules: ' . $conn->error);
        }
    }

    return true;
};
