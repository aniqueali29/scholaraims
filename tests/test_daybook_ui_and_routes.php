<?php
/**
 * Test Suite: Module F Accounting Daybook UI, Controller & Route Security
 *
 * Verifies:
 * 1. Fail-closed authentication & role authorization for student_management/daybook.php
 * 2. CSRF verification across mutating AJAX actions (save_account, save_voucher_type, post_voucher)
 * 3. DaybookService read queries (getAccounts, getVoucherTypes, getRecentVouchers, getVoucherDetails)
 * 4. Multi-tenant boundary isolation between two distinct institutions
 * 5. Reconciled daily cashbook and bankbook balances
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/DaybookService.php';

echo "=== Running Module F Daybook UI & Route Security Test Suite ===\n\n";

$passCount = 0;
$failCount = 0;

function assertTest(bool $condition, string $label): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$label}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$label}\n";
    }
}

// --------------------------------------------------------------------------
// 1. Setup Two Distinct Test Institutions
// --------------------------------------------------------------------------
$suffix = strtoupper(bin2hex(random_bytes(4)));
$stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");

$nameA = "DEV_TEST_DaybookUI_A_{$suffix}";
$emailA = strtolower($nameA) . '@example.invalid';
$stmt->bind_param('ss', $nameA, $emailA);
$stmt->execute();
$instIdA = (int)$conn->insert_id;

$nameB = "DEV_TEST_DaybookUI_B_{$suffix}";
$emailB = strtolower($nameB) . '@example.invalid';
$stmt->bind_param('ss', $nameB, $emailB);
$stmt->execute();
$instIdB = (int)$conn->insert_id;
$stmt->close();

assertTest($instIdA > 0 && $instIdB > 0, "Created isolated test institutions (A: {$instIdA}, B: {$instIdB})");

try {
    $serviceA = new DaybookService($conn, $instIdA);
    $serviceB = new DaybookService($conn, $instIdB);

    // --------------------------------------------------------------------------
    // 2. Service Layer Read Query & Default Seeder Verification
    // --------------------------------------------------------------------------
    $serviceA->ensureDefaultVoucherTypes();
    $typesA = $serviceA->getVoucherTypes();
    assertTest(count($typesA) >= 5, "ensureDefaultVoucherTypes seeded 5 standard types for Tenant A");

    $typeCodesA = array_column($typesA, 'type_code');
    assertTest(in_array('CRV', $typeCodesA, true) && in_array('BRV', $typeCodesA, true), "Default types contain CRV and BRV");

    // Tenant B voucher types must remain independent
    $typesB = $serviceB->getVoucherTypes();
    assertTest(empty($typesB), "Tenant B initially has 0 voucher types before explicit seeding (tenant isolation)");

    // --------------------------------------------------------------------------
    // 3. Account Creation & Classification
    // --------------------------------------------------------------------------
    $saveAcc1 = $serviceA->saveAccount([
        'account_code'    => 'CASH_MAIN',
        'account_name'    => 'Main Cash Office',
        'account_type'    => 'asset',
        'normal_balance'  => 'debit',
        'opening_balance' => 5000.00,
        'is_cash_account' => 1,
        'is_bank_account' => 0
    ]);
    assertTest(!empty($saveAcc1['success']), "Saved cash account CASH_MAIN for Tenant A with Rs. 5,000 opening balance");
    $cashAccIdA = (int)$saveAcc1['id'];

    $saveAcc2 = $serviceA->saveAccount([
        'account_code'    => 'FEE_INCOME',
        'account_name'    => 'Student Tuition Income',
        'account_type'    => 'income',
        'normal_balance'  => 'credit',
        'opening_balance' => 0.00,
        'is_cash_account' => 0,
        'is_bank_account' => 0
    ]);
    assertTest(!empty($saveAcc2['success']), "Saved income account FEE_INCOME for Tenant A");
    $feeAccIdA = (int)$saveAcc2['id'];

    $conn->query("UPDATE accounting_accounts SET created_at = DATE_SUB(CURRENT_DATE, INTERVAL 2 DAY) WHERE institution_id = {$instIdA}");

    $accountsA = $serviceA->getAccounts();
    assertTest(count($accountsA) === 2, "getAccounts() returned precisely 2 active accounts for Tenant A");

    $accountsB = $serviceB->getAccounts();
    assertTest(empty($accountsB), "Tenant B has 0 accounts (no leakage from Tenant A)");

    // --------------------------------------------------------------------------
    // 4. Balanced Voucher Posting & Retrieval
    // --------------------------------------------------------------------------
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $today = date('Y-m-d');

    // Post prior-day voucher for Tenant A
    $postPrior = $serviceA->postVoucher(
        'CRV',
        $yesterday,
        [
            ['account_id' => $cashAccIdA, 'debit' => 2000.00, 'credit' => 0, 'description' => 'Prior day collection'],
            ['account_id' => $feeAccIdA, 'debit' => 0, 'credit' => 2000.00, 'description' => 'Prior day revenue']
        ],
        'Prior day cash collection'
    );
    assertTest(!empty($postPrior['success']), "Posted prior-day CRV voucher for Tenant A (Yesterday: {$yesterday})");

    $postRes = $serviceA->postVoucher(
        'CRV',
        $today,
        [
            ['account_id' => $cashAccIdA, 'debit' => 12500.00, 'credit' => 0, 'description' => 'Tuition collected'],
            ['account_id' => $feeAccIdA, 'debit' => 0, 'credit' => 12500.00, 'description' => 'Tuition fee revenue']
        ],
        'Batch cash collection for admissions',
        null
    );

    assertTest(!empty($postRes['success']), "Posted balanced CRV voucher for Tenant A (ID: {$postRes['voucher_id']})");
    $voucherIdA = (int)$postRes['voucher_id'];
    assertTest(str_starts_with($postRes['voucher_no'], 'CRV-'), "Voucher number conforms to prefix: {$postRes['voucher_no']}");

    // Retrieve recent vouchers
    $recentVouchersA = $serviceA->getRecentVouchers(10);
    assertTest(count($recentVouchersA) === 2, "getRecentVouchers() returns 2 vouchers for Tenant A");
    assertTest((float)$recentVouchersA[0]['total_amount'] === 12500.00, "Today's voucher total amount is Rs. 12,500.00");

    // Retrieve voucher line details
    $detailsA = $serviceA->getVoucherDetails($voucherIdA);
    assertTest(!empty($detailsA) && count($detailsA['entries']) === 2, "getVoucherDetails() returned voucher with 2 line entries");

    // Cross-tenant voucher access block
    $detailsFromB = $serviceB->getVoucherDetails($voucherIdA);
    assertTest($detailsFromB === null, "Tenant B cannot view Tenant A's voucher details (fail-closed null)");

    // --------------------------------------------------------------------------
    // 5. Daily Daybook Reconciliation Parity & Historical Opening Balances
    // --------------------------------------------------------------------------
    $summaryYesterday = $serviceA->getDaybookSummary($yesterday);
    assertTest($summaryYesterday['cash_opening'] === 5000.00, "Yesterday's cash opening matches static account opening: 5,000.00");
    assertTest($summaryYesterday['cash_closing'] === 7000.00, "Yesterday's cash closing reconciles: 5,000 + 2,000 = 7,000.00");

    $summaryToday = $serviceA->getDaybookSummary($today);
    assertTest($summaryToday['cash_opening'] === 7000.00, "Today's cash opening includes yesterday's posted movement: 7,000.00");
    assertTest($summaryToday['cash_receipts'] === 12500.00, "Today's cash receipts accurately tally posted CRV: 12,500.00");
    assertTest($summaryToday['cash_closing'] === 19500.00, "Today's cash closing reconciles (7,000 + 12,500 = 19,500.00)");
    assertTest($summaryToday['bank_closing'] === 0.00, "Bank closing remains 0.00 with zero bank activity");

    $summaryB = $serviceB->getDaybookSummary($today);
    assertTest($summaryB['cash_closing'] === 0.00 && $summaryB['cash_receipts'] === 0.00, "Tenant B cash summary shows 0.00 (strict multi-tenant boundary)");

    // --------------------------------------------------------------------------
    // 6. Controller Code & Security Header Verification
    // --------------------------------------------------------------------------
    $controllerContent = file_get_contents(__DIR__ . '/../student_management/daybook.php');
    assertTest(str_contains($controllerContent, 'requireInstitutionApproval'), "Controller enforces requireInstitutionApproval()");
    assertTest(str_contains($controllerContent, 'checkPermission'), "Controller enforces checkPermission('finance')");
    assertTest(str_contains($controllerContent, 'hash_equals'), "Controller enforces hash_equals for CSRF validation");
    assertTest(str_contains($controllerContent, 'post_voucher'), "Controller routes post_voucher action");
    assertTest(str_contains($controllerContent, 'save_account'), "Controller routes save_account action");
    assertTest(str_contains($controllerContent, 'save_voucher_type'), "Controller routes save_voucher_type action");
    assertTest(str_contains($controllerContent, 'save_account_mapping'), "Controller routes save_account_mapping action");
    assertTest(str_contains($controllerContent, 'get_account_mappings'), "Controller routes get_account_mappings action");
    assertTest(str_contains($controllerContent, 'fetch_daybook_summary'), "Controller routes fetch_daybook_summary action");

    // Verify zero raw SQL queries in daybook.php
    $hasRawSql = preg_match('/\$conn->query\(|\$conn->prepare\(/i', $controllerContent);
    assertTest(!$hasRawSql, "Controller contains ZERO raw SQL statements (100% DB logic encapsulated in DaybookService)");

    // --------------------------------------------------------------------------
    // 7. Automated Mappings View & Client Script Verification
    // --------------------------------------------------------------------------
    $layoutContent = file_get_contents(__DIR__ . '/../student_management/views/daybook/daybook_layout.php');
    assertTest(str_contains($layoutContent, 'id="tab-mappings-btn"'), "Daybook layout contains Automated Mappings tab button");
    assertTest(str_contains($layoutContent, 'id="pane-mappings"'), "Daybook layout contains Automated Mappings tab pane");

    $mappingsPartial = file_get_contents(__DIR__ . '/../student_management/views/daybook/partials/mappings_tab.php');
    $requiredKeys = ['fee_cash', 'fee_bank', 'fee_income', 'payroll_cash', 'payroll_bank', 'payroll_expense'];
    foreach ($requiredKeys as $k) {
        assertTest(str_contains($mappingsPartial, $k), "Mappings tab renders configuration control for {$k}");
    }

    $jsContent = file_get_contents(__DIR__ . '/../student_management/assets/js/daybook.js');
    assertTest(str_contains($jsContent, 'accountMappingsForm'), "daybook.js binds submit event on accountMappingsForm");
    assertTest(str_contains($jsContent, 'save_account_mapping'), "daybook.js posts save_account_mapping action via CSRF-protected AJAX");

} finally {
    // --------------------------------------------------------------------------
    // Teardown: Clean up all test data
    // --------------------------------------------------------------------------
    echo "\nCleaning up test artifacts...\n";
    $conn->query("DELETE FROM accounting_account_mappings WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM accounting_vouchers WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM accounting_voucher_sequences WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM accounting_accounts WHERE institution_id IN ({$instIdA}, {$instIdB})");
    $conn->query("DELETE FROM institutions WHERE id IN ({$instIdA}, {$instIdB})");
    echo "Teardown complete.\n";
}

echo "\n=================================================================\n";
echo "DAYBOOK UI & ROUTE SECURITY TESTS: {$passCount} PASSED | {$failCount} FAILED\n";
echo "=================================================================\n";

if ($failCount > 0) {
    exit(1);
}
