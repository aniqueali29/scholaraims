<?php
/**
 * Creates, migrates, tests, and always removes the isolated lifecycle database.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$root = dirname(__DIR__);
require_once $root . '/includes/EnvLoader.php';
$envPath = EnvLoader::getEnvPath($root . '/.env');
if ($envPath) EnvLoader::load($envPath);
$dbHost = (string)($_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: '127.0.0.1');
$dbPort = (int)($_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: 3306);
$dbUser = (string)($_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root');
$dbPass = (string)($_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '');
$targetDb = 'scholaraims_lifecycle_test_' . getmypid() . '_' . bin2hex(random_bytes(3));
$php = PHP_BINARY;
$steps = [
    'Create isolated database' => $root . '/tools/setup_lifecycle_test_db.php --database=' . $targetDb,
    'Apply current migrations' => $root . '/tools/run_database_migrations.php --database=' . $targetDb,
    'Seed lifecycle fixtures' => __DIR__ . '/setup_admission_lifecycle_matrix.php',
    'Lifecycle transitions' => __DIR__ . '/test_admission_lifecycle_suite.php',
    'Lifecycle regressions' => __DIR__ . '/test_admission_lifecycle_regression.php',
    'Lifecycle RBAC' => __DIR__ . '/test_lifecycle_rbac_security.php',
    'Refund concurrency and replay safety' => __DIR__ . '/test_admission_refund_concurrency.php',
    'Historical correction and linked readmission' => __DIR__ . '/test_historical_lifecycle_correction.php',
    'Admission credit transfer and replay safety' => __DIR__ . '/test_admission_credit_transfer.php',
    'Lifecycle tenant isolation' => __DIR__ . '/test_lifecycle_multitenancy.php',
];

putenv('LIFECYCLE_TEST_DB=' . $targetDb);
if ((string)getenv('APP_KEY') === '') {
    putenv('APP_KEY=DEV_TEST_LIFECYCLE_AUDIT_KEY_0123456789ABCDEF');
}

$exitCode = 0;

try {
    foreach ($steps as $label => $script) {
        echo "\n=== {$label} ===\n";
        $command = escapeshellarg($php) . ' ' . $script;
        passthru($command, $stepCode);
        if ($stepCode !== 0) {
            throw new RuntimeException("{$label} failed with exit code {$stepCode}.");
        }
    }
} catch (Throwable $e) {
    fwrite(STDERR, "\n[FAIL] {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    $server = @new mysqli($dbHost, $dbUser, $dbPass, '', $dbPort);
    if ($server->connect_error) {
        fwrite(STDERR, "[FAIL] Could not remove {$targetDb}: {$server->connect_error}\n");
        $exitCode = 1;
    } else {
        $escapedDb = str_replace('`', '``', $targetDb);
        if (!$server->query("DROP DATABASE IF EXISTS `{$escapedDb}`")) {
            fwrite(STDERR, "[FAIL] Could not remove {$targetDb}: {$server->error}\n");
            $exitCode = 1;
        } else {
            echo "\n[PASS] Removed isolated database {$targetDb}.\n";
        }
        $server->close();
    }
}

exit($exitCode);
