<?php
require_once __DIR__ . '/../connection/db_config.php';

function sms_worker_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    echo "[PASS] {$message}\n";
}

$root = dirname(__DIR__);
$worker = file_get_contents($root . '/tools/run_sms_queue_worker.php');
$endpoint = file_get_contents($root . '/student_management/sms_worker.php');
$footer = file_get_contents($root . '/student_management/views/layout/app_footer.php');
$monitor = file_get_contents($root . '/student_management/assets/js/sms_debug.js');
$messenger = file_get_contents($root . '/student_management/assets/js/app_messenger.js');
$smsSettingsView = file_get_contents($root . '/student_management/views/settings/institution_profile/tab_sms.php');
$smsMonitorKpi = file_get_contents($root . '/student_management/views/settings/sms_debug_kpi.php');
$smsMonitorLogs = file_get_contents($root . '/student_management/views/settings/sms_debug_logs.php');
$package = file_get_contents($root . '/tools/build_release_package.php');
$smsService = file_get_contents($root . '/includes/SmsService.php');
$mailService = file_get_contents($root . '/includes/Mail/MailService.php');
$messagingQueueService = file_get_contents($root . '/includes/MessagingQueueService.php');
$institutionProfile = file_get_contents($root . '/student_management/institution_profile.php');
$linuxScheduler = file_get_contents($root . '/tools/install_queue_workers.sh');
$installer = file_get_contents($root . '/install/index.php');

sms_worker_assert($worker !== false && str_contains($worker, 'dueInstitutionIds'), 'worker enumerates due tenants');
sms_worker_assert($worker !== false && str_contains($worker, 'acquireWorker'), 'worker uses singleton ownership');
sms_worker_assert($worker !== false && str_contains($worker, 'heartbeatWorker'), 'worker records a real heartbeat');
sms_worker_assert($endpoint !== false && str_contains($endpoint, 'system scheduler'), 'web processing endpoint is fail-closed');
sms_worker_assert($footer !== false && !str_contains($footer, 'app_sms_worker.js'), 'application footer does not load a browser worker');
sms_worker_assert($monitor !== false && !str_contains($monitor, 'process_sms_queue'), 'monitoring UI cannot dispatch the queue');
sms_worker_assert(!is_file($root . '/student_management/assets/js/app_sms_worker.js'), 'legacy browser worker asset is removed');
sms_worker_assert($messenger !== false && str_contains($messenger, 'idempotency_key: composeRequestKey'), 'custom compose retries reuse a stable idempotency key');
sms_worker_assert(
    $messenger !== false
        && str_contains($messenger, 'xhr.responseJSON.message')
        && str_contains($smsService, 'Email delivery failed. Check Email Center for details.'),
    'custom compose displays safe server delivery failures instead of reporting every HTTP error as unreachable'
);
sms_worker_assert(
    $smsService !== false
        && strpos($smsService, '$requestKey = trim') < strpos($smsService, "if (\$messaging_mode === 'email')")
        && str_contains($smsService, "['idempotency_key' => 'custom:' . \$requestKey]"),
    'custom email and messaging share the compose idempotency key'
);
sms_worker_assert(
    $mailService !== false
        && str_contains($mailService, '?int $institutionId = null, array $context = []')
        && str_contains($mailService, "], null, 'normal', \$context);"),
    'custom email forwards idempotency context to centralized delivery policy'
);
sms_worker_assert(
    $mailService !== false
        && str_contains($mailService, "if (!function_exists('exec'))")
        && str_contains($mailService, 'scheduled worker will process pending mail'),
    'restricted hosts without exec keep email queued for the autonomous scheduler'
);
$liveTestStart = strpos((string)$smsService, 'public static function runLiveTest');
$liveTestEnd = strpos((string)$smsService, 'public static function getSmsReportData', $liveTestStart ?: 0);
$liveTestSource = $liveTestStart !== false && $liveTestEnd !== false
    ? substr((string)$smsService, $liveTestStart, $liveTestEnd - $liveTestStart)
    : '';
