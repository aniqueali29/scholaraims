<?php
/**
 * Automated Test: Library Module Milestone 4 — Barcode / ISBN Desk Scanner Workflow & Circulation Fast-Track
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/LibraryService.php';

function assertTest(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: {$message}");
    }
    echo "✅ PASS: {$message}\n";
}

echo "=== Running Library Module Milestone 4 (Desk Scanner Workflow) Tests ===\n\n";

$inst1_id = 0;
$inst2_id = 0;
$failed = false;
$prefix = 'DEV_TEST_M4_' . time() . '_';

try {
    // 1. Setup Test Institutions
    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES ('{$prefix}Inst1', '{$prefix}inst1@example.invalid', 'approved', 1)");
    $inst1_id = (int)$conn->insert_id;

    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES ('{$prefix}Inst2', '{$prefix}inst2@example.invalid', 'approved', 1)");
    $inst2_id = (int)$conn->insert_id;

    assertTest($inst1_id > 0 && $inst2_id > 0, "Test institutions created ($inst1_id, $inst2_id)");

    // 2. Setup Students
    $conn->query("INSERT INTO students (institution_id, name, roll_no, email, status) VALUES ($inst1_id, '{$prefix}Alice Walker', 'CS-2026-01', '{$prefix}alice@example.invalid', 'active')");
    $student1_id = (int)$conn->insert_id;

    $conn->query("INSERT INTO students (institution_id, name, roll_no, email, status) VALUES ($inst1_id, '{$prefix}Bob Martin', 'CS-2026-02', '{$prefix}bob@example.invalid', 'active')");
    $student2_id = (int)$conn->insert_id;

    $conn->query("INSERT INTO students (institution_id, name, roll_no, email, status) VALUES ($inst2_id, '{$prefix}Charlie Inst2', 'CS-2026-03', '{$prefix}charlie@example.invalid', 'active')");
    $studentInst2_id = (int)$conn->insert_id;

    assertTest($student1_id > 0 && $student2_id > 0 && $studentInst2_id > 0, "Test students created ($student1_id, $student2_id, $studentInst2_id)");

    // 3. Setup Catalog Books
    $addB1 = LibraryService::addBook($conn, $inst1_id, [
        'title'               => "{$prefix}Introduction to Algorithms",
        'author'              => 'Cormen, Leiserson, Rivest, Stein',
        'isbn'                => '978-0262033848',
        'category'            => 'Computer Science',
        'location_rack'       => 'Rack CLRS-01',
        'total_qty'           => 3,
        'low_stock_threshold' => 1
    ], 'admin@example.invalid');
    $book1_id = (int)$addB1['book_id'];

    $addB2 = LibraryService::addBook($conn, $inst1_id, [
        'title'               => "{$prefix}Operating System Concepts",
        'author'              => 'Silberschatz, Galvin, Gagne',
        'isbn'                => '978-1118063330',
        'category'            => 'Operating Systems',
        'location_rack'       => 'Rack OS-02',
        'total_qty'           => 1,
        'low_stock_threshold' => 1
    ], 'admin@example.invalid');
    $book2_id = (int)$addB2['book_id'];

    assertTest($book1_id > 0 && $book2_id > 0, "Test books created ($book1_id, $book2_id)");

    // =========================================================================
    // Test 1: resolveScanBook() - Exact ISBN, Normalized ISBN, ID, and Not Found
    // =========================================================================
    // Exact ISBN
    $scan1 = LibraryService::resolveScanBook($conn, $inst1_id, '978-0262033848');
    assertTest($scan1['success'] === true && $scan1['found'] === true, "resolveScanBook resolved exact ISBN");
    assertTest((int)$scan1['book']['id'] === $book1_id, "Resolved Book 1 ID matches");
    assertTest($scan1['book']['available_qty'] === 3 && $scan1['book']['stock_status'] === 'available', "Book 1 has 3 available copies and status 'available'");

    // Normalized ISBN (no hyphens)
    $scan2 = LibraryService::resolveScanBook($conn, $inst1_id, '9780262033848');
    assertTest($scan2['success'] === true && $scan2['found'] === true && (int)$scan2['book']['id'] === $book1_id, "resolveScanBook resolved unhyphenated ISBN scan");

    // Internal numeric ID
    $scan3 = LibraryService::resolveScanBook($conn, $inst1_id, (string)$book2_id);
    assertTest($scan3['success'] === true && $scan3['found'] === true && (int)$scan3['book']['id'] === $book2_id, "resolveScanBook resolved numeric ID");

    // Multi-tenant check: Inst 2 cannot resolve Inst 1 book
    $scanInst2 = LibraryService::resolveScanBook($conn, $inst2_id, '978-0262033848');
    assertTest($scanInst2['success'] === true && $scanInst2['found'] === false, "Inst 2 cannot resolve Inst 1 book (tenant isolation)");

    // Non-existent ISBN
    $scanNotFound = LibraryService::resolveScanBook($conn, $inst1_id, '978-9999999999');
    assertTest($scanNotFound['success'] === true && $scanNotFound['found'] === false, "Non-existent ISBN returns found=false");

    // =========================================================================
    // Test 2: resolveScanBorrower() - Student Roll No, Email, ID, and Constraints
    // =========================================================================
    // Roll Number
    $stScan1 = LibraryService::resolveScanBorrower($conn, $inst1_id, 'CS-2026-01');
    assertTest($stScan1['success'] === true && $stScan1['found'] === true, "resolveScanBorrower resolved by Roll Number");
    assertTest((int)$stScan1['borrower']['id'] === $student1_id, "Resolved Student 1 ID matches");
    assertTest($stScan1['can_borrow'] === true && $stScan1['active_loans_count'] === 0, "Alice can borrow (0 active loans)");

    // Email
    $stScan2 = LibraryService::resolveScanBorrower($conn, $inst1_id, "{$prefix}bob@example.invalid");
    assertTest($stScan2['success'] === true && $stScan2['found'] === true && (int)$stScan2['borrower']['id'] === $student2_id, "resolveScanBorrower resolved by Email");

    // Tenant check: Inst 1 cannot resolve Inst 2 student
    $stInst2 = LibraryService::resolveScanBorrower($conn, $inst1_id, 'CS-2026-03');
    assertTest($stInst2['success'] === true && $stInst2['found'] === false, "Inst 1 cannot resolve Inst 2 student (tenant isolation)");

    // =========================================================================
    // Test 3: quickDeskIssue() - Fast-Track Issue & Stock Decrement
    // =========================================================================
    $issue1 = LibraryService::quickDeskIssue($conn, $inst1_id, $book1_id, 'student', $student1_id, date('Y-m-d', strtotime('+14 days')), 'admin@example.invalid');
    assertTest($issue1['success'] === true && !empty($issue1['transaction_id']), "quickDeskIssue issued Book 1 to Alice");
    $tx1_id = (int)$issue1['transaction_id'];

    // Verify stock decremented
    $b1Check = LibraryService::resolveScanBook($conn, $inst1_id, (string)$book1_id);
    assertTest($b1Check['book']['available_qty'] === 2 && $b1Check['book']['active_loans_count'] === 1, "Book 1 available_qty decremented from 3 to 2, active loans is 1");

    // Verify Alice's active loans updated
    $st1Check = LibraryService::resolveScanBorrower($conn, $inst1_id, 'CS-2026-01');
    assertTest($st1Check['active_loans_count'] === 1 && (int)$st1Check['active_loans'][0]['id'] === $tx1_id, "Alice has 1 active loan (Tx #$tx1_id)");

    // Duplicate Loan Protection: Alice cannot borrow Book 1 again while holding it
    $dupIssue = LibraryService::quickDeskIssue($conn, $inst1_id, $book1_id, 'student', $student1_id, date('Y-m-d', strtotime('+14 days')), 'admin@example.invalid');
    assertTest($dupIssue['success'] === false, "quickDeskIssue rejected duplicate loan of Book 1 to Alice");

    // =========================================================================
    // Test 4: Reservation Priority Enforcement during Desk Issue
    // =========================================================================
    // Book 2 has 1 copy. Issue it to Alice first so available_qty becomes 0
    $issueB2 = LibraryService::quickDeskIssue($conn, $inst1_id, $book2_id, 'student', $student1_id, date('Y-m-d', strtotime('+14 days')), 'admin@example.invalid');
    assertTest($issueB2['success'] === true, "quickDeskIssue issued sole copy of Book 2 to Alice");
    $tx2_id = (int)$issueB2['transaction_id'];

    // Bob reserves Book 2 while it is out of stock
    $resvB2 = LibraryService::reserveBookForStudent($conn, $student2_id, $inst1_id, $book2_id);
    assertTest($resvB2['success'] === true, "Bob placed reservation for Book 2");

    // Alice returns Book 2 -> available_qty becomes 1, and Bob is auto-notified!
    $retB2 = LibraryService::quickDeskReturn($conn, $inst1_id, $tx2_id, 0.00, 'admin@example.invalid');
    assertTest($retB2['success'] === true, "quickDeskReturn returned Book 2");
    assertTest(!empty($retB2['notified_reservation']), "Bob auto-notified upon Book 2 return");

    // Now, Charlie (or Alice) tries to borrow Book 2, but Bob is #1 in queue!
    $stealIssue = LibraryService::quickDeskIssue($conn, $inst1_id, $book2_id, 'student', $student1_id, date('Y-m-d', strtotime('+14 days')), 'admin@example.invalid');
    assertTest($stealIssue['success'] === false, "quickDeskIssue blocked unauthorized patron from jumping the reservation queue");

    // Bob (the queued patron) borrows Book 2 -> succeeds and fulfills reservation!
    $bobIssue = LibraryService::quickDeskIssue($conn, $inst1_id, $book2_id, 'student', $student2_id, date('Y-m-d', strtotime('+14 days')), 'admin@example.invalid');
    assertTest($bobIssue['success'] === true, "quickDeskIssue issued Book 2 to queued patron Bob");

    // Verify Bob's reservation is now fulfilled
    $queueCheck = LibraryService::getReservationQueue($conn, $inst1_id, $book2_id);
    assertTest(count($queueCheck) === 0, "Reservation queue for Book 2 is now empty (fulfilled)");

    // =========================================================================
    // Test 5: quickDeskReturn() - Return & Stock Restoration
    // =========================================================================
    $retAlice = LibraryService::quickDeskReturn($conn, $inst1_id, $tx1_id, 0.00, 'admin@example.invalid');
    assertTest($retAlice['success'] === true, "quickDeskReturn returned Alice's Book 1");

    $b1Final = LibraryService::resolveScanBook($conn, $inst1_id, (string)$book1_id);
    assertTest($b1Final['book']['available_qty'] === 3, "Book 1 available_qty restored to 3");

} catch (Throwable $e) {
    $failed = true;
    echo "\n❌ FAIL: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
} finally {
    if ($inst1_id > 0 || $inst2_id > 0) {
        $conn->query("DELETE FROM library_stock_adjustments WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM library_reservations WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM library_transactions WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM library_books WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM students WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM institutions WHERE id IN ($inst1_id, $inst2_id)");
        echo "\n🧹 Teardown completed: all DEV_TEST_M4 records removed.\n";
    }
}

if ($failed) {
    echo "\n❌ TEST SUITE FAILED\n";
    exit(1);
}

echo "\n🎉 ALL LIBRARY MILESTONE 4 (DESK SCANNER) TESTS PASSED!\n";
