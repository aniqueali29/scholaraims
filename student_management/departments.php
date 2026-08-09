<?php
require_once('../includes/security_headers.php');
require_once('../includes/session_config.php');
include('../connection/db_config.php');
require_once('../includes/app_context.php');


if (!isset($_SESSION['user_id'])) {
    header("location: ../auth/login.php");
    exit;
}

$institution = requireInstitutionApproval($conn);
$institution_id = $institution['id'];
$isAjax = isset($_GET['ajax']) || isset($_POST['ajax']);

if (!checkPermission('departments')) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Access Denied.']);
        exit;
    }
    $_SESSION['error_message'] = "Access Denied.";
    header("Location: ../dashboard/dashboard_home.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = ''; $messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($isAjax) header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $resp = ['status' => 'error', 'message' => 'Invalid CSRF token.'];
    } else {
        $action = $_POST['action'];
        if ($action === 'add_department') {
            $name = trim($_POST['dept_name'] ?? '');
            $hod_id = !empty($_POST['hod_id']) ? intval($_POST['hod_id']) : null;
            $description = trim($_POST['description'] ?? '');
            if (empty($name)) {
                $resp = ['status' => 'error', 'message' => 'Department name is required.'];
            } else {
                $dup = $conn->prepare("SELECT id FROM departments WHERE institution_id = ? AND name = ?");
                $dup->bind_param("is", $institution_id, $name); $dup->execute(); $dup->store_result();
                if ($dup->num_rows > 0) { $resp = ['status' => 'error', 'message' => "Department \"$name\" already exists."]; }
                else {
                    $stmt = $conn->prepare("INSERT INTO departments (institution_id, name, hod_id, description) VALUES (?, ?, ?, ?)");
                    $stmt->bind_param("isis", $institution_id, $name, $hod_id, $description);
                    if ($stmt->execute()) {
                        $hod_log = 'None';
                        if ($hod_id) {
                            $gh = $conn->prepare("SELECT name FROM users WHERE id = ?");
                            $gh->bind_param("i", $hod_id); $gh->execute();
                            $hod_log = $gh->get_result()->fetch_assoc()['name'] ?? 'None';
                        }
                        logAdminAction($conn, $institution_id, $_SESSION['email'], "DEPT_ADD", "Created department: $name | HoD: $hod_log");
                        $resp = ['status' => 'success', 'message' => "Department \"$name\" created!"];
                    } else {
                        $resp = ['status' => 'error', 'message' => $conn->error];
                    }
                    $stmt->close();
                }
                $dup->close();
            }
        } elseif ($action === 'edit_department') {
            $dept_id = intval($_POST['dept_id'] ?? 0); $name = trim($_POST['dept_name'] ?? '');
            $hod_id = !empty($_POST['hod_id']) ? intval($_POST['hod_id']) : null;
            $description = trim($_POST['description'] ?? '');
            if (empty($name) || $dept_id <= 0) { $resp = ['status' => 'error', 'message' => 'Department name is required.']; }
            else {
                $dup = $conn->prepare("SELECT id FROM departments WHERE institution_id = ? AND name = ? AND id != ?");
                $dup->bind_param("isi", $institution_id, $name, $dept_id); $dup->execute(); $dup->store_result();
                if ($dup->num_rows > 0) { $resp = ['status' => 'error', 'message' => "Another department named \"$name\" already exists."]; }
                else {
                    $stmt = $conn->prepare("UPDATE departments SET name=?, hod_id=?, description=? WHERE id=? AND institution_id=?");
                    $stmt->bind_param("sisii", $name, $hod_id, $description, $dept_id, $institution_id);
                    if ($stmt->execute()) {
                        $hod_log = 'None';
                        if ($hod_id) {
                            $gh = $conn->prepare("SELECT name FROM users WHERE id = ?");
                            $gh->bind_param("i", $hod_id); $gh->execute();
                            $hod_log = $gh->get_result()->fetch_assoc()['name'] ?? 'None';
                        }
                        logAdminAction($conn, $institution_id, $_SESSION['email'], "DEPT_EDIT", "Updated department: $name (ID: $dept_id) | HoD: $hod_log");
                        $resp = ['status' => 'success', 'message' => 'Department updated!'];
                    } else {
                        $resp = ['status' => 'error', 'message' => 'Update failed.'];
                    }
                    $stmt->close();
                }
                $dup->close();
            }
        } elseif ($action === 'add_technology') {
            $name = trim($_POST['tech_name'] ?? ''); $dept_id = intval($_POST['dept_id'] ?? 0);
            $coordinator_id = !empty($_POST['coordinator_id']) ? intval($_POST['coordinator_id']) : null;
            $description = trim($_POST['description'] ?? '');
            if (empty($name) || $dept_id <= 0) { $resp = ['status' => 'error', 'message' => 'Technology name and department are required.']; }
            else {
                $chk = $conn->prepare("SELECT id FROM departments WHERE id=? AND institution_id=?");
                $chk->bind_param("ii", $dept_id, $institution_id); $chk->execute(); $chk->store_result();
                if ($chk->num_rows === 0) { $resp = ['status' => 'error', 'message' => 'Invalid department.']; }
                else {
                    $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name, coordinator_id, description) VALUES (?, ?, ?, ?)");
                    $stmt->bind_param("isis", $dept_id, $name, $coordinator_id, $description);
                    if ($stmt->execute()) {
                        $dept_log = 'Unknown Dept';
                        $gd = $conn->prepare("SELECT name FROM departments WHERE id = ?");
                        $gd->bind_param("i", $dept_id); $gd->execute();
                        $dept_log = $gd->get_result()->fetch_assoc()['name'] ?? 'Unknown Dept';

                        $coord_log = 'None';
                        if ($coordinator_id) {
                            $gc = $conn->prepare("SELECT name FROM users WHERE id = ?");
                            $gc->bind_param("i", $coordinator_id); $gc->execute();
                            $coord_log = $gc->get_result()->fetch_assoc()['name'] ?? 'None';
                        }
                        logAdminAction($conn, $institution_id, $_SESSION['email'], "TECH_ADD", "Added technology: $name to Dept: $dept_log | Coordinator: $coord_log");
                        $resp = ['status' => 'success', 'message' => "Technology \"$name\" added!"];
                    } else {
                        $resp = ['status' => 'error', 'message' => $conn->error];
                    }
                    $stmt->close();
                }
                $chk->close();
            }
        } elseif ($action === 'edit_technology') {
            $tech_id = intval($_POST['tech_id'] ?? 0);
            $name = trim($_POST['tech_name'] ?? '');
            $coordinator_id = !empty($_POST['coordinator_id']) ? intval($_POST['coordinator_id']) : null;
            $description = trim($_POST['description'] ?? '');
            
            if (empty($name) || $tech_id <= 0) { $resp = ['status' => 'error', 'message' => 'Technology name is required.']; }
            else {
                $stmt = $conn->prepare("UPDATE technologies SET name=?, coordinator_id=?, description=? WHERE id=?");
                $stmt->bind_param("sisi", $name, $coordinator_id, $description, $tech_id);
                if ($stmt->execute()) {
                    $get_ctx = $conn->prepare("SELECT d.name as dept_name FROM technologies t LEFT JOIN departments d ON t.dept_id = d.id WHERE t.id = ?");
                    $get_ctx->bind_param("i", $tech_id); $get_ctx->execute();
                    $dept_log = $get_ctx->get_result()->fetch_assoc()['dept_name'] ?? 'Unknown Dept';

                    $coord_log = 'None';
                    if ($coordinator_id) {
                        $gc = $conn->prepare("SELECT name FROM users WHERE id = ?");
                        $gc->bind_param("i", $coordinator_id); $gc->execute();
                        $coord_log = $gc->get_result()->fetch_assoc()['name'] ?? 'None';
                    }
                    logAdminAction($conn, $institution_id, $_SESSION['email'], "TECH_EDIT", "Updated technology: $name (ID: $tech_id) | Dept: $dept_log | Coordinator: $coord_log");
                    $resp = ['status' => 'success', 'message' => 'Technology updated!'];
                } else {
                    $resp = ['status' => 'error', 'message' => 'Update failed.'];
                }
                $stmt->close();
            }
        } elseif ($action === 'delete_department') {
            $dept_id = intval($_POST['dept_id'] ?? 0);
            $chk = $conn->prepare("SELECT COUNT(*) as cnt FROM technologies WHERE dept_id=?");
            $chk->bind_param("i", $dept_id); $chk->execute(); $cnt = $chk->get_result()->fetch_assoc()['cnt']; $chk->close();
            if ($cnt > 0) { $resp = ['status' => 'error', 'message' => "Cannot delete: $cnt technology(s) still assigned. Remove them first."]; }
            else {
                $get_name = $conn->prepare("SELECT name FROM departments WHERE id = ? AND institution_id = ?");
                $get_name->bind_param("ii", $dept_id, $institution_id);
                $get_name->execute();
                $d_name = $get_name->get_result()->fetch_assoc()['name'] ?? 'Unknown';

                $stmt = $conn->prepare("DELETE FROM departments WHERE id=? AND institution_id=?");
                $stmt->bind_param("ii", $dept_id, $institution_id);
                if ($stmt->execute() && $stmt->affected_rows > 0) {
                    logAdminAction($conn, $institution_id, $_SESSION['email'], "DEPT_DELETE", "Deleted department: $d_name (ID: $dept_id)");
                    $resp = ['status' => 'success', 'message' => 'Department deleted.'];
                } else {
                    $resp = ['status' => 'error', 'message' => 'Delete failed.'];
                }
                $stmt->close();
            }
        } elseif ($action === 'delete_technology') {
            $tech_id = intval($_POST['tech_id'] ?? 0);
            $chk = $conn->prepare("SELECT COUNT(*) as cnt FROM students WHERE technology_id=?");
            $chk->bind_param("i", $tech_id); $chk->execute(); $cnt = $chk->get_result()->fetch_assoc()['cnt']; $chk->close();
            if ($cnt > 0) { $resp = ['status' => 'error', 'message' => "$cnt student(s) are enrolled. Reassign them first."]; }
            else {
                $get_name = $conn->prepare("SELECT name FROM technologies WHERE id = ?");
                $get_name->bind_param("i", $tech_id);
                $get_name->execute();
                $t_name = $get_name->get_result()->fetch_assoc()['name'] ?? 'Unknown';

                $stmt = $conn->prepare("DELETE FROM technologies WHERE id=?");
                $stmt->bind_param("i", $tech_id);
                if ($stmt->execute()) {
                    logAdminAction($conn, $institution_id, $_SESSION['email'], "TECH_DELETE", "Removed technology: $t_name (ID: $tech_id)");
                    $resp = ['status' => 'success', 'message' => 'Technology removed.'];
                } else {
                    $resp = ['status' => 'error', 'message' => 'Delete failed.'];
                }
                $stmt->close();
            }
        } else { $resp = ['status' => 'error', 'message' => 'Unknown action.']; }
    }
    if ($isAjax) { header('Content-Type: application/json'); echo json_encode($resp); exit; } // nosemgrep
    $message = $resp['message']; $messageType = $resp['status'];
}

