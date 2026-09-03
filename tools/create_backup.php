<?php
/**
 * ScholarAIMS CLI Backup Generator
 * 
 * Generates an encrypted AES-256 (SA_ENC_V1) backup archive on demand
 * for administrative maintenance, cron routines, and automated release gates.
 * 
 * Usage:
 *   php tools/create_backup.php
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/BackupEngine.php';

$jobToken = bin2hex(random_bytes(16));
echo "Generating fresh encrypted backup (job token: {$jobToken})...\n";
$res = BackupEngine::executeJob($jobToken, $conn, true, false, false);

if (!empty($res['success'])) {
    echo "[PASS] Backup created successfully: " . ($res['file'] ?? 'unknown') . "\n";
    exit(0);
} else {
    echo "[FAIL] Backup failed: " . ($res['message'] ?? 'unknown error') . "\n";
    exit(1);
}
