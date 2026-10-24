<?php

/** Preserve attendance-time cohort identity and allow recurring passes to record multiple daily exits. */
return function(mysqli $conn): bool {
    $addColumn = static function(mysqli $db, string $table, string $column, string $definition): void {
        $stmt = $db->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1");
        $stmt->bind_param('ss', $table, $column);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        if (!$exists && !$db->query("ALTER TABLE `{$table}` ADD COLUMN {$definition}")) {
            throw new RuntimeException("m241 could not add {$table}.{$column}: " . $db->error);
        }
    };

    $addColumn($conn, 'attendance', 'technology_id', '`technology_id` int(11) DEFAULT NULL AFTER `section`');
    $addColumn($conn, 'attendance', 'eligible_count', '`eligible_count` int(10) UNSIGNED DEFAULT NULL AFTER `technology_id`');
    $addColumn($conn, 'attendance_sessions', 'eligible_count', '`eligible_count` int(10) UNSIGNED DEFAULT NULL AFTER `technology_id`');
    $addColumn($conn, 'attendance_sessions', 'timetable_start', '`timetable_start` time DEFAULT NULL AFTER `eligible_count`');
    $addColumn($conn, 'attendance_sessions', 'timetable_end', '`timetable_end` time DEFAULT NULL AFTER `timetable_start`');
    $addColumn($conn, 'attendance_sessions', 'timetable_override', '`timetable_override` tinyint(1) NOT NULL DEFAULT 0 AFTER `timetable_end`');
    $addColumn($conn, 'global_attendance', 'class_name', '`class_name` varchar(50) DEFAULT NULL AFTER `technology_id`');
    $addColumn($conn, 'global_attendance', 'section', '`section` varchar(50) DEFAULT NULL AFTER `class_name`');
    $addColumn($conn, 'global_attendance', 'eligible_count', '`eligible_count` int(10) UNSIGNED DEFAULT NULL AFTER `section`');

    // Legacy rows receive a best-effort current snapshot; new writes are authoritative.
    if (!$conn->query("UPDATE attendance a JOIN students s ON s.id = a.student_id AND s.institution_id = a.institution_id SET a.technology_id = s.technology_id WHERE a.technology_id IS NULL")) {
        throw new RuntimeException('m241 could not backfill subject attendance technology: ' . $conn->error);
    }
    if (!$conn->query("UPDATE global_attendance ga JOIN students s ON s.id = ga.student_id AND s.institution_id = ga.institution_id SET ga.class_name = s.class_name, ga.section = s.section WHERE ga.class_name IS NULL")) {
        throw new RuntimeException('m241 could not backfill gate attendance class snapshots: ' . $conn->error);
    }

    $indexExists = static function(mysqli $db, string $index): bool {
        $stmt = $db->prepare("SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'student_exit_authorization_uses' AND index_name = ? LIMIT 1");
        $stmt->bind_param('s', $index);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $exists;
    };
    if (!$indexExists($conn, 'uniq_exit_auth_use_moment') && !$conn->query('ALTER TABLE student_exit_authorization_uses ADD UNIQUE KEY uniq_exit_auth_use_moment (authorization_id, used_date, checkout_time)')) {
        throw new RuntimeException('m241 could not add recurring-exit idempotency: ' . $conn->error);
    }
    if ($indexExists($conn, 'uniq_exit_auth_daily_use') && !$conn->query('ALTER TABLE student_exit_authorization_uses DROP INDEX uniq_exit_auth_daily_use')) {
        throw new RuntimeException('m241 could not remove the one-exit-per-day constraint: ' . $conn->error);
    }

    return true;
};
