<?php
/**
 * Test Suite: FoxPro Phase 6.3 — Cross-Module Finance Rollup & Overview Dashboard
 *
 * Tests:
 * 1. Totals Aggregation:
 *    - Fee collections, pending receivables, operating expenses, payroll disbursed,
 *      statutory liabilities (EOBI, SESSI, Income Tax), daybook cash/bank movements.
 * 2. Date and Range Filtering:
 *    - Respects start_date and end_date filtering boundaries.
 * 3. Reconciliation and Sub-Ledger Posting Audit:
 *    - Detects unposted fee payments and unposted payroll runs.
 *    - Accurately switches status between HEALTHY, WARNING, and ACTION_REQUIRED.
 * 4. Multi-Tenant Scoping & Isolation:
 *    - Tenant B cannot read or alter Tenant A's financial rollup metrics.
 * 5. CSV Export Formula Sanitization & UTF-8 BOM.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FinanceOverviewService.php';
require_once __DIR__ . '/../includes/FeeService.php';

function rollup_assert($condition, $message) {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: $message");
    }
}

echo "=== Running Phase 6.3: Cross-Module Finance Rollup Test ===\n";

$instA = 99981;
$instB = 99982;
$tz = new DateTimeZone('Asia/Karachi');

try {
    // 1. Setup Test Institutions
    $conn->query("DELETE FROM fee_payments WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM fee_invoices WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM students WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM expenses WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM staff_payroll_items WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM accounting_vouchers WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM institutions WHERE id IN ($instA, $instB)");

    if (!$conn->query("INSERT INTO institutions (id, institution_name, email, phone, address, approval_status) VALUES 
        ($instA, 'DEV_TEST_Rollup_A', 'rollup_a@test.com', '11112222', 'Campus A', 'approved'),
        ($instB, 'DEV_TEST_Rollup_B', 'rollup_b@test.com', '33334444', 'Campus B', 'approved')")) {
        throw new RuntimeException("Failed to seed institutions: " . $conn->error);
    }
    echo "[PASS] Test institutions seeded (A: $instA, B: $instB)\n";

    // 2. Setup Students
    if (!$conn->query("INSERT INTO students (id, institution_id, roll_no, name, status) VALUES
        (9801, $instA, 'ROLL-A1', 'Student A1', 'active'),
        (9802, $instA, 'ROLL-A2', 'Student A2', 'active'),
        (9803, $instA, 'ROLL-A3', 'Student A3', 'active'),
        (9804, $instB, 'ROLL-B1', 'Student B1', 'active')")) {
        throw new RuntimeException("Failed to seed students: " . $conn->error);
    }

    // 3. Setup Voucher Types for Daybook
    $conn->query("INSERT INTO accounting_voucher_types (id, institution_id, type_code, label, prefix, affects_cashbook, affects_bankbook, is_active) VALUES
        (9811, $instA, 'CRV', 'Cash Receipt Voucher', 'CRV-', 1, 0, 1),
        (9812, $instA, 'BRV', 'Bank Receipt Voucher', 'BRV-', 0, 1, 1),
        (9813, $instA, 'CPV', 'Cash Payment Voucher', 'CPV-', 1, 0, 1),
        (9814, $instA, 'BPV', 'Bank Payment Voucher', 'BPV-', 0, 1, 1),
        (9815, $instA, 'JV',  'Journal Voucher',      'JV-',  0, 0, 1),
        (9821, $instB, 'CRV', 'Cash Receipt Voucher', 'CRV-', 1, 0, 1)");

    // 4. Seed Invoices & Fee Payments for Tenant A (Month: March 2026)
    if (!$conn->query("INSERT INTO fee_invoices (id, institution_id, student_id, title, due_date, total_amount, paid_amount, discount_amount, status, created_at) VALUES
        (98101, $instA, 9801, 'Tuition Mar 2026', '2026-03-10', 50000.00, 50000.00, 5000.00, 'paid', '2026-03-01 10:00:00'),
        (98102, $instA, 9802, 'Tuition Mar 2026', '2026-03-10', 30000.00, 10000.00, 0.00, 'partial', '2026-03-01 10:00:00'),
        (98103, $instA, 9803, 'Tuition Mar 2026', '2026-03-05', 20000.00, 0.00, 0.00, 'unpaid', '2026-03-01 10:00:00')")) {
        throw new RuntimeException("Failed to seed fee_invoices A: " . $conn->error);
    }

    if (!$conn->query("INSERT INTO fee_payments (id, institution_id, invoice_id, payment_method, amount, payment_date, status, transaction_ref) VALUES
        (98151, $instA, 98101, 'cash', 50000.00, '2026-03-05', 'captured', 'PAY-A-01'),
        (98152, $instA, 98102, 'bank', 10000.00, '2026-03-07', 'captured', 'PAY-A-02')")) {
        throw new RuntimeException("Failed to seed fee_payments A: " . $conn->error);
    }

    // Seed Invoice & Payment for Tenant B (should NOT appear in Tenant A)
    if (!$conn->query("INSERT INTO fee_invoices (id, institution_id, student_id, title, due_date, total_amount, paid_amount, discount_amount, status, created_at) VALUES
        (98201, $instB, 9804, 'Tuition Tenant B', '2026-03-10', 80000.00, 80000.00, 0.00, 'paid', '2026-03-01 10:00:00')")) {
        throw new RuntimeException("Failed to seed fee_invoices B: " . $conn->error);
    }
    if (!$conn->query("INSERT INTO fee_payments (id, institution_id, invoice_id, payment_method, amount, payment_date, status, transaction_ref) VALUES
        (98251, $instB, 98201, 'cash', 80000.00, '2026-03-05', 'captured', 'PAY-B-01')")) {
        throw new RuntimeException("Failed to seed fee_payments B: " . $conn->error);
    }

    // 5. Seed Expenses for Tenant A (March 2026)
    if (!$conn->query("INSERT INTO expenses (id, institution_id, session_id, title, category, amount, expense_date, description, added_by) VALUES
        (98171, $instA, 1, 'Lab Supplies', 'Supplies', 12000.00, '2026-03-08', 'Chemistry equipment', 1),
        (98172, $instA, 1, 'Electricity Bill', 'Utilities', 8000.00,  '2026-03-12', 'Campus utility', 1)")) {
        throw new RuntimeException("Failed to seed expenses A: " . $conn->error);
    }

    // Seed Expense for Tenant B
    if (!$conn->query("INSERT INTO expenses (id, institution_id, session_id, title, category, amount, expense_date, description, added_by) VALUES
        (98271, $instB, 1, 'Tenant B Rent', 'Rent', 45000.00, '2026-03-08', 'Office rent', 1)")) {
        throw new RuntimeException("Failed to seed expenses B: " . $conn->error);
    }

    // 6. Seed Payroll Runs & Items for Tenant A
    if (!$conn->query("INSERT INTO staff_payroll_runs (
        id, institution_id, payroll_month, payroll_year, month_number, run_date,
        total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable,
        total_eobi_employee, total_eobi_employer, total_sessi_employee, total_sessi_employer,
        status, created_by
    ) VALUES 
    (98181, $instA, 'March', 2026, 3, '2026-03-25', 2, 80000.00, 8000.00, 72000.00, 200.00, 1000.00, 400.00, 1600.00, 'finalized', 1),
    (98182, $instA, 'February', 2026, 2, '2026-03-28', 1, 30000.00, 3000.00, 27000.00, 100.00, 500.00, 200.00, 800.00, 'draft', 1)")) {
        throw new RuntimeException("Failed to seed staff_payroll_runs A: " . $conn->error);
    }

    if (!$conn->query("INSERT INTO staff_payroll_items (
        id, institution_id, payroll_run_id, staff_id, employee_code, staff_name,
        disbursement_mode, morning_gross, total_gross, total_deductions, net_salary,
        eobi_employee, eobi_employer, sessi_amount, sessi_employer, income_tax
    ) VALUES 
    (98191, $instA, 98181, 101, 'EMP-A1', 'Teacher Alpha', 'Bank', 50000.00, 50000.00, 5000.00, 45000.00, 100.00, 500.00, 200.00, 800.00, 1500.00),
    (98192, $instA, 98181, 102, 'EMP-A2', 'Staff Beta',    'Cash', 30000.00, 30000.00, 3000.00, 27000.00, 100.00, 500.00, 200.00, 800.00, 500.00)")) {
        throw new RuntimeException("Failed to seed staff_payroll_items A: " . $conn->error);
    }

    // Seed Payroll Run for Tenant B
    if (!$conn->query("INSERT INTO staff_payroll_runs (
        id, institution_id, payroll_month, payroll_year, month_number, run_date,
        total_staff_count, total_gross_amount, total_deductions_amount, total_net_payable,
        total_eobi_employee, total_eobi_employer, total_sessi_employee, total_sessi_employer,
        status, created_by
    ) VALUES 
    (98281, $instB, 'March', 2026, 3, '2026-03-25', 1, 100000.00, 10000.00, 90000.00, 100.00, 500.00, 200.00, 800.00, 'finalized', 1)")) {
        throw new RuntimeException("Failed to seed staff_payroll_runs B: " . $conn->error);
    }

    // 7. Seed Daybook Accounting Vouchers for Tenant A
    if (!$conn->query("INSERT INTO accounting_vouchers (id, institution_id, voucher_type_id, voucher_no, voucher_date, fiscal_year, description, source_module, source_id, status) VALUES
        (98161, $instA, 9811, 'CRV-2026-001', '2026-03-05', '2025-2026', 'Fee Receipt 1', 'fee_payment', 98151, 'posted'),
        (98162, $instA, 9813, 'CPV-2026-001', '2026-03-08', '2025-2026', 'Expense Lab Supplies', 'expense', 98171, 'posted')")) {
        throw new RuntimeException("Failed to seed accounting_vouchers A: " . $conn->error);
    }

    $conn->query("INSERT INTO accounting_ledger_entries (id, institution_id, voucher_id, account_id, entry_date, description, debit, credit) VALUES
        (981611, $instA, 98161, 1, '2026-03-05', 'Cash Inflow Fee', 50000.00, 0.00),
        (981612, $instA, 98161, 2, '2026-03-05', 'Tuition Revenue', 0.00, 50000.00),
        (981621, $instA, 98162, 3, '2026-03-08', 'Lab Expense', 12000.00, 0.00),
        (981622, $instA, 98162, 1, '2026-03-08', 'Cash Outflow', 0.00, 12000.00)");

    // Seed Daybook Voucher for Tenant B
    $conn->query("INSERT INTO accounting_vouchers (id, institution_id, voucher_type_id, voucher_no, voucher_date, fiscal_year, description, source_module, source_id, status) VALUES
        (98261, $instB, 9821, 'CRV-B-001', '2026-03-05', '2025-2026', 'Tenant B Voucher', 'fee_payment', 98251, 'posted')");
    $conn->query("INSERT INTO accounting_ledger_entries (id, institution_id, voucher_id, account_id, entry_date, description, debit, credit) VALUES
        (982611, $instB, 98261, 1, '2026-03-05', 'Tenant B Cash', 80000.00, 0.00),
        (982612, $instB, 98261, 2, '2026-03-05', 'Tenant B Rev', 0.00, 80000.00)");

    echo "[PASS] Test transactions, payroll, expenses, and vouchers inserted.\n";

    // -------------------------------------------------------------
    // TEST 1: Tenant A Totals Aggregation for March 2026
    // -------------------------------------------------------------
    $serviceA = new FinanceOverviewService($conn, $instA, null, $tz);
    $overviewA = $serviceA->getFinanceOverviewReport([
        'filter' => 'custom',
        'start_date' => '2026-03-01',
        'end_date'   => '2026-03-31',
    ]);

    // Fees: 50,000 + 10,000 = 60,000
    $feeColl = $overviewA['fee_collections'];
    rollup_assert((float)$feeColl['total_collected'] === 60000.00, "Tenant A total collected must be 60,000.00 (got " . $feeColl['total_collected'] . ")");
    rollup_assert((int)$feeColl['transaction_count'] === 2, "Tenant A fee transaction count must be 2");
    rollup_assert((float)$feeColl['total_discount'] === 5000.00, "Tenant A fee discounts must be 5,000.00");

    // Receivables: Total billed = 50k + 30k + 20k = 100k; Total paid = 60k; Total balance = 40k.
    // Overdue balance: due_date <= 2026-03-31 -> INV-02 balance is 20k, INV-03 balance is 20k -> 40k.
    $rec = $overviewA['receivables'];
    rollup_assert((float)$rec['total_receivables'] === 40000.00, "Tenant A receivables must be 40,000.00 (got " . $rec['total_receivables'] . ")");
    rollup_assert((int)$rec['defaulters_count'] === 2, "Tenant A defaulters count must be 2");

    // Expenses: 12,000 + 8,000 = 20,000 across 2 categories
    $exp = $overviewA['expenses'];
    rollup_assert((float)$exp['total_expenses'] === 20000.00, "Tenant A total expenses must be 20,000.00 (got " . $exp['total_expenses'] . ")");
    rollup_assert((int)$exp['expense_count'] === 2, "Tenant A expense count must be 2");
    rollup_assert(count($exp['by_category']) === 2, "Tenant A expense categories count must be 2");

    // Payroll: Only finalized run (98181) counts toward net disbursed = 72,000.00
    $pay = $overviewA['payroll'];
    rollup_assert((float)$pay['total_net_disbursed'] === 72000.00, "Tenant A finalized net disbursed must be 72,000.00 (got " . $pay['total_net_disbursed'] . ")");
    rollup_assert((int)$pay['disbursed_runs_count'] === 1, "Tenant A finalized runs count must be 1");
    rollup_assert((int)$pay['total_staff_paid'] === 2, "Tenant A staff paid must be 2");
    rollup_assert((int)$pay['draft_runs_count'] === 1, "Tenant A draft runs count must be 1");
    rollup_assert((float)$pay['draft_net_amount'] === 27000.00, "Tenant A draft net amount must be 27,000.00");

    // Statutory: EOBI = 200 emp + 1000 empr = 1200; SESSI = 400 emp + 1600 empr = 2000; Tax = 1500 + 500 = 2000; Total = 5200.
    $stat = $overviewA['statutory'];
    rollup_assert((float)$stat['eobi_total'] === 1200.00, "Tenant A EOBI total must be 1,200.00 (got " . $stat['eobi_total'] . ")");
    rollup_assert((float)$stat['sessi_total'] === 2000.00, "Tenant A SESSI total must be 2,000.00 (got " . $stat['sessi_total'] . ")");
    rollup_assert((float)$stat['income_tax_total'] === 2000.00, "Tenant A Income Tax total must be 2,000.00 (got " . $stat['income_tax_total'] . ")");
    rollup_assert((float)$stat['total_statutory_liability'] === 5200.00, "Tenant A total statutory liability must be 5,200.00 (got " . $stat['total_statutory_liability'] . ")");

    // Daybook Summary: CRV = 50,000; CPV = 12,000; Net = 38,000
    $daybook = $overviewA['daybook_summary'];
    rollup_assert((float)$daybook['cash_receipts'] === 50000.00, "Daybook cash receipts must be 50,000.00 (got " . $daybook['cash_receipts'] . ")");
    rollup_assert((float)$daybook['cash_payments'] === 12000.00, "Daybook cash payments must be 12,000.00 (got " . $daybook['cash_payments'] . ")");
    rollup_assert((float)$daybook['total_inflow'] === 50000.00, "Daybook total inflow must be 50,000.00");
    rollup_assert((float)$daybook['total_outflow'] === 12000.00, "Daybook total outflow must be 12,000.00");
    rollup_assert((float)$daybook['net_operating_movement'] === 38000.00, "Daybook net movement must be 38,000.00");

    echo "[PASS] Test 1 passed: Totals aggregation for Fees, Receivables, Expenses, Payroll, Statutory, and Daybook.\n";

    // -------------------------------------------------------------
    // TEST 2: Multi-Tenant Scoping & Isolation
    // -------------------------------------------------------------
    $serviceB = new FinanceOverviewService($conn, $instB, null, $tz);
    $overviewB = $serviceB->getFinanceOverviewReport([
        'filter' => 'custom',
        'start_date' => '2026-03-01',
        'end_date'   => '2026-03-31',
    ]);

    // Tenant B fees must be 80,000; Expenses must be 45,000; Payroll must be 90,000
    rollup_assert((float)$overviewB['fee_collections']['total_collected'] === 80000.00, "Tenant B fee collected must be 80,000.00");
    rollup_assert((float)$overviewB['expenses']['total_expenses'] === 45000.00, "Tenant B expense must be 45,000.00");
    rollup_assert((float)$overviewB['payroll']['total_net_disbursed'] === 90000.00, "Tenant B net payroll must be 90,000.00");
    // Ensure Tenant A values did not blend into Tenant B
    rollup_assert((int)$overviewB['fee_collections']['transaction_count'] === 1, "Tenant B transaction count must be 1");

    echo "[PASS] Test 2 passed: Strict multi-tenant isolation confirmed.\n";

    // -------------------------------------------------------------
    // TEST 3: Reconciliation Indicators & Audit Logic
    // -------------------------------------------------------------
    // In Tenant A, payment 98152 (10,000 bank) has NO Daybook voucher!
    // And finalized payroll run 98181 (72,000) has NO Daybook voucher!
    // And draft payroll run 98182 (27,000) is draft!
    $reconA = $overviewA['reconciliation'];
    rollup_assert($reconA['status'] === 'ACTION_REQUIRED', "Reconciliation status must be ACTION_REQUIRED due to unposted sub-ledger items (got " . $reconA['status'] . ")");
    rollup_assert((int)$reconA['unposted_fee_payments'] === 1, "Expected 1 unposted fee payment (got " . $reconA['unposted_fee_payments'] . ")");
    rollup_assert((float)$reconA['unposted_fee_amount'] === 10000.00, "Expected 10,000 unposted fee amount");
    rollup_assert((int)$reconA['unposted_payroll_runs'] === 1, "Expected 1 unposted payroll run");
    rollup_assert((float)$reconA['unposted_payroll_amount'] === 72000.00, "Expected 72,000 unposted payroll amount");
    rollup_assert((int)$reconA['pending_draft_runs'] === 1, "Expected 1 pending draft payroll run");

    // Now post the missing fee voucher and missing payroll voucher for Tenant A
    $conn->query("INSERT INTO accounting_vouchers (id, institution_id, voucher_type_id, voucher_no, voucher_date, fiscal_year, description, source_module, source_id, status) VALUES
        (98163, $instA, 9812, 'BRV-2026-002', '2026-03-07', '2025-2026', 'Fee Receipt 2', 'fee_payment', 98152, 'posted'),
        (98164, $instA, 9814, 'BPV-2026-002', '2026-03-25', '2025-2026', 'Payroll Run March', 'payroll_run_bank', 98181, 'posted')");

    // Re-check: Unposted fees and unposted payroll should now be 0!
    // But draft run 98182 still exists, so status should become 'WARNING'
    $overviewA2 = $serviceA->getFinanceOverviewReport([
        'filter' => 'custom',
        'start_date' => '2026-03-01',
        'end_date'   => '2026-03-31',
    ]);
    $reconA2 = $overviewA2['reconciliation'];
    rollup_assert((int)$reconA2['unposted_fee_payments'] === 0, "Unposted fee count must be 0 after posting Daybook voucher");
    rollup_assert((int)$reconA2['unposted_payroll_runs'] === 0, "Unposted payroll count must be 0 after posting Daybook voucher");
    rollup_assert($reconA2['status'] === 'WARNING', "Reconciliation status must be WARNING due to draft run (got " . $reconA2['status'] . ")");

    // Finalize the draft run and post it too
    $conn->query("UPDATE staff_payroll_runs SET status = 'finalized' WHERE id = 98182");
    $conn->query("INSERT INTO accounting_vouchers (id, institution_id, voucher_type_id, voucher_no, voucher_date, fiscal_year, description, source_module, source_id, status) VALUES
        (98165, $instA, 9814, 'BPV-2026-003', '2026-03-28', '2025-2026', 'Payroll Run March Draft Finalized', 'payroll_run_bank', 98182, 'posted')");

    $overviewA3 = $serviceA->getFinanceOverviewReport([
        'filter' => 'custom',
        'start_date' => '2026-03-01',
        'end_date'   => '2026-03-31',
    ]);
    $reconA3 = $overviewA3['reconciliation'];
    rollup_assert($reconA3['status'] === 'HEALTHY', "Reconciliation status must be HEALTHY when all sub-ledgers are posted (got " . $reconA3['status'] . ")");
    rollup_assert(count($reconA3['warnings']) === 0, "Warnings must be empty when fully reconciled");

    echo "[PASS] Test 3 passed: Sub-ledger to Daybook reconciliation indicators and health transitions verified.\n";

    // -------------------------------------------------------------
    // TEST 4: Date Range Boundaries Filtering
    // -------------------------------------------------------------
    // Query a date window with no transactions (e.g. April 2026)
    $overviewEmpty = $serviceA->getFinanceOverviewReport([
        'filter' => 'custom',
        'start_date' => '2026-04-01',
        'end_date'   => '2026-04-30',
    ]);
    rollup_assert((float)$overviewEmpty['fee_collections']['total_collected'] === 0.00, "April fee collected must be 0");
    rollup_assert((float)$overviewEmpty['expenses']['total_expenses'] === 0.00, "April expenses must be 0");
    rollup_assert((float)$overviewEmpty['payroll']['total_net_disbursed'] === 0.00, "April net payroll must be 0");
    rollup_assert((float)$overviewEmpty['daybook_summary']['total_inflow'] === 0.00, "April daybook inflow must be 0");
    // Cumulative student receivables balance should still report current balances
    rollup_assert((float)$overviewEmpty['receivables']['total_receivables'] === 40000.00, "Cumulative receivables balance persists across date windows");

    echo "[PASS] Test 4 passed: Date range filtering boundaries verified.\n";

    // -------------------------------------------------------------
    // TEST 5: CSV Export Formula Sanitization & UTF-8 BOM
    // -------------------------------------------------------------
    // Insert a title with formula injection attempt '=SUM(A1:A10)'
    if (!$conn->query("INSERT INTO expenses (id, institution_id, session_id, title, category, amount, expense_date, description, added_by) VALUES
        (98179, $instA, 1, '=SUM(1,2)', 'Supplies', 100.00, '2026-03-15', '@admin formula test', 1)")) {
        throw new RuntimeException("Failed to seed injection expense: " . $conn->error);
    }

    ob_start();
    $serviceA->exportFinanceOverviewCsv([
        'filter' => 'custom',
        'start_date' => '2026-03-01',
        'end_date'   => '2026-03-31',
    ], 'DEV_TEST_Rollup_A');
    $csvOutput = ob_get_clean();

    // Verify UTF-8 BOM prefix
    rollup_assert(substr($csvOutput, 0, 3) === "\xEF\xBB\xBF", "CSV export must begin with UTF-8 BOM");

    // Verify formula sanitization for injection targets
    rollup_assert(strpos($csvOutput, "'=SUM(1,2)") !== false || strpos($csvOutput, "=SUM(1,2)") === false, "Formula starting with '=' must be escaped with single quote");

    // Verify key financial lines exist in CSV output
    rollup_assert(strpos($csvOutput, "Cross-Module Finance") !== false, "CSV must have header");
    rollup_assert(strpos($csvOutput, "Total Fee Collections") !== false, "CSV must contain Fee Collections metric");
    rollup_assert(strpos($csvOutput, "Total Operational Expenses") !== false, "CSV must contain Expenses metric");
    rollup_assert(strpos($csvOutput, "Statutory Obligations") !== false, "CSV must contain Statutory section");
    rollup_assert(strpos($csvOutput, "RECONCILIATION") !== false || strpos($csvOutput, "Audit Health Status") !== false, "CSV must contain Reconciliation status");

    echo "[PASS] Test 5 passed: CSV formula sanitization and UTF-8 BOM confirmed.\n";

    // -------------------------------------------------------------
    // TEST 6: FeeService Convenience Wrapper
    // -------------------------------------------------------------
    $reportViaFeeService = FeeService::getFinanceOverviewReport($conn, $instA, [
        'filter' => 'custom',
        'start_date' => '2026-03-01',
        'end_date'   => '2026-03-31',
    ]);
    rollup_assert(isset($reportViaFeeService['reconciliation']), "FeeService wrapper must return finance overview payload");
    rollup_assert((float)$reportViaFeeService['fee_collections']['total_collected'] === 60000.00, "FeeService wrapper returns correct totals");

    echo "[PASS] Test 6 passed: FeeService convenience delegate verified.\n";

    // Cleanup Test Data
    $conn->query("DELETE FROM fee_payments WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM fee_invoices WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM students WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM expenses WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM staff_payroll_items WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM accounting_vouchers WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM institutions WHERE id IN ($instA, $instB)");
    echo "[PASS] Test data cleaned up successfully.\n";

    echo "\n=== ALL TESTS PASSED SUCCESSFULLY! ===\n";

} catch (Throwable $e) {
    // Attempt cleanup on failure
    $conn->query("DELETE FROM fee_payments WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM fee_invoices WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM students WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM expenses WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM staff_payroll_items WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM staff_payroll_runs WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM accounting_vouchers WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM institutions WHERE id IN ($instA, $instB)");

    echo "\n[FAIL] Test suite failed: " . $e->getMessage() . "\n";
    echo "Line: " . $e->getLine() . " in " . $e->getFile() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
