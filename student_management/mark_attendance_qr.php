<?php
/**
 * ScholarAIMS - Student QR Attendance Scan Controller
 * Refactored Orchestrator Controller (Step 78)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/AttendanceService.php');

$token = $_GET['token'] ?? '';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    if (preg_match('/^[a-f0-9]{32,64}$/', $token)) {
        header("Location: ../auth/login.php?redirect=" . urlencode($_SERVER['REQUEST_URI']));
    } else {
        header("Location: ../auth/login.php");
    }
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

$check = checkInstitutionApproval($conn);
if (!$check['approved']) {
    $error = $check['message'];
} else {
    $active_session_id = (int)($check['institution']['active_session_id'] ?? -1);
    $res = AttendanceService::markQRAttendance($conn, $token, $student_id, $user_id, $institution_id, $active_session_id);
    if (!$res['success']) {
        $error = $res['error'] ?? 'Scan failed';
    }
}

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/attendance/mark_qr_layout.php');
