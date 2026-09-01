<?php
/**
 * LibraryService - Library & Book Management Service Layer
 * ScholarAIMS ERP Architectural Modularization
 */

if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__));
}

class LibraryService {
    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    /**
     * Handle Library Bulk Actions (Export CSV, Mark Returned, Delete)
     */
    public function handleBulkAction(int $inst_id, string $action, array $ids): void {
        if (empty($ids)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'No valid IDs provided.']);
            exit;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        // --- EXPORT CSV ---
        if ($action === 'export_csv') {
            $sql = "SELECT t.id, b.title, t.issue_date, t.due_date, t.return_date, t.status, t.borrower_type, t.fine_amount, t.lost_penalty_fee, COALESCE(s.name, u.name) as borrower_name FROM library_transactions t JOIN library_books b ON t.book_id = b.id LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student' LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff' WHERE t.institution_id = ? AND t.id IN ($placeholders) ORDER BY t.id DESC";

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
            $today = date('Y-m-d');
            $stmt  = $this->conn->prepare("
                UPDATE library_transactions
                SET status = 'returned', return_date = ?
                WHERE id = ? AND institution_id = ? AND status = 'issued'
            ");
            $stmt_get_book = $this->conn->prepare("SELECT book_id FROM library_transactions WHERE id = ? AND institution_id = ?");
            $stmt_upd_book = $this->conn->prepare("UPDATE library_books SET available_qty = available_qty + 1 WHERE id = ? AND institution_id = ?");

            $updated = 0;
            foreach ($ids as $id) {
                $stmt->bind_param('sii', $today, $id, $inst_id);
                $stmt->execute();
                if ($stmt->affected_rows > 0) {
                    $stmt_get_book->bind_param('ii', $id, $inst_id);
                    $stmt_get_book->execute();
                    $r = $stmt_get_book->get_result();
                    if ($r && $row = $r->fetch_assoc()) {
                        $book_id_to_restore = (int)$row['book_id'];
                        $stmt_upd_book->bind_param('ii', $book_id_to_restore, $inst_id);
                        $stmt_upd_book->execute();
                    }
                    $updated++;
                }
            }
            $stmt->close();
            $stmt_get_book->close();
            $stmt_upd_book->close();

            echo json_encode([
                'success' => true,
                'message' => "$updated transaction(s) marked as returned."
            ]);
            exit;
        }

        // --- DELETE ---
        if ($action === 'delete') {
            $sql = "DELETE FROM library_transactions WHERE id IN ($placeholders) AND institution_id = ?";
            $stmt_del = $this->conn->prepare($sql);
            $types = str_repeat("i", count($ids)) . "i";
            $params = array_values(array_merge($ids, [$inst_id]));
            $stmt_del->bind_param($types, ...$params);
            $result = $stmt_del->execute();
            $deleted = (int)$stmt_del->affected_rows;

            echo json_encode([
                'success' => $result !== false,
                'message' => $result ? "$deleted transaction(s) deleted." : 'Delete failed'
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
                    JOIN library_books b ON t.book_id = b.id
                    LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
                    LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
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
                       b.location_rack,
                       COALESCE(s.name, u.name) as borrower_name,
                       COALESCE(s.roll_no, u.role) as borrower_identifier,
                       s.roll_no as student_roll,
                       u.email as borrower_email
                FROM library_transactions t
                JOIN library_books b ON t.book_id = b.id
                LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
                LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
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
        $u_stmt = $conn->prepare("SELECT id, name, role, email FROM users WHERE institution_id = ? AND role NOT IN ('super_admin', 'institution_admin', 'student', 'parent') AND blocked = 0 ORDER BY name ASC");
        if ($u_stmt) {
            $u_stmt->bind_param("i", $inst_id);
            $u_stmt->execute();
            $staff = $u_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $u_stmt->close();
        }

        return ['students' => $students, 'staff' => $staff];
    }

    /**
     * Issue book transaction
     */
    public static function issueBook(mysqli $conn, int $inst_id, array $post, string $admin_email, string $inst_name): array {
        $book_id = (int)($post['book_id'] ?? 0);
        $borrower_type = $post['borrower_type'] ?? 'student';
        $borrower_id = (int)($post['borrower_id'] ?? ($borrower_type === 'student' ? ($post['student_id'] ?? 0) : ($post['staff_id'] ?? 0)));
        $due_date = $post['due_date'] ?? date('Y-m-d', strtotime('+14 days'));
        $issue_date = date('Y-m-d');

        if ($book_id <= 0 || $borrower_id <= 0 || !in_array($borrower_type, ['student', 'staff'], true)) {
            return ['success' => false, 'message' => 'Please select a valid book and borrower.'];
        }

        $dueDateObject = DateTime::createFromFormat('Y-m-d', $due_date);
        if (!$dueDateObject || $dueDateObject->format('Y-m-d') !== $due_date || $due_date < $issue_date) {
            return ['success' => false, 'message' => 'Please select a valid due date.'];
        }

        $conn->begin_transaction();
        try {
            $b_stmt = $conn->prepare("SELECT available_qty FROM library_books WHERE id = ? AND institution_id = ? FOR UPDATE");
            $b_stmt->bind_param("ii", $book_id, $inst_id);
            $b_stmt->execute();
            $book = $b_stmt->get_result()->fetch_assoc();
            $b_stmt->close();

            if (!$book || $book['available_qty'] <= 0) {
                throw new Exception("Selected book is currently out of stock.");
            }

            if ($borrower_type === 'student') {
                $borrowerStmt = $conn->prepare("SELECT id FROM students WHERE id = ? AND institution_id = ? AND status = 'active'");
            } else {
                $borrowerStmt = $conn->prepare("SELECT id FROM users WHERE id = ? AND institution_id = ? AND blocked = 0 AND role NOT IN ('super_admin', 'institution_admin', 'student', 'parent')");
            }
            $borrowerStmt->bind_param('ii', $borrower_id, $inst_id);
            $borrowerStmt->execute();
            $borrowerExists = (bool)$borrowerStmt->get_result()->fetch_assoc();
            $borrowerStmt->close();
            if (!$borrowerExists) {
                throw new Exception('Selected borrower is not available in this institution.');
            }

            $borrowerColumn = $borrower_type === 'student' ? 'student_id' : 'staff_id';
            $duplicateStmt = $conn->prepare("SELECT id FROM library_transactions WHERE institution_id = ? AND book_id = ? AND borrower_type = ? AND {$borrowerColumn} = ? AND status = 'issued' LIMIT 1");
            $duplicateStmt->bind_param('iisi', $inst_id, $book_id, $borrower_type, $borrower_id);
            $duplicateStmt->execute();
            $alreadyIssued = (bool)$duplicateStmt->get_result()->fetch_assoc();
            $duplicateStmt->close();
            if ($alreadyIssued) {
                throw new Exception('This book is already issued to the selected borrower.');
            }

            $student_id = ($borrower_type === 'student') ? $borrower_id : null;
            $staff_id = ($borrower_type === 'staff') ? $borrower_id : null;

            $ins = $conn->prepare("INSERT INTO library_transactions (institution_id, book_id, borrower_type, student_id, staff_id, issue_date, due_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'issued')");
            $ins->bind_param("iisiiss", $inst_id, $book_id, $borrower_type, $student_id, $staff_id, $issue_date, $due_date);
            $ins->execute();
            $ins->close();

            $upd = $conn->prepare("UPDATE library_books SET available_qty = available_qty - 1 WHERE id = ? AND institution_id = ?");
            $upd->bind_param("ii", $book_id, $inst_id);
            $upd->execute();
            $upd->close();

            if ($borrower_type === 'student') {
                $fulfilled = $conn->prepare("UPDATE library_reservations SET status = 'fulfilled' WHERE institution_id = ? AND book_id = ? AND student_id = ? AND status IN ('waiting', 'notified')");
                $fulfilled->bind_param('iii', $inst_id, $book_id, $borrower_id);
                $fulfilled->execute();
                $fulfilled->close();
            }

            $conn->commit();
            return ['success' => true, 'message' => 'Book issued successfully.'];
        } catch (Exception $e) {
            $conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Return book transaction
     */
    public static function returnBook(mysqli $conn, int $inst_id, array $post, string $admin_email, string $inst_name): array {
        $tx_id = (int)($post['transaction_id'] ?? $post['id'] ?? 0);
        $fine_amount = floatval($post['fine_amount'] ?? 0);
        $today = date('Y-m-d');

        if ($tx_id <= 0) {
            return ['success' => false, 'message' => 'Invalid transaction ID.'];
        }

        $conn->begin_transaction();
        try {
            $tx_stmt = $conn->prepare("SELECT book_id, status FROM library_transactions WHERE id = ? AND institution_id = ? FOR UPDATE");
            $tx_stmt->bind_param("ii", $tx_id, $inst_id);
            $tx_stmt->execute();
            $tx = $tx_stmt->get_result()->fetch_assoc();
            $tx_stmt->close();

            if (!$tx || $tx['status'] !== 'issued') {
                throw new Exception("Transaction not found or book already returned.");
            }

            $book_id = (int)$tx['book_id'];

            $upd_tx = $conn->prepare("UPDATE library_transactions SET status = 'returned', return_date = ?, fine_amount = ? WHERE id = ? AND institution_id = ?");
            $upd_tx->bind_param("sdii", $today, $fine_amount, $tx_id, $inst_id);
            $upd_tx->execute();
            $upd_tx->close();

            $upd_b = $conn->prepare("UPDATE library_books SET available_qty = available_qty + 1 WHERE id = ? AND institution_id = ?");
            $upd_b->bind_param("ii", $book_id, $inst_id);
            $upd_b->execute();
            $upd_b->close();

            $conn->commit();
            return ['success' => true, 'message' => 'Book marked as returned.'];
        } catch (Exception $e) {
            $conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Mark book lost transaction
     */
    public static function markBookLost(mysqli $conn, int $inst_id, array $post, string $admin_email): array {
        $tx_id = (int)($post['transaction_id'] ?? $post['id'] ?? 0);
        $penalty = floatval($post['lost_penalty_fee'] ?? 0);

        if ($tx_id <= 0) {
            return ['success' => false, 'message' => 'Invalid transaction ID.'];
        }

        $conn->begin_transaction();
        try {
            $tx_stmt = $conn->prepare("
                SELECT t.id, t.status, t.borrower_type, t.student_id, b.title AS book_title, s.session_id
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

            if (!$tx || $tx['status'] !== 'issued') {
                throw new Exception('Unable to mark book as lost.');
            }

            $stmt = $conn->prepare("UPDATE library_transactions SET status = 'lost', lost_penalty_fee = ? WHERE id = ? AND institution_id = ?");
            $stmt->bind_param("dii", $penalty, $tx_id, $inst_id);
            $stmt->execute();
            $stmt->close();

            $invoiceCreated = false;
            $studentId = (int)($tx['student_id'] ?? 0);
            if ($tx['borrower_type'] === 'student' && $studentId > 0 && $penalty > 0) {
                $sessionId = (int)($tx['session_id'] ?? 0);
                $feePlanId = null;
                $dueDate = date('Y-m-d');
                $title = substr('Library Lost Book Penalty #' . $tx_id . ' - ' . ($tx['book_title'] ?? 'Book'), 0, 255);
                $consumerNumber = date('ym') . str_pad((string)$studentId, 6, '0', STR_PAD_LEFT) . bin2hex(random_bytes(3));
                $token = bin2hex(random_bytes(32));

                $inv = $conn->prepare("
                    INSERT INTO fee_invoices
                        (institution_id, session_id, student_id, fee_plan_id, title, due_date, total_amount, status, paid_amount, consumer_number, token, email_sent)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'unpaid', 0, ?, ?, 0)
                ");
                $inv->bind_param("iiiissdss", $inst_id, $sessionId, $studentId, $feePlanId, $title, $dueDate, $penalty, $consumerNumber, $token);
                $inv->execute();
                $invoiceId = $conn->insert_id;
                $inv->close();
                $invoiceCreated = true;

                if (function_exists('logAdminAction')) {
                    logAdminAction($conn, $inst_id, $admin_email, 'LIBRARY_LOST_PENALTY_INVOICE', "Created invoice #$invoiceId for lost book transaction #$tx_id (Amount: $penalty)");
                }
            }

            $conn->commit();
            return [
                'success' => true,
                'message' => $invoiceCreated ? 'Book marked as lost and penalty invoice created.' : 'Book marked as lost.',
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
     * Get paginated books list with search and category filtering
     */
    public static function getBooksList(mysqli $conn, int $inst_id, array $filters): array {
        $search = $filters['search'] ?? '';
        $category = $filters['category'] ?? '';
        $page = max(1, (int)($filters['page'] ?? 1));
        $per_page = max(1, (int)($filters['per_page'] ?? 10));
        $offset = ($page - 1) * $per_page;

        $where = "WHERE institution_id = ?";
        $params = [$inst_id];
        $types = "i";

        if ($category !== '') {
            $where .= " AND category = ?";
            $params[] = $category;
            $types .= "s";
        }

        if ($search !== '') {
            $where .= " AND (title LIKE ? OR author LIKE ? OR isbn LIKE ?)";
            $like = "%$search%";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $types .= "sss";
        }

        $stmt_cnt = $conn->prepare("SELECT COUNT(*) as total FROM library_books $where");
        $stmt_cnt->bind_param($types, ...$params);
        $stmt_cnt->execute();
        $total_records = (int)($stmt_cnt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt_cnt->close();

        $total_pages = max(1, (int)ceil($total_records / $per_page));

        $sql = "SELECT * FROM library_books $where ORDER BY id DESC LIMIT ? OFFSET ?";
        $stmt = $conn->prepare($sql);
        $types .= "ii";
        $params[] = $per_page;
        $params[] = $offset;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $books = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return [
            'books'         => $books,
            'total_records' => $total_records,
            'total_pages'   => $total_pages
        ];
    }

    /**
     * Get distinct book categories
     */
    public static function getCategories(mysqli $conn, int $inst_id): array {
        $stmt = $conn->prepare("SELECT DISTINCT category FROM library_books WHERE institution_id = ? AND category != '' ORDER BY category ASC");
        if (!$stmt) return [];
        $stmt->bind_param("i", $inst_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return array_column($res, 'category');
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
        $price = max(0, (float)($post['price'] ?? 0));
        $book_source = trim($post['book_source'] ?? '');
        $source_detail = trim($post['source_detail'] ?? '');

        if (empty($title) || empty($author)) {
            return ['success' => false, 'message' => 'Title and Author are required fields.'];
        }

        $stmt = $conn->prepare("INSERT INTO library_books (institution_id, title, author, isbn, publisher, publish_year, category, location_rack, total_qty, available_qty, price, book_source, source_detail) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) return ['success' => false, 'message' => 'Database error.'];
        $stmt->bind_param("isssssssiidss", $inst_id, $title, $author, $isbn, $publisher, $publish_year, $category, $location_rack, $quantity, $quantity, $price, $book_source, $source_detail);
        $res = $stmt->execute();
        $stmt->close();

        return ['success' => $res, 'message' => $res ? 'Book added to catalog successfully.' : 'Failed to add book.'];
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
        $location_rack = trim($post['location_rack'] ?? '');
        $price = max(0, (float)($post['price'] ?? 0));
        $book_source = trim($post['book_source'] ?? '');
        $source_detail = trim($post['source_detail'] ?? '');

        if ($id <= 0 || empty($title) || empty($author)) {
            return ['success' => false, 'message' => 'Invalid book details provided.'];
        }

        $curr = $conn->prepare("SELECT total_qty, available_qty FROM library_books WHERE id = ? AND institution_id = ?");
        $curr->bind_param("ii", $id, $inst_id);
        $curr->execute();
        $row = $curr->get_result()->fetch_assoc();
        $curr->close();

        if (!$row) return ['success' => false, 'message' => 'Book not found.'];

        $borrowed = $row['total_qty'] - $row['available_qty'];
        if ($total_qty < $borrowed) {
            return ['success' => false, 'message' => "Total quantity cannot be less than currently borrowed books ($borrowed)."];
        }

        $new_available = $total_qty - $borrowed;

        $stmt = $conn->prepare("UPDATE library_books SET title = ?, author = ?, isbn = ?, publisher = ?, publish_year = ?, category = ?, location_rack = ?, total_qty = ?, available_qty = ?, price = ?, book_source = ?, source_detail = ? WHERE id = ? AND institution_id = ?");
        if (!$stmt) return ['success' => false, 'message' => 'Database error.'];
        $stmt->bind_param("sssssssiidssii", $title, $author, $isbn, $publisher, $publish_year, $category, $location_rack, $total_qty, $new_available, $price, $book_source, $source_detail, $id, $inst_id);
        $res = $stmt->execute();
        $stmt->close();

        return ['success' => $res, 'message' => $res ? 'Book details updated successfully.' : 'Failed to update book.'];
    }

    /**
     * Delete book from inventory
     */
    public static function deleteBook(mysqli $conn, int $inst_id, int $book_id, string $admin_email): array {
        if ($book_id <= 0) {
            return ['success' => false, 'message' => 'Invalid book ID.'];
        }

        $chk = $conn->prepare("SELECT COUNT(*) as active FROM library_transactions WHERE book_id = ? AND institution_id = ? AND status = 'issued'");
        $chk->bind_param("ii", $book_id, $inst_id);
        $chk->execute();
        $active = (int)($chk->get_result()->fetch_assoc()['active'] ?? 0);
        $chk->close();

        if ($active > 0) {
            return ['success' => false, 'message' => 'Cannot delete book: Copies are currently issued to borrowers.'];
        }

        $stmt = $conn->prepare("DELETE FROM library_books WHERE id = ? AND institution_id = ?");
        if (!$stmt) return ['success' => false, 'message' => 'Database error.'];
        $stmt->bind_param("ii", $book_id, $inst_id);
        $res = $stmt->execute();
        $stmt->close();

        return ['success' => $res, 'message' => $res ? 'Book deleted successfully.' : 'Failed to delete book.'];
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

        $chk = $conn->prepare("SELECT COUNT(*) as active FROM library_reservations WHERE student_id = ? AND book_id = ? AND institution_id = ? AND status IN ('waiting', 'notified')");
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
                SUM(CASE WHEN status = 'issued' THEN 1 ELSE 0 END) as active_borrowed,
                SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) as returned_books,
                SUM(CASE WHEN status = 'issued' AND due_date < CURDATE() THEN 1 ELSE 0 END) as overdue_books,
                SUM(COALESCE(fine_amount, 0) + COALESCE(lost_penalty_fee, 0)) as total_fines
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
                    'total_fines'     => floatval($kpi_res['total_fines'] ?? 0)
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
            JOIN library_books b ON t.book_id = b.id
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
            WHERE student_id = ? AND institution_id = ? AND status IN ('waiting', 'notified')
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
                SUM(CASE WHEN status = 'issued' THEN 1 ELSE 0 END) as currently_held,
                SUM(COALESCE(fine_amount, 0) + COALESCE(lost_penalty_fee, 0)) as total_fines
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
                $total_fines = floatval($kpi_res['total_fines'] ?? 0);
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
            JOIN library_books b ON t.book_id = b.id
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
            JOIN library_books b ON t.book_id = b.id
            JOIN institutions i ON t.institution_id = i.id
            WHERE t.status = 'issued'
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

            if ($is_overdue) {
                $subject = "⚠️ OVERDUE BOOK: Please return $book_title immediately";
                $body = "Dear **$recipient_name**,\n\nOur records indicate that you have an overdue library book from **$inst_name**.\n\n"
                      . "📖 **Title:** $book_title\n"
                      . "📅 **Due Date:** $formatted_due (Past Due)\n\n"
                      . "Please return this book immediately to the library to avoid any further overdue fines or penalties.\n\nThank you.";
            } else {
                $subject = "⏰ Reminder: Library book due tomorrow ($book_title)";
                $body = "Dear **$recipient_name**,\n\nThis is a friendly reminder from **$inst_name** that your library book is due tomorrow.\n\n"
                      . "📖 **Title:** $book_title\n"
                      . "📅 **Due Date:** $formatted_due (Tomorrow)\n\n"
                      . "Please ensure the book is returned on time to avoid overdue fines.\n\nThank you for using our library services!";
            }

            if (EmailService::sendCustomEmail($recipient_email, $subject, $body, $inst_name)) {
                $upd = $conn->prepare("UPDATE library_transactions SET last_reminder_sent = NOW() WHERE id = ? AND institution_id = ?");
                if ($upd) {
                    $tx_id = (int)$tx['id'];
                    $upd->bind_param("ii", $tx_id, $tx_inst_id);
                    $upd->execute();
                    $upd->close();
                }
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

        // 1. KPIs
        $kpi_stmt = $conn->prepare("
            SELECT
                (SELECT COALESCE(SUM(total_qty), 0) FROM library_books WHERE institution_id = ?) as total_books,
                (SELECT COUNT(*) FROM library_transactions WHERE institution_id = ? AND status = 'issued') as active_loans,
                (SELECT COUNT(*) FROM library_transactions WHERE institution_id = ? AND status = 'issued' AND due_date < ?) as overdue_count,
                (SELECT COALESCE(SUM(COALESCE(fine_amount, 0) + COALESCE(lost_penalty_fee, 0)), 0) FROM library_transactions WHERE institution_id = ?) as total_fines
        ");
        $kpis = [
            'total_books'   => 0,
            'active_loans'  => 0,
            'overdue_count' => 0,
            'total_fines'   => 0.00
        ];
        if ($kpi_stmt) {
            $kpi_stmt->bind_param("iiisi", $inst_id, $inst_id, $inst_id, $today, $inst_id);
            $kpi_stmt->execute();
            $res = $kpi_stmt->get_result()->fetch_assoc();
            $kpi_stmt->close();
            if ($res) {
                $kpis = [
                    'total_books'   => (int)$res['total_books'],
                    'active_loans'  => (int)$res['active_loans'],
                    'overdue_count' => (int)$res['overdue_count'],
                    'total_fines'   => floatval($res['total_fines'])
                ];
            }
        }

        // 2. Top Borrowed Books (Top 5)
        $top_stmt = $conn->prepare("
            SELECT b.title, COUNT(t.id) as borrows
            FROM library_transactions t
            JOIN library_books b ON t.book_id = b.id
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
            WHERE t.institution_id = ? AND t.status = 'issued' AND t.due_date < ?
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
                (SELECT COUNT(*) FROM library_transactions WHERE institution_id = ? AND status = 'issued' AND due_date >= ?) as active_loans,
                (SELECT COUNT(*) FROM library_transactions WHERE institution_id = ? AND status = 'issued' AND due_date < ?) as overdue_books,
                (SELECT COALESCE(SUM(COALESCE(fine_amount, 0) + COALESCE(lost_penalty_fee, 0)), 0) FROM library_transactions WHERE institution_id = ?) as total_fines
        ");
        $kpi = ['total_books' => 0, 'active_loans' => 0, 'overdue_books' => 0, 'total_fines' => 0.00];
        if ($kpi_stmt) {
            $kpi_stmt->bind_param("iisisi", $inst_id, $inst_id, $today, $inst_id, $today, $inst_id);
            $kpi_stmt->execute();
            $res = $kpi_stmt->get_result()->fetch_assoc();
            $kpi_stmt->close();
            if ($res) {
                $kpi = [
                    'total_books'   => (int)$res['total_books'],
                    'active_loans'  => (int)$res['active_loans'],
                    'overdue_books' => (int)$res['overdue_books'],
                    'total_fines'   => floatval($res['total_fines'])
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
            WHERE t.institution_id = ? AND t.status = 'issued' AND t.due_date < ?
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
            WHERE t.institution_id = ? AND t.status = 'issued' AND t.due_date >= ?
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
}
