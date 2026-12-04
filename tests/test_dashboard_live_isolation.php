<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/DashboardService.php';

function dashboard_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$classIds = [];
$studentIds = [];
$invoiceIds = [];
$paymentIds = [];
$exitCode = 0;

try {
    foreach (['one', 'two'] as $label) {
        $name = 'E2E_TEST Dashboard ' . $label . ' ' . $suffix;
        $email = 'e2e-dashboard-' . $label . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        $stmt->bind_param('ss', $name, $email);
        dashboard_assert($stmt->execute(), 'Could not create test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    foreach ($institutionIds as $index => $institutionId) {
        $academicYear = $index + 1;
        $className = 'E2E Dashboard Year ' . $academicYear;
        $classStmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, ?, ?, 1)');
        $classStmt->bind_param('isii', $institutionId, $className, $academicYear, $academicYear);
        dashboard_assert($classStmt->execute(), 'Could not create test academic class.');
        $classIds[] = (int)$classStmt->insert_id;
        $classStmt->close();

        $rollNo = 'E2E-DASH-' . $index . '-' . $suffix;
        $name = 'E2E Dashboard Student ' . $index;
        $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, class_name, academic_class_id, status) VALUES (?, ?, ?, ?, ?, 'active')");
        $stmt->bind_param('isssi', $institutionId, $rollNo, $name, $className, $classIds[$index]);
        dashboard_assert($stmt->execute(), 'Could not create test student: ' . $stmt->error);
        $studentIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $inactiveRoll = 'E2E-DASH-INACTIVE-' . $suffix;
    $inactiveName = 'E2E Dashboard Inactive Student';
    $inactiveClass = 'E2E Dashboard Year 1';
    $inactiveStmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, class_name, academic_class_id, status) VALUES (?, ?, ?, ?, ?, 'inactive')");
    $inactiveStmt->bind_param('isssi', $institutionIds[0], $inactiveRoll, $inactiveName, $inactiveClass, $classIds[0]);
    dashboard_assert($inactiveStmt->execute(), 'Could not create inactive dashboard test student.');
    $studentIds[] = (int)$inactiveStmt->insert_id;
    $inactiveStmt->close();

    // 1. Non-Admin Live Telemetry: checks active student count isolation & omission of revenue telemetry
    $metrics = DashboardService::getLiveDashboardUpdates($conn, $institutionIds[0], -1, false);
    dashboard_assert(($metrics['success'] ?? false) === true, 'Live dashboard update failed.');
    dashboard_assert((int)($metrics['total_students'] ?? 0) === 1, 'Live dashboard included another institution student.');
    dashboard_assert((int)($metrics['students']['total'] ?? 0) === 1, 'Structured students total count mismatch.');
    dashboard_assert((int)($metrics['students']['new_this_month'] ?? 0) === 1, 'Live dashboard current-month enrollment count mismatch.');
    dashboard_assert((int)($metrics['students']['first_year'] ?? 0) === 1, 'Live dashboard first-year count mismatch.');
    dashboard_assert((int)($metrics['students']['second_year'] ?? 0) === 0, 'Live dashboard leaked a cross-tenant second-year count.');
    dashboard_assert((int)($metrics['students']['third_year'] ?? 0) === 0, 'Live dashboard third-year count mismatch.');
    dashboard_assert((int)($metrics['attendance']['present'] ?? 0) === 0, 'Unexpected attendance data was returned.');
    dashboard_assert(!isset($metrics['revenue']), 'Non-admin user received financial revenue telemetry.');

    // 2. Setup Financial Fixtures for Admin Live Telemetry Testing:
    // Tenant 1 Invoices (Unpaid/Partial Dues = 6,000)
    $today = date('Y-m-d');
    $prevMonthDate = date('Y-m-d', strtotime('-45 days'));
    $now = date('Y-m-d H:i:s');

    $invToken1 = hash('sha256', "INV1_{$suffix}");
    $invStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, student_id, title, due_date, total_amount, paid_amount, status, token, created_at) VALUES (?, ?, 'E2E Test Invoice 1', ?, 10000.00, 4000.00, 'partial', ?, ?)");
    $invStmt->bind_param('iisss', $institutionIds[0], $studentIds[0], $today, $invToken1, $now);
    dashboard_assert($invStmt->execute(), 'Could not create Tenant 1 invoice.');
    $invoiceIds[] = (int)$invStmt->insert_id;
    $invStmt->close();

    // Tenant 2 Invoice (Cross-tenant dues = 77,777, must not bleed into Tenant 1)
    $invToken2 = hash('sha256', "INV2_{$suffix}");
    $invStmt2 = $conn->prepare("INSERT INTO fee_invoices (institution_id, student_id, title, due_date, total_amount, paid_amount, status, token, created_at) VALUES (?, ?, 'E2E Test Foreign Invoice', ?, 77777.00, 0.00, 'unpaid', ?, ?)");
    $invStmt2->bind_param('iisss', $institutionIds[1], $studentIds[1], $today, $invToken2, $now);
    dashboard_assert($invStmt2->execute(), 'Could not create Tenant 2 foreign invoice.');
    $invoiceIds[] = (int)$invStmt2->insert_id;
    $invStmt2->close();

    // Tenant 1 Payments:
    // P1: Captured, current month -> 2500.00
    // P2: Captured, current month -> 1500.00
    // P3: Voided, current month   -> 999.00  (MUST BE EXCLUDED)
    // P4: Captured, past month    -> 5000.00 (MUST BE EXCLUDED from current month MTD)
    // Tenant 2 Cross-tenant payment:
    // P5: Captured, current month -> 88888.00 (MUST BE EXCLUDED)
    $payData = [
        [$institutionIds[0], $invoiceIds[0], $studentIds[0], 2500.00, 'captured', $today],
        [$institutionIds[0], $invoiceIds[0], $studentIds[0], 1500.00, 'captured', $today],
        [$institutionIds[0], $invoiceIds[0], $studentIds[0], 999.00,  'voided',   $today],
        [$institutionIds[0], $invoiceIds[0], $studentIds[0], 5000.00, 'captured', $prevMonthDate],
        [$institutionIds[1], $invoiceIds[1], $studentIds[1], 88888.00, 'captured', $today],
    ];

    $payStmt = $conn->prepare("INSERT INTO fee_payments (institution_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, status, created_at) VALUES (?, ?, ?, ?, 'Cash', ?, ?, ?, ?)");
    foreach ($payData as $index => [$tId, $iId, $sId, $amt, $st, $pDate]) {
        $transactionRef = "E2E_PAY_{$suffix}_{$index}";
        $payStmt->bind_param('iiidssss', $tId, $iId, $sId, $amt, $transactionRef, $pDate, $st, $now);
        dashboard_assert($payStmt->execute(), 'Could not insert test payment.');
        $paymentIds[] = (int)$payStmt->insert_id;
    }
    $payStmt->close();

    // 3. Admin Live Telemetry Assertion (is_admin = true):
    $adminMetrics = DashboardService::getLiveDashboardUpdates($conn, $institutionIds[0], -1, true);
    dashboard_assert(($adminMetrics['success'] ?? false) === true, 'Admin live update call failed.');
    dashboard_assert(is_array($adminMetrics['revenue'] ?? null), 'Live update revenue response is not a structured array.');

    $rev = $adminMetrics['revenue'];
    dashboard_assert(abs(floatval($rev['monthly'] ?? 0) - 4000.00) < 0.01, 'Live update monthly revenue did not equal 4,000 (failed to exclude voided, past-month, or cross-tenant payments: got ' . ($rev['monthly'] ?? 'null') . ')');
    dashboard_assert(($rev['monthly_formatted'] ?? '') === '4,000', 'Formatted monthly revenue mismatch: ' . ($rev['monthly_formatted'] ?? 'null'));
    dashboard_assert(abs(floatval($rev['pending_dues'] ?? 0) - 6000.00) < 0.01, 'Live update pending dues mismatch: got ' . ($rev['pending_dues'] ?? 'null'));
    dashboard_assert(($rev['pending_dues_formatted'] ?? '') === '6,000', 'Formatted pending dues mismatch: ' . ($rev['pending_dues_formatted'] ?? 'null'));
    dashboard_assert(!empty($rev['currency_symbol']), 'Missing currency symbol in revenue telemetry.');

    // 4. Executive Admin Initial Server Render Metrics check:
    $instData = ['id' => $institutionIds[0], 'active_session_id' => -1];
    $execMetrics = DashboardService::getExecutiveAdminMetrics($conn, $institutionIds[0], $instData, 'super_admin', 0);
    dashboard_assert((int)($execMetrics['new_admissions'] ?? 0) === 1, 'Executive initial current-month enrollment count mismatch.');
    dashboard_assert((int)($execMetrics['student_year_counts']['first_year'] ?? 0) === 1, 'Executive initial first-year count mismatch.');
    dashboard_assert((int)($execMetrics['student_year_counts']['second_year'] ?? 0) === 0, 'Executive initial metrics leaked a cross-tenant second-year count.');
    dashboard_assert(abs(floatval($execMetrics['monthly_revenue'] ?? 0) - 4000.00) < 0.01, 'Executive initial metrics monthly revenue did not equal 4,000: got ' . ($execMetrics['monthly_revenue'] ?? 'null'));
    dashboard_assert(abs(floatval($execMetrics['pending_dues'] ?? 0) - 6000.00) < 0.01, 'Executive initial metrics pending dues did not equal 6,000: got ' . ($execMetrics['pending_dues'] ?? 'null'));

    echo "Dashboard live isolation and admin financial telemetry checks passed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if (!empty($paymentIds)) {
        $pList = implode(',', array_map('intval', $paymentIds));
        $conn->query("DELETE FROM fee_payments WHERE id IN ($pList)");
    }
    if (!empty($invoiceIds)) {
        $iList = implode(',', array_map('intval', $invoiceIds));
        $conn->query("DELETE FROM fee_invoices WHERE id IN ($iList)");
    }
    foreach ($studentIds as $studentId) {
        $stmt = $conn->prepare('DELETE FROM students WHERE id = ?');
        $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($classIds as $classId) {
        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE id = ?');
        $stmt->bind_param('i', $classId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
