<?php

return function (mysqli $conn): bool {
    foreach ([
        'small_payment_counted_weekdays' => "CHAR(7) NOT NULL DEFAULT '1111111'",
        'small_payment_closure_dates' => 'TEXT NULL',
    ] as $column => $definition) {
        $existing = $conn->query("SHOW COLUMNS FROM global_attendance_settings LIKE '{$column}'");
        if (!$existing) throw new RuntimeException('m274 could not inspect finance due-date settings.');
        if (!$existing->fetch_assoc() && !$conn->query("ALTER TABLE global_attendance_settings ADD COLUMN {$column} {$definition}")) {
            throw new RuntimeException('m274 could not add ' . $column . ': ' . $conn->error);
        }
    }
    return true;
};
