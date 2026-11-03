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

    $createAssignment = function (int $admissionId, int $sessionId, int $planId) use ($conn, $institutionId, $studentId, &$assignmentIds): int {
        $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id,session_id,admission_id,student_id,fee_plan_id,financial_purpose,billing_mode,status,contract_gross_amount,contract_net_amount) VALUES (?,?,?,?,?,'admission','annual','active',30000,30000)");
        $stmt->bind_param('iiiii', $institutionId, $sessionId, $admissionId, $studentId, $planId);
        credit_assert($stmt->execute(), 'Admission fee assignment created');
        $id = (int)$stmt->insert_id;
        $stmt->close();
        $assignmentIds[] = $id;
        return $id;
    };
    $sourceAssignmentId = $createAssignment($sourceAdmissionId, $sourceSessionId, $sourcePlanId);
    $targetAssignmentId = $createAssignment($targetAdmissionId, $targetSessionId, $targetPlanId);

    $createInvoice = function (int $sessionId, int $planId, int $assignmentId, string $suffix, float $paid, string $status) use ($conn, $institutionId, $studentId, $prefix, &$invoiceIds): int {
        $title = $prefix . ' ' . $suffix;
        $period = strtolower($suffix) . '-admission';
        $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,fee_plan_id,fee_assignment_id,billing_period_key,charge_scope,title,due_date,total_amount,paid_amount,status) VALUES (?,?,?,?,?,?,'standalone',?,'2026-11-30',30000,?,?)");
        $stmt->bind_param('iiiiissds', $institutionId, $sessionId, $studentId, $planId, $assignmentId, $period, $title, $paid, $status);
        credit_assert($stmt->execute(), "{$suffix} admission invoice created");
        $id = (int)$stmt->insert_id;
        $stmt->close();
        $invoiceIds[] = $id;
        return $id;
    };
    $sourceInvoiceId = $createInvoice($sourceSessionId, $sourcePlanId, $sourceAssignmentId, 'SOURCE', 10000.0, 'partial');
    $targetInvoiceId = $createInvoice($targetSessionId, $targetPlanId, $targetAssignmentId, 'TARGET', 0.0, 'unpaid');

    $item = $conn->prepare("INSERT INTO fee_invoice_items (institution_id,invoice_id,fee_assignment_id,fee_head_title,amount,paid_amount) VALUES (?,?,?,'Admission Fee',30000,?)");
    $sourcePaid = 10000.0;
    $item->bind_param('iiid', $institutionId, $sourceInvoiceId, $sourceAssignmentId, $sourcePaid);
    credit_assert($item->execute(), 'Historical invoice item created');
    $targetPaid = 0.0;
    $item->bind_param('iiid', $institutionId, $targetInvoiceId, $targetAssignmentId, $targetPaid);
    credit_assert($item->execute(), 'Readmission invoice item created');
    $item->close();

    $payment = $conn->prepare("INSERT INTO fee_payments (institution_id,session_id,invoice_id,student_id,amount,payment_method,transaction_ref,request_key,payment_date,recorded_by,status,notes) VALUES (?,?,?,?,10000,'cash',?,?,'2024-07-01',?,'captured','DEV_TEST original cash receipt')");
    $transactionRef = $prefix . '_RECEIPT';
    $paymentKey = strtolower($prefix . '_payment');
    $payment->bind_param('iiiissi', $institutionId, $sourceSessionId, $sourceInvoiceId, $studentId, $transactionRef, $paymentKey, $userId);
    credit_assert($payment->execute(), 'Original Rs. 10,000 cash receipt created');
    $payment->close();

    $service = new AdmissionCreditTransferService($conn, $institutionId, new DateTimeZone('Asia/Karachi'));
    $options = $service->getOptions($studentId, $targetAdmissionId);
    credit_assert(count($options['source_invoices'] ?? []) === 1 && count($options['target_invoices'] ?? []) === 1, 'Linked source and target admission invoices are selectable');

    $requestKey = strtolower($prefix . '_transfer_' . bin2hex(random_bytes(4)));
    $result = $service->transfer($studentId, $sourceInvoiceId, $targetInvoiceId, '2026-11-03', 'Carry verified 2024 admission payment into 2026 readmission.', $requestKey, $userId);
    credit_assert(!empty($result['success']) && abs((float)$result['amount'] - 10000.0) < 0.001, 'Rs. 10,000 historical credit transfers successfully');

    $sourceInvoice = $conn->query("SELECT paid_amount,status FROM fee_invoices WHERE id={$sourceInvoiceId}")->fetch_assoc();
    $targetInvoice = $conn->query("SELECT paid_amount,status FROM fee_invoices WHERE id={$targetInvoiceId}")->fetch_assoc();
    credit_assert($sourceInvoice['status'] === 'cancelled' && (float)$sourceInvoice['paid_amount'] === 10000.0, 'Historical invoice is retired without erasing its receipt');
    credit_assert($targetInvoice['status'] === 'partial' && (float)$targetInvoice['paid_amount'] === 10000.0, 'Readmission invoice shows Rs. 10,000 of Rs. 30,000 paid');
    $targetItemPaid = (float)$conn->query("SELECT paid_amount FROM fee_invoice_items WHERE invoice_id={$targetInvoiceId}")->fetch_row()[0];
    credit_assert($targetItemPaid === 10000.0, 'Readmission invoice item allocation matches the transferred credit');
    $capturedCash = (float)$conn->query("SELECT COALESCE(SUM(amount),0) FROM fee_payments WHERE institution_id={$institutionId} AND student_id={$studentId} AND status='captured'")->fetch_row()[0];
    credit_assert($capturedCash === 10000.0, 'Credit transfer does not create duplicate cash collection');

    $replay = $service->transfer($studentId, $sourceInvoiceId, $targetInvoiceId, '2026-11-03', 'Carry verified 2024 admission payment into 2026 readmission.', $requestKey, $userId);
    $targetPaidAfterReplay = (float)$conn->query("SELECT paid_amount FROM fee_invoices WHERE id={$targetInvoiceId}")->fetch_row()[0];
    $transferCount = (int)$conn->query("SELECT COUNT(*) FROM student_admission_credit_transfers WHERE institution_id={$institutionId} AND student_id={$studentId}")->fetch_row()[0];
    credit_assert(!empty($replay['success']) && $targetPaidAfterReplay === 10000.0 && $transferCount === 1, 'Retry is idempotent and cannot apply credit twice');
} finally {
    if ($studentId > 0) {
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
