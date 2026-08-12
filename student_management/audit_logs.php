<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');
require_once('../includes/rate_limiter.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI'] ?? null));
    exit;
}

// 1. AUTH CHECK: Authorized staff with 'audit_logs' permission
if (!checkPermission('audit_logs')) {
    http_response_code(403);
    die("<div class='alert alert-danger m-4'>Error 403: You do not have permission to view Audit Logs.</div>");
}

// ISSUE 5: Rate limit search actions
if (isset($_GET['search'])) {
    checkRateLimit('audit_logs_search', 30, 60); // 30 searches per minute
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = $institution['id'];

// 2. TABS & PAGINATION
$tab = $_GET['tab'] ?? 'admin';
if (!in_array($tab, ['admin', 'activity', 'login'])) {
    $tab = 'admin';
}

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = isset($_GET['limit']) ? max(5, min(100, intval($_GET['limit']))) : 20;
$offset = ($page - 1) * $limit;

// 3. FILTERS
$search = trim($_GET['search'] ?? '');
$action_filter = $_GET['action_filter'] ?? '';

$available_actions = [];

if ($tab === 'admin') {
    $sql = "FROM admin_logs al 
            LEFT JOIN users u ON al.admin_email = u.email 
            WHERE al.institution_id = ?";
    $params = [$institution_id];
    $types = "i";

    if ($search) {
        $sql .= " AND (al.admin_email LIKE ? OR al.details LIKE ?)";
        $s_term = "%$search%";
        $params[] = $s_term;
        $params[] = $s_term;
        $types .= "ss";
    }

    // Action List for Filter
    $actions_stmt = $conn->prepare("SELECT DISTINCT action FROM admin_logs WHERE institution_id = ? ORDER BY action");
    $actions_stmt->bind_param("i", $institution_id);
    $actions_stmt->execute();
    $actions_res = $actions_stmt->get_result();
    while($r = $actions_res->fetch_assoc()) $available_actions[] = $r['action'];
    $actions_stmt->close();

    if ($action_filter && in_array($action_filter, $available_actions)) {
        $sql .= " AND al.action = ?";
        $params[] = $action_filter;
        $types .= "s";
    }

    // Total Count
    $count_stmt = $conn->prepare("SELECT COUNT(*) as total $sql");
    if (!empty($params)) {
        $count_stmt->bind_param($types, ...$params);
    }
    $count_stmt->execute();
    $total_records = $count_stmt->get_result()->fetch_assoc()['total'];
    $total_pages = ceil($total_records / $limit);
    $count_stmt->close();

    // Data Fetch
    $data_stmt = $conn->prepare("SELECT al.id, al.institution_id, al.admin_email, al.action, al.details, al.ip_address, al.created_at, u.name as admin_name $sql ORDER BY al.created_at DESC LIMIT ? OFFSET ?");
    $types_limit = $types . "ii";
    $params_limit = array_merge($params, [$limit, $offset]);
    $data_stmt->bind_param($types_limit, ...$params_limit);
    $data_stmt->execute();
    $logs = $data_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $data_stmt->close();

} elseif ($tab === 'activity') {
    $sql = "FROM activity_logs al 
            JOIN users u ON al.user_email = u.email COLLATE utf8mb4_general_ci
            WHERE u.institution_id = ?";
    $params = [$institution_id];
    $types = "i";

    if ($search) {
        $sql .= " AND (al.user_email LIKE ? OR al.description LIKE ?)";
        $s_term = "%$search%";
        $params[] = $s_term;
        $params[] = $s_term;
        $types .= "ss";
    }

    // Action List for Filter
    $actions_stmt = $conn->prepare("SELECT DISTINCT al.action FROM activity_logs al JOIN users u ON al.user_email = u.email COLLATE utf8mb4_general_ci WHERE u.institution_id = ? ORDER BY al.action");
    $actions_stmt->bind_param("i", $institution_id);
    $actions_stmt->execute();
    $actions_res = $actions_stmt->get_result();
    while($r = $actions_res->fetch_assoc()) $available_actions[] = $r['action'];
    $actions_stmt->close();

    if ($action_filter && in_array($action_filter, $available_actions)) {
        $sql .= " AND al.action = ?";
        $params[] = $action_filter;
        $types .= "s";
    }

    // Total Count
    $count_stmt = $conn->prepare("SELECT COUNT(*) as total $sql");
    if (!empty($params)) {
        $count_stmt->bind_param($types, ...$params);
    }
    $count_stmt->execute();
    $total_records = $count_stmt->get_result()->fetch_assoc()['total'];
    $total_pages = ceil($total_records / $limit);
    $count_stmt->close();

    // Data Fetch
    $data_stmt = $conn->prepare("SELECT al.id, al.user_email, al.action, al.description, al.ip_address, al.created_at, u.name as user_name $sql ORDER BY al.created_at DESC LIMIT ? OFFSET ?");
    $types_limit = $types . "ii";
    $params_limit = array_merge($params, [$limit, $offset]);
    $data_stmt->bind_param($types_limit, ...$params_limit);
    $data_stmt->execute();
    $logs = $data_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $data_stmt->close();

} else { // tab === 'login'
    $sql = "FROM login_logs ll 
            JOIN users u ON ll.user_email = u.email COLLATE utf8mb4_general_ci
            WHERE u.institution_id = ?";
    $params = [$institution_id];
    $types = "i";

    if ($search) {
        $sql .= " AND (ll.user_email LIKE ?)";
        $s_term = "%$search%";
        $params[] = $s_term;
        $types .= "s";
    }

    // Total Count
    $count_stmt = $conn->prepare("SELECT COUNT(*) as total $sql");
    if (!empty($params)) {
        $count_stmt->bind_param($types, ...$params);
    }
    $count_stmt->execute();
    $total_records = $count_stmt->get_result()->fetch_assoc()['total'];
    $total_pages = ceil($total_records / $limit);
    $count_stmt->close();

    // Data Fetch
    $data_stmt = $conn->prepare("SELECT ll.id, ll.user_email, ll.ip_address, ll.browser, ll.platform, ll.login_time as created_at, u.name as user_name $sql ORDER BY ll.login_time DESC LIMIT ? OFFSET ?");
    $types_limit = $types . "ii";
    $params_limit = array_merge($params, [$limit, $offset]);
    $data_stmt->bind_param($types_limit, ...$params_limit);
    $data_stmt->execute();
    $logs = $data_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $data_stmt->close();
}
?>

<div class="container-fluid px-4 py-4">
    <!-- Header Row -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="fw-bold mb-0" style="letter-spacing: -0.5px;">Audit Logs</h2>
            <p class="text-muted small mb-0">Track all administrative, user actions, and login events across the institution</p>
        </div>
        <div class="d-flex gap-2 ms-md-auto">

            <button class="btn btn-outline-secondary btn-sm rounded-pill px-3 py-1 text-nowrap d-flex align-items-center gap-1 shadow-sm" data-audit-action="refresh" style="font-weight: 600 !important; font-size: 0.75rem;">
                <i class="fas fa-sync-alt"></i> Refresh
            </button>
        </div>
    </div>

    <!-- Tabs Navigation -->
    <div class="mb-4">
        <ul class="nav nav-pills gap-2 p-1 bg-light rounded-pill d-inline-flex border">
            <li class="nav-item">
                <a class="nav-link rounded-pill px-4 py-2 fw-bold transition-all <?php echo $tab === 'admin' ? 'active bg-primary text-white shadow-sm' : 'text-muted'; ?>" 
                   href="#" data-audit-action="switch-tab" data-tab="admin">
                    <i class="fas fa-user-shield me-2"></i>Admin Logs
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link rounded-pill px-4 py-2 fw-bold transition-all <?php echo $tab === 'activity' ? 'active bg-primary text-white shadow-sm' : 'text-muted'; ?>" 
                   href="#" data-audit-action="switch-tab" data-tab="activity">
                    <i class="fas fa-tasks me-2"></i>User Activity
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link rounded-pill px-4 py-2 fw-bold transition-all <?php echo $tab === 'login' ? 'active bg-primary text-white shadow-sm' : 'text-muted'; ?>" 
                   href="#" data-audit-action="switch-tab" data-tab="login">
                    <i class="fas fa-sign-in-alt me-2"></i>Login History
                </a>
            </li>
        </ul>
    </div>

    <!-- Filter Card -->
    <div class="card border-0 shadow-sm rounded-4 mb-4" style="background: #fff;">
        <div class="card-body p-3">
            <form id="logFilterForm" class="row g-2 align-items-center" data-audit-submit="filter">
                <div class="col-md-4">
                    <div class="input-group input-group-sm border rounded-pill px-3 py-1 bg-light">
                        <span class="input-group-text bg-transparent border-0 text-muted"><i class="fas fa-search"></i></span>
                        <input type="text" id="logSearch" class="form-control bg-transparent border-0 shadow-none" placeholder="Search email or details..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                </div>
                
                <?php if ($tab !== 'login'): ?>
                <div class="col-md-3">
                    <select id="logActionFilter" class="form-select form-select-sm rounded-pill border shadow-none px-3">
                        <option value="">All Actions</option>
                        <?php foreach($available_actions as $act): ?>
                            <option value="<?php echo htmlspecialchars($act); ?>" <?php echo $action_filter === $act ? 'selected' : ''; ?>>
                                <?php echo ucwords(str_replace('_', ' ', $act)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="<?php echo $tab === 'login' ? 'col-md-5' : 'col-md-2'; ?>">
                    <select id="logLimit" class="form-select form-select-sm rounded-pill border shadow-none px-3" data-audit-change="filter">
                        <option value="10" <?php echo $limit == 10 ? 'selected' : ''; ?>>10 per page</option>
                        <option value="20" <?php echo $limit == 20 ? 'selected' : ''; ?>>20 per page</option>
                        <option value="50" <?php echo $limit == 50 ? 'selected' : ''; ?>>50 per page</option>
                        <option value="100" <?php echo $limit == 100 ? 'selected' : ''; ?>>100 per page</option>
                    </select>
                </div>

                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary btn-sm w-100 rounded-pill fw-bold">Apply Filter</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Logs Table -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead style="background: #f8fafc;">
                    <tr>
                        <?php if ($tab === 'admin'): ?>
                            <th class="ps-4 py-3 text-muted small fw-bold text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.05em;">Admin</th>
                            <th class="py-3 text-muted small fw-bold text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.05em;">Action</th>
                            <th class="py-3 text-muted small fw-bold text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.05em;">Details</th>
                        <?php elseif ($tab === 'activity'): ?>
                            <th class="ps-4 py-3 text-muted small fw-bold text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.05em;">User</th>
                            <th class="py-3 text-muted small fw-bold text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.05em;">Action</th>
                            <th class="py-3 text-muted small fw-bold text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.05em;">Description</th>
                        <?php else: ?>
                            <th class="ps-4 py-3 text-muted small fw-bold text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.05em;">User</th>
                            <th class="py-3 text-muted small fw-bold text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.05em;">Browser</th>
                            <th class="py-3 text-muted small fw-bold text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.05em;">Platform</th>
                        <?php endif; ?>
                        <th class="py-3 text-muted small fw-bold text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.05em;">IP Address</th>
                        <th class="py-3 text-muted small fw-bold text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.05em;">Timestamp</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="5" class="text-center py-5 text-muted">No audit logs found matching your criteria.</td></tr>
                    <?php else: ?>
                        <?php foreach($logs as $log): ?>
                            <?php if ($tab === 'admin'): 
                                $badge_class = 'bg-secondary';
                                if (strpos($log['action'], 'delete') !== false) $badge_class = 'bg-danger';
                                elseif (strpos($log['action'], 'create') !== false || strpos($log['action'], 'add') !== false) $badge_class = 'bg-success';
                                elseif (strpos($log['action'], 'update') !== false || strpos($log['action'], 'edit') !== false) $badge_class = 'bg-info';
                                elseif (strpos($log['action'], 'reset') !== false) $badge_class = 'bg-warning text-dark';
                            ?>
                            <tr>
                                <td class="ps-4">
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($log['admin_name'] ?? 'System User'); ?></div>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?php echo htmlspecialchars($log['admin_email']); ?></div>
                                </td>
                                <td>
                                    <span class="badge <?php echo $badge_class; ?> rounded-pill px-2 py-1" style="font-size: 0.7rem; font-weight: 700;">
                                        <?php echo htmlspecialchars(strtoupper(str_replace('_', ' ', $log['action']))); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php 
                                        $details = $log['details'];
                                        $isLong = strlen($details) > 120;
                                        $displayDetails = $isLong ? substr($details, 0, 117) . '...' : $details;
                                    ?>
                                    <div class="text-muted small" style="max-width: 400px; white-space: normal; line-height: 1.4;">
                                        <?php echo htmlspecialchars($displayDetails); ?>
                                        <?php if ($isLong): ?>
                                            <a href="#" class="text-primary fw-bold ms-1" style="text-decoration: none;"
                                               data-audit-action="show-full-log"
                                               data-full="<?php echo htmlspecialchars($details, ENT_QUOTES); ?>">View More</a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <code class="small text-primary"><?php echo htmlspecialchars($log['ip_address']); ?></code>
                                </td>
                                <td class="small text-muted">
                                    <?php echo date('M d, Y', strtotime($log['created_at'])); ?><br>
                                    <span class="fw-bold text-dark"><?php echo date('h:i A', strtotime($log['created_at'])); ?></span>
                                </td>
                            </tr>
                            <?php elseif ($tab === 'activity'): 
                                $badge_class = 'bg-secondary';
                                $action_lower = strtolower($log['action']);
                                if (strpos($action_lower, 'delete') !== false) $badge_class = 'bg-danger';
                                elseif (strpos($action_lower, 'create') !== false || strpos($action_lower, 'add') !== false || strpos($action_lower, 'success') !== false || strpos($action_lower, 'login') !== false) $badge_class = 'bg-success';
                                elseif (strpos($action_lower, 'update') !== false || strpos($action_lower, 'edit') !== false) $badge_class = 'bg-info';
                                elseif (strpos($action_lower, 'fail') !== false || strpos($action_lower, 'block') !== false) $badge_class = 'bg-warning text-dark';
                            ?>
                            <tr>
                                <td class="ps-4">
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($log['user_name'] ?? 'System User'); ?></div>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?php echo htmlspecialchars($log['user_email']); ?></div>
                                </td>
                                <td>
                                    <span class="badge <?php echo $badge_class; ?> rounded-pill px-2 py-1" style="font-size: 0.7rem; font-weight: 700;">
                                        <?php echo htmlspecialchars(strtoupper(str_replace('_', ' ', $log['action']))); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php 
                                        $details = $log['description'];
                                        $isLong = strlen($details) > 120;
                                        $displayDetails = $isLong ? substr($details, 0, 117) . '...' : $details;
                                    ?>
                                    <div class="text-muted small" style="max-width: 400px; white-space: normal; line-height: 1.4;">
                                        <?php echo htmlspecialchars($displayDetails); ?>
                                        <?php if ($isLong): ?>
                                            <a href="#" class="text-primary fw-bold ms-1" style="text-decoration: none;"
                                               data-audit-action="show-full-log"
                                               data-full="<?php echo htmlspecialchars($details, ENT_QUOTES); ?>">View More</a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <code class="small text-primary"><?php echo htmlspecialchars($log['ip_address']); ?></code>
                                </td>
                                <td class="small text-muted">
                                    <?php echo date('M d, Y', strtotime($log['created_at'])); ?><br>
                                    <span class="fw-bold text-dark"><?php echo date('h:i A', strtotime($log['created_at'])); ?></span>
                                </td>
                            </tr>
                            <?php else: // login ?>
                            <tr>
                                <td class="ps-4">
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($log['user_name'] ?? 'System User'); ?></div>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?php echo htmlspecialchars($log['user_email']); ?></div>
                                </td>
                                <td>
                                    <span class="text-dark small"><i class="fas fa-globe me-1 text-muted"></i><?php echo htmlspecialchars($log['browser'] ?: 'Unknown'); ?></span>
                                </td>
                                <td>
                                    <span class="text-dark small"><i class="fas fa-laptop me-1 text-muted"></i><?php echo htmlspecialchars($log['platform'] ?: 'Unknown'); ?></span>
                                </td>
                                <td>
                                    <code class="small text-primary"><?php echo htmlspecialchars($log['ip_address']); ?></code>
                                </td>
                                <td class="small text-muted">
                                    <?php echo date('M d, Y', strtotime($log['created_at'])); ?><br>
                                    <span class="fw-bold text-dark"><?php echo date('h:i A', strtotime($log['created_at'])); ?></span>
                                </td>
                            </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1): ?>
        <div class="card-footer bg-white border-top-0 py-3 px-4 d-flex justify-content-between align-items-center">
            <div class="text-muted small">
                Showing <b><?php echo (int)($offset + 1); // nosemgrep ?>-<?php echo (int)min($offset + $limit, $total_records); // nosemgrep ?></b> of <b><?php echo (int)$total_records; // nosemgrep ?></b> logs
            </div>
            <nav>
                <ul class="pagination pagination-sm mb-0 gap-1">
                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                        <a class="page-link border-0 rounded-2 bg-light text-dark" href="#" data-audit-action="page" data-page="<?php echo (int)($page-1); ?>">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                    </li>
                    <?php 
                    $start = max(1, $page-2);
                    $end = min($total_pages, $page+2);
                    for($i=$start; $i<=$end; $i++): ?>
                        <li class="page-item <?php echo $page == $i ? 'active' : ''; ?>">
                            <a class="page-link border-0 rounded-2 <?php echo $page == $i ? 'bg-primary text-white' : 'bg-light text-dark'; ?>" href="#" data-audit-action="page" data-page="<?php echo (int)$i; ?>"><?php echo (int)$i; // nosemgrep ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                        <a class="page-link border-0 rounded-2 bg-light text-dark" href="#" data-audit-action="page" data-page="<?php echo (int)($page+1); ?>">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function filterLogs(p) {
    const page = p || 1;
    const search = document.getElementById('logSearch').value;
    const actionEl = document.getElementById('logActionFilter');
    const action = actionEl ? actionEl.value : '';
    const limit = document.getElementById('logLimit').value;
    const activeTab = <?php echo json_encode($tab); // nosemgrep ?>;

    
    const url = `audit_logs.php?tab=${activeTab}&page=${page}&limit=${limit}&search=${encodeURIComponent(search)}&action_filter=${encodeURIComponent(action)}`;
    if (typeof loadModule === 'function') {
        loadModule(url);
    } else {
        window.location.href = url;
    }
}

