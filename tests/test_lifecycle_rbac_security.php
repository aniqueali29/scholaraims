<?php
date_default_timezone_set('Asia/Karachi');
/**
 * Automated RBAC & Security Attack Test Suite for Admission Lifecycle
 * TARGET: `scholaraims_lifecycle_test` ONLY
 * Verifies server-side rejection of privilege escalation, forged payloads, and unauthorized operations.
 */

$targetDb = getenv('LIFECYCLE_TEST_DB') ?: 'scholaraims_lifecycle_test';
$conn = new mysqli('localhost', 'root', '', $targetDb);
if ($conn->connect_error) {
    fwrite(STDERR, "Missing isolated lifecycle database. Run: php tests/run_admission_lifecycle_matrix.php\n");
    exit(1);
}

// Mandatory Security Guard
$currentDb = $conn->query("SELECT DATABASE()")->fetch_row()[0];
if ($currentDb !== $targetDb) {
    die("FATAL SECURITY GUARD: Connected to '$currentDb' instead of '$targetDb'! Aborting immediately.\n");
}

require_once __DIR__ . '/../includes/StudentAdmissionService.php';
require_once __DIR__ . '/../includes/AdmissionLifecycleService.php';
require_once __DIR__ . '/../includes/AdmissionTransferService.php';
require_once __DIR__ . '/../includes/AdmissionRefundService.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';
require_once __DIR__ . '/../includes/FinancePeriodService.php';
require_once __DIR__ . '/../includes/FeeReportService.php';

echo "===============================================================================\n";
echo "         ScholarAIMS — Admission Lifecycle RBAC & Security Suite               \n";
echo "===============================================================================\n";
echo "Active Database: $currentDb (GUARD VERIFIED [OK])\n";
echo "Timestamp:       " . date('Y-m-d H:i:s') . "\n\n";

$testsPassed = 0;
$testsTotal = 0;

function assertSecurity(string $testName, bool $condition, string $detail = '') {
    global $testsPassed, $testsTotal;
    $testsTotal++;
    if ($condition) {
        $testsPassed++;
        echo str_pad($testName, 62, ".") . " [\033[32mPASS\033[0m] $detail\n";
    } else {
        echo str_pad($testName, 62, ".") . " [\033[31mFAIL\033[0m] $detail\n";
    }
}

// -----------------------------------------------------------------------------
// Fixture Setup
// -----------------------------------------------------------------------------
$inst1 = 1;

// Student A (Primary test student)
$rollA = "SEC_A_" . substr(md5(uniqid()), 0, 6);
$conn->query("INSERT INTO students (institution_id, roll_no, name, session_id, department_id, technology_id, class_name, section, shift, status) VALUES ($inst1, '$rollA', 'Security Fixture A', 1, 1, 1, 'First Year', 'A', 'Morning', 'active')");
$studentIdA = $conn->insert_id;

$conn->query("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key) VALUES ($inst1, $studentIdA, '$rollA', 1, 1, 1, 'First Year', 'A', 'regular', 'Morning', 'active', CURDATE(), 'test:sec:fixture:A:" . uniqid() . "')");
$admissionIdA = $conn->insert_id;

// Invoice and Payment for Student A (Paid Rs. 1000.00)
$conn->query("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status) VALUES ($inst1, 1, $studentIdA, 'Security Test Invoice A', CURDATE(), 1000.00, 1000.00, 'paid')");
$invoiceIdA = $conn->insert_id;

$conn->query("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_date, recorded_by, status) VALUES ($inst1, 1, $invoiceIdA, $studentIdA, 1000.00, CURDATE(), 1, 'captured')");
$paymentIdA = $conn->insert_id;

// Student Cancelled (for reinstatement tests)
$rollCancelled = "SEC_CAN_" . substr(md5(uniqid()), 0, 6);
$conn->query("INSERT INTO students (institution_id, roll_no, name, session_id, department_id, technology_id, class_name, section, shift, status) VALUES ($inst1, '$rollCancelled', 'Cancelled Fixture', 1, 1, 1, 'First Year', 'A', 'Morning', 'cancelled')");
$studentCanId = $conn->insert_id;

$conn->query("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, section, admission_type, shift, status, admission_date, cancellation_date, cancellation_reason, legacy_import_key) VALUES ($inst1, $studentCanId, '$rollCancelled', 1, 1, 1, 'First Year', 'A', 'regular', 'Morning', 'cancelled', CURDATE(), CURDATE(), 'Test cancellation', 'test:sec:fixture:CAN:" . uniqid() . "')");
$admissionCanId = $conn->insert_id;

