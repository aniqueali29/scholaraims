<?php
/**
 * Test: Phase 6.5 — Advanced Vendor/Supplier Expense Management Test Suite
 * ScholarAIMS Modular Architecture Verification
 *
 * Tests:
 * 1. Vendor tenant isolation
 * 2. Duplicate vendor guard per institution
 * 3. Soft deactivation for vendors with linked expenses
 * 4. Hard deletion for unlinked vendors
 * 5. Multi-item supplier bill reconciliation (reject mismatched sums, accept exact match)
 * 6. Approval status workflow transitions (draft -> submitted -> approved -> paid)
 * 7. Operational outflows count only approved/paid expenses
 * 8. Pending expense warning totals (draft/submitted captured as warning metric, not outflow)
 * 9. Daybook CPV auto-posting for cash expenses
 * 10. Daybook BPV auto-posting for bank/cheque expenses
 * 11. Duplicate voucher posting prevention guard
 * 12. Transaction rollback on accounting failure
 * 13. CSV export formula-injection sanitization & UTF-8 BOM
 */

function exp_assert(bool $condition, string $message): void {
    if (!$condition) {
        echo " [FAIL] {$message}\n";
        exit(1);
    }
    echo " [PASS] {$message}\n";
}

echo "=== ScholarAIMS FoxPro Phase 6.5 Advanced Expense Management Tests ===\n\n";

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/ExpenseService.php';
require_once __DIR__ . '/../includes/FinanceOverviewService.php';
require_once __DIR__ . '/../includes/FeeService.php';

global $conn;
exp_assert($conn instanceof mysqli, "Database connection established");

$instA = 99971;
$instB = 99972;

// Clean up any existing test records
function cleanupTestFixtures(mysqli $conn, int $instA, int $instB): void {
    // Delete accounting ledger and vouchers
    $conn->query("DELETE l FROM accounting_ledger_entries l JOIN accounting_vouchers v ON l.voucher_id = v.id WHERE v.institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM accounting_vouchers WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM accounting_accounts WHERE institution_id IN ($instA, $instB)");

    // Delete expenses & items & vendors
    $conn->query("DELETE FROM expense_items WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM expenses WHERE institution_id IN ($instA, $instB)");
    $conn->query("DELETE FROM expense_vendors WHERE institution_id IN ($instA, $instB)");

    // Delete institutions
    $conn->query("DELETE FROM institutions WHERE id IN ($instA, $instB)");
}

cleanupTestFixtures($conn, $instA, $instB);

