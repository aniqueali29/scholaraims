<?php

/** Preserve who physically/legally tendered each normal or emergency fee payment. */
return function (mysqli $conn): bool {
    foreach (['fee_payments','emergency_receipts'] as $table) {
        $column=$conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$table}' AND COLUMN_NAME='payer_name' LIMIT 1");
        if (!$column || $column->num_rows===0) {
            $after='notes';
            if (!$conn->query("ALTER TABLE {$table}
                ADD COLUMN payer_name VARCHAR(150) NULL AFTER {$after},
                ADD COLUMN payer_relationship VARCHAR(40) NULL AFTER payer_name,
                ADD COLUMN payer_cnic VARCHAR(25) NULL AFTER payer_relationship,
                ADD COLUMN payer_phone VARCHAR(30) NULL AFTER payer_cnic,
                ADD COLUMN payer_signature_ref VARCHAR(120) NULL AFTER payer_phone")) throw new RuntimeException('m256 could not add payer identity to '.$table.': '.$conn->error);
        }
    }
    return true;
};
