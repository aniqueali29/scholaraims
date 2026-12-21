<?php

require_once __DIR__ . '/../connection/db_config.php';

function fail(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup(mysqli $conn, int $institutionId, string $prefix): void {
    $like = $prefix . '%';

    // Delete timetables
    $stmt = $conn->prepare('DELETE FROM timetables WHERE institution_id = ? AND class_name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $subjectIds = [];
    $stmt = $conn->prepare('SELECT id FROM subjects WHERE institution_id = ? AND subject_name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $subjectIds[] = (int)$row['id'];
    }
    $stmt->close();

    foreach ($subjectIds as $subjectId) {
        $stmt = $conn->prepare('DELETE FROM timetables WHERE institution_id = ? AND subject_id = ?');
        $stmt->bind_param('ii', $institutionId, $subjectId);
        $stmt->execute();
        $stmt->close();
    }

    $stmt = $conn->prepare('DELETE FROM subjects WHERE institution_id = ? AND subject_name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM students WHERE institution_id = ? AND class_name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $conn->prepare('DELETE FROM academic_class_sections WHERE institution_id = ? AND class_name LIKE ?')->execute([$institutionId, $prefix . '%']);
    $stmt = $conn->prepare('DELETE FROM academic_classes WHERE institution_id = ? AND class_name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $emailLike = strtolower($prefix) . '%@example.invalid';
    $stmt = $conn->prepare('DELETE ut FROM user_technologies ut JOIN users u ON u.id = ut.user_id WHERE u.institution_id = ? AND u.email LIKE ?');
    $stmt->bind_param('is', $institutionId, $emailLike);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM users WHERE institution_id = ? AND email LIKE ?');
    $stmt->bind_param('is', $institutionId, $emailLike);
    $stmt->execute();
    $stmt->close();

    $detailsLike = '%' . $prefix . '%';
    $stmt = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ? AND details LIKE ?');
    $stmt->bind_param('is', $institutionId, $detailsLike);
    $stmt->execute();
    $stmt->close();
}

$action = $argv[1] ?? '';
$adminEmail = trim($argv[2] ?? '');
$prefix = trim($argv[3] ?? '');
if (!in_array($action, ['setup', 'cleanup'], true) || $adminEmail === '' || !preg_match('/^E2E_TEST_[A-Z0-9_]+$/', $prefix)) {
    fail('Usage: php setup_timetable_lifecycle_fixtures.php setup|cleanup ADMIN_EMAIL E2E_TEST_PREFIX');
}

$stmt = $conn->prepare("SELECT u.institution_id, i.active_session_id FROM users u JOIN institutions i ON i.id = u.institution_id WHERE u.email = ? AND u.role IN ('admin', 'super_admin') LIMIT 1");
$stmt->bind_param('s', $adminEmail);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$admin) fail('Configured E2E admin was not found.');

$institutionId = (int)$admin['institution_id'];
$sessionId = (int)($admin['active_session_id'] ?? 0);
cleanup($conn, $institutionId, $prefix);

if ($action === 'cleanup') {
    $like = $prefix . '%';
    $emailLike = strtolower($prefix) . '%@example.invalid';
    $stmt = $conn->prepare('SELECT (SELECT COUNT(*) FROM subjects WHERE institution_id = ? AND subject_name LIKE ?) + (SELECT COUNT(*) FROM timetables WHERE institution_id = ? AND class_name LIKE ?) + (SELECT COUNT(*) FROM students WHERE institution_id = ? AND class_name LIKE ?) + (SELECT COUNT(*) FROM users WHERE institution_id = ? AND email LIKE ?) AS total');
    $stmt->bind_param('isisisis', $institutionId, $like, $institutionId, $like, $institutionId, $like, $institutionId, $emailLike);
    $stmt->execute();
    $leaks = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    if ($leaks !== 0) fail("Fixture cleanup leaked $leaks records.");
    echo json_encode(['status' => 'success']) . PHP_EOL;
    exit(0);
}

// 1. Resolve Technology
$stmt = $conn->prepare('SELECT t.id FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ? ORDER BY t.id LIMIT 1');
$stmt->bind_param('i', $institutionId);
$stmt->execute();
$technologyId = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
$stmt->close();
if ($technologyId < 1) fail('The E2E institution needs at least one technology.');

// 2. Create Teacher
$password = password_hash('E2E_TEST_not_used', PASSWORD_DEFAULT);
$teacherName = $prefix . 'TEACHER';
$teacherEmail = strtolower($prefix . 'teacher') . '@example.invalid';
$role = 'teacher';
$stmt = $conn->prepare('INSERT INTO users (institution_id, name, email, password, role, blocked) VALUES (?, ?, ?, ?, ?, 0)');
$stmt->bind_param('issss', $institutionId, $teacherName, $teacherEmail, $password, $role);
if (!$stmt->execute()) fail('Could not create teacher fixture.');
$teacherId = (int)$stmt->insert_id;
$stmt->close();

$stmt = $conn->prepare('INSERT INTO user_technologies (user_id, technology_id) VALUES (?, ?)');
$stmt->bind_param('ii', $teacherId, $technologyId);
if (!$stmt->execute()) fail('Could not assign teacher fixture to technology.');
$stmt->close();

// 3. Create Classes & Students
$classA = $prefix . 'CLASS_A';
$classB = $prefix . 'CLASS_B';
$section = 'A';
$classIds = [];
foreach ([$classA, $classB] as $className) {
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $stmt->bind_param('is', $institutionId, $className);
    if (!$stmt->execute()) fail('Could not create timetable class fixture: ' . $stmt->error);
    $classIds[$className] = (int)$stmt->insert_id;
    $conn->prepare("INSERT INTO academic_class_sections (institution_id,class_name,section,is_active) VALUES (?,?,?,1)")->execute([$institutionId,$className,$section]);
    $stmt->close();
}

$stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, academic_class_id, section, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')");
$rollA = 'R1_' . substr($prefix, -6);
$nameA = 'Student A ' . $prefix;
$academicClassId = $classIds[$classA];
$stmt->bind_param('iiisssis', $institutionId, $sessionId, $technologyId, $rollA, $nameA, $classA, $academicClassId, $section);
if (!$stmt->execute()) fail('Could not create student A fixture: ' . $stmt->error);

$rollB = 'R2_' . substr($prefix, -6);
$nameB = 'Student B ' . $prefix;
$academicClassId = $classIds[$classB];
$stmt->bind_param('iiisssis', $institutionId, $sessionId, $technologyId, $rollB, $nameB, $classB, $academicClassId, $section);
if (!$stmt->execute()) fail('Could not create student B fixture.');
$stmt->close();

// 4. Create Subject for Class A
$subjectName = $prefix . 'MATH';
$academicClassId = $classIds[$classA];
$stmt = $conn->prepare('INSERT INTO subjects (institution_id, technology_id, subject_name, class_name, academic_class_id, section, teacher_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
$stmt->bind_param('iissisi', $institutionId, $technologyId, $subjectName, $classA, $academicClassId, $section, $teacherId);
if (!$stmt->execute()) fail('Could not create subject fixture.');
$subjectId = (int)$stmt->insert_id;
$stmt->close();

echo json_encode([
    'institutionId' => $institutionId,
    'sessionId'     => $sessionId,
    'technologyId'  => $technologyId,
    'classA'        => $classA,
    'classB'        => $classB,
    'section'       => $section,
    'subjectId'     => $subjectId,
    'subjectName'   => $subjectName,
    'teacherId'     => $teacherId,
    'teacherName'   => $teacherName,
    'room'          => 'Room-101'
], JSON_UNESCAPED_SLASHES) . PHP_EOL;
