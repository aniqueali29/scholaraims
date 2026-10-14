<?php
require_once __DIR__ . '/cli_only.php';
/**
 * Process pending queued emails.
 *
 * Usage:
 *   php tools/run_email_queue_worker.php 100
 *   php tools/run_email_queue_worker.php 100 --daemon
 */
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/email_service.php';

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

echo "Email queue processed: {$totals['processed']} | sent: {$totals['sent']} | failed: {$totals['failed']}\n";
if ($workerError !== null) {
    echo "Error: {$workerError}\n";
    exit(1);
}
