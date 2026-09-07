<?php
/**
 * ScholarAIMS - Phase 2 Bank Reconciliation & Bank Scroll Reporting Test Suite
 * Validates:
 * 1. Bank totals are strictly institution-scoped (Multi-tenant isolation)
 * 2. Date filters use statement/payment date, not upload timestamp
 * 3. Matched/posted/partial/duplicate/unmatched counts reconcile with rows
 * 4. Posted amount matches captured bank_transfer fee_payments where applicable
 * 5. Unmatched rows remain visible without invoice joins
 * 6. Financial difference / unreconciled balance calculates accurately
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';

function recon_test_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: " . $message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$prefix = "DEV_TEST_BR_{$suffix}_";
$institutionIds = [];
$sessionIds = [];
$studentIds = [];
$invoiceIds = [];
$paymentIds = [];
$batchIds = [];
$rowIds = [];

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

echo "=== Running ScholarAIMS Bank Reconciliation Phase 2 Test Suite ===\n";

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

        // Session
        $sessName = "{$prefix}Session_{$tIndex}";
        $sStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
        if (!$sStmt) {
            throw new RuntimeException("Prepare session failed: " . $conn->error);
        }
        $sStmt->bind_param('iss', $tId, $sessName, $sessName);
        $sStmt->execute();
        $sId = (int)$sStmt->insert_id;
        $sStmt->close();
        $sessionIds[$tIndex] = $sId;

        // Update active_session_id
        $upd = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
        $upd->bind_param('ii', $sId, $tId);
        $upd->execute();
        $upd->close();
    }

    $t1Id = $institutionIds[1];
    $t2Id = $institutionIds[2];
    $s1Id = $sessionIds[1];
    $s2Id = $sessionIds[2];

    // 2. Setup Student in Tenant 1
    $studStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, 'R-101', 'Recon Student 1', 'Class 10', 'A', 'active')");
    if (!$studStmt) {
        throw new RuntimeException("Prepare student failed: " . $conn->error);
    }
    $studStmt->bind_param('ii', $t1Id, $s1Id);
    $studStmt->execute();
    $stud1Id = (int)$studStmt->insert_id;
    $studentIds[] = $stud1Id;
    $studStmt->close();

    // Invoices in Tenant 1
    $cons1 = "{$prefix}CONS_1";
    $cons2 = "{$prefix}CONS_2";

    // Inv 1: 5000.00
    $invStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, consumer_number, created_at) VALUES (?, ?, ?, 'Tuition Fee', '2026-08-25', 5000.00, 0.00, 'unpaid', ?, '2026-08-25 10:00:00')");
    $invStmt->bind_param('iiis', $t1Id, $s1Id, $stud1Id, $cons1);
    $invStmt->execute();
    $inv1Id = (int)$conn->insert_id;
    $invoiceIds[] = $inv1Id;
    $invStmt->close();

    // Inv 2: 3000.00
    $invStmt2 = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, consumer_number, created_at) VALUES (?, ?, ?, 'Lab Fee', '2026-08-25', 3000.00, 0.00, 'unpaid', ?, '2026-08-25 10:00:00')");
    $invStmt2->bind_param('iiis', $t1Id, $s1Id, $stud1Id, $cons2);
    $invStmt2->execute();
    $inv2Id = (int)$conn->insert_id;
    $invoiceIds[] = $inv2Id;
    $invStmt2->close();

    // 3. Setup Batches and Rows in Tenant 1
    // Batch 1 (September): statement_date = '2026-09-02'
    $b1Stmt = $conn->prepare("INSERT INTO fee_bank_scroll_batches (institution_id, uploaded_by, original_filename, bank_name, statement_date, status, total_rows, matched_rows, exception_rows, posted_rows, created_at) VALUES (?, 1, 'sept_scroll.csv', 'Bank Alfalah', '2026-09-02', 'reviewed', 6, 2, 3, 1, '2026-09-07 10:00:00')");
    $b1Stmt->bind_param('i', $t1Id);
    $b1Stmt->execute();
    $batch1Id = (int)$conn->insert_id;
    $batchIds[] = $batch1Id;
    $b1Stmt->close();

    // Batch 2 (August - Out of September range): statement_date = '2026-08-15'
    $b2Stmt = $conn->prepare("INSERT INTO fee_bank_scroll_batches (institution_id, uploaded_by, original_filename, bank_name, statement_date, status, total_rows, matched_rows, exception_rows, posted_rows, created_at) VALUES (?, 1, 'august_scroll.csv', 'Bank Alfalah', '2026-08-15', 'reviewed', 1, 1, 0, 0, '2026-09-07 10:00:00')");
    $b2Stmt->bind_param('i', $t1Id);
    $b2Stmt->execute();
    $batch2Id = (int)$conn->insert_id;
    $batchIds[] = $batch2Id;
    $b2Stmt->close();

    // Rows for Batch 1 (September):
    // Row 1: Matched & Posted (5000.00)
    $rStmt = $conn->prepare("INSERT INTO fee_bank_scroll_rows (institution_id, batch_id, row_number, reference_no, paid_amount, paid_date, matched_invoice_id, match_status, created_at) VALUES (?, ?, 1, ?, 5000.00, '2026-09-02', ?, 'posted', '2026-09-07 10:00:00')");
    $rStmt->bind_param('iisi', $t1Id, $batch1Id, $cons1, $inv1Id);
    $rStmt->execute();
    $row1Id = (int)$conn->insert_id;
    $rowIds[] = $row1Id;
    $rStmt->close();

    // Create fee_payments record for Row 1
    $pStmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, status, created_at) VALUES (?, ?, ?, ?, 5000.00, 'bank_transfer', ?, '2026-09-02', 'captured', '2026-09-07 10:05:00')");
    $pTxRef = "TXN_{$prefix}1";
    $pStmt->bind_param('iiiis', $t1Id, $s1Id, $inv1Id, $stud1Id, $pTxRef);
    $pStmt->execute();
    $pay1Id = (int)$conn->insert_id;
    $paymentIds[] = $pay1Id;
    $pStmt->close();

    // Link posted_payment_id to Row 1
    $conn->query("UPDATE fee_bank_scroll_rows SET posted_payment_id = {$pay1Id} WHERE id = {$row1Id}");
    // Update invoice 1 status
    $conn->query("UPDATE fee_invoices SET paid_amount = 5000.00, status = 'paid' WHERE id = {$inv1Id}");

    // Row 2: Partial payment (1500.00 on 3000.00 invoice)
    $rStmt2 = $conn->prepare("INSERT INTO fee_bank_scroll_rows (institution_id, batch_id, row_number, reference_no, paid_amount, paid_date, matched_invoice_id, match_status, exception_reason, created_at) VALUES (?, ?, 2, ?, 1500.00, '2026-09-02', ?, 'partial', 'Partial payment: Remaining balance will be 1500.00', '2026-09-07 10:00:00')");
    $rStmt2->bind_param('iisi', $t1Id, $batch1Id, $cons2, $inv2Id);
    $rStmt2->execute();
    $row2Id = (int)$conn->insert_id;
    $rowIds[] = $row2Id;
    $rStmt2->close();

    // Row 3: Unmatched reference (800.00, no invoice match)
    $unmatchedRef = "{$prefix}UNKNOWN_REF_999";
    $rStmt3 = $conn->prepare("INSERT INTO fee_bank_scroll_rows (institution_id, batch_id, row_number, reference_no, paid_amount, paid_date, matched_invoice_id, match_status, exception_reason, created_at) VALUES (?, ?, 3, ?, 800.00, '2026-09-02', NULL, 'unmatched', 'No matching invoice found', '2026-09-07 10:00:00')");
    $rStmt3->bind_param('iis', $t1Id, $batch1Id, $unmatchedRef);
    $rStmt3->execute();
    $row3Id = (int)$conn->insert_id;
    $rowIds[] = $row3Id;
    $rStmt3->close();

    // Row 4: Invalid amount (0.00)
    $invalidRef = "{$prefix}INVALID_REF";
    $rStmt4 = $conn->prepare("INSERT INTO fee_bank_scroll_rows (institution_id, batch_id, row_number, reference_no, paid_amount, paid_date, matched_invoice_id, match_status, exception_reason, created_at) VALUES (?, ?, 4, ?, 0.00, '2026-09-02', NULL, 'invalid', 'Invalid or non-positive amount: 0.00', '2026-09-07 10:00:00')");
    $rStmt4->bind_param('iis', $t1Id, $batch1Id, $invalidRef);
    $rStmt4->execute();
    $row4Id = (int)$conn->insert_id;
    $rowIds[] = $row4Id;
    $rStmt4->close();

    // Row 5: Duplicate reference (500.00)
    $dupRef = "{$prefix}DUP_REF";
    $rStmt5 = $conn->prepare("INSERT INTO fee_bank_scroll_rows (institution_id, batch_id, row_number, reference_no, paid_amount, paid_date, matched_invoice_id, match_status, exception_reason, created_at) VALUES (?, ?, 5, ?, 500.00, '2026-09-02', NULL, 'duplicate', 'Duplicate bank reference', '2026-09-07 10:00:00')");
    $rStmt5->bind_param('iis', $t1Id, $batch1Id, $dupRef);
    $rStmt5->execute();
    $row5Id = (int)$conn->insert_id;
    $rowIds[] = $row5Id;
    $rStmt5->close();

    // Row 6: Marked posted but linked payment is voided, so it must remain unreconciled in the report
    $voidRef = "{$prefix}VOIDED_POST";
    $rStmtVoid = $conn->prepare("INSERT INTO fee_bank_scroll_rows (institution_id, batch_id, row_number, reference_no, paid_amount, paid_date, matched_invoice_id, match_status, exception_reason, created_at) VALUES (?, ?, 6, ?, 700.00, '2026-09-02', ?, 'posted', NULL, '2026-09-07 10:00:00')");
    $rStmtVoid->bind_param('iisi', $t1Id, $batch1Id, $voidRef, $inv2Id);
    $rStmtVoid->execute();
    $rowVoidId = (int)$conn->insert_id;
    $rowIds[] = $rowVoidId;
    $rStmtVoid->close();

    $pVoidStmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, status, created_at) VALUES (?, ?, ?, ?, 700.00, 'bank_transfer', ?, '2026-09-02', 'voided', '2026-09-07 10:06:00')");
    $pVoidRef = "TXN_{$prefix}VOID";
    $pVoidStmt->bind_param('iiiis', $t1Id, $s1Id, $inv2Id, $stud1Id, $pVoidRef);
    $pVoidStmt->execute();
    $payVoidId = (int)$conn->insert_id;
    $paymentIds[] = $payVoidId;
    $pVoidStmt->close();
    $conn->query("UPDATE fee_bank_scroll_rows SET posted_payment_id = {$payVoidId} WHERE id = {$rowVoidId}");

    // Row 7 in Batch 2 (August 15): 1000.00
    $rStmt6 = $conn->prepare("INSERT INTO fee_bank_scroll_rows (institution_id, batch_id, row_number, reference_no, paid_amount, paid_date, matched_invoice_id, match_status, created_at) VALUES (?, ?, 1, ?, 1000.00, '2026-08-15', ?, 'matched', '2026-09-07 10:00:00')");
    $rStmt6->bind_param('iisi', $t1Id, $batch2Id, $cons1, $inv1Id);
    $rStmt6->execute();
    $row6Id = (int)$conn->insert_id;
    $rowIds[] = $row6Id;
    $rStmt6->close();

    // Setup Tenant 2 Foreign Batch & Row (99999.00 on 2026-09-02)
    $bT2Stmt = $conn->prepare("INSERT INTO fee_bank_scroll_batches (institution_id, uploaded_by, original_filename, bank_name, statement_date, status, total_rows, matched_rows, exception_rows, posted_rows, created_at) VALUES (?, 1, 'tenant2_scroll.csv', 'Foreign Bank', '2026-09-02', 'reviewed', 1, 1, 0, 0, '2026-09-07 10:00:00')");
    $bT2Stmt->bind_param('i', $t2Id);
    $bT2Stmt->execute();
    $batchT2Id = (int)$conn->insert_id;
    $batchIds[] = $batchT2Id;
    $bT2Stmt->close();

    $rT2Stmt = $conn->prepare("INSERT INTO fee_bank_scroll_rows (institution_id, batch_id, row_number, reference_no, paid_amount, paid_date, matched_invoice_id, match_status, created_at) VALUES (?, ?, 1, 'T2_FOREIGN_REF', 99999.00, '2026-09-02', NULL, 'unmatched', '2026-09-07 10:00:00')");
    $rT2Stmt->bind_param('ii', $t2Id, $batchT2Id);
    $rT2Stmt->execute();
    $rowT2Id = (int)$conn->insert_id;
    $rowIds[] = $rowT2Id;
    $rT2Stmt->close();

    // -------------------------------------------------------------
    // RUN TESTS
    // -------------------------------------------------------------

    // Query Tenant 1 for September 2026
    $reportT1 = FeeService::getPaymentReport($conn, $t1Id, $s1Id, 'custom', '2026-09-01', '2026-09-30');
    $recon1 = $reportT1['bank_reconciliation'] ?? null;

    recon_test_assert($recon1 !== null, "bank_reconciliation key missing from getPaymentReport response");

    // Test 1: Multi-tenant isolation
    echo "\n--- Test 1: Multi-Tenant Isolation ---\n";
    $hasForeignRows = false;
    foreach ($recon1['rows'] as $r) {
        if ($r['reference_no'] === 'T2_FOREIGN_REF' || (int)$r['batch_id'] === $batchT2Id) {
            $hasForeignRows = true;
        }
    }
    recon_test_assert(!$hasForeignRows, "Tenant 2 bank scroll rows leaked into Tenant 1 report");
    recordPass("Tenant 1 report strictly isolates data and excludes Tenant 2 batch/rows");

    // Test 2: Date filters use statement/payment date, not upload timestamp
    echo "\n--- Test 2: Date Filter Uses Statement / Payment Date ---\n";
    $hasAugustRow = false;
    foreach ($recon1['rows'] as $r) {
        if ($r['statement_date'] === '2026-08-15' || (int)$r['batch_id'] === $batch2Id) {
            $hasAugustRow = true;
        }
    }
    recon_test_assert(!$hasAugustRow, "August 15 row was included in September date filter based on upload timestamp");
    recordPass("Date filtering strictly respects statement/payment date (August row excluded from September report)");

    // Test 3: Reconcile matched, posted, partial, duplicate, unmatched counts
    echo "\n--- Test 3: Status Counts Reconcile with Rows ---\n";
    recon_test_assert($recon1['total_rows'] === 6, "Expected 6 rows for September batch, got {$recon1['total_rows']}");
    recon_test_assert($recon1['total_batches'] === 1, "Expected 1 active batch in September, got {$recon1['total_batches']}");
    recon_test_assert($recon1['posted_rows'] === 1, "Expected 1 posted row, got {$recon1['posted_rows']}");
    recon_test_assert($recon1['partial_rows'] === 1, "Expected 1 partial row, got {$recon1['partial_rows']}");
    recon_test_assert($recon1['unmatched_rows'] === 1, "Expected 1 unmatched row, got {$recon1['unmatched_rows']}");
    recon_test_assert($recon1['duplicate_rows'] === 1, "Expected 1 duplicate row, got {$recon1['duplicate_rows']}");
    recon_test_assert($recon1['invalid_rows'] === 1, "Expected 1 invalid row, got {$recon1['invalid_rows']}");
    recon_test_assert($recon1['exception_rows'] === 3, "Expected 3 exception rows (unmatched + invalid + duplicate), got {$recon1['exception_rows']}");
    recordPass("All status counts (posted=1, partial=1, unmatched=1, duplicate=1, invalid=1, exceptions=3) reconcile with rows");

    // Test 4: Financial totals and difference reconciliation
    echo "\n--- Test 4: Financial Totals & Unreconciled Difference ---\n";
    // Total bank = 5000 + 1500 + 800 + 0 + 500 + 700 = 8500.00
    recon_test_assert(abs($recon1['total_bank_amount'] - 8500.00) < 0.01, "Expected total bank amount 8500.00, got {$recon1['total_bank_amount']}");
    // Posted amount = 5000.00 (from Row 1 fee_payments record)
    recon_test_assert(abs($recon1['total_posted_amount'] - 5000.00) < 0.01, "Expected total posted amount 5000.00, got {$recon1['total_posted_amount']}");
    // Difference = 8500.00 - 5000.00 = 3500.00
    recon_test_assert(abs($recon1['difference_amount'] - 3500.00) < 0.01, "Expected difference 3500.00, got {$recon1['difference_amount']}");
    recordPass("Total bank amount (8500.00), posted amount (5000.00), and difference (3500.00) match exact cent precision");

    $voidedRow = null;
    foreach ($recon1['rows'] as $r) {
        if ($r['reference_no'] === $voidRef) {
            $voidedRow = $r;
            break;
        }
    }
    recon_test_assert($voidedRow !== null, "Voided linked payment row missing from reconciliation report");
    recon_test_assert(abs((float)$voidedRow['posted_amount']) < 0.01, "Voided linked payment was incorrectly counted as posted amount");
    recon_test_assert($voidedRow['posting_status'] !== 'posted', "Voided linked payment row was incorrectly marked as posted");
    recordPass("Rows linked to voided/non-captured payments remain unreconciled and do not inflate posted amount");

    // Test 5: Unmatched rows remain visible without invoice joins
    echo "\n--- Test 5: Unmatched Rows Inclusivity ---\n";
    $foundUnmatched = false;
    foreach ($recon1['rows'] as $r) {
        if ($r['reference_no'] === $unmatchedRef) {
            $foundUnmatched = true;
            recon_test_assert($r['matched_invoice_id'] === null, "Unmatched row has unexpected matched_invoice_id");
            recon_test_assert($r['match_status'] === 'unmatched', "Unmatched row status is not 'unmatched'");
            recon_test_assert(abs((float)$r['paid_amount'] - 800.00) < 0.01, "Unmatched row amount is not 800.00");
        }
    }
    recon_test_assert($foundUnmatched, "Unmatched row {$unmatchedRef} was omitted from report rows");
    recordPass("Unmatched row {$unmatchedRef} remains fully visible without an invoice or student match");

    // Test 6: Existing Phase 1 totals remain intact
    echo "\n--- Test 6: Phase 1 Totals Preservation ---\n";
    recon_test_assert(abs($reportT1['total_collected'] - 5000.00) < 0.01, "Phase 1 total_collected changed unexpectedly: got {$reportT1['total_collected']}");
    recon_test_assert(count($reportT1['payments']) === 1, "Phase 1 payments count changed: got " . count($reportT1['payments']));
    recon_test_assert(count($reportT1['defaulters']) >= 1, "Phase 1 defaulters list missing");
    recordPass("Phase 1 KPI totals (Total Collected: 5000.00, Payments: 1, Defaulters: >=1) strictly preserved");

} catch (Throwable $e) {
    recordFail("Unexpected exception in Bank Reconciliation test suite", $e->getMessage() . "\n" . $e->getTraceAsString());
} finally {
    // Teardown test data
    if (!empty($rowIds)) {
        $in = implode(',', array_map('intval', $rowIds));
        $conn->query("DELETE FROM fee_bank_scroll_rows WHERE id IN ({$in})");
    }
    if (!empty($batchIds)) {
        $in = implode(',', array_map('intval', $batchIds));
        $conn->query("DELETE FROM fee_bank_scroll_batches WHERE id IN ({$in})");
    }
    if (!empty($paymentIds)) {
        $in = implode(',', array_map('intval', $paymentIds));
        $conn->query("DELETE FROM fee_payments WHERE id IN ({$in})");
    }
    if (!empty($invoiceIds)) {
        $in = implode(',', array_map('intval', $invoiceIds));
        $conn->query("DELETE FROM fee_invoices WHERE id IN ({$in})");
    }
    if (!empty($studentIds)) {
        $in = implode(',', array_map('intval', $studentIds));
        $conn->query("DELETE FROM students WHERE id IN ({$in})");
    }
    if (!empty($institutionIds)) {
        $in = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ({$in})");
        $conn->query("DELETE FROM institutions WHERE id IN ({$in})");
    }
}

echo "\n=======================================================\n";
echo "Test Results: {$passCount} Passed, {$failCount} Failed\n";
echo "=======================================================\n";

exit($exitCode);
