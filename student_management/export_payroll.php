<?php
/**
 * ScholarAIMS - Export Staff Payroll Controller
 * Refactored Orchestrator Controller (Step 79)
 */

include('../connection/db_config.php');
include('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/StaffService.php');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Unauthorized');
}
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
    $runInfo = [];
    $runStmt = $conn->prepare("SELECT id, payroll_month, payroll_year, run_date, status FROM staff_payroll_runs WHERE id = ? AND institution_id = ? LIMIT 1");
    if ($runStmt) {
        $runStmt->bind_param("ii", $run_id, $institution_id);
        $runStmt->execute();
        $runInfo = $runStmt->get_result()->fetch_assoc() ?: [];
        $runStmt->close();
    }
    $data = StaffService::getChequeRegisterExportData($conn, $institution_id, $run_id);
    StaffService::exportChequeRegister($data, $format, $runInfo, $institution_name);
    exit;
}

// Fetch & Stream Payroll Export via Service Layer
$data = StaffService::getPayrollExportData($conn, $institution_id, $run_id);
StaffService::exportPayroll($data, $format);
