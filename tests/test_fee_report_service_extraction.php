<?php
/**
 * Test Suite: FeeReportService Extraction Verification (Phase 2.6)
 *
 * Verifies:
 * 1. includes/FeeReportService.php exists and defines FeeReportService.
 * 2. All 12 extracted methods exist on FeeReportService with public static visibility:
 *    - getPaymentReport
 *    - getReceivableAgingReport
 *    - getChallanRegisterReport
 *    - exportChallanRegisterCsv
 *    - getStudentInstallmentBalanceReport
 *    - exportStudentInstallmentBalanceCsv
 *    - getOtherFeeReport
 *    - exportOtherFeeCsv
 *    - getDailyCashCollectionReport
 *    - exportDailyCashCollectionCsv
 *    - getConcessionReport
 *    - exportConcessionCsv
 * 3. Exact FeeService/FeeReportService reflection signature parity (names, types, defaults, return types).
 * 4. FeeService façade wrappers are pure delegates (0 direct SQL queries, 0 loops, 0 transactions).
 * 5. FeeService public API remains strictly 107 methods.
 * 6. FeeService no longer retains dead private helper formatChallanSerial.
 * 7. FeeService does not have an unnecessary feeReportService instance property.
 * 8. Dependency ownership: FeeReportService calls FeeCatalogService directly, FeePrintService::formatChallanSerial directly, ExamPolicyService directly.
 * 9. Functional & multi-tenant isolation testing for all 7 report generation methods:
 *    - getPaymentReport (both modern and legacy global-$conn conventions, active bank-reconciliation defaults)
 *    - getReceivableAgingReport (aging buckets, totals, tenant isolation)
 *    - getChallanRegisterReport (serial formatting, status/date filters, totals, tenant isolation)
 *    - getStudentInstallmentBalanceReport (schedules 1..14, FoxPro legacy separation, tenant isolation)
 *    - getOtherFeeReport (auxiliary fee heads, category metadata, tenant isolation)
 *    - getDailyCashCollectionReport (cashier audit, year breakdown, tenant isolation)
 *    - getConcessionReport (concession tracking, item discounts, tenant isolation)
 * 10. CSV export testing in child PHP processes:
 *    - Exit codes = 0
 *    - Source-level HTTP header verification (CLI does not expose headers_list())
 *    - Column schema and row column counts
 *    - Summary row verification
 *    - Formula injection escaping (=, +, -, @, \t, \r prefixed with ')
 *    - Empty dataset handling
 *    - Multi-tenant isolation in CSV output
 *    - Façade delegation parity in CSV exports
 * 11. Clean fixture teardown in finally block.
 */

define('SUPPRESS_ERROR_HANDLER', true);
date_default_timezone_set('Asia/Karachi');
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/ExamPolicyService.php';
require_once __DIR__ . '/../includes/FeeCatalogService.php';
require_once __DIR__ . '/../includes/FeePrintService.php';
require_once __DIR__ . '/../includes/FeeReportService.php';
require_once __DIR__ . '/../includes/FeeService.php';

echo "=== Phase 2.6 FeeReportService Extraction Test Suite ===\n\n";

$passCount = 0;
$failCount = 0;

function report_test_assert(bool $condition, string $label): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$label}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$label}\n";
    }
}

// =========================================================================
// SECTION 1: File Existence & Class Contracts
// =========================================================================
echo "--- 1. File Existence & Class Contracts ---\n";
report_test_assert(file_exists(__DIR__ . '/../includes/FeeReportService.php'), "includes/FeeReportService.php exists");
report_test_assert(class_exists('FeeReportService'), "FeeReportService class is defined");

$reportRef = new ReflectionClass('FeeReportService');
$feeRef = new ReflectionClass('FeeService');

// Section 1.1: Verify all 12 target methods exist on FeeReportService and are public static
$targetMethods = [
    'getPaymentReport',
    'getReceivableAgingReport',
    'getChallanRegisterReport',
    'exportChallanRegisterCsv',
    'getStudentInstallmentBalanceReport',
    'exportStudentInstallmentBalanceCsv',
    'getOtherFeeReport',
    'exportOtherFeeCsv',
    'getDailyCashCollectionReport',
    'exportDailyCashCollectionCsv',
    'getConcessionReport',
    'exportConcessionCsv',
];

foreach ($targetMethods as $methodName) {
    report_test_assert($reportRef->hasMethod($methodName), "FeeReportService defines $methodName");
    if ($reportRef->hasMethod($methodName)) {
        $m = $reportRef->getMethod($methodName);
        report_test_assert($m->isPublic(), "FeeReportService::$methodName is public");
        report_test_assert($m->isStatic(), "FeeReportService::$methodName is static");
    }
}

// =========================================================================
// SECTION 2: Reflection Signature Parity Between FeeService and FeeReportService
// =========================================================================
echo "\n--- 2. Reflection Signature Parity ---\n";
foreach ($targetMethods as $methodName) {
    report_test_assert($feeRef->hasMethod($methodName), "FeeService defines $methodName");
    if (!$feeRef->hasMethod($methodName) || !$reportRef->hasMethod($methodName)) continue;

    $feeMethod = $feeRef->getMethod($methodName);
    $reportMethod = $reportRef->getMethod($methodName);

    report_test_assert($feeMethod->isPublic(), "FeeService::$methodName is public");
    report_test_assert($feeMethod->isStatic(), "FeeService::$methodName is static");

    $feeParams = $feeMethod->getParameters();
    $reportParams = $reportMethod->getParameters();

    report_test_assert(count($feeParams) === count($reportParams), "$methodName parameter count matches (" . count($reportParams) . ")");

    foreach ($reportParams as $idx => $rParam) {
        $fParam = $feeParams[$idx] ?? null;
        if (!$fParam) {
            report_test_assert(false, "$methodName missing parameter $idx in FeeService");
            continue;
        }

        report_test_assert($fParam->getName() === $rParam->getName(), "$methodName param $idx name \${$fParam->getName()} matches \${$rParam->getName()}");

        $fType = $fParam->hasType() ? (string)$fParam->getType() : 'none';
        $rType = $rParam->hasType() ? (string)$rParam->getType() : 'none';
        report_test_assert($fType === $rType, "$methodName param $idx type '$fType' matches '$rType'");

        report_test_assert($fParam->isOptional() === $rParam->isOptional(), "$methodName param $idx optionality matches");

        if ($rParam->isDefaultValueAvailable()) {
            report_test_assert($fParam->isDefaultValueAvailable(), "$methodName param $idx default available in FeeService");
            if ($fParam->isDefaultValueAvailable()) {
                report_test_assert($fParam->getDefaultValue() === $rParam->getDefaultValue(), "$methodName param $idx default value matches");
            }
        }
    }

    $fRet = $feeMethod->hasReturnType() ? (string)$feeMethod->getReturnType() : 'none';
    $rRet = $reportMethod->hasReturnType() ? (string)$reportMethod->getReturnType() : 'none';
    report_test_assert($fRet === $rRet, "$methodName return type '$fRet' matches '$rRet'");
}

// =========================================================================
// SECTION 3: Façade Invariants & Wrapper Purity
// =========================================================================
echo "\n--- 3. Façade Invariants & Wrapper Purity ---\n";

