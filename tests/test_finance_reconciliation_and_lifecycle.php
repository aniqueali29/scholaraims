<?php
/**
 * ScholarAIMS - Phase 4.3 Finance & Fee Reconciliation Automated Test Suite
 * 
 * Tests end-to-end fee lifecycle:
 * - Fee plan creation with line items and automatic total rollup
 * - Student fee package assignment with tenant isolation
 * - Bulk and single invoice generation
 * - Discounts, split installments, and late fee auto-penalties
 * - Multi-tier payments (cash, bank, online) and payment voids
 * - Bulk mark paid with complete relational integrity
 * - Full financial reconciliation: Invoices == Payments == Reports == Dashboard KPIs
 * - Multi-tenant fail-closed boundary isolation
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/BankReconciliationService.php';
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

    $cStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, 'Grade 10', NULL, 1, 1)");
    $cStmt->bind_param('i', $tenantA);
    $cStmt->execute();
    $cStmt->bind_param('i', $tenantB);
    $cStmt->execute();
    $cStmt->close();

    $secStmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, 'Grade 10', 'A', 1)");
    $secStmt->bind_param('i', $tenantA);
    $secStmt->execute();
    $secStmt->bind_param('i', $tenantB);
    $secStmt->execute();
    $secStmt->close();

    // Users
    $uStmt = $conn->prepare("INSERT INTO users (institution_id, username, email, password, role, name) VALUES (?, ?, ?, 'hash', 'admin', 'DEV_TEST_finance')");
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
    $bankActors = [];
    foreach (['reviewer', 'poster'] as $role) {
        $username = "DEV_TEST_{$role}_{$suffix}";
        $email = $username . '@example.invalid';
        $uStmt->bind_param('iss', $tenantA, $username, $email);
        fin_test_assert($uStmt->execute(), 'Failed to provision independent bank actor.');
        $bankActors[$role] = [(int)$conn->insert_id, $email];
    }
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
    $stdStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, class_name, section, shift, status) VALUES (?, ?, ?, ?, 'Other', 'Grade 10', 'A', 'Morning', 'active')");
    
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

    $department = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, 'DEV_TEST_Finance')");
    foreach ([$tenantA, $tenantB] as $tenant) {
        $department->bind_param('i', $tenant);
        fin_test_assert($department->execute(), 'Department fixture failed');
        $departments[$tenant] = $department->insert_id;
    }
    $department->close();
    $admissionKeyA1 = "DEV_TEST:FINANCE:{$suffix}:A1";
    $admissionA1 = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key, department_id) VALUES (?, ?, ?, ?, 'Grade 10', 'A', 'regular', 'Morning', 'active', CURDATE(), ?, ?)");
    $admissionA1->bind_param('iisisi', $tenantA, $studentA1, $rollA1, $sessionA, $admissionKeyA1, $departments[$tenantA]);
    fin_test_assert($admissionA1->execute(), 'Admission fixture failed');
    $admissionA1->close();

    $admissionStmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, class_name, section, admission_type, shift, status, admission_date, legacy_import_key, department_id) VALUES (?, ?, ?, ?, 'Grade 10', 'A', ?, 'Morning', 'active', CURDATE(), ?, ?)");
    $admissionKeyA2 = "DEV_TEST:FINANCE:{$suffix}:A2";
    $admissionTypeA2 = 'direct_2nd_year';
    $admissionStmt->bind_param('iisissi', $tenantA, $studentA2, $rollA2, $sessionA, $admissionTypeA2, $admissionKeyA2, $departments[$tenantA]);
    fin_test_assert($admissionStmt->execute(), 'Admission fixture failed');
    $admissionKeyB1 = "DEV_TEST:FINANCE:{$suffix}:B1";
    $admissionTypeB1 = 'regular';
    $admissionStmt->bind_param('iisissi', $tenantB, $studentB1, $rollB1, $sessionB, $admissionTypeB1, $admissionKeyB1, $departments[$tenantB]);
    fin_test_assert($admissionStmt->execute(), 'Admission fixture failed');
    $admissionStmt->close();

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
        'late_fee_enabled' => '1',
        'late_fee_apply_on_print' => '0',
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

    $settingsRow = $conn->query("SELECT late_fee_value, late_fee_grace_days, late_fee_enabled, late_fee_apply_on_print FROM global_attendance_settings WHERE institution_id = {$tenantA}")->fetch_assoc();
    fin_test_assert(abs((float)$settingsRow['late_fee_value'] - 25.50) < 0.01, "Late fee value was not saved.");
    fin_test_assert((int)$settingsRow['late_fee_grace_days'] === 4, "Late fee grace alias from form was not saved.");
    fin_test_assert((int)$settingsRow['late_fee_enabled'] === 1, "Late fee enabled flag was not saved.");
    fin_test_assert((int)$settingsRow['late_fee_apply_on_print'] === 0, "Late fee print-auto-apply flag should remain disabled.");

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
    fin_test_assert((int)$scheduleRows[2]['skip_for_direct_entry'] === 0, "Direct-entry skip input was not normalized to the shared fee policy.");
    $planDetailsA = $feeServiceA->getPlanDetails($planA);
    fin_test_assert((int)$planDetailsA['items'][2]['installment_no'] === 4, "Plan detail API did not return installment metadata.");

    $cloneRes = $feeServiceA->clonePlan($planA, $sessionA, "Clone Plan A {$suffix}", $uEmailA);
    fin_test_assert(($cloneRes['status'] ?? '') === 'success', "Failed to clone fee plan with schedule metadata.");
    $clonePlanId = (int)$cloneRes['new_plan_id'];
    $cloneSchedule = $conn->query("SELECT fee_head_id, installment_no, academic_year_no, skip_for_direct_entry FROM fee_plan_items WHERE plan_id = {$clonePlanId} ORDER BY sort_order ASC")->fetch_all(MYSQLI_ASSOC);
    fin_test_assert((int)$cloneSchedule[0]['fee_head_id'] === $tuitionHeadId, "Cloned fee plan did not preserve linked fee head.");
    fin_test_assert((int)$cloneSchedule[2]['installment_no'] === 4 && (int)$cloneSchedule[2]['skip_for_direct_entry'] === 0, "Cloned fee plan did not preserve the shared fee policy.");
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
    $currentPlacement = $conn->query("SELECT class_name, section, shift, technology_id FROM students WHERE id = {$studentA1} AND institution_id = {$tenantA}")->fetch_assoc();
    $updatePost = [
        'student_id' => $studentA1,
        'roll_no' => $rollA1,
        'name' => $nameA1,
        'class_name' => (string)($currentPlacement['class_name'] ?? 'Grade 10'),
        'section' => (string)($currentPlacement['section'] ?? ''),
        'shift' => (string)($currentPlacement['shift'] ?? ''),
        'technology_id' => !empty($currentPlacement['technology_id']) ? (int)$currentPlacement['technology_id'] : null,
        'fee_plan_id' => $planB // Foreign plan!
    ];
    $foreignAssign = $studentServiceA->updateStudent($updatePost, [], null, false, $uEmailA);
    fin_test_assert(($foreignAssign['status'] ?? '') === 'error', "Foreign fee package assignment was permitted in updateStudent.");
    fin_test_assert(strpos($foreignAssign['message'] ?? '', 'Invalid fee package') !== false, "Unexpected error message on foreign plan assignment: " . ($foreignAssign['message'] ?? ''));

    // Assign legitimate plan A to student A1
    $updatePost['fee_plan_id'] = $planA;
    $validAssign = $studentServiceA->updateStudent($updatePost, [], null, false, $uEmailA);
    fin_test_assert(($validAssign['status'] ?? '') === 'success', "Valid fee package assignment failed: " . ($validAssign['message'] ?? ''));

    // Attempt to create invoice in Tenant A using foreign fee plan B
    $today = date('Y-m-d');
    $foreignInv = $feeServiceA->createInvoice($studentA1, 'Tuition', 0, $today, $planB, $adminUserA, $uEmailA, ['institution_name' => $nameA], null);
    fin_test_assert(($foreignInv['status'] ?? '') === 'error', "Foreign fee plan was accepted during invoice creation.");
    echo "  [PASS] Tenant isolation strictly rejected foreign fee package assignment and invoice creation\n";

    // -----------------------------------------------------------------
    // CASE 3: Single Invoice with Plan Inheritance & Custom Overrides
    // -----------------------------------------------------------------
    echo "--- Case 3: Single Invoice Creation with Plan Inheritance ---\n";
    $normalDueDate = (new DateTime('now', new DateTimeZone('Asia/Karachi')))->modify('+10 days')->format('Y-m-d');
    // Initial assignment already invoices the contract. Do not bill the same package twice.
    $issued = $conn->prepare("SELECT id FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND fee_plan_id = ?");
    $issued->bind_param('iii', $tenantA, $studentA1, $planA);
    $issued->execute();
    $issuedRows = $issued->get_result()->fetch_all(MYSQLI_ASSOC);
    $issued->close();
    fin_test_assert(count($issuedRows) === 1, 'Expected one initial package invoice.');
    $inv1Id = (int)$issuedRows[0]['id'];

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
    fin_test_assert(abs((float)$directInvRow['total_amount'] - 650.00) < 0.01, "Direct 2nd Year invoice did not use the complete fee plan (expected 650.00, got {$directInvRow['total_amount']}).");
    fin_test_assert((int)$directInvRow['challan_sequence_no'] === 3, "Year-scoped challan sequence did not increment across single invoices.");

    // Verify Phase 4: fee_invoice_items persistence on single invoices
    $inv1Items = $conn->query("SELECT fee_head_title, amount, category_type FROM fee_invoice_items WHERE invoice_id = {$inv1Id} AND institution_id = {$tenantA}")->fetch_all(MYSQLI_ASSOC);
    fin_test_assert(count($inv1Items) > 0, "Single invoice #{$inv1Id} missing fee_invoice_items");
    $inv1Sum = (float)array_sum(array_column($inv1Items, 'amount'));
    fin_test_assert(abs($inv1Sum - 650.00) < 0.01, "fee_invoice_items sum ({$inv1Sum}) does not equal inv1 total (650.00)");

    $inv2Items = $conn->query("SELECT fee_head_title, amount FROM fee_invoice_items WHERE invoice_id = {$inv2Id} AND institution_id = {$tenantA}")->fetch_all(MYSQLI_ASSOC);
    fin_test_assert(count($inv2Items) === 1, "Custom invoice #{$inv2Id} expected 1 item, got " . count($inv2Items));
    fin_test_assert(abs((float)$inv2Items[0]['amount'] - 1000.00) < 0.01, "Custom invoice item amount mismatch");

    echo "  [PASS] Single invoices created cleanly with the shared plan total and custom amount\n";

    // -----------------------------------------------------------------
    // CASE 4: Bulk Invoice Generation with Fixed Batch Types
    // -----------------------------------------------------------------
    echo "--- Case 4: Bulk Invoice Generation ---\n";
    $futureDue = date('Y-m-d', strtotime('+30 days'));
    // Package totals must not be rebilled through the generic bulk endpoint.
    $blockedPackageBulk = $feeServiceA->bulkGenerateInvoices(
        'plan', $planA, null, 0, 'Grade 10', null, null,
        $futureDue, $adminUserA, $uEmailA, ['institution_name' => $nameA], null
    );
    fin_test_assert(($blockedPackageBulk['status'] ?? '') === 'error', 'Generic bulk billing accepted a package total outside its student contract.');

    $bulkTitle = "DEV_TEST Fixed Charge {$suffix}";
    $bulkHeadCode = "DEV_TEST_BULK_{$suffix}";
    $bulkHeadStmt = $conn->prepare("INSERT INTO fee_heads (institution_id, head_code, title, category_type, default_amount, is_active) VALUES (?, ?, ?, 'other_auxiliary', 650.00, 1)");
    $bulkHeadStmt->bind_param('iss', $tenantA, $bulkHeadCode, $bulkTitle);
    $bulkHeadStmt->execute();
    $bulkHeadId = (int)$conn->insert_id;
    $bulkHeadStmt->close();
    $structureStmt = $conn->prepare("INSERT INTO fee_structures (institution_id, fee_head_id, title, amount, frequency, class_name, category, description, is_active) VALUES (?, ?, ?, 650.00, 'one-time', 'Grade 10', 'other', 'DEV_TEST standalone bulk fixture', 1)");
    $structureStmt->bind_param('iis', $tenantA, $bulkHeadId, $bulkTitle);
    $structureStmt->execute();
    $bulkStructureId = (int)$conn->insert_id;
    $structureStmt->close();

    // Generate a legitimate standalone bulk charge from Fee Management.
    $bulkPreview = $feeServiceA->getBulkOneOffRunPreview($bulkStructureId, 'Grade 10', null, null, $futureDue);
    $bulkRes = $feeServiceA->bulkGenerateInvoices(
        'fixed', null, $bulkStructureId, 0, 'Grade 10', null, null,
        $futureDue, $adminUserA, $uEmailA, ['institution_name' => $nameA], null,
        (string)($bulkPreview['preview_key'] ?? '')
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
        $expectedBulkAmount = 650.00;
        fin_test_assert(abs((float)$bRow['total_amount'] - $expectedBulkAmount) < 0.01, "Bulk invoice total_amount mismatch.");
        fin_test_assert((int)$bRow['challan_sequence_no'] >= 4, "Bulk invoice did not receive dedicated challan sequence.");
        fin_test_assert(preg_match('/^\d{4}-\d{4}$/', (string)$bRow['consumer_number']) === 1, "Bulk invoice consumer_number does not match the configured {YEAR_4}-{SEQ_PAD4} pattern.");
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
    // Package concessions belong to the assignment contract. Exercise the
    // invoice-level discount workflow on a standalone charge instead.
    $discountFixture = $feeServiceA->createInvoice($studentA1, 'DEV_TEST Standalone Discount', 650.00, $normalDueDate, null, $adminUserA, $uEmailA, ['institution_name' => $nameA], null);
    fin_test_assert(($discountFixture['status'] ?? '') === 'success', 'Failed to create standalone discount fixture.');
    $discountInvoiceId = (int)$discountFixture['invoice_id'];
    $discRes = $feeServiceA->applyDiscount($discountInvoiceId, 50.00, 'Sibling Concession', $uEmailA);
    fin_test_assert(($discRes['status'] ?? '') === 'success', "Discount application failed: " . ($discRes['message'] ?? ''));

    $dChk = $conn->prepare("SELECT total_amount, discount_amount, discount_reason FROM fee_invoices WHERE id = ?");
    $dChk->bind_param('i', $discountInvoiceId);
    $dChk->execute();
    $dRow = $dChk->get_result()->fetch_assoc();
    $dChk->close();
    fin_test_assert(abs((float)$dRow['total_amount'] - 600.00) < 0.01, "Discount not deducted from total_amount (expected 600.00, got {$dRow['total_amount']}).");
    fin_test_assert(abs((float)$dRow['discount_amount'] - 50.00) < 0.01, "Discount amount not recorded (expected 50.00, got {$dRow['discount_amount']}).");
    fin_test_assert($dRow['discount_reason'] === 'Sibling Concession', "Discount reason not recorded.");
    $discountReport = FeeService::getPaymentReport($conn, $tenantA, $sessionA, 'custom', date('Y-01-01'), date('Y-12-31'), new DateTimeZone('UTC'));
    $discountInvoice = null;
    foreach ($discountReport['ledger_analytics']['receivable_aging']['invoices'] as $agingInvoice) {
        if ((int)$agingInvoice['invoice_id'] === $discountInvoiceId) {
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

    $sChk = $conn->prepare("SELECT i.id, i.total_amount, i.discount_amount, i.title, i.installment_group_id, i.installment_no, i.installment_count,
                                  COALESCE(SUM(fii.amount), 0) AS item_gross, COALESCE(SUM(fii.discount_amount), 0) AS item_discount
                           FROM fee_invoices i
                           LEFT JOIN fee_invoice_items fii ON fii.invoice_id = i.id AND fii.institution_id = i.institution_id
                           WHERE i.student_id = ? AND i.title LIKE '%(Inst%'
                           GROUP BY i.id ORDER BY i.id ASC");
    $sChk->bind_param('i', $studentA2);
    $sChk->execute();
    $splitRows = $sChk->get_result()->fetch_all(MYSQLI_ASSOC);
    $sChk->close();
    fin_test_assert(count($splitRows) === 2, "Expected 2 installment invoices after split.");
    fin_test_assert(abs((float)$splitRows[0]['total_amount'] - 500.00) < 0.01, "First installment amount incorrect.");
    fin_test_assert(abs((float)$splitRows[1]['total_amount'] - 500.00) < 0.01, "Second installment amount incorrect.");
    fin_test_assert((int)$splitRows[0]['installment_group_id'] === (int)$splitRows[1]['installment_group_id'], "Split invoices did not share structured group metadata.");
    fin_test_assert([(int)$splitRows[0]['installment_no'], (int)$splitRows[1]['installment_no']] === [1, 2], "Split installment sequence metadata is incorrect.");
    fin_test_assert((int)$splitRows[0]['installment_count'] === 2 && (int)$splitRows[1]['installment_count'] === 2, "Split installment count metadata is incorrect.");
    foreach ($splitRows as $splitRow) {
        fin_test_assert(abs(((float)$splitRow['item_gross'] - (float)$splitRow['item_discount']) - (float)$splitRow['total_amount']) < 0.01, "Split invoice item totals do not reconcile to the header.");
        fin_test_assert(abs((float)$splitRow['item_discount'] - (float)$splitRow['discount_amount']) < 0.01, "Split invoice item discounts do not reconcile to the header.");
    }
    echo "  [PASS] Discount and installment split executed cleanly with audit compliance\n";

    // -----------------------------------------------------------------
    // CASE 6: Late Fee Penalty Engine & Audit Amount Recording
    // -----------------------------------------------------------------
    echo "--- Case 6: Late Fee Penalty Engine ---\n";
    // Configure late fee policy: fixed penalty 25.00, grace 0 days
    $setStmt = $conn->prepare("INSERT INTO global_attendance_settings (institution_id, scanner_class_name, late_fee_type, late_fee_value, late_fee_grace_days, late_fee_enabled, late_fee_apply_on_print) VALUES (?, '', 'fixed', 25.00, 0, 1, 0) ON DUPLICATE KEY UPDATE late_fee_type = 'fixed', late_fee_value = 25.00, late_fee_grace_days = 0, late_fee_enabled = 1, late_fee_apply_on_print = 0");
    $setStmt->bind_param('i', $tenantA);
    fin_test_assert($setStmt->execute(), "Could not initialize penalty settings.");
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
    $pctFutureDate = date('Y-m-d', strtotime('+1 day'));
    $pctInvRes = $feeServiceA->createInvoice($studentA2, 'Percentage Test Fee', 100.00, $pctFutureDate, null, $adminUserA, $uEmailA, ['institution_name' => $nameA], null);
    fin_test_assert(($pctInvRes['status'] ?? '') === 'success', "Failed to create percentage test invoice");
    $pctInvId = (int)$pctInvRes['invoice_id'];
    $conn->query("UPDATE fee_invoices SET due_date = '{$pastDate}' WHERE id = {$pctInvId} AND institution_id = {$tenantA}");

    $conn->query("UPDATE global_attendance_settings SET late_fee_type = 'percentage', late_fee_value = 10.00, late_fee_grace_days = 0, late_fee_enabled = 1 WHERE institution_id = {$tenantA}");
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
    // Partial payment: Pay 200.00 via cash on the 650.00 package invoice.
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

    // Pay remaining balance (450.00) via bank_transfer.
    $pay2 = $feeServiceA->recordPayment($inv1Id, 450.00, 'bank_transfer', $adminUserA, $uEmailA, ['institution_name' => $nameA], null, null, false, 'DEV_TEST_FINAL_' . $inv1Id);
    fin_test_assert(($pay2['status'] ?? '') === 'success', "Final payment failed: " . ($pay2['message'] ?? ''));

    $invChk = $conn->prepare("SELECT total_amount, paid_amount, status FROM fee_invoices WHERE id = ?");
    $invChk->bind_param('i', $inv1Id);
    $invChk->execute();
    $inv1State2 = $invChk->get_result()->fetch_assoc();
    $invChk->close();
    fin_test_assert(abs((float)$inv1State2['paid_amount'] - 650.00) < 0.01, "Paid amount mismatch after full payment.");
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

    $decimalInv = $feeServiceA->createInvoice($studentA2, 'Decimal Precision Invoice', 100.01, date('Y-m-d', strtotime('+20 days')), null, $adminUserA, $uEmailA, ['institution_name' => $nameA], null);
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
    // Bulk collection intentionally requires one student/session per request.
    $unpaidStmt = $conn->prepare("SELECT id, student_id, session_id FROM fee_invoices WHERE institution_id = ? AND status IN ('unpaid','partial','overdue') AND paid_amount < total_amount ORDER BY student_id, session_id, id");
    $unpaidStmt->bind_param('i', $tenantA);
    $unpaidStmt->execute();
    $unpaidRows = $unpaidStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $unpaidStmt->close();
    $unpaidList = array_map('intval', array_column($unpaidRows, 'id'));
    fin_test_assert(!empty($unpaidList), "Expected unpaid invoices for bulk mark paid.");

    $bulkGroups = [];
    foreach ($unpaidRows as $unpaidRow) {
        $bulkGroups[$unpaidRow['student_id'] . ':' . $unpaidRow['session_id']][] = (int)$unpaidRow['id'];
    }
    foreach ($bulkGroups as $bulkGroupIds) {
        $bulkMarkRes = $feeServiceA->bulkMarkPaid($bulkGroupIds, $adminUserA, $uEmailA, ['institution_name' => $nameA]);
        fin_test_assert(($bulkMarkRes['status'] ?? '') === 'success', "Bulk mark paid failed: " . ($bulkMarkRes['message'] ?? ''));
    }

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
    // CASE 11: Staged Bank Reconciliation & Ledger Posting
    // -----------------------------------------------------------------
    echo "--- Case 11: Staged Bank Reconciliation & Ledger Posting ---\n";
    $consA1 = "CONS-A1-{$suffix}";

    // Seed Invoice A1: Exact candidate (500.00)
    $invA1Res = $feeServiceA->createInvoice($studentA1, 'Retirement Test Invoice', 500.00, $normalDueDate, null, $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    $invA1Id = (int)$invA1Res['invoice_id'];
    $conn->query("UPDATE fee_invoices SET consumer_number = '{$consA1}' WHERE id = {$invA1Id}");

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

    // 1. Upload only stages the statement; it must not mutate the invoice.
    $scrollFile = tempnam(sys_get_temp_dir(), 'DEV_TEST_RECON_');
    $statementDate = (new DateTimeImmutable('today', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');
    file_put_contents($scrollFile, "reference_no,amount,date\n{$consA1},500.00,{$statementDate}\n");
    $dummyFile = [
        'name'     => "DEV_TEST_bank_scroll_1.csv",
        'type'     => 'text/csv',
        'tmp_name' => $scrollFile,
        'error'    => UPLOAD_ERR_OK,
        'size'     => filesize($scrollFile)
    ];
    $_SESSION['email'] = $uEmailA;
    $uploadRes = $feeServiceA->uploadBankScroll($dummyFile, $adminUserA, 'Test Bank Alfalah', $statementDate);
    fin_test_assert(($uploadRes['status'] ?? '') === 'success', "Bank statement staging failed: " . ($uploadRes['message'] ?? ''));
    $batchId = (int)($uploadRes['batch_id'] ?? 0);
    $stagedInvoice = $conn->query("SELECT paid_amount FROM fee_invoices WHERE id = {$invA1Id}")->fetch_assoc();
    fin_test_assert($batchId > 0 && abs((float)$stagedInvoice['paid_amount']) < 0.01, 'Uploading stages rows without changing the invoice balance.');

    $rows = $feeServiceA->getBankScrollBatchRows($batchId);
    fin_test_assert(count($rows) === 1 && ($rows[0]['match_status'] ?? '') === 'matched', 'The exact consumer reference is matched for review.');

    // 2. Posting the selected reviewed row uses FeePaymentService and creates the BRV.
    $bank = new BankReconciliationService($conn, $tenantA, $sessionA, new DateTimeZone('Asia/Karachi'));
    [$posterId, $posterEmail] = $bankActors['poster'];
    $selectedRows = [(int)$rows[0]['id']];
    $early = $feeServiceA->postBankScrollRows($batchId, $selectedRows, $posterId, $posterEmail, ['institution_name' => $nameA]);
    fin_test_assert($early['status'] === 'error', 'An unapproved statement was posted.');
    $bank->approveStatement($batchId, ...$bankActors['reviewer']);
    $postRes = $feeServiceA->postBankScrollRows($batchId, $selectedRows, $posterId, $posterEmail, ['institution_name' => $nameA]);
    fin_test_assert(($postRes['status'] ?? '') === 'success' && (int)($postRes['posted_count'] ?? 0) === 1, "Matched reconciliation row failed to post: " . ($bank->getRows($batchId)[0]['exception_reason'] ?? $postRes['message'] ?? ''));
    $payRowA1 = $conn->query("SELECT id, payment_method FROM fee_payments WHERE invoice_id = {$invA1Id} AND status = 'captured'")->fetch_assoc();
    fin_test_assert($payRowA1 !== null && $payRowA1['payment_method'] === 'bank_transfer', "Fee payment record not found or wrong method");

    // Verify Daybook BRV voucher created
    $vChkRes = $conn->query("
        SELECT v.id, v.voucher_no, vt.type_code
        FROM accounting_vouchers v
        JOIN accounting_voucher_types vt ON vt.id = v.voucher_type_id
        WHERE v.institution_id = {$tenantA} AND v.source_module = 'fee_payment' AND v.source_id = {$payRowA1['id']}
    ");
    $vChk = $vChkRes ? $vChkRes->fetch_assoc() : null;
    fin_test_assert($vChk !== null && $vChk['type_code'] === 'BRV', "Automated BRV accounting voucher not found for bank payment");
    echo "  [PASS] Reconciled payment posts through the central payment service and generates a Daybook BRV\n";

    // 3. Re-uploading the same file is idempotently rejected.
    $duplicateUpload = $feeServiceA->uploadBankScroll($dummyFile, $adminUserA, 'Test Bank Alfalah', date('Y-m-d'));
    fin_test_assert(($duplicateUpload['status'] ?? '') === 'error' && (int)($duplicateUpload['batch_id'] ?? 0) === $batchId, 'The same source statement cannot be uploaded twice.');


    // -----------------------------------------------------------------
    // CASE 12: Item-Level Payment Allocation
    // -----------------------------------------------------------------
    echo "--- Case 12: Item-Level Payment Allocation ---\n";

    // Use a standalone itemized charge because the student's package contract is
    // already fully issued and must not be billed a second time.
    $itemInvRes = $feeServiceA->createInvoice(
        $studentA1,
        'DEV_TEST_ItemAlloc Invoice',
        650.00,
        date('Y-m-d', strtotime('+20 days')),
        null,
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

    // --- Partial payment: allocate 200.00 to the first unpaid item ---
    $partialAmount = 200.00;
    $partialRes = $feeServiceA->recordPayment($itemInvId, $partialAmount, 'cash', $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($partialRes['status'] ?? '') === 'success', "Partial item payment failed: " . ($partialRes['message'] ?? ''));

    // First item should be fully paid; remaining items should be 0
    $chkAfterPartial = $conn->query("SELECT id, amount, paid_amount FROM fee_invoice_items WHERE invoice_id = {$itemInvId} ORDER BY sort_order ASC, id ASC");
    $itemsAfterPartial = $chkAfterPartial->fetch_all(MYSQLI_ASSOC);
    fin_test_assert(
        abs((float)$itemsAfterPartial[0]['paid_amount'] - $partialAmount) < 0.01,
        "First item paid_amount mismatch after partial payment (expected {$partialAmount}, got {$itemsAfterPartial[0]['paid_amount']})."
    );
    if (count($itemsAfterPartial) > 1) {
        fin_test_assert(
            abs((float)$itemsAfterPartial[1]['paid_amount'] - 0.00) < 0.01,
            "Second item should be 0.00 after partial payment filling only first item."
        );
    }
    echo "  [PASS] Partial payment allocates to first item(s) in order\n";

    // --- Full payment: pay the remaining balance ---
    $remaining = round($totalItemBilled - $partialAmount, 2);
    $fullRes = $feeServiceA->recordPayment($itemInvId, $remaining, 'bank_transfer', $adminUserA, $uEmailA, ['institution_name' => $nameA], null, null, false, 'DEV_TEST_ITEM_' . $itemInvId);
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
    // CASE 13: Scholarship/Concession Plans Remain Face-Value Packages
    // -----------------------------------------------------------------
    echo "--- Case 13: Scholarship Package Plan Billing ---\n";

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
    fin_test_assert(($policyRes['status'] ?? '') === 'error', "Scholarship plans must not accept concession policies.");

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
    fin_test_assert(abs((float)$policyInv['total_amount'] - 1000.00) < 0.01, "Package invoice total mismatch.");
    fin_test_assert(abs((float)$policyInv['discount_amount']) < 0.01, "Package invoice should not auto-apply policy discount.");
    fin_test_assert(($policyInv['discount_reason'] ?? '') === '', "Package invoice should not inherit policy reason automatically.");

    $policyItems = $conn->query("SELECT SUM(amount) AS gross_sum, SUM(discount_amount) AS discount_sum, SUM(amount - discount_amount) AS net_sum FROM fee_invoice_items WHERE invoice_id = {$policyInvId}")->fetch_assoc();
    fin_test_assert(abs((float)$policyItems['gross_sum'] - 1000.00) < 0.01, "Policy invoice item gross sum mismatch.");
    fin_test_assert(abs((float)$policyItems['discount_sum']) < 0.01, "Package invoice item discount sum mismatch.");
    fin_test_assert(abs((float)$policyItems['net_sum'] - 1000.00) < 0.01, "Package invoice item net sum mismatch.");

    $policyPayRes = $feeServiceA->recordPayment($policyInvId, 1000.00, 'cash', $adminUserA, $uEmailA, ['institution_name' => $nameA]);
    fin_test_assert(($policyPayRes['status'] ?? '') === 'success', "Policy invoice full payment failed: " . ($policyPayRes['message'] ?? ''));
    $policyPaid = $conn->query("SELECT paid_amount, status FROM fee_invoices WHERE id = {$policyInvId}")->fetch_assoc();
    fin_test_assert(abs((float)$policyPaid['paid_amount'] - 1000.00) < 0.01 && $policyPaid['status'] === 'paid', "Policy invoice did not close as paid.");
    $policyBulkDate = date('Y-m-d', strtotime('+26 days'));
    $policyBulkRes = $feeServiceA->bulkGenerateInvoices('plan', $policyPlanId, null, 0.00, 'Grade 10', null, null, $policyBulkDate, $adminUserA, $uEmailA, ['institution_name' => $nameA], null);
    fin_test_assert(($policyBulkRes['status'] ?? '') === 'error', 'Generic bulk billing duplicated a package/concession contract.');
    $policyBulkCount = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE institution_id = {$tenantA} AND fee_plan_id = {$policyPlanId} AND due_date = '{$policyBulkDate}'")->fetch_row()[0];
    fin_test_assert($policyBulkCount === 0, 'Rejected package bulk billing still created invoice rows.');
    echo "  [PASS] Scholarship/concession plans bill their configured package value without hidden policy auto-discounts\n";

    echo "\n🎉 ALL 13 FINANCE & RECONCILIATION TEST CASES PASSED SUCCESSFULLY!\n";


} catch (Throwable $e) {
    fwrite(STDERR, "\nFAIL: " . $e->getFile() . ":" . $e->getLine() . " - " . $e->getMessage() . "\n");
    fwrite(STDERR, $e->getTraceAsString() . "\n");
    $exitCode = 1;
} finally {
    if (isset($scrollFile) && is_string($scrollFile) && is_file($scrollFile)) {
        unlink($scrollFile);
    }
    // Teardown test institutions and related records
    foreach ([$tenantA, $tenantB] as $tId) {
        if ($tId > 0) {
            $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_account_mappings WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_voucher_sequences WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM accounting_accounts WHERE institution_id = {$tId}");
            $tblCheck = $conn->query("SHOW TABLES LIKE 'fee_bank_scroll_batches'");
            if ($tblCheck && $tblCheck->num_rows > 0) {
                $conn->query("DELETE FROM fee_bank_scroll_rows WHERE institution_id = {$tId}");
                $conn->query("DELETE FROM fee_bank_scroll_batches WHERE institution_id = {$tId}");
            }
            $conn->query("DELETE FROM fee_invoice_items WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_heads WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_payments WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_challan_sequences WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_concession_policies WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_plan_items WHERE plan_id IN (SELECT id FROM fee_plans WHERE institution_id = {$tId})");
            $conn->query("DELETE FROM fee_plans WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM global_attendance_settings WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM student_admissions WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM students WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM admin_logs WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM departments WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM academic_classes WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM academic_class_sections WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM audit_events WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM users WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM institutions WHERE id = {$tId}");
        }
    }
}

exit($exitCode);
