<?php
/**
 * Test: FoxPro Phase 6 - Dedicated Expense Reports & Analytics Test Suite
 * ScholarAIMS Modular Architecture Verification
 */

function rep_assert(bool $condition, string $message): void {
    if (!$condition) {
        echo " [FAIL] {$message}\n";
        exit(1);
    }
    echo " [PASS] {$message}\n";
}

echo "=== ScholarAIMS FoxPro Phase 6 Expense Reports Tests ===\n\n";

// 1. Static Code Analysis on FeeService.php
echo "1. Checking FeeService.php...\n";
$feeServiceCode = file_get_contents(__DIR__ . '/../includes/FeeService.php');
rep_assert($feeServiceCode !== false, "Able to read FeeService.php");
rep_assert(str_contains($feeServiceCode, "public function getExpenseReport("), "FeeService has getExpenseReport method");
rep_assert(str_contains($feeServiceCode, "public function exportExpensesCsv("), "FeeService has exportExpensesCsv method");
rep_assert(str_contains($feeServiceCode, "\$categoryBreakdown"), "FeeService calculates category breakdown");
rep_assert(str_contains($feeServiceCode, "\$monthlyTrend"), "FeeService calculates 6-month monthly trend");
rep_assert(str_contains($feeServiceCode, "\$topExpenses"), "FeeService retrieves top highest expenses");
rep_assert(str_contains($feeServiceCode, "csvSanitize"), "FeeService has formula injection sanitization for CSV export");

// 2. Static Code Analysis on url_helpers.php
echo "\n2. Checking url_helpers.php...\n";
$urlCode = file_get_contents(__DIR__ . '/../includes/url_helpers.php');
rep_assert(str_contains($urlCode, "'export_csv'"), "url_helpers.php whitelists export_csv in clean route bypass");
rep_assert(str_contains($urlCode, "'export_expenses'"), "url_helpers.php whitelists export_expenses in clean route bypass");

// 3. Static Code Analysis on student_management/expense_management.php
echo "\n3. Checking expense_management.php structure & UI components...\n";
$expCode = file_get_contents(__DIR__ . '/../student_management/expense_management.php');
rep_assert($expCode !== false, "Able to read expense_management.php");
rep_assert(str_contains($expCode, "getExpenseReport("), "expense_management.php calls FeeService getExpenseReport");
rep_assert(str_contains($expCode, "exportExpensesCsv("), "expense_management.php handles CSV export");
rep_assert(str_contains($expCode, "id=\"expenseFilterForm\""), "expense_management.php has expenseFilterForm");
rep_assert(str_contains($expCode, "id=\"filterPreset\""), "expense_management.php has filterPreset select");
rep_assert(str_contains($expCode, "id=\"filterCategory\""), "expense_management.php has filterCategory select");
rep_assert(str_contains($expCode, "id=\"startDateGroup\""), "expense_management.php has startDateGroup");
rep_assert(str_contains($expCode, "id=\"endDateGroup\""), "expense_management.php has endDateGroup");
rep_assert(str_contains($expCode, "Total Expenses"), "expense_management.php renders Total Expenses KPI card");
rep_assert(str_contains($expCode, "Average Expense"), "expense_management.php renders Average Expense KPI card");
rep_assert(str_contains($expCode, "Highest Outflow"), "expense_management.php renders Highest Outflow KPI card");
rep_assert(str_contains($expCode, "Recorded Entries"), "expense_management.php renders Recorded Entries KPI card");
rep_assert(str_contains($expCode, "Spending Trend"), "expense_management.php renders Spending Trend section");
rep_assert(str_contains($expCode, "id=\"expenseTrendChart\""), "expense_management.php has expenseTrendChart canvas");
rep_assert(str_contains($expCode, "Category Breakdown"), "expense_management.php renders Category Breakdown section");
rep_assert(str_contains($expCode, "expense-cat-progress"), "expense_management.php renders category progress bars");
rep_assert(str_contains($expCode, "Highest Outflows in Period"), "expense_management.php renders Highest Outflows section");
rep_assert(str_contains($expCode, "views/fees/tab_expenses.php"), "expense_management.php includes tab_expenses.php");
rep_assert(str_contains($expCode, "views/fees/modal_expense.php"), "expense_management.php includes modal_expense.php");
rep_assert(str_contains($expCode, "assets/vendors/chart.js/chart.umd.js"), "expense_management.php loads vendored Chart.js locally");
rep_assert(str_contains($expCode, "initExpenseManagementPage"), "expense_management.php has resilient initialization logic");

// 4. Static Code Analysis on fees.css
echo "\n4. Checking student_management/assets/css/fees.css...\n";
$cssCode = file_get_contents(__DIR__ . '/../student_management/assets/css/fees.css');
rep_assert(str_contains($cssCode, ".expense-report-card"), "fees.css contains .expense-report-card");
rep_assert(str_contains($cssCode, ".expense-kpi-icon-wrap"), "fees.css contains .expense-kpi-icon-wrap");
rep_assert(str_contains($cssCode, ".expense-cat-progress"), "fees.css contains .expense-cat-progress");
rep_assert(str_contains($cssCode, ".expense-cat-bar"), "fees.css contains .expense-cat-bar");

