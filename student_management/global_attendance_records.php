<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// REQUIRE LOGIN
if (!isset($_SESSION['user_id'])) {
    header("location: ../auth/login.php?redirect=" . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

// Prevent student accounts from accessing this admin page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student' && !empty($_SESSION['student_id'])) {
    header("Location: student_portal.php");
    exit;
}

// REQUIRE INSTITUTION APPROVAL
$institution = requireInstitutionApproval($conn, 'institution_register.php');

// PERMISSION CHECK
if (!checkPermission('attendance')) {
     echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div>";
     exit;
}

$institution_id = $institution['id'];
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

// [REMOVED REDIRECT LOOP] 

$csrf_token = $_SESSION['csrf_token'] ?? '';
if (empty($csrf_token)) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $csrf_token = $_SESSION['csrf_token'];
}

try {
    // Fetch Classes for Filter
    $classes = [];
    $class_sql = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status='active'";
    $c_params = [$institution_id];
    $c_types = "i";

    if ($institution['active_session_id'] != -1) {
        $class_sql .= " AND session_id = ?";
        $c_params[] = $institution['active_session_id'];
        $c_types .= "i";
    }
    $class_sql .= " ORDER BY class_name ASC";
    
    if ($stmt = $conn->prepare($class_sql)) {
        $stmt->bind_param($c_types, ...$c_params);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($result && $row = $result->fetch_assoc()) {
            $classes[] = $row['class_name'];
        }
        $stmt->close();
    }

    // Fetch Sections for Filter
    $sections = [];
    $sec_sql = "SELECT DISTINCT section FROM students WHERE institution_id = ? AND section IS NOT NULL AND section != '' AND status='active'";
    $s_params = [$institution_id];
    $s_types = "i";

    if ($institution['active_session_id'] != -1) {
        $sec_sql .= " AND session_id = ?";
        $s_params[] = $institution['active_session_id'];
        $s_types .= "i";
    }
    if ($stmt = $conn->prepare($sec_sql)) {
        $stmt->bind_param($s_types, ...$s_params);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($result && $row = $result->fetch_assoc()) {
            $sections[] = $row['section'];
        }
        $stmt->close();
    }

    // Fetch Technologies for Filter
    $technologies = [];
    $tech_query = "SELECT t.id, t.name as tech_name, d.name as dept_name 
                   FROM technologies t 
                   JOIN departments d ON t.dept_id = d.id 
                   WHERE d.institution_id = ? 
                   ORDER BY d.name, t.name";
    if ($stmt = $conn->prepare($tech_query)) {
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($result && $row = $result->fetch_assoc()) {
            $technologies[] = $row;
        }
        $stmt->close();
    }

} catch (Throwable $e) {
    echo "<div class='alert alert-danger m-4'>
            <h4 class='alert-heading'>Module Error</h4>
            <p>An error occurred: " . htmlspecialchars($e->getMessage()) . "</p>
          </div>";
    exit;
}
?>

