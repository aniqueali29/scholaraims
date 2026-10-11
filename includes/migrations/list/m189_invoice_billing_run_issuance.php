<?php
/** Migration m189: idempotent issuance metadata for scheduled challan runs. */
return function(mysqli $conn): bool {
    $columns = [
        'issued_at' => "DATETIME NULL DEFAULT NULL AFTER `due_date`",
        'issued_by' => "INT NULL DEFAULT NULL AFTER `issued_at`",
        'billing_run_key' => "VARCHAR(64) NULL DEFAULT NULL AFTER `issued_by`",
    ];
    foreach ($columns as $name => $definition) {
        $check = $conn->query("SHOW COLUMNS FROM `fee_invoices` LIKE '{$name}'");
        if (!$check) throw new RuntimeException("m189 could not inspect {$name}: " . $conn->error);
        if ($check->num_rows === 0 && !$conn->query("ALTER TABLE `fee_invoices` ADD COLUMN `{$name}` {$definition}")) {
            throw new RuntimeException("m189 could not add {$name}: " . $conn->error);
        }
    }
    $index = $conn->query("SHOW INDEX FROM `fee_invoices` WHERE Key_name = 'idx_fee_invoice_billing_run'");
    if (!$index) throw new RuntimeException('m189 could not inspect billing-run index: ' . $conn->error);
    if ($index->num_rows === 0 && !$conn->query("ALTER TABLE `fee_invoices` ADD KEY `idx_fee_invoice_billing_run` (`institution_id`,`billing_run_key`)")) {
        throw new RuntimeException('m189 could not add billing-run index: ' . $conn->error);
    }
    return true;
};
