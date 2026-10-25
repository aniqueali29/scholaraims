<?php
/**
 * Automated Test: Library Module Milestone 3 — Low-Stock Controls, Stock Audit History & Reservation Queue
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/LibraryService.php';

function assertTest(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: {$message}");
    }
    echo "✅ PASS: {$message}\n";
}

echo "=== Running Library Module Milestone 3 (Inventory Controls & Reservation Queue) Tests ===\n\n";

$inst1_id = 0;
$inst2_id = 0;
$failed = false;
$prefix = 'DEV_TEST_M3_' . time() . '_';

try {
    // 1. Run Migration m033
    $m033 = require __DIR__ . '/../includes/migrations/list/m033_library_inventory_controls_and_audit.php';
    $migRes = $m033($conn);
    assertTest($migRes === true, "Migration m033 executed successfully");

    // 2. Setup Test Institutions
    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES ('{$prefix}Inst1', '{$prefix}inst1@example.invalid', 'approved', 1)");
    $inst1_id = (int)$conn->insert_id;

    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES ('{$prefix}Inst2', '{$prefix}inst2@example.invalid', 'approved', 1)");
    $inst2_id = (int)$conn->insert_id;

    assertTest($inst1_id > 0 && $inst2_id > 0, "Test institutions created ($inst1_id, $inst2_id)");

    // Create test students for reservation testing
    $conn->query("INSERT INTO students (institution_id, name, roll_no, email, status) VALUES ($inst1_id, '{$prefix}Student Alpha', 'R-101', '{$prefix}alpha@example.invalid', 'active')");
    $student1_id = (int)$conn->insert_id;

    $conn->query("INSERT INTO students (institution_id, name, roll_no, email, status) VALUES ($inst1_id, '{$prefix}Student Beta', 'R-102', '{$prefix}beta@example.invalid', 'active')");
    $student2_id = (int)$conn->insert_id;

    $conn->query("INSERT INTO students (institution_id, name, roll_no, email, status) VALUES ($inst1_id, '{$prefix}Student Gamma', 'R-103', '{$prefix}gamma@example.invalid', 'active')");
    $student3_id = (int)$conn->insert_id;

    assertTest($student1_id > 0 && $student2_id > 0 && $student3_id > 0, "Test students created ($student1_id, $student2_id, $student3_id)");

    // =========================================================================
    // Test 1: Add Book with Custom Low-Stock Threshold & Initial Stock Audit
    // =========================================================================
    $addRes = LibraryService::addBook($conn, $inst1_id, [
        'title'               => "{$prefix}Distributed Systems",
        'author'              => 'Tanenbaum',
        'isbn'                => '978-0132126953',
        'category'            => 'Computer Science',
        'location_rack'       => 'Rack DS-1',
        'total_qty'           => 10,
        'low_stock_threshold' => 4,
        'price'               => 4500.00,
        'book_source'         => 'purchase',
        'source_detail'       => 'Annual Budget'
    ], 'admin@example.invalid');

    assertTest($addRes['success'] === true && !empty($addRes['book_id']), "addBook with low_stock_threshold=4 succeeded");
    $book1_id = (int)$addRes['book_id'];

    // Verify initial stock audit log entry
    $hist1 = LibraryService::getStockAdjustmentHistory($conn, $inst1_id, $book1_id);
    assertTest(count($hist1) === 1, "Initial stock log recorded in library_stock_adjustments (count=1)");
    assertTest($hist1[0]['adjustment_mode'] === 'initial' && (int)$hist1[0]['new_total_qty'] === 10, "Initial audit entry has mode='initial' and new_total_qty=10");

    // =========================================================================
    // Test 2: Low-Stock Threshold Filtering
    // =========================================================================
    // Book 1: total=10, avail=10, threshold=4 -> not low stock
    $list1 = LibraryService::getBooksList($conn, $inst1_id, ['stock_status' => 'low_stock']);
    assertTest($list1['total_records'] === 0, "Book 1 (avail 10 > threshold 4) is NOT matched in low_stock filter");

    // Set available_qty to 3 (<= threshold 4)
    $conn->query("UPDATE library_books SET available_qty = 3 WHERE id = $book1_id");
    $list2 = LibraryService::getBooksList($conn, $inst1_id, ['stock_status' => 'low_stock']);
    assertTest($list2['total_records'] === 1 && (int)$list2['books'][0]['id'] === $book1_id, "Book 1 (avail 3 <= threshold 4) IS correctly matched in low_stock filter");

    // Restore available qty
    $conn->query("UPDATE library_books SET available_qty = 10 WHERE id = $book1_id");

    // =========================================================================
    // Test 3: Stock Adjustments & Comprehensive Audit Trail
    // =========================================================================
    // 3a. Bulk Add
    $addStock = LibraryService::bulkAdjustStock($conn, $inst1_id, [$book1_id], 'add', 5, 'Shipment Batch 2', 'staff1@example.invalid');
    assertTest($addStock['success'] === true, "bulkAdjustStock add +5 succeeded");

    // 3b. Bulk Deduct
    $dedStock = LibraryService::bulkAdjustStock($conn, $inst1_id, [$book1_id], 'deduct', 2, 'Damaged copy writeoff', 'staff2@example.invalid');
    assertTest($dedStock['success'] === true, "bulkAdjustStock deduct -2 succeeded");

    // 3c. Edit Book details & quantity
    $editRes = LibraryService::editBook($conn, $inst1_id, [
        'id'                  => $book1_id,
        'title'               => "{$prefix}Distributed Systems (2nd Edition)",
        'author'              => 'Tanenbaum',
        'isbn'                => '978-0132126953',
        'category'            => 'Computer Science',
        'location_rack'       => 'Rack DS-2',
        'total_qty'           => 14,
        'low_stock_threshold' => 5,
        'price'               => 4800.00,
        'book_source'         => 'purchase',
        'source_detail'       => 'Updated edition'
    ], 'admin@example.invalid');
    assertTest($editRes['success'] === true, "editBook updated total_qty to 14 and threshold to 5");

    // Check full stock history for Book 1
    $histAll = LibraryService::getStockAdjustmentHistory($conn, $inst1_id, $book1_id);
    assertTest(count($histAll) === 4, "4 stock adjustment history entries recorded (initial, add, deduct, manual_edit) (got " . count($histAll) . ")");
    assertTest($histAll[0]['adjustment_mode'] === 'manual_edit', "Latest history entry is manual_edit");
    assertTest($histAll[1]['adjustment_mode'] === 'deduct', "Second history entry is deduct");
    assertTest($histAll[2]['adjustment_mode'] === 'add', "Third history entry is add");
    assertTest($histAll[3]['adjustment_mode'] === 'initial', "Earliest history entry is initial");

    // Inst 2 book for multi-tenant check
    $inst2Add = LibraryService::addBook($conn, $inst2_id, [
        'title' => "{$prefix}Inst 2 Book",
        'author' => 'Inst 2 Author',
        'total_qty' => 5
    ], 'inst2_admin@example.invalid');
    $bookInst2_id = (int)$inst2Add['book_id'];

    // Ensure Inst 2 cannot see Inst 1 history
    $inst2Hist = LibraryService::getStockAdjustmentHistory($conn, $inst2_id, $book1_id);
    assertTest(count($inst2Hist) === 0, "Inst 2 cannot query Inst 1 book audit history (tenant isolation)");

    // =========================================================================
    // Test 4: Reservation Queue FIFO Ordering & Positioning
    // =========================================================================
    // Set Book 1 out of stock to allow student reservations
    $conn->query("UPDATE library_books SET available_qty = 0 WHERE id = $book1_id");

    // Student 1 reserves first
    $res1 = LibraryService::reserveBookForStudent($conn, $student1_id, $inst1_id, $book1_id);
    assertTest($res1['success'] === true, "Student 1 reserved book successfully");

    // Student 2 reserves second
    $res2 = LibraryService::reserveBookForStudent($conn, $student2_id, $inst1_id, $book1_id);
    assertTest($res2['success'] === true, "Student 2 reserved book successfully");

    // Student 3 reserves third
    $res3 = LibraryService::reserveBookForStudent($conn, $student3_id, $inst1_id, $book1_id);
    assertTest($res3['success'] === true, "Student 3 reserved book successfully");

    // Fetch reservation queue
    $queue = LibraryService::getReservationQueue($conn, $inst1_id, $book1_id);
    assertTest(count($queue) === 3, "Reservation queue contains exactly 3 entries (got " . count($queue) . ")");
    assertTest((int)$queue[0]['student_id'] === $student1_id && $queue[0]['queue_position'] === 1, "Position 1 is Student 1 (Alpha)");
    assertTest((int)$queue[1]['student_id'] === $student2_id && $queue[1]['queue_position'] === 2, "Position 2 is Student 2 (Beta)");
    assertTest((int)$queue[2]['student_id'] === $student3_id && $queue[2]['queue_position'] === 3, "Position 3 is Student 3 (Gamma)");
    assertTest($queue[0]['status'] === 'waiting', "Student 1 status is 'waiting'");

    // =========================================================================
    // Test 5: Auto-Notification on Return (48h Holding Window Promotion)
    // =========================================================================
    // Create an active transaction to return
    $conn->query("INSERT INTO library_transactions (institution_id, book_id, borrower_type, student_id, issue_date, due_date, status) VALUES ($inst1_id, $book1_id, 'student', $student1_id, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'issued')");
    $txId = (int)$conn->insert_id;

    // Return the book
    $retRes = LibraryService::returnBook($conn, $inst1_id, ['transaction_id' => $txId], 'staff@example.invalid', 'Inst 1');
    assertTest($retRes['success'] === true, "returnBook executed successfully");
    assertTest(!empty($retRes['notified_reservation']), "returnBook triggered autoNotifyNextReservation");
    assertTest((int)$retRes['notified_reservation']['reservation_id'] === (int)$queue[0]['id'], "Earliest waiting reservation (Student 1) was auto-notified");
    assertTest(MailQueue::recordBusinessAccepted($conn, [
        'institution_id' => $inst1_id,
        'business_type' => 'library_reservation',
        'business_id' => (int)$queue[0]['id'] . ':48',
    ]), 'Provider acceptance remained idempotent for the active reservation hold');

    // Inspect queue after return
    $queueAfterRet = LibraryService::getReservationQueue($conn, $inst1_id, $book1_id);
    assertTest($queueAfterRet[0]['status'] === 'notified', "Student 1 status promoted to 'notified'");
    assertTest(!empty($queueAfterRet[0]['notified_at']) && !empty($queueAfterRet[0]['expires_at']), "notified_at and expires_at stamped on reservation");
    assertTest($queueAfterRet[0]['hours_remaining'] > 40, "Holding window has ~48h remaining (got {$queueAfterRet[0]['hours_remaining']}h)");

    // =========================================================================
    // Test 6: Reservation Cancellation & Automatic Succession
    // =========================================================================
    $notifiedResvId = (int)$queueAfterRet[0]['id'];
    // Staff cancels Student 1's reservation
    $cancelRes = LibraryService::cancelReservation($conn, $inst1_id, $notifiedResvId, 'Student requested cancellation', 'staff@example.invalid');
    assertTest($cancelRes['success'] === true, "cancelReservation succeeded");
    assertTest(!empty($cancelRes['next_notified']), "Cancelling notified reservation auto-notified the next waiting patron (Student 2)");
    assertTest((int)$cancelRes['next_notified']['reservation_id'] === (int)$queue[1]['id'], "Student 2 promoted to 'notified'");
    assertTest(MailQueue::recordBusinessAccepted($conn, [
        'institution_id' => $inst1_id,
        'business_type' => 'library_reservation',
        'business_id' => (int)$queue[1]['id'] . ':48',
    ]), 'Provider acceptance remained idempotent for the next active hold');

    // Inspect final queue state
    $finalQueue = LibraryService::getReservationQueue($conn, $inst1_id, $book1_id);
    assertTest(count($finalQueue) === 2, "Queue now has 2 active entries (Student 1 removed from active queue)");
    assertTest((int)$finalQueue[0]['student_id'] === $student2_id && $finalQueue[0]['status'] === 'notified', "Student 2 is now #1 notified");
    assertTest((int)$finalQueue[1]['student_id'] === $student3_id && $finalQueue[1]['status'] === 'waiting', "Student 3 is now #2 waiting");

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
        echo "\n🧹 Teardown completed: all DEV_TEST_M3 records removed.\n";
    }
}

if ($failed) {
    echo "\n❌ TEST SUITE FAILED\n";
    exit(1);
}

echo "\n🎉 ALL LIBRARY MILESTONE 3 TESTS PASSED!\n";
