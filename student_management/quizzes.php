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

// PERMISSION CHECK
if (!checkPermission('quizzes')) {
    http_response_code(403);
    echo "<div class='alert alert-danger m-4'>You do not have permission to access this module.</div>";
    exit;
}
$institution_id = $institution['id'];
$isAjax = isset($_GET['ajax']);

// CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Access Restriction: Define role and technologies early
$user_role = strtolower($_SESSION['role'] ?? '');
$is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

// Fetch ALL assigned technologies for the user safely
$user_tech_ids = [];
if (!empty($_SESSION['user_id'])) {
    $tech_stmt = $conn->prepare("SELECT technology_id FROM user_technologies WHERE user_id = ?");
    $tech_stmt->bind_param("i", $_SESSION['user_id']);
    $tech_stmt->execute();
    $tech_res = $tech_stmt->get_result();
    while ($t_row = $tech_res->fetch_assoc()) {
        $user_tech_ids[] = intval($t_row['technology_id']);
    }
    $tech_stmt->close();
}

// Legacy fallback
$user_tech_id = !empty($user_tech_ids) ? $user_tech_ids[0] : ($_SESSION['technology_id'] ?? 0);

$message = '';
$messageType = '';

// Handle redirect messages
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'created') {
        $message = "Created Successfully";
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'updated') {
        $message = "Updated Successfully";
        $messageType = 'success';
    }
}

// Handle Delete Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_quiz') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "Invalid CSRF token.";
        $messageType = 'error';
    } else {
        // 9. Rate Limiting (Database Backed)
        require_once('../includes/database_rate_limiter.php');
        $rateLimiter = new DatabaseRateLimiter($conn);
        $ip_hash = md5($_SERVER['REMOTE_ADDR']);
        $limit_check = $rateLimiter->check($ip_hash, 'delete_quiz', 15, 60);
        
        if (!$limit_check['allowed']) {
             $message = "Too many delete requests. Please wait " . $limit_check['reset_in'] . "s.";
             $messageType = 'error';
        } else {
            $quiz_id = intval($_POST['quiz_id']);
            
            $allowed = true;
            if ($is_restricted_role) {
                $chk_stmt = $conn->prepare("SELECT technology_id FROM quizzes WHERE id = ? AND institution_id = ?");
                $chk_stmt->bind_param("ii", $quiz_id, $institution_id);
                $chk_stmt->execute();
                $chk_res = $chk_stmt->get_result()->fetch_assoc();
                $chk_stmt->close();
                
                if (!$chk_res || !in_array(intval($chk_res['technology_id']), $user_tech_ids, true)) {
                    $message = "You do not have permission to delete this quiz.";
                    $messageType = 'error';
                    $allowed = false;
                }
            }
            
            if ($allowed) {
                $stmt = $conn->prepare("DELETE FROM quizzes WHERE id = ? AND institution_id = ?");
                $stmt->bind_param("ii", $quiz_id, $institution_id);
                if ($stmt->execute()) {
                    logAdminAction($conn, $institution_id, $_SESSION['email'], "QUIZ_DELETE", "Deleted quiz ID: $quiz_id");
                    $message = "Quiz deleted successfully.";
                    $messageType = 'success';
                } else {
                    $message = "Error deleting quiz.";
                    $messageType = 'error';
                }
                $stmt->close();
            }
        }
    }
}

// Fetch Quizzes
$classes = [];
$c_stmt = $conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active' ORDER BY class_name");
$c_stmt->bind_param("i", $institution_id);
$c_stmt->execute();
$c_res = $c_stmt->get_result();
while ($row = $c_res->fetch_assoc()) $classes[] = $row['class_name'];
$c_stmt->close();

