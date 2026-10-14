<?php

return function(mysqli $conn): bool {
    if (!$conn->query("CREATE TABLE IF NOT EXISTS timetable_integrity_quarantine (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        institution_id INT NOT NULL,
        original_timetable_id INT NOT NULL,
        reason VARCHAR(80) NOT NULL,
        row_snapshot LONGTEXT NOT NULL,
        quarantined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_timetable_quarantine_original (institution_id, original_timetable_id),
        KEY idx_timetable_quarantine_reason (institution_id, reason),
        CONSTRAINT fk_timetable_quarantine_institution FOREIGN KEY (institution_id) REFERENCES institutions (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci")) {
        throw new RuntimeException('m165 could not create timetable quarantine storage: ' . $conn->error);
    }

    $invalidPredicate = "t.end_time <= t.start_time OR (
        t.is_break = 0 AND t.subject_id IS NOT NULL AND EXISTS (
            SELECT 1 FROM subjects s
            WHERE s.id = t.subject_id
              AND s.institution_id = t.institution_id
              AND NOT (s.technology_id <=> t.technology_id)
        )
    )";

    $snapshotSql = "INSERT IGNORE INTO timetable_integrity_quarantine
            (institution_id, original_timetable_id, reason, row_snapshot)
        SELECT t.institution_id,
               t.id,
               CASE
                   WHEN t.end_time <= t.start_time THEN 'INVALID_TIME_RANGE'
                   ELSE 'SUBJECT_TECHNOLOGY_MISMATCH'
               END,
               JSON_OBJECT(
                   'id', t.id,
                   'institution_id', t.institution_id,
                   'session_id', t.session_id,
                   'class_name', t.class_name,
                   'section', t.section,
                   'subject_id', t.subject_id,
                   'technology_id', t.technology_id,
                   'staff_id', t.staff_id,
                   'day_of_week', t.day_of_week,
                   'start_time', t.start_time,
                   'end_time', t.end_time,
                   'room_number', t.room_number,
                   'color_code', t.color_code,
                   'is_break', t.is_break,
                   'break_label', t.break_label,
                   'created_at', t.created_at,
                   'updated_at', t.updated_at
               )
        FROM timetables t
        WHERE {$invalidPredicate}";
    if (!$conn->query($snapshotSql)) {
        throw new RuntimeException('m165 could not snapshot invalid timetable rows: ' . $conn->error);
    }

    if (!$conn->query("DELETE t FROM timetables t WHERE {$invalidPredicate}")) {
        throw new RuntimeException('m165 could not remove quarantined timetable rows: ' . $conn->error);
    }

    $remaining = $conn->query("SELECT COUNT(*) AS total FROM timetables t WHERE {$invalidPredicate}");
    if (!$remaining || (int)($remaining->fetch_assoc()['total'] ?? 0) !== 0) {
        throw new RuntimeException('m165 timetable integrity verification failed');
    }

    return true;
};
