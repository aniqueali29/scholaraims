<?php
/**
 * Creates, migrates, tests, and always removes the isolated lifecycle database.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$root = dirname(__DIR__);
$targetDb = 'scholaraims_lifecycle_test_' . getmypid() . '_' . bin2hex(random_bytes(3));
$php = PHP_BINARY;
$steps = [
    'Create isolated database' => $root . '/tools/setup_lifecycle_test_db.php --database=' . $targetDb,
    'Apply current migrations' => $root . '/tools/run_database_migrations.php --database=' . $targetDb,
    'Seed lifecycle fixtures' => __DIR__ . '/setup_admission_lifecycle_matrix.php',
    'Lifecycle transitions' => __DIR__ . '/test_admission_lifecycle_suite.php',
    'Lifecycle regressions' => __DIR__ . '/test_admission_lifecycle_regression.php',
    'Lifecycle RBAC' => __DIR__ . '/test_lifecycle_rbac_security.php',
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
    $server = @new mysqli('localhost', 'root', '');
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
