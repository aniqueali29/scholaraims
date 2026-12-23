<?php
/**
 * Provisional admission transaction and last-seat boundary checks.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionFormVoucherService.php';
require_once __DIR__ . '/../includes/ProvisionalAdmissionService.php';
require_once __DIR__ . '/../includes/AdmissionPaymentGateService.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/StudentFeePlanService.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';
require_once __DIR__ . '/../includes/StudentPaymentLifecycleService.php';
require_once __DIR__ . '/../includes/AdmissionReportsService.php';

$passed = 0;
$failed = 0;
function provisionalAssert(bool $condition, string $message): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$message}\n";
        return;
    }
    $failed++;
    echo "[FAIL] {$message}\n";
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionId = 0;
$otherInstitutionId = 0;
$sessionId = 0;
$otherSessionId = 0;
$departmentId = 0;
$technologyId = 0;
$classId = 0;
$sectionId = 0;
$planIds = [];
$voucherIds = [];
$studentIds = [];
$admissionUpdateFailureTrigger = '';
$auditFailureTrigger = '';
$email = "dev_test_provisional_{$suffix}@example.invalid";
$previousSmtpEnabled = $_ENV['SMTP_ENABLED'] ?? null;
$previousMailConfigLocked = $_ENV['MAIL_CONFIG_LOCKED'] ?? null;
$businessDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');

try {
    $_ENV['SMTP_ENABLED'] = 'false';
    $_ENV['MAIL_CONFIG_LOCKED'] = 'true';
    MailConfig::bootstrap($conn);
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $institutionName = "DEV_TEST_Provisional_{$suffix}";
    $stmt->bind_param('ss', $institutionName, $email);
    $stmt->execute();
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $otherInstitutionName = "DEV_TEST_Provisional_Other_{$suffix}";
    $otherEmail = "dev_test_provisional_other_{$suffix}@example.invalid";
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $otherInstitutionName, $otherEmail);
    $stmt->execute();
    $otherInstitutionId = (int)$stmt->insert_id;
    $stmt->close();

    $otherSessionName = "DEV_TEST_Other_Session_{$suffix}";
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $otherInstitutionId, $otherSessionName, $otherSessionName);
    $stmt->execute();
    $otherSessionId = (int)$stmt->insert_id;
    $stmt->close();

    $sessionName = "DEV_TEST_Session_{$suffix}";
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $stmt->execute();
    $sessionId = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
    $stmt->bind_param('ii', $sessionId, $institutionId);
    $stmt->execute();
    $stmt->close();

    $departmentName = "DEV_TEST_Department_{$suffix}";
    $stmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
    $stmt->bind_param('is', $institutionId, $departmentName);
    $stmt->execute();
    $departmentId = (int)$stmt->insert_id;
    $stmt->close();

    $technologyName = "DEV_TEST_Technology_{$suffix}";
    $technologyCode = 'PV' . substr($suffix, 0, 6);
    $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name, code, seat_capacity) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $departmentId, $technologyName, $technologyCode);
    $stmt->execute();
    $technologyId = (int)$stmt->insert_id;
    $stmt->close();

    $className = "DEV_TEST_Class_{$suffix}";
    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1)");
    $stmt->bind_param('is', $institutionId, $className);
    $stmt->execute();
    $classId = (int)$stmt->insert_id;
    $stmt->close();

    $section = 'A';
    $stmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $institutionId, $className, $section);
    $stmt->execute();
    $sectionId = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO global_attendance_settings (institution_id, scanner_class_name, provisional_seat_hold_hours) VALUES (?, 'DEV_TEST Class', 48)");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES (?, ?, ?, ?, 1)");
    $admissionName = "DEV_TEST_Admission_{$suffix}";
    $admissionType = 'admission';
    $admissionAmount = 1000.00;
    $stmt->bind_param('issd', $institutionId, $admissionName, $admissionType, $admissionAmount);
    $stmt->execute();
    $admissionPlanId = (int)$stmt->insert_id;
    $planIds[] = $admissionPlanId;

    $tuitionName = "DEV_TEST_Tuition_{$suffix}";
    $tuitionType = 'tuition';
    $tuitionAmount = 12000.00;
    $stmt->bind_param('issd', $institutionId, $tuitionName, $tuitionType, $tuitionAmount);
    $stmt->execute();
    $tuitionPlanId = (int)$stmt->insert_id;
    $planIds[] = $tuitionPlanId;
    $stmt->close();

    $otherSessionPlanName = "DEV_TEST_Other_Session_Tuition_{$suffix}";
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, plan_type, total_amount, is_active) VALUES (?, ?, ?, 'tuition', 12000, 1)");
    $stmt->bind_param('iis', $institutionId, $otherSessionId, $otherSessionPlanName);
    $stmt->execute();
    $otherSessionPlanId = (int)$stmt->insert_id;
    $planIds[] = $otherSessionPlanId;
    $stmt->close();

    $item = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES (?, ?, ?, 1)");
    $admissionLabel = 'Admission Fee';
    $item->bind_param('isd', $admissionPlanId, $admissionLabel, $admissionAmount);
    $item->execute();
    $tuitionLabel = 'Tuition Fee';
    $item->bind_param('isd', $tuitionPlanId, $tuitionLabel, $tuitionAmount);
    $item->execute();
    $item->close();

    $passwordHash = password_hash('DEV_TEST_only', PASSWORD_DEFAULT);
    $roleUsers = [
        ['Admissions Operator', "dev_test_admissions_{$suffix}@example.invalid", 'staff', 'admission_lifecycle'],
        ['Finance Operator', "dev_test_finance_{$suffix}@example.invalid", 'accountant', 'finance'],
        ['Academic HOD', "dev_test_hod_{$suffix}@example.invalid", 'hod', 'students'],
        ['Super Admin', $email, 'admin', 'all'],
    ];
    $roleStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, permissions, is_verified) VALUES (?, ?, ?, ?, ?, ?, 1)");
    foreach ($roleUsers as [$roleName, $roleEmail, $role, $permissions]) {
        $roleStmt->bind_param('isssss', $institutionId, $roleName, $roleEmail, $passwordHash, $role, $permissions);
        $roleStmt->execute();
    }
    $roleStmt->close();

    $sessionRole = $_SESSION['role'] ?? null;
    unset($_SESSION['role']);
    $roleCapacityService = new ProgramCapacityService($conn, $institutionId, $sessionId);
    provisionalAssert(!$roleCapacityService->canUserOverride($roleUsers[0][1]), 'Admissions role cannot override seat capacity');
    provisionalAssert(!$roleCapacityService->canUserOverride($roleUsers[1][1]), 'Finance role cannot override seat capacity');
    provisionalAssert(!$roleCapacityService->canUserOverride($roleUsers[2][1]), 'Academic HOD role cannot override seat capacity');
    provisionalAssert($roleCapacityService->canUserOverride($roleUsers[3][1]), 'Administrator role can override seat capacity');
    if ($sessionRole !== null) {
        $_SESSION['role'] = $sessionRole;
    }

    $voucherService = new AdmissionFormVoucherService($conn, $institutionId, $sessionId);
    $provisionalService = new ProvisionalAdmissionService($conn, $institutionId, $sessionId);
    $packageValidator = new ReflectionMethod($provisionalService, 'validateRequiredPackages');
    $requiredPackages = [
        ['plan_type' => 'admission', 'plan_name' => $admissionName, 'billing_mode' => 'one_time'],
        ['plan_type' => 'tuition', 'plan_name' => $tuitionName, 'billing_mode' => 'one_time'],
    ];
    provisionalAssert($packageValidator->invoke($provisionalService, $requiredPackages) === null, 'Pay-at-once tuition is accepted for provisional admission');
    $requiredPackages[1]['billing_mode'] = 'deferred';
    provisionalAssert($packageValidator->invoke($provisionalService, $requiredPackages) === null, 'Deferred tuition is accepted for provisional admission');
    $requiredPackages[1]['billing_mode'] = 'annual';
    provisionalAssert($packageValidator->invoke($provisionalService, $requiredPackages) !== null, 'Unsupported tuition billing modes remain rejected');
    $requiredPackages[1] = ['plan_type' => 'scholarship', 'plan_name' => 'DEV_TEST Quarter Freeship', 'billing_mode' => 'installments'];
    provisionalAssert(
        str_contains((string)$packageValidator->invoke($provisionalService, $requiredPackages), 'Concession field'),
        'Scholarship and freeship records cannot be submitted as tuition fee packages'
    );
    $makeVoucher = function(string $name) use ($voucherService, $technologyId, $sessionId, $email, &$voucherIds): array {
        $result = $voucherService->create([
            'candidate_name' => $name,
            'father_name' => 'DEV_TEST Father',
            'phone' => '03001234567',
            'email' => 'dev_test_candidate_' . strtolower(preg_replace('/[^a-z0-9]+/i', '_', $name)) . '@example.invalid',
            'technology_id' => $technologyId,
            'session_id' => $sessionId,
        ], $email);
        if (($result['status'] ?? '') === 'success') {
            $voucherIds[] = (int)$result['id'];
        }
        return $result;
    };
    $payload = function(string $voucherNo) use ($className, $section, $admissionPlanId, $tuitionPlanId, $businessDate): array {
        return [
            'voucher_ref' => $voucherNo,
            'class_name' => $className,
            'section' => $section,
            'shift' => 'Morning',
            'admission_type' => 'regular',
            'fee_plan_assignments' => [
                ['fee_plan_id' => $admissionPlanId, 'billing_mode' => 'one_time', 'first_due_date' => $businessDate],
                ['fee_plan_id' => $tuitionPlanId, 'billing_mode' => 'installments', 'installment_count' => 3, 'first_due_date' => $businessDate],
            ],
        ];
    };

    $firstVoucher = $makeVoucher("DEV_TEST Candidate One {$suffix}");
    provisionalAssert(($firstVoucher['status'] ?? '') === 'success', 'Created the first admission form voucher');
    $unpaidResult = $provisionalService->createFromPaidVoucher($payload((string)$firstVoucher['voucher_no']), $email);
    provisionalAssert(($unpaidResult['status'] ?? '') === 'error', 'Unpaid form voucher cannot create a provisional admission');

    $paidResult = $voucherService->markPaid((int)$firstVoucher['id'], $email);
    provisionalAssert(($paidResult['status'] ?? '') === 'success', 'Admission form voucher payment moves the workflow forward');
    provisionalAssert(($paidResult['email_delivery']['status'] ?? '') === 'skipped', 'Disabled form-payment receipt is reported as skipped');
    provisionalAssert(str_contains((string)($paidResult['message'] ?? ''), 'Finance email delivery is disabled'), 'Disabled Finance email is reported accurately');
    $workflow = (string)($conn->query("SELECT workflow_status FROM admission_form_vouchers WHERE id = " . (int)$firstVoucher['id'])->fetch_assoc()['workflow_status'] ?? '');
    provisionalAssert($workflow === 'form_paid', 'Paid form voucher is marked form_paid');
    $verifiedCandidateName = "DEV_TEST Verified Candidate {$suffix}";
    provisionalAssert(($voucherService->correctCandidateName((int)$firstVoucher['id'], $verifiedCandidateName, 'marksheet', 'Name verified against the original marksheet.', $email)['status'] ?? '') === 'success',
        'Paid unlinked form name can be corrected against a document');
    $correctedVoucher = $voucherService->findByRef((string)$firstVoucher['voucher_no'])['voucher'] ?? [];
    provisionalAssert(($correctedVoucher['candidate_name'] ?? '') === $verifiedCandidateName
        && ($correctedVoucher['candidate_name_at_issue'] ?? '') === "DEV_TEST Candidate One {$suffix}"
        && ($correctedVoucher['status'] ?? '') === 'paid', 'Name correction preserves the original issued name and paid voucher');
    provisionalAssert($voucherService->count(['q' => "DEV_TEST Candidate One {$suffix}"]) === 1
        && $voucherService->count(['q' => $verifiedCandidateName]) === 1
        && $voucherService->count(['q' => (string)$firstVoucher['voucher_no']]) === 1,
        'Admission Intake finds the voucher by original name, corrected name, and voucher number');
    provisionalAssert($voucherService->countAccountingExceptions() === 1, 'Missing account setup leaves a visible form accounting exception');
    provisionalAssert(($voucherService->retryAccountingPosting((int)$firstVoucher['id'], $email)['status'] ?? '') === 'error', 'Accounting repair fails safely until accounts are configured');
    $cashCode = 'DEV-CASH-' . $suffix;
    $incomeCode = 'DEV-FEE-' . $suffix;
    $accountStmt = $conn->prepare("INSERT INTO accounting_accounts (institution_id, account_code, account_name, account_type, normal_balance, is_cash_account) VALUES (?, ?, 'DEV_TEST Form Cash', 'asset', 'debit', 1), (?, ?, 'DEV_TEST Form Fee Income', 'income', 'credit', 0)");
    $accountStmt->bind_param('isis', $institutionId, $cashCode, $institutionId, $incomeCode);
    $accountStmt->execute();
    $accountStmt->close();
    provisionalAssert(($voucherService->retryAccountingPosting((int)$firstVoucher['id'], $email)['status'] ?? '') === 'success', 'Accounting repair posts once accounts are configured');
    provisionalAssert($voucherService->countAccountingExceptions() === 0, 'Repaired form collection leaves no accounting exception');
    provisionalAssert(($voucherService->retryAccountingPosting((int)$firstVoucher['id'], $email)['status'] ?? '') === 'error', 'Accounting repair does not duplicate a posted entry');
    $auditCollectVoucher = $makeVoucher("DEV_TEST Audit Collect {$suffix}");
    $auditCancelVoucher = $makeVoucher("DEV_TEST Audit Cancel {$suffix}");
    $auditDeleteVoucher = $makeVoucher("DEV_TEST Audit Delete {$suffix}");
    $auditFailureTrigger = 'dev_test_afv_audit_' . strtolower($suffix);
    $conn->query("CREATE TRIGGER `{$auditFailureTrigger}` BEFORE INSERT ON audit_events FOR EACH ROW BEGIN
        IF NEW.institution_id = {$institutionId} AND NEW.action_code IN ('ADMISSION_FORM_VOUCHER_CREATE', 'ADMISSION_FORM_VOUCHER_COLLECT', 'ADMISSION_FORM_VOUCHER_CANCEL', 'ADMISSION_FORM_VOUCHER_DELETE', 'ADMISSION_FORM_CANDIDATE_NAME_CORRECTED')
        THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DEV_TEST audit writer failure'; END IF; END");
    $failedCreate = $makeVoucher("DEV_TEST Audit Create {$suffix}");
    provisionalAssert(($failedCreate['status'] ?? '') === 'error', 'Voucher creation rolls back when audit evidence fails');
    provisionalAssert(($voucherService->markPaid((int)$auditCollectVoucher['id'], $email)['status'] ?? '') === 'error'
        && (string)($conn->query('SELECT status FROM admission_form_vouchers WHERE id = ' . (int)$auditCollectVoucher['id'])->fetch_assoc()['status'] ?? '') === 'unpaid',
        'Form collection rolls back when audit evidence fails');
    provisionalAssert(($voucherService->cancel((int)$auditCancelVoucher['id'], $email)['status'] ?? '') === 'error'
        && (string)($conn->query('SELECT status FROM admission_form_vouchers WHERE id = ' . (int)$auditCancelVoucher['id'])->fetch_assoc()['status'] ?? '') === 'unpaid',
        'Form cancellation rolls back when audit evidence fails');
    provisionalAssert(($voucherService->deleteUnpaid((int)$auditDeleteVoucher['id'], $email)['status'] ?? '') === 'error'
        && (int)($conn->query('SELECT COUNT(*) AS n FROM admission_form_vouchers WHERE id = ' . (int)$auditDeleteVoucher['id'])->fetch_assoc()['n'] ?? 0) === 1,
        'Form deletion rolls back when audit evidence fails');
    provisionalAssert(($voucherService->correctCandidateName((int)$firstVoucher['id'], 'DEV_TEST Audit Name', 'marksheet', 'Audit failure must preserve the name.', $email)['status'] ?? '') === 'error'
        && (($voucherService->findByRef((string)$firstVoucher['voucher_no'])['voucher']['candidate_name'] ?? '') === $verifiedCandidateName),
        'Name correction rolls back when audit evidence fails');
    $conn->query("DROP TRIGGER IF EXISTS `{$auditFailureTrigger}`");
    $auditFailureTrigger = '';

    $noEmailVoucher = $makeVoucher("DEV_TEST Candidate Without Email {$suffix}");
    $conn->query("UPDATE admission_form_vouchers SET email = NULL WHERE id = " . (int)$noEmailVoucher['id']);
    $noEmailPaidResult = $voucherService->markPaid((int)$noEmailVoucher['id'], $email);
    provisionalAssert(str_contains((string)($noEmailPaidResult['message'] ?? ''), 'no valid candidate email is recorded'), 'Missing candidate email is not misreported as disabled delivery');
    $transferPayload = $payload((string)$firstVoucher['voucher_no']);
    $transferPayload['admission_type'] = 'transfer';
    $transferResult = $provisionalService->createFromPaidVoucher($transferPayload, $email);
    provisionalAssert(
        ($transferResult['status'] ?? '') === 'error'
        && str_contains(strtolower((string)($transferResult['message'] ?? '')), 'lifecycle'),
        'New-admission workflow rejects transfer and directs staff to student lifecycle'
    );
    $directWrongYearPayload = $payload((string)$firstVoucher['voucher_no']);
    $directWrongYearPayload['admission_type'] = 'direct_2nd_year';
    $directWrongYearResult = $provisionalService->createFromPaidVoucher($directWrongYearPayload, $email);
    provisionalAssert(
        ($directWrongYearResult['status'] ?? '') === 'error'
        && str_contains(strtolower((string)($directWrongYearResult['message'] ?? '')), 'year 2'),
        'Direct 2nd Year admission rejects a class configured as academic Year 1'
    );
    $wrongSessionPayload = $payload((string)$firstVoucher['voucher_no']);
    $wrongSessionPayload['fee_plan_assignments'][1]['fee_plan_id'] = $otherSessionPlanId;
    $wrongSessionResult = $provisionalService->createFromPaidVoucher($wrongSessionPayload, $email);
    provisionalAssert(($wrongSessionResult['status'] ?? '') === 'error' && str_contains(strtolower((string)($wrongSessionResult['message'] ?? '')), 'session'), 'Provisional admission rejects a fee package from another academic session');
    $workflowAfterWrongPlan = (string)($conn->query("SELECT workflow_status FROM admission_form_vouchers WHERE id = " . (int)$firstVoucher['id'])->fetch_assoc()['workflow_status'] ?? '');
    provisionalAssert($workflowAfterWrongPlan === 'form_paid', 'Session-mismatched package rejection leaves the paid voucher reusable');

    $concurrentConn = new mysqli($servername, $username, $password, $dbname, $dbport);
    $concurrentConn->query('SET SESSION innodb_lock_wait_timeout = 1');
    $conn->begin_transaction();
    (new ProgramCapacityService($conn, $institutionId, $sessionId))->assertAndLockSeat($technologyId, $sessionId, null, false, null, $email);
    $concurrentAttempt = (new ProvisionalAdmissionService($concurrentConn, $institutionId, $sessionId))->createFromPaidVoucher($payload((string)$firstVoucher['voucher_no']), $email);
    $conn->rollback();
    $concurrentConn->close();
    provisionalAssert(
        ($concurrentAttempt['status'] ?? '') === 'error'
        && (str_contains(strtolower((string)($concurrentAttempt['message'] ?? '')), 'lock wait')
            || str_contains(strtolower((string)($concurrentAttempt['message'] ?? '')), 'timeout')),
        'Concurrent provisional request waits on the locked last-seat scope'
    );

    $created = $provisionalService->createFromPaidVoucher($payload((string)$firstVoucher['voucher_no']), $email);
    if (($created['status'] ?? '') !== 'success') {
        echo '[INFO] Provisional creation error: ' . (string)($created['message'] ?? 'Unknown error') . "\n";
    }
    provisionalAssert(($created['status'] ?? '') === 'success', 'Paid form voucher creates a provisional admission');
    if (($created['status'] ?? '') === 'success') {
        $studentIds[] = (int)$created['student_id'];
    }

    $studentId = (int)($created['student_id'] ?? 0);
    $student = $conn->query("SELECT name, roll_no, username, status, email FROM students WHERE institution_id = {$institutionId} AND id = {$studentId}")->fetch_assoc() ?: [];
    provisionalAssert(($student['name'] ?? '') === $verifiedCandidateName, 'Provisional admission uses the verified candidate name');
    provisionalAssert(($voucherService->correctCandidateName((int)$firstVoucher['id'], 'DEV_TEST Later Edit', 'marksheet', 'Attempt after admission creation.', $email)['status'] ?? '') === 'error',
        'Linked form name cannot be silently rewritten after admission creation');
    provisionalAssert(str_starts_with((string)($student['roll_no'] ?? ''), 'PA-'), 'Provisional reference is stored without assigning an official roll');
    provisionalAssert(empty($student['username']) && ($student['status'] ?? '') === 'pending_payment', 'Provisional student has no login and remains pending payment');
    provisionalAssert(filter_var($student['email'] ?? '', FILTER_VALIDATE_EMAIL) !== false, 'Candidate email is copied to the provisional student');

    $pendingFilters = ['q' => (string)$firstVoucher['voucher_no'], 'admission_stage' => 'pending_payment'];
    $listedVoucherRows = $voucherService->list($pendingFilters, 1, 25);
    $listedVoucher = $listedVoucherRows[0] ?? [];
    provisionalAssert($voucherService->count($pendingFilters) === 1, 'Admission Intake stage filter finds the pending initial-payment record');
    $pendingSummary = $voucherService->getStageSummary(['q' => (string)$firstVoucher['voucher_no']]);
    provisionalAssert(
        ($pendingSummary['total'] ?? 0) === 1 && ($pendingSummary['pending_payment'] ?? 0) === 1,
        'Admission Intake stage summary counts the pending admission once'
    );
    provisionalAssert(
        ($listedVoucher['workflow_status'] ?? '') === 'provisional'
        && empty($listedVoucher['provisional_payment_complete'])
        && empty($listedVoucher['provisional_admission_paid'])
        && empty($listedVoucher['provisional_tuition_first_paid'])
        && !empty($listedVoucher['provisional_next_invoice'])
        && !empty($listedVoucher['seat_reserved_until']),
        'Admission Intake lists the reserved seat as a provisional admission pending payment'
    );
    provisionalAssert(
        ($listedVoucher['provisional_challan_tokens'] ?? []) === ($created['challan_tokens'] ?? []),
        'Admission Intake exposes the required provisional challans for reprinting'
    );
    $listedFeeSummary = $listedVoucher['provisional_fee_summary'] ?? [];
    provisionalAssert(
        (float)($listedFeeSummary['admission_total'] ?? 0) === 1000.0
        && (float)($listedFeeSummary['tuition_total'] ?? 0) === 12000.0
        && (float)($listedFeeSummary['due_now'] ?? 0) === 5000.0
        && (float)($listedFeeSummary['total_outstanding'] ?? 0) === 13000.0,
        'Admission Intake separates admission, tuition, current due, and total outstanding amounts'
    );
    $conn->query("UPDATE admission_form_vouchers SET workflow_status = 'converted' WHERE id = " . (int)$firstVoucher['id']);
    $confirmedVoucherRows = $voucherService->list(['q' => (string)$firstVoucher['voucher_no'], 'admission_stage' => 'converted'], 1, 25);
    $confirmedFeeSummary = $confirmedVoucherRows[0]['confirmed_fee_summary'] ?? [];
    provisionalAssert(
        (float)($confirmedFeeSummary['academic_total'] ?? 0) === 13000.0
        && (float)($confirmedFeeSummary['paid_total'] ?? 0) === 0.0
        && (float)($confirmedFeeSummary['outstanding_total'] ?? 0) === 13000.0,
        'Confirmed Admission Intake records keep showing billed, paid, and outstanding academic fees'
    );
    $conn->query("UPDATE admission_form_vouchers SET workflow_status = 'provisional' WHERE id = " . (int)$firstVoucher['id']);

    $admission = $conn->query("SELECT provisional_reference, seat_reserved_at, seat_reserved_until, status FROM student_admissions WHERE institution_id = {$institutionId} AND student_id = {$studentId}")->fetch_assoc() ?: [];
    $holdSeconds = strtotime((string)($admission['seat_reserved_until'] ?? '')) - strtotime((string)($admission['seat_reserved_at'] ?? ''));
    provisionalAssert(($admission['status'] ?? '') === 'pending_payment' && $holdSeconds === 48 * 3600, 'Seat is reserved for the configured 48 hours');

    $invoiceRows = $conn->query("SELECT consumer_number, due_date FROM fee_invoices WHERE institution_id = {$institutionId} AND student_id = {$studentId} ORDER BY id");
    $invoiceRefs = [];
    $firstDueDates = [];
    while ($invoiceRows && ($row = $invoiceRows->fetch_assoc())) {
        $invoiceRefs[] = (string)$row['consumer_number'];
        $firstDueDates[] = (string)$row['due_date'];
    }
    provisionalAssert(count($invoiceRefs) === 2, 'Admission fee and only the currently due tuition installment are generated');
    provisionalAssert(!array_filter($invoiceRefs, fn(string $ref): bool => !str_starts_with($ref, (string)$created['provisional_reference'] . '_')), 'Every challan reference uses the provisional reference');
    provisionalAssert(count($created['challan_tokens'] ?? []) === 2, 'Initial print bundle contains only admission fee and tuition installment #1');
    provisionalAssert(($created['email_delivery']['status'] ?? '') === 'skipped', 'Disabled provisional reservation email is reported as skipped');
    $emailedInvoiceCount = (int)($conn->query("SELECT COUNT(*) AS cnt FROM fee_invoices WHERE institution_id = {$institutionId} AND student_id = {$studentId} AND email_sent = 1")->fetch_assoc()['cnt'] ?? -1);
    provisionalAssert($emailedInvoiceCount === 0, 'Generated admission invoices are not marked emailed when delivery is skipped');
    $expectedFirstDueDate = $businessDate;
    $seatHoldDate = substr((string)($admission['seat_reserved_until'] ?? ''), 0, 10);
    provisionalAssert(count(array_filter($firstDueDates, fn(string $date): bool => $date === $expectedFirstDueDate)) === 2, 'Admission and first tuition challans preserve the selected financial due date');
    provisionalAssert($seatHoldDate !== '' && $seatHoldDate !== $expectedFirstDueDate, 'Seat-hold expiry remains separate from the selected financial due date');

    $conn->begin_transaction();
    $conn->query("UPDATE student_fee_plan_assignments SET billing_mode = 'one_time', installment_count = NULL WHERE institution_id = {$institutionId} AND student_id = {$studentId} AND fee_plan_id = {$tuitionPlanId}");
    $oneTimeInvoice = (int)($conn->query("SELECT id FROM fee_invoices WHERE institution_id = {$institutionId} AND student_id = {$studentId} AND fee_plan_id = {$tuitionPlanId} ORDER BY id LIMIT 1")->fetch_assoc()['id'] ?? 0);
    $conn->query("UPDATE fee_invoices SET fee_plan_id = NULL WHERE institution_id = {$institutionId} AND student_id = {$studentId} AND fee_plan_id = {$tuitionPlanId} AND id <> {$oneTimeInvoice}");
    $conn->query("UPDATE fee_invoices SET installment_no = NULL, installment_count = NULL, paid_amount = total_amount, status = 'paid' WHERE institution_id = {$institutionId} AND student_id = {$studentId} AND (fee_plan_id = {$admissionPlanId} OR id = {$oneTimeInvoice})");
    $oneTimeEligibility = (new AdmissionPaymentGateService($conn, $institutionId))->getEligibility($studentId);
    provisionalAssert(!empty($oneTimeEligibility['eligible']) && count($oneTimeEligibility['tuition_first_invoices'] ?? []) === 1, 'Pay-at-once tuition invoice satisfies the admission payment gate');
    $conn->rollback();

    $otherVoucherService = new AdmissionFormVoucherService($conn, $otherInstitutionId, $otherSessionId);
    $otherProvisionalService = new ProvisionalAdmissionService($conn, $otherInstitutionId, $otherSessionId);
    $otherStudentService = new StudentService($conn, $otherInstitutionId, $otherSessionId);
    provisionalAssert(($otherVoucherService->findByRef((string)$firstVoucher['voucher_no'])['status'] ?? '') === 'error', 'Cross-tenant form voucher reference is rejected');
    provisionalAssert(($otherVoucherService->markPaid((int)$firstVoucher['id'], $otherEmail)['status'] ?? '') === 'error', 'Cross-tenant form voucher ID cannot be paid');
    provisionalAssert(($otherVoucherService->correctCandidateName((int)$firstVoucher['id'], 'DEV_TEST Foreign Edit', 'marksheet', 'Cross-tenant edit attempt.', $otherEmail)['status'] ?? '') === 'error',
        'Cross-tenant form voucher name cannot be corrected');
    provisionalAssert(($otherProvisionalService->createFromPaidVoucher($payload((string)$firstVoucher['voucher_no']), $otherEmail)['status'] ?? '') === 'error', 'Cross-tenant voucher cannot create a provisional admission');
    $firstInvoiceId = (int)($conn->query("SELECT id FROM fee_invoices WHERE institution_id = {$institutionId} AND student_id = {$studentId} ORDER BY id LIMIT 1")->fetch_assoc()['id'] ?? 0);
    $crossTenantPayment = (new FeePaymentService($conn, $otherInstitutionId, $otherSessionId))->recordPayment($firstInvoiceId, 1.00, 'cash', 0, $otherEmail, ['institution_name' => $otherInstitutionName]);
    provisionalAssert(($crossTenantPayment['status'] ?? '') === 'error', 'Cross-tenant invoice ID cannot receive payment');
    provisionalAssert(($otherStudentService->confirmAdmission($studentId, 0, $otherEmail)['status'] ?? '') === 'error', 'Cross-tenant student ID cannot be confirmed');

    $detailsService = new StudentService($conn, $institutionId, $sessionId);
    $detailsUpdate = $detailsService->updateStudent([
        'student_id' => $studentId,
        'roll_no' => 'HACK-ROLL',
        'name' => 'Dev Test Candidate One',
        'father_name' => 'DEV_TEST Father',
        'phone' => '03001234567',
        'class_name' => $className,
        'section' => $section,
        'shift' => 'Morning',
        'technology_id' => $technologyId,
        'session_id' => $sessionId,
        'admission_form_no' => (string)$firstVoucher['voucher_no'],
        'enrollment_date' => date('Y-m-d'),
        'fee_plan_id' => $tuitionPlanId,
    ], [], null, false, $email, true);
    if (($detailsUpdate['status'] ?? '') !== 'success') {
        echo '[INFO] Detail update error: ' . (string)($detailsUpdate['message'] ?? 'Unknown error') . "\n";
    }
    provisionalAssert(($detailsUpdate['status'] ?? '') === 'success', 'Admissions can update provisional candidate details');
    $renamedIntakeRows = $voucherService->list(['q' => 'Dev Test Candidate One', 'admission_stage' => 'pending_payment'], 1, 25);
    provisionalAssert(count($renamedIntakeRows) === 1
        && ($renamedIntakeRows[0]['linked_student_name'] ?? '') === 'Dev Test Candidate One'
        && ($renamedIntakeRows[0]['candidate_name'] ?? '') === $verifiedCandidateName,
        'Admission Intake keeps the linked voucher discoverable after Edit Student changes the name');
    $preservedReference = (string)($conn->query("SELECT roll_no FROM students WHERE id = {$studentId} AND institution_id = {$institutionId}")->fetch_assoc()['roll_no'] ?? '');
    $assignmentCount = (int)($conn->query("SELECT COUNT(*) AS cnt FROM student_fee_plan_assignments WHERE student_id = {$studentId} AND institution_id = {$institutionId} AND status = 'active'")->fetch_assoc()['cnt'] ?? 0);
    provisionalAssert($preservedReference === (string)$created['provisional_reference'] && $assignmentCount === 2, 'Detail completion cannot replace provisional reference or fee packages');

    $currentAdmissionId = (int)($conn->query("SELECT id FROM student_admissions WHERE institution_id = {$institutionId} AND student_id = {$studentId} ORDER BY id DESC LIMIT 1")->fetch_assoc()['id'] ?? 0);
    $admissionEditPayload = [
        'student_id' => $studentId,
        'admission_id' => $currentAdmissionId,
        'roll_no' => $preservedReference,
        'name' => 'DEV TEST Admission Update Rollback',
        'class_name' => $className,
        'section' => $section,
        'shift' => 'Morning',
        'technology_id' => $technologyId,
        'session_id' => $sessionId,
        'admission_form_no' => (string)$firstVoucher['voucher_no'],
        'enrollment_date' => date('Y-m-d'),
        'admission_remarks' => 'DEV_TEST exact admission update',
    ];
    $wrongAdmission = $admissionEditPayload;
    $wrongAdmission['admission_id'] = $currentAdmissionId + 999999;
    $wrongAdmissionResult = $detailsService->updateStudent($wrongAdmission, [], null, false, $email, true, false);
    provisionalAssert(($wrongAdmissionResult['status'] ?? '') === 'error', 'Edit Student rejects a non-current admission ID');

    $admissionUpdateFailureTrigger = 'trg_dev_adm_' . strtolower($suffix);
    $conn->query("DROP TRIGGER IF EXISTS `{$admissionUpdateFailureTrigger}`");
    $conn->query("CREATE TRIGGER `{$admissionUpdateFailureTrigger}` BEFORE UPDATE ON student_admissions FOR EACH ROW BEGIN IF OLD.id = {$currentAdmissionId} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DEV_TEST forced admission update failure'; END IF; END");
    $failedAdmissionUpdate = $detailsService->updateStudent($admissionEditPayload, [], null, false, $email, true, false);
    $conn->query("DROP TRIGGER IF EXISTS `{$admissionUpdateFailureTrigger}`");
    $admissionUpdateFailureTrigger = '';
    $nameAfterFailedAdmissionUpdate = (string)($conn->query("SELECT name FROM students WHERE id = {$studentId} AND institution_id = {$institutionId}")->fetch_assoc()['name'] ?? '');
    provisionalAssert(($failedAdmissionUpdate['status'] ?? '') === 'error' && $nameAfterFailedAdmissionUpdate === 'Dev Test Candidate One', 'Admission update failure rolls back the student update atomically');

    $duplicate = $provisionalService->createFromPaidVoucher($payload((string)$firstVoucher['voucher_no']), $email);
    provisionalAssert(($duplicate['status'] ?? '') === 'error', 'The same paid form voucher cannot be converted twice');

    $secondVoucher = $makeVoucher("DEV_TEST Candidate Two {$suffix}");
    provisionalAssert(($secondVoucher['status'] ?? '') === 'success', 'Created a second form voucher for the last-seat test');
    $voucherService->markPaid((int)$secondVoucher['id'], $email);
    $secondAttempt = $provisionalService->createFromPaidVoucher($payload((string)$secondVoucher['voucher_no']), $email);
    if (($secondAttempt['status'] ?? '') !== 'error') {
        echo '[INFO] Last-seat response: ' . json_encode($secondAttempt) . "\n";
    }
    provisionalAssert(($secondAttempt['status'] ?? '') === 'error' && str_contains(strtolower((string)($secondAttempt['message'] ?? '')), 'capacity'), 'Second candidate cannot take the already reserved final seat');

    $secondWorkflow = (string)($conn->query("SELECT workflow_status FROM admission_form_vouchers WHERE id = " . (int)$secondVoucher['id'])->fetch_assoc()['workflow_status'] ?? '');
    provisionalAssert($secondWorkflow === 'form_paid', 'Failed last-seat attempt leaves the second paid voucher reusable for waitlist or alternate placement');
    $waitlisted = $provisionalService->joinWaitlist((string)$secondVoucher['voucher_no'], $email);
    provisionalAssert(($waitlisted['status'] ?? '') === 'success', 'Paid candidate can join the waitlist when capacity is full');
    $waitlistRow = $conn->query("SELECT workflow_status, waitlisted_at, student_id FROM admission_form_vouchers WHERE id = " . (int)$secondVoucher['id'])->fetch_assoc() ?: [];
    provisionalAssert(($waitlistRow['workflow_status'] ?? '') === 'waitlisted' && !empty($waitlistRow['waitlisted_at']) && empty($waitlistRow['student_id']), 'Waitlist stores deterministic queue time without reserving a student seat');
    $waitlistListing = $voucherService->list(['session_id' => $sessionId, 'technology_id' => $technologyId]);
    $listedWaitlist = array_values(array_filter($waitlistListing, static fn(array $row): bool => (int)$row['id'] === (int)$secondVoucher['id']));
    provisionalAssert((int)($listedWaitlist[0]['waitlist_position'] ?? 0) === 1, 'Voucher list exposes deterministic waitlist position');

    $conn->query("UPDATE technologies SET seat_capacity = 2 WHERE id = {$technologyId}");
    $skipVoucher = $makeVoucher("DEV_TEST Queue Skip Candidate {$suffix}");
    $voucherService->markPaid((int)$skipVoucher['id'], $email);
    $skipAttempt = $provisionalService->createFromPaidVoucher($payload((string)$skipVoucher['voucher_no']), $email);
    provisionalAssert(($skipAttempt['status'] ?? '') === 'error' && str_contains(strtolower((string)($skipAttempt['message'] ?? '')), 'waitlisted candidate'), 'A newer paid form cannot skip the first waitlisted candidate');
    $promoted = $provisionalService->createFromPaidVoucher($payload((string)$secondVoucher['voucher_no']), $email);
    $promotedStudentId = (int)($promoted['student_id'] ?? 0);
    if ($promotedStudentId > 0) {
        $studentIds[] = $promotedStudentId;
        $conn->query("UPDATE student_admissions SET seat_reserved_until = DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 HOUR) WHERE institution_id = {$institutionId} AND student_id = {$promotedStudentId}");
    }
    provisionalAssert(($promoted['status'] ?? '') === 'success', 'First waitlisted candidate can accept the released seat');
    $promotedExpiry = $provisionalService->expireStaleReservations($email);
    provisionalAssert(in_array($promotedStudentId, $promotedExpiry['expired_student_ids'] ?? [], true), 'Unpaid promoted candidate can expire and release the seat normally');

    $conn->query("
        UPDATE fee_invoices fi
        JOIN fee_plans fp ON fp.id = fi.fee_plan_id AND fp.institution_id = fi.institution_id
        SET fi.status = 'paid', fi.paid_amount = fi.total_amount
        WHERE fi.institution_id = {$institutionId}
          AND fi.student_id = {$studentId}
          AND (fp.plan_type = 'admission' OR (fp.plan_type = 'tuition' AND fi.installment_no = 1))
    ");
    $profile = $conn->prepare("
        UPDATE students SET
            student_image = 'DEV_TEST_provisional_photo.jpg',
            father_cnic = '42101-1234567-1', gender = 'Male', dob = '2008-01-02',
            cnic = '42101-7654321-2', parent_phone = '03007654321',
            place_of_birth = 'Karachi', address = 'DEV_TEST Address',
            permanent_address = 'DEV_TEST Permanent Address', nationality = 'Pakistani',
            previous_academic_record_status = 'complete', ssc_exam_passed = 'Matric',
            ssc_board = 'DEV_TEST Board', ssc_roll_no = 'DEV123',
            ssc_passing_year = '2025', ssc_marks_obtained = '800', ssc_total_marks = '1100',
            ssc_grade = '72.73', ssc_letter_grade = 'B',
            docs_marks_sheet = 1, docs_photographs = 1, docs_cnic_bform = 1
        WHERE id = ? AND institution_id = ?
    ");
    $profile->bind_param('ii', $studentId, $institutionId);
    $profile->execute();
    $profile->close();

    $paymentGate = new AdmissionPaymentGateService($conn, $institutionId);
    $reconciled = $paymentGate->reconcile($studentId, 0, $email);
    provisionalAssert(($reconciled['status'] ?? '') === 'advanced', 'Both required payments move the provisional student to details/confirmation stage');
    $paidRoll = (string)($conn->query("SELECT roll_no FROM students WHERE institution_id = {$institutionId} AND id = {$studentId}")->fetch_assoc()['roll_no'] ?? '');
    provisionalAssert($paidRoll !== '' && !str_starts_with($paidRoll, 'PA-'), 'Payment confirmation assigns the official roll before admission details are completed');
    $provisionalReferenceSql = $conn->real_escape_string((string)$created['provisional_reference']);
    $conn->query("UPDATE students SET roll_no = '{$provisionalReferenceSql}', old_roll_no = '' WHERE institution_id = {$institutionId} AND id = {$studentId}");
    $conn->query("UPDATE student_admissions SET roll_number = '{$provisionalReferenceSql}' WHERE institution_id = {$institutionId} AND student_id = {$studentId} AND status = 'pending_confirmation'");
    $conn->query("DELETE FROM student_admission_roll_history WHERE institution_id = {$institutionId} AND student_id = {$studentId}");
    $legacyRepair = $paymentGate->reconcile($studentId, 0, $email);
    $paidRoll = (string)($conn->query("SELECT roll_no FROM students WHERE institution_id = {$institutionId} AND id = {$studentId}")->fetch_assoc()['roll_no'] ?? '');
    provisionalAssert(($legacyRepair['status'] ?? '') === 'roll_repaired' && !str_starts_with($paidRoll, 'PA-'), 'Already-paid details-missing records receive an official roll on reconciliation');
    $paidFilters = ['q' => (string)$firstVoucher['voucher_no'], 'admission_stage' => 'pending_confirmation'];
    $paidVoucherRows = $voucherService->list($paidFilters, 1, 25);
    $paidVoucher = $paidVoucherRows[0] ?? [];
    provisionalAssert($voucherService->count($paidFilters) === 1, 'Admission Intake stage filter finds the required-fees-paid record');
    $paidSummary = $voucherService->getStageSummary(['q' => (string)$firstVoucher['voucher_no']]);
    provisionalAssert(
        ($paidSummary['total'] ?? 0) === 1 && ($paidSummary['pending_confirmation'] ?? 0) === 1,
        'Admission Intake stage summary moves the paid admission to ready-to-confirm'
    );
    provisionalAssert(
        !empty($paidVoucher['provisional_payment_complete'])
        && !empty($paidVoucher['provisional_admission_paid'])
        && !empty($paidVoucher['provisional_tuition_first_paid'])
        && ($paidVoucher['linked_student_status'] ?? '') === 'pending_confirmation',
        'Admission Intake exposes required-fee completion without implying that every tuition installment is paid'
    );

    $studentService = new StudentService($conn, $institutionId, $sessionId);

    $originalStudentEmail = (string)($conn->query("SELECT email FROM students WHERE institution_id = {$institutionId} AND id = {$studentId}")->fetch_assoc()['email'] ?? '');
    $duplicatePortalEmail = (string)$roleUsers[3][1];
    $duplicateEmailStmt = $conn->prepare("UPDATE students SET email = ? WHERE institution_id = ? AND id = ?");
    $duplicateEmailStmt->bind_param('sii', $duplicatePortalEmail, $institutionId, $studentId);
    $duplicateEmailStmt->execute();
    $duplicateEmailStmt->close();

    $duplicateEmailAvailability = $studentService->checkPortalEmailAvailability($duplicatePortalEmail, $studentId);
    provisionalAssert(
        empty($duplicateEmailAvailability['available'])
        && str_contains(strtolower((string)($duplicateEmailAvailability['message'] ?? '')), 'another portal account'),
        'Admission detail email check detects an existing portal account'
    );

    $duplicateEmailConfirmation = $studentService->confirmAdmission($studentId, 0, $email);
    provisionalAssert(
        ($duplicateEmailConfirmation['status'] ?? '') === 'error'
        && str_contains(strtolower((string)($duplicateEmailConfirmation['message'] ?? '')), 'already used by another portal account')
        && str_contains(strtolower((string)($duplicateEmailConfirmation['message'] ?? '')), 'different email'),
        'Duplicate portal email returns actionable confirmation guidance'
    );
    $unchangedAfterEmailConflict = $conn->query("SELECT roll_no, username, status FROM students WHERE institution_id = {$institutionId} AND id = {$studentId}")->fetch_assoc() ?: [];
    provisionalAssert(
        ($unchangedAfterEmailConflict['status'] ?? '') === 'pending_confirmation'
        && (string)($unchangedAfterEmailConflict['roll_no'] ?? '') === $paidRoll
        && empty($unchangedAfterEmailConflict['username']),
        'Duplicate portal email rolls back confirmation without partial student changes'
    );

    $restoreEmailStmt = $conn->prepare("UPDATE students SET email = ? WHERE institution_id = ? AND id = ?");
    $restoreEmailStmt->bind_param('sii', $originalStudentEmail, $institutionId, $studentId);
    $restoreEmailStmt->execute();
    $restoreEmailStmt->close();

    $availableEmailCheck = $studentService->checkPortalEmailAvailability($originalStudentEmail, $studentId);
    provisionalAssert(!empty($availableEmailCheck['available']), 'Admission detail email check accepts a unique student email');

    $confirmed = $studentService->confirmAdmission($studentId, 0, $email);
    if (($confirmed['status'] ?? '') !== 'success') {
        echo '[INFO] Confirmation error: ' . (string)($confirmed['message'] ?? 'Unknown error') . "\n";
    }
    provisionalAssert(($confirmed['status'] ?? '') === 'success', 'Complete paid provisional admission can be confirmed');
    provisionalAssert(($confirmed['email_delivery']['status'] ?? '') === 'skipped', 'Disabled final admission email is reported as skipped');
    provisionalAssert(str_contains((string)($confirmed['email_delivery']['message'] ?? ''), 'SMTP disabled'), 'Final confirmation applied the disabled secure-mail policy');
    provisionalAssert(!array_key_exists('initial_password', $confirmed), 'Final admission response does not expose a plaintext password');
    $escapedUsername = $conn->real_escape_string((string)($confirmed['username'] ?? ''));
    $setupTokenCount = (int)($conn->query("SELECT COUNT(*) AS cnt FROM staff_password_tokens t JOIN users u ON u.id = t.user_id AND u.institution_id = t.institution_id WHERE t.institution_id = {$institutionId} AND u.username = '{$escapedUsername}' AND t.used_at IS NULL")->fetch_assoc()['cnt'] ?? 0);
    provisionalAssert($setupTokenCount === 0, 'Disabled final-confirmation delivery does not create a setup token');

    $finalStudent = $conn->query("SELECT roll_no, username, status FROM students WHERE institution_id = {$institutionId} AND id = {$studentId}")->fetch_assoc() ?: [];
    provisionalAssert(($finalStudent['status'] ?? '') === 'active' && (string)($finalStudent['roll_no'] ?? '') === $paidRoll, 'Final confirmation preserves the official roll assigned after payment');
    provisionalAssert(!empty($finalStudent['username']), 'Final confirmation creates the student portal username');
    $userCount = (int)($conn->query("SELECT COUNT(*) AS cnt FROM users WHERE institution_id = {$institutionId} AND username = '" . $conn->real_escape_string((string)($finalStudent['username'] ?? '')) . "'")->fetch_assoc()['cnt'] ?? 0);
    provisionalAssert($userCount === 1, 'Exactly one student login exists after confirmation');
    $finalWorkflow = (string)($conn->query("SELECT workflow_status FROM admission_form_vouchers WHERE id = " . (int)$firstVoucher['id'])->fetch_assoc()['workflow_status'] ?? '');
    provisionalAssert($finalWorkflow === 'converted', 'Final confirmation marks the paid form voucher converted');
    $rollHistoryCount = (int)($conn->query("SELECT COUNT(*) AS cnt FROM student_admission_roll_history WHERE institution_id = {$institutionId} AND student_id = {$studentId}")->fetch_assoc()['cnt'] ?? 0);
    provisionalAssert($rollHistoryCount === 1, 'Official roll assignment is recorded once in roll history');

    $operatorSessionName = "DEV_TEST_Operator_Session_{$suffix}";
    $operatorSessionStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
    $operatorSessionStmt->bind_param('iss', $institutionId, $operatorSessionName, $operatorSessionName);
    $operatorSessionStmt->execute();
    $operatorSessionId = (int)$conn->insert_id;
    $operatorSessionStmt->close();

    $discountPolicyStmt = $conn->prepare("INSERT INTO fee_concession_policies (institution_id, fee_plan_id, name, discount_type, discount_value, reason, is_active) VALUES (?, ?, 'DEV_TEST Pay-at-once 10%', 'percent', 10.00, 'DEV_TEST immutable contract policy', 1)");
    $discountPolicyStmt->bind_param('ii', $institutionId, $tuitionPlanId);
    $discountPolicyStmt->execute();
    $discountPolicyId = (int)$conn->insert_id;
    $discountPolicyStmt->close();
    $discountSnapshot = json_encode(['id' => $discountPolicyId, 'name' => 'DEV_TEST Pay-at-once 10%', 'discount_type' => 'percent', 'discount_value' => 10.0]);
    $bindPolicyStmt = $conn->prepare('UPDATE student_fee_plan_assignments SET discount_policy_id = ?, discount_policy_snapshot = ? WHERE institution_id = ? AND student_id = ? AND fee_plan_id = ?');
    $bindPolicyStmt->bind_param('isiii', $discountPolicyId, $discountSnapshot, $institutionId, $studentId, $tuitionPlanId);
    $bindPolicyStmt->execute();
    $bindPolicyStmt->close();
    $conn->query("UPDATE fee_concession_policies SET is_active = 0 WHERE id = {$discountPolicyId} AND institution_id = {$institutionId}");
    $existingAssignments = (new StudentFeePlanService($conn, $institutionId, $sessionId))->getStudentAssignments($studentId, $sessionId);
    $crossSessionEdit = (new StudentFeePlanService($conn, $institutionId, $operatorSessionId))->updateStudentAssignments(
        $studentId,
        $existingAssignments,
        $email,
        $sessionId,
        false,
        $currentAdmissionId
    );
    provisionalAssert(
        ($crossSessionEdit['status'] ?? '') === 'success',
        'Fee-contract update uses the selected student admission session instead of the operator active session'
    );
    $studentServiceSource = file_get_contents(__DIR__ . '/../includes/StudentService.php');
    provisionalAssert(
        str_contains($studentServiceSource, '$studentSessionId,')
        && str_contains($studentServiceSource, '$targetAdmissionId'),
        'Edit Student passes the selected session and exact admission identity to fee-contract mutation'
    );
    $wrongSessionAssignments = (int)($conn->query("SELECT COUNT(*) AS cnt FROM student_fee_plan_assignments WHERE institution_id = {$institutionId} AND student_id = {$studentId} AND session_id = {$operatorSessionId}")->fetch_assoc()['cnt'] ?? -1);
    provisionalAssert($wrongSessionAssignments === 0, 'Cross-session edit creates no fee assignment in the operator session');
    $preservedPolicyId = (int)($conn->query("SELECT discount_policy_id FROM student_fee_plan_assignments WHERE institution_id = {$institutionId} AND student_id = {$studentId} AND fee_plan_id = {$tuitionPlanId}")->fetch_assoc()['discount_policy_id'] ?? 0);
    provisionalAssert($preservedPolicyId === $discountPolicyId, 'Profile-side contract save preserves its immutable discount policy even after catalogue archival');

    $tuitionAssignmentIndex = null;
    foreach ($existingAssignments as $index => $assignment) {
        if ((int)($assignment['fee_plan_id'] ?? 0) === $tuitionPlanId) {
            $tuitionAssignmentIndex = $index;
            break;
        }
    }
    $tuitionAssignmentId = $tuitionAssignmentIndex !== null ? (int)$existingAssignments[$tuitionAssignmentIndex]['id'] : 0;
    $originalFirstDue = $tuitionAssignmentIndex !== null ? (string)$existingAssignments[$tuitionAssignmentIndex]['first_due_date'] : '';
    $lastIssuedDue = (string)($conn->query("SELECT MAX(due_date) AS due_date FROM fee_invoices WHERE institution_id = {$institutionId} AND fee_assignment_id = {$tuitionAssignmentId} AND status NOT IN ('cancelled','exempted')")->fetch_assoc()['due_date'] ?? '');
    $futureNextDue = date('Y-m-d', strtotime($lastIssuedDue . ' +2 months'));
    $rescheduledAssignments = $existingAssignments;
    if ($tuitionAssignmentIndex !== null) {
        $rescheduledAssignments[$tuitionAssignmentIndex]['next_due_date'] = $futureNextDue;
        $rescheduledAssignments[$tuitionAssignmentIndex]['recurring_amount'] = 4000.00;
        $rescheduledAssignments[$tuitionAssignmentIndex]['arrangement_notes'] = 'DEV_TEST approved future schedule change';
    }
    $conn->begin_transaction();
    $rescheduleResult = (new StudentFeePlanService($conn, $institutionId, $operatorSessionId))->updateStudentAssignments(
        $studentId,
        $rescheduledAssignments,
        $email,
        $sessionId,
        true,
        $currentAdmissionId
    );
    $rescheduledRow = $conn->query("SELECT first_due_date, next_due_date FROM student_fee_plan_assignments WHERE id = {$tuitionAssignmentId} AND institution_id = {$institutionId}")->fetch_assoc() ?: [];
    provisionalAssert(($rescheduleResult['status'] ?? '') === 'success', 'Authorized future schedule edit accepts a distinct next due date');
    provisionalAssert((string)($rescheduledRow['first_due_date'] ?? '') === $originalFirstDue, 'Future schedule edit preserves the immutable first due date');
    provisionalAssert((string)($rescheduledRow['next_due_date'] ?? '') === $futureNextDue, 'Future schedule edit changes only the next billable due date');
    $conn->rollback();

    $invalidScheduleAssignments = $existingAssignments;
    if ($tuitionAssignmentIndex !== null) {
        $invalidScheduleAssignments[$tuitionAssignmentIndex]['next_due_date'] = $lastIssuedDue;
        $invalidScheduleAssignments[$tuitionAssignmentIndex]['recurring_amount'] = 4000.00;
        $invalidScheduleAssignments[$tuitionAssignmentIndex]['arrangement_notes'] = 'DEV_TEST invalid past schedule';
    }
    $invalidScheduleResult = (new StudentFeePlanService($conn, $institutionId, $operatorSessionId))->updateStudentAssignments(
        $studentId,
        $invalidScheduleAssignments,
        $email,
        $sessionId,
        false,
        $currentAdmissionId
    );
    provisionalAssert(
        ($invalidScheduleResult['status'] ?? '') === 'error'
        && str_contains((string)($invalidScheduleResult['message'] ?? ''), 'after the last issued due date'),
        'Future schedule edit rejects a next due date that overlaps an issued billing period'
    );

    $conn->query("UPDATE technologies SET seat_capacity = 2 WHERE id = {$technologyId}");
    $expiryVoucher = $makeVoucher("DEV_TEST Expiry Candidate {$suffix}");
    $voucherService->markPaid((int)$expiryVoucher['id'], $email);
    $expiryCreated = $provisionalService->createFromPaidVoucher($payload((string)$expiryVoucher['voucher_no']), $email);
    $expiryStudentId = (int)($expiryCreated['student_id'] ?? 0);
    if ($expiryStudentId > 0) {
        $studentIds[] = $expiryStudentId;
        $conn->query("UPDATE student_admissions SET seat_reserved_until = DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 HOUR) WHERE institution_id = {$institutionId} AND student_id = {$expiryStudentId}");
    }
    $conn->query("UPDATE technologies SET seat_capacity = 1 WHERE id = {$technologyId}");
    $expiredInvoice = $conn->query("SELECT id, total_amount FROM fee_invoices WHERE institution_id = {$institutionId} AND student_id = {$expiryStudentId} ORDER BY id LIMIT 1")->fetch_assoc() ?: [];
    $latePayment = (new FeePaymentService($conn, $institutionId, $sessionId))->recordPayment(
        (int)($expiredInvoice['id'] ?? 0),
        (float)($expiredInvoice['total_amount'] ?? 0),
        'cash',
        0,
        $email,
        ['institution_name' => $institutionName]
    );
    provisionalAssert(($latePayment['status'] ?? '') === 'error' && str_contains(strtolower((string)($latePayment['message'] ?? '')), 'capacity'), 'Late payment is blocked when an expired seat has been taken');

    $conn->query("UPDATE technologies SET seat_capacity = 2 WHERE id = {$technologyId}");
    $renewedPayment = (new FeePaymentService($conn, $institutionId, $sessionId))->recordPayment(
        (int)($expiredInvoice['id'] ?? 0),
        (float)($expiredInvoice['total_amount'] ?? 0),
        'cash',
        0,
        $email,
        ['institution_name' => $institutionName]
    );
    provisionalAssert(($renewedPayment['status'] ?? '') === 'success', 'Late payment renews an expired hold when capacity remains available');
    provisionalAssert(($renewedPayment['email_delivery']['status'] ?? '') === 'skipped', 'Disabled admission payment receipt is reported as skipped');
    $renewedHold = $conn->query("SELECT CASE WHEN seat_reserved_until > CURRENT_TIMESTAMP THEN 1 ELSE 0 END AS is_active FROM student_admissions WHERE institution_id = {$institutionId} AND student_id = {$expiryStudentId} ORDER BY id DESC LIMIT 1")->fetch_assoc() ?: [];
    provisionalAssert((int)($renewedHold['is_active'] ?? 0) === 1, 'Late payment renewal uses the configured seat-hold period');

    $conn->query("UPDATE student_admissions SET seat_reserved_until = DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 HOUR) WHERE institution_id = {$institutionId} AND student_id = {$expiryStudentId}");
    $manualReviewResult = $provisionalService->expireStaleReservations($email);
    provisionalAssert(in_array($expiryStudentId, $manualReviewResult['manual_review_student_ids'] ?? [], true), 'Expired reservation with a required payment is retained for manual review');
    $manualReviewStatus = (string)($conn->query("SELECT status FROM student_admissions WHERE institution_id = {$institutionId} AND student_id = {$expiryStudentId} ORDER BY id DESC LIMIT 1")->fetch_assoc()['status'] ?? '');
    provisionalAssert($manualReviewStatus === 'pending_payment', 'Manual-review candidate is not silently expired after receiving money');


    $unpaidExpiryVoucher = $makeVoucher("DEV_TEST Unpaid Expiry Candidate {$suffix}");
    $voucherService->markPaid((int)$unpaidExpiryVoucher['id'], $email);
    $unpaidExpiryCreated = $provisionalService->createFromPaidVoucher($payload((string)$unpaidExpiryVoucher['voucher_no']), $email);
    $unpaidExpiryStudentId = (int)($unpaidExpiryCreated['student_id'] ?? 0);
    if ($unpaidExpiryStudentId > 0) {
        $studentIds[] = $unpaidExpiryStudentId;
        $conn->query("UPDATE student_admissions SET seat_reserved_until = DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 HOUR) WHERE institution_id = {$institutionId} AND student_id = {$unpaidExpiryStudentId}");
    }
    $expiryResult = $provisionalService->expireStaleReservations($email);
    provisionalAssert(in_array($unpaidExpiryStudentId, $expiryResult['expired_student_ids'] ?? [], true), 'Expired unpaid provisional reservation is released lazily');
    $expiredRow = $conn->query("SELECT s.status AS student_status, sa.status AS admission_status, v.workflow_status FROM students s JOIN student_admissions sa ON sa.student_id = s.id AND sa.institution_id = s.institution_id JOIN admission_form_vouchers v ON v.student_id = s.id AND v.institution_id = s.institution_id WHERE s.id = {$unpaidExpiryStudentId} AND s.institution_id = {$institutionId}")->fetch_assoc() ?: [];
    provisionalAssert(($expiredRow['student_status'] ?? '') === 'inactive' && ($expiredRow['admission_status'] ?? '') === 'expired' && ($expiredRow['workflow_status'] ?? '') === 'expired', 'Expiry synchronizes student, admission, and voucher workflow states');
    $activeExpiredInvoices = (int)($conn->query("SELECT COUNT(*) AS cnt FROM fee_invoices WHERE institution_id = {$institutionId} AND student_id = {$unpaidExpiryStudentId} AND status IN ('unpaid', 'overdue')")->fetch_assoc()['cnt'] ?? -1);
    provisionalAssert($activeExpiredInvoices === 0, 'Expiry cancels zero-paid provisional receivables');
    $cancelledExpiredInvoices = (int)($conn->query("SELECT COUNT(*) AS cnt FROM fee_invoices WHERE institution_id = {$institutionId} AND student_id = {$unpaidExpiryStudentId} AND status = 'cancelled'")->fetch_assoc()['cnt'] ?? 0);
    provisionalAssert($cancelledExpiredInvoices > 0, 'Expired provisional challans retain cancelled audit records');
    $activeExpiredAssignments = (int)($conn->query("SELECT COUNT(*) AS cnt FROM student_fee_plan_assignments WHERE institution_id = {$institutionId} AND student_id = {$unpaidExpiryStudentId} AND status = 'active'")->fetch_assoc()['cnt'] ?? -1);
    provisionalAssert($activeExpiredAssignments === 0, 'Expiry deactivates provisional fee-plan assignments');
    $capacityAfterExpiry = (new ProgramCapacityService($conn, $institutionId, $sessionId))->getProgramCapacity($technologyId, $sessionId);
    provisionalAssert((int)($capacityAfterExpiry['occupancy'] ?? -1) === 1, 'Expired reservation no longer consumes program capacity');

    $reservationReport = (new AdmissionReportsService($conn, $institutionId, $sessionId))->build([
        'session_id' => $sessionId,
        'technology_id' => $technologyId,
    ]);
    $manualReviewIds = array_map('intval', array_column(array_filter(
        $reservationReport['reservationAlerts'] ?? [],
        static fn(array $row): bool => ($row['reservation_state'] ?? '') === 'manual_review'
    ), 'student_id'));
    $expiredAlertIds = array_map('intval', array_column(array_filter(
        $reservationReport['reservationAlerts'] ?? [],
        static fn(array $row): bool => in_array(($row['reservation_state'] ?? ''), ['expired', 'expired_unprocessed'], true)
    ), 'student_id'));
    provisionalAssert(in_array($expiryStudentId, $manualReviewIds, true), 'Admission report flags expired paid reservation for manual review');
    provisionalAssert(in_array($unpaidExpiryStudentId, $expiredAlertIds, true), 'Admission report lists expired unpaid reservation');

    $restoreActorId = (int)($conn->query("SELECT id FROM users WHERE institution_id = {$institutionId} AND email = '{$email}' LIMIT 1")->fetch_assoc()['id'] ?? 0);
    $restorationReason = 'DEV_TEST institute closure delayed collection';
    $foreignRestore = (new ProvisionalAdmissionService($conn, $otherInstitutionId, $otherSessionId))
        ->restoreExpiredReservation((int)$unpaidExpiryVoucher['id'], $restorationReason, $email, $restoreActorId);
    provisionalAssert(($foreignRestore['status'] ?? '') === 'error', 'Expired admission restoration rejects another institution');
    $conn->query("UPDATE technologies SET seat_capacity = 1 WHERE id = {$technologyId}");
    $fullRestore = $provisionalService->restoreExpiredReservation((int)$unpaidExpiryVoucher['id'], $restorationReason, $email, $restoreActorId);
    provisionalAssert(($fullRestore['status'] ?? '') === 'error' && str_contains(strtolower((string)($fullRestore['message'] ?? '')), 'capacity'), 'Restoration cannot claim a full program seat');
    $conn->query("UPDATE technologies SET seat_capacity = 2 WHERE id = {$technologyId}");
    $restored = $provisionalService->restoreExpiredReservation((int)$unpaidExpiryVoucher['id'], $restorationReason, $email, $restoreActorId);
    provisionalAssert(($restored['status'] ?? '') === 'success', 'Expired paid-form admission can be restored with a reason');
    $restoredRow = $conn->query("SELECT s.status AS student_status, sa.status AS admission_status, v.workflow_status
        FROM students s JOIN student_admissions sa ON sa.student_id = s.id AND sa.institution_id = s.institution_id
        JOIN admission_form_vouchers v ON v.student_id = s.id AND v.institution_id = s.institution_id
        WHERE s.id = {$unpaidExpiryStudentId} AND s.institution_id = {$institutionId}")->fetch_assoc() ?: [];
    provisionalAssert(($restoredRow['student_status'] ?? '') === 'pending_payment'
        && ($restoredRow['admission_status'] ?? '') === 'pending_payment'
        && ($restoredRow['workflow_status'] ?? '') === 'provisional', 'Restoration synchronizes student, admission, and voucher states');
    $restoredInvoices = (int)($conn->query("SELECT COUNT(*) AS cnt FROM fee_invoices WHERE institution_id = {$institutionId} AND student_id = {$unpaidExpiryStudentId} AND status = 'unpaid'")->fetch_assoc()['cnt'] ?? 0);
    provisionalAssert($restoredInvoices >= $cancelledExpiredInvoices, 'Restoration reopens cancelled provisional invoices without new charges');
    provisionalAssert(($provisionalService->restoreExpiredReservation((int)$unpaidExpiryVoucher['id'], $restorationReason, $email, $restoreActorId)['status'] ?? '') === 'error', 'Restoration cannot be repeated');

    // An agreed Rs. 20,000 admission package may start with Rs. 5,000 while tuition remains payable later.
    $conn->query("UPDATE technologies SET seat_capacity = 3 WHERE id = {$technologyId}");
    $depositPlanName = "DEV_TEST_Admission_Deposit_{$suffix}";
    $depositPlanAmount = 20000.00;
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES (?, ?, 'admission', ?, 1)");
    $stmt->bind_param('isd', $institutionId, $depositPlanName, $depositPlanAmount);
    $stmt->execute();
    $depositPlanId = (int)$stmt->insert_id;
    $planIds[] = $depositPlanId;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES (?, 'Admission Fee', ?, 1)");
    $stmt->bind_param('id', $depositPlanId, $depositPlanAmount);
    $stmt->execute();
    $stmt->close();
    $depositVoucher = $makeVoucher("DEV_TEST Deposit Candidate {$suffix}");
    $voucherService->markPaid((int)$depositVoucher['id'], $email);
    $depositPayload = $payload((string)$depositVoucher['voucher_no']);
    $depositPayload['fee_plan_assignments'][0] = [
        'fee_plan_id' => $depositPlanId, 'billing_mode' => 'installments', 'installment_count' => 4,
        'first_installment_amount' => 5000, 'interval_months' => 1, 'first_due_date' => $businessDate,
        'arrangement_notes' => '',
    ];
    $invalidDepositPayload = $depositPayload;
    $invalidDepositPayload['fee_plan_assignments'][0]['first_installment_amount'] = 20000;
    provisionalAssert(($provisionalService->createFromPaidVoucher($invalidDepositPayload, $email, $restoreActorId, true)['status'] ?? '') === 'error',
        'Admission deposit cannot equal the full package under installment billing');
    $invalidDepositPayload = $depositPayload;
    $invalidDepositPayload['fee_plan_assignments'][0]['initial_installment_count'] = 4;
    provisionalAssert(($provisionalService->createFromPaidVoucher($invalidDepositPayload, $email, $restoreActorId, true)['status'] ?? '') === 'error',
        'Admission first billing count must leave at least one future installment');
    $invalidDepositPayload = $depositPayload;
    $invalidDepositPayload['fee_plan_assignments'][1]['billing_mode'] = 'one_time';
    provisionalAssert(($provisionalService->createFromPaidVoucher($invalidDepositPayload, $email, $restoreActorId, true)['status'] ?? '') === 'error',
        'Tuition cannot use one-time billing while admission installments hold its first challan');
    provisionalAssert(($provisionalService->createFromPaidVoucher($depositPayload, $email)['status'] ?? '') === 'error',
        'Admission installments require an explicitly authorized finance approver');
    $depositCreated = $provisionalService->createFromPaidVoucher($depositPayload, $email, $restoreActorId, true);
    provisionalAssert(($depositCreated['status'] ?? '') === 'success', 'Admission installments accept an empty optional terms note');
    $depositStudentId = (int)($depositCreated['student_id'] ?? 0);
    if ($depositStudentId > 0) $studentIds[] = $depositStudentId;
    $depositAssignment = $conn->query("SELECT id, contract_net_amount, first_installment_amount, recurring_amount, next_installment_no
        FROM student_fee_plan_assignments WHERE institution_id = {$institutionId} AND student_id = {$depositStudentId} AND financial_purpose = 'admission'")->fetch_assoc() ?: [];
    $depositInvoice = $conn->query("SELECT id, total_amount, paid_amount, installment_no FROM fee_invoices
        WHERE institution_id = {$institutionId} AND student_id = {$depositStudentId} AND fee_assignment_id = " . (int)($depositAssignment['id'] ?? 0) . " ORDER BY id LIMIT 1")->fetch_assoc() ?: [];
    $heldTuition = $conn->query("SELECT id, next_installment_no, next_due_date FROM student_fee_plan_assignments
        WHERE institution_id = {$institutionId} AND student_id = {$depositStudentId} AND financial_purpose = 'tuition'")->fetch_assoc() ?: [];
    $initialTuitionInvoices = (int)($conn->query("SELECT COUNT(*) AS n FROM fee_invoices WHERE institution_id = {$institutionId}
        AND student_id = {$depositStudentId} AND fee_assignment_id = " . (int)($heldTuition['id'] ?? 0))->fetch_assoc()['n'] ?? -1);
    provisionalAssert((float)($depositAssignment['contract_net_amount'] ?? 0) === 20000.0
        && (float)($depositAssignment['first_installment_amount'] ?? 0) === 5000.0
        && (float)($depositAssignment['recurring_amount'] ?? 0) === 5000.0
        && (int)($depositAssignment['next_installment_no'] ?? 0) === 2
        && (float)($depositInvoice['total_amount'] ?? 0) === 5000.0,
        'First challan is Rs. 5,000 while the Rs. 15,000 admission balance remains scheduled');
    provisionalAssert((int)($heldTuition['next_installment_no'] ?? 0) === 1
        && array_key_exists('next_due_date', $heldTuition) && $heldTuition['next_due_date'] === null && $initialTuitionInvoices === 0,
        'Tuition contract remains held with no initial challan');
    $lifecycle = (new StudentPaymentLifecycleService($conn, $institutionId))->get($depositStudentId);
    provisionalAssert((new StudentPaymentLifecycleService($conn, $otherInstitutionId))->get($depositStudentId)['status'] === 'error',
        'Payment lifecycle rejects a student from another institution');
    $lifecycleRows = $lifecycle['rows'] ?? [];
    provisionalAssert(($lifecycle['status'] ?? '') === 'success'
        && count(array_filter($lifecycleRows, static fn(array $row): bool => $row['kind'] === 'form')) === 1
        && count(array_filter($lifecycleRows, static fn(array $row): bool => $row['kind'] === 'invoice' && $row['purpose'] === 'admission')) === 1
        && count(array_filter($lifecycleRows, static fn(array $row): bool => $row['kind'] === 'planned' && $row['purpose'] === 'admission')) === 3
        && count(array_filter($lifecycleRows, static fn(array $row): bool => $row['kind'] === 'planned' && $row['purpose'] === 'tuition')) === 3,
        'Payment lifecycle combines form payment, issued admission charge, future admission installments, and held tuition');
    provisionalAssert(StudentPaymentLifecycleService::invoiceState('paid', '2026-01-05', 5000, 5000, '2026-01-06', '2026-01-10') === 'paid_late'
        && StudentPaymentLifecycleService::invoiceState('unpaid', '2026-01-05', 5000, 0, null, '2026-01-10') === 'overdue'
        && StudentPaymentLifecycleService::invoiceState('partial', '2026-01-05', 5000, 1000, '2026-01-04', '2026-01-10') === 'partial_overdue',
        'Payment lifecycle distinguishes late settlement from overdue unpaid and partial charges');
    $conn->query("UPDATE technologies SET seat_capacity = 4 WHERE id = {$technologyId}");
    $groupedVoucher = $makeVoucher("DEV_TEST Grouped Admission {$suffix}");
    $voucherService->markPaid((int)$groupedVoucher['id'], $email);
    $groupedPayload = $payload((string)$groupedVoucher['voucher_no']);
    $groupedPayload['fee_plan_assignments'][0] = $depositPayload['fee_plan_assignments'][0];
    $groupedPayload['fee_plan_assignments'][0]['initial_installment_count'] = 2;
    $groupedPayload['fee_plan_assignments'][0]['first_installment_amount'] = 10000;
    $groupedCreated = $provisionalService->createFromPaidVoucher($groupedPayload, $email, $restoreActorId, true);
    provisionalAssert(($groupedCreated['status'] ?? '') === 'success', 'Two admission installments can share the first challan');
    $groupedStudentId = (int)($groupedCreated['student_id'] ?? 0);
    if ($groupedStudentId > 0) $studentIds[] = $groupedStudentId;
    $groupedAssignment = $conn->query("SELECT id, first_installment_amount, recurring_amount, next_installment_no FROM student_fee_plan_assignments
        WHERE institution_id = {$institutionId} AND student_id = {$groupedStudentId} AND financial_purpose = 'admission'")->fetch_assoc() ?: [];
    $groupedInvoice = $conn->query("SELECT total_amount, billing_period_key FROM fee_invoices WHERE institution_id = {$institutionId}
        AND student_id = {$groupedStudentId} AND fee_assignment_id = " . (int)($groupedAssignment['id'] ?? 0) . " ORDER BY id LIMIT 1")->fetch_assoc() ?: [];
    provisionalAssert((float)($groupedInvoice['total_amount'] ?? 0) === 10000.0
        && ($groupedInvoice['billing_period_key'] ?? '') === 'installments:1-2'
        && (int)($groupedAssignment['next_installment_no'] ?? 0) === 3
        && (float)($groupedAssignment['recurring_amount'] ?? 0) === 5000.0,
        'Grouped first admission challan covers installments 1-2 and schedules installment 3 next');
    $depositGate = new AdmissionPaymentGateService($conn, $institutionId);
    provisionalAssert(empty($depositGate->getEligibility($depositStudentId)['eligible']), 'Admission stays blocked before the deposit is paid');
    $depositInvoiceId = (int)($depositInvoice['id'] ?? 0);
    $conn->query("UPDATE fee_invoices SET status = 'paid', paid_amount = total_amount WHERE id = {$depositInvoiceId} AND institution_id = {$institutionId}");
    $depositEligibility = $depositGate->getEligibility($depositStudentId);
    provisionalAssert(!empty($depositEligibility['eligible']) && !empty($depositEligibility['admission_paid'])
        && empty($depositEligibility['tuition_first_paid']) && !empty($depositEligibility['admission_installments'])
        && (float)($depositEligibility['fee_summary']['total_outstanding'] ?? 0) === 27000.0,
        'Paid admission deposit allows confirmation with Rs. 15,000 admission and Rs. 12,000 tuition still owed');
    $conn->query("UPDATE students SET status = 'active' WHERE id = {$depositStudentId} AND institution_id = {$institutionId}");
    $nextBillingMonth = (new DateTimeImmutable($businessDate))->modify('+1 month')->format('Y-m');
    $scheduledAdmission = (new FeeInvoiceService($conn, $institutionId, $sessionId))
        ->getScheduledBillingRunPreview($nextBillingMonth, 'All', null, null, 'monthly_installments', $depositStudentId);
    provisionalAssert(($scheduledAdmission['status'] ?? '') === 'success'
        && in_array((int)$depositAssignment['id'], array_map('intval', array_column($scheduledAdmission['rows'] ?? [], 'assignment_id')), true)
        && !in_array((int)$heldTuition['id'], array_map('intval', array_column($scheduledAdmission['rows'] ?? [], 'assignment_id')), true),
        'Monthly billing includes admission installments but holds tuition');
    $feeInvoiceService = new FeeInvoiceService($conn, $institutionId, $sessionId);
    provisionalAssert(($feeInvoiceService->createAssignmentCharge($depositStudentId, (int)$heldTuition['id'], 'scheduled', 0,
        $businessDate, 0, $email, ['id' => $institutionId])['status'] ?? '') === 'error',
        'Manual package billing cannot issue tuition while admission remains unpaid');
    $heldEdit = (new StudentFeePlanService($conn, $institutionId, $sessionId))->updateFutureArrangement(
        $depositStudentId, (int)$heldTuition['id'], [
            'billing_mode' => 'installments', 'installment_count' => 3, 'recurring_amount' => 4000,
            'interval_months' => 1, 'next_due_date' => (new DateTimeImmutable($businessDate))->modify('+1 month')->format('Y-m-d'),
            'arrangement_notes' => 'DEV_TEST premature tuition release',
        ], $email
    );
    $heldAfterEdit = $conn->query("SELECT next_due_date, next_installment_no FROM student_fee_plan_assignments
        WHERE id = " . (int)$heldTuition['id'] . " AND institution_id = {$institutionId}")->fetch_assoc() ?: [];
    provisionalAssert(($heldEdit['status'] ?? '') === 'error' && empty($heldAfterEdit['next_due_date'])
        && (int)($heldAfterEdit['next_installment_no'] ?? 0) === 1,
        'Future-term edit cannot release held tuition or advance its first installment');
    $tuitionHeadCode = 'DEV-TUITION-' . $suffix;
    $tuitionTitle = 'DEV_TEST Held Tuition ' . $suffix;
    $headStmt = $conn->prepare("INSERT INTO fee_heads (institution_id, head_code, title, category_type, default_amount) VALUES (?, ?, ?, 'tuition_academic', 5000)");
    $headStmt->bind_param('iss', $institutionId, $tuitionHeadCode, $tuitionTitle);
    $headStmt->execute();
    $tuitionHeadId = (int)$headStmt->insert_id;
    $headStmt->close();
    $structureStmt = $conn->prepare("INSERT INTO fee_structures (institution_id, fee_head_id, title, amount, frequency) VALUES (?, ?, ?, 5000, 'monthly')");
    $structureStmt->bind_param('iis', $institutionId, $tuitionHeadId, $tuitionTitle);
    $structureStmt->execute();
    $tuitionStructureId = (int)$structureStmt->insert_id;
    $structureStmt->close();
    $oneOffHeld = $feeInvoiceService->createInvoice($depositStudentId, $tuitionTitle, 5000, $businessDate,
        null, 0, $email, ['id' => $institutionId], null, false, null, null, 0, null, null, $tuitionStructureId);
    provisionalAssert(($oneOffHeld['status'] ?? '') === 'error', 'One-off tuition template cannot bypass the admission hold');
    $bulkHeld = $feeInvoiceService->getBulkOneOffRunPreview($tuitionStructureId, 'All', null, null, $businessDate);
    provisionalAssert(($bulkHeld['status'] ?? '') === 'success'
        && !in_array($depositStudentId, array_map('intval', array_column($bulkHeld['rows'] ?? [], 'student_id')), true),
        'Bulk tuition preview excludes students with held tuition');
    $nextAdmissionCharge = (new FeeInvoiceService($conn, $institutionId, $sessionId))->createAssignmentCharge(
        $depositStudentId, (int)$depositAssignment['id'], 'scheduled', 0,
        (new DateTimeImmutable($businessDate))->modify('+1 month')->format('Y-m-d'), 0, $email, ['id' => $institutionId]
    );
    provisionalAssert(($nextAdmissionCharge['status'] ?? '') === 'success'
        && (float)($nextAdmissionCharge['charge_amount'] ?? 0) === 5000.0,
        'The next admission installment can be invoiced without reducing the full contract');
    $conn->query("UPDATE fee_invoices SET status = 'paid', paid_amount = total_amount WHERE id = " . (int)($nextAdmissionCharge['invoice_id'] ?? 0) . " AND institution_id = {$institutionId}");
    for ($installmentNo = 3; $installmentNo <= 4; $installmentNo++) {
        $charge = $feeInvoiceService->createAssignmentCharge($depositStudentId, (int)$depositAssignment['id'], 'scheduled', 0,
            (new DateTimeImmutable($businessDate))->modify('+' . ($installmentNo - 1) . ' month')->format('Y-m-d'),
            0, $email, ['id' => $institutionId]);
        if (($charge['status'] ?? '') === 'success') {
            $conn->query("UPDATE fee_invoices SET status = 'paid', paid_amount = total_amount WHERE id = " . (int)$charge['invoice_id'] . " AND institution_id = {$institutionId}");
        }
    }
    $depositGate->reconcile($depositStudentId, $restoreActorId, $email);
    $tuitionStart = $conn->query("SELECT next_due_date FROM student_fee_plan_assignments WHERE id = " . (int)$heldTuition['id'] . " AND institution_id = {$institutionId}")->fetch_assoc();
    $earliestTuition = (new DateTimeImmutable('first day of next month', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');
    provisionalAssert(!empty($depositGate->getEligibility($depositStudentId)['admission_fully_paid'])
        && (string)($tuitionStart['next_due_date'] ?? '') >= $earliestTuition,
        'Full admission settlement opens tuition billing no earlier than the following month');
    $closingMonth = (int)substr($businessDate, 5, 2);
    $sessionStart = substr($businessDate, 0, 4) . '-01-01';
    $conn->query("UPDATE academic_sessions SET start_date = '{$sessionStart}' WHERE id = {$sessionId} AND institution_id = {$institutionId}");
    $conn->query("INSERT INTO global_attendance_settings (institution_id, scanner_class_name, billing_cycle_start_month, billing_final_settlement_month, billing_final_settlement_enabled)
        VALUES ({$institutionId}, 'DEV_TEST Class', {$closingMonth}, {$closingMonth}, 1)
        ON DUPLICATE KEY UPDATE billing_cycle_start_month = VALUES(billing_cycle_start_month),
            billing_final_settlement_month = VALUES(billing_final_settlement_month), billing_final_settlement_enabled = 1");
    $financeCache = new ReflectionProperty(FeeSettingsService::class, 'financeSettingsCache');
    $cachedSettings = $financeCache->getValue();
    unset($cachedSettings[$institutionId]);
    $financeCache->setValue($cachedSettings);
    $earlyFinal = $feeInvoiceService->getScheduledBillingRunPreview(substr($businessDate, 0, 7), 'All', null, null,
        'final_settlement', $depositStudentId);
    provisionalAssert(($earlyFinal['status'] ?? '') === 'success'
        && !in_array((int)$heldTuition['id'], array_map('intval', array_column($earlyFinal['rows'] ?? [], 'assignment_id')), true),
        'Final settlement cannot bill released tuition before its first due month');
    $conn->query("UPDATE global_attendance_settings SET billing_cycle_start_month = 7, billing_final_settlement_month = 4 WHERE institution_id = {$institutionId}");
    $cachedSettings = $financeCache->getValue();
    unset($cachedSettings[$institutionId]);
    $financeCache->setValue($cachedSettings);
    $tuitionBillingMonth = substr((string)($tuitionStart['next_due_date'] ?? ''), 0, 7);
    $tuitionPreview = $feeInvoiceService->getScheduledBillingRunPreview($tuitionBillingMonth, 'All', null, null,
        'monthly_installments', $depositStudentId);
    provisionalAssert(($tuitionPreview['status'] ?? '') === 'success'
        && in_array((int)$heldTuition['id'], array_map('intval', array_column($tuitionPreview['rows'] ?? [], 'assignment_id')), true),
        'The next monthly run includes tuition after the admission balance is fully paid');
    $tuitionRun = $feeInvoiceService->issueScheduledBillingRun($tuitionBillingMonth, 'All', null, null,
        $restoreActorId, $email, ['institution_name' => $institutionName], null, false, false,
        (string)($tuitionPreview['preview_key'] ?? ''), 'monthly_installments', $depositStudentId,
        [(int)$heldTuition['id']]);
    $firstTuitionInvoice = $conn->query("SELECT installment_no, total_amount FROM fee_invoices
        WHERE institution_id = {$institutionId} AND fee_assignment_id = " . (int)$heldTuition['id'] . " ORDER BY id LIMIT 1")->fetch_assoc() ?: [];
    $tuitionAfterRun = $conn->query("SELECT next_installment_no FROM student_fee_plan_assignments
        WHERE id = " . (int)$heldTuition['id'] . " AND institution_id = {$institutionId}")->fetch_assoc() ?: [];
    provisionalAssert(($tuitionRun['status'] ?? '') === 'success' && (int)($tuitionRun['count'] ?? 0) === 1
        && (int)($firstTuitionInvoice['installment_no'] ?? 0) === 1
        && (float)($firstTuitionInvoice['total_amount'] ?? 0) === 4000.0
        && (int)($tuitionAfterRun['next_installment_no'] ?? 0) === 2,
        'Monthly billing issues the first tuition challan once and advances its schedule');
    $sameMonthPreview = $feeInvoiceService->getScheduledBillingRunPreview($tuitionBillingMonth, 'All', null, null,
        'monthly_installments', $depositStudentId);
    provisionalAssert(($sameMonthPreview['status'] ?? '') === 'success'
        && !in_array((int)$heldTuition['id'], array_map('intval', array_column($sameMonthPreview['rows'] ?? [], 'assignment_id')), true),
        'Rerunning the same month does not duplicate the first tuition challan');

    $scopedPlanName = "DEV_TEST_Scoped_Admission_{$suffix}";
    $scopedPlanAmount = 26000.00;
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, department_id, technology_id, applies_to_class, name, plan_type, total_amount, is_active) VALUES (?, ?, ?, ?, ?, ?, 'admission', ?, 1)");
    $stmt->bind_param('iiiissd', $institutionId, $sessionId, $departmentId, $technologyId, $className, $scopedPlanName, $scopedPlanAmount);
    $stmt->execute();
    $scopedPlanId = (int)$stmt->insert_id;
    $planIds[] = $scopedPlanId;
    $stmt->close();

    $feePlanService = new StudentFeePlanService($conn, $institutionId, $sessionId);
    $genericAssignment = [['fee_plan_id' => $admissionPlanId, 'billing_mode' => 'one_time']];
    $scopedAssignment = [['fee_plan_id' => $scopedPlanId, 'billing_mode' => 'one_time']];
    $genericValidation = $feePlanService->validateAssignments($genericAssignment, $sessionId, $departmentId, $technologyId, $className);
    provisionalAssert(($genericValidation['valid'] ?? true) === false, 'Generic package is rejected when a matching technology-specific package exists');
    $scopedValidation = $feePlanService->validateAssignments($scopedAssignment, $sessionId, $departmentId, $technologyId, $className);
    provisionalAssert(($scopedValidation['valid'] ?? false) === true, 'Matching technology-specific package is accepted');
    $wrongTechnologyValidation = $feePlanService->validateAssignments($scopedAssignment, $sessionId, $departmentId, $technologyId + 999999, $className);
    provisionalAssert(($wrongTechnologyValidation['valid'] ?? true) === false, 'Technology-specific package is rejected for a different technology');
    $contextFreeValidation = $feePlanService->validateAssignments($scopedAssignment);
    provisionalAssert(($contextFreeValidation['valid'] ?? false) === true, 'Context-free legacy validation remains backward compatible');
    $placementPlans = $feePlanService->getEligiblePlansForPlacementContext($sessionId, $technologyId, $className);
    provisionalAssert(
        in_array($scopedPlanId, array_map('intval', array_column($placementPlans, 'id')), true)
        && !in_array($admissionPlanId, array_map('intval', array_column($placementPlans, 'id')), true),
        'Placement-context package lookup resolves tenant-owned program and class scope inside the fee service'
    );

    $provisionalController = file_get_contents(__DIR__ . '/../student_management/provisional_admission.php');
    $provisionalLayout = file_get_contents(__DIR__ . '/../student_management/views/admissions/provisional_admission_layout.php');
    $provisionalJs = file_get_contents(__DIR__ . '/../student_management/assets/js/provisional_admission.js');
    $provisionalServiceSource = file_get_contents(__DIR__ . '/../includes/ProvisionalAdmissionService.php');
    provisionalAssert(
        $provisionalServiceSource !== false
        && str_contains($provisionalServiceSource, 'Post-commit provisional admission dispatch failed; committed admission and durable outbox state retained.'),
        'Post-commit notification failures cannot misreport a committed provisional admission as failed'
    );
    provisionalAssert(
        $provisionalController !== false
        && str_contains($provisionalController, "\$_GET['action'] ?? '') === 'capacity'")
        && str_contains($provisionalController, "\$capacityVoucher['voucher']['session_id']"),
        'Capacity lookup endpoint binds alternate-program checks to the voucher session'
    );
    provisionalAssert(
        $provisionalController !== false
        && str_contains($provisionalController, "elseif (\$action === 'create_provisional')")
        && str_contains($provisionalController, "http_response_code(400)")
        && str_contains($provisionalController, 'Unknown provisional admission action.'),
        'Unknown provisional POST actions fail closed instead of creating an admission'
    );
    provisionalAssert(
        $provisionalLayout !== false
        && str_contains($provisionalLayout, 'data-capacity-url=')
        && str_contains($provisionalLayout, 'id="provisionalCapacityValue"'),
        'Provisional modal exposes a live capacity target and scoped endpoint URL'
    );
    provisionalAssert(
        $provisionalLayout !== false
        && str_contains($provisionalLayout, 'data-roll-preview-url=')
        && str_contains($provisionalLayout, 'id="provisionalRollPreview"')
        && str_contains($provisionalLayout, 'Expected Roll Number')
        && $provisionalJs !== false
        && str_contains($provisionalJs, 'refreshRollPreview')
        && str_contains($provisionalJs, 'root.dataset.rollPreviewUrl')
        && $provisionalController !== false
        && str_contains($provisionalController, "(string)(\$_GET['action'] ?? '') === 'roll_preview'")
        && str_contains($provisionalController, '], null, false);'),
        'Provisional modal previews the next roll number without consuming the authoritative sequence'
    );
    provisionalAssert(
        $provisionalLayout !== false
        && str_contains($provisionalLayout, 'This form is already linked to an admission for')
        && str_contains($provisionalLayout, 'Open Admission'),
        'A converted form voucher directs staff to the existing admission instead of offering another conversion'
    );
    provisionalAssert(
        $provisionalJs !== false
        && str_contains($provisionalJs, "technologySelect.addEventListener('change', function ()")
        && str_contains($provisionalJs, 'refreshCapacity();')
        && str_contains($provisionalJs, 'info.available_seats')
        && str_contains($provisionalJs, 'refreshFeePlanOptions')
        && str_contains($provisionalJs, 'root.dataset.plansUrl')
        && $provisionalController !== false
        && str_contains($provisionalController, "(string)(\$_GET['action'] ?? '') === 'eligible_plans'")
        && str_contains($provisionalController, 'getEligiblePlansForPlacementContext(')
        && !str_contains($provisionalController, "SELECT t.dept_id")
        && !str_contains($provisionalController, "SELECT academic_year_no FROM academic_classes"),
        'Changing Technology refreshes capacity and loads the authoritative server-scoped fee-package catalogue'
    );
    provisionalAssert(
        $provisionalLayout !== false
        && !str_contains($provisionalLayout, "'Re-Adm'")
        && !str_contains($provisionalLayout, "'Custom/Legacy'"),
        'New-admission concession selector excludes unsupported Re-Adm and Custom/Legacy choices'
    );
    $invalidConcessionVoucher = $makeVoucher("DEV_TEST Invalid Concession {$suffix}");
    $invalidConcessionVoucherId = (int)($invalidConcessionVoucher['id'] ?? 0);
    provisionalAssert(($voucherService->markPaid($invalidConcessionVoucherId, $email)['status'] ?? '') === 'success', 'Invalid-concession test voucher is paid');
    $invalidConcessionPayload = $payload((string)$invalidConcessionVoucher['voucher_no']);
    $invalidConcessionPayload['concession_type'] = 'Unsupported Policy';
    $invalidConcessionResult = $provisionalService->createFromPaidVoucher($invalidConcessionPayload, $email);
    provisionalAssert(
        ($invalidConcessionResult['status'] ?? '') === 'error'
        && str_contains(strtolower((string)($invalidConcessionResult['message'] ?? '')), 'valid concession'),
        'Server rejects unsupported new-admission concession values instead of converting them to None'
    );
    $invalidConcessionVoucherState = $voucherService->findByRef((string)$invalidConcessionVoucher['voucher_no']);
    provisionalAssert(($invalidConcessionVoucherState['voucher']['workflow_status'] ?? '') === 'form_paid', 'Rejected concession leaves the paid voucher reusable and creates no admission');

    $stackedDiscountVoucher = $makeVoucher("DEV_TEST Stacked Discount {$suffix}");
    $stackedDiscountVoucherId = (int)($stackedDiscountVoucher['id'] ?? 0);
    provisionalAssert(($voucherService->markPaid($stackedDiscountVoucherId, $email)['status'] ?? '') === 'success', 'Stacked-discount test voucher is paid');
    $stackedDiscountPayload = $payload((string)$stackedDiscountVoucher['voucher_no']);
    $stackedDiscountPayload['concession_type'] = 'Half';
    $stackedDiscountPayload['exemption_reason'] = 'DEV_TEST mutually exclusive pricing authorities';
    $stackedDiscountPayload['fee_plan_assignments'][1]['discount_policy_id'] = $discountPolicyId;
    $stackedDiscountResult = $provisionalService->createFromPaidVoucher($stackedDiscountPayload, $email);
    provisionalAssert(
        ($stackedDiscountResult['status'] ?? '') === 'error'
        && str_contains(strtolower((string)($stackedDiscountResult['message'] ?? '')), 'not both'),
        'Forged provisional request cannot stack an approval concession with a payment discount'
    );
    $stackedDiscountVoucherState = $voucherService->findByRef((string)$stackedDiscountVoucher['voucher_no']);
    provisionalAssert(($stackedDiscountVoucherState['voucher']['workflow_status'] ?? '') === 'form_paid', 'Rejected stacked discount leaves the paid voucher reusable');
    provisionalAssert(
        $provisionalJs !== false
        && str_contains($provisionalJs, 'syncExclusiveDiscounts')
        && str_contains($provisionalJs, 'tuitionDiscountPolicy.disabled = concessionPending'),
        'Provisional modal clears and disables payment discounts while an approval concession is selected'
    );
    provisionalAssert(
        $provisionalLayout !== false
        && str_contains($provisionalLayout, 'What should be exempted?')
        && str_contains($provisionalLayout, 'name="exemption_scope"')
        && $provisionalJs !== false
        && str_contains($provisionalJs, "concessionSelect?.value === 'Exempted'")
        && str_contains($provisionalController, "'exemption_scope'"),
        'Full exemption requires an explicit admission, tuition, or combined fee scope in the UI and controller'
    );
    $scopeService = (new ReflectionClass(FeeExemptionService::class))->newInstanceWithoutConstructor();
    $scopeEligibility = new ReflectionMethod(FeeExemptionService::class, 'concessionInvoiceEligibility');
    $admissionInvoice = ['total_amount' => 20000, 'discount_amount' => 0, 'assignment_purpose' => 'admission', 'paid_amount' => 0, 'payment_count' => 0, 'status' => 'unpaid'];
    $tuitionInvoice = ['total_amount' => 15000, 'discount_amount' => 0, 'assignment_purpose' => 'tuition', 'paid_amount' => 0, 'payment_count' => 0, 'status' => 'unpaid'];
    $admissionOnly = $scopeEligibility->invoke($scopeService, $admissionInvoice, 'Exempted', 'admission');
    $tuitionExcluded = $scopeEligibility->invoke($scopeService, $tuitionInvoice, 'Exempted', 'admission');
    provisionalAssert(!empty($admissionOnly['targeted']) && empty($tuitionExcluded['targeted']), 'Admission-only exemption cannot spill into the tuition package');
    $tuitionOnly = $scopeEligibility->invoke($scopeService, $tuitionInvoice, 'Exempted', 'tuition');
    $admissionExcluded = $scopeEligibility->invoke($scopeService, $admissionInvoice, 'Exempted', 'tuition');
    provisionalAssert(!empty($tuitionOnly['targeted']) && empty($admissionExcluded['targeted']), 'Tuition-only exemption cannot spill into the admission package');
    $customFirstSchedule = (new ReflectionClass(StudentFeePlanService::class))
        ->newInstanceWithoutConstructor()
        ->buildInstallmentAmounts(40000.0, 8, 10000.0, null);
    provisionalAssert(
        count($customFirstSchedule) === 8
        && abs($customFirstSchedule[0] - 10000.0) < 0.01
        && abs(array_sum($customFirstSchedule) - 40000.0) < 0.01
        && min($customFirstSchedule) > 0,
        'A custom first installment automatically splits the remaining package balance across later installments'
    );
    $unevenTuitionSchedule = (new ReflectionClass(StudentFeePlanService::class))
        ->newInstanceWithoutConstructor()
        ->buildInstallmentAmounts(40000.0, 6, 2500.0, 9000.0);
    provisionalAssert(
        $unevenTuitionSchedule === [2500.0, 9000.0, 9000.0, 9000.0, 9000.0, 1500.0],
        'Custom tuition starts at Rs. 2,500, continues at Rs. 9,000, and balances the final installment'
    );
    $catchUpSchedule = (new ReflectionClass(StudentFeePlanService::class))
        ->newInstanceWithoutConstructor()
        ->buildInstallmentAmounts(40000.0, 8, 2500.0, 5000.0, 7500.0);
    provisionalAssert(
        $catchUpSchedule === [2500.0, 7500.0, 5000.0, 5000.0, 5000.0, 5000.0, 5000.0, 5000.0],
        'A reduced first month is caught up in month two and normal tuition resumes in month three'
    );
    $secondTuitionCharge = (new ReflectionMethod(FeeInvoiceService::class, 'projectAssignmentCharge'))->invoke(
        null,
        ['contract_net_amount' => 40000, 'billing_mode' => 'installments', 'next_installment_no' => 2,
         'installment_count' => 8, 'second_installment_amount' => 7500, 'recurring_amount' => 5000],
        2500.0
    );
    provisionalAssert(
        ($secondTuitionCharge['status'] ?? '') === 'ready'
        && (float)($secondTuitionCharge['charge_amount'] ?? 0) === 7500.0,
        'Monthly billing issues Rs. 7,500 for the second tuition installment'
    );
    $finalTuitionCharge = (new ReflectionMethod(FeeInvoiceService::class, 'projectAssignmentCharge'))->invoke(
        null,
        ['contract_net_amount' => 40000, 'billing_mode' => 'installments',
         'next_installment_no' => 6, 'installment_count' => 6, 'recurring_amount' => 9000],
        38500.0
    );
    provisionalAssert(
        ($finalTuitionCharge['status'] ?? '') === 'ready'
        && (float)($finalTuitionCharge['charge_amount'] ?? 0) === 1500.0,
        'The last tuition invoice bills the exact remaining balance instead of another Rs. 9,000'
    );
    $customTuition = [[
        'fee_plan_id' => $tuitionPlanId, 'billing_mode' => 'installments',
        'installment_count' => 5, 'initial_installment_count' => 1,
        'first_installment_amount' => 1500, 'recurring_amount' => 3000,
    ]];
    $acceptedTuition = $feePlanService->validateAssignments($customTuition, allowCustomTuitionSchedule: true);
    provisionalAssert(
        !empty($acceptedTuition['valid'])
        && (float)$acceptedTuition['assignments'][0]['first_installment_amount'] === 1500.0
        && (float)$acceptedTuition['assignments'][0]['recurring_amount'] === 3000.0,
        'Provisional tuition preserves an approved uneven schedule'
    );
    $customTuition[0]['installment_count'] = 8;
    provisionalAssert(
        empty($feePlanService->validateAssignments($customTuition, allowCustomTuitionSchedule: true)['valid']),
        'Provisional tuition rejects installments that overrun the package total'
    );
    $customTuition[0]['first_installment_amount'] = 1500;
    $customTuition[0]['recurring_amount'] = 1500;
    $customTuition[0]['second_installment_amount'] = 3000;
    $customTuition[0]['installment_count'] = 7;
    provisionalAssert(
        !empty($feePlanService->validateAssignments($customTuition, allowCustomTuitionSchedule: true)['valid']),
        'Provisional validation accepts an explicit second-month catch-up amount'
    );
    provisionalAssert(
        $provisionalJs !== false
        && str_contains($provisionalJs, 'amount - configuredFirst')
        && str_contains($provisionalJs, "admissionFirstAmount?.addEventListener('input'")
        && str_contains($provisionalJs, 'updateFeeSummary();'),
        'Changing the admission deposit refreshes the remaining installment preview'
    );

    $conn->query("UPDATE technologies SET seat_capacity = 100 WHERE id = {$technologyId}");
    $conn->query("UPDATE fee_plans SET is_active = 0 WHERE id = {$scopedPlanId} AND institution_id = {$institutionId}");
    $partialVoucher = $makeVoucher("DEV_TEST Partial Expiry {$suffix}");
    $voucherService->markPaid((int)$partialVoucher['id'], $email);
    $partialCreated = $provisionalService->createFromPaidVoucher($payload((string)$partialVoucher['voucher_no']), $email);
    $partialStudentId = (int)($partialCreated['student_id'] ?? 0);
    if ($partialStudentId > 0) $studentIds[] = $partialStudentId;
    $partialInvoice = $conn->query("SELECT id, total_amount FROM fee_invoices WHERE institution_id = {$institutionId} AND student_id = {$partialStudentId} ORDER BY total_amount DESC, id LIMIT 1")->fetch_assoc() ?: [];
    $partialInvoiceId = (int)($partialInvoice['id'] ?? 0);
    $partialAmount = round((float)($partialInvoice['total_amount'] ?? 0) / 2, 2);
    $partialPayment = (new FeePaymentService($conn, $institutionId, $sessionId))->recordPayment(
        $partialInvoiceId, $partialAmount, 'cash', 0, $email, ['institution_name' => $institutionName]
    );
    provisionalAssert(($partialPayment['status'] ?? '') === 'success', 'Candidate can partially pay the first admission challan');
    $conn->query("UPDATE student_admissions SET seat_reserved_until = DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 HOUR) WHERE institution_id = {$institutionId} AND student_id = {$partialStudentId}");
    $partialExpiry = $provisionalService->expireStaleReservations($email);
    $partialState = $conn->query("SELECT sa.status AS admission_status, fi.status AS invoice_status, fi.paid_amount
        FROM student_admissions sa JOIN fee_invoices fi ON fi.student_id = sa.student_id AND fi.institution_id = sa.institution_id
        WHERE sa.institution_id = {$institutionId} AND sa.student_id = {$partialStudentId} AND fi.id = {$partialInvoiceId}")->fetch_assoc() ?: [];
    provisionalAssert(in_array($partialStudentId, $partialExpiry['manual_review_student_ids'] ?? [], true)
        && ($partialState['admission_status'] ?? '') === 'pending_payment'
        && ($partialState['invoice_status'] ?? '') === 'partial'
        && (float)($partialState['paid_amount'] ?? 0) === $partialAmount,
        'Partial payment keeps the reservation and captured money for manual review');
    $resetReason = 'DEV_TEST Correct the provisional fee setup';
    provisionalAssert(($provisionalService->resetUnpaidReservation((int)$partialVoucher['id'], $resetReason, $email, $restoreActorId)['status'] ?? '') === 'error',
        'A partially paid provisional admission cannot be reset');

    $resetVoucher = $makeVoucher("DEV_TEST Reset Provisional {$suffix}");
    $voucherService->markPaid((int)$resetVoucher['id'], $email);
    $resetCreated = $provisionalService->createFromPaidVoucher($payload((string)$resetVoucher['voucher_no']), $email, $restoreActorId);
    $resetStudentId = (int)($resetCreated['student_id'] ?? 0);
    if ($resetStudentId > 0) $studentIds[] = $resetStudentId;
    provisionalAssert(($resetCreated['status'] ?? '') === 'success', 'Unpaid provisional admission is created for reset');
    provisionalAssert(($provisionalService->resetUnpaidReservation((int)$resetVoucher['id'], 'short', $email, $restoreActorId)['status'] ?? '') === 'error',
        'Reset requires a documented reason');
    $auditFailureTrigger = 'dev_test_reset_audit_' . strtolower($suffix);
    $conn->query("CREATE TRIGGER `{$auditFailureTrigger}` BEFORE INSERT ON audit_events FOR EACH ROW BEGIN
        IF NEW.institution_id = {$institutionId} AND NEW.action_code = 'PROVISIONAL_ADMISSION_RESET'
        THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DEV_TEST reset audit failure'; END IF; END");
    $failedReset = $provisionalService->resetUnpaidReservation((int)$resetVoucher['id'], $resetReason, $email, $restoreActorId);
    $stillProvisional = $conn->query('SELECT workflow_status FROM admission_form_vouchers WHERE id = ' . (int)$resetVoucher['id'])->fetch_assoc();
    provisionalAssert(($failedReset['status'] ?? '') === 'error' && ($stillProvisional['workflow_status'] ?? '') === 'provisional',
        'Reset rolls back when its critical audit event cannot be saved');
    $conn->query("DROP TRIGGER IF EXISTS `{$auditFailureTrigger}`");
    $auditFailureTrigger = '';
    $resetAdmissionId = (int)($conn->query("SELECT id FROM student_admissions WHERE institution_id = {$institutionId} AND student_id = {$resetStudentId} ORDER BY id DESC LIMIT 1")->fetch_assoc()['id'] ?? 0);
    $concessionRef = 'DEV_TEST_RESET_' . $suffix;
    $concessionStmt = $conn->prepare("INSERT INTO fee_exemptions
        (institution_id, session_id, student_id, admission_id, status, requested_concession_type,
         requested_fee_scope, reason, authority_reference, requested_by_user_id)
        VALUES (?, ?, ?, ?, 'pending', 'Half', 'tuition', 'DEV_TEST correction request', ?, ?)");
    $concessionStmt->bind_param('iiiisi', $institutionId, $sessionId, $resetStudentId, $resetAdmissionId, $concessionRef, $restoreActorId);
    $concessionStmt->execute();
    $concessionId = (int)$concessionStmt->insert_id;
    $concessionStmt->close();
    $pendingReset = $provisionalService->resetUnpaidReservation((int)$resetVoucher['id'], $resetReason, $email, $restoreActorId);
    provisionalAssert(($pendingReset['status'] ?? '') === 'error'
        && str_contains(strtolower((string)($pendingReset['message'] ?? '')), 'awaiting approval'),
        'Pending concession blocks reset with a specific explanation');
    $conn->query("UPDATE fee_exemptions SET status = 'approved' WHERE id = {$concessionId} AND institution_id = {$institutionId}");
    $resetResult = $provisionalService->resetUnpaidReservation((int)$resetVoucher['id'], $resetReason, $email, $restoreActorId);
    $resetState = $conn->query("SELECT v.status AS voucher_status, v.workflow_status, v.student_id AS linked_student_id,
        s.status AS student_status, sa.status AS admission_status
        FROM admission_form_vouchers v
        JOIN students s ON s.id = {$resetStudentId} AND s.institution_id = v.institution_id
        JOIN student_admissions sa ON sa.student_id = s.id AND sa.institution_id = s.institution_id
        WHERE v.id = " . (int)$resetVoucher['id'] . " AND v.institution_id = {$institutionId} LIMIT 1")->fetch_assoc() ?: [];
    $resetInvoices = $conn->query("SELECT COUNT(*) AS total, SUM(status = 'cancelled') AS cancelled
        FROM fee_invoices WHERE institution_id = {$institutionId} AND student_id = {$resetStudentId}")->fetch_assoc() ?: [];
    provisionalAssert(($resetResult['status'] ?? '') === 'success'
        && ($resetState['voucher_status'] ?? '') === 'paid'
        && ($resetState['workflow_status'] ?? '') === 'form_paid'
        && empty($resetState['linked_student_id'])
        && ($resetState['student_status'] ?? '') === 'inactive'
        && ($resetState['admission_status'] ?? '') === 'cancelled'
        && (int)($resetInvoices['total'] ?? 0) > 0
        && (int)($resetInvoices['total'] ?? 0) === (int)($resetInvoices['cancelled'] ?? -1),
        'Approved concession history does not block cancellation of unpaid challans or reuse of the paid form voucher');
    $resetRecreated = $provisionalService->createFromPaidVoucher($payload((string)$resetVoucher['voucher_no']), $email, $restoreActorId);
    if (!empty($resetRecreated['student_id'])) $studentIds[] = (int)$resetRecreated['student_id'];
    provisionalAssert(($resetRecreated['status'] ?? '') === 'success'
        && (int)($resetRecreated['student_id'] ?? 0) !== $resetStudentId,
        'The same paid form voucher can start a fresh provisional admission');
    $catchUpVoucher = $makeVoucher("DEV_TEST Catch Up Tuition {$suffix}");
    $voucherService->markPaid((int)$catchUpVoucher['id'], $email);
    $catchUpPayload = $payload((string)$catchUpVoucher['voucher_no']);
    $catchUpPayload['fee_plan_assignments'][1]['installment_count'] = 7;
    $catchUpPayload['fee_plan_assignments'][1]['first_installment_amount'] = 1500;
    $catchUpPayload['fee_plan_assignments'][1]['second_installment_amount'] = 3000;
    $catchUpPayload['fee_plan_assignments'][1]['recurring_amount'] = 1500;
    $catchUpCreated = $provisionalService->createFromPaidVoucher($catchUpPayload, $email);
    $catchUpStudentId = (int)($catchUpCreated['student_id'] ?? 0);
    if ($catchUpStudentId > 0) $studentIds[] = $catchUpStudentId;
    $catchUpAssignment = $catchUpStudentId > 0 ? $conn->query("SELECT first_installment_amount, second_installment_amount, recurring_amount
        FROM student_fee_plan_assignments WHERE institution_id = {$institutionId} AND student_id = {$catchUpStudentId}
          AND financial_purpose = 'tuition' AND status = 'active' LIMIT 1")->fetch_assoc() : null;
    provisionalAssert(($catchUpCreated['status'] ?? '') === 'success'
        && (float)($catchUpAssignment['first_installment_amount'] ?? 0) === 1500.0
        && (float)($catchUpAssignment['second_installment_amount'] ?? 0) === 3000.0
        && (float)($catchUpAssignment['recurring_amount'] ?? 0) === 1500.0,
        'Provisional admission stores the month-two catch-up schedule on the tuition contract');
    if ($catchUpStudentId > 0) {
        $lifecycle = (new StudentPaymentLifecycleService($conn, $institutionId))->get($catchUpStudentId);
        $plannedTuition = array_values(array_filter($lifecycle['rows'] ?? [], static fn(array $row): bool =>
            ($row['kind'] ?? '') === 'planned' && ($row['purpose'] ?? '') === 'tuition'));
        provisionalAssert(count($plannedTuition) === 6
            && (float)$plannedTuition[0]['amount'] === 3000.0
            && (float)$plannedTuition[1]['amount'] === 1500.0,
            'Payment lifecycle shows the catch-up second month followed by normal tuition');
        $ledger = (new FeePaymentService($conn, $institutionId, $sessionId))->getStudentLedger($catchUpStudentId, $sessionId);
        $tuitionArrangement = array_values(array_filter($ledger['package_arrangements'] ?? [], static fn(array $row): bool =>
            ($row['plan_type'] ?? '') === 'tuition'));
        provisionalAssert((float)($tuitionArrangement[0]['next_charge_amount'] ?? 0) === 3000.0,
            'The fee ledger suggests the Rs. 3,000 second installment');
    }

    // Admission-only collection: Rs. 20,000 now, eight Rs. 5,000 tuition months later.
    $conn->query("UPDATE technologies SET seat_capacity = 100 WHERE id = {$technologyId}");
    $monthlyPlanName = "DEV_TEST_Monthly_Tuition_{$suffix}";
    $monthlyPlanAmount = 40000.00;
    $monthlyPlanStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES (?, ?, 'tuition', ?, 1)");
    $monthlyPlanStmt->bind_param('isd', $institutionId, $monthlyPlanName, $monthlyPlanAmount);
    $monthlyPlanStmt->execute();
    $monthlyPlanId = (int)$monthlyPlanStmt->insert_id;
    $planIds[] = $monthlyPlanId;
    $monthlyPlanStmt->close();
    $monthlyItem = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES (?, 'Tuition Fee', ?, 1)");
    $monthlyItem->bind_param('id', $monthlyPlanId, $monthlyPlanAmount);
    $monthlyItem->execute();
    $monthlyItem->close();
    $admissionOnlyVoucher = $makeVoucher("DEV_TEST Admission Only {$suffix}");
    provisionalAssert(($voucherService->markPaid((int)$admissionOnlyVoucher['id'], $email)['status'] ?? '') === 'success',
        'Admission-only fixture has a paid form voucher');
    $admissionOnlyPayload = $payload((string)$admissionOnlyVoucher['voucher_no']);
    $admissionOnlyPayload['fee_plan_assignments'][0] = [
        'fee_plan_id' => $depositPlanId, 'billing_mode' => 'one_time', 'first_due_date' => $businessDate,
    ];
    $admissionOnlyPayload['fee_plan_assignments'][1] = [
        'fee_plan_id' => $monthlyPlanId, 'billing_mode' => 'installments', 'installment_count' => 8,
        'initial_installment_count' => 0, 'first_installment_amount' => 5000,
        'recurring_amount' => 5000, 'interval_months' => 1, 'first_due_date' => $businessDate,
    ];
    $admissionOnlyCreated = $provisionalService->createFromPaidVoucher($admissionOnlyPayload, $email);
    provisionalAssert(($admissionOnlyCreated['status'] ?? '') === 'success', 'Admission-only plan creates a provisional admission');
    $admissionOnlyStudentId = (int)($admissionOnlyCreated['student_id'] ?? 0);
    if ($admissionOnlyStudentId > 0) $studentIds[] = $admissionOnlyStudentId;
    $admissionOnlyInvoices = $conn->query("SELECT a.financial_purpose, i.id, i.total_amount FROM fee_invoices i
        JOIN student_fee_plan_assignments a ON a.id = i.fee_assignment_id AND a.institution_id = i.institution_id
        WHERE i.institution_id = {$institutionId} AND i.student_id = {$admissionOnlyStudentId}")->fetch_all(MYSQLI_ASSOC);
    provisionalAssert(count($admissionOnlyInvoices) === 1 && $admissionOnlyInvoices[0]['financial_purpose'] === 'admission'
        && (float)$admissionOnlyInvoices[0]['total_amount'] === 20000.0,
        'Initial challans contain only the Rs. 20,000 admission fee');
    $admissionOnlyTuition = $conn->query("SELECT id, next_due_date, next_installment_no, contract_net_amount FROM student_fee_plan_assignments
        WHERE institution_id = {$institutionId} AND student_id = {$admissionOnlyStudentId} AND financial_purpose = 'tuition' LIMIT 1")->fetch_assoc() ?: [];
    provisionalAssert(array_key_exists('next_due_date', $admissionOnlyTuition) && $admissionOnlyTuition['next_due_date'] === null
        && (int)($admissionOnlyTuition['next_installment_no'] ?? 0) === 1
        && (float)($admissionOnlyTuition['contract_net_amount'] ?? 0) === 40000.0,
        'Eight-month tuition contract is held without an immediate charge');
    $admissionOnlyLifecycle = (new StudentPaymentLifecycleService($conn, $institutionId))->get($admissionOnlyStudentId);
    $admissionOnlyPlanned = array_values(array_filter($admissionOnlyLifecycle['rows'] ?? [], static fn(array $row): bool =>
        ($row['kind'] ?? '') === 'planned' && ($row['purpose'] ?? '') === 'tuition'));
    provisionalAssert(count($admissionOnlyPlanned) === 8
        && (float)($admissionOnlyPlanned[0]['amount'] ?? 0) === 5000.0
        && (string)($admissionOnlyPlanned[0]['due_date'] ?? '') >= (new DateTimeImmutable('first day of next month', new DateTimeZone('Asia/Karachi')))->format('Y-m-d'),
        'Payment lifecycle shows eight Rs. 5,000 tuition months starting next month');
    $admissionOnlyGate = new AdmissionPaymentGateService($conn, $institutionId);
    provisionalAssert(empty($admissionOnlyGate->getEligibility($admissionOnlyStudentId)['eligible']),
        'Admission remains blocked until Rs. 20,000 is paid');
    $admissionOnlyInvoiceId = (int)$admissionOnlyInvoices[0]['id'];
    $conn->query("UPDATE fee_invoices SET status = 'paid', paid_amount = total_amount WHERE id = {$admissionOnlyInvoiceId} AND institution_id = {$institutionId}");
    $admissionOnlyEligibility = $admissionOnlyGate->getEligibility($admissionOnlyStudentId);
    provisionalAssert(!empty($admissionOnlyEligibility['eligible']) && !empty($admissionOnlyEligibility['tuition_held'])
        && empty($admissionOnlyEligibility['tuition_first_paid'])
        && (float)($admissionOnlyEligibility['fee_summary']['due_now'] ?? -1) === 0.0,
        'Paid admission fee permits confirmation without a tuition payment');
    $admissionOnlyGate->reconcile($admissionOnlyStudentId, $restoreActorId, $email);
    $openedTuitionDate = (string)($conn->query("SELECT next_due_date FROM student_fee_plan_assignments WHERE id = "
        . (int)$admissionOnlyTuition['id'] . " AND institution_id = {$institutionId}")->fetch_assoc()['next_due_date'] ?? '');
    provisionalAssert($openedTuitionDate >= (new DateTimeImmutable('first day of next month', new DateTimeZone('Asia/Karachi')))->format('Y-m-d'),
        'First tuition installment opens no earlier than next month');
    provisionalAssert(!empty($admissionOnlyGate->getEligibility($admissionOnlyStudentId)['eligible']),
        'Releasing next-month tuition does not revoke admission eligibility');
    $conn->query("UPDATE students SET status = 'active' WHERE id = {$admissionOnlyStudentId} AND institution_id = {$institutionId}");
    $admissionOnlyPreview = (new FeeInvoiceService($conn, $institutionId, $sessionId))
        ->getScheduledBillingRunPreview(substr($openedTuitionDate, 0, 7), 'All', null, null,
            'monthly_installments', $admissionOnlyStudentId);
    $firstTuitionRows = array_values(array_filter($admissionOnlyPreview['rows'] ?? [], static fn(array $row): bool =>
        (int)($row['assignment_id'] ?? 0) === (int)$admissionOnlyTuition['id']));
    provisionalAssert(($admissionOnlyPreview['status'] ?? '') === 'success' && count($firstTuitionRows) === 1
        && (float)($firstTuitionRows[0]['balance_amount'] ?? 0) === 5000.0,
        'Next-month billing previews the first Rs. 5,000 tuition installment');

    $discountPlan = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES (?, ?, 'tuition', 24500, 1)");
    $discountName = "DEV_TEST_Installment_Tuition_{$suffix}";
    $discountPlan->bind_param('is', $institutionId, $discountName);
    $discountPlan->execute();
    $discountPlanId = (int)$discountPlan->insert_id;
    $planIds[] = $discountPlanId;
    $discountPlan->close();
    $discountItem = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES (?, 'Tuition Fee', 24500, 1)");
    $discountItem->bind_param('i', $discountPlanId);
    $discountItem->execute();
    $discountItem->close();
    foreach ([5, 10, 15, 20] as $rate) {
        $rateVoucher = $makeVoucher("DEV_TEST Tuition {$rate} {$suffix}");
        $voucherService->markPaid((int)$rateVoucher['id'], $email);
        $terms = $admissionOnlyPayload;
        $terms['voucher_ref'] = $rateVoucher['voucher_no'];
        $terms['installment_discount_percent'] = (string)$rate;
        $terms['fee_plan_assignments'][1] = array_replace($terms['fee_plan_assignments'][1], [
            'fee_plan_id' => $discountPlanId, 'initial_installment_count' => 1,
            'first_installment_amount' => 3062.50, 'recurring_amount' => 3062.50,
        ]);
        if ($rate === 5) {
            provisionalAssert($provisionalService->createFromPaidVoucher($terms, $email)['status'] === 'error', 'Installment discounts require terms permission');
            foreach (['installment_discount_percent' => '21', 'concession_type' => 'Half'] as $key => $value) {
                $invalid = array_replace($terms, [$key => $value]);
                provisionalAssert($provisionalService->createFromPaidVoucher($invalid, $email, $restoreActorId, true)['status'] === 'error', "Reject invalid discount combination {$key}");
            }
            $invalid = $terms;
            $invalid['fee_plan_assignments'][1]['billing_mode'] = 'one_time';
            provisionalAssert($provisionalService->createFromPaidVoucher($invalid, $email, $restoreActorId, true)['status'] === 'error', 'Installment preset cannot apply to one-time billing');
        }
        $sale = $provisionalService->createFromPaidVoucher($terms, $email, $restoreActorId, true);
        $sid = (int)($sale['student_id'] ?? 0);
        if ($sid) $studentIds[] = $sid;
        provisionalAssert($sid > 0, "Create {$rate}% installment contract " . ($sale['message'] ?? ''));
        $contracts = $conn->query("SELECT a.financial_purpose, a.contract_discount_amount, a.contract_net_amount,
            a.discount_policy_snapshot, a.recurring_amount, i.total_amount
            FROM student_fee_plan_assignments a JOIN fee_invoices i ON i.fee_assignment_id=a.id AND i.institution_id=a.institution_id
            WHERE a.institution_id={$institutionId} AND a.student_id={$sid}")->fetch_all(MYSQLI_ASSOC);
        $byPurpose = array_column($contracts, null, 'financial_purpose');
        $t = $byPurpose['tuition'] ?? [];
        $net = 24500 - 245 * $rate;
        $regular = round($net / 8, 2);
        $schedule = (new StudentFeePlanService($conn, $institutionId, $sessionId))->buildInstallmentAmounts($net, 8, $regular, $regular);
        provisionalAssert(round(array_sum($schedule), 2) == $net && count($schedule) === 8, "Final payment balances {$rate}% installment schedule");
        provisionalAssert((float)($byPurpose['admission']['total_amount'] ?? 0) === 20000.0
            && (float)($t['contract_discount_amount'] ?? 0) == 245 * $rate
            && (float)($t['contract_net_amount'] ?? 0) == $net
            && (float)($t['total_amount'] ?? 0) == $regular
            && (float)($t['recurring_amount'] ?? 0) == $regular
            && (json_decode($t['discount_policy_snapshot'], true)['payment_condition'] ?? '') === 'installments',
            "{$rate}% applies once to tuition and leaves admission unchanged");
    }
} finally {
    if ($admissionUpdateFailureTrigger !== '') {
        $conn->query("DROP TRIGGER IF EXISTS `{$admissionUpdateFailureTrigger}`");
    }
    if ($auditFailureTrigger !== '') {
        $conn->query("DROP TRIGGER IF EXISTS `{$auditFailureTrigger}`");
    }
    if ($previousSmtpEnabled === null) {
        unset($_ENV['SMTP_ENABLED']);
    } else {
        $_ENV['SMTP_ENABLED'] = $previousSmtpEnabled;
    }
    if ($previousMailConfigLocked === null) {
        unset($_ENV['MAIL_CONFIG_LOCKED']);
    } else {
        $_ENV['MAIL_CONFIG_LOCKED'] = $previousMailConfigLocked;
    }
    MailConfig::bootstrap($conn);
    if ($institutionId > 0) {
        $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_accounts WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM student_admission_status_history WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM student_admission_roll_history WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM student_admission_refunds WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_exemption_assignees WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_exemptions WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM student_admissions WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_payments WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_invoice_items WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM student_fee_plan_assignments WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM admission_form_vouchers WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM email_queue WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM email_logs WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM staff_password_tokens WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM students WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM users WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM roll_number_sequences WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_concession_policies WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_plan_items WHERE plan_id IN (SELECT id FROM fee_plans WHERE institution_id = {$institutionId})");
        $conn->query("DELETE FROM fee_structures WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_heads WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_plans WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_class_sections WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM technologies WHERE dept_id = {$departmentId}");
        $conn->query("DELETE FROM departments WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM global_attendance_settings WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM admin_logs WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM institutions WHERE id = {$institutionId}");
    }
    if ($otherInstitutionId > 0) {
        $conn->query("DELETE FROM email_queue WHERE institution_id = {$otherInstitutionId}");
        $conn->query("DELETE FROM email_logs WHERE institution_id = {$otherInstitutionId}");
        $conn->query("DELETE FROM staff_password_tokens WHERE institution_id = {$otherInstitutionId}");
        $conn->query("DELETE FROM admin_logs WHERE institution_id = {$otherInstitutionId}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$otherInstitutionId}");
        $conn->query("DELETE FROM institutions WHERE id = {$otherInstitutionId}");
    }
}

echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
