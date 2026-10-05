<?php
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../mailer.php';

try {
    $summary = LicenseMailService::processPending($l_conn, 25);
    $retention = LicenseMailService::applyRetention($l_conn);
    printf(
        "License mail worker: processed=%d accepted=%d failed=%d dead_letter=%d uncertain=%d events_deleted=%d messages_deleted=%d\n",
        $summary['processed'],
        $summary['provider_accepted'],
        $summary['failed'],
        $summary['dead_letter'],
        $summary['uncertain'],
        $retention['events_deleted'],
        $retention['messages_deleted']
    );
} catch (Throwable $e) {
    error_log('[Scholar Aims License Server] License mail worker failed: ' . license_mail_safe_error($e->getMessage()));
    fwrite(STDERR, "License mail worker failed.\n");
    exit(1);
}
