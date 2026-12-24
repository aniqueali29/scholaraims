<?php
require_once __DIR__ . '/cli_only.php';
/**
 * Process pending queued emails.
 *
 * Usage:
 *   php tools/run_email_queue_worker.php 100
 *   php tools/run_email_queue_worker.php 100 --daemon
 *   php tools/run_email_queue_worker.php --reports-only
 */
require_once __DIR__ . '/../connection/db_config.php';

function runScheduledReportBatch(mysqli $conn): bool
{
    try {
        require_once __DIR__.'/../includes/ScheduledReportService.php';
        $reportCount = ScheduledReportService::tick($conn);
        echo "Scheduled reports processed: {$reportCount}\n";
        return true;
    } catch (Throwable $e) {
        error_log('[SCHEDULED_REPORT_WORKER_FAILED] '.get_class($e));
        return false;
    }
}

// Report schedules have their own transactional claims, independent of mail transport.
if (in_array('--reports-only', $argv ?? [], true)) {
    exit(runScheduledReportBatch($conn) ? 0 : 1);
}

require_once __DIR__ . '/../includes/email_service.php';
require_once __DIR__ . '/../includes/SecurityAlertService.php';
require_once __DIR__ . '/run_provisional_expiry_worker.php';

$limit = isset($argv[1]) ? (int)$argv[1] : 3;
$daemon = in_array('--daemon', $argv ?? [], true);
$daemonWindowSeconds = 45; // Leave margin before the one-minute scheduler recurrence.
$ownerToken = bin2hex(random_bytes(32));
if (!MailQueue::acquireWorker($conn, $ownerToken)) {
    echo "Email queue worker is already active.\n";
    exit(0);
}

try {
    MailQueue::applyRetention($conn);
} catch (Throwable $e) {
    $error = MailLogger::safeErrorMessage($e->getMessage()) ?? 'Email retention cleanup failed.';
    MailQueue::releaseWorker($conn, $ownerToken, $error);
    fwrite(STDERR, $error . PHP_EOL);
    exit(1);
}

$started = time();
$result = ['processed' => 0, 'sent' => 0, 'failed' => 0];
$totals = $result;
$workerError = null;
$reportsOk = runScheduledReportBatch($conn);
try {
    $securityDispatch = (new SecurityAlertService($conn))->dispatchPending(min(20, max(1, $limit)));
} catch (Throwable $e) {
    $securityDispatch = ['processed' => 0, 'accepted' => 0, 'failed' => 1];
    error_log('[SECURITY_ALERT_EMAIL_DISPATCH_FAILED] ' . $e->getMessage());
}
do {
    $result = EmailService::processQueue($conn, $limit);
    foreach (['processed', 'sent', 'failed'] as $field) {
        $totals[$field] += (int)($result[$field] ?? 0);
    }
    $workerError = !empty($result['error']) ? (string)$result['error'] : null;
    MailQueue::heartbeatWorker($conn, $ownerToken, (int)($result['processed'] ?? 0), $workerError);
    if ($workerError !== null || !$daemon) break;
    sleep(5);
} while ((time() - $started) < $daemonWindowSeconds);

MailQueue::releaseWorker($conn, $ownerToken, $workerError);
(new SecurityAlertService($conn))->reconcileEmailStates(200);
$admissionMaintenance = runAdmissionMaintenance($conn);
if (empty($admissionMaintenance['success'])) {
    error_log('[ADMISSION_MAINTENANCE_FAILED] ' . implode(' | ', $admissionMaintenance['errors'] ?? []));
}

echo "Email queue processed: {$totals['processed']} | sent: {$totals['sent']} | failed: {$totals['failed']}\n";
echo "Security alerts processed: {$securityDispatch['processed']} | accepted: {$securityDispatch['accepted']} | failed: {$securityDispatch['failed']}\n";
echo "Admission maintenance: provisional expired {$admissionMaintenance['expired']} | manual review {$admissionMaintenance['manual_review']} | transfer reservations cancelled {$admissionMaintenance['cancelled_transfers']}\n";
if ($workerError !== null) {
    echo "Error: {$workerError}\n";
    exit(1);
}
if (!$reportsOk) exit(1);
