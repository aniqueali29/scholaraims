<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/GradingSetupService.php';

function fail(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup(mysqli $conn, int $institutionId, string $prefix): void {
    $like = $prefix . '%';
    $broadLike = 'E2E_TEST_ACAD_%';

    // Delete quizzes, generated grade events, and dependent records
    $stmt = $conn->prepare("DELETE ae FROM assessment_events ae JOIN quizzes q ON ae.source_type = 'quiz' AND ae.source_id = q.id WHERE q.institution_id = ? AND (q.title LIKE ? OR q.class_name LIKE ? OR q.title LIKE ? OR q.class_name LIKE ?)");
    $stmt->bind_param('issss', $institutionId, $like, $like, $broadLike, $broadLike);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE sn FROM student_notifications sn JOIN quizzes q ON sn.source_type = 'quiz' AND sn.source_id = q.id WHERE q.institution_id = ? AND (q.title LIKE ? OR q.class_name LIKE ? OR q.title LIKE ? OR q.class_name LIKE ?)");
    $stmt->bind_param('issss', $institutionId, $like, $like, $broadLike, $broadLike);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE qa FROM quiz_answers qa JOIN quizzes q ON qa.quiz_id = q.id WHERE q.institution_id = ? AND (q.title LIKE ? OR q.class_name LIKE ? OR q.title LIKE ? OR q.class_name LIKE ?)');
    $stmt->bind_param('issss', $institutionId, $like, $like, $broadLike, $broadLike);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE qa FROM quiz_attempts qa JOIN quizzes q ON qa.quiz_id = q.id WHERE q.institution_id = ? AND (q.title LIKE ? OR q.class_name LIKE ? OR q.title LIKE ? OR q.class_name LIKE ?)');
    $stmt->bind_param('issss', $institutionId, $like, $like, $broadLike, $broadLike);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE qq FROM quiz_questions qq JOIN quizzes q ON qq.quiz_id = q.id WHERE q.institution_id = ? AND (q.title LIKE ? OR q.class_name LIKE ? OR q.title LIKE ? OR q.class_name LIKE ?)');
    $stmt->bind_param('issss', $institutionId, $like, $like, $broadLike, $broadLike);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM quizzes WHERE institution_id = ? AND (title LIKE ? OR class_name LIKE ? OR title LIKE ? OR class_name LIKE ?)');
    $stmt->bind_param('issss', $institutionId, $like, $like, $broadLike, $broadLike);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE ae FROM assessment_events ae JOIN homework h ON ae.source_type = 'homework' AND ae.source_id = h.id WHERE h.institution_id = ? AND (h.title LIKE ? OR h.class_name LIKE ? OR h.title LIKE ? OR h.class_name LIKE ?)");
    $stmt->bind_param('issss', $institutionId, $like, $like, $broadLike, $broadLike);
    $stmt->execute();
    $stmt->close();

    // Delete online classes
    $stmt = $conn->prepare('DELETE FROM online_classes WHERE institution_id = ? AND (title LIKE ? OR class_name LIKE ? OR title LIKE ? OR class_name LIKE ?)');
    $stmt->bind_param('issss', $institutionId, $like, $like, $broadLike, $broadLike);
    $stmt->execute();
    $stmt->close();

    // Delete homework & submissions
    $stmt = $conn->prepare('DELETE hs FROM homework_submissions hs JOIN homework h ON hs.homework_id = h.id WHERE h.institution_id = ? AND (h.title LIKE ? OR h.class_name LIKE ? OR h.title LIKE ? OR h.class_name LIKE ?)');
    $stmt->bind_param('issss', $institutionId, $like, $like, $broadLike, $broadLike);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM homework WHERE institution_id = ? AND (title LIKE ? OR class_name LIKE ? OR title LIKE ? OR class_name LIKE ?)');
    $stmt->bind_param('issss', $institutionId, $like, $like, $broadLike, $broadLike);
    $stmt->execute();
    $stmt->close();

    // Delete performance records
    $stmt = $conn->prepare('DELETE p FROM performance p JOIN assessment_events ae ON p.assessment_event_id = ae.id WHERE p.institution_id = ? AND (ae.title LIKE ? OR ae.title LIKE ?)');
    $stmt->bind_param('iss', $institutionId, $like, $broadLike);
    $stmt->execute();
    $stmt->close();

    // Delete assessment events
    $stmt = $conn->prepare('DELETE FROM assessment_events WHERE institution_id = ? AND (title LIKE ? OR title LIKE ?)');
    $stmt->bind_param('iss', $institutionId, $like, $broadLike);
    $stmt->execute();
    $stmt->close();

    // Delete grading schemes
    $stmt = $conn->prepare('DELETE gc FROM grading_categories gc JOIN grading_schemes gs ON gc.scheme_id = gs.id WHERE gs.institution_id = ? AND (gs.name LIKE ? OR gs.name LIKE ?)');
    $stmt->bind_param('iss', $institutionId, $like, $broadLike);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM grading_schemes WHERE institution_id = ? AND (name LIKE ? OR name LIKE ?)');
    $stmt->bind_param('iss', $institutionId, $like, $broadLike);
    $stmt->execute();
    $stmt->close();

    // Delete students
    $stmt = $conn->prepare('DELETE FROM students WHERE institution_id = ? AND (class_name LIKE ? OR class_name LIKE ?)');
    $stmt->bind_param('iss', $institutionId, $like, $broadLike);
    $stmt->execute();
    $stmt->close();

    // Delete subjects
    $stmt = $conn->prepare('DELETE FROM subjects WHERE institution_id = ? AND (subject_name LIKE ? OR class_name LIKE ? OR subject_name LIKE ? OR class_name LIKE ?)');
    $stmt->bind_param('issss', $institutionId, $like, $like, $broadLike, $broadLike);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM academic_classes WHERE institution_id = ? AND (class_name LIKE ? OR class_name LIKE ?)');
    $stmt->bind_param('iss', $institutionId, $like, $broadLike);
    $stmt->execute();
    $stmt->close();

    // Delete technologies
    $stmt = $conn->prepare('DELETE t FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = ? AND (t.name LIKE ? OR t.name LIKE ?)');
    $stmt->bind_param('iss', $institutionId, $like, $broadLike);
    $stmt->execute();
    $stmt->close();

    // Delete admin logs
    $detailsLike = '%' . $prefix . '%';
    $broadDetailsLike = '%E2E_TEST_ACAD_%';
    $stmt = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ? AND (details LIKE ? OR details LIKE ?)');
    $stmt->bind_param('iss', $institutionId, $detailsLike, $broadDetailsLike);
    $stmt->execute();
    $stmt->close();
}

$action = $argv[1] ?? '';
$adminEmail = $argv[2] ?? '';
$prefix = $argv[3] ?? '';

if (!$action || !$adminEmail || !$prefix) {
    fail('Usage: php setup_academic_lifecycle_fixtures.php <setup|cleanup> <adminEmail> <prefix>');
}

$stmt = $conn->prepare('SELECT u.id, u.institution_id, i.active_session_id FROM users u JOIN institutions i ON i.id = u.institution_id WHERE u.email = ? LIMIT 1');
$stmt->bind_param('s', $adminEmail);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$admin) {
    fail('Admin user not found');
}

