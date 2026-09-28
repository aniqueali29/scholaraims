<?php
require_once __DIR__ . '/../includes/PaymentMethodService.php';

function pm_assert(bool $condition, string $message): void {
    if (!$condition) {
        echo "[FAIL] {$message}\n";
        throw new RuntimeException($message);
    }
    echo "[PASS] {$message}\n";
}

pm_assert(PaymentMethodService::normalize('cash') === 'cash', 'Cash remains cash');
$firstMethod = array_key_first(PaymentMethodService::all());
pm_assert($firstMethod === 'voucher', 'Voucher / Deposit Slip is the first default method');
pm_assert(PaymentMethodService::normalize('Bank Transfer') === 'bank_transfer', 'Bank Transfer label normalizes');
pm_assert(PaymentMethodService::normalize('online') === 'bank_transfer', 'Legacy online normalizes to bank_transfer');
pm_assert(PaymentMethodService::normalize('cheque') === 'bank_transfer', 'Legacy cheque normalizes to bank_transfer');
pm_assert(PaymentMethodService::normalize('voucher') === 'voucher', 'Voucher remains voucher');
pm_assert(PaymentMethodService::isAllowed('voucher'), 'Voucher is an allowed fee collection method');
pm_assert(PaymentMethodService::isBankMethod('voucher'), 'Voucher posts as bank-side method');
pm_assert(!PaymentMethodService::isAllowed('other'), 'Other is no longer allowed for new fee collection');

echo "Payment method service checks passed.\n";
