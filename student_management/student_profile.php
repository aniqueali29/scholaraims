<?php
/**
 * ScholarAIMS - Student Profile Controller
 * Modular Controller Layer delegating to StudentPortalService
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/StudentPortalService.php');

$student_id = getStudentIdForSession($conn); 
if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$institution_id = (int)($_SESSION['institution_id'] ?? 0);
$session_id     = (int)($_SESSION['active_session_id'] ?? -1);
$user_id        = (int)($_SESSION['user_id'] ?? 0);

$portalService = new StudentPortalService($conn, $institution_id, $session_id, $student_id);

$message = '';
$messageType = '';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Verify CSRF Token
    if (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        if (isset($_GET['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => 'Security Check Failed (CSRF). Please refresh.']);
            exit;
        }
        die('<div class="alert alert-danger">Security Check Failed (CSRF). Please refresh the page.</div>');
    }
    
    if ($action === 'update_profile') {
        $result = $portalService->handleStudentProfileUpdate($student_id, $_POST);
        $message = $result['message'];
        $messageType = $result['type'];

        if (isset($_GET['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['status' => $result['status'], 'message' => $message]);
            exit;
        }
    }
}

$student = $portalService->getStudentProfile($student_id);
if (!$student) {
    die('<div class="alert alert-danger">Student not found.</div>');
}

$display_email = !empty($student['email']) ? $student['email'] : ($student['user_email'] ?? '');
$profilePic    = $portalService->getStudentAvatarUrl($student, $display_email, $user_id);

include(__DIR__ . '/views/student_profile/profile_form_layout.php');
