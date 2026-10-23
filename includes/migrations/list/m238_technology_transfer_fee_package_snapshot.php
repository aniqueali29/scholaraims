<?php
/**
 * Persist the fee-package decision made when a technology transfer is requested.
 * The snapshot prevents later package-price edits from silently changing a pending transfer.
 */
return function(mysqli $conn): bool {
    $columns = [
        'fee_package_change_snapshot' => "ALTER TABLE `student_transfer_requests` ADD COLUMN `fee_package_change_snapshot` LONGTEXT NULL AFTER `new_technology_id`",
        'package_difference_amount' => "ALTER TABLE `student_transfer_requests` ADD COLUMN `package_difference_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `fee_package_change_snapshot`",
    ];

    foreach ($columns as $column => $sql) {
        $exists = $conn->query("SHOW COLUMNS FROM `student_transfer_requests` LIKE '{$column}'");
        if (!$exists || ($exists->num_rows === 0 && !$conn->query($sql))) return false;
    }
    return true;
};
