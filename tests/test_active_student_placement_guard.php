<?php
declare(strict_types=1);

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentService.php';

function placementGuardAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionId = $sessionId = $otherSessionId = $departmentId = $technologyId = $otherTechnologyId = $studentId = $admissionId = 0;
try {
    $institutionName = 'DEV_TEST Placement Guard ' . $suffix;
    $adminEmail = strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $institutionName, $adminEmail);
    $stmt->execute();
    $institutionId = (int)$conn->insert_id;
    $stmt->close();

    $sessionName = '2026-' . $suffix;
    $otherSessionName = '2027-' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $stmt->execute();
    $sessionId = (int)$conn->insert_id;
    $stmt->bind_param('iss', $institutionId, $otherSessionName, $otherSessionName);
    $stmt->execute();
    $otherSessionId = (int)$conn->insert_id;
    $stmt->close();

    $departmentName = 'DEV_TEST Department ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $institutionId, $departmentName);
    $stmt->execute();
    $departmentId = (int)$conn->insert_id;
    $stmt->close();
    $technologyName = 'DEV_TEST Technology ' . $suffix;
    $otherTechnologyName = 'DEV_TEST Other Technology ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO technologies (dept_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $departmentId, $technologyName);
    $stmt->execute();
    $technologyId = (int)$conn->insert_id;
    $stmt->bind_param('is', $departmentId, $otherTechnologyName);
    $stmt->execute();
    $otherTechnologyId = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '1st Year', 1, 1, 1), (?, '2nd Year', 2, 2, 1)");
    $stmt->bind_param('ii', $institutionId, $institutionId);
    $stmt->execute();
    $stmt->close();
    $classId = (int)($conn->query("SELECT id FROM academic_classes WHERE institution_id = {$institutionId} AND class_name = '1st Year'")->fetch_assoc()['id'] ?? 0);
    $stmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, '1st Year', 'A', 1), (?, '2nd Year', 'B', 1)");
    $stmt->bind_param('ii', $institutionId, $institutionId);
    $stmt->execute();
    $stmt->close();

    $adminUsername = 'dev_guard_' . strtolower($suffix);
    $adminPassword = password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT);
    $adminName = 'DEV_TEST Placement Admin';
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, staff_status) VALUES (?, ?, ?, ?, ?, 'admin', 1, 'active')");
    $stmt->bind_param('issss', $institutionId, $adminName, $adminEmail, $adminUsername, $adminPassword);
    $stmt->execute();
    $stmt->close();

    $roll = 'DEV-' . $suffix;
    $studentUsername = 'student_' . strtolower($suffix);
    $studentEmail = $studentUsername . '@example.invalid';
    $studentName = 'Original Student';
    $stmt = $conn->prepare("INSERT INTO students
        (institution_id, session_id, technology_id, department_id, roll_no, name, email, class_name, academic_class_id, section, shift, status, username, enrollment_date)
        VALUES (?, ?, ?, ?, ?, ?, ?, '1st Year', ?, 'A', 'Morning', 'active', ?, CURRENT_DATE())");
    $stmt->bind_param('iiiisssis', $institutionId, $sessionId, $technologyId, $departmentId, $roll, $studentName, $studentEmail, $classId, $studentUsername);
    $stmt->execute();
    $studentId = (int)$conn->insert_id;
    $stmt->close();

    $studentPassword = password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES (?, ?, ?, ?, ?, 'student', 1)");
    $stmt->bind_param('issss', $institutionId, $studentName, $studentEmail, $studentUsername, $studentPassword);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO student_admissions
        (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, academic_class_id, class_name, section, admission_type, shift, status, admission_date)
        VALUES (?, ?, ?, ?, ?, ?, ?, '1st Year', 'A', 'regular', 'Morning', 'active', CURRENT_DATE())");
    $stmt->bind_param('iisiiii', $institutionId, $studentId, $roll, $sessionId, $departmentId, $technologyId, $classId);
    $stmt->execute();
    $admissionId = (int)$conn->insert_id;
    $stmt->close();

    $service = new StudentService($conn, $institutionId, $sessionId);
    $base = [
        'student_id' => $studentId,
        'admission_id' => $admissionId,
        'roll_no' => $roll,
        'name' => 'Updated Student',
        'email' => $studentEmail,
        'session_id' => $sessionId,
        'technology_id' => $technologyId,
        'class_name' => '1st Year',
        'section' => 'A',
        'shift' => 'Morning',
        'enrollment_date' => date('Y-m-d'),
    ];

    $profile = $service->updateStudent($base, [], null, false, $adminEmail, true, false);
    placementGuardAssert(($profile['status'] ?? '') === 'success', 'A profile-only edit on an active admission was incorrectly blocked.');
    $storedName = (string)($conn->query("SELECT name FROM students WHERE id = {$studentId}")->fetch_assoc()['name'] ?? '');
    placementGuardAssert($storedName === 'Updated Student', 'The allowed profile edit was not persisted.');

    foreach ([
        'session' => ['session_id' => $otherSessionId],
        'technology' => ['technology_id' => $otherTechnologyId],
        'class/section' => ['class_name' => '2nd Year', 'section' => 'B'],
        'shift' => ['shift' => 'Evening'],
        'roll' => ['roll_no' => $roll . '-X'],
    ] as $label => $change) {
        $result = $service->updateStudent(array_merge($base, $change), [], null, false, $adminEmail, true, false);
        placementGuardAssert(($result['status'] ?? '') === 'error' && str_contains((string)($result['message'] ?? ''), 'Admission Lifecycle'), "Active {$label} change did not fail closed.");
    }

    $stored = $conn->query("SELECT session_id, technology_id, class_name, section, shift, roll_no FROM students WHERE id = {$studentId}")->fetch_assoc();
    placementGuardAssert(
        (int)$stored['session_id'] === $sessionId
        && (int)$stored['technology_id'] === $technologyId
        && $stored['class_name'] === '1st Year'
        && $stored['section'] === 'A'
        && $stored['shift'] === 'Morning'
        && $stored['roll_no'] === $roll,
        'A rejected active-placement edit mutated the student master.'
    );
    $modalSource = file_get_contents(__DIR__ . '/../student_management/views/students/modals/edit_student_modal.php');
    $clientSource = file_get_contents(__DIR__ . '/../student_management/assets/js/students.js');
    placementGuardAssert(
        $modalSource !== false && str_contains($modalSource, 'editPlacementLifecycleNotice')
        && $clientSource !== false && str_contains($clientSource, 'const placementLocked = !isProvisional')
        && str_contains($clientSource, 'data-placement-shadow'),
        'Edit Student does not visibly lock lifecycle-owned placement fields while preserving submitted values.'
    );
    echo "Active student placement guard test passed.\n";
} finally {
    if ($institutionId > 0) {
        $conn->query("DELETE FROM student_admission_status_history WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM student_admission_roll_history WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM student_admissions WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM users WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM students WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_class_sections WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = {$institutionId}");
        if ($departmentId > 0) $conn->query("DELETE FROM technologies WHERE dept_id = {$departmentId}");
        $conn->query("DELETE FROM departments WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM institutions WHERE id = {$institutionId}");
    }
}
