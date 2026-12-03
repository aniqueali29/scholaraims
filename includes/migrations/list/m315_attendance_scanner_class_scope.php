<?php

/** Institution-wide class restriction for global attendance scanners. */
return static function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM global_attendance_settings LIKE 'scanner_class_name'");
    if ($column && $column->num_rows === 0
        && !$conn->query("ALTER TABLE global_attendance_settings ADD scanner_class_name text NOT NULL AFTER enable_scanning")) {
        throw new RuntimeException('m315 could not add attendance scanner class scope: ' . $conn->error);
    }
    return true;
};
