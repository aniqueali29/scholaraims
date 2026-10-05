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
 * 6. Generation and splitting of installment invoices (installment_no 1..8, installment_count 8, total conservation).
 * 7. Updating student fee package assignments via updateStudent.
 * 8. Backward compatibility when registering with legacy single fee_plan_id.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/StudentFeePlanService.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';

echo "=== Running Multiple Fee Package Assignment & Installments Test Suite ===\n\n";

$passCount = 0;
$failCount = 0;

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
        'enrollment_date' => date('Y-m-d')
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
    $firstDueDate = '2026-09-20';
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

    assertCondition(($resMulti['status'] ?? '') === 'success', "Student registered successfully with multiple fee packages");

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
    assertCondition(empty($admInvoices[0]['installment_no']) && empty($admInvoices[0]['installment_count']), "Admission invoice has no installment metadata (installment_no/count is null)");

    // 2. Tuition Installment Invoices: Should be exactly 8 split invoices
    $tuiInvStmt = $conn->prepare("SELECT id, total_amount, installment_group_id, installment_no, installment_count, due_date, consumer_number FROM fee_invoices WHERE student_id = ? AND fee_plan_id = ? AND institution_id = ? ORDER BY installment_no ASC, id ASC");
    $tuiInvStmt->bind_param('iii', $studentId, $planIdA_Tuition, $instIdA);
    $tuiInvStmt->execute();
    $tuiInvoices = $tuiInvStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $tuiInvStmt->close();

    assertCondition(count($tuiInvoices) === 8, "Tuition invoices are created as exactly 8 split installment invoices");

    $installmentNos = array_map(fn($inv) => (int)$inv['installment_no'], $tuiInvoices);
    assertCondition($installmentNos === [1, 2, 3, 4, 5, 6, 7, 8], "Tuition invoices have installment_no strictly spanning 1..8");

    $allCount8 = true;
    $parentGroupId = $tuiInvoices[0]['installment_group_id'];
    $allSameGroup = !empty($parentGroupId);
    $totalBilledTuition = 0.0;
    foreach ($tuiInvoices as $tInv) {
        if ((int)$tInv['installment_count'] !== 8) $allCount8 = false;
        if ($tInv['installment_group_id'] != $parentGroupId) $allSameGroup = false;
        $totalBilledTuition += (float)$tInv['total_amount'];
    }

    assertCondition($allCount8, "All 8 installment invoices have installment_count = 8");
    assertCondition($allSameGroup, "All 8 installment invoices share consistent installment_group_id ({$parentGroupId})");
    assertCondition(abs($totalBilledTuition - 24000.00) < 0.01, "Sum of 8 installment invoice amounts exactly equals 24000.00 (Total Conservation: {$totalBilledTuition})");

    $voucherCodes = array_column(array_merge($admInvoices, $tuiInvoices), 'consumer_number');
    $expectedVoucherCodes = array_map(fn($n) => $rollMulti . '_' . $n, range(1, 9));
    assertCondition($voucherCodes === $expectedVoucherCodes, "Generated voucher numbers follow roll-based sequence: " . implode(', ', $expectedVoucherCodes));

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

    assertCondition(($updateRes['status'] ?? '') === 'success', "Student assignments updated successfully");

    $updAsgn = $serviceA->getStudentFeePlanAssignments($studentId);
    assertCondition(count($updAsgn) === 1 && (int)$updAsgn[0]['fee_plan_id'] === $planIdA_Tuition && $updAsgn[0]['billing_mode'] === 'annual', "Updated active assignment verified via getStudentFeePlanAssignments");

    // =========================================================================
    // TEST 5: Backward Compatibility with Legacy Single fee_plan_id
    // =========================================================================
    echo "\n--- Test 5: Backward Compatibility (Single fee_plan_id) ---\n";

    $rollLegacy = "ROLL-LEGACY-{$suffix}";
    $resLegacy = $serviceA->addStudent([
        'roll_no' => $rollLegacy,
        'name' => 'Legacy Student',
        'fee_plan_id' => $planIdA_Admission, // Legacy single parameter
        'enrollment_date' => date('Y-m-d')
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
                'first_due_date' => date('Y-m-d')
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
        count($preservedAsgn) === 1 && (int)$preservedAsgn[0]['fee_plan_id'] === $planIdA_Tuition,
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
        'enrollment_date' => date('Y-m-d'),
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
        'enrollment_date' => date('Y-m-d'),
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
    // TEST 12: Deferred Notifications Filtering on Installment Schedule (P1)
    // =========================================================================
    echo "\n--- Test 12: Deferred Notifications Filtering on Installment Schedule ---\n";

    // Gather invoice IDs created for Charlie ($studentId): 1 admission invoice + 8 installment invoices
    $allCreatedInvs = array_merge(
        array_column($admInvoices, 'id'),
        array_column($tuiInvoices, 'id')
    );
    assertCondition(count($allCreatedInvs) === 9, "Student Charlie has exactly 9 created invoices (1 admission + 8 installments)");

    // Dispatch notifications with onlyInitialInstallments = true
    // Because SMTP is not mock-connected, this verifies the target query filtering logic
    $previousMailMode = $_ENV['MAIL_MODE'] ?? getenv('MAIL_MODE');
    $_ENV['MAIL_MODE'] = 'log';
    putenv('MAIL_MODE=log');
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
    assertCondition($deferredCount === 0, "Simulation mode does not report a bundled invoice email as delivered");
    $mailStmt = $conn->prepare("SELECT COUNT(*) AS total FROM email_logs WHERE institution_id = ? AND recipient = ? AND template_key = 'fee_invoice' AND status = 'simulated'");
    $mailStmt->bind_param('is', $instIdA, $studentEmail);
    $mailStmt->execute();
    $simulatedMailCount = (int)($mailStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $mailStmt->close();
    assertCondition($simulatedMailCount === 1, "Deferred registration invoices are bundled into one simulated notification");
    $invoiceIdList = implode(',', array_map('intval', $allCreatedInvs));
    $emailedCount = (int)($conn->query("SELECT COALESCE(SUM(email_sent), 0) AS total FROM fee_invoices WHERE institution_id = {$instIdA} AND id IN ({$invoiceIdList})")->fetch_assoc()['total'] ?? 0);
    assertCondition($emailedCount === 0, "Simulated invoice notifications do not mark invoices as emailed");
    // =========================================================================
    // TEST 13: Database Engine Level Uniqueness Constraint on Active Key (P3)
    // =========================================================================
    echo "\n--- Test 13: Database Engine Level Uniqueness Constraint on Active Key ---\n";

    // Direct SQL insert attempting to bypass application-level check with active status
    $rawDupStmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id, session_id, student_id, fee_plan_id, billing_mode, status) VALUES (?, ?, ?, ?, 'annual', 'active')");
    $rawDupStmt->bind_param('iiii', $instIdA, $sessIdA, $studentId, $planIdA_Tuition);
    $rawDupResult = $rawDupStmt->execute();
    $rawErrno = $conn->errno;
    $rawDupStmt->close();

    assertCondition(!$rawDupResult && $rawErrno === 1062, "Database engine rejects duplicate active assignment with errno 1062 (Unique Key: uniq_sfpa_active_student_plan)");

    // Direct SQL insert with replaced status should succeed because active_unique_key generates NULL
    $rawReplacedStmt = $conn->prepare("INSERT INTO student_fee_plan_assignments (institution_id, session_id, student_id, fee_plan_id, billing_mode, status) VALUES (?, ?, ?, ?, 'annual', 'replaced')");
    $rawReplacedStmt->bind_param('iiii', $instIdA, $sessIdA, $studentId, $planIdA_Tuition);
    $rawReplacedResult = $rawReplacedStmt->execute();
    $rawReplacedStmt->close();

    assertCondition($rawReplacedResult, "Database engine allows multiple inactive/replaced assignments without uniqueness collision");

} finally {
    // Teardown
    echo "\nCleaning up test records...\n";
    if (!empty($createdStudentIds)) {
        $sidList = implode(',', $createdStudentIds);
        $conn->query("DELETE FROM fee_invoice_items WHERE invoice_id IN (SELECT id FROM fee_invoices WHERE student_id IN ($sidList))");
        $conn->query("DELETE FROM fee_invoices WHERE student_id IN ($sidList)");
        $conn->query("DELETE FROM student_fee_plan_assignments WHERE student_id IN ($sidList)");
    }
    $conn->query("DELETE FROM users WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM email_logs WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM students WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM fee_plans WHERE institution_id IN ($instIdA, $instIdB)");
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
