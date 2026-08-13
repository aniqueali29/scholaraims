<?php
require_once('../connection/db_config.php');
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
require_once('../includes/app_context.php');
require_once('../includes/license_helper.php');

$institution = requireInstitutionApproval($conn);
$inst_id = $institution['id'];

// Permissions
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || ($_SESSION['role'] !== 'Admin' && !checkPermission('library'))) {
    http_response_code(403);
    die('<div class="alert alert-danger m-4">Access Denied. You do not have permission to view library analytics.</div>');
}

// 1. Core KPIs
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

// 2. Top Borrowed Books
$top_books = [];
$q = $conn->query("
    SELECT b.title, COUNT(t.id) as borrows 
    FROM library_transactions t 
    JOIN library_books b ON t.book_id = b.id 
    WHERE t.institution_id = $inst_id 
    GROUP BY t.book_id 
    ORDER BY borrows DESC 
    LIMIT 5
");
if ($q) {
    while ($row = $q->fetch_assoc()) {
        $top_books[] = $row;
    }
}

// 3. Overdue Books List
$overdue_books = [];
$today = date('Y-m-d');
$q = $conn->query("
    SELECT t.id, b.title, t.due_date, t.borrower_type, 
           COALESCE(s.name, u.name) as borrower_name
    FROM library_transactions t
    JOIN library_books b ON t.book_id = b.id
    LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
    LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
    WHERE t.institution_id = $inst_id AND t.status = 'issued' AND t.due_date < '$today'
    ORDER BY t.due_date ASC
");
if ($q) {
    while ($row = $q->fetch_assoc()) {
        $overdue_books[] = $row;
    }
}
// 4. Recent Transactions with Pagination
$allowed_limits = [50, 100, 200, 500];
$tx_per_page    = in_array((int)($_GET['per_page'] ?? 50), $allowed_limits) ? (int)($_GET['per_page'] ?? 50) : 50;
$tx_page        = max(1, (int)($_GET['tx_page'] ?? 1));
$tx_offset      = ($tx_page - 1) * $tx_per_page;

$stmt_c = $conn->prepare("SELECT COUNT(*) as total FROM library_transactions WHERE institution_id = ?");
$stmt_c->bind_param("i", $inst_id);
$stmt_c->execute();
$q_count = $stmt_c->get_result();
$tx_total = ($q_count && $r = $q_count->fetch_assoc()) ? (int)$r['total'] : 0;
$tx_total_pages = max(1, (int)ceil($tx_total / $tx_per_page));

$recent_tx = [];
$stmt_t = $conn->prepare("
    SELECT t.id, b.title, t.issue_date, t.return_date, t.due_date, t.status, t.borrower_type,
           COALESCE(s.name, u.name) as borrower_name
    FROM library_transactions t
    JOIN library_books b ON t.book_id = b.id
    LEFT JOIN students s ON t.student_id = s.id AND t.borrower_type = 'student'
    LEFT JOIN users u ON t.staff_id = u.id AND t.borrower_type = 'staff'
    WHERE t.institution_id = ?
    ORDER BY t.id DESC
    LIMIT ? OFFSET ?
");
$stmt_t->bind_param("iii", $inst_id, $tx_per_page, $tx_offset);
$stmt_t->execute();
$q = $stmt_t->get_result();
if ($q) while ($row = $q->fetch_assoc()) $recent_tx[] = $row;

// 5. Inventory Status per book
$inventory = [];
$stmt_inv = $conn->prepare("
    SELECT b.title, b.total_qty,
           (SELECT COUNT(*) FROM library_transactions t WHERE t.book_id = b.id AND t.status = 'issued') as checked_out
    FROM library_books b
    WHERE b.institution_id = ?
    ORDER BY b.title ASC
    LIMIT 10
");
$stmt_inv->bind_param("i", $inst_id);
$stmt_inv->execute();
$q = $stmt_inv->get_result();
if ($q) while ($row = $q->fetch_assoc()) $inventory[] = $row;

// 6. Overdue count for KPI
$overdue_count = count($overdue_books);
?>

<div class="row mb-4 align-items-center">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="fw-900 text-slate-800 mb-1" style="letter-spacing: -0.5px;">Library Analytics</h4>
            <p class="text-slate-500 small mb-0 fw-600">Overview of inventory, circulation, and finances</p>
        </div>
        <div>
            <form method="POST" action="library_report_export.php" target="_blank" class="m-0">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                <button type="submit" class="btn btn-primary d-flex align-items-center rounded-3 px-3 shadow-sm fw-600" style="background: #4f46e5; border-color: #4f46e5;">
                <i class="ti ti-printer me-2"></i> Print Report
                </button>
            </form>
        </div>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-4 mb-4">
    <!-- Card 1 -->
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
            <div class="card-body p-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h6 class="text-slate-500 fw-600 m-0 text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">Total Books</h6>
                    <div class="d-flex align-items-center justify-content-center" style="width: 36px; height: 36px; background-color: rgba(79,70,229,0.1); color: #4f46e5; border-radius: 8px;">
                        <i class="ti ti-books fs-5"></i>
                    </div>
                </div>
                <h3 class="fw-800 text-slate-800 m-0"><?php echo number_format($total_books); ?></h3>
            </div>
        </div>
    </div>
    
    <!-- Card 2 -->
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
            <div class="card-body p-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h6 class="text-slate-500 fw-600 m-0 text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">Active Loans</h6>
                    <div class="d-flex align-items-center justify-content-center" style="width: 36px; height: 36px; background-color: rgba(14,165,233,0.1); color: #0ea5e9; border-radius: 8px;">
                        <i class="ti ti-book-upload fs-5"></i>
                    </div>
                </div>
                <h3 class="fw-800 text-slate-800 m-0"><?php echo number_format($active_loans); ?></h3>
            </div>
        </div>
    </div>

    <!-- Card 3 -->
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
            <div class="card-body p-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h6 class="text-slate-500 fw-600 m-0 text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">Overdue</h6>
                    <div class="d-flex align-items-center justify-content-center" style="width: 36px; height: 36px; background-color: rgba(239,68,68,0.1); color: #ef4444; border-radius: 8px;">
                        <i class="ti ti-alert-triangle fs-5"></i>
                    </div>
                </div>
                <h3 class="fw-800 m-0" style="color: <?php echo $overdue_count > 0 ? '#ef4444' : '#1e293b'; ?>">
                    <?php echo number_format($overdue_count); ?>
                </h3>
            </div>
        </div>
    </div>

    <!-- Card 4 -->
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
            <div class="card-body p-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h6 class="text-slate-500 fw-600 m-0 text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">Total Fines</h6>
                    <div class="d-flex align-items-center justify-content-center" style="width: 36px; height: 36px; background-color: rgba(16,185,129,0.1); color: #10b981; border-radius: 8px;">
                        <i class="ti ti-coin fs-5"></i>
                    </div>
                </div>
                <h3 class="fw-800 text-slate-800 m-0"><span class="fs-6 fw-bold text-slate-400">PKR</span> <?php echo number_format($total_fines, 2); ?></h3>
            </div>
        </div>
    </div>
</div>

<!-- Row 1: Popular Books + Overdue -->
<div class="row g-4 mb-4">
    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 20px;">
            <div class="card-header bg-white border-0 pt-4 pb-2 px-4 d-flex align-items-center justify-content-between">
                <h6 class="fw-800 text-slate-800 m-0"><i class="ti ti-flame text-orange-500 me-2"></i>Most Popular Books</h6>
            </div>
            <div class="card-body px-4 pb-4 pt-2">
                <?php if (empty($top_books)): ?>
                    <p class="text-muted small text-center my-4">Not enough data to display popular books yet.</p>
                <?php else: ?>
                    <?php 
                        $max_borrows = max(array_column($top_books, 'borrows'));
                        foreach ($top_books as $index => $b): 
                            $pct = ($max_borrows > 0) ? ($b['borrows'] / $max_borrows) * 100 : 0;
                    ?>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-end mb-1">
                            <span class="small fw-700 text-slate-700 text-truncate" style="max-width: 80%;"><?php echo htmlspecialchars($b['title']); ?></span>
                            <span class="small fw-800 text-indigo-600"><?php echo $b['borrows']; ?> checkouts</span>
                        </div>
                        <div class="progress" style="height: 8px; border-radius: 4px; background: #f1f5f9;">
                            <div class="progress-bar bg-indigo-500" role="progressbar" style="width: <?php echo $pct; ?>%; border-radius: 4px;"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 20px;">
            <div class="card-header bg-white border-0 pt-4 pb-2 px-4 d-flex align-items-center justify-content-between">
                <h6 class="fw-800 text-slate-800 m-0"><i class="ti ti-alert-triangle text-danger me-2"></i>Action Required: Overdue Books</h6>
                <span class="badge bg-danger-subtle text-danger rounded-pill fw-bold"><?php echo count($overdue_books); ?></span>
            </div>
            <div class="card-body px-4 pb-4 pt-2" style="max-height: 300px; overflow-y: auto;">
                <?php if (empty($overdue_books)): ?>
                    <div class="text-center p-4">
                        <div class="bg-success-subtle text-success d-inline-flex rounded-circle p-3 mb-2">
                            <i class="ti ti-check fs-2"></i>
                        </div>
                        <p class="text-slate-600 small fw-600 m-0">All clear! No overdue books.</p>
                    </div>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($overdue_books as $ob): 
                            $days_overdue = (strtotime($today) - strtotime($ob['due_date'])) / 86400;
                        ?>
                        <li class="list-group-item px-0 py-3 border-bottom border-slate-100">
                            <div class="d-flex w-100 justify-content-between align-items-start">
                                <div>
                                    <h6 class="mb-1 fw-800 text-slate-800 small"><?php echo htmlspecialchars($ob['title']); ?></h6>
                                    <p class="mb-0 text-slate-500 small" style="font-size: 0.7rem;">
                                        <span class="fw-600 text-indigo-600 uppercase"><?php echo $ob['borrower_type']; ?>:</span> 
                                        <?php echo htmlspecialchars($ob['borrower_name']); ?>
                                    </p>
                                </div>
                                <span class="badge bg-danger text-white rounded-1" style="font-size: 0.7rem;">
                                    <?php echo $days_overdue; ?> days late
                                </span>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Row 2: Recent Transactions + Inventory Status -->
<div class="row g-4 mb-4">
    <!-- Recent Transactions -->
    <div class="col-12 col-lg-7">
        <div class="card border-0 shadow-sm" style="border-radius: 20px;">
            <div class="card-header bg-white border-0 pt-4 pb-2 px-4 d-flex align-items-center justify-content-between flex-wrap gap-2">
                <h6 class="fw-800 text-slate-800 m-0"><i class="ti ti-history text-primary me-2"></i>Recent Transactions
                    <span class="text-slate-400 fw-500 ms-1" style="font-size: 0.78rem;">(<?php echo number_format($tx_total); ?> total)</span>
                </h6>
                <div class="d-flex align-items-center gap-2">
                    <form method="GET" id="txLimitForm" class="d-flex align-items-center gap-1" style="font-size: 0.8rem;">
                        <input type="hidden" name="module" value="library_analytics">
                        <input type="hidden" name="tx_page" value="1">
                        <label class="fw-600 text-slate-500 mb-0" style="font-size: 0.75rem;">Show:</label>
                        <select name="per_page" id="txPerPageSelect"
                                class="form-select form-select-sm fw-600" style="width: auto; font-size: 0.78rem;">
                            <?php foreach ($allowed_limits as $lim): ?>
                                <option value="<?php echo $lim; ?>" <?php echo $tx_per_page === $lim ? 'selected' : ''; ?>>
                                    <?php echo $lim; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <a href="#" class="js-btn-load-module btn btn-sm btn-light fw-600 rounded-3" data-module="library_transactions" style="font-size: 0.75rem;">View All</a>
                </div>
            </div>
            <div id="txBulkBar" class="d-none align-items-center gap-2 px-4 py-2" style="background: #eef2ff; border-bottom: 1px solid #c7d2fe;">
                <span class="fw-700 text-indigo-700 small" id="txSelectedCount">0 selected</span>
                <div class="ms-auto d-flex gap-2">
                    <button class="js-btn-tx-bulk btn btn-sm fw-600 rounded-3" data-action="export_csv" style="background:#4f46e5; color:white; font-size:0.75rem;">
                        <i class="ti ti-file-export me-1"></i>Export CSV
                    </button>
                    <button class="js-btn-tx-bulk btn btn-sm fw-600 rounded-3" data-action="mark_returned" style="background:#10b981; color:white; font-size:0.75rem;">
                        <i class="ti ti-book-off me-1"></i>Mark Returned
                    </button>
                    <button class="js-btn-tx-bulk btn btn-sm fw-600 rounded-3" data-action="delete" style="background:#ef4444; color:white; font-size:0.75rem;">
                        <i class="ti ti-trash me-1"></i>Delete
                    </button>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" style="font-size: 0.82rem;" id="txTable">
                        <thead style="background: #f8fafc;">
                            <tr>
                                <th class="px-4 py-3" style="width: 36px;">
                                    <input type="checkbox" id="txSelectAll" class="form-check-input">
                                </th>
                                <th class="py-3 fw-700 text-slate-500" style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.5px;">Borrower</th>
                                <th class="py-3 fw-700 text-slate-500" style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.5px;">Book</th>
                                <th class="py-3 fw-700 text-slate-500" style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.5px;">Issue Date</th>
                                <th class="py-3 fw-700 text-slate-500" style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.5px;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($recent_tx)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No transactions found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recent_tx as $tx): ?>
                            <tr>
                                <td class="px-4 py-3">
                                    <input type="checkbox" class="form-check-input tx-check" value="<?php echo $tx['id']; ?>">
                                </td>
                                <td class="py-3">
                                    <div class="fw-700 text-slate-800"><?php echo htmlspecialchars($tx['borrower_name'] ?? '—'); ?></div>
                                    <div class="text-slate-400" style="font-size: 0.7rem; text-transform: capitalize;"><?php echo $tx['borrower_type']; ?></div>
                                </td>
                                <td class="py-3 text-slate-700 fw-600 text-truncate" style="max-width: 160px;"><?php echo htmlspecialchars($tx['title']); ?></td>
                                <td class="py-3 text-slate-500"><?php echo date('M j, Y', strtotime($tx['issue_date'])); ?></td>
                                <td class="py-3">
                                    <?php if ($tx['status'] === 'returned'): ?>
                                        <span class="badge rounded-pill" style="background:#dcfce7; color:#16a34a; font-size: 0.72rem; font-weight: 700;">Returned</span>
                                    <?php elseif ($tx['status'] === 'issued' && $tx['due_date'] < $today): ?>
                                        <span class="badge rounded-pill" style="background:#fee2e2; color:#dc2626; font-size: 0.72rem; font-weight: 700;">Overdue</span>
                                    <?php elseif ($tx['status'] === 'issued'): ?>
                                        <span class="badge rounded-pill" style="background:#fef9c3; color:#ca8a04; font-size: 0.72rem; font-weight: 700;">Issued</span>
                                    <?php else: ?>
                                        <span class="badge rounded-pill bg-secondary-subtle text-secondary" style="font-size: 0.72rem; font-weight: 700;"><?php echo ucfirst($tx['status']); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($tx_total_pages > 1): ?>
                <!-- nosemgrep: php.lang.security.taint-unsafe-echo-tag -- all echoed values are (int)-cast server-side integers; no user input is echoed -->
                <div class="px-4 py-3 border-top d-flex align-items-center justify-content-between flex-wrap gap-2" style="background: #f8fafc; border-radius: 0 0 20px 20px;">
                    <span class="text-slate-500 fw-600" style="font-size: 0.78rem;">
                        Page <?php echo (int)$tx_page; // nosemgrep ?> of <?php echo (int)$tx_total_pages; // nosemgrep ?> &mdash; 
                        showing <?php echo number_format((int)($tx_offset + 1)); // nosemgrep ?>–<?php echo number_format((int)min($tx_offset + $tx_per_page, $tx_total)); // nosemgrep ?> of <?php echo number_format((int)$tx_total); // nosemgrep ?>
                    </span>
                    <div class="d-flex gap-1">
                        <?php if ($tx_page > 1): ?>
                            <a href="?module=library_analytics&tx_page=1&per_page=<?php echo (int)$tx_per_page; // nosemgrep ?>" class="btn btn-sm btn-light rounded-2 fw-600" style="font-size: 0.75rem;"><i class="ti ti-chevrons-left"></i></a>
                            <a href="?module=library_analytics&tx_page=<?php echo (int)($tx_page - 1); // nosemgrep ?>&per_page=<?php echo (int)$tx_per_page; // nosemgrep ?>" class="btn btn-sm btn-light rounded-2 fw-600" style="font-size: 0.75rem;"><i class="ti ti-chevron-left"></i></a>
                        <?php endif; ?>
                        <?php 
                            $start_p = max(1, $tx_page - 2);
                            $end_p   = min($tx_total_pages, $tx_page + 2);
                            for ($p = $start_p; $p <= $end_p; $p++): 
                        ?>
                            <a href="?module=library_analytics&tx_page=<?php echo (int)$p; // nosemgrep ?>&per_page=<?php echo (int)$tx_per_page; // nosemgrep ?>" 
                               class="btn btn-sm rounded-2 fw-700 <?php echo $p === $tx_page ? 'btn-primary' : 'btn-light'; ?>" 
                               style="font-size: 0.75rem; <?php echo $p === $tx_page ? 'background:#4f46e5; border-color:#4f46e5;' : ''; ?>">
                                <?php echo (int)$p; // nosemgrep ?>
                            </a>
                        <?php endfor; ?>
                        <?php if ($tx_page < $tx_total_pages): ?>
                            <a href="?module=library_analytics&tx_page=<?php echo (int)($tx_page + 1); // nosemgrep ?>&per_page=<?php echo (int)$tx_per_page; // nosemgrep ?>" class="btn btn-sm btn-light rounded-2 fw-600" style="font-size: 0.75rem;"><i class="ti ti-chevron-right"></i></a>
                            <a href="?module=library_analytics&tx_page=<?php echo (int)$tx_total_pages; // nosemgrep ?>&per_page=<?php echo (int)$tx_per_page; // nosemgrep ?>" class="btn btn-sm btn-light rounded-2 fw-600" style="font-size: 0.75rem;"><i class="ti ti-chevrons-right"></i></a>
                        <?php endif; ?>

                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Inventory Status -->
    <div class="col-12 col-lg-5">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 20px;">
            <div class="card-header bg-white border-0 pt-4 pb-2 px-4 d-flex align-items-center justify-content-between">
                <h6 class="fw-800 text-slate-800 m-0"><i class="ti ti-package text-teal me-2" style="color: #0d9488;"></i>Inventory Status</h6>
                <a href="#" class="js-btn-load-module btn btn-sm btn-light fw-600 rounded-3" data-module="library_books" style="font-size: 0.75rem;">Manage</a>
            </div>
            <div class="card-body px-4 pb-4 pt-2" style="max-height: 360px; overflow-y: auto;">
                <?php if (empty($inventory)): ?>
                    <p class="text-muted small text-center my-4">No books in inventory.</p>
                <?php else: ?>
                    <?php foreach ($inventory as $inv):
                        $available = max(0, $inv['total_qty'] - $inv['checked_out']);
                        $pct = ($inv['total_qty'] > 0) ? ($inv['checked_out'] / $inv['total_qty']) * 100 : 0;
                        $barColor = $pct >= 100 ? '#ef4444' : ($pct >= 70 ? '#eab308' : '#10b981');
                    ?>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small fw-700 text-slate-700 text-truncate" style="max-width: 70%;"><?php echo htmlspecialchars($inv['title']); ?></span>
                            <span class="small fw-600" style="color: <?php echo $barColor; ?>">
                                <?php echo $available; ?>/<?php echo $inv['total_qty']; ?> avail.
                            </span>
                        </div>
                        <div class="progress" style="height: 6px; border-radius: 4px; background: #f1f5f9;">
                            <div class="progress-bar" role="progressbar" style="width: <?php echo $pct; ?>%; border-radius: 4px; background: <?php echo $barColor; ?>;"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function txToggleAll(master) {
    document.querySelectorAll('.tx-check').forEach(cb => cb.checked = master.checked);
    txUpdateBulkBar();
}

function txUpdateBulkBar() {
    const checked = document.querySelectorAll('.tx-check:checked');
    const bar     = document.getElementById('txBulkBar');
    const count   = document.getElementById('txSelectedCount');
    const master  = document.getElementById('txSelectAll');
    const all     = document.querySelectorAll('.tx-check');

    count.textContent = checked.length + ' selected';
    if (checked.length > 0) {
        bar.classList.remove('d-none');
        bar.classList.add('d-flex');
    } else {
        bar.classList.add('d-none');
        bar.classList.remove('d-flex');
    }
    master.indeterminate = checked.length > 0 && checked.length < all.length;
    master.checked = checked.length === all.length && all.length > 0;
}

function txGetSelectedIds() {
    return [...document.querySelectorAll('.tx-check:checked')].map(cb => cb.value);
}

function txBulkAction(action) {
    const ids = txGetSelectedIds();
    if (!ids.length) return;

    if (action === 'export_csv') {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'library_bulk_action.php';
        form.target = '_blank';
        [['action', 'export_csv'], ['ids', ids.join(',')], ['csrf_token', <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>]].forEach(([k, v]) => {
            const inp = document.createElement('input');
            inp.type = 'hidden'; inp.name = k; inp.value = v;
            form.appendChild(inp);
        });
        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
        return;
    }

    const labels = { mark_returned: 'mark all selected as Returned', delete: 'permanently DELETE all selected transactions' };
    if (!confirm('Are you sure you want to ' + (labels[action] || action) + '? This cannot be undone.')) return;

    fetch('library_bulk_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=' + encodeURIComponent(action) + '&ids=' + encodeURIComponent(ids.join(',')) + '&csrf_token=' + encodeURIComponent(<?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>)
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            if (typeof showToast === 'function') showToast(data.message, 'success');
            else alert(data.message);
            setTimeout(() => location.reload(), 800);
        } else {
            if (typeof showToast === 'function') showToast(data.message || 'Action failed.', 'danger');
            else alert(data.message || 'Action failed.');
        }
    })
    .catch(() => alert('Network error. Please try again.'));
}

// CSP Event Listener Bindings for library_analytics.php
document.getElementById('txPerPageSelect')?.addEventListener('change', function() {
    document.getElementById('txLimitForm')?.submit();
});

document.getElementById('txSelectAll')?.addEventListener('change', function() {
    if (typeof txToggleAll === 'function') txToggleAll(this);
});

document.addEventListener('change', function(e) {
    if (e.target.classList.contains('tx-check')) {
        if (typeof txUpdateBulkBar === 'function') txUpdateBulkBar();
    }
});

document.addEventListener('click', function(e) {
    const modBtn = e.target.closest('.js-btn-load-module[data-module]');
    if (modBtn) {
        const modUrl = modBtn.dataset.module;
        if (modUrl && typeof loadModule === 'function') loadModule(modUrl);
        return;
    }

    const bulkBtn = e.target.closest('.js-btn-tx-bulk[data-action]');
    if (bulkBtn) {
        const action = bulkBtn.dataset.action;
        if (action && typeof txBulkAction === 'function') txBulkAction(action);
        return;
    }
});
</script>
