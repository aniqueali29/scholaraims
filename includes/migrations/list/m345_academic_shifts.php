<?php
return static function (mysqli $conn): bool {
    if (!$conn->query("SHOW COLUMNS FROM institutions LIKE 'academic_shifts'")->num_rows) {
        if (!$conn->query('ALTER TABLE institutions ADD academic_shifts TEXT NULL')) return false;
    }
    // Existing installations keep their original gap-reuse policy until explicitly changed.
    if (!$conn->query("SHOW COLUMNS FROM roll_number_configurations LIKE 'advance_shared_counter'")->num_rows) {
        if (!$conn->query('ALTER TABLE roll_number_configurations ADD advance_shared_counter TINYINT(1) NOT NULL DEFAULT 0')) return false;
    }
    foreach (['students' => 'shift', 'timetables' => 'schedule_shift', 'attendance_sessions' => 'schedule_shift'] as $table => $field) {
        $column = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$field'")->fetch_assoc();
        if (!$column) return false;
        if (str_starts_with($column['Type'], 'enum(')) {
            $spec = $field === 'shift' ? "NULL DEFAULT 'Morning'" : "NOT NULL DEFAULT ''";
            if (!$conn->query("ALTER TABLE `$table` MODIFY `$field` VARCHAR(20) $spec")) return false;
        }
    }
    return true;
};
