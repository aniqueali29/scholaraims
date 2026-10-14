<?php
/**
 * Correct the two verified 2026-2027 admission schedules where one Rs. 10,000
 * tuition voucher represents installments 1-2 of an eight-installment contract.
 * No invoices, payments, voucher references, amounts, or receipts are removed.
 */
return function(mysqli $conn): bool {
    if (!$conn->begin_transaction()) {
        return false;
    }

    try {
        $find = $conn->prepare("SELECT a.id AS assignment_id, i.id AS invoice_id
            FROM student_fee_plan_assignments a
            JOIN fee_invoices i
              ON i.institution_id = a.institution_id
             AND i.fee_assignment_id = a.id
            JOIN students s
              ON s.institution_id = a.institution_id
             AND s.id = a.student_id
            JOIN academic_sessions ses
              ON ses.institution_id = a.institution_id
             AND ses.id = a.session_id
            WHERE ses.name = '2026-2027'
              AND s.roll_no IN ('26-CT-28', 'PA-26-033031')
              AND a.status = 'active'
              AND a.billing_mode = 'installments'
              AND a.installment_count = 7
              AND ABS(a.first_installment_amount - 10000.00) < 0.01
              AND ABS(a.recurring_amount - 5000.00) < 0.01
              AND ABS(a.contract_net_amount - 40000.00) < 0.01
              AND i.installment_no = 1
              AND i.installment_count = 7
              AND ABS(i.total_amount - 10000.00) < 0.01
              AND i.title LIKE '%(Installment 1/7)'
            FOR UPDATE");
        if (!$find || !$find->execute()) {
            throw new RuntimeException('Unable to identify the verified installment schedules.');
        }
        $rows = $find->get_result()->fetch_all(MYSQLI_ASSOC);
        $find->close();

        $updateAssignment = $conn->prepare("UPDATE student_fee_plan_assignments
            SET installment_count = 8, next_installment_no = 3
            WHERE id = ? AND installment_count = 7 AND next_installment_no = 2");
        $updateInvoice = $conn->prepare("UPDATE fee_invoices
            SET installment_count = 8,
                billing_period_key = 'installments:1-2',
                title = REPLACE(title, '(Installment 1/7)', '(Installment 1-2/8)')
            WHERE id = ? AND installment_no = 1 AND installment_count = 7");
        if (!$updateAssignment || !$updateInvoice) {
            throw new RuntimeException('Unable to prepare the verified installment correction.');
        }

        foreach ($rows as $row) {
            $assignmentId = (int)$row['assignment_id'];
            $invoiceId = (int)$row['invoice_id'];
            $updateAssignment->bind_param('i', $assignmentId);
            if (!$updateAssignment->execute()) {
                throw new RuntimeException('Unable to correct the installment assignment.');
            }
            $updateInvoice->bind_param('i', $invoiceId);
            if (!$updateInvoice->execute()) {
                throw new RuntimeException('Unable to correct the installment invoice metadata.');
            }
        }
        $updateAssignment->close();
        $updateInvoice->close();

        if (!$conn->commit()) {
            throw new RuntimeException('Unable to commit the installment correction.');
        }
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('m209 installment range correction failed: ' . $e->getMessage());
        return false;
    }
};
