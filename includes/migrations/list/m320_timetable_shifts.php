<?php
// Existing entries remain shared. Never infer the audience from a clock time.
return static function (mysqli $conn): bool {
    foreach (['timetables', 'attendance_sessions'] as $table) {
        $columns = $conn->query("SHOW COLUMNS FROM `$table` LIKE 'schedule_shift'");
        if (!$columns || (!$columns->num_rows && !$conn->query(
            "ALTER TABLE `$table` ADD COLUMN schedule_shift ENUM('', 'Morning', 'Evening', 'Weekend') NOT NULL DEFAULT ''"
        ))) return false;
    }
    return (require __DIR__ . '/m157_timetable_write_guards.php')($conn);
};
