<?php
/**
 * ScholarAIMS - Print Staff Salary Slip Controller
 * Refactored Orchestrator Controller (Step 73)
 */

include('../connection/db_config.php');
include('../includes/session_config.php');
require_once('../includes/security.php');
require_once('../includes/app_context.php');
require_once('../includes/StaffService.php');

requireLogin($_SERVER['REQUEST_URI'] ?? null, false, null, 'Unauthorized');
$user_role = $_SESSION['role'] ?? '';
$allowedRoles = ['admin', 'institution_admin', 'accountant'];
if (!in_array($user_role, $allowedRoles, true)) {
    http_response_code(403);
    exit('Access denied');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (empty($csrfToken) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    http_response_code(403);
    exit('Invalid request token');
}

$id = intval($_POST['id'] ?? 0);
$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];

$pay = StaffService::getSalarySlipData($conn, $id, $institution_id);

if (!$pay) {
    http_response_code(404);
    die("Record not found");
}

$status_text = strtoupper($pay['status']);
$appRootUrl = getAppBaseUrl();
$portalBaseUrl = $appRootUrl . 'student_management/';

// Render Presentation Layout Shell
require_once(__DIR__ . '/views/staff/print_salary_layout.php');
