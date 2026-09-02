<?php
/**
 * Automated Test: Library Catalog Multi-Field Search, Filtering, Sorting, and Clamping
 * Validates Milestone 1 deliverables from library.md
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/LibraryService.php';
require_once __DIR__ . '/../includes/PreviewService.php';

function assertTest(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: {$message}");
    }
    echo "✅ PASS: {$message}\n";
}

echo "=== Running Library Catalog Milestone 1 Regression Tests ===\n\n";

$inst1_id = 0;
$inst2_id = 0;
$failed = false;
$prefix = 'DEV_TEST_LIB_' . time() . '_';

try {
    // 1. Setup Test Institutions
    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES ('{$prefix}Inst1', '{$prefix}inst1@example.invalid', 'approved', 1)");
    $inst1_id = (int)$conn->insert_id;

    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES ('{$prefix}Inst2', '{$prefix}inst2@example.invalid', 'approved', 1)");
    $inst2_id = (int)$conn->insert_id;

    assertTest($inst1_id > 0 && $inst2_id > 0, "Test institutions created successfully ($inst1_id, $inst2_id)");

    // 2. Insert Test Books for Inst 1
    $booksData1 = [
        ['title' => "{$prefix}Algorithms in C", 'author' => 'Robert Sedgewick', 'isbn' => '978-0201314526', 'publisher' => 'Addison-Wesley', 'category' => 'Computer Science', 'location_rack' => 'Rack CS-1', 'total_qty' => 5, 'available_qty' => 5, 'book_source' => 'purchase', 'price' => 4500.00],
        ['title' => "{$prefix}Clean Code", 'author' => 'Robert C. Martin', 'isbn' => '978-0132350884', 'publisher' => 'Prentice Hall', 'category' => 'Software Engineering', 'location_rack' => 'Rack CS-2', 'total_qty' => 3, 'available_qty' => 1, 'book_source' => 'donation', 'price' => 3800.00],
        ['title' => "{$prefix}Operating System Concepts", 'author' => 'Abraham Silberschatz', 'isbn' => '978-1118063330', 'publisher' => 'Wiley', 'category' => 'Computer Science', 'location_rack' => 'Rack CS-1', 'total_qty' => 4, 'available_qty' => 0, 'book_source' => 'grant', 'price' => 5200.00],
        ['title' => "{$prefix}Principles of Physics", 'author' => 'David Halliday', 'isbn' => '978-1118230749', 'publisher' => 'Wiley', 'category' => 'Physics', 'location_rack' => 'Rack PH-1', 'total_qty' => 2, 'available_qty' => 2, 'book_source' => 'purchase', 'price' => 2900.00],
        ['title' => "{$prefix}Database System Concepts", 'author' => 'Henry F. Korth', 'isbn' => '978-0078022159', 'publisher' => 'McGraw-Hill', 'category' => 'Computer Science', 'location_rack' => 'Rack CS-3', 'total_qty' => 6, 'available_qty' => 6, 'book_source' => 'purchase', 'price' => 4100.00],
    ];

    $insStmt = $conn->prepare("INSERT INTO library_books (institution_id, title, author, isbn, publisher, category, location_rack, total_qty, available_qty, book_source, price) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($booksData1 as $b) {
        $insStmt->bind_param("issssssiisd", $inst1_id, $b['title'], $b['author'], $b['isbn'], $b['publisher'], $b['category'], $b['location_rack'], $b['total_qty'], $b['available_qty'], $b['book_source'], $b['price']);
        $insStmt->execute();
    }
    $insStmt->close();

    // Insert 1 book for Inst 2
    $insStmt2 = $conn->prepare("INSERT INTO library_books (institution_id, title, author, isbn, publisher, category, location_rack, total_qty, available_qty, book_source, price) VALUES (?, ?, 'Other Author', '978-9999999999', 'Other Pub', 'History', 'Rack H-1', 2, 2, 'purchase', 1000.00)");
    $inst2_title = "{$prefix}World History";
    $insStmt2->bind_param("is", $inst2_id, $inst2_title);
    $insStmt2->execute();
    $insStmt2->close();

    // Test 1: Multi-tenant Scoping
    $res1 = LibraryService::getBooksList($conn, $inst1_id, ['search' => $prefix]);
    assertTest($res1['total_records'] === 5, "Inst 1 sees exactly 5 books (got {$res1['total_records']})");
    $res2 = LibraryService::getBooksList($conn, $inst2_id, ['search' => $prefix]);
    assertTest($res2['total_records'] === 1, "Inst 2 sees exactly 1 book (got {$res2['total_records']})");

    // Test 2: Search across multiple fields
    // Title search
    $s_title = LibraryService::getBooksList($conn, $inst1_id, ['search' => 'Clean Code']);
    assertTest($s_title['total_records'] === 1 && strpos($s_title['books'][0]['title'], 'Clean Code') !== false, "Search matches title 'Clean Code'");

    // Author search
    $s_author = LibraryService::getBooksList($conn, $inst1_id, ['search' => 'Silberschatz']);
    assertTest($s_author['total_records'] === 1 && $s_author['books'][0]['author'] === 'Abraham Silberschatz', "Search matches author 'Silberschatz'");

    // ISBN search
    $s_isbn = LibraryService::getBooksList($conn, $inst1_id, ['search' => '978-0201314526']);
    assertTest($s_isbn['total_records'] === 1 && $s_isbn['books'][0]['isbn'] === '978-0201314526', "Search matches ISBN");

    // Publisher search
    $s_pub = LibraryService::getBooksList($conn, $inst1_id, ['search' => 'Wiley']);
    assertTest($s_pub['total_records'] === 2, "Search matches publisher 'Wiley' (got 2 books)");

    // Rack search
    $s_rack = LibraryService::getBooksList($conn, $inst1_id, ['search' => 'Rack PH-1']);
    assertTest($s_rack['total_records'] === 1 && $s_rack['books'][0]['location_rack'] === 'Rack PH-1', "Search matches rack 'Rack PH-1'");

    // Category search
    $s_cat = LibraryService::getBooksList($conn, $inst1_id, ['search' => 'Physics']);
    assertTest($s_cat['total_records'] === 1 && $s_cat['books'][0]['category'] === 'Physics', "Search matches category 'Physics'");

    // Test 3: Filter by Category
    $f_cat = LibraryService::getBooksList($conn, $inst1_id, ['category' => 'Computer Science']);
    assertTest($f_cat['total_records'] === 3, "Category filter 'Computer Science' returns 3 books");

    // Test 4: Filter by Rack
    $f_rack = LibraryService::getBooksList($conn, $inst1_id, ['rack' => 'Rack CS-1']);
    assertTest($f_rack['total_records'] === 2, "Rack filter 'Rack CS-1' returns 2 books");

    // Test 5: Filter by Source (using both source and book_source keys)
    $f_src = LibraryService::getBooksList($conn, $inst1_id, ['book_source' => 'donation']);
    assertTest($f_src['total_records'] === 1, "book_source filter 'donation' returns 1 book");

    $f_src2 = LibraryService::getBooksList($conn, $inst1_id, ['source' => 'grant']);
    assertTest($f_src2['total_records'] === 1, "source filter 'grant' returns 1 book");

    // Test 6: Filter by Stock Status
    $f_avail = LibraryService::getBooksList($conn, $inst1_id, ['stock_status' => 'available']);
    assertTest($f_avail['total_records'] === 4, "Stock status 'available' returns 4 books with available_qty > 0");

    $f_low = LibraryService::getBooksList($conn, $inst1_id, ['stock_status' => 'low_stock']);
    assertTest($f_low['total_records'] === 2, "Stock status 'low_stock' returns 2 books (qty 1 or 2)");

    $f_out = LibraryService::getBooksList($conn, $inst1_id, ['stock_status' => 'out_of_stock']);
    assertTest($f_out['total_records'] === 1 && (int)$f_out['books'][0]['available_qty'] === 0, "Stock status 'out_of_stock' returns 1 book with available_qty = 0");

    // Test 7: Sorting
    $sort_az = LibraryService::getBooksList($conn, $inst1_id, ['sort_by' => 'title_asc']);
    $firstTitle = $sort_az['books'][0]['title'];
    assertTest(strpos($firstTitle, 'Algorithms in C') !== false, "Sort 'title_asc' puts 'Algorithms in C' first (got: $firstTitle)");

    $sort_za = LibraryService::getBooksList($conn, $inst1_id, ['sort_by' => 'title_desc']);
    $firstTitleZA = $sort_za['books'][0]['title'];
    assertTest(strpos($firstTitleZA, 'Principles of Physics') !== false, "Sort 'title_desc' puts 'Principles of Physics' first (got: $firstTitleZA)");

    $sort_qty = LibraryService::getBooksList($conn, $inst1_id, ['sort_by' => 'available_qty_desc']);
    assertTest((int)$sort_qty['books'][0]['available_qty'] === 6, "Sort 'available_qty_desc' puts qty 6 first");

    // Test 8: Pagination and Page Clamping
    $p_clamped = LibraryService::getBooksList($conn, $inst1_id, ['per_page' => 2, 'page' => 99]);
    assertTest($p_clamped['total_pages'] === 3, "Total pages for 5 items at 2/page is 3");
    assertTest($p_clamped['current_page'] === 3, "Requested page 99 is clamped to max page 3 (got {$p_clamped['current_page']})");
    assertTest(count($p_clamped['books']) === 1, "Page 3 of 5 items at 2/page contains exactly 1 book");

    // Test 9: Helper functions
    $cats = LibraryService::getCategories($conn, $inst1_id);
    assertTest(count($cats) === 3 && in_array('Computer Science', $cats), "getCategories returns 3 distinct categories for Inst 1");

    $racks = LibraryService::getRacks($conn, $inst1_id);
    assertTest(count($racks) === 4 && in_array('Rack CS-1', $racks), "getRacks returns 4 distinct racks for Inst 1");

    $sources = LibraryService::getSources($conn, $inst1_id);
    assertTest(count($sources) === 3 && in_array('purchase', $sources), "getSources returns 3 distinct sources for Inst 1");

    // Test 10: Unpaginated Export & PreviewService Data Resolution
    $exportRows = LibraryService::getBooksForExport($conn, $inst1_id);
    assertTest(count($exportRows) === 5, "getBooksForExport returns all 5 books without pagination limit");

    $exportFiltered = LibraryService::getBooksForExport($conn, $inst1_id, ['book_source' => 'purchase']);
    assertTest(count($exportFiltered) === 3, "getBooksForExport with book_source='purchase' returns 3 books");

    $previewService = new PreviewService($conn, $inst1_id);
    $previewAll = $previewService->resolvePreviewData('library_books', 'csv', ['source' => 'library_books'], 'Inst1');
    assertTest($previewAll !== null && $previewAll['total_records'] === 5, "PreviewService::resolvePreviewData returns all 5 books (no 0-result collision on report source)");

    $previewDonation = $previewService->resolvePreviewData('library_books', 'csv', ['source' => 'library_books', 'book_source' => 'donation'], 'Inst1');
    assertTest($previewDonation !== null && $previewDonation['total_records'] === 1, "PreviewService::resolvePreviewData correctly filters book_source='donation'");

} catch (Throwable $e) {
    $failed = true;
    echo "\n❌ FAIL: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
} finally {
    // 3. Guaranteed Teardown
    if ($inst1_id > 0 || $inst2_id > 0) {
        $conn->query("DELETE FROM library_books WHERE institution_id IN ($inst1_id, $inst2_id)");
        $conn->query("DELETE FROM institutions WHERE id IN ($inst1_id, $inst2_id)");
        echo "\n🧹 Teardown completed: all DEV_TEST records removed.\n";
    }
}

if ($failed) {
    echo "\n❌ TEST SUITE FAILED\n";
    exit(1);
}

echo "\n🎉 ALL LIBRARY CATALOG TESTS PASSED!\n";
