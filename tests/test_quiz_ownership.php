<?php

require_once __DIR__ . '/../connection/db_config.php';
$conn->query("SET time_zone = '" . date('P') . "'");
require_once __DIR__ . '/../includes/QuizService.php';
require_once __DIR__ . '/../includes/PreviewService.php';
require_once __DIR__ . '/../includes/PerformanceService.php';
require_once __DIR__ . '/../includes/StudentPortalService.php';
require_once __DIR__ . '/../includes/GradingEngine.php';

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
$departmentIds = [];
$technologyIds = [];
$sessionIds = [];
$admissionIds = [];
$quizId = 0;
$boundaryQuizId = 0;
$restrictedDeleteQuizId = 0;
$departmentWideQuizId = 0;
$quizEndExpiryQuizId = 0;
$canonicalAdmissionQuizId = 0;
$inactiveAdmissionQuizId = 0;
$gradeMappedQuizId = 0;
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

    $departmentName = 'E2E Quiz Department ' . $suffix;
    $departmentStmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $departmentStmt->bind_param('is', $firstInstitutionId, $departmentName);
    quiz_assert($departmentStmt->execute(), 'Could not create quiz test department.');
    $departmentIds[] = (int)$departmentStmt->insert_id;
    $departmentStmt->close();
    $otherDepartmentName = 'E2E Quiz Other Department ' . $suffix;
    $departmentStmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $departmentStmt->bind_param('is', $firstInstitutionId, $otherDepartmentName);
    quiz_assert($departmentStmt->execute(), 'Could not create cross-department quiz fixture.');
    $departmentIds[] = (int)$departmentStmt->insert_id;
    $departmentStmt->close();
    foreach (['Owned', 'Foreign'] as $label) {
        $technologyName = 'E2E Quiz ' . $label . ' Technology ' . $suffix;
        $technologyStmt = $conn->prepare('INSERT INTO technologies (dept_id, name) VALUES (?, ?)');
        $technologyStmt->bind_param('is', $departmentIds[0], $technologyName);
        quiz_assert($technologyStmt->execute(), 'Could not create quiz test technology.');
        $technologyIds[] = (int)$technologyStmt->insert_id;
        $technologyStmt->close();
    }
    $assignmentStmt = $conn->prepare('INSERT INTO user_technologies (user_id, technology_id) VALUES (?, ?)');
    $assignmentStmt->bind_param('ii', $actorUserId, $technologyIds[1]);
    quiz_assert($assignmentStmt->execute(), 'Could not assign the actor foreign technology scope.');
    $assignmentStmt->close();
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
    $oversizedQuestion = $questions;
    $oversizedQuestion[0]['text'] = str_repeat('Q', 65536);
    $firstService = new QuizService($conn, $firstInstitutionId, -1, $actorUserId);
    try {
        $firstService->saveQuiz($base + ['subject_id' => $subjectIds[0]], $oversizedQuestion);
        throw new RuntimeException('Oversized question text was accepted.');
    } catch (InvalidArgumentException $e) {
        quiz_assert(str_contains($e->getMessage(), '65,535'), 'Unexpected oversized-question response: ' . $e->getMessage());
    }
    $multibyteQuestion = $questions;
    $multibyteQuestion[0]['text'] = str_repeat('🙂', 20000);
    try {
        $firstService->saveQuiz($base + ['subject_id' => $subjectIds[0]], $multibyteQuestion);
        throw new RuntimeException('Multibyte question exceeding the TEXT byte limit was accepted.');
    } catch (InvalidArgumentException $e) {
        quiz_assert(str_contains($e->getMessage(), '65,535'), 'Unexpected multibyte TEXT overflow response: ' . $e->getMessage());
    }
    try {
        $firstService->saveQuiz($base + ['subject_id' => $subjectIds[1]], $questions);
        throw new RuntimeException('Foreign subject was accepted for quiz creation.');
    } catch (Exception $e) {
        quiz_assert($e->getMessage() === 'Selected subject does not belong to this class.', 'Unexpected foreign subject rejection: ' . $e->getMessage());
    }

    $scopedSubjectName = 'E2E Quiz Scoped Subject ' . $suffix;
    $scopedSubjectSection = '';
    $scopedSubjectStmt = $conn->prepare('INSERT INTO subjects (institution_id, technology_id, subject_name, class_name, section) VALUES (?, ?, ?, ?, ?)');
    $scopedSubjectStmt->bind_param('iisss', $firstInstitutionId, $technologyIds[0], $scopedSubjectName, $className, $scopedSubjectSection);
    quiz_assert($scopedSubjectStmt->execute(), 'Could not create scoped subject fixture.');
    $scopedSubjectId = (int)$scopedSubjectStmt->insert_id;
    $subjectIds[] = $scopedSubjectId;
    $scopedSubjectStmt->close();
    try {
        $firstService->saveQuiz($base + ['subject_id' => $scopedSubjectId], $questions);
        throw new RuntimeException('Program-scoped subject was accepted for an all-program quiz audience.');
    } catch (InvalidArgumentException $e) {
        quiz_assert($e->getMessage() === 'Selected subject does not belong to this class.', 'Unexpected scoped-subject rejection: ' . $e->getMessage());
    }
    quiz_assert($conn->query("UPDATE subjects SET technology_id = NULL, section = 'B' WHERE id = {$scopedSubjectId}") === true, 'Could not switch the subject scope fixture to a section.');
    try {
        $firstService->saveQuiz($base + ['subject_id' => $scopedSubjectId], $questions);
        throw new RuntimeException('Section-scoped subject was accepted for a different-section quiz audience.');
    } catch (InvalidArgumentException $e) {
        quiz_assert($e->getMessage() === 'Selected subject does not belong to this class.', 'Unexpected section-scoped subject rejection: ' . $e->getMessage());
    }

    $boundaryQuestions = [];
    for ($index = 1; $index <= 20; $index++) {
        $boundaryQuestions[] = [
            'text' => "Boundary question {$index}?",
            'options' => ['A' => 'One', 'B' => 'Two', 'C' => 'Three', 'D' => 'Four'],
            'correct' => 'A',
            'marks' => $index === 20 ? 49 : 50,
        ];
    }
    $boundaryQuizId = $firstService->saveQuiz(array_merge($base, ['subject_id' => $subjectIds[0], 'title' => 'E2E 999 Mark Quiz ' . $suffix]), $boundaryQuestions);
    quiz_assert($boundaryQuizId > 0, 'Maximum representable 999-mark quiz was rejected.');
    $overflowQuestions = $boundaryQuestions;
    $overflowQuestions[19]['marks'] = 50;
    try {
        $firstService->saveQuiz(array_merge($base, ['subject_id' => $subjectIds[0], 'title' => 'E2E 1000 Mark Quiz ' . $suffix]), $overflowQuestions);
        throw new RuntimeException('Unrepresentable 1000-mark quiz was accepted.');
    } catch (InvalidArgumentException $e) {
        quiz_assert($e->getMessage() === 'Quiz total marks cannot exceed 999.', 'Unexpected total-mark boundary response: ' . $e->getMessage());
    }

    $quizId = $firstService->saveQuiz($base + ['subject_id' => $subjectIds[0]], $questions);
    quiz_assert($quizId > 0, 'Valid local quiz did not save.');
    $restrictedDeleteQuizId = $firstService->saveQuiz(array_merge($base, [
        'subject_id' => $subjectIds[0],
        'title' => 'E2E Restricted Delete Quiz ' . $suffix,
    ]), $questions);
    quiz_assert($conn->query('UPDATE quizzes SET department_id = ' . (int)$departmentIds[0] . ', technology_id = ' . (int)$technologyIds[0] . ' WHERE id = ' . (int)$restrictedDeleteQuizId) === true, 'Could not scope the restricted-delete fixture.');
    quiz_assert(!$firstService->deleteQuiz($restrictedDeleteQuizId, [$technologyIds[1]], true), 'Restricted actor deleted a quiz outside the locked technology scope.');
    quiz_assert($firstService->getQuizById($restrictedDeleteQuizId) !== null, 'Denied restricted quiz deletion removed the record.');
    quiz_assert($firstService->deleteQuiz($restrictedDeleteQuizId, [$technologyIds[0]], true), 'Restricted actor could not delete a quiz inside the locked technology scope.');
    $restrictedDeleteQuizId = 0;
    $savedQuiz = $firstService->getQuizById($quizId);
    quiz_assert(($savedQuiz['section'] ?? '') === 'A', 'Quiz section was not persisted exactly.');
    quiz_assert(array_key_exists('session_id', $savedQuiz) && $savedQuiz['session_id'] === null, 'Global quiz session was not stored using the canonical NULL value.');
    $duplicateTokenRejected = false;
    try {
        $duplicateTokenStmt = $conn->prepare('UPDATE quizzes SET token = ? WHERE id = ?');
        $duplicateTokenStmt->bind_param('si', $savedQuiz['token'], $boundaryQuizId);
        $duplicateTokenRejected = !$duplicateTokenStmt->execute() && (int)$duplicateTokenStmt->errno === 1062;
        $duplicateTokenStmt->close();
    } catch (mysqli_sql_exception $e) {
        $duplicateTokenRejected = (int)$e->getCode() === 1062;
    }
    quiz_assert($duplicateTokenRejected, 'Database accepted a duplicate quiz share token.');

    $crossDepartmentRoll = 'E2E_QZ_DEPT_' . $suffix;
    $crossDepartmentName = 'E2E Quiz Cross Department Student ' . $suffix;
    $crossDepartmentStudentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, department_id, technology_id, roll_no, name, class_name, section, status) VALUES (?, 0, ?, ?, ?, ?, ?, 'A', 'active')");
    $crossDepartmentStudentStmt->bind_param('iiisss', $firstInstitutionId, $departmentIds[1], $technologyIds[0], $crossDepartmentRoll, $crossDepartmentName, $className);
    quiz_assert($crossDepartmentStudentStmt->execute(), 'Could not create cross-department performance fixture.');
    $crossDepartmentStudentId = (int)$crossDepartmentStudentStmt->insert_id;
    $studentIdsByInstitution[$firstInstitutionId][] = $crossDepartmentStudentId;
    $crossDepartmentStudentStmt->close();
    $pastStart = date('Y-m-d H:i:s', time() - 7200);
    $pastEnd = date('Y-m-d H:i:s', time() - 3600);
    $departmentScopeStmt = $conn->prepare('UPDATE quizzes SET department_id = ?, start_time = ?, end_time = ? WHERE id = ?');
    $departmentScopeStmt->bind_param('issi', $departmentIds[0], $pastStart, $pastEnd, $quizId);
    quiz_assert($departmentScopeStmt->execute(), 'Could not scope the performance quiz fixture by department.');
    $departmentScopeStmt->close();
    $crossDepartmentDossier = PerformanceService::getStudentPerformanceDossier($conn, $crossDepartmentStudentId, $firstInstitutionId);
    quiz_assert(!in_array($quizId, array_map('intval', array_column($crossDepartmentDossier['quizzes_list'] ?? [], 'id')), true), 'Performance dossier leaked a quiz from another department.');
    $crossDepartmentSnapshot = PerformanceService::getStudentPerformanceSnapshot($conn, $firstInstitutionId, $crossDepartmentStudentId, [], true);
    $missedQuizTitles = array_column(array_filter($crossDepartmentSnapshot['missed_assessments'] ?? [], static fn(array $row): bool => ($row['type'] ?? '') === 'Quiz'), 'title');
    quiz_assert(!in_array($base['title'], $missedQuizTitles, true), 'Performance snapshot leaked a missed quiz from another department.');
    $restoreGlobalQuizStmt = $conn->prepare('UPDATE quizzes SET department_id = NULL, start_time = ?, end_time = ? WHERE id = ?');
    $restoreGlobalQuizStmt->bind_param('ssi', $base['start_time'], $base['end_time'], $quizId);
    quiz_assert($restoreGlobalQuizStmt->execute(), 'Could not restore the global quiz fixture.');
    $restoreGlobalQuizStmt->close();

    $quizEndExpiryQuizId = $firstService->saveQuiz(array_merge($base, [
        'subject_id' => $subjectIds[0],
        'title' => 'E2E Quiz-End Expiry ' . $suffix,
    ]), $questions);
    $quizEndWindowStmt = $conn->prepare('UPDATE quizzes SET start_time = DATE_SUB(NOW(), INTERVAL 1 MINUTE), end_time = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?');
    $quizEndWindowStmt->bind_param('i', $quizEndExpiryQuizId);
    quiz_assert($quizEndWindowStmt->execute(), 'Could not open the quiz-end expiry fixture.');
    $quizEndWindowStmt->close();
    $quizEndAttempt = $firstService->startOrResumeAttempt($quizEndExpiryQuizId, $studentIdsByInstitution[$firstInstitutionId][0]);
    quiz_assert(($quizEndAttempt['status'] ?? '') === 'ongoing', 'Could not start the quiz-end expiry fixture attempt: ' . ($quizEndAttempt['message'] ?? 'unknown response'));
    $quizEndAttemptId = (int)($quizEndAttempt['attempt']['id'] ?? 0);
    quiz_assert($conn->query("UPDATE quiz_attempts SET end_time = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = {$quizEndAttemptId}") === true, 'Could not preserve the student attempt deadline fixture.');
    $closeAtQuizEndStmt = $conn->prepare('UPDATE quizzes SET end_time = DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE id = ?');
    $closeAtQuizEndStmt->bind_param('i', $quizEndExpiryQuizId);
    quiz_assert($closeAtQuizEndStmt->execute(), 'Could not expire the overall quiz window fixture.');
    $closeAtQuizEndStmt->close();
    $quizEndResume = $firstService->startOrResumeAttempt($quizEndExpiryQuizId, $studentIdsByInstitution[$firstInstitutionId][0]);
    quiz_assert(($quizEndResume['status'] ?? '') === 'completed', 'Overall quiz expiry left an existing attempt stuck as ongoing.');
    $quizEndCompletion = $conn->query("SELECT status, completion_reason FROM quiz_attempts WHERE id = {$quizEndAttemptId}")->fetch_assoc();
    quiz_assert(($quizEndCompletion['status'] ?? '') === 'completed' && ($quizEndCompletion['completion_reason'] ?? '') === 'expired', 'Overall quiz expiry did not server-finalize the attempt as expired.');

    $assignedStart = $firstService->startOrResumeAttempt($quizId, $studentIdsByInstitution[$firstInstitutionId][0]);
    quiz_assert(($assignedStart['message'] ?? '') === 'This quiz has not started yet.', 'Assigned student did not pass quiz audience authorization.');
    $blockedStart = $firstService->startOrResumeAttempt($quizId, $studentIdsByInstitution[$firstInstitutionId][1]);
    quiz_assert(($blockedStart['message'] ?? '') === 'Quiz is not assigned to this student.', 'Non-audience student started quiz by ID.');

    $activeStart = date('Y-m-d H:i:s', time() - 60);
    // Keep the fixture open for both PHP and database clocks; production bootstrapping
    // aligns these, while this standalone CLI process may use a different default zone.
    $activeEnd = date('Y-m-d H:i:s', time() + 14400);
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
    $ongoingResultRows = $firstService->getStudentAttempts($quizId, [], 1, 20)['attempts'] ?? [];
    $ongoingResult = current(array_filter($ongoingResultRows, static fn(array $row): bool => (int)$row['id'] === $attemptId));
    quiz_assert($ongoingResult && ($ongoingResult['result_rank'] ?? null) === null, 'Ongoing quiz attempt was assigned a result rank.');
    $attemptSnapshot = $conn->query("SELECT student_name_snapshot, roll_no_snapshot, class_name_snapshot, section_snapshot FROM quiz_attempts WHERE id = {$attemptId}")->fetch_assoc();
    quiz_assert(($attemptSnapshot['class_name_snapshot'] ?? '') === $className && ($attemptSnapshot['section_snapshot'] ?? '') === 'A', 'Attempt-time academic placement was not snapshotted.');
    quiz_assert(($attemptSnapshot['student_name_snapshot'] ?? '') !== '' && ($attemptSnapshot['roll_no_snapshot'] ?? '') !== '', 'Attempt-time student identity was not snapshotted.');
    $placementMoveStmt = $conn->prepare("UPDATE students SET class_name = ?, section = 'B' WHERE id = ? AND institution_id = ?");
    $placementMoveStmt->bind_param('sii', $otherClass, $studentIdsByInstitution[$firstInstitutionId][0], $firstInstitutionId);
    quiz_assert($placementMoveStmt->execute(), 'Could not move the student during an ongoing attempt.');
    $placementMoveStmt->close();
    $portalDuringMove = $firstService->getStudentPortalQuizzesData($studentIdsByInstitution[$firstInstitutionId][0]);
    quiz_assert(in_array($attemptId, array_map('intval', array_column($portalDuringMove['available_quizzes'] ?? [], 'attempt_id')), true), 'Owned ongoing attempt disappeared after a placement change.');
    quiz_assert(($firstService->startOrResumeAttempt($quizId, $studentIdsByInstitution[$firstInstitutionId][0])['status'] ?? '') === 'ongoing', 'Owned ongoing attempt could not resume after a placement change.');
    $placementRestoreStmt = $conn->prepare("UPDATE students SET class_name = ?, section = 'A' WHERE id = ? AND institution_id = ?");
    $placementRestoreStmt->bind_param('sii', $className, $studentIdsByInstitution[$firstInstitutionId][0], $firstInstitutionId);
    quiz_assert($placementRestoreStmt->execute(), 'Could not restore the student placement fixture.');
    $placementRestoreStmt->close();
    $rejectedSubmission = $rejectingService->submitQuizAttempt($attemptId, $studentIdsByInstitution[$firstInstitutionId][0]);
    quiz_assert(($rejectedSubmission['status'] ?? '') === 'error', 'Quiz submission did not fail closed when its audit write failed.');
    $submissionStatus = (string)$conn->query("SELECT status FROM quiz_attempts WHERE id = {$attemptId}")->fetch_row()[0];
    quiz_assert($submissionStatus === 'ongoing', 'Failed submission audit left the attempt completed.');
    quiz_assert(($firstService->toggleQuestionFlag($attemptId, $studentIdsByInstitution[$firstInstitutionId][0], $questionId)['status'] ?? '') === 'success', 'Active attempt question flag was not saved.');
    quiz_assert(($firstService->saveQuestionAnswer($attemptId, $studentIdsByInstitution[$firstInstitutionId][0], $questionId, 'A')['status'] ?? '') === 'success', 'Active attempt answer was not saved.');
    $foreignQuestionId = (int)($firstService->getQuizQuestions($boundaryQuizId)[0]['id'] ?? 0);
    quiz_assert($foreignQuestionId > 0, 'Cross-quiz invariant fixture question is missing.');
    $crossQuizRejected = false;
    try {
        $crossQuizStmt = $conn->prepare("INSERT INTO quiz_answers (attempt_id, quiz_id, question_id, selected_option, is_correct) VALUES (?, ?, ?, 'A', 1)");
        $crossQuizStmt->bind_param('iii', $attemptId, $quizId, $foreignQuestionId);
        $crossQuizRejected = !$crossQuizStmt->execute();
        $crossQuizStmt->close();
    } catch (mysqli_sql_exception $e) {
        $crossQuizRejected = true;
    }
    quiz_assert($crossQuizRejected, 'Database accepted an answer whose question belongs to another quiz.');
    $quizServiceSource = file_get_contents(__DIR__ . '/../includes/QuizService.php');
    $gradingEngineSource = file_get_contents(__DIR__ . '/../includes/GradingEngine.php');
    $dashboardServiceSource = file_get_contents(__DIR__ . '/../includes/DashboardService.php');
    quiz_assert(str_contains($quizServiceSource, 'q.institution_id = ? FOR UPDATE'), 'Answer mutation no longer locks the attempt row shared with submission.');
    quiz_assert(str_contains($quizServiceSource, 'EXISTS(SELECT 1 FROM quiz_attempts qa WHERE qa.quiz_id = q.id) AS has_attempts')
        && str_contains($quizServiceSource, 'FROM quizzes q WHERE q.id = ? AND q.institution_id = ? FOR UPDATE')
        && str_contains($quizServiceSource, "SELECT technology_id FROM quizzes WHERE id = ? AND institution_id = ? FOR UPDATE"), 'Destructive quiz scope authorization is no longer protected by the quiz-row transaction lock.');
    $notificationServiceSource = file_get_contents(__DIR__ . '/../includes/StudentNotificationService.php');
    quiz_assert(str_contains($quizServiceSource, "if (!(new StudentNotificationService(\$this->conn, \$this->institution_id))->deleteBySource('quiz', \$quiz_id))")
        && substr_count($notificationServiceSource, "if (!\$this->deleteBySource(\$sourceType, \$sourceId))") >= 2
        && str_contains($notificationServiceSource, 'public function deleteBySource(string $sourceType, int $sourceId): bool'), 'Quiz notification replacement or deletion can silently commit after cleanup failure.');
    quiz_assert(str_contains($quizServiceSource, 'if ($notifiedStudents <= 0)')
        && str_contains($quizServiceSource, 'The quiz audience changed before publication completed.'), 'Quiz publication no longer fails closed when its canonical notification audience becomes empty.');
    quiz_assert(str_contains($quizServiceSource, "SELECT (? <= NOW()) AS start_not_future") && !str_contains($quizServiceSource, 'strtotime($start_time) <= time()'), 'Quiz creation no longer uses the database clock for the future-start rule.');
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
    $studentQuizRowsAtExpiry = $firstService->getStudentQuizzes($studentIdsByInstitution[$firstInstitutionId][0], $className, 0, 'A');
    $expiredStudentQuizRow = current(array_filter($studentQuizRowsAtExpiry, static fn(array $row): bool => (int)$row['id'] === $quizId));
    quiz_assert(($expiredStudentQuizRow['display_status'] ?? '') === 'Expired', 'Student quiz list offered Resume after the personal attempt deadline expired.');
    $availableViewSource = file_get_contents(__DIR__ . '/../student_management/views/student_quizzes/available_table.php');
    quiz_assert(str_contains($availableViewSource, "\$displayStatus === 'Resume'") && !str_contains($availableViewSource, '\$now = time()'), 'Student quiz view no longer honors the service-derived attempt deadline status.');
    $createQuizControllerSource = file_get_contents(__DIR__ . '/../student_management/create_quiz.php');
    quiz_assert(str_contains($createQuizControllerSource, 'This quiz is read-only for your assigned scope.'), 'Restricted direct edit workflow no longer rejects read-only global quizzes.');
    $questionBuilderSource = file_get_contents(__DIR__ . '/../student_management/views/quizzes/question_builder.php');
    quiz_assert(str_contains($createQuizControllerSource, "!empty(\$_GET['edit_id']) ? intval(\$_GET['edit_id']) : null")
        && str_contains($createQuizControllerSource, "array_merge(\$quizData, ['id' => \$edit_id])")
        && str_contains($createQuizControllerSource, "\$is_editing_quiz = (int)(\$quiz_data['id'] ?? 0) > 0")
        && str_contains($questionBuilderSource, "'?edit_id=' . intval(\$quiz_data['id'])"), 'Legacy quiz updates can lose their edit identity during native form submission or error recovery.');
    quiz_assert(str_contains($questionBuilderSource, 'function parseQuizCsv(text)')
        && !str_contains($questionBuilderSource, "trim().toUpperCase() || 'A'")
        && str_contains($questionBuilderSource, 'maxlength="65535"'), 'Quiz CSV import or question-length guards regressed.');
    quiz_assert(str_contains($questionBuilderSource, "payload.name = 'questions_json'")
        && str_contains($questionBuilderSource, "container.querySelectorAll('.question-card')")
        && !str_contains($questionBuilderSource, '#questionsContainer .question-card')
        && str_contains($createQuizControllerSource, "json_decode(\$_POST['questions_json'], true, 512, JSON_THROW_ON_ERROR)"), 'Quiz questions returned to max_input_vars-sensitive nested form submission.');
    quiz_assert(str_contains($quizServiceSource, "if (!\$i_stmt->execute()) throw new RuntimeException('Quiz question insert failed.')")
        && str_contains($quizServiceSource, "if (!\$u_stmt->execute()) throw new RuntimeException('Quiz question update failed.')")
        && str_contains($quizServiceSource, "if (!\$del_stmt->execute()) throw new RuntimeException('Deleted quiz questions could not be removed.')")
        && str_contains($quizServiceSource, "if (!\$stmt->execute()) throw new RuntimeException('Quiz answer save failed.')"), 'Quiz question or answer mutations could silently commit after a failed database write.');
    $takeQuizSource = (string)file_get_contents(__DIR__ . '/../student_management/take_quiz.php');
    $availableQuizSource = (string)file_get_contents(__DIR__ . '/../student_management/views/student_quizzes/available_table.php');
    quiz_assert(str_contains($takeQuizSource, "if (\$action === 'start_quiz')")
        && str_contains($takeQuizSource, "if (!\$quizService->hasOwnedAttempt(\$quiz_id, \$student_id))")
        && str_contains($availableQuizSource, 'name="action" value="start_quiz"')
        && str_contains($availableQuizSource, 'name="csrf_token"'), 'A first-time quiz attempt could still be created by a GET request without CSRF protection.');
    $reviewModalSource = (string)file_get_contents(__DIR__ . '/../student_management/views/quizzes/review_modal.php');
    quiz_assert(str_contains($reviewModalSource, 'function escapeQuizReviewHtml(value)')
        && str_contains($reviewModalSource, 'const questionText = escapeQuizReviewHtml(q.question_text);')
        && !str_contains($reviewModalSource, '${q.question_text}'), 'Quiz review still inserts stored question content into HTML without escaping.');
    quiz_assert(substr_count($questionBuilderSource, 'JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT') >= 6
        && !str_contains($questionBuilderSource, 'json_encode($existing_questions);'), 'Quiz editor data could break out of its inline script context.');
    quiz_assert(($firstService->saveQuestionAnswer($attemptId, $studentIdsByInstitution[$firstInstitutionId][0], $questionId, 'A')['status'] ?? '') === 'error', 'Expired attempt accepted an answer.');
    quiz_assert(($firstService->toggleQuestionFlag($attemptId, $studentIdsByInstitution[$firstInstitutionId][0], $questionId)['status'] ?? '') === 'error', 'Expired attempt accepted a flag change.');
    quiz_assert(($firstService->recordViolation($attemptId, $studentIdsByInstitution[$firstInstitutionId][0])['status'] ?? '') === 'error', 'Expired attempt accepted a violation.');
    quiz_assert(($firstService->startOrResumeAttempt($quizId, $studentIdsByInstitution[$firstInstitutionId][0])['status'] ?? '') === 'completed', 'Expired attempt was resumed instead of finalized.');
    $completedAttempt = $conn->query("SELECT status, score FROM quiz_attempts WHERE id = {$attemptId}")->fetch_assoc();
    quiz_assert(($completedAttempt['status'] ?? '') === 'completed' && (float)($completedAttempt['score'] ?? 0) === 1.0, 'Answer committed before submission was not included in the final score.');
    $expiredReason = (string)$conn->query("SELECT completion_reason FROM quiz_attempts WHERE id = {$attemptId}")->fetch_row()[0];
    quiz_assert($expiredReason === 'expired', 'Server-finalized expired attempt did not record the expired completion reason.');
    $rankedResultRows = $firstService->getStudentAttempts($quizId, [], 1, 20)['attempts'] ?? [];
    $rankedResult = current(array_filter($rankedResultRows, static fn(array $row): bool => (int)$row['id'] === $attemptId));
    quiz_assert((int)($rankedResult['result_rank'] ?? 0) === 1, 'Eligible completed quiz attempt did not receive the first result rank.');
    quiz_assert(($firstService->saveQuestionAnswer($attemptId, $studentIdsByInstitution[$firstInstitutionId][0], $questionId, 'B')['status'] ?? '') === 'error', 'Answer mutation after submission was not rejected.');
    quiz_assert(($firstService->toggleQuestionFlag($attemptId, $studentIdsByInstitution[$firstInstitutionId][0], $questionId)['status'] ?? '') === 'error', 'Question flag mutation after submission was not rejected.');
    $review = $firstService->getStudentAttemptReview($attemptId, $studentIdsByInstitution[$firstInstitutionId][0], $quizId);
    quiz_assert(($review['quiz_title'] ?? '') === $base['title'], 'Review did not expose the quiz title alias.');
    quiz_assert(($review['answers_released'] ?? true) === false, 'Student answer-release flag opened before the quiz ended: ' . var_export($review['answers_released'] ?? null, true));
    quiz_assert(($review['questions'] ?? []) === [], 'Student received answer-key details before the quiz ended.');
    $adminReview = $firstService->getStudentAttemptReview($attemptId, 0, $quizId);
    quiz_assert(array_key_exists('correct_answer', $adminReview['questions'][0] ?? []), 'Authorized admin review lost the correct-answer alias.');

    $secondStudentId = $studentIdsByInstitution[$firstInstitutionId][1];
    $audienceUpdate = $conn->prepare("UPDATE students SET class_name = ?, section = 'A' WHERE id = ? AND institution_id = ?");
    $audienceUpdate->bind_param('sii', $className, $secondStudentId, $firstInstitutionId);
    quiz_assert($audienceUpdate->execute(), 'Could not move the second test student into the quiz audience.');
    $audienceUpdate->close();
    quiz_assert($conn->query("UPDATE quizzes SET violation_limit = 2 WHERE id = {$quizId}") === true, 'Could not enable the disqualification threshold.');
    $disqualifiedStart = $firstService->startOrResumeAttempt($quizId, $secondStudentId);
    $disqualifiedAttemptId = (int)($disqualifiedStart['attempt']['id'] ?? 0);
    quiz_assert($disqualifiedAttemptId > 0, 'Could not start the disqualification regression attempt.');
    quiz_assert($conn->query("UPDATE quiz_attempts SET end_time = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = {$disqualifiedAttemptId}") === true, 'Could not align the disqualification attempt deadline with the database clock.');
    quiz_assert(($firstService->saveQuestionAnswer($disqualifiedAttemptId, $secondStudentId, $questionId, 'A')['status'] ?? '') === 'success', 'Could not save the disqualification regression answer.');
    $violationLimit = (int)$conn->query("SELECT violation_limit FROM quizzes WHERE id = {$quizId}")->fetch_row()[0];
    $violationResult = [];
    for ($violation = 0; $violation < max(0, $violationLimit - 1); $violation++) {
        $violationResult = $firstService->recordViolation($disqualifiedAttemptId, $secondStudentId);
    }
    $rejectedDisqualification = $rejectingService->recordViolation($disqualifiedAttemptId, $secondStudentId);
    quiz_assert(($rejectedDisqualification['status'] ?? '') === 'error', 'Disqualification did not fail closed when its audit write failed.');
    $rolledBackDisqualification = $conn->query("SELECT status, violations_count FROM quiz_attempts WHERE id = {$disqualifiedAttemptId}")->fetch_assoc();
    quiz_assert(($rolledBackDisqualification['status'] ?? '') === 'ongoing' && (int)($rolledBackDisqualification['violations_count'] ?? -1) === max(0, $violationLimit - 1), 'Failed disqualification audit left a partial terminal state or violation increment.');
    $violationResult = $firstService->recordViolation($disqualifiedAttemptId, $secondStudentId);
    quiz_assert(($violationResult['disqualified'] ?? false) === true, 'Violation threshold did not disqualify the attempt.');
    $disqualifiedAttempt = $conn->query("SELECT status, completion_reason, score FROM quiz_attempts WHERE id = {$disqualifiedAttemptId}")->fetch_assoc();
    quiz_assert(($disqualifiedAttempt['status'] ?? '') === 'completed' && ($disqualifiedAttempt['completion_reason'] ?? '') === 'disqualified', 'Disqualified attempt was not stored with its canonical completion reason.');
    quiz_assert((float)($disqualifiedAttempt['score'] ?? 0) === 1.0, 'Disqualification evidence did not preserve the objectively earned score.');
    quiz_assert(!$firstService->deleteQuiz($quizId), 'Quiz with retained student attempts was deleted.');
    quiz_assert($firstService->getLastError() === 'Student attempts exist. Open Results, select all attempts, and use Reset Selected before deleting this quiz.', 'Quiz deletion did not return the actionable attempt-reset guidance.');
    $incidentRows = $conn->query("SELECT violation_number, violation_limit, terminal_outcome, expires_at FROM quiz_violation_events WHERE institution_id = {$firstInstitutionId} AND attempt_id = {$disqualifiedAttemptId} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    quiz_assert(count($incidentRows) === $violationLimit, 'Append-only anti-cheat evidence did not retain every accepted violation.');
    quiz_assert(($incidentRows[count($incidentRows) - 1]['terminal_outcome'] ?? '') === 'disqualified', 'Terminal anti-cheat evidence did not preserve the disqualification outcome.');
    quiz_assert(strtotime((string)($incidentRows[0]['expires_at'] ?? '')) > strtotime('+11 months'), 'Anti-cheat evidence did not receive the configured 12-month retention metadata.');
    $incidentReview = $firstService->getStudentAttemptReview($disqualifiedAttemptId, 0, $quizId);
    quiz_assert(count($incidentReview['violation_events'] ?? []) === $violationLimit, 'Authorized attempt review did not expose retained anti-cheat incidents.');
    $analytics = $firstService->getQuizAnalytics($quizId);
    quiz_assert((int)($analytics['disqualified'] ?? 0) === 1, 'Quiz analytics did not count the disqualified attempt separately.');
    quiz_assert((int)($analytics['passed'] ?? 0) === 1, 'Disqualified passing score was incorrectly counted as a pass.');
    $resultRowsAfterDisqualification = $firstService->getStudentAttempts($quizId, [], 1, 20)['attempts'] ?? [];
    $disqualifiedResult = current(array_filter($resultRowsAfterDisqualification, static fn(array $row): bool => (int)$row['id'] === $disqualifiedAttemptId));
    quiz_assert($disqualifiedResult && ($disqualifiedResult['result_rank'] ?? null) === null, 'Disqualified quiz attempt was assigned a result rank.');
    $takeQuizSource = file_get_contents(__DIR__ . '/../student_management/take_quiz.php');
    $quizClientSource = file_get_contents(__DIR__ . '/../student_management/assets/js/quiz.js');
    $examRoomSource = file_get_contents(__DIR__ . '/../student_management/views/quizzes/exam_room.php');
    quiz_assert(str_contains($quizServiceSource, 'UNIX_TIMESTAMP(LEAST(qa.end_time, q.end_time)) AS deadline_epoch')
        && str_contains($examRoomSource, 'deadlineEpochMs:')
        && str_contains($quizClientSource, 'Number(config.deadlineEpochMs)')
        && !str_contains($quizClientSource, 'new Date(config.endTime)'), 'Exam countdown no longer uses the database-derived deadline epoch end to end.');
    quiz_assert(str_contains($quizClientSource, 'const answerSaveQueues = new Map()')
        && str_contains($quizClientSource, 'previousSave.catch(() => {}).then(() => postExamAction(examEndpoint, fd))'), 'Rapid answer changes are no longer serialized per question.');
    quiz_assert(str_contains($quizClientSource, 'function waitForAnswerSaves(maxWaitMs)')
        && str_contains($quizClientSource, 'Promise.allSettled(pendingSaves)')
        && str_contains($quizClientSource, 'await waitForAnswerSaves(5000)')
        && str_contains($quizClientSource, 'saveOutcome.timedOut')
        && str_contains($quizClientSource, 'const controller = new AbortController()')
        && str_contains($quizClientSource, 'controller.abort()')
        && str_contains($quizClientSource, '.finally(() => clearTimeout(timeout))')
        && str_contains($quizClientSource, 'autoSubmitExam(true)'), 'Quiz submission no longer bounds the latest-answer drain or preserves deadline finalization.');
    quiz_assert(!str_contains($takeQuizSource, 'forced_timeout') && !str_contains($quizClientSource, 'forced_timeout'), 'Client-controlled forced timeout metadata returned to the submission path.');

    $closedQuizEnd = date('Y-m-d H:i:s', time() - 1);
    $closeQuizStmt = $conn->prepare('UPDATE quizzes SET end_time = ? WHERE id = ?');
    $closeQuizStmt->bind_param('si', $closedQuizEnd, $quizId);
    quiz_assert($closeQuizStmt->execute(), 'Could not close the quiz for answer-release verification.');
    $closeQuizStmt->close();
    $releasedReview = $firstService->getStudentAttemptReview($attemptId, $studentIdsByInstitution[$firstInstitutionId][0], $quizId);
    quiz_assert(($releasedReview['answers_released'] ?? false) === true, 'Student review did not release after the quiz ended.');
    quiz_assert(array_key_exists('user_answer', $releasedReview['questions'][0] ?? []), 'Released review did not expose the selected-answer alias.');
    quiz_assert(array_key_exists('correct_answer', $releasedReview['questions'][0] ?? []), 'Released review did not expose the correct-answer alias.');

    $historyStudentId = $studentIdsByInstitution[$firstInstitutionId][0];
    $historyMoveStmt = $conn->prepare("UPDATE students SET class_name = ?, section = 'B' WHERE id = ? AND institution_id = ?");
    $historyMoveStmt->bind_param('sii', $otherClass, $historyStudentId, $firstInstitutionId);
    quiz_assert($historyMoveStmt->execute(), 'Could not simulate a promoted/transferred student.');
    $historyMoveStmt->close();
    $portalDataAfterMove = $firstService->getStudentPortalQuizzesData($historyStudentId);
    quiz_assert(in_array($attemptId, array_map('intval', array_column($portalDataAfterMove['completed_quizzes'] ?? [], 'attempt_id')), true), 'Completed quiz history disappeared after the student placement changed.');
    $resultsAfterMove = $firstService->getStudentAttempts($quizId, [], 1, 20)['attempts'] ?? [];
    $movedAttemptResult = current(array_filter($resultsAfterMove, static fn(array $row): bool => (int)$row['id'] === $attemptId));
    quiz_assert(($movedAttemptResult['class_name'] ?? '') === $className && ($movedAttemptResult['section'] ?? '') === 'A', 'Quiz results changed to the student current placement instead of the attempt snapshot.');

    $restrictedGlobalList = $firstService->getQuizzesList([], 1, 20, [$technologyIds[1]], true)['quizzes'] ?? [];
    quiz_assert(in_array($quizId, array_map('intval', array_column($restrictedGlobalList, 'id')), true), 'Restricted quiz list did not expose a global quiz under its documented policy.');
    $restrictedGlobalRow = current(array_filter($restrictedGlobalList, static fn(array $row): bool => (int)$row['id'] === $quizId));
    quiz_assert(($restrictedGlobalRow['can_manage'] ?? true) === false, 'Restricted global quiz row advertised mutation capability.');
    quiz_assert(!$firstService->deleteAttempts([$attemptId], $quizId, [$technologyIds[1]], true), 'Restricted read-only global quiz allowed attempt reset.');
    quiz_assert($firstService->getQuizById($quizId, [$technologyIds[1]], true) !== null, 'Restricted quiz detail rejected a global quiz that the same actor could list.');
    quiz_assert($firstService->getQuizById($quizId, [], true) === null, 'Restricted quiz detail allowed an actor with no assigned technology scope.');
    quiz_assert(($firstService->getStudentAttempts($quizId, [], 1, 20, [$technologyIds[1]], true)['total'] ?? -1) === 0, 'Restricted global results exposed attempts outside the actor technology scope.');
    quiz_assert(($firstService->getQuizAnalytics($quizId, [$technologyIds[1]], true)['total_attempts'] ?? -1) === 0, 'Restricted global analytics included attempts outside the actor technology scope.');
    quiz_assert($firstService->getStudentAttemptReview($attemptId, 0, $quizId, [$technologyIds[1]], true) === null, 'Restricted global review exposed an out-of-scope student answer sheet.');

    $departmentWideQuizId = $firstService->saveQuiz(array_merge($base, [
        'subject_id' => $subjectIds[0],
        'title' => 'E2E Department Wide Quiz ' . $suffix,
        'department_id' => $departmentIds[1],
        'technology_id' => null,
    ]), $questions);
    $crossDepartmentList = $firstService->getQuizzesList([], 1, 50, [$technologyIds[1]], true)['quizzes'] ?? [];
    quiz_assert(!in_array($departmentWideQuizId, array_map('intval', array_column($crossDepartmentList, 'id')), true), 'Restricted quiz list exposed another department\'s department-wide quiz.');
    quiz_assert($firstService->getQuizById($departmentWideQuizId, [$technologyIds[1]], true) === null, 'Restricted direct lookup exposed another department\'s department-wide quiz.');
    quiz_assert($conn->query("UPDATE quizzes SET department_id = {$departmentIds[0]} WHERE id = {$departmentWideQuizId}") === true, 'Could not move the department-wide quiz into the assigned department.');
    $assignedDepartmentList = $firstService->getQuizzesList([], 1, 50, [$technologyIds[1]], true)['quizzes'] ?? [];
    quiz_assert(in_array($departmentWideQuizId, array_map('intval', array_column($assignedDepartmentList, 'id')), true), 'Restricted quiz list hid an assigned-department-wide quiz.');
    quiz_assert($firstService->getQuizById($departmentWideQuizId, [$technologyIds[1]], true) !== null, 'Restricted direct lookup hid an assigned-department-wide quiz.');

    $technologyUpdate = $conn->prepare('UPDATE quizzes SET technology_id = ? WHERE id = ?');
    $technologyUpdate->bind_param('ii', $technologyIds[0], $quizId);
    quiz_assert($technologyUpdate->execute(), 'Could not scope the quiz for preview authorization verification.');
    $technologyUpdate->close();
    $previousSession = $_SESSION ?? [];
    $_SESSION = ['user_id' => $actorUserId, 'role' => 'teacher'];
    $previewService = new PreviewService($conn, $firstInstitutionId, null);
    quiz_assert($previewService->resolvePreviewData('quiz_results', 'csv', ['quiz_id' => $quizId], 'E2E Quiz Institute') === null, 'Restricted preview accepted a direct quiz ID outside the actor technology scope.');
    $_SESSION['role'] = 'instructor';
    quiz_assert($previewService->resolvePreviewData('quiz_results', 'csv', ['quiz_id' => $quizId], 'E2E Quiz Institute') === null, 'Instructor role alias bypassed restricted quiz preview scope.');
    $_SESSION['role'] = 'teacher';
    $ownedAssignmentStmt = $conn->prepare('INSERT INTO user_technologies (user_id, technology_id) VALUES (?, ?)');
    $ownedAssignmentStmt->bind_param('ii', $actorUserId, $technologyIds[0]);
    quiz_assert($ownedAssignmentStmt->execute(), 'Could not assign the actor authorized quiz scope.');
    $ownedAssignmentStmt->close();
    $restrictedOwnedList = $firstService->getQuizzesList([], 1, 20, [$technologyIds[0]], true)['quizzes'] ?? [];
    $restrictedOwnedRow = current(array_filter($restrictedOwnedList, static fn(array $row): bool => (int)$row['id'] === $quizId));
    quiz_assert(($restrictedOwnedRow['can_manage'] ?? false) === true, 'Explicitly assigned quiz row lost mutation capability.');
    $authorizedCsvPreview = $previewService->resolvePreviewData('quiz_results', 'csv', ['quiz_id' => $quizId], 'E2E Quiz Institute');
    quiz_assert($authorizedCsvPreview !== null, 'Restricted preview rejected a quiz inside the actor technology scope.');
    quiz_assert(($authorizedCsvPreview['server_csv_download']['fields']['export'] ?? '') === 'csv', 'Quiz CSV preview did not expose the disk-backed full-download path.');
    $previewServiceSource = file_get_contents(__DIR__ . '/../includes/PreviewService.php');
    $quizListControllerSource = file_get_contents(__DIR__ . '/../student_management/quizzes.php');
    $quizEditorControllerSource = file_get_contents(__DIR__ . '/../student_management/create_quiz.php');
    $quizResultsControllerSource = file_get_contents(__DIR__ . '/../student_management/quiz_results.php');
    foreach (['teacher', 'faculty', 'instructor', 'professor', 'staff', 'hod', 'coordinator'] as $roleAlias) {
        quiz_assert(!hasInstitutionWideAcademicScopeForRole($roleAlias), "Unexpected institution-wide access for $roleAlias");
    }
    quiz_assert(str_contains($quizListControllerSource, 'hasInstitutionWideAcademicScope()')
        && str_contains($quizEditorControllerSource, 'hasInstitutionWideAcademicScope()')
        && str_contains($quizResultsControllerSource, 'hasInstitutionWideAcademicScope()')
        && str_contains($previewServiceSource, '!hasInstitutionWideAcademicScopeForRole('), 'A recognized teaching-role alias bypasses quiz technology scoping in a controller or export path.');
    quiz_assert(str_contains($previewServiceSource, 'QUIZ_PDF_PREVIEW_LIMIT = 2000') && str_contains($previewServiceSource, 'QUIZ_CSV_PREVIEW_LIMIT = 5000'), 'Quiz preview safety ceilings are missing.');
    $quizResultsControllerSource = (string)file_get_contents(__DIR__ . '/../student_management/quiz_results.php');
    quiz_assert(str_contains($previewServiceSource, 'MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT')
        && str_contains($quizResultsControllerSource, 'MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT'), 'Multi-batch quiz exports are not pinned to a consistent database snapshot.');
    $previewAuditCount = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$firstInstitutionId} AND action_code = 'QUIZ_RESULTS_EXPORTED' AND target_id = '{$quizId}'")->fetch_row()[0];
    quiz_assert($previewAuditCount > 0, 'Unified quiz preview did not record QUIZ_RESULTS_EXPORTED.');
    $rejectingPreview = new PreviewService($conn, $firstInstitutionId, null, null, new RejectingQuizAuditWriter());
    try {
        $rejectingPreview->resolvePreviewData('quiz_results', 'pdf', ['quiz_id' => $quizId], 'E2E Quiz Institute');
        throw new RuntimeException('Quiz preview was released despite a failed export audit write.');
    } catch (RuntimeException $e) {
        quiz_assert($e->getMessage() === 'Quiz results export could not be audited.', 'Unexpected failed-audit preview response: ' . $e->getMessage());
    }
    $_SESSION = $previousSession;

    $sessionName = 'E2E Quiz Session ' . $suffix;
    $sessionStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (?, ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 YEAR), 0)");
    $sessionStmt->bind_param('iss', $firstInstitutionId, $sessionName, $sessionName);
    quiz_assert($sessionStmt->execute(), 'Could not create canonical admission session fixture.');
    $canonicalSessionId = (int)$sessionStmt->insert_id;
    $sessionIds[] = $canonicalSessionId;
    $sessionStmt->close();
    $canonicalStudentRoll = 'E2E_QZ_CAN_STU_' . $suffix;
    $canonicalStudentName = 'E2E Quiz Canonical Admission Student ' . $suffix;
    $canonicalStudentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, department_id, technology_id, roll_no, name, class_name, section, status) VALUES (?, 0, ?, ?, ?, ?, ?, 'B', 'active')");
    $canonicalStudentStmt->bind_param('iiisss', $firstInstitutionId, $departmentIds[1], $technologyIds[1], $canonicalStudentRoll, $canonicalStudentName, $otherClass);
    quiz_assert($canonicalStudentStmt->execute(), 'Could not create stale student projection fixture.');
    $canonicalStudentId = (int)$canonicalStudentStmt->insert_id;
    $studentIdsByInstitution[$firstInstitutionId][] = $canonicalStudentId;
    $canonicalStudentStmt->close();
    $canonicalAdmissionRoll = 'E2E_QZ_CAN_ADM_' . $suffix;
    $canonicalImportKey = 'E2E_TEST_QUIZ_CANONICAL_' . $suffix;
    $canonicalClassId = (int)$academicClassIds[0];
    $canonicalAdmissionStmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, academic_class_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'active', CURDATE(), ?)");
    $canonicalAdmissionStmt->bind_param('iisiiiiss', $firstInstitutionId, $canonicalStudentId, $canonicalAdmissionRoll, $canonicalSessionId, $departmentIds[0], $technologyIds[0], $canonicalClassId, $className, $canonicalImportKey);
    quiz_assert($canonicalAdmissionStmt->execute(), 'Could not create canonical active admission fixture.');
    $admissionIds[] = (int)$canonicalAdmissionStmt->insert_id;
    $canonicalAdmissionStmt->close();
    $canonicalSessionService = new QuizService($conn, $firstInstitutionId, $canonicalSessionId, $actorUserId);
    $shadowAdmissionRoll = 'E2E_QZ_SHADOW_' . $suffix;
    $shadowImportKey = 'E2E_TEST_QUIZ_SHADOW_' . $suffix;
    $shadowAdmissionStmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, academic_class_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'B', 'regular', 'Morning', 'active', CURDATE(), ?)");
    $shadowAdmissionStmt->bind_param('iisiiiiss', $firstInstitutionId, $canonicalStudentId, $shadowAdmissionRoll, $canonicalSessionId, $departmentIds[0], $technologyIds[0], $canonicalClassId, $className, $shadowImportKey);
    try {
        $overlapInserted = $shadowAdmissionStmt->execute();
    } catch (mysqli_sql_exception $e) {
        if (!in_array($e->getCode(), [1062, 1644], true)) throw $e;
        $overlapInserted = false;
    }
    if (!$overlapInserted) {
        quiz_assert(($shadowAdmissionStmt->errno === 1062 && str_contains($shadowAdmissionStmt->error, 'uq_sa_one_active_student'))
            || ($shadowAdmissionStmt->errno === 1644 && $shadowAdmissionStmt->error === 'Student already has an active admission'),
            'Expected the active admission uniqueness constraint to reject the overlap.');
        $shadowAdmissionStmt->close();
    } else {
        // Legacy schemas may still permit overlapping admissions.
        $shadowAdmissionId = (int)$shadowAdmissionStmt->insert_id;
        $admissionIds[] = $shadowAdmissionId;
        $shadowAdmissionStmt->close();
        $canonicalPreview = $canonicalSessionService->getAudiencePreview([
            'class_name' => $className,
            'section' => 'A',
            'session_id' => $canonicalSessionId,
            'department_id' => $departmentIds[0],
            'technology_id' => $technologyIds[0],
        ]);
        quiz_assert(($canonicalPreview['success'] ?? true) === false, 'Audience preview counted an older active admission instead of the canonical latest admission.');
        $shadowSections = $canonicalSessionService->getClassSections();
        quiz_assert(!(bool)array_filter($shadowSections, static fn(array $row): bool => ($row['class_name'] ?? '') === $className
            && ($row['section'] ?? '') === 'A'
            && (int)($row['technology_id'] ?? 0) === $technologyIds[0]), 'Class/section selector exposed an older non-canonical active admission.');
        quiz_assert($conn->query("DELETE FROM student_admissions WHERE id = {$shadowAdmissionId} AND institution_id = {$firstInstitutionId}") === true, 'Could not remove overlapping active-admission fixture.');
    }
    $canonicalSections = $canonicalSessionService->getClassSections();
    quiz_assert((bool)array_filter($canonicalSections, static fn(array $row): bool => ($row['class_name'] ?? '') === $className
        && ($row['section'] ?? '') === 'A'
        && (int)($row['technology_id'] ?? 0) === $technologyIds[0]), 'Quiz class/section helper ignored the canonical active admission.');

    $schemeName = 'E2E Quiz Grade Scheme ' . $suffix;
    $schemeStmt = $conn->prepare("INSERT INTO grading_schemes (institution_id, name, status, created_by) VALUES (?, ?, 'Active', ?)");
    $schemeStmt->bind_param('isi', $firstInstitutionId, $schemeName, $actorUserId);
    quiz_assert($schemeStmt->execute(), 'Could not create quiz grade scheme fixture.');
    $schemeId = (int)$schemeStmt->insert_id;
    $schemeStmt->close();
    $categoryStmt = $conn->prepare("INSERT INTO grading_categories (scheme_id, name, weight_percentage, aggregation_method) VALUES (?, 'Quizzes', 100, 'Marks-Weighted Average')");
    $categoryStmt->bind_param('i', $schemeId);
    quiz_assert($categoryStmt->execute(), 'Could not create quiz grade category fixture.');
    $categoryId = (int)$categoryStmt->insert_id;
    $categoryStmt->close();

    $canonicalAdmissionQuizId = $firstService->saveQuiz(array_merge($base, [
        'subject_id' => $subjectIds[0],
        'title' => 'E2E Canonical Admission Quiz ' . $suffix,
        'session_id' => $canonicalSessionId,
        'department_id' => $departmentIds[0],
        'technology_id' => $technologyIds[0],
    ]), $questions);
    $inactiveAdmissionQuizId = $firstService->saveQuiz(array_merge($base, [
        'subject_id' => $subjectIds[0],
        'title' => 'E2E Inactive Admission Quiz ' . $suffix,
        'session_id' => $canonicalSessionId,
        'department_id' => $departmentIds[0],
        'technology_id' => $technologyIds[0],
    ]), $questions);
    quiz_assert($canonicalSessionService->saveQuiz(array_merge($base, [
        'subject_id' => $subjectIds[0],
        'title' => 'E2E Canonical Admission Quiz ' . $suffix,
        'session_id' => $canonicalSessionId,
        'department_id' => $departmentIds[0],
        'technology_id' => $technologyIds[0],
    ]), $questions, $canonicalAdmissionQuizId) === $canonicalAdmissionQuizId, 'Grade-bearing quiz could not be updated.');
    $canonicalNotificationCount = (int)$conn->query("SELECT COUNT(*) FROM student_notifications WHERE institution_id = {$firstInstitutionId} AND student_id = {$canonicalStudentId} AND source_type = 'quiz' AND source_id = {$canonicalAdmissionQuizId}")->fetch_row()[0];
    quiz_assert($canonicalNotificationCount === 1, 'Canonical active-admission student did not receive the quiz notification.');
    $canonicalWindowStmt = $conn->prepare('UPDATE quizzes SET start_time = DATE_SUB(NOW(), INTERVAL 1 MINUTE), end_time = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?');
    $canonicalWindowStmt->bind_param('i', $canonicalAdmissionQuizId);
    quiz_assert($canonicalWindowStmt->execute(), 'Could not open canonical admission quiz fixture.');
    $canonicalWindowStmt->close();
    $canonicalPortal = $firstService->getStudentPortalQuizzesData($canonicalStudentId);
    quiz_assert(in_array($canonicalAdmissionQuizId, array_map('intval', array_column($canonicalPortal['available_quizzes'] ?? [], 'id')), true), 'Portal targeting ignored the canonical active admission.');
    $overviewService = new StudentPortalService($conn, $firstInstitutionId, $canonicalSessionId, $canonicalStudentId);
    $canonicalOverview = $overviewService->getStudentOverviewData($canonicalStudentId, [
        'class_name' => $otherClass,
        'section' => 'B',
        'session_id' => 0,
        'department_id' => $departmentIds[1],
        'technology_id' => $technologyIds[1],
    ]);
    quiz_assert(in_array($canonicalAdmissionQuizId, array_map('intval', array_column($canonicalOverview['upcoming_quizzes'] ?? [], 'id')), true), 'Student overview quiz card ignored the canonical active admission.');
    $canonicalStart = $firstService->startOrResumeAttempt($canonicalAdmissionQuizId, $canonicalStudentId);
    quiz_assert(($canonicalStart['status'] ?? '') === 'ongoing', 'Canonical active-admission student could not start the assigned quiz.');
    quiz_assert((int)($canonicalStart['attempt']['deadline_epoch'] ?? 0) > time(), 'Quiz attempt did not return its authoritative database deadline epoch.');
    $canonicalAttemptId = (int)($canonicalStart['attempt']['id'] ?? 0);
    $canonicalSnapshot = $conn->query("SELECT roll_no_snapshot, class_name_snapshot, section_snapshot, session_id_snapshot, department_id_snapshot, technology_id_snapshot FROM quiz_attempts WHERE id = {$canonicalAttemptId}")->fetch_assoc();
    quiz_assert(($canonicalSnapshot['roll_no_snapshot'] ?? '') === $canonicalAdmissionRoll
        && ($canonicalSnapshot['class_name_snapshot'] ?? '') === $className
        && ($canonicalSnapshot['section_snapshot'] ?? '') === 'A'
        && (int)($canonicalSnapshot['session_id_snapshot'] ?? 0) === $canonicalSessionId
        && (int)($canonicalSnapshot['department_id_snapshot'] ?? 0) === $departmentIds[0]
        && (int)($canonicalSnapshot['technology_id_snapshot'] ?? 0) === $technologyIds[0], 'Attempt snapshot did not use canonical active-admission placement.');

    $gradeQuizData = array_merge($base, [
        'subject_id' => $subjectIds[0],
        'title' => 'E2E Grade-bearing Quiz ' . $suffix,
        'department_id' => $departmentIds[0],
        'technology_id' => $technologyIds[0],
    ]);
    $gradeMappedQuizId = $canonicalSessionService->saveQuiz($gradeQuizData, $questions);
    $automaticEvent = $conn->query("SELECT ae.id, ae.category_id, ae.academic_session_id, ae.subject_id, ae.max_marks, ae.source_type, ae.source_id
        FROM quizzes q JOIN assessment_events ae ON ae.id = q.assessment_event_id
        WHERE q.id = {$gradeMappedQuizId}")->fetch_assoc();
    quiz_assert($automaticEvent
        && (int)$automaticEvent['category_id'] === $categoryId
        && (int)$automaticEvent['academic_session_id'] === $canonicalSessionId
        && (int)$automaticEvent['subject_id'] === $subjectIds[0]
        && (float)$automaticEvent['max_marks'] === 1.0
        && ($automaticEvent['source_type'] ?? '') === 'quiz'
        && (int)$automaticEvent['source_id'] === $gradeMappedQuizId,
        'Quiz publishing did not create its automatic grading record.');
    $wrongMarksQuestions = $questions;
    $wrongMarksQuestions[0]['marks'] = 2;
    $autoMarksQuizId = $canonicalSessionService->saveQuiz(array_merge($gradeQuizData, ['title' => 'E2E Auto Marks Quiz ' . $suffix]), $wrongMarksQuestions);
    quiz_assert((float)$conn->query("SELECT ae.max_marks FROM quizzes q JOIN assessment_events ae ON ae.id = q.assessment_event_id WHERE q.id = {$autoMarksQuizId}")->fetch_row()[0] === 2.0,
        'Automatic quiz grading record did not use the quiz total marks.');
    quiz_assert($conn->query("UPDATE quizzes SET start_time = DATE_SUB(NOW(), INTERVAL 1 MINUTE), end_time = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = {$gradeMappedQuizId}") === true, 'Could not open grade-bearing quiz fixture.');
    $gradeStart = $canonicalSessionService->startOrResumeAttempt($gradeMappedQuizId, $canonicalStudentId);
    $gradeAttemptId = (int)($gradeStart['attempt']['id'] ?? 0);
    $gradeQuestionId = (int)$conn->query("SELECT id FROM quiz_questions WHERE quiz_id = {$gradeMappedQuizId} LIMIT 1")->fetch_row()[0];
    quiz_assert($gradeAttemptId > 0 && ($canonicalSessionService->saveQuestionAnswer($gradeAttemptId, $canonicalStudentId, $gradeQuestionId, 'A')['status'] ?? '') === 'success', 'Could not answer grade-bearing quiz fixture.');
    quiz_assert(($canonicalSessionService->submitQuizAttempt($gradeAttemptId, $canonicalStudentId)['status'] ?? '') === 'success', 'Could not submit grade-bearing quiz fixture.');
    $gradeMetrics = GradingEngine::computeAcademicMetrics($conn, $canonicalStudentId, $firstInstitutionId, $canonicalSessionId);
    quiz_assert((float)($gradeMetrics['academic_average'] ?? 0) === 100.0 && (float)($gradeMetrics['assessment_coverage'] ?? 0) === 100.0, 'Completed mapped quiz score did not publish to the canonical academic grade.');
    $inactiveWindowStmt = $conn->prepare('UPDATE quizzes SET start_time = DATE_SUB(NOW(), INTERVAL 1 MINUTE), end_time = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?');
    $inactiveWindowStmt->bind_param('i', $inactiveAdmissionQuizId);
    quiz_assert($inactiveWindowStmt->execute(), 'Could not open inactive-admission quiz fixture.');
    $inactiveWindowStmt->close();
    quiz_assert($conn->query("UPDATE student_admissions SET status = 'completed' WHERE id = " . (int)$admissionIds[0]) === true, 'Could not close the canonical admission fixture.');
    $portalAfterAdmissionClosed = $firstService->getStudentPortalQuizzesData($canonicalStudentId);
    quiz_assert(in_array($canonicalAttemptId, array_map('intval', array_column($portalAfterAdmissionClosed['available_quizzes'] ?? [], 'attempt_id')), true), 'Owned attempt disappeared after its active admission closed.');
    quiz_assert(!in_array($inactiveAdmissionQuizId, array_map('intval', array_column($portalAfterAdmissionClosed['available_quizzes'] ?? [], 'id')), true), 'Student with admission history fell back to stale profile placement after the active admission closed.');
    quiz_assert(($firstService->startOrResumeAttempt($inactiveAdmissionQuizId, $canonicalStudentId)['status'] ?? '') === 'error', 'Student without an active admission started a new quiz through stale profile fallback.');
    quiz_assert(($firstService->startOrResumeAttempt($canonicalAdmissionQuizId, $canonicalStudentId)['status'] ?? '') === 'ongoing', 'Owned attempt could not resume after its active admission closed.');
    quiz_assert(str_contains($quizServiceSource, '(NOW() >= LEAST(qa.end_time, q.end_time)) AS server_expired'), 'Attempt mutation no longer uses the database clock for expiry.');
    quiz_assert(str_contains($quizServiceSource, 'INTERVAL q.duration_minutes MINUTE')
        && str_contains($quizServiceSource, 'NOW() >= q.start_time AND NOW() < q.end_time')
        && str_contains($quizServiceSource, '(SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = q.id) > 0')
        && str_contains($quizServiceSource, '(SELECT COALESCE(SUM(qq.marks), 0) FROM quiz_questions qq WHERE qq.quiz_id = q.id) = q.total_marks'), 'Atomic attempt creation no longer revalidates the current schedule, duration, and question integrity.');
    quiz_assert(substr_count($gradingEngineSource, "qa.status = 'completed'") >= 3
        && substr_count($gradingEngineSource, "COALESCE(qa.completion_reason, 'manual') <> 'disqualified'") >= 3
        && substr_count($gradingEngineSource, 'ae.academic_session_id = ') >= 3,
        'Grading engine no longer excludes ongoing/disqualified quiz attempts or scopes linked quiz marks to the requested academic session.');
    quiz_assert(str_contains($dashboardServiceSource, "WHEN qa.status = 'completed' AND COALESCE(qa.completion_reason, 'manual') <> 'disqualified'")
        && str_contains($dashboardServiceSource, 'qa.submit_time as ts')
        && str_contains($dashboardServiceSource, "COALESCE(NULLIF(qa.student_name_snapshot, ''), s.name, 'Deleted Student')")
        && str_contains($dashboardServiceSource, 'COALESCE(qa.session_id_snapshot, s.session_id)'),
        'Dashboard quiz reporting no longer preserves eligible averages, actual submission time, or retained attempt snapshots.');

    $deleteSnapshotStudent = $conn->prepare('DELETE FROM students WHERE id = ? AND institution_id = ?');
    $deleteSnapshotStudent->bind_param('ii', $secondStudentId, $firstInstitutionId);
    quiz_assert($deleteSnapshotStudent->execute() && $deleteSnapshotStudent->affected_rows === 1, 'Could not delete the snapshot-retention test student.');
    $deleteSnapshotStudent->close();
    $retainedAttempt = $conn->query("SELECT student_id, student_name_snapshot, roll_no_snapshot, class_name_snapshot FROM quiz_attempts WHERE id = {$disqualifiedAttemptId}")->fetch_assoc();
    quiz_assert($retainedAttempt && $retainedAttempt['student_id'] === null, 'Student deletion did not anonymize the live quiz-attempt reference.');
    quiz_assert(($retainedAttempt['student_name_snapshot'] ?? '') !== '' && ($retainedAttempt['roll_no_snapshot'] ?? '') !== '', 'Student deletion erased retained quiz-attempt identity evidence.');
    $retainedResults = $firstService->getStudentAttempts($quizId, [], 1, 20)['attempts'] ?? [];
    $retainedResult = current(array_filter($retainedResults, static fn(array $row): bool => (int)$row['id'] === $disqualifiedAttemptId));
    quiz_assert($retainedResult && ($retainedResult['student_name'] ?? '') === $retainedAttempt['student_name_snapshot'], 'Admin results lost the retained attempt after student deletion.');
    $retainedIncidentStudent = $conn->query("SELECT student_id FROM quiz_violation_events WHERE institution_id = {$firstInstitutionId} AND attempt_id = {$disqualifiedAttemptId} LIMIT 1")->fetch_assoc();
    quiz_assert($retainedIncidentStudent && $retainedIncidentStudent['student_id'] === null, 'Student deletion did not anonymize retained anti-cheat evidence.');

    $invalidStart = date('Y-m-d H:i:s', time() - 60);
    $invalidEnd = date('Y-m-d H:i:s', time() + 3600);
    $invalidateQuizStmt = $conn->prepare('UPDATE quizzes SET start_time = ?, end_time = ? WHERE id = ?');
    $invalidateQuizStmt->bind_param('ssi', $invalidStart, $invalidEnd, $boundaryQuizId);
    quiz_assert($invalidateQuizStmt->execute(), 'Could not open the malformed quiz fixture.');
    $invalidateQuizStmt->close();
    quiz_assert($conn->query("DELETE FROM quiz_questions WHERE quiz_id = {$boundaryQuizId}") === true, 'Could not create the malformed quiz fixture.');
    $integrityHeldQuiz = $firstService->getQuizById($boundaryQuizId);
    quiz_assert(($integrityHeldQuiz['structure_valid'] ?? true) === false, 'Malformed quiz was not identified by the structure integrity check.');
    $integrityHeldPortal = $firstService->getStudentPortalQuizzesData($crossDepartmentStudentId);
    quiz_assert(!in_array($boundaryQuizId, array_map('intval', array_column($integrityHeldPortal['available_quizzes'] ?? [], 'id')), true), 'Malformed quiz remained advertised as available to a student without an owned attempt.');
    $integrityHeldStart = $firstService->startOrResumeAttempt($boundaryQuizId, $crossDepartmentStudentId);
    quiz_assert(($integrityHeldStart['status'] ?? '') === 'error' && str_contains((string)($integrityHeldStart['message'] ?? ''), 'integrity hold'), 'Malformed quiz was allowed to start a new attempt.');
    quiz_assert(!$rejectingService->deleteAttempts([$attemptId], $quizId), 'Attempt reset did not fail closed when its audit write failed.');
    $rolledBackReset = (int)$conn->query("SELECT COUNT(*) FROM quiz_attempts WHERE id = {$attemptId}")->fetch_row()[0];
    quiz_assert($rolledBackReset === 1, 'Failed reset audit deleted the attempt record.');
    quiz_assert($firstService->deleteAttempts([$disqualifiedAttemptId], $quizId), 'Authorized attempt reset failed.');
    $retainedIncidentAttempt = $conn->query("SELECT attempt_id FROM quiz_violation_events WHERE institution_id = {$firstInstitutionId} AND quiz_id = {$quizId} LIMIT 1")->fetch_assoc();
    quiz_assert($retainedIncidentAttempt && $retainedIncidentAttempt['attempt_id'] === null, 'Attempt reset erased or retained a live anti-cheat attempt reference.');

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
    foreach ($admissionIds as $admissionId) {
        $stmt = $conn->prepare('DELETE FROM student_admissions WHERE id = ?');
        $stmt->bind_param('i', $admissionId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare("DELETE FROM students WHERE institution_id = ? AND roll_no LIKE 'E2E_QZ_%'");
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
    foreach (array_filter([$quizId, $boundaryQuizId, $restrictedDeleteQuizId, $departmentWideQuizId, $quizEndExpiryQuizId, $canonicalAdmissionQuizId, $inactiveAdmissionQuizId, $gradeMappedQuizId, $autoMarksQuizId ?? 0]) as $cleanupQuizId) {
        $stmt = $conn->prepare('DELETE FROM quizzes WHERE id = ?');
        $stmt->bind_param('i', $cleanupQuizId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($subjectIds as $subjectId) {
        $stmt = $conn->prepare('DELETE FROM subjects WHERE id = ?');
        $stmt->bind_param('i', $subjectId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($technologyIds as $technologyId) {
        $stmt = $conn->prepare('DELETE FROM technologies WHERE id = ?');
        $stmt->bind_param('i', $technologyId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($departmentIds as $departmentId) {
        $stmt = $conn->prepare('DELETE FROM departments WHERE id = ?');
        $stmt->bind_param('i', $departmentId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($academicClassIds as $academicClassId) {
        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE id = ?');
        $stmt->bind_param('i', $academicClassId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($sessionIds as $sessionId) {
        $stmt = $conn->prepare('DELETE FROM academic_sessions WHERE id = ?');
        $stmt->bind_param('i', $sessionId);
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
