<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeInvoiceService.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';

$suffix = 'ADV_' . bin2hex(random_bytes(4));
$institutionId = $sessionId = $departmentId = $technologyId = $studentId = 0;
$planId = $assignmentId = $userId = 0;
$invoiceIds = [];
$paymentIds = [];
$failures = 0;

function advance_payment_assert(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) $failures++;
}

try {
    $institutionName = "DEV_TEST_Advance_{$suffix}";
    $email = strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, currency_code, challan_sequence_scope) VALUES (?, ?, 'approved', 'PKR', 'institution')");
    $stmt->bind_param('ss', $institutionName, $email);
    $stmt->execute();
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $sessionName = "DEV_TEST_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $stmt->execute();
    $sessionId = (int)$stmt->insert_id;
    $stmt->close();
    $conn->query("UPDATE institutions SET active_session_id = {$sessionId} WHERE id = {$institutionId}");
    $conn->query("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES ({$institutionId}, '1st Year', 1, 1, 1)");

    $departmentName = "DEV_TEST_Dept_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name, created_at) VALUES (?, ?, NOW())');
    $stmt->bind_param('is', $institutionId, $departmentName);
    $stmt->execute();
    $departmentId = (int)$stmt->insert_id;
    $stmt->close();
    $technologyName = "DEV_TEST_Tech_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO technologies (dept_id, name, created_at) VALUES (?, ?, NOW())');
    $stmt->bind_param('is', $departmentId, $technologyName);
    $stmt->execute();
    $technologyId = (int)$stmt->insert_id;
    $stmt->close();

    $rollNo = "DEV_TEST_{$suffix}";
    $studentName = "Advance Student {$suffix}";
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, '1st Year', 'A', 'active')");
    $stmt->bind_param('iiiss', $institutionId, $sessionId, $technologyId, $rollNo, $studentName);
    $stmt->execute();
    $studentId = (int)$stmt->insert_id;
    $stmt->close();

    $password = password_hash('Pass123!', PASSWORD_BCRYPT);
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, 'Advance Test Admin', ?, ?, 'admin')");
    $stmt->bind_param('iss', $institutionId, $email, $password);
    $stmt->execute();
    $userId = (int)$stmt->insert_id;
    $stmt->close();

    $planName = "DEV_TEST_Tuition_{$suffix}";
    $stmt = $conn->prepare("INSERT INTO fee_plans (institution_id, session_id, name, plan_type, total_amount, is_active) VALUES (?, ?, ?, 'tuition', 10000.00, 1)");
    $stmt->bind_param('iis', $institutionId, $sessionId, $planName);
    $stmt->execute();
    $planId = (int)$stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, academic_year_no, sort_order) VALUES (?, 'Tuition fee', 10000.00, 1, 1)");
    $stmt->bind_param('i', $planId);
    $stmt->execute();
    $stmt->close();

    $firstDueDate = (new DateTimeImmutable('today'))->modify('+7 days')->format('Y-m-d');
    $stmt = $conn->prepare("INSERT INTO student_fee_plan_assignments
        (institution_id, session_id, student_id, fee_plan_id, billing_mode, installment_count, first_installment_amount, recurring_amount, interval_months, first_due_date, next_installment_no, next_due_date, status, contract_gross_amount, contract_discount_amount, contract_net_amount)
        VALUES (?, ?, ?, ?, 'installments', 2, 5000.00, 5000.00, 1, ?, 1, ?, 'active', 10000.00, 0.00, 10000.00)");
    $stmt->bind_param('iiiiss', $institutionId, $sessionId, $studentId, $planId, $firstDueDate, $firstDueDate);
    $stmt->execute();
    $assignmentId = (int)$stmt->insert_id;
    $stmt->close();

    $institution = ['institution_name' => $institutionName];
    $invoiceService = new FeeInvoiceService($conn, $institutionId, $sessionId);
    $first = $invoiceService->createAssignmentCharge($studentId, $assignmentId, 'scheduled', 0.0, $firstDueDate, $userId, $email, $institution);
    advance_payment_assert(($first['status'] ?? '') === 'success', 'Initial Rs. 5,000 installment is issued');
    $firstInvoiceId = (int)($first['invoice_id'] ?? 0);
    if ($firstInvoiceId > 0) $invoiceIds[] = $firstInvoiceId;

    $payment = (new FeePaymentService($conn, $institutionId, $sessionId))->recordPayment(
        $firstInvoiceId,
        10000.00,
        'cash',
        $userId,
        $email,
        $institution,
        null,
        'DEV_TEST advance installment payment',
        true
    );
    advance_payment_assert(($payment['status'] ?? '') === 'success', 'Authorized Rs. 10,000 payment succeeds against a Rs. 5,000 installment');
    foreach (($payment['payment_ids'] ?? []) as $paymentId) $paymentIds[] = (int)$paymentId;
    foreach (($payment['allocations'] ?? []) as $allocation) $invoiceIds[] = (int)($allocation['invoice_id'] ?? 0);
    $invoiceIds = array_values(array_unique(array_filter($invoiceIds)));

    $rows = $conn->query("SELECT installment_no, total_amount, paid_amount, status FROM fee_invoices WHERE institution_id = {$institutionId} AND fee_assignment_id = {$assignmentId} ORDER BY installment_no")->fetch_all(MYSQLI_ASSOC);
    advance_payment_assert(count($rows) === 2, 'The next installment is issued automatically');
    advance_payment_assert(array_sum(array_column($rows, 'paid_amount')) === 10000.0, 'Rs. 10,000 is allocated across both installments');
    advance_payment_assert(count(array_filter($rows, static fn(array $row): bool => $row['status'] === 'paid')) === 2, 'Both installments are marked paid');
    $schedule = $conn->query("SELECT next_installment_no, next_due_date FROM student_fee_plan_assignments WHERE id = {$assignmentId}")->fetch_assoc();
    advance_payment_assert($schedule && $schedule['next_installment_no'] === null && $schedule['next_due_date'] === null, 'The completed two-installment schedule has no further due item');
} finally {
    if ($institutionId > 0) {
        $conn->query("DELETE FROM accounting_ledger_entries WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_vouchers WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_voucher_sequences WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_voucher_types WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_account_mappings WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM accounting_accounts WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_payments WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_invoice_items WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM student_fee_plan_assignments WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM fee_plan_items WHERE plan_id = {$planId}");
        $conn->query("DELETE FROM fee_plans WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM students WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM users WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM technologies WHERE dept_id = {$departmentId}");
        $conn->query("DELETE FROM departments WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM admin_logs WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM institutions WHERE id = {$institutionId}");
    }
}

exit($failures > 0 ? 1 : 0);
