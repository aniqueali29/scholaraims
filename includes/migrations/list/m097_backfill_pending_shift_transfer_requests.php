<?php
/**
 * Migration: m097_backfill_pending_shift_transfer_requests
 * Backfills pending request rows for unpaid shift transfer invoices created before m096.
 */

return function(mysqli $conn): bool {
    $tableRes = $conn->query("SHOW TABLES LIKE 'student_transfer_requests'");
    if (!$tableRes || $tableRes->num_rows === 0) {
        return true;
    }

    $sql = "
        INSERT INTO student_transfer_requests (
            institution_id, student_id, admission_id, invoice_id, transfer_type,
            old_shift, new_shift, old_roll_number, new_roll_number,
            effective_date, reason, remarks, status, requested_by_user_id
        )
        SELECT
            i.institution_id,
            i.student_id,
            a.id,
            i.id,
            'shift',
            COALESCE(h.old_shift, s.shift),
            COALESCE(h.new_shift, s.shift),
            COALESCE(h.old_roll_number, s.roll_no),
            COALESCE(h.new_roll_number, s.roll_no),
            COALESCE(h.effective_date, DATE(i.created_at), CURDATE()),
            COALESCE(h.reason, 'Shift Transfer Request'),
            h.remarks,
            'pending_payment',
            h.changed_by_user_id
        FROM fee_invoices i
        JOIN students s ON s.id = i.student_id AND s.institution_id = i.institution_id
        JOIN student_admissions a ON a.student_id = i.student_id AND a.institution_id = i.institution_id AND a.status = 'active'
        LEFT JOIN student_admission_status_history h ON h.id = (
            SELECT h2.id
            FROM student_admission_status_history h2
            WHERE h2.institution_id = i.institution_id
              AND h2.student_id = i.student_id
              AND h2.admission_id = a.id
              AND h2.action_type IN ('transfer_shift', 'transfer_shift_request')
            ORDER BY h2.id DESC
            LIMIT 1
        )
        WHERE i.title = 'Shift Transfer Fee'
          AND i.status IN ('unpaid', 'partial', 'overdue')
          AND NOT EXISTS (
              SELECT 1
              FROM student_transfer_requests r
              WHERE r.institution_id = i.institution_id
                AND r.invoice_id = i.id
                AND r.transfer_type = 'shift'
          )
    ";

    return (bool)$conn->query($sql);
};
