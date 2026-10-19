<?php
/**
 * ScholarAIMS - Student Fees Portal View Controller
 * Refactored Orchestrator Controller (Step 57)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/security.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/FeeService.php');

// 1. Authorization
requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Access Denied');

$user_role = $_SESSION['role'] ?? '';
$can_view_fees = ($user_role === 'student') || checkPermission('finance') || checkPermission('fee_invoices') || in_array($user_role, ['admin', 'super_admin', 'accountant'], true);
if (!$can_view_fees) {
    http_response_code(403);
    die("Access Denied");
}

$institution = requireInstitutionApproval($conn);
requireStudentPortalModuleEnabled('fees', $institution);
$institution_id = (int)$institution['id'];

// 2. Identify Student
$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    http_response_code(404);
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

// 3. Fetch Invoices & Class Name via Service Layer
$feeData = FeeService::getStudentPortalInvoices($conn, $student_id, $institution_id);
$class_name = $feeData['class_name'];
$invoices = $feeData['invoices'];
$account_summary = $feeData['account_summary'];

// 4. Render Presentation Layout Shell
require_once(__DIR__ . '/views/student_portal/student_fees_layout.php');
