<?php
/**
 * Migration: m065_student_admission_type_varchar
 * Allows institutions to define custom admission type keys for roll-number logic.
 */

return function(mysqli $conn): bool {
    $sql = "ALTER TABLE `students`
            MODIFY COLUMN `admission_type` VARCHAR(50) NOT NULL DEFAULT 'regular'";

    if (!$conn->query($sql)) {
        error_log('m065: Failed to convert students.admission_type to VARCHAR: ' . $conn->error);
        return false;
    }

    return true;
};
