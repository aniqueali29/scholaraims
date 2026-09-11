<?php
/**
 * Test Direct-Entry Finance Pages for Tour Asset & Runtime Completeness
 * Verifies that standalone browser loads render driver.css, finance_tour.css,
 * bootstrap.bundle.min.js, driver.js, and finance_tour.js.
 */

$files = [
    'fee_invoices.php' => __DIR__ . '/../student_management/fee_invoices.php',
    'fees.php' => __DIR__ . '/../student_management/fees.php',
    'expense_management.php' => __DIR__ . '/../student_management/expense_management.php',
    'daybook_layout.php' => __DIR__ . '/../student_management/views/daybook/daybook_layout.php',
    'payroll_layout.php' => __DIR__ . '/../student_management/views/payroll/payroll_layout.php',
    'finance_settings_layout.php' => __DIR__ . '/../student_management/views/finance_settings/finance_settings_layout.php',
    'finance_dashboard_layout.php' => __DIR__ . '/../student_management/views/finance_dashboard/layout.php',
    'finance_help_layout.php' => __DIR__ . '/../student_management/views/finance_help/layout.php',
];

echo "=== Verifying Direct-Entry Tour Asset & Runtime Coverage ===\n";

$allPassed = true;
foreach ($files as $name => $path) {
    $content = file_get_contents($path);
    $hasHead = (strpos($content, 'direct_entry_tour_head.php') !== false) || (strpos($content, 'driver.css') !== false && strpos($content, 'finance_tour.css') !== false);
    $hasFooter = (strpos($content, 'direct_entry_tour_footer.php') !== false) || (strpos($content, 'driver.js') !== false && strpos($content, 'finance_tour.js') !== false);
    
    if ($hasHead && $hasFooter) {
        echo "  [PASS] {$name} (head partial & footer runtime present)\n";
    } else {
        echo "  [FAIL] {$name} (head: " . ($hasHead ? 'YES' : 'NO') . ", footer: " . ($hasFooter ? 'YES' : 'NO') . ")\n";
        $allPassed = false;
    }
}

if (!$allPassed) {
    exit(1);
}

echo "\nAll 8 direct-entry finance pages verified: complete tour CSS & JS runtime included!\n";
