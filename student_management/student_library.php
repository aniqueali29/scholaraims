<?php
require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');
require_once('../includes/student_security_helpers.php');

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

<style nonce="<?php echo CSP_NONCE; ?>">
    .student-library-card {
        background: rgba(255, 255, 255, 0.7);
        backdrop-filter: blur(15px);
        border: 1px solid rgba(255, 255, 255, 0.4);
        border-radius: 20px;
        transition: all 0.3s ease;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.02);
    }
    .library-nav-tab {
        font-weight: 700;
        font-size: 0.85rem;
        color: #64748b;
        padding: 10px 20px;
        border-radius: 12px;
        transition: all 0.2s ease;
        border: 1px solid transparent;
    }
    .library-nav-tab.active {
        background: rgba(99, 102, 241, 0.1);
        color: #6366f1;
        border-color: rgba(99, 102, 241, 0.15);
    }
    .status-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        display: inline-block;
    }
    .form-control-saas,
    .form-select-saas {
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        padding: 10px 16px;
        font-size: 0.9rem;
        color: #1e293b;
        font-weight: 500;
        transition: all 0.2s ease;
        outline: none;
        box-shadow: inset 0 2px 4px rgba(0,0,0,0.01);
    }
    .form-control-saas:focus,
    .form-select-saas:focus {
        border-color: #6366f1;
        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.12);
    }
    .btn-primary-saas {
        background: #6366f1;
        color: #ffffff;
        border: none;
        border-radius: 12px;
        padding: 10px 20px;
        font-weight: 700;
        font-size: 0.9rem;
        transition: all 0.2s ease;
        box-shadow: 0 4px 10px rgba(99, 102, 241, 0.2);
    }
    .btn-primary-saas:hover {
        background: #4f46e5;
        transform: translateY(-1px);
        box-shadow: 0 6px 15px rgba(99, 102, 241, 0.3);
    }
    .btn-primary-saas:active {
        transform: translateY(0);
    }
</style>

