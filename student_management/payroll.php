<?php
/**
 * ScholarAIMS - Staff Payroll & EOBI Management Console
 * Orchestrator Controller
 */

ob_start();

require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
include('../connection/db_config.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/PayrollService.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$user_role = $_SESSION['role'] ?? '';

// Permission check
$can_manage_payroll = checkPermission('staff_management') || checkPermission('finance') || in_array($user_role, ['admin', 'institution_admin', 'accountant'], true);
if (!$can_manage_payroll) {
    http_response_code(403);
    die("Access Denied: Insufficient permissions for Payroll & EOBI management.");
}

$payrollService = new PayrollService($conn);

// Fetch data for view presentation
$eobi_slabs = $payrollService->getEobiSlabs($institution_id);

// Fetch payroll runs
$payroll_runs = [];
$rStmt = $conn->prepare("SELECT * FROM staff_payroll_runs WHERE institution_id = ? ORDER BY payroll_year DESC, month_number DESC LIMIT 12");
if ($rStmt) {
    $rStmt->bind_param("i", $institution_id);
    $rStmt->execute();
    $payroll_runs = $rStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $rStmt->close();
}

// Fetch staff salary structures
$salary_structures = [];
$sStmt = $conn->prepare("SELECT s.*, u.name as staff_name, u.role as staff_role, u.designation as user_designation,
                                d.name as department_name, sl.slab_name
                         FROM staff_salary_structures s
                         JOIN users u ON u.id = s.staff_id AND u.institution_id = s.institution_id
                         LEFT JOIN departments d ON d.id = u.department_id AND d.institution_id = s.institution_id
                         LEFT JOIN payroll_eobi_slabs sl ON sl.id = s.eobi_slab_id AND sl.institution_id = s.institution_id
                         WHERE s.institution_id = ?
                         ORDER BY u.name ASC");
if ($sStmt) {
    $sStmt->bind_param("i", $institution_id);
    $sStmt->execute();
    $salary_structures = $sStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $sStmt->close();
}

// Fetch staff users for dropdown (excluding students & super_admins)
$staff_users = [];
$uStmt = $conn->prepare("SELECT u.id, u.name, u.role, u.designation, d.name as department_name
                         FROM users u
                         LEFT JOIN departments d ON d.id = u.department_id AND d.institution_id = u.institution_id
                         WHERE u.institution_id = ? AND u.role NOT IN ('student', 'super_admin')
                         ORDER BY u.name ASC");
if ($uStmt) {
    $uStmt->bind_param("i", $institution_id);
    $uStmt->execute();
    $staff_users = $uStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $uStmt->close();
}

// Calculate summary metrics
$total_configured_staff = count($salary_structures);
$total_payroll_volume = 0.0;
$total_eobi_remittance = 0.0;
if (!empty($payroll_runs)) {
    $latestRun = $payroll_runs[0];
    $total_payroll_volume = (float)$latestRun['total_net_payable'];
    $total_eobi_remittance = (float)$latestRun['total_eobi_employee'] + (float)$latestRun['total_eobi_employer'];
}

$active_tab = trim($_GET['tab'] ?? 'runs');
$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Render View Partial Layout
require_once(__DIR__ . '/views/payroll/payroll_layout.php');

ob_end_flush();
