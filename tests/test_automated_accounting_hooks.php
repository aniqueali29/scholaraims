<?php
/**
 * Test Suite: Module F Chunk B — Automated Accounting Hooks
 *
 * Verifies:
 * 1. Missing accounting setup fails gracefully with clear error without breaking payments or payroll.
 * 2. Fee collection (cash) creates balanced CRV voucher (Debit: Cash, Credit: Fee Income).
 * 3. Fee collection (bank) creates balanced BRV voucher (Debit: Bank, Credit: Fee Income).
 * 4. Duplicate posting is prevented atomically (same payment/run does not re-post vouchers).
 * 5. Payroll finalization creates balanced CPV (cash) and BPV (bank) vouchers.
 * 6. Daily Daybook summary reconciles all automated voucher movements.
 * 7. Strict multi-tenant boundary isolation between Tenant A and Tenant B.
 */

define('SUPPRESS_ERROR_HANDLER', true);
date_default_timezone_set('Asia/Karachi');
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/DaybookService.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/PayrollService.php';

echo "=== Running Module F Chunk B: Automated Accounting Hooks Test Suite ===\n\n";

$passCount = 0;
$failCount = 0;

function assertHook(bool $condition, string $label): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$label}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$label}\n";
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));

// Setup two isolated test institutions
$stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
$nameA = "DEV_TEST_AutoHook_A_{$suffix}";
$emailA = strtolower($nameA) . '@example.invalid';
$stmt->bind_param('ss', $nameA, $emailA);
$stmt->execute();
$instIdA = (int)$conn->insert_id;

$nameB = "DEV_TEST_AutoHook_B_{$suffix}";
$emailB = strtolower($nameB) . '@example.invalid';
$stmt->bind_param('ss', $nameB, $emailB);
$stmt->execute();
$instIdB = (int)$conn->insert_id;
$stmt->close();

assertHook($instIdA > 0 && $instIdB > 0, "Created isolated test institutions (A: {$instIdA}, B: {$instIdB})");

$sessionIds = [];
$userIds = [];
foreach ([$instIdA => 'A', $instIdB => 'B'] as $institutionId => $label) {
    $sessionName = "DEV_TEST_AutoHook_{$label}_{$suffix}";
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $stmt->execute();
    $sessionIds[$label] = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
    $stmt->bind_param('ii', $sessionIds[$label], $institutionId);
    $stmt->execute();
    $stmt->close();

    $adminName = "DEV_TEST_AutoHook_Admin_{$label}_{$suffix}";
    $adminEmail = strtolower($adminName) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role, name) VALUES (?, ?, ?, 'hash', 'admin', ?)");
    $stmt->bind_param('isss', $institutionId, $adminName, $adminEmail, $adminName);
    $stmt->execute();
    $userIds[$label] = (int)$stmt->insert_id;
    $stmt->close();
}

$sessionIdA = $sessionIds['A'];
$sessionIdB = $sessionIds['B'];
$userIdA = $userIds['A'];
$userIdB = $userIds['B'];
$adminEmailA = strtolower("DEV_TEST_AutoHook_Admin_A_{$suffix}") . '@example.invalid';

