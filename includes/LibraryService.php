<?php
/**
 * LibraryService - Library & Book Management Service Layer
 * ScholarAIMS ERP Architectural Modularization
 */

if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__));
}
require_once __DIR__ . '/FeeInvoiceService.php';

class LibraryService {
    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    private static function businessDate(string $modify = ''): string {
        $date = new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi'));
        return ($modify !== '' ? $date->modify($modify) : $date)->format('Y-m-d');
    }

    private static function normalizeIsbn(string $isbn): string {
        return strtoupper((string)preg_replace('/[\s\-_]+/', '', trim($isbn)));
    }

    /**
     * Return unresolved library charges, not the lifetime total ever assessed.
     * Student invoices use the finance ledger balance; unbilled student charges
     * and staff charges remain visible until a staff billing workflow exists.
     */
    private static function getOutstandingLibraryCharges(
        mysqli $conn,
        int $instId,
        ?string $borrowerType = null,
        int $borrowerId = 0
    ): float {
        $borrowerSql = '';
        $types = 'i';
        $params = [$instId];
        if ($borrowerType === 'student' && $borrowerId > 0) {
            $borrowerSql = " AND borrower_type = 'student' AND student_id = ?";
            $types .= 'i';
            $params[] = $borrowerId;
        } elseif ($borrowerType === 'staff' && $borrowerId > 0) {
            $borrowerSql = " AND borrower_type = 'staff' AND staff_id = ?";
            $types .= 'i';
            $params[] = $borrowerId;
        }

        $linked = 0.0;
        if ($borrowerType !== 'staff') {
            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(GREATEST(fi.total_amount - fi.paid_amount, 0)), 0) AS outstanding
                FROM fee_invoices fi
                JOIN (
                    SELECT DISTINCT fee_invoice_id
                    FROM library_transactions
                    WHERE institution_id = ? AND fee_invoice_id IS NOT NULL{$borrowerSql}
                ) charges ON charges.fee_invoice_id = fi.id
                WHERE fi.institution_id = ? AND fi.status NOT IN ('cancelled', 'exempted')
            ");
            if ($stmt) {
                $linkedTypes = $types . 'i';
                $linkedParams = [...$params, $instId];
                $stmt->bind_param($linkedTypes, ...$linkedParams);
                $stmt->execute();
                $linked = (float)($stmt->get_result()->fetch_assoc()['outstanding'] ?? 0);
                $stmt->close();
            }
        }

