<?php
/**
 * Module F productization test: configurable accounting/daybook service.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/DaybookService.php';

function daybook_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "  [PASS] $message\n";
}

$tenantA = 0;
$tenantB = 0;
$accountsA = [];
$accountsB = [];

echo "=== Running Module F Daybook Service Test Suite ===\n\n";

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));

    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $nameA = "DEV_TEST_Daybook_A_{$suffix}";
    $emailA = strtolower($nameA) . '@example.invalid';
    $stmt->bind_param('ss', $nameA, $emailA);
    $stmt->execute();
    $tenantA = (int)$conn->insert_id;

    $nameB = "DEV_TEST_Daybook_B_{$suffix}";
    $emailB = strtolower($nameB) . '@example.invalid';
    $stmt->bind_param('ss', $nameB, $emailB);
    $stmt->execute();
    $tenantB = (int)$conn->insert_id;
    $stmt->close();

    $svcA = new DaybookService($conn, $tenantA);
    $svcB = new DaybookService($conn, $tenantB);

    $accountsA['cash'] = (int)$svcA->saveAccount([
        'account_code' => 'CASH',
        'account_name' => 'Main Cash Counter',
        'account_type' => 'asset',
        'opening_balance' => 1000,
        'is_cash_account' => 1,
    ])['id'];
    $accountsA['bank'] = (int)$svcA->saveAccount([
        'account_code' => 'BANK',
        'account_name' => 'Primary Bank Account',
        'account_type' => 'asset',
        'opening_balance' => 5000,
        'is_bank_account' => 1,
    ])['id'];
    $accountsA['income'] = (int)$svcA->saveAccount([
        'account_code' => 'FEEINC',
        'account_name' => 'Fee Income',
        'account_type' => 'income',
    ])['id'];
    $accountsA['expense'] = (int)$svcA->saveAccount([
        'account_code' => 'EXAMEXP',
        'account_name' => 'Exam Expense',
        'account_type' => 'expense',
    ])['id'];

    $accountsB['cash'] = (int)$svcB->saveAccount([
        'account_code' => 'PETTY',
        'account_name' => 'Petty Cash',
        'account_type' => 'asset',
        'opening_balance' => 200,
        'is_cash_account' => 1,
    ])['id'];
    $accountsB['income'] = (int)$svcB->saveAccount([
        'account_code' => 'SALES',
        'account_name' => 'Student Receipts',
        'account_type' => 'income',
    ])['id'];

    daybook_assert($accountsA['cash'] > 0 && $accountsB['cash'] > 0, 'Created separate institution account labels');
    $conn->query("UPDATE accounting_accounts SET created_at = '2026-09-01 00:00:00' WHERE institution_id IN ({$tenantA}, {$tenantB})");

    daybook_assert(($svcA->saveVoucherType([
        'type_code' => 'CRV',
        'label' => 'Cash Receipt Voucher',
        'prefix' => 'A-CRV',
        'affects_cashbook' => 1,
    ])['success'] ?? false) === true, 'Tenant A cash receipt type saved');
    daybook_assert(($svcA->saveVoucherType([
        'type_code' => 'BPV',
        'label' => 'Bank Payment Voucher',
        'prefix' => 'A-BPV',
        'affects_bankbook' => 1,
    ])['success'] ?? false) === true, 'Tenant A bank payment type saved');
    daybook_assert(($svcB->saveVoucherType([
        'type_code' => 'CRV',
        'label' => 'Cash Receipt',
        'prefix' => 'BRC',
        'affects_cashbook' => 1,
    ])['success'] ?? false) === true, 'Tenant B cash receipt type saved');


    $dualFlagAccount = $svcA->saveAccount([
        'account_code' => 'DUALFLAG',
        'account_name' => 'Invalid Cash Bank Account',
        'account_type' => 'asset',
        'is_cash_account' => 1,
        'is_bank_account' => 1,
    ]);
    daybook_assert(($dualFlagAccount['success'] ?? true) === false, 'Rejects accounts marked as both cash and bank');

    $dualFlagVoucherType = $svcA->saveVoucherType([
        'type_code' => 'DUALVT',
        'label' => 'Invalid Dual Voucher Type',
        'prefix' => 'DUALVT',
        'affects_cashbook' => 1,
        'affects_bankbook' => 1,
    ]);
    daybook_assert(($dualFlagVoucherType['success'] ?? true) === false, 'Rejects voucher types marked for both cashbook and bankbook');

    $day1 = '2026-09-04';
    $day2 = '2026-09-05';

    // Day 1 postings
    $d1ReceiptA = $svcA->postVoucher('CRV', $day1, [
        ['account_id' => $accountsA['cash'], 'debit' => 200, 'credit' => 0, 'description' => 'Day 1 cash receipt'],
        ['account_id' => $accountsA['income'], 'debit' => 0, 'credit' => 200, 'description' => 'Day 1 fee income'],
    ], 'Day 1 cash');
    daybook_assert(($d1ReceiptA['success'] ?? false) === true, 'Posted Day 1 cash receipt voucher');

    $d1PaymentA = $svcA->postVoucher('BPV', $day1, [
        ['account_id' => $accountsA['expense'], 'debit' => 50, 'credit' => 0, 'description' => 'Day 1 bank expense'],
        ['account_id' => $accountsA['bank'], 'debit' => 0, 'credit' => 50, 'description' => 'Day 1 bank credit'],
    ], 'Day 1 bank payment');
    daybook_assert(($d1PaymentA['success'] ?? false) === true, 'Posted Day 1 bank payment voucher');

    $summaryD1 = $svcA->getDaybookSummary($day1);
    daybook_assert(abs($summaryD1['cash_opening'] - 1000.00) < 0.01, 'Day 1 cash opening matches static account opening: 1,000.00');
    daybook_assert(abs($summaryD1['cash_closing'] - 1200.00) < 0.01, 'Day 1 cash closing reconciles: 1,200.00');
    daybook_assert(abs($summaryD1['bank_opening'] - 5000.00) < 0.01, 'Day 1 bank opening matches static account opening: 5,000.00');
    daybook_assert(abs($summaryD1['bank_closing'] - 4950.00) < 0.01, 'Day 1 bank closing reconciles: 4,950.00');

    // Day 2 postings
    $receiptA = $svcA->postVoucher('CRV', $day2, [
        ['account_id' => $accountsA['cash'], 'debit' => 300, 'credit' => 0, 'description' => 'Cash fee received'],
        ['account_id' => $accountsA['income'], 'debit' => 0, 'credit' => 300, 'description' => 'Fee income'],
    ], 'Cash fee receipt');
    daybook_assert(($receiptA['success'] ?? false) === true, 'Posted balanced Tenant A cash receipt voucher');
    daybook_assert(($receiptA['voucher_no'] ?? '') === 'A-CRV-2026-00002', 'Tenant A voucher uses configured prefix and fiscal sequence');

    $paymentA = $svcA->postVoucher('BPV', $day2, [
        ['account_id' => $accountsA['expense'], 'debit' => 125, 'credit' => 0, 'description' => 'Exam stationery'],
        ['account_id' => $accountsA['bank'], 'debit' => 0, 'credit' => 125, 'description' => 'Bank paid'],
    ], 'Bank payment');
    daybook_assert(($paymentA['success'] ?? false) === true, 'Posted balanced Tenant A bank payment voucher');
    daybook_assert(($paymentA['voucher_no'] ?? '') === 'A-BPV-2026-00002', 'Tenant A bank payment has independent voucher sequence');

    $receiptB = $svcB->postVoucher('CRV', $day2, [
        ['account_id' => $accountsB['cash'], 'debit' => 75, 'credit' => 0],
        ['account_id' => $accountsB['income'], 'debit' => 0, 'credit' => 75],
    ], 'Tenant B receipt');
    daybook_assert(($receiptB['success'] ?? false) === true, 'Posted balanced Tenant B cash receipt voucher');
    daybook_assert(($receiptB['voucher_no'] ?? '') === 'BRC-2026-00001', 'Tenant B keeps separate voucher prefix and sequence');

    $bad = $svcA->postVoucher('CRV', $day2, [
        ['account_id' => $accountsA['cash'], 'debit' => 50, 'credit' => 0],
        ['account_id' => $accountsA['income'], 'debit' => 0, 'credit' => 49],
    ], 'Bad voucher');
    daybook_assert(($bad['success'] ?? true) === false, 'Rejects unbalanced voucher entries');

    $crossAccount = $svcA->postVoucher('CRV', $day2, [
        ['account_id' => $accountsB['cash'], 'debit' => 10, 'credit' => 0],
        ['account_id' => $accountsA['income'], 'debit' => 0, 'credit' => 10],
    ], 'Cross-tenant account attempt');
    daybook_assert(($crossAccount['success'] ?? true) === false, 'Rejects cross-tenant ledger account usage');

    $badDate = $svcA->postVoucher('CRV', '2026-99-99', [
        ['account_id' => $accountsA['cash'], 'debit' => 10, 'credit' => 0],
        ['account_id' => $accountsA['income'], 'debit' => 0, 'credit' => 10],
    ], 'Invalid date attempt');
    daybook_assert(($badDate['success'] ?? true) === false, 'Rejects invalid voucher dates before posting');

    $singleLine = $svcA->postVoucher('CRV', $day2, [
        ['account_id' => $accountsA['cash'], 'debit' => 10, 'credit' => 0],
    ], 'Single-line voucher attempt');
    daybook_assert(($singleLine['success'] ?? true) === false, 'Rejects vouchers with fewer than two ledger entries');

    $zeroTotal = $svcA->postVoucher('CRV', $day2, [
        ['account_id' => $accountsA['cash'], 'debit' => 0, 'credit' => 0],
        ['account_id' => $accountsA['income'], 'debit' => 0, 'credit' => 0],
    ], 'Zero total voucher attempt');
    daybook_assert(($zeroTotal['success'] ?? true) === false, 'Rejects zero-total vouchers even when debit and credit match');

    $bothSides = $svcA->postVoucher('CRV', $day2, [
        ['account_id' => $accountsA['cash'], 'debit' => 10, 'credit' => 10],
        ['account_id' => $accountsA['income'], 'debit' => 5, 'credit' => 5],
    ], 'Both-sides line attempt');
    daybook_assert(($bothSides['success'] ?? true) === false, 'Rejects ledger lines that contain both debit and credit values');

    $conn->query("UPDATE accounting_accounts SET is_active = 0 WHERE id = {$accountsA['expense']}");
    $inactiveAccount = $svcA->postVoucher('BPV', $day2, [
        ['account_id' => $accountsA['expense'], 'debit' => 10, 'credit' => 0],
        ['account_id' => $accountsA['bank'], 'debit' => 0, 'credit' => 10],
    ], 'Inactive account attempt');
    daybook_assert(($inactiveAccount['success'] ?? true) === false, 'Rejects inactive ledger accounts');
    $conn->query("UPDATE accounting_accounts SET is_active = 1 WHERE id = {$accountsA['expense']}");

    $conn->query("UPDATE accounting_voucher_types SET is_active = 0 WHERE institution_id = {$tenantA} AND type_code = 'CRV'");
    $inactiveVoucherType = $svcA->postVoucher('CRV', $day2, [
        ['account_id' => $accountsA['cash'], 'debit' => 10, 'credit' => 0],
        ['account_id' => $accountsA['income'], 'debit' => 0, 'credit' => 10],
    ], 'Inactive voucher type attempt');
    daybook_assert(($inactiveVoucherType['success'] ?? true) === false, 'Rejects inactive voucher types');
    $conn->query("UPDATE accounting_voucher_types SET is_active = 1 WHERE institution_id = {$tenantA} AND type_code = 'CRV'");



    $tooManyEntries = [];
    for ($i = 0; $i < 101; $i++) {
        $tooManyEntries[] = ['account_id' => ($i % 2 === 0 ? $accountsA['cash'] : $accountsA['income']), 'debit' => ($i % 2 === 0 ? 1 : 0), 'credit' => ($i % 2 === 0 ? 0 : 1)];
    }
    $tooMany = $svcA->postVoucher('CRV', $day2, $tooManyEntries, 'Oversized voucher attempt');
    daybook_assert(($tooMany['success'] ?? true) === false, 'Rejects oversized voucher payloads');

    $cashFlagMutation = $svcA->saveAccount([
        'account_code' => 'CASH',
        'account_name' => 'Main Cash Counter',
        'account_type' => 'asset',
        'opening_balance' => 1000,
        'is_cash_account' => 0,
    ]);
    daybook_assert(($cashFlagMutation['success'] ?? true) === false, 'Rejects cash/bank flag changes after ledger postings');

    $openingMutation = $svcA->saveAccount([
        'account_code' => 'BANK',
        'account_name' => 'Primary Bank Account',
        'account_type' => 'asset',
        'opening_balance' => 9999,
        'is_bank_account' => 1,
    ]);
    daybook_assert(($openingMutation['success'] ?? true) === false, 'Rejects opening balance changes after ledger postings');

    $voucherFlagMutation = $svcA->saveVoucherType([
        'type_code' => 'CRV',
        'label' => 'Cash Receipt Voucher',
        'prefix' => 'A-CRV',
        'affects_bankbook' => 1,
    ]);
    daybook_assert(($voucherFlagMutation['success'] ?? true) === false, 'Rejects cashbook/bankbook impact changes after vouchers are posted');

    daybook_assert($svcA->saveAccountMapping('fee_cash', $accountsA['cash']) === true, 'Allows whitelisted account mappings for tenant accounts');
    daybook_assert($svcA->saveAccountMapping('evil_mapping_key', $accountsA['cash']) === false, 'Rejects non-whitelisted account mapping keys');
    daybook_assert($svcA->saveAccountMapping('fee_cash', $accountsB['cash']) === false, 'Rejects cross-tenant account mappings');



    $renameBypass = $svcA->saveAccount([
        'account_id' => $accountsA['cash'],
        'account_code' => 'BANK',
        'account_name' => 'Hijacked Bank Account',
        'account_type' => 'asset',
        'opening_balance' => 1000,
        'is_cash_account' => 1,
    ]);
    daybook_assert(($renameBypass['success'] ?? true) === false, 'Rejects account edit attempts that change account code by forged POST');

    $voucherRenameBypass = $svcA->saveVoucherType([
        'voucher_type_id' => $svcA->saveVoucherType([
            'type_code' => 'TMP',
            'label' => 'Temporary Voucher Type',
            'prefix' => 'TMP',
        ])['id'],
        'type_code' => 'CRV',
        'label' => 'Hijacked Cash Receipt',
        'prefix' => 'TMP',
    ]);
    daybook_assert(($voucherRenameBypass['success'] ?? true) === false, 'Rejects voucher type edit attempts that change type code by forged POST');

    $summaryA = $svcA->getDaybookSummary($day2);
    daybook_assert(abs($summaryA['cash_opening'] - 1200.00) < 0.01, 'Day 2 cash opening includes Day 1 prior movement (1,200.00)');
    daybook_assert(abs($summaryA['cash_closing'] - 1500.00) < 0.01, 'Tenant A cashbook closing balance reconciles across multiple days (1,500.00)');
    daybook_assert(abs($summaryA['bank_opening'] - 4950.00) < 0.01, 'Day 2 bank opening includes Day 1 prior movement (4,950.00)');
    daybook_assert(abs($summaryA['bank_closing'] - 4825.00) < 0.01, 'Tenant A bankbook closing balance reconciles across multiple days (4,825.00)');

    $liquidityA = $svcA->getLiquiditySummary();
    daybook_assert(abs($liquidityA['cash_closing_balance'] - 1500.00) < 0.01, 'Dashboard cash liquidity matches the detailed cashbook');
    daybook_assert(abs($liquidityA['bank_closing_balance'] - 4825.00) < 0.01, 'Dashboard bank liquidity matches the detailed bankbook');

    $lateAccount = $svcA->saveAccount([
        'account_code' => 'LATEBANK',
        'account_name' => 'Later Bank Account',
        'account_type' => 'asset',
        'opening_balance' => 9000,
        'is_bank_account' => 1,
    ]);
    daybook_assert(($lateAccount['success'] ?? false) === true, 'Creates later account for historical opening balance regression');
    $conn->query("UPDATE accounting_accounts SET created_at = '2026-09-06 00:00:00' WHERE id = " . (int)$lateAccount['id']);
    $summaryBeforeLateAccount = $svcA->getDaybookSummary($day2);
    daybook_assert(abs($summaryBeforeLateAccount['bank_closing'] - 4825.00) < 0.01, 'Later-created bank account opening does not rewrite older daybook summaries');

    $conn->query("UPDATE accounting_accounts SET is_active = 0 WHERE id = {$accountsA['bank']}");
    $summaryAfterDeactivate = $svcA->getDaybookSummary($day2);
    daybook_assert(abs($summaryAfterDeactivate['bank_closing'] - 4825.00) < 0.01, 'Deactivating an account does not rewrite older daybook summaries');
    $conn->query("UPDATE accounting_accounts SET is_active = 1 WHERE id = {$accountsA['bank']}");

    // Verify historical integrity: querying Day 1 again must not be affected by Day 2
    $summaryD1Historical = $svcA->getDaybookSummary($day1);
    daybook_assert(abs($summaryD1Historical['cash_closing'] - 1200.00) < 0.01, 'Historical Day 1 cash closing remains unaffected by future Day 2 vouchers');

    $summaryB = $svcB->getDaybookSummary($day2);
    daybook_assert(abs($summaryB['cash_closing'] - 275.00) < 0.01, 'Tenant B cashbook balance remains isolated');

    echo "\n>>> ALL MODULE F DAYBOOK TESTS PASSED <<<\n\n";
} catch (Throwable $e) {
    echo "\n[ERROR]: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
} finally {
    echo "Cleaning up test artifacts...\n";
    foreach ([$tenantA, $tenantB] as $tenantId) {
        if ($tenantId > 0) {
            $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id = {$tenantId}");
            $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = {$tenantId}");
            $conn->query("DELETE FROM accounting_voucher_sequences WHERE institution_id = {$tenantId}");
            $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id = {$tenantId}");
            $conn->query("DELETE FROM accounting_accounts WHERE institution_id = {$tenantId}");
            $conn->query("DELETE FROM institutions WHERE id = {$tenantId}");
        }
    }
    echo "Teardown complete.\n";
}
