<?php

require_once __DIR__ . '/../../connection/db_config.php';
require_once __DIR__ . '/../../includes/app_context.php';
require_once __DIR__ . '/../../includes/LibraryService.php';

function fail(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup(mysqli $conn, int $institutionId, string $prefix): void {
    $like = $prefix . '%';

    // Delete fee invoices linked to test prefix transactions
    $conn->query("
        DELETE fi FROM fee_invoices fi
        JOIN library_transactions lt ON fi.id = lt.fee_invoice_id
        JOIN library_books lb ON lt.book_id = lb.id
        WHERE lb.institution_id = {$institutionId} AND lb.title LIKE '{$like}'
    ");

    // Delete reservations
    $stmt = $conn->prepare('DELETE r FROM library_reservations r JOIN library_books b ON r.book_id = b.id WHERE b.institution_id = ? AND b.title LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    // Delete transactions
    $stmt = $conn->prepare('DELETE t FROM library_transactions t JOIN library_books b ON t.book_id = b.id WHERE b.institution_id = ? AND b.title LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    // Delete stock adjustments
    $stmt = $conn->prepare('DELETE a FROM library_stock_adjustments a JOIN library_books b ON a.book_id = b.id WHERE b.institution_id = ? AND b.title LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    // Delete books
    $stmt = $conn->prepare('DELETE FROM library_books WHERE institution_id = ? AND title LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    // Delete students
    $stmt = $conn->prepare('DELETE FROM students WHERE institution_id = ? AND name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    // Delete staff users
    $stmt = $conn->prepare("DELETE FROM users WHERE institution_id = ? AND name LIKE ? AND role = 'teacher'");
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();
}

$institutionQuery = $conn->query("SELECT id, institution_name FROM institutions WHERE approval_status = 'approved' ORDER BY id ASC LIMIT 1");
$institution = $institutionQuery ? $institutionQuery->fetch_assoc() : null;

if (!$institution) {
    fail('No approved institution found for fixtures.');
}

$institutionId = (int)$institution['id'];
$isCleanupOnly = in_array('--cleanup', $argv, true);
$prefix = 'E2E_LIB_36_';

if ($isCleanupOnly) {
    cleanup($conn, $institutionId, $prefix);
    echo json_encode(['success' => true, 'cleaned' => true]) . PHP_EOL;
    exit(0);
}

// Ensure clean previous fixtures
cleanup($conn, $institutionId, $prefix);

$suffix = strtoupper(bin2hex(random_bytes(3)));

// 1. Create Test Student Borrower
$studentName = $prefix . 'Student ' . $suffix;
$studentRoll = 'ROLL-36-' . $suffix;
$studentEmail = 'e2e_student_36_' . strtolower($suffix) . '@scholaraims.test';

$stStmt = $conn->prepare("INSERT INTO students (institution_id, name, roll_no, email, status) VALUES (?, ?, ?, ?, 'active')");
$stStmt->bind_param("isss", $institutionId, $studentName, $studentRoll, $studentEmail);
if (!$stStmt->execute()) {
    fail("Failed to insert fixture student: " . $stStmt->error);
}
$studentId = (int)$stStmt->insert_id;
$stStmt->close();

// 2. Create Test Staff Borrower
$staffName = $prefix . 'Faculty ' . $suffix;
$staffEmail = 'e2e_faculty_36_' . strtolower($suffix) . '@scholaraims.test';
$staffPass = password_hash('Teacher123!', PASSWORD_DEFAULT);

$sfStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, blocked) VALUES (?, ?, ?, ?, 'teacher', 0)");
$sfStmt->bind_param("isss", $institutionId, $staffName, $staffEmail, $staffPass);
if (!$sfStmt->execute()) {
    fail("Failed to insert fixture staff: " . $sfStmt->error);
}
$staffId = (int)$sfStmt->insert_id;
$sfStmt->close();

// 3. Create Books
$book1Title = $prefix . 'Clean Code Architecture ' . $suffix;
$book1Isbn = 'ISBN-36-A-' . $suffix;
$bk1Res = LibraryService::addBook($conn, $institutionId, [
    'title' => $book1Title,
    'author' => 'Robert Martin',
    'isbn' => $book1Isbn,
    'publisher' => 'Prentice Hall',
    'publish_year' => '2023',
    'category' => 'Computer Science',
    'location_rack' => 'Rack-A1',
    'total_qty' => 5,
    'available_qty' => 5,
    'price' => 2400.00
], 'fixtures@scholaraims.test');

if (!($bk1Res['success'] ?? false)) {
    fail("Failed to insert fixture book 1: " . ($bk1Res['message'] ?? ''));
}
$book1Id = (int)$bk1Res['book_id'];

$book2Title = $prefix . 'Data Science Essentials ' . $suffix;
$book2Isbn = 'ISBN-36-B-' . $suffix;
$bk2Res = LibraryService::addBook($conn, $institutionId, [
    'title' => $book2Title,
    'author' => 'Hadley Wickham',
    'isbn' => $book2Isbn,
    'publisher' => 'O Reilly',
    'publish_year' => '2022',
    'category' => 'Data Science',
    'location_rack' => 'Rack-B1',
    'total_qty' => 2,
    'available_qty' => 2,
    'price' => 1800.00
], 'fixtures@scholaraims.test');

if (!($bk2Res['success'] ?? false)) {
    fail("Failed to insert fixture book 2: " . ($bk2Res['message'] ?? ''));
}
$book2Id = (int)$bk2Res['book_id'];

// 4. Issue Book 1 to Student to have an active loan in transactions table
$dueDate = date('Y-m-d', strtotime('+14 days'));
$issueRes = LibraryService::issueBook($conn, $institutionId, [
    'book_id' => $book1Id,
    'borrower_type' => 'student',
    'borrower_id' => $studentId,
    'due_date' => $dueDate
], 'fixtures@scholaraims.test', $institution['institution_name']);

if (!($issueRes['success'] ?? false)) {
    fail("Failed to issue test loan: " . ($issueRes['message'] ?? ''));
}

// Retrieve transaction ID
$txStmt = $conn->prepare("SELECT id FROM library_transactions WHERE book_id = ? AND student_id = ? AND status = 'issued' LIMIT 1");
$txStmt->bind_param("ii", $book1Id, $studentId);
$txStmt->execute();
$txRow = $txStmt->get_result()->fetch_assoc();
$txStmt->close();
$txId = (int)($txRow['id'] ?? 0);

echo json_encode([
    'success' => true,
    'institution_id' => $institutionId,
    'prefix' => $prefix,
    'suffix' => $suffix,
    'student_id' => $studentId,
    'student_name' => $studentName,
    'staff_id' => $staffId,
    'staff_name' => $staffName,
    'book1_id' => $book1Id,
    'book1_title' => $book1Title,
    'book2_id' => $book2Id,
    'book2_title' => $book2Title,
    'tx_id' => $txId
], JSON_PRETTY_PRINT) . PHP_EOL;
