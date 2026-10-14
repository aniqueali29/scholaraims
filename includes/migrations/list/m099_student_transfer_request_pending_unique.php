<?php
/**
 * Migration: m099_student_transfer_request_pending_unique
 * Enforces one pending transfer request per admission and transfer type.
 */

return function(mysqli $conn): bool {
    $dbName = $conn->query("SELECT DATABASE()")->fetch_row()[0] ?? '';

    $dupSql = "
        UPDATE student_transfer_requests r
        JOIN (
            SELECT institution_id, admission_id, transfer_type, MAX(id) AS keep_id
            FROM student_transfer_requests
            WHERE status = 'pending_payment'
            GROUP BY institution_id, admission_id, transfer_type
            HAVING COUNT(*) > 1
        ) d ON d.institution_id = r.institution_id
            AND d.admission_id = r.admission_id
            AND d.transfer_type = r.transfer_type
        SET
            r.status = 'superseded',
            r.remarks = TRIM(CONCAT(COALESCE(r.remarks, ''), '\nSuperseded by pending transfer request #', d.keep_id, ' during duplicate cleanup.'))
        WHERE r.status = 'pending_payment'
          AND r.id <> d.keep_id
    ";
    if (!$conn->query($dupSql)) {
        error_log('Migration m099 Error cleaning duplicate pending transfer requests: ' . $conn->error);
        return false;
    }

    $stmt = $conn->prepare("
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'student_transfer_requests' AND COLUMN_NAME = 'pending_scope_key'
        LIMIT 1
    ");
    if (!$stmt) {
        error_log('Migration m099 Error preparing column check: ' . $conn->error);
        return false;
    }
    $stmt->bind_param('s', $dbName);
    $stmt->execute();
    $hasColumn = (bool)$stmt->get_result()->fetch_row();
    $stmt->close();

    if (!$hasColumn && !$conn->query("
        ALTER TABLE `student_transfer_requests`
        ADD COLUMN `pending_scope_key` TINYINT
        GENERATED ALWAYS AS (CASE WHEN `status` = 'pending_payment' THEN 1 ELSE NULL END) STORED
        AFTER `completed_at`
    ")) {
        error_log('Migration m099 Error adding pending_scope_key: ' . $conn->error);
        return false;
    }

    $stmt = $conn->prepare("
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'student_transfer_requests' AND INDEX_NAME = 'uniq_str_pending_admission'
        LIMIT 1
    ");
    if (!$stmt) {
        error_log('Migration m099 Error preparing index check: ' . $conn->error);
        return false;
    }
    $stmt->bind_param('s', $dbName);
    $stmt->execute();
    $hasIndex = (bool)$stmt->get_result()->fetch_row();
    $stmt->close();

    if (!$hasIndex && !$conn->query("
        ALTER TABLE `student_transfer_requests`
        ADD UNIQUE KEY `uniq_str_pending_admission` (`institution_id`, `admission_id`, `transfer_type`, `pending_scope_key`)
    ")) {
        error_log('Migration m099 Error adding pending transfer unique key: ' . $conn->error);
        return false;
    }

    return true;
};
