<?php
date_default_timezone_set('Asia/Karachi');
/**
 * Automated Lifecycle Integration Test Suite (Tests 1 to 14)
 * TARGET: `scholaraims_lifecycle_test` ONLY
 */

$targetDb = getenv('LIFECYCLE_TEST_DB') ?: 'scholaraims_lifecycle_test';
$conn = new mysqli('localhost', 'root', '', $targetDb);
if ($conn->connect_error) {
    fwrite(STDERR, "Missing isolated lifecycle database. Run: php tests/run_admission_lifecycle_matrix.php\n");
    exit(1);
}

// Security Guard
$currentDb = $conn->query("SELECT DATABASE()")->fetch_row()[0];
if ($currentDb !== $targetDb) {
    die("FATAL SECURITY GUARD: Connected to '$currentDb' instead of '$targetDb'! Aborting immediately.\n");
}

require_once __DIR__ . '/../includes/StudentAdmissionService.php';
require_once __DIR__ . '/../includes/AdmissionLifecycleService.php';
require_once __DIR__ . '/../includes/AdmissionTransferService.php';
require_once __DIR__ . '/../includes/AdmissionRefundService.php';
require_once __DIR__ . '/../includes/AttendanceService.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';
require_once __DIR__ . '/../includes/StudentCredentialService.php';

echo "===============================================================================\n";
echo "    ScholarAIMS — Admission Lifecycle Integration Test Suite (Phases 19 & 20) \n";
echo "===============================================================================\n";
echo "Active Database: $currentDb (GUARD VERIFIED [OK])\n";
echo "Timestamp:       " . date('Y-m-d H:i:s') . "\n\n";

$institutionId = 1;
$userId = 1;

$admSvc = new StudentAdmissionService($conn, $institutionId, 1);
$lifecycleSvc = new AdmissionLifecycleService($conn, $institutionId, 1);
$transferSvc = new AdmissionTransferService($conn, $institutionId, 1);
$refundSvc = new AdmissionRefundService($conn, $institutionId);
$attSvc = new AttendanceService($conn, $institutionId, 1);
$feeSvc = new FeeInvoiceService($conn, $institutionId, 1);

$results = [];
function recordTest(string $testName, bool $passed, string $details = '') {
    global $results;
    $results[] = ['name' => $testName, 'passed' => $passed, 'details' => $details];
    $statusStr = $passed ? "[\033[32mPASS\033[0m]" : "[\033[31mFAIL\033[0m]";
    echo str_pad($testName, 55, ".") . " $statusStr $details\n";
}

// Helper: Create an isolated test student with an initial active admission, fee invoice, and payment
function createTestStudent(mysqli $conn, int $instId, string $prefix, string $admType = 'regular'): array {
    $roll = $prefix . '_' . substr(md5(uniqid()), 0, 6);
    $name = "DEV_TEST " . $roll;
    
    // 1. Insert student
    $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, session_id, department_id, technology_id, class_name, section, shift, admission_type, status, created_at) VALUES (?, ?, ?, 1, 1, 1, 'First Year', 'A', 'Morning', ?, 'active', CURRENT_TIMESTAMP)");
    $stmt->bind_param("isss", $instId, $roll, $name, $admType);
    $stmt->execute();
    $studentId = $stmt->insert_id;
    $stmt->close();

    // 2. Insert active admission
    $importKey = 'test:lifecycle:suite:' . $roll . ':' . uniqid();
    $admStmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key, remarks, created_at) VALUES (?, ?, ?, 1, 1, 1, 'First Year', 'A', ?, 'Morning', 'active', CURDATE(), ?, 'Automated test admission fixture', CURRENT_TIMESTAMP)");
    $admStmt->bind_param("iisss", $instId, $studentId, $roll, $admType, $importKey);
    $admStmt->execute();
    $admissionId = $admStmt->insert_id;
    $admStmt->close();

    // 3. Status history
    $conn->query("INSERT INTO student_admission_status_history (institution_id, student_id, admission_id, action_type, status_before, status_after, effective_date, new_roll_number, new_session_id, changed_by_user_id) VALUES ($instId, $studentId, $admissionId, 'reactivate', 'new', 'active', CURDATE(), '$roll', 1, 1)");

    // 4. Roll history
    $conn->query("INSERT INTO student_admission_roll_history (institution_id, student_id, admission_id, old_roll_number, new_roll_number, change_type, effective_date, reason, changed_by_user_id) VALUES ($instId, $studentId, $admissionId, '', '$roll', 'initial_allotment', CURDATE(), 'Initial allotment', 1)");

    // 5. Fee invoice & payment
    $invStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status) VALUES (?, 1, ?, 'Test Tuition Fee', CURDATE(), 10000.00, 10000.00, 'paid')");
    $invStmt->bind_param("ii", $instId, $studentId);
    $invStmt->execute();
    $invoiceId = $invStmt->insert_id;
    $invStmt->close();

    $payStmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, payment_date, status) VALUES (?, 1, ?, ?, 10000.00, 'cash', CURDATE(), 'captured')");
    $payStmt->bind_param("iii", $instId, $invoiceId, $studentId);
    $payStmt->execute();
    $paymentId = $payStmt->insert_id;
    $payStmt->close();

    return [
        'student_id' => $studentId,
        'admission_id' => $admissionId,
        'roll_no' => $roll,
        'invoice_id' => $invoiceId,
        'payment_id' => $paymentId
    ];
}

