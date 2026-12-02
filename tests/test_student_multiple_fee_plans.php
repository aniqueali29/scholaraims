<?php
/**
 * ScholarAIMS - Automated Test Suite: Multiple Fee Package Assignment & Installments
 * 
 * Verifies:
 * 1. Multi-tenant isolation and fail-closed rejection of cross-tenant fee_plan_id.
 * 2. Student registration with multiple fee packages (e.g. Admission Package + Annual Tuition).
 * 3. Persistence of assignment rows in student_fee_plan_assignments.
 * 4. Backward-compatible resolution of primary fee_plan_id on students table.
 * 5. Generation of single invoice for one_time admission package.
 * 6. Gradual installment issuance: only the amount due now is created; each
 *    scheduled run issues one idempotent next obligation.
 * 7. Updating student fee package assignments via updateStudent.
 * 8. Backward compatibility when registering with legacy single fee_plan_id.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/StudentFeePlanService.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';
require_once __DIR__ . '/../includes/FeeCarryForwardService.php';
require_once __DIR__ . '/../includes/FeePaymentOverrideService.php';
require_once __DIR__ . '/../includes/FeePrintService.php';
require_once __DIR__ . '/../includes/BankReconciliationService.php';

echo "=== Running Multiple Fee Package Assignment & Installments Test Suite ===\n\n";

$passCount = 0;
$failCount = 0;
$businessDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');

function assertCondition(bool $condition, string $label): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$label}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$label}\n";
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");

$nameA = "DEV_TEST_MultiPlan_A_{$suffix}";
$emailA = strtolower($nameA) . '@example.invalid';
$instStmt->bind_param('ss', $nameA, $emailA);
$instStmt->execute();
$instIdA = (int)$conn->insert_id;

$nameB = "DEV_TEST_MultiPlan_B_{$suffix}";
$emailB = strtolower($nameB) . '@example.invalid';
$instStmt->bind_param('ss', $nameB, $emailB);
$instStmt->execute();
$instIdB = (int)$conn->insert_id;
$instStmt->close();

assertCondition($instIdA > 0 && $instIdB > 0, "Created isolated test institutions (A: {$instIdA}, B: {$instIdB})");

// Create Academic Sessions
$sessStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
$sessNameA = "SessA-{$suffix}";
$sessStmt->bind_param('iss', $instIdA, $sessNameA, $sessNameA);
$sessStmt->execute();
$sessIdA = (int)$conn->insert_id;

$sessNameB = "SessB-{$suffix}";
$sessStmt->bind_param('iss', $instIdB, $sessNameB, $sessNameB);
$sessStmt->execute();
$sessIdB = (int)$conn->insert_id;
$sessStmt->close();

assertCondition($sessIdA > 0 && $sessIdB > 0, "Created academic sessions for both institutions");

$adminUsername = 'dev_test_multi_' . strtolower($suffix);
$adminPassword = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
$adminName = 'DEV_TEST Multi Plan Admin';
$adminStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, staff_status) VALUES (?, ?, ?, ?, ?, 'admin', 1, 'active')");
$adminStmt->bind_param('issss', $instIdA, $adminName, $emailA, $adminUsername, $adminPassword);
$adminStmt->execute();
$adminUserId = (int)$conn->insert_id;
$adminStmt->close();

$classStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '1st Year', 1, 1, 1)");
$classStmt->bind_param('i', $instIdA);
$classStmt->execute();
$classStmt->close();
$sectionStmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, '1st Year', 'A', 1)");
$sectionStmt->bind_param('i', $instIdA);
$sectionStmt->execute();
$sectionStmt->close();

// Create Fee Packages for Institution A:
// Plan 1: One-time Admission Package (5,000)
$planStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES (?, ?, ?, ?, 1)");
$p1Name = "Admission Fee Package {$suffix}";
$p1Type = "admission";
$p1Amount = 5000.00;
$planStmt->bind_param('issd', $instIdA, $p1Name, $p1Type, $p1Amount);
$planStmt->execute();
$planIdA_Admission = (int)$conn->insert_id;

// Plan 2: Annual Tuition Plan (24,000)
$p2Name = "Annual Tuition Plan {$suffix}";
$p2Type = "regular";
$p2Amount = 24000.00;
$planStmt->bind_param('issd', $instIdA, $p2Name, $p2Type, $p2Amount);
$planStmt->execute();
$planIdA_Tuition = (int)$conn->insert_id;

// Plan 3: Scholarship tuition package (discounted payable package, not additive)
$p3Name = "Half Freeship Tuition Package {$suffix}";
$p3Type = "scholarship";
$p3Amount = 12000.00;
$planStmt->bind_param('issd', $instIdA, $p3Name, $p3Type, $p3Amount);
$planStmt->execute();
$planIdA_Scholarship = (int)$conn->insert_id;

// Plan B: Belonging to Tenant B (Foreign Plan)
$pBName = "Foreign Tenant Plan {$suffix}";
$pBType = "regular";
$pBAmount = 10000.00;
$planStmt->bind_param('issd', $instIdB, $pBName, $pBType, $pBAmount);
$planStmt->execute();
$planIdB_Foreign = (int)$conn->insert_id;
$planStmt->close();

assertCondition($planIdA_Admission > 0 && $planIdA_Tuition > 0 && $planIdB_Foreign > 0, "Created fee packages for testing");

$itemStmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES (?, ?, ?, ?)");
$admissionItem = "Admission Fee";
$sortOne = 1;
$itemStmt->bind_param('isdi', $planIdA_Admission, $admissionItem, $p1Amount, $sortOne);
$itemStmt->execute();

$tuitionItem = "Annual Tuition Fee";
$itemStmt->bind_param('isdi', $planIdA_Tuition, $tuitionItem, $p2Amount, $sortOne);
$itemStmt->execute();

$scholarshipItem = "Half Freeship Tuition Fee";
$itemStmt->bind_param('isdi', $planIdA_Scholarship, $scholarshipItem, $p3Amount, $sortOne);
$itemStmt->execute();
$itemStmt->close();

$createdStudentIds = [];

try {
    $serviceA = new StudentService($conn, $instIdA, $sessIdA);
    $serviceB = new StudentService($conn, $instIdB, $sessIdB);

    // =========================================================================
    // TEST 1: Cross-Tenant Fee Plan Assignment Rejection (Fail-Closed)
    // =========================================================================
    echo "\n--- Test 1: Cross-Tenant Fee Plan Assignment Rejection ---\n";

    $rollCross = "ROLL-CROSS-{$suffix}";
    $resCross = $serviceA->addStudent([
        'roll_no' => $rollCross,
        'name' => 'Cross Tenant Student',
        'fee_plan_assignments' => [
            [
                'fee_plan_id' => $planIdA_Admission,
                'billing_mode' => 'one_time'
            ],
            [
                'fee_plan_id' => $planIdB_Foreign, // Belongs to Tenant B!
                'billing_mode' => 'installments',
                'installment_count' => 8
            ]
        ],
        'enrollment_date' => $businessDate
    ], [], null, false, $emailA);

    assertCondition(($resCross['status'] ?? '') === 'error', "Cross-tenant fee package assignment rejected with error");

    // Ensure no student was inserted
    $chkCross = $conn->prepare("SELECT id FROM students WHERE roll_no = ? AND institution_id = ?");
    $chkCross->bind_param('si', $rollCross, $instIdA);
    $chkCross->execute();
    assertCondition($chkCross->get_result()->num_rows === 0, "No student record created when cross-tenant plan is submitted");
    $chkCross->close();

    // =========================================================================
    // TEST 2: Student Registration with Two Fee Packages (Admission + Tuition)
    // =========================================================================
    echo "\n--- Test 2: Student Registration with Multiple Fee Packages ---\n";

    $rollMulti = "ROLL-MULTI-{$suffix}";
    $studentEmail = "charlie_{$suffix}@example.invalid";
    $firstDueDate = (new DateTimeImmutable('+10 days'))->format('Y-m-d');
    $resMulti = $serviceA->addStudent([
        'roll_no' => $rollMulti,
        'name' => 'Charlie Brown',
        'father_name' => 'David Brown',
        'gender' => 'Male',
        'dob' => '2004-06-15',
        'cnic' => '35201-1234567-1',
        'class_name' => '1st Year',
        'section' => 'A',
        'email' => $studentEmail,
        'phone' => '+923001112233',
        'parent_phone' => '+923004445566',
        'enrollment_date' => '2026-09-15',
        'fee_plan_assignments' => [
            [
                'fee_plan_id' => $planIdA_Admission,
                'billing_mode' => 'one_time',
                'first_due_date' => $firstDueDate
            ],
            [
                'fee_plan_id' => $planIdA_Tuition,
                'billing_mode' => 'installments',
                'installment_count' => 8,
                'first_due_date' => $firstDueDate
            ]
        ]
    ], [], null, false, $emailA);

    assertCondition(($resMulti['status'] ?? '') === 'success', "Student registered successfully with multiple fee packages: " . ($resMulti['message'] ?? ''));

    // Verify student record in database
    $sStmt = $conn->prepare("SELECT id, roll_no, name, fee_plan_id FROM students WHERE roll_no = ? AND institution_id = ?");
    $sStmt->bind_param('si', $rollMulti, $instIdA);
    $sStmt->execute();
    $studentRow = $sStmt->get_result()->fetch_assoc();
    $sStmt->close();

    $studentId = (int)($studentRow['id'] ?? 0);
    $createdStudentIds[] = $studentId;
    assertCondition($studentId > 0, "Student record created with ID: {$studentId}");

    // Backward compatibility assertion: students.fee_plan_id should hold the primary tuition plan
    assertCondition((int)($studentRow['fee_plan_id'] ?? 0) === $planIdA_Tuition, "Backward compatibility: students.fee_plan_id stores primary tuition plan ({$planIdA_Tuition})");

    // Assert assignment rows in student_fee_plan_assignments
    $asgnStmt = $conn->prepare("SELECT id, fee_plan_id, billing_mode, installment_count, first_due_date, status FROM student_fee_plan_assignments WHERE student_id = ? AND institution_id = ? ORDER BY id ASC");
    $asgnStmt->bind_param('ii', $studentId, $instIdA);
    $asgnStmt->execute();
    $assignments = $asgnStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $asgnStmt->close();

    assertCondition(count($assignments) === 2, "Exactly 2 rows persisted in student_fee_plan_assignments");

    $asgnAdmission = null;
    $asgnTuition = null;
    foreach ($assignments as $as) {
        if ((int)$as['fee_plan_id'] === $planIdA_Admission) $asgnAdmission = $as;
        if ((int)$as['fee_plan_id'] === $planIdA_Tuition) $asgnTuition = $as;
    }

    assertCondition($asgnAdmission !== null && $asgnAdmission['billing_mode'] === 'one_time', "Admission assignment saved with billing_mode = 'one_time'");
    assertCondition($asgnTuition !== null && $asgnTuition['billing_mode'] === 'installments' && (int)$asgnTuition['installment_count'] === 8, "Tuition assignment saved with billing_mode = 'installments' and installment_count = 8");

    // =========================================================================
    // TEST 3: Invoices Generation & Installment Verification
    // =========================================================================
    echo "\n--- Test 3: Invoices Generation & Installments Verification ---\n";

    // 1. Admission Invoices: Should be exactly 1 invoice
    $admInvStmt = $conn->prepare("SELECT id, total_amount, installment_group_id, installment_no, installment_count, due_date, consumer_number FROM fee_invoices WHERE student_id = ? AND fee_plan_id = ? AND institution_id = ?");
    $admInvStmt->bind_param('iii', $studentId, $planIdA_Admission, $instIdA);
    $admInvStmt->execute();
    $admInvoices = $admInvStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $admInvStmt->close();

    assertCondition(count($admInvoices) === 1, "Admission invoice is created exactly once (1 invoice)");
    assertCondition((float)($admInvoices[0]['total_amount'] ?? 0) === 5000.00, "Admission invoice total_amount is exactly 5000.00");
    assertCondition((int)($admInvoices[0]['installment_no'] ?? 0) === 1, "Admission invoice is represented as the single current package charge");

    // 2. Tuition installments are issued gradually, not eagerly.
    $tuiInvStmt = $conn->prepare("SELECT id, total_amount, installment_group_id, installment_no, installment_count, due_date, consumer_number FROM fee_invoices WHERE student_id = ? AND fee_plan_id = ? AND institution_id = ? ORDER BY installment_no ASC, id ASC");
    $tuiInvStmt->bind_param('iii', $studentId, $planIdA_Tuition, $instIdA);
    $tuiInvStmt->execute();
    $tuiInvoices = $tuiInvStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $tuiInvStmt->close();

    assertCondition(count($tuiInvoices) === 1, "Only the currently due tuition installment is issued during admission");

    $installmentNos = array_map(fn($inv) => (int)$inv['installment_no'], $tuiInvoices);
    assertCondition($installmentNos === [1], "The initial tuition challan is installment 1/8");

    $allCount8 = true;
    $totalBilledTuition = 0.0;
    foreach ($tuiInvoices as $tInv) {
        if ((int)$tInv['installment_count'] !== 8) $allCount8 = false;
        $totalBilledTuition += (float)$tInv['total_amount'];
    }

    assertCondition($allCount8, "The issued installment preserves installment_count = 8");
    assertCondition(abs($totalBilledTuition - 3000.00) < 0.01, "Initial billed tuition is exactly one eighth of the Rs. 24,000 contract");

    $voucherCodes = array_column(array_merge($admInvoices, $tuiInvoices), 'consumer_number');
    $expectedVoucherCodes = array_map(fn($n) => $rollMulti . '_' . $n, range(1, 2));
    assertCondition($voucherCodes === $expectedVoucherCodes, "Generated voucher numbers follow roll-based sequence: " . implode(', ', $expectedVoucherCodes));

    $scheduleStmt = $conn->prepare("SELECT id, next_installment_no, next_due_date FROM student_fee_plan_assignments WHERE student_id = ? AND fee_plan_id = ? AND institution_id = ? AND status = 'active'");
    $scheduleStmt->bind_param('iii', $studentId, $planIdA_Tuition, $instIdA);
    $scheduleStmt->execute();
    $schedule = $scheduleStmt->get_result()->fetch_assoc() ?: [];
    $scheduleStmt->close();
    assertCondition((int)($schedule['next_installment_no'] ?? 0) === 2 && !empty($schedule['next_due_date']), "Assignment advances to installment 2 after initial issuance");

    $invoiceService = new FeeInvoiceService($conn, $instIdA, $sessIdA);
    $staleScheduleDue = (new DateTimeImmutable($businessDate))->modify('-2 months')->format('Y-m-d');
    $conn->query("UPDATE student_fee_plan_assignments SET next_due_date = '{$staleScheduleDue}' WHERE id = " . (int)$schedule['id'] . " AND institution_id = {$instIdA}");
    $schedule['next_due_date'] = $staleScheduleDue;
    $billingMonth = substr($businessDate, 0, 7);
    $preview = $invoiceService->getScheduledBillingRunPreview($billingMonth, 'All', null, null);
    assertCondition(($preview['status'] ?? '') === 'success' && ($preview['count'] ?? 0) === 1, "Scheduled preview finds exactly the next due installment");
    $scheduledCsv = $invoiceService->buildScheduledBillingPreviewCsv($billingMonth, 'All', null, null, 'monthly_installments', null, (string)($preview['preview_key'] ?? ''), $nameA);
    assertCondition(($scheduledCsv['status'] ?? '') === 'success' && str_contains((string)($scheduledCsv['content'] ?? ''), $rollMulti), "Scheduled preview CSV contains the reviewed student and roll number");
    $studentScopedPreview = $invoiceService->getScheduledBillingRunPreview($billingMonth, 'All', null, null, 'monthly_installments', $studentId);
    assertCondition(($studentScopedPreview['status'] ?? '') === 'success' && ($studentScopedPreview['count'] ?? 0) === 1, "Student action preview is restricted to its selected student");
    $foreignStudentPreview = $invoiceService->getScheduledBillingRunPreview($billingMonth, 'All', null, null, 'monthly_installments', 2147483647);
    assertCondition(($foreignStudentPreview['status'] ?? '') === 'success' && ($foreignStudentPreview['count'] ?? -1) === 0, "Student action preview fails closed when the student is outside the tenant");
    $missingPreviewKey = $invoiceService->issueScheduledBillingRun($billingMonth, 'All', null, null, $adminUserId, $emailA, ['institution_name' => $nameA], null, false, false, '');
    assertCondition(($missingPreviewKey['status'] ?? '') === 'error', "Scheduled issuance fails closed without the exact preview fingerprint");
    $emptyScheduledSelection = $invoiceService->issueScheduledBillingRun($billingMonth, 'All', null, null, $adminUserId, $emailA, ['institution_name' => $nameA], null, false, false, (string)($preview['preview_key'] ?? ''), 'monthly_installments', null, []);
    assertCondition(($emptyScheduledSelection['status'] ?? '') === 'error', 'Scheduled issuance requires at least one explicitly selected arrangement');

    $concurrentConn = new mysqli($servername, $username, $password, $dbname);
    $concurrentConn->set_charset('utf8mb4');
    $concurrentConn->query("SET time_zone = '+05:00'");
    $concurrentConn->query('SET SESSION innodb_lock_wait_timeout = 1');
    $conn->begin_transaction();
    $lockedAssignmentId = (int)$schedule['id'];
    $lockAssignment = $conn->prepare('SELECT id FROM student_fee_plan_assignments WHERE id = ? AND institution_id = ? FOR UPDATE');
    $lockAssignment->bind_param('ii', $lockedAssignmentId, $instIdA);
    $lockAssignment->execute();
    $lockAssignment->get_result()->fetch_assoc();
    $lockAssignment->close();
    $concurrentRun = (new FeeInvoiceService($concurrentConn, $instIdA, $sessIdA))->issueScheduledBillingRun(
        $billingMonth,
        'All',
        null,
        null,
        $adminUserId,
        $emailA,
        ['institution_name' => $nameA],
        null,
        false,
        false,
        (string)($preview['preview_key'] ?? '')
    );
    $conn->rollback();
    $concurrentConn->close();
    assertCondition(($concurrentRun['status'] ?? '') === 'error', 'A concurrent scheduled issue attempt waits on the assignment lock and fails closed');
    $concurrentInvoiceCount = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE institution_id = {$instIdA} AND student_id = {$studentId} AND fee_plan_id = {$planIdA_Tuition}")->fetch_row()[0];
    assertCondition($concurrentInvoiceCount === 1, 'Timed-out concurrent issuance creates no duplicate challan');

    $auditFailureTrigger = 'dev_test_sched_audit_' . strtolower($suffix);
    $conn->query("DROP TRIGGER IF EXISTS `{$auditFailureTrigger}`");
    $triggerCreated = $conn->query("CREATE TRIGGER `{$auditFailureTrigger}` BEFORE INSERT ON audit_events FOR EACH ROW
        BEGIN
            IF NEW.institution_id = {$instIdA} AND NEW.action_code = 'SCHEDULED_BILLING_RUN_ISSUED' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DEV_TEST forced scheduled billing audit failure';
            END IF;
        END");
    assertCondition($triggerCreated === true, 'Controlled scheduled-billing audit failure trigger is installed');
    $auditFailureRun = $invoiceService->issueScheduledBillingRun($billingMonth, 'All', null, null, $adminUserId, $emailA, ['institution_name' => $nameA], null, false, false, (string)($preview['preview_key'] ?? ''));
    $conn->query("DROP TRIGGER IF EXISTS `{$auditFailureTrigger}`");
    assertCondition(($auditFailureRun['status'] ?? '') === 'error', 'Scheduled issuance fails when its canonical audit write fails');
    $afterAuditFailure = $conn->query("SELECT next_installment_no FROM student_fee_plan_assignments WHERE id = {$lockedAssignmentId} AND institution_id = {$instIdA}")->fetch_assoc();
    $afterAuditFailureInvoices = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE institution_id = {$instIdA} AND student_id = {$studentId} AND fee_plan_id = {$planIdA_Tuition}")->fetch_row()[0];
    assertCondition($afterAuditFailureInvoices === 1 && (int)($afterAuditFailure['next_installment_no'] ?? 0) === 2, 'Audit failure rolls back both the challan and schedule pointer');

    $selectedScheduledAssignmentId = (int)($preview['rows'][0]['assignment_id'] ?? 0);
    $run = $invoiceService->issueScheduledBillingRun($billingMonth, 'All', null, null, $adminUserId, $emailA, ['institution_name' => $nameA], null, false, false, (string)($preview['preview_key'] ?? ''), 'monthly_installments', null, [$selectedScheduledAssignmentId]);
    assertCondition(($run['status'] ?? '') === 'success' && ($run['count'] ?? 0) === 1, "Scheduled run issues exactly one next installment");
    $advancedSchedule = $conn->query("SELECT next_installment_no, next_due_date FROM student_fee_plan_assignments WHERE id = " . (int)$schedule['id'] . " AND institution_id = {$instIdA}")->fetch_assoc();
    $expectedNextMonth = (new DateTimeImmutable($billingMonth . '-01'))->modify('+1 month')->format('Y-m');
    assertCondition(
        (int)($advancedSchedule['next_installment_no'] ?? 0) === 3
            && substr((string)($advancedSchedule['next_due_date'] ?? ''), 0, 7) === $expectedNextMonth,
        'One-current-charge issuance advances an overdue schedule into the next billing month'
    );
    $staleRun = $invoiceService->issueScheduledBillingRun($billingMonth, 'All', null, null, $adminUserId, $emailA, ['institution_name' => $nameA], null, false, false, (string)($preview['preview_key'] ?? ''));
    assertCondition(($staleRun['status'] ?? '') === 'error', "Scheduled issuance rejects a fingerprint after the candidate state changes");
    $retryPreview = $invoiceService->getScheduledBillingRunPreview($billingMonth, 'All', null, null);
    $retry = $invoiceService->issueScheduledBillingRun($billingMonth, 'All', null, null, $adminUserId, $emailA, ['institution_name' => $nameA], null, false, false, (string)($retryPreview['preview_key'] ?? ''));
    assertCondition(($retry['status'] ?? '') === 'success' && ($retry['count'] ?? -1) === 0, "Retrying the same billing month is idempotent");

    $issuedStmt = $conn->prepare("SELECT id, token, installment_no, installment_count, total_amount FROM fee_invoices WHERE student_id = ? AND fee_plan_id = ? AND institution_id = ? ORDER BY installment_no, id");
    $issuedStmt->bind_param('iii', $studentId, $planIdA_Tuition, $instIdA);
    $issuedStmt->execute();
    $issuedTuition = $issuedStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $issuedStmt->close();
    assertCondition(array_map(fn($row) => (int)$row['installment_no'], $issuedTuition) === [1, 2], "Gradual billing persists installments 1 and 2 only");
    assertCondition(abs(array_sum(array_map(fn($row) => (float)$row['total_amount'], $issuedTuition)) - 6000.00) < 0.01, "Two issued installments conserve the expected Rs. 6,000 subtotal");

    $firstInstallmentId = (int)$issuedTuition[0]['id'];
    $carryInvoice = $conn->query("SELECT * FROM fee_invoices WHERE institution_id = {$instIdA} AND student_id = {$studentId} AND fee_plan_id = {$planIdA_Tuition} AND installment_no = 2 ORDER BY id DESC LIMIT 1")->fetch_assoc();
    $conn->begin_transaction();
    $admissionCarryId = (int)($conn->query("SELECT id FROM fee_invoices WHERE institution_id = {$instIdA} AND student_id = {$studentId} AND fee_plan_id = {$planIdA_Admission} ORDER BY id LIMIT 1")->fetch_row()[0] ?? 0);
    $conn->query("UPDATE fee_invoices SET paid_amount=1000.00,status='partial' WHERE id={$admissionCarryId} AND institution_id={$instIdA}");
    $crossPackageCarry = FeeCarryForwardService::priorOpen($conn, $instIdA, $carryInvoice ?: []);
    assertCondition(count($crossPackageCarry) === 2 && abs(array_sum(array_column($crossPackageCarry, 'balance_amount')) - 7000.00) < 0.01,
        'A later tuition voucher carries both the earlier tuition balance and the admission-package balance');
    $crossPackageOverview = $invoiceService->getInvoicesOverview(['q_inv' => $rollMulti, 'f_sess' => (string)$sessIdA, 'f_status' => 'all', 'f_type' => 'all'], 1, 25);
    $crossPackageChildren = $crossPackageOverview['invoices'][0]['invoice_children'] ?? [];
    $overviewCarry = current(array_filter($crossPackageChildren, static fn(array $row): bool => (int)$row['id'] === (int)$carryInvoice['id'])) ?: [];
    assertCondition(abs((float)($overviewCarry['carried_balance'] ?? 0) - 7000.00) < 0.01
        && abs((float)($overviewCarry['payable_with_carry'] ?? 0) - 10000.00) < 0.01,
        'Invoice overview payable-together total includes every earlier open package invoice');
    $conn->rollback();

    $conn->begin_transaction();
    $firstInstallmentId = (int)$issuedTuition[0]['id'];
    $conn->query("UPDATE fee_invoices SET paid_amount = 1000.00, status = 'partial' WHERE id = {$firstInstallmentId} AND institution_id = {$instIdA}");
    $partialSinglePrint = (new FeePrintService($conn, $instIdA))->getPrintChallanData((string)$issuedTuition[0]['token'], null, false, ['id' => $instIdA]);
    $partialBulkPrint = FeePrintService::getBulkVoucherData($conn, $instIdA, [(string)$issuedTuition[0]['token']], ['id' => $instIdA]);
    assertCondition(abs((float)($partialSinglePrint['data']['print_payable_amount'] ?? -1) - 2000.00) < 0.01,
        'Individual print shows only the Rs. 2,000 balance of a partially paid Rs. 3,000 invoice');
    assertCondition(abs((float)($partialBulkPrint[0]['print_payable_amount'] ?? -1) - 2000.00) < 0.01,
        'Bulk print shows only the Rs. 2,000 balance of a partially paid Rs. 3,000 invoice');
    $conn->rollback();

    $carried = FeeCarryForwardService::priorOpen($conn, $instIdA, $carryInvoice ?: []);
    assertCondition(count($carried) === 2 && abs(array_sum(array_column($carried, 'balance_amount')) - 8000.00) < 0.01,
        'New monthly voucher carries all earlier open package balances without creating a duplicate charge');
    $singlePrint = (new FeePrintService($conn, $instIdA))->getPrintChallanData((string)$carryInvoice['token'], null, false, ['id' => $instIdA]);
    assertCondition(abs((float)($singlePrint['data']['print_payable_amount'] ?? 0) - 11000.00) < 0.01,
        'New monthly printable challan shows the full Rs. 11,000 package-wide payable balance');
    $bulkPrint = FeePrintService::getBulkVoucherData($conn, $instIdA, [(string)$carryInvoice['token']], ['id' => $instIdA]);
    assertCondition(abs((float)($bulkPrint[0]['print_payable_amount'] ?? 0) - 11000.00) < 0.01,
        'Bulk print shows the same carried balance as individual print');
    $conn->begin_transaction();
    $conn->query("UPDATE fee_invoices SET paid_amount=total_amount,status='paid' WHERE id=" . (int)$carryInvoice['id'] . " AND institution_id={$instIdA}");
    $paidCurrentPrint = (new FeePrintService($conn, $instIdA))->getPrintChallanData((string)$carryInvoice['token'], null, false, ['id' => $instIdA]);
    assertCondition(abs((float)($paidCurrentPrint['data']['print_payable_amount'] ?? 0) - 8000.00) < 0.01,
        'A paid current installment is not stamped as settled while earlier package balances remain payable');
    $conn->rollback();
    $conn->begin_transaction();
    $conn->query("UPDATE fee_invoices SET paid_amount = 1000, status = 'partial' WHERE id = {$firstInstallmentId} AND institution_id = {$instIdA}");
    $partialCarry = FeeCarryForwardService::priorOpen($conn, $instIdA, $carryInvoice);
    assertCondition(abs(array_sum(array_column($partialCarry, 'balance_amount')) - 7000.00) < 0.01,
        'Partial prior payment reduces only the affected earlier package balance');
    $conn->rollback();
    assertCondition(FeeCarryForwardService::priorOpen($conn, $instIdB, $carryInvoice) === [],
        'Foreign institution cannot read a carried installment');
    $bankCarry = (new BankReconciliationService($conn, $instIdA, $sessIdA))->stageManual([
        'reference' => (string)$carryInvoice['consumer_number'],
        'amount' => '11000.00',
        'date' => $businessDate,
        'notes' => 'DEV_TEST combined monthly installment',
    ], $adminUserId, $emailA, 'DEV_TEST_BANK');
    $bankCarryBatch = (int)($bankCarry['batch_id'] ?? 0);
    $bankCarryRows = $bankCarryBatch > 0
        ? (new BankReconciliationService($conn, $instIdA, $sessIdA))->getRows($bankCarryBatch) : [];
    assertCondition(($bankCarryRows[0]['match_status'] ?? '') === 'matched',
        'Bank statement recognizes the combined monthly voucher amount');
    $conn->query("UPDATE fee_invoices SET challan_sequence_no = NULL WHERE id = " . (int)$carryInvoice['id'] . " AND institution_id = {$instIdA}");
    $unsafeInternalId = (new BankReconciliationService($conn, $instIdA, $sessIdA))->stageManual([
        'reference' => (string)$carryInvoice['id'],
        'amount' => '100.00',
        'date' => $businessDate,
        'notes' => 'DEV_TEST internal database IDs are not payment references',
    ], $adminUserId, $emailA, 'DEV_TEST_BANK');
    $unsafeInternalIdBatch = (int)($unsafeInternalId['batch_id'] ?? 0);
    $unsafeInternalIdRows = $unsafeInternalIdBatch > 0
        ? (new BankReconciliationService($conn, $instIdA, $sessIdA))->getRows($unsafeInternalIdBatch) : [];
    $unsafeInternalIdRow = $unsafeInternalIdRows[array_key_last($unsafeInternalIdRows)] ?? [];
    assertCondition(($unsafeInternalIdRow['match_status'] ?? '') === 'unmatched',
        'An internal invoice database ID is never accepted as a bank payment reference');
    $carryAuthorization = (new FeePaymentOverrideService($conn, $instIdA))->authorize((int)$carryInvoice['id'], $adminUserId, 11000.00, '', 'cash');
    assertCondition(($carryAuthorization['authorization_source'] ?? '') === 'scheduled_carry_forward',
        'Collecting the exact combined balance needs no exceptional-payment OTP');
    $conn->begin_transaction();
    $carryPayment = (new FeePaymentService($conn, $instIdA, $sessIdA))->recordPayment(
        (int)$carryInvoice['id'], 9500.00, 'cash', $adminUserId, $emailA,
        ['id' => $instIdA, 'institution_name' => $nameA], $businessDate, null, false,
        null, null, [], ['outer_transaction' => true]
    );
    assertCondition(($carryPayment['status'] ?? '') === 'success'
        && (int)($carryPayment['allocations'][0]['invoice_id'] ?? 0) === $admissionCarryId
        && abs((float)($carryPayment['allocations'][0]['amount'] ?? 0) - 5000.00) < 0.01
        && (int)($carryPayment['allocations'][1]['invoice_id'] ?? 0) === $firstInstallmentId
        && abs((float)($carryPayment['allocations'][1]['amount'] ?? 0) - 3000.00) < 0.01
        && (int)($carryPayment['allocations'][2]['invoice_id'] ?? 0) === (int)$carryInvoice['id']
        && abs((float)($carryPayment['allocations'][2]['amount'] ?? 0) - 1500.00) < 0.01,
        'One combined collection settles earlier package invoices first, then the new month: ' . ($carryPayment['message'] ?? ''));
    $conn->rollback();

    $conn->begin_transaction();
    $carryRequest = ['outer_transaction' => true, 'idempotency_key' => 'DEV_TEST_CARRY_' . $suffix];
    $priorOnlyPayment = (new FeePaymentService($conn, $instIdA, $sessIdA))->recordPayment(
        (int)$carryInvoice['id'], 1000.00, 'cash', $adminUserId, $emailA,
        ['id' => $instIdA, 'institution_name' => $nameA], $businessDate, null, false,
        null, null, [], $carryRequest
    );
    $priorOnlyReplay = (new FeePaymentService($conn, $instIdA, $sessIdA))->recordPayment(
        (int)$carryInvoice['id'], 1000.00, 'cash', $adminUserId, $emailA,
        ['id' => $instIdA, 'institution_name' => $nameA], $businessDate, null, false,
        null, null, [], $carryRequest
    );
    assertCondition(($priorOnlyPayment['status'] ?? '') === 'success'
        && (int)($priorOnlyPayment['allocations'][0]['invoice_id'] ?? 0) === $admissionCarryId
        && !empty($priorOnlyReplay['idempotent_replay'])
        && ($priorOnlyPayment['payment_id'] ?? 0) === ($priorOnlyReplay['payment_id'] ?? -1),
        'A payment wholly allocated to the old month replays safely without a duplicate receipt');
    $conn->rollback();


    $conn->query("UPDATE student_fee_plan_assignments
        SET installment_count = 7, first_installment_amount = 6000.00, recurring_amount = 3000.00
        WHERE id = " . (int)$schedule['id'] . " AND institution_id = {$instIdA}");
    $unchangedAssignments = array_map(static fn(array $assignment): array => [
        'fee_plan_id' => (int)$assignment['fee_plan_id'],
        'billing_mode' => (string)$assignment['billing_mode'],
        'installment_count' => $assignment['installment_count'],
        'first_installment_amount' => $assignment['first_installment_amount'],
        'recurring_amount' => $assignment['recurring_amount'],
        'interval_months' => $assignment['interval_months'],
        'first_due_date' => $assignment['first_due_date'],
        'next_due_date' => $assignment['next_due_date'],
        'promise_due_date' => $assignment['promise_due_date'],
        'arrangement_notes' => $assignment['arrangement_notes'],
        'discount_policy_id' => $assignment['discount_policy_id'],
    ], $serviceA->getStudentFeePlanAssignments($studentId));
    $profileEdit = $serviceA->updateStudent([
        'student_id' => $studentId,
        'roll_no' => $rollMulti,
        'name' => 'Charlie Brown Profile Edit',
        'email' => $studentEmail,
        'session_id' => $sessIdA,
        'class_name' => '1st Year',
        'section' => 'A',
        'shift' => 'Morning',
        'enrollment_date' => '2026-09-15',
        'fee_plan_assignments' => $unchangedAssignments,
    ], [], null, false, $emailA);
    assertCondition(
        ($profileEdit['status'] ?? '') === 'success',
        'Profile edit preserves an unchanged custom invoice-backed installment contract: ' . ($profileEdit['message'] ?? '')
    );
    $conn->query("UPDATE student_fee_plan_assignments
        SET installment_count = 8, first_installment_amount = 3000.00, recurring_amount = 3000.00
        WHERE id = " . (int)$schedule['id'] . " AND institution_id = {$instIdA}");

    $conn->query("INSERT INTO global_attendance_settings
        (institution_id, billing_cycle_start_month, billing_final_settlement_month, billing_final_settlement_enabled, billing_catch_up_policy)
        VALUES ({$instIdA}, 1, 12, 1, 'one_current_charge')
        ON DUPLICATE KEY UPDATE billing_cycle_start_month = 1, billing_final_settlement_month = 12,
            billing_final_settlement_enabled = 1, billing_catch_up_policy = 'one_current_charge'");
    $financeSettingsCache = new ReflectionProperty(FeeSettingsService::class, 'financeSettingsCache');
    $financeSettingsCache->setAccessible(true);
    $financeSettingsCache->setValue(null, []);
    $catchUpSchedule = $conn->query("SELECT next_due_date FROM student_fee_plan_assignments WHERE id = " . (int)$schedule['id'])->fetch_assoc();
    $catchUpMonth = (new DateTimeImmutable((string)$catchUpSchedule['next_due_date']))->modify('+2 months')->format('Y-m');
    $oneCurrentPreview = $invoiceService->getScheduledBillingRunPreview($catchUpMonth, 'All', null, null, 'monthly_installments', $studentId);
    assertCondition(abs((float)($oneCurrentPreview['total'] ?? 0) - 3000.00) < 0.01, 'One-current-charge policy previews only the next Rs. 3,000 installment');
    $conn->query("UPDATE global_attendance_settings SET billing_catch_up_policy = 'all_due_charges' WHERE institution_id = {$instIdA}");
    $financeSettingsCache->setValue(null, []);
    $allDuePreview = $invoiceService->getScheduledBillingRunPreview($catchUpMonth, 'All', null, null, 'monthly_installments', $studentId);
    assertCondition(abs((float)($allDuePreview['total'] ?? 0) - 9000.00) < 0.01 && (int)($allDuePreview['rows'][0]['advance_count'] ?? 0) === 3, 'All-due-charges policy previews every missed installment through the selected month');
    $conn->query("UPDATE global_attendance_settings SET billing_cycle_start_month = 7, billing_final_settlement_month = 4,
        billing_final_settlement_enabled = 1, billing_catch_up_policy = 'one_current_charge' WHERE institution_id = {$instIdA}");
    $financeSettingsCache->setValue(null, []);

    $promiseOnlyPreview = $invoiceService->getScheduledBillingRunPreview($billingMonth, 'All', null, null, 'promised_balances');
    assertCondition(($promiseOnlyPreview['status'] ?? '') === 'success' && ($promiseOnlyPreview['count'] ?? -1) === 0, "Promised-balance run excludes monthly installment contracts");
    $invalidRunType = $invoiceService->getScheduledBillingRunPreview($billingMonth, 'All', null, null, 'unknown');
    assertCondition(($invalidRunType['status'] ?? '') === 'error', "Scheduled billing rejects an unknown run type");
    $billingYear = (int)substr($billingMonth, 0, 4);
    $finalBillingMonth = sprintf('%04d-04', ((int)substr($billingMonth, 5, 2)) > 4 ? $billingYear + 1 : $billingYear);
    $sessionStartYear = (int)substr($finalBillingMonth, 0, 4) - 1;
    $conn->query("UPDATE academic_sessions SET start_date = '{$sessionStartYear}-07-01', end_date = '" . ($sessionStartYear + 1) . "-06-30' WHERE id = {$sessIdA} AND institution_id = {$instIdA}");
    $settlementPreview = $invoiceService->getScheduledBillingRunPreview('', 'All', null, null, 'final_settlement');
    assertCondition(($settlementPreview['month'] ?? '') === $finalBillingMonth, 'Final settlement derives its billing month and year from Finance Settings and the active academic session');
    assertCondition(($settlementPreview['status'] ?? '') === 'success' && ($settlementPreview['count'] ?? 0) === 1, "Configured closing month exposes the remaining installment contract for settlement");
    assertCondition(abs((float)($settlementPreview['total'] ?? 0) - 18000.00) < 0.01, "Final settlement previews only the unbilled Rs. 18,000 component");
    assertCondition(abs((float)($settlementPreview['rows'][0]['existing_open_amount'] ?? 0) - 6000.00) < 0.01, "Final settlement separately reports the Rs. 6,000 already-issued open amount");
    assertCondition(abs((float)($settlementPreview['account_outstanding_total'] ?? 0) - 24000.00) < 0.01, "Final settlement account total reconciles open plus unbilled without duplicate invoicing");
    assertCondition((int)($settlementPreview['existing_open_count'] ?? 0) === 1 && abs((float)($settlementPreview['existing_open_total'] ?? 0) - 6000.00) < 0.01, 'Final settlement reports already-issued unpaid challans separately');
    assertCondition((int)($settlementPreview['covered_student_count'] ?? 0) === 1, 'Final settlement reports each covered student once when open and unbilled balances coexist');
    $conn->query("UPDATE student_fee_plan_assignments SET billing_mode = 'one_time' WHERE id = " . (int)$schedule['id'] . " AND institution_id = {$instIdA}");
    $oneTimeSettlementPreview = $invoiceService->getScheduledBillingRunPreview($finalBillingMonth, 'All', null, null, 'final_settlement', $studentId);
    assertCondition(($oneTimeSettlementPreview['status'] ?? '') === 'success' && ($oneTimeSettlementPreview['count'] ?? 0) === 1 && abs((float)($oneTimeSettlementPreview['total'] ?? 0) - 18000.00) < 0.01, 'Closing-month settlement includes an active one-time contract with an unbilled balance');
    $conn->query("UPDATE student_fee_plan_assignments SET billing_mode = 'installments' WHERE id = " . (int)$schedule['id'] . " AND institution_id = {$instIdA}");
    $invoiceServiceSource = file_get_contents(__DIR__ . '/../includes/FeeInvoiceService.php');
    assertCondition(!str_contains($invoiceServiceSource, 'LIMIT 2000'), "Scheduled billing has no silent 2,000-candidate cap");

    // =========================================================================
    // TEST 4: Student Update Fee Plan Assignments
    // =========================================================================
    echo "\n--- Test 4: Updating Fee Plan Assignments ---\n";

    $updateRes = $serviceA->updateStudent([
        'student_id' => $studentId,
        'roll_no' => $rollMulti,
        'name' => 'Charlie Brown Updated',
        'email' => "charlie_{$suffix}@example.invalid",
        'fee_plan_assignments' => [
            [
                'fee_plan_id' => $planIdA_Tuition,
                'billing_mode' => 'annual'
            ]
        ]
    ], [], null, false, $emailA);

    assertCondition(($updateRes['status'] ?? '') === 'error', "Issued financial contracts cannot be silently replaced from Edit Student");

    $updAsgn = $serviceA->getStudentFeePlanAssignments($studentId);
    assertCondition(count($updAsgn) === 2, "Rejected edit preserves both active package assignments");

    // =========================================================================
    // TEST 5: Backward Compatibility with Legacy Single fee_plan_id
    // =========================================================================
    echo "\n--- Test 5: Backward Compatibility (Single fee_plan_id) ---\n";

    $rollLegacy = "ROLL-LEGACY-{$suffix}";
    $resLegacy = $serviceA->addStudent([
        'roll_no' => $rollLegacy,
        'name' => 'Legacy Student',
        'fee_plan_id' => $planIdA_Admission, // Legacy single parameter
        'enrollment_date' => $businessDate
    ], [], null, false, $emailA);

    assertCondition(($resLegacy['status'] ?? '') === 'success', "Legacy single fee_plan_id registration succeeds");

    $legStmt = $conn->prepare("SELECT id, fee_plan_id FROM students WHERE roll_no = ? AND institution_id = ?");
    $legStmt->bind_param('si', $rollLegacy, $instIdA);
    $legStmt->execute();
    $legRow = $legStmt->get_result()->fetch_assoc();
    $legStmt->close();

    $legacyStudentId = (int)($legRow['id'] ?? 0);
    $createdStudentIds[] = $legacyStudentId;
    assertCondition((int)($legRow['fee_plan_id'] ?? 0) === $planIdA_Admission, "Legacy student has fee_plan_id persisted");

    $legAsgn = $serviceA->getStudentFeePlanAssignments($legacyStudentId);
    assertCondition(count($legAsgn) === 1 && (int)$legAsgn[0]['fee_plan_id'] === $planIdA_Admission, "Legacy student automatically receives assignment row");

    // =========================================================================
    // TEST 6: Fail-Closed Rollback on Invoice Creation / Split Failure
    // =========================================================================
    echo "\n--- Test 6: Fail-Closed Rollback on Split/Invoice Failure ---\n";

    $rollFail = "FAIL-ROLL-{$suffix}";
    // Provide an invalid installment count (e.g. 99, which exceeds max 14 allowed by splitInvoice)
    $resFail = $serviceA->addStudent([
        'roll_no' => $rollFail,
        'name' => 'Fail Closed Student',
        'fee_plan_assignments' => [
            [
                'fee_plan_id' => $planIdA_Tuition,
                'billing_mode' => 'installments',
                'installment_count' => 99, // Invalid: exceeds 14
                'first_due_date' => $businessDate
            ]
        ]
    ], [], null, false, $emailA);

    assertCondition(($resFail['status'] ?? '') === 'error', "Registration fails when installment split fails: " . ($resFail['message'] ?? ''));

    // Assert student was rolled back and does not exist
    $chkStudent = $conn->prepare("SELECT COUNT(*) AS total FROM students WHERE roll_no = ? AND institution_id = ?");
    $chkStudent->bind_param('si', $rollFail, $instIdA);
    $chkStudent->execute();
    $totalStudents = (int)$chkStudent->get_result()->fetch_assoc()['total'];
    $chkStudent->close();
    assertCondition($totalStudents === 0, "Fail-closed guarantee: student row rolled back (count = 0)");

    // Assert user account was rolled back and does not exist
    $chkUser = $conn->prepare("SELECT COUNT(*) AS total FROM users WHERE institution_id = ? AND username LIKE ?");
    $userPattern = '%' . strtolower(str_replace('-', '', $rollFail)) . '%';
    $chkUser->bind_param('is', $instIdA, $userPattern);
    $chkUser->execute();
    $totalUsers = (int)$chkUser->get_result()->fetch_assoc()['total'];
    $chkUser->close();
    assertCondition($totalUsers === 0, "Fail-closed guarantee: user account rolled back (count = 0)");

    // Assert no orphan assignment rows exist
    $chkAsgn = $conn->prepare("SELECT COUNT(*) AS total FROM student_fee_plan_assignments WHERE institution_id = ? AND student_id NOT IN (SELECT id FROM students WHERE institution_id = ?)");
    $chkAsgn->bind_param('ii', $instIdA, $instIdA);
    $chkAsgn->execute();
    $orphanAsgn = (int)$chkAsgn->get_result()->fetch_assoc()['total'];
    $chkAsgn->close();
    assertCondition($orphanAsgn === 0, "Fail-closed guarantee: no orphan fee package assignments created");

    // =========================================================================
    // TEST 7: Fail-Closed Consistency on Edit Student Failure
    // =========================================================================
    echo "\n--- Test 7: Fail-Closed Consistency on Edit Student Failure ---\n";

    // Attempt to update with a cross-tenant fee package
    $resBadUpdate = $serviceA->updateStudent([
        'student_id' => $studentId,
        'roll_no' => $rollMulti,
        'name' => 'Charlie Should Not Update',
        'fee_plan_assignments' => [
            [
                'fee_plan_id' => $planIdB_Foreign, // Foreign plan
                'billing_mode' => 'annual'
            ]
        ]
    ], [], null, false, $emailA);

    assertCondition(($resBadUpdate['status'] ?? '') === 'error', "Edit student rejects foreign fee plan: " . ($resBadUpdate['message'] ?? ''));

    // Verify existing assignments remain intact and active
    $preservedAsgn = $serviceA->getStudentFeePlanAssignments($studentId);
    assertCondition(
        count($preservedAsgn) === 2,
        "Existing active assignments preserved intact after rejected edit"
    );

    // =========================================================================
    // TEST 8: Rejection of Duplicate Fee Packages in Registration Payload (P2)
    // =========================================================================
    echo "\n--- Test 8: Rejection of Duplicate Fee Packages in Registration Payload ---\n";

    $rollDup = "ROLL-DUP-{$suffix}";
    $resDup = $serviceA->addStudent([
        'roll_no' => $rollDup,
        'name' => 'Duplicate Plan Student',
        'enrollment_date' => $businessDate,
        'fee_plan_assignments' => [
            [
                'fee_plan_id' => $planIdA_Tuition,
                'billing_mode' => 'annual'
            ],
            [
                'fee_plan_id' => $planIdA_Tuition, // Duplicate
                'billing_mode' => 'installments',
                'installment_count' => 4
            ]
        ]
    ], [], null, false, $emailA);

    assertCondition(($resDup['status'] ?? '') === 'error', "Registration rejects duplicate fee package rows: " . ($resDup['message'] ?? ''));
    assertCondition(str_contains(strtolower($resDup['message'] ?? ''), 'duplicate'), "Error message mentions duplicate fee package assignment");

    // Assert student was not created
    $chkDupStd = $conn->prepare("SELECT COUNT(*) AS total FROM students WHERE roll_no = ? AND institution_id = ?");
    $chkDupStd->bind_param('si', $rollDup, $instIdA);
    $chkDupStd->execute();
    $dupStdCount = (int)$chkDupStd->get_result()->fetch_assoc()['total'];
    $chkDupStd->close();
    assertCondition($dupStdCount === 0, "No student created when duplicate fee packages are submitted");

    // =========================================================================
    // TEST 9: Rejection of Duplicate Fee Packages in Edit Student Payload (P2)
    // =========================================================================
    echo "\n--- Test 9: Rejection of Duplicate Fee Packages in Edit Student Payload ---\n";

    $resDupEdit = $serviceA->updateStudent([
        'student_id' => $studentId,
        'roll_no' => $rollMulti,
        'name' => 'Charlie Dup Edit',
        'fee_plan_assignments' => [
            ['fee_plan_id' => $planIdA_Tuition, 'billing_mode' => 'annual'],
            ['fee_plan_id' => $planIdA_Tuition, 'billing_mode' => 'annual']
        ]
    ], [], null, false, $emailA);

    assertCondition(($resDupEdit['status'] ?? '') === 'error', "Edit student rejects duplicate fee package rows: " . ($resDupEdit['message'] ?? ''));

    // =========================================================================
    // TEST 10: Rejection of Multiple Recurring Academic Packages
    // =========================================================================
    echo "\n--- Test 10: Rejection of Multiple Recurring Academic Packages ---\n";

    $rollScholarConflict = "SCH-CON-{$suffix}";
    $resScholarConflict = $serviceA->addStudent([
        'roll_no' => $rollScholarConflict,
        'name' => 'Scholarship Conflict Student',
        'enrollment_date' => $businessDate,
        'fee_plan_assignments' => [
            ['fee_plan_id' => $planIdA_Tuition, 'billing_mode' => 'installments', 'installment_count' => 8],
            ['fee_plan_id' => $planIdA_Scholarship, 'billing_mode' => 'installments', 'installment_count' => 8]
        ]
    ], [], null, false, $emailA);

    assertCondition(($resScholarConflict['status'] ?? '') === 'error', "Registration rejects regular tuition plus scholarship package: " . ($resScholarConflict['message'] ?? ''));
    assertCondition(str_contains(strtolower($resScholarConflict['message'] ?? ''), 'tuition/scholarship'), "Error message explains the tuition/scholarship package conflict");

    $chkScholarConflict = $conn->prepare("SELECT COUNT(*) AS total FROM students WHERE roll_no = ? AND institution_id = ?");
    $chkScholarConflict->bind_param('si', $rollScholarConflict, $instIdA);
    $chkScholarConflict->execute();
    $scholarConflictCount = (int)$chkScholarConflict->get_result()->fetch_assoc()['total'];
    $chkScholarConflict->close();
    assertCondition($scholarConflictCount === 0, "No student created when regular tuition and scholarship package are both submitted");

    // =========================================================================
    // TEST 11: Backend Active Duplicate Prevention in FeePlanService (P2)
    // =========================================================================
    echo "\n--- Test 11: Backend Active Duplicate Prevention in FeePlanService ---\n";

    $feePlanServiceTest = new StudentFeePlanService($conn, $instIdA, $sessIdA);
    $dupActiveRes = $feePlanServiceTest->saveAssignmentsAndGenerateInvoices(
        $studentId,
        [['fee_plan_id' => $planIdA_Tuition, 'billing_mode' => 'annual']],
        $emailA,
        ['institution_name' => 'Test Inst A']
    );
    assertCondition(($dupActiveRes['status'] ?? '') === 'error', "saveAssignmentsAndGenerateInvoices prevents active duplicate collision: " . ($dupActiveRes['message'] ?? ''));

    // =========================================================================
    // TEST 12: Finance Editor Changes Future Terms Only
    // =========================================================================
    echo "\n--- Test 12: Finance Editor Changes Future Terms Only ---\n";

    $preservedCustomSchedule = (new StudentFeePlanService($conn, $instIdA, $sessIdA))->validateAssignments([[
        'fee_plan_id' => $planIdA_Tuition,
        'billing_mode' => 'installments',
        'installment_count' => 7,
        'first_installment_amount' => 6000,
        'recurring_amount' => 3000,
        'interval_months' => 1,
        'first_due_date' => $businessDate,
    ]], $sessIdA, null, null, null, [], true);
    $preservedTerms = $preservedCustomSchedule['assignments'][0] ?? [];
    assertCondition(
        ($preservedCustomSchedule['valid'] ?? false)
            && abs((float)($preservedTerms['first_installment_amount'] ?? 0) - 6000.00) < 0.01
            && abs((float)($preservedTerms['recurring_amount'] ?? 0) - 3000.00) < 0.01,
        'Edit validation preserves a valid custom first-payment and recurring-installment schedule'
    );
    $studentFeePlanSource = file_get_contents(__DIR__ . '/../includes/StudentFeePlanService.php');
    assertCondition(
        str_contains($studentFeePlanSource, 'JOIN student_fee_plan_assignments owned')
            && str_contains($studentFeePlanSource, 'owned.fee_plan_id IN ({$placeholders})'),
        'Invoice-history detection includes legacy invoice items linked to an assignment'
    );

    $tuitionAssignmentId = (int)($asgnTuition['id'] ?? 0);
    $beforeTerms = $conn->query("SELECT contract_gross_amount, contract_discount_amount, contract_net_amount FROM student_fee_plan_assignments WHERE id = {$tuitionAssignmentId} AND institution_id = {$instIdA}")->fetch_assoc();
    $beforeFinancials = $conn->query("SELECT COUNT(*) AS invoice_count, COALESCE(SUM(total_amount), 0) AS invoice_total, COALESCE(SUM(paid_amount), 0) AS paid_total FROM fee_invoices WHERE institution_id = {$instIdA} AND student_id = {$studentId}")->fetch_assoc();
    $futureService = new StudentFeePlanService($conn, $instIdA, $sessIdA);
    $currentSchedule = $conn->query("SELECT next_due_date FROM student_fee_plan_assignments WHERE id = {$tuitionAssignmentId} AND institution_id = {$instIdA}")->fetch_assoc();
    $editedNextDue = (new DateTimeImmutable((string)$currentSchedule['next_due_date']))->modify('+1 month')->format('Y-m-d');
    $futureUpdate = $futureService->updateFutureArrangement($studentId, $tuitionAssignmentId, [
        'billing_mode' => 'installments',
        'installment_count' => 9,
        'recurring_amount' => 2500,
        'interval_months' => 2,
        'next_due_date' => $editedNextDue,
        'arrangement_notes' => 'DEV_TEST_ approved future schedule change',
    ], $emailA);
    assertCondition(($futureUpdate['status'] ?? '') === 'success' && !empty($futureUpdate['future_terms_updated']), 'Authorized future arrangement update succeeds');

    $afterTerms = $conn->query("SELECT billing_mode, installment_count, recurring_amount, interval_months, next_due_date, arrangement_notes, contract_gross_amount, contract_discount_amount, contract_net_amount FROM student_fee_plan_assignments WHERE id = {$tuitionAssignmentId} AND institution_id = {$instIdA}")->fetch_assoc();
    assertCondition($afterTerms['billing_mode'] === 'installments' && (int)$afterTerms['installment_count'] === 9 && abs((float)$afterTerms['recurring_amount'] - 2500.00) < 0.01 && (int)$afterTerms['interval_months'] === 2 && $afterTerms['next_due_date'] === $editedNextDue, 'Only requested future schedule fields are changed');
    assertCondition((string)$afterTerms['contract_gross_amount'] === (string)$beforeTerms['contract_gross_amount'] && (string)$afterTerms['contract_discount_amount'] === (string)$beforeTerms['contract_discount_amount'] && (string)$afterTerms['contract_net_amount'] === (string)$beforeTerms['contract_net_amount'], 'Contract gross, discount, and net snapshots remain immutable');
    $afterFinancials = $conn->query("SELECT COUNT(*) AS invoice_count, COALESCE(SUM(total_amount), 0) AS invoice_total, COALESCE(SUM(paid_amount), 0) AS paid_total FROM fee_invoices WHERE institution_id = {$instIdA} AND student_id = {$studentId}")->fetch_assoc();
    assertCondition($afterFinancials === $beforeFinancials, 'Issued invoice count, billed total, and paid total remain unchanged');

    $shortReason = $futureService->updateFutureArrangement($studentId, $tuitionAssignmentId, [
        'billing_mode' => 'installments', 'installment_count' => 9, 'recurring_amount' => 2500,
        'interval_months' => 2, 'next_due_date' => $editedNextDue, 'arrangement_notes' => 'bad',
    ], $emailA);
    assertCondition(($shortReason['status'] ?? '') === 'error', 'Future arrangement update requires an audit reason');
    $badCount = $futureService->updateFutureArrangement($studentId, $tuitionAssignmentId, [
        'billing_mode' => 'installments', 'installment_count' => 15, 'recurring_amount' => 2500,
        'interval_months' => 2, 'next_due_date' => $editedNextDue, 'arrangement_notes' => 'DEV_TEST_ invalid count',
    ], $emailA);
    assertCondition(($badCount['status'] ?? '') === 'error', 'Future arrangement update rejects counts outside 2 to 14');
    $pastDate = $futureService->updateFutureArrangement($studentId, $tuitionAssignmentId, [
        'billing_mode' => 'installments', 'installment_count' => 9, 'recurring_amount' => 2500,
        'interval_months' => 2, 'next_due_date' => '2000-01-01', 'arrangement_notes' => 'DEV_TEST_ invalid past date',
    ], $emailA);
    assertCondition(($pastDate['status'] ?? '') === 'error', 'Future arrangement update rejects a past next-payment date');
    $crossTenantUpdate = (new StudentFeePlanService($conn, $instIdB, $sessIdB))->updateFutureArrangement($studentId, $tuitionAssignmentId, [
        'billing_mode' => 'installments', 'installment_count' => 9, 'recurring_amount' => 2500,
        'interval_months' => 2, 'next_due_date' => $editedNextDue, 'arrangement_notes' => 'DEV_TEST_ cross-tenant attempt',
    ], $emailB);
    assertCondition(($crossTenantUpdate['status'] ?? '') === 'error', 'Cross-tenant future arrangement update fails closed');
    $arrangementHistory = $futureService->getArrangementHistory($studentId);
    assertCondition(($arrangementHistory['status'] ?? '') === 'success' && count($arrangementHistory['history'] ?? []) === 1, 'Tenant-scoped arrangement audit history records the successful change');
    $studentSettlementPreview = $invoiceService->getScheduledBillingRunPreview($finalBillingMonth, 'All', null, null, 'final_settlement', $studentId);
    $studentSettlementIssue = $invoiceService->issueScheduledBillingRun(
        $finalBillingMonth,
        'All',
        null,
        null,
        $adminUserId,
        $emailA,
        ['institution_name' => $nameA],
        null,
        false,
        false,
        (string)($studentSettlementPreview['preview_key'] ?? ''),
        'final_settlement',
        $studentId
    );
    assertCondition(($studentSettlementIssue['status'] ?? '') === 'success' && ($studentSettlementIssue['count'] ?? 0) === 1 && count($studentSettlementIssue['tokens'] ?? []) === 1, 'Final settlement issues one printable challan for the unbilled component');
    assertCondition(($studentSettlementIssue['run_type'] ?? '') === 'final_settlement' && preg_match('/^[a-f0-9]{32}$/', (string)($studentSettlementIssue['billing_run_key'] ?? '')) === 1, 'Final settlement returns a validated print-run reference');
    $settlementInvoice = $conn->query("SELECT total_amount FROM fee_invoices WHERE institution_id = {$instIdA} AND student_id = {$studentId} AND fee_assignment_id = {$tuitionAssignmentId} AND billing_period_key = 'settlement:{$finalBillingMonth}'")->fetch_assoc();
    assertCondition(abs((float)($settlementInvoice['total_amount'] ?? 0) - 18000.00) < 0.01, 'Final settlement invoice contains only Rs. 18,000 unbilled—not the Rs. 6,000 already invoiced');
    $settledLedger = (new FeePaymentService($conn, $instIdA, $sessIdA))->getStudentLedger($studentId);
    $settledArrangement = array_values(array_filter($settledLedger['package_arrangements'] ?? [], fn($row) => (int)$row['assignment_id'] === $tuitionAssignmentId))[0] ?? [];
    assertCondition(
        abs((float)($settledArrangement['issued_total'] ?? 0) - 24000.00) < 0.01
            && abs((float)($settledArrangement['unbilled_balance'] ?? -1)) < 0.01,
        'Ledger reconciles the full contract as issued with zero unbilled balance after settlement'
    );

    // =========================================================================
    // TEST 13: Promised Balance Eligibility and Required Note
    // =========================================================================
    echo "\n--- Test 13: Promised Balance Eligibility and Required Note ---\n";
    $promiseFirstDue = (new DateTimeImmutable('+10 days'))->format('Y-m-d');
    $promiseDue = (new DateTimeImmutable('+70 days'))->format('Y-m-d');
    $invalidPromise = (new StudentFeePlanService($conn, $instIdA, $sessIdA))->validateAssignments([[
        'fee_plan_id' => $planIdA_Tuition,
        'billing_mode' => 'deferred',
        'first_installment_amount' => 6000.00,
        'first_due_date' => $promiseFirstDue,
        'promise_due_date' => $promiseDue,
        'arrangement_notes' => '',
    ]], $sessIdA);
    assertCondition(empty($invalidPromise['valid']) && str_contains((string)($invalidPromise['message'] ?? ''), 'note'), 'Promised balance is rejected when its mandatory note is missing');

    $promiseRoll = "PR-{$suffix}";
    $promiseStudentResult = $serviceA->addStudent([
        'roll_no' => $promiseRoll,
        'name' => 'Promise Balance Student',
        'class_name' => '1st Year',
        'section' => 'A',
        'enrollment_date' => $businessDate,
        'fee_plan_assignments' => [[
            'fee_plan_id' => $planIdA_Tuition,
            'billing_mode' => 'deferred',
            'first_installment_amount' => 6000.00,
            'first_due_date' => $promiseFirstDue,
            'promise_due_date' => $promiseDue,
            'arrangement_notes' => 'Balance promised after family commitment.',
        ]],
    ], [], null, false, $emailA);
    assertCondition(($promiseStudentResult['status'] ?? '') === 'success', 'Promised-balance student is created with an explicit date and note');
    $promiseStudentId = (int)($conn->query("SELECT id FROM students WHERE institution_id = {$instIdA} AND roll_no = '{$promiseRoll}'")->fetch_row()[0] ?? 0);
    if ($promiseStudentId > 0) $createdStudentIds[] = $promiseStudentId;
    $promiseAssignmentId = (int)($conn->query("SELECT id FROM student_fee_plan_assignments WHERE institution_id = {$instIdA} AND student_id = {$promiseStudentId} AND billing_mode = 'deferred' AND status = 'active' LIMIT 1")->fetch_row()[0] ?? 0);
    $conn->query("UPDATE students SET status = 'active' WHERE id = {$promiseStudentId} AND institution_id = {$instIdA}");
    $conn->query("UPDATE fee_invoices SET paid_amount = total_amount, status = 'paid' WHERE institution_id = {$instIdA} AND student_id = {$promiseStudentId} AND fee_assignment_id = {$promiseAssignmentId}");
    $conn->query("UPDATE fee_invoice_items fii JOIN fee_invoices fi ON fi.id = fii.invoice_id AND fi.institution_id = fii.institution_id SET fii.paid_amount = fii.amount - fii.discount_amount WHERE fii.institution_id = {$instIdA} AND fi.student_id = {$promiseStudentId} AND fii.fee_assignment_id = {$promiseAssignmentId}");
    $conn->query("UPDATE student_fee_plan_assignments SET promise_due_date = NULL, next_due_date = NULL WHERE id = {$promiseAssignmentId} AND institution_id = {$instIdA}");
    $promisePlanService = new StudentFeePlanService($conn, $instIdA, $sessIdA);
    $promiseCandidates = $promisePlanService->getDeferredPromiseCandidates('All', null, null, $promiseStudentId);
    assertCondition(($promiseCandidates['count'] ?? 0) === 1 && (int)($promiseCandidates['rows'][0]['assignment_id'] ?? 0) === $promiseAssignmentId, 'Unscheduled deferred balance is available for explicit promise-date selection');
    $bulkPromiseAssign = $promisePlanService->assignDeferredPromiseDates(
        [$promiseAssignmentId],
        $promiseDue,
        'DEV_TEST_ parent confirmed the payment date',
        false,
        $emailA
    );
    assertCondition(($bulkPromiseAssign['status'] ?? '') === 'success' && ($bulkPromiseAssign['count'] ?? 0) === 1, 'Selected deferred balance receives one audited promise date');
    $savedPromise = $conn->query("SELECT promise_due_date, next_due_date FROM student_fee_plan_assignments WHERE id = {$promiseAssignmentId} AND institution_id = {$instIdA}")->fetch_assoc();
    assertCondition(($savedPromise['promise_due_date'] ?? '') === $promiseDue && ($savedPromise['next_due_date'] ?? '') === $promiseDue, 'Promise and billing due dates stay synchronized');
    $protectedPromise = $promisePlanService->assignDeferredPromiseDates(
        [$promiseAssignmentId],
        (new DateTimeImmutable($promiseDue))->modify('+1 day')->format('Y-m-d'),
        'DEV_TEST_ unintended replacement attempt',
        false,
        $emailA
    );
    assertCondition(($protectedPromise['status'] ?? '') === 'error', 'Existing promise date cannot be replaced without explicit override');
    $crossTenantPromise = (new StudentFeePlanService($conn, $instIdB, $sessIdB))->assignDeferredPromiseDates(
        [$promiseAssignmentId],
        $promiseDue,
        'DEV_TEST_ cross-tenant promise attempt',
        true,
        $emailB
    );
    assertCondition(($crossTenantPromise['status'] ?? '') === 'error', 'Bulk promise-date assignment fails closed across tenants');
    $monthBeforePromise = (new DateTimeImmutable($promiseDue))->modify('first day of this month')->modify('-1 month')->format('Y-m');
    $promiseMonth = substr($promiseDue, 0, 7);
    $conn->query("UPDATE global_attendance_settings SET billing_cycle_start_month = 1, billing_final_settlement_month = 12 WHERE institution_id = {$instIdA}");
    $financeSettingsCache->setValue(null, []);
    $notYetDuePromise = $invoiceService->getScheduledBillingRunPreview($monthBeforePromise, 'All', null, null, 'promised_balances', $promiseStudentId);
    assertCondition(($notYetDuePromise['count'] ?? -1) === 0, 'Promised balance stays excluded before its promised month');
    $duePromise = $invoiceService->getScheduledBillingRunPreview($promiseMonth, 'All', null, null, 'promised_balances', $promiseStudentId);
    assertCondition(($duePromise['count'] ?? 0) === 1 && abs((float)($duePromise['total'] ?? 0) - 18000.00) < 0.01, 'Promised balance becomes eligible in its promised month for the exact unbilled amount');
    $conn->query("UPDATE student_fee_plan_assignments SET arrangement_notes = NULL WHERE institution_id = {$instIdA} AND student_id = {$promiseStudentId}");
    $missingNotePreview = $invoiceService->getScheduledBillingRunPreview($promiseMonth, 'All', null, null, 'promised_balances', $promiseStudentId);
    assertCondition(($missingNotePreview['count'] ?? -1) === 0 && (int)($missingNotePreview['skipped_reasons']['missing_promise_note'] ?? 0) === 1, 'Bulk promised-balance preview fails closed for legacy records missing the required note');
    $conn->query("UPDATE student_fee_plan_assignments SET arrangement_notes = 'Balance promised after family commitment.' WHERE institution_id = {$instIdA} AND student_id = {$promiseStudentId}");
    $notifiablePromisePreview = $invoiceService->getScheduledBillingRunPreview($promiseMonth, 'All', null, null, 'promised_balances', $promiseStudentId);
    $notifiablePromiseRun = $invoiceService->issueScheduledBillingRun(
        $promiseMonth,
        'All',
        null,
        null,
        $adminUserId,
        $emailA,
        ['institution_name' => $nameA],
        null,
        true,
        false,
        (string)($notifiablePromisePreview['preview_key'] ?? ''),
        'promised_balances',
        $promiseStudentId
    );
    assertCondition(($notifiablePromiseRun['status'] ?? '') === 'success' && ($notifiablePromiseRun['count'] ?? 0) === 1, 'Promised-balance challan commits even when its missing recipient email is skipped');
    $promisedInvoiceCount = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE institution_id = {$instIdA} AND student_id = {$promiseStudentId} AND billing_run_key IS NOT NULL")->fetch_row()[0];
    assertCondition($promisedInvoiceCount === 1 && (int)($notifiablePromiseRun['notifications']['email_skipped'] ?? 0) === 1, 'Notification failure is reported after commit without rolling back or duplicating the challan');

    // =========================================================================
    // TEST 14: Deferred Notifications Filtering on Installment Schedule (P1)
    // =========================================================================
    echo "\n--- Test 14: Deferred Notifications Filtering on Installment Schedule ---\n";

    // Gather admission-time invoice IDs: one admission plus installment 1 only.
    $allCreatedInvs = array_merge(
        array_column($admInvoices, 'id'),
        array_column($tuiInvoices, 'id')
    );
    assertCondition(count($allCreatedInvs) === 2, "Admission creates exactly two current challans, not eight future installments");

    // Dispatch notifications with onlyInitialInstallments = true
    // Because SMTP is not mock-connected, this verifies the target query filtering logic
    $previousMailMode = $_ENV['MAIL_MODE'] ?? getenv('MAIL_MODE');
    $previousMailLock = $_ENV['MAIL_CONFIG_LOCKED'] ?? getenv('MAIL_CONFIG_LOCKED');
    $previousSmtpEnabled = $_ENV['SMTP_ENABLED'] ?? getenv('SMTP_ENABLED');
    $previousFinanceEnabled = $_ENV['SMTP_FINANCE'] ?? getenv('SMTP_FINANCE');
    $_ENV['MAIL_CONFIG_LOCKED'] = 'true';
    $_ENV['SMTP_ENABLED'] = 'true';
    $_ENV['SMTP_FINANCE'] = 'true';
    $_ENV['MAIL_MODE'] = 'log';
    putenv('MAIL_CONFIG_LOCKED=true');
    putenv('SMTP_ENABLED=true');
    putenv('SMTP_FINANCE=true');
    putenv('MAIL_MODE=log');
    $mailCountBefore = (int)($conn->query("SELECT COUNT(*) AS total FROM email_logs WHERE institution_id = {$instIdA} AND template_key = 'fee_invoice'")->fetch_assoc()['total'] ?? 0);
    $deferredCount = $feePlanServiceTest->dispatchInvoiceNotifications(
        $allCreatedInvs,
        ['institution_name' => 'Test Inst A'],
        true
    );
    if ($previousMailMode === false || $previousMailMode === null) {
        unset($_ENV['MAIL_MODE']);
        putenv('MAIL_MODE');
    } else {
        $_ENV['MAIL_MODE'] = (string)$previousMailMode;
        putenv('MAIL_MODE=' . (string)$previousMailMode);
    }
    foreach ([
        'MAIL_CONFIG_LOCKED' => $previousMailLock,
        'SMTP_ENABLED' => $previousSmtpEnabled,
        'SMTP_FINANCE' => $previousFinanceEnabled,
    ] as $environmentKey => $previousValue) {
        if ($previousValue === false || $previousValue === null) {
            unset($_ENV[$environmentKey]);
            putenv($environmentKey);
        } else {
            $_ENV[$environmentKey] = (string)$previousValue;
            putenv($environmentKey . '=' . (string)$previousValue);
        }
    }
    assertCondition($deferredCount === 0, "Disabled/log mail mode does not report a bundled invoice email as delivered");
    $mailStmt = $conn->prepare("SELECT COUNT(*) AS total FROM email_logs WHERE institution_id = ? AND template_key = 'fee_invoice' AND status IN ('simulated', 'skipped')");
    $mailStmt->bind_param('i', $instIdA);
    $mailStmt->execute();
    $simulatedMailCount = (int)($mailStmt->get_result()->fetch_assoc()['total'] ?? 0) - $mailCountBefore;
    $mailStmt->close();
    assertCondition($simulatedMailCount === 1, "Deferred registration invoices are bundled into one simulated notification");
    $invoiceIdList = implode(',', array_map('intval', $allCreatedInvs));
    $emailedCount = (int)($conn->query("SELECT COALESCE(SUM(email_sent), 0) AS total FROM fee_invoices WHERE institution_id = {$instIdA} AND id IN ({$invoiceIdList})")->fetch_assoc()['total'] ?? 0);
    assertCondition($emailedCount === 0, "Simulated invoice notifications do not mark invoices as emailed");
    // =========================================================================
    // TEST 15: Database Engine Level Uniqueness Constraint on Active Key (P3)
    // =========================================================================
    echo "\n--- Test 15: Database Engine Level Uniqueness Constraint on Active Key ---\n";

    // Direct SQL insert attempting to bypass application-level check with active status
    $activeAdmissionId = (int)($conn->query("SELECT id FROM student_admissions WHERE institution_id = {$instIdA} AND student_id = {$studentId} ORDER BY id DESC LIMIT 1")->fetch_assoc()['id'] ?? 0);
    $rawDupStmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id, session_id, admission_id, student_id, fee_plan_id, financial_purpose, billing_mode, status) VALUES (?, ?, ?, ?, ?, 'tuition', 'annual', 'active')");
    $rawDupStmt->bind_param('iiiii', $instIdA, $sessIdA, $activeAdmissionId, $studentId, $planIdA_Tuition);
    $rawDupResult = $rawDupStmt->execute();
    $rawErrno = $conn->errno;
    $rawDupStmt->close();

    assertCondition(!$rawDupResult && $rawErrno === 1062, "Database engine rejects duplicate active assignment with errno 1062 (Unique Key: uniq_sfpa_active_student_plan)");

    // Direct SQL insert with replaced status should succeed because active_unique_key generates NULL
    $rawReplacedStmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id, session_id, admission_id, student_id, fee_plan_id, financial_purpose, billing_mode, status) VALUES (?, ?, ?, ?, ?, 'tuition', 'annual', 'replaced')");
    $rawReplacedStmt->bind_param('iiiii', $instIdA, $sessIdA, $activeAdmissionId, $studentId, $planIdA_Tuition);
    $rawReplacedResult = $rawReplacedStmt->execute();
    $rawReplacedStmt->close();

    assertCondition($rawReplacedResult, "Database engine allows multiple inactive/replaced assignments without uniqueness collision");

    // =========================================================================
    // TEST 16: Two Installments Due at Admission Preserve the 8-Part Schedule
    // =========================================================================
    echo "\n--- Test 16: Initial Multi-Installment Coverage ---\n";

    $rollInitialTwo = 'DEV-TEST-' . substr($suffix, 0, 8);
    $resInitialTwo = $serviceA->addStudent([
        'roll_no' => $rollInitialTwo,
        'name' => 'Initial Two Installments',
        'class_name' => '1st Year',
        'section' => 'A',
        'enrollment_date' => '2026-09-15',
        'fee_plan_assignments' => [
            [
                'fee_plan_id' => $planIdA_Admission,
                'billing_mode' => 'one_time',
                'first_due_date' => $firstDueDate,
            ],
            [
                'fee_plan_id' => $planIdA_Tuition,
                'billing_mode' => 'installments',
                'installment_count' => 8,
                'initial_installment_count' => 2,
                // Simulate stale values from an already-open browser. The server must
                // derive Rs. 3,000 x 2 from the authoritative Rs. 24,000 / 8 contract.
                'first_installment_amount' => 10000.00,
                'recurring_amount' => 4285.71,
                'first_due_date' => $firstDueDate,
            ],
        ],
    ], [], null, false, $emailA);
    assertCondition(($resInitialTwo['status'] ?? '') === 'success', 'Admission accepts two installments due now without reducing the contract to seven installments: ' . ($resInitialTwo['message'] ?? 'unknown error'));

    $initialTwoStudent = $conn->query("SELECT id FROM students WHERE institution_id = {$instIdA} AND roll_no = '" . $conn->real_escape_string($rollInitialTwo) . "'")->fetch_assoc();
    $initialTwoStudentId = (int)($initialTwoStudent['id'] ?? 0);
    $createdStudentIds[] = $initialTwoStudentId;
    $initialTwoInvoice = $conn->query("SELECT title, billing_period_key, installment_no, installment_count, total_amount
        FROM fee_invoices
        WHERE institution_id = {$instIdA} AND student_id = {$initialTwoStudentId} AND fee_plan_id = {$planIdA_Tuition}
        LIMIT 1")->fetch_assoc() ?: [];
    $initialTwoAssignment = $conn->query("SELECT installment_count, first_installment_amount, recurring_amount, next_installment_no, next_due_date
        FROM student_fee_plan_assignments
        WHERE institution_id = {$instIdA} AND student_id = {$initialTwoStudentId} AND fee_plan_id = {$planIdA_Tuition} AND status = 'active'
        LIMIT 1")->fetch_assoc() ?: [];

    assertCondition(
        ($initialTwoInvoice['billing_period_key'] ?? '') === 'installments:1-2'
        && str_contains((string)($initialTwoInvoice['title'] ?? ''), '(Installment 1-2/8)')
        && (int)($initialTwoInvoice['installment_no'] ?? 0) === 1
        && (int)($initialTwoInvoice['installment_count'] ?? 0) === 8
        && abs((float)($initialTwoInvoice['total_amount'] ?? 0) - 6000.00) < 0.01,
        'The first voucher ignores stale browser math and covers installments 1-2/8 for exactly Rs. 6,000'
    );
    assertCondition(
        (int)($initialTwoAssignment['installment_count'] ?? 0) === 8
        && abs((float)($initialTwoAssignment['first_installment_amount'] ?? 0) - 6000.00) < 0.01
        && abs((float)($initialTwoAssignment['recurring_amount'] ?? 0) - 3000.00) < 0.01
        && (int)($initialTwoAssignment['next_installment_no'] ?? 0) === 3,
        'The contract remains eight installments and advances directly to installment 3'
    );
    $expectedNextDue = (new DateTimeImmutable($firstDueDate))->modify('+1 month')->format('Y-m-d');
    assertCondition(($initialTwoAssignment['next_due_date'] ?? '') === $expectedNextDue, 'Installment 3 becomes due in the next month');

} finally {
    // Teardown
    echo "\nCleaning up test records...\n";
    $conn->query("DELETE FROM fee_bank_scroll_rows WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM fee_bank_scroll_batches WHERE institution_id IN ($instIdA, $instIdB)");
    if (!empty($createdStudentIds)) {
        $sidList = implode(',', $createdStudentIds);
        $conn->query("DELETE FROM fee_invoice_items WHERE invoice_id IN (SELECT id FROM fee_invoices WHERE student_id IN ($sidList))");
        $conn->query("DELETE FROM fee_invoices WHERE student_id IN ($sidList)");
        $conn->query("DELETE FROM student_fee_plan_assignments WHERE student_id IN ($sidList)");
    }
    $conn->query("DELETE FROM users WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM email_logs WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM admin_logs WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM audit_events WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM student_admission_status_history WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM student_admissions WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM students WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM fee_plans WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM global_attendance_settings WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM academic_class_sections WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM academic_classes WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM institutions WHERE id IN ($instIdA, $instIdB)");
    echo "Teardown complete.\n";
}

echo "\n=======================================================\n";
echo "Test Results: {$passCount} Passed, {$failCount} Failed\n";
echo "=======================================================\n";

if ($failCount > 0) {
    exit(1);
}
