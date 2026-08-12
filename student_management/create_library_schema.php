<?php
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once '../connection/db_config.php';
require_once '../includes/migrations/MigrationRunner.php';

echo MigrationRunner::run($conn)
    ? "Migration pipeline complete.\n"
    : "Migration pipeline failed. Check PHP error logs.\n";
