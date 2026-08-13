<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');

// REQUIRE LOGIN
if (empty($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// Prevent student accounts from accessing this admin page
if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
    header("Location: student_portal.php");
    exit;
}

$institution = requireInstitutionApproval($conn, 'institution_register.php');
$institution_id = $institution['id'];
$isAjax = isset($_GET['ajax']);
$user_id = $_SESSION['user_id'];

// Access Restriction: Define role and technologies early
$user_role = strtolower($_SESSION['role'] ?? '');
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

// Fetch ALL assigned technologies for the user
$user_tech_ids = [];
if (!empty($_SESSION['user_id'])) {
    $tech_res = $conn->query("SELECT technology_id FROM user_technologies WHERE user_id = " . intval($_SESSION['user_id']));
    while ($t_row = $tech_res->fetch_assoc()) {
        $user_tech_ids[] = intval($t_row['technology_id']);
    }
}

// Legacy fallback
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : ($_SESSION['technology_id'] ?? 0);

// PERMISSION CHECK
if (!checkPermission('homework') && !checkPermission('quizzes') && !checkPermission('timetable')) {
    http_response_code(403);
    echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div>";
    exit;
}

$message = '';
$messageType = '';

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        $message = "Invalid CSRF token.";
        $messageType = 'error';
    } else {
        $action = $_POST['action'];

        if ($action === 'add_online_class') {
            $title = trim($_POST['title'] ?? '');
            $class_name = $_POST['class_name'] ?? 'All';
            $section = $_POST['section'] ?? null;
            $subject_id = intval($_POST['subject_id'] ?? 0);
            $platform = $_POST['platform'] ?? 'other';
            $meeting_url = trim($_POST['meeting_url'] ?? '');
            $meeting_id = trim($_POST['meeting_id'] ?? '');
            $meeting_password = trim($_POST['meeting_password'] ?? '');
            $class_date = $_POST['class_date'] ?? date('Y-m-d');
            $start_time = $_POST['start_time'] ?? '00:00';
            $duration = intval($_POST['duration_minutes'] ?? 60);
            $description = trim($_POST['description'] ?? '');

            $dt_input = $_POST['dept_tech'] ?? '';
            $dt_parts = explode('_', $dt_input);
            $dept_id = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
            $tech_id = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

            // Access Restriction: Handle Technology for Staff/Teachers
            if ($is_restricted_role && !empty($user_tech_ids)) {
                // If a specific tech was selected, verify it's assigned to the user
                if ($tech_id && !in_array($tech_id, $user_tech_ids)) {
                     $tech_id = $user_tech_ids[0];
                     $dept_id = $_SESSION['department_id'] ?? null;
                } elseif (!$tech_id) {
                     $tech_id = $user_tech_ids[0];
                     $dept_id = $_SESSION['department_id'] ?? null;
                }
            }

            if ($title && $meeting_url && $class_date && $start_time) {
                $stmt = $conn->prepare("INSERT INTO online_classes (institution_id, created_by, class_name, section, department_id, technology_id, subject_id, title, description, platform, meeting_url, meeting_id, meeting_password, class_date, start_time, duration_minutes, session_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $sess_id = $institution['active_session_id'] > 0 ? $institution['active_session_id'] : null;
                $stmt->bind_param("iissiiissssssssii", $institution_id, $user_id, $class_name, $section, $dept_id, $tech_id, $subject_id, $title, $description, $platform, $meeting_url, $meeting_id, $meeting_password, $class_date, $start_time, $duration, $sess_id);
                
                if ($stmt->execute()) {
                    $message = "Online class scheduled successfully!";
                    $messageType = 'success';
                } else {
                    $message = "Database error: " . $conn->error;
                    $messageType = 'error';
                }
                $stmt->close();
            } else {
                $message = "Please fill in all required fields.";
                $messageType = 'error';
            }
        } elseif ($action === 'delete_online_class') {
            $id = intval($_POST['id']);
            $stmt = $conn->prepare("DELETE FROM online_classes WHERE id = ? AND institution_id = ?");
            $stmt->bind_param("ii", $id, $institution_id);
            if ($stmt->execute()) {
                $message = "Class deleted successfully.";
                $messageType = 'success';
            }
            $stmt->close();
        }
    }
}

// Fetch Filters
$class_filter = $_GET['class_name'] ?? '';
$status_filter = $_GET['status'] ?? '';
$filter_dt = $_GET['filter_dt'] ?? '';
$dt_parts = explode('_', $filter_dt);
$f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
$f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

