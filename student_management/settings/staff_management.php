<?php
require_once('../../includes/security_headers.php');
include('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');

// REQUIRE LOGIN
if (!isset($_SESSION['user_id'])) {
    header("Location: " . getLoginUrl($_SERVER['REQUEST_URI']));
    exit;
}

// ACCESS CONTROL: Allow Superadmins and authorized staff with 'staff_management' permission.
if (!checkPermission('staff_management')) {
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
        header("Location: ../student_portal.php");
        exit;
    }
    header("Location: ../index.php");
    exit;
}

$institution = requireInstitutionApproval($conn, '../institution_register.php');
$institution_id = (int)$institution['id'];

// 1. FILTERS, SEARCH & PAGINATION
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

$roleFilter = $_GET['role'] ?? '';
$deptFilter = $_GET['dept'] ?? '';
$search = $_GET['search'] ?? '';
$sort_by = $_GET['sort'] ?? 'u.created_at';
$sort_order = $_GET['order'] ?? 'DESC';

// Validate sort columns to prevent SQL injection
$allowed_sort = ['u.name', 'u.role', 'd.name', 'u.designation', 'u.created_at'];
if (!in_array($sort_by, $allowed_sort)) $sort_by = 'u.created_at';
$sort_order = strtoupper($sort_order) === 'ASC' ? 'ASC' : 'DESC';

// 2. FETCH PLAN LIMITS (PREPARED)
$plan_stmt = $conn->prepare("SELECT plan_type FROM institutions WHERE id = ?");
$plan_stmt->bind_param("i", $institution_id);
$plan_stmt->execute();
$plan_row = $plan_stmt->get_result()->fetch_assoc();
$plan_stmt->close();

$current_plan = strtolower($plan_row['plan_type'] ?? 'free');
$staff_limit = ($current_plan === 'free') ? 10 : (($current_plan === 'standard') ? 30 : 999);
$is_pro = in_array($current_plan, ['pro', 'enterprise', 'unlimited']);

// 3. FETCH TOTAL STAFF COUNT FOR LIMIT CHECK (PREPARED)
$count_stmt = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE institution_id = ? AND role NOT IN ('super_admin', 'institution_admin', 'student')");
$count_stmt->bind_param("i", $institution_id);
$count_stmt->execute();
$current_staff_count = $count_stmt->get_result()->fetch_assoc()['count'];
$count_stmt->close();

$can_add_more = ($current_staff_count < $staff_limit);

// 4. CONSTRUCT FILTERED QUERY (PREPARED)
$where_clauses = ["u.institution_id = ?", "u.role NOT IN ('super_admin', 'institution_admin', 'student')"];
$params = [$institution_id];
$types = "i";

if ($roleFilter) {
    $where_clauses[] = "u.role = ?";
    $params[] = $roleFilter;
    $types .= "s";
}
if ($deptFilter) {
    $where_clauses[] = "u.department_id = ?";
    $params[] = (int)$deptFilter;
    $types .= "i";
}
if ($search) {
    $where_clauses[] = "(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.designation LIKE ?)";
    $like_search = "%$search%";
    array_push($params, $like_search, $like_search, $like_search, $like_search);
    $types .= "ssss";
}

$where_sql = implode(" AND ", $where_clauses);

// Count Filtered Total
// nosemgrep: php.lang.security.injection.tainted-sql-string -- $where_sql built from $where_clauses array (all use '?' placeholders); validated at line 63+
$count_filter_stmt = $conn->prepare("SELECT COUNT(*) as c FROM users u LEFT JOIN departments d ON u.department_id = d.id WHERE $where_sql");
$count_filter_stmt->bind_param($types, ...$params);
$count_filter_stmt->execute();
$totalRecords = $count_filter_stmt->get_result()->fetch_assoc()['c'] ?? 0;
$count_filter_stmt->close();

$totalPages = ceil($totalRecords / $limit);

// Fetch Staff Records (Refactored for Performance - Point 12)
$staff_sql = "SELECT u.id, u.name, u.email, u.phone, u.role, u.designation, u.employment_type, u.created_at, u.blocked, u.profile_photo, d.name as department_name, GROUP_CONCAT(DISTINCT t.name SEPARATOR ', ') as technology_names FROM users u LEFT JOIN departments d ON u.department_id = d.id LEFT JOIN user_technologies ut ON u.id = ut.user_id LEFT JOIN technologies t ON ut.technology_id = t.id WHERE $where_sql GROUP BY u.id ORDER BY $sort_by $sort_order LIMIT ? OFFSET ?"; // nosemgrep
$types_staff = $types . "ii";
$params_staff = array_merge($params, [$limit, $offset]);

$staff_stmt = $conn->prepare($staff_sql); // nosemgrep
$staff_stmt->bind_param($types_staff, ...$params_staff);
$staff_stmt->execute();
$staff_res = $staff_stmt->get_result();
$staff_stmt->close();

// Environment Check
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

// Centralized Module List (Point 17)
$full_modules_list = [
    'students' => 'Students',
    'attendance' => 'Attendance (Includes Scanning)',
    'edit_past_attendance' => 'Edit Past Attendance (Action)',
    'performance' => 'Performance',
    'homework' => 'Homework',
    'online_classes' => 'Online Classes', 
    'quizzes' => 'Quizzes',
    'registration_form' => 'Registration Form',
    'registration_records' => 'Registration Records',
    'admit_card_builder' => 'Admit Card Builder',
    'id_card_builder' => 'Student ID Cards',
    'library' => 'Library Management',
    'finance' => 'Fee Structures & Expenses',
    'fee_invoices' => 'Fee Invoices',
    'departments' => 'Departments',
    'manage_classes' => 'Manage Classes',
    'subjects' => 'Subjects',
    'timetable' => 'Timetable',
    'announcements' => 'Announcements & SMS Logs',
    'institution_profile' => 'Institution Profile',
    'staff_management' => 'Staff Management',
    'module_management' => 'Module Configuration',
    'audit_logs' => 'Audit Logs',
    'sms_monitoring' => 'SMS Monitoring Console'
];

// -------------------------------------------------------------------------
// 2. CONSOLIDATED ROLES (Point 13 Fix)
// -------------------------------------------------------------------------
$base_defaults = [
    'admin' => 'Administrator',
    'staff' => 'General Staff',
    'teacher' => 'Teacher / Faculty',
    'hod' => 'Head of Department (HOD)',
    'coordinator' => 'Coordinator',
    'accountant' => 'Accountant',
    'operator' => 'Operator',
    'other' => 'Other / External'
];

