<?php
/**
 * ScholarAIMS Library Management Service Layer
 * Centralizes Book Inventory, Issue/Return Transactions, Fines, Reservations, and Analytics.
 */

class LibraryService {

    // ==========================================
    // 1. BOOK INVENTORY METHODS
    // ==========================================

    /**
     * Retrieve paginated and filtered list of books
     */
    public static function getBooksList(mysqli $conn, int $inst_id, array $filters = []): array {
        $search = trim($filters['search'] ?? '');
        $category = trim($filters['category'] ?? '');
        $rawPerPage = isset($filters['per_page']) ? (int)$filters['per_page'] : 10;
        $per_page = in_array($rawPerPage, [10, 25, 50, 100], true) ? $rawPerPage : 10;
        $page = max(1, (int)($filters['page'] ?? 1));
        $offset = ($page - 1) * $per_page;

        $where = "WHERE institution_id = ?";
        $params = [$inst_id];
        $types = "i";

        if ($search !== '') {
            $where .= " AND (title LIKE ? OR author LIKE ? OR isbn LIKE ? OR publisher LIKE ? OR location_rack LIKE ?)";
            $s_term = "%$search%";
            $params = array_merge($params, [$s_term, $s_term, $s_term, $s_term, $s_term]);
            $types .= "sssss";
        }

        if ($category !== '') {
            $where .= " AND category = ?";
            $params[] = $category;
            $types .= "s";
        }

        // Total count
        $count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM library_books $where");
        $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_records = (int)($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $count_stmt->close();

        $total_pages = max(1, (int)ceil($total_records / $per_page));

        // Fetch paginated rows
        $query = "SELECT * FROM library_books $where ORDER BY id DESC LIMIT ? OFFSET ?";
        $params[] = $per_page;
        $params[] = $offset;
        $types .= "ii";

        $stmt = $conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $books = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return [
            'books' => $books,
            'total_records' => $total_records,
            'total_pages' => $total_pages,
            'current_page' => $page,
            'per_page' => $per_page
        ];
    }

    /**
     * Get distinct book categories for an institution
     */
    public static function getCategories(mysqli $conn, int $inst_id): array {
        $categories = [];
        $stmt = $conn->prepare("SELECT DISTINCT category FROM library_books WHERE institution_id = ? AND category != '' AND category IS NOT NULL ORDER BY category ASC");
        $stmt->bind_param("i", $inst_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $categories[] = $row['category'];
        }
        $stmt->close();
        return $categories;
    }

    /**
     * Get single book by ID
     */
    public static function getBookById(mysqli $conn, int $inst_id, int $book_id): ?array {
        $stmt = $conn->prepare("SELECT * FROM library_books WHERE id = ? AND institution_id = ? LIMIT 1");
        $stmt->bind_param("ii", $book_id, $inst_id);
        $stmt->execute();
        $book = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $book ?: null;
    }

    /**
     * Add a new book to the library catalog
     */
    public static function addBook(mysqli $conn, int $inst_id, array $data, string $admin_email): array {
        $title = trim($data['title'] ?? '');
        $author = trim($data['author'] ?? '');
        $isbn = trim($data['isbn'] ?? '');
        $publisher = trim($data['publisher'] ?? '');
        $publish_year = trim($data['publish_year'] ?? '');
        $category = trim($data['category'] ?? '');
        $location = trim($data['location_rack'] ?? '');
        $qty = max(1, intval($data['total_qty'] ?? 1));
        $book_source = trim($data['book_source'] ?? '');
        $source_detail = trim($data['source_detail'] ?? '');
        $price = floatval($data['price'] ?? 0.00);

        if (empty($title)) {
            return ['success' => false, 'message' => 'Book Title is required.'];
        }
        if (!empty($book_source) && empty($source_detail)) {
            return ['success' => false, 'message' => 'Please provide details for the selected book source.'];
        }

        $stmt = $conn->prepare("INSERT INTO library_books (institution_id, title, author, isbn, publisher, publish_year, category, location_rack, total_qty, available_qty, book_source, source_detail, price) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssssssiissd", $inst_id, $title, $author, $isbn, $publisher, $publish_year, $category, $location, $qty, $qty, $book_source, $source_detail, $price);

        if ($stmt->execute()) {
            $book_id = $stmt->insert_id;
            logAdminAction($conn, $inst_id, $admin_email, "LIBRARY_BOOK_ADD", "Added book: '$title' by $author (Qty: $qty)");
            $stmt->close();
            return ['success' => true, 'message' => 'Book added to catalog successfully.', 'book_id' => $book_id];
        }

        $error = $stmt->error;
        $stmt->close();
        return ['success' => false, 'message' => 'Database error: ' . $error];
    }

    /**
     * Edit existing book details
     */
    public static function editBook(mysqli $conn, int $inst_id, array $data, string $admin_email): array {
        $book_id = intval($data['id'] ?? 0);
        $title = trim($data['title'] ?? '');
        $author = trim($data['author'] ?? '');
        $isbn = trim($data['isbn'] ?? '');
        $publisher = trim($data['publisher'] ?? '');
        $publish_year = trim($data['publish_year'] ?? '');
        $category = trim($data['category'] ?? '');
        $location = trim($data['location_rack'] ?? '');
        $total_qty = max(1, intval($data['total_qty'] ?? 1));
        $book_source = trim($data['book_source'] ?? '');
        $source_detail = trim($data['source_detail'] ?? '');
        $price = floatval($data['price'] ?? 0.00);

        if (empty($title) || $book_id <= 0) {
            return ['success' => false, 'message' => 'Valid Book ID and Title are required.'];
        }
        if (!empty($book_source) && empty($source_detail)) {
            return ['success' => false, 'message' => 'Please provide details for the selected book source.'];
        }

        // Fetch current book info
        $book_meta = self::getBookById($conn, $inst_id, $book_id);
        if (!$book_meta) {
            return ['success' => false, 'message' => 'Book not found in inventory.'];
        }

        $diff = $total_qty - $book_meta['total_qty'];
        $new_available = $book_meta['available_qty'] + $diff;

        if ($new_available < 0) {
            return ['success' => false, 'message' => 'Cannot reduce quantity below the number of books currently checked out.'];
        }

        $stmt = $conn->prepare("UPDATE library_books SET title = ?, author = ?, isbn = ?, publisher = ?, publish_year = ?, category = ?, location_rack = ?, total_qty = ?, available_qty = ?, book_source = ?, source_detail = ?, price = ? WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("sssssssiissdii", $title, $author, $isbn, $publisher, $publish_year, $category, $location, $total_qty, $new_available, $book_source, $source_detail, $price, $book_id, $inst_id);

        if ($stmt->execute()) {
            logAdminAction($conn, $inst_id, $admin_email, "LIBRARY_BOOK_EDIT", "Updated book ID: $book_id ($title)");
            $stmt->close();
            return ['success' => true, 'message' => 'Book details updated successfully.'];
        }

        $error = $stmt->error;
        $stmt->close();
        return ['success' => false, 'message' => 'Database error: ' . $error];
    }

    /**
     * Delete a book from catalog (only if no active loans)
     */
    public static function deleteBook(mysqli $conn, int $inst_id, int $book_id, string $admin_email): array {
        if ($book_id <= 0) {
            return ['success' => false, 'message' => 'Invalid Book ID.'];
        }

        // Check active loans
        $stmt_check = $conn->prepare("SELECT COUNT(*) as active FROM library_transactions WHERE book_id = ? AND institution_id = ? AND status = 'issued'");
        $stmt_check->bind_param("ii", $book_id, $inst_id);
        $stmt_check->execute();
        $active_loans = (int)($stmt_check->get_result()->fetch_assoc()['active'] ?? 0);
        $stmt_check->close();

        if ($active_loans > 0) {
            return ['success' => false, 'message' => "Cannot delete book: $active_loans copies are currently checked out."];
        }

        $conn->begin_transaction();
        try {
            // Delete historical logs & reservations
            $stmt_tx = $conn->prepare("DELETE FROM library_transactions WHERE book_id = ? AND institution_id = ?");
            $stmt_tx->bind_param("ii", $book_id, $inst_id);
            $stmt_tx->execute();
            $stmt_tx->close();

            $stmt_res = $conn->prepare("DELETE FROM library_reservations WHERE book_id = ? AND institution_id = ?");
            $stmt_res->bind_param("ii", $book_id, $inst_id);
            $stmt_res->execute();
            $stmt_res->close();

            $stmt = $conn->prepare("DELETE FROM library_books WHERE id = ? AND institution_id = ?");
            $stmt->bind_param("ii", $book_id, $inst_id);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            logAdminAction($conn, $inst_id, $admin_email, "LIBRARY_BOOK_DELETE", "Deleted book ID: $book_id and associated records.");
            return ['success' => true, 'message' => 'Book removed from library catalog.'];
        } catch (Exception $e) {
            $conn->rollback();
            return ['success' => false, 'message' => 'Deletion failed: ' . $e->getMessage()];
        }
    }

    /**
     * Get available books dropdown list
     */
    public static function getAvailableBooksDropdown(mysqli $conn, int $inst_id): array {
        $books = [];
        $stmt = $conn->prepare("SELECT id, title, author, isbn, available_qty, location_rack FROM library_books WHERE institution_id = ? ORDER BY title ASC");
        $stmt->bind_param("i", $inst_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $books[] = $row;
        }
        $stmt->close();
        return $books;
    }


    // ==========================================
    // 2. TRANSACTION & LENDING METHODS
    // ==========================================

    /**
     * Retrieve paginated and filtered transactions
     */
    public static function getTransactionsList(mysqli $conn, int $inst_id, array $filters = []): array {
        $status = trim($filters['status'] ?? '');
        $search = trim($filters['search'] ?? '');
        $borrower_type = trim($filters['borrower_type'] ?? '');
        $rawPerPage = isset($filters['per_page']) ? (int)$filters['per_page'] : 10;
        $per_page = in_array($rawPerPage, [10, 25, 50, 100], true) ? $rawPerPage : 10;
        $page = max(1, (int)($filters['page'] ?? 1));
        $offset = ($page - 1) * $per_page;

        $where = "WHERE t.institution_id = ?";
        $params = [$inst_id];
        $types = "i";

        if ($status !== '') {
            if ($status === 'overdue') {
                $today = date('Y-m-d');
                $where .= " AND t.status = 'issued' AND t.due_date < ?";
                $params[] = $today;
                $types .= "s";
            } else {
                $where .= " AND t.status = ?";
                $params[] = $status;
                $types .= "s";
            }
        }

        if ($borrower_type !== '') {
            $where .= " AND t.borrower_type = ?";
            $params[] = $borrower_type;
            $types .= "s";
        }

        if ($search !== '') {
            $where .= " AND (b.title LIKE ? OR b.isbn LIKE ? OR s.name LIKE ? OR s.roll_no LIKE ? OR u.name LIKE ?)";
            $s_term = "%$search%";
            $params = array_merge($params, [$s_term, $s_term, $s_term, $s_term, $s_term]);
            $types .= "sssss";
        }

        // Count total
        $count_sql = "SELECT COUNT(*) as total 
                      FROM library_transactions t
                      JOIN library_books b ON t.book_id = b.id
                      LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
                      LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
                      $where";
        $count_stmt = $conn->prepare($count_sql);
        $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_records = (int)($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $count_stmt->close();

        $total_pages = max(1, (int)ceil($total_records / $per_page));

        // Fetch records
        $sql = "SELECT t.*, b.title as book_title, b.isbn, b.location_rack,
                       COALESCE(s.name, u.name) as borrower_name,
                       s.roll_no as student_roll,
                       COALESCE(s.email, u.email) as borrower_email,
                       COALESCE(s.phone, u.phone) as borrower_phone
                FROM library_transactions t
                JOIN library_books b ON t.book_id = b.id
                LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
                LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
                $where
                ORDER BY t.id DESC
                LIMIT ? OFFSET ?";
        
        $params[] = $per_page;
        $params[] = $offset;
        $types .= "ii";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $transactions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return [
            'transactions' => $transactions,
            'total_records' => $total_records,
            'total_pages' => $total_pages,
            'current_page' => $page,
            'per_page' => $per_page
        ];
    }

    /**
     * Issue/Checkout a book
     */
    public static function issueBook(mysqli $conn, int $inst_id, array $data, string $admin_email, string $inst_name = 'ScholarAims Library'): array {
        $book_id = intval($data['book_id'] ?? 0);
        $borrower_type = $data['borrower_type'] ?? 'student';
        $student_id = !empty($data['student_id']) ? intval($data['student_id']) : null;
        $staff_id = !empty($data['staff_id']) ? intval($data['staff_id']) : null;
        $issue_date = !empty($data['issue_date']) ? $data['issue_date'] : date('Y-m-d');
        $due_date = trim($data['due_date'] ?? '');

        if ($book_id <= 0 || empty($due_date)) {
            return ['success' => false, 'message' => 'Book and Return Due Date are required.'];
        }
        if ($borrower_type === 'student' && !$student_id) {
            return ['success' => false, 'message' => 'Please select a student borrower.'];
        }
        if ($borrower_type === 'staff' && !$staff_id) {
            return ['success' => false, 'message' => 'Please select a staff member.'];
        }

        $book = self::getBookById($conn, $inst_id, $book_id);
        if (!$book) {
            return ['success' => false, 'message' => 'Book not found in library inventory.'];
        }
        if ($book['available_qty'] <= 0) {
            return ['success' => false, 'message' => 'Book is currently out of stock.'];
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("INSERT INTO library_transactions (institution_id, book_id, borrower_type, student_id, staff_id, issue_date, due_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'issued')");
            $stmt->bind_param("iisiiss", $inst_id, $book_id, $borrower_type, $student_id, $staff_id, $issue_date, $due_date);
            $stmt->execute();
            $tx_id = $stmt->insert_id;
            $stmt->close();

            // Deduct available qty
            $stmt_stock = $conn->prepare("UPDATE library_books SET available_qty = available_qty - 1 WHERE id = ? AND institution_id = ?");
            $stmt_stock->bind_param("ii", $book_id, $inst_id);
            $stmt_stock->execute();
            $stmt_stock->close();

            $conn->commit();

            // Dispatch Email
            self::sendCheckoutEmail($conn, $inst_id, $borrower_type, $student_id, $staff_id, $book['title'], $issue_date, $due_date, $inst_name);
            logAdminAction($conn, $inst_id, $admin_email, "LIBRARY_BOOK_ISSUE", "Issued '{$book['title']}' (Tx ID: $tx_id)");

            return ['success' => true, 'message' => 'Book issued successfully. Notification sent.', 'tx_id' => $tx_id];
        } catch (Exception $e) {
            $conn->rollback();
            return ['success' => false, 'message' => 'Failed to issue book: ' . $e->getMessage()];
        }
    }

    /**
     * Return a checked-out book
     */
    public static function returnBook(mysqli $conn, int $inst_id, array $data, string $admin_email, string $inst_name = 'ScholarAims Library'): array {
        $tx_id = intval($data['id'] ?? 0);
        $return_date = !empty($data['return_date']) ? $data['return_date'] : date('Y-m-d');
        $fine_amount = floatval($data['fine_amount'] ?? 0.00);

        if ($tx_id <= 0) {
            return ['success' => false, 'message' => 'Invalid transaction ID.'];
        }

        // Fetch transaction details
        $stmt_tx = $conn->prepare("SELECT t.*, b.title as book_title, b.id as book_id FROM library_transactions t JOIN library_books b ON t.book_id = b.id WHERE t.id = ? AND t.institution_id = ?");
        $stmt_tx->bind_param("ii", $tx_id, $inst_id);
        $stmt_tx->execute();
        $tx = $stmt_tx->get_result()->fetch_assoc();
        $stmt_tx->close();

        if (!$tx || $tx['status'] !== 'issued') {
            return ['success' => false, 'message' => 'Transaction not found or already processed.'];
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("UPDATE library_transactions SET return_date = ?, fine_amount = ?, status = 'returned' WHERE id = ? AND institution_id = ?");
            $stmt->bind_param("sdii", $return_date, $fine_amount, $tx_id, $inst_id);
            $stmt->execute();
            $stmt->close();

            // Restore book stock
            $stmt_stock = $conn->prepare("UPDATE library_books SET available_qty = available_qty + 1 WHERE id = ? AND institution_id = ?");
            $stmt_stock->bind_param("ii", $tx['book_id'], $inst_id);
            $stmt_stock->execute();
            $stmt_stock->close();

            $conn->commit();

            // Send email
            self::sendReturnEmail($conn, $inst_id, $tx['borrower_type'], $tx['student_id'], $tx['staff_id'], $tx['book_title'], $return_date, $fine_amount, $inst_name);
            logAdminAction($conn, $inst_id, $admin_email, "LIBRARY_BOOK_RETURN", "Returned '{$tx['book_title']}' (Fine: Rs. $fine_amount)");

            return ['success' => true, 'message' => 'Book marked as returned successfully.'];
        } catch (Exception $e) {
            $conn->rollback();
            return ['success' => false, 'message' => 'Return failed: ' . $e->getMessage()];
        }
    }

    /**
     * Mark a book as lost
     */
    public static function markBookLost(mysqli $conn, int $inst_id, array $data, string $admin_email): array {
        $tx_id = intval($data['id'] ?? 0);
        $penalty_fee = floatval($data['lost_penalty_fee'] ?? 0.00);

        if ($tx_id <= 0) {
            return ['success' => false, 'message' => 'Invalid transaction ID.'];
        }

        $stmt_tx = $conn->prepare("SELECT t.*, b.title as book_title, b.id as book_id FROM library_transactions t JOIN library_books b ON t.book_id = b.id WHERE t.id = ? AND t.institution_id = ?");
        $stmt_tx->bind_param("ii", $tx_id, $inst_id);
        $stmt_tx->execute();
        $tx = $stmt_tx->get_result()->fetch_assoc();
        $stmt_tx->close();

        if (!$tx || $tx['status'] !== 'issued') {
            return ['success' => false, 'message' => 'Active transaction not found.'];
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("UPDATE library_transactions SET lost_penalty_fee = ?, status = 'lost' WHERE id = ? AND institution_id = ?");
            $stmt->bind_param("dii", $penalty_fee, $tx_id, $inst_id);
            $stmt->execute();
            $stmt->close();

            // Reduce total quantity since book is physically lost
            $stmt_qty = $conn->prepare("UPDATE library_books SET total_qty = GREATEST(0, total_qty - 1) WHERE id = ? AND institution_id = ?");
            $stmt_qty->bind_param("ii", $tx['book_id'], $inst_id);
            $stmt_qty->execute();
            $stmt_qty->close();

            $conn->commit();
            logAdminAction($conn, $inst_id, $admin_email, "LIBRARY_BOOK_LOST", "Marked book '{$tx['book_title']}' as lost. Penalty: Rs. $penalty_fee");

            return ['success' => true, 'message' => 'Book marked as lost and inventory adjusted.'];
        } catch (Exception $e) {
            $conn->rollback();
            return ['success' => false, 'message' => 'Action failed: ' . $e->getMessage()];
        }
    }

    /**
     * Get borrowers for dropdown (Students and Staff)
     */
    public static function getBorrowersDropdown(mysqli $conn, int $inst_id): array {
        $students = [];
        $stmt_s = $conn->prepare("SELECT s.id, s.name, s.roll_no, d.name as dept_name FROM students s LEFT JOIN departments d ON s.department_id = d.id WHERE s.institution_id = ? AND s.status = 'active' ORDER BY s.name ASC");
        $stmt_s->bind_param("i", $inst_id);
        $stmt_s->execute();
        $res_s = $stmt_s->get_result();
        while ($row = $res_s->fetch_assoc()) $students[] = $row;
        $stmt_s->close();

        $staff = [];
        $stmt_u = $conn->prepare("SELECT id, name, role, email FROM users WHERE institution_id = ? AND (blocked = 0 OR blocked IS NULL) ORDER BY name ASC");
        if ($stmt_u) {
            $stmt_u->bind_param("i", $inst_id);
            $stmt_u->execute();
            $res_u = $stmt_u->get_result();
            while ($row = $res_u->fetch_assoc()) $staff[] = $row;
            $stmt_u->close();
        }

        return [
            'students' => $students,
            'staff' => $staff
        ];
    }


    // ==========================================
    // 3. ANALYTICS & DASHBOARD METHODS
    // ==========================================

    /**
     * Aggregate full library analytics data
     */
    public static function getAnalyticsDashboardData(mysqli $conn, int $inst_id, int $tx_per_page = 50, int $tx_page = 1): array {
        // Core KPIs
        $total_books = 0;
        $active_loans = 0;
        $total_fines = 0.00;
        $waitlist_count = 0;

        $q = $conn->query("SELECT SUM(total_qty) as t FROM library_books WHERE institution_id = $inst_id");
        if ($q && $r = $q->fetch_assoc()) $total_books = intval($r['t']);

        $q = $conn->query("SELECT COUNT(*) as c FROM library_transactions WHERE institution_id = $inst_id AND status = 'issued'");
        if ($q && $r = $q->fetch_assoc()) $active_loans = intval($r['c']);

        $q = $conn->query("SELECT SUM(fine_amount + lost_penalty_fee) as f FROM library_transactions WHERE institution_id = $inst_id");
        if ($q && $r = $q->fetch_assoc()) $total_fines = floatval($r['f']);

        $q = $conn->query("SELECT COUNT(*) as c FROM library_reservations WHERE institution_id = $inst_id AND status = 'waiting'");
        if ($q && $r = $q->fetch_assoc()) $waitlist_count = intval($r['c']);

        // Top 5 Borrowed Books
        $top_books = [];
        $q_top = $conn->query("SELECT b.title, COUNT(t.id) as borrows 
                               FROM library_transactions t 
                               JOIN library_books b ON t.book_id = b.id 
                               WHERE t.institution_id = $inst_id 
                               GROUP BY t.book_id 
                               ORDER BY borrows DESC 
                               LIMIT 5");
        if ($q_top) while ($row = $q_top->fetch_assoc()) $top_books[] = $row;

        // Overdue Books List
        $overdue_books = [];
        $today = date('Y-m-d');
        $q_overdue = $conn->query("SELECT t.id, b.title, t.due_date, t.borrower_type, 
                                          COALESCE(s.name, u.name) as borrower_name,
                                          COALESCE(s.email, u.email) as borrower_email
                                   FROM library_transactions t
                                   JOIN library_books b ON t.book_id = b.id
                                   LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
                                   LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
                                   WHERE t.institution_id = $inst_id AND t.status = 'issued' AND t.due_date < '$today'
                                   ORDER BY t.due_date ASC");
        if ($q_overdue) while ($row = $q_overdue->fetch_assoc()) $overdue_books[] = $row;

        // Category Breakdown
        $categories_dist = [];
        $q_cat = $conn->query("SELECT category, COUNT(*) as book_count, SUM(total_qty) as total_copies FROM library_books WHERE institution_id = $inst_id AND category != '' GROUP BY category ORDER BY total_copies DESC LIMIT 6");
        if ($q_cat) while ($row = $q_cat->fetch_assoc()) $categories_dist[] = $row;

        // Recent Transactions Paginated
        $tx_offset = ($tx_page - 1) * $tx_per_page;
        $q_count = $conn->query("SELECT COUNT(*) as total FROM library_transactions WHERE institution_id = $inst_id");
        $tx_total = ($q_count && $r = $q_count->fetch_assoc()) ? (int)$r['total'] : 0;
        $tx_total_pages = max(1, (int)ceil($tx_total / $tx_per_page));

        $recent_tx = [];
        $stmt_t = $conn->prepare("SELECT t.id, b.title, t.issue_date, t.return_date, t.due_date, t.status, t.borrower_type,
                                         COALESCE(s.name, u.name) as borrower_name
                                  FROM library_transactions t
                                  JOIN library_books b ON t.book_id = b.id
                                  LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
                                  LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
                                  WHERE t.institution_id = ?
                                  ORDER BY t.id DESC
                                  LIMIT ? OFFSET ?");
        $stmt_t->bind_param("iii", $inst_id, $tx_per_page, $tx_offset);
        $stmt_t->execute();
        $res_t = $stmt_t->get_result();
        if ($res_t) while ($row = $res_t->fetch_assoc()) $recent_tx[] = $row;
        $stmt_t->close();

        return [
            'kpis' => [
                'total_books' => $total_books,
                'active_loans' => $active_loans,
                'total_fines' => $total_fines,
                'waitlist_count' => $waitlist_count,
                'overdue_count' => count($overdue_books)
            ],
            'top_books' => $top_books,
            'overdue_books' => $overdue_books,
            'categories_dist' => $categories_dist,
            'recent_transactions' => [
                'items' => $recent_tx,
                'total_records' => $tx_total,
                'total_pages' => $tx_total_pages,
                'current_page' => $tx_page,
                'per_page' => $tx_per_page
            ]
        ];
    }


    // ==========================================
    // 4. PRIVATE EMAIL HELPERS
    // ==========================================

    private static function sendCheckoutEmail(mysqli $conn, int $inst_id, string $type, ?int $sid, ?int $uid, string $book_title, string $issue_date, string $due_date, string $inst_name): void {
        $email = '';
        $name = '';
        if ($type === 'student' && $sid) {
            $s = $conn->query("SELECT name, email FROM students WHERE id = $sid AND institution_id = $inst_id LIMIT 1");
            if ($s && $r = $s->fetch_assoc()) { $name = $r['name']; $email = $r['email']; }
        } else if ($type === 'staff' && $uid) {
            $u = $conn->query("SELECT name, email FROM users WHERE id = $uid AND institution_id = $inst_id LIMIT 1");
            if ($u && $r = $u->fetch_assoc()) { $name = $r['name']; $email = $r['email']; }
        }

        if (!empty($email) && class_exists('EmailService')) {
            $subject = "Book Checked Out - " . $book_title;
            $body = "Dear **$name**,\n\nYou have successfully borrowed the following book from **$inst_name**:\n\n"
                . "**Title:** $book_title\n"
                . "**Date Borrowed:** " . date('F j, Y', strtotime($issue_date)) . "\n"
                . "**Return Deadline:** " . date('F j, Y', strtotime($due_date)) . "\n\n"
                . "Return the book on or before the due date to avoid any late return penalties.\n\nThank you!";
            EmailService::sendCustomEmail($email, $subject, $body, $inst_name);
        }
    }

    private static function sendReturnEmail(mysqli $conn, int $inst_id, string $type, ?int $sid, ?int $uid, string $book_title, string $return_date, float $fine, string $inst_name): void {
        $email = '';
        $name = '';
        if ($type === 'student' && $sid) {
            $s = $conn->query("SELECT name, email FROM students WHERE id = $sid AND institution_id = $inst_id LIMIT 1");
            if ($s && $r = $s->fetch_assoc()) { $name = $r['name']; $email = $r['email']; }
        } else if ($type === 'staff' && $uid) {
            $u = $conn->query("SELECT name, email FROM users WHERE id = $uid AND institution_id = $inst_id LIMIT 1");
            if ($u && $r = $u->fetch_assoc()) { $name = $r['name']; $email = $r['email']; }
        }

        if (!empty($email) && class_exists('EmailService')) {
            $subject = "Book Return Confirmation - " . $book_title;
            $body = "Dear **$name**,\n\nYour borrowed book has been returned to **$inst_name**:\n\n"
                . "**Title:** $book_title\n"
                . "**Date Returned:** " . date('F j, Y', strtotime($return_date)) . "\n"
                . ($fine > 0 ? "**Late Fine Incurred:** Rs. " . number_format($fine, 2) . "\n\n" : "\n")
                . "Thank you for using the library!";
            EmailService::sendCustomEmail($email, $subject, $body, $inst_name);
        }
    }

    // ==========================================
    // 5. STUDENT PORTAL LIBRARY METHODS
    // ==========================================

    /**
     * Get Student Library KPIs, filtered catalog, categories, and borrow history
     */
    public static function getStudentLibraryOverview(mysqli $conn, int $student_id, int $inst_id, array $filters = []): array {
        // --- 1. KPIs ---
        $total_borrowed = 0;
        $currently_held = 0;
        $total_fines = 0.00;

        $q = $conn->query("SELECT COUNT(*) as count FROM library_transactions WHERE student_id = $student_id AND institution_id = $inst_id");
        if ($q && $row = $q->fetch_assoc()) {
            $total_borrowed = (int)$row['count'];
        }

        $q = $conn->query("SELECT COUNT(*) as count FROM library_transactions WHERE student_id = $student_id AND institution_id = $inst_id AND status = 'issued'");
        if ($q && $row = $q->fetch_assoc()) {
            $currently_held = (int)$row['count'];
        }

        $q = $conn->query("SELECT SUM(fine_amount) as fines, SUM(lost_penalty_fee) as penalties FROM library_transactions WHERE student_id = $student_id AND institution_id = $inst_id");
        if ($q && $row = $q->fetch_assoc()) {
            $total_fines = (float)($row['fines'] ?? 0.00) + (float)($row['penalties'] ?? 0.00);
        }

        // --- 2. Filtered Catalog ---
        $search = trim($filters['search'] ?? '');
        $category_filter = trim($filters['category'] ?? '');

        $where_clauses = ["institution_id = $inst_id"];
        if (!empty($search)) {
            $esc_search = $conn->real_escape_string($search);
            $where_clauses[] = "(title LIKE '%$esc_search%' OR author LIKE '%$esc_search%' OR isbn LIKE '%$esc_search%')";
        }
        if (!empty($category_filter)) {
            $esc_cat = $conn->real_escape_string($category_filter);
            $where_clauses[] = "category = '$esc_cat'";
        }

        $where_sql = implode(' AND ', $where_clauses);
        $books_res = $conn->query("SELECT id, title, author, isbn, category, location_rack, total_qty, available_qty, price FROM library_books WHERE $where_sql ORDER BY title ASC");
        $books = [];
        if ($books_res) {
            while ($b = $books_res->fetch_assoc()) {
                $books[] = $b;
            }
        }

        // --- 3. Active Reservations ---
        $active_reservations = [];
        $rq = $conn->query("SELECT book_id FROM library_reservations WHERE student_id = $student_id AND institution_id = $inst_id AND status IN ('waiting', 'notified')");
        if ($rq) {
            while ($rrow = $rq->fetch_assoc()) {
                $active_reservations[] = (int)$rrow['book_id'];
            }
        }

        // --- 4. Categories ---
        $categories_res = $conn->query("SELECT DISTINCT category FROM library_books WHERE institution_id = $inst_id AND category IS NOT NULL AND category != ''");
        $categories = [];
        if ($categories_res) {
            while ($cat_row = $categories_res->fetch_assoc()) {
                $categories[] = $cat_row['category'];
            }
        }

        // --- 5. Transaction History ---
        $history_res = $conn->query("SELECT t.*, b.title, b.isbn, b.location_rack 
                                      FROM library_transactions t 
                                      JOIN library_books b ON t.book_id = b.id 
                                      WHERE t.student_id = $student_id AND t.institution_id = $inst_id 
                                      ORDER BY t.created_at DESC");
        $history = [];
        if ($history_res) {
            while ($tx = $history_res->fetch_assoc()) {
                $history[] = $tx;
            }
        }

        return [
            'total_borrowed'      => $total_borrowed,
            'currently_held'      => $currently_held,
            'total_fines'         => $total_fines,
            'books'               => $books,
            'active_reservations' => $active_reservations,
            'categories'          => $categories,
            'history'             => $history,
            'search'              => $search,
            'category_filter'     => $category_filter
        ];
    }

    /**
     * Reserve a book for a student
     */
    public static function reserveBookForStudent(mysqli $conn, int $student_id, int $inst_id, int $book_id): array {
        if ($book_id <= 0) {
            return ['success' => false, 'message' => 'Invalid book selected.'];
        }

        $chk_stmt = $conn->prepare("SELECT id FROM library_reservations WHERE student_id = ? AND book_id = ? AND status IN ('waiting', 'notified')");
        if ($chk_stmt) {
            $chk_stmt->bind_param("ii", $student_id, $book_id);
            $chk_stmt->execute();
            $chk_res = $chk_stmt->get_result();
            if ($chk_res && $chk_res->num_rows > 0) {
                $chk_stmt->close();
                return ['success' => false, 'message' => 'You are already on the waitlist for this book.'];
            }
            $chk_stmt->close();
        }

        $stmt = $conn->prepare("INSERT INTO library_reservations (institution_id, book_id, borrower_type, student_id) VALUES (?, ?, 'student', ?)");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database error.'];
        }

        $stmt->bind_param("iii", $inst_id, $book_id, $student_id);
        if ($stmt->execute()) {
            $stmt->close();
            return ['success' => true, 'message' => 'Successfully reserved! You will be notified when it is available.'];
        } else {
            $err = $stmt->error;
            $stmt->close();
            return ['success' => false, 'message' => 'Database error: ' . $err];
        }
    }

    // ==========================================
    // 6. STAFF PORTAL LIBRARY METHODS
    // ==========================================

    /**
     * Get Staff Library KPIs, filtered catalog, categories, and borrow history
     */
    public static function getStaffLibraryOverview(mysqli $conn, int $staff_id, int $inst_id, array $filters = []): array {
        // --- 1. KPIs ---
        $total_borrowed = 0;
        $currently_held = 0;
        $total_fines = 0.00;

        $stmt1 = $conn->prepare("SELECT COUNT(*) as count FROM library_transactions WHERE staff_id = ? AND institution_id = ?");
        if ($stmt1) {
            $stmt1->bind_param("ii", $staff_id, $inst_id);
            $stmt1->execute();
            $res1 = $stmt1->get_result();
            if ($res1 && $row = $res1->fetch_assoc()) {
                $total_borrowed = (int)$row['count'];
            }
            $stmt1->close();
        }

        $stmt2 = $conn->prepare("SELECT COUNT(*) as count FROM library_transactions WHERE staff_id = ? AND institution_id = ? AND status = 'issued'");
        if ($stmt2) {
            $stmt2->bind_param("ii", $staff_id, $inst_id);
            $stmt2->execute();
            $res2 = $stmt2->get_result();
            if ($res2 && $row = $res2->fetch_assoc()) {
                $currently_held = (int)$row['count'];
            }
            $stmt2->close();
        }

        $stmt3 = $conn->prepare("SELECT SUM(fine_amount) as fines, SUM(lost_penalty_fee) as penalties FROM library_transactions WHERE staff_id = ? AND institution_id = ?");
        if ($stmt3) {
            $stmt3->bind_param("ii", $staff_id, $inst_id);
            $stmt3->execute();
            $res3 = $stmt3->get_result();
            if ($res3 && $row = $res3->fetch_assoc()) {
                $total_fines = (float)($row['fines'] ?? 0.00) + (float)($row['penalties'] ?? 0.00);
            }
            $stmt3->close();
        }

        // --- 2. Filtered Catalog ---
        $search = trim($filters['search'] ?? '');
        $category_filter = trim($filters['category'] ?? '');

        $where_clauses = ["institution_id = ?"];
        $params = [$inst_id];
        $types = "i";

        if (!empty($search)) {
            $s_term = "%$search%";
            $where_clauses[] = "(title LIKE ? OR author LIKE ? OR isbn LIKE ?)";
            $params[] = $s_term;
            $params[] = $s_term;
            $params[] = $s_term;
            $types .= "sss";
        }
        if (!empty($category_filter)) {
            $where_clauses[] = "category = ?";
            $params[] = $category_filter;
            $types .= "s";
        }

        $where_sql = implode(' AND ', $where_clauses);
        $stmt4 = $conn->prepare("SELECT title, author, isbn, category, location_rack, total_qty, available_qty, price FROM library_books WHERE $where_sql ORDER BY title ASC");
        $books = [];
        if ($stmt4) {
            $stmt4->bind_param($types, ...$params);
            $stmt4->execute();
            $books_res = $stmt4->get_result();
            if ($books_res) {
                while ($b = $books_res->fetch_assoc()) {
                    $books[] = $b;
                }
            }
            $stmt4->close();
        }

        // --- 3. Categories ---
        $categories = self::getCategories($conn, $inst_id);

        // --- 4. Transaction History ---
        $stmt5 = $conn->prepare("SELECT t.*, b.title, b.isbn, b.location_rack 
                                  FROM library_transactions t 
                                  JOIN library_books b ON t.book_id = b.id 
                                  WHERE t.staff_id = ? AND t.institution_id = ? 
                                  ORDER BY t.created_at DESC");
        $history = [];
        if ($stmt5) {
            $stmt5->bind_param("ii", $staff_id, $inst_id);
            $stmt5->execute();
            $history_res = $stmt5->get_result();
            if ($history_res) {
                while ($tx = $history_res->fetch_assoc()) {
                    $history[] = $tx;
                }
            }
            $stmt5->close();
        }

        return [
            'total_borrowed'  => $total_borrowed,
            'currently_held'  => $currently_held,
            'total_fines'     => $total_fines,
            'books'           => $books,
            'categories'      => $categories,
            'history'         => $history,
            'search'          => $search,
            'category_filter' => $category_filter
        ];
    }

    /**
     * Fetch complete analytical report data for library export & printable summary.
     */
    public static function getAnalyticalReportData(mysqli $conn, int $inst_id): array {
        $today = date('Y-m-d');
        $kpi = [
            'total_books' => 0,
            'active_loans' => 0,
            'overdue_books' => 0,
            'total_fines' => 0.00
        ];

        // 1. Total Books in catalog
        $stmt1 = $conn->prepare("SELECT SUM(total_qty) as t FROM library_books WHERE institution_id = ?");
        if ($stmt1) {
            $stmt1->bind_param("i", $inst_id);
            $stmt1->execute();
            $r1 = $stmt1->get_result()->fetch_assoc();
            if ($r1) $kpi['total_books'] = intval($r1['t'] ?? 0);
            $stmt1->close();
        }

        // 2. Active Loans
        $stmt2 = $conn->prepare("SELECT COUNT(*) as c FROM library_transactions WHERE institution_id = ? AND status = 'issued'");
        if ($stmt2) {
            $stmt2->bind_param("i", $inst_id);
            $stmt2->execute();
            $r2 = $stmt2->get_result()->fetch_assoc();
            if ($r2) $kpi['active_loans'] = intval($r2['c'] ?? 0);
            $stmt2->close();
        }

        // 3. Overdue Books
        $stmt3 = $conn->prepare("SELECT COUNT(*) as c FROM library_transactions WHERE institution_id = ? AND status = 'issued' AND due_date < ?");
        if ($stmt3) {
            $stmt3->bind_param("is", $inst_id, $today);
            $stmt3->execute();
            $r3 = $stmt3->get_result()->fetch_assoc();
            if ($r3) $kpi['overdue_books'] = intval($r3['c'] ?? 0);
            $stmt3->close();
        }

        // 4. Total Fines
        $stmt4 = $conn->prepare("SELECT SUM(fine_amount + lost_penalty_fee) as f FROM library_transactions WHERE institution_id = ?");
        if ($stmt4) {
            $stmt4->bind_param("i", $inst_id);
            $stmt4->execute();
            $r4 = $stmt4->get_result()->fetch_assoc();
            if ($r4) $kpi['total_fines'] = floatval($r4['f'] ?? 0);
            $stmt4->close();
        }

        // 5. Overdue Books List with polymorphic borrower resolution
        $overdue_list = [];
        $q_overdue = "SELECT t.id, b.title, t.due_date, t.borrower_type, 
                             COALESCE(s.name, u.name) as borrower_name
                      FROM library_transactions t
                      JOIN library_books b ON t.book_id = b.id
                      LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
                      LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
                      WHERE t.institution_id = ? AND t.status = 'issued' AND t.due_date < ?
                      ORDER BY t.due_date ASC";
        $stmt5 = $conn->prepare($q_overdue);
        if ($stmt5) {
            $stmt5->bind_param("is", $inst_id, $today);
            $stmt5->execute();
            $res5 = $stmt5->get_result();
            while ($row = $res5->fetch_assoc()) {
                $overdue_list[] = $row;
            }
            $stmt5->close();
        }

        // 6. Top 10 Most Borrowed Books
        $top_books = [];
        $q_top = "SELECT b.title, COUNT(t.id) as borrows 
                  FROM library_transactions t 
                  JOIN library_books b ON t.book_id = b.id 
                  WHERE t.institution_id = ? 
                  GROUP BY t.book_id 
                  ORDER BY borrows DESC 
                  LIMIT 10";
        $stmt6 = $conn->prepare($q_top);
        if ($stmt6) {
            $stmt6->bind_param("i", $inst_id);
            $stmt6->execute();
            $res6 = $stmt6->get_result();
            while ($row = $res6->fetch_assoc()) {
                $top_books[] = $row;
            }
            $stmt6->close();
        }

        // 7. Current Active Loans (Not Overdue)
        $active_list = [];
        $q_active = "SELECT t.id, b.title, t.issue_date, t.due_date, t.borrower_type, 
                            COALESCE(s.name, u.name) as borrower_name
                     FROM library_transactions t
                     JOIN library_books b ON t.book_id = b.id
                     LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
                     LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
                     WHERE t.institution_id = ? AND t.status = 'issued' AND t.due_date >= ?
                     ORDER BY t.due_date ASC";
        $stmt7 = $conn->prepare($q_active);
        if ($stmt7) {
            $stmt7->bind_param("is", $inst_id, $today);
            $stmt7->execute();
            $res7 = $stmt7->get_result();
            while ($row = $res7->fetch_assoc()) {
                $active_list[] = $row;
            }
            $stmt7->close();
        }

        // 8. Recent Transactions
        $recent_tx = [];
        $q_recent = "SELECT t.id, b.title, t.issue_date, t.return_date, t.status, t.borrower_type, 
                            COALESCE(s.name, u.name) as borrower_name
                     FROM library_transactions t
                     JOIN library_books b ON t.book_id = b.id
                     LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
                     LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
                     WHERE t.institution_id = ?
                     ORDER BY t.id DESC 
                     LIMIT 10";
        $stmt8 = $conn->prepare($q_recent);
        if ($stmt8) {
            $stmt8->bind_param("i", $inst_id);
            $stmt8->execute();
            $res8 = $stmt8->get_result();
            while ($row = $res8->fetch_assoc()) {
                $recent_tx[] = $row;
            }
            $stmt8->close();
        }

        return [
            'today' => $today,
            'kpi' => $kpi,
            'overdue_list' => $overdue_list,
            'top_books' => $top_books,
            'active_list' => $active_list,
            'recent_tx' => $recent_tx
        ];
    }
}