// Student B (Foreign student for cross-student ownership injection tests)
$rollB = "SEC_B_" . substr(md5(uniqid()), 0, 6);
$conn->query("INSERT INTO students (institution_id, roll_no, name, session_id, department_id, technology_id, class_name, section, shift, status) VALUES ($inst1, '$rollB', 'Security Fixture B', 1, 1, 1, 'First Year', 'A', 'Morning', 'active')");
$studentIdB = $conn->insert_id;

$conn->query("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key) VALUES ($inst1, $studentIdB, '$rollB', 1, 1, 1, 'First Year', 'A', 'regular', 'Morning', 'active', CURDATE(), 'test:sec:fixture:B:" . uniqid() . "')");
$admissionIdB = $conn->insert_id;

// Invoice and Payment for Student B (Paid Rs. 500.00)
$conn->query("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status) VALUES ($inst1, 1, $studentIdB, 'Security Test Invoice B', CURDATE(), 500.00, 500.00, 'paid')");
$invoiceIdB = $conn->insert_id;

$conn->query("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_date, recorded_by, status) VALUES ($inst1, 1, $invoiceIdB, $studentIdB, 500.00, CURDATE(), 1, 'captured')");
$paymentIdB = $conn->insert_id;

$lifecycleSvc = new AdmissionLifecycleService($conn, $inst1);
$refundSvc = new AdmissionRefundService($conn, $inst1);

// -----------------------------------------------------------------------------
// PART 1: Service-Level RBAC & State Machine Integrity Tests
// -----------------------------------------------------------------------------

// Test 1: Service-level RBAC on Administrative Reinstatement - Teacher Role
$res = $lifecycleSvc->administrativeReinstate($admissionCanId, ['justification' => 'Teacher trying to un-cancel'], 999, 'teacher');
assertSecurity("1. Teacher cannot administratively reinstate", $res['success'] === false && ($res['error'] === 'UNAUTHORIZED' || $res['error'] === 'PERMISSION_DENIED'), "Error: " . ($res['error'] ?? 'none'));

// Test 2: Service-level RBAC on Administrative Reinstatement - Staff Role
$res = $lifecycleSvc->administrativeReinstate($admissionCanId, ['justification' => 'Staff trying to un-cancel'], 999, 'staff');
assertSecurity("2. Staff cannot administratively reinstate", $res['success'] === false && ($res['error'] === 'UNAUTHORIZED' || $res['error'] === 'PERMISSION_DENIED'), "Error: " . ($res['error'] ?? 'none'));

// Test 3: Service-level RBAC on Administrative Reinstatement - Accountant Role
$res = $lifecycleSvc->administrativeReinstate($admissionCanId, ['justification' => 'Accountant trying to un-cancel'], 999, 'accountant');
assertSecurity("3. Accountant cannot administratively reinstate", $res['success'] === false && ($res['error'] === 'UNAUTHORIZED' || $res['error'] === 'PERMISSION_DENIED'), "Error: " . ($res['error'] ?? 'none'));

// Test 4: Service-level RBAC on Administrative Reinstatement - Admin Role (Must Be Blocked - Super Admin Only)
$res = $lifecycleSvc->administrativeReinstate($admissionCanId, ['justification' => 'Admin trying to reinstate'], 1, 'admin');
assertSecurity("4. Admin cannot administratively reinstate (Super Admin Only)", $res['success'] === false && ($res['error'] === 'UNAUTHORIZED' || $res['error'] === 'PERMISSION_DENIED'), "Error: " . ($res['error'] ?? 'none'));

// Test 5: Service-level RBAC on Administrative Reinstatement - Super Admin Role (Allowed)
$res = $lifecycleSvc->administrativeReinstate($admissionCanId, ['justification' => 'Valid super_admin reinstatement', 'effective_date' => date('Y-m-d')], 1, 'super_admin');
assertSecurity("5. Super Admin can administratively reinstate", $res['success'] === true && $res['status'] === 'active', "Status: " . ($res['status'] ?? 'none'));

// Test 6: Negative refund amount attack
$res = $refundSvc->issueRefund($admissionIdA, ['amount' => -500, 'reason' => 'Negative refund attack'], 1);
assertSecurity("6. Negative refund amount blocked", $res['success'] === false && $res['error'] === 'INVALID_AMOUNT', "Error: " . ($res['error'] ?? 'none'));

