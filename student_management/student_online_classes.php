<?php
/**
 * ScholarAIMS - Student Portal Online Classes Controller
 * Refactored Orchestrator Controller (Step 101)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/OnlineClassService.php');

$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$institution = requireInstitutionApproval($conn);
requireStudentPortalModuleEnabled('online_classes', $institution);
$institution_id = (int)$institution['id'];
$isAjax = isset($_GET['ajax']);

// Fetch Online Classes via Service Layer
$ocService = new OnlineClassService($conn, $institution_id);
$portalData = $ocService->getStudentPortalClasses($student_id);

$class_name = $portalData['class_name'];
$classData  = [
    'classes' => $portalData['classes'],
    'stats'   => $portalData['stats']
];

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/student_online_classes/student_online_classes_layout.php');
