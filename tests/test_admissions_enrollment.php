<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionsService.php';

function enrollment_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = bin2hex(random_bytes(4));
$reference = 'E2E_TEST_ENROLL_' . strtoupper($suffix);
$rollNo = 'E2E-' . strtoupper($suffix);
$username = '';
$submissionId = 0;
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

    $submissionStmt = $conn->prepare("INSERT INTO reg_submissions (session_id, reference_id, status, document_status) VALUES (?, ?, 'approved', 'verified')");
    $submissionStmt->bind_param('is', $sessionId, $reference);
    $submissionStmt->execute();
    $submissionId = (int)$submissionStmt->insert_id;
    $submissionStmt->close();

    $fieldName = 'full_name';
    $fieldValue = 'E2E_TEST Enrollment ' . strtoupper($suffix);
    $fieldStmt = $conn->prepare('INSERT INTO reg_submission_data (submission_id, field_name, field_value) VALUES (?, ?, ?)');
    $fieldStmt->bind_param('iss', $submissionId, $fieldName, $fieldValue);
    $fieldStmt->execute();
    $fieldStmt->close();

    $service = new AdmissionsService($conn, $institutionId, $sessionId);
    $result = $service->completeEnrollment([
        'submission_id' => $submissionId,
        'roll_no' => $rollNo,
        'full_name' => $fieldValue,
        'session_id' => $sessionId,
        'department_id' => (int)$program['department_id'],
        'technology_id' => (int)$program['technology_id'],
        'class_name' => 'E2E Test Class',
        'section' => 'A',
        'gender' => 'other',
    ], 'E2E_TEST_automation@example.invalid', []);

    enrollment_assert(($result['success'] ?? false) === true, 'Enrollment failed: ' . ($result['message'] ?? 'Unknown error'));
    $username = (string)($result['username'] ?? '');
    enrollment_assert($username !== '', 'Enrollment did not create a username.');

    $studentStmt = $conn->prepare('SELECT id FROM students WHERE institution_id = ? AND roll_no = ? AND username = ? LIMIT 1');
    $studentStmt->bind_param('iss', $institutionId, $rollNo, $username);
    $studentStmt->execute();
    enrollment_assert((bool)$studentStmt->get_result()->fetch_assoc(), 'Enrollment did not create the student record.');
    $studentStmt->close();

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
    if ($username !== '') {
        $deleteUser = $conn->prepare('DELETE FROM users WHERE username = ?');
        $deleteUser->bind_param('s', $username);
        $deleteUser->execute();
        $deleteUser->close();
    }
    if ($rollNo !== '') {
        $deleteStudent = $conn->prepare('DELETE FROM students WHERE roll_no = ?');
        $deleteStudent->bind_param('s', $rollNo);
        $deleteStudent->execute();
        $deleteStudent->close();
    }
    if ($submissionId > 0) {
        $deleteSubmission = $conn->prepare('DELETE FROM reg_submissions WHERE id = ?');
        $deleteSubmission->bind_param('i', $submissionId);
        $deleteSubmission->execute();
        $deleteSubmission->close();
    }
}

exit($exitCode);
