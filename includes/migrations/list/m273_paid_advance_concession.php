<?php

return function (mysqli $conn): bool {
    foreach ([
        'discount_policy_id' => 'INT NULL',
        'discount_policy_snapshot' => 'LONGTEXT NULL',
    ] as $name => $definition) {
        $existing = $conn->query("SHOW COLUMNS FROM student_fee_plan_assignments LIKE '" . $conn->real_escape_string($name) . "'");
        if (!$existing || !$existing->fetch_assoc()) {
            if (!$conn->query("ALTER TABLE student_fee_plan_assignments ADD COLUMN {$name} {$definition}")) {
                throw new RuntimeException("m273 could not add the tuition contract {$name}: " . $conn->error);
            }
        }
    }
    $column = $conn->query("SHOW COLUMNS FROM fee_exemptions LIKE 'adjustment_mode'");
    if (!$column || !$column->fetch_assoc()) {
        if (!$conn->query("ALTER TABLE fee_exemptions ADD COLUMN adjustment_mode ENUM('standard','paid_advance_two_months') NOT NULL DEFAULT 'standard' AFTER requested_fee_scope")) {
            throw new RuntimeException('m273 could not add the concession adjustment mode: ' . $conn->error);
        }
    }
    return true;
};
