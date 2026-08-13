<?php
ob_start();

require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

require_once('../includes/app_context.php');
require_once('../includes/database_rate_limiter.php');
require_once('../includes/email_service.php');
require_once('../includes/sms_helper.php');

$securityHelper = new SecurityHelper($conn);
$institution = requireInstitutionApproval($conn);
$institution_id = $institution['id'];
$active_session_id = $institution['active_session_id'] ?? null;

// Fetch Global Settings for SMS/Late Fee info displayed in modals
$set_stmt = $conn->prepare("SELECT enable_sms, enable_sms_fees, late_fee_type, late_fee_value, late_fee_grace_days FROM global_attendance_settings WHERE institution_id = ?");
$set_stmt->bind_param("i", $institution_id);
$set_stmt->execute();
$sms_settings = $set_stmt->get_result()->fetch_assoc();
$set_stmt->close();

$inst_tz_name = $institution['timezone'] ?? 'Asia/Karachi';
try {
    $inst_tz = new DateTimeZone($inst_tz_name);
} catch (Exception $e) {
    $inst_tz = new DateTimeZone('Asia/Karachi');
}

$can_manage_finance = checkPermission('fee_invoices');
if (!$can_manage_finance) {
    if (isset($_GET['ajax']) || isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        die(json_encode(['status' => 'error', 'message' => 'Access Denied.']));
    }
    http_response_code(403);
    die("Access Denied.");
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_email_enabled = !((isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false') || (isset($_ENV['SMTP_FINANCE']) && $_ENV['SMTP_FINANCE'] === 'false'));
$is_sms_enabled = !empty($sms_settings['enable_sms']) && ($sms_settings['enable_sms_fees'] ?? 1);

$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// ============================================================
// DATA QUERIES — Invoices List, Stats, Chart, Filters
// ============================================================

// Structures (for bulk generate + create invoice modals)
$structures = [];
$struct_stmt = $conn->prepare("SELECT fs.*, d.name as dept_name, t.name as tech_name
                               FROM fee_structures fs
                               LEFT JOIN departments d ON fs.department_id = d.id
                               LEFT JOIN technologies t ON fs.technology_id = t.id
                               WHERE fs.institution_id = ? ORDER BY fs.id DESC");
$struct_stmt->bind_param("i", $institution_id);
$struct_stmt->execute();
$res = $struct_stmt->get_result();
while ($r = $res->fetch_assoc()) $structures[] = $r;
$struct_stmt->close();

// Fee Plans (New Dynamic System)
$fee_plans = [];
$plans_stmt = $conn->prepare("SELECT id, name, plan_type FROM fee_plans WHERE institution_id = ? ORDER BY name ASC");
$plans_stmt->bind_param("i", $institution_id);
$plans_stmt->execute();
$p_res = $plans_stmt->get_result();
while ($r = $p_res->fetch_assoc()) $fee_plans[] = $r;
$plans_stmt->close();

// Active Classes
$class_list = [];
$class_stmt = $conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active' ORDER BY class_name ASC");
$class_stmt->bind_param("i", $institution_id);
$class_stmt->execute();
$c_res = $class_stmt->get_result();
while ($r = $c_res->fetch_assoc()) $class_list[] = $r['class_name'];
$class_stmt->close();

// Academic Sessions
$sessions = [];
$sess_stmt = $conn->prepare("SELECT id, name FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
$sess_stmt->bind_param("i", $institution_id);
$sess_stmt->execute();
$s_res = $sess_stmt->get_result();
while ($r = $s_res->fetch_assoc()) $sessions[] = $r;
$sess_stmt->close();

// Departments & Programs
$departments = [];
$dept_stmt = $conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY name ASC");
$dept_stmt->bind_param("i", $institution_id);
$dept_stmt->execute();
$dept_res = $dept_stmt->get_result();
while ($r = $dept_res->fetch_assoc()) {
    $r['programs'] = [];
    $departments[$r['id']] = $r;
}
$dept_stmt->close();

$prog_stmt = $conn->prepare("SELECT id, dept_id, name FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id = ?) ORDER BY name ASC");
$prog_stmt->bind_param("i", $institution_id);
$prog_stmt->execute();
$prog_res = $prog_stmt->get_result();
while ($r = $prog_res->fetch_assoc()) {
    if (isset($departments[$r['dept_id']])) {
        $departments[$r['dept_id']]['programs'][] = $r;
    }
}
$prog_stmt->close();

// Invoice list with search + pagination
$invoices = [];
$q_inv = trim($_GET['q_inv'] ?? '');
$filter_dt = $_GET['filter_dt'] ?? '';
$dt_parts = explode('_', $filter_dt);
$f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
$f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 100;
$offset = ($page - 1) * $limit;

$f_sess = $_GET['f_sess'] ?? '';
$f_view_id = intval($_GET['view_id'] ?? 0);
$where_clauses = ["i.institution_id = ?"];
$params = [$institution_id];
$types = "i";

if ($f_view_id > 0) {
    $where_clauses[] = "i.id = ?";
    $params[] = $f_view_id;
    $types .= "i";
} else {
    if ($f_sess !== 'all') {
        $sess_to_filter = (!empty($f_sess)) ? intval($f_sess) : $active_session_id;
        if ($sess_to_filter > 0) {
            $where_clauses[] = "i.session_id = ?";
            $params[] = $sess_to_filter;
            $types .= "i";
        }
    }
}

// f_sess already handled above

if ($q_inv !== '') {
    $q_inv_escaped = str_replace(['%', '_'], ['\\%', '\\_'], $q_inv);
    $search_val = "%" . $q_inv_escaped . "%";
    $where_clauses[] = "(i.consumer_number LIKE ? OR s.name LIKE ? OR CAST(i.id AS CHAR) LIKE ? OR s.roll_no LIKE ?)";
    $params[] = $search_val;
    $params[] = $search_val;
    $params[] = $search_val;
    $params[] = $search_val;
    $types .= "ssss";
}

if ($f_tech) {
    $where_clauses[] = "s.technology_id = ?";
    $params[] = $f_tech;
    $types .= "i";
} elseif ($f_dept) {
    $where_clauses[] = "t.dept_id = ?";
    $params[] = $f_dept;
    $types .= "i";
}

$f_status = $_GET['f_status'] ?? 'all';
if (!empty($f_status) && $f_status !== 'all') {
    if ($f_status === 'installments') {
        $where_clauses[] = "i.title LIKE ?";
        $params[] = "% (Inst %";
        $types .= "s";
    } else {
        $valid_statuses = ['paid', 'unpaid', 'partial', 'overdue'];
        if (in_array($f_status, $valid_statuses)) {
            $where_clauses[] = "i.status = ?";
            $params[] = $f_status;
            $types .= "s";
        }
    }
}

$where_sql = " WHERE " . implode(" AND ", $where_clauses);

$count_query = "SELECT COUNT(*) FROM fee_invoices i JOIN students s ON i.student_id = s.id LEFT JOIN technologies t ON s.technology_id = t.id" . $where_sql;
$count_stmt = $conn->prepare($count_query);
$count_stmt->bind_param($types, ...$params);
$count_stmt->execute();
$total_records = $count_stmt->get_result()->fetch_row()[0];
$total_pages = ceil($total_records / $limit);
$count_stmt->close();

$query = "SELECT i.*, s.name as student_name, s.class_name, s.roll_no, s.section, t.name as tech_name, d.name as dept_name
          FROM fee_invoices i
          JOIN students s ON i.student_id = s.id
          LEFT JOIN technologies t ON s.technology_id = t.id
          LEFT JOIN departments d ON t.dept_id = d.id
          " . $where_sql . "
          ORDER BY i.id DESC LIMIT ? OFFSET ?";

$params_paginated = array_merge($params, [$limit, $offset]);
$types_paginated = $types . "ii";
$inv_stmt = $conn->prepare($query);
$inv_stmt->bind_param($types_paginated, ...$params_paginated);
$inv_stmt->execute();
$res = $inv_stmt->get_result();
while ($r = $res->fetch_assoc()) $invoices[] = $r;
$inv_stmt->close();

// (Stats and Chart data queries removed)

if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoices - Students Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo time(); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Signika:wght@300;400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
<?php endif; ?>

<style>
    .inv-status { font-size: 0.8rem; padding: 4px 10px; border-radius: 20px; font-weight: 700; text-transform: uppercase; }
    .st-unpaid { background-color: #fee2e2; color: #ef4444; }
    .st-paid { background-color: #dcfce7; color: #16a34a; }
    .st-partial { background-color: #fef9c3; color: #ca8a04; }
    .st-overdue { background-color: #fde8d8; color: #ea580c; }
    .head-header { font-weight: 800; letter-spacing: -0.5px; color: #1e293b; }
    .finance-container { background-color: #F4F6FA !important; min-height: calc(100vh - 100px); margin: -24px; padding: 24px; }
    @media (max-width: 767.98px) { .finance-container { margin: 0px !important; padding: 16px 8px !important; } }
    .pro-search-input { height: 48px; padding-left: 55px; padding-right: 20px; border-radius: 50px; border: 1px solid #e2e8f0; background-color: #fff; font-size: 0.95rem; }
    .pro-search-input:focus { outline: none; border-color: #4B49AC; box-shadow: 0 0 0 4px rgba(75, 73, 172, 0.1); }
    .method-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
    .method-card { background: white; border: 2px solid #eef2f7; border-radius: 16px; padding: 16px; cursor: pointer; transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1); display: flex; flex-direction: column; align-items: center; gap: 8px; position: relative; }
    .method-card:hover { border-color: #4B49AC; transform: translateY(-2px); }
    .method-card.active { border-color: #4B49AC; background-color: rgba(75, 73, 172, 0.05); }
    .method-card.active i { color: #4B49AC; }
    .method-card.active::after { content: '\f058'; font-family: 'Font Awesome 6 Free'; font-weight: 900; position: absolute; top: 8px; right: 8px; color: #4B49AC; font-size: 1rem; }
    .method-card i { font-size: 1.5rem; color: #64748b; }
    .method-card span { font-size: 0.85rem; font-weight: 700; color: #1e293b; }
    .table-compact { font-size: 0.82rem; }
    .table-compact th { padding: 10px 8px !important; font-weight: 700; white-space: nowrap; }
    .table-compact td { padding: 8px 8px !important; }
    .badge-consumer { font-size: 0.7rem !important; padding: 2px 6px !important; }
    .btn-action-sm { width: 32px !important; height: 32px !important; display: flex !important; align-items: center !important; justify-content: center !important; padding: 0 !important; }
    .btn-action-sm i { font-size: 0.75rem !important; }
    .invoice-action-bar { position: fixed; bottom: 30px; left: 50%; transform: translateX(-50%); z-index: 9999; background: #ffffff; border-radius: 50px; padding: 10px 25px; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.1); display: none !important; align-items: center; gap: 15px; border: 1px solid #e2e8f0; }
    .invoice-action-bar.active { display: flex !important; animation: slideUp 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275); }
    @keyframes slideUp { from { transform: translateX(-50%) translateY(100%); opacity: 0; } to { transform: translateX(-50%) translateY(0); opacity: 1; } }
    .action-btn { border: none; background: transparent; color: #64748b; font-size: 0.9rem; font-weight: 600; display: flex; align-items: center; gap: 8px; padding: 8px 16px; border-radius: 20px; transition: all 0.2s; cursor: pointer; }
    .action-btn:hover { background-color: #f1f5f9; color: #1e293b; }
    .action-btn.delete:hover { background-color: #fee2e2; color: #ef4444; }
    .action-btn.print:hover { background-color: #e0f2fe; color: #0284c7; }
    .action-btn.paid:hover { background-color: #dcfce7; color: #16a34a; }
    .vr-divider { width: 1px; height: 24px; background-color: #cbd5e1; margin: 0 5px; }
    @media (max-width: 767.98px) {
        .action-scroll-container { display: grid !important; grid-template-columns: repeat(3, 1fr) !important; gap: 5px !important; width: 100% !important; }
        .action-scroll-container .btn { display: flex !important; flex-direction: column !important; align-items: center !important; justify-content: center !important; gap: 4px !important; padding: 8px 2px !important; font-size: 0.58rem !important; font-weight: 800 !important; text-transform: uppercase; border-radius: 10px !important; height: 65px !important; width: 100% !important; }
        .action-scroll-container .btn i { margin-right: 0 !important; font-size: 1.1rem !important; }
    }
</style>


<?php if (!$isAjax) include('../includes/layout/nav.php'); ?>

<div class="finance-container">
<div class="container-fluid px-2 px-md-4 pt-4">

    <!-- Page Header -->
    <div class="d-md-flex align-items-center justify-content-between gap-3 mb-4">
        <div class="mb-3 mb-md-0">
            <h2 class="head-header d-flex align-items-center gap-3 mb-1">
                <i class="fas fa-file-invoice-dollar text-primary" style="font-size: 1.8rem;"></i>
                Invoices
            </h2>
            <p class="text-secondary mb-0 small"><i class="fas fa-globe me-1"></i> Session-aware • Live financial records</p>
        </div>
        <div class="d-flex gap-2 action-scroll-container">
            <button class="btn btn-success rounded-pill shadow-sm px-4 text-nowrap" data-fee-action="open-voucher-ref">
                <i class="fas fa-money-check-alt me-2"></i><span>Collect Fee</span>
            </button>
            <button class="btn btn-primary rounded-pill shadow-sm px-4 text-nowrap" data-fee-action="show-bulk-modal">
                <i class="fas fa-magic me-2"></i><span>Bulk Tool Kits</span>
            </button>
            <button class="btn btn-primary rounded-pill shadow-sm px-4 text-nowrap" data-fee-action="show-create-invoice-modal">
                <i class="fas fa-plus me-2"></i><span>Create Invoice</span>
            </button>
        </div>
    </div>

    <!-- (Dashboard section removed) -->

    <!-- Invoice Table Card -->
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">

            <!-- Search & Filter Bar -->
            <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-4">
                <div class="d-flex flex-wrap gap-2 flex-grow-1" style="max-width: 820px;">
                    <div class="position-relative flex-grow-1" style="min-width: 150px;">
                        <span class="position-absolute start-0 top-50 translate-middle-y ms-3 text-muted"><i class="fas fa-search"></i></span>
                        <input type="text" id="invoiceSearch" class="form-control rounded-pill ps-5 py-2 border-0 shadow-sm" placeholder="ID, Consumer #, or Student..." value="<?php echo htmlspecialchars($q_inv); ?>">
                    </div>
                    <select id="filterSession" class="form-select rounded-pill border-0 shadow-sm py-2 ps-3 pe-5 flex-grow-1 flex-md-grow-0" style="width: auto; min-width: 130px;">
                        <option value="all" <?php echo ($f_sess === 'all') ? 'selected' : ''; ?>>All Sessions</option>
                        <?php foreach ($sessions as $sess): ?>
                            <option value="<?php echo $sess['id']; ?>" <?php echo ($f_sess == $sess['id'] || (empty($f_sess) && $sess['id'] == $active_session_id)) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sess['name']); ?>
                            </option>

                        <?php endforeach; ?>
                    </select>
                    <select id="filterDeptTech" class="form-select rounded-pill border-0 shadow-sm py-2 ps-3 pe-5 flex-grow-1 flex-md-grow-0" style="width: auto; min-width: 130px;">
                        <option value="">All Departs/Progs</option>
                        <?php foreach ($departments as $dept): ?>
                            <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                <option value="<?php echo $dept['id']; ?>_" <?php echo (($_GET['filter_dt'] ?? '') == $dept['id'] . '_') ? 'selected' : ''; ?>>Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                <?php foreach ($dept['programs'] as $prog): ?>
                                    <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>" <?php echo (($_GET['filter_dt'] ?? '') == $dept['id'] . '_' . $prog['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($prog['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <select id="filterStatus" class="form-select rounded-pill border-0 shadow-sm py-2 ps-3 pe-5 flex-grow-1 flex-md-grow-0" style="width: auto; min-width: 120px;">
                        <option value="all">All Status</option>
                        <option value="paid" <?php echo ($f_status === 'paid') ? 'selected' : ''; ?>>Paid</option>
                        <option value="unpaid" <?php echo ($f_status === 'unpaid') ? 'selected' : ''; ?>>Unpaid</option>
                        <option value="partial" <?php echo ($f_status === 'partial') ? 'selected' : ''; ?>>Partial</option>
                        <option value="installments" <?php echo ($f_status === 'installments') ? 'selected' : ''; ?>>Installments</option>
                        <option value="overdue" <?php echo ($f_status === 'overdue') ? 'selected' : ''; ?>>Overdue</option>
                    </select>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-dark rounded-pill shadow-sm fw-bold px-3 text-nowrap" data-fee-action="open-scanner-modal">
                        <i class="fas fa-clock me-2 text-warning"></i>Late Fees
                    </button>
                    <form id="exportCsvForm" method="POST" action="fees.php" style="display:none;">
                        <input type="hidden" name="action" value="export_invoices">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="q_inv" id="export_q_inv">
                        <input type="hidden" name="f_sess" id="export_f_sess">
                        <input type="hidden" name="filter_dt" id="export_filter_dt">
                        <input type="hidden" name="f_status" id="export_f_status">
                        <input type="hidden" name="page" id="export_page">
                        <input type="hidden" name="limit" id="export_limit">
                    </form>
                    <button type="button" class="btn btn-success rounded-pill shadow-sm fw-bold px-3" data-fee-action="export-csv">
                        <i class="fas fa-file-excel me-2"></i>Export CSV
                    </button>
                    <button class="btn btn-white rounded-circle shadow-sm" title="Refresh" data-fee-action="refresh-module">
                        <i class="fas fa-sync-alt text-primary"></i>
                    </button>
                </div>
            </div>

            <!-- Table -->
            <div class="table-responsive">
                <table class="table table-hover align-middle table-compact">
                    <thead class="bg-light text-secondary">
                        <tr class="text-uppercase small fw-bold">
                            <th style="width: 40px;" class="text-center">
                                <input type="checkbox" class="form-check-input" id="selectAllInvoices">
                            </th>
                            <th class="text-center" style="width: 60px; cursor: pointer;" data-fee-action="sort-table" data-column="1">Ref <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                            <th class="text-center" style="cursor: pointer;" data-fee-action="sort-table" data-column="2">Consumer # <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                            <th style="min-width: 180px;">Student</th>
                            <th>Title</th>
                            <th style="cursor: pointer;" data-fee-action="sort-table" data-column="5">Due Date <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                            <th style="cursor: pointer;" data-fee-action="sort-table" data-column="6">Amount <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                            <th style="cursor: pointer;" data-fee-action="sort-table" data-column="7">Paid <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                            <th class="text-center">Status</th>
                            <th class="text-center" style="width: 170px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($invoices as $inv):
                            $st_cls = 'st-' . htmlspecialchars($inv['status'] ?? '', ENT_QUOTES, 'UTF-8');
                            $consumer_ref = htmlspecialchars($inv['consumer_number'] ?? '—', ENT_QUOTES, 'UTF-8');
                        ?>
                        <tr>
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input invoice-check" value="<?php echo $inv['id']; ?>">
                            </td>
                            <td class="text-center text-muted smaller">#<?php echo htmlspecialchars($inv['id'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="text-center"><span class="badge bg-light text-dark border font-monospace badge-consumer"><?php echo $consumer_ref; ?></span></td>
                            <td>
                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($inv['student_name']); ?></div>
                                <div class="small text-muted" style="font-size: 0.75rem; line-height: 1.2;">
                                    <?php echo htmlspecialchars($inv['class_name'] . ' Class' . (!empty($inv['section']) ? ' ('.$inv['section'].')' : '')); ?>
                                    <?php if ($inv['tech_name']): ?>
                                        <br><span class="text-primary fw-bold" style="font-size: 0.7rem;"><?php echo htmlspecialchars($inv['tech_name']); ?></span>
                                    <?php elseif ($inv['dept_name']): ?>
                                        <br><span class="text-info" style="font-size: 0.7rem;"><?php echo htmlspecialchars($inv['dept_name']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="small"><?php echo htmlspecialchars($inv['title']); ?></td>
                            <td class="small text-nowrap">
                                <?php 
                                    $due_st = strtotime($inv['due_date']);
                                    echo ($due_st && $due_st > 0) ? date('M d, Y', $due_st) : '<span class="text-danger">Not Set</span>'; 
                                ?>
                            </td>
                            <td class="fw-bold"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($inv['total_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="text-success small fw-bold"><?php echo htmlspecialchars(INST_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(number_format($inv['paid_amount'], 2), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="text-center">
                                <span class="inv-status <?php echo $st_cls; ?>"><?php echo htmlspecialchars($inv['status'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td class="text-center text-nowrap">
                                <div class="d-flex justify-content-center gap-1">
                                    <?php if ($inv['status'] !== 'paid'): ?>
                                        <button class="btn btn-sm btn-white text-success border rounded-circle shadow-sm btn-action-sm" data-fee-action="open-payment-modal" data-invoice="<?php echo htmlspecialchars(json_encode($inv), ENT_QUOTES); ?>" title="Collect Payment">
                                            <i class="fas fa-hand-holding-usd"></i>
                                        </button>
                                        <?php if (floatval($inv['paid_amount']) <= 0): ?>
                                            <button class="btn btn-sm btn-white text-info border rounded-circle shadow-sm btn-action-sm" data-fee-action="split-invoice" data-id="<?php echo htmlspecialchars($inv['id'], ENT_QUOTES, 'UTF-8'); ?>" data-total="<?php echo htmlspecialchars($inv['total_amount'], ENT_QUOTES, 'UTF-8'); ?>" data-due-date="<?php echo htmlspecialchars($inv['due_date'], ENT_QUOTES, 'UTF-8'); ?>" title="Split into Installments">
                                                <i class="fas fa-columns"></i>
                                            </button>
                                            <button class="btn btn-sm btn-white text-warning border rounded-circle shadow-sm btn-action-sm" data-fee-action="open-discount-modal" data-id="<?php echo htmlspecialchars($inv['id'], ENT_QUOTES, 'UTF-8'); ?>" data-total="<?php echo htmlspecialchars($inv['total_amount'], ENT_QUOTES, 'UTF-8'); ?>" title="Apply Discount">
                                                <i class="fas fa-percent"></i>
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <button class="btn btn-sm btn-white text-dark border rounded-circle shadow-sm btn-action-sm" data-fee-action="print-challan" data-token="<?php echo htmlspecialchars($inv['token'], ENT_QUOTES, 'UTF-8'); ?>" title="Print Challan">
                                        <i class="fas fa-print"></i>
                                    </button>
                                    <button class="btn btn-sm btn-white text-primary border rounded-circle shadow-sm btn-action-sm" data-fee-action="open-ledger" data-student-id="<?php echo (int)$inv['student_id']; ?>" title="View Ledger">
                                        <i class="fas fa-list-ul"></i>
                                    </button>
                                    <?php if ($is_email_enabled): ?>
                                    <button class="btn btn-sm btn-white text-info border rounded-circle shadow-sm btn-action-sm" data-fee-action="resend-email" data-id="<?php echo (int)$inv['id']; ?>" title="Resend Email">
                                        <i class="far fa-envelope"></i>
                                    </button>
                                    <?php endif; ?>
                                    <?php if ($is_sms_enabled): ?>
                                    <button class="btn btn-sm btn-white text-warning border rounded-circle shadow-sm btn-action-sm" data-fee-action="resend-sms" data-id="<?php echo (int)$inv['id']; ?>" title="Resend SMS">
                                        <i class="fas fa-sms"></i>
                                    </button>
                                    <?php endif; ?>
                                    <?php if ($inv['status'] !== 'paid'): ?>
                                        <button class="btn btn-sm btn-white text-danger border rounded-circle shadow-sm btn-action-sm" data-fee-action="delete-invoice" data-id="<?php echo (int)$inv['id']; ?>" title="Delete Invoice">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($invoices)): ?>
                        <tr><td colspan="10" class="text-center py-5 text-muted"><i class="fas fa-file-invoice fa-2x mb-3 d-block opacity-25"></i>No invoices found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($total_pages > 1): ?>
            <div class="px-4 py-3 border-top bg-light d-flex justify-content-between align-items-center rounded-bottom-4">
                <div class="text-muted small">
                    Showing <b><?php echo $offset + 1; ?></b> to <b><?php echo min($offset + $limit, $total_records); ?></b> of <b><?php echo $total_records; ?></b>
                </div>
                <nav>
                    <ul class="pagination pagination-sm mb-0 gap-1">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark" href="#" data-fee-action="page-search" data-page="<?php echo $page - 1; ?>"><i class="fas fa-chevron-left small"></i></a>
                        </li>
                        <?php
                        $start_page = max(1, $page - 2);
                        $end_page   = min($total_pages, $page + 2);
                        if ($start_page > 1) {
                            echo '<li class="page-item"><a class="page-link rounded-2 border-0 shadow-none bg-white text-dark" href="#" data-fee-action="page-search" data-page="1">1</a></li>';
                            if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link border-0 bg-transparent text-muted">...</span></li>';
                        }
                        for ($i = $start_page; $i <= $end_page; $i++):
                        ?>
                            <li class="page-item <?php echo $page == $i ? 'active' : ''; ?>">
                                <a class="page-link rounded-2 border-0 shadow-none <?php echo $page == $i ? 'text-white' : 'bg-white text-dark'; ?>" style="<?php echo $page == $i ? 'background-color: #0056b3 !important;' : ''; ?>" href="#" data-fee-action="page-search" data-page="<?php echo $i; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor;
                        if ($end_page < $total_pages) {
                            if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link border-0 bg-transparent text-muted">...</span></li>';
                            echo '<li class="page-item"><a class="page-link rounded-2 border-0 shadow-none bg-white text-dark" href="#" data-fee-action="page-search" data-page="'.$total_pages.'">'.$total_pages.'</a></li>';
                        }
                        ?>
                        <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                            <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark" href="#" data-fee-action="page-search" data-page="<?php echo $page + 1; ?>"><i class="fas fa-chevron-right small"></i></a>
                        </li>
                    </ul>
                </nav>
            </div>
            <?php endif; ?>
        </div>
    </div>

</div><!-- end container-fluid -->
</div><!-- end finance-container -->

<!-- Floating Selection Toolbar -->
<div class="invoice-action-bar" id="invoiceToolbar">
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-primary rounded-pill" id="selectedCount">0</span>
        <span class="small fw-bold text-secondary">Selected</span>
    </div>
    <div class="vr-divider"></div>
    <button class="action-btn print" data-fee-action="bulk-print">
        <i class="fas fa-print"></i> Bulk Print
    </button>
    <button class="action-btn paid" data-fee-action="bulk-mark-paid">
        <i class="fas fa-check-double"></i> Mark Paid
    </button>
    <button class="action-btn delete" data-fee-action="bulk-delete">
        <i class="fas fa-trash-alt"></i> Delete
    </button>
</div>

<!-- ============================================================ -->
<!-- MODALS                                                        -->
<!-- ============================================================ -->

<!-- Payment Modal -->
<div class="modal fade" id="payModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
            <div class="modal-header border-0 bg-light py-3">
                <h5 class="modal-title fw-bold text-dark"><i class="fas fa-cash-register me-2 text-primary"></i>Collect Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <form id="recordPaymentForm" data-ajax-self="true" data-fee-submit="submit-payment">
                    <input type="hidden" name="action" value="record_payment">
                    <input type="hidden" name="invoice_id" id="payInvId">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="p-4 bg-white border-bottom">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; min-width: 50px;">
                                <i class="fas fa-user-graduate"></i>
                            </div>
                            <div>
                                <h6 class="fw-bold mb-0 text-dark" id="payStudentName" style="font-size: 1.1rem;">—</h6>
                                <div class="small text-muted" id="payStudentMeta">—</div>
                            </div>
                        </div>
                        <div class="row g-2">
                            <div class="col-6 d-flex">
                                <div class="p-3 rounded-4 border bg-light bg-opacity-50 w-100">
                                    <small class="text-secondary d-block mb-1 text-uppercase fw-bold" style="font-size: 0.65rem;">Voucher Ref</small>
                                    <span class="fw-bold text-dark d-block" id="payInvRef">#000</span>
                                </div>
                            </div>
                            <div class="col-6 d-flex">
                                <div class="p-3 rounded-4 border bg-light bg-opacity-50 w-100">
                                    <small class="text-secondary d-block mb-1 text-uppercase fw-bold" style="font-size: 0.65rem;">Amount Paid</small>
                                    <span class="fw-bold text-success d-block" id="payAlreadyPaid"><?php echo INST_CURRENCY_SYMBOL; ?> 0.00</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="p-4 bg-light">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label fw-bold small text-secondary">PAYMENT AMOUNT <span class="text-danger">*</span></label>
                                <div class="input-group input-group-lg shadow-sm">
                                    <span class="input-group-text bg-white border-end-0 text-muted" style="border-radius: 12px 0 0 12px;"><?php echo INST_CURRENCY_SYMBOL; ?></span>
                                    <input type="number" step="0.01" name="amount" id="payAmount" class="form-control border-start-0 fw-bold" style="border-radius: 0 12px 12px 0;" placeholder="0.00" required>
                                </div>
                                <div class="d-flex justify-content-between mt-2 px-1">
                                    <small class="text-muted">Remaining Balance:</small>
                                    <small class="fw-bold text-danger" id="payOutstanding"><?php echo INST_CURRENCY_SYMBOL; ?> 0.00</small>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-bold small text-secondary mb-3">SELECT PAYMENT METHOD</label>
                                <input type="hidden" name="method" id="selectedMethod" value="cash">
                                <div class="method-grid">
                                    <div class="method-card active" data-fee-action="select-method" data-method="cash">
                                        <i class="fas fa-money-bill-wave"></i><span>Cash</span>
                                    </div>
                                    <div class="method-card" data-fee-action="select-method" data-method="bank_transfer">
                                        <i class="fas fa-university"></i><span>Bank Transfer</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="p-4">
                        <button type="submit" class="btn btn-primary w-100 rounded-pill py-3 fw-bold shadow-lg">
                            <i class="fas fa-check-circle me-2"></i>CONFIRM & RECORD PAYMENT
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Collect by Voucher Ref Modal -->
<div class="modal fade" id="voucherRefModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Collect by Voucher ID</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-secondary small mb-4">Enter the Voucher ID (e.g. #210) or Consumer Number to record a payment.</p>
                <form data-ajax-self data-fee-submit="find-invoice-by-ref">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Voucher ID / Consumer #</label>
                        <input type="text" id="voucherRefInput" class="form-control form-control-lg rounded-pill px-4" placeholder="Enter here..." required>
                    </div>
                    <button type="submit" class="btn btn-success w-100 rounded-pill py-2 fw-bold" id="findVoucherBtn">Find & Collect</button>
                    <div id="voucherLookupMsg" class="mt-3 text-center small fw-bold"></div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Generate Modal -->
<div class="modal" id="bulkModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg bg-white">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Bulk Generate Invoices</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form id="bulkForm" data-ajax-self data-fee-submit="submit-bulk-gen">
                    <input type="hidden" name="action" value="bulk_generate">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="custom_amount" id="bulkCustomAmount" value="0">
                    <div class="mb-3">
                        <label class="form-label fw-bold text-primary">Billing Method</label>
                        <select class="form-select border-primary fw-bold" name="billing_mode" id="bulkBillingMode" required>
                            <option value="auto" style="color: #4B49AC;">[AUTO] Use Student's Assigned Fee Plan</option>
                            <option value="plan">Use Specific Fee Plan (Select below)</option>
                            <option value="fixed">Use Fixed Fee Type (Select below)</option>
                        </select>
                    </div>

                    <!-- Plan Selection (Hidden by default) -->
                    <div id="bulkPlanSection" class="mt-3 d-none">
                        <label class="form-label fw-bold text-primary small">Select Fee Plan</label>
                        <select class="form-select border-primary" name="fee_plan_id" id="bulkPlanSelect">
                            <option value="">-- Select Plan --</option>
                            <?php foreach ($fee_plans as $plan): ?>
                                <option value="<?php echo $plan['id']; ?>"><?php echo htmlspecialchars($plan['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div id="bulkPlanBreakdown" class="mt-2 d-none">
                            <div id="bulkItemsList" class="bg-white rounded-3 p-2 border border-primary border-opacity-25" style="max-height: 120px; overflow-y: auto;">
                                <!-- Items populated by JS -->
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-2 px-2 py-2 bg-primary bg-opacity-10 rounded-3 border border-primary border-opacity-25">
                                <span class="small fw-bold text-primary text-uppercase" style="letter-spacing: 0.5px;">Total Plan Amount</span>
                                <span class="fw-bolder text-primary h6 mb-0" id="bulkPlanTotalDisplay"><?php echo INST_CURRENCY_SYMBOL; ?> 0</span>
                            </div>
                        </div>
                    </div>

                    <!-- Fixed Structure (Hidden by default) -->
                    <div id="bulkFixedSection" class="mt-3 d-none">
                        <label class="form-label fw-bold small text-secondary">Select Fee Type</label>
                        <select class="form-select" name="structure_id" id="bulkStructureSelect">
                            <option value="">-- Select Structure --</option>
                            <?php foreach ($structures as $st): ?>
                                <option value="<?php echo $st['id']; ?>" data-amount="<?php echo $st['amount']; ?>">
                                    <?php echo htmlspecialchars($st['title']); ?> (<?php echo INST_CURRENCY_SYMBOL; ?> <?php echo $st['amount']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Target Class</label>
                        <select class="form-select" name="target_class" data-fee-change="update-bulk-count" required>
                            <option value="All">All Classes</option>
                            <?php foreach ($class_list as $cls): ?>
                                <option value="<?php echo htmlspecialchars($cls); ?>"><?php echo htmlspecialchars($cls); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Target Department / Program</label>
                        <select name="target_dept_tech" class="form-select" data-fee-change="update-bulk-count">
                            <option value="">All Departments &amp; Programs</option>
                            <?php foreach ($departments as $dept): ?>
                                <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                                    <option value="<?php echo $dept['id']; ?>_">Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                                    <?php foreach ($dept['programs'] as $prog): ?>
                                        <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>"><?php echo htmlspecialchars($prog['name']); ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Due Date</label>
                        <input type="date" class="form-control" name="due_date" required value="<?php echo date('Y-m-d', strtotime('+10 days')); ?>">
                    </div>

                    <!-- Students Count Display -->
                    <div class="d-flex justify-content-between align-items-center mb-4 px-3 py-2 bg-light rounded-3 border border-dashed">
                        <span class="small fw-bold text-secondary text-uppercase" style="letter-spacing: 0.5px;">Students to Invoice (Live)</span>
                        <span class="badge bg-dark rounded-pill fw-bold" id="bulkStudentCount" style="font-size: 0.9rem; padding: 5px 12px;">0</span>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 rounded-pill">Generate Invoices</button>
                    <div id="bulkMsg" class="mt-2 text-center small"></div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Create Single Invoice Modal -->
<div class="modal fade" id="createInvoiceModal">
    <div class="modal-dialog">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Create Single Invoice</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form id="createInvoiceForm" data-ajax-self data-fee-submit="submit-create-invoice">
                    <input type="hidden" name="action" value="create_invoice">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="mb-4">
                        <label class="form-label fw-bold text-dark">1. Select Student</label>
                        <div class="position-relative">
                            <input type="text" id="stdSearchInput" class="form-control form-control-lg rounded-pill px-4 border-2" placeholder="Type Student Name or Roll No..." autocomplete="off">
                            <input type="hidden" name="student_id" id="hiddenStudentId" required>
                            <div id="stdDropdown" class="card position-absolute w-100 shadow-lg border-0 mt-1 d-none" style="z-index: 1050; max-height: 250px; overflow-y: auto;">
                                <ul class="list-group list-group-flush small" id="stdMatchList"></ul>
                            </div>
                        </div>
                    </div>

                    <div id="quickPlanSection" class="p-3 rounded-4 bg-primary bg-opacity-10 border border-primary mb-4">
                        <label class="form-label fw-bold text-primary mb-2">2. Billing Plan</label>
                        <select class="form-select form-select-lg rounded-pill border-primary fw-bold text-primary" name="fee_plan_id" id="feePlanSelect">
                            <option value="">-- No Plan / Custom Invoice --</option>
                            <?php foreach ($fee_plans as $plan): ?>
                                <option value="<?php echo $plan['id']; ?>">
                                    <?php echo htmlspecialchars($plan['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text small text-primary opacity-75 mt-1">Assigning a plan automates the Title and Amount.</div>
                        <div id="planItemsBreakdown" class="mt-3 d-none">
                            <label class="form-label small fw-bold text-primary mb-2">Plan Breakdown (Check items to include)</label>
                            <div id="itemsList" class="bg-white rounded-3 p-2 border border-primary border-opacity-25" style="max-height: 150px; overflow-y: auto;">
                                <!-- Items populated by JS -->
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 mb-3 cursor-pointer" data-fee-action="toggle-manual-fields">
                        <span class="text-muted small fw-bold text-uppercase">Review or Custom Options</span>
                        <i class="fas fa-chevron-down text-muted small"></i>
                    </div>

                    <div id="manualFields" class="d-none">
                        <div class="mb-3">
                            <label class="form-label text-muted small fw-bold">Custom Fee Type</label>
                            <select class="form-select form-select-sm" id="feeTypeSelect">
                                <option value="">-- Manual Entry --</option>
                                <?php foreach ($structures as $st): ?>
                                    <option value="<?php echo $st['id']; ?>" data-title="<?php echo htmlspecialchars($st['title']); ?>" data-amount="<?php echo $st['amount']; ?>">
                                        <?php echo htmlspecialchars($st['title']); ?> (<?php echo INST_CURRENCY_SYMBOL; ?> <?php echo $st['amount']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Title</label>
                            <input type="text" name="title" class="form-control" placeholder="Monthly Fee..." data-fee-input="reset-fee-dropdown">
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-bold">Amount (<?php echo INST_CURRENCY_CODE; ?>)</label>
                                <input type="number" step="0.01" name="amount" placeholder="0.00" class="form-control" data-fee-input="reset-fee-dropdown">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold">Due Date</label>
                                <input type="date" name="due_date" class="form-control" value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>">
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 rounded-pill py-3 fw-bold shadow-lg mt-2">
                        <i class="fas fa-check-circle me-2"></i>CREATE INVOICE NOW
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Split Modal -->
<div class="modal fade" id="splitModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4 text-center">
                <div class="bg-info bg-opacity-10 text-info rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 60px; height: 60px;"><i class="fas fa-calendar-alt fs-4"></i></div>
                <h5 class="fw-bold mb-2">Split Invoice</h5>
                <p class="text-muted small mb-3">Customize the due date for each installment.</p>
                <form id="splitForm" data-ajax-self data-fee-submit="submit-split">
                    <input type="hidden" name="action" value="split_invoice">
                    <input type="hidden" name="invoice_id" id="splitInvId">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="row g-2 mb-3">
                        <div class="col-8">
                            <label class="form-label small fw-bold text-muted text-start d-block">Number of Installments</label>
                            <select name="parts" id="splitParts" class="form-select fw-bold">
                                <?php for ($i = 2; $i <= 12; $i++): ?><option value="<?php echo $i; ?>"><?php echo $i; ?> Installments</option><?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-bold text-muted text-start d-block">Total</label>
                            <div class="form-control bg-light fw-bold text-dark border-0" id="splitTotalDisplay">0</div>
                        </div>
                    </div>
                    <div class="text-start mb-2"><label class="form-label small fw-bold text-secondary">Installment Schedule</label></div>
                    <div id="datesContainer" class="bg-light rounded-3 p-3 mb-4" style="max-height: 300px; overflow-y: auto;"></div>
                    <button type="submit" class="btn btn-info w-100 rounded-pill text-white fw-bold">Confirm &amp; Split</button>
                    <button type="button" class="btn btn-light w-100 rounded-pill mt-2 text-muted" data-bs-dismiss="modal">Cancel</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Discount Modal -->
<div class="modal fade" id="discountModal">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4 text-center">
                <div class="bg-warning bg-opacity-10 text-warning rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 60px; height: 60px;"><i class="fas fa-percent fs-4"></i></div>
                <h5 class="fw-bold mb-2">Apply Discount</h5>
                <p class="text-muted small mb-3">Reduce the invoice amount. This cannot be reversed easily.</p>
                <form data-ajax-self data-fee-submit="submit-discount">
                    <input type="hidden" name="action" value="apply_discount">
                    <input type="hidden" name="invoice_id" id="discInvId">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-start d-block">Discount Amount (<?php echo INST_CURRENCY_CODE; ?>)</label>
                        <input type="number" step="0.01" name="discount_amount" class="form-control fw-bold text-center" placeholder="e.g. 500" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-muted text-start d-block">Reason</label>
                        <input type="text" name="discount_reason" class="form-control" placeholder="e.g. Scholarship, Staff Child" required>
                    </div>
                    <button type="submit" class="btn btn-warning w-100 rounded-pill text-dark fw-bold">Apply Discount</button>
                    <button type="button" class="btn btn-light w-100 rounded-pill mt-2 text-muted" data-bs-dismiss="modal">Cancel</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Late Fee Scanner Modal -->
<div class="modal fade" id="scannerModal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg">
            <div class="modal-body p-4">
                <div class="text-center mb-4">
                    <div class="bg-dark bg-opacity-10 text-dark rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 60px; height: 60px;"><i class="fas fa-clock fa-2x"></i></div>
                    <h5 class="fw-bold">Late Fee Scanner</h5>
                    <p class="text-muted small">Find overdue invoices and apply a one-time penalty.</p>
                </div>
                <div id="scanInit" class="text-center py-4">
                    <button class="btn btn-primary rounded-pill px-4 fw-bold" data-fee-action="start-scanner-scan">
                        <i class="fas fa-search me-2"></i>Start Scanning Now
                    </button>
                    <p class="mt-2 small text-muted">Click to check for overdue invoices.</p>
                </div>
                <div id="scanLoading" class="text-center py-4 d-none">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="mt-2 small text-muted">Scanning records...</p>
                </div>
                <div id="scanResult" class="d-none">
                    <div class="alert alert-warning border-0 d-flex align-items-center gap-3">
                        <i class="fas fa-exclamation-triangle fs-4"></i>
                        <div>
                            <h6 class="fw-bold mb-0"><span id="lateCount">0</span> Invoices Overdue</h6>
                            <small>Total Pending Volume: <?php echo INST_CURRENCY_SYMBOL; ?> <span id="lateVol">0</span></small>
                        </div>
                    </div>
                    <div class="card bg-light border-0 rounded-4 mb-4">
                        <div class="card-body p-3">
                            <h6 class="fw-bold small mb-2 text-uppercase text-secondary">Policy Applied:</h6>
                            <div class="d-flex justify-content-between">
                                <span class="small">Penalty Rate:</span>
                                <span class="fw-bold small"><?php echo ($sms_settings['late_fee_type'] === 'percentage' ? $sms_settings['late_fee_value'].'%' : INST_CURRENCY_SYMBOL.' '.$sms_settings['late_fee_value']); ?></span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="small">Grace Period:</span>
                                <span class="fw-bold small"><?php echo intval($sms_settings['late_fee_grace_days'] ?? 0); ?> Days</span>
                            </div>
                        </div>
                    </div>
                    <form data-ajax-self data-fee-submit="submit-late-fee">
                        <input type="hidden" name="action" value="apply_late_fees">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <button type="submit" class="btn btn-dark w-100 rounded-pill py-3 fw-bold shadow-sm">Process Automatic Late Fees</button>
                    </form>
                </div>
                <div id="scanZero" class="d-none text-center py-3">
                    <i class="fas fa-check-circle text-success fa-3x mb-3"></i>
                    <h6 class="fw-bold">All Good!</h6>
                    <p class="text-muted small">No overdue invoices found.</p>
                    <button class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Student Ledger Modal -->
<div class="modal fade" id="ledgerModal">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
            <div class="modal-header bg-white border-bottom py-4 px-4">
                <div class="d-flex align-items-center gap-3">
                    <div class="bg-light rounded-circle d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;"><i class="fas fa-user-graduate text-secondary fs-4"></i></div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0 text-dark" id="ledgerStudentName">Account Statement</h5>
                        <span class="small text-muted" id="ledgerStudentMeta">Student Financial Ledger</span>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="p-4 border-bottom bg-white">
                    <div class="row g-4">
                        <div class="col-md-4"><div class="ps-3 border-start border-3 border-secondary"><div class="small text-muted fw-bold text-uppercase mb-1" style="font-size: 0.7rem;">Total Billed</div><div class="h4 fw-bold mb-0 text-dark" id="lgTotalBilled"><?php echo INST_CURRENCY_CODE; ?> 0</div></div></div>
                        <div class="col-md-4"><div class="ps-3 border-start border-3 border-success"><div class="small text-muted fw-bold text-uppercase mb-1" style="font-size: 0.7rem;">Paid Amount</div><div class="h4 fw-bold text-success mb-0" id="lgTotalPaid"><?php echo INST_CURRENCY_CODE; ?> 0</div></div></div>
                        <div class="col-md-4"><div class="ps-3 border-start border-3 border-danger"><div class="small text-muted fw-bold text-uppercase mb-1" style="font-size: 0.7rem;">Balance Due</div><div class="h4 fw-bold text-danger mb-0" id="lgBalance"><?php echo INST_CURRENCY_CODE; ?> 0</div></div></div>
                    </div>
                </div>
                <div class="px-4 border-bottom bg-light">
                    <ul class="nav nav-pills nav-justified gap-2 py-3">
                        <li class="nav-item"><button class="nav-link active rounded-pill small fw-bold text-uppercase" data-bs-toggle="tab" data-bs-target="#tab-invoices" role="tab">All Invoices</button></li>
                        <li class="nav-item"><button class="nav-link rounded-pill small fw-bold text-uppercase" data-bs-toggle="tab" data-bs-target="#tab-payments" role="tab">Payment History</button></li>
                    </ul>
                </div>
                <div class="tab-content">
                    <div class="tab-pane fade show active" id="tab-invoices" role="tabpanel">
                        <div class="p-4 bg-white"><div class="table-responsive"><table id="ledgerTable" class="table table-sm table-hover align-middle border-0"><thead class="text-secondary small fw-bold text-uppercase" style="background: #f8fafc;"><tr><th class="py-3 ps-3">Date</th><th class="py-3">Title</th><th class="py-3 text-end">Billed</th><th class="py-3 text-end">Discount</th><th class="py-3 text-end">Paid</th><th class="py-3 text-center pe-3">Status</th></tr></thead><tbody id="ledgerTableBody"></tbody></table></div></div>
                    </div>
                    <div class="tab-pane fade" id="tab-payments" role="tabpanel">
                        <div class="p-4 bg-white"><div class="table-responsive"><table id="ledgerPaymentTable" class="table table-sm table-hover align-middle border-0"><thead class="text-secondary small fw-bold text-uppercase" style="background: #f8fafc;"><tr><th class="py-3 ps-3">Date/Time</th><th class="py-3">Invoice Ref</th><th class="py-3">Method</th><th class="py-3 text-end pe-3">Amount</th></tr></thead><tbody id="ledgerPaymentBody"></tbody></table></div></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white border-top py-3">
                <button class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Close</button>
                <button class="btn btn-primary rounded-pill px-4" data-fee-action="print-ledger"><i class="fas fa-print me-2"></i>Print Ledger</button>
            </div>
        </div>
    </div>
</div>

<!-- JAVASCRIPT -->
<script nonce="<?php echo CSP_NONCE; ?>">
// Use var or window property to allow re-initialization during AJAX reloads
window.ACTION_HUB = 'fees.php?ajax=1';
window.MODULE_SELF = 'fee_invoices.php';

// Safe wrapper for declarations that shouldn't be repeated
if (typeof window.FinanceModuleInitialized === 'undefined') {
    window.FinanceModuleInitialized = true;
    // Any one-time global setup can go here
}

window.exportToCsv = function() {
    const q = document.getElementById('invoiceSearch')?.value || '';
    const sess = document.getElementById('filterSession')?.value || 'all';
    const dt = document.getElementById('filterDeptTech')?.value || '';
    const stat = document.getElementById('filterStatus')?.value || 'all';
    
    // Set to form
    document.getElementById('export_q_inv').value = q;
    document.getElementById('export_f_sess').value = sess;
    document.getElementById('export_filter_dt').value = dt;
    document.getElementById('export_f_status').value = stat;
    
    // Optional: Only export current page data if requested
    // Otherwise it exports all filtered records 
    // We'll pass current page info too
    document.getElementById('export_page').value = <?php echo $page; ?>;
    document.getElementById('export_limit').value = <?php echo $limit; ?>;
    
    document.getElementById('exportCsvForm').submit();
};

window.FinanceModule = window.FinanceModule || {};
window.currentCsrfToken = <?php echo json_encode($_SESSION['csrf_token'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

window.updateCsrfState = function(token) {
    if (!token || window.currentCsrfToken === token) return;
    window.currentCsrfToken = token;
    document.querySelectorAll('input[name="csrf_token"]').forEach(el => el.value = token);
};

(function(fm) {
fm.payModal = fm.payModal || null;
fm.bulkModal = fm.bulkModal || null;
fm.createInvModal = fm.createInvModal || null;
fm.vRefModal = fm.vRefModal || null;

function getModal(id) {
    var el = document.getElementById(id);
    if (!el || typeof bootstrap === 'undefined') return null;
    if (el.parentNode !== document.body) {
        document.querySelectorAll('body > #' + id).forEach(node => {
            if (node !== el) { const old = bootstrap.Modal.getInstance(node); if (old) old.dispose(); node.remove(); }
        });
        document.body.appendChild(el);
    }
    return bootstrap.Modal.getOrCreateInstance(el, { backdrop: true, keyboard: true, focus: true });
}

// --- Payment ---
window.openPaymentModal = function(inv) {
    const form = document.getElementById('recordPaymentForm');
    if (form) form.reset();
    document.getElementById('payInvId').value = inv.id;
    document.getElementById('payStudentName').innerText = inv.student_name;
    const meta = document.getElementById('payStudentMeta');
    if (meta) meta.innerText = (inv.class_name || 'N/A') + ' Class | Roll #' + (inv.roll_no || 'N/A');
    const ref = document.getElementById('payInvRef');
    if (ref) ref.innerText = '#' + inv.id + (inv.consumer_number ? ' (' + inv.consumer_number + ')' : '');
    const pending = parseFloat(inv.total_amount) - parseFloat(inv.paid_amount);
    document.getElementById('payOutstanding').innerText = '<?php echo INST_CURRENCY_SYMBOL; ?> ' + pending.toFixed(2);
    document.getElementById('payAmount').value = pending.toFixed(2);
    const paid = document.getElementById('payAlreadyPaid');
    if (paid) paid.innerText = '<?php echo INST_CURRENCY_SYMBOL; ?> ' + parseFloat(inv.paid_amount).toFixed(2);
    var modal = getModal('payModal');
    if (modal) { fm.payModal = modal; modal.show(); }
};

window.submitPayment = function(e) {
    if (e) {
        e.preventDefault();
        e.stopPropagation();
    }
    const form = e.target;
    const btn = form.querySelector('button[type="submit"]');
    const originalText = btn ? btn.innerHTML : '';
    
    if (btn) { 
        btn.disabled = true; 
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Recording...'; 
    }
    
    const fd = new FormData(form);
    fd.set('csrf_token', window.currentCsrfToken);
    
    fetch(ACTION_HUB, { method: 'POST', body: fd })
    .then(r => {
        if (!r.ok) throw new Error('Network response was not ok');
        return r.json();
    })
    .then(d => {
        if (d.new_csrf) window.updateCsrfState(d.new_csrf);
        if (d.status === 'success') {
            if (fm.payModal) fm.payModal.hide();
            if (typeof showToast === 'function') showToast(d.message || 'Payment recorded', 'success');
            loadModule(MODULE_SELF);
        } else {
            if (btn) { btn.disabled = false; btn.innerHTML = originalText; }
            if (typeof showToast === 'function') showToast(d.message || 'Error recording payment', 'danger');
        }
    }).catch(err => { 
        if (btn) { btn.disabled = false; btn.innerHTML = originalText; } 
        console.error("Payment Submission Error:", err);
        if (typeof showToast === 'function') showToast('System Error: Failed to process payment record.', 'danger');
    });
    
    return false;
};

// --- Bulk Generate ---
window.showBulkModal = function() {
    var modal = getModal('bulkModal');
    if (modal) {
        fm.bulkModal = modal;
        modal.show();
        const form = document.getElementById('bulkForm');
        if (form) {
            form.reset();
            const modeSelect = document.getElementById('bulkBillingMode');
            if (modeSelect) window.toggleBulkBilling(modeSelect);
            const msg = document.getElementById('bulkMsg');
            if (msg) msg.innerHTML = '';
            window.updateBulkCount();
        }
    }
};

window.submitBulkGen = function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    if (!btn) return;
    const originalText = btn.innerText;
    btn.disabled = true; btn.innerText = 'Processing...';
    
    const fd = new FormData(e.target);
    fd.set('csrf_token', window.currentCsrfToken);
    
    fetch(ACTION_HUB, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.new_csrf) window.updateCsrfState(d.new_csrf);
        if (d.status === 'success') {
            if (fm.bulkModal) fm.bulkModal.hide();
            // Clear processing text and reset button state
            const btn = document.querySelector('#bulkForm button[type="submit"]');
            if (btn) { 
                btn.disabled = false; 
                btn.innerHTML = '<i class="fas fa-magic me-2"></i>Generate Invoices'; 
            }
            if (typeof showToast === 'function') showToast(d.message, 'success');
            loadModule(MODULE_SELF);
        } else {
            btn.disabled = false; btn.innerText = originalText;
            const msg = document.getElementById('bulkMsg');
            if (msg) msg.innerHTML = `<div class="alert alert-danger border-0 small py-2 mt-2"><i class="fas fa-exclamation-circle me-2"></i>${d.message || 'Error'}</div>`;
        }
    }).catch(err => { 
        console.error(err); 
        btn.disabled = false; btn.innerText = originalText; 
        const msg = document.getElementById('bulkMsg');
        if (msg) msg.innerHTML = `<div class="alert alert-danger border-0 small py-2 mt-2">Network Error: Failed to reach server.</div>`;
    });
};

window.updateBulkCount = function() {
    const form = document.getElementById('bulkForm');
    if (!form) return;
    const countBadge = document.getElementById('bulkStudentCount');
    if (countBadge) countBadge.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    
    const fd = new FormData(form);
    fd.set('action', 'get_bulk_student_count');
    fd.set('csrf_token', window.currentCsrfToken);
    
    fetch(window.ACTION_HUB, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.status === 'success') {
            if (countBadge) countBadge.innerText = d.count;
        }
    }).catch(() => { if (countBadge) countBadge.innerText = '0'; });
};

// --- Create Invoice ---
window.showCreateInvoiceModal = function() {
    var modal = getModal('createInvoiceModal');
    if (modal) { fm.createInvModal = modal; modal.show(); }
};

window.submitCreateInvoice = function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    if (!btn) return;
    const originalText = btn.innerHTML;
    btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Creating...';
    
    const fd = new FormData(e.target);
    const planId = fd.get('fee_plan_id');

    // Manual Validation
    if (!fd.get('student_id')) { 
        if (typeof showToast === 'function') showToast('Please select a student', 'warning'); 
        btn.disabled = false; btn.innerHTML = originalText; return; 
    }
    
    // If no plan selected, Title and Amount are strictly required
    if (!planId) {
        if (!fd.get('title')) { 
            if (typeof showToast === 'function') showToast('Invoice Title is required', 'warning'); 
            btn.disabled = false; btn.innerHTML = originalText; return; 
        }
        if (!fd.get('amount') || parseFloat(fd.get('amount')) <= 0) { 
            if (typeof showToast === 'function') showToast('Valid Amount is required', 'warning'); 
            btn.disabled = false; btn.innerHTML = originalText; return; 
        }
    }
    
    if (!fd.get('due_date')) { 
        if (typeof showToast === 'function') showToast('Due Date is required', 'warning'); 
        btn.disabled = false; btn.innerHTML = originalText; return; 
    }

    fd.set('csrf_token', window.currentCsrfToken);
    fetch(ACTION_HUB, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.new_csrf) window.updateCsrfState(d.new_csrf);
        if (d.status === 'success') {
            if (fm.createInvModal) fm.createInvModal.hide();
            if (typeof showToast === 'function') showToast(d.message, 'success');
            loadModule(MODULE_SELF);
        } else {
            btn.disabled = false; btn.innerHTML = originalText;
            if (typeof showToast === 'function') showToast(d.message || 'Error creating invoice', 'danger');
        }
    }).catch(err => { btn.disabled = false; btn.innerHTML = originalText; console.error(err); });
};

// --- Collect by Voucher Ref ---
window.openVoucherRefModal = function() {
    var modal = getModal('voucherRefModal');
    if (modal) {
        fm.vRefModal = modal;
        document.getElementById('voucherRefInput').value = '';
        document.getElementById('voucherLookupMsg').innerText = '';
        modal.show();
    }
};

window.findInvoiceByRef = function(e) {
    e.preventDefault();
    const ref = document.getElementById('voucherRefInput').value.trim();
    const btn = document.getElementById('findVoucherBtn');
    const msg = document.getElementById('voucherLookupMsg');
    btn.disabled = true; btn.innerText = 'Searching...'; msg.innerText = '';
    const fd = new FormData();
    fd.append('action', 'find_invoice_by_ref');
    fd.append('ref', ref);
    fd.append('csrf_token', window.currentCsrfToken);
    fetch(ACTION_HUB, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        btn.disabled = false; btn.innerText = 'Find & Collect';
        if (d.status === 'success') {
            if (fm.vRefModal) fm.vRefModal.hide();
            setTimeout(() => openPaymentModal(d.invoice), 350);
        } else {
            msg.className = 'text-danger'; msg.textContent = d.message;
        }
    }).catch(err => { btn.disabled = false; btn.innerText = 'Find & Collect'; console.error(err); });
};

// --- Delete Invoice ---
window.deleteInvoice = function(id) {
    window.smartConfirm('Delete Invoice', 'Are you sure you want to delete this invoice? This cannot be undone.', function() {
        const fd = new FormData();
        fd.append('action', 'delete_invoice');
        fd.append('id', id);
        fd.append('csrf_token', window.currentCsrfToken);
        fetch(ACTION_HUB, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') { if (typeof showToast === 'function') showToast('Invoice deleted.', 'success'); loadModule(MODULE_SELF); }
            else { if (typeof showToast === 'function') showToast(d.message || 'Error', 'danger'); }
        });
    });
};

// --- Bulk Delete ---
window.toggleAllInvoices = function(source) {
    document.querySelectorAll('.invoice-check').forEach(cb => cb.checked = source.checked);
    updateToolbar();
};

window.updateToolbar = function() {
    const checkboxes = document.querySelectorAll('.invoice-check:checked');
    let toolbar = document.getElementById('invoiceToolbar');
    const countSpan = document.getElementById('selectedCount');
    if (toolbar) {
        if (checkboxes.length > 0) { toolbar.classList.add('active'); if (countSpan) countSpan.innerText = checkboxes.length; }
        else { toolbar.classList.remove('active'); }
    }
    const allChecks = document.querySelectorAll('.invoice-check');
    const selectAll = document.getElementById('selectAllInvoices');
    if (selectAll) {
        selectAll.checked = (allChecks.length > 0 && checkboxes.length === allChecks.length);
        selectAll.indeterminate = (checkboxes.length > 0 && checkboxes.length < allChecks.length);
    }
};

window.deleteSelectedInvoices = function() {
    const checkboxes = document.querySelectorAll('.invoice-check:checked');
    if (checkboxes.length === 0) return;
    const ids = Array.from(checkboxes).map(cb => cb.value);
    window.smartConfirm('Bulk Delete', `Are you sure you want to delete ${ids.length} invoices?`, () => {
        const fd = new FormData();
        fd.append('action', 'bulk_delete_invoices');
        ids.forEach(id => fd.append('ids[]', id));
        fd.append('csrf_token', window.currentCsrfToken);
        fetch(ACTION_HUB, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') { if (typeof showToast === 'function') showToast(d.message, 'success'); loadModule(MODULE_SELF); }
            else { if (typeof showToast === 'function') showToast(d.message || 'Error', 'danger'); }
        }).catch(err => console.error(err));
    });
};

window.bulkMarkAsPaid = function() {
    const checkboxes = document.querySelectorAll('.invoice-check:checked');
    if (checkboxes.length === 0) return;
    const ids = Array.from(checkboxes).map(cb => cb.value);
    window.smartConfirm('Bulk Mark Paid', `Are you sure you want to mark ${ids.length} invoices as fully PAID? This will update their balance to zero.`, () => {
        const fd = new FormData();
        fd.append('action', 'bulk_mark_paid');
        ids.forEach(id => fd.append('ids[]', id));
        fd.append('csrf_token', window.currentCsrfToken);
        fetch(ACTION_HUB, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') { if (typeof showToast === 'function') showToast(d.message, 'success'); loadModule(MODULE_SELF); }
            else { if (typeof showToast === 'function') showToast(d.message || 'Error', 'danger'); }
        }).catch(err => console.error(err));
    });
};

window.bulkPrintSelected = function() {
    const checkboxes = document.querySelectorAll('.invoice-check:checked');
    if (checkboxes.length === 0) return;
    const ids = Array.from(checkboxes).map(cb => cb.value);
    
    // First get tokens for these IDs
    const fd = new FormData();
    fd.append('action', 'bulk_get_tokens');
    ids.forEach(id => fd.append('ids[]', id));
    fd.append('csrf_token', window.currentCsrfToken);
    
    fetch(ACTION_HUB, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.status === 'success' && d.tokens.length > 0) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = typeof getAjaxTargetUrl === 'function' ? getAjaxTargetUrl('print_bulk_challans.php') : 'print_bulk_challans.php';
            form.target = '_blank';

            d.tokens.forEach((token) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'tokens[]';
                input.value = token;
                form.appendChild(input);
            });

            const csrf = document.createElement('input');
            csrf.type = 'hidden';
            csrf.name = 'csrf_token';
            csrf.value = window.currentCsrfToken || '';
            form.appendChild(csrf);

            document.body.appendChild(form);
            form.submit();
            form.remove();
        } else {
            if (typeof showToast === 'function') showToast(d.message || 'Failed to prepare bulk print', 'danger');
        }
    }).catch(err => console.error(err));
};

// --- Resend Email/SMS ---
window.resendInvoiceEmail = function(id) {
    const fd = new FormData();
    fd.append('action', 'resend_invoice_email');
    fd.append('id', id);
    fd.append('csrf_token', window.currentCsrfToken);
    fetch(ACTION_HUB, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => { if (typeof showToast === 'function') showToast(d.message, d.status === 'success' ? 'success' : 'danger'); })
    .catch(err => { console.error(err); if (typeof showToast === 'function') showToast('Network error while resending email.', 'danger'); });
};

window.resendInvoiceSMS = function(id) {
    const fd = new FormData();
    fd.append('action', 'resend_invoice_sms');
    fd.append('id', id);
    fd.append('csrf_token', window.currentCsrfToken);
    fetch(ACTION_HUB, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => { if (typeof showToast === 'function') showToast(d.message, d.status === 'success' ? 'success' : 'danger'); })
    .catch(err => { console.error(err); if (typeof showToast === 'function') showToast('Network error while resending SMS.', 'danger'); });
};

// --- Student Search ---
var stdSearchTimer = null;
window.filterStudents = function(input) {
    if (!input) return;
    const q = input.value;
    const list = document.getElementById('stdMatchList');
    const dropdown = document.getElementById('stdDropdown');
    if (stdSearchTimer) clearTimeout(stdSearchTimer);
    if (q.length < 1) { dropdown.classList.add('d-none'); return; }
    stdSearchTimer = setTimeout(() => {
        const fd = new FormData();
        fd.append('action', 'search_students');
        fd.append('q', q);
        fd.append('csrf_token', window.currentCsrfToken);
        fetch(ACTION_HUB, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (!list) return;
            list.innerHTML = '';
            if (data.length > 0) {
                data.forEach(s => {
                    const li = document.createElement('li');
                    li.className = 'list-group-item list-group-item-action cursor-pointer';
                    li.onclick = () => selectStudent(s.id, s.name, s.class_name, s.roll_number, s.fee_plan_id);
                    const safeName = s.name.replace(/</g, "&lt;").replace(/>/g, "&gt;");
                    const safeClass = s.class_name.replace(/</g, "&lt;").replace(/>/g, "&gt;");
                    const safeRoll = String(s.roll_number).replace(/</g, "&lt;").replace(/>/g, "&gt;");
                    li.innerHTML = `<div class="fw-bold text-dark">${safeName}</div><div class="text-muted small">Roll #: ${safeRoll} • ${safeClass} Class</div>`;
                    list.appendChild(li);
                });
                dropdown.classList.remove('d-none');
            } else { dropdown.classList.add('d-none'); }
        });
    }, 300);
};

window.selectStudent = function(id, name, cls, roll, planId) {
    document.getElementById('stdSearchInput').value = name + ' (Roll: ' + roll + ')';
    document.getElementById('hiddenStudentId').value = id;
    document.getElementById('stdDropdown').classList.add('d-none');
    
    // Auto-select plan if student has one
    if (planId) {
        const planSelect = document.getElementById('feePlanSelect');
        if (planSelect) {
            planSelect.value = planId;
            window.autoFillFromPlan(planSelect);
        }
    }
};

document.addEventListener('click', function(e) {
    const dd = document.getElementById('stdDropdown');
    if (dd && dd.parentElement && !dd.parentElement.contains(e.target)) {
        dd.classList.add('d-none');
    }
});

window.toggleBulkBilling = function(select) {
    const val = select.value;
    document.getElementById('bulkPlanSection').classList.toggle('d-none', val !== 'plan');
    document.getElementById('bulkFixedSection').classList.toggle('d-none', val !== 'fixed');
    
    // Manage requirements
    document.getElementById('bulkPlanSelect').required = (val === 'plan');
    document.getElementById('bulkStructureSelect').required = (val === 'fixed');
};

window.autoFillInvoice = function(select) {
    const opt = select.options[select.selectedIndex];
    const form = select.closest('form');
    if (opt.value) {
        form.querySelector('input[name="title"]').value = opt.getAttribute('data-title');
        form.querySelector('input[name="amount"]').value = opt.getAttribute('data-amount');
        // Clear plan select if choosing manual type
        const planSelect = document.getElementById('feePlanSelect');
        if (planSelect) planSelect.value = "";
    }
};

window.autoFillFromPlan = function(select, context = 'single') {
    const planId = select.value;
    if (!planId) return;
    
    // Show loading state
    const planSection = (context === 'bulk') ? document.getElementById('bulkPlanSection') : document.getElementById('quickPlanSection');
    if (planSection) planSection.style.opacity = '0.5';
    
    // Fetch plan details via AJAX
    const fd = new FormData();
    fd.append('action', 'get_fee_plan_details');
    fd.append('plan_id', planId);
    fd.append('csrf_token', window.currentCsrfToken);
    
    fetch(window.ACTION_HUB, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (planSection) planSection.style.opacity = '1';
        if (d.status === 'success') {
            const form = select.closest('form');
            
            // Only update title/amount for single invoice
            if (context === 'single') {
                form.querySelector('input[name="title"]').value = d.plan.name;
                form.querySelector('input[name="amount"]').value = d.plan.total_amount;
            }
            
            // Populate Breakdown
            const breakdown = (context === 'bulk') ? document.getElementById('bulkPlanBreakdown') : document.getElementById('planItemsBreakdown');
            const itemsList = (context === 'bulk') ? document.getElementById('bulkItemsList') : document.getElementById('itemsList');
            
            if (breakdown && itemsList && d.items) {
                itemsList.innerHTML = '';
                d.items.forEach((item, idx) => {
                    const div = document.createElement('div');
                    div.className = 'd-flex align-items-center justify-content-between p-1 border-bottom border-light';
                    
                    // Allow unchecking in all modes
                    const checkAttr = `checked data-fee-action="recalculate-plan-total" data-context="${context}"`;
                    
                    div.innerHTML = `
                        <div class="d-flex align-items-center gap-2">
                            <input type="checkbox" class="form-check-input plan-item-check" value="${item.amount}" ${checkAttr}>
                            <span class="small text-dark">${item.label}</span>
                        </div>
                        <span class="small fw-bold text-primary"><?php echo INST_CURRENCY_SYMBOL; ?> ${parseFloat(item.amount).toLocaleString()}</span>
                    `;
                    itemsList.appendChild(div);
                });
                
                // Update total display and set initial custom total for bulk
                if (context === 'bulk') {
                    const totalDisp = document.getElementById('bulkPlanTotalDisplay');
                    const totalVal = parseFloat(d.plan.total_amount);
                    if (totalDisp) totalDisp.innerText = '<?php echo INST_CURRENCY_SYMBOL; ?> ' + totalVal.toLocaleString();
                    
                    const customInput = document.getElementById('bulkCustomAmount');
                    if (customInput) customInput.value = totalVal;
                }
                
                breakdown.classList.remove('d-none');
            }

            // Clear manual fee type if choosing plan
            const manualSelect = document.getElementById('feeTypeSelect');
            if (manualSelect) manualSelect.value = "";
        }
    }).catch(() => { if (planSection) planSection.style.opacity = '1'; });
};

window.recalculatePlanTotal = function(context = 'single') {
    let total = 0;
    const itemsSelector = (context === 'bulk') ? '#bulkItemsList .plan-item-check:checked' : '.plan-item-check:checked';
    document.querySelectorAll(itemsSelector).forEach(cb => {
        total += parseFloat(cb.value);
    });
    
    if (context === 'bulk') {
        const totalDisp = document.getElementById('bulkPlanTotalDisplay');
        if (totalDisp) totalDisp.innerText = '<?php echo INST_CURRENCY_SYMBOL; ?> ' + total.toLocaleString();
        
        const customInput = document.getElementById('bulkCustomAmount');
        if (customInput) customInput.value = total;
    } else {
        const amountInput = document.querySelector('#createInvoiceForm input[name="amount"]');
        if (amountInput) amountInput.value = total.toFixed(2);
    }
};
window.resetFeeDropdown = function(input) {
    const form = input.closest('form');
    const select = form ? form.querySelector('select') : null;
    if (select) select.value = "";
};

// --- Payment Method ---
window.selectMethod = function(val, el) {
    document.getElementById('selectedMethod').value = val;
    document.querySelectorAll('.method-card').forEach(c => c.classList.remove('active'));
    el.classList.add('active');
};

// --- Sort Table ---
window.sortFeeInvoicesTable = function(colIdx, th) {
    const table = th.closest('table');
    if (!table) return;
    const tbody = table.querySelector('tbody');
    const rows = Array.from(tbody.querySelectorAll('tr'));
    const asc = th.dataset.sort !== 'asc';
    th.dataset.sort = asc ? 'asc' : 'desc';
    rows.sort((a, b) => {
        const aText = a.cells[colIdx]?.textContent.trim() ?? '';
        const bText = b.cells[colIdx]?.textContent.trim() ?? '';
        const aNum = parseFloat(aText.replace(/[^0-9.-]/g, ''));
        const bNum = parseFloat(bText.replace(/[^0-9.-]/g, ''));
        if (!isNaN(aNum) && !isNaN(bNum)) return asc ? aNum - bNum : bNum - aNum;
        return asc ? aText.localeCompare(bText) : bText.localeCompare(aText);
    });
    rows.forEach(r => tbody.appendChild(r));
};

})(window.FinanceModule);

// --- Invoice Search ---
var searchTimer;
window.searchInvoices = function(e, page = 1) {
    if (typeof searchTimer !== 'undefined') clearTimeout(searchTimer);
    const input = document.getElementById('invoiceSearch');
    const filter = document.getElementById('filterDeptTech');
    const sessFilter = document.getElementById('filterSession');
    const statusFilter = document.getElementById('filterStatus');
    const q = input ? input.value.trim() : "";
    const dt = filter ? filter.value : "";
    const fs = sessFilter ? sessFilter.value : "all";
    const st = statusFilter ? statusFilter.value : "all";
    const url = `fee_invoices.php?q_inv=${encodeURIComponent(q)}&filter_dt=${encodeURIComponent(dt)}&f_sess=${encodeURIComponent(fs)}&f_status=${encodeURIComponent(st)}&page=${page}`;
    if (e && (e.key === 'Enter' || e.type === 'change')) { loadModule(url); }
    else if (!e) { loadModule(url); }
    else { searchTimer = setTimeout(() => loadModule(url), 800); }
};

// Restore focus after AJAX reload
if (document.getElementById('invoiceSearch')) {
    const searchVal = document.getElementById('invoiceSearch').value;
    if (searchVal) { document.getElementById('invoiceSearch').focus(); document.getElementById('invoiceSearch').setSelectionRange(searchVal.length, searchVal.length); }
}

(function() { document.querySelectorAll('body > #invoiceToolbar').forEach(el => el.remove()); })();


// --- Discount ---
window.openDiscountModal = function(id) {
    document.getElementById('discInvId').value = id;
    var modal = new bootstrap.Modal(document.getElementById('discountModal'));
    modal.show();
};
window.submitDiscount = function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    btn.disabled = true;
    const fd = new FormData(e.target);
    fd.set('csrf_token', window.currentCsrfToken);
    fetch(ACTION_HUB, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.new_csrf) window.updateCsrfState(d.new_csrf);
        if (d.status === 'success') { bootstrap.Modal.getInstance(document.getElementById('discountModal')).hide(); if (typeof showToast === 'function') showToast('Discount applied successfully', 'success'); loadModule(MODULE_SELF); }
        else { if (typeof showToast === 'function') showToast(d.message, 'danger'); btn.disabled = false; }
    });
};

// --- Split Invoice ---
if (typeof currentSplitTotal === 'undefined') var currentSplitTotal = 0;
if (typeof currentInvoiceDueDate === 'undefined') var currentInvoiceDueDate = '';

window.splitInvoice = function(id, total, originalDueDate) {
    window.smartConfirm('Split Invoice', 'Are you sure you want to split this invoice? You will be able to set custom due dates.', function() {
        document.getElementById('splitInvId').value = id;
        currentSplitTotal = total;
        currentInvoiceDueDate = originalDueDate || new Date().toISOString().split('T')[0];
        document.getElementById('splitTotalDisplay').innerText = total.toLocaleString();
        document.getElementById('splitParts').value = 2;
        updateSplitPreview();
        let modalEl = document.getElementById('splitModal');
        if (modalEl && modalEl.parentNode !== document.body) document.body.appendChild(modalEl);
        new bootstrap.Modal(document.getElementById('splitModal')).show();
    });
};
window.updateSplitPreview = function() {
    const parts = parseInt(document.getElementById('splitParts').value);
    const container = document.getElementById('datesContainer');
    container.innerHTML = '';
    const baseAmount = Math.round((currentSplitTotal / parts) * 100) / 100;
    const remainder = Math.round((currentSplitTotal - (baseAmount * parts)) * 100) / 100;
    let baseDateObj = new Date(currentInvoiceDueDate);
    for (let i = 1; i <= parts; i++) {
        let amount = baseAmount;
        if (i === 1) amount += remainder;
        let rowDate = new Date(baseDateObj);
        if (i > 1) rowDate.setMonth(baseDateObj.getMonth() + (i - 1));
        let dateStr = rowDate.toISOString().split('T')[0];
        const row = document.createElement('div');
        row.className = 'd-flex align-items-center gap-2 mb-2';
        row.innerHTML = `<div class="badge bg-white text-secondary border" style="min-width: 30px;">#${i}</div><div class="flex-grow-1"><input type="date" name="due_dates[]" class="form-control form-control-sm fw-bold text-dark" value="${dateStr}" required></div><div class="fw-bold text-dark small" style="min-width: 80px; text-align: right;">${amount.toLocaleString()}</div>`;
        container.appendChild(row);
    }
};
window.submitSplit = function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
    const fd = new FormData(e.target);
    fd.set('csrf_token', window.currentCsrfToken);
    fetch(ACTION_HUB, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.new_csrf) window.updateCsrfState(d.new_csrf);
        if (d.status === 'success') {
            bootstrap.Modal.getInstance(document.getElementById('splitModal')).hide();
            if (typeof showToast === 'function') showToast(d.message, 'success');
            setTimeout(() => loadModule(MODULE_SELF), 500);
        } else { if (typeof showToast === 'function') showToast(d.message, 'danger'); btn.disabled = false; btn.innerHTML = 'Confirm &amp; Split'; }
    }).catch(err => { console.error(err); btn.disabled = false; btn.innerHTML = 'Confirm &amp; Split'; });
};

// --- Late Fee Scanner ---
window.openScannerModal = function() {
    var el = document.getElementById('scannerModal');
    var modal = bootstrap.Modal.getOrCreateInstance(el);
    modal.show();
    
    // Reset UI to Initial State (Issue 5 Fix)
    document.getElementById('scanInit').classList.remove('d-none');
    document.getElementById('scanLoading').classList.add('d-none');
    document.getElementById('scanResult').classList.add('d-none');
    document.getElementById('scanZero').classList.add('d-none');
};

window.startScannerScan = function() {
    document.getElementById('scanInit').classList.add('d-none');
    document.getElementById('scanLoading').classList.remove('d-none');
    document.getElementById('scanResult').classList.add('d-none');
    document.getElementById('scanZero').classList.add('d-none');

    const fd = new FormData();
    fd.append('action', 'scan_late_fees');
    fd.append('csrf_token', window.currentCsrfToken);
    
    fetch(ACTION_HUB, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        document.getElementById('scanLoading').classList.add('d-none');
        if (d.count > 0) {
            document.getElementById('lateCount').innerText = d.count;
            document.getElementById('lateVol').innerText = parseFloat(d.pending_vol).toLocaleString();
            document.getElementById('scanResult').classList.remove('d-none');
        } else { 
            document.getElementById('scanZero').classList.remove('d-none'); 
        }
    }).catch(err => {
        document.getElementById('scanLoading').classList.add('d-none');
        document.getElementById('scanInit').classList.remove('d-none');
        if (typeof showToast === 'function') showToast('Scanner failed to reach server.', 'danger');
    });
};
window.submitLateFee = function(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    window.smartConfirm('Apply Late Fees', 'Are you sure you want to apply penalties to all overdue invoices?', function() {
        if (btn) { btn.disabled = true; btn.innerText = 'Applying...'; }
        const fd = new FormData(e.target);
        fd.set('csrf_token', window.currentCsrfToken);
        fetch(ACTION_HUB, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.new_csrf) window.updateCsrfState(d.new_csrf);
            if (d.status === 'success') { bootstrap.Modal.getInstance(document.getElementById('scannerModal')).hide(); if (typeof showToast === 'function') showToast(d.message, 'success'); loadModule(MODULE_SELF); }
            else { if (typeof showToast === 'function') showToast(d.message || 'Error', 'danger'); if (btn) { btn.disabled = false; btn.innerText = 'Process Automatic Late Fees'; } }
        });
    });
};

// --- Student Ledger ---
window.openLedger = function(studentId) {
    const modal = new bootstrap.Modal(document.getElementById('ledgerModal'));
    modal.show();
    const body = document.getElementById('ledgerTableBody');
    body.innerHTML = '<tr><td colspan="6" class="text-center py-5"><div class="spinner-border spinner-border-sm text-primary"></div></td></tr>';
    const fd = new FormData();
    fd.append('action', 'get_student_ledger');
    fd.append('student_id', studentId);
    fd.append('csrf_token', window.currentCsrfToken);
    fetch(ACTION_HUB, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
        if (d.status === 'success') {
            document.getElementById('ledgerStudentName').innerText = d.student.name;
            document.getElementById('ledgerStudentMeta').innerText = `${d.student.class_name} Class | Roll No: ${d.student.roll_no}`;
            document.getElementById('lgTotalBilled').innerText = '<?php echo INST_CURRENCY_CODE; ?> ' + parseFloat(d.summary.total_billed).toLocaleString();
            document.getElementById('lgTotalPaid').innerText = '<?php echo INST_CURRENCY_CODE; ?> ' + parseFloat(d.summary.total_paid).toLocaleString();
            document.getElementById('lgBalance').innerText = '<?php echo INST_CURRENCY_CODE; ?> ' + parseFloat(d.summary.balance).toLocaleString();
            body.innerHTML = '';
            if (!d.history || d.history.length === 0) { body.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted small">No history found.</td></tr>'; }
            else {
                d.history.forEach(row => {
                    const rawDate = row.created_at ? new Date(row.created_at) : null;
                    const date = (rawDate && !isNaN(rawDate) && rawDate.getFullYear() > 0) ? rawDate.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : 'N/A';
                    const safeTitle = (row.title || '').replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
                    let statusBadge = `<span class="badge rounded-pill bg-danger bg-opacity-10 text-danger px-3" style="font-size:0.65rem">Unpaid</span>`;
                    if (row.status === 'paid') statusBadge = `<span class="badge rounded-pill bg-success bg-opacity-10 text-success px-3" style="font-size:0.65rem">Paid</span>`;
                    if (row.status === 'partial') statusBadge = `<span class="badge rounded-pill bg-warning bg-opacity-10 text-warning px-3" style="font-size:0.65rem">Partial</span>`;
                    const tr = document.createElement('tr');
                    tr.innerHTML = `<td class="small py-3 ps-3 text-muted">${date}</td><td><div class="fw-bold text-dark small">${safeTitle}</div></td><td class="small fw-bold text-end"><?php echo INST_CURRENCY_CODE; ?> ${parseFloat(row.total_amount).toLocaleString()}</td><td class="small text-muted text-end"><?php echo INST_CURRENCY_CODE; ?> ${parseFloat(row.discount_amount || 0).toLocaleString()}</td><td class="small text-success fw-bold text-end"><?php echo INST_CURRENCY_CODE; ?> ${parseFloat(row.paid_amount).toLocaleString()}</td><td class="text-center">${statusBadge}</td>`;
                    body.appendChild(tr);
                });
            }
            const payBody = document.getElementById('ledgerPaymentBody');
            payBody.innerHTML = '';
            if (d.payments && d.payments.length > 0) {
                d.payments.forEach(pay => {
                    const rawPayDate = pay.payment_date ? new Date(pay.payment_date) : null;
                    const payDate = (rawPayDate && !isNaN(rawPayDate) && rawPayDate.getFullYear() > 0) ? rawPayDate.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : 'N/A';
                    const safePayTitle = (pay.invoice_title || '').replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
                    const safeMethod = (pay.payment_method || '').replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
                    const tr = document.createElement('tr');
                    tr.innerHTML = `<td class="py-3 ps-3 text-muted" style="font-size: 0.75rem;">${payDate}</td><td class="py-3 fw-bold text-dark">${safePayTitle} <span class="text-muted">#${pay.invoice_id}</span></td><td><span class="badge bg-light text-dark border">${safeMethod.toUpperCase()}</span></td><td class="py-3 text-end fw-bold text-success pe-3"><div class="d-flex align-items-center justify-content-end gap-3"><span><?php echo INST_CURRENCY_SYMBOL; ?> ${parseFloat(pay.amount).toLocaleString()}</span><button type="button" class="btn btn-link text-danger p-0 text-decoration-none small" data-fee-action="void-payment" data-id="${pay.id}" data-amount="${parseFloat(pay.amount)}" title="Void Payment"><i class="fas fa-undo-alt"></i></button></div></td>`;
                    payBody.appendChild(tr);
                });
            } else { payBody.innerHTML = '<tr><td colspan="4" class="text-center py-5 text-muted small">No payment records found.</td></tr>'; }
        } else { if (typeof showToast === 'function') showToast(d.message, 'danger'); }
    });
};

window.voidPayment = function(payId, amount) {
    window.smartConfirm('Void Payment', `Void this payment of ${amount}? This will revert the invoice balance.`, function() {
        const fd = new FormData();
        fd.append('action', 'void_payment');
        fd.append('payment_id', payId);
        fd.append('csrf_token', window.currentCsrfToken);
        fetch(ACTION_HUB, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.status === 'success') {
                if (typeof showToast === 'function') showToast(d.message, 'success');
                const modalEl = document.getElementById('ledgerModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();
                loadModule(MODULE_SELF);
            } else { if (typeof showToast === 'function') showToast(d.message, 'danger'); }
        });
    });
};

window.printLedger = function() {
    const escapeHtml = (unsafe) => {
        return unsafe.replace(/[&<"'>]/g, function (m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
        });
    };
    
    const student = escapeHtml(document.getElementById('ledgerStudentName').innerText);
    const meta = escapeHtml(document.getElementById('ledgerStudentMeta').innerText);
    const totalBilled = escapeHtml(document.getElementById('lgTotalBilled').innerText);
    const totalPaid = escapeHtml(document.getElementById('lgTotalPaid').innerText);
    const balance = escapeHtml(document.getElementById('lgBalance').innerText);

    const win = window.open('', '_blank');
    if (!win) {
        if (typeof showToast === 'function') showToast('Popup blocked! Please allow popups for this site.', 'warning');
        return;
    }

    // Fix XSS by passing the table data safely via cloned nodes
    const invoicesTable = document.getElementById('ledgerTable').cloneNode(true);
    const paymentsTable = document.getElementById('ledgerPaymentTable').cloneNode(true);
    
    // Remove action columns and hidden elements from cloned tables
    invoicesTable.querySelectorAll('.no-print, button, .btn-link').forEach(el => el.remove());
    paymentsTable.querySelectorAll('.no-print, button, .btn-link').forEach(el => el.remove());

    let htmlPayload = '<!DOCTYPE html><html><head><title>Account Statement - ' + student + '</title>';
    htmlPayload += '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">';
    htmlPayload += '<style>';
    htmlPayload += `
        @media print { .no-print { display: none; } body { padding: 0; } }
        body { font-family: "Inter", sans-serif; color: #1e1e1e; padding: 40px; }
        .header-section { border-bottom: 2px solid #f1f5f9; padding-bottom: 20px; margin-bottom: 30px; display: flex; justify-content: space-between; align-items: start; }
        .institution-logo { height: 60px; object-fit: contain; }
        .summary-box { background: #f8fafc; border-radius: 12px; padding: 20px; margin-bottom: 30px; border: 1px solid #e2e8f0; }
        .summary-item { text-align: center; }
        .summary-label { font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.5px; color: #64748b; font-weight: 700; margin-bottom: 5px; }
        .summary-value { font-size: 1.25rem; font-weight: 800; color: #1e293b; }
        .section-title { font-size: 0.85rem; font-weight: 800; text-transform: uppercase; color: #475569; letter-spacing: 1px; border-left: 4px solid #0d6efd; padding-left: 12px; margin-bottom: 20px; margin-top: 30px; }
        .table thead th { background: #f8fafc !important; color: #64748b; font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1.5px solid #e2e8f0; padding: 12px; }
        .table tbody td { font-size: 0.82rem; padding: 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        .footer-note { font-size: 0.75rem; color: #94a3b8; text-align: center; margin-top: 50px; border-top: 1px solid #f1f5f9; padding-top: 20px; }
    `;
    htmlPayload += '</style></head><body>';

    htmlPayload += `
        <div class="header-section">
            <div>
                <h1 style="font-size: 1.75rem; font-weight: 800; color: #0f172a; margin: 0;">Account Statement</h1>
                <p style="color: #64748b; font-size: 0.88rem; margin-top: 5px;">Report generated on ${new Date().toLocaleDateString('en-US', { dateStyle: 'long' })}</p>
            </div>
            <?php if (!empty($institution['logo_path'])): ?>
                <img src="../<?php echo htmlspecialchars($institution['logo_path'], ENT_QUOTES, 'UTF-8'); ?>" class="institution-logo">
            <?php else: ?>
                <div style="font-weight: 800; color: #0d6efd; font-size: 1.5rem; text-transform: uppercase;"><?php echo htmlspecialchars($institution['institution_name']); ?></div>
            <?php endif; ?>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-6">
                <div class="small text-muted text-uppercase fw-bold mb-1" style="font-size: 0.65rem;">Prepared For</div>
                <div class="fw-bold h5 mb-0" style="color: #0f172a;">${student}</div>
                <div class="text-muted small">${meta}</div>
            </div>
            <div class="col-6 text-end">
                <div class="small text-muted text-uppercase fw-bold mb-1" style="font-size: 0.65rem;">Institution</div>
                <div class="fw-bold h5 mb-0" style="color: #0f172a;"><?php echo htmlspecialchars($institution['institution_name']); ?></div>
                <div class="text-muted small"><?php echo htmlspecialchars($institution['address'] ?: 'Official Student Statement'); ?></div>
            </div>
        </div>

        <div class="summary-box">
            <div class="row">
                <div class="col-4 summary-item border-end">
                    <div class="summary-label">Total Billed</div>
                    <div class="summary-value">${totalBilled}</div>
                </div>
                <div class="col-4 summary-item border-end">
                    <div class="summary-label">Paid Amount</div>
                    <div class="summary-value text-success">${totalPaid}</div>
                </div>
                <div class="col-4 summary-item">
                    <div class="summary-label">Outstanding Balance</div>
                    <div class="summary-value text-danger">${balance}</div>
                </div>
            </div>
        </div>

        <div class="section-title">Invoice History</div>
        ${invoicesTable.outerHTML}

        <div class="section-title">Transaction Receipts</div>
        ${paymentsTable.outerHTML}

        <div class="footer-note">
            This is a computer-generated account statement and does not require a physical signature.<br>
            <strong>ScholarAims Finance Management System</strong> | Generated on ${new Date().toLocaleString()}
        </div>
    `;

    htmlPayload += '</body></html>';

    const blob = new Blob([htmlPayload], { type: 'text/html' });
    const blobUrl = URL.createObjectURL(blob);
    win.location.href = blobUrl;
    
    // Clean up memory
    setTimeout(() => URL.revokeObjectURL(blobUrl), 10000);
    
    // Print logic
    setTimeout(() => { 
        win.print(); 
        win.onfocus = function() { win.close(); };
    }, 500);
};

function postPrintChallan(token) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = typeof getAjaxTargetUrl === 'function' ? getAjaxTargetUrl('print_challan.php') : 'print_challan.php';
    form.target = '_blank';

    const tokenInput = document.createElement('input');
    tokenInput.type = 'hidden';
    tokenInput.name = 'token';
    tokenInput.value = token || '';
    form.appendChild(tokenInput);

    const csrfInput = document.createElement('input');
    csrfInput.type = 'hidden';
    csrfInput.name = 'csrf_token';
    csrfInput.value = window.currentCsrfToken || '';
    form.appendChild(csrfInput);

    document.body.appendChild(form);
    form.submit();
    form.remove();
}

(function bindInvoiceControls() {
    if (window.FinanceInvoiceClickHandler) document.removeEventListener('click', window.FinanceInvoiceClickHandler);
    if (window.FinanceInvoiceSubmitHandler) document.removeEventListener('submit', window.FinanceInvoiceSubmitHandler, true);
    if (window.FinanceInvoiceChangeHandler) document.removeEventListener('change', window.FinanceInvoiceChangeHandler);
    if (window.FinanceInvoiceInputHandler) document.removeEventListener('input', window.FinanceInvoiceInputHandler);

    window.FinanceInvoiceClickHandler = function(e) {
        const trigger = e.target.closest('[data-fee-action]');
        if (!trigger || !trigger.closest('.finance-container, .modal, #invoiceToolbar')) return;

        const action = trigger.dataset.feeAction;
        if (action !== 'recalculate-plan-total') e.preventDefault();

        switch (action) {
            case 'open-voucher-ref': return window.openVoucherRefModal();
            case 'show-bulk-modal': return window.showBulkModal();
            case 'show-create-invoice-modal': return window.showCreateInvoiceModal();
            case 'open-scanner-modal': return window.openScannerModal();
            case 'start-scanner-scan': return window.startScannerScan();
            case 'export-csv': return window.exportToCsv();
            case 'refresh-module': return loadModule(MODULE_SELF);
            case 'sort-table': return window.sortFeeInvoicesTable(Number(trigger.dataset.column), trigger);
            case 'open-payment-modal':
                return window.openPaymentModal(JSON.parse(trigger.dataset.invoice || '{}'));
            case 'split-invoice':
                return window.splitInvoice(Number(trigger.dataset.id), Number(trigger.dataset.total), trigger.dataset.dueDate);
            case 'open-discount-modal': return window.openDiscountModal(trigger.dataset.id);
            case 'print-challan': return postPrintChallan(trigger.dataset.token);
            case 'open-ledger': return window.openLedger(Number(trigger.dataset.studentId));
            case 'resend-email': return window.resendInvoiceEmail(Number(trigger.dataset.id));
            case 'resend-sms': return window.resendInvoiceSMS(Number(trigger.dataset.id));
            case 'delete-invoice': return window.deleteInvoice(Number(trigger.dataset.id));
            case 'page-search': return window.searchInvoices(null, Number(trigger.dataset.page || 1));
            case 'bulk-print': return window.bulkPrintSelected();
            case 'bulk-mark-paid': return window.bulkMarkAsPaid();
            case 'bulk-delete': return window.deleteSelectedInvoices();
            case 'select-method': return window.selectMethod(trigger.dataset.method, trigger);
            case 'toggle-manual-fields':
                return document.getElementById('manualFields')?.classList.toggle('d-none');
            case 'recalculate-plan-total':
                return setTimeout(() => window.recalculatePlanTotal(trigger.dataset.context || 'single'), 0);
            case 'print-ledger': return window.printLedger();
            case 'void-payment': return window.voidPayment(Number(trigger.dataset.id), Number(trigger.dataset.amount));
        }
    };

    window.FinanceInvoiceSubmitHandler = function(e) {
        const form = e.target.closest('form[data-fee-submit]');
        if (!form) return;

        switch (form.dataset.feeSubmit) {
            case 'submit-payment': return window.submitPayment(e);
            case 'find-invoice-by-ref': return window.findInvoiceByRef(e);
            case 'submit-bulk-gen': return window.submitBulkGen(e);
            case 'submit-create-invoice': return window.submitCreateInvoice(e);
            case 'submit-split': return window.submitSplit(e);
            case 'submit-discount': return window.submitDiscount(e);
            case 'submit-late-fee': return window.submitLateFee(e);
        }
    };

    window.FinanceInvoiceChangeHandler = function(e) {
        const el = e.target;
        if (['filterSession', 'filterDeptTech', 'filterStatus'].includes(el.id)) return window.searchInvoices(e);
        if (el.id === 'selectAllInvoices') return window.toggleAllInvoices(el);
        if (el.classList.contains('invoice-check')) return window.updateToolbar();
        if (el.id === 'bulkBillingMode') { window.toggleBulkBilling(el); return window.updateBulkCount(); }
        if (el.id === 'feePlanSelect') return window.autoFillFromPlan(el);
        if (el.id === 'bulkPlanSelect') return window.autoFillFromPlan(el, 'bulk');
        if (el.id === 'feeTypeSelect') return window.autoFillInvoice(el);
    };

    window.FinanceInvoiceInputHandler = function(e) {
        if (e.target.id === 'invoiceSearch') return window.searchInvoices(e);
        if (e.target.id === 'stdSearchInput') return window.filterStudents(e.target);
    };

    document.addEventListener('click', window.FinanceInvoiceClickHandler);
    document.addEventListener('submit', window.FinanceInvoiceSubmitHandler, true);
    document.addEventListener('change', window.FinanceInvoiceChangeHandler);
    document.addEventListener('input', window.FinanceInvoiceInputHandler);
})();
</script>
