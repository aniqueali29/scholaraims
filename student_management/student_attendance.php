<?php
/**
 * ScholarAIMS - Student Attendance History Controller
 * Refactored Orchestrator Controller (Step 104)
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/AttendanceService.php';
require_once __DIR__ . '/../includes/StudentPortalService.php';

$institution = requireInstitutionApproval($conn);
requireStudentPortalModuleEnabled('attendance', $institution);

$student_id = getStudentIdForSession($conn);
$institution_id = (int)$institution['id'];

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$att_type = ($_GET['type'] ?? '') === 'subject' ? 'subject' : 'daily';
$page     = max(1, (int)($_GET['page'] ?? 1));
$limit    = 50;

$sessionId = (int)($institution['active_session_id'] ?? -1);
$portal = new StudentPortalService($conn, $institution_id, $sessionId, $student_id);
$student = $portal->getStudentProfile($student_id);
$attendanceService = new AttendanceService($conn, $institution_id, $sessionId);
$attData = $attendanceService->getStudentAttendanceSummary($student_id, $att_type, $page, $limit);
$className = $student['class_name'] ?? 'Class';

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/student_attendance/student_attendance_layout.php');
