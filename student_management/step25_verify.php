<?php
/**
 * Step 25 Verification Suite — Fees Module
 * Validates baseline, security, HTTP, AJAX actions (all 33), DOM, JS, and Service contracts.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
set_time_limit(60);

$passed = 0;
$failed = 0;
$results = [];

function assertTest(string $desc, bool $cond, string $detail = ''): void {
    global $passed, $failed, $results;
    if ($cond) {
        $passed++;
        $results[] = "[PASS] $desc" . ($detail ? " — $detail" : '');
    } else {
        $failed++;
        $results[] = "[FAIL] $desc" . ($detail ? " — $detail" : '');
    }
}

$BASE = __DIR__;
$phpBinary = PHP_BINARY;
if (empty($phpBinary) || !file_exists($phpBinary) || basename($phpBinary) === 'php-cgi.exe') {
    if (file_exists('c:/xampp/php/php.exe')) {
        $phpBinary = 'c:/xampp/php/php.exe';
    } elseif (file_exists('C:\\xampp\\php\\php.exe')) {
        $phpBinary = 'C:\\xampp\\php\\php.exe';
    } else {
        $phpBinary = 'php';
    }
}

echo "=== STEP 25: FEES MODULE VERIFICATION SUITE ===\n";
echo "Time: " . date('Y-m-d H:i:s') . "\n\n";

// ─────────────────────────────────────────────────────────────
// S01 — Deliverable File Existence
// ─────────────────────────────────────────────────────────────
echo "--- S01: File Existence ---\n";
assertTest("S01: fees.php (controller)", file_exists("$BASE/fees.php"), 'Primary controller');
assertTest("S01: assets/css/fees.css", file_exists("$BASE/assets/css/fees.css"), 'Module stylesheet');
assertTest("S01: assets/js/fees.js", file_exists("$BASE/assets/js/fees.js"), 'Module JS controller');
assertTest("S01: includes/FeeService.php", file_exists(dirname($BASE) . '/includes/FeeService.php'), 'Service layer');
assertTest("S01: fees_step25_baseline.md", file_exists("$BASE/fees_step25_baseline.md"), 'Baseline document');

// View partials
$partials = [
    'overview_metrics.php' => 'KPI metrics & revenue chart',
    'tab_plans.php'        => 'Fee structures & plans tab',
    'tab_expenses.php'     => 'Expenses tab',
    'tab_payroll.php'      => 'Staff salary tab',
    'tab_settings.php'     => 'Payment & finance settings tab',
    'modals.php'           => '14 Modals definition partial',
];
foreach ($partials as $file => $label) {
    assertTest("S01: views/fees/$file", file_exists("$BASE/views/fees/$file"), $label);
}

// ─────────────────────────────────────────────────────────────
// S02 — PHP Syntax Lint
// ─────────────────────────────────────────────────────────────
echo "--- S02: PHP Syntax Lint ---\n";
$phpFiles = [
    "$BASE/fees.php"                           => 'fees.php (controller)',
    "$BASE/views/fees/overview_metrics.php"    => 'overview_metrics.php (partial)',
    "$BASE/views/fees/tab_plans.php"           => 'tab_plans.php (partial)',
    "$BASE/views/fees/tab_expenses.php"        => 'tab_expenses.php (partial)',
    "$BASE/views/fees/tab_payroll.php"         => 'tab_payroll.php (partial)',
    "$BASE/views/fees/tab_settings.php"        => 'tab_settings.php (partial)',
    "$BASE/views/fees/modals.php"              => 'modals.php (partial)',
    dirname($BASE) . '/includes/FeeService.php'=> 'FeeService.php (service)',
];
foreach ($phpFiles as $path => $label) {
    $out = []; $code = 0;
    exec("\"$phpBinary\" -l \"$path\" 2>&1", $out, $code);
    assertTest("S02: PHP syntax OK: $label", $code === 0, $out[0] ?? 'OK');
}

// ─────────────────────────────────────────────────────────────
// S03 — Security Contracts
// ─────────────────────────────────────────────────────────────
echo "--- S03: Security Contracts ---\n";
$content = file_get_contents("$BASE/fees.php");
assertTest("S03: Session check in controller", strpos($content, "isset(\$_SESSION['user_id'])") !== false, 'Auth gate');
assertTest("S03: requireInstitutionApproval() present", strpos($content, 'requireInstitutionApproval') !== false, 'Institution gate');
assertTest("S03: CSRF verification with hash_equals", strpos($content, 'hash_equals') !== false, 'CSRF check');
assertTest("S03: CSRF token rotation on action completion", strpos($content, "random_bytes(32)") !== false, 'CSRF rotation');
assertTest("S03: Rate limiter initialized", strpos($content, 'DatabaseRateLimiter') !== false, 'Rate limiter check');
assertTest("S03: CSP_NONCE on inline script bridge", strpos($content, 'CSP_NONCE') !== false, 'CSP Nonce check');
assertTest("S03: Tenant isolation present in controller/service queries", strpos($content, 'institution_id') !== false, 'Tenant isolation query');

// ─────────────────────────────────────────────────────────────
// S04 — HTTP Contracts
// ─────────────────────────────────────────────────────────────
echo "--- S04: HTTP Contracts ---\n";
assertTest("S04: GET[tab] parameter handled", strpos($content, "\$_GET['tab']") !== false);
assertTest("S04: GET[session] parameter handled", strpos($content, "\$_GET['session']") !== false);
assertTest("S04: AJAX detection (\$isAjax)", strpos($content, '$isAjax') !== false, 'Dual render gate');
assertTest("S04: POST request method check", strpos($content, "\$_SERVER['REQUEST_METHOD'] === 'POST'") !== false);
assertTest("S04: JSON content-type emitted", strpos($content, "application/json") !== false);

// ─────────────────────────────────────────────────────────────
// S05 — All 33 AJAX Action Dispatchers
// ─────────────────────────────────────────────────────────────
echo "--- S05: All 33 AJAX Action Dispatchers ---\n";
$actions = [
    // Group A: Structures
    'save_structure',
    'update_structure',
    'delete_structure',
    'toggle_structure',
    // Group B: Plans
    'save_plan',
    'get_plan_details',
    'delete_plan',
    'clone_fee_plan',
    // Group C: Invoicing & Payments
    'create_invoice',
    'record_payment',
    'void_payment',
    'find_invoice_by_ref',
    'get_student_ledger',
    'get_bulk_student_count',
    'get_fee_plan_details',
    'bulk_generate',
    'delete_invoice',
    'bulk_delete_invoices',
    'bulk_mark_paid',
    'bulk_get_tokens',
    'resend_invoice_email',
    'resend_invoice_sms',
    // Group D: Adjustments & Late Fees
    'apply_discount',
    'split_invoice',
    'scan_late_fees',
    'apply_late_fees',
    // Group E: Export
    'export_invoices',
    // Group F: Expenses
    'add_expense',
    'delete_expense',
    // Group G: Payroll
    'get_staff_base_salary',
    'record_salary',
    'void_salary',
    // Group H: Settings
    'save_settings'
];

assertTest("S05: Exactly 33 actions in audit catalog", count($actions) === 33, 'Action count = 33');

foreach ($actions as $act) {
    assertTest("S05: Action handled: case '$act'", strpos($content, "case '$act'") !== false, "Action '$act' in dispatcher");
}

// ─────────────────────────────────────────────────────────────
// S06 — Service Layer Delegation
// ─────────────────────────────────────────────────────────────
echo "--- S06: Service Layer Delegation ---\n";
$fsc = file_get_contents(dirname($BASE) . '/includes/FeeService.php');
$serviceMethods = [
    'saveStructure',
    'updateStructure',
    'deleteStructure',
    'toggleStructure',
    'savePlan',
    'getPlanDetails',
    'deletePlan',
    'clonePlan',
    'createInvoice',
    'recordPayment',
    'voidPayment',
    'findInvoiceByRef',
    'getStudentLedger',
    'getBulkStudentCount',
    'getFeePlanDetails',
    'bulkGenerateInvoices',
    'deleteInvoice',
    'bulkDeleteInvoices',
    'bulkMarkPaid',
    'bulkGetTokens',
    'resendInvoiceEmail',
    'resendInvoiceSMS',
    'applyDiscount',
    'splitInvoice',
    'scanLateFees',
    'applyLateFees',
    'exportInvoicesCsv',
    'addExpense',
    'deleteExpense',
    'recordSalary',
    'voidSalary',
    'getStaffBaseSalary',
    'getFinanceSettings',
    'saveFinanceSettings',
    'getDashboardData'
];
foreach ($serviceMethods as $method) {
    assertTest("S06: FeeService::$method() exists", strpos($fsc, "function $method") !== false, "Method $method");
}
assertTest("S06: Controller has ZERO raw SQL queries (0 bind_param calls)", substr_count($content, 'bind_param') === 0, 'No raw SQL queries in controller');

// ─────────────────────────────────────────────────────────────
// S07 — DOM Contracts (Modals, Forms, Tabs)
// ─────────────────────────────────────────────────────────────
echo "--- S07: DOM Contracts ---\n";
$allViews = $content;
foreach ($partials as $file => $label) {
    $allViews .= "\n" . file_get_contents("$BASE/views/fees/$file");
}

// Modals (14)
$modalIds = [
    'structModal', 'editStructModal', 'planModal', 'clonePlanModal',
    'bulkModal', 'payModal', 'createInvoiceModal', 'discountModal',
    'splitModal', 'ledgerModal', 'scannerModal', 'voucherRefModal',
    'emailProgressModal', 'expenseModal'
];
foreach ($modalIds as $mid) {
    assertTest("S07: Modal #$mid exists in views", strpos($allViews, "id=\"$mid\"") !== false, "Modal ID: $mid");
}

// Forms
$formIds = [
    'structForm', 'editStructForm', 'planForm', 'clonePlanForm',
    'bulkForm', 'splitForm', 'payrollForm', 'settingsForm', 'importFinanceForm'
];
foreach ($formIds as $fid) {
    assertTest("S07: Form #$fid exists in views", strpos($allViews, "id=\"$fid\"") !== false, "Form ID: $fid");
}

// Tabs & Navigation
$tabIds = ['financeTabs', 'structures', 'expenses', 'salary', 'settings'];
foreach ($tabIds as $tid) {
    assertTest("S07: Tab ID #$tid exists", strpos($allViews, "id=\"$tid\"") !== false, "Tab ID: $tid");
}

// Key data-* attributes in views
$dataAttrs = [
    'data-fees-action', 'data-fees-submit', 'data-fees-input',
    'data-method', 'data-id', 'data-amount', 'data-format'
];
foreach ($dataAttrs as $attr) {
    assertTest("S07: Attribute [$attr] used in views", strpos($allViews, $attr) !== false, "Attribute: $attr");
}

// ─────────────────────────────────────────────────────────────
// S08 — JavaScript Client Contracts
// ─────────────────────────────────────────────────────────────
echo "--- S08: JavaScript Client Contracts ---\n";
$jsContent = file_get_contents("$BASE/assets/js/fees.js");
$jsFunctions = [
    'openStructureModal', 'submitStructureManual', 'openEditStructureModal', 'submitEditStructure', 'deleteStructure',
    'openPlanModal', 'submitPlanForm', 'deletePlan', 'openCloneModal', 'submitClonePlan', 'addPlanItem', 'recalcPlanTotal', 'showBulkModal', 'submitBulkGen',
    'showCreateInvoiceModal', 'submitCreateInvoice', 'openPaymentModal', 'submitPayment', 'voidPayment',
    'openDiscountModal', 'submitDiscount', 'splitInvoice', 'submitSplit', 'openLedger', 'printLedger',
    'fetchStaffBaseSalary', 'recordSalary', 'voidSalary', 'openExpenseModal', 'recordExpense', 'deleteExpense',
    'saveSettings', 'updateCsrfState'
];
foreach ($jsFunctions as $fn) {
    assertTest("S08: JS window.$fn exists in fees.js", strpos($jsContent, $fn) !== false, "JS function: $fn");
}

// Bridge variables
assertTest("S08: Bridge sets window.INST_CURRENCY_SYMBOL", strpos($content, 'window.INST_CURRENCY_SYMBOL') !== false);
assertTest("S08: Bridge sets window.INST_CURRENCY_CODE", strpos($content, 'window.INST_CURRENCY_CODE') !== false);
assertTest("S08: Bridge sets window.currentCsrfToken", strpos($content, 'window.currentCsrfToken') !== false);

// ─────────────────────────────────────────────────────────────
// SUMMARY
// ─────────────────────────────────────────────────────────────
echo "\n=============================================================\n";
echo "STEP 25 VERIFICATION SUMMARY\n";
echo "Total Tests: " . ($passed + $failed) . "\n";
echo "Passed:      $passed\n";
echo "Failed:      $failed\n";
echo "Status:      " . ($failed === 0 ? "✅ ALL TESTS PASSED" : "❌ FAILURES DETECTED") . "\n";
echo "=============================================================\n";

if ($failed > 0) {
    echo "\nFailed tests:\n";
    foreach ($results as $r) {
        if (strpos($r, '[FAIL]') === 0) {
            echo "  $r\n";
        }
    }
    exit(1);
}
exit(0);
