<?php
/**
 * ScholarAIMS - Expense Management Controller & Presentation Orchestrator
 * Decoupled Controller -> Service Layer (FeeService) -> View Partials architecture.
 */

ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl());
    exit;
}

require_once('../includes/app_context.php');
require_once('../includes/security.php');
require_once('../includes/url_helpers.php');
require_once('../includes/FeeService.php');

// Canonical Clean URL Enforcement
enforceCleanAppRoute('expense_management.php');

$institution = requireInstitutionApproval($conn);
$institution_id = (int)$institution['id'];
$active_session_id = !empty($institution['active_session_id']) ? (int)$institution['active_session_id'] : null;

// Timezone Setup
$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Throwable $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
    error_log("Invalid Timezone for Inst ID $institution_id: $inst_tz_name");
}

// Instantiate Service Layer
$feeService = new FeeService($conn, $institution_id, $active_session_id, $inst_tz);

$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
$userEmail = $_SESSION['email'] ?? '';
$userId = (int)($_SESSION['user_id'] ?? 0);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// RBAC Permission Check
$can_manage_finance = checkPermission('finance');
if (!$can_manage_finance) {
    if ($isAjax || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']))) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access. Finance permission required.']);
        exit;
    }
    header("Location: index.php?error=unauthorized");
    exit;
}

// ==========================================
// AJAX ACTION DISPATCHER (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = trim($_POST['action'] ?? '');

    // CSRF Verification
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'error',
            'message' => 'Invalid or expired security token. Please try again.',
            'new_csrf' => $_SESSION['csrf_token'] ?? '',
        ]);
        exit;
    }

    $response = ['status' => 'error', 'message' => 'Invalid action'];

    switch ($action) {
        case 'add_expense':
            $response = $feeService->addExpense(
                trim($_POST['title'] ?? ''),
                substr(strip_tags(trim($_POST['category'] ?? 'General')), 0, 100),
                floatval($_POST['amount'] ?? 0),
                $_POST['expense_date'] ?? date('Y-m-d'),
                trim($_POST['description'] ?? ''),
                $userId,
                $userEmail
            );
            break;

        case 'delete_expense':
            $response = $feeService->deleteExpense(intval($_POST['id'] ?? 0), $userEmail);
            break;
    }

    $response['new_csrf'] = $_SESSION['csrf_token'] ?? '';

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// ==========================================
// DATA AGGREGATION & VIEW PRESENTATION
// ==========================================
$filter_preset = trim($_GET['filter'] ?? 'this_month');
$custom_start  = trim($_GET['start_date'] ?? '');
$custom_end    = trim($_GET['end_date'] ?? '');
$category_filter = !empty($_GET['category']) ? trim($_GET['category']) : null;
$action = trim($_GET['action'] ?? '');

// Handle CSV export request
if (in_array($action, ['export_csv', 'export'], true)) {
    $feeService->exportExpensesCsv([
        'filter'     => $filter_preset,
        'start_date' => $custom_start,
        'end_date'   => $custom_end,
        'category'   => $category_filter,
    ], $institution['institution_name'] ?? '');
    exit;
}

// Fetch comprehensive expense report via Service Layer
$report = $feeService->getExpenseReport($filter_preset, $custom_start, $custom_end, $category_filter);
$metrics = $report['metrics'];
$expenses = $report['expenses'];
$category_breakdown = $report['category_breakdown'];
$monthly_trend = $report['monthly_trend'];
$top_expenses = $report['top_expenses'];
$available_categories = $report['categories'];
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';

$exportParams = http_build_query(array_filter([
    'action'     => 'export_csv',
    'filter'     => $filter_preset,
    'start_date' => $report['start_date'],
    'end_date'   => $report['end_date'],
    'category'   => $category_filter,
]));
$exportUrl = 'expense_management.php?' . $exportParams;

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Expense Management - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time() ?>">
    <link rel="stylesheet" href="assets/css/fees.css?v=<?= getAssetVersion() ?>">