// Test 7: Zero refund amount attack
$res = $refundSvc->issueRefund($admissionIdA, ['amount' => 0, 'reason' => 'Zero refund attack'], 1);
assertSecurity("7. Zero refund amount blocked", $res['success'] === false && $res['error'] === 'INVALID_AMOUNT', "Error: " . ($res['error'] ?? 'none'));

$res = $refundSvc->issueRefund($admissionIdA, ['amount' => 10, 'refund_date' => '2026-02-31'], 1);
assertSecurity("7a. Invalid refund calendar date blocked", $res['success'] === false && $res['error'] === 'INVALID_REFUND_DATE', "Error: " . ($res['error'] ?? 'none'));

$res = $refundSvc->issueRefund($admissionIdA, ['amount' => 10, 'refund_date' => date('Y-m-d', strtotime('+1 day'))], 1);
assertSecurity("7b. Future refund date blocked", $res['success'] === false && $res['error'] === 'INVALID_REFUND_DATE', "Error: " . ($res['error'] ?? 'none'));

$res = $refundSvc->issueRefund($admissionIdA, ['amount' => 10, 'refund_method' => 'crypto'], 1);
assertSecurity("7c. Unknown refund method blocked", $res['success'] === false && $res['error'] === 'INVALID_REFUND_METHOD', "Error: " . ($res['error'] ?? 'none'));

$res = $refundSvc->issueRefund($admissionIdA, ['amount' => 10, 'refund_method' => 'bank_transfer'], 1);
assertSecurity("7d. Bank refund without reference blocked", $res['success'] === false && $res['error'] === 'REFUND_REFERENCE_REQUIRED', "Error: " . ($res['error'] ?? 'none'));

$periodService = new FinancePeriodService($conn, $inst1);
$closed = $periodService->save('2026-01-31', 'DEV_TEST January close', 1);
assertSecurity("7e. Authorized accounting period close succeeds", ($closed['status'] ?? '') === 'success', $closed['message'] ?? 'missing');
$res = $refundSvc->issueRefund($admissionIdA, ['amount' => 10, 'refund_date' => '2026-01-31'], 1);
assertSecurity("7f. Refund inside a closed period is blocked", $res['success'] === false && $res['error'] === 'CLOSED_ACCOUNTING_PERIOD', "Error: " . ($res['error'] ?? 'none'));
$reopened = $periodService->save(null, 'DEV_TEST reopen period', 1);
assertSecurity("7g. Authorized accounting period reopen succeeds", ($reopened['status'] ?? '') === 'success', $reopened['message'] ?? 'missing');

