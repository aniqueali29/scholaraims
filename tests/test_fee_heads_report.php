<?php
/**
 * ScholarAIMS - Phase 3 Fee Heads & Other Fees Itemization Report Test Suite
 * Validates:
 * 1. Category totals are strictly institution-scoped (Multi-tenant isolation)
 * 2. Category totals are strictly session-scoped
 * 3. Billed / discount / paid / outstanding mathematically reconcile per category
 * 4. Summary totals reconcile with the sum of category rows
 * 5. Collection rate is strictly computed against net billed (Billed - Discount)
 * 6. Report explicitly declares is_line_itemized = false (honest schema contract)
 * 7. Category classification correctly segments Tuition, Other/Auxiliary, and SBTE/Board
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';

function fee_heads_test_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: " . $message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$prefix = "DEV_TEST_FH_{$suffix}_";
$institutionIds = [];
$sessionIds = [];
$studentIds = [];
$invoiceIds = [];
$paymentIds = [];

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

echo "=== Running ScholarAIMS Fee Heads & Other Fees Phase 3 Test Suite ===\n";

try {
    global $conn;

    // 1. Setup Tenant 1 and Tenant 2
    foreach ([1, 2] as $tIndex) {
        $instName = "{$prefix}Tenant_{$tIndex}";
        $instEmail = strtolower($prefix) . "tenant{$tIndex}@example.invalid";
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        if (!$stmt) {
            throw new RuntimeException("Prepare institution failed: " . $conn->error);
        }
        $stmt->bind_param('ss', $instName, $instEmail);
        $stmt->execute();
        $tId = (int)$stmt->insert_id;
        $stmt->close();
        $institutionIds[$tIndex] = $tId;

        // Active Session
        $sessName = "{$prefix}ActiveSession_{$tIndex}";
        $sStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
        $sStmt->bind_param('iss', $tId, $sessName, $sessName);
        $sStmt->execute();
        $sId = (int)$sStmt->insert_id;
        $sStmt->close();
        $sessionIds[$tIndex] = $sId;

        // Inactive / Prior Session for Tenant 1
        if ($tIndex === 1) {
            $priorSessName = "{$prefix}PriorSession_1";
            $pStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
            $pStmt->bind_param('iss', $tId, $priorSessName, $priorSessName);
            $pStmt->execute();
            $priorSId = (int)$pStmt->insert_id;
            $pStmt->close();
            $sessionIds['prior'] = $priorSId;
        }

        // Set active_session_id on institution
        $upd = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
        $upd->bind_param('ii', $sId, $tId);
        $upd->execute();
        $upd->close();
    }

    $t1Id = $institutionIds[1];
    $t2Id = $institutionIds[2];
    $s1Id = $sessionIds[1];
    $sPriorId = $sessionIds['prior'];
    $s2Id = $sessionIds[2];

    // 2. Setup Student in Tenant 1 (Active Session)
    $studStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, 'FH-101', 'Fee Heads Student', 'DAE Electrical 2nd Year', 'A', 'active')");
    $studStmt->bind_param('ii', $t1Id, $s1Id);
    $studStmt->execute();
    $stud1Id = (int)$studStmt->insert_id;
    $studentIds[] = $stud1Id;
    $studStmt->close();

    // 3. Create Invoices in Tenant 1 (September 2026):
    // Category 1: Tuition Fee Regular (Tuition & Academic)
    // Billed: 30000.00, Discount: 2000.00, Paid: 20000.00, Net: 28000.00, Balance: 8000.00
    $inv1Stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, created_at) VALUES (?, ?, ?, 'Annual Tuition Fee Regular', '2026-09-25', 30000.00, 2000.00, 20000.00, 'partial', '2026-09-02 10:00:00')");
    $inv1Stmt->bind_param('iii', $t1Id, $s1Id, $stud1Id);
    $inv1Stmt->execute();
    $inv1Id = (int)$conn->insert_id;
    $invoiceIds[] = $inv1Id;
    $inv1Stmt->close();

    // Category 2: Library & Lab Charges (Other / Auxiliary Fee)
    // Billed: 4000.00, Discount: 0.00, Paid: 4000.00, Net: 4000.00, Balance: 0.00 (Settled)
    $inv2Stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, created_at) VALUES (?, ?, ?, 'Library Membership & Lab Charges', '2026-09-25', 4000.00, 0.00, 4000.00, 'paid', '2026-09-03 11:00:00')");
    $inv2Stmt->bind_param('iii', $t1Id, $s1Id, $stud1Id);
    $inv2Stmt->execute();
    $inv2Id = (int)$conn->insert_id;
    $invoiceIds[] = $inv2Id;
    $inv2Stmt->close();

    // Category 3: SBTE Board Examination Fee (SBTE & Board Exam)
    // Billed: 2500.00, Discount: 500.00, Paid: 0.00, Net: 2000.00, Balance: 2000.00 (Unpaid)
    $inv3Stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, created_at) VALUES (?, ?, ?, 'SBTE Annual Board Exam Fee', '2026-09-25', 2500.00, 500.00, 0.00, 'unpaid', '2026-09-04 12:00:00')");
    $inv3Stmt->bind_param('iii', $t1Id, $s1Id, $stud1Id);
    $inv3Stmt->execute();
    $inv3Id = (int)$conn->insert_id;
    $invoiceIds[] = $inv3Id;
    $inv3Stmt->close();

    // 4. Inactive / Prior Session Invoice in Tenant 1 (Must be excluded when active_session_id is filtered)
    $invPriorStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, created_at) VALUES (?, ?, ?, 'Prior Session Fee', '2026-09-25', 9999.00, 0.00, 0.00, 'unpaid', '2026-09-04 12:00:00')");
    $invPriorStmt->bind_param('iii', $t1Id, $sPriorId, $stud1Id);
    $invPriorStmt->execute();
    $invPriorId = (int)$conn->insert_id;
    $invoiceIds[] = $invPriorId;
    $invPriorStmt->close();

    // 5. Tenant 2 Foreign Invoice (Must NEVER appear in Tenant 1)
    $invT2Stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, created_at) VALUES (?, ?, ?, 'Tenant 2 SBTE Exam', '2026-09-25', 88888.00, 0.00, 0.00, 'unpaid', '2026-09-04 12:00:00')");
    $dummyStud = 999999;
    $invT2Stmt->bind_param('iii', $t2Id, $s2Id, $dummyStud);
    $invT2Stmt->execute();
    $invT2Id = (int)$conn->insert_id;
    $invoiceIds[] = $invT2Id;
    $invT2Stmt->close();

    // -------------------------------------------------------------
    // RUN TESTS
    // -------------------------------------------------------------
    $report = FeeService::getPaymentReport($conn, $t1Id, $s1Id, 'custom', '2026-09-01', '2026-09-30');
    $titles = $report['invoice_titles'] ?? [];
    $summary = $report['fee_heads_summary'] ?? null;

    // Test 1: Multi-Tenant Isolation
    echo "\n--- Test 1: Multi-Tenant Isolation ---\n";
    $hasTenant2 = false;
    foreach ($titles as $it) {
        if (strpos($it['title'], 'Tenant 2') !== false || abs($it['total_billed'] - 88888.00) < 0.01) {
            $hasTenant2 = true;
        }
    }
    fee_heads_test_assert(!$hasTenant2, "Tenant 2 invoice leaked into Tenant 1 fee heads report");
    recordPass("Tenant 1 fee heads report strictly isolates data and excludes foreign Tenant 2 invoices");

    // Test 2: Session Scoping
    echo "\n--- Test 2: Session Scoping ---\n";
    $hasPriorSession = false;
    foreach ($titles as $it) {
        if (strpos($it['title'], 'Prior Session') !== false || abs($it['total_billed'] - 9999.00) < 0.01) {
            $hasPriorSession = true;
        }
    }
    fee_heads_test_assert(!$hasPriorSession, "Prior session invoice leaked into active session fee heads report");
    recordPass("Session scoping strictly enforced: invoices from inactive/prior sessions are excluded");

    // Test 3: Mathematical Reconciliation per Category
    echo "\n--- Test 3: Mathematical Reconciliation per Category ---\n";
    fee_heads_test_assert(count($titles) === 3, "Expected 3 distinct fee categories, got " . count($titles));

    $tuitionRow = null;
    $auxRow = null;
    $sbteRow = null;
    foreach ($titles as $it) {
        if (strpos($it['title'], 'Tuition') !== false) $tuitionRow = $it;
        if (strpos($it['title'], 'Library') !== false) $auxRow = $it;
        if (strpos($it['title'], 'SBTE') !== false) $sbteRow = $it;
    }

    fee_heads_test_assert($tuitionRow !== null, "Tuition category row missing");
    fee_heads_test_assert($auxRow !== null, "Auxiliary category row missing");
    fee_heads_test_assert($sbteRow !== null, "SBTE category row missing");

    // Tuition row checks: Billed=30000, Disc=2000, Net=28000, Paid=20000, Balance=8000, Rate=20000/28000=71.4%
    fee_heads_test_assert(abs($tuitionRow['total_billed'] - 30000.00) < 0.01, "Tuition total_billed mismatch");
    fee_heads_test_assert(abs($tuitionRow['total_discount'] - 2000.00) < 0.01, "Tuition total_discount mismatch");
    fee_heads_test_assert(abs($tuitionRow['net_billed'] - 28000.00) < 0.01, "Tuition net_billed mismatch");
    fee_heads_test_assert(abs($tuitionRow['total_paid'] - 20000.00) < 0.01, "Tuition total_paid mismatch");
    fee_heads_test_assert(abs($tuitionRow['balance'] - 8000.00) < 0.01, "Tuition balance mismatch");
    fee_heads_test_assert(abs($tuitionRow['collection_rate'] - 71.4) < 0.1, "Tuition collection_rate expected 71.4%, got {$tuitionRow['collection_rate']}%");
    recordPass("Tuition category: gross (30000) - discount (2000) = net (28000), paid (20000) -> balance (8000), rate (71.4%)");

    // Auxiliary row checks: Billed=4000, Disc=0, Net=4000, Paid=4000, Balance=0, Rate=100.0%
    fee_heads_test_assert(abs($auxRow['net_billed'] - 4000.00) < 0.01, "Auxiliary net_billed mismatch");
    fee_heads_test_assert(abs($auxRow['total_paid'] - 4000.00) < 0.01, "Auxiliary total_paid mismatch");
    fee_heads_test_assert(abs($auxRow['balance'] - 0.00) < 0.01, "Auxiliary balance mismatch");
    fee_heads_test_assert(abs($auxRow['collection_rate'] - 100.0) < 0.1, "Auxiliary collection_rate expected 100.0%, got {$auxRow['collection_rate']}%");
    recordPass("Auxiliary category: net (4000), paid (4000) -> settled balance (0.00), rate (100.0%)");

    // SBTE row checks: Billed=2500, Disc=500, Net=2000, Paid=0, Balance=2000, Rate=0.0%
    fee_heads_test_assert(abs($sbteRow['net_billed'] - 2000.00) < 0.01, "SBTE net_billed mismatch");
    fee_heads_test_assert(abs($sbteRow['total_paid'] - 0.00) < 0.01, "SBTE total_paid mismatch");
    fee_heads_test_assert(abs($sbteRow['balance'] - 2000.00) < 0.01, "SBTE balance mismatch");
    fee_heads_test_assert(abs($sbteRow['collection_rate'] - 0.0) < 0.1, "SBTE collection_rate expected 0.0%, got {$sbteRow['collection_rate']}%");
    recordPass("SBTE category: gross (2500) - disc (500) = net (2000), paid (0) -> balance (2000), rate (0.0%)");

    // Test 4: Summary Totals Reconciliation
    echo "\n--- Test 4: Summary Totals Reconciliation ---\n";
    fee_heads_test_assert($summary !== null, "fee_heads_summary key missing from report");
    // Gross = 30000 + 4000 + 2500 = 36500
    fee_heads_test_assert(abs($summary['total_billed'] - 36500.00) < 0.01, "Summary total_billed expected 36500.00, got {$summary['total_billed']}");
    // Disc = 2000 + 500 = 2500
    fee_heads_test_assert(abs($summary['total_discount'] - 2500.00) < 0.01, "Summary total_discount expected 2500.00, got {$summary['total_discount']}");
    // Net = 36500 - 2500 = 34000
    fee_heads_test_assert(abs($summary['net_billed'] - 34000.00) < 0.01, "Summary net_billed expected 34000.00, got {$summary['net_billed']}");
    // Paid = 20000 + 4000 = 24000
    fee_heads_test_assert(abs($summary['total_paid'] - 24000.00) < 0.01, "Summary total_paid expected 24000.00, got {$summary['total_paid']}");
    // Balance = 34000 - 24000 = 10000
    fee_heads_test_assert(abs($summary['total_balance'] - 10000.00) < 0.01, "Summary total_balance expected 10000.00, got {$summary['total_balance']}");
    // Rate = 24000 / 34000 = 70.6%
    fee_heads_test_assert(abs($summary['collection_rate'] - 70.6) < 0.1, "Summary collection_rate expected 70.6%, got {$summary['collection_rate']}%");
    recordPass("Fee heads summary totals reconcile: Gross (36500) - Disc (2500) = Net (34000), Paid (24000), Balance (10000), Rate (70.6%)");

    // Test 5: Category Classification Tags
    echo "\n--- Test 5: Category Classification Tags ---\n";
    fee_heads_test_assert($tuitionRow['category_type'] === 'tuition_academic', "Tuition category_type expected 'tuition_academic', got {$tuitionRow['category_type']}");
    fee_heads_test_assert($auxRow['category_type'] === 'other_auxiliary', "Auxiliary category_type expected 'other_auxiliary', got {$auxRow['category_type']}");
    fee_heads_test_assert($sbteRow['category_type'] === 'sbte_board', "SBTE category_type expected 'sbte_board', got {$sbteRow['category_type']}");
    recordPass("Category classifications cleanly segmented: Tuition -> tuition_academic, Library/Lab -> other_auxiliary, SBTE Exam -> sbte_board");

    // Test 6: Schema Honesty Assertion
    echo "\n--- Test 6: Schema Honesty Assertion ---\n";
    fee_heads_test_assert($summary['is_line_itemized'] === false, "Report must declare is_line_itemized = false when relational line items are not present");
    recordPass("Report explicitly declares is_line_itemized = false (honest schema contract)");

} catch (Throwable $e) {
    recordFail("Unexpected exception in Fee Heads test suite", $e->getMessage() . "\n" . $e->getTraceAsString());
} finally {
    // Teardown test data
    if (!empty($invoiceIds)) {
        $in = implode(',', array_map('intval', $invoiceIds));
        $conn->query("DELETE FROM fee_invoices WHERE id IN ({$in})");
    }
    if (!empty($studentIds)) {
        $in = implode(',', array_map('intval', $studentIds));
        $conn->query("DELETE FROM students WHERE id IN ({$in})");
    }
    if (!empty($institutionIds)) {
        $in = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ({$in})");
        $conn->query("DELETE FROM institutions WHERE id IN ({$in})");
    }
}

echo "\n=======================================================\n";
echo "Test Results: {$passCount} Passed, {$failCount} Failed\n";
echo "=======================================================\n";

exit($exitCode);
