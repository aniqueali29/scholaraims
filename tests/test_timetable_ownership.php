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

    $fixtureService = new TimetableService($conn, $firstInstitutionId, $sessionId);
    foreach (['A', 'B'] as $fixtureSection) {
        $setup = $fixtureService->createClassSection($className, $fixtureSection, 1);
        timetable_assert($setup['status'] === 'success', $setup['message']);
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
    $programBOnlyClass = 'E2E Program B Only ' . $suffix;
    $fixtureService->createClassSection($programBOnlyClass, 'B', 2);
    (new TimetableService($conn, $secondInstitutionId, 0))->createClassSection($className, 'A', 1);
    $programBOnlySubject = 'E2E Program B Exclusive ' . $suffix;
    $programBOnlyStmt = $conn->prepare('INSERT INTO subjects (institution_id, subject_name, class_name, section, technology_id) VALUES (?, ?, ?, ?, ?)');
    $programBOnlyStmt->bind_param('isssi', $firstInstitutionId, $programBOnlySubject, $programBOnlyClass, $sectionB, $technologyIds[1]);
    timetable_assert($programBOnlyStmt->execute(), 'Could not create program-specific class fixture.');
    $programBOnlySubjectId = (int)$programBOnlyStmt->insert_id;
    $programBOnlyStmt->close();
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
    $subjectIds[] = $programBOnlySubjectId;

    $scopeSubject = $conn->prepare('UPDATE subjects SET technology_id = ?, section = ? WHERE id = ? AND institution_id = ?');
    $scopeSubject->bind_param('isii', $technologyIds[0], $sectionA, $subjectIds[0], $firstInstitutionId);
    timetable_assert($scopeSubject->execute(), 'Could not scope the timetable subject to Program A.');
    $scopeSubject->close();

    $assignTeacher = $conn->prepare('INSERT INTO user_technologies (user_id, technology_id) VALUES (?, ?)');
    $assignTeacher->bind_param('ii', $staffIds[0], $technologyIds[0]);
    timetable_assert($assignTeacher->execute(), 'Could not assign the timetable teacher to Program A.');
    $assignTeacher->close();

    $service = new TimetableService($conn, $firstInstitutionId, $sessionId);
    $globalSection = 'G-' . substr($suffix, 0, 4);
    $globalSectionStmt = $conn->prepare('INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, ?, 1)');
    $globalSectionStmt->bind_param('iss', $firstInstitutionId, $className, $globalSection);
    timetable_assert($globalSectionStmt->execute(), 'Could not create global section regression fixture.');
    $globalSectionStmt->close();
    $globalClass = 'E2E Global Class ' . $suffix;
    $globalClassResult = $service->createClassSection($globalClass, 'A', 99);
    timetable_assert(($globalClassResult['status'] ?? '') === 'success', 'Could not create global class regression fixture.');
    $programASections = $service->getSectionsForClass($className, false, [], $technologyIds[0]);
    $programBSections = $service->getSectionsForClass($className, false, [], $technologyIds[1]);
    timetable_assert($programASections === ['A', 'B', $globalSection], 'Program A section choices were incorrect: ' . json_encode($programASections));
    timetable_assert($programBSections === ['A', 'B', $globalSection], 'Program B section choices were incorrect: ' . json_encode($programBSections));
    $programADashboard = $service->getTimetableDashboardData(['technology' => $technologyIds[0]], $staffIds[0], 'super_admin');
    timetable_assert(in_array($globalClass, $programADashboard['classes'], true), 'Program A class dropdown omitted a globally configured class.');
    // Classes and sections are global. Verify the subject mappings remain program-specific.
    $scopedSubjects = $service->getFilterOptions($staffIds[0], 'teacher')['subjects'];
    timetable_assert(!in_array($programBOnlySubjectId, array_map('intval', array_column($scopedSubjects, 'id')), true),
        'Program A teacher received the Program B-only subject.');
    $teacherOptions = array_map('intval', array_column($service->getFilterOptions($staffIds[0], 'teacher')['staff'], 'id'));
    timetable_assert(in_array($staffIds[0], $teacherOptions, true), 'Teacher role was omitted from timetable teacher options.');
    $base = [
        'class_name' => $className,
        'section' => $sectionA,
        'day' => 'Monday',
        'start_time' => '09:00',
        'end_time' => '10:00',
        'technology_id' => $technologyIds[0],
    ];

    $foreignSubject = $service->saveSlot(0, 'E2E_TEST', $base + ['subject_id' => $subjectIds[1], 'staff_id' => $staffIds[0]]);
    timetable_assert(($foreignSubject['status'] ?? '') === 'error', 'Foreign subject was accepted into timetable.');

    $foreignStaff = $service->saveSlot(0, 'E2E_TEST', $base + ['subject_id' => $subjectIds[0], 'staff_id' => $staffIds[1]]);
    timetable_assert(($foreignStaff['status'] ?? '') === 'error', 'Foreign staff member was accepted into timetable.');

    $unscopedRestricted = $service->saveSlot(0, 'E2E_TEST', $base + ['subject_id' => $subjectIds[0]], true, []);
    timetable_assert(($unscopedRestricted['status'] ?? '') === 'error', 'Restricted user without program access was allowed to save a timetable slot.');

    $foreignSection = $service->saveSlot(0, 'E2E_TEST', array_merge($base, ['section' => $sectionB, 'subject_id' => $subjectIds[0]]));
    timetable_assert(($foreignSection['status'] ?? '') === 'error', 'Program A accepted a section B slot for a section A subject.');

    $invalidTime = $service->saveSlot(0, 'E2E_TEST', array_merge($base, ['start_time' => 'tomorrow', 'subject_id' => $subjectIds[0]]));
    timetable_assert(($invalidTime['status'] ?? '') === 'error', 'A non-clock time passed timetable validation.');

    $previewForeignClass = $service->checkSlotConflicts(array_merge($base, ['class_name' => 'Foreign Class', 'subject_id' => $subjectIds[0]]));
    timetable_assert(($previewForeignClass['status'] ?? '') === 'error', 'Conflict preview accepted a subject from a different class.');

    $defaultTeacher = $conn->prepare('UPDATE subjects SET teacher_id = ? WHERE id = ? AND institution_id = ?');
    $defaultTeacher->bind_param('iii', $staffIds[0], $subjectIds[0], $firstInstitutionId);
    timetable_assert($defaultTeacher->execute(), 'Could not assign the default subject teacher.');
    $defaultTeacher->close();

    $subjectOptions = $service->getFilterOptions($staffIds[0], 'teacher')['subjects'];
    $subjectOption = array_values(array_filter($subjectOptions, static fn(array $subject): bool => (int)$subject['id'] === $subjectIds[0]))[0] ?? null;
    timetable_assert((int)($subjectOption['teacher_id'] ?? 0) === $staffIds[0], 'Timetable subject options omitted the default teacher.');
    $assignedSubjects = array_map('intval', array_column($service->getFilterOptions($staffIds[0], 'teacher')['subjects'], 'id'));
    timetable_assert(in_array($subjectIds[0], $assignedSubjects, true), 'Program-assigned teacher could not see the assigned timetable subject.');

    $valid = $service->saveSlot(0, 'E2E_TEST', $base + ['subject_id' => $subjectIds[0]]);
    timetable_assert(($valid['status'] ?? '') === 'success', 'Valid timetable slot failed: ' . ($valid['message'] ?? 'Unknown error'));

    $savedSlot = $conn->prepare('SELECT staff_id FROM timetables WHERE institution_id = ? AND subject_id = ? ORDER BY id DESC LIMIT 1');
    $savedSlot->bind_param('ii', $firstInstitutionId, $subjectIds[0]);
    $savedSlot->execute();
    $savedTeacherId = (int)($savedSlot->get_result()->fetch_assoc()['staff_id'] ?? 0);
    $savedSlot->close();
    timetable_assert($savedTeacherId === $staffIds[0], 'New timetable slot did not inherit the subject default teacher.');

    $archiveScheduled = $service->setSubjectArchiveStatus($subjectIds[0], true, 'E2E_TEST');
    timetable_assert(($archiveScheduled['status'] ?? '') === 'error', 'A subject used by the current timetable was archived.');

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

    $period = array_merge($base, ['day' => 'Friday', 'start_time' => '14:00', 'end_time' => '14:45',
        'staff_id' => '0', 'subject_id' => $subjectIds[0], 'room_number' => '']);
    foreach (['Morning', 'Evening'] as $shift) {
        $result = $service->saveSlot(0, 'E2E_TEST', $period + ['schedule_shift' => $shift]);
        timetable_assert($result['status'] === 'success', "Independent $shift period failed: " . $result['message']);
    }
    $savedSlot = $conn->prepare("SELECT COUNT(*) FROM timetables WHERE institution_id=? AND subject_id=? AND staff_id IS NULL AND schedule_shift != ''");
    $savedSlot->execute([$firstInstitutionId, $subjectIds[0]]);
    timetable_assert((int)$savedSlot->get_result()->fetch_row()[0] === 2, 'TBA silently assigned a teacher.');
    $shared = $service->saveSlot(0, 'E2E_TEST', $period);
    timetable_assert($shared['status'] === 'error', 'Shared period overlapped existing shifts.');
    $preview = $service->checkSlotConflicts(array_merge($period, ['day' => 'Thursday', 'repeat_days' => ['Friday']]));
    timetable_assert(str_contains(implode(' ', $preview['conflicts']), 'Friday'), 'Preview missed a repeat-day conflict.');
    echo "Timetable ownership checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($institutionIds) {
        $placeholders = implode(',', array_fill(0, count($institutionIds), '?'));
        $types = str_repeat('i', count($institutionIds));
        foreach (['audit_events', 'admin_logs'] as $table) {
            $cleanup = $conn->prepare("DELETE FROM `$table` WHERE institution_id IN ($placeholders)");
            $cleanup->execute($institutionIds);
            $cleanup->close();
        }
        $deleteTimetables = $conn->prepare("DELETE FROM timetables WHERE institution_id IN ($placeholders)");
        $deleteTimetables->bind_param($types, ...$institutionIds);
        $deleteTimetables->execute();
        $deleteTimetables->close();

        $deleteStudents = $conn->prepare("DELETE FROM students WHERE institution_id IN ($placeholders)");
        $deleteStudents->bind_param($types, ...$institutionIds);
        $deleteStudents->execute();
        $deleteStudents->close();

        $deleteSections = $conn->prepare("DELETE FROM academic_class_sections WHERE institution_id IN ($placeholders)");
        $deleteSections->bind_param($types, ...$institutionIds);
        $deleteSections->execute();
        $deleteSections->close();

        $deleteClasses = $conn->prepare("DELETE FROM academic_classes WHERE institution_id IN ($placeholders)");
        $deleteClasses->bind_param($types, ...$institutionIds);
        $deleteClasses->execute();
        $deleteClasses->close();
    }
    foreach ($staffIds as $staffId) {
        $stmt = $conn->prepare('DELETE FROM user_technologies WHERE user_id = ?');
        $stmt->bind_param('i', $staffId);
        $stmt->execute();
        $stmt->close();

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
    foreach ($technologyIds as $technologyId) {
        $stmt = $conn->prepare('DELETE FROM technologies WHERE id = ?');
        $stmt->bind_param('i', $technologyId);
        $stmt->execute();
        $stmt->close();
    }
    if (!empty($departmentId)) {
        $stmt = $conn->prepare('DELETE FROM departments WHERE id = ?');
        $stmt->bind_param('i', $departmentId);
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
