<?php

require_once __DIR__ . '/cli_only.php';
require_once dirname(__DIR__) . '/connection/db_config.php';
require_once dirname(__DIR__) . '/includes/FeeArrangementReconciliationService.php';

$options = getopt('', [
    'institution-id:', 'session-id:', 'expected-count::', 'expected-hash::',
    'backup-file::', 'execute', 'export-review', 'help',
]);
if (isset($options['help'])) {
    echo "Incremental Fee Arrangement Reconciliation\n\n";
    echo "Dry-run:\n  php tools/reconcile_incremental_fee_arrangements.php --institution-id=1 --session-id=3\n\n";
    echo "Export manual review package:\n  php tools/reconcile_incremental_fee_arrangements.php --institution-id=1 --session-id=1 --export-review\n\n";
    echo "Execute (requires a verified SQL backup and exact dry-run gates):\n";
    echo "  php tools/reconcile_incremental_fee_arrangements.php --institution-id=1 --session-id=3 --expected-count=N --expected-hash=SHA256 --backup-file=C:\\path\\backup.sql --execute\n";
    exit(0);
}

$institutionId = (int)($options['institution-id'] ?? 0);
$sessionId = (int)($options['session-id'] ?? 0);
$execute = isset($options['execute']);
if ($institutionId <= 0 || $sessionId <= 0) {
    fwrite(STDERR, "A positive --institution-id and --session-id are required.\n");
    exit(2);
}

$service = new FeeArrangementReconciliationService($conn, $institutionId, $sessionId);
try {
    $preview = $service->preview();
} catch (Throwable $e) {
    fwrite(STDERR, "Preview failed: {$e->getMessage()}\n");
    exit(1);
}

echo "Incremental fee arrangement reconciliation\n";
echo 'Mode: ' . ($execute ? 'EXECUTE' : 'DRY-RUN') . "\n";
echo "Institution: {$institutionId}; session: {$sessionId}\n";
echo "Safe candidates: {$preview['candidate_count']}\n";
echo "Already reconciled: {$preview['already_reconciled_count']}\n";
echo "Manual review: {$preview['review_count']}\n";
echo "Superseded zero-payment invoices to retire: {$preview['retire_invoice_count']}\n";
echo "Contract total: Rs. " . number_format((float)$preview['contract_total'], 2) . "\n";
echo "Preserved paid total: Rs. " . number_format((float)$preview['paid_total'], 2) . "\n";
echo "Preview hash: {$preview['preview_hash']}\n";

foreach (array_slice($preview['candidates'], 0, 12) as $row) {
    echo "  SAFE {$row['roll_no']} | {$row['student_name']} | contract Rs. "
        . number_format((float)$row['contract_net'], 2) . ' | paid Rs. '
        . number_format((float)$row['paid_total'], 2) . ' | retire '
        . count($row['retire_invoices']) . "\n";
}
foreach (array_slice($preview['manual_review'], 0, 20) as $row) {
    echo "  REVIEW {$row['roll_no']} | {$row['student_name']} | {$row['reason']}\n";
}

