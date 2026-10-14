<?php

$root = dirname(__DIR__);
$installer = (string)file_get_contents($root . '/install/index.php');
$backup = (string)file_get_contents($root . '/includes/BackupEngine.php');
$migration = (string)file_get_contents($root . '/includes/migrations/MigrationRunner.php');
$overview = (string)file_get_contents($root . '/includes/BackupService.php');

$checks = [
    'APP_KEY is initialized before migrations' => strpos($installer, 'install_set_runtime_key($app_key);') < strpos($installer, 'MigrationRunner::run($conn)'),
    'Fresh install rejects non-empty databases' => str_contains($installer, 'Installation database is not empty.'),
    'Host-created empty databases are supported' => str_contains($installer, 'if (!$conn->select_db($db_name))'),
    'Failed install cleans verified-empty targets' => str_contains($installer, 'install_clear_verified_empty_database($freshDatabaseConnection)'),
    'Installer state changes require CSRF' => substr_count($installer, 'verify_installer_csrf();') >= 3,
    'Installer checks ZIP and zlib' => str_contains($installer, "class_exists('ZipArchive')") && str_contains($installer, "extension_loaded('zlib')"),
    'Unlimited PHP upload settings pass preflight' => str_contains($installer, 'return $limits === [] ? PHP_INT_MAX : min($limits);'),
    'Installer probes required database privileges' => str_contains($installer, 'probe_installer_database_privileges($conn)') && str_contains($installer, 'CREATE TRIGGER `{$trigger}`'),
    'Activation retry preserves installation identity' => str_contains($installer, 'config/install.pending.key') && str_contains($installer, '$licenseActivated'),
    'Installer has no remote font dependency' => !str_contains($installer, 'fonts.googleapis.com') && str_contains($installer, "font-family: 'Manrope'"),
    'Backup requires a non-empty SQL dump' => str_contains($backup, 'Database dump failed or produced an empty file.'),
    'Archive name includes unique job suffix' => str_contains($backup, '{$timestamp}-{$jobSuffix}.slbackup'),
    'Checksum is calculated after encryption' => strpos($backup, "hash_file('sha256', \$finalFilePath)") > strpos($backup, 'self::encryptArchive($archivePath, $finalFilePath)'),
    'Backup and restore share an operation lock' => substr_count($backup, 'self::acquireOperationLock();') >= 2,
    'Restore requires a trusted manifest' => str_contains($backup, 'Backup manifest is missing.') && str_contains($backup, '($manifest[\'format\'] ?? \'\') !== self::BACKUP_FORMAT'),
    'Restore has a maintenance guard' => str_contains($backup, 'storage' . "' . DIRECTORY_SEPARATOR . 'maintenance.lock"),
    'Restore is serialized independently' => str_contains($backup, "self::acquireNamedLock('restore.lock'"),
    'Writes are quiesced before recovery backup' => strpos($backup, '$maintenancePlaced = true;') < strpos($backup, '$recoveryPoint = self::executeJob('),
    'Daily failure lock can be reclaimed' => str_contains($backup, "status = 'failed' OR (status IN ('pending', 'running')"),
    'Scheduled health uses daily jobs' => str_contains($overview, "WHERE type = 'daily' ORDER BY id DESC LIMIT 1"),
    'Migration version recording fails closed' => str_contains($migration, 'if (!$recorded)') && str_contains($migration, 'Could not record migration'),
];

$failures = 0;
foreach ($checks as $label => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$passed) $failures++;
}

exit($failures === 0 ? 0 : 1);
