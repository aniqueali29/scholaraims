<?php

return function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM student_fee_plan_assignments LIKE 'defer_tuition_until_admission_paid'");
    if (!$column) throw new RuntimeException('m284 could not inspect fee assignments.');
    if (!$column->fetch_assoc() && !$conn->query('ALTER TABLE student_fee_plan_assignments ADD COLUMN defer_tuition_until_admission_paid TINYINT(1) NOT NULL DEFAULT 0 AFTER installment_count')) {
        throw new RuntimeException('m284 could not add the tuition admission-gate flag: ' . $conn->error);
    }
    return true;
};
