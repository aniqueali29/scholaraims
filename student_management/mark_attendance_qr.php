<?php
/**
 * ScholarAIMS - Student QR Attendance Scan Controller
 * Refactored Orchestrator Controller (Step 78)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/AttendanceService.php');

$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');

requireLogin(preg_match('/^[a-f0-9]{32,64}$/', $token) ? ($_SERVER['REQUEST_URI'] ?? null) : null);

if ($_SESSION['role'] !== 'student') {
    header("Location: ../auth/login.php");
    exit;
}

$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    header("Location: ../auth/login.php");
    exit;
}
$user_id        = (int)$_SESSION['user_id'];
$institution_id = (int)$_SESSION['institution_id'];

$res   = null;
$error = '';
$awaitingConfirmation = false;

$check = checkInstitutionApproval($conn, $institution_id);
if (!$check['approved']) {
    $error = $check['message'];
} else {
    requireStudentPortalModuleEnabled('scan', $check['institution']);
    $active_session_id = (int)($check['institution']['active_session_id'] ?? -1);
    generateCSRFToken();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])) {
            $error = 'Invalid security token. Please reopen the QR code.';
        } else {
            $res = AttendanceService::markQRAttendance($conn, $token, $student_id, $user_id, $institution_id, $active_session_id);
            if (!$res['success']) $error = $res['error'] ?? 'Scan failed';
        }
    } else {
        $awaitingConfirmation = true;
    }
}

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/attendance/mark_qr_layout.php');
