<?php

/** Allow the scanner class scope to store a JSON class list. */
return static function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM global_attendance_settings LIKE 'scanner_class_name'");
    $definition = $column ? $column->fetch_assoc() : null;
    if ($definition && strtolower((string)$definition['Type']) !== 'text'
        && !$conn->query("ALTER TABLE global_attendance_settings MODIFY scanner_class_name text NOT NULL")) {
        throw new RuntimeException('m316 could not expand attendance scanner class scope: ' . $conn->error);
    }
    return true;
};