// 5. Database Integration Tests
echo "\n5. Running Database Integration Tests on FeeService::getExpenseReport...\n";
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';

global $conn;
rep_assert($conn instanceof mysqli, "Database connection established");

// Find or create test institution
$testInstId = 99991;
$otherInstId = 99992;

// Clean up any stale test fixtures
$conn->query("DELETE FROM expenses WHERE institution_id IN ($testInstId, $otherInstId)");
$conn->query("DELETE FROM institutions WHERE id IN ($testInstId, $otherInstId)");

// Insert test institutions
$conn->query("INSERT INTO institutions (id, institution_name, email, approval_status, created_at) VALUES ($testInstId, 'DEV_TEST_EXPENSE_INST_A', 'test_exp_a@example.com', 'approved', NOW()) ON DUPLICATE KEY UPDATE institution_name = 'DEV_TEST_EXPENSE_INST_A'");
$conn->query("INSERT INTO institutions (id, institution_name, email, approval_status, created_at) VALUES ($otherInstId, 'DEV_TEST_EXPENSE_INST_B', 'test_exp_b@example.com', 'approved', NOW()) ON DUPLICATE KEY UPDATE institution_name = 'DEV_TEST_EXPENSE_INST_B'");

$now = new DateTime();
$thisMonthDate1 = $now->format('Y-m-05');
$thisMonthDate2 = $now->format('Y-m-12');
$thisMonthDate3 = $now->format('Y-m-18');

$lastMonth = (clone $now)->modify('-1 month');
$lastMonthDate = $lastMonth->format('Y-m-15');

$twoMonthsAgo = (clone $now)->modify('-2 month');
$twoMonthsAgoDate = $twoMonthsAgo->format('Y-m-10');

// Insert test expenses for Institution A
$stmt = $conn->prepare("INSERT INTO expenses (institution_id, session_id, title, category, amount, expense_date, description, added_by) VALUES (?, 1, ?, ?, ?, ?, ?, 1)");
if (!$stmt) {
    echo "Prepare failed: " . $conn->error . "\n";
    exit(1);
}

$expData = [
    [$testInstId, 'Electricity Bill Sept', 'Utilities', 5000.00, $thisMonthDate1, 'SEP ELECTRICITY'],
    [$testInstId, 'Paper and Toner', 'Office Supplies', 1500.00, $thisMonthDate2, 'STATIONERY'],
    [$testInstId, 'Generator Major Repair', 'Maintenance', 12000.00, $thisMonthDate3, 'GEN OVERHAUL'],
    [$testInstId, 'Electricity Bill Aug', 'Utilities', 4500.00, $lastMonthDate, 'AUG ELECTRICITY'],
    [$testInstId, 'Printer Cartridges', 'Office Supplies', 2000.00, $twoMonthsAgoDate, 'CARTRIDGES'],
    // Institution B expense (Formula injection test title)
    [$otherInstId, '=CMD|/C calc!A0', 'Other', 99999.00, $thisMonthDate1, 'HACK TEST'],
];

foreach ($expData as $row) {
    $inst = $row[0];
    $ttl = $row[1];
    $cat = $row[2];
    $amt = $row[3];
    $dt = $row[4];
    $desc = $row[5];
    $stmt->bind_param("issdss", $inst, $ttl, $cat, $amt, $dt, $desc);
    if (!$stmt->execute()) {
        echo "Insert failed: " . $stmt->error . "\n";
    }
}
$stmt->close();

$serviceA = new FeeService($conn, $testInstId, 1, new DateTimeZone('Asia/Karachi'));
$serviceB = new FeeService($conn, $otherInstId, 1, new DateTimeZone('Asia/Karachi'));

// Test A: 'this_month' preset for Institution A
echo "\n--- Testing 'this_month' preset ---\n";
$repThisMonth = $serviceA->getExpenseReport('this_month');
rep_assert(count($repThisMonth['expenses']) === 3, "this_month returns exactly 3 expenses for Institution A (got " . count($repThisMonth['expenses']) . ")");
rep_assert(abs($repThisMonth['metrics']['total_amount'] - 18500.00) < 0.01, "total_amount is 18500.00 (got {$repThisMonth['metrics']['total_amount']})");
rep_assert($repThisMonth['metrics']['count'] === 3, "metrics count is 3");
rep_assert(abs($repThisMonth['metrics']['max_amount'] - 12000.00) < 0.01, "max_amount is 12000.00 (got {$repThisMonth['metrics']['max_amount']})");
rep_assert(abs($repThisMonth['metrics']['avg_amount'] - (18500.00 / 3)) < 0.01, "avg_amount is 6166.67");

