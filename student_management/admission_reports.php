<?php
/**
 * Admission Reports
 * Operational reporting for form vouchers and confirmed student admissions.
 */

ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/AdmissionReportsService.php';
require_once __DIR__ . '/../includes/AdmissionsComparisonService.php';
require_once __DIR__ . '/../includes/AdmissionWorkflowReportService.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null);

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;
$isAjax = isset($_GET['ajax']);

$role = $_SESSION['role'] ?? '';
$roleKey = strtolower((string)$role);
$canViewAdmissionReports = checkPermission('admission_reports')
    || checkPermission('students')
    || checkPermission('registration_records')
    || checkPermission('fee_invoices')
    || checkPermission('finance')
    || in_array($roleKey, ['admin', 'super_admin', 'accountant', 'admissions', 'admission_officer', 'registrar', 'registration', 'operator'], true);

if (!$canViewAdmissionReports) {
    http_response_code(403);
    die('Access Denied.');
}

$canManageAdmissions = checkPermission('admission_lifecycle');

try {
    $inst_tz = new DateTimeZone($institution['timezone'] ?? 'Asia/Karachi');
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

$reportView = (string)($_GET['report_view'] ?? 'funnel');
if (!in_array($reportView, ['funnel', 'comparison', 'workflow'], true)) {
    $reportView = 'funnel';
}
$reportValidationError = '';
$comparisonData = null;
$comparisonOptions = [];
$confirmedReportMode = 'comparison';
$workflowData = null;
$workflowOptions = [];

$today = (new DateTime('now', $inst_tz))->format('Y-m-d');
$week_from = (new DateTime('now', $inst_tz))->modify('monday this week')->format('Y-m-d');
$month_from = (new DateTime('now', $inst_tz))->modify('first day of this month')->format('Y-m-d');
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';

if ($reportView === 'comparison') {
    $comparisonService = new AdmissionsComparisonService($conn, $institution_id, $active_session_id, $inst_tz);
    $comparisonOptions = $comparisonService->getFilterOptions();
    $confirmedReportMode = (string)($_GET['report_mode'] ?? 'comparison');
    if (!in_array($confirmedReportMode, ['single', 'comparison'], true)) {
        $confirmedReportMode = 'comparison';
    }
    try {
        $comparisonData = $confirmedReportMode === 'single'
            ? $comparisonService->buildSingleSession($_GET)
            : $comparisonService->build($_GET);
    } catch (InvalidArgumentException $e) {
        $reportValidationError = $e->getMessage();
        try {
            $comparisonData = $confirmedReportMode === 'single'
                ? $comparisonService->buildSingleSession([])
                : $comparisonService->build([]);
        } catch (InvalidArgumentException $fallbackError) {
            $comparisonData = null;
        }
    }
} elseif ($reportView === 'workflow') {
    $workflowService = new AdmissionWorkflowReportService($conn, $institution_id, $active_session_id, $inst_tz);
    $workflowOptions = $workflowService->getFilterOptions();
    try {
        $workflowData = $workflowService->build($_GET);
    } catch (InvalidArgumentException $e) {
        $reportValidationError = $e->getMessage();
        try {
            $workflowData = $workflowService->build([]);
        } catch (InvalidArgumentException $fallbackError) {
            $workflowData = null;
        }
    }
} else {
    $reportService = new AdmissionReportsService($conn, $institution_id, $active_session_id, $inst_tz);
    try {
        $reportData = $reportService->build($_GET);
    } catch (InvalidArgumentException $e) {
        $reportValidationError = $e->getMessage();
        $reportData = $reportService->build([]);
    }
    $date_from = $reportData['date_from'];
    $date_to = $reportData['date_to'];
    $session_filter = $reportData['session_filter'];
    $technology_filter = $reportData['technology_filter'];
    $status_filter = $reportData['status_filter'];
    $range_filter = $reportData['range_filter'];
    $date_basis = $reportData['date_basis'];
    $funnelKPIs = $reportData['funnelKPIs'];
    $programFunnel = $reportData['programFunnel'];
    $actionableLeads = $reportData['actionableLeads'] ?? [];
    $actionableTotal = (int)($reportData['actionable_total'] ?? count($actionableLeads));
    $actionableLimit = (int)($reportData['actionable_limit'] ?? 150);
    $reservationAlerts = $reportData['reservationAlerts'] ?? [];
    $reservationCounts = $reportData['reservationCounts'] ?? ['expiring' => 0, 'expired' => 0, 'manual_review' => 0];

    $filterOptions = $reportService->getFilterOptions();
    $sessions = $filterOptions['sessions'];
    $technologies = $filterOptions['technologies'];
}

$fmtInt = static fn($value): string => number_format((int)$value);
$fmtMoney = static fn($value): string => number_format((float)$value, 2);
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');

$statusLabel = static fn(string $stage): string => AdmissionReportsService::statusLabel($stage);
$statusBadge = static fn(string $stage): string => AdmissionReportsService::statusBadge($stage);

$formatReportDate = static function(string $date): string {
    $ts = strtotime($date);
    return $ts ? formatDisplayDate($date, $date) : $date;
};
$dateRangeLabel = '';
if ($reportView === 'funnel') {
    $dateRangeLabel = $date_from === $date_to
        ? $formatReportDate($date_from)
        : $formatReportDate($date_from) . ' to ' . $formatReportDate($date_to);
}

if ($reportView === 'funnel' && $reportValidationError === '' && isset($_GET['export']) && $_GET['export'] === 'csv') {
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
