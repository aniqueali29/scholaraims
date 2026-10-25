<?php
/**
 * Admission lifecycle capacity and compatibility-status regression.
 *
 * Uses prefixed fixtures in the configured development database and removes every
 * record in finally. No existing student, admission, or program row is changed.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionLifecycleService.php';

function lifecycle_capacity_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "[PASS] {$message}\n";
}

$institutionId = 1;
$businessDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');
$prefix = 'DEV_TEST_LCAP_' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
$studentIds = [];
$technologyId = 0;
$inactiveSessionId = 0;
$readmitSessionId = 0;
$createdSectionId = 0;

try {
    $session = $conn->query("SELECT id FROM academic_sessions WHERE institution_id = {$institutionId} ORDER BY is_active DESC, id DESC LIMIT 1")->fetch_assoc();
    $department = $conn->query("SELECT id FROM departments WHERE institution_id = {$institutionId} ORDER BY id LIMIT 1")->fetch_assoc();
    $class = $conn->query("SELECT id, class_name FROM academic_classes WHERE institution_id = {$institutionId} AND is_active = 1 ORDER BY sequence_no, id LIMIT 1")->fetch_assoc();
    $user = $conn->query("SELECT id FROM users WHERE institution_id = {$institutionId} ORDER BY id LIMIT 1")->fetch_assoc();

    lifecycle_capacity_assert((bool)$session, 'Academic session fixture resolved');
    lifecycle_capacity_assert((bool)$department, 'Department fixture resolved');
    lifecycle_capacity_assert((bool)$class, 'Academic class fixture resolved');
    lifecycle_capacity_assert((bool)$user, 'Tenant user fixture resolved');

    $sessionId = (int)$session['id'];
    $departmentId = (int)$department['id'];
    $classId = (int)$class['id'];
    $className = (string)$class['class_name'];
    $sectionRow = $conn->query("SELECT section FROM academic_class_sections WHERE institution_id = {$institutionId} AND class_name = '" . $conn->real_escape_string($className) . "' AND is_active = 1 ORDER BY section LIMIT 1")->fetch_assoc();
    if ($sectionRow) {
        $sectionName = (string)$sectionRow['section'];
    } else {
        $sectionName = 'DEV_TEST_LCAP';
        $sectionStmt = $conn->prepare('INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, ?, 1)');
        $sectionStmt->bind_param('iss', $institutionId, $className, $sectionName);
        lifecycle_capacity_assert($sectionStmt->execute(), 'Canonical section fixture created');
        $createdSectionId = (int)$sectionStmt->insert_id;
        $sectionStmt->close();
    }
    $userId = (int)$user['id'];

    $techName = $prefix . '_PROGRAM';
    $techCode = substr($prefix, -8);
    $techStmt = $conn->prepare("INSERT INTO technologies (dept_id, name, code, seat_capacity) VALUES (?, ?, ?, 1)");
    $techStmt->bind_param('iss', $departmentId, $techName, $techCode);
    lifecycle_capacity_assert($techStmt->execute(), 'Single-seat program fixture created');
    $technologyId = (int)$techStmt->insert_id;
    $techStmt->close();

    $createAdmission = function (string $suffix, string $status) use (
        $conn,
        $institutionId,
        $sessionId,
        $departmentId,
        $technologyId,
        $classId,
        $className,
        $sectionName,
        &$studentIds,
        $prefix
    ): array {
        $roll = $prefix . '_' . $suffix;
        $name = 'DEV_TEST Lifecycle Capacity ' . $suffix;
        $studentStatus = in_array($status, ['active', 'frozen'], true) ? 'active' : 'inactive';

        $studentStmt = $conn->prepare("
            INSERT INTO students (
                institution_id, roll_no, name, session_id, department_id,
                technology_id, class_name, section, shift, admission_type,
                status, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Morning', 'regular', ?, CURRENT_TIMESTAMP)
        ");
        $studentStmt->bind_param(
            'issiiisss',
            $institutionId,
            $roll,
            $name,
            $sessionId,
            $departmentId,
            $technologyId,
            $className,
            $sectionName,
            $studentStatus
        );
        lifecycle_capacity_assert($studentStmt->execute(), "{$suffix} student fixture created");
        $studentId = (int)$studentStmt->insert_id;
        $studentStmt->close();
        $studentIds[] = $studentId;

        $importKey = strtolower($prefix . '_' . $suffix . '_' . bin2hex(random_bytes(4)));
        $admissionStmt = $conn->prepare("
            INSERT INTO student_admissions (
                institution_id, student_id, roll_number, academic_session_id,
                department_id, technology_id, academic_class_id, class_name,
                section, admission_type, shift, status, admission_date,
                legacy_import_key, remarks, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'regular', 'Morning', ?, CURDATE(), ?, 'DEV_TEST capacity fixture', CURRENT_TIMESTAMP)
        ");
        $admissionStmt->bind_param(
            'iisiiiissss',
            $institutionId,
            $studentId,
            $roll,
            $sessionId,
            $departmentId,
            $technologyId,
            $classId,
            $className,
            $sectionName,
            $status,
            $importKey
        );
        lifecycle_capacity_assert($admissionStmt->execute(), "{$suffix} admission fixture created");
        $admissionId = (int)$admissionStmt->insert_id;
        $admissionStmt->close();

        return ['student_id' => $studentId, 'admission_id' => $admissionId, 'roll' => $roll];
    };

    $createAdmission('OCCUPANT', 'active');
    $frozen = $createAdmission('FROZEN', 'frozen');
    $cancelled = $createAdmission('CANCELLED', 'cancelled');
    $dropped = $createAdmission('DROPPED', 'dropped_out');
    $readmit = $createAdmission('READMIT', 'dropped_out');

    $service = new AdmissionLifecycleService($conn, $institutionId, $sessionId);

    $invalidResume = $service->resumeAdmission($frozen['admission_id'], [
        'resume_date' => $businessDate,
        'section' => 'DEV_INVALID_SECTION',
    ], $userId);
    lifecycle_capacity_assert(
        !$invalidResume['success'] && ($invalidResume['error'] ?? '') === 'INVALID_SECTION' && in_array($sectionName, $invalidResume['available_sections'] ?? [], true),
        'Resume rejects an unconfigured section and returns valid choices'
    );

    $invalidReadmit = $service->readmitStudent($readmit['student_id'], [
        'academic_session_id' => $sessionId,
        'department_id' => $departmentId,
        'technology_id' => $technologyId,
        'class_name' => $className,
        'section' => 'DEV_INVALID_SECTION',
        'roll_number' => $readmit['roll'] . '_BADSEC',
    ], $userId);
    lifecycle_capacity_assert(
        !$invalidReadmit['success'] && ($invalidReadmit['error'] ?? '') === 'INVALID_SECTION',
        'Readmission rejects an unconfigured section'
    );

    $resumeResult = $service->resumeAdmission($frozen['admission_id'], [
        'resume_date' => $businessDate,
        'reason' => 'DEV_TEST capacity check',
    ], $userId);
    lifecycle_capacity_assert(!$resumeResult['success'], 'Resume is blocked when another student fills the program');

    $reinstateResult = $service->administrativeReinstate($cancelled['admission_id'], [
        'effective_date' => $businessDate,
        'justification' => 'DEV_TEST capacity enforcement verification',
    ], $userId, 'super_admin');
    lifecycle_capacity_assert(!$reinstateResult['success'], 'Administrative reinstatement is blocked at full capacity');

    $rejoinResult = $service->rejoinAdmission($dropped['admission_id'], [
        'effective_date' => $businessDate,
        'reason' => 'DEV_TEST capacity enforcement verification',
    ], $userId);
    lifecycle_capacity_assert(!$rejoinResult['success'], 'Rejoin is blocked at full capacity');

    $readmitResult = $service->readmitStudent($readmit['student_id'], [
        'academic_session_id' => $sessionId,
        'department_id' => $departmentId,
        'technology_id' => $technologyId,
        'class_name' => $className,
        'section' => $sectionName,
        'roll_number' => $readmit['roll'] . '_RA',
        'effective_date' => $businessDate,
        'reason' => 'DEV_TEST capacity enforcement verification',
    ], $userId);
    lifecycle_capacity_assert(!$readmitResult['success'], 'Readmission is blocked at full capacity');

    foreach ([$frozen, $cancelled, $dropped] as $fixture) {
        $row = $conn->query("SELECT status FROM student_admissions WHERE id = " . (int)$fixture['admission_id'])->fetch_assoc();
        lifecycle_capacity_assert(($row['status'] ?? '') !== 'active', 'Blocked lifecycle transition preserves the original admission state');
    }
    $readmitCount = (int)$conn->query("SELECT COUNT(*) FROM student_admissions WHERE student_id = " . (int)$readmit['student_id'])->fetch_row()[0];
    lifecycle_capacity_assert($readmitCount === 1, 'Blocked readmission does not create a second admission');

    $inactiveSessionName = $prefix . '_INACTIVE';
    $inactiveSessionStmt = $conn->prepare("
        INSERT INTO academic_sessions (institution_id, name, start_date, end_date, is_active)
        VALUES (?, ?, '2024-01-01', '2024-12-31', 0)
    ");
    $inactiveSessionStmt->bind_param('is', $institutionId, $inactiveSessionName);
    lifecycle_capacity_assert($inactiveSessionStmt->execute(), 'Inactive academic session fixture created');
    $inactiveSessionId = (int)$inactiveSessionStmt->insert_id;
    $inactiveSessionStmt->close();

    $inactiveReadmit = $service->readmitStudent($readmit['student_id'], [
        'academic_session_id' => $inactiveSessionId,
        'department_id' => $departmentId,
        'technology_id' => $technologyId,
        'class_name' => $className,
        'section' => $sectionName,
        'roll_number' => $readmit['roll'] . '_INACTIVE',
    ], $userId);
    lifecycle_capacity_assert(
        !$inactiveReadmit['success'] && ($inactiveReadmit['error'] ?? '') === 'SESSION_INACTIVE',
        'Readmission rejects an inactive academic session'
    );
    $inactiveReadmitCount = (int)$conn->query("SELECT COUNT(*) FROM student_admissions WHERE student_id = " . (int)$readmit['student_id'])->fetch_row()[0];
    lifecycle_capacity_assert($inactiveReadmitCount === 1, 'Inactive-session rejection leaves admissions unchanged');

    $conn->query("UPDATE technologies SET seat_capacity = 0 WHERE id = {$technologyId}");
    $studentStatus = static function (int $studentId) use ($conn): string {
        return (string)($conn->query("SELECT status FROM students WHERE id = {$studentId}")->fetch_assoc()['status'] ?? '');
    };
    $admissionStatus = static function (int $admissionId) use ($conn): string {
        return (string)($conn->query("SELECT status FROM student_admissions WHERE id = {$admissionId}")->fetch_assoc()['status'] ?? '');
    };

    $invalidResume = $service->resumeAdmission($frozen['admission_id'], [
        'resume_date' => '2026-02-30',
        'reason' => 'DEV_TEST invalid date rejection',
    ], $userId);
    lifecycle_capacity_assert(!$invalidResume['success'] && ($invalidResume['error'] ?? '') === 'INVALID_DATE', 'Resume rejects impossible calendar dates');

    $futureResume = $service->resumeAdmission($frozen['admission_id'], [
        'resume_date' => '2999-01-01',
        'reason' => 'DEV_TEST future date rejection',
    ], $userId);
    lifecycle_capacity_assert(!$futureResume['success'] && ($futureResume['error'] ?? '') === 'FUTURE_DATE_NOT_ALLOWED', 'Resume rejects future transition dates');

    $earlyResume = $service->resumeAdmission($frozen['admission_id'], [
        'resume_date' => '2000-01-01',
        'reason' => 'DEV_TEST chronology rejection',
    ], $userId);
    lifecycle_capacity_assert(!$earlyResume['success'] && ($earlyResume['error'] ?? '') === 'INVALID_DATE_CHRONOLOGY', 'Resume rejects dates before admission history');
    lifecycle_capacity_assert($admissionStatus($frozen['admission_id']) === 'frozen', 'Rejected resume dates leave lifecycle state unchanged');

    $resumeSuccess = $service->resumeAdmission($frozen['admission_id'], [
        'resume_date' => $businessDate,
        'reason' => 'DEV_TEST status synchronization',
    ], $userId);
    lifecycle_capacity_assert($resumeSuccess['success'] && $studentStatus($frozen['student_id']) === 'active', 'Resume synchronizes the student to active');

    $invalidFreezeWindow = $service->freezeAdmission($frozen['admission_id'], [
        'effective_date' => $businessDate,
        'expected_resume_date' => date('Y-m-d', strtotime('-1 day')),
        'reason' => 'DEV_TEST invalid expected resume chronology',
    ], $userId);
    lifecycle_capacity_assert(!$invalidFreezeWindow['success'] && ($invalidFreezeWindow['error'] ?? '') === 'INVALID_DATE_CHRONOLOGY', 'Expected resume date cannot predate the freeze date');
    lifecycle_capacity_assert($studentStatus($frozen['student_id']) === 'active', 'Rejected freeze window leaves lifecycle state unchanged');

    $freezeSuccess = $service->freezeAdmission($frozen['admission_id'], [
        'effective_date' => $businessDate,
        'reason' => 'DEV_TEST status synchronization',
    ], $userId);
    lifecycle_capacity_assert($freezeSuccess['success'] && $studentStatus($frozen['student_id']) === 'suspended', 'Freeze synchronizes the student to suspended');

    $secondResume = $service->resumeAdmission($frozen['admission_id'], [
        'resume_date' => $businessDate,
        'reason' => 'DEV_TEST status synchronization',
    ], $userId);
    lifecycle_capacity_assert($secondResume['success'] && $studentStatus($frozen['student_id']) === 'active', 'Second resume restores the student to active');

    $dropoutSuccess = $service->dropoutAdmission($frozen['admission_id'], [
        'effective_date' => $businessDate,
        'reason' => 'DEV_TEST status synchronization',
    ], $userId);
    lifecycle_capacity_assert($dropoutSuccess['success'] && $studentStatus($frozen['student_id']) === 'inactive', 'Dropout synchronizes the student to inactive');

    $rejoinSuccess = $service->rejoinAdmission($frozen['admission_id'], [
        'effective_date' => $businessDate,
        'reason' => 'DEV_TEST status synchronization',
    ], $userId);
    lifecycle_capacity_assert($rejoinSuccess['success'] && $studentStatus($frozen['student_id']) === 'active', 'Rejoin synchronizes the student to active');

    $futureCancellation = $service->cancelAdmission($frozen['admission_id'], [
        'cancellation_date' => '2999-01-01',
        'cancellation_reason' => 'DEV_TEST future cancellation rejection',
    ], $userId);
    lifecycle_capacity_assert(!$futureCancellation['success'] && ($futureCancellation['error'] ?? '') === 'FUTURE_DATE_NOT_ALLOWED', 'Cancellation rejects future transition dates');
    lifecycle_capacity_assert($studentStatus($frozen['student_id']) === 'active', 'Rejected cancellation date leaves lifecycle state unchanged');

    $cancelSuccess = $service->cancelAdmission($frozen['admission_id'], [
        'cancellation_date' => $businessDate,
        'cancellation_reason' => 'DEV_TEST status synchronization',
    ], $userId);
    lifecycle_capacity_assert($cancelSuccess['success'] && $studentStatus($frozen['student_id']) === 'inactive', 'Cancellation synchronizes the student to inactive');

    $reinstateSuccess = $service->administrativeReinstate($frozen['admission_id'], [
        'effective_date' => $businessDate,
        'justification' => 'DEV_TEST status synchronization verification',
    ], $userId, 'super_admin');
    lifecycle_capacity_assert($reinstateSuccess['success'] && $studentStatus($frozen['student_id']) === 'active', 'Reinstatement synchronizes the student to active');

    $invalidCompletion = $service->completeAdmission($frozen['admission_id'], [
        'completion_date' => 'not-a-date',
        'remarks' => 'DEV_TEST invalid completion rejection',
    ], $userId);
    lifecycle_capacity_assert(!$invalidCompletion['success'] && ($invalidCompletion['error'] ?? '') === 'INVALID_DATE', 'Completion rejects malformed dates');
    lifecycle_capacity_assert($studentStatus($frozen['student_id']) === 'active', 'Rejected completion date leaves lifecycle state unchanged');

    $completeSuccess = $service->completeAdmission($frozen['admission_id'], [
        'completion_date' => $businessDate,
        'remarks' => 'DEV_TEST status synchronization',
    ], $userId);
    lifecycle_capacity_assert($completeSuccess['success'] && $studentStatus($frozen['student_id']) === 'graduated', 'Completion synchronizes the student to graduated');

    $readmitSessionName = $prefix . '_READMIT';
    $readmitSessionStmt = $conn->prepare("
        INSERT INTO academic_sessions (institution_id, name, start_date, end_date, is_active)
        VALUES (?, ?, '2027-01-01', '2027-12-31', 1)
    ");
    $readmitSessionStmt->bind_param('is', $institutionId, $readmitSessionName);
    lifecycle_capacity_assert($readmitSessionStmt->execute(), 'Different active readmission session fixture created');
    $readmitSessionId = (int)$readmitSessionStmt->insert_id;
    $readmitSessionStmt->close();

    $invalidReadmit = $service->readmitStudent($frozen['student_id'], [
        'academic_session_id' => $readmitSessionId,
        'department_id' => $departmentId,
        'technology_id' => $technologyId,
        'class_name' => $className,
        'section' => $sectionName,
        'effective_date' => '2026-13-01',
    ], $userId);
    lifecycle_capacity_assert(!$invalidReadmit['success'] && ($invalidReadmit['error'] ?? '') === 'INVALID_DATE', 'Readmission rejects malformed dates before creating a new admission');

    $readmitSuccess = $service->readmitStudent($frozen['student_id'], [
        'academic_session_id' => $readmitSessionId,
        'department_id' => $departmentId,
        'technology_id' => $technologyId,
        'class_name' => $className,
        'section' => $sectionName,
        'roll_number' => $frozen['roll'] . '_RA',
        'effective_date' => $businessDate,
        'reason' => 'DEV_TEST status synchronization verification',
    ], $userId);
    lifecycle_capacity_assert($readmitSuccess['success'] && $studentStatus($frozen['student_id']) === 'active', 'Readmission synchronizes the student to active');

    echo "Admission lifecycle capacity and status checks passed.\n";
} finally {
    if ($studentIds) {
        $studentIdList = implode(',', array_map('intval', $studentIds));
        $conn->query("DELETE FROM student_admission_roll_history WHERE student_id IN ({$studentIdList})");
        $conn->query("DELETE FROM student_admission_status_history WHERE student_id IN ({$studentIdList})");
        $conn->query("DELETE FROM student_admissions WHERE student_id IN ({$studentIdList})");
        $conn->query("DELETE FROM students WHERE id IN ({$studentIdList})");
    }
    if ($technologyId > 0) {
        $conn->query("DELETE FROM technologies WHERE id = {$technologyId}");
    }
    if ($inactiveSessionId > 0) {
        $conn->query("DELETE FROM academic_sessions WHERE id = {$inactiveSessionId}");
    }
    if ($readmitSessionId > 0) {
        $conn->query("DELETE FROM academic_sessions WHERE id = {$readmitSessionId}");
    }
    if ($createdSectionId > 0) {
        $conn->query("DELETE FROM academic_class_sections WHERE id = {$createdSectionId}");
    }
    echo "Lifecycle capacity fixtures cleaned.\n";
}
