<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/SectionManagementService.php';

function section_management_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionId = 0;
$sessionId = 0;
$departmentId = 0;
$technologyIds = [];
$userIds = [];
$studentIds = [];
$exitCode = 0;
$className = 'E2E_TEST Section Class ' . $suffix;

try {
    $institutionName = 'E2E_TEST Section Institute ' . $suffix;
    $institutionEmail = 'section-' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $institutionName, $institutionEmail);
    section_management_assert($stmt->execute(), 'Could not create test institution.');
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $sessionName = 'E2E_TEST Section Session ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    section_management_assert($stmt->execute(), 'Could not create test session.');
    $sessionId = (int)$stmt->insert_id;
    $stmt->close();

    $departmentName = 'E2E_TEST Section Department ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $institutionId, $departmentName);
    section_management_assert($stmt->execute(), 'Could not create test department.');
    $departmentId = (int)$stmt->insert_id;
    $stmt->close();

    foreach (['Technology A', 'Technology B'] as $technologyName) {
        $technologyName .= ' ' . $suffix;
        $stmt = $conn->prepare('INSERT INTO technologies (dept_id, name) VALUES (?, ?)');
        $stmt->bind_param('is', $departmentId, $technologyName);
        section_management_assert($stmt->execute(), 'Could not create test technology.');
        $technologyIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1)');
    $stmt->bind_param('is', $institutionId, $className);
    section_management_assert($stmt->execute(), 'Could not create test class.');
    $stmt->close();
    foreach (['A', 'B'] as $section) {
        $stmt = $conn->prepare('INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, ?, 1)');
        $stmt->bind_param('iss', $institutionId, $className, $section);
        section_management_assert($stmt->execute(), 'Could not create test section.');
        $stmt->close();
    }

    $password = password_hash('E2E_TEST_not_used', PASSWORD_DEFAULT);
    foreach ([['Super Admin', 'super_admin'], ['Faculty', 'hod']] as [$label, $role]) {
        $name = 'E2E_TEST ' . $label . ' ' . $suffix;
        $email = strtolower(str_replace(' ', '-', $label)) . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare('INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('issss', $institutionId, $name, $email, $password, $role);
        section_management_assert($stmt->execute(), 'Could not create test user.');
        $userIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }
    [$adminId, $facultyId] = $userIds;
    $stmt = $conn->prepare('INSERT INTO user_technologies (user_id, technology_id) VALUES (?, ?)');
    $stmt->bind_param('ii', $facultyId, $technologyIds[0]);
    section_management_assert($stmt->execute(), 'Could not assign faculty technology.');
    $stmt->close();

    foreach ($technologyIds as $index => $technologyId) {
        $roll = 'SECT-' . $suffix . '-' . ($index + 1);
        $studentName = 'E2E_TEST Section Student ' . ($index + 1);
        $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, department_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'A', 'active')");
        $stmt->bind_param('iiiisss', $institutionId, $sessionId, $technologyId, $departmentId, $roll, $studentName, $className);
        section_management_assert($stmt->execute(), 'Could not create test student.');
        $studentIds[] = (int)$stmt->insert_id;
        $stmt->close();

        $studentId = $studentIds[$index];
        $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, section, admission_type, shift, status, admission_date) VALUES (?, ?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'active', CURDATE())");
        $stmt->bind_param('iisiiis', $institutionId, $studentId, $roll, $sessionId, $departmentId, $technologyId, $className);
        section_management_assert($stmt->execute(), 'Could not create test admission.');
        $stmt->close();
    }

    $service = new SectionManagementService($conn, $institutionId, $sessionId);
    $adminScope = $service->getScope($className, $adminId, 'super_admin');
    section_management_assert(($adminScope['status'] ?? '') === 'success', 'Super Admin scope failed.');
    section_management_assert(count($adminScope['technologies'] ?? []) === 2, 'Super Admin could not see every tenant technology.');
    section_management_assert(($adminScope['sections'] ?? []) === ['A', 'B'], 'Configured sections were not returned.');

    $facultyScope = $service->getScope($className, $facultyId, 'hod');
    section_management_assert(count($facultyScope['technologies'] ?? []) === 1, 'Faculty scope leaked an unassigned technology.');
    section_management_assert((int)$facultyScope['technologies'][0]['id'] === $technologyIds[0], 'Faculty received the wrong technology.');

    $adminRoster = $service->getStudents($className, $technologyIds, $adminId, 'super_admin');
    section_management_assert(count($adminRoster['students'] ?? []) === 2, 'Super Admin multi-technology roster was incomplete.');
    $hiddenRoster = $service->getStudents($className, $technologyIds, $facultyId, 'hod');
    section_management_assert(($hiddenRoster['status'] ?? '') === 'error', 'Faculty loaded a hidden technology by submitting its ID.');

    $facultyEmail = 'faculty-' . strtolower($suffix) . '@example.invalid';
    $move = $service->assignSections($className, [['student_id' => $studentIds[0], 'section' => 'B']], $facultyId, 'hod', $facultyEmail);
    section_management_assert(($move['status'] ?? '') === 'success' && (int)($move['updated'] ?? 0) === 1, 'Valid faculty section assignment failed.');

    $stmt = $conn->prepare('SELECT s.section AS student_section, sa.section AS admission_section FROM students s JOIN student_admissions sa ON sa.student_id = s.id AND sa.institution_id = s.institution_id WHERE s.institution_id = ? AND s.id = ? AND sa.academic_session_id = ?');
    $stmt->bind_param('iii', $institutionId, $studentIds[0], $sessionId);
    $stmt->execute();
    $synced = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    section_management_assert(($synced['student_section'] ?? '') === 'B' && ($synced['admission_section'] ?? '') === 'B', 'Admission and student section fields were not synchronized.');

    $rollback = $service->assignSections($className, [
        ['student_id' => $studentIds[0], 'section' => 'A'],
        ['student_id' => $studentIds[1], 'section' => 'B'],
    ], $facultyId, 'hod', $facultyEmail);
    section_management_assert(($rollback['status'] ?? '') === 'error', 'Mixed permitted and hidden technology assignment did not fail.');
    $stmt = $conn->prepare('SELECT section FROM student_admissions WHERE institution_id = ? AND student_id = ? AND academic_session_id = ? AND status = \'active\'');
    $stmt->bind_param('iii', $institutionId, $studentIds[0], $sessionId);
    $stmt->execute();
    section_management_assert(($stmt->get_result()->fetch_assoc()['section'] ?? '') === 'B', 'Failed batch did not roll back the permitted student update.');
    $stmt->close();

    $invalid = $service->assignSections($className, [['student_id' => $studentIds[0], 'section' => 'Z']], $facultyId, 'hod', $facultyEmail);
    section_management_assert(($invalid['status'] ?? '') === 'error', 'Inactive destination section was accepted.');

    $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM admin_logs WHERE institution_id = ? AND action = 'STUDENT_SECTION_BULK_ASSIGN'");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    section_management_assert((int)$stmt->get_result()->fetch_assoc()['total'] === 1, 'Successful section assignment was not audit logged exactly once.');
    $stmt->close();

    echo "Student section management checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    if ($institutionId > 0) {
        foreach (['admin_logs', 'student_admissions', 'students', 'academic_class_sections', 'academic_classes'] as $table) {
            $stmt = $conn->prepare("DELETE FROM `$table` WHERE institution_id = ?");
            $stmt->bind_param('i', $institutionId);
            $stmt->execute();
            $stmt->close();
        }
    }
    foreach ($userIds as $userId) {
        $stmt = $conn->prepare('DELETE FROM user_technologies WHERE user_id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->close();
    }
    if ($institutionId > 0) {
        $stmt = $conn->prepare('DELETE FROM users WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($technologyIds as $technologyId) {
        $stmt = $conn->prepare('DELETE FROM technologies WHERE id = ?');
        $stmt->bind_param('i', $technologyId);
        $stmt->execute();
        $stmt->close();
    }
    if ($departmentId > 0) {
        $stmt = $conn->prepare('DELETE FROM departments WHERE id = ?');
        $stmt->bind_param('i', $departmentId);
        $stmt->execute();
        $stmt->close();
    }
    if ($sessionId > 0) {
        $stmt = $conn->prepare('DELETE FROM academic_sessions WHERE id = ?');
        $stmt->bind_param('i', $sessionId);
        $stmt->execute();
        $stmt->close();
    }
    if ($institutionId > 0) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
