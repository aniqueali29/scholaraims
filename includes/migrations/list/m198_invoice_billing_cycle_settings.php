<?php
/**
 * Migration m198: institution-scoped incremental invoice billing-cycle policy.
 */
return function(mysqli $conn): bool {
    $columns = [
        'billing_cycle_start_month' => "TINYINT UNSIGNED NOT NULL DEFAULT 7 AFTER `provisional_seat_hold_hours`",
        'billing_final_settlement_month' => "TINYINT UNSIGNED NOT NULL DEFAULT 4 AFTER `billing_cycle_start_month`",
        'billing_default_due_days' => "SMALLINT UNSIGNED NOT NULL DEFAULT 15 AFTER `billing_final_settlement_month`",
        'billing_final_settlement_enabled' => "TINYINT(1) NOT NULL DEFAULT 1 AFTER `billing_default_due_days`",
        'billing_catch_up_policy' => "VARCHAR(32) NOT NULL DEFAULT 'one_current_charge' AFTER `billing_final_settlement_enabled`",
    ];

    foreach ($columns as $name => $definition) {
        $check = $conn->query("SHOW COLUMNS FROM `global_attendance_settings` LIKE '{$name}'");
        if (!$check) {
            throw new RuntimeException("m198 could not inspect global_attendance_settings.{$name}: " . $conn->error);
        }
        if ($check->num_rows === 0 && !$conn->query("ALTER TABLE `global_attendance_settings` ADD COLUMN `{$name}` {$definition}")) {
            throw new RuntimeException("m198 could not add global_attendance_settings.{$name}: " . $conn->error);
        }
    }

    return true;
};
