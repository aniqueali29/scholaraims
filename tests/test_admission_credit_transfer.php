<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionCreditTransferService.php';

function credit_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "[PASS] {$message}\n";
}

$institutionId = 1;
$prefix = 'DEV_TEST_ACREDIT_' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
$studentId = 0;
$sourceAdmissionId = 0;
$targetAdmissionId = 0;
$planIds = [];
$assignmentIds = [];
$invoiceIds = [];

try {
    $sessions = $conn->query("SELECT id FROM academic_sessions WHERE institution_id={$institutionId} ORDER BY id LIMIT 2")->fetch_all(MYSQLI_ASSOC);
    $department = $conn->query("SELECT id FROM departments WHERE institution_id={$institutionId} ORDER BY id LIMIT 1")->fetch_assoc();
    $class = $conn->query("SELECT id,class_name FROM academic_classes WHERE institution_id={$institutionId} AND is_active=1 ORDER BY sequence_no,id LIMIT 1")->fetch_assoc();
    $user = $conn->query("SELECT id FROM users WHERE institution_id={$institutionId} ORDER BY id LIMIT 1")->fetch_assoc();
    credit_assert(count($sessions) >= 2 && (bool)$department && (bool)$class && (bool)$user, 'Admission credit fixtures resolved');

    $sourceSessionId = (int)$sessions[0]['id'];
    $targetSessionId = (int)$sessions[1]['id'];
    $departmentId = (int)$department['id'];
    $classId = (int)$class['id'];
    $className = (string)$class['class_name'];
    $userId = (int)$user['id'];
    $roll = $prefix . '_NEW';
    $name = 'DEV_TEST Admission Credit';

    $student = $conn->prepare("INSERT INTO students (institution_id,roll_no,name,session_id,department_id,technology_id,class_name,section,shift,admission_type,status) VALUES (?,?,?,?,?,NULL,?,'A','Morning','readmission','active')");
    $student->bind_param('issiis', $institutionId, $roll, $name, $targetSessionId, $departmentId, $className);
    credit_assert($student->execute(), 'Admission credit student created');
    $studentId = (int)$student->insert_id;
    $student->close();

    $sourceRoll = $prefix . '_OLD';
    $sourceKey = strtolower($prefix . '_source');
    $source = $conn->prepare("INSERT INTO student_admissions (institution_id,student_id,roll_number,academic_session_id,department_id,academic_class_id,class_name,section,admission_type,shift,status,admission_date,legacy_import_key,remarks) VALUES (?,?,?,?,?,?,?,'A','regular','Morning','re_admitted','2024-07-01',?,'DEV_TEST source admission')");
    $source->bind_param('iisiiiss', $institutionId, $studentId, $sourceRoll, $sourceSessionId, $departmentId, $classId, $className, $sourceKey);
    credit_assert($source->execute(), 'Historical admission created');
    $sourceAdmissionId = (int)$source->insert_id;
    $source->close();

    $targetKey = strtolower($prefix . '_target');
    $target = $conn->prepare("INSERT INTO student_admissions (institution_id,student_id,roll_number,academic_session_id,department_id,academic_class_id,class_name,section,admission_type,shift,status,admission_date,previous_admission_id,legacy_import_key,remarks) VALUES (?,?,?,?,?,?,?,'A','readmission','Morning','active','2026-11-03',?,?,'DEV_TEST linked readmission')");
    $target->bind_param('iisiiisis', $institutionId, $studentId, $roll, $targetSessionId, $departmentId, $classId, $className, $sourceAdmissionId, $targetKey);
    credit_assert($target->execute(), 'Linked readmission created');
    $targetAdmissionId = (int)$target->insert_id;
    $target->close();

    $createPlan = function (string $suffix, int $sessionId) use ($conn, $institutionId, $prefix, &$planIds): int {
        $name = $prefix . '_' . $suffix;
        $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id,name,plan_type,total_amount,session_id,is_active) VALUES (?,?,'admission',30000,?,1)");
        $stmt->bind_param('isi', $institutionId, $name, $sessionId);
        credit_assert($stmt->execute(), "{$suffix} fee plan created");
        $id = (int)$stmt->insert_id;
        $stmt->close();
        $planIds[] = $id;
        return $id;
    };
    $sourcePlanId = $createPlan('SOURCE', $sourceSessionId);
    $targetPlanId = $createPlan('TARGET', $targetSessionId);
    $targetAdmissionPlanId = $createPlan('TARGET_ADMISSION', $targetSessionId);

    $createAssignment = function (int $admissionId, int $sessionId, int $planId, string $purpose) use ($conn, $institutionId, $studentId, &$assignmentIds): int {
        $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id,session_id,admission_id,student_id,fee_plan_id,financial_purpose,billing_mode,status,contract_gross_amount,contract_net_amount) VALUES (?,?,?,?,?,?,'annual','active',30000,30000)");
        $stmt->bind_param('iiiiis', $institutionId, $sessionId, $admissionId, $studentId, $planId, $purpose);
        credit_assert($stmt->execute(), 'Admission fee assignment created');
        $id = (int)$stmt->insert_id;
        $stmt->close();
        $assignmentIds[] = $id;
        return $id;
    };
    $sourceAssignmentId = $createAssignment($sourceAdmissionId, $sourceSessionId, $sourcePlanId, 'admission');
    $targetAssignmentId = $createAssignment($targetAdmissionId, $targetSessionId, $targetPlanId, 'tuition');
    $targetAdmissionAssignmentId = $createAssignment($targetAdmissionId, $targetSessionId, $targetAdmissionPlanId, 'admission');

    $createInvoice = function (int $sessionId, int $planId, int $assignmentId, string $suffix, float $total, float $paid, string $status, string $dueDate) use ($conn, $institutionId, $studentId, $prefix, &$invoiceIds): int {
        $title = $prefix . ' ' . $suffix;
        $period = strtolower($suffix) . '-admission';
        $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,fee_plan_id,fee_assignment_id,billing_period_key,charge_scope,title,due_date,total_amount,paid_amount,status) VALUES (?,?,?,?,?,?,'standalone',?,?,?,?,?)");
        $stmt->bind_param('iiiiisssdds', $institutionId, $sessionId, $studentId, $planId, $assignmentId, $period, $title, $dueDate, $total, $paid, $status);
        credit_assert($stmt->execute(), "{$suffix} admission invoice created");
        $id = (int)$stmt->insert_id;
        $stmt->close();
        $invoiceIds[] = $id;
        return $id;
    };
    $sourceInvoiceId = $createInvoice($sourceSessionId, $sourcePlanId, $sourceAssignmentId, 'SOURCE', 30000.0, 10000.0, 'partial', '2024-07-31');
    $paidAdmissionInvoiceId = $createInvoice($targetSessionId, $targetAdmissionPlanId, $targetAdmissionAssignmentId, '2026 ADMISSION', 20000.0, 20000.0, 'paid', '2026-08-01');
    $septemberInvoiceId = $createInvoice($targetSessionId, $targetPlanId, $targetAssignmentId, 'SEPTEMBER', 5000.0, 0.0, 'unpaid', '2026-09-10');
    $octoberInvoiceId = $createInvoice($targetSessionId, $targetPlanId, $targetAssignmentId, 'OCTOBER', 5000.0, 0.0, 'unpaid', '2026-10-10');

    $item = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_assignment_id,fee_head_title,amount,paid_amount) VALUES (?,?,?,'Admission Fee',30000,?)");
    $sourcePaid = 10000.0;
    $item->bind_param('iiid', $institutionId, $sourceInvoiceId, $sourceAssignmentId, $sourcePaid);
    credit_assert($item->execute(), 'Historical invoice item created');
    $item->close();
    $conn->query("UPDATE fee_invoices SET fee_plan_id=NULL, fee_assignment_id=NULL, title='1st Year - Admission & Tuition' WHERE id={$sourceInvoiceId}");
    $conn->query("UPDATE fee_invoice_items SET fee_assignment_id=NULL WHERE invoice_id={$sourceInvoiceId} AND institution_id={$institutionId}");
    credit_assert($conn->affected_rows === 1, 'Legacy historical admission invoice detached from modern fee assignments');
    $admissionItem = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_assignment_id,fee_head_title,amount,paid_amount) VALUES (?,?,?,'Readmission Fee',20000,20000)");
    $admissionItem->bind_param('iii', $institutionId, $paidAdmissionInvoiceId, $targetAdmissionAssignmentId);
    credit_assert($admissionItem->execute(), 'Current Rs. 20,000 admission fee item created');
    $admissionItem->close();
    $targetItem = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_assignment_id,fee_head_title,amount,paid_amount) VALUES (?,?,?,'Monthly Tuition',5000,0)");
    $targetItem->bind_param('iii', $institutionId, $septemberInvoiceId, $targetAssignmentId);
    credit_assert($targetItem->execute(), 'September installment item created');
    $targetItem->bind_param('iii', $institutionId, $octoberInvoiceId, $targetAssignmentId);
    credit_assert($targetItem->execute(), 'October installment item created');
    $targetItem->close();

    $payment = $conn->prepare("INSERT INTO fee_payments (institution_id,session_id,invoice_id,student_id,amount,payment_method,transaction_ref,request_key,payment_date,recorded_by,status,notes) VALUES (?,?,?,?,10000,'cash',?,?,'2024-07-01',?,'captured','DEV_TEST original cash receipt')");
    $transactionRef = $prefix . '_RECEIPT';
    $paymentKey = strtolower($prefix . '_payment');
    $payment->bind_param('iiiissi', $institutionId, $sourceSessionId, $sourceInvoiceId, $studentId, $transactionRef, $paymentKey, $userId);
    credit_assert($payment->execute(), 'Original Rs. 10,000 cash receipt created');
    $payment->close();
    $currentPayment = $conn->prepare("INSERT INTO fee_payments (institution_id,session_id,invoice_id,student_id,amount,payment_method,transaction_ref,request_key,payment_date,recorded_by,status,notes) VALUES (?,?,?,?,20000,'cash',?,?,'2026-11-03',?,'captured','DEV_TEST current admission cash receipt')");
    $currentTransactionRef = $prefix . '_CURRENT_RECEIPT';
    $currentPaymentKey = strtolower($prefix . '_current_payment');
    $currentPayment->bind_param('iiiissi', $institutionId, $targetSessionId, $paidAdmissionInvoiceId, $studentId, $currentTransactionRef, $currentPaymentKey, $userId);
    credit_assert($currentPayment->execute(), 'Current Rs. 20,000 admission cash receipt created');
    $currentPayment->close();

    $service = new AdmissionCreditTransferService($conn, $institutionId, new DateTimeZone('Asia/Karachi'));
    $options = $service->getOptions($studentId, $targetAdmissionId);
    credit_assert(count($options['source_invoices'] ?? []) === 1 && count($options['target_invoices'] ?? []) === 2, 'Legacy historical credit and configured readmission installments are selectable');

    $requestKey = strtolower($prefix . '_transfer_' . bin2hex(random_bytes(4)));
    $allocations = [
        ['target_invoice_id' => $septemberInvoiceId, 'amount' => 5000.0],
        ['target_invoice_id' => $octoberInvoiceId, 'amount' => 5000.0],
    ];
    $result = $service->transfer($studentId, $sourceInvoiceId, $allocations, '2026-11-03', 'Carry verified 2024 admission payment into 2026 readmission installments.', $requestKey, $userId);
    credit_assert(!empty($result['success']) && abs((float)$result['amount'] - 10000.0) < 0.001, 'Rs. 10,000 historical credit transfers successfully');

    $sourceInvoice = $conn->query("SELECT paid_amount,status FROM fee_invoices WHERE id={$sourceInvoiceId}")->fetch_assoc();
    $targetInvoices = $conn->query("SELECT id,paid_amount,status FROM fee_invoices WHERE id IN ({$septemberInvoiceId},{$octoberInvoiceId}) ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    credit_assert($sourceInvoice['status'] === 'cancelled' && (float)$sourceInvoice['paid_amount'] === 10000.0, 'Historical invoice is retired without erasing its receipt');
    credit_assert(count($targetInvoices) === 2 && array_reduce($targetInvoices, static fn(bool $ok, array $invoice): bool => $ok && $invoice['status'] === 'paid' && (float)$invoice['paid_amount'] === 5000.0, true), 'September and October installments each receive Rs. 5,000');
    $targetItemPaid = (float)$conn->query("SELECT COALESCE(SUM(paid_amount),0) FROM fee_invoice_items WHERE invoice_id IN ({$septemberInvoiceId},{$octoberInvoiceId})")->fetch_row()[0];
    credit_assert($targetItemPaid === 10000.0, 'Readmission installment item allocations match the transferred credit');
    $allocationCount = (int)$conn->query("SELECT COUNT(*) FROM student_admission_credit_transfer_allocations allocation JOIN student_admission_credit_transfers transfer ON transfer.id=allocation.transfer_id WHERE transfer.institution_id={$institutionId} AND transfer.student_id={$studentId}")->fetch_row()[0];
    credit_assert($allocationCount === 2, 'Each invoice allocation has immutable transfer evidence');
    $capturedCash = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM fee_payments WHERE institution_id={$institutionId} AND student_id={$studentId} AND status='captured'")->fetch_row()[0];
    credit_assert($capturedCash === 30000.0, 'Cash ledger remains Rs. 10,000 historical plus Rs. 20,000 current, with no duplicate credit cash');

    $replay = $service->transfer($studentId, $sourceInvoiceId, $allocations, '2026-11-03', 'Carry verified 2024 admission payment into 2026 readmission installments.', $requestKey, $userId);
    $targetPaidAfterReplay = (float)$conn->query("SELECT COALESCE(SUM(paid_amount),0) FROM fee_invoices WHERE id IN ({$septemberInvoiceId},{$octoberInvoiceId})")->fetch_row()[0];
    $transferCount = (int)$conn->query("SELECT COUNT(*) FROM student_admission_credit_transfers WHERE institution_id={$institutionId} AND student_id={$studentId}")->fetch_row()[0];
    credit_assert(!empty($replay['success']) && $targetPaidAfterReplay === 10000.0 && $transferCount === 1, 'Retry is idempotent and cannot apply credit twice');
} finally {
    if ($studentId > 0) {
        $conn->query("DELETE allocation FROM student_admission_credit_transfer_allocations allocation JOIN student_admission_credit_transfers transfer ON transfer.id=allocation.transfer_id WHERE transfer.institution_id={$institutionId} AND transfer.student_id={$studentId}");
        $conn->query("DELETE FROM student_admission_credit_transfers WHERE institution_id={$institutionId} AND student_id={$studentId}");
        $conn->query("DELETE FROM student_admission_status_history WHERE institution_id={$institutionId} AND student_id={$studentId}");
        $conn->query("DELETE FROM fee_payments WHERE institution_id={$institutionId} AND student_id={$studentId}");
        $conn->query("DELETE FROM fee_invoice_items WHERE institution_id={$institutionId} AND invoice_id IN (SELECT id FROM fee_invoices WHERE institution_id={$institutionId} AND student_id={$studentId})");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id={$institutionId} AND student_id={$studentId}");
        $conn->query("DELETE FROM student_fee_plan_assignments WHERE institution_id={$institutionId} AND student_id={$studentId}");
        $conn->query("DELETE FROM student_admission_roll_history WHERE institution_id={$institutionId} AND student_id={$studentId}");
        $conn->query("DELETE FROM student_admissions WHERE institution_id={$institutionId} AND student_id={$studentId}");
        $conn->query("DELETE FROM students WHERE institution_id={$institutionId} AND id={$studentId}");
    }
    foreach ($planIds as $planId) $conn->query("DELETE FROM fee_plans WHERE institution_id={$institutionId} AND id=" . (int)$planId);
}

echo "Admission credit transfer checks completed.\n";
