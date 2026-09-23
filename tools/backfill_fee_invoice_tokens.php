<?php
/**
 * Backfills missing secure print tokens for legacy/imported fee invoices.
 *
 * Usage:
 *   php tools/backfill_fee_invoice_tokens.php --dry-run
 *   php tools/backfill_fee_invoice_tokens.php --execute
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$institutionId = 1;
$isExecute = in_array('--execute', $argv, true);

function verifyRecentInvoiceTokenBackup(): array {
    $backupDir = dirname(__DIR__) . '/backups';
    $files = glob($backupDir . '/scholaraims_*.sql') ?: [];
    $best = null;
    $bestTime = 0;

    foreach ($files as $file) {
        if (!preg_match('/^scholaraims_(canonical|prod_backup)_.*\.sql$/i', basename($file))) {
            continue;
        }
        $mtime = filemtime($file);
        if ($mtime > $bestTime) {
            $best = $file;
            $bestTime = $mtime;
        }
    }

    if (!$best) {
        return ['ok' => false, 'error' => 'No recent canonical/prod backup found in backups/.'];
    }

    $ageHours = (time() - $bestTime) / 3600;
    $sizeBytes = filesize($best);
    if ($ageHours > 24) {
        return ['ok' => false, 'error' => 'Newest backup is older than 24 hours: ' . basename($best)];
    }
    if ($sizeBytes < 1024 * 1024) {
        return ['ok' => false, 'error' => 'Newest backup is smaller than 1MB: ' . basename($best)];
    }

    return ['ok' => true, 'file' => basename($best), 'age_hours' => round($ageHours, 2), 'size_mb' => round($sizeBytes / 1024 / 1024, 2)];
}

$backup = verifyRecentInvoiceTokenBackup();
if (!$backup['ok']) {
    fwrite(STDERR, "FATAL BACKUP GUARD ERROR: {$backup['error']}\n");
    exit(1);
}

$countRes = $conn->query("SELECT COUNT(*) AS cnt FROM fee_invoices WHERE institution_id = {$institutionId} AND (token IS NULL OR token = '')");
$missingCount = (int)$countRes->fetch_assoc()['cnt'];

echo "Fee invoice token backfill\n";
echo "Mode: " . ($isExecute ? "EXECUTE" : "DRY-RUN") . "\n";
echo "Backup: {$backup['file']} ({$backup['size_mb']} MB, {$backup['age_hours']}h old)\n";
echo "Missing tokens: {$missingCount}\n";

if ($missingCount === 0) {
    echo "Nothing to backfill.\n";
    exit(0);
}

if (!$isExecute) {
    echo "Dry-run only. Re-run with --execute to write tokens.\n";
    exit(0);
}

$idsRes = $conn->query("SELECT id FROM fee_invoices WHERE institution_id = {$institutionId} AND (token IS NULL OR token = '') ORDER BY id ASC");
$existingRes = $conn->query("SELECT token FROM fee_invoices WHERE token IS NOT NULL AND token <> ''");
$used = [];
while ($row = $existingRes->fetch_assoc()) {
    $used[$row['token']] = true;
}

$stmt = $conn->prepare("UPDATE fee_invoices SET token = ? WHERE id = ? AND institution_id = ? AND (token IS NULL OR token = '')");
$conn->begin_transaction();

try {
    $updated = 0;
    while ($row = $idsRes->fetch_assoc()) {
        $id = (int)$row['id'];
        do {
            $token = bin2hex(random_bytes(32));
        } while (isset($used[$token]));
        $used[$token] = true;

        $stmt->bind_param('sii', $token, $id, $institutionId);
        if (!$stmt->execute()) {
            throw new RuntimeException("Failed updating invoice {$id}: " . $stmt->error);
        }
        $updated += $stmt->affected_rows;
    }

    $verifyRes = $conn->query("SELECT COUNT(*) AS cnt FROM fee_invoices WHERE institution_id = {$institutionId} AND (token IS NULL OR token = '')");
    $remaining = (int)$verifyRes->fetch_assoc()['cnt'];
    if ($remaining !== 0 || $updated !== $missingCount) {
        throw new RuntimeException("Verification failed. Updated {$updated}, expected {$missingCount}, remaining {$remaining}.");
    }

    $dupRes = $conn->query("SELECT token, COUNT(*) AS cnt FROM fee_invoices WHERE token IS NOT NULL AND token <> '' GROUP BY token HAVING cnt > 1 LIMIT 1");
    if ($dupRes->num_rows > 0) {
        throw new RuntimeException("Verification failed. Duplicate token detected.");
    }

    $conn->commit();
    logAdminAction($conn, $institutionId, 'system-cli', 'FEE_INVOICE_TOKEN_BACKFILL', "Backfilled {$updated} missing fee invoice print tokens.");
    echo "Backfilled tokens: {$updated}\n";
    echo "Remaining missing tokens: 0\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "FATAL: " . $e->getMessage() . "\n");
    exit(1);
}