// -------------------------------------------------------------
// TEST 1: Active -> Frozen
// -------------------------------------------------------------
$t1 = createTestStudent($conn, $institutionId, 'TEST1_FRZ');
$res1 = $lifecycleSvc->freezeAdmission($t1['admission_id'], [
    'effective_date' => date('Y-m-d'),
    'reason' => 'Medical leave of absence',
    'fee_treatment' => 'pause_future_billing'
], $userId);

$adm1 = $admSvc->getAdmission($t1['admission_id']);
$isFrozen = ($adm1['status'] === 'frozen' && !empty($adm1['freeze_date']));

// Verify attendance roster excludes frozen student
$roster = $attSvc->getStudentsForAttendance(date('Y-m-d'), 1, 'First Year', 'A', 1);
$foundInRoster = false;
foreach ($roster as $r) {
    if ((int)$r['id'] === $t1['student_id']) { $foundInRoster = true; break; }
}

// Verify billing blocked
$billRes = $feeSvc->createInvoice($t1['student_id'], 'Next Month Fee', 5000.00, date('Y-m-d'), null, 1, 'admin@test.com', ['id' => 1]);
$billingBlocked = ($billRes['status'] === 'error');

// Verify old payments remain intact
$payCount = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE id = {$t1['payment_id']} AND status = 'captured'")->fetch_row()[0];

$t1Pass = ($res1['success'] && $isFrozen && !$foundInRoster && $billingBlocked && $payCount === 1);
recordTest("TEST 1: Active -> Frozen", $t1Pass, "Roster excluded: " . (!$foundInRoster ? 'YES' : 'NO') . ", Billing paused: " . ($billingBlocked ? 'YES' : 'NO') . ", Old payments: INTACT");

// -------------------------------------------------------------
// TEST 2: Frozen -> Resume
// -------------------------------------------------------------
$res2 = $lifecycleSvc->resumeAdmission($t1['admission_id'], [
    'resume_date' => date('Y-m-d'),
    'reason' => 'Medical recovery complete'
], $userId);

$adm2 = $admSvc->getAdmission($t1['admission_id']);
$isResumed = ($adm2['status'] === 'active' && !empty($adm2['resume_date']) && $adm2['roll_number'] === $t1['roll_no']);

// Verify student reappears on active attendance roster
$rosterResumed = $attSvc->getStudentsForAttendance(date('Y-m-d'), 1, 'First Year', 'A', 1);
$foundInRosterResumed = false;
foreach ($rosterResumed as $r) {
    if ((int)$r['id'] === $t1['student_id']) { $foundInRosterResumed = true; break; }
}

$t2Pass = ($res2['success'] && $isResumed && $foundInRosterResumed);
recordTest("TEST 2: Frozen -> Resume", $t2Pass, "Status: active, Roll preserved: YES, Roster resumed: " . ($foundInRosterResumed ? 'YES' : 'NO'));

