<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/HomeworkService.php';
require_once __DIR__ . '/../includes/QuizService.php';
require_once __DIR__ . '/../includes/StudentCredentialService.php';
require_once __DIR__ . '/../includes/MessagingQueueService.php';
require_once __DIR__ . '/../includes/Mail/MailSuppression.php';
require_once __DIR__ . '/../includes/GradingSetupService.php';
require_once __DIR__ . '/../includes/StudentLocationService.php';
require_once __DIR__ . '/../includes/AuditEventService.php';

date_default_timezone_set('Asia/Karachi');

function testAuditExpect(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: {$message}");
    }
    echo "  [PASS] {$message}\n";
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIdA = 0;
$institutionIdB = 0;
$actorUserId = 0;
$studentId = 0;
$studentUserId = 0;
$sessionId = 0;
$classId = 0;
$sectionId = 0;
$subjectId = 0;
$exitCode = 0;

echo "=== Running Student & Messaging & Mutation Service Audit Verification Suite ===\n";

try {
    // 1. Setup isolated tenants
    $instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $nameA = "DEV_TEST Student Audit A {$suffix}";
    $emailA = "student_audit_a_{$suffix}@example.invalid";
    $instStmt->bind_param('ss', $nameA, $emailA);
    $instStmt->execute();
    $institutionIdA = (int)$instStmt->insert_id;

    $nameB = "DEV_TEST Student Audit B {$suffix}";
    $emailB = "student_audit_b_{$suffix}@example.invalid";
    $instStmt->bind_param('ss', $nameB, $emailB);
    $instStmt->execute();
    $institutionIdB = (int)$instStmt->insert_id;
    $instStmt->close();

    // Setup Admin user
    $uStmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role) VALUES (?, ?, ?, 'hash', 'admin')");
    $uName = "audit_admin_{$suffix}";
    $uEmail = "audit_admin_{$suffix}@example.invalid";
    $uStmt->bind_param('iss', $institutionIdA, $uName, $uEmail);
    $uStmt->execute();
    $actorUserId = (int)$uStmt->insert_id;
    $uStmt->close();

    // Setup Session
    $sessName = "Session {$suffix}";
    $sStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $sStmt->bind_param('iss', $institutionIdA, $sessName, $sessName);
    $sStmt->execute();
    $sessionId = (int)$sStmt->insert_id;
    $sStmt->close();

    // Setup Class & Section
    $className = "Grade 9 {$suffix}";
    $cStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1)");
    $cStmt->bind_param('is', $institutionIdA, $className);
    $cStmt->execute();
    $classId = (int)$cStmt->insert_id;
    $cStmt->close();

    $secStmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, 'A', 1)");
    $secStmt->bind_param('is', $institutionIdA, $className);
    $secStmt->execute();
    $sectionId = (int)$secStmt->insert_id;
    $secStmt->close();

    // Setup Subject
    $subjName = "Math {$suffix}";
    $subjCode = "MTH_{$suffix}";
    $subStmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, code, academic_class_id, class_name, section, is_archived) VALUES (?, ?, ?, ?, ?, 'A', 0)");
    $subStmt->bind_param('issis', $institutionIdA, $subjName, $subjCode, $classId, $className);
    $subStmt->execute();
    $subjectId = (int)$subStmt->insert_id;
    $subStmt->close();

    // Setup Student user and profile
    $stdRoll = "ROLL_{$suffix}";
    $stdEmail = "student_{$suffix}@example.invalid";
    $stdUserStmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role) VALUES (?, ?, ?, 'student_hash', 'student')");
    $stdUserStmt->bind_param('iss', $institutionIdA, $stdRoll, $stdEmail);
    $stdUserStmt->execute();
    $studentUserId = (int)$stdUserStmt->insert_id;
    $stdUserStmt->close();

    $stdStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, name, roll_no, email, class_name, section, status) VALUES (?, ?, 'Test Student', ?, ?, ?, 'A', 'active')");
    $stdStmt->bind_param('iisss', $institutionIdA, $sessionId, $stdRoll, $stdEmail, $className);
    $stdStmt->execute();
    $studentId = (int)$stdStmt->insert_id;
    $stdStmt->close();

    // -------------------------------------------------------------
    // GROUP 1: HomeworkService Audit Events
    // -------------------------------------------------------------
    echo "\n--- Group 1: HomeworkService Lifecycle & Student Submission ---\n";
    $hwService = new HomeworkService($conn, $institutionIdA, $sessionId, $actorUserId);

    // 1.1 Add Homework -> HOMEWORK_CREATED
    $dueTomorrow = date('Y-m-d', strtotime('+1 day'));
    $addRes = $hwService->addHomework([
        'class_name' => $className,
        'section' => 'A',
        'subject_id' => $subjectId,
        'title' => 'Algebra Homework ' . $suffix,
        'description' => 'Complete exercises 1 to 5',
        'due_date' => $dueTomorrow,
    ]);
    testAuditExpect($addRes['success'] === true, 'Homework assignment created successfully');
    $hwId = (int)$addRes['id'];

    $auditRow = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'HOMEWORK_CREATED' AND target_id = '{$hwId}'")->fetch_assoc();
    testAuditExpect($auditRow !== null, 'HOMEWORK_CREATED audit event recorded');
    testAuditExpect((int)$auditRow['actor_user_id'] === $actorUserId, 'HOMEWORK_CREATED has correct actor user ID');
    testAuditExpect($auditRow['actor_category'] === 'admin', 'HOMEWORK_CREATED actor_category is admin');
    testAuditExpect($auditRow['module'] === 'homework', 'HOMEWORK_CREATED module is homework');

    // 1.2 Update Homework -> HOMEWORK_UPDATED
    $updRes = $hwService->updateHomework($hwId, [
        'class_name' => $className,
        'section' => 'A',
        'subject_id' => $subjectId,
        'title' => 'Algebra Homework Updated ' . $suffix,
        'description' => 'Complete exercises 1 to 10',
        'due_date' => $dueTomorrow,
    ]);
    testAuditExpect($updRes['success'] === true, 'Homework assignment updated successfully');
    $auditRow = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'HOMEWORK_UPDATED' AND target_id = '{$hwId}'")->fetch_assoc();
    testAuditExpect($auditRow !== null, 'HOMEWORK_UPDATED audit event recorded');

    // 1.3 Student Submits Assignment -> HOMEWORK_SUBMITTED (actor_category = student)
    $subRes = $hwService->submitStudentAssignment($studentId, $institutionIdA, $hwId, 'https://example.com/work', 'Done', null);
    testAuditExpect($subRes['success'] === true, 'Student submitted assignment successfully');

    $subAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'HOMEWORK_SUBMITTED' AND target_id = '{$hwId}'")->fetch_assoc();
    testAuditExpect($subAudit !== null, 'HOMEWORK_SUBMITTED audit event recorded');
    testAuditExpect($subAudit['actor_category'] === 'student', 'HOMEWORK_SUBMITTED actor_category is student');
    testAuditExpect((int)$subAudit['actor_student_id'] === $studentId, 'HOMEWORK_SUBMITTED has actor_student_id');
    testAuditExpect($subAudit['retention_class'] === 'student_activity', 'HOMEWORK_SUBMITTED retention_class is student_activity');

    // 1.4 Grade Submission -> HOMEWORK_SUBMISSION_GRADED
    $subRow = $conn->query("SELECT id FROM homework_submissions WHERE homework_id = {$hwId} AND student_id = {$studentId}")->fetch_assoc();
    $submissionId = (int)$subRow['id'];

    $gradeRes = $hwService->updateSubmissionGrade($submissionId, $hwId, 'graded', '95', 'Well done');
    testAuditExpect($gradeRes['success'] === true, 'Homework submission graded successfully');

    $gradeAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'HOMEWORK_SUBMISSION_GRADED' AND target_id = '{$submissionId}'")->fetch_assoc();
    testAuditExpect($gradeAudit !== null, 'HOMEWORK_SUBMISSION_GRADED audit event recorded');
    testAuditExpect((int)$gradeAudit['actor_user_id'] === $actorUserId, 'HOMEWORK_SUBMISSION_GRADED actor is teacher/admin');

    // 1.5 Bulk Grade Submissions -> HOMEWORK_SUBMISSION_GRADED
    $bulkRes = $hwService->bulkUpdateSubmissions($hwId, [$studentId], 'graded', '90', 'Bulk feedback');
    testAuditExpect($bulkRes['success'] === true, 'Bulk grade submissions updated successfully');

    // 1.6 Delete Homework -> HOMEWORK_DELETED
    $delRes = $hwService->deleteHomework($hwId);
    testAuditExpect($delRes['success'] === true, 'Homework deleted successfully');

    $delAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'HOMEWORK_DELETED' AND target_id = '{$hwId}'")->fetch_assoc();
    testAuditExpect($delAudit !== null, 'HOMEWORK_DELETED audit event recorded');
    testAuditExpect($delAudit['severity'] === 'notice', 'HOMEWORK_DELETED severity is notice');

    // -------------------------------------------------------------
    // GROUP 2: QuizService Audit Events & Student Exam Attempt
    // -------------------------------------------------------------
    echo "\n--- Group 2: QuizService Lifecycle & Student Exam Attempt ---\n";
    $quizService = new QuizService($conn, $institutionIdA, $sessionId, $actorUserId);

    $startTime = date('Y-m-d H:i:s', strtotime('+10 minutes'));
    $endTime = date('Y-m-d H:i:s', strtotime('+1 day'));
    $questions = [
        [
            'question_text' => 'What is 2+2?',
            'option_a' => '3',
            'option_b' => '4',
            'option_c' => '5',
            'option_d' => '6',
            'correct_option' => 'B',
            'marks' => 5,
        ],
    ];

    // 2.1 Save Quiz -> QUIZ_CREATED
    $quizId = $quizService->saveQuiz([
        'class_name' => $className,
        'section' => 'A',
        'subject_id' => $subjectId,
        'title' => 'Math Quiz ' . $suffix,
        'description' => 'Basics',
        'start_time' => $startTime,
        'end_time' => $endTime,
        'duration_minutes' => 30,
        'passing_percentage' => 50,
    ], $questions);
    testAuditExpect($quizId > 0, 'Quiz created successfully');

    $quizAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'QUIZ_CREATED' AND target_id = '{$quizId}'")->fetch_assoc();
    testAuditExpect($quizAudit !== null, 'QUIZ_CREATED audit event recorded');
    testAuditExpect((int)$quizAudit['actor_user_id'] === $actorUserId, 'QUIZ_CREATED actor user ID matches');
    testAuditExpect($quizAudit['module'] === 'quiz', 'QUIZ_CREATED module is quiz');

    // 2.2 Update Quiz -> QUIZ_UPDATED
    $updatedQuizId = $quizService->saveQuiz([
        'class_name' => $className,
        'section' => 'A',
        'subject_id' => $subjectId,
        'title' => 'Math Quiz Updated ' . $suffix,
        'description' => 'Basics revised',
        'start_time' => $startTime,
        'end_time' => $endTime,
        'duration_minutes' => 45,
        'passing_percentage' => 60,
    ], $questions, $quizId);
    testAuditExpect($updatedQuizId === $quizId, 'Quiz updated successfully');

    $quizUpdAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'QUIZ_UPDATED' AND target_id = '{$quizId}'")->fetch_assoc();
    testAuditExpect($quizUpdAudit !== null, 'QUIZ_UPDATED audit event recorded');

    // Make quiz start_time now so student can start
    $conn->query("UPDATE quizzes SET start_time = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE id = {$quizId}");

    // 2.3 Student starts attempt -> QUIZ_ATTEMPT_STARTED (actor_category = student)
    $attemptRes = $quizService->startOrResumeAttempt($quizId, $studentId);
    testAuditExpect($attemptRes['status'] === 'ongoing', 'Student started quiz attempt');
    $attemptId = (int)$attemptRes['attempt']['id'];

    $startAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'QUIZ_ATTEMPT_STARTED' AND target_id = '{$attemptId}'")->fetch_assoc();
    testAuditExpect($startAudit !== null, 'QUIZ_ATTEMPT_STARTED audit event recorded');
    testAuditExpect($startAudit['actor_category'] === 'student', 'QUIZ_ATTEMPT_STARTED actor_category is student');
    testAuditExpect((int)$startAudit['actor_student_id'] === $studentId, 'QUIZ_ATTEMPT_STARTED has actor_student_id');

    // 2.4 Student submits attempt -> QUIZ_ATTEMPT_SUBMITTED (actor_category = student)
    $submitAttemptRes = $quizService->submitQuizAttempt($attemptId, $studentId);
    testAuditExpect($submitAttemptRes['status'] === 'success', 'Student submitted quiz attempt');
    testAuditExpect(($submitAttemptRes['completion_reason'] ?? '') === 'manual', 'Manual quiz submission retained its server-derived completion reason');

    $submitAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'QUIZ_ATTEMPT_SUBMITTED' AND target_id = '{$attemptId}'")->fetch_assoc();
    testAuditExpect($submitAudit !== null, 'QUIZ_ATTEMPT_SUBMITTED audit event recorded');
    testAuditExpect($submitAudit['actor_category'] === 'student', 'QUIZ_ATTEMPT_SUBMITTED actor_category is student');
    testAuditExpect((int)$submitAudit['actor_student_id'] === $studentId, 'QUIZ_ATTEMPT_SUBMITTED has actor_student_id');

    // 2.5 Reset attempts -> QUIZ_ATTEMPTS_RESET
    $resetRes = $quizService->deleteAttempts([$attemptId], $quizId);
    testAuditExpect($resetRes === true, 'Quiz attempt reset successfully');

    $resetAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'QUIZ_ATTEMPTS_RESET' AND target_id = '{$quizId}'")->fetch_assoc();
    testAuditExpect($resetAudit !== null, 'QUIZ_ATTEMPTS_RESET audit event recorded');

    // 2.6 Delete Quiz -> QUIZ_DELETED
    $delQuizRes = $quizService->deleteQuiz($quizId);
    testAuditExpect($delQuizRes === true, 'Quiz deleted successfully');

    $delQuizAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'QUIZ_DELETED' AND target_id = '{$quizId}'")->fetch_assoc();
    testAuditExpect($delQuizAudit !== null, 'QUIZ_DELETED audit event recorded');

    // -------------------------------------------------------------
    // GROUP 3: Student Portal Password Change
    // -------------------------------------------------------------
    echo "\n--- Group 3: Student Portal Password Self-Service ---\n";
    $credService = new StudentCredentialService($conn, $institutionIdA);
    $passRes = $credService->updatePortalPassword($studentUserId, 'NewStudentPass!2026', $studentId);
    testAuditExpect($passRes === true, 'Student password updated via portal self-service');

    $passAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'STUDENT_PASSWORD_CHANGED' AND target_id = '{$studentUserId}'")->fetch_assoc();
    testAuditExpect($passAudit !== null, 'STUDENT_PASSWORD_CHANGED audit event recorded');
    testAuditExpect($passAudit['actor_category'] === 'student', 'STUDENT_PASSWORD_CHANGED actor_category is student');
    testAuditExpect((int)$passAudit['actor_student_id'] === $studentId, 'STUDENT_PASSWORD_CHANGED has actor_student_id');
    testAuditExpect(strpos($passAudit['details'], 'NewStudentPass') === false, 'Password plaintext never leaked in audit trail');

    // -------------------------------------------------------------
    // GROUP 4: Messaging Consent & Suppression Auditing
    // -------------------------------------------------------------
    echo "\n--- Group 4: Messaging Consent & Suppression Auditing ---\n";
    $phone = '+923001234567';

    // 4.1 Update Consent -> MESSAGING_CONSENT_UPDATED
    $consentRes = MessagingQueueService::setConsent($conn, $institutionIdA, $phone, 'sms', 'granted', 'manual', $uEmail);
    testAuditExpect(!empty($consentRes['success']), 'Messaging consent saved');

    $consentAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'MESSAGING_CONSENT_UPDATED'")->fetch_assoc();
    testAuditExpect($consentAudit !== null, 'MESSAGING_CONSENT_UPDATED audit event recorded');
    testAuditExpect($consentAudit['module'] === 'communication', 'MESSAGING_CONSENT_UPDATED module is communication');
    testAuditExpect(strpos($consentAudit['summary'], '***') !== false, 'Phone masked in summary');

    // 4.2 Suppress Recipient -> MESSAGING_RECIPIENT_SUPPRESSED
    $suppressRes = MessagingQueueService::suppressRecipient($conn, $institutionIdA, $phone, 'sms', 'Requested opt-out', 'manual', $uEmail);
    testAuditExpect(!empty($suppressRes['success']), 'Recipient suppressed');

    $suppAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'MESSAGING_RECIPIENT_SUPPRESSED'")->fetch_assoc();
    testAuditExpect($suppAudit !== null, 'MESSAGING_RECIPIENT_SUPPRESSED audit event recorded');

    // 4.3 Clear Suppression -> MESSAGING_SUPPRESSION_CLEARED
    $clearRes = MessagingQueueService::clearSuppression($conn, $institutionIdA, $phone, 'sms', $uEmail);
    testAuditExpect(!empty($clearRes['success']), 'Suppression cleared');

    $clearAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'MESSAGING_SUPPRESSION_CLEARED'")->fetch_assoc();
    testAuditExpect($clearAudit !== null, 'MESSAGING_SUPPRESSION_CLEARED audit event recorded');

    // 4.4 Email Suppression -> EMAIL_SUPPRESSION_RECORDED
    $emailSupp = "suppressed_{$suffix}@example.invalid";
    $emailSuppRes = MailSuppression::record($conn, $institutionIdA, $emailSupp, 'Bounce', 'smtp', false, '550 User not found');
    testAuditExpect($emailSuppRes === true, 'Email suppression recorded');

    $emailSuppAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'EMAIL_SUPPRESSION_RECORDED'")->fetch_assoc();
    testAuditExpect($emailSuppAudit !== null, 'EMAIL_SUPPRESSION_RECORDED audit event recorded');

    // -------------------------------------------------------------
    // GROUP 5: GradingSetupService & StudentLocationService
    // -------------------------------------------------------------
    echo "\n--- Group 5: Grading Setup & Student Location Auditing ---\n";

    // 5.1 Grading Scheme Created & Status Updated
    $schemeRes = GradingSetupService::createGradingScheme($conn, $institutionIdA, 'Scheme ' . $suffix, $actorUserId);
    testAuditExpect($schemeRes['status'] === 'success', 'Grading scheme created');
    $schemeId = (int)$schemeRes['id'];

    $schemeAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'GRADING_SCHEME_CREATED' AND target_id = '{$schemeId}'")->fetch_assoc();
    testAuditExpect($schemeAudit !== null, 'GRADING_SCHEME_CREATED audit event recorded');

    // 5.2 Add Category -> GRADING_CATEGORY_CREATED
    $catRes = GradingSetupService::addCategory($conn, $institutionIdA, $schemeId, 'Midterm', 100.0, 'Simple Average');
    testAuditExpect($catRes['status'] === 'success', 'Grading category added');

    $catAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'GRADING_CATEGORY_CREATED'")->fetch_assoc();
    testAuditExpect($catAudit !== null, 'GRADING_CATEGORY_CREATED audit event recorded');
    $catId = (int)$conn->query("SELECT id FROM grading_categories WHERE scheme_id = {$schemeId}")->fetch_assoc()['id'];

    // 5.3 Update Scheme Status -> GRADING_SCHEME_STATUS_UPDATED
    $statusRes = GradingSetupService::updateGradingSchemeStatus($conn, $institutionIdA, $schemeId, 'Active');
    testAuditExpect($statusRes['status'] === 'success', 'Grading scheme activated');

    $statusAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'GRADING_SCHEME_STATUS_UPDATED' AND target_id = '{$schemeId}'")->fetch_assoc();
    testAuditExpect($statusAudit !== null, 'GRADING_SCHEME_STATUS_UPDATED audit event recorded');

    // 5.4 Assessment Event Created -> ASSESSMENT_EVENT_CREATED
    $evDate = date('Y-m-d');
    $evRes = GradingSetupService::createAssessmentEvent($conn, $institutionIdA, $catId, 'Midterm Exam ' . $suffix, $sessionId, $subjectId, 100.0, $evDate, $actorUserId);
    testAuditExpect($evRes['status'] === 'success', 'Assessment event created');

    $evAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'ASSESSMENT_EVENT_CREATED'")->fetch_assoc();
    testAuditExpect($evAudit !== null, 'ASSESSMENT_EVENT_CREATED audit event recorded');

    // 5.5 Student Location CRUD
    $locService = new StudentLocationService($conn, $institutionIdA);
    $locRes = $locService->create([
        'province' => 'Punjab',
        'city' => 'Lahore',
        'district' => 'Lahore',
        'area' => 'Gulberg ' . $suffix,
    ]);
    testAuditExpect(!empty($locRes['ok']), 'Student location created');

    $locAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'STUDENT_LOCATION_CREATED'")->fetch_assoc();
    testAuditExpect($locAudit !== null, 'STUDENT_LOCATION_CREATED audit event recorded');

    $locId = (int)$conn->query("SELECT id FROM student_location_options WHERE institution_id = {$institutionIdA} AND area = 'Gulberg {$suffix}'")->fetch_assoc()['id'];

    $updLocRes = $locService->update($locId, [
        'province' => 'Punjab',
        'city' => 'Lahore',
        'district' => 'Lahore',
        'area' => 'Gulberg III ' . $suffix,
    ]);
    testAuditExpect(!empty($updLocRes['ok']), 'Student location updated');

    $updLocAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'STUDENT_LOCATION_UPDATED' AND target_id = '{$locId}'")->fetch_assoc();
    testAuditExpect($updLocAudit !== null, 'STUDENT_LOCATION_UPDATED audit event recorded');

    $statusLocRes = $locService->setActive($locId, false);
    testAuditExpect($statusLocRes === true, 'Student location deactivated');

    $statusLocAudit = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionIdA} AND action_code = 'STUDENT_LOCATION_STATUS_UPDATED' AND target_id = '{$locId}'")->fetch_assoc();
    testAuditExpect($statusLocAudit !== null, 'STUDENT_LOCATION_STATUS_UPDATED audit event recorded');

    // -------------------------------------------------------------
    // GROUP 6: Multi-Tenant Isolation
    // -------------------------------------------------------------
    echo "\n--- Group 6: Tenant Isolation & Boundary Verification ---\n";
    $tenantBCount = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$institutionIdB}")->fetch_row()[0];
    testAuditExpect($tenantBCount === 0, 'Zero audit events leaked to institution B');

    echo "\n=== All 28 Student, Messaging, and Mutation Audit Checks Passed! ===\n";

} catch (Throwable $e) {
    echo "\n[ERROR] " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
    $exitCode = 1;
} finally {
    // Teardown
    echo "\n--- Cleaning up test fixtures ---\n";
    if ($institutionIdA > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM homework_submissions WHERE homework_id IN (SELECT id FROM homework WHERE institution_id = {$institutionIdA})");
        $conn->query("DELETE FROM homework WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM quiz_answers WHERE attempt_id IN (SELECT id FROM quiz_attempts WHERE quiz_id IN (SELECT id FROM quizzes WHERE institution_id = {$institutionIdA}))");
        $conn->query("DELETE FROM quiz_attempts WHERE quiz_id IN (SELECT id FROM quizzes WHERE institution_id = {$institutionIdA})");
        $conn->query("DELETE FROM quiz_questions WHERE quiz_id IN (SELECT id FROM quizzes WHERE institution_id = {$institutionIdA})");
        $conn->query("DELETE FROM quizzes WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM student_notifications WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM messaging_consents WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM messaging_suppressions WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM email_suppressions WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM performance WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM assessment_events WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM grading_categories WHERE scheme_id IN (SELECT id FROM grading_schemes WHERE institution_id = {$institutionIdA})");
        $conn->query("DELETE FROM grading_schemes WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM student_location_options WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM students WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM subjects WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM academic_class_sections WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM users WHERE institution_id = {$institutionIdA}");
        $conn->query("DELETE FROM institutions WHERE id = {$institutionIdA}");
    }
    if ($institutionIdB > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$institutionIdB}");
        $conn->query("DELETE FROM institutions WHERE id = {$institutionIdB}");
    }
    echo "Teardown complete.\n";
}

exit($exitCode);
