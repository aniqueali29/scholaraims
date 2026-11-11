<?php
/**
 * Test Suite: Dedicated Add Student Page, Controller & Service Verification
 * 
 * Verifies:
 * 1. Multi-tenant isolation for student registration
 * 2. Field validation (roll numbers, names, formats)
 * 3. Duplicate roll number prevention within tenant & cross-tenant isolation
 * 4. Cross-tenant fee package assignment rejection (fail-closed)
 * 5. Automatic provision of student portal credentials in `users` table
 * 6. Routing helpers and clean URL resolution for /students/create
 * 7. Security guards (unauthenticated access redirection)
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/AttachmentService.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';
require_once __DIR__ . '/../includes/url_helpers.php';

echo "=== Running Dedicated Add Student Page & Service Test Suite ===\n\n";

$passCount = 0;
$failCount = 0;
$businessDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');

function assertTest(bool $condition, string $label): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$label}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$label}\n";
    }
}

// --------------------------------------------------------------------------
// 1. Setup Two Distinct Test Institutions
// --------------------------------------------------------------------------
$suffix = strtoupper(bin2hex(random_bytes(4)));
$instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");

$nameA = "DEV_TEST_StudentCreate_A_{$suffix}";
$emailA = strtolower($nameA) . '@example.invalid';
$instStmt->bind_param('ss', $nameA, $emailA);
$instStmt->execute();
$instIdA = (int)$conn->insert_id;

$nameB = "DEV_TEST_StudentCreate_B_{$suffix}";
$emailB = strtolower($nameB) . '@example.invalid';
$instStmt->bind_param('ss', $nameB, $emailB);
$instStmt->execute();
$instIdB = (int)$conn->insert_id;
$instStmt->close();

assertTest($instIdA > 0 && $instIdB > 0, "Created isolated test institutions (A: {$instIdA}, B: {$instIdB})");

$adminUsername = 'dev_test_student_create_' . strtolower($suffix);
$adminPassword = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
$adminName = "DEV_TEST Student Create Admin {$suffix}";
$adminStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, staff_status) VALUES (?, ?, ?, ?, ?, 'admin', 1, 'active')");
$adminStmt->bind_param('issss', $instIdA, $adminName, $emailA, $adminUsername, $adminPassword);
$adminStmt->execute();
$adminUserId = (int)$conn->insert_id;
$adminStmt->close();

// Setup Academic Sessions
$sessStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
$sessNameA = "SessA-{$suffix}";
$sessStmt->bind_param('iss', $instIdA, $sessNameA, $sessNameA);
$sessStmt->execute();
$sessIdA = (int)$conn->insert_id;

$sessNameA2 = "SessA2-{$suffix}";
$sessStmt->bind_param('iss', $instIdA, $sessNameA2, $sessNameA2);
$sessStmt->execute();
$sessIdA2 = (int)$conn->insert_id;

$sessNameB = "SessB-{$suffix}";
$sessStmt->bind_param('iss', $instIdB, $sessNameB, $sessNameB);
$sessStmt->execute();
$sessIdB = (int)$conn->insert_id;
$sessStmt->close();

assertTest($sessIdA > 0 && $sessIdB > 0, "Created active academic sessions for both tenants");

$classStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '1st Year', 1, 1, 1)");
$classStmt->bind_param('i', $instIdA);
$classStmt->execute();
$classStmt->bind_param('i', $instIdB);
$classStmt->execute();
$classStmt->close();
$secondYearClassStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '2nd Year', 2, 2, 1)");
$secondYearClassStmt->bind_param('i', $instIdA);
$secondYearClassStmt->execute();
$secondYearClassStmt->close();
$sectionStmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, '1st Year', 'A', 1)");
$sectionStmt->bind_param('i', $instIdA);
$sectionStmt->execute();
$sectionStmt->bind_param('i', $instIdB);
$sectionStmt->execute();
$sectionStmt->close();

$deptNameA = "DEV_TEST_Department_{$suffix}";
$deptStmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
$deptStmt->bind_param('is', $instIdA, $deptNameA);
$deptStmt->execute();
$deptIdA = (int)$conn->insert_id;
$deptStmt->close();

$techNameA = "DEV_TEST_Technology_{$suffix}";
$techCodeA = "DT{$suffix}";
$techStmt = $conn->prepare("INSERT INTO technologies (dept_id, name, code) VALUES (?, ?, ?)");
$techStmt->bind_param('iss', $deptIdA, $techNameA, $techCodeA);
$techStmt->execute();
$techIdA = (int)$conn->insert_id;
$techStmt->close();

// Setup Fee Packages for each tenant
$planStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES (?, ?, ?, 5000.00, 1)");
$planNameA = "PlanA-{$suffix}";
$planTypeAdmission = 'admission';
$planStmt->bind_param('iss', $instIdA, $planNameA, $planTypeAdmission);
$planStmt->execute();
$planIdA = (int)$conn->insert_id;

$planNameA2 = "PlanA-Tuition-{$suffix}";
$planTypeTuition = 'tuition';
$planStmt->bind_param('iss', $instIdA, $planNameA2, $planTypeTuition);
$planStmt->execute();
$planIdA2 = (int)$conn->insert_id;

$planNameB = "PlanB-{$suffix}";
$planTypeCustom = 'custom';
$planStmt->bind_param('iss', $instIdB, $planNameB, $planTypeCustom);
$planStmt->execute();
$planIdB = (int)$conn->insert_id;
$planStmt->close();

$itemStmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES (?, ?, 5000.00, 1)");
$itemLabelA = "Admission Package";
$itemStmt->bind_param('is', $planIdA, $itemLabelA);
$itemStmt->execute();
$itemLabelA2 = "Tuition Package";
$itemStmt->bind_param('is', $planIdA2, $itemLabelA2);
$itemStmt->execute();
$itemLabelB = "Foreign Package";
$itemStmt->bind_param('is', $planIdB, $itemLabelB);
$itemStmt->execute();
$itemStmt->close();

try {
    $serviceA = new StudentService($conn, $instIdA, $sessIdA);
    $serviceB = new StudentService($conn, $instIdB, $sessIdB);

    // --------------------------------------------------------------------------
    // 2. Add Student Valid Registration
    // --------------------------------------------------------------------------
    $rollNoA1 = "ROLL-A1-{$suffix}";
    $formNoA1 = "FORM-{$suffix}";
    $voucherTokenA1 = bin2hex(random_bytes(16));
    $voucherStmt = $conn->prepare("INSERT INTO admission_form_vouchers (institution_id, session_id, voucher_no, token, candidate_name, father_name, phone, amount, paid_amount, status, issue_date, due_date, paid_at, created_by) VALUES (?, ?, ?, ?, 'Alice Anderson', 'Robert Anderson', '+923001234567', 1000.00, 1000.00, 'paid', CURDATE(), CURDATE(), NOW(), ?)");
    $voucherStmt->bind_param('iisss', $instIdA, $sessIdA, $formNoA1, $voucherTokenA1, $emailA);
    $voucherStmt->execute();
    $voucherStmt->close();

    $resA1 = $serviceA->addStudent([
        'roll_no' => $rollNoA1,
        'name' => 'Alice Anderson',
        'father_name' => 'Robert Anderson',
        'father_cnic' => '42101-1234567-1',
        'father_profession' => 'Engineer',
        'religion' => 'Islam',
        'admission_form_no' => $formNoA1,
        'admission_remarks' => 'DEV_TEST approved fee promise for this admission.',
        'gender' => 'Female',
        'dob' => '2005-04-12',
        'cnic' => '12345-6789012-3',
        'address' => '123 Academic Way',
        'nationality' => 'Pakistani',
        'class_name' => '1st Year',
        'section' => 'A',
        'technology_id' => $techIdA,
        'require_placement' => 1,
        'skip_previous_academic' => 1,
        'previous_academic_record_status' => 'pending',
        'fee_plan_assignments' => [
            [
                'fee_plan_id' => $planIdA,
                'billing_mode' => 'one_time',
                'first_due_date' => $businessDate,
            ],
            [
                'fee_plan_id' => $planIdA2,
                'billing_mode' => 'installments',
                'installment_count' => 8,
                'first_due_date' => $businessDate,
            ],
        ],
        'email' => "alice_{$suffix}@example.invalid",
        'phone' => '+923001234567',
        'parent_phone' => '+923007654321',
        'enrollment_date' => $businessDate
    ], [], null, false, $emailA);

    assertTest(($resA1['status'] ?? '') === 'success', "Tenant A registered student with all personal, academic, and fee fields: " . ($resA1['message'] ?? 'no service message'));

    // Verify record in database
    $chkStmt = $conn->prepare("SELECT id, roll_no, name, father_cnic, father_profession, religion, admission_form_no, fee_plan_id, status, username FROM students WHERE institution_id = ? AND roll_no = ?");
    $chkStmt->bind_param('is', $instIdA, $rollNoA1);
    $chkStmt->execute();
    $rowA1 = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();

    assertTest(!empty($rowA1['id']), "Student row found in database for Tenant A");
    assertTest(($rowA1['father_cnic'] ?? '') === '42101-1234567-1', "Father CNIC persisted");
    assertTest(($rowA1['father_profession'] ?? '') === 'Engineer', "Father profession persisted");
    assertTest(($rowA1['religion'] ?? '') === 'Islam', "Religion persisted");
    assertTest(($rowA1['admission_form_no'] ?? '') === $formNoA1, "Admission/Form No persisted");
    assertTest(($rowA1['fee_plan_id'] ?? 0) == $planIdA2, "Primary tuition fee plan correctly persisted");
    assertTest(($rowA1['status'] ?? '') === 'pending_payment', "Student with generated invoice starts as Pending Payment");
    assertTest(!empty($rowA1['username']), "Username provisioned for student: " . ($rowA1['username'] ?? ''));

    // Verify user login account in users table
    $uStmt = $conn->prepare("SELECT id, role, institution_id FROM users WHERE institution_id = ? AND username = ?");
    $uStmt->bind_param('is', $instIdA, $rowA1['username']);
    $uStmt->execute();
    $userRow = $uStmt->get_result()->fetch_assoc();
    $uStmt->close();

    assertTest(!empty($userRow['id']) && $userRow['role'] === 'student', "Student user account created in users table with role 'student'");

    $blockedStmt = $conn->prepare("SELECT blocked FROM users WHERE institution_id = ? AND username = ?");
    $blockedStmt->bind_param('is', $instIdA, $rowA1['username']);
    $blockedStmt->execute();
    $blocked = (int)($blockedStmt->get_result()->fetch_assoc()['blocked'] ?? 0);
    $blockedStmt->close();
    assertTest($blocked === 1, "Pending Payment student portal account is blocked until first payment");
    $queueCounts = $serviceA->getAdmissionQueueCounts($sessIdA, [], false);
    assertTest(($queueCounts['awaiting_payment'] ?? 0) === 1, "Admission queue counts student awaiting required payments");

    $prematureActivate = $serviceA->bulkStatusUpdate([(int)$rowA1['id']], 'active', '', $emailA);
    assertTest(($prematureActivate['status'] ?? '') === 'error', "Pending Payment student cannot be bulk-activated before fee collection");

    $invoiceStmt = $conn->prepare("SELECT id, total_amount FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND fee_plan_id = ? ORDER BY id ASC LIMIT 1");
    $invoiceStmt->bind_param('iii', $instIdA, $rowA1['id'], $planIdA);
    $invoiceStmt->execute();
    $firstInvoice = $invoiceStmt->get_result()->fetch_assoc();
    $invoiceStmt->close();

    $paymentService = new FeePaymentService($conn, $instIdA, $sessIdA);
    $payRes = $paymentService->recordPayment((int)$firstInvoice['id'], (float)$firstInvoice['total_amount'], 'cash', $adminUserId, $emailA, ['institution_name' => $nameA], date('Y-m-d'));
    assertTest(($payRes['status'] ?? '') === 'success', "Admission fee payment records successfully");

    $onePaymentStmt = $conn->prepare("SELECT status FROM students WHERE institution_id = ? AND id = ?");
    $onePaymentStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $onePaymentStmt->execute();
    $onePaymentStatus = (string)($onePaymentStmt->get_result()->fetch_assoc()['status'] ?? '');
    $onePaymentStmt->close();
    assertTest($onePaymentStatus === 'pending_payment', "Admission fee alone does not unlock final confirmation");
    $paymentQueue = $serviceA->getStudentsPaginated([
        'context' => 'admission',
        'admission_queue' => 'awaiting_payment',
        'session' => $sessIdA,
        'limit' => 24,
    ], [], false);
    $paymentStudent = array_values(array_filter(
        $paymentQueue['students'] ?? [],
        fn(array $row): bool => (int)($row['id'] ?? 0) === (int)$rowA1['id']
    ))[0] ?? [];
    assertTest(
        !empty($paymentStudent['admission_payment_progress']['admission_paid'])
        && empty($paymentStudent['admission_payment_progress']['tuition_first_paid'])
        && (int)($paymentStudent['admission_payment_progress']['next_invoice']['invoice_id'] ?? 0) > 0,
        "Admission queue exposes required payment progress and next invoice"
    );
    assertTest(
        count($paymentStudent['admission_payment_progress']['challan_tokens'] ?? []) === 2,
        "Admission queue prints only admission fee and tuition installment #1"
    );

    $tuitionStmt = $conn->prepare("SELECT id, total_amount FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND fee_plan_id = ? AND installment_no = 1 LIMIT 1");
    $tuitionStmt->bind_param('iii', $instIdA, $rowA1['id'], $planIdA2);
    $tuitionStmt->execute();
    $firstTuitionInvoice = $tuitionStmt->get_result()->fetch_assoc();
    $tuitionStmt->close();
    $tuitionPayRes = $paymentService->recordPayment((int)$firstTuitionInvoice['id'], (float)$firstTuitionInvoice['total_amount'], 'cash', $adminUserId, $emailA, ['institution_name' => $nameA], date('Y-m-d'));
    assertTest(($tuitionPayRes['status'] ?? '') === 'success', "Tuition installment #1 payment records successfully");

    $activeStmt = $conn->prepare("SELECT s.status, u.blocked FROM students s JOIN users u ON u.username = s.username AND u.institution_id = s.institution_id WHERE s.institution_id = ? AND s.id = ?");
    $activeStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $activeStmt->execute();
    $activated = $activeStmt->get_result()->fetch_assoc();
    $activeStmt->close();
    assertTest(($activated['status'] ?? '') === 'pending_confirmation' && (int)($activated['blocked'] ?? 0) === 1, "Both required payments mark student pending confirmation and keep portal blocked");

    $admStatusStmt = $conn->prepare("SELECT status, remarks FROM student_admissions WHERE institution_id = ? AND student_id = ? ORDER BY id DESC LIMIT 1");
    $admStatusStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $admStatusStmt->execute();
    $admissionRow = $admStatusStmt->get_result()->fetch_assoc();
    $admStatus = $admissionRow['status'] ?? '';
    $admStatusStmt->close();
    assertTest($admStatus === 'pending_confirmation', "Both required payments sync admission lifecycle to pending confirmation");
    assertTest(($admissionRow['remarks'] ?? '') === 'DEV_TEST approved fee promise for this admission.', "Admission remarks persist on the lifecycle record");

    $paymentHistStmt = $conn->prepare("SELECT COUNT(*) AS total FROM student_admission_status_history WHERE institution_id = ? AND student_id = ? AND action_type = 'payment_confirmed' AND status_before = 'pending_payment' AND status_after = 'pending_confirmation'");
    $paymentHistStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $paymentHistStmt->execute();
    $paymentHistCount = (int)($paymentHistStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $paymentHistStmt->close();
    assertTest($paymentHistCount === 1, "Fee payment transition writes admission lifecycle history");

    $voidRequired = $paymentService->voidPayment((int)$tuitionPayRes['payment_id'], $emailA);
    assertTest(($voidRequired['status'] ?? '') === 'success', "Voiding tuition installment #1 succeeds before final confirmation");
    $revertedStmt = $conn->prepare("SELECT status FROM students WHERE institution_id = ? AND id = ?");
    $revertedStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $revertedStmt->execute();
    $revertedStatus = (string)($revertedStmt->get_result()->fetch_assoc()['status'] ?? '');
    $revertedStmt->close();
    assertTest($revertedStatus === 'pending_payment', "Voiding a required payment returns admission to Pending Payment");

    $confirmWhileUnpaid = $serviceA->confirmAdmission((int)$rowA1['id'], $adminUserId, $emailA);
    assertTest(($confirmWhileUnpaid['status'] ?? '') === 'error', "Final confirmation remains blocked after a required payment is voided");

    $tuitionRepayRes = $paymentService->recordPayment((int)$firstTuitionInvoice['id'], (float)$firstTuitionInvoice['total_amount'], 'cash', $adminUserId, $emailA, ['institution_name' => $nameA], date('Y-m-d'));
    assertTest(($tuitionRepayRes['status'] ?? '') === 'success', "Tuition installment #1 can be paid again after voiding");

    $completeRequiredDetails = $conn->prepare("
        UPDATE students SET
            place_of_birth = 'Karachi', permanent_address = 'DEV_TEST Permanent Address',
            docs_marks_sheet = 1, docs_cnic_bform = 1
        WHERE institution_id = ? AND id = ?
    ");
    $completeRequiredDetails->bind_param('ii', $instIdA, $rowA1['id']);
    $completeRequiredDetails->execute();
    $completeRequiredDetails->close();

    $pendingList = $serviceA->getStudentsPaginated([
        'context' => 'admission',
        'admission_queue' => 'ready',
        'session' => $sessIdA,
        'limit' => 24,
    ], [], false);
    $pendingStudent = array_values(array_filter(
        $pendingList['students'] ?? [],
        fn(array $row): bool => (int)($row['id'] ?? 0) === (int)$rowA1['id']
    ))[0] ?? [];
    assertTest(
        !empty($pendingStudent['admission_readiness']['complete'])
        && !empty($pendingStudent['admission_readiness']['academic_deferred'])
        && empty($pendingStudent['admission_readiness']['academic_complete']),
        "Skipped academic details remain deferred without blocking admission readiness"
    );
    assertTest(
        !empty($pendingStudent['admission_payment_progress']['admission_paid'])
        && !empty($pendingStudent['admission_payment_progress']['tuition_first_paid']),
        "Admission list shows both required payments complete"
    );
    $queueCounts = $serviceA->getAdmissionQueueCounts($sessIdA, [], false);
    assertTest(($queueCounts['ready'] ?? 0) === 1 && ($queueCounts['details_missing'] ?? 0) === 0, "Admission queue treats deferred academic details as ready");

    $confirmRes = $serviceA->confirmAdmission((int)$rowA1['id'], $adminUserId, $emailA);
    assertTest(($confirmRes['status'] ?? '') === 'success', "Admission desk can confirm student when academic details were deliberately skipped");

    $confirmedStmt = $conn->prepare("SELECT s.status, u.blocked FROM students s JOIN users u ON u.username = s.username AND u.institution_id = s.institution_id WHERE s.institution_id = ? AND s.id = ?");
    $confirmedStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $confirmedStmt->execute();
    $confirmed = $confirmedStmt->get_result()->fetch_assoc();
    $confirmedStmt->close();
    assertTest(($confirmed['status'] ?? '') === 'active' && (int)($confirmed['blocked'] ?? 1) === 0, "Final confirmation activates student and unblocks portal account");
    $queueCounts = $serviceA->getAdmissionQueueCounts($sessIdA, [], false);
    assertTest(($queueCounts['confirmed'] ?? 0) === 1 && ($queueCounts['ready'] ?? 0) === 0, "Admission queue moves activated student to confirmed state");

    $conn->query("UPDATE students SET class_name = '2nd Year' WHERE institution_id = {$instIdA} AND id = " . (int)$rowA1['id']);
    $conn->query("UPDATE student_admissions SET class_name = '2nd Year' WHERE institution_id = {$instIdA} AND student_id = " . (int)$rowA1['id']);
    $secondYearQueueCounts = $serviceA->getAdmissionQueueCounts($sessIdA, [], false);
    $secondYearQueueRows = $serviceA->getStudentsPaginated([
        'context' => 'admission',
        'admission_queue' => 'confirmed',
        'session' => $sessIdA,
        'limit' => 24,
    ], [], false);
    assertTest(
        ($secondYearQueueCounts['confirmed'] ?? 0) === 0 && ($secondYearQueueRows['total'] ?? -1) === 0,
        "Admission queue counts and rows exclude students beyond the first academic year"
    );
    $conn->query("UPDATE students SET class_name = '1st Year' WHERE institution_id = {$instIdA} AND id = " . (int)$rowA1['id']);
    $conn->query("UPDATE student_admissions SET class_name = '1st Year' WHERE institution_id = {$instIdA} AND student_id = " . (int)$rowA1['id']);

    $histStmt = $conn->prepare("SELECT COUNT(*) AS total FROM student_admission_status_history WHERE institution_id = ? AND student_id = ? AND action_type = 'confirm_admission' AND status_before = 'pending_confirmation' AND status_after = 'active'");
    $histStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $histStmt->execute();
    $histCount = (int)($histStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $histStmt->close();
    assertTest($histCount === 1, "Final confirmation writes admission lifecycle history");

    $conn->query("UPDATE students SET previous_academic_record_status = 'pending', ssc_exam_passed = 'ORIGINAL_SSC', docs_photographs = 1 WHERE institution_id = $instIdA AND id = " . (int)$rowA1['id']);
    $academicUpdate = $serviceA->updateStudent([
        'student_id' => (int)$rowA1['id'],
        'roll_no' => "HACK-ROLL-{$suffix}",
        'name' => 'Alice Academic Edit',
        'father_name' => 'Robert Anderson',
        'father_cnic' => '42101-1234567-1',
        'father_profession' => 'Engineer',
        'religion' => 'Islam',
        'admission_form_no' => 'MALICIOUS-FORM',
        'admission_remarks' => 'MALICIOUS-REMARK-OVERWRITE',
        'gender' => 'Female',
        'dob' => '2005-04-12',
        'cnic' => '12345-6789012-3',
        'address' => '123 Academic Way',
        'class_name' => '2nd Year',
        'section' => 'Z',
        'shift' => 'Evening',
        'session_id' => $sessIdA2,
        'fee_plan_id' => $planIdA2,
        'email' => "alice_{$suffix}@example.invalid",
        'phone' => '+923001234567',
        'parent_phone' => '+923007654321',
        'enrollment_date' => $businessDate,
        'previous_academic_record_status' => 'complete',
        'ssc_exam_passed' => 'CHANGED_SSC',
        'docs_photographs' => '0'
    ], [], null, false, $emailA, false);
    assertTest(($academicUpdate['status'] ?? '') === 'success', "Academic-context student update succeeds for normal profile fields");
    $guardStmt = $conn->prepare("SELECT name, roll_no, session_id, class_name, section, shift, fee_plan_id, admission_form_no, previous_academic_record_status, ssc_exam_passed, docs_photographs FROM students WHERE institution_id = ? AND id = ?");
    $guardStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $guardStmt->execute();
    $guarded = $guardStmt->get_result()->fetch_assoc();
    $guardStmt->close();
    assertTest(($guarded['name'] ?? '') === 'Alice Academic Edit', "Academic-context update can save ordinary profile fields");
    assertTest(($guarded['roll_no'] ?? '') === $rollNoA1, "Academic-context update preserves roll number");
    assertTest((int)($guarded['session_id'] ?? 0) === $sessIdA, "Academic-context update preserves academic session");
    assertTest(($guarded['class_name'] ?? '') === '1st Year', "Academic-context update preserves class");
    assertTest(($guarded['section'] ?? '') === 'A', "Academic-context update preserves section");
    assertTest(($guarded['shift'] ?? '') !== 'Evening', "Academic-context update preserves shift");
    assertTest((int)($guarded['fee_plan_id'] ?? 0) === $planIdA2, "Academic-context update preserves fee package");
    assertTest(($guarded['admission_form_no'] ?? '') === $formNoA1, "Academic-context update preserves Admission/Form No");
    assertTest(($guarded['previous_academic_record_status'] ?? '') === 'pending', "Academic-context update preserves previous academic status");
    assertTest(($guarded['ssc_exam_passed'] ?? '') === 'ORIGINAL_SSC', "Academic-context update ignores previous academic detail changes");
    assertTest((int)($guarded['docs_photographs'] ?? 0) === 1, "Academic-context update ignores document checklist changes");
    $admGuardStmt = $conn->prepare("SELECT roll_number, academic_session_id, class_name, section, shift, concession_type, remarks FROM student_admissions WHERE institution_id = ? AND student_id = ? ORDER BY id DESC LIMIT 1");
    $admGuardStmt->bind_param('ii', $instIdA, $rowA1['id']);
    $admGuardStmt->execute();
    $admGuarded = $admGuardStmt->get_result()->fetch_assoc();
    $admGuardStmt->close();
    assertTest(($admGuarded['roll_number'] ?? '') === $rollNoA1, "Academic-context update preserves lifecycle roll number");
    assertTest((int)($admGuarded['academic_session_id'] ?? 0) === $sessIdA, "Academic-context update preserves lifecycle session");
    assertTest(($admGuarded['section'] ?? '') === 'A', "Academic-context update preserves lifecycle section");
    assertTest(($admGuarded['shift'] ?? '') !== 'Evening', "Academic-context update preserves lifecycle shift");
    assertTest(($admGuarded['concession_type'] ?? 'None') !== 'Full', "Academic-context update preserves lifecycle concession");
    assertTest(($admGuarded['remarks'] ?? '') === 'DEV_TEST approved fee promise for this admission.', "Academic-context update preserves admission remarks");

    $uploadRoll = "ROLL-IMG-{$suffix}";
    $tmpPng = tempnam(sys_get_temp_dir(), 'student-photo-') . '.png';
    file_put_contents($tmpPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII='));
    $resPhoto = $serviceA->addStudent([
        'roll_no' => $uploadRoll,
        'name' => 'Image Upload Student',
        'enrollment_date' => $businessDate
    ], [
        'student_image' => [
            'name' => 'student.png',
            'type' => 'image/png',
            'tmp_name' => $tmpPng,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tmpPng)
        ]
    ], null, false, $emailA);
    assertTest(($resPhoto['status'] ?? '') === 'success', "Student registration accepts secure profile photograph upload");

    $imgStmt = $conn->prepare("SELECT student_image FROM students WHERE institution_id = ? AND roll_no = ?");
    $imgStmt->bind_param('is', $instIdA, $uploadRoll);
    $imgStmt->execute();
    $imageName = (string)($imgStmt->get_result()->fetch_assoc()['student_image'] ?? '');
    $imgStmt->close();
    assertTest($imageName !== '' && $imageName !== 'student_default.png' && file_exists(__DIR__ . '/../uploads/student_images/' . basename($imageName)), "Uploaded student image saved to student_images storage");
    assertTest(AttachmentService::resolveFilePath($imageName) !== null, "Uploaded student image resolves for profile display");

    // --------------------------------------------------------------------------
    // 3. Validation Rules
    // --------------------------------------------------------------------------
    // Empty roll number
    $resBadRoll = $serviceA->addStudent([
        'roll_no' => '',
        'name' => 'Bad Roll Student'
    ], [], null, false, $emailA);
    assertTest(($resBadRoll['status'] ?? '') === 'error', "Validation rejects empty roll number");

    // Invalid roll number characters
    $resInvalidRoll = $serviceA->addStudent([
        'roll_no' => 'ROLL#@!',
        'name' => 'Invalid Characters'
    ], [], null, false, $emailA);
    assertTest(($resInvalidRoll['status'] ?? '') === 'error', "Validation rejects roll number with special characters");

    // Empty name
    $resBadName = $serviceA->addStudent([
        'roll_no' => "VALID-{$suffix}",
        'name' => ''
    ], [], null, false, $emailA);
    assertTest(($resBadName['status'] ?? '') === 'error', "Validation rejects empty student name");

    $resMissingFormVoucher = $serviceA->addStudent([
        'roll_no' => "FORM-REQUIRED-{$suffix}",
        'name' => 'Missing Form Voucher',
        'require_placement' => 1,
    ], [], null, false, $emailA);
    assertTest(
        ($resMissingFormVoucher['status'] ?? '') === 'error'
        && str_contains((string)($resMissingFormVoucher['message'] ?? ''), 'paid Admission Form Voucher'),
        "Provisional admission requires a paid Admission Form Voucher"
    );

    // Duplicate roll number within same tenant
    $resDup = $serviceA->addStudent([
        'roll_no' => $rollNoA1,
        'name' => 'Duplicate Person'
    ], [], null, false, $emailA);
    assertTest(($resDup['status'] ?? '') === 'error', "Duplicate roll number within same tenant is rejected");

    // Same roll number in different tenant (Tenant B) is PERMITTED (Tenant isolation)
    $resB1 = $serviceB->addStudent([
        'roll_no' => $rollNoA1,
        'name' => 'Bob Builder',
        'fee_plan_id' => $planIdB,
        'enrollment_date' => $businessDate
    ], [], null, false, $emailB);
    assertTest(($resB1['status'] ?? '') === 'success', "Same roll number in distinct Tenant B is accepted (strict tenant isolation)");

    // Cross-tenant fee package assignment (Tenant A trying to use Tenant B's package)
    $resCrossPlan = $serviceA->addStudent([
        'roll_no' => "ROLL-CROSS-{$suffix}",
        'name' => 'Cross Plan Student',
        'fee_plan_id' => $planIdB // From Tenant B!
    ], [], null, false, $emailA);
    assertTest(($resCrossPlan['status'] ?? '') === 'error', "Tenant A blocked from assigning Tenant B's fee plan (cross-tenant rejection)");

    // --------------------------------------------------------------------------
    // 4. CSV Import with profile fields and multiple fee packages
    // --------------------------------------------------------------------------
    $importRoll = "CSV-A1-{$suffix}";
    $csvPath = tempnam(sys_get_temp_dir(), 'student-import-');
    $csvHandle = fopen($csvPath, 'w');
    fputcsv($csvHandle, [
        'Roll No', 'Name', 'Father Name', 'Father CNIC', 'Father Profession', 'Religion', 'Admission/Form No',
        'Gender', 'DOB', 'Address', 'CNIC', 'Phone', 'Parent Phone', 'Class', 'Section', 'Email',
        'Technology', 'Program Group', 'Enrollment Date',
        'Fee Package 1', 'Billing Mode 1', 'Installments 1', 'First Due Date 1',
        'Fee Package 2', 'Billing Mode 2', 'Installments 2', 'First Due Date 2'
    ]);
    fputcsv($csvHandle, [
        $importRoll, 'Csv Import Student', 'Csv Father', '42101-7654321-0', 'Business Owner', 'Islam', "CSV-FORM-{$suffix}",
        'Male', '2005-08-20', 'Import Street', '42101-9999999-9', '+923001111111', '+923002222222', '1st Year', 'A', "csv_{$suffix}@example.invalid",
        '', '', $businessDate,
        $planNameA, 'one_time', '', $businessDate,
        $planNameA, 'annual', '', $businessDate
    ]);
    fclose($csvHandle);

    $importRes = $serviceA->importCsv([
        'name' => 'students.csv',
        'type' => 'text/csv',
        'tmp_name' => $csvPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($csvPath)
    ], null, false, $emailA, [], []);
    @unlink($csvPath);

    assertTest(($importRes['status'] ?? '') === 'success' && (int)($importRes['imported'] ?? 0) === 0, "CSV import rejects duplicate fee plan columns safely");
    assertTest(str_contains(implode(' ', $importRes['details'] ?? []), 'Duplicate fee package assignment'), "CSV import reports duplicate package reason");

    $importRoll = "CSV-A2-{$suffix}";
    $csvPath = tempnam(sys_get_temp_dir(), 'student-import-');
    $csvHandle = fopen($csvPath, 'w');
    fputcsv($csvHandle, [
        'Roll No', 'Name', 'Father Name', 'Father CNIC', 'Father Profession', 'Religion', 'Admission/Form No',
        'Gender', 'DOB', 'Address', 'CNIC', 'Phone', 'Parent Phone', 'Class', 'Section', 'Email',
        'Technology', 'Program Group', 'Enrollment Date',
        'Fee Plan 1', 'Billing Mode 1', 'Installments 1', 'First Due Date 1',
        'Fee Plan 2', 'Billing Mode 2', 'Installments 2', 'First Due Date 2'
    ]);
    fputcsv($csvHandle, [
        $importRoll, 'Csv Import Student', 'Csv Father', '42101-7654321-0', 'Business Owner', 'Islam', "CSV-FORM-{$suffix}",
        'Male', '2005-08-20', 'Import Street', '42101-9999999-9', '+923001111111', '+923002222222', '1st Year', 'A', "csv2_{$suffix}@example.invalid",
        '', '', $businessDate,
        $planNameA, 'one_time', '', $businessDate,
        $planNameA2, 'installments', '8', $businessDate
    ]);
    fclose($csvHandle);

    $importRes = $serviceA->importCsv([
        'name' => 'students.csv',
        'type' => 'text/csv',
        'tmp_name' => $csvPath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($csvPath)
    ], null, false, $emailA, [], []);
    @unlink($csvPath);

    assertTest(($importRes['status'] ?? '') === 'success' && (int)($importRes['imported'] ?? 0) === 1, "CSV import accepts new profile fields and fee package assignment columns");
    assertTest(str_contains(implode(' ', $importRes['details'] ?? []), "Row 2 imported: {$importRoll}"), "CSV import reports successful row details");

    $impStmt = $conn->prepare("SELECT id, father_cnic, father_profession, religion, admission_form_no, fee_plan_id FROM students WHERE institution_id = ? AND roll_no = ?");
    $impStmt->bind_param('is', $instIdA, $importRoll);
    $impStmt->execute();
    $importedStudent = $impStmt->get_result()->fetch_assoc();
    $impStmt->close();

    assertTest(($importedStudent['father_cnic'] ?? '') === '42101-7654321-0', "CSV import persisted Father CNIC");
    assertTest(($importedStudent['father_profession'] ?? '') === 'Business Owner', "CSV import persisted Father Profession");
    assertTest(($importedStudent['religion'] ?? '') === 'Islam', "CSV import persisted Religion");
    assertTest(($importedStudent['admission_form_no'] ?? '') === "CSV-FORM-{$suffix}", "CSV import persisted Admission/Form No");
    assertTest((int)($importedStudent['fee_plan_id'] ?? 0) === $planIdA2, "CSV import persisted tuition plan as primary fee plan ID");

    $assignmentStmt = $conn->prepare("SELECT COUNT(*) AS total FROM student_fee_plan_assignments WHERE institution_id = ? AND student_id = ?");
    $assignmentStmt->bind_param('ii', $instIdA, $importedStudent['id']);
    $assignmentStmt->execute();
    $assignmentCount = (int)($assignmentStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $assignmentStmt->close();
    assertTest($assignmentCount === 2, "CSV import created both student fee package assignments");

    $invoiceStmt = $conn->prepare("SELECT COUNT(*) AS total FROM fee_invoices WHERE institution_id = ? AND student_id = ?");
    $invoiceStmt->bind_param('ii', $instIdA, $importedStudent['id']);
    $invoiceStmt->execute();
    $invoiceCount = (int)($invoiceStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $invoiceStmt->close();
    assertTest($invoiceCount === 2, "CSV import generated the admission invoice and only the currently due tuition installment");

    // Queue badges and rows must use the same lifecycle session identity.
    $historicalImportKey = "DEV_TEST_SESSION_SCOPE_{$suffix}";
    $historicalRoll = "HIST-{$suffix}";
    $historicalStmt = $conn->prepare("
        INSERT INTO student_admissions (
            institution_id, student_id, roll_number, academic_session_id,
            department_id, technology_id, class_name, section, admission_type,
            shift, status, admission_date, legacy_import_key
        ) VALUES (?, ?, ?, ?, ?, ?, '1st Year', 'A', 'regular', 'Morning', 'frozen', CURDATE(), ?)
    ");
    $historicalStmt->bind_param(
        'iisiiis',
        $instIdA,
        $rowA1['id'],
        $historicalRoll,
        $sessIdA2,
        $deptIdA,
        $techIdA,
        $historicalImportKey
    );
    $historicalStmt->execute();
    $historicalAdmissionId = (int)$conn->insert_id;
    $historicalStmt->close();

    $sessionScopedCounts = $serviceA->getAdmissionQueueCounts($sessIdA2, [], false);
    $sessionScopedRows = $serviceA->getStudentsPaginated([
        'context' => 'admission',
        'admission_queue' => 'confirmed',
        'session' => $sessIdA2,
        'limit' => 24,
    ], [], false);
    $sessionScopedStudentIds = array_map('intval', array_column($sessionScopedRows['students'] ?? [], 'id'));
    assertTest(
        in_array((int)$rowA1['id'], $sessionScopedStudentIds, true),
        "Admission queue rows use the selected lifecycle session instead of the student master session"
    );
    assertTest(
        (int)($sessionScopedCounts['confirmed'] ?? 0) === count($sessionScopedStudentIds),
        "Admission queue badge count matches rows for the selected lifecycle session"
    );
    $morningShiftRows = $serviceA->getStudentsPaginated([
        'context' => 'admission',
        'admission_queue' => 'confirmed',
        'session' => $sessIdA2,
        'shift' => 'Morning',
        'limit' => 24,
    ], [], false);
    $eveningShiftRows = $serviceA->getStudentsPaginated([
        'context' => 'admission',
        'admission_queue' => 'confirmed',
        'session' => $sessIdA2,
        'shift' => 'Evening',
        'limit' => 24,
    ], [], false);
    assertTest(
        in_array((int)$rowA1['id'], array_map('intval', array_column($morningShiftRows['students'] ?? [], 'id')), true)
        && !in_array((int)$rowA1['id'], array_map('intval', array_column($eveningShiftRows['students'] ?? [], 'id')), true),
        "Student shift filter uses the selected session admission placement"
    );
    $historicalRow = array_values(array_filter(
        $sessionScopedRows['students'] ?? [],
        fn(array $row): bool => (int)($row['id'] ?? 0) === (int)$rowA1['id']
    ))[0] ?? [];
    assertTest(!empty($historicalRow['historical_admission']), "Historical session row is marked read-only");
    $historicalEdit = $serviceA->updateStudent([
        'student_id' => (int)$rowA1['id'],
        'admission_id' => $historicalAdmissionId,
        'roll_no' => $rollNoA1,
        'name' => 'Historical Mutation Attempt',
        'class_name' => '1st Year',
        'section' => 'A',
        'shift' => 'Morning',
        'session_id' => $sessIdA2,
        'technology_id' => $techIdA,
        'enrollment_date' => $businessDate,
    ], [], null, false, $emailA, true);
    assertTest(
        ($historicalEdit['status'] ?? '') === 'error'
        && str_contains((string)($historicalEdit['message'] ?? ''), 'read-only'),
        "Student update service rejects edits submitted from a historical admission row"
    );

    // --------------------------------------------------------------------------
    // 5. Routing Helper & File Integrity Assertions
    // --------------------------------------------------------------------------
    $cleanRoute = getCleanModuleRoute('student_create.php');
    assertTest($cleanRoute === 'students/create', "getCleanModuleRoute('student_create.php') maps to 'students/create'");

    assertTest(file_exists(__DIR__ . '/../student_management/student_create.php'), "Dedicated controller student_create.php exists");
    assertTest(file_exists(__DIR__ . '/../student_management/views/students/create_layout.php'), "Dedicated view create_layout.php exists");
    assertTest(file_exists(__DIR__ . '/../student_management/assets/js/student_create.js'), "Dedicated JavaScript student_create.js exists");

    // Verify the admission list starts from form vouchers instead of direct creation.
    $filtersContent = file_get_contents(__DIR__ . '/../student_management/views/students/filters.php');
    assertTest(strpos($filtersContent, 'admission-form-vouchers') === false, "Students header omits the duplicate Admission Intake button");
    assertTest(strpos($filtersContent, 'student_create.php') === false, "filters.php does not expose direct student creation");
    assertTest(strpos($filtersContent, 'id="addStudentCollapse"') === false, "filters.php has retired the inline addStudentCollapse accordion");
    assertTest(strpos($filtersContent, 'id="shiftFilter"') !== false, "Students page renders the shift filter");

    $studentCreateController = file_get_contents(__DIR__ . '/../student_management/student_create.php');
    assertTest(strpos($studentCreateController, 'Direct student creation is disabled') !== false, "Legacy student create controller blocks direct admission submission");
    assertTest(strpos($studentCreateController, 'admissions/provisional?voucher_ref=') !== false, "Legacy voucher links redirect to provisional admission");

    $studentTableContent = file_get_contents(__DIR__ . '/../student_management/views/students/student_table.php');
    $studentStylesContent = file_get_contents(__DIR__ . '/../student_management/assets/css/students.css');
    assertTest(strpos($studentTableContent, 'js-admission-queue-filter') !== false, "Admission page renders work queue filters and counts");
    assertTest(strpos($studentTableContent, 'sbte-summary-grid mb-4 admission-queue-filters') !== false, "Admission work queues reuse the responsive student summary card layout");
    assertTest(strpos($studentTableContent, 'sbte-summary-card is-') !== false, "Admission work queue filters render as summary cards");
    assertTest(strpos($studentTableContent, 'admission-form-vouchers') !== false, "Empty-state guidance still links to admission form vouchers");
    assertTest(strpos($studentTableContent, 'admission-readiness') !== false, "Admission list renders the readiness checklist");
    assertTest(strpos($studentTableContent, 'admission-payment-progress') !== false, "Admission list renders required payment progress");
    assertTest(strpos($studentTableContent, 'Collect Payment') !== false, "Admission list links to Finance payment collection");
    assertTest(strpos($studentTableContent, 'View / Print Challans') !== false, "Admission list links to the generated challan bundle");
    assertTest(strpos($studentTableContent, 'js-btn-edit-missing-details') !== false, "Admission list provides an edit-missing-details action");
    assertTest(strpos($studentTableContent, 'Historical Record (read-only)') !== false, "Admission list disables editing for historical lifecycle rows");
    assertTest(
        strpos($studentStylesContent, 'max-height: min(430px, calc(100vh - 32px));') !== false
        && strpos($studentStylesContent, 'overscroll-behavior: contain;') !== false,
        "Student action menu keeps every action inside a compact viewport-contained scroller"
    );

    $editStudentModalContent = file_get_contents(__DIR__ . '/../student_management/views/students/modals/edit_student_modal.php');
    $studentsLayoutContent = file_get_contents(__DIR__ . '/../student_management/views/students/students_layout.php');
    assertTest(strpos($editStudentModalContent, 'Personal Details') !== false, "Missing-details modal renders Personal Details");
    assertTest(strpos($editStudentModalContent, 'Father / Guardian Details') !== false, "Missing-details modal renders Father / Guardian Details");
    assertTest(strpos($editStudentModalContent, 'Academic Placement &amp; Enrollment') !== false, "Missing-details modal renders Academic Placement and Enrollment");
    assertTest(strpos($editStudentModalContent, 'Previous Academic Record') !== false, "Missing-details modal renders Previous Academic Record");
    assertTest(strpos($editStudentModalContent, 'Documents Submitted') !== false, "Missing-details modal renders Documents Submitted");
    assertTest(strpos($editStudentModalContent, 'Record Information') !== false, "Missing-details modal groups system record information");
    assertTest(strpos($editStudentModalContent, 'id="edit_image_input"') !== false, "Missing-details modal provides photograph upload");
    assertTest(strpos($editStudentModalContent, 'id="btnOpenEditStudentCamera"') !== false, "Missing-details modal provides live photograph capture");
    assertTest(strpos($editStudentModalContent, 'Email Address <span class="fw-normal text-muted">(Optional)</span>') !== false, "Missing-details modal labels student email as optional");
    assertTest(strpos($studentsLayoutContent, 'assets/vendors/cropperjs/cropper.min.js') !== false, "Student directory loads the local photo cropper dependency");
    assertTest(strpos($studentsLayoutContent, 'assets/js/student_photo_edit.js') !== false, "Student directory loads the edit photo capture controller");

    $studentsJsContent = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js');
    $previewServiceContent = file_get_contents(__DIR__ . '/../includes/PreviewService.php');
    assertTest(strpos($studentsJsContent, "addInput('context'") !== false, "Student export submits its page context");
    assertTest(strpos($studentsJsContent, "addInput('admission_queue'") !== false, "Student export submits the selected admission queue");
    assertTest(strpos($studentsJsContent, "addInput('academic_record'") !== false, "Student export submits the academic-record filter");
    assertTest(strpos($studentsJsContent, "addInput('shift'") !== false, "Student export submits the shift filter");
    assertTest(strpos($previewServiceContent, "'context' => \$params['context']") !== false, "Preview service forwards student context");
    assertTest(strpos($previewServiceContent, "'admission_queue' => \$params['admission_queue']") !== false, "Preview service forwards the admission queue");
    assertTest(strpos($previewServiceContent, "'academic_record' => \$params['academic_record']") !== false, "Preview service forwards the academic-record filter");
    assertTest(strpos($previewServiceContent, "'shift' => \$params['shift']") !== false, "Preview service forwards the shift filter");

    // Verify .htaccess rewrite rules
    $htaccessContent = file_get_contents(__DIR__ . '/../.htaccess');
    assertTest(strpos($htaccessContent, '^students/create$') !== false, ".htaccess defines ^students/create$ rewrite rule");
    assertTest(strpos($htaccessContent, '^students/add$') !== false, ".htaccess defines ^students/add$ rewrite alias");

} finally {
    // --------------------------------------------------------------------------
    // Teardown: Clean up test records
    // --------------------------------------------------------------------------
    echo "\nCleaning up test records...\n";
    $imgCleanupRes = $conn->query("SELECT student_image FROM students WHERE institution_id IN ($instIdA, $instIdB) AND student_image IS NOT NULL AND student_image != '' AND student_image != 'student_default.png'");
    while ($imgCleanupRes && ($imgRow = $imgCleanupRes->fetch_assoc())) {
        $imgPath = __DIR__ . '/../uploads/student_images/' . basename((string)$imgRow['student_image']);
        if (is_file($imgPath)) @unlink($imgPath);
    }
    $conn->query("DELETE FROM student_fee_plan_assignments WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM fee_invoice_items WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM fee_invoices WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM student_admission_status_history WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM student_admissions WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM users WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM students WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM technologies WHERE dept_id = $deptIdA");
    $conn->query("DELETE FROM departments WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM fee_plans WHERE institution_id IN ($instIdA, $instIdB)");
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
