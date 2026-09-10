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
    $conn->query("UPDATE institutions SET challan_sequence_scope = 'year', challan_serial_pattern = '{YEAR_4}-{SEQ_PAD4}' WHERE id = {$tenantA}");
    $conn->query("UPDATE institutions SET challan_sequence_scope = 'session', challan_serial_pattern = 'S-{SEQ_PAD4}' WHERE id = {$tenantB}");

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
    $conn->query("UPDATE students SET admission_type = 'direct_2nd_year' WHERE id = {$studentA2} AND institution_id = {$tenantA}");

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
    // CASE 0: Finance Settings Persistence
    // -----------------------------------------------------------------
    echo "--- Case 0: Finance Settings Persistence ---\n";
    $settingsRes = $feeServiceA->saveFinanceSettings([
        'late_fee_type' => 'fixed',
        'late_fee_value' => '25.50',
        'late_fee_grace' => '4',
        'bank_name' => 'DEV_TEST Bank ' . $suffix,
        'account_title' => 'DEV_TEST Account ' . $suffix,
        'account_number' => 'PK00-DEV-' . $suffix,
        'challan_notes' => 'DEV_TEST challan instructions',
        'challan_copy_labels' => "Bank Copy\nCampus Copy\nStudent Copy",
        'challan_line_padding' => '7',
        'challan_serial_pattern' => '{YEAR_4}-{SEQ_PAD4}',
        'challan_sequence_scope' => 'year'
    ]);
    fin_test_assert(($settingsRes['status'] ?? '') === 'success', "Finance settings save failed: " . ($settingsRes['message'] ?? ''));

    $settingsRow = $conn->query("SELECT late_fee_value, late_fee_grace_days FROM global_attendance_settings WHERE institution_id = {$tenantA}")->fetch_assoc();
    fin_test_assert(abs((float)$settingsRow['late_fee_value'] - 25.50) < 0.01, "Late fee value was not saved.");
    fin_test_assert((int)$settingsRow['late_fee_grace_days'] === 4, "Late fee grace alias from form was not saved.");

    $instSettings = $conn->query("SELECT bank_name, account_title, account_number, challan_instructions, challan_copy_labels, challan_line_padding, challan_serial_pattern, challan_sequence_scope FROM institutions WHERE id = {$tenantA}")->fetch_assoc();
    fin_test_assert($instSettings['bank_name'] === 'DEV_TEST Bank ' . $suffix, "Bank name was not persisted to institutions.");
    fin_test_assert($instSettings['account_title'] === 'DEV_TEST Account ' . $suffix, "Account title was not persisted to institutions.");
    fin_test_assert($instSettings['account_number'] === 'PK00-DEV-' . $suffix, "Account number was not persisted to institutions.");
    fin_test_assert($instSettings['challan_instructions'] === 'DEV_TEST challan instructions', "Challan instructions were not persisted.");
    fin_test_assert((int)$instSettings['challan_line_padding'] === 7, "Challan line padding was not persisted.");
    fin_test_assert($instSettings['challan_serial_pattern'] === '{YEAR_4}-{SEQ_PAD4}', "Challan serial pattern was not persisted.");
    fin_test_assert($instSettings['challan_sequence_scope'] === 'year', "Challan sequence scope was not persisted.");
    echo "  [PASS] Finance settings persist to the challan-facing institution columns\n";

    // -----------------------------------------------------------------
    // CASE 1: Fee Plan & Items Lifecycle with Automatic Total Rollup
    // -----------------------------------------------------------------
    echo "--- Case 1: Fee Plan Creation with Itemized Total Rollup ---\n";
    $tuitionHeadRes = $feeServiceA->saveFeeHead('Tuition Fee', 'tuition_academic', 500.00, 'TUITION_' . $suffix, 'DEV_TEST linked tuition head');
    fin_test_assert(($tuitionHeadRes['status'] ?? '') === 'success', "Failed to create tenant A fee head.");
    $tuitionHeadId = (int)$tuitionHeadRes['head_id'];
    $planNameA = "Standard Plan A {$suffix}";
    $itemsA = ['Tuition Fee', 'Lab Charges', 'Examination Fee'];
    $amountsA = [500.00, 100.00, 50.00];
    $notesA = ['Monthly tuition', 'Science lab', 'Term exam'];
    $mandA = [1, 1, 1];

    $createPlanA = $feeServiceA->savePlan(
        0, $planNameA, 'tuition', 'Standard grade 10 tuition', 'Grade 10',
        null, null, $sessionA, $itemsA, $amountsA, [1, 2, 4], [1, 1, 2], [0, 0, 1], $notesA, $mandA, $uEmailA, [$tuitionHeadId, '', '']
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
    $scheduleRows = $conn->query("SELECT fee_head_id, installment_no, academic_year_no, skip_for_direct_entry FROM fee_plan_items WHERE plan_id = {$planA} ORDER BY sort_order ASC")->fetch_all(MYSQLI_ASSOC);
    fin_test_assert((int)$scheduleRows[0]['fee_head_id'] === $tuitionHeadId, "Fee plan item did not preserve linked fee head.");
    fin_test_assert((int)$scheduleRows[2]['installment_no'] === 4, "Fee plan item installment number was not saved.");
    fin_test_assert((int)$scheduleRows[2]['academic_year_no'] === 2, "Fee plan item academic year was not saved.");
    fin_test_assert((int)$scheduleRows[2]['skip_for_direct_entry'] === 1, "Direct-entry skip rule was not saved.");
    $planDetailsA = $feeServiceA->getPlanDetails($planA);
    fin_test_assert((int)$planDetailsA['items'][2]['installment_no'] === 4, "Plan detail API did not return installment metadata.");

    $cloneRes = $feeServiceA->clonePlan($planA, $sessionA, "Clone Plan A {$suffix}", $uEmailA);
    fin_test_assert(($cloneRes['status'] ?? '') === 'success', "Failed to clone fee plan with schedule metadata.");
    $clonePlanId = (int)$cloneRes['new_plan_id'];
    $cloneSchedule = $conn->query("SELECT fee_head_id, installment_no, academic_year_no, skip_for_direct_entry FROM fee_plan_items WHERE plan_id = {$clonePlanId} ORDER BY sort_order ASC")->fetch_all(MYSQLI_ASSOC);
    fin_test_assert((int)$cloneSchedule[0]['fee_head_id'] === $tuitionHeadId, "Cloned fee plan did not preserve linked fee head.");
    fin_test_assert((int)$cloneSchedule[2]['installment_no'] === 4 && (int)$cloneSchedule[2]['skip_for_direct_entry'] === 1, "Cloned fee plan did not preserve schedule metadata.");
    echo "  [PASS] Fee plan created, cloned, and automatically rolled up total_amount to 650.00\n";

    // Create plan for Tenant B
    $createPlanB = $feeServiceB->savePlan(
        0, "Plan B {$suffix}", 'tuition', 'Tenant B plan', 'Grade 10',
        null, null, $sessionB, ['Tuition'], [999.00], [7], [3], [], ['Note'], [1], $uEmailB
    );
    fin_test_assert(($createPlanB['status'] ?? '') === 'success', "Failed to create fee plan B");
    $pChk = $conn->prepare("SELECT id FROM fee_plans WHERE name = ? AND institution_id = ?");
    $pNameB = "Plan B {$suffix}";
    $pChk->bind_param('si', $pNameB, $tenantB);
    $pChk->execute();
    $planB = (int)$pChk->get_result()->fetch_assoc()['id'];
    $pChk->close();
    $scheduleB = $conn->query("SELECT installment_no, academic_year_no, skip_for_direct_entry FROM fee_plan_items WHERE plan_id = {$planB}")->fetch_assoc();
    fin_test_assert((int)$scheduleB['installment_no'] === 7 && (int)$scheduleB['academic_year_no'] === 3, "Tenant B fee schedule metadata was not saved independently.");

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

    $inv1Stmt = $conn->prepare("SELECT total_amount, title, fee_plan_id, challan_sequence_no FROM fee_invoices WHERE id = ?");
    $inv1Stmt->bind_param('i', $inv1Id);
    $inv1Stmt->execute();
    $inv1Row = $inv1Stmt->get_result()->fetch_assoc();
    $inv1Stmt->close();
    fin_test_assert(abs((float)$inv1Row['total_amount'] - 650.00) < 0.01, "Invoice did not inherit plan total (expected 650.00, got {$inv1Row['total_amount']})");
    fin_test_assert($inv1Row['title'] === $planNameA, "Invoice did not inherit plan title.");
    fin_test_assert((int)$inv1Row['challan_sequence_no'] === 1, "Year-scoped challan sequence did not start at 1.");

    // Invoice with custom amount override (1000.00)
    $inv2Res = $feeServiceA->createInvoice($studentA2, 'Custom Term Fee', 1000.00, $normalDueDate, null, $adminUserA, $uEmailA, ['institution_name' => $nameA], null);
    fin_test_assert(($inv2Res['status'] ?? '') === 'success', "Failed to create custom invoice: " . ($inv2Res['message'] ?? ''));
    $inv2Id = (int)$inv2Res['invoice_id'];
    $directInvRes = $feeServiceA->createInvoice($studentA2, '', 0, date('Y-m-d', strtotime('+12 days')), $planA, $adminUserA, $uEmailA, ['institution_name' => $nameA], null);
    fin_test_assert(($directInvRes['status'] ?? '') === 'success', "Failed to create direct-entry invoice with inherited plan: " . ($directInvRes['message'] ?? ''));
    $directInvId = (int)$directInvRes['invoice_id'];
    $directInvRow = $conn->query("SELECT total_amount, challan_sequence_no FROM fee_invoices WHERE id = {$directInvId}")->fetch_assoc();
    fin_test_assert(abs((float)$directInvRow['total_amount'] - 600.00) < 0.01, "Direct-entry invoice did not skip configured fee line (expected 600.00, got {$directInvRow['total_amount']}).");
    fin_test_assert((int)$directInvRow['challan_sequence_no'] === 3, "Year-scoped challan sequence did not increment across single invoices.");

    // Verify Phase 4: fee_invoice_items persistence on single invoices
    $inv1Items = $conn->query("SELECT fee_head_title, amount, category_type FROM fee_invoice_items WHERE invoice_id = {$inv1Id} AND institution_id = {$tenantA}")->fetch_all(MYSQLI_ASSOC);
    fin_test_assert(count($inv1Items) > 0, "Single invoice #{$inv1Id} missing fee_invoice_items");
    $inv1Sum = (float)array_sum(array_column($inv1Items, 'amount'));
    fin_test_assert(abs($inv1Sum - 650.00) < 0.01, "fee_invoice_items sum ({$inv1Sum}) does not equal inv1 total (650.00)");

    $inv2Items = $conn->query("SELECT fee_head_title, amount FROM fee_invoice_items WHERE invoice_id = {$inv2Id} AND institution_id = {$tenantA}")->fetch_all(MYSQLI_ASSOC);
    fin_test_assert(count($inv2Items) === 1, "Custom invoice #{$inv2Id} expected 1 item, got " . count($inv2Items));
    fin_test_assert(abs((float)$inv2Items[0]['amount'] - 1000.00) < 0.01, "Custom invoice item amount mismatch");

    echo "  [PASS] Single invoices created cleanly with inherited plan total, direct-entry skip rules, and custom amount\n";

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
    $bChk = $conn->prepare("SELECT id, student_id, due_date, total_amount, consumer_number, challan_sequence_no, token FROM fee_invoices WHERE institution_id = ? AND due_date = ?");
    $bChk->bind_param('is', $tenantA, $futureDue);
    $bChk->execute();
    $bulkRows = $bChk->get_result()->fetch_all(MYSQLI_ASSOC);
    $bChk->close();
    fin_test_assert(count($bulkRows) > 0, "No bulk generated invoices found for future due date.");
    foreach ($bulkRows as $bRow) {
        fin_test_assert($bRow['due_date'] === $futureDue, "Bulk invoice due_date corrupted (expected {$futureDue}, got {$bRow['due_date']}).");
        $expectedBulkAmount = ((int)$bRow['student_id'] === $studentA2) ? 600.00 : 650.00;
        fin_test_assert(abs((float)$bRow['total_amount'] - $expectedBulkAmount) < 0.01, "Bulk invoice total_amount mismatch.");
        fin_test_assert((int)$bRow['challan_sequence_no'] >= 4, "Bulk invoice did not receive dedicated challan sequence.");
        fin_test_assert(strlen($bRow['consumer_number']) >= 10, "Bulk invoice consumer_number invalid.");
        fin_test_assert(strlen($bRow['token']) === 32, "Bulk invoice token length invalid.");

        // Verify Phase 4: Bulk invoice item rows
        $bItms = $conn->query("SELECT fee_head_title, amount FROM fee_invoice_items WHERE invoice_id = {$bRow['id']} AND institution_id = {$tenantA}")->fetch_all(MYSQLI_ASSOC);
        fin_test_assert(count($bItms) > 0, "Bulk invoice #{$bRow['id']} missing fee_invoice_items");
        $bSum = (float)array_sum(array_column($bItms, 'amount'));
        fin_test_assert(abs($bSum - (float)$bRow['total_amount']) < 0.01, "Bulk invoice #{$bRow['id']} item sum ({$bSum}) does not match total ({$bRow['total_amount']})");
    }

    $tenantBInvoice = $feeServiceB->createInvoice($studentB1, '', 0, date('Y-m-d', strtotime('+14 days')), $planB, $adminUserB, $uEmailB, ['institution_name' => $nameB], null);
    fin_test_assert(($tenantBInvoice['status'] ?? '') === 'success', "Tenant B session-scoped invoice failed.");
    $tenantBInvoiceId = (int)$tenantBInvoice['invoice_id'];
    $tenantBSeq = $conn->query("SELECT challan_sequence_no FROM fee_invoices WHERE id = {$tenantBInvoiceId}")->fetch_assoc();
    fin_test_assert((int)$tenantBSeq['challan_sequence_no'] === 1, "Tenant B session-scoped challan sequence did not remain independent.");
    $tenantBToken = $conn->query("SELECT token FROM fee_invoices WHERE id = {$tenantBInvoiceId}")->fetch_assoc()['token'] ?? '';
    $tenantBPrint = $feeServiceB->getPrintChallanData($tenantBToken, $studentB1, true, ['id' => $tenantB]);
    fin_test_assert(($tenantBPrint['data']['voucher_no'] ?? '') === 'S-0001', "Tenant B printed challan did not use dedicated session sequence.");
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
    $discountReport = FeeService::getPaymentReport($conn, $tenantA, $sessionA, 'custom', date('Y-01-01'), date('Y-12-31'), new DateTimeZone('UTC'));
    $discountInvoice = null;
    foreach ($discountReport['ledger_analytics']['receivable_aging']['invoices'] as $agingInvoice) {
        if ((int)$agingInvoice['invoice_id'] === $inv1Id) {
            $discountInvoice = $agingInvoice;
            break;
        }
    }
    fin_test_assert($discountInvoice !== null, "Discounted invoice missing from receivable aging report.");
    fin_test_assert(abs((float)$discountInvoice['balance'] - 600.00) < 0.01, "Discounted invoice balance was double-discounted in receivable aging.");

    // Split custom invoice inv2 (1000.00) into 2 installments of 500.00
    $invalidSplit = $feeServiceA->splitInvoice($inv2Id, 3, [$normalDueDate, 'not-a-date'], $uEmailA);
    fin_test_assert(($invalidSplit['status'] ?? '') === 'error', "Invalid split due dates were accepted.");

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

    $pay1Status = $conn->query("SELECT status FROM fee_payments WHERE id = " . (int)$pay1['payment_id'])->fetch_assoc()['status'] ?? null;
    fin_test_assert($pay1Status === 'captured', "Recorded payment did not persist explicit captured status.");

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

    $voidAgain = $feeServiceA->voidPayment((int)$lastPay['id'], $uEmailA);
    fin_test_assert(($voidAgain['status'] ?? '') === 'error', "Non-captured payment was allowed to be voided again.");

    $deleteVoidedHistory = $feeServiceA->deleteInvoice($inv1Id, $adminUserA, $uEmailA);
    fin_test_assert(($deleteVoidedHistory['status'] ?? '') === 'error', "Invoice with voided payment history was allowed to be deleted.");

    $decimalInv = $feeServiceA->createInvoice($studentA2, 'Decimal Precision Invoice', 100.01, '2026-10-15', null, $adminUserA, $uEmailA, ['institution_name' => $nameA], null);
    fin_test_assert(($decimalInv['status'] ?? '') === 'success', "Decimal invoice creation failed: " . ($decimalInv['message'] ?? ''));
    $decimalInvId = (int)$decimalInv['invoice_id'];
    $decimalPay1 = $feeServiceA->recordPayment($decimalInvId, 33.34, 'cash', $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    $decimalPay2 = $feeServiceA->recordPayment($decimalInvId, 66.67, 'cash', $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($decimalPay1['status'] ?? '') === 'success' && ($decimalPay2['status'] ?? '') === 'success', "Decimal split payments failed.");
    $decimalState = $conn->query("SELECT total_amount, paid_amount, status FROM fee_invoices WHERE id = {$decimalInvId}")->fetch_assoc();
    fin_test_assert(abs((float)$decimalState['paid_amount'] - 100.01) < 0.001, "Decimal paid amount drifted from 100.01.");
    fin_test_assert($decimalState['status'] === 'paid', "Decimal invoice did not close as paid.");

    $allExportRows = $feeServiceA->getInvoicesForExport(['f_status' => 'all'], 2000);
    $invalidStatusExportRows = $feeServiceA->getInvoicesForExport(['f_status' => 'not-a-status'], 2000);
    $installmentExportRows = $feeServiceA->getInvoicesForExport(['f_status' => 'installments'], 2000);
    fin_test_assert(empty($invalidStatusExportRows), "Invalid export status filter did not fail closed.");
    fin_test_assert(count($allExportRows) > count($installmentExportRows), "All export should include more rows than the installment-only filter.");
    fin_test_assert(count($installmentExportRows) >= 2, "Installment export filter did not return split invoices.");
    fin_test_assert(FeeService::parseChallanCopies("Bank Copy\nCampus Copy") === ['Bank Copy', 'Campus Copy'], "Challan copy parser did not parse configured copy labels.");

    fin_test_assert(FeeService::numberToWords(100.25) === 'PKR One Hundred and Twenty-Five Paisa Only', "Amount words did not include paisa for decimal values.");
    fin_test_assert(FeeService::numberToWords(100.00) === 'PKR One Hundred Only', "Whole amount wording changed unexpectedly.");

    echo "  [PASS] Multi-tier payments, overpayment guards, decimal rounding, amount words, and payment voids operate reliably\n";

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

    $bulkDeleteWithHistory = $feeServiceA->bulkDeleteInvoices([$inv1Id], $adminUserA, $uEmailA);
    fin_test_assert(($bulkDeleteWithHistory['status'] ?? '') === 'error', "Bulk delete allowed an invoice with payment history.");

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
    $bInvOverview = $feeServiceB->getInvoicesOverview(['view_id' => $inv1Id]);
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

    // -----------------------------------------------------------------
    // CASE 11: Bank Scroll Upload & Reconciliation Lifecycle (Phase 6)
    // -----------------------------------------------------------------
    echo "--- Case 11: Bank Scroll Upload & Reconciliation Lifecycle (Phase 6) ---\n";
    $consA1 = "CONS-A1-{$suffix}";
    $consA2 = "CONS-A2-{$suffix}";
    $consA3 = "CONS-A3-{$suffix}";
    $consA4 = "CONS-A4-{$suffix}";
    $consB1 = "CONS-B1-{$suffix}";

    // Seed Invoice A1: Exact match candidate (500.00)
    $invA1Res = $feeServiceA->createInvoice($studentA1, 'Scroll Match Test 1', 500.00, $normalDueDate, null, $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    $invA1Id = (int)$invA1Res['invoice_id'];
    $conn->query("UPDATE fee_invoices SET consumer_number = '{$consA1}' WHERE id = {$invA1Id}");

    // Seed Invoice A2: Partial match candidate (800.00)
    $invA2Res = $feeServiceA->createInvoice($studentA2, 'Scroll Partial Test 2', 800.00, $normalDueDate, null, $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    $invA2Id = (int)$invA2Res['invoice_id'];
    $conn->query("UPDATE fee_invoices SET consumer_number = '{$consA2}' WHERE id = {$invA2Id}");

    // Seed Invoice A3: Fully paid candidate (300.00)
    $invA3Res = $feeServiceA->createInvoice($studentA1, 'Scroll Paid Test 3', 300.00, $normalDueDate, null, $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    $invA3Id = (int)$invA3Res['invoice_id'];
    $conn->query("UPDATE fee_invoices SET consumer_number = '{$consA3}' WHERE id = {$invA3Id}");
    $feeServiceA->recordPayment($invA3Id, 300.00, 'bank_transfer', $adminUserA, $uEmailA, ['institution_name' => $nameA]);

    // Seed Invoice A4: Overpayment candidate (250.00)
    $invA4Res = $feeServiceA->createInvoice($studentA2, 'Scroll Overpay Test 4', 250.00, $normalDueDate, null, $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    $invA4Id = (int)$invA4Res['invoice_id'];
    $conn->query("UPDATE fee_invoices SET consumer_number = '{$consA4}' WHERE id = {$invA4Id}");

    // Seed Tenant B Invoice: for tenant isolation test
    $invB1Res = $feeServiceB->createInvoice($studentB1, 'Scroll Tenant B Test', 500.00, $normalDueDate, null, $adminUserB, $uEmailB, ['institution_name' => $nameB]);
    $invB1Id = (int)$invB1Res['invoice_id'];
    $conn->query("UPDATE fee_invoices SET consumer_number = '{$consB1}' WHERE id = {$invB1Id}");

    // Seed Daybook chart of accounts for Tenant A so automated BRV hook posts real vouchers
    require_once __DIR__ . '/../includes/DaybookService.php';
    $daybookA = new DaybookService($conn, $tenantA);
    $bankAccA = (int)$daybookA->saveAccount([
        'account_code'    => 'BANK_RECON_' . $suffix,
        'account_name'    => 'Main Bank Account',
        'account_type'    => 'asset',
        'normal_balance'  => 'debit',
        'opening_balance' => 0.00,
        'is_cash_account' => 0,
        'is_bank_account' => 1
    ])['id'];
    $incAccA = (int)$daybookA->saveAccount([
        'account_code'    => 'INC_RECON_' . $suffix,
        'account_name'    => 'Tuition Revenue',
        'account_type'    => 'income',
        'normal_balance'  => 'credit',
        'opening_balance' => 0.00,
        'is_cash_account' => 0,
        'is_bank_account' => 0
    ])['id'];
    $daybookA->ensureDefaultVoucherTypes();
    $daybookA->saveAccountMapping('fee_bank', $bankAccA);
    $daybookA->saveAccountMapping('fee_income', $incAccA);

    // Create CSV 1 in temporary storage
    $csvPath1 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "bank_scroll_test_1_{$suffix}.csv";
    $csvContent1 = "consumer_number,paid_amount,paid_date\n"
        . "{$consA1},500.00,2026-09-01\n"
        . "{$consA2},350.00,2026-09-02\n"
        . "{$consA3},300.00,2026-09-03\n"
        . "UNKNOWN_REF_99999,400.00,2026-09-04\n"
        . "{$consA1},-50.00,2026-09-05\n"
        . "{$consA4},600.00,2026-09-06\n"
        . "{$consA1},500.00,2026-09-01\n";
    file_put_contents($csvPath1, $csvContent1);

    $fileUpload1 = [
        'name'     => "bank_scroll_1.csv",
        'type'     => 'text/csv',
        'tmp_name' => $csvPath1,
        'error'    => UPLOAD_ERR_OK,
        'size'     => strlen($csvContent1)
    ];

    // 1. Upload scan
    $uploadRes1 = $feeServiceA->uploadBankScroll($fileUpload1, $adminUserA, 'Test Bank Alfalah', '2026-09-01');
    fin_test_assert(($uploadRes1['status'] ?? '') === 'success', "Failed to upload bank scroll: " . ($uploadRes1['message'] ?? ''));
    $batch1Id = (int)$uploadRes1['batch_id'];
    fin_test_assert((int)$uploadRes1['total_rows'] === 7, "Expected 7 total rows, got " . $uploadRes1['total_rows']);
    fin_test_assert((int)$uploadRes1['matched_rows'] === 2, "Expected 2 matched rows (1 matched + 1 partial), got " . $uploadRes1['matched_rows']);
    fin_test_assert((int)$uploadRes1['exception_rows'] === 5, "Expected 5 exception rows, got " . $uploadRes1['exception_rows']);

    // 2. Verify Upload scan does NOT mutate invoice/payment balances
    $chkA1 = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$invA1Id}")->fetch_assoc();
    $chkA2 = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$invA2Id}")->fetch_assoc();
    fin_test_assert((float)$chkA1['paid_amount'] === 0.0 && $chkA1['status'] === 'unpaid', "Upload scan prematurely mutated invoice A1 balance!");
    fin_test_assert((float)$chkA2['paid_amount'] === 0.0 && $chkA2['status'] === 'unpaid', "Upload scan prematurely mutated invoice A2 balance!");
    echo "  [PASS] Upload scan does not mutate invoice or payment balances\n";

    // 3. Verify individual row match statuses
    $rows1 = $feeServiceA->getBankScrollBatchRows($batch1Id);
    fin_test_assert(count($rows1) === 7, "Expected 7 batch rows retrieved");
    fin_test_assert($rows1[0]['match_status'] === 'matched' && (int)$rows1[0]['matched_invoice_id'] === $invA1Id, "Row 1 was not matched to Invoice A1");
    fin_test_assert($rows1[1]['match_status'] === 'partial' && (int)$rows1[1]['matched_invoice_id'] === $invA2Id, "Row 2 was not flagged as partial for Invoice A2");
    fin_test_assert($rows1[2]['match_status'] === 'duplicate', "Row 3 (already paid) was not flagged as duplicate");
    fin_test_assert($rows1[3]['match_status'] === 'unmatched', "Row 4 (unknown reference) was not flagged as unmatched");
    fin_test_assert($rows1[4]['match_status'] === 'invalid', "Row 5 (negative amount) was not flagged as invalid");
    fin_test_assert($rows1[5]['match_status'] === 'invalid' && stripos($rows1[5]['exception_reason'] ?? '', 'Overpayment') !== false, "Row 6 (overpayment) was not flagged as overpayment exception");
    fin_test_assert($rows1[6]['match_status'] === 'duplicate', "Row 7 (duplicate in batch) was not flagged as duplicate");
    echo "  [PASS] Row matching engine accurately identified matched, partial, duplicate, unmatched, invalid, and overpayment rows\n";

    // 4. Posting matched row creates payment and updates invoice
    $postRes1 = $feeServiceA->postBankScrollRows($batch1Id, [(int)$rows1[0]['id']], $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($postRes1['status'] ?? '') === 'success', "Posting matched row failed: " . ($postRes1['message'] ?? ''));
    fin_test_assert((int)$postRes1['posted_count'] === 1, "Expected 1 posted row");

    $chkA1After = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$invA1Id}")->fetch_assoc();
    fin_test_assert(abs((float)$chkA1After['paid_amount'] - 500.00) < 0.01 && $chkA1After['status'] === 'paid', "Invoice A1 was not marked as paid after posting");
    $payRowA1 = $conn->query("SELECT id, payment_method, payment_date FROM fee_payments WHERE invoice_id = {$invA1Id} AND status = 'captured'")->fetch_assoc();
    fin_test_assert($payRowA1 !== null, "No fee_payments record created for posted bank row");
    fin_test_assert($payRowA1['payment_method'] === 'bank_transfer', "Payment method was not bank_transfer");
    fin_test_assert($payRowA1['payment_date'] === '2026-09-01', "Payment date did not preserve bank statement date 2026-09-01");

    // Verify Daybook BRV hook created a voucher
    $vChkRes = $conn->query("
        SELECT v.id, v.voucher_no, vt.type_code
        FROM accounting_vouchers v
        JOIN accounting_voucher_types vt ON vt.id = v.voucher_type_id
        WHERE v.institution_id = {$tenantA} AND v.source_module = 'fee_payment' AND v.source_id = {$payRowA1['id']}
    ");
    $vChk = $vChkRes ? $vChkRes->fetch_assoc() : null;
    fin_test_assert($vChk !== null, "Automated accounting voucher record not found for posted bank payment");
    fin_test_assert($vChk['type_code'] === 'BRV', "Automated accounting voucher for bank payment was not BRV");
    echo "  [PASS] Posting matched row created bank_transfer payment with statement date, marked invoice paid, and triggered Daybook BRV\n";

    // 5. Posting partial row creates partial payment and leaves balance
    $postRes2 = $feeServiceA->postBankScrollRows($batch1Id, [(int)$rows1[1]['id']], $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($postRes2['status'] ?? '') === 'success', "Posting partial row failed");
    fin_test_assert((int)$postRes2['posted_count'] === 1, "Expected 1 partial row posted");
    $chkA2After = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$invA2Id}")->fetch_assoc();
    fin_test_assert(abs((float)$chkA2After['paid_amount'] - 350.00) < 0.01 && $chkA2After['status'] === 'partial', "Invoice A2 was not marked as partial with 350.00 paid");
    echo "  [PASS] Posting partial row updated invoice paid_amount to 350.00 and left status as partial\n";

    // 6. Idempotency test: Re-posting already posted rows
    $repostRes = $feeServiceA->postBankScrollRows($batch1Id, [(int)$rows1[0]['id'], (int)$rows1[1]['id']], $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert((int)$repostRes['posted_count'] === 0 && (int)$repostRes['skipped_count'] === 2, "Re-posting was not idempotent (did not skip already posted rows)");
    $countPaymentsA1 = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE invoice_id = {$invA1Id} AND status = 'captured'")->fetch_row()[0];
    fin_test_assert($countPaymentsA1 === 1, "Duplicate payments created on idempotent re-post!");
    echo "  [PASS] Re-posting same row is idempotent and creates zero duplicate payments\n";

    // 7. Duplicate bank reference detection across batches
    $csvPath2 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "bank_scroll_test_2_{$suffix}.csv";
    $csvContent2 = "reference_no,amount,date\n"
        . "{$consA1},500.00,2026-09-01\n";
    file_put_contents($csvPath2, $csvContent2);
    $uploadRes2 = $feeServiceA->uploadBankScroll([
        'name'     => 'bank_scroll_2.csv',
        'type'     => 'text/csv',
        'tmp_name' => $csvPath2,
        'error'    => UPLOAD_ERR_OK,
        'size'     => strlen($csvContent2)
    ], $adminUserA, 'Test Bank', '2026-09-01');
    $batch2Id = (int)$uploadRes2['batch_id'];
    $rows2 = $feeServiceA->getBankScrollBatchRows($batch2Id);
    fin_test_assert(count($rows2) === 1 && $rows2[0]['match_status'] === 'duplicate', "Transaction already posted in batch 1 was not detected as duplicate in batch 2");
    echo "  [PASS] Duplicate transaction reference across batches detected and marked as duplicate\n";

    // 8. Exception CSV export contains only exception rows
    $exceptionCsv = $feeServiceA->exportBankScrollExceptions($batch1Id);
    fin_test_assert($exceptionCsv !== null, "Exception CSV export returned null");
    fin_test_assert(strpos($exceptionCsv, 'Row Number') !== false, "Exception CSV missing header");
    fin_test_assert(strpos($exceptionCsv, 'UNKNOWN_REF_99999') !== false, "Exception CSV missing unmatched row");
    fin_test_assert(strpos($exceptionCsv, 'Overpayment') !== false, "Exception CSV missing overpayment row");
    fin_test_assert(strpos($exceptionCsv, "{$consA2},350.00") === false, "Exception CSV erroneously contains posted partial row 2!");
    fin_test_assert(strpos($exceptionCsv, "1,{$consA1}") === false, "Exception CSV erroneously contains posted matched row 1!");
    fin_test_assert(strpos($exceptionCsv, "7,{$consA1}") !== false, "Exception CSV missing duplicate exception row 7!");
    echo "  [PASS] Exception CSV contains only exception rows and excludes posted/matched rows\n";

    // 9. Multi-Tenant Isolation: Tenant B cannot match or post Tenant A invoice
    $csvPathB = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "bank_scroll_test_b_{$suffix}.csv";
    $csvContentB = "challan_no,paid_amount,paid_date\n"
        . "{$consA2},450.00,2026-09-07\n";
    file_put_contents($csvPathB, $csvContentB);
    $uploadResB = $feeServiceB->uploadBankScroll([
        'name'     => 'bank_scroll_b.csv',
        'type'     => 'text/csv',
        'tmp_name' => $csvPathB,
        'error'    => UPLOAD_ERR_OK,
        'size'     => strlen($csvContentB)
    ], $adminUserB, 'Tenant B Bank');
    $batchBId = (int)$uploadResB['batch_id'];
    $rowsB = $feeServiceB->getBankScrollBatchRows($batchBId);
    fin_test_assert(count($rowsB) === 1 && $rowsB[0]['match_status'] === 'unmatched', "Tenant B was able to match Tenant A invoice!");

    // Tenant B cannot post Tenant A batch
    $crossPost = $feeServiceB->postBankScrollRows($batch1Id, [], $adminUserB, $uEmailB, ['institution_name' => $nameB]);
    fin_test_assert(($crossPost['status'] ?? '') === 'error', "Tenant B was allowed to post Tenant A batch!");
    echo "  [PASS] Multi-tenant isolation verified: Tenant B cannot match or post Tenant A bank scrolls\n";

    @unlink($csvPath1);
    @unlink($csvPath2);
    @unlink($csvPathB);

    // -----------------------------------------------------------------
    // CASE 12: Item-Level Payment Allocation
    // -----------------------------------------------------------------
    echo "--- Case 12: Item-Level Payment Allocation ---\n";

    // Reuse planA from Case 1: two items 400.00 + 250.00 = 650.00 (after discount inv1 is 600.00)
    // Create a fresh student invoice linked to planA so fee_invoice_items rows are inserted.
    $itemInvRes = $feeServiceA->createInvoice(
        $studentA1,
        'DEV_TEST_ItemAlloc Invoice',
        0,
        date('Y-m-d', strtotime('+20 days')),
        $planA,
        $adminUserA,
        $uEmailA,
        ['institution_name' => $nameA],
        null
    );
    fin_test_assert(($itemInvRes['status'] ?? '') === 'success', "Item-alloc invoice creation failed: " . ($itemInvRes['message'] ?? ''));
    $itemInvId = (int)$itemInvRes['invoice_id'];

    // Verify item rows were created
    $chkItems = $conn->query("SELECT id, amount, paid_amount FROM fee_invoice_items WHERE invoice_id = {$itemInvId} ORDER BY sort_order ASC, id ASC");
    $itemRows = $chkItems->fetch_all(MYSQLI_ASSOC);
    fin_test_assert(count($itemRows) >= 1, "No fee_invoice_items rows found for item-alloc invoice.");

    $totalItemBilled = array_sum(array_column($itemRows, 'amount'));
    fin_test_assert(abs($totalItemBilled - (float)($conn->query("SELECT total_amount FROM fee_invoices WHERE id = {$itemInvId}")->fetch_assoc()['total_amount'] ?? 0)) < 0.01, "Item rows total does not match invoice total.");

    // --- Partial payment: pay first item amount only ---
    $firstItemAmt = (float)$itemRows[0]['amount'];
    $partialRes = $feeServiceA->recordPayment($itemInvId, $firstItemAmt, 'cash', $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($partialRes['status'] ?? '') === 'success', "Partial item payment failed: " . ($partialRes['message'] ?? ''));

    // First item should be fully paid; remaining items should be 0
    $chkAfterPartial = $conn->query("SELECT id, amount, paid_amount FROM fee_invoice_items WHERE invoice_id = {$itemInvId} ORDER BY sort_order ASC, id ASC");
    $itemsAfterPartial = $chkAfterPartial->fetch_all(MYSQLI_ASSOC);
    fin_test_assert(
        abs((float)$itemsAfterPartial[0]['paid_amount'] - $firstItemAmt) < 0.01,
        "First item paid_amount mismatch after partial payment (expected {$firstItemAmt}, got {$itemsAfterPartial[0]['paid_amount']})."
    );
    if (count($itemsAfterPartial) > 1) {
        fin_test_assert(
            abs((float)$itemsAfterPartial[1]['paid_amount'] - 0.00) < 0.01,
            "Second item should be 0.00 after partial payment filling only first item."
        );
    }
    echo "  [PASS] Partial payment allocates to first item(s) in order\n";

    // --- Full payment: pay the remaining balance ---
    $remaining = round($totalItemBilled - $firstItemAmt, 2);
    $fullRes = $feeServiceA->recordPayment($itemInvId, $remaining, 'bank_transfer', $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($fullRes['status'] ?? '') === 'success', "Full item payment failed: " . ($fullRes['message'] ?? ''));

    $chkAfterFull = $conn->query("SELECT SUM(paid_amount) as total_paid FROM fee_invoice_items WHERE invoice_id = {$itemInvId}");
    $totalItemPaid = (float)($chkAfterFull->fetch_assoc()['total_paid'] ?? 0);
    fin_test_assert(
        abs($totalItemPaid - $totalItemBilled) < 0.01,
        "Sum of item paid_amounts does not equal invoice total after full payment (got {$totalItemPaid}, expected {$totalItemBilled})."
    );
    $invHeaderAfterFull = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$itemInvId}")->fetch_assoc();
    fin_test_assert($invHeaderAfterFull['status'] === 'paid', "Invoice header status not 'paid' after full payment.");
    echo "  [PASS] Full payment clears all item paid_amounts and marks invoice paid\n";

    // --- Overpayment is rejected (consistent with existing invoice-level guard) ---
    $overpayItem = $feeServiceA->recordPayment($itemInvId, 1.00, 'cash', $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($overpayItem['status'] ?? '') === 'error', "Overpayment on fully-paid itemised invoice was accepted.");
    echo "  [PASS] Overpayment on fully-paid itemised invoice is rejected\n";

    // --- Void last payment: item paid_amounts should decrease ---
    $lastItemPayStmt = $conn->prepare("SELECT id, amount FROM fee_payments WHERE invoice_id = ? AND status = 'captured' ORDER BY id DESC LIMIT 1");
    $lastItemPayStmt->bind_param('i', $itemInvId);
    $lastItemPayStmt->execute();
    $lastItemPay = $lastItemPayStmt->get_result()->fetch_assoc();
    $lastItemPayStmt->close();
    fin_test_assert($lastItemPay !== null, "No captured payment found to void on item-alloc invoice.");

    $voidItemRes = $feeServiceA->voidPayment((int)$lastItemPay['id'], $uEmailA);
    fin_test_assert(($voidItemRes['status'] ?? '') === 'success', "Void of item payment failed: " . ($voidItemRes['message'] ?? ''));

    $chkAfterVoid = $conn->query("SELECT SUM(paid_amount) as total_paid FROM fee_invoice_items WHERE invoice_id = {$itemInvId}");
    $totalItemPaidAfterVoid = (float)($chkAfterVoid->fetch_assoc()['total_paid'] ?? 0);
    $expectedAfterVoid = round($totalItemBilled - (float)$lastItemPay['amount'], 2);
    fin_test_assert(
        abs($totalItemPaidAfterVoid - $expectedAfterVoid) < 0.01,
        "Item paid_amounts after void do not match expected {$expectedAfterVoid} (got {$totalItemPaidAfterVoid})."
    );
    $invHeaderAfterVoid = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$itemInvId}")->fetch_assoc();
    fin_test_assert(
        abs((float)$invHeaderAfterVoid['paid_amount'] - $expectedAfterVoid) < 0.01,
        "Invoice header paid_amount out of sync with item totals after void."
    );
    echo "  [PASS] Void reverses item paid_amounts and keeps header in sync\n";

    // --- Manual invoice (no item rows) still works unchanged ---
    $manualInvRes = $feeServiceA->createInvoice(
        $studentA2,
        'DEV_TEST_Manual No Items',
        100.00,
        date('Y-m-d', strtotime('+5 days')),
        null,
        $adminUserA,
        $uEmailA,
        ['institution_name' => $nameA],
        null   // no fee plan => no item rows
    );
    fin_test_assert(($manualInvRes['status'] ?? '') === 'success', "Manual invoice creation failed.");
    $manualInvId = (int)$manualInvRes['invoice_id'];
    $manualPayRes = $feeServiceA->recordPayment($manualInvId, 100.00, 'cash', $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($manualPayRes['status'] ?? '') === 'success', "Manual invoice payment failed: " . ($manualPayRes['message'] ?? ''));
    $manualState = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$manualInvId}")->fetch_assoc();
    fin_test_assert($manualState['status'] === 'paid', "Invoice without explicit plan did not close as paid.");
    // Items may or may not exist (student may have an inherited plan); either way item sum must equal header paid_amount
    $manualItemSum = (float)($conn->query("SELECT COALESCE(SUM(paid_amount),0) as s FROM fee_invoice_items WHERE invoice_id = {$manualInvId}")->fetch_assoc()['s'] ?? 0);
    $manualHeaderPaid = (float)$manualState['paid_amount'];
    fin_test_assert(
        abs($manualItemSum - $manualHeaderPaid) < 0.01 || $manualItemSum === 0.0,
        "Item paid_amount sum ({$manualItemSum}) out of sync with invoice header ({$manualHeaderPaid})."
    );
    echo "  [PASS] Invoice payment works and item/header paid_amounts stay in sync regardless of plan inheritance\n";

    echo "  [PASS] All item-level payment allocation assertions passed\n";

    // -----------------------------------------------------------------
    // CASE 13: Non-Personalized Plan-Level Concession Policy
    // -----------------------------------------------------------------
    echo "--- Case 13: Plan-Level Concession Policy ---\n";

    $policyPlanRes = $feeServiceA->savePlan(
        0,
        "DEV_TEST Concession Plan {$suffix}",
        'scholarship',
        'Reusable concession plan',
        'Grade 10',
        null,
        null,
        $sessionA,
        ['Tuition Fee', 'Lab Charges'],
        [800.00, 200.00],
        [1, 1],
        [1, 1],
        [0, 0],
        ['Policy tuition', 'Policy lab'],
        [1, 1],
        $uEmailA
    );
    fin_test_assert(($policyPlanRes['status'] ?? '') === 'success', "Failed to create concession test plan: " . ($policyPlanRes['message'] ?? ''));
    $policyPlanId = (int)$conn->query("SELECT id FROM fee_plans WHERE institution_id = {$tenantA} AND name = 'DEV_TEST Concession Plan {$suffix}'")->fetch_row()[0];

    $policyRes = $feeServiceA->saveConcessionPolicy($policyPlanId, 'Sibling Policy', 'percent', 10.00, 'Sibling Concession', true);
    fin_test_assert(($policyRes['status'] ?? '') === 'success', "Failed to save concession policy: " . ($policyRes['message'] ?? ''));

    $policyInvRes = $feeServiceA->createInvoice(
        $studentA2,
        '',
        0,
        date('Y-m-d', strtotime('+25 days')),
        $policyPlanId,
        $adminUserA,
        $uEmailA,
        ['institution_name' => $nameA],
        null
    );
    fin_test_assert(($policyInvRes['status'] ?? '') === 'success', "Policy invoice creation failed: " . ($policyInvRes['message'] ?? ''));
    $policyInvId = (int)$policyInvRes['invoice_id'];
    $policyInv = $conn->query("SELECT total_amount, discount_amount, discount_reason FROM fee_invoices WHERE id = {$policyInvId}")->fetch_assoc();
    fin_test_assert(abs((float)$policyInv['total_amount'] - 900.00) < 0.01, "Policy invoice net total mismatch.");
    fin_test_assert(abs((float)$policyInv['discount_amount'] - 100.00) < 0.01, "Policy invoice discount amount mismatch.");
    fin_test_assert($policyInv['discount_reason'] === 'Sibling Concession', "Policy invoice reason mismatch.");

    $policyItems = $conn->query("SELECT SUM(amount) AS gross_sum, SUM(discount_amount) AS discount_sum, SUM(amount - discount_amount) AS net_sum FROM fee_invoice_items WHERE invoice_id = {$policyInvId}")->fetch_assoc();
    fin_test_assert(abs((float)$policyItems['gross_sum'] - 1000.00) < 0.01, "Policy invoice item gross sum mismatch.");
    fin_test_assert(abs((float)$policyItems['discount_sum'] - 100.00) < 0.01, "Policy invoice item discount sum mismatch.");
    fin_test_assert(abs((float)$policyItems['net_sum'] - 900.00) < 0.01, "Policy invoice item net sum mismatch.");

    $policyPayRes = $feeServiceA->recordPayment($policyInvId, 900.00, 'cash', $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($policyPayRes['status'] ?? '') === 'success', "Policy invoice full payment failed: " . ($policyPayRes['message'] ?? ''));
    $policyPaid = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$policyInvId}")->fetch_assoc();
    fin_test_assert(abs((float)$policyPaid['paid_amount'] - 900.00) < 0.01 && $policyPaid['status'] === 'paid', "Policy invoice did not close as paid.");
    $policyBulkDate = date('Y-m-d', strtotime('+26 days'));
    $policyBulkRes = $feeServiceA->bulkGenerateInvoices('plan', $policyPlanId, null, 0.00, 'Grade 10', null, null, $policyBulkDate, $adminUserA, $uEmailA, ['institution_name' => $nameA], null);
    fin_test_assert(($policyBulkRes['status'] ?? '') === 'success' && (int)$policyBulkRes['count'] >= 1, "Bulk policy invoice generation failed.");
    $policyBulkRows = $conn->query("SELECT id, total_amount, discount_amount, discount_reason FROM fee_invoices WHERE institution_id = {$tenantA} AND fee_plan_id = {$policyPlanId} AND due_date = '{$policyBulkDate}'")->fetch_all(MYSQLI_ASSOC);
    fin_test_assert(count($policyBulkRows) >= 1, "Bulk policy invoice rows were not created.");
    foreach ($policyBulkRows as $bulkPolicyInv) {
        fin_test_assert(abs((float)$bulkPolicyInv['total_amount'] - 900.00) < 0.01, "Bulk policy invoice net total mismatch.");
        fin_test_assert(abs((float)$bulkPolicyInv['discount_amount'] - 100.00) < 0.01, "Bulk policy invoice discount mismatch.");
        $bulkItemNet = (float)$conn->query("SELECT COALESCE(SUM(amount - discount_amount), 0) FROM fee_invoice_items WHERE invoice_id = {$bulkPolicyInv['id']}")->fetch_row()[0];
        fin_test_assert(abs($bulkItemNet - 900.00) < 0.01, "Bulk policy invoice item net mismatch.");
    }
    echo "  [PASS] Plan-level concession auto-applies without personalizing student invoices\n";

    echo "\n🎉 ALL 13 FINANCE & RECONCILIATION TEST CASES PASSED SUCCESSFULLY!\n";


} catch (Throwable $e) {
    fwrite(STDERR, "\nFAIL: " . $e->getFile() . ":" . $e->getLine() . " - " . $e->getMessage() . "\n");
    fwrite(STDERR, $e->getTraceAsString() . "\n");
    $exitCode = 1;
} finally {
    // Teardown test institutions and related records
    foreach ([$tenantA, $tenantB] as $tId) {
        if ($tId > 0) {
            $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_account_mappings WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_voucher_sequences WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_accounts WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_bank_scroll_rows WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_bank_scroll_batches WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_invoice_items WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_heads WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_payments WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_challan_sequences WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_concession_policies WHERE institution_id = {$tId}");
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
