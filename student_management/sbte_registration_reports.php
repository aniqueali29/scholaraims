<?php

ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/SbteRegistrationService.php';

requireLogin($_SERVER['REQUEST_URI'] ?? null);
$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = (int)($institution['active_session_id'] ?? 0);
$isAjax = isset($_GET['ajax']);

if (!checkPermission('exam_students')) {
    http_response_code(403);
    die('Access Denied.');
}

$service = new SbteRegistrationService($conn, $institution_id);
$input = $_GET;
if (!array_key_exists('session_id', $input) && $active_session_id > 0) {
    $input['session_id'] = $active_session_id;
}
$allowedPageSizes = [25, 50, 100, 250];
$perPage = (int)($input['per_page'] ?? 50);
if (!in_array($perPage, $allowedPageSizes, true)) $perPage = 50;
$page = max(1, (int)($input['page'] ?? 1));
$reportValidationError = '';
try {
    $report = $service->buildReport($input, $perPage, ($page - 1) * $perPage);
    $summaryInput = $input;
    $summaryInput['registration_status'] = 'all';
    $summaryReport = $service->buildReport($summaryInput, 50000);
    $report['summary'] = $summaryReport['summary'];
    $report['breakdown'] = $summaryReport['breakdown'];
} catch (InvalidArgumentException | DomainException $e) {
    $reportValidationError = $e->getMessage();
    $input = $active_session_id > 0 ? ['session_id' => $active_session_id] : [];
    $page = 1;
    $report = $service->buildReport($input, $perPage);
}
$page = $report['total'] > 0 ? intdiv((int)$report['offset'], $perPage) + 1 : 1;
$totalPages = max(1, (int)ceil((int)$report['total'] / $perPage));
$filterOptions = $service->getReportFilterOptions();
$filters = $report['filters'];
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$formatReportDate = static fn(?string $date): string => $date ? formatDisplayDate($date, $date) : '—';

if (!defined('CSP_NONCE')) {
    define('CSP_NONCE', $_SESSION['csp_nonce'] ?? '');
}

require __DIR__ . '/views/sbte_registration_reports/reports_layout.php';
ob_end_flush();
