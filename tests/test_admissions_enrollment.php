<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionsService.php';

function enrollment_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = bin2hex(random_bytes(4));
$reference = 'E2EENR_' . strtoupper($suffix);
$rollNo = '';
$username = '';
$submissionId = 0;
$inactiveSubmissionId = 0;
$inactiveSessionId = 0;
$studentId = 0;
$academicClassId = 0;
$className = 'E2E Test Class ' . strtoupper($suffix);
$exitCode = 0;

try {
    $institution = $conn->query('SELECT id, active_session_id FROM institutions ORDER BY id ASC LIMIT 1')->fetch_assoc();
    enrollment_assert(is_array($institution), 'No institution is available for the enrollment check.');
    $institutionId = (int)$institution['id'];

    $sessionStmt = $conn->prepare('SELECT id FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, id DESC LIMIT 1');
    $sessionStmt->bind_param('i', $institutionId);
    $sessionStmt->execute();
    $session = $sessionStmt->get_result()->fetch_assoc();
    $sessionStmt->close();
    enrollment_assert(is_array($session), 'No academic session is available for the enrollment check.');
    $sessionId = (int)$session['id'];

    $programStmt = $conn->prepare('SELECT d.id AS department_id, t.id AS technology_id FROM departments d JOIN technologies t ON t.dept_id = d.id WHERE d.institution_id = ? ORDER BY t.id ASC LIMIT 1');
    $programStmt->bind_param('i', $institutionId);
    $programStmt->execute();
    $program = $programStmt->get_result()->fetch_assoc();
    $programStmt->close();
    enrollment_assert(is_array($program), 'No department and technology are available for the enrollment check.');

    $classStmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $classStmt->bind_param('is', $institutionId, $className);
    $classStmt->execute();
    $academicClassId = (int)$classStmt->insert_id;
    $classStmt->close();

    $sectionStmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, 'A', 1), (?, ?, 'B', 1)");
    $sectionStmt->bind_param('isis', $institutionId, $className, $institutionId, $className);
    $sectionStmt->execute();
    $sectionStmt->close();

    $inactiveSessionName = 'E2E_TEST_INACTIVE_' . strtoupper($suffix);
    $inactiveSessionStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, start_date, end_date, is_active) VALUES (?, ?, '2024-01-01', '2024-12-31', 0)");
    $inactiveSessionStmt->bind_param('is', $institutionId, $inactiveSessionName);
    $inactiveSessionStmt->execute();
    $inactiveSessionId = (int)$inactiveSessionStmt->insert_id;
    $inactiveSessionStmt->close();

    $inactiveReference = $reference . '_I';
    $inactiveSubmissionStmt = $conn->prepare("INSERT INTO reg_submissions (session_id, reference_id, status, document_status) VALUES (?, ?, 'approved', 'verified')");
    $inactiveSubmissionStmt->bind_param('is', $inactiveSessionId, $inactiveReference);
    enrollment_assert($inactiveSubmissionStmt->execute(), 'Failed to create inactive-session submission fixture.');
    $inactiveSubmissionId = (int)$inactiveSubmissionStmt->insert_id;
    $inactiveSubmissionStmt->close();

    $submissionStmt = $conn->prepare("INSERT INTO reg_submissions (session_id, reference_id, status, document_status) VALUES (?, ?, 'approved', 'verified')");
    $submissionStmt->bind_param('is', $sessionId, $reference);
    enrollment_assert($submissionStmt->execute(), 'Failed to create enrollment submission fixture.');
    $submissionId = (int)$submissionStmt->insert_id;
    $submissionStmt->close();

    $fieldName = 'full_name';
    $fieldValue = 'E2E_TEST Enrollment ' . strtoupper($suffix);
    $fieldStmt = $conn->prepare('INSERT INTO reg_submission_data (submission_id, field_name, field_value) VALUES (?, ?, ?)');
    $fieldStmt->bind_param('iss', $submissionId, $fieldName, $fieldValue);
    $fieldStmt->execute();
    $fieldStmt->close();

    $service = new AdmissionsService($conn, $institutionId, $sessionId);
    $invalidSectionResult = $service->completeEnrollment([
        'submission_id' => $submissionId,
        'full_name' => $fieldValue,
        'session_id' => $sessionId,
        'department_id' => (int)$program['department_id'],
        'technology_id' => (int)$program['technology_id'],
        'class_name' => $className,
        'section' => 'M',
        'shift' => 'Morning',
        'gender' => 'other',
    ], 'E2E_TEST_automation@example.invalid', []);
    enrollment_assert(($invalidSectionResult['success'] ?? true) === false, 'Enrollment silently reassigned an invalid section.');
    enrollment_assert(($invalidSectionResult['available_sections'] ?? []) === ['A', 'B'], 'Invalid-section response did not return configured choices.');

    $result = $service->completeEnrollment([
        'submission_id' => $submissionId,
        'roll_no' => '',
        'full_name' => $fieldValue,
        'session_id' => $sessionId,
        'department_id' => (int)$program['department_id'],
        'technology_id' => (int)$program['technology_id'],
        'class_name' => $className,
        'section' => 'A',
        'shift' => 'Morning',
        'gender' => 'other',
    ], 'E2E_TEST_automation@example.invalid', []);

    enrollment_assert(($result['success'] ?? false) === true, 'Enrollment failed: ' . ($result['message'] ?? 'Unknown error'));
    $username = (string)($result['username'] ?? '');
    $studentId = (int)($result['student_id'] ?? 0);
    enrollment_assert($username !== '', 'Enrollment did not create a username.');
    enrollment_assert($studentId > 0, 'Enrollment did not return a student id.');

    $studentStmt = $conn->prepare('SELECT id, roll_no, section, shift FROM students WHERE institution_id = ? AND id = ? AND username = ? LIMIT 1');
    $studentStmt->bind_param('iis', $institutionId, $studentId, $username);
    $studentStmt->execute();
    $student = $studentStmt->get_result()->fetch_assoc();
    enrollment_assert((bool)$student, 'Enrollment did not create the student record.');
    $rollNo = (string)($student['roll_no'] ?? '');
    enrollment_assert($rollNo !== '', 'Enrollment did not generate a roll number.');
    enrollment_assert(($student['section'] ?? '') === 'A', 'Enrollment did not preserve the selected configured section.');
    enrollment_assert(($student['shift'] ?? '') === 'Morning', 'Enrollment did not preserve the student shift separately.');
    $studentStmt->close();

    $admissionStmt = $conn->prepare('SELECT section, shift FROM student_admissions WHERE institution_id = ? AND student_id = ? ORDER BY id DESC LIMIT 1');
    if ($admissionStmt) {
        $admissionStmt->bind_param('ii', $institutionId, $studentId);
        $admissionStmt->execute();
        $admission = $admissionStmt->get_result()->fetch_assoc();
        $admissionStmt->close();
        if ($admission) {
            enrollment_assert(($admission['section'] ?? '') === 'A', 'Enrollment did not preserve the selected section on the admission.');
            enrollment_assert(($admission['shift'] ?? '') === 'Morning', 'Enrollment did not preserve the admission shift separately.');
        }
    }

    $userStmt = $conn->prepare("SELECT id, institution_id, role FROM users WHERE username = ? LIMIT 1");
    $userStmt->bind_param('s', $username);
    $userStmt->execute();
    $user = $userStmt->get_result()->fetch_assoc();
    enrollment_assert((bool)$user && (int)$user['institution_id'] === $institutionId && $user['role'] === 'student', 'Enrollment did not create the expected student user: ' . json_encode($user));
    $userStmt->close();

    $statusStmt = $conn->prepare('SELECT status FROM reg_submissions WHERE id = ?');
    $statusStmt->bind_param('i', $submissionId);
    $statusStmt->execute();
    enrollment_assert(($statusStmt->get_result()->fetch_assoc()['status'] ?? '') === 'enrolled', 'Enrollment did not close the submission lifecycle.');
    $statusStmt->close();

    $inactiveResult = $service->completeEnrollment([
        'submission_id' => $inactiveSubmissionId,
        'full_name' => 'E2E_TEST Inactive Session ' . strtoupper($suffix),
        'session_id' => $inactiveSessionId,
        'department_id' => (int)$program['department_id'],
        'technology_id' => (int)$program['technology_id'],
        'class_name' => $className,
        'section' => 'A',
        'shift' => 'Morning',
        'gender' => 'other',
    ], 'E2E_TEST_automation@example.invalid', []);
    enrollment_assert(($inactiveResult['success'] ?? true) === false, 'Enrollment accepted an inactive academic session.');
    $inactiveStatus = $conn->query("SELECT status, student_id FROM reg_submissions WHERE id = {$inactiveSubmissionId}")->fetch_assoc();
    enrollment_assert(($inactiveStatus['status'] ?? '') === 'approved' && empty($inactiveStatus['student_id']), 'Inactive-session rejection mutated the application.');

    echo "Admissions enrollment check passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($submissionId > 0) {
        $auditPattern = '%E2E_TEST Enrollment ' . strtoupper($suffix) . '%';
        $deleteAudit = $conn->prepare("DELETE FROM admin_logs WHERE institution_id = ? AND action = 'ADMISSION_ENROLL_COMPLETE' AND details LIKE ?");
        $deleteAudit->bind_param('is', $institutionId, $auditPattern);
        $deleteAudit->execute();
        $deleteAudit->close();
    }
    if ($inactiveSubmissionId > 0) {
        $deleteInactiveSubmission = $conn->prepare('DELETE FROM reg_submissions WHERE id = ?');
        $deleteInactiveSubmission->bind_param('i', $inactiveSubmissionId);
        $deleteInactiveSubmission->execute();
        $deleteInactiveSubmission->close();
    }
    if ($username !== '') {
        $deleteUser = $conn->prepare('DELETE FROM users WHERE username = ?');
        $deleteUser->bind_param('s', $username);
        $deleteUser->execute();
        $deleteUser->close();
    }
    if ($studentId > 0) {
        $conn->query("DELETE FROM student_admission_status_history WHERE admission_id IN (SELECT id FROM student_admissions WHERE student_id = {$studentId})");
        $conn->query("DELETE FROM student_admissions WHERE student_id = {$studentId}");
    }
    if ($rollNo !== '') {
        $deleteStudent = $conn->prepare('DELETE FROM students WHERE roll_no = ?');
        $deleteStudent->bind_param('s', $rollNo);
        $deleteStudent->execute();
        $deleteStudent->close();
    }
    if (!empty($className ?? '')) {
        $deleteSections = $conn->prepare('DELETE FROM academic_class_sections WHERE institution_id = ? AND class_name = ?');
        $deleteSections->bind_param('is', $institutionId, $className);
        $deleteSections->execute();
        $deleteSections->close();
    }
    if ($academicClassId > 0) {
        $deleteClass = $conn->prepare('DELETE FROM academic_classes WHERE id = ? AND institution_id = ?');
        $deleteClass->bind_param('ii', $academicClassId, $institutionId);
        $deleteClass->execute();
        $deleteClass->close();
    }
    if ($submissionId > 0) {
        $deleteSubmission = $conn->prepare('DELETE FROM reg_submissions WHERE id = ?');
        $deleteSubmission->bind_param('i', $submissionId);
        $deleteSubmission->execute();
        $deleteSubmission->close();
    }
    if ($inactiveSessionId > 0) {
        $deleteInactiveSession = $conn->prepare('DELETE FROM academic_sessions WHERE id = ?');
        $deleteInactiveSession->bind_param('i', $inactiveSessionId);
        $deleteInactiveSession->execute();
        $deleteInactiveSession->close();
    }
    foreach ([
        ['students', $studentId],
        ['academic_classes', $academicClassId],
        ['academic_sessions', $inactiveSessionId],
        ['reg_submissions', $submissionId],
        ['reg_submissions', $inactiveSubmissionId],
    ] as [$table, $id]) {
        if ($id <= 0) continue;
        $remaining = (int)$conn->query("SELECT COUNT(*) FROM `{$table}` WHERE id = " . (int)$id)->fetch_row()[0];
        if ($remaining !== 0) {
            fwrite(STDERR, "FAIL: {$table} teardown left fixture id {$id}.\n");
            $exitCode = 1;
        }
    }
}

exit($exitCode);