function switchTab(tabName) {
    const limit = document.getElementById('logLimit').value;
    if (typeof loadModule === 'function') {
        loadModule('audit_logs.php?tab=' + tabName + '&limit=' + limit);
    } else {
        window.location.href = 'audit_logs.php?tab=' + tabName + '&limit=' + limit;
    }
}



function showFullLog(el) {
    const content = el.getAttribute('data-full');
    const displayArea = document.getElementById('fullLogContent');
    displayArea.innerHTML = ''; 

    // Enhanced parsing: handle both ": " and ":" formats, and split by commas with optional spaces
    if (content.includes(':')) {
        const colonIndex = content.indexOf(':');
        const header = content.substring(0, colonIndex).trim();
        const listPart = content.substring(colonIndex + 1).trim();
        
        const headerEl = document.createElement('div');
        headerEl.className = 'fw-bold text-dark mb-3 pb-2 border-bottom d-flex align-items-center gap-2';
        const headerIcon = document.createElement('i');
        headerIcon.className = 'fas fa-info-circle text-primary';
        headerEl.appendChild(headerIcon);
        headerEl.appendChild(document.createTextNode(` ${header}:`));
        displayArea.appendChild(headerEl);

        const list = document.createElement('div');
        list.className = 'd-flex flex-wrap gap-2';
        
        // Clean up brackets if present and split by comma with optional space
        const cleanedPart = listPart.replace(/[\[\]]/g, '');
        const items = cleanedPart.split(/,\s*/);
        
        items.forEach(item => {
            if (item.trim()) {
                const span = document.createElement('span');
                span.className = 'badge rounded-pill fw-medium p-2 px-3 transition-all';
                span.style.background = 'rgba(59, 130, 246, 0.05)';
                span.style.color = '#2563eb';
                span.style.border = '1px solid rgba(59, 130, 246, 0.1)';
                span.style.fontSize = '0.78rem';
                span.textContent = item.trim();
                list.appendChild(span);
            }
        });
        displayArea.appendChild(list);
    } else {
        const p = document.createElement('p');
        p.className = 'mb-0 text-muted';
        p.style.whiteSpace = 'pre-wrap';
        p.style.lineHeight = '1.7';
        p.style.fontSize = '0.92rem';
        p.textContent = content;
        displayArea.appendChild(p);
    }
    const modal = new bootstrap.Modal(document.getElementById('fullLogModal'));
    modal.show();
}

