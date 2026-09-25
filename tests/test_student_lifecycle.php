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
$exitCode = 0;

try {
    $institutionName = 'E2E_TEST Students ' . $suffix;
    $institution = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $institution->bind_param('ss', $institutionName, $email);
    $institution->execute();
    $institutionId = (int)$conn->insert_id;
    $institution->close();

    $sessionName = 'E2E-' . $suffix;
    $session = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $session->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $session->execute();
    $sessionId = (int)$conn->insert_id;
    $session->close();

    $service = new StudentService($conn, $institutionId, $sessionId);
    $rollNo = 'E2E-STU-' . $suffix;
    $create = $service->addStudent([
        'roll_no' => $rollNo,
        'name' => 'Test Student',
        'gender' => 'Other',
        'class_name' => 'E2E Test',
        'section' => 'A',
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
        'section' => 'B',
    ], [], null, false, 'E2E_TEST_automation@example.invalid');
    student_assert(($update['status'] ?? '') === 'success', 'Student update failed: ' . ($update['message'] ?? 'Unknown error'));

    $sync = $conn->prepare('SELECT s.name AS student_name, u.name AS user_name FROM students s JOIN users u ON u.institution_id = s.institution_id AND u.username = s.username WHERE s.id = ?');
    $sync->bind_param('i', $studentId);
    $sync->execute();
    $syncRow = $sync->get_result()->fetch_assoc();
    $sync->close();
    student_assert(($syncRow['student_name'] ?? '') === $updatedName && ($syncRow['user_name'] ?? '') === $updatedName, 'Student and login account updates diverged.');

    $delete = $service->deleteStudent($studentId, 'E2E_TEST_automation@example.invalid');
    student_assert(
        ($delete['status'] ?? '') === 'error'
        && str_contains((string)($delete['message'] ?? ''), 'Physical deletion blocked'),
        'Student lifecycle history did not protect the student from physical deletion.'
    );

    $deleted = $conn->prepare('SELECT COUNT(*) AS total FROM students WHERE institution_id = ? AND roll_no = ?');
    $deleted->bind_param('is', $institutionId, $rollNo);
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
