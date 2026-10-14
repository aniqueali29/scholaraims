<?php

require_once __DIR__ . '/../connection/db_config.php';

function failFixture(string $message): void
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanupStudentDashboardFixture(
    mysqli $conn,
    int $institutionId,
    int $studentId,
    string $prefix
): void {
    $homeworkTitle = $prefix . '_HOMEWORK';
    $announcementTitle = $prefix . '_ANNOUNCEMENT';
    $quizTitle = $prefix . '_QUIZ';
    $subjectName = $prefix . '_SUBJECT';
    $attendanceMarker = $prefix . '_ATTENDANCE';
    $timetableMarker = $prefix . '_TIMETABLE';
    $admissionMarker = $prefix . '_ADMISSION';

    $stmt = $conn->prepare('DELETE hs FROM homework_submissions hs JOIN homework h ON h.id = hs.homework_id WHERE h.institution_id = ? AND h.title = ?');
    $stmt->bind_param('is', $institutionId, $homeworkTitle);
    $stmt->execute();
    $stmt->close();

    foreach ([
        ['DELETE FROM homework WHERE institution_id = ? AND title = ?', $homeworkTitle],
        ['DELETE FROM announcements WHERE institution_id = ? AND title = ?', $announcementTitle],
        ['DELETE FROM quizzes WHERE institution_id = ? AND title = ?', $quizTitle],
        ['DELETE FROM timetables WHERE institution_id = ? AND room_number = ?', $timetableMarker],
    ] as [$sql, $value]) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('is', $institutionId, $value);
        $stmt->execute();
        $stmt->close();
    }

    if ($studentId > 0) {
        $stmt = $conn->prepare('DELETE FROM attendance WHERE institution_id = ? AND student_id = ? AND remarks = ?');
        $stmt->bind_param('iis', $institutionId, $studentId, $attendanceMarker);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare('DELETE FROM student_admissions WHERE institution_id = ? AND student_id = ? AND legacy_import_key = ?');
        $stmt->bind_param('iis', $institutionId, $studentId, $admissionMarker);
        $stmt->execute();
        $stmt->close();
    }

    $stmt = $conn->prepare('DELETE FROM subjects WHERE institution_id = ? AND subject_name = ?');
    $stmt->bind_param('is', $institutionId, $subjectName);
    $stmt->execute();
    $stmt->close();
}

$action = $argv[1] ?? '';
$studentEmail = trim($argv[2] ?? '');
$prefix = trim($argv[3] ?? '');
if (!in_array($action, ['setup', 'cleanup'], true)
    || $studentEmail === ''
    || !preg_match('/^E2E_TEST_[A-Z0-9_]+$/', $prefix)
) {
    failFixture('Usage: php setup_e2e_student_fixtures.php setup|cleanup STUDENT_EMAIL E2E_TEST_PREFIX');
}

$stmt = $conn->prepare('SELECT u.institution_id, i.active_session_id, u.username FROM users u JOIN institutions i ON i.id = u.institution_id WHERE u.email = ? AND u.role = \'student\' LIMIT 1');
$stmt->bind_param('s', $studentEmail);
$stmt->execute();
$account = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$account) {
    failFixture('Configured E2E student account was not found. Run setup_test_users.php first.');
}

$institutionId = (int)$account['institution_id'];
$sessionId = (int)($account['active_session_id'] ?? 0);
$username = (string)$account['username'];

$stmt = $conn->prepare('SELECT id FROM students WHERE institution_id = ? AND (email = ? OR username = ?) LIMIT 1');
$stmt->bind_param('iss', $institutionId, $studentEmail, $username);
$stmt->execute();
$studentId = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
$stmt->close();

cleanupStudentDashboardFixture($conn, $institutionId, $studentId, $prefix);
if ($action === 'cleanup') {
    echo json_encode(['status' => 'success', 'action' => 'cleanup']) . PHP_EOL;
    exit(0);
}

if ($studentId < 1) {
    failFixture('Configured E2E student profile was not found. Run setup_test_users.php first.');
}
if ($sessionId < 1) {
    $stmt = $conn->prepare('SELECT id FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, id DESC LIMIT 1');
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $sessionId = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
    $stmt->close();
}
if ($sessionId < 1) {
    failFixture('The E2E institution needs an academic session.');
}

