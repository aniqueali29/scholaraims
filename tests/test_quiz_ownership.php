<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/QuizService.php';

function quiz_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

final class RejectingQuizAuditWriter implements AuditEventWriterInterface {
    public function record(array $event): bool {
        return false;
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$academicClassIds = [];
$subjectIds = [];
$quizId = 0;
$studentIdsByInstitution = [];
$actorUserId = 0;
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
    $actorEmail = 'e2e-quiz-actor-' . strtolower($suffix) . '@example.invalid';
    $actorUsername = 'e2e_quiz_' . strtolower($suffix);
    $actorStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, staff_status) VALUES (?, 'E2E Quiz Actor', ?, ?, 'test-hash', 'admin', 1, 'active')");
    $actorStmt->bind_param('iss', $firstInstitutionId, $actorEmail, $actorUsername);
    quiz_assert($actorStmt->execute(), 'Could not create quiz actor.');
    $actorUserId = (int)$actorStmt->insert_id;
    $actorStmt->close();
    $className = 'E2E Quiz Class ' . $suffix;
    foreach ($institutionIds as $institutionId) {
        $classStmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
        $classStmt->bind_param('is', $institutionId, $className);
        quiz_assert($classStmt->execute(), 'Could not create test academic class.');
        $academicClassIds[] = (int)$classStmt->insert_id;
        $classStmt->close();

        $subjectName = 'E2E Quiz Subject ' . $institutionId;
        $stmt = $conn->prepare('INSERT INTO subjects (institution_id, subject_name, class_name) VALUES (?, ?, ?)');
        $stmt->bind_param('iss', $institutionId, $subjectName, $className);
        quiz_assert($stmt->execute(), 'Could not create test subject.');
        $subjectIds[] = (int)$stmt->insert_id;
        $stmt->close();

        $rollNo = 'E2E_QZ_' . $institutionId . '_' . $suffix;
        $studentName = 'E2E Quiz Student ' . $institutionId;
        $studentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, 0, ?, ?, ?, 'A', 'active')");
        $studentStmt->bind_param('isss', $institutionId, $rollNo, $studentName, $className);
        quiz_assert($studentStmt->execute(), 'Could not create quiz audience student.');
        $studentIdsByInstitution[$institutionId] = [(int)$studentStmt->insert_id];
        $studentStmt->close();
    }

    $otherRollNo = 'E2E_QZ_OTHER_' . $suffix;
    $otherName = 'E2E Quiz Other Student ' . $suffix;
    $otherClass = 'E2E Quiz Other Class ' . $suffix;
    $classStmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)');
    $classStmt->bind_param('is', $firstInstitutionId, $otherClass);
    quiz_assert($classStmt->execute(), 'Could not create non-audience academic class.');
    $academicClassIds[] = (int)$classStmt->insert_id;
    $classStmt->close();
    $studentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, status) VALUES (?, 0, ?, ?, ?, 'active')");
    $studentStmt->bind_param('isss', $firstInstitutionId, $otherRollNo, $otherName, $otherClass);
    quiz_assert($studentStmt->execute(), 'Could not create non-audience quiz student.');
    $studentIdsByInstitution[$firstInstitutionId][] = (int)$studentStmt->insert_id;
    $studentStmt->close();

    $start = new DateTimeImmutable('+370 days 09:00');
    $base = [
        'class_name' => $className,
        'section' => 'A',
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
    $firstService = new QuizService($conn, $firstInstitutionId, -1, $actorUserId);
    try {
        $firstService->saveQuiz($base + ['subject_id' => $subjectIds[1]], $questions);
        throw new RuntimeException('Foreign subject was accepted for quiz creation.');
    } catch (Exception $e) {
        quiz_assert($e->getMessage() === 'Selected subject does not belong to this class.', 'Unexpected foreign subject rejection: ' . $e->getMessage());
    }

    $quizId = $firstService->saveQuiz($base + ['subject_id' => $subjectIds[0]], $questions);
    quiz_assert($quizId > 0, 'Valid local quiz did not save.');
    $savedQuiz = $firstService->getQuizById($quizId);
    quiz_assert(($savedQuiz['section'] ?? '') === 'A', 'Quiz section was not persisted exactly.');

    $assignedStart = $firstService->startOrResumeAttempt($quizId, $studentIdsByInstitution[$firstInstitutionId][0]);
    quiz_assert(($assignedStart['message'] ?? '') === 'This quiz has not started yet.', 'Assigned student did not pass quiz audience authorization.');
    $blockedStart = $firstService->startOrResumeAttempt($quizId, $studentIdsByInstitution[$firstInstitutionId][1]);
    quiz_assert(($blockedStart['message'] ?? '') === 'Quiz is not assigned to this student.', 'Non-audience student started quiz by ID.');

    $activeStart = date('Y-m-d H:i:s', time() - 60);
    $activeEnd = date('Y-m-d H:i:s', time() + 3600);
    $windowStmt = $conn->prepare('UPDATE quizzes SET start_time = ?, end_time = ? WHERE id = ?');
    $windowStmt->bind_param('ssi', $activeStart, $activeEnd, $quizId);
    quiz_assert($windowStmt->execute(), 'Could not open test quiz window.');
    $windowStmt->close();

    $rejectingService = new QuizService($conn, $firstInstitutionId, -1, $actorUserId, new RejectingQuizAuditWriter());
    $rejectedStart = $rejectingService->startOrResumeAttempt($quizId, $studentIdsByInstitution[$firstInstitutionId][0]);
    quiz_assert(($rejectedStart['status'] ?? '') === 'error', 'Attempt start did not fail closed when its audit write failed.');
    $rolledBackStart = (int)$conn->query("SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = {$quizId} AND student_id = " . (int)$studentIdsByInstitution[$firstInstitutionId][0])->fetch_row()[0];
    quiz_assert($rolledBackStart === 0, 'Failed attempt-start audit left a partial attempt record.');

    $attemptResult = $firstService->startOrResumeAttempt($quizId, $studentIdsByInstitution[$firstInstitutionId][0]);
    quiz_assert(($attemptResult['status'] ?? '') === 'ongoing', 'Assigned student could not start active quiz.');
    $attemptId = (int)($attemptResult['attempt']['id'] ?? 0);
    $questionId = (int)($firstService->getQuizQuestions($quizId)[0]['id'] ?? 0);
    quiz_assert($attemptId > 0 && $questionId > 0, 'Quiz attempt or question was not created.');
    $rejectedSubmission = $rejectingService->submitQuizAttempt($attemptId, $studentIdsByInstitution[$firstInstitutionId][0]);
    quiz_assert(($rejectedSubmission['status'] ?? '') === 'error', 'Quiz submission did not fail closed when its audit write failed.');
    $submissionStatus = (string)$conn->query("SELECT status FROM quiz_attempts WHERE id = {$attemptId}")->fetch_row()[0];
    quiz_assert($submissionStatus === 'ongoing', 'Failed submission audit left the attempt completed.');
    quiz_assert(!$firstService->deleteQuiz($quizId), 'Quiz with an attempt was hard-deleted.');
    try {
        $firstService->saveQuiz($base + ['subject_id' => $subjectIds[0]], $questions, $quizId);
        throw new RuntimeException('Quiz with an attempt remained editable.');
    } catch (InvalidArgumentException $e) {
        quiz_assert(str_contains($e->getMessage(), 'attempts already exist'), 'Unexpected locked-edit response: ' . $e->getMessage());
    }

    $expiredAt = date('Y-m-d H:i:s', time() - 1);
    $expiryStmt = $conn->prepare('UPDATE quiz_attempts SET end_time = ? WHERE id = ?');
    $expiryStmt->bind_param('si', $expiredAt, $attemptId);
    quiz_assert($expiryStmt->execute(), 'Could not expire test attempt.');
    $expiryStmt->close();
    quiz_assert(($firstService->saveQuestionAnswer($attemptId, $studentIdsByInstitution[$firstInstitutionId][0], $questionId, 'A')['status'] ?? '') === 'error', 'Expired attempt accepted an answer.');
    quiz_assert(($firstService->toggleQuestionFlag($attemptId, $studentIdsByInstitution[$firstInstitutionId][0], $questionId)['status'] ?? '') === 'error', 'Expired attempt accepted a flag change.');
    quiz_assert(($firstService->recordViolation($attemptId, $studentIdsByInstitution[$firstInstitutionId][0])['status'] ?? '') === 'error', 'Expired attempt accepted a violation.');
    quiz_assert(($firstService->startOrResumeAttempt($quizId, $studentIdsByInstitution[$firstInstitutionId][0])['status'] ?? '') === 'completed', 'Expired attempt was resumed instead of finalized.');
    $review = $firstService->getStudentAttemptReview($attemptId, $studentIdsByInstitution[$firstInstitutionId][0], $quizId);
    quiz_assert(($review['quiz_title'] ?? '') === $base['title'], 'Review did not expose the quiz title alias.');
    quiz_assert(array_key_exists('user_answer', $review['questions'][0] ?? []), 'Review did not expose the selected-answer alias.');
    quiz_assert(array_key_exists('correct_answer', $review['questions'][0] ?? []), 'Review did not expose the correct-answer alias.');
    quiz_assert(!$rejectingService->deleteAttempts([$attemptId], $quizId), 'Attempt reset did not fail closed when its audit write failed.');
    $rolledBackReset = (int)$conn->query("SELECT COUNT(*) FROM quiz_attempts WHERE id = {$attemptId}")->fetch_row()[0];
    quiz_assert($rolledBackReset === 1, 'Failed reset audit deleted the attempt record.');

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
        $stmt = $conn->prepare('DELETE FROM audit_events WHERE institution_id = ?');
        $stmt->bind_param('i', $institutionId);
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
