<?php
/**
 * ScholarAIMS - Phase 4.3 Finance & Fee Reconciliation Automated Test Suite
 * 
 * Tests end-to-end fee lifecycle:
 * - Fee plan creation with line items and automatic total rollup
 * - Student fee plan assignment with tenant isolation
 * - Bulk and single invoice generation
 * - Discounts, split installments, and late fee auto-penalties
 * - Multi-tier payments (cash, bank, online) and payment voids
 * - Bulk mark paid with complete relational integrity
 * - Full financial reconciliation: Invoices == Payments == Reports == Dashboard KPIs
 * - Multi-tenant fail-closed boundary isolation
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/StudentService.php';

function fin_test_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$adminUserA = 0;
$adminUserB = 0;
$tenantA = 0;
$tenantB = 0;
$sessionA = 0;
$sessionB = 0;
$studentA1 = 0;
$studentA2 = 0;
$studentB1 = 0;
$planA = 0;
$planB = 0;
$exitCode = 0;

echo "=== Running Phase 4.3 Finance & Fee Reconciliation Test Suite ===\n";

try {
    // -----------------------------------------------------------------
    // 1. PROVISION TEST TENANTS & ADMIN USERS
    // -----------------------------------------------------------------
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $nameA = "DEV_TEST_Finance_A_{$suffix}";
    $emailA = strtolower($nameA) . '@example.invalid';
    $stmt->bind_param('ss', $nameA, $emailA);
    $stmt->execute();
    $tenantA = (int)$conn->insert_id;

    $nameB = "DEV_TEST_Finance_B_{$suffix}";
    $emailB = strtolower($nameB) . '@example.invalid';
    $stmt->bind_param('ss', $nameB, $emailB);
    $stmt->execute();
    $tenantB = (int)$conn->insert_id;
    $stmt->close();

    // Users
    $uStmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role) VALUES (?, ?, ?, 'hash', 'admin')");
    $uNameA = "admin_a_{$suffix}";
    $uEmailA = "admin_a_{$suffix}@example.invalid";
    $uStmt->bind_param('iss', $tenantA, $uNameA, $uEmailA);
    $uStmt->execute();
    $adminUserA = (int)$conn->insert_id;

    $uNameB = "admin_b_{$suffix}";
    $uEmailB = "admin_b_{$suffix}@example.invalid";
    $uStmt->bind_param('iss', $tenantB, $uNameB, $uEmailB);
    $uStmt->execute();
    $adminUserB = (int)$conn->insert_id;
    $uStmt->close();

    // Sessions
    $sStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $sNameA = "Session-A-{$suffix}";
    $sStmt->bind_param('iss', $tenantA, $sNameA, $sNameA);
    $sStmt->execute();
    $sessionA = (int)$conn->insert_id;

    $sNameB = "Session-B-{$suffix}";
    $sStmt->bind_param('iss', $tenantB, $sNameB, $sNameB);
    $sStmt->execute();
    $sessionB = (int)$conn->insert_id;
    $sStmt->close();

    // Students
    $stdStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, class_name, status) VALUES (?, ?, ?, ?, 'Other', 'Grade 10', 'active')");
    
    $suffixLetters = strtr($suffix, '0123456789', 'ABCDEFGHIJ');
    $rollA1 = "FIN-A1-{$suffix}";
    $nameA1 = "Student Alpha {$suffixLetters}";
    $stdStmt->bind_param('iiss', $tenantA, $sessionA, $rollA1, $nameA1);
    $stdStmt->execute();
    $studentA1 = (int)$conn->insert_id;

    $rollA2 = "FIN-A2-{$suffix}";
    $nameA2 = "Student Beta {$suffixLetters}";
    $stdStmt->bind_param('iiss', $tenantA, $sessionA, $rollA2, $nameA2);
    $stdStmt->execute();
    $studentA2 = (int)$conn->insert_id;

    $rollB1 = "FIN-B1-{$suffix}";
    $nameB1 = "Student Gamma {$suffixLetters}";
    $stdStmt->bind_param('iiss', $tenantB, $sessionB, $rollB1, $nameB1);
    $stdStmt->execute();
    $studentB1 = (int)$conn->insert_id;
    $stdStmt->close();

    $feeServiceA = new FeeService($conn, $tenantA, $sessionA);
    $feeServiceB = new FeeService($conn, $tenantB, $sessionB);
    $studentServiceA = new StudentService($conn, $tenantA, $sessionA);

    // -----------------------------------------------------------------
    // CASE 1: Fee Plan & Items Lifecycle with Automatic Total Rollup
    // -----------------------------------------------------------------
    echo "--- Case 1: Fee Plan Creation with Itemized Total Rollup ---\n";
    $planNameA = "Standard Plan A {$suffix}";
    $itemsA = ['Tuition Fee', 'Lab Charges', 'Examination Fee'];
    $amountsA = [500.00, 100.00, 50.00];
    $notesA = ['Monthly tuition', 'Science lab', 'Term exam'];
    $mandA = [1, 1, 1];

    $createPlanA = $feeServiceA->savePlan(
        0, $planNameA, 'tuition', 'Standard grade 10 tuition', 'Grade 10',
        null, null, $sessionA, $itemsA, $amountsA, $notesA, $mandA, $uEmailA
    );
    fin_test_assert(($createPlanA['status'] ?? '') === 'success', "Failed to create fee plan A: " . ($createPlanA['message'] ?? ''));

    // Retrieve plan and verify total_amount rollup
    $pChk = $conn->prepare("SELECT id, total_amount FROM fee_plans WHERE name = ? AND institution_id = ?");
    $pChk->bind_param('si', $planNameA, $tenantA);
    $pChk->execute();
    $planRowA = $pChk->get_result()->fetch_assoc();
    $pChk->close();
    fin_test_assert($planRowA !== null, "Fee plan A not found in database.");
    $planA = (int)$planRowA['id'];
    fin_test_assert(abs((float)$planRowA['total_amount'] - 650.00) < 0.01, "Fee plan total_amount was not rolled up (expected 650.00, got {$planRowA['total_amount']}).");
    echo "  [PASS] Fee plan created and automatically rolled up total_amount to 650.00\n";

    // Create plan for Tenant B
    $createPlanB = $feeServiceB->savePlan(
        0, "Plan B {$suffix}", 'tuition', 'Tenant B plan', 'Grade 10',
        null, null, $sessionB, ['Tuition'], [999.00], ['Note'], [1], $uEmailB
    );
    fin_test_assert(($createPlanB['status'] ?? '') === 'success', "Failed to create fee plan B");
    $pChk = $conn->prepare("SELECT id FROM fee_plans WHERE name = ? AND institution_id = ?");
    $pNameB = "Plan B {$suffix}";
    $pChk->bind_param('si', $pNameB, $tenantB);
    $pChk->execute();
    $planB = (int)$pChk->get_result()->fetch_assoc()['id'];
    $pChk->close();

    // -----------------------------------------------------------------
    // CASE 2: Tenant Isolation on Fee Plan Assignment
    // -----------------------------------------------------------------
    echo "--- Case 2: Multi-Tenant Fee Plan Assignment Isolation ---\n";
    
    // Attempt to update Tenant A student with Tenant B's fee plan
    $updatePost = [
        'student_id' => $studentA1,
        'roll_no' => $rollA1,
        'name' => $nameA1,
        'class_name' => 'Grade 10',
        'fee_plan_id' => $planB // Foreign plan!
    ];
    $foreignAssign = $studentServiceA->updateStudent($updatePost, [], null, false, $uEmailA);
    fin_test_assert(($foreignAssign['status'] ?? '') === 'error', "Foreign fee plan assignment was permitted in updateStudent.");
    fin_test_assert(strpos($foreignAssign['message'] ?? '', 'Invalid fee plan') !== false, "Unexpected error message on foreign plan assignment.");

    // Assign legitimate plan A to student A1
    $updatePost['fee_plan_id'] = $planA;
    $validAssign = $studentServiceA->updateStudent($updatePost, [], null, false, $uEmailA);
    fin_test_assert(($validAssign['status'] ?? '') === 'success', "Valid fee plan assignment failed: " . ($validAssign['message'] ?? ''));

    // Attempt to create invoice in Tenant A using foreign fee plan B
    $today = date('Y-m-d');
    $foreignInv = $feeServiceA->createInvoice($studentA1, 'Tuition', 0, $today, $planB, $adminUserA, $uEmailA, ['institution_name' => $nameA], null);
    fin_test_assert(($foreignInv['status'] ?? '') === 'error', "Foreign fee plan was accepted during invoice creation.");
    echo "  [PASS] Tenant isolation strictly rejected foreign fee plan assignment and invoice creation\n";

    // -----------------------------------------------------------------
    // CASE 3: Single Invoice with Plan Inheritance & Custom Overrides
    // -----------------------------------------------------------------
    echo "--- Case 3: Single Invoice Creation with Plan Inheritance ---\n";
    $normalDueDate = (new DateTime('now', new DateTimeZone('Asia/Karachi')))->modify('+10 days')->format('Y-m-d');
    // Invoice with amount = 0 inherits plan total (650.00)
    $inv1Res = $feeServiceA->createInvoice($studentA1, '', 0, $normalDueDate, $planA, $adminUserA, $uEmailA, ['institution_name' => $nameA], null);
    fin_test_assert(($inv1Res['status'] ?? '') === 'success', "Failed to create invoice with inherited plan: " . ($inv1Res['message'] ?? ''));
    $inv1Id = (int)$inv1Res['invoice_id'];

    $inv1Stmt = $conn->prepare("SELECT total_amount, title, fee_plan_id FROM fee_invoices WHERE id = ?");
    $inv1Stmt->bind_param('i', $inv1Id);
    $inv1Stmt->execute();
    $inv1Row = $inv1Stmt->get_result()->fetch_assoc();
    $inv1Stmt->close();
    fin_test_assert(abs((float)$inv1Row['total_amount'] - 650.00) < 0.01, "Invoice did not inherit plan total (expected 650.00, got {$inv1Row['total_amount']})");
    fin_test_assert($inv1Row['title'] === $planNameA, "Invoice did not inherit plan title.");

    // Invoice with custom amount override (1000.00)
    $inv2Res = $feeServiceA->createInvoice($studentA2, 'Custom Term Fee', 1000.00, $normalDueDate, null, $adminUserA, $uEmailA, ['institution_name' => $nameA], null);
    fin_test_assert(($inv2Res['status'] ?? '') === 'success', "Failed to create custom invoice: " . ($inv2Res['message'] ?? ''));
    $inv2Id = (int)$inv2Res['invoice_id'];
    echo "  [PASS] Single invoices created cleanly with inherited plan total (650.00) and custom amount (1000.00)\n";

    // -----------------------------------------------------------------
    // CASE 4: Bulk Invoice Generation with Fixed Batch Types
    // -----------------------------------------------------------------
    echo "--- Case 4: Bulk Invoice Generation ---\n";
    $futureDue = date('Y-m-d', strtotime('+30 days'));
    // Generate bulk invoices for Grade 10 under plan mode
    $bulkRes = $feeServiceA->bulkGenerateInvoices(
        'plan', $planA, null, 0, 'Grade 10', null, null,
        $futureDue, $adminUserA, $uEmailA, ['institution_name' => $nameA], null
    );
    fin_test_assert(($bulkRes['status'] ?? '') === 'success', "Bulk generation failed: " . ($bulkRes['message'] ?? ''));
    fin_test_assert(($bulkRes['count'] ?? 0) >= 1, "Bulk generation did not insert invoices.");

    // Check generated invoices have correct types, due_date and consumer_number
    $bChk = $conn->prepare("SELECT id, due_date, total_amount, consumer_number, token FROM fee_invoices WHERE institution_id = ? AND due_date = ?");
    $bChk->bind_param('is', $tenantA, $futureDue);
    $bChk->execute();
    $bulkRows = $bChk->get_result()->fetch_all(MYSQLI_ASSOC);
    $bChk->close();
    fin_test_assert(count($bulkRows) > 0, "No bulk generated invoices found for future due date.");
    foreach ($bulkRows as $bRow) {
        fin_test_assert($bRow['due_date'] === $futureDue, "Bulk invoice due_date corrupted (expected {$futureDue}, got {$bRow['due_date']}).");
        fin_test_assert(abs((float)$bRow['total_amount'] - 650.00) < 0.01, "Bulk invoice total_amount mismatch.");
        fin_test_assert(strlen($bRow['consumer_number']) >= 10, "Bulk invoice consumer_number invalid.");
        fin_test_assert(strlen($bRow['token']) === 32, "Bulk invoice token length invalid.");
    }
    echo "  [PASS] Bulk invoice generation created valid records with correct types and date formatting\n";

    // -----------------------------------------------------------------
    // CASE 5: Discount Application & Split Installments
    // -----------------------------------------------------------------
    echo "--- Case 5: Discounts & Installment Splitting ---\n";
    // Apply discount of 50.00 to inv1 (total was 650.00)
    $discRes = $feeServiceA->applyDiscount($inv1Id, 50.00, 'Sibling Concession', $uEmailA);
    fin_test_assert(($discRes['status'] ?? '') === 'success', "Discount application failed: " . ($discRes['message'] ?? ''));

    $dChk = $conn->prepare("SELECT total_amount, discount_amount, discount_reason FROM fee_invoices WHERE id = ?");
    $dChk->bind_param('i', $inv1Id);
    $dChk->execute();
    $dRow = $dChk->get_result()->fetch_assoc();
    $dChk->close();
    fin_test_assert(abs((float)$dRow['total_amount'] - 600.00) < 0.01, "Discount not deducted from total_amount (expected 600.00, got {$dRow['total_amount']}).");
    fin_test_assert(abs((float)$dRow['discount_amount'] - 50.00) < 0.01, "Discount amount not recorded (expected 50.00, got {$dRow['discount_amount']}).");
    fin_test_assert($dRow['discount_reason'] === 'Sibling Concession', "Discount reason not recorded.");

    // Split custom invoice inv2 (1000.00) into 2 installments of 500.00
    $splitRes = $feeServiceA->splitInvoice($inv2Id, 2, [$normalDueDate, date('Y-m-d', strtotime('+20 days'))], $uEmailA);
    fin_test_assert(($splitRes['status'] ?? '') === 'success', "Invoice split failed: " . ($splitRes['message'] ?? ''));

    $sChk = $conn->prepare("SELECT id, total_amount, title FROM fee_invoices WHERE student_id = ? AND title LIKE '%(Inst%' ORDER BY id ASC");
    $sChk->bind_param('i', $studentA2);
    $sChk->execute();
    $splitRows = $sChk->get_result()->fetch_all(MYSQLI_ASSOC);
    $sChk->close();
    fin_test_assert(count($splitRows) === 2, "Expected 2 installment invoices after split.");
    fin_test_assert(abs((float)$splitRows[0]['total_amount'] - 500.00) < 0.01, "First installment amount incorrect.");
    fin_test_assert(abs((float)$splitRows[1]['total_amount'] - 500.00) < 0.01, "Second installment amount incorrect.");
    echo "  [PASS] Discount and installment split executed cleanly with audit compliance\n";

    // -----------------------------------------------------------------
    // CASE 6: Late Fee Penalty Engine & Audit Amount Recording
    // -----------------------------------------------------------------
    echo "--- Case 6: Late Fee Penalty Engine ---\n";
    // Configure late fee policy: fixed penalty 25.00, grace 0 days
    $setStmt = $conn->prepare("INSERT INTO global_attendance_settings (institution_id, late_fee_type, late_fee_value, late_fee_grace_days) VALUES (?, 'fixed', 25.00, 0) ON DUPLICATE KEY UPDATE late_fee_type = 'fixed', late_fee_value = 25.00, late_fee_grace_days = 0");
    $setStmt->bind_param('i', $tenantA);
    $setStmt->execute();
    $setStmt->close();

    // Pick one bulk invoice and backdate its due date to 5 days ago
    $overdueInvId = (int)$bulkRows[0]['id'];
    $pastDate = date('Y-m-d', strtotime('-5 days'));
    $conn->query("UPDATE fee_invoices SET due_date = '{$pastDate}' WHERE id = {$overdueInvId}");

    $scanRes = $feeServiceA->scanLateFees();
    fin_test_assert(($scanRes['status'] ?? '') === 'success', "Late fee scan failed");
    fin_test_assert(($scanRes['count'] ?? 0) >= 1, "Scan late fees did not detect backdated overdue invoice.");

    $applyRes = $feeServiceA->applyLateFees($adminUserA, $uEmailA, null);
    fin_test_assert(($applyRes['status'] ?? '') === 'success', "Apply late fees failed: " . ($applyRes['message'] ?? ''));

    // Verify late fee applied, late_fee_amount recorded, and total_amount incremented
    $lfChk = $conn->prepare("SELECT total_amount, late_fee_applied, late_fee_amount FROM fee_invoices WHERE id = ?");
    $lfChk->bind_param('i', $overdueInvId);
    $lfChk->execute();
    $lfRow = $lfChk->get_result()->fetch_assoc();
    $lfChk->close();
    fin_test_assert((int)$lfRow['late_fee_applied'] === 1, "Late fee applied flag was not set to 1.");
    fin_test_assert(abs((float)$lfRow['late_fee_amount'] - 25.00) < 0.01, "Late fee amount column was not recorded (expected 25.00, got {$lfRow['late_fee_amount']}).");
    fin_test_assert(abs((float)$lfRow['total_amount'] - 675.00) < 0.01, "Total amount not increased by late fee (expected 675.00, got {$lfRow['total_amount']}).");
    echo "  [PASS] Fixed late fee penalty applied and recorded late_fee_amount column for audit tracking\n";

    // Test percentage-based late fee: 10% on 100.00 must equal 10.00 (not 11.00)
    $pctInvRes = $feeServiceA->createInvoice($studentA2, 'Percentage Test Fee', 100.00, $pastDate, null, $adminUserA, $uEmailA, ['institution_name' => $nameA], null);
    fin_test_assert(($pctInvRes['status'] ?? '') === 'success', "Failed to create percentage test invoice");
    $pctInvId = (int)$pctInvRes['invoice_id'];

    $conn->query("UPDATE global_attendance_settings SET late_fee_type = 'percentage', late_fee_value = 10.00, late_fee_grace_days = 0 WHERE institution_id = {$tenantA}");
    $applyPctRes = $feeServiceA->applyLateFees($adminUserA, $uEmailA, null);
    fin_test_assert(($applyPctRes['status'] ?? '') === 'success', "Apply percentage late fees failed: " . ($applyPctRes['message'] ?? ''));

    $pctChk = $conn->prepare("SELECT total_amount, late_fee_applied, late_fee_amount FROM fee_invoices WHERE id = ?");
    $pctChk->bind_param('i', $pctInvId);
    $pctChk->execute();
    $pctRow = $pctChk->get_result()->fetch_assoc();
    $pctChk->close();
    fin_test_assert((int)$pctRow['late_fee_applied'] === 1, "Percentage late fee not applied");
    fin_test_assert(abs((float)$pctRow['late_fee_amount'] - 10.00) < 0.01, "Percentage late fee computed from updated amount (expected 10.00, got {$pctRow['late_fee_amount']}).");
    fin_test_assert(abs((float)$pctRow['total_amount'] - 110.00) < 0.01, "Total amount mismatch for percentage late fee (expected 110.00, got {$pctRow['total_amount']}).");
    echo "  [PASS] Percentage late fee (10% on 100.00) safely recorded 10.00 late_fee_amount and 110.00 total_amount\n";

    // -----------------------------------------------------------------
    // CASE 7: Multi-tier Payments & Voiding
    // -----------------------------------------------------------------
    echo "--- Case 7: Multi-Tier Payments and Voids ---\n";
    // Partial payment: Pay 200.00 via cash on inv1 (total is 600.00)
    $pay1 = $feeServiceA->recordPayment($inv1Id, 200.00, 'cash', $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($pay1['status'] ?? '') === 'success', "Partial payment failed: " . ($pay1['message'] ?? ''));

    $invChk = $conn->prepare("SELECT paid_amount, status FROM fee_invoices WHERE id = ?");
    $invChk->bind_param('i', $inv1Id);
    $invChk->execute();
    $inv1State = $invChk->get_result()->fetch_assoc();
    $invChk->close();
    fin_test_assert(abs((float)$inv1State['paid_amount'] - 200.00) < 0.01, "Paid amount mismatch after partial payment.");
    fin_test_assert($inv1State['status'] === 'partial', "Invoice status not partial (got {$inv1State['status']}).");

    // Pay remaining balance (400.00) via bank_transfer
    $pay2 = $feeServiceA->recordPayment($inv1Id, 400.00, 'bank_transfer', $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($pay2['status'] ?? '') === 'success', "Final payment failed: " . ($pay2['message'] ?? ''));

    $invChk = $conn->prepare("SELECT total_amount, paid_amount, status FROM fee_invoices WHERE id = ?");
    $invChk->bind_param('i', $inv1Id);
    $invChk->execute();
    $inv1State2 = $invChk->get_result()->fetch_assoc();
    $invChk->close();
    fin_test_assert(abs((float)$inv1State2['paid_amount'] - 600.00) < 0.01, "Paid amount mismatch after full payment.");
    fin_test_assert($inv1State2['status'] === 'paid', "Invoice status not paid (got {$inv1State2['status']}).");

    // Overpayment rejection
    $overpay = $feeServiceA->recordPayment($inv1Id, 1.00, 'cash', $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($overpay['status'] ?? '') === 'error', "Overpayment was accepted.");

    // Payment voiding
    $lastPayStmt = $conn->prepare("SELECT id, amount FROM fee_payments WHERE invoice_id = ? AND status = 'captured' ORDER BY id DESC LIMIT 1");
    $lastPayStmt->bind_param('i', $inv1Id);
    $lastPayStmt->execute();
    $lastPay = $lastPayStmt->get_result()->fetch_assoc();
    $lastPayStmt->close();
    fin_test_assert($lastPay !== null, "No payment found to void.");

    $voidRes = $feeServiceA->voidPayment((int)$lastPay['id'], $uEmailA);
    fin_test_assert(($voidRes['status'] ?? '') === 'success', "Void payment failed: " . ($voidRes['message'] ?? ''));

    $invChk = $conn->prepare("SELECT paid_amount, status FROM fee_invoices WHERE id = ?");
    $invChk->bind_param('i', $inv1Id);
    $invChk->execute();
    $inv1State3 = $invChk->get_result()->fetch_assoc();
    $invChk->close();
    fin_test_assert(abs((float)$inv1State3['paid_amount'] - 200.00) < 0.01, "Paid amount did not revert after voiding (expected 200.00, got {$inv1State3['paid_amount']}).");
    fin_test_assert($inv1State3['status'] === 'partial', "Status did not revert to partial.");
    echo "  [PASS] Multi-tier payments, overpayment guards, and payment voids operate reliably\n";

    // -----------------------------------------------------------------
    // CASE 8: Bulk Mark Paid Relational Completeness
    // -----------------------------------------------------------------
    echo "--- Case 8: Bulk Mark Paid Relational Completeness ---\n";
    // Find all currently unpaid / partial invoices in Tenant A
    $unpaidStmt = $conn->prepare("SELECT id FROM fee_invoices WHERE institution_id = ? AND status != 'paid'");
    $unpaidStmt->bind_param('i', $tenantA);
    $unpaidStmt->execute();
    $unpaidList = array_column($unpaidStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id');
    $unpaidStmt->close();
    fin_test_assert(!empty($unpaidList), "Expected unpaid invoices for bulk mark paid.");

    $bulkMarkRes = $feeServiceA->bulkMarkPaid($unpaidList, $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($bulkMarkRes['status'] ?? '') === 'success', "Bulk mark paid failed: " . ($bulkMarkRes['message'] ?? ''));

    // Check fee_payments created by bulkMarkPaid
    $pRelStmt = $conn->prepare("SELECT p.*, i.session_id as inv_session_id, i.student_id as inv_student_id
                                FROM fee_payments p
                                JOIN fee_invoices i ON p.invoice_id = i.id
                                WHERE p.institution_id = ? AND p.status = 'captured' AND p.invoice_id IN (" . implode(',', array_fill(0, count($unpaidList), '?')) . ")");
    $typesRel = 'i' . str_repeat('i', count($unpaidList));
    $paramsRel = array_merge([$tenantA], $unpaidList);
    $pRelStmt->bind_param($typesRel, ...$paramsRel);
    $pRelStmt->execute();
    $bulkPayments = $pRelStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $pRelStmt->close();

    fin_test_assert(!empty($bulkPayments), "No payments inserted by bulkMarkPaid.");
    foreach ($bulkPayments as $bPay) {
        fin_test_assert((int)$bPay['institution_id'] === $tenantA, "Payment institution_id mismatch.");
        fin_test_assert((int)$bPay['session_id'] === (int)$bPay['inv_session_id'], "Payment session_id not copied from invoice.");
        fin_test_assert((int)$bPay['student_id'] === (int)$bPay['inv_student_id'], "Payment student_id not copied from invoice.");
        fin_test_assert((int)$bPay['recorded_by'] === $adminUserA, "Payment recorded_by integer user ID not set.");
        fin_test_assert($bPay['status'] === 'captured', "Payment status is not captured.");
    }
    echo "  [PASS] Bulk mark paid inserted complete relational payment records (session, student, recorded_by, captured)\n";

    // -----------------------------------------------------------------
    // CASE 9: Cross-System Financial Reconciliation
    // -----------------------------------------------------------------
    echo "--- Case 9: Cross-System Controlled Financial Reconciliation ---\n";
    // 1. Invoices Paid vs Payments Captured
    $sumInvPaid = (float)$conn->query("SELECT SUM(paid_amount) FROM fee_invoices WHERE institution_id = {$tenantA}")->fetch_row()[0];
    $sumPayCaptured = (float)$conn->query("SELECT SUM(amount) FROM fee_payments WHERE institution_id = {$tenantA} AND status = 'captured'")->fetch_row()[0];
    fin_test_assert(abs($sumInvPaid - $sumPayCaptured) < 0.01, "Invoice paid sum ({$sumInvPaid}) does not match captured payments sum ({$sumPayCaptured}).");

    // 2. Report Overview Reconciliation
    $report = FeeService::getPaymentReport($conn, $tenantA, $sessionA, 'custom', date('Y-01-01'), date('Y-12-31'), new DateTimeZone('UTC'));
    fin_test_assert(abs($report['total_collected'] - $sumPayCaptured) < 0.01, "Report total_collected does not reconcile with captured payments.");
    fin_test_assert(abs(array_sum(array_column($report['payments'], 'amount')) - $report['total_collected']) < 0.01, "Detailed payments list sum does not reconcile with report total_collected.");

    // 3. Dashboard Metrics Reconciliation
    $metrics = $feeServiceA->getDashboardMetrics();
    $actualBilled = (float)$conn->query("SELECT SUM(total_amount) FROM fee_invoices WHERE institution_id = {$tenantA}")->fetch_row()[0];
    fin_test_assert(abs($metrics['total_billed'] - $actualBilled) < 0.01, "Dashboard total_billed does not match database sum.");
    fin_test_assert(abs($metrics['total_collected'] - $sumInvPaid) < 0.01, "Dashboard total_collected does not match database paid sum.");
    fin_test_assert(abs($metrics['total_pending'] - max(0, $actualBilled - $sumInvPaid)) < 0.01, "Dashboard total_pending does not reconcile.");
    echo "  [PASS] Full financial reconciliation verified: Invoices == Payments == Fee Reports == Dashboard Metrics\n";

    // -----------------------------------------------------------------
    // CASE 10: Multi-Tenant Boundary Isolation
    // -----------------------------------------------------------------
    echo "--- Case 10: Cross-Tenant Boundary Isolation ---\n";
    // Tenant B cannot fetch Tenant A invoices
    $bInvOverview = $feeServiceB->getInvoicesOverview();
    fin_test_assert((int)$bInvOverview['total_records'] === 0, "Tenant B can see invoices belonging to Tenant A.");

    // Tenant B cannot record payment on Tenant A invoice
    $crossPay = $feeServiceB->recordPayment($inv1Id, 50.00, 'cash', $adminUserB, $uEmailB, ['institution_name' => $nameB]);
    fin_test_assert(($crossPay['status'] ?? '') === 'error', "Tenant B was allowed to record payment on Tenant A invoice.");

    // Tenant B cannot void Tenant A payment
    $crossVoid = $feeServiceB->voidPayment((int)$bulkPayments[0]['id'], $uEmailB);
    fin_test_assert(($crossVoid['status'] ?? '') === 'error', "Tenant B was allowed to void Tenant A payment.");

    // Tenant B cannot apply discount on Tenant A invoice
    $crossDisc = $feeServiceB->applyDiscount($inv1Id, 10.00, 'Test', $uEmailB);
    fin_test_assert(($crossDisc['status'] ?? '') === 'error', "Tenant B was allowed to apply discount to Tenant A invoice.");

    // Tenant B cannot delete Tenant A invoice
    $crossDel = $feeServiceB->deleteInvoice($inv1Id, $adminUserB, $uEmailB);
    fin_test_assert(($crossDel['status'] ?? '') === 'error', "Tenant B was allowed to delete Tenant A invoice.");

    // Tenant B reports are completely empty
    $reportB = FeeService::getPaymentReport($conn, $tenantB, $sessionB, 'custom', date('Y-01-01'), date('Y-12-31'), new DateTimeZone('UTC'));
    fin_test_assert((float)$reportB['total_collected'] === 0.0, "Tenant B report includes foreign collected revenue.");
    fin_test_assert(count($reportB['payments']) === 0, "Tenant B report includes foreign payment records.");
    echo "  [PASS] Multi-tenant boundary isolation strictly enforced across all finance paths\n";

    echo "\n🎉 ALL 10 FINANCE & RECONCILIATION TEST CASES PASSED SUCCESSFULLY!\n";

} catch (Throwable $e) {
    fwrite(STDERR, "\nFAIL: " . $e->getFile() . ":" . $e->getLine() . " - " . $e->getMessage() . "\n");
    fwrite(STDERR, $e->getTraceAsString() . "\n");
    $exitCode = 1;
} finally {
    // Teardown test institutions and related records
    foreach ([$tenantA, $tenantB] as $tId) {
        if ($tId > 0) {
            $conn->query("DELETE FROM fee_payments WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_plan_items WHERE plan_id IN (SELECT id FROM fee_plans WHERE institution_id = {$tId})");
            $conn->query("DELETE FROM fee_plans WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM global_attendance_settings WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM students WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM admin_logs WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM users WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM institutions WHERE id = {$tId}");
        }
    }
}

exit($exitCode);
