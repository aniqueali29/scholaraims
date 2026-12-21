<?php
/**
 * Test Suite: Finance Settings Consolidation & Multi-Tenant Route Isolation
 *
 * Verifies:
 * 1. Clean module route mapping (finance_settings -> finance-settings).
 * 2. .htaccess rewrite rule presence for clean URL.
 * 3. Backward-compatible tab redirects from legacy URLs (/finance?tab=settings, /payroll?tab=settings).
 * 4. Service-layer configuration operations:
 *    - Voucher & Bank settings (FeeService::saveFinanceSettings)
 *    - Challan print & late fee policies
 *    - Salary allocation & leave deduction policy (PayrollService::savePayrollSettings)
 *    - EOBI statutory contribution slabs (PayrollService::saveEobiSlab, getEobiSlabs)
 *    - Income tax brackets & calculateIncomeTax preview
 *    - SESSI statutory policies (PayrollService::saveSessiPolicy)
 * 5. Strict multi-tenant isolation across all configuration domains.
 * 6. Automated teardown of test data.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/url_helpers.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/PayrollService.php';

echo "=== Running Finance Settings Consolidation Test Suite ===\n\n";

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
// 1. Clean URL Route & .htaccess Verification
// --------------------------------------------------------------------------
echo "--- 1. Clean URL & Routing Helpers ---\n";
$route = getCleanModuleRoute('finance_settings');
assertTest($route === 'finance-settings', "getCleanModuleRoute('finance_settings') returns 'finance-settings'");

$htaccessContent = file_get_contents(__DIR__ . '/../.htaccess');
assertTest(strpos($htaccessContent, 'RewriteRule ^finance-settings$') !== false, "Root .htaccess has RewriteRule for ^finance-settings$");

$smHtaccess = file_get_contents(__DIR__ . '/../student_management/.htaccess');
assertTest(strpos($smHtaccess, 'RewriteRule ^finance-settings$') !== false, "student_management/.htaccess has RewriteRule for ^finance-settings$");

// Check app_router.js contains finance_settings mapping
$appRouterContent = file_get_contents(__DIR__ . '/../student_management/assets/js/app_router.js');
assertTest(strpos($appRouterContent, "'finance_settings': 'finance-settings'") !== false, "app_router.js has 'finance_settings': 'finance-settings' short name");
assertTest(strpos($appRouterContent, "'finance_settings.php': 'finance-settings'") !== false, "app_router.js has 'finance_settings.php': 'finance-settings' short name");

// Check sidebar contains Finance Settings link with data-module="finance_settings"
$sidebarContent = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
assertTest(strpos($sidebarContent, 'finance_settings.php') !== false, "sidebar.php contains finance_settings.php navigation item");
assertTest(strpos($sidebarContent, 'data-module="finance_settings"') !== false, "sidebar.php uses clean data-module=\"finance_settings\"");
assertTest(strpos($sidebarContent, 'can_see_finance_settings') !== false, "sidebar.php has can_see_finance_settings RBAC gate");

// --------------------------------------------------------------------------
// 2. Legacy Route Redirects Code Verification
// --------------------------------------------------------------------------
echo "\n--- 2. Legacy Settings Redirects ---\n";
$feesCode = file_get_contents(__DIR__ . '/../student_management/fees.php');
assertTest(strpos($feesCode, "\$_GET['tab'] === 'settings'") !== false && strpos($feesCode, 'finance_settings') !== false, "fees.php 302 redirects tab=settings to finance_settings");
assertTest(strpos($feesCode, 'data-bs-target="#settings"') === false, "fees.php has removed Payment Settings tab button from #financeTabs");

$payrollCode = file_get_contents(__DIR__ . '/../student_management/payroll.php');
assertTest(strpos($payrollCode, "\$_GET['tab'] === 'settings'") !== false && strpos($payrollCode, 'finance_settings') !== false, "payroll.php 302 redirects tab=settings to finance_settings");

$payrollLayoutCode = file_get_contents(__DIR__ . '/../student_management/views/payroll/payroll_layout.php');
assertTest(strpos($payrollLayoutCode, 'finance_settings.php?tab=salary_policy') !== false, "payroll_layout.php tabbar links directly to finance_settings.php?tab=salary_policy");
assertTest(strpos($payrollLayoutCode, 'data-module="finance_settings?tab=salary_policy"') !== false, "payroll_layout.php tabbar link uses data-module=\"finance_settings?tab=salary_policy\"");

$feesJsCode = file_get_contents(__DIR__ . '/../student_management/assets/js/fees.js');
assertTest(strpos($feesJsCode, 'fees.php?tab=settings') === false, "fees.js has zero remaining calls to fees.php?tab=settings");
assertTest(strpos($feesJsCode, 'finance_settings.php?tab=voucher_bank') !== false, "fees.js redirects payment settings saves to finance_settings.php?tab=voucher_bank");
assertTest(strpos($feesJsCode, 'finance_settings.php?tab=data_import') !== false, "fees.js redirects historical imports to finance_settings.php?tab=data_import");
$financeSettingsCode = file_get_contents(__DIR__ . '/../student_management/finance_settings.php');

// --------------------------------------------------------------------------
// 3. Multi-Tenant Institutions Setup
// --------------------------------------------------------------------------
echo "\n--- 3. Multi-Tenant Service Fixture Setup ---\n";
$suffix = strtoupper(bin2hex(random_bytes(4)));
$stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");

$nameA = "DEV_TEST_FinSet_A_{$suffix}";
$emailA = strtolower($nameA) . '@example.invalid';
$stmt->bind_param('ss', $nameA, $emailA);
$stmt->execute();
$instIdA = (int)$conn->insert_id;

$nameB = "DEV_TEST_FinSet_B_{$suffix}";
$emailB = strtolower($nameB) . '@example.invalid';
$stmt->bind_param('ss', $nameB, $emailB);
$stmt->execute();
$instIdB = (int)$conn->insert_id;
$stmt->close();

assertTest($instIdA > 0 && $instIdB > 0, "Created distinct test institutions: Inst A ($instIdA), Inst B ($instIdB)");

$tz = new DateTimeZone('Asia/Karachi');
$feeServiceA = new FeeService($conn, $instIdA, null, $tz);
$feeServiceB = new FeeService($conn, $instIdB, null, $tz);
$payrollService = new PayrollService($conn);

try {
    // ----------------------------------------------------------------------
    // 4. Voucher & Bank Configuration Isolation
    // ----------------------------------------------------------------------
    echo "\n--- 4. Voucher & Bank Settings Scoping ---\n";
    $saveA = $feeServiceA->saveFinanceSettings([
        'bank_name'              => 'Standard Chartered Bank',
        'account_title'          => 'Institution A Main Account',
        'account_number'         => 'PK99SCBL0000111122223333',
        'challan_instructions'   => 'Pay before 10th of every month.',
        'challan_copy_labels'    => "Bank Copy\nSchool Copy\nStudent Copy",
        'late_fee_type'          => 'fixed',
        'late_fee_amount'        => '500.00',
        'late_fee_grace_days'    => '5',
        'late_fee_enabled'       => '1',
        'late_fee_apply_on_print'=> '0',
        'challan_line_padding'   => '4',
        'challan_serial_pattern' => 'CH-{YYYY}-{SEQ:5}',
        'challan_sequence_scope' => 'session',
        'provisional_seat_hold_hours' => '96',
        'provisional_admission_enabled' => '1'
    ]);
    assertTest($saveA['status'] === 'success', "FeeServiceA saved voucher and bank configuration successfully");

    $settingsA = $feeServiceA->getFinanceSettings();
    assertTest((int)($settingsA['late_fee_grace_days'] ?? 0) === 5, "Inst A late_fee_grace_days matches 5 in global_attendance_settings");
    assertTest((int)($settingsA['late_fee_enabled'] ?? 0) === 1, "Inst A late_fee_enabled matches saved value");
    assertTest((int)($settingsA['provisional_seat_hold_hours'] ?? 0) === 96, "Inst A provisional seat hold matches 96 hours");
    assertTest((int)($settingsA['provisional_admission_enabled'] ?? 0) === 1, "Inst A provisional workflow rollout switch is enabled");

    $instRowA = $conn->query("SELECT bank_name, account_title, challan_serial_pattern FROM institutions WHERE id = $instIdA")->fetch_assoc();
    assertTest(($instRowA['bank_name'] ?? '') === 'Standard Chartered Bank', "Inst A bank_name matches saved value in institutions table");
    assertTest(($instRowA['account_title'] ?? '') === 'Institution A Main Account', "Inst A account_title matches saved value in institutions table");
    assertTest(($instRowA['challan_serial_pattern'] ?? '') === 'CH-{YYYY}-{SEQ:5}', "Inst A challan_serial_pattern matches saved value in institutions table");

    $instRowB = $conn->query("SELECT bank_name, account_title FROM institutions WHERE id = $instIdB")->fetch_assoc();
    assertTest(($instRowB['bank_name'] ?? '') !== 'Standard Chartered Bank', "Inst B bank_name remains isolated and default");
    assertTest(($instRowB['account_title'] ?? '') !== 'Institution A Main Account', "Inst B account_title remains isolated");

    // ----------------------------------------------------------------------
    // 5. Salary Breakdown & Attendance Policy Isolation
    // ----------------------------------------------------------------------
    echo "\n--- 5. Salary Policy & Attendance Deductions ---\n";
    $payrollDataA = [
        'deduction_policy_submitted'      => '1',
        'basic_rate_percent'              => '65.00',
        'house_rate_percent'              => '15.00',
        'medical_rate_percent'            => '10.00',
        'conveyance_rate_percent'         => '5.00',
        'utility_rate_percent'            => '5.00',
        'default_bank_name'               => 'Habib Bank Limited',
        'salary_day_divisor'              => '30',
        'paid_leave_allowance_per_month'  => '3.00',
        'deduction_basis'                 => 'gross_salary',
        'enable_excess_leave_deduction'   => '1',
        'enable_late_joining_deduction'   => '1',
        'allow_manual_override'           => '1'
    ];
    $savedPayrollA = $payrollService->savePayrollSettings($instIdA, $payrollDataA);
    assertTest($savedPayrollA === true, "PayrollService saved salary policy for Inst A");

    $fetchPayrollA = $payrollService->getPayrollSettings($instIdA);
    assertTest((float)$fetchPayrollA['basic_rate_percent'] === 65.00, "Inst A basic_rate_percent is 65.00%");
    assertTest((int)$fetchPayrollA['salary_day_divisor'] === 30, "Inst A salary_day_divisor is 30");
    assertTest(!empty($fetchPayrollA['enable_excess_leave_deduction']), "Inst A excess leave deduction is enabled");

    $fetchPayrollB = $payrollService->getPayrollSettings($instIdB);
    assertTest((float)$fetchPayrollB['basic_rate_percent'] !== 65.00, "Inst B salary settings are unpolluted by Inst A");

    // ----------------------------------------------------------------------
    // 6. EOBI Statutory Slabs
    // ----------------------------------------------------------------------
    echo "\n--- 6. EOBI Statutory Slabs ---\n";
    $eobiData = [
        'slab_name'              => "DEV_TEST_EOBI_Tier_6_{$suffix}",
        'minimum_wage'           => '45000.00',
        'contribution_basis'     => 'fixed',
        'employee_fixed_amount'  => '450.00',
        'employer_fixed_amount'  => '2250.00',
        'employee_rate_percent'  => '1.00',
        'employer_rate_percent'  => '5.00',
        'effective_from'         => '2026-07-01',
        'is_active'              => '1'
    ];
    $savedEobi = $payrollService->saveEobiSlab($instIdA, $eobiData);
    assertTest($savedEobi === true, "PayrollService saved EOBI slab for Inst A");

    $eobiSlabsA = $payrollService->getEobiSlabs($instIdA, false);
    $foundEobiA = false;
    foreach ($eobiSlabsA as $sl) {
        if ($sl['slab_name'] === $eobiData['slab_name']) {
            $foundEobiA = true;
            assertTest((float)$sl['minimum_wage'] === 45000.00, "Inst A EOBI wage ceiling matches 45,000.00");
            assertTest((float)$sl['employee_fixed_amount'] === 450.00, "Inst A EOBI employee amount matches 450.00");
            assertTest((float)$sl['employer_fixed_amount'] === 2250.00, "Inst A EOBI employer amount matches 2,250.00");
            break;
        }
    }
    assertTest($foundEobiA, "Created EOBI slab found in Inst A slabs list");

    $eobiSlabsB = $payrollService->getEobiSlabs($instIdB, false);
    $foundInB = false;
    foreach ($eobiSlabsB as $sl) {
        if ($sl['slab_name'] === $eobiData['slab_name']) {
            $foundInB = true;
            break;
        }
    }
    assertTest(!$foundInB, "Inst A EOBI slab is NOT visible in Inst B (tenant isolation enforced)");

    // ----------------------------------------------------------------------
    // 7. Income Tax Brackets & Live Preview Calculator
    // ----------------------------------------------------------------------
    echo "\n--- 7. Income Tax Slabs & Live Preview ---\n";
    $taxSlabData = [
        'fiscal_year'         => '2026-2027',
        'slab_name'           => "DEV_TEST_Tax_Bracket_2_{$suffix}",
        'annual_income_from'  => '600000.00',
        'annual_income_to'    => '1200000.00',
        'fixed_tax_amount'    => '0.00',
        'rate_percent'        => '5.00',
        'excess_over_amount'  => '600000.00',
        'effective_from'      => '2026-07-01',
        'is_active'           => '1'
    ];
    $savedTaxSlab = $payrollService->saveIncomeTaxSlab($instIdA, $taxSlabData);
    assertTest($savedTaxSlab === true, "PayrollService saved income tax slab for Inst A");

    $taxSlabsA = $payrollService->getIncomeTaxSlabs($instIdA, false, '2026-2027');
    $foundTaxA = false;
    foreach ($taxSlabsA as $ts) {
        if ($ts['slab_name'] === $taxSlabData['slab_name']) {
            $foundTaxA = true;
            assertTest((float)$ts['annual_income_from'] === 600000.00, "Tax bracket from matches 600,000.00");
            assertTest((float)$ts['annual_income_to'] === 1200000.00, "Tax bracket to matches 1,200,000.00");
            assertTest((float)$ts['rate_percent'] === 5.00, "Tax bracket rate matches 5.00%");
            break;
        }
    }
    assertTest($foundTaxA, "Income tax bracket found in Inst A slabs list");

    $taxSlabsB = $payrollService->getIncomeTaxSlabs($instIdB, false, '2026-2027');
    $foundTaxB = false;
    foreach ($taxSlabsB as $ts) {
        if ($ts['slab_name'] === $taxSlabData['slab_name']) {
            $foundTaxB = true;
            break;
        }
    }
    assertTest(!$foundTaxB, "Inst A tax bracket is NOT visible in Inst B (tenant isolation enforced)");

    // Test live income tax preview calculation
    // Monthly Rs. 80,000 => Annualized Rs. 960,000. Excess over 600k is 360k. 5% of 360k is 18,000 annual. Monthly tax is 1,500.
    $taxPreview = $payrollService->calculateIncomeTax(80000.00, $instIdA, '2026-08-01', '2026-2027');
    assertTest((float)$taxPreview['annual_taxable'] === 960000.00, "Tax preview annualized taxable is 960,000.00");
    assertTest((float)$taxPreview['annual_tax'] === 18000.00, "Tax preview annual liability is 18,000.00");
    assertTest((float)$taxPreview['monthly_tax'] === 1500.00, "Tax preview monthly withholding is 1,500.00");
    assertTest(!empty($taxPreview['matching_slab']), "Tax preview matched the active bracket");

    // ----------------------------------------------------------------------
    // 8. SESSI Statutory Policies
    // ----------------------------------------------------------------------
    echo "\n--- 8. SESSI Statutory Policies ---\n";
    $sessiData = [
        'policy_name'            => "DEV_TEST_SESSI_Policy_{$suffix}",
        'contribution_basis'     => 'wage_ceiling',
        'wage_ceiling'           => '45000.00',
        'employee_fixed_amount'  => '0.00',
        'employer_fixed_amount'  => '0.00',
        'employee_rate_percent'  => '0.00',
        'employer_rate_percent'  => '6.00',
        'effective_from'         => '2026-07-01',
        'is_active'              => '1'
    ];
    $savedSessi = $payrollService->saveSessiPolicy($instIdA, $sessiData);
    assertTest($savedSessi === true, "PayrollService saved SESSI policy for Inst A");

    $sessiPoliciesA = $payrollService->getSessiPolicies($instIdA, false);
    $foundSessiA = false;
    foreach ($sessiPoliciesA as $sp) {
        if ($sp['policy_name'] === $sessiData['policy_name']) {
            $foundSessiA = true;
            assertTest((float)$sp['wage_ceiling'] === 45000.00, "SESSI wage ceiling matches 45,000.00");
            assertTest((float)$sp['employer_rate_percent'] === 6.00, "SESSI employer rate matches 6.00%");
            break;
        }
    }
    assertTest($foundSessiA, "SESSI policy found in Inst A policies list");

    $sessiPoliciesB = $payrollService->getSessiPolicies($instIdB, false);
    $foundSessiB = false;
    foreach ($sessiPoliciesB as $sp) {
        if ($sp['policy_name'] === $sessiData['policy_name']) {
            $foundSessiB = true;
            break;
        }
    }
    // ----------------------------------------------------------------------
    // 9. Cross-Section Non-Wiping Verification (P1 Blocker Tests)
    // ----------------------------------------------------------------------
    echo "\n--- 9. Cross-Section Non-Wiping Verification (P1 Blocker Tests) ---\n";

    // Setup initial baseline for Inst A
    // Configure Challan & Late fee settings
    $feeServiceA->saveChallanPrintSettings([
        'challan_instructions'   => 'SPECIAL_CHALLAN_INSTRUCTION_BASELINE',
        'challan_copy_labels'    => "Bank Copy\nAccounts Copy\nStudent Copy",
        'challan_line_padding'   => '6',
        'challan_serial_pattern' => 'PAT-XYZ-{SEQ:4}',
        'challan_sequence_scope' => 'session',
        'provisional_seat_hold_hours' => '48',
        'provisional_admission_enabled' => '1',
        'late_fee_type'          => 'fixed',
        'late_fee_amount'        => '750.00',
        'late_fee_grace_days'    => '7',
        'late_fee_enabled'       => '1',
        'late_fee_apply_on_print'=> '0'
    ]);

    // Setup Banking baseline
    $feeServiceA->saveVoucherBankSettings([
        'bank_name'      => 'Allied Bank Limited',
        'account_title'  => 'ABL Primary School Account',
        'account_number' => '001002003004005'
    ]);

    // Action 1: Save ONLY Voucher & Bank settings with new bank info
    $resVoucherSave = $feeServiceA->saveVoucherBankSettings([
        'bank_name'      => 'Meezan Bank Limited',
        'account_title'  => 'Meezan Campus Account',
        'account_number' => '009900880077'
    ]);
    assertTest($resVoucherSave['status'] === 'success', "saveVoucherBankSettings returned success status");

    // Verify Banking updated
    $instAfterVoucher = $conn->query("SELECT bank_name, account_title, account_number, challan_instructions, challan_line_padding, challan_serial_pattern FROM institutions WHERE id = $instIdA")->fetch_assoc();
    assertTest($instAfterVoucher['bank_name'] === 'Meezan Bank Limited', "Bank name updated to Meezan Bank Limited");
    assertTest($instAfterVoucher['account_title'] === 'Meezan Campus Account', "Account title updated to Meezan Campus Account");

    // CRITICAL: Verify Challan & Serial pattern were NOT wiped or reset
    assertTest($instAfterVoucher['challan_instructions'] === 'SPECIAL_CHALLAN_INSTRUCTION_BASELINE', "P1 Fix: saveVoucherBankSettings preserved challan_instructions without wiping");
    assertTest((int)$instAfterVoucher['challan_line_padding'] === 6, "P1 Fix: saveVoucherBankSettings preserved challan_line_padding (6)");
    assertTest($instAfterVoucher['challan_serial_pattern'] === 'PAT-XYZ-{SEQ:4}', "P1 Fix: saveVoucherBankSettings preserved challan_serial_pattern");

    // CRITICAL: Verify Late Fee was NOT wiped from global_attendance_settings
    $gasAfterVoucher = $feeServiceA->getFinanceSettings();
    assertTest((float)$gasAfterVoucher['late_fee_value'] === 750.00, "P1 Fix: saveVoucherBankSettings preserved late_fee_value (750.00)");
    assertTest((int)$gasAfterVoucher['late_fee_grace_days'] === 7, "P1 Fix: saveVoucherBankSettings preserved late_fee_grace_days (7)");
    assertTest((int)$gasAfterVoucher['late_fee_enabled'] === 1, "P1 Fix: saveVoucherBankSettings preserved late_fee_enabled");

    // Action 2: Save ONLY Challan Print Settings with new challan settings
    $resChallanSave = $feeServiceA->saveChallanPrintSettings([
        'challan_instructions'   => 'UPDATED_INSTRUCTION_V2',
        'challan_copy_labels'    => "Office Copy\nParent Copy",
        'challan_line_padding'   => '8',
        'challan_serial_pattern' => 'INV-ABC-{SEQ:6}',
        'challan_sequence_scope' => 'institution',
        'late_fee_type'          => 'percentage',
        'late_fee_amount'        => '10.00',
        'late_fee_grace_days'    => '3',
        'late_fee_enabled'       => '1',
        'late_fee_apply_on_print'=> '0',
        'admission_collect_student_invoices_enabled' => '1'
    ]);
    assertTest($resChallanSave['status'] === 'success', "saveChallanPrintSettings returned success status");

    // CRITICAL: Verify Banking details were NOT wiped or reset by saving challan print
    $instAfterChallan = $conn->query("SELECT bank_name, account_title, account_number, challan_instructions, challan_line_padding FROM institutions WHERE id = $instIdA")->fetch_assoc();
    assertTest($instAfterChallan['bank_name'] === 'Meezan Bank Limited', "P1 Fix: saveChallanPrintSettings preserved bank_name");
    assertTest($instAfterChallan['account_title'] === 'Meezan Campus Account', "P1 Fix: saveChallanPrintSettings preserved account_title");
    assertTest($instAfterChallan['account_number'] === '009900880077', "P1 Fix: saveChallanPrintSettings preserved account_number");
    assertTest($instAfterChallan['challan_instructions'] === 'UPDATED_INSTRUCTION_V2', "Challan instructions updated properly");
    assertTest((int)$instAfterChallan['challan_line_padding'] === 8, "Challan line padding updated properly");
    $gasAfterChallan = $feeServiceA->getFinanceSettings();
    assertTest((int)$gasAfterChallan['provisional_seat_hold_hours'] === 48, "Partial challan save preserves provisional seat hold policy");
    assertTest((int)$gasAfterChallan['provisional_admission_enabled'] === 1, "Partial challan save preserves provisional workflow rollout switch");
    assertTest((int)$gasAfterChallan['admission_collect_student_invoices_enabled'] === 1, "Challan settings enable Admission desk student invoice collection");

    // Action 3: Payroll vs Tax Non-Wiping
    // Set custom salary breakdown baseline (50% basic, 25% house, 15% medical, 10% conveyance) + custom bank and divisor
    $payrollService->savePayrollPolicySettings($instIdA, [
        'basic_rate_percent'            => '50.00',
        'house_rate_percent'            => '25.00',
        'medical_rate_percent'          => '15.00',
        'conveyance_rate_percent'       => '10.00',
        'default_bank_name'             => 'Faysal Bank Islamic',
        'salary_day_divisor'            => '26',
        'enable_excess_leave_deduction' => '1',
        'deduction_basis'               => 'basic_salary'
    ]);

    // Verify baseline saved
    $prBaseline = $payrollService->getPayrollSettings($instIdA);
    assertTest((float)$prBaseline['basic_rate_percent'] === 50.00, "Initial basic rate set to 50.00%");
    assertTest($prBaseline['default_bank_name'] === 'Faysal Bank Islamic', "Initial default bank set to Faysal Bank Islamic");
    assertTest((int)$prBaseline['salary_day_divisor'] === 26, "Initial divisor set to 26");

    // Action 4: Save ONLY Tax & SESSI statutory policy
    $saveTaxRes = $payrollService->saveTaxPolicySettings($instIdA, [
        'enable_income_tax_withholding' => '1',
        'enable_sessi'                  => '0',
        'tax_calculation_basis'         => 'basic_salary',
        'annualization_mode'            => 'monthly_x12',
        'allow_tax_manual_override'     => '1',
        'tax_effective_from'            => '2026-07-01'
    ]);
    assertTest($saveTaxRes === true, "saveTaxPolicySettings returned true");

    // CRITICAL: Verify Tax settings updated
    $prAfterTax = $payrollService->getPayrollSettings($instIdA);
    assertTest($prAfterTax['tax_calculation_basis'] === 'basic_salary', "Tax calculation basis updated to basic_salary");
    assertTest((int)$prAfterTax['enable_sessi'] === 0, "SESSI disabled per tax/SESSI tab submission");

    // CRITICAL: Verify Salary policy was NOT reset to 63/17/10/5 or default_bank_name wiped to NULL
    assertTest((float)$prAfterTax['basic_rate_percent'] === 50.00, "P1 Fix: saveTaxPolicySettings preserved custom basic_rate_percent (50.00%) without defaulting to 63%");
    assertTest((float)$prAfterTax['house_rate_percent'] === 25.00, "P1 Fix: saveTaxPolicySettings preserved custom house_rate_percent (25.00%) without defaulting to 17%");
    assertTest((float)$prAfterTax['medical_rate_percent'] === 15.00, "P1 Fix: saveTaxPolicySettings preserved custom medical_rate_percent (15.00%) without defaulting to 10%");
    assertTest((float)$prAfterTax['conveyance_rate_percent'] === 10.00, "P1 Fix: saveTaxPolicySettings preserved custom conveyance_rate_percent (10.00%) without defaulting to 5%");
    assertTest($prAfterTax['default_bank_name'] === 'Faysal Bank Islamic', "P1 Fix: saveTaxPolicySettings preserved default_bank_name without resetting to null");
    assertTest((int)$prAfterTax['salary_day_divisor'] === 26, "P1 Fix: saveTaxPolicySettings preserved salary_day_divisor (26)");
    assertTest($prAfterTax['deduction_basis'] === 'basic_salary', "P1 Fix: saveTaxPolicySettings preserved deduction_basis");

    // Action 5: Save ONLY Payroll policy with new percentages
    $savePrRes = $payrollService->savePayrollPolicySettings($instIdA, [
        'basic_rate_percent'            => '55.00',
        'house_rate_percent'            => '25.00',
        'medical_rate_percent'          => '10.00',
        'conveyance_rate_percent'       => '10.00',
        'default_bank_name'             => 'Askari Bank Limited',
        'salary_day_divisor'            => '28'
    ]);
    assertTest($savePrRes === true, "savePayrollPolicySettings returned true");

    // CRITICAL: Verify Tax & SESSI policy was NOT wiped or reset by saving payroll policy
    $prAfterPr = $payrollService->getPayrollSettings($instIdA);
    assertTest((float)$prAfterPr['basic_rate_percent'] === 55.00, "Basic rate percent updated to 55.00%");
    assertTest($prAfterPr['default_bank_name'] === 'Askari Bank Limited', "Default bank name updated to Askari Bank Limited");
    assertTest((int)$prAfterPr['enable_sessi'] === 0, "P1 Fix: savePayrollPolicySettings preserved enable_sessi (0)");
    assertTest($prAfterPr['tax_calculation_basis'] === 'basic_salary', "P1 Fix: savePayrollPolicySettings preserved tax_calculation_basis (basic_salary)");
    assertTest($prAfterPr['tax_effective_from'] === '2026-07-01', "P1 Fix: savePayrollPolicySettings preserved tax_effective_from date");

    // Action 6: Hydration verification for legacy all-in-one saveFinanceSettings
    $legacySave = $feeServiceA->saveFinanceSettings([
        'bank_name' => 'Bank Alfalah Limited'
    ]);
    assertTest($legacySave['status'] === 'success', "Legacy saveFinanceSettings with partial payload returned success");
    $instAfterLegacy = $conn->query("SELECT bank_name, account_title, challan_instructions FROM institutions WHERE id = $instIdA")->fetch_assoc();
    assertTest($instAfterLegacy['bank_name'] === 'Bank Alfalah Limited', "Bank name updated in legacy save");
    assertTest($instAfterLegacy['account_title'] === 'Meezan Campus Account', "P1 Fix: Legacy saveFinanceSettings safely hydrated missing account_title");
    assertTest($instAfterLegacy['challan_instructions'] === 'UPDATED_INSTRUCTION_V2', "P1 Fix: Legacy saveFinanceSettings safely hydrated missing challan_instructions");

    // Action 7: P2 Fix Validation - Prepared Hydration Queries & Exception Handling
    echo "\n--- P2 & P3 Review Fix Validations ---\n";
    $feeServiceCode = file_get_contents(__DIR__ . '/../includes/FeeService.php') . (file_exists(__DIR__ . '/../includes/FeeSettingsService.php') ? file_get_contents(__DIR__ . '/../includes/FeeSettingsService.php') : '');
    assertTest(strpos($feeServiceCode, 'WHERE id = " . (int)$this->institutionId') === false, "P2 Fix: FeeService does not use concatenated query for institutions hydration");
    assertTest(strpos($feeServiceCode, 'WHERE institution_id = " . (int)$this->institutionId') === false, "P2 Fix: FeeService does not use concatenated query for global_attendance_settings hydration");
    assertTest(strpos($feeServiceCode, 'SELECT bank_name, account_title, account_number, registration_fee, challan_instructions, challan_copy_labels, challan_line_padding, challan_serial_pattern, challan_sequence_scope, lifecycle_shift_transfer_fee, lifecycle_technology_transfer_fee FROM institutions WHERE id = ?') !== false, "P2 Fix: FeeService uses prepared statement for institutions hydration");
    assertTest(strpos($feeServiceCode, 'SELECT enable_sms, messaging_mode, enable_sms_fees, sms_template_fees, late_fee_type, late_fee_value, late_fee_grace_days, late_fee_enabled, late_fee_apply_on_print, admission_collect_form_vouchers_enabled, admission_collect_shift_transfer_enabled, admission_collect_student_invoices_enabled, provisional_admission_enabled, provisional_seat_hold_hours FROM global_attendance_settings WHERE institution_id = ?') !== false, "P2 Fix: FeeService uses prepared statement for global_attendance_settings hydration");

    $payrollServiceCode = file_get_contents(__DIR__ . '/../includes/PayrollService.php');
    assertTest(strpos($payrollServiceCode, '$stmt->bind_param("iiississ"') !== false, "P3 Fix: PayrollService saveTaxPolicySettings uses strictly typed bind_param(\"iiississ\")");

    $financeSettingsCode = file_get_contents(__DIR__ . '/../student_management/finance_settings.php');
    assertTest(strpos($financeSettingsCode, 'catch (Throwable $e)') !== false && strpos($financeSettingsCode, 'http_response_code(400)') !== false, 'P2 Fix: finance_settings.php wraps POST switch in try/catch (Throwable $e) returning HTTP 400');

    // Functional validation of exception handling:
    $caughtInvalidPercentage = false;
    try {
        $payrollService->savePayrollPolicySettings($instIdA, [
            'basic_rate_percent' => '70.00',
            'house_rate_percent' => '40.00' // 70 + 40 = 110% > 100%
        ]);
    } catch (InvalidArgumentException $e) {
        $caughtInvalidPercentage = true;
        assertTest(strpos($e->getMessage(), 'cannot exceed 100%') !== false, "P2 Fix: Invalid allowance percentage throws InvalidArgumentException with descriptive message");
    }
    assertTest($caughtInvalidPercentage, "savePayrollPolicySettings correctly enforces business logic exception on invalid input");

} finally {
    // ----------------------------------------------------------------------
    // 10. Teardown
    // ----------------------------------------------------------------------
    echo "\n--- 10. Teardown Test Data ---\n";
    $conn->query("DELETE FROM audit_events WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM payroll_sessi_policies WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM payroll_tax_slabs WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM payroll_eobi_slabs WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM payroll_settings WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM sms_settings WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM institutions WHERE id IN ($instIdA, $instIdB)");
    echo "  [CLEANUP] Removed test institutions and configuration records.\n";
}

echo "\n=== Summary: {$passCount} Passed, {$failCount} Failed ===\n";
exit($failCount === 0 ? 0 : 1);