// -------------------------------------------------------------
// TEST 3: Active -> Cancelled
// -------------------------------------------------------------
$t3 = createTestStudent($conn, $institutionId, 'TEST3_CNC');
$res3 = $lifecycleSvc->cancelAdmission($t3['admission_id'], [
    'cancellation_date' => date('Y-m-d'),
    'cancellation_reason' => 'Relocating to another province'
], $userId);

$adm3 = $admSvc->getAdmission($t3['admission_id']);
$isCancelled = ($adm3['status'] === 'cancelled' && !empty($adm3['cancellation_date']));

// Verify attendance roster excludes cancelled student
$roster3 = $attSvc->getStudentsForAttendance(date('Y-m-d'), 1, 'First Year', 'A', 1);
$foundInRoster3 = false;
foreach ($roster3 as $r) {
    if ((int)$r['id'] === $t3['student_id']) { $foundInRoster3 = true; break; }
}

// Verify payment record preserved
$payCount3 = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE id = {$t3['payment_id']} AND status = 'captured'")->fetch_row()[0];

$t3Pass = ($res3['success'] && $isCancelled && !$foundInRoster3 && $payCount3 === 1);
recordTest("TEST 3: Active -> Cancelled", $t3Pass, "Status: cancelled, Attendance stopped: YES, Payment intact: YES");

// -------------------------------------------------------------
// TEST 4: Cancelled + Refund
// -------------------------------------------------------------
$t4 = createTestStudent($conn, $institutionId, 'TEST4_RFD');
$res4 = $lifecycleSvc->cancelAdmission($t4['admission_id'], [
    'cancellation_date' => date('Y-m-d'),
    'cancellation_reason' => 'Course withdrawal with refund',
    'refund_amount' => 4500.00,
    'refund_method' => 'cheque',
    'refund_reference_no' => 'CHQ-889900'
], $userId);

$refundRows = $refundSvc->getAdmissionRefunds($t4['admission_id']);
$refundCreated = (count($refundRows) === 1 && (float)$refundRows[0]['amount'] === 4500.00);
$pay4Preserved = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE id = {$t4['payment_id']} AND status = 'captured'")->fetch_row()[0];

$t4Pass = ($res4['success'] && $refundCreated && $pay4Preserved === 1);
recordTest("TEST 4: Cancelled + Refund", $t4Pass, "Refund recorded: Rs. 4,500.00, Original payment intact: YES");

// -------------------------------------------------------------
// TEST 5: Cancelled -> Normal Resume (Must FAIL)
// -------------------------------------------------------------
$res5 = $lifecycleSvc->resumeAdmission($t3['admission_id'], [
    'resume_date' => date('Y-m-d')
], $userId);

$t5Pass = (!$res5['success'] && $res5['error'] === 'INVALID_STATE');
recordTest("TEST 5: Cancelled -> Normal Resume (Must FAIL)", $t5Pass, "Correctly rejected transition: " . ($res5['message'] ?? ''));

// -------------------------------------------------------------
// TEST 6: Cancelled -> Super Admin Reinstatement
// -------------------------------------------------------------
// Step 6a: Standard user must fail
$res6a = $lifecycleSvc->administrativeReinstate($t3['admission_id'], [
    'justification' => 'Valid justification text here'
], $userId, 'teacher');
$rejectedUnauthorized = (!$res6a['success'] && $res6a['error'] === 'UNAUTHORIZED');

// Step 6b: Super Admin with empty justification must fail
$res6b = $lifecycleSvc->administrativeReinstate($t3['admission_id'], [
    'justification' => 'Short'
], $userId, 'super_admin');
$rejectedShortJust = (!$res6b['success'] && $res6b['error'] === 'JUSTIFICATION_REQUIRED');

// Step 6c: Super Admin with proper justification succeeds
$res6c = $lifecycleSvc->administrativeReinstate($t3['admission_id'], [
    'justification' => 'Clerical data entry mistake by registrar; student never withdrew.',
    'effective_date' => date('Y-m-d')
], $userId, 'super_admin');

$adm6 = $admSvc->getAdmission($t3['admission_id']);
$reinstatedActive = ($adm6['status'] === 'active');