<div class="container-fluid p-4">
    <!-- Header -->
    <div class="mb-4">
        <h4 class="m-0 fw-800 text-slate-800" style="font-size: 1.5rem; letter-spacing: -0.02em;">Digital Library Portal</h4>
        <p class="text-muted small m-0">Browse physical library books, view checkout history, and monitor active due dates</p>
    </div>

    <!-- KPI Row -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="p-4 student-library-card d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1" style="font-size: 0.65rem;">Total Borrowed</span>
                    <h3 class="m-0 fw-800 text-slate-800"><?php echo $total_borrowed; ?></h3>
                    <span class="text-muted small" style="font-size: 0.7rem;">Books issued historically</span>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: rgba(99, 102, 241, 0.08); color: #6366f1;">
                    <i class="fa-solid fa-book fs-4"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-4 student-library-card d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1" style="font-size: 0.65rem;">Currently In Possession</span>
                    <h3 class="m-0 fw-800 text-indigo-600"><?php echo $currently_held; ?></h3>
                    <span class="text-muted small" style="font-size: 0.7rem;">Due for return</span>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: rgba(79, 70, 229, 0.08); color: #4f46e5;">
                    <i class="fa-solid fa-right-left fs-4"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-4 student-library-card d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1" style="font-size: 0.65rem;">Outstanding Fines & Penalties</span>
                    <h3 class="m-0 fw-800 <?php echo $total_fines > 0 ? 'text-danger' : 'text-success'; ?>">
                        PKR <?php echo number_format($total_fines, 2); ?>
                    </h3>
                    <span class="text-muted small" style="font-size: 0.7rem;">
                        <?php echo $total_fines > 0 ? 'Action required immediately' : 'Account in good standing'; ?>
                    </span>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: <?php echo $total_fines > 0 ? 'rgba(239, 68, 68, 0.08)' : 'rgba(16, 185, 129, 0.08)'; ?>; color: <?php echo $total_fines > 0 ? '#ef4444' : '#10b981'; ?>;">
                    <i class="fa-solid fa-wallet fs-4"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="d-flex gap-2 mb-4">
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
        <div class="p-3 student-library-card mb-4" style="background: rgba(255, 255, 255, 0.85);">
            <form id="studentLibFilter" data-ajax-self="1" class="row g-2 align-items-center">
                <div class="col-md-6 position-relative">
                    <input type="text" id="studLibSearch" class="form-control-saas w-100" placeholder="Search book title, author, or ISBN..." value="<?php echo htmlspecialchars($search); ?>">
                    <i class="fa-solid fa-magnifying-glass position-absolute text-muted" style="right: 20px; top: 50%; transform: translateY(-50%);"></i>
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
        <div class="student-library-card p-4" style="background: rgba(255, 255, 255, 0.85);">
            <div class="table-responsive">
                <table class="table align-middle m-0">
                    <thead>
                        <tr class="text-muted uppercase" style="font-size: 0.7rem; font-weight: 700; border-bottom: 2px solid #f1f5f9;">
                            <th style="padding: 15px 10px;">Book Information</th>
                            <th style="padding: 15px 10px;">ISBN</th>
                            <th style="padding: 15px 10px;">Category</th>
                            <th style="padding: 15px 10px;">Rack Location</th>
                            <th style="padding: 15px 10px; text-align: center;">Availability</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($books_res && $books_res->num_rows > 0): ?>
                            <?php while ($book = $books_res->fetch_assoc()): 
                                $isAvailable = $book['available_qty'] > 0;
                            ?>
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 15px 10px;">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 40px; height: 46px; background: rgba(99, 102, 241, 0.05); color: #6366f1; border: 1px solid rgba(99, 102, 241, 0.1);">
                                                <i class="fa-solid fa-book fs-5"></i>
                                            </div>
                                            <div>
                                                <span class="fw-800 text-slate-800 d-block" style="font-size: 0.9rem;"><?php echo htmlspecialchars($book['title']); ?></span>
                                                <span class="text-muted small">by <?php echo htmlspecialchars($book['author'] ?: 'Unknown Author'); ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="padding: 15px 10px;" class="fw-700 text-slate-500 font-monospace small">
                                        <?php echo htmlspecialchars($book['isbn'] ?: '—'); ?>
                                    </td>
                                    <td style="padding: 15px 10px;">
                                        <span class="badge bg-indigo-50 text-indigo-600 rounded-pill" style="font-size: 0.65rem; font-weight: 700;"><?php echo htmlspecialchars($book['category'] ?: 'General'); ?></span>
                                    </td>
                                    <td style="padding: 15px 10px;" class="fw-800 text-slate-600 small">
                                        <i class="fa-solid fa-border-all me-1 text-indigo-400"></i> <?php echo htmlspecialchars($book['location_rack'] ?: 'N/A'); ?>
                                    </td>
                                    <td style="padding: 15px 10px; text-align: center;">
                                        <?php if ($isAvailable): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill" style="font-size: 0.7rem; font-weight: 800;">
                                                <span class="status-dot bg-success me-1"></span> Available for Loan
                                            </span>
                                        <?php else: ?>
                                            <?php if (in_array($book['id'], $active_reservations)): ?>
                                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1 rounded-pill" style="font-size: 0.7rem; font-weight: 800;">
                                                    <i class="fa-solid fa-clock me-1"></i> Waitlisted
                                                </span>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1 js-btn-reserve-book" data-book-id="<?php echo (int)$book['id']; ?>" style="font-size: 0.7rem; font-weight: 800; border-width: 2px; box-shadow: 0 4px 10px rgba(99, 102, 241, 0.1);">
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
                                    <i class="fa-solid fa-book mb-2" style="font-size: 3rem; display: block; opacity: 0.3;"></i>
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
        <div class="student-library-card p-4" style="background: rgba(255, 255, 255, 0.85);">
            <div class="table-responsive">
                <table class="table align-middle m-0">
                    <thead>
                        <tr class="text-muted uppercase" style="font-size: 0.7rem; font-weight: 700; border-bottom: 2px solid #f1f5f9;">
                            <th style="padding: 15px 10px;">Book Title</th>
                            <th style="padding: 15px 10px;">Checkout Date</th>
                            <th style="padding: 15px 10px;">Due Date</th>
                            <th style="padding: 15px 10px;">Returned On</th>
                            <th style="padding: 15px 10px; text-align: center;">Status</th>
                            <th style="padding: 15px 10px; text-align: right;">Penalties / Overdue Fees</th>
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
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 15px 10px;">
                                        <span class="fw-800 text-slate-800 d-block small"><?php echo htmlspecialchars($tx['title']); ?></span>
                                        <span class="text-muted font-monospace small" style="font-size: 0.75rem;">ISBN: <?php echo htmlspecialchars($tx['isbn'] ?: '—'); ?></span>
                                    </td>
                                    <td style="padding: 15px 10px;" class="small fw-700 text-slate-600">
                                        <?php echo date('F j, Y', strtotime($tx['issue_date'])); ?>
                                    </td>
                                    <td style="padding: 15px 10px;" class="small fw-700 text-danger">
                                        <?php echo date('F j, Y', strtotime($tx['due_date'])); ?>
                                    </td>
                                    <td style="padding: 15px 10px;" class="small fw-800 text-success">
                                        <?php echo $tx['return_date'] ? date('F j, Y', strtotime($tx['return_date'])) : '—'; ?>
                                    </td>
                                    <td style="padding: 15px 10px; text-align: center;">
                                        <span class="badge <?php echo $badge_class; ?> px-2 py-1 rounded-pill" style="font-size: 0.7rem; font-weight: 800; text-transform: uppercase;">
                                            <?php echo $status; ?>
                                        </span>
                                    </td>
                                    <td style="padding: 15px 10px; text-align: right;" class="fw-800 small <?php echo ($tx['fine_amount'] > 0 || $tx['lost_penalty_fee'] > 0) ? 'text-danger' : 'text-slate-700'; ?>">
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
                                    <i class="fa-solid fa-clock-rotate-left mb-2" style="font-size: 3rem; display: block; opacity: 0.3;"></i>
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

