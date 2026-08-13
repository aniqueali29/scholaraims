<?php
require_once('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');

header('Content-Type: application/json');

// 1. SESSION & AUTH GUARD (Admin Role Required)
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    http_response_code(401);
    die(json_encode(['success' => false, 'message' => 'Session expired. Please login again.']));
}

// Ensure user is an Institution Admin or Superadmin to manage roles & permissions
if (!in_array($_SESSION['role'] ?? '', ['super_admin', 'institution_admin'])) {
    http_response_code(403);
    die(json_encode(['success' => false, 'message' => 'Unauthorized: Only Institution Administrators can manage authority roles and permissions.']));
}

$institution_id = (int)$_SESSION['institution_id'];

// 2. CSRF VALIDATION (Point 23 & 29)
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$is_mutation = in_array($action, ['add_role', 'update_permissions', 'delete_role']);

if ($is_mutation) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        die(json_encode(['success' => false, 'message' => 'Invalid request method. POST required for mutations.']));
    }
    
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
        http_response_code(403);
        die(json_encode(['success' => false, 'message' => 'Security token invalid (CSRF).']));
    }
}

if ($action === 'add_role') {
    $name = trim($_POST['role_name'] ?? '');
    $slug = trim($_POST['role_slug'] ?? '');
    
    // Slug Format Validation (Point 27)
    if (!preg_match('/^[a-z0-9_]{3,20}$/', $slug)) {
        die(json_encode(['success' => false, 'message' => 'Invalid Slug: Must be 3-20 characters (a-z, 0-9, _)']));
    }
    
    if (empty($name)) {
        die(json_encode(['success' => false, 'message' => 'Role Name is required']));
    }
    
    // Check if slug exists for this institution
    $chk = $conn->prepare("SELECT id FROM roles WHERE (role_slug = ? OR role_name = ?) AND institution_id = ?");
    $chk->bind_param("ssi", $slug, $name, $institution_id);
    $chk->execute();
    if ($chk->get_result()->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'A role with this name or slug already exists.']);
        exit;
    }
    
    $stmt = $conn->prepare("INSERT INTO roles (institution_id, role_name, role_slug, permissions, is_system) VALUES (?, ?, ?, '', 0)");
    $stmt->bind_param("iss", $institution_id, $name, $slug);
    if ($stmt->execute()) {
        logAdminAction($conn, $institution_id, $_SESSION['email'], "ROLE_CREATE", "Created new custom role: $name (Slug: $slug)");
        echo json_encode(['success' => true, 'message' => 'Role created successfully. You can now configure permissions.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: Role creation failed.']);
    }
    exit;
    
} elseif ($action === 'get_role') {
    $id = intval($_GET['id']);
    $stmt = $conn->prepare("SELECT * FROM roles WHERE id = ? AND institution_id = ?");
    $stmt->bind_param("ii", $id, $institution_id);
    $stmt->execute();
    $role = $stmt->get_result()->fetch_assoc();
    
    if (!$role) {
        echo "<div class='alert alert-danger'>Role not found.</div>";
        exit;
    }
    
    $current_perms = explode(',', $role['permissions']);
    
    // Use the same centralized module list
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
    
    header('Content-Type: text/html');
    echo "<div class='text-muted small mb-4'>Managing authority for: <b>" . htmlspecialchars($role['role_name']) . "</b></div>";
    
    echo "<div class='row g-2'>";
    foreach($full_modules_list as $key => $label) {
        $checked = in_array($key, $current_perms) || in_array('all', $current_perms) ? 'checked' : '';
        // XSS Escape All Outputs (Point 26)
        $s_key = htmlspecialchars($key);
        $s_label = htmlspecialchars($label);
        echo "<div class='col-6'>";
        echo "<label class='p-3 bg-light rounded-3 border d-block w-100 mb-0 cursor-pointer' for='edit_role_p_{$s_key}'>";
        echo "<div class='form-check m-0'>";
        echo "<input class='form-check-input' type='checkbox' name='permissions[]' value='{$s_key}' id='edit_role_p_{$s_key}' {$checked}>";
        echo "<span class='form-check-label small fw-bold ms-1'>{$s_label}</span>";
        echo "</div>";
        echo "</label>";
        echo "</div>";
    }
    echo "</div>";
    exit;
    
} elseif ($action === 'update_permissions') {
    $id = intval($_POST['role_id'] ?? 0);
    
    // Whitelist Validation (Regression Fix: Point #3 Critical)
    $allowed_modules = [
        'students', 'attendance', 'edit_past_attendance', 'performance', 'homework', 'online_classes', 
        'quizzes', 'registration_form', 'registration_records', 'admit_card_builder', 'id_card_builder', 
        'library', 
        'finance', 'fee_invoices', 'departments', 'manage_classes', 'subjects', 'timetable', 
        'announcements', 'institution_profile', 'staff_management', 'module_management', 
        'audit_logs', 'sms_monitoring'
    ];
    $submitted_perms = $_POST['permissions'] ?? [];
    if (!is_array($submitted_perms)) $submitted_perms = [];
    $valid_perms = array_intersect($submitted_perms, $allowed_modules);
    $perms = implode(',', $valid_perms);
    
    if (empty($id)) {
        echo json_encode(['success' => false, 'message' => 'Role ID missing']);
        exit;
    }
    
    // Ownership Verification (Point 25): Prevent updating system roles
    $stmt = $conn->prepare("UPDATE roles SET permissions = ? WHERE id = ? AND institution_id = ? AND is_system = 0");
    $stmt->bind_param("sii", $perms, $id, $institution_id);
    if ($stmt->execute()) {
        if ($stmt->affected_rows === 0) {
            die(json_encode(['success' => false, 'message' => 'Update failed: Target role is a protected system role or not found.']));
        }
        // Fetch role name for better log (Ownership Check Fix - Point 30)
        $r_stmt = $conn->prepare("SELECT role_name FROM roles WHERE id = ? AND institution_id = ?");
        $r_stmt->bind_param("ii", $id, $institution_id);
        $r_stmt->execute();
        $r_data = $r_stmt->get_result()->fetch_assoc();
        $r_name = $r_data['role_name'] ?? 'Unknown Role';
        $r_stmt->close();

        logAdminAction($conn, $institution_id, $_SESSION['email'], "ROLE_PERM_UPDATE", "Updated permissions for role: $r_name (ID: $id). New set: [$perms]");
        echo json_encode(['success' => true, 'message' => 'Permissions updated successfully. All users under this role will now be restricted by these rules.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'DB update failed.']);
    }
    exit;
    
} elseif ($action === 'delete_role') {
    $id = intval($_POST['id'] ?? 0);
    
    if (empty($id)) {
        echo json_encode(['success' => false, 'message' => 'Role ID missing']);
        exit;
    }
    
    // Check if it's a dynamic role
    $stmt = $conn->prepare("DELETE FROM roles WHERE id = ? AND institution_id = ? AND is_system = 0");
    $stmt->bind_param("ii", $id, $institution_id);
    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            logAdminAction($conn, $institution_id, $_SESSION['email'], "ROLE_DELETE", "Deleted custom role with ID: $id");
            echo json_encode(['success' => true, 'message' => 'Custom role deleted.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'System roles cannot be deleted.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Delete failed.']);
    }
    exit;
}
?>
