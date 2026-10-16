<?php
/**
 * ScholarAIMS - Student Subjects View Controller
 * Refactored Orchestrator Controller (Step 61)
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
requireStudentPortalModuleEnabled('subjects', $institution);
$institution_id = (int)$institution['id'];

// Fetch Subjects & Class Data via Service Layer
$data = StudentPortalService::getStudentPortalSubjects($conn, $student_id, $institution_id);
if (!$data) {
    die('<div class="alert alert-danger">Access Denied: Invalid student record.</div>');
}
if (isset($data['error'])) {
    die('<div class="alert alert-danger">' . htmlspecialchars($data['error']) . '</div>');
}

$class_name = $data['class_name'];
$section    = $data['section'];
$subjects   = $data['subjects'];

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/student_portal/student_subjects_layout.php');
