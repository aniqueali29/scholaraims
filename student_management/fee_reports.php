<?php
ob_start();

require_once('../includes/session_config.php');
require_once('../includes/security_headers.php');
include('../connection/db_config.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php');

$securityHelper = new SecurityHelper($conn);
$institution = requireInstitutionApproval($conn);
$institution_id = $institution['id'];
$active_session_id = $institution['active_session_id'] ?? null;

$can_manage_finance = checkPermission('finance') || checkPermission('fee_invoices');
if (!$can_manage_finance) {
    if (isset($_GET['ajax']) || isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        die(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
    }
    http_response_code(403);
    die("Access Denied.");
}

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}
$today = new DateTime('now', $inst_tz);

// Determine Date Range
$filter = $_GET['filter'] ?? 'this_month';
$start_date = '';
$end_date = '';

if ($filter === 'this_week') {
    $dayOfWeek = $today->format('w');
    $start_date = (clone $today)->modify('-' . $dayOfWeek . ' days')->format('Y-m-d');
    $end_date = (clone $today)->modify('+' . (6 - $dayOfWeek) . ' days')->format('Y-m-d');
} elseif ($filter === 'this_month') {
    $start_date = $today->format('Y-m-01');
    $end_date = $today->format('Y-m-t');
} elseif ($filter === 'this_year') {
    $start_date = $today->format('Y-01-01');
    $end_date = $today->format('Y-12-31');
} elseif ($filter === 'custom') {
    $start_date = $_GET['start_date'] ?? $today->format('Y-m-01');
    $end_date = $_GET['end_date'] ?? $today->format('Y-m-t');
}

// Queries
$total_collected = 0;
$total_discount = 0;
$payments = [];

