<?php
/**
 * Admission Form Funnel calculation, date validation, and tenant-boundary checks.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionReportsService.php';

$passed = 0;
$failed = 0;

function admissionReportAssert(bool $condition, string $message): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$message}\n";
        return;
    }
    $failed++;
    echo "[FAIL] {$message}\n";
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$sessionIds = [];
$departmentIds = [];
$technologyIds = [];
$academicClassIds = [];
$studentIds = [];
$admissionIds = [];
$voucherIds = [];

try {
    $institutionStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    foreach (['MAIN', 'FOREIGN'] as $tenant) {
        $name = "DEV_TEST_Report_{$tenant}_{$suffix}";
        $email = 'dev_test_report_' . strtolower($tenant) . '_' . strtolower($suffix) . '@example.invalid';
        $institutionStmt->bind_param('ss', $name, $email);
        admissionReportAssert($institutionStmt->execute(), "Created {$tenant} report tenant");
        $institutionIds[$tenant] = (int)$institutionStmt->insert_id;
    }
    $institutionStmt->close();

    $sessionStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (?, ?, ?, ?, ?, ?)");
    $sessionFixtures = [
        'MAIN_A' => [$institutionIds['MAIN'], "DEV_TEST_2026_{$suffix}", '2026-01-01', '2026-12-31', 1],
        'MAIN_B' => [$institutionIds['MAIN'], "DEV_TEST_2027_{$suffix}", '2027-01-01', '2027-12-31', 0],
        'FOREIGN' => [$institutionIds['FOREIGN'], "DEV_TEST_FOREIGN_{$suffix}", '2026-01-01', '2026-12-31', 1],
    ];
    foreach ($sessionFixtures as $key => [$institutionId, $name, $start, $end, $active]) {
        $sessionStmt->bind_param('issssi', $institutionId, $name, $name, $start, $end, $active);
        admissionReportAssert($sessionStmt->execute(), "Created {$key} report session");
        $sessionIds[$key] = (int)$sessionStmt->insert_id;
    }
    $sessionStmt->close();

    $departmentName = "DEV_TEST_Report_Department_{$suffix}";
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $institutionIds['MAIN'], $departmentName);
    admissionReportAssert($stmt->execute(), 'Created report department');
    $departmentIds[] = (int)$stmt->insert_id;
    $stmt->close();

    $technologyName = "DEV_TEST_Report_Technology_{$suffix}";
    $technologyCode = 'RPT' . substr($suffix, 0, 5);
    $stmt = $conn->prepare('INSERT INTO technologies (dept_id, name, code, seat_capacity) VALUES (?, ?, ?, 100)');
    $stmt->bind_param('iss', $departmentIds[0], $technologyName, $technologyCode);
    admissionReportAssert($stmt->execute(), 'Created report technology');
    $technologyIds[] = (int)$stmt->insert_id;
    $stmt->close();

    $roll = "DEV_TEST_RPT_{$suffix}";
    $studentName = "DEV_TEST Report Student {$suffix}";
    $className = 'DEV_TEST 1st Year';
    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1)");
    $stmt->bind_param('is', $institutionIds['MAIN'], $className);
    admissionReportAssert($stmt->execute(), 'Created report academic class');
    $academicClassIds[] = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, department_id, roll_no, name, class_name, academic_class_id, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')");
    $stmt->bind_param('iiiisssi', $institutionIds['MAIN'], $sessionIds['MAIN_A'], $technologyIds[0], $departmentIds[0], $roll, $studentName, $className, $academicClassIds[0]);
    admissionReportAssert($stmt->execute(), 'Created report student');
    $studentIds[] = (int)$stmt->insert_id;
    $stmt->close();

    $admissionStmt = $conn->prepare("INSERT INTO student_admissions (institution_id, student_id, roll_number, academic_session_id, department_id, technology_id, class_name, admission_type, shift, status, admission_date, legacy_import_key) VALUES (?, ?, ?, ?, ?, ?, ?, 'regular', 'Morning', 'active', ?, ?)");
    $wrongSessionKey = "DEV_TEST:REPORT:WRONG:{$suffix}";
    $wrongSessionDate = '2027-01-15';
    $admissionStmt->bind_param('iisiiisss', $institutionIds['MAIN'], $studentIds[0], $roll, $sessionIds['MAIN_B'], $departmentIds[0], $technologyIds[0], $className, $wrongSessionDate, $wrongSessionKey);
    admissionReportAssert($admissionStmt->execute(), 'Created confirmed admission in the wrong session');
    $admissionIds[] = (int)$admissionStmt->insert_id;

    $voucherStmt = $conn->prepare("INSERT INTO admission_form_vouchers (institution_id, session_id, technology_id, student_id, voucher_no, token, candidate_name, amount, paid_amount, status, workflow_status, issue_date, due_date, paid_at, fee_verified) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $insertVoucher = static function (
        int $institutionId,
        int $sessionId,
        ?int $technologyId,
        ?int $studentId,
        string $label,
        float $amount,
        string $status,
        ?string $paidAt
    ) use ($voucherStmt, $suffix, &$voucherIds): int {
        $voucherNo = "DEV_TEST_{$label}_{$suffix}";
        $token = hash('sha256', $voucherNo);
        $candidate = "DEV_TEST {$label} Candidate {$suffix}";
        $paidAmount = $status === 'paid' ? $amount : 0.0;
        $feeVerified = $status === 'paid' ? 1 : 0;
        $workflow = $status === 'paid' ? 'form_paid' : ($status === 'cancelled' ? 'cancelled' : 'form_issued');
        $issueDate = '2026-09-10';
        $dueDate = '2026-09-20';
        $voucherStmt->bind_param(
            'iiiisssddsssssi',
            $institutionId,
            $sessionId,
            $technologyId,
            $studentId,
            $voucherNo,
            $token,
            $candidate,
            $amount,
            $paidAmount,
            $status,
            $workflow,
            $issueDate,
            $dueDate,
            $paidAt,
            $feeVerified
        );
        if (!$voucherStmt->execute()) {
            throw new RuntimeException('Voucher fixture failed: ' . $voucherStmt->error);
        }
        $id = (int)$voucherStmt->insert_id;
        $voucherIds[] = $id;
        return $id;
    };

    $linkedVoucherId = $insertVoucher($institutionIds['MAIN'], $sessionIds['MAIN_A'], $technologyIds[0], $studentIds[0], 'LINKED', 1000.0, 'paid', '2026-09-10 10:00:00');
    $insertVoucher($institutionIds['MAIN'], $sessionIds['MAIN_A'], $technologyIds[0], null, 'PENDING', 1000.0, 'paid', '2026-09-11 10:00:00');
    $insertVoucher($institutionIds['MAIN'], $sessionIds['MAIN_A'], $technologyIds[0], null, 'UNPAID', 1000.0, 'unpaid', null);
    $insertVoucher($institutionIds['MAIN'], $sessionIds['MAIN_A'], $technologyIds[0], null, 'CANCELLED', 1000.0, 'cancelled', null);
    $insertVoucher($institutionIds['FOREIGN'], $sessionIds['FOREIGN'], null, null, 'FOREIGN', 9000.0, 'paid', '2026-09-10 10:00:00');
    $voucherStmt->close();

    $service = new AdmissionReportsService($conn, $institutionIds['MAIN'], $sessionIds['MAIN_A'], new DateTimeZone('Asia/Karachi'));
    $filterOptions = $service->getFilterOptions();
    $visibleSessionIds = array_map('intval', array_column($filterOptions['sessions'], 'id'));
    admissionReportAssert(!in_array($sessionIds['FOREIGN'], $visibleSessionIds, true), 'Filter options exclude foreign tenant sessions');
    $filters = [
        'date_from' => '2026-09-01',
        'date_to' => '2026-09-30',
        'session_id' => $sessionIds['MAIN_A'],
        'date_basis' => 'issue',
    ];
    $before = $service->build($filters);
    $beforeKpis = $before['funnelKPIs'];
    admissionReportAssert((int)$beforeKpis['total_vouchers'] === 4, 'Main funnel excludes the foreign tenant voucher');
    admissionReportAssert((int)$beforeKpis['forms_issued'] === 3, 'Active form count excludes the cancelled voucher');
    admissionReportAssert((int)$beforeKpis['forms_sold'] === 2, 'Paid form count is deterministic');
    admissionReportAssert((int)$beforeKpis['admissions_confirmed'] === 0, 'Admission in another session does not convert the voucher');
    admissionReportAssert((int)$beforeKpis['pending_followup'] === 2, 'Wrong-session and unlinked paid forms remain pending');
    admissionReportAssert((float)$beforeKpis['form_revenue'] === 2000.0, 'Foreign revenue is excluded from the main tenant');

    $correctSessionKey = "DEV_TEST:REPORT:CORRECT:{$suffix}";
    $correctSessionDate = '2026-09-12';
    $admissionStmt->bind_param('iisiiisss', $institutionIds['MAIN'], $studentIds[0], $roll, $sessionIds['MAIN_A'], $departmentIds[0], $technologyIds[0], $className, $correctSessionDate, $correctSessionKey);
    admissionReportAssert($admissionStmt->execute(), 'Created confirmed admission in the voucher session');
    $admissionIds[] = (int)$admissionStmt->insert_id;
    $admissionStmt->close();

    $after = $service->build($filters);
    $afterKpis = $after['funnelKPIs'];
    admissionReportAssert((int)$afterKpis['admissions_confirmed'] === 1, 'Correct-session admission converts exactly one voucher');
    admissionReportAssert((int)$afterKpis['pending_followup'] === 1, 'Only the unlinked paid form remains pending');
    $linkedLead = array_values(array_filter(
        $after['actionableLeads'],
        static fn(array $row): bool => (int)$row['id'] === $linkedVoucherId
    ));
    admissionReportAssert(($linkedLead[0]['funnel_status'] ?? '') === 'admitted', 'Linked voucher receives the converted funnel stage');

    $paymentBasis = $service->build(array_merge($filters, ['date_basis' => 'payment']));
    admissionReportAssert((int)$paymentBasis['funnelKPIs']['total_vouchers'] === 2, 'Payment-date basis contains only vouchers paid in the period');

    foreach ([
        ['date_from' => '2026-09-01', 'date_to' => '2026-02-31', 'message' => 'Invalid calendar date is rejected'],
        ['date_from' => '2026-9-1', 'date_to' => '2026-09-30', 'message' => 'Non-canonical date format is rejected'],
        ['date_from' => '2026-10-01', 'date_to' => '2026-09-30', 'message' => 'Reversed date range is rejected'],
    ] as $invalid) {
        $rejected = false;
        try {
            $service->build($invalid);
        } catch (InvalidArgumentException $e) {
            $rejected = true;
        }
        admissionReportAssert($rejected, $invalid['message']);
    }

    $foreignService = new AdmissionReportsService($conn, $institutionIds['FOREIGN'], $sessionIds['FOREIGN'], new DateTimeZone('Asia/Karachi'));
    $foreign = $foreignService->build([
        'date_from' => '2026-09-01',
        'date_to' => '2026-09-30',
        'session_id' => $sessionIds['FOREIGN'],
    ]);
    admissionReportAssert((int)$foreign['funnelKPIs']['total_vouchers'] === 1, 'Foreign tenant sees only its own voucher');
    admissionReportAssert((float)$foreign['funnelKPIs']['form_revenue'] === 9000.0, 'Foreign tenant revenue remains isolated');
} catch (Throwable $e) {
    $failed++;
    fwrite(STDERR, "[FAIL] Unexpected exception: {$e->getMessage()}\n");
} finally {
    if ($voucherIds) {
        $conn->query('DELETE FROM admission_form_vouchers WHERE id IN (' . implode(',', array_map('intval', $voucherIds)) . ')');
    }
    if ($admissionIds) {
        $conn->query('DELETE FROM student_admissions WHERE id IN (' . implode(',', array_map('intval', $admissionIds)) . ')');
    }
    if ($studentIds) {
        $conn->query('DELETE FROM students WHERE id IN (' . implode(',', array_map('intval', $studentIds)) . ')');
    }
    if ($academicClassIds) {
        $conn->query('DELETE FROM academic_classes WHERE id IN (' . implode(',', array_map('intval', $academicClassIds)) . ')');
    }
    if ($technologyIds) {
        $conn->query('DELETE FROM technologies WHERE id IN (' . implode(',', array_map('intval', $technologyIds)) . ')');
    }
    if ($departmentIds) {
        $conn->query('DELETE FROM departments WHERE id IN (' . implode(',', array_map('intval', $departmentIds)) . ')');
    }
    if ($sessionIds) {
        $conn->query('DELETE FROM academic_sessions WHERE id IN (' . implode(',', array_map('intval', $sessionIds)) . ')');
    }
    if ($institutionIds) {
        $conn->query('DELETE FROM institutions WHERE id IN (' . implode(',', array_map('intval', $institutionIds)) . ')');
    }
}

echo "\nAdmission report checks: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
