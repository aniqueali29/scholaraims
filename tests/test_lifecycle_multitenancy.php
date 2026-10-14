<?php
date_default_timezone_set('Asia/Karachi');
/**
 * Automated Multi-Tenancy Isolation Test Suite for Admission Lifecycle
 * TARGET: `scholaraims_lifecycle_test` ONLY
 * Verifies strict tenant boundary enforcement across all lifecycle services.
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

echo "===============================================================================\n";
echo "       ScholarAIMS — Admission Lifecycle Multi-Tenancy Isolation Suite         \n";
echo "===============================================================================\n";
echo "Active Database: $currentDb (GUARD VERIFIED [OK])\n";
echo "Timestamp:       " . date('Y-m-d H:i:s') . "\n\n";

$testsPassed = 0;
$testsTotal = 0;

function assertIsolation(string $testName, bool $condition, string $detail = '') {
    global $testsPassed, $testsTotal;
    $testsTotal++;
    if ($condition) {
        $testsPassed++;
        echo str_pad($testName, 58, ".") . " [\033[32mPASS\033[0m] $detail\n";
    } else {
        echo str_pad($testName, 58, ".") . " [\033[31mFAIL\033[0m] $detail\n";
    }
}

// Setup Fixtures for Institution 1 and Institution 2
$inst1 = 1;
$inst2 = 2;

// Check if institution 2 exists in `institutions` table, if not create temporary test institution
$inst2Check = $conn->query("SELECT id FROM institutions WHERE id = $inst2");
$createdInst2 = false;
if ($inst2Check->num_rows === 0) {
    $conn->query("INSERT INTO institutions (id, name, code, is_active, created_at) VALUES ($inst2, 'DEV_TEST Secondary Institution', 'TEST2', 1, CURRENT_TIMESTAMP)");
    $createdInst2 = true;
}

// Also ensure Department and Technology exist for Inst 2
$dept2Res = $conn->query("SELECT id FROM departments WHERE institution_id = $inst2 LIMIT 1");
if ($dept2Res->num_rows > 0) {
    $dept2Id = (int)$dept2Res->fetch_assoc()['id'];
} else {
    $conn->query("INSERT INTO departments (institution_id, name) VALUES ($inst2, 'DEV_TEST Dept 2')");
    $dept2Id = $conn->insert_id;
}

$tech2Res = $conn->query("SELECT id FROM technologies WHERE dept_id = $dept2Id LIMIT 1");
if ($tech2Res->num_rows > 0) {
    $tech2Id = (int)$tech2Res->fetch_assoc()['id'];
} else {
    $conn->query("INSERT INTO technologies (dept_id, name, code) VALUES ($dept2Id, 'DEV_TEST Tech 2', 'TT2')");
    $tech2Id = $conn->insert_id;
}

$session2Res = $conn->query("SELECT id FROM academic_sessions WHERE institution_id = $inst2 LIMIT 1");
if ($session2Res->num_rows > 0) {
    $session2Id = (int)$session2Res->fetch_assoc()['id'];
} else {
    $conn->query("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES ($inst2, 'DEV_TEST Session 2', 'DEV_TEST Session 2', 1)");
    $session2Id = $conn->insert_id;
}

// 1. Create Student A + Admission A under Institution 1
$roll1 = "DEV_TEST_M1_" . substr(md5(uniqid()), 0, 6);
$conn->query("INSERT INTO students (institution_id, roll_no, name, session_id, department_id, technology_id, class_name, section, shift, status) VALUES ($inst1, '$roll1', 'Student Inst 1', 1, 1, 1, 'First Year', 'A', 'Morning', 'active')");
$student1Id = $conn->insert_id;

$conn->query("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key) VALUES ($inst1, $student1Id, '$roll1', 1, 1, 1, 'First Year', 'A', 'regular', 'Morning', 'active', CURDATE(), 'test:multi:fixture:1:" . uniqid() . "')");
$admission1Id = $conn->insert_id;

// 2. Create Student B + Admission B under Institution 2
$roll2 = "DEV_TEST_M2_" . substr(md5(uniqid()), 0, 6);
$conn->query("INSERT INTO students (institution_id, roll_no, name, session_id, department_id, technology_id, class_name, section, shift, status) VALUES ($inst2, '$roll2', 'Student Inst 2', $session2Id, $dept2Id, $tech2Id, 'First Year', 'A', 'Morning', 'active')");
$student2Id = $conn->insert_id;

$conn->query("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key) VALUES ($inst2, $student2Id, '$roll2', $session2Id, $dept2Id, $tech2Id, 'First Year', 'A', 'regular', 'Morning', 'active', CURDATE(), 'test:multi:fixture:2:" . uniqid() . "')");
$admission2Id = $conn->insert_id;

echo "Fixtures initialized:\n";
echo "  Institution 1: Student $student1Id, Admission $admission1Id, Roll $roll1\n";
echo "  Institution 2: Student $student2Id, Admission $admission2Id, Roll $roll2\n\n";

// Instantiate services scoped to Institution 1
$admSvc1 = new StudentAdmissionService($conn, $inst1);
$lifecycleSvc1 = new AdmissionLifecycleService($conn, $inst1);
$transferSvc1 = new AdmissionTransferService($conn, $inst1);
$refundSvc1 = new AdmissionRefundService($conn, $inst1);

// Test 1: Inst 1 querying Inst 2 admission by ID
$res = $admSvc1->getAdmission($admission2Id);
assertIsolation("1. Inst 1 cannot read Inst 2 admission record", $res === null, "Result is null");

// Test 2: Inst 1 querying Inst 2 active admission by student ID
$res = $admSvc1->getActiveAdmissionForStudent($student2Id);
assertIsolation("2. Inst 1 cannot read Inst 2 active admission", $res === null, "Result is null");

// Test 3: Inst 1 querying Inst 2 student admission history
$res = $admSvc1->getAdmissionsForStudent($student2Id);
assertIsolation("3. Inst 1 cannot read Inst 2 admission timeline", empty($res), "Result is empty array");

// Test 4: Inst 1 querying Inst 2 status history
$res = $admSvc1->getAdmissionStatusHistory($admission2Id);
assertIsolation("4. Inst 1 cannot read Inst 2 status history", empty($res), "Result is empty array");

// Test 5: Inst 1 querying Inst 2 roll history
$res = $admSvc1->getAdmissionRollHistory($admission2Id);
assertIsolation("5. Inst 1 cannot read Inst 2 roll history", empty($res), "Result is empty array");

// Test 6: Inst 1 querying Inst 2 refunds
$res = $refundSvc1->getAdmissionRefunds($admission2Id);
assertIsolation("6. Inst 1 cannot read Inst 2 refunds", empty($res), "Result is empty array");

// Test 7: Inst 1 attempting to freeze Inst 2 admission
$res = $lifecycleSvc1->freezeAdmission($admission2Id, ['reason' => 'Unauthorized freeze'], 1);
assertIsolation("7. Inst 1 cannot freeze Inst 2 admission", $res['success'] === false && $res['error'] === 'ADMISSION_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 8: Inst 1 attempting to cancel Inst 2 admission
$res = $lifecycleSvc1->cancelAdmission($admission2Id, ['reason' => 'Unauthorized cancel'], 1);
assertIsolation("8. Inst 1 cannot cancel Inst 2 admission", $res['success'] === false && $res['error'] === 'ADMISSION_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 9: Inst 1 attempting to mark dropout on Inst 2 admission
$res = $lifecycleSvc1->dropoutAdmission($admission2Id, ['reason' => 'Unauthorized dropout'], 1);
assertIsolation("9. Inst 1 cannot mark dropout on Inst 2", $res['success'] === false && $res['error'] === 'ADMISSION_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 10: Inst 1 attempting to mark complete on Inst 2 admission
$res = $lifecycleSvc1->completeAdmission($admission2Id, ['reason' => 'Unauthorized complete'], 1);
assertIsolation("10. Inst 1 cannot mark complete on Inst 2", $res['success'] === false && $res['error'] === 'ADMISSION_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 10b: Inst 1 attempting to resume Inst 2 admission
$res = $lifecycleSvc1->resumeAdmission($admission2Id, ['reason' => 'Unauthorized resume'], 1);
assertIsolation("10b. Inst 1 cannot resume Inst 2 admission", $res['success'] === false && $res['error'] === 'ADMISSION_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 10c: Inst 1 attempting administrative reinstatement on Inst 2 admission
$res = $lifecycleSvc1->administrativeReinstate($admission2Id, ['reason' => 'Unauthorized reinstate'], 1, 'super_admin');
assertIsolation("10c. Inst 1 cannot reinstate Inst 2 admission", $res['success'] === false && $res['error'] === 'ADMISSION_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 10d: Inst 1 attempting to readmit Inst 2 student
$res = $lifecycleSvc1->readmitStudent($student2Id, ['new_session_id' => 1, 'new_department_id' => 1, 'new_technology_id' => 1, 'class_name' => 'First Year', 'section' => 'A'], 1);
assertIsolation("10d. Inst 1 cannot readmit Inst 2 student", $res['success'] === false && ($res['error'] === 'STUDENT_NOT_FOUND' || $res['error'] === 'ADMISSION_NOT_FOUND'), "Error: " . ($res['error'] ?? 'none'));

// Test 11: Inst 1 attempting to transfer technology on Inst 2 admission
$res = $transferSvc1->transferTechnology($admission2Id, ['new_technology_id' => 1], 1);
assertIsolation("11. Inst 1 cannot transfer technology on Inst 2", $res['success'] === false, "Error: " . ($res['error'] ?? 'none'));

// Test 12: Inst 1 attempting to transfer shift on Inst 2 admission
$res = $transferSvc1->transferShift($admission2Id, ['new_shift' => 'Evening'], 1);
assertIsolation("12. Inst 1 cannot transfer shift on Inst 2", $res['success'] === false && $res['error'] === 'ADMISSION_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 13: Inst 1 attempting direct to regular transfer on Inst 2 admission
$res = $transferSvc1->directToRegular($admission2Id, ['reason' => 'Unauthorized d2r'], 1);
assertIsolation("13. Inst 1 cannot convert direct-to-regular on Inst 2", $res['success'] === false && $res['error'] === 'ADMISSION_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 14: Inst 1 attempting to change roll number on Inst 2 admission
$res = $transferSvc1->changeRollNumber($admission2Id, 'DEV_HACK_ROLL', 'Malicious roll change', 'roll_change', 1);
assertIsolation("14. Inst 1 cannot change roll number on Inst 2", $res['success'] === false && $res['error'] === 'ADMISSION_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 15: Inst 1 attempting to issue refund on Inst 2 admission
$res = $refundSvc1->issueRefund($admission2Id, ['amount' => 5000, 'reason' => 'Malicious refund'], 1);
assertIsolation("15. Inst 1 cannot issue refund on Inst 2", $res['success'] === false && $res['error'] === 'ADMISSION_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 16: Cross-tenant foreign key injection (Inst 1 admission with Inst 2 technology)
$res = $transferSvc1->transferTechnology($admission1Id, ['new_technology_id' => $tech2Id], 1);
assertIsolation("16. Inst 1 cannot transfer to Inst 2 technology", $res['success'] === false && $res['error'] === 'TECH_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 17: Cross-tenant foreign key injection (Inst 1 readmit student with Inst 2 session)
$res = $lifecycleSvc1->readmitStudent($student1Id, ['academic_session_id' => $session2Id], 1);
assertIsolation("17. Inst 1 cannot readmit into Inst 2 session", $res['success'] === false && $res['error'] === 'SESSION_NOT_FOUND', "Error: " . ($res['error'] ?? 'none'));

// Test 18: Reverse check: Inst 2 scoped service attempting to access Inst 1 admission
$admSvc2 = new StudentAdmissionService($conn, $inst2);
$res = $admSvc2->getAdmission($admission1Id);
assertIsolation("18. Inst 2 cannot read Inst 1 admission record", $res === null, "Result is null");

// Verify that admission 2 remained completely untouched
$checkAdm2 = $conn->query("SELECT status, roll_number, technology_id FROM student_admissions WHERE id = $admission2Id")->fetch_assoc();
$intact = ($checkAdm2['status'] === 'active' && $checkAdm2['roll_number'] === $roll2 && (int)$checkAdm2['technology_id'] === $tech2Id);
assertIsolation("19. Inst 2 admission record state remained 100% intact", $intact, "Status: {$checkAdm2['status']}, Roll: {$checkAdm2['roll_number']}");

// Teardown Test Fixtures
$conn->query("DELETE FROM student_admission_roll_history WHERE admission_id IN ($admission1Id, $admission2Id)");
$conn->query("DELETE FROM student_admission_status_history WHERE admission_id IN ($admission1Id, $admission2Id)");
$conn->query("DELETE FROM student_admission_refunds WHERE admission_id IN ($admission1Id, $admission2Id)");
$conn->query("DELETE FROM student_admissions WHERE id IN ($admission1Id, $admission2Id)");
$conn->query("DELETE FROM students WHERE id IN ($student1Id, $student2Id)");
if ($createdInst2) {
    $conn->query("DELETE FROM technologies WHERE id = $tech2Id");
    $conn->query("DELETE FROM departments WHERE id = $dept2Id");
    $conn->query("DELETE FROM academic_sessions WHERE id = $session2Id");
    $conn->query("DELETE FROM institutions WHERE id = $inst2");
}

echo "\n===============================================================================\n";
echo "Multi-Tenancy Isolation Test Results: $testsPassed / $testsTotal Passed\n";
echo "===============================================================================\n";

if ($testsPassed === $testsTotal) {
    echo "\033[32mALL MULTI-TENANCY ISOLATION CHECKS PASSED!\033[0m\n";
    exit(0);
} else {
    echo "\033[31mSOME MULTI-TENANCY CHECKS FAILED!\033[0m\n";
    exit(1);
}
