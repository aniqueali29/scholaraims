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
// Strict check: Only redirect if role is student AND they have a confirmed student_id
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
$isAjax = isset($_GET['ajax']);

// Redirect if not AJAX
if (!$isAjax) {
    header("Location: index.php?module=attendance_records.php");
    exit();
}

$csrf_token = $_SESSION['csrf_token'] ?? '';
if (empty($csrf_token)) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $csrf_token = $_SESSION['csrf_token'];
}

try {
    // Fetch Subjects for Filter
    $subjects = [];
    $sub_query = "SELECT id, subject_name, code FROM subjects WHERE institution_id = ? ORDER BY subject_name ASC";
    if ($stmt = $conn->prepare($sub_query)) {
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($result && $row = $result->fetch_assoc()) {
            $subjects[] = $row;
        }
        $stmt->close();
    }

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

    // Fetch Students for Filter
    $all_students = [];
    $st_sql = "SELECT id, name, roll_no, class_name, section FROM students WHERE institution_id = ? AND status='active'";
    $st_params = [$institution_id];
    $st_types = "i";

    if ($institution['active_session_id'] != -1) {
        $st_sql .= " AND session_id = ?";
        $st_params[] = $institution['active_session_id'];
        $st_types .= "i";
    }
    $st_sql .= " ORDER BY name ASC";

    if ($stmt = $conn->prepare($st_sql)) {
        $stmt->bind_param($st_types, ...$st_params);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($result && $row = $result->fetch_assoc()) {
            $all_students[] = $row;
        }
        $stmt->close();
    }
} catch (Throwable $e) {
    echo "<div class='alert alert-danger m-4'>
            <h4 class='alert-heading'>Module Error</h4>
            <p>An error occurred while initializing the records module: " . htmlspecialchars($e->getMessage()) . "</p>
            <hr>
            <p class='mb-0 small'>File: " . basename($e->getFile()) . " | Line: " . $e->getLine() . "</p>
          </div>";
    exit;
}
?>

