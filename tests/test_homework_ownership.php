<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/HomeworkService.php';

function homework_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$subjectIds = [];
$homeworkId = 0;
$studentIds = [];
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
    $className = 'E2E Homework Class ' . $suffix;
    foreach ($institutionIds as $institutionId) {
        $name = 'E2E Homework Subject ' . $institutionId;
        $stmt = $conn->prepare('INSERT INTO subjects (institution_id, subject_name, class_name) VALUES (?, ?, ?)');
        $stmt->bind_param('iss', $institutionId, $name, $className);
        homework_assert($stmt->execute(), 'Could not create test subject.');
        $subjectIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $rollNo = 'E2E_HW_' . $suffix;
    $studentName = 'E2E Homework Student ' . $suffix;
    $studentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, status) VALUES (?, 0, ?, ?, ?, 'active')");
    $studentStmt->bind_param('isss', $firstInstitutionId, $rollNo, $studentName, $className);
    homework_assert($studentStmt->execute(), 'Could not create homework audience student.');
    $studentIds[] = (int)$studentStmt->insert_id;
    $studentStmt->close();

    $otherRollNo = 'E2E_HW_OTHER_' . $suffix;
    $otherName = 'E2E Homework Other Student ' . $suffix;
    $otherClass = 'E2E Other Class ' . $suffix;
    $studentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, status) VALUES (?, 0, ?, ?, ?, 'active')");
    $studentStmt->bind_param('isss', $firstInstitutionId, $otherRollNo, $otherName, $otherClass);
    homework_assert($studentStmt->execute(), 'Could not create non-audience student.');
    $studentIds[] = (int)$studentStmt->insert_id;
    $studentStmt->close();

    $service = new HomeworkService($conn, $firstInstitutionId, -1);
    $base = ['class_name' => $className, 'title' => 'E2E Homework ' . $suffix, 'due_date' => '2026-12-31'];
    $foreign = $service->addHomework($base + ['subject_id' => $subjectIds[1]]);
    homework_assert(($foreign['success'] ?? true) === false, 'Foreign homework subject was accepted.');

    $local = $service->addHomework($base + ['subject_id' => $subjectIds[0]]);
    homework_assert(($local['success'] ?? false) === true, 'Valid homework creation failed.');
    $homeworkId = (int)$local['id'];

    $allowedSubmission = $service->submitStudentAssignment($studentIds[0], $firstInstitutionId, $homeworkId, null, 'E2E_TEST submission', null);
    homework_assert(($allowedSubmission['success'] ?? false) === true, 'Assigned student could not submit homework.');
    $blockedSubmission = $service->submitStudentAssignment($studentIds[1], $firstInstitutionId, $homeworkId, null, 'E2E_TEST unauthorized', null);
    homework_assert(($blockedSubmission['success'] ?? true) === false, 'Non-audience student submitted homework by ID.');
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
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
