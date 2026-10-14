<?php
/**
 * Migration m110: provisional workflow rollout switch and safe pending-record backfill.
 */
return function(mysqli $conn): bool {
    $column = $conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'global_attendance_settings' AND COLUMN_NAME = 'provisional_admission_enabled' LIMIT 1");
    if (!$column || !$column->fetch_row()) {
        if (!$conn->query("ALTER TABLE global_attendance_settings ADD COLUMN provisional_admission_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER admission_collect_shift_transfer_enabled")) {
            throw new RuntimeException('m110 failed adding provisional rollout setting: ' . $conn->error);
        }
    }

    if (!$conn->query("
        UPDATE student_admissions sa
        JOIN students s ON s.id = sa.student_id AND s.institution_id = sa.institution_id
        LEFT JOIN global_attendance_settings gas ON gas.institution_id = sa.institution_id
        SET sa.provisional_reference = s.roll_no,
            sa.seat_reserved_at = COALESCE(sa.seat_reserved_at, CURRENT_TIMESTAMP),
            sa.seat_reserved_until = CASE
                WHEN sa.status = 'pending_payment' THEN COALESCE(
                    sa.seat_reserved_until,
                    DATE_ADD(CURRENT_TIMESTAMP, INTERVAL COALESCE(gas.provisional_seat_hold_hours, 72) HOUR)
                )
                ELSE NULL
            END
        WHERE sa.provisional_reference IS NULL
          AND sa.status IN ('pending_payment', 'pending_confirmation')
          AND s.roll_no LIKE 'PA-%'
          AND (s.username IS NULL OR s.username = '')
          AND NOT EXISTS (
              SELECT 1 FROM users u
              WHERE u.institution_id = s.institution_id
                AND (u.username = s.roll_no OR (s.email IS NOT NULL AND s.email <> '' AND u.email = s.email))
          )
    ")) {
        throw new RuntimeException('m110 failed safe provisional backfill: ' . $conn->error);
    }

    return true;
};
