<?php
/**
 * ScholarAIMS - Comprehensive Attendance Lifecycle & Verification Test Suite
 * Phase 4.4 Track 4.4.1: Attendance Engines & Verification
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/AttendanceService.php';

function att_test_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("FAIL: " . $message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$prefix = 'DEV_TEST_ATT_' . $suffix;
$emailA = 'dev_att_a_' . strtolower($suffix) . '@example.invalid';
$emailB = 'dev_att_b_' . strtolower($suffix) . '@example.invalid';

$tenantA = 0;
$exitCode = 0;
$tenantB = 0;
$sessA = 0;
$sessB = 0;
$adminUserA = 0;
$studentA1 = 0;
$studentA2 = 0;
$studentA3 = 0;
$studentA4 = 0;
$studentB1 = 0;
$subjA = 0;
$subjB = 0;

echo "=== Running Phase 4.4 Track 4.4.1 Attendance Engines & Verification Suite ===\n";

try {
    syncInstitutionTimezone($conn);

    // 1. Create Isolated Tenant A
    $nameA = 'Attendance Institute A ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $nameA, $emailA);
    $stmt->execute();
    $tenantA = (int)$conn->insert_id;
    $stmt->close();

    // 2. Create Isolated Tenant B
    $nameB = 'Attendance Institute B ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $nameB, $emailB);
    $stmt->execute();
    $tenantB = (int)$conn->insert_id;
    $stmt->close();

    // Sessions
    $sessNameA = 'Session A ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $tenantA, $sessNameA, $sessNameA);
    $stmt->execute();
    $sessA = (int)$conn->insert_id;
    $stmt->close();

    $sessNameB = 'Session B ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $tenantB, $sessNameB, $sessNameB);
    $stmt->execute();
    $sessB = (int)$conn->insert_id;
    $stmt->close();

    // Update active_session_id
    $conn->query("UPDATE institutions SET active_session_id = {$sessA} WHERE id = {$tenantA}");
    $conn->query("UPDATE institutions SET active_session_id = {$sessB} WHERE id = {$tenantB}");

    // Admin User for Tenant A
    $stmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role) VALUES (?, ?, ?, 'hash', 'super_admin')");
    $uNameA = 'admin_att_' . strtolower($suffix);
    $stmt->bind_param('iss', $tenantA, $uNameA, $emailA);
    $stmt->execute();
    $adminUserA = (int)$conn->insert_id;
    $stmt->close();

    // Subjects
    $className = 'Class-10';
    $sectionA = 'A';
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    foreach ([$tenantA, $tenantB] as $classTenant) {
        $stmt->bind_param('is', $classTenant, $className);
        att_test_assert($stmt->execute(), 'Could not create the attendance class fixture.');
    }
    $stmt->close();
    $stmt = $conn->prepare('INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, ?, 1)');
    foreach ([[$tenantA, 'A'], [$tenantA, 'B'], [$tenantB, 'A']] as [$sectionTenant, $configuredSection]) {
        $stmt->bind_param('iss', $sectionTenant, $className, $configuredSection);
        att_test_assert($stmt->execute(), 'Could not create the attendance section fixture.');
    }
    $stmt->close();
    $subjNameA = 'Mathematics ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('isss', $tenantA, $subjNameA, $className, $sectionA);
    $stmt->execute();
    $subjA = (int)$conn->insert_id;
    $stmt->close();

    $subjNameB = 'Physics ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('isss', $tenantB, $subjNameB, $className, $sectionA);
    $stmt->execute();
    $subjB = (int)$conn->insert_id;
    $stmt->close();

    // Students for Tenant A (4 students in Class-10 Section A)
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status, parent_phone) VALUES (?, ?, ?, ?, ?, ?, 'active', '+923001234567')");
    
    $roll1 = 'R1-' . $suffix; $name1 = 'Student One';
    $stmt->bind_param('iissss', $tenantA, $sessA, $roll1, $name1, $className, $sectionA);
    $stmt->execute(); $studentA1 = (int)$conn->insert_id;

    $roll2 = 'R2-' . $suffix; $name2 = 'Student Two';
    $stmt->bind_param('iissss', $tenantA, $sessA, $roll2, $name2, $className, $sectionA);
    $stmt->execute(); $studentA2 = (int)$conn->insert_id;

    $roll3 = 'R3-' . $suffix; $name3 = 'Student Three';
    $stmt->bind_param('iissss', $tenantA, $sessA, $roll3, $name3, $className, $sectionA);
    $stmt->execute(); $studentA3 = (int)$conn->insert_id;

    $roll4 = 'R4-' . $suffix; $name4 = 'Student Four';
    $stmt->bind_param('iissss', $tenantA, $sessA, $roll4, $name4, $className, $sectionA);
    $stmt->execute(); $studentA4 = (int)$conn->insert_id;
    $stmt->close();

    // Secondary session for Tenant A to test cross-session rejection within same tenant
    $sessNameA2 = 'Session A2 ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
    $stmt->bind_param('iss', $tenantA, $sessNameA2, $sessNameA2);
    $stmt->execute();
    $sessA2 = (int)$conn->insert_id;
    $stmt->close();

    // Student A (Section B) - Same tenant and active session, different section
    $rollSecB = 'R-SECB-' . $suffix; $nameSecB = 'Student Section B';
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, 'B', 'active')");
    $stmt->bind_param('iisss', $tenantA, $sessA, $rollSecB, $nameSecB, $className);
    $stmt->execute();
    $studentA_secB = (int)$conn->insert_id;
    $stmt->close();

    // Student A (Other Session) - Same tenant, different academic session
    $rollOtherSess = 'R-SESS2-' . $suffix; $nameOtherSess = 'Student Inactive Session';
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
    $stmt->bind_param('iissss', $tenantA, $sessA2, $rollOtherSess, $nameOtherSess, $className, $sectionA);
    $stmt->execute();
    $studentA_otherSess = (int)$conn->insert_id;
    $stmt->close();

    // Student for Tenant B
    $rollB = 'RB-' . $suffix; $nameB1 = 'Foreign Student';
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
    $stmt->bind_param('iissss', $tenantB, $sessB, $rollB, $nameB1, $className, $sectionA);
    $stmt->execute();
    $studentB1 = (int)$conn->insert_id;
    $stmt->close();

    // Instantiate AttendanceService
    $serviceA = new AttendanceService($conn, $tenantA, $sessA, $adminUserA);
    $serviceB = new AttendanceService($conn, $tenantB, $sessB, 0);

    $today = date('Y-m-d');

    // -----------------------------------------------------------------
    // CASE 1: Subject Attendance Batch & Summary Statistics
    // -----------------------------------------------------------------
    echo "--- Case 1: Subject Attendance Batch & Summary Statistics ---\n";
    $batchData = [
        $studentA1 => 'present',
        $studentA2 => 'late',
        $studentA3 => 'absent'
        // studentA4 is left unmarked
    ];
    $remarksData = [
        $studentA2 => 'Traffic delay'
    ];

    $batchRes = $serviceA->markAttendanceBatch($today, $subjA, $batchData, $remarksData);
    att_test_assert(($batchRes['success'] ?? false) === true, "Batch attendance marking failed: " . ($batchRes['message'] ?? ''));
    att_test_assert((int)($batchRes['marked'] ?? 0) === 3, "Expected 3 marked records.");

    // Verify stats
    $stats = $serviceA->getAttendanceStats($today, $subjA, $className, $sectionA);
    att_test_assert((int)$stats['total'] === 4, "Stats total should be 4 (got {$stats['total']})");
    att_test_assert((int)$stats['present'] === 1, "Stats present should be 1 (got {$stats['present']})");
    att_test_assert((int)$stats['late'] === 1, "Stats late should be 1 (got {$stats['late']})");
    att_test_assert((int)$stats['absent'] === 1, "Stats absent should be 1 (got {$stats['absent']})");
    att_test_assert((int)$stats['remaining'] === 1, "Stats remaining should be 1 (got {$stats['remaining']})");
    echo "  [PASS] Batch attendance saved and getAttendanceStats correctly calculated breakdown (1 present, 1 late, 1 absent, 1 remaining)\n";

    // -----------------------------------------------------------------
    // CASE 2: Multi-Tenant Foreign Subject Rejection
    // -----------------------------------------------------------------
    echo "--- Case 2: Multi-Tenant Foreign Subject Rejection ---\n";
    // 2.1 markIndividual with foreign subject
    $indForeign = $serviceA->markIndividual($studentA1, 'present', '', $today, $subjB);
    att_test_assert(($indForeign['success'] ?? true) === false, "markIndividual accepted foreign subject ID from Tenant B.");

    // 2.2 markMultiRoll with foreign subject
    $multiForeign = $serviceA->markMultiRoll([$roll1], [$studentA1], $today, $subjB, $className, $sectionA, 'present');
    att_test_assert(($multiForeign['success'] ?? true) === false, "markMultiRoll accepted foreign subject ID from Tenant B.");

    // 2.3 markRemainingAbsent with foreign subject
    $remForeignRejected = false;
    try {
        $serviceA->markRemainingAbsent($today, $subjB, $className, $sectionA, 0);
    } catch (Throwable $e) {
        $remForeignRejected = true;
    }
    att_test_assert($remForeignRejected, "markRemainingAbsent did not reject foreign subject ID from Tenant B.");

    // 2.4 createQrSession with foreign subject
    $qrForeignRejected = false;
    try {
        $serviceA->createQrSession($className, $sectionA, $subjB, 0, 'localhost', '/student_management');
    } catch (Throwable $e) {
        $qrForeignRejected = true;
    }
    att_test_assert($qrForeignRejected, "createQrSession did not reject foreign subject ID from Tenant B.");
    echo "  [PASS] Strict fail-closed tenant validation rejected foreign subject ID across markIndividual, markMultiRoll, markRemainingAbsent, and createQrSession\n";

    // -----------------------------------------------------------------
    // CASE 3: Individual Attendance Corrections & Remarks
    // -----------------------------------------------------------------
    echo "--- Case 3: Individual Attendance Corrections & Remarks ---\n";
    // Change studentA3 from absent to present with remarks
    $corrRes = $serviceA->markIndividual($studentA3, 'present', 'Corrected by admin with medical excuse', $today, $subjA);
    att_test_assert(($corrRes['success'] ?? false) === true, "markIndividual failed: " . ($corrRes['message'] ?? ''));

    $recStmt = $conn->prepare("SELECT status, remarks, check_in_time FROM attendance WHERE student_id = ? AND subject_id = ? AND date = ? AND institution_id = ?");
    $recStmt->bind_param('iisi', $studentA3, $subjA, $today, $tenantA);
    $recStmt->execute();
    $recRow = $recStmt->get_result()->fetch_assoc();
    $recStmt->close();

    att_test_assert($recRow['status'] === 'present', "Status was not updated to present (got {$recRow['status']})");
    att_test_assert($recRow['remarks'] === 'Corrected by admin with medical excuse', "Remarks were not preserved.");
    att_test_assert(!empty($recRow['check_in_time']), "Check-in time was not populated on correction to present.");
    echo "  [PASS] Individual attendance record corrected and ON DUPLICATE KEY UPDATE updated status, check-in time, and remarks\n";

    // -----------------------------------------------------------------
    // CASE 4: Multi-Roll Batch Marking & Auto-Mark Remaining Absent
    // -----------------------------------------------------------------
    echo "--- Case 4: Multi-Roll Batch Marking & Auto-Mark Remaining Absent ---\n";
    // 4.1 Verify markMultiRoll rejects/ignores same-tenant students outside selected section
    $resWrongSecId = $serviceA->markMultiRoll([], [$studentA_secB], $today, $subjA, $className, $sectionA, 'present');
    att_test_assert(($resWrongSecId['count'] ?? -1) === 0, "markMultiRoll marked a student from Section B when target was Section A (ID branch).");

    $resWrongSecRoll = $serviceA->markMultiRoll([$rollSecB], [], $today, $subjA, $className, $sectionA, 'present');
    att_test_assert(($resWrongSecRoll['count'] ?? -1) === 0, "markMultiRoll marked a student from Section B when target was Section A (Roll branch).");

    // 4.2 Verify markMultiRoll rejects/ignores same-tenant students outside active session
    $resWrongSessId = $serviceA->markMultiRoll([], [$studentA_otherSess], $today, $subjA, $className, $sectionA, 'present');
    att_test_assert(($resWrongSessId['count'] ?? -1) === 0, "markMultiRoll marked a student from different session (ID branch).");

    $resWrongSessRoll = $serviceA->markMultiRoll([$rollOtherSess], [], $today, $subjA, $className, $sectionA, 'present');
    att_test_assert(($resWrongSessRoll['count'] ?? -1) === 0, "markMultiRoll marked a student from different session (Roll branch).");

    // Confirm no attendance records created for the wrong cohort students
    $chkCohort = $conn->prepare("SELECT COUNT(*) as cnt FROM attendance WHERE student_id IN (?, ?) AND subject_id = ? AND date = ?");
    $chkCohort->bind_param('iiss', $studentA_secB, $studentA_otherSess, $subjA, $today);
    $chkCohort->execute();
    $cntCohort = (int)$chkCohort->get_result()->fetch_assoc()['cnt'];
    $chkCohort->close();
    att_test_assert($cntCohort === 0, "Unexpected attendance records found for wrong cohort students.");

    // Student 4 is still unmarked for today on subjA.
    $unmarkedCount = $serviceA->getUnmarkedCount($today, $subjA, $className, $sectionA, 0);
    att_test_assert($unmarkedCount === 1, "Expected 1 unmarked student (studentA4), got {$unmarkedCount}");

    // Mark remaining absent
    $markedRem = $serviceA->markRemainingAbsent($today, $subjA, $className, $sectionA, 0, 'Auto Absent Check');
    att_test_assert($markedRem === 1, "Expected 1 remaining student marked absent, got {$markedRem}");

    $s4Stmt = $conn->prepare("SELECT status, remarks FROM attendance WHERE student_id = ? AND subject_id = ? AND date = ? AND institution_id = ?");
    $s4Stmt->bind_param('iisi', $studentA4, $subjA, $today, $tenantA);
    $s4Stmt->execute();
    $s4Row = $s4Stmt->get_result()->fetch_assoc();
    $s4Stmt->close();
    att_test_assert($s4Row['status'] === 'absent', "Remaining student was not marked absent.");
    att_test_assert($s4Row['remarks'] === 'Auto Absent Check', "Remarks mismatch on remaining absent.");
    echo "  [PASS] Multi-roll strictly rejected wrong-section and wrong-session students, and remaining unmarked student detected and auto-marked absent\n";

    // -----------------------------------------------------------------
    // CASE 5: Daily Gate / Kiosk Scanning Lifecycle
    // -----------------------------------------------------------------
    echo "--- Case 5: Daily Gate / Kiosk Scanning Lifecycle ---\n";
    // Setup kiosk settings for tenant A
    $kioskSettings = [
        'enable_scanning'  => 1,
        'checkin_start'    => '00:00:00',
        'checkin_end'      => '23:59:59',
        'late_starts_at'   => '23:59:00',
        'checkout_start'   => null,
        'checkout_end'     => null,
        'messaging_mode'   => 'sms',
        'enable_sms'       => 0,
        'working_days'     => 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'
    ];

    $scanRes1 = $serviceA->processKioskScan($roll1, $today, $kioskSettings, 'super_admin');
    att_test_assert(($scanRes1['success'] ?? false) === true, "First kiosk scan failed: " . ($scanRes1['message'] ?? ''));
    att_test_assert(($scanRes1['checkin'] ?? false) === true, "Scan was not marked as checkin.");

    // Verify row in global_attendance
    $gaStmt = $conn->prepare("SELECT checkin_time, status FROM global_attendance WHERE student_id = ? AND att_date = ? AND institution_id = ?");
    $gaStmt->bind_param('isi', $studentA1, $today, $tenantA);
    $gaStmt->execute();
    $gaRow = $gaStmt->get_result()->fetch_assoc();
    $gaStmt->close();
    att_test_assert(!empty($gaRow['checkin_time']), "global_attendance checkin_time missing.");
    att_test_assert($gaRow['status'] === 'present', "global_attendance status is not present.");

    // Re-scan same student immediately: must detect already checked in (anti-duplicate)
    $scanRes2 = $serviceA->processKioskScan($roll1, $today, $kioskSettings, 'super_admin');
    att_test_assert(($scanRes2['success'] ?? false) === true, "Second scan failed completely.");
    att_test_assert(($scanRes2['already'] ?? false) === true, "Second scan did not trigger anti-duplicate 'already' response.");
    echo "  [PASS] Kiosk scan created global_attendance checkin and throttle guard prevented duplicate checkin\n";

    // -----------------------------------------------------------------
    // CASE 6: Automated Absentee Background Engine & Log Deletion
    // -----------------------------------------------------------------
    echo "--- Case 6: Automated Absentee Background Engine & Log Deletion ---\n";
    // Students A2, A3, A4 do not have global_attendance records for today.
    $bulkAbsRes = $serviceA->bulkMarkAbsentsForDate($today, $emailA, $kioskSettings);
    att_test_assert(($bulkAbsRes['success'] ?? false) === true, "bulkMarkAbsentsForDate failed: " . ($bulkAbsRes['message'] ?? ''));
    att_test_assert(($bulkAbsRes['count'] ?? 0) === 4, "Expected 4 students marked absent (A2, A3, A4, SecB), got {$bulkAbsRes['count']}");

    // Retrieve one of the created absent log IDs
    $logStmt = $conn->prepare("SELECT id FROM global_attendance WHERE student_id = ? AND att_date = ? AND institution_id = ?");
    $logStmt->bind_param('isi', $studentA2, $today, $tenantA);
    $logStmt->execute();
    $logId = (int)$logStmt->get_result()->fetch_assoc()['id'];
    $logStmt->close();
    att_test_assert($logId > 0, "Could not find global_attendance log for student A2.");

    $attendanceMessageUuid = sprintf('%08x-%04x-4%03x-a%03x-%012x', random_int(1, 0x7fffffff), 3, 3, 3, random_int(1, 0x7fffffff));
    $attendanceBusinessId = $studentA2 . ':' . $today . ':absence';
    $queueStmt = $conn->prepare(
        "INSERT INTO sms_queue
         (message_uuid,institution_id,student_id,source,business_type,business_id,phone_number,message,messaging_mode,status,scheduled_at)
         VALUES (?,?,?,'attendance','attendance',?,'+923001234567','DEV_TEST attendance deletion','sms','pending',NOW())"
    );
    $queueStmt->bind_param('siis', $attendanceMessageUuid, $tenantA, $studentA2, $attendanceBusinessId);
    $queueStmt->execute();
    $attendanceQueueId = (int)$queueStmt->insert_id;
    $queueStmt->close();
    att_test_assert($attendanceQueueId > 0, 'Pending attendance notification fixture was created.');

    // Delete attendance log
    $delLog = $serviceA->deleteAttendanceLog($logId, $emailA);
    att_test_assert(($delLog['success'] ?? false) === true, "deleteAttendanceLog failed: " . ($delLog['message'] ?? ''));

    // Verify record removed
    $chkDel = $conn->prepare("SELECT id FROM global_attendance WHERE id = ? AND institution_id = ?");
    $chkDel->bind_param('ii', $logId, $tenantA);
    $chkDel->execute();
    $delRemaining = $chkDel->get_result()->num_rows;
    $chkDel->close();
    att_test_assert($delRemaining === 0, "Deleted log record still present in global_attendance.");
    $canceledQueue = $conn->query("SELECT status,safe_error_code FROM sms_queue WHERE id={$attendanceQueueId}")->fetch_assoc();
    att_test_assert(
        ($canceledQueue['status'] ?? '') === 'canceled' && ($canceledQueue['safe_error_code'] ?? '') === 'ATTENDANCE_LOG_REMOVED',
        'Attendance deletion cancels matching outbox work without erasing delivery evidence.'
    );
    echo "  [PASS] Bulk absentee engine marked non-checked-in students absent, and deleteAttendanceLog cleared record safely\n";

    // -----------------------------------------------------------------
    // CASE 7: QR Attendance Session Lifecycle & Anti-Replay Guard
    // -----------------------------------------------------------------
    echo "--- Case 7: QR Attendance Session Lifecycle & Anti-Replay Guard ---\n";
    // Create new session on a fresh subject
    $qrSubjName = 'Chemistry ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('isss', $tenantA, $qrSubjName, $className, $sectionA);
    $stmt->execute();
    $qrSubjId = (int)$conn->insert_id;
    $stmt->close();

    $forgedQrRejected = false;
    try {
        $serviceA->createQrSession('Wrong Class', $sectionA, $qrSubjId, 0, 'localhost', '/student_management');
    } catch (Throwable $e) {
        $forgedQrRejected = str_contains($e->getMessage(), 'requested class');
    }
    att_test_assert($forgedQrRejected, 'QR creation accepted a class unrelated to the subject mapping.');

    $qrSession = $serviceA->createQrSession($className, $sectionA, $qrSubjId, 0, 'localhost', '/student_management', true, 'Automated attendance lifecycle verification');
    att_test_assert(($qrSession['success'] ?? false) === true, "createQrSession failed");
    $qrToken = $qrSession['token'] ?? '';
    att_test_assert(strlen($qrToken) === 32, "QR token format invalid (expected 32 hex chars)");

    // Student A1 scans QR code (use unique test remote address for rate limiter)
    $_SERVER['REMOTE_ADDR'] = '10.99.' . mt_rand(1, 250) . '.' . mt_rand(1, 250);
    $scanQr1 = AttendanceService::markQRAttendance($conn, $qrToken, $studentA1, $adminUserA, $tenantA, $sessA);
    att_test_assert(($scanQr1['success'] ?? false) === true, "markQRAttendance failed: " . ($scanQr1['error'] ?? ''));
    att_test_assert(($scanQr1['already'] ?? true) === false, "First QR scan reported already marked.");

    // Assert that markQRAttendance recorded correct class_name and section
    $qrRecStmt = $conn->prepare("SELECT class_name, section, status FROM attendance WHERE student_id = ? AND subject_id = ? AND date = ? AND institution_id = ?");
    $qrRecStmt->bind_param('iisi', $studentA1, $qrSubjId, $today, $tenantA);
    $qrRecStmt->execute();
    $qrRecRow = $qrRecStmt->get_result()->fetch_assoc();
    $qrRecStmt->close();
    att_test_assert($qrRecRow !== null, "QR attendance record was not inserted in attendance table.");
    att_test_assert($qrRecRow['class_name'] === $className, "QR attendance row class_name mismatch: expected {$className}, got '{$qrRecRow['class_name']}'");
    att_test_assert($qrRecRow['section'] === $sectionA, "QR attendance row section mismatch: expected {$sectionA}, got '{$qrRecRow['section']}'");
    att_test_assert($qrRecRow['status'] === 'present', "QR attendance row status is not present.");

    // Student A1 scans same QR code again: anti-replay test
    $scanQr2 = AttendanceService::markQRAttendance($conn, $qrToken, $studentA1, $adminUserA, $tenantA, $sessA);
    att_test_assert(($scanQr2['success'] ?? false) === true, "Second QR scan failed: " . ($scanQr2['error'] ?? ''));
    att_test_assert(($scanQr2['already'] ?? false) === true, "Second QR scan did not return anti-replay 'already' response.");

    // Tenant B student attempts to scan Tenant A's QR session
    $foreignQr = AttendanceService::markQRAttendance($conn, $qrToken, $studentB1, 0, $tenantB, $sessB);
    att_test_assert(($foreignQr['success'] ?? true) === false, "Cross-tenant QR scan was accepted for foreign student.");

    $liveStats = $serviceA->getQrSessionStats($qrToken);
    att_test_assert(($liveStats['success'] ?? false) === true, 'Live QR statistics could not be loaded.');
    att_test_assert((int)($liveStats['stats']['total'] ?? 0) === 4, 'QR statistics did not use the active Section A session roster.');
    $otherSessionService = new AttendanceService($conn, $tenantA, $sessA2, $adminUserA);
    $foreignSessionStats = $otherSessionService->getQrSessionStats($qrToken);
    att_test_assert(($foreignSessionStats['success'] ?? true) === false, 'QR statistics were exposed to another academic session.');

    $crossSessionInsert = $conn->prepare("INSERT INTO attendance
        (institution_id, session_id, class_name, section, student_id, date, subject_id, status, marked_by, remarks)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'present', ?, 'Cross-session identity test')");
    $crossSessionInsert->bind_param('iissisii', $tenantA, $sessA2, $className, $sectionA, $studentA1, $today, $qrSubjId, $adminUserA);
    att_test_assert($crossSessionInsert->execute(), 'Database attendance identity still blocks the same student/subject/date in another academic session.');
    $crossSessionInsert->close();

    $expireQr = $conn->prepare('UPDATE attendance_sessions SET expires_at = DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE token = ? AND institution_id = ?');
    $expireQr->bind_param('si', $qrToken, $tenantA);
    $expireQr->execute();
    $expireQr->close();
    $expiredStats = $serviceA->getQrSessionStats($qrToken);
    att_test_assert(($expiredStats['success'] ?? true) === false, 'Expired QR statistics remained accessible.');
    $shiftSession = $serviceA->createQrSession($className, $sectionA, $qrSubjId, 0, 'localhost', '/student_management', true, 'DEV_TEST_evening_shift', 'Evening');
    $shiftStats = $serviceA->getQrSessionStats($shiftSession['token']);
    att_test_assert(($shiftStats['stats']['total'] ?? -1) === 0 && $shiftStats['count'] === 0 && $shiftStats['stats']['present'] === 0, 'Morning roster appeared in evening QR statistics.');
    $_SERVER['REMOTE_ADDR'] = '10.98.' . mt_rand(1, 250) . '.' . mt_rand(1, 250);
    $wrongShift = AttendanceService::markQRAttendance($conn, $shiftSession['token'], $studentA1, $adminUserA, $tenantA, $sessA);
    att_test_assert(!($wrongShift['success'] ?? true) && str_contains($wrongShift['error'] ?? '', 'shift'), 'QR scan did not identify a shift mismatch.');
    echo "  [PASS] QR scope, roster statistics, expiry, session isolation, anti-replay, and tenant isolation were enforced\n";

    // -----------------------------------------------------------------
    // CASE 8: Attendance Export Data Integrity
    // -----------------------------------------------------------------
    echo "--- Case 8: Attendance Export Data Integrity ---\n";
    $exportData = $serviceA->getAttendanceExportData([
        'start_date' => $today,
        'end_date'   => $today,
        'class_name' => $className,
        'section'    => $sectionA,
        'subject_id' => $subjA
    ]);

    $rows = $exportData['rows'] ?? [];
    att_test_assert(count($rows) >= 4, "Export rows count mismatch (expected >= 4 rows, got " . count($rows) . ")");

    $foundRolls = array_column($rows, 'roll_no');
    att_test_assert(in_array($roll1, $foundRolls, true), "Student roll 1 not found in export.");
    att_test_assert(in_array($roll2, $foundRolls, true), "Student roll 2 not found in export.");
    att_test_assert(in_array($roll3, $foundRolls, true), "Student roll 3 not found in export.");
    att_test_assert(in_array($roll4, $foundRolls, true), "Student roll 4 not found in export.");
    echo "  [PASS] getAttendanceExportData accurately retrieved attendance records matching class and subject filters\n";

    $early = ['lecture_start' => '09:00'];
    $later = ['lecture_start' => '11:00'];
    $save = fn($status, $scope) => $serviceA->markAttendanceBatch($today, $qrSubjId, [$studentA1 => $status], [], $scope);
    att_test_assert($save('absent', $early)['success'] && $save('present', $later)['success'], 'Lecture save failed');
    $review = $serviceA->createQrSession($className, $sectionA, $qrSubjId, 0, 'localhost', '/student_management', true, 'DEV_TEST_review', 'Morning', '09:00');
    foreach ([1, 2] as $attempt) {
        $scan = AttendanceService::markQRAttendance($conn, $review['token'], $studentA1, $adminUserA, $tenantA, $sessA);
        att_test_assert(str_contains($scan['error'] ?? '', 'teacher approval'), 'QR review failed ' . json_encode($scan));
    }
    $marks = function($time) use ($serviceA, $today, $qrSubjId, $className, $sectionA, $studentA1) {
        $rows = $serviceA->getStudentsForAttendance($today, $qrSubjId, $className, $sectionA, 0, 'Morning', $time);
        return array_column($rows, null, 'id')[$studentA1] ?? [];
    };
    att_test_assert($marks('09:00')['attendance_status'] === 'absent' && !empty($marks('09:00')['late_requested_at']), 'Missing pending request');
    $pendingAt = $marks('09:00')['late_requested_at'];
    att_test_assert((int)$serviceA->getQrSessionStats($review['token'])['stats']['pending'] === 1, 'QR teacher pending count incorrect');
    att_test_assert($serviceA->activeQrRoster($review['token'])['lecture_start'] === '09:00', 'QR roster lost lecture');
    att_test_assert(!$save('present', $early)['success'], 'Stale bulk present bypassed late review');
    att_test_assert(!$serviceA->markIndividual($studentA1, 'present', '', $today, $qrSubjId, $early)['success'], 'Quick mark bypassed approval');
    att_test_assert($save('late', $early)['success'] && $marks('09:00')['attendance_status'] === 'late' && empty($marks('09:00')['late_requested_at']), 'Approval failed');
    att_test_assert($marks('11:00')['attendance_status'] === 'present', 'Later lecture overwritten');
    att_test_assert($marks('09:00')['check_in_time'] === substr($pendingAt, 11), 'Teacher approval changed the arrival time');
    att_test_assert(!$serviceA->markIndividual($studentA1, 'present', '', $today, $qrSubjId, $early + ['new_only'=>true])['success'], 'Stale search overwrote an approved mark');
    $history = $serviceA->getAttendanceHistory(['subject_id'=>$qrSubjId, 'limit'=>25])['history'];
    $times = array_column($history, 'lecture_start');
    att_test_assert(in_array('09:00', $times, true) && in_array('11:00', $times, true), 'History combined distinct lectures');
    $details = $serviceA->getAttendanceSessionDetails($today, $className, $sectionA, $qrSubjId, '09:00');
    att_test_assert(array_column($details['students'], 'status', 'student_id')[$studentA1] === 'late', 'Details displayed wrong lecture');
    $search = $serviceA->searchStudents('', $className, $sectionA, 0, $today, $qrSubjId, 'Morning', '11:00');
    att_test_assert(array_column($search['students'], 'current_status', 'id')[$studentA1] === 'present', 'Search displayed wrong lecture');
    $stats = $serviceA->getAttendanceStats($today, $qrSubjId, $className, $sectionA, 0, 'Morning', '09:00');
    att_test_assert((int)$stats['late'] === 1 && (int)$stats['present'] === 0, 'Live summary combined lectures');
    echo "  [PASS] Separate lectures and late approval\n";
    echo "\n🎉 ALL 9 ATTENDANCE ENGINE & VERIFICATION CASES PASSED SUCCESSFULLY!\n";

} catch (Throwable $e) {
    echo "\nTEST EXCEPTION: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo $e->getTraceAsString() . "\n";
    $exitCode = 1;
} finally {
    // Teardown
    if ($tenantA > 0) {
        $conn->query("DELETE FROM attendance WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM global_attendance WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM global_attendance_settings WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM attendance_sessions WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM sms_queue WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM students WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM subjects WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM academic_class_sections WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM users WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM institutions WHERE id = {$tenantA}");
    }
    if ($tenantB > 0) {
        $conn->query("DELETE FROM attendance WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM global_attendance WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM attendance_sessions WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM students WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM subjects WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM academic_class_sections WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM institutions WHERE id = {$tenantB}");
    }
}

exit($exitCode);
