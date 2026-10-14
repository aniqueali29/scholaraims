<?php
/**
 * Correct two verified 2026-2027 tuition schedules that were manually
 * configured as seven remaining payments after a Rs. 10,000 initial payment.
 *
 * The initial voucher represents installments 1-2 of the original eight-part
 * contract. This migration only corrects schedule metadata; it does not delete
 * or replace invoices, vouchers, payments, receipts, amounts paid, or due dates.
 */
return function(mysqli $conn): bool {
    if (!$conn->begin_transaction()) {
        return false;
    }

    try {
        $find = $conn->prepare("SELECT a.id AS assignment_id, i.id AS invoice_id
            FROM fee_invoices i
            JOIN student_fee_plan_assignments a
              ON a.institution_id = i.institution_id
             AND a.id = i.fee_assignment_id
            JOIN students s
              ON s.institution_id = i.institution_id
             AND s.id = i.student_id
            JOIN academic_sessions ses
              ON ses.institution_id = i.institution_id
             AND ses.id = i.session_id
            WHERE i.id IN (263866, 263868)
              AND ses.name = '2026-2027'
              AND ((i.id = 263866 AND s.roll_no = 'PA-26-033031')
                OR (i.id = 263868 AND s.roll_no = '26-CT-28'))
              AND a.status = 'active'
              AND a.billing_mode = 'installments'
              AND a.installment_count = 7
              AND ABS(a.first_installment_amount - 10000.00) < 0.01
              AND ABS(a.contract_net_amount - 40000.00) < 0.01
              AND i.installment_no = 1
              AND i.installment_count = 7
              AND ABS(i.total_amount - 10000.00) < 0.01
              AND i.title LIKE '%(Installment 1/7)'
            FOR UPDATE");
        if (!$find || !$find->execute()) {
            throw new RuntimeException('Unable to identify the verified admission installment schedules.');
        }
        $rows = $find->get_result()->fetch_all(MYSQLI_ASSOC);
        $find->close();

        $updateAssignment = $conn->prepare("UPDATE student_fee_plan_assignments
            SET installment_count = 8,
                recurring_amount = 5000.00,
                next_installment_no = 3
            WHERE id = ?
              AND status = 'active'
              AND installment_count = 7
              AND next_installment_no = 2");
        $updateInvoice = $conn->prepare("UPDATE fee_invoices
            SET installment_count = 8,
                billing_period_key = 'installments:1-2',
                title = REPLACE(title, '(Installment 1/7)', '(Installment 1-2/8)')
            WHERE id = ?
              AND installment_no = 1
              AND installment_count = 7");
        if (!$updateAssignment || !$updateInvoice) {
            throw new RuntimeException('Unable to prepare the verified admission installment correction.');
        }

        foreach ($rows as $row) {
            $assignmentId = (int)$row['assignment_id'];
            $invoiceId = (int)$row['invoice_id'];

            $updateAssignment->bind_param('i', $assignmentId);
            if (!$updateAssignment->execute() || $updateAssignment->affected_rows !== 1) {
                throw new RuntimeException('Unable to correct the verified installment assignment.');
            }

            $updateInvoice->bind_param('i', $invoiceId);
            if (!$updateInvoice->execute() || $updateInvoice->affected_rows !== 1) {
                throw new RuntimeException('Unable to correct the verified installment invoice metadata.');
            }
        }
        $updateAssignment->close();
        $updateInvoice->close();

        if (!$conn->commit()) {
            throw new RuntimeException('Unable to commit the verified admission installment correction.');
        }
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('m210 verified installment schedule correction failed: ' . $e->getMessage());
        return false;
    }
};
