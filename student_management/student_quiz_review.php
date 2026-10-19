<?php
/**
 * ScholarAIMS - Student Quiz Attempt Review Controller
 * Refactored Orchestrator Controller (Step 74)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/QuizService.php');

// Identify Student
requireLogin($_SERVER['REQUEST_URI'] ?? null);

$student_id = getStudentIdForSession($conn);

if (!$student_id) {
    http_response_code(empty($_SESSION['user_id']) ? 401 : 403);
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$attempt_id = isset($_GET['attempt_id']) ? intval($_GET['attempt_id']) : 0;

if (!$attempt_id) {
    http_response_code(400);
    die('<div class="alert alert-danger">Invalid Attempt ID.</div>');
}

$institution = requireInstitutionApproval($conn, getLoginUrl());
requireStudentPortalModuleEnabled('quizzes', $institution);
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? -1);

$quizService = new QuizService($conn, $institution_id, $active_session_id, $student_id);
$attempt = $quizService->getStudentAttemptReview($attempt_id, $student_id);

if (!$attempt || ($attempt['status'] ?? '') !== 'completed') {
    http_response_code(404);
    die('<div class="alert alert-danger">Attempt not found or not yet completed.</div>');
}

$questions = $attempt['questions'] ?? [];
$percentage = ($attempt['total_marks'] > 0) ? ($attempt['score'] / $attempt['total_marks']) * 100 : 0;
$passed = ($attempt['completion_reason'] ?? '') !== 'disqualified'
    && $percentage >= ($attempt['passing_percentage'] ?? 50);

$correct_questions = 0;
foreach ($questions as $q) {
    if (isset($q['is_correct']) && $q['is_correct'] == 1) {
        $correct_questions++;
    }
}
$total_questions = count($questions);

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/quizzes/quiz_review_layout.php');
