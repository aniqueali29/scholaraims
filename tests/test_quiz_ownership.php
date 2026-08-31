<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/QuizService.php';

function quiz_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$subjectIds = [];
$quizId = 0;
$studentIdsByInstitution = [];
$exitCode = 0;

try {
    foreach (['one', 'two'] as $index) {
        $name = 'E2E_TEST Quiz ' . $index . ' ' . $suffix;
        $email = 'e2e-quiz-' . $index . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email) VALUES (?, ?)');
        $stmt->bind_param('ss', $name, $email);
        quiz_assert($stmt->execute(), 'Could not create test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }
    [$firstInstitutionId, $secondInstitutionId] = $institutionIds;
    $className = 'E2E Quiz Class ' . $suffix;
    foreach ($institutionIds as $institutionId) {
        $subjectName = 'E2E Quiz Subject ' . $institutionId;
        $stmt = $conn->prepare('INSERT INTO subjects (institution_id, subject_name, class_name) VALUES (?, ?, ?)');
        $stmt->bind_param('iss', $institutionId, $subjectName, $className);
        quiz_assert($stmt->execute(), 'Could not create test subject.');
        $subjectIds[] = (int)$stmt->insert_id;
        $stmt->close();

        $rollNo = 'E2E_QZ_' . $institutionId . '_' . $suffix;
        $studentName = 'E2E Quiz Student ' . $institutionId;
        $studentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, status) VALUES (?, 0, ?, ?, ?, 'active')");
        $studentStmt->bind_param('isss', $institutionId, $rollNo, $studentName, $className);
        quiz_assert($studentStmt->execute(), 'Could not create quiz audience student.');
        $studentIdsByInstitution[$institutionId] = [(int)$studentStmt->insert_id];
        $studentStmt->close();
    }

    $otherRollNo = 'E2E_QZ_OTHER_' . $suffix;
    $otherName = 'E2E Quiz Other Student ' . $suffix;
    $otherClass = 'E2E Quiz Other Class ' . $suffix;
    $studentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, status) VALUES (?, 0, ?, ?, ?, 'active')");
    $studentStmt->bind_param('isss', $firstInstitutionId, $otherRollNo, $otherName, $otherClass);
    quiz_assert($studentStmt->execute(), 'Could not create non-audience quiz student.');
    $studentIdsByInstitution[$firstInstitutionId][] = (int)$studentStmt->insert_id;
    $studentStmt->close();

    $start = new DateTimeImmutable('+370 days 09:00');
    $base = [
        'class_name' => $className,
        'title' => 'E2E Quiz ' . $suffix,
        'start_time' => $start->format('Y-m-d H:i:s'),
        'end_time' => $start->modify('+1 hour')->format('Y-m-d H:i:s'),
        'duration_minutes' => 30,
        'passing_percentage' => 50,
    ];
    $questions = [[
        'text' => 'E2E question?',
        'options' => ['A' => 'One', 'B' => 'Two', 'C' => 'Three', 'D' => 'Four'],
        'correct' => 'A',
        'marks' => 1
    ]];
    $firstService = new QuizService($conn, $firstInstitutionId, -1);
    try {
        $firstService->saveQuiz($base + ['subject_id' => $subjectIds[1]], $questions);
        throw new RuntimeException('Foreign subject was accepted for quiz creation.');
    } catch (Exception $e) {
        quiz_assert($e->getMessage() === 'Selected subject does not belong to this class.', 'Unexpected foreign subject rejection: ' . $e->getMessage());
    }

    $quizId = $firstService->saveQuiz($base + ['subject_id' => $subjectIds[0]], $questions);
    quiz_assert($quizId > 0, 'Valid local quiz did not save.');

    $assignedStart = $firstService->startOrResumeAttempt($quizId, $studentIdsByInstitution[$firstInstitutionId][0]);
    quiz_assert(($assignedStart['message'] ?? '') === 'This quiz has not started yet.', 'Assigned student did not pass quiz audience authorization.');
    $blockedStart = $firstService->startOrResumeAttempt($quizId, $studentIdsByInstitution[$firstInstitutionId][1]);
    quiz_assert(($blockedStart['message'] ?? '') === 'Quiz is not assigned to this student.', 'Non-audience student started quiz by ID.');

    $secondService = new QuizService($conn, $secondInstitutionId, -1);
    try {
        $secondService->saveQuiz($base + ['subject_id' => $subjectIds[1]], $questions, $quizId);
        throw new RuntimeException('Foreign quiz edit was accepted.');
    } catch (Exception $e) {
        quiz_assert($e->getMessage() === 'Quiz not found.', 'Unexpected foreign edit rejection: ' . $e->getMessage());
    }

    echo "Quiz ownership checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare("DELETE FROM students WHERE institution_id = ? AND roll_no LIKE 'E2E_QZ_%'");
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
    if ($quizId > 0) {
        $stmt = $conn->prepare('DELETE FROM quizzes WHERE id = ?');
        $stmt->bind_param('i', $quizId);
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