$stmt = $conn->prepare('SELECT id, class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 ORDER BY id ASC LIMIT 1');
$stmt->bind_param('i', $institutionId);
$stmt->execute();
$academicClass = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$academicClass) {
    failFixture('The E2E institution needs an active academic class.');
}
$academicClassId = (int)$academicClass['id'];
$className = (string)$academicClass['class_name'];

$stmt = $conn->prepare('SELECT t.id, d.id AS department_id FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ? ORDER BY t.id ASC LIMIT 1');
$stmt->bind_param('i', $institutionId);
$stmt->execute();
$technology = $stmt->get_result()->fetch_assoc();
$technologyId = (int)($technology['id'] ?? 0);
$departmentId = (int)($technology['department_id'] ?? 0);
$stmt->close();
if ($technologyId < 1) {
    failFixture('The E2E institution needs a technology/program.');
}

$admissionMarker = $prefix . '_ADMISSION';
$stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, academic_class_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key) VALUES (?, ?, 'E2E-STD-01', ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'active', CURDATE(), ?)");
$stmt->bind_param('iiiiiiss', $institutionId, $studentId, $sessionId, $departmentId, $technologyId, $academicClassId, $className, $admissionMarker);
if (!$stmt->execute()) {
    failFixture('Could not create the student dashboard admission fixture: ' . $stmt->error);
}
$stmt->close();

// This is the dedicated E2E student profile created by setup_test_users.php.
$stmt = $conn->prepare("UPDATE students SET name = 'E2E Test Student', roll_no = 'E2E-STD-01', class_name = ?, academic_class_id = ?, technology_id = ?, section = 'A', session_id = ?, status = 'active' WHERE id = ? AND institution_id = ?");
$stmt->bind_param('siiiii', $className, $academicClassId, $technologyId, $sessionId, $studentId, $institutionId);
if (!$stmt->execute()) {
    failFixture('Could not normalize the dedicated E2E student profile.');
}
$stmt->close();

$subjectName = $prefix . '_SUBJECT';
$stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, academic_class_id, technology_id, section, is_archived) VALUES (?, ?, ?, ?, ?, 'A', 0)");
$stmt->bind_param('issii', $institutionId, $subjectName, $className, $academicClassId, $technologyId);
if (!$stmt->execute()) {
    failFixture('Could not create the student dashboard subject fixture.');
}
$subjectId = (int)$stmt->insert_id;
$stmt->close();

$attendanceMarker = $prefix . '_ATTENDANCE';
$stmt = $conn->prepare('SELECT COUNT(*) AS total FROM attendance WHERE institution_id = ? AND student_id = ? AND COALESCE(remarks, \'\') <> ?');
$stmt->bind_param('iis', $institutionId, $studentId, $attendanceMarker);
$stmt->execute();
$unownedAttendance = (int)$stmt->get_result()->fetch_assoc()['total'];
$stmt->close();
if ($unownedAttendance > 0) {
    cleanupStudentDashboardFixture($conn, $institutionId, $studentId, $prefix);
    failFixture('The dedicated E2E student has attendance outside this fixture; refusing to delete or overwrite it.');
}

$stmt = $conn->prepare("INSERT INTO attendance (institution_id, session_id, student_id, date, subject_id, class_name, academic_class_id, section, status, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, 'A', ?, ?)");
for ($i = 1; $i <= 10; $i++) {
    $attendanceDate = date('Y-m-d', strtotime("-{$i} days"));
    $status = $i <= 8 ? 'present' : 'absent';
    $stmt->bind_param('iiisisiss', $institutionId, $sessionId, $studentId, $attendanceDate, $subjectId, $className, $academicClassId, $status, $attendanceMarker);
    if (!$stmt->execute()) {
        failFixture('Could not create attendance fixtures.');
    }
}
$stmt->close();

