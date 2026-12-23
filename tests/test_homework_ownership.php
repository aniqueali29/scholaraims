<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/HomeworkService.php';

function homework_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$academicClassIds = [];
$subjectIds = [];
$homeworkId = 0;
$studentIds = [];
$actorUserId = 0;
$exitCode = 0;

try {
    foreach (['one', 'two'] as $index) {
        $name = 'E2E_TEST Homework ' . $index . ' ' . $suffix;
        $email = 'e2e-homework-' . $index . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email) VALUES (?, ?)');
        $stmt->bind_param('ss', $name, $email);
        homework_assert($stmt->execute(), 'Could not create test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }
    [$firstInstitutionId, $secondInstitutionId] = $institutionIds;
    $actorEmail = 'e2e-homework-actor-' . strtolower($suffix) . '@example.invalid';
    $actorUsername = 'e2e_homework_' . strtolower($suffix);
    $actorStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, staff_status) VALUES (?, 'E2E Homework Actor', ?, ?, 'test-hash', 'admin', 1, 'active')");
    $actorStmt->bind_param('iss', $firstInstitutionId, $actorEmail, $actorUsername);
    homework_assert($actorStmt->execute(), 'Could not create homework actor: ' . $actorStmt->error);
    $actorUserId = (int)$actorStmt->insert_id;
    $actorStmt->close();

    $className = 'E2E Homework Class ' . $suffix;
    foreach ($institutionIds as $institutionId) {
        $classStmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
        $classStmt->bind_param('is', $institutionId, $className);
        homework_assert($classStmt->execute(), 'Could not create test academic class: ' . $classStmt->error);
        $academicClassId = (int)$classStmt->insert_id;
        $academicClassIds[] = $academicClassId;
        $classStmt->close();

        $name = 'E2E Homework Subject ' . $institutionId;
        $stmt = $conn->prepare('INSERT INTO subjects (institution_id, subject_name, class_name, academic_class_id) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('issi', $institutionId, $name, $className, $academicClassId);
        homework_assert($stmt->execute(), 'Could not create test subject: ' . $stmt->error);
        $subjectIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $rollNo = 'E2E_HW_' . $suffix;
    $studentName = 'E2E Homework Student ' . $suffix;
    $studentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, academic_class_id, status) VALUES (?, 0, ?, ?, ?, ?, 'active')");
    $studentStmt->bind_param('isssi', $firstInstitutionId, $rollNo, $studentName, $className, $academicClassIds[0]);
    homework_assert($studentStmt->execute(), 'Could not create homework audience student.');
    $studentIds[] = (int)$studentStmt->insert_id;
    $studentStmt->close();

    $otherRollNo = 'E2E_HW_OTHER_' . $suffix;
    $otherName = 'E2E Homework Other Student ' . $suffix;
    $otherClass = 'E2E Other Class ' . $suffix;
    $otherClassStmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $otherClassStmt->bind_param('is', $firstInstitutionId, $otherClass);
    homework_assert($otherClassStmt->execute(), 'Could not create non-audience academic class: ' . $otherClassStmt->error);
    $otherAcademicClassId = (int)$otherClassStmt->insert_id;
    $academicClassIds[] = $otherAcademicClassId;
    $otherClassStmt->close();
    $studentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, academic_class_id, status) VALUES (?, 0, ?, ?, ?, ?, 'active')");
    $studentStmt->bind_param('isssi', $firstInstitutionId, $otherRollNo, $otherName, $otherClass, $otherAcademicClassId);
    homework_assert($studentStmt->execute(), 'Could not create non-audience student.');
    $studentIds[] = (int)$studentStmt->insert_id;
    $studentStmt->close();

    $service = new HomeworkService($conn, $firstInstitutionId, -1, $actorUserId);
    $base = ['class_name' => $className, 'title' => 'E2E Homework ' . $suffix, 'due_date' => date('Y-m-d', strtotime('+7 days'))];
    $foreign = $service->addHomework($base + ['subject_id' => $subjectIds[1]]);
    homework_assert(($foreign['success'] ?? true) === false, 'Foreign homework subject was accepted.');

    $local = $service->addHomework($base + ['total_marks' => 60, 'subject_id' => $subjectIds[0]]);
    homework_assert(($local['success'] ?? false) === true, 'Valid homework creation failed.');
    $homeworkId = (int)$local['id'];

    $allowedSubmission = $service->submitStudentAssignment($studentIds[0], $firstInstitutionId, $homeworkId, null, 'E2E_TEST submission', null);
    homework_assert(($allowedSubmission['success'] ?? false) === true, 'Assigned student could not submit homework.');
    $blockedSubmission = $service->submitStudentAssignment($studentIds[1], $firstInstitutionId, $homeworkId, null, 'E2E_TEST unauthorized', null);
    homework_assert(($blockedSubmission['success'] ?? true) === false, 'Non-audience student submitted homework by ID.');
    $edit = $base + ['subject_id' => $subjectIds[0]];
    homework_assert($service->updateHomework($homeworkId, $edit)['success'], 'Edit failed.');
    homework_assert((float)$service->getHomeworkDetails($homeworkId)['total_marks'] === 60.0, 'Edit reset total.');
    $rows = $service->getHomeworkSubmissions($homeworkId, $className)['submissions'];
    $sid = (int)array_column($rows, 'submission_id', 'student_id')[$studentIds[0]];
    homework_assert($service->updateSubmissionGrade($sid, $homeworkId, 'approved', '45', '')['success'], 'Valid grade rejected.');
    homework_assert(!$service->updateSubmissionGrade($sid, $homeworkId, 'approved', '60.01', '')['success'], 'Accepted excess grade.');
    homework_assert(!$service->bulkUpdateSubmissions($homeworkId, [$studentIds[0]], 'approved', '61', '')['success'], 'Accepted excess bulk grade.');
    homework_assert(!$service->updateHomework($homeworkId, $edit + ['total_marks' => 40])['success'], 'Total below saved grade accepted.');
    homework_assert($service->getHomeworkSubmissions($homeworkId, $className)['stats']['class_avg'] == 75, 'Expected 45/60 to average 75%.');
    homework_assert($service->bulkUpdateSubmissions($homeworkId, [$studentIds[0]], 'submitted', '0', '')['success'], 'Zero rejected.');
    echo "Homework ownership checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM students WHERE institution_id = ? AND roll_no LIKE ?');
        $rollPattern = 'E2E_HW_%';
        $stmt->bind_param('is', $institutionId, $rollPattern);
        $stmt->execute();
        $stmt->close();
    }
    if ($homeworkId > 0) {
        $stmt = $conn->prepare('DELETE FROM homework_submissions WHERE homework_id = ?');
        $stmt->bind_param('i', $homeworkId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM homework WHERE id = ?');
        $stmt->bind_param('i', $homeworkId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($subjectIds as $subjectId) {
        $stmt = $conn->prepare('DELETE FROM subjects WHERE id = ?');
        $stmt->bind_param('i', $subjectId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($academicClassIds as $academicClassId) {
        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE id = ?');
        $stmt->bind_param('i', $academicClassId);
        $stmt->execute();
        $stmt->close();
    }
    if ($actorUserId > 0) {
        $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
        $stmt->bind_param('i', $actorUserId);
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