$institutionId = (int)$admin['institution_id'];
$adminUserId = (int)$admin['id'];
$effectiveSess = getEffectiveSessionId($conn, $institutionId);
$sessionId = ($effectiveSess > 0) ? $effectiveSess : (int)($admin['active_session_id'] ?? 1);

if ($action === 'cleanup') {
    cleanup($conn, $institutionId, $prefix);
    echo json_encode(['status' => 'cleaned']);
    exit(0);
}

if ($action === 'verify') {
    $like = $prefix . '%';
    $quizStmt = $conn->prepare("SELECT COUNT(*) AS total FROM quizzes q JOIN assessment_events ae ON ae.id = q.assessment_event_id AND ae.source_type = 'quiz' AND ae.source_id = q.id WHERE q.institution_id = ? AND q.title LIKE ?");
    $quizStmt->bind_param('is', $institutionId, $like);
    $quizStmt->execute();
    $quizLinks = (int)($quizStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $quizStmt->close();

    $homeworkStmt = $conn->prepare("SELECT COUNT(*) AS total FROM homework h JOIN assessment_events ae ON ae.id = h.assessment_event_id AND ae.source_type = 'homework' AND ae.source_id = h.id WHERE h.institution_id = ? AND h.title LIKE ?");
    $homeworkStmt->bind_param('is', $institutionId, $like);
    $homeworkStmt->execute();
    $homeworkLinks = (int)($homeworkStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $homeworkStmt->close();

    echo json_encode(['quizLinks' => $quizLinks, 'homeworkLinks' => $homeworkLinks]);
    exit(0);
}

if ($action !== 'setup') {
    fail("Unknown action: {$action}");
}

cleanup($conn, $institutionId, $prefix);

// 1. Get first department
$stmt = $conn->prepare('SELECT id FROM departments WHERE institution_id = ? ORDER BY id ASC LIMIT 1');
$stmt->bind_param('i', $institutionId);
$stmt->execute();
$deptRow = $stmt->get_result()->fetch_assoc();
$stmt->close();

$deptId = $deptRow ? (int)$deptRow['id'] : 0;
if (!$deptId) {
    $deptName = $prefix . 'Dept';
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $institutionId, $deptName);
    $stmt->execute();
    $deptId = (int)$conn->insert_id;
    $stmt->close();
}

// 2. Create Technology
$techName = $prefix . 'Tech';
$stmt = $conn->prepare('INSERT INTO technologies (dept_id, name) VALUES (?, ?)');
$stmt->bind_param('is', $deptId, $techName);
$stmt->execute();
$techId = (int)$conn->insert_id;
$stmt->close();

// 3. Create Class & Students
$className = $prefix . 'Class';
$section = 'A';
$stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
$stmt->bind_param('is', $institutionId, $className);
if (!$stmt->execute()) fail('Could not create academic class fixture: ' . $stmt->error);
$academicClassId = (int)$stmt->insert_id;
$stmt->close();

$r1 = 'R1_' . substr(md5($prefix . '1'), 0, 10);
$n1 = $prefix . 'Student_1';
$stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, department_id, technology_id, roll_no, name, class_name, academic_class_id, section, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
$stmt->bind_param('iiiisssis', $institutionId, $sessionId, $deptId, $techId, $r1, $n1, $className, $academicClassId, $section);
if (!$stmt->execute()) fail('Could not create academic student fixture: ' . $stmt->error);
$student1Id = (int)$conn->insert_id;

$r2 = 'R2_' . substr(md5($prefix . '2'), 0, 10);
$n2 = $prefix . 'Student_2';
$stmt->bind_param('iiiisssis', $institutionId, $sessionId, $deptId, $techId, $r2, $n2, $className, $academicClassId, $section);
if (!$stmt->execute()) fail('Could not create academic student fixture: ' . $stmt->error);
$student2Id = (int)$conn->insert_id;
$stmt->close();

// 4. Create Subject
$subjName = $prefix . 'Subject';
$stmt = $conn->prepare('INSERT INTO subjects (institution_id, technology_id, subject_name, class_name, academic_class_id, section, is_archived) VALUES (?, ?, ?, ?, ?, ?, 0)');
$stmt->bind_param('iissis', $institutionId, $techId, $subjName, $className, $academicClassId, $section);
if (!$stmt->execute()) fail('Could not create academic subject fixture: ' . $stmt->error);
$subjectId = (int)$conn->insert_id;
$stmt->close();

// 5. Create Grading Scheme with 100% weights and Activate
$schemeName = $prefix . 'Scheme';
$schemeRes = GradingSetupService::createGradingScheme($conn, $institutionId, $schemeName, $adminUserId);
$schemeId = (int)($schemeRes['id'] ?? 0);

GradingSetupService::addCategory($conn, $institutionId, $schemeId, 'Assignments', 50.0, 'Simple Average');
GradingSetupService::addCategory($conn, $institutionId, $schemeId, 'Quizzes', 50.0, 'Marks-Weighted Average');
GradingSetupService::updateGradingSchemeStatus($conn, $institutionId, $schemeId, 'Active');

$cats = GradingSetupService::getCategories($conn, $institutionId, $schemeId);
$catId = (int)($cats[0]['id'] ?? 0);

// 6. Create Assessment Event & Performance Record
$eventTitle = $prefix . 'Midterm_Event';
$evRes = GradingSetupService::createAssessmentEvent($conn, $institutionId, $catId, $eventTitle, $sessionId, $subjectId, 100.0, date('Y-m-d'), $adminUserId);

$stmt = $conn->prepare('SELECT id FROM assessment_events WHERE institution_id = ? AND title = ? LIMIT 1');
$stmt->bind_param('is', $institutionId, $eventTitle);
$stmt->execute();
$eventId = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
$stmt->close();

require_once __DIR__ . '/../includes/StudentService.php';
if ($eventId > 0) {
    $stdService = new StudentService($conn, $institutionId, $sessionId);
    $stdService->saveBulkPerformanceConfigurable($eventId, [$student1Id => 88.0, $student2Id => 92.0], $adminEmail);
}

// 7. Seed initial Homework
$hwToken = bin2hex(random_bytes(16));
$hwTitle = $prefix . 'Initial_HW';
$hwDesc = 'Initial homework description';
$hwDueDate = date('Y-m-d', strtotime('+7 days'));
$stmt = $conn->prepare("INSERT INTO homework (institution_id, session_id, department_id, technology_id, class_name, section, subject_id, title, description, due_date, created_by, token) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->bind_param('iiiississsis', $institutionId, $sessionId, $deptId, $techId, $className, $section, $subjectId, $hwTitle, $hwDesc, $hwDueDate, $adminUserId, $hwToken);
$stmt->execute();
$hwId = (int)$conn->insert_id;
$stmt->close();

// 8. Seed initial Online Class
$classTitle = $prefix . 'Initial_Class';
$classDate = date('Y-m-d', strtotime('+3 days'));
$cDesc = 'Initial online demonstration';
$cPlatform = 'gmeet';
$cUrl = 'https://meet.google.com/abc-defg-hij';
$cTime = '10:00:00';
$cDuration = 45;
$stmt = $conn->prepare("INSERT INTO online_classes (institution_id, session_id, department_id, technology_id, class_name, section, subject_id, title, description, platform, meeting_url, class_date, start_time, duration_minutes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->bind_param('iiiississssssii', $institutionId, $sessionId, $deptId, $techId, $className, $section, $subjectId, $classTitle, $cDesc, $cPlatform, $cUrl, $classDate, $cTime, $cDuration, $adminUserId);
$stmt->execute();
$onlineClassId = (int)$conn->insert_id;
$stmt->close();

echo json_encode([
    'institutionId' => $institutionId,
    'sessionId'     => $sessionId,
    'deptId'        => $deptId,
    'technologyId'  => $techId,
    'className'     => $className,
    'section'       => $section,
    'subjectId'     => $subjectId,
    'subjectName'   => $subjName,
    'student1Id'    => $student1Id,
    'student2Id'    => $student2Id,
    'schemeId'      => $schemeId,
    'eventId'       => $eventId,
    'eventTitle'    => $eventTitle,
    'hwId'          => $hwId,
    'onlineClassId' => $onlineClassId,
    'prefix'        => $prefix
]);