$t6Pass = ($rejectedUnauthorized && $rejectedShortJust && $res6c['success'] && $reinstatedActive);
recordTest("TEST 6: Super Admin Reinstatement", $t6Pass, "Unauthorized blocked: YES, Min justification enforced: YES, Reinstated: YES");

// -------------------------------------------------------------
// TEST 7: Active -> Dropout
// -------------------------------------------------------------
$t7 = createTestStudent($conn, $institutionId, 'TEST7_DRP');
$res7 = $lifecycleSvc->dropoutAdmission($t7['admission_id'], [
    'effective_date' => date('Y-m-d'),
    'reason' => 'Secured full-time employment',
    'remarks' => 'Student formally withdrew from studies'
], $userId);

$adm7 = $admSvc->getAdmission($t7['admission_id']);
$isDropout = ($adm7['status'] === 'dropped_out');
$pay7Intact = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE id = {$t7['payment_id']} AND status = 'captured'")->fetch_row()[0];

$t7Pass = ($res7['success'] && $isDropout && $pay7Intact === 1);
recordTest("TEST 7: Active -> Dropout", $t7Pass, "Status: dropped_out, Historical payments & records intact: YES");

// -------------------------------------------------------------
// TEST 8: Dropout -> Re-Admission Next Session
// -------------------------------------------------------------
$res8 = $lifecycleSvc->readmitStudent($t7['student_id'], [
    'academic_session_id' => 3, // Later session
    'department_id' => 1,
    'technology_id' => 1,
    'class_name' => 'First Year',
    'roll_number' => 'READM_' . substr(md5(uniqid()), 0, 6),
    'effective_date' => date('Y-m-d'),
    'reason' => 'Re-admitted into new 2026-2027 batch'
], $userId);

$allAdmissions8 = $admSvc->getAdmissionsForStudent($t7['student_id']);
$has2Admissions = (count($allAdmissions8) === 2);
$oldAdm8 = null;
$newAdm8 = null;
foreach ($allAdmissions8 as $a8) {
    if ((int)$a8['id'] === (int)$t7['admission_id']) $oldAdm8 = $a8;
    else $newAdm8 = $a8;
}
$oldAdmClosed = ($oldAdm8 && $oldAdm8['status'] === 're_admitted');
$newAdmActive = ($newAdm8 && $newAdm8['status'] === 'active' && (int)$newAdm8['previous_admission_id'] === $t7['admission_id']);

$t8Pass = ($res8['success'] && $has2Admissions && $oldAdmClosed && $newAdmActive);
recordTest("TEST 8: Re-Admission in Next Session", $t8Pass, "Same Student ID, Old Adm: re_admitted, New Adm: active, Linked: YES");

// -------------------------------------------------------------
// TEST 9: Technology Transfer
// -------------------------------------------------------------
$t9 = createTestStudent($conn, $institutionId, 'TEST9_TTR');
// Find an alternate technology in department
$altTech = $conn->query("SELECT t.id FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = 1 AND t.id != 1 LIMIT 1")->fetch_row();
if (!$altTech) {
    $altTech = $conn->query("SELECT t.id FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = 1 LIMIT 1")->fetch_row();
}
$altTechId = $altTech ? (int)$altTech[0] : 1;
$newTechRoll = 'TECH_TR_' . substr(md5(uniqid()), 0, 6);
$oldTechUsername = 'test9_' . substr(md5(uniqid()), 0, 8);
$techPasswordHash = password_hash('DEV_TEST_password', PASSWORD_DEFAULT);
$techAccountStmt = $conn->prepare("INSERT INTO users (institution_id, name, username, password, role, is_verified) VALUES (?, 'DEV_TEST Technology Transfer', ?, ?, 'student', 1)");
$techAccountStmt->bind_param('iss', $institutionId, $oldTechUsername, $techPasswordHash);
$techAccountStmt->execute();
$techAccountUserId = (int)$techAccountStmt->insert_id;
$techAccountStmt->close();
$linkTechAccount = $conn->prepare("UPDATE students SET username = ? WHERE id = ? AND institution_id = ?");
$linkTechAccount->bind_param('sii', $oldTechUsername, $t9['student_id'], $institutionId);
$linkTechAccount->execute();
$linkTechAccount->close();