// ── Fetch departments ─────────────────────────────────────────────────────
$departments = [];
$dept_stmt = $conn->prepare("SELECT id, name, hod_id, description FROM departments WHERE institution_id=? ORDER BY name ASC");
$dept_stmt->bind_param("i", $institution_id);
$dept_stmt->execute();
$dept_result = $dept_stmt->get_result();
$total_techs = 0;

// Predefined color palette for dept cards
$palettes = [
    ['#6366f1','#a5b4fc','#eef2ff'],
    ['#0ea5e9','#7dd3fc','#e0f2fe'],
    ['#10b981','#6ee7b7','#ecfdf5'],
    ['#f59e0b','#fcd34d','#fffbeb'],
    ['#ef4444','#fca5a5','#fef2f2'],
    ['#8b5cf6','#c4b5fd','#f5f3ff'],
    ['#ec4899','#f9a8d4','#fdf2f8'],
    ['#14b8a6','#5eead4','#f0fdfa'],
];
$pi = 0;

while ($dept_row = $dept_result->fetch_assoc()) {
    $dept_row['palette'] = $palettes[$pi % count($palettes)];
    $dept_row['hod_name'] = null;
    if (!empty($dept_row['hod_id'])) {
        $h = $conn->prepare("SELECT name FROM users WHERE id=?");
        $h->bind_param("i", $dept_row['hod_id']); $h->execute();
        $hr = $h->get_result()->fetch_assoc();
        if ($hr) $dept_row['hod_name'] = $hr['name'];
        $h->close();
    }
    $dept_row['technologies'] = [];
    $active_sess_id = (int)($institution['active_session_id'] ?? 0);
    $ts = $conn->prepare("SELECT t.id, t.name, t.coordinator_id, t.description, 
        (SELECT name FROM users WHERE id=t.coordinator_id LIMIT 1) as coord_name, 
        (SELECT COUNT(id) FROM students WHERE technology_id=t.id AND (session_id = ? OR ? = -1)) as student_count 
        FROM technologies t WHERE t.dept_id=? ORDER BY t.name ASC");
    $ts->bind_param("iii", $active_sess_id, $active_sess_id, $dept_row['id']); 
    $ts->execute(); 
    $tr = $ts->get_result();
    while ($t = $tr->fetch_assoc()) { $dept_row['technologies'][] = $t; $total_techs++; }
    $ts->close();
    $departments[] = $dept_row;
    $pi++;
}
$dept_stmt->close();

$staff_users = [];
$ss = $conn->prepare("SELECT id, name, role FROM users WHERE institution_id=? AND role IN ('admin','teacher','hod','coordinator','institution_admin') ORDER BY name ASC");
$ss->bind_param("i", $institution_id); $ss->execute(); $sr = $ss->get_result();
while ($row = $sr->fetch_assoc()) $staff_users[] = $row;
$ss->close();
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Departments — Student Management</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo time(); ?>">
<?php endif; ?>

<style>
    /* ── Typography and Base ───── */
    :host, .container-fluid, .modal-content {
        font-family: 'Plus Jakarta Sans', sans-serif !important;
    }

    .head-header {
        font-weight: 800;
        letter-spacing: -0.5px;
        color: #1e293b;
    }

    /* ── Glassmorphism Core ───── */
    .glass-panel {
        background: rgba(255, 255, 255, 0.7);
        backdrop-filter: blur(15px);
        -webkit-backdrop-filter: blur(15px);
        border: 1px solid rgba(255, 255, 255, 0.4);
        border-radius: 24px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.03);
    }

    .dept-avatar { 
        width: 48px; height: 48px; border-radius: 12px; 
        display: flex; align-items: center; justify-content: center; 
        font-size: 1.25rem; font-weight: 800; color: #fff; 
        box-shadow: 0 8px 16px -4px rgba(0,0,0,0.1);
    }
    
    .dropdown-menu-premium {
        border: none; border-radius: 14px; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.1); padding: 8px; min-width: 190px;
        background: rgba(255, 255, 255, 0.98); backdrop-filter: blur(10px);
    }
    .dropdown-item-premium {
        border-radius: 10px; padding: 10px 14px; font-size: 0.85rem; font-weight: 600; color: #475569;
        display: flex; align-items: center; gap: 10px; transition: all 0.2s;
    }
    .dropdown-item-premium:hover { background: #f8fafc; color: #1e293b; }
    .dropdown-item-premium i { font-size: 1rem; width: 18px; text-align: center; }

    /* ── Modals Premium ───── */
    .modal-card { border: none; border-radius: 28px; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.15); overflow: hidden; }
    .modal-header-clean { padding: 24px 28px; border-bottom: 1px solid #f1f5f9; display: flex; align-items: center; justify-content: space-between; }
    .modal-header-clean h5 { font-weight: 800; font-size: 1.25rem; color: #1e293b; margin: 0; letter-spacing: -0.02em; }
    .modal-body-clean { padding: 28px; }
    .modal-footer-clean { padding: 20px 28px; background: #f8fafc; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end; gap: 12px; }

    .form-label-sm { font-size: 0.85rem; font-weight: 700; color: #475569; margin-bottom: 8px; display: block; }
    .form-control-clean, .form-select-clean {
        background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 12px 16px;
        font-size: 0.95rem; color: #1e293b; width: 100%; transition: all 0.2s;
    }
    .form-control-clean:focus { border-color: #4f46e5; background: #fff; box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1); outline: none; }
    
    .btn-modal-primary { background: #4f46e5; color: #fff; border: none; border-radius: 12px; padding: 12px 28px; font-weight: 700; font-size: 0.95rem; box-shadow: 0 4px 6px -1px rgba(79, 70, 229, 0.2); transition: all 0.2s; cursor: pointer; }
    .btn-modal-primary:hover { background: #4338ca; color: #fff; }
    .btn-modal-primary.green:hover { background: #059669; }
    .btn-modal-cancel { background: #fff; color: #64748b; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 12px 24px; font-weight: 700; font-size: 0.95rem; transition: all 0.2s; cursor: pointer; }

    .btn-add-main {
        background: #4f46e5; color: white; border-radius: 50px; padding: 10px 24px; font-weight: 700; 
        box-shadow: 0 10px 15px -3px rgba(79, 70, 229, 0.3); border: none; transition: all 0.3s;
    }
    .btn-add-main:hover { background: #4338ca; color: white; }

    .btn-action-dim {
        background: transparent;
        border: none;
        color: #a1a1aa;
        padding: 4px 6px;
        border-radius: 6px;
        transition: all 0.2s ease;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }
    .btn-action-dim.edit-btn:hover {
        background: #e0e7ff;
        color: #4f46e5;
    }
    .btn-action-dim.delete-btn:hover {
        background: #fee2e2;
        color: #ef4444;
    }

    .card-menu-btn {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #64748b;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.2s ease;
        box-shadow: 0 1px 2px rgba(0,0,0,0.04);
    }
    .card-menu-btn:hover {
        background: #f8fafc;
        color: #4f46e5;
        border-color: #cbd5e1;
        box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    }
    .card-menu-btn i {
        font-size: 0.9rem;
    }

    /* ── Empty State Premium ───── */
    .empty-state-luxury {
        padding: 80px 40px;
        background: #fff;
        border-radius: 32px;
        border: 2px dashed #e2e8f0;
        text-align: center;
        max-width: 600px;
        margin: 40px auto;
    }
    .empty-state-luxury .icon-box {
        width: 100px;
        height: 100px;
        background: #f1f5f9;
        color: #94a3b8;
        border-radius: 30px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 3rem;
        margin: 0 auto 24px;
        transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
    }
    .empty-state-luxury:hover .icon-box {
        transform: scale(1.1) rotate(-10deg);
        background: #eff6ff;
        color: #3b82f6;
    }
    .empty-state-luxury h4 { font-weight: 800; color: #1e293b; margin-bottom: 12px; }
    .empty-state-luxury p { color: #64748b; font-size: 0.95rem; margin-bottom: 30px; }
    
    /* ── Horizontal Department Cards ───── */
    .dept-container {
        display: flex;
        flex-direction: column;
        gap: 28px;
    }

    .dept-card-horizontal {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 20px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.03);
        transition: all 0.25s ease;
        overflow: hidden;
    }
    .dept-card-horizontal:hover {
        border-color: #cbd5e1;
        box-shadow: 0 8px 30px rgba(0,0,0,0.06);
    }

    .dept-header-bar {
        padding: 20px 24px;
        background: #f8fafc;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 16px;
    }

    .tech-grid-responsive {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
        gap: 12px;
    }

    .tech-pill {
        background: #f8fafc;
        border: 1px solid #f1f5f9;
        border-radius: 14px;
        padding: 10px 14px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        transition: all 0.2s;
        min-width: 0;
    }
    .tech-pill:hover { background: #fff; border-color: #e2e8f0; }

    @media (max-width: 576px) {
        .dept-card-body-responsive {
            padding: 16px !important;
        }
        .tech-grid-responsive {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="container-fluid px-4 py-4">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h2 class="head-header d-flex align-items-center gap-3 mb-0">
                <i class="fas fa-sitemap text-primary" style="font-size: 1.8rem;"></i>
                Academic Departments
            </h2>
            <div class="d-flex align-items-center gap-2 mt-1" style="color: #0ea5e9; font-weight: 500; font-size: 0.95rem;">
                <i class="fas fa-globe"></i>
                <span>Global: Applies to all sessions</span>
            </div>
        </div>
        <div>
            <button class="btn btn-add-main" data-bs-toggle="modal" data-bs-target="#addDeptModal">
                <i class="fas fa-plus-circle me-2"></i>New Department
            </button>
        </div>
    </div>

    <!-- Analytics Dashboard (The Pulse) -->
    <div class="row g-4 mb-5">
        <div class="col-xl-4 col-md-6">
            <div class="glass-panel p-4">
                <div class="d-flex align-items-center gap-4">
                    <div class="icon-circle bg-primary-subtle text-primary">
                        <i class="fas fa-university"></i>
                    </div>
                    <div>
                        <h3 class="fw-800 mb-0"><?php echo count($departments); ?></h3>
                        <p class="text-muted small fw-bold mb-0 uppercase letter-spacing-1">Active Departments</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="glass-panel p-4">
                <div class="d-flex align-items-center gap-4">
                    <div class="icon-circle bg-success-subtle text-success">
                        <i class="fas fa-layer-group"></i>
                    </div>
                    <div>
                        <h3 class="fw-800 mb-0"><?php echo $total_techs; ?></h3>
                        <p class="text-muted small fw-bold mb-0 uppercase letter-spacing-1">Technologies / Programs</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-4 col-md-6">
            <div class="glass-panel p-4">
                <div class="d-flex align-items-center gap-4">
                    <div class="icon-circle bg-warning-subtle text-warning">
                        <i class="fas fa-user-tie"></i>
                    </div>
                    <div>
                        <h3 class="fw-800 mb-0"><?php echo count($staff_users); ?></h3>
                        <p class="text-muted small fw-bold mb-0 uppercase letter-spacing-1">Assigned Leadership</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($message)): ?>
    <div class="alert alert-<?php echo $messageType === 'success' ? 'success' : 'danger'; ?> rounded-4 mb-4 border-0 shadow-sm px-4 py-3">
        <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle text-success' : 'exclamation-triangle text-danger'; ?> me-2"></i>
        <span class="fw-600"><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <!-- Department Grid -->
    <?php if (empty($departments)): ?>
    <div class="empty-state-luxury">
        <div class="icon-box"><i class="fas fa-sitemap"></i></div>
        <h4>No Departments Yet</h4>
        <p>Start organizing your institution by programs and technologies. Each department can have its own HoD and specific program coordinators.</p>
        <button class="btn btn-add-main shadow-lg" data-bs-toggle="modal" data-bs-target="#addDeptModal">
            <i class="fas fa-plus-circle me-2"></i> Create First Department
        </button>
    </div>
    <?php else: ?>
    <div class="dept-container">
        <?php foreach ($departments as $dept):
            $pal = $dept['palette'];
            $initial = mb_strtoupper(mb_substr($dept['name'], 0, 1));
        ?>
        <div class="dept-card-horizontal">
            <!-- Header Bar -->
            <div class="dept-header-bar">
                <div class="d-flex align-items-center gap-3">
                    <div class="dept-avatar" style="background:<?php echo $pal[0]; ?>;"><?php echo htmlspecialchars($initial); ?></div>
                    <div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <h4 class="fw-800 mb-0" style="color: #1e293b; font-size: 1.2rem;"><?php echo htmlspecialchars($dept['name']); ?></h4>
                            <span class="badge rounded-pill px-3 py-1.5" style="background: <?php echo $pal[2]; ?>; color: <?php echo $pal[0]; ?>; font-weight:800; font-size: 0.75rem;">
                                <?php echo count($dept['technologies']); ?> Programs Total
                            </span>
                        </div>
                        <div class="d-flex align-items-center gap-2 mt-1">
                            <i class="fas fa-user-shield text-muted" style="font-size: 0.8rem;"></i>
                            <span class="text-muted small fw-600">HOD: <?php echo htmlspecialchars($dept['hod_name'] ?? 'None'); ?></span>
                            <?php if (!empty($dept['description'])): ?>
                                <span class="text-muted small ms-2 d-none d-md-inline">• <?php echo htmlspecialchars($dept['description']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <div class="dropdown">
                        <button class="card-menu-btn" data-bs-toggle="dropdown">
                            <i class="fas fa-ellipsis-v"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-premium dropdown-menu-end shadow-lg">
                            <li><a class="dropdown-item dropdown-item-premium js-open-add-tech" href="javascript:void(0)" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fas fa-plus-circle text-success"></i> Add Program
                            </a></li>
                            <li><a class="dropdown-item dropdown-item-premium js-open-edit-dept" href="javascript:void(0)" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>" data-hod-id="<?php echo htmlspecialchars((string)($dept['hod_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" data-description="<?php echo htmlspecialchars($dept['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fas fa-edit text-primary"></i> Edit Department
                            </a></li>
                            <li><hr class="dropdown-divider mx-2"></li>
                            <li><a class="dropdown-item dropdown-item-premium text-danger fw-bold js-delete-dept" href="javascript:void(0)" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fas fa-trash"></i> Remove Dept
                            </a></li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Programs Responsive Grid -->
            <div class="p-4 dept-card-body-responsive">
                <?php if (empty($dept['technologies'])): ?>
                    <div class="text-center py-4 bg-light rounded-4 border-dashed">
                        <p class="text-muted small mb-2">No programs added yet</p>
                        <button class="btn btn-sm btn-outline-primary rounded-pill px-3 js-open-add-tech" data-dept-id="<?php echo $dept['id']; ?>" data-dept-name="<?php echo htmlspecialchars($dept['name'], ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fas fa-plus me-1"></i>Add First Program
                        </button>
                    </div>
                <?php else: ?>
                    <div class="tech-grid-responsive">
                        <?php foreach ($dept['technologies'] as $tech): ?>
                        <div class="tech-pill">
                            <div class="min-w-0 flex-grow-1">
                                <div class="fw-800 text-dark text-truncate" style="font-size: 0.88rem;"><?php echo htmlspecialchars($tech['name']); ?></div>
                                <div class="text-muted small d-flex align-items-center mt-1 text-nowrap">
                                    <i class="fas fa-user-graduate me-2" style="font-size: 0.75rem; color: #94a3b8; margin-right: 6px;"></i>
                                    <span class="fw-600" style="font-size: 0.8rem;"><?php echo $tech['student_count']; ?> Students</span>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-1 flex-shrink-0 ms-2">
                                <button class="btn-action-dim edit-btn js-open-edit-tech" title="Edit Program" data-tech-id="<?php echo $tech['id']; ?>" data-tech-name="<?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?>" data-coordinator-id="<?php echo htmlspecialchars((string)($tech['coordinator_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" data-description="<?php echo htmlspecialchars($tech['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                    <i class="fas fa-pencil-alt" style="font-size: 0.75rem;"></i>
                                </button>
                                <button class="btn-action-dim delete-btn js-delete-tech" title="Delete Program" data-tech-id="<?php echo $tech['id']; ?>" data-tech-name="<?php echo htmlspecialchars($tech['name'], ENT_QUOTES, 'UTF-8'); ?>" data-student-count="<?php echo $tech['student_count']; ?>">
                                    <i class="fas fa-times" style="font-size: 0.85rem;"></i>
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- ── Add Department Modal ─────────────────────── -->
<div class="modal fade" id="addDeptModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5><i class="fas fa-plus-circle me-2" style="color:#6366f1;"></i>New Department</h5>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal"></button>
            </div>
            <form data-ajax-self data-action="add_department" data-modal-id="addDeptModal">
                <div class="modal-body-clean">
                    <input type="hidden" name="action" value="add_department">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="mb-field">
                        <label class="form-label-sm">Department Name <span class="text-danger">*</span></label>
                        <input type="text" name="dept_name" class="form-control-clean" placeholder="e.g. Computer Science" required maxlength="100">
                    </div>
                    <div class="mb-field">
                        <label class="form-label-sm">Head of Department (HoD)</label>
                        <select name="hod_id" class="form-select-clean">
                            <option value="">— Select HoD (optional) —</option>
                            <?php foreach ($staff_users as $u): ?>
                            <option value="<?php echo $u['id']; ?>"><?php echo htmlspecialchars($u['name']); ?> · <?php echo ucfirst($u['role']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-field">
                        <label class="form-label-sm">Description</label>
                        <textarea name="description" class="form-control-clean" rows="2" placeholder="Optional..."></textarea>
                    </div>
                </div>
                <div class="modal-footer-clean">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-primary" id="addDeptSubmit">Create Department</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ── Edit Department Modal ────────────────────── -->
<div class="modal fade" id="editDeptModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5><i class="fas fa-pen me-2" style="color:#6366f1;"></i>Edit Department</h5>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal"></button>
            </div>
            <form data-ajax-self data-action="edit_department" data-modal-id="editDeptModal">
                <div class="modal-body-clean">
                    <input type="hidden" name="action" value="edit_department">
                    <input type="hidden" name="dept_id" id="editDeptId">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="mb-field">
                        <label class="form-label-sm">Department Name <span class="text-danger">*</span></label>
                        <input type="text" name="dept_name" id="editDeptName" class="form-control-clean" required maxlength="100">
                    </div>
                    <div class="mb-field">
                        <label class="form-label-sm">Head of Department (HoD)</label>
                        <select name="hod_id" id="editDeptHod" class="form-select-clean">
                            <option value="">— Select HoD (optional) —</option>
                            <?php foreach ($staff_users as $u): ?>
                            <option value="<?php echo $u['id']; ?>"><?php echo htmlspecialchars($u['name']); ?> · <?php echo ucfirst($u['role']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-field">
                        <label class="form-label-sm">Description</label>
                        <textarea name="description" id="editDeptDesc" class="form-control-clean" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer-clean">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ── Add Technology Modal ──────────────────────── -->
<div class="modal fade" id="addTechModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <div>
                    <h5><i class="fas fa-microchip me-2" style="color:#10b981;"></i>Add Technology</h5>
                    <p style="font-size:.8rem;color:#94a3b8;margin:4px 0 0;">Adding to: <strong id="targetDeptNameDisplay" style="color:#0f172a;"></strong></p>
                </div>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal"></button>
            </div>
            <form data-ajax-self id="addTechModalForm" data-action="add_technology" data-modal-id="addTechModal">
                <div class="modal-body-clean">
                    <input type="hidden" name="action" value="add_technology">
                    <input type="hidden" name="dept_id" id="techDeptIdInput">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="mb-field">
                        <label class="form-label-sm">Technology / Program Name <span class="text-danger">*</span></label>
                        <input type="text" name="tech_name" class="form-control-clean" placeholder="e.g. Diploma in Software Engineering" required maxlength="100">
                    </div>
                    <div class="mb-field">
                        <label class="form-label-sm">Program Coordinator</label>
                        <select name="coordinator_id" class="form-select-clean">
                            <option value="">— Select Coordinator (optional) —</option>
                            <?php foreach ($staff_users as $u): ?>
                            <option value="<?php echo $u['id']; ?>"><?php echo htmlspecialchars($u['name']); ?> · <?php echo ucfirst($u['role']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-field">
                        <label class="form-label-sm">Description</label>
                        <textarea name="description" class="form-control-clean" rows="2" placeholder="Optional..."></textarea>
                    </div>
                </div>
                <div class="modal-footer-clean">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-primary green">Add Technology</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ── Edit Technology Modal ─────────────────────── -->
<div class="modal fade" id="editTechModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5><i class="fas fa-pen me-2" style="color:#6366f1;"></i>Edit Technology</h5>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal"></button>
            </div>
            <form data-ajax-self id="editTechModalForm" data-action="edit_technology" data-modal-id="editTechModal">
                <div class="modal-body-clean">
                    <input type="hidden" name="action" value="edit_technology">
                    <input type="hidden" name="tech_id" id="editTechId">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="mb-field">
                        <label class="form-label-sm">Technology / Program Name <span class="text-danger">*</span></label>
                        <input type="text" name="tech_name" id="editTechName" class="form-control-clean" required maxlength="100">
                    </div>
                    <div class="mb-field">
                        <label class="form-label-sm">Program Coordinator</label>
                        <select name="coordinator_id" id="editTechCoord" class="form-select-clean">
                            <option value="">— Select Coordinator (optional) —</option>
                            <?php foreach ($staff_users as $u): ?>
                            <option value="<?php echo $u['id']; ?>"><?php echo htmlspecialchars($u['name']); ?> · <?php echo ucfirst($u['role']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-field">
                        <label class="form-label-sm">Description</label>
                        <textarea name="description" id="editTechDesc" class="form-control-clean" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer-clean">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
var CSRF = '<?php echo $_SESSION['csrf_token']; ?>';

function openAddTech(deptId, deptName) {
    document.getElementById('techDeptIdInput').value = deptId;
    document.getElementById('targetDeptNameDisplay').textContent = deptName;
    document.getElementById('addTechModalForm').reset();
    document.getElementById('techDeptIdInput').value = deptId;
    new bootstrap.Modal(document.getElementById('addTechModal')).show();
}

function openEditDept(id, name, hodId, desc) {
    document.getElementById('editDeptId').value   = id;
    document.getElementById('editDeptName').value  = name;
    document.getElementById('editDeptHod').value   = hodId || '';
    document.getElementById('editDeptDesc').value  = desc || '';
    new bootstrap.Modal(document.getElementById('editDeptModal')).show();
}

function submitForm(e, form, action, modalId) {
    e.preventDefault();
    const fd = new FormData(form);
    fd.set('action', action);
    fd.append('ajax', '1');

    const btn = form.querySelector('[type=submit]');
    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" style="width:14px;height:14px;"></span>Saving…';

    fetch('departments.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.status === 'success') {
                const el = document.getElementById(modalId);
                bootstrap.Modal.getInstance(el)?.hide();
                if (typeof showToast === 'function') showToast(d.message, 'success');
                setTimeout(() => loadModule('departments.php'), 280);
            } else {
                if (typeof showToast === 'function') showToast(d.message, 'error');
                else alert(d.message);
            }
        })
        .catch(() => alert('Network error. Try again.'))
        .finally(() => { btn.disabled = false; btn.innerHTML = orig; });
}

function openEditTech(id, name, coordId, desc) {
    document.getElementById('editTechId').value   = id;
    document.getElementById('editTechName').value  = name;
    document.getElementById('editTechCoord').value = coordId || '';
    document.getElementById('editTechDesc').value  = desc || '';
    new bootstrap.Modal(document.getElementById('editTechModal')).show();
}

function confirmDeleteDept(id, name) {
    if (typeof window.smartConfirm === 'function') {
        window.smartConfirm(
            'Delete Department?', 
            `Are you sure you want to remove "${name}" and all its data? All programs must be removed first.`, 
            () => processDeleteDept(id)
        );
    } else {
        if (confirm(`Delete department "${name}"?\n\nAll programs must be removed first.`)) processDeleteDept(id);
    }
}

function processDeleteDept(id) {
    const fd = new FormData();
    fd.append('action', 'delete_department'); fd.append('dept_id', id); fd.append('csrf_token', CSRF); fd.append('ajax', '1');
    fetch('departments.php', { method: 'POST', body: fd }).then(r => r.json()).then(d => {
        if (typeof showToast === 'function') showToast(d.message, d.status === 'success' ? 'success' : 'error');
        else alert(d.message);
        if (d.status === 'success') setTimeout(() => loadModule('departments.php'), 280);
    });
}

function confirmDeleteTech(id, name, studentCount) {
    if (studentCount > 0) {
        if (typeof window.smartConfirm === 'function') {
             window.smartConfirm('Action Blocked', `There are ${studentCount} students currently enrolled in "${name}". You must reassign or remove them before deleting this program.`, null);
        } else {
            alert(`Cannot Delete: There are ${studentCount} student(s) enrolled in "${name}".`);
        }
        return;
    }

    if (typeof window.smartConfirm === 'function') {
        window.smartConfirm(
            'Remove Program?', 
            `Are you sure you want to permanently remove the "${name}" program?`, 
            () => processDeleteTech(id)
        );
    } else {
        if (confirm(`Remove technology/program "${name}"?`)) processDeleteTech(id);
    }
}

function processDeleteTech(id) {
    const fd = new FormData();
    fd.append('action', 'delete_technology'); fd.append('tech_id', id); fd.append('csrf_token', CSRF); fd.append('ajax', '1');
    fetch('departments.php', { method: 'POST', body: fd }).then(r => r.json()).then(d => {
        if (typeof showToast === 'function') showToast(d.message, d.status === 'success' ? 'success' : 'error');
        else alert(d.message);
        if (d.status === 'success') setTimeout(() => loadModule('departments.php'), 280);
    });
}

if (!window.departmentHandlersBound) {
    window.departmentHandlersBound = true;

    document.addEventListener('click', function(e) {
        const addTech = e.target.closest('.js-open-add-tech');
        if (addTech) {
            e.preventDefault();
            openAddTech(addTech.dataset.deptId, addTech.dataset.deptName);
            return;
        }

        const editDept = e.target.closest('.js-open-edit-dept');
        if (editDept) {
            e.preventDefault();
            openEditDept(editDept.dataset.deptId, editDept.dataset.deptName, editDept.dataset.hodId, editDept.dataset.description);
            return;
        }

        const deleteDept = e.target.closest('.js-delete-dept');
        if (deleteDept) {
            e.preventDefault();
            confirmDeleteDept(deleteDept.dataset.deptId, deleteDept.dataset.deptName);
            return;
        }

        const editTech = e.target.closest('.js-open-edit-tech');
        if (editTech) {
            e.preventDefault();
            openEditTech(editTech.dataset.techId, editTech.dataset.techName, editTech.dataset.coordinatorId, editTech.dataset.description);
            return;
        }

        const deleteTech = e.target.closest('.js-delete-tech');
        if (deleteTech) {
            e.preventDefault();
            confirmDeleteTech(deleteTech.dataset.techId, deleteTech.dataset.techName, parseInt(deleteTech.dataset.studentCount, 10) || 0);
        }
    });

    document.addEventListener('submit', function(e) {
        const form = e.target.closest('form[data-ajax-self]');
        if (!form) return;
        submitForm(e, form, form.dataset.action, form.dataset.modalId);
    });
}
</script>

<?php if (!$isAjax): ?>
    <script src="assets/js/departments.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php require_once('../includes/layout/footer.php'); ?>
</body></html>
<?php endif; ?>
