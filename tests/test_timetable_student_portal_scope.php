<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/TimetableService.php';
require_once __DIR__ . '/../includes/StudentPortalService.php';

function portal_tt_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$ids = ['institutions' => [], 'sessions' => [], 'departments' => [], 'technologies' => [], 'academic_classes' => [], 'academic_class_sections' => [], 'students' => [], 'admissions' => [], 'subjects' => [], 'timetables' => []];
$exitCode = 0;

try {
    $email = 'dev_portal_tt_' . strtolower($suffix) . '@example.invalid';
    $institutionName = 'DEV_TEST Portal Timetable ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $institutionName, $email);
    portal_tt_assert($stmt->execute(), $stmt->error);
    $institutionId = (int)$stmt->insert_id;
    $ids['institutions'][] = $institutionId;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, ?)");
    $oldSessionName = 'DEV_TEST Old ' . $suffix;
    $inactive = 0;
    $stmt->bind_param('issi', $institutionId, $oldSessionName, $oldSessionName, $inactive);
    portal_tt_assert($stmt->execute(), $stmt->error);
    $oldSessionId = (int)$stmt->insert_id;
    $ids['sessions'][] = $oldSessionId;
    $activeSessionName = 'DEV_TEST Current ' . $suffix;
    $active = 1;
    $stmt->bind_param('issi', $institutionId, $activeSessionName, $activeSessionName, $active);
    portal_tt_assert($stmt->execute(), $stmt->error);
    $activeSessionId = (int)$stmt->insert_id;
    $ids['sessions'][] = $activeSessionId;
    $stmt->close();

    $departmentName = 'DEV_TEST Department ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $institutionId, $departmentName);
    portal_tt_assert($stmt->execute(), $stmt->error);
    $departmentId = (int)$stmt->insert_id;
    $ids['departments'][] = $departmentId;
    $stmt->close();

    $stmt = $conn->prepare('INSERT INTO technologies (dept_id, name) VALUES (?, ?)');
    $oldTechnologyName = 'DEV_TEST Old Technology ' . $suffix;
    $stmt->bind_param('is', $departmentId, $oldTechnologyName);
    portal_tt_assert($stmt->execute(), $stmt->error);
    $oldTechnologyId = (int)$stmt->insert_id;
    $ids['technologies'][] = $oldTechnologyId;
    $currentTechnologyName = 'DEV_TEST Current Technology ' . $suffix;
    $stmt->bind_param('is', $departmentId, $currentTechnologyName);
    portal_tt_assert($stmt->execute(), $stmt->error);
    $currentTechnologyId = (int)$stmt->insert_id;
    $ids['technologies'][] = $currentTechnologyId;
    $stmt->close();

    $roll = 'DEV-PORTAL-' . $suffix;
    $studentName = 'DEV_TEST Portal Student ' . $suffix;
    $legacyClass = 'DEV_TEST Legacy Class ' . $suffix;
    $legacySection = 'Z';
    $currentClass = 'DEV_TEST Current Class ' . $suffix;
    $classFixture = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, ?, ?, 1)');
    foreach ([[$legacyClass, 1, 1], [$currentClass, 2, 2]] as [$className, $year, $sequence]) {
        $classFixture->bind_param('isii', $institutionId, $className, $year, $sequence);
        portal_tt_assert($classFixture->execute(), $classFixture->error);
        $ids['academic_classes'][] = (int)$classFixture->insert_id;
    }
    $classFixture->close();
    $sectionFixture = $conn->prepare('INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, ?, 1)');
    foreach ([[$legacyClass, $legacySection], [$currentClass, 'A']] as [$className, $section]) {
        $sectionFixture->bind_param('iss', $institutionId, $className, $section);
        portal_tt_assert($sectionFixture->execute(), $sectionFixture->error);
        $ids['academic_class_sections'][] = (int)$sectionFixture->insert_id;
    }
    $sectionFixture->close();
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, department_id, technology_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')");
    $stmt->bind_param('iissssii', $institutionId, $oldSessionId, $roll, $studentName, $legacyClass, $legacySection, $departmentId, $oldTechnologyId);
    portal_tt_assert($stmt->execute(), $stmt->error);
    $studentId = (int)$stmt->insert_id;
    $ids['students'][] = $studentId;
    $stmt->close();

    $currentSection = 'A';
    $importKey = 'dev_portal_tt:' . strtolower($suffix);
    $stmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, section, status, admission_date, legacy_import_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', CURDATE(), ?)");
    $stmt->bind_param('iisiiisss', $institutionId, $studentId, $roll, $activeSessionId, $departmentId, $currentTechnologyId, $currentClass, $currentSection, $importKey);
    portal_tt_assert($stmt->execute(), $stmt->error);
    $admissionId = (int)$stmt->insert_id;
    $ids['admissions'][] = $admissionId;
    $stmt->close();

    $subjectName = 'DEV_TEST Current Subject ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO subjects (institution_id, subject_name, class_name, section, technology_id, is_archived) VALUES (?, ?, ?, ?, ?, 0)');
    $stmt->bind_param('isssi', $institutionId, $subjectName, $currentClass, $currentSection, $currentTechnologyId);
    portal_tt_assert($stmt->execute(), $stmt->error);
    $subjectId = (int)$stmt->insert_id;
    $ids['subjects'][] = $subjectId;
    $stmt->close();

    $today = date('l');
    $stmt = $conn->prepare("INSERT INTO timetables (institution_id, session_id, class_name, section, subject_id, technology_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?, ?, ?, ?, '09:00:00', '10:00:00')");
    $stmt->bind_param('iissiis', $institutionId, $activeSessionId, $currentClass, $currentSection, $subjectId, $currentTechnologyId, $today);
    portal_tt_assert($stmt->execute(), $stmt->error);
    $slotId = (int)$stmt->insert_id;
    $ids['timetables'][] = $slotId;
    $stmt->close();

    $setShift = $conn->prepare('UPDATE timetables SET schedule_shift = ? WHERE id = ? AND institution_id = ?');
    $setShift->execute(['Evening', $slotId, $institutionId]);
    $evening = TimetableService::getStudentPortalTimetable($conn, $studentId, $institutionId, $activeSessionId);
    portal_tt_assert($evening !== null && empty($evening['timetable'][$today]), 'Morning student saw an evening period.');
    $setShift->execute(['Morning', $slotId, $institutionId]);
    $setShift->close();
    $portal = TimetableService::getStudentPortalTimetable($conn, $studentId, $institutionId, $activeSessionId);
    portal_tt_assert($portal !== null, 'Active admission did not resolve a portal timetable.');
    portal_tt_assert(($portal['my_class'] ?? '') === $currentClass && ($portal['my_section'] ?? '') === $currentSection, 'Portal used stale student class or section fields.');
    portal_tt_assert((int)(($portal['timetable'][$today][0]['id'] ?? 0)) === $slotId, 'Portal did not return the exact active admission timetable.');
    portal_tt_assert(TimetableService::getStudentPortalTimetable($conn, $studentId, $institutionId, $oldSessionId) === null, 'Portal accepted a session without an active admission.');
    portal_tt_assert(TimetableService::getStudentPortalTimetable($conn, $studentId, $institutionId + 999999, $activeSessionId) === null, 'Portal accepted a cross-tenant student identity.');

    $overviewStudent = [
        'class_name' => $legacyClass,
        'section' => $legacySection,
        'session_id' => $oldSessionId,
        'department_id' => $departmentId,
        'technology_id' => $oldTechnologyId,
    ];
    $overview = (new StudentPortalService($conn, $institutionId, $activeSessionId, $studentId))
        ->getStudentOverviewData($studentId, $overviewStudent);
    portal_tt_assert((int)(($overview['schedule'][0]['id'] ?? 0)) === $slotId, 'Student overview did not use the exact active-admission timetable.');

    $service = new TimetableService($conn, $institutionId, $activeSessionId);
    $renamedClass = $currentClass . ' Renamed';
    $renamedSection = 'B';
    portal_tt_assert(($service->renameClass($currentClass, $renamedClass, $email)['status'] ?? '') === 'success', 'Class rename failed.');
    portal_tt_assert(($service->renameSection($currentSection, $renamedSection, $email)['status'] ?? '') === 'success', 'Section rename failed.');
    $renamedPortal = TimetableService::getStudentPortalTimetable($conn, $studentId, $institutionId, $activeSessionId);
    portal_tt_assert(($renamedPortal['my_class'] ?? '') === $renamedClass && ($renamedPortal['my_section'] ?? '') === $renamedSection, 'Class or section rename left the active admission stale.');
    portal_tt_assert((int)(($renamedPortal['timetable'][$today][0]['id'] ?? 0)) === $slotId, 'Class or section rename disconnected the portal timetable.');

    echo "[PASS] Student portal timetable uses one exact active admission and survives class/section renames.\n";
} catch (Throwable $e) {
    fwrite(STDERR, '[FAIL] ' . $e->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    foreach (['timetables', 'subjects', 'admissions' => 'student_admissions', 'students', 'academic_class_sections', 'academic_classes', 'technologies', 'departments', 'sessions' => 'academic_sessions', 'institutions'] as $key => $table) {
        $key = is_int($key) ? $table : $key;
        if (!$ids[$key]) continue;
        $conn->query("DELETE FROM `{$table}` WHERE id IN (" . implode(',', array_map('intval', $ids[$key])) . ')');
    }
}

exit($exitCode);
