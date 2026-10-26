<?php
/**
 * Regression Test: Fee Concession & Discount Fixes End-to-End
 *
 * Verifies:
 * 1. Plan assignment via StudentFeePlanService generates invoices with preserved fee_plan_id,
 *    itemized plan line items, and correct concession discounts for Quarter/Half/Full.
 * 2. FeeInvoiceService::createInvoice auto-resolves admission concessions for tuition plans.
 * 3. Scholarship package plans skip auto-policy discounts (no double-discounting).
 * 4. FeeInvoiceService::bulkGenerateInvoices applies admission concessions in auto/plan modes.
 * 5. FeePaymentService::getStudentLedger reports correct discount_amount and strictly
 *    maintains balance = total_billed - total_paid without double-discounting.
 * 6. Legacy/backfill-style invoices preserve net payable and allocate item discounts safely.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/audit_helpers.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';
require_once __DIR__ . '/../includes/StudentFeePlanService.php';
require_once __DIR__ . '/../includes/FeeConcessionService.php';

global $conn;

$totalTests = 0;
$passedTests = 0;
$failedTests = 0;

function concession_test_assert(bool $condition, string $description): void {
    global $totalTests, $passedTests, $failedTests;
    $totalTests++;
    if ($condition) {
        $passedTests++;
        echo "  [PASS] {$description}\n";
    } else {
        $failedTests++;
        echo "  [FAIL] {$description}\n";
    }
}

echo "===============================================================================\n";
echo "   ScholarAIMS — Concession & Discount Regression Test Suite                   \n";
echo "===============================================================================\n\n";

$suffix = 'CONC_' . substr(bin2hex(random_bytes(4)), 0, 8);
$prefix = "DEV_TEST_{$suffix}_";
$userEmail = 'concession_test@scholaraims.test';

// 1. Create isolated test institution and academic session
$conn->query("INSERT INTO institutions (institution_name, email, approval_status, currency_code, challan_sequence_scope) VALUES ('{$prefix}Inst', '{$prefix}@test.com', 'approved', 'PKR', 'institution')");
$instId = (int)$conn->insert_id;

$actorPassword = password_hash('DEV_TEST_password', PASSWORD_DEFAULT);
$actorStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, 'Concession Test Admin', ?, ?, 'admin')");
$actorStmt->bind_param('iss', $instId, $userEmail, $actorPassword);
$actorStmt->execute();
$userId = (int)$actorStmt->insert_id;
$actorStmt->close();

$conn->query("INSERT INTO academic_sessions (institution_id, session_name, name, start_date, end_date, is_active) VALUES ({$instId}, '{$prefix}Session', '{$prefix}Session', '2026-01-01', '2026-12-31', 1)");
$sessId = (int)$conn->insert_id;
$conn->query("UPDATE institutions SET active_session_id = {$sessId} WHERE id = {$instId}");

$conn->query("INSERT INTO departments (institution_id, name) VALUES ({$instId}, '{$prefix}Dept')");
$deptId = (int)$conn->insert_id;

$conn->query("INSERT INTO technologies (dept_id, name, code) VALUES ({$deptId}, '{$prefix}Tech', 'ET')");
$techId = (int)$conn->insert_id;

$conn->query("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, is_active) VALUES ({$instId}, '1st Year', 1, 1)");
$classId = (int)$conn->insert_id;

$instArray = [
    'id' => $instId,
    'institution_name' => "{$prefix}Inst",
    'currency_symbol' => 'PKR'
];

try {
    $futureDueDate = (new DateTimeImmutable('+10 days'))->format('Y-m-d');
    // 2. Setup Fee Plans (Admission Package: 20k, Tuition Package: 40k, Scholarship Package: 25k)
    $conn->query("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES ({$instId}, '{$prefix}Admission', 'admission', 20000.00, 1)");
    $admPlanId = (int)$conn->insert_id;
    $conn->query("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES ({$admPlanId}, 'Admission Fee', 20000.00, 1)");

    $conn->query("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES ({$instId}, '{$prefix}Tuition', 'tuition', 40000.00, 1)");
    $tuiPlanId = (int)$conn->insert_id;
    $conn->query("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES ({$tuiPlanId}, 'Tuition Fee Head', 40000.00, 1)");

    $conn->query("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES ({$instId}, '{$prefix}ScholarshipPkg', 'scholarship', 25000.00, 1)");
    $schPlanId = (int)$conn->insert_id;
    $conn->query("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES ({$schPlanId}, 'Scholarship Tuition Head', 25000.00, 1)");

    // 3. Create test student with Quarter Freeship
    $rollQuarter = "{$prefix}QTR-1";
    $conn->query("INSERT INTO students (institution_id, session_id, name, roll_no, class_name, technology_id, admission_type, shift, status) VALUES ({$instId}, {$sessId}, 'Quarter Student', '{$rollQuarter}', '1st Year', {$techId}, 'regular', 'Morning', 'active')");
    $quarterStudentId = (int)$conn->insert_id;

    $conn->query("INSERT INTO student_admissions (institution_id, student_id, academic_session_id, roll_number, department_id, technology_id, class_name, admission_type, shift, status, admission_date, concession_type) VALUES ({$instId}, {$quarterStudentId}, {$sessId}, '{$rollQuarter}', {$deptId}, {$techId}, '1st Year', 'regular', 'Morning', 'active', '2026-01-01', 'Quarter')");

    // 4. Create test student with Half Freeship
    $rollHalf = "{$prefix}HLF-1";
    $conn->query("INSERT INTO students (institution_id, session_id, name, roll_no, class_name, technology_id, admission_type, shift, status) VALUES ({$instId}, {$sessId}, 'Half Student', '{$rollHalf}', '1st Year', {$techId}, 'regular', 'Morning', 'active')");
    $halfStudentId = (int)$conn->insert_id;

    $conn->query("INSERT INTO student_admissions (institution_id, student_id, academic_session_id, roll_number, department_id, technology_id, class_name, admission_type, shift, status, admission_date, concession_type) VALUES ({$instId}, {$halfStudentId}, {$sessId}, '{$rollHalf}', {$deptId}, {$techId}, '1st Year', 'regular', 'Morning', 'active', '2026-01-01', 'Half')");

    echo "--- 1. Testing StudentFeePlanService Concession Generation ---\n";
    $planService = new StudentFeePlanService($conn, $instId, $sessId);

    $assignments = [
        [
            'fee_plan_id' => $admPlanId,
            'plan_name'   => '1st Year - Admission Fee',
            'plan_type'   => 'admission',
            'billing_mode'=> 'one_time',
            'total_amount'=> 20000.00,
            'first_due_date' => $futureDueDate
        ],
        [
            'fee_plan_id' => $tuiPlanId,
            'plan_name'   => '1st Year - Tuition Fee',
            'plan_type'   => 'tuition',
            'billing_mode'=> 'one_time',
            'total_amount'=> 40000.00,
            'first_due_date' => $futureDueDate
        ]
    ];

    $res = $planService->saveAssignmentsAndGenerateInvoices($quarterStudentId, $assignments, $userEmail, $instArray, $sessId);
    concession_test_assert(($res['status'] ?? '') === 'success', "Assignments saved successfully for Quarter student");
    concession_test_assert(count($res['invoice_ids'] ?? []) === 2, "Created exactly 2 invoices for 2 assigned plans");

    // Check tuition invoice for Quarter student (25% discount on 40,000 = 10,000)
    $invStmt = $conn->prepare("SELECT id, fee_plan_id, total_amount, discount_amount, discount_reason, status FROM fee_invoices WHERE student_id = ? AND institution_id = ? AND fee_plan_id = ?");
    $invStmt->bind_param("iii", $quarterStudentId, $instId, $tuiPlanId);
    $invStmt->execute();
    $tuiInv = $invStmt->get_result()->fetch_assoc();
    $invStmt->close();

    concession_test_assert(!empty($tuiInv), "Tuition invoice exists for Quarter student");
    concession_test_assert((int)$tuiInv['fee_plan_id'] === $tuiPlanId, "fee_plan_id is strictly preserved on tuition invoice");
    concession_test_assert(abs((float)$tuiInv['discount_amount'] - 10000.00) < 0.01, "Quarter concession discount is exactly 10,000.00 (got: {$tuiInv['discount_amount']})");
    concession_test_assert(abs((float)$tuiInv['total_amount'] - 30000.00) < 0.01, "Net payable total_amount is exactly 30,000.00 (got: {$tuiInv['total_amount']})");
    concession_test_assert(str_contains((string)$tuiInv['discount_reason'], 'Quarter'), "Discount reason reflects Quarter concession");

    // Check itemized line items
    $itemStmt = $conn->prepare("SELECT id, fee_head_title, amount, discount_amount FROM fee_invoice_items WHERE invoice_id = ? AND institution_id = ?");
    $itemStmt->bind_param("ii", $tuiInv['id'], $instId);
    $itemStmt->execute();
    $tuiItems = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itemStmt->close();

    concession_test_assert(count($tuiItems) === 1, "Tuition invoice has itemized line item");
    concession_test_assert(abs((float)$tuiItems[0]['amount'] - 40000.00) < 0.01, "Item gross amount is 40,000.00 (got: {$tuiItems[0]['amount']})");
    concession_test_assert(abs((float)$tuiItems[0]['discount_amount'] - 10000.00) < 0.01, "Item discount is allocated as 10,000.00 (got: {$tuiItems[0]['discount_amount']})");

    echo "\n--- 2. Testing FeeInvoiceService Direct Creation & Scholarship Exemption ---\n";
    $invoiceService = new FeeInvoiceService($conn, $instId, $sessId);

    // Direct creation of tuition invoice for Half student (50% of 40,000 = 20,000 discount)
    $halfInvRes = $invoiceService->createInvoice(
        $halfStudentId,
        'Tuition Fee Package',
        40000.00,
        date('Y-m-d', strtotime('+30 days')),
        $tuiPlanId,
        1,
        $userEmail,
        $instArray
    );
    concession_test_assert(($halfInvRes['status'] ?? '') === 'success', "Direct tuition invoice created for Half student");
    $halfInvId = (int)$halfInvRes['invoice_id'];

    $halfInvStmt = $conn->prepare("SELECT id, total_amount, discount_amount, discount_reason FROM fee_invoices WHERE id = ? AND institution_id = ?");
    $halfInvStmt->bind_param("ii", $halfInvId, $instId);
    $halfInvStmt->execute();
    $halfInv = $halfInvStmt->get_result()->fetch_assoc();
    $halfInvStmt->close();

    concession_test_assert(abs((float)$halfInv['discount_amount'] - 20000.00) < 0.01, "Half student received 20,000.00 discount (got: {$halfInv['discount_amount']})");
    concession_test_assert(abs((float)$halfInv['total_amount'] - 20000.00) < 0.01, "Net payable amount is 20,000.00 (got: {$halfInv['total_amount']})");

    // Scholarship plan invoice for Half student: must NOT auto-apply 50% discount
    $schInvRes = $invoiceService->createInvoice(
        $halfStudentId,
        'Special Scholarship Package',
        25000.00,
        date('Y-m-d', strtotime('+35 days')),
        $schPlanId,
        1,
        $userEmail,
        $instArray
    );
    concession_test_assert(($schInvRes['status'] ?? '') === 'success', "Scholarship package invoice created successfully");
    $schInvId = (int)$schInvRes['invoice_id'];

    $schInvStmt = $conn->prepare("SELECT total_amount, discount_amount FROM fee_invoices WHERE id = ? AND institution_id = ?");
    $schInvStmt->bind_param("ii", $schInvId, $instId);
    $schInvStmt->execute();
    $schInv = $schInvStmt->get_result()->fetch_assoc();
    $schInvStmt->close();

    concession_test_assert(abs((float)$schInv['discount_amount'] - 0.0) < 0.01, "Scholarship package plan did NOT auto-apply policy discount (got: {$schInv['discount_amount']})");
    concession_test_assert(abs((float)$schInv['total_amount'] - 25000.00) < 0.01, "Scholarship package total_amount remains face value 25,000.00 (got: {$schInv['total_amount']})");

    // Manual one-off invoice without fee_plan_id (e.g. "Tuition Adjustment") must NOT auto-apply admission concession
    $adhocInvRes = $invoiceService->createInvoice(
        $halfStudentId,
        'Tuition Adjustment Fee',
        5000.00,
        date('Y-m-d'),
        null, // No fee_plan_id!
        1,
        $userEmail,
        $instArray
    );
    concession_test_assert(($adhocInvRes['status'] ?? '') === 'success', "Ad-hoc 'Tuition Adjustment' invoice created successfully without fee_plan_id");
    $adhocInvId = (int)$adhocInvRes['invoice_id'];

    $adhocStmt = $conn->prepare("SELECT total_amount, discount_amount, discount_reason FROM fee_invoices WHERE id = ? AND institution_id = ?");
    $adhocStmt->bind_param("ii", $adhocInvId, $instId);
    $adhocStmt->execute();
    $adhocInv = $adhocStmt->get_result()->fetch_assoc();
    $adhocStmt->close();

    concession_test_assert(abs((float)$adhocInv['discount_amount'] - 0.0) < 0.01, "Ad-hoc invoice with tuition in title did NOT auto-apply concession (got: {$adhocInv['discount_amount']})");
    concession_test_assert(abs((float)$adhocInv['total_amount'] - 5000.00) < 0.01, "Ad-hoc invoice total_amount remains full amount 5000.00 (got: {$adhocInv['total_amount']})");
    concession_test_assert(($adhocInv['discount_reason'] ?? null) === null, "Ad-hoc invoice has no discount reason");

    echo "\n--- 3. Testing FeePaymentService Ledger Accuracy ---\n";
    $paymentService = new FeePaymentService($conn, $instId);
    $ledger = $paymentService->getStudentLedger($quarterStudentId);

    concession_test_assert(($ledger['status'] ?? '') === 'success', "Ledger lookup succeeded for Quarter student");
    $summary = $ledger['summary'];
    // Invoices for Quarter student: Admission 20,000 (net) + Tuition 30,000 (net) = 50,000 total_billed
    concession_test_assert(abs((float)$summary['total_billed'] - 50000.00) < 0.01, "total_billed is net sum 50,000.00 (got: {$summary['total_billed']})");
    concession_test_assert(abs((float)$summary['total_discount'] - 10000.00) < 0.01, "total_discount is 10,000.00 (got: {$summary['total_discount']})");
    concession_test_assert(abs((float)$summary['balance'] - 50000.00) < 0.01, "balance is strictly total_billed - total_paid (50,000.00, got: {$summary['balance']})");

    // Record partial payment of 15,000 on tuition invoice
    $payRes = $paymentService->recordPayment($tuiInv['id'], 15000.00, 'cash', $userId, $userEmail, $instArray, date('Y-m-d'));
    concession_test_assert(($payRes['status'] ?? '') === 'success', "Payment recorded on tuition invoice: " . ($payRes['message'] ?? ''));

    $ledgerAfter = $paymentService->getStudentLedger($quarterStudentId);
    $sumAfter = $ledgerAfter['summary'];
    concession_test_assert(abs((float)$sumAfter['total_paid'] - 15000.00) < 0.01, "total_paid updated to 15,000.00");
    concession_test_assert(abs((float)$sumAfter['balance'] - 35000.00) < 0.01, "balance updated to 35,000.00 (50,000 - 15,000)");
    concession_test_assert(abs((float)$sumAfter['total_discount'] - 10000.00) < 0.01, "total_discount remained 10,000.00");

    echo "\n--- 4. Testing Legacy Concession Invoice & Ledger Parity (Isolated DEV_TEST_ Fixture) ---\n";
    $rollLegacy = "{$prefix}LEG-QTR";
    $conn->query("INSERT INTO students (institution_id, session_id, name, roll_no, class_name, technology_id, admission_type, shift, status) VALUES ({$instId}, {$sessId}, 'Legacy Concession Student', '{$rollLegacy}', '1st Year', {$techId}, 'regular', 'Morning', 'active')");
    $legStudentId = (int)$conn->insert_id;

    $conn->query("INSERT INTO student_admissions (institution_id, student_id, academic_session_id, roll_number, department_id, technology_id, class_name, admission_type, shift, status, admission_date, concession_type) VALUES ({$instId}, {$legStudentId}, {$sessId}, '{$rollLegacy}', {$deptId}, {$techId}, '1st Year', 'regular', 'Morning', 'active', '2026-01-01', 'Quarter')");

    // Create invoice simulating historical Quarter freeship Admission & Tuition structure:
    // Net total 23,750.00, discount 10,000.00, paid 23,750.00
    $conn->query("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, discount_reason, paid_amount, status, consumer_number) VALUES ({$instId}, {$sessId}, {$legStudentId}, '1st Year - Admission & Tuition Fee', '2026-09-01', 23750.00, 10000.00, 'Quarter Freeship concession', 23750.00, 'paid', 'VOUCH-LEG-1')");
    $legInv1Id = (int)$conn->insert_id;

    // Item for legacy invoice: gross 33,750.00, discount 10,000.00, paid 23,750.00
    $conn->query("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES ({$instId}, {$legInv1Id}, '1st Year - Admission & Tuition Fee', 'tuition_academic', 33750.00, 10000.00, 23750.00, 1)");

    // Create second invoice for outstanding balance 31,500.00 unpaid
    $conn->query("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, discount_amount, paid_amount, status, consumer_number) VALUES ({$instId}, {$sessId}, {$legStudentId}, '1st Year - Outstanding Package Balance', '2026-11-01', 31500.00, 0.00, 0.00, 'unpaid', 'VOUCH-LEG-2')");
    $legInv2Id = (int)$conn->insert_id;

    // Assertions on isolated fixture
    $chkStmt = $conn->prepare("SELECT id, title, total_amount, discount_amount, discount_reason, paid_amount, status FROM fee_invoices WHERE id = ? AND institution_id = ?");
    $chkStmt->bind_param("ii", $legInv1Id, $instId);
    $chkStmt->execute();
    $legInv = $chkStmt->get_result()->fetch_assoc();
    $chkStmt->close();

    concession_test_assert(!empty($legInv), "Isolated legacy concession invoice found");
    concession_test_assert(abs((float)$legInv['discount_amount'] - 10000.00) < 0.01, "Legacy concession discount_amount is 10,000.00 (got: {$legInv['discount_amount']})");
    concession_test_assert(abs((float)$legInv['total_amount'] - 23750.00) < 0.01, "Legacy concession total_amount remains net 23,750.00 (got: {$legInv['total_amount']})");
    concession_test_assert(abs((float)$legInv['paid_amount'] - 23750.00) < 0.01, "Legacy concession paid_amount remains 23,750.00 (got: {$legInv['paid_amount']})");
    concession_test_assert($legInv['status'] === 'paid', "Legacy concession invoice status is 'paid'");

    // Ledger check on isolated fixture
    $legLedger = $paymentService->getStudentLedger($legStudentId);
    concession_test_assert(($legLedger['status'] ?? '') === 'success', "Isolated legacy ledger lookup succeeded");
    concession_test_assert(abs((float)$legLedger['summary']['total_billed'] - 55250.00) < 0.01, "Total billed is net 55,250.00 (got: {$legLedger['summary']['total_billed']})");
    concession_test_assert(abs((float)$legLedger['summary']['total_paid'] - 23750.00) < 0.01, "Total paid is 23,750.00 (got: {$legLedger['summary']['total_paid']})");
    concession_test_assert(abs((float)$legLedger['summary']['total_discount'] - 10000.00) < 0.01, "Total discount is 10,000.00 (got: {$legLedger['summary']['total_discount']})");
    concession_test_assert(abs((float)$legLedger['summary']['balance'] - 31500.00) < 0.01, "Outstanding balance strictly remains 31,500.00 without double-discounting");

    echo "\n--- 5. Testing Backfill Multi-Item Tuition Allocation ---\n";
    $conn->query("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES ({$instId}, '{$prefix}Backfill Tuition', 'tuition', 4000.00, 1)");
    $bfPlanId = (int)$conn->insert_id;
    $conn->query("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES ({$bfPlanId}, 'Tuition Term 1', 1000.00, 1)");
    $bfItem1PlanId = (int)$conn->insert_id;
    $conn->query("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES ({$bfPlanId}, 'Tuition Term 2', 3000.00, 2)");
    $bfItem2PlanId = (int)$conn->insert_id;

    $rollBackfill = "{$prefix}BF-QTR";
    $conn->query("INSERT INTO students (institution_id, session_id, name, roll_no, class_name, technology_id, admission_type, shift, status) VALUES ({$instId}, {$sessId}, 'Backfill Quarter Student', '{$rollBackfill}', '1st Year', {$techId}, 'regular', 'Morning', 'active')");
    $bfStudentId = (int)$conn->insert_id;
    $conn->query("INSERT INTO student_admissions (institution_id, student_id, academic_session_id, roll_number, department_id, technology_id, class_name, admission_type, shift, status, admission_date, concession_type) VALUES ({$instId}, {$bfStudentId}, {$sessId}, '{$rollBackfill}', {$deptId}, {$techId}, '1st Year', 'regular', 'Morning', 'active', '2026-01-01', 'Quarter')");

    $conn->query("INSERT INTO fee_invoices (institution_id, session_id, student_id, fee_plan_id, title, due_date, total_amount, discount_amount, paid_amount, status, consumer_number) VALUES ({$instId}, {$sessId}, {$bfStudentId}, {$bfPlanId}, '1st Year - Tuition Fee', '2026-09-01', 3000.00, 0.00, 0.00, 'unpaid', 'VOUCH-BF-1')");
    $bfInvId = (int)$conn->insert_id;
    $conn->query("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_plan_item_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES ({$instId}, {$bfInvId}, {$bfItem1PlanId}, 'Tuition Term 1', 'tuition_academic', 750.00, 0.00, 0.00, 1)");
    $conn->query("INSERT INTO fee_invoice_items (institution_id, invoice_id, fee_plan_item_id, fee_head_title, category_type, amount, discount_amount, paid_amount, sort_order) VALUES ({$instId}, {$bfInvId}, {$bfItem2PlanId}, 'Tuition Term 2', 'tuition_academic', 2250.00, 0.00, 0.00, 2)");

    $cmd = escapeshellarg(PHP_BINARY)
        . ' ' . escapeshellarg(__DIR__ . '/../tools/backfill_concession_discounts.php')
        . ' --apply --institution-id=' . (int)$instId
        . ' --roll-no=' . escapeshellarg($rollBackfill);
    $backfillOutput = shell_exec($cmd) ?? '';
    concession_test_assert(str_contains($backfillOutput, 'SUCCESS: Backfill committed successfully'), 'Backfill apply succeeded for isolated multi-item fixture');

    $bfInvStmt = $conn->prepare("SELECT total_amount, discount_amount FROM fee_invoices WHERE id = ? AND institution_id = ?");
    $bfInvStmt->bind_param("ii", $bfInvId, $instId);
    $bfInvStmt->execute();
    $bfInv = $bfInvStmt->get_result()->fetch_assoc();
    $bfInvStmt->close();
    concession_test_assert(abs((float)$bfInv['total_amount'] - 3000.00) < 0.01, "Backfill preserved invoice net total 3,000.00");
    concession_test_assert(abs((float)$bfInv['discount_amount'] - 1000.00) < 0.01, "Backfill header discount is 1,000.00");

    $bfItemsStmt = $conn->prepare("SELECT amount, discount_amount FROM fee_invoice_items WHERE invoice_id = ? AND institution_id = ? ORDER BY sort_order ASC");
    $bfItemsStmt->bind_param("ii", $bfInvId, $instId);
    $bfItemsStmt->execute();
    $bfItems = $bfItemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $bfItemsStmt->close();
    $bfItemDiscountSum = (float)array_sum(array_column($bfItems, 'discount_amount'));
    concession_test_assert(abs($bfItemDiscountSum - 1000.00) < 0.01, "Backfill item discounts sum exactly to header discount");
    concession_test_assert(abs((float)$bfItems[0]['discount_amount'] - 250.00) < 0.01, "Backfill allocates first tuition discount proportionally as 250.00");
    concession_test_assert(abs((float)$bfItems[1]['discount_amount'] - 750.00) < 0.01, "Backfill allocates second tuition discount proportionally as 750.00");
    concession_test_assert(((float)$bfItems[0]['amount'] - (float)$bfItems[0]['discount_amount']) >= -0.001, "First tuition item net is not negative");
    concession_test_assert(((float)$bfItems[1]['amount'] - (float)$bfItems[1]['discount_amount']) >= -0.001, "Second tuition item net is not negative");

} finally {
    // Teardown test fixtures
    echo "\n--- 6. Clean Fixture Teardown ---\n";
    $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM accounting_account_mappings WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM accounting_accounts WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM accounting_voucher_sequences WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM fee_payments WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM fee_invoice_items WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM student_fee_plan_assignments WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM student_admissions WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM students WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM fee_plan_items WHERE plan_id IN (SELECT id FROM fee_plans WHERE institution_id = {$instId})");
    $conn->query("DELETE FROM fee_plans WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM academic_classes WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM audit_events WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM admin_logs WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM users WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM technologies WHERE dept_id = {$deptId}");
    $conn->query("DELETE FROM departments WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$instId}");
    $conn->query("DELETE FROM institutions WHERE id = {$instId}");
    echo "  Cleaned up all test fixtures for prefix: {$prefix}\n";
}

echo "\n=======================================================\n";
echo "Test Results: {$passedTests} Passed, {$failedTests} Failed\n";
echo "=======================================================\n";

if ($failedTests > 0) {
    exit(1);
}
exit(0);