<div class="container-fluid px-4 py-4">
    <input type="hidden" id="att_records_csrf" value="<?php echo $csrf_token; ?>">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
                <i class="fas fa-calendar-check text-primary page-title-icon"></i>
                Subject Attendance Records
            </h2>
            <p class="text-secondary mb-0">View and analyze historical attendance data</p>
        </div>
        <div class="d-flex flex-row gap-2 w-100 w-md-auto align-items-center justify-content-md-end ms-md-auto">
            <div class="dropdown header-action-flex">
                <button class="btn btn-outline-primary rounded-pill px-3 px-md-4 dropdown-toggle w-100 text-nowrap header-action-btn" type="button" data-bs-toggle="dropdown">
                    <i class="fas fa-file-export me-2"></i>Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 export-menu">

                    <li><a class="dropdown-item py-2 js-export-attendance" href="#" data-format="pdf">
                        <i class="fas fa-file-pdf me-2 text-danger"></i>Raw Records (PDF)
                    </a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item py-2 js-export-attendance" href="#" data-format="csv">
                        <i class="fas fa-file-csv me-2 text-success"></i>Raw Records (CSV)
                    </a></li>
                </ul>
            </div>
            <button class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap w-100 js-load-history header-action-flex header-action-btn">
                <i class="fas fa-sync-alt me-2"></i>Refresh
            </button>
        </div>
        <style nonce="<?= CSP_NONCE ?>">
            .head-header {
                font-weight: 800;
                letter-spacing: -0.5px;
                color: #1e293b;
            }
            .page-title-icon { font-size: 1.8rem; }
            .header-action-flex { flex: 1 1 auto; }
            .header-action-btn { min-width: 120px; }
            .export-menu { min-width: 220px; }
            @media (min-width: 768px) {
                .d-flex .dropdown,
                .d-flex .js-load-history {
                    flex: 0 0 auto !important;
                    width: auto !important;
                }
            }
        </style>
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
                
                <?php 
                $def_start = $institution['active_session_start'] ?? date('Y-01-01');
                $def_end = $institution['active_session_end'] ?? date('Y-12-31');
                
                if (isset($institution['active_session_id']) && $institution['active_session_id'] == -1) {
                    $def_start = date('Y-m-d', strtotime('-5 years'));
                }
                ?>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Date Range</label>
                    <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-calendar-alt text-muted"></i></span>
                    <input type="date" id="filter-date-start" class="form-control border-start-0" value="<?php echo $def_start; ?>">
                </div>
                    <div class="text-center my-2 small text-muted">to</div>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="fas fa-calendar-alt text-muted"></i></span>
                        <input type="date" id="filter-date-end" class="form-control border-start-0" value="<?php echo $def_end; ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold">Technology / Program</label>
                    <select id="filter-technology" class="form-select rounded-3">
                        <option value="0">All Technologies</option>
                        <?php foreach($technologies as $tech): ?>
                            <option value="<?php echo $tech['id']; ?>">
                                <?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold">Subject</label>
                    <select id="filter-subject" class="form-select rounded-3">
                        <option value="">All Subjects</option>
                        <?php foreach($subjects as $sub): ?>
                            <option value="<?php echo $sub['id']; ?>"><?php echo htmlspecialchars($sub['subject_name']); ?> (<?php echo htmlspecialchars($sub['code'] ?? '--'); ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold">Class</label>
                    <select id="filter-class" class="form-select rounded-3">
                        <option value="">All Classes</option>
                        <?php foreach($classes as $cls): ?>
                            <option value="<?php echo htmlspecialchars($cls); ?>">Class <?php echo htmlspecialchars($cls); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold">Section</label>
                    <select id="filter-section" class="form-select rounded-3">
                        <option value="">All Sections</option>
                        <?php foreach($sections as $sec): ?>
                            <option value="<?php echo htmlspecialchars($sec); ?>">Section <?php echo htmlspecialchars($sec); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold">Student</label>
                    <select id="filter-student" class="form-select rounded-3">
                        <option value="">All Students</option>
                        <?php foreach($all_students as $st): ?>
                            <option value="<?php echo $st['id']; ?>" <?php echo ((isset($_GET['q_student_id']) && $_GET['q_student_id'] == $st['id']) ? 'selected' : ''); ?>>
                                <?php echo htmlspecialchars($st['name']); ?> (<?php echo htmlspecialchars($st['roll_no']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button class="btn btn-primary w-100 rounded-pill mt-4 shadow-sm js-load-history">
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
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light border-0"><i class="fas fa-search"></i></span>
                            <input type="text" id="record-search" class="form-control bg-light border-0" placeholder="Search sessions...">
                        </div>
                    </div>
                </div>
                <div class="table-responsive attendance-history-table-wrap">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light sticky-top">
                            <tr>
                                <th class="ps-4 js-sort-table sortable-date-col" data-column="0">Date & Time <i class="fas fa-sort sort-icon ms-1"></i></th>
                                <th class="js-sort-table sortable-col" data-column="1">Class/Section <i class="fas fa-sort sort-icon ms-1"></i></th>
                                <th class="d-none d-lg-table-cell js-sort-table sortable-col" data-column="2">Attendance Mix <i class="fas fa-sort sort-icon ms-1"></i></th>
                                <th class="text-center d-none d-md-table-cell js-sort-table sortable-col" data-column="3">Rate <i class="fas fa-sort sort-icon ms-1"></i></th>
                                <th class="text-end pe-4">Action</th>
                            </tr>
                        </thead>
                        <tbody id="history-body">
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
            </div>
        </div>
    </div>
</div>

<!-- Details Modal -->
<div class="modal fade" id="recordDetailsModal" tabindex="-1">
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
                </div>
                
                <!-- Modal Filters -->
                <div class="px-3 py-3 bg-white border-bottom">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-md">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-0"><i class="fas fa-search"></i></span>
                                <input type="text" id="modal-search" class="form-control bg-light border-0 js-filter-modal-table" placeholder="Search student...">
                            </div>
                        </div>
                        <div class="col-6 col-md-auto">
                            <select id="modal-filter-status" class="form-select form-select-sm rounded-pill border-light bg-light fw-bold text-muted w-100 js-filter-modal-table">
                                <option value="">All Status</option>
                                <option value="present">Present</option>
                                <option value="absent">Absent</option>
                                <option value="late">Late</option>
                                <option value="excused">Excused</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-auto">
                            <select id="modal-filter-technology" class="form-select form-select-sm rounded-pill border-light bg-light fw-bold text-muted w-100 js-filter-modal-table">
                                <option value="0">All Technologies</option>
                                <?php foreach($technologies as $tech): ?>
                                    <option value="<?php echo $tech['id']; ?>">
                                        <?php echo htmlspecialchars($tech['tech_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-auto">
                            <select id="modal-filter-subject" class="form-select form-select-sm rounded-pill border-light bg-light fw-bold text-muted w-100 js-filter-modal-table">
                                <option value="">All Subjects</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="table-responsive attendance-detail-table-wrap">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-white sticky-top">
                            <tr class="small text-uppercase text-muted">
                                <th class="ps-4">Student Name</th>
                                <th>Roll No</th>
                                <th>Subject</th>
                                <th>Status</th>
                                <th class="ps-4">Check-in</th>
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

<style nonce="<?= CSP_NONCE ?>">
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
    .glass-panel:hover {
        box-shadow: 0 15px 40px rgba(0,0,0,0.08);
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
    .pct-0 { width: 0%; }
    .pct-5 { width: 5%; }
    .pct-10 { width: 10%; }
    .pct-15 { width: 15%; }
    .pct-20 { width: 20%; }
    .pct-25 { width: 25%; }
    .pct-30 { width: 30%; }
    .pct-35 { width: 35%; }
    .pct-40 { width: 40%; }
    .pct-45 { width: 45%; }
    .pct-50 { width: 50%; }
    .pct-55 { width: 55%; }
    .pct-60 { width: 60%; }
    .pct-65 { width: 65%; }
    .pct-70 { width: 70%; }
    .pct-75 { width: 75%; }
    .pct-80 { width: 80%; }
    .pct-85 { width: 85%; }
    .pct-90 { width: 90%; }
    .pct-95 { width: 95%; }
    .pct-100 { width: 100%; }
    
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
    .attendance-history-table-wrap { max-height: 600px; }
    .attendance-detail-table-wrap { max-height: 400px; }
    .sortable-col { cursor: pointer; }
    .sortable-date-col { min-width: 120px; cursor: pointer; }
    .sort-icon { color: #cbd5e1; font-size: 0.75rem; }
    .empty-records-icon {
        width: 80px;
        height: 80px;
        background-color: #f8f9fa;
    }
    .empty-records-icon i {
        font-size: 2.5rem;
        color: #cbd5e1;
    }
    .empty-records-icon-sm {
        width: 60px;
        height: 60px;
        background-color: #f8f9fa;
    }
    .empty-records-icon-sm i {
        font-size: 1.5rem;
        color: #cbd5e1;
    }
    .history-date-col { min-width: 120px; }
    .history-subject { max-width: 250px; }
    
    @media print {
        .app-header, .left-sidebar, .sidebar-nav, .btn, .search-box, .filter-sidebar {
            display: none !important;
        }
        .container-fluid {
            width: 100% !important;
            padding: 0 !important;
            margin: 0 !important;
        }
        .glass-panel {
            box-shadow: none !important;
            border: 1px solid #eee !important;
            background: white !important;
        }
    }
</style>

<script nonce="<?= CSP_NONCE ?>">
    var historyModal = new bootstrap.Modal(document.getElementById('recordDetailsModal'));
    var activeRequestId = 0; // For race condition handling

    function escapeHtml(text) {
        if (text == null) return '';
        return String(text)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function percentClass(value) {
        const pct = Math.max(0, Math.min(100, Math.round(Number(value || 0) / 5) * 5));
        return `pct-${pct}`;
    }

    function loadHistory() {
        const startInput = document.getElementById('filter-date-start');
        const endInput = document.getElementById('filter-date-end');
        
        // Date Validation
        if (startInput.value > endInput.value) {
            if (typeof showToast === 'function') showToast('Start date cannot be after end date.', 'danger');
            return;
        }
        
        // Optional: Limit range to prevent massive queries (e.g. 2 years)
        const d1 = new Date(startInput.value);
        const d2 = new Date(endInput.value);
        const diffDays = Math.ceil(Math.abs(d2 - d1) / (1000 * 60 * 60 * 24));
        if (diffDays > 730) {
             if (typeof showToast === 'function') showToast('Date range too large. Please select a range within 2 years.', 'warning');
             return;
        }

        const body = document.getElementById('history-body');
        body.innerHTML = '<tr><td colspan="5" class="text-center py-5"><div class="spinner-border text-primary" role="status"></div></td></tr>';

        const fd = new FormData();
        fd.append('action', 'get_attendance_history');
        fd.append('start_date', document.getElementById('filter-date-start').value);
        fd.append('end_date', document.getElementById('filter-date-end').value);
        fd.append('subject_id', document.getElementById('filter-subject').value);
        fd.append('technology_id', document.getElementById('filter-technology').value);
        fd.append('class_name', document.getElementById('filter-class').value);
        fd.append('section', document.getElementById('filter-section').value);
        fd.append('student_id', document.getElementById('filter-student').value);
        fd.append('csrf_token', document.getElementById('att_records_csrf').value);
        
        // CSRF handled if needed, but get_attendance_history will be a RO action
        
        fetch('attendance_ajax.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if(res.success) {
                renderStats(res.stats);
                renderHistory(res.history);
            } else {
                // Session Timeout Handling
                 if (res.message === 'Unauthorized') {
                     window.location.reload(); 
                     return;
                 }
                 
                body.innerHTML = `<tr><td colspan="5" class="text-center py-5 text-danger">${res.message || 'Error loading data'}</td></tr>`;
                if (typeof showToast === 'function') showToast(res.message || 'Error loading history', 'danger');
            }
        })
        .catch(err => {
            console.error('Fetch error:', err);
            body.innerHTML = `<tr><td colspan="5" class="text-center py-5 text-danger">Server Error or Invalid Response</td></tr>`;
            if (typeof showToast === 'function') showToast('Connection error. Please try again.', 'danger');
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
        
        // Parse value to float for animation
        const endVal = parseFloat(val);
        const startVal = 0;
        const duration = 1000; // 1 second
        const startTime = performance.now();
        
        // If not a number (e.g. "--"), just set it
        if (isNaN(endVal)) {
            el.innerText = val + suffix;
            return;
        }

        function update(currentTime) {
            const elapsed = currentTime - startTime;
            const progress = Math.min(elapsed / duration, 1);
            
            // Ease out quart
            const ease = 1 - Math.pow(1 - progress, 4);
            
            const current = startVal + (endVal - startVal) * ease;
            
            // Format: Round to 1 dec for percentages, integer for counts
            let formatted = suffix === '%' ? current.toFixed(1) : Math.round(current);
            if (suffix === '%' && formatted.endsWith('.0')) formatted = parseInt(formatted); // remove .0
            
            el.innerText = formatted + suffix;
            
            if (progress < 1) {
                requestAnimationFrame(update);
            }
        }
        
        requestAnimationFrame(update);
    }

    function renderHistory(data) {
        const body = document.getElementById('history-body');
        
        // --- XSS FIX: Use data cache instead of embedding JSON ---
        window.historyDataCache = data || []; 
        // ---------------------------------------------------------

        if(!data || data.length === 0) {
            body.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center py-5">
                        <div class="d-flex flex-column align-items-center justify-content-center py-4">
                            <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3 empty-records-icon">
                                <i class="fas fa-folder-open"></i>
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
        data.forEach((row, index) => {
            const total = parseInt(row.present||0) + parseInt(row.absent||0) + parseInt(row.late||0);
            const rate = total > 0 ? Math.round((parseInt(row.present||0)/total)*100) : 0;
            const pPct = percentClass(total > 0 ? (row.present/total)*100 : 0);
            const aPct = percentClass(total > 0 ? (row.absent/total)*100 : 0);
            const lPct = percentClass(total > 0 ? (row.late/total)*100 : 0);

            html += `
                <tr class="row-hover">
                    <td class="ps-4 history-date-col">
                        <div class="fw-bold text-dark">${escapeHtml(formatDate(row.date))}</div>
                        <div class="small text-muted">${escapeHtml(row.time || '--')} &bull; Created by ${escapeHtml(row.creator || 'System')}</div>
                    </td>
                    <td>
                        <div class="fw-bold text-dark">Class ${escapeHtml(row.class_name)} ${escapeHtml(row.section || '')}</div>
                        <div class="small text-muted text-wrap history-subject">${escapeHtml(row.subject_name)}</div>
                    </td>
                    <td class="d-none d-lg-table-cell">
                        <div class="attendance-bar">
                            <div class="bar-present ${pPct}" title="Present: ${row.present}"></div>
                            <div class="bar-absent ${aPct}" title="Absent: ${row.absent}"></div>
                            <div class="bar-late ${lPct}" title="Late: ${row.late}"></div>
                        </div>
                        <div class="small text-muted">${row.present}P / ${row.absent}A / ${row.late}L</div>
                    </td>
                    <td class="text-center d-none d-md-table-cell">
                        <span class="badge ${rate > 80 ? 'bg-success' : rate > 50 ? 'bg-warning' : 'bg-danger'} px-3 rounded-pill">${rate}%</span>
                    </td>
                    <td class="text-end pe-4">
                        <button class="btn btn-sm btn-light border rounded-pill js-view-details" data-index="${index}">
                            <i class="fas fa-eye"></i> View
                        </button>
                    </td>
                </tr>
            `;
        });
        body.innerHTML = html;
    }

    function viewDetails(index) {
        // --- XSS FIX: Retrieve from cache ---
        const row = window.historyDataCache[index];
        if (!row) return;
        // ------------------------------------

        document.getElementById('detail-title').innerText = `${row.subject_name} - ${row.class_name}`;
        document.getElementById('detail-subtitle').innerText = `${formatDate(row.date)} at ${row.time}`;
        document.getElementById('detail-present').innerText = row.present;
        document.getElementById('detail-absent').innerText = row.absent;
        document.getElementById('detail-late').innerText = row.late;
        
        // Reset filters
        document.getElementById('modal-search').value = '';
        document.getElementById('modal-filter-status').value = '';
        document.getElementById('modal-filter-subject').innerHTML = '<option value="">All Subjects</option>';
        
        const body = document.getElementById('detail-body');
        body.innerHTML = '<tr><td colspan="4" class="text-center py-4"><div class="spinner-border text-primary spinner-border-sm"></div></td></tr>';
        
        historyModal.show();

        const fd = new FormData();
        fd.append('action', 'get_attendance_details');
        fd.append('date', row.date);
        fd.append('subject_id', row.subject_id || ''); 
        fd.append('class_name', row.class_name);
        fd.append('section', row.section);
        const technology = document.getElementById('filter-technology').value;
        if(technology > 0) fd.append('technology_id', technology);
        fd.append('csrf_token', document.getElementById('att_records_csrf').value);

        const requestId = ++activeRequestId; // Increment request ID

        fetch('attendance_ajax.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (requestId !== activeRequestId) return; // Ignore if a new request started

            if(res.success) {
                window.currentModalData = res.students || [];
                
                // Populate Subject Filter
                const subSelect = document.getElementById('modal-filter-subject');
                const uniqueSubjects = [...new Set(window.currentModalData.map(s => s.subject_name))];
                let subHtml = '<option value="">All Subjects</option>';
                uniqueSubjects.forEach(sub => {
                    if(sub) subHtml += `<option value="${sub}">${sub}</option>`;
                });
                subSelect.innerHTML = subHtml;
                
                // Auto-select the subject from the row if present to avoid confusion
                if (row.subject_name) {
                     const exists = [...subSelect.options].some(o => o.value === row.subject_name);
                     if (exists) subSelect.value = row.subject_name;
                }
                
                // Render
                filterModalTable();
            } else {
                body.innerHTML = `<tr><td colspan="4" class="text-center py-4 text-danger">${res.message || 'Error loading details'}</td></tr>`;
                if (typeof showToast === 'function') showToast(res.message || 'Error loading details', 'danger');
            }
        })
        .catch(err => {
            if (requestId !== activeRequestId) return;
            console.error('Fetch error:', err);
            body.innerHTML = `<tr><td colspan="4" class="text-center py-4 text-danger">Connection Error</td></tr>`;
            if (typeof showToast === 'function') showToast('Network error occurred.', 'danger');
        });
    }

    if (typeof window.currentModalData === 'undefined') {
        window.currentModalData = [];
    }

    function filterModalTable() {
        const search = document.getElementById('modal-search').value.toLowerCase();
        const status = document.getElementById('modal-filter-status').value;
        const subject = document.getElementById('modal-filter-subject').value;
        const body = document.getElementById('detail-body');

        const filtered = window.currentModalData.filter(s => {
            const name = (s.name || '').toLowerCase();
            const roll = (s.roll_no || '').toLowerCase();
            const matchSearch = name.includes(search) || roll.includes(search);
            const matchStatus = status === '' || s.status === status;
            const matchSubject = subject === '' || s.subject_name === subject;
            return matchSearch && matchStatus && matchSubject;
        });

        if(filtered.length === 0) {
            body.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center py-5">
                        <div class="d-flex flex-column align-items-center justify-content-center py-4">
                            <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3 empty-records-icon-sm">
                                <i class="fas fa-folder-open"></i>
                            </div>
                            <h6 class="fw-bold text-secondary mb-1">No matching records found.</h6>
                            <p class="text-muted small mb-0">Try a different search term.</p>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        let html = '';
        filtered.forEach(s => {
            const statusClass = s.status === 'present' ? 'text-success' : s.status === 'absent' ? 'text-danger' : s.status === 'late' ? 'text-warning' : 'text-primary';
            html += `
                <tr>
                    <td class="ps-4 fw-bold">${escapeHtml(s.name)}</td>
                    <td>${escapeHtml(s.roll_no)}</td>
                    <td><span class="badge bg-light text-dark border">${escapeHtml(s.subject_name)}</span></td>
                    <td><span class="${statusClass} text-capitalize"><i class="fas fa-circle x-small me-1"></i>${escapeHtml(s.status)}</span></td>
                    <td><small class="text-muted">${escapeHtml(s.check_in_time || '--')}</small></td>
                </tr>
            `;
        });
        body.innerHTML = html;
    }


    function formatDate(dateStr) {
        const options = { weekday: 'short', year: 'numeric', month: 'short', day: 'numeric' };
        return new Date(dateStr).toLocaleDateString(undefined, options);
    }

    async function exportAttendance(format) {
        const start = document.getElementById('filter-date-start').value;
        const end = document.getElementById('filter-date-end').value;
        const subject = document.getElementById('filter-subject').value;
        const className = document.getElementById('filter-class').value;
        const section = document.getElementById('filter-section').value;
        const studentId = document.getElementById('filter-student').value;
        const technology = document.getElementById('filter-technology').value;
        
        const fields = {
            format: format,
            start_date: start,
            end_date: end,
            subject_id: subject,
            class_name: className,
            section: section,
            student_id: studentId,
            csrf_token: document.getElementById('att_records_csrf').value
        };

        if(technology > 0) fields.technology_id = technology;

        const fd = new FormData();
        Object.keys(fields).forEach((name) => {
            fd.append(name, fields[name]);
        });

        try {
            const exportUrl = typeof getAjaxTargetUrl === 'function'
                ? getAjaxTargetUrl('attendance_export.php')
                : 'student_management/attendance_export.php';
            const response = await fetch(exportUrl, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin'
            });

            if (!response.ok) {
                const errorText = (await response.text()).replace(/\s+/g, ' ').trim();
                if (typeof showToast === 'function') {
                    let message = 'Attendance export failed.';
                    if (response.status === 401) message = 'Your session expired. Please sign in again.';
                    if (response.status === 403) message = 'You do not have permission to export attendance records.';
                    if (response.status === 405) message = 'Attendance export was blocked by an invalid request method.';
                    showToast(message || errorText, 'danger');
                }
                return;
            }

            const blob = await response.blob();
            const url = URL.createObjectURL(blob);

            if (format === 'pdf') {
                const preview = window.open(url, '_blank', 'noopener');
                if (!preview && typeof showToast === 'function') {
                    showToast('Popup blocked. Please allow popups to view the print report.', 'warning');
                }
                setTimeout(() => URL.revokeObjectURL(url), 60000);
            } else {
                const disposition = response.headers.get('Content-Disposition') || '';
                const match = disposition.match(/filename="?([^"]+)"?/i);
                const filename = match ? match[1] : 'attendance_raw.csv';
                const link = document.createElement('a');
                link.href = url;
                link.download = filename;
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(url);
            }

            if (typeof showToast === 'function') {
                const msg = format === 'pdf' 
                    ? 'Attendance report generated! Opening print view.' 
                    : 'Attendance data exported to CSV.';
                showToast(msg, 'success');
            }
        } catch (err) {
            console.error('Attendance export failed:', err);
            if (typeof showToast === 'function') {
                showToast('Attendance export failed. Please try again.', 'danger');
            }
        }
    }


    window.sortTable = function(n, headerEl) {
        var table = headerEl.closest('table');
        var tbody = table.querySelector('tbody');
        
        var dir = headerEl.getAttribute('data-sort-dir') === 'asc' ? 'desc' : 'asc';
        headerEl.setAttribute('data-sort-dir', dir);
        
        var icons = table.querySelectorAll('th .sort-icon');
        icons.forEach(ico => {
            ico.className = 'fas fa-sort sort-icon ms-1';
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

    if (!window.attendanceRecordsHandlersBound) {
        window.attendanceRecordsHandlersBound = true;

        document.addEventListener('click', function(e) {
            const loadButton = e.target.closest('.js-load-history');
            if (loadButton) {
                loadHistory();
                return;
            }

            const exportLink = e.target.closest('.js-export-attendance');
            if (exportLink) {
                e.preventDefault();
                exportAttendance(exportLink.dataset.format);
                return;
            }

            const viewButton = e.target.closest('.js-view-details');
            if (viewButton) {
                viewDetails(parseInt(viewButton.dataset.index, 10));
                return;
            }

            const sortHeader = e.target.closest('.js-sort-table');
            if (sortHeader) {
                sortTable(parseInt(sortHeader.dataset.column, 10), sortHeader);
            }
        });

        document.addEventListener('input', function(e) {
            if (e.target.closest('.js-filter-modal-table')) filterModalTable();
        });

        document.addEventListener('change', function(e) {
            if (e.target.closest('.js-filter-modal-table')) filterModalTable();
        });
    }

    // Auto load on start (Run immediately as this is injected via AJAX)
    loadHistory();
</script>
