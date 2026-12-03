<?php

/** Configurable auto-close duration for attendance scan result popups. */
return static function (mysqli $conn): bool {
    $column = $conn->query("SHOW COLUMNS FROM global_attendance_settings LIKE 'scan_result_popup_seconds'");
    if ($column && $column->num_rows === 0
        && !$conn->query('ALTER TABLE global_attendance_settings ADD scan_result_popup_seconds int NOT NULL DEFAULT 3 AFTER scan_debounce_seconds')) {
        throw new RuntimeException('m314 could not add scan result popup duration: ' . $conn->error);
    }
    return true;
};
