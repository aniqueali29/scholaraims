<?php
require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');

$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

function libraryBooksJson($payload, $code = 200) {
    if (ob_get_level()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        libraryBooksJson(['success' => false, 'message' => 'Authentication required.'], 401);
    }
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
    exit;
}

if (!checkPermission('library')) {
    if ($isAjax || $_SERVER['REQUEST_METHOD'] === 'POST') {
        libraryBooksJson(['success' => false, 'message' => 'Access denied.'], 403);
    }
    echo "<div class='alert alert-danger'>Access denied.</div>";
    exit;
}

// --- ACTION HANDLERS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($isAjax) {
        ob_clean();
        header('Content-Type: application/json');
    }

    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        libraryBooksJson(['success' => false, 'message' => 'Security token invalid.'], 403);
    }

    $action = $_POST['action'];

    // 1. ADD BOOK
    if ($action === 'add_book') {
        $title = trim($_POST['title'] ?? '');
        $author = trim($_POST['author'] ?? '');
        $isbn = trim($_POST['isbn'] ?? '');
        $publisher = trim($_POST['publisher'] ?? '');
        $publish_year = trim($_POST['publish_year'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $location = trim($_POST['location_rack'] ?? '');
        $qty = intval($_POST['total_qty'] ?? 1);
        $book_source = trim($_POST['book_source'] ?? '');
        $source_detail = trim($_POST['source_detail'] ?? '');
        $price = floatval($_POST['price'] ?? 0.00);

        if (empty($title)) {
            echo json_encode(['success' => false, 'message' => 'Book Title is required.']);
            exit;
        }
        if (!empty($book_source) && empty($source_detail)) {
            echo json_encode(['success' => false, 'message' => 'Please fill in the source detail field.']);
            exit;
        }

        $stmt = $conn->prepare("INSERT INTO library_books (institution_id, title, author, isbn, publisher, publish_year, category, location_rack, total_qty, available_qty, book_source, source_detail, price) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssssssiissd", $inst_id, $title, $author, $isbn, $publisher, $publish_year, $category, $location, $qty, $qty, $book_source, $source_detail, $price);

        if ($stmt->execute()) {
            logAdminAction($conn, $inst_id, $_SESSION['email'] ?? 'Unknown Admin', "LIBRARY_BOOK_ADD", "Added book: '$title' by $author (Qty: $qty)");
            echo json_encode(['success' => true, 'message' => 'Book added to catalog successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
        exit;
    }

    // 2. EDIT BOOK
    if ($action === 'edit_book') {
        $book_id = intval($_POST['id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $author = trim($_POST['author'] ?? '');
        $isbn = trim($_POST['isbn'] ?? '');
        $publisher = trim($_POST['publisher'] ?? '');
        $publish_year = trim($_POST['publish_year'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $location = trim($_POST['location_rack'] ?? '');
        $total_qty = intval($_POST['total_qty'] ?? 1);
        $book_source = trim($_POST['book_source'] ?? '');
        $source_detail = trim($_POST['source_detail'] ?? '');
        $price = floatval($_POST['price'] ?? 0.00);

        if (empty($title) || $book_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Book ID and Title are required.']);
            exit;
        }
        if (!empty($book_source) && empty($source_detail)) {
            echo json_encode(['success' => false, 'message' => 'Please fill in the source detail field.']);
            exit;
        }

        // Fetch current quantities to safely adjust available_qty
        $q_stmt = $conn->prepare("SELECT total_qty, available_qty FROM library_books WHERE id = ? AND institution_id = ?");
        $q_stmt->bind_param("ii", $book_id, $inst_id);
        $q_stmt->execute();
        $book_meta = $q_stmt->get_result()->fetch_assoc();
        $q_stmt->close();

        if (!$book_meta) {
            echo json_encode(['success' => false, 'message' => 'Book not found.']);
            exit;
        }

        $diff = $total_qty - $book_meta['total_qty'];
        $new_available = $book_meta['available_qty'] + $diff;

        if ($new_available < 0) {
            echo json_encode(['success' => false, 'message' => 'Cannot reduce quantity: Books currently checked out exceeds new limit.']);
            exit;
        }

        $stmt = $conn->prepare("UPDATE library_books SET title = ?, author = ?, isbn = ?, publisher = ?, publish_year = ?, category = ?, location_rack = ?, total_qty = ?, available_qty = ?, book_source = ?, source_detail = ?, price = ? WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("sssssssiissdii", $title, $author, $isbn, $publisher, $publish_year, $category, $location, $total_qty, $new_available, $book_source, $source_detail, $price, $book_id, $inst_id);

        if ($stmt->execute()) {
            logAdminAction($conn, $inst_id, $_SESSION['email'] ?? 'Unknown Admin', "LIBRARY_BOOK_EDIT", "Updated book ID: $book_id ($title)");
            echo json_encode(['success' => true, 'message' => 'Book details updated successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
        exit;
    }

    // 3. DELETE BOOK
    if ($action === 'delete_book') {
        $book_id = intval($_POST['id'] ?? 0);

        if ($book_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid Book ID.']);
            exit;
        }

        // Check active borrows
        $chk_stmt = $conn->prepare("SELECT COUNT(*) as count FROM library_transactions WHERE book_id = ? AND status = 'issued'");
        $chk_stmt->bind_param("i", $book_id);
        $chk_stmt->execute();
        $res = $chk_stmt->get_result()->fetch_assoc();
        $chk_stmt->close();

        if ($res['count'] > 0) {
            echo json_encode(['success' => false, 'message' => 'Cannot delete book: There are currently active borrow logs for this book.']);
            exit;
        }

        $stmt = $conn->prepare("DELETE FROM library_books WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $book_id, $inst_id);

        if ($stmt->execute()) {
            logAdminAction($conn, $inst_id, $_SESSION['email'] ?? 'Unknown Admin', "LIBRARY_BOOK_DELETE", "Deleted book ID: $book_id");
            echo json_encode(['success' => true, 'message' => 'Book deleted from catalog successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
        }
        $stmt->close();
        exit;
    }
}

// --- CATALOG DATA & STATISTICS ---
// 1. Stats
$stats = [
    'total_books' => 0,
    'total_titles' => 0,
    'issued' => 0,
    'overdue' => 0,
    'lost' => 0
];

// Title/Book count
$totals_res = $conn->query("SELECT COUNT(*) as titles, SUM(total_qty) as copies FROM library_books WHERE institution_id = $inst_id");
if ($totals_res && $row = $totals_res->fetch_assoc()) {
    $stats['total_titles'] = intval($row['titles']);
    $stats['total_books'] = intval($row['copies'] ?? 0);
}

// Issued count
$issued_res = $conn->query("SELECT COUNT(*) as count FROM library_transactions WHERE institution_id = $inst_id AND status = 'issued'");
if ($issued_res && $row = $issued_res->fetch_assoc()) {
    $stats['issued'] = intval($row['count']);
}

// Overdue count
$overdue_res = $conn->query("SELECT COUNT(*) as count FROM library_transactions WHERE institution_id = $inst_id AND status = 'issued' AND due_date < CURRENT_DATE()");
if ($overdue_res && $row = $overdue_res->fetch_assoc()) {
    $stats['overdue'] = intval($row['count']);
}

// Lost count
$stmt_lost = $conn->prepare("SELECT COUNT(*) as count FROM library_transactions WHERE institution_id = ? AND status = 'lost'");
$stmt_lost->bind_param("i", $inst_id);
$stmt_lost->execute();
$lost_res = $stmt_lost->get_result();
if ($lost_res && $row = $lost_res->fetch_assoc()) {
    $stats['lost'] = intval($row['count']);
}

// 2. Fetch Books with Search filter and Pagination
$search = trim($_GET['search'] ?? '');
$category_filter = trim($_GET['category'] ?? '');

$where_clauses = ["institution_id = ?"];
$types = "i";
$params = [$inst_id];

if (!empty($search)) {
    $where_clauses[] = "(title LIKE ? OR author LIKE ? OR isbn LIKE ? OR donated_by LIKE ?)";
    $like_search = '%' . $search . '%';
    $types .= "ssss";
    $params[] = $like_search;
    $params[] = $like_search;
    $params[] = $like_search;
    $params[] = $like_search;
}
if (!empty($category_filter)) {
    $where_clauses[] = "category = ?";
    $types .= "s";
    $params[] = $category_filter;
}

$where_sql = implode(' AND ', $where_clauses);

// Pagination Setup
$allowed_limits = [10, 25, 50, 100, 250];
$books_per_page = in_array((int)($_GET['per_page'] ?? 25), $allowed_limits) ? (int)($_GET['per_page'] ?? 25) : 25;
$books_page     = max(1, (int)($_GET['page'] ?? 1));
$books_offset   = ($books_page - 1) * $books_per_page;

$stmt_cnt = $conn->prepare("SELECT COUNT(*) as total FROM library_books WHERE $where_sql");
$stmt_cnt->bind_param($types, ...$params);
$stmt_cnt->execute();
$q_count = $stmt_cnt->get_result();
$books_total = ($q_count && $r = $q_count->fetch_assoc()) ? (int)$r['total'] : 0;
$books_total_pages = max(1, (int)ceil($books_total / $books_per_page));

$stmt_books = $conn->prepare("SELECT * FROM library_books WHERE $where_sql ORDER BY title ASC LIMIT ? OFFSET ?");
$types_b = $types . "ii";
$params_b = array_merge($params, [$books_per_page, $books_offset]);
$stmt_books->bind_param($types_b, ...$params_b);
$stmt_books->execute();
$books_res = $stmt_books->get_result();

// Fetch categories for filter dropdown
$stmt_cat = $conn->prepare("SELECT DISTINCT category FROM library_books WHERE institution_id = ? AND category IS NOT NULL AND category != ''");
$stmt_cat->bind_param("i", $inst_id);
$stmt_cat->execute();
$categories_res = $stmt_cat->get_result();
$categories = [];
while ($cat_row = $categories_res->fetch_assoc()) {
    $categories[] = $cat_row['category'];
}
?>

<!-- Dynamic CSS Theme Variables and Glassmorphism Layout -->
<style nonce="<?php echo CSP_NONCE; ?>">
    .library-stat-card {
        background: rgba(255, 255, 255, 0.7);
        backdrop-filter: blur(15px);
        border: 1px solid rgba(255, 255, 255, 0.4);
        border-radius: 20px;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03);
    }
    .library-badge {
        font-weight: 700;
        font-size: 0.75rem;
        padding: 5px 12px;
        border-radius: 30px;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }
    .badge-available {
        background: rgba(16, 185, 129, 0.1);
        color: #10b981;
    }
    .badge-out {
        background: rgba(239, 68, 68, 0.1);
        color: #ef4444;
    }
    .custom-table-container {
        background: rgba(255, 255, 255, 0.85);
        backdrop-filter: blur(20px);
        border: 1px solid rgba(255, 255, 255, 0.5);
        border-radius: 24px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.02);
    }
</style>

<div class="container-fluid p-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="m-0 fw-800 text-slate-800" style="font-size: 1.6rem; letter-spacing: -0.02em;">Library Inventory</h4>
            <p class="text-muted small m-0">Catalog, track, and manage school books and resources</p>
        </div>
        <div>
            <button class="btn btn-primary-saas px-4 py-2" id="btnAddBook">
                <i class="ti ti-plus me-2 fs-5"></i> Add New Book
            </button>
        </div>
    </div>

    <!-- KPI Row -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="p-4 library-stat-card d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1" style="font-size: 0.65rem;">Total Books</span>
                    <h3 class="m-0 fw-800 text-slate-800"><?php echo $stats['total_books']; ?></h3>
                    <span class="text-muted small" style="font-size: 0.7rem;"><?php echo $stats['total_titles']; ?> unique titles</span>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(99, 102, 241, 0.1); color: #6366f1;">
                    <i class="ti ti-books fs-4"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="p-4 library-stat-card d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1" style="font-size: 0.65rem;">Currently Borrowed</span>
                    <h3 class="m-0 fw-800 text-indigo-600"><?php echo $stats['issued']; ?></h3>
                    <span class="text-muted small" style="font-size: 0.7rem;">Active book loans</span>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(79, 70, 229, 0.1); color: #4f46e5;">
                    <i class="ti ti-arrows-left-right fs-4"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="p-4 library-stat-card d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1" style="font-size: 0.65rem;">Overdue Returns</span>
                    <h3 class="m-0 fw-800 text-danger"><?php echo $stats['overdue']; ?></h3>
                    <span class="text-muted small" style="font-size: 0.7rem;">Exceeded deadline</span>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(239, 68, 68, 0.1); color: #ef4444;">
                    <i class="ti ti-alert-triangle fs-4"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="p-4 library-stat-card d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1" style="font-size: 0.65rem;">Lost Books</span>
                    <h3 class="m-0 fw-800 text-warning"><?php echo $stats['lost']; ?></h3>
                    <span class="text-muted small" style="font-size: 0.7rem;">Penalty logs tracked</span>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; background: rgba(245, 158, 11, 0.1); color: #f59e0b;">
                    <i class="ti ti-circle-x fs-4"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="p-3 custom-table-container mb-4">
        <form method="GET" action="" id="libraryFilterForm" data-ajax-self="1" class="row g-2 align-items-center">
            <div class="col-md-5 position-relative">
                <input type="text" id="libSearch" class="form-control-saas w-100" placeholder="Search by Book Title, Author, ISBN or Donor..." value="<?php echo htmlspecialchars($search); ?>">
                <i class="ti ti-search position-absolute text-muted" style="right: 20px; top: 50%; transform: translateY(-50%);"></i>
            </div>
            <div class="col-md-3">
                <select id="libCategory" class="form-select-saas w-100">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $category_filter === $cat ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cat); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary-saas w-100 py-2">
                    <i class="ti ti-filter me-1"></i> Filter
                </button>
            </div>
            <div class="col-md-2">
                <button type="button" id="btnResetLibraryFilters" class="btn btn-light w-100 py-2 fw-700" style="border-radius: 10px; border: 1px solid #e2e8f0;">
                    Reset
                </button>
            </div>
        </form>
    </div>

    <!-- Catalog Table Container -->
    <div class="custom-table-container p-4">
        <div class="table-responsive">
            <table class="table align-middle m-0">
                <thead>
                    <tr class="text-muted uppercase" style="font-size: 0.7rem; font-weight: 700; border-bottom: 2px solid #f1f5f9;">
                        <th style="padding: 15px 10px;">Book Details</th>
                        <th style="padding: 15px 10px;">ISBN</th>
                        <th style="padding: 15px 10px;">Publisher / Year / Category</th>
                        <th style="padding: 15px 10px;">Rack Location</th>
                        <th style="padding: 15px 10px;">Source</th>
                        <th style="padding: 15px 10px; text-align: center;">Stock Status</th>
                        <th style="padding: 15px 10px; text-align: right;">Price (PKR)</th>
                        <th style="padding: 15px 10px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($books_res && $books_res->num_rows > 0): ?>
                        <?php while ($book = $books_res->fetch_assoc()): ?>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 15px 10px;">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 44px; height: 50px; background: rgba(99, 102, 241, 0.05); color: #6366f1; border: 1px solid rgba(99, 102, 241, 0.1);">
                                            <i class="ti ti-book-2 fs-4"></i>
                                        </div>
                                        <div>
                                            <span class="fw-800 text-slate-800 d-block" style="font-size: 0.95rem;"><?php echo htmlspecialchars($book['title']); ?></span>
                                            <span class="text-muted small">by <?php echo htmlspecialchars($book['author'] ?: 'Unknown Author'); ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td style="padding: 15px 10px;" class="fw-700 text-slate-500 font-monospace small">
                                    <?php echo htmlspecialchars($book['isbn'] ?: 'N/A'); ?>
                                </td>
                                <td style="padding: 15px 10px;">
                                    <span class="fw-700 text-slate-700 d-block small"><?php echo htmlspecialchars($book['publisher'] ?: 'N/A'); ?></span>
                                    <?php if (!empty($book['publish_year'])): ?>
                                    <span class="text-muted small d-block" style="font-size: 0.7rem;"><i class="ti ti-calendar-event me-1"></i><?php echo htmlspecialchars($book['publish_year']); ?></span>
                                    <?php endif; ?>
                                    <span class="badge bg-indigo-50 text-indigo-600 rounded-pill mt-1" style="font-size: 0.65rem; font-weight: 700;"><?php echo htmlspecialchars($book['category'] ?: 'General'); ?></span>
                                </td>
                                <td style="padding: 15px 10px;" class="fw-800 text-slate-600 small">
                                    <i class="ti ti-layout-grid me-1 text-indigo-400"></i> <?php echo htmlspecialchars($book['location_rack'] ?: 'N/A'); ?>
                                </td>
                                <td style="padding: 15px 10px;">
                                    <?php if (!empty($book['book_source'])): ?>
                                        <?php
                                            $srcColors = ['Donated'=>'#10b981','Purchased'=>'#3b82f6','Sponsored'=>'#8b5cf6','Gifted'=>'#f59e0b','Other'=>'#64748b'];
                                            $srcColor = $srcColors[$book['book_source']] ?? '#64748b';
                                        ?>
                                        <span class="badge rounded-pill fw-700 mb-1" style="font-size:0.65rem; background:<?php echo $srcColor; ?>20; color:<?php echo $srcColor; ?>; border:1px solid <?php echo $srcColor; ?>40;">
                                            <?php echo htmlspecialchars($book['book_source']); ?>
                                        </span>
                                        <?php if (!empty($book['source_detail'])): ?>
                                        <span class="text-slate-600 small d-block" style="font-size:0.75rem;"><?php echo htmlspecialchars($book['source_detail']); ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 15px 10px; text-align: center;">
                                    <span class="library-badge <?php echo $book['available_qty'] > 0 ? 'badge-available' : 'badge-out'; ?>">
                                        <?php echo $book['available_qty']; ?> / <?php echo $book['total_qty']; ?> Left
                                    </span>
                                </td>
                                <td style="padding: 15px 10px; text-align: right;" class="fw-800 text-slate-800 small">
                                    <?php echo number_format($book['price'], 2); ?>
                                </td>
                                <td style="padding: 15px 10px; text-align: right;">
                                    <div class="d-flex align-items-center justify-content-end gap-2">
                                        <button class="btn btn-sm btn-light-primary rounded-circle js-btn-edit-book" style="width: 32px; height: 32px; padding: 0; display: inline-flex; align-items: center; justify-content: center;" data-book="<?php echo htmlspecialchars(json_encode($book)); ?>" title="Edit details">
                                            <i class="ti ti-edit"></i>
                                        </button>
                                        <button class="btn btn-sm btn-light-danger rounded-circle js-btn-delete-book" style="width: 32px; height: 32px; padding: 0; display: inline-flex; align-items: center; justify-content: center;" data-book-id="<?php echo (int)$book['id']; ?>" title="Delete book">
                                            <i class="ti ti-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="text-center p-5 text-muted">
                                <i class="ti ti-books mb-2" style="font-size: 3rem; display: block; opacity: 0.3;"></i>
                                No books found matching the filter criteria.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($books_total > 0): ?>
        <div class="px-4 py-3 border-top d-flex align-items-center justify-content-between flex-wrap gap-2" style="background: #f8fafc; border-radius: 0 0 24px 24px; margin: 1.5rem -1.5rem -1.5rem -1.5rem;">
            <div class="d-flex align-items-center gap-2">
                <span class="text-slate-500 fw-600" style="font-size: 0.78rem;">
                    Showing <?php echo (int)($books_offset + 1); // nosemgrep ?>–<?php echo (int)min($books_offset + $books_per_page, $books_total); // nosemgrep ?> of <?php echo (int)$books_total; // nosemgrep ?>
                </span>
                <span class="text-slate-300">|</span>
                <div class="d-flex align-items-center gap-1">
                    <span class="text-slate-500 fw-600" style="font-size: 0.78rem;">Per Page:</span>
                    <select id="booksPerPage" class="form-select-saas py-1 px-2 text-slate-700 fw-600 border-slate-200" style="font-size: 0.75rem; width: auto; height: auto; min-width: 65px; border-radius: 8px;">
                        <?php foreach ($allowed_limits as $limit): ?>
                            <option value="<?php echo (int)$limit; ?>" <?php echo $limit === $books_per_page ? 'selected' : ''; ?>><?php echo (int)$limit; // nosemgrep ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <?php if ($books_total_pages > 1): ?>
            <div class="d-flex gap-1">
                <?php if ($books_page > 1): ?>
                    <button data-page="1" class="btn btn-sm btn-light rounded-2 fw-600 js-btn-books-page" style="font-size: 0.75rem;"><i class="ti ti-chevrons-left"></i></button>
                    <button data-page="<?php echo (int)($books_page - 1); // nosemgrep ?>" class="btn btn-sm btn-light rounded-2 fw-600 js-btn-books-page" style="font-size: 0.75rem;"><i class="ti ti-chevron-left"></i></button>
                <?php endif; ?>
                <?php 
                    $start_p = max(1, $books_page - 2);
                    $end_p   = min($books_total_pages, $books_page + 2);
                    for ($p = $start_p; $p <= $end_p; $p++): 
                ?>
                    <button data-page="<?php echo (int)$p; // nosemgrep ?>"
                       class="btn btn-sm rounded-2 fw-700 js-btn-books-page <?php echo $p === $books_page ? 'btn-primary' : 'btn-light'; ?>"
                       style="font-size: 0.75rem; <?php echo $p === $books_page ? 'background:#4f46e5; border-color:#4f46e5; color: #fff;' : ''; ?>">
                        <?php echo (int)$p; // nosemgrep ?>
                    </button>
                <?php endfor; ?>
                <?php if ($books_page < $books_total_pages): ?>
                    <button data-page="<?php echo (int)($books_page + 1); // nosemgrep ?>" class="btn btn-sm btn-light rounded-2 fw-600 js-btn-books-page" style="font-size: 0.75rem;"><i class="ti ti-chevron-right"></i></button>
                    <button data-page="<?php echo (int)$books_total_pages; // nosemgrep ?>" class="btn btn-sm btn-light rounded-2 fw-600 js-btn-books-page" style="font-size: 0.75rem;"><i class="ti ti-chevrons-right"></i></button>
                <?php endif; ?>

            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ADD/EDIT BOOK MODAL -->
<div class="modal fade" id="bookModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius: 24px; border: none; box-shadow: 0 20px 40px rgba(0,0,0,0.1);">
            <div class="modal-header px-4 py-3 border-bottom d-flex align-items-center justify-content-between">
                <h5 class="modal-title fw-800 text-slate-800" id="bookModalTitle">Add New Book</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="bookForm" data-ajax-self="1">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" id="bookAction" value="add_book">
                <input type="hidden" name="id" id="bookId" value="">
                
                <div class="modal-body p-4 row g-3">
                    <div class="col-md-8">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Book Title *</label>
                        <input type="text" name="title" id="bookTitle" class="form-control-saas" required placeholder="e.g. Master Applied Physics">
                    </div>
                    <div class="col-md-4">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">ISBN / Barcode</label>
                        <input type="text" name="isbn" id="bookIsbn" class="form-control-saas" placeholder="e.g. 978-3-16-148410-0">
                    </div>
                    
                    <div class="col-md-6">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Author</label>
                        <input type="text" name="author" id="bookAuthor" class="form-control-saas" placeholder="e.g. Stephen Hawking">
                    </div>
                    <div class="col-md-4">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Publisher</label>
                        <input type="text" name="publisher" id="bookPublisher" class="form-control-saas" placeholder="e.g. Oxford Press">
                    </div>
                    <div class="col-md-2">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Publish Year</label>
                        <input type="number" name="publish_year" id="bookPublishYear" class="form-control-saas" placeholder="e.g. 2023" min="1800" max="2100">
                    </div>
                    
                    <div class="col-md-4">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Category / Genre</label>
                        <input type="text" name="category" id="bookCategory" class="form-control-saas" placeholder="e.g. Physics, Novel">
                    </div>
                    <div class="col-md-4">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Rack / Shelf Location</label>
                        <input type="text" name="location_rack" id="bookLocation" class="form-control-saas" placeholder="e.g. Shelf A-3">
                    </div>
                    <div class="col-md-4">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Book Value / Price (PKR)</label>
                        <input type="number" name="price" id="bookPrice" class="form-control-saas" step="0.01" min="0" value="0.00">
                    </div>

                    <div class="col-md-6">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Quantity (Copies) *</label>
                        <input type="number" name="total_qty" id="bookQty" class="form-control-saas" min="1" value="1" required>
                    </div>
                    <div class="col-md-6">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1">Source</label>
                        <select name="book_source" id="bookSource" class="form-select-saas w-100">
                            <option value="">— Select Source —</option>
                            <option value="Donated">Donated</option>
                            <option value="Purchased">Purchased</option>
                            <option value="Sponsored">Sponsored</option>
                            <option value="Gifted">Gifted</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div class="col-md-6" id="sourceDetailWrap" style="display:none;">
                        <label class="small fw-700 text-slate-500 text-uppercase d-block mb-1" id="sourceDetailLabel">Detail</label>
                        <input type="text" name="source_detail" id="bookSourceDetail" class="form-control-saas" placeholder="">
                    </div>
                </div>
                <div class="modal-footer px-4 py-3 border-top">
                    <button type="button" class="btn btn-light font-weight-bold" data-bs-dismiss="modal" style="border-radius: 10px;">Close</button>
                    <button type="submit" class="btn btn-primary-saas px-4 py-2" id="saveBookBtn">Save Details</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function applyLibraryFilters(page = 1) {
        const search = encodeURIComponent($('#libSearch').val());
        const cat = encodeURIComponent($('#libCategory').val());
        const perPage = $('#booksPerPage').val() || 25;
        loadModule('library_books.php?search=' + search + '&category=' + cat + '&page=' + page + '&per_page=' + perPage);
    }

    function resetLibraryFilters() {
        loadModule('library_books.php');
    }

    function changeBooksPage(page) {
        applyLibraryFilters(page);
    }

    function changeBooksPerPage() {
        applyLibraryFilters(1);
    }

    function openAddBookModal() {
        $('#bookForm')[0].reset();
        $('#sourceDetailWrap').hide();
        $('#bookSourceDetail').prop('required', false);
        $('#bookAction').val('add_book');
        $('#bookId').val('');
        $('#bookModalTitle').text('Add New Book');
        $('#bookQty').prop('readonly', false);
        $('#bookModal').modal('show');
    }

    function openEditBookModal(book) {
        $('#bookForm')[0].reset();
        $('#sourceDetailWrap').hide();
        $('#bookSourceDetail').prop('required', false);
        $('#bookAction').val('edit_book');
        $('#bookId').val(book.id);
        $('#bookTitle').val(book.title);
        $('#bookAuthor').val(book.author);
        $('#bookIsbn').val(book.isbn);
        $('#bookPublisher').val(book.publisher);
        $('#bookPublishYear').val(book.publish_year || '');
        $('#bookCategory').val(book.category);
        $('#bookLocation').val(book.location_rack);
        $('#bookQty').val(book.total_qty);
        $('#bookPrice').val(book.price);
        $('#bookSource').val(book.book_source || '');
        if (book.book_source) {
            onBookSourceChange();
            $('#bookSourceDetail').val(book.source_detail || '');
        }
        $('#bookModalTitle').text('Edit Book Details');
        $('#bookModal').modal('show');
    }

    window.sourceLabels = {
        'Donated':   'Donator Name',
        'Purchased': 'Purchased From',
        'Sponsored': 'Sponsor Name',
        'Gifted':    'Gifted By',
        'Other':     'Specify Source'
    };

    function onBookSourceChange() {
        const val = $('#bookSource').val();
        if (val) {
            const label = (window.sourceLabels || {})[val] || 'Detail';
            $('#sourceDetailLabel').text(label + ' *');
            $('#bookSourceDetail').attr('placeholder', 'e.g. ' + label);
            $('#bookSourceDetail').prop('required', true);
            $('#sourceDetailWrap').slideDown(200);
        } else {
            $('#bookSourceDetail').prop('required', false);
            $('#sourceDetailWrap').slideUp(200);
        }
    }

    function saveBook(e) {
        e.preventDefault();
        const btn = $('#saveBookBtn');
        btn.prop('disabled', true).html('Saving... <span class="spinner-border spinner-border-sm ms-1"></span>');

        $.ajax({
            url: 'library_books.php',
            type: 'POST',
            data: $('#bookForm').serialize(),
            dataType: 'json',
            success: function(res) {
                btn.prop('disabled', false).html('Save Details');
                if (res.success) {
                    $('#bookModal').modal('hide');
                    window.showToast(res.message, 'success');
                    setTimeout(() => { loadModule('library_books.php'); }, 500);
                } else {
                    window.showToast(res.message || 'Error saving book details', 'error');
                }
            },
            error: function() {
                btn.prop('disabled', false).html('Save Details');
                window.showToast('System Error: Unable to save book details', 'error');
            }
        });
    }

    function deleteBook(id) {
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Book', 'Are you sure you want to permanently remove this book from your library catalog?', function() {
                $.ajax({
                    url: 'library_books.php',
                    type: 'POST',
                    data: {
                        action: 'delete_book',
                        id: id,
                        csrf_token: <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>
                    },
                    dataType: 'json',
                    success: function(res) {
                        if (res.success) {
                            window.showToast(res.message, 'success');
                            setTimeout(() => { loadModule('library_books.php'); }, 500);
                        } else {
                            window.showToast(res.message, 'error');
                        }
                    },
                    error: function() {
                        window.showToast('System Error: Unable to delete book', 'error');
                    }
                });
            });
        } else {
            // Fallback
            if (confirm("Are you sure? This will permanently remove this book from your library catalog!")) {
                $.ajax({
                    url: 'library_books.php',
                    type: 'POST',
                    data: {
                        action: 'delete_book',
                        id: id,
                        csrf_token: <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>
                    },
                    dataType: 'json',
                    success: function(res) {
                        if (res.success) {
                            window.showToast(res.message, 'success');
                            setTimeout(() => { loadModule('library_books.php'); }, 500);
                        } else {
                            window.showToast(res.message, 'error');
                        }
                    },
                    error: function() {
                        window.showToast('System Error: Unable to delete book', 'error');
                    }
                });
            }
        }
    }

    // CSP Event Listener Bindings for library_books.php
    document.getElementById('btnAddBook')?.addEventListener('click', function() {
        if (typeof openAddBookModal === 'function') openAddBookModal();
    });
    document.getElementById('btnResetLibraryFilters')?.addEventListener('click', function() {
        if (typeof resetLibraryFilters === 'function') resetLibraryFilters();
    });
    document.getElementById('libraryFilterForm')?.addEventListener('submit', function(e) {
        e.preventDefault();
        if (typeof applyLibraryFilters === 'function') applyLibraryFilters();
    });
    document.getElementById('bookForm')?.addEventListener('submit', function(e) {
        if (typeof saveBook === 'function') saveBook(e);
    });
    document.getElementById('booksPerPage')?.addEventListener('change', function() {
        if (typeof changeBooksPerPage === 'function') changeBooksPerPage();
    });
    document.getElementById('bookSource')?.addEventListener('change', function() {
        if (typeof onBookSourceChange === 'function') onBookSourceChange();
    });

    document.addEventListener('click', function(e) {
        const editBtn = e.target.closest('.js-btn-edit-book');
        if (editBtn) {
            try {
                const bookData = JSON.parse(editBtn.dataset.book);
                if (typeof openEditBookModal === 'function') openEditBookModal(bookData);
            } catch(err) {}
            return;
        }

        const delBtn = e.target.closest('.js-btn-delete-book');
        if (delBtn) {
            const bookId = parseInt(delBtn.dataset.bookId);
            if (typeof deleteBook === 'function') deleteBook(bookId);
            return;
        }

        const pageBtn = e.target.closest('.js-btn-books-page');
        if (pageBtn) {
            const pageNum = parseInt(pageBtn.dataset.page);
            if (typeof changeBooksPage === 'function') changeBooksPage(pageNum);
            return;
        }
    });
</script>
