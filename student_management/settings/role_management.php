<?php
require_once('../../includes/security_headers.php');
include('../../connection/db_config.php');
require_once('../../includes/session_config.php');
require_once('../../includes/app_context.php');

// ACCESS CONTROL: Only Institution Admin
if (!in_array($_SESSION['role'] ?? '', ['super_admin', 'institution_admin'])) {
    header("Location: ../index.php");
    exit;
}

$institution_id = $_SESSION['institution_id'];

// Default Modules List (Centralized for this page)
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

// Fetch existing roles (Hardened - Audit Issue 5)
$roles_stmt = $conn->prepare("SELECT * FROM roles WHERE institution_id = ? ORDER BY is_system DESC, role_name ASC");
$roles_stmt->bind_param("i", $institution_id);
$roles_stmt->execute();
$roles = $roles_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$roles_stmt->close();

// 2. SEEDING & SYNC: Ensure all system roles exist for this institution
$system_roles_map = [
    'admin' => ['name' => 'Admin', 'perms' => 'all'],
    'principal' => ['name' => 'Principal', 'perms' => 'all'],
    'teacher' => ['name' => 'Teacher', 'perms' => 'students,attendance,homework,performance,online_classes,quizzes'],
    'staff' => ['name' => 'Staff', 'perms' => 'students,attendance'],
    'hod' => ['name' => 'HOD', 'perms' => 'students,attendance,manage_classes,subjects'],
    'coordinator' => ['name' => 'Coordinator', 'perms' => 'students,attendance,timetable,subjects'],
    'accountant' => ['name' => 'Accountant', 'perms' => 'finance,fee_invoices,audit_logs'],
    'operator' => ['name' => 'Operator', 'perms' => 'students,attendance,registration_records']
];

$needs_refresh = false;
foreach ($system_roles_map as $slug => $data) {
    $exists = false;
    foreach ($roles as $r) {
        if ($r['role_slug'] === $slug) {
            $exists = true;
            break;
        }
    }
    
    if (!$exists) {
        $stmt = $conn->prepare("INSERT INTO roles (institution_id, role_name, role_slug, permissions, is_system) VALUES (?, ?, ?, ?, 1)");
        $stmt->bind_param("isss", $institution_id, $data['name'], $slug, $data['perms']);
        $stmt->execute();
        $needs_refresh = true;
    } else {
        // Sync existing system roles if permissions differ (Audit Issue 6)
        foreach ($roles as $r) {
            if ($r['role_slug'] === $slug && $r['is_system'] == 1) {
                if ($r['permissions'] !== $data['perms'] || $r['role_name'] !== $data['name']) {
                    $stmt = $conn->prepare("UPDATE roles SET role_name = ?, permissions = ? WHERE id = ?");
                    $stmt->bind_param("ssi", $data['name'], $data['perms'], $r['id']);
                    $stmt->execute();
                    $needs_refresh = true;
                }
                break;
            }
        }
    }
}

if ($needs_refresh) {
    $roles_stmt = safePrepare($conn, "SELECT * FROM roles WHERE institution_id = ? ORDER BY is_system DESC, role_name ASC");
    $roles_stmt->bind_param("i", $institution_id);
    safeExecute($roles_stmt);
    $roles = $roles_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $roles_stmt->close();
}
?>

