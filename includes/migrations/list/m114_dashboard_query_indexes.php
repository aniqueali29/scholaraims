<?php

return function(mysqli $conn): bool {
    $indexes = [
        'fee_invoices' => [
            'idx_fi_dashboard_created' => '(`institution_id`, `created_at`)',
        ],
        'fee_payments' => [
            'idx_fee_pay_dashboard_date' => '(`institution_id`, `status`, `payment_date`)',
            'idx_fee_pay_dashboard_recent' => '(`institution_id`, `status`, `created_at`, `id`)',
            'idx_fee_pay_dashboard_method' => '(`institution_id`, `status`, `payment_method`, `amount`)',
        ],
    ];

    foreach ($indexes as $table => $tableIndexes) {
        foreach ($tableIndexes as $name => $columns) {
            $check = $conn->query("SHOW INDEX FROM `{$table}` WHERE Key_name = '{$name}'");
            if (!$check) {
                throw new RuntimeException("m114 failed checking {$name}: " . $conn->error);
            }
            $exists = $check->num_rows > 0;
            $check->free();
            if (!$exists && !$conn->query("ALTER TABLE `{$table}` ADD INDEX `{$name}` {$columns}")) {
                throw new RuntimeException("m114 failed creating {$name}: " . $conn->error);
            }
        }
    }

    return true;
};
