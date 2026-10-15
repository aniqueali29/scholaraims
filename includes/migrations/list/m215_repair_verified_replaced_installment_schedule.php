<?php
/**
 * Repair the verified 26-SWT-1 schedule that was normalized from a custom
 * Rs. 20,000 first tuition amount plus four Rs. 5,000 installments into five
 * equal Rs. 8,000 installments when the student profile was edited.
 *
 * No invoice, payment, voucher, receipt, or assignment is deleted. The legacy
 * invoice lines are rebound to the current assignments and the still-unpaid
 * challan is corrected from installment 1/5 at Rs. 8,000 to installment 2/5
 * at Rs. 5,000.
 */
return function(mysqli $conn): bool {
    if (!$conn->begin_transaction()) {
        return false;
    }

    try {
        $find = $conn->prepare("SELECT current_tuition.id AS tuition_assignment_id,
                       current_admission.id AS admission_assignment_id,
                       wrong_invoice.id AS invoice_id,
                       wrong_item.id AS invoice_item_id
                FROM students s
                JOIN academic_sessions ses
                  ON ses.id = s.session_id AND ses.institution_id = s.institution_id
                JOIN student_fee_plan_assignments current_tuition
                  ON current_tuition.institution_id = s.institution_id
                 AND current_tuition.student_id = s.id
                 AND current_tuition.session_id = s.session_id
                 AND current_tuition.id = 21719
                 AND current_tuition.status = 'active'
                 AND current_tuition.billing_mode = 'installments'
                 AND current_tuition.installment_count = 5
                 AND ABS(current_tuition.first_installment_amount - 8000.00) < 0.01
                 AND ABS(current_tuition.recurring_amount - 8000.00) < 0.01
                 AND ABS(current_tuition.contract_net_amount - 40000.00) < 0.01
                JOIN student_fee_plan_assignments old_tuition
                  ON old_tuition.id = 18264
                 AND old_tuition.institution_id = current_tuition.institution_id
                 AND old_tuition.student_id = current_tuition.student_id
                 AND old_tuition.fee_plan_id = current_tuition.fee_plan_id
                 AND old_tuition.status = 'replaced'
                 AND old_tuition.installment_count = 5
                 AND ABS(old_tuition.first_installment_amount - 20000.00) < 0.01
                 AND ABS(old_tuition.recurring_amount - 5000.00) < 0.01
                JOIN student_fee_plan_assignments old_admission
                  ON old_admission.id = 18263
                 AND old_admission.institution_id = s.institution_id
                 AND old_admission.student_id = s.id
                 AND old_admission.status = 'replaced'
                JOIN student_fee_plan_assignments current_admission
                  ON current_admission.institution_id = old_admission.institution_id
                 AND current_admission.student_id = old_admission.student_id
                 AND current_admission.session_id = old_admission.session_id
                 AND current_admission.admission_id = old_admission.admission_id
                 AND current_admission.fee_plan_id = old_admission.fee_plan_id
                 AND current_admission.status = 'active'
                JOIN fee_invoices paid_package
                  ON paid_package.id = 132317
                 AND paid_package.institution_id = s.institution_id
                 AND paid_package.student_id = s.id
                 AND paid_package.status = 'paid'
                 AND ABS(paid_package.total_amount - 40000.00) < 0.01
                 AND ABS(paid_package.paid_amount - 40000.00) < 0.01
                JOIN fee_invoice_items paid_tuition_item
                  ON paid_tuition_item.id = 143790
                 AND paid_tuition_item.institution_id = s.institution_id
                 AND paid_tuition_item.invoice_id = paid_package.id
                 AND paid_tuition_item.fee_assignment_id = old_tuition.id
                 AND ABS(paid_tuition_item.amount - 20000.00) < 0.01
                 AND ABS(paid_tuition_item.paid_amount - 20000.00) < 0.01
                JOIN fee_invoice_items paid_admission_item
                  ON paid_admission_item.id = 143789
                 AND paid_admission_item.institution_id = s.institution_id
                 AND paid_admission_item.invoice_id = paid_package.id
                 AND paid_admission_item.fee_assignment_id = old_admission.id
                 AND ABS(paid_admission_item.amount - 20000.00) < 0.01
                 AND ABS(paid_admission_item.paid_amount - 20000.00) < 0.01
                JOIN fee_invoices wrong_invoice
                  ON wrong_invoice.id = 263875
                 AND wrong_invoice.institution_id = s.institution_id
                 AND wrong_invoice.student_id = s.id
                 AND wrong_invoice.fee_assignment_id = current_tuition.id
                 AND wrong_invoice.status = 'unpaid'
                 AND wrong_invoice.paid_amount = 0
                 AND wrong_invoice.installment_no = 1
                 AND wrong_invoice.installment_count = 5
                 AND ABS(wrong_invoice.total_amount - 8000.00) < 0.01
                 AND wrong_invoice.consumer_number = 'V-26070'
                JOIN fee_invoice_items wrong_item
                  ON wrong_item.id = 145573
                 AND wrong_item.institution_id = wrong_invoice.institution_id
                 AND wrong_item.invoice_id = wrong_invoice.id
                 AND wrong_item.fee_assignment_id = current_tuition.id
                 AND ABS(wrong_item.amount - 8000.00) < 0.01
                 AND wrong_item.paid_amount = 0
                WHERE s.roll_no = '26-SWT-1'
                  AND ses.name = '2026-2027'
                  AND NOT EXISTS (
                      SELECT 1 FROM fee_payments p
                      WHERE p.institution_id = wrong_invoice.institution_id
                        AND p.invoice_id = wrong_invoice.id
                        AND p.status = 'captured'
                  )
                FOR UPDATE");
        if (!$find || !$find->execute()) {
            throw new RuntimeException('Unable to verify the replaced installment schedule fingerprint.');
        }
        $row = $find->get_result()->fetch_assoc();
        $find->close();
        if (!$row) {
            $conn->commit();
            return true;
        }

        $tuitionAssignmentId = (int)$row['tuition_assignment_id'];
        $admissionAssignmentId = (int)$row['admission_assignment_id'];
        $invoiceId = (int)$row['invoice_id'];
        $invoiceItemId = (int)$row['invoice_item_id'];

        $rebindAdmission = $conn->prepare("UPDATE fee_invoice_items
            SET fee_assignment_id = ?
            WHERE id = 143789 AND institution_id = 1 AND fee_assignment_id = 18263");
        $rebindTuition = $conn->prepare("UPDATE fee_invoice_items
            SET fee_assignment_id = ?
            WHERE id = 143790 AND institution_id = 1 AND fee_assignment_id = 18264");
        $updateAssignment = $conn->prepare("UPDATE student_fee_plan_assignments
            SET first_installment_amount = 20000.00,
                recurring_amount = 5000.00,
                next_installment_no = 3,
                next_due_date = '2026-11-30'
            WHERE id = ? AND status = 'active'
              AND installment_count = 5
              AND ABS(first_installment_amount - 8000.00) < 0.01
              AND ABS(recurring_amount - 8000.00) < 0.01");
        $updateInvoice = $conn->prepare("UPDATE fee_invoices
            SET title = REPLACE(title, '(Installment 1/5)', '(Installment 2/5)'),
                billing_period_key = 'installment:2',
                installment_no = 2,
                total_amount = 5000.00
            WHERE id = ? AND status = 'unpaid' AND paid_amount = 0
              AND installment_no = 1 AND installment_count = 5
              AND ABS(total_amount - 8000.00) < 0.01");
        $updateItem = $conn->prepare("UPDATE fee_invoice_items
            SET amount = 5000.00
            WHERE id = ? AND invoice_id = ? AND paid_amount = 0
              AND ABS(amount - 8000.00) < 0.01");
        if (!$rebindAdmission || !$rebindTuition || !$updateAssignment || !$updateInvoice || !$updateItem) {
            throw new RuntimeException('Unable to prepare the verified installment repair.');
        }

        $rebindAdmission->bind_param('i', $admissionAssignmentId);
        $rebindTuition->bind_param('i', $tuitionAssignmentId);
        $updateAssignment->bind_param('i', $tuitionAssignmentId);
        $updateInvoice->bind_param('i', $invoiceId);
        $updateItem->bind_param('ii', $invoiceItemId, $invoiceId);
        foreach ([$rebindAdmission, $rebindTuition, $updateAssignment, $updateInvoice, $updateItem] as $statement) {
            if (!$statement->execute() || $statement->affected_rows !== 1) {
                throw new RuntimeException('The verified installment repair changed during execution; nothing was committed.');
            }
            $statement->close();
        }

        if (!$conn->commit()) {
            throw new RuntimeException('Unable to commit the verified installment repair.');
        }
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('m215 replaced installment schedule repair failed: ' . $e->getMessage());
        return false;
    }
};