<div class="container-fluid px-4 py-4">
    <input type="hidden" id="global_att_csrf" value="<?php echo $csrf_token; ?>">
    
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
                <i class="fas fa-calendar-check text-primary" style="font-size: 1.8rem;"></i>
                Daily Attendance Records
            </h2>
            <p class="text-secondary mb-0">View and analyze historical daily scan logs</p>
        </div>
        <div class="d-flex flex-row gap-2 w-100 w-md-auto align-items-center justify-content-md-end ms-md-auto">
            <div class="dropdown">
                <button class="btn btn-outline-primary rounded-pill px-3 px-md-4 dropdown-toggle text-nowrap shadow-sm" type="button" data-bs-toggle="dropdown" style="min-width: 120px;">
                    <i class="fas fa-file-export me-2"></i>Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2" style="min-width: 220px;">
                    <li><a class="dropdown-item py-2" href="#" data-global-records-action="export" data-format="csv">
                        <i class="fas fa-file-csv me-2 text-success"></i>Raw Records (CSV)
                    </a></li>
                </ul>
            </div>
            <button class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm" data-global-records-action="refresh" style="min-width: 120px;">
                <i class="fas fa-sync-alt me-2"></i>Refresh
            </button>
        </div>
    </div>

    <!-- Analytics Dashboard (The Pulse) -->
    <div class="row g-4 mb-4">
        <div class="col-xl-3 col-md-6">
            <div class="glass-panel text-center p-4">
                <div class="d-flex align-items-center justify-content-center mb-3">
                    <div class="icon-shape bg-primary-subtle text-primary rounded-circle p-3">
                        <i class="fas fa-percentage fs-4"></i>
                    </div>
                </div>
                <h3 class="fw-bold mb-1" id="stat-avg-attendance">--%</h3>
                <p class="text-muted small mb-0">Avg. Attendance</p>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="glass-panel text-center p-4">
                <div class="d-flex align-items-center justify-content-center mb-3">
                    <div class="icon-shape bg-success-subtle text-success rounded-circle p-3">
                        <i class="fas fa-calendar-check fs-4"></i>
                    </div>
                </div>
                <h3 class="fw-bold mb-1" id="stat-total-sessions">--</h3>
                <p class="text-muted small mb-0">Total Sessions</p>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="glass-panel text-center p-4">
                <div class="d-flex align-items-center justify-content-center mb-3">
                    <div class="icon-shape bg-warning-subtle text-warning rounded-circle p-3">
                        <i class="fas fa-user-clock fs-4"></i>
                    </div>
                </div>
                <h3 class="fw-bold mb-1" id="stat-avg-late">--%</h3>
                <p class="text-muted small mb-0">Punctuality Rate</p>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="glass-panel text-center p-4 border-danger-subtle">
                <div class="d-flex align-items-center justify-content-center mb-3">
                    <div class="icon-shape bg-danger-subtle text-danger rounded-circle p-3">
                        <i class="fas fa-exclamation-triangle fs-4"></i>
                    </div>
                </div>
                <h3 class="fw-bold mb-1" id="stat-at-risk">--</h3>
                <p class="text-muted small mb-0">Students At Risk</p>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Filters Sidebar -->
        <div class="col-xl-3 col-lg-4">
            <div class="glass-panel h-100 p-4">
                <h5 class="fw-bold mb-4"><i class="fas fa-filter me-2 text-primary"></i>Filters</h5>
                
                <div class="mb-3">
                    <label class="form-label small fw-bold">Date Range</label>
                    <div class="input-group input-group-sm mb-2 shadow-sm rounded-3 overflow-hidden border">
                        <span class="input-group-text bg-white border-0"><i class="fas fa-calendar-alt text-muted small"></i></span>
                        <input type="date" id="g-filter-start" class="form-control border-0" value="<?php echo date('Y-m-d', strtotime('-30 days')); ?>">
                    </div>
                    <div class="text-center my-2 small text-muted">to</div>
                    <div class="input-group input-group-sm shadow-sm rounded-3 overflow-hidden border">
                        <span class="input-group-text bg-white border-0"><i class="fas fa-calendar-check text-muted small"></i></span>
                        <input type="date" id="g-filter-end" class="form-control border-0" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold">Technology / Program</label>
                    <select id="g-filter-tech" class="form-select border-0 shadow-sm rounded-3">
                        <option value="0">All Technologies</option>
                        <?php foreach($technologies as $tech): ?>
                            <option value="<?php echo $tech['id']; ?>"><?php echo htmlspecialchars($tech['tech_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold">Class</label>
                    <select id="g-filter-class" class="form-select border-0 shadow-sm rounded-3">
                        <option value="">All Classes</option>
                        <?php foreach($classes as $cls): ?>
                            <option value="<?php echo htmlspecialchars($cls); ?>">Class <?php echo htmlspecialchars($cls); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold">Section</label>
                    <select id="g-filter-section" class="form-select border-0 shadow-sm rounded-3">
                        <option value="">All Sections</option>
                        <?php foreach($sections as $sec): ?>
                            <option value="<?php echo htmlspecialchars($sec); ?>">Section <?php echo htmlspecialchars($sec); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-bold">Status</label>
                    <select id="g-filter-status" class="form-select border-0 shadow-sm rounded-3">
                        <option value="">All Statuses</option>
                        <option value="present">Present</option>
                        <option value="absent">Absent</option>
                        <option value="late">Late</option>
                    </select>
                </div>

                <button class="btn btn-primary w-100 rounded-pill py-2 fw-bold shadow-sm" data-global-records-action="refresh">
                    Apply Filters
                </button>
            </div>
        </div>

        <!-- Main Records Table -->
        <div class="col-xl-9 col-lg-8">
            <div class="glass-panel p-0 overflow-hidden">
                <div class="p-4 border-bottom d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <h5 class="fw-bold mb-0">Attendance Log</h5>
                    <div class="search-box w-100 w-md-auto">
                        <div class="input-group input-group-sm rounded-pill overflow-hidden border">
                            <span class="input-group-text bg-white border-0"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" id="g-table-search" class="form-control border-0" placeholder="Search sessions..." data-global-records-input="filter">
                        </div>
                    </div>
                </div>
                <div class="table-responsive" style="max-height: 600px;">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light sticky-top">
                            <tr class="small text-uppercase text-muted">
                                <th class="ps-4" style="min-width: 120px; cursor: pointer;" data-global-records-action="sort" data-column="0">Date & Time <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                                <th style="cursor: pointer;" data-global-records-action="sort" data-column="1">Class/Section <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                                <th class="d-none d-lg-table-cell" style="cursor: pointer;" data-global-records-action="sort" data-column="2">Attendance Mix <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                                <th class="text-center d-none d-md-table-cell" style="cursor: pointer;" data-global-records-action="sort" data-column="3">Rate <i class="fas fa-sort sort-icon ms-1" style="color:#cbd5e1; font-size:0.75rem;"></i></th>
                                <th class="text-end pe-4">Action</th>
                            </tr>
                        </thead>
                        <tbody id="global-history-body">
                            <!-- Dynamically loaded -->
                            <tr>
                                <td colspan="5" class="text-center py-5">
                                    <div class="spinner-border text-primary" role="status"></div>
                                    <p class="mt-2 text-muted">Fetching records...</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <!-- Pagination Container -->
                <div class="px-4 py-3 border-top bg-light d-flex justify-content-between align-items-center" id="g-pagination-container" style="display: none !important;">
                    <div class="text-muted small" id="g-pagination-info">
                        Showing <b>0</b> to <b>0</b> of <b>0</b> entries
                    </div>
                    <nav>
                        <ul class="pagination pagination-sm mb-0 gap-1" id="g-pagination-list">
                        </ul>
                    </nav>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Details Modal -->
<div class="modal fade" id="globalRecordDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom p-4">
                <div>
                    <h5 class="modal-title fw-bold" id="detail-title">Session Details</h5>
                    <p class="text-muted small mb-0" id="detail-subtitle">--</p>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="p-3 bg-light border-bottom d-flex justify-content-around gap-2 text-center">
                    <div>
                        <div class="small text-muted mb-1">Present</div>
                        <div class="badge bg-success rounded-pill px-3" id="detail-present">0</div>
                    </div>
                    <div>
                        <div class="small text-muted mb-1">Absent</div>
                        <div class="badge bg-danger rounded-pill px-3" id="detail-absent">0</div>
                    </div>
                    <div>
                        <div class="small text-muted mb-1">Late</div>
                        <div class="badge bg-warning rounded-pill px-3" id="detail-late">0</div>
                    </div>
                </div>
                
                <div class="table-responsive" style="max-height: 400px;">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-white sticky-top">
                            <tr class="small text-uppercase text-muted">
                                <th class="ps-4">Student Name</th>
                                <th>Roll No</th>
                                <th>Scan Times</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="detail-body">
                            <!-- Dynamically loaded -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .head-header {
        font-weight: 800;
        letter-spacing: -0.5px;
        color: #1e293b;
    }
    .glass-panel {
        background: rgba(255, 255, 255, 0.7);
        backdrop-filter: blur(15px);
        -webkit-backdrop-filter: blur(15px);
        border: 1px solid rgba(255, 255, 255, 0.4);
        border-radius: 24px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        transition: transform 0.3s ease, box-shadow 0.3s ease;
    }
    .icon-shape {
        width: 60px;
        height: 60px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .attendance-bar {
        height: 8px;
        width: 100px;
        display: flex;
        border-radius: 4px;
        overflow: hidden;
        background: #f1f5f9;
        margin: 5px 0;
    }
    .bar-present { background: #22c55e; height: 100%; }
    .bar-absent { background: #dcb6b6ff; height: 100%; }
    .bar-late { background: #f59e0b; height: 100%; }
    
    .table thead th {
        font-weight: 600;
        font-size: 0.85rem;
        color: #64748b;
        text-transform: uppercase;
        border-top: none;
    }
    .row-hover:hover {
        background: rgba(var(--bs-primary-rgb), 0.05) !important;
    }
    
    .status-pill {
        padding: 4px 12px;
        border-radius: 50px;
        font-weight: 800;
        font-size: 0.7rem;
        text-transform: uppercase;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }
    .status-present { background: #dcfce7; color: #15803d; }
    .status-absent { background: #fee2e2; color: #b91c1c; }
    .status-late { background: #fef3c7; color: #92400e; }
    
    .scan-time-badge {
        background: #f1f5f9;
        color: #475569;
        padding: 4px 10px;
        border-radius: 8px;
        font-weight: 600;
        font-size: 0.75rem;
    }
</style>

<script>
    var globalAttData = [];
    var detailsModal;

    function initRecordsModule() {
        const modalEl = document.getElementById('globalRecordDetailsModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            detailsModal = new bootstrap.Modal(modalEl);
        }
        
        // Initial feedback instead of auto-load
        // Initial feedback removed as loadGlobalHistory() runs immediately
        // body.innerHTML = '...'; 
    }

    // Immediate init for SPA compatibility
    initRecordsModule();

    function loadGlobalHistory(page = 1) {
        const body = document.getElementById('global-history-body');
        body.innerHTML = '<tr><td colspan="5" class="text-center py-5"><div class="spinner-border text-primary spinner-border-sm"></div></td></tr>';

        const fd = new FormData();
        fd.append('action', 'fetch_global_history');
        fd.append('page', page);
        fd.append('start_date', document.getElementById('g-filter-start').value);
        fd.append('end_date', document.getElementById('g-filter-end').value);
        fd.append('tech_id', document.getElementById('g-filter-tech').value);
        fd.append('class_name', document.getElementById('g-filter-class').value);
        fd.append('section', document.getElementById('g-filter-section').value);
        fd.append('status', document.getElementById('g-filter-status').value);
        fd.append('csrf_token', document.getElementById('global_att_csrf').value);

        fetch('global_attendance.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if(res.success) {
                // [FIX 14] Assign local UIDs to bridge filter/view gaps
                globalAttData = (res.history || []).map((r, i) => ({ ...r, gid: i }));
                renderStats(res.stats);
                renderGlobalTable(globalAttData);
                renderGHPagination(res.pagination);
                
                if (res.is_truncated) {
                    if(typeof showToast !== 'undefined') showToast('Display limit reached (2,000).', 'warning');
                }
            } else {
                body.innerHTML = '<tr><td colspan="5" class="text-center py-5 text-danger">' + (res.message || 'Error loading records') + '</td></tr>';
            }
        })
        .catch(err => {
            console.error(err);
            body.innerHTML = '<tr><td colspan="5" class="text-center py-5 text-danger">Connection Error</td></tr>';
        });
    }

    function renderStats(stats) {
        if(!stats) return;
        animateNumber('stat-avg-attendance', stats.avg_attendance || 0, '%');
        animateNumber('stat-total-sessions', stats.total_sessions || 0);
        animateNumber('stat-avg-late', stats.punctuality || 0, '%');
        animateNumber('stat-at-risk', stats.at_risk || 0);
    }

    function animateNumber(id, val, suffix = '') {
        const el = document.getElementById(id);
        if(!el) return;
        const endVal = parseFloat(val);
        const duration = 1000;
        const startTime = performance.now();
        
        function update(currentTime) {
            const elapsed = currentTime - startTime;
            const progress = Math.min(elapsed / duration, 1);
            const ease = 1 - Math.pow(1 - progress, 4);
            const current = endVal * ease;
            let formatted = suffix === '%' ? current.toFixed(1) : Math.round(current);
            if (suffix === '%' && formatted.endsWith('.0')) formatted = parseInt(formatted);
            el.innerText = formatted + suffix;
            if (progress < 1) requestAnimationFrame(update);
        }
        requestAnimationFrame(update);
    }

    function renderGHPagination(p) {
        const container = document.getElementById('g-pagination-container');
        const list = document.getElementById('g-pagination-list');
        const info = document.getElementById('g-pagination-info');
        
        if (!p || p.total_pages <= 1) {
            container.style.setProperty('display', 'none', 'important');
            return;
        }

        container.style.setProperty('display', 'flex', 'important');
        
        const start = p.offset + 1;
        const end = Math.min(p.offset + p.limit, p.total_records);
        info.innerHTML = `Showing <b>${start}</b> to <b>${end}</b> of <b>${p.total_records}</b> entries`;

        let html = `
            <li class="page-item ${p.current_page <= 1 ? 'disabled' : ''}">
                <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark" href="#" data-global-records-action="page" data-page="${p.current_page - 1}">
                    <i class="fas fa-chevron-left small"></i>
                </a>
            </li>`;

        const start_page = Math.max(1, p.current_page - 2);
        const end_page = Math.min(p.total_pages, p.current_page + 2);

        for (let i = start_page; i <= end_page; i++) {
            html += `
                <li class="page-item ${p.current_page == i ? 'active' : ''}">
                    <a class="page-link rounded-2 border-0 shadow-none ${p.current_page == i ? 'text-white' : 'bg-white text-dark'}" 
                       style="${p.current_page == i ? 'background-color: #0056b3 !important;' : ''}" 
                       href="#" data-global-records-action="page" data-page="${i}">${i}</a>
                </li>`;
        }

        html += `
            <li class="page-item ${p.current_page >= p.total_pages ? 'disabled' : ''}">
                <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark" href="#" data-global-records-action="page" data-page="${p.current_page + 1}">
                    <i class="fas fa-chevron-right small"></i>
                </a>
            </li>`;
        
        list.innerHTML = html;
    }

    function renderGlobalTable(data) {
        const body = document.getElementById('global-history-body');
        
        if(!data || data.length === 0) {
            body.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center py-5">
                        <div class="d-flex flex-column align-items-center justify-content-center py-4">
                            <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 80px; height: 80px; background-color: #f8f9fa;">
                                <i class="fas fa-folder-open" style="font-size: 2.5rem; color: #cbd5e1;"></i>
                            </div>
                            <h6 class="fw-bold text-secondary mb-1">No Records Found</h6>
                            <p class="text-muted small mb-0">Try adjusting your filters to find what you're looking for.</p>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        let html = '';
        data.forEach((row) => {
            const total = parseInt(row.present||0) + parseInt(row.absent||0) + parseInt(row.late||0);
            const rate = total > 0 ? Math.round((parseInt(row.present||0)/total)*100) : 0;
            const pPct = total > 0 ? (row.present/total)*100 : 0;
            const aPct = total > 0 ? (row.absent/total)*100 : 0;
            const lPct = total > 0 ? (row.late/total)*100 : 0;

            // [FIX 3] XSS Hardening for all fields
            html += `
                <tr class="row-hover">
                    <td class="ps-4" style="min-width: 120px;">
                        <div class="fw-bold text-dark">${escapeHtml(formatDate(row.date))}</div>
                        <div class="small text-muted">${escapeHtml(row.time)} &bull; Created by ${escapeHtml(row.creator)}</div>
                    </td>
                    <td>
                        <div class="fw-bold text-dark">Class ${escapeHtml(row.class_name)} ${escapeHtml(row.section || '')}</div>
                        <div class="small text-muted">Scanning Logs</div>
                    </td>
                    <td class="d-none d-lg-table-cell">
                        <div class="attendance-bar">
                            <div class="bar-present" style="width: ${pPct}%" title="Present: ${row.present}"></div>
                            <div class="bar-absent" style="width: ${aPct}%" title="Absent: ${row.absent}"></div>
                            <div class="bar-late" style="width: ${lPct}%" title="Late: ${row.late}"></div>
                        </div>
                        <div class="small text-muted">${row.present}P / ${row.absent}A / ${row.late}L</div>
                    </td>
                    <td class="text-center d-none d-md-table-cell">
                        <span class="badge ${rate > 80 ? 'bg-success' : rate > 50 ? 'bg-warning' : 'bg-danger'} px-3 rounded-pill">${rate}%</span>
                    </td>
                    <td class="text-end pe-4">
                        <button class="btn btn-sm btn-light border rounded-pill" data-global-records-action="view-details" data-index="${row.gid}">
                            <i class="fas fa-eye"></i> View
                        </button>
                    </td>
                </tr>
            `;
        });
        body.innerHTML = html;
    }

    function viewDetails(index) {
        const row = globalAttData[index];
        if(!row) return;

        document.getElementById('detail-title').innerText = `Class ${row.class_name} ${row.section || ''}`;
        document.getElementById('detail-subtitle').innerText = `${formatDate(row.date)} at ${row.time}`;
        document.getElementById('detail-present').innerText = row.present;
        document.getElementById('detail-absent').innerText = row.absent;
        document.getElementById('detail-late').innerText = row.late;

        const body = document.getElementById('detail-body');
        body.innerHTML = '<tr><td colspan="4" class="text-center py-4"><div class="spinner-border text-primary spinner-border-sm"></div></td></tr>';
        
        if (detailsModal) {
            detailsModal.show();
        }

        const fd = new FormData();
        fd.append('action', 'get_global_attendance_details');
        fd.append('date', row.date);
        fd.append('class_name', row.class_name);
        fd.append('section', row.section || '');
        fd.append('csrf_token', document.getElementById('global_att_csrf').value);

        fetch('global_attendance.php?ajax=1', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if(res.success) {
                if(!res.students || res.students.length === 0) {
                    body.innerHTML = `
                        <tr>
                            <td colspan="4" class="text-center py-5">
                                <div class="d-flex flex-column align-items-center justify-content-center py-4">
                                    <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 60px; height: 60px; background-color: #f8f9fa;">
                                        <i class="fas fa-folder-open" style="font-size: 1.5rem; color: #cbd5e1;"></i>
                                    </div>
                                    <h6 class="fw-bold text-secondary mb-1">No scan logs found.</h6>
                                    <p class="text-muted small mb-0">No records available for this session.</p>
                                </div>
                            </td>
                        </tr>
                    `;
                    return;
                }
                let html = '';
                res.students.forEach(st => {
                    const statusClass = 'status-' + (st.status || 'present');
                    html += `
                        <tr>
                            <td class="ps-4">
                                <div class="fw-bold text-dark">${escapeHtml(st.name)}</div>
                            </td>
                            <td>${escapeHtml(st.roll_no)}</td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="scan-time-badge" title="Check-in"><i class="fas fa-sign-in-alt text-success me-1"></i> ${formatTime(st.checkin_time)}</span>
                                    <span class="scan-time-badge" title="Check-out"><i class="fas fa-sign-out-alt text-primary me-1"></i> ${formatTime(st.checkout_time)}</span>
                                </div>
                            </td>
                            <td>
                                <span class="status-pill ${statusClass}">${escapeHtml(st.status)}</span>
                            </td>
                        </tr>
                    `;
                });
                body.innerHTML = html;
            } else {
                body.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-danger">Error loading details.</td></tr>';
            }
        })
        .catch(err => {
            console.error(err);
            body.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-danger">Connection Error. Please try again.</td></tr>';
        });
    }

    function filterGTable() {
        const query = document.getElementById('g-table-search').value.toLowerCase();
        if (!globalAttData) return;
        const filtered = globalAttData.filter(r => {
            return (r.class_name || '').toLowerCase().includes(query) || 
                   (r.section || '').toLowerCase().includes(query) ||
                   (r.date || '').toLowerCase().includes(query);
        });
        renderGlobalTable(filtered);
    }

    function formatTime(t) {
        if(!t) return '--';
        const [h, m] = t.split(':');
        const hour = parseInt(h);
        const ampm = hour >= 12 ? 'PM' : 'AM';
        const h12 = hour % 12 || 12;
        return h12 + ':' + m + ' ' + ampm;
    }

    function formatDate(d) {
        if(!d) return '--';
        // [FIX 4] Timezone robust parsing (avoids UTC flip)
        const parts = d.split('-');
        const dt = new Date(parts[0], parts[1] - 1, parts[2]);
        const options = { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' };
        return dt.toLocaleDateString('en-GB', options);
    }

    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    function exportGlobalAttendance(format, event) {
        const btn = event.currentTarget;
        const originalHtml = btn.innerHTML;
        
        // Visual Feedback
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Generating...';
        btn.disabled = true;

        const start = document.getElementById('g-filter-start').value;
        const end = document.getElementById('g-filter-end').value;
        const tech = document.getElementById('g-filter-tech').value;
        const cls = document.getElementById('g-filter-class').value;
        const sec = document.getElementById('g-filter-section').value;
        const status = document.getElementById('g-filter-status').value;
        const csrf = document.getElementById('global_att_csrf').value;
        
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'global_attendance.php';
        form.target = '_blank';

        const fields = {
            action: 'export_attendance',
            format: format,
            start_date: start,
            end_date: end,
            tech_id: tech,
            class_name: cls,
            section: sec,
            status: status,
            csrf_token: csrf
        };

        for (const key in fields) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = key;
            input.value = fields[key];
            form.appendChild(input);
        }

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);

        setTimeout(() => {
            btn.innerHTML = originalHtml;
            btn.disabled = false;
        }, 3000); // Reset after 3s
    }

    window.sortTable = function(n, headerEl) {
        var table = headerEl.closest('table');
        var tbody = table.querySelector('tbody');
        
        var dir = headerEl.getAttribute('data-sort-dir') === 'asc' ? 'desc' : 'asc';
        headerEl.setAttribute('data-sort-dir', dir);
        
        var icons = table.querySelectorAll('th .sort-icon');
        icons.forEach(ico => {
            ico.className = 'fas fa-sort sort-icon ms-1';
            ico.style.color = '#cbd5e1';
        });
        
        var activeIcon = headerEl.querySelector('.sort-icon');
        var rows = Array.from(table.rows).slice(1);
        
        var sortableRows = [];
        var nonSortableRows = [];
        
        rows.forEach(r => {
            if(r.querySelector('.spinner-border') || r.cells.length <= 1) {
                nonSortableRows.push(r);
            } else {
                sortableRows.push(r);
            }
        });

        sortableRows.sort(function(a, b) {
            var x = a.getElementsByTagName("TD")[n];
            var y = b.getElementsByTagName("TD")[n];
            if(!x || !y) return 0;
            
            var xContent = x.innerText.toLowerCase().replace(/[^a-z0-9.]/gi, '');
            var yContent = y.innerText.toLowerCase().replace(/[^a-z0-9.]/gi, '');
            
            if (!isNaN(parseFloat(xContent)) && !isNaN(parseFloat(yContent))) {
                xContent = parseFloat(xContent);
                yContent = parseFloat(yContent);
            }

            if (xContent < yContent) return dir === 'asc' ? -1 : 1;
            if (xContent > yContent) return dir === 'asc' ? 1 : -1;
            return 0;
        });

        sortableRows.forEach(r => tbody.appendChild(r));
        nonSortableRows.forEach(r => tbody.appendChild(r));
        
        if(activeIcon) {
            activeIcon.className = dir === 'asc' ? 'fas fa-sort-up sort-icon ms-1 text-primary' : 'fas fa-sort-down sort-icon ms-1 text-primary';
        }
    };

    if (!window.globalAttendanceRecordsDelegatedEventsBound) {
        window.globalAttendanceRecordsDelegatedEventsBound = true;
        document.addEventListener('click', function(event) {
            const el = event.target.closest('[data-global-records-action]');
            if (!el) return;

            const action = el.dataset.globalRecordsAction;
            if (action === 'export') {
                event.preventDefault();
                exportGlobalAttendance(el.dataset.format || 'csv', event);
            } else if (action === 'refresh') {
                event.preventDefault();
                loadGlobalHistory();
            } else if (action === 'page') {
                event.preventDefault();
                loadGlobalHistory(Number(el.dataset.page || 1));
            } else if (action === 'view-details') {
                event.preventDefault();
                viewDetails(Number(el.dataset.index || 0));
            } else if (action === 'sort') {
                event.preventDefault();
                sortTable(Number(el.dataset.column || 0), el);
            }
        });

        document.addEventListener('keyup', function(event) {
            if (event.target.closest('[data-global-records-input="filter"]')) {
                filterGTable();
            }
        });
    }
    loadGlobalHistory(); // [RE-ENABLED] Auto-load on entry
</script>
