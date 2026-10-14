<?php
/**
 * Migration m088: Student domicile and residential location fields.
 */
return function(mysqli $conn): bool {
    $columns = [
        'domicile_province' => "ALTER TABLE `students` ADD COLUMN `domicile_province` VARCHAR(100) NULL AFTER `permanent_address`",
        'domicile_district' => "ALTER TABLE `students` ADD COLUMN `domicile_district` VARCHAR(100) NULL AFTER `domicile_province`",
        'domicile_town' => "ALTER TABLE `students` ADD COLUMN `domicile_town` VARCHAR(100) NULL AFTER `domicile_district`",
        'residential_province' => "ALTER TABLE `students` ADD COLUMN `residential_province` VARCHAR(100) NULL AFTER `domicile_town`",
        'residential_city' => "ALTER TABLE `students` ADD COLUMN `residential_city` VARCHAR(100) NULL AFTER `residential_province`",
        'residential_area' => "ALTER TABLE `students` ADD COLUMN `residential_area` VARCHAR(150) NULL AFTER `residential_city`",
    ];

    foreach ($columns as $column => $sql) {
        $check = $conn->query("SHOW COLUMNS FROM `students` LIKE '{$column}'");
        if ($check && $check->num_rows === 0 && !$conn->query($sql)) {
            throw new RuntimeException("m088 failed adding students.{$column}: " . $conn->error);
        }
    }

    return true;
};