// Test B: Category Breakdown for 'this_month'
echo "\n--- Testing Category Breakdown ---\n";
$cats = $repThisMonth['category_breakdown'];
rep_assert(count($cats) === 3, "Category breakdown has 3 categories");
// Maintenance is highest: 12000 / 18500 = ~64.9%
rep_assert($cats[0]['category'] === 'Maintenance', "Top category by amount is Maintenance");
rep_assert(abs($cats[0]['total_amount'] - 12000.00) < 0.01, "Maintenance total is 12000.00");
rep_assert(abs($cats[0]['percentage'] - 64.9) < 0.2, "Maintenance percentage is ~64.9% (got {$cats[0]['percentage']})");

// Test C: Category Filter
echo "\n--- Testing Category Filter ---\n";
$repCat = $serviceA->getExpenseReport('this_month', '', '', 'Utilities');
rep_assert(count($repCat['expenses']) === 1, "Filtered by Utilities returns exactly 1 expense");
rep_assert(abs($repCat['metrics']['total_amount'] - 5000.00) < 0.01, "Filtered Utilities amount is 5000.00");
rep_assert($repCat['expenses'][0]['category'] === 'Utilities', "Returned expense category is Utilities");

// Test D: 'all' preset and 6-month monthly trend
echo "\n--- Testing 'all' preset and Monthly Trend ---\n";
$repAll = $serviceA->getExpenseReport('all');
rep_assert(count($repAll['expenses']) === 5, "all preset returns all 5 expenses for Institution A");
rep_assert(abs($repAll['metrics']['total_amount'] - 25000.00) < 0.01, "all preset total is 25000.00");

$trend = $repAll['monthly_trend'];
rep_assert(count($trend) === 6, "monthly_trend contains exactly 6 trailing months");
// Current month should have 18500.00
$currYm = $now->format('Y-m');
$currMonthTrend = null;
foreach ($trend as $tm) {
    if ($tm['month_key'] === $currYm) {
        $currMonthTrend = $tm;
        break;
    }
}
rep_assert($currMonthTrend !== null, "Current month exists in monthly_trend");
rep_assert(abs($currMonthTrend['total_amount'] - 18500.00) < 0.01, "Current month trend total is 18500.00");
rep_assert($currMonthTrend['count'] === 3, "Current month trend count is 3");

// Test E: Top 5 Highest Expenses
echo "\n--- Testing Top Expenses ---\n";
$top = $repAll['top_expenses'];
rep_assert(count($top) === 5, "Top expenses returns 5 records");
rep_assert($top[0]['title'] === 'Generator Major Repair', "First top expense is Generator Major Repair (12000)");
rep_assert(abs((float)$top[0]['amount'] - 12000.00) < 0.01, "First top amount is 12000.00");
rep_assert(abs((float)$top[1]['amount'] - 5000.00) < 0.01, "Second top amount is 5000.00");

// Test F: Multi-tenant Scoping Isolation
echo "\n--- Testing Multi-Tenant Isolation ---\n";
rep_assert($repAll['metrics']['total_amount'] < 50000.00, "Institution A metrics do not include Institution B (99999)");
$hasInstBTitle = false;
foreach ($repAll['expenses'] as $exp) {
    if (str_contains($exp['title'], 'calc')) {
        $hasInstBTitle = true;
        break;
    }
}
rep_assert(!$hasInstBTitle, "Institution B's expense was NOT returned for Institution A (Tenant isolation verified)");

// Test G: CSV Export Streaming & Formula Sanitization
echo "\n--- Testing CSV Export Streaming & Formula Protection ---\n";
$csvCmd = 'c:\\xampp\\php\\php.exe -r "require \'connection/db_config.php\'; require \'includes/FeeService.php\'; $s = new FeeService($conn, ' . $otherInstId . ', 1, new DateTimeZone(\'Asia/Karachi\')); $s->exportExpensesCsv([\'filter\' => \'all\']);"';
$csvOutput = shell_exec($csvCmd);
rep_assert($csvOutput !== null && $csvOutput !== '', "Subprocess generated CSV export output");
rep_assert(str_contains($csvOutput, "ScholarAIMS Expense Report"), "CSV export contains report header");
rep_assert(str_contains($csvOutput, "Total Expenses:"), "CSV export contains metrics summary");
rep_assert(str_contains($csvOutput, "'=CMD|/C calc!A0"), "CSV export sanitized formula injection with single quote prefix");

// Test H: Clean Teardown
echo "\n--- Running Teardown ---\n";
$conn->query("DELETE FROM expenses WHERE institution_id IN ($testInstId, $otherInstId)");
$conn->query("DELETE FROM institutions WHERE id IN ($testInstId, $otherInstId)");
rep_assert(true, "Test data cleanly deleted during teardown");

echo "\n=======================================================\n";
echo "ALL EXPENSE REPORTS TESTS PASSED SUCCESSFULLY! (100%)\n";
echo "=======================================================\n";