// Access Restriction: Force Technology Filter for Staff/Teachers
if ($is_restricted_role && !empty($user_tech_ids)) {
    // If no specific tech is selected in filter, or selected tech is not assigned to user
    if (empty($f_tech) || !in_array($f_tech, $user_tech_ids)) {
        $f_tech = null; // Clear individual filter to use multi-filter
        $use_multi_tech_filter = true;
    }
} else {
    $use_multi_tech_filter = false;
}

// Fetch Meta Data - Universal Global Mode
$classes = [];
$res = $conn->query("SELECT DISTINCT class_name FROM students WHERE institution_id = $institution_id ORDER BY class_name");
while($r = $res->fetch_assoc()) $classes[] = $r['class_name'];

// Fetch all Class-Section pairs for dynamic dropdowns from students + timetables (same as manage_classes.php)
$class_sections = [];
$active_sid = $institution['active_session_id'] ?? -1;
$cs_sql = "
    SELECT DISTINCT class_name, section FROM students
    WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section IS NOT NULL AND section != ''
    UNION
    SELECT DISTINCT class_name, section FROM timetables
    WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section IS NOT NULL AND section != ''
";
$cs_stmt = $conn->prepare($cs_sql);
$cs_stmt->bind_param("iiiiii", $institution_id, $active_sid, $active_sid, $institution_id, $active_sid, $active_sid);
$cs_stmt->execute();
$cs_res = $cs_stmt->get_result();
while ($r = $cs_res->fetch_assoc()) $class_sections[] = $r;
$cs_stmt->close();

$subjects = [];
$res = $conn->query("SELECT id, subject_name, class_name, section, technology_id FROM subjects WHERE institution_id = $institution_id ORDER BY subject_name");
while($r = $res->fetch_assoc()) $subjects[] = $r;

$departments = [];
$d_res = $conn->query("SELECT id, name FROM departments WHERE institution_id = $institution_id ORDER BY name");
while($d = $d_res->fetch_assoc()) {
    $dept_id = $d['id'];
    $p_res = $conn->query("SELECT id, name FROM technologies WHERE dept_id = $dept_id ORDER BY name");
    $d['programs'] = $p_res->fetch_all(MYSQLI_ASSOC);
    $departments[] = $d;
}

// Fetch Classes List
$sess_id = !empty($institution['active_session_id']) ? $institution['active_session_id'] : null;

$query_count = "SELECT COUNT(*) as total FROM online_classes oc WHERE oc.institution_id = ?";
$params_count = [$institution_id];
$types_count = "i";

if ($sess_id) {
    $query_count .= " AND oc.session_id = ?";
    $params_count[] = $sess_id;
    $types_count .= "i";
}

if ($class_filter) {
    $query_count .= " AND oc.class_name = ?";
    $params_count[] = $class_filter;
    $types_count .= "s";
}
if ($status_filter) {
    $query_count .= " AND oc.status = ?";
    $params_count[] = $status_filter;
    $types_count .= "s";
}
if ($f_tech) {
    $query_count .= " AND oc.technology_id = ?";
    $params_count[] = $f_tech;
    $types_count .= "i";
} elseif ($use_multi_tech_filter) {
    $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
    $query_count .= " AND oc.technology_id IN ($tech_ph)";
    foreach ($user_tech_ids as $tid) {
        $params_count[] = $tid;
        $types_count .= "i";
    }
} elseif ($f_dept) {
    $query_count .= " AND oc.department_id = ?";
    $params_count[] = $f_dept;
    $types_count .= "i";
}

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

$c_stmt = $conn->prepare($query_count);
$c_stmt->bind_param($types_count, ...$params_count);
$c_stmt->execute();
$total_records = $c_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_records / $limit);
$c_stmt->close();

$query = "SELECT oc.*, s.subject_name, d.name as dept_name, t.name as tech_name, u.name as creator_name
          FROM online_classes oc
          LEFT JOIN subjects s ON oc.subject_id = s.id
          LEFT JOIN departments d ON oc.department_id = d.id
          LEFT JOIN technologies t ON oc.technology_id = t.id
          LEFT JOIN users u ON oc.created_by = u.id
          WHERE oc.institution_id = ?";

$params = [$institution_id];
$types = "i";

if ($sess_id) {
    $query .= " AND oc.session_id = ?";
    $params[] = $sess_id;
    $types .= "i";
}

if ($class_filter) {
    $query .= " AND oc.class_name = ?";
    $params[] = $class_filter;
    $types .= "s";
}
if ($status_filter) {
    $query .= " AND oc.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if ($f_tech) {
    $query .= " AND oc.technology_id = ?";
    $params[] = $f_tech;
    $types .= "i";
} elseif ($use_multi_tech_filter) {
    $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
    $query .= " AND oc.technology_id IN ($tech_ph)";
    foreach ($user_tech_ids as $tid) {
        $params[] = $tid;
        $types .= "i";
    }
} elseif ($f_dept) {
    $query .= " AND oc.department_id = ?";
    $params[] = $f_dept;
    $types .= "i";
}

