<?php
require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');

// Ensure staff session context
if (!isset($_SESSION['user_id'])) {
    die("Access Denied. User authorization required.");
}
if (($_SESSION['role'] ?? '') === 'student') {
    http_response_code(403);
    die("Access Denied. Staff authorization required.");
}

$user_id = (int)$_SESSION['user_id'];
$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// --- STATS ---
$total_borrowed = 0;
$currently_held = 0;
$total_fines = 0.00;

// Total Borrows
$q = $conn->query("SELECT COUNT(*) as count FROM library_transactions WHERE staff_id = $user_id AND institution_id = $inst_id");
if ($q && $row = $q->fetch_assoc()) {
    $total_borrowed = intval($row['count']);
}

// Currently Checked Out
$q = $conn->query("SELECT COUNT(*) as count FROM library_transactions WHERE staff_id = $user_id AND institution_id = $inst_id AND status = 'issued'");
if ($q && $row = $q->fetch_assoc()) {
    $currently_held = intval($row['count']);
}

// Outstanding Fines & Penalties
$q = $conn->query("SELECT SUM(fine_amount) as fines, SUM(lost_penalty_fee) as penalties FROM library_transactions WHERE staff_id = $user_id AND institution_id = $inst_id");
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
$books_res = $conn->query("SELECT title, author, isbn, category, location_rack, total_qty, available_qty, price FROM library_books WHERE $where_sql ORDER BY title ASC");

// Fetch categories for filter dropdown list
$categories_res = $conn->query("SELECT DISTINCT category FROM library_books WHERE institution_id = $inst_id AND category IS NOT NULL AND category != ''");
$categories = [];
while ($cat_row = $categories_res->fetch_assoc()) {
    $categories[] = $cat_row['category'];
}

