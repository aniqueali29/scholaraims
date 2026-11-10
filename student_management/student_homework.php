<?php
/**
 * ScholarAIMS - Student Homework Portal Controller
 * Refactored Orchestrator Controller (Step 62)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/HomeworkService.php');
require_once('../includes/date_helpers.php');

$isAjax = isset($_GET['ajax']) || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
requireLogin($_SERVER['REQUEST_URI'] ?? null, $isAjax, ['success' => false, 'message' => 'Session expired. Please login again.']);

$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$institution = requireInstitutionApproval($conn);
requireStudentPortalModuleEnabled('homework', $institution);
$institution_id = (int)$institution['id'];
$message = '';
$messageType = '';

$hwService = new HomeworkService($conn, $institution_id);

// --- 1. HANDLE SUBMISSIONS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') !== 'submit_assignment') {
        if ($isAjax) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'The submission could not be read. The selected file may exceed the server upload limit.']);
            exit;
        }
    } elseif (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        if ($isAjax) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Security check failed. Please refresh the page and try again.']);
            exit;
        }
        die('<div class="alert alert-danger">Security Check Failed (CSRF). Please refresh the page.</div>');
    } else {
        $hw_id = (int)($_POST['homework_id'] ?? 0);
        $link  = trim($_POST['submission_link'] ?? '');
        $text  = trim($_POST['submission_text'] ?? '');
        $file  = $_FILES['submission_file'] ?? null;

        $res = $hwService->submitStudentAssignment($student_id, $institution_id, $hw_id, $link, $text, $file);
        if ($isAjax) {
            http_response_code($res['success'] ? 200 : 422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($res);
            exit;
        }
        $message = $res['message'];
        $messageType = $res['success'] ? 'success' : 'danger';
    }
}

// --- 2. FETCH ASSIGNMENTS & STATS VIA SERVICE LAYER ---
$portalData = $hwService->getStudentPortalAssignmentsData($student_id, $institution_id);

$class_name  = $portalData['class_name'];
$section     = $portalData['section'];
$assignments = $portalData['assignments'];
$stats       = $portalData['stats'];

// --- 3. RENDER PRESENTATION LAYOUT SHELL ---
require_once(__DIR__ . '/views/student_homework/student_homework_layout.php');