// Fetch Departments and Technologies for Dropdowns (Refactored to single JOIN - Point 16)
$departments_tree = [];
$tree_stmt = $conn->prepare("
    SELECT d.id as dept_id, d.name as dept_name, t.id as tech_id, t.name as tech_name
    FROM departments d
    LEFT JOIN technologies t ON d.id = t.dept_id
    WHERE d.institution_id = ?
    ORDER BY d.name ASC, t.name ASC
");
$tree_stmt->bind_param("i", $institution_id);
$tree_stmt->execute();
$tree_res = $tree_stmt->get_result();

$current_dept = null;
while($row = $tree_res->fetch_assoc()) {
    if (!$current_dept || $current_dept['id'] !== $row['dept_id']) {
        if ($current_dept) $departments_tree[] = $current_dept;
        $current_dept = ['id' => $row['dept_id'], 'name' => $row['dept_name'], 'technologies' => []];
    }
    if ($row['tech_id']) {
        $current_dept['technologies'][] = ['id' => $row['tech_id'], 'name' => $row['tech_name']];
    }
}
if ($current_dept) $departments_tree[] = $current_dept;
$tree_stmt->close();

$role_stmt = $conn->prepare("SELECT role_slug, role_name FROM roles WHERE institution_id = ?");
$role_stmt->bind_param("i", $institution_id);
$role_stmt->execute();
$inst_roles_res = $role_stmt->get_result();
$dynamic_roles = $base_defaults; // Start with defaults
if ($inst_roles_res && $inst_roles_res->num_rows > 0) {
    while($r = $inst_roles_res->fetch_assoc()) {
        $dynamic_roles[strtolower($r['role_slug'])] = $r['role_name'];
    }
}
$role_stmt->close();

// Helper for sorting UI (XSS SAFE)
function getSortAttrs($col) {
    global $page, $roleFilter, $deptFilter, $search, $sort_by, $sort_order;
    $newOrder = ($sort_by == $col && $sort_order == 'ASC') ? 'DESC' : 'ASC';

    return sprintf(
        'data-staff-action="sort" data-page="%d" data-role="%s" data-dept="%s" data-search="%s" data-sort="%s" data-order="%s"',
        (int)$page,
        htmlspecialchars((string)$roleFilter, ENT_QUOTES, 'UTF-8'),
        htmlspecialchars((string)$deptFilter, ENT_QUOTES, 'UTF-8'),
        htmlspecialchars((string)$search, ENT_QUOTES, 'UTF-8'),
        htmlspecialchars((string)$col, ENT_QUOTES, 'UTF-8'),
        htmlspecialchars((string)$newOrder, ENT_QUOTES, 'UTF-8')
    );
}
function getSortIcon($col) {
    global $sort_by, $sort_order;
    if ($sort_by != $col) return '<i class="fas fa-sort text-slate-300 ms-1 staff-sort-icon"></i>';
    return $sort_order == 'ASC' ? '<i class="fas fa-sort-up text-primary ms-1"></i>' : '<i class="fas fa-sort-down text-primary ms-1"></i>';
}
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Management — Student Management</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../../css/student_owner_portal.css?v=<?php echo (defined('SA_BUILD') ? SA_BUILD : filemtime('../../css/student_owner_portal.css')); ?>">
<?php endif; ?>
<style nonce="<?= CSP_NONCE ?>">
/* Hyper-Professional Clean Dashboard - Mirroring Online Classes */
/* Combined fonts in head for performance */

/* Smooth transitions and unified background */
.main-wrapper-refined {
    background-color: #F4F6FA;
    min-height: calc(100vh - 80px);
    padding-bottom: 100px;
}

.head-header { font-weight: 700; letter-spacing: -0.025em; color: #111827; }
.staff-header-icon { font-size: 1.4rem; }
.staff-page-title { font-size: 1.8rem; letter-spacing: -0.02em; }
.staff-page-subtitle { color: #4482F6; font-size: 0.95rem; font-weight: 500; }
.staff-role-filter { min-width: 140px; }
.staff-dept-filter { min-width: 160px; }
.staff-search-input { width: 240px; }
.staff-empty-icon { font-size: 4rem; opacity: 0.3; }
.staff-sortable { cursor: pointer; }
.staff-sort-icon { font-size: 0.7rem; }
.staff-row { border-bottom: 1px solid #f8fafc !important; }
.staff-photo-wrapper { width: 42px; height: 42px; }
.staff-photo-img,
.staff-photo-preview-img { width: 100%; height: 100%; object-fit: cover; }
.staff-initials { width: 100%; height: 100%; font-weight: 700; display: flex; align-items: center; justify-content: center; font-size: 1rem; }
.staff-initials-bg-0 { background: #EEF2FF; color: #4F46E5; }
.staff-initials-bg-1 { background: #FEF2F2; color: #EF4444; }
.staff-initials-bg-2 { background: #ECFDF5; color: #10B981; }
.staff-initials-bg-3 { background: #FFFBEB; color: #F59E0B; }
.staff-cell-min { min-width: 0; }
.staff-name { font-size: 0.95rem; }
.staff-role-institution-admin { background: #FDF4FF; color: #A21CAF; }
.staff-role-admin { background: #E0F2FE; color: #0369A1; }
.staff-role-teacher { background: #ECFDF5; color: #059669; }
.staff-role-accountant { background: #FFFBEB; color: #D97706; }
.staff-role-operator { background: #F4F4F5; color: #52525B; }
.staff-role-staff { background: #F0F9FF; color: #0369A1; }
.staff-role-hod { background: #F5F3FF; color: #7C3AED; }
.staff-role-coordinator { background: #EFF6FF; color: #2563EB; }
.staff-role-default { background: #F1F5F9; color: #475569; }
.staff-role-badge { border: 1px solid rgba(0,0,0,0.05); min-width: 60px; text-align: center; }
.staff-department { font-size: 0.85rem; }
.staff-tech-badge { font-size: 0.7rem; }
.staff-designation { font-size: 0.65rem; letter-spacing: 0.5px; }
.staff-employment { font-size: 0.75rem; }
.staff-phone-icon { font-size: 0.8rem; }
.staff-dropdown { border-radius: 16px; min-width: 200px; font-size: 0.875rem; }
.staff-page-link-active { background-color: #0056b3 !important; }
.modal-card { border-radius: 16px; overflow: hidden; }
.modal-card-soft { border-radius: 24px; }
.staff-avatar-upload { width: 100px; height: 100px; cursor: pointer; }
.staff-avatar-preview { width: 100%; height: 100%; background: #f8fafc; }
.staff-clickable { cursor: pointer; }
.staff-access-btn { font-size: 0.7rem; white-space: nowrap; }
.staff-access-tip { font-size: 0.75rem; }
.staff-email-title { letter-spacing: 1px; }
.staff-photo-placeholder-icon { color: #cbd5e1; }

/* Custom Table Card */
/* Ensure dropdowns aren't cut off by table boundaries */
.custom-table-card { 
    background: #ffffff; 
    border-radius: 12px; 
    border: 1px solid #e5e7eb; 
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03); 
    overflow: visible !important; 
}

/* Table overrides */
.table { margin-bottom: 0; width: 100%; border-collapse: collapse; display: table !important; }
.table thead { display: table-header-group; }
.table tbody { display: table-row-group; }
.table tr { display: table-row; }
.table td, .table th { display: table-cell; }

.table thead th { 
    background-color: #f9fafb !important; 
    color: #6b7280; 
    font-size: 0.75rem; 
    font-weight: 600; 
    text-transform: uppercase; 
    letter-spacing: 0.05em; 
    padding: 14px 24px; 
    border-bottom: 1px solid #e5e7eb !important; 
    border-top: none; 
    white-space: nowrap; 
}

.table tbody td { 
    padding: 16px 24px; 
    color: #111827; 
    font-size: 0.875rem; 
    border-bottom: 1px solid #f3f4f6; 
    vertical-align: middle; 
}

.table-responsive { 
    overflow: visible !important; 
    z-index: 10;
}

/* Ensure the table itself keeps normal layout */
#staffTable { 
    width: 100%;
}

.dropdown-menu {
    z-index: 9999 !important;
}

.action-btn { 
    width: 36px !important; 
    height: 36px !important; 
    padding: 0 !important; 
    display: flex !important; 
    align-items: center !important; 
    justify-content: center !important; 
    background: #fff !important; 
    border: 1px solid #e5e7eb !important; 
    color: #6b7280 !important;
    transition: all 0.2s;
}
.action-btn:hover, .action-btn:focus, .action-btn[aria-expanded="true"] { 
    background: #f9fafb !important; 
    color: #111827 !important; 
}

.table-hover tbody tr { transition: background-color 0.15s ease-in-out; }
.table-hover tbody tr:hover td { background-color: #f9fafb !important; }

/* Role Badges - Professional Palette (No Purple) */
.badge-role { 
    padding: 4px 12px; 
    border-radius: 50px; 
    font-size: 0.7rem; 
    font-weight: 700; 
    text-transform: uppercase; 
    display: inline-block;
    border: 1px solid rgba(0,0,0,0.03);
}

.icon-indicator {
    width: 48px;
    height: 48px;
    background: #E0F2FE;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
}
.header-right-side {
    display: flex;
    align-items: center;
    gap: 10px;
}
.header-filters {
    display: flex;
    gap: 10px;
}

.staff-avatar-circle { 
    width: 44px; 
    height: 44px; 
    border-radius: 50%; 
    overflow: hidden; 
    background: #f1f5f9; 
    border: 2px solid #fff; 
    box-shadow: 0 0 0 1px #e2e8f0; 
    flex-shrink: 0; 
}

.staff-avatar-circle img { width: 100%; height: 100%; object-fit: cover; }

/* Filters & Search */
.pro-filter-select, .form-control {
    background: #fff !important; 
    padding: 10px 20px; 
    border-radius: 50px !important; 
    font-size: 0.875rem; 
    color: #1a1d2e; 
    font-weight: 500;
    box-shadow: 0 2px 4px rgba(37, 99, 235, 0.05);
    transition: all 0.2s ease;
    border: 1px solid #d1d5db !important;
}

.pro-search-box { position: relative; }
.pro-search-box input {
    background: #fff !important; 
    padding: 10px 20px 10px 42px !important; 
    border-radius: 50px !important; 
    font-size: 0.875rem; 
    color: #1a1d2e; 
    font-weight: 500;
    box-shadow: 0 2px 4px rgba(37, 99, 235, 0.05);
    transition: all 0.2s ease;
    border: 1px solid #d1d5db !important;
}
.pro-search-icon { position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: #64748b; z-index: 10; pointer-events: none; font-size: 0.88rem; }

.floating-add-btn { 
    position: fixed; 
    bottom: 30px; 
    right: 30px; 
    width: 56px; 
    height: 56px; 
    border-radius: 18px; 
    background: #2563eb; 
    color: #fff; 
    display: flex; 
    align-items: center; 
    justify-content: center; 
    box-shadow: 0 10px 25px rgba(37, 99, 235, 0.4); 
    border: none; 
    cursor: pointer; 
    transition: all 0.3s; 
    z-index: 1000; 
    font-size: 1.5rem; 
}
.floating-add-btn:hover { transform: scale(1.1) rotate(90deg); background: #1d4ed8; }

@media (max-width: 991px) {
    .table-responsive { overflow-x: auto !important; -webkit-overflow-scrolling: touch; border-radius: 12px; }
    .table { min-width: 700px !important; display: table !important; }
}
</style>
<div class="container-fluid px-4 py-4 main-wrapper-refined">

    <!-- Refined Header matching screenshot -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-5 gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="icon-indicator">
                <i class="fas fa-users-cog text-primary staff-header-icon"></i>
            </div>
            <div>
                <h1 class="head-header mb-1 staff-page-title">Staff Management</h1>
                <p class="mb-0 staff-page-subtitle">Control administrative access and manage team profiles</p>
            </div>
        </div>
        <div class="header-right-side">
            <select id="roleFilter" class="pro-filter-select shadow-none staff-role-filter">
                <option value="">All Roles</option>
                <?php foreach($dynamic_roles as $slug => $name): ?>
                    <option value="<?= htmlspecialchars($slug) ?>" <?= $roleFilter == $slug ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="deptFilter" class="pro-filter-select shadow-none staff-dept-filter">
                <option value="">All Departments</option>
                <?php foreach($departments_tree as $d): ?>
                    <option value="<?= $d['id'] ?>" <?= $deptFilter == $d['id'] ? 'selected' : '' ?>><?= htmlspecialchars($d['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="pro-search-box shadow-none">
                <i class="fas fa-search pro-search-icon"></i>
                <input type="text" id="staffSearchInput" class="form-control pro-search-input shadow-none staff-search-input" placeholder="Search team...">
            </div>
        </div>
    </div>

    <!-- Main Table Card mimicking online_classes.php -->
    <div class="custom-table-card mt-4">
        <?php if ($totalRecords == 0): ?>
            <div class="p-5 text-center text-muted">
                <div class="mb-3 text-slate-200"><i class="ti ti-users fs-10 staff-empty-icon"></i></div>
                <h5 class="fw-bold text-slate-800">No Staff Members Found</h5>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0" id="staffTable">
                    <thead>
                        <tr>
                            <th class="ps-4 staff-sortable" <?= getSortAttrs('u.name') ?>>Staff Member <?= getSortIcon('u.name') ?></th>
                            <th class="staff-sortable" <?= getSortAttrs('u.role') ?>>Role & Access <?= getSortIcon('u.role') ?></th>
                            <th class="staff-sortable" <?= getSortAttrs('d.name') ?>>Department <?= getSortIcon('d.name') ?></th>
                            <th>Technologies</th>
                            <th class="staff-sortable" <?= getSortAttrs('u.designation') ?>>Designation <?= getSortIcon('u.designation') ?></th>
                            <th>Contact</th>
                            <th class="text-end pe-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="border-0">
                        <?php while ($staff = $staff_res->fetch_assoc()): ?>
                            <tr class="staff-row">
                                <td class="ps-4 py-4">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="staff-avatar-circle shadow-sm">
                                            <div class="staff-photo-wrapper bg-slate-50 border rounded-circle d-flex align-items-center justify-content-center overflow-hidden">
                                                <?php 
                                                    $foundPhoto = false;
                                                    $photoSrc = "";

                                                    // 1. Check DB Photo
                                                    if (!empty($staff['profile_photo']) && $staff['profile_photo'] !== 'Staff') {
                                                        $photoSrc = "api/view_attachment.php?file=" . htmlspecialchars(urlencode($staff['profile_photo']));
                                                        $foundPhoto = true;
                                                    } 
                                                    
                                                    // 2. Fallback to Avatar folder (Self-uploaded) - Optimized (Point 16)
                                                    if (!$foundPhoto && !empty($staff['email'])) {
                                                        $email_hash = md5($staff['email']);
                                                        $avatar_dir_abs = __DIR__ . '/../../uploads/avatars/';
                                                        
                                                        $exts = ['jpg', 'jpeg', 'png', 'webp'];
                                                        foreach ($exts as $ext) {
                                                            $local_file = $avatar_dir_abs . $email_hash . '.' . $ext;
                                                            if (file_exists($local_file)) { // nosemgrep
                                                                // Use filemtime for caching instead of time() (Point 15)
                                                                $v = filemtime($local_file); // nosemgrep
                                                                $photoSrc = "api/view_avatar.php?user_id=" . (int)$staff['id'] . "&v=" . rawurlencode((string)$v);
                                                                $foundPhoto = true;
                                                                break;
                                                            }
                                                        }
                                                    }

                                                    if($foundPhoto): 
                                                ?>
                                                    <img src="<?= $photoSrc ?>" alt="Photo" class="staff-photo-img">
                                                <?php else: ?>
                                                <?php 
                                                    $initials = strtoupper(substr($staff['name'] ?? 'U', 0, 1));
                                                    $colors = ['#EEF2FF', '#FEF2F2', '#ECFDF5', '#FFFBEB'];
                                                    $text_colors = ['#4F46E5', '#EF4444', '#10B981', '#F59E0B'];
                                                    $bgIdx = ((int)$staff['id'] % count($colors));
                                                ?>
                                                <div class="staff-initials staff-initials-bg-<?= (int)$bgIdx ?>">
                                                    <?= htmlspecialchars($initials) ?>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="staff-cell-min">
                                            <div class="fw-bold text-slate-900 text-truncate staff-name"><?= htmlspecialchars($staff['name']) ?></div>
                                            <div class="text-slate-400 small text-truncate"><?= htmlspecialchars($staff['email']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php 
                                        $roleMap = [
                                            'institution_admin' => ['bg' => '#FDF4FF', 'text' => '#A21CAF', 'label' => 'Superadmin'],
                                            'admin' => ['bg' => '#E0F2FE', 'text' => '#0369A1', 'label' => 'Admin'],
                                            'teacher' => ['bg' => '#ECFDF5', 'text' => '#059669', 'label' => 'Teacher'],
                                            'accountant' => ['bg' => '#FFFBEB', 'text' => '#D97706', 'label' => 'Accountant'],
                                            'operator' => ['bg' => '#F4F4F5', 'text' => '#52525B', 'label' => 'Operator'],
                                            'staff' => ['bg' => '#F0F9FF', 'text' => '#0369A1', 'label' => 'Staff'],
                                            'hod' => ['bg' => '#F5F3FF', 'text' => '#7C3AED', 'label' => 'HOD'],
                                            'coordinator' => ['bg' => '#EFF6FF', 'text' => '#2563EB', 'label' => 'Coordinator']
                                        ];
                                        
                                        $r_slug = strtolower(trim($staff['role'] ?? ''));
                                        if (!empty($r_slug) && isset($roleMap[$r_slug])) {
                                            $style = $roleMap[$r_slug];
                                            $roleClass = 'staff-role-' . str_replace('_', '-', $r_slug);
                                        } else {
                                            $style = [
                                                'bg' => '#F1F5F9', 
                                                'text' => '#475569', 
                                                'label' => !empty($r_slug) ? ucfirst(str_replace('_', ' ', $r_slug)) : 'No Role'
                                            ];
                                            $roleClass = 'staff-role-default';
                                        }
                                    ?>
                                    <span class="badge-role staff-role-badge <?= htmlspecialchars($roleClass) ?>">
                                        <?= htmlspecialchars($style['label']) ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="fw-600 text-slate-700 staff-department"><?= htmlspecialchars($staff['department_name'] ?? 'General') ?></div>
                                </td>
                                <td>
                                    <?php 
                                        if (empty($staff['technology_names'])) {
                                            echo '<span class="text-slate-400 small">None</span>';
                                        } else {
                                            $techs = explode(', ', $staff['technology_names']);
                                            foreach ($techs as $t_name) {
                                                echo '<span class="badge bg-light text-primary border me-1 mb-1 staff-tech-badge">' . htmlspecialchars($t_name) . '</span>';
                                            }
                                        }
                                    ?>
                                </td>
                                <td>
                                    <div class="small fw-700 text-slate-600 text-uppercase staff-designation"><?= htmlspecialchars($staff['designation'] ?? 'Staff') ?></div>
                                    <div class="text-slate-400 staff-employment"><?= htmlspecialchars($staff['employment_type'] ?? 'Active') ?></div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="p-1.5 bg-light rounded-circle"><i class="ti ti-phone text-slate-400 staff-phone-icon"></i></div>
                                        <span class="small fw-500 text-slate-600"><?= htmlspecialchars($staff['phone'] ?? '---') ?></span>
                                    </div>
                                </td>
                                <td class="text-end pe-4">
                                    <div class="dropdown">
                                        <button class="btn btn-light btn-sm rounded-circle shadow-none action-btn" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" aria-expanded="false">
                                            <i class="fas fa-ellipsis-v"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg p-2 staff-dropdown">
                                            <li><a class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" href="#" data-staff-action="load-profile" data-id="<?= (int)$staff['id'] ?>"><i class="ti ti-user-circle text-primary fs-5"></i>View HR Dossier</a></li>
                                            <li><a class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" href="#" data-staff-action="edit-staff" data-id="<?= (int)$staff['id'] ?>"><i class="ti ti-edit text-primary fs-5"></i>Edit Profile</a></li>
                                            <li><a class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" href="#" data-staff-action="manage-access" data-id="<?= (int)$staff['id'] ?>"><i class="ti ti-shield-lock text-primary fs-5"></i>Module Permissions</a></li>
                                            <li><hr class="dropdown-divider opacity-50"></li>
                                            <li><a class="dropdown-item py-2 rounded-3 d-flex align-items-center gap-2" href="#" data-staff-action="reset-password" data-id="<?= (int)$staff['id'] ?>"><i class="ti ti-key text-warning fs-5"></i>Reset Password</a></li>
                                            <li><hr class="dropdown-divider opacity-50"></li>
                                            <li><a class="dropdown-item text-danger d-flex align-items-center px-3 py-2" href="#" data-staff-action="delete-staff" data-id="<?= (int)$staff['id'] ?>" data-name="<?= htmlspecialchars((string)$staff['name'], ENT_QUOTES, 'UTF-8') ?>"><i class="ti ti-trash me-2"></i>Remove Access</a></li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <!-- Modern Pagination -->
            <?php if($totalPages > 1): ?>
                <div class="px-4 py-3 border-top bg-light d-flex justify-content-between align-items-center">
                    <div class="text-muted small">Showing <b><?= $offset+1 ?></b> to <b><?= min($offset + $limit, $totalRecords) ?></b> of <b><?= $totalRecords ?></b> entries</div>
                    <nav>
                        <ul class="pagination pagination-sm m-0 border-0">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark" href="#" <?= $page > 1 ? 'data-staff-action="load-page" data-page="'.($page - 1).'"' : '' ?>><i class="fas fa-chevron-left small"></i></a>
                            </li>
                            <?php for($i=max(1, $page-2); $i<=min($totalPages, $page+2); $i++): ?>
                                <li class="page-item <?= $page == $i ? 'active' : '' ?>">
                                    <a class="page-link rounded-2 border-0 shadow-none <?= $page == $i ? 'text-white staff-page-link-active' : 'bg-white text-dark' ?>" href="#" data-staff-action="load-page" data-page="<?= $i ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                <a class="page-link rounded-2 border-0 shadow-none bg-white text-dark" href="#" <?= $page < $totalPages ? 'data-staff-action="load-page" data-page="'.($page + 1).'"' : '' ?>><i class="fas fa-chevron-right small"></i></a>
                            </li>
                        </ul>
                    </nav>
</div>
<?php endif; ?>
<?php endif; ?>
</div>

<!-- Select2 styles moved to global index.php -->
<style nonce="<?= CSP_NONCE ?>">
    /* Professional Select2 Styling */
    .select2-container--default .select2-selection--multiple {
        border: 1px solid #dee2e6 !important;
        border-radius: 8px !important;
        min-height: 40px !important;
        padding: 2px 6px !important;
        transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out !important;
    }
    .select2-container--default.select2-container--focus .select2-selection--multiple {
        border-color: #86b7fe !important;
        box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25) !important;
    }
    .select2-selection__choice {
        background-color: #f8f9fa !important;
        border: 1px solid #dee2e6 !important;
        border-radius: 4px !important;
        padding: 2px 10px 2px 30px !important; /* Extra padding for the zone */
        margin-top: 4px !important;
        margin-right: 6px !important;
        color: #495057 !important;
        font-size: 0.85rem !important;
        position: relative !important;
        overflow: hidden !important;
        display: inline-block !important;
    }
    .select2-selection__choice__remove {
        color: #dc3545 !important;
        font-weight: bold !important;
        position: absolute !important;
        left: 0 !important;
        top: 0 !important;
        bottom: 0 !important;
        width: 24px !important;
        background-color: rgba(0, 0, 0, 0.05) !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        border-right: 1px solid #dee2e6 !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    .select2-selection__choice__remove:hover {
        color: #a71d2a !important;
        background: none !important;
    }
    .select2-container--default .select2-search--inline .select2-search__field {
        margin-top: 6px !important;
        font-family: inherit !important;
    }
    .select2-dropdown {
        border: 1px solid #dee2e6 !important;
        box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15) !important;
        border-radius: 8px !important;
        z-index: 9999 !important;
    }
    .select2-results__option--highlighted[aria-selected] {
        background-color: #0d6efd !important;
    }
    .select2-results__group {
        font-weight: 700 !important;
        background-color: #f8f9fa !important;
        padding: 8px 12px !important;
        font-size: 0.8rem !important;
    }
</style>
<!-- Select2 script moved to top -->

    <!-- Floating Add Staff Button (FAB) -->
    <button class="floating-add-btn" data-bs-toggle="modal" data-bs-target="#addStaffModal">
        <i class="ti ti-plus"></i>
    </button>
</div>

<!-- Add Staff Modal -->
<div class="modal fade" id="addStaffModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form id="addStaffForm" data-staff-submit="add-staff" class="modal-content modal-card shadow-lg border-0">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <div class="modal-header-clean bg-white p-4 d-flex justify-content-between align-items-center flex-shrink-0">
                <h5 class="fw-bold mb-0 text-slate-800"><i class="ti ti-user-plus me-2 text-primary"></i>Add Staff Member</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body-clean modal-body p-4 pt-2">
                <label class="avatar-upload-container staff-avatar-upload mb-4 mx-auto d-block" for="add_staff_photo_input">
                    <div class="avatar-upload-preview staff-avatar-preview border rounded-circle d-flex align-items-center justify-content-center overflow-hidden" id="add_staff_photo_preview">
                        <i class="ti ti-camera fs-6 text-slate-300"></i>
                    </div>
                    <input type="file" id="add_staff_photo_input" name="profile_photo" class="d-none" accept="image/*" data-staff-change="preview-avatar" data-preview="add_staff_photo_preview">
                </label>
                
                <div class="row g-3">
                    <div class="col-md-6"><label class="small fw-bold">Full Name *</label><input type="text" name="name" class="form-control rounded-3" placeholder="e.g. John Doe" required></div>
                    <div class="col-md-6"><label class="small fw-bold">Email Address *</label><input type="email" name="email" class="form-control rounded-3" placeholder="name@example.com" autocomplete="off" required></div>
                    <div class="col-md-6"><label class="small fw-bold">Password *</label><input type="password" name="password" class="form-control rounded-3" placeholder="Leave blank to auto-generate" minlength="8"></div>
                    <div class="col-md-6"><label class="small fw-bold">Phone Number *</label><input type="tel" name="phone" id="add_staff_phone" class="form-control rounded-3" required></div>
                    <div class="col-md-4">
                        <label class="small fw-bold">Account Role *</label>
                        <select name="role" id="add_role" class="form-select rounded-3" required>
                            <?php foreach($dynamic_roles as $slug => $name): 
                                if (in_array($slug, ['super_admin', 'institution_admin'])) continue;
                            ?>
                                <option value="<?= htmlspecialchars($slug) ?>" <?= $slug == 'teacher' ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4"><label class="small fw-bold">Designation</label><input type="text" name="designation" class="form-control rounded-3" placeholder="e.g. Senior Teacher"></div>
                    <div class="col-md-4"><label class="small fw-bold">Employment Type</label><select name="employment_type" class="form-select rounded-3"><option value="full_time">Full Time</option><option value="part_time">Part Time</option><option value="contract">Contract</option><option value="intern">Intern</option></select></div>
                    <div class="col-md-6"><label class="small fw-bold">Base Salary</label><input type="number" name="base_salary" class="form-control rounded-3" placeholder="e.g. 50000"></div>
                    <div class="col-md-6"><label class="small fw-bold">Joining Date</label><input type="date" name="joining_date" class="form-control rounded-3"></div>
                    <div class="col-md-6"><label class="small fw-bold">CNIC</label><input type="text" name="cnic" class="form-control rounded-3" placeholder="XXXXX-XXXXXXX-X"></div>
                    <div class="col-md-3"><label class="small fw-bold">Date of Birth</label><input type="date" name="dob" class="form-control rounded-3"></div>
                    <div class="col-md-3"><label class="small fw-bold">Gender</label><select name="gender" class="form-select rounded-3"><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option></select></div>
                    <div class="col-md-6"><label class="small fw-bold">Bank Account</label><input type="text" name="bank_account" class="form-control rounded-3" placeholder="Account No or IBAN"></div>
                    <div class="col-md-6">
                        <label class="small fw-bold">Primary Department *</label>
                        <select name="department_tech" id="add_department_tech" class="form-select rounded-3" required data-staff-change="filter-tech" data-target="add_tech_select">
                            <option value="">-- Select Department --</option>
                            <?php foreach($departments_tree as $d): ?>
                                <option value="<?= $d['id'] ?>|0"><?= htmlspecialchars($d['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="small fw-bold">Assigned Technologies</label>
                        <select name="technology_ids[]" id="add_tech_select" class="form-select rounded-3 tech-select2" multiple="multiple">
                            <?php foreach($departments_tree as $d): ?>
                                <optgroup label="<?= htmlspecialchars($d['name']) ?>" data-dept-id="<?= $d['id'] ?>">
                                    <?php foreach($d['technologies'] as $tech): ?>
                                        <option value="<?= $tech['id'] ?>"><?= htmlspecialchars($tech['name']) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6"><label class="small fw-bold">Emergency Contact</label><input type="text" name="emergency_contact" class="form-control rounded-3" placeholder="Name or Relation (Optional)"></div>
                    <div class="col-6"><label class="small fw-bold">Qualifications</label><input type="text" name="qualifications" class="form-control rounded-3" placeholder="e.g. MS Computer Science"></div>
                    <div class="col-6"><label class="small fw-bold">Subjects/Skills</label><input type="text" name="subjects" class="form-control rounded-3" placeholder="e.g. Physics, Math"></div>
                    <div class="col-md-12"><label class="small fw-bold">Address</label><textarea name="address" class="form-control rounded-3" placeholder="Full residential address" rows="2"></textarea></div>
                </div>
                <hr>
                <p class="text-muted small mb-3 fw-bold">Access Permissions</p>
                <div class="row g-2">
                    <?php foreach($full_modules_list as $key => $label): ?>
                    <div class="col-6">
                        <label class="p-3 bg-light rounded-3 border d-block w-100 staff-clickable" for="add_p_<?= $key ?>">
                            <div class="form-check m-0">
                                <input class="form-check-input access-perm staff-clickable" type="checkbox" name="permissions[]" value="<?= $key ?>" id="add_p_<?= $key ?>">
                                <span class="form-check-label small fw-bold ms-1 staff-clickable"><?= $label ?></span>
                            </div>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer bg-light p-4 pt-3 flex-shrink-0 d-flex justify-content-end gap-2 border-top-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Create Personnel Account</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Staff Modal -->
<div class="modal fade" id="editStaffModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form id="editStaffForm" data-staff-submit="edit-staff" class="modal-content modal-card shadow-lg border-0">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <div class="modal-header-clean bg-white p-4 d-flex justify-content-between align-items-center flex-shrink-0">
                <h5 class="fw-bold mb-0 text-slate-800"><i class="ti ti-edit me-2 text-primary"></i>Update Profile Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <input type="hidden" name="id" id="edit_staff_id">
            <div class="modal-body-clean modal-body p-4 pt-2">
                <label class="avatar-upload-container staff-avatar-upload mb-4 mx-auto d-block" for="edit_staff_photo_input">
                        <div class="avatar-upload-preview staff-avatar-preview border rounded-circle d-flex align-items-center justify-content-center overflow-hidden" id="edit_staff_photo_preview">
                            <i class="ti ti-camera fs-6 text-slate-300"></i>
                        </div>
                        <input type="file" id="edit_staff_photo_input" name="profile_photo" class="d-none" accept="image/*" data-staff-change="preview-avatar" data-preview="edit_staff_photo_preview">
                    </label>
                    
                    <div class="row g-3">
                        <div class="col-md-6"><label class="small fw-bold">Full Name *</label><input type="text" name="name" id="edit_name" class="form-control rounded-3" placeholder="e.g. John Doe" required></div>
                        <div class="col-md-6"><label class="small fw-bold">Email Address *</label><input type="email" name="email" id="edit_email" class="form-control rounded-3" placeholder="name@example.com" autocomplete="off" required></div>
                        <div class="col-md-4"><label class="small fw-bold">Phone Number *</label><input type="tel" name="phone" id="edit_staff_phone" class="form-control rounded-3" required></div>
                        <div class="col-md-4"><label class="small fw-bold">Account Role *</label><select name="role" id="edit_role" class="form-select rounded-3" required>
                            <option value="">-- Select Role --</option>
                            <?php foreach($dynamic_roles as $slug => $name): 
                                if (in_array($slug, ['super_admin', 'institution_admin'])) continue;
                            ?>
                                <option value="<?= htmlspecialchars($slug) ?>"><?= htmlspecialchars($name) ?></option>
                            <?php endforeach; ?>
                        </select></div>
                        <div class="col-md-4"><label class="small fw-bold">Designation</label><input type="text" name="designation" id="edit_designation" class="form-control rounded-3" placeholder="e.g. Senior Teacher"></div>
                        <div class="col-md-6"><label class="small fw-bold">Base Salary</label><input type="number" name="base_salary" id="edit_base_salary" class="form-control rounded-3" placeholder="e.g. 50000"></div>
                        <div class="col-md-6"><label class="small fw-bold">Joining Date</label><input type="date" name="joining_date" id="edit_joining_date" class="form-control rounded-3"></div>
                        <div class="col-md-6"><label class="small fw-bold">CNIC</label><input type="text" name="cnic" id="edit_cnic" class="form-control rounded-3" placeholder="XXXXX-XXXXXXX-X"></div>
                        <div class="col-md-6"><label class="small fw-bold">Employment Type</label><select name="employment_type" id="edit_employment_type" class="form-select rounded-3">
                            <option value="full_time">Full Time</option><option value="part_time">Part Time</option><option value="contract">Contract</option><option value="intern">Intern</option>
                        </select></div>
                        <div class="col-md-4"><label class="small fw-bold">Date of Birth</label><input type="date" name="dob" id="edit_dob" class="form-control rounded-3"></div>
                        <div class="col-md-4"><label class="small fw-bold">Gender</label><select name="gender" id="edit_gender" class="form-select rounded-3"><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option></select></div>
                        <div class="col-md-4"><label class="small fw-bold">Bank Account</label><input type="text" name="bank_account" id="edit_bank_account" class="form-control rounded-3" placeholder="Account No or IBAN"></div>
                        <div class="col-md-6">
                            <label class="small fw-bold">Primary Department *</label>
                            <select name="department_tech" id="edit_department_tech" class="form-select rounded-3" required data-staff-change="filter-tech" data-target="edit_tech_select">
                                <option value="">-- Select Department --</option>
                                <?php foreach($departments_tree as $d): ?>
                                    <option value="<?= $d['id'] ?>|0"><?= htmlspecialchars($d['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="small fw-bold">Assigned Technologies</label>
                            <select name="technology_ids[]" id="edit_tech_select" class="form-select rounded-3 tech-select2" multiple="multiple">
                                <?php foreach($departments_tree as $d): ?>
                                    <optgroup label="<?= htmlspecialchars($d['name']) ?>" data-dept-id="<?= $d['id'] ?>">
                                        <?php foreach($d['technologies'] as $tech): ?>
                                            <option value="<?= $tech['id'] ?>"><?= htmlspecialchars($tech['name']) ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6"><label class="small fw-bold">Emergency Contact</label><input type="text" name="emergency_contact" id="edit_emergency_contact" class="form-control rounded-3"></div>
                        <div class="col-6"><label class="small fw-bold">Qualifications</label><input type="text" name="qualifications" id="edit_qualifications" class="form-control rounded-3"></div>
                        <div class="col-6"><label class="small fw-bold">Subjects/Skills</label><input type="text" name="subjects" id="edit_subjects" class="form-control rounded-3"></div>
                        <div class="col-md-12"><label class="small fw-bold">Address</label><textarea name="address" id="edit_address" class="form-control rounded-3" placeholder="Full residential address" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer bg-light p-4 pt-0 border-top-0 d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Update Profile Details</button>
                </div>
        </form>
    </div>
</div>

<!-- Manage Access Modal -->
<div class="modal fade" id="manageAccessModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form id="manageAccessForm" data-staff-submit="manage-access" class="modal-content modal-card shadow-lg border-0">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <div class="modal-header-clean bg-white p-4 flex-shrink-0 d-flex justify-content-between align-items-center">
                <h5 class="fw-bold mb-0 text-slate-800"><i class="ti ti-shield-lock me-2 text-primary"></i>Module Authorization Control</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <input type="hidden" name="id" id="access_staff_id">
            <div class="modal-body-clean modal-body p-4 pt-2">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <p class="text-muted small mb-0">Check the modules this user is allowed to access and manage.</p>
                    <div class="d-flex gap-2">
                         <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 py-1 d-flex align-items-center staff-access-btn" data-staff-action="set-access" data-checked="0">
                            <i class="ti ti-square-minus me-1"></i>Uncheck All
                         </button>
                         <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3 py-1 d-flex align-items-center staff-access-btn" data-staff-action="set-access" data-checked="1">
                            <i class="ti ti-square-check me-1"></i>Select All
                         </button>
                    </div>
                </div>
                <div class="alert alert-info py-2 px-3 rounded-3 mb-4 d-flex align-items-center staff-access-tip">
                    <i class="ti ti-info-circle me-2 fs-5"></i>
                    <span><strong>Pro Tip:</strong> Uncheck all boxes to have this user automatically follow their <span class="fw-bold">Role defaults</span>.</span>
                </div>
                    <div class="row g-2">
                        <?php foreach($full_modules_list as $key => $label): ?>
                        <div class="col-6">
                            <label class="p-3 bg-light rounded-3 border d-block w-100 staff-clickable" for="acc_p_<?= $key ?>">
                                <div class="form-check m-0">
                                    <input class="form-check-input access-perm staff-clickable" type="checkbox" name="permissions[]" value="<?= $key ?>" id="acc_p_<?= $key ?>">
                                    <span class="form-check-label small fw-bold ms-1 staff-clickable"><?= $label ?></span>
                                </div>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="modal-footer bg-light p-4 pt-0 border-top-0 d-flex flex-row justify-content-end align-items-center gap-2">
                    <button type="button" class="btn btn-light rounded-pill px-4 w-auto" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold w-auto">Update Authorized Roles</button>
                </div>
        </form>
    </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPasswordModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card shadow-lg border-0">
            <div class="modal-header p-4 border-bottom-0"><h5 class="fw-bold mb-0">Reset Security Credentials</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <form id="resetPasswordForm" data-staff-submit="reset-password">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="id" id="reset_staff_id">
                <div class="modal-body p-4 pt-0">
                    <p class="text-muted small">Provide a custom password or leave blank to auto-generate a secure random one.</p>
                    <input type="password" name="new_password" id="reset_new_password" class="form-control rounded-3" placeholder="Custom Password (Optional)" minlength="8">
                </div>
                <div class="modal-footer p-4 pt-0 border-top-0"><button type="submit" class="btn btn-primary w-100 rounded-pill py-2 fw-bold">Reset Now</button></div>
            </form>
        </div>
    </div>
</div>

<!-- Success Password Display Modal -->
<div class="modal fade" id="passwordDisplayModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content modal-card modal-card-soft shadow-lg border-0">
            <div class="modal-body p-4 text-center">
                <div class="p-3 bg-success bg-opacity-10 rounded-circle d-inline-block mb-3"><i class="ti ti-circle-check fs-9 text-success"></i></div>
                <h4 class="fw-bold mb-1" id="pwdModalTitle">Operation Success</h4>
                <p class="text-muted small" id="pwdModalDesc">Credential updated successfully.</p>
                <div class="p-3 bg-light rounded-4 border my-4">
                    <div class="h3 fw-bold mb-0 text-success staff-email-title"><i class="ti ti-mail me-2"></i>Email Sent</div>
                    <div class="small text-muted mt-2">Credentials sent to staff email</div>
                </div>
                <button type="button" id="pwdModalCloseBtn" class="btn btn-dark w-100 rounded-pill py-2 fw-bold" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<script nonce="<?= CSP_NONCE ?>">
(() => {
    window.currentCsrfToken = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
    
    window.getCsrf = window.getCsrf || ((form) => form ? form.querySelector('input[name=csrf_token]').value : (window.currentCsrfToken || ''));
    var _modAdd, _modEdit;

    $(function() {
        let searchTimer;
        const triggerSearch = () => {
            if ($('.modal.show').length > 0) return;
            loadStaffList(1);
        };

        $('#staffSearchInput').on('keyup', function(e) {
            clearTimeout(searchTimer);
            if(e.key === 'Enter') {
                triggerSearch();
            } else {
                searchTimer = setTimeout(triggerSearch, 800);
            }
        });
        
        let filterTimer;
        const triggerFilterSearch = () => {
            clearTimeout(filterTimer);
            filterTimer = setTimeout(() => {
                if ($('.modal.show').length > 0) return;
                loadStaffList(1);
            }, 300);
        };

        $('#roleFilter, #deptFilter').on('change', triggerFilterSearch);
        
        $('#staffSearchInput').val(<?= json_encode($search) ?>);
    });

    function refreshStaffModule(url = 'settings/staff_management.php') {
        if (typeof loadModule === 'function') {
            loadModule(url, document.querySelector('.sidebar-link[data-module="settings/staff_management.php"]'));
        } else {
            location.href = 'index.php?module=' + encodeURIComponent(url);
        }
    }

    function loadStaffList(p = 1, r = '', d = '', s = '', sort = '', order = '') {
        if ($('.modal.show').length > 0) return;

        var role = r || $('#roleFilter').val() || '';
        var dept = d || $('#deptFilter').val() || '';
        var search = s || $('#staffSearchInput').val() || '';
        var curSort = sort || <?= json_encode($sort_by) ?>;
        var curOrder = order || <?= json_encode($sort_order) ?>;
        
        var url = 'settings/staff_management.php?page='+p+'&role='+encodeURIComponent(role)+'&dept='+encodeURIComponent(dept)+'&search='+encodeURIComponent(search)+'&sort='+encodeURIComponent(curSort)+'&order='+encodeURIComponent(curOrder);
        
        refreshStaffModule(url);
    }

    function resetFilters() {
        $('#roleFilter').val('');
        $('#deptFilter').val('');
        $('#staffSearchInput').val('');
        loadStaffList(1, '', '', '', 'u.created_at', 'DESC');
    }

    function previewAvatar(input, previewId) {
        if (input.files && input.files[0]) {
            var reader = new FileReader();
            reader.onload = function(e) {
                const preview = document.getElementById(previewId);
                const img = document.createElement('img');
                img.src = e.target.result;
                img.className = 'staff-photo-preview-img';
                preview.innerHTML = '';
                preview.appendChild(img);
            }
            reader.readAsDataURL(input.files[0]);
        }
    }

    function openAddStaffModal() {
        document.getElementById('add_staff_photo_preview').innerHTML = `<i class="ti ti-camera fs-6 text-slate-300"></i>`;
        document.getElementById('addStaffForm').reset();
        _modAdd = bootstrap.Modal.getOrCreateInstance(document.getElementById('addStaffModal'));
        _modAdd.show();
    }

    function submitAddStaff(e) {
        e.preventDefault();
        e.stopPropagation();
        var form = e.target;
        var formData = new FormData(form);
        formData.append('action', 'create_staff');
        formData.append('csrf_token', getCsrf(form));

        var btn = form.querySelector('[type=submit]');
        var orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving…';

        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                bootstrap.Modal.getInstance(document.getElementById('addStaffModal'))?.hide();
                if (typeof showToast === 'function') showToast("Staff member added successfully!", "success");
                
                const email = formData.get('email') || 'staff email';
                document.getElementById('pwdModalTitle').innerText = 'Account Created';
                document.getElementById('pwdModalDesc').innerText = 'Login credentials have been securely transmitted to ' + (data.email_sent ? email : 'staff email');
                var pwdModal = new bootstrap.Modal(document.getElementById('passwordDisplayModal'));
                document.getElementById('pwdModalCloseBtn').onclick = () => {
                    refreshStaffModule();
                };
                pwdModal.show();
            } else {
                if (typeof showToast === 'function') showToast(data.message || "Error adding staff member.", "danger");
                if (data.message && data.message.toLowerCase().includes('required fields')) {
                     var firstTab = document.querySelector('[data-bs-target="#add-details-tab"]');
                     if (firstTab) bootstrap.Tab.getOrCreateInstance(firstTab).show();
                }
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        })
        .catch(err => {
            console.error(err);
            btn.disabled = false;
            btn.innerHTML = orig;
        });
    }

    function openEditStaff(id) {
        var firstTab = document.querySelector('[data-bs-target="#edit-details-tab"]');
        if(firstTab) bootstrap.Tab.getOrCreateInstance(firstTab).show();
        var formData = new FormData();
        formData.append('action', 'get_staff');
        formData.append('id', id);
        formData.append('csrf_token', getCsrf());
        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                var staff = data.data;
                const setVal = (id, val) => { const el = document.getElementById(id); if(el) el.value = val || ''; };
                setVal('edit_staff_id', staff.id);
                setVal('edit_name', staff.name);
                setVal('edit_email', staff.email);
                if (typeof setEditStaffPhone === 'function') setEditStaffPhone(staff.phone || '');
                if (!staff.role) console.warn("Staff role is empty for ID: " + staff.id);
                setVal('edit_role', staff.role);
                setVal('edit_designation', staff.designation);
                setVal('edit_employment_type', staff.employment_type);
                setVal('edit_base_salary', staff.base_salary);
                setVal('edit_joining_date', staff.joining_date);
                setVal('edit_cnic', staff.cnic);
                setVal('edit_dob', staff.dob);
                setVal('edit_gender', staff.gender);
                setVal('edit_bank_account', staff.bank_account);
                setVal('edit_emergency_contact', staff.emergency_contact);
                setVal('edit_address', staff.address);
                setVal('edit_qualifications', staff.qualifications);
                setVal('edit_subjects', staff.subjects);

                const deptEl = document.getElementById('edit_department_tech');
                if (deptEl) {
                    deptEl.value = staff.department_id ? (staff.department_id + '|0') : '';
                }

                // Fix Audit Issue 4.2: Apply filter immediately to reflect staff's department
                filterTechOptions(deptEl, 'edit_tech_select');

                const techIds = Array.isArray(staff.technology_ids) ? staff.technology_ids.map(String) : [];
                $('#edit_tech_select').val(techIds).trigger('change');
                
                var preview = document.getElementById('edit_staff_photo_preview');
                preview.innerHTML = '';
                if (staff.profile_photo) {
                    const img = document.createElement('img');
                    img.src = `api/view_attachment.php?file=${encodeURIComponent(staff.profile_photo)}`;
                    img.className = 'staff-photo-preview-img';
                    preview.appendChild(img);
                } else {
                    const icon = document.createElement('i');
                    icon.className = 'fas fa-camera fa-2x text-slate-300 staff-photo-placeholder-icon';
                    preview.appendChild(icon);
                }
                
                _modEdit = bootstrap.Modal.getOrCreateInstance(document.getElementById('editStaffModal'));
                _modEdit.show();
                setTimeout(() => {
                    if (typeof window.initEditStaffPhone === 'function') window.initEditStaffPhone();
                }, 250);
            } else {
                if (typeof showToast === 'function') showToast(data.message, "danger");
            }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast("Network error. Please try again.", "danger");
        });
    }

    function openManageAccess(id) {
        var formData = new FormData();
        formData.append('action', 'get_staff');
        formData.append('id', id);
        formData.append('csrf_token', getCsrf());
        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                var staff = data.data;
                document.getElementById('access_staff_id').value = staff.id;
                document.querySelectorAll('.access-perm').forEach(cb => cb.checked = false);
                if(staff.permissions) {
                    staff.permissions.forEach(p => {
                        var el = document.getElementById('acc_p_' + p);
                        if(el) el.checked = true;
                    });
                }
                new bootstrap.Modal(document.getElementById('manageAccessModal')).show();
            } else {
                if (typeof showToast === 'function') showToast(data.message || "Error fetching access details.", "danger");
            }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast("Network error. Could not load access controls.", "danger");
        });
    }

    function submitManageAccess(e) {
        e.preventDefault();
        e.stopPropagation();
        var form = e.target;
        var formData = new FormData(form);
        formData.append('action', 'update_permissions');
        formData.append('csrf_token', getCsrf(form));
        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                bootstrap.Modal.getInstance(document.getElementById('manageAccessModal'))?.hide();
                if (typeof showToast === 'function') showToast("Access updated!", "success");
            } else {
                if (typeof showToast === 'function') showToast(data.message || "Error updating access.", "danger");
            }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast("Failed to save permissions. Check connection.", "danger");
        });
    }

    function submitEditStaff(e) {
        e.preventDefault();
        e.stopPropagation();
        var form = e.target;
        var formData = new FormData(form);
        formData.append('action', 'update_staff');
        formData.append('csrf_token', getCsrf(form));
        var btn = form.querySelector('[type=submit]');
        var orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving…';
        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const modalEl = document.getElementById('editStaffModal');
                if (modalEl) {
                    const modalInst = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                    modalInst.hide();
                }
                
                if (typeof showToast === 'function') showToast("Staff details updated!", "success");
                if (data.profile_photo_url) {
                    document.querySelectorAll('.sa-profile-photo, .profile-avatar-wrap img').forEach(img => {
                        img.src = data.profile_photo_url;
                    });
                }
                setTimeout(() => {
                    refreshStaffModule();
                }, 300);
            } else {
                if (typeof showToast === 'function') showToast(data.message || "Error updating staff.", "danger");
                if (data.message && data.message.toLowerCase().includes('required fields')) {
                     var firstTab = document.querySelector('[data-bs-target="#edit-details-tab"]');
                     if (firstTab) bootstrap.Tab.getOrCreateInstance(firstTab).show();
                }
            }
            // ALWAYS RESET BUTTON on complete
            btn.disabled = false;
            btn.innerHTML = orig;
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast("Connection error. Please try again.", "danger");
            btn.disabled = false;
            btn.innerHTML = orig;
        });
    }

    // Cleanup logic moved inside $(function()) block below

    function deleteStaff(id, name) {
        if (typeof smartConfirm === 'function') {
            smartConfirm('Remove Personnel?', 'Are you sure you want to remove ' + name + '? They will no longer be able to login.', () => {
                executeDeleteStaff(id);
            });
        } else {
            if (confirm('Are you sure you want to remove ' + name + '?')) {
                executeDeleteStaff(id);
            }
        }
    }

    function executeDeleteStaff(id) {
        var formData = new FormData();
        formData.append('action', 'delete_staff');
        formData.append('id', id);
        formData.append('csrf_token', getCsrf());
        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                if (typeof showToast === 'function') showToast("Staff access removed.", "success");
                setTimeout(() => {
                    refreshStaffModule();
                }, 300);
            } else {
                if (typeof showToast === 'function') showToast(data.message, "danger");
            }
        })
        .catch(err => {
            console.error(err);
            if (typeof showToast === 'function') showToast("Network error. Deletion aborted.", "danger");
        });
    }

    function resetStaffPassword(id) {
        document.getElementById('reset_staff_id').value = id;
        document.getElementById('reset_new_password').value = '';
        new bootstrap.Modal(document.getElementById('resetPasswordModal')).show();
    }

    function submitResetPassword(e) {
        e.preventDefault();
        e.stopPropagation(); // Prevent global index.php handler from catching this
        var form = e.target;
        var formData = new FormData(form);
        formData.append('action', 'reset_password');
        formData.append('csrf_token', getCsrf(form));
        
        var btn = form.querySelector('[type=submit]');
        var orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Resetting…';

        fetch('settings/save_staff.php', { method: 'POST', body: formData, headers: {'X-Requested-With': 'XMLHttpRequest'} })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                bootstrap.Modal.getInstance(document.getElementById('resetPasswordModal'))?.hide();
                btn.disabled = false;
                btn.innerHTML = orig;
                form.reset(); // Clear the custom password field
                
                if (typeof showToast === 'function') showToast("Password reset successfully.", "success");
                document.getElementById('pwdModalTitle').innerText = 'Password Reset';
                document.getElementById('pwdModalDesc').innerText = 'Success! A new secure password has been generated and emailed to the staff member.';
                new bootstrap.Modal(document.getElementById('passwordDisplayModal')).show();
            } else {
                if (typeof showToast === 'function') showToast(data.message || "Error resetting password.", "danger");
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        })
        .catch(err => {
            console.error(err);
            btn.disabled = false;
            btn.innerHTML = orig;
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // MODULAR INITIALIZATION (Audit Issue 4.1 - AJAX/SPA Compatibility)
    // ─────────────────────────────────────────────────────────────────────────
    function initStaffManagement() {
        _modAdd = null;
        _modEdit = null;

        var phoneConfig = {
            separateDialCode: true,
            initialCountry: "pk",
            preferredCountries: ["pk", "us", "ae", "gb"],
            utilsScript: "https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/js/utils.js",
        };

        if (typeof $.fn.select2 === 'function') {
            $('.tech-select2').each(function() {
                const $el = $(this);
                if ($el.hasClass('select2-hidden-accessible')) $el.select2('destroy');
                const modalId = $el.closest('.modal').attr('id');
                const config = { placeholder: 'Select Technologies', allowClear: true, width: '100%' };
                if (modalId) config.dropdownParent = $('#' + modalId);
                $el.select2(config);
            });
        }

        // ── initPhone: retry until intlTelInput is available in scope ──────────
        // Previously this called window.intlTelInput once, got undefined, returned
        // null, and left the field as a raw <input>. Now it retries for ~3s.
        window.initPhone = function(id, retryCount) {
            retryCount = retryCount || 0;
            var el = document.getElementById(id);
            if (!el) return null;

            if (typeof window.intlTelInput !== 'function') {
                if (retryCount < 30) {
                    setTimeout(() => window.initPhone(id, retryCount + 1), 100);
                } else {
                    console.error('[StaffMgr] intl-tel-input library not loaded after 3s. Ensure it is included in index.php.');
                }
                return null;
            }

            // Destroy any existing instance before re-attaching
            var existing = window.intlTelInputGlobals?.getInstance(el);
            if (existing) existing.destroy();

            var iti = window.intlTelInput(el, phoneConfig);
            el.classList.add('iti-input-active');
            if (id === 'edit_staff_phone' && window._pendingEditPhone !== undefined) {
                iti.setNumber(window._pendingEditPhone || '');
            }

            var validate = () => {
                var val = el.value.trim();
                if (val.length > 0) {
                    if (iti.isValidNumber()) { el.classList.add('is-valid'); el.classList.remove('is-invalid'); }
                    else { el.classList.add('is-invalid'); el.classList.remove('is-valid'); }
                } else { el.classList.remove('is-valid', 'is-invalid'); }
            };
            el.addEventListener('keyup', validate);
            el.addEventListener('change', validate);
            el.addEventListener('countrychange', validate);
            el.addEventListener('blur', () => { if (iti.isValidNumber()) el.value = iti.getNumber(); });
            return iti;
        };

        // ── Phone init deferred to modal shown ─────────────────────────────────
        // Previously: window.initPhone() was called immediately on page/AJAX load.
        // The modal doesn't exist in layout at that moment, or intlTelInput isn't
        // ready. Now we wait for Bootstrap's 'shown.bs.modal' — the earliest
        // moment the DOM is visible AND the CSS transition is complete.
        var addPhoneIti = null;

        $('#addStaffModal').off('shown.bs.modal.staff').on('shown.bs.modal.staff', function () {
            // Only init once per modal open; re-init if the instance was destroyed
            if (!addPhoneIti || !window.intlTelInputGlobals?.getInstance(document.getElementById('add_staff_phone'))) {
                addPhoneIti = window.initPhone('add_staff_phone');
            }
        });

        window.initEditStaffPhone = function() {
            // Phone: init or re-init on each open so the number set in openEditStaff resolves
            window.editPhoneIti = window.initPhone('edit_staff_phone');
            if (window._pendingEditPhone !== undefined) {
                // openEditStaff() stashed the number here before modal was visible
                if (window.editPhoneIti) window.editPhoneIti.setNumber(window._pendingEditPhone);
                window._pendingEditPhone = undefined;
            }
        };

        $('#editStaffModal').off('shown.bs.modal.staff').on('shown.bs.modal.staff', function () {
            window.initEditStaffPhone();
        });

        // Submit guard uses addPhoneIti from the closure above
        document.getElementById('addStaffForm').addEventListener('submit', function(e) {
            if (addPhoneIti && document.getElementById('add_staff_phone').value.trim() !== "" && !addPhoneIti.isValidNumber()) {
                if (typeof showToast === 'function') showToast("Please enter a valid phone number.", "danger");
                e.preventDefault(); e.stopPropagation();
            }
        }, true);

        // setEditStaffPhone is called by openEditStaff BEFORE the modal is shown.
        // We stash the number and apply it in the shown.bs.modal handler above.
        window.setEditStaffPhone = (num) => {
            window._pendingEditPhone = num;
            const el = document.getElementById('edit_staff_phone');
            if (el) el.value = num || '';
            // If modal is already visible (re-open), apply immediately
            if (window.editPhoneIti) {
                window.editPhoneIti.setNumber(num);
                window._pendingEditPhone = undefined;
            }
        };

        // Dynamic Role Permission Sync (server-authoritative)
        function syncRolePermissions(roleSlug, containerSelector) {
            if (!roleSlug) return;
            var formData = new FormData();
            formData.append('action', 'get_role_permissions');
            formData.append('role_slug', roleSlug);
            formData.append('csrf_token', getCsrf());

            fetch('settings/save_staff.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (data.success && data.permissions) {
                    var container = document.querySelector(containerSelector);
                    if (!container) return;
                    container.querySelectorAll('.form-check-input').forEach(cb => {
                        cb.checked = data.permissions.includes(cb.value);
                    });
                }
            });
        }

        // ── Role change listeners: ONE handler each, no conflicts ───────────────
        // Previously: two separate addEventListener calls per element.
        // For #add_role: an empty stub + applyRolePermissions (local map).
        // For #edit_role: syncRolePermissions (async server) + applyRolePermissions
        //   (sync local) — the local one always ran last and overwrote server data.
        //
        // Now: add_role  → applyRolePermissions (local map; correct for new staff)
        //      edit_role → syncRolePermissions (server truth; correct for existing staff)

        const addRoleEl = document.getElementById('add_role');
        if (addRoleEl) {
            addRoleEl.addEventListener('change', function() {
                applyRolePermissions(this.value, 'addStaffForm');
            });
        }

        const editRoleEl = document.getElementById('edit_role');
        if (editRoleEl) {
            editRoleEl.addEventListener('change', function() {
                // Use server data so custom role permissions in the DB are honoured,
                // not the stale hard-coded JS map.
                syncRolePermissions(this.value, '#manageAccessModal');
            });
        }

        // Re-initialize Bootstrap components for AJAX-loaded fragments
        if (typeof bootstrap !== 'undefined') {
            document.querySelectorAll('[data-bs-toggle="dropdown"]').forEach(el => bootstrap.Dropdown.getOrCreateInstance(el));
            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => bootstrap.Tooltip.getOrCreateInstance(el));
        }

        // Modal cleanup
        $('#editStaffModal').off('hidden.bs.modal.staff').on('hidden.bs.modal.staff', function () {
            const form = document.getElementById('editStaffForm');
            if (form) {
                form.reset();
                $('#edit_tech_select').val([]).trigger('change');
                const btn = form.querySelector('[type=submit]');
                if (btn) { btn.disabled = false; btn.innerHTML = 'Update Profile Details'; }
            }
            window.editPhoneIti = null; // Allow fresh init on next open
        });

        $('#addStaffModal').off('hidden.bs.modal.staff').on('hidden.bs.modal.staff', function () {
            const form = document.getElementById('addStaffForm');
            if (form) {
                form.reset();
                $('#add_tech_select').val([]).trigger('change');
                const btn = form.querySelector('[type=submit]');
                if (btn) { btn.disabled = false; btn.innerHTML = 'Create Personnel Account'; }
            }
            addPhoneIti = null; // Allow fresh init on next open
        });
    }

    function filterTechOptions(deptSelect, techSelectId) {
        if (!deptSelect) return;
        const val = deptSelect.value;
        if (!val) return;
        const deptId = val.split('|')[0];
        const $techSelect = $('#' + techSelectId);
        
        // Disable optgroups that don't match selected department
        $techSelect.find('optgroup').each(function() {
            if ($(this).data('dept-id') == deptId) {
                $(this).prop('disabled', false);
            } else {
                $(this).prop('disabled', true);
            }
        });
        $techSelect.trigger('change.select2');
    }

    window.openEditStaff = openEditStaff;
    window.openManageAccess = openManageAccess;
    window.resetStaffPassword = resetStaffPassword;
    window.deleteStaff = deleteStaff;
    window.loadStaffList = loadStaffList;
    window.submitAddStaff = submitAddStaff;
    window.submitEditStaff = submitEditStaff;
    window.submitManageAccess = submitManageAccess;
    window.submitResetPassword = submitResetPassword;
    window.filterTechOptions = filterTechOptions;
    window.previewStaffAvatar = previewAvatar;

    // -------------------------------------------------------------------------
    // ROLE-BASED PERMISSION AUTO-SELECTION (Smart Access)
    // -------------------------------------------------------------------------
    const roleDefaultPermissions = {
        'teacher': ['students', 'attendance', 'performance', 'homework', 'online_classes', 'quizzes', 'subjects', 'timetable'],
        'accountant': ['finance', 'fee_invoices'],
        'staff': ['students', 'attendance', 'registration_records', 'id_card_builder'],
        'hod': ['students', 'attendance', 'performance', 'homework', 'quizzes', 'registration_records', 'departments', 'manage_classes', 'subjects', 'timetable', 'announcements'],
        'coordinator': ['students', 'attendance', 'performance', 'homework', 'quizzes', 'registration_records', 'manage_classes', 'subjects', 'timetable', 'announcements'],
        'operator': ['registration_form', 'registration_records', 'admit_card_builder', 'id_card_builder', 'announcements'],
        'admin': ['students', 'attendance', 'performance', 'homework', 'online_classes', 'quizzes', 'registration_form', 'registration_records', 'admit_card_builder', 'id_card_builder', 'finance', 'fee_invoices', 'departments', 'manage_classes', 'subjects', 'timetable', 'announcements', 'staff_management']
    };

    function applyRolePermissions(role, containerId) {
        if (!role || !roleDefaultPermissions[role]) return;
        
        const perms = roleDefaultPermissions[role];
        const container = document.getElementById(containerId);
        if (!container) return;

        // Uncheck all in THIS container first
        container.querySelectorAll('input.access-perm').forEach(cb => cb.checked = false);
        
        // Check relevant ones
        perms.forEach(p => {
            const cb = container.querySelector(`input.access-perm[value="${p}"]`);
            if (cb) cb.checked = true;
        });
    }

    if (!window.staffManagementDelegatedEventsBound) {
        window.staffManagementDelegatedEventsBound = true;

        document.addEventListener('click', function(e) {
            const el = e.target.closest('[data-staff-action]');
            if (!el) return;

            const action = el.dataset.staffAction;
            e.preventDefault();

            if (action === 'sort') {
                window.loadStaffList(
                    Number(el.dataset.page || 1),
                    el.dataset.role || '',
                    el.dataset.dept || '',
                    el.dataset.search || '',
                    el.dataset.sort || '',
                    el.dataset.order || ''
                );
            } else if (action === 'load-profile') {
                loadModule('settings/staff_profile.php?id=' + encodeURIComponent(el.dataset.id || ''), null);
            } else if (action === 'edit-staff') {
                window.openEditStaff(Number(el.dataset.id || 0));
            } else if (action === 'manage-access') {
                window.openManageAccess(Number(el.dataset.id || 0));
            } else if (action === 'reset-password') {
                window.resetStaffPassword(Number(el.dataset.id || 0));
            } else if (action === 'delete-staff') {
                window.deleteStaff(Number(el.dataset.id || 0), el.dataset.name || '');
            } else if (action === 'load-page') {
                window.loadStaffList(Number(el.dataset.page || 1));
            } else if (action === 'trigger-file') {
                document.getElementById(el.dataset.target || '')?.click();
            } else if (action === 'set-access') {
                document.querySelectorAll('.access-perm').forEach(cb => {
                    cb.checked = el.dataset.checked === '1';
                });
            }
        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('[data-staff-submit]');
            if (!form) return;

            const action = form.dataset.staffSubmit;
            if (action === 'add-staff') window.submitAddStaff(e);
            else if (action === 'edit-staff') window.submitEditStaff(e);
            else if (action === 'manage-access') window.submitManageAccess(e);
            else if (action === 'reset-password') window.submitResetPassword(e);
        });

        document.addEventListener('change', function(e) {
            const el = e.target.closest('[data-staff-change]');
            if (!el) return;

            if (el.dataset.staffChange === 'preview-avatar') {
                window.previewStaffAvatar(el, el.dataset.preview || '');
            } else if (el.dataset.staffChange === 'filter-tech') {
                window.filterTechOptions(el, el.dataset.target || '');
            }
        });
    }

    // Move Listeners to initStaffManagement (Lines 1400-1410)

    // Immediate Execution (Audit Issue 4.1)
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initStaffManagement);
    } else {
        initStaffManagement();
    }
    
    // Support for potential global router calls
    window.initStaffManagement = initStaffManagement;
})();
</script>
<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