$res9 = $transferSvc->transferTechnology($t9['admission_id'], [
    'new_technology_id' => $altTechId,
    'new_roll_number' => $newTechRoll,
    'effective_date' => date('Y-m-d'),
    'reason' => 'Student requested change of technology discipline'
], $userId);

$adm9 = $admSvc->getAdmission($t9['admission_id']);
$techUpdated = ((int)$adm9['technology_id'] === $altTechId && $adm9['roll_number'] === $newTechRoll);
$rollHistory9 = $admSvc->getAdmissionRollHistory($t9['admission_id']);
$rollRecorded = false;
foreach ($rollHistory9 as $rh) {
    if ($rh['change_type'] === 'technology transfer' && $rh['new_roll_number'] === $newTechRoll) {
        $rollRecorded = true;
        break;
    }
}
$techAccount = $conn->query("SELECT s.username AS student_username, u.username AS account_username FROM students s JOIN users u ON u.id = {$techAccountUserId} AND u.institution_id = s.institution_id WHERE s.id = {$t9['student_id']} AND s.institution_id = {$institutionId}")->fetch_assoc();
$techUsernameSynced = $techAccount
    && $techAccount['student_username'] === $techAccount['account_username']
    && $techAccount['account_username'] !== $oldTechUsername;

// Recreate the production defect and prove the idempotent data migration repairs it.
$conn->query("UPDATE users SET username = '" . $conn->real_escape_string($oldTechUsername) . "' WHERE id = {$techAccountUserId} AND institution_id = {$institutionId}");
$conn->query("UPDATE students SET username = '" . $conn->real_escape_string($oldTechUsername) . "' WHERE id = {$t9['student_id']} AND institution_id = {$institutionId}");
$transferUsernameRepair = require __DIR__ . '/../includes/migrations/list/m214_sync_completed_transfer_usernames.php';
$migrationSucceeded = $transferUsernameRepair($conn);
$repairedTechAccount = $conn->query("SELECT s.username AS student_username, u.username AS account_username FROM students s JOIN users u ON u.id = {$techAccountUserId} AND u.institution_id = s.institution_id WHERE s.id = {$t9['student_id']} AND s.institution_id = {$institutionId}")->fetch_assoc();
$migrationRepairedUsername = $migrationSucceeded
    && $repairedTechAccount
    && $repairedTechAccount['student_username'] === $repairedTechAccount['account_username']
    && $repairedTechAccount['account_username'] !== $oldTechUsername;

$t9Pass = ($res9['success'] && $techUpdated && $rollRecorded && $techUsernameSynced && $migrationRepairedUsername);
recordTest("TEST 9: Technology Transfer", $t9Pass, "Discipline updated: YES, New roll assigned: YES, Roll history archived: YES, Username synchronized: " . ($techUsernameSynced ? 'YES' : 'NO') . ", Existing data repaired: " . ($migrationRepairedUsername ? 'YES' : 'NO'));

// -------------------------------------------------------------
// TEST 10: Shift Transfer
// -------------------------------------------------------------
$t10 = createTestStudent($conn, $institutionId, 'TEST10_SHT');
$shiftRollPreview = $lifecycleSvc->previewShiftTransferRoll($t10['admission_id'], 'Evening');
$res10 = $transferSvc->transferShift($t10['admission_id'], [
    'new_shift' => 'Evening',
    'new_roll_number' => $shiftRollPreview['roll_no'] ?? '',
    'effective_date' => date('Y-m-d'),
    'reason' => 'Transferred to Evening shift due to job requirements'
], $userId);

$adm10 = $admSvc->getAdmission($t10['admission_id']);
$shiftUpdated = ($adm10['shift'] === 'Evening');
$shiftRollUpdated = !empty($shiftRollPreview['success'])
    && ($adm10['roll_number'] ?? '') === ($shiftRollPreview['roll_no'] ?? '');
$hist10 = $admSvc->getAdmissionStatusHistory($t10['admission_id']);
$shiftHistRecorded = false;
foreach ($hist10 as $h) {
    if ($h['action_type'] === 'transfer_shift' && $h['new_shift'] === 'Evening') {
        $shiftHistRecorded = true;
        break;
    }
}

