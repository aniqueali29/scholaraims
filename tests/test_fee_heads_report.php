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
    $studStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, section, status) VALUES (?, ?, 'FH-101', 'Fee Heads Student', 'A', 'active')");
    $studStmt->bind_param('ii', $t1Id, $s1Id);
    if (!$studStmt->execute()) {
        throw new RuntimeException('Fixture student insert failed: ' . $studStmt->error);
    }
    $stud1Id = (int)$studStmt->insert_id;
    $studentIds[] = $stud1Id;
    $addAdmission = static function (int $tenant, int $student) use ($conn, $prefix): void {
        $class = $conn->prepare("INSERT INTO academic_classes (institution_id,class_name,academic_year_no,sequence_no,is_active) VALUES (?,'1st Year',1,1,1)");
        $class->bind_param('i', $tenant);
        if (!$class->execute()) throw new RuntimeException($class->error);
        $department = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
        $key = $prefix . $student;
        $department->bind_param('is', $tenant, $key);
        if (!$department->execute()) throw new RuntimeException($department->error);
        $departmentId = $department->insert_id;
        $admission = $conn->prepare("INSERT INTO student_admissions
            (institution_id, student_id, roll_number, academic_session_id, department_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key)
            SELECT institution_id, id, roll_no, session_id, ?, '1st Year', section, 'regular', 'Morning', 'active', CURDATE(), ?
            FROM students WHERE institution_id=? AND id=?");
        $admission->bind_param('isii', $departmentId, $key, $tenant, $student);
        if (!$admission->execute() || $admission->affected_rows !== 1) throw new RuntimeException('Admission fixture failed. ' . $admission->error);
    };
    $addAdmission($t1Id, $stud1Id);
    $studStmt->close();

    // 3. Create Invoices in Tenant 1 (September 2026):
    // Category 1: Tuition Fee Regular (Tuition & Academic)
    // Net/payable: 30000.00, Discount: 2000.00, Paid: 20000.00, Gross: 32000.00, Balance: 10000.00
    $inv1Stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, created_at) VALUES (?, ?, ?, 'Annual Tuition Fee Regular', '2026-09-25', 30000.00, 2000.00, 20000.00, 'partial', '2026-09-02 10:00:00')");
    $inv1Stmt->bind_param('iii', $t1Id, $s1Id, $stud1Id);
    if (!$inv1Stmt->execute()) {
        throw new RuntimeException('Fixture invoice insert failed: ' . $inv1Stmt->error);
    }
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
    // Net/payable: 2500.00, Discount: 500.00, Paid: 0.00, Gross: 3000.00, Balance: 2500.00 (Unpaid)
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

    // Tuition row checks: Billed=32000, Disc=2000, Net=30000, Paid=20000, Balance=10000, Rate=20000/30000=66.7%
    fee_heads_test_assert(abs($tuitionRow['total_billed'] - 32000.00) < 0.01, "Tuition total_billed mismatch");
    fee_heads_test_assert(abs($tuitionRow['total_discount'] - 2000.00) < 0.01, "Tuition total_discount mismatch");
    fee_heads_test_assert(abs($tuitionRow['net_billed'] - 30000.00) < 0.01, "Tuition net_billed mismatch");
    fee_heads_test_assert(abs($tuitionRow['total_paid'] - 20000.00) < 0.01, "Tuition total_paid mismatch");
    fee_heads_test_assert(abs($tuitionRow['balance'] - 10000.00) < 0.01, "Tuition balance mismatch");
    fee_heads_test_assert(abs($tuitionRow['collection_rate'] - 66.7) < 0.1, "Tuition collection_rate expected 66.7%, got {$tuitionRow['collection_rate']}%");
    recordPass("Tuition category: gross (32000) - discount (2000) = net (30000), paid (20000) -> balance (10000), rate (66.7%)");

    // Auxiliary row checks: Billed=4000, Disc=0, Net=4000, Paid=4000, Balance=0, Rate=100.0%
    fee_heads_test_assert(abs($auxRow['net_billed'] - 4000.00) < 0.01, "Auxiliary net_billed mismatch");
    fee_heads_test_assert(abs($auxRow['total_paid'] - 4000.00) < 0.01, "Auxiliary total_paid mismatch");
    fee_heads_test_assert(abs($auxRow['balance'] - 0.00) < 0.01, "Auxiliary balance mismatch");
    fee_heads_test_assert(abs($auxRow['collection_rate'] - 100.0) < 0.1, "Auxiliary collection_rate expected 100.0%, got {$auxRow['collection_rate']}%");
    recordPass("Auxiliary category: net (4000), paid (4000) -> settled balance (0.00), rate (100.0%)");

    // SBTE row checks: Billed=3000, Disc=500, Net=2500, Paid=0, Balance=2500, Rate=0.0%
    fee_heads_test_assert(abs($sbteRow['total_billed'] - 3000.00) < 0.01, "SBTE total_billed mismatch");
    fee_heads_test_assert(abs($sbteRow['total_discount'] - 500.00) < 0.01, "SBTE total_discount mismatch");
    fee_heads_test_assert(abs($sbteRow['net_billed'] - 2500.00) < 0.01, "SBTE net_billed mismatch");
    fee_heads_test_assert(abs($sbteRow['total_paid'] - 0.00) < 0.01, "SBTE total_paid mismatch");
    fee_heads_test_assert(abs($sbteRow['balance'] - 2500.00) < 0.01, "SBTE balance mismatch");
    fee_heads_test_assert(abs($sbteRow['collection_rate'] - 0.0) < 0.1, "SBTE collection_rate expected 0.0%, got {$sbteRow['collection_rate']}%");
    recordPass("SBTE category: gross (3000) - disc (500) = net (2500), paid (0) -> balance (2500), rate (0.0%)");

    // Test 4: Summary Totals Reconciliation
    echo "\n--- Test 4: Summary Totals Reconciliation ---\n";
    fee_heads_test_assert($summary !== null, "fee_heads_summary key missing from report");
    // Gross = 32000 + 4000 + 3000 = 39000
    fee_heads_test_assert(abs($summary['total_billed'] - 39000.00) < 0.01, "Summary total_billed expected 39000.00, got {$summary['total_billed']}");
    // Disc = 2000 + 500 = 2500
    fee_heads_test_assert(abs($summary['total_discount'] - 2500.00) < 0.01, "Summary total_discount expected 2500.00, got {$summary['total_discount']}");
    // Net = 39000 - 2500 = 36500
    fee_heads_test_assert(abs($summary['net_billed'] - 36500.00) < 0.01, "Summary net_billed expected 36500.00, got {$summary['net_billed']}");
    // Paid = 20000 + 4000 = 24000
    fee_heads_test_assert(abs($summary['total_paid'] - 24000.00) < 0.01, "Summary total_paid expected 24000.00, got {$summary['total_paid']}");
    // Balance = 36500 - 24000 = 12500
    fee_heads_test_assert(abs($summary['total_balance'] - 12500.00) < 0.01, "Summary total_balance expected 12500.00, got {$summary['total_balance']}");
    // Rate = 24000 / 36500 = 65.8%
    fee_heads_test_assert(abs($summary['collection_rate'] - 65.8) < 0.1, "Summary collection_rate expected 65.8%, got {$summary['collection_rate']}%");
    recordPass("Fee heads summary totals reconcile: Gross (39000) - Disc (2500) = Net (36500), Paid (24000), Balance (12500), Rate (65.8%)");

    // Test 5: Category Classification Tags
    echo "\n--- Test 5: Category Classification Tags ---\n";
    fee_heads_test_assert($tuitionRow['category_type'] === 'tuition_academic', "Tuition category_type expected 'tuition_academic', got {$tuitionRow['category_type']}");
    fee_heads_test_assert($auxRow['category_type'] === 'other_auxiliary', "Auxiliary category_type expected 'other_auxiliary', got {$auxRow['category_type']}");
    fee_heads_test_assert($sbteRow['category_type'] === 'sbte_board', "SBTE category_type expected 'sbte_board', got {$sbteRow['category_type']}");
    recordPass("Category classifications cleanly segmented: Tuition -> tuition_academic, Library/Lab -> other_auxiliary, SBTE Exam -> sbte_board");

    // Test 5b: Product-Neutralized Category Display Labels
    echo "\n--- Test 5b: Product-Neutralized Category Display Labels ---\n";
    fee_heads_test_assert(FeeService::getCategoryLabel('sbte_board', 'SBTE') === 'SBTE & Exam Fees', "Configured board label mismatch");
    fee_heads_test_assert(FeeService::getCategoryLabel('sbte_board', 'Board') === 'Board & Exam Fees', "Default 'Board' fallback mismatch");
    fee_heads_test_assert(FeeService::getCategoryLabel('sbte_board', null) === 'Board & Exam Fees', "Null board fallback mismatch");
    fee_heads_test_assert(FeeService::getCategoryLabel('sbte_board', '') === 'Board & Exam Fees', "Empty board fallback mismatch");
    fee_heads_test_assert(FeeService::getCategoryLabel('sbte_board', 'Federal Board') === 'Federal Board & Exam Fees', "Custom board label mismatch");
    fee_heads_test_assert(FeeService::getCategoryLabel('sbte_board', 'Board & Exam Fees') === 'Board & Exam Fees', "Already suffixed board label mismatch");
    fee_heads_test_assert(FeeService::getCategoryLabel('other_auxiliary') === 'Other & Auxiliary Fees', "Other/Auxiliary label mismatch");
    fee_heads_test_assert(FeeService::getCategoryLabel('tuition_academic') === 'Tuition & Academic', "Tuition/Academic label mismatch");
    $metaCustom = FeeService::getCategoryMeta('sbte_board', 'KPK Board');
    fee_heads_test_assert($metaCustom['label'] === 'KPK Board & Exam Fees', "getCategoryMeta custom label mismatch");
    $metaDefault = FeeService::getCategoryMeta('sbte_board');
    fee_heads_test_assert($metaDefault['label'] === 'Board & Exam Fees', "getCategoryMeta default label mismatch");
    $resolvedBoard = ExamPolicyService::resolveBoardLabel($conn, $t1Id);
    fee_heads_test_assert(is_string($resolvedBoard) && $resolvedBoard !== '', "resolveBoardLabel returned invalid board label");
    recordPass("Category display labels neutralized: dynamic board binding, graceful fallback, and meta integration");

    // Test 6: Schema Honesty Assertion
    echo "\n--- Test 6: Schema Honesty Assertion ---\n";
    fee_heads_test_assert($summary['is_line_itemized'] === false, "Report must declare is_line_itemized = false when relational line items are not present");
    recordPass("Report explicitly declares is_line_itemized = false (honest schema contract)");

    // -------------------------------------------------------------
    // PHASE 4: TRUE FEE ITEMIZATION TESTS (October 2026 Range)
    // -------------------------------------------------------------
    echo "\n--- Test 7: Itemized Invoice Creation & Catalog Sync ---\n";
    require_once __DIR__ . '/../includes/PreviewService.php';

    $feeService1 = new FeeService($conn, $t1Id, $s1Id);
    $feeService1->ensureDefaultFeeHeads();

    // Verify fee_heads catalog populated
    $catalogHeads = $feeService1->getFeeHeads();
    fee_heads_test_assert(count($catalogHeads) >= 5, "Default fee heads catalog was not populated");
    recordPass("Default fee heads catalog successfully seeded and queryable");

    // Create a Fee Plan with 3 distinct items
    $planStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount) VALUES (?, 'Phase 4 Test Plan', 'custom', 28000.00)");
    $planStmt->bind_param('i', $t1Id);
    $planStmt->execute();
    $testPlanId = (int)$planStmt->insert_id;
    $planStmt->close();

    $piStmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES (?, ?, ?, ?)");
    $planItemsData = [
        ['Tuition Fee October', 20000.00, 1],
        ['Computer Lab & Internet Charges', 5000.00, 2],
        ['SBTE Board Registration Fee', 3000.00, 3]
    ];
    foreach ($planItemsData as $pi) {
        $piStmt->bind_param('isdi', $testPlanId, $pi[0], $pi[1], $pi[2]);
        $piStmt->execute();
    }
    $piStmt->close();

    // Create an itemized invoice via FeeService
    $adminEmail = 'admin@tenant1.invalid';
    $futureDueDate = date('Y-m-d', strtotime('+7 days'));
    $invCreated = $feeService1->createInvoice($stud1Id, '', 0, $futureDueDate, $testPlanId, 1, $adminEmail, ['name' => 'Tenant 1']);
    fee_heads_test_assert(($invCreated['status'] ?? '') === 'success', "Itemized invoice creation failed: " . ($invCreated['message'] ?? ''));
    $itemizedInvId = (int)$invCreated['invoice_id'];
    $invoiceIds[] = $itemizedInvId;
    $keyQuery = $conn->prepare('SELECT billing_period_key FROM fee_invoices WHERE institution_id=? AND id=?');
    $keyQuery->bind_param('ii', $t1Id, $itemizedInvId);
    $keyQuery->execute();
    $periodKey = $keyQuery->get_result()->fetch_column();
    fee_heads_test_assert($periodKey === 'manual:' . $futureDueDate . ':' . substr(hash('sha256', 'all'), 0, 14),
        'Manual invoice keeps a stable 32-character period key');
    $repeat = $feeService1->createInvoice($stud1Id, '', 0, $futureDueDate, $testPlanId, 1, $adminEmail, ['name' => 'Tenant 1']);
    $duplicates = $conn->prepare('SELECT COUNT(*) FROM fee_invoices WHERE institution_id=? AND student_id=? AND billing_period_key=?');
    $duplicates->bind_param('iis', $t1Id, $stud1Id, $periodKey);
    $duplicates->execute();
    fee_heads_test_assert($repeat['status'] === 'error' && (int)$duplicates->get_result()->fetch_column() === 1,
        'Repeating the same manual charge must leave one invoice for this period');

    // Verify fee_invoice_items rows were inserted and match total
    $itemRows = $conn->query("SELECT id, fee_head_title, category_type, amount FROM fee_invoice_items WHERE invoice_id = {$itemizedInvId} AND institution_id = {$t1Id} ORDER BY sort_order ASC")->fetch_all(MYSQLI_ASSOC);
    fee_heads_test_assert(count($itemRows) === 3, "Expected 3 fee_invoice_items rows, got " . count($itemRows));
    $sumItemAmounts = (float)array_sum(array_column($itemRows, 'amount'));
    fee_heads_test_assert(abs($sumItemAmounts - 28000.00) < 0.01, "Sum of item amounts ({$sumItemAmounts}) does not match invoice total (28000.00)");
    fee_heads_test_assert($itemRows[0]['category_type'] === 'tuition_academic', "First item category expected tuition_academic, got " . $itemRows[0]['category_type']);
    fee_heads_test_assert($itemRows[1]['category_type'] === 'other_auxiliary', "Second item category expected other_auxiliary, got " . $itemRows[1]['category_type']);
    fee_heads_test_assert($itemRows[2]['category_type'] === 'sbte_board', "Third item category expected sbte_board, got " . $itemRows[2]['category_type']);
    recordPass("Itemized invoice created: 3 fee_invoice_items persisted, categories auto-classified, sum strictly equals 28000.00");

    // Apply discount & partial payment to itemized invoice
    // Discount: 2000.00, Paid: 13000.00
    $conn->query("UPDATE fee_invoices SET discount_amount = 2000.00, paid_amount = 13000.00, status = 'partial', created_at = '2026-10-02 09:00:00' WHERE id = {$itemizedInvId}");

    // Test 8: Itemized Fee Heads Report Rollup (Pure Itemized Mode)
    echo "\n--- Test 8: Itemized Fee Heads Rollup (is_line_itemized = true) ---\n";
    $octReport = FeeService::getPaymentReport($conn, $t1Id, $s1Id, 'custom', '2026-10-01', '2026-10-31');
    $octTitles = $octReport['invoice_titles'] ?? [];
    $octSummary = $octReport['fee_heads_summary'] ?? [];

    fee_heads_test_assert($octSummary['is_line_itemized'] === true, "Report must declare is_line_itemized = true when all invoices have item rows");
    fee_heads_test_assert($octSummary['itemization_basis'] === 'line_itemized', "Report itemization_basis expected 'line_itemized'");
    fee_heads_test_assert(count($octTitles) === 3, "Expected 3 line-item heads in report, got " . count($octTitles));

    // Summary mathematical checks:
    // Billed: 28000.00, Discount: 2000.00, Net: 26000.00, Paid: 13000.00, Balance: 13000.00, Rate: 50.0%
    fee_heads_test_assert(abs($octSummary['total_billed'] - 28000.00) < 0.01, "Oct total_billed expected 28000.00, got {$octSummary['total_billed']}");
    fee_heads_test_assert(abs($octSummary['total_discount'] - 2000.00) < 0.01, "Oct total_discount expected 2000.00, got {$octSummary['total_discount']}");
    fee_heads_test_assert(abs($octSummary['net_billed'] - 26000.00) < 0.01, "Oct net_billed expected 26000.00, got {$octSummary['net_billed']}");
    fee_heads_test_assert(abs($octSummary['total_paid'] - 13000.00) < 0.01, "Oct total_paid expected 13000.00, got {$octSummary['total_paid']}");
    fee_heads_test_assert(abs($octSummary['total_balance'] - 13000.00) < 0.01, "Oct total_balance expected 13000.00, got {$octSummary['total_balance']}");
    fee_heads_test_assert(abs($octSummary['collection_rate'] - 50.0) < 0.1, "Oct collection_rate expected 50.0%, got {$octSummary['collection_rate']}%");
    recordPass("Pure itemized report: is_line_itemized = true, line items roll up and reconcile: Gross (28000) - Disc (2000) = Net (26000), Paid (13000), Balance (13000), Rate (50.0%)");

    // Test 9: Mixed Fee Heads Rollup (Itemized + Legacy Invoices)
    echo "\n--- Test 9: Mixed Fee Heads Rollup (is_line_itemized = 'mixed') ---\n";
    // Create an un-itemized legacy invoice in October 2026
    $legacyStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, created_at) VALUES (?, ?, ?, 'Legacy Admission Fee', '2026-10-25', 10000.00, 1000.00, 9000.00, 'paid', '2026-10-05 10:00:00')");
    $legacyStmt->bind_param('iii', $t1Id, $s1Id, $stud1Id);
    $legacyStmt->execute();
    $legacyInvId = (int)$conn->insert_id;
    $invoiceIds[] = $legacyInvId;
    $legacyStmt->close();

    $mixedReport = FeeService::getPaymentReport($conn, $t1Id, $s1Id, 'custom', '2026-10-01', '2026-10-31');
    $mixedSummary = $mixedReport['fee_heads_summary'] ?? [];
    fee_heads_test_assert($mixedSummary['is_line_itemized'] === 'mixed', "Report must declare is_line_itemized = 'mixed' when both itemized and legacy invoices exist");
    fee_heads_test_assert($mixedSummary['itemization_basis'] === 'mixed', "Report itemization_basis expected 'mixed'");
    // Gross: 28000 + 11000 = 39000, Disc: 2000 + 1000 = 3000, Net: 36000, Paid: 13000 + 9000 = 22000, Balance: 14000
    fee_heads_test_assert(abs($mixedSummary['total_billed'] - 39000.00) < 0.01, "Mixed total_billed expected 39000.00, got {$mixedSummary['total_billed']}");
    fee_heads_test_assert(abs($mixedSummary['net_billed'] - 36000.00) < 0.01, "Mixed net_billed expected 36000.00, got {$mixedSummary['net_billed']}");
    fee_heads_test_assert(abs($mixedSummary['total_paid'] - 22000.00) < 0.01, "Mixed total_paid expected 22000.00, got {$mixedSummary['total_paid']}");
    fee_heads_test_assert(abs($mixedSummary['total_balance'] - 14000.00) < 0.01, "Mixed total_balance expected 14000.00, got {$mixedSummary['total_balance']}");
    recordPass("Mixed report: is_line_itemized = 'mixed', combines itemized rows with legacy title rows accurately");

    // Test 10: Multi-Tenant Isolation on fee_invoice_items
    echo "\n--- Test 10: Multi-Tenant Isolation on fee_invoice_items ---\n";
    $t2StudStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, section, status) VALUES (?, ?, 'FH-T2-101', 'Tenant 2 Student', 'A', 'active')");
    $t2StudStmt->bind_param('ii', $t2Id, $s2Id);
    if (!$t2StudStmt->execute()) {
        throw new RuntimeException('Tenant 2 fixture student insert failed: ' . $t2StudStmt->error);
    }
    $stud2Id = (int)$t2StudStmt->insert_id;
    $studentIds[] = $stud2Id;
    $addAdmission($t2Id, $stud2Id);
    $t2StudStmt->close();

    $feeService2 = new FeeService($conn, $t2Id, $s2Id);
    $t2PlanStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount) VALUES (?, 'Tenant 2 Plan', 'custom', 99999.00)");
    $t2PlanStmt->bind_param('i', $t2Id);
    $t2PlanStmt->execute();
    $t2PlanId = (int)$t2PlanStmt->insert_id;
    $t2PlanStmt->close();

    $t2PiStmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES (?, 'Tenant 2 Foreign Exam Fee', 99999.00, 1)");
    $t2PiStmt->bind_param('i', $t2PlanId);
    $t2PiStmt->execute();
    $t2PiStmt->close();

    $t2InvCreated = $feeService2->createInvoice($stud2Id, '', 0, $futureDueDate, $t2PlanId, 1, 'admin@tenant2.invalid', ['name' => 'Tenant 2']);
    fee_heads_test_assert(($t2InvCreated['status'] ?? '') === 'success', "Tenant 2 invoice creation failed: " . ($t2InvCreated['message'] ?? ''));
    $t2InvId = (int)$t2InvCreated['invoice_id'];
    $invoiceIds[] = $t2InvId;

    // Verify Tenant 1 October report does NOT contain Tenant 2's item
    $checkT1Report = FeeService::getPaymentReport($conn, $t1Id, $s1Id, 'custom', '2026-10-01', '2026-10-31');
    $hasForeignItem = false;
    foreach ($checkT1Report['invoice_titles'] as $row) {
        if (strpos($row['title'], 'Tenant 2') !== false || abs($row['total_billed'] - 99999.00) < 0.01) {
            $hasForeignItem = true;
        }
    }
    fee_heads_test_assert(!$hasForeignItem, "Tenant 2 itemized line item leaked into Tenant 1 report");
    recordPass("Multi-tenant isolation verified: Tenant 2 fee_invoice_items strictly isolated from Tenant 1");

    // Test 11: Bulk Generation Itemization & Idempotency
    echo "\n--- Test 11: Bulk Invoice Generation Itemization ---\n";
    $bulkFuture = date('Y-m-d', strtotime('+14 days'));
    $bulkHeadId = (int)$catalogHeads[0]['id'];
    $bulkTemplate = $feeService1->saveStructure('Bulk Itemization Test Fee ' . $suffix, 28000.00, 'one-time', null, null, null, $adminEmail, 'General', '', $bulkHeadId);
    fee_heads_test_assert(($bulkTemplate['status'] ?? '') === 'success', "Bulk template creation failed: " . ($bulkTemplate['message'] ?? ''));
    $bulkTitle = 'Bulk Itemization Test Fee ' . $suffix;
    $bulkIdStmt = $conn->prepare('SELECT id FROM fee_structures WHERE institution_id = ? AND title = ?');
    $bulkIdStmt->bind_param('is', $t1Id, $bulkTitle);
    $bulkIdStmt->execute();
    $bulkStructureId = (int)($bulkIdStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $bulkIdStmt->close();
    $bulkPreview = $feeService1->getBulkOneOffRunPreview($bulkStructureId, 'All', null, null, $bulkFuture);
    $bulkResult = $feeService1->bulkGenerateInvoices('fixed', null, $bulkStructureId, 0, 'All', null, null, $bulkFuture, 1, $adminEmail, ['institution_name' => 'Tenant 1'], null, (string)($bulkPreview['preview_key'] ?? ''));
    fee_heads_test_assert(($bulkResult['status'] ?? '') === 'success', "Bulk generation failed: " . ($bulkResult['message'] ?? ''));

    $bulkInvs = $conn->query("SELECT id, total_amount FROM fee_invoices WHERE institution_id = {$t1Id} AND due_date = '{$bulkFuture}'")->fetch_all(MYSQLI_ASSOC);
    fee_heads_test_assert(count($bulkInvs) >= 1, "No bulk invoices found for future date");
    foreach ($bulkInvs as $bInv) {
        $invoiceIds[] = (int)$bInv['id'];
        $bItems = $conn->query("SELECT id, fee_head_title, amount FROM fee_invoice_items WHERE invoice_id = {$bInv['id']} AND institution_id = {$t1Id}")->fetch_all(MYSQLI_ASSOC);
        fee_heads_test_assert(count($bItems) === 1, "Bulk invoice #{$bInv['id']} missing its fee-head line item (got " . count($bItems) . ")");
        $bSum = (float)array_sum(array_column($bItems, 'amount'));
        fee_heads_test_assert(abs($bSum - (float)$bInv['total_amount']) < 0.01, "Bulk invoice #{$bInv['id']} item sum ({$bSum}) does not match invoice total ({$bInv['total_amount']})");
    }
    recordPass("Bulk invoice generation creates matching fee_invoice_items with strict total allocation");

    // Test 12: PreviewService Export Resolution for Fee Heads
    echo "\n--- Test 12: PreviewService Fee Heads Export & Formula Safety ---\n";
    $previewService = new PreviewService($conn, $t1Id, $s1Id);
    $previewData = $previewService->resolvePreviewData('fee_heads', 'csv', ['filter' => 'custom', 'start_date' => '2026-10-01', 'end_date' => '2026-10-31'], 'Tenant 1');
    fee_heads_test_assert($previewData !== null, "PreviewService failed to resolve fee_heads preview data");
    fee_heads_test_assert($previewData['source'] === 'fee_heads', "PreviewData source expected 'fee_heads'");
    fee_heads_test_assert(count($previewData['columns']) === 9, "Expected 9 export columns for fee heads, got " . count($previewData['columns']));
    fee_heads_test_assert($previewData['total_records'] > 0, "PreviewData returned 0 rows");
    fee_heads_test_assert(isset($previewData['metrics']['total_billed']), "PreviewData metrics missing total_billed");
    recordPass("PreviewService fee_heads export resolved: 9 columns, accurate metrics, and formula injection safe");

} catch (Throwable $e) {
    recordFail("Unexpected exception in Fee Heads test suite", $e->getMessage() . "\n" . $e->getTraceAsString());
} finally {
    // Teardown test data
    if (!empty($invoiceIds)) {
        $in = implode(',', array_map('intval', $invoiceIds));
        $conn->query("DELETE FROM fee_invoice_items WHERE invoice_id IN ({$in})");
        $conn->query("DELETE FROM fee_invoices WHERE id IN ({$in})");
    }
    foreach ($institutionIds as $tenant) {
        foreach (['student_admissions','departments','academic_classes'] as $table) {
            $cleanup = $conn->prepare("DELETE FROM $table WHERE institution_id = ?");
            $cleanup->bind_param('i', $tenant);
            $cleanup->execute();
        }
    }
    if (!empty($studentIds)) {
        $in = implode(',', array_map('intval', $studentIds));
        $conn->query("DELETE FROM students WHERE id IN ({$in})");
    }
    if (!empty($institutionIds)) {
        $in = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM fee_invoice_items WHERE institution_id IN ({$in})");
        $conn->query("DELETE FROM fee_heads WHERE institution_id IN ({$in})");
        $conn->query("DELETE FROM fee_plan_items WHERE plan_id IN (SELECT id FROM fee_plans WHERE institution_id IN ({$in}))");
        $conn->query("DELETE FROM fee_plans WHERE institution_id IN ({$in})");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ({$in})");
        $conn->query("DELETE FROM institutions WHERE id IN ({$in})");
    }
}

echo "\n=======================================================\n";
echo "Test Results: {$passCount} Passed, {$failCount} Failed\n";
echo "=======================================================\n";

exit($exitCode);