<style nonce="<?= CSP_NONCE ?>">
    .role-hero-icon { background: #fff7ed; }
    .role-hero-icon i { font-size: 1.4rem; }
    .role-page-title { font-size: 1.8rem; letter-spacing: 0; }
    .role-actions-menu { border-radius: 12px; }
    .cursor-pointer { cursor: pointer; }
</style>

<div class="container-fluid px-4 py-4 main-wrapper-refined">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-5 gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="icon-indicator role-hero-icon">
                <i class="fas fa-shield-alt text-warning"></i>
            </div>
            <div>
                <h1 class="head-header mb-1 role-page-title">Role & Permission Manager</h1>
                <p class="mb-0 text-muted small fw-500">Define dynamic administrative roles and granular module access</p>
            </div>
        </div>
        <button class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#addRoleModal">
            <i class="ti ti-plus me-1"></i> Create New Role
        </button>
    </div>

    <div class="row g-4">
        <?php foreach($roles as $role): ?>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h5 class="fw-bold mb-1"><?= htmlspecialchars($role['role_name']) ?></h5>
                                <span class="badge bg-light text-muted border py-1 px-3 rounded-pill small">Slug: <?= htmlspecialchars($role['role_slug']) ?></span>
                            </div>
                            <?php if (!$role['is_system']): ?>
                                <div class="dropdown">
                                    <button class="btn btn-light btn-sm rounded-circle shadow-none" data-bs-toggle="dropdown"><i class="fas fa-ellipsis-v"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0 p-2 role-actions-menu">
                                        <li><a class="dropdown-item py-2 rounded-3 text-danger" href="#" data-role-action="delete-role" data-id="<?= (int)$role['id'] ?>" data-name="<?= htmlspecialchars((string)$role['role_name'], ENT_QUOTES, 'UTF-8') ?>"><i class="ti ti-trash me-2"></i>Delete Role</a></li>
                                    </ul>
                                </div>
                            <?php else: ?>
                                <span class="badge bg-primary-subtle text-primary py-1 px-3 rounded-pill small">System Role</span>
                            <?php endif; ?>
                        </div>

                        <div class="mb-4">
                            <label class="small fw-bold text-slate-500 mb-2 d-block">Module Permissions</label>
                            <div class="d-flex flex-wrap gap-1">
                                <?php 
                                    $perms = explode(',', $role['permissions']);
                                    if (in_array('all', $perms)) {
                                        echo '<span class="badge bg-success-subtle text-success py-1 px-2 rounded small">Full Access (All Modules)</span>';
                                    } else {
                                        foreach($perms as $p) {
                                            $label = $full_modules_list[$p] ?? $p;
                                            echo '<span class="badge bg-light text-dark border py-1 px-2 rounded small">' . htmlspecialchars($label) . '</span>';
                                        }
                                        if (empty($perms) || (count($perms) == 1 && $perms[0] == '')) {
                                            echo '<span class="text-muted small italic">No modules assigned</span>';
                                        }
                                    }
                                ?>
                            </div>
                        </div>

                        <div class="mt-auto">
                            <?php if (!$role['is_system']): ?>
                                <button class="btn btn-outline-primary btn-sm w-100 rounded-3 py-2" data-role-action="edit-role" data-id="<?= (int)$role['id'] ?>" data-system="0">
                                    <i class="ti ti-settings me-1"></i> Configure Permissions
                                </button>
                            <?php else: ?>
                                <button class="btn btn-outline-secondary btn-sm w-100 rounded-3 py-2" data-role-action="edit-role" data-id="<?= (int)$role['id'] ?>" data-system="1">
                                    <i class="ti ti-eye me-1"></i> View System Permissions
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Add Role Modal -->
<div class="modal fade" id="addRoleModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form id="addRoleForm" data-role-submit="add-role" class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-0 p-4 pb-0">
                <h5 class="fw-bold mb-0">Create New Authority Role</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Role Name</label>
                    <input type="text" name="role_name" class="form-control rounded-3" placeholder="e.g. Librarian" required data-role-input="sync-slug">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Role Slug (System ID)</label>
                    <input type="text" name="role_slug" id="new_role_slug" class="form-control rounded-3 bg-light" placeholder="e.g. librarian" required readonly>
                </div>
                <p class="text-muted small">Permissions can be configured after the role is created.</p>
            </div>
            <div class="modal-footer border-0 p-4 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4">Create Role</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Permission Modal -->
<div class="modal fade" id="editRoleModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form id="editRoleForm" data-role-submit="edit-role" class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-0 p-4 pb-0">
                <h5 class="fw-bold mb-0">Configure Role Permissions</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="roleEditContent">
                <!-- Loaded via AJAX -->
                <div class="text-center py-5">
                    <div class="spinner-border text-primary"></div>
                </div>
            </div>
            <div class="modal-footer border-0 p-4 pt-0">
                <input type="hidden" name="role_id" id="edit_role_id_val">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success rounded-pill px-4">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= CSP_NONCE ?>">
(() => {
const global_csrf_token = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;

function syncSlug(input) {
    const slug = input.value.toLowerCase().replace(/[^a-z0-9]/g, '_').replace(/_+/g, '_');
    document.getElementById('new_role_slug').value = slug;
}

function submitAddRole(e) {
    e.preventDefault();
    const formData = new FormData(e.target);
    formData.append('action', 'add_role');
    formData.append('csrf_token', global_csrf_token);
    
    fetch('settings/save_role_ajax.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast(data.message, 'success');
            $('#addRoleModal').modal('hide');
            loadModule('settings/role_management.php');
        } else {
            showToast(data.message, 'danger');
        }
    });
}

function editRole(id, isSystem) {
    document.getElementById('edit_role_id_val').value = id;
    
    // UI Guard for System Roles
    const modalTitle = document.querySelector('#editRoleModal h5');
    const saveBtn = document.querySelector('#editRoleForm button[type="submit"]');
    
    if (isSystem) {
        modalTitle.innerHTML = '<i class="fas fa-lock me-2 text-muted"></i>System Role Permissions <span class="badge bg-light text-muted fw-normal ms-2">Read-Only</span>';
        saveBtn.classList.add('d-none');
    } else {
        modalTitle.innerText = 'Configure Role Permissions';
        saveBtn.classList.remove('d-none');
    }
    
    $('#editRoleModal').modal('show');
    
    fetch(`settings/save_role_ajax.php?action=get_role&id=${id}`)
    .then(r => r.text())
    .then(html => {
        document.getElementById('roleEditContent').innerHTML = html;
        // Disable all checkboxes if system role
        if (isSystem) {
            document.querySelectorAll('#roleEditContent input[type="checkbox"]').forEach(cb => cb.disabled = true);
        }
    });
}

function submitEditRole(e) {
    e.preventDefault();
    const formData = new FormData(e.target);
    formData.append('action', 'update_permissions');
    formData.append('csrf_token', global_csrf_token);
    
    fetch('settings/save_role_ajax.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast(data.message, 'success');
            $('#editRoleModal').modal('hide');
            loadModule('settings/role_management.php');
        } else {
            showToast(data.message, 'danger');
        }
    });
}