// Access Restriction: Force Technology Filter for Staff/Teachers
$class_filter = $_GET['class'] ?? '';
$filter_dt = $_GET['filter_dt'] ?? '';
$dt_parts = explode('_', $filter_dt);
$f_dept = !empty($dt_parts[0]) ? intval($dt_parts[0]) : null;
$f_tech = !empty($dt_parts[1]) ? intval($dt_parts[1]) : null;

$use_multi_tech_filter = false;
if ($is_restricted_role && !empty($user_tech_ids)) {
    // If no specific tech is selected in filter, or selected tech is not assigned to user
    if (empty($f_tech) || !in_array($f_tech, $user_tech_ids)) {
        $f_tech = null; // Clear individual filter to use multi-filter
        $use_multi_tech_filter = true;
    }
}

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

$count_query = "SELECT COUNT(*) as total FROM quizzes q WHERE q.institution_id = ?";
$count_params = [$institution_id];
$count_types = "i";

if ($class_filter) {
    $count_query .= " AND q.class_name = ?";
    $count_params[] = $class_filter;
    $count_types .= 's';
}
if ($f_tech) {
    $count_query .= " AND q.technology_id = ?";
    $count_params[] = $f_tech;
    $count_types .= "i";
} elseif ($use_multi_tech_filter) {
    $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
    $count_query .= " AND q.technology_id IN ($tech_ph)";
    foreach ($user_tech_ids as $tid) {
        $count_params[] = $tid;
        $count_types .= "i";
    }
} elseif ($f_dept) {
    $count_query .= " AND q.department_id = ?";
    $count_params[] = $f_dept;
    $count_types .= "i";
}
if (!empty($institution['active_session_id']) && $institution['active_session_id'] > 0) {
    $count_query .= " AND q.session_id = ?";
    $count_params[] = $institution['active_session_id'];
    $count_types .= "i";
}

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

$c_stmt = $conn->prepare($count_query);
$c_stmt->bind_param($count_types, ...$count_params);
$c_stmt->execute();
$total_records = $c_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_records / $limit);
$c_stmt->close();

$query = "
    SELECT q.*, s.subject_name, (SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = q.id) as question_count, t.name as tech_name, d.name as dept_name
    FROM quizzes q 
    LEFT JOIN subjects s ON q.subject_id = s.id 
    LEFT JOIN technologies t ON q.technology_id = t.id
    LEFT JOIN departments d ON q.department_id = d.id
    WHERE q.institution_id = ? 
";
$params = [$institution_id];
$types = "i";

if ($class_filter) {
    $query .= " AND q.class_name = ?";
    $params[] = $class_filter;
    $types .= 's';
}

if ($f_tech) {
    $query .= " AND q.technology_id = ?";
    $params[] = $f_tech;
    $types .= "i";
} elseif ($use_multi_tech_filter) {
    $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
    $query .= " AND q.technology_id IN ($tech_ph)";
    foreach ($user_tech_ids as $tid) {
        $params[] = $tid;
        $types .= "i";
    }
} elseif ($f_dept) {
    $query .= " AND q.department_id = ?";
    $params[] = $f_dept;
    $types .= "i";
}

// Filter by Active Session ID
if (!empty($institution['active_session_id']) && $institution['active_session_id'] > 0) {
    $query .= " AND q.session_id = ?";
    $params[] = $institution['active_session_id'];
    $types .= "i";
}

$query .= " ORDER BY q.id DESC LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;
$types .= "ii";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$res = $stmt->get_result();
$quizzes = [];
while ($row = $res->fetch_assoc()) $quizzes[] = $row;
$stmt->close();
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Quizzes - Students Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<?php endif; ?>
    <!-- student_owner_portal.css is now loaded globally in index.php -->
    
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
.table { margin-bottom: 0; width: 100%; border-collapse: collapse; display: table !important; min-width: 900px; }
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

