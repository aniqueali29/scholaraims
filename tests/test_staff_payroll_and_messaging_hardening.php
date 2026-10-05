<?php
/**
 * ScholarAIMS — Staff Payroll, Salary Slips & Messaging Queue Hardening Test Suite
 * Validates financial tenant isolation, breakdown mathematics, salary slip data,
 * cross-tenant void protection, and messaging retry workers.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/StaffService.php';
require_once __DIR__ . '/../includes/SmsService.php';
require_once __DIR__ . '/../includes/EmailCenterService.php';
require_once __DIR__ . '/../includes/SecurityHelper.php';

function sp_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] " . $message . PHP_EOL);
        throw new RuntimeException($message);
    }
}

echo "=== Running Phase 4.6 Payroll & Messaging Hardening Verification ===\n";

$suffix = strtoupper(bin2hex(random_bytes(3)));
$prefixA = "DEV_TEST_PAY_A_{$suffix}_";
$prefixB = "DEV_TEST_PAY_B_{$suffix}_";

$tenantA = 0;
$tenantB = 0;
$staffA1 = 0;
$staffA2 = 0;
$staffB1 = 0;
$modernRunA = 0;
$modernRunB = 0;

try {
    // -------------------------------------------------------------------------
    // Setup Isolated Institutions & Staff Fixtures
    // -------------------------------------------------------------------------
    // Tenant A
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, phone, approval_status, address) VALUES (?, ?, '03001111111', 'approved', 'Campus A Road')");
    $nameA = $prefixA . 'Institute';
    $emailA = strtolower($prefixA) . 'admin@scholaraims.test';
    $stmt->bind_param('ss', $nameA, $emailA);
    $stmt->execute();
    $tenantA = (int)$stmt->insert_id;
    $stmt->close();

    // Tenant B
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, phone, approval_status, address) VALUES (?, ?, '03002222222', 'approved', 'Campus B Road')");
    $nameB = $prefixB . 'Institute';
    $emailB = strtolower($prefixB) . 'admin@scholaraims.test';
    $stmt->bind_param('ss', $nameB, $emailB);
    $stmt->execute();
    $tenantB = (int)$stmt->insert_id;
    $stmt->close();

    $passHash = password_hash('Pass123!', PASSWORD_DEFAULT);

    // Tenant A - Staff Member 1 (Base Salary = 75,000)
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, base_salary, blocked) VALUES (?, ?, ?, ?, 'teacher', 75000.00, 0)");
    $sNameA1 = $prefixA . 'Senior_Prof';
    $sEmailA1 = strtolower($prefixA) . 'senior@scholaraims.test';
    $stmt->bind_param('isss', $tenantA, $sNameA1, $sEmailA1, $passHash);
    $stmt->execute();
    $staffA1 = (int)$stmt->insert_id;
    $stmt->close();

    // Tenant A - Staff Member 2 (Base Salary = 50,000)
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, base_salary, blocked) VALUES (?, ?, ?, ?, 'staff', 50000.00, 0)");
    $sNameA2 = $prefixA . 'Junior_Lecturer';
    $sEmailA2 = strtolower($prefixA) . 'junior@scholaraims.test';
    $stmt->bind_param('isss', $tenantA, $sNameA2, $sEmailA2, $passHash);
    $stmt->execute();
    $staffA2 = (int)$stmt->insert_id;
    $stmt->close();

    // Tenant B - Staff Member 1 (Base Salary = 60,000)
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, base_salary, blocked) VALUES (?, ?, ?, ?, 'teacher', 60000.00, 0)");
    $sNameB1 = $prefixB . 'TenantB_Faculty';
    $sEmailB1 = strtolower($prefixB) . 'faculty@scholaraims.test';
    $stmt->bind_param('isss', $tenantB, $sNameB1, $sEmailB1, $passHash);
    $stmt->execute();
    $staffB1 = (int)$stmt->insert_id;
    $stmt->close();

    $feeServiceA = new FeeService($conn, $tenantA, -1);
    $feeServiceB = new FeeService($conn, $tenantB, -1);

    // -------------------------------------------------------------------------
    // 1. Base Salary Lookup Scoping
    // -------------------------------------------------------------------------
    echo "[Case 1] Testing base salary lookup and tenant boundary...\n";
    $salA1 = $feeServiceA->getStaffBaseSalary($staffA1);
    sp_assert(($salA1['status'] ?? '') === 'success', "Failed to get base salary for Tenant A staff");
    sp_assert(abs(floatval($salA1['salary']) - 75000.00) < 0.01, "Base salary mismatch for staff A1");

    // Foreign tenant lookup must return 0
    $foreignSal = $feeServiceA->getStaffBaseSalary($staffB1);
    sp_assert(floatval($foreignSal['salary'] ?? 0) === 0.0, "Tenant A was able to read base salary of Tenant B staff!");

    // -------------------------------------------------------------------------
    // 2. Cross-Tenant Salary Recording Rejection
    // -------------------------------------------------------------------------
    echo "[Case 2] Testing cross-tenant salary recording rejection...\n";
    $crossRec = $feeServiceA->recordSalary($staffB1, 9, 2026, 60000.00, 'Cross tenant attempt', 1, $emailA);
    sp_assert(($crossRec['status'] ?? '') === 'error', "Tenant A was allowed to record salary for Tenant B staff member!");
    sp_assert(strpos(strtolower($crossRec['message'] ?? ''), 'not found') !== false || strpos(strtolower($crossRec['message'] ?? ''), 'institution') !== false, "Unexpected error message for cross-tenant salary: " . ($crossRec['message'] ?? ''));

    // -------------------------------------------------------------------------
    // 3. Validation Guards on Salary Recording
    // -------------------------------------------------------------------------
    echo "[Case 3] Testing validation guards (month, year, amount)...\n";
    $badMonth = $feeServiceA->recordSalary($staffA1, 13, 2026, 75000.00, 'Bad month', 1, $emailA);
    sp_assert(($badMonth['status'] ?? '') === 'error', "Invalid month 13 was accepted!");

    $badYear = $feeServiceA->recordSalary($staffA1, 9, 1990, 75000.00, 'Bad year', 1, $emailA);
    sp_assert(($badYear['status'] ?? '') === 'error', "Invalid year 1990 was accepted!");

    $badAmount = $feeServiceA->recordSalary($staffA1, 9, 2026, -500.00, 'Negative amount', 1, $emailA);
    sp_assert(($badAmount['status'] ?? '') === 'error', "Negative salary amount was accepted!");

    // -------------------------------------------------------------------------
    // 4. Duplicate Salary Recording Prevention
    // -------------------------------------------------------------------------
    echo "[Case 4] Testing duplicate salary recording prevention...\n";
    $rec1 = $feeServiceA->recordSalary($staffA1, 8, 2026, 75000.00, 'August salary', 1, $emailA);
    sp_assert(($rec1['status'] ?? '') === 'success', "Failed to record initial salary: " . ($rec1['message'] ?? ''));

    $recDup = $feeServiceA->recordSalary($staffA1, 8, 2026, 75000.00, 'August duplicate attempt', 1, $emailA);
    sp_assert(($recDup['status'] ?? '') === 'error', "Duplicate salary in same period was allowed!");
    sp_assert(strpos(strtolower($recDup['message'] ?? ''), 'already been recorded') !== false, "Duplicate error message mismatch: " . ($recDup['message'] ?? ''));

    // -------------------------------------------------------------------------
    // 5. Deductions Breakdown Computation
    // -------------------------------------------------------------------------
    echo "[Case 5] Testing deductions breakdown computation...\n";
    // Staff A1 has base 75,000; paid 70,000 for month 9 -> deductions should be 5,000, allowances = 0
    $recDed = $feeServiceA->recordSalary($staffA1, 9, 2026, 70000.00, '5000 absent deduction', 1, $emailA);
    sp_assert(($recDed['status'] ?? '') === 'success', "Failed to record salary with deduction: " . ($recDed['message'] ?? ''));

    $stmt = $conn->prepare("SELECT * FROM staff_payroll WHERE institution_id = ? AND user_id = ? AND month = 9 AND year = 2026 AND status = 'paid'");
    $stmt->bind_param('ii', $tenantA, $staffA1);
    $stmt->execute();
    $dedRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    sp_assert(!empty($dedRow), "Deduction payroll record not found in database");
    sp_assert(abs(floatval($dedRow['base_salary']) - 75000.00) < 0.01, "Persisted base salary mismatch in deduction record");
    sp_assert(abs(floatval($dedRow['deductions']) - 5000.00) < 0.01, "Calculated deductions mismatch: expected 5000, got " . $dedRow['deductions']);
    sp_assert(abs(floatval($dedRow['allowances']) - 0.00) < 0.01, "Calculated allowances should be 0.00 in deduction record");
    sp_assert(abs(floatval($dedRow['net_salary']) - 70000.00) < 0.01, "Persisted net salary mismatch");
    $payRecordId1 = (int)$dedRow['id'];

    // -------------------------------------------------------------------------
    // 6. Allowances Breakdown Computation
    // -------------------------------------------------------------------------
    echo "[Case 6] Testing allowances breakdown computation...\n";
    // Staff A2 has base 50,000; paid 56,000 for month 9 -> allowances should be 6,000, deductions = 0
    $recAll = $feeServiceA->recordSalary($staffA2, 9, 2026, 56000.00, '6000 performance bonus', 1, $emailA);
    sp_assert(($recAll['status'] ?? '') === 'success', "Failed to record salary with allowances: " . ($recAll['message'] ?? ''));

    $stmt = $conn->prepare("SELECT * FROM staff_payroll WHERE institution_id = ? AND user_id = ? AND month = 9 AND year = 2026 AND status = 'paid'");
    $stmt->bind_param('ii', $tenantA, $staffA2);
    $stmt->execute();
    $allRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    sp_assert(!empty($allRow), "Allowance payroll record not found in database");
    sp_assert(abs(floatval($allRow['base_salary']) - 50000.00) < 0.01, "Persisted base salary mismatch in allowance record");
    sp_assert(abs(floatval($allRow['allowances']) - 6000.00) < 0.01, "Calculated allowances mismatch: expected 6000, got " . $allRow['allowances']);
    sp_assert(abs(floatval($allRow['deductions']) - 0.00) < 0.01, "Calculated deductions should be 0.00 in allowance record");
    sp_assert(abs(floatval($allRow['net_salary']) - 56000.00) < 0.01, "Persisted net salary mismatch");

    // -------------------------------------------------------------------------
    // 7. Modern Compiled Salary Slip Generation & Column Resolution
    // -------------------------------------------------------------------------
    echo "[Case 7] Testing compiled payroll salary slip generation and column resolution...\n";
    $stmt = $conn->prepare("INSERT INTO staff_payroll_runs (institution_id, payroll_month, payroll_year, month_number, run_date, total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable, status, created_by) VALUES (?, 'September', 2026, 9, '2026-09-28', 1, 80000.00, 10000.00, 70000.00, 'finalized', ?)");
    $stmt->bind_param('ii', $tenantA, $staffA1);
    $stmt->execute();
    $modernRunA = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO staff_payroll_items (institution_id, payroll_run_id, staff_id, staff_name, basic_salary, house_rent, medical_allowance, conveyance_allowance, utility_allowance, evening_allowance, special_allowance, arrears, bonus, period_load, total_gross, total_deductions, net_salary) VALUES (?, ?, ?, ?, 75000.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 5000.00, 0.00, 0.00, 80000.00, 10000.00, 70000.00)");
    $stmt->bind_param('iiis', $tenantA, $modernRunA, $staffA1, $sNameA1);
    $stmt->execute();
    $payItemId1 = (int)$stmt->insert_id;
    $stmt->close();

    $slip = StaffService::getSalarySlipData($conn, $payItemId1, $tenantA);
    sp_assert(!empty($slip), "Failed to retrieve compiled salary slip for Tenant A record");
    sp_assert(isset($slip['basic_salary']), "Missing 'basic_salary' in compiled salary slip data");
    sp_assert(abs(floatval($slip['basic_salary']) - 75000.00) < 0.01, "Basic salary in slip mismatch");
    sp_assert(abs(floatval($slip['allowances']) - 5000.00) < 0.01, "Allowances in slip mismatch");
    sp_assert(abs(floatval($slip['deductions']) - 10000.00) < 0.01, "Deductions in slip mismatch");
    sp_assert(abs(floatval($slip['net_salary']) - 70000.00) < 0.01, "Net salary in slip mismatch");
    sp_assert(($slip['staff_name'] ?? '') === $sNameA1, "Staff name in slip mismatch");
    sp_assert(($slip['institution_name'] ?? '') === $nameA, "Institution name in slip mismatch");
    sp_assert(!empty($slip['staff_user_id']) && (int)$slip['staff_user_id'] === $staffA1, "staff_user_id alias missing or mismatched");

    // -------------------------------------------------------------------------
    // 8. Cross-Tenant Salary Slip Access Protection
    // -------------------------------------------------------------------------
    echo "[Case 8] Testing cross-tenant salary slip access protection...\n";
    $crossSlip = StaffService::getSalarySlipData($conn, $payItemId1, $tenantB);
    sp_assert($crossSlip === null, "Tenant B was able to fetch Tenant A's salary slip data!");

    // -------------------------------------------------------------------------
    // 9. Cross-Tenant Void Protection
    // -------------------------------------------------------------------------
    echo "[Case 9] Testing cross-tenant payroll void protection...\n";
    $crossVoid = $feeServiceB->voidSalary($payRecordId1, $emailB);
    sp_assert(($crossVoid['status'] ?? '') === 'error', "Tenant B was allowed to void Tenant A's payroll record!");

    // Verify status in DB remains 'paid'
    $chkStmt = $conn->prepare("SELECT status FROM staff_payroll WHERE id = ?");
    $chkStmt->bind_param('i', $payRecordId1);
    $chkStmt->execute();
    $statusAfterCross = $chkStmt->get_result()->fetch_assoc()['status'] ?? '';
    $chkStmt->close();
    sp_assert($statusAfterCross === 'paid', "Record was modified despite cross-tenant void rejection!");

    // -------------------------------------------------------------------------
    // 10. Legitimate Voiding by Owning Tenant
    // -------------------------------------------------------------------------
    echo "[Case 10] Testing legitimate payroll void by owning tenant...\n";
    $ownVoid = $feeServiceA->voidSalary($payRecordId1, $emailA);
    sp_assert(($ownVoid['status'] ?? '') === 'success', "Owning tenant failed to void payroll record: " . ($ownVoid['message'] ?? ''));

    $chkStmt = $conn->prepare("SELECT status FROM staff_payroll WHERE id = ?");
    $chkStmt->bind_param('i', $payRecordId1);
    $chkStmt->execute();
    $statusAfterVoid = $chkStmt->get_result()->fetch_assoc()['status'] ?? '';
    $chkStmt->close();
    sp_assert($statusAfterVoid === 'voided', "Record status was not updated to 'voided'");

    // Attempting to void an already-voided record must fail closed
    $reVoid = $feeServiceA->voidSalary($payRecordId1, $emailA);
    sp_assert(($reVoid['status'] ?? '') === 'error', "Attempting to void an already-voided record should fail!");

    // -------------------------------------------------------------------------
    // 11. Payroll Export Scoping
    // -------------------------------------------------------------------------
    echo "[Case 11] Testing payroll export data tenant scoping...\n";
    $stmt = $conn->prepare("INSERT INTO staff_payroll_runs (institution_id, payroll_month, payroll_year, month_number, run_date, total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable, status, created_by) VALUES (?, 'September', 2026, 9, '2026-09-28', 1, 60000.00, 0.00, 60000.00, 'finalized', ?)");
    $stmt->bind_param('ii', $tenantB, $staffB1);
    $stmt->execute();
    $modernRunB = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO staff_payroll_items (institution_id, payroll_run_id, staff_id, staff_name, basic_salary, total_gross, total_deductions, net_salary) VALUES (?, ?, ?, ?, 60000.00, 60000.00, 0.00, 60000.00)");
    $stmt->bind_param('iiis', $tenantB, $modernRunB, $staffB1, $sNameB1);
    $stmt->execute();
    $stmt->close();

    $exportA = StaffService::getPayrollExportData($conn, $tenantA);
    sp_assert(!empty($exportA), "Tenant A export data is empty");
    foreach ($exportA as $row) {
        sp_assert((int)$row['institution_id'] === $tenantA, "Tenant A export leaked record from another tenant: " . $row['institution_id']);
        sp_assert((int)$row['user_id'] !== $staffB1, "Tenant A export leaked Tenant B staff member!");
    }

    $exportB = StaffService::getPayrollExportData($conn, $tenantB);
    sp_assert(count($exportB) === 1, "Tenant B export expected 1 record, got " . count($exportB));
    sp_assert((int)$exportB[0]['user_id'] === $staffB1, "Tenant B export user mismatch");

    // -------------------------------------------------------------------------
    // 12. SMS Queue Retry Lifecycle & Tenant Boundaries
    // -------------------------------------------------------------------------
    echo "[Case 12] Testing SMS queue retry lifecycle & worker logic...\n";
    // Seed failed SMS queue item for Tenant A
    $qStmt = $conn->prepare("INSERT INTO sms_queue (institution_id, phone_number, message, status, attempts, error_message, created_at) VALUES (?, '03001234567', 'Test SMS Retry A', 'failed', 3, 'Network timeout', NOW())");
    $qStmt->bind_param('i', $tenantA);
    $qStmt->execute();
    $smsQueueIdA = (int)$qStmt->insert_id;
    $qStmt->close();

    // Seed failed SMS queue item for Tenant B
    $qStmt = $conn->prepare("INSERT INTO sms_queue (institution_id, phone_number, message, status, attempts, error_message, created_at) VALUES (?, '03007654321', 'Test SMS Retry B', 'failed', 3, 'Provider unreachable', NOW())");
    $qStmt->bind_param('i', $tenantB);
    $qStmt->execute();
    $smsQueueIdB = (int)$qStmt->insert_id;
    $qStmt->close();

    // Tenant A retries its failed messages
    $retryResA = SmsService::retryFailedMessages($conn, $tenantA);
    sp_assert(($retryResA['success'] ?? false) === true, "retryFailedMessages failed for Tenant A");
    sp_assert(($retryResA['retried'] ?? 0) >= 1, "Tenant A retried count should be >= 1");

    // Verify Tenant A message enters the typed retry state without erasing history.
    $chkQ = $conn->prepare("SELECT status, attempts, error_message FROM sms_queue WHERE id = ?");
    $chkQ->bind_param('i', $smsQueueIdA);
    $chkQ->execute();
    $qStateA = $chkQ->get_result()->fetch_assoc();
    $chkQ->close();
    sp_assert($qStateA['status'] === 'retry', "Tenant A message was not moved to 'retry'");
    sp_assert((int)$qStateA['attempts'] === 3, "Tenant A attempts history was not preserved");
    sp_assert($qStateA['error_message'] === null, "Tenant A error_message was not cleared");

    // Verify Tenant B message remains 'failed' (strict tenant boundary)
    $chkQ = $conn->prepare("SELECT status, attempts FROM sms_queue WHERE id = ?");
    $chkQ->bind_param('i', $smsQueueIdB);
    $chkQ->execute();
    $qStateB = $chkQ->get_result()->fetch_assoc();
    $chkQ->close();
    sp_assert($qStateB['status'] === 'failed', "Tenant B message was altered by Tenant A's retry action!");
    sp_assert((int)$qStateB['attempts'] === 3, "Tenant B attempts counter was altered!");

    // Test targeted cancel of pending message
    $cancelRes = SmsService::cancelPendingMessages($conn, $tenantA, $smsQueueIdA);
    sp_assert(($cancelRes['success'] ?? false) === true, "cancelPendingMessages failed");
    sp_assert(($cancelRes['canceled'] ?? 0) === 1, "Expected 1 canceled message");

    // Assert that bulk retry does NOT resurrect canceled messages
    $retryAfterCancel = SmsService::retryFailedMessages($conn, $tenantA);
    $chkCanceled = $conn->prepare("SELECT status FROM sms_queue WHERE id = ?");
    $chkCanceled->bind_param('i', $smsQueueIdA);
    $chkCanceled->execute();
    $canceledState = $chkCanceled->get_result()->fetch_assoc()['status'] ?? '';
    $chkCanceled->close();
    sp_assert($canceledState === 'canceled', "Canceled message was improperly resurrected by retryFailedMessages!");

    // Assert controller integration via executeDebugAction: requeue on a canceled message fails
    $debugRes = SmsService::executeDebugAction($conn, $tenantA, 'requeue', ['id' => $smsQueueIdA], ['id' => $tenantA], $emailA);
    sp_assert(($debugRes['success'] ?? true) === false, "executeDebugAction should reject requeue of canceled message");

    // -------------------------------------------------------------------------
    // 13. Email Center Queue Retry & Cancel Tenant Boundary
    // -------------------------------------------------------------------------
    echo "[Case 13] Testing Email Center queue retry & cancel tenant boundary...\n";
    $eStmt = $conn->prepare("INSERT INTO email_queue (message_id, institution_id, recipient, subject, template_key, body_html, status, attempts, last_error, scheduled_at) VALUES (UUID(), ?, 'staff_a@test.com', 'Salary Notice', 'general', '<p>Salary</p>', 'failed', 1, 'Connection refused', NOW())");
    $eStmt->bind_param('i', $tenantA);
    $eStmt->execute();
    $emailQueueIdA = (int)$eStmt->insert_id;
    $eStmt->close();

    $emailCenterA = new EmailCenterService($conn, $tenantA);
    $emailCenterB = new EmailCenterService($conn, $tenantB);

    // Tenant B attempting to retry Tenant A's email must fail
    $crossEmailRetry = $emailCenterB->retryQueued($emailQueueIdA);
    sp_assert(($crossEmailRetry['success'] ?? true) === false, "Tenant B was allowed to retry Tenant A's email!");

    // Tenant A legitimately retries
    $ownEmailRetry = $emailCenterA->retryQueued($emailQueueIdA);
    sp_assert(($ownEmailRetry['success'] ?? false) === true, "Tenant A failed to retry its own queued email");

    // Verify status is now 'pending'
    $chkEq = $conn->prepare("SELECT status, last_error FROM email_queue WHERE id = ?");
    $chkEq->bind_param('i', $emailQueueIdA);
    $chkEq->execute();
    $eqRow = $chkEq->get_result()->fetch_assoc();
    $chkEq->close();
    sp_assert($eqRow['status'] === 'pending', "Email status was not updated to pending");
    sp_assert($eqRow['last_error'] === null, "last_error was not cleared");

    // Cancel queued email
    $cancelEq = $emailCenterA->cancelQueued($emailQueueIdA);
    sp_assert(($cancelEq['success'] ?? false) === true, "cancelQueued failed for owning tenant");

    // -------------------------------------------------------------------------
    // 14. Verification Summary
    // -------------------------------------------------------------------------
    echo "[Case 14] All 13 functional test cases validated successfully!\n";

} finally {
    // Teardown all test fixtures cleanly
    echo "Teardown: Purging test records...\n";
    if ($tenantA > 0) {
        $conn->query("DELETE FROM staff_payroll_items WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM staff_payroll WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM sms_queue WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM email_queue WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM admin_logs WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM users WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM institutions WHERE id = {$tenantA}");
    }
    if ($tenantB > 0) {
        $conn->query("DELETE FROM staff_payroll_items WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM staff_payroll WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM sms_queue WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM email_queue WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM admin_logs WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM users WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM institutions WHERE id = {$tenantB}");
    }
    echo "Teardown complete with zero database residue.\n";
}

echo "=== All Phase 4.6 Payroll & Messaging Hardening Tests Passed! ===\n";