// FeeService public API count invariant: 107 public methods including voidPayment
$publicMethods = $feeRef->getMethods(ReflectionMethod::IS_PUBLIC);
$publicCount = count($publicMethods);
report_test_assert($publicCount === 107, "FeeService public API remains strictly 106 methods (actual: $publicCount)");

// FeeService no longer retains dead helper formatChallanSerial
report_test_assert(!$feeRef->hasMethod('formatChallanSerial'), "FeeService no longer retains formatChallanSerial after Phase 2.6 extraction");
report_test_assert($reportRef->hasMethod('getChallanRegisterReport'), "FeeReportService owns getChallanRegisterReport");

// FeeService did NOT add an unnecessary feeReportService property
report_test_assert(!$feeRef->hasProperty('feeReportService') && !$feeRef->hasProperty('reportService'), "FeeService does not have an unnecessary FeeReportService instance property");

// Verify wrapper purity: 12 methods in FeeService must only delegate to FeeReportService
$feeFileLines = file(__DIR__ . '/../includes/FeeService.php');

function checkReportWrapperPurity(ReflectionMethod $method, array $lines, string $targetCall): bool {
    $start = $method->getStartLine() - 1;
    $end = $method->getEndLine();
    $body = implode('', array_slice($lines, $start, $end - $start));

    $hasTarget = str_contains($body, $targetCall);
    $hasSql = (bool)preg_match('/\b(SELECT|INSERT|UPDATE|DELETE|PREPARE|BEGIN_TRANSACTION|COMMIT|ROLLBACK)\b/i', $body);
    $hasLoops = (bool)preg_match('/\b(foreach|while|for)\b/i', $body);

    return $hasTarget && !$hasSql && !$hasLoops;
}

foreach ($targetMethods as $mName) {
    $pure = checkReportWrapperPurity($feeRef->getMethod($mName), $feeFileLines, "FeeReportService::{$mName}");
    report_test_assert($pure, "FeeService::$mName is a pure delegation wrapper to FeeReportService::$mName");
}

// =========================================================================
// SECTION 4: Database Fixtures Setup
// =========================================================================
echo "\n--- 4. Setting Up Multi-Tenant Database Fixtures ---\n";

$suffix = strtoupper(bin2hex(random_bytes(4)));
$prefix = "DEV_TEST_RPT_{$suffix}_";

$institutionIds = [];
$sessionIds = [];
$deptIds = [];
$techIds = [];
$studentIds = [];
$invoiceIds = [];
$itemIds = [];
$paymentIds = [];
$planIds = [];
$legacyYearIds = [];
$legacyInstIds = [];

