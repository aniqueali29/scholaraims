<?php

return function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM student_fee_plan_assignments LIKE 'second_installment_amount'");
    if (!$column) throw new RuntimeException('m277 could not inspect fee assignments.');
    if (!$column->fetch_assoc() && !$conn->query('ALTER TABLE student_fee_plan_assignments ADD COLUMN second_installment_amount DECIMAL(12,2) NULL AFTER first_installment_amount')) {
        throw new RuntimeException('m277 could not add the second tuition installment amount.');
    }
    return true;
};