// --- STAFF TRANSACTION HISTORY ---
$history_res = $conn->query("SELECT t.*, b.title, b.isbn, b.location_rack 
                              FROM library_transactions t 
                              JOIN library_books b ON t.book_id = b.id 
                              WHERE t.staff_id = $user_id AND t.institution_id = $inst_id 
                              ORDER BY t.created_at DESC");
?>

<style nonce="<?php echo CSP_NONCE; ?>">
    .staff-library-card {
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
        <h4 class="m-0 fw-800 text-slate-800" style="font-size: 1.5rem; letter-spacing: -0.02em;">My Library Portal</h4>
        <p class="text-muted small m-0">Browse library inventory, view physical location, and track your active borrowings & fines</p>
    </div>

    <!-- KPI Row -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="p-4 staff-library-card d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1" style="font-size: 0.65rem;">Total Borrowed</span>
                    <h3 class="m-0 fw-800 text-slate-800"><?php echo $total_borrowed; ?></h3>
                    <span class="text-muted small" style="font-size: 0.7rem;">Books checked out historically</span>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: rgba(99, 102, 241, 0.08); color: #6366f1;">
                    <i class="ti ti-book fs-4"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-4 staff-library-card d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1" style="font-size: 0.65rem;">Currently Checked Out</span>
                    <h3 class="m-0 fw-800 text-indigo-600"><?php echo $currently_held; ?></h3>
                    <span class="text-muted small" style="font-size: 0.7rem;">Active book checkouts</span>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: rgba(79, 70, 229, 0.08); color: #4f46e5;">
                    <i class="fa-solid fa-right-left fs-4"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-4 staff-library-card d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-slate-400 small fw-bold text-uppercase d-block mb-1" style="font-size: 0.65rem;">Accumulated Penalties</span>
                    <h3 class="m-0 fw-800 <?php echo $total_fines > 0 ? 'text-danger' : 'text-success'; ?>">
                        PKR <?php echo number_format($total_fines, 2); ?>
                    </h3>
                    <span class="text-muted small" style="font-size: 0.7rem;">
                        <?php echo $total_fines > 0 ? 'Due for settlement' : 'Clear ledger'; ?>
                    </span>
                </div>
                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 48px; height: 48px; background: <?php echo $total_fines > 0 ? 'rgba(239, 68, 68, 0.08)' : 'rgba(16, 185, 129, 0.08)'; ?>; color: <?php echo $total_fines > 0 ? '#ef4444' : '#10b981'; ?>;">
                    <i class="ti ti-wallet fs-4"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="d-flex gap-2 mb-4">
        <button class="btn library-nav-tab active" id="tabBooksBtn">
            <i class="fa-solid fa-book-open me-2"></i> Browse Catalog Inventory
        </button>
        <button class="btn library-nav-tab" id="tabHistoryBtn">
            <i class="fa-solid fa-clock-rotate-left me-2"></i> My Loan Logs (<?php echo $total_borrowed; ?>)
        </button>
    </div>

    <!-- TAB 1: BROWSE CATALOG -->
    <div id="libraryBooksSection">
        <!-- Filter bar -->
        <div class="p-3 staff-library-card mb-4" style="background: rgba(255, 255, 255, 0.85);">
            <form id="staffLibFilter" data-ajax-self="1" class="row g-2 align-items-center">
                <div class="col-md-6 position-relative d-flex align-items-center">
                    <input type="text" id="staffLibSearch" class="form-control-saas w-100 search-input-clearable" placeholder="Search book title, author, or ISBN..." value="<?php echo htmlspecialchars($search); ?>">
                    <button type="button" class="btn-search-clear" style="<?php echo empty($search) ? 'display:none;' : 'display:inline-flex;'; ?>" aria-label="Clear search"><i class="ti ti-x fas fa-times"></i></button>
                </div>
                <div class="col-md-3">
                    <select id="staffLibCat" class="form-select-saas w-100">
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
        <div class="staff-library-card p-4" style="background: rgba(255, 255, 255, 0.85);">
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
                                                <i class="ti ti-book fs-5"></i>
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
                                        <i class="ti ti-layout-grid me-1 text-indigo-400"></i> <?php echo htmlspecialchars($book['location_rack'] ?: 'N/A'); ?>
                                    </td>
                                    <td style="padding: 15px 10px; text-align: center;">
                                        <?php if ($isAvailable): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill" style="font-size: 0.7rem; font-weight: 800;">
                                                <span class="status-dot bg-success me-1"></span> Available for Loan
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill" style="font-size: 0.7rem; font-weight: 800;">
                                                <span class="status-dot bg-danger me-1"></span> Checked Out
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center p-5 text-muted">
                                    <i class="ti ti-book mb-2" style="font-size: 3rem; display: block; opacity: 0.3;"></i>
                                    No books available matching current search term.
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
        <div class="staff-library-card p-4" style="background: rgba(255, 255, 255, 0.85);">
            <div class="table-responsive">
                <table class="table align-middle m-0">
                    <thead>
                        <tr class="text-muted uppercase" style="font-size: 0.7rem; font-weight: 700; border-bottom: 2px solid #f1f5f9;">
                            <th style="padding: 15px 10px;">Book Title</th>
                            <th style="padding: 15px 10px;">Checkout Date</th>
                            <th style="padding: 15px 10px;">Due Date</th>
                            <th style="padding: 15px 10px;">Returned On</th>
                            <th style="padding: 15px 10px; text-align: center;">Status</th>
                            <th style="padding: 15px 10px; text-align: right;">Fines / Charges</th>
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
                                    <i class="ti ti-timer mb-2" style="font-size: 3rem; display: block; opacity: 0.3;"></i>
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

    function applyStaffLibFilters() {
        const search = encodeURIComponent($('#staffLibSearch').val());
        const cat = encodeURIComponent($('#staffLibCat').val());
        loadModule('staff_library.php?search=' + search + '&category=' + cat);
    }

    document.getElementById('tabBooksBtn')?.addEventListener('click', function() {
        if (typeof switchLibraryTab === 'function') switchLibraryTab('books');
    });
    document.getElementById('tabHistoryBtn')?.addEventListener('click', function() {
        if (typeof switchLibraryTab === 'function') switchLibraryTab('history');
    });
    document.getElementById('staffLibFilter')?.addEventListener('submit', function(e) {
        e.preventDefault();
        if (typeof applyStaffLibFilters === 'function') applyStaffLibFilters();
    });
</script>
