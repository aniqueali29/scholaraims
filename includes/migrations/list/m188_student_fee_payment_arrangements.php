<?php
/**
 * Migration m188: configurable student payment arrangements.
 *
 * Fee packages remain the master price catalogue. These columns only store
 * the student-specific collection terms agreed at admission.
 */
return function(mysqli $conn): bool {
    $columns = [
        'first_installment_amount' => "DECIMAL(12,2) NULL DEFAULT NULL AFTER `installment_count`",
        'recurring_amount' => "DECIMAL(12,2) NULL DEFAULT NULL AFTER `first_installment_amount`",
        'interval_months' => "TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER `recurring_amount`",
        'promise_due_date' => "DATE NULL DEFAULT NULL AFTER `first_due_date`",
        'arrangement_notes' => "VARCHAR(500) NULL DEFAULT NULL AFTER `promise_due_date`",
    ];

    foreach ($columns as $name => $definition) {
        $check = $conn->query("SHOW COLUMNS FROM `student_fee_plan_assignments` LIKE '{$name}'");
        if (!$check) {
            throw new RuntimeException("m188 could not inspect {$name}: " . $conn->error);
        }
        if ($check->num_rows === 0 && !$conn->query("ALTER TABLE `student_fee_plan_assignments` ADD COLUMN `{$name}` {$definition}")) {
            throw new RuntimeException("m188 could not add {$name}: " . $conn->error);
        }
    }

    return true;
};