if (!window.auditLogsDelegatedEventsBound) {
    window.auditLogsDelegatedEventsBound = true;
    document.addEventListener('click', function(event) {
        const el = event.target.closest('[data-audit-action]');
        if (!el) return;

        const action = el.dataset.auditAction;
        event.preventDefault();
        if (action === 'refresh') {
            if (typeof loadModule === 'function') loadModule('audit_logs.php?tab=<?php echo htmlspecialchars($tab, ENT_QUOTES, 'UTF-8'); ?>');
            else window.location.href = 'audit_logs.php?tab=<?php echo htmlspecialchars($tab, ENT_QUOTES, 'UTF-8'); ?>';
        } else if (action === 'switch-tab') {
            switchTab(el.dataset.tab || 'admin');
        } else if (action === 'show-full-log') {
            showFullLog(el);
        } else if (action === 'page') {
            filterLogs(Number(el.dataset.page || 1));
        }
    });

    document.addEventListener('submit', function(event) {
        if (!event.target.closest('[data-audit-submit="filter"]')) return;
        event.preventDefault();
        filterLogs();
    });

    document.addEventListener('change', function(event) {
        if (event.target.closest('[data-audit-change="filter"]')) {
            filterLogs();
        }
    });
}
</script>

<!-- Full Log Modal -->
<div class="modal fade" id="fullLogModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden" style="animation: modalFadeUp 0.3s ease-out;">
            <div class="modal-header border-0 p-4 pb-0" style="background: #fff;">
                <div class="d-flex align-items-center gap-3">
                    <div class="bg-primary bg-opacity-10 p-2 rounded-3 d-flex align-items-center justify-content-center" style="width: 42px; height: 42px;">
                        <i class="fas fa-history text-primary fs-5"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0" style="color: #1e293b; letter-spacing: -0.5px;">Full Action Details</h5>
                        <p class="text-muted small mb-0">Detailed breakdown of the administrative log</p>
                    </div>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div id="fullLogContent" class="custom-scrollbar" style="max-height: 500px; overflow-y: auto; background: #f8fafc; border-radius: 16px; padding: 24px !important; border: 1px solid #f1f5f9;"></div>
            </div>
            <div class="modal-footer border-0 p-4 pt-0" style="background: #fff;">
                <button type="button" class="btn btn-primary rounded-pill px-5 py-2 fw-bold shadow-sm" data-bs-dismiss="modal" style="font-size: 0.85rem;">Close Details</button>
            </div>
        </div>
    </div>
</div>

<style>
@keyframes modalFadeUp {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

.custom-scrollbar::-webkit-scrollbar {
    width: 6px;
}
.custom-scrollbar::-webkit-scrollbar-track {
    background: transparent;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
    background: #e2e8f0;
    border-radius: 10px;
}
.custom-scrollbar::-webkit-scrollbar-thumb:hover {
    background: #cbd5e1;
}

.transition-all {
    transition: all 0.2s ease;
}
.transition-all:hover {
    background: rgba(59, 130, 246, 0.1) !important;
    transform: translateY(-1px);
}

.table tbody tr {
    transition: background 0.2s ease;
}
.table tbody tr:hover {
    background-color: #fcfdfe !important;
}
</style>
