<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/LibraryService.php';

function reservation_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$institutionId = $studentId = $secondStudentId = $expiredBookId = $silentBookId = $bookId = 0;
$suffix = strtoupper(bin2hex(random_bytes(4)));
$studentEmail = 'e2e-reservation-student-' . strtolower($suffix) . '@example.invalid';
$secondStudentEmail = 'e2e-reservation-next-' . strtolower($suffix) . '@example.invalid';
$exitCode = 0;

try {
    $_ENV['SMTP_ENABLED'] = 'true';
    $_ENV['SMTP_LIBRARY'] = 'true';
    $_ENV['MAIL_MODE'] = 'queue';

    $name = 'E2E_TEST Reservation ' . $suffix;
    $email = 'e2e-reservation-' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $name, $email);
    reservation_assert($stmt->execute(), 'Could not create test institution.');
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $roll = 'E2E' . $suffix;
    $studentName = 'E2E_TEST Reservation Student ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, email, status) VALUES (?, ?, ?, ?, 'active')");
    $stmt->bind_param('isss', $institutionId, $roll, $studentName, $studentEmail);
    reservation_assert($stmt->execute(), 'Could not create test student.');
    $studentId = (int)$stmt->insert_id;
    $stmt->close();

    $secondRoll = 'E2EN' . $suffix;
    $secondStudentName = 'E2E_TEST Reservation Next Student ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, email, status) VALUES (?, ?, ?, ?, 'active')");
    $stmt->bind_param('isss', $institutionId, $secondRoll, $secondStudentName, $secondStudentEmail);
    reservation_assert($stmt->execute(), 'Could not create second test student.');
    $secondStudentId = (int)$stmt->insert_id;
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
    $notified = LibraryService::autoNotifyNextReservation($conn, $institutionId, $bookId);
    reservation_assert(($notified['reservation_id'] ?? 0) > 0, 'First waiting reservation was not notified.');
    reservation_assert(($notified['email_queued'] ?? false) === true, 'Reservation availability email was not logged/queued.');

    $stmt = $conn->prepare("SELECT status, template_key FROM email_logs WHERE institution_id = ? AND recipient = ? AND template_key = 'library_reservation_available' ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('is', $institutionId, $studentEmail);
    $stmt->execute();
    $mailLog = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    reservation_assert(($mailLog['status'] ?? '') === 'queued', 'Reservation email log was not written.');

    $stmt = $conn->prepare('SELECT status, expires_at FROM library_reservations WHERE id = ? AND institution_id = ?');
    $reservationId = (int)$notified['reservation_id'];
    $stmt->bind_param('ii', $reservationId, $institutionId);
    $stmt->execute();
    $reservationState = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    reservation_assert(($reservationState['status'] ?? '') === 'notified' && !empty($reservationState['expires_at']), 'Reservation promotion did not start the physical hold immediately.');
    reservation_assert(MailQueue::recordBusinessAccepted($conn, [
        'institution_id' => $institutionId,
        'business_type' => 'library_reservation',
        'business_id' => $reservationId . ':48',
    ]), 'Provider acceptance was not idempotent for an active reservation hold.');

    $issued = LibraryService::issueBook($conn, $institutionId, ['book_id' => $bookId, 'borrower_type' => 'student', 'student_id' => $studentId, 'due_date' => date('Y-m-d', strtotime('+7 days'))], 'E2E_TEST', 'E2E');
    reservation_assert(($issued['success'] ?? false) === true, 'Book issue failed after reservation.');

    $stmt = $conn->prepare("SELECT status FROM library_reservations WHERE institution_id = ? AND book_id = ? AND student_id = ?");
    $stmt->bind_param('iii', $institutionId, $bookId, $studentId);
    $stmt->execute();
    reservation_assert(($stmt->get_result()->fetch_assoc()['status'] ?? '') === 'fulfilled', 'Issued reservation was not fulfilled.');
    $stmt->close();

    $expiredTitle = 'E2E_TEST Expired Reservation Book ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO library_books (institution_id, title, author, total_qty, available_qty) VALUES (?, ?, ?, 1, 1)');
    $stmt->bind_param('iss', $institutionId, $expiredTitle, $author);
    reservation_assert($stmt->execute(), 'Could not create expired-hold test book.');
    $expiredBookId = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("
        INSERT INTO library_reservations
            (institution_id, book_id, borrower_type, student_id, status, reservation_date, notified_at, expires_at)
        VALUES
            (?, ?, 'student', ?, 'notified', DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 1 HOUR)),
            (?, ?, 'student', ?, 'waiting', DATE_SUB(NOW(), INTERVAL 2 DAY), NULL, NULL)
    ");
    $stmt->bind_param('iiiiii', $institutionId, $expiredBookId, $studentId, $institutionId, $expiredBookId, $secondStudentId);
    reservation_assert($stmt->execute(), 'Could not create expired-hold queue.');
    $stmt->close();

    $released = LibraryService::processExpiredReservationHolds($conn);
    reservation_assert($released >= 1, 'Expired reservation hold processor did not release any holds.');

    $stmt = $conn->prepare("SELECT id FROM library_reservations WHERE institution_id = ? AND book_id = ? AND student_id = ? AND status = 'notified' AND expires_at > NOW() LIMIT 1");
    $stmt->bind_param('iii', $institutionId, $expiredBookId, $secondStudentId);
    $stmt->execute();
    $nextReservationId = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
    $stmt->close();
    reservation_assert($nextReservationId > 0, 'Next waiting reservation was not promoted to an active hold.');
    reservation_assert(MailQueue::recordBusinessAccepted($conn, [
        'institution_id' => $institutionId,
        'business_type' => 'library_reservation',
        'business_id' => $nextReservationId . ':48',
    ]), 'Provider acceptance was not idempotent for the next active hold.');

    $queue = LibraryService::getReservationQueue($conn, $institutionId, $expiredBookId);
    reservation_assert(count($queue) === 1, 'Expired notified reservation was not released from the active queue.');
    reservation_assert((int)($queue[0]['student_id'] ?? 0) === $secondStudentId, 'Next waiting reservation was not advanced.');
    reservation_assert(($queue[0]['status'] ?? '') === 'notified', 'Next waiting reservation was not marked notified.');

    $todayDate = date('Y-m-d');
    $tomorrowDate = date('Y-m-d', strtotime('+1 day'));
    $stmt = $conn->prepare("
        INSERT INTO library_transactions
            (institution_id, book_id, borrower_type, student_id, issue_date, due_date, status)
        VALUES (?, ?, 'student', ?, ?, ?, 'issued')
    ");
    $stmt->bind_param('iiiss', $institutionId, $expiredBookId, $secondStudentId, $todayDate, $tomorrowDate);
    reservation_assert($stmt->execute(), 'Could not create due-tomorrow reminder transaction.');
    $stmt->close();

    $sentReminders = LibraryService::processOverdueReminders($conn);
    reservation_assert($sentReminders >= 1, 'Library due reminder was not processed.');
    $stmt = $conn->prepare("SELECT status FROM email_logs WHERE institution_id = ? AND recipient = ? AND template_key = 'library_book_due_tomorrow' ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('is', $institutionId, $secondStudentEmail);
    $stmt->execute();
    $reminderLog = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    reservation_assert(($reminderLog['status'] ?? '') === 'queued', 'Library due reminder email log was not written.');

    // Missing recipient data must not release or delay the physical hold.
    $stmt = $conn->prepare('UPDATE students SET email = NULL WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $secondStudentId, $institutionId);
    reservation_assert($stmt->execute(), 'Could not prepare missing-email reservation patron.');
    $stmt->close();

    $silentTitle = 'E2E_TEST Silent Reservation Book ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO library_books (institution_id, title, author, total_qty, available_qty) VALUES (?, ?, ?, 1, 0)');
    $stmt->bind_param('iss', $institutionId, $silentTitle, $author);
    reservation_assert($stmt->execute(), 'Could not create missing-email reservation book.');
    $silentBookId = (int)$stmt->insert_id;
    $stmt->close();

    $silentReserved = LibraryService::reserveBookForStudent($conn, $secondStudentId, $institutionId, $silentBookId);
    reservation_assert(($silentReserved['success'] ?? false) === true, 'Missing-email patron reservation failed.');
    $stmt = $conn->prepare('UPDATE library_books SET available_qty = 1 WHERE id = ? AND institution_id = ?');
    $stmt->bind_param('ii', $silentBookId, $institutionId);
    reservation_assert($stmt->execute(), 'Could not make missing-email reservation book available.');
    $stmt->close();

    $silentNotified = LibraryService::autoNotifyNextReservation($conn, $institutionId, $silentBookId);
    reservation_assert(($silentNotified['reservation_id'] ?? 0) > 0, 'Missing-email patron was not promoted to an active hold.');
    reservation_assert(($silentNotified['email_queued'] ?? true) === false, 'Missing-email reservation incorrectly reported a queued email.');
    $stmt = $conn->prepare('SELECT status, expires_at FROM library_reservations WHERE id = ? AND institution_id = ?');
    $silentReservationId = (int)$silentNotified['reservation_id'];
    $stmt->bind_param('ii', $silentReservationId, $institutionId);
    $stmt->execute();
    $silentState = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    reservation_assert(($silentState['status'] ?? '') === 'notified' && !empty($silentState['expires_at']), 'Missing-email reservation did not retain its physical hold.');

    // -------------------------------------------------------------------------
    // Reservation History & Audit Trail Service Tests
    // -------------------------------------------------------------------------
    // 1. Fulfilled Book History
    $histFulfilled = LibraryService::getReservationHistory($conn, $institutionId, $bookId);
    reservation_assert(count($histFulfilled) === 1, 'Fulfilled book reservation history did not return expected record.');
    reservation_assert(($histFulfilled[0]['status'] ?? '') === 'fulfilled', 'Fulfilled reservation record status mismatch in history.');
    reservation_assert(($histFulfilled[0]['requester_name'] ?? '') === $studentName, 'Fulfilled reservation requester_name mismatch in history.');
    reservation_assert(($histFulfilled[0]['roll_number'] ?? '') === $roll, 'Fulfilled reservation roll_number mismatch in history.');

    // 2. Expired Holds & Active Notified Book History
    $histExpired = LibraryService::getReservationHistory($conn, $institutionId, $expiredBookId);
    reservation_assert(count($histExpired) === 2, 'Expired book reservation history did not return 2 records (active + expired).');

    // Most recent is the notified reservation for Student 2
    reservation_assert((int)($histExpired[0]['student_id'] ?? 0) === $secondStudentId, 'Most recent reservation in history is not Student 2.');
    reservation_assert(($histExpired[0]['status'] ?? '') === 'notified', 'Student 2 status in history is not notified.');

    // Second entry is the expired hold for Student 1
    reservation_assert((int)($histExpired[1]['student_id'] ?? 0) === $studentId, 'Second reservation in history is not Student 1.');
    reservation_assert(($histExpired[1]['status'] ?? '') === 'cancelled', 'Student 1 raw status is not cancelled.');
    reservation_assert(($histExpired[1]['display_status'] ?? '') === 'expired_released', 'Student 1 display_status is not expired_released.');

    // 3. Manually Cancelled Reservation during active hold window (must NOT be misclassified as expired_released)
    $stmt = $conn->prepare("
        INSERT INTO library_reservations
            (institution_id, book_id, borrower_type, student_id, status, reservation_date, notified_at, expires_at, updated_at)
        VALUES (?, ?, 'student', ?, 'cancelled', DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 12 HOUR), DATE_ADD(NOW(), INTERVAL 36 HOUR), NOW())
    ");
    $stmt->bind_param('iii', $institutionId, $bookId, $secondStudentId);
    $stmt->execute();
    $manualCancelId = $stmt->insert_id;
    $stmt->close();

    $histManualCancel = LibraryService::getReservationHistory($conn, $institutionId, $bookId);
    $manualCancelEntry = null;
    foreach ($histManualCancel as $entry) {
        if ((int)$entry['id'] === $manualCancelId) {
            $manualCancelEntry = $entry;
            break;
        }
    }
    reservation_assert($manualCancelEntry !== null, 'Manual cancel entry not found in history.');
    reservation_assert(($manualCancelEntry['status'] ?? '') === 'cancelled', 'Manual cancel raw status mismatch.');
    reservation_assert(($manualCancelEntry['display_status'] ?? '') === 'cancelled', 'Manual cancel was incorrectly misclassified as expired_released.');

    // 4. Tenant Isolation
    $foreignHist = LibraryService::getReservationHistory($conn, $institutionId + 99999, $expiredBookId);
    reservation_assert(count($foreignHist) === 0, 'Foreign institution was able to access reservation history (tenant leak).');

    // 5. Invalid Book ID Safety
    $invalidHist = LibraryService::getReservationHistory($conn, $institutionId, 0);
    reservation_assert(count($invalidHist) === 0, 'Invalid book ID did not return empty array.');

    echo "Library reservation flow checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    if ($institutionId) {
        $stmt = $conn->prepare('DELETE FROM email_logs WHERE institution_id = ? AND recipient IN (?, ?)');
        $stmt->bind_param('iss', $institutionId, $studentEmail, $secondStudentEmail); $stmt->execute(); $stmt->close();
    }
    if ($bookId || $expiredBookId || $silentBookId) {
        $stmt = $conn->prepare('DELETE FROM library_transactions WHERE book_id = ?');
        $stmt->bind_param('i', $bookId); $stmt->execute(); $stmt->close();
        $stmt = $conn->prepare('DELETE FROM library_reservations WHERE book_id IN (?, ?, ?)');
        $stmt->bind_param('iii', $bookId, $expiredBookId, $silentBookId); $stmt->execute(); $stmt->close();
        $stmt = $conn->prepare('DELETE FROM library_books WHERE id IN (?, ?, ?)');
        $stmt->bind_param('iii', $bookId, $expiredBookId, $silentBookId); $stmt->execute(); $stmt->close();
    }
    if ($secondStudentId) {
        $stmt = $conn->prepare('DELETE FROM students WHERE id = ?');
        $stmt->bind_param('i', $secondStudentId); $stmt->execute(); $stmt->close();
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
