<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentService.php';

function student_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$email = 'E2E_TEST_students_' . strtolower($suffix) . '@example.invalid';
$institutionId = 0;
$sessionId = 0;
$studentId = 0;
$technologyId = 0;
$exitCode = 0;

try {
    $institutionName = 'E2E_TEST Students ' . $suffix;
    $institution = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $institution->bind_param('ss', $institutionName, $email);
    $institution->execute();
    $institutionId = (int)$conn->insert_id;
    $institution->close();

    $department = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, 'E2E_TEST Student Lifecycle')");
    $department->bind_param('i', $institutionId);
    $department->execute();
    $departmentId = (int)$conn->insert_id;
    $department->close();

    $technologyCode = 'STU' . substr($suffix, 0, 5);
    $technology = $conn->prepare("INSERT INTO technologies (dept_id, name, code, seat_capacity) VALUES (?, 'E2E_TEST Student Lifecycle', ?, 100)");
    $technology->bind_param('is', $departmentId, $technologyCode);
    $technology->execute();
    $technologyId = (int)$conn->insert_id;
    $technology->close();

    $sessionName = 'E2E-' . $suffix;
    $session = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $session->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $session->execute();
    $sessionId = (int)$conn->insert_id;
    $session->close();

    $classes = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, 'E2E Test', 1, 1, 1), (?, 'E2E Pending Class', 2, 2, 1)");
    $classes->bind_param('ii', $institutionId, $institutionId);
    $classes->execute();
    $classes->close();

    $sections = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, 'E2E Test', 'A', 1), (?, 'E2E Test', 'B', 1), (?, 'E2E Pending Class', 'C', 1)");
    $sections->bind_param('iii', $institutionId, $institutionId, $institutionId);
    $sections->execute();
    $sections->close();

    $service = new StudentService($conn, $institutionId, $sessionId);
    $rollNo = 'E2E-STU-' . $suffix;
    $create = $service->addStudent([
        'roll_no' => $rollNo,
        'name' => 'Test Student',
        'gender' => 'Other',
        'class_name' => 'E2E Test',
        'section' => 'A',
        'shift' => 'Morning',
    ], [], null, false, 'E2E_TEST_automation@example.invalid');
    student_assert(($create['status'] ?? '') === 'success', 'Student creation failed: ' . ($create['message'] ?? 'Unknown error'));

    $student = $conn->prepare('SELECT id, username, name FROM students WHERE institution_id = ? AND roll_no = ?');
    $student->bind_param('is', $institutionId, $rollNo);
    $student->execute();
    $studentRow = $student->get_result()->fetch_assoc();
    $student->close();
    student_assert((bool)$studentRow, 'Student record was not created.');
    $studentId = (int)$studentRow['id'];
    $username = (string)$studentRow['username'];

    $account = $conn->prepare("SELECT id FROM users WHERE institution_id = ? AND username = ? AND role = 'student'");
    $account->bind_param('is', $institutionId, $username);
    $account->execute();
    student_assert((bool)$account->get_result()->fetch_assoc(), 'Student login account was not created.');
    $account->close();

    $updatedName = 'Updated Test Student';
    $update = $service->updateStudent([
        'student_id' => $studentId,
        'roll_no' => $rollNo,
        'name' => $updatedName,
        'gender' => 'Other',
        'class_name' => 'E2E Test',
        'section' => 'A',
        'shift' => 'Morning',
    ], [], null, false, 'E2E_TEST_automation@example.invalid');
    student_assert(($update['status'] ?? '') === 'success', 'Student update failed: ' . ($update['message'] ?? 'Unknown error'));

    $sync = $conn->prepare('SELECT s.name AS student_name, u.name AS user_name FROM students s JOIN users u ON u.institution_id = s.institution_id AND u.username = s.username WHERE s.id = ?');
    $sync->bind_param('i', $studentId);
    $sync->execute();
    $syncRow = $sync->get_result()->fetch_assoc();
    $sync->close();
    student_assert(($syncRow['student_name'] ?? '') === $updatedName && ($syncRow['user_name'] ?? '') === $updatedName, 'Student and login account updates diverged.');

    $pending = $conn->prepare("UPDATE students SET status = 'pending_payment' WHERE id = ? AND institution_id = ?");
    $pending->bind_param('ii', $studentId, $institutionId);
    $pending->execute();
    student_assert($pending->affected_rows === 1, 'Failed to mark student pending payment.');
    $pending->close();

    $pendingAdmission = $conn->prepare("UPDATE student_admissions SET status = 'pending_payment' WHERE student_id = ? AND institution_id = ?");
    $pendingAdmission->bind_param('ii', $studentId, $institutionId);
    $pendingAdmission->execute();
    student_assert($pendingAdmission->affected_rows >= 1, 'Failed to mark student admission pending payment.');
    $pendingAdmission->close();

    $blockedSuspend = $service->suspendAccount($studentId, 'suspend', 'Lifecycle regression guard', 'E2E_TEST_automation@example.invalid');
    student_assert(($blockedSuspend['status'] ?? '') === 'error', 'Pending payment student was suspended.');

    $blockedBulkActive = $service->bulkStatusUpdate([$studentId], 'active', '', 'E2E_TEST_automation@example.invalid');
    student_assert(($blockedBulkActive['status'] ?? '') === 'error', 'Pending payment student was bulk-activated.');

    $blockedBulkSuspend = $service->bulkStatusUpdate([$studentId], 'suspended', 'Lifecycle regression guard', 'E2E_TEST_automation@example.invalid');
    student_assert(($blockedBulkSuspend['status'] ?? '') === 'error', 'Pending payment student was bulk-suspended.');

    $pendingConfirm = $conn->prepare("UPDATE students SET status = 'pending_confirmation', roll_no = ? WHERE id = ? AND institution_id = ?");
    $pendingConfirmRoll = 'E2E-PC-' . $suffix;
    $pendingConfirm->bind_param('sii', $pendingConfirmRoll, $studentId, $institutionId);
    $pendingConfirm->execute();
    student_assert($pendingConfirm->affected_rows === 1, 'Failed to mark student pending confirmation.');
    $pendingConfirm->close();

    $pendingConfirmAdmission = $conn->prepare("UPDATE student_admissions SET status = 'pending_confirmation' WHERE student_id = ? AND institution_id = ?");
    $pendingConfirmAdmission->bind_param('ii', $studentId, $institutionId);
    $pendingConfirmAdmission->execute();
    student_assert($pendingConfirmAdmission->affected_rows >= 1, 'Failed to mark student admission pending confirmation.');
    $pendingConfirmAdmission->close();

    $pendingUpdate = $service->updateStudent([
        'student_id' => $studentId,
        'roll_no' => $pendingConfirmRoll,
        'name' => $updatedName,
        'gender' => 'Other',
        'class_name' => 'E2E Pending Class',
        'section' => 'C',
        'shift' => 'Evening',
        'session_id' => $sessionId,
        'technology_id' => $technologyId,
    ], [], null, false, 'E2E_TEST_automation@example.invalid');
    student_assert(($pendingUpdate['status'] ?? '') === 'success', 'Pending lifecycle student update failed: ' . ($pendingUpdate['message'] ?? 'Unknown error'));

    $admissionSync = $conn->prepare("SELECT roll_number, class_name, section, shift, status FROM student_admissions WHERE student_id = ? AND institution_id = ? ORDER BY id DESC LIMIT 1");
    $admissionSync->bind_param('ii', $studentId, $institutionId);
    $admissionSync->execute();
    $admissionSyncRow = $admissionSync->get_result()->fetch_assoc();
    $admissionSync->close();
    student_assert(
        ($admissionSyncRow['roll_number'] ?? '') === $pendingConfirmRoll
        && ($admissionSyncRow['class_name'] ?? '') === 'E2E Pending Class'
        && ($admissionSyncRow['section'] ?? '') === 'C'
        && ($admissionSyncRow['shift'] ?? '') === 'Evening'
        && ($admissionSyncRow['status'] ?? '') === 'pending_confirmation',
        'Pending admission lifecycle row did not sync with student edit.'
    );

    $activeStudent = $conn->prepare("UPDATE students SET status = 'active' WHERE id = ? AND institution_id = ?");
    $activeStudent->bind_param('ii', $studentId, $institutionId);
    $activeStudent->execute();
    $activeStudent->close();

    $activeAdmission = $conn->prepare("UPDATE student_admissions SET status = 'active' WHERE student_id = ? AND institution_id = ?");
    $activeAdmission->bind_param('ii', $studentId, $institutionId);
    $activeAdmission->execute();
    $activeAdmission->close();

    $suspend = $service->suspendAccount($studentId, 'suspend', 'Lifecycle regression guard', 'E2E_TEST_automation@example.invalid');
    student_assert(($suspend['status'] ?? '') === 'success', 'Active student suspend failed: ' . ($suspend['message'] ?? 'Unknown error'));

    $suspendedState = $conn->prepare("SELECT s.status AS student_status, u.blocked, sa.status AS admission_status FROM students s JOIN users u ON u.institution_id = s.institution_id AND u.username = s.username LEFT JOIN student_admissions sa ON sa.student_id = s.id AND sa.institution_id = s.institution_id WHERE s.id = ? AND s.institution_id = ? ORDER BY sa.id DESC LIMIT 1");
    $suspendedState->bind_param('ii', $studentId, $institutionId);
    $suspendedState->execute();
    $suspendedRow = $suspendedState->get_result()->fetch_assoc();
    $suspendedState->close();
    student_assert(($suspendedRow['student_status'] ?? '') === 'suspended' && (int)($suspendedRow['blocked'] ?? 0) === 1 && ($suspendedRow['admission_status'] ?? '') === 'suspended', 'Suspend did not sync student, user, and admission status.');

    $activate = $service->suspendAccount($studentId, 'activate', '', 'E2E_TEST_automation@example.invalid');
    student_assert(($activate['status'] ?? '') === 'success', 'Suspended student activation failed: ' . ($activate['message'] ?? 'Unknown error'));

    $activeState = $conn->prepare("SELECT s.status AS student_status, u.blocked, sa.status AS admission_status FROM students s JOIN users u ON u.institution_id = s.institution_id AND u.username = s.username LEFT JOIN student_admissions sa ON sa.student_id = s.id AND sa.institution_id = s.institution_id WHERE s.id = ? AND s.institution_id = ? ORDER BY sa.id DESC LIMIT 1");
    $activeState->bind_param('ii', $studentId, $institutionId);
    $activeState->execute();
    $activeRow = $activeState->get_result()->fetch_assoc();
    $activeState->close();
    student_assert(($activeRow['student_status'] ?? '') === 'active' && (int)($activeRow['blocked'] ?? 1) === 0 && ($activeRow['admission_status'] ?? '') === 'active', 'Activation did not sync student, user, and admission status.');

    $delete = $service->deleteStudent($studentId, 'E2E_TEST_automation@example.invalid');
    student_assert(
        ($delete['status'] ?? '') === 'error'
        && str_contains((string)($delete['message'] ?? ''), 'OTP-protected'),
        'Legacy student deletion remains retired in favor of OTP-protected removal.'
    );

    $deleted = $conn->prepare('SELECT COUNT(*) AS total FROM students WHERE institution_id = ? AND id = ?');
    $deleted->bind_param('ii', $institutionId, $studentId);
    $deleted->execute();
    student_assert((int)$deleted->get_result()->fetch_assoc()['total'] === 1, 'Protected student was physically deleted.');
    $deleted->close();

    $invalidRoll = 'E2E-BAD-' . $suffix . '-OVERFLOW';
    $invalid = $service->addStudent([
        'roll_no' => $invalidRoll,
        'name' => 'Invalid Test Student',
        'gender' => 'Other',
        'class_name' => 'E2E Test',
        'section' => 'A',
    ], [], null, false, 'E2E_TEST_automation@example.invalid');
    student_assert(($invalid['status'] ?? '') === 'error', 'Invalid student data was accepted.');

    $orphan = $conn->prepare("SELECT COUNT(*) AS total FROM users WHERE institution_id = ? AND username LIKE ?");
    $usernamePattern = 'std' . date('Y') . strtolower(str_replace('-', '', $invalidRoll)) . '%';
    $orphan->bind_param('is', $institutionId, $usernamePattern);
    $orphan->execute();
    student_assert((int)$orphan->get_result()->fetch_assoc()['total'] === 0, 'Failed student creation left an orphan login account.');
    $orphan->close();

    echo "Student lifecycle check passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($institutionId > 0) {
        $deleteAudit = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ?');
        $deleteAudit->bind_param('i', $institutionId);
        $deleteAudit->execute();
        $deleteAudit->close();

        $deleteUsers = $conn->prepare('DELETE FROM users WHERE institution_id = ?');
        $deleteUsers->bind_param('i', $institutionId);
        $deleteUsers->execute();
        $deleteUsers->close();

        $deleteInstitution = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $deleteInstitution->bind_param('i', $institutionId);
        $deleteInstitution->execute();
        $deleteInstitution->close();
    }
}

exit($exitCode);
