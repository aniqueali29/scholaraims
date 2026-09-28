<?php
/**
 * Admission Reports
 * Operational reporting for form vouchers and confirmed student admissions.
 */

ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/AdmissionReportsService.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null);

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$isAjax = isset($_GET['ajax']);

$role = $_SESSION['role'] ?? '';
$canViewAdmissionReports = checkPermission('students')
    || checkPermission('registration_records')
    || checkPermission('fee_invoices')
    || checkPermission('finance')
    || in_array($role, ['admin', 'institution_admin', 'super_admin', 'accountant'], true);

if (!$canViewAdmissionReports) {
    http_response_code(403);
    die('Access Denied.');
}

try {
    $inst_tz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

$reportService = new AdmissionReportsService($conn, $institution_id, $active_session_id, $inst_tz);
$reportData = $reportService->build($_GET);
$date_from = $reportData['date_from'];
$date_to = $reportData['date_to'];
$session_filter = $reportData['session_filter'];
$technology_filter = $reportData['technology_filter'];
$status_filter = $reportData['status_filter'];
$range_filter = $reportData['range_filter'];
$date_basis = $reportData['date_basis'];
$funnelKPIs = $reportData['funnelKPIs'];
$programFunnel = $reportData['programFunnel'];
$actionableLeads = $reportData['actionableLeads'];
$actionableTotal = (int)($reportData['actionable_total'] ?? count($actionableLeads));
$actionableLimit = (int)($reportData['actionable_limit'] ?? 150);

$today = (new DateTime('now', $inst_tz))->format('Y-m-d');
$week_from = (new DateTime('now', $inst_tz))->modify('monday this week')->format('Y-m-d');
$month_from = (new DateTime('now', $inst_tz))->modify('first day of this month')->format('Y-m-d');
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';

$sessions = [];
$stmt = $conn->prepare("SELECT id, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, session_name DESC");
if ($stmt) {
    $stmt->bind_param("i", $institution_id);
    $stmt->execute();
    $sessions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$technologies = [];
$stmt = $conn->prepare("SELECT t.id, t.name FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ? ORDER BY t.name ASC");
if ($stmt) {
    $stmt->bind_param("i", $institution_id);
    $stmt->execute();
    $technologies = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$fmtInt = static fn($value): string => number_format((int)$value);
$fmtMoney = static fn($value): string => number_format((float)$value, 2);
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');

$statusLabel = static fn(string $stage): string => AdmissionReportsService::statusLabel($stage);
$statusBadge = static fn(string $stage): string => AdmissionReportsService::statusBadge($stage);

$formatReportDate = static function(string $date): string {
    $ts = strtotime($date);
    return $ts ? date('d M Y', $ts) : $date;
};
$dateRangeLabel = $date_from === $date_to
    ? $formatReportDate($date_from)
    : $formatReportDate($date_from) . ' to ' . $formatReportDate($date_to);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Location: preview?' . http_build_query([
        'source' => 'admission_reports',
        'doc_type' => 'csv',
        'date_from' => $date_from,
        'date_to' => $date_to,
        'session_id' => $session_filter,
        'technology_id' => $technology_filter,
        'status' => $status_filter,
        'range' => $range_filter,
        'date_basis' => $date_basis,
    ]));
    exit;
}

if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', $_SESSION['csp_nonce'] ?? '');
}

require __DIR__ . '/views/admission_reports/reports_layout.php';
ob_end_flush();
