<?php
/**
 * Admission form voucher correction safety checks.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionFormVoucherService.php';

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
$email = 'dev_test_afv_corrections@example.invalid';
$createdIds = [];

try {
    $makeVoucher = function (string $name) use ($service, $techId, $sessionId, $prefix, $email, &$createdIds): array {
        $res = $service->create([
            'candidate_name' => $prefix . '_' . $name,
            'father_name' => 'Correction Test',
            'phone' => '03000000000',
            'technology_id' => $techId,
            'session_id' => $sessionId,
        ], $email);
        afv_assert(($res['status'] ?? '') === 'success', "Created voucher {$name}");
        $createdIds[] = (int)$res['id'];
        return $res;
    };

    $deleteVoucher = $makeVoucher('DELETE');
    $deleteRes = $service->deleteUnpaid((int)$deleteVoucher['id'], $email);
    afv_assert(($deleteRes['status'] ?? '') === 'success', 'Unused unpaid voucher can be deleted');
    $gone = (int)($conn->query("SELECT COUNT(*) AS c FROM admission_form_vouchers WHERE id = " . (int)$deleteVoucher['id'])->fetch_assoc()['c'] ?? 1);
    afv_assert($gone === 0, 'Deleted unpaid voucher is removed');

    $revertVoucher = $makeVoucher('REVERT');
    afv_assert(($service->markPaid((int)$revertVoucher['id'], $email, 'voucher')['status'] ?? '') === 'success', 'Voucher can be marked paid for revert test');
    $paidMethod = (string)($conn->query("SELECT payment_method FROM admission_form_vouchers WHERE id = " . (int)$revertVoucher['id'])->fetch_assoc()['payment_method'] ?? '');
    afv_assert($paidMethod === 'voucher', 'Voucher payment method is stored');
    afv_assert(($service->revertPaid((int)$revertVoucher['id'], (string)$revertVoucher['voucher_no'], '', $email)['status'] ?? '') === 'error', 'Revert requires reason');
    afv_assert(($service->revertPaid((int)$revertVoucher['id'], 'WRONG', 'Mistaken collection', $email)['status'] ?? '') === 'error', 'Revert requires matching voucher number');
    $revertRes = $service->revertPaid((int)$revertVoucher['id'], (string)$revertVoucher['voucher_no'], 'Mistaken collection', $email);
    afv_assert(($revertRes['status'] ?? '') === 'success', 'Paid voucher can be reverted when unused and confirmed');
    $row = $conn->query("SELECT status, paid_amount, payment_method, paid_at FROM admission_form_vouchers WHERE id = " . (int)$revertVoucher['id'])->fetch_assoc();
    afv_assert(($row['status'] ?? '') === 'unpaid' && (float)$row['paid_amount'] === 0.0 && empty($row['payment_method']) && empty($row['paid_at']), 'Revert clears payment state');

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
    $ids = array_values(array_filter(array_map('intval', $createdIds)));
    if ($ids) {
        $conn->query("DELETE FROM admission_form_vouchers WHERE institution_id = {$institutionId} AND id IN (" . implode(',', $ids) . ")");
    }
    $safePrefix = $conn->real_escape_string('%' . $prefix . '%');
    $conn->query("DELETE FROM admin_logs WHERE institution_id = {$institutionId} AND details LIKE '{$safePrefix}'");
}

echo "All admission form voucher correction checks passed.\n";
