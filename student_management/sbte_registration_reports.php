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
$reportValidationError = '';
try {
    $report = $service->buildReport($input, 500);
    $summaryInput = $input;
    $summaryInput['registration_status'] = 'all';
    $summaryReport = $service->buildReport($summaryInput, 50000);
    $report['summary'] = $summaryReport['summary'];
    $report['breakdown'] = $summaryReport['breakdown'];
} catch (InvalidArgumentException | DomainException $e) {
    $reportValidationError = $e->getMessage();
    $input = $active_session_id > 0 ? ['session_id' => $active_session_id] : [];
    $report = $service->buildReport($input, 500);
}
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
