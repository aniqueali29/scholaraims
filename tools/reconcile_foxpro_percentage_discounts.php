<?php
declare(strict_types=1);

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/FoxProPercentageDiscountReconciliationService.php';

$options = getopt('', [
    'institution-id:', 'admission-source::', 'fee-source::',
    'expected-count::', 'expected-hash::', 'backup-file::', 'execute',
]);
$institutionId = (int)($options['institution-id'] ?? 0);
$config = require __DIR__ . '/migration_config.php';
$sourceDirectory = rtrim((string)$config['source_directory'], '\\/');
$admissionSource = (string)($options['admission-source'] ?? ($sourceDirectory . DIRECTORY_SEPARATOR . 'addmition.dbf'));
$feeSource = (string)($options['fee-source'] ?? ($sourceDirectory . DIRECTORY_SEPARATOR . 'fee.dbf'));

if ($institutionId <= 0 || !is_file($admissionSource) || !is_file($feeSource)) {
    fwrite(STDERR, "Valid --institution-id, admission DBF, and fee DBF are required.\n");
    exit(2);
}

$service = new FoxProPercentageDiscountReconciliationService($conn, $institutionId, $admissionSource, $feeSource);
try {
    $preview = $service->preview();
} catch (Throwable $e) {
    fwrite(STDERR, "Preview failed: {$e->getMessage()}\n");
    exit(1);
}

echo "FoxPro percentage-discount reconciliation\n";
echo 'Mode: ' . (isset($options['execute']) ? 'EXECUTE' : 'DRY-RUN') . "\n";
foreach (['target_count', 'already_correct_count', 'repair_count', 'blocker_count', 'discount_to_record', 'preview_hash'] as $key) {
    echo "$key: {$preview[$key]}\n";
}
foreach ($preview['repairs'] as $row) {
    echo "REPAIR {$row['source_term']} {$row['roll_no']} | discount {$row['discount']} | {$row['policy']['name']}\n";
}
foreach ($preview['blockers'] as $row) {
    echo 'BLOCKER ' . ($row['term'] ?? $row['source_term'] ?? '') . ' ' . ($row['roll_no'] ?? '') . ' | ' . ($row['reason'] ?? 'Unknown') . "\n";
}

if (!isset($options['execute'])) {
    echo "Dry-run only. No records changed.\n";
    exit(0);
}

$expectedCount = (int)($options['expected-count'] ?? -1);
$expectedHash = trim((string)($options['expected-hash'] ?? ''));
$backupFile = trim((string)($options['backup-file'] ?? ''));
if ($expectedCount < 0 || !preg_match('/^[a-f0-9]{64}$/i', $expectedHash)
    || !is_file($backupFile) || filesize($backupFile) < 1024 * 1024) {
    fwrite(STDERR, "Execute requires exact --expected-count, --expected-hash, and an existing SQL --backup-file of at least 1 MB.\n");
    exit(2);
}

$manifest = [
    'created_at' => date(DATE_ATOM),
    'database' => $conn->query('SELECT DATABASE()')->fetch_row()[0] ?? '',
    'backup_file' => realpath($backupFile),
    'backup_sha256' => hash_file('sha256', $backupFile),
    'preview' => $preview,
];
$directory = dirname(__DIR__) . '/storage/backups';
if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
    throw new RuntimeException('Could not create manifest directory.');
}
$manifestPath = $directory . '/foxpro_percentage_discounts_' . date('Ymd_His') . '.json';
if (file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
    throw new RuntimeException('Could not write reconciliation manifest.');
}

$result = $service->apply($expectedHash, $expectedCount, 'system-cli');
if (($result['status'] ?? '') !== 'success') {
    fwrite(STDERR, 'Reconciliation failed: ' . ($result['message'] ?? 'unknown') . "\n");
    exit(1);
}
echo "Committed. Manifest: $manifestPath\n";
echo "Captured cash unchanged: {$result['captured_cash_after']}\n";