$query .= " ORDER BY oc.class_date DESC, oc.start_time DESC LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;
$types .= "ii";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$online_classes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Online Classes - Students Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<?php endif; ?>
<style nonce="<?= CSP_NONCE ?>">
/* Hyper-Professional Clean Dashboard */
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');

body, .body-wrapper, #main-wrapper { 
    background-color: #F4F6FA !important; 
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important;
}

.head-header { font-weight: 700; letter-spacing: -0.025em; color: #111827; }

/* Custom Table Card */
.custom-table-card { background: #ffffff; border-radius: 12px; border: 1px solid #e5e7eb; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03); overflow: hidden !important; }

/* Table overrides */
.table { margin-bottom: 0; width: 100%; border-collapse: collapse; display: table !important; min-width: 700px; }
.table thead { display: table-header-group; }
.table tbody { display: table-row-group; }
.table tr { display: table-row; }
.table td, .table th { display: table-cell; }

.table thead th { background-color: #f9fafb !important; color: #6b7280; font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; padding: 14px 24px; border-bottom: 1px solid #e5e7eb !important; border-top: none; white-space: nowrap; }
.table tbody td { padding: 16px 24px; color: #111827; font-size: 0.875rem; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
.table-hover tbody tr { transition: background-color 0.15s ease-in-out; }
.table-hover tbody tr:hover td { background-color: #f9fafb !important; }

/* Wrapper for horizontal scroll */
.table-responsive { overflow-x: auto !important; -webkit-overflow-scrolling: touch; border-radius: 12px; }

/* Stats & Indicators */
.stat-container { display: flex; flex-direction: column; gap: 4px; align-items: center; }
.stat-item { display: flex; align-items: center; gap: 6px; font-size: 0.8rem; color: #475569; white-space: nowrap; }
.stat-item i { font-size: 0.85rem; width: 14px; text-align: center; opacity: 0.7; }
.stat-item b { color: #1e293b; font-weight: 600; }

/* Dropdown fixes for hidden overflow */
.table-responsive { overflow: visible !important; }
.custom-table-card { overflow: visible !important; }
tbody tr { position: relative; }
.dropdown { position: static !important; }
.dropdown-menu { border: 1px solid #e5e7eb; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05); border-radius: 8px; padding: 4px; font-size: 0.875rem; position: absolute !important; }
.dropdown-item { border-radius: 6px; padding: 8px 16px; font-size: 0.875rem; font-weight: 500; transition: all 0.2s; color: #374151; }
.dropdown-item:hover { background-color: #f3f4f6; color: #111827; }

/* Avatars & Badges */
.subject-avatar { width: 40px; height: 40px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 1rem; margin-right: 16px; flex-shrink: 0; box-shadow: none; border: 1px solid rgba(0,0,0,0.05); }
.avatar-tone-0 { background: #f0fdf4; color: #16a34a; }
.avatar-tone-1 { background: #eff6ff; color: #1d4ed8; }
.avatar-tone-2 { background: #fef2f2; color: #dc2626; }
.avatar-tone-3 { background: #fff7ed; color: #d97706; }
.avatar-tone-4 { background: #f0f9ff; color: #0891b2; }
.target-badge, .status-badge, .badge, .filter-pill .pill-count { padding: 4px 10px; border-radius: 16px; font-size: 0.75rem; font-weight: 500; background: #f3f4f6; color: #374151; border: none; display: inline-flex; align-items: center; justify-content: center; letter-spacing: normal; text-transform: none; }
.badge-active, .status-ongoing { background: #dcfce7 !important; color: #166534 !important; }
.badge-upcoming, .status-scheduled { background: #fef3c7 !important; color: #92400e !important; }

/* Utility */
.fw-bold { font-weight: 600 !important; }
.text-muted { color: #6b7280 !important; }
.text-primary { color: #2563eb !important; }
.text-info { color: #0284c7 !important; }

/* Buttons */
.btn-primary { background: #4482F6 !important; border-color: #4482F6 !important; color: #fff !important; font-weight: 500; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); border-radius: 8px; }
.btn-primary:hover { background: #3b71d6 !important; border-color: #3b71d6 !important; }
.btn-action, .btn-white, .btn-light { border-radius: 8px !important; padding: 8px 16px; font-weight: 500; font-size: 0.875rem; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; border: 1px solid #d1d5db !important; background: #fff !important; color: #374151 !important; box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }
.btn-action:hover, .btn-white:hover, .btn-light:hover { background: #f9fafb !important; color: #111827 !important; }

/* Modals */
.modal-content { border-radius: 16px !important; border: 1px solid #e5e7eb; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); overflow: hidden; }
.modal-header { padding: 20px 24px; background: #fff; border-bottom: 1px solid #e5e7eb; }
.modal-body { padding: 24px; }
.modal-footer { padding: 16px 24px; border-top: 1px solid #e5e7eb; background: #f9fafb; }
.page-title-icon { font-size: 1.8rem; }
.page-subtitle { color: #4482F6; }
.filter-class-select { min-width: 150px; }
.filter-program-select { min-width: 200px; }
.empty-state { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:14px; padding:56px 24px; text-align:center; }
.empty-state-icon { width:72px; height:72px; background:#f1f5f9; border-radius:20px; display:flex; align-items:center; justify-content:center; }
.empty-state-icon i { font-size:2rem; color:#94a3b8; }
.empty-state-title { font-weight:700; font-size:1rem; color:#111827; margin-bottom:6px; }
.empty-state-text { font-size:0.875rem; color:#6b7280; }
.table-primary-col { width: 25%; }
.dropdown-menu-soft { border-radius: 12px; min-width: 180px; }
.page-link-active-blue { background-color: #0056b3 !important; }
.item-title { font-size: 1.1rem; }
.item-subtitle { letter-spacing: 0.5px; opacity: 0.8; }
.target-meta { font-size: 0.75rem; }
.schedule-date { color: #1e293b; }
.is-search-hidden { display: none !important; }

@media (max-width: 991px) {
    /* Main Layout */
    .container-fluid { padding-left: 16px !important; padding-right: 16px !important; overflow-x: hidden; }
    
    /* Header Stacking */
    .d-flex.justify-content-between.align-items-center.mb-5,
    .d-flex.flex-column.flex-md-row.justify-content-between.align-items-md-center {
        flex-direction: column !important;
        align-items: stretch !important;
        gap: 16px !important;
    }
    
    .d-flex.justify-content-between.align-items-center.mb-5 > div,
    .d-flex.flex-column.flex-md-row.justify-content-between.align-items-md-center > div {
        width: 100% !important;
        text-align: left;
    }
    
    /* Child Stacking for Input groups */
    .d-flex.justify-content-between.align-items-center.mb-5 > .d-flex.align-items-center.gap-3,
    .d-flex.flex-column.flex-md-row.justify-content-between.align-items-md-center > .d-flex.gap-2,
    .d-flex.flex-column.flex-md-row.justify-content-between.align-items-md-center > .d-flex.align-items-center.gap-2 {
        flex-direction: column !important;
        align-items: stretch !important;
        gap: 8px !important;
        width: 100% !important;
    }
    
    /* Component Resizing */
    .pro-filter-select, .pro-search-box {
        width: 100% !important;
        min-width: 100% !important;
    }
    .btn-action, .btn-white, .btn-primary { width: 100%; justify-content: center; }
    
    /* Table Settings */
    .table-responsive { overflow-x: auto !important; -webkit-overflow-scrolling: touch; border-radius: 12px; border: 1px solid #e5e7eb; }
    .table { min-width: 700px !important; display: table !important; }
    
    /* Card Padding Reset */
    .custom-table-card { border-radius: 12px; overflow: hidden !important; }
}

@media print {
    .app-header, .left-sidebar, .sidebar-nav, .btn, .dropdown { display: none !important; }
    body { background-color: white !important; }
    .table { width: 100% !important; min-width: auto; }
}
</style>
<?php if (!$isAjax): ?>
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

<div class="container-fluid pt-4 mb-5 px-4">
    <div class="d-flex justify-content-between align-items-center mb-5">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-1">
                <i class="fas fa-video text-primary page-title-icon"></i>
                Online Classes
            </h2>
            <p class="mb-0 page-subtitle">Schedule and manage virtual learning sessions</p>
        </div>
        <div class="d-flex align-items-center gap-3">
            <select id="filterClass" class="pro-filter-select shadow-none filter-class-select">
                <option value="" <?= empty($class_filter)?'selected':'' ?>>All Classes</option>
                <?php foreach($classes as $c): ?>
                    <option value="<?= $c ?>" <?= $class_filter==$c?'selected':'' ?>>Class <?= $c ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (!$is_restricted_role || count($user_tech_ids) > 1): ?>
            <select id="filterDeptTech" class="pro-filter-select shadow-none filter-program-select">
                <option value=""><?php echo ($is_restricted_role && count($user_tech_ids) > 1) ? 'My Technologies' : 'All Departs/Progs'; ?></option>
                <?php foreach ($departments as $dept): 
                    // If restricted, only show if this department contains any of their assigned technologies
                    if ($is_restricted_role) {
                        $has_prog = false;
                        foreach ($dept['programs'] as $prog) {
                            if (in_array($prog['id'], $user_tech_ids)) { $has_prog = true; break; }
                        }
                        if (!$has_prog) continue;
                    }
                ?>
                    <optgroup label="<?php echo htmlspecialchars($dept['name']); ?>">
                        <?php if (!$is_restricted_role): ?>
                            <option value="<?php echo $dept['id']; ?>_" <?php echo ($filter_dt == $dept['id'] . '_') ? 'selected' : ''; ?>>Whole <?php echo htmlspecialchars($dept['name']); ?></option>
                        <?php endif; ?>
                        <?php foreach ($dept['programs'] as $prog): 
                            if ($is_restricted_role && !in_array($prog['id'], $user_tech_ids)) continue;
                        ?>
                            <option value="<?php echo $dept['id'] . '_' . $prog['id']; ?>" <?php echo ($filter_dt == $dept['id'] . '_' . $prog['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($prog['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
            <div class="pro-search-box">
                <i class="fas fa-search pro-search-icon"></i>
                <input type="text" id="searchInput" class="form-control pro-search-input shadow-none" placeholder="Search classes...">
            </div>
        </div>
    </div>

    <?php if ($message): ?>
        <script nonce="<?= CSP_NONCE ?>">
            if (typeof showToast === 'function') {
                showToast("<?= addslashes($message) ?>", "<?= $messageType == 'success' ? 'success' : 'danger' ?>");
            }
        </script>
    <?php endif; ?>

    <div class="custom-table-card">
        <?php if (empty($online_classes)): ?>
            <div class="empty-state">
                <div class="empty-state-icon">
                    <i class="fas fa-video"></i>
                </div>
                <div>
                    <div class="empty-state-title">No online classes found</div>
                    <div class="empty-state-text">Scheduled classes for selected filters will appear here.</div>
                </div>
            </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="onlineClassesTable">
                <thead>
                    <tr>
                        <th class="ps-4 table-primary-col">CLASS DETAILS</th>
                        <th>TARGET</th>
                        <th>SCHEDULE</th>
                        <th class="text-center">STATS</th>
                        <th class="text-center">STATUS</th>
                        <th class="text-end pe-4">ACTIONS</th>
                    </tr>
                </thead>
                <tbody>
                        <?php foreach($online_classes as $oc): 
                            $date = date('D, M j, Y', strtotime($oc['class_date']));
                            $time = date('h:i A', strtotime($oc['start_time']));
                            
                            $initial = strtoupper(substr($oc['subject_name'] ?? 'C', 0, 1));
                            $colors = ['#f0fdf4', '#eff6ff', '#fef2f2', '#fff7ed', '#f0f9ff'];
                            $textColors = ['#16a34a', '#1d4ed8', '#dc2626', '#d97706', '#0891b2'];
                            $colorIndex = (crc32($oc['subject_name'] ?? 'Class') % count($colors));
                            $avatarTone = 'avatar-tone-' . abs($colorIndex);
                        ?>
                            <tr class="online-class-item">
                                <td class="ps-4">
                                    <div class="d-flex align-items-center">
                                        <div class="subject-avatar <?php echo $avatarTone; ?>">
                                            <?php echo $initial; ?>
                                        </div>
                                        <div>
                                            <div class="fw-bold mb-0 item-title"><?php echo htmlspecialchars($oc['title']); ?></div>
                                            <div class="text-muted small item-subtitle"><?php echo htmlspecialchars($oc['subject_name'] ?? 'General'); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="target-badge">
                                        Class <?php echo htmlspecialchars($oc['class_name']); ?>
                                    </span>
                                    <?php if ($oc['tech_name']): ?>
                                        <div class="mt-1 small text-primary fw-bold target-meta"><i class="fas fa-graduation-cap me-1"></i><?php echo htmlspecialchars($oc['tech_name']); ?></div>
                                    <?php elseif ($oc['dept_name']): ?>
                                        <div class="mt-1 small text-info fw-bold target-meta"><i class="fas fa-university me-1"></i><?php echo htmlspecialchars($oc['dept_name']); ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($oc['section'])): ?>
                                        <div class="mt-1 small text-muted opacity-75">Section: <?php echo htmlspecialchars($oc['section']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-medium schedule-date"><?php echo $date; ?></div>
                                    <div class="small text-muted fw-bold">
                                        <i class="far fa-calendar-alt me-1 opacity-50"></i><?php echo $time; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="stat-container">
                                        <div class="stat-item">
                                            <i class="fas fa-video text-primary"></i>
                                            <span class="text-uppercase"><b><?= $oc['platform'] ?></b></span>
                                        </div>
                                        <div class="stat-item">
                                            <i class="far fa-clock text-warning"></i>
                                            <span><b><?php echo $oc['duration_minutes']; ?></b> Mins</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <span class="status-badge badge-active">
                                        SCHEDULED
                                    </span>
                                </td>
                                <td class="text-end pe-4">
                                    <div class="dropdown text-end">
                                        <button class="btn btn-light btn-sm rounded-circle action-circle-btn border shadow-none" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport">
                                            <i class="fas fa-ellipsis-v"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg p-2 mt-2 dropdown-menu-soft">
                                            <li>
                                                <a class="dropdown-item rounded-2 py-2 mb-1" href="<?= htmlspecialchars($oc['meeting_url']) ?>" target="_blank">
                                                    <i class="fas fa-external-link-alt me-2 text-primary"></i>Join URL
                                                </a>
                                            </li>
                                            <li><hr class="dropdown-divider opacity-50"></li>
                                            <li>
                                                <form method="POST">
                                                    <input type="hidden" name="action" value="delete_online_class">
                                                    <input type="hidden" name="id" value="<?= $oc['id'] ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                    <button type="button" class="dropdown-item text-danger rounded-2 py-2 js-btn-delete-class">
                                                        <i class="fas fa-trash-alt me-2"></i>Delete
                                                    </button>
                                                </form>
                                            </li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($total_pages > 1): ?>
        <div class="px-4 py-3 border-top bg-light d-flex justify-content-between align-items-center">
            <div class="text-muted small">
                Showing <b><?php echo (int)($offset + 1); ?></b> to <b><?php echo (int)min($offset + $limit, $total_records); ?></b> of <b><?php echo (int)$total_records; ?></b> entries
            </div>
            <nav>
                <ul class="pagination pagination-sm mb-0 gap-1">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-btn-online-page" href="#" data-page="<?= (int)($page - 1) ?>">
                            <i class="fas fa-chevron-left small"></i>
                        </a>
                    </li>
                    <?php 
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    for ($i = $start_page; $i <= $end_page; $i++): 
                    ?>
                        <li class="page-item <?= $page == $i ? 'active' : '' ?>">
                            <a class="page-link rounded-2 border-0 shadow-none js-btn-online-page <?= $page == $i ? 'text-white page-link-active-blue' : 'bg-white text-dark' ?>" href="#" data-page="<?= (int)$i ?>"><?= (int)$i ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                        <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-btn-online-page" href="#" data-page="<?= (int)($page + 1) ?>">
                            <i class="fas fa-chevron-right small"></i>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    <!-- Floating Action Button -->
    <button class="floating-add-btn shadow-lg" id="btnFloatingAddOnlineClass" data-bs-toggle="modal" data-bs-target="#addClassModal">
        <i class="fas fa-plus"></i>
    </button>
</div>

<!-- Add Class Modal -->
<div class="modal fade" id="addClassModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom-0 pt-4 px-4">
                <h5 class="modal-title fw-bold">Schedule Online Class</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form action="" method="POST" class="px-4 pb-4 mt-2">
                <input type="hidden" name="action" value="add_online_class">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Target Class</label>
                        <select name="class_name" id="classSelectOnline" class="form-select rounded-3">
                            <option value="All">All Classes</option>
                            <?php foreach($classes as $c): ?>
                                <option value="<?= $c ?>">Class <?= $c ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-4 <?php echo ($is_restricted_role && count($user_tech_ids) <= 1) ? 'd-none' : ''; ?>">
                        <label class="form-label small fw-bold">Department / Program</label>
                        <select name="dept_tech" id="deptTechSelectOnline" class="form-select rounded-3">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $dept): 
                                if ($is_restricted_role) {
                                    $has_prog = false;
                                    foreach ($dept['programs'] as $prog) {
                                        if (in_array($prog['id'], $user_tech_ids)) { $has_prog = true; break; }
                                    }
                                    if (!$has_prog) continue;
                                }
                            ?>
                                <optgroup label="<?= htmlspecialchars($dept['name']) ?>">
                                    <?php if (!$is_restricted_role): ?>
                                        <option value="<?= $dept['id'] ?>_">Whole <?= htmlspecialchars($dept['name']) ?></option>
                                    <?php endif; ?>
                                    <?php foreach ($dept['programs'] as $p): 
                                        if ($is_restricted_role && !in_array($p['id'], $user_tech_ids)) continue;
                                    ?>
                                        <option value="<?= $dept['id'] . '_' . $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($is_restricted_role && count($user_tech_ids) <= 1): ?>
                        <input type="hidden" name="dept_tech" id="deptTechSelectOnline" value="<?php echo ($_SESSION['department_id'] ?? '') . '_' . ($user_tech_ids[0] ?? 0); ?>">
                    <?php endif; ?>

                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Section</label>
                        <select name="section" id="sectionSelect" class="form-select rounded-3">
                            <option value="">All Sections</option>
                        </select>
                    </div>

                    <div class="col-md-8">
                        <label class="form-label small fw-bold">Class Title *</label>
                        <input type="text" name="title" class="form-control rounded-3" required placeholder="e.g. Advanced Physics Session">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Subject</label>
                        <select name="subject_id" id="subjectSelectOnline" class="form-select rounded-3">
                            <option value="">Select Subject</option>
                        </select>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Platform</label>
                        <select name="platform" class="form-select rounded-3">
                            <option value="zoom">Zoom</option>
                            <option value="gmeet">Google Meet</option>
                            <option value="teams">MS Teams</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-bold">Meeting URL *</label>
                        <input type="url" name="meeting_url" class="form-control rounded-3" required placeholder="https://zoom.us/j/...">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Date *</label>
                        <input type="date" name="class_date" class="form-control rounded-3" required value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Start Time *</label>
                        <input type="time" name="start_time" class="form-control rounded-3" required value="<?= date('H:i') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Duration (mins)</label>
                        <input type="number" name="duration_minutes" class="form-control rounded-3" value="60">
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-bold">Description / Instructions</label>
                        <textarea name="description" class="form-control rounded-3" rows="3"></textarea>
                    </div>
                </div>

                <div class="mt-4 pt-2">
                    <button type="submit" class="btn btn-primary w-100 py-2 rounded-3 fw-bold">Schedule Class</button>
                </div>
            </form>
        </div>
    </div>
</div>

    <script nonce="<?= CSP_NONCE ?>">
        function confirmDeleteClass(form) {
            if (typeof window.smartConfirm === 'function') {
                window.smartConfirm('Delete Online Class', 'Are you sure you want to delete this class? Students will no longer be able to join this session.', function() {
                    if (typeof loadModule === 'function') {
                        const fd = new FormData(form);
                        fetch('online_classes.php?ajax=1', { method: 'POST', body: fd })
                        .then(r => r.text())
                        .then(html => {
                            const moduleContent = document.getElementById('module-content');
                            if (moduleContent) moduleContent.innerHTML = html;
                            else loadModule('online_classes.php');
                        })
                        .catch(err => {
                            console.error(err);
                            if (typeof showToast === 'function') showToast('Error deleting class', 'danger');
                        });
                    } else {
                        form.submit();
                    }
                });
            } else if (confirm('Delete this class?')) {
                form.submit();
            }
        }

        // Live Search Handler
        document.getElementById('searchInput')?.addEventListener('keyup', function() {
            const filter = this.value.toLowerCase();
            const items = document.querySelectorAll('.online-class-item');
            items.forEach(item => {
                const text = item.innerText.toLowerCase();
                item.classList.toggle('is-search-hidden', !text.includes(filter));
            });
        });

        function loadOnlineClasses(pageNum = 1) {
            const classVal = document.querySelector('.pro-filter-select')?.value || '';
            const dtVal = document.getElementById('filterDeptTech')?.value || '';
            if (typeof loadModule === 'function') {
                loadModule(`online_classes.php?page=${pageNum}&class_name=${encodeURIComponent(classVal)}&filter_dt=${encodeURIComponent(dtVal)}`);
            } else {
                window.location.href = `online_classes.php?page=${pageNum}&class_name=${encodeURIComponent(classVal)}&filter_dt=${encodeURIComponent(dtVal)}`;
            }
        }
        window.loadOnlineClasses = loadOnlineClasses;

        function loadSections(className, selectedSection = null) {
            const sectionSelect = document.getElementById('sectionSelect');
            if (!sectionSelect) return;
            
            const allSections = <?php echo json_encode($class_sections); ?>;
            const normalize = (str) => (str || '').replace(/^Class\s+/i, '').trim().toLowerCase();
            
            let filtered = [];
            if (!className || className === 'All') {
                // Unique sections globally
                const uniqueSections = [...new Set(allSections.map(s => s.section))];
                uniqueSections.forEach(sec => filtered.push({ section: sec }));
            } else {
                filtered = allSections.filter(s => normalize(s.class_name) == normalize(className));
            }
            
            let html = '<option value="">All Sections</option>';
            filtered.forEach(s => {
                html += `<option value="${s.section}" ${selectedSection == s.section ? 'selected' : ''}>Section ${s.section}</option>`;
            });
            sectionSelect.innerHTML = html;
        }
        
        function loadSubjectsOnline(className, selectedId = null) {
            const subjectSelect = document.getElementById('subjectSelectOnline');
            if (!subjectSelect) return;
            
            const deptTechVal = document.getElementById('deptTechSelectOnline')?.value || '';
            let selectedTechId = '';
            if (deptTechVal && deptTechVal.includes('_')) {
                selectedTechId = deptTechVal.split('_')[1];
            }
            
            const selectedSection = document.getElementById('sectionSelect')?.value || '';
            
            // Unless BOTH technology (program) and section are selected, show helper placeholder
            if (!selectedTechId || !selectedSection) {
                subjectSelect.innerHTML = '<option value="">Select Technology & Section First</option>';
                return;
            }
            
            subjectSelect.innerHTML = '<option value="">Loading...</option>';
            
            const subjects = <?php echo json_encode($subjects); ?>;
            const normalize = (str) => (str || '').replace(/^Class\s+/i, '').trim().toLowerCase();
            
            const filtered = subjects.filter(s => {
                const classMatches = className === 'All' || normalize(s.class_name) == normalize(className);
                if (!classMatches) return false;
                
                const techMatches = s.technology_id == selectedTechId || !s.technology_id || s.technology_id == 0;
                if (!techMatches) return false;
                
                const sectionMatches = normalize(s.section) == normalize(selectedSection) || !s.section;
                if (!sectionMatches) return false;
                
                return true;
            });
            
            let html = '<option value="">Select Subject</option>';
            filtered.forEach(s => {
                html += `<option value="${s.id}" ${selectedId == s.id ? 'selected' : ''}>${s.subject_name}</option>`;
            });
            subjectSelect.innerHTML = html;
        }
        window.loadSubjectsOnline = loadSubjectsOnline;

        // Init — AJAX-safe (DOMContentLoaded already fired for AJAX loads)
        function _ocSetupListeners() {
            loadSections('All');

            const classSelectOnline = document.getElementById('classSelectOnline');
            const subjectSelectOnline = document.getElementById('subjectSelectOnline');

            // Set initial subject placeholder
            if (classSelectOnline && subjectSelectOnline) {
                loadSubjectsOnline(classSelectOnline.value);
            }

            // Class change → reload sections + subjects
            classSelectOnline?.addEventListener('change', function() {
                loadSections(this.value);
                loadSubjectsOnline(this.value);
            });

            // Section change → reload subjects
            document.getElementById('sectionSelect')?.addEventListener('change', function() {
                const classVal = document.getElementById('classSelectOnline')?.value || 'All';
                loadSubjectsOnline(classVal);
            });

            // Dept/Program change → reload subjects
            document.getElementById('deptTechSelectOnline')?.addEventListener('change', function() {
                const classVal = document.getElementById('classSelectOnline')?.value || 'All';
                loadSubjectsOnline(classVal);
            });

            // CSP Event Listener Bindings for online_classes.php
            document.getElementById('filterClass')?.addEventListener('change', () => {
                if (typeof loadOnlineClasses === 'function') loadOnlineClasses();
            });
            document.getElementById('filterDeptTech')?.addEventListener('change', () => {
                if (typeof loadOnlineClasses === 'function') loadOnlineClasses();
            });
            document.getElementById('btnFloatingAddOnlineClass')?.addEventListener('click', function(e) {
                e.stopPropagation();
                const modalEl = document.getElementById('addClassModal');
                if (modalEl && typeof bootstrap !== 'undefined') {
                    e.preventDefault();
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            });

            document.addEventListener('click', function(e) {
                const delBtn = e.target.closest('.js-btn-delete-class');
                if (delBtn) {
                    const form = delBtn.closest('form');
                    if (form && typeof confirmDeleteClass === 'function') confirmDeleteClass(form);
                    return;
                }

                const pageBtn = e.target.closest('.js-btn-online-page');
                if (pageBtn) {
                    const pageNum = parseInt(pageBtn.dataset.page);
                    if (typeof loadOnlineClasses === 'function') loadOnlineClasses(pageNum);
                    return;
                }
            });
        }
        // Run immediately if DOM ready (AJAX case), otherwise wait
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', _ocSetupListeners);
        } else {
            _ocSetupListeners();
        }
    </script>
<?php if (!$isAjax): ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>