$t10Pass = ($res10['success'] && $shiftUpdated && $shiftRollUpdated && $shiftHistRecorded);
recordTest("TEST 10: Shift Transfer (Morning -> Evening)", $t10Pass, "Shift: Evening, Generated roll applied: " . ($shiftRollUpdated ? 'YES' : 'NO') . ", History recorded: YES");

// -------------------------------------------------------------
// TEST 11: Direct -> Regular
// -------------------------------------------------------------
$t11 = createTestStudent($conn, $institutionId, 'TEST11_DIR', 'direct_2nd_year');
$res11 = $transferSvc->directToRegular($t11['admission_id'], [
    'effective_date' => date('Y-m-d'),
    'class_name' => 'First Year',
    'reason' => 'Lateral entry converted to complete standard 3-year curriculum'
], $userId);

$allAdmissions11 = $admSvc->getAdmissionsForStudent($t11['student_id']);
$has2Adms11 = (count($allAdmissions11) === 2);
$oldAdm11 = null;
$newAdm11 = null;
foreach ($allAdmissions11 as $a11) {
    if ((int)$a11['id'] === (int)$t11['admission_id']) $oldAdm11 = $a11;
    else $newAdm11 = $a11;
}
$oldDirectClosed = ($oldAdm11 && $oldAdm11['status'] === 'transferred');
$newRegularActive = ($newAdm11 && $newAdm11['status'] === 'active' && $newAdm11['admission_type'] === 'regular');

$t11Pass = ($res11['success'] && $has2Adms11 && $oldDirectClosed && $newRegularActive);
recordTest("TEST 11: Direct 2nd Year -> Regular Conversion", $t11Pass, "Old direct preserved as 'transferred', New regular admission active: YES");

// -------------------------------------------------------------
// TEST 12: Multiple Refunds on One Admission
// -------------------------------------------------------------
$t12 = createTestStudent($conn, $institutionId, 'TEST12_MRF');
$rf1 = $refundSvc->issueRefund($t12['admission_id'], ['amount' => 1200.00, 'refund_method' => 'cheque', 'reference_no' => 'CHQ-101', 'reason' => 'Partial book refund'], $userId);
$rf2 = $refundSvc->issueRefund($t12['admission_id'], ['amount' => 1800.00, 'refund_method' => 'cash', 'reference_no' => 'CSH-102', 'reason' => 'Caution money refund'], $userId);
$rf3 = $refundSvc->issueRefund($t12['admission_id'], ['amount' => 2500.00, 'refund_method' => 'bank_transfer', 'reference_no' => 'TRX-103', 'reason' => 'Security deposit refund'], $userId);

$refunds12 = $refundSvc->getAdmissionRefunds($t12['admission_id']);
$totalRefunded = $refundSvc->getTotalRefundedForAdmission($t12['admission_id']);

$t12Pass = ($rf1['success'] && $rf2['success'] && $rf3['success'] && count($refunds12) === 3 && abs($totalRefunded - 5500.00) < 0.01);
recordTest("TEST 12: Multiple Refunds (At least 3 supported)", $t12Pass, "Refund count: " . count($refunds12) . ", Total refunded: Rs. " . number_format($totalRefunded, 2));

// -------------------------------------------------------------
// TEST 13: Multiple Roll-Number Changes & Searchability
// -------------------------------------------------------------
$t13 = createTestStudent($conn, $institutionId, 'TEST13_RL0');
$roll0 = $t13['roll_no'];
$roll1 = 'TEST13_RL1_' . substr(md5(uniqid()), 0, 4);
$roll2 = 'TEST13_RL2_' . substr(md5(uniqid()), 0, 4);

$oldUsername = 'test13_' . substr(md5(uniqid()), 0, 8);
$passwordHash = password_hash('DEV_TEST_password', PASSWORD_DEFAULT);
$studentName = "DEV_TEST {$roll0}";
$accountStmt = $conn->prepare("INSERT INTO users (institution_id, name, username, password, role, is_verified) VALUES (?, ?, ?, ?, 'student', 1)");
$accountStmt->bind_param('isss', $institutionId, $studentName, $oldUsername, $passwordHash);
$accountStmt->execute();
$accountUserId = (int)$accountStmt->insert_id;
$accountStmt->close();
$studentUsernameStmt = $conn->prepare("UPDATE students SET username = ? WHERE id = ? AND institution_id = ?");
$studentUsernameStmt->bind_param('sii', $oldUsername, $t13['student_id'], $institutionId);
$studentUsernameStmt->execute();
$studentUsernameStmt->close();

