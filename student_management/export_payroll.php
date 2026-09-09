<?php
/**
 * ScholarAIMS - Export Staff Payroll Controller
 * Refactored Orchestrator Controller (Step 79)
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

$exportType = trim($_POST['export_type'] ?? 'payroll');
$format = $_POST['format'] ?? 'excel';
if (!in_array($format, ['excel', 'csv', 'pdf'], true)) {
    http_response_code(400);
    exit('Invalid export format');
}

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$institution_name = $institution['institution_name'] ?? '';
$run_id = isset($_POST['run_id']) ? intval($_POST['run_id']) : null;

if ($exportType === 'cheque_register') {
    if (!$run_id || $run_id <= 0) {
        http_response_code(400);
        exit('Invalid payroll run ID for cheque register export');
    }
    $runInfo = StaffService::getPayrollRunInfo($conn, $institution_id, $run_id);
    $data = StaffService::getChequeRegisterExportData($conn, $institution_id, $run_id);
    StaffService::exportChequeRegister($data, $format, $runInfo, $institution_name);
    exit;
}

// Fetch & Stream Payroll Export via Service Layer
$data = StaffService::getPayrollExportData($conn, $institution_id, $run_id);
StaffService::exportPayroll($data, $format);
