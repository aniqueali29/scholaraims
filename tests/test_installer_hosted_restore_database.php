<?php

$source = (string) file_get_contents(__DIR__ . '/../install/index.php');
$checks = [
    'Existing databases are no longer rejected' => !str_contains($source, 'Target database already exists.'),
    'Installer first selects a host-created database' => str_contains($source, 'if (!$admin->select_db($db_name))'),
    'Installer tracks database ownership' => str_contains($source, '$databaseCreatedByInstaller = false;'),
    'Cleanup drops only installer-created databases' => preg_match('/if \(\$databaseCreatedByInstaller\) \{\s*\$admin->query\("DROP DATABASE IF EXISTS/', $source) === 1,
    'Database inspection fails closed' => str_contains($source, 'Could not verify that the target database is empty:'),
    'Restore still rejects non-empty databases' => str_contains($source, 'Target database is not empty.'),
];

$failed = 0;
foreach ($checks as $label => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $failed += $passed ? 0 : 1;
}

exit($failed === 0 ? 0 : 1);
