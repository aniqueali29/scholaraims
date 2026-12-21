<?php
/**
 * ScholarAIMS - Student Overview Dashboard (Phase 8)
 * Role-specific personal academic workstation for authenticated students.
 */
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/app_context.php');
require_once('../includes/StudentPortalService.php');

$check = checkInstitutionApproval($conn);
if (!$check['approved']) {
    die('<div class="alert alert-danger">Institution Not Available</div>');
}
$institution = $check['institution'];
$institution_id = (int)$institution['id'];
requireStudentPortalModuleEnabled('overview', $institution);

$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

$portalService = new StudentPortalService($conn, $institution_id, (int)($institution['active_session_id'] ?? -1), (int)$student_id);
$student = $portalService->getStudentProfile((int)$student_id);
if (!$student) {
    die('<div class="alert alert-danger">Student Profile Not Found</div>');
}

$overview = $portalService->getStudentOverviewData((int)$student_id, $student);
require __DIR__ . '/views/student_overview/dashboard.php';