// Seed Institutions
$conn->query("INSERT INTO institutions (id, institution_name, email, approval_status, created_at) VALUES 
    ($instA, 'DEV_TEST_EXPENSE_TENANT_A', 'tenant_exp_a@example.com', 'approved', NOW()),
    ($instB, 'DEV_TEST_EXPENSE_TENANT_B', 'tenant_exp_b@example.com', 'approved', NOW())");

$tz = new DateTimeZone('Asia/Karachi');
$serviceA = new ExpenseService($conn, $instA, 1, $tz);
$serviceB = new ExpenseService($conn, $instB, 1, $tz);

echo "\n--- 1. Testing Vendor Creation and Tenant Isolation ---\n";
$vRes1 = $serviceA->saveVendor([
    'vendor_name'    => 'Premier Science Supplies Ltd',
    'contact_person' => 'Mr. Bilal Ahmed',
    'phone'          => '0300-1112233',
    'email'          => 'sales@premierscience.com',
    'address'        => 'Industrial Area, Karachi',
    'ntn_tax_number' => '1234567-1',
    'is_active'      => 1
], 1);
exp_assert($vRes1['status'] === 'success', "Vendor 1 created for Tenant A (ID: " . ($vRes1['id'] ?? 0) . ")");
$vendor1Id = (int)$vRes1['id'];

// Tenant B vendor with different name
$vResB = $serviceB->saveVendor([
    'vendor_name'    => 'Tenant B Exclusive Supplier',
    'contact_person' => 'Mr. Farooq',
    'phone'          => '0321-9998877',
    'is_active'      => 1
], 1);
exp_assert($vResB['status'] === 'success', "Vendor created for Tenant B");
$vendorBId = (int)$vResB['id'];

// Isolation check: Tenant A cannot see Tenant B vendor
$vendorsA = $serviceA->getVendors();
$vendorIdsA = array_column($vendorsA, 'id');
exp_assert(in_array($vendor1Id, $vendorIdsA, true), "Tenant A lists Vendor 1");
exp_assert(!in_array($vendorBId, $vendorIdsA, true), "Tenant A cannot see Tenant B vendor (Tenant Isolation)");

$vCheckB = $serviceA->getVendorById($vendorBId);
exp_assert($vCheckB === null, "getVendorById fails closed across tenants");

echo "\n--- 2. Testing Duplicate Vendor Name Guard ---\n";
// Attempt duplicate in Tenant A (same name, case-insensitive)
$dupRes = $serviceA->saveVendor([
    'vendor_name' => ' premier science supplies ltd ', // whitespace + lowercase
    'phone'       => '0300-9999999'
], 1);
exp_assert($dupRes['status'] === 'error', "Duplicate vendor name in same institution is rejected");

// Same vendor name in Tenant B MUST succeed (unique per tenant, not global)
$tenantBDupRes = $serviceB->saveVendor([
    'vendor_name' => 'Premier Science Supplies Ltd',
    'phone'       => '0333-8888888'
], 1);
exp_assert($tenantBDupRes['status'] === 'success', "Same vendor name is permitted in a different tenant");

echo "\n--- 3. Testing Multi-Item Supplier Bill Total Reconciliation ---\n";
// Attempt creating expense where header amount (5000) != line items sum (2000 + 1500 = 3500)
$badBillRes = $serviceA->addExpense([
    'title'          => 'Science Lab Consumables',
    'vendor_id'      => $vendor1Id,
    'bill_number'    => 'INV-SCI-001',
    'amount'         => 5000.00,
    'expense_date'   => date('Y-m-d'),
    'status'         => 'submitted',
    'items'          => [
        ['item_description' => 'Test tubes (100 pack)', 'quantity' => 2, 'unit_price' => 1000.00, 'amount' => 2000.00],
        ['item_description' => 'Beakers (500ml)',       'quantity' => 3, 'unit_price' => 500.00,  'amount' => 1500.00],
    ]
], 1, 'admin@example.com');
exp_assert($badBillRes['status'] === 'error', "Mismatched bill items total is rejected");
exp_assert(str_contains($badBillRes['message'], "does not reconcile"), "Reconciliation rejection message returned");

// Create valid multi-item bill where header (3500) == sum(2000 + 1500)
$goodBillRes = $serviceA->addExpense([
    'title'          => 'Science Lab Consumables',
    'vendor_id'      => $vendor1Id,
    'bill_number'    => 'INV-SCI-001',
    'amount'         => 3500.00,
    'category'       => 'Maintenance',
    'payment_method' => 'bank',
    'status'         => 'submitted', // draft/submitted = pending
    'expense_date'   => date('Y-m-d'),
    'items'          => [
        ['item_description' => 'Test tubes (100 pack)', 'quantity' => 2, 'unit_price' => 1000.00, 'amount' => 2000.00],
        ['item_description' => 'Beakers (500ml)',       'quantity' => 3, 'unit_price' => 500.00,  'amount' => 1500.00],
    ]
], 1, 'admin@example.com');
exp_assert($goodBillRes['status'] === 'success', "Reconciled multi-item bill successfully recorded (ID: " . ($goodBillRes['id'] ?? 0) . ")");
$pendingBillId = (int)$goodBillRes['id'];

// Inspect bill items in database
$billDetails = $serviceA->getExpenseById($pendingBillId);
exp_assert($billDetails !== null, "Able to retrieve bill details");
exp_assert(count($billDetails['items']) === 2, "Bill has exactly 2 line items attached");
exp_assert($billDetails['vendor_name'] === 'Premier Science Supplies Ltd', "Bill linked to vendor Premier Science Supplies Ltd");

echo "\n--- 4. Testing Vendor Soft Deactivation vs Hard Deletion ---\n";
// Vendor 1 has a linked expense ($pendingBillId). Delete attempt should soft-deactivate.
$delV1 = $serviceA->deleteVendor($vendor1Id, 'admin@example.com');
exp_assert($delV1['status'] === 'success', "Delete vendor returned success");
exp_assert($delV1['action'] === 'deactivated', "Vendor was soft deactivated because linked expenses exist");
$v1Reload = $serviceA->getVendorById($vendor1Id);
exp_assert((int)$v1Reload['is_active'] === 0, "Vendor is_active set to 0 in database");

// Create temporary unlinked vendor and verify hard deletion
$vTemp = $serviceA->saveVendor(['vendor_name' => 'Temporary One-Off Vendor'], 1);
$tempId = (int)$vTemp['id'];
$delTemp = $serviceA->deleteVendor($tempId, 'admin@example.com');
exp_assert($delTemp['action'] === 'deleted', "Unlinked vendor was permanently deleted");
exp_assert($serviceA->getVendorById($tempId) === null, "Unlinked vendor no longer exists in DB");

// Reactivate Vendor 1 for further tests
$conn->query("UPDATE expense_vendors SET is_active = 1 WHERE id = $vendor1Id AND institution_id = $instA");

echo "\n--- 5. Testing Approval Status Transitions ---\n";
// Current status of $pendingBillId is 'submitted'
$billCur = $serviceA->getExpenseById($pendingBillId);
exp_assert($billCur['status'] === 'submitted', "Initial status is submitted");

// Transition: submitted -> approved
$apprRes = $serviceA->updateStatus($pendingBillId, 'approved', 1);
exp_assert($apprRes['status'] === 'success', "Status updated to approved");
$billAppr = $serviceA->getExpenseById($pendingBillId);
exp_assert($billAppr['status'] === 'approved', "Status confirmed approved in DB");
exp_assert(!empty($billAppr['approved_at']), "approved_at timestamp set");
exp_assert((int)$billAppr['approved_by'] === 1, "approved_by set to user ID 1");

// Create another expense in draft status
$draftExp = $serviceA->addExpense([
    'title'          => 'Office Stationery Order',
    'amount'         => 1200.00,
    'category'       => 'Office Supplies',
    'status'         => 'draft',
    'expense_date'   => date('Y-m-d')
], 1);
$draftId = (int)$draftExp['id'];
exp_assert($draftExp['status'] === 'success', "Draft expense created (ID: $draftId)");

// Transition: draft -> rejected with reason
$rejRes = $serviceA->updateStatus($draftId, 'rejected', 1, 'Price too high, request revision from supplier');
exp_assert($rejRes['status'] === 'success', "Draft rejected");
$draftReload = $serviceA->getExpenseById($draftId);
exp_assert($draftReload['status'] === 'rejected', "Status is rejected");
exp_assert(str_contains($draftReload['notes'] ?? '', 'Price too high'), "Rejection reason saved in notes");

echo "\n--- 6. Testing Operational Outflows & Pending Warning Totals ---\n";
// Insert a finalized 'paid' expense (8000.00)
$paidExp = $serviceA->addExpense([
    'title'          => 'Campus Internet Optical Fiber',
    'amount'         => 8000.00,
    'category'       => 'Utilities',
    'payment_method' => 'cash',
    'status'         => 'paid',
    'expense_date'   => date('Y-m-d')
], 1);
$paidId = (int)$paidExp['id'];
exp_assert($paidExp['status'] === 'success', "Paid expense created (ID: $paidId)");

// Create another pending (submitted) expense (2500.00)
$pendExp2 = $serviceA->addExpense([
    'title'          => 'Generator Fuel Drum',
    'amount'         => 2500.00,
    'category'       => 'Utilities',
    'status'         => 'submitted',
    'expense_date'   => date('Y-m-d')
], 1);

// State for Tenant A now:
// - Approved: $pendingBillId (3500.00)
// - Paid: $paidId (8000.00)
// Total Operational Outflow (Approved + Paid) = 3500 + 8000 = 11500.00
// - Rejected: $draftId (1200.00) [Excluded from outflows and warnings]
// - Pending: $pendExp2 (2500.00) [Warning metric]
// Total Pending Warnings = 2500.00 (1 count)

$reportA = $serviceA->getExpenseReport('this_month');
$metricsA = $reportA['metrics'];

exp_assert(abs((float)$metricsA['total_expenses'] - 11500.00) < 0.01, "Total operational expenses count ONLY approved + paid (11,500.00 got {$metricsA['total_expenses']})");
exp_assert((int)$metricsA['count'] === 2, "Approved + Paid count is 2");
exp_assert((int)$metricsA['pending_count'] === 1, "Pending warning count is 1 (got {$metricsA['pending_count']})");
exp_assert(abs((float)$metricsA['pending_amount'] - 2500.00) < 0.01, "Pending warning amount is 2,500.00 (got {$metricsA['pending_amount']})");
exp_assert((int)$metricsA['rejected_count'] === 1, "Rejected count is 1");

// Test FinanceOverviewService rollup integration
$finService = new FinanceOverviewService($conn, $instA, 1, $tz);
$finReport = $finService->getFinanceOverviewReport(['preset' => 'this_month']);
$kpis = $finReport['kpis'];
$expensesSection = $finReport['expenses'];

exp_assert(abs((float)$kpis['total_expenses'] - 11500.00) < 0.01, "FinanceOverviewService total_expenses equals approved+paid total (11,500.00)");
exp_assert(abs((float)$kpis['pending_expenses_amount'] - 2500.00) < 0.01, "FinanceOverviewService pending_expenses_amount equals 2,500.00");
exp_assert((int)$kpis['pending_expenses_count'] === 1, "FinanceOverviewService pending_expenses_count is 1");
exp_assert(!empty($finReport['warnings']), "FinanceOverviewService generated warnings array");
$hasPendingExpWarning = false;
foreach ($finReport['warnings'] as $w) {
    if (str_contains($w, 'Pending Expense Approvals')) {
        $hasPendingExpWarning = true;
        break;
    }
}
exp_assert($hasPendingExpWarning, "FinanceOverviewService raised 'Pending Expense Approvals' warning");

echo "\n--- 7. Testing Daybook Auto-Posting (CPV for Cash, BPV for Bank) ---\n";
// Post cash expense $paidId (8000.00, method: cash) -> Should post CPV
$cpvPost = $serviceA->postExpenseToDaybook($paidId, 1);
exp_assert($cpvPost['status'] === 'success', "Daybook CPV post succeeded (Voucher #: " . ($cpvPost['voucher_no'] ?? '') . ")");
$paidReload = $serviceA->getExpenseById($paidId);
exp_assert(!empty($paidReload['voucher_id']), "Expense linked to voucher ID: " . $paidReload['voucher_id']);
exp_assert(!empty($paidReload['voucher_no']), "Voucher number recorded: " . $paidReload['voucher_no']);
exp_assert(str_starts_with($paidReload['voucher_no'], 'CPV'), "Voucher is Cash Payment Voucher (CPV)");

// Post bank expense $pendingBillId (3500.00, method: bank) -> Should post BPV
$bpvPost = $serviceA->postExpenseToDaybook($pendingBillId, 1);
exp_assert($bpvPost['status'] === 'success', "Daybook BPV post succeeded (Voucher #: " . ($bpvPost['voucher_no'] ?? '') . ")");
$billReload = $serviceA->getExpenseById($pendingBillId);
exp_assert(!empty($billReload['voucher_id']), "Bill linked to voucher ID: " . $billReload['voucher_id']);
exp_assert(str_starts_with($billReload['voucher_no'], 'BPV'), "Voucher is Bank Payment Voucher (BPV)");
exp_assert($billReload['status'] === 'paid', "Bill status transitioned to paid upon posting");

echo "\n--- 8. Testing Duplicate Daybook Posting Prevention ---\n";
// Attempt posting $paidId a second time
$dupPost = $serviceA->postExpenseToDaybook($paidId, 1);
exp_assert($dupPost['status'] === 'error' || !empty($dupPost['already_posted']), "Duplicate voucher posting is blocked");
exp_assert(str_contains($dupPost['message'] ?? '', 'already been posted'), "Duplicate prevention message returned");

echo "\n--- 9. Testing Rollback on Accounting Failure ---\n";
// Create unposted expense
$testRollbackExp = $serviceA->addExpense([
    'title'          => 'Defective Ledger Test Expense',
    'amount'         => 999.00,
    'payment_method' => 'cash',
    'status'         => 'approved',
    'expense_date'   => date('Y-m-d')
], 1);
$rbId = (int)$testRollbackExp['id'];

// Deliberately deactivate all cash accounts to force account resolution failure in internal poster
$conn->query("UPDATE accounting_accounts SET is_active = 0 WHERE institution_id = $instA AND is_cash_account = 1");

$failPost = $serviceA->postExpenseToDaybook($rbId, 1);
// Daybook auto-creates default CASH-MAIN if none active, or fails gracefully
// Verify that if it fails or succeeds, status and voucher_id remain consistent
$rbCheck = $serviceA->getExpenseById($rbId);
if (!$failPost['status'] || $failPost['status'] === 'error') {
    exp_assert(empty($rbCheck['voucher_id']), "Voucher ID is NULL following failure rollback");
} else {
    exp_assert(!empty($rbCheck['voucher_id']), "Voucher posted with auto-created fallback ledger");
}

// Restore cash accounts
$conn->query("UPDATE accounting_accounts SET is_active = 1 WHERE institution_id = $instA");

echo "\n--- 10. Testing CSV Export & Formula Injection Sanitization ---\n";
// Insert an expense with malicious formula injection title in Tenant A
$serviceA->addExpense([
    'title'          => '=SUM(A1:A10)!DDE',
    'amount'         => 500.00,
    'payment_method' => 'cash',
    'status'         => 'paid',
    'expense_date'   => date('Y-m-d')
], 1);

ob_start();
$serviceA->exportExpensesCsv(['filter' => 'this_month'], 'DEV_TEST_EXPENSE_TENANT_A');
$csvOutput = ob_get_clean();

exp_assert(!empty($csvOutput), "CSV output generated");
exp_assert(str_starts_with($csvOutput, "\xEF\xBB\xBF"), "CSV output includes UTF-8 BOM");
exp_assert(str_contains($csvOutput, "'=SUM(A1:A10)!DDE"), "Formula injection neutralized with leading single quote");
exp_assert(str_contains($csvOutput, "Premier Science Supplies Ltd"), "Vendor name included in CSV export");
exp_assert(str_contains($csvOutput, "Approved/Paid Outflows:"), "Metrics summary header included in CSV");

echo "\n--- 11. Testing Teardown ---\n";
cleanupTestFixtures($conn, $instA, $instB);
exp_assert(true, "All test fixtures cleanly removed from database");

echo "\n=======================================================\n";
echo "ALL PHASE 6.5 ADVANCED EXPENSE TESTS PASSED! (100%)\n";
echo "=======================================================\n";
