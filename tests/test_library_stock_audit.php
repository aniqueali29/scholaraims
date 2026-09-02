<?php
/**
 * Automated Test: Library Module Milestone 5 — Physical Stock-Take & Shelf Audit Reconciliation Sessions
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/LibraryService.php';

function assertTest(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: {$message}");
    }
    echo "✅ PASS: {$message}\n";
}

echo "=== Running Library Module Milestone 5 (Shelf Audit & Reconciliation) Tests ===\n\n";

$inst1_id = 0;
$inst2_id = 0;
$failed = false;
$prefix = 'DEV_TEST_M5_' . time() . '_';

try {
    // 1. Setup Test Institutions
    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES ('{$prefix}Inst1', '{$prefix}inst1@example.invalid', 'approved', 1)");
    $inst1_id = (int)$conn->insert_id;

    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES ('{$prefix}Inst2', '{$prefix}inst2@example.invalid', 'approved', 1)");
    $inst2_id = (int)$conn->insert_id;

    assertTest($inst1_id > 0 && $inst2_id > 0, "Test institutions created ($inst1_id, $inst2_id)");

    // 2. Setup Catalog Books for Inst 1
    $b1 = LibraryService::addBook($conn, $inst1_id, [
        'title'               => "{$prefix}Introduction to Cyber Security",
        'author'              => 'Author A',
        'isbn'                => '978-0111222333',
        'category'            => 'Security',
        'location_rack'       => 'Rack SEC-01',
        'total_qty'           => 4,
        'low_stock_threshold' => 1
    ], 'admin@example.invalid');
    $book1_id = (int)$b1['book_id'];

    $b2 = LibraryService::addBook($conn, $inst1_id, [
        'title'               => "{$prefix}Advanced Cryptography",
        'author'              => 'Author B',
        'isbn'                => '978-0444555666',
        'category'            => 'Security',
        'location_rack'       => 'Rack SEC-01',
        'total_qty'           => 2,
        'low_stock_threshold' => 1
    ], 'admin@example.invalid');
    $book2_id = (int)$b2['book_id'];

    $b3 = LibraryService::addBook($conn, $inst1_id, [
        'title'               => "{$prefix}Data Structures in Java",
        'author'              => 'Author C',
        'isbn'                => '978-0777888999',
        'category'            => 'Computer Science',
        'location_rack'       => 'Rack DS-02',
        'total_qty'           => 5,
        'low_stock_threshold' => 2
    ], 'admin@example.invalid');
    $book3_id = (int)$b3['book_id'];

    assertTest($book1_id > 0 && $book2_id > 0 && $book3_id > 0, "Test books created ($book1_id, $book2_id, $book3_id)");

    // =========================================================================
    // Test 1: createAuditSession() with Targeted Rack Scope
    // =========================================================================
    $sess1 = LibraryService::createAuditSession($conn, $inst1_id, [
        'session_name'    => "{$prefix}Security Shelf Audit",
        'target_rack'     => 'Rack SEC-01',
        'target_category' => 'all',
        'notes'           => 'Auditing Rack SEC-01'
    ], 'auditor@example.invalid');

    assertTest($sess1['success'] === true && !empty($sess1['session_id']), "createAuditSession created session");
    $session1_id = (int)$sess1['session_id'];
    assertTest($sess1['total_expected'] === 2, "Session correctly targeted 2 books in Rack SEC-01 (ignoring Rack DS-02)");

    // Check initial snapshot state: 2 items, both initially missing
    $details1 = LibraryService::getAuditSessionDetails($conn, $inst1_id, $session1_id);
    assertTest($details1['success'] === true, "getAuditSessionDetails retrieved session details");
    assertTest(count($details1['items']) === 2, "Session items snapshot contains 2 items");
    assertTest($details1['progress_pct'] == 0.0, "Initial audit progress is 0.0%");
    assertTest((int)$details1['session']['total_missing_titles'] === 2, "All 2 titles are initially marked 'missing'");

    // Multi-tenant check: Inst 2 cannot access Inst 1 audit session
    $inst2Details = LibraryService::getAuditSessionDetails($conn, $inst2_id, $session1_id);
    assertTest($inst2Details['success'] === false, "Inst 2 cannot query Inst 1 audit session (tenant isolation)");

    // =========================================================================
    // Test 2: Live Scanning (Matched, Missing, Surplus, Unexpected, Damaged)
    // =========================================================================
    // Scan Book 1 (Expected 4 copies): Scan 4 times -> Should become 'matched'
    for ($i = 1; $i <= 4; $i++) {
        $scanB1 = LibraryService::scanAuditItem($conn, $inst1_id, $session1_id, '978-0111222333', 'good', 'auditor@example.invalid');
        assertTest($scanB1['success'] === true && $scanB1['scanned_qty'] === $i, "Scanned Book 1 copy #$i");
    }
    assertTest($scanB1['status'] === 'matched' && $scanB1['discrepancy_qty'] === 0, "Book 1 status transitioned to 'matched' (4 scanned / 4 expected)");

    // Scan Book 2 (Expected 2 copies): Scan only 1 copy -> Should remain 'missing' (under-count)
    $scanB2 = LibraryService::scanAuditItem($conn, $inst1_id, $session1_id, '978-0444555666', 'good', 'auditor@example.invalid');
    assertTest($scanB2['success'] === true && $scanB2['status'] === 'missing' && $scanB2['discrepancy_qty'] === -1, "Book 2 has 1 scanned copy, status remains 'missing' with discrepancy -1");

    // Scan Book 3 (from Rack DS-02, not in target snapshot) -> Should appear as 'surplus' (relocated copy)
    $scanB3 = LibraryService::scanAuditItem($conn, $inst1_id, $session1_id, '978-0777888999', 'good', 'auditor@example.invalid');
    assertTest($scanB3['success'] === true && $scanB3['status'] === 'surplus' && $scanB3['expected_qty'] === 0, "Book 3 (from another rack) identified as 'surplus' copy");

    // Scan an uncataloged barcode -> Should appear as 'unexpected'
    $scanUncataloged = LibraryService::scanAuditItem($conn, $inst1_id, $session1_id, 'UNKNOWN_BARCODE_888', 'good', 'auditor@example.invalid');
    assertTest($scanUncataloged['success'] === true && $scanUncataloged['status'] === 'unexpected', "Uncataloged barcode identified as 'unexpected'");

    // Check updated KPI metrics
    $detAfter = LibraryService::getAuditSessionDetails($conn, $inst1_id, $session1_id);
    assertTest((int)$detAfter['session']['total_scanned_copies'] === 7, "Total scanned copies is 7 (4 Book 1 + 1 Book 2 + 1 Book 3 + 1 Unexpected)");
    assertTest((int)$detAfter['session']['total_matched_titles'] === 1, "Matched titles is 1 (Book 1)");
    assertTest($detAfter['progress_pct'] == 50.0, "Progress percentage is 50.0% (1 of 2 expected titles matched)");

    // =========================================================================
    // Test 3: Tab Filtering
    // =========================================================================
    $matchedOnly = LibraryService::getAuditSessionDetails($conn, $inst1_id, $session1_id, 'matched');
    assertTest(count($matchedOnly['items']) === 1 && $matchedOnly['items'][0]['scanned_isbn'] === '978-0111222333', "Filter 'matched' returns exactly Book 1");

    $missingOnly = LibraryService::getAuditSessionDetails($conn, $inst1_id, $session1_id, 'missing');
    assertTest(count($missingOnly['items']) === 1 && $missingOnly['items'][0]['scanned_isbn'] === '978-0444555666', "Filter 'missing' returns exactly Book 2");

    // =========================================================================
    // Test 4: reconcileAuditDiscrepancies() - Safe Transactional Inventory Adjustment
    // =========================================================================
    // Reconcile session: Accept verified scan for Book 2 (sets available from 2 down to 1)
    $reconcileActions = [];
    foreach ($detAfter['items'] as $it) {
        $reconcileActions[$it['id']] = 'accept_scan';
    }

    $reconResult = LibraryService::reconcileAuditDiscrepancies($conn, $inst1_id, $session1_id, $reconcileActions, 'Physical shelf count verification', 'auditor@example.invalid');
    assertTest($reconResult['success'] === true, "reconcileAuditDiscrepancies executed successfully");

    // Verify Book 2 available_qty was adjusted in library_books
    $b2Check = LibraryService::getBookById($conn, $inst1_id, $book2_id);
    assertTest((int)$b2Check['available_qty'] === 1 && (int)$b2Check['total_qty'] === 1, "Book 2 inventory safely reconciled to 1 copy (was 2)");

    // Verify stock adjustment audit entry was recorded in library_stock_adjustments
    $adjStmt = $conn->prepare("SELECT * FROM library_stock_adjustments WHERE book_id = ? AND institution_id = ? ORDER BY id DESC LIMIT 1");
    $adjStmt->bind_param("ii", $book2_id, $inst1_id);
    $adjStmt->execute();
    $lastAdj = $adjStmt->get_result()->fetch_assoc();
    $adjStmt->close();
    assertTest(!empty($lastAdj) && $lastAdj['adjustment_mode'] === 'manual_edit' && (int)$lastAdj['new_available_qty'] === 1, "Stock adjustment audit trail recorded reconciliation for Book 2");

    // Verify session status is completed
    $finalSession = LibraryService::getAuditSessionDetails($conn, $inst1_id, $session1_id);
    assertTest($finalSession['session']['status'] === 'completed' && !empty($finalSession['session']['completed_at']), "Audit session status is now 'completed' with timestamp");

} catch (Throwable $e) {
    $failed = true;
    echo "\n❌ FAIL: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
} finally {
    if ($inst1_id > 0 || $inst2_id > 0) {
        $conn->query("DELETE FROM library_audit_session_items WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM library_audit_sessions WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM library_stock_adjustments WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM library_books WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM institutions WHERE id IN ($inst1_id, $inst2_id)");
        echo "\n🧹 Teardown completed: all DEV_TEST_M5 records removed.\n";
    }
}

if ($failed) {
    echo "\n❌ TEST SUITE FAILED\n";
    exit(1);
}

echo "\n🎉 ALL LIBRARY MILESTONE 5 (SHELF AUDIT) TESTS PASSED!\n";
