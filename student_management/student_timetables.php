<?php
/**
 * ScholarAIMS - Student Weekly Timetable Controller
 * Refactored Orchestrator Controller (Step 60)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/TimetableService.php');

// 1. Authorization
requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied');

$institution = checkInstitutionApproval($conn)['institution'];
requireStudentPortalModuleEnabled('timetable', $institution);
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? 0);

// 2. Identify Student & Fetch Timetable via Service Layer
$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    error_log("Access denied to student_timetables.php: Missing student_id. User ID: " . ($_SESSION['user_id'] ?? 'unknown'));
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$ttData = TimetableService::getStudentPortalTimetable($conn, $student_id, $institution_id, $active_session_id);
if (!$ttData) {
    die('<div class="alert alert-danger">Student record not found.</div>');
}

$my_class   = $ttData['my_class'];
$my_section = $ttData['my_section'];
$days       = $ttData['days'];
$timetable  = $ttData['timetable'];
$current_day = $ttData['current_day'];
$total_today = $ttData['total_today'];

// 3. Render Presentation Layout Shell
require_once(__DIR__ . '/views/student_portal/student_timetables_layout.php');
