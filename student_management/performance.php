<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// REQUIRE LOGIN
if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// Prevent student accounts from accessing this admin page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

// CHECK INSTITUTION APPROVAL
$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = $institution['id'];

// PERMISSION CHECK
if (!checkPermission('performance')) {
    http_response_code(403);
    echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div>";
    exit;
}
$session_id = $institution['active_session_id'];

// Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// AJAX Check
$isAjax = isset($_GET['ajax']);

try {
    // Fetch Sessions for Filter
    $sessions_list = [];
    $sess_query = "SELECT id, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, session_name DESC";
    if ($stmt = $conn->prepare($sess_query)) {
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while($row = $res->fetch_assoc()) {
            $sessions_list[] = $row;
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

    // Fetch Subjects for Filter (If needed, but usually performance is across types)
    // Fetch Exam Types for Filter
    $exam_types = [];
    // SECURITY FIX: Added p.institution_id check to prevent cross-institution data leakage
    // SECURITY FIX: Rely on Student's ID (s.institution_id) as source of truth since p.institution_id might be 0/legacy
    $et_query = "SELECT DISTINCT p.exam_type FROM performance p JOIN students s ON p.student_id = s.id WHERE s.institution_id = ? AND s.status = 'active'";
    $et_params = [$institution_id];
    $et_types = "i";
    
    if ($institution['active_session_id'] != -1) {
        $et_query .= " AND s.session_id = ?";
        $et_params[] = $institution['active_session_id'];
        $et_types .= "i";
        // Removed strict date filtering here to ensure types show up even if dates are slightly off or null
    }
    $et_query .= " ORDER BY exam_type ASC LIMIT 100"; // Added LIMIT
    
    if ($stmt = $conn->prepare($et_query)) {
        $stmt->bind_param($et_types, ...$et_params);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($result && $row = $result->fetch_assoc()) {
            $exam_types[] = $row['exam_type'];
        }
        $stmt->close();
    }

    // Fetch Classes for Filter
    $classes = [];
    $class_query = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status='active'";
    $c_params = [$institution_id];
    $c_types = "i";

    if ($institution['active_session_id'] != -1) {
        $class_query .= " AND session_id = ?";
        $c_params[] = $institution['active_session_id'];
        $c_types .= "i";
    }
    $class_query .= " ORDER BY class_name ASC LIMIT 100"; // Added LIMIT

    if ($stmt = $conn->prepare($class_query)) {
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
    $section_query = "SELECT DISTINCT section FROM students WHERE institution_id = ? AND section IS NOT NULL AND section != '' AND status='active'";
    $s_params = [$institution_id];
    $s_types = "i";

    if ($institution['active_session_id'] != -1) {
        $section_query .= " AND session_id = ?";
        $s_params[] = $institution['active_session_id'];
        $s_types .= "i";
    }
    $section_query .= " ORDER BY section ASC LIMIT 100"; // Added LIMIT

    if ($stmt = $conn->prepare($section_query)) {
        $stmt->bind_param($s_types, ...$s_params);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($result && $row = $result->fetch_assoc()) {
            $sections[] = $row['section'];
        }
        $stmt->close();
    }

    // Fetch Students for Filter
    $all_students = [];
    $student_query = "SELECT id, name, roll_no FROM students WHERE institution_id = ? AND status='active'";
    $st_params = [$institution_id];
    $st_types = "i";

    if ($institution['active_session_id'] != -1) {
        $student_query .= " AND session_id = ?";
        $st_params[] = $institution['active_session_id'];
        $st_types .= "i";
    }
    $student_query .= " ORDER BY name ASC LIMIT 500"; // Added LIMIT

    if ($stmt = $conn->prepare($student_query)) {
        $stmt->bind_param($st_types, ...$st_params);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($result && $row = $result->fetch_assoc()) {
            $all_students[] = $row;
        }
        $stmt->close();
    }
} catch (Throwable $e) {
    error_log("Performance Page Error: " . $e->getMessage());
    // Handle quietly in dashboard context
}

?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Performance Analysis - Students Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<?php endif; ?>
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo time(); ?>">
    <style nonce="<?= CSP_NONCE ?>">
    /* Clean & Functional Filter Styles */
    .filter-sidebar {
        background: #ffffff;
        border-radius: 16px;
        border: 1px solid #e2e8f0;
        padding: 1.5rem;
    }
    .filter-header {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 1.5rem;
        padding-bottom: 1rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .filter-section-title {
        font-size: 0.7rem;
        font-weight: 800;
        color: #94a3b8;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        margin-top: 1.5rem;
        margin-bottom: 0.75rem;
    }
    .filter-label {
        font-size: 0.85rem;
        font-weight: 600;
        color: #475569;
        margin-bottom: 0.4rem;
        display: block;
    }
    .filter-control {
        border-radius: 10px !important;
        border: 1px solid #e2e8f0 !important;
        background-color: #f8fafc !important;
        font-size: 0.9rem !important;
        padding: 0.6rem 0.75rem !important;
        height: auto !important;
        color: #1e293b !important;
        transition: all 0.2s ease;
    }
    .filter-control:focus {
        background-color: #ffffff !important;
        border-color: #4b49ac !important;
        box-shadow: 0 0 0 3px rgba(75, 73, 172, 0.1) !important;
        outline: none;
    }
    .apply-btn {
        background: #4b49ac;
        color: white;
        border: none;
        padding: 0.75rem;
        border-radius: 10px;
        font-weight: 700;
        width: 100%;
        margin-top: 1rem;
        transition: all 0.2s;
    }
    .apply-btn:hover {
        background: #3e3c91;
        transform: translateY(-1px);
    }
    .reset-link {
        display: block;
        text-align: center;
        font-size: 0.8rem;
        color: #64748b;
        text-decoration: none;
        margin-top: 1rem;
        font-weight: 500;
    }
    .reset-link:hover { color: #4b49ac; }

    /* Stats Cards - Clean & Professional */
    .stat-card {
        background: white;
        border-radius: 24px;
        border: 1.5px solid #f1f5f9;
        padding: 1.5rem;
        height: 100%;
        transition: all 0.3s ease;
        display: flex;
        flex-direction: column;
        justify-content: flex-start;
    }
    .stat-card:hover { transform: translateY(-5px); box-shadow: 0 10px 25px rgba(0,0,0,0.05); }
    .stat-card.active-card {
        border: 2.5px solid #b6b5ff;
    }
    .stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 1.25rem;
        font-size: 1.25rem;
    }
    .stat-label { 
        color: #64748b; 
        font-size: 0.85rem; 
        font-weight: 500; 
        margin-bottom: 0.5rem; 
        letter-spacing: 0.01em;
    }
    .stat-value { 
        color: #0f172a; 
        font-size: 1.75rem; 
        font-weight: 800; 
        line-height: 1;
    }
    .stat-value-sm {
        font-size: 1.1rem;
        line-height: 1.2;
    }
    .head-header {
        font-weight: 800;
        letter-spacing: -0.5px;
        color: #1e293b;
    }
    .export-menu { min-width: 220px; }
    .stat-purple-icon { color: #6f42c1; background-color: rgba(111, 66, 193, 0.1) !important; }
    .table-search-input { width: 200px; }
    .perf-table-wrap { max-height: 700px; }
    .empty-perf-icon { width: 80px; height: 80px; background-color: #f8f9fa; }
    .empty-perf-icon i { font-size: 2.5rem; color: #cbd5e1; }
    .perf-avatar-sm { width: 35px; height: 35px; font-size: 0.9rem; }
    .weighted-badge { font-size: 0.9rem; min-width: 65px; border: none; }
    .view-report-btn { width: 32px; height: 32px; padding: 0; display: inline-flex; align-items: center; justify-content: center; }
    .is-search-hidden { display: none !important; }
</style>
<?php if (!$isAjax): ?>
</head>
<?php endif; ?>
<?php if (!$isAjax): ?>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

    <div class="container mt-4 mb-5">

        <!-- Header & Stats -->
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
            <div>
                <h2 class="head-header mb-0"><i class="fas fa-chart-bar me-2 text-primary"></i>Performance Analysis</h2>
                <p class="text-secondary mb-0">Track academic progress and insights.</p>
            </div>
            <div class="d-flex gap-2">
                <div class="dropdown btn-group">
                    <button class="btn btn-outline-primary rounded-pill px-4 dropdown-toggle" type="button" data-bs-toggle="dropdown">
                        <i class="fas fa-file-export me-2"></i>Export
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 export-menu">

                        <li><a class="dropdown-item py-2" href="#" id="btnExportPdf">
                            <i class="fas fa-file-pdf me-2 text-danger"></i>Raw Report (PDF)
                        </a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item py-2" href="#" id="btnExportCsv">
                            <i class="fas fa-file-csv me-2 text-success"></i>Raw Data (CSV)
                        </a></li>
                    </ul>
                </div>
            </div>
        </div>
<div class="row">
    <!-- Filters Sidebar -->
    <div class="col-xl-3 col-lg-4 mb-4">
        <div class="filter-sidebar shadow-sm">
            <div class="filter-header">
                <i class="fas fa-filter text-primary"></i>
                <h5 class="mb-0 fw-bold">Analysis Filters</h5>
            </div>

            <div class="filter-section-title">Session & Dates</div>
            
            <div class="mb-3">
                <label class="filter-label">Academic Session</label>
                <select id="filter-session" class="form-select filter-control">
                    <option value="-1">All Sessions</option>
                    <?php foreach($sessions_list as $s): ?>
                        <option value="<?php echo $s['id']; ?>" <?php echo ($s['is_active'] ? 'selected' : ''); ?>>
                            <?php echo htmlspecialchars($s['session_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label class="filter-label">Exam Date Range</label>
                <div class="row g-2">
                    <div class="col-12 mb-2">
                        <input type="date" id="filter-date-start" class="form-control filter-control" 
                               value="<?php echo !empty($institution['active_session_start']) ? $institution['active_session_start'] : date('Y-m-01'); ?>"
                               title="Start Date">
                        <small class="text-muted ps-1">Start Date</small>
                    </div>
                    <div class="col-12">
                        <input type="date" id="filter-date-end" class="form-control filter-control" 
                               value="<?php echo !empty($institution['active_session_end']) ? $institution['active_session_end'] : date('Y-12-31'); ?>"
                               title="End Date">
                        <small class="text-muted ps-1">End Date</small>
                    </div>
                </div>
            </div>

            <div class="filter-section-title">Performance Filters</div>

            <div class="mb-3">
                <label class="filter-label">Exam Type</label>
                <select id="filter-exam-type" class="form-select filter-control">
                    <option value="">All Types</option>
                    <?php foreach($exam_types as $type): ?>
                        <option value="<?php echo htmlspecialchars($type); ?>"><?php echo htmlspecialchars($type); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

                    <div class="mb-3">
                        <label class="filter-label">Academic Program / Technology</label>
                        <select id="filter-technology" class="form-select filter-control">
                            <option value="0">All Programs</option>
                            <?php foreach($technologies as $tech): ?>
                                <option value="<?php echo $tech['id']; ?>">
                                    <?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="filter-label">Class</label>
                <select id="filter-class" class="form-select filter-control">
                    <option value="">All Classes</option>
                    <?php foreach($classes as $c): ?>
                        <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label class="filter-label">Section</label>
                <select id="filter-section" class="form-select filter-control">
                    <option value="">All Sections</option>
                    <?php foreach($sections as $sec): ?>
                        <option value="<?php echo htmlspecialchars($sec); ?>"><?php echo htmlspecialchars($sec); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-section-title">Specific Report</div>

            <div class="mb-3">
                <label class="filter-label">Individual Student</label>
                <select id="filter-student" class="form-select filter-control">
                    <option value="0">All Students</option>
                    <?php foreach($all_students as $st): ?>
                        <option value="<?php echo $st['id']; ?>">
                            <?php echo htmlspecialchars($st['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="button" class="apply-btn" id="btnApplyPerfFilters">
                <i class="fas fa-sync-alt me-2"></i> Apply Filters
            </button>
            
            <a href="#" class="reset-link" id="btnResetPerfFilters">
                <i class="fas fa-undo me-1"></i> Reset to Defaults
            </a>
        </div>
    </div>
            <!-- Main Content Area -->
            <div class="col-xl-9 col-lg-8">
                <!-- 5-Column Stats Grid (Clean & Professional) -->
                <!-- 5-Column Stats Grid (Equal Widths) -->
                <div class="row g-3 mb-4" id="perf-stats-container">
                    <div class="col-xl col-lg-4 col-md-6">
                        <div class="stat-card active-card">
                            <div class="stat-icon bg-primary bg-opacity-10 text-primary">
                                <i class="fas fa-star"></i>
                            </div>
                            <div class="stat-label">Weighted Index</div>
                            <div class="stat-value" id="stat-avg">--%</div>
                        </div>
                    </div>
                    <div class="col-xl col-lg-4 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-info bg-opacity-10 text-info">
                                <i class="fas fa-graduation-cap"></i>
                            </div>
                            <div class="stat-label text-truncate">Exam Average</div>
                            <div class="stat-value" id="stat-exam-avg">--%</div>
                        </div>
                    </div>
                    <div class="col-xl col-lg-4 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-success bg-opacity-10 text-success">
                                <i class="fas fa-bolt"></i>
                            </div>
                            <div class="stat-label text-truncate">Quiz Average</div>
                            <div class="stat-value" id="stat-quiz-avg">--%</div>
                        </div>
                    </div>
                    <div class="col-xl col-lg-6 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-purple bg-opacity-10 text-purple stat-purple-icon">
                                <i class="fas fa-list-ul"></i>
                            </div>
                            <div class="stat-label text-truncate">HW Average</div>
                            <div class="stat-value" id="stat-hw-avg">--%</div>
                        </div>
                    </div>
                    <div class="col-xl col-lg-6 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-warning bg-opacity-10 text-warning">
                                <i class="fas fa-trophy"></i>
                            </div>
                            <div class="stat-label text-truncate">Top Performer</div>
                            <div class="stat-value stat-value-sm text-truncate" id="stat-top">--</div>
                        </div>
                    </div>
                </div>

                <!-- Charts Section -->
                <div class="row g-4 mb-4">
                    <div class="col-lg-5">
                        <div class="filter-sidebar h-100">
                            <h6 class="fw-bold mb-3"><i class="fas fa-bullseye me-2 text-danger"></i>Strength Radar</h6>
                            <canvas id="radarChart" height="300"></canvas>
                        </div>
                    </div>
                    <div class="col-lg-7">
                        <div class="filter-sidebar h-100">
                            <h6 class="fw-bold mb-3"><i class="fas fa-chart-area me-2 text-primary"></i>Performance Trend</h6>
                            <canvas id="trendChart" height="200"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Student List Table -->
                <div class="filter-sidebar p-0 overflow-hidden">
                    <div class="p-3 border-bottom d-flex align-items-center justify-content-between">
                        <h6 class="fw-bold mb-0">Student Reports</h6>
                        <div class="d-flex gap-2">
                             <input type="text" id="tableSearch" class="form-control form-control-sm rounded-pill border-0 bg-light table-search-input" placeholder="Search students...">
                        </div>
                    </div>
                    <div class="table-responsive perf-table-wrap">
                        <table class="table table-hover align-middle mb-0" id="perfTable">
                            <thead class="bg-light sticky-top text-secondary small fw-bold">
                                <tr>
                                    <th class="ps-4">Student</th>
                                    <th>Class</th>
                                    <th class="text-center">Exam %</th>
                                    <th class="text-center">Quiz %</th>
                                    <th class="text-center">HW %</th>
                                    <th class="text-center">Weighted Index</th>
                                    <th class="text-end pe-4">Action</th>
                                </tr>
                            </thead>
                            <tbody id="perf-body">
                                <!-- Dynamically loaded -->
                                <tr><td colspan="6" class="text-center py-5 text-muted">Initialize loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <script nonce="<?= CSP_NONCE ?>">
    (function() {
        // Use var or attach to window to avoid "already declared" errors on re-injection
        var radarChart = null;
        var trendChart = null;
        
        window.updateFiltersDynamic = function() {
            const session_id = document.getElementById('filter-session').value;
            const tech_el = document.getElementById('filter-technology');
            const tech_id = tech_el ? tech_el.value : 0;
            const class_el = document.getElementById('filter-class');
            const class_name = class_el ? class_el.value : '';
            const sec_el = document.getElementById('filter-section');
            const section = sec_el ? sec_el.value : '';
            const stu_el = document.getElementById('filter-student');
            const student_id = stu_el ? stu_el.value : 0;

            const fd = new FormData();
            fd.append('action', 'get_session_filters');
            fd.append('session_id', session_id);
            fd.append('technology_id', tech_id);
            fd.append('class_name', class_name);
            fd.append('section', section);
            fd.append('csrf_token', '<?php echo $_SESSION["csrf_token"] ?? ""; ?>');

            fetch('performance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if(res.success) {
                    // Update Technology filter
                    const techSelect = document.getElementById('filter-technology');
                    if (techSelect && res.technologies && !tech_id) { // Only update if no specific tech is selected, or let's not update tech from tech if we want cascades. Wait, get_session_filters always returns all techs. It's safe to skip replacing tech.
                        // Better to not overwrite techSelect otherwise we lose current selection if not careful.
                    }

                    // Update Dates
                    const startEl = document.getElementById('filter-date-start');
                    const endEl = document.getElementById('filter-date-end');
                    if(startEl && !startEl.value) startEl.value = res.dates.start;
                    if(endEl && !endEl.value) endEl.value = res.dates.end;

                    // Update Class
                    if(class_el) {
                        let html = '<option value="">All Classes</option>';
                        res.classes.forEach(c => html += `<option value="${c}" ${class_name === c ? 'selected' : ''}>${c}</option>`);
                        class_el.innerHTML = html;
                    }

                    // Update Section
                    if(sec_el) {
                        let html = '<option value="">All Sections</option>';
                        res.sections.forEach(s => html += `<option value="${s}" ${section === s ? 'selected' : ''}>${s}</option>`);
                        sec_el.innerHTML = html;
                    }

                    // Update Students
                    if(stu_el) {
                        let html = '<option value="0">All Students</option>';
                        res.students.forEach(s => html += `<option value="${s.id}" ${student_id == s.id ? 'selected' : ''}>${s.name}</option>`);
                        stu_el.innerHTML = html;
                    }
                    
                    // Trigger Table Refresh
                    loadPerformanceHistory();
                } else {
                    console.error('Error updating filters:', res.message);
                }
            })
            .catch(err => {
                console.error('Fetch error for session filters:', err);
            });
        };

        window.loadPerformanceHistory = function() {
            const body = document.getElementById('perf-body');
            if (!body) return;
            body.innerHTML = '<tr><td colspan="7" class="text-center py-5"><div class="spinner-border text-primary" role="status"></div></td></tr>';

            const fd = new FormData();
            fd.append('action', 'get_performance_history');
            fd.append('csrf_token', '<?php echo $_SESSION["csrf_token"] ?? ""; ?>');
            
            // Safer element access
            const sessEl = document.getElementById('filter-session');
            const startEl = document.getElementById('filter-date-start');
            const endEl = document.getElementById('filter-date-end');
            const typeEl = document.getElementById('filter-exam-type');
            const classEl = document.getElementById('filter-class');
            const secEl = document.getElementById('filter-section');
            const techEl = document.getElementById('filter-technology'); // Added technology element
            const stuEl = document.getElementById('filter-student');

            fd.append('session_id', sessEl ? sessEl.value : -1);
            fd.append('start_date', startEl ? startEl.value : '');
            fd.append('end_date', endEl ? endEl.value : '');
            if(typeEl && typeEl.value) fd.append('exam_type', typeEl.value);
            if(classEl && classEl.value) fd.append('class_name', classEl.value);
            if(secEl && secEl.value) fd.append('section', secEl.value);
            if(techEl && techEl.value > 0) fd.append('technology_id', techEl.value); // Added technology_id
            if(stuEl && stuEl.value) fd.append('student_id', stuEl.value);
            
            fetch('performance_ajax.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if(res.success) {
                    renderStats(res.stats);
                    renderPerformanceTable(res.students);
                    renderCharts(res.students, res.stats);
                } else {
                    body.innerHTML = `<tr><td colspan="7" class="text-center py-5 text-danger">${res.message || 'Error loading data'}</td></tr>`;
                }
            })
            .catch(err => {
                console.error('Fetch error:', err);
                if (body) body.innerHTML = `<tr><td colspan="7" class="text-center py-5 text-danger">Server Error: ${err.message}</td></tr>`;
            });
        };

        function renderStats(stats) {
            const elAvg = document.getElementById('stat-avg');
            const elExam = document.getElementById('stat-exam-avg');
            const elQuiz = document.getElementById('stat-quiz-avg');
            const elHw = document.getElementById('stat-hw-avg');
            const elTop = document.getElementById('stat-top');

            if (elAvg) elAvg.innerText = (stats.avg || 0) + '%';
            if (elExam) elExam.innerText = (stats.exam_avg || stats.avg || 0) + '%';
            if (elQuiz) elQuiz.innerText = (stats.quiz_avg || 0) + '%';
            if (elHw) elHw.innerText = (stats.hw_avg || 0) + '%';
            if (elTop) elTop.innerText = stats.top_performer || 'N/A';
        }

        function renderCharts(students, stats) {
            const radarCanvas = document.getElementById('radarChart');
            if (radarCanvas) {
                const radarCtx = radarCanvas.getContext('2d');
                if (radarChart instanceof Chart) radarChart.destroy();
                radarChart = new Chart(radarCtx, {
                    type: 'radar',
                    data: {
                        labels: ['Exams', 'Quizzes', 'Homework'],
                        datasets: [{
                            label: 'Class Strengths',
                            data: [stats.exam_avg || 0, stats.quiz_avg || 0, stats.hw_avg || 0],
                            backgroundColor: 'rgba(75, 73, 172, 0.2)',
                            borderColor: '#4b49ac',
                            pointBackgroundColor: '#4b49ac',
                            borderWidth: 2
                        }]
                    },
                    options: {
                        scales: { r: { beginAtZero: true, max: 100 } },
                        plugins: { legend: { display: false } }
                    }
                });
            }

            const trendCanvas = document.getElementById('trendChart');
            if (trendCanvas) {
                const trendCtx = trendCanvas.getContext('2d');
                if (trendChart instanceof Chart) trendChart.destroy();
                
                const ranges = { '90-100': 0, '75-89': 0, '50-74': 0, '<50': 0 };
                students.forEach(s => {
                    const sc = s.weighted_score;
                    if (sc >= 90) ranges['90-100']++;
                    else if (sc >= 75) ranges['75-89']++;
                    else if (sc >= 50) ranges['50-74']++;
                    else ranges['<50']++;
                });

                trendChart = new Chart(trendCtx, {
                    type: 'bar',
                    data: {
                        labels: Object.keys(ranges),
                        datasets: [{
                            label: 'Students Count',
                            data: Object.values(ranges),
                            backgroundColor: '#4b49ac',
                            borderRadius: 8
                        }]
                    },
                    options: {
                        responsive: true,
                        plugins: { legend: { display: false } },
                        scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
                    }
                });
            }
        }

        function renderPerformanceTable(data) {
            const body = document.getElementById('perf-body');
            if (!body) return;
            if(!data || data.length === 0) {
                body.innerHTML = `
                    <tr>
                        <td colspan="7" class="text-center py-5">
                            <div class="d-flex flex-column align-items-center justify-content-center py-4">
                                <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-3 empty-perf-icon">
                                    <i class="fas fa-chart-line"></i>
                                </div>
                                <h6 class="fw-bold text-secondary mb-1">No Performance Data</h6>
                                <p class="text-muted small mb-0">Records will appear here once exams or quizzes are graded.</p>
                            </div>
                        </td>
                    </tr>
                `;
                return;
            }

            let html = '';
            data.forEach(s => {
                const weighted = s.weighted_score || 0;
                let bg_class = 'bg-secondary bg-opacity-10 text-secondary';
                
                if(weighted >= 90) bg_class = 'bg-success text-white';
                else if(weighted >= 75) bg_class = 'bg-info text-white';
                else if(weighted >= 40) bg_class = 'bg-primary text-white';
                else if(weighted > 0) bg_class = 'bg-danger text-white';

                html += `
                    <tr>
                        <td class="ps-4">
                            <div class="d-flex align-items-center">
                                <div class="avatar-circle me-3 perf-avatar-sm">${s.name.charAt(0).toUpperCase()}</div>
                                <div>
                                    <div class="fw-bold text-dark search-name">${s.name}</div>
                                    <div class="small text-muted">Roll: ${s.roll_no}</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border">${s.class_name} ${s.section ? '('+s.section+')' : ''}</span>
                        </td>
                        <td class="text-center">${s.avg_exam_score > 0 ? s.avg_exam_score + '%' : '-'}</td>
                        <td class="text-center">${s.avg_quiz_score > 0 ? s.avg_quiz_score + '%' : '-'}</td>
                        <td class="text-center">${s.avg_hw_score > 0 ? s.avg_hw_score + '%' : '-'}</td>
                        <td class="text-center">
                            <span class="badge rounded-pill ${bg_class} px-3 weighted-badge">${weighted}%</span>
                        </td>
                        <td class="text-end pe-4">
                            <a href="index.php?module=student_performance_view.php&student_token=${s.student_token}" class="btn btn-sm btn-outline-primary rounded-circle view-report-btn" title="View Individual Report">
                                <i class="fas fa-arrow-right"></i>
                            </a>
                        </td>
                    </tr>
                `;
            });
            body.innerHTML = html;
        }

        window.exportPerformance = function(format) {
            // Secure Export via POST (prevents CSRF token in URL)
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'performance_export.php';
            form.target = '_blank'; // Open in new tab

            // Helper to add hidden inputs safely
            const addInput = (name, value) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
            };

            // Gather values securely
            const getVal = (id) => {
                const el = document.getElementById(id);
                return el ? el.value : '';
            };

            addInput('format', format);
            addInput('csrf_token', '<?php echo $_SESSION["csrf_token"] ?? ""; ?>');
            addInput('session_id', getVal('filter-session') || -1);
            addInput('start_date', getVal('filter-date-start'));
            addInput('end_date', getVal('filter-date-end'));
            addInput('exam_type', getVal('filter-exam-type'));
            addInput('class_name', getVal('filter-class'));
            addInput('section', getVal('filter-section'));
            addInput('student_id', getVal('filter-student') || 0);

            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
            
            if (typeof showToast === 'function') {
                const msg = format === 'pdf' 
                    ? 'Report generated! Check the new tab to print.' 
                    : 'Success! Your CSV export is ready.';
                showToast(msg, 'success');
            }
        };


        window.filterTable = function() {
            const query = document.getElementById('tableSearch').value.toLowerCase();
            const rows = document.querySelectorAll('#perfTable tbody tr');
            rows.forEach(row => {
                const nameNode = row.querySelector('.search-name');
                const name = nameNode ? nameNode.innerText.toLowerCase() : '';
                row.classList.toggle('is-search-hidden', !name.includes(query));
            });
        };

        // CSP Event Listener Bindings for performance.php
        document.getElementById('btnExportPdf')?.addEventListener('click', () => {
            if (typeof exportPerformance === 'function') exportPerformance('pdf');
        });
        document.getElementById('btnExportCsv')?.addEventListener('click', () => {
            if (typeof exportPerformance === 'function') exportPerformance('csv');
        });

        ['filter-session', 'filter-exam-type', 'filter-technology', 'filter-class', 'filter-section'].forEach(id => {
            document.getElementById(id)?.addEventListener('change', () => {
                if (typeof updateFiltersDynamic === 'function') updateFiltersDynamic();
            });
        });

        document.getElementById('filter-student')?.addEventListener('change', () => {
            if (typeof loadPerformanceHistory === 'function') loadPerformanceHistory();
        });

        document.getElementById('btnApplyPerfFilters')?.addEventListener('click', () => {
            if (typeof loadPerformanceHistory === 'function') loadPerformanceHistory();
        });

        document.getElementById('btnResetPerfFilters')?.addEventListener('click', () => {
            if (typeof loadModule === 'function') loadModule('performance.php');
        });

        document.getElementById('tableSearch')?.addEventListener('input', () => {
            if (typeof filterTable === 'function') filterTable();
        });

        // Auto load
        loadPerformanceHistory();
    })();

    function viewStudentPerf(id) {
        loadModule('students.php'); // Fallback or customize as needed
    }
    </script>
<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>