$c1 = $transferSvc->changeRollNumber($t13['admission_id'], $roll1, 'Registrar correction 1', 'roll correction', $userId);
$c2 = $transferSvc->changeRollNumber($t13['admission_id'], $roll2, 'Registrar correction 2', 'roll correction', $userId);

// Search for student using historical rolls
$search0 = $admSvc->searchByRollNumber($roll0);
$search1 = $admSvc->searchByRollNumber($roll1);
$search2 = $admSvc->searchByRollNumber($roll2);

$found0 = false; foreach ($search0 as $s) if ((int)$s['student_id'] === $t13['student_id']) $found0 = true;
$found1 = false; foreach ($search1 as $s) if ((int)$s['student_id'] === $t13['student_id']) $found1 = true;
$found2 = false; foreach ($search2 as $s) if ((int)$s['student_id'] === $t13['student_id']) $found2 = true;

$syncedAccount = $conn->query("SELECT s.username AS student_username, u.username AS account_username FROM students s JOIN users u ON u.id = {$accountUserId} AND u.institution_id = s.institution_id WHERE s.id = {$t13['student_id']} AND s.institution_id = {$institutionId}")->fetch_assoc();
$usernameSynced = $syncedAccount
    && $syncedAccount['student_username'] === ($c2['new_username'] ?? '')
    && $syncedAccount['account_username'] === ($c2['new_username'] ?? '')
    && ($c2['new_username'] ?? '') !== $oldUsername;

$t13Pass = ($c1['success'] && $c2['success'] && $found0 && $found1 && $found2 && $usernameSynced);
recordTest("TEST 13: Roll Searchability & Username Sync", $t13Pass, "Old rolls searchable: " . (($found0 && $found1) ? 'YES' : 'NO') . ", Current roll searchable: " . ($found2 ? 'YES' : 'NO') . ", Username synchronized: " . ($usernameSynced ? 'YES' : 'NO'));

// -------------------------------------------------------------
// TEST 14: Transaction Failure Midway / Clean Rollback
// -------------------------------------------------------------
$t14 = createTestStudent($conn, $institutionId, 'TEST14_RBK');
$countBefore = (int)$conn->query("SELECT COUNT(*) FROM student_admission_roll_history WHERE admission_id = {$t14['admission_id']}")->fetch_row()[0];

// Attempt roll change using an already taken roll number (t13's current roll) to provoke unique collision
$res14 = $transferSvc->changeRollNumber($t14['admission_id'], $roll2, 'Collision test', 'roll correction', $userId);
$countAfter = (int)$conn->query("SELECT COUNT(*) FROM student_admission_roll_history WHERE admission_id = {$t14['admission_id']}")->fetch_row()[0];
$adm14After = $admSvc->getAdmission($t14['admission_id']);

$t14Pass = (!$res14['success'] && $res14['error'] === 'ROLL_COLLISION' && $countBefore === $countAfter && $adm14After['roll_number'] === $t14['roll_no']);
recordTest("TEST 14: Transaction Failure Midway / Atomic Rollback", $t14Pass, "Collision caught: YES, Roll unchanged: YES, Zero partial history rows: YES");

echo "\n-------------------------------------------------------------------------------\n";
$allPassed = true;
$passCount = 0;
foreach ($results as $r) {
    if ($r['passed']) $passCount++;
    else $allPassed = false;
}
echo "Test Summary: $passCount / " . count($results) . " Passed.\n";
if ($allPassed) {
    echo ">>> ALL 14 LIFECYCLE TESTS PASSED PERFECTLY! <<<\n";
} else {
    echo ">>> WARNING: Some tests failed! Review above output. <<<\n";
}
echo "===============================================================================\n";
exit($allPassed ? 0 : 1);
