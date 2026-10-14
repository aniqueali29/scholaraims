<?php
/**
 * ScholarAIMS - Student 360° Profile Modal Controller
 * Part of ScholarAIMS ERP Architectural Modularization
 * Deconstructed from monolithic endpoint into Service & View Layer Architecture.
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/StudentService.php');

// Prevent Caching
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// Require Login
requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, '<div class="alert alert-danger">Access Denied: Please log in.</div>');

// Role Check - Dynamic permission system
if (!checkPermission('students')) {
    http_response_code(403);
    die('<div class="alert alert-danger">Access Denied. Authorized personnel only.</div>');
}

// Require Institution Approval
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;

// Validate Student ID
$student_id = isset($_GET['student_id']) ? intval($_GET['student_id']) : 0;
if ($student_id <= 0) {
    http_response_code(400);
    die('<div class="alert alert-warning">Invalid Student ID.</div>');
}

// Delegate Data Aggregation to StudentService & Render View
try {
    $studentService = new StudentService($conn, $institution_id, $active_session_id);
    $profileData = $studentService->getStudent360Profile($student_id);

    if (!$profileData['found']) {
        http_response_code(404);
        die('<div class="alert alert-danger">' . htmlspecialchars($profileData['error'] ?? 'Student not found.', ENT_QUOTES, 'UTF-8') . '</div>');
    }

    extract($profileData);
    require __DIR__ . '/views/students/profile_modal/modal_layout.php';

} catch (Throwable $e) {
    error_log("View Student Modal Error: " . $e->getMessage());
    http_response_code(500);
    die('<div class="alert alert-danger">
        <i class="fas fa-exclamation-triangle me-2"></i>
        Unable to load student data. Details: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '
    </div>');
}
