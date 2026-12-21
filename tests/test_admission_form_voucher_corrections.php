<?php
/**
 * Admission form voucher correction safety checks.
 */

date_default_timezone_set('Asia/Karachi');

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionFormVoucherService.php';
require_once __DIR__ . '/../includes/DaybookService.php';
require_once __DIR__ . '/../includes/BankReconciliationService.php';

function afv_assert(bool $condition, string $message): void {
    if (!$condition) {
        echo "[FAIL] {$message}\n";
        exit(1);
    }
    echo "[PASS] {$message}\n";
}

$institutionId = 1;
$sessionId = (int)($conn->query("SELECT active_session_id FROM institutions WHERE id = {$institutionId}")->fetch_assoc()['active_session_id'] ?? 0);
$techId = (int)($conn->query("SELECT t.id FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = {$institutionId} ORDER BY t.id LIMIT 1")->fetch_assoc()['id'] ?? 0);
afv_assert($sessionId > 0, 'Active session exists');
afv_assert($techId > 0, 'Technology exists');
$voucherPageSource = file_get_contents(__DIR__ . '/../student_management/admission_form_vouchers.php');
$voucherJsSource = file_get_contents(__DIR__ . '/../student_management/assets/js/admission_form_vouchers.js');
afv_assert($voucherPageSource !== false && str_contains($voucherPageSource, 'id="issueFormVoucherForm" method="post" action="admission_form_vouchers.php" data-ajax-self')
    && $voucherJsSource !== false && str_contains($voucherJsSource, "form.id !== 'issueFormVoucherForm'")
    && str_contains($voucherJsSource, "data.set('response_format', 'json')"),
    'Issue form voucher uses its dedicated JSON submission instead of a full module redirect');
afv_assert(str_contains($voucherPageSource, 'Candidate Email <span class="fw-normal">(Optional)</span>')
    && !str_contains($voucherPageSource, 'name="email" class="form-control rounded-pill" required'),
    'Candidate email is optional in the admission form voucher modal');
afv_assert(str_contains($voucherPageSource, 'title="Refresh Admission Intake"')
    && str_contains($voucherPageSource, 'data-module="<?php echo htmlspecialchars($refreshUrl')
    && !str_contains($voucherPageSource, '<i class="fas fa-cash-register me-1"></i> Collect Fees'),
    'Admission Intake header uses an SPA refresh action instead of a duplicate Collect Fees link');
afv_assert(str_contains($voucherPageSource, 'name="action" value="cancel_voucher"')
    && str_contains($voucherPageSource, '$hasReissueHistory && $can_cancel_form_voucher')
    && str_contains($voucherPageSource, "\$status === 'cancelled'")
    && str_contains($voucherPageSource, '>No actions</span>'),
    'Reissued unpaid vouchers expose cancellation, then no empty action menu');
afv_assert(str_contains($voucherPageSource, 'value="database_restore_paid"')
    && str_contains($voucherJsSource, "mode.value === 'database_restore_paid'"),
    'Paid database-restore recovery is explicit and forces payment evidence');

$tz = new DateTimeZone('Asia/Karachi');
$service = new AdmissionFormVoucherService($conn, $institutionId, $sessionId, $tz);
$listStartedAt = microtime(true);
$initialRows = $service->list([], 1, 25);
$listElapsed = microtime(true) - $listStartedAt;
afv_assert(is_array($initialRows), 'Admission Intake list loads successfully');
afv_assert($listElapsed < 5.0, sprintf('Admission Intake list avoids the former correlated-query delay (%.3fs)', $listElapsed));
$prefix = 'DEV_TEST_AFV_CORR_' . bin2hex(random_bytes(4));
$email = strtolower($prefix) . '@example.invalid';
$createdIds = [];
$createdUserId = 0;
$paperReceiptId = 0;
$paperBatchId = 0;
$bankBatchIds = [];
$previousSmtpEnabled = $_ENV['SMTP_ENABLED'] ?? null;
$manualModeRow = $conn->query("SELECT manual_bank_verification_mode FROM global_attendance_settings WHERE institution_id={$institutionId}")->fetch_assoc() ?: null;
$previousManualBankMode = (string)($manualModeRow['manual_bank_verification_mode'] ?? 'direct');
$sequenceSnapshot = $conn->query("SELECT scope_key, next_seq FROM fee_challan_sequences WHERE institution_id = {$institutionId}")->fetch_all(MYSQLI_ASSOC);

