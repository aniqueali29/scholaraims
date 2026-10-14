<?php
/**
 * Migration m108: Store pending technology transfer targets on lifecycle transfer requests.
 */
return function(mysqli $conn): bool {
    $columns = [
        'old_department_id' => "ALTER TABLE `student_transfer_requests` ADD COLUMN `old_department_id` INT NULL AFTER `new_shift`",
        'new_department_id' => "ALTER TABLE `student_transfer_requests` ADD COLUMN `new_department_id` INT NULL AFTER `old_department_id`",
        'old_technology_id' => "ALTER TABLE `student_transfer_requests` ADD COLUMN `old_technology_id` INT NULL AFTER `new_department_id`",
        'new_technology_id' => "ALTER TABLE `student_transfer_requests` ADD COLUMN `new_technology_id` INT NULL AFTER `old_technology_id`",
    ];

    foreach ($columns as $column => $sql) {
        $exists = $conn->query("SHOW COLUMNS FROM `student_transfer_requests` LIKE '{$column}'");
        if (!$exists) {
            return false;
        }
        if ($exists->num_rows === 0 && !$conn->query($sql)) {
            return false;
        }
    }

    return true;
};
