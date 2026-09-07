<?php
/**
 * Test: Expense Management Separation Verification
 * ScholarAIMS Modular Architecture Verification
 */

function exp_assert(bool $condition, string $message): void {
    if (!$condition) {
        echo " [FAIL] {$message}\n";
        exit(1);
    }
    echo " [PASS] {$message}\n";
}

echo "=== ScholarAIMS Expense Management Separation Tests ===\n\n";

// 1. Inspect student_management/fees.php
echo "1. Checking student_management/fees.php...\n";
$feesCode = file_get_contents(__DIR__ . '/../student_management/fees.php');
exp_assert($feesCode !== false, "Able to read student_management/fees.php");
exp_assert(!str_contains($feesCode, 'data-bs-target="#expenses"'), "fees.php does not contain data-bs-target='#expenses'");
exp_assert(!str_contains($feesCode, 'views/fees/tab_expenses.php'), "fees.php does not include tab_expenses.php");
exp_assert(str_contains($feesCode, "\$_GET['tab'] === 'expenses'"), "fees.php redirects \$_GET['tab'] === 'expenses'");
exp_assert(!str_contains($feesCode, "'structures', 'expenses', 'bank_scroll'"), "fees.php \$active_tab allowed list excludes expenses");
exp_assert(str_contains($feesCode, "<title>Fee Management - ScholarAIMS</title>"), "fees.php title updated to Fee Management");

// 2. Inspect student_management/views/fees/overview_metrics.php
echo "\n2. Checking overview_metrics.php...\n";
$overviewCode = file_get_contents(__DIR__ . '/../student_management/views/fees/overview_metrics.php');
exp_assert($overviewCode !== false, "Able to read overview_metrics.php");
exp_assert(!str_contains($overviewCode, "Expenses, Payroll"), "overview_metrics.php subtitle no longer contains 'Expenses, Payroll'");

// 3. Inspect student_management/views/fees/tab_plans.php
echo "\n3. Checking tab_plans.php...\n";
$plansCode = file_get_contents(__DIR__ . '/../student_management/views/fees/tab_plans.php');
exp_assert(!str_contains($plansCode, "'expenses'"), "tab_plans.php active check does not reference 'expenses'");

// 4. Inspect student_management/expense_management.php
echo "\n4. Checking student_management/expense_management.php...\n";
exp_assert(file_exists(__DIR__ . '/../student_management/expense_management.php'), "expense_management.php exists");
$expCode = file_get_contents(__DIR__ . '/../student_management/expense_management.php');
exp_assert(str_contains($expCode, "enforceCleanAppRoute('expense_management.php')"), "expense_management.php enforces clean route");
exp_assert(str_contains($expCode, "checkPermission('finance')"), "expense_management.php checks finance permission");
exp_assert(str_contains($expCode, "case 'add_expense':"), "expense_management.php handles add_expense action");
exp_assert(str_contains($expCode, "case 'delete_expense':"), "expense_management.php handles delete_expense action");
exp_assert(str_contains($expCode, "hash_equals(\$_SESSION['csrf_token']"), "expense_management.php enforces CSRF validation");
exp_assert(str_contains($expCode, "getExpenses") || str_contains($expCode, "getExpenseReport"), "expense_management.php calls FeeService getExpenses or getExpenseReport");
exp_assert(str_contains($expCode, "getExpenseMetrics") || str_contains($expCode, "getExpenseReport"), "expense_management.php calls FeeService getExpenseMetrics or getExpenseReport");

// 5. Inspect student_management/views/layout/sidebar.php
echo "\n5. Checking sidebar.php...\n";
$sidebarCode = file_get_contents(__DIR__ . '/../student_management/views/layout/sidebar.php');
exp_assert(str_contains($sidebarCode, '<span class="hide-menu">Fee Management</span>'), "sidebar.php contains 'Fee Management' link");
exp_assert(str_contains($sidebarCode, '<span class="hide-menu">Expense Management</span>'), "sidebar.php contains 'Expense Management' link");
exp_assert(str_contains($sidebarCode, 'href="expense_management.php"'), "sidebar.php links to expense_management.php");
exp_assert(!str_contains($sidebarCode, 'Fee &amp; Expenses'), "sidebar.php no longer contains 'Fee & Expenses'");

// 6. Inspect includes/url_helpers.php
echo "\n6. Checking url_helpers.php...\n";
$urlCode = file_get_contents(__DIR__ . '/../includes/url_helpers.php');
exp_assert(str_contains($urlCode, "'expense_management'        => 'expense-management'"), "url_helpers.php maps expense_management to expense-management");
exp_assert(str_contains($urlCode, "\$_GET['tab'] === 'expenses'"), "url_helpers.php handles tab=expenses redirect to expense-management");

// 7. Inspect student_management/index.php
echo "\n7. Checking student_management/index.php...\n";
$indexCode = file_get_contents(__DIR__ . '/../student_management/index.php');
exp_assert(str_contains($indexCode, "\$_GET['tab'] === 'expenses'"), "index.php redirects tab=expenses to expense-management");

// 8. Inspect .htaccess
echo "\n8. Checking .htaccess...\n";
$htaccessCode = file_get_contents(__DIR__ . '/../.htaccess');
exp_assert(str_contains($htaccessCode, 'RewriteRule ^expense-management$ student_management/index.php?module=expense_management.php'), ".htaccess has rewrite rule for expense-management");

// 9. Inspect GlobalSearchService.php
echo "\n9. Checking GlobalSearchService.php...\n";
$searchCode = file_get_contents(__DIR__ . '/../includes/GlobalSearchService.php');
exp_assert(str_contains($searchCode, "'title' => 'Fee Management'"), "GlobalSearchService has 'Fee Management'");
exp_assert(str_contains($searchCode, "'title' => 'Expense Management'"), "GlobalSearchService has 'Expense Management'");

// 10. Inspect FeeService.php
echo "\n10. Checking FeeService.php...\n";
$feeServiceCode = file_get_contents(__DIR__ . '/../includes/FeeService.php');
exp_assert(str_contains($feeServiceCode, "public function getExpenses("), "FeeService has getExpenses method");
exp_assert(str_contains($feeServiceCode, "public function getExpenseMetrics("), "FeeService has getExpenseMetrics method");

// 11. Inspect student_management/assets/js/fees.js
echo "\n11. Checking fees.js...\n";
$feesJsCode = file_get_contents(__DIR__ . '/../student_management/assets/js/fees.js');
exp_assert(str_contains($feesJsCode, "window.EXPENSE_ACTION_HUB || 'expense_management.php?ajax=1'"), "fees.js posts to EXPENSE_ACTION_HUB / expense_management.php");
exp_assert(str_contains($feesJsCode, "window.EXPENSE_REDIRECT_ROUTE || 'expense_management.php'"), "fees.js redirects to EXPENSE_REDIRECT_ROUTE / expense_management.php");
exp_assert(!str_contains($feesJsCode, "'fees.php?tab=expenses'"), "fees.js no longer references fees.php?tab=expenses");

// 12. Inspect student_management/assets/js/app_router.js
echo "\n12. Checking app_router.js...\n";
$appRouterCode = file_get_contents(__DIR__ . '/../student_management/assets/js/app_router.js');
exp_assert(str_contains($appRouterCode, "'expense_management': 'expense-management'"), "app_router.js maps expense_management to expense-management");
exp_assert(str_contains($appRouterCode, "query.includes('tab=expenses')"), "app_router.js redirects tab=expenses to expense_management.php");

echo "\nAll Expense Management separation tests passed successfully!\n";
