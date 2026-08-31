<?php
require_once __DIR__ . '/cli_only.php';
/**
 * Process pending queued emails.
 *
 * Usage:
 *   php tools/run_email_queue_worker.php 100
 */
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/email_service.php';

$limit = isset($argv[1]) ? (int)$argv[1] : 50;
$result = EmailService::processQueue($conn, $limit);

echo "Email queue processed: {$result['processed']} | sent: {$result['sent']} | failed: {$result['failed']}\n";
if (!empty($result['error'])) {
    echo "Error: {$result['error']}\n";
    exit(1);
}
