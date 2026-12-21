<?php
/**
 * Test Suite: Student Lifecycle Transfer Fee Vouchers & Security Hardening
 * Verifies:
 * 1. Settings persistence for transfer fees.
 * 2. Shift transfer request with configured fee generation.
 * 3. Pending shift transfer blocks duplicates until payment.
 * 4. Submitted shift transfer fee is rejected without a scoped OTP.
 * 5. OTP-authorized shift transfer fee override is applied.
 * 6. Technology transfer with configured fee generation.
 * 7. Same-technology transfer guard rejection (P1 finding).
 * 8. Submitted technology transfer fee is rejected without a scoped OTP.
 * 9. OTP-authorized technology transfer fee override is applied.
 * 10. Rapid double-submit / idempotency guard against duplicate vouchers (P2 finding).
 * 11. Dynamic policy fee adoption for non-overriders.
 * 12. Same-shift transfer guard with normalized shift labels.
 * 13. Multi-tenant scoping isolation (fail-closed).
 * 14. Orphan transfer invoices do not fabricate pending state.
 * 15. Bulk mark-paid applies pending shift transfer.
 * 16. Bulk mark-paid applies pending technology transfer.
 * 17. Database unique guard rejects duplicate pending shift transfer requests.
 * 18. A transfer payment rolls back when the target program cannot accept the student.
 * 19. Pending destination rolls are reserved and cannot be promised twice.
 * 20. Cross-type pending transfers, inactive admissions, and voucher deletion are blocked.
 * 21. Browser-supplied effective dates are ignored and payment date is authoritative.
 * 22. Cancelling an unpaid request preserves records and releases its destination roll.
 * 23. A partially paid transfer request cannot be cancelled.
 * 24. A cancelled transfer can be requested again with the same voucher identity.
 * 25. Configured overdue expiry auto-cancels unpaid transfers and releases their roll.
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentAdmissionService.php';
require_once __DIR__ . '/../includes/AdmissionTransferService.php';
require_once __DIR__ . '/../includes/FeeSettingsService.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';
require_once __DIR__ . '/../includes/FeePrintService.php';

function assert_test(bool $cond, string $msg): void {
    if (!$cond) {
        echo "[\033[31mFAIL\033[0m] $msg\n";
        throw new RuntimeException("Assertion failed: $msg");
    }
    echo "[\033[32mPASS\033[0m] $msg\n";
}

echo "===============================================================================\n";
echo "   ScholarAIMS — Student Lifecycle Transfer Fee Vouchers Test Suite            \n";
echo "===============================================================================\n";

$institutionId = 1;
$userId = 1;
$actorEmail = (string)($conn->query("SELECT email FROM users WHERE id = {$userId} AND institution_id = {$institutionId} LIMIT 1")->fetch_assoc()['email'] ?? '');
if ($actorEmail === '') throw new RuntimeException('A valid tenant actor is required for lifecycle transfer tests.');
$testPrefix = 'DEV_TEST_TRF_' . substr(md5(uniqid()), 0, 6);
if (session_status() === PHP_SESSION_NONE) session_start();

// Clean up helper
$createdStudentIds = [];
$createdInvoiceIds = [];
$createdLogIds = [];
$createdTechnologyIds = [];
$createdPlanIds = [];
$createdAssignmentIds = [];

$fixtureStmt = $conn->prepare("
    SELECT
        s.id AS session_id,
        d.id AS department_id,
        t.id AS technology_id,
        c.id AS academic_class_id,
        c.class_name,
        cs.section
    FROM academic_sessions s
    JOIN departments d ON d.institution_id = s.institution_id
    JOIN technologies t ON t.dept_id = d.id
    JOIN academic_classes c ON c.institution_id = s.institution_id AND c.is_active = 1
    JOIN academic_class_sections cs
      ON cs.institution_id = c.institution_id
     AND cs.class_name = c.class_name
     AND cs.is_active = 1
    WHERE s.institution_id = ? AND s.is_active = 1
    ORDER BY (c.class_name = '1st Year') DESC, c.id, cs.id, t.id
    LIMIT 1
");
$fixtureStmt->bind_param('i', $institutionId);
assert_test($fixtureStmt->execute(), 'Canonical academic fixture query executed');
$academicFixture = $fixtureStmt->get_result()->fetch_assoc();
$fixtureStmt->close();
assert_test((bool)$academicFixture, 'Active canonical session, class, section, department, and technology resolved');

$sessionId = (int)$academicFixture['session_id'];
$fixtureDeptId = (int)$academicFixture['department_id'];
$sourceTechnologyId = (int)$academicFixture['technology_id'];
$academicClassId = (int)$academicFixture['academic_class_id'];
$className = (string)$academicFixture['class_name'];
$section = (string)$academicFixture['section'];

$upsertOneOffTemplate = function(string $title, float $amount, string $category, string $description = '') use ($conn, $institutionId): void {
    $stmt = $conn->prepare("UPDATE fee_structures SET amount = ?, frequency = 'one-time', category = ?, description = ?, is_active = 1 WHERE institution_id = ? AND title = ?");
    $stmt->bind_param("dssis", $amount, $category, $description, $institutionId, $title);
    $stmt->execute();
    $updated = $stmt->affected_rows;
    $stmt->close();

    if ($updated > 0) {
        return;
    }

    $check = $conn->prepare("SELECT id FROM fee_structures WHERE institution_id = ? AND title = ? LIMIT 1");
    $check->bind_param("is", $institutionId, $title);
    $check->execute();
    $exists = (bool)$check->get_result()->fetch_assoc();
    $check->close();
    if ($exists) {
        return;
    }

    $stmt = $conn->prepare("INSERT INTO fee_structures (institution_id, title, amount, frequency, category, description, is_active) VALUES (?, ?, ?, 'one-time', ?, ?, 1)");
    $stmt->bind_param("isdss", $institutionId, $title, $amount, $category, $description);
    $stmt->execute();
    $stmt->close();
};

try {
    // -------------------------------------------------------------------------
    // TEST 1: One-off Template Persistence for Transfer Vouchers
    // -------------------------------------------------------------------------
    echo "\n--- TEST 1: Settings Persistence ---\n";
    $settingsService = new FeeSettingsService($conn, $institutionId);
    
    // Save custom transfer fees through the normal Fee Management one-off template path.
    $upsertOneOffTemplate('Shift Transfer Fee', 3500.00, 'Transfer', 'Test shift transfer fee template');
    $upsertOneOffTemplate('Technology Transfer Fee', 1500.00, 'Transfer', 'Test technology transfer fee template');

    $fees = $settingsService->getLifecycleTransferFees();
    assert_test(abs($fees['shift_transfer_fee'] - 3500.00) < 0.01, "Shift transfer fee saved as 3500.00 (Got: {$fees['shift_transfer_fee']})");
    assert_test(abs($fees['technology_transfer_fee'] - 1500.00) < 0.01, "Tech transfer fee saved as 1500.00 (Got: {$fees['technology_transfer_fee']})");

    $conn->query("DELETE FROM fee_structures WHERE institution_id = 1 AND title = 'Technology Transfer Fee'");
    $conn->query("UPDATE institutions SET lifecycle_technology_transfer_fee = 3000.00 WHERE id = 1");
    $defaultFees = $settingsService->getLifecycleTransferFees();
    assert_test(abs($defaultFees['technology_transfer_fee'] - 3000.00) < 0.01, "Tech transfer fee defaults to 3000.00 without a one-off template (Got: {$defaultFees['technology_transfer_fee']})");
    $upsertOneOffTemplate('Technology Transfer Fee', 1500.00, 'Transfer', 'Test technology transfer fee template');

    // -------------------------------------------------------------------------
    // Helper: Create Test Student & Admission
    // -------------------------------------------------------------------------
    $createStudent = function(string $roll, string $shift = 'Morning', ?int $techId = null) use (
        $conn,
        $institutionId,
        $sessionId,
        $fixtureDeptId,
        $sourceTechnologyId,
        $academicClassId,
        $className,
        $section,
        &$createdStudentIds
    ): array {
        $techId ??= $sourceTechnologyId;
        $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, session_id, department_id, technology_id, academic_class_id, class_name, section, shift, admission_type, status, created_at) VALUES (?, ?, 'Test Transfer Student', ?, ?, ?, ?, ?, ?, ?, 'regular', 'active', CURRENT_TIMESTAMP)");
        // The profile uses an enum. Preserve the legacy display label on the admission.
        $profileShift = preg_replace('/^Shift /', '', $shift);
        $stmt->bind_param("isiiiisss", $institutionId, $roll, $sessionId, $fixtureDeptId, $techId, $academicClassId, $className, $section, $profileShift);
        if (!$stmt->execute()) {
            throw new RuntimeException('Student fixture insert failed: ' . $stmt->error);
        }
        $sid = (int)$stmt->insert_id;
        $stmt->close();
        $createdStudentIds[] = $sid;

        $admStmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, academic_class_id, class_name, section, admission_type, shift, status, admission_date, remarks, legacy_import_key, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'regular', ?, 'active', CURDATE(), 'Fixture', CONCAT('DEV_TEST_',UUID()), CURRENT_TIMESTAMP)");
        $admStmt->bind_param("iisiiiisss", $institutionId, $sid, $roll, $sessionId, $fixtureDeptId, $techId, $academicClassId, $className, $section, $shift);
        if (!$admStmt->execute()) {
            throw new RuntimeException('Admission fixture insert failed: ' . $admStmt->error);
        }
        $aid = (int)$admStmt->insert_id;
        $admStmt->close();

        return ['student_id' => $sid, 'admission_id' => $aid, 'roll' => $roll];
    };

    $transferService = new AdmissionTransferService($conn, $institutionId, $sessionId);

    // -------------------------------------------------------------------------
    // TEST 2: Shift Transfer WITH Fee > 0 (Auto from Institution Setting)
    // -------------------------------------------------------------------------
    echo "\n--- TEST 2: Shift Transfer Request (With Configured Fee) ---\n";
    $st1 = $createStudent($testPrefix . '_S1', 'Morning');

    $res2 = $transferService->transferShift($st1['admission_id'], [
        'new_shift' => 'Evening',
        'effective_date' => date('Y-m-d'),
        'reason' => 'Transfer to Evening shift',
    ], $userId);

    assert_test(($res2['success'] ?? false) === true, "Shift transfer request succeeded: " . json_encode($res2));
    assert_test(!empty($res2['transfer_pending']), "Shift transfer is pending until payment");
    assert_test(!empty($res2['voucher_created']), "Voucher was created for shift transfer");
    assert_test(!empty($res2['voucher_token']), "Voucher token is present");
    assert_test(strlen($res2['voucher_token']) === 64, "Voucher token is 64-character hex");
    assert_test(str_contains($res2['voucher_print_url'], 'print-challan?token='), "Voucher print URL has print-challan route");
    $invId2 = (int)$res2['invoice_id'];
    $createdInvoiceIds[] = $invId2;

    // Verify fee_invoices record
    $invStmt = $conn->prepare("SELECT id, fee_plan_id, title, total_amount, status, token FROM fee_invoices WHERE id = ? AND institution_id = ?");
    $invStmt->bind_param("ii", $invId2, $institutionId);
    $invStmt->execute();
    $invRow2 = $invStmt->get_result()->fetch_assoc();
    $invStmt->close();

    assert_test((bool)$invRow2, "Invoice record found in fee_invoices");
    assert_test($invRow2['fee_plan_id'] === null, "fee_plan_id is NULL (one-time invoice, not recurring plan)");
    assert_test(abs((float)$invRow2['total_amount'] - 3500.00) < 0.01, "Invoice total amount matches configured shift transfer fee (3500.00)");
    assert_test($invRow2['title'] === 'Shift Transfer Fee', "Invoice title is 'Shift Transfer Fee'");
    assert_test($invRow2['status'] === 'unpaid', "Invoice status is unpaid");

    // Verify fee_invoice_items
    $itemStmt = $conn->prepare("SELECT fee_head_title, category_type, amount FROM fee_invoice_items WHERE invoice_id = ? AND institution_id = ?");
    $itemStmt->bind_param("ii", $invId2, $institutionId);
    $itemStmt->execute();
    $itemRow2 = $itemStmt->get_result()->fetch_assoc();
    $itemStmt->close();

    assert_test((bool)$itemRow2, "Item record found in fee_invoice_items");
    assert_test($itemRow2['fee_head_title'] === 'Shift Transfer Fee', "Item title is 'Shift Transfer Fee'");
    assert_test($itemRow2['category_type'] === 'other_auxiliary', "Item category_type is 'other_auxiliary'");
    assert_test(abs((float)$itemRow2['amount'] - 3500.00) < 0.01, "Item amount matches 3500.00");

    // Verify FeePrintService renders this voucher
    $printService = new FeePrintService($conn, $institutionId);
    $printData = $printService->getPrintChallanData($res2['voucher_token'], null, false);
    assert_test($printData !== null, "FeePrintService successfully loaded voucher by token");
    assert_test(count($printData['items']) === 1, "Print layout contains 1 line item");
    assert_test($printData['items'][0]['fee_head_title'] === 'Shift Transfer Fee', "Print layout item is 'Shift Transfer Fee'");

    $studentShiftBeforePay = $conn->query("SELECT shift FROM students WHERE id = {$st1['student_id']} AND institution_id = $institutionId")->fetch_assoc()['shift'] ?? '';
    assert_test($studentShiftBeforePay === 'Morning', "Student remains in Morning shift before voucher payment");
    $pending1 = $transferService->getPendingShiftTransferForStudent($st1['student_id']);
    assert_test($pending1 !== null, "Pending shift transfer request is visible");
    assert_test(($pending1['new_shift'] ?? '') === 'Evening', "Pending request stores target Evening shift");
    assert_test(!empty($pending1['voucher_print_url']), "Pending request exposes voucher print URL");

    // -------------------------------------------------------------------------
    // TEST 3: Pending Transfer Guard + Payment Completion
    // -------------------------------------------------------------------------
    echo "\n--- TEST 3: Pending Transfer Guard + Payment Completion ---\n";
    $invCountBefore = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE student_id = {$st1['student_id']}")->fetch_row()[0];
    
    $resPendingDuplicate = $transferService->transferShift($st1['admission_id'], [
        'new_shift' => 'Evening',
        'effective_date' => date('Y-m-d'),
        'reason' => 'Duplicate pending transfer attempt'
    ], $userId);

    assert_test($resPendingDuplicate['success'] === false, "Duplicate pending transfer correctly failed");
    assert_test(($resPendingDuplicate['error'] ?? '') === 'PENDING_SHIFT_TRANSFER', "Error code is PENDING_SHIFT_TRANSFER");
    
    $invCountAfter = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE student_id = {$st1['student_id']}")->fetch_row()[0];
    assert_test($invCountBefore === $invCountAfter, "No new invoice was created for duplicate pending request");

    $paymentService = new FeePaymentService($conn, $institutionId, 1);
    $payRes = $paymentService->recordPayment($invId2, 3500.00, 'cash', $userId, $actorEmail, ['institution_name' => 'DEV_TEST Institution']);
    assert_test(($payRes['status'] ?? '') === 'success', "Payment collection succeeded for shift transfer voucher");

    $studentShiftAfterPay = $conn->query("SELECT shift FROM students WHERE id = {$st1['student_id']} AND institution_id = $institutionId")->fetch_assoc()['shift'] ?? '';
    $admissionShiftAfterPay = $conn->query("SELECT shift FROM student_admissions WHERE id = {$st1['admission_id']} AND institution_id = $institutionId")->fetch_assoc()['shift'] ?? '';
    assert_test($studentShiftAfterPay === 'Evening', "Student profile shifted to Evening after voucher payment");
    assert_test($admissionShiftAfterPay === 'Evening', "Active admission shifted to Evening after voucher payment");

    $pendingAfterPay = $transferService->getPendingShiftTransferForStudent($st1['student_id']);
    assert_test($pendingAfterPay === null, "Pending transfer disappears after payment completion");

    $voidAppliedTransfer = $paymentService->voidPayment((int)$payRes['payment_id'], $actorEmail);
    assert_test(($voidAppliedTransfer['status'] ?? '') === 'error', "Applied shift transfer payment cannot be voided directly");
    assert_test(str_contains((string)$voidAppliedTransfer['message'], 'transfer has already been applied'), "Void error explains applied transfer protection");

    // -------------------------------------------------------------------------
    // TEST 4: Submitted Shift Fee Override Rejected Without OTP
    // -------------------------------------------------------------------------
    echo "\n--- TEST 4: Submitted Shift Fee Override Rejected Without OTP ---\n";
    $st2 = $createStudent($testPrefix . '_S2', 'Morning');

    $resUnauth = $transferService->transferShift($st2['admission_id'], [
        'new_shift' => 'Evening',
        'transfer_fee' => 0.00,
        'effective_date' => date('Y-m-d'),
        'reason' => 'Unauthorized fee waiver attempt'
    ], $userId);

    assert_test($resUnauth['success'] === false, "Shift fee override is rejected without OTP");
    assert_test(($resUnauth['error'] ?? '') === 'FEE_OVERRIDE_OTP_REQUIRED', "Missing shift OTP returns FEE_OVERRIDE_OTP_REQUIRED");
    $invId4 = 0;

    // -------------------------------------------------------------------------
    // TEST 5: OTP-Authorized Shift Fee Override
    // -------------------------------------------------------------------------
    echo "\n--- TEST 5: OTP-Authorized Shift Fee Override ---\n";
    $st2b = $createStudent($testPrefix . '_S2B', 'Morning');
    $shiftOtp = '654321';
    $_SESSION['admission_transfer_fee_override_otp'] = [
        'institution_id' => $institutionId,
        'actor_user_id' => $userId,
        'admission_id' => $st2b['admission_id'],
        'transfer_type' => 'shift',
        'hash' => password_hash($shiftOtp, PASSWORD_DEFAULT),
        'expires' => time() + 300,
        'attempts' => 0,
    ];
    $wrongShiftOtp = $transferService->transferShift($st2b['admission_id'], [
        'new_shift' => 'Evening',
        'transfer_fee' => 1200.00,
        'fee_override_otp' => '000000',
        'reason' => 'Invalid OTP attempt',
    ], $userId);
    assert_test(($wrongShiftOtp['error'] ?? '') === 'INVALID_FEE_OVERRIDE_OTP', "Invalid shift fee OTP is rejected");
    $resWaived = $transferService->transferShift($st2b['admission_id'], [
        'new_shift' => 'Evening',
        'transfer_fee' => 1200.00,
        'fee_override_otp' => $shiftOtp,
        'effective_date' => date('Y-m-d'),
        'reason' => 'OTP-authorized fee edit'
    ], $userId);

    assert_test($resWaived['success'] === true, "Authorized shift transfer succeeded");
    assert_test(!empty($resWaived['voucher_created']), "Voucher created for OTP-authorized fee");
    $invId5 = (int)$resWaived['invoice_id'];
    $createdInvoiceIds[] = $invId5;

    $invRow5 = $conn->query("SELECT total_amount FROM fee_invoices WHERE id = $invId5 AND institution_id = $institutionId")->fetch_assoc();
    assert_test(abs((float)$invRow5['total_amount'] - 1200.00) < 0.01, "OTP-authorized shift fee (1200.00) applied");
    assert_test(!isset($_SESSION['admission_transfer_fee_override_otp']), "Shift fee OTP is consumed after successful transfer request");

    // -------------------------------------------------------------------------
    // TEST 6: Technology Transfer WITH Configured Fee > 0
    // -------------------------------------------------------------------------
    echo "\n--- TEST 6: Technology Transfer (With Configured Fee) ---\n";
    assert_test($fixtureDeptId > 0, 'Tenant department fixture resolved');
    $targetTechName = $testPrefix . '_TARGET';
    $targetTechCode = substr($testPrefix, -6) . 'T';
    $targetTechStmt = $conn->prepare("INSERT INTO technologies (dept_id, name, code, seat_capacity) VALUES (?, ?, ?, 1000)");
    $targetTechStmt->bind_param('iss', $fixtureDeptId, $targetTechName, $targetTechCode);
    assert_test($targetTechStmt->execute(), 'Dedicated target technology fixture created');
    $targetTechId = (int)$targetTechStmt->insert_id;
    $targetTechStmt->close();
    $createdTechnologyIds[] = $targetTechId;

    $createTechnologyPlan = function(int $technologyId, string $suffix, float $amount) use (
        $conn, $institutionId, $sessionId, $className, $fixtureDeptId, $testPrefix, &$createdPlanIds
    ): int {
        $name = "{$testPrefix}_{$suffix}";
        $stmt = $conn->prepare("INSERT INTO fee_plans
            (institution_id, name, plan_type, total_amount, applies_to_class, department_id, technology_id, session_id, is_active)
            VALUES (?, ?, 'tuition', ?, ?, ?, ?, ?, 1)");
        $stmt->bind_param('isdsiii', $institutionId, $name, $amount, $className, $fixtureDeptId, $technologyId, $sessionId);
        if (!$stmt->execute()) throw new RuntimeException('Technology fee-plan fixture failed: ' . $stmt->error);
        $planId = (int)$stmt->insert_id;
        $stmt->close();
        $createdPlanIds[] = $planId;
        $item = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, academic_year_no) VALUES (?, 'DEV_TEST Tuition', ?, 1)");
        $item->bind_param('id', $planId, $amount);
        if (!$item->execute()) throw new RuntimeException('Technology fee-plan item fixture failed: ' . $item->error);
        $item->close();
        return $planId;
    };
    $assignTechnologyPlan = function(array $student, int $planId, float $amount) use (
        $conn, $institutionId, $sessionId, &$createdAssignmentIds
    ): int {
        $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments
            (institution_id, session_id, admission_id, student_id, fee_plan_id, financial_purpose,
             billing_mode, installment_count, academic_year_no, start_date, first_due_date,
             contract_gross_amount, contract_discount_amount, contract_net_amount, status)
            VALUES (?, ?, ?, ?, ?, 'tuition', 'annual', 8, 1, CURDATE(), CURDATE(), ?, 0.00, ?, 'active')");
        $stmt->bind_param('iiiiidd', $institutionId, $sessionId, $student['admission_id'], $student['student_id'], $planId, $amount, $amount);
        if (!$stmt->execute()) throw new RuntimeException('Technology fee assignment fixture failed: ' . $stmt->error);
        $assignmentId = (int)$stmt->insert_id;
        $stmt->close();
        $createdAssignmentIds[] = $assignmentId;
        $conn->query("UPDATE students SET fee_plan_id = {$planId} WHERE id = {$student['student_id']} AND institution_id = {$institutionId}");
        return $assignmentId;
    };

    $normalPlanId = $createTechnologyPlan($sourceTechnologyId, 'NORMAL_40000', 40000.00);
    $aiPlanId = $createTechnologyPlan($targetTechId, 'AI_48000', 48000.00);

    $st3 = $createStudent($testPrefix . '_T1', 'Morning');
    $upgradeAssignmentId = $assignTechnologyPlan($st3, $normalPlanId, 40000.00);

    $res6 = $transferService->transferTechnology($st3['admission_id'], [
        'new_technology_id' => $targetTechId,
        'effective_date' => date('Y-m-d'),
        'reason' => 'Discipline transfer'
    ], $userId);

    assert_test($res6['success'] === true, "Technology transfer request succeeded");
    assert_test(!empty($res6['voucher_created']), "Voucher created for technology transfer");
    assert_test(!empty($res6['voucher_token']), "Voucher token is present");
    assert_test(!empty($res6['transfer_pending']), "Technology transfer is pending until payment");
    assert_test(abs((float)($res6['package_difference_amount'] ?? 0) - 8000.00) < 0.01, 'Normal-to-AI package difference is Rs. 8,000');
    $invId6 = (int)$res6['invoice_id'];
    $createdInvoiceIds[] = $invId6;

    // Verify fee_invoices record
    $invStmt6 = $conn->prepare("SELECT id, fee_plan_id, title, total_amount FROM fee_invoices WHERE id = ? AND institution_id = ?");
    $invStmt6->bind_param("ii", $invId6, $institutionId);
    $invStmt6->execute();
    $invRow6 = $invStmt6->get_result()->fetch_assoc();
    $invStmt6->close();

    assert_test((bool)$invRow6, "Technology transfer invoice found in DB");
    assert_test($invRow6['fee_plan_id'] === null, "fee_plan_id is NULL");
    assert_test(abs((float)$invRow6['total_amount'] - 9500.00) < 0.01, "Voucher combines Rs. 1,500 transfer fee and Rs. 8,000 upgrade");
    assert_test($invRow6['title'] === 'Technology Transfer & Package Upgrade', "Upgrade voucher has an explicit title");
    $upgradeItems = $conn->query("SELECT fee_head_title, amount FROM fee_invoice_items WHERE invoice_id = {$invId6} AND institution_id = {$institutionId} ORDER BY sort_order, id")->fetch_all(MYSQLI_ASSOC);
    assert_test(count($upgradeItems) === 2, 'Upgrade voucher keeps administrative and package charges separate');
    assert_test(abs((float)$upgradeItems[1]['amount'] - 8000.00) < 0.01, 'Upgrade voucher contains the Rs. 8,000 package line');

    $studentTechBeforePay = (int)$conn->query("SELECT technology_id FROM students WHERE id = {$st3['student_id']} AND institution_id = $institutionId")->fetch_assoc()['technology_id'];
    assert_test($studentTechBeforePay === $sourceTechnologyId, "Student technology remains unchanged before voucher payment");

    $payTechRes = $paymentService->recordPayment($invId6, 9500.00, 'cash', $userId, $actorEmail, ['institution_name' => 'DEV_TEST Institution']);
    assert_test(($payTechRes['status'] ?? '') === 'success', "Payment collection succeeded for technology transfer voucher");
    $studentTechAfterPay = (int)$conn->query("SELECT technology_id FROM students WHERE id = {$st3['student_id']} AND institution_id = $institutionId")->fetch_assoc()['technology_id'];
    assert_test($studentTechAfterPay === $targetTechId, "Student technology updated after voucher payment");
    $techReqStatus = $conn->query("SELECT status FROM student_transfer_requests WHERE invoice_id = $invId6 AND institution_id = $institutionId")->fetch_assoc()['status'] ?? '';
    assert_test($techReqStatus === 'completed', "Technology transfer request marked completed");
    $upgradeContract = $conn->query("SELECT fee_plan_id, contract_net_amount FROM student_fee_plan_assignments WHERE id = {$upgradeAssignmentId} AND institution_id = {$institutionId}")->fetch_assoc();
    assert_test((int)$upgradeContract['fee_plan_id'] === $aiPlanId, 'Paid normal-to-AI transfer switches to the AI package');
    assert_test(abs((float)$upgradeContract['contract_net_amount'] - 48000.00) < 0.01, 'Paid normal-to-AI transfer sets the Rs. 48,000 tuition contract');

    echo "\n--- TEST 6B: AI-to-Normal Package Reduction ---\n";
    $st3b = $createStudent($testPrefix . '_T1_DOWN', 'Morning', $targetTechId);
    $downgradeAssignmentId = $assignTechnologyPlan($st3b, $aiPlanId, 48000.00);
    $downgrade = $transferService->transferTechnology($st3b['admission_id'], [
        'new_technology_id' => $sourceTechnologyId,
        'effective_date' => date('Y-m-d'),
        'reason' => 'DEV_TEST AI to normal transfer',
    ], $userId);
    assert_test(($downgrade['success'] ?? false) === true, 'AI-to-normal transfer request succeeded');
    assert_test(abs((float)($downgrade['package_difference_amount'] ?? 0) + 8000.00) < 0.01, 'AI-to-normal package reduction is Rs. 8,000');
    $downgradeInvoiceId = (int)$downgrade['invoice_id'];
    $createdInvoiceIds[] = $downgradeInvoiceId;
    $downgradeInvoice = $conn->query("SELECT total_amount FROM fee_invoices WHERE id = {$downgradeInvoiceId} AND institution_id = {$institutionId}")->fetch_assoc();
    assert_test(abs((float)$downgradeInvoice['total_amount'] - 1500.00) < 0.01, 'Downgrade voucher charges only the administrative transfer fee');
    $downgradePayment = $paymentService->recordPayment($downgradeInvoiceId, 1500.00, 'cash', $userId, $actorEmail, ['institution_name' => 'DEV_TEST Institution']);
    assert_test(($downgradePayment['status'] ?? '') === 'success', 'AI-to-normal transfer completes after fee payment');
    $downgradeContract = $conn->query("SELECT fee_plan_id, contract_net_amount FROM student_fee_plan_assignments WHERE id = {$downgradeAssignmentId} AND institution_id = {$institutionId}")->fetch_assoc();
    assert_test((int)$downgradeContract['fee_plan_id'] === $normalPlanId, 'Paid AI-to-normal transfer switches to the normal package');
    assert_test(abs((float)$downgradeContract['contract_net_amount'] - 40000.00) < 0.01, 'Paid AI-to-normal transfer reduces tuition contract to Rs. 40,000');

    echo "\n--- TEST 6C: Discounted AI-to-Normal Package Reduction ---\n";
    $st3c = $createStudent($testPrefix . '_T1_DISC', 'Morning', $targetTechId);
    $discountedAssignmentId = $assignTechnologyPlan($st3c, $aiPlanId, 48000.00);
    assert_test($conn->query("UPDATE student_admissions SET concession_type = 'Half' WHERE id = {$st3c['admission_id']} AND institution_id = {$institutionId}"), 'Legacy Half concession fixture configured');
    assert_test($conn->query("UPDATE student_fee_plan_assignments SET contract_discount_amount = 24000.00, contract_net_amount = 24000.00, discount_policy_snapshot = NULL WHERE id = {$discountedAssignmentId} AND institution_id = {$institutionId}"), 'Legacy discounted contract without snapshot configured');
    $discountedTransfer = $transferService->transferTechnology($st3c['admission_id'], [
        'new_technology_id' => $sourceTechnologyId,
        'effective_date' => date('Y-m-d'),
        'reason' => 'DEV_TEST discounted AI to normal transfer',
    ], $userId);
    assert_test(($discountedTransfer['success'] ?? false) === true, 'Legacy discounted COT succeeds when the stored concession and contract amounts prove the rate');
    assert_test(abs((float)($discountedTransfer['package_difference_amount'] ?? 0) + 4000.00) < 0.01, 'Half-freeship AI-to-normal reduction is Rs. 4,000 net');
    $discountedInvoiceId = (int)$discountedTransfer['invoice_id'];
    $createdInvoiceIds[] = $discountedInvoiceId;
    $discountedPayment = $paymentService->recordPayment($discountedInvoiceId, 1500.00, 'cash', $userId, $actorEmail, ['institution_name' => 'DEV_TEST Institution']);
    assert_test(($discountedPayment['status'] ?? '') === 'success', 'Discounted COT completes after transfer-fee payment');
    $discountedContract = $conn->query("SELECT fee_plan_id, contract_gross_amount, contract_discount_amount, contract_net_amount, discount_policy_snapshot FROM student_fee_plan_assignments WHERE id = {$discountedAssignmentId} AND institution_id = {$institutionId}")->fetch_assoc();
    assert_test((int)$discountedContract['fee_plan_id'] === $normalPlanId, 'Discounted COT switches to the normal package');
    assert_test(abs((float)$discountedContract['contract_gross_amount'] - 40000.00) < 0.01, 'Discounted target gross is Rs. 40,000');
    assert_test(abs((float)$discountedContract['contract_discount_amount'] - 20000.00) < 0.01, 'Half-freeship concession scales to Rs. 20,000');
    assert_test(abs((float)$discountedContract['contract_net_amount'] - 20000.00) < 0.01, 'Discounted target net is Rs. 20,000');
    assert_test(str_contains((string)$discountedContract['discount_policy_snapshot'], 'legacy_admission_concession'), 'Legacy concession is snapshotted during the paid transfer');

    // -------------------------------------------------------------------------
    // TEST 7: Same-Technology Transfer Guard Rejection (P1 Finding)
    // -------------------------------------------------------------------------
    echo "\n--- TEST 7: Same-Technology Transfer Guard Rejection ---\n";
    $stSameTech = $createStudent($testPrefix . '_T_SAME', 'Morning', $targetTechId);
    $invCountBeforeTech = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE student_id = {$stSameTech['student_id']}")->fetch_row()[0];

    $resSameTech = $transferService->transferTechnology($stSameTech['admission_id'], [
        'new_technology_id' => $targetTechId,
        'effective_date' => date('Y-m-d'),
        'reason' => 'No-op tech transfer attempt'
    ], $userId);

    assert_test($resSameTech['success'] === false, "Same-technology transfer correctly failed");
    assert_test(($resSameTech['error'] ?? '') === 'SAME_TECHNOLOGY', "Error code is SAME_TECHNOLOGY");

    $invCountAfterTech = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE student_id = {$stSameTech['student_id']}")->fetch_row()[0];
    assert_test($invCountBeforeTech === $invCountAfterTech, "No new invoice was created for same-tech attempt");

    // -------------------------------------------------------------------------
    // TEST 8: Submitted Technology Fee Rejected Without OTP
    // -------------------------------------------------------------------------
    echo "\n--- TEST 8: Submitted Technology Fee Rejected Without OTP ---\n";
    $st4 = $createStudent($testPrefix . '_T2', 'Morning');

    $resTechUnauth = $transferService->transferTechnology($st4['admission_id'], [
        'new_technology_id' => $targetTechId,
        'transfer_fee' => 2000.00,
        'effective_date' => date('Y-m-d'),
        'reason' => 'Submitted fee should be ignored'
    ], $userId);

    assert_test($resTechUnauth['success'] === false, "Technology fee override is rejected without OTP");
    assert_test(($resTechUnauth['error'] ?? '') === 'FEE_OVERRIDE_OTP_REQUIRED', "Missing technology OTP returns FEE_OVERRIDE_OTP_REQUIRED");
    $configuredTechTransfer = $transferService->transferTechnology($st4['admission_id'], [
        'new_technology_id' => $targetTechId,
        'effective_date' => date('Y-m-d'),
        'reason' => 'Configured technology fee request',
    ], $userId);
    assert_test($configuredTechTransfer['success'] === true, "Technology transfer succeeds when no fee override is submitted");
    $invId8 = (int)$configuredTechTransfer['invoice_id'];
    $createdInvoiceIds[] = $invId8;

    // A pending request owns its destination roll until payment completes or the
    // request is explicitly resolved; another student cannot receive that promise.
    $reservedRoll = (string)$configuredTechTransfer['new_roll_number'];
    $stReserved = $createStudent($testPrefix . '_RESERVED', 'Morning');
    $reservedAttempt = $transferService->transferTechnology($stReserved['admission_id'], [
        'new_technology_id' => $targetTechId,
        'new_roll_number' => $reservedRoll,
        'effective_date' => date('Y-m-d'),
        'reason' => 'Pending roll reservation collision test',
    ], $userId);
    assert_test($reservedAttempt['success'] === false, 'Pending transfer destination roll cannot be assigned twice');
    assert_test(($reservedAttempt['error'] ?? '') === 'ROLL_COLLISION', 'Pending destination roll is rejected with ROLL_COLLISION');

    $rollPreview = (new RollNumberService($conn, $institutionId))->generateRollNumber([
        'session_id' => $sessionId,
        'technology_id' => $targetTechId,
        'shift' => 'Morning',
        'admission_type' => 'regular',
        'class_name' => $className,
        'section' => $section,
    ], null, false);
    assert_test(($rollPreview['roll_no'] ?? '') !== $reservedRoll, 'Automatic roll preview skips rolls reserved by unpaid transfers');

    $crossTypeBefore = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE student_id = {$st2b['student_id']}")->fetch_row()[0];
    $crossTypeAttempt = $transferService->transferTechnology($st2b['admission_id'], [
        'new_technology_id' => $targetTechId,
        'effective_date' => date('Y-m-d'),
        'reason' => 'Cross-type pending transfer test',
    ], $userId);
    $crossTypeAfter = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE student_id = {$st2b['student_id']}")->fetch_row()[0];
    assert_test($crossTypeAttempt['success'] === false && ($crossTypeAttempt['error'] ?? '') === 'PENDING_TRANSFER', 'Technology transfer is blocked while a shift transfer is pending');
    assert_test($crossTypeBefore === $crossTypeAfter, 'Cross-type pending guard creates no duplicate voucher');

    $invoiceGuardService = new FeeInvoiceService($conn, $institutionId, $sessionId);
    $deletePending = $invoiceGuardService->deleteInvoice($invId5, $userId, $actorEmail);
    assert_test(($deletePending['status'] ?? '') === 'error', 'Pending transfer voucher cannot be deleted');
    assert_test(str_contains((string)($deletePending['message'] ?? ''), 'pending admission transfer'), 'Voucher deletion explains the transfer integrity guard');

    $inactiveStudent = $createStudent($testPrefix . '_INACTIVE', 'Morning');
    $conn->query("UPDATE student_admissions SET status = 'cancelled' WHERE id = {$inactiveStudent['admission_id']} AND institution_id = $institutionId");
    $inactiveAttempt = $transferService->transferShift($inactiveStudent['admission_id'], [
        'new_shift' => 'Evening',
        'effective_date' => date('Y-m-d'),
        'reason' => 'Inactive admission bypass test',
    ], $userId);
    assert_test($inactiveAttempt['success'] === false && ($inactiveAttempt['error'] ?? '') === 'INVALID_STATE', 'Inactive admission cannot enter a transfer workflow');

    // -------------------------------------------------------------------------
    // TEST 9: OTP-Authorized Technology Fee Override
    // -------------------------------------------------------------------------
    echo "\n--- TEST 9: OTP-Authorized Technology Fee Override ---\n";
    $st4b = $createStudent($testPrefix . '_T2B', 'Morning');
    $technologyOtp = '123456';
    $_SESSION['admission_transfer_fee_override_otp'] = [
        'institution_id' => $institutionId,
        'actor_user_id' => $userId,
        'admission_id' => $st4b['admission_id'],
        'transfer_type' => 'shift',
        'hash' => password_hash($technologyOtp, PASSWORD_DEFAULT),
        'expires' => time() + 300,
        'attempts' => 0,
    ];
    $wrongTypeOtp = $transferService->transferTechnology($st4b['admission_id'], [
        'new_technology_id' => $targetTechId,
        'transfer_fee' => 2000.00,
        'fee_override_otp' => $technologyOtp,
        'reason' => 'Wrong transfer-type OTP attempt',
    ], $userId);
    assert_test(($wrongTypeOtp['error'] ?? '') === 'FEE_OVERRIDE_OTP_REQUIRED', "Shift OTP cannot authorize a technology fee override");
    $_SESSION['admission_transfer_fee_override_otp'] = [
        'institution_id' => $institutionId,
        'actor_user_id' => $userId,
        'admission_id' => $st4b['admission_id'],
        'transfer_type' => 'technology',
        'hash' => password_hash($technologyOtp, PASSWORD_DEFAULT),
        'expires' => time() + 300,
        'attempts' => 0,
    ];
    $resTechAuth = $transferService->transferTechnology($st4b['admission_id'], [
        'new_technology_id' => $targetTechId,
        'transfer_fee' => 2000.00,
        'fee_override_otp' => $technologyOtp,
        'effective_date' => date('Y-m-d'),
        'reason' => 'Submitted privileged fee should be ignored'
    ], $userId);

    assert_test($resTechAuth['success'] === true, "Override-capable technology transfer succeeded");
    assert_test(!empty($resTechAuth['voucher_created']), "Voucher created");
    $invId9 = (int)$resTechAuth['invoice_id'];
    $createdInvoiceIds[] = $invId9;

    $invStmt9 = $conn->prepare("SELECT total_amount FROM fee_invoices WHERE id = ? AND institution_id = ?");
    $invStmt9->bind_param("ii", $invId9, $institutionId);
    $invStmt9->execute();
    $amt9 = (float)$invStmt9->get_result()->fetch_assoc()['total_amount'];
    $invStmt9->close();
    assert_test(abs($amt9 - 2000.00) < 0.01, "OTP-authorized technology fee (2000.00) applied");
    assert_test(!isset($_SESSION['admission_transfer_fee_override_otp']), "Technology fee OTP is consumed after successful transfer request");

    $auditTechStmt = $conn->prepare("SELECT changes_json FROM audit_events WHERE institution_id = ? AND action_code = 'ADMISSION_TECHNOLOGY_TRANSFER_REQUESTED' AND target_id = ? ORDER BY id DESC LIMIT 1");
    $requestId9 = (string)$resTechAuth['request_id'];
    $auditTechStmt->bind_param("is", $institutionId, $requestId9);
    $auditTechStmt->execute();
    $auditTechRow = $auditTechStmt->get_result()->fetch_assoc();
    $auditTechStmt->close();

    assert_test(str_contains((string)($auditTechRow['changes_json'] ?? ''), 'otp_authorized'), "Technology fee override authorization is preserved in immutable audit changes");

    // -------------------------------------------------------------------------
    // TEST 10: Sequential Duplicate Submission Prevention (Idempotency Guard)
    // -------------------------------------------------------------------------
    echo "\n--- TEST 10: Sequential Duplicate Submission Prevention (Idempotency Guard) ---\n";
    $st5 = $createStudent($testPrefix . '_D1', 'Morning');

    // Call 1: First shift transfer request succeeds and generates voucher
    $firstSubmit = $transferService->transferShift($st5['admission_id'], [
        'new_shift' => 'Evening',
        'effective_date' => date('Y-m-d'),
        'reason' => 'First submit'
    ], $userId);
    assert_test($firstSubmit['success'] === true, "First submit succeeded");
    assert_test(!empty($firstSubmit['voucher_created']), "First submit generated voucher");
    $createdInvoiceIds[] = (int)$firstSubmit['invoice_id'];

    // Call 2: Sequential duplicate click / resubmission with same arguments
    $secondSubmit = $transferService->transferShift($st5['admission_id'], [
        'new_shift' => 'Evening',
        'effective_date' => date('Y-m-d'),
        'reason' => 'Duplicate click / resubmit'
    ], $userId);
    assert_test($secondSubmit['success'] === false, "Second submit rejected as duplicate pending request");
    assert_test(($secondSubmit['error'] ?? '') === 'PENDING_SHIFT_TRANSFER', "Second submit rejected with PENDING_SHIFT_TRANSFER");

    // Verify total invoices created for student 5 is exactly 1
    $st5Invoices = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE student_id = {$st5['student_id']}")->fetch_row()[0];
    assert_test($st5Invoices === 1, "Exactly 1 invoice created; sequential duplicate submission prevented duplicate voucher");

    // -------------------------------------------------------------------------
    // TEST 10B: Database Unique Guard Rejects Duplicate Pending Requests
    // -------------------------------------------------------------------------
    echo "\n--- TEST 10B: Database Unique Guard ---\n";
    $dbName = $conn->query("SELECT DATABASE()")->fetch_row()[0] ?? '';
    $indexStmt = $conn->prepare("
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'student_transfer_requests' AND INDEX_NAME = 'uniq_str_pending_admission'
        LIMIT 1
    ");
    $indexStmt->bind_param("s", $dbName);
    $indexStmt->execute();
    $hasPendingUniqueIndex = (bool)$indexStmt->get_result()->fetch_row();
    $indexStmt->close();
    assert_test($hasPendingUniqueIndex, "Pending transfer unique index exists");

    $duplicateStmt = $conn->prepare("
        INSERT INTO student_transfer_requests (
            institution_id, student_id, admission_id, invoice_id, transfer_type,
            old_shift, new_shift, old_roll_number, new_roll_number,
            effective_date, reason, remarks, status, requested_by_user_id
        ) VALUES (?, ?, ?, ?, 'shift', 'Morning', 'Evening', ?, ?, CURDATE(), 'Manual duplicate insert', 'Should fail', 'pending_payment', ?)
    ");
    $firstSubmitInvoiceId = (int)$firstSubmit['invoice_id'];
    $duplicateStmt->bind_param("iiiissi", $institutionId, $st5['student_id'], $st5['admission_id'], $firstSubmitInvoiceId, $st5['roll'], $st5['roll'], $userId);
    $manualDuplicateInserted = $duplicateStmt->execute();
    $duplicateStmt->close();
    assert_test($manualDuplicateInserted === false, "Database rejected duplicate pending transfer request");

    // -------------------------------------------------------------------------
    // TEST 11: Non-Overrider Flow (Omitted transfer_fee Uses Current DB Setting)
    // -------------------------------------------------------------------------
    echo "\n--- TEST 11: Non-Overrider Dynamic Fee Adoption ---\n";
    $st6 = $createStudent($testPrefix . '_N1', 'Morning');

    // Update fee template while student modal was supposedly open
    $upsertOneOffTemplate('Shift Transfer Fee', 4200.00, 'Transfer', 'Updated test shift transfer fee template');

    // Non-overrider submits form without transfer_fee input (can_override_fee is false)
    $resNonOverrider = $transferService->transferShift($st6['admission_id'], [
        'new_shift' => 'Evening',
        'can_override_fee' => false, // Non-overrider
        // transfer_fee is omitted entirely, matching updated modal behavior
        'effective_date' => date('Y-m-d'),
        'reason' => 'Normal user shift transfer'
    ], $userId);

    assert_test($resNonOverrider['success'] === true, "Non-overrider transfer succeeded without error");
    assert_test(!empty($resNonOverrider['voucher_created']), "Voucher was created for non-overrider");
    $invId6 = (int)$resNonOverrider['invoice_id'];
    $createdInvoiceIds[] = $invId6;

    $invRow6Check = $conn->query("SELECT total_amount FROM fee_invoices WHERE id = $invId6")->fetch_assoc();
    assert_test(abs((float)$invRow6Check['total_amount'] - 4200.00) < 0.01, "Dynamically adopted updated policy fee (4200.00) without FORBIDDEN_FEE_OVERRIDE");

    // -------------------------------------------------------------------------
    // -------------------------------------------------------------------------
    // TEST 12: Same-Shift Transfer Guard Handles Display Labels
    // -------------------------------------------------------------------------
    echo "\n--- TEST 12: Same-Shift Normalization Guard ---\n";
    $st7 = $createStudent($testPrefix . '_SS1', 'Shift Morning');
    $sameShift = $transferService->transferShift($st7['admission_id'], [
        'new_shift' => 'Morning',
        'effective_date' => date('Y-m-d'),
        'reason' => 'Same shift should be blocked'
    ], $userId);

    assert_test($sameShift['success'] === false, "Same-shift transfer with display label correctly failed");
    assert_test(($sameShift['error'] ?? '') === 'SAME_SHIFT', "Same-shift display label rejected with SAME_SHIFT");
    $st7Invoices = (int)$conn->query("SELECT COUNT(*) FROM fee_invoices WHERE student_id = {$st7['student_id']}")->fetch_row()[0];
    assert_test($st7Invoices === 0, "No voucher created for normalized same-shift attempt");

    // -------------------------------------------------------------------------
    // TEST 13: Multi-Tenant Scoping Isolation
    // -------------------------------------------------------------------------
    echo "\n--- TEST 13: Tenant Scoping Isolation ---\n";
    $foreignInstId = 99999;
    $foreignPrint = new FeePrintService($conn, $foreignInstId);
    $crossTenantData = $foreignPrint->getPrintChallanData($res2['voucher_token'], null, false);
    assert_test($crossTenantData === null, "Cross-tenant access correctly blocked fail-closed");

    // -------------------------------------------------------------------------
    // TEST 14: Orphan Shift Transfer Invoice Must Not Fabricate Pending State
    // -------------------------------------------------------------------------
    echo "\n--- TEST 14: Orphan Shift Invoice Does Not Create Fake Pending Transfer ---\n";
    $st8 = $createStudent($testPrefix . '_ORPHAN', 'Morning');
    $invoiceService = new FeeInvoiceService($conn, $institutionId, $sessionId);
    $orphanInv = $invoiceService->createLifecycleTransferInvoice(
        $st8['student_id'],
        $sessionId,
        'Shift Transfer Fee',
        3500.00,
        $userId,
        $actorEmail,
        false
    );
    assert_test(($orphanInv['status'] ?? '') === 'success', "Orphan shift transfer invoice fixture created");
    $createdInvoiceIds[] = (int)$orphanInv['invoice_id'];
    $fakePending = $transferService->getPendingShiftTransferForStudent($st8['student_id']);
    assert_test($fakePending === null, "Unlinked shift transfer invoice is not treated as pending transfer");

    // -------------------------------------------------------------------------
    // TEST 15: Bulk Mark Paid Applies Pending Shift Transfer
    // -------------------------------------------------------------------------
    echo "\n--- TEST 15: Bulk Mark Paid Applies Shift Transfer ---\n";
    $st9 = $createStudent($testPrefix . '_BULK', 'Morning');
    $bulkTransfer = $transferService->transferShift($st9['admission_id'], [
        'new_shift' => 'Evening',
        'effective_date' => date('Y-m-d'),
        'reason' => 'Bulk payment shift transfer'
    ], $userId);
    assert_test($bulkTransfer['success'] === true && !empty($bulkTransfer['invoice_id']), "Bulk payment transfer request created");
    $bulkTransferInvId = (int)$bulkTransfer['invoice_id'];
    $createdInvoiceIds[] = $bulkTransferInvId;
    $bulkPay = $invoiceService->bulkMarkPaid([$bulkTransferInvId], $userId, $actorEmail, ['institution_name' => 'DEV_TEST Institution'], 'cash');
    assert_test(($bulkPay['status'] ?? '') === 'success', "Bulk mark paid succeeded for transfer invoice");
    $bulkShift = $conn->query("SELECT shift FROM students WHERE id = {$st9['student_id']} AND institution_id = $institutionId")->fetch_assoc()['shift'] ?? '';
    assert_test($bulkShift === 'Evening', "Bulk-paid transfer updated student shift");
    $bulkReqStatus = $conn->query("SELECT status FROM student_transfer_requests WHERE invoice_id = $bulkTransferInvId AND institution_id = $institutionId")->fetch_assoc()['status'] ?? '';
    assert_test($bulkReqStatus === 'completed', "Bulk-paid transfer request marked completed");

    // -------------------------------------------------------------------------
    // TEST 16: Bulk Mark Paid Applies Pending Technology Transfer
    // -------------------------------------------------------------------------
    echo "\n--- TEST 16: Bulk Mark Paid Applies Technology Transfer ---\n";
    $st10 = $createStudent($testPrefix . '_BULKTECH', 'Morning');
    $bulkTechTransfer = $transferService->transferTechnology($st10['admission_id'], [
        'new_technology_id' => $targetTechId,
        'effective_date' => date('Y-m-d'),
        'reason' => 'Bulk payment technology transfer'
    ], $userId);
    assert_test($bulkTechTransfer['success'] === true && !empty($bulkTechTransfer['invoice_id']), "Bulk payment technology transfer request created");
    $bulkTechInvId = (int)$bulkTechTransfer['invoice_id'];
    $createdInvoiceIds[] = $bulkTechInvId;
    $bulkTechPay = $invoiceService->bulkMarkPaid([$bulkTechInvId], $userId, $actorEmail, ['institution_name' => 'DEV_TEST Institution'], 'cash');
    assert_test(($bulkTechPay['status'] ?? '') === 'success', "Bulk mark paid succeeded for technology transfer invoice");
    $bulkTech = (int)($conn->query("SELECT technology_id FROM students WHERE id = {$st10['student_id']} AND institution_id = $institutionId")->fetch_assoc()['technology_id'] ?? 0);
    assert_test($bulkTech === $targetTechId, "Bulk-paid transfer updated student technology");
    $bulkTechReqStatus = $conn->query("SELECT status FROM student_transfer_requests WHERE invoice_id = $bulkTechInvId AND institution_id = $institutionId")->fetch_assoc()['status'] ?? '';
    assert_test($bulkTechReqStatus === 'completed', "Bulk-paid technology transfer request marked completed");

    // -------------------------------------------------------------------------
    // TEST 18: Full Target Capacity Rejects and Rolls Back Payment
    // -------------------------------------------------------------------------
    echo "\n--- TEST 18: Full Target Capacity Blocks Technology Transfer ---\n";
    $fullTechName = $testPrefix . '_FULL';
    $fullTechCode = substr($testPrefix, -6) . 'F';
    $fullTechStmt = $conn->prepare("INSERT INTO technologies (dept_id, name, code, seat_capacity) VALUES (?, ?, ?, 1)");
    $fullTechStmt->bind_param('iss', $fixtureDeptId, $fullTechName, $fullTechCode);
    assert_test($fullTechStmt->execute(), 'Single-seat target technology fixture created');
    $fullTechId = (int)$fullTechStmt->insert_id;
    $fullTechStmt->close();
    $createdTechnologyIds[] = $fullTechId;

    $createStudent($testPrefix . '_FULL_OCCUPANT', 'Morning', $fullTechId);
    $blockedCandidate = $createStudent($testPrefix . '_CAP_BLOCK', 'Morning');
    $blockedTransfer = $transferService->transferTechnology($blockedCandidate['admission_id'], [
        'new_technology_id' => $fullTechId,
        'effective_date' => date('Y-m-d'),
        'reason' => 'Capacity enforcement test',
    ], $userId);
    assert_test($blockedTransfer['success'] === true && !empty($blockedTransfer['invoice_id']), 'Full-target transfer request and voucher created');
    $blockedInvoiceId = (int)$blockedTransfer['invoice_id'];
    $createdInvoiceIds[] = $blockedInvoiceId;

    $blockedPayment = $paymentService->recordPayment($blockedInvoiceId, 1500.00, 'cash', $userId, $actorEmail, ['institution_name' => 'DEV_TEST Institution']);
    assert_test(($blockedPayment['status'] ?? '') === 'error', 'Transfer payment is rejected when target capacity is full');
    $blockedStudentTech = (int)$conn->query("SELECT technology_id FROM students WHERE id = {$blockedCandidate['student_id']} AND institution_id = $institutionId")->fetch_assoc()['technology_id'];
    assert_test($blockedStudentTech === $sourceTechnologyId, 'Full target program did not receive the transferring student');
    $blockedInvoice = $conn->query("SELECT status, paid_amount FROM fee_invoices WHERE id = $blockedInvoiceId AND institution_id = $institutionId")->fetch_assoc();
    assert_test(($blockedInvoice['status'] ?? '') === 'unpaid' && abs((float)($blockedInvoice['paid_amount'] ?? 0)) < 0.01, 'Rejected transfer payment leaves the voucher unpaid');
    $blockedPayments = (int)$conn->query("SELECT COUNT(*) FROM fee_payments WHERE invoice_id = $blockedInvoiceId AND institution_id = $institutionId")->fetch_row()[0];
    assert_test($blockedPayments === 0, 'Rejected transfer payment creates no payment record');
    $blockedRequestStatus = $conn->query("SELECT status FROM student_transfer_requests WHERE invoice_id = $blockedInvoiceId AND institution_id = $institutionId")->fetch_assoc()['status'] ?? '';
    assert_test($blockedRequestStatus === 'pending_payment', 'Capacity-blocked transfer remains pending without false payment state');

    // -------------------------------------------------------------------------
    // TEST 21: Payment Date Is the Authoritative Transfer Effective Date
    // -------------------------------------------------------------------------
    echo "\n--- TEST 21: Payment Date Controls Transfer Effective Date ---\n";
    $dateCandidate = $createStudent($testPrefix . '_PAYDATE', 'Morning');
    $dateTransfer = $transferService->transferShift($dateCandidate['admission_id'], [
        'new_shift' => 'Evening',
        'effective_date' => '2000-01-01',
        'reason' => 'Authoritative payment date test',
    ], $userId);
    assert_test($dateTransfer['success'] === true && !empty($dateTransfer['invoice_id']), 'Transfer request ignores the browser-supplied effective date');
    $dateInvoiceId = (int)$dateTransfer['invoice_id'];
    $createdInvoiceIds[] = $dateInvoiceId;
    $dateInvoiceTotal = (float)$conn->query("SELECT total_amount FROM fee_invoices WHERE id = $dateInvoiceId AND institution_id = $institutionId")->fetch_row()[0];
    $requestDateBeforePayment = $conn->query("SELECT effective_date FROM student_transfer_requests WHERE invoice_id = $dateInvoiceId AND institution_id = $institutionId")->fetch_assoc()['effective_date'] ?? '';
    assert_test($requestDateBeforePayment !== '2000-01-01', 'Forged browser effective date was not stored');

    $authoritativePaymentDate = (new DateTimeImmutable('today', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');
    $datePayment = $paymentService->recordPayment(
        $dateInvoiceId,
        $dateInvoiceTotal,
        'cash',
        $userId,
        $actorEmail,
        ['institution_name' => 'DEV_TEST Institution'],
        $authoritativePaymentDate
    );
    assert_test(($datePayment['status'] ?? '') === 'success', 'Transfer voucher payment succeeded. ' . ($datePayment['message'] ?? ''));
    $completedDate = $conn->query("SELECT effective_date FROM student_transfer_requests WHERE invoice_id = $dateInvoiceId AND institution_id = $institutionId")->fetch_assoc()['effective_date'] ?? '';
    assert_test($completedDate === $authoritativePaymentDate, 'Completed transfer stores the captured payment date as its effective date');
    $historyDate = $conn->query("SELECT effective_date FROM student_admission_status_history WHERE institution_id = $institutionId AND admission_id = {$dateCandidate['admission_id']} AND action_type = 'transfer_shift' ORDER BY id DESC LIMIT 1")->fetch_assoc()['effective_date'] ?? '';
    assert_test($historyDate === $authoritativePaymentDate, 'Transfer completion history uses the captured payment date');

    // -------------------------------------------------------------------------
    // TEST 22: Audited Cancellation Preserves Records and Releases Roll
    // -------------------------------------------------------------------------
    echo "\n--- TEST 22: Cancel Pending Transfer Without Deletion ---\n";
    $cancelCandidate = $createStudent($testPrefix . '_CANCEL1', 'Morning');
    $releasedRoll = $testPrefix . '_RELEASED';
    $cancelTransfer = $transferService->transferShift($cancelCandidate['admission_id'], [
        'new_shift' => 'Evening',
        'new_roll_number' => $releasedRoll,
        'reason' => 'Cancellation preservation test',
    ], $userId);
    assert_test($cancelTransfer['success'] === true && !empty($cancelTransfer['request_id']), 'Cancelable pending transfer request created');
    $cancelInvoiceId = (int)$cancelTransfer['invoice_id'];
    $createdInvoiceIds[] = $cancelInvoiceId;
    $conn->query("UPDATE fee_invoices SET status = 'overdue' WHERE id = $cancelInvoiceId AND institution_id = $institutionId");
    $overdueShift = $conn->query("SELECT shift FROM student_admissions WHERE id = {$cancelCandidate['admission_id']} AND institution_id = $institutionId")->fetch_assoc()['shift'] ?? '';
    assert_test($overdueShift === 'Morning', 'Overdue voucher leaves the transfer unapplied');

    $foreignTransferService = new AdmissionTransferService($conn, 99999, $sessionId);
    $foreignCancel = $foreignTransferService->cancelPendingTransfer((int)$cancelTransfer['request_id'], $userId, $actorEmail, 'Cross-tenant cancellation attempt');
    assert_test(($foreignCancel['success'] ?? true) === false, 'Cross-tenant transfer cancellation fails closed');
    $cancelResult = $transferService->cancelPendingTransfer(
        (int)$cancelTransfer['request_id'],
        $userId,
        $actorEmail,
        'Student withdrew the transfer request'
    );
    assert_test(($cancelResult['success'] ?? false) === true, 'Unpaid transfer request cancelled successfully: ' . json_encode($cancelResult));
    $cancelledRecord = $conn->query("SELECT r.status AS request_status, i.status AS invoice_status FROM student_transfer_requests r JOIN fee_invoices i ON i.id = r.invoice_id AND i.institution_id = r.institution_id WHERE r.id = " . (int)$cancelTransfer['request_id'] . " AND r.institution_id = $institutionId")->fetch_assoc();
    assert_test(($cancelledRecord['request_status'] ?? '') === 'cancelled', 'Transfer request remains stored with cancelled status');
    assert_test(($cancelledRecord['invoice_status'] ?? '') === 'cancelled', 'Voucher remains stored with cancelled status');
    $cancelHistory = (int)$conn->query("SELECT COUNT(*) FROM student_admission_status_history WHERE institution_id = $institutionId AND admission_id = {$cancelCandidate['admission_id']} AND action_type = 'cancel_transfer_request'")->fetch_row()[0];
    assert_test($cancelHistory === 1, 'Cancellation is preserved in admission history');

    // -------------------------------------------------------------------------
    // TEST 24: Cancelled Voucher Identity Does Not Block a Fresh Request
    // -------------------------------------------------------------------------
    echo "\n--- TEST 24: Retry Cancelled Transfer Request ---\n";
    $cancelledDueDate = $conn->query("SELECT due_date FROM fee_invoices WHERE id = $cancelInvoiceId AND institution_id = $institutionId")->fetch_row()[0];
    $retryTransfer = $transferService->transferShift($cancelCandidate['admission_id'], [
        'new_shift' => 'Evening',
        'new_roll_number' => $releasedRoll,
        'due_date' => $cancelledDueDate,
        'reason' => 'Replacement request after cancellation',
    ], $userId);
    assert_test(($retryTransfer['success'] ?? false) === true, 'Cancelled transfer can be requested again with the same title and due date: ' . json_encode($retryTransfer));
    $retryInvoiceId = (int)($retryTransfer['invoice_id'] ?? 0);
    $createdInvoiceIds[] = $retryInvoiceId;
    assert_test($retryInvoiceId > 0 && $retryInvoiceId !== $cancelInvoiceId, 'Replacement request receives a new voucher while the cancelled voucher is preserved');
    $cancelledVoucherStatus = $conn->query("SELECT status FROM fee_invoices WHERE id = $cancelInvoiceId AND institution_id = $institutionId")->fetch_row()[0] ?? '';
    assert_test($cancelledVoucherStatus === 'cancelled', 'Original cancelled voucher remains unchanged');
    $retryCancel = $transferService->cancelPendingTransfer(
        (int)$retryTransfer['request_id'],
        $userId,
        $actorEmail,
        'Release roll after replacement-request test'
    );
    assert_test(($retryCancel['success'] ?? false) === true, 'Replacement request can be cancelled normally');

    $reuseCandidate = $createStudent($testPrefix . '_CANCEL2', 'Morning');
    $reuseTransfer = $transferService->transferShift($reuseCandidate['admission_id'], [
        'new_shift' => 'Evening',
        'new_roll_number' => $releasedRoll,
        'reason' => 'Released destination roll reuse test',
    ], $userId);
    assert_test(($reuseTransfer['success'] ?? false) === true, 'Cancelled request releases its destination roll for a new request');
    $createdInvoiceIds[] = (int)$reuseTransfer['invoice_id'];

    // -------------------------------------------------------------------------
    // TEST 25: Automatic Expiry Releases an Unpaid Transfer Roll
    // -------------------------------------------------------------------------
    echo "\n--- TEST 25: Automatic Expiry Releases Unpaid Transfer Roll ---\n";
    $autoCancelCandidate = $createStudent($testPrefix . '_AUTO_CANCEL', 'Morning');
    $autoReleasedRoll = $testPrefix . '_AUTO_RELEASED';
    $autoTransfer = $transferService->transferShift($autoCancelCandidate['admission_id'], [
        'new_shift' => 'Evening',
        'new_roll_number' => $autoReleasedRoll,
        'reason' => 'Automatic overdue cancellation test',
    ], $userId);
    assert_test(($autoTransfer['success'] ?? false) === true, 'Automatic-expiry transfer request created');
    $autoInvoiceId = (int)$autoTransfer['invoice_id'];
    $createdInvoiceIds[] = $autoInvoiceId;
    $conn->query("UPDATE fee_invoices SET status = 'overdue', due_date = DATE_SUB(CURDATE(), INTERVAL 10 DAY) WHERE id = $autoInvoiceId AND institution_id = $institutionId");

    $tooEarly = $transferService->expireOverdueTransferRequests(11);
    assert_test(!in_array((int)$autoTransfer['request_id'], $tooEarly['cancelled_request_ids'] ?? [], true), 'Transfer is preserved before its configured overdue threshold');
    $autoExpiry = $transferService->expireOverdueTransferRequests(7);
    assert_test(in_array((int)$autoTransfer['request_id'], $autoExpiry['cancelled_request_ids'] ?? [], true), 'Transfer is automatically cancelled after its overdue threshold');
    $autoCancelledRecord = $conn->query("SELECT r.status AS request_status, i.status AS invoice_status FROM student_transfer_requests r JOIN fee_invoices i ON i.id = r.invoice_id AND i.institution_id = r.institution_id WHERE r.id = " . (int)$autoTransfer['request_id'] . " AND r.institution_id = $institutionId")->fetch_assoc();
    assert_test(($autoCancelledRecord['request_status'] ?? '') === 'cancelled' && ($autoCancelledRecord['invoice_status'] ?? '') === 'cancelled', 'Automatic expiry preserves both records as cancelled');

    $autoReuseCandidate = $createStudent($testPrefix . '_AUTO_REUSE', 'Morning');
    $autoReuse = $transferService->transferShift($autoReuseCandidate['admission_id'], [
        'new_shift' => 'Evening',
        'new_roll_number' => $autoReleasedRoll,
        'reason' => 'Reuse automatically released roll',
    ], $userId);
    assert_test(($autoReuse['success'] ?? false) === true, 'Automatically cancelled transfer releases its destination roll');
    $createdInvoiceIds[] = (int)($autoReuse['invoice_id'] ?? 0);

    // -------------------------------------------------------------------------
    // TEST 23: Partial Payments Block Transfer Cancellation
    // -------------------------------------------------------------------------
    echo "\n--- TEST 23: Partial Payment Protects Transfer Request ---\n";
    $partialCandidate = $createStudent($testPrefix . '_PARTIAL', 'Morning');
    $partialTransfer = $transferService->transferShift($partialCandidate['admission_id'], [
        'new_shift' => 'Evening',
        'reason' => 'Partial payment cancellation guard',
    ], $userId);
    assert_test($partialTransfer['success'] === true && !empty($partialTransfer['invoice_id']), 'Partial-payment transfer request created');
    $partialInvoiceId = (int)$partialTransfer['invoice_id'];
    $createdInvoiceIds[] = $partialInvoiceId;
    $partialPayment = $paymentService->recordPayment($partialInvoiceId, 500.00, 'cash', $userId, $actorEmail, ['institution_name' => 'DEV_TEST Institution']);
    assert_test(($partialPayment['status'] ?? '') === 'success', 'Partial transfer voucher payment recorded');
    $partialCancel = $transferService->cancelPendingTransfer((int)$partialTransfer['request_id'], $userId, $actorEmail, 'Attempt after partial payment');
    assert_test(($partialCancel['success'] ?? true) === false, 'Partially paid transfer request cannot be cancelled');
    $partialState = $conn->query("SELECT r.status AS request_status, i.status AS invoice_status FROM student_transfer_requests r JOIN fee_invoices i ON i.id = r.invoice_id AND i.institution_id = r.institution_id WHERE r.id = " . (int)$partialTransfer['request_id'] . " AND r.institution_id = $institutionId")->fetch_assoc();
    assert_test(($partialState['request_status'] ?? '') === 'pending_payment' && ($partialState['invoice_status'] ?? '') === 'partial', 'Failed cancellation leaves partial voucher and pending request unchanged');

    echo "\n\033[32mALL LIFECYCLE TRANSFER VOUCHER & SECURITY TESTS PASSED!\033[0m\n\n";

} finally {
    // Teardown test artifacts
    echo "--- Cleaning up test fixtures ---\n";
    if (!empty($createdInvoiceIds)) {
        $idList = implode(',', array_map('intval', $createdInvoiceIds));
        $accountingVoucherRows = $conn->query("
            SELECT id
            FROM accounting_vouchers
            WHERE institution_id = {$institutionId}
              AND source_module = 'fee_payment'
              AND source_id IN (SELECT id FROM fee_payments WHERE invoice_id IN ($idList))
        ");
        if ($accountingVoucherRows) {
            $accountingVoucherIds = array_map(
                static fn(array $row): int => (int)$row['id'],
                $accountingVoucherRows->fetch_all(MYSQLI_ASSOC)
            );
            if ($accountingVoucherIds) {
                $accountingIdList = implode(',', $accountingVoucherIds);
                $conn->query("DELETE FROM accounting_ledger_entries WHERE voucher_id IN ($accountingIdList)");
                $conn->query("DELETE FROM accounting_vouchers WHERE id IN ($accountingIdList)");
            }
        }
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$institutionId} AND target_type = 'student_transfer_request' AND target_id IN (SELECT CAST(id AS CHAR) FROM student_transfer_requests WHERE invoice_id IN ($idList))");
        $conn->query("DELETE FROM fee_invoice_items WHERE invoice_id IN ($idList)");
        $conn->query("DELETE FROM fee_payments WHERE invoice_id IN ($idList)");
        $conn->query("DELETE FROM student_transfer_requests WHERE invoice_id IN ($idList)");
        $conn->query("DELETE FROM fee_invoices WHERE id IN ($idList)");
        $conn->query("DELETE FROM admin_logs WHERE institution_id = {$institutionId} AND details REGEXP 'invoice #(" . implode('|', array_map('intval', $createdInvoiceIds)) . ")([^0-9]|$)'");
    }
    if (!empty($createdAssignmentIds)) {
        $assignmentIdList = implode(',', array_map('intval', $createdAssignmentIds));
        $conn->query("DELETE FROM student_fee_plan_assignments WHERE id IN ($assignmentIdList) AND institution_id = {$institutionId}");
    }
    if (!empty($createdStudentIds)) {
        $sidList = implode(',', array_map('intval', $createdStudentIds));
        $conn->query("DELETE FROM student_transfer_requests WHERE student_id IN ($sidList)");
        $conn->query("DELETE FROM student_admission_status_history WHERE student_id IN ($sidList)");
        $conn->query("DELETE FROM student_admission_roll_history WHERE student_id IN ($sidList)");
        $conn->query("DELETE FROM student_admissions WHERE student_id IN ($sidList)");
        $conn->query("DELETE FROM students WHERE id IN ($sidList)");
        $conn->query("DELETE FROM admin_logs WHERE institution_id = {$institutionId} AND details REGEXP 'student ID #(" . implode('|', array_map('intval', $createdStudentIds)) . ")([^0-9]|$)'");
    }
    $testPrefixSql = $conn->real_escape_string($testPrefix);
    $conn->query("DELETE FROM accounting_ledger_entries WHERE description LIKE '%{$testPrefixSql}%'");
    $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = {$institutionId} AND description LIKE '%{$testPrefixSql}%'");
    $conn->query("DELETE FROM admin_logs WHERE institution_id = {$institutionId} AND admin_email = 'dev-test@example.invalid'");
    $conn->query("DELETE FROM admin_logs WHERE institution_id = {$institutionId} AND details LIKE '%Test Transfer Student%'");
    if (!empty($createdPlanIds)) {
        $planIdList = implode(',', array_map('intval', $createdPlanIds));
        $conn->query("DELETE FROM fee_plan_items WHERE plan_id IN ($planIdList)");
        $conn->query("DELETE FROM fee_plans WHERE id IN ($planIdList) AND institution_id = {$institutionId}");
    }
    if (!empty($createdTechnologyIds)) {
        $technologyIdList = implode(',', array_map('intval', $createdTechnologyIds));
        $conn->query("DELETE FROM technologies WHERE id IN ($technologyIdList)");
    }
    if (!empty($createdLogIds)) {
        $logList = implode(',', array_map('intval', $createdLogIds));
        $conn->query("DELETE FROM admin_logs WHERE id IN ($logList)");
    }
    // Restore default transfer templates and fallback institution settings
    $upsertOneOffTemplate('Admission Form Fee', 1000.00, 'Admission', 'Default admission form voucher fee');
    $upsertOneOffTemplate('Shift Transfer Fee', 3000.00, 'Transfer', 'Default voucher generated when a student changes shift');
    $upsertOneOffTemplate('Technology Transfer Fee', 3000.00, 'Transfer', 'Default voucher generated when a student changes technology');
    $conn->query("UPDATE institutions SET lifecycle_shift_transfer_fee = 3000.00, lifecycle_technology_transfer_fee = 3000.00 WHERE id = 1");
    echo "Cleanup complete.\n";
}
