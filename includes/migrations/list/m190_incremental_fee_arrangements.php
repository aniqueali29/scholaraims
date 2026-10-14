<?php
/**
 * Migration m190: incremental package billing.
 *
 * The assignment stores the agreed package obligation and its next due state.
 * Invoices reference that assignment and use a period key for idempotent runs.
 */
return function(mysqli $conn): bool {
    $assignmentColumns = [
        'contract_gross_amount' => "DECIMAL(12,2) NULL DEFAULT NULL AFTER `arrangement_notes`",
        'contract_discount_amount' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `contract_gross_amount`",
        'contract_net_amount' => "DECIMAL(12,2) NULL DEFAULT NULL AFTER `contract_discount_amount`",
        'next_installment_no' => "TINYINT UNSIGNED NULL DEFAULT NULL AFTER `contract_net_amount`",
        'next_due_date' => "DATE NULL DEFAULT NULL AFTER `next_installment_no`",
    ];
    foreach ($assignmentColumns as $name => $definition) {
        $check = $conn->query("SHOW COLUMNS FROM `student_fee_plan_assignments` LIKE '{$name}'");
        if (!$check) throw new RuntimeException("m190 could not inspect assignment column {$name}: " . $conn->error);
        if ($check->num_rows === 0 && !$conn->query("ALTER TABLE `student_fee_plan_assignments` ADD COLUMN `{$name}` {$definition}")) {
            throw new RuntimeException("m190 could not add assignment column {$name}: " . $conn->error);
        }
    }

    $invoiceColumns = [
        'fee_assignment_id' => "BIGINT UNSIGNED NULL DEFAULT NULL AFTER `fee_plan_id`",
        'billing_period_key' => "VARCHAR(32) NULL DEFAULT NULL AFTER `fee_assignment_id`",
        'charge_scope' => "VARCHAR(24) NOT NULL DEFAULT 'standalone' AFTER `billing_period_key`",
    ];
    foreach ($invoiceColumns as $name => $definition) {
        $check = $conn->query("SHOW COLUMNS FROM `fee_invoices` LIKE '{$name}'");
        if (!$check) throw new RuntimeException("m190 could not inspect invoice column {$name}: " . $conn->error);
        if ($check->num_rows === 0 && !$conn->query("ALTER TABLE `fee_invoices` ADD COLUMN `{$name}` {$definition}")) {
            throw new RuntimeException("m190 could not add invoice column {$name}: " . $conn->error);
        }
    }

    $indexes = [
        'idx_sfpa_next_due' => "ALTER TABLE `student_fee_plan_assignments` ADD KEY `idx_sfpa_next_due` (`institution_id`,`status`,`next_due_date`)",
        'idx_fee_invoice_assignment' => "ALTER TABLE `fee_invoices` ADD KEY `idx_fee_invoice_assignment` (`institution_id`,`fee_assignment_id`)",
        'uniq_fee_invoice_assignment_period' => "ALTER TABLE `fee_invoices` ADD UNIQUE KEY `uniq_fee_invoice_assignment_period` (`institution_id`,`fee_assignment_id`,`billing_period_key`)",
    ];
    foreach ($indexes as $name => $sql) {
        $check = $conn->query("SHOW INDEX FROM `" . ($name === 'idx_sfpa_next_due' ? 'student_fee_plan_assignments' : 'fee_invoices') . "` WHERE Key_name = '{$name}'");
        if (!$check) throw new RuntimeException("m190 could not inspect index {$name}: " . $conn->error);
        if ($check->num_rows === 0 && !$conn->query($sql)) {
            throw new RuntimeException("m190 could not add index {$name}: " . $conn->error);
        }
    }
    return true;
};
