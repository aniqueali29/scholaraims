<?php
/**
 * ScholarAIMS - Phase 4.5 Tracks 4.5.2 & 4.5.3
 * Comprehensive Library Operations & Multi-Tenant Borrower Boundary Test Suite
 *
 * Covers:
 * 1. Book CRUD & Stock Math (Create, edit, delete active loan guard, delete unissued)
 * 2. Stock Adjustment Engine & Movement History (add, deduct, set, history log)
 * 3. CSV Import Engine (Batch execution with skip and update_stock strategies)
 * 4. Student Borrower Issue & Duplicate Loan Guard (Active vs inactive, duplicate active loan)
 * 5. Staff Borrower Issue & Role Guard (Valid staff vs blocked staff and prohibited roles)
 * 6. Book Return & Fine Billing to Fee Invoice (Stock restoration, student fine billing m035)
 * 7. Book Renewal & Reservation Queue Collision Guard (Loan renewal, reservation hold blocking)
 * 8. Reservation Queue & Auto-Notification on Return (Waiting queue to notified state)
 * 9. Library Analytics & Dashboard Calculations (Aggregations, scoped counts, report matrix)
 * 10. Multi-Tenant Fail-Closed & Cross-Tenant Boundary Protection (Cross-tenant books, borrowers, transactions)
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/LibraryService.php';

function lib_test_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion Failed: " . $message);
    }
}

$testSuffix = strtoupper(bin2hex(random_bytes(4)));
$tenantA = 0;
$tenantB = 0;
$stdA1 = 0;
$stdA2 = 0;
$stdInactiveA = 0;
$staffA1 = 0;
$staffBlockedA = 0;
$staffProhibitedA = 0;
$stdB = 0;
$staffB = 0;
$sessionA = 0;
$sessionB = 0;
$exitCode = 0;
$booksToCleanup = [];
$institutionsToCleanup = [];

try {
    $_ENV['SMTP_ENABLED'] = 'true';
    $_ENV['SMTP_LIBRARY'] = 'true';
    $_ENV['MAIL_MODE'] = 'queue';
    echo "=== Running Phase 4.5 Library Operations & Borrower Boundaries Suite ===\n";

    // Setup Tenant A and Tenant B
    $stmtA = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES (?, ?, 'approved', 1)");
    $tNameA = "DEV_TEST_LIB_TENANT_A_" . $testSuffix;
    $tMailA = "tenant_a_" . strtolower($testSuffix) . "@scholaraims.test";
    $stmtA->bind_param("ss", $tNameA, $tMailA);
    lib_test_assert($stmtA->execute(), "Failed to create Tenant A institution.");
    $tenantA = (int)$stmtA->insert_id;
    $stmtA->close();
    $institutionsToCleanup[] = $tenantA;

    $stmtB = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES (?, ?, 'approved', 1)");
    $tNameB = "DEV_TEST_LIB_TENANT_B_" . $testSuffix;
    $tMailB = "tenant_b_" . strtolower($testSuffix) . "@scholaraims.test";
    $stmtB->bind_param("ss", $tNameB, $tMailB);
    lib_test_assert($stmtB->execute(), "Failed to create Tenant B institution.");
    $tenantB = (int)$stmtB->insert_id;
    $stmtB->close();
    $institutionsToCleanup[] = $tenantB;

    $adminEmailA = "admin_a_" . strtolower($testSuffix) . "@scholaraims.test";
    $adminEmailB = "admin_b_" . strtolower($testSuffix) . "@scholaraims.test";

    $sessionStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (?, ?, ?, '2026-07-01', '2027-06-30', 1)");
    $sessionNameA = "DEV_TEST Session A {$testSuffix}";
    $sessionStmt->bind_param('iss', $tenantA, $sessionNameA, $sessionNameA);
    lib_test_assert($sessionStmt->execute(), 'Failed to create Tenant A academic session.');
    $sessionA = (int)$sessionStmt->insert_id;
    $sessionNameB = "DEV_TEST Session B {$testSuffix}";
    $sessionStmt->bind_param('iss', $tenantB, $sessionNameB, $sessionNameB);
    lib_test_assert($sessionStmt->execute(), 'Failed to create Tenant B academic session.');
    $sessionB = (int)$sessionStmt->insert_id;
    $sessionStmt->close();

    // Setup Active Students for Tenant A
    $stStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, name, roll_no, email, status) VALUES (?, ?, ?, ?, ?, 'active')");
    $rollA1 = "LIB-R1-" . $testSuffix;
    $emailA1 = "student_a1_" . strtolower($testSuffix) . "@scholaraims.test";
    $nameA1 = "DEV_TEST Student A1 " . $testSuffix;
    $stStmt->bind_param("iisss", $tenantA, $sessionA, $nameA1, $rollA1, $emailA1);
    lib_test_assert($stStmt->execute(), "Failed to create Student A1.");
    $stdA1 = (int)$stStmt->insert_id;

    $rollA2 = "LIB-R2-" . $testSuffix;
    $emailA2 = "student_a2_" . strtolower($testSuffix) . "@scholaraims.test";
    $nameA2 = "DEV_TEST Student A2 " . $testSuffix;
    $stStmt->bind_param("iisss", $tenantA, $sessionA, $nameA2, $rollA2, $emailA2);
    lib_test_assert($stStmt->execute(), "Failed to create Student A2.");
    $stdA2 = (int)$stStmt->insert_id;

    // Inactive Student for Tenant A
    $inactStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, name, roll_no, email, status) VALUES (?, ?, ?, ?, ?, 'inactive')");
    $rollInact = "LIB-INACT-" . $testSuffix;
    $emailInact = "student_inact_" . strtolower($testSuffix) . "@scholaraims.test";
    $nameInact = "DEV_TEST Inactive Student " . $testSuffix;
    $inactStmt->bind_param("iisss", $tenantA, $sessionA, $nameInact, $rollInact, $emailInact);
    lib_test_assert($inactStmt->execute(), "Failed to create Inactive Student.");
    $stdInactiveA = (int)$inactStmt->insert_id;
    $inactStmt->close();

    // Student for Tenant B
    $rollB = "LIB-RB-" . $testSuffix;
    $emailB = "student_b_" . strtolower($testSuffix) . "@scholaraims.test";
    $nameB = "DEV_TEST Student B " . $testSuffix;
    $stStmt->bind_param("iisss", $tenantB, $sessionB, $nameB, $rollB, $emailB);
    lib_test_assert($stStmt->execute(), "Failed to create Student B.");
    $stdB = (int)$stStmt->insert_id;
    $stStmt->close();

    // Setup Staff Users for Tenant A
    $uStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, blocked) VALUES (?, ?, ?, 'hash', ?, ?)");

    // Active Teacher
    $sfNameA1 = "DEV_TEST Staff Teacher " . $testSuffix;
    $sfMailA1 = "staff_teacher_" . strtolower($testSuffix) . "@scholaraims.test";
    $roleTeacher = "teacher";
    $blocked0 = 0;
    $uStmt->bind_param("isssi", $tenantA, $sfNameA1, $sfMailA1, $roleTeacher, $blocked0);
    lib_test_assert($uStmt->execute(), "Failed to create Staff Teacher.");
    $staffA1 = (int)$uStmt->insert_id;

    // Blocked Staff
    $sfNameBlk = "DEV_TEST Staff Blocked " . $testSuffix;
    $sfMailBlk = "staff_blocked_" . strtolower($testSuffix) . "@scholaraims.test";
    $blocked1 = 1;
    $uStmt->bind_param("isssi", $tenantA, $sfNameBlk, $sfMailBlk, $roleTeacher, $blocked1);
    lib_test_assert($uStmt->execute(), "Failed to create Blocked Staff.");
    $staffBlockedA = (int)$uStmt->insert_id;

    // Prohibited Role (Parent)
    $sfNameProhib = "DEV_TEST Staff Prohibited " . $testSuffix;
    $sfMailProhib = "staff_prohib_" . strtolower($testSuffix) . "@scholaraims.test";
    $roleParent = "parent";
    $uStmt->bind_param("isssi", $tenantA, $sfNameProhib, $sfMailProhib, $roleParent, $blocked0);
    lib_test_assert($uStmt->execute(), "Failed to create Prohibited Role User.");
    $staffProhibitedA = (int)$uStmt->insert_id;

    // Staff for Tenant B
    $sfNameB = "DEV_TEST Staff B " . $testSuffix;
    $sfMailB = "staff_b_" . strtolower($testSuffix) . "@scholaraims.test";
    $uStmt->bind_param("isssi", $tenantB, $sfNameB, $sfMailB, $roleTeacher, $blocked0);
    lib_test_assert($uStmt->execute(), "Failed to create Staff B.");
    $staffB = (int)$uStmt->insert_id;
    $uStmt->close();

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 1: Book CRUD & Stock Math
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 1: Book CRUD & Stock Math ---\n";
    $bookData = [
        'title' => 'DEV_TEST Algorithms & Data Structures ' . $testSuffix,
        'author' => 'Thomas Cormen',
        'isbn' => 'ISBN-CRUD-' . $testSuffix,
        'publisher' => 'MIT Press',
        'publish_year' => '2022',
        'category' => 'Computer Science',
        'location_rack' => 'Rack-A1',
        'total_qty' => 5,
        'available_qty' => 5,
        'low_stock_threshold' => 2,
        'price' => 2500.00,
        'book_source' => 'purchase',
        'source_detail' => 'Central Library Grant'
    ];
    $addRes = LibraryService::addBook($conn, $tenantA, $bookData, $adminEmailA);
    lib_test_assert(($addRes['success'] ?? false) === true, "Failed to add book: " . ($addRes['message'] ?? ''));

    // Retrieve inserted book
    $chkBook = $conn->prepare("SELECT id, total_qty, available_qty FROM library_books WHERE institution_id = ? AND isbn = ?");
    $chkBook->bind_param("is", $tenantA, $bookData['isbn']);
    $chkBook->execute();
    $bRow = $chkBook->get_result()->fetch_assoc();
    $chkBook->close();
    lib_test_assert($bRow !== null, "Inserted book not found in database.");
    $book1Id = (int)$bRow['id'];
    $booksToCleanup[] = $book1Id;
    lib_test_assert((int)$bRow['total_qty'] === 5 && (int)$bRow['available_qty'] === 5, "Initial stock math incorrect.");

    // Edit Book Details
    $editData = array_merge($bookData, [
        'id' => $book1Id,
        'title' => 'DEV_TEST Advanced Algorithms ' . $testSuffix,
        'location_rack' => 'Rack-B2',
        'price' => 2800.00
    ]);
    $editRes = LibraryService::editBook($conn, $tenantA, $editData, $adminEmailA);
    lib_test_assert(($editRes['success'] ?? false) === true, "Failed to edit book.");

    // Verify deletion protection when active loans exist
    $dueDate = date('Y-m-d', strtotime('+14 days'));
    $issueTmp = LibraryService::issueBook($conn, $tenantA, [
        'book_id' => $book1Id,
        'borrower_type' => 'student',
        'borrower_id' => $stdA1,
        'due_date' => $dueDate
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($issueTmp['success'] ?? false) === true, "Failed to issue temporary loan.");

    $delBlocked = LibraryService::deleteBook($conn, $tenantA, $book1Id, $adminEmailA);
    lib_test_assert(($delBlocked['success'] ?? true) === false, "Book with active loan must NOT be deletable.");

    // Return the temporary loan so book can be manipulated
    $getTx = $conn->prepare("SELECT id FROM library_transactions WHERE book_id = ? AND institution_id = ? AND status = 'issued' LIMIT 1");
    $getTx->bind_param("ii", $book1Id, $tenantA);
    $getTx->execute();
    $txRow = $getTx->get_result()->fetch_assoc();
    $getTx->close();
    lib_test_assert($txRow !== null, "Issued transaction record missing.");
    $retTmp = LibraryService::returnBook($conn, $tenantA, ['transaction_id' => (int)$txRow['id']], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($retTmp['success'] ?? false) === true, "Failed to return temporary loan.");

    // Create a temporary book to test clean deletion
    $tempBookData = [
        'title' => 'DEV_TEST Temporary Book ' . $testSuffix,
        'author' => 'Temp Author',
        'total_qty' => 1,
        'available_qty' => 1,
        'isbn' => 'ISBN-TEMP-' . $testSuffix
    ];
    $addTemp = LibraryService::addBook($conn, $tenantA, $tempBookData, $adminEmailA);
    lib_test_assert(($addTemp['success'] ?? false) === true, "Failed to add temporary book: " . ($addTemp['message'] ?? ''));
    $tempId = (int)($addTemp['book_id'] ?? 0);
    $delRes = LibraryService::deleteBook($conn, $tenantA, $tempId, $adminEmailA);
    lib_test_assert(($delRes['success'] ?? false) === true, "Unissued book deletion should succeed.");
    echo "  [PASS] Book CRUD, stock validation, active loan deletion guard, and clean deletion verified\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 2: Stock Adjustment Engine & Movement History
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 2: Stock Adjustment Engine & Movement History ---\n";
    $adjBookData = [
        'title' => 'DEV_TEST Stock Physics ' . $testSuffix,
        'author' => 'Physics Author',
        'isbn' => 'ISBN-STOCK-' . $testSuffix,
        'total_qty' => 10,
        'available_qty' => 10,
        'price' => 1200.00
    ];
    $addAdj = LibraryService::addBook($conn, $tenantA, $adjBookData, $adminEmailA);
    lib_test_assert(($addAdj['success'] ?? false) === true, "Failed to add stock test book.");
    $adjBookId = (int)($addAdj['book_id'] ?? 0);
    $booksToCleanup[] = $adjBookId;

    // 1. Add Stock (+5)
    $adjAdd = LibraryService::bulkAdjustStock($conn, $tenantA, [$adjBookId], 'add', 5, 'New shipment received', $adminEmailA);
    lib_test_assert(($adjAdd['success'] ?? false) === true, "Stock add failed.");
    $bAfterAdd = LibraryService::getBookById($conn, $tenantA, $adjBookId);
    lib_test_assert((int)$bAfterAdd['total_qty'] === 15 && (int)$bAfterAdd['available_qty'] === 15, "Stock add count mismatch.");

    // 2. Deduct Stock (-3)
    $adjDed = LibraryService::bulkAdjustStock($conn, $tenantA, [$adjBookId], 'deduct', 3, 'Damaged copies discarded', $adminEmailA);
    lib_test_assert(($adjDed['success'] ?? false) === true, "Stock deduct failed.");
    $bAfterDed = LibraryService::getBookById($conn, $tenantA, $adjBookId);
    lib_test_assert((int)$bAfterDed['total_qty'] === 12 && (int)$bAfterDed['available_qty'] === 12, "Stock deduct count mismatch.");

    // 3. Set Stock Absolute (8)
    $adjSet = LibraryService::bulkAdjustStock($conn, $tenantA, [$adjBookId], 'set', 8, 'Physical inventory audit', $adminEmailA);
    lib_test_assert(($adjSet['success'] ?? false) === true, "Stock set failed.");
    $bAfterSet = LibraryService::getBookById($conn, $tenantA, $adjBookId);
    lib_test_assert((int)$bAfterSet['total_qty'] === 8 && (int)$bAfterSet['available_qty'] === 8, "Stock set count mismatch.");

    // 4. Verify Movement History Log
    $history = LibraryService::getStockAdjustmentHistory($conn, $tenantA, $adjBookId);
    lib_test_assert(count($history) >= 3, "Stock adjustment history must record at least 3 entries.");
    lib_test_assert($history[0]['adjustment_mode'] === 'set' && (int)$history[0]['new_total_qty'] === 8, "Latest history entry mismatch.");
    echo "  [PASS] Stock adjustments (add, deduct, set) and audit history log verified\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 3: CSV Import Engine
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 3: CSV Import Engine ---\n";
    $importIsbn1 = 'ISBN-IMP1-' . $testSuffix;
    $importIsbn2 = 'ISBN-IMP2-' . $testSuffix;
    $importRows = [
        [
            'title' => 'DEV_TEST Chemistry Fundamentals ' . $testSuffix,
            'author' => 'Raymond Chang',
            'isbn' => $importIsbn1,
            'publisher' => 'McGraw Hill',
            'publish_year' => '2021',
            'category' => 'Chemistry',
            'location_rack' => 'Rack-C1',
            'total_qty' => 4,
            'available_qty' => 4,
            'price' => 1800.00,
            'book_source' => 'purchase',
            'source_detail' => 'Annual Lab Grant'
        ],
        [
            'title' => 'DEV_TEST Organic Chemistry ' . $testSuffix,
            'author' => 'Paula Yurkanis',
            'isbn' => $importIsbn2,
            'publisher' => 'Pearson',
            'publish_year' => '2020',
            'category' => 'Chemistry',
            'location_rack' => 'Rack-C2',
            'total_qty' => 6,
            'available_qty' => 6,
            'price' => 2200.00,
            'book_source' => 'purchase',
            'source_detail' => 'Annual Lab Grant'
        ]
    ];

    // 1. Initial Import (skip strategy)
    $impRes = LibraryService::executeBooksImport($conn, $tenantA, $importRows, 'skip', $adminEmailA);
    lib_test_assert(($impRes['success'] ?? false) === true, "CSV batch import failed.");
    lib_test_assert((int)$impRes['inserted'] === 2, "Imported rows count mismatch.");

    // Retrieve imported books for cleanup tracking
    $impBook1 = $conn->query("SELECT id FROM library_books WHERE institution_id = {$tenantA} AND isbn = '{$importIsbn1}'")->fetch_assoc();
    if ($impBook1) $booksToCleanup[] = (int)$impBook1['id'];
    $impBook2 = $conn->query("SELECT id FROM library_books WHERE institution_id = {$tenantA} AND isbn = '{$importIsbn2}'")->fetch_assoc();
    if ($impBook2) $booksToCleanup[] = (int)$impBook2['id'];

    // 2. Re-import with duplicate 'update_stock' strategy (+3 copies)
    $reimportRows = [
        [
            'title' => 'DEV_TEST Chemistry Fundamentals ' . $testSuffix,
            'isbn' => $importIsbn1,
            'total_qty' => 3,
            'available_qty' => 3,
            'location_rack' => 'Rack-C1'
        ]
    ];
    $reimpRes = LibraryService::executeBooksImport($conn, $tenantA, $reimportRows, 'update_stock', $adminEmailA);
    lib_test_assert(($reimpRes['success'] ?? false) === true, "Re-import update_stock failed.");
    lib_test_assert((int)$reimpRes['updated'] === 1, "Duplicate row not updated via update_stock.");

    $chkUpdated = LibraryService::getBookById($conn, $tenantA, (int)$impBook1['id']);
    lib_test_assert((int)$chkUpdated['total_qty'] === 7 && (int)$chkUpdated['available_qty'] === 7, "Stock must increase from 4 to 7.");
    echo "  [PASS] CSV batch import executed with 'skip' and 'update_stock' duplicate handling\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 4: Student Borrower Issue & Duplicate Loan Guard
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 4: Student Borrower Issue & Duplicate Loan Guard ---\n";
    $bookOptions = LibraryService::searchIssueOptions($conn, $tenantA, 'book', $testSuffix);
    lib_test_assert(count($bookOptions) > 0 && in_array($book1Id, array_column($bookOptions, 'id'), true), "Bounded issue lookup finds matching available books.");
    $foreignBookOptions = LibraryService::searchIssueOptions($conn, $tenantB, 'book', $bookData['isbn']);
    lib_test_assert(count($foreignBookOptions) === 0, "Issue option search is tenant-isolated.");
    $studentOptions = LibraryService::searchIssueOptions($conn, $tenantA, 'student', $rollA1);
    lib_test_assert(count($studentOptions) === 1 && (int)$studentOptions[0]['id'] === $stdA1, "Issue lookup resolves active student by roll number.");
    $staffOptions = LibraryService::searchIssueOptions($conn, $tenantA, 'staff', $sfNameA1);
    lib_test_assert(count($staffOptions) === 1 && (int)$staffOptions[0]['id'] === $staffA1, "Issue lookup resolves eligible active staff.");
    $blockedStaffOptions = LibraryService::searchIssueOptions($conn, $tenantA, 'staff', $sfNameBlk);
    lib_test_assert(count($blockedStaffOptions) === 0, "Issue lookup excludes blocked staff.");
    // 1. Attempt issue to inactive student
    $inactIssue = LibraryService::issueBook($conn, $tenantA, [
        'book_id' => $book1Id,
        'borrower_type' => 'student',
        'borrower_id' => $stdInactiveA,
        'due_date' => $dueDate
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($inactIssue['success'] ?? true) === false, "Inactive student borrower must be rejected.");

    // 2. Valid issue to active student
    $bookBefore = LibraryService::getBookById($conn, $tenantA, $book1Id);
    $availBefore = (int)$bookBefore['available_qty'];

    $validIssue = LibraryService::issueBook($conn, $tenantA, [
        'book_id' => $book1Id,
        'borrower_type' => 'student',
        'borrower_id' => $stdA1,
        'due_date' => $dueDate
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($validIssue['success'] ?? false) === true, "Valid book issue to student failed: " . ($validIssue['message'] ?? ''));

    $bookAfter = LibraryService::getBookById($conn, $tenantA, $book1Id);
    lib_test_assert((int)$bookAfter['available_qty'] === $availBefore - 1, "Available quantity must decrement by 1 on issue.");

    // 3. Attempt duplicate active issue of the same book to the same student
    $dupIssue = LibraryService::issueBook($conn, $tenantA, [
        'book_id' => $book1Id,
        'borrower_type' => 'student',
        'borrower_id' => $stdA1,
        'due_date' => $dueDate
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($dupIssue['success'] ?? true) === false, "Duplicate active loan of same book to same student must be rejected.");
    echo "  [PASS] Student active status enforced, stock decremented, duplicate loan guard active\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 5: Staff Borrower Issue & Role Guard
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 5: Staff Borrower Issue & Role Guard ---\n";
    // 1. Attempt issue to blocked staff
    $blkIssue = LibraryService::issueBook($conn, $tenantA, [
        'book_id' => $book1Id,
        'borrower_type' => 'staff',
        'borrower_id' => $staffBlockedA,
        'due_date' => $dueDate
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($blkIssue['success'] ?? true) === false, "Blocked staff borrower must be rejected.");

    // 2. Attempt issue to prohibited role (parent)
    $prohibIssue = LibraryService::issueBook($conn, $tenantA, [
        'book_id' => $book1Id,
        'borrower_type' => 'staff',
        'borrower_id' => $staffProhibitedA,
        'due_date' => $dueDate
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($prohibIssue['success'] ?? true) === false, "Prohibited user role must be rejected as staff borrower.");

    // 3. Valid issue to active teacher staff
    $validStaffIssue = LibraryService::issueBook($conn, $tenantA, [
        'book_id' => $book1Id,
        'borrower_type' => 'staff',
        'borrower_id' => $staffA1,
        'due_date' => $dueDate
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($validStaffIssue['success'] ?? false) === true, "Valid staff book issue failed: " . ($validStaffIssue['message'] ?? ''));
    echo "  [PASS] Staff borrower role and blocked state guards strictly enforced\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 6: Book Return & Fine Billing to Fee Invoice (m035)
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 6: Book Return & Fine Billing to Fee Invoice ---\n";
    // Locate student A1's active loan on book1
    $txStudentStmt = $conn->prepare("SELECT id FROM library_transactions WHERE book_id = ? AND student_id = ? AND status = 'issued' AND institution_id = ? LIMIT 1");
    $txStudentStmt->bind_param("iii", $book1Id, $stdA1, $tenantA);
    $txStudentStmt->execute();
    $txStd = $txStudentStmt->get_result()->fetch_assoc();
    $txStudentStmt->close();
    lib_test_assert($txStd !== null, "Active student loan not found.");
    $stdTxId = (int)$txStd['id'];

    $availBeforeRet = (int)(LibraryService::getBookById($conn, $tenantA, $book1Id)['available_qty']);

    // Return with late fine PKR 150.00
    $retRes = LibraryService::returnBook($conn, $tenantA, [
        'transaction_id' => $stdTxId,
        'fine_amount' => 150.00,
        'notes' => 'Returned 3 days late'
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($retRes['success'] ?? false) === true, "Return book with fine failed: " . ($retRes['message'] ?? ''));

    // Verify stock restored
    $availAfterRet = (int)(LibraryService::getBookById($conn, $tenantA, $book1Id)['available_qty']);
    lib_test_assert($availAfterRet === $availBeforeRet + 1, "Available stock must increment by 1 upon return.");

    // Verify fine recorded and fee invoice generated
    $chkTx = $conn->prepare("SELECT status, fine_amount, fee_invoice_id FROM library_transactions WHERE id = ?");
    $chkTx->bind_param("i", $stdTxId);
    $chkTx->execute();
    $txData = $chkTx->get_result()->fetch_assoc();
    $chkTx->close();
    lib_test_assert($txData['status'] === 'returned', "Transaction status must be 'returned'.");
    lib_test_assert(abs((float)$txData['fine_amount'] - 150.00) < 0.01, "Fine amount mismatch.");
    lib_test_assert(!empty($txData['fee_invoice_id']), "Student late fine must generate a fee invoice.");

    // Return staff loan cleanly (no invoice generated for staff)
    $txStaffStmt = $conn->prepare("SELECT id FROM library_transactions WHERE book_id = ? AND staff_id = ? AND status = 'issued' AND institution_id = ? LIMIT 1");
    $txStaffStmt->bind_param("iii", $book1Id, $staffA1, $tenantA);
    $txStaffStmt->execute();
    $txStaff = $txStaffStmt->get_result()->fetch_assoc();
    $txStaffStmt->close();
    lib_test_assert($txStaff !== null, "Active staff loan not found.");
    $retStaff = LibraryService::returnBook($conn, $tenantA, ['transaction_id' => (int)$txStaff['id']], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($retStaff['success'] ?? false) === true, "Staff return failed.");
    echo "  [PASS] Book return, stock restoration, and student late fine fee invoice generation verified\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 7: Book Renewal & Reservation Queue Collision Guard
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 7: Book Renewal & Reservation Queue Collision Guard ---\n";
    // Create dedicated single-copy book so issuing depletes stock to 0 (enabling reservations)
    $resvBookData = [
        'title' => 'DEV_TEST Reservation Dynamics ' . $testSuffix,
        'author' => 'Reservation Author',
        'isbn' => 'ISBN-RESV-' . $testSuffix,
        'total_qty' => 1,
        'available_qty' => 1,
        'price' => 1500.00
    ];
    $addResvBook = LibraryService::addBook($conn, $tenantA, $resvBookData, $adminEmailA);
    lib_test_assert(($addResvBook['success'] ?? false) === true, "Failed to create reservation test book.");
    $resvBookId = (int)($addResvBook['book_id'] ?? 0);
    $booksToCleanup[] = $resvBookId;

    // 1. Issue book to Student A1 (stock drops to 0)
    $renewIssue = LibraryService::issueBook($conn, $tenantA, [
        'book_id' => $resvBookId,
        'borrower_type' => 'student',
        'borrower_id' => $stdA1,
        'due_date' => $dueDate
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($renewIssue['success'] ?? false) === true, "Issue for renewal test failed.");

    $txRenewStmt = $conn->prepare("SELECT id, due_date FROM library_transactions WHERE book_id = ? AND student_id = ? AND status = 'issued' AND institution_id = ? LIMIT 1");
    $txRenewStmt->bind_param("iii", $resvBookId, $stdA1, $tenantA);
    $txRenewStmt->execute();
    $txRenewRow = $txRenewStmt->get_result()->fetch_assoc();
    $txRenewStmt->close();
    lib_test_assert($txRenewRow !== null, "Active loan for renewal missing.");
    $renewTxId = (int)$txRenewRow['id'];
    $origDueDate = $txRenewRow['due_date'];

    // 2. Perform Renewal (+14 days)
    $renewRes = LibraryService::renewBook($conn, $tenantA, [
        'transaction_id' => $renewTxId,
        'extension_days' => 14,
        'notes' => 'Exam preparation extension'
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($renewRes['success'] ?? false) === true, "Renewal failed: " . ($renewRes['message'] ?? ''));

    $expectedDue = date('Y-m-d', strtotime("$origDueDate +14 days"));
    lib_test_assert($renewRes['new_due_date'] === $expectedDue, "New due date mismatch: expected {$expectedDue}, got {$renewRes['new_due_date']}");

    // 3. Place reservation on this book for Student A2 (allowed because available_qty == 0)
    $resvRes = LibraryService::reserveBookForStudent($conn, $stdA2, $tenantA, $resvBookId);
    lib_test_assert(($resvRes['success'] ?? false) === true, "Failed to place reservation: " . ($resvRes['message'] ?? ''));

    // 4. Attempt second renewal while another borrower is waiting in queue -> must be BLOCKED!
    $blockedRenew = LibraryService::renewBook($conn, $tenantA, [
        'transaction_id' => $renewTxId,
        'extension_days' => 7
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($blockedRenew['success'] ?? true) === false, "Renewal must be BLOCKED when another borrower has reserved the book.");

    // 5. Overdue Loan Renewal with Late Fine Billing (P1 Fix Verification)
    $overdueIssue = LibraryService::issueBook($conn, $tenantA, [
        'book_id' => $book1Id,
        'borrower_type' => 'student',
        'borrower_id' => $stdA1,
        'due_date' => $dueDate
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($overdueIssue['success'] ?? false) === true, "Failed to issue test loan: " . ($overdueIssue['message'] ?? ''));

    $txOverdueStmt = $conn->prepare("SELECT id FROM library_transactions WHERE book_id = ? AND student_id = ? AND status = 'issued' AND institution_id = ? ORDER BY id DESC LIMIT 1");
    $txOverdueStmt->bind_param("iii", $book1Id, $stdA1, $tenantA);
    $txOverdueStmt->execute();
    $overdueTxId = (int)$txOverdueStmt->get_result()->fetch_assoc()['id'];
    $txOverdueStmt->close();

    // Simulate 5 days overdue
    $pastDate = date('Y-m-d', strtotime('-5 days'));
    $simStmt = $conn->prepare("UPDATE library_transactions SET status = 'overdue', due_date = ? WHERE id = ?");
    $simStmt->bind_param("si", $pastDate, $overdueTxId);
    $simStmt->execute();
    $simStmt->close();

    // Renew the overdue loan with explicit fine amount
    $overdueRenewRes = LibraryService::renewBook($conn, $tenantA, [
        'transaction_id' => $overdueTxId,
        'extension_days' => 14,
        'fine_amount' => 100.00,
        'notes' => 'Overdue renewal with fine billed'
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($overdueRenewRes['success'] ?? false) === true, "Overdue renewal failed: " . ($overdueRenewRes['message'] ?? ''));
    lib_test_assert(($overdueRenewRes['invoice_created'] ?? false) === true, "Overdue renewal must create a fee invoice.");
    lib_test_assert(!empty($overdueRenewRes['invoice_id']), "Overdue renewal invoice ID missing.");
    lib_test_assert(abs((float)$overdueRenewRes['fine_amount'] - 100.00) < 0.01, "Overdue renewal fine amount mismatch.");

    // Verify transaction in DB: status is 'issued', fine_amount is 100.00, fee_invoice_id is set
    $chkOverdueTx = $conn->prepare("SELECT status, due_date, fine_amount, fee_invoice_id FROM library_transactions WHERE id = ?");
    $chkOverdueTx->bind_param("i", $overdueTxId);
    $chkOverdueTx->execute();
    $overdueTxRow = $chkOverdueTx->get_result()->fetch_assoc();
    $chkOverdueTx->close();
    lib_test_assert($overdueTxRow['status'] === 'issued', "Overdue transaction status must be reset to 'issued'.");
    lib_test_assert(abs((float)$overdueTxRow['fine_amount'] - 100.00) < 0.01, "Accrued fine must not be erased upon overdue renewal.");
    lib_test_assert((int)$overdueTxRow['fee_invoice_id'] === (int)$overdueRenewRes['invoice_id'], "Fee invoice ID must match.");
    $expectedRenewDueDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi')))->modify('+14 days')->format('Y-m-d');
    lib_test_assert($overdueTxRow['due_date'] === $expectedRenewDueDate, "New due date for overdue renewal must be extended from today.");

    // Verify invoice row in fee_invoices
    $chkInv = $conn->prepare("SELECT total_amount, status FROM fee_invoices WHERE id = ?");
    $chkInv->bind_param("i", $overdueRenewRes['invoice_id']);
    $chkInv->execute();
    $invRow = $chkInv->get_result()->fetch_assoc();
    $chkInv->close();
    lib_test_assert($invRow !== null, "Fee invoice not found in fee_invoices table.");
    lib_test_assert(abs((float)$invRow['total_amount'] - 100.00) < 0.01, "Fee invoice amount mismatch.");
    lib_test_assert($invRow['status'] === 'unpaid', "Fee invoice must be 'unpaid'.");

    // Cleanly return the book
    $cleanRet = LibraryService::returnBook($conn, $tenantA, ['transaction_id' => $overdueTxId], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($cleanRet['success'] ?? false) === true, "Cleanup return failed.");

    echo "  [PASS] Book renewal extended due date; reservation queue collision guard strictly blocked renewal; overdue renewal billed late fine to fee invoice\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 8: Reservation Queue & Auto-Notification on Return
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 8: Reservation Queue & Auto-Notification on Return ---\n";
    // Check Student A2's reservation is currently 'waiting'
    $chkResv = $conn->prepare("SELECT id, status FROM library_reservations WHERE institution_id = ? AND book_id = ? AND student_id = ?");
    $chkResv->bind_param("iii", $tenantA, $resvBookId, $stdA2);
    $chkResv->execute();
    $resvRow = $chkResv->get_result()->fetch_assoc();
    $chkResv->close();
    lib_test_assert($resvRow && $resvRow['status'] === 'waiting', "Reservation must be in 'waiting' state.");
    $resvId = (int)$resvRow['id'];

    // Now return Student A1's book
    $retWithResv = LibraryService::returnBook($conn, $tenantA, ['transaction_id' => $renewTxId], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($retWithResv['success'] ?? false) === true, "Return failed.");

    // Queue acceptance stages notification but does not start the hold.
    $chkResvNotif = $conn->prepare("SELECT status, expires_at FROM library_reservations WHERE id = ?");
    $chkResvNotif->bind_param("i", $resvId);
    $chkResvNotif->execute();
    $notifRow = $chkResvNotif->get_result()->fetch_assoc();
    $chkResvNotif->close();
    lib_test_assert($notifRow['status'] === 'notified' && !empty($notifRow['expires_at']), "Reservation promotion must start the physical hold immediately.");
    lib_test_assert(MailQueue::recordBusinessAccepted($conn, [
        'institution_id' => $tenantA,
        'business_type' => 'library_reservation',
        'business_id' => $resvId . ':48',
    ]), "Provider acceptance was not idempotent for the active reservation hold.");
    $notifRow = $conn->query("SELECT status, expires_at FROM library_reservations WHERE id = {$resvId}")->fetch_assoc() ?: [];
    lib_test_assert(($notifRow['status'] ?? '') === 'notified' && !empty($notifRow['expires_at']), "Provider acceptance changed the active reservation hold incorrectly.");
    echo "  [PASS] Reservation hold starts immediately and provider acceptance is idempotent\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 9: Library Analytics & Dashboard Calculations
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 9: Library Analytics & Dashboard Calculations ---\n";
    $analytics = LibraryService::getAnalyticsDashboardData($conn, $tenantA, 50, 1);
    lib_test_assert(isset($analytics['kpis']), "Analytics dashboard data must include KPIs.");
    lib_test_assert((int)$analytics['kpis']['total_books'] >= 3, "Total books KPI mismatch.");
    foreach (['total_titles', 'available_books', 'low_stock_titles', 'active_loans', 'overdue_count', 'active_reservations', 'issued_today', 'returned_today', 'due_today', 'lost_count', 'total_fines'] as $kpiKey) {
        lib_test_assert(array_key_exists($kpiKey, $analytics['kpis']), "Operational KPI '{$kpiKey}' is missing.");
    }
    lib_test_assert(count($analytics['circulation_trend'] ?? []) === 7, "Seven-day circulation trend must contain exactly seven bounded date buckets.");
    lib_test_assert(isset($analytics['recent_transactions']), "Recent transactions array missing.");
    lib_test_assert(isset($analytics['categories_dist']), "Category distribution array missing.");

    $reportData = LibraryService::getAnalyticalReportData($conn, $tenantA);
    lib_test_assert(isset($reportData['kpi']), "Analytical report data must include KPI.");
    lib_test_assert(isset($reportData['institution']), "Institution details missing from analytical report.");
    echo "  [PASS] Library analytics dashboard KPIs and circulation reports verified\n";

    // ─────────────────────────────────────────────────────────────────────────
    // CASE 10: Multi-Tenant Fail-Closed & Cross-Tenant Boundary Protection
    // ─────────────────────────────────────────────────────────────────────────
    echo "--- Case 10: Multi-Tenant Fail-Closed & Cross-Tenant Boundary Protection ---\n";
    // Create Book in Tenant B
    $bBookData = [
        'title' => 'DEV_TEST Tenant B Book ' . $testSuffix,
        'author' => 'Tenant B Author',
        'isbn' => 'ISBN-TB-' . $testSuffix,
        'total_qty' => 3,
        'available_qty' => 3
    ];
    $addB = LibraryService::addBook($conn, $tenantB, $bBookData, $adminEmailB);
    lib_test_assert(($addB['success'] ?? false) === true, "Failed to add book in Tenant B.");
    $bBookId = (int)($addB['book_id'] ?? 0);
    $booksToCleanup[] = $bBookId;

    // 1. Cross-Tenant Issue: Tenant A admin issuing Tenant B's book
    $crossBookIssue = LibraryService::issueBook($conn, $tenantA, [
        'book_id' => $bBookId,
        'borrower_type' => 'student',
        'borrower_id' => $stdA1,
        'due_date' => $dueDate
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($crossBookIssue['success'] ?? true) === false, "Issuing foreign tenant book must be rejected fail-closed.");

    // 2. Cross-Tenant Borrower: Tenant A admin issuing to Tenant B's student
    $crossBorrowerIssue = LibraryService::issueBook($conn, $tenantA, [
        'book_id' => $book1Id,
        'borrower_type' => 'student',
        'borrower_id' => $stdB,
        'due_date' => $dueDate
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($crossBorrowerIssue['success'] ?? true) === false, "Issuing to foreign tenant student must be rejected fail-closed.");

    // 3. Cross-Tenant Staff Borrower: Tenant A admin issuing to Tenant B's staff
    $crossStaffIssue = LibraryService::issueBook($conn, $tenantA, [
        'book_id' => $book1Id,
        'borrower_type' => 'staff',
        'borrower_id' => $staffB,
        'due_date' => $dueDate
    ], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($crossStaffIssue['success'] ?? true) === false, "Issuing to foreign tenant staff must be rejected fail-closed.");

    // 4. Issue a valid loan in Tenant B to test cross-tenant mutations
    $tBLoan = LibraryService::issueBook($conn, $tenantB, [
        'book_id' => $bBookId,
        'borrower_type' => 'student',
        'borrower_id' => $stdB,
        'due_date' => $dueDate
    ], $adminEmailB, 'ScholarAIMS Test');
    lib_test_assert(($tBLoan['success'] ?? false) === true, "Valid issue in Tenant B failed.");

    $tBTxStmt = $conn->prepare("SELECT id FROM library_transactions WHERE book_id = ? AND institution_id = ? AND status = 'issued' LIMIT 1");
    $tBTxStmt->bind_param("ii", $bBookId, $tenantB);
    $tBTxStmt->execute();
    $tBTx = $tBTxStmt->get_result()->fetch_assoc();
    $tBTxStmt->close();
    lib_test_assert($tBTx !== null, "Tenant B transaction not found.");
    $bTxId = (int)$tBTx['id'];

    // 5. Cross-Tenant Return: Tenant A admin attempting to return Tenant B transaction
    $crossRet = LibraryService::returnBook($conn, $tenantA, ['transaction_id' => $bTxId], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($crossRet['success'] ?? true) === false, "Returning foreign transaction must be rejected fail-closed.");

    // 6. Cross-Tenant Renewal: Tenant A admin attempting to renew Tenant B transaction
    $crossRenew = LibraryService::renewBook($conn, $tenantA, ['transaction_id' => $bTxId, 'extension_days' => 14], $adminEmailA, 'ScholarAIMS Test');
    lib_test_assert(($crossRenew['success'] ?? true) === false, "Renewing foreign transaction must be rejected fail-closed.");

    // 7. Cross-Tenant Book Deletion: Tenant A admin attempting to delete Tenant B book
    $crossDel = LibraryService::deleteBook($conn, $tenantA, $bBookId, $adminEmailA);
    lib_test_assert(($crossDel['success'] ?? true) === false, "Deleting foreign book must be rejected fail-closed.");

    // 8. Cross-Tenant Stock Adjustment: Tenant A admin attempting to adjust Tenant B book stock
    $crossStock = LibraryService::bulkAdjustStock($conn, $tenantA, [$bBookId], 'add', 10, 'Malicious stock injection', $adminEmailA);
    lib_test_assert((int)($crossStock['updated_count'] ?? 1) === 0, "Adjusting foreign book stock must affect 0 rows.");
    echo "  [PASS] Cross-tenant book mutations, foreign borrower loans, and transaction attacks strictly blocked fail-closed\n";

    echo "\n🎉 ALL 10 LIBRARY OPERATIONS & BORROWER BOUNDARY CASES PASSED SUCCESSFULLY!\n";

} catch (Throwable $e) {
    echo "\nTEST EXCEPTION: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n";
    $exitCode = 1;
} finally {
    // Teardown Test Records
    if (!empty($booksToCleanup)) {
        $bIn = implode(',', array_map('intval', $booksToCleanup));
        $conn->query("DELETE FROM library_reservations WHERE book_id IN ({$bIn})");
        $conn->query("DELETE FROM library_transactions WHERE book_id IN ({$bIn})");
        $conn->query("DELETE FROM library_stock_adjustments WHERE book_id IN ({$bIn})");
        $conn->query("DELETE FROM library_books WHERE id IN ({$bIn})");
    }
    if (!empty($institutionsToCleanup)) {
        $instIn = implode(',', array_map('intval', $institutionsToCleanup));
        $conn->query("DELETE FROM fee_invoices WHERE institution_id IN ({$instIn})");
        $conn->query("DELETE FROM library_reservations WHERE institution_id IN ({$instIn})");
        $conn->query("DELETE FROM library_transactions WHERE institution_id IN ({$instIn})");
        $conn->query("DELETE FROM library_stock_adjustments WHERE institution_id IN ({$instIn})");
        $conn->query("DELETE FROM library_books WHERE institution_id IN ({$instIn})");
        $conn->query("DELETE FROM students WHERE institution_id IN ({$instIn})");
        $conn->query("DELETE FROM users WHERE institution_id IN ({$instIn})");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ({$instIn})");
        $conn->query("DELETE FROM institutions WHERE id IN ({$instIn})");
    }
}

exit($exitCode);
