<?php
/**
 * ScholarAIMS - FoxPro Finance Reports Phase 5 Test Suite
 * General Ledger / Daybook Analytics Verification
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/DaybookService.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/PreviewService.php';

function ledger_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion Failed: " . $message);
    }
    echo "  [PASS] " . $message . "\n";
}

echo "=== Running FoxPro Finance Reports Phase 5 Test Suite ===\n\n";

$tenantA = 0;
$tenantB = 0;
$createdInvoicesA = [];
$createdPaymentsA = [];

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));

    // 1. Setup Tenant A and Tenant B
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $nameA = "DEV_TEST_GL_A_{$suffix}";
    $emailA = strtolower($nameA) . '@example.invalid';
    $stmt->bind_param('ss', $nameA, $emailA);
    $stmt->execute();
    $tenantA = (int)$conn->insert_id;

    $nameB = "DEV_TEST_GL_B_{$suffix}";
    $emailB = strtolower($nameB) . '@example.invalid';
    $stmt->bind_param('ss', $nameB, $emailB);
    $stmt->execute();
    $tenantB = (int)$conn->insert_id;
    $stmt->close();

    $svcA = new DaybookService($conn, $tenantA);
    $svcB = new DaybookService($conn, $tenantB);

    echo "--- Test 1: Multi-Tenant Setup & Account Seeding ---\n";
    $accA_Cash = (int)$svcA->saveAccount([
        'account_code'    => 'CASH',
        'account_name'    => 'Main Cash Counter',
        'account_type'    => 'asset',
        'normal_balance'  => 'debit',
        'opening_balance' => 1000.00,
        'is_cash_account' => 1,
    ])['id'];

    $accA_Bank = (int)$svcA->saveAccount([
        'account_code'    => 'BANK',
        'account_name'    => 'Primary Bank Account',
        'account_type'    => 'asset',
        'normal_balance'  => 'debit',
        'opening_balance' => 5000.00,
        'is_bank_account' => 1,
    ])['id'];

    $accA_Income = (int)$svcA->saveAccount([
        'account_code'    => 'FEEINC',
        'account_name'    => 'Fee Revenue',
        'account_type'    => 'income',
        'normal_balance'  => 'credit',
        'opening_balance' => 0.00,
    ])['id'];

    $accA_Expense = (int)$svcA->saveAccount([
        'account_code'    => 'EXP',
        'account_name'    => 'Operational Expense',
        'account_type'    => 'expense',
        'normal_balance'  => 'debit',
        'opening_balance' => 0.00,
    ])['id'];

    $accA_AR = (int)$svcA->saveAccount([
        'account_code'    => 'AR',
        'account_name'    => 'Accounts Receivable',
        'account_type'    => 'asset',
        'normal_balance'  => 'debit',
        'opening_balance' => 0.00,
    ])['id'];

    // Tenant B Accounts
    $accB_Cash = (int)$svcB->saveAccount([
        'account_code'    => 'CASH',
        'account_name'    => 'Tenant B Cash',
        'account_type'    => 'asset',
        'normal_balance'  => 'debit',
        'opening_balance' => 250.00,
        'is_cash_account' => 1,
    ])['id'];

    $accB_Income = (int)$svcB->saveAccount([
        'account_code'    => 'SALES',
        'account_name'    => 'Tenant B Sales',
        'account_type'    => 'income',
        'normal_balance'  => 'credit',
    ])['id'];

    ledger_assert($accA_Cash > 0 && $accA_Bank > 0 && $accB_Cash > 0, "Seeded separate accounts for Tenant A and Tenant B");
    $conn->query("UPDATE accounting_accounts SET created_at = '2026-09-01 00:00:00' WHERE institution_id IN ({$tenantA}, {$tenantB})");

    // Configure Voucher Types
    $svcA->ensureDefaultVoucherTypes();
    $svcB->ensureDefaultVoucherTypes();

    // Map system accounts for automated hooks
    $svcA->saveAccountMapping('fee_cash', $accA_Cash);
    $svcA->saveAccountMapping('fee_bank', $accA_Bank);
    $svcA->saveAccountMapping('fee_income', $accA_Income);

    $day1 = '2026-09-01';
    $day2 = '2026-09-02';

    // Post balanced vouchers for Tenant A
    // Voucher 1: CRV Day 1 (Cash 500 Dr, FeeInc 500 Cr)
    $v1 = $svcA->postVoucher('CRV', $day1, [
        ['account_id' => $accA_Cash, 'debit' => 500.00, 'credit' => 0.00],
        ['account_id' => $accA_Income, 'debit' => 0.00, 'credit' => 500.00]
    ], 'Fee collection cash');
    ledger_assert($v1['success'] === true, "Tenant A posted Voucher 1 (CRV 500.00)");

    // Voucher 2: BRV Day 1 (Bank 2000 Dr, FeeInc 2000 Cr)
    $v2 = $svcA->postVoucher('BRV', $day1, [
        ['account_id' => $accA_Bank, 'debit' => 2000.00, 'credit' => 0.00],
        ['account_id' => $accA_Income, 'debit' => 0.00, 'credit' => 2000.00]
    ], 'Fee collection bank');
    ledger_assert($v2['success'] === true, "Tenant A posted Voucher 2 (BRV 2000.00)");

    // Voucher 3: CPV Day 2 (Expense 300 Dr, Cash 300 Cr)
    $v3 = $svcA->postVoucher('CPV', $day2, [
        ['account_id' => $accA_Expense, 'debit' => 300.00, 'credit' => 0.00],
        ['account_id' => $accA_Cash, 'debit' => 0.00, 'credit' => 300.00]
    ], 'Office expense cash');
    ledger_assert($v3['success'] === true, "Tenant A posted Voucher 3 (CPV 300.00)");

    // Voucher 4: BPV Day 2 (Expense 700 Dr, Bank 700 Cr)
    $v4 = $svcA->postVoucher('BPV', $day2, [
        ['account_id' => $accA_Expense, 'debit' => 700.00, 'credit' => 0.00],
        ['account_id' => $accA_Bank, 'debit' => 0.00, 'credit' => 700.00]
    ], 'Vendor payment bank');
    ledger_assert($v4['success'] === true, "Tenant A posted Voucher 4 (BPV 700.00)");

    // Voucher 5: JV Day 2 (Expense 100 Dr, AR 100 Cr)
    $v5 = $svcA->postVoucher('JV', $day2, [
        ['account_id' => $accA_Expense, 'debit' => 100.00, 'credit' => 0.00],
        ['account_id' => $accA_AR, 'debit' => 0.00, 'credit' => 100.00]
    ], 'Journal adjustment');
    ledger_assert($v5['success'] === true, "Tenant A posted Voucher 5 (JV 100.00)");

    // Post voucher for Tenant B (to assert strict isolation)
    $vB = $svcB->postVoucher('CRV', $day1, [
        ['account_id' => $accB_Cash, 'debit' => 150.00, 'credit' => 0.00],
        ['account_id' => $accB_Income, 'debit' => 0.00, 'credit' => 150.00]
    ], 'Tenant B Receipt');
    ledger_assert($vB['success'] === true, "Tenant B posted Voucher B1 (CRV 150.00)");

    echo "\n--- Test 2: Trial Balance Reporting & Double-Entry Equality ---\n";
    $tbA = $svcA->getTrialBalance($day1, $day2);
    ledger_assert($tbA['is_balanced'] === true, "Tenant A Trial Balance confirms double-entry equality (is_balanced = true)");
    ledger_assert(abs($tbA['total_debit'] - 3600.00) < 0.01, "Tenant A Total Period Debits == 3,600.00 (got {$tbA['total_debit']})");
    ledger_assert(abs($tbA['total_credit'] - 3600.00) < 0.01, "Tenant A Total Period Credits == 3,600.00 (got {$tbA['total_credit']})");
    ledger_assert(abs($tbA['difference']) < 0.01, "Trial balance difference == 0.00");

    // Check account closing balances
    $accMap = [];
    foreach ($tbA['accounts'] as $a) {
        $accMap[$a['account_code']] = $a;
    }
    // Cash: starting 1000 + 500 (Dr) - 300 (Cr) = 1200.00
    ledger_assert(abs($accMap['CASH']['closing_balance'] - 1200.00) < 0.01, "Cash closing balance == 1,200.00");
    // Bank: starting 5000 + 2000 (Dr) - 700 (Cr) = 6300.00
    ledger_assert(abs($accMap['BANK']['closing_balance'] - 6300.00) < 0.01, "Bank closing balance == 6,300.00");
    // Expense: 0 + 300 + 700 + 100 = 1100.00
    ledger_assert(abs($accMap['EXP']['closing_balance'] - 1100.00) < 0.01, "Expense closing balance == 1,100.00");
    // Fee Income: 0 + 500 + 2000 = 2500.00
    ledger_assert(abs($accMap['FEEINC']['closing_balance'] - 2500.00) < 0.01, "Fee Revenue closing balance == 2,500.00");

    // Assert Tenant B isolation
    $tbB = $svcB->getTrialBalance($day1, $day2);
    ledger_assert(abs($tbB['total_debit'] - 150.00) < 0.01, "Tenant B debits strictly isolated (got {$tbB['total_debit']}, expected 150.00)");
    ledger_assert(count($tbB['accounts']) === 2, "Tenant B has exactly 2 accounts, excluding Tenant A");

    echo "\n--- Test 3: Cash Book Reporting ---\n";
    $cbA = $svcA->getCashBook($day1, $day2);
    ledger_assert(abs($cbA['opening_balance'] - 1000.00) < 0.01, "Cash Book opening balance == 1,000.00");
    ledger_assert(abs($cbA['total_receipts'] - 500.00) < 0.01, "Cash Book receipts == 500.00");
    ledger_assert(abs($cbA['total_payments'] - 300.00) < 0.01, "Cash Book payments == 300.00");
    ledger_assert(abs($cbA['closing_balance'] - 1200.00) < 0.01, "Cash Book closing balance == 1,200.00");
    ledger_assert(count($cbA['entries']) === 2, "Cash Book contains exactly 2 cash entries");

    // Single day cash book (Day 2)
    $cbA_Day2 = $svcA->getCashBook($day2, $day2);
    ledger_assert(abs($cbA_Day2['opening_balance'] - 1500.00) < 0.01, "Day 2 Cash Book opening includes prior Day 1 movement (1,500.00)");
    ledger_assert(abs($cbA_Day2['closing_balance'] - 1200.00) < 0.01, "Day 2 Cash Book closing == 1,200.00");

    echo "\n--- Test 4: Bank Book Reporting ---\n";
    $bbA = $svcA->getBankBook($day1, $day2);
    ledger_assert(abs($bbA['opening_balance'] - 5000.00) < 0.01, "Bank Book opening balance == 5,000.00");
    ledger_assert(abs($bbA['total_receipts'] - 2000.00) < 0.01, "Bank Book receipts == 2,000.00");
    ledger_assert(abs($bbA['total_payments'] - 700.00) < 0.01, "Bank Book payments == 700.00");
    ledger_assert(abs($bbA['closing_balance'] - 6300.00) < 0.01, "Bank Book closing balance == 6,300.00");
    ledger_assert(count($bbA['entries']) === 2, "Bank Book contains exactly 2 bank entries");

    echo "\n--- Test 5: Voucher Summary by Type ---\n";
    $vsA = $svcA->getVoucherSummary($day1, $day2);
    ledger_assert($vsA['total_vouchers'] === 5, "Voucher summary reports total 5 posted vouchers");
    ledger_assert(abs($vsA['total_debit'] - 3600.00) < 0.01, "Voucher summary total debit == 3,600.00");
    ledger_assert(abs($vsA['total_credit'] - 3600.00) < 0.01, "Voucher summary total credit == 3,600.00");

    $typeMap = [];
    foreach ($vsA['types'] as $t) {
        $typeMap[$t['type_code']] = $t;
    }
    ledger_assert(($typeMap['CRV']['voucher_count'] ?? 0) === 1, "CRV count == 1");
    ledger_assert(($typeMap['BRV']['voucher_count'] ?? 0) === 1, "BRV count == 1");
    ledger_assert(($typeMap['CPV']['voucher_count'] ?? 0) === 1, "CPV count == 1");
    ledger_assert(($typeMap['BPV']['voucher_count'] ?? 0) === 1, "BPV count == 1");
    ledger_assert(($typeMap['JV']['voucher_count'] ?? 0) === 1, "JV count == 1");

    echo "\n--- Test 6: Ledger-Backed Fee Collection Reconciliation ---\n";
    // Create students & invoices for reconciliation testing
    $className = 'BSCS';
    $classStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1)");
    $classStmt->bind_param('is', $tenantA, $className);
    ledger_assert($classStmt->execute(), 'Active academic class fixture inserted: ' . ($classStmt->error ?: 'ok'));
    $classStmt->close();
    $stIns = $conn->prepare("INSERT INTO students (institution_id, name, roll_no, class_name) VALUES (?, ?, ?, 'BSCS')");
    $stNames = ['Alice', 'Bob', 'Charlie', 'David'];
    $stIds = [];
    foreach ($stNames as $sName) {
        $rNo = "R_" . rand(1000, 9999);
        $stIns->bind_param('iss', $tenantA, $sName, $rNo);
        ledger_assert($stIns->execute(), 'Student fixture inserted: ' . ($stIns->error ?: 'ok'));
        $stIds[] = (int)$conn->insert_id;
    }
    $stIns->close();

    $invIns = $conn->prepare("INSERT INTO fee_invoices (institution_id, student_id, title, total_amount, paid_amount, status, due_date, token) VALUES (?, ?, ?, ?, ?, ?, '2026-09-15', ?)");
    $invIds = [];
    foreach ($stIds as $idx => $sId) {
        $token = bin2hex(random_bytes(16));
        $title = "Tuition Fee " . ($idx + 1);
        $amt = 1000.00;
        $paid = 1000.00;
        $stat = 'paid';
        $invIns->bind_param('iisddss', $tenantA, $sId, $title, $amt, $paid, $stat, $token);
        ledger_assert($invIns->execute(), 'Invoice fixture inserted: ' . ($invIns->error ?: 'ok'));
        $invIds[] = (int)$conn->insert_id;
        $createdInvoicesA[] = (int)$conn->insert_id;
    }
    $invIns->close();

    // Payment 1: Matched & Reconciled (Cash $1000)
    $payIns = $conn->prepare("INSERT INTO fee_payments (institution_id, invoice_id, student_id, amount, payment_date, payment_method, status) VALUES (?, ?, ?, ?, ?, ?, 'captured')");
    $pDate1 = '2026-09-05';
    $pAmt1 = 1000.00;
    $pMeth1 = 'cash';
    $payIns->bind_param('iiidss', $tenantA, $invIds[0], $stIds[0], $pAmt1, $pDate1, $pMeth1);
    ledger_assert($payIns->execute(), 'Payment 1 fixture inserted: ' . ($payIns->error ?: 'ok'));
    $pId1 = (int)$conn->insert_id;
    $createdPaymentsA[] = $pId1;
    // Post Daybook hook for Payment 1
    $hookRes = $svcA->postFeeCollectionVoucher($pId1);
    ledger_assert(
        $hookRes['success'] === true,
        "Posted Daybook hook for Payment 1: " . ($hookRes['message'] ?? 'no service message')
    );

    // Payment 2: Missing Daybook Voucher (Bank $500, no voucher posted)
    $pDate2 = '2026-09-05';
    $pAmt2 = 500.00;
    $pMeth2 = 'bank';
    $payIns->bind_param('iiidss', $tenantA, $invIds[1], $stIds[1], $pAmt2, $pDate2, $pMeth2);
    $payIns->execute();
    $pId2 = (int)$conn->insert_id;
    $createdPaymentsA[] = $pId2;

    // Payment 3: Amount Mismatch (Cash $300, post voucher for $250)
    $pDate3 = '2026-09-05';
    $pAmt3 = 300.00;
    $pMeth3 = 'cash';
    $payIns->bind_param('iiidss', $tenantA, $invIds[2], $stIds[2], $pAmt3, $pDate3, $pMeth3);
    $payIns->execute();
    $pId3 = (int)$conn->insert_id;
    $createdPaymentsA[] = $pId3;
    // Custom post voucher for payment 3 with amount mismatch
    $svcA->postVoucher('CRV', $pDate3, [
        ['account_id' => $accA_Cash, 'debit' => 250.00, 'credit' => 0.00],
        ['account_id' => $accA_Income, 'debit' => 0.00, 'credit' => 250.00]
    ], 'Manual collection with mismatch', null, 'fee_payment', $pId3);

    // Payment 4: Date Mismatch (Bank $400 on 2026-09-05, voucher on 2026-09-06)
    $pDate4 = '2026-09-05';
    $pAmt4 = 400.00;
    $pMeth4 = 'bank';
    $payIns->bind_param('iiidss', $tenantA, $invIds[3], $stIds[3], $pAmt4, $pDate4, $pMeth4);
    $payIns->execute();
    $pId4 = (int)$conn->insert_id;
    $createdPaymentsA[] = $pId4;
    $svcA->postVoucher('BRV', '2026-09-06', [
        ['account_id' => $accA_Bank, 'debit' => 400.00, 'credit' => 0.00],
        ['account_id' => $accA_Income, 'debit' => 0.00, 'credit' => 400.00]
    ], 'Late entered voucher', null, 'fee_payment', $pId4);
    $payIns->close();

    // Run reconciliation report
    $recon = $svcA->getFeeCollectionReconciliation('2026-09-01', '2026-09-10');
    ledger_assert($recon['total_payments_count'] === 4, "Reconciliation detected 4 captured payments");
    ledger_assert($recon['reconciled_count'] === 1, "Reconciled count == 1 (Payment 1)");
    ledger_assert($recon['missing_count'] === 1, "Missing voucher count == 1 (Payment 2)");
    ledger_assert($recon['mismatch_count'] === 2, "Mismatch count == 2 (Payments 3 & 4)");
    ledger_assert(abs($recon['reconciliation_rate'] - 25.0) < 0.1, "Reconciliation rate == 25.0%");

    // Verify individual row statuses
    $reconRowMap = [];
    foreach ($recon['rows'] as $r) {
        $reconRowMap[$r['payment_id']] = $r;
    }
    ledger_assert($reconRowMap[$pId1]['status'] === 'reconciled', "Payment 1 status == 'reconciled'");
    ledger_assert($reconRowMap[$pId2]['status'] === 'missing_voucher', "Payment 2 status == 'missing_voucher'");
    ledger_assert($reconRowMap[$pId3]['status'] === 'amount_mismatch', "Payment 3 status == 'amount_mismatch'");
    ledger_assert($reconRowMap[$pId4]['status'] === 'date_mismatch', "Payment 4 status == 'date_mismatch'");

    echo "\n--- Test 7: Receivable Aging Buckets ---\n";
    // Create invoices for aging buckets
    $agingIns = $conn->prepare("INSERT INTO fee_invoices (institution_id, student_id, title, total_amount, paid_amount, status, due_date, token) VALUES (?, ?, ?, ?, 0.00, 'unpaid', ?, ?)");
    
    // Bucket 1: Current (due in future)
    $tCur = bin2hex(random_bytes(16));
    $futDate = date('Y-m-d', strtotime('+10 days'));
    $amtCur = 1500.00;
    $titleCur = 'Fall Tuition';
    $agingIns->bind_param('iisdss', $tenantA, $stIds[0], $titleCur, $amtCur, $futDate, $tCur);
    $agingIns->execute();
    $createdInvoicesA[] = (int)$conn->insert_id;

    // Bucket 2: 1-30 Days (due 15 days ago)
    $t1_30 = bin2hex(random_bytes(16));
    $d15 = date('Y-m-d', strtotime('-15 days'));
    $amt1_30 = 2000.00;
    $title1_30 = 'Lab Fee';
    $agingIns->bind_param('iisdss', $tenantA, $stIds[0], $title1_30, $amt1_30, $d15, $t1_30);
    $agingIns->execute();
    $createdInvoicesA[] = (int)$conn->insert_id;

    // Bucket 3: 31-60 Days (due 45 days ago)
    $t31_60 = bin2hex(random_bytes(16));
    $d45 = date('Y-m-d', strtotime('-45 days'));
    $amt31_60 = 2500.00;
    $title31_60 = 'Library Fee';
    $agingIns->bind_param('iisdss', $tenantA, $stIds[0], $title31_60, $amt31_60, $d45, $t31_60);
    $agingIns->execute();
    $createdInvoicesA[] = (int)$conn->insert_id;

    // Bucket 4: 61-90 Days (due 75 days ago)
    $t61_90 = bin2hex(random_bytes(16));
    $d75 = date('Y-m-d', strtotime('-75 days'));
    $amt61_90 = 3000.00;
    $title61_90 = 'Sports Fee';
    $agingIns->bind_param('iisdss', $tenantA, $stIds[0], $title61_90, $amt61_90, $d75, $t61_90);
    $agingIns->execute();
    $createdInvoicesA[] = (int)$conn->insert_id;

    // Bucket 5: 90+ Days (due 120 days ago)
    $t90p = bin2hex(random_bytes(16));
    $d120 = date('Y-m-d', strtotime('-120 days'));
    $amt90p = 4000.00;
    $title90p = 'Arrears Fee';
    $agingIns->bind_param('iisdss', $tenantA, $stIds[0], $title90p, $amt90p, $d120, $t90p);
    $agingIns->execute();
    $createdInvoicesA[] = (int)$conn->insert_id;
    $agingIns->close();

    $agingRep = FeeService::getReceivableAgingReport($conn, $tenantA);
    ledger_assert(abs($agingRep['total_receivables'] - 13000.00) < 0.01, "Total receivables == 13,000.00 (got {$agingRep['total_receivables']})");
    ledger_assert($agingRep['buckets']['current']['invoice_count'] === 1, "Current bucket has 1 invoice (1,500.00)");
    ledger_assert($agingRep['buckets']['days_1_30']['invoice_count'] === 1, "1-30 days bucket has 1 invoice (2,000.00)");
    ledger_assert($agingRep['buckets']['days_31_60']['invoice_count'] === 1, "31-60 days bucket has 1 invoice (2,500.00)");
    ledger_assert($agingRep['buckets']['days_61_90']['invoice_count'] === 1, "61-90 days bucket has 1 invoice (3,000.00)");
    ledger_assert($agingRep['buckets']['days_90_plus']['invoice_count'] === 1, "90+ days bucket has 1 invoice (4,000.00)");

    // Sum of bucket percentages equals 100%
    $pctSum = array_sum(array_column($agingRep['buckets'], 'percentage'));
    ledger_assert(abs($pctSum - 100.0) < 0.5, "Bucket percentages sum to ~100% ({$pctSum}%)");

    echo "\n--- Test 8: FeeService::getPaymentReport Hub Integration ---\n";
    $reportHub = FeeService::getPaymentReport($conn, $tenantA, null, 'custom', $day1, $day2);
    ledger_assert(isset($reportHub['ledger_analytics']), "Payment report contains ledger_analytics key");
    ledger_assert(isset($reportHub['ledger_analytics']['trial_balance']), "ledger_analytics contains trial_balance");
    ledger_assert(isset($reportHub['ledger_analytics']['cash_book']), "ledger_analytics contains cash_book");
    ledger_assert(isset($reportHub['ledger_analytics']['bank_book']), "ledger_analytics contains bank_book");
    ledger_assert(isset($reportHub['ledger_analytics']['voucher_summary']), "ledger_analytics contains voucher_summary");
    ledger_assert(isset($reportHub['ledger_analytics']['fee_reconciliation']), "ledger_analytics contains fee_reconciliation");
    ledger_assert(isset($reportHub['ledger_analytics']['receivable_aging']), "ledger_analytics contains receivable_aging");

    echo "\n--- Test 9: PreviewService Document Exports & Formula Safety ---\n";
    $prevSvc = new PreviewService($conn, $tenantA, null, new DateTimeZone('Asia/Karachi'));
    $params = ['start_date' => $day1, 'end_date' => $day2];

    $tbExport = $prevSvc->resolvePreviewData('trial_balance', 'csv', $params, $nameA);
    ledger_assert($tbExport !== null && count($tbExport['columns']) === 8, "Trial balance CSV export payload resolved");
    ledger_assert($tbExport['metrics']['total_debit'] > 0, "Trial balance export includes debits metric");

    $cbExport = $prevSvc->resolvePreviewData('cash_book', 'csv', $params, $nameA);
    ledger_assert($cbExport !== null && count($cbExport['rows']) === 2, "Cash book CSV export payload resolved (2 rows)");

    $bbExport = $prevSvc->resolvePreviewData('bank_book', 'csv', $params, $nameA);
    ledger_assert($bbExport !== null && count($bbExport['rows']) === 2, "Bank book CSV export payload resolved (2 rows)");

    $vsExport = $prevSvc->resolvePreviewData('voucher_summary', 'csv', $params, $nameA);
    ledger_assert($vsExport !== null && count($vsExport['rows']) === 5, "Voucher summary CSV export payload resolved (5 voucher types)");

    $frExport = $prevSvc->resolvePreviewData('fee_reconciliation', 'csv', ['start_date' => '2026-09-01', 'end_date' => '2026-09-10'], $nameA);
    ledger_assert($frExport !== null && count($frExport['rows']) === 4, "Fee reconciliation CSV export payload resolved (4 payments)");

    $raExport = $prevSvc->resolvePreviewData('receivable_aging', 'csv', [], $nameA);
    ledger_assert($raExport !== null && count($raExport['rows']) === 5, "Receivable aging CSV export payload resolved (5 aged invoices)");

    // Formula injection safety check:
    // Create an account with a malicious title starting with '='
    $svcA->saveAccount([
        'account_code'   => '=CMD',
        'account_name'   => '+Evil Account',
        'account_type'   => 'expense',
    ]);
    $tbExportSec = $prevSvc->resolvePreviewData('trial_balance', 'csv', $params, $nameA);
    $foundSanitized = false;
    foreach ($tbExportSec['rows'] as $r) {
        if (strpos($r['account_code'], "'=") === 0 || strpos($r['account_name'], "'+") === 0) {
            $foundSanitized = true;
            break;
        }
    }
    ledger_assert($foundSanitized === true, "Preview export enforces defense-in-depth CSV formula escaping (' prefix)");

    echo "\n=======================================================\n";
    echo "🎉 ALL PHASE 5 GENERAL LEDGER TESTS PASSED SUCCESSFULLY!\n";
    echo "=======================================================\n";

} catch (Throwable $e) {
    echo "\n[ERROR]: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
} finally {
    echo "Cleaning up test records...\n";
    if ($tenantA > 0 || $tenantB > 0) {
        $tenants = array_filter([$tenantA, $tenantB]);
        $tIn = implode(',', $tenants);
        $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id IN ($tIn)");
        $conn->query("DELETE FROM accounting_vouchers WHERE institution_id IN ($tIn)");
        $conn->query("DELETE FROM accounting_voucher_sequences WHERE institution_id IN ($tIn)");
        $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id IN ($tIn)");
        $conn->query("DELETE FROM accounting_account_mappings WHERE institution_id IN ($tIn)");
        $conn->query("DELETE FROM accounting_accounts WHERE institution_id IN ($tIn)");
        $conn->query("DELETE FROM fee_payments WHERE institution_id IN ($tIn)");
        $conn->query("DELETE FROM fee_invoice_items WHERE institution_id IN ($tIn)");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id IN ($tIn)");
        $conn->query("DELETE FROM students WHERE institution_id IN ($tIn)");
        $conn->query("DELETE FROM academic_classes WHERE institution_id IN ($tIn)");
        $conn->query("DELETE FROM audit_events WHERE institution_id IN ($tIn)");
        $conn->query("DELETE FROM institutions WHERE id IN ($tIn)");
    }
    echo "Teardown complete.\n";
}
