<?php
/**
 * Automated Test: Library Module Phase 2 — Bulk Operations & Safe Import
 * Validates Phase 2 deliverables from library.md
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/LibraryService.php';

function assertTest(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: {$message}");
    }
    echo "✅ PASS: {$message}\n";
}

echo "=== Running Library Module Phase 2 (Bulk & Import) Regression Tests ===\n\n";

$inst1_id = 0;
$inst2_id = 0;
$tempCsvFiles = [];
$failed = false;
$prefix = 'DEV_TEST_BULK_' . time() . '_';

try {
    // 1. Setup Test Institutions
    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES ('{$prefix}Inst1', '{$prefix}inst1@example.invalid', 'approved', 1)");
    $inst1_id = (int)$conn->insert_id;

    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES ('{$prefix}Inst2', '{$prefix}inst2@example.invalid', 'approved', 1)");
    $inst2_id = (int)$conn->insert_id;

    assertTest($inst1_id > 0 && $inst2_id > 0, "Test institutions created ($inst1_id, $inst2_id)");

    $conn->query("INSERT INTO students (institution_id, name, roll_no, email, status) VALUES ($inst1_id, '{$prefix}Reservation Student', '{$prefix}R-1', '{$prefix}student@example.invalid', 'active')");
    $reservationStudentId = (int)$conn->insert_id;
    assertTest($reservationStudentId > 0, 'Reservation test student created');

    // 2. Insert Base Test Books for Inst 1
    $insStmt = $conn->prepare("INSERT INTO library_books (institution_id, title, author, isbn, publisher, category, location_rack, total_qty, available_qty, book_source, price) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    $b1_title = "{$prefix}Deep Learning";
    $b1_isbn  = "978-0262035613";
    $b1_author = "Ian Goodfellow";
    $b1_pub = "MIT Press";
    $b1_cat = "Computer Science";
    $b1_rack = "Rack CS-1";
    $b1_tot = 5;
    $b1_avail = 5;
    $b1_src = "purchase";
    $b1_price = 5000.00;
    $insStmt->bind_param("issssssiisd", $inst1_id, $b1_title, $b1_author, $b1_isbn, $b1_pub, $b1_cat, $b1_rack, $b1_tot, $b1_avail, $b1_src, $b1_price);
    $insStmt->execute();
    $book1_id = (int)$conn->insert_id;

    $b2_title = "{$prefix}Reinforcement Learning";
    $b2_isbn  = "978-0262039246";
    $b2_author = "Richard S. Sutton";
    $b2_pub = "MIT Press";
    $b2_cat = "Computer Science";
    $b2_rack = "Rack CS-2";
    $b2_tot = 4;
    $b2_avail = 4;
    $b2_src = "purchase";
    $b2_price = 4200.00;
    $insStmt->bind_param("issssssiisd", $inst1_id, $b2_title, $b2_author, $b2_isbn, $b2_pub, $b2_cat, $b2_rack, $b2_tot, $b2_avail, $b2_src, $b2_price);
    $insStmt->execute();
    $book2_id = (int)$conn->insert_id;

    $b3_title = "{$prefix}Computer Networks";
    $b3_isbn  = "978-0132126953";
    $b3_author = "Andrew S. Tanenbaum";
    $b3_pub = "Pearson";
    $b3_cat = "Networking";
    $b3_rack = "Rack NET-1";
    $b3_tot = 3;
    $b3_avail = 3;
    $b3_src = "donation";
    $b3_price = 3500.00;
    $insStmt->bind_param("issssssiisd", $inst1_id, $b3_title, $b3_author, $b3_isbn, $b3_pub, $b3_cat, $b3_rack, $b3_tot, $b3_avail, $b3_src, $b3_price);
    $insStmt->execute();
    $book3_id = (int)$conn->insert_id;

    // Inst 2 book
    $inst2_title = "{$prefix}Inst 2 Book";
    $inst2_isbn = "978-1111111111";
    $insStmt->bind_param("issssssiisd", $inst2_id, $inst2_title, $b1_author, $inst2_isbn, $b1_pub, $b1_cat, $b1_rack, $b1_tot, $b1_avail, $b1_src, $b1_price);
    $insStmt->execute();
    $bookInst2_id = (int)$conn->insert_id;
    $insStmt->close();

    assertTest($book1_id > 0 && $book2_id > 0 && $book3_id > 0 && $bookInst2_id > 0, "Initial test books inserted");

    // =========================================================================
    // Test 1: Bulk Update Category
    // =========================================================================
    $catRes = LibraryService::bulkUpdateCategory($conn, $inst1_id, [$book1_id, $book2_id], 'Artificial Intelligence', 'test_admin@example.invalid');
    assertTest($catRes['success'] === true, "bulkUpdateCategory executed successfully");

    $chkCat = $conn->query("SELECT id, category FROM library_books WHERE id IN ($book1_id, $book2_id, $book3_id, $bookInst2_id)");
    $catsById = [];
    while ($row = $chkCat->fetch_assoc()) {
        $catsById[(int)$row['id']] = $row['category'];
    }
    assertTest($catsById[$book1_id] === 'Artificial Intelligence', "Book 1 category updated to 'Artificial Intelligence'");
    assertTest($catsById[$book2_id] === 'Artificial Intelligence', "Book 2 category updated to 'Artificial Intelligence'");
    assertTest($catsById[$book3_id] === 'Networking', "Book 3 category untouched ('Networking')");
    assertTest($catsById[$bookInst2_id] === 'Computer Science', "Inst 2 book category strictly untouched (multi-tenant boundary)");

    // =========================================================================
    // Test 2: Bulk Update Shelf Rack Location
    // =========================================================================
    $rackRes = LibraryService::bulkUpdateRack($conn, $inst1_id, [$book1_id, $book2_id], 'Rack AI-09', 'test_admin@example.invalid');
    assertTest($rackRes['success'] === true, "bulkUpdateRack executed successfully");

    $chkRack = $conn->query("SELECT id, location_rack FROM library_books WHERE id IN ($book1_id, $book2_id)");
    while ($row = $chkRack->fetch_assoc()) {
        assertTest($row['location_rack'] === 'Rack AI-09', "Book {$row['id']} relocated to 'Rack AI-09'");
    }

    // =========================================================================
    // Test 3: Bulk Stock Adjustment with Reason & Transaction Integrity
    // =========================================================================
    // 3a. Add Copies (+)
    $stockAdd = LibraryService::bulkAdjustStock($conn, $inst1_id, [$book1_id, $book2_id], 'add', 3, 'New shipment received', 'test_admin@example.invalid');
    assertTest($stockAdd['success'] === true, "bulkAdjustStock 'add' executed");
    $sRow = $conn->query("SELECT total_qty, available_qty FROM library_books WHERE id = $book1_id")->fetch_assoc();
    assertTest((int)$sRow['total_qty'] === 8 && (int)$sRow['available_qty'] === 8, "Book 1 stock increased from 5 to 8 (got {$sRow['total_qty']}/{$sRow['available_qty']})");

    // 3b. Deduct Copies (-)
    $stockDed = LibraryService::bulkAdjustStock($conn, $inst1_id, [$book1_id], 'deduct', 2, 'Damaged copies write-off', 'test_admin@example.invalid');
    assertTest($stockDed['success'] === true, "bulkAdjustStock 'deduct' executed");
    $sRow2 = $conn->query("SELECT total_qty, available_qty FROM library_books WHERE id = $book1_id")->fetch_assoc();
    assertTest((int)$sRow2['total_qty'] === 6 && (int)$sRow2['available_qty'] === 6, "Book 1 stock decreased from 8 to 6");

    // 3c. Reason validation enforcement (min length 3)
    $stockNoReason = LibraryService::bulkAdjustStock($conn, $inst1_id, [$book1_id], 'add', 1, '', 'test_admin@example.invalid');
    assertTest($stockNoReason['success'] === false, "bulkAdjustStock rejects missing adjustment reason");

    // 3d. Stock Invariant: Deduct below currently borrowed copies must fail
    // Currently book 1: total=6, avail=6. Simulate 4 copies on loan (total=6, avail=2, borrowed=4).
    $conn->query("UPDATE library_books SET available_qty = 2 WHERE id = $book1_id");
    // Attempting to deduct 3 copies would make total=3 < borrowed(4)
    $stockDeductBelowBorrowed = LibraryService::bulkAdjustStock($conn, $inst1_id, [$book1_id], 'deduct', 3, 'Invalid writeoff', 'test_admin@example.invalid');
    assertTest($stockDeductBelowBorrowed['success'] === false, "bulkAdjustStock rejects deducting stock below borrowed copies");
    assertTest(strpos($stockDeductBelowBorrowed['message'], 'currently on loan') !== false, "Error message explains loan constraint on deduction");
    // Restore available qty
    $conn->query("UPDATE library_books SET available_qty = 6 WHERE id = $book1_id");

    // =========================================================================
    // Test 4: Safe Deletion with Strict 0-Transaction & 0-Reservation History Rules
    // =========================================================================
    // 4a. Active loan on Book 1
    $conn->query("INSERT INTO library_transactions (institution_id, book_id, borrower_type, issue_date, due_date, status) VALUES ($inst1_id, $book1_id, 'student', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'issued')");
    $loanTxId = (int)$conn->insert_id;

    // Attempt bulk delete on Book 1 & Book 3
    $delBlockedActive = LibraryService::bulkDeleteBooks($conn, $inst1_id, [$book1_id, $book3_id], 'test_admin@example.invalid');
    assertTest($delBlockedActive['success'] === false, "bulkDeleteBooks blocked when active loan exists");
    assertTest(strpos($delBlockedActive['message'], 'historical lending transaction') !== false, "Error message explains transaction history constraint");

    // 4b. Single deleteBook also blocked on active loan
    $singleDelActive = LibraryService::deleteBook($conn, $inst1_id, $book1_id, 'test_admin@example.invalid');
    assertTest($singleDelActive['success'] === false, "deleteBook blocked when active loan exists");

    // 4c. Historical returned transaction on Book 1
    $conn->query("UPDATE library_transactions SET status = 'returned', return_date = CURDATE() WHERE id = $loanTxId");

    // Negative Test: Bulk delete MUST be rejected for a book with RETURNED transaction history
    $delBlockedReturned = LibraryService::bulkDeleteBooks($conn, $inst1_id, [$book1_id], 'test_admin@example.invalid');
    assertTest($delBlockedReturned['success'] === false, "bulkDeleteBooks blocked for book with RETURNED transaction history");
    assertTest(strpos($delBlockedReturned['message'], 'historical lending transaction') !== false, "Error message confirms historical transaction protection");

    // Negative Test: Single deleteBook MUST be rejected for a book with RETURNED transaction history
    $singleDelReturned = LibraryService::deleteBook($conn, $inst1_id, $book1_id, 'test_admin@example.invalid');
    assertTest($singleDelReturned['success'] === false, "deleteBook blocked for book with RETURNED transaction history");

    // 4d. Historical lost transaction on Book 1
    $conn->query("UPDATE library_transactions SET status = 'lost' WHERE id = $loanTxId");

    // Negative Test: Bulk delete MUST be rejected for a book with LOST transaction history
    $delBlockedLost = LibraryService::bulkDeleteBooks($conn, $inst1_id, [$book1_id], 'test_admin@example.invalid');
    assertTest($delBlockedLost['success'] === false, "bulkDeleteBooks blocked for book with LOST transaction history");

    // Negative Test: Single deleteBook MUST be rejected for a book with LOST transaction history
    $singleDelLost = LibraryService::deleteBook($conn, $inst1_id, $book1_id, 'test_admin@example.invalid');
    assertTest($singleDelLost['success'] === false, "deleteBook blocked for book with LOST transaction history");

    // Clean up test transaction to test reservation rule
    $conn->query("DELETE FROM library_transactions WHERE id = $loanTxId");

    // 4e. Reservation on Book 1
    $conn->query("INSERT INTO library_reservations (institution_id, book_id, borrower_type, student_id, status) VALUES ($inst1_id, $book1_id, 'student', $reservationStudentId, 'waiting')");
    $resvId = (int)$conn->insert_id;

    $delBlockedResv = LibraryService::bulkDeleteBooks($conn, $inst1_id, [$book1_id], 'test_admin@example.invalid');
    assertTest($delBlockedResv['success'] === false, "bulkDeleteBooks blocked when reservation exists");
    assertTest(strpos($delBlockedResv['message'], 'reservation record') !== false, "Error message explains reservation constraint");

    $singleDelResv = LibraryService::deleteBook($conn, $inst1_id, $book1_id, 'test_admin@example.invalid');
    assertTest($singleDelResv['success'] === false, "deleteBook blocked when reservation exists");

    // Cancel reservation
    $conn->query("DELETE FROM library_reservations WHERE id = $resvId");

    // 4f. Delete clean book 3 (zero transactions, zero reservations)
    $delClean = LibraryService::bulkDeleteBooks($conn, $inst1_id, [$book3_id], 'test_admin@example.invalid');
    assertTest($delClean['success'] === true, "Clean book 3 (zero history) deleted successfully via bulkDeleteBooks");
    $cntAfterDel = (int)$conn->query("SELECT COUNT(*) as c FROM library_books WHERE id = $book3_id")->fetch_assoc()['c'];
    assertTest($cntAfterDel === 0, "Book 3 removed from database");

    // =========================================================================
    // Test 5: Two-Step CSV Import: Step 1 Dry-Run Validation & Formula Defense
    // =========================================================================
    $csvContent = "\xEF\xBB\xBF" . "Title,Author,ISBN,Publisher,Year,Category,Location / Rack,Total Qty,Available Qty,Price,Source,Source Detail\n" .
        "{$prefix}New Valid Book 1,Author A,978-0111111111,Pub A,2024,Physics,Rack P-1,10,10,1500.00,purchase,Batch 1\n" .
        ",Author B,978-0222222222,Pub B,2023,Chemistry,Rack C-1,5,5,1200.00,purchase,Missing Title\n" .
        "{$prefix}Invalid Qty Book,Author C,978-0333333333,Pub C,2022,Math,Rack M-1,2,5,800.00,donation,Avail > Total\n" .
        "{$prefix}Duplicate File Book 1,Author D,978-0444444444,Pub D,2021,CS,Rack CS-1,2,2,900.00,purchase,First Occurrence\n" .
        "{$prefix}Duplicate File Book 2,Author D,978-0444444444,Pub D,2021,CS,Rack CS-1,2,2,900.00,purchase,Second Occurrence\n" .
        "{$prefix}Formula Injection Book,=SUM(A1:A10),978-0555555555,Pub F,2020,Security,Rack SEC-1,3,3,1000.00,purchase,+malicious_detail\n" .
        "{$prefix}Existing Catalog Duplicate,Author E,{$b1_isbn},MIT Press,2020,AI,Rack AI-1,4,4,2000.00,purchase,Existing ISBN\n";

    $tempCsv = tempnam(sys_get_temp_dir(), 'lib_csv_test_');
    file_put_contents($tempCsv, $csvContent);
    $tempCsvFiles[] = $tempCsv;

    $valRes = LibraryService::validateBooksCsv($conn, $inst1_id, [
        'name'     => 'test_catalog.csv',
        'tmp_name' => $tempCsv,
        'size'     => filesize($tempCsv)
    ]);

    assertTest($valRes['success'] === true, "validateBooksCsv executed successfully");
    $summary = $valRes['summary'];
    assertTest($summary['total_rows'] === 7, "Total rows parsed is 7 (got {$summary['total_rows']})");
    assertTest($summary['error_rows'] === 2, "Detected exactly 2 error rows (missing title, avail > total)");
    assertTest($summary['warning_rows'] === 2, "Detected exactly 2 warning rows (file duplicate, existing catalog ISBN)");
    assertTest($summary['valid_rows'] === 3, "Detected 3 clean valid rows (including sanitized formula book)");

    // Verify formula injection sanitization in parsed row
    $formulaRow = null;
    foreach ($valRes['rows'] as $vr) {
        if (strpos($vr['title'], 'Formula Injection Book') !== false) {
            $formulaRow = $vr;
            break;
        }
    }
    assertTest($formulaRow !== null, "Formula injection book found in parsed rows");
    assertTest($formulaRow['author'] === "'=SUM(A1:A10)", "Author formula trigger was prepended with single quote ('=SUM(A1:A10))");
    assertTest($formulaRow['source_detail'] === "'+malicious_detail", "Detail trigger was prepended with single quote ('+malicious_detail)");

    // =========================================================================
    // Test 6: Two-Step CSV Import: Step 2 Confirmed Transactional Import
    // =========================================================================
    // 6a. Import with 'skip' strategy for duplicates
    $impSkipRes = LibraryService::executeBooksImport($conn, $inst1_id, $valRes['rows'], 'skip', 'test_admin@example.invalid');
    assertTest($impSkipRes['success'] === true, "executeBooksImport with strategy 'skip' succeeded");
    assertTest($impSkipRes['inserted'] === 3, "Inserted 3 non-duplicate valid/warning rows (got {$impSkipRes['inserted']})");
    assertTest($impSkipRes['skipped'] === 4, "Skipped 4 rows (2 error rows + 1 in-batch duplicate + 1 existing catalog duplicate) (got {$impSkipRes['skipped']})");

    // Verify newly inserted book in DB
    $newBookCheck = $conn->query("SELECT id, title, total_qty FROM library_books WHERE institution_id = $inst1_id AND title = '{$prefix}New Valid Book 1'")->fetch_assoc();
    assertTest($newBookCheck !== null && (int)$newBookCheck['total_qty'] === 10, "New Valid Book 1 was inserted with total_qty 10");

    // 6b. Import with 'update_stock' strategy for duplicate ISBN
    $updateRow = [
        [
            'status'        => 'warning',
            'title'         => $b1_title,
            'isbn'          => $b1_isbn,
            'location_rack' => 'Rack UPDATED-01',
            'total_qty'     => 4,
            'available_qty' => 4,
            'price'         => 5000.00
        ]
    ];
    $b1_prev_total = (int)$conn->query("SELECT total_qty FROM library_books WHERE id = $book1_id")->fetch_assoc()['total_qty'];
    $impUpdRes = LibraryService::executeBooksImport($conn, $inst1_id, $updateRow, 'update_stock', 'test_admin@example.invalid');
    assertTest($impUpdRes['success'] === true, "executeBooksImport with strategy 'update_stock' succeeded");
    assertTest($impUpdRes['updated'] === 1, "Exactly 1 existing record updated");

    $b1_new_total = (int)$conn->query("SELECT total_qty, location_rack FROM library_books WHERE id = $book1_id")->fetch_assoc()['total_qty'];
    assertTest($b1_new_total === ($b1_prev_total + 4), "Book 1 total_qty increased by 4 on duplicate update (from $b1_prev_total to $b1_new_total)");

    // 6c. Server-Side Re-validation in Step 2: Attempt tampered row (e.g. empty title or negative avail qty)
    $tamperedRows = [
        [
            'title'         => '', // Empty title
            'isbn'          => '978-9999999999',
            'total_qty'     => 5,
            'available_qty' => 5
        ],
        [
            'title'         => 'Tampered Negative Avail',
            'isbn'          => '978-8888888888',
            'total_qty'     => 5,
            'available_qty' => -1 // Invalid available qty
        ],
        [
            'title'         => 'Tampered Avail Exceeding Total',
            'isbn'          => '978-7777777777',
            'total_qty'     => 5,
            'available_qty' => 10 // Avail > Total
        ]
    ];
    $tamperedRes = LibraryService::executeBooksImport($conn, $inst1_id, $tamperedRows, 'skip', 'test_admin@example.invalid');
    assertTest($tamperedRes['success'] === true && $tamperedRes['inserted'] === 0 && $tamperedRes['skipped'] === 3, "executeBooksImport safely rejected all 3 tampered client rows via server-side revalidation");

} catch (Throwable $e) {
    $failed = true;
    echo "\n❌ FAIL: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
} finally {
    // 3. Guaranteed Teardown
    foreach ($tempCsvFiles as $f) {
        if (file_exists($f)) @unlink($f);
    }
    if ($inst1_id > 0 || $inst2_id > 0) {
        $conn->query("DELETE FROM library_transactions WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM library_reservations WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM library_books WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM students WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM institutions WHERE id IN ($inst1_id, $inst2_id)");
        echo "\n🧹 Teardown completed: all DEV_TEST_BULK records and temporary files removed.\n";
    }
}

if ($failed) {
    echo "\n❌ TEST SUITE FAILED\n";
    exit(1);
}

echo "\n🎉 ALL LIBRARY PHASE 2 (BULK & IMPORT) TESTS PASSED!\n";
