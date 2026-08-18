<?php
/**
 * ScholarAIMS - Student Attendance History Controller
 * Refactored Orchestrator Controller (Step 104)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/AttendanceService.php');

$student_id = getStudentIdForSession($conn);
$institution_id = (int)($_SESSION['institution_id'] ?? 0);

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$att_type = ($_GET['type'] ?? '') === 'subject' ? 'subject' : 'daily';
$page     = max(1, (int)($_GET['page'] ?? 1));
$limit    = 50;

$attendanceService = new AttendanceService($conn, $institution_id);
$attData = $attendanceService->getStudentAttendanceSummary($student_id, $att_type, $page, $limit);
$className = $attData['class_name'] ?? 'Class';

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/student_attendance/student_attendance_layout.php');
