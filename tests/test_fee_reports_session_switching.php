<?php
/**
 * Targeted Test Suite: Fee Reports Academic Session Switching Behavior
 *
 * Verifies that all fee report services strictly respect the selected academic session.
 * Uses isolated DEV_TEST_ fixtures with guaranteed teardown.
 */
declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/FinanceOverviewService.php';
require_once __DIR__ . '/../includes/FeeReportService.php';
require_once __DIR__ . '/../includes/ExamPolicyService.php';
require_once __DIR__ . '/../includes/DaybookService.php';

function test_assert($cond, string $msg): void {
    if (!$cond) {
        throw new RuntimeException("Assertion failed: $msg");
    }
}

$instId = 99971;
$sess1 = 9971;
$sess2 = 9972;
$tz = new DateTimeZone('Asia/Karachi');

echo "=== Running Targeted Test: Fee Reports Session Switching ===\n";

try {
    // 0. Teardown any leftover test data
    $cleanup = function() use ($conn, $instId) {
        $conn->query("DELETE FROM admission_form_vouchers WHERE institution_id = $instId");
        $conn->query("DELETE FROM fee_payments WHERE institution_id = $instId");
        $conn->query("DELETE FROM fee_invoice_items WHERE institution_id = $instId");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = $instId");
        $conn->query("DELETE FROM students WHERE institution_id = $instId");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = $instId");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = $instId");
        $conn->query("DELETE FROM audit_events WHERE institution_id = $instId");
        $conn->query("DELETE FROM institutions WHERE id = $instId");
    };
    $cleanup();

    // 1. Seed Institution
    $ok = $conn->query("INSERT INTO institutions (id, institution_name, email, phone, address, approval_status)
                        VALUES ($instId, 'DEV_TEST_Inst_Session', 'sess_test@test.com', '12345', 'Campus S', 'approved')");
    test_assert($ok, "Failed to seed test institution: " . $conn->error);

    // 2. Seed Academic Sessions (Session 1: 2025-2026, Session 2: 2026-2027)
    $ok1 = $conn->query("INSERT INTO academic_sessions (id, institution_id, name, start_date, end_date, is_active)
                         VALUES ($sess1, $instId, '2025-2026', '2025-01-01', '2025-12-31', 1)");
    $ok2 = $conn->query("INSERT INTO academic_sessions (id, institution_id, name, start_date, end_date, is_active)
                         VALUES ($sess2, $instId, '2026-2027', '2026-01-01', '2026-12-31', 0)");
    test_assert($ok1 && $ok2, "Failed to seed academic sessions");

    $okClass = $conn->query("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active)
        VALUES ($instId, '1st Year', 1, 1, 1)");
    test_assert($okClass, "Failed to seed academic class");

    // 3. Seed Students
    $conn->query("INSERT INTO students (id, institution_id, session_id, roll_no, name, status, class_name) VALUES
        (9701, $instId, $sess1, 'DEV_S1', 'Student S1', 'active', '1st Year'),
        (9702, $instId, $sess2, 'DEV_S2', 'Student S2', 'active', '1st Year')");

    // 4. Seed Invoices (Inv 1 for Session 1, Inv 2 for Session 2)
    $today = date('Y-m-d');
    $conn->query("INSERT INTO fee_invoices (id, institution_id, session_id, student_id, title, total_amount, paid_amount, discount_amount, due_date, status, created_at) VALUES
        (9711, $instId, $sess1, 9701, 'Tuition Fee 2025', 5000.00, 5000.00, 500.00, '$today', 'paid', NOW()),
        (9712, $instId, $sess2, 9702, 'Tuition Fee 2026', 8000.00, 0.00, 0.00, '$today', 'unpaid', NOW())");

    // 5. Seed Payments:
    // - Payment 9721 has explicit p.session_id = $sess1 (PKR 3,000)
    // - Payment 9722 has NULL p.session_id (PKR 2,000) to test COALESCE(p.session_id, i.session_id, s.session_id) fallback
    $conn->query("INSERT INTO fee_payments (id, institution_id, session_id, invoice_id, student_id, amount, payment_method, payment_date, status) VALUES
        (9721, $instId, $sess1, 9711, 9701, 3000.00, 'cash', '$today', 'captured'),
        (9722, $instId, NULL,   9711, 9701, 2000.00, 'bank_transfer', '$today', 'captured')");
    $conn->query("INSERT INTO admission_form_vouchers
        (id, institution_id, session_id, student_id, voucher_no, token, candidate_name, amount, paid_amount, payment_method, status, workflow_status, issue_date, due_date, paid_at)
        VALUES (9731, $instId, $sess1, 9701, 'DEV_TEST_FORM_9731', 'devtest9731devtest9731devtest9731aa', 'Student S1', 1000.00, 1000.00, 'cash', 'paid', 'converted', '$today', '$today', NOW())");

    echo "[PASS] Test fixtures successfully seeded (including NULL p.session_id fallback fixture).\n";

    // -------------------------------------------------------------
    // TEST 1: FinanceOverviewService constructor sessionId scoping
    // -------------------------------------------------------------
    $overviewSvcSess1 = new FinanceOverviewService($conn, $instId, $sess1, $tz);
    $repSess1 = $overviewSvcSess1->getFinanceOverviewReport();
    test_assert($repSess1['period']['session_id'] === $sess1, "FinanceOverviewService period session_id should be $sess1");
    test_assert($repSess1['fees']['total_collected'] == 5000.00, "FinanceOverviewService Session 1 should collect 5000, got " . $repSess1['fees']['total_collected']);
    test_assert($repSess1['fees']['total_billed'] == 5000.00, "FinanceOverviewService Session 1 should show 5000 billed, got " . $repSess1['fees']['total_billed']);

    $overviewSvcSess2 = new FinanceOverviewService($conn, $instId, $sess2, $tz);
    $repSess2 = $overviewSvcSess2->getFinanceOverviewReport();
    test_assert($repSess2['period']['session_id'] === $sess2, "FinanceOverviewService period session_id should be $sess2");
    test_assert($repSess2['fees']['total_collected'] == 0.00, "FinanceOverviewService Session 2 should have 0 collected, got " . $repSess2['fees']['total_collected']);
    test_assert($repSess2['fees']['total_billed'] == 8000.00, "FinanceOverviewService Session 2 should show 8000 billed, got " . $repSess2['fees']['total_billed']);
    echo "[PASS] Report 1: Overview (FinanceOverviewService) respects session switching.\n";

    // -------------------------------------------------------------
    // TEST 2: Daily Cash Collection session scoping & NULL fallback
    // -------------------------------------------------------------
    $dailySess1 = FeeReportService::getDailyCashCollectionReport($conn, $instId, $sess1, ['date' => $today]);
    test_assert($dailySess1['total_collected'] == 5000.00, "Daily Cash Session 1 collected should be 5000, got " . $dailySess1['total_collected']);
    test_assert($dailySess1['transaction_count'] === 2, "Daily Cash Session 1 should have 2 transactions (1 explicit session, 1 COALESCE fallback)");
    $hasNullFallbackTx = false;
    foreach ($dailySess1['rows'] as $tx) {
        if ($tx['receipt_id'] == 9722) {
            $hasNullFallbackTx = true;
            break;
        }
    }
    test_assert($hasNullFallbackTx, "Daily Cash must include payment 9722 where p.session_id IS NULL via invoice/student COALESCE scope");

    $dailySess2 = FeeReportService::getDailyCashCollectionReport($conn, $instId, $sess2, ['date' => $today]);
    test_assert($dailySess2['total_collected'] == 0.00, "Daily Cash Session 2 collected should be 0, got " . $dailySess2['total_collected']);
    test_assert($dailySess2['transaction_count'] === 0, "Daily Cash Session 2 should have 0 transactions");
    echo "[PASS] Report 2: Daily Cash Collection respects session switching and NULL p.session_id fallback.\n";

    // -------------------------------------------------------------
    // TEST 3: Payment Register session scoping & NULL fallback
    // -------------------------------------------------------------
    $paySess1 = FeeReportService::getPaymentReport($conn, $instId, $sess1, 'all');
    test_assert(count($paySess1['payments']) === 3, "Payment Register Session 1 should include two student payments and one admission form payment");
    test_assert($paySess1['total_collected'] == 6000.00, "Payment Register Session 1 total_collected should include the 1000 admission form fee");
    $formRows = array_values(array_filter($paySess1['payments'], static fn(array $row): bool => ($row['receipt_type'] ?? '') === 'admission_form'));
    test_assert(count($formRows) === 1 && $formRows[0]['receipt_code'] === 'DEV_TEST_FORM_9731', "Payment Register should identify the admission form receipt without duplicating it");

    $paySess2 = FeeReportService::getPaymentReport($conn, $instId, $sess2, 'all');
    test_assert(count($paySess2['payments']) === 0, "Payment Register Session 2 should have 0 payments");
    echo "[PASS] Report 3: Payment Register respects session switching and NULL p.session_id fallback.\n";

    // -------------------------------------------------------------
    // TEST 4: Challan Register session scoping
    // -------------------------------------------------------------
    $challanSess1 = FeeReportService::getChallanRegisterReport($conn, $instId, $sess1, []);
    test_assert(count($challanSess1['rows']) === 1 && $challanSess1['rows'][0]['invoice_id'] == 9711, "Challan Register Session 1 should show invoice 9711");

    $challanSess2 = FeeReportService::getChallanRegisterReport($conn, $instId, $sess2, []);
    test_assert(count($challanSess2['rows']) === 1 && $challanSess2['rows'][0]['invoice_id'] == 9712, "Challan Register Session 2 should show invoice 9712");
    echo "[PASS] Report 4: Challan Register respects session switching.\n";

    // -------------------------------------------------------------
    // TEST 5: Defaulters session scoping
    // -------------------------------------------------------------
    test_assert(count($paySess1['defaulters']) === 0, "Session 1 has 0 defaulters (invoice is paid)");
    test_assert(count($paySess2['defaulters']) === 1 && $paySess2['defaulters'][0]['invoice_id'] == 9712, "Session 2 has 1 defaulter (invoice 9712)");
    echo "[PASS] Report 5: Defaulters respects session switching.\n";

    // -------------------------------------------------------------
    // TEST 6: Concessions & Freeship session scoping
    // -------------------------------------------------------------
    $concSess1 = FeeReportService::getConcessionReport($conn, $instId, $sess1, []);
    test_assert($concSess1['total_students'] === 1, "Session 1 should have 1 concession student (discount 500)");

    $concSess2 = FeeReportService::getConcessionReport($conn, $instId, $sess2, []);
    test_assert($concSess2['total_students'] === 0, "Session 2 should have 0 concession students");
    echo "[PASS] Report 6: Concessions & Freeship respects session switching.\n";

    // -------------------------------------------------------------
    // TEST 7: Exam Clearance session scoping
    // -------------------------------------------------------------
    $examSvc = new ExamPolicyService($conn, $instId);
    $clearSess1 = $examSvc->getAdmitCardClearanceReport($sess1, []);
    test_assert(count($clearSess1['rows']) === 1 && $clearSess1['rows'][0]['student_id'] == 9701, "Exam Clearance Session 1 should evaluate Student 9701");

    $clearSess2 = $examSvc->getAdmitCardClearanceReport($sess2, []);
    test_assert(count($clearSess2['rows']) === 1 && $clearSess2['rows'][0]['student_id'] == 9702, "Exam Clearance Session 2 should evaluate Student 9702");
    echo "[PASS] Report 7: Exam Clearance respects session switching.\n";

    // -------------------------------------------------------------
    // TEST 8: All-Time sentinel (-1) resolves to all sessions without error
    // -------------------------------------------------------------
    $_SESSION['override_session_id'][$instId] = ALL_TIME_SENTINEL;
    $effSess = getEffectiveSessionId($conn, $instId);
    test_assert(is_all_time_view($effSess), "Effective session should be all-time");

    // In fee_reports.php:
    $raw_session_id = $effSess;
    $active_session_id = ($raw_session_id !== null && (int)$raw_session_id > 0) ? (int)$raw_session_id : null;
    test_assert($active_session_id === null, "active_session_id for all-time should resolve to null");

    $allTimePay = FeeReportService::getPaymentReport($conn, $instId, $active_session_id, 'all');
    test_assert(count($allTimePay['payments']) === 3, "All-time payment report should include student and admission form payments across sessions");
    test_assert(count($allTimePay['defaulters']) === 1, "All-time payment report should include defaulter across all sessions");
    echo "[PASS] All-Time sentinel (-1) cleanly returns aggregate data across sessions.\n";

    // -------------------------------------------------------------
    // TEST 9: Explicit session_id parameter resolution logic
    // -------------------------------------------------------------
    $resolveSession = function(?string $requested, ?int $rawDefault) use ($conn, $instId) {
        $academic_sessions = [];
        $sess_stmt = $conn->prepare("SELECT id, name, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY start_date DESC, id DESC");
        $sess_stmt->bind_param("i", $instId);
        $sess_stmt->execute();
        $s_res = $sess_stmt->get_result();
        while ($s_row = $s_res->fetch_assoc()) {
            $academic_sessions[] = [
                'id' => (int)$s_row['id'],
                'name' => !empty($s_row['name']) ? $s_row['name'] : (!empty($s_row['session_name']) ? $s_row['session_name'] : 'Session #' . $s_row['id']),
                'is_active' => (int)($s_row['is_active'] ?? 0),
            ];
        }
        $sess_stmt->close();

        if ($requested !== null && trim((string)$requested) !== '') {
            $req_val = trim((string)$requested);
            if ($req_val === 'all' || $req_val === '-1') {
                return [null, 'All Sessions', 'all'];
            }
            $req_id = (int)$req_val;
            foreach ($academic_sessions as $as) {
                if ($as['id'] === $req_id) {
                    return [$as['id'], $as['name'], (string)$as['id']];
                }
            }
            return [$req_id > 0 ? $req_id : null, $req_id > 0 ? ('Session #' . $req_id) : 'All Sessions', $req_id > 0 ? (string)$req_id : 'all'];
        }

        $active_session_id = ($rawDefault !== null && (int)$rawDefault > 0) ? (int)$rawDefault : null;
        $active_session_name = 'All Sessions';
        foreach ($academic_sessions as $as) {
            if ($as['id'] === $active_session_id) {
                $active_session_name = $as['name'];
                break;
            }
        }
        return [$active_session_id, $active_session_name, $active_session_id !== null ? (string)$active_session_id : 'all'];
    };

    [$actId, $actName, $selVal] = $resolveSession((string)$sess2, $sess1);
    test_assert($actId === $sess2, "Explicit session 2 should override default session 1, got " . var_export($actId, true));
    test_assert($actName === '2026-2027', "Session name should be '2026-2027', got $actName");
    test_assert($selVal === (string)$sess2, "Selected value should be '$sess2', got $selVal");

    [$allId, $allName, $allVal] = $resolveSession('all', $sess1);
    test_assert($allId === null, "Explicit 'all' should resolve to null active_session_id");
    test_assert($allName === 'All Sessions', "Session name should be 'All Sessions', got $allName");
    test_assert($allVal === 'all', "Selected value should be 'all'");

    [$defId, $defName, $defVal] = $resolveSession(null, $sess1);
    test_assert($defId === $sess1, "Omitted session_id should fall back to default session 1");
    test_assert($defName === '2025-2026', "Default session name should be '2025-2026'");
    echo "[PASS] Explicit session_id resolution (specific session, 'all', and sidebar fallback) verified.\n";

    // -------------------------------------------------------------
    // TEST 10: Daily Cash query with selected session + collection date combined
    // -------------------------------------------------------------
    // Seed a payment for Session 2 on today's date
    $conn->query("INSERT INTO fee_payments (id, institution_id, session_id, invoice_id, student_id, amount, payment_method, payment_date, status) VALUES
        (9723, $instId, $sess2, 9712, 9702, 1500.00, 'cash', '$today', 'captured')");

    // Query Daily Cash for Session 1 on today
    $dailyCombSess1 = FeeReportService::getDailyCashCollectionReport($conn, $instId, $sess1, ['date' => $today]);
    test_assert($dailyCombSess1['total_collected'] == 5000.00, "Daily Cash Session 1 on $today should be 5000, got " . $dailyCombSess1['total_collected']);
    test_assert($dailyCombSess1['transaction_count'] === 2, "Daily Cash Session 1 on $today should have 2 transactions");

    // Query Daily Cash for Session 2 on today
    $dailyCombSess2 = FeeReportService::getDailyCashCollectionReport($conn, $instId, $sess2, ['date' => $today]);
    test_assert($dailyCombSess2['total_collected'] == 1500.00, "Daily Cash Session 2 on $today should be 1500, got " . $dailyCombSess2['total_collected']);
    test_assert($dailyCombSess2['transaction_count'] === 1, "Daily Cash Session 2 on $today should have 1 transaction");

    // Query Daily Cash for All Sessions (null) on today
    $dailyCombAll = FeeReportService::getDailyCashCollectionReport($conn, $instId, null, ['date' => $today]);
    test_assert($dailyCombAll['total_collected'] == 6500.00, "Daily Cash All Sessions on $today should be 6500 (5000 + 1500), got " . $dailyCombAll['total_collected']);
    test_assert($dailyCombAll['transaction_count'] === 3, "Daily Cash All Sessions on $today should have 3 transactions");
    echo "[PASS] Daily Cash query strictly respects selected session + selected collection date combined.\n";

    echo "\n>>> SUCCESS: ALL TESTS PASSED FOR SESSION SWITCHING BEHAVIOR <<<\n";

} finally {
    // Teardown test data
    $cleanup();
    unset($_SESSION['override_session_id'][$instId]);
    echo "[PASS] Test cleanup completed.\n";
}
