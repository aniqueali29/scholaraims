<?php
/**
 * ScholarAIMS - Student Fees Portal View Controller
 * Refactored Orchestrator Controller (Step 57)
 */

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/student_security_helpers.php');
require_once('../includes/FeeService.php');

// 1. Authorization
if (!isset($_SESSION['user_id'])) {
    die("Access Denied");
}

$institution = checkInstitutionApproval($conn)['institution'];
$institution_id = (int)$institution['id'];

// 2. Identify Student
$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    die('<div class="alert alert-danger">Access Denied: Student Profile Not Found.</div>');
}

// 3. Fetch Invoices & Class Name via Service Layer
$feeData = FeeService::getStudentPortalInvoices($conn, $student_id, $institution_id);
$class_name = $feeData['class_name'];
$invoices = $feeData['invoices'];

// 4. Render Presentation Layout Shell
require_once(__DIR__ . '/views/student_portal/student_fees_layout.php');
