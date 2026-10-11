<?php
/**
 * Admission form voucher correction safety checks.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionFormVoucherService.php';
require_once __DIR__ . '/../includes/DaybookService.php';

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

$tz = new DateTimeZone('Asia/Karachi');
$service = new AdmissionFormVoucherService($conn, $institutionId, $sessionId, $tz);
$prefix = 'DEV_TEST_AFV_CORR_' . bin2hex(random_bytes(4));
$email = strtolower($prefix) . '@example.invalid';
$createdIds = [];
$createdUserId = 0;
$previousSmtpEnabled = $_ENV['SMTP_ENABLED'] ?? null;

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
        ], $email);
        afv_assert(($res['status'] ?? '') === 'success', "Created voucher {$name}");
        $createdIds[] = (int)$res['id'];
        return $res;
    };

    $deleteVoucher = $makeVoucher('DELETE');
    afv_assert(
        ($deleteVoucher['voucher_no'] ?? '') === 'AF-' . str_pad((string)$deleteVoucher['id'], 5, '0', STR_PAD_LEFT),
        'New admission form voucher uses the short AF-number format'
    );
    $deleteRes = $service->deleteUnpaid((int)$deleteVoucher['id'], $email);
    afv_assert(($deleteRes['status'] ?? '') === 'success', 'Unused unpaid voucher can be deleted');
    $gone = (int)($conn->query("SELECT COUNT(*) AS c FROM admission_form_vouchers WHERE id = " . (int)$deleteVoucher['id'])->fetch_assoc()['c'] ?? 1);
    afv_assert($gone === 0, 'Deleted unpaid voucher is removed');

    $literalWildcardVoucher = $makeVoucher('LITERAL%_WILDCARD');
    $literalWildcardRows = $service->list([
        'q' => '%_',
        'session_id' => $sessionId,
    ], 1, 20);
    afv_assert(
        count($literalWildcardRows) === 1 && (int)$literalWildcardRows[0]['id'] === (int)$literalWildcardVoucher['id'],
        'Admission-voucher search treats percent and underscore as literal characters'
    );

    $cancelVoucher = $makeVoucher('CANCEL_PRINT');
    afv_assert($service->getPrintableByToken((string)$cancelVoucher['token']) !== null, 'Unpaid active voucher is printable');
    $cancelRes = $service->cancel((int)$cancelVoucher['id'], $email);
    afv_assert(($cancelRes['status'] ?? '') === 'success', 'Unused unpaid voucher can be cancelled');
    afv_assert($service->getPrintableByToken((string)$cancelVoucher['token']) === null, 'Cancelled voucher token cannot render a payable challan');

    $revertVoucher = $makeVoucher('REVERT');
    $paidResult = $service->markPaid((int)$revertVoucher['id'], $email, 'voucher');
    afv_assert(($paidResult['status'] ?? '') === 'success', 'Voucher can be marked paid for revert test');
    $paidMethod = (string)($conn->query("SELECT payment_method FROM admission_form_vouchers WHERE id = " . (int)$revertVoucher['id'])->fetch_assoc()['payment_method'] ?? '');
    afv_assert($paidMethod === 'voucher', 'Voucher payment method is stored');
    $accountingVoucher = $conn->query("SELECT id, status FROM accounting_vouchers WHERE institution_id = {$institutionId} AND source_module = 'admission_form_voucher' AND source_id = " . (int)$revertVoucher['id'])->fetch_assoc();
    afv_assert(!empty($accountingVoucher) && ($accountingVoucher['status'] ?? '') === 'posted', 'Form collection posts a source-linked accounting voucher');
    $accountingVoucherId = (int)$accountingVoucher['id'];
    $entryTotals = $conn->query("SELECT ROUND(SUM(debit), 2) AS debits, ROUND(SUM(credit), 2) AS credits FROM accounting_ledger_entries WHERE institution_id = {$institutionId} AND voucher_id = {$accountingVoucherId}")->fetch_assoc();
    afv_assert((float)($entryTotals['debits'] ?? 0) > 0 && (float)$entryTotals['debits'] === (float)$entryTotals['credits'], 'Form collection accounting entries are balanced');
    $duplicatePost = (new DaybookService($conn, $institutionId))->postAdmissionFormCollectionVoucher((int)$revertVoucher['id']);
    afv_assert(!empty($duplicatePost['already_posted']), 'Form collection accounting posting is idempotent');
    afv_assert(($service->revertPaid((int)$revertVoucher['id'], (string)$revertVoucher['voucher_no'], '', $email)['status'] ?? '') === 'error', 'Revert requires reason');
    afv_assert(($service->revertPaid((int)$revertVoucher['id'], 'WRONG', 'Mistaken collection', $email)['status'] ?? '') === 'error', 'Revert requires matching voucher number');
    $revertRes = $service->revertPaid((int)$revertVoucher['id'], (string)$revertVoucher['voucher_no'], 'Mistaken collection', $email);
    afv_assert(($revertRes['status'] ?? '') === 'success', 'Paid voucher can be reverted when unused and confirmed');
    $row = $conn->query("SELECT status, paid_amount, payment_method, paid_at FROM admission_form_vouchers WHERE id = " . (int)$revertVoucher['id'])->fetch_assoc();
    afv_assert(($row['status'] ?? '') === 'unpaid' && (float)$row['paid_amount'] === 0.0 && empty($row['payment_method']) && empty($row['paid_at']), 'Revert clears payment state');
    $accountingStatus = (string)($conn->query("SELECT status FROM accounting_vouchers WHERE id = {$accountingVoucherId} AND institution_id = {$institutionId}")->fetch_assoc()['status'] ?? '');
    afv_assert($accountingStatus === 'void', 'Reverting a paid form voids its accounting voucher');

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
    if ($previousSmtpEnabled === null) {
        unset($_ENV['SMTP_ENABLED']);
    } else {
        $_ENV['SMTP_ENABLED'] = $previousSmtpEnabled;
    }
    $ids = array_values(array_filter(array_map('intval', $createdIds)));
    if ($ids) {
        $idList = implode(',', $ids);
        $accountingIds = $conn->query("SELECT id FROM accounting_vouchers WHERE institution_id = {$institutionId} AND source_module = 'admission_form_voucher' AND source_id IN ({$idList})")->fetch_all(MYSQLI_ASSOC);
        $accountingIds = array_map(static fn(array $row): int => (int)$row['id'], $accountingIds);
        if ($accountingIds) {
            $accountingIdList = implode(',', $accountingIds);
            $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id = {$institutionId} AND voucher_id IN ({$accountingIdList})");
            $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = {$institutionId} AND id IN ({$accountingIdList})");
        }
        $conn->query("DELETE FROM admission_form_vouchers WHERE institution_id = {$institutionId} AND id IN (" . implode(',', $ids) . ")");
    }
    $safePrefix = $conn->real_escape_string('%' . $prefix . '%');
    $conn->query("DELETE FROM admin_logs WHERE institution_id = {$institutionId} AND details LIKE '{$safePrefix}'");
    $conn->query("DELETE FROM audit_events WHERE institution_id = {$institutionId} AND (details LIKE '{$safePrefix}' OR summary LIKE '{$safePrefix}')");
    $candidateEmail = $conn->real_escape_string('dev_test_correction_' . strtolower($prefix) . '@example.invalid');
    $conn->query("DELETE FROM email_queue WHERE institution_id = {$institutionId} AND recipient = '{$candidateEmail}'");
    $conn->query("DELETE FROM email_logs WHERE institution_id = {$institutionId} AND recipient = '{$candidateEmail}'");
    if ($createdUserId > 0) {
        $conn->query("DELETE FROM users WHERE institution_id = {$institutionId} AND id = {$createdUserId}");
    }
}

echo "All admission form voucher correction checks passed.\n";
