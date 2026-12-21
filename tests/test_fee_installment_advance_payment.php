<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';
require_once __DIR__ . '/../includes/EmergencyReceiptService.php';

$suffix = 'ADV_' . bin2hex(random_bytes(4));
$institutionId = $sessionId = $departmentId = $technologyId = $studentId = 0;
$planId = $assignmentId = $userId = 0;
$emergencyBatchId = $emergencyReceiptId = $studentCreditId = 0;
$invoiceIds = [];
$paymentIds = [];
$failures = 0;

function advance_payment_assert(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) $failures++;
}

try {
    $institutionName = "DEV_TEST_Advance_{$suffix}";
    $email = strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, currency_code, challan_sequence_scope) VALUES (?, ?, 'approved', 'PKR', 'institution')");
    $stmt->bind_param('ss', $institutionName, $email);
    $stmt->execute();
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $sessionName = "DEV_TEST_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $stmt->execute();
    $sessionId = (int)$stmt->insert_id;
    $stmt->close();
    $conn->query("UPDATE institutions SET active_session_id = {$sessionId} WHERE id = {$institutionId}");
    $conn->query("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES ({$institutionId}, '1st Year', 1, 1, 1)");

    $departmentName = "DEV_TEST_Dept_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name, created_at) VALUES (?, ?, NOW())');
    $stmt->bind_param('is', $institutionId, $departmentName);
    $stmt->execute();
    $departmentId = (int)$stmt->insert_id;
    $stmt->close();
    $technologyName = "DEV_TEST_Tech_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO technologies (dept_id, name, created_at) VALUES (?, ?, NOW())');
    $stmt->bind_param('is', $departmentId, $technologyName);
    $stmt->execute();
    $technologyId = (int)$stmt->insert_id;
    $stmt->close();

    $rollNo = "DEV_TEST_{$suffix}";
    $studentName = "Advance Student {$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, '1st Year', 'A', 'active')");
    $stmt->bind_param('iiiss', $institutionId, $sessionId, $technologyId, $rollNo, $studentName);
    $stmt->execute();
    $studentId = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, academic_session_id, roll_number, department_id, technology_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key) VALUES (?, ?, ?, ?, ?, ?, '1st Year', 'A', 'regular', 'Morning', 'active', CURDATE(), CONCAT('DEV_TEST_',UUID()))");
    $stmt->bind_param('iiisii', $institutionId, $studentId, $sessionId, $rollNo, $departmentId, $technologyId);
    $stmt->execute();
    $stmt->close();

    $password = password_hash('Pass123!', PASSWORD_BCRYPT);
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, 'Advance Test Admin', ?, ?, 'admin')");
    $stmt->bind_param('iss', $institutionId, $email, $password);
    $stmt->execute();
    $userId = (int)$stmt->insert_id;
    $stmt->close();

    $planName = "DEV_TEST_Tuition_{$suffix}";
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, plan_type, total_amount, is_active) VALUES (?, ?, ?, 'tuition', 10000.00, 1)");
    $stmt->bind_param('iis', $institutionId, $sessionId, $planName);
    $stmt->execute();
    $planId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, academic_year_no, sort_order) VALUES (?, 'Tuition fee', 10000.00, 1, 1)");
    $stmt->bind_param('i', $planId);
    $stmt->execute();
    $stmt->close();

    $firstDueDate = (new DateTimeImmutable('today'))->modify('+7 days')->format('Y-m-d');
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments
        (institution_id, session_id, student_id, fee_plan_id, billing_mode, installment_count, first_installment_amount, recurring_amount, interval_months, first_due_date, next_installment_no, next_due_date, status, contract_gross_amount, contract_discount_amount, contract_net_amount)
        VALUES (?, ?, ?, ?, 'installments', 2, 5000.00, 5000.00, 1, ?, 1, ?, 'active', 10000.00, 0.00, 10000.00)");
    $stmt->bind_param('iiiiss', $institutionId, $sessionId, $studentId, $planId, $firstDueDate, $firstDueDate);
    $stmt->execute();
    $assignmentId = (int)$stmt->insert_id;
    $stmt->close();

    $institution = ['institution_name' => $institutionName];
    $invoiceService = new FeeInvoiceService($conn, $institutionId, $sessionId);
    $first = $invoiceService->createAssignmentCharge($studentId, $assignmentId, 'scheduled', 0.0, $firstDueDate, $userId, $email, $institution);
    advance_payment_assert(($first['status'] ?? '') === 'success', 'Initial Rs. 5,000 installment is issued. ' . ($first['message'] ?? ''));
    $firstInvoiceId = (int)($first['invoice_id'] ?? 0);
    if ($firstInvoiceId > 0) $invoiceIds[] = $firstInvoiceId;
    $firstConsumerNumber = (string)($conn->query("SELECT consumer_number FROM fee_invoices WHERE id = {$firstInvoiceId} AND institution_id = {$institutionId}")->fetch_column() ?: '');

    $admissionConsumerNumber = 'DEV-ADM-' . $suffix;
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,title,due_date,total_amount,paid_amount,status,consumer_number) VALUES (?,?,?,'DEV_TEST Admission Fee',CURDATE(),20000.00,0.00,'unpaid',?)");
    $stmt->bind_param('iiis',$institutionId,$sessionId,$studentId,$admissionConsumerNumber);
    $stmt->execute(); $admissionInvoiceId=(int)$stmt->insert_id; $stmt->close();
    $invoiceIds[]=$admissionInvoiceId;

    $batchCode = 'FB-TEST-' . $suffix;
    $receiptCode = 'F-' . substr(str_pad((string)random_int(1, 99999), 5, '0', STR_PAD_LEFT), -5);
    $stmt = $conn->prepare("INSERT INTO emergency_receipt_batches (institution_id,session_id,batch_code,serial_start,serial_end,quantity,issued_by) VALUES (?,?,?,1,1,1,?)");
    $stmt->bind_param('iisi', $institutionId, $sessionId, $batchCode, $userId);
    $stmt->execute(); $emergencyBatchId = (int)$stmt->insert_id; $stmt->close();
    $stmt = $conn->prepare("INSERT INTO emergency_receipts (institution_id,batch_id,receipt_code,verification_code,status) VALUES (?,?,?,'TESTCODE1234','available')");
    $stmt->bind_param('iis', $institutionId, $emergencyBatchId, $receiptCode);
    $stmt->execute(); $emergencyReceiptId = (int)$stmt->insert_id; $stmt->close();
    $provisionalReference = 'PA-' . $suffix;
    $admissionFormNo = 'AF-' . $suffix;
    $stmt = $conn->prepare("UPDATE students SET status='pending_payment',roll_no=? WHERE id=? AND institution_id=?");
    $stmt->bind_param('sii',$provisionalReference,$studentId,$institutionId); $stmt->execute(); $stmt->close();
    $stmt = $conn->prepare("UPDATE student_admissions SET status='pending_payment',roll_number=?,provisional_reference=?,admission_form_no=? WHERE student_id=? AND institution_id=?");
    $stmt->bind_param('sssii',$provisionalReference,$provisionalReference,$admissionFormNo,$studentId,$institutionId); $stmt->execute(); $stmt->close();
    $emergencyService = new EmergencyReceiptService($conn,$institutionId,$sessionId,$userId,new DateTimeZone('Asia/Karachi'));
    $voucherMatch = $emergencyService->lookupForCollection($receiptCode,'TESTCODE1234',$firstConsumerNumber);
    advance_payment_assert(($voucherMatch['status'] ?? '') === 'success' && (int)($voucherMatch['matched_invoice_id'] ?? 0) === $firstInvoiceId, 'A provisional admission can be matched directly by its system-generated voucher number');
    $provisionalMatch = $emergencyService->lookupForCollection($receiptCode,'TESTCODE1234',$provisionalReference);
    advance_payment_assert(($provisionalMatch['status'] ?? '') === 'success' && (int)($provisionalMatch['student']['id'] ?? 0) === $studentId, 'A new admission can be matched by its PA reference before an official roll is assigned');
    $stmt = $conn->prepare("UPDATE students SET status='active',roll_no=? WHERE id=? AND institution_id=?");
    $stmt->bind_param('sii',$rollNo,$studentId,$institutionId); $stmt->execute(); $stmt->close();
    $stmt = $conn->prepare("UPDATE student_admissions SET status='active',roll_number=? WHERE student_id=? AND institution_id=?");
    $stmt->bind_param('sii',$rollNo,$studentId,$institutionId); $stmt->execute(); $stmt->close();
    $stmt = $conn->prepare("UPDATE emergency_receipts SET status='reconciled',student_id=?,handwritten_roll_no=?,amount=30000.00,received_date=CURDATE(),reconciled_by=?,reconciled_at=NOW() WHERE id=? AND institution_id=?");
    $stmt->bind_param('isiii',$studentId,$rollNo,$userId,$emergencyReceiptId,$institutionId); $stmt->execute(); $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_credits (institution_id,session_id,student_id,emergency_receipt_id,original_amount,available_amount,created_by) VALUES (?,?,?,?,30000.00,30000.00,?)");
    $stmt->bind_param('iiiii', $institutionId, $sessionId, $studentId, $emergencyReceiptId, $userId);
    $stmt->execute(); $studentCreditId = (int)$stmt->insert_id; $stmt->close();

    $autoApply = new ReflectionMethod(EmergencyReceiptService::class,'autoApplyCreditToInvoices');
    $institutionToday = (new DateTimeImmutable('today', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');
    $payment = $autoApply->invoke($emergencyService,$studentCreditId,$institutionToday,$institution,$email,[$admissionInvoiceId,$firstInvoiceId]);
    advance_payment_assert(($payment['status'] ?? '') === 'success', 'One Rs. 30,000 emergency voucher pays both explicitly selected official vouchers');
    foreach (($payment['payment_ids'] ?? []) as $paymentId) $paymentIds[] = (int)$paymentId;
    foreach (($payment['allocations'] ?? []) as $allocation) $invoiceIds[] = (int)($allocation['invoice_id'] ?? 0);
    $invoiceIds = array_values(array_unique(array_filter($invoiceIds)));

    $admissionInvoice=$conn->query("SELECT paid_amount,status FROM fee_invoices WHERE id={$admissionInvoiceId} AND institution_id={$institutionId}")->fetch_assoc();
    advance_payment_assert($admissionInvoice && (float)$admissionInvoice['paid_amount'] === 20000.0 && $admissionInvoice['status'] === 'paid','The selected Rs. 20,000 admission invoice is paid in full');

    $rows = $conn->query("SELECT installment_no, total_amount, paid_amount, status FROM fee_invoices WHERE institution_id = {$institutionId} AND fee_assignment_id = {$assignmentId} ORDER BY installment_no")->fetch_all(MYSQLI_ASSOC);
    advance_payment_assert(count($rows) === 2, 'The next installment is issued automatically');
    advance_payment_assert(array_sum(array_column($rows, 'paid_amount')) === 10000.0, 'Rs. 10,000 is allocated across both installments');
    advance_payment_assert(count(array_filter($rows, static fn(array $row): bool => $row['status'] === 'paid')) === 2, 'Both installments are marked paid');
    $credit = $conn->query("SELECT available_amount,status FROM student_fee_credits WHERE id = {$studentCreditId}")->fetch_assoc();
    advance_payment_assert($credit && (float)$credit['available_amount'] === 0.0 && $credit['status'] === 'allocated', 'Emergency voucher credit is fully consumed without double-counting cash');
    $applicationCount = (int)$conn->query("SELECT COUNT(*) FROM student_fee_credit_applications WHERE institution_id = {$institutionId} AND credit_id = {$studentCreditId} AND reversed_at IS NULL")->fetch_column();
    advance_payment_assert($applicationCount === 3, 'All three official invoice payments are immutably linked back to the same F voucher');
    $fLookup = $invoiceService->findInvoiceByRef($receiptCode, true);
    advance_payment_assert(($fLookup['status'] ?? '') === 'success' && ($fLookup['emergency_voucher'] ?? '') === $receiptCode, 'Collect Fees resolves the F voucher to its official invoice');
    $schedule = $conn->query("SELECT next_installment_no, next_due_date FROM student_fee_plan_assignments WHERE id = {$assignmentId}")->fetch_assoc();
    advance_payment_assert($schedule && $schedule['next_installment_no'] === null && $schedule['next_due_date'] === null, 'The completed two-installment schedule has no further due item');
    $voided = (new FeePaymentService($conn, $institutionId, $sessionId))->voidPayment($paymentIds[1], $email, $userId);
    advance_payment_assert(($voided['status'] ?? '') === 'success', 'Voiding an F-voucher payment succeeds');
    $restoredCredit = $conn->query("SELECT available_amount,status FROM student_fee_credits WHERE id = {$studentCreditId}")->fetch_assoc();
    advance_payment_assert($restoredCredit && (float)$restoredCredit['available_amount'] === 5000.0 && $restoredCredit['status'] === 'partial', 'Voiding restores the amount to student credit instead of creating or deleting cash');
    $activeApplications = (int)$conn->query("SELECT COUNT(*) FROM student_fee_credit_applications WHERE institution_id = {$institutionId} AND credit_id = {$studentCreditId} AND reversed_at IS NULL")->fetch_column();
    advance_payment_assert($activeApplications === 2, 'The reversed credit link is retained as audit history and excluded from the active balance');
    $relinked=(new EmergencyReceiptService($conn,$institutionId,$sessionId,$userId,new DateTimeZone('Asia/Karachi')))->retryCreditByReceiptCode($receiptCode,$institution,$email);
    advance_payment_assert(($relinked['status'] ?? '') === 'success', 'Searching an unlinked F voucher automatically reapplies its available credit');
    $relinkedCredit=$conn->query("SELECT available_amount,status FROM student_fee_credits WHERE id = {$studentCreditId}")->fetch_assoc();
    advance_payment_assert($relinkedCredit && (float)$relinkedCredit['available_amount'] === 0.0 && $relinkedCredit['status'] === 'allocated', 'Automatic F-voucher linking consumes the restored credit exactly once');
    $relinkedLookup=$invoiceService->findInvoiceByRef($receiptCode,true);
    advance_payment_assert(($relinkedLookup['status'] ?? '') === 'success' && !empty($relinkedLookup['emergency_allocations']), 'F voucher resolves to the official system invoice after automatic linking');

    $partialInvoiceRef = 'DEV-PARTIAL-' . $suffix;
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id,session_id,student_id,title,due_date,total_amount,paid_amount,status,consumer_number) VALUES (?,?,?,'DEV_TEST Partial Selection',CURDATE(),100.00,0.00,'unpaid',?)");
    $stmt->bind_param('iiis',$institutionId,$sessionId,$studentId,$partialInvoiceRef);
    $stmt->execute(); $partialInvoiceId=(int)$stmt->insert_id; $stmt->close();
    $invoiceIds[]=$partialInvoiceId;
    $partialReceiptCode = 'F-' . substr(str_pad((string)random_int(1, 99999), 5, '0', STR_PAD_LEFT), -5);
    $stmt = $conn->prepare("INSERT INTO emergency_receipts (institution_id,batch_id,receipt_code,verification_code,status,student_id,handwritten_roll_no,amount,received_date,reconciled_by,reconciled_at) VALUES (?,?,?,'PARTIALTEST','reconciled',?,?,200.00,?, ?,NOW())");
    $stmt->bind_param('iisissi',$institutionId,$emergencyBatchId,$partialReceiptCode,$studentId,$rollNo,$institutionToday,$userId);
    $stmt->execute(); $partialReceiptId=(int)$stmt->insert_id; $stmt->close();
    $stmt = $conn->prepare("INSERT INTO student_fee_credits (institution_id,session_id,student_id,emergency_receipt_id,original_amount,available_amount,created_by) VALUES (?,?,?,?,200.00,200.00,?)");
    $stmt->bind_param('iiiii',$institutionId,$sessionId,$studentId,$partialReceiptId,$userId);
    $stmt->execute(); $partialCreditId=(int)$stmt->insert_id; $stmt->close();
    $partialSelection = $autoApply->invoke($emergencyService,$partialCreditId,$institutionToday,$institution,$email,[$partialInvoiceId,PHP_INT_MAX]);
    $partialCreditBalance = (float)$conn->query("SELECT available_amount FROM student_fee_credits WHERE id={$partialCreditId} AND institution_id={$institutionId}")->fetch_column();
    advance_payment_assert(($partialSelection['status'] ?? '') === 'retained' && count($partialSelection['payment_ids'] ?? []) === 1 && $partialCreditBalance === 100.0, 'A later selected-voucher failure reports retained credit instead of a false complete success');

    // A plan selection must settle its already-issued installment before billing the next one.
    $stmt=$conn->prepare("UPDATE student_fee_plan_assignments SET contract_net_amount=20000.00,installment_count=4,next_installment_no=3,next_due_date=? WHERE id=? AND institution_id=?");
    $stmt->bind_param('sii',$firstDueDate,$assignmentId,$institutionId); $stmt->execute(); $stmt->close();
    $third=$invoiceService->createAssignmentCharge($studentId,$assignmentId,'scheduled',0.0,$firstDueDate,$userId,$email,$institution);
    advance_payment_assert(($third['status'] ?? '') === 'success' && (float)($third['charge_amount'] ?? 0) === 5000.0,'A later Rs. 5,000 installment is issued');
    $thirdInvoiceId=(int)($third['invoice_id'] ?? 0); if ($thirdInvoiceId>0) $invoiceIds[]=$thirdInvoiceId;
    $planReceiptCode='F-'.substr(str_pad((string)random_int(1,99999),5,'0',STR_PAD_LEFT),-5);
    $stmt=$conn->prepare("INSERT INTO emergency_receipts (institution_id,batch_id,receipt_code,verification_code,status,student_id,handwritten_roll_no,amount,received_date,reconciled_by,reconciled_at) VALUES (?,?,?,'PLANTEST','reconciled',?,?,10000.00,?, ?,NOW())");
    $stmt->bind_param('iisissi',$institutionId,$emergencyBatchId,$planReceiptCode,$studentId,$rollNo,$institutionToday,$userId);
    $stmt->execute(); $planReceiptId=(int)$stmt->insert_id; $stmt->close();
    $stmt=$conn->prepare("INSERT INTO student_fee_credits (institution_id,session_id,student_id,emergency_receipt_id,original_amount,available_amount,created_by) VALUES (?,?,?,?,10000.00,10000.00,?)");
    $stmt->bind_param('iiiii',$institutionId,$sessionId,$studentId,$planReceiptId,$userId);
    $stmt->execute(); $planCreditId=(int)$stmt->insert_id; $stmt->close();
    $listedTargets=(new ReflectionMethod(EmergencyReceiptService::class,'feeTargets'))->invoke($emergencyService,$studentId);
    $planTarget=null;
    foreach ($listedTargets as $candidate) if ($candidate['kind']==='assignment' && (int)$candidate['id']===$assignmentId) $planTarget=$candidate;
    advance_payment_assert($planTarget && (float)$planTarget['suggested_amount']===5000.0 && (float)$planTarget['available_amount']===10000.0,'Collection choices distinguish the raised Rs. 5,000 installment from the Rs. 10,000 remaining plan balance');
    $applyPlan=new ReflectionMethod(EmergencyReceiptService::class,'autoApplyCredit');
    $planPayment=$applyPlan->invoke($emergencyService,$planCreditId,$institutionToday,$institution,$email,'assignment',$assignmentId);
    $planRows=$conn->query("SELECT id,installment_no,total_amount,paid_amount FROM fee_invoices WHERE institution_id={$institutionId} AND fee_assignment_id={$assignmentId} AND installment_no IN (3,4) ORDER BY installment_no")->fetch_all(MYSQLI_ASSOC);
    foreach ($planRows as $row) $invoiceIds[]=(int)$row['id'];
    advance_payment_assert(($planPayment['status'] ?? '') === 'success' && count($planRows)===2 && (int)$planRows[0]['id']===$thirdInvoiceId
        && (int)($planPayment['invoice_id'] ?? 0)===$thirdInvoiceId,'A fee plan payment uses the existing raised installment before issuing another');
    advance_payment_assert((float)$planRows[0]['paid_amount']===5000.0 && (float)$planRows[1]['paid_amount']===5000.0,'The Rs. 10,000 collection reports Rs. 5,000 paid on each installment');
    advance_payment_assert((float)$conn->query("SELECT available_amount FROM student_fee_credits WHERE id={$planCreditId} AND institution_id={$institutionId}")->fetch_column()===0.0,'The full fee plan collection is allocated without losing or duplicating cash');
} finally {
    if ($institutionId > 0) {
        $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_voucher_sequences WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_account_mappings WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_accounts WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM student_fee_credit_applications WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_payments WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_invoice_items WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM student_fee_plan_assignments WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM student_fee_credits WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM emergency_receipts WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM emergency_receipt_batches WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_plan_items WHERE plan_id = {$planId}");
        $conn->query("DELETE FROM fee_plans WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM student_admissions WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM students WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM users WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM technologies WHERE dept_id = {$departmentId}");
        $conn->query("DELETE FROM departments WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM admin_logs WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM institutions WHERE id = {$institutionId}");
    }
}

exit($failures > 0 ? 1 : 0);