if ($start_date && $end_date) {
    // Summary
    $sum_stmt = $conn->prepare("
        SELECT 
            SUM(amount) as total_amount
        FROM fee_payments 
        WHERE institution_id = ? 
        AND DATE(created_at) BETWEEN ? AND ?
    ");
    $sum_stmt->bind_param("iss", $institution_id, $start_date, $end_date);
    $sum_stmt->execute();
    $res = $sum_stmt->get_result()->fetch_assoc();
    $total_collected = $res['total_amount'] ?? 0;
    $sum_stmt->close();

    $disc_stmt = $conn->prepare("
        SELECT 
            SUM(discount_amount) as total_disc
        FROM fee_invoices 
        WHERE institution_id = ? 
        AND DATE(created_at) BETWEEN ? AND ?
    ");
    $disc_stmt->bind_param("iss", $institution_id, $start_date, $end_date);
    $disc_stmt->execute();
    $res = $disc_stmt->get_result()->fetch_assoc();
    $total_discount = $res['total_disc'] ?? 0;
    $disc_stmt->close();

    $pend_stmt = $conn->prepare("
        SELECT 
            SUM(GREATEST(0, total_amount - paid_amount - COALESCE(discount_amount, 0))) as total_pending
        FROM fee_invoices 
        WHERE institution_id = ? 
        AND status IN ('unpaid', 'partial')
        AND DATE(created_at) BETWEEN ? AND ?
    ");
    $pend_stmt->bind_param("iss", $institution_id, $start_date, $end_date);
    $pend_stmt->execute();
    $res = $pend_stmt->get_result()->fetch_assoc();
    $total_pending = $res['total_pending'] ?? 0;
    $pend_stmt->close();

    // Details
    $pay_query = "
        SELECT 
            p.id as receipt_id, 
            p.amount, 
            p.created_at as payment_date, 
            p.payment_method, 
            i.title as invoice_title, 
            s.name as student_name, 
            s.roll_no, 
            s.class_name,
            sess.name as session_name
        FROM fee_payments p
        JOIN fee_invoices i ON p.invoice_id = i.id
        JOIN students s ON i.student_id = s.id
        LEFT JOIN academic_sessions sess ON p.session_id = sess.id
        WHERE p.institution_id = ?
        AND DATE(p.created_at) BETWEEN ? AND ?
        ORDER BY p.created_at DESC
    ";
    $pay_stmt = $conn->prepare($pay_query);
    $pay_stmt->bind_param("iss", $institution_id, $start_date, $end_date);
    $pay_stmt->execute();
    $pay_res = $pay_stmt->get_result();
    while ($row = $pay_res->fetch_assoc()) {
        $payments[] = $row;
    }
    $pay_stmt->close();
}

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Fee Reports - ScholarAims</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <!-- DataTables CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/datatables.net-bs5@1.13.6/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/datatables.net-buttons-bs5@2.4.2/css/buttons.bootstrap5.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo time(); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
<?php endif; ?>

<style nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
    .finance-container { background-color: #F4F6FA !important; min-height: calc(100vh - 100px); margin: -24px; padding: 24px; }
    @media (max-width: 767.98px) { .finance-container { margin: 0px !important; padding: 16px 8px !important; } }
    .head-header { font-weight: 800; letter-spacing: -0.5px; color: #1e293b; }
    .stat-card { border-radius: 16px; transition: transform 0.2s, box-shadow 0.2s; border: none; overflow: hidden; position: relative; }
    .stat-card:hover { transform: translateY(-3px); box-shadow: 0 10px 20px rgba(0,0,0,0.05); }
    .filter-btn { transition: all 0.2s; }
    .filter-btn:hover { background-color: #e2e8f0 !important; color: #1e293b !important; }
    .filter-btn.active { background-color: #4B49AC !important; color: white !important; }
    .dt-buttons .btn { margin-right: 5px; border-radius: 20px; font-size: 0.85rem; font-weight: 600; border: none; }
    .table-compact th { padding: 10px !important; font-size: 0.85rem; font-weight: 700; background: #f8fafc; color: #475569; text-transform: uppercase; border: none; }
    .table-compact td { padding: 10px !important; font-size: 0.85rem; vertical-align: middle; border-bottom: 1px solid #f8fafc; }
    .table-compact tfoot th { border: none; }
    .fee-report-search-input { padding-left: 15px; }
    .fee-report-title-icon { font-size: 1.8rem; }
    .fee-report-stat-label { letter-spacing: 0.5px; font-size: 0.8rem; }
    .fee-report-stat-icon { width: 48px; height: 48px; }
</style>

<?php if (!$isAjax) include('../includes/layout/nav.php'); ?>

<div class="finance-container">
    <div class="container-fluid px-2 px-md-4 pt-4">
        
        <!-- Header -->
        <div class="d-md-flex align-items-center justify-content-between gap-3 mb-4">
            <div class="mb-3 mb-md-0">
                <h2 class="head-header d-flex align-items-center gap-3 mb-1">
                    <i class="fas fa-chart-line text-primary fee-report-title-icon"></i>
                    Fee Reports & Analytics
                </h2>
                <p class="text-secondary mb-0 small"><i class="fas fa-calendar-alt me-1"></i> Generate detailed collection reports</p>
            </div>
        </div>

        <!-- Filters Section -->
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-4">
                <form id="reportFilterForm" class="row g-3 align-items-end" data-fee-reports-submit="filter">
                    <div class="col-12 col-md-auto">
                        <label class="form-label small fw-bold text-muted mb-2">Quick Filters</label>
                        <div class="d-flex gap-2 flex-wrap">
                            <button type="button" class="btn btn-light border-0 text-secondary fw-bold rounded-pill filter-btn <?php echo $filter == 'this_week' ? 'active' : ''; ?>" data-fee-reports-filter="this_week">This Week</button>
                            <button type="button" class="btn btn-light border-0 text-secondary fw-bold rounded-pill filter-btn <?php echo $filter == 'this_month' ? 'active' : ''; ?>" data-fee-reports-filter="this_month">This Month</button>
                            <button type="button" class="btn btn-light border-0 text-secondary fw-bold rounded-pill filter-btn <?php echo $filter == 'this_year' ? 'active' : ''; ?>" data-fee-reports-filter="this_year">This Year</button>
                            <button type="button" class="btn btn-light border-0 text-secondary fw-bold rounded-pill filter-btn <?php echo $filter == 'custom' ? 'active' : ''; ?>" data-fee-reports-filter="custom">Custom Range</button>
                        </div>
                        <input type="hidden" name="filter" id="filterType" value="<?php echo htmlspecialchars($filter); ?>">
                    </div>

                    <div id="customDateRange" class="col-12 col-md-auto d-flex gap-2 align-items-end <?php echo $filter == 'custom' ? '' : 'd-none'; ?>">
                        <div>
                            <label class="form-label small fw-bold text-muted mb-2">Start Date</label>
                            <input type="date" name="start_date" id="startDate" class="form-control rounded-pill px-3" value="<?php echo htmlspecialchars($start_date); ?>">
                        </div>
                        <div>
                            <label class="form-label small fw-bold text-muted mb-2">End Date</label>
                            <input type="date" name="end_date" id="endDate" class="form-control rounded-pill px-3" value="<?php echo htmlspecialchars($end_date); ?>">
                        </div>
                    </div>

                    <div class="col-12 col-md-auto ms-md-auto">
                        <button type="submit" class="btn btn-primary rounded-pill shadow-sm px-4 py-2 fw-bold w-100">
                            <i class="fas fa-sync-alt me-2"></i>Generate Report
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="row g-4 mb-4">
            <div class="col-12 col-md-6 col-xl-4">
                <div class="card stat-card stat-collected bg-white shadow-sm h-100 p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h6 class="fw-bold text-secondary text-uppercase mb-0 fee-report-stat-label">Total Collected</h6>
                        <div class="bg-success bg-opacity-10 text-success rounded-circle d-flex align-items-center justify-content-center fee-report-stat-icon">
                            <i class="fas fa-hand-holding-usd fs-4"></i>
                        </div>
                    </div>
                    <h3 class="fw-bolder text-dark mb-1">
                        <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total_collected, 2); ?>
                    </h3>
                    <div class="small text-muted fw-bold">From <?php echo htmlspecialchars(date('M d, Y', strtotime($start_date)), ENT_QUOTES, 'UTF-8'); ?> to <?php echo htmlspecialchars(date('M d, Y', strtotime($end_date)), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
            
            <div class="col-12 col-md-6 col-xl-4">
                <div class="card stat-card stat-discount bg-white shadow-sm h-100 p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h6 class="fw-bold text-secondary text-uppercase mb-0 fee-report-stat-label">Total Discounts Granted</h6>
                        <div class="bg-warning bg-opacity-10 text-warning rounded-circle d-flex align-items-center justify-content-center fee-report-stat-icon">
                            <i class="fas fa-tags fs-4"></i>
                        </div>
                    </div>
                    <h3 class="fw-bolder text-dark mb-1">
                        <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total_discount, 2); ?>
                    </h3>
                    <div class="small text-muted fw-bold">Invoices generated in period</div>
                </div>
            </div>

            <div class="col-12 col-md-6 col-xl-4">
                <div class="card stat-card stat-pending bg-white shadow-sm h-100 p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h6 class="fw-bold text-secondary text-uppercase mb-0 fee-report-stat-label">Total Pending</h6>
                        <div class="bg-danger bg-opacity-10 text-danger rounded-circle d-flex align-items-center justify-content-center fee-report-stat-icon">
                            <i class="fas fa-exclamation-circle fs-4"></i>
                        </div>
                    </div>
                    <h3 class="fw-bolder text-dark mb-1">
                        <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($total_pending, 2); ?>
                    </h3>
                    <div class="small text-muted fw-bold">From unpaid/partial invoices</div>
                </div>
            </div>
        </div>

        <!-- Detailed Table -->
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-4">
                <h5 class="fw-bold text-dark mb-4 pb-3">
                    <i class="fas fa-list-ol text-primary me-2"></i>Detailed Collection Records
                </h5>
                <div class="table-responsive">
                    <table id="reportsTable" class="table table-compact w-100">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Receipt #</th>
                                <th>Student</th>
                                <th>Class</th>
                                <th>Session</th>
                                <th>Invoice Details</th>
                                <th>Method</th>
                                <th class="text-end">Amount (<?php echo INST_CURRENCY_CODE; ?>)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $p): ?>
                            <tr>
                                <td><?php echo date('M d, Y h:i A', strtotime($p['payment_date'])); ?></td>
                                <td class="fw-bold text-muted">#<?php echo htmlspecialchars($p['receipt_id']); ?></td>
                                <td>
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($p['student_name']); ?></div>
                                    <div class="small text-muted">Roll: <?php echo htmlspecialchars($p['roll_no']); ?></div>
                                </td>
                                <td><?php echo htmlspecialchars($p['class_name']); ?></td>
                                <td><span class="badge bg-secondary rounded-pill"><?php echo htmlspecialchars($p['session_name'] ?? 'N/A'); ?></span></td>
                                <td><?php echo htmlspecialchars($p['invoice_title']); ?></td>
                                <td>
                                    <span class="badge bg-light text-dark border">
                                        <i class="fas fa-<?php echo $p['payment_method'] === 'bank_transfer' ? 'university' : 'money-bill'; ?> text-secondary me-1"></i>
                                        <?php echo ucwords(str_replace('_', ' ', $p['payment_method'])); ?>
                                    </span>
                                </td>
                                <td class="text-end fw-bold text-success">
                                    <?php echo number_format($p['amount'], 2); ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="7" class="text-end fw-bolder fs-6">Grand Total:</th>
                                <th class="text-end fw-bolder fs-6 text-success"><?php echo number_format($total_collected, 2); ?></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div><?php if (!$isAjax): ?>
<!-- DataTables Scripts -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net@1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net-bs5@1.13.6/js/dataTables.bootstrap5.min.js"></script>

<!-- Export Buttons -->
<script src="https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net-buttons-bs5@2.4.2/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.8/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.8/vfs_fonts.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/buttons.print.min.js"></script>
<?php endif; ?>

<script nonce="<?php echo defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
    window.setFilter = function(type) {
        document.getElementById('filterType').value = type;
        document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
        // Find the clicked button safely
        const clickedBtn = document.querySelector('[data-fee-reports-filter="' + type + '"]');
        if (clickedBtn) clickedBtn.classList.add('active');

        if (type === 'custom') {
            document.getElementById('customDateRange').classList.remove('d-none');
        } else {
            document.getElementById('customDateRange').classList.add('d-none');
            window.applyReportFilter(new Event('submit'));
        }
    };

    if (!window.feeReportsDelegatedEventsBound) {
        window.feeReportsDelegatedEventsBound = true;
        document.addEventListener('click', function(event) {
            const button = event.target.closest('[data-fee-reports-filter]');
            if (!button) return;
            event.preventDefault();
            window.setFilter(button.dataset.feeReportsFilter);
        });
        document.addEventListener('submit', function(event) {
            if (!event.target.closest('[data-fee-reports-submit="filter"]')) return;
            window.applyReportFilter(event);
        });
    }

    window.applyReportFilter = function(e) {
        if (e) e.preventDefault();
        const type = document.getElementById('filterType').value;
        let url = 'fee_reports.php?filter=' + type;
        if (type === 'custom') {
            url += '&start_date=' + document.getElementById('startDate').value;
            url += '&end_date=' + document.getElementById('endDate').value;
        }
        
        if (typeof loadModule === 'function') {
            loadModule(url);
        } else {
            window.location.href = url;
        }
    };

    window.initFeeReportsTable = function() {
        if (typeof $ !== 'undefined' && $.fn.DataTable && !$.fn.DataTable.isDataTable('#reportsTable')) {
            $('#reportsTable').DataTable({
                "pageLength": 50,
                "ordering": false,
                "dom": '<"d-flex justify-content-between align-items-center mb-3"<"d-flex gap-2"B><"d-flex gap-2"f>>rt<"d-flex justify-content-between align-items-center mt-3"ip>',
                "buttons": [
                    {
                        extend: 'excelHtml5',
                        text: '<i class="fas fa-file-excel"></i> Excel',
                        className: 'btn btn-success shadow-sm border-0',
                        title: 'Fee Collection Report'
                    },
                    {
                        extend: 'pdfHtml5',
                        text: '<i class="fas fa-file-pdf"></i> PDF',
                        className: 'btn btn-danger shadow-sm border-0',
                        title: 'Fee Collection Report',
                        orientation: 'landscape',
                        pageSize: 'A4',
                        exportOptions: {
                            columns: ':visible'
                        },
                        customize: function (doc) {
                            doc.styles.title = {
                                alignment: 'center',
                                fontSize: 16,
                                bold: true,
                                color: '#0f172a',
                                margin: [0, 10, 0, 15]
                            };
                            
                            for (var i = 0; i < doc.content.length; i++) {
                                if (doc.content[i].table) {
                                    var tbl = doc.content[i].table;
                                    var colCount = (tbl.body && tbl.body[0]) ? tbl.body[0].length : 8;
                                    var widths = [];
                                    for (var w = 0; w < colCount; w++) {
                                        widths.push('*');
                                    }
                                    tbl.widths = widths;

                                    if (tbl.body && tbl.body.length > 0) {
                                        for (var r = 0; r < tbl.body.length; r++) {
                                            for (var c = 0; c < tbl.body[r].length; c++) {
                                                tbl.body[r][c].alignment = 'center';
                                            }
                                        }
                                    }
                                    doc.content[i].alignment = 'center';
                                    break;
                                }
                            }

                            if (doc.styles.tableHeader) {
                                doc.styles.tableHeader.alignment = 'center';
                                doc.styles.tableHeader.bold = true;
                                doc.styles.tableHeader.fontSize = 10;
                            }
                        }
                    },
                    {
                        extend: 'print',
                        text: '<i class="fas fa-print"></i> Print',
                        className: 'btn btn-dark shadow-sm border-0',
                        title: 'Fee Collection Report'
                    }
                ],
                "language": {
                    "search": "",
                    "searchPlaceholder": "Search records..."
                }
            });
            $('.dataTables_filter input').addClass('form-control rounded-pill border-0 shadow-sm fee-report-search-input');
        } else if (typeof $ !== 'undefined' && (!$.fn.DataTable || !$.fn.dataTable || !$.fn.dataTable.ext || !$.fn.dataTable.ext.buttons || !$.fn.dataTable.ext.buttons.excelHtml5)) {
            if (!window._dtReportsLoading) {
                window._dtReportsLoading = true;
                $.getScript('https://cdn.jsdelivr.net/npm/datatables.net@1.13.6/js/jquery.dataTables.min.js', function() {
                    $.getScript('https://cdn.jsdelivr.net/npm/datatables.net-bs5@1.13.6/js/dataTables.bootstrap5.min.js', function() {
                        $.getScript('https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/dataTables.buttons.min.js', function() {
                            $.getScript('https://cdn.jsdelivr.net/npm/datatables.net-buttons-bs5@2.4.2/js/buttons.bootstrap5.min.js', function() {
                                $.getScript('https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js', function() {
                                    $.getScript('https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.8/pdfmake.min.js', function() {
                                        $.getScript('https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.8/vfs_fonts.js', function() {
                                            $.getScript('https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/buttons.html5.min.js', function() {
                                                $.getScript('https://cdn.jsdelivr.net/npm/datatables.net-buttons@2.4.2/js/buttons.print.min.js', function() {
                                                    window.initFeeReportsTable();
                                                });
                                            });
                                        });
                                    });
                                });
                            });
                        });
                    });
                });
            }
        }
    };
    
    if (typeof $ !== 'undefined') {
        $(document).ready(function() {
            window.initFeeReportsTable();
        });
    }
</script>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
