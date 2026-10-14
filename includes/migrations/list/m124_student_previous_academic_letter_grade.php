<?php

return function(mysqli $conn): bool {
    $check = $conn->query("SHOW COLUMNS FROM `students` LIKE 'ssc_letter_grade'");
    if (!$check) {
        throw new RuntimeException('m124 failed checking ssc_letter_grade: ' . $conn->error);
    }
    $exists = $check->num_rows > 0;
    $check->free();

    if (!$exists && !$conn->query("ALTER TABLE `students` ADD COLUMN `ssc_letter_grade` VARCHAR(10) DEFAULT NULL AFTER `ssc_grade`")) {
        throw new RuntimeException('m124 failed adding ssc_letter_grade: ' . $conn->error);
    }

    if (!$conn->query("
        UPDATE `students`
        SET `ssc_letter_grade` = UPPER(TRIM(`ssc_grade`)), `ssc_grade` = NULL
        WHERE (`ssc_letter_grade` IS NULL OR TRIM(`ssc_letter_grade`) = '')
          AND UPPER(TRIM(`ssc_grade`)) IN ('A++', 'A+', 'A', 'B+', 'B', 'C+', 'C', 'D+', 'D', 'E', 'F', 'U')
    ")) {
        throw new RuntimeException('m124 failed migrating legacy letter grades: ' . $conn->error);
    }

    return true;
};