try {
    $_ENV['SMTP_ENABLED'] = 'false';
    $passwordHash = password_hash('DEV_TEST_not_for_login', PASSWORD_DEFAULT);
    $userStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, 'DEV_TEST AFV Actor', ?, ?, 'admin')");
    $userStmt->bind_param('iss', $institutionId, $email, $passwordHash);
    $userStmt->execute();
    $createdUserId = (int)$userStmt->insert_id;
    $userStmt->close();
    $makeVoucher = function (string $name) use ($service, $techId, $sessionId, $prefix, $email, &$createdIds): array {
        $res = $service->create([
            'candidate_name' => $prefix . '_' . $name,
            'father_name' => 'Correction Test',
            'phone' => '03000000000',
            'email' => 'dev_test_correction_' . strtolower($prefix) . '@example.invalid',
            'technology_id' => $techId,
            'session_id' => $sessionId,
            'due_date' => '2000-01-01',
        ], $email);
        afv_assert(($res['status'] ?? '') === 'success', "Created voucher {$name}");
        $createdIds[] = (int)$res['id'];
        return $res;
    };

    $optionalEmailVoucher = $service->create([
        'candidate_name' => $prefix . '_OPTIONAL_EMAIL',
        'father_name' => 'Correction Test',
        'phone' => '03000000000',
        'email' => '',
        'technology_id' => $techId,
        'session_id' => $sessionId,
    ], $email);
    afv_assert(($optionalEmailVoucher['status'] ?? '') === 'success', 'Voucher can be issued without a candidate email');
    $createdIds[] = (int)$optionalEmailVoucher['id'];
    $storedOptionalEmail = (string)($conn->query('SELECT email FROM admission_form_vouchers WHERE id = ' . (int)$optionalEmailVoucher['id'])->fetch_assoc()['email'] ?? '');
    afv_assert($storedOptionalEmail === '', 'Blank candidate email is persisted without fabrication');
    $invalidEmailVoucher = $service->create([
        'candidate_name' => $prefix . '_INVALID_EMAIL',
        'email' => 'not-an-email',
        'technology_id' => $techId,
        'session_id' => $sessionId,
    ], $email);
    afv_assert(($invalidEmailVoucher['status'] ?? '') === 'error', 'Malformed candidate email is still rejected when provided');

    $deleteVoucher = $makeVoucher('DELETE');
    afv_assert(
        preg_match('/^V-\d+$/', (string)($deleteVoucher['voucher_no'] ?? '')) === 1,
        'New admission form voucher uses the centralized V-number sequence'
    );
    $validityRow = $conn->query("SELECT issue_date, due_date, amount FROM admission_form_vouchers WHERE id = " . (int)$deleteVoucher['id'])->fetch_assoc();
    $expectedDueDate = (new FeeSettingsService($conn, $institutionId))->getDueDateDefaults($tz)['admission_form_voucher_due_date'];
    afv_assert($validityRow['due_date'] === $expectedDueDate, 'Backend enforces the centralized small-payment due period');
    $deleteRes = $service->deleteUnpaid((int)$deleteVoucher['id'], $email);
    afv_assert(($deleteRes['status'] ?? '') === 'success', 'Unused unpaid voucher can be deleted');
    $gone = (int)($conn->query("SELECT COUNT(*) AS c FROM admission_form_vouchers WHERE id = " . (int)$deleteVoucher['id'])->fetch_assoc()['c'] ?? 1);
    afv_assert($gone === 0, 'Deleted unpaid voucher is removed');

    $recoveryInput = [
        'voucher_no' => $deleteVoucher['voucher_no'],
        'candidate_name' => $prefix . '_DELETE',
        'father_name' => 'Correction Test',
        'amount' => $validityRow['amount'],
        'issue_date' => $validityRow['issue_date'],
        'due_date' => $validityRow['due_date'],
        'session_id' => $sessionId,
        'technology_id' => '',
        'evidence_reference' => $prefix . '_PAPER',
        'reason' => 'DEV_TEST recover original printed voucher for audit review',
    ];
    $wrongName = $service->recoverDeleted(array_replace($recoveryInput, ['candidate_name' => 'DEV_TEST_WRONG']), $email);
    afv_assert(($wrongName['status'] ?? '') === 'error', 'Recovery rejects a name that differs from the original audit');
    $missingPaidDetails = $service->recoverDeletedWithPayment($recoveryInput + ['payment_state' => 'paid'], $email, $createdUserId);
    afv_assert(($missingPaidDetails['status'] ?? '') === 'error',
        'Paid recovery requires receipt evidence before restoring the voucher identity');
    $recovered = $service->recoverDeleted($recoveryInput, $email);
    afv_assert(($recovered['status'] ?? '') === 'success', 'Deleted printed voucher number can be recovered from its audit trail');
    $createdIds[] = (int)$recovered['id'];
    $recoveredRow = $conn->query('SELECT voucher_no, status, workflow_status, paid_amount, is_historical, legacy_source, technology_id FROM admission_form_vouchers WHERE id = ' . (int)$recovered['id'])->fetch_assoc();
    afv_assert($recoveredRow['voucher_no'] === $deleteVoucher['voucher_no'] && $recoveredRow['status'] === 'cancelled'
        && $recoveredRow['workflow_status'] === 'cancelled' && (float)$recoveredRow['paid_amount'] === 0.0
        && (int)$recoveredRow['is_historical'] === 1 && $recoveredRow['legacy_source'] === 'deleted_voucher_recovery'
        && $recoveredRow['technology_id'] === null,
        'Recovery remains a locked historical record without a fabricated payment');
    $recoveredFilters = ['q' => (string)$deleteVoucher['voucher_no'], 'session_id' => $sessionId,
        'status' => 'all', 'admission_stage' => 'all', 'lifecycle_status' => 'all', 'origin' => 'all'];
    $recoveredResults = $service->list($recoveredFilters, 1, 25);
    afv_assert($service->count($recoveredFilters) === 1 && count($recoveredResults) === 1
        && (int)$recoveredResults[0]['id'] === (int)$recovered['id'],
        'Recovered voucher is found by Admission Intake search with the active session and All filters');
    $wrongSessionFilters = array_replace($recoveredFilters, ['session_id' => $sessionId + 1, 'status' => 'paid', 'origin' => 'current']);
    $exactResults = $service->list($wrongSessionFilters, 1, 25);
    afv_assert($service->count($wrongSessionFilters) === 1 && count($exactResults) === 1
        && (int)$exactResults[0]['id'] === (int)$recovered['id'],
        'Exact voucher lookup finds the recovered record regardless of session or status filters');
    $recoveredExport = (new FeeInvoiceService($conn, $institutionId, $sessionId))->getInvoicesForExport([
        'q_inv' => (string)$deleteVoucher['voucher_no'], 'f_sess' => $sessionId + 1,
        'f_type' => 'admission_forms', 'f_status' => 'cancelled',
    ], 25);
    afv_assert(count($recoveredExport) === 1 && (float)$recoveredExport[0]['balance_amount'] === 0.0,
        'Recovered cancelled voucher stays visible in exact-number finance export across sessions without a payable balance');
    $recoveredCollection = $service->collectByRef((string)$deleteVoucher['voucher_no'], $email);
    afv_assert(($recoveredCollection['status'] ?? '') === 'error'
        && str_contains((string)($recoveredCollection['message'] ?? ''), 'cancelled'),
        'Ordinary fee collection cannot post money to a locked recovered voucher');
    afv_assert(($service->recoverDeleted($recoveryInput, $email)['status'] ?? '') === 'error', 'Recovery cannot duplicate an existing voucher number');
    afv_assert($service->getPrintableByToken((string)$deleteVoucher['token']) === null, 'Deleted voucher token cannot become a payable challan again');

    $missingEvidence = $service->reconcileRecoveredPayment((int)$recovered['id'], [], $email, $createdUserId);
    afv_assert(($missingEvidence['status'] ?? '') === 'error', 'Historical receipt cannot be verified without retained-money evidence');
    $missingReversal = $service->reconcileRecoveredPayment((int)$recovered['id'], [
        'deposit_reference' => $prefix . '_CASHBOOK', 'reason' => 'DEV_TEST historical receipt correction',
        'received_date' => date('Y-m-d'), 'payment_method' => 'cash', 'retained_confirmed' => '1',
    ], $email, $createdUserId);
    afv_assert(($missingReversal['status'] ?? '') === 'error'
        && str_contains((string)($missingReversal['message'] ?? ''), 'reversal audit'),
        'Historical receipt cannot be verified without the original payment reversal audit');

    $disasterNumber = 'V-8' . random_int(10000000, 99999999);
    $disasterInput = [
        'voucher_no' => $disasterNumber,
        'candidate_name' => $prefix . '_DATABASE_RESTORE',
        'father_name' => 'Correction Test',
        'amount' => $service->getDefaultFormFee(),
        'issue_date' => date('Y-m-d'),
        'due_date' => date('Y-m-d', strtotime('+4 days')),
        'session_id' => $sessionId,
        'technology_id' => $techId,
        'evidence_reference' => $prefix . '_PRINTED_RECEIPT',
        'reason' => 'DEV_TEST database backup rollback incident recovery',
        'received_date' => date('Y-m-d'),
        'payment_method' => 'cash',
        'deposit_reference' => $prefix . '_CASHBOOK_RESTORE',
        'payment_reason' => 'DEV_TEST Finance verified retained cash after restore',
    ];
    afv_assert(($service->recoverDeleted($disasterInput, $email)['status'] ?? '') === 'error',
        'Ordinary deleted-voucher recovery still rejects records without original audit');
    afv_assert(($service->recoverDatabaseRestorePaid($disasterInput, $email, $createdUserId)['status'] ?? '') === 'error',
        'Database-restore recovery requires retained-money confirmation');
    $disasterRecovered = $service->recoverDatabaseRestorePaid($disasterInput + ['retained_confirmed' => '1'], $email, $createdUserId);
    afv_assert(($disasterRecovered['status'] ?? '') === 'success', 'Verified paid voucher lost to a database restore can be reconstructed');
    $createdIds[] = (int)$disasterRecovered['id'];
    $disasterRow = $conn->query('SELECT status,workflow_status,paid_amount,amount,fee_verified,is_historical,legacy_source,technology_id FROM admission_form_vouchers WHERE id=' . (int)$disasterRecovered['id'])->fetch_assoc() ?: [];
    afv_assert(($disasterRow['status'] ?? '') === 'paid' && ($disasterRow['workflow_status'] ?? '') === 'form_paid'
        && abs((float)($disasterRow['paid_amount'] ?? 0) - (float)($disasterRow['amount'] ?? -1)) < .01
        && (int)($disasterRow['fee_verified'] ?? 0) === 1 && (int)($disasterRow['is_historical'] ?? 1) === 0
        && ($disasterRow['legacy_source'] ?? '') === 'database_restore_recovery' && (int)($disasterRow['technology_id'] ?? 0) === $techId,
        'Disaster-recovered payment is admission-eligible without pretending to be an ordinary deletion');
    $disasterPosting = $conn->query("SELECT av.voucher_no,COUNT(ale.id) entries_count,COALESCE(SUM(ale.debit),0) debits,COALESCE(SUM(ale.credit),0) credits
        FROM accounting_vouchers av JOIN accounting_ledger_entries ale ON ale.institution_id=av.institution_id AND ale.voucher_id=av.id
        WHERE av.institution_id={$institutionId} AND av.source_module='admission_form_voucher' AND av.source_id=" . (int)$disasterRecovered['id'] . " AND av.status='posted' GROUP BY av.id")->fetch_assoc() ?: [];
    afv_assert((int)($disasterPosting['entries_count'] ?? 0) === 2
        && abs((float)($disasterPosting['debits'] ?? 0) - (float)($disasterPosting['credits'] ?? -1)) < .01,
        'Disaster recovery posts exactly one balanced accounting voucher');
    $disasterAudit = $conn->query("SELECT action FROM admin_logs WHERE institution_id={$institutionId} AND action='ADMISSION_FORM_VOUCHER_DISASTER_RECOVER' AND details LIKE '%{$disasterNumber}%' ORDER BY id DESC LIMIT 1")->fetch_assoc() ?: [];
    afv_assert(($disasterAudit['action'] ?? '') === 'ADMISSION_FORM_VOUCHER_DISASTER_RECOVER', 'Disaster recovery writes its distinct critical audit event');
    afv_assert(($service->recoverDatabaseRestorePaid($disasterInput + ['retained_confirmed' => '1'], $email, $createdUserId)['status'] ?? '') === 'error',
        'Disaster recovery cannot duplicate a reconstructed voucher or payment');

    $paidThenDeleted = $makeVoucher('PAID_THEN_DELETED');
    $paidThenDeletedRow = $conn->query('SELECT amount, issue_date, due_date, token FROM admission_form_vouchers WHERE id = ' . (int)$paidThenDeleted['id'])->fetch_assoc();
    afv_assert(($service->markPaid((int)$paidThenDeleted['id'], $email)['status'] ?? '') === 'success', 'Original form payment can be recorded for reconciliation fixture');
    afv_assert(($service->revertPaid((int)$paidThenDeleted['id'], (string)$paidThenDeleted['voucher_no'], 'DEV_TEST mistaken reversal', $email, $createdUserId)['status'] ?? '') === 'success', 'Original payment reversal is audited');
    afv_assert(($service->deleteUnpaid((int)$paidThenDeleted['id'], $email)['status'] ?? '') === 'success', 'Reversed original voucher can be deleted');
    $receiptEvidence = [
        'deposit_reference' => $prefix . '_CASHBOOK', 'payment_reason' => 'DEV_TEST finance verified retained payment',
        'received_date' => date('Y-m-d'), 'payment_method' => 'cash', 'retained_confirmed' => '1',
    ];
    $recoveredPaid = $service->recoverDeletedWithPayment([
        'voucher_no' => $paidThenDeleted['voucher_no'], 'candidate_name' => $prefix . '_PAID_THEN_DELETED',
        'amount' => $paidThenDeletedRow['amount'], 'issue_date' => $paidThenDeletedRow['issue_date'],
        'due_date' => $paidThenDeletedRow['due_date'], 'session_id' => $sessionId,
        'evidence_reference' => $prefix . '_PAPER', 'reason' => 'DEV_TEST restore the original paid voucher identity',
        'payment_state' => 'paid',
    ] + $receiptEvidence, $email, $createdUserId);
    afv_assert(($recoveredPaid['status'] ?? '') === 'success', 'Paid-then-reversed voucher is recovered with its verified original receipt');
    $createdIds[] = (int)$recoveredPaid['id'];
    $receiptEvidence['reason'] = $receiptEvidence['payment_reason'];
    $reconciledRow = $conn->query('SELECT status, workflow_status, paid_amount, fee_verified, amount, token FROM admission_form_vouchers WHERE id = ' . (int)$recoveredPaid['id'])->fetch_assoc();
    afv_assert($reconciledRow['status'] === 'paid' && $reconciledRow['workflow_status'] === 'cancelled'
        && (int)$reconciledRow['fee_verified'] === 1 && abs((float)$reconciledRow['paid_amount'] - (float)$reconciledRow['amount']) < .01,
        'Reconciled receipt is paid but still locked out of admissions');
    afv_assert($service->getPrintableByToken((string)$paidThenDeletedRow['token']) === null,
        'Original deleted token cannot print a new payable challan after reconciliation');
    afv_assert($service->getPrintableByToken((string)$reconciledRow['token']) === null,
        'Recovered paid identity cannot print a new payable challan');
    $postingCheck = $conn->query("SELECT COUNT(*) AS total, COALESCE(SUM(ale.debit), 0) AS debits, COALESCE(SUM(ale.credit), 0) AS credits
        FROM accounting_vouchers av JOIN accounting_ledger_entries ale ON ale.voucher_id = av.id AND ale.institution_id = av.institution_id
        WHERE av.institution_id = {$institutionId} AND av.source_module = 'admission_form_voucher'
        AND av.source_id = " . (int)$recoveredPaid['id'] . " AND av.status = 'posted'")->fetch_assoc();
    afv_assert((int)$postingCheck['total'] === 2 && abs((float)$postingCheck['debits'] - (float)$reconciledRow['amount']) < .01
        && abs((float)$postingCheck['credits'] - (float)$reconciledRow['amount']) < .01,
        'Historical reconciliation posts one balanced accounting voucher');
    afv_assert(($service->reconcileRecoveredPayment((int)$recoveredPaid['id'], $receiptEvidence, $email, $createdUserId)['status'] ?? '') === 'error',
        'Reconciliation is single use');
    afv_assert(($service->revertPaid((int)$recoveredPaid['id'], (string)$paidThenDeleted['voucher_no'], 'DEV_TEST attempt ordinary reversal', $email, $createdUserId)['status'] ?? '') === 'error',
        'Ordinary paid-voucher reversal cannot reopen a reconciled historical receipt');
    afv_assert(($service->adjustPaymentDate((int)$recoveredPaid['id'], date('Y-m-d'), 'DEV_TEST attempt ordinary date edit', $createdUserId, $email)['status'] ?? '') === 'error',
        'Ordinary received-date correction cannot alter a reconciled historical receipt');

    $literalWildcardVoucher = $makeVoucher('LITERAL%_WILDCARD');
    $literalWildcardRows = $service->list([
        'q' => $prefix . '_LITERAL%_',
        'session_id' => $sessionId,
    ], 1, 20);
    afv_assert(
        count($literalWildcardRows) === 1 && (int)$literalWildcardRows[0]['id'] === (int)$literalWildcardVoucher['id'],
        'Admission-voucher search treats percent and underscore as literal characters'
    );
    $hannanVoucher = $makeVoucher('ABdul Hannan');
    $hananVoucher = $makeVoucher('ABDUL HANAN');
    foreach (['Abdul Hannan', 'ABDUL HANAN'] as $nameQuery) {
        $similarRows = $service->list(['q' => $nameQuery, 'session_id' => $sessionId], 1, 200);
        $similarIds = array_map(static fn(array $row): int => (int)$row['id'], $similarRows);
        afv_assert(in_array((int)$hannanVoucher['id'], $similarIds, true)
            && in_array((int)$hananVoucher['id'], $similarIds, true),
            'Name search includes Hannan and Hanan spellings regardless of letter case');
    }

    $cancelVoucher = $makeVoucher('CANCEL_PRINT');
    afv_assert($service->getPrintableByToken((string)$cancelVoucher['token']) !== null, 'Unpaid active voucher is printable');
    $cancelRes = $service->cancel((int)$cancelVoucher['id'], $email);
    afv_assert(($cancelRes['status'] ?? '') === 'success', 'Unused unpaid voucher can be cancelled');
    afv_assert($service->getPrintableByToken((string)$cancelVoucher['token']) === null, 'Cancelled voucher token cannot render a payable challan');

    $reissueVoucher = $makeVoucher('REISSUE');
    $beforeReissue = $conn->query("SELECT voucher_no, token, due_date, amount, paid_amount FROM admission_form_vouchers WHERE id = " . (int)$reissueVoucher['id'])->fetch_assoc();
    $replacementDueDate = date('Y-m-d', strtotime((string)$beforeReissue['due_date'] . ' +10 days'));
    $reissueResult = $service->reissue((int)$reissueVoucher['id'], $replacementDueDate, 'DEV_TEST bank declined expired voucher', $email, $createdUserId);
    afv_assert(($reissueResult['status'] ?? '') === 'success', 'Unpaid admission form voucher can be reissued');
    $afterReissue = $conn->query("SELECT voucher_no, token, due_date, amount, paid_amount FROM admission_form_vouchers WHERE id = " . (int)$reissueVoucher['id'])->fetch_assoc();
    afv_assert(preg_match('/^V-\d+$/', (string)($afterReissue['voucher_no'] ?? '')) === 1
        && ($afterReissue['voucher_no'] ?? '') !== ($beforeReissue['voucher_no'] ?? ''),
        'Admission voucher reissue uses the next centralized replacement number');
    afv_assert(($afterReissue['token'] ?? '') !== ($beforeReissue['token'] ?? '') && ($afterReissue['due_date'] ?? '') === $replacementDueDate, 'Admission voucher reissue rotates its token and extends its due date');
    afv_assert((float)$afterReissue['amount'] === (float)$beforeReissue['amount'] && (float)$afterReissue['paid_amount'] === (float)$beforeReissue['paid_amount'], 'Admission voucher reissue preserves all money');
    afv_assert($service->getPrintableByToken((string)$beforeReissue['token']) === null, 'Superseded admission voucher token cannot print');
    $supersededVoucher = $service->getSupersededVoucherByToken((string)$beforeReissue['token']);
    afv_assert(($supersededVoucher['new_voucher_no'] ?? '') === ($afterReissue['voucher_no'] ?? ''), 'Superseded token identifies the current voucher without becoming printable');
    afv_assert($service->getPrintableByToken((string)$afterReissue['token']) !== null, 'Replacement admission voucher token is printable');
    $oldReference = $service->findByRef((string)$beforeReissue['voucher_no']);
    afv_assert(($oldReference['status'] ?? '') === 'error' && ($oldReference['replacement_voucher_no'] ?? '') === ($afterReissue['voucher_no'] ?? ''), 'Old admission voucher reference identifies its replacement');
    afv_assert(($service->deleteUnpaid((int)$reissueVoucher['id'], $email)['status'] ?? '') === 'error', 'Reissued admission voucher cannot be deleted');
    $foreignService = new AdmissionFormVoucherService($conn, $institutionId + 99999, $sessionId, $tz);
    afv_assert(($foreignService->reissue((int)$reissueVoucher['id'], date('Y-m-d', strtotime($replacementDueDate . ' +1 day')), 'DEV_TEST cross tenant reissue', $email, $createdUserId)['status'] ?? '') === 'error', 'Admission voucher reissue fails closed across tenants');

    $futureDateVoucher = $makeVoucher('FUTURE_DATE');
    $futureDateResult = $service->markPaid((int)$futureDateVoucher['id'], $email, 'cash', null, date('Y-m-d', strtotime('+1 day')));
    afv_assert(($futureDateResult['status'] ?? '') === 'error', 'Admission voucher collection rejects a future received date');

    $revertVoucher = $makeVoucher('REVERT');
    $paymentRemark = 'Admission counter receipt #42';
    $receivedDate = date('Y-m-d', strtotime('-5 days'));
    $bankResult = $service->markPaid((int)$revertVoucher['id'], $email, 'voucher', $paymentRemark, $receivedDate);
    afv_assert(($bankResult['status'] ?? '') === 'error', 'Admission-form deposit slips cannot bypass bank reconciliation');
    $bankBlockedRow = $conn->query("SELECT status, paid_amount, fee_verified FROM admission_form_vouchers WHERE id = " . (int)$revertVoucher['id'])->fetch_assoc();
    afv_assert(($bankBlockedRow['status'] ?? '') === 'unpaid' && (float)($bankBlockedRow['paid_amount'] ?? 0) === 0.0 && (int)($bankBlockedRow['fee_verified'] ?? 0) === 0,
        'Rejected admission-form bank evidence leaves the voucher fully outstanding');
    $paidResult = $service->markPaid((int)$revertVoucher['id'], $email, 'cash', $paymentRemark, $receivedDate);
    afv_assert(($paidResult['status'] ?? '') === 'success', 'Cash voucher can be marked paid for revert test');
    $paidRow = $conn->query("SELECT payment_method, payment_notes, paid_at FROM admission_form_vouchers WHERE id = " . (int)$revertVoucher['id'])->fetch_assoc();
    $paidMethod = (string)($paidRow['payment_method'] ?? '');
    afv_assert($paidMethod === 'cash', 'Cash payment method is stored');
    afv_assert(($paidRow['payment_notes'] ?? '') === $paymentRemark, 'Voucher payment remarks are stored separately from issue notes');
    afv_assert(substr((string)($paidRow['paid_at'] ?? ''), 0, 10) === $receivedDate, 'Voucher received date is stored as the financial collection date');
    $accountingVoucher = $conn->query("SELECT id, status FROM accounting_vouchers WHERE institution_id = {$institutionId} AND source_module = 'admission_form_voucher' AND source_id = " . (int)$revertVoucher['id'])->fetch_assoc();
    afv_assert(!empty($accountingVoucher) && ($accountingVoucher['status'] ?? '') === 'posted', 'Form collection posts a source-linked accounting voucher');
    $accountingVoucherId = (int)$accountingVoucher['id'];
    $entryTotals = $conn->query("SELECT ROUND(SUM(debit), 2) AS debits, ROUND(SUM(credit), 2) AS credits FROM accounting_ledger_entries WHERE institution_id = {$institutionId} AND voucher_id = {$accountingVoucherId}")->fetch_assoc();
    afv_assert((float)($entryTotals['debits'] ?? 0) > 0 && (float)$entryTotals['debits'] === (float)$entryTotals['credits'], 'Form collection accounting entries are balanced');
    $correctedReceivedDate = date('Y-m-d', strtotime('-3 days'));
    afv_assert(($service->adjustPaymentDate((int)$revertVoucher['id'], date('Y-m-d', strtotime('+1 day')), 'DEV_TEST future correction', $createdUserId, $email)['status'] ?? '') === 'error', 'Admission form received-date correction rejects future dates');
    afv_assert(($foreignService->adjustPaymentDate((int)$revertVoucher['id'], $correctedReceivedDate, 'DEV_TEST cross tenant correction', $createdUserId, $email)['status'] ?? '') === 'error', 'Admission form received-date correction fails closed across tenants');
    $dateCorrection = $service->adjustPaymentDate((int)$revertVoucher['id'], $correctedReceivedDate, 'DEV_TEST correct counter receipt date', $createdUserId, $email);
    afv_assert(($dateCorrection['status'] ?? '') === 'success', 'Authorized service can correct only the admission form payment received date');
    $correctedPaidAt = (string)($conn->query("SELECT paid_at FROM admission_form_vouchers WHERE id = " . (int)$revertVoucher['id'])->fetch_assoc()['paid_at'] ?? '');
    afv_assert(substr($correctedPaidAt, 0, 10) === $correctedReceivedDate && substr($correctedPaidAt, 11) === substr((string)$paidRow['paid_at'], 11), 'Received-date correction preserves the original collection time');
    $correctedAccounting = $conn->query("SELECT voucher_date FROM accounting_vouchers WHERE id = {$accountingVoucherId} AND institution_id = {$institutionId}")->fetch_assoc();
    $correctedLedgerDates = $conn->query("SELECT COUNT(DISTINCT entry_date) AS date_count, MIN(entry_date) AS entry_date FROM accounting_ledger_entries WHERE institution_id = {$institutionId} AND voucher_id = {$accountingVoucherId}")->fetch_assoc();
    afv_assert(($correctedAccounting['voucher_date'] ?? '') === $correctedReceivedDate && ($correctedLedgerDates['entry_date'] ?? '') === $correctedReceivedDate && (int)($correctedLedgerDates['date_count'] ?? 0) === 1, 'Admission form date correction synchronizes the Daybook voucher and ledger entries');
    $correctionAudit = $conn->query("SELECT action, details FROM admin_logs WHERE institution_id = {$institutionId} AND action = 'ADMISSION_FORM_PAYMENT_DATE_CORRECTED' ORDER BY id DESC LIMIT 1")->fetch_assoc();
    afv_assert(($correctionAudit['action'] ?? '') === 'ADMISSION_FORM_PAYMENT_DATE_CORRECTED' && str_contains((string)($correctionAudit['details'] ?? ''), $receivedDate . ' -> ' . $correctedReceivedDate), 'Admission form date correction records old/new dates and reason in the audit trail');
    afv_assert(($service->adjustPaymentDate((int)$revertVoucher['id'], $correctedReceivedDate, 'DEV_TEST repeated date', $createdUserId, $email)['status'] ?? '') === 'error', 'Admission form correction rejects an unchanged received date');
    $duplicatePost = (new DaybookService($conn, $institutionId))->postAdmissionFormCollectionVoucher((int)$revertVoucher['id']);
    afv_assert(!empty($duplicatePost['already_posted']), 'Form collection accounting posting is idempotent');
    afv_assert(($service->revertPaid((int)$revertVoucher['id'], (string)$revertVoucher['voucher_no'], '', $email)['status'] ?? '') === 'error', 'Revert requires reason');
    afv_assert(($service->revertPaid((int)$revertVoucher['id'], 'WRONG', 'Mistaken collection', $email)['status'] ?? '') === 'error', 'Revert requires matching voucher number');
    $revertRes = $service->revertPaid((int)$revertVoucher['id'], (string)$revertVoucher['voucher_no'], 'Mistaken collection', $email);
    afv_assert(($revertRes['status'] ?? '') === 'success', 'Paid voucher can be reverted when unused and confirmed');
    $row = $conn->query("SELECT status, paid_amount, payment_method, payment_notes, paid_at FROM admission_form_vouchers WHERE id = " . (int)$revertVoucher['id'])->fetch_assoc();
    afv_assert(($row['status'] ?? '') === 'unpaid' && (float)$row['paid_amount'] === 0.0 && empty($row['payment_method']) && empty($row['payment_notes']) && empty($row['paid_at']), 'Revert clears payment state');
    $accountingStatus = (string)($conn->query("SELECT status FROM accounting_vouchers WHERE id = {$accountingVoucherId} AND institution_id = {$institutionId}")->fetch_assoc()['status'] ?? '');
    afv_assert($accountingStatus === 'void', 'Reverting a paid form voids its accounting voucher');

    $paperForm = $makeVoucher('PAPER_PAYMENT');
    $paperCode = 'F-9' . random_int(100000, 999999);
    $batchCode = 'DEV_TEST_PAPER_' . bin2hex(random_bytes(5));
    $batchStmt = $conn->prepare("INSERT INTO emergency_receipt_batches (institution_id,session_id,batch_code,serial_start,serial_end,quantity) VALUES (?,?,?,1,1,1)");
    $batchStmt->bind_param('iis', $institutionId, $sessionId, $batchCode);
    $batchStmt->execute(); $paperBatchId = (int)$conn->insert_id; $batchStmt->close();
    $paperStmt = $conn->prepare("INSERT INTO emergency_receipts (institution_id,batch_id,receipt_code,verification_code) VALUES (?,?,?,'DEVTEST8')");
    $paperStmt->bind_param('iis', $institutionId, $paperBatchId, $paperCode);
    $paperStmt->execute(); $paperReceiptId = (int)$conn->insert_id; $paperStmt->close();
    afv_assert(($service->lookupPaperFormPayment($paperCode, 'WRONG', (string)$paperForm['voucher_no'])['status'] ?? '') === 'error', 'Paper form lookup rejects an invalid validation code');
    afv_assert(($service->lookupPaperFormPayment($paperCode, 'DEVTEST8', (string)$paperForm['voucher_no'])['status'] ?? '') === 'success', 'Unpaid pre-admission form matches a controlled paper voucher');
    $paperAmount = (float)($conn->query('SELECT amount FROM admission_form_vouchers WHERE id=' . (int)$paperForm['id'])->fetch_column());
    afv_assert(($service->collectPaperFormPayment($paperCode, 'DEVTEST8', (string)$paperForm['voucher_no'], $email, $createdUserId, $paperAmount - 1, date('Y-m-d'))['status'] ?? '') === 'error', 'Paper amount mismatch leaves the form and paper voucher available');
    $paperPaid = $service->collectPaperFormPayment($paperCode, 'DEVTEST8', (string)$paperForm['voucher_no'], $email, $createdUserId, $paperAmount, date('Y-m-d'));
    afv_assert(($paperPaid['status'] ?? '') === 'success', 'Paper voucher collects the form fee before student admission');
    $paperState = $conn->query("SELECT v.status form_status,v.paid_amount,r.status receipt_status,r.target_kind,r.target_id,r.amount FROM admission_form_vouchers v JOIN emergency_receipts r ON r.institution_id=v.institution_id AND r.id={$paperReceiptId} WHERE v.id=" . (int)$paperForm['id'])->fetch_assoc();
    afv_assert(($paperState['form_status'] ?? '') === 'paid' && ($paperState['receipt_status'] ?? '') === 'reconciled' && ($paperState['target_kind'] ?? '') === 'form_voucher' && (int)($paperState['target_id'] ?? 0) === (int)$paperForm['id'] && abs((float)$paperState['amount'] - (float)$paperState['paid_amount']) < .01, 'Form payment and paper voucher link atomically for the exact fee amount');
    $paperResults = $service->list(['q' => $paperCode, 'session_id' => $sessionId + 1, 'status' => 'unpaid'], 1, 10);
    afv_assert($service->count(['q' => $paperCode]) === 1 && count($paperResults) === 1
        && (int)$paperResults[0]['id'] === (int)$paperForm['id']
        && ($paperResults[0]['paper_receipt_code'] ?? '') === $paperCode,
        'Paper F-number finds the paid admission form and displays both voucher references');
    $paperPrint = $service->getPrintableByToken((string)$paperForm['token']);
    afv_assert(($paperPrint['data']['paper_receipt_code'] ?? '') === $paperCode,
        'Official form payment receipt includes the paper F-number');
    afv_assert(($service->collectPaperFormPayment($paperCode, 'DEVTEST8', (string)$paperForm['voucher_no'], $email, $createdUserId, $paperAmount)['status'] ?? '') === 'error', 'Used paper voucher cannot pay the form fee twice');
    afv_assert(($service->revertPaid((int)$paperForm['id'], (string)$paperForm['voucher_no'], 'DEV_TEST correction', $email, $createdUserId)['status'] ?? '') === 'error', 'Paper-backed form payment cannot be reverted without finance reconciliation');

    $atomicForm = $makeVoucher('ATOMIC_BANK_ROLLBACK');
    $conn->begin_transaction();
    $atomicResult = $service->markPaid(
        (int)$atomicForm['id'],
        $email,
        'bank_transfer',
        'DEV_TEST outer transaction rollback',
        date('Y-m-d'),
        null,
        true,
        ['outer_transaction' => true]
    );
    $conn->rollback();
    $atomicState = $conn->query('SELECT status,paid_amount FROM admission_form_vouchers WHERE id=' . (int)$atomicForm['id'])->fetch_assoc() ?: [];
    $atomicAccounting = (int)$conn->query("SELECT COUNT(*) FROM accounting_vouchers WHERE institution_id={$institutionId} AND source_module='admission_form_voucher' AND source_id=" . (int)$atomicForm['id'])->fetch_column();
    afv_assert(($atomicResult['status'] ?? '') === 'success' && ($atomicState['status'] ?? '') === 'unpaid'
        && (float)($atomicState['paid_amount'] ?? -1) === 0.0 && $atomicAccounting === 0,
        'Admission-form payment joins an outer reconciliation transaction and rolls back with its bank evidence');

    $conn->query("INSERT INTO global_attendance_settings (institution_id,scanner_class_name,manual_bank_verification_mode) VALUES ({$institutionId},'DEV_TEST Class','reconciliation') ON DUPLICATE KEY UPDATE manual_bank_verification_mode='reconciliation'");
    $bankForm = $makeVoucher('BANK_VERIFICATION');
    $bankReference = 'DEV_TEST_BANK_' . bin2hex(random_bytes(4));
    $bankClaim = $service->collectByRef((string)$bankForm['voucher_no'], $email, 'bank_transfer', 'DEV_TEST pending admission form bank claim', date('Y-m-d'), $createdUserId, $bankReference);
    $bankPending = $conn->query('SELECT status,paid_amount FROM admission_form_vouchers WHERE id=' . (int)$bankForm['id'])->fetch_assoc() ?: [];
    afv_assert(($bankClaim['claim_status'] ?? '') === 'pending' && ($bankPending['status'] ?? '') === 'unpaid' && (float)($bankPending['paid_amount'] ?? -1) === 0.0, 'Admission-form bank claim remains unpaid until statement verification');
    $bankAmount = (float)$conn->query('SELECT amount FROM admission_form_vouchers WHERE id=' . (int)$bankForm['id'])->fetch_column();
    $reconciliation = new BankReconciliationService($conn, $institutionId, $sessionId, $tz);
    $staged = $reconciliation->stageManual(['reference' => (string)$bankForm['voucher_no'], 'amount' => $bankAmount, 'date' => date('Y-m-d'), 'transaction_id' => $bankReference], $createdUserId, $email, 'DEV_TEST Bank');
    $bankBatchIds[] = (int)($staged['batch_id'] ?? 0);
    afv_assert(($staged['status'] ?? '') === 'success' && (int)($staged['matched_rows'] ?? 0) === 1, 'Exact admission-form bank credit stages as an eligible reconciliation row');
    $posted = $reconciliation->post((int)$staged['batch_id'], [(int)$staged['row_id']], $createdUserId, $email, ['id' => $institutionId, 'institution_name' => 'DEV_TEST']);
    $bankVerified = $conn->query('SELECT status,workflow_status,fee_verified FROM admission_form_vouchers WHERE id=' . (int)$bankForm['id'])->fetch_assoc() ?: [];
    $claimVerified = (string)$conn->query('SELECT status FROM admission_form_bank_claims WHERE institution_id=' . $institutionId . ' AND voucher_id=' . (int)$bankForm['id'])->fetch_column();
    afv_assert(($posted['status'] ?? '') === 'success' && ($bankVerified['status'] ?? '') === 'paid' && ($bankVerified['workflow_status'] ?? '') === 'form_paid' && (int)($bankVerified['fee_verified'] ?? 0) === 1 && $claimVerified === 'verified', 'Exact bank evidence pays the admission form and unlocks fee setup through the audited workflow');
    $verifiedBankRevert = $service->revertPaid((int)$bankForm['id'], (string)$bankForm['voucher_no'], 'DEV_TEST generic verified-bank reversal', $email, $createdUserId);
    $verifiedBankDateEdit = $service->adjustPaymentDate((int)$bankForm['id'], date('Y-m-d', strtotime('-1 day')), 'DEV_TEST generic verified-bank date edit', $createdUserId, $email);
    $bankProtected = $conn->query('SELECT status,paid_amount,fee_verified FROM admission_form_vouchers WHERE id=' . (int)$bankForm['id'])->fetch_assoc() ?: [];
    afv_assert(($verifiedBankRevert['status'] ?? '') === 'error' && ($verifiedBankDateEdit['status'] ?? '') === 'error'
        && ($bankProtected['status'] ?? '') === 'paid' && (float)($bankProtected['paid_amount'] ?? 0) === $bankAmount
        && (int)($bankProtected['fee_verified'] ?? 0) === 1,
        'Generic admission-form corrections cannot mutate finalized bank reconciliation evidence');

    $studentId = (int)($conn->query("SELECT id FROM students WHERE institution_id = {$institutionId} ORDER BY id LIMIT 1")->fetch_assoc()['id'] ?? 0);
    if ($studentId > 0) {
        $linkedUnpaidVoucher = $makeVoucher('LINKED_UNPAID');
        $conn->query("UPDATE admission_form_vouchers SET student_id = {$studentId} WHERE id = " . (int)$linkedUnpaidVoucher['id']);
        $linkedUnpaidPay = $service->markPaid((int)$linkedUnpaidVoucher['id'], $email);
        afv_assert(($linkedUnpaidPay['status'] ?? '') === 'error', 'Unpaid voucher linked to student cannot be marked paid');

        $linkedVoucher = $makeVoucher('LINKED');
        afv_assert(($service->markPaid((int)$linkedVoucher['id'], $email)['status'] ?? '') === 'success', 'Linked test voucher marked paid');
        $conn->query("UPDATE admission_form_vouchers SET student_id = {$studentId} WHERE id = " . (int)$linkedVoucher['id']);
        $linkedRes = $service->revertPaid((int)$linkedVoucher['id'], (string)$linkedVoucher['voucher_no'], 'Mistaken collection', $email);
        afv_assert(($linkedRes['status'] ?? '') === 'error', 'Paid voucher linked to student cannot be reverted here');
    }
} finally {
    if ($manualModeRow) {
        $safeManualMode = $previousManualBankMode === 'reconciliation' ? 'reconciliation' : 'direct';
        $conn->query("UPDATE global_attendance_settings SET manual_bank_verification_mode='{$safeManualMode}' WHERE institution_id={$institutionId}");
    } else {
        $conn->query("DELETE FROM global_attendance_settings WHERE institution_id={$institutionId}");
    }
    if ($previousSmtpEnabled === null) {
        unset($_ENV['SMTP_ENABLED']);
    } else {
        $_ENV['SMTP_ENABLED'] = $previousSmtpEnabled;
    }
    $ids = array_values(array_filter(array_map('intval', $createdIds)));
    if ($paperReceiptId > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id={$institutionId} AND target_type='emergency_receipt' AND target_id='{$paperReceiptId}'");
        $conn->query("DELETE FROM emergency_receipts WHERE institution_id={$institutionId} AND id={$paperReceiptId}");
    }
    if ($paperBatchId > 0) $conn->query("DELETE FROM emergency_receipt_batches WHERE institution_id={$institutionId} AND id={$paperBatchId}");
    if ($ids) {
        $idList = implode(',', $ids);
        $conn->query("DELETE FROM admission_form_bank_claims WHERE institution_id = {$institutionId} AND voucher_id IN ({$idList})");
        foreach (array_filter($bankBatchIds) as $bankBatchId) {
            $conn->query("DELETE FROM fee_bank_scroll_allocations WHERE institution_id={$institutionId} AND bank_scroll_row_id IN (SELECT id FROM fee_bank_scroll_rows WHERE institution_id={$institutionId} AND batch_id=" . (int)$bankBatchId . ")");
            $conn->query("DELETE FROM fee_payment_suspense WHERE institution_id={$institutionId} AND bank_scroll_row_id IN (SELECT id FROM fee_bank_scroll_rows WHERE institution_id={$institutionId} AND batch_id=" . (int)$bankBatchId . ")");
            $conn->query("DELETE FROM fee_bank_scroll_rows WHERE institution_id={$institutionId} AND batch_id=" . (int)$bankBatchId);
            $conn->query("DELETE FROM fee_bank_scroll_batches WHERE institution_id={$institutionId} AND id=" . (int)$bankBatchId);
        }
        $accountingIds = $conn->query("SELECT id FROM accounting_vouchers WHERE institution_id = {$institutionId} AND source_module = 'admission_form_voucher' AND source_id IN ({$idList})")->fetch_all(MYSQLI_ASSOC);
        $accountingIds = array_map(static fn(array $row): int => (int)$row['id'], $accountingIds);
        if ($accountingIds) {
            $accountingIdList = implode(',', $accountingIds);
            $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id = {$institutionId} AND voucher_id IN ({$accountingIdList})");
            $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = {$institutionId} AND id IN ({$accountingIdList})");
        }
        $conn->query("DELETE FROM admission_form_voucher_reissues WHERE institution_id = {$institutionId} AND voucher_id IN ({$idList})");
        $conn->query("DELETE FROM admission_form_vouchers WHERE institution_id = {$institutionId} AND id IN (" . implode(',', $ids) . ")");
    }
    $safePrefix = $conn->real_escape_string('%' . $prefix . '%');
    $conn->query("DELETE FROM payment_reference_registry WHERE institution_id = {$institutionId} AND reference_display LIKE '{$safePrefix}'");
    $conn->query("DELETE FROM admin_logs WHERE institution_id = {$institutionId} AND details LIKE '{$safePrefix}'");
    $conn->query("DELETE FROM audit_events WHERE institution_id = {$institutionId} AND (details LIKE '{$safePrefix}' OR summary LIKE '{$safePrefix}')");
    $candidateEmail = $conn->real_escape_string('dev_test_correction_' . strtolower($prefix) . '@example.invalid');
    $conn->query("DELETE FROM email_queue WHERE institution_id = {$institutionId} AND recipient = '{$candidateEmail}'");
    $conn->query("DELETE FROM email_logs WHERE institution_id = {$institutionId} AND recipient = '{$candidateEmail}'");
    if ($createdUserId > 0) {
        $conn->query("DELETE FROM users WHERE institution_id = {$institutionId} AND id = {$createdUserId}");
    }
    $conn->query("DELETE FROM fee_challan_sequences WHERE institution_id = {$institutionId}");
    $restoreSequence = $conn->prepare('INSERT INTO fee_challan_sequences (institution_id, scope_key, next_seq) VALUES (?, ?, ?)');
    foreach ($sequenceSnapshot as $sequenceRow) {
        $scopeKey = (string)$sequenceRow['scope_key'];
        $nextSeq = (int)$sequenceRow['next_seq'];
        $restoreSequence->bind_param('isi', $institutionId, $scopeKey, $nextSeq);
        $restoreSequence->execute();
    }
    $restoreSequence->close();
}

echo "All admission form voucher correction checks passed.\n";
