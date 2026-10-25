<?php
/**
 * Standalone Integration Test: Library Lost/Damaged Book Penalties & Fee Invoice Billing
 */

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/LibraryService.php';

function penalty_assert($condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$institutionId = 0;
$secondInstitutionId = 0;
$sessionId = 0;
$studentId = 0;
$staffUserId = 0;
$bookId1 = 0;
$bookId2 = 0;
$bookId3 = 0;
$bookId4 = 0;
$exitCode = 0;

try {
    echo "=== Running Library Penalty & Fee Invoice Billing Tests ===\n";

    // 1. Create Test Institutions
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES ('DEV_TEST_LIB_PENALTY_INST_1', 'dev_test_penalty_1@scholaraims.test', 'approved', 1)");
    penalty_assert($stmt && $stmt->execute(), 'Could not create test institution 1: ' . $conn->error);
    $institutionId = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES ('DEV_TEST_LIB_PENALTY_INST_2', 'dev_test_penalty_2@scholaraims.test', 'approved', 1)");
    penalty_assert($stmt && $stmt->execute(), 'Could not create test institution 2: ' . $conn->error);
    $secondInstitutionId = (int)$conn->insert_id;
    $stmt->close();

    $sessionName = 'DEV_TEST 2026-2027';
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (?, ?, ?, '2026-07-01', '2027-06-30', 1)");
    $stmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    penalty_assert($stmt->execute(), 'Could not create test academic session.');
    $sessionId = (int)$conn->insert_id;
    $stmt->close();

    // 2. Create Test Student
    $studentEmail = 'dev_test_penalty_student_' . time() . '@scholaraims.test';
    $roll = 'DEV_ROLL_' . time();
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, name, roll_no, email, status) VALUES (?, ?, 'DEV_TEST Student Patron', ?, ?, 'active')");
    $stmt->bind_param('iiss', $institutionId, $sessionId, $roll, $studentEmail);
    penalty_assert($stmt->execute(), 'Could not create test student.');
    $studentId = (int)$conn->insert_id;
    $stmt->close();

    // 3. Create Test Staff User
    $staffEmail = 'dev_test_penalty_staff_' . time() . '@scholaraims.test';
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, 'DEV_TEST Staff Member', ?, 'password_hash', 'teacher')");
    $stmt->bind_param('is', $institutionId, $staffEmail);
    penalty_assert($stmt->execute(), 'Could not create test staff member.');
    $staffUserId = (int)$conn->insert_id;
    $stmt->close();

    // 4. Create Test Books
    $stmt = $conn->prepare("INSERT INTO library_books (institution_id, title, author, isbn, total_qty, available_qty, price) VALUES (?, 'DEV_TEST Algorithms Book', 'Cormen', 'DEV-ISBN-001', 5, 5, 2500.00)");
    $stmt->bind_param('i', $institutionId);
    penalty_assert($stmt->execute(), 'Could not create test book 1.');
    $bookId1 = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO library_books (institution_id, title, author, isbn, total_qty, available_qty, price) VALUES (?, 'DEV_TEST Database Systems', 'Silberschatz', 'DEV-ISBN-002', 4, 4, 1800.00)");
    $stmt->bind_param('i', $institutionId);
    penalty_assert($stmt->execute(), 'Could not create test book 2.');
    $bookId2 = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO library_books (institution_id, title, author, isbn, total_qty, available_qty, price) VALUES (?, 'DEV_TEST Operating Systems', 'Tanenbaum', 'DEV-ISBN-003', 3, 3, 2200.00)");
    $stmt->bind_param('i', $institutionId);
    penalty_assert($stmt->execute(), 'Could not create test book 3.');
    $bookId3 = (int)$conn->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO library_books (institution_id, title, author, isbn, total_qty, available_qty, price) VALUES (?, 'DEV_TEST Computer Networks', 'Kurose', 'DEV-ISBN-004', 3, 3, 2000.00)");
    $stmt->bind_param('i', $institutionId);
    penalty_assert($stmt->execute(), 'Could not create test book 4.');
    $bookId4 = (int)$conn->insert_id;
    $stmt->close();

    // -------------------------------------------------------------------------
    // TEST CASE 1: Issue Book & Mark Lost -> Inventory Deduction & Fee Invoice
    // -------------------------------------------------------------------------
    $issueRes = LibraryService::issueBook($conn, $institutionId, [
        'book_id'       => $bookId1,
        'borrower_type' => 'student',
        'student_id'    => $studentId,
        'due_date'      => date('Y-m-d', strtotime('+14 days'))
    ], 'admin@test.com', 'Test Inst');
    penalty_assert($issueRes['success'], 'Could not issue Book 1 to student.');

    // Find the transaction ID
    $stmt = $conn->prepare("SELECT id FROM library_transactions WHERE institution_id = ? AND book_id = ? AND student_id = ? AND status = 'issued' LIMIT 1");
    $stmt->bind_param('iii', $institutionId, $bookId1, $studentId);
    $stmt->execute();
    $tx1 = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    penalty_assert(!empty($tx1['id']), 'Transaction 1 record not found.');
    $tx1Id = (int)$tx1['id'];

    $lostRes = LibraryService::markBookLost($conn, $institutionId, [
        'transaction_id'   => $tx1Id,
        'lost_penalty_fee' => 2500.00,
        'notes'            => 'Lost on campus by patron'
    ], 'admin@test.com');
    penalty_assert($lostRes['success'], 'markBookLost failed for student transaction.');
    penalty_assert(!empty($lostRes['invoice_created']), 'Penalty fee invoice was not created for lost book: ' . ($lostRes['invoice_error'] ?? 'unknown error'));

    // Verify inventory total_qty decremented (from 5 to 4)
    $book1 = LibraryService::getBookById($conn, $institutionId, $bookId1);
    penalty_assert((int)$book1['total_qty'] === 4, 'Book total_qty was not decremented upon lost write-off.');

    // Verify stock adjustment audit log exists
    $stmt = $conn->prepare("SELECT * FROM library_stock_adjustments WHERE institution_id = ? AND book_id = ? AND adjustment_mode = 'deduct' ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('ii', $institutionId, $bookId1);
    $stmt->execute();
    $adj = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    penalty_assert(!empty($adj), 'Stock adjustment record for lost write-off not found.');
    penalty_assert((int)$adj['quantity_adjusted'] === 1, 'Stock adjustment quantity mismatch.');
    penalty_assert((int)$adj['new_total_qty'] === 4, 'Stock adjustment new total mismatch.');

    // Verify fee_invoices record created and direct foreign key stored on transaction
    $stmt = $conn->prepare("SELECT * FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND title LIKE CONCAT('Library Lost Book Penalty #', ?, ' - %') LIMIT 1");
    $stmt->bind_param('iii', $institutionId, $studentId, $tx1Id);
    $stmt->execute();
    $inv1 = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    penalty_assert(!empty($inv1), 'Fee invoice record not found in fee_invoices table.');
    penalty_assert((float)$inv1['total_amount'] === 2500.00, 'Invoice total_amount mismatch.');
    penalty_assert($inv1['status'] === 'unpaid', 'Invoice status is not unpaid.');
    $inv1Id = (int)$inv1['id'];
    $itemStmt = $conn->prepare("SELECT amount, category_type FROM fee_invoice_items WHERE institution_id = ? AND invoice_id = ? LIMIT 1");
    $itemStmt->bind_param('ii', $institutionId, $inv1Id);
    $itemStmt->execute();
    $inv1Item = $itemStmt->get_result()->fetch_assoc();
    $itemStmt->close();
    penalty_assert($inv1Item && (float)$inv1Item['amount'] === 2500.00, 'Centralized invoice line item was not created for the library penalty.');

    $stmt = $conn->prepare("SELECT fee_invoice_id FROM library_transactions WHERE id = ? AND institution_id = ?");
    $stmt->bind_param('ii', $tx1Id, $institutionId);
    $stmt->execute();
    $tx1Db = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    penalty_assert(!empty($tx1Db['fee_invoice_id']) && (int)$tx1Db['fee_invoice_id'] === (int)$inv1['id'], 'library_transactions.fee_invoice_id foreign key mismatch.');
    echo "✅ PASS: Case 1 — Lost book decrements total inventory, creates unpaid fee invoice, and stores direct fee_invoice_id.\n";

    // -------------------------------------------------------------------------
    // TEST CASE 2: Return Book with Overdue Fine -> Auto-Generates Fee Invoice
    // -------------------------------------------------------------------------
    $issueRes = LibraryService::issueBook($conn, $institutionId, [
        'book_id'       => $bookId2,
        'borrower_type' => 'student',
        'student_id'    => $studentId,
        'due_date'      => date('Y-m-d', strtotime('+7 days'))
    ], 'admin@test.com', 'Test Inst');
    penalty_assert($issueRes['success'], 'Could not issue Book 2 to student: ' . ($issueRes['message'] ?? ''));

    $stmt = $conn->prepare("SELECT id FROM library_transactions WHERE institution_id = ? AND book_id = ? AND student_id = ? AND status = 'issued' LIMIT 1");
    $stmt->bind_param('iii', $institutionId, $bookId2, $studentId);
    $stmt->execute();
    $tx2 = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $tx2Id = (int)$tx2['id'];

    // Update due_date to 5 days ago to simulate overdue
    $conn->query("UPDATE library_transactions SET due_date = DATE_SUB(CURDATE(), INTERVAL 5 DAY) WHERE id = $tx2Id");

    $retRes = LibraryService::returnBook($conn, $institutionId, [
        'transaction_id' => $tx2Id,
        'fine_amount'    => 100.00,
        'notes'          => 'Late return (5 days overdue)'
    ], 'admin@test.com', 'Test Inst');
    penalty_assert($retRes['success'], 'returnBook failed.');
    penalty_assert(!empty($retRes['invoice_created']), 'Overdue fine invoice was not created.');

    // Verify book stock returned to available stock
    $book2 = LibraryService::getBookById($conn, $institutionId, $bookId2);
    penalty_assert((int)$book2['available_qty'] === 4, 'Book 2 available_qty not restored on return.');

    // Verify fee invoice created for overdue fine
    $stmt = $conn->prepare("SELECT * FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND title LIKE CONCAT('Library Overdue Fine #', ?, ' - %') LIMIT 1");
    $stmt->bind_param('iii', $institutionId, $studentId, $tx2Id);
    $stmt->execute();
    $inv2 = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    penalty_assert(!empty($inv2), 'Overdue fine invoice record not found.');
    penalty_assert((float)$inv2['total_amount'] === 100.00, 'Overdue fine invoice amount mismatch.');
    echo "✅ PASS: Case 2 — Return with late fine restores available stock and creates fee invoice.\n";

    // -------------------------------------------------------------------------
    // TEST CASE 3: Report Book Damage — Repairable Condition
    // -------------------------------------------------------------------------
    $issueRes = LibraryService::issueBook($conn, $institutionId, [
        'book_id'       => $bookId3,
        'borrower_type' => 'student',
        'student_id'    => $studentId,
        'due_date'      => date('Y-m-d', strtotime('+7 days'))
    ], 'admin@test.com', 'Test Inst');
    penalty_assert($issueRes['success'], 'Could not issue Book 3.');

    $stmt = $conn->prepare("SELECT id FROM library_transactions WHERE institution_id = ? AND book_id = ? AND student_id = ? AND status = 'issued' LIMIT 1");
    $stmt->bind_param('iii', $institutionId, $bookId3, $studentId);
    $stmt->execute();
    $tx3Id = (int)$stmt->get_result()->fetch_assoc()['id'];
    $stmt->close();

    $dmgRes = LibraryService::reportBookDamage($conn, $institutionId, [
        'transaction_id' => $tx3Id,
        'condition_mode' => 'repairable',
        'damage_fee'     => 300.00,
        'notes'          => 'Torn page index binding'
    ], 'admin@test.com', 'Test Inst');
    penalty_assert($dmgRes['success'], 'reportBookDamage repairable failed.');

    // Book 3 is returned to circulation
    $book3 = LibraryService::getBookById($conn, $institutionId, $bookId3);
    penalty_assert((int)$book3['available_qty'] === 3, 'Book 3 available_qty not restored on repairable return.');
    penalty_assert((int)$book3['total_qty'] === 3, 'Book 3 total_qty should remain 3.');

    // Fee invoice for repairable damage
    $stmt = $conn->prepare("SELECT * FROM fee_invoices WHERE institution_id = ? AND student_id = ? AND title LIKE CONCAT('Library Overdue Fine #', ?, ' - %') LIMIT 1");
    $stmt->bind_param('iii', $institutionId, $studentId, $tx3Id);
    $stmt->execute();
    $inv3 = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    penalty_assert(!empty($inv3), 'Repairable damage fine invoice not found.');
    penalty_assert((float)$inv3['total_amount'] === 300.00, 'Damage fine invoice amount mismatch.');
    echo "✅ PASS: Case 3 — Repairable damage returns book copy and bills damage fine invoice.\n";

    // -------------------------------------------------------------------------
    // TEST CASE 4: Staff Borrower — Penalty Recorded Without Student Fee Invoice
    // -------------------------------------------------------------------------
    $issueRes = LibraryService::issueBook($conn, $institutionId, [
        'book_id'       => $bookId4,
        'borrower_type' => 'staff',
        'staff_id'      => $staffUserId,
        'due_date'      => date('Y-m-d', strtotime('+14 days'))
    ], 'admin@test.com', 'Test Inst');
    penalty_assert($issueRes['success'], 'Could not issue Book 4 to staff.');

    $stmt = $conn->prepare("SELECT id FROM library_transactions WHERE institution_id = ? AND book_id = ? AND staff_id = ? AND status = 'issued' LIMIT 1");
    $stmt->bind_param('iii', $institutionId, $bookId4, $staffUserId);
    $stmt->execute();
    $tx4Id = (int)$stmt->get_result()->fetch_assoc()['id'];
    $stmt->close();

    $staffLostRes = LibraryService::markBookLost($conn, $institutionId, [
        'transaction_id'   => $tx4Id,
        'lost_penalty_fee' => 2000.00,
        'notes'            => 'Staff misplaced during seminar'
    ], 'admin@test.com');
    penalty_assert($staffLostRes['success'], 'markBookLost failed for staff.');
    penalty_assert(empty($staffLostRes['invoice_created']), 'Staff should not have created a student fee invoice.');

    // Verify transaction status and penalty
    $stmt = $conn->prepare("SELECT status, lost_penalty_fee FROM library_transactions WHERE id = ? AND institution_id = ?");
    $stmt->bind_param('ii', $tx4Id, $institutionId);
    $stmt->execute();
    $tx4 = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    penalty_assert($tx4['status'] === 'lost', 'Staff transaction status is not lost.');
    penalty_assert((float)$tx4['lost_penalty_fee'] === 2000.00, 'Staff lost penalty fee mismatch.');
    echo "✅ PASS: Case 4 — Staff lost penalty recorded in library audit without student fee invoice.\n";

    // -------------------------------------------------------------------------
    // TEST CASE 5: Transactions List exposes invoice metadata & Tenant Isolation
    // -------------------------------------------------------------------------
    $txList = LibraryService::getTransactionsList($conn, $institutionId, ['page' => 1, 'per_page' => 10]);
    penalty_assert(count($txList['transactions']) >= 4, 'Transactions list did not return expected count.');

    // Find tx1 in list and check invoice_id
    $tx1InList = null;
    foreach ($txList['transactions'] as $row) {
        if ((int)$row['id'] === $tx1Id) {
            $tx1InList = $row;
            break;
        }
    }
    penalty_assert($tx1InList !== null, 'Tx 1 not found in getTransactionsList.');
    penalty_assert(!empty($tx1InList['invoice_id']), 'invoice_id was not populated on Tx 1.');
    penalty_assert($tx1InList['invoice_status'] === 'unpaid', 'invoice_status mismatch on Tx 1.');

    // Tenant Isolation Check
    $foreignTx = LibraryService::getTransactionsList($conn, $secondInstitutionId, ['page' => 1, 'per_page' => 10]);
    penalty_assert(count($foreignTx['transactions']) === 0, 'Foreign institution was able to view transactions.');
    echo "✅ PASS: Case 5 — Transactions list exposes invoice linkage and respects strict tenant isolation.\n";

    // -------------------------------------------------------------------------
    // TEST CASE 6: Outstanding totals follow finance invoice state
    // -------------------------------------------------------------------------
    $studentOverview = LibraryService::getStudentLibraryOverview($conn, $studentId, $institutionId, []);
    penalty_assert((float)$studentOverview['total_fines'] === 2900.00, 'Student outstanding charges did not include the three open library invoices.');
    $staffOverview = LibraryService::getStaffLibraryOverview($conn, $staffUserId, $institutionId, []);
    penalty_assert((float)$staffOverview['total_fines'] === 2000.00, 'Unbilled staff penalty was not retained as outstanding.');

    $conn->query("UPDATE fee_invoices SET paid_amount = total_amount, status = 'paid' WHERE id = {$inv1Id} AND institution_id = {$institutionId}");
    $studentOverview = LibraryService::getStudentLibraryOverview($conn, $studentId, $institutionId, []);
    penalty_assert((float)$studentOverview['total_fines'] === 400.00, 'Paid library invoice remained in the outstanding total.');

    $inv2Id = (int)$inv2['id'];
    $conn->query("UPDATE fee_invoices SET status = 'cancelled' WHERE id = {$inv2Id} AND institution_id = {$institutionId}");
    $studentOverview = LibraryService::getStudentLibraryOverview($conn, $studentId, $institutionId, []);
    penalty_assert((float)$studentOverview['total_fines'] === 300.00, 'Cancelled library invoice remained in the outstanding total.');
    echo "✅ PASS: Case 6 — Outstanding charge totals exclude paid and cancelled finance invoices.\n";

    // -------------------------------------------------------------------------
    // TEST CASE 7: Foreign Key Integrity (ON DELETE SET NULL)
    // -------------------------------------------------------------------------
    $conn->query("DELETE FROM fee_invoices WHERE id = " . (int)$inv1['id']);
    $stmt = $conn->prepare("SELECT fee_invoice_id FROM library_transactions WHERE id = ?");
    $stmt->bind_param('i', $tx1Id);
    $stmt->execute();
    $tx1AfterDelete = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    penalty_assert($tx1AfterDelete['fee_invoice_id'] === null, 'fee_invoice_id was not set to NULL upon parent invoice deletion.');
    echo "✅ PASS: Case 7 — Foreign key constraint properly executes ON DELETE SET NULL upon invoice removal.\n";

    echo "🎉 ALL LIBRARY PENALTY & FEE INVOICE BILLING TESTS PASSED!\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    // Teardown
    if ($institutionId) {
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM library_stock_adjustments WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM library_transactions WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM library_books WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM students WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM users WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = $institutionId");
        $conn->query("DELETE FROM institutions WHERE id IN ($institutionId, $secondInstitutionId)");
    }
}

exit($exitCode);
