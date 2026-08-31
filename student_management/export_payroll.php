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
if (!checkPermission('staff_management')) {
    http_response_code(403);
    exit('Access denied');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
    http_response_code(403);
    exit('Invalid request token');
}

$format = $_POST['format'] ?? 'excel';
if (!in_array($format, ['excel', 'pdf'], true)) {
    http_response_code(400);
    exit('Invalid export format');
}

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];

// Fetch & Stream Payroll Export via Service Layer
$data = StaffService::getPayrollExportData($conn, $institution_id);
StaffService::exportPayroll($data, $format);
