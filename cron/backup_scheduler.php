<?php
/**
 * CRON JOB: ScholarAIMS Smart Backup Scheduler
 * Run every 15-30 minutes.
 * Command: php /path/to/scholaraims/cron/backup_scheduler.php
 */

require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/BackupEngine.php');

$secure_token = $_ENV['CRON_TOKEN'] ?? getenv('CRON_TOKEN') ?: '';
if ($secure_token === '' && defined('APP_ENCRYPTION_KEY') && APP_ENCRYPTION_KEY !== '') {
    $secure_token = hash('sha256', 'cron_backup_scheduler_' . APP_ENCRYPTION_KEY);
}
if (php_sapi_name() !== 'cli' && ($secure_token === '' || !is_string($_GET['token'] ?? null) || !hash_equals($secure_token, $_GET['token']))) {
    http_response_code(403);
    die("Access Denied.");
}

$result = BackupEngine::smartSchedulerTrigger($conn, 'cron');
$triggered = !empty($result);

if (php_sapi_name() !== 'cli') {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'triggered' => $triggered,
        'message' => $triggered ? 'Automated backup completed.' : 'No automated backup due.'
    ]);
    exit;
}

echo $triggered ? "Backup Scheduler: automated backup completed.\n" : "Backup Scheduler: no backup due.\n";

