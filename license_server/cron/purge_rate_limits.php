<?php

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../config.php';

try {
    $l_conn->query("DELETE FROM license_rate_limits WHERE updated_at < DATE_SUB(NOW(), INTERVAL 2 DAY)");
    $l_conn->query("DELETE FROM api_logs WHERE request_time < DATE_SUB(NOW(), INTERVAL 7 DAY)");
    echo "Rate-limit logs purged.\n";
} catch (Throwable $e) {
    error_log('[Scholar Aims] rate-limit purge failed: ' . $e->getMessage());
    exit(1);
}
