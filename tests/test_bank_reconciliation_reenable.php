<?php
declare(strict_types=1);

require __DIR__ . '/../connection/db_config.php';
require __DIR__ . '/../includes/BankReconciliationService.php';

$failures = [];
$batchId = 0;
$batchIds = [];
$actor = '';
$tmp = tempnam(sys_get_temp_dir(), 'bank_recon_');

$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
        echo "[FAIL] {$message}\n";
        return;
    }
    echo "[PASS] {$message}\n";
};

try {
    $fixture = $conn->query(
        "SELECT i.id, i.institution_id, i.total_amount, i.paid_amount, u.id AS user_id, u.email AS user_email
         FROM fee_invoices i
         JOIN institutions inst ON inst.id = i.institution_id
         JOIN users u ON u.institution_id = i.institution_id AND u.role <> 'student'
         WHERE i.status IN ('unpaid','partial','overdue') AND i.total_amount > i.paid_amount
         ORDER BY i.id LIMIT 1"
    )->fetch_assoc();
    $expect(is_array($fixture), 'An outstanding local invoice is available for the staging-only fixture.');
    if (!$fixture) throw new RuntimeException('No outstanding invoice fixture is available.');

    $actor = (string)$fixture['user_email'];

    $amount = min(1.0, round((float)$fixture['total_amount'] - (float)$fixture['paid_amount'], 2));
    file_put_contents($tmp, "reference_no,amount,date\n{$fixture['id']},{$amount},2026-10-24\n");
    $file = [
        'name' => 'DEV_TEST_bank_statement.csv',
        'tmp_name' => $tmp,
        'size' => filesize($tmp),
        'error' => UPLOAD_ERR_OK,
    ];
    $timezone = new DateTimeZone('Asia/Karachi');
    $service = new BankReconciliationService($conn, (int)$fixture['institution_id'], null, $timezone);
    $result = $service->upload($file, (int)$fixture['user_id'], $actor, 'DEV_TEST_BANK', '2026-10-24');
    $batchId = (int)($result['batch_id'] ?? 0);
    if ($batchId > 0) $batchIds[] = $batchId;

    $expect(($result['status'] ?? '') === 'success', 'CSV upload stages a batch without posting a payment.');
    $expect($batchId > 0, 'A tenant-scoped reconciliation batch is created.');
    $rows = $service->getRows($batchId);
    $expect(count($rows) === 1, 'The staged transaction row is retrievable.');
    $expect(in_array($rows[0]['match_status'] ?? '', ['matched', 'partial'], true), 'The exact invoice reference is eligible for review.');
    $expect(empty($rows[0]['posted_payment_id']), 'Uploading does not mutate the ledger or post a payment.');

    $duplicate = $service->upload($file, (int)$fixture['user_id'], $actor, 'DEV_TEST_BANK', '2026-10-24');
    $expect(($duplicate['status'] ?? '') === 'error' && (int)($duplicate['batch_id'] ?? 0) === $batchId, 'The same source file cannot be staged twice.');

    $manual = $service->stageManual([
        'reference' => 'DEV_TEST_MANUAL_UNMATCHED',
        'amount' => '100.00',
        'date' => '2026-10-24',
        'notes' => 'Manual reconciliation test',
    ], (int)$fixture['user_id'], $actor, 'DEV_TEST_BANK');
    $manualBatchId = (int)($manual['batch_id'] ?? 0);
    if ($manualBatchId > 0) $batchIds[] = $manualBatchId;
    $expect(($manual['status'] ?? '') === 'success', 'A manual transaction can be staged without a file.');
    $expect(($service->getRows($manualBatchId)[0]['match_status'] ?? '') === 'unmatched', 'An unmatched manual transaction enters review instead of posting.');

    $pasted = $service->stagePasted(
        "Reference\tAmount\tDate\nDEV_TEST_PASTED_UNMATCHED\t125.00\t2026-10-24",
        (int)$fixture['user_id'],
        $actor,
        'DEV_TEST_BANK',
        '2026-10-24'
    );
    $pastedBatchId = (int)($pasted['batch_id'] ?? 0);
    if ($pastedBatchId > 0) $batchIds[] = $pastedBatchId;
    $expect(($pasted['status'] ?? '') === 'success', 'Excel-style tab-separated transactions can be pasted and staged.');
    $expect(empty($service->getRows($pastedBatchId)[0]['posted_payment_id']), 'Pasted transactions remain review-only until explicitly posted.');
} finally {
    foreach ($batchIds as $cleanupBatchId) {
        $conn->query('DELETE FROM fee_bank_scroll_rows WHERE batch_id = ' . (int)$cleanupBatchId);
        $conn->query('DELETE FROM fee_bank_scroll_batches WHERE id = ' . (int)$cleanupBatchId);
        $needle = $conn->real_escape_string("%batch #{$cleanupBatchId}%");
        $conn->query("DELETE FROM admin_logs WHERE action = 'BANK_RECONCILIATION_UPLOADED' AND details LIKE '{$needle}'");
        $conn->query("DELETE FROM audit_events WHERE action_code = 'BANK_RECONCILIATION_UPLOADED' AND summary LIKE '{$needle}'");
    }
    if (is_string($tmp) && file_exists($tmp)) unlink($tmp);
}

if ($failures) {
    exit(1);
}
echo "Bank reconciliation staging checks passed.\n";
