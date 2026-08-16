<?php
require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/student_security_helpers.php');

if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'student' && (empty($_SESSION['is_demo']) || $_SESSION['is_demo'] !== true))) {
    http_response_code(403);
    die("Access Denied. Students only.");
}

// Enforce student session context
$student_id = getStudentIdForSession($conn);
if (!$student_id) {
    die("Access Denied. Student authorization required.");
}

// Fetch institution context
$check = checkInstitutionApproval($conn);
if (!$check['approved']) {
    die("Institution context error.");
}
$inst_id = $check['institution']['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reserve_book') {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Security token invalid.']);
        exit;
    }

    $book_id = intval($_POST['book_id'] ?? 0);
    if ($book_id > 0) {
        $chk_stmt = $conn->prepare("SELECT id FROM library_reservations WHERE student_id = ? AND book_id = ? AND status IN ('waiting', 'notified')");
        $chk_stmt->bind_param("ii", $student_id, $book_id);
        $chk_stmt->execute();
        $chk_res = $chk_stmt->get_result();
        if ($chk_res && $chk_res->num_rows > 0) {
            $chk_stmt->close();
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'You are already on the waitlist for this book.']);
            exit;
        }
        $chk_stmt->close();

        $stmt = $conn->prepare("INSERT INTO library_reservations (institution_id, book_id, borrower_type, student_id) VALUES (?, ?, 'student', ?)");
        $stmt->bind_param("iii", $inst_id, $book_id, $student_id);
        header('Content-Type: application/json');
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Successfully reserved! You will be emailed when it is available.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid book selected.']);
    }
    exit;
}

// --- STATS ---
$total_borrowed = 0;
$currently_held = 0;
$total_fines = 0.00;

// Total Borrows
$q = $conn->query("SELECT COUNT(*) as count FROM library_transactions WHERE student_id = $student_id AND institution_id = $inst_id");
if ($q && $row = $q->fetch_assoc()) {
    $total_borrowed = intval($row['count']);
}

// Currently Checked Out
$q = $conn->query("SELECT COUNT(*) as count FROM library_transactions WHERE student_id = $student_id AND institution_id = $inst_id AND status = 'issued'");
if ($q && $row = $q->fetch_assoc()) {
    $currently_held = intval($row['count']);
}

// Outstanding Fines & Penalties
$q = $conn->query("SELECT SUM(fine_amount) as fines, SUM(lost_penalty_fee) as penalties FROM library_transactions WHERE student_id = $student_id AND institution_id = $inst_id");
if ($q && $row = $q->fetch_assoc()) {
    $total_fines = floatval($row['fines'] ?? 0.00) + floatval($row['penalties'] ?? 0.00);
}

// --- BOOK CATALOG DISCOVERY ---
$search = trim($_GET['search'] ?? '');
$category_filter = trim($_GET['category'] ?? '');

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

// Active Reservations
$active_reservations = [];
$rq = $conn->query("SELECT book_id FROM library_reservations WHERE student_id = $student_id AND institution_id = $inst_id AND status IN ('waiting', 'notified')");
if ($rq) {
    while ($rrow = $rq->fetch_assoc()) {
        $active_reservations[] = (int)$rrow['book_id'];
    }
}

// Fetch categories for student filter list
$categories_res = $conn->query("SELECT DISTINCT category FROM library_books WHERE institution_id = $inst_id AND category IS NOT NULL AND category != ''");
$categories = [];
while ($cat_row = $categories_res->fetch_assoc()) {
    $categories[] = $cat_row['category'];
}

