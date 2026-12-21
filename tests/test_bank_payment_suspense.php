<?php
declare(strict_types=1);

define('SUPPRESS_ERROR_HANDLER', true);
require __DIR__ . '/../connection/db_config.php';
require __DIR__ . '/../includes/BankReconciliationService.php';
require __DIR__ . '/../includes/EmergencyReceiptService.php';

$suffix = strtoupper(bin2hex(random_bytes(4)));
$prefix = "DEV_TEST_SUSPENSE_{$suffix}";
$failures = [];
$institutionId = $sessionId = $studentId = $uploaderId = $reviewerId = $invoiceId = 0;

$expect = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) $failures[] = $message;
};

try {
    $migration = require __DIR__ . '/../includes/migrations/list/m288_bank_payment_suspense.php';
    $migration($conn);
    $migration = require __DIR__ . '/../includes/migrations/list/m289_bank_suspense_dispositions.php';
    $migration($conn);
    $migration = require __DIR__ . '/../includes/migrations/list/m295_bank_reconciliation_hardening.php';
    $migration($conn);

    $email = strtolower($prefix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $prefix, $email);
    $stmt->execute();
    $institutionId = (int)$conn->insert_id;
    $stmt->close();

    $sessionName = $prefix . '_SESSION';
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $stmt->execute();
    $sessionId = (int)$conn->insert_id;
    $stmt->close();
    $conn->query("UPDATE institutions SET active_session_id = {$sessionId} WHERE id = {$institutionId}");

    $password = password_hash('DEV_TEST_password', PASSWORD_DEFAULT);
    foreach (['uploader', 'reviewer'] as $kind) {
        $name = $prefix . '_' . strtoupper($kind);
        $userEmail = strtolower($name) . '@example.invalid';
        $username = strtolower($name);
        $stmt = $conn->prepare("INSERT INTO users (name, email, institution_id, password, username, role, permissions, is_verified) VALUES (?, ?, ?, ?, ?, 'admin', 'all', 1)");
        $stmt->bind_param('ssiss', $name, $userEmail, $institutionId, $password, $username);
        $stmt->execute();
        ${$kind . 'Id'} = (int)$conn->insert_id;
        $stmt->close();
    }
    $uploaderEmail = strtolower($prefix . '_UPLOADER') . '@example.invalid';
    $reviewerEmail = strtolower($prefix . '_REVIEWER') . '@example.invalid';

    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '1st Year', 1, 1, 1)");
    $stmt->bind_param('i', $institutionId);
    if (!$stmt->execute()) throw new RuntimeException('Academic class fixture failed: ' . $stmt->error);
    $stmt->close();

    $roll = $prefix . '_ROLL';
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, '1st Year', 'A', 'active')");
    $stmt->bind_param('iiss', $institutionId, $sessionId, $roll, $prefix);
    if (!$stmt->execute()) throw new RuntimeException('Student fixture failed: ' . $stmt->error);
    $studentId = (int)$conn->insert_id;
    $stmt->close();

    $consumer = $prefix . '_CONS';
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, issued_at, total_amount, paid_amount, status, consumer_number, created_at) VALUES (?, ?, ?, 'Suspense Test Fee', '2026-10-10', '2026-10-01 09:00:00', 1000.00, 0.00, 'overdue', ?, '2026-10-01 09:00:00')");
    $stmt->bind_param('iiis', $institutionId, $sessionId, $studentId, $consumer);
    if (!$stmt->execute()) throw new RuntimeException('Invoice fixture failed: ' . $stmt->error);
    $invoiceId = (int)$conn->insert_id;
    $stmt->close();

    $conn->query("INSERT INTO finance_period_controls (institution_id, closed_through_date, close_reason, closed_by) VALUES ({$institutionId}, '2026-10-31', 'DEV_TEST closed period', {$uploaderId})");

    $service = new BankReconciliationService($conn, $institutionId, $sessionId, new DateTimeZone('Asia/Karachi'));
    $closedDate = $service->stageManual([
        'reference' => $consumer,
        'amount' => '100.00',
        'date' => '2026-10-15',
        'notes' => 'DEV_TEST delayed bank credit',
    ], $uploaderId, $uploaderEmail, 'DEV_TEST_BANK');
    $batchId = (int)($closedDate['batch_id'] ?? 0);
    $row = $service->getRows($batchId)[0] ?? [];
    $suspenseId = (int)($row['suspense_id'] ?? 0);
    $expect(($row['match_status'] ?? '') === 'unmatched' && $suspenseId > 0, 'A real credit inside a closed period is held in suspense instead of being posted or discarded.');
    $expect(str_contains((string)($row['exception_reason'] ?? ''), 'closed through 2026-10-31'), 'The exception explains the closed-period reason and required open-date decision.');

    $resolved = $service->resolveSuspenseToInvoice($suspenseId, $consumer, '2026-11-01', 'DEV_TEST authorized uploader verified this delayed credit', $uploaderId, $uploaderEmail, ['id' => $institutionId, 'institution_name' => $prefix]);
    $paymentId = (int)($resolved['payment_id'] ?? 0);
    $expect(($resolved['status'] ?? '') === 'success' && $paymentId > 0, 'An authorized uploader can resolve their own suspense item when granted the dedicated permission.');

    $state = $conn->query("SELECT sp.status, sp.original_paid_date, sp.ledger_posting_date, sp.resolved_by, r.match_status, r.posted_payment_id, p.payment_date, p.external_reference
        FROM fee_payment_suspense sp
        JOIN fee_bank_scroll_rows r ON r.id = sp.bank_scroll_row_id AND r.institution_id = sp.institution_id
        JOIN fee_payments p ON p.id = sp.posted_payment_id AND p.institution_id = sp.institution_id
        WHERE sp.id = {$suspenseId} AND sp.institution_id = {$institutionId}")->fetch_assoc() ?: [];
    $expect(($state['status'] ?? '') === 'applied' && ($state['match_status'] ?? '') === 'posted' && (int)($state['posted_payment_id'] ?? 0) === $paymentId, 'Suspense, bank row, and payment are linked atomically after resolution.');
    $expect((int)($state['resolved_by'] ?? 0) === $uploaderId, 'The authorized resolver identity remains recorded when the uploader resolves their own item.');
    $expect(($state['original_paid_date'] ?? '') === '2026-10-15' && ($state['ledger_posting_date'] ?? '') === '2026-11-01' && ($state['payment_date'] ?? '') === '2026-11-01', 'The original bank date is preserved separately from the approved open ledger date.');
    $expect(($state['external_reference'] ?? '') === $consumer, 'The original bank reference is preserved on the posted fee payment.');

    $overpaid = $service->stageManual([
        'reference' => $consumer,
        'amount' => '5000.00',
        'date' => '2026-11-02',
        'notes' => 'DEV_TEST genuine overpayment',
    ], $uploaderId, $uploaderEmail, 'DEV_TEST_BANK');
    $overpaidRows = $service->getRows((int)($overpaid['batch_id'] ?? 0));
    $overpaidSuspenseId = (int)($overpaidRows[0]['suspense_id'] ?? 0);
    $expect(($overpaidRows[0]['match_status'] ?? '') === 'unmatched' && $overpaidSuspenseId > 0, 'A bank amount above the invoice balance is held in suspense instead of being labelled invalid or posted.');

    $wrongTenantService = new BankReconciliationService($conn, $institutionId + 999999, $sessionId, new DateTimeZone('Asia/Karachi'));
    $crossTenant = $wrongTenantService->resolveSuspenseToStudentCredit($overpaidSuspenseId, $consumer, 'DEV_TEST cross tenant attempt must fail closed', $reviewerId, $reviewerEmail);
    $expect(($crossTenant['status'] ?? '') === 'error', 'A suspense item cannot be resolved through another institution scope.');

    $credited = $service->resolveSuspenseToStudentCredit($overpaidSuspenseId, $consumer, 'DEV_TEST retain genuine overpayment for future fees', $reviewerId, $reviewerEmail);
    $creditId = (int)($credited['student_credit_id'] ?? 0);
    $creditState = $creditId > 0 ? ($conn->query("SELECT source_type,source_id,source_reference,available_amount,status FROM student_fee_credits WHERE id={$creditId} AND institution_id={$institutionId}")->fetch_assoc() ?: []) : [];
    $suspenseState = $conn->query("SELECT sp.status,sp.resolution_type,sp.target_student_id,r.match_status FROM fee_payment_suspense sp JOIN fee_bank_scroll_rows r ON r.id=sp.bank_scroll_row_id AND r.institution_id=sp.institution_id WHERE sp.id={$overpaidSuspenseId} AND sp.institution_id={$institutionId}")->fetch_assoc() ?: [];
    $expect(($credited['status'] ?? '') === 'success' && $creditId > 0 && ($creditState['source_type'] ?? '') === 'bank_suspense' && (float)($creditState['available_amount'] ?? 0) === 5000.0, 'A genuine overpayment can be retained as traceable unapplied credit for the correct child.');
    $expect(($suspenseState['status'] ?? '') === 'credited' && ($suspenseState['resolution_type'] ?? '') === 'student_credit' && ($suspenseState['match_status'] ?? '') === 'resolved', 'Student-credit resolution closes the bank exception without pretending it was invoice payment.');
    $resolvedBatchCount = (int)$conn->query("SELECT resolved_rows FROM fee_bank_scroll_batches WHERE id=" . (int)$overpaid['batch_id'] . " AND institution_id={$institutionId}")->fetch_column();
    $expect($resolvedBatchCount === 1, 'The parent bank batch records its terminally resolved suspense row.');
    $creditService = new EmergencyReceiptService($conn, $institutionId, $sessionId, $reviewerId, new DateTimeZone('Asia/Karachi'));
    $creditOptions = $creditService->creditOptions($creditId);
    $expect(($creditOptions['status'] ?? '') === 'success' && ($creditOptions['credit']['source_type'] ?? '') === 'bank_suspense', 'The standard credit-allocation service can load a bank-sourced student credit.');
    $creditApplication = $creditService->applyCreditToInvoice($creditId, $invoiceId, 500.00, ['id' => $institutionId, 'institution_name' => $prefix], $reviewerEmail);
    $remainingCredit = (float)($conn->query("SELECT available_amount FROM student_fee_credits WHERE id={$creditId} AND institution_id={$institutionId}")->fetch_column() ?: 0);
    $expect(($creditApplication['status'] ?? '') === 'success' && abs($remainingCredit - 4500.00) < 0.009, 'A bank-sourced student credit can be applied through the standard invoice allocation path.');

    $paymentService = new FeePaymentService($conn, $institutionId, $sessionId, new DateTimeZone('Asia/Karachi'));
    $manualPayment = $paymentService->recordPayment(
        $invoiceId,
        400.00,
        'bank_transfer',
        $reviewerId,
        $reviewerEmail,
        ['id' => $institutionId, 'institution_name' => $prefix],
        '2026-11-07',
        'DEV_TEST payment captured before bank statement arrived',
        false,
        $prefix . '_MANUAL_CAPTURE',
        null,
        [],
        ['external_reference' => $consumer]
    );
    $existingPaymentId = (int)($manualPayment['payment_id'] ?? 0);
    $existingBankRow = $service->stageManual([
        'reference' => $consumer,
        'amount' => '400.00',
        'date' => '2026-11-07',
        'transaction_id' => $prefix . '_TXN_EXISTING',
        'notes' => 'DEV_TEST statement arrived after fee capture',
    ], $uploaderId, $uploaderEmail, 'DEV_TEST_BANK');
    $existingRow = $service->getRows((int)($existingBankRow['batch_id'] ?? 0))[0] ?? [];
    $existingSuspenseId = (int)($existingRow['suspense_id'] ?? 0);
    $expect($existingPaymentId > 0 && ($existingRow['match_status'] ?? '') === 'unmatched' && $existingSuspenseId > 0, 'A bank credit arriving after the invoice was paid is held for evidence linking, not posted twice.');
    $options = $service->existingPaymentOptionsForSuspense($existingSuspenseId);
    $optionIds = array_map('intval', array_column($options['payments'] ?? [], 'id'));
    $expect(in_array($existingPaymentId, $optionIds, true), 'The resolver offers only the exact unlinked payment for the same invoice, amount, and bank date.');
    $paymentCountBeforeLink = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE institution_id={$institutionId}")->fetch_column();
    $linked = $service->resolveSuspenseToExistingPayment($existingSuspenseId, $existingPaymentId, 'DEV_TEST matched statement evidence to the earlier captured payment', $reviewerId, $reviewerEmail);
    $paymentCountAfterLink = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE institution_id={$institutionId}")->fetch_column();
    $linkedState = $conn->query("SELECT sp.status,sp.resolution_type,sp.posted_payment_id,r.match_status,r.posted_payment_id AS row_payment_id FROM fee_payment_suspense sp JOIN fee_bank_scroll_rows r ON r.id=sp.bank_scroll_row_id AND r.institution_id=sp.institution_id WHERE sp.id={$existingSuspenseId} AND sp.institution_id={$institutionId}")->fetch_assoc() ?: [];
    $expect(($linked['status'] ?? '') === 'success' && $paymentCountAfterLink === $paymentCountBeforeLink, 'Linking bank evidence to an existing payment creates no second fee payment or receipt.');
    $expect(($linkedState['resolution_type'] ?? '') === 'existing_payment' && (int)($linkedState['row_payment_id'] ?? 0) === $existingPaymentId && ($linkedState['match_status'] ?? '') === 'posted', 'The suspense item and bank row retain the existing payment as their auditable settlement link.');

    $unidentifiedOne = $service->stageManual(['reference' => '', 'amount' => '35.00', 'date' => '2026-11-08', 'notes' => 'DEV_TEST unidentified one'], $uploaderId, $uploaderEmail, 'DEV_TEST_BANK');
    $unidentifiedTwo = $service->stageManual(['reference' => '', 'amount' => '35.00', 'date' => '2026-11-08', 'notes' => 'DEV_TEST unidentified two'], $uploaderId, $uploaderEmail, 'DEV_TEST_BANK');
    $unidentifiedRowOne = $service->getRows((int)($unidentifiedOne['batch_id'] ?? 0))[0] ?? [];
    $unidentifiedRowsTwo = $service->getRows((int)($unidentifiedTwo['batch_id'] ?? 0));
    $unidentifiedRowTwo = $unidentifiedRowsTwo[array_key_last($unidentifiedRowsTwo)] ?? [];
    $expect(($unidentifiedRowOne['match_status'] ?? '') === 'unmatched' && !empty($unidentifiedRowOne['suspense_id']), 'A real positive bank credit without a voucher reference enters suspense instead of being discarded as invalid.');
    $expect(($unidentifiedRowTwo['match_status'] ?? '') === 'unmatched' && !empty($unidentifiedRowTwo['suspense_id']), 'Two unidentified deposits with the same amount and date are not falsely collapsed as duplicates.');

    $providerOne = $service->stageManual(['reference' => $prefix . '_UNKNOWN_A', 'amount' => '41.00', 'date' => '2026-11-09', 'transaction_id' => $prefix . '_BANK_TXN_1'], $uploaderId, $uploaderEmail, 'DEV_TEST_BANK');
    $providerTwo = $service->stageManual(['reference' => $prefix . '_UNKNOWN_B', 'amount' => '99.00', 'date' => '2026-11-10', 'transaction_id' => $prefix . '_BANK_TXN_1'], $uploaderId, $uploaderEmail, 'DEV TEST-BANK');
    $providerDuplicate = $service->getRows((int)($providerTwo['batch_id'] ?? 0))[0] ?? [];
    $expect(($providerDuplicate['match_status'] ?? '') === 'duplicate' && empty($providerDuplicate['suspense_id']), 'A repeated bank/provider transaction ID is blocked even when its reference, amount, or date is changed.');
    $creditedResend = $service->stageManual(['reference' => strtolower(str_replace('_', ' ', $consumer)), 'amount' => '5000.00', 'date' => '2026-11-02', 'notes' => 'DEV_TEST credited transaction resend'], $uploaderId, $uploaderEmail, 'DEV_TEST_BANK');
    $creditedResendRows = $service->getRows((int)($creditedResend['batch_id'] ?? 0));
    $creditedResendRow = $creditedResendRows[array_key_last($creditedResendRows)] ?? [];
    $expect(($creditedResendRow['match_status'] ?? '') === 'unmatched' && !empty($creditedResendRow['suspense_id'])
        && str_contains((string)($creditedResendRow['exception_reason'] ?? ''), 'Possible duplicate'),
        'A credited-looking resend without a bank transaction ID remains reviewable instead of discarding potentially real money.');

    $refundBatch = $service->stageManual(['reference' => $prefix . '_REFUND', 'amount' => '75.00', 'date' => '2026-11-03', 'notes' => 'DEV_TEST refund'], $uploaderId, $uploaderEmail, 'DEV_TEST_BANK');
    $refundRows = $service->getRows((int)$refundBatch['batch_id']);
    $refundSuspenseId = (int)(($refundRows[array_key_last($refundRows)]['suspense_id'] ?? 0));
    $voucherCountBeforeExternalReturn = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id={$institutionId}")->fetch_column();
    $refunded = $service->resolveSuspenseExternally($refundSuspenseId, 'refund', '2026-11-04', 'bank_transfer', $prefix . '_BANK_REFUND', 'DEV_TEST bank confirmed money returned to payer', $reviewerId, $reviewerEmail);
    $voucherCountAfterExternalReturn = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id={$institutionId}")->fetch_column();
    $refundState = $conn->query("SELECT status,resolution_type,resolution_reference FROM fee_payment_suspense WHERE id={$refundSuspenseId} AND institution_id={$institutionId}")->fetch_assoc() ?: [];
    $expect(($refunded['status'] ?? '') === 'success' && ($refundState['status'] ?? '') === 'refunded' && ($refundState['resolution_reference'] ?? '') === $prefix . '_BANK_REFUND', 'An external bank return is recorded with immutable bank evidence.');
    $expect($voucherCountAfterExternalReturn === $voucherCountBeforeExternalReturn && str_contains((string)($refunded['message'] ?? ''), 'No fee payment or accounting refund'), 'External bank-return evidence is not misrepresented as a ScholarAIMS ledger refund.');
    $refundResend = $service->stageManual(['reference' => strtolower(str_replace('_', '-', $prefix . '_REFUND')), 'amount' => '75.00', 'date' => '2026-11-03', 'notes' => 'DEV_TEST refunded transaction resend'], $uploaderId, $uploaderEmail, 'DEV_TEST_BANK');
    $refundResendRows = $service->getRows((int)($refundResend['batch_id'] ?? 0));
    $refundResendRow = $refundResendRows[array_key_last($refundResendRows)] ?? [];
    $expect(($refundResendRow['match_status'] ?? '') === 'unmatched' && !empty($refundResendRow['suspense_id'])
        && str_contains((string)($refundResendRow['exception_reason'] ?? ''), 'Possible duplicate'),
        'A refunded-looking resend without immutable bank identity stays in review rather than being silently discarded.');

    $rejectBatch = $service->stageManual(['reference' => $prefix . '_REJECT', 'amount' => '80.00', 'date' => '2026-11-05', 'notes' => 'DEV_TEST rejection'], $uploaderId, $uploaderEmail, 'DEV_TEST_BANK');
    $rejectRows = $service->getRows((int)$rejectBatch['batch_id']);
    $rejectSuspenseId = (int)(($rejectRows[array_key_last($rejectRows)]['suspense_id'] ?? 0));
    $rejected = $service->resolveSuspenseExternally($rejectSuspenseId, 'rejected', '2026-11-06', 'bank_confirmation', $prefix . '_NOT_A_CREDIT', 'DEV_TEST bank confirmed statement row was not a real credit', $reviewerId, $reviewerEmail);
    $rejectState = $conn->query("SELECT status,resolution_type,resolution_reference FROM fee_payment_suspense WHERE id={$rejectSuspenseId} AND institution_id={$institutionId}")->fetch_assoc() ?: [];
    $expect(($rejected['status'] ?? '') === 'success' && ($rejectState['status'] ?? '') === 'rejected' && ($rejectState['resolution_type'] ?? '') === 'rejected', 'A non-credit row can be rejected only with a dated bank confirmation reference.');
    $rejectedResend = $service->stageManual(['reference' => strtolower(str_replace('_', ' ', $prefix . '_REJECT')), 'amount' => '80.00', 'date' => '2026-11-05', 'notes' => 'DEV_TEST rejected transaction resend'], $uploaderId, $uploaderEmail, 'DEV_TEST_BANK');
    $rejectedResendRows = $service->getRows((int)($rejectedResend['batch_id'] ?? 0));
    $rejectedResendRow = $rejectedResendRows[array_key_last($rejectedResendRows)] ?? [];
    $expect(($rejectedResendRow['match_status'] ?? '') === 'unmatched' && !empty($rejectedResendRow['suspense_id'])
        && str_contains((string)($rejectedResendRow['exception_reason'] ?? ''), 'Possible duplicate'),
        'A rejected-looking resend without immutable bank identity remains accountable for a fresh review.');
} finally {
    if ($institutionId > 0) {
        $conn->query("DELETE FROM student_fee_credit_applications WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM student_fee_credits WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_payment_suspense WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_bank_scroll_rows WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_bank_scroll_batches WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_voucher_sequences WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_payments WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM students WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM finance_period_controls WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM admin_logs WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM users WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM institutions WHERE id = {$institutionId}");
    }
}

if ($failures) exit(1);
echo "Bank payment suspense checks passed." . PHP_EOL;
