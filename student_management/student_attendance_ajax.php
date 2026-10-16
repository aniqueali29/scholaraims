<?php
/**
 * ScholarAIMS - Student Attendance Marking AJAX Endpoint Controller
 * Refactored Orchestrator Controller (Step 84)
 */

ob_start();
require_once('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/AttendanceService.php');

header('Content-Type: application/json');

try {
    // 1. Auth Check
    requireLogin($_SERVER['REQUEST_URI'] ?? null, true, ['success' => false, 'message' => 'Unable to process attendance request. Please try again.']);

    if ($_SESSION['role'] !== 'student') {
        http_response_code(401);
        throw new Exception('Unauthorized access.');
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        throw new Exception('Invalid security token.');
    }

    $student_id = getStudentIdForSession($conn); 
    if (!$student_id) {
        throw new Exception('Student profile not found.');
    }
    $user_id = (int)$_SESSION['user_id'];

    // 2. Institution Check
    $check = checkInstitutionApproval($conn);
    if (!$check['approved']) {
        http_response_code(403);
        throw new Exception($check['message']);
    }
    requireStudentPortalModuleEnabled('scan', $check['institution'], true);
    $institution_id    = (int)$check['institution']['id'];
    $active_session_id = (int)($check['institution']['active_session_id'] ?? -1);

    $action = $_POST['action'] ?? '';

    // 3. Delegate Actions to Service Layer
    if ($action === 'mark_qr_attendance') {
        $qr_token = $_POST['qr_token'] ?? '';
        $res = AttendanceService::markSmartQRAttendance($conn, $student_id, $user_id, $institution_id, $active_session_id, $qr_token);
        
        ob_clean();
        echo json_encode($res);
        exit;
    }

    throw new Exception('Invalid Action');
} catch (Exception $e) {
    ob_clean();
    error_log('Student attendance AJAX failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Unable to process attendance request. Please try again.']);
}
