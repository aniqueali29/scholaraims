<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/LibraryService.php';

function reservation_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$institutionId = $studentId = $bookId = 0;
$suffix = strtoupper(bin2hex(random_bytes(4)));
$exitCode = 0;

try {
    $name = 'E2E_TEST Reservation ' . $suffix;
    $email = 'e2e-reservation-' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email) VALUES (?, ?)');
    $stmt->bind_param('ss', $name, $email);
    reservation_assert($stmt->execute(), 'Could not create test institution.');
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $roll = 'E2E' . $suffix;
    $studentName = 'E2E_TEST Reservation Student ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, status) VALUES (?, ?, ?, 'active')");
    $stmt->bind_param('iss', $institutionId, $roll, $studentName);
    reservation_assert($stmt->execute(), 'Could not create test student.');
    $studentId = (int)$stmt->insert_id;
    $stmt->close();

    $title = 'E2E_TEST Reservation Book ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO library_books (institution_id, title, author, total_qty, available_qty) VALUES (?, ?, ?, 1, 0)');
    $author = 'E2E_TEST';
    $stmt->bind_param('iss', $institutionId, $title, $author);
    reservation_assert($stmt->execute(), 'Could not create unavailable test book.');
    $bookId = (int)$stmt->insert_id;
    $stmt->close();

    $invalidStudent = LibraryService::reserveBookForStudent($conn, $studentId + 999999, $institutionId, $bookId);
    reservation_assert(($invalidStudent['success'] ?? true) === false, 'Unknown student was accepted for a reservation.');
    $reserved = LibraryService::reserveBookForStudent($conn, $studentId, $institutionId, $bookId);
    reservation_assert(($reserved['success'] ?? false) === true, 'Unavailable book reservation failed.');
    $duplicate = LibraryService::reserveBookForStudent($conn, $studentId, $institutionId, $bookId);
    reservation_assert(($duplicate['success'] ?? true) === false, 'Duplicate waiting-list entry was accepted.');

    $overview = LibraryService::getStudentLibraryOverview($conn, $studentId, $institutionId, []);
    reservation_assert(in_array($bookId, $overview['active_reservations'] ?? [], true), 'Waiting reservation was not returned to the student portal.');

    $stmt = $conn->prepare('UPDATE library_books SET available_qty = 1 WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $bookId, $institutionId);
    reservation_assert($stmt->execute(), 'Could not make the test book available.');
    $stmt->close();
    $issued = LibraryService::issueBook($conn, $institutionId, ['book_id' => $bookId, 'borrower_type' => 'student', 'student_id' => $studentId, 'due_date' => date('Y-m-d', strtotime('+7 days'))], 'E2E_TEST', 'E2E');
    reservation_assert(($issued['success'] ?? false) === true, 'Book issue failed after reservation.');

    $stmt = $conn->prepare("SELECT status FROM library_reservations WHERE institution_id = ? AND book_id = ? AND student_id = ?");
    $stmt->bind_param('iii', $institutionId, $bookId, $studentId);
    $stmt->execute();
    reservation_assert(($stmt->get_result()->fetch_assoc()['status'] ?? '') === 'fulfilled', 'Issued reservation was not fulfilled.');
    $stmt->close();
    echo "Library reservation flow checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    if ($bookId) {
        $stmt = $conn->prepare('DELETE FROM library_transactions WHERE book_id = ?');
        $stmt->bind_param('i', $bookId); $stmt->execute(); $stmt->close();
        $stmt = $conn->prepare('DELETE FROM library_reservations WHERE book_id = ?');
        $stmt->bind_param('i', $bookId); $stmt->execute(); $stmt->close();
        $stmt = $conn->prepare('DELETE FROM library_books WHERE id = ?');
        $stmt->bind_param('i', $bookId); $stmt->execute(); $stmt->close();
    }
    if ($studentId) {
        $stmt = $conn->prepare('DELETE FROM students WHERE id = ?');
        $stmt->bind_param('i', $studentId); $stmt->execute(); $stmt->close();
    }
    if ($institutionId) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId); $stmt->execute(); $stmt->close();
    }
}

exit($exitCode);
