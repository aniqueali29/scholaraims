<?php
/**
 * Move the two verified schedules that remained before October after their
 * October installment was issued. No invoice, payment, or receipt is changed.
 */
return function(mysqli $conn): bool {
    $repairs = [
        [18302, 263872, '2026-07-21'],
        [20079, 263876, '2026-09-21'],
    ];

    if (!$conn->begin_transaction()) return false;
    try {
        $verify = $conn->prepare("SELECT a.id
            FROM student_fee_plan_assignments a
            JOIN fee_invoices i
              ON i.institution_id = a.institution_id
             AND i.fee_assignment_id = a.id
            WHERE a.institution_id = 1
              AND a.session_id = 3
              AND a.id = ?
              AND a.status = 'active'
              AND a.billing_mode = 'installments'
              AND a.next_installment_no = 3
              AND a.next_due_date = ?
              AND i.id = ?
              AND i.installment_no = 2
              AND i.installment_count = 8
              AND i.due_date = '2026-10-31'
              AND i.status = 'unpaid'
              AND i.paid_amount = 0
              AND i.billing_run_key IS NOT NULL
              AND NOT EXISTS (
                  SELECT 1 FROM fee_invoices duplicate
                  WHERE duplicate.institution_id = a.institution_id
                    AND duplicate.fee_assignment_id = a.id
                    AND duplicate.billing_period_key = 'installment:3'
                    AND duplicate.status NOT IN ('cancelled', 'exempted')
              )
            FOR UPDATE");
        $update = $conn->prepare("UPDATE student_fee_plan_assignments
            SET next_due_date = '2026-11-30'
            WHERE institution_id = 1 AND id = ?
              AND next_installment_no = 3 AND next_due_date = ?");
        if (!$verify || !$update) throw new RuntimeException('Unable to prepare schedule repair.');

        foreach ($repairs as [$assignmentId, $invoiceId, $staleDue]) {
            $verify->bind_param('isi', $assignmentId, $staleDue, $invoiceId);
            if (!$verify->execute()) throw new RuntimeException('Unable to verify schedule repair.');
            if (!$verify->get_result()->fetch_assoc()) continue;

            $update->bind_param('is', $assignmentId, $staleDue);
            if (!$update->execute() || $update->affected_rows !== 1) {
                throw new RuntimeException('Verified schedule changed during repair.');
            }
        }
        $verify->close();
        $update->close();
        if (!$conn->commit()) throw new RuntimeException('Unable to commit schedule repair.');
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('m216 monthly schedule repair failed: ' . $e->getMessage());
        return false;
    }
};