function deleteRole(id, name) {
    if (confirm(`Are you sure you want to delete the custom role "${name}"? Users assigned to this role will need to be re-assigned.`)) {
        const formData = new FormData();
        formData.append('action', 'delete_role');
        formData.append('id', id);
        formData.append('csrf_token', global_csrf_token);
        
        fetch('settings/save_role_ajax.php', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast(data.message, 'success');
                loadModule('settings/role_management.php');
            } else {
                showToast(data.message, 'danger');
            }
        });
    }
}

window.syncSlug = syncSlug;
window.submitAddRole = submitAddRole;
window.editRole = editRole;
window.submitEditRole = submitEditRole;
window.deleteRole = deleteRole;

if (!window.roleManagementDelegatedEventsBound) {
    window.roleManagementDelegatedEventsBound = true;

    document.addEventListener('click', function(e) {
        const el = e.target.closest('[data-role-action]');
        if (!el) return;

        e.preventDefault();
        if (el.dataset.roleAction === 'edit-role') {
            window.editRole(Number(el.dataset.id || 0), el.dataset.system === '1');
        } else if (el.dataset.roleAction === 'delete-role') {
            window.deleteRole(Number(el.dataset.id || 0), el.dataset.name || '');
        }
    });

    document.addEventListener('submit', function(e) {
        const form = e.target.closest('[data-role-submit]');
        if (!form) return;

        if (form.dataset.roleSubmit === 'add-role') window.submitAddRole(e);
        else if (form.dataset.roleSubmit === 'edit-role') window.submitEditRole(e);
    });

    document.addEventListener('input', function(e) {
        const el = e.target.closest('[data-role-input="sync-slug"]');
        if (el) window.syncSlug(el);
    });
}
})();
</script>