// Test 8: Forged nonexistent admission ID
$res = $lifecycleSvc->freezeAdmission(9999999, ['reason' => 'Ghost admission'], 1);
assertSecurity("8. Forged admission ID fails cleanly", $res['success'] === false && $res['error'] === 'ADMISSION_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 9: State machine integrity - Attempting to freeze already frozen admission
$lifecycleSvc->freezeAdmission($admissionIdA, ['reason' => 'First freeze'], 1);
$res = $lifecycleSvc->freezeAdmission($admissionIdA, ['reason' => 'Duplicate freeze'], 1);
assertSecurity("9. Duplicate freeze blocked by state machine", $res['success'] === false && $res['error'] === 'INVALID_STATE', "Error: " . ($res['error'] ?? 'none'));

// Resume admission back to active
$lifecycleSvc->resumeAdmission($admissionIdA, ['reason' => 'Resuming fixture'], 1);

// Test 10: State machine integrity - Attempting to resume already active admission
$res = $lifecycleSvc->resumeAdmission($admissionIdA, ['reason' => 'Resume active'], 1);
assertSecurity("10. Resuming active admission blocked", $res['success'] === false && $res['error'] === 'INVALID_STATE', "Error: " . ($res['error'] ?? 'none'));

// Test 11: Nonexistent Payment ID injection in refund
$fakePayId = 999999;
$res = $refundSvc->issueRefund($admissionIdA, ['amount' => 500, 'payment_id' => $fakePayId], 1);
assertSecurity("11. Foreign/invalid payment_id in refund blocked", $res['success'] === false && $res['error'] === 'PAYMENT_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 12: Nonexistent Invoice ID injection in refund
$fakeInvId = 999999;
$res = $refundSvc->issueRefund($admissionIdA, ['amount' => 500, 'invoice_id' => $fakeInvId], 1);
assertSecurity("12. Foreign/invalid invoice_id in refund blocked", $res['success'] === false && $res['error'] === 'INVOICE_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// -----------------------------------------------------------------------------
// PART 2: Strict Ownership & Balance Verification Tests
// -----------------------------------------------------------------------------

// Test 13: Student ownership mismatch on linked payment (Student A refund with Student B's payment)
$res = $refundSvc->issueRefund($admissionIdA, ['amount' => 200, 'payment_id' => $paymentIdB], 1);
assertSecurity("13. Refund payment belonging to another student blocked", $res['success'] === false && $res['error'] === 'PAYMENT_OWNERSHIP_MISMATCH', "Error: " . ($res['error'] ?? 'none'));

// Test 14: Student ownership mismatch on linked invoice (Student A refund with Student B's invoice)
$res = $refundSvc->issueRefund($admissionIdA, ['amount' => 200, 'invoice_id' => $invoiceIdB], 1);
assertSecurity("14. Refund invoice belonging to another student blocked", $res['success'] === false && $res['error'] === 'INVOICE_NOT_FOUND' || $res['error'] === 'INVOICE_OWNERSHIP_MISMATCH', "Error: " . ($res['error'] ?? 'none'));

// Test 15: Exceeds payment balance cap (Requesting 1500 on a 1000 payment)
$res = $refundSvc->issueRefund($admissionIdA, ['amount' => 1500, 'payment_id' => $paymentIdA], 1);
assertSecurity("15. Refund exceeding payment balance cap blocked", $res['success'] === false && $res['error'] === 'EXCEEDS_PAYMENT_BALANCE', "Error: " . ($res['error'] ?? 'none'));

// Test 16: Exceeds cumulative student paid balance cap (Total student paid is 1000, requesting 1500)
$res = $refundSvc->issueRefund($admissionIdA, ['amount' => 1500], 1);
assertSecurity("16. Refund exceeding cumulative student paid balance blocked", $res['success'] === false && $res['error'] === 'EXCEEDS_STUDENT_PAID_BALANCE', "Error: " . ($res['error'] ?? 'none'));

// Test 17: Valid partial refund succeeds (Requesting 400 on 1000 payment)
$res = $refundSvc->issueRefund($admissionIdA, [
    'amount' => 400.00,
    'payment_id' => $paymentIdA,
    'invoice_id' => $invoiceIdA,
    'refund_method' => 'cash',
    'reason' => 'Valid partial refund'
], 1);
$partialRefundId = $res['refund_id'] ?? 0;
assertSecurity("17. Legitimate partial refund succeeds", $res['success'] === true && $partialRefundId > 0, "Refund ID: $partialRefundId");

$auditStmt = $conn->prepare("SELECT action_code, target_id, changes_json FROM audit_events WHERE institution_id = ? AND idempotency_key = ? LIMIT 1");
$refundAuditKey = "admission-refund:{$partialRefundId}";
$auditStmt->bind_param('is', $inst1, $refundAuditKey);
$auditStmt->execute();
$refundAudit = $auditStmt->get_result()->fetch_assoc();
$auditStmt->close();
$refundChanges = json_decode((string)($refundAudit['changes_json'] ?? ''), true);
assertSecurity(
    "17b. Refund and canonical audit evidence commit together",
    ($refundAudit['action_code'] ?? '') === 'ADMISSION_REFUND_ISSUED'
        && (int)($refundAudit['target_id'] ?? 0) === (int)$partialRefundId
        && (float)($refundChanges['amount']['after'] ?? 0) === 400.0,
    "Audit action: " . ($refundAudit['action_code'] ?? 'missing')
);

$reversedInvoice = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$invoiceIdA} AND institution_id = {$inst1}")->fetch_assoc();
$allocationAmount = (float)($conn->query("SELECT COALESCE(SUM(amount),0) FROM student_admission_refund_allocations WHERE institution_id = {$inst1} AND refund_id = {$partialRefundId}")->fetch_row()[0] ?? 0);
$refundVoucher = $conn->query("SELECT id, status FROM accounting_vouchers WHERE institution_id = {$inst1} AND source_module = 'admission_refund' AND source_id = {$partialRefundId} LIMIT 1")->fetch_assoc();
assertSecurity(
    "17c. Refund reverses invoice, preserves allocation evidence, and posts accounting",
    abs((float)($reversedInvoice['paid_amount'] ?? -1) - 600.0) < 0.001
        && ($reversedInvoice['status'] ?? '') === 'partial'
        && abs($allocationAmount - 400.0) < 0.001
        && ($refundVoucher['status'] ?? '') === 'posted',
    "Invoice paid: " . ($reversedInvoice['paid_amount'] ?? 'missing') . ", allocation: {$allocationAmount}, voucher: " . ($refundVoucher['status'] ?? 'missing')
);
$voidRefundedPayment = (new FeePaymentService($conn, $inst1, 1))->voidPayment($paymentIdA, 'lifecycle-admin@example.test', 1);
$preservedPaymentStatus = (string)($conn->query("SELECT status FROM fee_payments WHERE id = {$paymentIdA} AND institution_id = {$inst1}")->fetch_row()[0] ?? '');
$preservedInvoicePaid = (float)($conn->query("SELECT paid_amount FROM fee_invoices WHERE id = {$invoiceIdA} AND institution_id = {$inst1}")->fetch_row()[0] ?? -1);
assertSecurity(
    "17d. Payment with an official refund cannot be voided",
    ($voidRefundedPayment['status'] ?? '') === 'error'
        && str_contains((string)($voidRefundedPayment['message'] ?? ''), 'official refund')
        && $preservedPaymentStatus === 'captured'
        && abs($preservedInvoicePaid - 600.0) < 0.001,
    "Payment: {$preservedPaymentStatus}, invoice paid: {$preservedInvoicePaid}"
);
$todayReport = FeeReportService::getPaymentReport($conn, $inst1, 1, 'custom', date('Y-m-d'), date('Y-m-d'), new DateTimeZone('Asia/Karachi'), null, false);
$expectedGrossCollections = (float)($conn->query("SELECT COALESCE(SUM(amount),0) FROM fee_payments WHERE institution_id={$inst1} AND session_id=1 AND status='captured' AND payment_date=CURDATE()")->fetch_row()[0] ?? 0);
$expectedRefunds = (float)($conn->query("SELECT COALESCE(SUM(r.amount),0) FROM student_admission_refunds r JOIN student_admissions a ON a.id=r.admission_id AND a.institution_id=r.institution_id WHERE r.institution_id={$inst1} AND a.academic_session_id=1 AND r.refund_date=CURDATE()")->fetch_row()[0] ?? 0);
assertSecurity(
    "17e. Collection report presents captured payments net of refunds",
    abs((float)($todayReport['total_collected'] ?? -1) - ($expectedGrossCollections - $expectedRefunds)) < 0.001
        && abs((float)($todayReport['total_refunded'] ?? -1) - $expectedRefunds) < 0.001,
    "Net: " . ($todayReport['total_collected'] ?? 'missing') . ", refunds: " . ($todayReport['total_refunded'] ?? 'missing')
);

$conn->query("INSERT INTO emergency_receipt_batches (institution_id,session_id,batch_code,serial_start,serial_end,quantity,assigned_to,issued_by) VALUES ({$inst1},1,'DEV_TEST_CREDIT_BATCH_{$studentIdA}',90001,90001,1,'DEV_TEST Desk',1)");
$creditBatchId = (int)$conn->insert_id;
$conn->query("INSERT INTO emergency_receipts (institution_id,batch_id,receipt_code,verification_code,status,student_id,handwritten_roll_no,amount,received_date,reconciled_by,reconciled_at) VALUES ({$inst1},{$creditBatchId},'F-90001','ABCDEF123456','reconciled',{$studentIdA},'{$rollA}',300.00,CURDATE(),1,NOW())");
$creditReceiptId = (int)$conn->insert_id;
$conn->query("INSERT INTO student_fee_credits (institution_id,session_id,student_id,emergency_receipt_id,original_amount,available_amount,status,created_by) VALUES ({$inst1},1,{$studentIdA},{$creditReceiptId},300.00,300.00,'open',1)");
$studentCreditId = (int)$conn->insert_id;
$creditRefund = $refundSvc->issueRefund($admissionIdA, ['amount'=>120.00,'student_credit_id'=>$studentCreditId,'refund_method'=>'cash','reason'=>'Return unapplied emergency advance'], 1);
$creditAfterPartial = $conn->query("SELECT available_amount,status FROM student_fee_credits WHERE id={$studentCreditId} AND institution_id={$inst1}")->fetch_assoc();
assertSecurity(
    "17f. Unapplied emergency credit can be partially refunded officially",
    ($creditRefund['success'] ?? false) === true
        && abs((float)($creditAfterPartial['available_amount'] ?? -1) - 180.0) < 0.001
        && ($creditAfterPartial['status'] ?? '') === 'partial',
    "Available: " . ($creditAfterPartial['available_amount'] ?? 'missing') . ", status: " . ($creditAfterPartial['status'] ?? 'missing')
);
$finalCreditRefund = $refundSvc->issueRefund($admissionIdA, ['amount'=>180.00,'student_credit_id'=>$studentCreditId,'refund_method'=>'cash','reason'=>'Return remaining emergency advance'], 1);
$creditAfterFinal = $conn->query("SELECT available_amount,status FROM student_fee_credits WHERE id={$studentCreditId} AND institution_id={$inst1}")->fetch_assoc();
assertSecurity(
    "17g. Fully returned emergency credit reaches refunded state",
    ($finalCreditRefund['success'] ?? false) === true
        && abs((float)($creditAfterFinal['available_amount'] ?? -1)) < 0.001
        && ($creditAfterFinal['status'] ?? '') === 'refunded',
    "Available: " . ($creditAfterFinal['available_amount'] ?? 'missing') . ", status: " . ($creditAfterFinal['status'] ?? 'missing')
);

// Test 18: Second refund on same payment exceeding remaining balance (Remaining is 600, requesting 700)
$res = $refundSvc->issueRefund($admissionIdA, ['amount' => 700.00, 'payment_id' => $paymentIdA], 1);
assertSecurity("18. Second refund exceeding remaining payment balance blocked", $res['success'] === false && $res['error'] === 'EXCEEDS_PAYMENT_BALANCE', "Error: " . ($res['error'] ?? 'none'));

// -----------------------------------------------------------------------------
// PART 3: Real AJAX Controller Invocation Tests (`student_lifecycle_ajax.php`)
// -----------------------------------------------------------------------------

function dispatchLifecycleAjax(array $session = [], array $post = [], array $get = [], string $method = 'POST'): array {
    $runnerCode = <<<'PHP'
<?php
$targetDb = getenv('LIFECYCLE_TEST_DB') ?: '';
$_ENV['DB_NAME'] = $targetDb;
$_SERVER['DB_NAME'] = $targetDb;
putenv('DB_NAME=' . $targetDb);

$input = json_decode(file_get_contents('php://stdin'), true);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION = $input['session'] ?? [];

$_POST = $input['post'] ?? [];
$_GET = $input['get'] ?? [];
$_REQUEST = array_merge($_GET, $_POST);
$_SERVER['REQUEST_METHOD'] = $input['method'] ?? 'POST';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'PHPUnit-RBAC-Test';
// The isolated test database intentionally has no customer license. Mark the
// harness as the public license-status entrypoint so the controller's own auth,
// RBAC, CSRF, and tenant checks can be exercised without a license redirect.
$_SERVER['PHP_SELF'] = '/student_management/license_status.php';

register_shutdown_function(function() {
    $code = http_response_code();
    if ($code === false || $code === 0) {
        $code = 200;
    }
    $output = ob_get_contents();
    ob_end_clean();
    echo json_encode(['http_code' => $code, 'body' => json_decode($output, true) ?: $output]);
});

ob_start();
require __LIFECYCLE_CONTROLLER__;
PHP;

    $controller = realpath(__DIR__ . '/../student_management/student_lifecycle_ajax.php');
    $tmpScript = tempnam(sys_get_temp_dir(), 'sa_lifecycle_ajax_');
    if ($controller === false || $tmpScript === false) {
        return ['http_code' => 500, 'body' => 'Unable to prepare the lifecycle AJAX test runner.'];
    }

    try {
        $runnerCode = str_replace('__LIFECYCLE_CONTROLLER__', var_export($controller, true), $runnerCode);
        if (file_put_contents($tmpScript, $runnerCode, LOCK_EX) === false) {
            return ['http_code' => 500, 'body' => 'Unable to write the lifecycle AJAX test runner.'];
        }

        $proc = proc_open(
            escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpScript),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($proc)) {
            return ['http_code' => 500, 'body' => 'Unable to start the lifecycle AJAX test runner.'];
        }

        fwrite($pipes[0], json_encode([
            'session' => $session,
            'post' => $post,
            'get' => $get,
            'method' => $method
        ]));
        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        proc_close($proc);

        $res = json_decode($stdout, true);
        return is_array($res) ? $res : ['http_code' => 500, 'body' => trim($stdout . "\n" . $stderr)];
    } finally {
        if (is_file($tmpScript)) unlink($tmpScript);
    }
}

// Test 19: Unauthenticated access blocked with HTTP 401
$r19 = dispatchLifecycleAjax([], [], ['action' => 'get_admission_details', 'student_id' => $studentIdA], 'GET');
assertSecurity("19. AJAX controller blocks unauthenticated access", $r19['http_code'] === 401 && ($r19['body']['error'] ?? '') === 'UNAUTHENTICATED', "HTTP {$r19['http_code']}");

// Test 20: Student role blocked with HTTP 403
$r20 = dispatchLifecycleAjax(
    ['user_id' => 5, 'institution_id' => $inst1, 'role' => 'student', 'perms_refresh_time' => time()],
    [],
    ['action' => 'get_admission_details', 'student_id' => $studentIdA],
    'GET'
);
assertSecurity("20. AJAX controller blocks student role entirely", $r20['http_code'] === 403 && ($r20['body']['error'] ?? '') === 'FORBIDDEN', "HTTP {$r20['http_code']}");

// Test 21: User without 'students' permission blocked with HTTP 403
$r21 = dispatchLifecycleAjax(
    ['user_id' => 2, 'institution_id' => $inst1, 'role' => 'teacher', 'permissions' => ['attendance'], 'perms_refresh_time' => time()],
    [],
    ['action' => 'get_admission_details', 'student_id' => $studentIdA],
    'GET'
);
assertSecurity("21. AJAX controller blocks user without 'students' permission", $r21['http_code'] === 403 && ($r21['body']['error'] ?? '') === 'FORBIDDEN', "HTTP {$r21['http_code']}");

// Test 22: Forged or missing CSRF token on POST blocked with HTTP 403
$validToken = bin2hex(random_bytes(32));
$r22 = dispatchLifecycleAjax(
    ['user_id' => 1, 'institution_id' => $inst1, 'role' => 'admin', 'permissions' => ['students'], 'perms_refresh_time' => time(), 'csrf_token' => $validToken],
    ['action' => 'freeze_admission', 'csrf_token' => 'forged_token_val', 'admission_id' => $admissionIdA],
    [],
    'POST'
);
assertSecurity("22. Forged CSRF token on POST blocked with 403", $r22['http_code'] === 403 && ($r22['body']['error'] ?? '') === 'CSRF_FAILED', "HTTP {$r22['http_code']}");

// Test 23: Valid CSRF token passes verification and reaches controller action
$r23 = dispatchLifecycleAjax(
    ['user_id' => 1, 'institution_id' => $inst1, 'role' => 'super_admin', 'permissions' => ['all'], 'perms_refresh_time' => time(), 'csrf_token' => $validToken],
    ['action' => 'freeze_admission', 'csrf_token' => $validToken, 'admission_id' => $admissionIdA, 'reason' => 'Ajax test freeze'],
    [],
    'POST'
);
assertSecurity("23. Valid CSRF token passes verification", $r23['http_code'] === 200 && ($r23['body']['success'] ?? false) === true, "HTTP {$r23['http_code']}");

// Unfreeze back for subsequent tests
$lifecycleSvc->resumeAdmission($admissionIdA, ['reason' => 'Ajax test unfreeze'], 1);

// Test 24: Finance RBAC guard: Teacher without finance permission blocked from issuing refund
$r24 = dispatchLifecycleAjax(
    ['user_id' => 2, 'institution_id' => $inst1, 'role' => 'teacher', 'permissions' => ['students'], 'perms_refresh_time' => time(), 'csrf_token' => $validToken],
    ['action' => 'issue_refund', 'csrf_token' => $validToken, 'admission_id' => $admissionIdA, 'amount' => 50],
    [],
    'POST'
);
assertSecurity("24. Teacher without finance permission cannot issue refund", $r24['http_code'] === 403 && ($r24['body']['error'] ?? '') === 'FORBIDDEN', "HTTP {$r24['http_code']}");

// Test 25: Finance RBAC guard: Accountant with explicit issue_refund permission is permitted
$r25 = dispatchLifecycleAjax(
    ['user_id' => 3, 'institution_id' => $inst1, 'role' => 'accountant', 'permissions' => ['students'], 'perms_refresh_time' => time(), 'csrf_token' => $validToken],
    ['action' => 'issue_refund', 'csrf_token' => $validToken, 'admission_id' => $admissionIdA, 'amount' => 50, 'reason' => 'Accountant refund test'],
    [],
    'POST'
);
assertSecurity("25. Accountant with issue_refund permission can issue refunds", $r25['http_code'] === 200 && ($r25['body']['success'] ?? false) === true, "HTTP {$r25['http_code']}");

// Test 26: Finance RBAC guard: Staff with ONLY 'issue_refund' permission (NO 'students' permission) can issue refund
$r26 = dispatchLifecycleAjax(
    ['user_id' => 4, 'institution_id' => $inst1, 'role' => 'staff', 'permissions' => ['issue_refund'], 'perms_refresh_time' => time(), 'csrf_token' => $validToken],
    ['action' => 'issue_refund', 'csrf_token' => $validToken, 'admission_id' => $admissionIdA, 'amount' => 50, 'reason' => 'Staff with perm refund test'],
    [],
    'POST'
);
assertSecurity("26. Staff with ONLY 'issue_refund' permission (no 'students' permission) can issue refunds", $r26['http_code'] === 200 && ($r26['body']['success'] ?? false) === true, "HTTP {$r26['http_code']}");

// Test 27: Granular RBAC boundary: Staff with ONLY 'issue_refund' cannot perform lifecycle actions (e.g. cancel)
$r27 = dispatchLifecycleAjax(
    ['user_id' => 4, 'institution_id' => $inst1, 'role' => 'staff', 'permissions' => ['issue_refund'], 'perms_refresh_time' => time(), 'csrf_token' => $validToken],
    ['action' => 'cancel', 'csrf_token' => $validToken, 'admission_id' => $admissionIdA, 'reason' => 'Unauthorized cancellation attempt'],
    [],
    'POST'
);
assertSecurity("27. Staff with ONLY 'issue_refund' permission cannot perform lifecycle mutation (cancel)", $r27['http_code'] === 403, "HTTP {$r27['http_code']}");

// Test 28: Staff with ONLY 'issue_refund' permission CAN read admission details to verify refund eligibility
$r28 = dispatchLifecycleAjax(
    ['user_id' => 4, 'institution_id' => $inst1, 'role' => 'staff', 'permissions' => ['issue_refund'], 'perms_refresh_time' => time()],
    [],
    ['action' => 'get_admission_details', 'student_id' => $studentIdA, 'admission_id' => $admissionIdA],
    'GET'
);
assertSecurity("28. Staff with ONLY 'issue_refund' permission can fetch admission details", $r28['http_code'] === 200 && ($r28['body']['success'] ?? false) === true, "HTTP {$r28['http_code']}");

// Test 29: User without refund or lifecycle permission CANNOT fetch admission details
$r29 = dispatchLifecycleAjax(
    ['user_id' => 2, 'institution_id' => $inst1, 'role' => 'teacher', 'permissions' => [], 'perms_refresh_time' => time()],
    [],
    ['action' => 'get_admission_details', 'student_id' => $studentIdA],
    'GET'
);
assertSecurity("29. Teacher without refund or lifecycle permissions cannot fetch admission details", $r29['http_code'] === 403, "HTTP {$r29['http_code']}");



// -----------------------------------------------------------------------------
// Teardown Test Fixtures
// -----------------------------------------------------------------------------
$allAdmissions = implode(',', [$admissionIdA, $admissionCanId, $admissionIdB]);
$allStudents = implode(',', [$studentIdA, $studentCanId, $studentIdB]);

$conn->query("DELETE FROM student_admission_roll_history WHERE admission_id IN ($allAdmissions)");
$conn->query("DELETE FROM student_admission_status_history WHERE admission_id IN ($allAdmissions)");
$conn->query("DELETE FROM student_admission_refund_allocations WHERE refund_id IN (SELECT id FROM student_admission_refunds WHERE admission_id IN ($allAdmissions))");
$conn->query("DELETE FROM student_admission_refunds WHERE admission_id IN ($allAdmissions)");
$conn->query("DELETE FROM student_fee_credits WHERE student_id IN ($allStudents)");
$conn->query("DELETE FROM emergency_receipts WHERE student_id IN ($allStudents)");
if (!empty($creditBatchId)) $conn->query("DELETE FROM emergency_receipt_batches WHERE id={$creditBatchId} AND institution_id={$inst1}");
$conn->query("DELETE FROM student_admissions WHERE id IN ($allAdmissions)");
$conn->query("DELETE FROM fee_payments WHERE student_id IN ($allStudents)");
$conn->query("DELETE FROM fee_invoices WHERE student_id IN ($allStudents)");
$conn->query("DELETE FROM students WHERE id IN ($allStudents)");

echo "\n===============================================================================\n";
echo "RBAC & Security Attack Test Results: $testsPassed / $testsTotal Passed\n";
echo "===============================================================================\n";

if ($testsPassed === $testsTotal) {
    echo "\033[32mALL RBAC & SECURITY ATTACK CHECKS PASSED!\033[0m\n";
    exit(0);
} else {
    echo "\033[31mSOME RBAC OR SECURITY CHECKS FAILED!\033[0m\n";
    exit(1);
}
