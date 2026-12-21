<?php
/**
 * Test Fee SMS Queueing, Opt-Out Enforcement, Execute Checks, and Phone Normalization
 * 
 * Follows Core Project Rule 6:
 * - Uses dedicated DEV_TEST_ prefixed fixtures.
 * - Guaranteed teardown in try...finally block.
 * - Zero live customer data alteration.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/../connection/db_config.php';
restore_error_handler();
restore_exception_handler();

require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/AttendanceService.php';
require_once __DIR__ . '/../includes/SmsService.php';

function test_assert($condition, $msg) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
    echo "[PASS] $msg\n";
}

$tz = new DateTimeZone('Asia/Karachi');

// Isolated Test Scope using existing institution 1
$testInstitutionId = 1;
$testSessionId = 1;
$testUserId = 1;
$testUserEmail = 'DEV_TEST_full@example.invalid';

$createdStudentIds = [];
$createdInvoiceIds = [];
$createdQueueIds = [];
$fixtureId = bin2hex(random_bytes(4));

try {
    $feeService = new FeeService($conn, $testInstitutionId, $testSessionId, $tz);
    $attService = new AttendanceService($conn, $testInstitutionId, $testSessionId, $testUserId);

    echo "--- Step 1: Testing Robust Phone Normalization ---\n";
    test_assert($feeService->normalizePhone('+abc') === '', "normalizePhone('+abc') returns empty string");
    test_assert($feeService->normalizePhone('abc') === '', "normalizePhone('abc') returns empty string");
    test_assert($feeService->normalizePhone('+') === '', "normalizePhone('+') returns empty string");
    test_assert($feeService->normalizePhone('123') === '', "normalizePhone('123') with < 7 digits returns empty string");
    test_assert($feeService->normalizePhone('03162439395') === '+923162439395', "normalizePhone('03162439395') converts to '+923162439395'");
    test_assert($feeService->normalizePhone('316 2439395') === '+923162439395', "normalizePhone('316 2439395') converts to '+923162439395'");
    test_assert($feeService->normalizePhone('+18596817023') === '+18596817023', "normalizePhone('+18596817023') preserves international E.164");

    test_assert($attService->normalizePhone('+abc') === '', "AttendanceService normalizePhone('+abc') returns empty string");
    test_assert($attService->normalizePhone('03001234567') === '+923001234567', "AttendanceService normalizePhone('03001234567') converts to '+923001234567'");

    $rn1 = 'DEV_RN_V_' . $fixtureId;
    $rn2 = 'DEV_RN_I_' . $fixtureId;
    $validStudentName = 'DEV_TEST_SMS_' . $fixtureId . '_VALID';
    $invalidStudentName = 'DEV_TEST_SMS_' . $fixtureId . '_INVALID';
    $validInvoiceTitle = 'DEV_TEST_SMS_' . $fixtureId . '_VALID';
    $invalidInvoiceTitle = 'DEV_TEST_SMS_' . $fixtureId . '_INVALID';
    $validInvoiceToken = bin2hex(random_bytes(32));

    // Create Isolated Test Fixtures
    $student = $conn->prepare("INSERT INTO students (institution_id, session_id, name, roll_no, class_name, section, parent_phone, phone, status)
        SELECT institution_id, ?, ?, ?, class_name, section, ?, ?, 'active'
        FROM students WHERE institution_id = ? AND session_id = ? AND status = 'active' ORDER BY id LIMIT 1");
    $parent = $phone = '03162439395';
    $student->bind_param('issssii', $testSessionId, $validStudentName, $rn1, $parent, $phone, $testInstitutionId, $testSessionId);
    test_assert($student->execute() && $student->affected_rows === 1, 'Created valid isolated student fixture: ' . $student->error);
    $validStudentId = $conn->insert_id;
    $createdStudentIds[] = $validStudentId;

    $parent = '+abc';
    $phone = 'invalid';
    $student->bind_param('issssii', $testSessionId, $invalidStudentName, $rn2, $parent, $phone, $testInstitutionId, $testSessionId);
    test_assert($student->execute() && $student->affected_rows === 1, 'Created invalid isolated student fixture: ' . $student->error);
    $invalidStudentId = $conn->insert_id;
    $createdStudentIds[] = $invalidStudentId;

    $conn->query("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, total_amount, paid_amount, due_date, status, token)
                  VALUES ($testInstitutionId, $testSessionId, $validStudentId, '$validInvoiceTitle', 5000.00, 0.00, '2026-09-30', 'unpaid', '$validInvoiceToken')");
    test_assert($conn->affected_rows === 1, 'Created valid isolated invoice fixture');
    $validInvoiceId = $conn->insert_id;
    $createdInvoiceIds[] = $validInvoiceId;

    $conn->query("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, total_amount, paid_amount, due_date, status) 
                  VALUES ($testInstitutionId, $testSessionId, $invalidStudentId, '$invalidInvoiceTitle', 3000.00, 0.00, '2026-09-30', 'unpaid')");
    test_assert($conn->affected_rows === 1, 'Created invalid isolated invoice fixture');
    $invalidInvoiceId = $conn->insert_id;
    $createdInvoiceIds[] = $invalidInvoiceId;

    echo "--- Step 2: Testing Fee SMS Opt-Out Enforcement (enable_sms_fees = 0) ---\n";
    $disabledFeeSettings = [
        'enable_sms' => 1,
        'enable_sms_fees' => 0,
        'messaging_mode' => 'sms'
    ];
    $resOptOut = $feeService->resendInvoiceSMS($validInvoiceId, ['institution_name' => 'DEV_TEST_Inst'], $disabledFeeSettings, $testUserId, $testUserEmail);
    test_assert($resOptOut['status'] === 'error', "resendInvoiceSMS fails closed when enable_sms_fees = 0");
    test_assert(strpos($resOptOut['message'], 'disabled') !== false, "Error message informs user fee SMS is disabled");

    echo "--- Step 3: Testing Global SMS Disabled (enable_sms = 0) ---\n";
    $disabledGlobalSettings = [
        'enable_sms' => 0,
        'enable_sms_fees' => 1,
        'messaging_mode' => 'sms'
    ];
    $resGlobal = $feeService->resendInvoiceSMS($validInvoiceId, ['institution_name' => 'DEV_TEST_Inst'], $disabledGlobalSettings, $testUserId, $testUserEmail);
    test_assert($resGlobal['status'] === 'error', "resendInvoiceSMS fails closed when global enable_sms = 0");

    echo "--- Step 4: Testing Invalid Phone Rejection ---\n";
    $enabledSettings = [
        'enable_sms' => 1,
        'enable_sms_fees' => 1,
        'messaging_mode' => 'sms',
        'sms_template_fees' => 'Fee Alert: [Student Name], invoice [Invoice #] for [Amount] is due on [Due Date].'
    ];
    $resInvalidPhone = $feeService->resendInvoiceSMS($invalidInvoiceId, ['institution_name' => 'DEV_TEST_Inst'], $enabledSettings, $testUserId, $testUserEmail);
    test_assert($resInvalidPhone['status'] === 'error', "resendInvoiceSMS rejects student with non-digit phone number");
    test_assert(strpos($resInvalidPhone['message'], 'valid') !== false, "Error message indicates no valid phone number found");

    echo "--- Step 5: Testing Successful Invoice SMS Enqueuing on Isolated Fixture ---\n";
    $legacyAuditKey = 'fee_invoice_notice:sms:' . $validInvoiceId . ':' . intdiv(time(), 300) . ':actor:' . $testUserId;
    $legacyAuditCreated = (new AuditEventService($conn))->record([
        'institution_id' => $testInstitutionId,
        'actor_user_id' => $testUserId,
        'actor_email' => $testUserEmail,
        'action_code' => 'FEE_INVOICE_NOTIFICATION_REQUESTED',
        'module' => 'fee',
        'target_type' => 'invoice',
        'target_id' => 'legacy-' . $validInvoiceId,
        'summary' => 'DEV_TEST legacy invoice notification audit identity',
        'idempotency_key' => $legacyAuditKey,
        'source_table' => 'fee_invoices',
        'source_id' => $validInvoiceId,
    ]);
    test_assert($legacyAuditCreated, 'Created a conflicting legacy audit identity fixture');
    $resSuccess = $feeService->resendInvoiceSMS($validInvoiceId, ['institution_name' => 'DEV_TEST_Inst'], $enabledSettings, $testUserId, $testUserEmail);
    test_assert($resSuccess['status'] === 'success', "resendInvoiceSMS bypasses legacy audit-key collisions and queues the valid test invoice");

    $qCheck = $conn->query("SELECT * FROM sms_queue WHERE institution_id = $testInstitutionId AND student_id = $validStudentId ORDER BY id DESC LIMIT 1")->fetch_assoc();
    test_assert($qCheck !== null, "Queue record was created in sms_queue for isolated test institution");
    test_assert($qCheck['status'] === 'pending', "Queue status is pending");
    test_assert(strpos($qCheck['message'], 'Fee Alert:') !== false, "Message contains formatted fee template");
    test_assert(strpos($qCheck['message'], 'Voucher:') !== false && strpos($qCheck['message'], 'print-challan?token=' . $validInvoiceToken) !== false, "Message contains the secure printable voucher link");
    $feeInvoiceSource = (string)file_get_contents(__DIR__ . '/../includes/FeeInvoiceService.php');
    test_assert(substr_count($feeInvoiceSource, 'appendVoucherLink($message,') === 2 && substr_count($feeInvoiceSource, 'appendVoucherLink($msg,') === 1, "Manual, scheduled, and bulk fee notices all append the voucher link");
    test_assert($qCheck['phone_number'] === '+923162439395', "Recipient phone is normalized to +923162439395");
    $createdQueueIds[] = (int)$qCheck['id'];
    $duplicateNotice = $feeService->resendInvoiceSMS($validInvoiceId, ['institution_name' => 'DEV_TEST_Inst'], $enabledSettings, $testUserId, $testUserEmail);
    $invoiceQueueCount = (int)$conn->query("SELECT COUNT(*) AS total FROM sms_queue WHERE institution_id={$testInstitutionId} AND business_type='fee_invoice' AND business_id='{$validInvoiceId}'")->fetch_assoc()['total'];
    test_assert(($duplicateNotice['status'] ?? '') === 'success' && $invoiceQueueCount === 1, 'Repeated fee notice submission is idempotent');
    $auditStmt = $conn->prepare("SELECT actor_user_id, metadata_json, idempotency_key FROM audit_events WHERE institution_id = ? AND action_code = 'FEE_INVOICE_NOTIFICATION_REQUESTED' AND target_id = ? ORDER BY id DESC LIMIT 1");
    $invoiceTarget = (string)$validInvoiceId;
    $auditStmt->bind_param('is', $testInstitutionId, $invoiceTarget);
    $auditStmt->execute();
    $notificationAudit = $auditStmt->get_result()->fetch_assoc() ?: [];
    $auditStmt->close();
    test_assert((int)($notificationAudit['actor_user_id'] ?? 0) === $testUserId, 'Fee notification audit identifies the acting user');
    test_assert(str_contains((string)($notificationAudit['metadata_json'] ?? ''), 'sms'), 'Fee notification audit records the requested channel');
    test_assert(str_contains((string)($notificationAudit['idempotency_key'] ?? ''), ':audit:v2:actor:'), 'Fee notification audit uses the versioned resend identity');

    $secondInvoiceTitle = 'DEV_TEST_SMS_' . $fixtureId . '_SECOND';
    $secondTitleEscaped = $conn->real_escape_string($secondInvoiceTitle);
    $conn->query("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, total_amount, paid_amount, due_date, status)
                  VALUES ($testInstitutionId, $testSessionId, $validStudentId, '$secondTitleEscaped', 2500.00, 0.00, '2026-10-15', 'unpaid')");
    test_assert($conn->affected_rows === 1, 'Created second invoice for independent notification scope');
    $secondInvoiceId = (int)$conn->insert_id;
    $createdInvoiceIds[] = $secondInvoiceId;
    $secondNotice = $feeService->resendInvoiceSMS($secondInvoiceId, ['institution_name' => 'DEV_TEST_Inst'], $enabledSettings, $testUserId, $testUserEmail);
    $secondQueue = $conn->query("SELECT id FROM sms_queue WHERE institution_id = $testInstitutionId AND business_type = 'fee_invoice' AND business_id = '$secondInvoiceId' ORDER BY id DESC LIMIT 1")->fetch_assoc();
    test_assert(($secondNotice['status'] ?? '') === 'success' && !empty($secondQueue['id']), 'Different invoices remain independently sendable in the same window');
    $createdQueueIds[] = (int)$secondQueue['id'];

    $feesController = file_get_contents(__DIR__ . '/../student_management/fees.php');
    test_assert($feesController !== false
        && str_contains($feesController, '$notificationActions = [\'resend_invoice_email\', \'resend_invoice_sms\']')
        && str_contains($feesController, "'fees_' . \$action, 3, 300"),
        'Invoice resend endpoints enforce the shared five-minute tenant/user/invoice throttle');

    echo "--- Step 6: Testing Attendance Queue Empty-Phone Guard ---\n";
    // Invoke triggerSmsQueue via Reflection to test the guard directly
    $refMethod = new ReflectionMethod(AttendanceService::class, 'triggerSmsQueue');
    $refMethod->setAccessible(true);

    $testStudentObjInvalid = [
        'id' => $invalidStudentId,
        'name' => 'DEV_TEST_Student_Invalid',
        'parent_phone' => '+abc',
        'class_name' => 'Class 10',
        'section' => 'B',
        'roll_no' => $rn2
    ];
    $testAttSettings = [
        'enable_sms' => 1,
        'sms_template_checkin' => 'Hello [Student Name], checked in at [Time].',
        'messaging_mode' => 'sms'
    ];

    $preCount = (int)$conn->query("SELECT COUNT(*) as c FROM sms_queue WHERE institution_id = $testInstitutionId AND student_id = $invalidStudentId")->fetch_assoc()['c'];
    $refMethod->invoke($attService, 'checkin', $testStudentObjInvalid, $testAttSettings, '08:00:00', date('Y-m-d'));
    $postCount = (int)$conn->query("SELECT COUNT(*) as c FROM sms_queue WHERE institution_id = $testInstitutionId AND student_id = $invalidStudentId")->fetch_assoc()['c'];
    test_assert($preCount === $postCount, "AttendanceService does not enqueue SMS when normalized phone is invalid or empty");

    echo "--- ALL FEE & ATTENDANCE SMS TESTS PASSED SUCCESSFULLY ---\n";

} finally {
    if (!empty($createdInvoiceIds)) {
        $idsStr = implode(',', array_map('intval', $createdInvoiceIds));
        $targetIds = implode(',', array_map(static fn(int $id): string => "'{$id}'", $createdInvoiceIds));
        $conn->query("DELETE FROM audit_events WHERE institution_id = $testInstitutionId AND action_code = 'FEE_INVOICE_NOTIFICATION_REQUESTED' AND ((source_table = 'fee_invoices' AND source_id IN ($idsStr)) OR target_id IN ($targetIds))");
    }
    // Guaranteed Teardown of Isolated Test Data
    if (!empty($createdQueueIds)) {
        $idsStr = implode(',', array_map('intval', $createdQueueIds));
        $conn->query("DELETE FROM sms_queue WHERE institution_id = $testInstitutionId AND id IN ($idsStr)");
    }
    if (!empty($createdInvoiceIds)) {
        $idsStr = implode(',', array_map('intval', $createdInvoiceIds));
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = $testInstitutionId AND id IN ($idsStr)");
    }
    if (!empty($createdStudentIds)) {
        $idsStr = implode(',', array_map('intval', $createdStudentIds));
        $conn->query("DELETE FROM students WHERE institution_id = $testInstitutionId AND id IN ($idsStr)");
    }
    echo "--- Guaranteed Test Fixture Teardown Completed ---\n";
}
