<?php
/**
 * ScholarAIMS - Student QR Scan Portal Controller
 * Refactored Orchestrator Controller (Step 86)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
include('../connection/db_config.php');

require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/StudentPortalService.php');

$rateLimiter = new DatabaseRateLimiter($conn);
requireLogin($_SERVER['REQUEST_URI'] ?? null);

$institution = requireInstitutionApproval($conn, getLoginUrl());
requireStudentPortalModuleEnabled('scan', $institution);
$institution_id = (int)$institution['id'];

if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'student' && (empty($_SESSION['is_demo']) || $_SESSION['is_demo'] !== true))) {
    http_response_code(403);
    die('<div class="alert alert-danger">Access Denied: Students only.</div>');
}

$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

// Delegate Institution Membership & Student Info Check to Service Layer
$student_data = StudentPortalService::verifyStudentMembership($conn, $student_id, $institution_id);
if (!$student_data) {
    die('<div class="alert alert-danger">Institution mismatch or invalid student record. Access Denied.</div>');
}
$class_name = $student_data['class_name'] ?? 'Class';

// Rate Limiting
$ip_hash = md5($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
$limit_check = $rateLimiter->check($ip_hash, 'student_qr_scan', 10, 60);

if (!$limit_check['allowed']) {
    die('<div class="alert alert-danger">Too many scan attempts. Please wait ' . $limit_check['reset_in'] . 's.</div>');
}

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/student_portal/student_scan_layout.php');
