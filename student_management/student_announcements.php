<?php
/**
 * ScholarAIMS - Student Announcements Controller
 * Refactored Orchestrator Controller (Step 59)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/StudentPortalService.php');

$student_id = getStudentIdForSession($conn);

if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}
$institution = requireInstitutionApproval($conn);
requireStudentPortalModuleEnabled('announcements', $institution);
$institution_id = (int)$institution['id'];

// Fetch Announcements & Class Name via Service Layer
$annData = StudentPortalService::getStudentPortalAnnouncements($conn, $student_id, $institution_id);
$class_name = $annData['class_name'];
$announcements = $annData['announcements'];

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/student_portal/student_announcements_layout.php');
