<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/TimetableService.php';

function timetable_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$sessionId = 0;
$subjectIds = [];
$staffIds = [];
$technologyIds = [];
$exitCode = 0;

try {
    foreach (['one', 'two'] as $index) {
        $name = 'E2E_TEST Timetable ' . $index . ' ' . $suffix;
        $email = 'e2e-timetable-' . $index . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email) VALUES (?, ?)');
        $stmt->bind_param('ss', $name, $email);
        timetable_assert($stmt->execute(), 'Could not create test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }
    [$firstInstitutionId, $secondInstitutionId] = $institutionIds;

    $sessionName = 'E2E_TEST_TIMETABLE_' . $suffix;
    $sessionStmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $sessionStmt->bind_param('iss', $firstInstitutionId, $sessionName, $sessionName);
    timetable_assert($sessionStmt->execute(), 'Could not create test session.');
    $sessionId = (int)$sessionStmt->insert_id;
    $sessionStmt->close();

    $className = 'E2E Class ' . $suffix;

    $departmentName = 'E2E_TEST Department ' . $suffix;
    $departmentStmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $departmentStmt->bind_param('is', $firstInstitutionId, $departmentName);
    timetable_assert($departmentStmt->execute(), 'Could not create timetable test department.');
    $departmentId = (int)$departmentStmt->insert_id;
    $departmentStmt->close();

    foreach (['Program A', 'Program B'] as $technologyName) {
        $technologyStmt = $conn->prepare('INSERT INTO technologies (dept_id, name) VALUES (?, ?)');
        $technologyStmt->bind_param('is', $departmentId, $technologyName);
        timetable_assert($technologyStmt->execute(), 'Could not create timetable test technology.');
        $technologyIds[] = (int)$technologyStmt->insert_id;
        $technologyStmt->close();
    }

    $studentRoll = 'E2E-' . $suffix;
    $studentName = 'E2E Student ' . $suffix;
    $sectionA = 'A';
    $studentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'active')");
    $studentStmt->bind_param('iiissss', $firstInstitutionId, $sessionId, $technologyIds[0], $studentRoll, $studentName, $className, $sectionA);
    timetable_assert($studentStmt->execute(), 'Could not create section-scoping student fixture.');
    $studentStmt->close();

    $programBSubject = 'E2E Program B Subject ' . $suffix;
    $sectionB = 'B';
    $programBSubjectStmt = $conn->prepare('INSERT INTO subjects (institution_id, subject_name, class_name, section, technology_id) VALUES (?, ?, ?, ?, ?)');
    $programBSubjectStmt->bind_param('isssi', $firstInstitutionId, $programBSubject, $className, $sectionB, $technologyIds[1]);
    timetable_assert($programBSubjectStmt->execute(), 'Could not create section-scoping subject fixture.');
    $programBSubjectId = (int)$programBSubjectStmt->insert_id;
    $programBSubjectStmt->close();
    foreach ([$firstInstitutionId, $secondInstitutionId] as $index => $institutionId) {
        $subjectName = 'E2E Subject ' . $institutionId;
        $subjectStmt = $conn->prepare('INSERT INTO subjects (institution_id, subject_name, class_name) VALUES (?, ?, ?)');
        $subjectStmt->bind_param('iss', $institutionId, $subjectName, $className);
        timetable_assert($subjectStmt->execute(), 'Could not create test subject.');
        $subjectIds[] = (int)$subjectStmt->insert_id;
        $subjectStmt->close();

        $staffName = 'E2E Staff ' . $institutionId;
        $staffEmail = 'e2e-timetable-staff-' . $institutionId . '-' . strtolower($suffix) . '@example.invalid';
        $password = password_hash('E2E_TEST_not_used', PASSWORD_DEFAULT);
        $role = $index === 0 ? 'teacher' : 'staff';
        $staffStmt = $conn->prepare('INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, ?, ?)');
        $staffStmt->bind_param('issss', $institutionId, $staffName, $staffEmail, $password, $role);
        timetable_assert($staffStmt->execute(), 'Could not create test staff member.');
        $staffIds[] = (int)$staffStmt->insert_id;
        $staffStmt->close();
    }
    $subjectIds[] = $programBSubjectId;

    $service = new TimetableService($conn, $firstInstitutionId, $sessionId);
    timetable_assert($service->getSectionsForClass($className, false, [], $technologyIds[0]) === ['A'], 'Program A timetable leaked Program B section choices.');
    timetable_assert($service->getSectionsForClass($className, false, [], $technologyIds[1]) === ['B'], 'Program B timetable omitted its subject section.');
    $teacherOptions = array_map('intval', array_column($service->getFilterOptions()['staff'], 'id'));
    timetable_assert(in_array($staffIds[0], $teacherOptions, true), 'Teacher role was omitted from timetable teacher options.');
    $base = [
        'class_name' => $className,
        'day' => 'Monday',
        'start_time' => '09:00',
        'end_time' => '10:00',
    ];

    $foreignSubject = $service->saveSlot(0, 'E2E_TEST', $base + ['subject_id' => $subjectIds[1], 'staff_id' => $staffIds[0]]);
    timetable_assert(($foreignSubject['status'] ?? '') === 'error', 'Foreign subject was accepted into timetable.');

    $foreignStaff = $service->saveSlot(0, 'E2E_TEST', $base + ['subject_id' => $subjectIds[0], 'staff_id' => $staffIds[1]]);
    timetable_assert(($foreignStaff['status'] ?? '') === 'error', 'Foreign staff member was accepted into timetable.');

    $unscopedRestricted = $service->saveSlot(0, 'E2E_TEST', $base + ['subject_id' => $subjectIds[0]], true, []);
    timetable_assert(($unscopedRestricted['status'] ?? '') === 'error', 'Restricted user without program access was allowed to save a timetable slot.');

    $defaultTeacher = $conn->prepare('UPDATE subjects SET teacher_id = ? WHERE id = ? AND institution_id = ?');
    $defaultTeacher->bind_param('iii', $staffIds[0], $subjectIds[0], $firstInstitutionId);
    timetable_assert($defaultTeacher->execute(), 'Could not assign the default subject teacher.');
    $defaultTeacher->close();

    $subjectOptions = $service->getFilterOptions()['subjects'];
    $subjectOption = array_values(array_filter($subjectOptions, static fn(array $subject): bool => (int)$subject['id'] === $subjectIds[0]))[0] ?? null;
    timetable_assert((int)($subjectOption['teacher_id'] ?? 0) === $staffIds[0], 'Timetable subject options omitted the default teacher.');
    timetable_assert($service->getFilterOptions($staffIds[0], 'teacher')['subjects'] === [], 'Restricted user without program access could see timetable subjects.');

    $valid = $service->saveSlot(0, 'E2E_TEST', $base + ['subject_id' => $subjectIds[0]]);
    timetable_assert(($valid['status'] ?? '') === 'success', 'Valid timetable slot failed: ' . ($valid['message'] ?? 'Unknown error'));

    $savedSlot = $conn->prepare('SELECT staff_id FROM timetables WHERE institution_id = ? AND subject_id = ? ORDER BY id DESC LIMIT 1');
    $savedSlot->bind_param('ii', $firstInstitutionId, $subjectIds[0]);
    $savedSlot->execute();
    $savedTeacherId = (int)($savedSlot->get_result()->fetch_assoc()['staff_id'] ?? 0);
    $savedSlot->close();
    timetable_assert($savedTeacherId === $staffIds[0], 'New timetable slot did not inherit the subject default teacher.');

    $slotIdStmt = $conn->prepare('SELECT id FROM timetables WHERE institution_id = ? AND subject_id = ? ORDER BY id DESC LIMIT 1');
    $slotIdStmt->bind_param('ii', $firstInstitutionId, $subjectIds[0]);
    $slotIdStmt->execute();
    $savedSlotId = (int)($slotIdStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $slotIdStmt->close();
    timetable_assert(($service->duplicateSlot($savedSlotId, 'E2E_TEST', true, [])['status'] ?? '') === 'error', 'Restricted user duplicated a slot without program access.');
    timetable_assert(($service->updateSlotDayOnDrop($savedSlotId, 'Tuesday', 'E2E_TEST', true, [])['status'] ?? '') === 'error', 'Restricted user moved a slot without program access.');
    timetable_assert(($service->deleteSlot($savedSlotId, 'E2E_TEST', true, [])['status'] ?? '') === 'error', 'Restricted user deleted a slot without program access.');
    $copyData = ['from_class' => $className, 'to_class' => 'E2E Copy Target ' . $suffix];
    timetable_assert(($service->copyTimetable('E2E_TEST', $copyData, true, [])['status'] ?? '') === 'error', 'Restricted user copied a timetable without program access.');
    timetable_assert(($service->copyTimetable('E2E_TEST', $copyData + ['replace_existing' => '1'], true, [999999])['status'] ?? '') === 'error', 'Restricted user could replace an entire target timetable.');
    timetable_assert($service->getSectionsForClass($className, true, []) === [], 'Restricted user without program access could see class sections.');
    timetable_assert($service->getClassTimetable($className, '', 0, true, []) === [], 'Restricted user without program access could read a class timetable.');
    timetable_assert($service->getTeacherTimetable($staffIds[0], 0, true, []) === [], 'Restricted user without program access could read a teacher timetable.');
    timetable_assert(($service->checkSlotConflicts($base + ['subject_id' => $subjectIds[0]], true, [])['status'] ?? '') === 'error', 'Restricted user without program access could probe timetable conflicts.');
    $slotCountStmt = $conn->prepare('SELECT COUNT(*) AS total FROM timetables WHERE id = ?');
    $slotCountStmt->bind_param('i', $savedSlotId);
    $slotCountStmt->execute();
    $slotStillExists = (int)($slotCountStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $slotCountStmt->close();
    timetable_assert($slotStillExists === 1, 'Unauthorized slot mutation changed the timetable.');

    echo "Timetable ownership checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($institutionIds) {
        $placeholders = implode(',', array_fill(0, count($institutionIds), '?'));
        $types = str_repeat('i', count($institutionIds));
        $deleteTimetables = $conn->prepare("DELETE FROM timetables WHERE institution_id IN ($placeholders)");
        $deleteTimetables->bind_param($types, ...$institutionIds);
        $deleteTimetables->execute();
        $deleteTimetables->close();

        $deleteStudents = $conn->prepare("DELETE FROM students WHERE institution_id IN ($placeholders)");
        $deleteStudents->bind_param($types, ...$institutionIds);
        $deleteStudents->execute();
        $deleteStudents->close();
    }
    foreach ($staffIds as $staffId) {
        $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
        $stmt->bind_param('i', $staffId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($subjectIds as $subjectId) {
        $stmt = $conn->prepare('DELETE FROM subjects WHERE id = ?');
        $stmt->bind_param('i', $subjectId);
        $stmt->execute();
        $stmt->close();
    }
    if ($sessionId > 0) {
        $stmt = $conn->prepare('DELETE FROM academic_sessions WHERE id = ?');
        $stmt->bind_param('i', $sessionId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
