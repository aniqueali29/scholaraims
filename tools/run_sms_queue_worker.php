<?php
require_once __DIR__ . '/cli_only.php';
/**
 * Process due SMS and WhatsApp work for every approved tenant.
 *
 * Usage:
 *   php tools/run_sms_queue_worker.php 10
 *   php tools/run_sms_queue_worker.php 10 --daemon
 */
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/SmsService.php';
require_once __DIR__ . '/../includes/AnnouncementService.php';

$perTenantLimit = isset($argv[1]) ? max(1, min(100, (int)$argv[1])) : 10;
$daemon = in_array('--daemon', $argv ?? [], true);
$daemonWindowSeconds = 45;
$ownerToken = bin2hex(random_bytes(32));

if (!SmsService::acquireWorker($conn, $ownerToken)) {
    echo "Messaging queue worker is already active.\n";
    exit(0);
}

$totals = ['tenants' => 0, 'broadcasts' => 0, 'expanded' => 0, 'claimed' => 0, 'accepted' => 0, 'failed' => 0, 'reconciled' => 0, 'redacted' => 0];
$workerError = null;
$started = time();

try {
    do {
        $cycleProcessed = 0;
        $institutionIds = SmsService::dueInstitutionIds($conn);
        foreach ($institutionIds as $institutionId) {
            $settings = SmsService::getInstitutionSettings($conn, $institutionId) ?: [];
            $broadcast = AnnouncementService::processBroadcastJobs($conn, $institutionId, $settings, 100);
            $totals['broadcasts'] += (int)($broadcast['processed'] ?? 0);
            $totals['expanded'] += (int)($broadcast['queued'] ?? 0);
            $result = $settings
                ? SmsService::processSmsQueue($conn, $institutionId, $settings, $perTenantLimit)
                : ['batch_size' => 0, 'processed' => 0, 'failed' => 0];
            $totals['tenants']++;
            $totals['claimed'] += (int)($result['batch_size'] ?? 0);
            $totals['accepted'] += (int)($result['processed'] ?? 0);
            $totals['failed'] += (int)($result['failed'] ?? 0);
            $reconcile = $settings
                ? SmsService::reconcileProviderStatuses($conn, $institutionId, $settings, 10)
                : ['updated' => 0];
            $totals['reconciled'] += (int)($reconcile['updated'] ?? 0);
            $totals['redacted'] += SmsService::applyRetention($conn, $institutionId);
            $cycleProcessed += (int)($result['batch_size'] ?? 0) + (int)($broadcast['processed'] ?? 0);
            SmsService::heartbeatWorker($conn, $ownerToken, (int)($result['batch_size'] ?? 0) + (int)($reconcile['updated'] ?? 0));
        }
        if (!$institutionIds) SmsService::heartbeatWorker($conn, $ownerToken, 0);
        if (!$daemon) break;
        sleep($cycleProcessed > 0 ? 2 : 5);
    } while ((time() - $started) < $daemonWindowSeconds);
} catch (Throwable $e) {
    $workerError = $e->getMessage();
    SmsService::heartbeatWorker($conn, $ownerToken, 0, $workerError);
}

SmsService::releaseWorker($conn, $ownerToken, $workerError);
echo "Messaging queue worker: tenants={$totals['tenants']} broadcasts={$totals['broadcasts']} expanded={$totals['expanded']} claimed={$totals['claimed']} accepted={$totals['accepted']} failed={$totals['failed']} reconciled={$totals['reconciled']} redacted={$totals['redacted']}\n";
if ($workerError !== null) {
    fwrite(STDERR, "Worker error: " . mb_substr($workerError, 0, 500) . PHP_EOL);
    exit(1);
}