<script>
    function switchLibraryTab(tab) {
        $('.library-nav-tab').removeClass('active');
        if (tab === 'books') {
            $('#tabBooksBtn').addClass('active');
            $('#libraryBooksSection').removeClass('d-none');
            $('#libraryHistorySection').addClass('d-none');
        } else {
            $('#tabHistoryBtn').addClass('active');
            $('#libraryBooksSection').addClass('d-none');
            $('#libraryHistorySection').removeClass('d-none');
        }
    }

    function applyStudentLibFilters() {
        const search = encodeURIComponent($('#studLibSearch').val());
        const cat = encodeURIComponent($('#studLibCat').val());
        loadModule('student_library.php?search=' + search + '&category=' + cat);
    }

    function reserveBook(bookId) {
        if (!confirm('Are you sure you want to reserve this book? You will receive an email when it is ready to pick up.')) return;
        $.ajax({
            url: 'student_library.php',
            type: 'POST',
            data: { action: 'reserve_book', book_id: bookId },
            dataType: 'json',
            success: function(res) {
                if (res.success) {
                    window.showToast(res.message, 'success');
                    setTimeout(() => { loadModule('student_library.php'); }, 600);
                } else {
                    window.showToast(res.message, 'error');
                }
            },
            error: function() {
                window.showToast('System Error: Unable to reserve book', 'error');
            }
        });
    }

    document.getElementById('tabBooksBtn')?.addEventListener('click', function() {
        if (typeof switchLibraryTab === 'function') switchLibraryTab('books');
    });
    document.getElementById('tabHistoryBtn')?.addEventListener('click', function() {
        if (typeof switchLibraryTab === 'function') switchLibraryTab('history');
    });

    document.getElementById('studentLibFilter')?.addEventListener('submit', function(e) {
        e.preventDefault();
        if (typeof applyStudentLibFilters === 'function') applyStudentLibFilters();
    });

    document.addEventListener('click', function(e) {
        const resBtn = e.target.closest('.js-btn-reserve-book[data-book-id]');
        if (resBtn) {
            const bookId = parseInt(resBtn.dataset.bookId);
            if (bookId && typeof reserveBook === 'function') reserveBook(bookId);
        }
    });
</script>