if (isset($options['export-review'])) {
    $reviewDir = dirname(__DIR__) . '/storage/backups';
    if (!is_dir($reviewDir) && !mkdir($reviewDir, 0750, true) && !is_dir($reviewDir)) {
        fwrite(STDERR, "Could not create the manual-review export directory.\n");
        exit(1);
    }
    $stamp = date('Ymd_His');
    $reviewPath = $reviewDir . "/fee_arrangement_manual_review_{$institutionId}_{$sessionId}_{$stamp}.csv";
    $handle = fopen($reviewPath, 'xb');
    if ($handle === false) {
        fwrite(STDERR, "Could not create the manual-review CSV.\n");
        exit(1);
    }
    $safeCell = static function (mixed $value): string {
        $value = str_replace(["\r", "\n"], ' ', trim((string)$value));
        return preg_match('/^[=+\-@\t]/', $value) ? "'" . $value : $value;
    };
    $reviewGuidance = static function (string $reason): array {
        if ($reason === 'No recognizable imported package invoices were found.') {
            return ['missing_package_invoice_evidence', 'Verify session fee package, receipts/payment allocations, approved concession, and admission remarks.'];
        }
        if (preg_match('/^Academic-year \d+ invoice \d+ is outside the active package/', $reason)) {
            return ['cross_year_invoice_evidence', 'Confirm whether the cited invoice is a valid prepayment for another academic year; do not move it without documentary evidence.'];
        }
        if ($reason === 'No tuition obligation remains after admission allocation.') {
            return ['tuition_obligation_conflict', 'Verify the admission/tuition split, concession approval, and whether the assigned tuition package is correct.'];
        }
        if ($reason === 'No current-year package invoice matches the active assignments.') {
            return ['current_year_invoice_missing', 'Verify the current academic-year package, payment receipts, and any valid cross-year prepayment.'];
        }
        if ($reason === 'Imported package total cannot be reconciled to the assigned package total.') {
            return ['package_total_conflict', 'Reconcile the approved package, concessions, invoice totals, and captured receipts before deciding the contract value.'];
        }
        return ['other_manual_review', 'Review the complete student ledger, package assignments, concessions, receipts, and remarks.'];
    };
    fputcsv($handle, [
        'student_id', 'session_id', 'roll_no', 'student_name', 'review_category',
        'review_reason', 'required_evidence', 'source_preview_hash',
        'accounts_decision', 'approved_contract_net', 'recurring_amount',
        'installment_count', 'next_due_date', 'promise_due_date',
        'approval_reference', 'reviewer_notes',
    ]);
    foreach ($preview['manual_review'] as $row) {
        [$category, $requiredEvidence] = $reviewGuidance((string)$row['reason']);
        fputcsv($handle, [
            (int)$row['student_id'],
            $sessionId,
            $safeCell($row['roll_no']),
            $safeCell($row['student_name']),
            $category,
            $safeCell($row['reason']),
            $requiredEvidence,
            $preview['preview_hash'],
            '', '', '', '', '', '', '', '',
        ]);
    }
    fclose($handle);
    $reviewHash = hash_file('sha256', $reviewPath);
    $manifestPath = substr($reviewPath, 0, -4) . '.json';
    $manifest = [
        'created_at' => date(DATE_ATOM),
        'database' => $conn->query('SELECT DATABASE()')->fetch_row()[0] ?? '',
        'institution_id' => $institutionId,
        'session_id' => $sessionId,
        'preview_hash' => $preview['preview_hash'],
        'manual_review_count' => $preview['review_count'],
        'csv_file' => basename($reviewPath),
        'csv_sha256' => $reviewHash,
        'allowed_accounts_decisions' => ['installments', 'deferred', 'one_time', 'keep_manual_review'],
        'required_rule' => 'Blank or ambiguous decisions must not be applied. Every actionable row requires approved_contract_net, approval_reference, reviewer_notes, and the schedule fields required by its decision.',
    ];
    if (file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
        unlink($reviewPath);
        fwrite(STDERR, "Could not create the manual-review manifest.\n");
        exit(1);
    }
    echo "Manual-review CSV: {$reviewPath}\n";
    echo "Manual-review rows: {$preview['review_count']}\n";
    echo "Manual-review CSV SHA-256: {$reviewHash}\n";
    echo "Manual-review manifest: {$manifestPath}\n";
}

if (!$execute) {
    echo "Dry-run only. No records were changed.\n";
    exit(0);
}

$expectedCount = isset($options['expected-count']) ? (int)$options['expected-count'] : -1;
$expectedHash = trim((string)($options['expected-hash'] ?? ''));
$backupFile = trim((string)($options['backup-file'] ?? ''));
if ($expectedCount < 0 || !preg_match('/^[a-f0-9]{64}$/i', $expectedHash)) {
    fwrite(STDERR, "--execute requires the exact --expected-count and --expected-hash from this dry-run.\n");
    exit(2);
}
if ($backupFile === '' || !is_file($backupFile) || filesize($backupFile) < 1024 * 1024) {
    fwrite(STDERR, "--execute requires an existing SQL --backup-file of at least 1 MB.\n");
    exit(2);
}

$backupHash = hash_file('sha256', $backupFile);
$manifestDir = dirname(__DIR__) . '/storage/backups';
if (!is_dir($manifestDir) && !mkdir($manifestDir, 0750, true) && !is_dir($manifestDir)) {
    fwrite(STDERR, "Could not create the reconciliation manifest directory.\n");
    exit(1);
}
$manifest = [
    'created_at' => date(DATE_ATOM),
    'database' => $conn->query('SELECT DATABASE()')->fetch_row()[0] ?? '',
    'institution_id' => $institutionId,
    'session_id' => $sessionId,
    'backup_file' => realpath($backupFile),
    'backup_sha256' => $backupHash,
    'preview' => $preview,
];
$manifestPath = $manifestDir . '/fee_arrangement_reconciliation_' . $institutionId . '_' . $sessionId . '_' . date('Ymd_His') . '.json';
if (file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
    fwrite(STDERR, "Could not write the pre-change reconciliation manifest.\n");
    exit(1);
}

$result = $service->apply($expectedHash, $expectedCount, 'system-cli');
if (($result['status'] ?? '') !== 'success') {
    fwrite(STDERR, "Reconciliation failed: " . ($result['message'] ?? 'unknown error') . "\n");
    exit(1);
}
echo "Reconciliation committed. Manifest: {$manifestPath}\n";