// --- STUDENT TRANSACTION HISTORY ---
$history_res = $conn->query("SELECT t.*, b.title, b.isbn, b.location_rack 
                              FROM library_transactions t 
                              JOIN library_books b ON t.book_id = b.id 
                              WHERE t.student_id = $student_id AND t.institution_id = $inst_id 
                              ORDER BY t.created_at DESC");
?>

<script src="assets/js/student_library.js"></script>

<div class="container-fluid p-4 student-library-page" data-csrf-token="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES); ?>">
    <!-- Header -->
    <div class="mb-4">
        <h4 class="m-0 fw-800 text-slate-800 student-library-page-title">Digital Library Portal</h4>
        <p class="text-muted small m-0">Browse physical library books, view checkout history, and monitor active due dates</p>
    </div>

    <!-- KPI Row -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="p-4 student-library-card student-library-kpi-card d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1 student-library-kpi-label">Total Borrowed</span>
                    <h3 class="m-0 fw-800 text-slate-800"><?php echo $total_borrowed; ?></h3>
                    <span class="text-muted small student-library-kpi-help">Books issued historically</span>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center student-library-kpi-icon student-library-kpi-icon-book">
                    <i class="fa-solid fa-book fs-4"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-4 student-library-card student-library-kpi-card d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1 student-library-kpi-label">Currently In Possession</span>
                    <h3 class="m-0 fw-800 text-indigo-600"><?php echo $currently_held; ?></h3>
                    <span class="text-muted small student-library-kpi-help">Due for return</span>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center student-library-kpi-icon student-library-kpi-icon-held">
                    <i class="fa-solid fa-right-left fs-4"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-4 student-library-card student-library-kpi-card d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1 student-library-kpi-label">Outstanding Fines & Penalties</span>
                    <h3 class="m-0 fw-800 <?php echo $total_fines > 0 ? 'text-danger' : 'text-success'; ?>">
                        PKR <?php echo number_format($total_fines, 2); ?>
                    </h3>
                    <span class="text-muted small student-library-kpi-help">
                        <?php echo $total_fines > 0 ? 'Action required immediately' : 'Account in good standing'; ?>
                    </span>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center student-library-kpi-icon <?php echo $total_fines > 0 ? 'student-library-kpi-icon-due' : 'student-library-kpi-icon-ok'; ?>">
                    <i class="fa-solid fa-wallet fs-4"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="student-library-tabs mb-4">
        <button class="btn library-nav-tab active" id="tabBooksBtn" data-tab="books">
            <i class="fa-solid fa-book-open me-2"></i> Browse Books & Inventory
        </button>
        <button class="btn library-nav-tab" id="tabHistoryBtn" data-tab="history">
            <i class="fa-solid fa-clock-rotate-left me-2"></i> My Borrow History (<?php echo $total_borrowed; ?>)
        </button>
    </div>

    <!-- TAB 1: BROWSE CATALOG -->
    <div id="libraryBooksSection">
        <!-- Filter bar -->
        <div class="p-3 student-library-card student-library-filter-card mb-4">
            <form id="studentLibFilter" data-ajax-self="1" class="row g-2 align-items-center">
                <div class="col-md-6 position-relative d-flex align-items-center">
                    <input type="text" id="studLibSearch" class="form-control-saas w-100 search-input-clearable" placeholder="Search book title, author, or ISBN..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="button" class="btn-search-clear" style="<?php echo empty($search) ? 'display:none;' : 'display:inline-flex;'; ?>" aria-label="Clear search"><i class="ti ti-x fas fa-times"></i></button>
                </div>
                <div class="col-md-3">
                    <select id="studLibCat" class="form-select-saas w-100">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $category_filter === $cat ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary-saas w-100 py-2">
                        Filter Catalog
                    </button>
                </div>
            </form>
        </div>

        <!-- Catalog List -->
        <div class="student-library-card student-library-table-card p-4">
            <div class="table-responsive student-library-table-scroll">
                <table class="table align-middle m-0 student-library-table">
                    <thead>
                        <tr class="text-muted uppercase">
                            <th>Book Information</th>
                            <th>ISBN</th>
                            <th>Category</th>
                            <th>Rack Location</th>
                            <th class="table-cell-center">Availability</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($books_res && $books_res->num_rows > 0): ?>
                            <?php while ($book = $books_res->fetch_assoc()): 
                                $isAvailable = $book['available_qty'] > 0;
                            ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="rounded-3 d-flex align-items-center justify-content-center student-library-book-icon">
                                                <i class="fa-solid fa-book fs-5"></i>
                                            </div>
                                            <div>
                                                <span class="fw-800 text-slate-800 d-block student-library-book-title"><?php echo htmlspecialchars($book['title']); ?></span>
                                                <span class="text-muted small">by <?php echo htmlspecialchars($book['author'] ?: 'Unknown Author'); ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="fw-700 text-slate-500 font-monospace small">
                                        <?php echo htmlspecialchars($book['isbn'] ?: '—'); ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-indigo-50 text-indigo-600 rounded-pill student-library-category-badge"><?php echo htmlspecialchars($book['category'] ?: 'General'); ?></span>
                                    </td>
                                    <td class="fw-800 text-slate-600 small">
                                        <i class="fa-solid fa-border-all me-1 text-indigo-400"></i> <?php echo htmlspecialchars($book['location_rack'] ?: 'N/A'); ?>
                                    </td>
                                    <td class="table-cell-center">
                                        <?php if ($isAvailable): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill student-library-availability-badge">
                                                <span class="status-dot bg-success me-1"></span> Available for Loan
                                            </span>
                                        <?php else: ?>
                                            <?php if (in_array($book['id'], $active_reservations)): ?>
                                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1 rounded-pill student-library-availability-badge">
                                                    <i class="fa-solid fa-clock me-1"></i> Waitlisted
                                                </span>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1 js-btn-reserve-book student-library-reserve-button" data-book-id="<?php echo (int)$book['id']; ?>">
                                                    <i class="fa-solid fa-bookmark me-1"></i> Reserve
                                                </button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center p-5 text-muted">
                                    <i class="fa-solid fa-book mb-2 student-library-empty-icon"></i>
                                    No books available in catalog matching current filters.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 2: BORROW HISTORY -->
    <div id="libraryHistorySection" class="d-none">
        <div class="student-library-card student-library-table-card p-4">
            <div class="table-responsive student-library-table-scroll">
                <table class="table align-middle m-0 student-library-table">
                    <thead>
                        <tr class="text-muted uppercase">
                            <th>Book Title</th>
                            <th>Checkout Date</th>
                            <th>Due Date</th>
                            <th>Returned On</th>
                            <th class="table-cell-center">Status</th>
                            <th class="table-cell-right">Penalties / Overdue Fees</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($history_res && $history_res->num_rows > 0): ?>
                            <?php while ($tx = $history_res->fetch_assoc()): 
                                $status = $tx['status'];
                                if ($status === 'issued' && strtotime($tx['due_date']) < time()) {
                                    $status = 'overdue';
                                }

                                $badge_class = 'bg-primary-subtle text-primary border border-primary-subtle';
                                if ($status === 'returned') $badge_class = 'bg-success-subtle text-success border border-success-subtle';
                                if ($status === 'overdue') $badge_class = 'bg-danger-subtle text-danger border border-danger-subtle';
                                if ($status === 'lost') $badge_class = 'bg-warning-subtle text-warning border border-warning-subtle';
                            ?>
                                <tr>
                                    <td>
                                        <span class="fw-800 text-slate-800 d-block small"><?php echo htmlspecialchars($tx['title']); ?></span>
                                        <span class="text-muted font-monospace small student-library-isbn">ISBN: <?php echo htmlspecialchars($tx['isbn'] ?: '—'); ?></span>
                                    </td>
                                    <td class="small fw-700 text-slate-600">
                                        <?php echo date('F j, Y', strtotime($tx['issue_date'])); ?>
                                    </td>
                                    <td class="small fw-700 text-danger">
                                        <?php echo date('F j, Y', strtotime($tx['due_date'])); ?>
                                    </td>
                                    <td class="small fw-800 text-success">
                                        <?php echo $tx['return_date'] ? date('F j, Y', strtotime($tx['return_date'])) : '—'; ?>
                                    </td>
                                    <td class="table-cell-center">
                                        <span class="badge <?php echo $badge_class; ?> px-2 py-1 rounded-pill student-library-status-badge">
                                            <?php echo $status; ?>
                                        </span>
                                    </td>
                                    <td class="fw-800 small table-cell-right <?php echo ($tx['fine_amount'] > 0 || $tx['lost_penalty_fee'] > 0) ? 'text-danger' : 'text-slate-700'; ?>">
                                        <?php 
                                            if ($tx['status'] === 'lost') {
                                                echo "PKR " . number_format($tx['lost_penalty_fee'], 2) . " (Lost Penalty)";
                                            } else {
                                                echo "PKR " . number_format($tx['fine_amount'], 2);
                                            }
                                        ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center p-5 text-muted">
                                    <i class="fa-solid fa-clock-rotate-left mb-2 student-library-empty-icon"></i>
                                    You have not checked out any books yet.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
