<?php
/**
 * Migration m087: Physical admission form fields on student records.
 */
return function(mysqli $conn): bool {
    $columns = [
        'nationality' => "ALTER TABLE `students` ADD COLUMN `nationality` VARCHAR(50) NULL AFTER `religion`",
        'place_of_birth' => "ALTER TABLE `students` ADD COLUMN `place_of_birth` VARCHAR(100) NULL AFTER `dob`",
        'permanent_address' => "ALTER TABLE `students` ADD COLUMN `permanent_address` TEXT NULL AFTER `address`",
        'ssc_exam_passed' => "ALTER TABLE `students` ADD COLUMN `ssc_exam_passed` VARCHAR(50) NULL AFTER `permanent_address`",
        'ssc_board' => "ALTER TABLE `students` ADD COLUMN `ssc_board` VARCHAR(100) NULL AFTER `ssc_exam_passed`",
        'ssc_roll_no' => "ALTER TABLE `students` ADD COLUMN `ssc_roll_no` VARCHAR(50) NULL AFTER `ssc_board`",
        'ssc_passing_year' => "ALTER TABLE `students` ADD COLUMN `ssc_passing_year` VARCHAR(10) NULL AFTER `ssc_roll_no`",
        'ssc_marks_obtained' => "ALTER TABLE `students` ADD COLUMN `ssc_marks_obtained` VARCHAR(20) NULL AFTER `ssc_passing_year`",
        'ssc_total_marks' => "ALTER TABLE `students` ADD COLUMN `ssc_total_marks` VARCHAR(20) NULL AFTER `ssc_marks_obtained`",
        'ssc_grade' => "ALTER TABLE `students` ADD COLUMN `ssc_grade` VARCHAR(50) NULL AFTER `ssc_total_marks`",
        'docs_provisional_certificate' => "ALTER TABLE `students` ADD COLUMN `docs_provisional_certificate` TINYINT(1) NOT NULL DEFAULT 0 AFTER `ssc_grade`",
        'docs_marks_sheet' => "ALTER TABLE `students` ADD COLUMN `docs_marks_sheet` TINYINT(1) NOT NULL DEFAULT 0 AFTER `docs_provisional_certificate`",
        'docs_photographs' => "ALTER TABLE `students` ADD COLUMN `docs_photographs` TINYINT(1) NOT NULL DEFAULT 0 AFTER `docs_marks_sheet`",
        'docs_cnic_bform' => "ALTER TABLE `students` ADD COLUMN `docs_cnic_bform` TINYINT(1) NOT NULL DEFAULT 0 AFTER `docs_photographs`",
        'docs_migration_certificate' => "ALTER TABLE `students` ADD COLUMN `docs_migration_certificate` TINYINT(1) NOT NULL DEFAULT 0 AFTER `docs_cnic_bform`",
    ];

    foreach ($columns as $column => $sql) {
        $check = $conn->query("SHOW COLUMNS FROM `students` LIKE '{$column}'");
        if ($check && $check->num_rows === 0 && !$conn->query($sql)) {
            throw new RuntimeException("m087 failed adding students.{$column}: " . $conn->error);
        }
    }

    return true;
};
