<?php

return function(mysqli $conn): bool {
    $indexes = [
        'accounting_ledger_entries' => [
            'idx_entries_inst_acc_date_cover' => '(`institution_id`, `account_id`, `entry_date`, `debit`, `credit`)',
            'idx_entries_inst_date_acc'       => '(`institution_id`, `entry_date`, `account_id`, `debit`, `credit`)',
        ],
    ];

    foreach ($indexes as $table => $tableIndexes) {
        foreach ($tableIndexes as $name => $columns) {
            $check = $conn->query("SHOW INDEX FROM `{$table}` WHERE Key_name = '{$name}'");
            if (!$check) {
                throw new RuntimeException("m118 failed checking {$name}: " . $conn->error);
            }
            $exists = $check->num_rows > 0;
            $check->free();
            if (!$exists && !$conn->query("ALTER TABLE `{$table}` ADD INDEX `{$name}` {$columns}")) {
                throw new RuntimeException("m118 failed creating {$name}: " . $conn->error);
            }
        }
    }

    return true;
};
