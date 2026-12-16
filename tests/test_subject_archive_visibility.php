<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/TimetableService.php';
require_once __DIR__ . '/../includes/AttendanceService.php';
require_once __DIR__ . '/../includes/HomeworkService.php';
require_once __DIR__ . '/../includes/QuizService.php';
require_once __DIR__ . '/../includes/GradingSetupService.php';
require_once __DIR__ . '/../includes/OnlineClassService.php';

function archive_visibility_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

function archive_visibility_ids(array $rows): array {
    return array_map('intval', array_column($rows, 'id'));
}

$exitCode = 0;
$conn->begin_transaction();

try {
    $institution = $conn->query('SELECT id FROM institutions ORDER BY id LIMIT 1')->fetch_assoc();
    archive_visibility_assert((bool)$institution, 'No institution is available for the archive visibility test.');

    $institutionId = (int)$institution['id'];
    $subjectCountBefore = (new TimetableService($conn, $institutionId))->getClassManagementOverview()['total_subjects'];
    $suffix = strtoupper(bin2hex(random_bytes(4)));
    $className = 'DEV_TEST_ARCHIVE_' . $suffix;
    $classFixture = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 993, 1)');
    archive_visibility_assert($classFixture->execute([$institutionId, $className]), 'Could not create the active class fixture.');
    $activeName = 'DEV_TEST_ACTIVE_' . $suffix;
    $assignedName = 'DEV_TEST_ASSIGNED_' . $suffix;
    $archivedName = 'DEV_TEST_ARCHIVED_' . $suffix;

    $insert = $conn->prepare('INSERT INTO subjects (institution_id, subject_name, class_name, is_archived) VALUES (?, ?, ?, ?)');
    $active = 0;
    $insert->bind_param('issi', $institutionId, $activeName, $className, $active);
    archive_visibility_assert($insert->execute(), 'Could not create the active test subject.');
    $activeId = (int)$insert->insert_id;
    $archived = 1;
    $insert->bind_param('issi', $institutionId, $archivedName, $className, $archived);
    archive_visibility_assert($insert->execute(), 'Could not create the archived test subject.');
    $archivedId = (int)$insert->insert_id;
    $insert->close();

    $teacherName = 'DEV_TEST Teacher ' . $suffix;
    $teacherEmail = 'dev-test-subject-' . strtolower($suffix) . '@example.invalid';
    $teacherPassword = password_hash('DEV_TEST_not_used', PASSWORD_DEFAULT);
    $teacherRole = 'teacher';
    $teacherInsert = $conn->prepare('INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, ?, ?)');
    $teacherInsert->bind_param('issss', $institutionId, $teacherName, $teacherEmail, $teacherPassword, $teacherRole);
    archive_visibility_assert($teacherInsert->execute(), 'Could not create the assigned teacher test user.');
    $teacherId = (int)$teacherInsert->insert_id;
    $teacherInsert->close();

    $assignedInsert = $conn->prepare('INSERT INTO subjects (institution_id, subject_name, class_name, is_archived, teacher_id) VALUES (?, ?, ?, 0, ?)');
    $assignedInsert->bind_param('issi', $institutionId, $assignedName, $className, $teacherId);
    archive_visibility_assert($assignedInsert->execute(), 'Could not create the assigned test subject.');
    $assignedId = (int)$assignedInsert->insert_id;
    $assignedInsert->close();

    $subjectCountAfter = (new TimetableService($conn, $institutionId))->getClassManagementOverview()['total_subjects'];
    archive_visibility_assert($subjectCountAfter === $subjectCountBefore + 2, 'Active subject KPI counted the archived subject.');

    $subjectService = new TimetableService($conn, $institutionId);
    $unassignedIds = archive_visibility_ids($subjectService->getSubjectsList(['archive' => 'active', 'assigned_teacher' => -1], false, []));
    archive_visibility_assert(in_array($activeId, $unassignedIds, true), 'Unassigned filter omitted an unassigned subject.');
    archive_visibility_assert(!in_array($assignedId, $unassignedIds, true), 'Unassigned filter included an assigned subject.');
    $assignedIds = archive_visibility_ids($subjectService->getSubjectsList(['archive' => 'active', 'assigned_teacher' => $teacherId], false, []));
    archive_visibility_assert(in_array($assignedId, $assignedIds, true), 'Teacher filter omitted its assigned subject.');
    archive_visibility_assert(!in_array($activeId, $assignedIds, true), 'Teacher filter included an unassigned subject.');

    $subjectLists = [
        'timetable' => (new TimetableService($conn, $institutionId))->getFilterOptions(null, 'super_admin')['subjects'],
        'attendance' => (new AttendanceService($conn, $institutionId))->getAllSubjects(),
        'homework' => (new HomeworkService($conn, $institutionId))->getAllSubjects(),
        'quiz' => (new QuizService($conn, $institutionId))->getSubjects(),
        'grading' => GradingSetupService::getSetupOptions($conn, $institutionId)['subjects'],
        'online class' => (new OnlineClassService($conn, $institutionId))->getSubjects(),
    ];

    foreach ($subjectLists as $module => $subjects) {
        $ids = archive_visibility_ids($subjects);
        archive_visibility_assert(in_array($activeId, $ids, true), ucfirst($module) . ' omitted the active subject.');
        archive_visibility_assert(!in_array($archivedId, $ids, true), ucfirst($module) . ' exposed the archived subject.');
    }

    $timetableResult = (new TimetableService($conn, $institutionId))->saveSlot(0, 'DEV_TEST', [
        'class_name' => $className,
        'subject_id' => $archivedId,
        'day' => 'Monday',
        'start_time' => '09:00',
        'end_time' => '10:00',
    ]);
    archive_visibility_assert(($timetableResult['status'] ?? '') === 'error', 'Timetable accepted an archived subject.');

    $attendanceResult = (new AttendanceService($conn, $institutionId))->markAttendanceBatch(date('Y-m-d'), $archivedId, [1 => 'present']);
    archive_visibility_assert(empty($attendanceResult['success']), 'Attendance accepted an archived subject.');

    $homeworkResult = (new HomeworkService($conn, $institutionId))->addHomework([
        'class_name' => $className,
        'subject_id' => $archivedId,
        'title' => 'DEV_TEST archived subject rejection',
        'due_date' => date('Y-m-d', strtotime('+1 day')),
    ]);
    archive_visibility_assert(empty($homeworkResult['success']), 'Homework accepted an archived subject.');

    echo "Subject archive visibility checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    $conn->rollback();
}

exit($exitCode);
