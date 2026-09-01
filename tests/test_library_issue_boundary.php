<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/LibraryService.php';

function library_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$bookId = 0;
$staffIds = [];
$transactionId = 0;
$exitCode = 0;

try {
    foreach (['one', 'two'] as $index) {
        $name = 'E2E_TEST Library ' . $index . ' ' . $suffix;
        $email = 'e2e-library-' . $index . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email) VALUES (?, ?)');
        $stmt->bind_param('ss', $name, $email);
        library_assert($stmt->execute(), 'Could not create test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }
    [$firstInstitutionId, $secondInstitutionId] = $institutionIds;

    foreach ($institutionIds as $institutionId) {
        $name = 'E2E Library Staff ' . $institutionId;
        $email = 'e2e-library-staff-' . $institutionId . '-' . strtolower($suffix) . '@example.invalid';
        $password = password_hash('E2E_TEST_not_used', PASSWORD_DEFAULT);
        $role = 'staff';
        $stmt = $conn->prepare('INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('issss', $institutionId, $name, $email, $password, $role);
        library_assert($stmt->execute(), 'Could not create test borrower.');
        $staffIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $title = 'E2E_TEST Book ' . $suffix;
    $bookStmt = $conn->prepare('INSERT INTO library_books (institution_id, title, total_qty, available_qty) VALUES (?, ?, 1, 1)');
    $bookStmt->bind_param('is', $firstInstitutionId, $title);
    library_assert($bookStmt->execute(), 'Could not create test book.');
    $bookId = (int)$bookStmt->insert_id;
    $bookStmt->close();

    $dueDate = date('Y-m-d', strtotime('+7 days'));
    $foreign = LibraryService::issueBook($conn, $firstInstitutionId, ['book_id' => $bookId, 'borrower_type' => 'staff', 'borrower_id' => $staffIds[1], 'due_date' => $dueDate], 'E2E_TEST', 'E2E');
    library_assert(($foreign['success'] ?? true) === false, 'Foreign borrower was accepted for a library loan.');

    $issued = LibraryService::issueBook($conn, $firstInstitutionId, ['book_id' => $bookId, 'borrower_type' => 'staff', 'borrower_id' => $staffIds[0], 'due_date' => $dueDate], 'E2E_TEST', 'E2E');
    library_assert(($issued['success'] ?? false) === true, 'Valid book issue failed.');

    $duplicate = LibraryService::issueBook($conn, $firstInstitutionId, ['book_id' => $bookId, 'borrower_type' => 'staff', 'borrower_id' => $staffIds[0], 'due_date' => $dueDate], 'E2E_TEST', 'E2E');
    library_assert(($duplicate['success'] ?? true) === false, 'Duplicate active loan was accepted.');

    $txStmt = $conn->prepare("SELECT id FROM library_transactions WHERE book_id = ? AND institution_id = ? AND status = 'issued'");
    $txStmt->bind_param('ii', $bookId, $firstInstitutionId);
    $txStmt->execute();
    $transactionId = (int)($txStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $txStmt->close();
    library_assert($transactionId > 0, 'Issued transaction was not recorded.');

    $returned = LibraryService::returnBook($conn, $firstInstitutionId, ['transaction_id' => $transactionId], 'E2E_TEST', 'E2E');
    library_assert(($returned['success'] ?? false) === true, 'Book return failed.');

    $stockStmt = $conn->prepare('SELECT available_qty FROM library_books WHERE id = ? AND institution_id = ?');
    $stockStmt->bind_param('ii', $bookId, $firstInstitutionId);
    $stockStmt->execute();
    library_assert((int)($stockStmt->get_result()->fetch_assoc()['available_qty'] ?? 0) === 1, 'Book stock was not restored on return.');
    $stockStmt->close();

    $issuedForLoss = LibraryService::issueBook($conn, $firstInstitutionId, ['book_id' => $bookId, 'borrower_type' => 'staff', 'borrower_id' => $staffIds[0], 'due_date' => $dueDate], 'E2E_TEST', 'E2E');
    library_assert(($issuedForLoss['success'] ?? false) === true, 'Book could not be reissued for lost-book verification.');
    $txStmt = $conn->prepare("SELECT id FROM library_transactions WHERE book_id = ? AND institution_id = ? AND status = 'issued'");
    $txStmt->bind_param('ii', $bookId, $firstInstitutionId);
    $txStmt->execute();
    $lostTransactionId = (int)($txStmt->get_result()->fetch_assoc()['id'] ?? 0);
    $txStmt->close();
    library_assert($lostTransactionId > 0, 'Lost-book fixture transaction was not recorded.');
    $lost = LibraryService::markBookLost($conn, $firstInstitutionId, ['transaction_id' => $lostTransactionId, 'lost_penalty_fee' => 250], 'E2E_TEST');
    library_assert(($lost['success'] ?? false) === true, 'Marking the issued book as lost failed.');
    $txStmt = $conn->prepare("SELECT status FROM library_transactions WHERE id = ? AND institution_id = ?");
    $txStmt->bind_param('ii', $lostTransactionId, $firstInstitutionId);
    $txStmt->execute();
    library_assert(($txStmt->get_result()->fetch_assoc()['status'] ?? '') === 'lost', 'Lost-book transaction was not updated to lost.');
    $txStmt->close();
    echo "Library issue boundary checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($bookId > 0) {
        $stmt = $conn->prepare('DELETE FROM library_transactions WHERE book_id = ?');
        $stmt->bind_param('i', $bookId);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('DELETE FROM library_books WHERE id = ?');
        $stmt->bind_param('i', $bookId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($staffIds as $staffId) {
        $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
        $stmt->bind_param('i', $staffId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