try {
    $daybookA = new DaybookService($conn, $instIdA, $userIdA);
    $daybookB = new DaybookService($conn, $instIdB, $userIdB);
    $feeServiceA = new FeeService($conn, $instIdA, $sessionIdA);
    $payrollServiceA = new PayrollService($conn, $userIdA);

    // Create a student in Tenant A
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, email) VALUES (?, ?, ?, ?, ?)");
    $rollA = "RN-{$suffix}-01";
    $studNameA = "Test Student A";
    $studEmailA = "student_a_{$suffix}@example.invalid";
    $stmt->bind_param('iisss', $instIdA, $sessionIdA, $rollA, $studNameA, $studEmailA);
    $stmt->execute();
    $studentIdA = (int)$conn->insert_id;
    $stmt->close();

    // Create a fee invoice in Tenant A
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status) VALUES (?, ?, ?, 'Fall Tuition Fee', CURDATE(), 25000.00, 0.00, 'unpaid')");
    $stmt->bind_param('iii', $instIdA, $sessionIdA, $studentIdA);
    $stmt->execute();
    $invoiceIdA = (int)$conn->insert_id;
    $stmt->close();

    // --------------------------------------------------------------------------
    // 1. Missing Accounting Setup: Fails Gracefully
    // --------------------------------------------------------------------------
    // Record payment when NO chart of accounts or voucher types exist for Tenant A
    $institutionAData = ['institution_name' => $nameA];
    $payResult1 = $feeServiceA->recordPayment($invoiceIdA, 5000.00, 'cash', $userIdA, $adminEmailA, $institutionAData);

    assertHook($payResult1['status'] === 'success', "Operational fee payment succeeds even when Chart of Accounts is missing");
    assertHook(!empty($payResult1['payment_id']), "Payment ID generated and recorded: #{$payResult1['payment_id']}");
    assertHook(!empty($payResult1['accounting']['setup_missing']), "Accounting hook reports setup_missing flag gracefully");
    assertHook(str_contains($payResult1['accounting']['message'], 'account not configured'), "Setup missing message explains which account is needed");

    $cashPayIdA = (int)$payResult1['payment_id'];

    // --------------------------------------------------------------------------
    // 2. Setup Chart of Accounts & Mappings for Tenant A
    // --------------------------------------------------------------------------
    $cashAccIdA = (int)$daybookA->saveAccount([
        'account_code'    => 'CASH_MAIN',
        'account_name'    => 'Main Cash Register',
        'account_type'    => 'asset',
        'normal_balance'  => 'debit',
        'opening_balance' => 10000.00,
        'is_cash_account' => 1,
        'is_bank_account' => 0
    ])['id'];

    $bankAccIdA = (int)$daybookA->saveAccount([
        'account_code'    => 'HBL_OPERATIONAL',
        'account_name'    => 'HBL Operational Account',
        'account_type'    => 'asset',
        'normal_balance'  => 'debit',
        'opening_balance' => 50000.00,
        'is_cash_account' => 0,
        'is_bank_account' => 1
    ])['id'];

    $incomeAccIdA = (int)$daybookA->saveAccount([
        'account_code'    => 'FEE_TUITION_INCOME',
        'account_name'    => 'Student Tuition Revenue',
        'account_type'    => 'income',
        'normal_balance'  => 'credit',
        'opening_balance' => 0.00,
        'is_cash_account' => 0,
        'is_bank_account' => 0
    ])['id'];

    $expenseAccIdA = (int)$daybookA->saveAccount([
        'account_code'    => 'SALARY_EXPENSE',
        'account_name'    => 'Staff Salaries Expense',
        'account_type'    => 'expense',
        'normal_balance'  => 'debit',
        'opening_balance' => 0.00,
        'is_cash_account' => 0,
        'is_bank_account' => 0
    ])['id'];

    assertHook($cashAccIdA > 0 && $bankAccIdA > 0 && $incomeAccIdA > 0 && $expenseAccIdA > 0, "Created standard chart of accounts for Tenant A");

    // Ensure standard default voucher types
    $daybookA->ensureDefaultVoucherTypes();
    $typesA = $daybookA->getVoucherTypes();
    assertHook(count($typesA) >= 5, "Standard voucher types seeded for Tenant A (CRV, CPV, BRV, BPV, JV)");

    // Save explicit mappings
    $daybookA->saveAccountMapping('fee_cash', $cashAccIdA);
    $daybookA->saveAccountMapping('fee_bank', $bankAccIdA);
    $daybookA->saveAccountMapping('fee_income', $incomeAccIdA);
    $daybookA->saveAccountMapping('payroll_cash', $cashAccIdA);
    $daybookA->saveAccountMapping('payroll_bank', $bankAccIdA);
    $daybookA->saveAccountMapping('payroll_expense', $expenseAccIdA);

    $mappingsA = $daybookA->getAccountMappings();
    assertHook(count($mappingsA) === 6, "Saved 6 system account mappings for Tenant A");

    // --------------------------------------------------------------------------
    // 3. Post Fee Collection Voucher (Cash -> CRV)
    // --------------------------------------------------------------------------
    // Post voucher for the earlier cash payment now that accounts are ready
    $postVoucher1 = $daybookA->postFeeCollectionVoucher($cashPayIdA, $userIdA);
    assertHook($postVoucher1['success'] === true, "postFeeCollectionVoucher posted successfully for cash payment");
    assertHook(str_starts_with($postVoucher1['voucher_no'], 'CRV-'), "Cash fee collection generated CRV voucher ({$postVoucher1['voucher_no']})");

    $vDetails1 = $daybookA->getVoucherDetails((int)$postVoucher1['voucher_id']);
    assertHook(!empty($vDetails1) && count($vDetails1['entries']) === 2, "Voucher contains exactly 2 balanced ledger lines");
    assertHook((int)$vDetails1['entries'][0]['account_id'] === $cashAccIdA && (float)$vDetails1['entries'][0]['debit'] === 5000.00, "Line 1 debits Cash Account for Rs. 5,000.00");
    assertHook((int)$vDetails1['entries'][1]['account_id'] === $incomeAccIdA && (float)$vDetails1['entries'][1]['credit'] === 5000.00, "Line 2 credits Fee Income Account for Rs. 5,000.00");

    // --------------------------------------------------------------------------
    // 4. Duplicate Posting Prevention on Fee Collection
    // --------------------------------------------------------------------------
    $dupVoucher1 = $daybookA->postFeeCollectionVoucher($cashPayIdA, $userIdA);
    assertHook($dupVoucher1['success'] === false && !empty($dupVoucher1['already_posted']), "Duplicate fee payment posting prevented atomically (already_posted = true)");
    assertHook($dupVoucher1['voucher_no'] === $postVoucher1['voucher_no'], "Returns existing voucher number without creating new records");

    // --------------------------------------------------------------------------
    // 5. Automated Fee Collection Hook (Bank -> BRV)
    // --------------------------------------------------------------------------
    $payResult2 = $feeServiceA->recordPayment($invoiceIdA, 8000.00, 'bank_transfer', $userIdA, $adminEmailA, $institutionAData, null, null, false, 'DEV_TEST_HOOK_' . $invoiceIdA);
    assertHook($payResult2['status'] === 'success', "Recorded bank transfer fee payment of Rs. 8,000.00");
    assertHook(!empty($payResult2['accounting']['voucher_no']), "FeeService auto-hook triggered and returned voucher: {$payResult2['accounting']['voucher_no']}");
    assertHook(str_starts_with($payResult2['accounting']['voucher_no'], 'BRV-'), "Bank transfer fee payment auto-posted as BRV");

    $vDetails2 = $daybookA->getVoucherDetails((int)$payResult2['accounting']['voucher_id']);
    assertHook((int)$vDetails2['entries'][0]['account_id'] === $bankAccIdA && (float)$vDetails2['entries'][0]['debit'] === 8000.00, "BRV Line 1 debits Bank Account for Rs. 8,000.00");
    assertHook((int)$vDetails2['entries'][1]['account_id'] === $incomeAccIdA && (float)$vDetails2['entries'][1]['credit'] === 8000.00, "BRV Line 2 credits Fee Income Account for Rs. 8,000.00");

    // --------------------------------------------------------------------------
    // 6. Automated Payroll Disbursement Hook (CPV & BPV)
    // --------------------------------------------------------------------------
    // Insert staff members for Tenant A
    $stmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role, name) VALUES (?, ?, ?, 'hash', 'teacher', ?)");
    $uCode1 = "STAFF_CASH_{$suffix}";
    $uEmail1 = strtolower($uCode1) . '@example.invalid';
    $uName1 = "Cash Paid Staff";
    $stmt->bind_param('isss', $instIdA, $uCode1, $uEmail1, $uName1);
    $stmt->execute();
    $staffId1 = (int)$conn->insert_id;

    $uCode2 = "STAFF_BANK_{$suffix}";
    $uEmail2 = strtolower($uCode2) . '@example.invalid';
    $uName2 = "Bank Paid Staff";
    $stmt->bind_param('isss', $instIdA, $uCode2, $uEmail2, $uName2);
    $stmt->execute();
    $staffId2 = (int)$conn->insert_id;
    $stmt->close();

    // Create a draft payroll run in Tenant A
    $monthName = 'September';
    $yearNum = 2026;
    $stmt = $conn->prepare("INSERT INTO staff_payroll_runs (institution_id, payroll_month, payroll_year, status, created_by) VALUES (?, ?, ?, 'draft', ?)");
    $stmt->bind_param('isii', $instIdA, $monthName, $yearNum, $userIdA);
    $stmt->execute();
    $payrollRunIdA = (int)$conn->insert_id;
    $stmt->close();

    // Insert staff payroll items: Staff 1 via Cash (25,000), Staff 2 via Bank (45,000)
    $stmt = $conn->prepare("
        INSERT INTO staff_payroll_items 
            (institution_id, payroll_run_id, staff_id, employee_code, staff_name, cnic_no, disbursement_mode, total_gross, net_salary)
        VALUES 
            (?, ?, ?, 'EMP-01', 'Cash Staff', '42101-0000001-1', 'Cash', 25000.00, 25000.00),
            (?, ?, ?, 'EMP-02', 'Bank Staff', '42101-0000002-2', 'Bank', 45000.00, 45000.00)
    ");
    $stmt->bind_param('iiiiii', $instIdA, $payrollRunIdA, $staffId1, $instIdA, $payrollRunIdA, $staffId2);
    $stmt->execute();
    $stmt->close();

    // Finalize payroll run: triggers automated accounting vouchers
    $finOk = $payrollServiceA->finalizePayrollRun($instIdA, $payrollRunIdA, $userIdA);
    assertHook($finOk === true, "Payroll run #{$payrollRunIdA} finalized successfully");

    // Verify posted vouchers in Daybook
    $vouchersCashStmt = $conn->prepare("SELECT id, voucher_no, voucher_type_id FROM accounting_vouchers WHERE institution_id = ? AND source_module = 'payroll_run_cash' AND source_id = ?");
    $vouchersCashStmt->bind_param('ii', $instIdA, $payrollRunIdA);
    $vouchersCashStmt->execute();
    $cashVoucher = $vouchersCashStmt->get_result()->fetch_assoc();
    $vouchersCashStmt->close();

    assertHook(!empty($cashVoucher), "Automated hook created CPV cash disbursement voucher: {$cashVoucher['voucher_no']}");
    assertHook(str_starts_with($cashVoucher['voucher_no'], 'CPV-'), "Cash disbursement voucher uses CPV prefix");

    $cashVDetails = $daybookA->getVoucherDetails((int)$cashVoucher['id']);
    assertHook((int)$cashVDetails['entries'][0]['account_id'] === $expenseAccIdA && (float)$cashVDetails['entries'][0]['debit'] === 25000.00, "CPV debits Salary Expense for Rs. 25,000.00");
    assertHook((int)$cashVDetails['entries'][1]['account_id'] === $cashAccIdA && (float)$cashVDetails['entries'][1]['credit'] === 25000.00, "CPV credits Cash Account for Rs. 25,000.00");

    $vouchersBankStmt = $conn->prepare("SELECT id, voucher_no, voucher_type_id FROM accounting_vouchers WHERE institution_id = ? AND source_module = 'payroll_run_bank' AND source_id = ?");
    $vouchersBankStmt->bind_param('ii', $instIdA, $payrollRunIdA);
    $vouchersBankStmt->execute();
    $bankVoucher = $vouchersBankStmt->get_result()->fetch_assoc();
    $vouchersBankStmt->close();

    assertHook(!empty($bankVoucher), "Automated hook created BPV bank disbursement voucher: {$bankVoucher['voucher_no']}");
    assertHook(str_starts_with($bankVoucher['voucher_no'], 'BPV-'), "Bank disbursement voucher uses BPV prefix");

    $bankVDetails = $daybookA->getVoucherDetails((int)$bankVoucher['id']);
    assertHook((int)$bankVDetails['entries'][0]['account_id'] === $expenseAccIdA && (float)$bankVDetails['entries'][0]['debit'] === 45000.00, "BPV debits Salary Expense for Rs. 45,000.00");
    assertHook((int)$bankVDetails['entries'][1]['account_id'] === $bankAccIdA && (float)$bankVDetails['entries'][1]['credit'] === 45000.00, "BPV credits Bank Account for Rs. 45,000.00");

    // Duplicate payroll voucher posting prevention
    $dupPayroll = $daybookA->postPayrollDisbursementVouchers($payrollRunIdA, $userIdA);
    assertHook($dupPayroll['success'] === true, "Calling postPayrollDisbursementVouchers again handles already posted runs cleanly");
    assertHook(!empty($dupPayroll['vouchers'][0]['already_posted']), "Flags cash voucher as already_posted");
    assertHook(!empty($dupPayroll['vouchers'][1]['already_posted']), "Flags bank voucher as already_posted");

    // --------------------------------------------------------------------------
    // 7. Reconcile Daybook Summary with Automated Movements
    // --------------------------------------------------------------------------
    $today = date('Y-m-d');
    $summaryA = $daybookA->getDaybookSummary($today);

    // Initial Cash: 10,000.00
    // Cash Fee Receipts: 5,000.00
    // Cash Payroll Payments: 25,000.00
    // Cash Closing: 10,000 + 5,000 - 25,000 = -10,000.00
    assertHook($summaryA['cash_opening'] === 10000.00, "Daybook cash opening is Rs. 10,000.00");
    assertHook($summaryA['cash_receipts'] === 5000.00, "Daybook cash receipts include automated CRV: Rs. 5,000.00");
    assertHook($summaryA['cash_payments'] === 25000.00, "Daybook cash disbursements include automated CPV: Rs. 25,000.00");
    assertHook($summaryA['cash_closing'] === -10000.00, "Daybook cash closing reconciled: Rs. -10,000.00");

    // Initial Bank: 50,000.00
    // Bank Fee Receipts: 8,000.00
    // Bank Payroll Payments: 45,000.00
    // Bank Closing: 50,000 + 8,000 - 45,000 = 13,000.00
    assertHook($summaryA['bank_opening'] === 50000.00, "Daybook bank opening is Rs. 50,000.00");
    assertHook($summaryA['bank_receipts'] === 8000.00, "Daybook bank receipts include automated BRV: Rs. 8,000.00");
    assertHook($summaryA['bank_payments'] === 45000.00, "Daybook bank disbursements include automated BPV: Rs. 45,000.00");
    assertHook($summaryA['bank_closing'] === 13000.00, "Daybook bank closing reconciled: Rs. 13,000.00");

    // --------------------------------------------------------------------------
    // 8. Multi-Tenant Boundary Isolation
    // --------------------------------------------------------------------------
    // Tenant B Daybook summary must be completely 0
    $summaryB = $daybookB->getDaybookSummary($today);
    assertHook($summaryB['cash_closing'] === 0.00 && $summaryB['bank_closing'] === 0.00, "Tenant B daybook summary is completely isolated (0.00 balances)");

    // Tenant B attempting to post Tenant A's payment ID must fail closed
    $crossPay = $daybookB->postFeeCollectionVoucher($cashPayIdA, $userIdB);
    assertHook($crossPay['success'] === false, "Tenant B cannot post vouchers for Tenant A fee payments (fail-closed)");

    // --------------------------------------------------------------------------
    // 9. Fee Payment Void Reversal in Daybook
    // --------------------------------------------------------------------------
    // Void the cash fee payment ($cashPayIdA: Rs. 5,000)
    $voidRes = $feeServiceA->voidPayment($cashPayIdA, $adminEmailA, $userIdA);
    assertHook(($voidRes['status'] ?? '') === 'success', "Voided cash fee payment #{$cashPayIdA} via FeeService");
    assertHook(str_contains($voidRes['message'] ?? '', 'voided'), "FeeService void payment returned confirmation notice with Daybook voucher info");

    // Verify voucher status in Daybook is now 'void'
    $vChkStmt = $conn->prepare("SELECT status, description FROM accounting_vouchers WHERE institution_id = ? AND source_module = 'fee_payment' AND source_id = ?");
    $vChkStmt->bind_param('ii', $instIdA, $cashPayIdA);
    $vChkStmt->execute();
    $voidedVoucher = $vChkStmt->get_result()->fetch_assoc();
    $vChkStmt->close();
    assertHook(($voidedVoucher['status'] ?? '') === 'void', "Daybook fee collection voucher transitioned status to 'void'");
    assertHook(str_contains($voidedVoucher['description'] ?? '', 'VOIDED'), "Voucher description preserved audit trail with [VOIDED] note");

    // Daybook summary must now deduct the voided cash receipt:
    // Cash Opening: 10,000.00
    // Cash Receipts: 0.00 (5,000.00 voided)
    // Cash Payments: 25,000.00 (payroll)
    // Cash Closing: 10,000 - 25,000 = -15,000.00
    $summaryAfterVoid = $daybookA->getDaybookSummary($today);
    assertHook($summaryAfterVoid['cash_receipts'] === 0.00, "Daybook cash receipts decremented to Rs. 0.00 after payment voiding");
    assertHook($summaryAfterVoid['cash_closing'] === -15000.00, "Daybook cash closing reconciled after void: Rs. -15,000.00");

    // --------------------------------------------------------------------------
    // 10. Bulk Mark Paid Automated Daybook Posting
    // --------------------------------------------------------------------------
    // Create a new unpaid fee invoice in Tenant A
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status) VALUES (?, ?, ?, 'Spring Examination Fee', CURDATE(), 6000.00, 0.00, 'unpaid')");
    $stmt->bind_param('iii', $instIdA, $sessionIdA, $studentIdA);
    $stmt->execute();
    $bulkInvIdA = (int)$conn->insert_id;
    $stmt->close();

    $bulkPayRes = $feeServiceA->bulkMarkPaid([$bulkInvIdA], $userIdA, $adminEmailA, $institutionAData);
    assertHook(($bulkPayRes['status'] ?? '') === 'success', "bulkMarkPaid succeeded for invoice #{$bulkInvIdA}");

    // Verify automated CRV voucher posted in Daybook for bulk payment
    $bulkPayStmt = $conn->prepare("SELECT id FROM fee_payments WHERE institution_id = ? AND invoice_id = ? AND status = 'captured'");
    $bulkPayStmt->bind_param('ii', $instIdA, $bulkInvIdA);
    $bulkPayStmt->execute();
    $bulkPayRow = $bulkPayStmt->get_result()->fetch_assoc();
    $bulkPayStmt->close();
    assertHook(!empty($bulkPayRow['id']), "fee_payments record created for bulk mark paid");

    $bulkVStmt = $conn->prepare("SELECT id, voucher_no, status FROM accounting_vouchers WHERE institution_id = ? AND source_module = 'fee_payment' AND source_id = ?");
    $bPayId = (int)$bulkPayRow['id'];
    $bulkVStmt->bind_param('ii', $instIdA, $bPayId);
    $bulkVStmt->execute();
    $bulkVRow = $bulkVStmt->get_result()->fetch_assoc();
    $bulkVStmt->close();
    assertHook(!empty($bulkVRow) && ($bulkVRow['status'] ?? '') === 'posted', "Automated Daybook CRV voucher posted for bulk payment: {$bulkVRow['voucher_no']}");

    // Daybook cash receipts now includes bulk payment: Rs. 6,000.00
    $summaryAfterBulk = $daybookA->getDaybookSummary($today);
    assertHook($summaryAfterBulk['cash_receipts'] === 6000.00, "Daybook cash receipts updated to Rs. 6,000.00 from bulk payment");

    // --------------------------------------------------------------------------
    // 11. Cross-Module Invariant Verification
    // --------------------------------------------------------------------------
    // Total captured payments in DB for Tenant A (8,000 bank + 6,000 bulk cash = 14,000.00)
    $dbCapturedSum = (float)$conn->query("SELECT SUM(amount) FROM fee_payments WHERE institution_id = {$instIdA} AND status = 'captured'")->fetch_row()[0];
    assertHook(abs($dbCapturedSum - 14000.00) < 0.01, "Database fee_payments captured total is Rs. 14,000.00");

    // Fee Reports collected
    $feeReportA = FeeService::getPaymentReport($conn, $instIdA, null, 'today');
    assertHook(abs($feeReportA['total_collected'] - 14000.00) < 0.01, "Fee Reports total_collected reconciles to Rs. 14,000.00");

    // Daybook total fee receipts (cash_receipts + bank_receipts = 6,000 + 8,000 = 14,000.00)
    $daybookReceiptsTotal = $summaryAfterBulk['cash_receipts'] + $summaryAfterBulk['bank_receipts'];
    assertHook(abs($daybookReceiptsTotal - 14000.00) < 0.01, "Daybook total fee receipts ({$daybookReceiptsTotal}) reconciles with Fee Reports ({$feeReportA['total_collected']})");

} finally {
    echo "\nCleaning up test artifacts...\n";
    $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM accounting_vouchers WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM accounting_voucher_sequences WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM accounting_account_mappings WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM accounting_accounts WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM staff_payroll_items WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM fee_payments WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM fee_invoices WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM students WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM audit_events WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM admin_logs WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM users WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("UPDATE institutions SET active_session_id = NULL WHERE id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM institutions WHERE id IN ({$instIdA}, {$instIdB})");
    echo "Teardown complete.\n";
}

echo "\n=================================================================\n";
echo "AUTOMATED ACCOUNTING HOOKS TESTS: {$passCount} PASSED | {$failCount} FAILED\n";
echo "=================================================================\n";

if ($failCount > 0) {
    exit(1);
}