<?php endif; ?>

<?php if (!$isAjax) include('../includes/layout/nav.php'); ?>

<div class="sa-module-page finance-container">

    <!-- Page Header -->
    <?php
    require_once __DIR__ . '/views/layout/page_header.php';
    ob_start();
    ?>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <a href="<?= htmlspecialchars($exportUrl) ?>" class="btn btn-outline-secondary rounded-pill shadow-sm px-3 py-2 d-inline-flex align-items-center gap-2 text-nowrap" title="Download Expense Report CSV">
            <i class="fas fa-file-csv text-success"></i>
            <span>Export CSV</span>
        </a>
        <button type="button" class="btn btn-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2 text-nowrap" data-fees-action="open-expense-modal">
            <i class="fas fa-plus"></i>
            <span>Record Expense</span>
        </button>
    </div>
    <?php
    $expenseHeaderActions = ob_get_clean();

    renderPageHeader([
        'icon' => 'ti ti-receipt',
        'title' => 'Expense Management',
        'subtitle' => 'Track institutional operating expenditures, utilities, maintenance, and category analytics',
        'actions' => $expenseHeaderActions,
    ]);
    ?>

    <!-- Filter & Preset Bar -->
    <div class="card border-0 shadow-sm rounded-4 bg-white mb-4">
        <div class="card-body p-3 p-md-4">
            <form id="expenseFilterForm" method="GET" action="expense_management.php" class="row g-3 align-items-end">
                <div class="col-sm-6 col-md-3">
                    <label for="filterPreset" class="form-label small fw-bold text-muted text-uppercase mb-1">Period Preset</label>
                    <select id="filterPreset" name="filter" class="form-select form-select-sm rounded-3 shadow-none">
                        <option value="this_month" <?= $filter_preset === 'this_month' ? 'selected' : '' ?>>This Month</option>
                        <option value="today" <?= $filter_preset === 'today' ? 'selected' : '' ?>>Today</option>
                        <option value="this_week" <?= $filter_preset === 'this_week' ? 'selected' : '' ?>>This Week</option>
                        <option value="this_year" <?= $filter_preset === 'this_year' ? 'selected' : '' ?>>This Year</option>
                        <option value="all" <?= $filter_preset === 'all' ? 'selected' : '' ?>>All Records</option>
                        <option value="custom" <?= $filter_preset === 'custom' ? 'selected' : '' ?>>Custom Range</option>
                    </select>
                </div>
                <div class="col-sm-6 col-md-3">
                    <label for="filterCategory" class="form-label small fw-bold text-muted text-uppercase mb-1">Category</label>
                    <select id="filterCategory" name="category" class="form-select form-select-sm rounded-3 shadow-none">
                        <option value="">All Categories</option>
                        <?php foreach ($available_categories as $cat): ?>
                            <option value="<?= htmlspecialchars($cat) ?>" <?= $category_filter === $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-sm-6 col-md-2" id="startDateGroup" class="<?= $filter_preset === 'custom' ? '' : 'd-none' ?>">
                    <label for="startDate" class="form-label small fw-bold text-muted text-uppercase mb-1">Start Date</label>
                    <input type="date" id="startDate" name="start_date" class="form-control form-control-sm rounded-3 shadow-none" value="<?= htmlspecialchars($report['start_date']) ?>">
                </div>
                <div class="col-sm-6 col-md-2" id="endDateGroup" class="<?= $filter_preset === 'custom' ? '' : 'd-none' ?>">
                    <label for="endDate" class="form-label small fw-bold text-muted text-uppercase mb-1">End Date</label>
                    <input type="date" id="endDate" name="end_date" class="form-control form-control-sm rounded-3 shadow-none" value="<?= htmlspecialchars($report['end_date']) ?>">
                </div>
                <div class="col-12 col-md d-flex align-items-end gap-2 flex-wrap">
                    <button type="submit" class="btn btn-sm btn-primary rounded-pill px-3 py-1.5 fw-semibold d-inline-flex align-items-center gap-1">
                        <i class="fas fa-filter"></i> Apply
                    </button>
                    <a href="expense_management.php" id="expenseResetBtn" class="btn btn-sm btn-light border rounded-pill px-3 py-1.5 text-muted fw-semibold">
                        <i class="fas fa-redo"></i> Reset
                    </a>
                </div>
            </form>
            <div class="d-flex align-items-center gap-2 mt-3 pt-3 border-top text-muted small flex-wrap">
                <span class="badge bg-light text-primary border rounded-pill px-2.5 py-1">
                    <i class="fas fa-calendar-alt me-1"></i>
                    <?= date('M d, Y', strtotime($report['start_date'])) ?> &ndash; <?= date('M d, Y', strtotime($report['end_date'])) ?>
                </span>
                <?php if ($category_filter): ?>
                    <span class="badge bg-light text-dark border rounded-pill px-2.5 py-1">
                        <i class="fas fa-tag me-1"></i> <?= htmlspecialchars($category_filter) ?>
                    </span>
                <?php endif; ?>
                <span>&bull; <?= number_format($metrics['count']) ?> record(s) matching criteria</span>
            </div>
        </div>
    </div>

    <!-- KPI Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card expense-report-card p-4 h-100 d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-label text-uppercase text-muted small fw-bold">Total Expenses</div>
                    <div class="stat-value text-danger fs-3 fw-bold mt-1"><?= $currency ?> <?= number_format($metrics['total_amount'], 2) ?></div>
                </div>
                <div class="expense-kpi-icon-wrap expense-kpi-danger">
                    <i class="fas fa-wallet"></i>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card expense-report-card p-4 h-100 d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-label text-uppercase text-muted small fw-bold">Average Expense</div>
                    <div class="stat-value text-primary fs-3 fw-bold mt-1"><?= $currency ?> <?= number_format($metrics['avg_amount'], 2) ?></div>
                </div>
                <div class="expense-kpi-icon-wrap expense-kpi-primary">
                    <i class="fas fa-calculator"></i>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card expense-report-card p-4 h-100 d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-label text-uppercase text-muted small fw-bold">Highest Outflow</div>
                    <div class="stat-value text-warning fs-3 fw-bold mt-1"><?= $currency ?> <?= number_format($metrics['max_amount'], 2) ?></div>
                </div>
                <div class="expense-kpi-icon-wrap expense-kpi-warning">
                    <i class="fas fa-arrow-trend-up"></i>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card expense-report-card p-4 h-100 d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-label text-uppercase text-muted small fw-bold">Recorded Entries</div>
                    <div class="stat-value text-dark fs-3 fw-bold mt-1"><?= number_format($metrics['count']) ?></div>
                </div>
                <div class="expense-kpi-icon-wrap expense-kpi-info">
                    <i class="fas fa-receipt"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Visual Analytics: Trend & Category Breakdown -->
    <div class="row g-4 mb-4">
        <!-- Monthly Spending Trend (Last 6 Months) -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 bg-white h-100">
                <div class="card-body p-4 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <div>
                            <h5 class="fw-bold mb-0 text-dark">Spending Trend</h5>
                            <small class="text-muted">Trailing monthly institutional disbursements</small>
                        </div>
                        <span class="badge bg-light text-primary border rounded-pill px-2.5 py-1 small">Last 6 Months</span>
                    </div>
                    <div class="flex-grow-1 position-relative expense-trend-chart-wrap">
                        <canvas id="expenseTrendChart"></canvas>
                    </div>
                    <!-- Accessible Data Fallback Grid -->
                    <div class="row g-2 mt-3 pt-3 border-top text-center">
                        <?php foreach ($monthly_trend as $m): ?>
                            <div class="col">
                                <div class="small text-muted fw-semibold"><?= htmlspecialchars($m['month_label']) ?></div>
                                <div class="fw-bold text-dark small mt-0.5"><?= $currency ?> <?= number_format($m['total_amount'], 0) ?></div>
                                <div class="badge bg-light text-muted border rounded-pill mt-1 expense-mini-badge"><?= $m['count'] ?> entries</div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Category Breakdown -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 bg-white h-100">
                <div class="card-body p-4 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <div>
                            <h5 class="fw-bold mb-0 text-dark">Category Breakdown</h5>
                            <small class="text-muted">Expenditures grouped by operational purpose</small>
                        </div>
                        <span class="badge bg-light text-dark border rounded-pill px-2.5 py-1 small"><?= count($category_breakdown) ?> Categories</span>
                    </div>

                    <div class="flex-grow-1 overflow-auto expense-category-scroll">
                        <?php if (empty($category_breakdown)): ?>
                            <div class="text-center py-5 text-muted small">
                                <i class="fas fa-chart-pie fa-2x mb-2 d-block text-black-50"></i>
                                No categorized expenditures found for the selected criteria.
                            </div>
                        <?php else: ?>
                            <?php foreach ($category_breakdown as $cat): ?>
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="fw-semibold text-dark small"><?= htmlspecialchars($cat['category']) ?></span>
                                            <span class="badge bg-light text-muted border rounded-pill expense-mini-badge"><?= $cat['count'] ?> entries</span>
                                        </div>
                                        <div class="text-end">
                                            <span class="fw-bold text-dark small"><?= $currency ?> <?= number_format($cat['total_amount'], 2) ?></span>
                                            <span class="text-muted small ms-1">(<?= $cat['percentage'] ?>%)</span>
                                        </div>
                                    </div>
                                    <div class="expense-cat-progress">
                                        <div class="expense-cat-bar" data-progress-width="<?= htmlspecialchars((string)min(100, $cat['percentage']), ENT_QUOTES, 'UTF-8') ?>"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Top 5 Highest Outflows (If Any) -->
    <?php if (!empty($top_expenses)): ?>
    <div class="card border-0 shadow-sm rounded-4 bg-white mb-4">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div>
                    <h5 class="fw-bold mb-0 text-dark">Highest Outflows in Period</h5>
                    <small class="text-muted">Top 5 largest expenditure transactions recorded</small>
                </div>
                <span class="badge bg-light text-warning text-dark border rounded-pill px-2.5 py-1 small">
                    <i class="fas fa-fire me-1 text-warning"></i> Key Disbursals
                </span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 expense-top-table">
                    <thead class="table-light">
                        <tr class="text-uppercase">
                            <th>Date</th>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Added By</th>
                            <th class="text-end">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($top_expenses as $topExp): ?>
                        <tr>
                            <td class="text-muted"><?= date('M d, Y', strtotime($topExp['expense_date'])) ?></td>
                            <td class="fw-bold text-dark"><?= htmlspecialchars($topExp['title']) ?></td>
                            <td><span class="badge bg-light text-dark border rounded-pill px-2.5 py-1"><?= htmlspecialchars($topExp['category']) ?></span></td>
                            <td class="text-muted small"><?= htmlspecialchars($topExp['added_by_name'] ?? 'Staff') ?></td>
                            <td class="text-end fw-bold text-danger"><?= $currency ?> <?= number_format($topExp['amount'], 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Standalone Expenses List Table -->
    <?php
    $is_standalone = true;
    include __DIR__ . '/views/fees/tab_expenses.php';
    ?>

</div>

<!-- Record Expense Modal -->
<?php include __DIR__ . '/views/fees/modal_expense.php'; ?>

<!-- Chart.js (Vendored locally) -->
<script nonce="<?= CSP_NONCE ?>" src="assets/vendors/chart.js/chart.umd.js"></script>

<!-- Client JavaScript -->
<script nonce="<?= CSP_NONCE ?>">
window.INST_CURRENCY_SYMBOL = <?= json_encode(defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'PKR') ?>;
window.INST_CURRENCY_CODE = <?= json_encode(defined('INST_CURRENCY_CODE') ? INST_CURRENCY_CODE : 'PKR') ?>;
window.currentCsrfToken = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
window.EXPENSE_ACTION_HUB = 'expense_management.php?ajax=1';
window.EXPENSE_REDIRECT_ROUTE = 'expense_management.php';

// Dynamic Date Preset Handler & SPA Initialization
function initExpenseManagementPage() {
    const presetSelect = document.getElementById('filterPreset');
    const startGroup = document.getElementById('startDateGroup');
    const endGroup = document.getElementById('endDateGroup');
    if (presetSelect && startGroup && endGroup) {
        presetSelect.addEventListener('change', function() {
            if (this.value === 'custom') {
                startGroup.classList.remove('d-none');
                endGroup.classList.remove('d-none');
            } else {
                startGroup.classList.add('d-none');
                endGroup.classList.add('d-none');
            }
        });
    }

    const filterForm = document.getElementById('expenseFilterForm');
    if (filterForm) {
        filterForm.addEventListener('submit', function(e) {
            if (typeof loadModule === 'function') {
                e.preventDefault();
                const formData = new FormData(filterForm);
                const params = new URLSearchParams(formData);
                loadModule('expense_management.php?' + params.toString());
            }
        });
    }

    const resetBtn = document.getElementById('expenseResetBtn');
    if (resetBtn) {
        resetBtn.addEventListener('click', function(e) {
            if (typeof loadModule === 'function') {
                e.preventDefault();
                loadModule('expense_management.php');
            }
        });
    }

    document.querySelectorAll('.expense-cat-bar[data-progress-width]').forEach(function(bar) {
        const width = Math.max(0, Math.min(100, Number(bar.dataset.progressWidth || 0)));
        bar.style.width = width + '%';
    });

    // Initialize Spending Trend Chart
    if (typeof Chart !== 'undefined') {
        const trendCanvas = document.getElementById('expenseTrendChart');
        if (trendCanvas) {
            const existingChart = Chart.getChart(trendCanvas);
            if (existingChart) {
                existingChart.destroy();
            }

            const trendData = <?= json_encode($monthly_trend) ?>;
            const labels = trendData.map(function(d) { return d.month_label; });
            const values = trendData.map(function(d) { return d.total_amount; });

            new Chart(trendCanvas, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Expenditure',
                        data: values,
                        backgroundColor: 'rgba(75, 73, 172, 0.75)',
                        hoverBackgroundColor: '#4b49ac',
                        borderRadius: 6,
                        borderSkipped: false,
                        maxBarThickness: 45
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#1e293b',
                            padding: 10,
                            cornerRadius: 8,
                            callbacks: {
                                label: function(c) {
                                    return (window.INST_CURRENCY_SYMBOL || 'Rs.') + ' ' + Number(c.raw).toLocaleString(undefined, {
                                        minimumFractionDigits: 2,
                                        maximumFractionDigits: 2
                                    });
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(226, 232, 240, 0.6)',
                                drawBorder: false
                            },
                            ticks: {
                                font: { size: 11 },
                                color: '#64748b',
                                callback: function(val) {
                                    return (window.INST_CURRENCY_SYMBOL || 'Rs.') + ' ' + Number(val).toLocaleString();
                                }
                            }
                        },
                        x: {
                            grid: { display: false },
                            ticks: {
                                font: { size: 11 },
                                color: '#64748b'
                            }
                        }
                    }
                }
            });
        }
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initExpenseManagementPage);
} else {
    initExpenseManagementPage();
}
</script>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/fees.js?v=<?= time() ?>"></script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
<?php ob_end_flush(); ?>
