<?php
/**
 * ScholarAIMS - Active Bank Reconciliation Report & Safety Test Suite
 * Validates:
 * 1. Bank Reconciliation is active in getPaymentReport and reports tenant-scoped staged rows
 * 2. Bank scroll service actions expose the active staged workflow
 * 3. Normal invoice creation, fee payment (bank_transfer), and defaulter reporting remain 100% operational
 * 4. Multi-tenant boundary isolation is strictly preserved across finance reports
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

echo "=== Running ScholarAIMS Active Bank Reconciliation Report & Safety Test Suite ===\n";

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

        $classStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '1st Year', 1, 1, 1)");
        if (!$classStmt) {
            throw new RuntimeException("Prepare academic class failed: " . $conn->error);
        }
        $classStmt->bind_param('i', $tId);
        if (!$classStmt->execute()) {
            throw new RuntimeException("Insert academic class failed: " . $classStmt->error);
        }
        $classStmt->close();
    }

    $t1Id = $institutionIds[1];
    $t2Id = $institutionIds[2];
    $s1Id = $sessionIds[1];
    $s2Id = $sessionIds[2];

    // 2. Setup Student in Tenant 1
    $studStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, status) VALUES (?, ?, 'R-101', 'Recon Student 1', '1st Year', 'A', 'active')");
    if (!$studStmt) {
        throw new RuntimeException("Prepare student failed: " . $conn->error);
    }
    $studStmt->bind_param('ii', $t1Id, $s1Id);
    if (!$studStmt->execute()) {
        throw new RuntimeException("Insert student failed: " . $studStmt->error);
    }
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

    // Normal captured payment for Inv 1 (5000.00) via bank_transfer
    $pStmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, status, created_at) VALUES (?, ?, ?, ?, 5000.00, 'bank_transfer', ?, '2026-09-02', 'captured', '2026-09-07 10:05:00')");
    $pTxRef = "TXN_{$prefix}1";
    $pStmt->bind_param('iiiis', $t1Id, $s1Id, $inv1Id, $stud1Id, $pTxRef);
    $pStmt->execute();
    $pay1Id = (int)$conn->insert_id;
    $paymentIds[] = $pay1Id;
    $pStmt->close();

    // Update invoice 1 status
    $conn->query("UPDATE fee_invoices SET paid_amount = 5000.00, status = 'paid' WHERE id = {$inv1Id}");

    $sourceHash = hash('sha256', "{$prefix}REPORT_BATCH");
    $batchStmt = $conn->prepare("INSERT INTO fee_bank_scroll_batches
        (institution_id, uploaded_by, original_filename, source_sha256, bank_name, statement_date, status, total_rows, matched_rows, posted_rows)
        VALUES (?, 0, 'DEV_TEST_report.csv', ?, 'DEV_TEST_BANK', '2026-09-02', 'posted', 1, 1, 1)");
    $batchStmt->bind_param('is', $t1Id, $sourceHash);
    $batchStmt->execute();
    $batchId = (int)$conn->insert_id;
    $batchIds[] = $batchId;
    $batchStmt->close();
    $rowStmt = $conn->prepare("INSERT INTO fee_bank_scroll_rows
        (institution_id, batch_id, `row_number`, reference_no, paid_amount, paid_date, matched_invoice_id, match_status, posted_payment_id)
        VALUES (?, ?, 1, ?, 5000.00, '2026-09-02', ?, 'posted', ?)");
    $rowStmt->bind_param('iisii', $t1Id, $batchId, $cons1, $inv1Id, $pay1Id);
    $rowStmt->execute();
    $rowStmt->close();

    // -------------------------------------------------------------
    // RUN TESTS
    // -------------------------------------------------------------

    // Test 1: getPaymentReport returns the active bank reconciliation rows
    echo "\n--- Test 1: Active Bank Reconciliation In Payment Report ---\n";
    $reportT1 = FeeService::getPaymentReport($conn, $t1Id, $s1Id, 'custom', '2026-09-01', '2026-09-30');
    $recon1 = $reportT1['bank_reconciliation'] ?? null;

    recon_test_assert($recon1 !== null, "bank_reconciliation key missing from getPaymentReport response");
    recon_test_assert(($recon1['is_retired'] ?? true) === false, "Bank reconciliation must be reported as active");
    recon_test_assert(is_array($recon1['rows']) && count($recon1['rows']) === 1, "Active report should return its tenant row");
    recon_test_assert($recon1['total_rows'] === 1, "Expected total_rows to be 1");
    recon_test_assert($recon1['total_batches'] === 1, "Expected total_batches to be 1");
    recon_test_assert((float)$recon1['total_bank_amount'] === 5000.0, "Expected total_bank_amount to be 5000.0");
    recon_test_assert((float)$recon1['total_posted_amount'] === 5000.0, "Expected total_posted_amount to be 5000.0");
    recon_test_assert((float)$recon1['difference_amount'] === 0.0, "Expected difference_amount to be 0.0");
    recordPass("getPaymentReport returns the active tenant-scoped reconciliation row and totals");

    // Test 2: Standard collection reporting and defaulter tracking remain 100% functional
    echo "\n--- Test 2: Core Payment Reporting Preserved ---\n";
    recon_test_assert(abs((float)$reportT1['total_collected'] - 5000.00) < 0.01, "Expected total_collected to be 5000.00, got {$reportT1['total_collected']}");
    recon_test_assert(count($reportT1['payments']) === 1, "Expected exactly 1 payment record");
    recon_test_assert($reportT1['payments'][0]['payment_method'] === 'bank_transfer', "Expected payment method bank_transfer");
    recon_test_assert(count($reportT1['defaulters']) >= 1, "Unpaid invoice 2 should appear in defaulters");
    recordPass("Core fee payment reporting, collections (5000.00), and defaulter calculations function perfectly");

    // Test 3: Multi-tenant isolation verified on fee reports
    echo "\n--- Test 3: Multi-Tenant Report Isolation ---\n";
    $reportT2 = FeeService::getPaymentReport($conn, $t2Id, $s2Id, 'custom', '2026-09-01', '2026-09-30');
    recon_test_assert((float)$reportT2['total_collected'] === 0.0, "Tenant 2 should have 0.00 collection");
    recon_test_assert(count($reportT2['payments']) === 0, "Tenant 2 should have 0 payments");
    recordPass("Tenant 2 payment report is strictly isolated and receives 0 data from Tenant 1");

    // Test 4: Active bank scroll service layer exposes the staged batch
    echo "\n--- Test 4: Active Service Layer Methods ---\n";
    $feeServiceT1 = new FeeService($conn, $t1Id);

    $dummyFile = [
        'name'     => 'test.csv',
        'type'     => 'text/csv',
        'tmp_name' => __FILE__,
        'error'    => UPLOAD_ERR_OK,
        'size'     => 100
    ];
    $batchesRes = $feeServiceT1->getBankScrollBatches();
    recon_test_assert($batchesRes['total'] === 1, "getBankScrollBatches should report the active batch");

    $batchDetails = $feeServiceT1->getBankScrollBatchDetails($batchId);
    recon_test_assert((int)($batchDetails['id'] ?? 0) === $batchId, "getBankScrollBatchDetails should return the tenant batch");

    $batchRows = $feeServiceT1->getBankScrollBatchRows($batchId);
    recon_test_assert(count($batchRows) === 1 && ($batchRows[0]['match_status'] ?? '') === 'posted', "getBankScrollBatchRows should return the posted row");

    $exportRes = $feeServiceT1->exportBankScrollExceptions($batchId);
    recon_test_assert(is_string($exportRes) && str_contains($exportRes, 'Row Number'), "exportBankScrollExceptions should return a CSV export");
    recordPass("Bank scroll service methods expose the active tenant-scoped batch, rows, and export");

    // Test 5: full aggregates remain correct when detail rows are truncated and suspense is resolved.
    echo "\n--- Test 5: Complete Aggregates And Resolved Dispositions ---\n";
    $largeHash = hash('sha256', "{$prefix}LARGE_REPORT_BATCH");
    $largeBatch = $conn->prepare("INSERT INTO fee_bank_scroll_batches
        (institution_id,uploaded_by,original_filename,source_sha256,bank_name,statement_date,status,total_rows)
        VALUES (?,0,'DEV_TEST_large_report.csv',?,'DEV_TEST_BANK','2026-09-03','reviewed',1001)");
    $largeBatch->bind_param('is', $t1Id, $largeHash);
    $largeBatch->execute();
    $largeBatchId = (int)$conn->insert_id;
    $batchIds[] = $largeBatchId;
    $largeBatch->close();

    $duplicateRow = $conn->prepare("INSERT INTO fee_bank_scroll_rows
        (institution_id,batch_id,`row_number`,reference_no,paid_amount,paid_date,match_status,exception_reason)
        VALUES (?,?,?,?,1.00,'2026-09-03','duplicate','DEV_TEST duplicate detail row')");
    for ($rowNo = 1; $rowNo <= 1000; $rowNo++) {
        $reference = "{$prefix}DUP_{$rowNo}";
        $duplicateRow->bind_param('iiis', $t1Id, $largeBatchId, $rowNo, $reference);
        if (!$duplicateRow->execute()) throw new RuntimeException('Unable to create large-report detail fixture.');
    }
    $duplicateRow->close();

    $resolvedReference = "{$prefix}CREDITED";
    $resolvedRow = $conn->prepare("INSERT INTO fee_bank_scroll_rows
        (institution_id,batch_id,`row_number`,reference_no,paid_amount,paid_date,match_status,exception_reason)
        VALUES (?,?,1001,?,200.00,'2026-09-03','resolved','Resolved as student credit')");
    $resolvedRow->bind_param('iis', $t1Id, $largeBatchId, $resolvedReference);
    $resolvedRow->execute();
    $resolvedRowId = (int)$conn->insert_id;
    $resolvedRow->close();
    $resolvedSuspense = $conn->prepare("INSERT INTO fee_payment_suspense
        (institution_id,bank_scroll_row_id,external_reference,amount,original_paid_date,status,resolution_type,created_by,resolved_by,resolved_at)
        VALUES (?,?,?,200.00,'2026-09-03','credited','student_credit',0,0,NOW())");
    $resolvedSuspense->bind_param('iis', $t1Id, $resolvedRowId, $resolvedReference);
    $resolvedSuspense->execute();
    $resolvedSuspense->close();

    $largeReport = FeeReportService::getBankReconciliationReport($conn, $t1Id, '2026-09-01', '2026-09-30');
    recon_test_assert($largeReport['total_rows'] === 1002 && count($largeReport['rows']) === 1000 && $largeReport['is_truncated'] === true, 'Full totals must not inherit the 1,000-row detail limit');
    recon_test_assert($largeReport['total_batches'] === 2 && $largeReport['credited_rows'] === 1 && $largeReport['total_credited_amount'] === 200.0, 'Resolved student credit must have an explicit aggregate disposition');
    recon_test_assert($largeReport['total_bank_amount'] === 5200.0 && $largeReport['difference_amount'] === 0.0, 'Duplicate rows must not inflate economic bank totals or the unresolved difference');
    $resolvedDetail = array_values(array_filter($largeReport['rows'], static fn(array $row): bool => (int)$row['id'] === $resolvedRowId))[0] ?? [];
    recon_test_assert(($resolvedDetail['posting_status'] ?? '') === 'credited', 'Resolved student credit must not be labelled pending');
    recordPass('Complete aggregates, detail truncation, duplicate exclusion, and resolved dispositions are reported accurately');

} catch (Throwable $e) {
    recordFail("Unexpected exception in Bank Reconciliation test suite", $e->getMessage() . "\n" . $e->getTraceAsString());
} finally {
    // Teardown test data
    foreach ($institutionIds as $tId) {
        if ($tId > 0) {
            $conn->query("DELETE FROM fee_bank_scroll_rows WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_bank_scroll_batches WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_payments WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM students WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM academic_classes WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM institutions WHERE id = {$tId}");
        }
    }
}

echo "\n=== Active Bank Reconciliation Test Results: {$passCount} Passed, {$failCount} Failed ===\n";
exit($exitCode);
