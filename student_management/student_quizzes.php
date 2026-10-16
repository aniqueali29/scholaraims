<?php
/**
 * ScholarAIMS - Student Quizzes Controller
 * Refactored Orchestrator Controller (Step 63)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/QuizService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null);

$institution = requireInstitutionApproval($conn, getLoginUrl());
requireStudentPortalModuleEnabled('quizzes', $institution);
$institution_id = (int)$institution['id'];

if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'student' && (empty($_SESSION['is_demo']) || $_SESSION['is_demo'] !== true))) {
    http_response_code(403);
    die('<div class="alert alert-danger">Access Denied: Students only.</div>');
}

$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

// Redirect to portal if accessed directly (non-AJAX)
if (!isset($_GET['ajax'])) {
    header("Location: student_portal.php#student_quizzes.php");
    exit;
}

// Fetch Quizzes & Student Demographics via Service Layer
$quizService = new QuizService($conn, $institution_id, 0, $student_id);
$quizData = $quizService->getStudentPortalQuizzesData($student_id);

$class_name        = $quizData['class_name'];
$section           = $quizData['section'];
$available_quizzes = $quizData['available_quizzes'];
$completed_quizzes = $quizData['completed_quizzes'];

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/student_quizzes/student_quizzes_layout.php');