$timetableMarker = $prefix . '_TIMETABLE';
$stmt = $conn->prepare("INSERT INTO timetables (institution_id, session_id, class_name, academic_class_id, technology_id, section, subject_id, is_break, break_label, day_of_week, start_time, end_time, room_number, color_code) VALUES (?, ?, ?, ?, ?, 'A', ?, ?, ?, ?, ?, ?, ?, '#3b82f6')");
foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $day) {
    $isBreak = 0;
    $breakLabel = null;
    $start = '09:00:00';
    $end = '10:00:00';
    $stmt->bind_param('iisiiiisssss', $institutionId, $sessionId, $className, $academicClassId, $technologyId, $subjectId, $isBreak, $breakLabel, $day, $start, $end, $timetableMarker);
    if (!$stmt->execute()) failFixture('Could not create timetable fixtures: ' . $stmt->error);

    $isBreak = 1;
    $breakLabel = 'Lunch & Prayer Break';
    $breakSubjectId = null;
    $start = '12:00:00';
    $end = '13:00:00';
    $stmt->bind_param('iisiiiisssss', $institutionId, $sessionId, $className, $academicClassId, $technologyId, $breakSubjectId, $isBreak, $breakLabel, $day, $start, $end, $timetableMarker);
    if (!$stmt->execute()) failFixture('Could not create timetable break fixtures: ' . $stmt->error);
}
$stmt->close();

$homeworkTitle = $prefix . '_HOMEWORK';
$homeworkToken = hash('sha256', $prefix . '_HOMEWORK');
$homeworkDueDate = date('Y-m-d', strtotime('+7 days'));
$stmt = $conn->prepare("INSERT INTO homework (institution_id, session_id, class_name, academic_class_id, technology_id, section, subject_id, title, description, due_date, token) VALUES (?, ?, ?, ?, ?, 'A', ?, ?, 'Solve chapter 4 exercises completely.', ?, ?)");
$stmt->bind_param('iisiiisss', $institutionId, $sessionId, $className, $academicClassId, $technologyId, $subjectId, $homeworkTitle, $homeworkDueDate, $homeworkToken);
if (!$stmt->execute()) failFixture('Could not create homework fixture.');
$stmt->close();

$announcementTitle = $prefix . '_ANNOUNCEMENT';
$stmt = $conn->prepare("INSERT INTO announcements (institution_id, title, message, audience, target_class, priority, category) VALUES (?, ?, 'All students are invited to the annual tech symposium.', 'students', 'all', 'urgent', 'General')");
$stmt->bind_param('is', $institutionId, $announcementTitle);
if (!$stmt->execute()) failFixture('Could not create announcement fixture.');
$stmt->close();

$quizTitle = $prefix . '_QUIZ';
$quizToken = hash('sha256', $prefix . '_QUIZ');
$stmt = $conn->prepare("INSERT INTO quizzes (token, institution_id, session_id, subject_id, class_name, academic_class_id, technology_id, section, title, description, duration_minutes, total_marks, start_time, end_time) VALUES (?, ?, ?, ?, ?, ?, ?, 'A', ?, 'Midterm examination quiz', 60, 100, NOW(), DATE_ADD(NOW(), INTERVAL 7 DAY))");
$stmt->bind_param('siiisiis', $quizToken, $institutionId, $sessionId, $subjectId, $className, $academicClassId, $technologyId, $quizTitle);
if (!$stmt->execute()) failFixture('Could not create quiz fixture.');
$stmt->close();

$invoiceTitle = 'E2E_TEST_Student_Tuition';
$stmt = $conn->prepare("SELECT COUNT(*) AS total FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND title = ? AND status <> 'paid' AND (total_amount - paid_amount) = 5500.00");
$stmt->bind_param('iis', $institutionId, $studentId, $invoiceTitle);
$stmt->execute();
$invoiceReady = (int)$stmt->get_result()->fetch_assoc()['total'] > 0;
$stmt->close();
if (!$invoiceReady) {
    cleanupStudentDashboardFixture($conn, $institutionId, $studentId, $prefix);
    failFixture('Canonical E2E student invoice is missing. Run setup_test_users.php first.');
}

echo json_encode([
    'status' => 'success',
    'action' => 'setup',
    'studentId' => $studentId,
    'subjectId' => $subjectId,
    'sessionId' => $sessionId,
]) . PHP_EOL;
