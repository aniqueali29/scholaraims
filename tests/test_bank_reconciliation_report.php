<?php
/**
 * ScholarAIMS - Bank Reconciliation Retirement & Safety Test Suite
 * Validates:
 * 1. Bank Reconciliation is safely retired from getPaymentReport (returns graceful empty structure)
 * 2. Disabled bank scroll service actions fail safely with clear retirement error messages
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

echo "=== Running ScholarAIMS Bank Reconciliation Retirement & Safety Test Suite ===\n";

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

    // -------------------------------------------------------------
    // RUN TESTS
    // -------------------------------------------------------------

    // Test 1: getPaymentReport returns safe default empty bank_reconciliation structure without error
    echo "\n--- Test 1: Safe Empty Bank Reconciliation In Payment Report ---\n";
    $reportT1 = FeeService::getPaymentReport($conn, $t1Id, $s1Id, 'custom', '2026-09-01', '2026-09-30');
    $recon1 = $reportT1['bank_reconciliation'] ?? null;

    recon_test_assert($recon1 !== null, "bank_reconciliation key missing from getPaymentReport response");
    recon_test_assert(is_array($recon1['rows']) && count($recon1['rows']) === 0, "Retired bank_reconciliation should return empty rows array");
    recon_test_assert($recon1['total_rows'] === 0, "Expected total_rows to be 0 for retired feature");
    recon_test_assert($recon1['total_batches'] === 0, "Expected total_batches to be 0 for retired feature");
    recon_test_assert((float)$recon1['total_bank_amount'] === 0.0, "Expected total_bank_amount to be 0.0");
    recon_test_assert((float)$recon1['total_posted_amount'] === 0.0, "Expected total_posted_amount to be 0.0");
    recon_test_assert((float)$recon1['difference_amount'] === 0.0, "Expected difference_amount to be 0.0");
    recordPass("getPaymentReport returns safe default empty reconciliation structure without querying dormant tables");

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

    // Test 4: Disabled bank scroll service layer actions return safe disabled errors
    echo "\n--- Test 4: Disabled Service Layer Methods Fail Safely ---\n";
    $feeServiceT1 = new FeeService($conn, $t1Id);

    $dummyFile = [
        'name'     => 'test.csv',
        'type'     => 'text/csv',
        'tmp_name' => __FILE__,
        'error'    => UPLOAD_ERR_OK,
        'size'     => 100
    ];
    $uploadRes = $feeServiceT1->uploadBankScroll($dummyFile, 1);
    recon_test_assert(($uploadRes['status'] ?? '') === 'error', "uploadBankScroll should return error status");
    recon_test_assert(stripos($uploadRes['message'] ?? '', 'disabled') !== false, "uploadBankScroll error message should indicate disabled feature");

    $batchesRes = $feeServiceT1->getBankScrollBatches();
    recon_test_assert(empty($batchesRes['batches']), "getBankScrollBatches should return empty batches");
    recon_test_assert($batchesRes['total'] === 0, "getBankScrollBatches should report 0 total");

    $batchDetails = $feeServiceT1->getBankScrollBatchDetails(999);
    recon_test_assert($batchDetails === null, "getBankScrollBatchDetails should return null");

    $batchRows = $feeServiceT1->getBankScrollBatchRows(999);
    recon_test_assert(empty($batchRows), "getBankScrollBatchRows should return empty array");

    $postRes = $feeServiceT1->postBankScrollRows(999, [1, 2]);
    recon_test_assert(($postRes['status'] ?? '') === 'error', "postBankScrollRows should return error status");
    recon_test_assert(stripos($postRes['message'] ?? '', 'disabled') !== false, "postBankScrollRows error message should indicate disabled feature");

    $exportRes = $feeServiceT1->exportBankScrollExceptions(999);
    recon_test_assert($exportRes === null, "exportBankScrollExceptions should return null");
    recordPass("All dormant bank scroll service methods (upload, batch list, rows, post, export) fail safely with disabled responses");

} catch (Throwable $e) {
    recordFail("Unexpected exception in Bank Reconciliation test suite", $e->getMessage() . "\n" . $e->getTraceAsString());
} finally {
    // Teardown test data
    foreach ($institutionIds as $tId) {
        if ($tId > 0) {
            $conn->query("DELETE FROM fee_payments WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM students WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM academic_classes WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$tId}");
            $conn->query("DELETE FROM institutions WHERE id = {$tId}");
        }
    }
}

echo "\n=== Bank Reconciliation Retirement Test Results: {$passCount} Passed, {$failCount} Failed ===\n";
exit($exitCode);
