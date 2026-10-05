<?php

return function(mysqli $conn): bool {
    $invalid = $conn->query("SELECT COUNT(*) AS total FROM timetables
        WHERE is_break IS NULL OR is_break NOT IN (0, 1)
           OR TRIM(class_name) = ''
           OR (color_code IS NOT NULL AND color_code <> '' AND color_code NOT REGEXP '^#[0-9A-Fa-f]{6}$')");
    if (!$invalid) {
        throw new RuntimeException('m159 could not audit timetable scalar values: ' . $conn->error);
    }
    if ((int)$invalid->fetch_assoc()['total'] > 0) {
        throw new RuntimeException('m159 refused to constrain malformed timetable scalar values');
    }

    if (!$conn->query("ALTER TABLE timetables MODIFY is_break TINYINT(1) NOT NULL DEFAULT 0")) {
        throw new RuntimeException('m159 could not require a timetable break flag: ' . $conn->error);
    }

    $rebuildGuards = require __DIR__ . '/m157_timetable_write_guards.php';
    return $rebuildGuards($conn);
};
