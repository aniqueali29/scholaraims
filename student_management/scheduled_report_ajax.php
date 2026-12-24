<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/bootstrap.php';
require_once __DIR__.'/../includes/ScheduledReportService.php';
requireLogin($_SERVER['REQUEST_URI'] ?? null,true);
$institution = requireInstitutionApproval($conn);
header('Cache-Control: private, no-store');
try {
    $reports = ScheduledReportService::current($conn,(int)$institution['id']);
    $report = $reports->snapshot((int)($_GET['id'] ?? 0));
    if (($_GET['format'] ?? '')==='xlsx') {
        require_once __DIR__.'/../includes/StudentFeePositionXlsxExportService.php';
        StudentFeePositionXlsxExportService::downloadScheduledSummary($report);
    }
    require __DIR__.'/views/scheduled_report_print.php';
} catch (Throwable $e) {
    http_response_code($e instanceof DomainException ? 403 : 500);
    echo 'This report is unavailable or has expired.';
}
