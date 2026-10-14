<?php
/**
 * Setup attendance test fixtures for Playwright E2E Spec 33
 */

require_once __DIR__ . '/../connection/db_config.php';

function fail(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup(mysqli $conn, int $institutionId, string $prefix): void {
    $like = $prefix . '%';

    $stmt = $conn->prepare('DELETE a FROM attendance a JOIN students s ON s.id = a.student_id WHERE a.institution_id = ? AND s.name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE ga FROM global_attendance ga JOIN students s ON s.id = ga.student_id WHERE ga.institution_id = ? AND s.name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM attendance_sessions WHERE institution_id = ? AND class_name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM subjects WHERE institution_id = ? AND subject_name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM students WHERE institution_id = ? AND name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM academic_classes WHERE institution_id = ? AND class_name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $detailsLike = '%' . $prefix . '%';
    $stmt = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ? AND details LIKE ?');
    $stmt->bind_param('is', $institutionId, $detailsLike);
    $stmt->execute();
    $stmt->close();
}

$action = $argv[1] ?? '';
$userEmail = trim($argv[2] ?? '');
$prefix = trim($argv[3] ?? '');

if (!in_array($action, ['setup', 'cleanup'], true) || $userEmail === '' || !preg_match('/^E2E_TEST_[A-Z0-9_]+$/', $prefix)) {
    fail('Usage: php setup_attendance_fixtures.php setup|cleanup USER_EMAIL E2E_TEST_PREFIX');
}

$stmt = $conn->prepare('SELECT u.institution_id, i.active_session_id FROM users u JOIN institutions i ON i.id = u.institution_id WHERE u.email = ? LIMIT 1');
$stmt->bind_param('s', $userEmail);
$stmt->execute();
$account = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$account) fail('Configured E2E user was not found.');

$institutionId = (int)$account['institution_id'];
$sessionId = (int)($account['active_session_id'] ?? 0);
if ($sessionId < 1) {
    $stmt = $conn->prepare('SELECT id FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, id DESC LIMIT 1');
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $sessionId = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
    $stmt->close();
}
if ($sessionId < 1) fail('The E2E institution needs an active academic session.');

cleanup($conn, $institutionId, $prefix);

if ($action === 'cleanup') {
    $like = $prefix . '%';
    $stmt = $conn->prepare('SELECT (SELECT COUNT(*) FROM students WHERE institution_id = ? AND name LIKE ?) + (SELECT COUNT(*) FROM subjects WHERE institution_id = ? AND subject_name LIKE ?) AS total');
    $stmt->bind_param('isis', $institutionId, $like, $institutionId, $like);
    $stmt->execute();
    $leaks = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    if ($leaks !== 0) fail("Fixture cleanup leaked $leaks records.");
    echo json_encode(['status' => 'success']) . PHP_EOL;
    exit(0);
}

// Setup fixtures:
$className = $prefix . 'Class';
$section = 'A';
$subjectName = $prefix . 'Subject';

$stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
$stmt->bind_param('is', $institutionId, $className);
if (!$stmt->execute()) fail('Could not create attendance class fixture: ' . $stmt->error);
$academicClassId = (int)$stmt->insert_id;
$stmt->close();

// 1. Subject
$stmt = $conn->prepare('INSERT INTO subjects (institution_id, subject_name, class_name, academic_class_id, section) VALUES (?, ?, ?, ?, ?)');
$stmt->bind_param('issis', $institutionId, $subjectName, $className, $academicClassId, $section);
if (!$stmt->execute()) fail('Could not create subject fixture: ' . $stmt->error);
$subjectId = (int)$stmt->insert_id;
$stmt->close();

// 2. Student
$roll = 'E2E-' . substr(hash('sha256', $prefix), 0, 8);
$name = $prefix . 'Student';
$stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, academic_class_id, section, status, parent_phone) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', '+923001234567')");
$stmt->bind_param('iisssis', $institutionId, $sessionId, $roll, $name, $className, $academicClassId, $section);
if (!$stmt->execute()) fail('Could not create student fixture.');
$studentId = (int)$stmt->insert_id;
$stmt->close();

// 3. Mark Initial Attendance
$today = date('Y-m-d');
$stmt = $conn->prepare("INSERT INTO attendance (institution_id, session_id, class_name, section, student_id, date, subject_id, status, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, 'present', 'E2E Test Initial')");
$stmt->bind_param('iissisi', $institutionId, $sessionId, $className, $section, $studentId, $today, $subjectId);
$stmt->execute();
$stmt->close();

echo json_encode([
    'institutionId' => $institutionId,
    'sessionId'     => $sessionId,
    'studentId'     => $studentId,
    'subjectId'     => $subjectId,
    'className'     => $className,
    'section'       => $section,
    'rollNo'        => $roll,
    'subjectName'   => $subjectName
]) . PHP_EOL;