sms_worker_assert(
    str_contains($liveTestSource, "'diagnostic'")
        && str_contains($liveTestSource, 'MessagingQueueService::enqueue(')
        && str_contains($liveTestSource, "self::processSmsQueue(\$conn, \$institution_id, \$settings, 1, 'diagnostic')")
        && !str_contains($liveTestSource, 'sendSmsGateApp(')
        && !str_contains($liveTestSource, 'sendTwilioSMS('),
    'live messaging diagnostics use the durable outbox instead of calling providers directly'
);
sms_worker_assert(
    $messagingQueueService !== false && str_contains($messagingQueueService, "'diagnostic', 'general'"),
    'diagnostic is an explicit messaging source'
);
sms_worker_assert(
    $institutionProfile !== false
        && str_contains($institutionProfile, "'institution_profile_test_message', 3, 600"),
    'live messaging diagnostics are rate limited per tenant and operator'
);
sms_worker_assert($smsSettingsView !== false && str_contains($smsSettingsView, "'Worker', \$workerStatus"), 'GUI settings display real scheduler heartbeat health');
sms_worker_assert($smsMonitorKpi !== false && str_contains($smsMonitorKpi, 'No healthy worker heartbeat'), 'SMS Monitor reports a stopped scheduler instead of claiming the dispatcher is processing');
sms_worker_assert($smsMonitorLogs !== false && str_contains($smsMonitorLogs, "\$msg['safe_error_code']"), 'SMS Monitor exposes safe provider failure codes');
sms_worker_assert(
    $smsService !== false
        && str_contains($smsService, "!empty(\$msg['provider_message_id']) && !empty(\$msg['accepted_at'])")
        && str_contains($smsService, "'-retry-' . max(1, (int)(\$msg['attempts'] ?? 1))")
        && str_contains($smsService, 'provider_message_id = ?'),
    'manual retry after a final provider outcome uses a fresh SMS Gate dispatch ID'
);
sms_worker_assert(
    $package !== false
        && str_contains($package, 'run_sms_queue_worker')
        && str_contains($package, 'install_sms_queue_scheduler'),
    'release package includes worker and scheduler installer'
);
sms_worker_assert(
    $linuxScheduler !== false
        && str_contains($linuxScheduler, '# ScholarAIMS Email Queue Worker')
        && str_contains($linuxScheduler, '# ScholarAIMS Messaging Queue Worker')
        && str_contains($linuxScheduler, '| crontab -'),
    'Linux installer provisions both autonomous workers in the hosting user crontab'
);
sms_worker_assert(
    $installer !== false
        && str_contains($installer, 'install_provision_queue_workers()')
        && str_contains($installer, 'Automatic worker setup was blocked by this host.'),
    'GUI installation attempts worker provisioning and reports a blocked host clearly'
);

$directWriters = [];
$scanRoots = [$root . '/includes', $root . '/student_management', $root . '/api'];
foreach ($scanRoots as $scanRoot) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($scanRoot, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') continue;
        $path = $file->getPathname();
        if (str_ends_with(str_replace('\\', '/', $path), '/includes/MessagingQueueService.php')) continue;
        $source = file_get_contents($path);
        if ($source !== false && preg_match('/\b(?:INSERT\s+INTO|REPLACE\s+INTO)\s+`?sms_queue`?/i', $source)) {
            $directWriters[] = str_replace($root . DIRECTORY_SEPARATOR, '', $path);
        }
    }
}
sms_worker_assert($directWriters === [], 'all production queue writes use MessagingQueueService');

$directDeletes = [];
$directProviders = [];
foreach ($scanRoots as $scanRoot) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($scanRoot, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') continue;
        $path = str_replace('\\', '/', $file->getPathname());
        $source = file_get_contents($file->getPathname());
        if ($source === false) continue;
        if (!str_ends_with($path, '/includes/SmsService.php')
            && !str_contains($path, '/includes/migrations/')
            && preg_match('/\bDELETE\s+FROM\s+`?sms_queue`?/i', $source)) {
            $directDeletes[] = $path;
        }
        if (!str_ends_with($path, '/includes/sms_helper.php')
            && (str_contains($source, 'api.twilio.com') || str_contains($source, 'api.sms-gate.app/3rdparty'))) {
            $directProviders[] = $path;
        }
    }
}
sms_worker_assert($directDeletes === [], 'feature code cannot erase messaging outbox evidence directly');
sms_worker_assert($directProviders === [], 'provider HTTP endpoints are confined to the messaging adapter');

echo "SMS worker operations checks passed.\n";
