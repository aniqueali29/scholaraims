<?php
/**
 * Migration m072: Legacy student profile fields from FoxPro admission records.
 */
return function(mysqli $conn): bool {
    $columns = [
        'admission_form_no' => "ALTER TABLE `students` ADD COLUMN `admission_form_no` VARCHAR(50) NULL AFTER `old_roll_no`",
        'father_cnic' => "ALTER TABLE `students` ADD COLUMN `father_cnic` VARCHAR(20) NULL AFTER `father_name`",
        'father_profession' => "ALTER TABLE `students` ADD COLUMN `father_profession` VARCHAR(100) NULL AFTER `father_cnic`",
        'religion' => "ALTER TABLE `students` ADD COLUMN `religion` VARCHAR(50) NULL AFTER `father_profession`",
    ];

    foreach ($columns as $column => $sql) {
        $check = $conn->query("SHOW COLUMNS FROM `students` LIKE '{$column}'");
        if ($check && $check->num_rows === 0 && !$conn->query($sql)) {
            throw new RuntimeException("m072 failed adding students.{$column}: " . $conn->error);
        }
    }

    return true;
};
