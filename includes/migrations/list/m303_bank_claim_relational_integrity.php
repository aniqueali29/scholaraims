<?php

/** Enforce tenant-safe ownership for bank deposit claims and their evidence. */
return static function (mysqli $conn): bool {
    $indexExists = static function (string $table, string $index) use ($conn): bool {
        $stmt = $conn->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? LIMIT 1');
        $stmt->bind_param('ss', $table, $index);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_column();
        $stmt->close();
        return $exists;
    };
    $constraintExists = static function (string $name) use ($conn): bool {
        $stmt = $conn->prepare("SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME=? AND CONSTRAINT_TYPE='FOREIGN KEY' LIMIT 1");
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_column();
        $stmt->close();
        return $exists;
    };

    $orphanChecks = [
        'fee claim invoice' => 'SELECT COUNT(*) FROM fee_bank_deposit_claims c LEFT JOIN fee_invoices p ON p.institution_id=c.institution_id AND p.id=c.invoice_id WHERE p.id IS NULL',
        'fee claim student' => 'SELECT COUNT(*) FROM fee_bank_deposit_claims c LEFT JOIN students p ON p.institution_id=c.institution_id AND p.id=c.student_id WHERE p.id IS NULL',
        'fee claim bank row' => 'SELECT COUNT(*) FROM fee_bank_deposit_claims c LEFT JOIN fee_bank_scroll_rows p ON p.institution_id=c.institution_id AND p.id=c.bank_scroll_row_id WHERE c.bank_scroll_row_id IS NOT NULL AND p.id IS NULL',
        'fee claim payment' => 'SELECT COUNT(*) FROM fee_bank_deposit_claims c LEFT JOIN fee_payments p ON p.institution_id=c.institution_id AND p.id=c.posted_payment_id WHERE c.posted_payment_id IS NOT NULL AND p.id IS NULL',
        'admission claim voucher' => 'SELECT COUNT(*) FROM admission_form_bank_claims c LEFT JOIN admission_form_vouchers p ON p.institution_id=c.institution_id AND p.id=c.voucher_id WHERE p.id IS NULL',
        'admission claim bank row' => 'SELECT COUNT(*) FROM admission_form_bank_claims c LEFT JOIN fee_bank_scroll_rows p ON p.institution_id=c.institution_id AND p.id=c.bank_scroll_row_id WHERE c.bank_scroll_row_id IS NOT NULL AND p.id IS NULL',
    ];
    foreach ($orphanChecks as $label => $sql) {
        $result = $conn->query($sql);
        if (!$result) {
            throw new RuntimeException("m303 could not audit {$label}: " . $conn->error);
        }
        $count = (int)$result->fetch_column();
        if ($count > 0) {
            throw new RuntimeException("m303 refused to add constraints: {$count} invalid {$label} row(s) require manual reconciliation.");
        }
    }

    // Manual claims need these parent keys even on installations without online payments.
    foreach ([
        'fee_invoices' => 'uq_fee_invoice_inst_id',
        'fee_payments' => 'uq_fee_payment_inst_id',
        'admission_form_vouchers' => 'uq_afv_inst_id',
        'fee_bank_scroll_rows' => 'uq_bank_scroll_row_inst_id',
    ] as $table => $index) {
        if (!$indexExists($table, $index)
            && !$conn->query("ALTER TABLE `{$table}` ADD UNIQUE KEY `{$index}` (institution_id,id)")) {
            throw new RuntimeException("m303 could not add tenant identity for {$table}: " . $conn->error);
        }
    }

    $constraints = [
        ['fee_bank_deposit_claims', 'fk_bank_claim_institution', 'institution_id', 'institutions', 'id'],
        ['fee_bank_deposit_claims', 'fk_bank_claim_invoice', 'institution_id,invoice_id', 'fee_invoices', 'institution_id,id'],
        ['fee_bank_deposit_claims', 'fk_bank_claim_student', 'institution_id,student_id', 'students', 'institution_id,id'],
        ['fee_bank_deposit_claims', 'fk_bank_claim_row', 'bank_scroll_row_id', 'fee_bank_scroll_rows', 'id'],
        ['fee_bank_deposit_claims', 'fk_bank_claim_payment', 'institution_id,posted_payment_id', 'fee_payments', 'institution_id,id'],
        ['admission_form_bank_claims', 'fk_form_bank_claim_institution', 'institution_id', 'institutions', 'id'],
        ['admission_form_bank_claims', 'fk_form_bank_claim_voucher', 'institution_id,voucher_id', 'admission_form_vouchers', 'institution_id,id'],
        ['admission_form_bank_claims', 'fk_form_bank_claim_row', 'bank_scroll_row_id', 'fee_bank_scroll_rows', 'id'],
    ];
    foreach ($constraints as [$table, $name, $columns, $parent, $parentColumns]) {
        if (!$constraintExists($name)
            && !$conn->query("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` FOREIGN KEY ({$columns}) REFERENCES `{$parent}` ({$parentColumns}) ON DELETE RESTRICT")) {
            throw new RuntimeException("m303 could not add {$name}: " . $conn->error);
        }
    }
    return true;
};
