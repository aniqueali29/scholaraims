<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AttendanceService.php';

function attendance_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$email = 'E2E_TEST_attendance_' . strtolower($suffix) . '@example.invalid';
$institutionId = 0;
$otherInstitutionId = 0;
$sessionId = 0;
$otherSessionId = 0;
$subjectId = 0;
$foreignSubjectId = 0;
$studentId = 0;
$otherStudentId = 0;
$actorUserId = 0;
$exitCode = 0;

try {
    $insertInstitution = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $name = 'E2E_TEST Attendance ' . $suffix;
    $insertInstitution->bind_param('ss', $name, $email);
    $insertInstitution->execute();
    $institutionId = (int)$conn->insert_id;
    $insertInstitution->close();

    $otherEmail = 'E2E_TEST_attendance_other_' . strtolower($suffix) . '@example.invalid';
    $otherName = 'E2E_TEST Attendance Other ' . $suffix;
    $insertOther = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $insertOther->bind_param('ss', $otherName, $otherEmail);
    $insertOther->execute();
    $otherInstitutionId = (int)$conn->insert_id;
    $insertOther->close();

    $sessionName = 'E2E-' . $suffix;
    $session = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $session->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $session->execute();
    $sessionId = (int)$conn->insert_id;
    $session->close();

    $actorUsername = 'e2e_att_' . strtolower($suffix);
    $actor = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role) VALUES (?, ?, ?, 'hash', 'super_admin')");
    $actor->bind_param('iss', $institutionId, $actorUsername, $email);
    $actor->execute();
    $actorUserId = (int)$conn->insert_id;
    $actor->close();

    $otherSessionName = 'E2E-OTHER-' . $suffix;
    $otherSession = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)');
    $otherSession->bind_param('iss', $institutionId, $otherSessionName, $otherSessionName);
    $otherSession->execute();
    $otherSessionId = (int)$conn->insert_id;
    $otherSession->close();

    $departmentName = 'E2E Attendance Department ' . $suffix;
    $department = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $department->bind_param('is', $institutionId, $departmentName);
    $department->execute();
    $departmentId = (int)$conn->insert_id;
    $department->close();

    $technology = $conn->prepare('INSERT INTO technologies (dept_id, name, code) VALUES (?, ?, ?), (?, ?, ?)');
    $techOneName = 'E2E Attendance Tech A ' . $suffix;
    $techTwoName = 'E2E Attendance Tech B ' . $suffix;
    $techOneCode = 'ATA' . $suffix;
    $techTwoCode = 'ATB' . $suffix;
    $technology->bind_param('ississ', $departmentId, $techOneName, $techOneCode, $departmentId, $techTwoName, $techTwoCode);
    $technology->execute();
    $technologyId = (int)$technology->insert_id;
    $otherTechnologyId = $technologyId + 1;
    $technology->close();

    $classSetup = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $mainClass = 'E2E Test';
    $otherClass = 'Other Class';
    foreach ([[$institutionId, $mainClass], [$institutionId, $otherClass], [$otherInstitutionId, $mainClass]] as [$classInstitutionId, $configuredClass]) {
        $classSetup->bind_param('is', $classInstitutionId, $configuredClass);
        attendance_assert($classSetup->execute(), "Failed to configure {$configuredClass}.");
    }
    $classSetup->close();
    $sectionSetup = $conn->prepare('INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, ?, 1)');
    foreach (['A', 'B'] as $configuredSection) {
        $sectionSetup->bind_param('iss', $institutionId, $mainClass, $configuredSection);
        attendance_assert($sectionSetup->execute(), "Failed to configure section {$configuredSection}.");
    }
    $sectionA = 'A';
    $sectionSetup->bind_param('iss', $institutionId, $otherClass, $sectionA);
    attendance_assert($sectionSetup->execute(), 'Failed to configure Other Class section A.');
    $sectionSetup->bind_param('iss', $otherInstitutionId, $mainClass, $sectionA);
    attendance_assert($sectionSetup->execute(), 'Failed to configure foreign class section A.');
    $sectionSetup->close();

    $subjectName = 'E2E Attendance ' . $suffix;
    $subject = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section, technology_id) VALUES (?, ?, 'E2E Test', 'A', ?)");
    $subject->bind_param('isi', $institutionId, $subjectName, $technologyId);
    $subject->execute();
    $subjectId = (int)$conn->insert_id;
    $subject->close();

    $foreignSubjectName = 'E2E Foreign ' . $suffix;
    $foreignSubject = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section) VALUES (?, ?, 'E2E Test', 'A')");
    $foreignSubject->bind_param('is', $otherInstitutionId, $foreignSubjectName);
    $foreignSubject->execute();
    $foreignSubjectId = (int)$conn->insert_id;
    $foreignSubject->close();

    $rollNo = 'E2E-ATT-' . $suffix;
    $student = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, technology_id, status) VALUES (?, ?, ?, 'Test Attendance Student', 'E2E Test', 'A', ?, 'active')");
    $student->bind_param('iisi', $institutionId, $sessionId, $rollNo, $technologyId);
    $student->execute();
    $studentId = (int)$conn->insert_id;
    $student->close();

    $otherRollNo = 'E2E-ATT-OTHER-' . $suffix;
    $otherStudent = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, technology_id, status) VALUES (?, ?, ?, 'Other Session Student', 'E2E Test', 'A', ?, 'active')");
    $otherStudent->bind_param('iisi', $institutionId, $otherSessionId, $otherRollNo, $technologyId);
    $otherStudent->execute();
    $otherStudentId = (int)$conn->insert_id;
    $otherStudent->close();

    $cohortStudent = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, technology_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'active')");
    $wrongSectionRoll = 'E2E-ATT-SEC-' . $suffix;
    $wrongSectionName = 'Wrong Section Student';
    $wrongSectionClass = 'E2E Test';
    $wrongSection = 'B';
    $cohortStudent->bind_param('iissssi', $institutionId, $sessionId, $wrongSectionRoll, $wrongSectionName, $wrongSectionClass, $wrongSection, $technologyId);
    $cohortStudent->execute();
    $wrongSectionId = (int)$conn->insert_id;

    $wrongClassRoll = 'E2E-ATT-CLS-' . $suffix;
    $wrongClassName = 'Wrong Class Student';
    $wrongClass = 'Other Class';
    $rightSection = 'A';
    $cohortStudent->bind_param('iissssi', $institutionId, $sessionId, $wrongClassRoll, $wrongClassName, $wrongClass, $rightSection, $technologyId);
    $cohortStudent->execute();
    $wrongClassId = (int)$conn->insert_id;

    $wrongTechRoll = 'E2E-ATT-TEC-' . $suffix;
    $wrongTechName = 'Wrong Technology Student';
    $rightClass = 'E2E Test';
    $cohortStudent->bind_param('iissssi', $institutionId, $sessionId, $wrongTechRoll, $wrongTechName, $rightClass, $rightSection, $otherTechnologyId);
    $cohortStudent->execute();
    $wrongTechnologyStudentId = (int)$conn->insert_id;

    $remainingRoll = 'E2E-ATT-REM-' . $suffix;
    $remainingName = 'Remaining Attendance Student';
    $cohortStudent->bind_param('iissssi', $institutionId, $sessionId, $remainingRoll, $remainingName, $rightClass, $rightSection, $technologyId);
    $cohortStudent->execute();
    $remainingStudentId = (int)$conn->insert_id;
    $cohortStudent->close();

    $service = new AttendanceService($conn, $institutionId, $sessionId, $actorUserId, 'super_admin');
    $date = date('Y-m-d');
    $first = $service->markAttendanceBatch($date, $subjectId, [$studentId => 'present'], [$studentId => 'E2E test']);
    attendance_assert(($first['success'] ?? false) === true && (int)($first['marked'] ?? 0) === 1, 'Initial attendance mark failed.');

    $second = $service->markAttendanceBatch($date, $subjectId, [$studentId => 'late']);
    attendance_assert(($second['success'] ?? false) === true, 'Attendance update failed.');
    $record = $conn->prepare('SELECT status, technology_id, eligible_count, class_name, section FROM attendance WHERE institution_id = ? AND student_id = ? AND subject_id = ? AND date = ?');
    $record->bind_param('iiis', $institutionId, $studentId, $subjectId, $date);
    $record->execute();
    $storedAttendance = $record->get_result()->fetch_assoc() ?: [];
    $record->close();
    attendance_assert(($storedAttendance['status'] ?? '') === 'late', 'Duplicate attendance did not update the existing record.');
    attendance_assert((int)($storedAttendance['technology_id'] ?? 0) === $technologyId, 'Attendance did not preserve the technology snapshot.');
    attendance_assert((int)($storedAttendance['eligible_count'] ?? 0) === 2, 'Attendance did not preserve the eligible cohort size.');
    attendance_assert(($storedAttendance['class_name'] ?? '') === 'E2E Test' && ($storedAttendance['section'] ?? '') === 'A', 'Attendance did not preserve the class and section snapshot.');
    $unchanged = $service->markAttendanceBatch($date, $subjectId, [$studentId => 'late']);
    attendance_assert(($unchanged['success'] ?? false) === true && (int)($unchanged['marked'] ?? -1) === 0 && (int)($unchanged['unchanged'] ?? 0) === 1, 'Idempotent attendance retry was reported as a failure.');

    $crossSession = $conn->prepare("INSERT INTO attendance (institution_id, session_id, student_id, date, subject_id, class_name, section, technology_id, status, marked_by) VALUES (?, ?, ?, ?, ?, 'E2E Test', 'A', ?, 'absent', ?)");
    $crossSession->bind_param('iiisiii', $institutionId, $otherSessionId, $studentId, $date, $subjectId, $technologyId, $actorUserId);
    attendance_assert($crossSession->execute(), 'Could not create the cross-session attendance fixture.');
    $crossSession->close();
    $currentRoster = $service->getStudentsForAttendance($date, $subjectId, 'E2E Test', 'A', $technologyId);
    attendance_assert(count(array_filter($currentRoster, static fn(array $row): bool => (int)$row['id'] === $studentId)) === 1, 'Current attendance register joined another session.');
    $currentStats = $service->getAttendanceStats($date, $subjectId, 'E2E Test', 'A', $technologyId);
    attendance_assert((int)$currentStats['late'] === 1 && (int)$currentStats['absent'] === 0, 'Current attendance statistics counted another session.');

    $foreignSubject = $service->markAttendanceBatch($date, $foreignSubjectId, [$studentId => 'present']);
    attendance_assert(($foreignSubject['success'] ?? true) === false, 'A foreign institution subject was accepted.');

    $wrongSession = $service->markAttendanceBatch($date, $subjectId, [$otherStudentId => 'present']);
    attendance_assert(($wrongSession['success'] ?? true) === false, 'A student from another session was accepted.');

    $wrongSectionResult = $service->markAttendanceBatch($date, $subjectId, [$wrongSectionId => 'present']);
    attendance_assert(($wrongSectionResult['success'] ?? true) === false, 'A student from another section was accepted.');

    $wrongClassResult = $service->markAttendanceBatch($date, $subjectId, [$wrongClassId => 'present']);
    attendance_assert(($wrongClassResult['success'] ?? true) === false, 'A student from another class was accepted.');

    $wrongTechnologyResult = $service->markAttendanceBatch($date, $subjectId, [$wrongTechnologyStudentId => 'present']);
    attendance_assert(($wrongTechnologyResult['success'] ?? true) === false, 'A student from another technology was accepted.');

    $individualMatch = $service->markIndividual($studentId, 'excused', 'Individual scope check', $date, $subjectId);
    attendance_assert(($individualMatch['success'] ?? false) === true, 'Valid individual attendance was rejected.');
    attendance_assert(($individualMatch['new_status'] ?? '') === 'excused', 'Individual attendance did not return the applied status.');

    foreach ([
        'session' => $otherStudentId,
        'section' => $wrongSectionId,
        'class' => $wrongClassId,
        'technology' => $wrongTechnologyStudentId,
    ] as $scope => $invalidStudentId) {
        $individualInvalid = $service->markIndividual($invalidStudentId, 'present', '', $date, $subjectId);
        attendance_assert(($individualInvalid['success'] ?? true) === false, "Individual attendance accepted a student from the wrong {$scope} scope.");
    }

    $individualNoSubject = $service->markIndividual($studentId, 'present', '', $date, 0);
    attendance_assert(($individualNoSubject['success'] ?? true) === false, 'Individual attendance accepted an empty subject.');

    $wrongScopeRejected = false;
    try {
        $service->markRemainingAbsent($date, $subjectId, 'Other Class', 'A', $technologyId);
    } catch (Throwable $e) {
        $wrongScopeRejected = str_contains($e->getMessage(), 'requested class');
    }
    attendance_assert($wrongScopeRejected, 'Mark remaining absent accepted a class unrelated to the subject.');

    $remainingMarked = $service->markRemainingAbsent($date, $subjectId, 'E2E Test', 'A', $technologyId);
    attendance_assert($remainingMarked === 1, 'Mark remaining absent did not use the subject cohort.');
    $remainingRecord = $conn->prepare('SELECT status FROM attendance WHERE institution_id = ? AND session_id = ? AND student_id = ? AND subject_id = ? AND date = ?');
    $remainingRecord->bind_param('iiiis', $institutionId, $sessionId, $remainingStudentId, $subjectId, $date);
    $remainingRecord->execute();
    $remainingStatus = $remainingRecord->get_result()->fetch_assoc()['status'] ?? '';
    $remainingRecord->close();
    attendance_assert($remainingStatus === 'absent', 'Mark remaining absent did not create the expected attendance record.');

    $moveStudent = $conn->prepare('UPDATE students SET technology_id = ? WHERE id = ? AND institution_id = ?');
    $moveStudent->bind_param('iii', $otherTechnologyId, $studentId, $institutionId);
    $moveStudent->execute();
    $moveStudent->close();

    $historyPage = $service->getAttendanceHistory(['page' => 1, 'limit' => 25, 'technology_id' => $technologyId]);
    attendance_assert(count($historyPage['history'] ?? []) === 1, 'Subject attendance history page did not return the recorded session.');
    attendance_assert((int)($historyPage['pagination']['total'] ?? 0) === 1, 'Subject attendance history total is incorrect.');
    attendance_assert((int)($historyPage['pagination']['limit'] ?? 0) === 25, 'Subject attendance history did not honor the bounded page size.');
    attendance_assert((int)($historyPage['history'][0]['technology_id'] ?? 0) === $technologyId, 'A later technology transfer reclassified historical attendance.');
    attendance_assert((int)($historyPage['history'][0]['eligible_count'] ?? 0) === 2, 'Historical attendance lost its attendance-time denominator.');

    $pastDate = date('Y-m-d', strtotime('-1 day'));
    $restrictedService = new AttendanceService($conn, $institutionId, $sessionId, $actorUserId, 'teacher');
    $pastDenied = $restrictedService->markAttendanceBatch($pastDate, $subjectId, [$remainingStudentId => 'present']);
    attendance_assert(($pastDenied['success'] ?? true) === false && str_contains((string)($pastDenied['message'] ?? ''), 'permission'), 'Past attendance was accepted without the dedicated permission.');
    $pastAllowed = $service->markAttendanceBatch($pastDate, $subjectId, [$remainingStudentId => 'present']);
    attendance_assert(($pastAllowed['success'] ?? false) === true, 'Super admin could not edit past attendance.');
    $moveHistoricalStudent = $conn->prepare("UPDATE students SET class_name = 'Other Class', section = 'A' WHERE id = ? AND institution_id = ?");
    $moveHistoricalStudent->bind_param('ii', $remainingStudentId, $institutionId);
    $moveHistoricalStudent->execute();
    $moveHistoricalStudent->close();
    $historicalDetails = $service->getAttendanceSessionDetails($pastDate, 'E2E Test', 'A', $subjectId);
    attendance_assert(count($historicalDetails['students'] ?? []) === 1, 'Historical subject details were rebuilt from the current roster.');
    attendance_assert(($historicalDetails['students'][0]['student_name'] ?? '') === $remainingName, 'Historical subject details lost the recorded student identity.');
    attendance_assert((int)($historicalDetails['summary']['eligible_total'] ?? 0) === 1, 'Historical subject details ignored the saved denominator.');

    $assignTechnology = $conn->prepare('INSERT INTO user_technologies (user_id, technology_id) VALUES (?, ?)');
    $assignTechnology->bind_param('ii', $actorUserId, $technologyId);
    $assignTechnology->execute();
    $assignTechnology->close();
    $scopedService = new AttendanceService($conn, $institutionId, $sessionId, $actorUserId, 'teacher');
    attendance_assert(array_column($scopedService->getTechnologies(), 'id') === [$technologyId], 'Scoped attendance listed another technology.');
    attendance_assert(!$scopedService->isTechnologyAllowed($otherTechnologyId), 'Scoped attendance allowed another technology.');
    attendance_assert($scopedService->getStudentsForAttendance($date, $subjectId, 'E2E Test', 'A', $otherTechnologyId) === [], 'Scoped attendance exposed another technology cohort.');
    attendance_assert((int)$scopedService->getAttendanceStats($date, $subjectId, 'E2E Test', 'A', $otherTechnologyId)['total'] === 0, 'Scoped attendance exposed another technology total.');
    attendance_assert(($scopedService->getAttendanceHistory(['technology_id' => $otherTechnologyId])['history'] ?? []) === [], 'Scoped attendance exposed another technology history.');
    attendance_assert(($scopedService->getAttendanceExportData(['technology_id' => $otherTechnologyId])['rows'] ?? []) === [], 'Scoped attendance exported another technology records.');

    $globalHistoryPage = $service->getGlobalAttendanceHistory(['page' => 1, 'limit' => 25]);
    attendance_assert(($globalHistoryPage['history'] ?? null) === [], 'Empty gate history returned unexpected rows.');
    attendance_assert((int)($globalHistoryPage['pagination']['total'] ?? -1) === 0, 'Empty gate history total is incorrect.');

    foreach ([
        ['start_date' => 'not-a-date', 'end_date' => $date],
        ['start_date' => $date, 'end_date' => date('Y-m-d', strtotime('-1 day'))],
    ] as $invalidExport) {
        $exportRejected = false;
        try {
            $service->getAttendanceExportData($invalidExport);
        } catch (InvalidArgumentException) {
            $exportRejected = true;
        }
        attendance_assert($exportRejected, 'Attendance export accepted an invalid date range.');
    }

    echo "Attendance batch check passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($institutionId > 0) {
        $conn->query("DELETE FROM attendance WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM students WHERE institution_id = {$institutionId}");
    }
    foreach ([[$institutionId, $subjectId], [$otherInstitutionId, $foreignSubjectId]] as [$instId, $subId]) {
        if ($subId > 0) {
            $deleteSubject = $conn->prepare('DELETE FROM subjects WHERE id = ? AND institution_id = ?');
            $deleteSubject->bind_param('ii', $subId, $instId);
            $deleteSubject->execute();
            $deleteSubject->close();
        }
    }
    foreach ([$institutionId, $otherInstitutionId] as $instId) {
        if ($instId > 0) {
            $conn->query("DELETE ut FROM user_technologies ut JOIN users u ON u.id = ut.user_id WHERE u.institution_id = {$instId}");
            $conn->query("DELETE FROM admin_logs WHERE institution_id = {$instId}");
            $conn->query("DELETE FROM audit_events WHERE institution_id = {$instId}");
            $conn->query("DELETE FROM academic_class_sections WHERE institution_id = {$instId}");
            $conn->query("DELETE FROM academic_class_aliases WHERE institution_id = {$instId}");
            $conn->query("DELETE FROM academic_classes WHERE institution_id = {$instId}");
            $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$instId}");
            $conn->query("DELETE FROM users WHERE institution_id = {$instId}");
            $conn->query("DELETE t FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = {$instId}");
            $conn->query("DELETE FROM departments WHERE institution_id = {$instId}");
            $deleteInstitution = $conn->prepare('DELETE FROM institutions WHERE id = ?');
            $deleteInstitution->bind_param('i', $instId);
            $deleteInstitution->execute();
            $deleteInstitution->close();
        }
    }
    foreach (array_filter([$institutionId, $otherInstitutionId]) as $instId) {
        $remaining = (int)$conn->query("SELECT COUNT(*) FROM institutions WHERE id = " . (int)$instId)->fetch_row()[0];
        if ($remaining !== 0) {
            fwrite(STDERR, "FAIL: attendance teardown left institution {$instId}.\n");
            $exitCode = 1;
        }
    }
}

exit($exitCode);