/* Dropdown fixes for hidden overflow */
.table-responsive { overflow: visible !important; }
.custom-table-card { overflow: visible !important; }
tbody tr { position: relative; }
.dropdown { position: static !important; }
.dropdown-menu { border: 1px solid #e5e7eb; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05); border-radius: 8px; padding: 4px; font-size: 0.875rem; position: absolute !important; }
.dropdown-item { border-radius: 6px; padding: 8px 16px; font-size: 0.875rem; font-weight: 500; transition: all 0.2s; color: #374151; }
.dropdown-item:hover { background-color: #f3f4f6; color: #111827; }

/* Utility Overrides */
.fw-bold { font-weight: 600 !important; }
.text-muted { color: #6b7280 !important; }
.text-primary { color: #2563eb !important; }
.text-success { color: #16a34a !important; }
.text-danger { color: #dc2626 !important; }
.text-info { color: #0284c7 !important; }
.text-warning { color: #d97706 !important; }
.small { font-size: 0.875rem !important; }

/* Avatars & Badges */
.subject-avatar { width: 40px; height: 40px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 1rem; margin-right: 16px; flex-shrink: 0; box-shadow: none; border: 1px solid rgba(0,0,0,0.05); }
.target-badge, .status-badge, .badge, .filter-pill .pill-count { padding: 4px 10px; border-radius: 16px; font-size: 0.75rem; font-weight: 500; background: #f3f4f6; color: #374151; border: none; display: inline-flex; align-items: center; justify-content: center; letter-spacing: normal; text-transform: none; }
.badge-active, .status-completed { background: #dcfce7 !important; color: #166534 !important; }
.badge-upcoming, .status-ongoing { background: #fef3c7 !important; color: #92400e !important; }
.badge-ended, .status-pending { background: #f3f4f6 !important; color: #374151 !important; }
.status-rejected, .badge-late { background: #fee2e2 !important; color: #b91c1c !important; }
.badge-primary, .status-submitted { background: #dbeafe !important; color: #1e40af !important; }

/* Utility Overrides */
.fw-bold { font-weight: 600 !important; }
.text-muted { color: #6b7280 !important; }
.text-primary { color: #2563eb !important; }
.text-success { color: #16a34a !important; }
.text-danger { color: #dc2626 !important; }
.text-info { color: #0284c7 !important; }
.text-warning { color: #d97706 !important; }
.small { font-size: 0.875rem !important; }
.avatar-tone-0 { background: #f0fdf4; color: #16a34a; }
.avatar-tone-1 { background: #eff6ff; color: #1d4ed8; }
.avatar-tone-2 { background: #fef2f2; color: #dc2626; }
.avatar-tone-3 { background: #fff7ed; color: #d97706; }
.avatar-tone-4 { background: #f0f9ff; color: #0891b2; }
.page-title-icon { font-size: 1.8rem; }
.page-subtitle { font-size: 0.95rem; opacity: 0.9; }
.filter-class-select { min-width: 150px; }
.filter-program-select { min-width: 200px; }
.empty-state { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:14px; padding:56px 24px; text-align:center; }
.empty-state-icon { width:72px; height:72px; background:#f1f5f9; border-radius:20px; display:flex; align-items:center; justify-content:center; }
.empty-state-icon i { font-size:2rem; color:#94a3b8; }
.empty-state-title { font-weight:700; font-size:1rem; color:#111827; margin-bottom:6px; }
.empty-state-text { font-size:0.875rem; color:#6b7280; }
.table-primary-col { width: 25%; }
.dropdown-min-180 { min-width: 180px; }
.page-link-active-blue { background-color: #0056b3 !important; }
.item-title { font-size: 1.1rem; }
.item-subtitle { letter-spacing: 0.5px; opacity: 0.8; }
.target-meta { font-size: 0.75rem; }
.timeline-start { color: #64748b; }
.timeline-end { color: #94a3b8; font-size: 0.85rem; }
.timeline-icon { width: 15px; }
.is-search-hidden { display: none !important; }
</style>
<?php if (!$isAjax): ?>
</head>
<body>
    <?php include('../includes/layout/nav.php'); ?>
<?php endif; ?>

<div class="container-fluid pt-4 mb-5 px-4">
    
    <?php if ($message): ?>
        <script nonce="<?= CSP_NONCE ?>">
            (function() {
                const msg = "<?php echo addslashes($message); ?>";
                const type = "<?php echo $messageType === 'success' ? 'success' : 'error'; ?>";
                if (typeof window.showToast === 'function') {
                    window.showToast(msg, type);
                }
            })();
        </script>
    <?php endif; ?>

    <!-- Page Header -->
    <div class="d-flex justify-content-between align-items-center mb-5">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-1">
                <i class="fas fa-clipboard-check text-primary page-title-icon"></i>
                My Quizzes
            </h2>
            <p class="text-info fw-medium mb-0 page-subtitle">Create and manage your online assessments</p>
        </div>
        <div class="d-flex align-items-center gap-3">
             <select id="filterClass" class="pro-filter-select shadow-none filter-class-select">
                <option value="" <?php echo empty($class_filter) ? 'selected' : ''; ?>>All Classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo htmlspecialchars($c); ?>" <?php echo $class_filter === $c ? 'selected' : ''; ?>>
                        Class <?php echo htmlspecialchars($c); ?>
                    </option>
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
                <input type="text" id="searchInput" class="form-control pro-search-input shadow-none" placeholder="Search quizzes...">
            </div>
        </div>
    </div>

    <!-- Quizzes Table -->
    <div class="custom-table-card">
        <?php if (empty($quizzes)): ?>
            <div class="empty-state">
                <div class="empty-state-icon">
                    <i class="fas fa-clipboard-check"></i>
                </div>
                <div>
                    <div class="empty-state-title">No quizzes found</div>
                    <div class="empty-state-text">Quizzes for selected classes will appear here.</div>
                </div>
            </div>
        <?php else: ?>
        <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="quizTable">
                    <thead>
                        <tr>
                            <th class="ps-4 table-primary-col">QUIZ DETAILS</th>
                            <th>TARGET</th>
                            <th>TIMELINE</th>
                            <th class="text-center">STATS</th>
                            <th class="text-center">STATUS</th>
                            <th class="text-end pe-4">ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($quizzes as $quiz): 
                            $status = 'UPCOMING';
                            $statusClass = 'upcoming';
                            $now = time();
                            $start = strtotime($quiz['start_time']);
                            $end = strtotime($quiz['end_time']);
                            
                            if ($now >= $start && $now <= $end) {
                                $status = 'ACTIVE';
                                $statusClass = 'active';
                            } elseif ($now > $end) {
                                $status = 'ENDED';
                                $statusClass = 'ended';
                            }

                            $initial = strtoupper(substr($quiz['subject_name'] ?? 'Q', 0, 1));
                            $colors = ['#f0fdf4', '#eff6ff', '#fef2f2', '#fff7ed', '#f0f9ff'];
                            $textColors = ['#16a34a', '#1d4ed8', '#dc2626', '#d97706', '#0891b2'];
                            $colorIndex = (crc32($quiz['subject_name'] ?? 'Quiz') % count($colors));
                            $avatarTone = 'avatar-tone-' . abs($colorIndex);
                        ?>
                        <tr class="quiz-item">
                            <td class="ps-4">
                                <div class="d-flex align-items-center">
                                    <div class="subject-avatar <?php echo $avatarTone; ?>">
                                        <?php echo $initial; ?>
                                    </div>
                                    <div>
                                        <div class="fw-bold mb-0 item-title"><?php echo htmlspecialchars($quiz['title']); ?></div>
                                        <div class="text-muted small item-subtitle"><?php echo htmlspecialchars($quiz['subject_name'] ?? 'General'); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="target-badge">
                                    Class <?php echo htmlspecialchars($quiz['class_name'] ?? ''); ?>
                                </span>
                                <?php if (!empty($quiz['tech_name'])): ?>
                                    <div class="mt-1 small text-primary fw-bold target-meta"><i class="fas fa-graduation-cap me-1"></i><?php echo htmlspecialchars($quiz['tech_name']); ?></div>
                                <?php elseif (!empty($quiz['dept_name'])): ?>
                                    <div class="mt-1 small text-info fw-bold target-meta"><i class="fas fa-university me-1"></i><?php echo htmlspecialchars($quiz['dept_name']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($quiz['section'])): ?>
                                    <div class="mt-1 small text-muted opacity-75">Section: <?php echo htmlspecialchars($quiz['section']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="timeline-box">
                                    <div class="d-flex align-items-center gap-2 mb-1 timeline-start">
                                        <i class="far fa-calendar-alt text-primary opacity-50 timeline-icon"></i>
                                        <b><?php echo date('M d, h:i A', $start); ?></b>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 timeline-end">
                                        <i class="fas fa-hourglass-end text-danger opacity-50 timeline-icon"></i>
                                        Ends: <?php echo date('M d, h:i A', $end); ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="stat-container">
                                    <div class="stat-item">
                                        <i class="far fa-question-circle text-primary"></i>
                                        <span><b><?php echo $quiz['question_count']; ?></b> Questions</span>
                                    </div>
                                    <div class="stat-item">
                                        <i class="far fa-clock text-warning"></i>
                                        <span><b><?php echo $quiz['duration_minutes']; ?></b> Mins</span>
                                    </div>
                                </div>
                            </td>
                            <td class="text-center">
                                <span class="status-badge badge-<?php echo $statusClass; ?>">
                                    <?php echo $status; ?>
                                </span>
                            </td>
                            <td class="text-end pe-4">
                                <div class="dropdown d-inline-block">
                                    <button class="btn btn-light btn-sm rounded-circle action-circle-btn border shadow-none" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}'>
                                        <i class="fas fa-ellipsis-v"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg p-2 rounded-4 mt-2 dropdown-min-180">
                                        <li><a class="dropdown-item rounded-2 py-2 js-btn-load-module" href="#" data-module="quiz_results.php?quiz_id=<?php echo $quiz['id']; ?>"><i class="fas fa-chart-bar me-2 text-primary"></i>Results</a></li>
                                        <?php if ($status !== 'ENDED'): ?>
                                            <li><a class="dropdown-item rounded-2 py-2 js-btn-load-module" href="#" data-module="create_quiz.php?edit_id=<?php echo $quiz['id']; ?>"><i class="fas fa-pen me-2 text-info"></i>Edit</a></li>
                                        <?php endif; ?>
                                        <li><hr class="dropdown-divider"></li>
                                        <li>
                                            <form method="POST" class="delete-quiz-form">
                                                <input type="hidden" name="action" value="delete_quiz">
                                                <input type="hidden" name="quiz_id" value="<?php echo $quiz['id']; ?>">
                                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                                <button type="button" class="dropdown-item rounded-2 py-2 text-danger js-btn-delete-quiz">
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
                Showing <b><?php echo (int)($offset + 1); // nosemgrep ?></b> to <b><?php echo (int)min($offset + $limit, $total_records); // nosemgrep ?></b> of <b><?php echo (int)$total_records; // nosemgrep ?></b> entries
            </div>
            <nav>
                <ul class="pagination pagination-sm mb-0 gap-1">
                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                        <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-btn-quiz-page" href="#" data-page="<?php echo (int)($page - 1); // nosemgrep ?>">
                            <i class="fas fa-chevron-left small"></i>
                        </a>
                    </li>
                    <?php 
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    for ($i = $start_page; $i <= $end_page; $i++): 
                    ?>
                        <li class="page-item <?php echo $page == $i ? 'active' : ''; ?>">
                            <a class="page-link rounded-2 border-0 shadow-none js-btn-quiz-page <?php echo $page == $i ? 'text-white page-link-active-blue' : 'bg-white text-dark'; ?>" href="#" data-page="<?php echo (int)$i; // nosemgrep ?>"><?php echo (int)$i; // nosemgrep ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : '' ?>">
                        <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-btn-quiz-page" href="#" data-page="<?php echo (int)($page + 1); // nosemgrep ?>">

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
    <button class="floating-add-btn shadow-lg" id="btnFloatingCreateQuiz">
        <i class="fas fa-plus"></i>
    </button>
</div>

<script nonce="<?= CSP_NONCE ?>">
    function loadQuizzes(pageNum = 1) {
        const classVal = document.querySelector('.pro-filter-select')?.value || '';
        const dtVal = document.getElementById('filterDeptTech')?.value || '';
        loadModule(`quizzes.php?page=${pageNum}&class=${encodeURIComponent(classVal)}&filter_dt=${encodeURIComponent(dtVal)}`);
    }
    window.loadQuizzes = loadQuizzes;

    // Simple Search Filter
    document.getElementById('searchInput').addEventListener('keyup', function() {
        let filter = this.value.toLowerCase();
        let items = document.querySelectorAll('.quiz-item');
        
        items.forEach(function(item) {
            let text = item.textContent.toLowerCase();
            if(text.includes(filter)) {
                item.classList.remove('is-search-hidden');
            } else {
                item.classList.add('is-search-hidden');
            }
        });
    });

    function confirmDeleteQuiz(form) {
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Quiz', 'Are you sure you want to delete this quiz? All related questions and results will be permanently removed. This action cannot be undone.', function() {
            if (typeof loadModule === 'function') {
                if (typeof $ !== 'undefined') $('#loader').show();
                const fd = new FormData(form);
                fetch('quizzes.php?ajax=1', { method: 'POST', body: fd })
                .then(r => r.text())
                .then(html => {
                    if (typeof $ !== 'undefined') $('#loader').hide();
                    const moduleContent = document.getElementById('module-content');
                    if (moduleContent) moduleContent.innerHTML = html;
                    else loadModule('quizzes.php');
                })
                .catch(err => {
                    console.error(err);
                    if (typeof $ !== 'undefined') $('#loader').hide();
                    if (typeof showToast === 'function') showToast('Error deleting quiz', 'danger');
                });
            } else {

                    form.submit();
                }
            });
        } else if (confirm('Delete this quiz?')) {
            form.submit();
        }
    }

    // CSP Event Listener Bindings for quizzes.php
    document.getElementById('filterClass')?.addEventListener('change', () => {
        if (typeof loadQuizzes === 'function') loadQuizzes();
    });
    document.getElementById('filterDeptTech')?.addEventListener('change', () => {
        if (typeof loadQuizzes === 'function') loadQuizzes();
    });
    document.getElementById('btnFloatingCreateQuiz')?.addEventListener('click', (e) => {
        e.stopPropagation();
        if (typeof loadModule === 'function') loadModule('create_quiz.php');
        else window.location.href = 'create_quiz.php';
    });

    document.addEventListener('click', function(e) {
        const modBtn = e.target.closest('.js-btn-load-module');
        if (modBtn) {
            const modUrl = modBtn.dataset.module;
            if (modUrl && typeof loadModule === 'function') loadModule(modUrl);
            return;
        }

        const delBtn = e.target.closest('.js-btn-delete-quiz');
        if (delBtn) {
            const form = delBtn.closest('form');
            if (form && typeof confirmDeleteQuiz === 'function') confirmDeleteQuiz(form);
            return;
        }

        const pageBtn = e.target.closest('.js-btn-quiz-page');
        if (pageBtn) {
            const pageNum = parseInt(pageBtn.dataset.page);
            if (typeof loadQuizzes === 'function') loadQuizzes(pageNum);
            return;
        }
    });
</script>

<?php if (!$isAjax): ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>