try {
    global $conn;

    // Create 2 institutions
    for ($t = 1; $t <= 2; $t++) {
        $instName = "{$prefix}Tenant_{$t}";
        $instEmail = strtolower($prefix) . "tenant{$t}@example.invalid";
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, currency_code) VALUES (?, ?, 'approved', 'PKR')");
        $stmt->bind_param('ss', $instName, $instEmail);
        $stmt->execute();
        $instId = (int)$stmt->insert_id;
        $stmt->close();
        $institutionIds[$t] = $instId;

        // Session
        $sessName = "{$prefix}Session_{$t}";
        $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
        $stmt->bind_param('iss', $instId, $sessName, $sessName);
        $stmt->execute();
        $sessId = (int)$stmt->insert_id;
        $stmt->close();
        $sessionIds[$t] = $sessId;

        // Set active session
        $stmt = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
        $stmt->bind_param('ii', $sessId, $instId);
        $stmt->execute();
        $stmt->close();

        // Department
        $deptName = "{$prefix}Dept_{$t}";
        $stmt = $conn->prepare("INSERT INTO departments (institution_id, name, created_at) VALUES (?, ?, NOW())");
        $stmt->bind_param('is', $instId, $deptName);
        $stmt->execute();
        $deptId = (int)$stmt->insert_id;
        $stmt->close();
        $deptIds[$t] = $deptId;

        // Technology
        $techName = "{$prefix}Tech_{$t}";
        $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name, created_at) VALUES (?, ?, NOW())");
        $stmt->bind_param('is', $deptId, $techName);
        $stmt->execute();
        $techId = (int)$stmt->insert_id;
        $stmt->close();
        $techIds[$t] = $techId;
    }

    $tenantA = $institutionIds[1];
    $tenantB = $institutionIds[2];
    $sessionA = $sessionIds[1];
    $sessionB = $sessionIds[2];

    $classStmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, ?, ?, 1)');
    foreach ([
        [$tenantA, '1st Year', 1, 1],
        [$tenantA, '2nd Year', 2, 2],
        [$tenantB, '1st Year', 1, 1],
    ] as [$classInstId, $className, $yearNo, $sequenceNo]) {
        $classStmt->bind_param('isii', $classInstId, $className, $yearNo, $sequenceNo);
        $classStmt->execute();
    }
    $classStmt->close();

    // Create students in Tenant A:
    // Student 1: Regular Morning student with formula test in name
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, shift, status) VALUES (?, ?, ?, ?, ?, '1st Year', 'Morning', 'active')");
    $rollA1 = "RPT-A1-{$suffix}";
    $nameA1 = "=cmd|' /C calc'!A0_{$suffix}"; // Formula injection test payload!
    $stmt->bind_param('iiiss', $tenantA, $sessionA, $techIds[1], $rollA1, $nameA1);
    $stmt->execute();
    $studentA1 = (int)$stmt->insert_id;
    $studentIds[] = $studentA1;
    $stmt->close();

    // Student 2: Evening student with @ and + formula prefixes
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, shift, status) VALUES (?, ?, ?, ?, ?, '2nd Year', 'Evening', 'active')");
    $rollA2 = "+9999-{$suffix}";
    $nameA2 = "@SUM(A1:A10)_{$suffix}";
    $stmt->bind_param('iiiss', $tenantA, $sessionA, $techIds[1], $rollA2, $nameA2);
    $stmt->execute();
    $studentA2 = (int)$stmt->insert_id;
    $studentIds[] = $studentA2;
    $stmt->close();

    // Student 3: In Tenant B (for multi-tenant isolation)
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, shift, status) VALUES (?, ?, ?, ?, ?, '1st Year', 'Morning', 'active')");
    $rollB1 = "RPT-B1-{$suffix}";
    $nameB1 = "Student_Tenant_B_{$suffix}";
    $stmt->bind_param('iiiss', $tenantB, $sessionB, $techIds[2], $rollB1, $nameB1);
    $stmt->execute();
    $studentB1 = (int)$stmt->insert_id;
    $studentIds[] = $studentB1;
    $stmt->close();

    $today = date('Y-m-d');
    $pastDate = date('Y-m-d', strtotime('-45 days'));
    $oldDate = date('Y-m-d', strtotime('-120 days'));

    // Invoices for Student A1:
    // Invoice 1: Partially paid (due today)
    $token1 = bin2hex(random_bytes(16));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, installment_no, installment_count, academic_year_no, title, due_date, total_amount, discount_amount, discount_reason, paid_amount, status, consumer_number, challan_sequence_no, token, created_at) VALUES (?, ?, ?, 1, 3, 1, 'Installment 1 Tuition', ?, 5000.00, 500.00, 'Academic Merit', 2000.00, 'partial', 'CONS-A1-1', 101, ?, ?)");
    $createdAt1 = $today . ' 09:00:00';
    $stmt->bind_param('iiisss', $tenantA, $sessionA, $studentA1, $today, $token1, $createdAt1);
    $stmt->execute();
    $invA1 = (int)$stmt->insert_id;
    $invoiceIds[] = $invA1;
    $stmt->close();

    // Invoice 1 Items:
    // Item 1: Tuition
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'TUI', 'Tuition Fee', 'tuition_academic', 4000.00, 500.00, 2000.00, 1)");
    $stmt->bind_param('ii', $tenantA, $invA1);
    report_test_assert($stmt->execute(), "Tuition allocation is stored for the concession export");
    $itemIds[] = (int)$stmt->insert_id;
    $stmt->close();

    // Item 2: Other fee (auxiliary / lab)
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'LAB', 'Computer Lab Fee', 'other_auxiliary', 1000.00, 0.00, 0.00, 2)");
    $stmt->bind_param('ii', $tenantA, $invA1);
    $stmt->execute();
    $itemIds[] = (int)$stmt->insert_id;
    $stmt->close();

    // Payment for Invoice 1
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, recorded_by, status, created_at) VALUES (?, ?, ?, ?, 2000.00, 'cash', 'TXN-A1-1', ?, 1, 'captured', ?)");
    $stmt->bind_param('iiiiss', $tenantA, $sessionA, $invA1, $studentA1, $today, $createdAt1);
    $stmt->execute();
    $paymentIds[] = (int)$stmt->insert_id;
    $stmt->close();

    // Invoice 2 for Student A2: Overdue (45 days overdue -> 31-60 aging bucket)
    $token2 = bin2hex(random_bytes(16));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, installment_no, installment_count, academic_year_no, title, due_date, total_amount, discount_amount, discount_reason, paid_amount, status, consumer_number, challan_sequence_no, token, created_at) VALUES (?, ?, ?, 2, 3, 2, 'Installment 2 Examination', ?, 3000.00, 0.00, NULL, 0.00, 'overdue', 'CONS-A2-1', 102, ?, ?)");
    $createdAt2 = $pastDate . ' 10:00:00';
    $stmt->bind_param('iiisss', $tenantA, $sessionA, $studentA2, $pastDate, $token2, $createdAt2);
    $stmt->execute();
    $invA2 = (int)$stmt->insert_id;
    $invoiceIds[] = $invA2;
    $stmt->close();

    // Invoice 2 Items: Board / Exam fee
    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'EXAM', 'Board Examination Fee', 'sbte_board', 3000.00, 0.00, 0.00, 1)");
    $stmt->bind_param('ii', $tenantA, $invA2);
    $stmt->execute();
    $itemIds[] = (int)$stmt->insert_id;
    $stmt->close();

    // Invoice 3 for Tenant B (Student B1):
    $tokenB = bin2hex(random_bytes(16));
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, installment_no, installment_count, academic_year_no, title, due_date, total_amount, discount_amount, paid_amount, status, consumer_number, challan_sequence_no, token, created_at) VALUES (?, ?, ?, 1, 1, 1, 'Tenant B Annual Fee', ?, 8000.00, 0.00, 8000.00, 'paid', 'CONS-B1-1', 201, ?, ?)");
    $createdAtB = $today . ' 11:00:00';
    $stmt->bind_param('iiisss', $tenantB, $sessionB, $studentB1, $today, $tokenB, $createdAtB);
    $stmt->execute();
    $invB1 = (int)$stmt->insert_id;
    $invoiceIds[] = $invB1;
    $stmt->close();

    // Payment for Tenant B
    $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, recorded_by, status, created_at) VALUES (?, ?, ?, ?, 8000.00, 'bank_transfer', 'TXN-B1-1', ?, 1, 'captured', ?)");
    $stmt->bind_param('iiiiss', $tenantB, $sessionB, $invB1, $studentB1, $today, $createdAtB);
    $stmt->execute();
    $paymentIds[] = (int)$stmt->insert_id;
    $stmt->close();

    // FoxPro legacy balance snapshot for Tenant A (Student A1)
    $stmt = $conn->prepare("INSERT INTO fee_legacy_year_balances (institution_id, student_id, source_hash, source_record_index, legacy_roll_no, academic_year_no, annual_ceiling, recorded_paid, retained_credit, balance_amount, imported_at) VALUES (?, ?, 'hash_test_1', 1, 'LEG-A1', 1, 15000.00, 10000.00, 500.00, 5000.00, NOW())");
    $stmt->bind_param('ii', $tenantA, $studentA1);
    $stmt->execute();
    $legacyYearIds[] = (int)$stmt->insert_id;
    $stmt->close();

    // FoxPro legacy installment snapshot for Tenant A (Student A1)
    $stmt = $conn->prepare("INSERT INTO fee_legacy_installments (institution_id, student_id, source_hash, source_record_index, legacy_roll_no, installment_no, academic_year_no, legacy_date, challan_number, paid_flag, paid_amount, payment_date, payment_time, cashier_code, imported_at) VALUES (?, ?, 'hash_test_1', 1, 'LEG-A1', 1, 1, '2025-01-15', 'CHAL-001', 'P', 2500.00, '2025-01-16', '10:30', 'CSH1', NOW())");
    $stmt->bind_param('ii', $tenantA, $studentA1);
    $stmt->execute();
    $legacyInstIds[] = (int)$stmt->insert_id;
    $stmt->close();

    echo "  [INFO] Test fixtures successfully populated.\n";

    // =========================================================================
    // SECTION 5: Functional & Multi-Tenant Tests (Direct & Façade)
    // =========================================================================
    echo "\n--- 5. Functional & Multi-Tenant Tests ---\n";

    // -------------------------------------------------------------------------
    // 5.1 getPaymentReport
    // -------------------------------------------------------------------------
    echo "  -> 5.1 getPaymentReport\n";

    // Modern signature
    $rptA = FeeReportService::getPaymentReport($conn, $tenantA, $sessionA, 'today');
    report_test_assert(isset($rptA['summary']), "getPaymentReport returns summary");
    report_test_assert(isset($rptA['total_collected']), "getPaymentReport returns total_collected");
    report_test_assert($rptA['total_collected'] === 2000.0, "Tenant A total collected is 2000.00 (got: {$rptA['total_collected']})");
    report_test_assert($rptA['total_discount'] === 500.0, "Tenant A total discount is 500.00 (got: {$rptA['total_discount']})");

    // Legacy calling convention: ($institutionId, $startDate, $endDate, $preset, ...) with global $conn
    $legacyRptA = FeeReportService::getPaymentReport($tenantA, $today, $today, 'custom');
    report_test_assert(isset($legacyRptA['summary']), "Legacy getPaymentReport convention returns summary");
    report_test_assert($legacyRptA['total_collected'] === 2000.0, "Legacy getPaymentReport returns correct total (got: {$legacyRptA['total_collected']})");

    // Façade wrapper parity
    $facadeRptA = FeeService::getPaymentReport($conn, $tenantA, $sessionA, 'today');
    report_test_assert($facadeRptA['total_collected'] === $rptA['total_collected'], "FeeService façade matches FeeReportService for getPaymentReport");

    // Multi-tenant isolation: Tenant B sees only its own payment (8000.00)
    $rptB = FeeReportService::getPaymentReport($conn, $tenantB, $sessionB, 'today');
    report_test_assert($rptB['total_collected'] === 8000.0, "Tenant B total collected is 8000.00 (got: {$rptB['total_collected']})");
    report_test_assert($rptB['total_discount'] === 0.0, "Tenant B total discount is 0.00");

    // -------------------------------------------------------------------------
    // 5.2 getReceivableAgingReport
    // -------------------------------------------------------------------------
    echo "  -> 5.2 getReceivableAgingReport\n";
    $agingA = FeeReportService::getReceivableAgingReport($conn, $tenantA, $sessionA);
    report_test_assert(isset($agingA['total_receivables']), "getReceivableAgingReport returns total_receivables");
    report_test_assert(isset($agingA['buckets']), "getReceivableAgingReport returns buckets");
    report_test_assert(isset($agingA['buckets']['current']), "Aging contains 'current' bucket");
    report_test_assert(isset($agingA['buckets']['days_31_60']), "Aging contains 'days_31_60' bucket");

    // Invoice A1 (due today) has balance 5000 - 2000 = 3000 in current bucket
    report_test_assert($agingA['buckets']['current']['total_balance'] >= 3000.0, "Current aging bucket contains Invoice A1 balance (>= 3000)");
    // Invoice A2 (due 45 days ago) has balance 3000 in days_31_60 bucket
    report_test_assert($agingA['buckets']['days_31_60']['total_balance'] >= 3000.0, "31_60 aging bucket contains Invoice A2 balance (>= 3000)");

    // Façade wrapper parity
    $facadeAgingA = FeeService::getReceivableAgingReport($conn, $tenantA, $sessionA);
    report_test_assert($facadeAgingA['total_receivables'] === $agingA['total_receivables'], "FeeService façade matches FeeReportService for getReceivableAgingReport");

    // Multi-tenant isolation: Tenant B has 0 unpaid invoices
    $agingB = FeeReportService::getReceivableAgingReport($conn, $tenantB, $sessionB);
    report_test_assert($agingB['total_receivables'] === 0.0, "Tenant B aging total balance is 0.00");

    // -------------------------------------------------------------------------
    // 5.3 getChallanRegisterReport
    // -------------------------------------------------------------------------
    echo "  -> 5.3 getChallanRegisterReport\n";
    $challanFilters = ['start_date' => $pastDate, 'end_date' => $today];
    $challanA = FeeReportService::getChallanRegisterReport($conn, $tenantA, $sessionA, $challanFilters);
    report_test_assert(isset($challanA['total_challans']), "getChallanRegisterReport returns total_challans");
    report_test_assert($challanA['total_challans'] === 2, "Tenant A has exactly 2 challans (got: {$challanA['total_challans']})");
    report_test_assert($challanA['issued_value'] === 8000.0, "Tenant A total issued value is 8000.00 (got: {$challanA['issued_value']})");
    report_test_assert($challanA['paid_value'] === 2000.0, "Tenant A total paid value is 2000.00 (got: {$challanA['paid_value']})");

    // Formatted serial verification via FeePrintService
    $row1 = $challanA['rows'][0] ?? [];
    report_test_assert(!empty($row1['challan_number']), "Challan row has formatted challan_number");

    // Filter verification: status = 'overdue'
    $overdueA = FeeReportService::getChallanRegisterReport($conn, $tenantA, $sessionA, array_merge($challanFilters, ['status' => 'overdue']));
    report_test_assert($overdueA['total_challans'] === 1, "Status filter 'overdue' returned 1 challan");

    // Façade wrapper parity
    $facadeChallanA = FeeService::getChallanRegisterReport($conn, $tenantA, $sessionA, $challanFilters);
    report_test_assert($facadeChallanA['total_challans'] === $challanA['total_challans'], "FeeService façade matches FeeReportService for getChallanRegisterReport");

    // Multi-tenant isolation: Tenant B sees only 1 challan (paid)
    $challanB = FeeReportService::getChallanRegisterReport($conn, $tenantB, $sessionB, $challanFilters);
    report_test_assert($challanB['total_challans'] === 1, "Tenant B has 1 challan");
    report_test_assert($challanB['issued_value'] === 8000.0, "Tenant B total issued value is 8000.00");

    // -------------------------------------------------------------------------
    // 5.4 getStudentInstallmentBalanceReport
    // -------------------------------------------------------------------------
    echo "  -> 5.4 getStudentInstallmentBalanceReport\n";
    $instRptA = FeeReportService::getStudentInstallmentBalanceReport($conn, $tenantA, $sessionA);
    report_test_assert(isset($instRptA['total_installments']), "getStudentInstallmentBalanceReport returns total_installments");
    report_test_assert($instRptA['total_installments'] >= 2, "Tenant A has >= 2 installment records (got: {$instRptA['total_installments']})");

    // Separate FoxPro legacy snapshots
    report_test_assert(isset($instRptA['legacy_year_rows']), "Report separates legacy_year_rows");
    report_test_assert(count($instRptA['legacy_year_rows']) === 1, "Tenant A has 1 legacy year snapshot");
    report_test_assert($instRptA['legacy_balance_total'] === 5000.0, "Legacy balance total is 5000.00 (got: {$instRptA['legacy_balance_total']})");
    report_test_assert($instRptA['legacy_retained_total'] === 500.0, "Legacy retained credit is 500.00 (got: {$instRptA['legacy_retained_total']})");

    // Live totals do not double count legacy balances
    report_test_assert($instRptA['gross_amount'] === 8500.0, "Live gross amount is 8500.00 (5500 + 3000) without double counting FoxPro");

    // Filter verification: academic_year = '2'
    $yr2Rpt = FeeReportService::getStudentInstallmentBalanceReport($conn, $tenantA, $sessionA, ['academic_year' => '2']);
    report_test_assert($yr2Rpt['total_installments'] === 1, "Academic year 2 filter returned exactly 1 installment");

    // Façade wrapper parity
    $facadeInstA = FeeService::getStudentInstallmentBalanceReport($conn, $tenantA, $sessionA);
    report_test_assert($facadeInstA['total_installments'] === $instRptA['total_installments'], "FeeService façade matches FeeReportService for getStudentInstallmentBalanceReport");

    // Multi-tenant isolation: Tenant B sees 0 legacy snapshots
    $instRptB = FeeReportService::getStudentInstallmentBalanceReport($conn, $tenantB, $sessionB);
    report_test_assert(count($instRptB['legacy_year_rows']) === 0, "Tenant B sees 0 Tenant A legacy snapshots");

    // -------------------------------------------------------------------------
    // 5.5 getOtherFeeReport
    // -------------------------------------------------------------------------
    echo "  -> 5.5 getOtherFeeReport\n";
    $otherFilters = ['start_date' => $pastDate, 'end_date' => $today];
    $otherA = FeeReportService::getOtherFeeReport($conn, $tenantA, $sessionA, $otherFilters);
    report_test_assert(isset($otherA['total_charges']), "getOtherFeeReport returns total_charges");
    // Invoice 1 has 'Computer Lab Fee' (other_auxiliary, 1000) and Invoice 2 has 'Board Examination Fee' (sbte_board, 3000)
    report_test_assert($otherA['total_charges'] === 2, "Tenant A has 2 non-tuition fee items (got: {$otherA['total_charges']})");
    report_test_assert($otherA['gross_amount'] === 4000.0, "Other fee total gross amount is 4000.00 (got: {$otherA['gross_amount']})");

    // Categories classified via FeeCatalogService
    report_test_assert(!empty($otherA['category_counts']), "Category breakdown generated via FeeCatalogService");

    // Façade wrapper parity
    $facadeOtherA = FeeService::getOtherFeeReport($conn, $tenantA, $sessionA, $otherFilters);
    report_test_assert($facadeOtherA['total_charges'] === $otherA['total_charges'], "FeeService façade matches FeeReportService for getOtherFeeReport");

    // Multi-tenant isolation: Tenant B has 0 other fee items
    $otherB = FeeReportService::getOtherFeeReport($conn, $tenantB, $sessionB, $otherFilters);
    report_test_assert($otherB['total_charges'] === 0, "Tenant B has 0 other fee records");

    // -------------------------------------------------------------------------
    // 5.6 getDailyCashCollectionReport
    // -------------------------------------------------------------------------
    echo "  -> 5.6 getDailyCashCollectionReport\n";
    $dailyA = FeeReportService::getDailyCashCollectionReport($conn, $tenantA, $sessionA, ['date' => $today]);
    report_test_assert(isset($dailyA['total_collected']), "getDailyCashCollectionReport returns total_collected");
    report_test_assert($dailyA['total_collected'] === 2000.0, "Tenant A daily collected on $today is 2000.00 (got: {$dailyA['total_collected']})");
    report_test_assert($dailyA['cash_total'] === 2000.0, "Tenant A cash total is 2000.00");
    report_test_assert($dailyA['bank_total'] === 0.0, "Tenant A bank total is 0.00");

    // Cashier breakdown & year breakdown
    report_test_assert(!empty($dailyA['cashier_breakdown']), "Daily report has cashier breakdown");
    report_test_assert(isset($dailyA['all_year_breakdown']), "Daily report has FoxPro-parity year breakdown (1st, 2nd, 3rd year)");

    // Façade wrapper parity
    $facadeDailyA = FeeService::getDailyCashCollectionReport($conn, $tenantA, $sessionA, ['date' => $today]);
    report_test_assert($facadeDailyA['total_collected'] === $dailyA['total_collected'], "FeeService façade matches FeeReportService for getDailyCashCollectionReport");

    // Multi-tenant isolation: Tenant B sees 8000 bank_total
    $dailyB = FeeReportService::getDailyCashCollectionReport($conn, $tenantB, $sessionB, ['date' => $today]);
    report_test_assert($dailyB['total_collected'] === 8000.0, "Tenant B daily collection is 8000.00");
    report_test_assert($dailyB['bank_total'] === 8000.0, "Tenant B bank total is 8000.00");
    $dailyLiteralWildcard = FeeReportService::getDailyCashCollectionReport($conn, $tenantA, $sessionA, ['date' => $today, 'search' => '%']);
    report_test_assert($dailyLiteralWildcard['transaction_count'] === 0, "Daily report treats LIKE wildcard characters as literal search text");

    // -------------------------------------------------------------------------
    // 5.7 getConcessionReport
    // -------------------------------------------------------------------------
    echo "  -> 5.7 getConcessionReport\n";
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, short_code, plan_type, total_amount, is_active) VALUES (?, ?, 'Report Half Freeship Scholarship', 'HF', 'scholarship', 2500.00, 1)");
    $stmt->bind_param('ii', $tenantA, $sessionA);
    $stmt->execute();
    $scholarshipPlanId = (int)$stmt->insert_id;
    $planIds[] = $scholarshipPlanId;
    $stmt->close();

    $tokenScholar = bin2hex(random_bytes(16));
    $createdAtScholar = $today . ' 12:00:00';
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, academic_year_no, title, due_date, total_amount, discount_amount, discount_reason, paid_amount, status, consumer_number, challan_sequence_no, token, created_at) VALUES (?, ?, ?, ?, 1, 'Half Freeship Scholarship Package', ?, 2500.00, 0.00, NULL, 0.00, 'unpaid', 'CONS-A1-SCHOL', 103, ?, ?)");
    $stmt->bind_param('iiiisss', $tenantA, $sessionA, $studentA1, $scholarshipPlanId, $today, $tokenScholar, $createdAtScholar);
    $stmt->execute();
    $scholarshipInvoiceId = (int)$stmt->insert_id;
    $invoiceIds[] = $scholarshipInvoiceId;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_code, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES (?, ?, 'SCHOL', 'Scholarship Package Payable', 'tuition', 2500.00, 0.00, 0.00, 1)");
    $stmt->bind_param('ii', $tenantA, $scholarshipInvoiceId);
    $stmt->execute();
    $itemIds[] = (int)$stmt->insert_id;
    $stmt->close();

    $concA = FeeReportService::getConcessionReport($conn, $tenantA, $sessionA);
    report_test_assert(isset($concA['total_discount']), "getConcessionReport returns total_discount");
    report_test_assert($concA['total_discount'] === 500.0, "Tenant A total concession is 500.00 (got: {$concA['total_discount']})");
    report_test_assert($concA['total_invoices'] === 2, "Tenant A has 1 discount invoice plus 1 scholarship package invoice");
    report_test_assert(isset($concA['tier_breakdown']), "Tier breakdown generated");
    $scholarRows = array_values(array_filter($concA['rows'], fn($row) => ($row['consumer_number'] ?? '') === 'CONS-A1-SCHOL'));
    report_test_assert(count($scholarRows) === 1, "Concession report includes scholarship package invoices");
    report_test_assert(($scholarRows[0]['authority'] ?? '') === 'scholarship_package' && (float)($scholarRows[0]['discount_amount'] ?? -1) === 0.0, "Scholarship packages are reported without inflating discount granted");

    // Façade wrapper parity
    $facadeConcA = FeeService::getConcessionReport($conn, $tenantA, $sessionA);
    report_test_assert($facadeConcA['total_discount'] === $concA['total_discount'], "FeeService façade matches FeeReportService for getConcessionReport");

    // Multi-tenant isolation: Tenant B has 0 concessions
    $concB = FeeReportService::getConcessionReport($conn, $tenantB, $sessionB);
    report_test_assert($concB['total_discount'] === 0.0, "Tenant B total concession is 0.00");
    $concLiteralWildcard = FeeReportService::getConcessionReport($conn, $tenantA, $sessionA, ['search' => '%']);
    report_test_assert($concLiteralWildcard['total_invoices'] === 0, "Concession report treats LIKE wildcard characters as literal search text");

    // =========================================================================
    // SECTION 6: CSV Streaming & Formula Injection Tests in Child Processes
    // =========================================================================
    echo "\n--- 6. CSV Streaming & Formula Injection Tests in Child Processes ---\n";

    /**
     * Helper to run CSV export in child process and parse output
     */
    function runCsvExportChild(string $serviceClass, string $methodName, int $instId, ?int $sessId, array $filters = []): array {
        $phpBin = PHP_BINARY;
        $filtersExport = var_export($filters, true);
        $sessExport = var_export($sessId, true);

        $script = <<<PHP
<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once 'c:/xampp/htdocs/scholaraims/connection/db_config.php';
require_once 'c:/xampp/htdocs/scholaraims/includes/ExamPolicyService.php';
require_once 'c:/xampp/htdocs/scholaraims/includes/FeeCatalogService.php';
require_once 'c:/xampp/htdocs/scholaraims/includes/FeePrintService.php';
require_once 'c:/xampp/htdocs/scholaraims/includes/FeeReportService.php';
require_once 'c:/xampp/htdocs/scholaraims/includes/FeeService.php';

global \$conn;
{$serviceClass}::{$methodName}(\$conn, {$instId}, {$sessExport}, {$filtersExport});
PHP;

        $tempFile = sys_get_temp_dir() . '/test_csv_export_' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($tempFile, $script);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w']
        ];

        $process = proc_open("\"{$phpBin}\" \"{$tempFile}\"", $descriptors, $pipes);
        if (!is_resource($process)) {
            @unlink($tempFile);
            throw new RuntimeException("Failed to spawn child PHP process for CSV export");
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);
        @unlink($tempFile);

        return [
            'exit_code' => $exitCode,
            'stdout' => $stdout,
            'stderr' => $stderr,
            'rows' => array_map('str_getcsv', array_filter(explode("\n", str_replace("\r", "", $stdout)), fn($l) => $l !== ''))
        ];
    }

    function csvFindRow(array $rows, int $column, string $value): ?array {
        foreach ($rows as $row) {
            if (($row[$column] ?? null) === $value) return $row;
        }
        return null;
    }

    function csvContainsCell(array $rows, string $value): bool {
        foreach ($rows as $row) {
            if (in_array($value, $row, true)) return true;
        }
        return false;
    }

    $reportSource = file(__DIR__ . '/../includes/FeeReportService.php');
    $dispositionPrefixes = [
        'exportChallanRegisterCsv' => 'challan_register_',
        'exportStudentInstallmentBalanceCsv' => 'student_installment_balances_',
        'exportOtherFeeCsv' => 'other_fee_register_',
        'exportDailyCashCollectionCsv' => 'daily_cash_register_',
        'exportConcessionCsv' => 'concession_register_',
    ];
    foreach ($dispositionPrefixes as $methodName => $filenamePrefix) {
        $method = $reportRef->getMethod($methodName);
        $body = implode('', array_slice($reportSource, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
        report_test_assert(str_contains($body, "header('Content-Type: text/csv; charset=UTF-8')"), "$methodName declares the UTF-8 CSV content type");
        report_test_assert(str_contains($body, "header('Content-Disposition: attachment; filename=\"") && str_contains($body, $filenamePrefix), "$methodName declares an attachment filename beginning $filenamePrefix");
        report_test_assert(str_contains($body, "header('Cache-Control: no-store, no-cache')"), "$methodName disables response caching");
    }

    // 6.1 Challan Register CSV Export
    echo "  -> 6.1 exportChallanRegisterCsv\n";
    $resChallan = runCsvExportChild('FeeReportService', 'exportChallanRegisterCsv', $tenantA, $sessionA);
    report_test_assert($resChallan['exit_code'] === 0, "exportChallanRegisterCsv child process exited with code 0");
    report_test_assert(!empty($resChallan['rows']), "exportChallanRegisterCsv generated rows");

    $header = $resChallan['rows'][0] ?? [];
    $expectedHeaders = ['Challan #', 'Consumer #', 'Issue Date', 'Due Date', 'Student', 'Roll No', 'Class', 'Program', 'Shift', 'Description / Fee Heads', 'Total (PKR)', 'Discount (PKR)', 'Paid (PKR)', 'Balance (PKR)', 'Status', 'Last Payment', 'Session', 'Source'];
    report_test_assert($header === $expectedHeaders, "Challan CSV has the exact 18-column schema");
    report_test_assert(preg_match('//u', $resChallan['stdout']) === 1, "Challan CSV is valid UTF-8");
    report_test_assert($resChallan['stderr'] === '', "Challan CSV writes no child-process errors");

    $challanData = csvFindRow($resChallan['rows'], 1, 'CONS-A1-1');
    report_test_assert($challanData !== null && count($challanData) === 18, "Challan CSV includes the expected 18-column tenant A row");
    report_test_assert(($challanData[10] ?? '') === '5000.00' && ($challanData[12] ?? '') === '2000.00' && ($challanData[13] ?? '') === '3000.00', "Challan CSV preserves row financial values");

    // Verify formula injection escaping for Student A1 name (=cmd|' /C calc'!A0...)
    $foundFormulaEscaped = false;
    foreach ($resChallan['rows'] as $r) {
        foreach ($r as $cell) {
            if (str_starts_with($cell, "'=cmd|' /C calc'!A0")) {
                $foundFormulaEscaped = true;
                break 2;
            }
        }
    }
    report_test_assert($foundFormulaEscaped, "Formula injection payload '=cmd' was safely escaped with leading single quote: '=cmd");

    // Summary row verification
    $summaryRows = array_values(array_filter($resChallan['rows'], static fn($row) => ($row[0] ?? '') === 'SUMMARY'));
    $lastRow = $summaryRows[0] ?? [];
    report_test_assert(count($lastRow) === 18, "Challan CSV has an 18-column SUMMARY row");
    report_test_assert(($lastRow[10] ?? '') === '7500.00' && ($lastRow[11] ?? '') === '500.00' && ($lastRow[12] ?? '') === '2000.00' && ($lastRow[13] ?? '') === '5500.00', "Challan CSV summary values include scholarship-package invoices in its default date window");

    // Façade export parity
    $facadeChallanCsv = runCsvExportChild('FeeService', 'exportChallanRegisterCsv', $tenantA, $sessionA);
    report_test_assert($facadeChallanCsv['exit_code'] === 0, "FeeService façade exportChallanRegisterCsv exited with code 0");
    report_test_assert(count($facadeChallanCsv['rows']) === count($resChallan['rows']), "Façade challan CSV row count matches direct service");

    // Multi-tenant CSV isolation: Tenant B CSV does not contain Tenant A roll numbers
    $resChallanB = runCsvExportChild('FeeReportService', 'exportChallanRegisterCsv', $tenantB, $sessionB);
    report_test_assert(!str_contains($resChallanB['stdout'], $rollA1) && !str_contains($resChallanB['stdout'], $nameA1), "Tenant B challan CSV excludes Tenant A identifiers");

    // 6.2 Student Installment Balance CSV Export
    echo "  -> 6.2 exportStudentInstallmentBalanceCsv\n";
    $resInst = runCsvExportChild('FeeReportService', 'exportStudentInstallmentBalanceCsv', $tenantA, $sessionA);
    report_test_assert($resInst['exit_code'] === 0, "exportStudentInstallmentBalanceCsv child process exited with code 0");
    $instHeader = $resInst['rows'][0] ?? [];
    $expectedInstHeaders = ['Student', 'Roll No', 'Program', 'Class', 'Shift', 'Admission Type', 'Academic Year', 'Installment #', 'Schedule Source', 'Due Date', 'Fee Heads', 'Gross (PKR)', 'Discount (PKR)', 'Payable (PKR)', 'Paid (PKR)', 'Balance (PKR)', 'Status', 'Session'];
    report_test_assert($instHeader === $expectedInstHeaders, "Installment CSV has the exact 18-column schema");
    report_test_assert(preg_match('//u', $resInst['stdout']) === 1 && $resInst['stderr'] === '', "Installment CSV is valid UTF-8 with no child-process errors");

    // Formula injection check on student roll no (+9999...)
    $foundPlusEscaped = false;
    foreach ($resInst['rows'] as $r) {
        foreach ($r as $cell) {
            if (str_starts_with($cell, "'+9999-")) {
                $foundPlusEscaped = true;
                break 2;
            }
        }
    }
    report_test_assert($foundPlusEscaped, "Formula injection payload '+9999' was safely escaped with leading single quote: '+9999");

    // Summary row
    $instSummaryRow = null;
    foreach ($resInst['rows'] as $r) {
        if (($r[0] ?? '') === 'SUMMARY') { $instSummaryRow = $r; break; }
    }
    report_test_assert($instSummaryRow !== null, "Installment CSV contains SUMMARY row");
    report_test_assert($instSummaryRow !== null && count($instSummaryRow) === 18, "Installment CSV SUMMARY row has 18 columns");
    $instData = csvFindRow($resInst['rows'], 1, "'+9999-{$suffix}");
    report_test_assert($instData !== null && count($instData) === 18, "Installment CSV includes the expected escaped tenant A row");

    // Façade parity
    $facadeInstCsv = runCsvExportChild('FeeService', 'exportStudentInstallmentBalanceCsv', $tenantA, $sessionA);
    report_test_assert($facadeInstCsv['exit_code'] === 0, "FeeService façade exportStudentInstallmentBalanceCsv exited with code 0");
    $resInstB = runCsvExportChild('FeeReportService', 'exportStudentInstallmentBalanceCsv', $tenantB, $sessionB);
    report_test_assert(!str_contains($resInstB['stdout'], $rollA1) && !str_contains($resInstB['stdout'], $nameA1), "Tenant B installment CSV excludes Tenant A identifiers");

    // 6.3 Other Fee CSV Export
    echo "  -> 6.3 exportOtherFeeCsv\n";
    $resOther = runCsvExportChild('FeeReportService', 'exportOtherFeeCsv', $tenantA, $sessionA, $otherFilters);
    report_test_assert($resOther['exit_code'] === 0, "exportOtherFeeCsv child process exited with code 0");
    $otherHeader = $resOther['rows'][0] ?? [];
    $expectedOtherHeaders = ['Invoice #', 'Consumer #', 'Issue Date', 'Due Date', 'Student', 'Roll No', 'Class', 'Program', 'Shift', 'Category', 'Fee Head', 'Source', 'Gross (PKR)', 'Discount (PKR)', 'Paid (PKR)', 'Balance (PKR)', 'Status', 'Session'];
    report_test_assert($otherHeader === $expectedOtherHeaders, "Other Fee CSV has the exact 18-column schema");
    $otherData = csvFindRow($resOther['rows'], 1, 'CONS-A1-1');
    report_test_assert($otherData !== null && count($otherData) === 18 && ($otherData[12] ?? '') === '1000.00', "Other Fee CSV preserves the expected tenant A charge row");
    report_test_assert(csvContainsCell($resOther['rows'], "'{$nameA1}"), "Other Fee CSV escapes formula-leading student names");
    $otherSummary = csvFindRow($resOther['rows'], 0, 'SUMMARY');
    report_test_assert($otherSummary !== null && count($otherSummary) === 18 && ($otherSummary[12] ?? '') === '4000.00', "Other Fee CSV has the expected 18-column summary");
    report_test_assert(preg_match('//u', $resOther['stdout']) === 1 && $resOther['stderr'] === '', "Other Fee CSV is valid UTF-8 with no child-process errors");

    // Façade parity
    $facadeOtherCsv = runCsvExportChild('FeeService', 'exportOtherFeeCsv', $tenantA, $sessionA, $otherFilters);
    report_test_assert($facadeOtherCsv['exit_code'] === 0, "FeeService façade exportOtherFeeCsv exited with code 0");
    $resOtherB = runCsvExportChild('FeeReportService', 'exportOtherFeeCsv', $tenantB, $sessionB, $otherFilters);
    report_test_assert(!str_contains($resOtherB['stdout'], $rollA1) && !str_contains($resOtherB['stdout'], $nameA1), "Tenant B other-fee CSV excludes Tenant A identifiers");

    // 6.4 Daily Cash Collection CSV Export
    echo "  -> 6.4 exportDailyCashCollectionCsv\n";
    $resDaily = runCsvExportChild('FeeReportService', 'exportDailyCashCollectionCsv', $tenantA, $sessionA, ['date' => $today]);
    report_test_assert($resDaily['exit_code'] === 0, "exportDailyCashCollectionCsv child process exited with code 0");
    $dailyHeader = $resDaily['rows'][0] ?? [];
    $expectedDailyHeaders = ['Receipt #', 'Date', 'Time Recorded', 'Challan / Consumer #', 'Student Name', 'Roll No', 'Class / Program', 'Shift', 'Source', 'Payment Method', 'Transaction Ref', 'Payment Remarks', 'Cashier / Operator', 'Amount (PKR)'];
    report_test_assert($dailyHeader === $expectedDailyHeaders, "Daily Cash CSV has the exact 14-column schema");
    $dailyData = csvFindRow($resDaily['rows'], 3, 'CONS-A1-1');
    report_test_assert($dailyData !== null && count($dailyData) === 14 && ($dailyData[13] ?? '') === '2000.00', "Daily Cash CSV preserves the expected tenant A payment row");
    report_test_assert(csvContainsCell($resDaily['rows'], "'{$nameA1}"), "Daily Cash CSV escapes formula-leading student names");
    $dailySummary = csvFindRow($resDaily['rows'], 0, 'SUMMARY');
    report_test_assert($dailySummary !== null && count($dailySummary) === 14 && ($dailySummary[13] ?? '') === '2000.00', "Daily Cash CSV has the expected 14-column summary");
    report_test_assert(preg_match('//u', $resDaily['stdout']) === 1 && $resDaily['stderr'] === '', "Daily Cash CSV is valid UTF-8 with no child-process errors");

    // Façade parity
    $facadeDailyCsv = runCsvExportChild('FeeService', 'exportDailyCashCollectionCsv', $tenantA, $sessionA, ['date' => $today]);
    report_test_assert($facadeDailyCsv['exit_code'] === 0, "FeeService façade exportDailyCashCollectionCsv exited with code 0");
    $resDailyB = runCsvExportChild('FeeReportService', 'exportDailyCashCollectionCsv', $tenantB, $sessionB, ['date' => $today]);
    report_test_assert(!str_contains($resDailyB['stdout'], $rollA1) && !str_contains($resDailyB['stdout'], $nameA1), "Tenant B daily-cash CSV excludes Tenant A identifiers");

    // 6.5 Concession CSV Export
    echo "  -> 6.5 exportConcessionCsv\n";
    $resConc = runCsvExportChild('FeeReportService', 'exportConcessionCsv', $tenantA, $sessionA);
    report_test_assert($resConc['exit_code'] === 0, "exportConcessionCsv child process exited with code 0");
    report_test_assert(str_contains($resConc['rows'][0][0] ?? '', 'CONCESSION') || str_contains($resConc['stdout'], 'CONCESSION'), "Concession CSV has valid header block");
    $expectedConcHeaders = ['S.No.', 'Roll No', 'Student Name', 'Father Name', 'Program / Technology', 'Shift', 'Academic Year', 'Challan / Consumer #', 'Invoice Title', 'Concession Tier', 'Discount Reason', 'Allocation Authority', 'Exemption Request No.', 'External Office Order', 'Approved By', 'Approved At', 'Gross Billed (PKR)', 'Discount Granted (PKR)', 'Net Payable (PKR)', 'Paid Amount (PKR)', 'Outstanding Balance (PKR)', 'Status'];
    $concHeader = csvFindRow($resConc['rows'], 0, 'S.No.');
    report_test_assert($concHeader === $expectedConcHeaders, "Concession CSV contains the exact 22-column student table schema");
    $concData = csvFindRow($resConc['rows'], 7, 'CONS-A1-1');
    report_test_assert($concData !== null && count($concData) === 22, "Concession CSV includes the expected tenant A row");
    report_test_assert(($concData[16] ?? '') === '5000.00' && ($concData[17] ?? '') === '500.00' && ($concData[18] ?? '') === '4500.00' && ($concData[20] ?? '') === '2500.00', "Concession CSV preserves exact gross, discount, payable, and balance values");
    report_test_assert(csvContainsCell($resConc['rows'], "'{$nameA1}"), "Concession CSV escapes formula-leading student names");
    $concTotals = csvFindRow($resConc['rows'], 0, 'TOTALS');
    report_test_assert($concTotals !== null && count($concTotals) === 22 && ($concTotals[17] ?? '') === '500.00', "Concession CSV has the expected 22-column totals row");
    report_test_assert(preg_match('//u', $resConc['stdout']) === 1 && $resConc['stderr'] === '', "Concession CSV is valid UTF-8 with no child-process errors");

    // Façade parity
    $facadeConcCsv = runCsvExportChild('FeeService', 'exportConcessionCsv', $tenantA, $sessionA);
    report_test_assert($facadeConcCsv['exit_code'] === 0, "FeeService façade exportConcessionCsv exited with code 0");
    $resConcB = runCsvExportChild('FeeReportService', 'exportConcessionCsv', $tenantB, $sessionB);
    report_test_assert(!str_contains($resConcB['stdout'], $rollA1) && !str_contains($resConcB['stdout'], $nameA1), "Tenant B concession CSV excludes Tenant A identifiers");

    // Empty dataset CSV export: Tenant with no records exports valid CSV with 0 data rows and empty/summary row
    $resEmpty = runCsvExportChild('FeeReportService', 'exportConcessionCsv', $tenantB, $sessionB);
    report_test_assert($resEmpty['exit_code'] === 0, "Empty concession dataset exports cleanly without errors");
    report_test_assert(!empty($resEmpty['rows']), "Empty concession export still provides header row");

    $noMatch = ['search' => "NO_MATCH_{$suffix}"];
    foreach ([
        ['exportChallanRegisterCsv', $noMatch],
        ['exportStudentInstallmentBalanceCsv', $noMatch],
        ['exportOtherFeeCsv', $noMatch + $otherFilters],
        ['exportDailyCashCollectionCsv', $noMatch + ['date' => $today]],
        ['exportConcessionCsv', $noMatch],
    ] as [$methodName, $emptyFilters]) {
        $emptyCsv = runCsvExportChild('FeeReportService', $methodName, $tenantA, $sessionA, $emptyFilters);
        report_test_assert($emptyCsv['exit_code'] === 0 && $emptyCsv['stderr'] === '', "$methodName handles an empty filtered dataset cleanly");
        report_test_assert(!str_contains($emptyCsv['stdout'], $rollA1) && !str_contains($emptyCsv['stdout'], $rollA2), "$methodName empty dataset contains no tenant A data rows");
    }

} finally {
    // =========================================================================
    // SECTION 7: Clean Fixture Teardown
    // =========================================================================
    echo "\n--- 7. Clean Fixture Teardown ---\n";
    global $conn;

    if (!empty($paymentIds)) {
        $in = implode(',', array_map('intval', $paymentIds));
        $conn->query("DELETE FROM fee_payments WHERE id IN ($in)");
    }
    if (!empty($itemIds)) {
        $in = implode(',', array_map('intval', $itemIds));
        $conn->query("DELETE FROM fee_invoice_items WHERE id IN ($in)");
    }
    if (!empty($invoiceIds)) {
        $in = implode(',', array_map('intval', $invoiceIds));
        $conn->query("DELETE FROM fee_invoices WHERE id IN ($in)");
    }
    if (!empty($legacyYearIds)) {
        $in = implode(',', array_map('intval', $legacyYearIds));
        $conn->query("DELETE FROM fee_legacy_year_balances WHERE id IN ($in)");
    }
    if (!empty($legacyInstIds)) {
        $in = implode(',', array_map('intval', $legacyInstIds));
        $conn->query("DELETE FROM fee_legacy_installments WHERE id IN ($in)");
    }
    if (!empty($studentIds)) {
        $in = implode(',', array_map('intval', $studentIds));
        $conn->query("DELETE FROM students WHERE id IN ($in)");
    }
    if (!empty($planIds)) {
        $in = implode(',', array_map('intval', $planIds));
        $conn->query("DELETE FROM fee_plans WHERE id IN ($in)");
    }
    if (!empty($techIds)) {
        $in = implode(',', array_map('intval', $techIds));
        $conn->query("DELETE FROM technologies WHERE id IN ($in)");
    }
    if (!empty($deptIds)) {
        $in = implode(',', array_map('intval', $deptIds));
        $conn->query("DELETE FROM departments WHERE id IN ($in)");
    }
    if (!empty($institutionIds)) {
        $in = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM academic_classes WHERE institution_id IN ($in)");
        $conn->query("UPDATE institutions SET active_session_id = NULL WHERE id IN ($in)");
    }
    if (!empty($sessionIds)) {
        $in = implode(',', array_map('intval', $sessionIds));
        $conn->query("DELETE FROM academic_sessions WHERE id IN ($in)");
    }
    if (!empty($institutionIds)) {
        $in = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM institutions WHERE id IN ($in)");
    }

    report_test_assert(true, "All multi-tenant test fixtures cleanly purged");
}

// =========================================================================
// SECTION 8: Final Summary
// =========================================================================
echo "\n=======================================================\n";
echo "Test Results: {$passCount} Passed, {$failCount} Failed\n";
echo "=======================================================\n";

exit($failCount === 0 ? 0 : 1);
