<?php
// Existing statements remain unapproved. Do not infer approval from a posting.
return static function (mysqli $conn): bool {
    foreach ([
        'fee_bank_scroll_batches' => ['approved_by' => 'INT', 'approved_at' => 'DATETIME'],
        'fee_bank_scroll_rows' => ['reversed_by' => 'INT', 'reversed_at' => 'DATETIME', 'reversal_reason' => 'VARCHAR(500)'],
    ] as $table => $columns) {
        foreach ($columns as $column => $type) {
            if (!$conn->query("SHOW COLUMNS FROM `$table` WHERE Field='$column'")->num_rows
                && !$conn->query("ALTER TABLE `$table` ADD COLUMN `$column` $type DEFAULT NULL")) {
                throw new RuntimeException("Could not add $table.$column");
            }
        }
    }
    return true;
};
