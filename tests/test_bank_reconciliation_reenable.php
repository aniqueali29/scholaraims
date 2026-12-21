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
        "SELECT i.id, i.institution_id, i.total_amount, i.paid_amount, i.consumer_number, u.id AS user_id, u.email AS user_email
         FROM fee_invoices i
         JOIN institutions inst ON inst.id = i.institution_id
         JOIN users u ON u.institution_id = i.institution_id AND u.role <> 'student'
         WHERE i.status IN ('unpaid','partial','overdue') AND i.total_amount > i.paid_amount
           AND i.consumer_number IS NOT NULL AND i.consumer_number <> ''
         ORDER BY i.id LIMIT 1"
    )->fetch_assoc();
    $expect(is_array($fixture), 'An outstanding local invoice is available for the staging-only fixture.');
    if (!$fixture) throw new RuntimeException('No outstanding invoice fixture is available.');

    $actor = (string)$fixture['user_email'];

    $amount = min(1.0, round((float)$fixture['total_amount'] - (float)$fixture['paid_amount'], 2));
    file_put_contents($tmp, "reference_no,amount,date\n{$fixture['consumer_number']},{$amount},2026-10-24\n");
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
    $selfApprovalBlocked = false;
    try {
        $service->approveStatement($batchId, (int)$fixture['user_id'], $actor);
    } catch (DomainException $e) {
        $selfApprovalBlocked = true;
    }
    $expect($selfApprovalBlocked && empty($service->getBatch($batchId)['approved_by']), 'The uploader cannot approve their own statement.');
    $beforeApproval = $service->post($batchId, [(int)$rows[0]['id']], (int)$fixture['user_id'], $actor, []);
    $expect($beforeApproval['status'] === 'error' && str_contains($beforeApproval['message'], 'approval'), 'Posting is blocked before independent approval.');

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

    $pendingDuplicate = $service->stageManual([
        'reference' => 'dev test manual unmatched',
        'amount' => '100.00',
        'date' => '2026-10-24',
        'notes' => 'Reformatted resend of a transaction that is still pending',
    ], (int)$fixture['user_id'], $actor, 'DEV_TEST_BANK');
    $pendingDuplicateBatchId = (int)($pendingDuplicate['batch_id'] ?? 0);
    if ($pendingDuplicateBatchId > 0) $batchIds[] = $pendingDuplicateBatchId;
    $pendingRows = $service->getRows($pendingDuplicateBatchId);
    $pendingDuplicateRow = $pendingRows ? $pendingRows[array_key_last($pendingRows)] : [];
    $expect($pendingDuplicateBatchId === $manualBatchId, 'Manual entries for the same bank and date share one open daily batch.');
    $expect(($pendingDuplicateRow['match_status'] ?? '') === 'unmatched'
        && str_contains((string)($pendingDuplicateRow['exception_reason'] ?? ''), 'Possible duplicate'),
        'A reformatted weak-identity collision is held for review instead of being treated as proven duplicate money.');
    $pendingSuspense = $conn->prepare('SELECT COUNT(*) FROM fee_payment_suspense WHERE institution_id=? AND bank_scroll_row_id=?');
    $fixtureInstitutionId = (int)$fixture['institution_id'];
    $pendingDuplicateRowId = (int)($pendingDuplicateRow['id'] ?? 0);
    $pendingSuspense->bind_param('ii', $fixtureInstitutionId, $pendingDuplicateRowId);
    $pendingSuspense->execute();
    $expect((int)$pendingSuspense->get_result()->fetch_column() === 1, 'A plausible second credit remains accountable in suspense until finance resolves the collision.');
    $pendingSuspense->close();

    $missingDate = $service->stageManual([
        'reference' => 'DEV_TEST_MISSING_DATE',
        'amount' => '100.00',
        'date' => '',
        'notes' => 'Missing transaction date must not use the server date',
    ], (int)$fixture['user_id'], $actor, 'DEV_TEST_BANK');
    $missingDateBatchId = (int)($missingDate['batch_id'] ?? 0);
    if ($missingDateBatchId > 0) $batchIds[] = $missingDateBatchId;
    $missingDateRows = $service->getRows($missingDateBatchId);
    $missingDateRow = $missingDateRows ? $missingDateRows[array_key_last($missingDateRows)] : [];
    $expect(($missingDate['status'] ?? '') === 'success', 'A missing-date transaction is staged for review instead of being silently discarded.');
    $expect(($missingDateRow['match_status'] ?? '') === 'invalid'
        && empty($missingDateRow['paid_date'])
        && str_contains((string)($missingDateRow['exception_reason'] ?? ''), 'required'),
        'A missing transaction date remains empty and invalid instead of defaulting to today.');

    $missingBank = $service->stageManual([
        'reference' => 'DEV_TEST_MISSING_BANK',
        'amount' => '100.00',
        'date' => '2026-10-24',
    ], (int)$fixture['user_id'], $actor, '');
    $expect(($missingBank['status'] ?? '') === 'error',
        'A manual bank transaction cannot be staged without identifying its bank.');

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

    $normalizedDuplicate = $service->stagePasted(
        "Reference,Amount,Date\nDEV-TEST-REFERENCE-123,77.00,2026-10-24\ndev test reference 123,77.00,2026-10-24",
        (int)$fixture['user_id'],
        $actor,
        'DEV_TEST_BANK',
        '2026-10-24'
    );
    $normalizedDuplicateBatchId = (int)($normalizedDuplicate['batch_id'] ?? 0);
    if ($normalizedDuplicateBatchId > 0) $batchIds[] = $normalizedDuplicateBatchId;
    $normalizedRows = $service->getRows($normalizedDuplicateBatchId);
    $expect(($normalizedRows[1]['match_status'] ?? '') === 'unmatched'
        && !empty($normalizedRows[1]['suspense_id'])
        && str_contains((string)($normalizedRows[1]['exception_reason'] ?? ''), 'Possible duplicate'),
        'A weak same-day reference collision is held in suspense because the bank supplied no transaction ID.');

    $batchSearch = $service->listBatches(12, 0, 'DEV_TEST_BANK');
    $expect((int)($batchSearch['total'] ?? 0) >= count(array_unique($batchIds)), 'Batch search returns tenant-scoped matching reconciliation batches.');
    $suspenseSearch = $service->listSuspense(null, 12, 0, 'DEV_TEST_MANUAL_UNMATCHED');
    $expect((int)($suspenseSearch['total'] ?? 0) === 2,
        'Suspense search returns both tenant-scoped credits when weak evidence cannot prove that one is a duplicate.');

    $eligibleDaily = $service->stageManual([
        'reference' => (string)$fixture['consumer_number'],
        'amount' => (string)$amount,
        'date' => '2026-10-25',
        'transaction_id' => 'DEV_TEST_DAILY_CLOSE_PENDING_' . bin2hex(random_bytes(4)),
    ], (int)$fixture['user_id'], $actor, 'DEV_TEST_BANK');
    $eligibleDailyId = (int)($eligibleDaily['batch_id'] ?? 0);
    if ($eligibleDailyId > 0) $batchIds[] = $eligibleDailyId;
    $blockedClose = $service->closeManualDailyBatch($eligibleDailyId, (int)$fixture['user_id'], $actor);
    $expect(($blockedClose['status'] ?? '') === 'error', 'An open daily batch cannot close while verified rows are still waiting to be posted.');

    $closed = $service->closeManualDailyBatch($manualBatchId, (int)$fixture['user_id'], $actor);
    $closedState = $service->getBatch($manualBatchId);
    $expect(($closed['status'] ?? '') === 'success' && !empty($closedState['closed_at']) && empty($closedState['open_group_key']),
        'A daily batch can close with exceptions safely retained in Suspense.');
    $expect(($closedState['status'] ?? '') !== 'posted',
        'Closing an exception-only daily batch does not falsely label it as posted.');
    $lateEntry = $service->stageManual([
        'reference' => 'DEV_TEST_LATE_DAILY_ENTRY',
        'amount' => '1.00',
        'date' => '2026-10-24',
        'transaction_id' => 'DEV_TEST_LATE_' . bin2hex(random_bytes(4)),
    ], (int)$fixture['user_id'], $actor, 'DEV_TEST_BANK');
    $lateBatchId = (int)($lateEntry['batch_id'] ?? 0);
    if ($lateBatchId > 0) $batchIds[] = $lateBatchId;
    $expect($lateBatchId > 0 && $lateBatchId !== $manualBatchId, 'A late correction starts a new open batch after the original bank day is closed.');
} finally {
    foreach ($batchIds as $cleanupBatchId) {
        $conn->query('DELETE sp FROM fee_payment_suspense sp JOIN fee_bank_scroll_rows r ON r.id=sp.bank_scroll_row_id AND r.institution_id=sp.institution_id WHERE r.batch_id = ' . (int)$cleanupBatchId);
        $conn->query('DELETE FROM fee_bank_scroll_rows WHERE batch_id = ' . (int)$cleanupBatchId);
        $conn->query('DELETE FROM fee_bank_scroll_batches WHERE id = ' . (int)$cleanupBatchId);
        $needle = $conn->real_escape_string("%batch #{$cleanupBatchId}%");
        $conn->query("DELETE FROM admin_logs WHERE action = 'BANK_RECONCILIATION_UPLOADED' AND details LIKE '{$needle}'");
        $conn->query("DELETE FROM audit_events WHERE action_code = 'BANK_RECONCILIATION_UPLOADED' AND summary LIKE '{$needle}'");
        $conn->query("DELETE FROM admin_logs WHERE action = 'BANK_RECONCILIATION_DAILY_CLOSED' AND details LIKE '{$needle}'");
        $conn->query("DELETE FROM audit_events WHERE action_code = 'BANK_RECONCILIATION_DAILY_CLOSED' AND summary LIKE '{$needle}'");
    }
    if (is_string($tmp) && file_exists($tmp)) unlink($tmp);
}

if ($failures) {
    exit(1);
}
echo "Bank reconciliation staging checks passed.\n";