        $unlinkedSql = "
            SELECT COALESCE(SUM(COALESCE(fine_amount, 0) + COALESCE(lost_penalty_fee, 0)), 0) AS outstanding
            FROM library_transactions
            WHERE institution_id = ?{$borrowerSql}
        ";
        if ($borrowerType !== 'staff') {
            $unlinkedSql .= " AND fee_invoice_id IS NULL";
        }
        $stmt = $conn->prepare($unlinkedSql);
        $unlinked = 0.0;
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $unlinked = (float)($stmt->get_result()->fetch_assoc()['outstanding'] ?? 0);
            $stmt->close();
        }
        return round(max(0.0, $linked + $unlinked), 2);
    }

    private static function isbnExists(mysqli $conn, int $instId, string $isbn, int $excludeBookId = 0): bool {
        $normalized = self::normalizeIsbn($isbn);
        if ($normalized === '') return false;
        $sql = "SELECT id FROM library_books
                WHERE institution_id = ?
                  AND UPPER(REPLACE(REPLACE(REPLACE(TRIM(isbn), '-', ''), ' ', ''), '_', '')) = ?";
        $types = 'is';
        $params = [$instId, $normalized];
        if ($excludeBookId > 0) {
            $sql .= ' AND id <> ?';
            $types .= 'i';
            $params[] = $excludeBookId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $exists;
    }

    private static function createStudentChargeInvoice(
        mysqli $conn,
        int $institutionId,
        ?int $sessionId,
        int $studentId,
        string $title,
        float $amount,
        string $dueDate,
        string $adminEmail
    ): int {
        $invoiceService = new FeeInvoiceService($conn, $institutionId, $sessionId);
        $result = $invoiceService->createInvoice(
            $studentId,
            $title,
            $amount,
            $dueDate,
            null,
            0,
            $adminEmail,
            [],
            null,
            true
        );
        if (($result['status'] ?? '') !== 'success' || empty($result['invoice_id'])) {
            throw new RuntimeException($result['message'] ?? 'Could not create student charge invoice.');
        }
        return (int)$result['invoice_id'];
    }

    /**
     * Keep circulation authoritative even when finance rejects a library charge.
     * Any partial invoice writes are rolled back to the savepoint while the
     * surrounding issue/return/lost transaction remains usable.
     */
    private static function tryCreateStudentChargeInvoice(
        mysqli $conn,
        int $institutionId,
        ?int $sessionId,
        int $studentId,
        string $title,
        float $amount,
        string $dueDate,
        string $adminEmail
    ): array {
        $savepoint = 'library_charge_invoice';
        $conn->query("SAVEPOINT {$savepoint}");
        try {
            $invoiceId = self::createStudentChargeInvoice(
                $conn,
                $institutionId,
                $sessionId,
                $studentId,
                $title,
                $amount,
                $dueDate,
                $adminEmail
            );
            $conn->query("RELEASE SAVEPOINT {$savepoint}");
            return ['invoice_id' => $invoiceId, 'error' => null];
        } catch (Throwable $e) {
            $conn->query("ROLLBACK TO SAVEPOINT {$savepoint}");
            $conn->query("RELEASE SAVEPOINT {$savepoint}");
            return ['invoice_id' => 0, 'error' => $e->getMessage()];
        }
    }

    /**
     * Validate the borrower and enforce the same circulation policy for every
     * issue entry point (manual form, scanner and future integrations).
     */
    private static function assertBorrowerEligibleForIssue(
        mysqli $conn,
        int $instId,
        string $borrowerType,
        int $borrowerId
    ): void {
        if ($borrowerType === 'student') {
            $borrowerStmt = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ? AND status = 'active'");
            $borrowerColumn = 'student_id';
            $maxLoans = 3;
        } else {
            $borrowerStmt = $conn->prepare("SELECT id FROM users WHERE id = ? AND institution_id = ? AND blocked = 0 AND role NOT IN ('super_admin', 'student', 'parent')");
            $borrowerColumn = 'staff_id';
            $maxLoans = 5;
        }
        $borrowerStmt->bind_param('ii', $borrowerId, $instId);
        $borrowerStmt->execute();
        $borrowerExists = (bool)$borrowerStmt->get_result()->fetch_assoc();
        $borrowerStmt->close();
        if (!$borrowerExists) {
            throw new RuntimeException('Selected borrower is not active or available in this institution.');
        }

        $loanStmt = $conn->prepare("SELECT COUNT(*) AS active_count, SUM(CASE WHEN due_date < CURDATE() THEN 1 ELSE 0 END) AS overdue_count FROM library_transactions WHERE institution_id = ? AND borrower_type = ? AND {$borrowerColumn} = ? AND status IN ('issued', 'overdue')");
        $loanStmt->bind_param('isi', $instId, $borrowerType, $borrowerId);
        $loanStmt->execute();
        $counts = $loanStmt->get_result()->fetch_assoc() ?: [];
        $loanStmt->close();

        $activeCount = (int)($counts['active_count'] ?? 0);
        $overdueCount = (int)($counts['overdue_count'] ?? 0);
        if ($overdueCount > 0) {
            throw new RuntimeException("Borrower has {$overdueCount} overdue book(s) that must be resolved before another issue.");
        }
        if ($activeCount >= $maxLoans) {
            throw new RuntimeException("Maximum active loan limit ({$maxLoans} books) reached.");
        }
    }

    /**
     * Handle Library Bulk Actions (Export CSV, Mark Returned, Delete)
     */
    public function handleBulkAction(int $inst_id, string $action, array $ids, string $adminEmail = 'Unknown Staff', string $institutionName = 'ScholarAIMS Library'): void {
        if (empty($ids)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'No valid IDs provided.']);
            exit;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        // --- EXPORT CSV ---
        if ($action === 'export_csv') {
            $sql = "SELECT t.id, b.title, t.issue_date, t.due_date, t.return_date, t.status, t.borrower_type, t.fine_amount, t.lost_penalty_fee, COALESCE(s.name, u.name) as borrower_name FROM library_transactions t JOIN library_books b ON t.book_id = b.id AND b.institution_id = t.institution_id LEFT JOIN students s ON t.student_id = s.id AND s.institution_id = t.institution_id AND t.borrower_type = 'student' LEFT JOIN users u ON t.staff_id = u.id AND u.institution_id = t.institution_id AND t.borrower_type = 'staff' WHERE t.institution_id = ? AND t.id IN ($placeholders) ORDER BY t.id DESC";

            $stmt_csv = $this->conn->prepare($sql);
            $types = "i" . str_repeat("i", count($ids));
            $params = array_merge([$inst_id], $ids);
            $stmt_csv->bind_param($types, ...$params);
            $stmt_csv->execute();
            $q = $stmt_csv->get_result();

            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="library_transactions_' . date('Y-m-d') . '.csv"');

            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Borrower', 'Type', 'Book Title', 'Issue Date', 'Due Date', 'Return Date', 'Status', 'Fine (PKR)', 'Penalty (PKR)']);
            if ($q) {
                while ($row = $q->fetch_assoc()) {
                    $csvRow = [
                        $row['id'],
                        $row['borrower_name'],
                        $row['borrower_type'],
                        $row['title'],
                        $row['issue_date'],
                        $row['due_date'],
                        $row['return_date'] ?? '',
                        $row['status'],
                        number_format($row['fine_amount'], 2),
                        number_format($row['lost_penalty_fee'], 2),
                    ];
                    if (function_exists('sanitizeCsvRow')) {
                        $csvRow = sanitizeCsvRow($csvRow);
                    }
                    fputcsv($out, $csvRow);
                }
            }
            fclose($out);
            exit;
        }

        header('Content-Type: application/json');

        // --- MARK AS RETURNED ---
        if ($action === 'mark_returned') {
            $updated = 0;
            $failed = [];
            foreach ($ids as $id) {
                $result = self::returnBook($this->conn, $inst_id, [
                    'transaction_id' => (int)$id,
                    'fine_amount' => 0,
                    'notes' => 'Bulk return',
                ], $adminEmail, $institutionName);
                if (!empty($result['success'])) {
                    $updated++;
                } else {
                    $failed[] = ['id' => (int)$id, 'message' => (string)($result['message'] ?? 'Return failed.')];
                }
            }

            echo json_encode([
                'success' => $updated > 0 && empty($failed),
                'partial' => $updated > 0 && !empty($failed),
                'message' => "$updated transaction(s) marked as returned." . (!empty($failed) ? ' Some records require individual review.' : ''),
                'failed' => $failed,
            ]);
            exit;
        }

        // --- DELETE ---
        if ($action === 'delete') {
            http_response_code(409);
            echo json_encode([
                'success' => false,
                'message' => 'Circulation history is immutable and cannot be deleted. Use the appropriate return, lost or damaged workflow instead.'
            ]);
            exit;
        }

        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
        exit;
    }

    /**
     * Get paginated transactions list with search and status filtering
     */
    public static function getTransactionsList(mysqli $conn, int $inst_id, array $filters): array {
        $status = $filters['status'] ?? '';
        $search = $filters['search'] ?? '';
        $page = max(1, (int)($filters['page'] ?? 1));
        $per_page = max(1, (int)($filters['per_page'] ?? 10));
        $offset = ($page - 1) * $per_page;

        $where = "WHERE t.institution_id = ?";
        $params = [$inst_id];
        $types = "i";

        if ($status !== '') {
            $where .= " AND t.status = ?";
            $params[] = $status;
            $types .= "s";
        }

        if ($search !== '') {
            $where .= " AND (b.title LIKE ? OR b.isbn LIKE ? OR s.name LIKE ? OR u.name LIKE ?)";
            $like = "%$search%";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $types .= "ssss";
        }

        $cnt_sql = "SELECT COUNT(*) as total FROM library_transactions t
                    JOIN library_books b ON t.book_id = b.id AND b.institution_id = t.institution_id
                    LEFT JOIN students s ON t.student_id = s.id AND s.institution_id = t.institution_id AND t.borrower_type = 'student'
                    LEFT JOIN users u ON t.staff_id = u.id AND u.institution_id = t.institution_id AND t.borrower_type = 'staff'
                    $where";
        $stmt_cnt = $conn->prepare($cnt_sql);
        $stmt_cnt->bind_param($types, ...$params);
        $stmt_cnt->execute();
        $total_records = (int)($stmt_cnt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt_cnt->close();

        $total_pages = max(1, (int)ceil($total_records / $per_page));

        $sql = "SELECT t.*,
                       b.title as book_title,
                       b.title,
                       b.isbn,
                       b.price,
                       b.location_rack,
                       COALESCE(s.name, u.name) as borrower_name,
                       COALESCE(s.roll_no, u.role) as borrower_identifier,
                       s.roll_no as student_roll,
                       u.email as borrower_email,
                       fi.id as invoice_id,
                       fi.status as invoice_status,
                       fi.total_amount as invoice_amount,
                       fi.paid_amount as invoice_paid
                FROM library_transactions t
                JOIN library_books b ON t.book_id = b.id AND t.institution_id = b.institution_id
                LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student' AND s.institution_id = t.institution_id
                LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff' AND u.institution_id = t.institution_id
                LEFT JOIN fee_invoices fi ON (
                    fi.id = t.fee_invoice_id
                    AND fi.institution_id = t.institution_id
                )
                $where
                ORDER BY t.id DESC LIMIT ? OFFSET ?";
        $stmt = $conn->prepare($sql);
        $types .= "ii";
        $params[] = $per_page;
        $params[] = $offset;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $transactions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return [
            'transactions'  => $transactions,
            'total_records' => $total_records,
            'total_pages'   => $total_pages
        ];
    }

    /**
     * Get available books for dropdown
     */
    public static function getAvailableBooksDropdown(mysqli $conn, int $inst_id): array {
        $stmt = $conn->prepare("SELECT id, title, author, available_qty, location_rack FROM library_books WHERE institution_id = ? AND available_qty > 0 ORDER BY title ASC");
        if (!$stmt) return [];
        $stmt->bind_param("i", $inst_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res ?: [];
    }

    /**
     * Get borrowers for dropdown
     */
    public static function getBorrowersDropdown(mysqli $conn, int $inst_id): array {
        $students = [];
        $s_stmt = $conn->prepare("
            SELECT s.id, s.name, s.roll_no, COALESCE(d.name, '') as dept_name
            FROM students s
            LEFT JOIN departments d ON d.id = s.department_id AND d.institution_id = s.institution_id
            WHERE s.institution_id = ? AND s.status = 'active'
            ORDER BY s.name ASC
        ");
        if ($s_stmt) {
            $s_stmt->bind_param("i", $inst_id);
            $s_stmt->execute();
            $students = $s_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $s_stmt->close();
        }

        $staff = [];
        $u_stmt = $conn->prepare("SELECT id, name, role, email FROM users WHERE institution_id = ? AND role NOT IN ('super_admin', 'student', 'parent') AND blocked = 0 ORDER BY name ASC");
        if ($u_stmt) {
            $u_stmt->bind_param("i", $inst_id);
            $u_stmt->execute();
            $staff = $u_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $u_stmt->close();
        }

        return ['students' => $students, 'staff' => $staff];
    }

    /** Bounded server-side lookup for the issue modal; never preload whole catalogs. */
    public static function searchIssueOptions(mysqli $conn, int $inst_id, string $type, string $query, int $limit = 20): array {
        $query = trim($query);
        if (mb_strlen($query) < 2) return [];
        $limit = max(1, min(30, $limit));
        $like = '%' . $query . '%';
        $rows = [];

        if ($type === 'book') {
            $stmt = $conn->prepare("
                SELECT id, title, author, available_qty, location_rack
                FROM library_books
                WHERE institution_id = ? AND available_qty > 0
                  AND (title LIKE ? OR author LIKE ? OR isbn LIKE ? OR location_rack LIKE ?)
                ORDER BY title ASC LIMIT ?
            ");
            if (!$stmt) return [];
            $stmt->bind_param('issssi', $inst_id, $like, $like, $like, $like, $limit);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $author = trim((string)($row['author'] ?? '')) ?: 'Unknown Author';
                $rack = trim((string)($row['location_rack'] ?? ''));
                $rows[] = [
                    'id' => (int)$row['id'],
                    'text' => $row['title'] . " ({$author}) — " . (int)$row['available_qty'] . ' in stock' . ($rack !== '' ? " [{$rack}]" : ''),
                ];
            }
            $stmt->close();
            return $rows;
        }

        if ($type === 'student') {
            $stmt = $conn->prepare("
                SELECT s.id, s.name, s.roll_no, COALESCE(d.name, '') AS dept_name
                FROM students s
                LEFT JOIN departments d ON d.id = s.department_id AND d.institution_id = s.institution_id
                WHERE s.institution_id = ? AND s.status = 'active'
                  AND (s.name LIKE ? OR s.roll_no LIKE ? OR s.email LIKE ? OR d.name LIKE ?)
                ORDER BY s.name ASC LIMIT ?
            ");
            if (!$stmt) return [];
            $stmt->bind_param('issssi', $inst_id, $like, $like, $like, $like, $limit);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $dept = trim((string)$row['dept_name']);
                $rows[] = ['id' => (int)$row['id'], 'text' => $row['name'] . ' (Roll: ' . $row['roll_no'] . ')' . ($dept !== '' ? " — {$dept}" : '')];
            }
            $stmt->close();
            return $rows;
        }

        if ($type === 'staff') {
            $stmt = $conn->prepare("
                SELECT id, name, role, email
                FROM users
                WHERE institution_id = ? AND blocked = 0
                  AND role NOT IN ('super_admin', 'student', 'parent')
                  AND (name LIKE ? OR email LIKE ? OR role LIKE ?)
                ORDER BY name ASC LIMIT ?
            ");
            if (!$stmt) return [];
            $stmt->bind_param('isssi', $inst_id, $like, $like, $like, $limit);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $rows[] = ['id' => (int)$row['id'], 'text' => $row['name'] . ' (' . ucfirst((string)$row['role']) . ') — ' . $row['email']];
            }
            $stmt->close();
        }
        return $rows;
    }

    /**
     * Issue book transaction
     */
    public static function issueBook(mysqli $conn, int $inst_id, array $post, string $admin_email, string $inst_name): array {
        $book_id = (int)($post['book_id'] ?? 0);
        $borrower_type = $post['borrower_type'] ?? 'student';
        $borrower_id = (int)($post['borrower_id'] ?? ($borrower_type === 'student' ? ($post['student_id'] ?? 0) : ($post['staff_id'] ?? 0)));
        $due_date = $post['due_date'] ?? self::businessDate('+14 days');
        $issue_date = self::businessDate();

        if ($book_id <= 0 || $borrower_id <= 0 || !in_array($borrower_type, ['student', 'staff'], true)) {
            return ['success' => false, 'message' => 'Please select a valid book and borrower.'];
        }

        $dueDateObject = DateTime::createFromFormat('Y-m-d', $due_date);
        if (!$dueDateObject || $dueDateObject->format('Y-m-d') !== $due_date || $due_date < $issue_date) {
            return ['success' => false, 'message' => 'Please select a valid due date.'];
        }

        $conn->begin_transaction();
        try {
            $b_stmt = $conn->prepare("SELECT id, title, total_qty, available_qty FROM library_books WHERE id = ? AND institution_id = ? FOR UPDATE");
            $b_stmt->bind_param("ii", $book_id, $inst_id);
            $b_stmt->execute();
            $book = $b_stmt->get_result()->fetch_assoc();
            $b_stmt->close();

            if (!$book || $book['available_qty'] <= 0) {
                throw new Exception("Selected book is currently out of stock.");
            }

            self::assertBorrowerEligibleForIssue($conn, $inst_id, $borrower_type, $borrower_id);

            $borrowerColumn = $borrower_type === 'student' ? 'student_id' : 'staff_id';
            $duplicateStmt = $conn->prepare("SELECT id FROM library_transactions WHERE institution_id = ? AND book_id = ? AND borrower_type = ? AND {$borrowerColumn} = ? AND status IN ('issued', 'overdue') LIMIT 1");
            $duplicateStmt->bind_param('iisi', $inst_id, $book_id, $borrower_type, $borrower_id);
            $duplicateStmt->execute();
            $alreadyIssued = (bool)$duplicateStmt->get_result()->fetch_assoc();
            $duplicateStmt->close();
            if ($alreadyIssued) {
                throw new Exception('This book is already issued to the selected borrower.');
            }

            self::releaseExpiredReservationHolds($conn, $inst_id, $book_id);
            $queueStmt = $conn->prepare("SELECT id, borrower_type, student_id, staff_id FROM library_reservations WHERE institution_id = ? AND book_id = ? AND status IN ('waiting', 'notifying', 'notified') ORDER BY CASE WHEN status IN ('notifying', 'notified') THEN 0 ELSE 1 END, reservation_date ASC, id ASC FOR UPDATE");
            $queueStmt->bind_param('ii', $inst_id, $book_id);
            $queueStmt->execute();
            $queueResult = $queueStmt->get_result();
            $queueCount = $queueResult->num_rows;
            $firstReservation = $queueResult->fetch_assoc();
            $queueStmt->close();

            $matchedReservationId = 0;
            if ($firstReservation) {
                $reservationBorrowerId = $firstReservation['borrower_type'] === 'student'
                    ? (int)($firstReservation['student_id'] ?? 0)
                    : (int)($firstReservation['staff_id'] ?? 0);
                $isFirstInQueue = $firstReservation['borrower_type'] === $borrower_type
                    && $reservationBorrowerId === $borrower_id;
                if ($isFirstInQueue) {
                    $matchedReservationId = (int)$firstReservation['id'];
                } elseif ((int)$book['available_qty'] <= $queueCount) {
                    throw new RuntimeException('Available copies are reserved for patrons ahead in the reservation queue.');
                }
            }

            $student_id = ($borrower_type === 'student') ? $borrower_id : null;
            $staff_id = ($borrower_type === 'staff') ? $borrower_id : null;

            $ins = $conn->prepare("INSERT INTO library_transactions (institution_id, book_id, borrower_type, student_id, staff_id, issue_date, due_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'issued')");
            $ins->bind_param("iisiiss", $inst_id, $book_id, $borrower_type, $student_id, $staff_id, $issue_date, $due_date);
            $ins->execute();
            $transactionId = (int)$conn->insert_id;
            $ins->close();

            $previousAvailable = (int)$book['available_qty'];
            $newAvailable = $previousAvailable - 1;
            $upd = $conn->prepare("UPDATE library_books SET available_qty = ? WHERE id = ? AND institution_id = ?");
            $upd->bind_param("iii", $newAvailable, $book_id, $inst_id);
            $upd->execute();
            $upd->close();

            self::logStockAdjustment(
                $conn,
                $inst_id,
                $book_id,
                'manual_edit',
                1,
                (int)$book['total_qty'],
                (int)$book['total_qty'],
                $previousAvailable,
                $newAvailable,
                "Book issued (Tx #{$transactionId})",
                $admin_email
            );

            if ($matchedReservationId > 0) {
                $fulfilled = $conn->prepare("UPDATE library_reservations SET status = 'fulfilled' WHERE id = ? AND institution_id = ? AND status IN ('waiting', 'notifying', 'notified')");
                $fulfilled->bind_param('ii', $matchedReservationId, $inst_id);
                $fulfilled->execute();
                $fulfilled->close();
            }

            $conn->commit();
            return ['success' => true, 'message' => 'Book issued successfully.', 'transaction_id' => $transactionId];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Return book transaction with automated fine invoice generation
     */
    public static function returnBook(mysqli $conn, int $inst_id, array $post, string $admin_email, string $inst_name): array {
        $tx_id = (int)($post['transaction_id'] ?? $post['id'] ?? 0);
        $fine_amount = max(0, floatval($post['fine_amount'] ?? 0));
        $notes = trim((string)($post['notes'] ?? ''));
        $today = self::businessDate();

        if ($tx_id <= 0) {
            return ['success' => false, 'message' => 'Invalid transaction ID.'];
        }

        $conn->begin_transaction();
        try {
            $tx_stmt = $conn->prepare("
                SELECT t.book_id, t.status, t.borrower_type, t.student_id,
                       b.title AS book_title, b.total_qty, b.available_qty, s.session_id
                FROM library_transactions t
                JOIN library_books b ON b.id = t.book_id AND b.institution_id = t.institution_id
                LEFT JOIN students s ON s.id = t.student_id AND s.institution_id = t.institution_id
                WHERE t.id = ? AND t.institution_id = ?
                FOR UPDATE
            ");
            $tx_stmt->bind_param("ii", $tx_id, $inst_id);
            $tx_stmt->execute();
            $tx = $tx_stmt->get_result()->fetch_assoc();
            $tx_stmt->close();

            if (!$tx || !in_array($tx['status'], ['issued', 'overdue'], true)) {
                throw new Exception("Transaction not found or book already returned.");
            }

            $book_id = (int)$tx['book_id'];

            if ($notes !== '') {
                $upd_tx = $conn->prepare("UPDATE library_transactions SET status = 'returned', return_date = ?, fine_amount = ?, notes = ? WHERE id = ? AND institution_id = ?");
                $upd_tx->bind_param("sdsii", $today, $fine_amount, $notes, $tx_id, $inst_id);
            } else {
                $upd_tx = $conn->prepare("UPDATE library_transactions SET status = 'returned', return_date = ?, fine_amount = ? WHERE id = ? AND institution_id = ?");
                $upd_tx->bind_param("sdii", $today, $fine_amount, $tx_id, $inst_id);
            }
            $upd_tx->execute();
            $upd_tx->close();

            $previousAvailable = (int)$tx['available_qty'];
            $newAvailable = min((int)$tx['total_qty'], $previousAvailable + 1);
            $upd_b = $conn->prepare("UPDATE library_books SET available_qty = ? WHERE id = ? AND institution_id = ?");
            $upd_b->bind_param("iii", $newAvailable, $book_id, $inst_id);
            $upd_b->execute();
            $upd_b->close();

            self::logStockAdjustment(
                $conn,
                $inst_id,
                $book_id,
                'manual_edit',
                1,
                (int)$tx['total_qty'],
                (int)$tx['total_qty'],
                $previousAvailable,
                $newAvailable,
                "Book returned (Tx #{$tx_id})",
                $admin_email
            );

            // Auto-generate fee invoice for student overdue fines
            $invoiceCreated = false;
            $invoiceError = null;
            $studentId = (int)($tx['student_id'] ?? 0);
            if ($tx['borrower_type'] === 'student' && $studentId > 0 && $fine_amount > 0) {
                $sessionId = !empty($tx['session_id']) ? (int)$tx['session_id'] : null;
                $dueDate = self::businessDate();
                $title = substr('Library Overdue Fine #' . $tx_id . ' - ' . ($tx['book_title'] ?? 'Book'), 0, 255);
                $invoiceResult = self::tryCreateStudentChargeInvoice($conn, $inst_id, $sessionId, $studentId, $title, $fine_amount, $dueDate, $admin_email);
                $invoiceId = (int)$invoiceResult['invoice_id'];
                $invoiceError = $invoiceResult['error'];
                if ($invoiceId > 0) {
                    $invoiceCreated = true;
                    $updTxInv = $conn->prepare("UPDATE library_transactions SET fee_invoice_id = ? WHERE id = ? AND institution_id = ?");
                    $updTxInv->bind_param("iii", $invoiceId, $tx_id, $inst_id);
                    $updTxInv->execute();
                    $updTxInv->close();

                    if (function_exists('logAdminAction')) {
                        logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_FINE_INVOICE', "Created overdue fine invoice #$invoiceId for transaction #$tx_id (Amount: $fine_amount)");
                    }
                }
            }

            $notified = self::autoNotifyNextReservation($conn, $inst_id, $book_id, 48, true, true);

            $conn->commit();
            if (!empty($notified['email_delivery'])) {
                $notified['email_delivery'] = EmailService::dispatchStagedResult($inst_id, $notified['email_delivery']);
                $notified['email_queued'] = !empty($notified['email_delivery']['accepted']);
            }
            $msg = 'Book marked as returned.';
            if ($invoiceCreated) {
                $msg .= " Overdue fine invoice created (Rs. " . number_format($fine_amount, 2) . ").";
            } elseif ($invoiceError !== null) {
                $msg .= ' The return was saved, but the fine invoice requires finance follow-up.';
            }
            if ($notified) {
                $msg .= " Reservation queue notified for: {$notified['requester_name']} (Held for {$notified['holding_hours']}h).";
            }
            return [
                'success'              => true,
                'message'              => $msg,
                'notified_reservation' => $notified,
                'invoice_created'      => $invoiceCreated,
                'invoice_error'        => $invoiceError
            ];
        } catch (Exception $e) {
            $conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Renew an issued book loan
     */
    public static function renewBook(mysqli $conn, int $inst_id, array $post, string $admin_email, string $inst_name = 'ScholarAIMS Library'): array {
        $tx_id = (int)($post['transaction_id'] ?? $post['id'] ?? 0);
        $extension_days = max(1, min(60, (int)($post['extension_days'] ?? 14)));
        $notes = trim((string)($post['notes'] ?? ''));

        if ($tx_id <= 0) {
            return ['success' => false, 'message' => 'Invalid transaction ID.'];
        }

        $conn->begin_transaction();
        try {
            $tx_stmt = $conn->prepare("
                SELECT t.id, t.book_id, t.status, t.borrower_type, t.student_id, t.staff_id, t.due_date,
                       COALESCE(t.fine_amount, 0) AS fine_amount, COALESCE(t.fee_invoice_id, 0) AS fee_invoice_id,
                       b.title AS book_title, s.session_id
                FROM library_transactions t
                JOIN library_books b ON b.id = t.book_id AND b.institution_id = t.institution_id
                LEFT JOIN students s ON s.id = t.student_id AND s.institution_id = t.institution_id
                WHERE t.id = ? AND t.institution_id = ?
                FOR UPDATE
            ");
            $tx_stmt->bind_param("ii", $tx_id, $inst_id);
            $tx_stmt->execute();
            $tx = $tx_stmt->get_result()->fetch_assoc();
            $tx_stmt->close();

            if (!$tx) {
                throw new Exception("Transaction not found in this institution.");
            }

            if (!in_array($tx['status'], ['issued', 'overdue'], true)) {
                throw new Exception("Only currently active or issued loans can be renewed.");
            }

            // Verify borrower is still active
            if ($tx['borrower_type'] === 'student') {
                $bStmt = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ? AND status = 'active'");
                $bStmt->bind_param("ii", $tx['student_id'], $inst_id);
            } else {
                $bStmt = $conn->prepare("SELECT id FROM users WHERE id = ? AND institution_id = ? AND blocked = 0 AND role NOT IN ('super_admin', 'student', 'parent')");
                $bStmt->bind_param("ii", $tx['staff_id'], $inst_id);
            }
            $bStmt->execute();
            $borrowerValid = (bool)$bStmt->get_result()->fetch_assoc();
            $bStmt->close();

            if (!$borrowerValid) {
                throw new Exception("The borrower is no longer active in this institution.");
            }

            // Check if another borrower has reserved this book
            $borrowerId = ($tx['borrower_type'] === 'student') ? (int)$tx['student_id'] : (int)$tx['staff_id'];
            if ($tx['borrower_type'] === 'student') {
                $resvStmt = $conn->prepare("
                    SELECT id FROM library_reservations
                    WHERE institution_id = ? AND book_id = ? AND status IN ('waiting', 'notifying', 'notified')
                      AND NOT (borrower_type = 'student' AND student_id = ?)
                    LIMIT 1
                ");
                $resvStmt->bind_param("iii", $inst_id, $tx['book_id'], $borrowerId);
            } else {
                $resvStmt = $conn->prepare("
                    SELECT id FROM library_reservations
                    WHERE institution_id = ? AND book_id = ? AND status IN ('waiting', 'notifying', 'notified')
                      AND NOT (borrower_type = 'staff' AND staff_id = ?)
                    LIMIT 1
                ");
                $resvStmt->bind_param("iii", $inst_id, $tx['book_id'], $borrowerId);
            }
            $resvStmt->execute();
            $hasWaitingReservation = (bool)$resvStmt->get_result()->fetch_assoc();
            $resvStmt->close();

            if ($hasWaitingReservation) {
                throw new Exception("Cannot renew: another borrower has reserved this book.");
            }

            $today = self::businessDate();
            $isOverdue = ($tx['status'] === 'overdue' || $tx['due_date'] < $today);
            $daysLate = $isOverdue ? max(1, (int)((strtotime($today) - strtotime($tx['due_date'])) / 86400)) : 0;

            // Calculate accrued overdue fine: caller amount or default Rs. 20/day
            $fineToBill = 0.0;
            if ($isOverdue) {
                $fineToBill = isset($post['fine_amount']) && is_numeric($post['fine_amount'])
                    ? max(0, floatval($post['fine_amount']))
                    : floatval($daysLate * 20.0);
            }

            $totalFine = floatval($tx['fine_amount']) + $fineToBill;
            $invoiceCreated = false;
            $invoiceError = null;
            $invoiceId = (int)$tx['fee_invoice_id'] > 0 ? (int)$tx['fee_invoice_id'] : null;

            // Auto-generate fee invoice for student overdue fine upon renewal
            $studentId = (int)($tx['student_id'] ?? 0);
            if ($isOverdue && $tx['borrower_type'] === 'student' && $studentId > 0 && $fineToBill > 0) {
                $sessionId = !empty($tx['session_id']) ? (int)$tx['session_id'] : null;
                $invDueDate = self::businessDate();
                $title = substr('Library Overdue Fine (Renewal) #' . $tx_id . ' - ' . ($tx['book_title'] ?? 'Book'), 0, 255);
                $invoiceResult = self::tryCreateStudentChargeInvoice($conn, $inst_id, $sessionId, $studentId, $title, $fineToBill, $invDueDate, $admin_email);
                $createdInvoiceId = (int)$invoiceResult['invoice_id'];
                $invoiceError = $invoiceResult['error'];
                if ($createdInvoiceId > 0) {
                    $invoiceId = $createdInvoiceId;
                    $invoiceCreated = true;
                    if (function_exists('logAdminAction')) {
                        logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_FINE_INVOICE', "Created overdue fine invoice #$invoiceId on renewal for transaction #$tx_id (Amount: $fineToBill)");
                    }
                }
            }

            // Calculate new due date: if currently past due, extend from today; otherwise extend from current due date
            $baseDate = $isOverdue ? $today : $tx['due_date'];
            $newDueDate = date('Y-m-d', strtotime("$baseDate +{$extension_days} days"));

            $fineNote = $fineToBill > 0 ? " | Accrued late fine: Rs. " . number_format($fineToBill, 2) . ($invoiceCreated ? " (Invoice #$invoiceId)" : "") : "";
            $renewalNote = "\n[Renewed on " . date('Y-m-d H:i') . " by {$admin_email}, extended {$extension_days} days to {$newDueDate}{$fineNote}]" . ($notes !== '' ? " - " . $notes : '');

            $upd = $conn->prepare("
                UPDATE library_transactions
                SET due_date = ?, status = 'issued', fine_amount = ?, fee_invoice_id = ?, notes = CONCAT(COALESCE(notes, ''), ?)
                WHERE id = ? AND institution_id = ?
            ");
            $upd->bind_param("sdisii", $newDueDate, $totalFine, $invoiceId, $renewalNote, $tx_id, $inst_id);
            $upd->execute();
            $upd->close();

            if (function_exists('logAdminAction')) {
                logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_RENEW', "Renewed book '{$tx['book_title']}' for transaction #{$tx_id} to {$newDueDate}" . ($fineToBill > 0 ? " with late fine Rs. $fineToBill" : ""));
            }

            $conn->commit();

            $msg = "Book loan renewed successfully until " . date('M d, Y', strtotime($newDueDate)) . ".";
            if ($invoiceCreated) {
                $msg .= " Accrued overdue fine billed to invoice #{$invoiceId} (Rs. " . number_format($fineToBill, 2) . ").";
            } elseif ($fineToBill > 0) {
                $msg .= " Accrued overdue fine of Rs. " . number_format($fineToBill, 2) . " recorded; finance follow-up is required.";
            }

            return [
                'success'         => true,
                'message'         => $msg,
                'new_due_date'    => $newDueDate,
                'fine_amount'     => $fineToBill,
                'total_fine'      => $totalFine,
                'invoice_created' => $invoiceCreated,
                'invoice_id'      => $invoiceId,
                'invoice_error'   => $invoiceError
            ];
        } catch (Exception $e) {
            $conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Mark book lost transaction with inventory deduction and fee invoice generation
     */
    public static function markBookLost(mysqli $conn, int $inst_id, array $post, string $admin_email): array {
        $tx_id = (int)($post['transaction_id'] ?? $post['id'] ?? 0);
        $penalty = max(0, floatval($post['lost_penalty_fee'] ?? 0));
        $notes = trim((string)($post['notes'] ?? ''));

        if ($tx_id <= 0) {
            return ['success' => false, 'message' => 'Invalid transaction ID.'];
        }

        $conn->begin_transaction();
        try {
            $tx_stmt = $conn->prepare("
                SELECT t.id, t.book_id, t.status, t.borrower_type, t.student_id,
                       b.title AS book_title, b.total_qty, b.available_qty, s.session_id
                FROM library_transactions t
                JOIN library_books b ON b.id = t.book_id AND b.institution_id = t.institution_id
                LEFT JOIN students s ON s.id = t.student_id AND s.institution_id = t.institution_id
                WHERE t.id = ? AND t.institution_id = ?
                FOR UPDATE
            ");
            $tx_stmt->bind_param("ii", $tx_id, $inst_id);
            $tx_stmt->execute();
            $tx = $tx_stmt->get_result()->fetch_assoc();
            $tx_stmt->close();

            if (!$tx || !in_array($tx['status'], ['issued', 'overdue'], true)) {
                throw new Exception('Unable to mark book as lost. Transaction is not currently active.');
            }

            $bookId = (int)$tx['book_id'];
            $oldTotal = (int)$tx['total_qty'];
            $newTotal = max(0, $oldTotal - 1);
            $avail = (int)$tx['available_qty'];

            $txNotes = $notes !== '' ? $notes : 'Reported lost by borrower';
            $stmt = $conn->prepare("UPDATE library_transactions SET status = 'lost', lost_penalty_fee = ?, notes = ? WHERE id = ? AND institution_id = ?");
            $stmt->bind_param("dsii", $penalty, $txNotes, $tx_id, $inst_id);
            $stmt->execute();
            $stmt->close();

            // Decrement total inventory quantity as the book is written off
            $updBook = $conn->prepare("UPDATE library_books SET total_qty = ? WHERE id = ? AND institution_id = ?");
            $updBook->bind_param("iii", $newTotal, $bookId, $inst_id);
            $updBook->execute();
            $updBook->close();

            // Log stock movement audit trail
            self::logStockAdjustment(
                $conn, $inst_id, $bookId, 'deduct', 1,
                $oldTotal, $newTotal, $avail, $avail,
                "Lost book write-off (Tx #$tx_id)", $admin_email
            );

            $invoiceCreated = false;
            $invoiceError = null;
            $studentId = (int)($tx['student_id'] ?? 0);
            if ($tx['borrower_type'] === 'student' && $studentId > 0 && $penalty > 0) {
                $sessionId = !empty($tx['session_id']) ? (int)$tx['session_id'] : null;
                $dueDate = self::businessDate();
                $title = substr('Library Lost Book Penalty #' . $tx_id . ' - ' . ($tx['book_title'] ?? 'Book'), 0, 255);
                $invoiceResult = self::tryCreateStudentChargeInvoice($conn, $inst_id, $sessionId, $studentId, $title, $penalty, $dueDate, $admin_email);
                $invoiceId = (int)$invoiceResult['invoice_id'];
                $invoiceError = $invoiceResult['error'];
                if ($invoiceId > 0) {
                    $invoiceCreated = true;
                    $updTxInv = $conn->prepare("UPDATE library_transactions SET fee_invoice_id = ? WHERE id = ? AND institution_id = ?");
                    $updTxInv->bind_param("iii", $invoiceId, $tx_id, $inst_id);
                    $updTxInv->execute();
                    $updTxInv->close();

                    if (function_exists('logAdminAction')) {
                        logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_LOST_PENALTY_INVOICE', "Created invoice #$invoiceId for lost book transaction #$tx_id (Amount: $penalty)");
                    }
                }
            }

            $conn->commit();
            return [
                'success'         => true,
                'message'         => $invoiceCreated ? 'Book marked as lost and penalty invoice created.' : ($invoiceError !== null ? 'Book marked as lost; the penalty requires finance follow-up.' : 'Book marked as lost.'),
                'invoice_created' => $invoiceCreated,
                'invoice_error'   => $invoiceError
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            if ($e->getCode() === 1062 || strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return ['success' => false, 'message' => 'A penalty invoice already exists for this lost book.'];
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Report damaged book with repairable vs irreparable condition handling
     */
    public static function reportBookDamage(mysqli $conn, int $inst_id, array $post, string $admin_email, string $inst_name = 'ScholarAIMS Library'): array {
        $conditionMode = trim((string)($post['condition_mode'] ?? 'irreparable')); // 'repairable' or 'irreparable'
        $damageFee = max(0, floatval($post['damage_fee'] ?? $post['lost_penalty_fee'] ?? 0));
        $notes = trim((string)($post['notes'] ?? ''));

        if ($conditionMode === 'repairable') {
            // Book is returned to active circulation with repairable damage fine
            $post['fine_amount'] = $damageFee;
            $post['notes'] = $notes !== '' ? "Returned (Repairable damage): $notes" : "Returned with repairable damage fee";
            return self::returnBook($conn, $inst_id, $post, $admin_email, $inst_name);
        }

        // Irreparable damage -> write off copy from catalog and bill replacement fee
        $post['lost_penalty_fee'] = $damageFee;
        $post['notes'] = $notes !== '' ? "Damaged beyond repair: $notes" : "Damaged beyond repair";
        return self::markBookLost($conn, $inst_id, $post, $admin_email);
    }

    /**
     * Get paginated books list with multi-field search, rack/source/stock status filtering, and whitelisted sorting
     */
    public static function getBooksList(mysqli $conn, int $inst_id, array $filters): array {
        $search = trim((string)($filters['search'] ?? ''));
        $category = trim((string)($filters['category'] ?? ''));
        $rack = trim((string)($filters['rack'] ?? $filters['location_rack'] ?? ''));
        $source = trim((string)($filters['book_source'] ?? (($filters['source'] ?? '') !== 'library_books' ? ($filters['source'] ?? '') : '')));
        $stock_status = trim((string)($filters['stock_status'] ?? 'all'));
        $sort_by = trim((string)($filters['sort_by'] ?? ''));

        $page = max(1, (int)($filters['page'] ?? 1));
        $per_page = max(1, (int)($filters['per_page'] ?? 10));

        $where = "WHERE institution_id = ?";
        $params = [$inst_id];
        $types = "i";

        $has_filters = false;

        if ($category !== '') {
            $where .= " AND category = ?";
            $params[] = $category;
            $types .= "s";
            $has_filters = true;
        }

        if ($rack !== '') {
            $where .= " AND location_rack = ?";
            $params[] = $rack;
            $types .= "s";
            $has_filters = true;
        }

        if ($source !== '') {
            $where .= " AND book_source = ?";
            $params[] = $source;
            $types .= "s";
            $has_filters = true;
        }

        // Whitelist stock status filter
        if ($stock_status === 'available') {
            $where .= " AND available_qty > 0";
            $has_filters = true;
        } elseif ($stock_status === 'low_stock') {
            $where .= " AND available_qty <= COALESCE(NULLIF(low_stock_threshold, 0), 2) AND available_qty > 0";
            $has_filters = true;
        } elseif ($stock_status === 'out_of_stock') {
            $where .= " AND available_qty = 0";
            $has_filters = true;
        }

        if ($search !== '') {
            $where .= " AND (title LIKE ? OR author LIKE ? OR isbn LIKE ? OR publisher LIKE ? OR location_rack LIKE ? OR category LIKE ?)";
            $like = "%$search%";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $types .= "ssssss";
            $has_filters = true;
        }

        // Count total matching records
        $stmt_cnt = $conn->prepare("SELECT COUNT(*) as total FROM library_books $where");
        if (!$stmt_cnt) {
            return [
                'books'               => [],
                'total_records'       => 0,
                'total_pages'         => 1,
                'current_page'        => 1,
                'per_page'            => $per_page,
                'has_filters_applied' => $has_filters
            ];
        }
        $stmt_cnt->bind_param($types, ...$params);
        $stmt_cnt->execute();
        $total_records = (int)($stmt_cnt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt_cnt->close();

        // Calculate pages and clamp page to avoid empty rendering
        $total_pages = max(1, (int)ceil($total_records / $per_page));
        $page = min($page, $total_pages);
        $offset = ($page - 1) * $per_page;

        // Whitelisted sorting map
        $sortMap = [
            'title_asc'          => 'title ASC, id DESC',
            'title_desc'         => 'title DESC, id DESC',
            'newest'             => 'id DESC',
            'oldest'             => 'id ASC',
            'isbn_asc'           => 'isbn ASC, id DESC',
            'rack_asc'           => 'location_rack ASC, id DESC',
            'available_qty_asc'  => 'available_qty ASC, id DESC',
            'available_qty_desc' => 'available_qty DESC, id DESC',
        ];
        $orderBy = $sortMap[$sort_by] ?? 'id DESC';

        $sql = "SELECT * FROM library_books $where ORDER BY $orderBy LIMIT ? OFFSET ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [
                'books'               => [],
                'total_records'       => $total_records,
                'total_pages'         => $total_pages,
                'current_page'        => $page,
                'per_page'            => $per_page,
                'has_filters_applied' => $has_filters
            ];
        }
        $types .= "ii";
        $params[] = $per_page;
        $params[] = $offset;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $books = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return [
            'books'               => $books,
            'total_records'       => $total_records,
            'total_pages'         => $total_pages,
            'current_page'        => $page,
            'per_page'            => $per_page,
            'has_filters_applied' => $has_filters
        ];
    }

    /**
     * Get books list for CSV/PDF exports with optional safety limit and offset
     */
    public static function getBooksForExport(mysqli $conn, int $inst_id, array $filters = [], int $limit = 0, int $offset = 0): array {
        $search = trim((string)($filters['search'] ?? ''));
        $category = trim((string)($filters['category'] ?? ''));
        $rack = trim((string)($filters['rack'] ?? $filters['location_rack'] ?? ''));
        $source = trim((string)($filters['book_source'] ?? (($filters['source'] ?? '') !== 'library_books' ? ($filters['source'] ?? '') : '')));
        $stock_status = trim((string)($filters['stock_status'] ?? 'all'));
        $sort_by = trim((string)($filters['sort_by'] ?? ''));

        $where = "WHERE institution_id = ?";
        $params = [$inst_id];
        $types = "i";

        if ($category !== '') {
            $where .= " AND category = ?";
            $params[] = $category;
            $types .= "s";
        }

        if ($rack !== '') {
            $where .= " AND location_rack = ?";
            $params[] = $rack;
            $types .= "s";
        }

        if ($source !== '') {
            $where .= " AND book_source = ?";
            $params[] = $source;
            $types .= "s";
        }

        if ($stock_status === 'available') {
            $where .= " AND available_qty > 0";
        } elseif ($stock_status === 'low_stock') {
            $where .= " AND available_qty <= COALESCE(NULLIF(low_stock_threshold, 0), 2) AND available_qty > 0";
        } elseif ($stock_status === 'out_of_stock') {
            $where .= " AND available_qty = 0";
        }

        if ($search !== '') {
            $where .= " AND (title LIKE ? OR author LIKE ? OR isbn LIKE ? OR publisher LIKE ? OR location_rack LIKE ? OR category LIKE ?)";
            $like = "%$search%";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $types .= "ssssss";
        }

        $sortMap = [
            'title_asc'          => 'title ASC, id DESC',
            'title_desc'         => 'title DESC, id DESC',
            'newest'             => 'id DESC',
            'oldest'             => 'id ASC',
            'isbn_asc'           => 'isbn ASC, id DESC',
            'rack_asc'           => 'location_rack ASC, id DESC',
            'available_qty_asc'  => 'available_qty ASC, id DESC',
            'available_qty_desc' => 'available_qty DESC, id DESC',
        ];
        $orderBy = $sortMap[$sort_by] ?? 'id DESC';

        $sql = "SELECT * FROM library_books $where ORDER BY $orderBy";
        if ($limit > 0) {
            $sql .= " LIMIT ? OFFSET ?";
            $types .= "ii";
            $params[] = $limit;
            $params[] = max(0, $offset);
        }

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $books = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $books;
    }

    /**
     * Get distinct book categories
     */
    public static function getCategories(mysqli $conn, int $inst_id): array {
        $stmt = $conn->prepare("SELECT DISTINCT category FROM library_books WHERE institution_id = ? AND category IS NOT NULL AND category != '' ORDER BY category ASC");
        if (!$stmt) return [];
        $stmt->bind_param("i", $inst_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return array_column($res, 'category');
    }

    /**
     * Get distinct book rack/shelf locations
     */
    public static function getRacks(mysqli $conn, int $inst_id): array {
        $stmt = $conn->prepare("SELECT DISTINCT location_rack FROM library_books WHERE institution_id = ? AND location_rack IS NOT NULL AND location_rack != '' ORDER BY location_rack ASC");
        if (!$stmt) return [];
        $stmt->bind_param("i", $inst_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return array_column($res, 'location_rack');
    }

    /**
     * Get a single book record by ID with tenant isolation
     */
    public static function getBookById(mysqli $conn, int $inst_id, int $book_id): ?array {
        if ($book_id <= 0) return null;
        $stmt = $conn->prepare("SELECT * FROM library_books WHERE id = ? AND institution_id = ? LIMIT 1");
        if (!$stmt) return null;
        $stmt->bind_param("ii", $book_id, $inst_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $res ?: null;
    }

    /**
     * Fast Barcode / ISBN Scan Resolution for Books
     */
    public static function getSources(mysqli $conn, int $inst_id): array {
        $stmt = $conn->prepare("SELECT DISTINCT book_source FROM library_books WHERE institution_id = ? AND book_source IS NOT NULL AND book_source != '' ORDER BY book_source ASC");
        if (!$stmt) return [];
        $stmt->bind_param("i", $inst_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return array_column($res, 'book_source');
    }

    /**
     * Add new book to inventory
     */
    public static function addBook(mysqli $conn, int $inst_id, array $post, string $admin_email): array {
        $title = trim($post['title'] ?? '');
        $author = trim($post['author'] ?? '');
        $isbn = trim($post['isbn'] ?? '');
        $publisher = trim($post['publisher'] ?? '');
        $publish_year = trim($post['publish_year'] ?? '');
        $category = trim($post['category'] ?? '');
        $location_rack = trim($post['location_rack'] ?? '');
        $quantity = max(1, intval($post['total_qty'] ?? $post['quantity'] ?? 1));
        $low_stock_threshold = max(1, intval($post['low_stock_threshold'] ?? 2));
        $price = max(0, (float)($post['price'] ?? 0));
        $book_source = trim($post['book_source'] ?? '');
        $source_detail = trim($post['source_detail'] ?? '');

        if (empty($title) || empty($author)) {
            return ['success' => false, 'message' => 'Title and Author are required fields.'];
        }
        if (self::isbnExists($conn, $inst_id, $isbn)) {
            return ['success' => false, 'message' => 'A book with this ISBN already exists in this institution. Adjust its stock instead of creating a duplicate title.'];
        }

        $stmt = $conn->prepare("INSERT INTO library_books (institution_id, title, author, isbn, publisher, publish_year, category, location_rack, total_qty, available_qty, low_stock_threshold, price, book_source, source_detail) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) return ['success' => false, 'message' => 'Database error.'];
        $stmt->bind_param("isssssssiiidss", $inst_id, $title, $author, $isbn, $publisher, $publish_year, $category, $location_rack, $quantity, $quantity, $low_stock_threshold, $price, $book_source, $source_detail);
        $res = $stmt->execute();
        $newBookId = (int)$conn->insert_id;
        $stmt->close();

        if ($res && $newBookId > 0) {
            self::logStockAdjustment($conn, $inst_id, $newBookId, 'initial', $quantity, 0, $quantity, 0, $quantity, 'Initial catalog stock', $admin_email);
            if (function_exists('logAdminAction')) {
                logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_BOOK_ADD', "Added new book \"$title\" (ID: $newBookId) with initial stock of $quantity");
            }
        }

        return ['success' => $res, 'book_id' => $newBookId, 'message' => $res ? 'Book added to catalog successfully.' : 'Failed to add book.'];
    }

    /**
     * Edit existing book in inventory
     */
    public static function editBook(mysqli $conn, int $inst_id, array $post, string $admin_email): array {
        $id = intval($post['id'] ?? 0);
        $title = trim($post['title'] ?? '');
        $author = trim($post['author'] ?? '');
        $isbn = trim($post['isbn'] ?? '');
        $publisher = trim($post['publisher'] ?? '');
        $publish_year = trim($post['publish_year'] ?? '');
        $category = trim($post['category'] ?? '');
        $total_qty = max(1, intval($post['total_qty'] ?? 1));
        $low_stock_threshold = max(1, intval($post['low_stock_threshold'] ?? 2));
        $location_rack = trim($post['location_rack'] ?? '');
        $price = max(0, (float)($post['price'] ?? 0));
        $book_source = trim($post['book_source'] ?? '');
        $source_detail = trim($post['source_detail'] ?? '');

        if ($id <= 0 || empty($title) || empty($author)) {
            return ['success' => false, 'message' => 'Invalid book details provided.'];
        }
        if (self::isbnExists($conn, $inst_id, $isbn, $id)) {
            return ['success' => false, 'message' => 'Another book with this ISBN already exists in this institution.'];
        }

        $curr = $conn->prepare("SELECT b.total_qty, b.available_qty,
            (SELECT COUNT(*) FROM library_transactions t
             WHERE t.institution_id = b.institution_id AND t.book_id = b.id
               AND t.status IN ('issued', 'overdue')) AS active_loans
            FROM library_books b WHERE b.id = ? AND b.institution_id = ?");
        $curr->bind_param("ii", $id, $inst_id);
        $curr->execute();
        $row = $curr->get_result()->fetch_assoc();
        $curr->close();

        if (!$row) return ['success' => false, 'message' => 'Book not found.'];

        $borrowed = (int)($row['active_loans'] ?? 0);
        if ($total_qty < $borrowed) {
            return ['success' => false, 'message' => "Total quantity cannot be less than currently borrowed books ($borrowed)."];
        }

        $new_available = $total_qty - $borrowed;

        $stmt = $conn->prepare("UPDATE library_books SET title = ?, author = ?, isbn = ?, publisher = ?, publish_year = ?, category = ?, location_rack = ?, total_qty = ?, available_qty = ?, low_stock_threshold = ?, price = ?, book_source = ?, source_detail = ? WHERE id = ? AND institution_id = ?");
        if (!$stmt) return ['success' => false, 'message' => 'Database error.'];
        $stmt->bind_param("sssssssiidssiii", $title, $author, $isbn, $publisher, $publish_year, $category, $location_rack, $total_qty, $new_available, $low_stock_threshold, $price, $book_source, $source_detail, $id, $inst_id);
        $res = $stmt->execute();
        $stmt->close();

        if ($res && ((int)$row['total_qty'] !== $total_qty || (int)$row['available_qty'] !== $new_available)) {
            $delta = $total_qty - (int)$row['total_qty'];
            self::logStockAdjustment($conn, $inst_id, $id, 'manual_edit', $delta, (int)$row['total_qty'], $total_qty, (int)$row['available_qty'], $new_available, 'Manual inventory details update', $admin_email);
        }

        return ['success' => $res, 'message' => $res ? 'Book details updated successfully.' : 'Failed to update book.'];
    }

    /**
     * Delete book from inventory (Strict data-integrity rule: 0 transaction history and 0 reservations)
     */
    public static function deleteBook(mysqli $conn, int $inst_id, int $book_id, string $admin_email): array {
        if ($book_id <= 0) {
            return ['success' => false, 'message' => 'Invalid book ID.'];
        }

        // 1. Guard against any historical transaction (ANY status: issued, returned, lost, overdue)
        $txStmt = $conn->prepare("SELECT COUNT(*) as tx_count FROM library_transactions WHERE book_id = ? AND institution_id = ?");
        $txStmt->bind_param("ii", $book_id, $inst_id);
        $txStmt->execute();
        $txCount = (int)($txStmt->get_result()->fetch_assoc()['tx_count'] ?? 0);
        $txStmt->close();

        if ($txCount > 0) {
            return [
                'success' => false,
                'message' => 'Cannot delete book: Historical lending transactions exist. Books with transaction records cannot be deleted to preserve audit and fine traceability.'
            ];
        }

        // 2. Guard against any reservation history (ANY status: waiting, notified, fulfilled, cancelled)
        $resStmt = $conn->prepare("SELECT COUNT(*) as res_count FROM library_reservations WHERE book_id = ? AND institution_id = ?");
        $resStmt->bind_param("ii", $book_id, $inst_id);
        $resStmt->execute();
        $resCount = (int)($resStmt->get_result()->fetch_assoc()['res_count'] ?? 0);
        $resStmt->close();

        if ($resCount > 0) {
            return [
                'success' => false,
                'message' => 'Cannot delete book: Reservation records exist for this book.'
            ];
        }

        // Fetch title for audit trail and verify tenant ownership
        $bStmt = $conn->prepare("SELECT title FROM library_books WHERE id = ? AND institution_id = ?");
        $bStmt->bind_param("ii", $book_id, $inst_id);
        $bStmt->execute();
        $bRow = $bStmt->get_result()->fetch_assoc();
        $bStmt->close();

        if (!$bRow) {
            return ['success' => false, 'message' => 'Book not found in this institution.'];
        }
        $bTitle = $bRow['title'] ?? "ID $book_id";

        $stmt = $conn->prepare("DELETE FROM library_books WHERE id = ? AND institution_id = ?");
        if (!$stmt) return ['success' => false, 'message' => 'Database error.'];
        $stmt->bind_param("ii", $book_id, $inst_id);
        $res = $stmt->execute();
        $deleted = ($res && $stmt->affected_rows > 0);
        $stmt->close();

        if ($deleted && function_exists('logAdminAction')) {
            logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_BOOK_DELETE', "Deleted book record \"$bTitle\" (ID: $book_id) with 0 transaction history");
        }

        return ['success' => $deleted, 'message' => $deleted ? 'Book deleted successfully.' : 'Failed to delete book.'];
    }

    /**
     * Reserve a library book for a student
     */
    public static function reserveBookForStudent(mysqli $conn, int $student_id, int $inst_id, int $book_id): array {
        if ($book_id <= 0) {
            return ['success' => false, 'message' => 'Invalid book selection.'];
        }

        $studentStmt = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ? AND status = 'active'");
        if (!$studentStmt) return ['success' => false, 'message' => 'Database error.'];
        $studentStmt->bind_param('ii', $student_id, $inst_id);
        $studentStmt->execute();
        $studentExists = (bool)$studentStmt->get_result()->fetch_assoc();
        $studentStmt->close();
        if (!$studentExists) {
            return ['success' => false, 'message' => 'Student not found.'];
        }

        $b_stmt = $conn->prepare("SELECT id, title, available_qty FROM library_books WHERE id = ? AND institution_id = ?");
        if (!$b_stmt) return ['success' => false, 'message' => 'Database error.'];
        $b_stmt->bind_param("ii", $book_id, $inst_id);
        $b_stmt->execute();
        $book = $b_stmt->get_result()->fetch_assoc();
        $b_stmt->close();

        if (!$book) {
            return ['success' => false, 'message' => 'Book not found.'];
        }
        if ((int)$book['available_qty'] > 0) {
            return ['success' => false, 'message' => 'This book is currently available. Please visit library reception to borrow it.'];
        }

        $loanStmt = $conn->prepare("SELECT id FROM library_transactions WHERE institution_id = ? AND book_id = ? AND borrower_type = 'student' AND student_id = ? AND status IN ('issued', 'overdue') LIMIT 1");
        $loanStmt->bind_param('iii', $inst_id, $book_id, $student_id);
        $loanStmt->execute();
        $alreadyBorrowed = (bool)$loanStmt->get_result()->fetch_row();
        $loanStmt->close();
        if ($alreadyBorrowed) {
            return ['success' => false, 'message' => 'You already have an active borrowed copy of this book.'];
        }

        $chk = $conn->prepare("SELECT COUNT(*) as active FROM library_reservations WHERE student_id = ? AND book_id = ? AND institution_id = ? AND status IN ('waiting', 'notifying', 'notified')");
        if ($chk) {
            $chk->bind_param("iii", $student_id, $book_id, $inst_id);
            $chk->execute();
            $already = (int)($chk->get_result()->fetch_assoc()['active'] ?? 0);
            $chk->close();
            if ($already > 0) {
                return ['success' => false, 'message' => 'You already have an active request or borrowed copy for this book.'];
            }
        }

        $reserve = $conn->prepare("INSERT INTO library_reservations (institution_id, book_id, borrower_type, student_id, status) VALUES (?, ?, 'student', ?, 'waiting')");
        if (!$reserve) return ['success' => false, 'message' => 'Database error.'];
        $reserve->bind_param('iii', $inst_id, $book_id, $student_id);
        $saved = $reserve->execute();
        $reserve->close();

        return ['success' => $saved, 'message' => $saved ? 'Book reservation request received. Please visit library reception to collect.' : 'Could not save your reservation request.'];
    }

    /**
     * Get student library portal overview (KPI metrics, book catalog, borrowing history)
     */
    public static function getStudentLibraryOverview(mysqli $conn, int $student_id, int $inst_id, array $filters): array {
        $search = $filters['search'] ?? '';
        $category = $filters['category'] ?? '';

        // 1. Fetch KPI metrics
        $kpi_stmt = $conn->prepare("
            SELECT
                COUNT(*) as total_borrowed,
                SUM(CASE WHEN status IN ('issued', 'overdue') THEN 1 ELSE 0 END) as active_borrowed,
                SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) as returned_books,
                SUM(CASE WHEN status IN ('issued', 'overdue') AND due_date < CURDATE() THEN 1 ELSE 0 END) as overdue_books
            FROM library_transactions
            WHERE student_id = ? AND institution_id = ?
        ");
        $kpis = ['total_borrowed' => 0, 'active_borrowed' => 0, 'returned_books' => 0, 'overdue_books' => 0, 'total_fines' => 0];
        if ($kpi_stmt) {
            $kpi_stmt->bind_param("ii", $student_id, $inst_id);
            $kpi_stmt->execute();
            $kpi_res = $kpi_stmt->get_result()->fetch_assoc();
            $kpi_stmt->close();
            if ($kpi_res) {
                $kpis = [
                    'total_borrowed'  => (int)($kpi_res['total_borrowed'] ?? 0),
                    'active_borrowed' => (int)($kpi_res['active_borrowed'] ?? 0),
                    'returned_books'  => (int)($kpi_res['returned_books'] ?? 0),
                    'overdue_books'   => (int)($kpi_res['overdue_books'] ?? 0),
                    'total_fines'     => self::getOutstandingLibraryCharges($conn, $inst_id, 'student', $student_id)
                ];
            }
        }

        // 2. Fetch Catalog with filters
        $catalogData = self::getBooksList($conn, $inst_id, [
            'search'   => $search,
            'category' => $category,
            'page'     => 1,
            'per_page' => 100
        ]);
        $categories = self::getCategories($conn, $inst_id);

        // 3. Fetch Borrowing History
        $hist_stmt = $conn->prepare("
            SELECT t.*, b.title, b.author, b.isbn, b.category
            FROM library_transactions t
            JOIN library_books b ON t.book_id = b.id AND b.institution_id = t.institution_id
            WHERE t.student_id = ? AND t.institution_id = ?
            ORDER BY t.id DESC LIMIT 50
        ");
        $history = [];
        if ($hist_stmt) {
            $hist_stmt->bind_param("ii", $student_id, $inst_id);
            $hist_stmt->execute();
            $history = $hist_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $hist_stmt->close();
        }

        $active_reservations = [];
        $reservation_stmt = $conn->prepare("
            SELECT book_id
            FROM library_reservations
            WHERE student_id = ? AND institution_id = ?
              AND (status IN ('waiting', 'notifying') OR (status = 'notified' AND (expires_at IS NULL OR expires_at > NOW())))
        ");
        if ($reservation_stmt) {
            $reservation_stmt->bind_param("ii", $student_id, $inst_id);
            $reservation_stmt->execute();
            $reservation_result = $reservation_stmt->get_result();
            while ($row = $reservation_result->fetch_assoc()) {
                $active_reservations[] = (int)$row['book_id'];
            }
            $reservation_stmt->close();
        }

        return [
            'total_borrowed'      => $kpis['total_borrowed'],
            'currently_held'      => $kpis['active_borrowed'],
            'total_fines'         => $kpis['total_fines'],
            'kpis'                => $kpis,
            'books'               => $catalogData['books'] ?? [],
            'catalog'             => $catalogData['books'] ?? [],
            'categories'          => $categories,
            'history'             => $history,
            'active_reservations' => $active_reservations,
            'search'              => $search,
            'category_filter'     => $category
        ];
    }

    /**
     * Get staff library portal overview (KPI metrics, book catalog, staff borrowing history)
     */
    public static function getStaffLibraryOverview(mysqli $conn, int $user_id, int $inst_id, array $filters): array {
        $search = $filters['search'] ?? '';
        $category = $filters['category'] ?? '';

        // 1. Fetch KPI metrics for staff
        $kpi_stmt = $conn->prepare("
            SELECT
                COUNT(*) as total_borrowed,
                SUM(CASE WHEN status IN ('issued', 'overdue') THEN 1 ELSE 0 END) as currently_held
            FROM library_transactions
            WHERE staff_id = ? AND institution_id = ?
        ");
        $total_borrowed = 0;
        $currently_held = 0;
        $total_fines = 0.00;
        if ($kpi_stmt) {
            $kpi_stmt->bind_param("ii", $user_id, $inst_id);
            $kpi_stmt->execute();
            $kpi_res = $kpi_stmt->get_result()->fetch_assoc();
            $kpi_stmt->close();
            if ($kpi_res) {
                $total_borrowed = (int)($kpi_res['total_borrowed'] ?? 0);
                $currently_held = (int)($kpi_res['currently_held'] ?? 0);
                $total_fines = self::getOutstandingLibraryCharges($conn, $inst_id, 'staff', $user_id);
            }
        }

        // 2. Fetch Catalog with filters
        $catalogData = self::getBooksList($conn, $inst_id, [
            'search'   => $search,
            'category' => $category,
            'page'     => 1,
            'per_page' => 100
        ]);
        $categories = self::getCategories($conn, $inst_id);

        // 3. Fetch Staff Borrowing History
        $hist_stmt = $conn->prepare("
            SELECT t.*, b.title, b.author, b.isbn, b.category, b.location_rack
            FROM library_transactions t
            JOIN library_books b ON t.book_id = b.id AND b.institution_id = t.institution_id
            WHERE t.staff_id = ? AND t.institution_id = ?
            ORDER BY t.id DESC LIMIT 50
        ");
        $history = [];
        if ($hist_stmt) {
            $hist_stmt->bind_param("ii", $user_id, $inst_id);
            $hist_stmt->execute();
            $history = $hist_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $hist_stmt->close();
        }

        return [
            'total_borrowed'  => $total_borrowed,
            'currently_held'  => $currently_held,
            'total_fines'     => $total_fines,
            'books'           => $catalogData['books'],
            'categories'      => $categories,
            'history'         => $history,
            'search'          => $search,
            'category_filter' => $category
        ];
    }

    /**
     * Process and dispatch automated overdue & due-tomorrow library reminder emails (Cron Worker)
     */
    public static function processOverdueReminders(mysqli $conn): int {
        require_once(__DIR__ . '/email_service.php');

        $today = date('Y-m-d');
        $tomorrow = date('Y-m-d', strtotime('+1 day'));

        $stmt = $conn->prepare("
            SELECT t.*, b.title, i.institution_name
            FROM library_transactions t
            JOIN library_books b ON t.book_id = b.id AND b.institution_id = t.institution_id
            JOIN institutions i ON t.institution_id = i.id
            WHERE t.status IN ('issued', 'overdue')
              AND (DATE(t.last_reminder_sent) != ? OR t.last_reminder_sent IS NULL)
        ");
        if (!$stmt) return 0;
        $stmt->bind_param("s", $today);
        $stmt->execute();
        $res = $stmt->get_result();
        $sent_count = 0;

        while ($tx = $res->fetch_assoc()) {
            $due_date = $tx['due_date'];
            $is_due_tomorrow = ($due_date === $tomorrow);
            $is_overdue = ($due_date < $today);

            if (!$is_due_tomorrow && !$is_overdue) {
                continue;
            }

            $recipient_email = '';
            $recipient_name = '';
            $tx_inst_id = (int)($tx['institution_id'] ?? 0);

            if ($tx['borrower_type'] === 'student' && !empty($tx['student_id'])) {
                $sq = $conn->prepare("SELECT name, email FROM students WHERE id = ? AND institution_id = ? LIMIT 1");
                if ($sq) {
                    $stu_id = (int)$tx['student_id'];
                    $sq->bind_param("ii", $stu_id, $tx_inst_id);
                    $sq->execute();
                    $s = $sq->get_result()->fetch_assoc();
                    $sq->close();
                    if ($s) {
                        $recipient_email = $s['email'];
                        $recipient_name = $s['name'];
                    }
                }
            } else if ($tx['borrower_type'] === 'staff' && !empty($tx['staff_id'])) {
                $uq = $conn->prepare("SELECT name, email FROM users WHERE id = ? AND institution_id = ? LIMIT 1");
                if ($uq) {
                    $stf_id = (int)$tx['staff_id'];
                    $uq->bind_param("ii", $stf_id, $tx_inst_id);
                    $uq->execute();
                    $u = $uq->get_result()->fetch_assoc();
                    $uq->close();
                    if ($u) {
                        $recipient_email = $u['email'];
                        $recipient_name = $u['name'];
                    }
                }
            }

            if (empty($recipient_email)) continue;

            $inst_name = $tx['institution_name'] ?: 'ScholarAims Library';
            $book_title = $tx['title'];
            $formatted_due = date('l, F j, Y', strtotime($due_date));

            $templateKey = $is_overdue ? 'library_book_overdue' : 'library_book_due_tomorrow';
            $delivery = EmailService::sendTemplateResult($tx_inst_id, $recipient_email, $templateKey, [
                'institution_name' => $inst_name,
                'patron_name' => $recipient_name,
                'book_title' => $book_title,
                'due_date' => $formatted_due,
                'library_url' => EmailService::getAppBaseUrl('student_management/student_library.php'),
            ], 'LIBRARY', 'normal', [
                'business_type' => 'library_transaction',
                'business_id' => (string)$tx['id'],
                'recipient_owner_type' => $tx['borrower_type'] === 'student' ? 'student' : 'user',
                'recipient_owner_id' => (int)($tx['borrower_type'] === 'student' ? $tx['student_id'] : $tx['staff_id']),
            ]);
            if (!empty($delivery['accepted'])) {
                $sent_count++;
            }
        }
        $stmt->close();

        return $sent_count;
    }

    /**
     * Fetch complete library analytics dashboard dataset (KPIs, charts, overdue alerts, recent transactions)
     */
    public static function getAnalyticsDashboardData(mysqli $conn, int $inst_id, int $tx_per_page = 50, int $tx_page = 1): array {
        $today = date('Y-m-d');

        // 1. Bounded operational KPIs. Inventory, circulation and reservations stay
        // institution-scoped and are aggregated in the database rather than in PHP.
        $kpis = [
            'total_titles'  => 0,
            'total_books'   => 0,
            'available_books' => 0,
            'low_stock_titles' => 0,
            'active_loans'  => 0,
            'overdue_count' => 0,
            'active_reservations' => 0,
            'issued_today'  => 0,
            'returned_today' => 0,
            'due_today'     => 0,
            'lost_count'    => 0,
            'total_fines'   => 0.00
        ];

        $inventoryStmt = $conn->prepare("
            SELECT COUNT(*) AS total_titles,
                   COALESCE(SUM(total_qty), 0) AS total_books,
                   COALESCE(SUM(available_qty), 0) AS available_books,
                   COALESCE(SUM(CASE WHEN available_qty <= COALESCE(NULLIF(low_stock_threshold, 0), 2) THEN 1 ELSE 0 END), 0) AS low_stock_titles
            FROM library_books
            WHERE institution_id = ?
        ");
        if ($inventoryStmt) {
            $inventoryStmt->bind_param('i', $inst_id);
            $inventoryStmt->execute();
            $inventory = $inventoryStmt->get_result()->fetch_assoc() ?: [];
            $inventoryStmt->close();
            foreach (['total_titles', 'total_books', 'available_books', 'low_stock_titles'] as $key) {
                $kpis[$key] = (int)($inventory[$key] ?? 0);
            }
        }

        $circulationStmt = $conn->prepare("
            SELECT COALESCE(SUM(CASE WHEN status IN ('issued', 'overdue') THEN 1 ELSE 0 END), 0) AS active_loans,
                   COALESCE(SUM(CASE WHEN status IN ('issued', 'overdue') AND due_date < CURRENT_DATE() THEN 1 ELSE 0 END), 0) AS overdue_count,
                   COALESCE(SUM(CASE WHEN issue_date = CURRENT_DATE() THEN 1 ELSE 0 END), 0) AS issued_today,
                   COALESCE(SUM(CASE WHEN return_date = CURRENT_DATE() THEN 1 ELSE 0 END), 0) AS returned_today,
                   COALESCE(SUM(CASE WHEN status IN ('issued', 'overdue') AND due_date = CURRENT_DATE() THEN 1 ELSE 0 END), 0) AS due_today,
                   COALESCE(SUM(CASE WHEN status = 'lost' THEN 1 ELSE 0 END), 0) AS lost_count
            FROM library_transactions
            WHERE institution_id = ?
        ");
        if ($circulationStmt) {
            $circulationStmt->bind_param('i', $inst_id);
            $circulationStmt->execute();
            $circulation = $circulationStmt->get_result()->fetch_assoc() ?: [];
            $circulationStmt->close();
            foreach (['active_loans', 'overdue_count', 'issued_today', 'returned_today', 'due_today', 'lost_count'] as $key) {
                $kpis[$key] = (int)($circulation[$key] ?? 0);
            }
        }

        $reservationStmt = $conn->prepare("SELECT COUNT(*) AS active_reservations FROM library_reservations WHERE institution_id = ? AND status IN ('waiting', 'notifying', 'notified')");
        if ($reservationStmt) {
            $reservationStmt->bind_param('i', $inst_id);
            $reservationStmt->execute();
            $kpis['active_reservations'] = (int)(($reservationStmt->get_result()->fetch_assoc()['active_reservations'] ?? 0));
            $reservationStmt->close();
        }
        $kpis['total_fines'] = self::getOutstandingLibraryCharges($conn, $inst_id);

        // Seven-day issue/return trend. Missing days are filled so the view never
        // needs to load the full transaction set or infer dates client-side.
        $trend = [];
        for ($offset = 6; $offset >= 0; $offset--) {
            $day = date('Y-m-d', strtotime("-{$offset} days"));
            $trend[$day] = ['date' => $day, 'issued' => 0, 'returned' => 0];
        }
        $trendStmt = $conn->prepare("
            SELECT activity_date,
                   SUM(issued_count) AS issued_count,
                   SUM(returned_count) AS returned_count
            FROM (
                SELECT issue_date AS activity_date, COUNT(*) AS issued_count, 0 AS returned_count
                FROM library_transactions
                WHERE institution_id = ? AND issue_date >= DATE_SUB(CURRENT_DATE(), INTERVAL 6 DAY)
                GROUP BY issue_date
                UNION ALL
                SELECT return_date AS activity_date, 0 AS issued_count, COUNT(*) AS returned_count
                FROM library_transactions
                WHERE institution_id = ? AND return_date >= DATE_SUB(CURRENT_DATE(), INTERVAL 6 DAY)
                GROUP BY return_date
            ) activity
            GROUP BY activity_date
            ORDER BY activity_date
        ");
        if ($trendStmt) {
            $trendStmt->bind_param('ii', $inst_id, $inst_id);
            $trendStmt->execute();
            foreach ($trendStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $day = (string)($row['activity_date'] ?? '');
                if (isset($trend[$day])) {
                    $trend[$day]['issued'] = (int)$row['issued_count'];
                    $trend[$day]['returned'] = (int)$row['returned_count'];
                }
            }
            $trendStmt->close();
        }

        // 2. Top Borrowed Books (Top 5)
        $top_stmt = $conn->prepare("
            SELECT b.title, COUNT(t.id) as borrows
            FROM library_transactions t
            JOIN library_books b ON t.book_id = b.id AND b.institution_id = t.institution_id
            WHERE t.institution_id = ?
            GROUP BY t.book_id, b.title
            ORDER BY borrows DESC
            LIMIT 5
        ");
        $top_books = [];
        if ($top_stmt) {
            $top_stmt->bind_param("i", $inst_id);
            $top_stmt->execute();
            $top_res = $top_stmt->get_result();
            while ($row = $top_res->fetch_assoc()) {
                $top_books[] = $row;
            }
            $top_stmt->close();
        }

        // 3. Category Distribution
        $cat_stmt = $conn->prepare("
            SELECT category, COUNT(*) as book_count, COALESCE(SUM(total_qty), 0) as total_copies
            FROM library_books
            WHERE institution_id = ?
            GROUP BY category
            ORDER BY total_copies DESC
            LIMIT 6
        ");
        $categories_dist = [];
        if ($cat_stmt) {
            $cat_stmt->bind_param("i", $inst_id);
            $cat_stmt->execute();
            $cat_res = $cat_stmt->get_result();
            while ($row = $cat_res->fetch_assoc()) {
                $categories_dist[] = $row;
            }
            $cat_stmt->close();
        }

        // 4. Overdue Books List
        $overdue_stmt = $conn->prepare("
            SELECT t.*, b.title, b.author, b.isbn,
                   CASE
                       WHEN t.borrower_type = 'student' THEN s.name
                       WHEN t.borrower_type = 'staff' THEN u.name
                       ELSE 'Unknown'
                   END as borrower_name
            FROM library_transactions t
            JOIN library_books b ON t.book_id = b.id AND b.institution_id = t.institution_id
            LEFT JOIN students s ON (t.borrower_type = 'student' AND t.student_id = s.id AND s.institution_id = t.institution_id)
            LEFT JOIN users u ON (t.borrower_type = 'staff' AND t.staff_id = u.id AND u.institution_id = t.institution_id)
            WHERE t.institution_id = ? AND t.status IN ('issued', 'overdue') AND t.due_date < ?
            ORDER BY t.due_date ASC
            LIMIT 50
        ");
        $overdue_books = [];
        if ($overdue_stmt) {
            $overdue_stmt->bind_param("is", $inst_id, $today);
            $overdue_stmt->execute();
            $overdue_res = $overdue_stmt->get_result();
            while ($row = $overdue_res->fetch_assoc()) {
                $overdue_books[] = $row;
            }
            $overdue_stmt->close();
        }

        // 5. Recent Transactions (Paginated)
        $txData = self::getTransactionsList($conn, $inst_id, [
            'page'     => $tx_page,
            'per_page' => $tx_per_page
        ]);

        return [
            'kpis'                => $kpis,
            'top_books'           => $top_books,
            'categories_dist'     => $categories_dist,
            'circulation_trend'   => array_values($trend),
            'overdue_books'       => $overdue_books,
            'recent_transactions' => [
                'items'         => $txData['transactions'] ?? [],
                'total_records' => (int)($txData['total_records'] ?? 0),
                'total_pages'   => (int)($txData['total_pages'] ?? 1),
                'current_page'  => (int)$tx_page
            ]
        ];
    }

    /**
     * Fetch complete dataset for Library Analytical Printable PDF Report
     */
    public static function getAnalyticalReportData(mysqli $conn, int $inst_id): array {
        $today = date('Y-m-d');

        // Institution Profile
        $inst_stmt = $conn->prepare("SELECT id, institution_name, logo_path, logo_small_path FROM institutions WHERE id = ? LIMIT 1");
        $institution = [];
        if ($inst_stmt) {
            $inst_stmt->bind_param("i", $inst_id);
            $inst_stmt->execute();
            $institution = $inst_stmt->get_result()->fetch_assoc() ?: [];
            $inst_stmt->close();
        }

        // KPIs
        $kpi_stmt = $conn->prepare("
            SELECT
                (SELECT COALESCE(SUM(total_qty), 0) FROM library_books WHERE institution_id = ?) as total_books,
                (SELECT COUNT(*) FROM library_transactions WHERE institution_id = ? AND status IN ('issued', 'overdue') AND due_date >= ?) as active_loans,
                (SELECT COUNT(*) FROM library_transactions WHERE institution_id = ? AND status IN ('issued', 'overdue') AND due_date < ?) as overdue_books
        ");
        $kpi = ['total_books' => 0, 'active_loans' => 0, 'overdue_books' => 0, 'total_fines' => 0.00];
        if ($kpi_stmt) {
            $kpi_stmt->bind_param("iisis", $inst_id, $inst_id, $today, $inst_id, $today);
            $kpi_stmt->execute();
            $res = $kpi_stmt->get_result()->fetch_assoc();
            $kpi_stmt->close();
            if ($res) {
                $kpi = [
                    'total_books'   => (int)$res['total_books'],
                    'active_loans'  => (int)$res['active_loans'],
                    'overdue_books' => (int)$res['overdue_books'],
                    'total_fines'   => self::getOutstandingLibraryCharges($conn, $inst_id)
                ];
            }
        }

        // Overdue List
        $overdue_stmt = $conn->prepare("
            SELECT t.*, b.title,
                   CASE WHEN t.borrower_type = 'student' THEN s.name WHEN t.borrower_type = 'staff' THEN u.name ELSE 'Unknown' END as borrower_name
            FROM library_transactions t
            JOIN library_books b ON t.book_id = b.id AND b.institution_id = t.institution_id
            LEFT JOIN students s ON (t.borrower_type = 'student' AND t.student_id = s.id AND s.institution_id = t.institution_id)
            LEFT JOIN users u ON (t.borrower_type = 'staff' AND t.staff_id = u.id AND u.institution_id = t.institution_id)
            WHERE t.institution_id = ? AND t.status IN ('issued', 'overdue') AND t.due_date < ?
            ORDER BY t.due_date ASC LIMIT 50
        ");
        $overdue_list = [];
        if ($overdue_stmt) {
            $overdue_stmt->bind_param("is", $inst_id, $today);
            $overdue_stmt->execute();
            $overdue_list = $overdue_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $overdue_stmt->close();
        }

        // Active List
        $active_stmt = $conn->prepare("
            SELECT t.*, b.title,
                   CASE WHEN t.borrower_type = 'student' THEN s.name WHEN t.borrower_type = 'staff' THEN u.name ELSE 'Unknown' END as borrower_name
            FROM library_transactions t
            JOIN library_books b ON t.book_id = b.id AND b.institution_id = t.institution_id
            LEFT JOIN students s ON (t.borrower_type = 'student' AND t.student_id = s.id AND s.institution_id = t.institution_id)
            LEFT JOIN users u ON (t.borrower_type = 'staff' AND t.staff_id = u.id AND u.institution_id = t.institution_id)
            WHERE t.institution_id = ? AND t.status IN ('issued', 'overdue') AND t.due_date >= ?
            ORDER BY t.due_date ASC LIMIT 50
        ");
        $active_list = [];
        if ($active_stmt) {
            $active_stmt->bind_param("is", $inst_id, $today);
            $active_stmt->execute();
            $active_list = $active_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $active_stmt->close();
        }

        // Recent Transactions
        $tx_stmt = $conn->prepare("
            SELECT t.*, b.title,
                   CASE WHEN t.borrower_type = 'student' THEN s.name WHEN t.borrower_type = 'staff' THEN u.name ELSE 'Unknown' END as borrower_name
            FROM library_transactions t
            JOIN library_books b ON t.book_id = b.id AND b.institution_id = t.institution_id
            LEFT JOIN students s ON (t.borrower_type = 'student' AND t.student_id = s.id AND s.institution_id = t.institution_id)
            LEFT JOIN users u ON (t.borrower_type = 'staff' AND t.staff_id = u.id AND u.institution_id = t.institution_id)
            WHERE t.institution_id = ?
            ORDER BY t.id DESC LIMIT 25
        ");
        $recent_tx = [];
        if ($tx_stmt) {
            $tx_stmt->bind_param("i", $inst_id);
            $tx_stmt->execute();
            $recent_tx = $tx_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $tx_stmt->close();
        }

        return [
            'institution'  => $institution,
            'today'        => $today,
            'kpi'          => $kpi,
            'overdue_list' => $overdue_list,
            'active_list'  => $active_list,
            'recent_tx'    => $recent_tx
        ];
    }

    /**
     * Bulk Update Category for Selected Books
     */
    public static function bulkUpdateCategory(mysqli $conn, int $inst_id, array $ids, string $category, string $admin_email): array {
        $ids = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
        $category = trim($category);
        if (empty($ids)) {
            return ['success' => false, 'message' => 'No valid books selected.'];
        }
        if ($category === '') {
            return ['success' => false, 'message' => 'Please provide a valid category name.'];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "UPDATE library_books SET category = ? WHERE institution_id = ? AND id IN ($placeholders)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database error preparing category update.'];
        }

        $types = "si" . str_repeat("i", count($ids));
        $params = array_merge([$category, $inst_id], $ids);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $updated = $stmt->affected_rows;
        $stmt->close();

        if (function_exists('logAdminAction')) {
            logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_BULK_CATEGORY', "Updated category to '$category' for " . count($ids) . " book(s)");
        }

        return [
            'success' => true,
            'message' => "Successfully updated category to '$category' for " . count($ids) . " book(s)."
        ];
    }

    /**
     * Bulk Update Rack/Location for Selected Books
     */
    public static function bulkUpdateRack(mysqli $conn, int $inst_id, array $ids, string $rack, string $admin_email): array {
        $ids = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
        $rack = trim($rack);
        if (empty($ids)) {
            return ['success' => false, 'message' => 'No valid books selected.'];
        }
        if ($rack === '') {
            return ['success' => false, 'message' => 'Please provide a valid rack or shelf location.'];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "UPDATE library_books SET location_rack = ? WHERE institution_id = ? AND id IN ($placeholders)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database error preparing rack update.'];
        }

        $types = "si" . str_repeat("i", count($ids));
        $params = array_merge([$rack, $inst_id], $ids);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $updated = $stmt->affected_rows;
        $stmt->close();

        if (function_exists('logAdminAction')) {
            logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_BULK_RACK', "Updated rack location to '$rack' for " . count($ids) . " book(s)");
        }

        return [
            'success' => true,
            'message' => "Successfully updated shelf rack location to '$rack' for " . count($ids) . " book(s)."
        ];
    }

    /**
     * Sanitize String for Formula Injection Defense (=, +, -, @ triggers)
     */
    public static function sanitizeCsvValue(string $val): string {
        $val = trim($val);
        if ($val !== '' && in_array($val[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            if (!is_numeric($val)) {
                return "'" . $val;
            }
        }
        return $val;
    }

    /**
     * Bulk Stock Adjustment with Mandatory Reason & Audit Trail
     */
    public static function bulkAdjustStock(mysqli $conn, int $inst_id, array $ids, string $mode, int $amount, string $reason, string $admin_email): array {
        $ids = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
        $mode = strtolower(trim($mode));
        $reason = trim($reason);

        if (empty($ids)) {
            return ['success' => false, 'message' => 'No valid books selected.'];
        }
        if (!in_array($mode, ['add', 'deduct', 'set'], true)) {
            return ['success' => false, 'message' => 'Invalid stock adjustment mode selected.'];
        }
        if ($amount < 0 || ($mode !== 'set' && $amount === 0)) {
            return ['success' => false, 'message' => 'Stock adjustment quantity must be greater than zero.'];
        }
        if (strlen($reason) < 3) {
            return ['success' => false, 'message' => 'A mandatory adjustment reason is required (min 3 characters).'];
        }

        $conn->begin_transaction();
        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $selectSql = "SELECT id, title, total_qty, available_qty FROM library_books WHERE institution_id = ? AND id IN ($placeholders) FOR UPDATE";
            $stmtSelect = $conn->prepare($selectSql);
            $types = "i" . str_repeat("i", count($ids));
            $params = array_merge([$inst_id], $ids);
            $stmtSelect->bind_param($types, ...$params);
            $stmtSelect->execute();
            $books = $stmtSelect->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmtSelect->close();

            if (empty($books)) {
                $conn->rollback();
                return ['success' => false, 'message' => 'No matching books found in this institution.', 'updated_count' => 0];
            }

            $stmtUpdate = $conn->prepare("UPDATE library_books SET total_qty = ?, available_qty = ? WHERE id = ? AND institution_id = ?");
            $auditChanges = [];

            foreach ($books as $b) {
                $bookId = (int)$b['id'];
                $currTotal = (int)$b['total_qty'];
                $currAvail = (int)$b['available_qty'];
                $borrowed = max(0, $currTotal - $currAvail);

                if ($mode === 'add') {
                    $newTotal = $currTotal + $amount;
                    $newAvail = $currAvail + $amount;
                } elseif ($mode === 'deduct') {
                    if (($currTotal - $amount) < $borrowed) {
                        $conn->rollback();
                        $maxDeductible = max(0, $currTotal - $borrowed);
                        return [
                            'success' => false,
                            'message' => "Cannot deduct $amount copies from \"{$b['title']}\" because $borrowed copies are currently on loan (maximum deductible is $maxDeductible)."
                        ];
                    }
                    $newTotal = $currTotal - $amount;
                    $newAvail = max(0, $currAvail - $amount);
                } else { // 'set'
                    if ($amount < $borrowed) {
                        $conn->rollback();
                        return [
                            'success' => false,
                            'message' => "Cannot set total stock of \"{$b['title']}\" to $amount because $borrowed copies are currently on loan."
                        ];
                    }
                    $newTotal = $amount;
                    $newAvail = max(0, $newTotal - $borrowed);
                }

                // Invariant verification: total_qty >= available_qty >= 0
                if ($newTotal < $newAvail || $newAvail < 0 || $newTotal < 0) {
                    $conn->rollback();
                    return [
                        'success' => false,
                        'message' => "Invalid stock state computed for \"{$b['title']}\" (Total: $newTotal, Available: $newAvail)."
                    ];
                }

                $auditChanges[] = "Book #$bookId (\"{$b['title']}\"): total {$currTotal}->{$newTotal}, avail {$currAvail}->{$newAvail}";

                $stmtUpdate->bind_param("iiii", $newTotal, $newAvail, $bookId, $inst_id);
                $stmtUpdate->execute();

                self::logStockAdjustment($conn, $inst_id, $bookId, $mode, abs($newTotal - $currTotal), $currTotal, $newTotal, $currAvail, $newAvail, $reason, $admin_email);
            }
            $stmtUpdate->close();

            $conn->commit();

            if (function_exists('logAdminAction')) {
                $changesStr = implode('; ', array_slice($auditChanges, 0, 5));
                if (count($auditChanges) > 5) $changesStr .= " and " . (count($auditChanges) - 5) . " more";
                logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_BULK_STOCK_ADJUST', "Adjusted stock ($mode $amount) for " . count($books) . " book(s) (IDs: " . implode(',', $ids) . "). Reason: $reason | Changes: $changesStr");
            }

            return [
                'success' => true,
                'message' => "Successfully adjusted stock for " . count($books) . " book(s).",
                'updated_count' => count($books)
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'message' => 'Failed to adjust stock: ' . $e->getMessage()];
        }
    }

    /**
     * Safe Bulk Deletion of Books (Strict data-integrity: 0 historical transactions and 0 reservations)
     */
    public static function bulkDeleteBooks(mysqli $conn, int $inst_id, array $ids, string $admin_email): array {
        $ids = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
        if (empty($ids)) {
            return ['success' => false, 'message' => 'No valid books selected for deletion.'];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        // 1. Guard against ANY historical transactions (ANY status: issued, returned, lost, overdue)
        $loanSql = "SELECT DISTINCT b.title FROM library_transactions t JOIN library_books b ON b.id = t.book_id AND b.institution_id = t.institution_id WHERE t.institution_id = ? AND t.book_id IN ($placeholders)";
        $stmtLoan = $conn->prepare($loanSql);
        $types = "i" . str_repeat("i", count($ids));
        $params = array_merge([$inst_id], $ids);
        $stmtLoan->bind_param($types, ...$params);
        $stmtLoan->execute();
        $loanRes = $stmtLoan->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtLoan->close();

        if (!empty($loanRes)) {
            $titles = array_column($loanRes, 'title');
            $sample = implode('", "', array_slice($titles, 0, 3));
            $more = count($titles) > 3 ? " and " . (count($titles) - 3) . " more" : "";
            return [
                'success' => false,
                'message' => "Cannot delete selected books because historical lending transaction(s) exist for: \"$sample\"$more. Books with transaction history cannot be deleted to preserve audit and fine traceability."
            ];
        }

        // 2. Guard against ANY reservations (ANY status: waiting, notified, fulfilled, cancelled)
        $resSql = "SELECT DISTINCT b.title FROM library_reservations r JOIN library_books b ON b.id = r.book_id AND b.institution_id = r.institution_id WHERE r.institution_id = ? AND r.book_id IN ($placeholders)";
        $stmtRes = $conn->prepare($resSql);
        if ($stmtRes) {
            $stmtRes->bind_param($types, ...$params);
            $stmtRes->execute();
            $resvRes = $stmtRes->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmtRes->close();

            if (!empty($resvRes)) {
                $titles = array_column($resvRes, 'title');
                $sample = implode('", "', array_slice($titles, 0, 3));
                $more = count($titles) > 3 ? " and " . (count($titles) - 3) . " more" : "";
                return [
                    'success' => false,
                    'message' => "Cannot delete selected books because reservation record(s) exist for: \"$sample\"$more."
                ];
            }
        }

        // 3. Execute Delete in Transaction
        $conn->begin_transaction();
        try {
            $delSql = "DELETE FROM library_books WHERE institution_id = ? AND id IN ($placeholders)";
            $stmtDel = $conn->prepare($delSql);
            $stmtDel->bind_param($types, ...$params);
            $stmtDel->execute();
            $deleted = $stmtDel->affected_rows;
            $stmtDel->close();

            $conn->commit();

            if (function_exists('logAdminAction')) {
                logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_BULK_DELETE', "Deleted $deleted book catalog record(s) (IDs: " . implode(',', $ids) . ") with 0 transaction/reservation history");
            }

            return [
                'success' => true,
                'message' => "Successfully removed $deleted book(s) from the catalog."
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'message' => 'Failed to delete books: ' . $e->getMessage()];
        }
    }

    /**
     * Two-Step CSV Import: Step 1 Dry-Run Validation
     */
    public static function validateBooksCsv(mysqli $conn, int $inst_id, array $fileInfo): array {
        if (!isset($fileInfo['tmp_name']) || (!is_uploaded_file($fileInfo['tmp_name']) && !file_exists($fileInfo['tmp_name']))) {
            return ['success' => false, 'message' => 'No valid CSV file uploaded.'];
        }

        // 1. File size limit: 5 MB
        $maxBytes = 5 * 1024 * 1024;
        if (($fileInfo['size'] ?? 0) > $maxBytes) {
            return ['success' => false, 'message' => 'File size exceeds maximum allowed limit (5 MB).'];
        }

        // 2. Extension validation
        $ext = strtolower(pathinfo($fileInfo['name'] ?? 'catalog.csv', PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            return ['success' => false, 'message' => 'Invalid file extension. Only .csv files are permitted.'];
        }

        // 3. MIME type validation
        $allowedMimes = [
            'text/csv',
            'text/plain',
            'application/vnd.ms-excel',
            'text/x-csv',
            'application/csv',
            'application/x-csv',
            'text/comma-separated-values',
            'text/x-comma-separated-values',
            'application/octet-stream'
        ];
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = finfo_file($finfo, $fileInfo['tmp_name']);
                finfo_close($finfo);
                if ($mime && !in_array($mime, $allowedMimes, true)) {
                    return ['success' => false, 'message' => "Invalid file MIME type ($mime). Expected text/csv."];
                }
            }
        }

        $handle = fopen($fileInfo['tmp_name'], 'r');
        if (!$handle) {
            return ['success' => false, 'message' => 'Unable to read uploaded CSV file.'];
        }

        // Fetch existing ISBNs for this institution for duplicate check
        $stmtExisting = $conn->prepare("SELECT id, isbn, title, total_qty, available_qty FROM library_books WHERE institution_id = ? AND isbn IS NOT NULL AND isbn != ''");
        $stmtExisting->bind_param("i", $inst_id);
        $stmtExisting->execute();
        $existingRows = $stmtExisting->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtExisting->close();

        $existingCatalogIsbns = [];
        foreach ($existingRows as $er) {
            $cleanIsbn = strtoupper(preg_replace('/[^0-9X]/i', '', $er['isbn']));
            if ($cleanIsbn !== '') {
                $existingCatalogIsbns[$cleanIsbn] = $er;
            }
        }

        // Read header line
        $rawHeader = fgetcsv($handle);
        if (!$rawHeader) {
            fclose($handle);
            return ['success' => false, 'message' => 'The uploaded CSV file is empty.'];
        }

        // Remove UTF-8 BOM if present
        if (isset($rawHeader[0])) {
            $rawHeader[0] = preg_replace('/^\xEF\xBB\xBF/', '', $rawHeader[0]);
        }

        $headerMap = [];
        foreach ($rawHeader as $idx => $h) {
            $cleanH = strtolower(trim(str_replace([' ', '-', '_'], '', $h)));
            $headerMap[$cleanH] = $idx;
        }

        // Required field: title
        $titleIdx = $headerMap['title'] ?? $headerMap['booktitle'] ?? null;
        if ($titleIdx === null) {
            fclose($handle);
            return ['success' => false, 'message' => 'CSV file is missing the required "Title" column header.'];
        }

        $authorIdx    = $headerMap['author'] ?? $headerMap['authors'] ?? null;
        $isbnIdx      = $headerMap['isbn'] ?? $headerMap['isbncode'] ?? $headerMap['code'] ?? null;
        $pubIdx       = $headerMap['publisher'] ?? null;
        $yearIdx      = $headerMap['year'] ?? $headerMap['publishyear'] ?? $headerMap['publishedyear'] ?? null;
        $catIdx       = $headerMap['category'] ?? $headerMap['genre'] ?? null;
        $rackIdx      = $headerMap['rack'] ?? $headerMap['locationrack'] ?? $headerMap['location'] ?? $headerMap['shelf'] ?? null;
        $totalQtyIdx  = $headerMap['totalqty'] ?? $headerMap['qty'] ?? $headerMap['quantity'] ?? $headerMap['total'] ?? null;
        $availQtyIdx  = $headerMap['availableqty'] ?? $headerMap['available'] ?? null;
        $priceIdx     = $headerMap['price'] ?? $headerMap['cost'] ?? null;
        $sourceIdx    = $headerMap['source'] ?? $headerMap['booksource'] ?? null;
        $detailIdx    = $headerMap['sourcedetail'] ?? $headerMap['detail'] ?? null;

        $rows = [];
        $fileIsbns = [];
        $rowNum = 1;
        $validCount = 0;
        $warningCount = 0;
        $errorCount = 0;

        while (($data = fgetcsv($handle)) !== false) {
            $rowNum++;
            if (empty(array_filter($data, fn($v) => trim((string)$v) !== ''))) {
                continue; // Skip entirely blank rows
            }

            $title = self::sanitizeCsvValue(trim((string)($data[$titleIdx] ?? '')));
            $author = $authorIdx !== null ? self::sanitizeCsvValue(trim((string)($data[$authorIdx] ?? ''))) : '';
            $rawIsbn = $isbnIdx !== null ? self::sanitizeCsvValue(trim((string)($data[$isbnIdx] ?? ''))) : '';
            $publisher = $pubIdx !== null ? self::sanitizeCsvValue(trim((string)($data[$pubIdx] ?? ''))) : '';
            $year = $yearIdx !== null ? self::sanitizeCsvValue(trim((string)($data[$yearIdx] ?? ''))) : '';
            $category = $catIdx !== null ? self::sanitizeCsvValue(trim((string)($data[$catIdx] ?? ''))) : '';
            $rack = $rackIdx !== null ? self::sanitizeCsvValue(trim((string)($data[$rackIdx] ?? ''))) : '';
            
            $rawTotalQty = $totalQtyIdx !== null ? trim((string)($data[$totalQtyIdx] ?? '')) : '1';
            $rawAvailQty = $availQtyIdx !== null ? trim((string)($data[$availQtyIdx] ?? '')) : '';
            
            $rawPrice = $priceIdx !== null ? trim((string)($data[$priceIdx] ?? '')) : '0.00';
            $source = $sourceIdx !== null ? self::sanitizeCsvValue(trim((string)($data[$sourceIdx] ?? ''))) : 'purchase';
            $detail = $detailIdx !== null ? self::sanitizeCsvValue(trim((string)($data[$detailIdx] ?? ''))) : '';

            $issues = [];
            $status = 'valid';

            // 1. Title validation
            if ($title === '') {
                $status = 'error';
                $issues[] = 'Title is required';
            } elseif (strlen($title) > 255) {
                $status = 'error';
                $issues[] = 'Title exceeds maximum 255 characters';
            }

            // 2. Quantity validation
            $totalQty = is_numeric($rawTotalQty) ? (int)$rawTotalQty : 1;
            if ($totalQty < 1) {
                $status = 'error';
                $issues[] = 'Total quantity must be at least 1';
            }
            $availQty = ($rawAvailQty !== '' && is_numeric($rawAvailQty)) ? (int)$rawAvailQty : $totalQty;
            if ($availQty < 0) {
                $status = 'error';
                $issues[] = 'Available quantity cannot be negative';
            } elseif ($availQty > $totalQty) {
                $status = 'error';
                $issues[] = 'Available quantity cannot exceed total quantity';
            }

            // 3. Price validation
            $price = is_numeric($rawPrice) ? (float)$rawPrice : 0.00;
            if ($price < 0) {
                $price = 0.00;
            }

            // 4. ISBN normalization & duplicate checks
            $cleanIsbn = strtoupper(preg_replace('/[^0-9X]/i', '', $rawIsbn));
            $isCatalogDuplicate = false;
            $matchedExistingTitle = '';

            if ($cleanIsbn !== '') {
                if (isset($fileIsbns[$cleanIsbn])) {
                    if ($status !== 'error') $status = 'warning';
                    $issues[] = "Duplicate ISBN within file (row {$fileIsbns[$cleanIsbn]})";
                } else {
                    $fileIsbns[$cleanIsbn] = $rowNum;
                }

                if (isset($existingCatalogIsbns[$cleanIsbn])) {
                    $isCatalogDuplicate = true;
                    $matchedExistingTitle = $existingCatalogIsbns[$cleanIsbn]['title'];
                    if ($status !== 'error') $status = 'warning';
                    $issues[] = "Existing ISBN in catalog: \"$matchedExistingTitle\"";
                }
            }

            if ($status === 'valid') $validCount++;
            elseif ($status === 'warning') $warningCount++;
            elseif ($status === 'error') $errorCount++;

            $rows[] = [
                'row_number'           => $rowNum,
                'status'               => $status,
                'issues'               => $issues,
                'title'                => $title,
                'author'               => $author,
                'isbn'                 => $rawIsbn,
                'clean_isbn'           => $cleanIsbn,
                'publisher'            => $publisher,
                'publish_year'         => $year,
                'category'             => $category,
                'location_rack'        => $rack,
                'total_qty'            => $totalQty,
                'available_qty'        => $availQty,
                'price'                => $price,
                'book_source'          => $source !== '' ? strtolower(str_replace(' ', '_', $source)) : 'purchase',
                'source_detail'        => $detail,
                'is_catalog_duplicate' => $isCatalogDuplicate,
                'existing_title'       => $matchedExistingTitle
            ];

            if ($rowNum > 5000) {
                break; // 5000 rows max sanity limit per batch
            }
        }
        fclose($handle);

        return [
            'success' => true,
            'summary' => [
                'total_rows'   => count($rows),
                'valid_rows'   => $validCount,
                'warning_rows' => $warningCount,
                'error_rows'   => $errorCount
            ],
            'rows' => $rows
        ];
    }

    /**
     * Two-Step CSV Import: Step 2 Confirmed Transactional Import (With Complete Server-Side Re-validation)
     */
    public static function executeBooksImport(mysqli $conn, int $inst_id, array $rows, string $duplicateStrategy, string $admin_email): array {
        if (empty($rows)) {
            return ['success' => false, 'message' => 'No rows provided for import.'];
        }
        $duplicateStrategy = in_array($duplicateStrategy, ['skip', 'update_stock'], true) ? $duplicateStrategy : 'skip';

        $conn->begin_transaction();
        try {
            $stmtInsert = $conn->prepare("
                INSERT INTO library_books 
                (institution_id, title, author, isbn, publisher, publish_year, category, location_rack, total_qty, available_qty, price, book_source, source_detail) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmtUpdateStock = $conn->prepare("
                UPDATE library_books 
                SET total_qty = total_qty + ?, available_qty = available_qty + ?, location_rack = COALESCE(NULLIF(?, ''), location_rack) 
                WHERE id = ? AND institution_id = ?
            ");

            $stmtCheckIsbn = $conn->prepare("SELECT id, total_qty, available_qty FROM library_books WHERE institution_id = ? AND isbn = ? FOR UPDATE");

            $inserted = 0;
            $updated = 0;
            $skipped = 0;

            foreach ($rows as $r) {
                // Strict Server-Side Re-Validation & Sanitization (Never blindly trust client JSON)
                $rawTitle = strip_tags(trim((string)($r['title'] ?? '')));
                if ($rawTitle === '' || strlen($rawTitle) > 255) {
                    $skipped++;
                    continue;
                }
                $title = self::sanitizeCsvValue($rawTitle);

                $author       = self::sanitizeCsvValue(strip_tags(trim((string)($r['author'] ?? ''))));
                $isbn         = self::sanitizeCsvValue(strip_tags(trim((string)($r['isbn'] ?? ''))));
                $publisher    = self::sanitizeCsvValue(strip_tags(trim((string)($r['publisher'] ?? ''))));
                $publish_year = self::sanitizeCsvValue(strip_tags(trim((string)($r['publish_year'] ?? ''))));
                $category     = self::sanitizeCsvValue(strip_tags(trim((string)($r['category'] ?? ''))));
                $rack         = self::sanitizeCsvValue(strip_tags(trim((string)($r['location_rack'] ?? ''))));
                
                $total_qty    = (int)($r['total_qty'] ?? 1);
                if ($total_qty < 1) {
                    $skipped++;
                    continue;
                }
                $rawAvail = (int)($r['available_qty'] ?? $total_qty);
                if ($rawAvail < 0 || $rawAvail > $total_qty) {
                    $skipped++;
                    continue;
                }
                $avail_qty    = $rawAvail;
                $price        = max(0.00, floatval($r['price'] ?? 0));
                
                $rawSource    = strtolower(trim((string)($r['book_source'] ?? 'purchase')));
                $source       = in_array($rawSource, ['purchase', 'donation', 'grant', 'vendor', 'other'], true) ? $rawSource : 'purchase';
                $detail       = self::sanitizeCsvValue(strip_tags(trim((string)($r['source_detail'] ?? ''))));

                $existingId = null;
                if ($isbn !== '') {
                    $stmtCheckIsbn->bind_param("is", $inst_id, $isbn);
                    $stmtCheckIsbn->execute();
                    $chkRes = $stmtCheckIsbn->get_result()->fetch_assoc();
                    if ($chkRes) {
                        $existingId = (int)$chkRes['id'];
                    }
                }

                if ($existingId !== null) {
                    if ($duplicateStrategy === 'update_stock') {
                        $prevTot = (int)($chkRes['total_qty'] ?? 0);
                        $prevAvail = (int)($chkRes['available_qty'] ?? 0);
                        $stmtUpdateStock->bind_param("iisis", $total_qty, $avail_qty, $rack, $existingId, $inst_id);
                        $stmtUpdateStock->execute();
                        self::logStockAdjustment($conn, $inst_id, $existingId, 'import', $total_qty, $prevTot, ($prevTot + $total_qty), $prevAvail, ($prevAvail + $avail_qty), "CSV import duplicate stock update", $admin_email);
                        $updated++;
                    } else {
                        $skipped++;
                    }
                } else {
                    $stmtInsert->bind_param("isssssssiidss", $inst_id, $title, $author, $isbn, $publisher, $publish_year, $category, $rack, $total_qty, $avail_qty, $price, $source, $detail);
                    $stmtInsert->execute();
                    $newBookId = (int)$conn->insert_id;
                    self::logStockAdjustment($conn, $inst_id, $newBookId, 'import', $total_qty, 0, $total_qty, 0, $avail_qty, "CSV import new title", $admin_email);
                    $inserted++;
                }
            }

            $stmtInsert->close();
            $stmtUpdateStock->close();
            $stmtCheckIsbn->close();

            $conn->commit();

            if (function_exists('logAdminAction')) {
                logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_CSV_IMPORT', "Batch import completed (Strategy: $duplicateStrategy): $inserted new books inserted, $updated stock updated, $skipped skipped | Total rows evaluated: " . count($rows));
            }

            return [
                'success'  => true,
                'inserted' => $inserted,
                'updated'  => $updated,
                'skipped'  => $skipped,
                'message'  => "Import completed: $inserted new book(s) added, $updated existing record(s) updated, $skipped skipped."
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'message' => 'Import transaction failed: ' . $e->getMessage()];
        }
    }

    /**
     * Download Standard CSV Import Template
     */
    public static function downloadBooksCsvTemplate(): void {
        if (ob_get_level()) ob_clean();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="library_books_import_template.csv"');
        
        $output = fopen('php://output', 'w');
        // Add UTF-8 BOM
        fputs($output, "\xEF\xBB\xBF");

        fputcsv($output, [
            'Title',
            'Author',
            'ISBN',
            'Publisher',
            'Year',
            'Category',
            'Location / Rack',
            'Total Qty',
            'Available Qty',
            'Price',
            'Source',
            'Source Detail'
        ]);

        fputcsv($output, [
            'Design Patterns: Elements of Reusable Object-Oriented Software',
            'Erich Gamma, Richard Helm, Ralph Johnson, John Vlissides',
            '978-0201633610',
            'Addison-Wesley',
            '1994',
            'Computer Science',
            'Rack CS-01',
            '5',
            '5',
            '4500.00',
            'purchase',
            'Annual Department Budget 2026'
        ]);

        fputcsv($output, [
            'Clean Architecture: A Craftsman\'s Guide',
            'Robert C. Martin',
            '978-0134494166',
            'Prentice Hall',
            '2017',
            'Software Engineering',
            'Rack CS-02',
            '3',
            '3',
            '3800.00',
            'donation',
            'Donated by Alumni Association'
        ]);

        fclose($output);
        exit;
    }

    /**
     * Log an immutable stock movement / adjustment record
     */
    public static function logStockAdjustment(
        mysqli $conn,
        int $inst_id,
        int $book_id,
        string $mode,
        int $qtyAdjusted,
        int $prevTotal,
        int $newTotal,
        int $prevAvail,
        int $newAvail,
        string $reason,
        string $actorEmail
    ): bool {
        $mode = strtolower(trim($mode));
        $validModes = ['add', 'deduct', 'set', 'import', 'initial', 'manual_edit'];
        if (!in_array($mode, $validModes, true)) {
            $mode = 'manual_edit';
        }
        $stmt = $conn->prepare("
            INSERT INTO library_stock_adjustments 
            (institution_id, book_id, adjustment_mode, quantity_adjusted, previous_total_qty, new_total_qty, previous_available_qty, new_available_qty, reason, adjusted_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if (!$stmt) return false;
        $stmt->bind_param("iisiiiiiss", $inst_id, $book_id, $mode, $qtyAdjusted, $prevTotal, $newTotal, $prevAvail, $newAvail, $reason, $actorEmail);
        $res = $stmt->execute();
        $stmt->close();
        return (bool)$res;
    }

    /**
     * Get stock adjustment history for a specific book
     */
    public static function getStockAdjustmentHistory(mysqli $conn, int $inst_id, int $book_id, int $limit = 50): array {
        if ($book_id <= 0) return [];
        $limit = max(1, min(100, $limit));
        $stmt = $conn->prepare("
            SELECT a.*, b.title as book_title
            FROM library_stock_adjustments a
            JOIN library_books b ON b.id = a.book_id AND b.institution_id = a.institution_id
            WHERE a.institution_id = ? AND a.book_id = ?
            ORDER BY a.id DESC
            LIMIT ?
        ");
        if (!$stmt) return [];
        $stmt->bind_param("iii", $inst_id, $book_id, $limit);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res ?: [];
    }

    /**
     * Release expired reservation holds so the next waiting patron can move forward.
     */
    public static function releaseExpiredReservationHolds(mysqli $conn, int $inst_id, int $book_id = 0): int {
        $sql = "
            UPDATE library_reservations
            SET status = 'cancelled'
            WHERE institution_id = ?
              AND status = 'notified'
              AND expires_at IS NOT NULL
              AND expires_at <= NOW()
        ";
        $types = 'i';
        $params = [$inst_id];
        if ($book_id > 0) {
            $sql .= " AND book_id = ?";
            $types .= 'i';
            $params[] = $book_id;
        }

        $stmt = $conn->prepare($sql);
        if (!$stmt) return 0;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $released = max(0, $stmt->affected_rows);
        $stmt->close();
        return $released;
    }

    public static function processExpiredReservationHolds(mysqli $conn): int {
        $stmt = $conn->prepare("
            SELECT DISTINCT institution_id, book_id
            FROM library_reservations
            WHERE status = 'notified'
              AND expires_at IS NOT NULL
              AND expires_at <= NOW()
        ");
        if (!$stmt) return 0;
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $released = 0;
        foreach ($rows as $row) {
            $instId = (int)$row['institution_id'];
            $bookId = (int)$row['book_id'];
            $released += self::releaseExpiredReservationHolds($conn, $instId, $bookId);
            self::autoNotifyNextReservation($conn, $instId, $bookId, 48, false);
        }
        return $released;
    }

    /**
     * Get ordered reservation queue for a specific book with computed FIFO positions
     */
    public static function getReservationQueue(mysqli $conn, int $inst_id, int $book_id): array {
        if ($book_id <= 0) return [];
        
        $stmt = $conn->prepare("
            SELECT r.*,
                   CASE 
                       WHEN r.borrower_type = 'student' THEN s.name 
                       WHEN r.borrower_type = 'staff' THEN u.name 
                       ELSE 'Unknown' 
                   END as requester_name,
                   CASE 
                       WHEN r.borrower_type = 'student' THEN s.roll_no 
                       ELSE NULL 
                   END as roll_number,
                   CASE 
                       WHEN r.borrower_type = 'student' THEN COALESCE(d.name, '') 
                       ELSE NULL 
                   END as dept_name,
                   CASE 
                       WHEN r.borrower_type = 'student' THEN s.email 
                       WHEN r.borrower_type = 'staff' THEN u.email 
                       ELSE NULL 
                   END as requester_email,
                   b.title as book_title,
                   b.available_qty,
                   b.total_qty
            FROM library_reservations r
            JOIN library_books b ON b.id = r.book_id AND b.institution_id = r.institution_id
            LEFT JOIN students s ON (r.borrower_type = 'student' AND r.student_id = s.id AND s.institution_id = r.institution_id)
            LEFT JOIN departments d ON (s.department_id = d.id AND d.institution_id = s.institution_id)
            LEFT JOIN users u ON (r.borrower_type = 'staff' AND r.staff_id = u.id AND u.institution_id = r.institution_id)
            WHERE r.institution_id = ? AND r.book_id = ?
              AND (
                    r.status IN ('waiting', 'notifying')
                    OR (r.status = 'notified' AND (r.expires_at IS NULL OR r.expires_at > NOW()))
                  )
            ORDER BY (CASE WHEN r.status IN ('notifying', 'notified') THEN 0 ELSE 1 END), r.reservation_date ASC, r.id ASC
        ");
        if (!$stmt) return [];
        $stmt->bind_param("ii", $inst_id, $book_id);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $now = time();
        $position = 1;
        $queue = [];
        foreach ($rows as $row) {
            $row['queue_position'] = $position++;
            $isExpired = false;
            $hoursLeft = null;
            if ($row['status'] === 'notified' && !empty($row['expires_at'])) {
                $expTime = strtotime($row['expires_at']);
                if ($expTime < $now) {
                    $isExpired = true;
                    $hoursLeft = 0;
                } else {
                    $hoursLeft = round(($expTime - $now) / 3600, 1);
                }
            }
            $row['is_expired'] = $isExpired;
            $row['hours_remaining'] = $hoursLeft;
            $queue[] = $row;
        }
        return $queue;
    }

    /**
     * Get complete reservation history & audit trail for a specific book (all statuses: waiting, notified, fulfilled, cancelled, expired)
     * Note: This is a read-only query and does NOT mutate state or release holds.
     */
    public static function getReservationHistory(mysqli $conn, int $inst_id, int $book_id, int $limit = 100): array {
        if ($book_id <= 0) return [];
        $limit = max(1, min(200, $limit));

        $stmt = $conn->prepare("
            SELECT r.*,
                   CASE
                       WHEN r.borrower_type = 'student' THEN s.name
                       WHEN r.borrower_type = 'staff' THEN u.name
                       ELSE 'Unknown'
                   END as requester_name,
                   CASE
                       WHEN r.borrower_type = 'student' THEN s.roll_no
                       ELSE NULL
                   END as roll_number,
                   CASE
                       WHEN r.borrower_type = 'student' THEN COALESCE(d.name, '')
                       ELSE NULL
                   END as dept_name,
                   CASE
                       WHEN r.borrower_type = 'student' THEN s.email
                       WHEN r.borrower_type = 'staff' THEN u.email
                       ELSE NULL
                   END as requester_email,
                   b.title as book_title,
                   b.available_qty,
                   b.total_qty
            FROM library_reservations r
            JOIN library_books b ON b.id = r.book_id AND b.institution_id = r.institution_id
            LEFT JOIN students s ON (r.borrower_type = 'student' AND r.student_id = s.id AND s.institution_id = r.institution_id)
            LEFT JOIN departments d ON (s.department_id = d.id AND d.institution_id = s.institution_id)
            LEFT JOIN users u ON (r.borrower_type = 'staff' AND r.staff_id = u.id AND u.institution_id = r.institution_id)
            WHERE r.institution_id = ? AND r.book_id = ?
            ORDER BY r.id DESC
            LIMIT ?
        ");
        if (!$stmt) return [];
        $stmt->bind_param("iii", $inst_id, $book_id, $limit);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $now = time();
        $history = [];
        foreach ($rows as $row) {
            $isExpired = false;
            $hoursLeft = null;
            if (!empty($row['expires_at'])) {
                $expTime = strtotime($row['expires_at']);
                if ($expTime < $now) {
                    $isExpired = true;
                    $hoursLeft = 0;
                } else {
                    $hoursLeft = round(($expTime - $now) / 3600, 1);
                }
            }
            $row['is_expired'] = $isExpired;
            $row['hours_remaining'] = $hoursLeft;

            // Determine friendly display status (recognizing automatically expired/released holds vs manual cancellations)
            $displayStatus = $row['status'];
            if ($row['status'] === 'cancelled' && !empty($row['notified_at']) && !empty($row['expires_at'])) {
                $expTime = strtotime($row['expires_at']);
                $updTime = !empty($row['updated_at']) ? strtotime($row['updated_at']) : 0;
                // Only classify as expired_released if cancellation timestamp is at or after the expiry timestamp
                if ($updTime > 0 && $updTime >= $expTime) {
                    $displayStatus = 'expired_released';
                }
            }
            $row['display_status'] = $displayStatus;
            $history[] = $row;
        }
        return $history;
    }

    /**
     * Auto-notify next waiting reservation patron on book return
     */
    public static function autoNotifyNextReservation(mysqli $conn, int $inst_id, int $book_id, int $holdingHours = 48, bool $releaseExpired = true, bool $transactionalOutbox = false): ?array {
        if ($book_id <= 0) return null;
        $holdingHours = max(1, min(720, $holdingHours));
        $ownsTransaction = !$transactionalOutbox;
        $book = null;
        $nextRes = null;

        try {
            if ($ownsTransaction) {
                $conn->begin_transaction();
            }

            // Serialise stock-to-hold assignment per title. Concurrent returns or
            // workers cannot promote the same queue position or over-allocate copies.
            $bStmt = $conn->prepare("SELECT available_qty, title FROM library_books WHERE id = ? AND institution_id = ? FOR UPDATE");
            if (!$bStmt) throw new RuntimeException('Book lock could not be prepared.');
            $bStmt->bind_param("ii", $book_id, $inst_id);
            $bStmt->execute();
            $book = $bStmt->get_result()->fetch_assoc();
            $bStmt->close();
            if (!$book || (int)$book['available_qty'] <= 0) {
                if ($ownsTransaction) $conn->commit();
                return null;
            }

            if ($releaseExpired) {
                self::releaseExpiredReservationHolds($conn, $inst_id, $book_id);
            }

            $activeStmt = $conn->prepare("SELECT COUNT(*) AS c FROM library_reservations WHERE institution_id = ? AND book_id = ? AND (status = 'notifying' OR (status = 'notified' AND (expires_at IS NULL OR expires_at > NOW())))");
            if (!$activeStmt) throw new RuntimeException('Active reservation count could not be prepared.');
            $activeStmt->bind_param("ii", $inst_id, $book_id);
            $activeStmt->execute();
            $activeCount = (int)($activeStmt->get_result()->fetch_assoc()['c'] ?? 0);
            $activeStmt->close();
            if ($activeCount >= (int)$book['available_qty']) {
                if ($ownsTransaction) $conn->commit();
                return null;
            }

            $nextStmt = $conn->prepare("
                SELECT r.id, r.borrower_type, r.student_id, r.staff_id,
                       CASE WHEN r.borrower_type = 'student' THEN s.name WHEN r.borrower_type = 'staff' THEN u.name ELSE 'Patron' END AS requester_name,
                       CASE WHEN r.borrower_type = 'student' THEN s.email WHEN r.borrower_type = 'staff' THEN u.email ELSE NULL END AS requester_email
                FROM library_reservations r
                LEFT JOIN students s ON r.borrower_type = 'student' AND r.student_id = s.id AND s.institution_id = r.institution_id
                LEFT JOIN users u ON r.borrower_type = 'staff' AND r.staff_id = u.id AND u.institution_id = r.institution_id
                WHERE r.institution_id = ? AND r.book_id = ? AND r.status = 'waiting'
                ORDER BY r.reservation_date ASC, r.id ASC
                LIMIT 1 FOR UPDATE
            ");
            if (!$nextStmt) throw new RuntimeException('Reservation queue lock could not be prepared.');
            $nextStmt->bind_param("ii", $inst_id, $book_id);
            $nextStmt->execute();
            $nextRes = $nextStmt->get_result()->fetch_assoc();
            $nextStmt->close();
            if (!$nextRes) {
                if ($ownsTransaction) $conn->commit();
                return null;
            }

            $resId = (int)$nextRes['id'];
            $updRes = $conn->prepare("
                UPDATE library_reservations
                SET status = 'notified', notified_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL ? HOUR)
                WHERE id = ? AND institution_id = ? AND status = 'waiting'
            ");
            if (!$updRes) throw new RuntimeException('Reservation promotion could not be prepared.');
            $updRes->bind_param("iii", $holdingHours, $resId, $inst_id);
            $updRes->execute();
            $promoted = $updRes->affected_rows === 1;
            $updRes->close();
            if (!$promoted) {
                if ($ownsTransaction) $conn->commit();
                return null;
            }

            if ($ownsTransaction) {
                $conn->commit();
            }
        } catch (Throwable $e) {
            if ($ownsTransaction) {
                $conn->rollback();
            }
            error_log('Library reservation promotion failed: ' . $e->getMessage());
            return null;
        }

        // The physical hold is authoritative. Email is optional notification and
        // must never release a copy when transport, policy, or recipient data fails.
        $delivery = null;
        $emailQueued = false;
        if (!empty($nextRes['requester_email']) && filter_var($nextRes['requester_email'], FILTER_VALIDATE_EMAIL)) {
            try {
                require_once __DIR__ . '/email_service.php';
                $delivery = EmailService::sendTemplateResult($inst_id, $nextRes['requester_email'], 'library_reservation_available', [
                    'patron_name' => $nextRes['requester_name'],
                    'book_title' => $book['title'],
                    'holding_hours' => (string)$holdingHours,
                    'expires_at' => date('d M Y, h:i A', strtotime("+{$holdingHours} hours")),
                    'library_url' => EmailService::getAppBaseUrl('student_management/student_library.php'),
                ], 'LIBRARY', 'normal', [
                    'business_type' => 'library_reservation',
                    'business_id' => $resId . ':' . $holdingHours,
                    'recipient_owner_type' => $nextRes['borrower_type'] === 'student' ? 'student' : 'user',
                    'recipient_owner_id' => (int)($nextRes['borrower_type'] === 'student' ? $nextRes['student_id'] : $nextRes['staff_id']),
                    'expires_at' => date('Y-m-d H:i:s', strtotime('+1 hour')),
                    'transactional_outbox' => $transactionalOutbox,
                ]);
                $emailQueued = !empty($delivery['accepted']);
            } catch (Throwable $e) {
                error_log('Library reservation email staging failed: ' . $e->getMessage());
            }
        }

        return [
            'reservation_id' => $resId,
            'book_id'        => $book_id,
            'book_title'     => $book['title'],
            'requester_name' => $nextRes['requester_name'],
            'holding_hours'  => $holdingHours,
            'email_queued'   => $emailQueued,
            'email_delivery' => $delivery,
        ];
    }

    /**
     * Cancel an active or waiting reservation
     */
    public static function cancelReservation(mysqli $conn, int $inst_id, int $reservation_id, string $reason, string $admin_email): array {
        if ($reservation_id <= 0) {
            return ['success' => false, 'message' => 'Invalid reservation ID.'];
        }
        $nextNotified = null;
        try {
            $conn->begin_transaction();
            $bookLookup = $conn->prepare("SELECT book_id FROM library_reservations WHERE id = ? AND institution_id = ? LIMIT 1");
            if (!$bookLookup) throw new RuntimeException('Reservation lookup could not be prepared.');
            $bookLookup->bind_param('ii', $reservation_id, $inst_id);
            $bookLookup->execute();
            $book_id = (int)($bookLookup->get_result()->fetch_assoc()['book_id'] ?? 0);
            $bookLookup->close();
            if ($book_id <= 0) {
                $conn->rollback();
                return ['success' => false, 'message' => 'Reservation record not found.'];
            }
            // Match promotion lock order (book, then reservation) to avoid deadlocks.
            $bookLock = $conn->prepare("SELECT id FROM library_books WHERE id = ? AND institution_id = ? FOR UPDATE");
            if (!$bookLock) throw new RuntimeException('Book lock could not be prepared.');
            $bookLock->bind_param('ii', $book_id, $inst_id);
            $bookLock->execute();
            $bookLock->get_result()->fetch_assoc();
            $bookLock->close();

            $getStmt = $conn->prepare("SELECT r.book_id, r.status, b.title FROM library_reservations r JOIN library_books b ON b.id = r.book_id AND b.institution_id = r.institution_id WHERE r.id = ? AND r.institution_id = ? FOR UPDATE");
            if (!$getStmt) throw new RuntimeException('Reservation lookup could not be prepared.');
            $getStmt->bind_param("ii", $reservation_id, $inst_id);
            $getStmt->execute();
            $resRow = $getStmt->get_result()->fetch_assoc();
            $getStmt->close();
            if (!$resRow) {
                $conn->rollback();
                return ['success' => false, 'message' => 'Reservation record not found.'];
            }

            $prevStatus = (string)$resRow['status'];
            $title = (string)$resRow['title'];
            $upd = $conn->prepare("UPDATE library_reservations SET status = 'cancelled' WHERE id = ? AND institution_id = ? AND status IN ('waiting', 'notifying', 'notified')");
            if (!$upd) throw new RuntimeException('Reservation cancellation could not be prepared.');
            $upd->bind_param("ii", $reservation_id, $inst_id);
            $upd->execute();
            $affected = $upd->affected_rows;
            $upd->close();
            if ($affected <= 0) {
                $conn->rollback();
                return ['success' => false, 'message' => 'Reservation is already fulfilled or cancelled.'];
            }

            if (function_exists('logAdminAction')) {
                logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_RESERVATION_CANCEL', "Cancelled reservation #$reservation_id for \"$title\". Reason: $reason");
            }
            if (in_array($prevStatus, ['notifying', 'notified'], true)) {
                $nextNotified = self::autoNotifyNextReservation($conn, $inst_id, $book_id, 48, true, true);
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'message' => 'Reservation could not be cancelled safely.'];
        }

        if (!empty($nextNotified['email_delivery'])) {
            require_once __DIR__ . '/email_service.php';
            $nextNotified['email_delivery'] = EmailService::dispatchStagedResult($inst_id, $nextNotified['email_delivery']);
            $nextNotified['email_queued'] = !empty($nextNotified['email_delivery']['accepted']);
        }

        return [
            'success'       => true,
            'message'       => 'Reservation cancelled successfully.',
            'next_notified' => $nextNotified
        ];
    }

    /**
     * Resolve a book scan query by ISBN (with/without hyphens) or Book ID
     */
    public static function resolveScanBook(mysqli $conn, int $inst_id, string $code): array {
        $rawCode = trim($code);
        if ($rawCode === '') {
            return ['success' => false, 'found' => false, 'message' => 'Please scan or enter a Book ISBN or ID.'];
        }

        $cleanIsbn = str_replace(['-', ' ', '_'], '', $rawCode);
        $numericId = ctype_digit($rawCode) ? (int)$rawCode : 0;

        $stmt = $conn->prepare("
            SELECT b.*,
                   (SELECT COUNT(*) FROM library_transactions t WHERE t.book_id = b.id AND t.institution_id = b.institution_id AND t.status IN ('issued', 'overdue')) as active_loans_count,
                   (SELECT COUNT(*) FROM library_reservations r WHERE r.book_id = b.id AND r.institution_id = b.institution_id AND r.status IN ('waiting', 'notifying', 'notified')) as active_resv_count
            FROM library_books b
            WHERE b.institution_id = ?
              AND (
                  b.isbn = ?
                  OR REPLACE(REPLACE(REPLACE(b.isbn, '-', ''), ' ', ''), '_', '') = ?
                  OR (b.id = ? AND ? > 0)
              )
            LIMIT 1
        ");
        if (!$stmt) {
            return ['success' => false, 'found' => false, 'message' => 'Database error while querying catalog.'];
        }

        $stmt->bind_param("issii", $inst_id, $rawCode, $cleanIsbn, $numericId, $numericId);
        $stmt->execute();
        $book = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$book) {
            return [
                'success' => true,
                'found'   => false,
                'message' => "No book found matching code \"$rawCode\" in this institution's catalog."
            ];
        }

        $bookId = (int)$book['id'];
        $queue = self::getReservationQueue($conn, $inst_id, $bookId);

        $threshold = max(1, (int)($book['low_stock_threshold'] ?? 2));
        $avail = (int)$book['available_qty'];
        $total = (int)$book['total_qty'];

        $stockStatus = 'available';
        if ($avail <= 0) {
            $stockStatus = 'out_of_stock';
        } elseif ($avail <= $threshold) {
            $stockStatus = 'low_stock';
        }

        return [
            'success'            => true,
            'found'              => true,
            'book'               => [
                'id'                  => $bookId,
                'title'               => $book['title'],
                'author'              => $book['author'] ?: 'Unknown Author',
                'isbn'                => $book['isbn'] ?: 'N/A',
                'publisher'           => $book['publisher'] ?: '',
                'publish_year'        => $book['publish_year'] ?: '',
                'category'            => $book['category'] ?: 'General',
                'location_rack'       => $book['location_rack'] ?: 'Unassigned',
                'total_qty'           => $total,
                'available_qty'       => $avail,
                'low_stock_threshold' => $threshold,
                'price'               => (float)$book['price'],
                'book_source'         => $book['book_source'] ?: 'purchase',
                'source_detail'       => $book['source_detail'] ?: '',
                'active_loans_count'  => (int)$book['active_loans_count'],
                'active_resv_count'   => (int)$book['active_resv_count'],
                'stock_status'        => $stockStatus
            ],
            'reservation_queue'  => $queue
        ];
    }

    /**
     * Resolve a borrower scan query by Roll Number, Email, or ID
     */
    public static function resolveScanBorrower(mysqli $conn, int $inst_id, string $code): array {
        $rawCode = trim($code);
        if ($rawCode === '') {
            return ['success' => false, 'found' => false, 'message' => 'Please scan or enter a Student Roll No, Staff ID, or Email.'];
        }

        $numericId = ctype_digit($rawCode) ? (int)$rawCode : 0;
        $borrower = null;
        $borrowerType = 'student';

        // 1. Check Student first
        $stmtStudent = $conn->prepare("
            SELECT s.id, s.name, s.roll_no, s.email, s.phone, s.status,
                   COALESCE(d.name, '') as dept_name
            FROM students s
            LEFT JOIN departments d ON (s.department_id = d.id AND d.institution_id = s.institution_id)
            WHERE s.institution_id = ?
              AND s.status = 'active'
              AND (s.roll_no = ? OR s.email = ? OR (s.id = ? AND ? > 0))
            LIMIT 1
        ");
        if ($stmtStudent) {
            $stmtStudent->bind_param("issii", $inst_id, $rawCode, $rawCode, $numericId, $numericId);
            $stmtStudent->execute();
            $stRow = $stmtStudent->get_result()->fetch_assoc();
            $stmtStudent->close();
            if ($stRow) {
                $borrower = $stRow;
                $borrowerType = 'student';
            }
        }

        // 2. If not found, check Staff (users)
        if (!$borrower) {
            $stmtStaff = $conn->prepare("
                SELECT u.id, u.name, u.email, u.phone, u.role
                FROM users u
                WHERE u.institution_id = ?
                  AND (u.email = ? OR (u.id = ? AND ? > 0))
                LIMIT 1
            ");
            if ($stmtStaff) {
                $stmtStaff->bind_param("isii", $inst_id, $rawCode, $numericId, $numericId);
                $stmtStaff->execute();
                $staffRow = $stmtStaff->get_result()->fetch_assoc();
                $stmtStaff->close();
                if ($staffRow) {
                    $borrower = $staffRow;
                    $borrowerType = 'staff';
                }
            }
        }

        if (!$borrower) {
            return [
                'success' => true,
                'found'   => false,
                'message' => "No active student or staff member found matching \"$rawCode\"."
            ];
        }

        $borrowerId = (int)$borrower['id'];

        // Fetch active loans for this borrower
        $loansStmt = $conn->prepare("
            SELECT t.*, b.title, b.isbn, b.location_rack, b.category,
                   DATEDIFF(CURDATE(), t.due_date) as overdue_days
            FROM library_transactions t
            JOIN library_books b ON b.id = t.book_id AND b.institution_id = t.institution_id
            WHERE t.institution_id = ?
              AND t.borrower_type = ?
              AND " . ($borrowerType === 'student' ? 't.student_id = ?' : 't.staff_id = ?') . "
              AND t.status IN ('issued', 'overdue')
            ORDER BY t.due_date ASC
        ");
        $activeLoans = [];
        $overdueCount = 0;
        $unpaidFines = 0.0;
        if ($loansStmt) {
            $loansStmt->bind_param("isi", $inst_id, $borrowerType, $borrowerId);
            $loansStmt->execute();
            $res = $loansStmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $overdueDays = max(0, (int)$row['overdue_days']);
                $row['is_overdue'] = $overdueDays > 0;
                if ($row['is_overdue']) {
                    $overdueCount++;
                }
                $activeLoans[] = $row;
            }
            $loansStmt->close();
        }

        $unpaidFines = self::getOutstandingLibraryCharges($conn, $inst_id, $borrowerType, $borrowerId);

        // Fetch active reservations for this borrower
        $resvStmt = $conn->prepare("
            SELECT r.*, b.title, b.isbn, b.available_qty
            FROM library_reservations r
            JOIN library_books b ON b.id = r.book_id AND b.institution_id = r.institution_id
            WHERE r.institution_id = ?
              AND r.borrower_type = ?
              AND " . ($borrowerType === 'student' ? 'r.student_id = ?' : 'r.staff_id = ?') . "
              AND r.status IN ('waiting', 'notifying', 'notified')
            ORDER BY r.reservation_date ASC
        ");
        $activeResvs = [];
        if ($resvStmt) {
            $resvStmt->bind_param("isi", $inst_id, $borrowerType, $borrowerId);
            $resvStmt->execute();
            $activeResvs = $resvStmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
            $resvStmt->close();
        }

        $maxLoans = ($borrowerType === 'student') ? 3 : 5;
        $canBorrow = (count($activeLoans) < $maxLoans) && ($overdueCount === 0);
        $reasonsCannot = [];
        if (count($activeLoans) >= $maxLoans) {
            $reasonsCannot[] = "Maximum active loan limit ($maxLoans books) reached.";
        }
        if ($overdueCount > 0) {
            $reasonsCannot[] = "Patron has $overdueCount overdue book(s) requiring return or fine settlement.";
        }

        return [
            'success'               => true,
            'found'                 => true,
            'borrower_type'         => $borrowerType,
            'borrower'              => [
                'id'           => $borrowerId,
                'name'         => $borrower['name'],
                'identifier'   => $borrowerType === 'student' ? ($borrower['roll_no'] ?: 'ID ' . $borrowerId) : ($borrower['role'] ?? 'Staff'),
                'email'        => $borrower['email'] ?: 'N/A',
                'phone'        => $borrower['phone'] ?: '',
                'department'   => $borrower['dept_name'] ?? '',
                'class_info'   => $borrower['dept_name'] ?? ''
            ],
            'active_loans'          => $activeLoans,
            'active_loans_count'    => count($activeLoans),
            'max_loans_allowed'     => $maxLoans,
            'overdue_count'         => $overdueCount,
            'unpaid_fines'          => $unpaidFines,
            'active_reservations'   => $activeResvs,
            'can_borrow'            => $canBorrow,
            'reasons_cannot_borrow' => $reasonsCannot
        ];
    }

    /**
     * Fast-Track Desk Issue Action
     */
    public static function quickDeskIssue(
        mysqli $conn,
        int $inst_id,
        int $book_id,
        string $borrower_type,
        int $borrower_id,
        string $due_date,
        string $admin_email,
        string $inst_name = 'ScholarAIMS Library'
    ): array {
        if ($due_date === '' || $due_date < self::businessDate()) {
            $due_date = self::businessDate('+14 days');
        }
        $result = self::issueBook($conn, $inst_id, [
            'book_id' => $book_id,
            'borrower_type' => strtolower(trim($borrower_type)),
            'borrower_id' => $borrower_id,
            'due_date' => $due_date,
        ], $admin_email, $inst_name);

        if (!empty($result['success']) && function_exists('logAdminAction')) {
            $txId = (int)($result['transaction_id'] ?? 0);
            logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_DESK_ISSUE', "Issued book #{$book_id} to {$borrower_type} #{$borrower_id} (Due: {$due_date}, Tx #{$txId})");
        }
        return $result;
    }

    /**
     * Fast-Track Desk Return Action
     */
    public static function quickDeskReturn(
        mysqli $conn,
        int $inst_id,
        int $transaction_id,
        float $fine_amount,
        string $admin_email,
        string $inst_name = 'ScholarAIMS Library'
    ): array {
        return self::returnBook($conn, $inst_id, [
            'transaction_id' => $transaction_id,
            'fine_amount'    => $fine_amount
        ], $admin_email, $inst_name);
    }

    /**
     * Create a new physical stock audit session
     */
    public static function createAuditSession(mysqli $conn, int $inst_id, array $data, string $admin_email): array {
        $name = trim((string)($data['session_name'] ?? ''));
        if ($name === '') {
            $name = 'Physical Stock Audit — ' . date('d M Y H:i');
        }

        $rack = trim((string)($data['target_rack'] ?? ''));
        if ($rack === 'all' || $rack === '') $rack = null;

        $category = trim((string)($data['target_category'] ?? ''));
        if ($category === 'all' || $category === '') $category = null;

        $notes = trim((string)($data['notes'] ?? ''));

        // Query targeted catalog books
        $sql = "SELECT id, isbn, title, available_qty, total_qty FROM library_books WHERE institution_id = ?";
        $params = [$inst_id];
        $types = "i";

        if ($rack !== null) {
            $sql .= " AND location_rack = ?";
            $params[] = $rack;
            $types .= "s";
        }
        if ($category !== null) {
            $sql .= " AND category = ?";
            $params[] = $category;
            $types .= "s";
        }

        $conn->begin_transaction();
        try {
            // Serialise creation per institution and prevent overlapping stock snapshots.
            $instLock = $conn->prepare("SELECT id FROM institutions WHERE id = ? FOR UPDATE");
            if (!$instLock) throw new RuntimeException('Institution lock could not be prepared.');
            $instLock->bind_param('i', $inst_id);
            $instLock->execute();
            $institutionExists = (bool)$instLock->get_result()->fetch_assoc();
            $instLock->close();
            if (!$institutionExists) throw new RuntimeException('Institution not found.');

            $activeStmt = $conn->prepare("SELECT id FROM library_audit_sessions WHERE institution_id = ? AND status = 'in_progress' LIMIT 1");
            if (!$activeStmt) throw new RuntimeException('Active audit lookup could not be prepared.');
            $activeStmt->bind_param('i', $inst_id);
            $activeStmt->execute();
            $activeId = (int)($activeStmt->get_result()->fetch_assoc()['id'] ?? 0);
            $activeStmt->close();
            if ($activeId > 0) {
                $conn->rollback();
                return ['success' => false, 'message' => "Audit session #{$activeId} is already in progress. Complete or cancel it before starting another."];
            }

            $sql .= ' LOCK IN SHARE MODE';
            $stmt = $conn->prepare($sql);
            if (!$stmt) throw new RuntimeException('Audit snapshot query could not be prepared.');
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $targetBooks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            if (!$targetBooks) {
                $conn->rollback();
                return ['success' => false, 'message' => 'No catalog titles match this audit scope.'];
            }

            $totalExpected = count($targetBooks);
            $insSession = $conn->prepare("
                INSERT INTO library_audit_sessions
                (institution_id, session_name, target_rack, target_category, total_expected_books, total_missing_titles, total_discrepancies, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$insSession) throw new RuntimeException('Audit session insert could not be prepared.');
            $insSession->bind_param("isssiiiss", $inst_id, $name, $rack, $category, $totalExpected, $totalExpected, $totalExpected, $notes, $admin_email);
            if (!$insSession->execute()) throw new RuntimeException('Audit session could not be created.');
            $sessionId = (int)$conn->insert_id;
            $insSession->close();

            $insItem = $conn->prepare("
                INSERT INTO library_audit_session_items
                (institution_id, session_id, book_id, scanned_isbn, scanned_title, expected_qty, scanned_qty, discrepancy_qty, item_status)
                VALUES (?, ?, ?, ?, ?, ?, 0, ?, 'missing')
            ");
            if (!$insItem) throw new RuntimeException('Audit snapshot insert could not be prepared.');
            foreach ($targetBooks as $tb) {
                $bId = (int)$tb['id'];
                $isbn = $tb['isbn'] ?: 'N/A';
                $title = $tb['title'];
                $expQty = (int)$tb['available_qty'];
                $discQty = -$expQty;
                $insItem->bind_param("iiissii", $inst_id, $sessionId, $bId, $isbn, $title, $expQty, $discQty);
                if (!$insItem->execute()) throw new RuntimeException('Audit snapshot could not be completed.');
            }
            $insItem->close();
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'message' => 'Audit session creation failed safely: ' . $e->getMessage()];
        }

        if (function_exists('logAdminAction')) {
            logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_AUDIT_CREATE', "Created audit session #$sessionId \"$name\" ($totalExpected expected books)");
        }

        return [
            'success'        => true,
            'session_id'     => $sessionId,
            'total_expected' => $totalExpected,
            'message'        => "Audit session #$sessionId initialized with $totalExpected expected book(s)."
        ];
    }

    /**
     * Live scan input during an audit session (Non-destructive to live catalog, transactional & concurrency-safe)
     */
    public static function scanAuditItem(mysqli $conn, int $inst_id, int $session_id, string $code, string $condition = 'good', string $admin_email = ''): array {
        $rawCode = trim($code);
        if ($rawCode === '' || $session_id <= 0) {
            return ['success' => false, 'message' => 'Invalid barcode or session.'];
        }

        $condition = strtolower(trim($condition));
        if (!in_array($condition, ['good', 'damaged'], true)) {
            return ['success' => false, 'message' => 'Invalid book condition.'];
        }

        $cleanIsbn = str_replace(['-', ' ', '_'], '', $rawCode);
        $numericId = ctype_digit($rawCode) ? (int)$rawCode : 0;

        $conn->begin_transaction();
        try {
            // Lock and verify session row under transaction
            $sStmt = $conn->prepare("SELECT id, status FROM library_audit_sessions WHERE id = ? AND institution_id = ? FOR UPDATE");
            $sStmt->bind_param("ii", $session_id, $inst_id);
            $sStmt->execute();
            $session = $sStmt->get_result()->fetch_assoc();
            $sStmt->close();

            if (!$session || $session['status'] !== 'in_progress') {
                $conn->rollback();
                return ['success' => false, 'message' => 'Audit session is not currently active.'];
            }

            // 1. Check if item exists in session items with FOR UPDATE
            $findItem = $conn->prepare("
                SELECT i.* FROM library_audit_session_items i
                WHERE i.session_id = ? AND i.institution_id = ?
                  AND (
                      i.scanned_isbn = ?
                      OR REPLACE(REPLACE(REPLACE(i.scanned_isbn, '-', ''), ' ', ''), '_', '') = ?
                      OR (i.book_id = ? AND ? > 0)
                  )
                LIMIT 1 FOR UPDATE
            ");
            $findItem->bind_param("iissii", $session_id, $inst_id, $rawCode, $cleanIsbn, $numericId, $numericId);
            $findItem->execute();
            $item = $findItem->get_result()->fetch_assoc();
            $findItem->close();

            if ($item) {
                // Existing item in snapshot
                $itemId = (int)$item['id'];
                $newScanned = (int)$item['scanned_qty'] + 1;
                $expQty = (int)$item['expected_qty'];
                $newDisc = $newScanned - $expQty;

                $status = 'matched';
                if ($condition === 'damaged') {
                    $status = 'damaged';
                } elseif ($newScanned > $expQty) {
                    $status = 'surplus';
                } elseif ($newScanned < $expQty) {
                    $status = 'missing';
                }

                $updItem = $conn->prepare("
                    UPDATE library_audit_session_items
                    SET scanned_qty = ?, discrepancy_qty = ?, item_status = ?, last_scanned_at = NOW()
                    WHERE id = ? AND institution_id = ?
                ");
                $updItem->bind_param("iisii", $newScanned, $newDisc, $status, $itemId, $inst_id);
                $updItem->execute();
                $updItem->close();

                $scannedTitle = $item['scanned_title'];
            } else {
                // Check if book exists in main catalog with FOR UPDATE
                $findBook = $conn->prepare("
                    SELECT id, isbn, title, available_qty FROM library_books
                    WHERE institution_id = ?
                      AND (
                          isbn = ?
                          OR REPLACE(REPLACE(REPLACE(isbn, '-', ''), ' ', ''), '_', '') = ?
                          OR (id = ? AND ? > 0)
                      )
                    LIMIT 1 FOR UPDATE
                ");
                $findBook->bind_param("issii", $inst_id, $rawCode, $cleanIsbn, $numericId, $numericId);
                $findBook->execute();
                $catBook = $findBook->get_result()->fetch_assoc();
                $findBook->close();

                if ($catBook) {
                    $bId = (int)$catBook['id'];
                    $scannedTitle = $catBook['title'];
                    $scannedIsbn = $catBook['isbn'] ?: $rawCode;
                    $status = ($condition === 'damaged') ? 'damaged' : 'surplus';
                } else {
                    $conn->rollback();
                    return [
                        'success' => false,
                        'message' => "Scan Rejected: Barcode / ISBN '{$rawCode}' was not found in the library catalog."
                    ];
                }

                $insNew = $conn->prepare("
                    INSERT INTO library_audit_session_items
                    (institution_id, session_id, book_id, scanned_isbn, scanned_title, expected_qty, scanned_qty, discrepancy_qty, item_status, last_scanned_at)
                    VALUES (?, ?, ?, ?, ?, 0, 1, 1, ?, NOW())
                ");
                $insNew->bind_param("iiisss", $inst_id, $session_id, $bId, $scannedIsbn, $scannedTitle, $status);
                $insNew->execute();
                $itemId = (int)$conn->insert_id;
                $insNew->close();
                $newScanned = 1;
                $expQty = 0;
                $newDisc = 1;
            }

            // Recalculate session totals within the transaction
            self::recalculateAuditSessionTotals($conn, $inst_id, $session_id);

            $conn->commit();

            return [
                'success'          => true,
                'item_id'          => $itemId,
                'title'            => $scannedTitle,
                'scanned_qty'      => $newScanned,
                'expected_qty'     => $expQty,
                'discrepancy_qty'  => $newDisc,
                'status'           => $status,
                'message'          => "Recorded scan for \"$scannedTitle\" (Total scanned: $newScanned / Exp: $expQty)"
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'message' => 'Scan processing failed: ' . $e->getMessage()];
        }
    }

    /**
     * Recalculate and update aggregate tallies for an audit session
     */
    private static function recalculateAuditSessionTotals(mysqli $conn, int $inst_id, int $session_id): void {
        $stmt = $conn->prepare("
            SELECT 
                SUM(scanned_qty) as total_scanned,
                COUNT(CASE WHEN item_status = 'matched' THEN 1 END) as total_matched,
                COUNT(CASE WHEN item_status = 'missing' THEN 1 END) as total_missing,
                COUNT(CASE WHEN item_status IN ('missing', 'surplus', 'unexpected', 'damaged') THEN 1 END) as total_discrepancies
            FROM library_audit_session_items
            WHERE session_id = ? AND institution_id = ?
        ");
        $stmt->bind_param("ii", $session_id, $inst_id);
        $stmt->execute();
        $totals = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $scannedCopies = (int)($totals['total_scanned'] ?? 0);
        $matchedTitles = (int)($totals['total_matched'] ?? 0);
        $missingTitles = (int)($totals['total_missing'] ?? 0);
        $discrepancies = (int)($totals['total_discrepancies'] ?? 0);

        $upd = $conn->prepare("
            UPDATE library_audit_sessions 
            SET total_scanned_copies = ?, total_matched_titles = ?, total_missing_titles = ?, total_discrepancies = ? 
            WHERE id = ? AND institution_id = ?
        ");
        $upd->bind_param("iiiiii", $scannedCopies, $matchedTitles, $missingTitles, $discrepancies, $session_id, $inst_id);
        $upd->execute();
        $upd->close();
    }

    /**
     * Get detailed audit session data with items filtered by category/status
     */
    public static function getAuditSessionDetails(mysqli $conn, int $inst_id, int $session_id, string $filter = 'all'): array {
        if ($session_id <= 0) return ['success' => false, 'message' => 'Invalid session ID.'];

        $sStmt = $conn->prepare("SELECT * FROM library_audit_sessions WHERE id = ? AND institution_id = ?");
        $sStmt->bind_param("ii", $session_id, $inst_id);
        $sStmt->execute();
        $session = $sStmt->get_result()->fetch_assoc();
        $sStmt->close();

        if (!$session) {
            return ['success' => false, 'message' => 'Audit session not found.'];
        }

        $filter = strtolower(trim($filter));
        $validFilters = ['all', 'matched', 'missing', 'surplus', 'unexpected', 'damaged', 'pending', 'reconciled'];
        if (!in_array($filter, $validFilters, true)) $filter = 'all';

        $sql = "SELECT * FROM library_audit_session_items WHERE session_id = ? AND institution_id = ?";
        $params = [$session_id, $inst_id];
        $types = "ii";

        if ($filter !== 'all') {
            if (in_array($filter, ['pending', 'reconciled', 'ignored'], true)) {
                $sql .= " AND reconciliation_status = ?";
                $params[] = $filter;
                $types .= "s";
            } else {
                $sql .= " AND item_status = ?";
                $params[] = $filter;
                $types .= "s";
            }
        }
        $sql .= " ORDER BY (CASE WHEN item_status = 'missing' THEN 1 WHEN item_status = 'surplus' THEN 2 WHEN item_status = 'damaged' THEN 3 ELSE 4 END), id ASC";

        $iStmt = $conn->prepare($sql);
        $iStmt->bind_param($types, ...$params);
        $iStmt->execute();
        $items = $iStmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
        $iStmt->close();

        $exp = max(1, (int)$session['total_expected_books']);
        $matched = (int)$session['total_matched_titles'];
        $progressPct = min(100, round(($matched / $exp) * 100, 1));
        $isScopedAudit = (!empty($session['target_rack']) && $session['target_rack'] !== 'all') || (!empty($session['target_category']) && $session['target_category'] !== 'all');

        return [
            'success'         => true,
            'session'         => $session,
            'is_scoped_audit' => $isScopedAudit,
            'progress_pct'    => $progressPct,
            'items'           => $items,
            'filter'          => $filter
        ];
    }

    /**
     * Transactionally reconcile audit discrepancies and update live inventory
     */
    public static function reconcileAuditDiscrepancies(
        mysqli $conn,
        int $inst_id,
        int $session_id,
        array $actions,
        string $reason,
        string $admin_email
    ): array {
        if ($session_id <= 0) return ['success' => false, 'message' => 'Invalid session ID.'];

        if (trim($reason) === '') {
            $reason = 'Physical stock audit reconciliation';
        }

        $conn->begin_transaction();
        try {
            // Lock and verify session row under transaction to prevent concurrent double-reconciliation
            $sStmt = $conn->prepare("SELECT id, session_name, target_rack, target_category, status FROM library_audit_sessions WHERE id = ? AND institution_id = ? FOR UPDATE");
            $sStmt->bind_param("ii", $session_id, $inst_id);
            $sStmt->execute();
            $session = $sStmt->get_result()->fetch_assoc();
            $sStmt->close();

            if (!$session || $session['status'] !== 'in_progress') {
                $conn->rollback();
                return ['success' => false, 'message' => 'Audit session is not in progress or already finalized.'];
            }

            // Fetch all items for this session with FOR UPDATE
            $getItems = $conn->prepare("SELECT * FROM library_audit_session_items WHERE session_id = ? AND institution_id = ? FOR UPDATE");
            $getItems->bind_param("ii", $session_id, $inst_id);
            $getItems->execute();
            $items = $getItems->get_result()->fetch_all(MYSQLI_ASSOC);
            $getItems->close();
            if (!$items) {
                throw new RuntimeException('Audit session has no snapshot items to reconcile.');
            }

            $normalizedActions = [];
            foreach ($items as $item) {
                $itemId = (int)$item['id'];
                $isExactMatch = $item['item_status'] === 'matched' && (int)$item['discrepancy_qty'] === 0;
                if (!array_key_exists($itemId, $actions) && !array_key_exists((string)$itemId, $actions)) {
                    if (!$isExactMatch) {
                        throw new RuntimeException("A review decision is required for discrepancy item #{$itemId}.");
                    }
                    $normalizedActions[$itemId] = 'accept_scan';
                    continue;
                }
                $action = (string)($actions[$itemId] ?? $actions[(string)$itemId]);
                if (!in_array($action, ['accept_scan', 'ignore'], true)) {
                    throw new RuntimeException("Invalid reconciliation action for item #{$itemId}.");
                }
                $normalizedActions[$itemId] = $action;
            }

            $reconciledCount = 0;
            $updItem = $conn->prepare("UPDATE library_audit_session_items SET reconciliation_status = ?, reconciliation_note = ? WHERE id = ? AND institution_id = ?");
            $lockBook = $conn->prepare("SELECT id, title, total_qty, available_qty FROM library_books WHERE id = ? AND institution_id = ? FOR UPDATE");
            $countLoans = $conn->prepare("SELECT COUNT(*) AS active_loans FROM library_transactions WHERE book_id = ? AND institution_id = ? AND status IN ('issued', 'overdue')");
            $updBook = $conn->prepare("UPDATE library_books SET total_qty = ?, available_qty = ? WHERE id = ? AND institution_id = ?");
            $isScopedAudit = (!empty($session['target_rack']) && $session['target_rack'] !== 'all') || (!empty($session['target_category']) && $session['target_category'] !== 'all');

            foreach ($items as $it) {
                $itemId = (int)$it['id'];
                $bId = (int)$it['book_id'];
                $action = $normalizedActions[$itemId];
                $expQty = (int)$it['expected_qty'];

                if ($action === 'accept_scan' && $bId > 0) {
                    $lockBook->bind_param("ii", $bId, $inst_id);
                    $lockBook->execute();
                    $bRow = $lockBook->get_result()->fetch_assoc();

                    if ($bRow) {
                        $prevTot = (int)$bRow['total_qty'];
                        $prevAvail = (int)$bRow['available_qty'];
                        $scannedShelf = (int)$it['scanned_qty'];

                        // If expected_qty is 0 in a scoped audit, this is a location exception.
                        // Do NOT mutate the book's catalog quantities. Preserve its home inventory.
                        if ($expQty === 0 && $isScopedAudit) {
                            $recStatus = 'reconciled';
                            $note = "Location exception: $scannedShelf copy(ies) verified on audited shelf outside catalog home location; catalog inventory preserved ($prevTot total, $prevAvail available)";
                        } else {
                            // In-scope audit item OR full-catalog audit (where extra physical copies found legitimately increment inventory)
                            // Query active loans at the exact moment of reconciliation to prevent circulation drift
                            $countLoans->bind_param("ii", $bId, $inst_id);
                            $countLoans->execute();
                            $loanRow = $countLoans->get_result()->fetch_assoc();
                            $activeLoans = (int)($loanRow['active_loans'] ?? 0);

                            // Physical shelf availability is verified by the audit count
                            $newAvail = max(0, $scannedShelf);
                            // True total catalog inventory is verified shelf copies + active loans in circulation
                            $newTot = max($newAvail, $scannedShelf + $activeLoans);

                            $qtyDiff = abs($newTot - $prevTot);

                            if ($newTot !== $prevTot || $newAvail !== $prevAvail) {
                                $updBook->bind_param("iiii", $newTot, $newAvail, $bId, $inst_id);
                                $updBook->execute();

                                // Log stock adjustment
                                self::logStockAdjustment(
                                    $conn, $inst_id, $bId, 'manual_edit', max(1, $qtyDiff),
                                    $prevTot, $newTot, $prevAvail, $newAvail,
                                    "Session #$session_id reconciliation: $reason (Shelf: $scannedShelf, Loans: $activeLoans)", $admin_email
                                );
                            }

                            $recStatus = 'reconciled';
                            $note = ($newTot === $prevTot && $newAvail === $prevAvail)
                                ? "Verified exact inventory match (Shelf: $scannedShelf, Loans: $activeLoans)"
                                : "Reconciled live stock to physical scan (Shelf: $scannedShelf, Loans: $activeLoans, New Total: $newTot)";
                        }
                    } else {
                        $recStatus = 'ignored';
                        $note = "Discrepancy reviewed and acknowledged without catalog mutation";
                    }
                } else {
                    $recStatus = 'ignored';
                    $note = "Discrepancy reviewed and acknowledged without catalog mutation";
                }

                $updItem->bind_param("ssii", $recStatus, $note, $itemId, $inst_id);
                $updItem->execute();
                $reconciledCount++;
            }

            $countLoans->close();
            $lockBook->close();
            $updBook->close();
            $updItem->close();

            // Mark session as completed
            $finSession = $conn->prepare("UPDATE library_audit_sessions SET status = 'completed', completed_at = NOW() WHERE id = ? AND institution_id = ?");
            $finSession->bind_param("ii", $session_id, $inst_id);
            $finSession->execute();
            $finSession->close();

            $conn->commit();

            if (function_exists('logAdminAction')) {
                logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_AUDIT_RECONCILE', "Finalized and reconciled audit session #$session_id ($reconciledCount items reconciled). Reason: $reason");
            }

            return [
                'success' => true,
                'message' => "Audit session #$session_id successfully finalized and reconciled into live inventory."
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'message' => 'Reconciliation failed: ' . $e->getMessage()];
        }
    }

    /** Cancel an unfinished audit without changing live catalog quantities. */
    public static function cancelAuditSession(
        mysqli $conn,
        int $inst_id,
        int $session_id,
        string $reason,
        string $admin_email
    ): array {
        if ($session_id <= 0) return ['success' => false, 'message' => 'Invalid session ID.'];
        $reason = trim($reason);
        if ($reason === '') return ['success' => false, 'message' => 'A cancellation reason is required.'];

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("SELECT session_name, notes, status FROM library_audit_sessions WHERE id = ? AND institution_id = ? FOR UPDATE");
            if (!$stmt) throw new RuntimeException('Audit session lookup could not be prepared.');
            $stmt->bind_param('ii', $session_id, $inst_id);
            $stmt->execute();
            $session = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$session) throw new RuntimeException('Audit session not found.');
            if ($session['status'] !== 'in_progress') {
                throw new RuntimeException('Only an in-progress audit session can be cancelled.');
            }

            $existingNotes = trim((string)($session['notes'] ?? ''));
            $cancelNote = trim($existingNotes . ($existingNotes !== '' ? "\n" : '') . 'Cancelled: ' . $reason);
            $upd = $conn->prepare("UPDATE library_audit_sessions SET status = 'cancelled', completed_at = NOW(), notes = ? WHERE id = ? AND institution_id = ? AND status = 'in_progress'");
            if (!$upd) throw new RuntimeException('Audit cancellation could not be prepared.');
            $upd->bind_param('sii', $cancelNote, $session_id, $inst_id);
            $upd->execute();
            $changed = $upd->affected_rows === 1;
            $upd->close();
            if (!$changed) throw new RuntimeException('Audit session state changed before cancellation.');
            $conn->commit();

            if (function_exists('logAdminAction')) {
                logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_AUDIT_CANCEL', "Cancelled audit session #{$session_id} \"{$session['session_name']}\". Reason: {$reason}");
            }
            return ['success' => true, 'message' => "Audit session #{$session_id} cancelled without changing catalog stock."];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Get list of historical and active audit sessions
     */
    public static function getAuditSessionsList(mysqli $conn, int $inst_id, int $page = 1, int $per_page = 10): array {
        $page = max(1, $page);
        $per_page = in_array($per_page, [10, 25, 50, 100], true) ? $per_page : 10;
        $offset = ($page - 1) * $per_page;

        $cStmt = $conn->prepare("SELECT COUNT(*) as c FROM library_audit_sessions WHERE institution_id = ?");
        $cStmt->bind_param("i", $inst_id);
        $cStmt->execute();
        $totalRecords = (int)($cStmt->get_result()->fetch_assoc()['c'] ?? 0);
        $cStmt->close();

        $totalPages = max(1, (int)ceil($totalRecords / $per_page));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $per_page;

        $stmt = $conn->prepare("
            SELECT s.*
            FROM library_audit_sessions s
            WHERE s.institution_id = ?
            ORDER BY s.id DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->bind_param("iii", $inst_id, $per_page, $offset);
        $stmt->execute();
        $sessions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?: [];
        $stmt->close();

        return [
            'sessions'      => $sessions,
            'total_records' => $totalRecords,
            'total_pages'   => $totalPages,
            'current_page'  => $page,
            'per_page'      => $per_page
        ];
    }
}


