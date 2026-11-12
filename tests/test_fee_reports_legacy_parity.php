<?php
/**
 * ScholarAIMS - Fee Reports Legacy Parity Test Suite
 * Validates:
 * 1. Bank Reconciliation tab retirement notice & safe empty structure
 * 2. Explicit date semantics disclosure on collections, fee heads, and defaulters
 * 3. True item-level fee head allocation (stored item-level paid_amount vs legacy proportional fallback)
 * 4. Daily Cash Collection Register (cashier audit, date filtering, method grouping, and multi-tenant isolation)
 * 5. Challan Register (configured serial, lifecycle filters, item heads, CSV, and tenant isolation)
 * 6. Student Installment Balances (configured schedule, split-title fallback, filters, CSV, and tenant isolation)
 * 7. Other Fee Register (itemized auxiliary/board charges, fallback classification, CSV, and tenant isolation)
 * 8. Report Variants & A4 Portrait Print Parity (fee_daily.frx, fee_daily_yearwise.frx, voucher1.frx)
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/ExamPolicyService.php';

function test_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: " . $message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$prefix = "DEV_TEST_FRP_{$suffix}_";
$institutionIds = [];
$sessionIds = [];
$academicClassIds = [];
$userIds = [];
$studentIds = [];
$invoiceIds = [];
$paymentIds = [];
$admissionVoucherIds = [];
$planIds = [];
$deptIds = [];
$techIds = [];

$exitCode = 0;
$passCount = 0;
$failCount = 0;

function recordPass(string $desc): void {
    global $passCount;
    $passCount++;
    echo "  [PASS] {$desc}\n";
}

function recordFail(string $desc, string $error): void {
    global $failCount, $exitCode;
    $failCount++;
    $exitCode = 1;
    echo "  [FAIL] {$desc} - {$error}\n";
}

echo "=== Running ScholarAIMS Fee Reports Legacy Parity Test Suite ===\n";

try {
    global $conn;

    // -------------------------------------------------------------
    // SETUP: Tenant 1 and Tenant 2
    // -------------------------------------------------------------
    foreach ([1, 2] as $tIdx) {
        $instName = "{$prefix}Tenant_{$tIdx}";
        $instEmail = strtolower($prefix) . "t{$tIdx}@example.invalid";
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        $stmt->bind_param('ss', $instName, $instEmail);
        $stmt->execute();
        $tId = (int)$stmt->insert_id;
        $stmt->close();
        $institutionIds[$tIdx] = $tId;

        $sessName = "{$prefix}Session_{$tIdx}";
        $sStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
        $sStmt->bind_param('iss', $tId, $sessName, $sessName);
        $sStmt->execute();
        $sId = (int)$sStmt->insert_id;
        $sStmt->close();
        $sessionIds[$tIdx] = $sId;

        foreach (($tIdx === 1 ? ['Class 10', '1st Year', '2nd Year', '3rd Year'] : ['Class 10']) as $classIndex => $className) {
            $academicYearNo = $className === 'Class 10' ? null : $classIndex;
            $sequenceNo = $classIndex + 1;
            $classStmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, ?, ?, 1)');
            $classStmt->bind_param('isii', $tId, $className, $academicYearNo, $sequenceNo);
            test_assert($classStmt->execute(), 'Could not create report academic class: ' . $classStmt->error);
            $academicClassIds[] = (int)$classStmt->insert_id;
            $classStmt->close();
        }

        $upd = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
        $upd->bind_param('ii', $sId, $tId);
        $upd->execute();
        $upd->close();

        // Create a Cashier User for each tenant
        $uName = "{$prefix}Cashier_{$tIdx}";
        $uEmail = strtolower($prefix) . "cashier{$tIdx}@example.invalid";
        $uStmt = $conn->prepare("INSERT INTO users (name, email, username, institution_id, role, password, permissions, is_verified) VALUES (?, ?, ?, ?, 'admin', 'dummy_hash', 'fee_reports,finance', 1)");
        $uStmt->bind_param('sssi', $uName, $uEmail, $uName, $tId);
        $uStmt->execute();
        $uId = (int)$uStmt->insert_id;
        $uStmt->close();
        $userIds[$tIdx] = $uId;
    }

    $t1Id = $institutionIds[1];
    $t2Id = $institutionIds[2];
    $s1Id = $sessionIds[1];
    $s2Id = $sessionIds[2];
    $u1Id = $userIds[1];
    $u2Id = $userIds[2];

    // Create Student in Tenant 1
    $studStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, shift, status) VALUES (?, ?, 'ROLL-01', 'Test Student 1', 'Class 10', 'Morning', 'active')");
    $studStmt->bind_param('ii', $t1Id, $s1Id);
    $studStmt->execute();
    $stud1Id = (int)$studStmt->insert_id;
    $studentIds[] = $stud1Id;
    $studStmt->close();

    // Create Student in Tenant 2
    $studStmt2 = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, shift, status) VALUES (?, ?, 'ROLL-02', 'Tenant 2 Student', 'Class 10', 'Evening', 'active')");
    $studStmt2->bind_param('ii', $t2Id, $s2Id);
    $studStmt2->execute();
    $stud2Id = (int)$studStmt2->insert_id;
    $studentIds[] = $stud2Id;
    $studStmt2->close();

    // -------------------------------------------------------------
    // TEST 1: Bank Reconciliation Retirement & Notice Verification
    // -------------------------------------------------------------
    echo "\n--- Test 1: Bank Reconciliation Retirement Contract ---\n";
    $reportT1 = FeeService::getPaymentReport($conn, $t1Id, $s1Id, 'custom', '2026-09-01', '2026-09-30');
    $recon = $reportT1['bank_reconciliation'] ?? null;
    test_assert($recon !== null, "bank_reconciliation key missing");
    test_assert(!empty($recon['is_retired']), "Expected is_retired flag to be true");
    test_assert($recon['total_rows'] === 0 && count($recon['rows']) === 0, "Expected empty rows");

    // View partial check: ensure retired notice is present and upload prompt removed
    $viewContent = file_get_contents(__DIR__ . '/../student_management/views/fee_reports/reconciliation_tab.php');
    test_assert(stripos($viewContent, 'Bank Reconciliation (Retired / Historical Reference)') !== false, "Expected retired title in view");
    test_assert(stripos($viewContent, 'Automated Statement Scroll Reconciliation Retired') !== false, "Expected retired notice in view");
    test_assert(stripos($viewContent, 'upload a bank statement scroll') === false, "View should not urge users to upload bank scrolls");
    test_assert(strpos($viewContent, 'id="bankScrollTable"') !== false, "Preserve table DOM ID for compatibility");
    recordPass("Bank reconciliation report returns retired contract and view contains explicit non-misleading notice");

    // -------------------------------------------------------------
    // TEST 2: Explicit Date Semantics in View Partials
    // -------------------------------------------------------------
    echo "\n--- Test 2: Explicit Date Semantics Badges ---\n";
    $payView = file_get_contents(__DIR__ . '/../student_management/views/fee_reports/payments_table.php');
    test_assert(stripos($payView, 'Date Basis: Payment Captured Date (<code>p.payment_date</code>)') !== false, "Payments table missing date basis badge");

    $headsView = file_get_contents(__DIR__ . '/../student_management/views/fee_reports/fee_heads_tab.php');
    test_assert(stripos($headsView, 'Date Basis: Invoice Issue Date (<code>i.created_at</code>)') !== false, "Fee heads tab missing date basis badge");
    test_assert(stripos($headsView, 'Stored Itemized Head') !== false, "Fee heads tab missing Stored Itemized Head badge");
    test_assert(stripos($headsView, 'Approximate (Legacy Title Fallback)') !== false, "Fee heads tab missing Legacy Title Fallback badge");

    $defView = file_get_contents(__DIR__ . '/../student_management/views/fee_reports/defaulters_table.php');
    test_assert(stripos($defView, 'Date Basis: Current Outstanding Session Balance as of today') !== false, "Defaulters table missing date basis explanation");
    recordPass("All fee report views explicitly disclose exact date semantics and basis metadata");

    // -------------------------------------------------------------
    // TEST 3: Stored Item-Level Allocation vs Legacy Title Rollup
    // -------------------------------------------------------------
    echo "\n--- Test 3: Stored Item-Level Fee Head Allocation ---\n";
    // 1. Create an Itemized Invoice with 2 items
    // Tuition: 3000.00, Lab: 1000.00 -> Total 4000.00
    $invStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, created_at) VALUES (?, ?, ?, 'Multi-Item Invoice', '2026-09-20', 4000.00, 2000.00, 'partial', '2026-09-05 10:00:00')");
    $invStmt->bind_param('iii', $t1Id, $s1Id, $stud1Id);
    $invStmt->execute();
    $inv1Id = (int)$conn->insert_id;
    $invoiceIds[] = $inv1Id;
    $invStmt->close();

    // Item 1: Tuition Fee - amount 3000.00, paid_amount 2000.00, discount 0.00
    $it1Stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'Tuition Fee - Itemized', 'tuition_academic', 3000.00, 0.00, 2000.00, 1)");
    $it1Stmt->bind_param('ii', $t1Id, $inv1Id);
    $it1Stmt->execute();
    $it1Stmt->close();

    // Item 2: Lab Fee - amount 1000.00, paid_amount 0.00, discount 0.00
    $it2Stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'Computer Lab - Itemized', 'other_auxiliary', 1000.00, 0.00, 0.00, 2)");
    $it2Stmt->bind_param('ii', $t1Id, $inv1Id);
    $it2Stmt->execute();
    $it2Stmt->close();

    // 2. Create a Legacy Non-Itemized Invoice
    // Title: "Annual Sports Fee", Total: 500.00, Paid: 500.00
    $invStmt2 = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, created_at) VALUES (?, ?, ?, 'Annual Sports Fee - Legacy', '2026-09-20', 500.00, 500.00, 'paid', '2026-09-05 11:00:00')");
    $invStmt2->bind_param('iii', $t1Id, $s1Id, $stud1Id);
    $invStmt2->execute();
    $inv2Id = (int)$conn->insert_id;
    $invoiceIds[] = $inv2Id;
    $invStmt2->close();

    // Run getPaymentReport
    $repRollup = FeeService::getPaymentReport($conn, $t1Id, $s1Id, 'custom', '2026-09-01', '2026-09-30');
    $headTitles = $repRollup['invoice_titles'] ?? [];

    $tuitionHead = null;
    $labHead = null;
    $sportsHead = null;

    foreach ($headTitles as $h) {
        if ($h['title'] === 'Tuition Fee - Itemized') $tuitionHead = $h;
        if ($h['title'] === 'Computer Lab - Itemized') $labHead = $h;
        if ($h['title'] === 'Annual Sports Fee - Legacy') $sportsHead = $h;
    }

    test_assert($tuitionHead !== null, "Tuition Head missing from fee heads report");
    test_assert($labHead !== null, "Lab Head missing from fee heads report");
    test_assert($sportsHead !== null, "Sports Head missing from fee heads report");

    // Check item-level exact paid amounts:
    // If proportional split was used, Tuition would be 3000/4000 * 2000 = 1500.00 and Lab 500.00
    // With true item-level allocation, Tuition is exactly 2000.00 and Lab is 0.00!
    test_assert(abs((float)$tuitionHead['total_paid'] - 2000.00) < 0.01, "Expected Tuition total_paid = 2000.00, got {$tuitionHead['total_paid']}");
    test_assert(abs((float)$labHead['total_paid'] - 0.00) < 0.01, "Expected Lab total_paid = 0.00, got {$labHead['total_paid']}");
    test_assert($tuitionHead['is_itemized'] === true, "Tuition head should have is_itemized = true");
    test_assert($sportsHead['is_itemized'] === false, "Sports head should have is_itemized = false (legacy title fallback)");

    recordPass("True item-level stored payments (2000.00 & 0.00) correctly preserved over proportional recalculation");

    // Attach authoritative year/installment metadata to the itemized invoice.
    $planStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, session_id, is_active) VALUES (?, ?, 'custom', 4000.00, ?, 1)");
    $planName = "{$prefix}Installment_Plan";
    $planStmt->bind_param('isi', $t1Id, $planName, $s1Id);
    $planStmt->execute();
    $planId = (int)$planStmt->insert_id;
    $planIds[] = $planId;
    $planStmt->close();

    $planItemStmt = $conn->prepare('INSERT INTO fee_plan_items (plan_id, label, amount, installment_no, academic_year_no, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
    $tuitionLabel = 'Tuition Fee - Itemized';
    $tuitionAmount = 3000.00;
    $tuitionInstallment = 1;
    $tuitionYear = 1;
    $tuitionSort = 1;
    $planItemStmt->bind_param('isdiii', $planId, $tuitionLabel, $tuitionAmount, $tuitionInstallment, $tuitionYear, $tuitionSort);
    $planItemStmt->execute();
    $tuitionPlanItemId = (int)$planItemStmt->insert_id;
    $labLabel = 'Computer Lab - Itemized';
    $labAmount = 1000.00;
    $labInstallment = 4;
    $labYear = 2;
    $labSort = 2;
    $planItemStmt->bind_param('isdiii', $planId, $labLabel, $labAmount, $labInstallment, $labYear, $labSort);
    $planItemStmt->execute();
    $labPlanItemId = (int)$planItemStmt->insert_id;
    $planItemStmt->close();

    $invoicePlanUpdate = $conn->prepare('UPDATE fee_invoices SET fee_plan_id = ? WHERE id = ? AND institution_id = ?');
    $invoicePlanUpdate->bind_param('iii', $planId, $inv1Id, $t1Id);
    $invoicePlanUpdate->execute();
    $invoicePlanUpdate->close();
    $invoiceItemPlanUpdate = $conn->prepare('UPDATE fee_invoice_items SET fee_plan_item_id = ? WHERE invoice_id = ? AND institution_id = ? AND fee_head_title = ?');
    $invoiceItemPlanUpdate->bind_param('iiis', $tuitionPlanItemId, $inv1Id, $t1Id, $tuitionLabel);
    $invoiceItemPlanUpdate->execute();
    $invoiceItemPlanUpdate->bind_param('iiis', $labPlanItemId, $inv1Id, $t1Id, $labLabel);
    $invoiceItemPlanUpdate->execute();
    $invoiceItemPlanUpdate->close();

    $legacyTitle = 'Annual Sports Fee - Legacy (Inst 2/3)';
    $legacyTitleUpdate = $conn->prepare('UPDATE fee_invoices SET title = ? WHERE id = ? AND institution_id = ?');
    $legacyTitleUpdate->bind_param('sii', $legacyTitle, $inv2Id, $t1Id);
    $legacyTitleUpdate->execute();
    $legacyTitleUpdate->close();

    // -------------------------------------------------------------
    // TEST 4: Daily Cash Collection Register & Audit Report
    // -------------------------------------------------------------
    echo "\n--- Test 4: Daily Cash Collection Register & Multi-Tenant Audit ---\n";
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');

    // Payment 1 in Tenant 1: Cash, Rs. 1500.00, Recorded by Cashier 1
    $pStmt1 = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, recorded_by, status, created_at) VALUES (?, ?, ?, ?, 1500.00, 'cash', 'CASH_001', ?, ?, 'captured', NOW())");
    $pStmt1->bind_param('iiiisi', $t1Id, $s1Id, $inv1Id, $stud1Id, $today, $u1Id);
    $pStmt1->execute();
    $paymentIds[] = (int)$conn->insert_id;
    $pStmt1->close();

    // Payment 2 in Tenant 1: Bank Transfer, Rs. 500.00, Recorded by Cashier 1
    $pStmt2 = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, recorded_by, status, created_at) VALUES (?, ?, ?, ?, 500.00, 'bank_transfer', 'BANK_REF_99', ?, ?, 'captured', NOW())");
    $pStmt2->bind_param('iiiisi', $t1Id, $s1Id, $inv1Id, $stud1Id, $today, $u1Id);
    $pStmt2->execute();
    $paymentIds[] = (int)$conn->insert_id;
    $pStmt2->close();

    // Payment 3 in Tenant 2: Cash, Rs. 999.00, Recorded by Cashier 2
    $invT2Stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, created_at) VALUES (?, ?, ?, 'T2 Invoice (Inst 1/2)', '2026-09-20', 999.00, 999.00, 'paid', '2026-09-05 12:00:00')");
    $invT2Stmt->bind_param('iii', $t2Id, $s2Id, $stud2Id);
    $invT2Stmt->execute();
    $invT2Id = (int)$conn->insert_id;
    $invoiceIds[] = $invT2Id;
    $invT2Stmt->close();

    $pStmt3 = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, recorded_by, status, created_at) VALUES (?, ?, ?, ?, 999.00, 'cash', 'T2_CASH_01', ?, ?, 'captured', NOW())");
    $pStmt3->bind_param('iiiisi', $t2Id, $s2Id, $invT2Id, $stud2Id, $today, $u2Id);
    $pStmt3->execute();
    $paymentIds[] = (int)$conn->insert_id;
    $pStmt3->close();

    // Query Daily Cash Register for Tenant 1
    $dailyT1 = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, ['date' => $today]);

    test_assert($dailyT1['transaction_count'] === 2, "Expected 2 transactions for Tenant 1, got {$dailyT1['transaction_count']}");
    test_assert(abs((float)$dailyT1['total_collected'] - 2000.00) < 0.01, "Expected 2000.00 total for Tenant 1, got {$dailyT1['total_collected']}");
    test_assert(abs((float)$dailyT1['cash_total'] - 1500.00) < 0.01, "Expected 1500.00 cash for Tenant 1");
    test_assert(abs((float)$dailyT1['bank_total'] - 500.00) < 0.01, "Expected 500.00 bank for Tenant 1");
    test_assert($dailyT1['unique_students'] === 1, "Expected 1 unique student in Tenant 1");

    // Verify Cashier Audit information
    test_assert(!empty($dailyT1['cashier_breakdown']), "Cashier breakdown should not be empty");
    $cBreakdown = $dailyT1['cashier_breakdown'][0];
    test_assert($cBreakdown['cashier_id'] === $u1Id, "Expected cashier_id to match User 1");
    test_assert(stripos($cBreakdown['cashier_name'], "Cashier_1") !== false, "Expected cashier_name to contain Cashier_1");
    test_assert(abs((float)$cBreakdown['total_amount'] - 2000.00) < 0.01, "Cashier 1 subtotal should be 2000.00");

    // Filter Test: Cash only filter
    $dailyCashOnly = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, ['date' => $today, 'payment_method' => 'cash']);
    test_assert($dailyCashOnly['transaction_count'] === 1, "Expected 1 cash transaction");
    test_assert(abs((float)$dailyCashOnly['total_collected'] - 1500.00) < 0.01, "Expected 1500.00 total for cash filter");

    // Multi-Tenant Isolation Test: Tenant 2 should only see its 999.00 payment
    $dailyT2 = FeeService::getDailyCashCollectionReport($conn, $t2Id, $s2Id, ['date' => $today]);
    test_assert($dailyT2['transaction_count'] === 1, "Tenant 2 should have exactly 1 transaction");
    test_assert(abs((float)$dailyT2['total_collected'] - 999.00) < 0.01, "Tenant 2 should have 999.00 total");
    test_assert($dailyT2['rows'][0]['cashier_id'] === $u2Id, "Tenant 2 payment must belong to Cashier 2");

    recordPass("Daily cash register totals, method filtering, cashier audit, and multi-tenant isolation verified");

    // -------------------------------------------------------------
    // TEST 5: Daily Cash Tab Navigation & CSV 12-Column Parity
    // -------------------------------------------------------------
    echo "\n--- Test 5: Daily Cash Tab Navigation & CSV Column Parity ---\n";
    // Test legacy tab parameter URL resolution contracts
    test_assert(FeeReportService::resolveReportSlug(null, 'daily_cash') === 'daily-cash', "Legacy tab=daily_cash must resolve to canonical daily-cash");
    test_assert(FeeReportService::resolveReportSlug(null, 'daily-cash') === 'daily-cash', "tab=daily-cash must resolve to canonical daily-cash");
    test_assert(FeeReportService::resolveReportSlug('daily-cash') === 'daily-cash', "report=daily-cash must resolve to canonical daily-cash");

    // Check dynamic currency usage in daily_cash_tab.php
    $dailyTabContent = file_get_contents(__DIR__ . '/../student_management/views/fee_reports/daily_cash_tab.php');
    test_assert(strpos($dailyTabContent, '$currSymbol') !== false, "Daily cash tab must use dynamic currency symbol");
    test_assert(strpos($dailyTabContent, '$currCode') !== false, "Daily cash tab must use dynamic currency code");
    test_assert(strpos($dailyTabContent, 'id="dailyCashResetBtn"') !== false, "Daily cash reset button must have ID dailyCashResetBtn");

    // Check fee_reports.js handles unloaded tab click and form submit
    $jsContent = file_get_contents(__DIR__ . '/../student_management/assets/js/fee_reports.js');
    test_assert(strpos($jsContent, 'tab-daily-cash-btn') !== false, "fee_reports.js must handle tab-daily-cash-btn");
    test_assert(strpos($jsContent, '.fee-report-filter-form[data-ajax-self="1"]') !== false, "fee_reports.js must handle report filter forms");
    test_assert(strpos($jsContent, 'dailyCashTable') !== false, "fee_reports.js must initialize dailyCashTable");
    test_assert(strpos($jsContent, "tabKey === 'daily-cash'") !== false, "fee_reports.js must preserve the canonical daily_cash tab key");

    // Subprocess CSV export validation for 12-column shape and summary block
    $tmpScript = __DIR__ . '/tmp_csv_runner_' . bin2hex(random_bytes(4)) . '.php';
    $runnerCode = "<?php\n"
        . "require_once " . var_export(__DIR__ . '/../connection/db_config.php', true) . ";\n"
        . "require_once " . var_export(__DIR__ . '/../includes/FeeService.php', true) . ";\n"
        . "FeeService::exportDailyCashCollectionCsv(\$conn, {$t1Id}, {$s1Id}, ['date' => '{$today}']);\n";
    file_put_contents($tmpScript, $runnerCode);

    try {
        $csvOutput = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpScript));
    } finally {
        if (file_exists($tmpScript)) {
            @unlink($tmpScript);
        }
    }
    test_assert(!empty($csvOutput), "CSV output should not be empty");

    $csvLines = array_values(array_filter(array_map('trim', explode("\n", $csvOutput))));
    $parsedCsv = array_map('str_getcsv', $csvLines);
    test_assert(count($parsedCsv) >= 3, "CSV should contain header, data rows, and summary block");

    // Verify Header has exactly 14 columns
    $headerCols = count($parsedCsv[0]);
    test_assert($headerCols === 14, "Expected exactly 14 header columns, got {$headerCols}");

    // Verify data rows have 14 columns
    $dataRowCols = count($parsedCsv[1]);
    test_assert($dataRowCols === 14, "Expected exactly 14 data row columns, got {$dataRowCols}");

    // Verify summary rows have exactly 14 columns
    $summaryRow1 = end($parsedCsv);
    $summaryRowCols = count($summaryRow1);
    test_assert($summaryRowCols === 14, "Expected summary row to have exactly 14 columns, got {$summaryRowCols}");

    recordPass("Daily cash tab navigation contracts, dynamic currency tokens, and exact 14-column CSV shape verified");

    // -------------------------------------------------------------
    // TEST 6: Challan Register Service & Tenant Isolation
    // -------------------------------------------------------------
    echo "\n--- Test 6: Challan Register Service & Multi-Tenant Isolation ---\n";
    $pattern = '{YEAR_4} - {SEQ_PAD6}';
    $patternStmt = $conn->prepare('UPDATE institutions SET challan_serial_pattern = ? WHERE id = ?');
    $patternStmt->bind_param('si', $pattern, $t1Id);
    $patternStmt->execute();
    $patternStmt->close();

    $token1 = str_repeat('a', 64);
    $token2 = str_repeat('c', 64);
    $tokenT2 = str_repeat('b', 64);
    $challanUpdate = $conn->prepare('UPDATE fee_invoices SET consumer_number = ?, challan_sequence_no = ?, token = ? WHERE id = ? AND institution_id = ?');
    $consumer1 = 'DEV-CHALLAN-001';
    $seq1 = 42;
    $challanUpdate->bind_param('sisii', $consumer1, $seq1, $token1, $inv1Id, $t1Id);
    $challanUpdate->execute();
    $consumer2 = 'DEV-CHALLAN-002';
    $seq2 = 43;
    $challanUpdate->bind_param('sisii', $consumer2, $seq2, $token2, $inv2Id, $t1Id);
    $challanUpdate->execute();
    $consumerT2 = 'DEV-CHALLAN-T2';
    $seqT2 = 99;
    $challanUpdate->bind_param('sisii', $consumerT2, $seqT2, $tokenT2, $invT2Id, $t2Id);
    $challanUpdate->execute();
    $challanUpdate->close();

    $challansT1 = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, [
        'start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'status' => 'all',
    ]);
    test_assert($challansT1['total_challans'] === 2, "Tenant 1 should have exactly 2 challans");
    test_assert(abs($challansT1['issued_value'] - 4500.00) < 0.01, "Tenant 1 issued value should be 4500.00");
    test_assert(abs($challansT1['paid_value'] - 2500.00) < 0.01, "Tenant 1 paid value should be 2500.00");
    test_assert(abs($challansT1['outstanding_value'] - 2000.00) < 0.01, "Tenant 1 outstanding value should be 2000.00");

    $selectedMonths = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, [
        'start_date' => '2026-10-01', 'end_date' => '2026-10-31',
        'months' => ['2026-09', '2026-11', '2026-09'],
    ]);
    test_assert($selectedMonths['filters']['months'] === ['2026-09', '2026-11'], "Issue months should be validated and deduplicated");
    test_assert($selectedMonths['total_challans'] === 2, "Selected issue months should override the date range");
    test_assert(count($selectedMonths['monthly_summary']) === 1 && $selectedMonths['monthly_summary'][0]['issue_month'] === '2026-09', "Monthly summary should group only matching invoices");
    test_assert(abs((float)$selectedMonths['monthly_summary'][0]['paid_value'] - 2500.00) < 0.01, "Monthly summary should include current payments against selected invoices");

    $challanByConsumer = [];
    foreach ($challansT1['rows'] as $challanRow) {
        $challanByConsumer[$challanRow['consumer_number']] = $challanRow;
    }
    test_assert(($challanByConsumer[$consumer1]['challan_number'] ?? '') === '2026 - 000042', "Configured challan serial pattern was not preserved");
    test_assert(($challanByConsumer[$consumer1]['item_count'] ?? 0) === 2, "Itemized challan should expose two fee heads");
    test_assert(str_contains((string)($challanByConsumer[$consumer1]['fee_heads'] ?? ''), 'Tuition Fee - Itemized'), "Itemized challan fee heads missing");

    $paidChallans = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, [
        'start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'status' => 'paid',
    ]);
    test_assert($paidChallans['total_challans'] === 1 && $paidChallans['rows'][0]['consumer_number'] === $consumer2, "Paid status filter returned the wrong challan");

    $searchedChallans = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, [
        'start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'search' => '2026 - 000042',
    ]);
    test_assert($searchedChallans['total_challans'] === 1 && ($searchedChallans['rows'][0]['consumer_number'] ?? '') === $consumer1, "Displayed challan-number search returned: " . json_encode($searchedChallans));

    $challansT2 = FeeService::getChallanRegisterReport($conn, $t2Id, $s2Id, [
        'start_date' => '2026-09-01', 'end_date' => '2026-09-30',
    ]);
    test_assert($challansT2['total_challans'] === 1 && $challansT2['rows'][0]['consumer_number'] === $consumerT2, "Challan register leaked data across tenants");
    $formVoucherStmt = $conn->prepare("INSERT INTO admission_form_vouchers (institution_id, session_id, student_id, voucher_no, token, candidate_name, amount, paid_amount, status, issue_date, due_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, '2026-09-15', '2026-09-20')");
    foreach ([[$t1Id, $s1Id, $stud1Id, 'DEV_TEST_FORM_1', 1000.00, 1000.00, 'paid'], [$t2Id, $s2Id, $stud2Id, 'DEV_TEST_FORM_2', 500.00, 0.00, 'unpaid']] as $fixture) {
        [$voucherInstitution, $voucherSession, $voucherStudent, $voucherNumber, $voucherAmount, $voucherPaid, $voucherStatus] = $fixture;
        $voucherNumber .= '_' . $suffix;
        $voucherToken = bin2hex(random_bytes(32));
        $voucherName = $prefix . 'Candidate';
        $formVoucherStmt->bind_param('iiisssdds', $voucherInstitution, $voucherSession, $voucherStudent, $voucherNumber, $voucherToken, $voucherName, $voucherAmount, $voucherPaid, $voucherStatus);
        test_assert($formVoucherStmt->execute(), 'Could not create admission form voucher fixture');
        $admissionVoucherIds[] = (int)$formVoucherStmt->insert_id;
    }
    $formVoucherStmt->close();
    $sourceFilters = ['start_date' => '2026-09-01', 'end_date' => '2026-09-30'];
    $allSources = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, $sourceFilters);
    $raisedOnly = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, $sourceFilters + ['source' => 'invoices']);
    $admissionsOnly = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, $sourceFilters + ['source' => 'admissions']);
    test_assert($allSources['total_challans'] === 3 && abs($allSources['paid_value'] - 3500.00) < 0.01, 'All sources must combine invoices and admission form vouchers');
    test_assert($raisedOnly['total_challans'] === 2 && $raisedOnly['filters']['source'] === 'invoices', 'Raised invoices filter must exclude admission form vouchers');
    test_assert($admissionsOnly['total_challans'] === 1 && $admissionsOnly['rows'][0]['source_type'] === 'admission_form', 'Admissions filter must include admission form vouchers');
    $pagedCharges = [];
    foreach ([1, 2, 3] as $pageNumber) {
        $pageResult = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, $sourceFilters + ['page_size' => 1, 'page' => $pageNumber]);
        test_assert($pageResult['total_challans'] === 3 && $pageResult['total_pages'] === 3 && count($pageResult['rows']) === 1, 'Page size must not change report totals');
        $pagedCharges[] = $pageResult['rows'][0]['source_type'] . ':' . $pageResult['rows'][0]['invoice_id'];
    }
    test_assert(count(array_unique($pagedCharges)) === 3, 'Each report page must show a distinct charge');
    test_assert(FeeService::getChallanRegisterReport($conn, $t2Id, $s2Id, $sourceFilters + ['source' => 'admissions'])['total_challans'] === 1, 'Admission voucher sources must remain tenant scoped');
    $admissionPlanStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, session_id, is_active) VALUES (?, ?, 'admission', 500.00, ?, 1)");
    $admissionPlanName = $prefix . 'Admission_Plan';
    $admissionPlanStmt->bind_param('isi', $t1Id, $admissionPlanName, $s1Id);
    test_assert($admissionPlanStmt->execute(), 'Could not create admission fee plan fixture');
    $admissionPlanId = (int)$admissionPlanStmt->insert_id;
    $planIds[] = $admissionPlanId;
    $admissionPlanStmt->close();
    $linkAdmissionStmt = $conn->prepare('UPDATE fee_invoices SET fee_plan_id = ? WHERE id = ? AND institution_id = ?');
    $linkAdmissionStmt->bind_param('iii', $admissionPlanId, $inv2Id, $t1Id);
    test_assert($linkAdmissionStmt->execute(), 'Could not link admission fee invoice fixture');
    $admissionsWithInvoice = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, $sourceFilters + ['source' => 'admissions']);
    test_assert($admissionsWithInvoice['total_challans'] === 2 && abs($admissionsWithInvoice['issued_value'] - 1500.00) < 0.01, 'Admissions must include both form vouchers and academic admission fee invoices');
    $raisedWithoutAdmission = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, $sourceFilters + ['source' => 'invoices']);
    test_assert($raisedWithoutAdmission['total_challans'] === 1 && $raisedWithoutAdmission['rows'][0]['consumer_number'] === $consumer1, 'Raised invoices must exclude academic admission fee invoices');
    $linkAdmissionStmt->close();
    $restoreInvoicePlan = $conn->prepare('UPDATE fee_invoices SET fee_plan_id = NULL WHERE id = ? AND institution_id = ?');
    $restoreInvoicePlan->bind_param('ii', $inv2Id, $t1Id);
    test_assert($restoreInvoicePlan->execute(), 'Could not restore report invoice fixture');
    $restoreInvoicePlan->close();
    recordPass("Challan serial formatting, lifecycle filters, fee heads, totals, and tenant isolation verified");

    // -------------------------------------------------------------
    // TEST 7: Challan Register UI & CSV Contract
    // -------------------------------------------------------------
    echo "\n--- Test 7: Challan Register UI & CSV Contract ---\n";
    $controllerContent = file_get_contents(__DIR__ . '/../student_management/fee_reports.php');
    $layoutContent = file_get_contents(__DIR__ . '/../student_management/views/fees/fee_reports_layout.php');
    $challanView = file_get_contents(__DIR__ . '/../student_management/views/fee_reports/challan_register_tab.php');
    test_assert(strpos($controllerContent, "'challans'") !== false, "Controller must allow the challans tab");
    test_assert(strpos($controllerContent, 'export_challan_register_csv') !== false, "Controller must expose the challan CSV export");
    test_assert(FeeReportService::resolveReportSlug(null, 'challans') === 'challan-register', "Legacy tab=challans must resolve to canonical challan-register");
    test_assert(strpos($challanView, 'id="challanRegisterFilterForm"') !== false, "Challan register filter form missing");
    test_assert(strpos($challanView, 'name="challan_source"') !== false, "Challan register source filter missing");
    test_assert(strpos($challanView, "'challan_page'") !== false, "Challan register page links must preserve filters");
    test_assert(strpos($challanView, 'id="challanRegisterTable"') !== false, "Challan register table missing");
    test_assert(strpos($jsContent, '#tab-challans-btn') !== false, "JavaScript must handle the lazy challan tab");

    $tmpChallanCsv = __DIR__ . '/tmp_challan_csv_' . bin2hex(random_bytes(4)) . '.php';
    $challanRunner = "<?php\n"
        . "require_once " . var_export(__DIR__ . '/../connection/db_config.php', true) . ";\n"
        . "require_once " . var_export(__DIR__ . '/../includes/FeeService.php', true) . ";\n"
        . "define('INST_CURRENCY_CODE', 'PKR');\n"
        . "FeeService::exportChallanRegisterCsv(\$conn, {$t1Id}, {$s1Id}, ['start_date' => '2026-09-01', 'end_date' => '2026-09-30']);\n";
    file_put_contents($tmpChallanCsv, $challanRunner);
    try {
        $challanCsvOutput = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpChallanCsv));
    } finally {
        if (file_exists($tmpChallanCsv)) @unlink($tmpChallanCsv);
    }
    $challanCsvLines = array_values(array_filter(array_map('trim', explode("\n", (string)$challanCsvOutput))));
    $challanCsv = array_map('str_getcsv', $challanCsvLines);
    test_assert(count($challanCsv) >= 4, "Challan CSV must contain headers, rows, and summary");
    test_assert(count($challanCsv[0]) === 18, "Challan CSV header must contain exactly 18 columns");
    test_assert(count($challanCsv[1]) === 18, "Challan CSV data rows must contain exactly 18 columns");
    $challanCsvSummary = array_values(array_filter($challanCsv, static fn($csvRow) => ($csvRow[0] ?? '') === 'SUMMARY'));
    test_assert(isset($challanCsvSummary[0]) && count($challanCsvSummary[0]) === 18, "Challan CSV summary must contain exactly 18 columns");
    recordPass("Challan register lazy navigation, filters, table, export route, and 18-column CSV verified");

    // -------------------------------------------------------------
    // TEST 8: Student Installment Balance Service & Tenant Isolation
    // -------------------------------------------------------------
    echo "\n--- Test 8: Student Installment Balance Service & Tenant Isolation ---\n";
    $legacyHashT1 = hash('sha256', $prefix . 'legacy-t1');
    $legacyHashT2 = hash('sha256', $prefix . 'legacy-t2');
    $legacyRollT1 = 'ROLL-01';
    $legacyRollT2 = 'ROLL-02';
    $legacyYearInsert = $conn->prepare('INSERT INTO fee_legacy_year_balances (institution_id, student_id, source_hash, source_record_index, legacy_roll_no, academic_year_no, annual_ceiling, recorded_paid, retained_credit, balance_amount) VALUES (?, ?, ?, 0, ?, 1, ?, ?, ?, ?)');
    $legacyCeiling = 5000.00; $legacyRecorded = 3000.00; $legacyRetained = 500.00; $legacyBalance = 1500.00;
    $legacyYearInsert->bind_param('iissdddd', $t1Id, $stud1Id, $legacyHashT1, $legacyRollT1, $legacyCeiling, $legacyRecorded, $legacyRetained, $legacyBalance);
    $legacyYearInsert->execute();
    $tenantTwoCeiling = 9999.00; $tenantTwoRecorded = 0.00; $tenantTwoRetained = 0.00; $tenantTwoBalance = 9999.00;
    $legacyYearInsert->bind_param('iissdddd', $t2Id, $stud2Id, $legacyHashT2, $legacyRollT2, $tenantTwoCeiling, $tenantTwoRecorded, $tenantTwoRetained, $tenantTwoBalance);
    $legacyYearInsert->execute();
    $legacyYearInsert->close();
    $legacySlotInsert = $conn->prepare('INSERT INTO fee_legacy_installments (institution_id, student_id, source_hash, source_record_index, legacy_roll_no, installment_no, academic_year_no, legacy_date, challan_number, paid_flag, paid_amount, payment_date, payment_time, cashier_code) VALUES (?, ?, ?, 0, ?, 1, 1, ?, ?, 1, ?, ?, ?, ?)');
    $legacyDate = '2026-08-01'; $legacyChallan = 'LEG-001'; $legacySlotAmount = 3000.00; $legacyPaymentDate = '2026-08-02'; $legacyPaymentTime = '09:30'; $legacyCashier = 'FOXUSER';
    $legacySlotInsert->bind_param('iissssdsss', $t1Id, $stud1Id, $legacyHashT1, $legacyRollT1, $legacyDate, $legacyChallan, $legacySlotAmount, $legacyPaymentDate, $legacyPaymentTime, $legacyCashier);
    $legacySlotInsert->execute();
    $legacySlotInsert->close();
    $installmentsT1 = FeeService::getStudentInstallmentBalanceReport($conn, $t1Id, $s1Id);
    test_assert($installmentsT1['total_installments'] === 3, "Tenant 1 should have two configured rows and one split-title fallback: " . json_encode($installmentsT1));
    test_assert($installmentsT1['unique_students'] === 1, "Tenant 1 should contain one installment student");
    test_assert(abs($installmentsT1['gross_amount'] - 4500.00) < 0.01, "Tenant 1 installment gross should be 4500.00");
    test_assert(abs($installmentsT1['paid_amount'] - 2500.00) < 0.01, "Tenant 1 installment paid should be 2500.00");
    test_assert(abs($installmentsT1['outstanding_amount'] - 2000.00) < 0.01, "Tenant 1 installment outstanding should be 2000.00");
    test_assert($installmentsT1['unmapped_invoice_count'] === 0, "All Tenant 1 fixtures should be mapped");
    test_assert(count($installmentsT1['legacy_year_rows']) === 1, "Tenant 1 should see one FoxPro annual balance snapshot");
    test_assert(abs($installmentsT1['legacy_year_rows'][0]['balance_amount'] - 1500.00) < 0.01, "FoxPro annual balance should preserve ceiling - recorded - retained");
    test_assert(abs($installmentsT1['legacy_retained_total'] - 500.00) < 0.01, "FoxPro retained credit total should be preserved separately");
    test_assert(count($installmentsT1['legacy_installment_rows']) === 1 && $installmentsT1['legacy_installment_rows'][0]['cashier_code'] === 'FOXUSER', "FoxPro installment audit fields should be exposed");

    $yearTwo = FeeService::getStudentInstallmentBalanceReport($conn, $t1Id, $s1Id, ['academic_year' => '2']);
    test_assert($yearTwo['total_installments'] === 1, "Academic Year 2 should contain one configured installment");
    test_assert((int)$yearTwo['rows'][0]['installment_no'] === 4, "Academic Year 2 should return installment 4");
    test_assert($yearTwo['rows'][0]['source'] === 'configured_schedule', "Academic-year rows must use configured schedule metadata");

    $partialOnly = FeeService::getStudentInstallmentBalanceReport($conn, $t1Id, $s1Id, ['balance_status' => 'partial']);
    test_assert($partialOnly['total_installments'] === 1 && (int)$partialOnly['rows'][0]['installment_no'] === 1, "Partial filter should return configured installment 1");
    $wrongShift = FeeService::getStudentInstallmentBalanceReport($conn, $t1Id, $s1Id, ['shift' => 'Evening']);
    test_assert($wrongShift['total_installments'] === 0, "Shift filter must exclude nonmatching Tenant 1 rows");

    $installmentsT2 = FeeService::getStudentInstallmentBalanceReport($conn, $t2Id, $s2Id);
    test_assert($installmentsT2['total_installments'] === 1, "Tenant 2 should see only its own split-title installment");
    test_assert(abs($installmentsT2['gross_amount'] - 999.00) < 0.01, "Tenant 2 installment gross should be 999.00");
    test_assert($installmentsT2['rows'][0]['student_id'] === $stud2Id, "Installment report leaked data across tenants");
    test_assert(count($installmentsT2['legacy_year_rows']) === 1 && abs($installmentsT2['legacy_year_rows'][0]['balance_amount'] - 9999.00) < 0.01, "Legacy installment snapshots must remain tenant-scoped");

    // splitInvoice() retains the original item rows; split-title detection must use the invoice header to avoid overstating that part.
    $splitTitle = 'Multi-Item Invoice (Inst 1/3)';
    $splitAmount = 1333.34;
    $splitTitleUpdate = $conn->prepare('UPDATE fee_invoices SET title = ?, total_amount = ? WHERE id = ? AND institution_id = ?');
    $splitTitleUpdate->bind_param('sdii', $splitTitle, $splitAmount, $inv1Id, $t1Id);
    $splitTitleUpdate->execute();
    $splitTitleUpdate->close();
    $splitRows = FeeService::getStudentInstallmentBalanceReport($conn, $t1Id, $s1Id, ['installment_no' => '1']);
    test_assert($splitRows['total_installments'] === 1, "Split invoice should produce one header-backed installment row");
    test_assert($splitRows['rows'][0]['source'] === 'split_title_fallback', "Split invoice must not use retained pre-split item totals");
    test_assert(abs($splitRows['rows'][0]['gross_amount'] - 1333.34) < 0.01, "Split fallback must use the invoice header amount exactly once");
    $normalTitle = 'Multi-Item Invoice';
    $normalAmount = 4000.00;
    $splitTitleRestore = $conn->prepare('UPDATE fee_invoices SET title = ?, total_amount = ? WHERE id = ? AND institution_id = ?');
    $splitTitleRestore->bind_param('sdii', $normalTitle, $normalAmount, $inv1Id, $t1Id);
    $splitTitleRestore->execute();
    $splitTitleRestore->close();
    recordPass("Configured schedule grouping, fallback labeling, filters, totals, and tenant isolation verified");

    // -------------------------------------------------------------
    // TEST 9: Student Installment Balance UI & CSV Contract
    // -------------------------------------------------------------
    echo "\n--- Test 9: Student Installment Balance UI & CSV Contract ---\n";
    $installmentView = file_get_contents(__DIR__ . '/../student_management/views/fee_reports/installment_balance_tab.php');
    test_assert(strpos($controllerContent, "'installments'") !== false, "Controller must allow the installments tab");
    test_assert(strpos($controllerContent, 'export_student_installment_balances_csv') !== false, "Controller must expose installment CSV export");
    test_assert(FeeReportService::resolveReportSlug(null, 'installments') === 'installment-balances', "Legacy tab=installments must resolve to canonical installment-balances");
    test_assert(strpos($installmentView, 'id="installmentBalanceFilterForm"') !== false, "Installment filter form missing");
    test_assert(strpos($installmentView, 'id="installmentBalanceTable"') !== false, "Installment table missing");
    test_assert(strpos($installmentView, 'Split title fallback') !== false, "Approximate fallback disclosure missing");
    test_assert(strpos($installmentView, 'id="foxproInstallmentSnapshot"') !== false, "FoxPro historical snapshot section missing");
    test_assert(strpos($installmentView, 'annual ceiling - recorded installment amounts - retained credit') !== false, "FoxPro annual balance formula disclosure missing");
    test_assert(strpos($jsContent, '#tab-installments-btn') !== false, "JavaScript must handle the lazy installment tab");

    $tmpInstallmentCsv = __DIR__ . '/tmp_installment_csv_' . bin2hex(random_bytes(4)) . '.php';
    $installmentRunner = "<?php\n"
        . "require_once " . var_export(__DIR__ . '/../connection/db_config.php', true) . ";\n"
        . "require_once " . var_export(__DIR__ . '/../includes/FeeService.php', true) . ";\n"
        . "FeeService::exportStudentInstallmentBalanceCsv(\$conn, {$t1Id}, {$s1Id});\n";
    file_put_contents($tmpInstallmentCsv, $installmentRunner);
    try {
        $installmentCsvOutput = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpInstallmentCsv));
    } finally {
        if (file_exists($tmpInstallmentCsv)) @unlink($tmpInstallmentCsv);
    }
    $installmentCsvLines = array_values(array_filter(array_map('trim', explode("\n", (string)$installmentCsvOutput))));
    $installmentCsv = array_map('str_getcsv', $installmentCsvLines);
    test_assert(count($installmentCsv) >= 5, "Installment CSV must contain headers, three rows, and summary");
    test_assert(count($installmentCsv[0]) === 18, "Installment CSV header must contain exactly 18 columns");
    test_assert(count($installmentCsv[1]) === 18, "Installment CSV data rows must contain exactly 18 columns");
    foreach ($installmentCsv as $csvRow) test_assert(count($csvRow) === 18, "Every modern and historical installment CSV row must contain exactly 18 columns");
    test_assert(strpos($installmentCsvOutput, 'FOXPRO HISTORICAL SNAPSHOT') !== false, "Installment CSV must label historical snapshot rows");
    recordPass("Installment live and FoxPro snapshot reporting, filters, tenant isolation, and 18-column CSV verified");

    // -------------------------------------------------------------
    // TEST 10: Exam Clearance Report & Policy Editor UI Contract
    // -------------------------------------------------------------
    echo "\n--- Test 10: Exam Clearance Report & Policy Editor UI Contract ---\n";
    $clearanceView = file_get_contents(__DIR__ . '/../student_management/views/fee_reports/admit_card_clearance_tab.php');
    $policyModal = file_get_contents(__DIR__ . '/../student_management/views/exam_results/policy_modal.php');
    $examJs = file_get_contents(__DIR__ . '/../student_management/assets/js/exam_results.js');
    test_assert(strpos($controllerContent, "'clearance'") !== false, "Controller must allow the clearance tab");
    test_assert(strpos($controllerContent, 'export_admit_card_clearance_csv') !== false, "Controller must expose the clearance CSV export");
    test_assert(FeeReportService::resolveReportSlug(null, 'clearance') === 'admit-card-clearance', "Legacy tab=clearance must resolve to canonical admit-card-clearance");
    test_assert(strpos($clearanceView, 'id="admitCardClearanceFilterForm"') !== false, "Clearance filter form missing");
    test_assert(strpos($clearanceView, 'id="admitCardClearanceTable"') !== false, "Clearance table missing");
    test_assert(strpos($clearanceView, 'No student is marked eligible') !== false, "Fail-closed configuration disclosure missing");
    test_assert(strpos($jsContent, '#tab-clearance-btn') !== false, "Fee Reports JavaScript must handle the lazy clearance tab");
    test_assert(strpos($policyModal, 'id="clearanceRulesContainer"') !== false, "Exam policy editor must expose clearance rule configuration");
    test_assert(strpos($examJs, 'clearance_rules: []') !== false && strpos($examJs, 'fee_plan_item_id') !== false, "Exam policy editor must submit and preserve clearance rules");
    recordPass("Exam clearance lazy navigation, fail-closed UI, filters, table, export route, and policy rule editor verified");

    // -------------------------------------------------------------
    // TEST 11: Other Fee Register Service & Tenant Isolation
    // -------------------------------------------------------------
    echo "\n--- Test 11: Other Fee Register Service & Multi-Tenant Isolation ---\n";
    $boardInvoiceStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, created_at) VALUES (?, ?, ?, 'Board Fee Invoice', '2026-09-25', 750.00, 0.00, 'unpaid', '2026-09-06 10:00:00')");
    $boardInvoiceStmt->bind_param('iii', $t1Id, $s1Id, $stud1Id);
    $boardInvoiceStmt->execute();
    $boardInvoiceId = (int)$conn->insert_id;
    $invoiceIds[] = $boardInvoiceId;
    $boardInvoiceStmt->close();
    $boardItemStmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'EXAM_REG', 'Board Examination Fee', 'sbte_board', 750.00, 0.00, 0.00, 1)");
    $boardItemStmt->bind_param('ii', $t1Id, $boardInvoiceId);
    $boardItemStmt->execute();
    $boardItemStmt->close();

    $tenant2ItemStmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'T2_AUX', 'Tenant 2 Auxiliary Fee', 'other_auxiliary', 999.00, 0.00, 999.00, 1)");
    $tenant2ItemStmt->bind_param('ii', $t2Id, $invT2Id);
    $tenant2ItemStmt->execute();
    $tenant2ItemStmt->close();

    $otherFees = FeeService::getOtherFeeReport($conn, $t1Id, $s1Id, [
        'start_date' => '2026-09-01', 'end_date' => '2026-09-30',
    ]);
    test_assert($otherFees['total_charges'] === 3, "Tenant 1 should have two auxiliary charges and one board charge");
    test_assert(abs($otherFees['gross_amount'] - 2250.00) < 0.01, "Other fee gross should be 2250.00");
    test_assert(abs($otherFees['paid_amount'] - 500.00) < 0.01, "Other fee paid amount should be 500.00");
    test_assert(abs($otherFees['outstanding_amount'] - 1750.00) < 0.01, "Other fee balance should be 1750.00");
    test_assert($otherFees['category_counts']['other_auxiliary'] === 2, "Expected two auxiliary charge rows");
    test_assert($otherFees['category_counts']['sbte_board'] === 1, "Expected one board/exam charge row");
    $otherFeeTitles = array_column($otherFees['rows'], 'fee_head_title');
    test_assert(!in_array('Tuition Fee - Itemized', $otherFeeTitles, true), "Tuition item must not leak into Other Fee Register");
    test_assert(!in_array('Tenant 2 Auxiliary Fee', $otherFeeTitles, true), "Tenant 2 charge must not leak into Tenant 1");
    $boardOnly = FeeService::getOtherFeeReport($conn, $t1Id, $s1Id, ['start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'category' => 'sbte_board']);
    test_assert($boardOnly['total_charges'] === 1 && $boardOnly['rows'][0]['fee_head_code'] === 'EXAM_REG', "Board category filter should return only the stored board charge");
    $tenant2OtherFees = FeeService::getOtherFeeReport($conn, $t2Id, $s2Id, ['start_date' => '2026-09-01', 'end_date' => '2026-09-30']);
    test_assert($tenant2OtherFees['total_charges'] === 1 && abs($tenant2OtherFees['paid_amount'] - 999.00) < 0.01, "Tenant 2 should see only its paid auxiliary charge");
    recordPass("Itemized auxiliary/board charges, legacy fallback, totals, filters, and tenant isolation verified");

    // -------------------------------------------------------------
    // TEST 12: Other Fee Register UI & CSV Contract
    // -------------------------------------------------------------
    echo "\n--- Test 12: Other Fee Register UI & CSV Contract ---\n";
    $otherFeeView = file_get_contents(__DIR__ . '/../student_management/views/fee_reports/other_fee_register_tab.php');
    $feeHeadsView = file_get_contents(__DIR__ . '/../student_management/views/fee_reports/fee_heads_tab.php');
    test_assert(strpos($controllerContent, 'export_other_fee_csv') !== false, "Controller must expose Other Fee CSV export");
    test_assert(FeeReportService::resolveReportSlug(null, 'other_fees') === 'fee-heads', "Legacy tab=other_fees must resolve to consolidated Fee Analysis");
    test_assert(strpos($feeHeadsView, "include __DIR__ . '/other_fee_register_tab.php'") !== false, "Fee Analysis must embed the Other Fee register");
    test_assert(strpos($otherFeeView, 'id="otherFeeFilterForm"') !== false, "Other Fee filter form missing");
    test_assert(strpos($otherFeeView, 'id="otherFeeRegisterTable"') !== false, "Other Fee table missing");
    test_assert(strpos($otherFeeView, 'Invoice Issue Date') !== false, "Other Fee date basis disclosure missing");
    test_assert(strpos($otherFeeView, 'Legacy title fallback') !== false, "Other Fee fallback disclosure missing");
    test_assert(strpos($jsContent, '.fee-report-filter-form[data-ajax-self="1"]') !== false, "Fee Reports JavaScript must handle embedded report filters");

    $tmpOtherFeeCsv = __DIR__ . '/tmp_other_fee_csv_' . bin2hex(random_bytes(4)) . '.php';
    $otherFeeRunner = "<?php\n"
        . "require_once " . var_export(__DIR__ . '/../connection/db_config.php', true) . ";\n"
        . "require_once " . var_export(__DIR__ . '/../includes/FeeService.php', true) . ";\n"
        . "FeeService::exportOtherFeeCsv(\$conn, {$t1Id}, {$s1Id}, ['start_date' => '2026-09-01', 'end_date' => '2026-09-30']);\n";
    file_put_contents($tmpOtherFeeCsv, $otherFeeRunner);
    try {
        $otherFeeCsvOutput = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpOtherFeeCsv));
    } finally {
        if (file_exists($tmpOtherFeeCsv)) @unlink($tmpOtherFeeCsv);
    }
    $otherFeeCsvLines = array_values(array_filter(array_map('trim', explode("\n", (string)$otherFeeCsvOutput))));
    $otherFeeCsv = array_map('str_getcsv', $otherFeeCsvLines);
    test_assert(count($otherFeeCsv) >= 5, "Other Fee CSV must contain headers, three rows, and summary");
    test_assert(count($otherFeeCsv[0]) === 18, "Other Fee CSV header must contain exactly 18 columns");
    test_assert(count($otherFeeCsv[1]) === 18, "Other Fee CSV data rows must contain exactly 18 columns");
    test_assert(count(end($otherFeeCsv)) === 18, "Other Fee CSV summary must contain exactly 18 columns");
    recordPass("Consolidated Fee Analysis navigation, disclosures, filters, table, export route, and 18-column CSV verified");

    // -------------------------------------------------------------
    // TEST 13: Report Variants & A4 Print Layout Parity (FoxPro FRX/SCX)
    // -------------------------------------------------------------
    echo "\n--- Test 13: Report Variants & A4 Print Layout Parity ---\n";

    // Create Department for Tenant 1
    $deptName = "{$prefix}Dept_Eng";
    $dStmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
    $dStmt->bind_param('is', $t1Id, $deptName);
    $dStmt->execute();
    $dept1Id = (int)$dStmt->insert_id;
    $dStmt->close();
    $deptIds[] = $dept1Id;

    // Create Technologies for Tenant 1
    $tech1Name = "{$prefix}DAE_Electrical";
    $tech2Name = "{$prefix}DAE_Civil";
    $tStmt = $conn->prepare("INSERT INTO technologies (dept_id, name) VALUES (?, ?)");
    $tStmt->bind_param('is', $dept1Id, $tech1Name);
    $tStmt->execute();
    $tech1Id = (int)$tStmt->insert_id;
    $techIds[] = $tech1Id;

    $tStmt->bind_param('is', $dept1Id, $tech2Name);
    $tStmt->execute();
    $tech2Id = (int)$tStmt->insert_id;
    $techIds[] = $tech2Id;
    $tStmt->close();

    // Create 3 Students with distinct Technology, Academic Year, and Shift
    // Student 13A: 1st Year, Morning, Tech 1 (Electrical)
    $st13Stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, shift, technology_id, status) VALUES (?, ?, 'ROLL-13A', 'Student 13A', '1st Year', 'Morning', ?, 'active')");
    $st13Stmt->bind_param('iii', $t1Id, $s1Id, $tech1Id);
    $st13Stmt->execute();
    $stud13AId = (int)$st13Stmt->insert_id;
    $studentIds[] = $stud13AId;
    $st13Stmt->close();

    // Student 13B: 2nd Year, Evening, Tech 2 (Civil)
    $st13Stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, shift, technology_id, status) VALUES (?, ?, 'ROLL-13B', 'Student 13B', '2nd Year', 'Evening', ?, 'active')");
    $st13Stmt->bind_param('iii', $t1Id, $s1Id, $tech2Id);
    $st13Stmt->execute();
    $stud13BId = (int)$st13Stmt->insert_id;
    $studentIds[] = $stud13BId;
    $st13Stmt->close();

    // Student 13C: 3rd Year, Morning, Tech 1 (Electrical)
    $st13Stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, shift, technology_id, status) VALUES (?, ?, 'ROLL-13C', 'Student 13C', '3rd Year', 'Morning', ?, 'active')");
    $st13Stmt->bind_param('iii', $t1Id, $s1Id, $tech1Id);
    $st13Stmt->execute();
    $stud13CId = (int)$st13Stmt->insert_id;
    $studentIds[] = $stud13CId;
    $st13Stmt->close();

    // Invoices and Payments for these students
    $inv13Stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, academic_year_no, consumer_number, challan_sequence_no, token, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'paid', ?, ?, ?, ?, NOW())");

    // Invoice 13A: Rs. 1200 (Tuition 1000 + SBTE Board 200), Student 13A
    $tok13A = bin2hex(random_bytes(32));
    $cn13A = 'CH-13A-01';
    $seq13A = 131;
    $title13A = '1st Year Fee Challan';
    $amt13A = 1200.00;
    $ay13A = 1;
    $inv13Stmt->bind_param('iiissddisis', $t1Id, $s1Id, $stud13AId, $title13A, $today, $amt13A, $amt13A, $ay13A, $cn13A, $seq13A, $tok13A);
    $inv13Stmt->execute();
    $inv13AId = (int)$inv13Stmt->insert_id;
    $invoiceIds[] = $inv13AId;

    // Items for Invoice 13A
    $item13Stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, 0.00, ?, ?)");
    $hCode = 'TUITION'; $hTitle = 'Tuition Fee 1st Year'; $cat = 'tuition_academic'; $iAmt = 1000.00; $ord = 1;
    $item13Stmt->bind_param('iisssddi', $t1Id, $inv13AId, $hCode, $hTitle, $cat, $iAmt, $iAmt, $ord);
    $item13Stmt->execute();

    $hCode = 'SBTE_REG'; $hTitle = 'SBTE Registration Fee'; $cat = 'sbte_board'; $iAmt = 200.00; $ord = 2;
    $item13Stmt->bind_param('iisssddi', $t1Id, $inv13AId, $hCode, $hTitle, $cat, $iAmt, $iAmt, $ord);
    $item13Stmt->execute();

    // Payment 13A: Cash, 1200.00
    $p13Stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, recorded_by, status, created_at) VALUES (?, ?, ?, ?, 1200.00, 'cash', 'CASH_13A', ?, ?, 'captured', NOW())");
    $p13Stmt->bind_param('iiiisi', $t1Id, $s1Id, $inv13AId, $stud13AId, $today, $u1Id);
    $p13Stmt->execute();
    $paymentIds[] = (int)$p13Stmt->insert_id;
    $p13Stmt->close();

    // Invoice 13B: Rs. 2200 (Tuition 2000 + Library 200), Student 13B
    $tok13B = bin2hex(random_bytes(32));
    $cn13B = 'CH-13B-02';
    $seq13B = 132;
    $title13B = '2nd Year Fee Challan';
    $amt13B = 2200.00;
    $ay13B = 2;
    $inv13Stmt->bind_param('iiissddisis', $t1Id, $s1Id, $stud13BId, $title13B, $today, $amt13B, $amt13B, $ay13B, $cn13B, $seq13B, $tok13B);
    $inv13Stmt->execute();
    $inv13BId = (int)$inv13Stmt->insert_id;
    $invoiceIds[] = $inv13BId;

    // Items for Invoice 13B
    $hCode = 'TUITION'; $hTitle = 'Tuition Fee 2nd Year'; $cat = 'tuition_academic'; $iAmt = 2000.00; $ord = 1;
    $item13Stmt->bind_param('iisssddi', $t1Id, $inv13BId, $hCode, $hTitle, $cat, $iAmt, $iAmt, $ord);
    $item13Stmt->execute();

    $hCode = 'LIB_FEE'; $hTitle = 'Library Auxiliary Fee'; $cat = 'other_auxiliary'; $iAmt = 200.00; $ord = 2;
    $item13Stmt->bind_param('iisssddi', $t1Id, $inv13BId, $hCode, $hTitle, $cat, $iAmt, $iAmt, $ord);
    $item13Stmt->execute();

    // Payment 13B: Bank Transfer, 2200.00
    $p13Stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, recorded_by, status, created_at) VALUES (?, ?, ?, ?, 2200.00, 'bank_transfer', 'BANK_13B', ?, ?, 'captured', NOW())");
    $p13Stmt->bind_param('iiiisi', $t1Id, $s1Id, $inv13BId, $stud13BId, $today, $u1Id);
    $p13Stmt->execute();
    $paymentIds[] = (int)$p13Stmt->insert_id;
    $p13Stmt->close();

    // Invoice 13C: Rs. 3000 (Tuition 3000), Student 13C
    $tok13C = bin2hex(random_bytes(32));
    $cn13C = 'CH-13C-03';
    $seq13C = 133;
    $title13C = '3rd Year Fee Challan';
    $amt13C = 3000.00;
    $ay13C = 3;
    $inv13Stmt->bind_param('iiissddisis', $t1Id, $s1Id, $stud13CId, $title13C, $today, $amt13C, $amt13C, $ay13C, $cn13C, $seq13C, $tok13C);
    $inv13Stmt->execute();
    $inv13CId = (int)$inv13Stmt->insert_id;
    $invoiceIds[] = $inv13CId;

    $hCode = 'TUITION'; $hTitle = 'Tuition Fee 3rd Year'; $cat = 'tuition_academic'; $iAmt = 3000.00; $ord = 1;
    $item13Stmt->bind_param('iisssddi', $t1Id, $inv13CId, $hCode, $hTitle, $cat, $iAmt, $iAmt, $ord);
    $item13Stmt->execute();
    $item13Stmt->close();
    $inv13Stmt->close();

    // Payment 13C: Cash, 3000.00
    $p13Stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, recorded_by, status, created_at) VALUES (?, ?, ?, ?, 3000.00, 'cash', 'CASH_13C', ?, ?, 'captured', NOW())");
    $p13Stmt->bind_param('iiiisi', $t1Id, $s1Id, $inv13CId, $stud13CId, $today, $u1Id);
    $p13Stmt->execute();
    $paymentIds[] = (int)$p13Stmt->insert_id;
    $p13Stmt->close();

    // 1. Daily Cash Collection Filter Tests
    // A. Technology filter: $tech1Id should return Student 13A & 13C (count = 2, total = 4200.00)
    $dailyTech1 = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, ['date' => $today, 'technology_id' => $tech1Id]);
    test_assert($dailyTech1['transaction_count'] === 2, "Expected 2 transactions for Tech 1, got {$dailyTech1['transaction_count']}");
    test_assert(abs((float)$dailyTech1['total_collected'] - 4200.00) < 0.01, "Expected 4200.00 collected for Tech 1, got {$dailyTech1['total_collected']}");
    $tech1Studs = array_column($dailyTech1['rows'], 'student_id');
    test_assert(in_array($stud13AId, $tech1Studs, true) && in_array($stud13CId, $tech1Studs, true), "Tech 1 should contain Student 13A and 13C");
    test_assert(!in_array($stud13BId, $tech1Studs, true), "Tech 1 must not contain Student 13B");

    // B. Shift filter: 'Evening' should return Student 13B (count = 1, total = 2200.00)
    $dailyEvening = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, ['date' => $today, 'shift' => 'Evening']);
    test_assert($dailyEvening['transaction_count'] === 1, "Expected 1 transaction for Evening shift");
    test_assert(abs((float)$dailyEvening['total_collected'] - 2200.00) < 0.01, "Expected 2200.00 collected for Evening shift");
    test_assert((int)$dailyEvening['rows'][0]['student_id'] === $stud13BId, "Evening shift transaction must belong to Student 13B");

    // C. Academic Year filters: 1, 2, 3
    $dailyYear1 = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, ['date' => $today, 'academic_year' => '1']);
    test_assert($dailyYear1['transaction_count'] === 1 && (int)$dailyYear1['rows'][0]['student_id'] === $stud13AId, "Year 1 filter should return only Student 13A");
    test_assert(abs((float)$dailyYear1['total_collected'] - 1200.00) < 0.01, "Year 1 total should be 1200.00");

    $dailyYear2 = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, ['date' => $today, 'academic_year' => '2']);
    test_assert($dailyYear2['transaction_count'] === 1 && (int)$dailyYear2['rows'][0]['student_id'] === $stud13BId, "Year 2 filter should return only Student 13B");
    test_assert(abs((float)$dailyYear2['total_collected'] - 2200.00) < 0.01, "Year 2 total should be 2200.00");

    $dailyYear3 = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, ['date' => $today, 'academic_year' => '3']);
    test_assert($dailyYear3['transaction_count'] === 1 && (int)$dailyYear3['rows'][0]['student_id'] === $stud13CId, "Year 3 filter should return only Student 13C");
    test_assert(abs((float)$dailyYear3['total_collected'] - 3000.00) < 0.01, "Year 3 total should be 3000.00");

    // D. Year Breakdown (FoxPro fee_daily_yearwise.frx Parity)
    $dailyAll = FeeService::getDailyCashCollectionReport($conn, $t1Id, $s1Id, ['date' => $today]);
    test_assert(!empty($dailyAll['year_breakdown']), "Daily cash report must contain year_breakdown");
    $ybMap = [];
    foreach ($dailyAll['year_breakdown'] as $yb) {
        $ybMap[$yb['year_label']] = $yb;
    }
    test_assert(isset($ybMap['1st Year']) && $ybMap['1st Year']['count'] >= 1, "1st Year breakdown missing or empty");
    test_assert(isset($ybMap['2nd Year']) && $ybMap['2nd Year']['count'] >= 1, "2nd Year breakdown missing or empty");
    test_assert(isset($ybMap['3rd Year']) && $ybMap['3rd Year']['count'] >= 1, "3rd Year breakdown missing or empty");
    test_assert(abs((float)$ybMap['1st Year']['cash_amount'] - 1200.00) < 0.01, "1st Year cash subtotal should match");
    test_assert(abs((float)$ybMap['2nd Year']['bank_amount'] - 2200.00) < 0.01, "2nd Year bank subtotal should match");
    test_assert(abs((float)$ybMap['3rd Year']['cash_amount'] - 3000.00) < 0.01, "3rd Year cash subtotal should match");

    // E. Available Technologies list
    $availTechIds = array_column($dailyAll['available_technologies'], 'id');
    test_assert(in_array($tech1Id, $availTechIds, true) && in_array($tech2Id, $availTechIds, true), "available_technologies must include created technologies");

    // 2. Challan Register Filter Tests
    $challansTech1 = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, ['start_date' => $today, 'end_date' => $today, 'technology_id' => $tech1Id]);
    test_assert($challansTech1['total_challans'] === 2, "Expected 2 challans for Tech 1, got {$challansTech1['total_challans']}");

    $challansEve = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, ['start_date' => $today, 'end_date' => $today, 'shift' => 'Evening']);
    test_assert($challansEve['total_challans'] === 1 && (int)$challansEve['rows'][0]['student_id'] === $stud13BId, "Expected 1 challan for Evening shift belonging to Student 13B");

    $challansYr2 = FeeService::getChallanRegisterReport($conn, $t1Id, $s1Id, ['start_date' => $today, 'end_date' => $today, 'academic_year' => '2']);
    test_assert($challansYr2['total_challans'] === 1 && (int)$challansYr2['rows'][0]['student_id'] === $stud13BId, "Expected 1 challan for Year 2 belonging to Student 13B");

    // 3. Other Fee Register Filter Tests
    $otherYr1 = FeeService::getOtherFeeReport($conn, $t1Id, $s1Id, ['start_date' => $today, 'end_date' => $today, 'academic_year' => '1']);
    $otherYr1Codes = array_column($otherYr1['rows'], 'fee_head_code');
    test_assert(in_array('SBTE_REG', $otherYr1Codes, true), "Other fee year 1 must contain SBTE_REG");
    test_assert(!in_array('LIB_FEE', $otherYr1Codes, true), "Other fee year 1 must not contain LIB_FEE from Year 2");

    $otherYr2 = FeeService::getOtherFeeReport($conn, $t1Id, $s1Id, ['start_date' => $today, 'end_date' => $today, 'academic_year' => '2']);
    $otherYr2Codes = array_column($otherYr2['rows'], 'fee_head_code');
    test_assert(in_array('LIB_FEE', $otherYr2Codes, true), "Other fee year 2 must contain LIB_FEE");
    test_assert(!in_array('SBTE_REG', $otherYr2Codes, true), "Other fee year 2 must not contain SBTE_REG from Year 1");

    // 4. Admit Card Clearance Filter Tests
    $examService = new ExamPolicyService($conn, $t1Id);
    $clearanceYr1 = $examService->getAdmitCardClearanceReport($s1Id, ['academic_year' => '1']);
    $clearanceYr1Studs = array_column($clearanceYr1['rows'], 'student_id');
    test_assert(in_array($stud13AId, $clearanceYr1Studs, true), "Clearance Year 1 must include Student 13A");
    test_assert(!in_array($stud13BId, $clearanceYr1Studs, true) && !in_array($stud13CId, $clearanceYr1Studs, true), "Clearance Year 1 must not include Year 2 or 3 students");

    $clearanceYr2 = $examService->getAdmitCardClearanceReport($s1Id, ['academic_year' => '2']);
    $clearanceYr2Studs = array_column($clearanceYr2['rows'], 'student_id');
    test_assert(in_array($stud13BId, $clearanceYr2Studs, true), "Clearance Year 2 must include Student 13B");
    test_assert(!in_array($stud13AId, $clearanceYr2Studs, true), "Clearance Year 2 must not include Student 13A");

    // 5. Print Fee Report Presentation & Security Contract
    $tmpPrintScript = __DIR__ . '/tmp_print_runner_' . bin2hex(random_bytes(4)) . '.php';

    // Subtest 5A: Unauthenticated access fail-closed
    $unauthRunner = "<?php\n"
        . "define('SUPPRESS_ERROR_HANDLER', true);\n"
        . "error_reporting(0);\n"
        . "ini_set('display_errors', '0');\n"
        . "session_start();\n"
        . "\$_SESSION = [];\n"
        . "\$_GET['type'] = 'daily_cash';\n"
        . "chdir(" . var_export(__DIR__ . '/../student_management', true) . ");\n"
        . "ob_start();\n"
        . "@include 'print_fee_report.php';\n"
        . "\$out = ob_get_clean();\n"
        . "echo \$out;\n";
    file_put_contents($tmpPrintScript, $unauthRunner);
    try {
        $unauthOutput = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpPrintScript));
    } finally {
        if (file_exists($tmpPrintScript)) @unlink($tmpPrintScript);
    }
    test_assert(strpos($unauthOutput, 'DAILY CASH COLLECTION REGISTER') === false, "Unauthenticated request must not render report container");

    // Subtest 5B: Unauthorized role (student) fail-closed
    $unauthRoleRunner = "<?php\n"
        . "define('SUPPRESS_ERROR_HANDLER', true);\n"
        . "error_reporting(0);\n"
        . "ini_set('display_errors', '0');\n"
        . "session_start();\n"
        . "\$_SESSION['user_id'] = {$stud13AId};\n"
        . "\$_SESSION['institution_id'] = {$t1Id};\n"
        . "\$_SESSION['role'] = 'student';\n"
        . "\$_SESSION['license_v_session_expires'] = time() + 3600;\n"
        . "\$_GET['type'] = 'daily_cash';\n"
        . "chdir(" . var_export(__DIR__ . '/../student_management', true) . ");\n"
        . "ob_start();\n"
        . "@include 'print_fee_report.php';\n"
        . "\$out = ob_get_clean();\n"
        . "echo \$out;\n";
    file_put_contents($tmpPrintScript, $unauthRoleRunner);
    try {
        $unauthRoleOutput = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpPrintScript));
    } finally {
        if (file_exists($tmpPrintScript)) @unlink($tmpPrintScript);
    }
    test_assert(strpos($unauthRoleOutput, 'Access Denied') !== false, "Unauthorized role must be rejected with Access Denied");

    // Subtest 5C: Authorized Daily Cash Print Layout (fee_daily.frx & fee_daily_yearwise.frx)
    $authDailyRunner = "<?php\n"
        . "define('SUPPRESS_ERROR_HANDLER', true);\n"
        . "error_reporting(0);\n"
        . "ini_set('display_errors', '0');\n"
        . "session_start();\n"
        . "\$_SESSION['user_id'] = {$u1Id};\n"
        . "\$_SESSION['institution_id'] = {$t1Id};\n"
        . "\$_SESSION['role'] = 'admin';\n"
        . "\$_SESSION['permissions'] = ['finance'];\n"
        . "\$_SESSION['perms_refresh_time'] = time();\n"
        . "\$_SESSION['license_v_session_expires'] = time() + 3600;\n"
        . "\$_GET['type'] = 'daily_cash';\n"
        . "\$_GET['daily_date'] = '{$today}';\n"
        . "chdir(" . var_export(__DIR__ . '/../student_management', true) . ");\n"
        . "ob_start();\n"
        . "@include 'print_fee_report.php';\n"
        . "\$out = ob_get_clean();\n"
        . "echo \$out;\n";
    file_put_contents($tmpPrintScript, $authDailyRunner);
    try {
        $authDailyOutput = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpPrintScript));
    } finally {
        if (file_exists($tmpPrintScript)) @unlink($tmpPrintScript);
    }
    test_assert(strpos($authDailyOutput, 'size: A4 portrait') !== false, "Print report CSS must declare A4 portrait page layout");
    test_assert(strpos($authDailyOutput, 'DAILY CASH COLLECTION REGISTER &amp; CASHIER AUDIT') !== false, "Daily cash print layout missing canonical title");
    test_assert(strpos($authDailyOutput, 'Academic Year Subtotals (FoxPro Parity)') !== false, "Daily cash print layout missing Academic Year Subtotals section");
    test_assert(strpos($authDailyOutput, '1st Year') !== false && strpos($authDailyOutput, '2nd Year') !== false && strpos($authDailyOutput, '3rd Year') !== false, "Daily cash print layout must display 1st, 2nd, and 3rd year breakdown rows");
    test_assert(strpos($authDailyOutput, 'Prepared By (Cashier / Operator)') !== false, "Audit signature block missing Prepared By");
    test_assert(strpos($authDailyOutput, 'Checked By (Accountant / Incharge)') !== false, "Audit signature block missing Checked By");
    test_assert(strpos($authDailyOutput, 'Authorized Officer (Principal / Director)') !== false, "Audit signature block missing Authorized Officer");

    // Subtest 5D: Authorized Challan Register Print Layout
    $authChallanRunner = "<?php\n"
        . "define('SUPPRESS_ERROR_HANDLER', true);\n"
        . "error_reporting(0);\n"
        . "ini_set('display_errors', '0');\n"
        . "session_start();\n"
        . "\$_SESSION['user_id'] = {$u1Id};\n"
        . "\$_SESSION['institution_id'] = {$t1Id};\n"
        . "\$_SESSION['role'] = 'admin';\n"
        . "\$_SESSION['permissions'] = ['finance'];\n"
        . "\$_SESSION['perms_refresh_time'] = time();\n"
        . "\$_SESSION['license_v_session_expires'] = time() + 3600;\n"
        . "\$_GET['type'] = 'challans';\n"
        . "\$_GET['challan_start_date'] = '{$today}';\n"
        . "\$_GET['challan_end_date'] = '{$today}';\n"
        . "chdir(" . var_export(__DIR__ . '/../student_management', true) . ");\n"
        . "ob_start();\n"
        . "@include 'print_fee_report.php';\n"
        . "\$out = ob_get_clean();\n"
        . "echo \$out;\n";
    file_put_contents($tmpPrintScript, $authChallanRunner);
    try {
        $authChallanOutput = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpPrintScript));
    } finally {
        if (file_exists($tmpPrintScript)) @unlink($tmpPrintScript);
    }
    test_assert(strpos($authChallanOutput, 'INVOICE &amp; ADMISSION PAYMENTS REPORT') !== false, "Challan register print layout missing canonical title");
    test_assert(strpos($authChallanOutput, 'size: A4 portrait') !== false, "Challan print layout must declare A4 portrait page layout");
    test_assert(strpos($authChallanOutput, 'Authorized Officer (Principal / Director)') !== false, "Challan register print layout missing signature block");

    recordPass("Report variants (technology, academic year, shift) and A4 portrait print layout parity verified");

    // -------------------------------------------------------------
    // TEST 14: Concession / Freeship Register Service & Multi-Tenant Isolation
    // -------------------------------------------------------------
    echo "\n--- Test 14: Concession / Freeship Register Service & Multi-Tenant Isolation ---\n";

    // 1. Create Student 14A (100% Full Freeship, 1st Year, Morning, Tech 1)
    $st14Stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, father_name, class_name, shift, technology_id, status) VALUES (?, ?, 'ROLL-14A', 'Student 14A Full Freeship', 'Father 14A', '1st Year', 'Morning', ?, 'active')");
    $st14Stmt->bind_param('iii', $t1Id, $s1Id, $tech1Id);
    $st14Stmt->execute();
    $stud14AId = (int)$st14Stmt->insert_id;
    $studentIds[] = $stud14AId;
    $st14Stmt->close();

    // Invoice 14A: Gross 10,000, Item Discount 10,000, Net Payable 0.00, Paid 0.00, Balance 0.00 (Status: paid)
    $inv14Stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, discount_reason, paid_amount, status, academic_year_no, consumer_number, challan_sequence_no, token, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    $tok14A = bin2hex(random_bytes(32));
    $cn14A = 'CH-14A-FULL';
    $seq14A = 141;
    $title14A = '1st Year Full Freeship Challan';
    $amt14A = 0.00;
    $disc14A = 10000.00;
    $reason14A = 'Full Freeship Scheme';
    $paid14A = 0.00;
    $status14A = 'paid';
    $ay14A = 1;
    $inv14Stmt->bind_param('iiissddssdisis', $t1Id, $s1Id, $stud14AId, $title14A, $today, $amt14A, $disc14A, $reason14A, $paid14A, $status14A, $ay14A, $cn14A, $seq14A, $tok14A);
    $inv14Stmt->execute();
    $inv14AId = (int)$inv14Stmt->insert_id;
    $invoiceIds[] = $inv14AId;

    // Items for Invoice 14A (Stored item discount)
    $item14Stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $hCode = 'TUITION'; $hTitle = 'Tuition Fee (100% Freeship)'; $cat = 'tuition_academic'; $iAmt = 10000.00; $iDisc = 10000.00; $iPaid = 0.00; $ord = 1;
    $item14Stmt->bind_param('iisssdddi', $t1Id, $inv14AId, $hCode, $hTitle, $cat, $iAmt, $iDisc, $iPaid, $ord);
    $item14Stmt->execute();

    // 2. Create Student 14B (50% Half Concession, 2nd Year, Evening, Tech 1)
    $st14Stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, father_name, class_name, shift, technology_id, status) VALUES (?, ?, 'ROLL-14B', 'Student 14B Half Concession', 'Father 14B', '2nd Year', 'Evening', ?, 'active')");
    $st14Stmt->bind_param('iii', $t1Id, $s1Id, $tech1Id);
    $st14Stmt->execute();
    $stud14BId = (int)$st14Stmt->insert_id;
    $studentIds[] = $stud14BId;
    $st14Stmt->close();

    // Invoice 14B: Gross 10,000, Item Discount 5,000, Net Payable 5,000, Paid 2,500, Balance 2,500 (Status: partial)
    $tok14B = bin2hex(random_bytes(32));
    $cn14B = 'CH-14B-HALF';
    $seq14B = 142;
    $title14B = '2nd Year Half Concession Challan';
    $amt14B = 5000.00;
    $disc14B = 5000.00;
    $reason14B = 'Half Concession (Need-based)';
    $paid14B = 2500.00;
    $status14B = 'partial';
    $ay14B = 2;
    $inv14Stmt->bind_param('iiissddssdisis', $t1Id, $s1Id, $stud14BId, $title14B, $today, $amt14B, $disc14B, $reason14B, $paid14B, $status14B, $ay14B, $cn14B, $seq14B, $tok14B);
    $inv14Stmt->execute();
    $inv14BId = (int)$inv14Stmt->insert_id;
    $invoiceIds[] = $inv14BId;

    $hCode = 'TUITION'; $hTitle = 'Tuition Fee (50% Concession)'; $cat = 'tuition_academic'; $iAmt = 10000.00; $iDisc = 5000.00; $iPaid = 2500.00; $ord = 1;
    $item14Stmt->bind_param('iisssdddi', $t1Id, $inv14BId, $hCode, $hTitle, $cat, $iAmt, $iDisc, $iPaid, $ord);
    $item14Stmt->execute();

    // 3. Create Student 14C (25% Quarter Concession, 3rd Year, Morning, Tech 2)
    $st14Stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, father_name, class_name, shift, technology_id, status) VALUES (?, ?, 'ROLL-14C', 'Student 14C Quarter', 'Father 14C', '3rd Year', 'Morning', ?, 'active')");
    $st14Stmt->bind_param('iii', $t1Id, $s1Id, $tech2Id);
    $st14Stmt->execute();
    $stud14CId = (int)$st14Stmt->insert_id;
    $studentIds[] = $stud14CId;
    $st14Stmt->close();

    // Invoice 14C: Gross 10,000, Item Discount 2,500, Net Payable 7,500, Paid 7,500, Balance 0 (Status: paid)
    $tok14C = bin2hex(random_bytes(32));
    $cn14C = 'CH-14C-QTR';
    $seq14C = 143;
    $title14C = '3rd Year Quarter Concession Challan';
    $amt14C = 7500.00;
    $disc14C = 2500.00;
    $reason14C = 'Quarter Concession Scheme';
    $paid14C = 7500.00;
    $status14C = 'paid';
    $ay14C = 3;
    $inv14Stmt->bind_param('iiissddssdisis', $t1Id, $s1Id, $stud14CId, $title14C, $today, $amt14C, $disc14C, $reason14C, $paid14C, $status14C, $ay14C, $cn14C, $seq14C, $tok14C);
    $inv14Stmt->execute();
    $inv14CId = (int)$inv14Stmt->insert_id;
    $invoiceIds[] = $inv14CId;

    $hCode = 'TUITION'; $hTitle = 'Tuition Fee (25% Concession)'; $cat = 'tuition_academic'; $iAmt = 10000.00; $iDisc = 2500.00; $iPaid = 7500.00; $ord = 1;
    $item14Stmt->bind_param('iisssdddi', $t1Id, $inv14CId, $hCode, $hTitle, $cat, $iAmt, $iDisc, $iPaid, $ord);
    $item14Stmt->execute();

    // 4. Create Student 14D (Legacy Non-Itemized Header Concession, 1st Year, Morning, Tech 1)
    $st14Stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, father_name, class_name, shift, technology_id, status) VALUES (?, ?, 'ROLL-14D', 'Student 14D Sibling', 'Father 14D', '1st Year', 'Morning', ?, 'active')");
    $st14Stmt->bind_param('iii', $t1Id, $s1Id, $tech1Id);
    $st14Stmt->execute();
    $stud14DId = (int)$st14Stmt->insert_id;
    $studentIds[] = $stud14DId;
    $st14Stmt->close();

    // Invoice 14D: Header total 8,000, Header discount 2,000, Gross = 10,000, Paid 8,000, Balance 0 (No items - Legacy Fallback)
    $tok14D = bin2hex(random_bytes(32));
    $cn14D = 'CH-14D-SIBL';
    $seq14D = 144;
    $title14D = '1st Year Legacy Sibling Challan';
    $amt14D = 8000.00;
    $disc14D = 2000.00;
    $reason14D = 'Sibling Concession Waiver';
    $paid14D = 8000.00;
    $status14D = 'paid';
    $ay14D = 1;
    $inv14Stmt->bind_param('iiissddssdisis', $t1Id, $s1Id, $stud14DId, $title14D, $today, $amt14D, $disc14D, $reason14D, $paid14D, $status14D, $ay14D, $cn14D, $seq14D, $tok14D);
    $inv14Stmt->execute();
    $inv14DId = (int)$inv14Stmt->insert_id;
    $invoiceIds[] = $inv14DId;

    // 5. Create Tenant 2 Concession (Student 2 from setup)
    $tok14E = bin2hex(random_bytes(32));
    $cn14E = 'CH-14E-T2';
    $seq14E = 145;
    $title14E = 'Tenant 2 Concession Challan';
    $amt14E = 0.00;
    $disc14E = 5000.00;
    $reason14E = 'T2 Concession';
    $paid14E = 0.00;
    $status14E = 'paid';
    $ay14E = 1;
    $inv14Stmt->bind_param('iiissddssdisis', $t2Id, $s2Id, $stud2Id, $title14E, $today, $amt14E, $disc14E, $reason14E, $paid14E, $status14E, $ay14E, $cn14E, $seq14E, $tok14E);
    $inv14Stmt->execute();
    $inv14EId = (int)$inv14Stmt->insert_id;
    $invoiceIds[] = $inv14EId;

    $hCode = 'T2_FEE'; $hTitle = 'Tenant 2 Fee'; $cat = 'tuition_academic'; $iAmt = 5000.00; $iDisc = 5000.00; $iPaid = 0.00; $ord = 1;
    $item14Stmt->bind_param('iisssdddi', $t2Id, $inv14EId, $hCode, $hTitle, $cat, $iAmt, $iDisc, $iPaid, $ord);
    $item14Stmt->execute();

    $inv14Stmt->close();
    $item14Stmt->close();

    // Query Concession Report for Tenant 1
    $cReportT1 = FeeService::getConcessionReport($conn, $t1Id, $s1Id);
    test_assert($cReportT1['status'] === 'success', "Concession report must succeed");
    test_assert($cReportT1['total_students'] === 4, "Expected 4 students on concession for Tenant 1, got {$cReportT1['total_students']}");
    test_assert($cReportT1['total_invoices'] === 4, "Expected 4 invoices with concession for Tenant 1, got {$cReportT1['total_invoices']}");

    // Gross = 10,000 + 10,000 + 10,000 + 10,000 = 40,000
    test_assert(abs((float)$cReportT1['total_gross'] - 40000.00) < 0.01, "Expected total_gross 40000.00, got {$cReportT1['total_gross']}");
    // Total discount = 10,000 + 5,000 + 2,500 + 2,000 = 19,500
    test_assert(abs((float)$cReportT1['total_discount'] - 19500.00) < 0.01, "Expected total_discount 19500.00, got {$cReportT1['total_discount']}");
    // Net payable = 0 + 5,000 + 7,500 + 8,000 = 20,500
    test_assert(abs((float)$cReportT1['total_net_payable'] - 20500.00) < 0.01, "Expected total_net_payable 20500.00, got {$cReportT1['total_net_payable']}");
    // Paid = 0 + 2,500 + 7,500 + 8,000 = 18,000
    test_assert(abs((float)$cReportT1['total_paid'] - 18000.00) < 0.01, "Expected total_paid 18000.00, got {$cReportT1['total_paid']}");
    // Balance = 0 + 2,500 + 0 + 0 = 2,500
    test_assert(abs((float)$cReportT1['total_balance'] - 2500.00) < 0.01, "Expected total_balance 2500.00, got {$cReportT1['total_balance']}");

    // Authority Verification:
    $rowsById = [];
    foreach ($cReportT1['rows'] as $cr) {
        $rowsById[$cr['student_id']] = $cr;
    }
    test_assert($rowsById[$stud14AId]['authority'] === 'stored_item' && $rowsById[$stud14AId]['is_approximate'] === false, "Itemized concession 14A must have stored_item authority");
    test_assert($rowsById[$stud14AId]['tier_key'] === 'full', "Student 14A must be classified as Full Freeship");

    test_assert($rowsById[$stud14BId]['authority'] === 'stored_item' && $rowsById[$stud14BId]['tier_key'] === 'half', "Student 14B must be classified as Half Concession");
    test_assert($rowsById[$stud14CId]['authority'] === 'stored_item' && $rowsById[$stud14CId]['tier_key'] === 'quarter', "Student 14C must be classified as Quarter Concession");
    test_assert($rowsById[$stud14DId]['authority'] === 'legacy_fallback' && $rowsById[$stud14DId]['is_approximate'] === true, "Student 14D without items must have legacy_fallback authority");
    test_assert($rowsById[$stud14DId]['tier_key'] === 'sibling', "Student 14D must be classified as Sibling tier from reason text");

    // Operational Filters:
    $cFullOnly = FeeService::getConcessionReport($conn, $t1Id, $s1Id, ['concession_category' => 'full']);
    test_assert($cFullOnly['total_invoices'] === 1 && $cFullOnly['rows'][0]['student_id'] === $stud14AId, "Full category filter must return only Student 14A");

    $cFullLimited = FeeService::getConcessionReport($conn, $t1Id, $s1Id, ['concession_category' => 'full', 'limit' => 1]);
    test_assert($cFullLimited['total_invoices'] === 1 && $cFullLimited['rows'][0]['student_id'] === $stud14AId, "Derived category filtering must occur before the display row limit");

    $cYr2Only = FeeService::getConcessionReport($conn, $t1Id, $s1Id, ['academic_year' => '2']);
    test_assert($cYr2Only['total_invoices'] === 1 && $cYr2Only['rows'][0]['student_id'] === $stud14BId, "Year 2 filter must return only Student 14B");

    $cTech2Only = FeeService::getConcessionReport($conn, $t1Id, $s1Id, ['technology_id' => $tech2Id]);
    test_assert($cTech2Only['total_invoices'] === 1 && $cTech2Only['rows'][0]['student_id'] === $stud14CId, "Tech 2 filter must return only Student 14C");

    $cEveOnly = FeeService::getConcessionReport($conn, $t1Id, $s1Id, ['shift' => 'Evening']);
    test_assert($cEveOnly['total_invoices'] === 1 && $cEveOnly['rows'][0]['student_id'] === $stud14BId, "Evening filter must return only Student 14B");

    $cSearchSibling = FeeService::getConcessionReport($conn, $t1Id, $s1Id, ['search' => 'Sibling']);
    test_assert($cSearchSibling['total_invoices'] === 1 && $cSearchSibling['rows'][0]['student_id'] === $stud14DId, "Search 'Sibling' must return only Student 14D");

    // Multi-Tenant Boundary:
    $cReportT2 = FeeService::getConcessionReport($conn, $t2Id, $s2Id);
    test_assert($cReportT2['total_students'] === 1 && $cReportT2['rows'][0]['student_id'] === $stud2Id, "Tenant 2 must see only its own student concession");
    test_assert(abs((float)$cReportT2['total_discount'] - 5000.00) < 0.01, "Tenant 2 discount must be strictly 5000.00");
    $t1StudentIdsInT2 = array_intersect(array_column($cReportT2['rows'], 'student_id'), [$stud14AId, $stud14BId, $stud14CId, $stud14DId]);
    test_assert(empty($t1StudentIdsInT2), "Tenant 1 students must not leak into Tenant 2 concession report");

    // UI & Controller contracts:
    $concessionTabFile = __DIR__ . '/../student_management/views/fee_reports/concession_tab.php';
    test_assert(file_exists($concessionTabFile), "concession_tab.php must exist");
    $concessionTabContent = file_get_contents($concessionTabFile);
    test_assert(strpos($concessionTabContent, 'id="concessionRegisterTable"') !== false, "concession_tab.php missing table ID");
    test_assert(strpos($concessionTabContent, 'id="concessionFilterForm"') !== false, "concession_tab.php missing filter form");
    test_assert(strpos($concessionTabContent, 'id="exportConcessionRegisterBtn"') !== false, "concession_tab.php missing CSV export button");
    test_assert(strpos($concessionTabContent, 'Invoice Billing Date') !== false, "concession_tab.php missing date basis disclosure");
    test_assert(strpos($concessionTabContent, 'authority_label') !== false && strpos($concessionTabContent, 'stored_item') !== false, "concession_tab.php missing Stored Item Allocation badge");

    $feeReportsCtrl = file_get_contents(__DIR__ . '/../student_management/fee_reports.php');
    test_assert(strpos($feeReportsCtrl, "'concessions'") !== false, "fee_reports.php must allow concessions tab");
    test_assert(strpos($feeReportsCtrl, 'export_concession_csv') !== false, "fee_reports.php must handle export_concession_csv");

    test_assert(FeeReportService::resolveReportSlug(null, 'concessions') === 'concessions', "Legacy tab=concessions must resolve to concessions");
    $layoutView = file_get_contents(__DIR__ . '/../student_management/views/fees/fee_reports_layout.php');
    test_assert(strpos($layoutView, "'tab-concessions'") !== false, "fee_reports_layout.php must map concessions to tab-concessions");

    $jsReports = file_get_contents(__DIR__ . '/../student_management/assets/js/fee_reports.js');
    test_assert(strpos($jsReports, '#tab-concessions-btn') !== false, "fee_reports.js missing #tab-concessions-btn lazy handler");
    test_assert(strpos($jsReports, '#concessionRegisterTable') !== false, "fee_reports.js missing #concessionRegisterTable DataTable init");

    // CSV Export & Formula Injection Escaping:
    $tmpConcessionCsv = __DIR__ . '/tmp_concession_csv_' . bin2hex(random_bytes(4)) . '.php';
    $concessionRunner = "<?php\n"
        . "require_once " . var_export(__DIR__ . '/../connection/db_config.php', true) . ";\n"
        . "require_once " . var_export(__DIR__ . '/../includes/FeeService.php', true) . ";\n"
        . "FeeService::exportConcessionCsv(\$conn, {$t1Id}, {$s1Id}, [], 'Asia/Karachi', 'Test College');\n";
    file_put_contents($tmpConcessionCsv, $concessionRunner);
    try {
        $concessionCsvOut = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpConcessionCsv));
    } finally {
        if (file_exists($tmpConcessionCsv)) @unlink($tmpConcessionCsv);
    }
    test_assert(strpos($concessionCsvOut, 'CONCESSION / FREESHIP REGISTER & AUDIT REPORT') !== false, "CSV missing title banner");
    test_assert(strpos($concessionCsvOut, 'Total Students on Concession') !== false, "CSV missing or incorrect summary student count");
    test_assert(strpos($concessionCsvOut, '19500.00') !== false, "CSV missing total concessions granted metric (19500.00)");
    test_assert(strpos($concessionCsvOut, 'Allocation Authority') !== false, "CSV header missing Allocation Authority column");
    test_assert(strpos($concessionCsvOut, 'Stored Item Allocation') !== false, "CSV data missing Stored Item Allocation badge");
    test_assert(strpos($concessionCsvOut, 'Approximate (Legacy Fallback)') !== false, "CSV data missing Legacy Fallback badge");
    recordPass("Concession / Freeship Register service, itemized authority, multi-tenant isolation, UI, and CSV export verified");

    // -------------------------------------------------------------
    // TEST 15: Historical General Ledger Separation & Accounting Boundary Contract
    // -------------------------------------------------------------
    echo "\n--- Test 15: Historical General Ledger Separation & Accounting Boundary Contract ---\n";

    // 1. Fee Reports Ledger Tab Domain Separation Notice
    $ledgerTabView = file_get_contents(__DIR__ . '/../student_management/views/fee_reports/ledger_tab.php');
    test_assert(strpos($ledgerTabView, 'Accounting Domain Separation Notice') !== false, "Fee Reports ledger tab missing Accounting Domain Separation Notice");
    test_assert(FeeReportService::resolveReportSlug(null, 'ledger') === 'student-ledger', "Legacy tab=ledger must resolve to student-ledger");
    test_assert(strpos($layoutView, "'tab-ledger'") !== false, "Fee Reports layout must map student-ledger to tab-ledger view");
    test_assert(strpos($ledgerTabView, 'id="subtab-trial-balance-btn"') === false, "Fee Reports must not expose authoritative accounting tabs outside Accounting Daybook");
    test_assert(strpos($ledgerTabView, 'id="subtab-fee-recon-btn"') !== false && strpos($ledgerTabView, 'id="subtab-aging-btn"') !== false, "Fee Reports ledger tab must expose only fee audit and receivable aging navigation");
    test_assert(strpos($ledgerTabView, 'Fee Audit &amp; Receivable Aging') !== false, "Fee Reports ledger tab must use its consolidated audit heading");
    test_assert(strpos($ledgerTabView, 'Audit bridge linking student fee payments') !== false, "Fee Reports ledger tab must identify its audit-bridge role");

    // 2. Accounting Daybook Module Reports Tab
    $daybookCtrl = file_get_contents(__DIR__ . '/../student_management/daybook.php');
    test_assert(strpos($daybookCtrl, "'reports'") !== false, "daybook.php controller must recognize tab=reports");
    test_assert(strpos($daybookCtrl, 'getTrialBalance') !== false, "daybook.php must fetch Trial Balance on reports tab");
    test_assert(strpos($daybookCtrl, 'getCashBook') !== false, "daybook.php must fetch Cash Book on reports tab");
    test_assert(strpos($daybookCtrl, 'getBankBook') !== false, "daybook.php must fetch Bank Book on reports tab");
    test_assert(strpos($daybookCtrl, 'getVoucherSummary') !== false, "daybook.php must fetch Voucher Summary on reports tab");

    $daybookReportsView = __DIR__ . '/../student_management/views/daybook/partials/reports_tab.php';
    test_assert(file_exists($daybookReportsView), "daybook/partials/reports_tab.php must exist");
    $daybookReportsContent = file_get_contents($daybookReportsView);
    test_assert(strpos($daybookReportsContent, 'Financial Accounting Reports') !== false, "reports_tab.php missing title");
    test_assert(strpos($daybookReportsContent, 'id="accountingReportForm"') !== false, "reports_tab.php missing date range filter form");
    test_assert(strpos($daybookReportsContent, 'Trial Balance') !== false, "reports_tab.php missing Trial Balance section");
    test_assert(strpos($daybookReportsContent, 'Cash Book') !== false, "reports_tab.php missing Cash Book section");
    test_assert(strpos($daybookReportsContent, 'Bank Book') !== false, "reports_tab.php missing Bank Book section");
    test_assert(strpos($daybookReportsContent, 'Double-Entry Reconciled') !== false, "reports_tab.php missing double-entry balance check badge");
    test_assert(strpos($daybookReportsContent, "included in these accounting balances") !== false, "reports_tab.php must accurately disclose the effect of posted FoxPro vouchers");

    $daybookLayout = file_get_contents(__DIR__ . '/../student_management/views/daybook/daybook_layout.php');
    test_assert(strpos($daybookLayout, 'id="tab-reports-btn"') !== false, "daybook_layout.php missing #tab-reports-btn");
    test_assert(strpos($daybookLayout, 'id="pane-reports"') !== false, "daybook_layout.php missing #pane-reports");
    $daybookJs = file_get_contents(__DIR__ . '/../student_management/assets/js/daybook.js');
    test_assert(strpos($daybookJs, "'[data-ledger-export]'") !== false, "daybook.js must bind the accounting report export controls");
    test_assert(strpos($daybookJs, "openAccountingReportPreview") !== false, "daybook.js must submit accounting reports to the preview endpoint");

    // 3. Backward Compatibility Contract: FeeService::getPaymentReport ledger_analytics
    $paymentReport = FeeService::getPaymentReport($conn, $t1Id, $s1Id, 'custom', $today, $today);
    test_assert(isset($paymentReport['ledger_analytics']), "getPaymentReport must return ledger_analytics key");
    $la = $paymentReport['ledger_analytics'];
    test_assert(isset($la['trial_balance']), "ledger_analytics must contain trial_balance");
    test_assert(isset($la['cash_book']), "ledger_analytics must contain cash_book");
    test_assert(isset($la['bank_book']), "ledger_analytics must contain bank_book");
    test_assert(isset($la['voucher_summary']), "ledger_analytics must contain voucher_summary");
    test_assert(isset($la['fee_reconciliation']), "ledger_analytics must contain fee_reconciliation");
    test_assert(isset($la['receivable_aging']), "ledger_analytics must contain receivable_aging");
    recordPass("Historical General Ledger separation and Daybook Accounting reports boundary contract verified");

} catch (Throwable $e) {
    recordFail("Execution exception", $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
} finally {
    if ($admissionVoucherIds) {
        $voucherList = implode(',', array_map('intval', $admissionVoucherIds));
        $conn->query("DELETE FROM admission_form_vouchers WHERE id IN ({$voucherList})");
    }
    // -------------------------------------------------------------
    // TEARDOWN
    // -------------------------------------------------------------
    echo "\n--- Teardown: Cleaning Test Fixtures ---\n";
    if (!empty($paymentIds)) {
        $pList = implode(',', array_map('intval', $paymentIds));
        $conn->query("DELETE FROM fee_payments WHERE id IN ({$pList})");
    }
    if (!empty($invoiceIds)) {
        $iList = implode(',', array_map('intval', $invoiceIds));
        $conn->query("DELETE FROM fee_invoice_items WHERE invoice_id IN ({$iList})");
        $conn->query("DELETE FROM fee_invoices WHERE id IN ({$iList})");
    }
    if (!empty($studentIds)) {
        $sList = implode(',', array_map('intval', $studentIds));
        $conn->query("DELETE FROM students WHERE id IN ({$sList})");
    }
    if (!empty($academicClassIds)) {
        $classList = implode(',', array_map('intval', $academicClassIds));
        $conn->query("DELETE FROM academic_classes WHERE id IN ({$classList})");
    }
    if (!empty($techIds)) {
        $techList = implode(',', array_map('intval', $techIds));
        $conn->query("DELETE FROM technologies WHERE id IN ({$techList})");
    }
    if (!empty($deptIds)) {
        $deptList = implode(',', array_map('intval', $deptIds));
        $conn->query("DELETE FROM departments WHERE id IN ({$deptList})");
    }
    if (!empty($planIds)) {
        $planList = implode(',', array_map('intval', $planIds));
        $conn->query("DELETE FROM fee_plan_items WHERE plan_id IN ({$planList})");
        $conn->query("DELETE FROM fee_plans WHERE id IN ({$planList})");
    }
    if (!empty($userIds)) {
        $uList = implode(',', array_map('intval', $userIds));
        $conn->query("DELETE FROM users WHERE id IN ({$uList})");
    }
    if (!empty($sessionIds)) {
        $sessList = implode(',', array_map('intval', $sessionIds));
        $conn->query("DELETE FROM academic_sessions WHERE id IN ({$sessList})");
    }
    if (!empty($institutionIds)) {
        $instList = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM institutions WHERE id IN ({$instList})");
    }
    echo "  [CLEANUP] All test fixtures ({$prefix}) successfully removed\n";
}

echo "\n=== Fee Reports Legacy Parity Results: {$passCount} Passed, {$failCount} Failed ===\n";
exit($exitCode);
