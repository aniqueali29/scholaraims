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

    $overlap = LibraryService::createAuditSession($conn, $inst1_id, [
        'session_name' => "{$prefix}Overlapping Audit",
        'target_rack' => 'all',
        'target_category' => 'all'
    ], 'auditor@example.invalid');
    assertTest($overlap['success'] === false && strpos($overlap['message'], 'already in progress') !== false, "Overlapping in-progress audit session is rejected");

    $dbOverlapBlocked = false;
    try {
        $directOverlap = $conn->prepare("INSERT INTO library_audit_sessions (institution_id, session_name, status, created_by) VALUES (?, ?, 'in_progress', 'DEV_TEST')");
        $directName = "{$prefix}Direct Database Overlap";
        $directOverlap->bind_param('is', $inst1_id, $directName);
        $dbOverlapBlocked = !$directOverlap->execute();
        $directOverlap->close();
    } catch (mysqli_sql_exception $e) {
        $dbOverlapBlocked = $e->getCode() === 1062;
    }
    assertTest($dbOverlapBlocked, "Database constraint blocks overlapping active audits outside the service layer");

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

    // Scan an uncataloged barcode -> Should be rejected
    $scanUncataloged = LibraryService::scanAuditItem($conn, $inst1_id, $session1_id, 'UNKNOWN_BARCODE_888', 'good', 'auditor@example.invalid');
    assertTest($scanUncataloged['success'] === false && strpos($scanUncataloged['message'], 'not found') !== false, "Non-existent barcode is strictly rejected with error");

    $invalidCondition = LibraryService::scanAuditItem($conn, $inst1_id, $session1_id, (string)$book1_id, 'unknown-condition', 'auditor@example.invalid');
    assertTest($invalidCondition['success'] === false, "Unknown audit condition is rejected before stock-count mutation");

    // Check updated KPI metrics
    $detAfter = LibraryService::getAuditSessionDetails($conn, $inst1_id, $session1_id);
    assertTest((int)$detAfter['session']['total_scanned_copies'] === 6, "Total scanned copies is 6 (4 Book 1 + 1 Book 2 + 1 Book 3)");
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

    $missingDecision = LibraryService::reconcileAuditDiscrepancies($conn, $inst1_id, $session1_id, [], 'Incomplete client payload', 'auditor@example.invalid');
    assertTest($missingDecision['success'] === false && strpos($missingDecision['message'], 'review decision') !== false, "Incomplete reconciliation payload fails closed instead of accepting omitted discrepancies");
    $b2BeforeReconcile = LibraryService::getBookById($conn, $inst1_id, $book2_id);
    assertTest((int)$b2BeforeReconcile['available_qty'] === 2, "Rejected reconciliation payload leaves live inventory unchanged");

    $reconResult = LibraryService::reconcileAuditDiscrepancies($conn, $inst1_id, $session1_id, $reconcileActions, 'Physical shelf count verification', 'auditor@example.invalid');
    assertTest($reconResult['success'] === true, "reconcileAuditDiscrepancies executed successfully");

    // Verify Book 2 available_qty was adjusted in library_books
    $b2Check = LibraryService::getBookById($conn, $inst1_id, $book2_id);
    assertTest((int)$b2Check['available_qty'] === 1 && (int)$b2Check['total_qty'] === 1, "Book 2 inventory safely reconciled to 1 copy (was 2)");

    // Verify Book 3 (out-of-scope surplus from Rack DS-02) was NOT corrupted by rack reconciliation
    $b3Check = LibraryService::getBookById($conn, $inst1_id, $book3_id);
    assertTest((int)$b3Check['available_qty'] === 5 && (int)$b3Check['total_qty'] === 5, "Book 3 (out-of-scope surplus) inventory preserved at 5 copies without location exception corruption");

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

    // Verify double-reconciliation / race protection: second attempt must be safely rejected under row lock
    $secondRecon = LibraryService::reconcileAuditDiscrepancies($conn, $inst1_id, $session1_id, $reconcileActions, 'Duplicate attempt', 'auditor@example.invalid');
    assertTest($secondRecon['success'] === false && strpos($secondRecon['message'], 'not in progress') !== false, "Concurrent / duplicate reconciliation attempt is safely rejected");

    // =========================================================================
    // Test 5: Mid-Audit Circulation Safety (Active Loans During Audit Window)
    // =========================================================================
    // Setup Students & Book 4: Total 5, Available 5, 0 Loans
    $r1 = 'R' . rand(1000, 9999);
    $r2 = 'R' . rand(1000, 9999);
    $conn->query("INSERT INTO students (institution_id, name, roll_no, email, status) VALUES ($inst1_id, '{$prefix}Audit Student 1', '$r1', '{$prefix}stu1@example.invalid', 'active')");
    $student_id = (int)$conn->insert_id;
    assertTest($student_id > 0, "Student 1 created ($student_id)");

    $conn->query("INSERT INTO students (institution_id, name, roll_no, email, status) VALUES ($inst1_id, '{$prefix}Audit Student 2', '$r2', '{$prefix}stu2@example.invalid', 'active')");
    $student2_id = (int)$conn->insert_id;
    assertTest($student2_id > 0 && $student2_id !== $student_id, "Student 2 created ($student2_id)");

    $b4 = LibraryService::addBook($conn, $inst1_id, [
        'title'               => "{$prefix}Distributed Systems & Concurrency",
        'author'              => 'Author D',
        'isbn'                => '978-0999000111',
        'category'            => 'Distributed Computing',
        'location_rack'       => 'Rack DIST-01',
        'total_qty'           => 5,
        'low_stock_threshold' => 1
    ], 'admin@example.invalid');
    $book4_id = (int)$b4['book_id'];

    // Start Audit Session 2 targeting Rack DIST-01 (expected on shelf: 5)
    $sess2 = LibraryService::createAuditSession($conn, $inst1_id, [
        'session_name'    => "{$prefix}Distributed Rack Mid-Audit",
        'target_rack'     => 'Rack DIST-01',
        'target_category' => 'all'
    ], 'auditor@example.invalid');
    $session2_id = (int)$sess2['session_id'];

    // Simulate Circulation during audit: 2 copies checked out / issued
    $issueRes = LibraryService::issueBook($conn, $inst1_id, [
        'book_id'       => $book4_id,
        'borrower_type' => 'student',
        'student_id'    => $student_id,
        'due_date'      => date('Y-m-d', strtotime('+14 days'))
    ], 'circ@example.invalid', 'Test Inst');
    assertTest($issueRes['success'] === true, "Mid-audit circulation: Issued copy 1 to student 1");

    $issueRes2 = LibraryService::issueBook($conn, $inst1_id, [
        'book_id'       => $book4_id,
        'borrower_type' => 'student',
        'student_id'    => $student2_id,
        'due_date'      => date('Y-m-d', strtotime('+14 days'))
    ], 'circ@example.invalid', 'Test Inst');
    assertTest($issueRes2['success'] === true, "Mid-audit circulation: Issued copy 2 to student 2 (Available live stock now 3, 2 active loans)");

    // Staff physical audit on shelf counts remaining 3 copies
    for ($i = 1; $i <= 3; $i++) {
        LibraryService::scanAuditItem($conn, $inst1_id, $session2_id, '978-0999000111', 'good', 'auditor@example.invalid');
    }

    // Reconcile Audit Session 2
    $det2 = LibraryService::getAuditSessionDetails($conn, $inst1_id, $session2_id);
    $recActions2 = [];
    foreach ($det2['items'] as $it) {
        $recActions2[$it['id']] = 'accept_scan';
    }
    $reconResult2 = LibraryService::reconcileAuditDiscrepancies($conn, $inst1_id, $session2_id, $recActions2, 'Mid-audit shelf count', 'auditor@example.invalid');
    assertTest($reconResult2['success'] === true, "Mid-audit audit session reconciled");

    // Verify Book 4 inventory math: available = 3 (shelf verified), total = 5 (3 shelf + 2 active loans)
    $b4Check = LibraryService::getBookById($conn, $inst1_id, $book4_id);
    assertTest((int)$b4Check['available_qty'] === 3, "Book 4 available stock is exactly 3 physical shelf copies");
    assertTest((int)$b4Check['total_qty'] === 5, "Book 4 total inventory remains exactly 5 (3 shelf + 2 active loans in circulation)");

    // =========================================================================
    // Test 6: Full-Catalog Physical Audit Surplus Legitimate Inventory Addition
    // =========================================================================
    // Create Book 5: total 2, available 0 (both 2 copies issued out to student 1 & student 2)
    $b5 = LibraryService::addBook($conn, $inst1_id, [
        'title'               => "{$prefix}Foundations of Full Catalog Audit",
        'author'              => 'Author E',
        'isbn'                => '978-0888000222',
        'category'            => 'General Science',
        'location_rack'       => 'Rack GS-01',
        'total_qty'           => 2,
        'low_stock_threshold' => 1
    ], 'admin@example.invalid');
    $book5_id = (int)$b5['book_id'];

    // Issue both copies out
    LibraryService::issueBook($conn, $inst1_id, [
        'book_id'       => $book5_id,
        'borrower_type' => 'student',
        'student_id'    => $student_id,
        'due_date'      => date('Y-m-d', strtotime('+14 days'))
    ], 'circ@example.invalid', 'Test Inst');

    LibraryService::issueBook($conn, $inst1_id, [
        'book_id'       => $book5_id,
        'borrower_type' => 'student',
        'student_id'    => $student2_id,
        'due_date'      => date('Y-m-d', strtotime('+14 days'))
    ], 'circ@example.invalid', 'Test Inst');

    $b5Pre = LibraryService::getBookById($conn, $inst1_id, $book5_id);
    assertTest((int)$b5Pre['available_qty'] === 0 && (int)$b5Pre['total_qty'] === 2, "Book 5 initialized with 0 available on shelf and 2 active loans");

    // Initialize Full-Catalog Audit Session (target_rack = all, target_category = all)
    $sess3 = LibraryService::createAuditSession($conn, $inst1_id, [
        'session_name'    => "{$prefix}Full-Catalog Physical Stocktake",
        'target_rack'     => 'all',
        'target_category' => 'all'
    ], 'auditor@example.invalid');
    $session3_id = (int)$sess3['session_id'];

    $det3Init = LibraryService::getAuditSessionDetails($conn, $inst1_id, $session3_id);
    assertTest($det3Init['is_scoped_audit'] === false, "Session 3 is verified as full-catalog audit (is_scoped_audit = false)");

    // During full physical stocktake, staff discovers 1 extra physical copy on a shelf and scans it
    $scanRes = LibraryService::scanAuditItem($conn, $inst1_id, $session3_id, '978-0888000222', 'good', 'auditor@example.invalid');
    assertTest($scanRes['success'] === true, "Scanned unexpected surplus physical copy during full-catalog audit");

    // Reconcile Session 3
    $det3 = LibraryService::getAuditSessionDetails($conn, $inst1_id, $session3_id);
    $recActions3 = [];
    foreach ($det3['items'] as $it) {
        $recActions3[$it['id']] = 'accept_scan';
    }
    $reconResult3 = LibraryService::reconcileAuditDiscrepancies($conn, $inst1_id, $session3_id, $recActions3, 'Full audit surplus accepted', 'auditor@example.invalid');
    assertTest($reconResult3['success'] === true, "Full-catalog audit session reconciled");

    // Book 5 must now have 1 verified shelf copy and total_qty increased to 3 (1 shelf + 2 active loans)
    $b5Post = LibraryService::getBookById($conn, $inst1_id, $book5_id);
    assertTest((int)$b5Post['available_qty'] === 1, "Book 5 available shelf copies reconciled to 1");
    assertTest((int)$b5Post['total_qty'] === 3, "Book 5 total inventory increased from 2 to 3 (1 verified shelf + 2 active loans)");

    // =========================================================================
    // Test 7: Explicit cancellation retains history without inventory mutation
    // =========================================================================
    $sess4 = LibraryService::createAuditSession($conn, $inst1_id, [
        'session_name' => "{$prefix}Cancelled Audit",
        'target_rack' => 'Rack SEC-01',
        'target_category' => 'all'
    ], 'auditor@example.invalid');
    assertTest($sess4['success'] === true, "Cancellation test audit session created");
    $session4_id = (int)$sess4['session_id'];
    $cancelled = LibraryService::cancelAuditSession($conn, $inst1_id, $session4_id, 'Scanner unavailable', 'auditor@example.invalid');
    assertTest($cancelled['success'] === true, "In-progress audit can be explicitly cancelled");
    $cancelledDetails = LibraryService::getAuditSessionDetails($conn, $inst1_id, $session4_id);
    assertTest(($cancelledDetails['session']['status'] ?? '') === 'cancelled' && !empty($cancelledDetails['session']['completed_at']), "Cancelled audit retains its snapshot and terminal timestamp");
    $scanCancelled = LibraryService::scanAuditItem($conn, $inst1_id, $session4_id, '978-0111222333', 'good', 'auditor@example.invalid');
    assertTest($scanCancelled['success'] === false, "Cancelled audit rejects further scans");
    $cancelAgain = LibraryService::cancelAuditSession($conn, $inst1_id, $session4_id, 'Duplicate cancellation', 'auditor@example.invalid');
    assertTest($cancelAgain['success'] === false, "Cancelled audit cannot be cancelled twice");

    $emptyScope = LibraryService::createAuditSession($conn, $inst1_id, [
        'session_name' => "{$prefix}Empty Scope",
        'target_rack' => 'Rack DOES-NOT-EXIST',
        'target_category' => 'all'
    ], 'auditor@example.invalid');
    assertTest($emptyScope['success'] === false && strpos($emptyScope['message'], 'No catalog titles') !== false, "Empty audit scope is rejected without creating a partial session");


} catch (Throwable $e) {
    $failed = true;
    echo "\n❌ FAIL: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
} finally {
    if ($inst1_id > 0 || $inst2_id > 0) {
        $conn->query("DELETE FROM library_audit_session_items WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM library_audit_sessions WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM library_transactions WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM students WHERE institution_id IN ($inst1_id, $inst2_id)");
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
