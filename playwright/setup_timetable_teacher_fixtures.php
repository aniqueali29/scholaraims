<?php

require_once __DIR__ . '/../connection/db_config.php';

function fail(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup(mysqli $conn, int $institutionId, string $prefix): void {
    $like = $prefix . '%';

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
    fail('Usage: php setup_timetable_teacher_fixtures.php setup|cleanup ADMIN_EMAIL E2E_TEST_PREFIX');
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
    $stmt = $conn->prepare('SELECT (SELECT COUNT(*) FROM subjects WHERE institution_id = ? AND subject_name LIKE ?) + (SELECT COUNT(*) FROM timetables WHERE institution_id = ? AND class_name LIKE ?) + (SELECT COUNT(*) FROM users WHERE institution_id = ? AND email LIKE ?) AS total');
    $stmt->bind_param('isisis', $institutionId, $like, $institutionId, $like, $institutionId, $emailLike);
    $stmt->execute();
    $leaks = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    if ($leaks !== 0) fail("Fixture cleanup leaked $leaks records.");
    echo json_encode(['status' => 'success']) . PHP_EOL;
    exit(0);
}

$stmt = $conn->prepare('SELECT t.id FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ? ORDER BY t.id LIMIT 1');
$stmt->bind_param('i', $institutionId);
$stmt->execute();
$technologyId = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
$stmt->close();
if ($technologyId < 1) fail('The E2E institution needs at least one technology.');

$password = password_hash('E2E_TEST_not_used', PASSWORD_DEFAULT);
$teachers = [];
foreach ([['DEFAULT', 0], ['OVERRIDE', 0], ['BLOCKED', 1]] as [$label, $blocked]) {
    $name = $prefix . $label;
    $email = strtolower($prefix . $label) . '@example.invalid';
    $role = 'teacher';
    $stmt = $conn->prepare('INSERT INTO users (institution_id, name, email, password, role, blocked) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('issssi', $institutionId, $name, $email, $password, $role, $blocked);
    if (!$stmt->execute()) fail('Could not create timetable teacher fixture.');
    $teachers[$label] = (int)$stmt->insert_id;
    $stmt->close();
}

$assignment = $conn->prepare('INSERT INTO user_technologies (user_id, technology_id) VALUES (?, ?)');
foreach ($teachers as $teacherId) {
    $assignment->bind_param('ii', $teacherId, $technologyId);
    if (!$assignment->execute()) fail('Could not assign timetable teacher fixture to technology.');
}
$assignment->close();

$mainClass = $prefix . 'MAIN_CLASS';
$conflictClass = $prefix . 'CONFLICT_CLASS';
$classIds = [];
foreach ([$mainClass, $conflictClass] as $className) {
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $stmt->bind_param('is', $institutionId, $className);
    if (!$stmt->execute()) fail('Could not create timetable class fixture: ' . $stmt->error);
    $classIds[$className] = (int)$stmt->insert_id;
    $conn->prepare("INSERT INTO academic_class_sections (institution_id,class_name,section,is_active) VALUES (?,?,'A',1)")->execute([$institutionId,$className]);
    $stmt->close();
}
$subjects = [];
foreach ([['MAIN_SUBJECT', $mainClass, $teachers['DEFAULT']], ['CONFLICT_SUBJECT', $conflictClass, $teachers['OVERRIDE']]] as [$label, $className, $teacherId]) {
    $name = $prefix . $label;
    $academicClassId = $classIds[$className];
    $stmt = $conn->prepare('INSERT INTO subjects (institution_id, technology_id, subject_name, class_name, academic_class_id, teacher_id) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('iissii', $institutionId, $technologyId, $name, $className, $academicClassId, $teacherId);
    if (!$stmt->execute()) fail('Could not create timetable subject fixture: ' . $stmt->error);
    $subjects[$label] = (int)$stmt->insert_id;
    $stmt->close();
}

echo json_encode([
    'institutionId' => $institutionId,
    'sessionId' => $sessionId,
    'technologyId' => $technologyId,
    'mainClass' => $mainClass,
    'conflictClass' => $conflictClass,
    'mainSubjectId' => $subjects['MAIN_SUBJECT'],
    'conflictSubjectId' => $subjects['CONFLICT_SUBJECT'],
    'defaultTeacherId' => $teachers['DEFAULT'],
    'overrideTeacherId' => $teachers['OVERRIDE'],
    'blockedTeacherId' => $teachers['BLOCKED'],
], JSON_UNESCAPED_SLASHES) . PHP_EOL;
